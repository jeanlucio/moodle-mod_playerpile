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
 * Web service that draws a question for a question trio or a help.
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
use mod_playerpile\local\event_log;
use mod_playerpile\local\hud_shop;
use mod_playerpile\local\question_service;

/**
 * Takes in the new events and draws the question the replayed state calls for, without its right answer.
 */
class draw_question extends external_api {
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
            'purpose' => new external_value(PARAM_ALPHA, 'tile (a question trio) or booster (a help)'),
            'booster' => new external_value(PARAM_ALPHA, 'The help, for purpose booster', VALUE_DEFAULT, ''),
        ]);
    }

    /**
     * Draws the question.
     *
     * @param int $cmid Course module id.
     * @param int $attemptid Attempt id.
     * @param int $eventoffset Index of the first event sent.
     * @param array $events New events.
     * @param string $purpose tile or booster.
     * @param string $booster The help.
     * @return array
     */
    public static function execute(
        int $cmid,
        int $attemptid,
        int $eventoffset,
        array $events,
        string $purpose,
        string $booster = ''
    ): array {
        global $DB, $USER;
        $params = self::validate_parameters(self::execute_parameters(), [
            'cmid' => $cmid,
            'attemptid' => $attemptid,
            'eventoffset' => $eventoffset,
            'events' => $events,
            'purpose' => $purpose,
            'booster' => $booster,
        ]);
        $context = context_module::instance($params['cmid']);
        self::validate_context($context);
        require_capability('mod/playerpile:play', $context);
        $cm = get_coursemodule_from_id('playerpile', $params['cmid'], 0, false, MUST_EXIST);
        $playerpile = $DB->get_record('playerpile', ['id' => $cm->instance], '*', MUST_EXIST);

        $drawn = question_service::draw(
            $playerpile,
            $context,
            (int)$USER->id,
            $params['attemptid'],
            $params['eventoffset'],
            $params['events'],
            $params['purpose'],
            $params['booster']
        );
        $q = $drawn['question'];
        $row = $DB->get_record('playerpile_attempt_questions', ['id' => $drawn['attemptquestionid']], '*', MUST_EXIST);
        $offer = hud_shop::hint_offer($playerpile, $context, (int)$USER->id, $row);
        $result = [
            'attemptquestionid' => $drawn['attemptquestionid'],
            'eventoffset' => $params['eventoffset'] + count($params['events']),
            'type' => $q['type'],
            'text' => $q['text'],
            'options' => array_map(fn(array $o): array => ['id' => $o['id'], 'text' => $o['text']], $q['options']),
            'hint' => $offer['hint'],
        ];
        if ($offer['cost']) {
            $result['hintcost'] = [
                'item' => $offer['cost']['item'],
                'qty' => $offer['cost']['qty'],
                'have' => $offer['cost']['have'],
            ];
        }
        return $result;
    }

    /**
     * Return structure.
     *
     * @return external_single_structure
     */
    public static function execute_returns(): external_single_structure {
        return new external_single_structure([
            'attemptquestionid' => new external_value(PARAM_INT, 'The drawn question, to answer'),
            'eventoffset' => new external_value(PARAM_INT, 'Events the server has now'),
            'type' => new external_value(PARAM_ALPHA, 'multichoice or truefalse'),
            'text' => new external_value(PARAM_RAW, 'Question text, formatted'),
            'options' => new external_multiple_structure(new external_single_structure([
                'id' => new external_value(PARAM_INT, 'Answer id'),
                'text' => new external_value(PARAM_RAW, 'Answer text, formatted'),
            ])),
            'hint' => new external_value(PARAM_RAW, 'The hint already bought with a PlayerHUD item, formatted, or empty'),
            'hintcost' => new external_single_structure([
                'item' => new external_value(PARAM_RAW, 'PlayerHUD item, plain text'),
                'qty' => new external_value(PARAM_INT, 'Units the hint costs'),
                'have' => new external_value(PARAM_INT, 'Units the student holds'),
            ], 'Price of the hint in a PlayerHUD item, when it can be bought', VALUE_OPTIONAL),
        ]);
    }
}
