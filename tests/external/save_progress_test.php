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
use mod_playerpile\local\layout_repository;
use mod_playerpile\local\attempt_manager;
use mod_playerpile\local\pile_rules;

/**
 * Tests for the save_progress web service.
 *
 * @package    mod_playerpile
 * @category   test
 * @copyright  2026 Jean Lúcio
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \mod_playerpile\external\save_progress
 */
final class save_progress_test extends \advanced_testcase {
    /**
     * A tap on a free tile is stored; the same attempt through another activity's cmid is refused.
     *
     * @return void
     */
    public function test_checkpoint_and_instance_binding(): void {
        $this->resetAfterTest();
        $course = $this->getDataGenerator()->create_course();
        $cm = $this->getDataGenerator()->create_module('playerpile', ['course' => $course->id]);
        $cm2 = $this->getDataGenerator()->create_module('playerpile', ['course' => $course->id]);
        $student = $this->getDataGenerator()->create_and_enrol($course, 'student');
        $this->setUser($student);
        $start = start_attempt::execute($cm->cmid);
        $phase = layout_repository::get_phase(1, 1);
        $free = (new pile_rules($phase['tiles'], $start['figures']))->free_tiles()[0];
        $events = [['t' => 'take', 'i' => $free, 'b' => '', 'via' => '']];

        $result = external_api::clean_returnvalue(
            save_progress::execute_returns(),
            save_progress::execute($cm->cmid, $start['attemptid'], 0, $events)
        );

        $this->assertSame(1, $result['eventoffset']);
        $this->assertSame('playing', $result['status']);
        $this->assertSame($start['figures'], $result['figures']);
        $this->expectExceptionMessage(get_string('attemptgone', 'mod_playerpile'));
        save_progress::execute($cm2->cmid, $start['attemptid'], 1, []);
    }
}
