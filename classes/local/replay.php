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
 * Server-side replay of an attempt's event log.
 *
 * @package    mod_playerpile
 * @copyright  2026 Jean Lúcio
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace mod_playerpile\local;

/**
 * Re-plays an attempt from its deal and event log with the authoritative rules (SCOPE sections 4.2 and 4.10).
 *
 * The client sends what the student did; the server never trusts it. Every web service called during a phase replays
 * the log first and acts only on the replayed state, and finishing a phase replays it whole. The log holds two kinds of
 * events:
 *
 * - ['t' => 'take', 'i' => tile index]: a tap on a tile, which must be free at that moment.
 * - ['t' => 'boost', 'b' => help, 'via' => 'answer'|'free']: a help used, paid by a correct answer the server recorded
 *   for that help or by a free help (the teacher's free helps plus one per correct question tile).
 *
 * What happened on the server between events comes from the database, each item stamped with 'at', the number of
 * events already accepted when it happened: the questions drawn (for a question trio or for a help) with their outcome,
 * the information cards opened and the helps bought with a PlayerHUD item. A help bought is paid like a right answer to
 * that help, so the client logs it with 'via' => 'answer'. A question for a question trio, or a card, needs a trio of
 * that kind formed and not yet served at that point (CA11). Wrong answer to a help: that help stays unavailable until
 * the end of the phase, even for a free help.
 */
class replay {
    /** @var string[] The five helps. */
    public const BOOSTERS = ['extraslot', 'undo', 'hint', 'shuffle', 'secondchance'];

    /** @var int Tray capacity with the extra slot. */
    private const EXTRA_CAPACITY = 7;

    /**
     * Replays a phase.
     *
     * @param array $phase Phase from layout_repository: tiles, gen.
     * @param int[] $figures Figure of each tile in the attempt's deal.
     * @param int $seed The attempt's seed (the shuffle help draws from it).
     * @param array $config ['freeboosters' => int, 'secondchance' => bool, 'hints' => bool].
     * @param array $events The event log.
     * @param array $answers Questions drawn, ordered by 'at': ['at' => int, 'purpose' => 'tile'|'booster',
     *     'booster' => help or null, 'correct' => true, false or null while unanswered].
     * @param array $cards Information cards opened, ordered by 'at': ['at' => int].
     * @param array $purchases Helps bought with a PlayerHUD item: ['at' => int, 'booster' => help].
     * @return array On a valid log: ['valid' => true, 'status' => 'playing'|'lost'|'won', 'figures', 'removed', 'tray',
     *     'capacity', 'freecredits', 'credits' (unused paid helps per help), 'blocked' (helps), 'secondchanceused',
     *     'boostersused', 'shuffles', 'pendingquestions', 'pendingbooks', 'canundo']. Otherwise
     *     ['valid' => false, 'index' => event index (or -1 for a server item), 'reason' => short code].
     */
    public static function run(
        array $phase,
        array $figures,
        int $seed,
        array $config,
        array $events,
        array $answers = [],
        array $cards = [],
        array $purchases = []
    ): array {
        $s = (object)[
            'rules' => new pile_rules($phase['tiles'], $figures),
            'status' => 'playing',
            'undo' => [],
            'questions' => 0,
            'books' => 0,
            'freecredits' => (int)$config['freeboosters'],
            'credits' => array_fill_keys(self::BOOSTERS, 0),
            'blocked' => [],
            'secondchanceused' => false,
            'boostersused' => 0,
            'shuffles' => 0,
        ];
        $queue = self::server_items($answers, $cards, $purchases);
        $next = 0;
        $total = count($events);

        for ($k = 0; $k <= $total; $k++) {
            while ($next < count($queue) && $queue[$next]['at'] <= $k) {
                $reason = self::serve($s, $queue[$next], $config);
                if ($reason !== null) {
                    return self::invalid(-1, $reason);
                }
                $next++;
            }
            if ($k === $total) {
                break;
            }
            $event = $events[$k];
            $type = is_array($event) ? ($event['t'] ?? null) : null;
            if ($type === 'take') {
                $reason = self::take($s, $event);
            } else if ($type === 'boost') {
                $reason = self::boost($s, $event, $phase, $seed, $config);
            } else {
                $reason = 'badevent';
            }
            if ($reason !== null) {
                return self::invalid($k, $reason);
            }
        }
        if ($next < count($queue)) {
            return self::invalid(-1, 'futureitem');
        }

        $rules = $s->rules;
        return [
            'valid' => true,
            'status' => $s->status,
            'figures' => $rules->figures(),
            'removed' => $rules->removed(),
            'tray' => $rules->tray(),
            'capacity' => $rules->capacity(),
            'freecredits' => $s->freecredits,
            'credits' => $s->credits,
            'blocked' => array_keys($s->blocked),
            'secondchanceused' => $s->secondchanceused,
            'boostersused' => $s->boostersused,
            'shuffles' => $s->shuffles,
            'pendingquestions' => $s->questions,
            'pendingbooks' => $s->books,
            'canundo' => !empty($s->undo),
        ];
    }

