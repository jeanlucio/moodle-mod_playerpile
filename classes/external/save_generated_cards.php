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
 * Web service saving the AI-generated cards the teacher kept.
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
use mod_playerpile\local\card_repository;

/**
 * Saves the cards a teacher kept from an AI batch, checking each one again (the browser could have changed it).
 */
class save_generated_cards extends external_api {
    /**
     * Parameters.
     *
     * @return external_function_parameters
     */
    public static function execute_parameters(): external_function_parameters {
        return new external_function_parameters([
            'cmid' => new external_value(PARAM_INT, 'Course module id'),
            'cards' => new external_multiple_structure(new external_single_structure([
                'title' => new external_value(PARAM_RAW, 'Title, plain text'),
                'text' => new external_value(PARAM_RAW, 'Text, plain, paragraphs split by a blank line'),
            ])),
            'level' => new external_value(PARAM_INT, 'Level the cards are meant for, 0 for any', VALUE_DEFAULT, 0),
            'phase' => new external_value(PARAM_INT, 'Phase the cards are meant for, 0 for any', VALUE_DEFAULT, 0),
        ]);
    }

    /**
     * Saves the cards.
     *
     * @param int $cmid Course module id.
     * @param array $cards The cards kept.
     * @param int $level Level they are meant for, 0 for any.
     * @param int $phase Phase they are meant for, 0 for any.
     * @return array ['saved' => int, 'skipped' => int]
     */
    public static function execute(int $cmid, array $cards, int $level = 0, int $phase = 0): array {
        global $USER;
        $params = self::validate_parameters(self::execute_parameters(), [
            'cmid' => $cmid,
            'cards' => $cards,
            'level' => $level,
            'phase' => $phase,
        ]);
        $cm = get_coursemodule_from_id('playerpile', $params['cmid'], 0, false, MUST_EXIST);
        $context = context_module::instance($cm->id);
        self::validate_context($context);
        require_capability('mod/playerpile:managecards', $context);

        $saved = 0;
        $skipped = 0;
        // One batch is at most what one generation returns: the rest of an oversized request is refused, not looped.
        foreach (array_slice($params['cards'], 0, ai_card_generator::MAX_COUNT) as $card) {
            $shaped = ai_card_generator::validate_card($card);
            if ($shaped === null) {
                $skipped++;
                continue;
            }
            card_repository::add_generated((int)$cm->instance, $shaped, $params['level'], $params['phase'], (int)$USER->id);
            $saved++;
        }
        $skipped += max(0, count($params['cards']) - ai_card_generator::MAX_COUNT);
        return ['saved' => $saved, 'skipped' => $skipped];
    }

    /**
     * Return structure.
     *
     * @return external_single_structure
     */
    public static function execute_returns(): external_single_structure {
        return new external_single_structure([
            'saved' => new external_value(PARAM_INT, 'Cards saved'),
            'skipped' => new external_value(PARAM_INT, 'Cards refused (malformed, too long or over the batch size)'),
        ]);
    }
}
