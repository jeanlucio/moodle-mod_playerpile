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
 * Restore structure step for mod_playerpile.
 *
 * @package    mod_playerpile
 * @copyright  2026 Jean Lúcio
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

/**
 * Processes the XML tree produced by backup and rebuilds the database records.
 */
class restore_playerpile_activity_structure_step extends restore_activity_structure_step {
    #[\Override]
    protected function define_structure(): array {
        $paths = [
            new restore_path_element('playerpile', '/activity/playerpile'),
            new restore_path_element('playerpile_bankquestion', '/activity/playerpile/bankquestions/bankquestion'),
            new restore_path_element(
                'playerpile_bankanswer',
                '/activity/playerpile/bankquestions/bankquestion/bankanswers/bankanswer'
            ),
            new restore_path_element('playerpile_card', '/activity/playerpile/cards/card'),
        ];
        if ($this->get_setting_value('userinfo')) {
            $paths[] = new restore_path_element('playerpile_attempt', '/activity/playerpile/attempts/attempt');
            $paths[] = new restore_path_element(
                'playerpile_drawnquestion',
                '/activity/playerpile/attempts/attempt/drawnquestions/drawnquestion'
            );
            $paths[] = new restore_path_element(
                'playerpile_openedcard',
                '/activity/playerpile/attempts/attempt/openedcards/openedcard'
            );
            $paths[] = new restore_path_element('playerpile_hudspend', '/activity/playerpile/hudspends/hudspend');
        }

        // The generic '/activity' path added here registers the old-to-new context mapping.
        // Returning $paths directly makes duplicating the activity fail with
        // unknown_context_mapping in the generic calendar-events restore step.
        return $this->prepare_activity_structure($paths);
    }

    /**
     * Restores the playerpile instance record.
     *
     * @param array|object $data XML data for this element.
     * @return void
     */
    protected function process_playerpile(array|object $data): void {
        global $DB;

        $data = (object)$data;
        $oldid = $data->id;

        $data->course = $this->get_courseid();
        // Core's question bank restore maps the category when it was part of the backup; otherwise none is linked.
        $data->questioncategory = (int)$this->get_mappingid('question_category', $data->questioncategory ?? 0, 0);
        foreach (['hud_win_grant_item', 'hud_retry_cost_item', 'hud_hint_item', 'hud_help_item'] as $field) {
            $data->$field = $this->resolve_hud_item((int)($data->$field ?? 0));
        }
        $data->timecreated = $this->apply_date_offset($data->timecreated);
        $data->timemodified = $this->apply_date_offset($data->timemodified);

        $newitemid = $DB->insert_record('playerpile', $data);
        $this->apply_activity_instance($newitemid);
        $this->set_mapping('playerpile', $oldid, $newitemid);
    }

    /**
     * Restores one attempt, attached to the new instance and the mapped student.
     *
     * @param array|object $data XML data for this element.
     * @return void
     */
    protected function process_playerpile_attempt(array|object $data): void {
        global $DB;

        $data = (object)$data;
        $oldid = $data->id;
        $data->playerpileid = $this->get_new_parentid('playerpile');
        $data->userid = $this->get_mappingid('user', $data->userid);
        if (!$data->userid) {
            return;
        }
        $data->timestarted = $this->apply_date_offset($data->timestarted);
        $data->timefinished = $data->timefinished ? $this->apply_date_offset($data->timefinished) : 0;
        $data->timecreated = $this->apply_date_offset($data->timecreated);
        $data->timemodified = $this->apply_date_offset($data->timemodified);
        $newitemid = $DB->insert_record('playerpile_attempts', $data);
        $this->set_mapping('playerpile_attempt', $oldid, $newitemid);
    }

