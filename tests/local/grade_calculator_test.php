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
 * Tests for the campaign grade.
 *
 * @package    mod_playerpile
 * @category   test
 * @copyright  2026 Jean Lúcio
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace mod_playerpile\local;

/**
 * Tests for grade_calculator: progress share, accuracy, level range and the date of the work behind the grade.
 *
 * @covers \mod_playerpile\local\grade_calculator
 */
final class grade_calculator_test extends \advanced_testcase {
    /**
     * An attempt row as grade() reads it.
     *
     * @param int $level Level.
     * @param int $phase Phase.
     * @param string $status Status.
     * @param int $time Time finished.
     * @param int $correct Right answers.
     * @param int $total Questions answered.
     * @return \stdClass
     */
    private static function attempt(
        int $level,
        int $phase,
        string $status,
        int $time,
        int $correct = 0,
        int $total = 0
    ): \stdClass {
        return (object)['attemptlevel' => $level, 'attemptphase' => $phase, 'status' => $status,
            'timefinished' => $time, 'questionscorrect' => $correct, 'questionstotal' => $total];
    }

    /**
     * No grade until an attempt is over; a loss alone is worth 0.
     *
     * @return void
     */
    public function test_no_grade_before_a_finished_attempt(): void {
        $playerpile = (object)['startlevel' => 1, 'endlevel' => 1, 'grade' => 100, 'considererrors' => 0];
        $this->assertNull(grade_calculator::grade($playerpile, []));
        $this->assertNull(grade_calculator::grade($playerpile, [self::attempt(1, 1, 'inprogress', 0)]));
        $this->assertSame(
            ['rawgrade' => 0.0, 'datesubmitted' => null],
            grade_calculator::grade($playerpile, [self::attempt(1, 1, 'lost', 50)])
        );
    }

    /**
     * Each phase counts once, and the date is the first win of the latest phase that added progress (CA12).
     *
     * @return void
     */
    public function test_share_of_phases_won(): void {
        $playerpile = (object)['startlevel' => 1, 'endlevel' => 1, 'grade' => 80, 'considererrors' => 0];
        $attempts = [
            self::attempt(1, 1, 'won', 100),
            self::attempt(1, 2, 'lost', 150),
            self::attempt(1, 2, 'won', 200),
            // Winning a phase again changes neither the grade nor its date.
            self::attempt(1, 2, 'won', 900),
            self::attempt(1, 3, 'abandoned', 950),
        ];
        $this->assertSame(['rawgrade' => 16.0, 'datesubmitted' => 200], grade_calculator::grade($playerpile, $attempts));
    }

    /**
     * Considering errors multiplies the progress by the accuracy, so it can only lower the grade.
     *
     * @return void
     */
    public function test_considering_errors(): void {
        $attempts = [self::attempt(1, 1, 'won', 100, 3, 4), self::attempt(1, 2, 'lost', 150, 1, 1)];
        $plain = (object)['startlevel' => 1, 'endlevel' => 1, 'grade' => 100, 'considererrors' => 0];
        $strict = (object)['startlevel' => 1, 'endlevel' => 1, 'grade' => 100, 'considererrors' => 1];

        $this->assertSame(10.0, grade_calculator::grade($plain, $attempts)['rawgrade']);
        $this->assertSame(8.0, grade_calculator::grade($strict, $attempts)['rawgrade']);
        // Without any question answered there is no accuracy to apply.
        $this->assertSame(10.0, grade_calculator::grade($strict, [self::attempt(1, 1, 'won', 100)])['rawgrade']);
    }

    /**
     * Only the phases won inside the level range count, out of the range's phases (CA22).
     *
     * @return void
     */
    public function test_level_range_bounds_the_campaign(): void {
        $attempts = [self::attempt(1, 10, 'won', 100), self::attempt(2, 1, 'won', 200), self::attempt(3, 1, 'won', 300)];
        $grade = fn(int $first, int $last): ?array => grade_calculator::grade((object)['startlevel' => $first,
            'endlevel' => $last, 'grade' => 100, 'considererrors' => 0], $attempts);

        $this->assertSame(['rawgrade' => 10.0, 'datesubmitted' => 100], $grade(1, 1));
        $this->assertSame(['rawgrade' => 10.0, 'datesubmitted' => 300], $grade(2, 3));
        $this->assertSame(['rawgrade' => 10.0, 'datesubmitted' => 200], $grade(2, 2));
        // Level 3 is outside 1-2: its win counts neither for the share nor for the date.
        $this->assertSame(['rawgrade' => 10.0, 'datesubmitted' => 200], $grade(1, 2));
        $this->assertSame(['rawgrade' => 0.0, 'datesubmitted' => null], $grade(5, 6));
    }

    /**
     * Distinct phases won, counted in the database, within the activity's level range and only for that student.
     *
     * @return void
     */
    public function test_phases_won(): void {
        global $DB;
        $this->resetAfterTest();
        $course = $this->getDataGenerator()->create_course();
        $instance = $this->getDataGenerator()->create_module('playerpile', ['course' => $course->id, 'endlevel' => 1,
            'secondchance' => 0]);
        $playerpile = $DB->get_record('playerpile', ['id' => $instance->id]);
        $student = $this->getDataGenerator()->create_and_enrol($course, 'student');
        $other = $this->getDataGenerator()->create_and_enrol($course, 'student');
        $generator = $this->getDataGenerator()->get_plugin_generator('mod_playerpile');

        $generator->play_phase($playerpile, (int)$student->id);
        $generator->play_phase($playerpile, (int)$student->id, false);
        $generator->play_phase($playerpile, (int)$student->id);
        $generator->play_phase($playerpile, (int)$other->id);

        $this->assertSame(2, grade_calculator::phases_won($playerpile, (int)$student->id));
        $this->assertSame(1, grade_calculator::phases_won($playerpile, (int)$other->id));
    }
}
