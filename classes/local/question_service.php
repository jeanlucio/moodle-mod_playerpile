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
 * Questions asked during a phase.
 *
 * @package    mod_playerpile
 * @copyright  2026 Jean Lúcio
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace mod_playerpile\local;

/**
 * Draws and checks the questions of a phase: one for each question trio formed, and one to pay for a help (SCOPE
 * sections 4.2 and 4.3).
 *
 * A question is drawn only when the replayed event log says it is due: a question trio formed and not served yet, or
 * a help the rules allow at that point. The answer is checked on the server and the right answer never reaches the
 * client before it ("blind JSON", as in mod_playerpuzzle). An unanswered question is served again when the student
 * comes back (a reload, a lost response), never replaced by another, so reloading cannot fish for an easier one.
 */
class question_service {
    /**
     * Draws the question for a question trio or a help, after taking in the events the client sent with the request.
     *
     * @param \stdClass $playerpile Activity instance.
     * @param \context $context Module context, for formatting.
     * @param int $userid Student.
     * @param int $attemptid Attempt.
     * @param int $offset Index of the first event sent.
     * @param array $events New events.
     * @param string $purpose 'tile' or 'booster'.
     * @param string $booster The help, for purpose booster.
     * @return array ['attemptquestionid' => int, 'question' => the blind question from question_fetcher].
     * @throws \moodle_exception When no question is due, or none can be drawn.
     */
    public static function draw(
        \stdClass $playerpile,
        \context $context,
        int $userid,
        int $attemptid,
        int $offset,
        array $events,
        string $purpose,
        string $booster
    ): array {
        return attempt_manager::locked($playerpile, $userid, function () use (
            $playerpile,
            $context,
            $userid,
            $attemptid,
            $offset,
            $events,
            $purpose,
            $booster
): array {
            global $DB;
            $attempt = attempt_manager::own_attempt($playerpile, $userid, $attemptid);
            self::drop_unservable($playerpile, $attempt);
            [$log, $result] = attempt_manager::merge_and_replay($attempt, $offset, $events);
            $DB->update_record('playerpile_attempts', (object)[
                'id' => $attempt->id,
                'eventlog' => event_log::encode($log),
                'eventoffset' => count($log),
                'timemodified' => time(),
            ]);

            $select = 'attemptid = :attemptid AND purpose = :purpose AND correct IS NULL';
            $params = ['attemptid' => $attempt->id, 'purpose' => $purpose];
            if ($purpose === 'booster') {
                $select .= ' AND booster = :booster';
                $params['booster'] = $booster;
            }
            $open = $DB->get_records_select('playerpile_attempt_questions', $select, $params, 'id ASC');
            if ($open) {
                $row = reset($open);
            } else {
                if (!self::is_due($result, $purpose, $booster, $attempt)) {
                    throw new \moodle_exception('questionnotdue', 'mod_playerpile');
                }
                $questionid = self::pick($playerpile, $attempt);
                if ($questionid === null) {
                    throw new \moodle_exception('noquestiontoask', 'mod_playerpile');
                }
                $now = time();
                $row = (object)[
                    'attemptid' => $attempt->id,
                    'questionid' => $questionid,
                    'purpose' => $purpose,
                    'booster' => $purpose === 'booster' ? $booster : null,
                    'eventoffset' => count($log),
                    'timecreated' => $now,
                    'timemodified' => $now,
                ];
                $row->id = $DB->insert_record('playerpile_attempt_questions', $row);
            }
            $question = question_fetcher::get_single_question((int)$row->questionid, (int)$playerpile->id, $context);
            if ($question === null) {
                throw new \moodle_exception('noquestiontoask', 'mod_playerpile');
            }
            return ['attemptquestionid' => (int)$row->id, 'question' => $question];
        });
    }

