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
 * Event: attempt finished.
 *
 * @package    mod_playerpile
 * @copyright  2026 Jean Lúcio
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace mod_playerpile\event;

/**
 * A student finished a phase of the campaign, won or lost, as the server's replay decided.
 *
 * @property-read array $other {
 *      level (int): level of the phase.
 *      phase (int): phase of the level.
 *      status (string): won or lost.
 * }
 */
class attempt_finished extends \core\event\base {
    #[\Override]
    protected function init(): void {
        $this->data['crud'] = 'u';
        $this->data['edulevel'] = self::LEVEL_PARTICIPATING;
        $this->data['objecttable'] = 'playerpile_attempts';
    }

    #[\Override]
    public static function get_name(): string {
        return get_string('eventattemptfinished', 'mod_playerpile');
    }

    #[\Override]
    public function get_description(): string {
        return "The user with id '{$this->userid}' finished level {$this->other['level']} phase {$this->other['phase']}" .
            " as '{$this->other['status']}' in the PlayerPile activity with course module id '{$this->contextinstanceid}'.";
    }

    #[\Override]
    public function get_url(): \moodle_url {
        return new \moodle_url('/mod/playerpile/view.php', ['id' => $this->contextinstanceid]);
    }

    #[\Override]
    protected function validate_data(): void {
        parent::validate_data();
        if (!isset($this->other['level'], $this->other['phase'])) {
            throw new \coding_exception('The level and phase must be set in other.');
        }
    }

    #[\Override]
    public static function get_objectid_mapping(): array {
        return ['db' => 'playerpile_attempts', 'restore' => 'playerpile_attempt'];
    }

    #[\Override]
    public static function get_other_mapping(): array {
        // Level, phase and status are values, not ids.
        return [
            'level' => \core\event\base::NOT_MAPPED,
            'phase' => \core\event\base::NOT_MAPPED,
            'status' => \core\event\base::NOT_MAPPED,
        ];
    }
}
