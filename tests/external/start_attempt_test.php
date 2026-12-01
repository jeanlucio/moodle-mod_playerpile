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

/**
 * Tests for the start_attempt web service (CA01).
 *
 * @package    mod_playerpile
 * @category   test
 * @copyright  2026 Jean Lúcio
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \mod_playerpile\external\start_attempt
 */
final class start_attempt_test extends \advanced_testcase {
    /**
     * A student gets the first phase: layout, deal and an empty log, in the declared structure.
     *
     * @return void
     */
    public function test_student_starts_the_first_phase(): void {
        $this->resetAfterTest();
        $course = $this->getDataGenerator()->create_course();
        $cm = $this->getDataGenerator()->create_module('playerpile', ['course' => $course->id]);
        $student = $this->getDataGenerator()->create_and_enrol($course, 'student');
        $this->setUser($student);

        $result = external_api::clean_returnvalue(start_attempt::execute_returns(), start_attempt::execute($cm->cmid));

        $this->assertFalse($result['complete']);
        $this->assertSame(1, $result['level']);
        $this->assertSame(1, $result['phase']);
        $this->assertCount(count($result['tiles']), $result['figures']);
        $this->assertSame([], $result['events']);
    }

    /**
     * Without mod/playerpile:play no attempt starts, even for an enrolled user (CA01).
     *
     * @return void
     */
    public function test_play_capability_is_required(): void {
        global $DB;
        $this->resetAfterTest();
        $course = $this->getDataGenerator()->create_course();
        $cm = $this->getDataGenerator()->create_module('playerpile', ['course' => $course->id]);
        $student = $this->getDataGenerator()->create_and_enrol($course, 'student');
        $role = $DB->get_field('role', 'id', ['shortname' => 'student']);
        assign_capability('mod/playerpile:play', CAP_PROHIBIT, $role, \context_module::instance($cm->cmid));
        $this->setUser($student);

        $this->expectException(\required_capability_exception::class);
        start_attempt::execute($cm->cmid);
    }

    /**
     * A user not enrolled in the course cannot start an attempt.
     *
     * @return void
     */
    public function test_outsider_is_refused(): void {
        $this->resetAfterTest();
        $course = $this->getDataGenerator()->create_course();
        $cm = $this->getDataGenerator()->create_module('playerpile', ['course' => $course->id]);
        $this->setUser($this->getDataGenerator()->create_user());

        $this->expectException(\require_login_exception::class);
        start_attempt::execute($cm->cmid);
    }
}
