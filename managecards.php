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
 * Manages the information cards book trios open.
 *
 * @package    mod_playerpile
 * @copyright  2026 Jean Lúcio
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

use mod_playerpile\form\card_form;
use mod_playerpile\form\question_form;
use mod_playerpile\local\card_repository;

require(__DIR__ . '/../../config.php');

$cmid = required_param('id', PARAM_INT);
$action = optional_param('action', '', PARAM_ALPHA);
$cardid = optional_param('cardid', 0, PARAM_INT);

$cm = get_coursemodule_from_id('playerpile', $cmid, 0, false, MUST_EXIST);
$course = $DB->get_record('course', ['id' => $cm->course], '*', MUST_EXIST);
$instance = $DB->get_record('playerpile', ['id' => $cm->instance], '*', MUST_EXIST);
$context = context_module::instance($cm->id);

require_login($course, true, $cm);
require_capability('mod/playerpile:managecards', $context);

$baseurl = new moodle_url('/mod/playerpile/managecards.php', ['id' => $cm->id]);
$PAGE->set_url($baseurl);
$PAGE->set_title(format_string($instance->name) . ': ' . get_string('managecards', 'mod_playerpile'));
$PAGE->set_heading(format_string($course->fullname));
$PAGE->set_pagelayout('incourse');

if ($action === 'delete' && $cardid) {
    $card = card_repository::get_card((int)$instance->id, $cardid);
    if (!$card) {
        redirect($baseurl);
    }
    if (optional_param('confirm', 0, PARAM_BOOL) && confirm_sesskey()) {
        card_repository::delete((int)$instance->id, $cardid, $context);
        redirect($baseurl, get_string('carddeleted', 'mod_playerpile'), null, \core\output\notification::NOTIFY_SUCCESS);
    }
    echo $OUTPUT->header();
    echo $OUTPUT->confirm(
        get_string('confirmdeletecard', 'mod_playerpile', format_string($card->title, true, ['context' => $context])),
        new moodle_url($baseurl, ['action' => 'delete', 'cardid' => $cardid, 'confirm' => 1, 'sesskey' => sesskey()]),
        $baseurl
    );
    echo $OUTPUT->footer();
    exit;
}

if ($action === 'edit') {
    $card = $cardid ? card_repository::get_card((int)$instance->id, $cardid) : null;
    if ($cardid && !$card) {
        redirect($baseurl);
    }
    $form = new card_form(new moodle_url($baseurl), [
        'context' => $context,
        'levelrange' => \mod_playerpile\local\level_range::of($instance),
        'cardlevel' => $card ? (int)$card->cardlevel : 0,
    ]);
    if ($form->is_cancelled()) {
        redirect($baseurl);
    }
    if ($data = $form->get_data()) {
        $data->id = (int)$data->cardid;
        card_repository::save((int)$instance->id, $data, $context, (int)$USER->id);
        redirect($baseurl, get_string('cardsaved', 'mod_playerpile'), null, \core\output\notification::NOTIFY_SUCCESS);
    }
    $values = $card ?: (object)['id' => 0, 'title' => '', 'content' => '', 'contentformat' => FORMAT_HTML, 'cardlevel' => 0,
        'cardphase' => 0];
    $values = file_prepare_standard_editor(
        $values,
        'content',
        card_repository::editor_options($context),
        $context,
        'mod_playerpile',
        card_repository::FILEAREA,
        $card ? (int)$card->id : null
    );
    $values->cardid = $values->id;
    $values->id = $cm->id;
    $values->cmid = $cm->id;
    $values->action = 'edit';
    $form->set_data($values);
    echo $OUTPUT->header();
    echo $OUTPUT->heading(get_string($card ? 'editcard' : 'addcard', 'mod_playerpile'));
    $form->display();
    echo $OUTPUT->footer();
    exit;
}

// Labels for every level a card can hold, including one outside the current range.
$levels = question_form::level_options([1, \mod_playerpile\local\layout_repository::LEVELS]);
$phases = question_form::phase_options();
$rows = [];
foreach (card_repository::get_cards((int)$instance->id) as $card) {
    $exported = card_repository::export($card, $context);
    $placement = get_string('questionplacement_any', 'mod_playerpile');
    if ($card->cardlevel || $card->cardphase) {
        $placement = $levels[(int)$card->cardlevel] . ' · ' . $phases[(int)$card->cardphase];
    }
    $rows[] = [
        'title' => $exported['title'],
        'preview' => shorten_text(html_entity_decode(strip_tags($exported['content']), ENT_QUOTES | ENT_HTML5, 'UTF-8'), 120),
        'placement' => $placement,
        'editurl' => (new moodle_url($baseurl, ['action' => 'edit', 'cardid' => $card->id]))->out(false),
        'deleteurl' => (new moodle_url($baseurl, ['action' => 'delete', 'cardid' => $card->id]))->out(false),
    ];
}

$aiavailable = \mod_playerpile\local\ai_question_generator::has_key($context);
if ($aiavailable) {
    // The AI dialog asks for the site's AI policy first when the user has not accepted it.
    $PAGE->requires->js_call_amd('mod_playerpile/ai_policy', 'init', [
        \mod_playerpile\local\ai_policy::agreed((int)$USER->id),
    ]);
    [$firstlevel, $lastlevel] = \mod_playerpile\local\level_range::of($instance);
    $PAGE->requires->js_call_amd('mod_playerpile/ai_cards', 'init', [$cm->id, $firstlevel, $lastlevel]);
}

echo $OUTPUT->header();
echo $OUTPUT->render_from_template('mod_playerpile/managecards', [
    'addurl' => (new moodle_url($baseurl, ['action' => 'edit']))->out(false),
    'aiavailable' => $aiavailable,
    'cards' => $rows,
    'hascards' => !empty($rows),
    'nobooks' => (int)$instance->booktrios === 0,
    'backurl' => (new moodle_url('/mod/playerpile/view.php', ['id' => $cm->id]))->out(false),
]);
echo $OUTPUT->footer();
