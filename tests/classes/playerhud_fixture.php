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

namespace mod_playerpile\tests;

/**
 * A PlayerHUD block and items in a course, for the tests of the integration (block_playerhud is a soft dependency).
 *
 * block_playerhud has no data generator: the block instance and its items are inserted as PlayerHUD's own forms store
 * them, the way mod_playerpuzzle's tests do, and every stock change goes through PlayerHUD's public item API.
 *
 * @package    mod_playerpile
 * @category   test
 * @copyright  2026 Jean Lúcio
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
trait playerhud_fixture {
    /**
     * Skips the test when block_playerhud is not installed (the CI leg without it).
     *
     * @return void
     */
    protected function require_playerhud(): void {
        global $DB;
        if (
            !class_exists('\block_playerhud\local\external_items')
            || !$DB->get_manager()->table_exists('block_playerhud_items')
        ) {
            $this->markTestSkipped('block_playerhud is not installed.');
        }
    }

    /**
     * Adds a PlayerHUD block to a course.
     *
     * @param \stdClass $course The course.
     * @return int Block instance id.
     */
    protected function add_playerhud_block(\stdClass $course): int {
        global $DB;
        return (int)$DB->insert_record('block_instances', (object)[
            'blockname' => 'playerhud',
            'parentcontextid' => \context_course::instance($course->id)->id,
            'showinsubcontexts' => 0,
            'pagetypepattern' => 'course-view-*',
            'subpagepattern' => null,
            'defaultregion' => 'side-pre',
            'defaultweight' => 0,
            'configdata' => '',
            'timecreated' => time(),
            'timemodified' => time(),
        ]);
    }

    /**
     * Adds an item to a PlayerHUD block.
     *
     * @param int $blockinstanceid Block instance id.
     * @param string $name Name.
     * @param int $xp XP of one unit.
     * @param bool $enabled Whether it is enabled.
     * @return int Item id.
     */
    protected function add_playerhud_item(int $blockinstanceid, string $name, int $xp = 0, bool $enabled = true): int {
        global $DB;
        return (int)$DB->insert_record('block_playerhud_items', (object)[
            'blockinstanceid' => $blockinstanceid,
            'name' => $name,
            'xp' => $xp,
            'image' => '',
            'description' => '',
            'enabled' => $enabled ? 1 : 0,
            'secret' => 0,
            'timecreated' => time(),
            'timemodified' => time(),
        ]);
    }

    /**
     * Gives a student units of an item, through PlayerHUD's own grant.
     *
     * @param int $blockinstanceid Block instance id.
     * @param int $itemid Item id.
     * @param int $userid Student.
     * @param int $qty Units.
     * @return void
     */
    protected function give_playerhud_item(int $blockinstanceid, int $itemid, int $userid, int $qty): void {
        \block_playerhud\local\external_items::grant($blockinstanceid, $itemid, $userid, $qty, 'test', true);
    }

    /**
     * Units of an item a student holds, read through PlayerHUD's own API.
     *
     * @param int $blockinstanceid Block instance id.
     * @param int $itemid Item id.
     * @param int $userid Student.
     * @return int
     */
    protected function playerhud_quantity(int $blockinstanceid, int $itemid, int $userid): int {
        return \block_playerhud\local\external_items::get_available_quantity($blockinstanceid, $itemid, $userid);
    }
}
