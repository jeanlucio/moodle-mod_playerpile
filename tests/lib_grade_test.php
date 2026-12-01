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
 * Tests for the gradebook callbacks in lib.php.
 *
 * @package    mod_playerpile
 * @category   test
 * @copyright  2026 Jean Lúcio
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace mod_playerpile;

/**
 * Tests for the grade item, the grades sent at the end of a phase and their recompute when a setting changes.
 *
 * @covers ::playerpile_grade_item_update
 * @covers ::playerpile_update_grades
 * @covers ::playerpile_update_instance
 * @covers \mod_playerpile\local\attempt_manager
 */
final class lib_grade_test extends \advanced_testcase {
    /** @var \stdClass Course. */
    private \stdClass $course;

    /** @var \stdClass Student. */
    private \stdClass $student;

    #[\Override]
    protected function setUp(): void {
        global $CFG;
        parent::setUp();
        $this->resetAfterTest();
        require_once($CFG->dirroot . '/mod/playerpile/lib.php');
        require_once($CFG->libdir . '/gradelib.php');
        $this->course = $this->getDataGenerator()->create_course();
        $this->student = $this->getDataGenerator()->create_and_enrol($this->course, 'student');
    }

    /**
     * An activity, as stored.
     *
     * @param array $settings Settings.
     * @return \stdClass
     */
    private function create(array $settings): \stdClass {
        global $DB;
        $instance = $this->getDataGenerator()->create_module('playerpile', ['course' => $this->course->id] + $settings);
        return $DB->get_record('playerpile', ['id' => $instance->id], '*', MUST_EXIST);
    }

    /**
     * The activity's grade item.
     *
     * @param \stdClass $playerpile Activity.
     * @return \grade_item
     */
    private function item(\stdClass $playerpile): \grade_item {
        return \grade_item::fetch(['itemtype' => 'mod', 'itemmodule' => 'playerpile', 'iteminstance' => $playerpile->id,
            'itemnumber' => 0, 'courseid' => $this->course->id]);
    }

    /**
     * The student's grade record, or null.
     *
     * @param \stdClass $playerpile Activity.
     * @return \grade_grade|null
     */
    private function grade(\stdClass $playerpile): ?\grade_grade {
        $grade = \grade_grade::fetch(['itemid' => $this->item($playerpile)->id, 'userid' => $this->student->id]);
        return $grade ?: null;
    }

    /**
     * The grade item takes the maximum grade and the grade to pass, which grade_update() alone would drop.
     *
     * @return void
     */
    public function test_grade_item_has_gradepass(): void {
        $playerpile = $this->create(['grade' => 50, 'gradepass' => 20]);
        $item = $this->item($playerpile);

        $this->assertSame(50.0, (float)$item->grademax);
        $this->assertSame(20.0, (float)$item->gradepass);
    }

    /**
     * Finishing a phase records the grade and the date the phase behind it was won (CA12).
     *
     * @return void
     */
    public function test_finishing_a_phase_records_the_grade(): void {
        global $DB;
        $playerpile = $this->create(['grade' => 50, 'endlevel' => 1, 'secondchance' => 0]);
        $generator = $this->getDataGenerator()->get_plugin_generator('mod_playerpile');

        $generator->play_phase($playerpile, (int)$this->student->id, false);
        $this->assertSame(0.0, (float)$this->grade($playerpile)->rawgrade);

        $generator->play_phase($playerpile, (int)$this->student->id);
        $generator->play_phase($playerpile, (int)$this->student->id);
        $grade = $this->grade($playerpile);
        $this->assertSame(10.0, (float)$grade->rawgrade);
        $won = $DB->get_records('playerpile_attempts', ['playerpileid' => $playerpile->id, 'status' => 'won'], 'id DESC');
        $this->assertEquals((int)reset($won)->timefinished, $grade->get_datesubmitted());
    }

    /**
     * Changing the level range or "consider errors" recomputes the grades already recorded.
     *
     * @return void
     */
    public function test_changing_a_grade_setting_recomputes(): void {
        global $DB;
        $playerpile = $this->create(['grade' => 100, 'endlevel' => 2]);
        $generator = $this->getDataGenerator()->get_plugin_generator('mod_playerpile');
        $generator->play_phase($playerpile, (int)$this->student->id);
        $this->assertSame(5.0, (float)$this->grade($playerpile)->rawgrade);

        playerpile_update_instance((object)['instance' => $playerpile->id, 'endlevel' => 1]);
        $this->assertSame(10.0, (float)$this->grade($playerpile)->rawgrade);

        // One question answered wrong in the attempt: considering errors brings the grade to 0.
        $DB->set_field('playerpile_attempts', 'questionstotal', 1, ['playerpileid' => $playerpile->id]);
        playerpile_update_instance((object)['instance' => $playerpile->id, 'considererrors' => 1]);
        $this->assertSame(0.0, (float)$this->grade($playerpile)->rawgrade);
    }

    /**
     * An activity without grade has no grade item to fill.
     *
     * @return void
     */
    public function test_no_grade(): void {
        $playerpile = $this->create(['grade' => 0]);
        $this->assertFalse(\grade_item::fetch(['itemtype' => 'mod', 'itemmodule' => 'playerpile',
            'iteminstance' => $playerpile->id, 'courseid' => $this->course->id]));
    }
}
