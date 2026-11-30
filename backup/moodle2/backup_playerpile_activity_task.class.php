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
 * Backup task for mod_playerpile.
 *
 * @package    mod_playerpile
 * @copyright  2026 Jean Lúcio
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

require_once($CFG->dirroot . '/mod/playerpile/backup/moodle2/backup_playerpile_stepslib.php');

/**
 * Provides the steps that perform one complete backup of a playerpile activity instance.
 */
class backup_playerpile_activity_task extends backup_activity_task {
    #[\Override]
    protected function define_my_settings(): void {
    }

    #[\Override]
    protected function define_my_steps(): void {
        $this->add_step(new backup_playerpile_activity_structure_step('playerpile_structure', 'playerpile.xml'));
    }

    /**
     * Encodes links to view.php and index.php into the portable backup form.
     *
     * @param string $content HTML content to encode.
     * @return string
     */
    public static function encode_content_links($content) {
        global $CFG;

        $base = preg_quote($CFG->wwwroot, '/');

        $pattern = "/({$base}\/mod\/playerpile\/view\.php\?id=)([0-9]+)/";
        $content = preg_replace($pattern, '$@PLAYERPILEVIEWBYID*$2@$', $content);

        $pattern = "/({$base}\/mod\/playerpile\/index\.php\?id=)([0-9]+)/";
        $content = preg_replace($pattern, '$@PLAYERPILEINDEX*$2@$', $content);

        return $content;
    }
}
