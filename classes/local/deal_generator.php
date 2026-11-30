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
 * Deal generator: the figures of a phase, solvable by construction.
 *
 * @package    mod_playerpile
 * @copyright  2026 Jean Lúcio
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace mod_playerpile\local;

/**
 * Assigns figures to a fixed layout so that a solution always exists (SCOPE section 4.5).
 *
 * The generator plays the board forward: it repeatedly takes a tile that is free at that moment and decides its
 * figure, either continuing a trio still open in a virtual tray or opening a new one, so the order it took the tiles
 * in is a winning play. It is a draw-for-draw mirror of tools/layouts/lib/deal.js (the reference the 100 layouts
 * were validated with, 10,000 deals each): any change here must be made there too, regenerate the vectors in
 * tests/fixtures/engine_vectors.json and raise engine_version::VERSION.
 */
class deal_generator {
    /** @var int Figure code of the question tile; common figures are 0 to types - 1. */
    public const QUESTION = 100;

    /** @var int Figure code of the book tile. */
    public const BOOK = 101;

    /** @var float Share of the trio order where special trios go: books first, questions last. */
    private const SPECIAL_SPREAD = 0.4;

    /** @var int Deals tried for one attempt before giving up (SCOPE section 4.5, CA21). */
    private const MAX_DEALS = 3;

    /** @var int PHPUnit only: how many deals to reject before accepting one. */
    private static int $forcedfailures = 0;

    /**
     * Special trios a phase gets: together at most a third of the trios, rounded down, questions first.
     *
     * @param int $trios Trios in the phase.
     * @param int $questions Question trios the teacher asked for.
     * @param int $books Book trios the teacher asked for (0 when the activity has no cards).
     * @return array ['questions' => int, 'books' => int]
     */
    public static function special_counts(int $trios, int $questions, int $books): array {
        $cap = intdiv($trios, 3);
        $q = min($questions, $cap);
        return ['questions' => $q, 'books' => min($books, $cap - $q)];
    }

    /**
     * First deal of an attempt.
     *
     * @param array $tiles Tile positions [x, y, z], in canonical order.
     * @param int $types Common figure types in the phase.
     * @param array $gen Generator parameters: maxopen, maxtray, pnew.
     * @param \Closure $rng Generator made by prng::create().
     * @param array $specials ['questions' => int, 'books' => int], already capped by special_counts().
     * @return array ['figures' => figure per tile, 'order' => the winning play order].
     */
    public static function generate(
        array $tiles,
        int $types,
        array $gen,
        \Closure $rng,
        array $specials = ['questions' => 0, 'books' => 0]
    ): array {
        self::check($gen);
        $n = count($tiles);
        if ($n % 3 !== 0) {
            throw new \coding_exception('The tile count is not a multiple of 3');
        }
        $geometry = pile_rules::geometry($tiles);
        $pending = self::trio_figures($rng, intdiv($n, 3), $types, $specials);
        $figures = array_fill(0, $n, -1);
        $order = self::construct($geometry, array_fill(0, $n, false), [], $pending, $gen, $rng, $figures);
        return ['figures' => $figures, 'order' => $order];
    }

    /**
     * Shuffle help: a new arrangement of the figures still on the board that can still be won from the tray.
     *
     * When the tray already holds as many single tiles as it can afford, no arrangement can win, and the figures are
     * permuted at random.
     *
     * @param array $tiles Tile positions [x, y, z].
     * @param bool[] $removed Whether each tile has left the board.
     * @param int[] $figures Current figure of each tile.
     * @param array $tray Tray contents as a list of [figure, count].
     * @param int $capacity Tray capacity (6, or 7 with the extra slot).
     * @param array $gen Generator parameters of the phase.
     * @param \Closure $rng Generator for this shuffle.
     * @return array ['figures' => figure per tile (removed tiles unchanged), 'order' => winning order, empty when random].
     */
    public static function reshuffle(
        array $tiles,
        array $removed,
        array $figures,
        array $tray,
        int $capacity,
        array $gen,
        \Closure $rng
    ): array {
        $n = count($tiles);
        $remaining = [];
        for ($i = 0; $i < $n; $i++) {
            if (!$removed[$i]) {
                $remaining[$figures[$i]] = ($remaining[$figures[$i]] ?? 0) + 1;
            }
        }
        $open = [];
        foreach ($tray as [$figure, $count]) {
            $open[] = ['figure' => $figure, 'count' => $count];
        }
        usort($open, fn(array $a, array $b): int => $a['figure'] <=> $b['figure']);
        foreach ($open as $o) {
            $remaining[$o['figure']] = ($remaining[$o['figure']] ?? 0) - (3 - $o['count']);
        }
        ksort($remaining);
        $pending = [];
        foreach ($remaining as $f => $c) {
            for ($k = 0; $k < $c / 3; $k++) {
                $pending[] = (int)$f;
            }
        }
        self::shuffle($rng, $pending);
        $maxtray = $capacity - 1;
        $out = array_values($figures);
        if (count($open) > $maxtray - 1) {
            $positions = [];
            $figs = [];
            for ($i = 0; $i < $n; $i++) {
                if (!$removed[$i]) {
                    $positions[] = $i;
                    $figs[] = $figures[$i];
                }
            }
            self::shuffle($rng, $figs);
            foreach ($positions as $k => $t) {
                $out[$t] = $figs[$k];
            }
            return ['figures' => $out, 'order' => []];
        }
        $limits = [
            'maxopen' => min($maxtray - 1, max($gen['maxopen'], count($open))),
            'maxtray' => $maxtray,
            'pnew' => $gen['pnew'],
        ];
        $order = self::construct(pile_rules::geometry($tiles), array_values($removed), $open, $pending, $limits, $rng, $out);
        return ['figures' => $out, 'order' => $order];
    }

