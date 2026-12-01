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
 * Tests for the AI generation of information cards.
 *
 * @package    mod_playerpile
 * @category   test
 * @copyright  2026 Jean Lúcio
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace mod_playerpile\local;

/**
 * Tests for ai_card_generator: the prompt, the shaping of the AI's answer, and the HTML a kept card is stored as.
 *
 * @covers \mod_playerpile\local\ai_card_generator
 */
final class ai_card_generator_test extends \advanced_testcase {
    /**
     * The prompt names the topic, the number of cards and the language, and asks for plain JSON.
     *
     * @return void
     */
    public function test_prompt(): void {
        $prompt = ai_card_generator::build_prompt('Photosynthesis', 'Português', 4);
        $this->assertStringContainsString('"Photosynthesis"', $prompt);
        $this->assertStringContainsString('Write 4 different pieces', $prompt);
        $this->assertStringContainsString('language: Português', $prompt);
        $this->assertStringContainsString('{"cards":[{"title":"...","text":"..."}]}', $prompt);
    }

    /**
     * The answer is read even inside code fences; malformed or too long cards are dropped, and the limit is kept.
     *
     * @return void
     */
    public function test_parse(): void {
        $long = str_repeat('a', card_repository::MAX_LENGTH + 1);
        $fence = str_repeat("\x60", 3);
        $response = "{$fence}json\n" . json_encode(['cards' => [
            ['title' => '<b>Light</b>', 'text' => "Leaves <i>catch</i> light.\r\n\r\n\r\n\r\nThey make sugar."],
            ['title' => '', 'text' => 'No title'],
            ['title' => 'No text', 'text' => ''],
            ['title' => ['a list'], 'text' => 'Title is not text'],
            ['title' => 'Too long', 'text' => $long],
            'not a card',
            ['title' => 'Water', 'text' => 'Roots take water.'],
            ['title' => 'Third', 'text' => 'Over the limit.'],
        ]]) . "\n{$fence}";

        $cards = ai_card_generator::parse($response, 2);

        $this->assertSame([
            ['title' => 'Light', 'text' => "Leaves catch light.\n\nThey make sugar."],
            ['title' => 'Water', 'text' => 'Roots take water.'],
        ], $cards);
        $this->assertSame([], ai_card_generator::parse('not json', 5));
        $this->assertSame([], ai_card_generator::parse('{"questions":[]}', 5));
    }

    /**
     * A kept card is stored as escaped paragraphs.
     *
     * @return void
     */
    public function test_to_html(): void {
        $this->assertSame(
            '<p>A &amp; B &lt; C</p><p>Second<br>line</p>',
            ai_card_generator::to_html("A & B < C\n\nSecond\nline")
        );
    }
}
