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
 * Tests for the pile rules (SCOPE section 4.1, CA02, CA03).
 *
 * @package    mod_playerpile
 * @category   test
 * @copyright  2026 Jean Lúcio
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \mod_playerpile\local\pile_rules
 */
final class pile_rules_test extends \basic_testcase {
    /**
     * A tile on top covering half of each of two tiles blocks both; taking it frees them (CA02).
     *
     * @return void
     */
    public function test_half_tile_overlap_blocks_until_the_top_tile_leaves(): void {
        $rules = new pile_rules([[0, 0, 0], [2, 0, 0], [1, 0, 1]], [0, 0, 1]);

        $this->assertFalse($rules->is_free(0));
        $this->assertFalse($rules->is_free(1));
        $this->assertTrue($rules->is_free(2));
        $this->assertTrue($rules->is_visible(0), 'Half of the tile is uncovered, so its figure shows.');

        $rules->take(2);

        $this->assertTrue($rules->is_free(0));
        $this->assertTrue($rules->is_free(1));
        $this->assertSame([0, 1], $rules->free_tiles());
    }

    /**
     * A tile covered on all four half-cells is blocked and hidden; a partly covered one shows its figure.
     *
     * @return void
     */
    public function test_fully_covered_tile_is_hidden(): void {
        $rules = new pile_rules([[0, 0, 0], [0, 0, 1], [3, 0, 0], [2, 0, 1]], [0, 1, 2, 3]);

        $this->assertFalse($rules->is_visible(0));
        $this->assertFalse($rules->is_free(2));
        $this->assertTrue($rules->is_visible(2));
    }

    /**
     * Three equal tiles vanish from the tray at once; other tiles stay in arrival order (CA03).
     *
     * @return void
     */
    public function test_three_equal_tiles_vanish(): void {
        $rules = new pile_rules(self::row(5), [4, 7, 4, 9, 4]);

        $this->assertNull($rules->take(0));
        $this->assertNull($rules->take(1));
        $this->assertNull($rules->take(2));
        $this->assertNull($rules->take(3));
        $this->assertSame(4, $rules->take(4));
        $this->assertSame([1, 3], $rules->tray());
        $this->assertSame([[7, 1], [9, 1]], $rules->tray_groups());
    }

    /**
     * Six tiles without a trio fill the tray; the extra slot gives a seventh (CA03).
     *
     * @return void
     */
    public function test_tray_fills_at_its_capacity(): void {
        $rules = new pile_rules(self::row(7), [0, 1, 2, 3, 4, 5, 6]);
        for ($i = 0; $i < 5; $i++) {
            $rules->take($i);
        }
        $this->assertFalse($rules->is_full());
        $rules->take(5);
        $this->assertTrue($rules->is_full());

        $rules->set_capacity(7);
        $this->assertFalse($rules->is_full());
    }

    /**
     * Restoring a tray tile puts it back on the board and blocks the tiles under it again.
     *
     * @return void
     */
    public function test_restore_puts_a_tile_back(): void {
        $rules = new pile_rules([[0, 0, 0], [0, 0, 1]], [0, 1]);
        $rules->take(1);
        $this->assertTrue($rules->is_free(0));

        $rules->restore(1);

        $this->assertSame([], $rules->tray());
        $this->assertTrue($rules->is_free(1));
        $this->assertFalse($rules->is_free(0));
        $this->assertFalse($rules->is_visible(0));
    }

    /**
     * Taking a blocked tile is a programming error.
     *
     * @return void
     */
    public function test_taking_a_blocked_tile_throws(): void {
        $rules = new pile_rules([[0, 0, 0], [0, 0, 1]], [0, 1]);

        $this->expectException(\coding_exception::class);
        $rules->take(0);
    }

    /**
     * Board and tray empty means the phase is cleared.
     *
     * @return void
     */
    public function test_cleared_when_board_and_tray_are_empty(): void {
        $rules = new pile_rules(self::row(3), [2, 2, 2]);
        $rules->take(0);
        $rules->take(1);
        $this->assertFalse($rules->is_cleared());
        $rules->take(2);
        $this->assertTrue($rules->is_cleared());
    }

    /**
     * A flat row of tiles that do not touch.
     *
     * @param int $n Tiles.
     * @return array
     */
    private static function row(int $n): array {
        $tiles = [];
        for ($i = 0; $i < $n; $i++) {
            $tiles[] = [$i * 2, 0, 0];
        }
        return $tiles;
    }
}
