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


// Writes tests/fixtures/engine_vectors.json: PRNG sequences, deals (with and without special tiles)
// and shuffles from a mid-game tray, all computed by the JavaScript reference. The PHP tests must
// reproduce every one exactly. Run after any change to lib/prng.js or lib/deal.js:
// node vectors.js
'use strict';

const fs = require('fs');
const path = require('path');
const geometry = require('./lib/geometry');
const {create} = require('./lib/prng');
const {generate, reshuffle, specialCounts} = require('./lib/deal');
const {Game} = require('./lib/rules');

const campaign = JSON.parse(fs.readFileSync(path.join(__dirname, '../../layouts/campaign.json'), 'utf8'));
const phaseOf = (level, phase) => campaign.levels[level - 1].phases[phase - 1];

const prng = [0, 1, 42, 2026113000, 4294967295].map(seed => {
    const rng = create(seed);
    return {seed, values: Array.from({length: 8}, () => rng())};
});

const picks = [[1, 1], [2, 7], [3, 5], [6, 2], [8, 9], [10, 10]];
const deals = [];
const shuffles = [];
for (const [level, phase] of picks) {
    const ph = phaseOf(level, phase);
    const board = geometry.build(ph.tiles);
    const trios = ph.count / 3;
    for (const seed of [1, 7, 123456]) {
        for (const [q, b] of [[0, 0], [2, 1], [5, 3]]) {
            const specials = specialCounts(trios, q, b);
            const deal = generate(board, ph.types, ph.gen, create(seed), specials);
            deals.push({level, phase, seed, specials, figures: Array.from(deal.figures), order: deal.order});
        }
        // A shuffle from the state after a third of the generator's own solution.
        const deal = generate(board, ph.types, ph.gen, create(seed), specialCounts(trios, 2, 1));
        const game = new Game(board, deal.figures);
        for (const t of deal.order.slice(0, Math.floor(deal.order.length / 3))) {
            game.take(t);
        }
        const tray = [...game.tray.entries()].map(([f, c]) => [f, c]);
        for (const capacity of [6, 7]) {
            const out = reshuffle(board, game.removed, deal.figures, tray, capacity, ph.gen, create(seed + 99));
            shuffles.push({
                level, phase, seed, capacity, tray,
                removed: Array.from(game.removed, v => v === 1),
                before: Array.from(deal.figures),
                figures: Array.from(out.figures),
                order: out.order,
            });
        }
    }
}

const file = path.join(__dirname, '../../tests/fixtures/engine_vectors.json');
fs.writeFileSync(file, JSON.stringify({prng, deals, shuffles}) + '\n');
process.stderr.write(`wrote ${file}: ${deals.length} deals, ${shuffles.length} shuffles\n`);
