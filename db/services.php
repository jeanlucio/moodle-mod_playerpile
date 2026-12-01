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
 * Web service definitions for mod_playerpile.
 *
 * @package    mod_playerpile
 * @copyright  2026 Jean Lúcio
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

$functions = [
    'mod_playerpile_start_attempt' => [
        'classname' => 'mod_playerpile\external\start_attempt',
        'description' => 'Starts the next campaign phase or resumes the attempt in progress.',
        'type' => 'write',
        'ajax' => true,
        'capabilities' => 'mod/playerpile:play',
    ],
    'mod_playerpile_save_progress' => [
        'classname' => 'mod_playerpile\external\save_progress',
        'description' => 'Stores a checkpoint of an attempt after replaying its event log.',
        'type' => 'write',
        'ajax' => true,
        'capabilities' => 'mod/playerpile:play',
    ],
    'mod_playerpile_finish_attempt' => [
        'classname' => 'mod_playerpile\external\finish_attempt',
        'description' => 'Finishes an attempt with the outcome of its replayed event log.',
        'type' => 'write',
        'ajax' => true,
        'capabilities' => 'mod/playerpile:play',
    ],
    'mod_playerpile_generate_questions' => [
        'classname' => 'mod_playerpile\external\generate_questions',
        'description' => 'Generates an AI question preview batch, without saving it.',
        'type' => 'read',
        'ajax' => true,
        'capabilities' => 'mod/playerpile:managequestions',
    ],
    'mod_playerpile_save_generated_questions' => [
        'classname' => 'mod_playerpile\external\save_generated_questions',
        'description' => 'Saves the AI-generated questions a teacher confirmed, pending approval.',
        'type' => 'write',
        'ajax' => true,
        'capabilities' => 'mod/playerpile:managequestions',
    ],
    'mod_playerpile_generate_cards' => [
        'classname' => 'mod_playerpile\external\generate_cards',
        'description' => 'Generates an AI preview batch of information cards, without saving it.',
        'type' => 'read',
        'ajax' => true,
        'capabilities' => 'mod/playerpile:managecards',
    ],
    'mod_playerpile_save_generated_cards' => [
        'classname' => 'mod_playerpile\external\save_generated_cards',
        'description' => 'Saves the AI-generated information cards a teacher kept.',
        'type' => 'write',
        'ajax' => true,
        'capabilities' => 'mod/playerpile:managecards',
    ],
    'mod_playerpile_draw_question' => [
        'classname' => 'mod_playerpile\external\draw_question',
        'description' => 'Draws the question for a question trio or a help, without its answer.',
        'type' => 'write',
        'ajax' => true,
        'capabilities' => 'mod/playerpile:play',
    ],
    'mod_playerpile_buy_help' => [
        'classname' => 'mod_playerpile\external\buy_help',
        'description' => 'Buys a help with the activity\'s PlayerHUD item.',
        'type' => 'write',
        'ajax' => true,
        'capabilities' => 'mod/playerpile:play',
    ],
    'mod_playerpile_buy_question_hint' => [
        'classname' => 'mod_playerpile\external\buy_question_hint',
        'description' => 'Buys the hint of the open question with the activity\'s PlayerHUD item.',
        'type' => 'write',
        'ajax' => true,
        'capabilities' => 'mod/playerpile:play',
    ],
    'mod_playerpile_answer_question' => [
        'classname' => 'mod_playerpile\external\answer_question',
        'description' => 'Checks and records the answer to a drawn question.',
        'type' => 'write',
        'ajax' => true,
        'capabilities' => 'mod/playerpile:play',
    ],
    'mod_playerpile_open_card' => [
        'classname' => 'mod_playerpile\external\open_card',
        'description' => 'Opens the information card of a book trio and records it.',
        'type' => 'write',
        'ajax' => true,
        'capabilities' => 'mod/playerpile:play',
    ],
];
