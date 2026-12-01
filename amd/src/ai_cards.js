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
 * "Generate with AI" dialog on managecards.php: asks for a topic, how many cards and their level and phase, previews
 * the batch, and saves only the cards the teacher leaves ticked (SCOPE section 4.4).
 *
 * @module     mod_playerpile/ai_cards
 * @copyright  2026 Jean Lúcio
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

import Modal from 'core/modal';
import Ajax from 'core/ajax';
import Notification from 'core/notification';
import Templates from 'core/templates';
import {get_string as getString, get_strings as getStrings} from 'core/str';
import {ensure as ensureAiPolicy} from 'mod_playerpile/ai_policy';

/**
 * The options of a level or phase select: any, then each one from the first to the last.
 *
 * @param {string} prefix 'questionlevel' or 'questionphase'.
 * @param {number} first First value.
 * @param {number} last Last value.
 * @return {Promise<Array>} Each {value, label}.
 */
const options = async(prefix, first, last) => {
    const values = [0];
    for (let value = first; value <= last; value++) {
        values.push(value);
    }
    const labels = await getStrings(values.map(value => (value === 0 ? {key: `${prefix}_any`, component: 'mod_playerpile'}
        : {key: `${prefix}_n`, component: 'mod_playerpile', param: value})));
    return labels.map((label, k) => ({value: values[k], label}));
};

/**
 * Opens the dialog and wires its buttons.
 *
 * @param {number} cmid Course module id.
 * @param {number} firstlevel The Campaign's first level.
 * @param {number} lastlevel The Campaign's last level.
 * @return {Promise<void>}
 */
const open = async(cmid, firstlevel, lastlevel) => {
    const context = {
        counts: [1, 2, 3, 4, 5, 6, 7, 8, 9, 10].map(value => ({value, selected: value === 3})),
        levels: await options('questionlevel', firstlevel, lastlevel),
        phases: await options('questionphase', 1, 10),
    };
    const {html, js} = await Templates.renderForPromise('mod_playerpile/ai_cards_form', context);
    const modal = await Modal.create({
        title: await getString('generatewithai', 'mod_playerpile'),
        body: html,
        show: true,
        removeOnClose: true,
        large: true,
    });
    Templates.runTemplateJS(js);
    const root = modal.getRoot()[0];
    // The last batch generated, so saving resends the cards as they came instead of reading them back from the page.
    let batch = [];

    const generate = async() => {
        const topic = root.querySelector('[data-region="topic"]');
        const status = root.querySelector('[data-region="status"]');
        const results = root.querySelector('[data-region="results"]');
        if (topic.value.trim() === '') {
            topic.classList.add('is-invalid');
            topic.focus();
            return;
        }
        topic.classList.remove('is-invalid');
        if (!await ensureAiPolicy()) {
            return;
        }
        status.textContent = await getString('generatingcards', 'mod_playerpile');
        results.replaceChildren();
        try {
            const result = await Ajax.call([{
                methodname: 'mod_playerpile_generate_cards',
                args: {cmid, topic: topic.value.trim(), count: Number(root.querySelector('[data-region="count"]').value)},
            }])[0];
            batch = result.cards;
            status.textContent = '';
            const rendered = await Templates.renderForPromise('mod_playerpile/ai_cards_results', {
                hascards: batch.length > 0,
                cards: batch.map((card, index) => ({index, ...card})),
            });
            Templates.replaceNodeContents(results, rendered.html, rendered.js);
        } catch (error) {
            status.textContent = '';
            // A generation that fails is an outcome the server explains in its own message, not a bug.
            Notification.alert(await getString('generatewithai', 'mod_playerpile'), error.message);
        }
    };

    const save = async() => {
        const cards = [...root.querySelectorAll('[data-region="keep"]')]
            .filter(box => box.checked)
            .map(box => batch[Number(box.dataset.index)]);
        if (!cards.length) {
            return;
        }
        try {
            await Ajax.call([{
                methodname: 'mod_playerpile_save_generated_cards',
                args: {
                    cmid,
                    cards,
                    level: Number(root.querySelector('[data-region="level"]').value),
                    phase: Number(root.querySelector('[data-region="phase"]').value),
                },
            }])[0];
            await modal.hide();
            window.location.reload();
        } catch (error) {
            Notification.exception(error);
        }
    };

    root.addEventListener('click', event => {
        if (event.target.closest('[data-action="pl-ai-cards-generate"]')) {
            generate();
        } else if (event.target.closest('[data-action="pl-ai-cards-save"]')) {
            save();
        }
    });
};

/**
 * Wires the "Generate with AI" button of managecards.php.
 *
 * @param {number} cmid Course module id.
 * @param {number} firstlevel The Campaign's first level.
 * @param {number} lastlevel The Campaign's last level.
 */
export const init = (cmid, firstlevel, lastlevel) => {
    document.addEventListener('click', event => {
        if (event.target.closest('[data-action="pl-ai-cards"]')) {
            open(cmid, firstlevel, lastlevel);
        }
    });
};
