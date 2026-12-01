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
 * Tests for the PlayerHUD resources of an activity.
 *
 * @package    mod_playerpile
 * @category   test
 * @copyright  2026 Jean Lúcio
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace mod_playerpile\local;

use mod_playerpile\tests\playerhud_fixture;

/**
 * Tests for hud_shop and hud_service: the prize of a phase won, and the help, hint and defeat paid with an item
 * (SCOPE section 4.13, CA24).
 *
 * @covers \mod_playerpile\local\hud_shop
 * @covers \mod_playerpile\local\hud_service
 * @covers \mod_playerpile\local\replay
 * @covers \mod_playerpile\local\question_service
 */
final class hud_shop_test extends \advanced_testcase {
    use playerhud_fixture;

    /** @var \stdClass Course. */
    private \stdClass $course;

    /** @var \stdClass Student. */
    private \stdClass $student;

    /** @var int PlayerHUD block instance. */
    private int $block;

    /** @var int PlayerHUD item. */
    private int $item;

    #[\Override]
    protected function setUp(): void {
        parent::setUp();
        $this->resetAfterTest();
        $this->require_playerhud();
        $this->course = $this->getDataGenerator()->create_course();
        $this->student = $this->getDataGenerator()->create_and_enrol($this->course, 'student');
        $this->block = $this->add_playerhud_block($this->course);
        $this->item = $this->add_playerhud_item($this->block, 'Potion & Co', 5);
    }

    #[\Override]
    protected function tearDown(): void {
        hud_service::force_legacy_api_for_tests(false);
        parent::tearDown();
    }

    /**
     * An activity of the course, as stored.
     *
     * @param array $settings Settings.
     * @return \stdClass
     */
    private function activity(array $settings): \stdClass {
        global $DB;
        $instance = $this->getDataGenerator()->create_module('playerpile', ['course' => $this->course->id] + $settings);
        return $DB->get_record('playerpile', ['id' => $instance->id], '*', MUST_EXIST);
    }

    /**
     * Units of the item the student holds.
     *
     * @return int
     */
    private function held(): int {
        return $this->playerhud_quantity($this->block, $this->item, (int)$this->student->id);
    }

    /**
     * The first tap of the attempt's winning order, a free tile.
     *
     * @param \stdClass $attempt The attempt.
     * @return array The event.
     */
    private static function first_take(\stdClass $attempt): array {
        $phase = layout_repository::get_phase((int)$attempt->attemptlevel, (int)$attempt->attemptphase);
        $order = deal_generator::generate(
            $phase['tiles'],
            $phase['types'],
            $phase['gen'],
            prng::create((int)$attempt->seed),
            ['questions' => (int)$attempt->questiontrios, 'books' => (int)$attempt->booktrios]
        )['order'];
        return ['t' => 'take', 'i' => $order[0], 'b' => '', 'via' => ''];
    }

    /**
     * Asserts that a call throws a moodle_exception with the given code.
     *
     * @param string $code Expected error code.
     * @param callable $call The call.
     * @return void
     */
    private function assert_refused(string $code, callable $call): void {
        try {
            $call();
            $this->fail("Expected {$code}.");
        } catch (\moodle_exception $e) {
            $this->assertSame($code, $e->errorcode);
        }
    }

    /**
     * A resource is off without its item, without a block in the course, or with an item of another block.
     *
     * @return void
     */
    public function test_cost_is_off_unless_configured(): void {
        $userid = (int)$this->student->id;
        $this->assertNull(hud_shop::cost($this->activity([]), 'help', $userid));

        $this->give_playerhud_item($this->block, $this->item, $userid, 3);
        $cost = hud_shop::cost($this->activity(['hud_help_item' => $this->item, 'hud_help_qty' => 2]), 'help', $userid);
        $this->assertSame(['blockinstanceid' => $this->block, 'itemid' => $this->item, 'qty' => 2, 'have' => 3,
            'item' => 'Potion & Co'], $cost);

        $other = $this->getDataGenerator()->create_course();
        $foreign = $this->add_playerhud_item($this->add_playerhud_block($other), 'Foreign');
        $this->assertNull(hud_shop::cost($this->activity(['hud_help_item' => $foreign]), 'help', $userid));

        // An activity copied to a course without the block keeps the item id, and the resource is off there.
        $withoutblock = (object)['course' => $this->getDataGenerator()->create_course()->id, 'hud_help_item' => $this->item,
            'hud_help_qty' => 1];
        $this->assertNull(hud_shop::cost($withoutblock, 'help', $userid));
    }

