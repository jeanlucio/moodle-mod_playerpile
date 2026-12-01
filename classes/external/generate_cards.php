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
 * Web service generating information cards with AI, for the teacher to review.
 *
 * @package    mod_playerpile
 * @copyright  2026 Jean Lúcio
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace mod_playerpile\external;

use context_module;
use core_external\external_api;
use core_external\external_function_parameters;
use core_external\external_multiple_structure;
use core_external\external_single_structure;
use core_external\external_value;
use mod_playerpile\local\ai_card_generator;
use moodle_exception;

/**
 * Generates a batch of information cards via AI. Writes nothing: save_generated_cards saves the ones the teacher keeps.
 */
class generate_cards extends external_api {
    /**
     * Parameters.
     *
     * @return external_function_parameters
     */
    public static function execute_parameters(): external_function_parameters {
        return new external_function_parameters([
            'cmid' => new external_value(PARAM_INT, 'Course module id'),
            'topic' => new external_value(PARAM_TEXT, 'Subject of the cards'),
            'count' => new external_value(PARAM_INT, 'How many cards to ask for'),
        ]);
    }

    /**
     * Generates the preview batch.
     *
     * @param int $cmid Course module id.
     * @param string $topic Subject of the cards.
     * @param int $count How many cards to ask for.
     * @return array ['cards' => list of title and text]
     */
    public static function execute(int $cmid, string $topic, int $count): array {
        $params = self::validate_parameters(self::execute_parameters(), [
            'cmid' => $cmid,
            'topic' => $topic,
            'count' => $count,
        ]);
        $context = context_module::instance($params['cmid']);
        self::validate_context($context);
        require_capability('mod/playerpile:managecards', $context);

        $topic = trim($params['topic']);
        if ($topic === '') {
            throw new moodle_exception('error_aitopicrequired', 'mod_playerpile');
        }
        return ['cards' => ai_card_generator::generate($topic, $params['count'], $context)];
    }

    /**
     * Return structure.
     *
     * @return external_single_structure
     */
    public static function execute_returns(): external_single_structure {
        return new external_single_structure([
            'cards' => new external_multiple_structure(new external_single_structure([
                'title' => new external_value(PARAM_RAW, 'Title, plain text'),
                'text' => new external_value(PARAM_RAW, 'Text, plain, paragraphs split by a blank line'),
            ])),
        ]);
    }
}
