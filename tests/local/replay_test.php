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
 * Tests for the server-side replay (SCOPE sections 4.2 and 4.10, CA03, CA06, CA07, CA11).
 *
 * @package    mod_playerpile
 * @category   test
 * @copyright  2026 Jean Lúcio
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \mod_playerpile\local\replay
 */
final class replay_test extends \basic_testcase {
    /** @var array Settings with every help on and no free help. */
    private const CONFIG = ['freeboosters' => 0, 'secondchance' => true, 'hints' => true];

    /**
     * A flat row of 18 tiles, figures 0 to 5 three times each: taking 0 to 5 fills the tray without a trio.
     *
     * @param array|null $figures Figures to use instead.
     * @return array [phase, figures]
     */
    private static function flat(?array $figures = null): array {
        $tiles = [];
        for ($i = 0; $i < 18; $i++) {
            $tiles[] = [$i * 2, 0, 0];
        }
        $phase = ['tiles' => $tiles, 'types' => 6, 'gen' => ['maxopen' => 2, 'maxtray' => 3, 'pnew' => 0.5]];
        return [$phase, $figures ?? array_merge(range(0, 5), range(0, 5), range(0, 5))];
    }

    /**
     * Take events for a list of tiles.
     *
     * @param int[] $tiles Tile indexes.
     * @return array
     */
    private static function takes(array $tiles): array {
        return array_map(fn(int $i): array => ['t' => 'take', 'i' => $i], $tiles);
    }

    /**
     * A real deal played in its solution order wins; the special trios it formed stay pending until served.
     *
     * @return void
     */
    public function test_solution_order_wins_and_counts_special_trios(): void {
        $phase = layout_repository::get_phase(3, 4);
        $deal = deal_generator::generate(
            $phase['tiles'],
            $phase['types'],
            $phase['gen'],
            prng::create(9),
            ['questions' => 2, 'books' => 1]
        );

        $result = replay::run($phase, $deal['figures'], 9, self::CONFIG, self::takes($deal['order']));

        $this->assertTrue($result['valid']);
        $this->assertSame('won', $result['status']);
        $this->assertSame(2, $result['pendingquestions']);
        $this->assertSame(1, $result['pendingbooks']);
    }

    /**
     * Questions and cards served right after their trio formed are accepted; a correct question tile grants a free
     * help (CA06).
     *
     * @return void
     */
    public function test_served_trios_and_question_reward(): void {
        $phase = layout_repository::get_phase(3, 4);
        $deal = deal_generator::generate(
            $phase['tiles'],
            $phase['types'],
            $phase['gen'],
            prng::create(9),
            ['questions' => 2, 'books' => 1]
        );
        $answers = [];
        $cards = [];
        $rules = new pile_rules($phase['tiles'], $deal['figures']);
        foreach ($deal['order'] as $k => $t) {
            $trio = $rules->take($t);
            if ($trio === deal_generator::QUESTION) {
                $answers[] = ['at' => $k + 1, 'purpose' => 'tile', 'booster' => null, 'correct' => !$answers];
            } else if ($trio === deal_generator::BOOK) {
                $cards[] = ['at' => $k + 1];
            }
        }

        $result = replay::run($phase, $deal['figures'], 9, self::CONFIG, self::takes($deal['order']), $answers, $cards);

        $this->assertTrue($result['valid']);
        $this->assertSame(0, $result['pendingquestions']);
        $this->assertSame(0, $result['pendingbooks']);
        $this->assertSame(1, $result['freecredits'], 'One of the two question tiles was answered right.');
    }

    /**
     * Replaying a checkpoint prefix gives the state the full log passes through (resuming an attempt, CA18).
     *
     * @return void
     */
    public function test_checkpoint_prefix_replays_to_the_same_state(): void {
        $phase = layout_repository::get_phase(5, 2);
        $deal = deal_generator::generate($phase['tiles'], $phase['types'], $phase['gen'], prng::create(3));
        $half = array_slice($deal['order'], 0, intdiv(count($deal['order']), 2));

        $result = replay::run($phase, $deal['figures'], 3, self::CONFIG, self::takes($half));

        $rules = new pile_rules($phase['tiles'], $deal['figures']);
        foreach ($half as $t) {
            $rules->take($t);
        }
        $this->assertSame('playing', $result['status']);
        $this->assertSame($rules->removed(), $result['removed']);
        $this->assertSame($rules->tray(), $result['tray']);
    }

