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
 * Tests for the playerpile_supports callback in lib.php.
 *
 * @package    mod_playerpile
 * @category   test
 * @copyright  2026 Jean Lúcio
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace mod_playerpile;

/**
 * Tests for playerpile_supports() — no database access needed.
 *
 * @covers ::playerpile_supports
 */
final class lib_supports_test extends \basic_testcase {
    #[\Override]
    protected function setUp(): void {
        global $CFG;
        parent::setUp();
        require_once($CFG->dirroot . '/mod/playerpile/lib.php');
    }

    /**
     * Known features return their declared value and an unknown one returns null.
     *
     * PHP evaluates the whole function body on every call, so this alone fatals on any branch
     * where a FEATURE_* constant newer than the plugin's minimum Moodle is used unguarded.
     *
     * @return void
     */
    public function test_supports_known_features(): void {
        $this->assertTrue(playerpile_supports(FEATURE_MOD_INTRO));
        $this->assertTrue(playerpile_supports(FEATURE_BACKUP_MOODLE2));
        $this->assertSame(MOD_PURPOSE_ASSESSMENT, playerpile_supports(FEATURE_MOD_PURPOSE));
        $this->assertTrue(playerpile_supports(FEATURE_GROUPS));
        $this->assertNull(playerpile_supports('unknown_feature'));
    }

    /**
     * The branded-icon callback keeps the theme from recolouring pix/icon.svg.
     *
     * @return void
     */
    public function test_icon_is_branded(): void {
        $this->assertTrue(mod_playerpile_is_branded());
    }
}
