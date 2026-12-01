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
    'core/toast',
    'core/modal',
    'core/modal_save_cancel',
    'core/modal_events',
    'core/templates',
    'mod_playerpile/stage/stage',
    'mod_playerpile/stage/runtime',
    'mod_playerpile/stage/sound',
    'mod_playerpile/engine/pile_rules',
    'mod_playerpile/board_view',
    'mod_playerpile/question_modal',
    'mod_playerpile/howtoplay',
], (Ajax, Notification, Str, Toast, Modal, ModalSaveCancel, ModalEvents, Templates, Stage, RuntimeModule, Sound,
    PileRulesModule, BoardView, QuestionModal, HowToPlay) => {
    'use strict';

    // Common figures in the order a level adds them (the first six are the most distinct); 100 and 101 are specials.
    const FIGURES = ['star', 'potion', 'emerald', 'mushroom', 'swords', 'chest', 'key', 'helmet', 'scroll', 'bow', 'torch',
        'coin', 'drumstick', 'axe', 'hourglass', 'quill', 'staff', 'shield'];
    const SPECIALS = {'100': 'question', '101': 'book'};
    const QUESTION = 100;
    const BOOK = 101;
    const SAVE_EVERY_MS = 10000;
    const SAVE_EVERY_EVENTS = 20;
    // The help bar; the second chance is offered when the tray is full instead.
    const HELPS = [
        {key: 'extraslot', icon: 'plus'},
        {key: 'undo', icon: 'rotate-left'},
        {key: 'hint', icon: 'lightbulb'},
        {key: 'shuffle', icon: 'shuffle'},
    ];

    const STRING_KEYS = ['announceextraslot', 'announcehint', 'announcesecondchance', 'announceshuffle', 'announcetake',
        'announcetrio', 'announceundo', 'board', 'boardkeys', 'howto', 'notfree', 'traycontents', 'trayempty',
        'answerforsecondchance', 'backtolobby', 'blockedtile', 'campaigncomplete', 'coveredtile',
        'endphase', 'error', 'freehelpgained', 'freehelps', 'help_extraslot', 'help_hint', 'help_shuffle', 'help_undo',
        'helpblocked', 'helpblockednow', 'helpitemanswer', 'helpitemoffer', 'helpitempay', 'helpquestiontitle', 'helps',
        'hintbuy', 'levelphase', 'nextphase', 'noattemptsleft', 'noattemptsleftbuy',
        'nohint', 'phaselost', 'phaselostbody', 'phasewon', 'phasewonbody', 'questiontitle', 'answerright', 'answerwrong',
        'secondchanceask', 'secondchanceoffer', 'secondchancetitle', 'sound', 'tray', 'trayslot', 'trayslotlocked',
        'traystate', 'tryagain', 'usesecondchance',
        ...FIGURES.map(f => `figure_${f}`), 'figure_question', 'figure_book', 'help_secondchance'];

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
     * Fills the {$a->qty}, {$a->item} and {$a->have} of a string with the price of a PlayerHUD item.
     *
     * @param {string} text The string.
     * @param {object} cost The price.
     * @param {string} cost.item The item, plain text.
     * @param {number} cost.qty Units it costs.
     * @param {number} cost.have Units the student holds.
     * @return {string} Plain text.
     */
    const priced = (text, {item, qty, have}) => text.replace('{$a->qty}', qty).replace('{$a->item}', item)
        .replace('{$a->have}', have);

    /**
     * The HTML of a text node: plain text (an item name the teacher typed) for a dialog that takes HTML.
     *
     * @param {string} text Plain text.
     * @return {string}
     */
    const asHtml = text => {
        const span = document.createElement('span');
        span.textContent = text;
        return span.outerHTML;
    };

    /**
     * Tiles the hint help points at: a free tile that completes a pair in the tray, else two that join a single, else a
     * whole trio of free tiles.
     *
     * @param {object} rules The PileRules of the phase.
     * @return {number[]}
     */
    const hintTiles = rules => {
        const free = rules.freeTiles();
        const byFigure = new Map();
        free.forEach(t => byFigure.set(rules.figures[t], [...(byFigure.get(rules.figures[t]) || []), t]));
        const groups = rules.trayGroups();
        for (const need of [2, 1]) {
            for (const [figure, count] of groups) {
                const tiles = byFigure.get(figure) || [];
                if (count === need && tiles.length >= 3 - need) {
                    return tiles.slice(0, 3 - need);
                }
            }
        }
        for (const tiles of byFigure.values()) {
            if (tiles.length >= 3) {
                return tiles.slice(0, 3);
            }
        }
        return [];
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
        const nameOf = figure => strings[`figure_${SPECIALS[figure] || FIGURES[figure]}`];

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
        const credits = {};
        data.state.credits.forEach(({booster, count}) => {
            credits[booster] = count;
        });
        const state = {
            events: [],
            sent: data.eventoffset,
            undo: [],
            free: data.state.freecredits,
            credits,
            blocked: new Set(data.state.blocked),
            pending: data.state.pendingquestions,
            books: data.state.pendingbooks,
            secondchanceused: false,
            busy: false,
            over: false,
            saving: false,
        };

        /**
         * Applies one event to the rules and the help counters, the way the server's replay does.
         *
         * @param {object} event The event.
         * @param {boolean} counted Whether the help payment still has to be taken from the counters (false on resume,
         *     where the server's counters already include it).
         * @return {number|null} Figure of a trio that vanished.
         */
        const apply = (event, counted) => {
            if (event.t === 'take') {
                const trio = rules.take(event.i);
                state.undo = trio === null ? [...state.undo, event.i] : [];
                return trio;
            }
            if (counted && event.via === 'free') {
                state.free--;
            } else if (counted && event.via === 'answer') {
                state.credits[event.b]--;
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
            apply(event, false);
            state.events.push(event);
        });

        /**
         * Sends the events the server does not have yet; resolves with the server's answer, or null.
         *
         * @param {boolean} [force] Send even with nothing new (to fetch the figures after a shuffle).
         * @return {Promise<object|null>}
         */
        const checkpoint = async(force = false) => {
            if (state.saving || state.over || (!force && state.events.length <= state.sent)) {
                return null;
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
                return result;
            } catch (error) {
                state.over = true;
                await fail(error);
                return null;
            } finally {
                state.saving = false;
            }
        };

        /**
         * Draws a question from the server for a question trio or a help, sending the pending events with it.
         *
         * @param {string} purpose 'tile' or 'booster'.
         * @param {string} booster The help.
         * @return {Promise<object|null>} The question, or null after an error.
         */
        const draw = async(purpose, booster = '') => {
            try {
                const question = await call('draw_question', {
                    cmid,
                    attemptid: data.attemptid,
                    eventoffset: state.sent,
                    events: state.events.slice(state.sent),
                    purpose,
                    booster,
                });
                state.sent = question.eventoffset;
                return question;
            } catch (error) {
                state.over = true;
                await fail(error);
                return null;
            }
        };

        let view = null;
        const helpState = () => {
            const states = {};
            HELPS.forEach(({key}) => {
                let usable = !state.over && !state.blocked.has(key);
                if (key === 'extraslot') {
                    usable = usable && rules.capacity < PileRulesModule.EXTRA_CAPACITY;
                } else if (key === 'undo') {
                    usable = usable && state.undo.length > 0;
                } else if (key === 'hint') {
                    usable = usable && data.hints;
                }
                states[key] = {available: usable, blocked: state.blocked.has(key), paid: (state.credits[key] || 0) > 0};
            });
            return states;
        };
        const redraw = () => {
            view.render(rules);
            view.renderHelps(helpState(), state.free);
        };

        /**
         * Labels of the question dialog, with the price of its hint when it can be bought with a PlayerHUD item.
         *
         * @param {object} question From draw_question.
         * @return {object}
         */
        const questionStrings = question => ({
            right: strings.answerright,
            wrong: strings.answerwrong,
            error: strings.error,
            hintbuy: question.hintcost ? priced(strings.hintbuy, question.hintcost) : '',
        });

        /**
         * Offers to pay a help with the activity's PlayerHUD item instead of a question, when the student holds enough.
         * Resolves with true when bought, false when the student prefers the question, null after an error.
         *
         * @param {string} key The help.
         * @return {Promise<boolean|null>}
         */
        const buyHelp = async key => {
            const cost = data.helpcost;
            if (!cost || cost.have < cost.qty) {
                return false;
            }
            const pay = await ask(strings[`help_${key}`], asHtml(priced(strings.helpitemoffer, cost)), strings.helpitempay,
                strings.helpitemanswer);
            if (!pay) {
                return false;
            }
            try {
                const result = await call('buy_help', {
                    cmid,
                    attemptid: data.attemptid,
                    eventoffset: state.sent,
                    events: state.events.slice(state.sent),
                    booster: key,
                });
                state.sent = result.eventoffset;
                cost.have = result.have;
            } catch (error) {
                state.over = true;
                await fail(error);
                return null;
            }
            state.credits[key] = (state.credits[key] || 0) + 1;
            return true;
        };

        /**
         * Asks the questions of the question trios not served yet; a right answer earns a free help.
         *
         * @return {Promise<boolean>} False when an error ended the game.
         */
        const askTileQuestions = async() => {
            while (state.pending > 0) {
                const question = await draw('tile');
                if (!question) {
                    return false;
                }
                const result = await QuestionModal.ask({cmid, attemptid: data.attemptid, question, title: strings.questiontitle,
                    strings: questionStrings(question), closable: false});
                if (result && result.error) {
                    state.over = true;
                    await fail(result.error);
                    return false;
                }
                if (result) {
                    state.pending--;
                    if (result.correct) {
                        state.free++;
                        Toast.add(strings.freehelpgained);
                    }
                }
                redraw();
            }
            return true;
        };

        /**
         * Opens the cards of the book trios not served yet, one dialog each.
         *
         * @return {Promise<boolean>} False when an error ended the game.
         */
        const openCards = async() => {
            while (state.books > 0) {
                let card;
                try {
                    card = await call('open_card', {
                        cmid,
                        attemptid: data.attemptid,
                        eventoffset: state.sent,
                        events: state.events.slice(state.sent),
                    });
                } catch (error) {
                    state.over = true;
                    await fail(error);
                    return false;
                }
                state.sent = card.eventoffset;
                state.books--;
                const {html, js} = await Templates.renderForPromise('mod_playerpile/card_modal', {content: card.content});
                // The title arrives as plain text and the modal writes its title as HTML: it goes in as a text node.
                const heading = document.createElement('span');
                heading.textContent = card.title;
                const modal = await Modal.create({title: heading.outerHTML, body: html, removeOnClose: true,
                    isVerticallyCentered: true});
                Templates.runTemplateJS(js);
                await new Promise(resolve => {
                    const root = modal.getRoot()[0];
                    modal.getRoot().on(ModalEvents.hidden, () => resolve());
                    root.querySelector('[data-action="pl-card-close"]').addEventListener('click', () => modal.hide());
                    modal.show();
                    root.querySelector('.pl-card-content').focus();
                });
            }
            return true;
        };

        /**
         * Pays for a help: a help already paid, else a free help, else the PlayerHUD item, else a question. Resolves
         * with how it was paid ('answer' for a help paid in advance, by a right answer or the item, or 'free'), or null
         * when it was not (closed, wrong answer, error).
         *
         * @param {string} key The help.
         * @return {Promise<string|null>}
         */
        const pay = async key => {
            if ((state.credits[key] || 0) > 0) {
                return 'answer';
            }
            if (state.free > 0) {
                return 'free';
            }
            const bought = await buyHelp(key);
            if (bought === null) {
                return null;
            }
            if (bought) {
                return 'answer';
            }
            const question = await draw('booster', key);
            if (!question) {
                return null;
            }
            const title = strings.helpquestiontitle.replace('{$a}', strings[`help_${key}`]);
            const result = await QuestionModal.ask({cmid, attemptid: data.attemptid, question, title,
                strings: questionStrings(question)});
            if (result && result.error) {
                state.over = true;
                await fail(result.error);
                return null;
            }
            if (!result) {
                return null;
            }
            if (!result.correct) {
                state.blocked.add(key);
                Toast.add(strings.helpblockednow.replace('{$a}', strings[`help_${key}`]), {type: 'warning'});
                redraw();
                return null;
            }
            state.credits[key] = (state.credits[key] || 0) + 1;
            return 'answer';
        };

        /**
         * Logs and applies a paid help.
         *
         * @param {string} key The help.
         * @param {string} via 'answer' or 'free'.
         * @return {Promise<void>}
         */
        const useHelp = async(key, via) => {
            const event = {t: 'boost', i: -1, b: key, via};
            const undone = state.undo[state.undo.length - 1];
            apply(event, true);
            state.events.push(event);
            let message = '';
            if (key === 'shuffle') {
                // The new arrangement comes from the server's replay, which draws it with the attempt's seed.
                const result = await checkpoint(true);
                if (result) {
                    rules.figures = result.figures;
                }
                message = strings.announceshuffle;
            } else if (key === 'hint') {
                const tiles = hintTiles(rules);
                view.hint(tiles);
                message = strings.announcehint.replace('{$a}', nameOf(rules.figures[tiles[0]]));
            } else if (key === 'undo') {
                message = strings.announceundo.replace('{$a}', nameOf(rules.figures[undone]));
            } else if (key === 'extraslot') {
                message = strings.announceextraslot;
            } else if (key === 'secondchance') {
                message = strings.announcesecondchance;
            }
            redraw();
            view.announce(`${message} ${trayText()}`);
        };

        /**
         * What the tray holds, for screen reader users: how many slots are used and each figure with its count.
         *
         * @return {string}
         */
        const trayText = () => {
            if (!rules.tray.length) {
                return strings.trayempty;
            }
            const counts = new Map();
            rules.trayDisplay().forEach(t => counts.set(rules.figures[t], (counts.get(rules.figures[t]) || 0) + 1));
            const list = [...counts].map(([figure, count]) => `${nameOf(figure)} (${count})`).join(', ');
            const used = strings.traystate.replace('{$a->used}', rules.tray.length).replace('{$a->total}', rules.capacity);
            return strings.traycontents.replace('{$a->state}', used).replace('{$a->list}', list);
        };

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
            const next = won ? strings.nextphase : strings.tryagain;
            // The campaign is over when every phase is won or, after a defeat, no defeat is left: only the way back.
            if (result.complete || result.attemptsleft === 0) {
                if (result.complete) {
                    body = strings.campaigncomplete;
                } else {
                    // With a PlayerHUD item for one more defeat, the campaign is not over: the Lobby sells it.
                    body = result.canbuyretry ? strings.noattemptsleftbuy : strings.noattemptsleft;
                }
                const modal = await Notification.alert(won ? strings.phasewon : strings.phaselost, body, strings.backtolobby);
                modal.getRoot().on(ModalEvents.hidden, () => {
                    window.location.href = lobby;
                });
                return;
            }
            const again = await ask(won ? strings.phasewon : strings.phaselost, body, next, strings.backtolobby);
            if (again) {
                window.location.reload();
            } else {
                window.location.href = lobby;
            }
        };

        /**
         * The tray is full: offers the second chance, paid with a free help or a right answer, or ends the phase.
         *
         * @return {Promise<void>}
         */
        const trayFull = async() => {
            const possible = data.secondchance && !state.secondchanceused && !state.blocked.has('secondchance');
            if (possible) {
                const free = (state.credits.secondchance || 0) > 0 || state.free > 0;
                const offer = free ? strings.secondchanceoffer : strings.secondchanceask;
                const yes = free ? strings.usesecondchance : strings.answerforsecondchance;
                if (await ask(strings.secondchancetitle, offer, yes, strings.endphase)) {
                    const via = await pay('secondchance');
                    if (via) {
                        await useHelp('secondchance', via);
                        return;
                    }
                }
            }
            await finish();
        };

        /**
         * After a move: questions for a question trio, then the end of the phase or a checkpoint.
         *
         * @param {number|null} trio Figure of the trio that vanished.
         * @return {Promise<void>}
         */
        const afterMove = async trio => {
            if (trio === QUESTION) {
                state.pending++;
            } else if (trio === BOOK) {
                state.books++;
            }
            if (state.books > 0 && !await openCards()) {
                return;
            }
            if (state.pending > 0 && !await askTileQuestions()) {
                return;
            }
            if (rules.isCleared()) {
                await finish();
            } else if (rules.isFull()) {
                await trayFull();
            } else if (state.events.length - state.sent >= SAVE_EVERY_EVENTS) {
                await checkpoint();
            }
        };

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
            view.hint([]);
            view.fly(i, figure, slot, async() => {
                const event = {t: 'take', i, b: '', via: ''};
                const trio = apply(event, true);
                state.events.push(event);
                if (trio !== null) {
                    sound.playEffect('match');
                }
                redraw();
                const taken = strings.announcetake.replace('{$a}', nameOf(figure));
                const cleared = trio === null ? '' : ` ${strings.announcetrio.replace('{$a}', nameOf(trio))}`;
                view.announce(`${taken}${cleared} ${trayText()}`);
                await afterMove(trio);
                state.busy = false;
            });
        };

        const onHelp = async key => {
            const available = helpState()[key].available;
            if (state.busy || state.over || !available) {
                if (state.blocked.has(key)) {
                    Toast.add(strings.helpblocked.replace('{$a}', strings[`help_${key}`]), {type: 'warning'});
                }
                return;
            }
            if (key === 'hint' && hintTiles(rules).length === 0) {
                Toast.add(strings.nohint);
                return;
            }
            state.busy = true;
            try {
                const via = await pay(key);
                if (via) {
                    await useHelp(key, via);
                }
            } finally {
                state.busy = false;
            }
        };

        const header = strings.levelphase.replace('{$a->level}', data.level).replace('{$a->phase}', data.phase);
        view = BoardView.create({
            stage,
            runtime,
            shape,
            tiles,
            figureUrl: figure => `${pix}/tiles/${SPECIALS[figure] || FIGURES[figure]}.webp`,
            figureName: nameOf,
            sceneryUrl: `${pix}/stages/${data.stage}.webp`,
            phase: data.phase,
            strings: {
                header,
                covered: strings.coveredtile,
                blocked: strings.blockedtile,
                tray: strings.tray,
                slot: strings.trayslot,
                locked: strings.trayslotlocked,
                helps: strings.helps,
                freehelps: strings.freehelps,
                helpblocked: strings.helpblocked,
                board: strings.board,
                keys: strings.boardkeys,
                notfree: strings.notfree,
                howto: strings.howto,
            },
            onTap,
            helps: HELPS.map(help => ({...help, label: strings[`help_${help.key}`]})),
            onHelp,
            onHowTo: () => HowToPlay.show(),
        });
        redraw();
        // The first time a user opens a PlayerPile game anywhere on the site, the rules come up before the first move.
        if (container.dataset.howto === '1') {
            await HowToPlay.show();
        }

        window.setInterval(checkpoint, SAVE_EVERY_MS);
        document.addEventListener('visibilitychange', () => {
            if (document.visibilityState === 'hidden') {
                checkpoint();
            }
        });
        state.busy = true;
        await afterMove(null);
        state.busy = false;
    };

    return {init};
});
