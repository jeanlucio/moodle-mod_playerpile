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

/**
 * Tests for the report and the Lobby progress.
 *
 * @package    mod_playerpile
 * @category   test
 * @copyright  2026 Jean Lúcio
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace mod_playerpile\local;

/**
 * Tests for report_service: each student's progress, attempts, answers, helps and information opened (CA20).
 *
 * @covers \mod_playerpile\local\report_service
 */
final class report_service_test extends \advanced_testcase {
    /**
     * The rows sum each student's own attempts only, and a student who never played has an empty row.
     *
     * @return void
     */
    public function test_rows(): void {
        global $DB;
        $this->resetAfterTest();
        $course = $this->getDataGenerator()->create_course();
        $instance = $this->getDataGenerator()->create_module('playerpile', ['course' => $course->id, 'endlevel' => 1,
            'secondchance' => 0, 'freeboosters' => 1]);
        $other = $this->getDataGenerator()->create_module('playerpile', ['course' => $course->id]);
        $playerpile = $DB->get_record('playerpile', ['id' => $instance->id]);
        $player = $this->getDataGenerator()->create_and_enrol($course, 'student');
        $idle = $this->getDataGenerator()->create_and_enrol($course, 'student');
        $generator = $this->getDataGenerator()->get_plugin_generator('mod_playerpile');

        $generator->play_phase($playerpile, (int)$player->id);
        $generator->play_phase($playerpile, (int)$player->id, false);
        $generator->play_phase($playerpile, (int)$player->id);
        $generator->play_phase($DB->get_record('playerpile', ['id' => $other->id]), (int)$player->id);
        // The phase in progress: one tile taken and undone with the free help.
        $attempt = attempt_manager::start($playerpile, (int)$player->id);
        $first = layout_repository::get_phase(1, 3)['tiles'];
        $rules = new pile_rules($first, attempt_manager::deal($attempt, layout_repository::get_phase(1, 3)));
        attempt_manager::save($playerpile, (int)$player->id, (int)$attempt->id, 0, [
            ['t' => 'take', 'i' => $rules->free_tiles()[0], 'b' => '', 'via' => ''],
            ['t' => 'boost', 'i' => -1, 'b' => 'undo', 'via' => 'free'],
        ]);
        $DB->set_field('playerpile_attempts', 'questionscorrect', 2, ['id' => $attempt->id]);
        $DB->set_field('playerpile_attempts', 'questionstotal', 3, ['id' => $attempt->id]);

        $rows = report_service::rows($playerpile, [(int)$player->id, (int)$idle->id]);

        $this->assertSame([(int)$player->id, (int)$idle->id], array_keys($rows));
        $row = $rows[(int)$player->id];
        $this->assertSame(['level' => 1, 'phase' => 3], $row['next']);
        $this->assertSame(2, $row['phaseswon']);
        $this->assertSame([2, 1], [$row['wins'], $row['losses']]);
        $this->assertSame([2, 3], [$row['correct'], $row['answered']]);
        $this->assertSame(1, $row['helps']['undo']);
        $this->assertSame(0, $row['helps']['shuffle']);
        $this->assertSame(0, $row['cards']);
        $this->assertSame([0, 0], [$row['retries'], $row['spent']]);
        $this->assertSame(['level' => 1, 'phase' => 1], $rows[(int)$idle->id]['next']);
        $this->assertSame([0, 0, 0], [$rows[(int)$idle->id]['phaseswon'], $rows[(int)$idle->id]['wins'],
            $rows[(int)$idle->id]['losses']]);
        $this->assertSame([], report_service::rows($playerpile, []));
    }

    /**
     * The Lobby shows the phases won out of the campaign's and the defeats left.
     *
     * @return void
     */
    public function test_progress(): void {
        global $DB;
        $this->resetAfterTest();
        $course = $this->getDataGenerator()->create_course();
        $instance = $this->getDataGenerator()->create_module('playerpile', ['course' => $course->id, 'endlevel' => 2,
            'maxattempts' => 3]);
        $playerpile = $DB->get_record('playerpile', ['id' => $instance->id]);
        $student = $this->getDataGenerator()->create_and_enrol($course, 'student');
        $this->getDataGenerator()->get_plugin_generator('mod_playerpile')->play_phase($playerpile, (int)$student->id);

        $this->assertSame(
            ['won' => 1, 'total' => 20, 'percent' => 5, 'next' => ['level' => 1, 'phase' => 2], 'attemptsleft' => 3],
            report_service::progress($playerpile, (int)$student->id)
        );
    }

    /**
     * The PlayerHUD spends of each student: the defeats bought and the units spent on everything.
     *
     * @return void
     */
    public function test_rows_count_playerhud_spends(): void {
        global $DB;
        $this->resetAfterTest();
        $course = $this->getDataGenerator()->create_course();
        $instance = $this->getDataGenerator()->create_module('playerpile', ['course' => $course->id]);
        $playerpile = $DB->get_record('playerpile', ['id' => $instance->id]);
        $student = $this->getDataGenerator()->create_and_enrol($course, 'student');
        $other = $this->getDataGenerator()->create_and_enrol($course, 'student');
        // Spends as hud_shop records them.
        foreach ([['retry', 2, $student], ['retry', 2, $student], ['help', 1, $student], ['hint', 3, $other]] as $spend) {
            $DB->insert_record('playerpile_hud_spends', (object)['playerpileid' => $playerpile->id, 'purpose' => $spend[0],
                'userid' => $spend[2]->id, 'eventoffset' => 0, 'itemid' => 1, 'qty' => $spend[1], 'timecreated' => time()]);
        }

        $rows = report_service::rows($playerpile, [(int)$student->id, (int)$other->id]);

        $this->assertSame([2, 5], [$rows[(int)$student->id]['retries'], $rows[(int)$student->id]['spent']]);
        $this->assertSame([0, 3], [$rows[(int)$other->id]['retries'], $rows[(int)$other->id]['spent']]);
    }
}
