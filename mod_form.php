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
 * Activity settings form for mod_playerpile.
 *
 * @package    mod_playerpile
 * @copyright  2026 Jean Lúcio
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

require_once($CFG->dirroot . '/course/moodleform_mod.php');

/**
 * Activity settings form for PlayerPile (SCOPE section 4.9).
 */
class mod_playerpile_mod_form extends moodleform_mod {
    /** @var string The custom completion rule: phases to win. */
    private const RULE = 'completionphases';

    /** @var string[] The PlayerHUD resources of the activity (SCOPE section 4.13), as field prefixes. */
    private const HUD = ['hud_win_grant', 'hud_retry_cost', 'hud_hint', 'hud_help'];

    #[\Override]
    public function definition(): void {
        global $CFG;

        $mform = $this->_form;

        $mform->addElement('header', 'general', get_string('general', 'form'));
        $mform->addElement('text', 'name', get_string('name'), ['size' => '64']);
        if (!empty($CFG->formatstringstriptags)) {
            $mform->setType('name', PARAM_TEXT);
        } else {
            $mform->setType('name', PARAM_CLEANHTML);
        }
        $mform->addRule('name', null, 'required', null, 'client');
        $mform->addRule('name', get_string('maximumchars', '', 255), 'maxlength', 255, 'client');
        $this->standard_intro_elements();

        $mform->addElement('header', 'gameplayheader', get_string('gameplayheader', 'mod_playerpile'));
        $mform->setExpanded('gameplayheader');
        $mform->addElement('select', 'startlevel', get_string('startlevel', 'mod_playerpile'), self::range(1, 10));
        $mform->setDefault('startlevel', 1);
        $mform->addHelpButton('startlevel', 'startlevel', 'mod_playerpile');
        $mform->addElement('select', 'endlevel', get_string('endlevel', 'mod_playerpile'), self::range(1, 10));
        $mform->setDefault('endlevel', 10);
        $mform->addHelpButton('endlevel', 'endlevel', 'mod_playerpile');
        $mform->addElement('text', 'maxattempts', get_string('maxattempts', 'mod_playerpile'), ['size' => 4]);
        $mform->setType('maxattempts', PARAM_INT);
        $mform->setDefault('maxattempts', 0);
        $mform->addHelpButton('maxattempts', 'maxattempts', 'mod_playerpile');

        $mform->addElement('select', 'questiontrios', get_string('questiontrios', 'mod_playerpile'), self::range(0, 5));
        $mform->setDefault('questiontrios', 2);
        $mform->addHelpButton('questiontrios', 'questiontrios', 'mod_playerpile');
        $mform->addElement('advcheckbox', 'questionhints', get_string('questionhints', 'mod_playerpile'));
        $mform->setDefault('questionhints', 1);
        $mform->addHelpButton('questionhints', 'questionhints', 'mod_playerpile');
        $mform->addElement('select', 'booktrios', get_string('booktrios', 'mod_playerpile'), self::range(0, 3));
        $mform->setDefault('booktrios', 1);
        $mform->addHelpButton('booktrios', 'booktrios', 'mod_playerpile');

        $mform->addElement('select', 'freeboosters', get_string('freeboosters', 'mod_playerpile'), self::range(0, 5));
        $mform->setDefault('freeboosters', 1);
        $mform->addHelpButton('freeboosters', 'freeboosters', 'mod_playerpile');
        $mform->addElement('advcheckbox', 'secondchance', get_string('allowsecondchance', 'mod_playerpile'));
        $mform->setDefault('secondchance', 1);
        $mform->addHelpButton('secondchance', 'allowsecondchance', 'mod_playerpile');
        $mform->addElement('advcheckbox', 'hints', get_string('allowhint', 'mod_playerpile'));
        $mform->setDefault('hints', 1);
        $mform->addHelpButton('hints', 'allowhint', 'mod_playerpile');

        $this->add_hud_elements((int)$this->get_course()->id);

        $this->standard_grading_coursemodule_elements();
        $mform->addElement('advcheckbox', 'considererrors', get_string('considererrors', 'mod_playerpile'));
        $mform->setDefault('considererrors', 0);
        $mform->addHelpButton('considererrors', 'considererrors', 'mod_playerpile');
        $mform->disabledIf('considererrors', 'questiontrios', 'eq', 0);

        $this->standard_coursemodule_elements();
        $this->add_action_buttons();
    }

    #[\Override]
    public function validation($data, $files): array {
        $errors = parent::validation($data, $files);
        if (isset($data['grade']) && (int)$data['grade'] < 0) {
            $errors['grade'] = get_string('error_gradescale', 'mod_playerpile');
        }
        $first = (int)($data['startlevel'] ?? 1);
        $last = (int)($data['endlevel'] ?? 10);
        if ($first > $last) {
            $errors['endlevel'] = get_string('error_levelrange', 'mod_playerpile');
        }
        if ((int)($data['maxattempts'] ?? 0) < 0) {
            $errors['maxattempts'] = get_string('error_maxattempts', 'mod_playerpile');
        }
        foreach (self::HUD as $prefix) {
            if (!empty($data["{$prefix}_item"]) && (int)($data["{$prefix}_qty"] ?? 0) < 1) {
                $errors["{$prefix}_qty"] = get_string('error_hudqty', 'mod_playerpile');
            }
        }
        $suffix = $this->get_suffix();
        if (!empty($data[self::RULE . 'enabled' . $suffix])) {
            $required = (int)($data[self::RULE . $suffix] ?? 0);
            $total = max(1, $last - $first + 1) * 10;
            if ($required < 1 || $required > $total) {
                $errors[self::RULE . 'group' . $suffix] = get_string('error_completionphases', 'mod_playerpile', $total);
            }
        }
        return $errors;
    }

