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
 * Tests for the instance callbacks in lib.php.
 *
 * @package    mod_playerpile
 * @category   test
 * @copyright  2026 Jean Lúcio
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace mod_playerpile;

/**
 * Tests for creating, updating and deleting a playerpile instance through the real course APIs.
 *
 * @covers ::playerpile_add_instance
 * @covers ::playerpile_clean_gradepass
 * @covers ::playerpile_update_instance
 * @covers ::playerpile_delete_instance
 * @covers ::playerpile_get_coursemodule_info
 * @covers ::playerpile_reset_userdata
 */
final class lib_instance_test extends \advanced_testcase {
    #[\Override]
    protected function setUp(): void {
        global $CFG;
        parent::setUp();
        $this->resetAfterTest();
        require_once($CFG->dirroot . '/course/lib.php');
        require_once($CFG->dirroot . '/mod/playerpile/lib.php');
    }

    /**
     * Adding an instance stores the row and the course module info exposes its name.
     *
     * @return void
     */
    public function test_add_instance_and_course_module_info(): void {
        global $DB;

        $course = $this->getDataGenerator()->create_course();
        $instance = $this->getDataGenerator()->create_module('playerpile', ['course' => $course->id, 'name' => 'First']);

        $this->assertTrue($DB->record_exists('playerpile', ['id' => $instance->id, 'course' => $course->id]));

        $cm = get_coursemodule_from_instance('playerpile', $instance->id, $course->id, false, MUST_EXIST);
        $info = playerpile_get_coursemodule_info($cm);
        $this->assertSame('First', $info->name);
    }

    /**
     * An empty "grade to pass", sent by the form as null, is stored as 0 on create and on update.
     *
     * @return void
     */
    public function test_empty_gradepass_is_stored_as_zero(): void {
        global $DB;
        $course = $this->getDataGenerator()->create_course();
        $instance = $this->getDataGenerator()->create_module('playerpile', ['course' => $course->id, 'gradepass' => null]);
        $this->assertSame(0.0, (float)$DB->get_field('playerpile', 'gradepass', ['id' => $instance->id]));

        $DB->set_field('playerpile', 'gradepass', 30, ['id' => $instance->id]);
        playerpile_update_instance((object)['instance' => $instance->id, 'gradepass' => null]);
        $this->assertSame(0.0, (float)$DB->get_field('playerpile', 'gradepass', ['id' => $instance->id]));
    }

    /**
     * Updating an instance changes the stored name and bumps timemodified.
     *
     * @return void
     */
    public function test_update_instance(): void {
        global $DB;

        $course = $this->getDataGenerator()->create_course();
        $instance = $this->getDataGenerator()->create_module('playerpile', ['course' => $course->id]);
        $DB->set_field('playerpile', 'timemodified', 1, ['id' => $instance->id]);

        $result = playerpile_update_instance((object)['instance' => $instance->id, 'name' => 'Renamed']);

        $this->assertTrue($result);
        $record = $DB->get_record('playerpile', ['id' => $instance->id], '*', MUST_EXIST);
        $this->assertSame('Renamed', $record->name);
        $this->assertGreaterThan(1, (int)$record->timemodified);
    }

    /**
     * Deleting the course module removes the instance row; the other course keeps its own.
     *
     * @return void
     */
    public function test_delete_course_module_removes_only_its_instance(): void {
        global $DB;

        $course = $this->getDataGenerator()->create_course();
        $other = $this->getDataGenerator()->create_course();
        $instance = $this->getDataGenerator()->create_module('playerpile', ['course' => $course->id]);
        $kept = $this->getDataGenerator()->create_module('playerpile', ['course' => $other->id]);

        $cm = get_coursemodule_from_instance('playerpile', $instance->id, $course->id, false, MUST_EXIST);
        self::delete_module($course, (int)$cm->id);

        $this->assertFalse($DB->record_exists('playerpile', ['id' => $instance->id]));
        $this->assertTrue($DB->record_exists('playerpile', ['id' => $kept->id]));
    }

    /**
     * Deleting an instance that does not exist reports failure instead of throwing.
     *
     * @return void
     */
    public function test_delete_instance_unknown_id(): void {
        $this->assertFalse(playerpile_delete_instance(999999));
    }

    /**
     * Deleting the activity deletes its attempts and leaves other activities' attempts alone.
     *
     * @return void
     */
    public function test_delete_instance_removes_attempts(): void {
        global $DB;
        $this->resetAfterTest();
        $course = $this->getDataGenerator()->create_course();
        $a = $this->getDataGenerator()->create_module('playerpile', ['course' => $course->id]);
        $b = $this->getDataGenerator()->create_module('playerpile', ['course' => $course->id]);
        $student = $this->getDataGenerator()->create_and_enrol($course, 'student');
        foreach ([$a, $b] as $instance) {
            \mod_playerpile\local\attempt_manager::start($DB->get_record('playerpile', ['id' => $instance->id]), (int)$student->id);
        }

        self::delete_module($course, (int)$a->cmid);

        $this->assertSame(0, $DB->count_records('playerpile_attempts', ['playerpileid' => $a->id]));
        $this->assertSame(1, $DB->count_records('playerpile_attempts', ['playerpileid' => $b->id]));
    }

    /**
     * Resetting a course through core deletes its attempts only when the box is ticked, and never another course's.
     *
     * @return void
     */
    public function test_course_reset_deletes_attempts(): void {
        global $CFG, $DB;
        require_once($CFG->dirroot . '/course/lib.php');
        $this->resetAfterTest();
        $course = $this->getDataGenerator()->create_course();
        $other = $this->getDataGenerator()->create_course();
        $student = $this->getDataGenerator()->create_and_enrol($course, 'student');
        $this->getDataGenerator()->enrol_user($student->id, $other->id, 'student');
        foreach ([$course, $other] as $c) {
            $instance = $this->getDataGenerator()->create_module('playerpile', ['course' => $c->id]);
            \mod_playerpile\local\attempt_manager::start($DB->get_record('playerpile', ['id' => $instance->id]), (int)$student->id);
        }

        reset_course_userdata((object)['id' => $course->id, 'courseid' => $course->id, 'reset_playerpile_attempts' => 0]);
        $this->assertSame(2, $DB->count_records('playerpile_attempts'));

        reset_course_userdata((object)['id' => $course->id, 'courseid' => $course->id, 'reset_playerpile_attempts' => 1]);
        $this->assertSame(1, $DB->count_records('playerpile_attempts'));
        $remaining = $DB->get_record('playerpile_attempts', []);
        $this->assertSame((int)$other->id, (int)$DB->get_field('playerpile', 'course', ['id' => $remaining->playerpileid]));
    }

    /**
     * Deletes a course module the way the running core version does.
     *
     * course_delete_module() is deprecated since Moodle 5.2 (MDL-86856) in favour of cmactions::delete(), which does
     * not exist before 5.2.
     *
     * @param \stdClass $course The course.
     * @param int $cmid The course module.
     * @return void
     */
    private static function delete_module(\stdClass $course, int $cmid): void {
        if (method_exists(\core_courseformat\local\cmactions::class, 'delete')) {
            (new \core_courseformat\local\cmactions($course))->delete($cmid);
        } else {
            course_delete_module($cmid);
        }
    }
}
