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
 * Tests for the attempt events.
 *
 * @package    mod_playerpile
 * @category   test
 * @copyright  2026 Jean Lúcio
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace mod_playerpile\event;

/**
 * Tests that starting and finishing a phase are logged with the attempt, the student, the phase and the result.
 *
 * @covers \mod_playerpile\event\attempt_started
 * @covers \mod_playerpile\event\attempt_finished
 */
final class events_test extends \advanced_testcase {
    /**
     * A new phase triggers attempt_started once (not on resume) and its end triggers attempt_finished.
     *
     * @return void
     */
    public function test_attempt_events(): void {
        global $DB;
        $this->resetAfterTest();
        $course = $this->getDataGenerator()->create_course();
        $instance = $this->getDataGenerator()->create_module('playerpile', ['course' => $course->id]);
        $student = $this->getDataGenerator()->create_and_enrol($course, 'student');
        $playerpile = $DB->get_record('playerpile', ['id' => $instance->id]);
        $context = \context_module::instance($instance->cmid);

        $sink = $this->redirectEvents();
        $attempt = \mod_playerpile\local\attempt_manager::start($playerpile, (int)$student->id);
        \mod_playerpile\local\attempt_manager::start($playerpile, (int)$student->id);
        $started = array_values(array_filter($sink->get_events(), fn($e): bool => $e instanceof attempt_started));
        $sink->clear();

        $this->assertCount(1, $started);
        $this->assertSame((int)$attempt->id, (int)$started[0]->objectid);
        $this->assertSame((int)$student->id, (int)$started[0]->relateduserid);
        $this->assertSame($context->id, $started[0]->get_context()->id);
        $this->assertSame(['level' => 1, 'phase' => 1], $started[0]->other);
        $this->assertStringContainsString('level 1 phase 1', $started[0]->get_description());
        $this->assertInstanceOf(\moodle_url::class, $started[0]->get_url());

        $this->getDataGenerator()->get_plugin_generator('mod_playerpile')->play_phase($playerpile, (int)$student->id);
        $finished = array_values(array_filter($sink->get_events(), fn($e): bool => $e instanceof attempt_finished));
        $sink->close();

        $this->assertCount(1, $finished);
        $this->assertSame((int)$attempt->id, (int)$finished[0]->objectid);
        $this->assertSame(['level' => 1, 'phase' => 1, 'status' => 'won'], $finished[0]->other);
        $this->assertStringContainsString('won', $finished[0]->get_description());
    }
}
