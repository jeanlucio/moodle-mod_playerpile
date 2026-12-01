<?php
// This file is part of Moodle - https://moodle.org/
//
// Moodle is free software: you can redistribute it and/or modify
// it under the terms of the GNU General Public License as published by
// the Free Software Foundation, either version 3 of the License, or
// (at your option) any later version.
//
// Moodle is distributed in the hope that it will be useful,
// but WITHOUT ANY WARRANTY; without even the implied warranty of
// MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
// GNU General Public License for more details.
//
// You should have received a copy of the GNU General Public License
// along with Moodle.  If not, see <https://www.gnu.org/licenses/>.

namespace mod_playerpile\local;

/**
 * Tests for starting, resuming, checkpointing and finishing attempts (SCOPE sections 4.6 and 4.10, CA18).
 *
 * @package    mod_playerpile
 * @category   test
 * @copyright  2026 Jean Lúcio
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \mod_playerpile\local\attempt_manager
 */
final class attempt_manager_test extends \advanced_testcase {
    /**
     * An activity and a student.
     *
     * @param array $settings Activity settings.
     * @return array [playerpile, student]
     */
    private function setup_activity(array $settings = []): array {
        global $DB;
        $this->resetAfterTest();
        $course = $this->getDataGenerator()->create_course();
        $instance = $this->getDataGenerator()->create_module('playerpile', ['course' => $course->id] + $settings);
        $student = $this->getDataGenerator()->create_and_enrol($course, 'student');
        return [$DB->get_record('playerpile', ['id' => $instance->id]), $student];
    }

    /**
     * The winning play order of an attempt's deal, as web service events.
     *
     * @param \stdClass $attempt The attempt.
     * @return array
     */
    private static function winning_events(\stdClass $attempt): array {
        $phase = layout_repository::get_phase((int)$attempt->attemptlevel, (int)$attempt->attemptphase);
        $deal = deal_generator::generate(
            $phase['tiles'],
            $phase['types'],
            $phase['gen'],
            prng::create((int)$attempt->seed),
            ['questions' => (int)$attempt->questiontrios, 'books' => (int)$attempt->booktrios]
        );
        return array_map(fn(int $i): array => ['t' => 'take', 'i' => $i, 'b' => '', 'via' => ''], $deal['order']);
    }

    /**
     * The first attempt is level 1 phase 1, and starting again resumes it instead of creating another.
     *
     * @return void
     */
    public function test_start_and_resume(): void {
        global $DB;
        [$playerpile, $student] = $this->setup_activity();

        $attempt = attempt_manager::start($playerpile, (int)$student->id);
        $again = attempt_manager::start($playerpile, (int)$student->id);

        $this->assertSame([1, 1], [(int)$attempt->attemptlevel, (int)$attempt->attemptphase]);
        $this->assertSame($attempt->id, $again->id);
        $this->assertSame(1, $DB->count_records('playerpile_attempts'));
        $data = attempt_manager::client_data($attempt);
        $this->assertCount(count($data['tiles']), $data['figures']);
        $this->assertSame('ruins', $data['stage']);
        $this->assertSame([], $data['events']);
    }

    /**
     * Checkpoints store the log, a resume returns it, and finishing with the rest of the solution wins and moves the
     * campaign to the next phase (CA18).
     *
     * @return void
     */
    public function test_checkpoint_resume_and_win(): void {
        [$playerpile, $student] = $this->setup_activity();
        $attempt = attempt_manager::start($playerpile, (int)$student->id);
        $events = self::winning_events($attempt);
        $half = intdiv(count($events), 2);

        $saved = attempt_manager::save($playerpile, (int)$student->id, (int)$attempt->id, 0, array_slice($events, 0, $half));
        $this->assertSame($half, $saved['eventoffset']);
        $this->assertSame('playing', $saved['status']);

        $resumed = attempt_manager::client_data(attempt_manager::start($playerpile, (int)$student->id));
        $this->assertSame($half, $resumed['eventoffset']);
        $this->assertCount($half, $resumed['events']);

        // The client resends one event it was not sure had arrived: merged by position, not duplicated.
        $rest = array_slice($events, $half - 1);
        $result = attempt_manager::finish($playerpile, (int)$student->id, (int)$attempt->id, $half - 1, $rest);

        $this->assertSame(['status' => 'won', 'next' => ['level' => 1, 'phase' => 2], 'attemptsleft' => null], $result);
        $next = attempt_manager::start($playerpile, (int)$student->id);
        $this->assertSame([1, 2], [(int)$next->attemptlevel, (int)$next->attemptphase]);
    }

