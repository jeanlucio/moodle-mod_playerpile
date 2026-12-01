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
 * What a student buys and earns with PlayerHUD items.
 *
 * @package    mod_playerpile
 * @copyright  2026 Jean Lúcio
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace mod_playerpile\local;

/**
 * The PlayerHUD resources of an activity (SCOPE section 4.13): the item granted for each phase won, and the items
 * spent on a help, on the hint of an open question and on one more defeat once the limit is reached.
 *
 * Every purchase runs under the student's lock of the activity, checks on the server that it is due, spends the item
 * through PlayerHUD and records the spend in playerpile_hud_spends, in one transaction. A help bought is a paid help
 * the replay reads from that table (like a right answer), the hint bought is kept for its question, and the defeats
 * bought raise the student's limit. A resource is off when its item is not set, the course has no PlayerHUD block or
 * the item no longer belongs to the block.
 */
class hud_shop {
    /** @var string[] Field prefix of each resource the student pays for. */
    private const COSTS = ['help' => 'hud_help', 'hint' => 'hud_hint', 'retry' => 'hud_retry_cost'];

    /**
     * What a resource costs in the activity, or null when it is off.
     *
     * @param \stdClass $playerpile Activity instance.
     * @param string $purpose help, hint or retry.
     * @param int $userid Student, for the units held.
     * @return array|null ['blockinstanceid', 'itemid', 'qty', 'have', 'item' (plain-text name)].
     */
    public static function cost(\stdClass $playerpile, string $purpose, int $userid): ?array {
        $prefix = self::COSTS[$purpose];
        $itemid = (int)($playerpile->{"{$prefix}_item"} ?? 0);
        if ($itemid <= 0 || !hud_service::is_installed()) {
            return null;
        }
        $blockinstanceid = hud_service::get_block_instance_id((int)$playerpile->course);
        if ($blockinstanceid === null) {
            return null;
        }
        $item = hud_service::get_item_name_plain($blockinstanceid, $itemid);
        if ($item === '') {
            return null;
        }
        return [
            'blockinstanceid' => $blockinstanceid,
            'itemid' => $itemid,
            'qty' => max(1, (int)$playerpile->{"{$prefix}_qty"}),
            'have' => hud_service::get_quantity($blockinstanceid, $userid, $itemid),
            'item' => $item,
        ];
    }

    /**
     * Buys a help with the item, after taking in the events the client sent with the request.
     *
     * The help must be one the rules allow now, and nothing cheaper may pay for it: no help already paid and no free
     * help left (the order of SCOPE section 4.13). The client then logs the help as paid.
     *
     * @param \stdClass $playerpile Activity instance.
     * @param int $userid Student.
     * @param int $attemptid Attempt.
     * @param int $offset Index of the first event sent.
     * @param array $events New events.
     * @param string $booster The help.
     * @return array ['eventoffset' => events the server has now, 'have' => units left].
     * @throws \moodle_exception When the help cannot be bought now or the student does not hold enough of the item.
     */
    public static function buy_help(
        \stdClass $playerpile,
        int $userid,
        int $attemptid,
        int $offset,
        array $events,
        string $booster
    ): array {
        return attempt_manager::locked($playerpile, $userid, function () use (
            $playerpile,
            $userid,
            $attemptid,
            $offset,
            $events,
            $booster
): array {
            global $DB;
            $attempt = attempt_manager::own_attempt($playerpile, $userid, $attemptid);
            [$log, $result] = attempt_manager::merge_and_replay($attempt, $offset, $events);
            $DB->update_record('playerpile_attempts', (object)[
                'id' => $attempt->id,
                'eventlog' => event_log::encode($log),
                'eventoffset' => count($log),
                'timemodified' => time(),
            ]);
            if ($result['freecredits'] > 0 || !question_service::is_due($result, 'booster', $booster, $attempt)) {
                throw new \moodle_exception('hudhelpnotdue', 'mod_playerpile');
            }
            $cost = self::spend($playerpile, 'help', $userid, [
                'attemptid' => $attempt->id,
                'booster' => $booster,
                'eventoffset' => count($log),
            ]);
            return ['eventoffset' => count($log), 'have' => $cost['have'] - $cost['qty']];
        });
    }