    /**
     * A tap on a blocked or unknown tile is rejected (CA11).
     *
     * @return void
     */
    public function test_tampered_takes_are_rejected(): void {
        $phase = layout_repository::get_phase(4, 1);
        $deal = deal_generator::generate($phase['tiles'], $phase['types'], $phase['gen'], prng::create(1));
        $rules = new pile_rules($phase['tiles'], $deal['figures']);
        $blocked = array_values(array_diff(array_keys($phase['tiles']), $rules->free_tiles()))[0];

        foreach ([$blocked, 9999, -1] as $i) {
            $result = replay::run($phase, $deal['figures'], 1, self::CONFIG, [['t' => 'take', 'i' => $i]]);
            $this->assertSame(['valid' => false, 'index' => 0, 'reason' => 'notfree'], $result, "Tile {$i}");
        }
        $result = replay::run($phase, $deal['figures'], 1, self::CONFIG, [['t' => 'take', 'i' => '0']]);
        $this->assertSame('notfree', $result['reason']);
        $result = replay::run($phase, $deal['figures'], 1, self::CONFIG, [['t' => 'peek']]);
        $this->assertSame('badevent', $result['reason']);
    }

    /**
     * A full tray loses the phase; nothing but the second chance is accepted after it (CA03).
     *
     * @return void
     */
    public function test_full_tray_loses(): void {
        [$phase, $figures] = self::flat();

        $result = replay::run($phase, $figures, 1, self::CONFIG, self::takes(range(0, 5)));
        $this->assertSame('lost', $result['status']);

        $result = replay::run($phase, $figures, 1, self::CONFIG, self::takes(range(0, 6)));
        $this->assertSame(['valid' => false, 'index' => 6, 'reason' => 'afterloss'], $result);
    }

    /**
     * The second chance puts the last three tray tiles back, once per phase, and only on a full tray (CA07).
     *
     * @return void
     */
    public function test_second_chance(): void {
        [$phase, $figures] = self::flat();
        $config = ['freeboosters' => 2] + self::CONFIG;
        $rescue = ['t' => 'boost', 'b' => 'secondchance', 'via' => 'free'];

        $result = replay::run($phase, $figures, 1, $config, array_merge(self::takes(range(0, 5)), [$rescue]));
        $this->assertSame('playing', $result['status']);
        $this->assertSame([0, 1, 2], $result['tray']);
        $this->assertFalse($result['removed'][5]);
        $this->assertTrue($result['secondchanceused']);

        $events = array_merge(self::takes(range(0, 5)), [$rescue], self::takes([3, 4, 5]), [$rescue]);
        $this->assertSame('notapplicable', replay::run($phase, $figures, 1, $config, $events)['reason']);

        $this->assertSame('notapplicable', replay::run($phase, $figures, 1, $config, [$rescue])['reason']);

        $off = ['secondchance' => false] + $config;
        $events = array_merge(self::takes(range(0, 5)), [$rescue]);
        $this->assertSame('boosterdisabled', replay::run($phase, $figures, 1, $off, $events)['reason']);
    }

    /**
     * A help needs a correct answer for it or a free help; a wrong answer blocks it even for free helps (CA07, CA11).
     *
     * @return void
     */
    public function test_helps_must_be_paid(): void {
        [$phase, $figures] = self::flat();
        $slot = ['t' => 'boost', 'b' => 'extraslot', 'via' => 'answer'];

        $this->assertSame(
            ['valid' => false, 'index' => 0, 'reason' => 'unpaid'],
            replay::run($phase, $figures, 1, self::CONFIG, [$slot])
        );

        $paid = [['at' => 0, 'purpose' => 'booster', 'booster' => 'extraslot', 'correct' => true]];
        $result = replay::run($phase, $figures, 1, self::CONFIG, [$slot], $paid);
        $this->assertSame(7, $result['capacity']);
        $this->assertSame('notapplicable', replay::run(
            $phase,
            $figures,
            1,
            self::CONFIG,
            [$slot, $slot],
            array_merge($paid, $paid)
        )['reason'], 'The extra slot opens only once.');

        $unanswered = [['at' => 0, 'purpose' => 'booster', 'booster' => 'extraslot', 'correct' => null]];
        $this->assertSame('unpaid', replay::run($phase, $figures, 1, self::CONFIG, [$slot], $unanswered)['reason']);

        $wrong = [['at' => 0, 'purpose' => 'booster', 'booster' => 'hint', 'correct' => false]];
        $config = ['freeboosters' => 1] + self::CONFIG;
        $hint = ['t' => 'boost', 'b' => 'hint', 'via' => 'free'];
        $this->assertSame('boosterblocked', replay::run($phase, $figures, 1, $config, [$hint], $wrong)['reason']);
        $this->assertTrue(replay::run($phase, $figures, 1, $config, [$hint])['valid']);

        $off = ['hints' => false] + $config;
        $this->assertSame('boosterdisabled', replay::run($phase, $figures, 1, $off, [$hint])['reason']);
        $this->assertSame('unknownbooster', replay::run(
            $phase,
            $figures,
            1,
            $config,
            [['t' => 'boost', 'b' => 'teleport', 'via' => 'free']]
        )['reason']);
    }

