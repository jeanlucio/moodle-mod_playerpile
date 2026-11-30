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
 * Backup structure step for mod_playerpile.
 *
 * @package    mod_playerpile
 * @copyright  2026 Jean Lúcio
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

/**
 * Defines the XML tree structure for a playerpile backup.
 */
class backup_playerpile_activity_structure_step extends backup_activity_structure_step {
    #[\Override]
    protected function define_structure(): backup_nested_element {
        // Mirrors every column of the playerpile table except course, which is set on restore.
        $playerpile = new backup_nested_element('playerpile', ['id'], [
            'name',
            'intro',
            'introformat',
            'levels',
            'questiontrios',
            'booktrios',
            'freeboosters',
            'secondchance',
            'hints',
            'maxattempts',
            'considererrors',
            'grade',
            'gradepass',
            'completionphases',
            'timecreated',
            'timemodified',
        ]);

        $playerpile->set_source_table('playerpile', ['id' => backup::VAR_ACTIVITYID]);
        $playerpile->annotate_files('mod_playerpile', 'intro', null);

        return $this->prepare_activity_structure($playerpile);
    }
}
