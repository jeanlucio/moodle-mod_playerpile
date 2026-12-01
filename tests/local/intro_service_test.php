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
 * Tests for the "seen the rules" preference and its removal on uninstall.
 *
 * @package    mod_playerpile
 * @category   test
 * @copyright  2026 Jean Lúcio
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace mod_playerpile\local;

/**
 * Tests for intro_service and db/uninstall.php.
 *
 * @covers \mod_playerpile\local\intro_service
 * @covers ::xmldb_playerpile_uninstall
 */
final class intro_service_test extends \advanced_testcase {
    /**
     * The dialog opens on its own only the first time, for each user, on the whole site.
     *
     * @return void
     */
    public function test_first_time_only(): void {
        $this->resetAfterTest();
        $user = $this->getDataGenerator()->create_user();
        $other = $this->getDataGenerator()->create_user();

        $this->assertFalse(intro_service::has_seen((int)$user->id));
        $this->assertTrue(intro_service::first_time((int)$user->id));
        $this->assertTrue(intro_service::has_seen((int)$user->id));
        $this->assertFalse(intro_service::first_time((int)$user->id));
        $this->assertTrue(intro_service::first_time((int)$other->id));
    }

    /**
     * Uninstalling removes the plugin's preferences and leaves the others alone.
     *
     * @return void
     */
    public function test_uninstall_removes_the_preference(): void {
        global $CFG, $DB;
        require_once($CFG->dirroot . '/mod/playerpile/db/uninstall.php');
        $this->resetAfterTest();
        $user = $this->getDataGenerator()->create_user();
        intro_service::first_time((int)$user->id);
        set_user_preference('mod_playerwords_seenintro', 1, $user);

        xmldb_playerpile_uninstall();

        $this->assertFalse($DB->record_exists('user_preferences', ['name' => intro_service::PREFERENCE]));
        $this->assertTrue($DB->record_exists('user_preferences', ['name' => 'mod_playerwords_seenintro']));
    }
}
