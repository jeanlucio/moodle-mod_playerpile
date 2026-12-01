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
 * Grade of the campaign.
 *
 * @package    mod_playerpile
 * @copyright  2026 Jean Lúcio
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace mod_playerpile\local;

/**
 * Computes a student's campaign grade (SCOPE section 4.8).
 *
 * The grade is the share of the campaign's phases won, times the maximum grade. With "consider answers", it is also
 * multiplied by the share of right answers among every question answered (question trios and helps), so it can only
 * go down. Only the phases won inside the activity's current level range count, so moving the range recomputes everyone's
 * grade and phases won outside it count again if the range comes back to them.
 */
class grade_calculator {
    /**
     * A student's raw grade and the date of the work behind it, from their attempts.
     *
     * @param \stdClass $playerpile Activity instance (startlevel, endlevel, grade, considererrors).
     * @param \stdClass[] $attempts The student's attempts: attemptlevel, attemptphase, status, questionscorrect,
     *     questionstotal, timefinished.
     * @return array|null ['rawgrade' => float, 'datesubmitted' => int|null], or null when no attempt is over yet.
     */
    public static function grade(\stdClass $playerpile, array $attempts): ?array {
        $total = level_range::total_phases($playerpile);
        $firstwin = [];
        $finished = false;
        $correct = 0;
        $answered = 0;
        foreach ($attempts as $attempt) {
            $correct += (int)$attempt->questionscorrect;
            $answered += (int)$attempt->questionstotal;
            if ($attempt->status === 'won' || $attempt->status === 'lost') {
                $finished = true;
            }
            if ($attempt->status !== 'won' || !level_range::contains($playerpile, (int)$attempt->attemptlevel)) {
                continue;
            }
            $key = (int)$attempt->attemptlevel * 100 + (int)$attempt->attemptphase;
            $time = (int)$attempt->timefinished;
            if (!isset($firstwin[$key]) || $time < $firstwin[$key]) {
                $firstwin[$key] = $time;
            }
        }
        if (!$finished) {
            return null;
        }
        $share = min(1.0, count($firstwin) / $total);
        if (!empty($playerpile->considererrors) && $answered > 0) {
            $share *= $correct / $answered;
        }
        return [
            'rawgrade' => round($share * (float)$playerpile->grade, 5),
            // The latest phase whose first win added progress: winning a phase again changes nothing.
            'datesubmitted' => $firstwin ? max($firstwin) : null,
        ];
    }

    /**
     * How many phases of the campaign a student has won, within the activity's current level range.
     *
     * @param \stdClass $playerpile Activity instance.
     * @param int $userid Student.
     * @return int
     */
    public static function phases_won(\stdClass $playerpile, int $userid): int {
        global $DB;
        [$first, $last] = level_range::of($playerpile);
        return (int)$DB->get_field_sql(
            "SELECT COUNT(DISTINCT attemptlevel * 100 + attemptphase)
               FROM {playerpile_attempts}
              WHERE playerpileid = :ppid AND userid = :userid AND status = :won
                AND attemptlevel >= :first AND attemptlevel <= :last",
            ['ppid' => $playerpile->id, 'userid' => $userid, 'won' => 'won', 'first' => $first, 'last' => $last]
        );
    }
}