    /**
     * Without a free help, a help is bought with the item, the replay accepts it as paid and the spend is recorded;
     * without enough units nothing is spent (CA24).
     *
     * @return void
     */
    public function test_buy_help(): void {
        global $DB;
        $userid = (int)$this->student->id;
        $playerpile = $this->activity(['freeboosters' => 0, 'hud_help_item' => $this->item, 'hud_help_qty' => 2]);
        $this->give_playerhud_item($this->block, $this->item, $userid, 3);
        $attempt = attempt_manager::start($playerpile, $userid);

        $bought = hud_shop::buy_help($playerpile, $userid, (int)$attempt->id, 0, [self::first_take($attempt)], 'undo');

        $this->assertSame(['eventoffset' => 1, 'have' => 1], $bought);
        $this->assertSame(1, $this->held());
        $spend = $DB->get_record('playerpile_hud_spends', ['attemptid' => $attempt->id], '*', MUST_EXIST);
        $this->assertSame(['help', 'undo', 1, 2], [$spend->purpose, $spend->booster, (int)$spend->eventoffset,
            (int)$spend->qty]);
        $saved = attempt_manager::save($playerpile, $userid, (int)$attempt->id, 1, [['t' => 'boost', 'i' => -1,
            'b' => 'undo', 'via' => 'answer']]);
        $this->assertSame(2, $saved['eventoffset']);

        $this->assert_refused('hudnotenough', fn() => hud_shop::buy_help(
            $playerpile,
            $userid,
            (int)$attempt->id,
            2,
            [],
            'extraslot'
        ));
        $this->assertSame(1, $this->held());
        $this->assertSame(1, $DB->count_records('playerpile_hud_spends', ['attemptid' => $attempt->id]));
    }

    /**
     * A help is not bought while a free help or a help already paid can pay for it, nor when it does not apply.
     *
     * @return void
     */
    public function test_buy_help_only_when_nothing_cheaper_pays(): void {
        $userid = (int)$this->student->id;
        $this->give_playerhud_item($this->block, $this->item, $userid, 5);
        $free = $this->activity(['freeboosters' => 1, 'hud_help_item' => $this->item]);
        $attempt = attempt_manager::start($free, $userid);
        $this->assert_refused('hudhelpnotdue', fn() => hud_shop::buy_help(
            $free,
            $userid,
            (int)$attempt->id,
            0,
            [],
            'shuffle'
        ));

        $paid = $this->activity(['freeboosters' => 0, 'hud_help_item' => $this->item]);
        $attempt = attempt_manager::start($paid, $userid);
        $this->assert_refused('hudhelpnotdue', fn() => hud_shop::buy_help($paid, $userid, (int)$attempt->id, 0, [], 'undo'));
        hud_shop::buy_help($paid, $userid, (int)$attempt->id, 0, [], 'shuffle');
        $this->assert_refused('hudhelpnotdue', fn() => hud_shop::buy_help(
            $paid,
            $userid,
            (int)$attempt->id,
            0,
            [],
            'shuffle'
        ));
        $this->assertSame(4, $this->held());

        // Logging a help as paid with no purchase (or answer) behind it is refused by the replay.
        $this->assert_refused('invalideventlog', fn() => attempt_manager::save($paid, $userid, (int)$attempt->id, 0, [
            ['t' => 'boost', 'i' => -1, 'b' => 'extraslot', 'via' => 'answer'],
        ]));
    }