    /**
     * What the hint of a drawn question offers: the hint already bought, or its price.
     *
     * @param \stdClass $playerpile Activity instance.
     * @param \context $context Module context, for formatting.
     * @param int $userid Student.
     * @param \stdClass $row The drawn question (playerpile_attempt_questions).
     * @return array ['hint' => formatted hint already bought or '', 'cost' => cost() or null when it cannot be bought].
     */
    public static function hint_offer(\stdClass $playerpile, \context $context, int $userid, \stdClass $row): array {
        global $DB;
        $hint = question_fetcher::get_hint_text((int)$row->questionid, (int)$playerpile->id, $context);
        if ($hint === null) {
            return ['hint' => '', 'cost' => null];
        }
        if ($DB->record_exists('playerpile_hud_spends', ['attemptquestionid' => $row->id, 'purpose' => 'hint'])) {
            return ['hint' => $hint, 'cost' => null];
        }
        return ['hint' => '', 'cost' => $row->correct === null ? self::cost($playerpile, 'hint', $userid) : null];
    }

    /**
     * Buys the hint of the question open in the attempt. Buying it again returns it without spending anything.
     *
     * @param \stdClass $playerpile Activity instance.
     * @param \context $context Module context, for formatting.
     * @param int $userid Student.
     * @param int $attemptid Attempt.
     * @param int $attemptquestionid The drawn question.
     * @return array ['hint' => formatted hint, 'have' => units left].
     * @throws \moodle_exception When the question is not open, has no hint or the student does not hold enough.
     */
    public static function buy_hint(
        \stdClass $playerpile,
        \context $context,
        int $userid,
        int $attemptid,
        int $attemptquestionid
    ): array {
        return attempt_manager::locked($playerpile, $userid, function () use (
            $playerpile,
            $context,
            $userid,
            $attemptid,
            $attemptquestionid
): array {
            global $DB;
            $attempt = attempt_manager::own_attempt($playerpile, $userid, $attemptid);
            $row = $DB->get_record('playerpile_attempt_questions', ['id' => $attemptquestionid, 'attemptid' => $attempt->id]);
            if (!$row || $row->correct !== null) {
                throw new \moodle_exception('questionnotopen', 'mod_playerpile');
            }
            $offer = self::hint_offer($playerpile, $context, $userid, $row);
            if ($offer['hint'] !== '') {
                $cost = self::cost($playerpile, 'hint', $userid);
                return ['hint' => $offer['hint'], 'have' => $cost['have'] ?? 0];
            }
            if ($offer['cost'] === null) {
                throw new \moodle_exception('hudunavailable', 'mod_playerpile');
            }
            $cost = self::spend($playerpile, 'hint', $userid, ['attemptid' => $attempt->id, 'attemptquestionid' => $row->id]);
            return [
                'hint' => (string)question_fetcher::get_hint_text((int)$row->questionid, (int)$playerpile->id, $context),
                'have' => $cost['have'] - $cost['qty'],
            ];
        });
    }

    /**
     * Buys one more defeat for a student who has none left and a phase still to win.
     *
     * @param \stdClass $playerpile Activity instance.
     * @param int $userid Student.
     * @return void
     * @throws \moodle_exception When the student still has defeats or nothing left to play, or does not hold enough.
     */
    public static function buy_retry(\stdClass $playerpile, int $userid): void {
        attempt_manager::locked($playerpile, $userid, function () use ($playerpile, $userid): void {
            $due = attempt_manager::next_phase($playerpile, $userid) !== null
                && attempt_manager::attempts_left($playerpile, $userid) === 0;
            if (!$due) {
                throw new \moodle_exception('hudretrynotdue', 'mod_playerpile');
            }
            self::spend($playerpile, 'retry', $userid, []);
        });
    }

    /**
     * The retry a student out of defeats could buy now, or null when there is none to offer.
     *
     * @param \stdClass $playerpile Activity instance.
     * @param int $userid Student.
     * @return array|null cost() of the retry.
     */
    public static function retry_offer(\stdClass $playerpile, int $userid): ?array {
        $due = attempt_manager::next_phase($playerpile, $userid) !== null
            && attempt_manager::attempts_left($playerpile, $userid) === 0;
        return $due ? self::cost($playerpile, 'retry', $userid) : null;
    }

