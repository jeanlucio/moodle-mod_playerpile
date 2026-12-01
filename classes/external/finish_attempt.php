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
 * Web service that finishes an attempt.
 *
 * @package    mod_playerpile
 * @copyright  2026 Jean Lúcio
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace mod_playerpile\external;

use context_module;
use core_external\external_api;
use core_external\external_function_parameters;
use core_external\external_single_structure;
use core_external\external_value;
use mod_playerpile\local\attempt_manager;
use mod_playerpile\local\event_log;
use mod_playerpile\local\hud_shop;

/**
 * Receives the last events, replays the whole phase and records the win or loss the replay reaches.
 */
class finish_attempt extends external_api {
    /**
     * Parameters.
     *
     * @return external_function_parameters
     */
    public static function execute_parameters(): external_function_parameters {
        return new external_function_parameters([
            'cmid' => new external_value(PARAM_INT, 'Course module id'),
            'attemptid' => new external_value(PARAM_INT, 'Attempt id'),
            'eventoffset' => new external_value(PARAM_INT, 'Index of the first event sent'),
            'events' => event_log::structure(),
        ]);
    }

    /**
     * Finishes the attempt.
     *
     * @param int $cmid Course module id.
     * @param int $attemptid Attempt id.
     * @param int $eventoffset Index of the first event sent.
     * @param array $events Last events.
     * @return array
     */
    public static function execute(int $cmid, int $attemptid, int $eventoffset, array $events = []): array {
        global $DB, $USER;
        $params = self::validate_parameters(self::execute_parameters(), [
            'cmid' => $cmid,
            'attemptid' => $attemptid,
            'eventoffset' => $eventoffset,
            'events' => $events,
        ]);
        $context = context_module::instance($params['cmid']);
        self::validate_context($context);
        require_capability('mod/playerpile:play', $context);
        $cm = get_coursemodule_from_id('playerpile', $params['cmid'], 0, false, MUST_EXIST);
        $playerpile = $DB->get_record('playerpile', ['id' => $cm->instance], '*', MUST_EXIST);

        $result = attempt_manager::finish(
            $playerpile,
            (int)$USER->id,
            $params['attemptid'],
            $params['eventoffset'],
            $params['events']
        );
        return [
            'status' => $result['status'],
            'complete' => $result['next'] === null,
            'nextlevel' => $result['next']['level'] ?? 0,
            'nextphase' => $result['next']['phase'] ?? 0,
            'attemptsleft' => $result['attemptsleft'] ?? -1,
            'canbuyretry' => hud_shop::retry_offer($playerpile, (int)$USER->id) !== null,
        ];
    }

    /**
     * Return structure.
     *
     * @return external_single_structure
     */
    public static function execute_returns(): external_single_structure {
        return new external_single_structure([
            'status' => new external_value(PARAM_ALPHA, 'won or lost'),
            'complete' => new external_value(PARAM_BOOL, 'Whether every phase of the campaign is now won'),
            'nextlevel' => new external_value(PARAM_INT, 'Level of the next phase, 0 when complete'),
            'nextphase' => new external_value(PARAM_INT, 'Next phase, 0 when complete'),
            'attemptsleft' => new external_value(PARAM_INT, 'Defeats the student may still have, -1 when unlimited'),
            'canbuyretry' => new external_value(PARAM_BOOL, 'Whether the Lobby sells one more defeat for a PlayerHUD item'),
        ]);
    }
}