    /**
     * Restores a question of the activity's own bank.
     *
     * @param array|object $data XML data for this element.
     * @return void
     */
    protected function process_playerpile_bankquestion(array|object $data): void {
        global $DB;

        $data = (object)$data;
        $oldid = $data->id;
        $data->playerpileid = $this->get_new_parentid('playerpile');
        $data->timecreated = $this->apply_date_offset($data->timecreated);
        $data->timemodified = $this->apply_date_offset($data->timemodified);
        // Who added it is content metadata, kept as 0 when that user is not part of the restore.
        $data->addedby = (int)$this->get_mappingid('user', $data->addedby, 0);
        $data->sourceid = $this->resolve_bank_entry($data->sourceid ?? null, (int)$data->playerpileid);
        $newitemid = $DB->insert_record('playerpile_questions', $data);
        // The fourth argument records the old context, which add_related_files() needs to find the question's files.
        $this->set_mapping('playerpile_bankquestion', $oldid, $newitemid, true);
    }

    /**
     * The question bank entry an imported question points at, in the restored activity.
     *
     * Core's question restore maps the entries it creates or finds (a restore into another course). A duplicate in the
     * same course maps none, but the old entry is still right when it sits in the category the activity is bound to.
     * Anything else belongs to another course or site, and the question is detached from the bank.
     *
     * @param int|string|null $oldentryid Entry id stored in the backup.
     * @param int $playerpileid The restored activity.
     * @return int|null
     */
    private function resolve_bank_entry(int|string|null $oldentryid, int $playerpileid): ?int {
        global $DB;

        if (empty($oldentryid)) {
            return null;
        }
        $mapped = $this->get_mappingid('question_bank_entry', $oldentryid);
        if ($mapped) {
            return (int)$mapped;
        }
        $category = (int)$DB->get_field('playerpile', 'questioncategory', ['id' => $playerpileid]);
        $inplace = $category > 0 && $DB->record_exists(
            'question_bank_entries',
            ['id' => $oldentryid, 'questioncategoryid' => $category]
        );
        return $inplace ? (int)$oldentryid : null;
    }

    /**
     * Restores an answer of a restored bank question.
     *
     * @param array|object $data XML data for this element.
     * @return void
     */
    protected function process_playerpile_bankanswer(array|object $data): void {
        global $DB;

        $data = (object)$data;
        $oldid = $data->id;
        $data->questionid = $this->get_new_parentid('playerpile_bankquestion');
        $newitemid = $DB->insert_record('playerpile_question_answers', $data);
        $this->set_mapping('playerpile_bankanswer', $oldid, $newitemid, true);
    }

    /**
     * Restores a question drawn in a restored attempt, pointing at the restored question and answer.
     *
     * @param array|object $data XML data for this element.
     * @return void
     */
    protected function process_playerpile_drawnquestion(array|object $data): void {
        global $DB;

        $data = (object)$data;
        $oldid = $data->id;
        $data->attemptid = $this->get_new_parentid('playerpile_attempt');
        $data->questionid = $this->get_mappingid('playerpile_bankquestion', $data->questionid);
        if (!$data->attemptid || !$data->questionid) {
            return;
        }
        $data->answerid = $data->answerid ? $this->get_mappingid('playerpile_bankanswer', $data->answerid) ?: null : null;
        $data->timeanswered = $data->timeanswered ? $this->apply_date_offset($data->timeanswered) : 0;
        $data->timecreated = $this->apply_date_offset($data->timecreated);
        $data->timemodified = $this->apply_date_offset($data->timemodified);
        $newitemid = $DB->insert_record('playerpile_attempt_questions', $data);
        $this->set_mapping('playerpile_drawnquestion', $oldid, $newitemid);
    }

    /**
     * Restores an information card.
     *
     * @param array|object $data XML data for this element.
     * @return void
     */
    protected function process_playerpile_card(array|object $data): void {
        global $DB;

        $data = (object)$data;
        $oldid = $data->id;
        $data->playerpileid = $this->get_new_parentid('playerpile');
        $data->addedby = (int)$this->get_mappingid('user', $data->addedby, 0);
        $data->timecreated = $this->apply_date_offset($data->timecreated);
        $data->timemodified = $this->apply_date_offset($data->timemodified);
        $newitemid = $DB->insert_record('playerpile_cards', $data);
        $this->set_mapping('playerpile_card', $oldid, $newitemid, true);
    }

