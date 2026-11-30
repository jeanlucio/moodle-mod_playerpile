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


// Deal generator (SCOPE 4.5): assigns figures to a fixed layout so that a solution always exists.
// It plays the board forward: repeatedly takes a tile that is free at that moment and decides its
// figure, either continuing a trio that is still open in the (virtual) tray or opening a new one.
// The order it took the tiles in is a valid play, so every deal is solvable by construction.
// This is the reference the PHP generator (classes/local/deal_generator.php) mirrors draw for
// draw: it only draws through prng.pick() and rng() < p, over arrays in the canonical tile order.
//
// gen.maxopen  open trios allowed at once (1..3): how far apart equal tiles can be buried.
// gen.maxtray  tray size the construction may reach (maxopen + 1 .. 5, the tray has 6 slots).
// gen.pnew     chance of opening a new trio when both choices are allowed.
'use strict';

const {pick} = require('./prng');

// Figure codes of the special tiles; common figures are 0 .. types - 1.
const QUESTION = 100;
const BOOK = 101;
// Share of the trio order where the special trios are inserted: books among the first trios
// opened (upper layers, read early), questions among the last ones (lower layers).
const SPECIAL_SPREAD = 0.4;

function check(gen) {
    if (gen.maxopen < 1 || gen.maxopen > 3 || gen.maxtray < gen.maxopen + 1 || gen.maxtray > 5) {
        throw new Error(`bad generator parameters ${JSON.stringify(gen)}`);
    }
}

// Special trios a phase gets (SCOPE 4.3): together at most a third of the trios, rounded down,
// questions first.
function specialCounts(trios, questions, books) {
    const cap = Math.floor(trios / 3);
    const q = Math.min(questions, cap);
    return {questions: q, books: Math.min(books, cap - q)};
}

function shuffle(rng, a) {
    for (let i = a.length - 1; i > 0; i--) {
        const j = pick(rng, i + 1);
        const t = a[i];
        a[i] = a[j];
        a[j] = t;
    }
}

// Figure of each trio, in the order trios get opened: common types spread as evenly as possible
// (the extra trios go to randomly chosen types), shuffled (Fisher-Yates); then the special trios
// are inserted, books near the front and questions near the back.
function trioFigures(rng, trios, types, specials) {
    const common = trios - specials.questions - specials.books;
    const order = [];
    for (let t = 0; t < types; t++) {
        order.push(t);
    }
    shuffle(rng, order);
    const list = [];
    for (let i = 0; i < common; i++) {
        list.push(order[i % types]);
    }
    shuffle(rng, list);
    for (let k = 0; k < specials.books; k++) {
        list.splice(pick(rng, Math.ceil(list.length * SPECIAL_SPREAD) + 1), 0, BOOK);
    }
    for (let k = 0; k < specials.questions; k++) {
        list.splice(list.length - pick(rng, Math.ceil(list.length * SPECIAL_SPREAD) + 1), 0, QUESTION);
    }
    return list;
}

function insertSorted(a, v) {
    let lo = 0;
    let hi = a.length;
    while (lo < hi) {
        const mid = (lo + hi) >> 1;
        if (a[mid] < v) {
            lo = mid + 1;
        } else {
            hi = mid;
        }
    }
    a.splice(lo, 0, v);
}

// Decides the figure of the tile just taken: continue an open trio or open a new one. Updates open
// and pending in place and returns {figure, tray} (the new virtual tray size).
function chooseFigure(open, pending, tray, left, limits, rng) {
    const need = open.reduce((s, o) => s + 3 - o.count, 0);
    const canopen = pending.length > 0 && open.length < limits.maxopen && tray + 1 <= limits.maxtray &&
        left - 1 >= need + 2 && pending.some(f => !open.some(o => o.figure === f));
    const cont = [];
    for (let k = 0; k < open.length; k++) {
        const after = open[k].count === 2 ? tray - 2 : tray + 1;
        if (after <= limits.maxtray) {
            cont.push(k);
        }
    }
    if (canopen && (cont.length === 0 || rng() < limits.pnew)) {
        // The first pending figure that is not already open, so two open trios never share a
        // figure (the real tray would merge them).
        const idx = pending.findIndex(f => !open.some(o => o.figure === f));
        const figure = pending.splice(idx, 1)[0];
        open.push({figure, count: 1});
        return {figure, tray: tray + 1};
    }
    if (cont.length === 0) {
        throw new Error('generator dead end');
    }
    const k = cont[pick(rng, cont.length)];
    const figure = open[k].figure;
    if (open[k].count === 2) {
        open.splice(k, 1);
        return {figure, tray: tray - 2};
    }
    open[k].count = 2;
    return {figure, tray: tray + 1};
}

