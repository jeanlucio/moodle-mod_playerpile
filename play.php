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
 * Plays the next phase of the campaign.
 *
 * @package    mod_playerpile
 * @copyright  2026 Jean Lúcio
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

require(__DIR__ . '/../../config.php');

$id = required_param('id', PARAM_INT);
$cm = get_coursemodule_from_id('playerpile', $id, 0, false, MUST_EXIST);
$course = $DB->get_record('course', ['id' => $cm->course], '*', MUST_EXIST);
$instance = $DB->get_record('playerpile', ['id' => $cm->instance], '*', MUST_EXIST);
$context = context_module::instance($cm->id);

require_login($course, true, $cm);
require_capability('mod/playerpile:play', $context);

// With no defeat left the campaign is over: the Lobby says so instead of a game that cannot start.
if (\mod_playerpile\local\attempt_manager::attempts_left($instance, (int)$USER->id) === 0) {
    redirect(new moodle_url('/mod/playerpile/view.php', ['id' => $cm->id]));
}

$PAGE->set_url('/mod/playerpile/play.php', ['id' => $cm->id]);
$PAGE->set_title(format_string($instance->name));
$PAGE->set_heading(format_string($course->fullname));
$PAGE->set_pagelayout('incourse');

// The attempt itself is started by the page's script through the start_attempt web service, so a reload resumes it.
$PAGE->requires->js_call_amd('mod_playerpile/game_boot', 'init');

echo $OUTPUT->header();
echo $OUTPUT->render_from_template('mod_playerpile/play', [
    'cmid' => $cm->id,
    'howto' => \mod_playerpile\local\intro_service::first_time((int)$USER->id),
    'pixurl' => (new moodle_url('/mod/playerpile/pix'))->out(false),
    'lobbyurl' => (new moodle_url('/mod/playerpile/view.php', ['id' => $cm->id]))->out(false),
]);
echo $OUTPUT->footer();
