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
 * Tests that ids sent by a client never reach another activity's or another student's data.
 *
 * @package    mod_playerpile
 * @category   test
 * @copyright  2026 Jean Lúcio
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace mod_playerpile;

use mod_playerpile\external\answer_question;
use mod_playerpile\external\buy_help;
use mod_playerpile\external\buy_question_hint;
use mod_playerpile\external\draw_question;
use mod_playerpile\external\finish_attempt;
use mod_playerpile\external\open_card;
use mod_playerpile\external\save_progress;
use mod_playerpile\local\attempt_manager;
use mod_playerpile\local\card_repository;
use mod_playerpile\local\questions_repository;

/**
 * Isolation between activities and between students, through the real entry points (SCOPE section 13).
 *
 * Two activities in the same course, each with a question and a card, and two students enrolled in both: every call
 * with an id of the other activity or of the other student is refused or ignored.
 *
 * @covers \mod_playerpile\external\save_progress
 * @covers \mod_playerpile\external\finish_attempt
 * @covers \mod_playerpile\external\draw_question
 * @covers \mod_playerpile\external\answer_question
 * @covers \mod_playerpile\external\open_card
 * @covers \mod_playerpile\external\buy_help
 * @covers \mod_playerpile\external\buy_question_hint
 * @covers \mod_playerpile\local\attempt_manager
 * @covers \mod_playerpile\local\question_service
 * @covers \mod_playerpile\local\card_repository
 * @covers \mod_playerpile\local\questions_repository
 * @covers ::playerpile_pluginfile
 */
final class cross_instance_security_test extends \advanced_testcase {
    /** @var array Activity A and B: playerpile, cmid, context, question, right answer, card. */
    private array $activities = [];

    /** @var \stdClass First student. */
    private \stdClass $student;

    /** @var \stdClass Second student. */
    private \stdClass $other;

    #[\Override]
    protected function setUp(): void {
        global $CFG, $DB;
        parent::setUp();
        $this->resetAfterTest();
        require_once($CFG->dirroot . '/mod/playerpile/lib.php');
        // The welcome e-mail of an enrolment sets the page up for output, and the file server's require_login() could
        // then no longer set the course.
        set_config('sendcoursewelcomemessage', 0, 'enrol_manual');
        $course = $this->getDataGenerator()->create_course();
        $teacher = $this->getDataGenerator()->create_and_enrol($course, 'editingteacher');
        $this->student = $this->getDataGenerator()->create_and_enrol($course, 'student');
        $this->other = $this->getDataGenerator()->create_and_enrol($course, 'student');
        foreach (['a', 'b'] as $key) {
            $instance = $this->getDataGenerator()->create_module('playerpile', ['course' => $course->id]);
            $questionid = questions_repository::add_question(
                (int)$instance->id,
                'truefalse',
                "Question {$key}",
                '',
                [['text' => 'True', 'iscorrect' => true], ['text' => 'False', 'iscorrect' => false]],
                (int)$teacher->id
            );
            $cardid = $DB->insert_record('playerpile_cards', (object)['playerpileid' => $instance->id, 'title' => "Card {$key}",
                'content' => '', 'contentformat' => FORMAT_HTML, 'cardlevel' => 0, 'cardphase' => 0, 'sortorder' => 1,
                'addedby' => $teacher->id, 'timecreated' => time(), 'timemodified' => time()]);
            $this->activities[$key] = [
                'playerpile' => $DB->get_record('playerpile', ['id' => $instance->id], '*', MUST_EXIST),
                'cmid' => (int)$instance->cmid,
                'context' => \context_module::instance($instance->cmid),
                'question' => $questionid,
                'right' => (int)$DB->get_field('playerpile_question_answers', 'id', ['questionid' => $questionid,
                    'iscorrect' => 1]),
                'card' => (int)$cardid,
            ];
        }
    }

    /**
     * Calls a web service and returns the error code it was refused with, or '' when it was accepted.
     *
     * @param callable $call The call.
     * @return string
     */
    private static function refusal(callable $call): string {
        try {
            $call();
            return '';
        } catch (\moodle_exception $e) {
            return $e->errorcode;
        }
    }

