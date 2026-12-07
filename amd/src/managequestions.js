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
 * AMD module for mod_playerpile manage-questions page interactions.
 *
 * Provides select-all, bulk approve, bulk delete and single-row delete via a shared
 * bulk form. Approve and delete buttons track separate counts: the approve button
 * counts only pending (unapproved) checked rows; the delete button counts all checked
 * rows. The individual "Delete" button pre-selects its own checkbox then triggers a
 * confirmation modal before submitting. Single-row "Approve" stays a plain link (no
 * confirmation needed — approving is non-destructive), so it is not handled here.
 *
 * Also keeps the page usable without any of this: the bulk actions show only while questions are
 * selected, the import panel collapses behind its button, and the filter selects apply on change.
 * All three are server-rendered in their open/visible state and only narrowed here.
 *
 * @module     mod_playerpile/managequestions
 * @copyright  2026 Jean Lúcio
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

define([
    'core/modal_save_cancel', 'core/modal_events', 'core/notification', 'core/str'
], (ModalSaveCancel, ModalEvents, Notification, Str) => {
    'use strict';

    let bulkForm = null;
    let bulkActionField = null;
    let selectAllCheckbox = null;
    let bulkDeleteBtn = null;
    let bulkApproveBtn = null;
    let bulkPhaseBtn = null;
    let bulkLevelBtn = null;
    let bulkBar = null;

    /**
     * Refreshes both bulk-action button states and labels based on current selection.
     *
     * The approve button is enabled only when at least one approvable question (pending
     * AI review, or disabled and reactivatable) is checked. The delete button is enabled
     * when at least one question (any status) is checked. Both labels show the relevant
     * count in parentheses.
     */
    const updateBulkButtons = () => {
        const totalCount = document.querySelectorAll('.playerpile-bulk-check:checked').length;

        if (bulkBar) {
            // Without a selection the bar is only a hint; the actions have nothing to act on.
            const hint = document.getElementById('pl-bulk-hint');
            const actions = document.getElementById('pl-bulk-actions');
            const count = document.getElementById('pl-bulk-count');
            hint.hidden = totalCount > 0;
            actions.hidden = totalCount === 0;
            bulkBar.classList.toggle('pl-bulkbar-on', totalCount > 0);
            count.textContent = totalCount === 1
                ? bulkBar.dataset.one
                : bulkBar.dataset.many.replace('{$a}', totalCount);
        }
        const approvableCount = document.querySelectorAll(
            '.playerpile-bulk-check:checked[data-approvable="1"]'
        ).length;

        if (bulkDeleteBtn) {
            bulkDeleteBtn.disabled = totalCount === 0;
            bulkDeleteBtn.textContent = `${bulkDeleteBtn.dataset.labelbase} (${totalCount})`;
        }

        if (bulkPhaseBtn) {
            bulkPhaseBtn.disabled = totalCount === 0;
        }
        if (bulkLevelBtn) {
            bulkLevelBtn.disabled = totalCount === 0;
        }

        if (bulkApproveBtn) {
            bulkApproveBtn.disabled = approvableCount === 0;
            bulkApproveBtn.textContent = `${bulkApproveBtn.dataset.labelbase} (${approvableCount})`;
        }
    };

    /**
     * Opens the Moodle save/cancel modal then calls onConfirm when the user confirms.
     *
     * Never passes show: true to create() — that would render the modal, with core/
     * modal_save_cancel's own default "Save changes" button, before get_string('yes')
     * has resolved (a real, visible gap on a first, uncached call), reading as a wrong
     * dialog flashing before the real one settles. Calling .show() explicitly only once
     * both promises have resolved means the modal is never on screen with the wrong
     * button label.
     *
     * @param {string} title Modal title string.
     * @param {string} body  Modal body string.
     * @param {Function} onConfirm Called when the user clicks the save button.
     */
    const showModal = async(title, body, onConfirm) => {
        try {
            const [modal, yesStr] = await Promise.all([
                ModalSaveCancel.create({
                    title: title,
                    body: body,
                    removeOnClose: true,
                }),
                Str.get_string('yes', 'core'),
            ]);
            modal.setSaveButtonText(yesStr);
            modal.getRoot().on(ModalEvents.save, () => onConfirm());
            modal.show();
        } catch (error) {
            Notification.exception(error);
        }
    };

    /**
     * Wires up the "select all" checkbox and keeps indeterminate state in sync.
     */
    const initSelectAll = () => {
        selectAllCheckbox = document.getElementById('playerpile-select-all');
        if (!selectAllCheckbox) {
            return;
        }

        selectAllCheckbox.addEventListener('change', () => {
            document.querySelectorAll('.playerpile-bulk-check').forEach((cb) => {
                cb.checked = selectAllCheckbox.checked;
            });
            updateBulkButtons();
        });

        document.querySelectorAll('.playerpile-bulk-check').forEach((cb) => {
            cb.addEventListener('change', () => {
                const total = document.querySelectorAll('.playerpile-bulk-check').length;
                const checked = document.querySelectorAll('.playerpile-bulk-check:checked').length;
                selectAllCheckbox.checked = checked === total;
                selectAllCheckbox.indeterminate = checked > 0 && checked < total;
                updateBulkButtons();
            });
        });
    };

    /**
     * Wires up both bulk-action buttons (approve and delete).
     *
     * Each button sets the hidden bulkaction field to the appropriate action value
     * before submitting the shared form.
     */
    const initBulkActions = () => {
        bulkForm = document.getElementById('playerpile-bulk-form');
        bulkActionField = document.getElementById('playerpile-bulk-action');
        bulkDeleteBtn = document.getElementById('playerpile-bulk-delete-btn');
        bulkApproveBtn = document.getElementById('playerpile-bulk-approve-btn');
        bulkPhaseBtn = document.getElementById('playerpile-bulk-phase-btn');
        bulkLevelBtn = document.getElementById('playerpile-bulk-level-btn');
        bulkBar = document.getElementById('pl-bulkbar');

        if (!bulkForm) {
            return;
        }

        const clearBtn = document.getElementById('pl-bulk-clear');
        if (clearBtn) {
            clearBtn.addEventListener('click', () => {
                document.querySelectorAll('.playerpile-bulk-check').forEach((cb) => {
                    cb.checked = false;
                });
                if (selectAllCheckbox) {
                    selectAllCheckbox.checked = false;
                    selectAllCheckbox.indeterminate = false;
                }
                updateBulkButtons();
            });
        }

        // Not destructive, so no confirmation: the page says what changed and the level or phase can be set again.
        [[bulkPhaseBtn, 'phase'], [bulkLevelBtn, 'level']].forEach(([button, action]) => {
            if (!button) {
                return;
            }
            button.addEventListener('click', () => {
                if (bulkActionField) {
                    bulkActionField.value = action;
                }
                bulkForm.submit();
            });
        });

        if (bulkDeleteBtn) {
            bulkDeleteBtn.addEventListener('click', () => {
                showModal(
                    bulkDeleteBtn.dataset.title,
                    bulkDeleteBtn.dataset.confirm,
                    () => {
                        if (bulkActionField) {
                            bulkActionField.value = 'delete';
                        }
                        bulkForm.submit();
                    }
                );
            });
        }

        if (bulkApproveBtn) {
            bulkApproveBtn.addEventListener('click', () => {
                showModal(
                    bulkApproveBtn.dataset.title,
                    bulkApproveBtn.dataset.confirm,
                    () => {
                        if (bulkActionField) {
                            bulkActionField.value = 'approve';
                        }
                        bulkForm.submit();
                    }
                );
            });
        }
    };

    /**
     * Attaches a click handler to each single-row delete button.
     *
     * Unchecks all checkboxes, checks only the clicked row, then shows a
     * confirmation modal and submits with bulkaction=delete on confirmation.
     */
    const initSingleDelete = () => {
        document.querySelectorAll('.playerpile-single-delete-btn').forEach((btn) => {
            btn.addEventListener('click', () => {
                const questionid = btn.dataset.questionid;
                document.querySelectorAll('.playerpile-bulk-check').forEach((cb) => {
                    cb.checked = cb.value === questionid;
                });
                if (selectAllCheckbox) {
                    selectAllCheckbox.checked = false;
                    selectAllCheckbox.indeterminate = false;
                }
                showModal(
                    btn.dataset.title,
                    btn.dataset.confirm,
                    () => {
                        if (bulkActionField) {
                            bulkActionField.value = 'delete';
                        }
                        bulkForm.submit();
                    }
                );
            });
        });
    };

    /**
     * Collapses the import panel behind its button, which only exists for this: without JavaScript the
     * panel stays open and the button stays hidden, so importing never depends on it.
     */
    const initImportToggle = () => {
        const toggle = document.getElementById('pl-import-toggle');
        const panel = document.getElementById('pl-import-panel');
        if (!toggle || !panel) {
            return;
        }
        toggle.hidden = false;
        panel.hidden = true;
        toggle.setAttribute('aria-expanded', 'false');
        toggle.addEventListener('click', () => {
            panel.hidden = !panel.hidden;
            toggle.setAttribute('aria-expanded', String(!panel.hidden));
        });
    };

    /**
     * Applies the filters and the sort as soon as one of them changes, so the Apply button, the only way to
     * submit without JavaScript, is not needed. Picking a column to sort by also picks the order that suits it:
     * newest and most drawn first, the others from the start.
     */
    const initFilters = () => {
        const form = document.getElementById('pl-filter-form');
        if (!form) {
            return;
        }
        const apply = document.getElementById('pl-filter-apply');
        if (apply) {
            apply.hidden = true;
        }
        form.addEventListener('change', (event) => {
            if (event.target.id === 'pl-filter-sort') {
                form.elements.dir.value = ['id', 'drawn'].includes(event.target.value) ? 'DESC' : 'ASC';
            }
            form.requestSubmit();
        });
    };

    return {
        /**
         * Entry point called by managequestions.php via $PAGE->requires->js_call_amd().
         */
        init: function() {
            initSelectAll();
            initBulkActions();
            initSingleDelete();
            initImportToggle();
            initFilters();
            updateBulkButtons();
        },
    };
});
