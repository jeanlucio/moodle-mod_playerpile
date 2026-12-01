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
 * PlayerHUD integration helpers.
 *
 * @package    mod_playerpile
 * @copyright  2026 Jean Lúcio
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace mod_playerpile\local;

/**
 * The calls PlayerPile makes to block_playerhud, a soft dependency (SCOPE section 4.13).
 *
 * Every call goes through PlayerHUD's public item API (\block_playerhud\local\external_items), so this class is the
 * only place that knows the block exists. Without the block installed, or without an instance of it in the course,
 * every method answers as if nothing were configured and the activity plays the same. The teacher picks, per
 * activity, which of the block's items stands for each resource, the same pattern as mod_playerpuzzle.
 */
class hud_service {
    /** @var string The class of PlayerHUD's public item API. */
    private const ITEMS_API = '\\block_playerhud\\local\\external_items';

    /** @var string Tag of PlayerPile's rows in PlayerHUD's item ledger. */
    private const SOURCE = 'playerpile';

    /** @var bool In PHPUnit only: behave as if PlayerHUD were older than its batch item functions. */
    private static bool $forcelegacyapi = false;

    /**
     * Whether PlayerHUD's item API has the given method. Each method is checked on its own: the API grew over several
     * releases, and an older PlayerHUD still accepted by is_installed() lacks the newest ones.
     *
     * @param string $method Method of \block_playerhud\local\external_items.
     * @return bool
     */
    private static function api_has(string $method): bool {
        return !self::$forcelegacyapi && method_exists(self::ITEMS_API, $method);
    }

    /**
     * Makes this class behave, in PHPUnit, as if PlayerHUD lacked its batch item functions, so the path an older
     * PlayerHUD takes can be tested on a site that has the newest one.
     *
     * @param bool $legacy Whether to hide them.
     * @return void
     * @throws \coding_exception Outside PHPUnit.
     */
    public static function force_legacy_api_for_tests(bool $legacy): void {
        if (!defined('PHPUNIT_TEST') || !PHPUNIT_TEST) {
            throw new \coding_exception('force_legacy_api_for_tests() is for PHPUnit only');
        }
        self::$forcelegacyapi = $legacy;
    }

    /**
     * Whether block_playerhud is installed at a version that has the item API this class calls.
     *
     * @return bool
     */
    public static function is_installed(): bool {
        return class_exists(self::ITEMS_API);
    }

    /**
     * The PlayerHUD block instance of a course, or null when the course has none.
     *
     * @param int $courseid Course id.
     * @return int|null
     */
    public static function get_block_instance_id(int $courseid): ?int {
        global $DB;
        $id = $DB->get_field_sql(
            "SELECT bi.id
               FROM {block_instances} bi
               JOIN {context} ctx ON bi.parentcontextid = ctx.id
              WHERE bi.blockname = 'playerhud' AND ctx.contextlevel = :clevel AND ctx.instanceid = :courseid",
            ['clevel' => CONTEXT_COURSE, 'courseid' => $courseid],
            IGNORE_MULTIPLE
        );
        return $id !== false ? (int)$id : null;
    }

    /**
     * Whether the integration can be offered in a course: the block installed and an instance of it in the course.
     *
     * @param int $courseid Course id.
     * @return bool
     */
    public static function is_available_for_course(int $courseid): bool {
        return self::is_installed() && self::get_block_instance_id($courseid) !== null;
    }

    /**
     * The enabled items of a block instance, sorted by name.
     *
     * Read through PlayerHUD's own API when it has get_enabled_names(). An older PlayerHUD has no such function, so its
     * table is read instead, and a change to that table only leaves the list empty rather than breaking the form.
     *
     * @param int $blockinstanceid Block instance id.
     * @return \stdClass[] Objects with id and name.
     */
    public static function get_items_for_block(int $blockinstanceid): array {
        global $DB;
        if (self::api_has('get_enabled_names')) {
            $api = self::ITEMS_API;
            $items = [];
            foreach ($api::get_enabled_names($blockinstanceid) as $id => $name) {
                $items[] = (object)['id' => (int)$id, 'name' => $name];
            }
            return $items;
        }
        try {
            return array_values($DB->get_records(
                'block_playerhud_items',
                ['blockinstanceid' => $blockinstanceid, 'enabled' => 1],
                'name ASC',
                'id, name'
            ));
        } catch (\dml_exception $e) {
            return [];
        }
    }

