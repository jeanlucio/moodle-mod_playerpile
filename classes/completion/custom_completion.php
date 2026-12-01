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
 * Custom completion rules of PlayerPile.
 *
 * @package    mod_playerpile
 * @copyright  2026 Jean Lúcio
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace mod_playerpile\completion;

use core_completion\activity_custom_completion;
use mod_playerpile\local\grade_calculator;

/**
 * "Win N phases": complete when the student has won that many phases of the campaign, within its current level range.
 */
class custom_completion extends activity_custom_completion {
    #[\Override]
    public function get_state(string $rule): int {
        global $DB;
        $this->validate_rule($rule);
        $required = (int)$this->cm->customdata['customcompletionrules'][$rule];
        $playerpile = $DB->get_record('playerpile', ['id' => $this->cm->instance], 'id, startlevel, endlevel', MUST_EXIST);
        $won = grade_calculator::phases_won($playerpile, $this->userid);
        return $won >= $required ? COMPLETION_COMPLETE : COMPLETION_INCOMPLETE;
    }

    #[\Override]
    public static function get_defined_custom_rules(): array {
        return ['completionphases'];
    }

    #[\Override]
    public function get_custom_rule_descriptions(): array {
        $required = (int)($this->cm->customdata['customcompletionrules']['completionphases'] ?? 0);
        return ['completionphases' => get_string('completionphases_desc', 'mod_playerpile', $required)];
    }

    #[\Override]
    public function get_sort_order(): array {
        return ['completionview', 'completionusegrade', 'completionpassgrade', 'completionphases'];
    }
}