    /**
     * Deal for a new attempt, checked before it reaches the student (SCOPE section 4.5, CA21).
     *
     * The generator's own winning order is played through pile_rules. If it does not win (which the construction rules
     * out, so only a bug can cause it), the deal is dropped, reported with debugging() and made again from the next
     * seed, up to MAX_DEALS times.
     *
     * @param array $phase Phase from layout_repository: tiles, types, gen.
     * @param array $specials ['questions' => int, 'books' => int], already capped by special_counts().
     * @param int $seed Seed drawn by the server for the attempt.
     * @return array ['seed' => seed actually used, 'figures' => figure per tile].
     * @throws \moodle_exception When no deal passes the check.
     */
    public static function deal_for_attempt(array $phase, array $specials, int $seed): array {
        for ($try = 0; $try < self::MAX_DEALS; $try++) {
            $used = ($seed + $try * 0x9E3779B1) & 0xFFFFFFFF;
            $deal = self::generate($phase['tiles'], $phase['types'], $phase['gen'], prng::create($used), $specials);
            if (self::$forcedfailures === 0 && self::solution_wins($phase['tiles'], $deal['figures'], $deal['order'])) {
                return ['seed' => $used, 'figures' => $deal['figures']];
            }
            if (self::$forcedfailures > 0) {
                self::$forcedfailures--;
            }
            debugging(
                "mod_playerpile: the deal for seed {$used} has no working solution; trying another seed",
                DEBUG_DEVELOPER
            );
        }
        throw new \moodle_exception('dealfailed', 'mod_playerpile');
    }

    /**
     * PHPUnit only: makes deal_for_attempt() reject the next $count deals, as if their solution did not win.
     *
     * @param int $count Deals to reject.
     * @return void
     */
    public static function force_failures_for_tests(int $count): void {
        if (!defined('PHPUNIT_TEST') || !PHPUNIT_TEST) {
            throw new \coding_exception('force_failures_for_tests() is only for PHPUnit');
        }
        self::$forcedfailures = $count;
    }

    /**
     * Whether playing a deal's tiles in the given order clears the board without filling the tray.
     *
     * @param array $tiles Tile positions [x, y, z].
     * @param int[] $figures Figure of each tile.
     * @param int[] $order Tile indexes in play order.
     * @return bool
     */
    public static function solution_wins(array $tiles, array $figures, array $order): bool {
        $rules = new pile_rules($tiles, $figures);
        foreach ($order as $t) {
            if (!$rules->is_free($t)) {
                return false;
            }
            $rules->take($t);
            if ($rules->is_full()) {
                return false;
            }
        }
        return $rules->is_cleared();
    }

    /**
     * Rejects generator parameters outside the range the construction is proven for.
     *
     * @param array $gen Generator parameters.
     * @return void
     */
    private static function check(array $gen): void {
        if ($gen['maxopen'] < 1 || $gen['maxopen'] > 3 || $gen['maxtray'] < $gen['maxopen'] + 1 || $gen['maxtray'] > 5) {
            throw new \coding_exception('Bad deal generator parameters');
        }
    }

    /**
     * Fisher-Yates shuffle drawing through prng::pick(), like shuffle() in deal.js.
     *
     * @param \Closure $rng Generator.
     * @param array $a List to shuffle in place.
     * @return void
     */
    private static function shuffle(\Closure $rng, array &$a): void {
        for ($i = count($a) - 1; $i > 0; $i--) {
            $j = prng::pick($rng, $i + 1);
            [$a[$i], $a[$j]] = [$a[$j], $a[$i]];
        }
    }

