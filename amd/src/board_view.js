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
 * Draws a phase on the stage: the scenery slice, the tiles in their layers, the tray and the header.
 *
 * Tiles are real buttons placed in the stage's own coordinates. A fully covered tile shows a blank back: its figure is
 * not in the DOM nor in its label until part of it is uncovered (SCOPE section 4.10, CA19). A partly covered tile shows
 * its figure, darkened, and cannot be taken.
 *
 * @module     mod_playerpile/board_view
 * @copyright  2026 Jean Lúcio
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

define(['mod_playerpile/engine/pile_rules'], (PileRulesModule) => {
    'use strict';

    // Where each part goes, in the stage's own coordinates, for each shape of the stage.
    const LAYOUTS = {
        portrait: {
            hud: {x: 20, y: 14, w: 440, h: 40},
            tray: {x: 20, y: 64, w: 500, h: 92},
            board: {x: 16, y: 176, w: 508, h: 680},
            helps: {x: 20, y: 870, w: 500, h: 78},
        },
        landscape: {
            hud: {x: 40, y: 14, w: 1100, h: 40},
            tray: {x: 340, y: 64, w: 600, h: 92},
            board: {x: 200, y: 176, w: 880, h: 530},
            helps: {x: 40, y: 196, w: 130, h: 480},
        },
    };
    // A tile is a little taller than wide, like the figures' frame; each layer is drawn this share of a tile up and left.
    const TILE_RATIO = 1.12;
    const LIFT = 0.08;

    /**
     * Creates an element with classes, inside a parent.
     *
     * @param {HTMLElement} parent Where it goes.
     * @param {string} tag Tag name.
     * @param {string} className Classes.
     * @return {HTMLElement}
     */
    const make = (parent, tag, className) => {
        const element = document.createElement(tag);
        element.className = className;
        parent.appendChild(element);
        return element;
    };

    /**
     * Creates the view of one phase.
     *
     * @param {object} options
     * @param {object} options.stage The stage (mod_playerpile/stage/stage).
     * @param {object} options.runtime The runtime whose tweens move the tiles.
     * @param {string} options.shape 'portrait' or 'landscape'.
     * @param {Array<Array<number>>} options.tiles Tile positions [x, y, z].
     * @param {Function} options.figureUrl (figure) => URL of its picture.
     * @param {Function} options.figureName (figure) => its name, for labels.
     * @param {string} options.sceneryUrl URL of the level's panorama.
     * @param {number} options.phase Phase of the level, 1 to 10: which slice of the panorama shows.
     * @param {object} options.strings Labels: header, covered, blocked (with {$a}), tray, slot, locked, live.
     * @param {Function} options.onTap Called with the index of a free tile the student pressed.
     * @param {Array<object>} options.helps The help buttons: key, label, icon (Font Awesome name).
     * @param {Function} options.onHelp Called with the key of the help the student pressed.
     * @return {object} The view.
     */
    const create = ({stage, runtime, shape, tiles, figureUrl, figureName, sceneryUrl, phase, strings, onTap, helps, onHelp}) => {
        const layout = LAYOUTS[shape];
        const {back, middle, front, floating} = stage.layers;

        const scenery = make(back, 'div', 'pl-scenery');
        scenery.style.backgroundImage = `url("${sceneryUrl}")`;
        // The panorama is as tall as the stage; phase n shows slice n of 10, from left to right.
        scenery.style.backgroundPositionX = `${(phase - 1) / 9 * 100}%`;
        make(back, 'div', 'pl-scenery-shade');

        const header = make(front, 'div', 'pl-el pl-header');
        stage.place(header, layout.hud);
        header.textContent = strings.header;

        const tray = make(front, 'div', 'pl-el pl-tray');
        tray.setAttribute('role', 'group');
        tray.setAttribute('aria-label', strings.tray);
        stage.place(tray, layout.tray);
        const slotW = layout.tray.w / PileRulesModule.EXTRA_CAPACITY;
        const slots = [];
        for (let s = 0; s < PileRulesModule.EXTRA_CAPACITY; s++) {
            const slot = make(tray, 'div', 'pl-el pl-slot');
            stage.place(slot, {x: s * slotW + 4, y: 6, w: slotW - 8, h: layout.tray.h - 12});
            slots.push(slot);
        }
        // The help bar: a row under the board standing up, a column beside it lying down.
        const bar = make(front, 'div', 'pl-el pl-helps');
        bar.setAttribute('role', 'group');
        bar.setAttribute('aria-label', strings.helps);
        stage.place(bar, layout.helps);
        const vertical = shape === 'landscape';
        const share = (vertical ? layout.helps.h : layout.helps.w) / (helps.length + 1);
        const credits = make(bar, 'div', 'pl-el pl-credits');
        stage.place(credits, vertical ? {x: 0, y: 0, w: layout.helps.w, h: share - 6}
            : {x: 0, y: 0, w: share - 6, h: layout.helps.h});
        const helpButtons = {};
        helps.forEach((help, k) => {
            const button = make(bar, 'button', 'pl-el pl-help');
            button.type = 'button';
            button.dataset.help = help.key;
            const box = vertical ? {x: 0, y: (k + 1) * share, w: layout.helps.w, h: share - 6}
                : {x: (k + 1) * share, y: 0, w: share - 6, h: layout.helps.h};
            stage.place(button, box);
            const icon = make(button, 'i', `fa-solid fa-${help.icon}`);
            icon.setAttribute('aria-hidden', 'true');
            make(button, 'span', 'pl-help-label').textContent = help.label;
            button.addEventListener('click', () => onHelp(help.key));
            helpButtons[help.key] = button;
        });
        let hinted = [];

        const live = make(front, 'div', 'visually-hidden');
        live.setAttribute('aria-live', 'polite');

        // Tile size: the largest that fits the board box, counting the layers' lift.
        let maxx = 0;
        let maxy = 0;
        let maxz = 0;
        tiles.forEach(([x, y, z]) => {
            maxx = Math.max(maxx, x + 2);
            maxy = Math.max(maxy, y + 2);
            maxz = Math.max(maxz, z);
        });
        const cols = maxx / 2;
        const rows = maxy / 2;
        const size = Math.min(
            layout.board.w / (cols + LIFT * maxz),
            layout.board.h / (rows * TILE_RATIO + LIFT * maxz),
            110
        );
        const lift = size * LIFT;
        const width = cols * size + lift * maxz;
        const height = rows * size * TILE_RATIO + lift * maxz;
        const originX = layout.board.x + (layout.board.w - width) / 2 + lift * maxz;
        const originY = layout.board.y + (layout.board.h - height) / 2 + lift * maxz;

        const boxOf = i => {
            const [x, y, z] = tiles[i];
            return {
                x: originX + x * size / 2 - z * lift,
                y: originY + y * size * TILE_RATIO / 2 - z * lift,
                w: size,
                h: size * TILE_RATIO,
            };
        };

        const buttons = tiles.map((tile, i) => {
            const button = make(middle, 'button', 'pl-el pl-tile');
            button.type = 'button';
            button.dataset.tile = String(i);
            button.style.zIndex = String(tile[2] * 1000 + tile[1] * 20 + tile[0]);
            stage.place(button, boxOf(i));
            button.addEventListener('click', () => onTap(i));
            return button;
        });

        /**
         * Shows a figure picture inside an element, or nothing.
         *
         * @param {HTMLElement} element Tile or slot.
         * @param {number|null} figure Figure, or null for none.
         */
        const showFigure = (element, figure) => {
            const current = element.querySelector('img');
            if (figure === null) {
                if (current) {
                    current.remove();
                }
                return;
            }
            const url = figureUrl(figure);
            if (current && current.getAttribute('src') === url) {
                return;
            }
            const img = current || make(element, 'img', 'pl-figure');
            img.alt = '';
            img.src = url;
        };

        return {
            /**
             * Draws the board and the tray as the rules say.
             *
             * @param {object} rules The PileRules of the phase.
             */
            render(rules) {
                buttons.forEach((button, i) => {
                    if (rules.removed[i]) {
                        button.hidden = true;
                        return;
                    }
                    button.hidden = false;
                    const free = rules.isFree(i);
                    const visible = rules.isVisible(i);
                    const figure = rules.figures[i];
                    button.classList.toggle('is-blocked', !free);
                    button.classList.toggle('is-hint', hinted.includes(i));
                    button.classList.toggle('is-covered', !visible);
                    button.setAttribute('aria-disabled', free ? 'false' : 'true');
                    showFigure(button, visible ? figure : null);
                    let label = strings.covered;
                    if (visible) {
                        label = free ? figureName(figure) : strings.blocked.replace('{$a}', figureName(figure));
                    }
                    button.setAttribute('aria-label', label);
                });
                const shown = rules.trayDisplay();
                slots.forEach((slot, s) => {
                    const locked = s >= rules.capacity;
                    slot.classList.toggle('is-locked', locked);
                    const tile = shown[s];
                    showFigure(slot, tile === undefined ? null : rules.figures[tile]);
                    let label = strings.slot;
                    if (locked) {
                        label = strings.locked;
                    } else if (tile !== undefined) {
                        label = figureName(rules.figures[tile]);
                    }
                    slot.setAttribute('aria-label', label);
                });
                live.textContent = strings.live(rules.tray.length, rules.capacity);
            },

            /**
             * Shows the state of the help buttons and the free helps left.
             *
             * @param {object} states By help key: {available: boolean, blocked: boolean, paid: boolean}.
             * @param {number} free Free helps left.
             */
            renderHelps(states, free) {
                credits.textContent = strings.freehelps.replace('{$a}', free);
                Object.keys(helpButtons).forEach(key => {
                    const state = states[key];
                    const button = helpButtons[key];
                    button.classList.toggle('is-blocked', state.blocked);
                    button.classList.toggle('is-paid', state.paid);
                    button.setAttribute('aria-disabled', state.available ? 'false' : 'true');
                    let label = helps.find(h => h.key === key).label;
                    if (state.blocked) {
                        label = strings.helpblocked.replace('{$a}', label);
                    }
                    button.setAttribute('aria-label', label);
                });
            },

            /**
             * Highlights tiles for the hint help, until the next tile is taken.
             *
             * @param {number[]} indexes Tiles to highlight.
             */
            hint(indexes) {
                hinted = indexes;
            },

            /**
             * Moves a picture of the tile from its place on the board to a tray slot, then calls back.
             *
             * @param {number} i Tile index.
             * @param {number} figure Its figure.
             * @param {number} slotIndex Slot it lands on.
             * @param {Function} done Called when it lands.
             */
            fly(i, figure, slotIndex, done) {
                const from = boxOf(i);
                const slot = slots[Math.min(slotIndex, slots.length - 1)];
                const target = {
                    x: layout.tray.x + parseFloat(slot.style.getPropertyValue('--x')),
                    y: layout.tray.y + parseFloat(slot.style.getPropertyValue('--y')),
                };
                const ghost = make(floating, 'div', 'pl-el pl-tile pl-ghost');
                showFigure(ghost, figure);
                const state = {x: from.x, y: from.y};
                stage.place(ghost, {x: from.x, y: from.y, w: from.w, h: from.h});
                buttons[i].hidden = true;
                runtime.tweens.add({
                    targets: state,
                    x: target.x,
                    y: target.y,
                    duration: 160,
                    ease: 'Quad.easeOut',
                    onUpdate: () => stage.place(ghost, {x: state.x, y: state.y}),
                    onComplete: () => {
                        ghost.remove();
                        done();
                    },
                });
            },

            /**
             * Puts the keyboard focus on the first free tile.
             *
             * @param {object} rules The PileRules of the phase.
             */
            focusFirstFree(rules) {
                const free = rules.freeTiles();
                if (free.length) {
                    buttons[free[0]].focus();
                }
            },
        };
    };

    return {create, LAYOUTS};
});
