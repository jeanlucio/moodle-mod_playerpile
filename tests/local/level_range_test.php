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
 * Tests for the Campaign's level range.
 *
 * @package    mod_playerpile
 * @category   test
 * @copyright  2026 Jean Lúcio
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace mod_playerpile\local;

/**
 * Tests for level_range: the range kept valid, its phases and the first phase not won yet.
 *
 * @covers \mod_playerpile\local\level_range
 */
final class level_range_test extends \basic_testcase {
    /**
     * An activity with a range.
     *
     * @param int $first First level.
     * @param int $last Last level.
     * @return \stdClass
     */
    private static function pile(int $first, int $last): \stdClass {
        return (object)['startlevel' => $first, 'endlevel' => $last];
    }

    /**
     * The range stays inside 1 to 10 and in order, and gives its phases.
     *
     * @return void
     */
    public function test_range(): void {
        $this->assertSame([4, 6], level_range::of(self::pile(4, 6)));
        $this->assertSame([1, 10], level_range::of(self::pile(0, 12)));
        $this->assertSame([7, 7], level_range::of(self::pile(7, 3)));
        $this->assertSame([1, 10], level_range::of(new \stdClass()));
        $this->assertSame(30, level_range::total_phases(self::pile(4, 6)));
        $this->assertSame(10, level_range::total_phases(self::pile(5, 5)));
        $this->assertTrue(level_range::contains(self::pile(4, 6), 4));
        $this->assertTrue(level_range::contains(self::pile(4, 6), 6));
        $this->assertFalse(level_range::contains(self::pile(4, 6), 3));
        $this->assertFalse(level_range::contains(self::pile(4, 6), 7));
    }

    /**
     * The next phase is the first of the range not won, whatever was won outside it or further on.
     *
     * @return void
     */
    public function test_next_unwon(): void {
        $range = self::pile(4, 6);
        $this->assertSame(['level' => 4, 'phase' => 1], level_range::next_unwon($range, []));
        $this->assertSame(['level' => 5, 'phase' => 1], level_range::next_unwon($range, range(401, 410)));
        $this->assertSame(['level' => 4, 'phase' => 1], level_range::next_unwon($range, [101, 402, 503, 710]));
        $all = array_merge(range(401, 410), range(501, 510), range(601, 610));
        $this->assertNull(level_range::next_unwon($range, $all));
        $this->assertSame(['level' => 3, 'phase' => 1], level_range::next_unwon(self::pile(3, 6), $all));
    }
}
