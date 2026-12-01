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
 * The teacher's report: each student's campaign.
 *
 * @package    mod_playerpile
 * @copyright  2026 Jean Lúcio
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

use mod_playerpile\local\replay;
use mod_playerpile\local\report_service;

require(__DIR__ . '/../../config.php');

$id = required_param('id', PARAM_INT);
$cm = get_coursemodule_from_id('playerpile', $id, 0, false, MUST_EXIST);
$course = $DB->get_record('course', ['id' => $cm->course], '*', MUST_EXIST);
$instance = $DB->get_record('playerpile', ['id' => $cm->instance], '*', MUST_EXIST);
$context = context_module::instance($cm->id);

require_login($course, false, $cm);
require_capability('mod/playerpile:viewreport', $context);

$url = new moodle_url('/mod/playerpile/report.php', ['id' => $cm->id]);
$PAGE->set_url($url);
$PAGE->set_title(format_string($instance->name) . ': ' . get_string('report', 'mod_playerpile'));
$PAGE->set_heading(format_string($course->fullname));
$PAGE->set_pagelayout('incourse');

$groupmenu = groups_print_activity_menu($cm, $url, true);
$groupid = (int)groups_get_activity_group($cm, true);
// In separate groups, a teacher outside every group and without access to all groups sees nobody.
$hidden = groups_get_activity_groupmode($cm) == SEPARATEGROUPS && !$groupid
    && !has_capability('moodle/site:accessallgroups', $context);

$namefields = implode(', ', array_map(fn(string $f): string => "u.{$f}", \core_user\fields::get_name_fields()));
$users = $hidden ? [] : get_enrolled_users(
    $context,
    'mod/playerpile:play',
    $groupid,
    "u.id, {$namefields}",
    'u.lastname ASC, u.firstname ASC',
    0,
    0,
    true
);
// Teachers may play to try the activity, but the report is about the students: whoever reads it is left out.
$users = array_diff_key($users, get_enrolled_users($context, 'mod/playerpile:viewreport', 0, 'u.id'));
$rows = report_service::rows($instance, array_keys($users));
$total = report_service::total_phases($instance);

$data = [];
$spent = false;
foreach ($users as $user) {
    $row = $rows[(int)$user->id];
    if (!$row['next']) {
        $current = get_string('report_complete', 'mod_playerpile');
    } else if ((int)$instance->maxattempts > 0 && $row['losses'] >= (int)$instance->maxattempts + $row['retries']) {
        $current = get_string('report_ended', 'mod_playerpile', get_string('levelphase', 'mod_playerpile', (object)$row['next']));
    } else {
        $current = get_string('levelphase', 'mod_playerpile', (object)$row['next']);
    }
    $data[] = [
        'fullname' => fullname($user),
        'profileurl' => (new moodle_url('/user/view.php', ['id' => $user->id, 'course' => $course->id]))->out(false),
        'current' => $current,
        'phaseswon' => get_string('report_phaseswonvalue', 'mod_playerpile', (object)['won' => $row['phaseswon'],
            'total' => $total]),
        'wins' => $row['wins'],
        'losses' => $row['losses'],
        'accuracy' => $row['answered'] ? get_string('report_accuracyvalue', 'mod_playerpile', (object)[
            'correct' => $row['correct'],
            'answered' => $row['answered'],
            'percent' => (int)round(100 * $row['correct'] / $row['answered']),
        ]) : '-',
        'helps' => array_values(array_map(fn(int $count): array => ['count' => $count], $row['helps'])),
        'cards' => $row['cards'],
        'spent' => $row['spent'],
    ];
    $spent = $spent || $row['spent'] > 0;
}
// The column of PlayerHUD items spent shows when the activity can charge one, or once someone has.
$hashud = $spent || (int)$instance->hud_retry_cost_item > 0 || (int)$instance->hud_hint_item > 0
    || (int)$instance->hud_help_item > 0;

echo $OUTPUT->header();
echo $OUTPUT->heading(get_string('report', 'mod_playerpile'), 3);
echo $groupmenu;
echo $OUTPUT->render_from_template('mod_playerpile/report', [
    'helpnames' => array_map(fn(string $b): array => ['name' => get_string("help_{$b}", 'mod_playerpile')], replay::BOOSTERS),
    'rows' => $data,
    'hasrows' => !empty($data),
    'hashud' => $hashud,
]);
echo $OUTPUT->footer();
