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


// Validates layouts/campaign.json (SCOPE 4.6, CA04, CA10). Exits non-zero on any failure.
// - 10 levels x 10 phases; tile count multiple of 3; at most 7 columns x 8 rows; canonical order;
//   no overlap inside a layer; every upper tile fully supported by the layer below.
// - For each layout, SEEDS deals: every figure count is a multiple of 3 and the generator's own
//   play order, replayed through the game rules, wins.
// - Curve: inside a level the win rate never rises; phase 1 of a level is easier than phase 10 of
//   the previous one.
// Run: node validate.js [--seeds 10000] [--file ../../layouts/campaign.json]
'use strict';

const fs = require('fs');
const path = require('path');
const geometry = require('./lib/geometry');
const {generate} = require('./lib/deal');
const {Game} = require('./lib/rules');
const {create} = require('./lib/prng');

const args = process.argv.slice(2);
const opt = (name, def) => (args.includes(name) ? args[args.indexOf(name) + 1] : def);
const SEEDS = Number(opt('--seeds', 10000));
const file = opt('--file', path.join(__dirname, '../../layouts/campaign.json'));
const doc = JSON.parse(fs.readFileSync(file, 'utf8'));
const errors = [];
const fail = (where, msg) => errors.push(`${where}: ${msg}`);

function checkGeometry(where, tiles) {
    if (tiles.length % 3 !== 0) {
        fail(where, `${tiles.length} tiles, not a multiple of 3`);
    }
    const b = geometry.bounds(tiles);
    if (b.cols > 7 || b.rows > 8) {
        fail(where, `${b.cols} x ${b.rows} is larger than 7 x 8`);
    }
    if (JSON.stringify(geometry.sortTiles(tiles)) !== JSON.stringify(tiles)) {
        fail(where, 'tiles are not in canonical order (z, y, x)');
    }
    const cells = new Map();
    for (const [x, y, z] of tiles) {
        if (x % 1 || y % 1 || x < 0 || y < 0 || z < 0) {
            fail(where, `bad position ${x},${y},${z}`);
        }
        for (const [cx, cy] of [[x, y], [x + 1, y], [x, y + 1], [x + 1, y + 1]]) {
            const key = `${cx},${cy},${z}`;
            if (cells.has(key)) {
                fail(where, `overlap inside layer ${z} at ${cx},${cy}`);
            }
            cells.set(key, true);
        }
    }
    for (const [x, y, z] of tiles) {
        if (z === 0) {
            continue;
        }
        for (const [cx, cy] of [[x, y], [x + 1, y], [x, y + 1], [x + 1, y + 1]]) {
            if (!cells.has(`${cx},${cy},${z - 1}`)) {
                fail(where, `tile ${x},${y},${z} is not supported at ${cx},${cy}`);
            }
        }
    }
    return b;
}

function checkDeals(where, board, types, gen) {
    for (let seed = 1; seed <= SEEDS; seed++) {
        const {figures, order} = generate(board, types, gen, create(seed));
        const counts = new Array(types).fill(0);
        for (const f of figures) {
            if (f < 0 || f >= types) {
                fail(where, `seed ${seed}: figure ${f} out of range`);
                return;
            }
            counts[f]++;
        }
        if (counts.some(c => c % 3 !== 0)) {
            fail(where, `seed ${seed}: a figure count is not a multiple of 3`);
            return;
        }
        const game = new Game(board, figures);
        for (const t of order) {
            if (!game.isFree(t) || !game.take(t)) {
                fail(where, `seed ${seed}: the generator's own solution does not play`);
                return;
            }
        }
        if (!game.won()) {
            fail(where, `seed ${seed}: the generator's own solution does not win`);
            return;
        }
    }
}

const t0 = Date.now();
if (doc.levels.length !== 10) {
    fail('campaign', `${doc.levels.length} levels instead of 10`);
}
let prevlast = null;
doc.levels.forEach((lv, li) => {
    if (lv.level !== li + 1 || lv.phases.length !== 10) {
        fail(`level ${li + 1}`, 'wrong level number or phase count');
    }
    lv.phases.forEach((ph, pi) => {
        const where = `L${lv.level}P${ph.phase}`;
        if (ph.phase !== pi + 1) {
            fail(where, 'wrong phase number');
        }
        if (ph.count !== ph.tiles.length) {
            fail(where, 'count does not match the tiles');
        }
        const b = checkGeometry(where, ph.tiles);
        if (b.cols !== ph.cols || b.rows !== ph.rows || b.layers !== ph.layers) {
            fail(where, 'cols/rows/layers do not match the tiles');
        }
        checkDeals(where, geometry.build(ph.tiles), ph.types, ph.gen);
        if (pi > 0 && ph.winrate > lv.phases[pi - 1].winrate) {
            fail(where, `win rate ${ph.winrate} rises above phase ${pi} (${lv.phases[pi - 1].winrate})`);
        }
    });
    const first = lv.phases[0].winrate;
    if (prevlast !== null && first <= prevlast) {
        fail(`L${lv.level}P1`, `win rate ${first} is not above the previous level's last phase (${prevlast})`);
    }
    prevlast = lv.phases[lv.phases.length - 1].winrate;
    process.stderr.write(`level ${lv.level} ok so far (${((Date.now() - t0) / 1000).toFixed(0)} s)\n`);
});

if (errors.length) {
    console.error(errors.join('\n'));
    console.error(`${errors.length} problem(s)`);
    process.exit(1);
}
console.log(`campaign.json valid: 100 layouts, ${SEEDS} deals each, all solvable by construction`);
