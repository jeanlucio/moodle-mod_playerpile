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
 * Version of the game engine.
 *
 * @package    mod_playerpile
 * @copyright  2026 Jean Lúcio
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace mod_playerpile\local;

/**
 * The version of the rules an attempt is dealt and replayed under, kept apart from the plugin's version.
 *
 * Every attempt records the version it started under (playerpile_attempts.engineversion), and the server replays it only
 * under the same version: an attempt started under other rules restarts. Raise this to the date of the change whenever
 * the same seed and event log could lead to another outcome: the deal generator, the pile rules, the replay, the
 * layouts file or the shuffle seeds.
 */
class engine_version {
    /** @var int Current engine version (YYYYMMDDXX). */
    public const VERSION = 2026113000;
}
