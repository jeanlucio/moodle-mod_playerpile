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
 * Tests for the questions of a phase (SCOPE sections 4.2 and 4.3, CA05, CA06, CA07, CA11).
 *
 * @package    mod_playerpile
 * @category   test
 * @copyright  2026 Jean Lúcio
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \mod_playerpile\local\question_service
 * @covers     \mod_playerpile\local\attempt_manager
 */
final class question_service_test extends \advanced_testcase {
    /** @var \stdClass Activity. */
    private \stdClass $playerpile;

    /** @var \context_module Its context. */
    private \context_module $context;

    /** @var \stdClass Student. */
    private \stdClass $student;

    /** @var int Right answer of the only question. */
    private int $right;

    /** @var int Wrong answer of the only question. */
    private int $wrong;

    /**
     * An activity with two question trios per phase, one true/false question and a student.
     *
     * @return void
     */
    protected function setUp(): void {
        global $DB;
        parent::setUp();
        $this->resetAfterTest();
        $course = $this->getDataGenerator()->create_course();
        $instance = $this->getDataGenerator()->create_module('playerpile', ['course' => $course->id, 'questiontrios' => 2,
            'freeboosters' => 0]);
        $this->playerpile = $DB->get_record('playerpile', ['id' => $instance->id]);
        $this->context = \context_module::instance($instance->cmid);
        $this->student = $this->getDataGenerator()->create_and_enrol($course, 'student');
        $qid = questions_repository::add_question(
            (int)$instance->id,
            'truefalse',
            'Is the Sun a star?',
            'It shines by itself.',
            [['text' => 'True', 'iscorrect' => true], ['text' => 'False', 'iscorrect' => false]],
            2
        );
        $this->right = (int)$DB->get_field('playerpile_question_answers', 'id', ['questionid' => $qid, 'iscorrect' => 1]);
        $this->wrong = (int)$DB->get_field('playerpile_question_answers', 'id', ['questionid' => $qid, 'iscorrect' => 0]);
    }

    /**
     * The attempt's winning order as events, and the index after which each question trio forms.
     *
     * @param \stdClass $attempt The attempt.
     * @return array [events, list of event counts right after a question trio]
     */
    private function solution(\stdClass $attempt): array {
        $phase = layout_repository::get_phase((int)$attempt->attemptlevel, (int)$attempt->attemptphase);
        $figures = attempt_manager::deal($attempt, $phase);
        $order = deal_generator::generate(
            $phase['tiles'],
            $phase['types'],
            $phase['gen'],
            prng::create((int)$attempt->seed),
            ['questions' => (int)$attempt->questiontrios, 'books' => 0]
        )['order'];
        $rules = new pile_rules($phase['tiles'], $figures);
        $trios = [];
        foreach ($order as $k => $t) {
            if ($rules->take($t) === deal_generator::QUESTION) {
                $trios[] = $k + 1;
            }
        }
        $events = array_map(fn(int $i): array => ['t' => 'take', 'i' => $i, 'b' => '', 'via' => ''], $order);
        return [$events, $trios];
    }

    /**
     * Shortcut to draw for the student.
     *
     * @param \stdClass $attempt The attempt.
     * @param int $offset Offset of the events.
     * @param array $events Events.
     * @param string $purpose tile or booster.
     * @param string $booster Help.
     * @return array
     */
    private function draw(\stdClass $attempt, int $offset, array $events, string $purpose, string $booster = ''): array {
        return question_service::draw(
            $this->playerpile,
            $this->context,
            (int)$this->student->id,
            (int)$attempt->id,
            $offset,
            $events,
            $purpose,
            $booster
        );
    }

    /**
     * Shortcut to answer for the student.
     *
     * @param \stdClass $attempt The attempt.
     * @param int $aqid Drawn question.
     * @param int $answerid Answer.
     * @return array
     */
    private function answer(\stdClass $attempt, int $aqid, int $answerid): array {
        return question_service::answer(
            $this->playerpile,
            $this->context,
            (int)$this->student->id,
            (int)$attempt->id,
            $aqid,
            $answerid
        );
    }