    /**
     * A full tray finishes the phase as lost, and the same phase is played again.
     *
     * @return void
     */
    public function test_loss_replays_the_phase(): void {
        [$playerpile, $student] = $this->setup_activity(['secondchance' => 0]);
        $attempt = attempt_manager::start($playerpile, (int)$student->id);
        $phase = layout_repository::get_phase(1, 1);
        $rules = new pile_rules($phase['tiles'], attempt_manager::deal($attempt, $phase));
        $events = [];
        while (!$rules->is_full() && !$rules->is_cleared()) {
            // Prefer a figure not in the tray yet, the fastest way to fill it.
            $intray = array_map(fn(array $g): int => $g[0], $rules->tray_groups());
            $free = $rules->free_tiles();
            $pick = $free[0];
            foreach ($free as $t) {
                if (!in_array($rules->figures()[$t], $intray, true)) {
                    $pick = $t;
                    break;
                }
            }
            $rules->take($pick);
            $events[] = ['t' => 'take', 'i' => $pick, 'b' => '', 'via' => ''];
        }
        $this->assertTrue($rules->is_full(), 'The greedy play should fill the tray of the first phase.');

        $result = attempt_manager::finish($playerpile, (int)$student->id, (int)$attempt->id, 0, $events);

        $this->assertSame('lost', $result['status']);
        $this->assertSame(['level' => 1, 'phase' => 1], $result['next']);
    }

    /**
     * Only defeats spend the limit; once it is spent no phase starts, and an unlimited activity has no count.
     *
     * @return void
     */
    public function test_defeat_limit(): void {
        [$playerpile, $student] = $this->setup_activity(['secondchance' => 0, 'maxattempts' => 1]);
        $generator = $this->getDataGenerator()->get_plugin_generator('mod_playerpile');

        $this->assertSame(1, attempt_manager::attempts_left($playerpile, (int)$student->id));
        $this->assertSame(1, $generator->play_phase($playerpile, (int)$student->id)['attemptsleft']);
        $this->assertSame(0, $generator->play_phase($playerpile, (int)$student->id, false)['attemptsleft']);

        try {
            attempt_manager::start($playerpile, (int)$student->id);
            $this->fail('No phase starts once the defeats are spent.');
        } catch (\moodle_exception $e) {
            $this->assertSame('noattemptsleft', $e->errorcode);
        }

        [$unlimited, $other] = $this->setup_activity();
        $this->assertNull(attempt_manager::attempts_left($unlimited, (int)$other->id));
    }

    /**
     * A Campaign of levels 4 to 6 starts at 4-1; lowering the first level afterwards sends the student to the phases
     * the range added before going on (CA22).
     *
     * @return void
     */
    public function test_level_range_progression(): void {
        global $DB;
        [$playerpile, $student] = $this->setup_activity(['startlevel' => 4, 'endlevel' => 6]);
        $generator = $this->getDataGenerator()->get_plugin_generator('mod_playerpile');

        $attempt = attempt_manager::start($playerpile, (int)$student->id);
        $this->assertSame([4, 1], [(int)$attempt->attemptlevel, (int)$attempt->attemptphase]);
        // Level n keeps its own scenery whatever the range: level 4 is the desert.
        $this->assertSame('desert', attempt_manager::client_data($attempt)['stage']);
        $generator->play_phase($playerpile, (int)$student->id);
        $result = $generator->play_phase($playerpile, (int)$student->id);
        $this->assertSame(['level' => 4, 'phase' => 3], $result['next']);

        $DB->set_field('playerpile', 'startlevel', 3, ['id' => $playerpile->id]);
        $playerpile = $DB->get_record('playerpile', ['id' => $playerpile->id]);
        $this->assertSame(['level' => 3, 'phase' => 1], attempt_manager::next_phase($playerpile, (int)$student->id));
        $attempt = attempt_manager::start($playerpile, (int)$student->id);
        $this->assertSame([3, 1], [(int)$attempt->attemptlevel, (int)$attempt->attemptphase]);
    }

    /**
     * With one level, winning its ten phases completes the campaign.
     *
     * @return void
     */
    public function test_campaign_completes(): void {
        [$playerpile, $student] = $this->setup_activity(['endlevel' => 1]);
        for ($phase = 1; $phase <= 10; $phase++) {
            $attempt = attempt_manager::start($playerpile, (int)$student->id);
            $this->assertSame($phase, (int)$attempt->attemptphase);
            $result = attempt_manager::finish(
                $playerpile,
                (int)$student->id,
                (int)$attempt->id,
                0,
                self::winning_events($attempt)
            );
        }
        $this->assertNull($result['next']);
        $this->assertNull(attempt_manager::start($playerpile, (int)$student->id));
    }

