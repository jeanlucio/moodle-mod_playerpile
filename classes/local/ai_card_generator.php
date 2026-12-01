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
 * AI generation of information cards.
 *
 * @package    mod_playerpile
 * @copyright  2026 Jean Lúcio
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace mod_playerpile\local;

use context;
use core_text;
use moodle_exception;

/**
 * Generates short information cards about a topic for the teacher to review (SCOPE section 4.4).
 *
 * The AI source is the same as the questions' (ai_question_generator::call_ai(): the AI Hub, then core_ai), with the
 * same policy and course-level checks. The answer is untrusted input: each card is shaped to a plain-text title and
 * plain-text paragraphs within the card length limit, and a card the teacher resubmits for saving is checked again.
 * Nothing is written here: the teacher saves only the cards they keep.
 */
class ai_card_generator {
    /** @var int Most cards one request may ask for, and save. */
    public const MAX_COUNT = 10;

    /** @var int Longest title, in characters. */
    public const MAX_TITLE = 120;

    /**
     * Generates a preview batch of cards.
     *
     * @param string $topic Subject of the cards.
     * @param int $count How many to ask for (1 to MAX_COUNT).
     * @param context $context The activity's context.
     * @return array List of ['title' => string, 'text' => string], plain text, paragraphs split by a blank line.
     * @throws moodle_exception When no AI source answers.
     */
    public static function generate(string $topic, int $count, context $context): array {
        global $USER;
        ai_policy::require_agreed((int)$USER->id);
        $count = max(1, min(self::MAX_COUNT, $count));
        $language = get_string('thislanguage', 'langconfig');
        $result = ai_question_generator::call_ai(
            self::build_prompt($topic, $language, $count),
            get_string('aiusagecards', 'mod_playerpile', $topic),
            $context
        );
        if (empty($result['success'])) {
            throw new moodle_exception('error_aigenerate', 'mod_playerpile');
        }
        return self::parse((string)($result['data'] ?? ''), $count);
    }

    /**
     * The prompt for a batch of cards.
     *
     * @param string $topic Subject.
     * @param string $language Language name to write in.
     * @param int $count How many cards.
     * @return string
     */
    public static function build_prompt(string $topic, string $language, int $count): string {
        $language = $language !== '' ? $language : 'English';
        return implode("\n", [
            "You are writing short pieces of information for students, shown during an educational game, about the topic:"
                . " \"{$topic}\".",
            "Write {$count} different pieces, each about one idea of the topic, accurate and easy to read. Write all text in"
                . " language: {$language}.",
            'Each piece has a "title" of at most 8 words and a "text" of one or two short paragraphs, at most 600 characters'
                . ' in all. Separate paragraphs with a blank line. Use plain text only: no HTML, no Markdown, no lists.',
            'IMPORTANT: Reply ONLY with a valid JSON object in this exact format, no code fences:',
            '{"cards":[{"title":"...","text":"..."}]}',
        ]);
    }

    /**
     * The cards of the AI's answer, shaped and checked; malformed ones are dropped.
     *
     * @param string $response Raw text from the AI.
     * @param int $limit Most cards returned.
     * @return array See generate().
     */
    public static function parse(string $response, int $limit): array {
        $cleaned = preg_replace('/^\x60\x60\x60(?:json)?\s*/im', '', $response);
        $cleaned = trim((string)preg_replace('/\x60\x60\x60\s*$/m', '', (string)$cleaned));
        $decoded = json_decode($cleaned, true);
        if (!is_array($decoded) || !isset($decoded['cards']) || !is_array($decoded['cards'])) {
            return [];
        }
        $cards = [];
        foreach ($decoded['cards'] as $entry) {
            if (count($cards) >= $limit) {
                break;
            }
            $card = is_array($entry) ? self::validate_card($entry) : null;
            if ($card !== null) {
                $cards[] = $card;
            }
        }
        return $cards;
    }

    /**
     * One card as plain text within the limits, or null when it has no title or no text, or the text is too long.
     *
     * Used both on the AI's answer and on a card the teacher's browser sends back for saving.
     *
     * @param array $card ['title' => mixed, 'text' => mixed].
     * @return array|null ['title' => string, 'text' => string]
     */
    public static function validate_card(array $card): ?array {
        $title = is_scalar($card['title'] ?? null) ? trim(strip_tags((string)$card['title'])) : '';
        $text = is_scalar($card['text'] ?? null) ? trim(strip_tags((string)$card['text'])) : '';
        $text = (string)preg_replace("/\r\n?/", "\n", $text);
        $text = (string)preg_replace("/\n{3,}/", "\n\n", $text);
        if ($title === '' || $text === '' || core_text::strlen($text) > card_repository::MAX_LENGTH) {
            return null;
        }
        return ['title' => core_text::substr($title, 0, self::MAX_TITLE), 'text' => $text];
    }

    /**
     * A card's plain text as the HTML stored in its content: one paragraph per block, escaped.
     *
     * @param string $text Plain text, paragraphs split by a blank line.
     * @return string
     */
    public static function to_html(string $text): string {
        $paragraphs = array_filter(array_map('trim', explode("\n\n", $text)), fn(string $p): bool => $p !== '');
        return implode('', array_map(fn(string $p): string => '<p>' . str_replace("\n", '<br>', s($p)) . '</p>', $paragraphs));
    }
}
