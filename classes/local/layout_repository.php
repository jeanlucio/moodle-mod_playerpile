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
 * Reads the 100 campaign layouts.
 *
 * @package    mod_playerpile
 * @copyright  2026 Jean Lúcio
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace mod_playerpile\local;

/**
 * Access to layouts/campaign.json, the fixed layouts of the 10 levels x 10 phases (SCOPE section 4.6).
 *
 * The file is produced and validated by tools/layouts/ (build.js, validate.js). Each phase holds its tiles [x, y, z]
 * in canonical order, the number of common figure types, the deal generator parameters and the measured win rate.
 * A teacher's campaign plays the levels of its range (level_range); level n is always the same layout.
 */
class layout_repository {
    /** @var int Levels in the file. */
    public const LEVELS = 10;

    /** @var int Phases per level. */
    public const PHASES = 10;

    /** @var array|null Parsed file, loaded once per request. */
    private static ?array $campaign = null;

    /**
     * One phase of the campaign.
     *
     * @param int $level Level, 1 to 10.
     * @param int $phase Phase, 1 to 10.
     * @return array ['level', 'phase', 'silhouette', 'types', 'gen' => [maxopen, maxtray, pnew], 'winrate', 'count',
     *     'cols', 'rows', 'layers', 'tiles' => list of [x, y, z]].
     * @throws \coding_exception When the level or phase does not exist.
     */
    public static function get_phase(int $level, int $phase): array {
        if ($level < 1 || $level > self::LEVELS || $phase < 1 || $phase > self::PHASES) {
            throw new \coding_exception("No layout for level {$level} phase {$phase}");
        }
        $data = self::campaign()['levels'][$level - 1]['phases'][$phase - 1];
        $data['level'] = $level;
        $data['gen'] = [
            'maxopen' => (int)$data['gen']['maxopen'],
            'maxtray' => (int)$data['gen']['maxtray'],
            'pnew' => (float)$data['gen']['pnew'],
        ];
        return $data;
    }

    /**
     * Every phase in campaign order (level 1 phase 1 first).
     *
     * @return array List of phases as returned by get_phase().
     */
    public static function all_phases(): array {
        $out = [];
        for ($level = 1; $level <= self::LEVELS; $level++) {
            for ($phase = 1; $phase <= self::PHASES; $phase++) {
                $out[] = self::get_phase($level, $phase);
            }
        }
        return $out;
    }

    /**
     * The parsed file, checked for the expected shape.
     *
     * @return array
     * @throws \coding_exception When the file is missing or malformed (a packaging error, not a user error).
     */
    private static function campaign(): array {
        if (self::$campaign !== null) {
            return self::$campaign;
        }
        $file = __DIR__ . '/../../layouts/campaign.json';
        $data = is_readable($file) ? json_decode(file_get_contents($file), true) : null;
        $valid = is_array($data) && isset($data['levels']) && count($data['levels']) === self::LEVELS;
        foreach ($valid ? $data['levels'] : [] as $level) {
            $valid = $valid && isset($level['phases']) && count($level['phases']) === self::PHASES;
        }
        if (!$valid) {
            throw new \coding_exception('layouts/campaign.json is missing or malformed');
        }
        self::$campaign = $data;
        return self::$campaign;
    }
}
