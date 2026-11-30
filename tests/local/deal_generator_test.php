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
 * Tests for the deal generator and its PRNG (SCOPE section 4.5, CA04, CA21).
 *
 * @package    mod_playerpile
 * @category   test
 * @copyright  2026 Jean Lúcio
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \mod_playerpile\local\deal_generator
 * @covers     \mod_playerpile\local\prng
 */
final class deal_generator_test extends \advanced_testcase {
    /** @var int Seeds tried per layout here; the 10,000 per layout run in tools/layouts/validate.js. */
    private const SAMPLE_SEEDS = 50;

    /**
     * Vectors computed by the JavaScript reference (tools/layouts/vectors.js).
     *
     * @return array
     */
    private static function vectors(): array {
        return json_decode(file_get_contents(__DIR__ . '/../fixtures/engine_vectors.json'), true);
    }

    /**
     * The PHP generator draws the same numbers as prng.js.
     *
     * @return void
     */
    public function test_prng_matches_javascript(): void {
        foreach (self::vectors()['prng'] as $case) {
            $rng = prng::create($case['seed']);
            foreach ($case['values'] as $k => $expected) {
                $this->assertSame((float)$expected, $rng(), "Seed {$case['seed']}, draw {$k}");
            }
        }
    }

    /**
     * Same layout, seed and special tiles give exactly the deal and solution order deal.js gives.
     *
     * @return void
     */
    public function test_deals_match_javascript(): void {
        foreach (self::vectors()['deals'] as $case) {
            $phase = layout_repository::get_phase($case['level'], $case['phase']);
            $deal = deal_generator::generate(
                $phase['tiles'],
                $phase['types'],
                $phase['gen'],
                prng::create($case['seed']),
                $case['specials']
            );
            $where = "L{$case['level']}P{$case['phase']} seed {$case['seed']}";
            $this->assertSame($case['figures'], $deal['figures'], $where);
            $this->assertSame($case['order'], $deal['order'], $where);
        }
    }

    /**
     * The shuffle help rearranges the board exactly like deal.js, from the same tray.
     *
     * @return void
     */
    public function test_reshuffle_matches_javascript(): void {
        foreach (self::vectors()['shuffles'] as $case) {
            $phase = layout_repository::get_phase($case['level'], $case['phase']);
            $out = deal_generator::reshuffle(
                $phase['tiles'],
                $case['removed'],
                $case['before'],
                $case['tray'],
                $case['capacity'],
                $phase['gen'],
                prng::create($case['seed'] + 99)
            );
            $where = "L{$case['level']}P{$case['phase']} seed {$case['seed']} capacity {$case['capacity']}";
            $this->assertSame($case['figures'], $out['figures'], $where);
            $this->assertSame($case['order'], $out['order'], $where);
        }
    }

    /**
     * Every sampled deal of every layout, with special tiles, is winnable by its own solution, and every figure comes
     * in trios (CA04).
     *
     * @return void
     */
    public function test_sampled_deals_are_solvable(): void {
        foreach (layout_repository::all_phases() as $phase) {
            $specials = deal_generator::special_counts(intdiv($phase['count'], 3), 2, 1);
            for ($seed = 1; $seed <= self::SAMPLE_SEEDS; $seed++) {
                $deal = deal_generator::generate(
                    $phase['tiles'],
                    $phase['types'],
                    $phase['gen'],
                    prng::create($seed),
                    $specials
                );
                $where = "L{$phase['level']}P{$phase['phase']} seed {$seed}";
                foreach (array_count_values($deal['figures']) as $figure => $count) {
                    $this->assertSame(0, $count % 3, "$where: figure {$figure}");
                }
                $this->assertTrue(deal_generator::solution_wins($phase['tiles'], $deal['figures'], $deal['order']), $where);
            }
        }
    }

    /**
     * Special trios never exceed a third of the trios, and questions take priority over books.
     *
     * @return void
     */
    public function test_special_counts_cap(): void {
        $this->assertSame(['questions' => 3, 'books' => 0], deal_generator::special_counts(10, 5, 3));
        $this->assertSame(['questions' => 2, 'books' => 1], deal_generator::special_counts(10, 2, 3));
        $this->assertSame(['questions' => 5, 'books' => 3], deal_generator::special_counts(50, 5, 3));
        $this->assertSame(['questions' => 0, 'books' => 0], deal_generator::special_counts(2, 5, 3));
    }

