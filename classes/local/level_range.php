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
 * The range of levels a Campaign plays.
 *
 * @package    mod_playerpile
 * @copyright  2026 Jean Lúcio
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace mod_playerpile\local;

/**
 * The teacher's level range (startlevel to endlevel, SCOPE sections 4.6 and 4.8), in one place for the progression,
 * the grade, the completion rule and the report.
 *
 * Level n is always the same layout and the same scenery in any activity. Only the phases won inside the range
 * count, and the next phase is the first one of the range not won yet: when the teacher moves the range, a student
 * who had gone further still plays the phases the range now adds, instead of skipping them and never finishing.
 */
class level_range {
    /**
     * The activity's first and last level, kept inside 1 to 10 and in order.
     *
     * @param \stdClass $playerpile Activity instance.
     * @return int[] [first, last]
     */
    public static function of(\stdClass $playerpile): array {
        $first = max(1, min(layout_repository::LEVELS, (int)($playerpile->startlevel ?? 1)));
        $last = max($first, min(layout_repository::LEVELS, (int)($playerpile->endlevel ?? layout_repository::LEVELS)));
        return [$first, $last];
    }

    /**
     * Whether a level is part of the Campaign.
     *
     * @param \stdClass $playerpile Activity instance.
     * @param int $level Level.
     * @return bool
     */
    public static function contains(\stdClass $playerpile, int $level): bool {
        [$first, $last] = self::of($playerpile);
        return $level >= $first && $level <= $last;
    }

    /**
     * Phases of the Campaign.
     *
     * @param \stdClass $playerpile Activity instance.
     * @return int
     */
    public static function total_phases(\stdClass $playerpile): int {
        [$first, $last] = self::of($playerpile);
        return ($last - $first + 1) * layout_repository::PHASES;
    }

    /**
     * The first phase of the Campaign not won yet.
     *
     * @param \stdClass $playerpile Activity instance.
     * @param int[] $won Phases won, as level * 100 + phase (any level; those outside the range are ignored).
     * @return array|null ['level' => int, 'phase' => int], or null when every phase of the range is won.
     */
    public static function next_unwon(\stdClass $playerpile, array $won): ?array {
        $won = array_flip($won);
        [$first, $last] = self::of($playerpile);
        for ($level = $first; $level <= $last; $level++) {
            for ($phase = 1; $phase <= layout_repository::PHASES; $phase++) {
                if (!isset($won[$level * 100 + $phase])) {
                    return ['level' => $level, 'phase' => $phase];
                }
            }
        }
        return null;
    }
}
