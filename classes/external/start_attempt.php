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
 * Web service that starts or resumes an attempt.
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
use mod_playerpile\local\attempt_manager;
use mod_playerpile\local\event_log;
use mod_playerpile\local\hud_shop;

/**
 * Starts the student's next campaign phase, or resumes the attempt in progress with the events already accepted.
 */
class start_attempt extends external_api {
    /**
     * Parameters.
     *
     * @return external_function_parameters
     */
    public static function execute_parameters(): external_function_parameters {
        return new external_function_parameters([
            'cmid' => new external_value(PARAM_INT, 'Course module id'),
        ]);
    }

    /**
     * Starts or resumes the attempt.
     *
     * @param int $cmid Course module id.
     * @return array
     */
    public static function execute(int $cmid): array {
        global $DB, $USER;
        ['cmid' => $cmid] = self::validate_parameters(self::execute_parameters(), ['cmid' => $cmid]);
        $context = context_module::instance($cmid);
        self::validate_context($context);
        require_capability('mod/playerpile:play', $context);
        $cm = get_coursemodule_from_id('playerpile', $cmid, 0, false, MUST_EXIST);
        $playerpile = $DB->get_record('playerpile', ['id' => $cm->instance], '*', MUST_EXIST);

        $attempt = attempt_manager::start($playerpile, (int)$USER->id);
        if (!$attempt) {
            return ['complete' => true];
        }
        $data = ['complete' => false] + attempt_manager::client_data($attempt);
        $cost = hud_shop::cost($playerpile, 'help', (int)$USER->id);
        if ($cost) {
            $data['helpcost'] = ['item' => $cost['item'], 'qty' => $cost['qty'], 'have' => $cost['have']];
        }
        return $data;
    }

    /**
     * Return structure.
     *
     * @return external_single_structure
     */
    public static function execute_returns(): external_single_structure {
        return new external_single_structure([
            'complete' => new external_value(PARAM_BOOL, 'Whether every phase of the campaign is won'),
            'attemptid' => new external_value(PARAM_INT, 'Attempt id', VALUE_OPTIONAL),
            'level' => new external_value(PARAM_INT, 'Level', VALUE_OPTIONAL),
            'phase' => new external_value(PARAM_INT, 'Phase of the level', VALUE_OPTIONAL),
            'stage' => new external_value(PARAM_ALPHA, 'Scenery of the level', VALUE_OPTIONAL),
            'tiles' => new external_multiple_structure(new external_single_structure([
                'x' => new external_value(PARAM_INT, 'Column, in half tiles'),
                'y' => new external_value(PARAM_INT, 'Row, in half tiles'),
                'z' => new external_value(PARAM_INT, 'Layer'),
            ]), 'Tiles of the layout, in canonical order', VALUE_OPTIONAL),
            'figures' => new external_multiple_structure(
                new external_value(PARAM_INT, 'Figure code'),
                'Figure of each tile',
                VALUE_OPTIONAL
            ),
            'types' => new external_value(PARAM_INT, 'Common figure types', VALUE_OPTIONAL),
            'seed' => new external_value(PARAM_INT, 'Seed of the attempt, for the shuffle help', VALUE_OPTIONAL),
            'freeboosters' => new external_value(PARAM_INT, 'Free helps per phase', VALUE_OPTIONAL),
            'secondchance' => new external_value(PARAM_BOOL, 'Whether the second chance is offered', VALUE_OPTIONAL),
            'hints' => new external_value(PARAM_BOOL, 'Whether the hint help is available', VALUE_OPTIONAL),
            'eventoffset' => new external_value(PARAM_INT, 'Events already accepted', VALUE_OPTIONAL),
            'state' => new external_single_structure([
                'freecredits' => new external_value(PARAM_INT, 'Free helps left'),
                'credits' => new external_multiple_structure(new external_single_structure([
                    'booster' => new external_value(PARAM_ALPHA, 'Help'),
                    'count' => new external_value(PARAM_INT, 'Paid by a right answer and not used yet'),
                ])),
                'blocked' => new external_multiple_structure(
                    new external_value(PARAM_ALPHA, 'Help blocked by a wrong answer until the end of the phase')
                ),
                'pendingquestions' => new external_value(PARAM_INT, 'Question trios still waiting for their question'),
                'pendingbooks' => new external_value(PARAM_INT, 'Book trios still waiting for their card'),
            ], 'State the events alone do not rebuild', VALUE_OPTIONAL),
            'events' => event_log::structure(),
            'helpcost' => new external_single_structure([
                'item' => new external_value(PARAM_RAW, 'PlayerHUD item, plain text'),
                'qty' => new external_value(PARAM_INT, 'Units a help costs'),
                'have' => new external_value(PARAM_INT, 'Units the student holds'),
            ], 'Price of a help in a PlayerHUD item, when helps can be bought', VALUE_OPTIONAL),
        ]);
    }
}