    /**
     * Figure of each trio in the order trios get opened, special trios inserted (books near the front, questions near
     * the back).
     *
     * @param \Closure $rng Generator.
     * @param int $trios Trios in the phase.
     * @param int $types Common figure types.
     * @param array $specials ['questions' => int, 'books' => int].
     * @return int[]
     */
    private static function trio_figures(\Closure $rng, int $trios, int $types, array $specials): array {
        $common = $trios - $specials['questions'] - $specials['books'];
        $order = range(0, $types - 1);
        self::shuffle($rng, $order);
        $list = [];
        for ($i = 0; $i < $common; $i++) {
            $list[] = $order[$i % $types];
        }
        self::shuffle($rng, $list);
        for ($k = 0; $k < $specials['books']; $k++) {
            $at = prng::pick($rng, (int)ceil(count($list) * self::SPECIAL_SPREAD) + 1);
            array_splice($list, $at, 0, [self::BOOK]);
        }
        for ($k = 0; $k < $specials['questions']; $k++) {
            $at = count($list) - prng::pick($rng, (int)ceil(count($list) * self::SPECIAL_SPREAD) + 1);
            array_splice($list, $at, 0, [self::QUESTION]);
        }
        return $list;
    }

    /**
     * The construction shared by the first deal and the shuffle: fills $figures for the tiles still on the board.
     *
     * @param array $geometry From pile_rules::geometry().
     * @param bool[] $removed Whether each tile has left the board.
     * @param array $open Trios already open in the tray: list of ['figure' => int, 'count' => 1|2].
     * @param int[] $pending Figures of the trios still to open, in order.
     * @param array $limits maxopen, maxtray, pnew.
     * @param \Closure $rng Generator.
     * @param int[] $figures Figure per tile, filled in place.
     * @return int[] The winning play order.
     */
    private static function construct(
        array $geometry,
        array $removed,
        array $open,
        array $pending,
        array $limits,
        \Closure $rng,
        array &$figures
    ): array {
        $n = count($removed);
        $block = array_fill(0, $n, 0);
        $free = [];
        $left = 0;
        for ($i = 0; $i < $n; $i++) {
            if ($removed[$i]) {
                continue;
            }
            $left++;
            foreach ($geometry['coverers'][$i] as $j) {
                if (!$removed[$j]) {
                    $block[$i]++;
                }
            }
            if ($block[$i] === 0) {
                $free[] = $i;
            }
        }
        $tray = array_sum(array_column($open, 'count'));
        $order = [];

        while ($left > 0) {
            $tile = array_splice($free, prng::pick($rng, count($free)), 1)[0];
            $need = 0;
            foreach ($open as $o) {
                $need += 3 - $o['count'];
            }
            $openfigures = array_column($open, 'figure');
            $openable = null;
            foreach ($pending as $idx => $f) {
                if (!in_array($f, $openfigures, true)) {
                    $openable = $idx;
                    break;
                }
            }
            $canopen = $pending && count($open) < $limits['maxopen'] && $tray + 1 <= $limits['maxtray'] &&
                $left - 1 >= $need + 2 && $openable !== null;
            $cont = [];
            foreach ($open as $k => $o) {
                $after = $o['count'] === 2 ? $tray - 2 : $tray + 1;
                if ($after <= $limits['maxtray']) {
                    $cont[] = $k;
                }
            }
            if ($canopen && (!$cont || $rng() < $limits['pnew'])) {
                $figure = array_splice($pending, $openable, 1)[0];
                $open[] = ['figure' => $figure, 'count' => 1];
                $tray++;
            } else {
                if (!$cont) {
                    throw new \coding_exception('Deal generator dead end');
                }
                $k = $cont[prng::pick($rng, count($cont))];
                $figure = $open[$k]['figure'];
                if ($open[$k]['count'] === 2) {
                    array_splice($open, $k, 1);
                    $tray -= 2;
                } else {
                    $open[$k]['count'] = 2;
                    $tray++;
                }
            }
            $figures[$tile] = $figure;
            $order[] = $tile;
            $left--;
            foreach ($geometry['below'][$tile] as $k) {
                if ($removed[$k]) {
                    continue;
                }
                $block[$k]--;
                if ($block[$k] === 0) {
                    self::insert_sorted($free, $k);
                }
            }
        }
        return $order;
    }

    /**
     * Inserts a value into a sorted list, keeping it sorted.
     *
     * @param int[] $a Sorted list.
     * @param int $v Value.
     * @return void
     */
    private static function insert_sorted(array &$a, int $v): void {
        $lo = 0;
        $hi = count($a);
        while ($lo < $hi) {
            $mid = ($lo + $hi) >> 1;
            if ($a[$mid] < $v) {
                $lo = $mid + 1;
            } else {
                $hi = $mid;
            }
        }
        array_splice($a, $lo, 0, [$v]);
    }
}