    /**
     * With questions in the bank, the phase is dealt with question trios; a question is drawn only once its trio formed,
     * the same one is served again until answered, and a right answer earns a free help (CA05, CA06, CA11).
     *
     * @return void
     */
    public function test_question_trio_flow(): void {
        $attempt = attempt_manager::start($this->playerpile, (int)$this->student->id);
        $this->assertSame(2, (int)$attempt->questiontrios);
        [$events, $trios] = $this->solution($attempt);
        $this->assertCount(2, $trios);
        $before = array_slice($events, 0, $trios[0] - 1);

        try {
            $this->draw($attempt, 0, $before, 'tile');
            $this->fail('No question is due before the trio forms.');
        } catch (\moodle_exception $e) {
            $this->assertSame('questionnotdue', $e->errorcode);
        }

        $first = $this->draw($attempt, count($before), [$events[$trios[0] - 1]], 'tile');
        $again = $this->draw($attempt, $trios[0], [], 'tile');
        $this->assertSame($first['attemptquestionid'], $again['attemptquestionid']);
        $this->assertArrayNotHasKey('iscorrect', $first['question']['options'][0]);

        $result = $this->answer($attempt, $first['attemptquestionid'], $this->right);
        $this->assertSame(['correct' => true, 'purpose' => 'tile', 'booster' => '', 'feedback' => ''], $result);
        $data = attempt_manager::client_data(attempt_manager::start($this->playerpile, (int)$this->student->id));
        $this->assertSame(1, $data['state']['freecredits']);
        $this->assertSame(0, $data['state']['pendingquestions']);
    }

    /**
     * A won phase is refused while a question trio was not asked or answered; answering it lets the phase end (CA05).
     *
     * @return void
     */
    public function test_finish_needs_every_question_answered(): void {
        global $DB;
        $attempt = attempt_manager::start($this->playerpile, (int)$this->student->id);
        [$events, $trios] = $this->solution($attempt);
        $first = $this->draw($attempt, 0, array_slice($events, 0, $trios[0]), 'tile');
        $this->answer($attempt, $first['attemptquestionid'], $this->wrong);
        $second = $this->draw($attempt, $trios[0], array_slice($events, $trios[0], $trios[1] - $trios[0]), 'tile');

        try {
            attempt_manager::finish(
                $this->playerpile,
                (int)$this->student->id,
                (int)$attempt->id,
                $trios[1],
                array_slice($events, $trios[1])
            );
            $this->fail('A question still open must stop the phase from ending.');
        } catch (\moodle_exception $e) {
            $this->assertSame('questionspending', $e->errorcode);
        }

        $this->answer($attempt, $second['attemptquestionid'], $this->right);
        $result = attempt_manager::finish(
            $this->playerpile,
            (int)$this->student->id,
            (int)$attempt->id,
            $trios[1],
            array_slice($events, $trios[1])
        );
        $this->assertSame('won', $result['status']);
        $row = $DB->get_record('playerpile_attempts', ['id' => $attempt->id]);
        $this->assertSame([1, 2], [(int)$row->questionscorrect, (int)$row->questionstotal]);
    }

    /**
     * A help question is due only when the help applies; a right answer pays for it, a wrong one blocks it with its
     * hint as feedback (CA07).
     *
     * @return void
     */
    public function test_help_questions(): void {
        $attempt = attempt_manager::start($this->playerpile, (int)$this->student->id);
        [$events] = $this->solution($attempt);

        try {
            $this->draw($attempt, 0, [], 'booster', 'undo');
            $this->fail('Undo has nothing to undo yet.');
        } catch (\moodle_exception $e) {
            $this->assertSame('questionnotdue', $e->errorcode);
        }

        $drawn = $this->draw($attempt, 0, [$events[0]], 'booster', 'undo');
        $result = $this->answer($attempt, $drawn['attemptquestionid'], $this->wrong);
        $this->assertFalse($result['correct']);
        $this->assertSame('undo', $result['booster']);
        $this->assertStringContainsString('It shines by itself.', $result['feedback']);

        try {
            $this->draw($attempt, 1, [], 'booster', 'undo');
            $this->fail('A help answered wrong stays blocked.');
        } catch (\moodle_exception $e) {
            $this->assertSame('questionnotdue', $e->errorcode);
        }

        $paid = $this->draw($attempt, 1, [], 'booster', 'extraslot');
        $this->assertTrue($this->answer($attempt, $paid['attemptquestionid'], $this->right)['correct']);
        $saved = attempt_manager::save(
            $this->playerpile,
            (int)$this->student->id,
            (int)$attempt->id,
            1,
            [['t' => 'boost', 'i' => -1, 'b' => 'extraslot', 'via' => 'answer']]
        );
        $this->assertSame(2, $saved['eventoffset']);
    }

