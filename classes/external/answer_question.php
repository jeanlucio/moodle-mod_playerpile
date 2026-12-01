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
 * Web service that checks the answer to a drawn question.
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
use mod_playerpile\local\question_service;

/**
 * Checks and records the answer to a question drawn in the student's attempt.
 */
class answer_question extends external_api {
    /**
     * Parameters.
     *
     * @return external_function_parameters
     */
    public static function execute_parameters(): external_function_parameters {
        return new external_function_parameters([
            'cmid' => new external_value(PARAM_INT, 'Course module id'),
            'attemptid' => new external_value(PARAM_INT, 'Attempt id'),
            'attemptquestionid' => new external_value(PARAM_INT, 'The drawn question'),
            'answerid' => new external_value(PARAM_INT, 'Answer chosen'),
        ]);
    }

    /**
     * Checks the answer.
     *
     * @param int $cmid Course module id.
     * @param int $attemptid Attempt id.
     * @param int $attemptquestionid The drawn question.
     * @param int $answerid Answer chosen.
     * @return array
     */
    public static function execute(int $cmid, int $attemptid, int $attemptquestionid, int $answerid): array {
        global $DB, $USER;
        $params = self::validate_parameters(self::execute_parameters(), [
            'cmid' => $cmid,
            'attemptid' => $attemptid,
            'attemptquestionid' => $attemptquestionid,
            'answerid' => $answerid,
        ]);
        $context = context_module::instance($params['cmid']);
        self::validate_context($context);
        require_capability('mod/playerpile:play', $context);
        $cm = get_coursemodule_from_id('playerpile', $params['cmid'], 0, false, MUST_EXIST);
        $playerpile = $DB->get_record('playerpile', ['id' => $cm->instance], '*', MUST_EXIST);

        return question_service::answer(
            $playerpile,
            $context,
            (int)$USER->id,
            $params['attemptid'],
            $params['attemptquestionid'],
            $params['answerid']
        );
    }

    /**
     * Return structure.
     *
     * @return external_single_structure
     */
    public static function execute_returns(): external_single_structure {
        return new external_single_structure([
            'correct' => new external_value(PARAM_BOOL, 'Whether the answer was right'),
            'purpose' => new external_value(PARAM_ALPHA, 'tile or booster'),
            'booster' => new external_value(PARAM_ALPHA, 'The help it paid for, empty for a question trio'),
            'feedback' => new external_value(PARAM_RAW, 'Hint shown after a wrong answer, formatted; empty when none'),
        ]);
    }
}
