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
 * Backup structure step for mod_playerpile.
 *
 * @package    mod_playerpile
 * @copyright  2026 Jean Lúcio
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

/**
 * Defines the XML tree structure for a playerpile backup.
 */
class backup_playerpile_activity_structure_step extends backup_activity_structure_step {
    #[\Override]
    protected function define_structure(): backup_nested_element {
        // Mirrors every column of the playerpile table except course, which is set on restore.
        $playerpile = new backup_nested_element('playerpile', ['id'], [
            'name',
            'intro',
            'introformat',
            'startlevel',
            'endlevel',
            'questiontrios',
            'booktrios',
            'freeboosters',
            'secondchance',
            'hints',
            'questionhints',
            'maxattempts',
            'considererrors',
            'grade',
            'gradepass',
            'completionphases',
            'questioncategory',
            'hud_win_grant_item',
            'hud_win_grant_qty',
            'hud_retry_cost_item',
            'hud_retry_cost_qty',
            'hud_hint_item',
            'hud_hint_qty',
            'hud_help_item',
            'hud_help_qty',
            'timecreated',
            'timemodified',
        ]);

        // Every column of playerpile_attempts except id and playerpileid, which come from the tree.
        $attempts = new backup_nested_element('attempts');
        $attempt = new backup_nested_element('attempt', ['id'], [
            'userid',
            'attemptlevel',
            'attemptphase',
            'seed',
            'engineversion',
            'questiontrios',
            'booktrios',
            'freeboosters',
            'secondchance',
            'hints',
            'status',
            'eventlog',
            'eventoffset',
            'boostersused',
            'questionscorrect',
            'questionstotal',
            'timestarted',
            'timefinished',
            'timecreated',
            'timemodified',
        ]);
        // The activity's own question bank, always backed up (it is content, not user data). Named bankquestion and
        // bankanswer, like mod_playerpuzzle, to keep them apart from an attempt's drawn questions below.
        $bankquestions = new backup_nested_element('bankquestions');
        $bankquestion = new backup_nested_element('bankquestion', ['id'], [
            'qtype',
            'questiontext',
            'questiontextformat',
            'generalfeedback',
            'hint',
            'source',
            'sourceid',
            'approved',
            'phase',
            'questionlevel',
            'timecreated',
            'timemodified',
            'addedby',
        ]);
        $bankanswers = new backup_nested_element('bankanswers');
        $bankanswer = new backup_nested_element('bankanswer', ['id'], [
            'answertext',
            'answerformat',
            'iscorrect',
            'sortorder',
        ]);
        // Every column of playerpile_attempt_questions except id and attemptid.
        $drawns = new backup_nested_element('drawnquestions');
        $drawn = new backup_nested_element('drawnquestion', ['id'], [
            'questionid',
            'purpose',
            'booster',
            'eventoffset',
            'answerid',
            'correct',
            'timeanswered',
            'timecreated',
            'timemodified',
        ]);

        // The information cards, content like the bank.
        $cards = new backup_nested_element('cards');
        $card = new backup_nested_element('card', ['id'], [
            'title',
            'content',
            'contentformat',
            'cardlevel',
            'cardphase',
            'sortorder',
            'addedby',
            'timecreated',
            'timemodified',
        ]);
        // Every column of playerpile_attempt_cards except id and attemptid.
        $openeds = new backup_nested_element('openedcards');
        $opened = new backup_nested_element('openedcard', ['id'], [
            'cardid',
            'eventoffset',
            'timeviewed',
            'timecreated',
            'timemodified',
        ]);

        // Every column of playerpile_hud_spends except id and playerpileid. Under the root, after the attempts, since a
        // defeat bought belongs to no attempt. The item ids are not annotated: block_playerhud's own restore registers
        // the playerhud_item mapping the restore step reads.
        $spends = new backup_nested_element('hudspends');
        $spend = new backup_nested_element('hudspend', ['id'], [
            'userid',
            'purpose',
            'attemptid',
            'booster',
            'attemptquestionid',
            'eventoffset',
            'itemid',
            'qty',
            'timecreated',
        ]);

        // The bank and the cards come before the attempts, so their mappings exist when an attempt's rows are restored.
        $playerpile->add_child($cards);
        $cards->add_child($card);
        $playerpile->add_child($bankquestions);
        $bankquestions->add_child($bankquestion);
        $bankquestion->add_child($bankanswers);
        $bankanswers->add_child($bankanswer);
        $playerpile->add_child($attempts);
        $attempts->add_child($attempt);
        $attempt->add_child($drawns);
        $drawns->add_child($drawn);
        $attempt->add_child($openeds);
        $openeds->add_child($opened);
        $playerpile->add_child($spends);
        $spends->add_child($spend);

        $playerpile->set_source_table('playerpile', ['id' => backup::VAR_ACTIVITYID]);
        $bankquestion->set_source_table('playerpile_questions', ['playerpileid' => backup::VAR_ACTIVITYID], 'id ASC');
        $bankanswer->set_source_table('playerpile_question_answers', ['questionid' => backup::VAR_PARENTID], 'id ASC');
        $card->set_source_table('playerpile_cards', ['playerpileid' => backup::VAR_ACTIVITYID], 'id ASC');
        if ($this->get_setting_value('userinfo')) {
            $attempt->set_source_table('playerpile_attempts', ['playerpileid' => backup::VAR_PARENTID], 'id ASC');
            $drawn->set_source_table('playerpile_attempt_questions', ['attemptid' => backup::VAR_PARENTID], 'id ASC');
            $opened->set_source_table('playerpile_attempt_cards', ['attemptid' => backup::VAR_PARENTID], 'id ASC');
            $spend->set_source_table('playerpile_hud_spends', ['playerpileid' => backup::VAR_PARENTID], 'id ASC');
        }
        $attempt->annotate_ids('user', 'userid');
        $spend->annotate_ids('user', 'userid');
        $bankquestion->annotate_ids('user', 'addedby');
        $card->annotate_ids('user', 'addedby');
        $playerpile->annotate_files('mod_playerpile', 'intro', null);
        $bankquestion->annotate_files('mod_playerpile', 'questiontext', 'id');
        $bankanswer->annotate_files('mod_playerpile', 'answertext', 'id');
        $card->annotate_files('mod_playerpile', 'card', 'id');

        return $this->prepare_activity_structure($playerpile);
    }
}
