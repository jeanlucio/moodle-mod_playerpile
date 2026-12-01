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
 * Tests for the custom completion rule.
 *
 * @package    mod_playerpile
 * @category   test
 * @copyright  2026 Jean Lúcio
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace mod_playerpile\completion;

/**
 * Tests for "win N phases": the rule's state, its description and the completion recorded at the end of a phase.
 *
 * @covers \mod_playerpile\completion\custom_completion
 * @covers \mod_playerpile\local\attempt_manager
 */
final class custom_completion_test extends \advanced_testcase {
    /**
     * Winning the required phases completes the activity in the database, with no task in between.
     *
     * @return void
     */
    public function test_win_n_phases(): void {
        global $CFG, $DB;
        require_once($CFG->libdir . '/completionlib.php');
        require_once($CFG->dirroot . '/mod/playerpile/lib.php');
        $this->resetAfterTest();
        $course = $this->getDataGenerator()->create_course(['enablecompletion' => 1]);
        $instance = $this->getDataGenerator()->create_module('playerpile', ['course' => $course->id,
            'completion' => COMPLETION_TRACKING_AUTOMATIC, 'completionphases' => 2]);
        $student = $this->getDataGenerator()->create_and_enrol($course, 'student');
        $playerpile = $DB->get_record('playerpile', ['id' => $instance->id]);
        $generator = $this->getDataGenerator()->get_plugin_generator('mod_playerpile');
        $cm = \cm_info::create(get_coursemodule_from_id('playerpile', $instance->cmid));
        $completion = new \completion_info($course);

        $this->assertSame(['completionphases' => 2], $cm->customdata['customcompletionrules']);
        $this->assertSame(['Win at least 2 phase(s)'], playerpile_get_completion_active_rule_descriptions($cm));

        $generator->play_phase($playerpile, (int)$student->id);
        $rule = new custom_completion($cm, (int)$student->id);
        $this->assertSame(COMPLETION_INCOMPLETE, $rule->get_state('completionphases'));
        $this->assertSame(COMPLETION_INCOMPLETE, (int)$completion->get_data($cm, false, (int)$student->id)->completionstate);

        $generator->play_phase($playerpile, (int)$student->id);
        $this->assertSame(COMPLETION_COMPLETE, $rule->get_state('completionphases'));
        $this->assertSame(COMPLETION_COMPLETE, (int)$completion->get_data($cm, false, (int)$student->id)->completionstate);
        $this->assertSame(['completionphases' => 'Win at least 2 phase(s)'], $rule->get_custom_rule_descriptions());
        $this->assertContains('completionphases', $rule->get_sort_order());
    }

    /**
     * Without automatic tracking the rule is not offered to core.
     *
     * @return void
     */
    public function test_rule_needs_automatic_tracking(): void {
        $this->resetAfterTest();
        $course = $this->getDataGenerator()->create_course(['enablecompletion' => 1]);
        $instance = $this->getDataGenerator()->create_module('playerpile', ['course' => $course->id,
            'completion' => COMPLETION_TRACKING_MANUAL, 'completionphases' => 2]);
        $cm = \cm_info::create(get_coursemodule_from_id('playerpile', $instance->cmid));

        $this->assertEmpty($cm->customdata['customcompletionrules'] ?? []);
    }
}
