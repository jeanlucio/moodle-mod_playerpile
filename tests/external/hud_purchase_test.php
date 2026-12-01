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

namespace mod_playerpile\external;

use core_external\external_api;
use mod_playerpile\local\questions_repository;
use mod_playerpile\tests\playerhud_fixture;

/**
 * Tests for the web services that offer and sell PlayerHUD resources during a phase.
 *
 * @package    mod_playerpile
 * @category   test
 * @copyright  2026 Jean Lúcio
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \mod_playerpile\external\buy_help
 * @covers     \mod_playerpile\external\buy_question_hint
 * @covers     \mod_playerpile\external\start_attempt
 * @covers     \mod_playerpile\external\draw_question
 * @covers     \mod_playerpile\external\finish_attempt
 */
final class hud_purchase_test extends \advanced_testcase {
    use playerhud_fixture;

    /**
     * Without PlayerHUD in the course, the game offers no price at all.
     *
     * @return void
     */
    public function test_no_price_without_playerhud(): void {
        $this->resetAfterTest();
        $course = $this->getDataGenerator()->create_course();
        $cm = $this->getDataGenerator()->create_module('playerpile', ['course' => $course->id, 'hud_help_item' => 5,
            'hud_hint_item' => 5]);
        questions_repository::add_question(
            (int)$cm->id,
            'truefalse',
            'Q',
            'A hint',
            [['text' => 'True', 'iscorrect' => true], ['text' => 'False', 'iscorrect' => false]],
            2
        );
        $this->setUser($this->getDataGenerator()->create_and_enrol($course, 'student'));

        $start = external_api::clean_returnvalue(start_attempt::execute_returns(), start_attempt::execute($cm->cmid));
        $drawn = external_api::clean_returnvalue(
            draw_question::execute_returns(),
            draw_question::execute($cm->cmid, $start['attemptid'], 0, [], 'booster', 'shuffle')
        );

        $this->assertArrayNotHasKey('helpcost', $start);
        $this->assertArrayNotHasKey('hintcost', $drawn);
        $this->assertSame('', $drawn['hint']);
    }

    /**
     * With PlayerHUD, the game gets the prices with the units held, and buys a help and a hint through the services;
     * a user who may not play is refused.
     *
     * @return void
     */
    public function test_prices_and_purchases(): void {
        $this->resetAfterTest();
        $this->require_playerhud();
        $course = $this->getDataGenerator()->create_course();
        $block = $this->add_playerhud_block($course);
        $item = $this->add_playerhud_item($block, 'Lamp & Co');
        $cm = $this->getDataGenerator()->create_module('playerpile', ['course' => $course->id, 'freeboosters' => 0,
            'hud_help_item' => $item, 'hud_hint_item' => $item, 'hud_hint_qty' => 2]);
        questions_repository::add_question(
            (int)$cm->id,
            'truefalse',
            'Q',
            'A hint',
            [['text' => 'True', 'iscorrect' => true], ['text' => 'False', 'iscorrect' => false]],
            2
        );
        $student = $this->getDataGenerator()->create_and_enrol($course, 'student');
        $this->give_playerhud_item($block, $item, (int)$student->id, 4);
        $this->setUser($student);

        $start = external_api::clean_returnvalue(start_attempt::execute_returns(), start_attempt::execute($cm->cmid));
        $this->assertSame(['item' => 'Lamp & Co', 'qty' => 1, 'have' => 4], $start['helpcost']);
        $drawn = external_api::clean_returnvalue(
            draw_question::execute_returns(),
            draw_question::execute($cm->cmid, $start['attemptid'], 0, [], 'booster', 'shuffle')
        );
        $this->assertSame(['item' => 'Lamp & Co', 'qty' => 2, 'have' => 4], $drawn['hintcost']);

        $hint = external_api::clean_returnvalue(
            buy_question_hint::execute_returns(),
            buy_question_hint::execute($cm->cmid, $start['attemptid'], $drawn['attemptquestionid'])
        );
        $this->assertStringContainsString('A hint', $hint['hint']);
        $this->assertSame(2, $hint['have']);
        $again = external_api::clean_returnvalue(
            draw_question::execute_returns(),
            draw_question::execute($cm->cmid, $start['attemptid'], 0, [], 'booster', 'shuffle')
        );
        $this->assertSame($hint['hint'], $again['hint']);
        $this->assertArrayNotHasKey('hintcost', $again);

        $help = external_api::clean_returnvalue(
            buy_help::execute_returns(),
            buy_help::execute($cm->cmid, $start['attemptid'], 0, [], 'extraslot')
        );
        $this->assertSame(['eventoffset' => 0, 'have' => 1], $help);

        $this->setUser($this->getDataGenerator()->create_user());
        $this->expectException(\require_login_exception::class);
        buy_help::execute($cm->cmid, $start['attemptid'], 0, [], 'undo');
    }

    /**
     * A defeat that uses up the last one tells the game whether the Lobby sells one more, so its message does not say
     * the campaign is over.
     *
     * @return void
     */
    public function test_finish_tells_the_game_a_defeat_can_be_bought(): void {
        $this->resetAfterTest();
        $this->require_playerhud();
        $course = $this->getDataGenerator()->create_course();
        $block = $this->add_playerhud_block($course);
        $ticket = $this->add_playerhud_item($block, 'Ticket');
        $student = $this->getDataGenerator()->create_and_enrol($course, 'student');
        $settings = ['course' => $course->id, 'maxattempts' => 1, 'secondchance' => 0];
        $plain = $this->getDataGenerator()->create_module('playerpile', $settings);
        $sold = $this->getDataGenerator()->create_module('playerpile', $settings + ['hud_retry_cost_item' => $ticket]);
        $this->setUser($student);

        foreach ([[$plain, false], [$sold, true]] as [$cm, $expected]) {
            $start = start_attempt::execute($cm->cmid);
            $rules = new \mod_playerpile\local\pile_rules(
                array_map(fn(array $t): array => [$t['x'], $t['y'], $t['z']], $start['tiles']),
                $start['figures']
            );
            $events = [];
            while (!$rules->is_full()) {
                // A figure not in the tray yet fills it fastest.
                $intray = array_map(fn(array $g): int => $g[0], $rules->tray_groups());
                $free = $rules->free_tiles();
                $pick = $free[0];
                foreach ($free as $t) {
                    if (!in_array($rules->figures()[$t], $intray, true)) {
                        $pick = $t;
                        break;
                    }
                }
                $rules->take($pick);
                $events[] = ['t' => 'take', 'i' => $pick, 'b' => '', 'via' => ''];
            }
            $result = external_api::clean_returnvalue(
                finish_attempt::execute_returns(),
                finish_attempt::execute($cm->cmid, $start['attemptid'], 0, $events)
            );
            $this->assertSame(['lost', 0, $expected], [$result['status'], $result['attemptsleft'], $result['canbuyretry']]);
        }
    }
}
