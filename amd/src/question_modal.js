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
 * The question dialog of the game: shows a drawn question, sends the answer and shows whether it was right.
 *
 * The right answer never reaches the page before the student answers: the server checks it (SCOPE section 4.10).
 * Closing the dialog without answering leaves the question open on the server, which serves the same one again.
 *
 * @module     mod_playerpile/question_modal
 * @copyright  2026 Jean Lúcio
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

define(['core/modal', 'core/modal_events', 'core/templates', 'core/ajax', 'core/notification'],
    (Modal, ModalEvents, Templates, Ajax, Notification) => {
    'use strict';

    /**
     * Shows a question and resolves once it is answered (and the result read) or the dialog is closed.
     *
     * @param {object} options
     * @param {number} options.cmid Course module id.
     * @param {number} options.attemptid Attempt id.
     * @param {object} options.question From draw_question: attemptquestionid, text, options, hint (bought already).
     * @param {string} options.title Dialog title.
     * @param {object} options.strings Labels: right, wrong, error, hintbuy (the button that buys the hint with a
     *     PlayerHUD item; empty when it cannot be bought).
     * @param {boolean} [options.closable] Whether the student may close it without answering.
     * @return {Promise<object|null>} The answer_question result, or null when closed unanswered.
     */
    const ask = async({cmid, attemptid, question, title, strings, closable = true}) => {
        const {html, js} = await Templates.renderForPromise('mod_playerpile/question_body', {
            text: question.text,
            options: question.options,
            hint: question.hint,
            hintbuy: strings.hintbuy,
        });
        const modal = await Modal.create({title, body: html, removeOnClose: true, isVerticallyCentered: true});
        Templates.runTemplateJS(js);
        const root = modal.getRoot()[0];
        if (!closable) {
            const close = root.querySelector('[data-action="hide"]');
            if (close) {
                close.hidden = true;
            }
        }
        return new Promise(resolve => {
            let result = null;
            const done = () => modal.hide();
            modal.getRoot().on(ModalEvents.hidden, () => resolve(result));
            if (!closable) {
                // Without an answer there is no way out: escape and the backdrop do nothing.
                modal.getRoot().on(ModalEvents.outsideClick, event => event.preventDefault());
                root.addEventListener('keydown', event => {
                    if (event.key === 'Escape' && result === null) {
                        event.stopPropagation();
                        event.preventDefault();
                    }
                }, true);
            }
            const buy = root.querySelector('[data-action="pl-buy-hint"]');
            if (buy) {
                buy.addEventListener('click', async() => {
                    buy.disabled = true;
                    let bought;
                    try {
                        bought = await Ajax.call([{methodname: 'mod_playerpile_buy_question_hint', args: {
                            cmid,
                            attemptid,
                            attemptquestionid: question.attemptquestionid,
                        }}])[0];
                    } catch (error) {
                        // Not holding enough of the item is an expected outcome: the question stays open.
                        buy.disabled = false;
                        await Notification.alert(strings.error, error.message);
                        return;
                    }
                    const region = root.querySelector('[data-region="pl-question-hint"]');
                    region.innerHTML = bought.hint;
                    region.hidden = false;
                    buy.remove();
                    region.focus();
                });
            }
            root.querySelectorAll('.pl-question-option').forEach(button => {
                button.addEventListener('click', async() => {
                    root.querySelectorAll('.pl-question-option').forEach(b => {
                        b.disabled = true;
                    });
                    try {
                        result = await Ajax.call([{methodname: 'mod_playerpile_answer_question', args: {
                            cmid,
                            attemptid,
                            attemptquestionid: question.attemptquestionid,
                            answerid: Number(button.dataset.answerid),
                        }}])[0];
                    } catch (error) {
                        result = {error};
                        done();
                        return;
                    }
                    button.classList.add(result.correct ? 'is-right' : 'is-wrong');
                    const status = root.querySelector('[data-region="pl-question-result"]');
                    status.textContent = result.correct ? strings.right : strings.wrong;
                    status.classList.add(result.correct ? 'text-success' : 'text-danger');
                    status.hidden = false;
                    // The hint already shown (bought) is not shown again as the feedback of a wrong answer.
                    if (result.feedback && root.querySelector('[data-region="pl-question-hint"]').hidden) {
                        const feedback = root.querySelector('[data-region="pl-question-feedback"]');
                        feedback.innerHTML = result.feedback;
                        feedback.hidden = false;
                    }
                    const next = root.querySelector('[data-region="pl-question-continue"]');
                    next.hidden = false;
                    next.querySelector('button').addEventListener('click', done);
                    next.querySelector('button').focus();
                });
            });
            modal.show();
            const text = root.querySelector('.pl-question-text');
            if (text) {
                text.focus();
            }
        });
    };

    return {ask};
});