    /**
     * Seed of the n-th shuffle of an attempt (n from 0), shared with the JavaScript client.
     *
     * @param int $seed The attempt's seed.
     * @param int $n Shuffles already done in the phase.
     * @return int
     */
    public static function shuffle_seed(int $seed, int $n): int {
        return ($seed + ($n + 1) * 0x85EBCA6B) & 0xFFFFFFFF;
    }

    /**
     * Merges answers, cards and purchases into one list ordered by 'at' (cards first on a tie: order does not matter,
     * they serve different trios, and a purchase only adds a paid help).
     *
     * @param array $answers Questions drawn.
     * @param array $cards Cards opened.
     * @param array $purchases Helps bought.
     * @return array
     */
    private static function server_items(array $answers, array $cards, array $purchases): array {
        $items = [];
        foreach ($cards as $c) {
            $items[] = ['kind' => 'card', 'at' => (int)$c['at']];
        }
        foreach ($purchases as $p) {
            $items[] = ['kind' => 'purchase', 'at' => (int)$p['at'], 'booster' => $p['booster']];
        }
        foreach ($answers as $a) {
            $items[] = ['kind' => 'answer'] + $a;
        }
        usort($items, fn(array $a, array $b): int => $a['at'] <=> $b['at']);
        return $items;
    }

    /**
     * Applies one server item (a question drawn, a card opened or a help bought).
     *
     * @param \stdClass $s Replay state.
     * @param array $item The item.
     * @param array $config Activity settings.
     * @return string|null Reason it is invalid, null when it is fine.
     */
    private static function serve(\stdClass $s, array $item, array $config): ?string {
        if ($item['kind'] === 'card') {
            if ($s->books === 0) {
                return 'cardwithouttrio';
            }
            $s->books--;
            return null;
        }
        if (($item['purpose'] ?? null) === 'tile') {
            if ($s->questions === 0) {
                return 'questionwithouttrio';
            }
            $s->questions--;
            if (($item['correct'] ?? null) === true) {
                $s->freecredits++;
            }
            return null;
        }
        $b = $item['booster'] ?? null;
        if (!in_array($b, self::BOOSTERS, true) || !self::enabled($b, $config)) {
            return 'unknownbooster';
        }
        if (isset($s->blocked[$b])) {
            return 'boosterblocked';
        }
        if ($item['kind'] === 'purchase' || ($item['correct'] ?? null) === true) {
            $s->credits[$b]++;
        } else if (($item['correct'] ?? null) === false) {
            $s->blocked[$b] = true;
        }
        return null;
    }