    /**
     * An attempt is refused under another activity's cmid and to another student, in every call that takes it.
     *
     * @return void
     */
    public function test_attempt_ids_stay_with_their_activity_and_student(): void {
        $a = $this->activities['a'];
        $b = $this->activities['b'];
        $attempt = attempt_manager::start($a['playerpile'], (int)$this->student->id);
        $id = (int)$attempt->id;
        $calls = [
            'save_progress' => fn(int $cmid) => save_progress::execute($cmid, $id, 0, []),
            'finish_attempt' => fn(int $cmid) => finish_attempt::execute($cmid, $id, 0, []),
            'draw_question' => fn(int $cmid) => draw_question::execute($cmid, $id, 0, [], 'tile'),
            'open_card' => fn(int $cmid) => open_card::execute($cmid, $id, 0, []),
            'buy_help' => fn(int $cmid) => buy_help::execute($cmid, $id, 0, [], 'shuffle'),
            'buy_question_hint' => fn(int $cmid) => buy_question_hint::execute($cmid, $id, 1),
        ];

        foreach ($calls as $name => $call) {
            $this->setUser($this->student);
            $this->assertSame('attemptgone', self::refusal(fn() => $call($b['cmid'])), "{$name} under activity B");
            $this->setUser($this->other);
            $this->assertSame('attemptgone', self::refusal(fn() => $call($a['cmid'])), "{$name} by another student");
        }
    }

    /**
     * A drawn question can be answered, or its hint bought, only in its own attempt, and only with one of its own
     * answers.
     *
     * @return void
     */
    public function test_answers_stay_with_their_question_and_attempt(): void {
        global $DB;
        $a = $this->activities['a'];
        $b = $this->activities['b'];
        $mine = attempt_manager::start($a['playerpile'], (int)$this->student->id);
        $theirs = attempt_manager::start($a['playerpile'], (int)$this->other->id);
        $now = time();
        $drawnid = (int)$DB->insert_record('playerpile_attempt_questions', (object)['attemptid' => $mine->id,
            'questionid' => $a['question'], 'purpose' => 'booster', 'booster' => 'undo', 'eventoffset' => 0,
            'timecreated' => $now, 'timemodified' => $now]);

        $this->setUser($this->other);
        $this->assertSame('questionnotopen', self::refusal(
            fn() => answer_question::execute($a['cmid'], (int)$theirs->id, $drawnid, $a['right'])
        ), 'another student answering this question');
        $this->assertSame('questionnotopen', self::refusal(
            fn() => buy_question_hint::execute($a['cmid'], (int)$theirs->id, $drawnid)
        ), "another student buying this question's hint");

        $this->setUser($this->student);
        $this->assertSame('attemptgone', self::refusal(
            fn() => answer_question::execute($b['cmid'], (int)$mine->id, $drawnid, $a['right'])
        ), 'the attempt under activity B');
        $this->assertSame('questionnotopen', self::refusal(
            fn() => answer_question::execute($a['cmid'], (int)$mine->id, $drawnid, $b['right'])
        ), "an answer of activity B's question");
        $this->assertNull($DB->get_field('playerpile_attempt_questions', 'answerid', ['id' => $drawnid]));
        $this->assertSame('', self::refusal(
            fn() => answer_question::execute($a['cmid'], (int)$mine->id, $drawnid, $a['right'])
        ), 'its own answer');
    }

    /**
     * The teacher's pages look a question or a card up within their activity, and the bulk actions touch only it.
     *
     * @return void
     */
    public function test_content_stays_with_its_activity(): void {
        global $DB;
        $a = $this->activities['a'];
        $b = $this->activities['b'];
        $ida = (int)$a['playerpile']->id;

        $this->assertNull(questions_repository::get_question($b['question'], $ida));
        $this->assertNull(card_repository::get_card($ida, $b['card']));

        card_repository::delete($ida, $b['card'], $a['context']);
        questions_repository::approve_questions_bulk([$b['question']], $ida);
        questions_repository::set_level_bulk([$b['question']], $ida, 3);
        questions_repository::set_phase_bulk([$b['question']], $ida, 4);
        questions_repository::delete_questions_bulk([$b['question']], $ida, $a['context']);

        $question = $DB->get_record('playerpile_questions', ['id' => $b['question']], '*', MUST_EXIST);
        $this->assertSame([0, 0], [(int)$question->questionlevel, (int)$question->phase]);
        $this->assertTrue($DB->record_exists('playerpile_cards', ['id' => $b['card']]));
    }

    /**
     * A file is served only under the activity that owns its question, answer or card.
     *
     * @return void
     */
    public function test_files_stay_with_their_activity(): void {
        global $DB;
        $a = $this->activities['a'];
        $b = $this->activities['b'];
        $this->setUser($this->student);
        $course = get_course($a['playerpile']->course);
        $cma = get_coursemodule_from_id('playerpile', $a['cmid'], 0, false, MUST_EXIST);
        foreach (['card' => $b['card'], 'questiontext' => $b['question'], 'answertext' => $b['right']] as $area => $itemid) {
            $served = playerpile_pluginfile($course, $cma, $a['context'], $area, [$itemid, 'x.png'], false);
            $this->assertFalse($served, $area);
        }
        $this->assertFalse(playerpile_pluginfile($course, $cma, $a['context'], 'intro', [0, 'x.png'], false));
        $this->assertTrue($DB->record_exists('playerpile_cards', ['id' => $b['card']]));
    }
}