    /**
     * The formatted name of an item (HTML), or '' when it does not belong to the block instance.
     *
     * @param int $blockinstanceid Block instance id the item must belong to.
     * @param int $itemid Item id.
     * @return string
     */
    public static function get_item_name(int $blockinstanceid, int $itemid): string {
        if (!self::is_installed()) {
            return '';
        }
        $api = self::ITEMS_API;
        return $api::get_name($blockinstanceid, $itemid);
    }

    /**
     * The plain-text name of an item, for a template or a string escaped once, or '' when it does not belong to the
     * block instance.
     *
     * @param int $blockinstanceid Block instance id the item must belong to.
     * @param int $itemid Item id.
     * @return string
     */
    public static function get_item_name_plain(int $blockinstanceid, int $itemid): string {
        if (!self::is_installed()) {
            return '';
        }
        $api = self::ITEMS_API;
        return $api::get_name_plain($blockinstanceid, $itemid);
    }

    /**
     * Units of an item a student holds; 0 when the item is not set, not of this block or PlayerHUD is missing.
     *
     * @param int $blockinstanceid Block instance id the item must belong to.
     * @param int $userid Student.
     * @param int $itemid Item id.
     * @return int
     */
    public static function get_quantity(int $blockinstanceid, int $userid, int $itemid): int {
        if (!self::is_installed() || $itemid <= 0) {
            return 0;
        }
        $api = self::ITEMS_API;
        return $api::get_available_quantity($blockinstanceid, $itemid, $userid);
    }

    /**
     * Spends units of an item, under PlayerHUD's own lock per item and student.
     *
     * @param int $blockinstanceid Block instance id the item must belong to.
     * @param int $userid Student.
     * @param int $itemid Item id.
     * @param int $qty Units.
     * @return bool|null True when spent, false when the student does not hold enough (or nothing is configured), null
     *     when the item no longer belongs to the block (deleted, or the block was replaced).
     */
    public static function consume_item(int $blockinstanceid, int $userid, int $itemid, int $qty): ?bool {
        if (!self::is_installed() || $itemid <= 0 || $qty <= 0) {
            return false;
        }
        $api = self::ITEMS_API;
        return $api::consume($blockinstanceid, $itemid, $userid, $qty, self::SOURCE);
    }

    /**
     * Grants units of an item, with its XP: a no-op when the item is not set or PlayerHUD is missing.
     *
     * The XP is always paid: a phase is won once and never played again, so the grants of an activity are bounded by
     * the phases of its level range (SCOPE section 4.13), unlike an unlimited source PlayerHUD would withhold XP for.
     *
     * @param int $blockinstanceid Block instance id the item must belong to.
     * @param int $userid Student.
     * @param int $itemid Item id.
     * @param int $qty Units.
     * @return void
     */
    public static function grant_item(int $blockinstanceid, int $userid, int $itemid, int $qty): void {
        if (!self::is_installed() || $itemid <= 0 || $qty <= 0) {
            return;
        }
        $api = self::ITEMS_API;
        $api::grant($blockinstanceid, $itemid, $userid, $qty, self::SOURCE, false);
    }

    /**
     * The XP of several items, keyed by item id. Items that are disabled or do not belong to the block instance are
     * left out: a caller treats a missing key as zero.
     *
     * @param int $blockinstanceid Block instance id every item must belong to.
     * @param int[] $itemids Item ids.
     * @return array Item id => XP.
     */
    public static function get_xp_for_items(int $blockinstanceid, array $itemids): array {
        global $DB;
        $itemids = array_values(array_unique(array_map('intval', $itemids)));
        if ($itemids === [] || !self::is_installed()) {
            return [];
        }
        if (self::api_has('get_enabled_xp')) {
            $api = self::ITEMS_API;
            return $api::get_enabled_xp($blockinstanceid, $itemids);
        }
        // An older PlayerHUD has no batch function: its table is read instead, and a change to that table only leaves
        // the estimate without this activity's XP rather than breaking it.
        [$insql, $params] = $DB->get_in_or_equal($itemids, SQL_PARAMS_NAMED);
        $params['blockinstanceid'] = $blockinstanceid;
        try {
            return array_map('intval', $DB->get_records_select_menu(
                'block_playerhud_items',
                "blockinstanceid = :blockinstanceid AND enabled = 1 AND id {$insql}",
                $params,
                '',
                'id, xp'
            ));
        } catch (\dml_exception $e) {
            return [];
        }
    }
}
