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
 * Upgrade steps for mod_playerpile.
 *
 * @package    mod_playerpile
 * @copyright  2026 Jean Lúcio
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

/**
 * Execute mod_playerpile upgrade from the given old version.
 *
 * @param int $oldversion The version we are upgrading from.
 * @return bool
 */
function xmldb_playerpile_upgrade(int $oldversion): bool {
    global $DB;
    $dbman = $DB->get_manager();

    if ($oldversion < 2026120109) {
        // PlayerHUD integration (SCOPE section 4.13): the item and quantity of each resource, item 0 = off.
        $table = new xmldb_table('playerpile');
        $fields = [
            ['hud_win_grant_item', 0],
            ['hud_win_grant_qty', 1],
            ['hud_retry_cost_item', 0],
            ['hud_retry_cost_qty', 1],
            ['hud_hint_item', 0],
            ['hud_hint_qty', 1],
            ['hud_help_item', 0],
            ['hud_help_qty', 1],
        ];
        $previous = 'questioncategory';
        foreach ($fields as [$name, $default]) {
            $field = new xmldb_field($name, XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, $default, $previous);
            if (!$dbman->field_exists($table, $field)) {
                $dbman->add_field($table, $field);
            }
            $previous = $name;
        }

        $table = new xmldb_table('playerpile_hud_spends');
        $table->add_field('id', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, XMLDB_SEQUENCE);
        $table->add_field('playerpileid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL);
        $table->add_field('userid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL);
        $table->add_field('purpose', XMLDB_TYPE_CHAR, '10', null, XMLDB_NOTNULL);
        $table->add_field('attemptid', XMLDB_TYPE_INTEGER, '10');
        $table->add_field('booster', XMLDB_TYPE_CHAR, '20');
        $table->add_field('attemptquestionid', XMLDB_TYPE_INTEGER, '10');
        $table->add_field('eventoffset', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
        $table->add_field('itemid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL);
        $table->add_field('qty', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL);
        $table->add_field('timecreated', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
        $table->add_key('primary', XMLDB_KEY_PRIMARY, ['id']);
        $table->add_key('playerpileid', XMLDB_KEY_FOREIGN, ['playerpileid'], 'playerpile', ['id']);
        $table->add_key('userid', XMLDB_KEY_FOREIGN, ['userid'], 'user', ['id']);
        $table->add_key('attemptid', XMLDB_KEY_FOREIGN, ['attemptid'], 'playerpile_attempts', ['id']);
        $table->add_key('attemptquestionid', XMLDB_KEY_FOREIGN, ['attemptquestionid'], 'playerpile_attempt_questions', ['id']);
        if (!$dbman->table_exists($table)) {
            $dbman->create_table($table);
        }

        upgrade_mod_savepoint(true, 2026120109, 'playerpile');
    }

    return true;
}
