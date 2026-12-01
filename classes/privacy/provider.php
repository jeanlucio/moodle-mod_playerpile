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
 * Privacy Subsystem implementation for mod_playerpile.
 *
 * @package    mod_playerpile
 * @copyright  2026 Jean Lúcio
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace mod_playerpile\privacy;

use core_privacy\local\metadata\collection;
use core_privacy\local\request\approved_contextlist;
use core_privacy\local\request\approved_userlist;
use core_privacy\local\request\contextlist;
use core_privacy\local\request\helper;
use core_privacy\local\request\transform;
use core_privacy\local\request\userlist;
use core_privacy\local\request\writer;
use mod_playerpile\local\intro_service;

/**
 * Declares, exports and deletes the students' attempts, the questions drawn in them and the PlayerHUD items they spent;
 * anonymises who added a question; exports the "seen the rules" preference.
 *
 * The items a student holds and earns (the prize of a phase won included) live in block_playerhud, which declares that
 * personal data itself.
 */
class provider implements
    \core_privacy\local\metadata\provider,
    \core_privacy\local\request\core_userlist_provider,
    \core_privacy\local\request\plugin\provider,
    \core_privacy\local\request\user_preference_provider {
    /** @var string[] Columns of playerpile_attempts declared, each with a privacy:metadata:attempts:<column> string. */
    public const ATTEMPT_FIELDS = ['playerpileid', 'userid', 'attemptlevel', 'attemptphase', 'seed', 'engineversion',
        'questiontrios', 'booktrios', 'freeboosters', 'secondchance', 'hints', 'status', 'eventlog', 'eventoffset',
        'boostersused', 'questionscorrect', 'questionstotal', 'timestarted', 'timefinished', 'timecreated', 'timemodified'];

    /** @var string[] Columns of playerpile_attempt_questions declared, each with a privacy:metadata:drawn:<column> string. */
    public const DRAWN_FIELDS = ['attemptid', 'questionid', 'purpose', 'booster', 'eventoffset', 'answerid', 'correct',
        'timeanswered', 'timecreated', 'timemodified'];

    /** @var string[] Columns of playerpile_attempt_cards declared, each with a privacy:metadata:opened:<column> string. */
    public const OPENED_FIELDS = ['attemptid', 'cardid', 'eventoffset', 'timeviewed', 'timecreated', 'timemodified'];

    /** @var string[] Columns of playerpile_hud_spends declared, each with a privacy:metadata:spends:<column> string. */
    public const SPEND_FIELDS = ['playerpileid', 'userid', 'purpose', 'attemptid', 'booster', 'attemptquestionid',
        'eventoffset', 'itemid', 'qty', 'timecreated'];

    #[\Override]
    public static function get_metadata(collection $collection): collection {
        $fields = [];
        foreach (self::ATTEMPT_FIELDS as $field) {
            $fields[$field] = "privacy:metadata:attempts:{$field}";
        }
        $collection->add_database_table('playerpile_attempts', $fields, 'privacy:metadata:attempts');
        $fields = [];
        foreach (self::DRAWN_FIELDS as $field) {
            $fields[$field] = "privacy:metadata:drawn:{$field}";
        }
        $collection->add_database_table('playerpile_attempt_questions', $fields, 'privacy:metadata:drawn');
        $fields = [];
        foreach (self::OPENED_FIELDS as $field) {
            $fields[$field] = "privacy:metadata:opened:{$field}";
        }
        $collection->add_database_table('playerpile_attempt_cards', $fields, 'privacy:metadata:opened');
        $fields = [];
        foreach (self::SPEND_FIELDS as $field) {
            $fields[$field] = "privacy:metadata:spends:{$field}";
        }
        $collection->add_database_table('playerpile_hud_spends', $fields, 'privacy:metadata:spends');
        // Of a card, only who added it identifies a person; the rest is the activity's content.
        $collection->add_database_table('playerpile_cards', [
            'addedby' => 'privacy:metadata:cards:addedby',
            'title' => 'privacy:metadata:cards:title',
            'timecreated' => 'privacy:metadata:cards:timecreated',
        ], 'privacy:metadata:cards');
        // Of a question, only who added it identifies a person; the rest is the activity's content.
        $collection->add_database_table('playerpile_questions', [
            'addedby' => 'privacy:metadata:questions:addedby',
            'questiontext' => 'privacy:metadata:questions:questiontext',
            'timecreated' => 'privacy:metadata:questions:timecreated',
        ], 'privacy:metadata:questions');
        $collection->add_user_preference(intro_service::PREFERENCE, 'privacy:metadata:preference:introseen');
        return $collection;
    }

    #[\Override]
    public static function export_user_preferences(int $userid): void {
        if (intro_service::has_seen($userid)) {
            writer::export_user_preference(
                'mod_playerpile',
                intro_service::PREFERENCE,
                transform::yesno(true),
                get_string('privacy:metadata:preference:introseen', 'mod_playerpile')
            );
        }
    }

    #[\Override]
    public static function get_contexts_for_userid(int $userid): contextlist {
        $sql = "SELECT ctx.id
                  FROM {context} ctx
                  JOIN {course_modules} cm ON cm.id = ctx.instanceid AND ctx.contextlevel = :contextlevel
                  JOIN {modules} m ON m.id = cm.module AND m.name = :modname
                  JOIN {playerpile_attempts} a ON a.playerpileid = cm.instance
                 WHERE a.userid = :userid";
        $params = ['contextlevel' => CONTEXT_MODULE, 'modname' => 'playerpile', 'userid' => $userid];
        $contextlist = new contextlist();
        $contextlist->add_from_sql($sql, $params);
        $contextlist->add_from_sql(str_replace('{playerpile_attempts} a', '{playerpile_hud_spends} a', $sql), $params);
        foreach (['playerpile_questions', 'playerpile_cards'] as $table) {
            $contextlist->add_from_sql(str_replace(
                ['{playerpile_attempts} a ON a.playerpileid', 'a.userid'],
                ["{{$table}} q ON q.playerpileid", 'q.addedby'],
                $sql
            ), $params);
        }
        return $contextlist;
    }

    #[\Override]
    public static function get_users_in_context(userlist $userlist): void {
        $context = $userlist->get_context();
        if (!$context instanceof \context_module) {
            return;
        }
        $sql = "SELECT a.userid
                  FROM {course_modules} cm
                  JOIN {modules} m ON m.id = cm.module AND m.name = :modname
                  JOIN {playerpile_attempts} a ON a.playerpileid = cm.instance
                 WHERE cm.id = :cmid";
        $params = ['modname' => 'playerpile', 'cmid' => $context->instanceid];
        $userlist->add_from_sql('userid', $sql, $params);
        $userlist->add_from_sql('userid', str_replace('{playerpile_attempts} a', '{playerpile_hud_spends} a', $sql), $params);
        foreach (['playerpile_questions', 'playerpile_cards'] as $table) {
            $userlist->add_from_sql('addedby', str_replace(
                ['a.userid', '{playerpile_attempts} a ON a.playerpileid'],
                ['q.addedby', "{{$table}} q ON q.playerpileid"],
                $sql
            ), $params);
        }
    }

    #[\Override]
    public static function export_user_data(approved_contextlist $contextlist): void {
        global $DB;
        $user = $contextlist->get_user();
        foreach ($contextlist->get_contexts() as $context) {
            $instanceid = self::instance_id($context);
            if ($instanceid === null) {
                continue;
            }
            $attempts = $DB->get_records('playerpile_attempts', ['playerpileid' => $instanceid, 'userid' => $user->id], 'id');
            $authored = $DB->get_records(
                'playerpile_questions',
                ['playerpileid' => $instanceid, 'addedby' => $user->id],
                'id',
                'id, questiontext, timecreated'
            );
            $cards = $DB->get_records(
                'playerpile_cards',
                ['playerpileid' => $instanceid, 'addedby' => $user->id],
                'id',
                'id, title, timecreated'
            );
            $spends = $DB->get_records('playerpile_hud_spends', ['playerpileid' => $instanceid, 'userid' => $user->id], 'id');
            if (!$attempts && !$authored && !$cards && !$spends) {
                continue;
            }
            $drawn = [];
            $openedcards = [];
            if ($attempts) {
                [$insql, $params] = $DB->get_in_or_equal(array_keys($attempts));
                foreach ($DB->get_records_select('playerpile_attempt_cards', "attemptid {$insql}", $params, 'id') as $o) {
                    $openedcards[$o->attemptid][] = [
                        'card' => (int)$o->cardid,
                        'timeviewed' => transform::datetime($o->timeviewed),
                    ];
                }
            }
            if ($attempts) {
                [$insql, $params] = $DB->get_in_or_equal(array_keys($attempts));
                $rows = $DB->get_records_select('playerpile_attempt_questions', "attemptid {$insql}", $params, 'id');
                [$texts, $answers] = self::question_texts($instanceid, $rows, $context);
                foreach ($rows as $d) {
                    $drawn[$d->attemptid][] = [
                        'question' => $texts[$d->questionid] ?? '-',
                        'purpose' => $d->purpose,
                        'booster' => $d->booster,
                        'answer' => $d->answerid ? ($answers[$d->answerid] ?? '-') : '-',
                        'correct' => $d->correct === null ? '-' : transform::yesno($d->correct),
                        'timeanswered' => $d->timeanswered ? transform::datetime($d->timeanswered) : '-',
                    ];
                }
            }
            $data = helper::get_context_data($context, $user);
            helper::export_context_files($context, $user);
            $data->attempts = array_values(array_map(fn(\stdClass $a): array => [
                'level' => (int)$a->attemptlevel,
                'phase' => (int)$a->attemptphase,
                'status' => $a->status,
                'boostersused' => (int)$a->boostersused,
                'questionscorrect' => (int)$a->questionscorrect,
                'questionstotal' => (int)$a->questionstotal,
                'eventlog' => $a->eventlog,
                'questions' => $drawn[$a->id] ?? [],
                'cardsopened' => $openedcards[$a->id] ?? [],
                'timestarted' => transform::datetime($a->timestarted),
                'timefinished' => $a->timefinished ? transform::datetime($a->timefinished) : '-',
            ], $attempts));
            $data->hudspends = array_values(array_map(fn(\stdClass $p): array => [
                'purpose' => $p->purpose,
                'booster' => (string)$p->booster,
                'item' => (int)$p->itemid,
                'qty' => (int)$p->qty,
                'timecreated' => transform::datetime($p->timecreated),
            ], $spends));
            $data->questionsadded = array_values(array_map(fn(\stdClass $q): array => [
                'questiontext' => format_string($q->questiontext, true, ['context' => $context]),
                'timecreated' => transform::datetime($q->timecreated),
            ], $authored));
            $data->cardsadded = array_values(array_map(fn(\stdClass $c): array => [
                'title' => format_string($c->title, true, ['context' => $context]),
                'timecreated' => transform::datetime($c->timecreated),
            ], $cards));
            writer::with_context($context)->export_data([], $data);
        }
    }

    #[\Override]
    public static function delete_data_for_all_users_in_context(\context $context): void {
        global $DB;
        $instanceid = self::instance_id($context);
        if ($instanceid !== null) {
            self::delete_attempts('playerpileid = :ppid', ['ppid' => $instanceid]);
            $DB->set_field('playerpile_questions', 'addedby', 0, ['playerpileid' => $instanceid]);
            $DB->set_field('playerpile_cards', 'addedby', 0, ['playerpileid' => $instanceid]);
        }
    }

    #[\Override]
    public static function delete_data_for_user(approved_contextlist $contextlist): void {
        global $DB;
        $userid = $contextlist->get_user()->id;
        foreach ($contextlist->get_contexts() as $context) {
            $instanceid = self::instance_id($context);
            if ($instanceid !== null) {
                self::delete_attempts('playerpileid = :ppid AND userid = :userid', ['ppid' => $instanceid, 'userid' => $userid]);
                $DB->set_field('playerpile_questions', 'addedby', 0, ['playerpileid' => $instanceid, 'addedby' => $userid]);
                $DB->set_field('playerpile_cards', 'addedby', 0, ['playerpileid' => $instanceid, 'addedby' => $userid]);
            }
        }
    }

    #[\Override]
    public static function delete_data_for_users(approved_userlist $userlist): void {
        global $DB;
        $instanceid = self::instance_id($userlist->get_context());
        $userids = $userlist->get_userids();
        if ($instanceid === null || !$userids) {
            return;
        }
        [$insql, $params] = $DB->get_in_or_equal($userids, SQL_PARAMS_NAMED);
        $params['playerpileid'] = $instanceid;
        self::delete_attempts("playerpileid = :playerpileid AND userid {$insql}", $params);
        foreach (['playerpile_questions', 'playerpile_cards'] as $table) {
            $DB->set_field_select($table, 'addedby', 0, "playerpileid = :playerpileid AND addedby {$insql}", $params);
        }
    }

    /**
     * The text of the questions drawn and of the answers chosen, read in two queries and only within the activity.
     *
     * @param int $instanceid Activity.
     * @param \stdClass[] $rows Drawn questions (playerpile_attempt_questions).
     * @param \context $context Module context, for formatting.
     * @return array [question id => text, answer id => text], as plain text.
     */
    private static function question_texts(int $instanceid, array $rows, \context $context): array {
        global $DB;
        $plain = fn(string $text, int $format): string => trim(html_to_text(
            format_text($text, $format, ['context' => $context]),
            0,
            false
        ));
        $texts = [];
        $answers = [];
        $questionids = array_unique(array_map(fn(\stdClass $r): int => (int)$r->questionid, $rows));
        if ($questionids) {
            [$insql, $params] = $DB->get_in_or_equal($questionids, SQL_PARAMS_NAMED);
            $params['ppid'] = $instanceid;
            $questions = $DB->get_records_select(
                'playerpile_questions',
                "playerpileid = :ppid AND id {$insql}",
                $params,
                '',
                'id, questiontext, questiontextformat'
            );
            foreach ($questions as $q) {
                $texts[$q->id] = $plain($q->questiontext, (int)$q->questiontextformat);
            }
            if ($questions) {
                [$insql, $params] = $DB->get_in_or_equal(array_keys($questions), SQL_PARAMS_NAMED);
                $records = $DB->get_records_select(
                    'playerpile_question_answers',
                    "questionid {$insql}",
                    $params,
                    '',
                    'id, answertext, answerformat'
                );
                foreach ($records as $a) {
                    $answers[$a->id] = $plain($a->answertext, (int)$a->answerformat);
                }
            }
        }
        return [$texts, $answers];
    }

    /**
     * Deletes attempts, the questions drawn and cards opened in them, and the PlayerHUD spends of the same students.
     *
     * @param string $where Condition on playerpileid and userid, columns of both playerpile_attempts and
     *     playerpile_hud_spends.
     * @param array $params Its parameters.
     * @return void
     */
    private static function delete_attempts(string $where, array $params): void {
        global $DB;
        foreach (['playerpile_attempt_questions', 'playerpile_attempt_cards'] as $table) {
            $DB->delete_records_select($table, "attemptid IN (SELECT id FROM {playerpile_attempts} WHERE {$where})", $params);
        }
        $DB->delete_records_select('playerpile_hud_spends', $where, $params);
        $DB->delete_records_select('playerpile_attempts', $where, $params);
    }

    /**
     * The PlayerPile instance of a module context.
     *
     * @param \context $context The context.
     * @return int|null Null when the context is not a PlayerPile module.
     */
    private static function instance_id(\context $context): ?int {
        if (!$context instanceof \context_module) {
            return null;
        }
        $cm = get_coursemodule_from_id('playerpile', $context->instanceid);
        return $cm ? (int)$cm->instance : null;
    }
}
