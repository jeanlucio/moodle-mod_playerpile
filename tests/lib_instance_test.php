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
 * @covers ::playerpile_update_instance
 * @covers ::playerpile_delete_instance
 * @covers ::playerpile_get_coursemodule_info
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
        course_delete_module($cm->id);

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
}