    /**
     * Defeats a student bought in the activity.
     *
     * @param \stdClass $playerpile Activity instance.
     * @param int $userid Student.
     * @return int
     */
    public static function retries_bought(\stdClass $playerpile, int $userid): int {
        global $DB;
        return $DB->count_records('playerpile_hud_spends', ['playerpileid' => $playerpile->id, 'userid' => $userid,
            'purpose' => 'retry']);
    }

    /**
     * The helps bought in an attempt, in the shape the replay reads: where each was bought and for which help.
     *
     * @param \stdClass $attempt The attempt.
     * @return array
     */
    public static function purchases(\stdClass $attempt): array {
        global $DB;
        $rows = $DB->get_records(
            'playerpile_hud_spends',
            ['attemptid' => $attempt->id, 'purpose' => 'help'],
            'eventoffset ASC, id ASC',
            'id, eventoffset, booster'
        );
        return array_values(array_map(fn(\stdClass $r): array => [
            'at' => (int)$r->eventoffset,
            'booster' => $r->booster,
        ], $rows));
    }

    /**
     * Grants the prize item for a phase the student just won for the first time, when it is inside the level range.
     *
     * @param \stdClass $playerpile Activity instance.
     * @param \stdClass $attempt The won attempt.
     * @param int $userid Student.
     * @return void
     */
    public static function grant_win(\stdClass $playerpile, \stdClass $attempt, int $userid): void {
        global $DB;
        $itemid = (int)($playerpile->hud_win_grant_item ?? 0);
        if ($itemid <= 0 || !level_range::contains($playerpile, (int)$attempt->attemptlevel)) {
            return;
        }
        $wins = $DB->count_records('playerpile_attempts', [
            'playerpileid' => $playerpile->id,
            'userid' => $userid,
            'attemptlevel' => $attempt->attemptlevel,
            'attemptphase' => $attempt->attemptphase,
            'status' => 'won',
        ]);
        $blockinstanceid = hud_service::get_block_instance_id((int)$playerpile->course);
        if ($wins !== 1 || $blockinstanceid === null) {
            return;
        }
        hud_service::grant_item($blockinstanceid, $userid, $itemid, max(1, (int)$playerpile->hud_win_grant_qty));
    }

    /**
     * Spends the item of a resource and records it, in one transaction.
     *
     * @param \stdClass $playerpile Activity instance.
     * @param string $purpose help, hint or retry.
     * @param int $userid Student.
     * @param array $fields attemptid, booster, attemptquestionid and eventoffset, as the purpose needs.
     * @return array The cost() that was paid.
     * @throws \moodle_exception When the resource is off or the student does not hold enough.
     */
    private static function spend(\stdClass $playerpile, string $purpose, int $userid, array $fields): array {
        global $DB;
        $cost = self::cost($playerpile, $purpose, $userid);
        if ($cost === null) {
            throw new \moodle_exception('hudunavailable', 'mod_playerpile');
        }
        $transaction = $DB->start_delegated_transaction();
        try {
            $paid = hud_service::consume_item($cost['blockinstanceid'], $userid, $cost['itemid'], $cost['qty']);
            if ($paid === null) {
                throw new \moodle_exception('hudunavailable', 'mod_playerpile');
            }
            if ($paid === false) {
                // The message is shown as HTML (an alert, a notification): the plain name is escaped here.
                throw new \moodle_exception('hudnotenough', 'mod_playerpile', '', (object)[
                    'qty' => $cost['qty'],
                    'item' => s($cost['item']),
                    'have' => $cost['have'],
                ]);
            }
            $DB->insert_record('playerpile_hud_spends', (object)($fields + [
                'playerpileid' => $playerpile->id,
                'userid' => $userid,
                'purpose' => $purpose,
                'itemid' => $cost['itemid'],
                'qty' => $cost['qty'],
                'timecreated' => time(),
            ]));
            $transaction->allow_commit();
        } catch (\Throwable $e) {
            $transaction->rollback($e);
        }
        return $cost;
    }
}
