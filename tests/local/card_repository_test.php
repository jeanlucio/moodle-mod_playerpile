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
 * Tests for the information cards (SCOPE section 4.4, CA08, CA11).
 *
 * @package    mod_playerpile
 * @category   test
 * @copyright  2026 Jean Lúcio
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \mod_playerpile\local\card_repository
 * @covers     \mod_playerpile\local\attempt_manager
 */
final class card_repository_test extends \advanced_testcase {
    /** @var \stdClass Activity. */
    private \stdClass $playerpile;

    /** @var \context_module Its context. */
    private \context_module $context;

    /** @var \stdClass Student. */
    private \stdClass $student;

    /**
     * An activity with one book trio per phase and no question trio, and a student.
     *
     * @return void
     */
    protected function setUp(): void {
        global $DB;
        parent::setUp();
        $this->resetAfterTest();
        $course = $this->getDataGenerator()->create_course();
        $instance = $this->getDataGenerator()->create_module('playerpile', ['course' => $course->id, 'booktrios' => 1,
            'questiontrios' => 0]);
        $this->playerpile = $DB->get_record('playerpile', ['id' => $instance->id]);
        $this->context = \context_module::instance($instance->cmid);
        $this->student = $this->getDataGenerator()->create_and_enrol($course, 'student');
    }

    /**
     * Adds a card through the repository, the way the form does.
     *
     * @param string $title Title.
     * @param int $level Level, 0 for any.
     * @return int
     */
    private function add_card(string $title, int $level = 0): int {
        return card_repository::save((int)$this->playerpile->id, (object)[
            'id' => 0,
            'title' => $title,
            'content_editor' => ['text' => "<p>About {$title}.</p>", 'format' => FORMAT_HTML, 'itemid' => 0],
            'cardlevel' => $level,
            'cardphase' => 0,
        ], $this->context, 2);
    }

    /**
     * The winning order of the attempt as events, and how many events lead to its book trio.
     *
     * @param \stdClass $attempt The attempt.
     * @return array [events, event count right after the book trio]
     */
    private function solution(\stdClass $attempt): array {
        $phase = layout_repository::get_phase((int)$attempt->attemptlevel, (int)$attempt->attemptphase);
        $figures = attempt_manager::deal($attempt, $phase);
        $order = deal_generator::generate(
            $phase['tiles'],
            $phase['types'],
            $phase['gen'],
            prng::create((int)$attempt->seed),
            ['questions' => 0, 'books' => (int)$attempt->booktrios]
        )['order'];
        $rules = new pile_rules($phase['tiles'], $figures);
        $at = 0;
        foreach ($order as $k => $t) {
            if ($rules->take($t) === deal_generator::BOOK) {
                $at = $k + 1;
                break;
            }
        }
        return [array_map(fn(int $i): array => ['t' => 'take', 'i' => $i, 'b' => '', 'via' => ''], $order), $at];
    }

    /**
     * Without cards no book tiles are dealt; with a card, they are (CA08).
     *
     * @return void
     */
    public function test_book_tiles_only_with_cards(): void {
        $this->assertFalse(card_repository::has_cards((int)$this->playerpile->id));
        $attempt = attempt_manager::start($this->playerpile, (int)$this->student->id);
        $this->assertSame(0, (int)$attempt->booktrios);

        $this->add_card('Photosynthesis');
        global $DB;
        $DB->set_field('playerpile_attempts', 'engineversion', 1, ['id' => $attempt->id]);
        $attempt = attempt_manager::start($this->playerpile, (int)$this->student->id);
        $this->assertSame(1, (int)$attempt->booktrios);
    }