    /**
     * Applies a tap on a tile.
     *
     * @param \stdClass $s Replay state.
     * @param array $event The event.
     * @return string|null Reason it is invalid, null when it is fine.
     */
    private static function take(\stdClass $s, array $event): ?string {
        if ($s->status !== 'playing') {
            return $s->status === 'won' ? 'afterwin' : 'afterloss';
        }
        $i = $event['i'] ?? null;
        if (!is_int($i) || !$s->rules->is_free($i)) {
            return 'notfree';
        }
        $trio = $s->rules->take($i);
        if ($trio === null) {
            $s->undo[] = $i;
        } else {
            // Undo never reaches back past a trio: those tiles are gone.
            $s->undo = [];
            if ($trio === deal_generator::QUESTION) {
                $s->questions++;
            } else if ($trio === deal_generator::BOOK) {
                $s->books++;
            }
        }
        if ($s->rules->is_cleared()) {
            $s->status = 'won';
        } else if ($s->rules->is_full()) {
            $s->status = 'lost';
        }
        return null;
    }

    /**
     * Applies a help.
     *
     * @param \stdClass $s Replay state.
     * @param array $event The event.
     * @param array $phase Phase from layout_repository.
     * @param int $seed The attempt's seed.
     * @param array $config Activity settings.
     * @return string|null Reason it is invalid, null when it is fine.
     */
    private static function boost(\stdClass $s, array $event, array $phase, int $seed, array $config): ?string {
        $b = $event['b'] ?? null;
        if (!in_array($b, self::BOOSTERS, true)) {
            return 'unknownbooster';
        }
        if ($s->status === 'won') {
            return 'afterwin';
        }
        if (($s->status === 'lost') !== ($b === 'secondchance')) {
            // A full tray accepts only the second chance, and the second chance only rescues a full tray.
            return $s->status === 'lost' ? 'afterloss' : 'notapplicable';
        }
        if (!self::enabled($b, $config)) {
            return 'boosterdisabled';
        }
        if (isset($s->blocked[$b])) {
            return 'boosterblocked';
        }
        $rules = $s->rules;
        $applicable = match ($b) {
            'extraslot' => $rules->capacity() < self::EXTRA_CAPACITY,
            'undo' => !empty($s->undo),
            'secondchance' => !$s->secondchanceused,
            default => true,
        };
        if (!$applicable) {
            return 'notapplicable';
        }
        $via = $event['via'] ?? null;
        if ($via === 'answer' && $s->credits[$b] > 0) {
            $s->credits[$b]--;
        } else if ($via === 'free' && $s->freecredits > 0) {
            $s->freecredits--;
        } else {
            return 'unpaid';
        }

        if ($b === 'extraslot') {
            $rules->set_capacity(self::EXTRA_CAPACITY);
        } else if ($b === 'undo') {
            $rules->restore(array_pop($s->undo));
        } else if ($b === 'shuffle') {
            $deal = deal_generator::reshuffle(
                $phase['tiles'],
                $rules->removed(),
                $rules->figures(),
                $rules->tray_groups(),
                $rules->capacity(),
                $phase['gen'],
                prng::create(self::shuffle_seed($seed, $s->shuffles))
            );
            $rules->set_figures($deal['figures']);
            $s->shuffles++;
        } else if ($b === 'secondchance') {
            foreach (array_slice($rules->tray(), -3) as $t) {
                $rules->restore($t);
            }
            $s->secondchanceused = true;
            $s->undo = [];
            $s->status = 'playing';
        }
        $s->boostersused++;
        return null;
    }

    /**
     * Whether the teacher left a help switched on.
     *
     * @param string $b Help.
     * @param array $config Activity settings.
     * @return bool
     */
    private static function enabled(string $b, array $config): bool {
        if ($b === 'hint') {
            return !empty($config['hints']);
        }
        if ($b === 'secondchance') {
            return !empty($config['secondchance']);
        }
        return true;
    }

    /**
     * Result of a rejected log.
     *
     * @param int $index Event index, or -1 for a server item.
     * @param string $reason Short code.
     * @return array
     */
    private static function invalid(int $index, string $reason): array {
        return ['valid' => false, 'index' => $index, 'reason' => $reason];
    }
}
