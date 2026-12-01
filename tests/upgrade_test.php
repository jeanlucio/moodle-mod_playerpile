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

namespace mod_playerpile;

/**
 * Tests for the upgrade steps of mod_playerpile.
 *
 * @package    mod_playerpile
 * @category   test
 * @copyright  2026 Jean Lúcio
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     ::xmldb_playerpile_upgrade
 */
final class upgrade_test extends \advanced_testcase {
    /**
     * A site on the version before the PlayerHUD integration gets its columns, with their defaults for the activities
     * already there, and its table, through the real upgrade function.
     *
     * @return void
     */
    public function test_playerhud_step(): void {
        global $CFG, $DB;
        require_once($CFG->libdir . '/upgradelib.php');
        require_once($CFG->dirroot . '/mod/playerpile/db/upgrade.php');
        $this->resetAfterTest();
        $course = $this->getDataGenerator()->create_course();
        $instance = $this->getDataGenerator()->create_module('playerpile', ['course' => $course->id]);
        $dbman = $DB->get_manager();
        $fields = ['hud_win_grant_item', 'hud_win_grant_qty', 'hud_retry_cost_item', 'hud_retry_cost_qty', 'hud_hint_item',
            'hud_hint_qty', 'hud_help_item', 'hud_help_qty'];
        // The schema of version 2026120108.
        $dbman->drop_table(new \xmldb_table('playerpile_hud_spends'));
        $table = new \xmldb_table('playerpile');
        foreach ($fields as $name) {
            $dbman->drop_field($table, new \xmldb_field($name));
        }
        set_config('version', 2026120108, 'mod_playerpile');

        $this->assertTrue(xmldb_playerpile_upgrade(2026120108));

        $this->assertTrue($dbman->table_exists('playerpile_hud_spends'));
        $row = $DB->get_record('playerpile', ['id' => $instance->id], implode(', ', $fields), MUST_EXIST);
        $this->assertEquals([0, 1, 0, 1, 0, 1, 0, 1], array_values((array)$row));
        $this->assertEquals(2026120109, get_config('mod_playerpile', 'version'));
        // A step interrupted before its savepoint runs again on schema it already changed, without failing.
        set_config('version', 2026120108, 'mod_playerpile');
        $this->assertTrue(xmldb_playerpile_upgrade(2026120108));
    }
}
