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

    foreach (['playerpile_attempt_questions', 'playerpile_attempt_cards'] as $table) {
        $DB->delete_records_select(
            $table,
            'attemptid IN (SELECT id FROM {playerpile_attempts} WHERE playerpileid = :ppid)',
            ['ppid' => $id]
        );
    }
    $DB->delete_records('playerpile_attempts', ['playerpileid' => $id]);
    $DB->delete_records('playerpile_cards', ['playerpileid' => $id]);
    $DB->delete_records_select(
        'playerpile_question_answers',
        'questionid IN (SELECT id FROM {playerpile_questions} WHERE playerpileid = :ppid)',
        ['ppid' => $id]
    );
    $DB->delete_records('playerpile_questions', ['playerpileid' => $id]);
    $DB->delete_records('playerpile', ['id' => $id]);

    return true;
}

/**
 * Adds the PlayerPile section to the course reset form.
 *
 * @param MoodleQuickForm $mform The reset form.
 * @return void
 */
function playerpile_reset_course_form_definition(MoodleQuickForm $mform): void {
    $mform->addElement('header', 'playerpileheader', get_string('modulenameplural', 'playerpile'));
    $mform->addElement('advcheckbox', 'reset_playerpile_attempts', get_string('resetattempts', 'playerpile'));
}

/**
 * Default values of the PlayerPile section of the course reset form.
 *
 * @param stdClass $course The course.
 * @return array
 */
function playerpile_reset_course_form_defaults(stdClass $course): array {
    return ['reset_playerpile_attempts' => 1];
}

/**
 * Deletes the students' attempts of every PlayerPile in a course when the reset asks for it.
 *
 * @param stdClass $data Data submitted by the reset form.
 * @return array Status rows for the reset report.
 */
function playerpile_reset_userdata(stdClass $data): array {
    global $DB;

    if (empty($data->reset_playerpile_attempts)) {
        return [];
    }
    foreach (['playerpile_attempt_questions', 'playerpile_attempt_cards'] as $table) {
        $DB->delete_records_select(
            $table,
            'attemptid IN (SELECT a.id FROM {playerpile_attempts} a JOIN {playerpile} p ON p.id = a.playerpileid
                            WHERE p.course = :courseid)',
            ['courseid' => $data->courseid]
        );
    }
    $DB->delete_records_select(
        'playerpile_attempts',
        'playerpileid IN (SELECT id FROM {playerpile} WHERE course = :courseid)',
        ['courseid' => $data->courseid]
    );
    return [[
        'component' => get_string('modulenameplural', 'playerpile'),
        'item' => get_string('resetattempts', 'playerpile'),
        'error' => false,
    ]];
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

/**
 * Adds the question bank and information cards links to the activity administration navigation.
 *
 * @param settings_navigation $settings The settings navigation object.
 * @param navigation_node $node The node to add the link to.
 * @return void
 */
function playerpile_extend_settings_navigation(settings_navigation $settings, navigation_node $node): void {
    $cm = $settings->get_page()->cm;
    if (has_capability('mod/playerpile:managequestions', $cm->context)) {
        $node->add(
            get_string('managequestions', 'mod_playerpile'),
            new moodle_url('/mod/playerpile/managequestions.php', ['id' => $cm->id])
        );
    }
    if (has_capability('mod/playerpile:managecards', $cm->context)) {
        $node->add(
            get_string('managecards', 'mod_playerpile'),
            new moodle_url('/mod/playerpile/managecards.php', ['id' => $cm->id])
        );
    }
}

/**
 * Serves a file embedded in a question's or an answer's text, or in an information card.
 *
 * @param stdClass $course Course object.
 * @param stdClass $cm Course module object.
 * @param context $context Module context.
 * @param string $filearea File area: questiontext, answertext or card.
 * @param array $args Extra arguments; $args[0] is the item id (question, answer or card id).
 * @param bool $forcedownload Whether to force download.
 * @param array $options Additional options.
 * @return bool False if the file was not found or is not servable.
 */
function playerpile_pluginfile(
    stdClass $course,
    stdClass $cm,
    context $context,
    string $filearea,
    array $args,
    bool $forcedownload,
    array $options = []
): bool {
    global $DB;

    if ($context->contextlevel !== CONTEXT_MODULE) {
        return false;
    }
    require_login($course, true, $cm);
    if (!has_capability('mod/playerpile:view', $context)) {
        return false;
    }
    if (!in_array($filearea, ['questiontext', 'answertext', 'card'], true)) {
        return false;
    }

    $itemid = (int)array_shift($args);
    // The item must belong to this activity: a raw item id from the URL is never trusted on its own.
    if ($filearea === 'questiontext') {
        $owns = $DB->record_exists('playerpile_questions', ['id' => $itemid, 'playerpileid' => $cm->instance]);
    } else if ($filearea === 'card') {
        $owns = $DB->record_exists('playerpile_cards', ['id' => $itemid, 'playerpileid' => $cm->instance]);
    } else {
        $owns = $DB->record_exists_sql(
            "SELECT 1
               FROM {playerpile_question_answers} a
               JOIN {playerpile_questions} q ON q.id = a.questionid
              WHERE a.id = :itemid AND q.playerpileid = :ppid",
            ['itemid' => $itemid, 'ppid' => $cm->instance]
        );
    }
    if (!$owns) {
        return false;
    }

    $filename = array_pop($args);
    $filepath = $args ? '/' . implode('/', $args) . '/' : '/';
    $file = get_file_storage()->get_file($context->id, 'mod_playerpile', $filearea, $itemid, $filepath, $filename);
    if (!$file || $file->is_directory()) {
        return false;
    }
    send_stored_file($file, null, 0, $forcedownload, $options);
    return true;
}