    /**
     * The hint of an open question is bought once, offered only while the question is open and has a hint.
     *
     * @return void
     */
    public function test_buy_hint(): void {
        global $DB;
        $userid = (int)$this->student->id;
        $playerpile = $this->activity(['freeboosters' => 0, 'questionhints' => 0, 'hud_hint_item' => $this->item]);
        $context = \context_module::instance(get_coursemodule_from_instance('playerpile', $playerpile->id)->id);
        $qid = questions_repository::add_question(
            (int)$playerpile->id,
            'truefalse',
            'Is the Sun a star?',
            'It shines by itself.',
            [['text' => 'True', 'iscorrect' => true], ['text' => 'False', 'iscorrect' => false]],
            2
        );
        $wrong = (int)$DB->get_field('playerpile_question_answers', 'id', ['questionid' => $qid, 'iscorrect' => 0]);
        $this->give_playerhud_item($this->block, $this->item, $userid, 2);
        $attempt = attempt_manager::start($playerpile, $userid);
        $drawn = question_service::draw($playerpile, $context, $userid, (int)$attempt->id, 0, [], 'booster', 'shuffle');
        $row = $DB->get_record('playerpile_attempt_questions', ['id' => $drawn['attemptquestionid']]);

        $offer = hud_shop::hint_offer($playerpile, $context, $userid, $row);
        $this->assertSame('', $offer['hint']);
        $this->assertSame(2, $offer['cost']['have']);

        $bought = hud_shop::buy_hint($playerpile, $context, $userid, (int)$attempt->id, (int)$row->id);
        $this->assertStringContainsString('It shines by itself.', $bought['hint']);
        $this->assertSame(1, $bought['have']);
        $again = hud_shop::buy_hint($playerpile, $context, $userid, (int)$attempt->id, (int)$row->id);
        $this->assertSame($bought['hint'], $again['hint']);
        $this->assertSame(1, $this->held());
        $this->assertSame(['hint' => $bought['hint'], 'cost' => null], hud_shop::hint_offer(
            $playerpile,
            $context,
            $userid,
            $row
        ));

        question_service::answer($playerpile, $context, $userid, (int)$attempt->id, (int)$row->id, $wrong);
        $this->assert_refused('questionnotopen', fn() => hud_shop::buy_hint(
            $playerpile,
            $context,
            $userid,
            (int)$attempt->id,
            (int)$row->id
        ));

        // A question without a hint offers none.
        $DB->set_field('playerpile_questions', 'hint', '', ['id' => $qid]);
        $drawn = question_service::draw($playerpile, $context, $userid, (int)$attempt->id, 0, [], 'booster', 'extraslot');
        $this->assert_refused('hudunavailable', fn() => hud_shop::buy_hint(
            $playerpile,
            $context,
            $userid,
            (int)$attempt->id,
            $drawn['attemptquestionid']
        ));
        $this->assertSame(1, $this->held());
    }

    /**
     * A help question closed unanswered and answered wrong after the help was bought does not invalidate the moves the
     * purchase paid for: the answer takes effect where it was given.
     *
     * @return void
     */
    public function test_late_wrong_answer_does_not_break_the_log(): void {
        global $DB;
        $userid = (int)$this->student->id;
        $playerpile = $this->activity(['freeboosters' => 0, 'hud_help_item' => $this->item]);
        $context = \context_module::instance(get_coursemodule_from_instance('playerpile', $playerpile->id)->id);
        $qid = questions_repository::add_question(
            (int)$playerpile->id,
            'truefalse',
            'Q',
            '',
            [['text' => 'True', 'iscorrect' => true], ['text' => 'False', 'iscorrect' => false]],
            2
        );
        $wrong = (int)$DB->get_field('playerpile_question_answers', 'id', ['questionid' => $qid, 'iscorrect' => 0]);
        $this->give_playerhud_item($this->block, $this->item, $userid, 1);
        $attempt = attempt_manager::start($playerpile, $userid);

        $drawn = question_service::draw($playerpile, $context, $userid, (int)$attempt->id, 0, [], 'booster', 'shuffle');
        hud_shop::buy_help($playerpile, $userid, (int)$attempt->id, 0, [], 'shuffle');
        attempt_manager::save($playerpile, $userid, (int)$attempt->id, 0, [['t' => 'boost', 'i' => -1, 'b' => 'shuffle',
            'via' => 'answer']]);
        question_service::answer($playerpile, $context, $userid, (int)$attempt->id, $drawn['attemptquestionid'], $wrong);

        $attempt = $DB->get_record('playerpile_attempts', ['id' => $attempt->id]);
        $saved = attempt_manager::save($playerpile, $userid, (int)$attempt->id, 1, [self::first_take($attempt)]);
        $this->assertSame(2, $saved['eventoffset']);
        $answered = $DB->get_record('playerpile_attempt_questions', ['id' => $drawn['attemptquestionid']]);
        $this->assertSame(1, (int)$answered->eventoffset);
    }