    /**
     * Checks the answer to a drawn question and records it.
     *
     * A right answer to a question tile grants a free help; to a help, it pays for that help, which the client then
     * logs. A wrong answer to a help blocks that help until the end of the phase. The replay derives both from the
     * recorded outcome, so nothing else is stored.
     *
     * @param \stdClass $playerpile Activity instance.
     * @param \context $context Module context, for formatting.
     * @param int $userid Student.
     * @param int $attemptid Attempt.
     * @param int $attemptquestionid The drawn question.
     * @param int $answerid Answer chosen.
     * @return array ['correct' => bool, 'purpose' => string, 'booster' => string, 'feedback' => formatted text or ''].
     * @throws \moodle_exception When the question is not open in this attempt or the answer is not one of its options.
     */
    public static function answer(
        \stdClass $playerpile,
        \context $context,
        int $userid,
        int $attemptid,
        int $attemptquestionid,
        int $answerid
    ): array {
        return attempt_manager::locked($playerpile, $userid, function () use (
            $playerpile,
            $context,
            $userid,
            $attemptid,
            $attemptquestionid,
            $answerid
): array {
            global $DB;
            $attempt = attempt_manager::own_attempt($playerpile, $userid, $attemptid);
            $row = $DB->get_record('playerpile_attempt_questions', ['id' => $attemptquestionid, 'attemptid' => $attempt->id]);
            $valid = $row && $row->correct === null && $DB->record_exists(
                'playerpile_question_answers',
                ['id' => $answerid, 'questionid' => $row->questionid]
            );
            if (!$valid) {
                throw new \moodle_exception('questionnotopen', 'mod_playerpile');
            }
            $correct = question_fetcher::is_answer_correct((int)$row->questionid, $answerid);
            $now = time();
            $update = (object)[
                'id' => $row->id,
                'answerid' => $answerid,
                'correct' => $correct ? 1 : 0,
                'timeanswered' => $now,
                'timemodified' => $now,
            ];
            // A help's question takes effect when it is answered. One closed unanswered and answered much later (after
            // the help was paid another way) would otherwise block the help back where it was drawn, before moves the
            // replay already accepted.
            if ($row->purpose === 'booster') {
                $update->eventoffset = max((int)$row->eventoffset, (int)$attempt->eventoffset);
            }
            $DB->update_record('playerpile_attempt_questions', $update);
            $DB->update_record('playerpile_attempts', (object)[
                'id' => $attempt->id,
                'questionscorrect' => (int)$attempt->questionscorrect + ($correct ? 1 : 0),
                'questionstotal' => (int)$attempt->questionstotal + 1,
                'timemodified' => $now,
            ]);
            $feedback = '';
            // The teacher may keep the written hint out of the game (questionhints, SCOPE section 4.3).
            if (!$correct && !empty($playerpile->questionhints)) {
                $feedback = (string)question_fetcher::get_hint_text((int)$row->questionid, (int)$playerpile->id, $context);
            }
            return [
                'correct' => $correct,
                'purpose' => $row->purpose,
                'booster' => (string)$row->booster,
                'feedback' => $feedback,
            ];
        });
    }

    /**
     * Forgets the questions drawn and still unanswered in an attempt that can no longer be served: deleted by the
     * teacher, or disapproved (by hand or by a question bank sync) while the student had them open.
     *
     * Served again they would fail every time, and an open question tile would stop the phase from ever being won.
     * Without the row the replay sees the trio (or the help) waiting again, so the next draw asks another question.
     *
     * @param \stdClass $playerpile Activity instance.
     * @param \stdClass $attempt The attempt.
     * @return void
     */
    private static function drop_unservable(\stdClass $playerpile, \stdClass $attempt): void {
        global $DB;
        $DB->delete_records_select(
            'playerpile_attempt_questions',
            'attemptid = :attemptid AND correct IS NULL AND questionid NOT IN (
                SELECT id FROM {playerpile_questions} WHERE playerpileid = :playerpileid AND approved = 1)',
            ['attemptid' => $attempt->id, 'playerpileid' => $playerpile->id]
        );
    }

    /**
     * Whether the replayed state calls for a question now.
     *
     * @param array $result Result of the replay.
     * @param string $purpose 'tile' or 'booster'.
     * @param string $booster The help, for purpose booster.
     * @param \stdClass $attempt The attempt (its settings).
     * @return bool
     */
    public static function is_due(array $result, string $purpose, string $booster, \stdClass $attempt): bool {
        if ($purpose === 'tile') {
            return $result['pendingquestions'] > 0;
        }
        if (
            $purpose !== 'booster' || !in_array($booster, replay::BOOSTERS, true) || in_array($booster, $result['blocked'], true)
                || $result['credits'][$booster] > 0
        ) {
            return false;
        }
        if ($result['status'] === 'won' || ($result['status'] === 'lost') !== ($booster === 'secondchance')) {
            return false;
        }
        return match ($booster) {
            'extraslot' => $result['capacity'] < 7,
            'undo' => $result['canundo'],
            'hint' => (bool)$attempt->hints,
            'secondchance' => (bool)$attempt->secondchance && !$result['secondchanceused'],
            default => true,
        };
    }

    /**
     * The question to draw: one of the level and phase not asked yet in this attempt; when all were asked, the one
     * asked longest ago.
     *
     * @param \stdClass $playerpile Activity instance.
     * @param \stdClass $attempt The attempt.
     * @return int|null
     */
    private static function pick(\stdClass $playerpile, \stdClass $attempt): ?int {
        global $DB;
        $asked = array_map('intval', $DB->get_fieldset_select(
            'playerpile_attempt_questions',
            'questionid',
            'attemptid = :attemptid ORDER BY id ASC',
            ['attemptid' => $attempt->id]
        ));
        $id = question_fetcher::draw_random_question_id(
            (int)$playerpile->id,
            (int)$attempt->attemptphase,
            $asked,
            (int)$attempt->attemptlevel
        );
        if ($id === null || !in_array($id, $asked, true)) {
            return $id;
        }
        // Everything was asked already: repeat the question asked longest ago that can still be drawn.
        foreach (array_unique($asked) as $old) {
            if ($DB->record_exists('playerpile_questions', ['id' => $old, 'playerpileid' => $playerpile->id, 'approved' => 1])) {
                return $old;
            }
        }
        return $id;
    }
}
