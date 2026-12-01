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
 * Lists all playerpile instances in a course.
 *
 * @package    mod_playerpile
 * @copyright  2026 Jean Lúcio
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

require(__DIR__ . '/../../config.php');

$id = required_param('id', PARAM_INT);
$course = $DB->get_record('course', ['id' => $id], '*', MUST_EXIST);

require_course_login($course);

// From Moodle 5.0 the course's activity overview replaces each module's list, as core modules do.
if (method_exists(\core_courseformat\activityoverviewbase::class, 'redirect_to_overview_page')) {
    \core_courseformat\activityoverviewbase::redirect_to_overview_page($course->id, 'playerpile');
}

$context = context_course::instance($course->id);
$event = \mod_playerpile\event\course_module_instance_list_viewed::create(['context' => $context]);
$event->add_record_snapshot('course', $course);
$event->trigger();

$PAGE->set_url('/mod/playerpile/index.php', ['id' => $id]);
$PAGE->set_title(get_string('modulenameplural', 'mod_playerpile'));
$PAGE->set_heading(format_string($course->fullname));
$PAGE->set_pagelayout('incourse');

$activities = [];
foreach (get_fast_modinfo($course)->get_instances_of('playerpile') as $cm) {
    if ($cm->uservisible) {
        // Plain text: the template escapes it once.
        $name = html_entity_decode(strip_tags($cm->get_formatted_name()), ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $activities[] = ['name' => $name, 'url' => $cm->url->out(false)];
    }
}

echo $OUTPUT->header();
echo $OUTPUT->heading(get_string('modulenameplural', 'mod_playerpile'));
echo $OUTPUT->render_from_template('mod_playerpile/index', [
    'activities' => $activities,
    'none' => get_string('thereareno', 'moodle', get_string('modulenameplural', 'mod_playerpile')),
]);
echo $OUTPUT->footer();