    /**
     * Books tend to the upper layers and questions to the lower ones (D6), over many deals of a deep layout.
     *
     * @return void
     */
    public function test_books_sit_higher_than_questions(): void {
        $phase = layout_repository::get_phase(10, 10);
        $specials = ['questions' => 3, 'books' => 3];
        $bookz = 0;
        $questionz = 0;
        for ($seed = 1; $seed <= 40; $seed++) {
            $deal = deal_generator::generate(
                $phase['tiles'],
                $phase['types'],
                $phase['gen'],
                prng::create($seed),
                $specials
            );
            foreach ($deal['figures'] as $i => $figure) {
                if ($figure === deal_generator::BOOK) {
                    $bookz += $phase['tiles'][$i][2];
                } else if ($figure === deal_generator::QUESTION) {
                    $questionz += $phase['tiles'][$i][2];
                }
            }
        }
        $this->assertGreaterThan($questionz, $bookz);
    }

    /**
     * The same seed always gives the same deal.
     *
     * @return void
     */
    public function test_same_seed_same_deal(): void {
        $phase = layout_repository::get_phase(5, 5);
        $specials = ['questions' => 2, 'books' => 1];
        $a = deal_generator::deal_for_attempt($phase, $specials, 4242);
        $b = deal_generator::deal_for_attempt($phase, $specials, 4242);
        $this->assertSame(4242, $a['seed']);
        $this->assertSame($a, $b);
    }

    /**
     * A deal whose solution does not win is replaced by one from the next seed (CA21).
     *
     * @return void
     */
    public function test_failed_deal_is_replaced(): void {
        $phase = layout_repository::get_phase(2, 3);
        deal_generator::force_failures_for_tests(1);

        $deal = deal_generator::deal_for_attempt($phase, ['questions' => 0, 'books' => 0], 77);

        $this->assertDebuggingCalled();
        $this->assertNotSame(77, $deal['seed']);
        $this->assertSame((77 + 0x9E3779B1) & 0xFFFFFFFF, $deal['seed']);
    }

    /**
     * When every try fails, the attempt is refused instead of handing out a phase without a solution (CA21).
     *
     * @return void
     */
    public function test_every_deal_failing_throws(): void {
        $phase = layout_repository::get_phase(2, 3);
        deal_generator::force_failures_for_tests(3);

        try {
            deal_generator::deal_for_attempt($phase, ['questions' => 0, 'books' => 0], 77);
            $this->fail('Expected moodle_exception');
        } catch (\moodle_exception $e) {
            $this->assertSame('dealfailed', $e->errorcode);
        }
        $this->assertDebuggingCalledCount(3);
    }

    /**
     * The shuffle help keeps the same figures on the board and a winning order from the current tray.
     *
     * @return void
     */
    public function test_shuffle_keeps_figures_and_a_solution(): void {
        $phase = layout_repository::get_phase(6, 4);
        $deal = deal_generator::generate(
            $phase['tiles'],
            $phase['types'],
            $phase['gen'],
            prng::create(5),
            ['questions' => 2, 'books' => 1]
        );
        $rules = new pile_rules($phase['tiles'], $deal['figures']);
        foreach (array_slice($deal['order'], 0, 20) as $t) {
            $rules->take($t);
        }
        $out = deal_generator::reshuffle(
            $phase['tiles'],
            $rules->removed(),
            $deal['figures'],
            $rules->tray_groups(),
            6,
            $phase['gen'],
            prng::create(11)
        );

        $board = fn(array $figs): array => array_count_values(array_intersect_key(
            $figs,
            array_filter($rules->removed(), fn(bool $gone): bool => !$gone)
        ));
        $this->assertEquals($board($deal['figures']), $board($out['figures']));
        $rules->set_figures($out['figures']);
        foreach ($out['order'] as $t) {
            $this->assertTrue($rules->is_free($t));
            $rules->take($t);
            $this->assertFalse($rules->is_full());
        }
        $this->assertTrue($rules->is_cleared());
    }
}