// The construction itself, shared by the first deal and the shuffle help. Takes the tiles still on
// the board (removed[i] = 1 for the others), the trios already open in the tray and the trios
// still to open; fills figures[] for the remaining tiles and returns the play order it used.
function construct(board, removed, open, pending, limits, rng, figures) {
    const n = board.n;
    const block = new Int32Array(n);
    const free = [];
    let left = 0;
    for (let i = 0; i < n; i++) {
        if (removed[i]) {
            continue;
        }
        left++;
        for (const j of board.coverers[i]) {
            if (!removed[j]) {
                block[i]++;
            }
        }
        if (block[i] === 0) {
            free.push(i);
        }
    }
    let tray = open.reduce((s, o) => s + o.count, 0);
    const order = [];

    while (left > 0) {
        const tile = free.splice(pick(rng, free.length), 1)[0];
        const decided = chooseFigure(open, pending, tray, left, limits, rng);
        const figure = decided.figure;
        tray = decided.tray;
        figures[tile] = figure;
        order.push(tile);
        left--;
        for (const k of board.below[tile]) {
            if (removed[k]) {
                continue;
            }
            block[k]--;
            if (block[k] === 0) {
                insertSorted(free, k);
            }
        }
    }
    return order;
}

// First deal of an attempt. Returns {figures, order}: figure per tile (canonical order) and the
// solution play order.
function generate(board, types, gen, rng, specials = {questions: 0, books: 0}) {
    check(gen);
    const n = board.n;
    if (n % 3 !== 0) {
        throw new Error('tile count is not a multiple of 3');
    }
    const pending = trioFigures(rng, n / 3, types, specials);
    const figures = new Int32Array(n).fill(-1);
    const order = construct(board, new Uint8Array(n), [], pending, gen, rng, figures);
    return {figures, order};
}

// Shuffle help (SCOPE 4.2): gives the tiles still on the board a new arrangement of the same
// figures that can still be won from the current tray. tray is a list of [figure, count] (1 or 2);
// capacity is the tray size (6, or 7 with the extra slot). When the tray already holds as many
// single tiles as it can afford (no arrangement can win), the figures are permuted at random.
// Returns {figures, order} for the whole board (removed tiles keep their figure); order is empty in
// the random case.
function reshuffle(board, removed, figures, tray, capacity, gen, rng) {
    const remaining = new Map();
    for (let i = 0; i < board.n; i++) {
        if (!removed[i]) {
            remaining.set(figures[i], (remaining.get(figures[i]) || 0) + 1);
        }
    }
    const open = tray.map(([figure, count]) => ({figure, count})).sort((a, b) => a.figure - b.figure);
    for (const o of open) {
        remaining.set(o.figure, (remaining.get(o.figure) || 0) - (3 - o.count));
    }
    const pending = [];
    for (const f of [...remaining.keys()].sort((a, b) => a - b)) {
        for (let k = 0; k < remaining.get(f) / 3; k++) {
            pending.push(f);
        }
    }
    shuffle(rng, pending);
    const maxtray = capacity - 1;
    const out = Int32Array.from(figures);
    if (open.length > maxtray - 1) {
        const tiles = [];
        const figs = [];
        for (let i = 0; i < board.n; i++) {
            if (!removed[i]) {
                tiles.push(i);
                figs.push(figures[i]);
            }
        }
        shuffle(rng, figs);
        tiles.forEach((t, k) => {
            out[t] = figs[k];
        });
        return {figures: out, order: []};
    }
    const limits = {maxopen: Math.min(maxtray - 1, Math.max(gen.maxopen, open.length)), maxtray, pnew: gen.pnew};
    const order = construct(board, removed, open, pending, limits, rng, out);
    return {figures: out, order};
}

module.exports = {generate, reshuffle, specialCounts, check, QUESTION, BOOK};
