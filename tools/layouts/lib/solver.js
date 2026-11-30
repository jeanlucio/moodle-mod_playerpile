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


// Solver (SCOPE 4.6 step 3): plays deals with a "reasonable player" policy and measures the win
// rate, the difficulty score of a layout. The player sees what a student sees: the figures of free
// tiles and of partly covered ones, never fully covered ones. No helps, no second chance: the score
// is the bare difficulty, and the helps only make real play easier.
'use strict';

const {Game} = require('./rules');
const {generate} = require('./deal');
const {create} = require('./prng');

// Value of starting a new trio with a figure that has fc free tiles.
function startValue(fc) {
    if (fc >= 3) {
        return 120;
    }
    return fc === 2 ? 40 : 0;
}

// Picks the next tile. noise blurs the scores so repeated games differ, like real players do.
function choose(game, rng, noise) {
    const free = game.freeTiles();
    const fig = game.fig;
    const freeCount = new Map();
    const seen = new Map();
    for (const t of free) {
        freeCount.set(fig[t], (freeCount.get(fig[t]) || 0) + 1);
    }
    for (let i = 0; i < game.b.n; i++) {
        if (!game.isFree(i) && game.isVisible(i)) {
            seen.set(fig[i], (seen.get(fig[i]) || 0) + 1);
        }
    }
    const size = game.traySize;
    let best = -1;
    let bestscore = -Infinity;
    for (const t of free) {
        const f = fig[t];
        const c = game.tray.get(f) || 0;
        let score;
        if (c === 2) {
            score = 1000;
        } else if (size + 1 >= 6) {
            score = -100000;
        } else {
            const fc = freeCount.get(f);
            const sc = seen.get(f) || 0;
            if (c === 1) {
                score = 200 + (fc >= 2 ? 150 : 0) + 10 * sc;
            } else {
                score = startValue(fc) + 5 * sc - 25 * size;
            }
            let unblock = 0;
            for (const k of game.b.below[t]) {
                if (game.block[k] === 1) {
                    unblock++;
                }
            }
            score += 8 * unblock - 30 * Math.max(0, size - 3);
        }
        score += noise * (rng() - 0.5);
        if (score > bestscore) {
            bestscore = score;
            best = t;
        }
    }
    return best;
}

function play(board, figures, rng, noise) {
    const game = new Game(board, figures);
    while (game.left > 0) {
        if (!game.take(choose(game, rng, noise))) {
            return false;
        }
    }
    return game.won();
}

// Win rate over `games` deals (seeds seed0 .. seed0 + games - 1).
function winRate(board, types, gen, games, seed0 = 1, noise = 40) {
    let wins = 0;
    for (let g = 0; g < games; g++) {
        const deal = generate(board, types, gen, create(seed0 + g));
        if (play(board, deal.figures, create((seed0 + g) ^ 0x5bd1e995), noise)) {
            wins++;
        }
    }
    return wins / games;
}

module.exports = {winRate, play, choose};
