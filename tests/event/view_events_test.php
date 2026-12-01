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
 * Tests for the view events.
 *
 * @package    mod_playerpile
 * @category   test
 * @copyright  2026 Jean Lúcio
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace mod_playerpile\event;

/**
 * Tests that viewing an activity and the list of activities are logged in the right context.
 *
 * @covers \mod_playerpile\event\course_module_viewed
 * @covers \mod_playerpile\event\course_module_instance_list_viewed
 */
final class view_events_test extends \advanced_testcase {
    /**
     * Both events carry their context, the activity and a name and description.
     *
     * @return void
     */
    public function test_view_events(): void {
        $this->resetAfterTest();
        $course = $this->getDataGenerator()->create_course();
        $instance = $this->getDataGenerator()->create_module('playerpile', ['course' => $course->id]);
        $context = \context_module::instance($instance->cmid);
        $sink = $this->redirectEvents();

        course_module_viewed::create(['objectid' => $instance->id, 'context' => $context])->trigger();
        course_module_instance_list_viewed::create(['context' => \context_course::instance($course->id)])->trigger();

        [$viewed, $list] = $sink->get_events();
        $this->assertInstanceOf(course_module_viewed::class, $viewed);
        $this->assertSame((int)$instance->id, (int)$viewed->objectid);
        $this->assertSame($context->id, $viewed->contextid);
        $this->assertSame('playerpile', $viewed->objecttable);
        $this->assertInstanceOf(course_module_instance_list_viewed::class, $list);
        $this->assertSame((int)$course->id, (int)$list->courseid);
        foreach ([$viewed, $list] as $event) {
            $this->assertNotEmpty($event->get_name());
            $this->assertNotEmpty($event->get_description());
        }
    }
}