    /**
     * A card opens only after its book trio formed, the opening is recorded, and the shelf lists it (CA08, CA11).
     *
     * @return void
     */
    public function test_open_after_the_trio_and_shelf(): void {
        global $DB;
        $cardid = $this->add_card('Photosynthesis');
        $attempt = attempt_manager::start($this->playerpile, (int)$this->student->id);
        [$events, $at] = $this->solution($attempt);
        $this->assertGreaterThan(0, $at);

        try {
            card_repository::open(
                $this->playerpile,
                $this->context,
                (int)$this->student->id,
                (int)$attempt->id,
                0,
                array_slice($events, 0, $at - 1)
            );
            $this->fail('No card is due before the book trio forms.');
        } catch (\moodle_exception $e) {
            $this->assertSame('cardnotdue', $e->errorcode);
        }

        $card = card_repository::open(
            $this->playerpile,
            $this->context,
            (int)$this->student->id,
            (int)$attempt->id,
            $at - 1,
            [$events[$at - 1]]
        );
        $this->assertSame('Photosynthesis', $card['title']);
        $this->assertStringContainsString('About Photosynthesis.', $card['content']);
        $this->assertSame(1, $DB->count_records('playerpile_attempt_cards', ['cardid' => $cardid]));

        $this->expectExceptionMessage(get_string('cardnotdue', 'mod_playerpile'));
        try {
            card_repository::open($this->playerpile, $this->context, (int)$this->student->id, (int)$attempt->id, $at, []);
        } finally {
            $shelf = card_repository::shelf((int)$this->playerpile->id, (int)$this->student->id);
            $this->assertSame([$cardid], array_map('intval', array_keys($shelf)));
            $this->assertSame([], card_repository::shelf((int)$this->playerpile->id, 2));
        }
    }

    /**
     * A card meant for another level is not drawn while one for this level exists; with only those, any card is.
     *
     * @return void
     */
    public function test_level_filter(): void {
        $this->add_card('Level five', 5);
        $mine = $this->add_card('Level one', 1);
        $attempt = attempt_manager::start($this->playerpile, (int)$this->student->id);
        [$events, $at] = $this->solution($attempt);

        $card = card_repository::open(
            $this->playerpile,
            $this->context,
            (int)$this->student->id,
            (int)$attempt->id,
            0,
            array_slice($events, 0, $at)
        );

        $this->assertSame($mine, $card['id']);
    }

    /**
     * Editing keeps the card, deleting removes it with its openings, and a card of another activity is never touched.
     *
     * @return void
     */
    public function test_edit_and_delete(): void {
        global $DB;
        $cardid = $this->add_card('Draft');
        card_repository::save((int)$this->playerpile->id, (object)[
            'id' => $cardid,
            'title' => 'Final',
            'content_editor' => ['text' => '<p>Done.</p>', 'format' => FORMAT_HTML, 'itemid' => 0],
            'cardlevel' => 0,
            'cardphase' => 3,
        ], $this->context, 2);
        $card = card_repository::get_card((int)$this->playerpile->id, $cardid);
        $this->assertSame(['Final', '3'], [$card->title, (string)$card->cardphase]);
        $this->assertNull(card_repository::get_card((int)$this->playerpile->id + 1, $cardid));

        card_repository::delete((int)$this->playerpile->id + 1, $cardid, $this->context);
        $this->assertTrue(card_repository::has_cards((int)$this->playerpile->id));
        card_repository::delete((int)$this->playerpile->id, $cardid, $this->context);
        $this->assertFalse($DB->record_exists('playerpile_cards', ['id' => $cardid]));
    }

    /**
     * Data for test_title_is_plain_text: each value of formatstringstriptags.
     *
     * @return array
     */
    public static function striptags_provider(): array {
        return ['tags stripped' => [1], 'tags kept' => [0]];
    }

    /**
     * A card title reaches the game and the Lobby as plain text, never escaped twice, whatever the site setting.
     *
     * The template and the game's modal escape it once; format_string() output would show "A &amp; B" there.
     *
     * @dataProvider striptags_provider
     * @param int $striptags Value of formatstringstriptags.
     * @return void
     */
    public function test_title_is_plain_text(int $striptags): void {
        global $DB;
        $this->resetAfterTest();
        set_config('formatstringstriptags', $striptags);
        $course = $this->getDataGenerator()->create_course();
        $instance = $this->getDataGenerator()->create_module('playerpile', ['course' => $course->id]);
        $context = \context_module::instance($instance->cmid);
        $id = $DB->insert_record('playerpile_cards', (object)['playerpileid' => $instance->id, 'title' => 'A & B > 3',
            'content' => '<p>x</p>', 'contentformat' => FORMAT_HTML, 'cardlevel' => 0, 'cardphase' => 0, 'sortorder' => 1,
            'addedby' => 0, 'timecreated' => time(), 'timemodified' => time()]);

        $card = card_repository::export($DB->get_record('playerpile_cards', ['id' => $id]), $context);

        $this->assertSame('A & B > 3', $card['title']);
    }
}
