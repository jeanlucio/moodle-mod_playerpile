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

namespace mod_playerpile\external;

use core_external\external_api;
use mod_playerpile\local\questions_repository;

/**
 * Tests for the draw_question and answer_question web services.
 *
 * @package    mod_playerpile
 * @category   test
 * @copyright  2026 Jean Lúcio
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \mod_playerpile\external\draw_question
 * @covers     \mod_playerpile\external\answer_question
 */
final class draw_question_test extends \advanced_testcase {
    /**
     * A help question comes without its right answer, and the answer is checked on the server.
     *
     * @return void
     */
    public function test_blind_question_and_answer(): void {
        global $DB;
        $this->resetAfterTest();
        $course = $this->getDataGenerator()->create_course();
        $cm = $this->getDataGenerator()->create_module('playerpile', ['course' => $course->id]);
        $qid = questions_repository::add_question(
            (int)$cm->id,
            'truefalse',
            'Is the Sun a star?',
            '',
            [['text' => 'True', 'iscorrect' => true], ['text' => 'False', 'iscorrect' => false]],
            2
        );
        $student = $this->getDataGenerator()->create_and_enrol($course, 'student');
        $this->setUser($student);
        $start = start_attempt::execute($cm->cmid);

        $drawn = external_api::clean_returnvalue(
            draw_question::execute_returns(),
            draw_question::execute($cm->cmid, $start['attemptid'], 0, [], 'booster', 'shuffle')
        );

        $this->assertSame('truefalse', $drawn['type']);
        $this->assertCount(2, $drawn['options']);
        $this->assertSame(['id', 'text'], array_keys($drawn['options'][0]));
        $right = (int)$DB->get_field('playerpile_question_answers', 'id', ['questionid' => $qid, 'iscorrect' => 1]);
        $result = external_api::clean_returnvalue(
            answer_question::execute_returns(),
            answer_question::execute($cm->cmid, $start['attemptid'], $drawn['attemptquestionid'], $right)
        );
        $this->assertTrue($result['correct']);
        $this->assertSame('shuffle', $result['booster']);
    }
}