    /**
     * With the question hint turned off in the activity, a wrong answer comes back without it.
     *
     * @return void
     */
    public function test_question_hint_can_be_turned_off(): void {
        global $DB;
        $DB->set_field('playerpile', 'questionhints', 0, ['id' => $this->playerpile->id]);
        $this->playerpile = $DB->get_record('playerpile', ['id' => $this->playerpile->id]);
        $attempt = attempt_manager::start($this->playerpile, (int)$this->student->id);
        [$events] = $this->solution($attempt);

        $drawn = $this->draw($attempt, 0, [$events[0]], 'booster', 'undo');
        $result = $this->answer($attempt, $drawn['attemptquestionid'], $this->wrong);

        $this->assertFalse($result['correct']);
        $this->assertSame('', $result['feedback']);
    }

    /**
     * An answer that is not one of the question's options, or a second answer, is refused (CA11).
     *
     * @return void
     */
    public function test_answers_are_checked(): void {
        $attempt = attempt_manager::start($this->playerpile, (int)$this->student->id);
        [$events] = $this->solution($attempt);
        $drawn = $this->draw($attempt, 0, [$events[0]], 'booster', 'hint');

        foreach ([[$drawn['attemptquestionid'], 999999], [$drawn['attemptquestionid'] + 1000, $this->right]] as [$aq, $ans]) {
            try {
                $this->answer($attempt, $aq, $ans);
                $this->fail('The answer must be refused.');
            } catch (\moodle_exception $e) {
                $this->assertSame('questionnotopen', $e->errorcode);
            }
        }
        $this->answer($attempt, $drawn['attemptquestionid'], $this->right);
        $this->expectExceptionMessage(get_string('questionnotopen', 'mod_playerpile'));
        $this->answer($attempt, $drawn['attemptquestionid'], $this->right);
    }

    /**
     * Without an approved question, phases are dealt without question tiles.
     *
     * @return void
     */
    public function test_no_question_tiles_without_questions(): void {
        global $DB;
        $DB->set_field('playerpile_questions', 'approved', 0, ['playerpileid' => $this->playerpile->id]);
        $attempt = attempt_manager::start($this->playerpile, (int)$this->student->id);
        $this->assertSame(0, (int)$attempt->questiontrios);
    }

    /**
     * A question deleted or disapproved while the student had it open is replaced by another on the next draw, so the
     * phase can still be won.
     *
     * @return void
     */
    public function test_open_question_removed_by_the_teacher(): void {
        global $DB;
        questions_repository::add_question(
            (int)$this->playerpile->id,
            'truefalse',
            'Is water wet?',
            '',
            [['text' => 'True', 'iscorrect' => true], ['text' => 'False', 'iscorrect' => false]],
            2
        );
        $attempt = attempt_manager::start($this->playerpile, (int)$this->student->id);
        [$events, $trios] = $this->solution($attempt);
        $first = $this->draw($attempt, 0, array_slice($events, 0, $trios[0]), 'tile');
        $drawnid = (int)$DB->get_field('playerpile_attempt_questions', 'questionid', ['id' => $first['attemptquestionid']]);

        questions_repository::delete_question($drawnid);
        $second = $this->draw($attempt, $trios[0], [], 'tile');
        $this->assertNotSame($first['attemptquestionid'], $second['attemptquestionid']);
        $this->assertFalse($DB->record_exists('playerpile_attempt_questions', ['id' => $first['attemptquestionid']]));

        // The replacement is disapproved too: the next draw finds nothing left to ask.
        $DB->set_field('playerpile_questions', 'approved', 0, ['playerpileid' => $this->playerpile->id]);
        try {
            $this->draw($attempt, $trios[0], [], 'tile');
            $this->fail('No question is left to ask.');
        } catch (\moodle_exception $e) {
            $this->assertSame('noquestiontoask', $e->errorcode);
        }
    }
}
