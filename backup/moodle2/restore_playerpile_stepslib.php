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
 * Restore structure step for mod_playerpile.
 *
 * @package    mod_playerpile
 * @copyright  2026 Jean Lúcio
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

/**
 * Processes the XML tree produced by backup and rebuilds the database records.
 */
class restore_playerpile_activity_structure_step extends restore_activity_structure_step {
    #[\Override]
    protected function define_structure(): array {
        $paths = [new restore_path_element('playerpile', '/activity/playerpile')];
        if ($this->get_setting_value('userinfo')) {
            $paths[] = new restore_path_element('playerpile_attempt', '/activity/playerpile/attempts/attempt');
        }

        // The generic '/activity' path added here registers the old-to-new context mapping.
        // Returning $paths directly makes duplicating the activity fail with
        // unknown_context_mapping in the generic calendar-events restore step.
        return $this->prepare_activity_structure($paths);
    }

    /**
     * Restores the playerpile instance record.
     *
     * @param array|object $data XML data for this element.
     * @return void
     */
    protected function process_playerpile(array|object $data): void {
        global $DB;

        $data = (object)$data;
        $oldid = $data->id;

        $data->course = $this->get_courseid();
        $data->timecreated = $this->apply_date_offset($data->timecreated);
        $data->timemodified = $this->apply_date_offset($data->timemodified);

        $newitemid = $DB->insert_record('playerpile', $data);
        $this->apply_activity_instance($newitemid);
        $this->set_mapping('playerpile', $oldid, $newitemid);
    }

    /**
     * Restores one attempt, attached to the new instance and the mapped student.
     *
     * @param array|object $data XML data for this element.
     * @return void
     */
    protected function process_playerpile_attempt(array|object $data): void {
        global $DB;

        $data = (object)$data;
        $data->playerpileid = $this->get_new_parentid('playerpile');
        $data->userid = $this->get_mappingid('user', $data->userid);
        if (!$data->userid) {
            return;
        }
        $data->timestarted = $this->apply_date_offset($data->timestarted);
        $data->timefinished = $data->timefinished ? $this->apply_date_offset($data->timefinished) : 0;
        $data->timecreated = $this->apply_date_offset($data->timecreated);
        $data->timemodified = $this->apply_date_offset($data->timemodified);
        $DB->insert_record('playerpile_attempts', $data);
    }

    #[\Override]
    protected function after_execute(): void {
        $this->add_related_files('mod_playerpile', 'intro', null);
    }
}
