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
 * The "How to play" dialog, opened from the Lobby and from the game, and once on its own the first time (SCOPE 4.11).
 *
 * @module     mod_playerpile/howtoplay
 * @copyright  2026 Jean Lúcio
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

define(['core/modal', 'core/modal_events', 'core/templates', 'core/str'], (Modal, ModalEvents, Templates, Str) => {
    'use strict';

    /**
     * Opens the dialog; the focus goes back where it was when it closes.
     *
     * @return {Promise<void>} Resolved when the dialog is closed.
     */
    const show = async() => {
        const [title, {html, js}] = await Promise.all([
            Str.get_string('howto', 'mod_playerpile'),
            Templates.renderForPromise('mod_playerpile/howtoplay', {}),
        ]);
        const modal = await Modal.create({title, body: html, removeOnClose: true, large: true});
        Templates.runTemplateJS(js);
        await new Promise(resolve => {
            modal.getRoot().on(ModalEvents.hidden, () => resolve());
            modal.show();
        });
    };

    /**
     * Wires the "How to play" buttons of a page.
     */
    const init = () => {
        document.querySelectorAll('[data-action="pl-howto"]').forEach(button => {
            button.addEventListener('click', () => show());
        });
    };

    return {show, init};
});