    /**
     * Restores a card opened in a restored attempt, pointing at the restored card.
     *
     * @param array|object $data XML data for this element.
     * @return void
     */
    protected function process_playerpile_openedcard(array|object $data): void {
        global $DB;

        $data = (object)$data;
        $data->attemptid = $this->get_new_parentid('playerpile_attempt');
        $data->cardid = $this->get_mappingid('playerpile_card', $data->cardid);
        if (!$data->attemptid || !$data->cardid) {
            return;
        }
        $data->timeviewed = $this->apply_date_offset($data->timeviewed);
        $data->timecreated = $this->apply_date_offset($data->timecreated);
        $data->timemodified = $this->apply_date_offset($data->timemodified);
        $DB->insert_record('playerpile_attempt_cards', $data);
    }

    /**
     * Restores a PlayerHUD spend of a restored student, pointing at the restored attempt and question.
     *
     * A spend tied to an attempt or a question that was not restored is skipped: a help bought would otherwise be
     * read by the replay of no attempt. The item id is resolved like the activity's settings, and stays as it was when
     * no item applies, since it only records what was spent.
     *
     * @param array|object $data XML data for this element.
     * @return void
     */
    protected function process_playerpile_hudspend(array|object $data): void {
        global $DB;

        $data = (object)$data;
        $data->playerpileid = $this->get_new_parentid('playerpile');
        $data->userid = $this->get_mappingid('user', $data->userid);
        if (!$data->userid) {
            return;
        }
        if (!empty($data->attemptid)) {
            $data->attemptid = $this->get_mappingid('playerpile_attempt', $data->attemptid);
            if (!$data->attemptid) {
                return;
            }
        } else {
            $data->attemptid = null;
        }
        if (!empty($data->attemptquestionid)) {
            $data->attemptquestionid = $this->get_mappingid('playerpile_drawnquestion', $data->attemptquestionid);
            if (!$data->attemptquestionid) {
                return;
            }
        } else {
            $data->attemptquestionid = null;
        }
        $data->itemid = $this->resolve_hud_item((int)$data->itemid) ?: (int)$data->itemid;
        $data->timecreated = $this->apply_date_offset($data->timecreated);
        $DB->insert_record('playerpile_hud_spends', $data);
    }

    /**
     * The PlayerHUD item a restored activity should point at, or 0 when none applies.
     *
     * In order: (1) the playerhud_item mapping, when the PlayerHUD block came in the same restore (block_playerhud's
     * restore task runs before the activities'); (2) the same id, when it belongs to the destination course's own
     * block ("Duplicate", which never restores the block); (3) otherwise 0, since item ids are one site-wide sequence
     * and the id would point at another course's item. Same rule as mod_playerpuzzle.
     *
     * @param int $oldid Backed-up item id, 0 when not set.
     * @return int
     */
    private function resolve_hud_item(int $oldid): int {
        if ($oldid <= 0) {
            return 0;
        }
        $mapped = $this->get_mappingid('playerhud_item', $oldid);
        if ($mapped) {
            return (int)$mapped;
        }
        if (!\mod_playerpile\local\hud_service::is_installed()) {
            return 0;
        }
        $blockinstanceid = \mod_playerpile\local\hud_service::get_block_instance_id($this->get_courseid());
        if ($blockinstanceid === null) {
            return 0;
        }
        return \block_playerhud\local\external_items::belongs_to_instance($oldid, $blockinstanceid) ? $oldid : 0;
    }

    #[\Override]
    protected function after_execute(): void {
        $this->add_related_files('mod_playerpile', 'intro', null);
        $this->add_related_files('mod_playerpile', 'questiontext', 'playerpile_bankquestion');
        $this->add_related_files('mod_playerpile', 'answertext', 'playerpile_bankanswer');
        $this->add_related_files('mod_playerpile', 'card', 'playerpile_card');
    }
}
