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

namespace mod_playerpile\local;

/**
 * Tests for the campaign layouts (SCOPE section 4.6, CA10).
 *
 * @package    mod_playerpile
 * @category   test
 * @copyright  2026 Jean Lúcio
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \mod_playerpile\local\layout_repository
 */
final class layout_repository_test extends \basic_testcase {
    /**
     * The file holds 100 phases that fit the stage, with a tile count multiple of 3 and supported layers.
     *
     * @return void
     */
    public function test_every_phase_fits_and_is_well_formed(): void {
        $phases = layout_repository::all_phases();
        $this->assertCount(100, $phases);
        foreach ($phases as $p) {
            $where = "L{$p['level']}P{$p['phase']}";
            $this->assertSame(0, count($p['tiles']) % 3, $where);
            $this->assertSame($p['count'], count($p['tiles']), $where);
            $cells = [];
            $maxx = 0;
            $maxy = 0;
            foreach ($p['tiles'] as [$x, $y, $z]) {
                $maxx = max($maxx, $x + 2);
                $maxy = max($maxy, $y + 2);
                foreach ([[0, 0], [1, 0], [0, 1], [1, 1]] as [$dx, $dy]) {
                    $key = ($x + $dx) . ',' . ($y + $dy) . ',' . $z;
                    $this->assertArrayNotHasKey($key, $cells, "$where: overlap in a layer");
                    $cells[$key] = true;
                }
            }
            $this->assertLessThanOrEqual(14, $maxx, "$where: more than 7 columns");
            $this->assertLessThanOrEqual(16, $maxy, "$where: more than 8 rows");
            foreach ($p['tiles'] as [$x, $y, $z]) {
                foreach ($z > 0 ? [[0, 0], [1, 0], [0, 1], [1, 1]] : [] as [$dx, $dy]) {
                    $this->assertArrayHasKey(
                        ($x + $dx) . ',' . ($y + $dy) . ',' . ($z - 1),
                        $cells,
                        "$where: tile without support"
                    );
                }
            }
        }
    }

    /**
     * Difficulty rises inside each level, and each level starts easier than the previous one ended (sawtooth).
     *
     * @return void
     */
    public function test_sawtooth_curve(): void {
        $previouslast = null;
        for ($level = 1; $level <= layout_repository::LEVELS; $level++) {
            $rates = [];
            for ($phase = 1; $phase <= layout_repository::PHASES; $phase++) {
                $rates[] = layout_repository::get_phase($level, $phase)['winrate'];
            }
            for ($i = 1; $i < count($rates); $i++) {
                $this->assertLessThanOrEqual($rates[$i - 1], $rates[$i], "Level {$level} phase " . ($i + 1));
            }
            if ($previouslast !== null) {
                $this->assertGreaterThan($previouslast, $rates[0], "Level {$level} phase 1");
            }
            $previouslast = end($rates);
        }
    }

    /**
     * Asking for a phase outside the campaign is a programming error.
     *
     * @return void
     */
    public function test_unknown_phase_throws(): void {
        $this->expectException(\coding_exception::class);
        layout_repository::get_phase(11, 1);
    }
}