    /**
     * With no defeat left, one more is bought with the item and the campaign goes on; it is not sold before.
     *
     * @return void
     */
    public function test_buy_retry(): void {
        $userid = (int)$this->student->id;
        $playerpile = $this->activity(['maxattempts' => 1, 'secondchance' => 0, 'hud_retry_cost_item' => $this->item,
            'hud_retry_cost_qty' => 2]);
        $this->give_playerhud_item($this->block, $this->item, $userid, 3);
        $generator = $this->getDataGenerator()->get_plugin_generator('mod_playerpile');

        $this->assertNull(hud_shop::retry_offer($playerpile, $userid));
        $this->assert_refused('hudretrynotdue', fn() => hud_shop::buy_retry($playerpile, $userid));
        $generator->play_phase($playerpile, $userid, false);
        $this->assertSame(0, attempt_manager::attempts_left($playerpile, $userid));
        $this->assertSame(3, hud_shop::retry_offer($playerpile, $userid)['have']);

        hud_shop::buy_retry($playerpile, $userid);

        $this->assertSame(1, attempt_manager::attempts_left($playerpile, $userid));
        $this->assertSame(1, hud_shop::retries_bought($playerpile, $userid));
        $this->assertSame(1, $this->held());
        $this->assertSame('won', $generator->play_phase($playerpile, $userid)['status']);
        $generator->play_phase($playerpile, $userid, false);
        $this->assert_refused('hudnotenough', fn() => hud_shop::buy_retry($playerpile, $userid));
    }

    /**
     * The prize is granted, with its XP, once for each phase won, and never for a defeat (CA24).
     *
     * @return void
     */
    public function test_prize_for_each_phase_won(): void {
        $userid = (int)$this->student->id;
        $playerpile = $this->activity(['endlevel' => 1, 'secondchance' => 0, 'hud_win_grant_item' => $this->item,
            'hud_win_grant_qty' => 2]);
        $generator = $this->getDataGenerator()->get_plugin_generator('mod_playerpile');

        $generator->play_phase($playerpile, $userid, false);
        $this->assertSame(0, $this->held());
        $generator->play_phase($playerpile, $userid);
        $this->assertSame(2, $this->held());
        $generator->play_phase($playerpile, $userid);
        $this->assertSame(4, $this->held());
        $player = \block_playerhud\game::get_player($this->block, $userid);
        $this->assertSame(20, (int)$player->currentxp);
    }

    /**
     * Without an item for the prize, a phase won grants nothing.
     *
     * @return void
     */
    public function test_no_prize_without_item(): void {
        $userid = (int)$this->student->id;
        $playerpile = $this->activity(['endlevel' => 1]);
        $this->getDataGenerator()->get_plugin_generator('mod_playerpile')->play_phase($playerpile, $userid);
        $this->assertSame(0, $this->held());
    }

    /**
     * The block's enabled items and their XP, through PlayerHUD's batch functions or, on an older PlayerHUD, its table.
     *
     * @return void
     */
    public function test_items_and_xp_with_both_apis(): void {
        $disabled = $this->add_playerhud_item($this->block, 'Hidden', 9, false);
        foreach ([false, true] as $legacy) {
            hud_service::force_legacy_api_for_tests($legacy);
            $names = array_map(fn(\stdClass $i): string => $i->name, hud_service::get_items_for_block($this->block));
            $this->assertSame(['Potion & Co'], $names);
            $this->assertSame([$this->item => 5], hud_service::get_xp_for_items($this->block, [$this->item, $disabled]));
        }
    }

    /**
     * PlayerHUD's economy panel counts each activity's prize once for each phase of its level range.
     *
     * @return void
     */
    public function test_grant_potential(): void {
        global $CFG;
        require_once($CFG->dirroot . '/mod/playerpile/lib.php');
        $this->activity(['name' => 'Pile', 'startlevel' => 2, 'endlevel' => 3, 'hud_win_grant_item' => $this->item,
            'hud_win_grant_qty' => 2]);
        $this->activity(['hud_win_grant_item' => $this->add_playerhud_item($this->block, 'No XP')]);
        $this->activity([]);

        $this->assertSame([[
            'name' => 'Pile',
            'xp_each' => 10,
            'drop_count' => 0,
            'total_uses' => 20,
            'xp_total' => 200,
            'is_quest' => false,
            'infinite' => false,
        ]], playerpile_playerhud_grant_potential($this->block));
        $this->assertSame([], playerpile_playerhud_grant_potential($this->block + 1000));
    }
}