    /**
     * Undo puts the last tile back, but never reaches past a trio that already vanished.
     *
     * @return void
     */
    public function test_undo(): void {
        [$phase, $figures] = self::flat();
        $config = ['freeboosters' => 2] + self::CONFIG;
        $undo = ['t' => 'boost', 'b' => 'undo', 'via' => 'free'];

        $result = replay::run($phase, $figures, 1, $config, array_merge(self::takes([0, 1]), [$undo]));
        $this->assertSame([0], $result['tray']);
        $this->assertFalse($result['removed'][1]);

        $events = array_merge(self::takes([0, 6, 12]), [$undo]);
        $this->assertSame('notapplicable', replay::run($phase, $figures, 1, $config, $events)['reason']);
        $this->assertSame('notapplicable', replay::run($phase, $figures, 1, $config, [$undo])['reason']);
    }

    /**
     * A question for a question trio, or a card, without such a trio formed is rejected (CA11).
     *
     * @return void
     */
    public function test_service_without_trio_is_rejected(): void {
        [$phase, $figures] = self::flat();
        $question = [['at' => 0, 'purpose' => 'tile', 'booster' => null, 'correct' => true]];
        $this->assertSame(
            ['valid' => false, 'index' => -1, 'reason' => 'questionwithouttrio'],
            replay::run($phase, $figures, 1, self::CONFIG, [], $question)
        );
        $this->assertSame('cardwithouttrio', replay::run($phase, $figures, 1, self::CONFIG, [], [], [['at' => 0]])['reason']);
        $this->assertSame('futureitem', replay::run($phase, $figures, 1, self::CONFIG, [], [], [['at' => 3]])['reason']);
    }

    /**
     * A question trio served after it formed is accepted, and its correct answer pays for a later help (CA06).
     *
     * @return void
     */
    public function test_question_trio_reward_pays_a_help(): void {
        $q = deal_generator::QUESTION;
        [$phase, $figures] = self::flat([$q, $q, $q, 0, 0, 0, 1, 1, 1, 2, 2, 2, 3, 3, 3, 4, 4, 4]);
        $answers = [['at' => 3, 'purpose' => 'tile', 'booster' => null, 'correct' => true]];
        $events = array_merge(self::takes([0, 1, 2]), [['t' => 'boost', 'b' => 'hint', 'via' => 'free']]);

        $result = replay::run($phase, $figures, 1, self::CONFIG, $events, $answers);

        $this->assertTrue($result['valid']);
        $this->assertSame(0, $result['freecredits']);
        $this->assertSame(1, $result['boostersused']);
        $early = [['at' => 2, 'purpose' => 'tile', 'booster' => null, 'correct' => true]];
        $this->assertSame('questionwithouttrio', replay::run($phase, $figures, 1, self::CONFIG, $events, $early)['reason']);
    }

    /**
     * The shuffle help rearranges the board with the attempt's seed and keeps the same figures on it.
     *
     * @return void
     */
    public function test_shuffle(): void {
        $phase = layout_repository::get_phase(6, 7);
        $deal = deal_generator::generate($phase['tiles'], $phase['types'], $phase['gen'], prng::create(21));
        $events = array_merge(
            self::takes(array_slice($deal['order'], 0, 10)),
            [['t' => 'boost', 'b' => 'shuffle', 'via' => 'free']]
        );

        $result = replay::run($phase, $deal['figures'], 21, ['freeboosters' => 1] + self::CONFIG, $events);

        $this->assertTrue($result['valid']);
        $this->assertSame(1, $result['shuffles']);
        $onboard = fn(array $figs): array => array_count_values(array_intersect_key(
            $figs,
            array_filter($result['removed'], fn(bool $gone): bool => !$gone)
        ));
        $this->assertEquals($onboard($deal['figures']), $onboard($result['figures']));
        $this->assertNotSame($deal['figures'], $result['figures']);
    }

    /**
     * Nothing is accepted after the phase is won.
     *
     * @return void
     */
    public function test_nothing_after_a_win(): void {
        [$phase, $figures] = self::flat();
        $order = [0, 6, 12, 1, 7, 13, 2, 8, 14, 3, 9, 15, 4, 10, 16, 5, 11, 17];
        $events = array_merge(self::takes($order), [['t' => 'take', 'i' => 0]]);

        $this->assertSame('won', replay::run($phase, $figures, 1, self::CONFIG, self::takes($order))['status']);
        $this->assertSame('afterwin', replay::run($phase, $figures, 1, self::CONFIG, $events)['reason']);
    }
}
