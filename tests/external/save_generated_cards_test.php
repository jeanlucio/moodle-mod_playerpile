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
 * Tests for the web services of the AI generation of information cards.
 *
 * @package    mod_playerpile
 * @category   test
 * @copyright  2026 Jean Lúcio
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace mod_playerpile\external;

use core_external\external_api;

/**
 * Tests for generate_cards and save_generated_cards: who may call them, and what is saved (CA23).
 *
 * @covers \mod_playerpile\external\generate_cards
 * @covers \mod_playerpile\external\save_generated_cards
 * @covers \mod_playerpile\local\card_repository
 */
final class save_generated_cards_test extends \advanced_testcase {
    /** @var \stdClass Course. */
    private \stdClass $course;

    /** @var \stdClass Activity, with its cmid. */
    private \stdClass $instance;

    #[\Override]
    protected function setUp(): void {
        parent::setUp();
        $this->resetAfterTest();
        $this->course = $this->getDataGenerator()->create_course();
        $this->instance = $this->getDataGenerator()->create_module('playerpile', ['course' => $this->course->id]);
    }

    /**
     * Only a user who manages the cards may generate or save them; an empty topic is refused before any AI call.
     *
     * @return void
     */
    public function test_permissions_and_topic(): void {
        $this->setUser($this->getDataGenerator()->create_and_enrol($this->course, 'student'));
        foreach (
            [
            fn() => generate_cards::execute($this->instance->cmid, 'Plants', 3),
            fn() => save_generated_cards::execute($this->instance->cmid, [['title' => 'T', 'text' => 'x']]),
            ] as $call
        ) {
            try {
                $call();
                $this->fail('A student may not generate or save cards.');
            } catch (\required_capability_exception $e) {
                $this->assertSame('nopermissions', $e->errorcode);
            }
        }

        $this->setUser($this->getDataGenerator()->create_and_enrol($this->course, 'editingteacher'));
        $this->expectExceptionMessage(get_string('error_aitopicrequired', 'mod_playerpile'));
        generate_cards::execute($this->instance->cmid, '   ', 3);
    }

    /**
     * The kept cards are checked again and saved for the level and phase chosen, as escaped paragraphs; a malformed
     * card and anything past one batch are refused.
     *
     * @return void
     */
    public function test_save(): void {
        global $DB;
        $teacher = $this->getDataGenerator()->create_and_enrol($this->course, 'editingteacher');
        $this->setUser($teacher);
        $cards = [
            ['title' => 'Light <script>x</script>', 'text' => "Leaves catch light & make sugar.\n\nThat is all."],
            ['title' => '', 'text' => 'No title'],
        ];
        for ($k = 0; $k < 10; $k++) {
            $cards[] = ['title' => "Card {$k}", 'text' => 'Text'];
        }

        $result = external_api::clean_returnvalue(
            save_generated_cards::execute_returns(),
            save_generated_cards::execute($this->instance->cmid, $cards, 4, 12)
        );

        $this->assertSame(['saved' => 9, 'skipped' => 3], $result);
        $first = $DB->get_record('playerpile_cards', ['playerpileid' => $this->instance->id, 'sortorder' => 1], '*', MUST_EXIST);
        $this->assertSame('Light x', $first->title);
        $this->assertSame('<p>Leaves catch light &amp; make sugar.</p><p>That is all.</p>', $first->content);
        $this->assertSame([4, 10], [(int)$first->cardlevel, (int)$first->cardphase]);
        $this->assertEquals($teacher->id, $first->addedby);
        $this->assertSame(9, $DB->count_records('playerpile_cards', ['playerpileid' => $this->instance->id]));
    }
}
