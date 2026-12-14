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
        case FEATURE_COMPLETION_HAS_RULES:
            return true;
        case FEATURE_GRADE_HAS_GRADE:
            return true;
        case FEATURE_GROUPS:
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
    playerpile_clean_gradepass($data);
    $data->id = $DB->insert_record('playerpile', $data);
    playerpile_grade_item_update(playerpile_with_idnumber($data));

    return (int)$data->id;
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
    $old = $DB->get_record('playerpile', ['id' => $data->id], '*', MUST_EXIST);
    playerpile_clean_gradepass($data);
    $DB->update_record('playerpile', $data);
    $playerpile = playerpile_with_idnumber($data);
    playerpile_grade_item_update($playerpile);

    // Every input of the grade: when one changes, the grades already recorded are computed again.
    foreach (['startlevel', 'endlevel', 'grade', 'considererrors'] as $field) {
        if ((string)$playerpile->$field !== (string)$old->$field) {
            playerpile_update_grades($playerpile);
            break;
        }
    }

    return true;
}

/**
 * Deletes a playerpile instance and everything that depends on it.
 *
 * @param int $id The instance id.
 * @return bool True on success.
 */
function playerpile_delete_instance(int $id): bool {
    global $CFG, $DB;

    $playerpile = $DB->get_record('playerpile', ['id' => $id]);
    if (!$playerpile) {
        return false;
    }
    require_once($CFG->libdir . '/gradelib.php');
    grade_update('mod/playerpile', $playerpile->course, 'mod', 'playerpile', $id, 0, null, ['deleted' => 1]);

    foreach (['playerpile_attempt_questions', 'playerpile_attempt_cards'] as $table) {
        $DB->delete_records_select(
            $table,
            'attemptid IN (SELECT id FROM {playerpile_attempts} WHERE playerpileid = :ppid)',
            ['ppid' => $id]
        );
    }
    $DB->delete_records('playerpile_hud_spends', ['playerpileid' => $id]);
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
    // The PlayerHUD spends go with the attempts: a defeat bought belongs to the campaign being reset.
    foreach (['playerpile_hud_spends', 'playerpile_attempts'] as $table) {
        $DB->delete_records_select(
            $table,
            'playerpileid IN (SELECT id FROM {playerpile} WHERE course = :courseid)',
            ['courseid' => $data->courseid]
        );
    }
    // Core calls no reset_gradebook of its own: without this, a later recompute would bring the grades back.
    foreach ($DB->get_records('playerpile', ['course' => $data->courseid]) as $playerpile) {
        playerpile_grade_item_update($playerpile, 'reset');
    }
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

    $instance = $DB->get_record(
        'playerpile',
        ['id' => $coursemodule->instance],
        'id, name, intro, introformat, completionphases'
    );
    if (!$instance) {
        return false;
    }

    $info = new cached_cm_info();
    $info->name = $instance->name;
    if ($coursemodule->showdescription) {
        $info->content = format_module_intro('playerpile', $instance, $coursemodule->id, false);
    }
    if ($coursemodule->completion == COMPLETION_TRACKING_AUTOMATIC) {
        $info->customdata['customcompletionrules']['completionphases'] = (int)$instance->completionphases;
    }

    return $info;
}

/**
 * Adds the question bank, information cards and report links to the activity administration navigation.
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
    if (has_capability('mod/playerpile:viewreport', $cm->context)) {
        $node->add(
            get_string('report', 'mod_playerpile'),
            new moodle_url('/mod/playerpile/report.php', ['id' => $cm->id])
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

/**
 * Turns an empty "grade to pass" into 0.
 *
 * The form sends null when the teacher leaves the field empty, and the column does not accept null.
 *
 * @param stdClass $data Data about to be saved.
 * @return void
 */
function playerpile_clean_gradepass(stdClass $data): void {
    if (property_exists($data, 'gradepass')) {
        $data->gradepass = (float)$data->gradepass;
    }
}

/**
 * The stored activity, with the course module's ID number when the form sent one.
 *
 * The form data may lack columns the grade item needs (a script or a test sends only what it changes), so the grade
 * item is built from the stored row.
 *
 * @param stdClass $data Data saved by add_instance or update_instance, with its id.
 * @return stdClass
 */
function playerpile_with_idnumber(stdClass $data): stdClass {
    global $DB;
    $playerpile = $DB->get_record('playerpile', ['id' => $data->id], '*', MUST_EXIST);
    if (isset($data->cmidnumber)) {
        $playerpile->cmidnumber = $data->cmidnumber;
    }
    return $playerpile;
}

/**
 * Creates or updates the activity's grade item; with \$grades, also records them.
 *
 * @param stdClass $playerpile Activity instance (with cmidnumber when coming from the form).
 * @param mixed $grades Grades to record, 'reset' to clear them all, or null for the item only.
 * @return int GRADE_UPDATE_OK, or an error code.
 */
