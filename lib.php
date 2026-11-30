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
 * Library of interface functions and constants for mod_playerpile.
 *
 * @package    mod_playerpile
 * @copyright  2026 Jean Lúcio
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

/**
 * Tells Moodle this plugin uses a branded icon (disables purpose recolour filter).
 *
 * @return bool
 */
function mod_playerpile_is_branded(): bool {
    return true;
}

/**
 * Returns the features this module supports.
 *
 * Any FEATURE_* constant newer than Moodle 4.5 must be guarded with defined() before it is
 * referenced here, because this function is called for every activity type on many pages.
 *
 * @param string $feature FEATURE_xx constant for the requested feature.
 * @return mixed True if the module supports the feature, a purpose string for
 *     FEATURE_MOD_PURPOSE, null if it does not know the feature.
 */
function playerpile_supports(string $feature): mixed {
    switch ($feature) {
        case FEATURE_MOD_INTRO:
            return true;
        case FEATURE_SHOW_DESCRIPTION:
            return true;
        case FEATURE_BACKUP_MOODLE2:
            return true;
        case FEATURE_COMPLETION_TRACKS_VIEWS:
            return true;
        case FEATURE_MOD_PURPOSE:
            return MOD_PURPOSE_ASSESSMENT;
        default:
            return null;
    }
}

/**
 * Adds a new playerpile instance.
 *
 * @param stdClass $data Form data.
 * @param mod_playerpile_mod_form|null $mform The form that produced the data, if any.
 * @return int The new instance id.
 */
function playerpile_add_instance(stdClass $data, ?mod_playerpile_mod_form $mform = null): int {
    global $DB;

    $data->timecreated = time();
    $data->timemodified = $data->timecreated;

    return $DB->insert_record('playerpile', $data);
}

/**
 * Updates an existing playerpile instance.
 *
 * @param stdClass $data Form data.
 * @param mod_playerpile_mod_form|null $mform The form that produced the data, if any.
 * @return bool True on success.
 */
function playerpile_update_instance(stdClass $data, ?mod_playerpile_mod_form $mform = null): bool {
    global $DB;

    $data->id = $data->instance;
    $data->timemodified = time();

    return $DB->update_record('playerpile', $data);
}

/**
 * Deletes a playerpile instance and everything that depends on it.
 *
 * @param int $id The instance id.
 * @return bool True on success.
 */
function playerpile_delete_instance(int $id): bool {
    global $DB;

    if (!$DB->record_exists('playerpile', ['id' => $id])) {
        return false;
    }

    $DB->delete_records('playerpile', ['id' => $id]);

    return true;
}

/**
 * Builds the cached course-module info, so the description shows on the course page.
 *
 * @param stdClass $coursemodule The course module record.
 * @return cached_cm_info|false
 */
function playerpile_get_coursemodule_info(stdClass $coursemodule): cached_cm_info|false {
    global $DB;

    $instance = $DB->get_record('playerpile', ['id' => $coursemodule->instance], 'id, name, intro, introformat');
    if (!$instance) {
        return false;
    }

    $info = new cached_cm_info();
    $info->name = $instance->name;
    if ($coursemodule->showdescription) {
        $info->content = format_module_intro('playerpile', $instance, $coursemodule->id, false);
    }

    return $info;
}
