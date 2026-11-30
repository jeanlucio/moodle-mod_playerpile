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
 * Backup and restore tests for mod_playerpile.
 *
 * @package    mod_playerpile
 * @category   test
 * @copyright  2026 Jean Lúcio
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace mod_playerpile;

use core_courseformat\local\cmactions;

/**
 * Tests that duplicating a playerpile activity goes through a full backup and restore.
 *
 * @covers \backup_playerpile_activity_structure_step
 * @covers \restore_playerpile_activity_structure_step
 */
final class backup_restore_test extends \advanced_testcase {
    /**
     * Duplicating copies the instance, renames the copy and registers the context mapping.
     *
     * A restore step that returns its paths without prepare_activity_structure() leaves the
     * old-to-new context mapping unset, and duplicating then throws unknown_context_mapping.
     *
     * @return void
     */
    public function test_duplicate_activity(): void {
        global $CFG, $DB;
        require_once($CFG->dirroot . '/course/lib.php');
        require_once($CFG->dirroot . '/mod/playerpile/lib.php');

        $this->resetAfterTest();
        $this->setAdminUser();

        $course = $this->getDataGenerator()->create_course();
        $instance = $this->getDataGenerator()->create_module('playerpile', ['course' => $course->id, 'name' => 'Original']);
        $cm = get_coursemodule_from_instance('playerpile', $instance->id, $course->id, false, MUST_EXIST);

        // Core's duplicate_module() is deprecated since Moodle 5.2 (MDL-86858), replaced by
        // cmactions::duplicate(), which does not exist before 5.2.
        if (method_exists(cmactions::class, 'duplicate')) {
            $newcm = (new cmactions($course))->duplicate($cm->id);
        } else {
            $newcm = duplicate_module($course, $cm);
        }

        $this->assertNotNull($newcm);
        $this->assertNotSame((int)$cm->id, (int)$newcm->id);
        $this->assertStringContainsString('(copy)', $newcm->name);
        $this->assertSame(2, $DB->count_records('playerpile', ['course' => $course->id]));
    }
}
