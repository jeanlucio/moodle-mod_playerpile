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

/**
 * Declares, exports and deletes the students' attempts.
 */
class provider implements
    \core_privacy\local\metadata\provider,
    \core_privacy\local\request\core_userlist_provider,
    \core_privacy\local\request\plugin\provider {
    /** @var string[] Columns of playerpile_attempts declared, each with a privacy:metadata:attempts:<column> string. */
    public const ATTEMPT_FIELDS = ['playerpileid', 'userid', 'attemptlevel', 'attemptphase', 'seed', 'engineversion',
        'questiontrios', 'booktrios', 'freeboosters', 'secondchance', 'hints', 'status', 'eventlog', 'eventoffset',
        'boostersused', 'questionscorrect', 'questionstotal', 'timestarted', 'timefinished', 'timecreated', 'timemodified'];

    #[\Override]
    public static function get_metadata(collection $collection): collection {
        $fields = [];
        foreach (self::ATTEMPT_FIELDS as $field) {
            $fields[$field] = "privacy:metadata:attempts:{$field}";
        }
        $collection->add_database_table('playerpile_attempts', $fields, 'privacy:metadata:attempts');
        return $collection;
    }

    #[\Override]
    public static function get_contexts_for_userid(int $userid): contextlist {
        $sql = "SELECT ctx.id
                  FROM {context} ctx
                  JOIN {course_modules} cm ON cm.id = ctx.instanceid AND ctx.contextlevel = :contextlevel
                  JOIN {modules} m ON m.id = cm.module AND m.name = :modname
                  JOIN {playerpile_attempts} a ON a.playerpileid = cm.instance
                 WHERE a.userid = :userid";
        $contextlist = new contextlist();
        $contextlist->add_from_sql($sql, [
            'contextlevel' => CONTEXT_MODULE,
            'modname' => 'playerpile',
            'userid' => $userid,
        ]);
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
        $userlist->add_from_sql('userid', $sql, ['modname' => 'playerpile', 'cmid' => $context->instanceid]);
    }

    #[\Override]
    public static function export_user_data(approved_contextlist $contextlist): void {
        global $DB;
        $userid = $contextlist->get_user()->id;
        foreach ($contextlist->get_contexts() as $context) {
            $instanceid = self::instance_id($context);
            if ($instanceid === null) {
                continue;
            }
            $attempts = $DB->get_records('playerpile_attempts', ['playerpileid' => $instanceid, 'userid' => $userid], 'id');
            if (!$attempts) {
                continue;
            }
            $data = helper::get_context_data($context, $contextlist->get_user());
            helper::export_context_files($context, $contextlist->get_user());
            $data->attempts = array_values(array_map(fn(\stdClass $a): array => [
                'level' => (int)$a->attemptlevel,
                'phase' => (int)$a->attemptphase,
                'status' => $a->status,
                'boostersused' => (int)$a->boostersused,
                'questionscorrect' => (int)$a->questionscorrect,
                'questionstotal' => (int)$a->questionstotal,
                'eventlog' => $a->eventlog,
                'timestarted' => transform::datetime($a->timestarted),
                'timefinished' => $a->timefinished ? transform::datetime($a->timefinished) : '-',
            ], $attempts));
            writer::with_context($context)->export_data([], $data);
        }
    }

    #[\Override]
    public static function delete_data_for_all_users_in_context(\context $context): void {
        global $DB;
        $instanceid = self::instance_id($context);
        if ($instanceid !== null) {
            $DB->delete_records('playerpile_attempts', ['playerpileid' => $instanceid]);
        }
    }

    #[\Override]
    public static function delete_data_for_user(approved_contextlist $contextlist): void {
        global $DB;
        $userid = $contextlist->get_user()->id;
        foreach ($contextlist->get_contexts() as $context) {
            $instanceid = self::instance_id($context);
            if ($instanceid !== null) {
                $DB->delete_records('playerpile_attempts', ['playerpileid' => $instanceid, 'userid' => $userid]);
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
        $DB->delete_records_select('playerpile_attempts', "playerpileid = :playerpileid AND userid {$insql}", $params);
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