    #[\Override]
    public function add_completion_rules(): array {
        $mform = $this->_form;
        $suffix = $this->get_suffix();
        $group = [
            $mform->createElement(
                'checkbox',
                self::RULE . 'enabled' . $suffix,
                '',
                get_string('completionphases_label', 'mod_playerpile')
            ),
            $mform->createElement('text', self::RULE . $suffix, '', ['size' => 3]),
        ];
        $mform->addGroup($group, self::RULE . 'group' . $suffix, get_string('completionphasesgroup', 'mod_playerpile'), ' ', false);
        $mform->addHelpButton(self::RULE . 'group' . $suffix, 'completionphasesgroup', 'mod_playerpile');
        $mform->setType(self::RULE . $suffix, PARAM_INT);
        $mform->setDefault(self::RULE . $suffix, 10);
        $mform->disabledIf(self::RULE . $suffix, self::RULE . 'enabled' . $suffix, 'notchecked');
        return [self::RULE . 'group' . $suffix];
    }

    #[\Override]
    public function completion_rule_enabled($data): bool {
        $suffix = $this->get_suffix();
        return !empty($data[self::RULE . 'enabled' . $suffix]) && (int)($data[self::RULE . $suffix] ?? 0) > 0;
    }

    /**
     * Stores 0 for the rule when its box is unticked or completion is not automatic: a browser sends neither an
     * unticked checkbox nor a disabled field, so the old value would otherwise stay.
     *
     * @param \stdClass $data Submitted data.
     * @return void
     */
    public function data_postprocessing($data): void {
        parent::data_postprocessing($data);
        if (empty($data->completionunlocked)) {
            return;
        }
        $suffix = $this->get_suffix();
        $automatic = !empty($data->{'completion' . $suffix})
            && (int)$data->{'completion' . $suffix} === COMPLETION_TRACKING_AUTOMATIC;
        if (!$automatic || empty($data->{self::RULE . 'enabled' . $suffix})) {
            $data->{self::RULE . $suffix} = 0;
        }
    }

    /**
     * Ticks the rule's box when the activity already has a value for it.
     *
     * @param array $defaultvalues Default form values.
     * @return void
     */
    public function data_preprocessing(&$defaultvalues): void {
        parent::data_preprocessing($defaultvalues);
        $suffix = $this->get_suffix();
        if (!empty($defaultvalues[self::RULE . $suffix])) {
            $defaultvalues[self::RULE . 'enabled' . $suffix] = 1;
        }
    }

    /**
     * The PlayerHUD section: for each resource, the block's item that stands for it and a quantity. Shown only when
     * the course has a PlayerHUD block; without one the fields keep their stored values and the resources stay off.
     *
     * @param int $courseid Course id.
     * @return void
     */
    private function add_hud_elements(int $courseid): void {
        if (!\mod_playerpile\local\hud_service::is_available_for_course($courseid)) {
            return;
        }
        $mform = $this->_form;
        $blockinstanceid = \mod_playerpile\local\hud_service::get_block_instance_id($courseid);
        $options = [0 => get_string('hud_noitem', 'mod_playerpile')];
        foreach (\mod_playerpile\local\hud_service::get_items_for_block($blockinstanceid) as $item) {
            $options[$item->id] = format_string($item->name);
        }

        $mform->addElement('header', 'hudheader', get_string('hudheader', 'mod_playerpile'));
        foreach (self::HUD as $prefix) {
            $item = "{$prefix}_item";
            $qty = "{$prefix}_qty";
            $mform->addElement(
                'select',
                $item,
                get_string($item, 'mod_playerpile'),
                $this->add_stale_hud_item_option($options, $blockinstanceid, $item)
            );
            $mform->setType($item, PARAM_INT);
            $mform->setDefault($item, 0);
            $mform->addHelpButton($item, $item, 'mod_playerpile');
            $mform->addElement('text', $qty, get_string($qty, 'mod_playerpile'), ['size' => 4]);
            $mform->setType($qty, PARAM_INT);
            $mform->setDefault($qty, 1);
            $mform->hideIf($qty, $item, 'eq', 0);
        }
    }

    /**
     * Keeps an item the activity already uses in the list after it was disabled or deleted in the block, so saving the
     * form never drops it silently.
     *
     * @param array $options Item id => name, built so far.
     * @param int $blockinstanceid Block instance id the stored item should belong to.
     * @param string $field Field holding the stored item.
     * @return array
     */
    private function add_stale_hud_item_option(array $options, int $blockinstanceid, string $field): array {
        $storedid = (int)($this->current->{$field} ?? 0);
        if ($storedid <= 0 || isset($options[$storedid])) {
            return $options;
        }
        $name = \mod_playerpile\local\hud_service::get_item_name($blockinstanceid, $storedid);
        $options[$storedid] = $name !== ''
            ? get_string('hud_item_disabled', 'mod_playerpile', $name)
            : get_string('hud_item_deleted', 'mod_playerpile');
        return $options;
    }

    /**
     * Options from $from to $to, value => label.
     *
     * @param int $from First value.
     * @param int $to Last value.
     * @return array
     */
    private static function range(int $from, int $to): array {
        $values = range($from, $to);
        return array_combine($values, $values);
    }
}