function playerpile_grade_item_update(stdClass $playerpile, mixed $grades = null): int {
    global $CFG;
    require_once($CFG->libdir . '/gradelib.php');

    $params = ['itemname' => $playerpile->name];
    // Only the form carries cmidnumber; an empty idnumber would wipe the one the teacher set.
    if (isset($playerpile->cmidnumber)) {
        $params['idnumber'] = $playerpile->cmidnumber;
    }
    if ((int)$playerpile->grade > 0) {
        $params['gradetype'] = GRADE_TYPE_VALUE;
        $params['grademax'] = (float)$playerpile->grade;
        $params['grademin'] = 0.0;
    } else {
        $params['gradetype'] = GRADE_TYPE_NONE;
    }
    $isreset = $grades === 'reset';
    if ($isreset) {
        $params['reset'] = true;
        $grades = null;
    }
    $result = grade_update('mod/playerpile', $playerpile->course, 'mod', 'playerpile', $playerpile->id, 0, $grades, $params);

    // Grade_update() drops a gradepass key in $params (it is not in its allow-list): set it on the item instead.
    if ($result === GRADE_UPDATE_OK && !$isreset && !empty($playerpile->gradepass)) {
        $gradeitem = grade_item::fetch([
            'itemtype' => 'mod',
            'itemmodule' => 'playerpile',
            'iteminstance' => $playerpile->id,
            'itemnumber' => 0,
            'courseid' => $playerpile->course,
        ]);
        if ($gradeitem && (float)$gradeitem->gradepass !== (float)$playerpile->gradepass) {
            $gradeitem->gradepass = (float)$playerpile->gradepass;
            $gradeitem->update();
        }
    }
    return $result;
}

/**
 * Computes and records the campaign grade of one student, or of every student with attempts.
 *
 * @param stdClass $playerpile Activity instance.
 * @param int $userid A student, or 0 for all.
 * @return void
 */
function playerpile_update_grades(stdClass $playerpile, int $userid = 0): void {
    global $DB;

    $params = ['ppid' => $playerpile->id];
    $where = 'playerpileid = :ppid';
    if ($userid > 0) {
        $where .= ' AND userid = :userid';
        $params['userid'] = $userid;
    }
    $attempts = $DB->get_records_select(
        'playerpile_attempts',
        $where,
        $params,
        'id ASC',
        'id, userid, attemptlevel, attemptphase, status, questionscorrect, questionstotal, timefinished'
    );
    $byuser = [];
    foreach ($attempts as $attempt) {
        $byuser[$attempt->userid][] = $attempt;
    }
    $grades = [];
    foreach ($byuser as $uid => $list) {
        $result = \mod_playerpile\local\grade_calculator::grade($playerpile, $list);
        if ($result === null) {
            continue;
        }
        $grades[$uid] = (object)[
            'userid' => $uid,
            'rawgrade' => $result['rawgrade'],
            'datesubmitted' => $result['datesubmitted'],
        ];
    }
    if ($userid > 0 && !$grades) {
        $grades[$userid] = (object)['userid' => $userid, 'rawgrade' => null];
    }
    playerpile_grade_item_update($playerpile, $grades ?: null);
}

/**
 * Descriptions of the active custom completion rules, for the activity completion report.
 *
 * @param stdClass|cm_info $cm Course module with its custom data.
 * @return string[]
 */
function playerpile_get_completion_active_rule_descriptions(stdClass|cm_info $cm): array {
    $rules = $cm->customdata['customcompletionrules'] ?? [];
    if (empty($cm->completion) || empty($rules['completionphases'])) {
        return [];
    }
    return [get_string('completionphases_desc', 'mod_playerpile', (int)$rules['completionphases'])];
}

/**
 * Reports the XP a student can earn through the prize items of this course's activities, for block_playerhud's "Total
 * XP in the game" estimate in its economy health panel.
 *
 * Discovered by block_playerhud through get_plugins_with_function() (\block_playerhud\local\analytics::
 * game_xp_totals()), like mod_playerpuzzle's. The prize is granted once for each phase of the level range, so an
 * activity is worth its phases times the prize.
 *
 * @param int $blockinstanceid PlayerHUD block instance id.
 * @return array Rows shaped like block_playerhud's own item/quest breakdown entries.
 */
function playerpile_playerhud_grant_potential(int $blockinstanceid): array {
    global $DB;

    $courseid = $DB->get_field_sql(
        "SELECT ctx.instanceid
           FROM {block_instances} bi
           JOIN {context} ctx ON bi.parentcontextid = ctx.id
          WHERE bi.id = :biid AND ctx.contextlevel = :clevel",
        ['biid' => $blockinstanceid, 'clevel' => CONTEXT_COURSE]
    );
    if (!$courseid) {
        return [];
    }
    $instances = $DB->get_records_select(
        'playerpile',
        'course = :courseid AND hud_win_grant_item > 0',
        ['courseid' => $courseid],
        '',
        'id, name, startlevel, endlevel, hud_win_grant_item, hud_win_grant_qty'
    );
    $xpbyitem = \mod_playerpile\local\hud_service::get_xp_for_items(
        $blockinstanceid,
        array_map(fn(stdClass $instance): int => (int)$instance->hud_win_grant_item, $instances)
    );

    $rows = [];
    foreach ($instances as $instance) {
        $itemxp = $xpbyitem[(int)$instance->hud_win_grant_item] ?? 0;
        if ($itemxp <= 0) {
            // An item without XP, disabled or of another course's block adds nothing.
            continue;
        }
        $uses = \mod_playerpile\local\level_range::total_phases($instance);
        $each = $itemxp * max(1, (int)$instance->hud_win_grant_qty);
        $rows[] = [
            'name' => format_string($instance->name),
            'xp_each' => $each,
            'drop_count' => 0,
            'total_uses' => $uses,
            'xp_total' => $each * $uses,
            'is_quest' => false,
            'infinite' => false,
        ];
    }
    return $rows;
}
