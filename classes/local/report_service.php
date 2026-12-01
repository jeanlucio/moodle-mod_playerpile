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
 * The teacher's report and the student's progress in the Lobby.
 *
 * @package    mod_playerpile
 * @copyright  2026 Jean Lúcio
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace mod_playerpile\local;

/**
 * Summarises students' campaigns from their attempts (SCOPE section 4.8).
 *
 * Everything is loaded in one query per table for the whole list of students and grouped in PHP. Phases won above
 * the activity's current number of levels do not count, as in the grade.
 */
class report_service {
    /**
     * One student's progress, for the Lobby.
     *
     * @param \stdClass $playerpile Activity instance.
     * @param int $userid Student.
     * @return array ['won' => int, 'total' => int, 'percent' => int, 'next' => array|null, 'attemptsleft' => int|null]
     */
    public static function progress(\stdClass $playerpile, int $userid): array {
        $total = self::total_phases($playerpile);
        $won = grade_calculator::phases_won($playerpile, $userid);
        return [
            'won' => $won,
            'total' => $total,
            'percent' => (int)floor(100 * $won / $total),
            'next' => attempt_manager::next_phase($playerpile, $userid),
            'attemptsleft' => attempt_manager::attempts_left($playerpile, $userid),
        ];
    }

    /**
     * Report rows for a list of students, in the order given.
     *
     * @param \stdClass $playerpile Activity instance.
     * @param int[] $userids Students.
     * @return array Keyed by user id: next (array|null), phaseswon, wins, losses, correct, answered, helps (keyed by
     *     help name), cards (distinct information cards opened).
     */
    public static function rows(\stdClass $playerpile, array $userids): array {
        global $DB;
        if (!$userids) {
            return [];
        }
        $levels = max(1, min(layout_repository::LEVELS, (int)$playerpile->levels));
        $rows = [];
        foreach ($userids as $userid) {
            $rows[(int)$userid] = [
                'best' => 0,
                'won' => [],
                'wins' => 0,
                'losses' => 0,
                'correct' => 0,
                'answered' => 0,
                'helps' => array_fill_keys(replay::BOOSTERS, 0),
                'cards' => 0,
            ];
        }
        [$insql, $params] = $DB->get_in_or_equal(array_keys($rows), SQL_PARAMS_NAMED);
        $params['ppid'] = $playerpile->id;
        $attempts = $DB->get_recordset_select(
            'playerpile_attempts',
            "playerpileid = :ppid AND userid {$insql}",
            $params,
            'id ASC',
            'id, userid, attemptlevel, attemptphase, status, questionscorrect, questionstotal, eventlog'
        );
        foreach ($attempts as $attempt) {
            $row = &$rows[(int)$attempt->userid];
            $row['correct'] += (int)$attempt->questionscorrect;
            $row['answered'] += (int)$attempt->questionstotal;
            foreach (event_log::decode($attempt->eventlog) as $event) {
                if (($event['t'] ?? '') === 'boost' && isset($row['helps'][$event['b'] ?? ''])) {
                    $row['helps'][$event['b']]++;
                }
            }
            if ($attempt->status === 'lost') {
                $row['losses']++;
            } else if ($attempt->status === 'won') {
                $row['wins']++;
                $key = (int)$attempt->attemptlevel * 100 + (int)$attempt->attemptphase;
                $row['best'] = max($row['best'], $key);
                if ((int)$attempt->attemptlevel <= $levels) {
                    $row['won'][$key] = true;
                }
            }
            unset($row);
        }
        $attempts->close();
        $cards = $DB->get_records_sql_menu(
            "SELECT a.userid, COUNT(DISTINCT ac.cardid)
               FROM {playerpile_attempt_cards} ac
               JOIN {playerpile_attempts} a ON a.id = ac.attemptid
              WHERE a.playerpileid = :ppid AND a.userid {$insql}
           GROUP BY a.userid",
            $params
        );
        $out = [];
        foreach ($rows as $userid => $row) {
            $out[$userid] = [
                'next' => attempt_manager::next_after($playerpile, $row['best']),
                'phaseswon' => count($row['won']),
                'wins' => $row['wins'],
                'losses' => $row['losses'],
                'correct' => $row['correct'],
                'answered' => $row['answered'],
                'helps' => $row['helps'],
                'cards' => (int)($cards[$userid] ?? 0),
            ];
        }
        return $out;
    }

    /**
     * Phases of the campaign at the activity's current number of levels.
     *
     * @param \stdClass $playerpile Activity instance.
     * @return int
     */
    public static function total_phases(\stdClass $playerpile): int {
        return max(1, min(layout_repository::LEVELS, (int)$playerpile->levels)) * layout_repository::PHASES;
    }
}