    /**
     * A log the rules reject is refused and nothing is stored; so is finishing a phase still being played.
     *
     * @return void
     */
    public function test_rejected_logs(): void {
        global $DB;
        [$playerpile, $student] = $this->setup_activity();
        $attempt = attempt_manager::start($playerpile, (int)$student->id);
        $phase = layout_repository::get_phase(1, 1);
        $rules = new pile_rules($phase['tiles'], attempt_manager::deal($attempt, $phase));
        $blocked = array_values(array_diff(array_keys($phase['tiles']), $rules->free_tiles()))[0];

        try {
            attempt_manager::save(
                $playerpile,
                (int)$student->id,
                (int)$attempt->id,
                0,
                [['t' => 'take', 'i' => $blocked, 'b' => '', 'via' => '']]
            );
            $this->fail('A tap on a blocked tile must be refused.');
        } catch (\moodle_exception $e) {
            $this->assertSame('invalideventlog', $e->errorcode);
        }
        $this->assertSame(0, (int)$DB->get_field('playerpile_attempts', 'eventoffset', ['id' => $attempt->id]));

        $this->expectExceptionMessage(get_string('attemptnotover', 'mod_playerpile'));
        $start = array_slice(self::winning_events($attempt), 0, 3);
        attempt_manager::finish($playerpile, (int)$student->id, (int)$attempt->id, 0, $start);
    }

    /**
     * Another student's attempt, or one of another activity, cannot be touched.
     *
     * @return void
     */
    public function test_other_attempts_are_refused(): void {
        global $DB;
        [$playerpile, $student] = $this->setup_activity();
        $attempt = attempt_manager::start($playerpile, (int)$student->id);
        $other = $this->getDataGenerator()->create_user();
        $course2 = $this->getDataGenerator()->create_course();
        $instance2 = $this->getDataGenerator()->create_module('playerpile', ['course' => $course2->id]);
        $playerpile2 = $DB->get_record('playerpile', ['id' => $instance2->id]);

        foreach ([[$playerpile, (int)$other->id], [$playerpile2, (int)$student->id]] as [$activity, $userid]) {
            try {
                attempt_manager::save($activity, $userid, (int)$attempt->id, 0, []);
                $this->fail('The attempt must be refused.');
            } catch (\moodle_exception $e) {
                $this->assertSame('attemptgone', $e->errorcode);
            }
        }
    }

    /**
     * An attempt dealt under older rules is abandoned and the phase starts over.
     *
     * @return void
     */
    public function test_attempt_under_old_rules_is_abandoned(): void {
        global $DB;
        [$playerpile, $student] = $this->setup_activity();
        $attempt = attempt_manager::start($playerpile, (int)$student->id);
        $DB->set_field('playerpile_attempts', 'engineversion', 2020010100, ['id' => $attempt->id]);

        $new = attempt_manager::start($playerpile, (int)$student->id);

        $this->assertNotEquals($attempt->id, $new->id);
        $this->assertSame('abandoned', $DB->get_field('playerpile_attempts', 'status', ['id' => $attempt->id]));
    }

    /**
     * After a shuffle, a resumed attempt gets the shuffled figures, and replaying the log on them gives the same board.
     *
     * @return void
     */
    public function test_resume_after_shuffle(): void {
        [$playerpile, $student] = $this->setup_activity(['freeboosters' => 1]);
        $attempt = attempt_manager::start($playerpile, (int)$student->id);
        $events = array_slice(self::winning_events($attempt), 0, 5);
        $events[] = ['t' => 'boost', 'i' => -1, 'b' => 'shuffle', 'via' => 'free'];
        $saved = attempt_manager::save($playerpile, (int)$student->id, (int)$attempt->id, 0, $events);

        $data = attempt_manager::client_data(attempt_manager::start($playerpile, (int)$student->id));

        $this->assertSame($saved['figures'], $data['figures']);
        $phase = layout_repository::get_phase(1, 1);
        $this->assertNotSame(attempt_manager::deal($attempt, $phase), $data['figures']);
        $rules = new pile_rules($phase['tiles'], $data['figures']);
        foreach (array_slice($events, 0, 5) as $event) {
            $this->assertTrue($rules->is_free($event['i']));
            $rules->take($event['i']);
        }
        $this->assertSame(0, $data['state']['freecredits']);
    }
}
