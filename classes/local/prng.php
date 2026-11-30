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
 * Seeded pseudo-random generator shared with the JavaScript side.
 *
 * @package    mod_playerpile
 * @copyright  2026 Jean Lúcio
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace mod_playerpile\local;

/**
 * Seeded mulberry32, a bit-for-bit mirror of tools/layouts/lib/prng.js (and of mod_playerpuzzle's prng).
 *
 * The deal generator and the replay must draw the same numbers as the JavaScript tools and client for a given seed,
 * so the two sides reach the same board. The vectors in tests/fixtures/engine_vectors.json pin that down.
 */
class prng {
    /**
     * Creates a seeded generator.
     *
     * @param int $seed Any integer; masked to an unsigned 32-bit value, like `>>> 0` in JavaScript.
     * @return \Closure A no-argument closure returning a float in [0, 1).
     */
    public static function create(int $seed): \Closure {
        $state = $seed & 0xFFFFFFFF;

        return function () use (&$state): float {
            $state = ($state + 0x6D2B79F5) & 0xFFFFFFFF;
            $a = $state;
            $t = self::imul32($a ^ ($a >> 15), 1 | $a);
            $t = ((($t + self::imul32($t ^ ($t >> 7), 61 | $t)) & 0xFFFFFFFF) ^ $t) & 0xFFFFFFFF;
            return (($t ^ ($t >> 14)) & 0xFFFFFFFF) / 4294967296.0;
        };
    }

    /**
     * Draws an integer in [0, $n), the only way the generator picks an index (prng.pick() in JavaScript).
     *
     * @param \Closure $rng Generator made by create().
     * @param int $n Upper bound, exclusive.
     * @return int
     */
    public static function pick(\Closure $rng, int $n): int {
        return (int)floor($rng() * $n);
    }

    /**
     * 32-bit multiplication with wraparound, like JavaScript's Math.imul().
     *
     * The operands are split into 16-bit halves: multiplying two values close to 0xFFFFFFFF directly could exceed
     * PHP_INT_MAX and turn into a float, losing the low bits the algorithm depends on.
     *
     * @param int $a First operand, already masked to 32 bits.
     * @param int $b Second operand, already masked to 32 bits.
     * @return int The low 32 bits of $a * $b.
     */
    private static function imul32(int $a, int $b): int {
        $ah = ($a >> 16) & 0xFFFF;
        $al = $a & 0xFFFF;
        $bh = ($b >> 16) & 0xFFFF;
        $bl = $b & 0xFFFF;

        $result = ($al * $bl) + ((($ah * $bl + $al * $bh) & 0xFFFF) << 16);
        return $result & 0xFFFFFFFF;
    }
}
