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
 * Boots a phase on play.php: starts or resumes the attempt, draws it, plays it and reports it to the server.
 *
 * The client keeps the event log of the phase (tiles taken, helps used). It sends the new events in a checkpoint every
 * few seconds and when the tab is hidden, and the server replays them with its own rules (SCOPE section 4.10). On
 * resume the server returns the events it already accepted and the board is rebuilt from them (CA18). When the board
 * and tray are empty, or the tray is full and the second chance is not taken, the phase is finished and the server's
 * replay decides the outcome.
 *
 * @module     mod_playerpile/game_boot
 * @copyright  2026 Jean Lúcio
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

define([
    'core/ajax',
    'core/notification',
    'core/str',
    'core/modal_save_cancel',
    'core/modal_events',
    'mod_playerpile/stage/stage',
    'mod_playerpile/stage/runtime',
    'mod_playerpile/stage/sound',
    'mod_playerpile/engine/pile_rules',
    'mod_playerpile/board_view',
], (Ajax, Notification, Str, ModalSaveCancel, ModalEvents, Stage, RuntimeModule, Sound, PileRulesModule, BoardView) => {
    'use strict';

    // Common figures in the order a level adds them (the first six are the most distinct); 100 and 101 are specials.
    const FIGURES = ['star', 'potion', 'emerald', 'mushroom', 'swords', 'chest', 'key', 'helmet', 'scroll', 'bow', 'torch',
        'coin', 'drumstick', 'axe', 'hourglass', 'quill', 'staff', 'shield'];
    const SPECIALS = {'100': 'question', '101': 'book'};
    const SAVE_EVERY_MS = 10000;
    const SAVE_EVERY_EVENTS = 20;

    const STRING_KEYS = ['backtolobby', 'blockedtile', 'campaigncomplete', 'coveredtile', 'endphase', 'error', 'levelphase',
        'nextphase', 'phaselost', 'phaselostbody', 'phasewon', 'phasewonbody', 'secondchanceoffer', 'secondchancetitle',
        'sound', 'tray', 'trayslot', 'trayslotlocked', 'traystate', 'tryagain', 'usesecondchance',
        ...FIGURES.map(f => `figure_${f}`), 'figure_question', 'figure_book'];

    /**
     * Name of a figure, from the loaded strings.
     *
     * @param {object} strings Loaded strings by key.
     * @param {number} figure Figure code.
     * @return {string}
     */
    const nameOf = (strings, figure) => strings[`figure_${SPECIALS[figure] || FIGURES[figure]}`];

    /**
     * Calls a web service of the plugin.
     *
     * @param {string} name Function name without the component prefix.
     * @param {object} args Arguments.
     * @return {Promise<object>}
     */
    const call = (name, args) => Ajax.call([{methodname: `mod_playerpile_${name}`, args}])[0];

    /**
     * Shows a dialog with two buttons and resolves with true for the first (save) one, false otherwise.
     *
     * @param {string} title Title.
     * @param {string} body Text.
     * @param {string} yes Label of the main button.
     * @param {string} no Label of the other button.
     * @return {Promise<boolean>}
     */
    const ask = async(title, body, yes, no) => {
        const modal = await ModalSaveCancel.create({title, body, buttons: {save: yes, cancel: no}, removeOnClose: true});
        return new Promise(resolve => {
            let answered = false;
            modal.getRoot().on(ModalEvents.save, () => {
                answered = true;
                resolve(true);
            });
            modal.getRoot().on(ModalEvents.hidden, () => {
                if (!answered) {
                    resolve(false);
                }
            });
            modal.show();
        });
    };

    /**
     * Starts the game inside its container.
     *
     * @return {Promise<void>}
     */
    const init = async() => {
        const container = document.querySelector('[data-region="playerpile-game"]');
        if (!container) {
            return;
        }
        const cmid = Number(container.dataset.cmid);
        const pix = container.dataset.pixurl;
        const lobby = container.dataset.lobbyurl;
        const values = await Str.get_strings(STRING_KEYS.map(key => ({key, component: 'mod_playerpile'})));
        const strings = {};
        STRING_KEYS.forEach((key, k) => {
            strings[key] = values[k];
        });

        /**
         * Reports a refused call (a rule the server enforced, the attempt gone) and reloads from the server's state.
         *
         * @param {object} error The error from core/ajax.
         * @return {Promise<void>}
         */
        const fail = async error => {
            const modal = await Notification.alert(strings.error, error.message);
            modal.getRoot().on(ModalEvents.hidden, () => window.location.reload());
        };

        let data;
        try {
            data = await call('start_attempt', {cmid});
        } catch (error) {
            await fail(error);
            return;
        }
        container.innerHTML = '';
        if (data.complete) {
            container.textContent = strings.campaigncomplete;
            return;
        }

        const shape = container.clientWidth >= 760 ? 'landscape' : 'portrait';
        container.classList.add(`is-${shape}`);
        const size = shape === 'landscape' ? {width: 1280, height: 720} : {width: 540, height: 960};
        const runtime = new RuntimeModule.Runtime({
            requestFrame: callback => window.requestAnimationFrame(callback),
            cancelFrame: handle => window.cancelAnimationFrame(handle),
        });
        const stage = Stage.create({container, ...size, runtime});
        runtime.start();

        const sound = Sound.create(Sound.browserEnv());
        sound.setMusicUrl(`${pix}/sounds/music.mp3`);
        sound.startMusic();
        (async() => {
            try {
                await sound.loadEffects({swap: `${pix}/sounds/swap.mp3`, match: `${pix}/sounds/match.mp3`});
            } catch (error) {
                // The game plays on without effects.
            }
        })();
        let soundOn = true;
        const toggle = document.createElement('button');
        toggle.type = 'button';
        toggle.className = 'pl-el pl-sound btn';
        toggle.setAttribute('aria-label', strings.sound);
        toggle.setAttribute('aria-pressed', 'true');
        toggle.innerHTML = '<i class="fa-solid fa-volume-high" aria-hidden="true"></i>';
        stage.place(toggle, {x: size.width - 64, y: 12, w: 44, h: 44});
        stage.layers.front.appendChild(toggle);
        toggle.addEventListener('click', () => {
            soundOn = !soundOn;
            sound.setEffects(soundOn);
            sound.setMusic(soundOn);
            toggle.setAttribute('aria-pressed', soundOn ? 'true' : 'false');
        });

        const tiles = data.tiles.map(({x, y, z}) => [x, y, z]);
        const rules = new PileRulesModule.PileRules(tiles, data.figures);
        const state = {
            events: [],
            sent: data.eventoffset,
            undo: [],
            free: data.freeboosters,
            secondchanceused: false,
            busy: false,
            over: false,
            saving: false,
        };

        /**
         * Applies one event to the rules and the help counters, the way the server's replay does.
         *
         * @param {object} event The event.
         * @return {number|null} Figure of a trio that vanished.
         */
        const apply = event => {
            if (event.t === 'take') {
                const trio = rules.take(event.i);
                state.undo = trio === null ? [...state.undo, event.i] : [];
                return trio;
            }
            if (event.via === 'free') {
                state.free--;
            }
            if (event.b === 'extraslot') {
                rules.capacity = PileRulesModule.EXTRA_CAPACITY;
            } else if (event.b === 'undo') {
                rules.restore(state.undo.pop());
            } else if (event.b === 'secondchance') {
                rules.tray.slice(-3).forEach(t => rules.restore(t));
                state.secondchanceused = true;
                state.undo = [];
            }
            return null;
        };

        data.events.forEach(event => {
            apply(event);
            state.events.push(event);
        });

        /**
         * Sends the events the server does not have yet.
         *
         * @return {Promise<void>}
         */
        const checkpoint = async() => {
            if (state.saving || state.over || state.events.length <= state.sent) {
                return;
            }
            state.saving = true;
            try {
                const result = await call('save_progress', {
                    cmid,
                    attemptid: data.attemptid,
                    eventoffset: state.sent,
                    events: state.events.slice(state.sent),
                });
                state.sent = result.eventoffset;
            } catch (error) {
                state.over = true;
                await fail(error);
            } finally {
                state.saving = false;
            }
        };

        /**
         * Finishes the phase and shows the outcome the server decided.
         *
         * @return {Promise<void>}
         */
        const finish = async() => {
            state.over = true;
            let result;
            try {
                result = await call('finish_attempt', {
                    cmid,
                    attemptid: data.attemptid,
                    eventoffset: state.sent,
                    events: state.events.slice(state.sent),
                });
            } catch (error) {
                await fail(error);
                return;
            }
            const won = result.status === 'won';
            let body = won ? strings.phasewonbody : strings.phaselostbody;
            if (result.complete) {
                body = strings.campaigncomplete;
            }
            let next = won ? strings.nextphase : strings.tryagain;
            if (result.complete) {
                next = strings.backtolobby;
            }
            const again = await ask(won ? strings.phasewon : strings.phaselost, body, next, strings.backtolobby);
            if (again && !result.complete) {
                window.location.reload();
            } else {
                window.location.href = lobby;
            }
        };

        /**
         * The tray is full: offers the second chance when it can be paid with a free help, otherwise ends the phase.
         *
         * @return {Promise<void>}
         */
        const trayFull = async() => {
            const offer = data.secondchance && !state.secondchanceused && state.free > 0;
            if (offer && await ask(strings.secondchancetitle, strings.secondchanceoffer, strings.usesecondchance,
                    strings.endphase)) {
                const event = {t: 'boost', i: -1, b: 'secondchance', via: 'free'};
                apply(event);
                state.events.push(event);
                view.render(rules);
                return;
            }
            await finish();
        };

        /**
         * A free tile was pressed: it flies to the tray, a trio may vanish, and the phase may end.
         *
         * @param {number} i Tile index.
         */
        const onTap = i => {
            if (state.busy || state.over || !rules.isFree(i)) {
                return;
            }
            state.busy = true;
            const figure = rules.figures[i];
            const shown = rules.trayDisplay();
            const lastSame = shown.map(t => rules.figures[t]).lastIndexOf(figure);
            const slot = lastSame >= 0 ? lastSame + 1 : shown.length;
            sound.playEffect('swap');
            view.fly(i, figure, slot, () => {
                const event = {t: 'take', i, b: '', via: ''};
                const trio = apply(event);
                state.events.push(event);
                if (trio !== null) {
                    sound.playEffect('match');
                }
                view.render(rules);
                state.busy = false;
                if (rules.isCleared()) {
                    finish();
                } else if (rules.isFull()) {
                    trayFull();
                } else if (state.events.length - state.sent >= SAVE_EVERY_EVENTS) {
                    checkpoint();
                }
            });
        };

        const header = strings.levelphase.replace('{$a->level}', data.level).replace('{$a->phase}', data.phase);
        const view = BoardView.create({
            stage,
            runtime,
            shape,
            tiles,
            figureUrl: figure => `${pix}/tiles/${SPECIALS[figure] || FIGURES[figure]}.webp`,
            figureName: figure => nameOf(strings, figure),
            sceneryUrl: `${pix}/stages/${data.stage}.webp`,
            phase: data.phase,
            strings: {
                header,
                covered: strings.coveredtile,
                blocked: strings.blockedtile,
                tray: strings.tray,
                slot: strings.trayslot,
                locked: strings.trayslotlocked,
                live: (used, total) => strings.traystate.replace('{$a->used}', used).replace('{$a->total}', total),
            },
            onTap,
        });
        view.render(rules);

        window.setInterval(checkpoint, SAVE_EVERY_MS);
        document.addEventListener('visibilitychange', () => {
            if (document.visibilityState === 'hidden') {
                checkpoint();
            }
        });
        if (rules.isCleared()) {
            finish();
        } else if (rules.isFull()) {
            trayFull();
        }
    };

    return {init};
});
