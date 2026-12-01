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
 * Behat data generator for mod_playerpile.
 *
 * @package    mod_playerpile
 * @category   test
 * @copyright  2026 Jean Lúcio
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

/**
 * The "mod_playerpile > questions" and "mod_playerpile > cards" entities, so a scenario starts with a bank and
 * information without clicking through the teacher's pages in a Given step.
 */
class behat_mod_playerpile_generator extends behat_generator_base {
    #[\Override]
    protected function get_creatable_entities(): array {
        return [
            'questions' => [
                'singular' => 'question',
                'datagenerator' => 'question',
                'required' => ['playerpile', 'questiontext', 'correct', 'wrong'],
                'switchids' => ['playerpile' => 'playerpileid'],
            ],
            'cards' => [
                'singular' => 'card',
                'datagenerator' => 'card',
                'required' => ['playerpile', 'title', 'text'],
                'switchids' => ['playerpile' => 'playerpileid'],
            ],
        ];
    }

    /**
     * The instance id of an activity, from its name or idnumber.
     *
     * @param string $idnumberorname Name or idnumber.
     * @return int
     */
    protected function get_playerpile_id(string $idnumberorname): int {
        return $this->get_cm_by_activity_name('playerpile', $idnumberorname)->instance;
    }
}
