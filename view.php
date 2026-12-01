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
 * Views a playerpile instance.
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
require_capability('mod/playerpile:view', $context);

$url = new moodle_url('/mod/playerpile/view.php', ['id' => $cm->id]);
// One more defeat bought with the activity's PlayerHUD item, once the limit is reached (SCOPE section 4.13).
if (optional_param('action', '', PARAM_ALPHA) === 'buyretry') {
    require_sesskey();
    require_capability('mod/playerpile:play', $context);
    try {
        \mod_playerpile\local\hud_shop::buy_retry($instance, (int)$USER->id);
    } catch (moodle_exception $e) {
        redirect($url, $e->getMessage(), null, \core\output\notification::NOTIFY_ERROR);
    }
    redirect($url, get_string('hudretrybought', 'mod_playerpile'), null, \core\output\notification::NOTIFY_SUCCESS);
}

$event = \mod_playerpile\event\course_module_viewed::create([
    'objectid' => $instance->id,
    'context' => $context,
]);
$event->add_record_snapshot('course_modules', $cm);
$event->add_record_snapshot('course', $course);
$event->add_record_snapshot('playerpile', $instance);
$event->trigger();

$completion = new completion_info($course);
$completion->set_module_viewed($cm);

$PAGE->set_url($url);
$PAGE->set_title(format_string($instance->name));
$PAGE->set_heading(format_string($course->fullname));
$PAGE->set_pagelayout('incourse');

$progress = \mod_playerpile\local\report_service::progress($instance, (int)$USER->id);
$next = $progress['next'];
$ended = $next !== null && $progress['attemptsleft'] === 0;
$retry = $ended && has_capability('mod/playerpile:play', $context)
    ? \mod_playerpile\local\hud_shop::retry_offer($instance, (int)$USER->id) : null;

$PAGE->requires->js_call_amd('mod_playerpile/howtoplay', 'init');

echo $OUTPUT->header();
echo $OUTPUT->render_from_template('mod_playerpile/lobby', [
    'complete' => $next === null,
    'ended' => $ended,
    'progress' => $next ? get_string('nextphaselabel', 'mod_playerpile', (object)$next) : '',
    'won' => get_string('lobbywon', 'mod_playerpile', (object)$progress),
    'percent' => $progress['percent'],
    'attemptsleft' => $next && $progress['attemptsleft'] ? get_string(
        'lobbyattemptsleft',
        'mod_playerpile',
        $progress['attemptsleft']
    ) : '',
    'canplay' => !$ended && has_capability('mod/playerpile:play', $context),
    'playurl' => (new moodle_url('/mod/playerpile/play.php', ['id' => $cm->id]))->out(false),
    'retry' => $retry ? [
        'text' => get_string('hudretryoffer', 'mod_playerpile', (object)[
            'qty' => $retry['qty'],
            'item' => $retry['item'],
            'have' => $retry['have'],
        ]),
        'canbuy' => $retry['have'] >= $retry['qty'],
        'url' => $url->out(false),
        'sesskey' => sesskey(),
    ] : false,
    'shelf' => array_values(array_map(
        fn(stdClass $card): array => \mod_playerpile\local\card_repository::export($card, $context),
        \mod_playerpile\local\card_repository::shelf((int)$instance->id, (int)$USER->id)
    )),
]);
echo $OUTPUT->footer();
