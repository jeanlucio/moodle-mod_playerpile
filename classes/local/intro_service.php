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
 * Whether a user has already seen the "How to play" dialog open on its own.
 *
 * @package    mod_playerpile
 * @copyright  2026 Jean Lúcio
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace mod_playerpile\local;

/**
 * The site-wide "seen the rules" user preference, after mod_playerwords\local\intro_service.
 *
 * The rules are the same in every PlayerPile activity, so a student who read them in one course is not shown them again
 * in another: one user_preferences row, no table.
 */
class intro_service {
    /** @var string Name of the user preference. */
    public const PREFERENCE = 'mod_playerpile_introseen';

    /**
     * Whether the dialog should open on its own for this user, marking it as seen at once.
     *
     * Decided and marked in the same request, so the dialog never opens twice, even if the page fails to finish loading.
     *
     * @param int $userid User.
     * @return bool True only the first time.
     */
    public static function first_time(int $userid): bool {
        if (get_user_preferences(self::PREFERENCE, false, $userid)) {
            return false;
        }
        set_user_preference(self::PREFERENCE, 1, $userid);
        return true;
    }

    /**
     * Whether the user has already seen the dialog open on its own.
     *
     * @param int $userid User.
     * @return bool
     */
    public static function has_seen(int $userid): bool {
        return (bool)get_user_preferences(self::PREFERENCE, false, $userid);
    }
}
