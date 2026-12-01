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
 * Form to add or edit an information card.
 *
 * @package    mod_playerpile
 * @copyright  2026 Jean Lúcio
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace mod_playerpile\form;

defined('MOODLE_INTERNAL') || die();

require_once($CFG->libdir . '/formslib.php');

use mod_playerpile\local\card_repository;

/**
 * An information card: title, short content with the editor, and the level and phase it is meant for.
 */
class card_form extends \moodleform {
    #[\Override]
    protected function definition(): void {
        $mform = $this->_form;
        $context = $this->_customdata['context'];

        // Not named id: the page's own id parameter is the course module, and a posted field would override it.
        $mform->addElement('hidden', 'cardid');
        $mform->setType('cardid', PARAM_INT);
        $mform->addElement('hidden', 'cmid');
        $mform->setType('cmid', PARAM_INT);
        $mform->addElement('hidden', 'action', 'edit');
        $mform->setType('action', PARAM_ALPHA);

        $mform->addElement('text', 'title', get_string('cardtitle', 'mod_playerpile'), ['size' => 60]);
        $mform->setType('title', PARAM_TEXT);
        $mform->addRule('title', null, 'required', null, 'client');
        $mform->addRule('title', get_string('maximumchars', '', 255), 'maxlength', 255, 'client');

        $mform->addElement(
            'editor',
            'content_editor',
            get_string('cardcontent', 'mod_playerpile'),
            ['rows' => 8],
            card_repository::editor_options($context)
        );
        $mform->setType('content_editor', PARAM_RAW);
        $mform->addRule('content_editor', null, 'required', null, 'client');
        $mform->addHelpButton('content_editor', 'cardcontent', 'mod_playerpile');

        $mform->addElement(
            'select',
            'cardlevel',
            get_string('questionlevel', 'mod_playerpile'),
            question_form::level_options($this->_customdata['levelrange'], (int)($this->_customdata['cardlevel'] ?? 0))
        );
        $mform->addElement('select', 'cardphase', get_string('questionphase', 'mod_playerpile'), question_form::phase_options());
        $mform->addHelpButton('cardphase', 'cardplacement', 'mod_playerpile');

        $this->add_action_buttons(true, get_string('savechanges'));
    }

    #[\Override]
    public function validation($data, $files): array {
        $errors = parent::validation($data, $files);
        $text = trim(html_entity_decode(strip_tags($data['content_editor']['text'] ?? ''), ENT_QUOTES | ENT_HTML5, 'UTF-8'));
        // A non-breaking space the editor leaves behind (&nbsp;) is not content either.
        $blank = preg_replace('/[\s\x{00A0}]+/u', '', $text) === '';
        if ($blank && !preg_match('/<img\b/i', $data['content_editor']['text'] ?? '')) {
            $errors['content_editor'] = get_string('required');
        } else if (\core_text::strlen($text) > card_repository::MAX_LENGTH) {
            $errors['content_editor'] = get_string('cardtoolong', 'mod_playerpile', card_repository::MAX_LENGTH);
        }
        return $errors;
    }
}
