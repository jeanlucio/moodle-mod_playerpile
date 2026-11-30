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


// Builds layouts/campaign.json (SCOPE 4.6): for each of the 100 phases, searches silhouettes and
// stacking recipes for a layout whose measured win rate is close to the target of the sawtooth
// curve, then orders each level's phases by the confirmed win rate. Deterministic: same files,
// same output. Run: node build.js [--out ../../layouts/campaign.json]
'use strict';

const fs = require('fs');
const path = require('path');
const {parseSilhouettes, stack} = require('./lib/stack');
const geometry = require('./lib/geometry');
const {winRate} = require('./lib/solver');
const {create, pick} = require('./lib/prng');
const curve = require('./curve');

const SCREEN_GAMES = 200;
const CONFIRM_GAMES = 1000;
const TOLERANCE = 0.025;
const MAX_TRIES = 250;
const MAX_LOOPS = 20000;
const MAX_USES = 5;
const RELIEF = 0.02;

const args = process.argv.slice(2);
const out = args.includes('--out') ? args[args.indexOf('--out') + 1] :
    path.join(__dirname, '../../layouts/campaign.json');
const only = args.includes('--levels') ? args[args.indexOf('--levels') + 1].split(',').map(Number) : null;

const sils = parseSilhouettes(fs.readFileSync(path.join(__dirname, 'silhouettes.txt'), 'utf8'));
const rng = create(20261130);
const uses = new Map();

function normalise(tiles) {
    const minx = Math.min(...tiles.map(t => t[0]));
    const miny = Math.min(...tiles.map(t => t[1]));
    return geometry.sortTiles(tiles.map(([x, y, z]) => [x - minx, y - miny, z]));
}

function randomRecipe(level) {
    const [lmin, lmax] = curve.layers(level);
    const count = lmin - 1 + pick(rng, lmax - lmin + 1);
    const letters = level >= 7 ? 'OOHVAA' : 'OOOHHVVA';
    let layers = '';
    const thin = [];
    for (let i = 0; i < count; i++) {
        layers += letters[pick(rng, letters.length)];
        thin.push(Math.round(rng() * curve.maxThin(level) * 100) / 100);
    }
    return {layers, thin, seed: 1 + pick(rng, 1e9)};
}

// Fine adjustment through pnew (more new trios opened = equal tiles buried further apart =
// harder), by bisection inside [0.05, 0.98]. Keeps the closest value found.
function tune(cand, target, level, phase) {
    const board = geometry.build(cand.tiles);
    let lo = 0.05;
    let hi = 0.98;
    for (let step = 0; step < 7; step++) {
        const p = Math.round((lo + hi) * 50) / 100;
        const gen = {...cand.gen, pnew: p};
        const w = winRate(board, cand.types, gen, SCREEN_GAMES, 1000 * level + phase);
        if (Math.abs(w - target) < Math.abs(cand.screen - target)) {
            cand.gen = gen;
            cand.screen = w;
        }
        if (Math.abs(w - target) <= TOLERANCE) {
            return;
        }
        if (w > target) {
            lo = p;
        } else {
            hi = p;
        }
    }
}

function searchSlot(level, phase, previous, override = null) {
    const target = override === null ? curve.target(level, phase) : override;
    const [nmin, nmax] = curve.tiles(level, phase);
    const types = curve.types(level);
    const [pmin, pmax] = curve.pnew(level);
    const gen0 = curve.gen(level, phase);
    const usedInLevel = new Set(previous.filter(p => p.level === level).map(p => p.silhouette));
    const lastsil = previous.length ? previous[previous.length - 1].silhouette : null;
    let best = null;
    let tries = 0;
    for (let loops = 0; loops < MAX_LOOPS && tries < MAX_TRIES; loops++) {
        const sil = sils[pick(rng, sils.length)];
        if (usedInLevel.has(sil.name) || sil.name === lastsil || (uses.get(sil.name) || 0) >= MAX_USES) {
            continue;
        }
        const recipe = randomRecipe(level);
        const tiles = normalise(stack(sil, recipe));
        if (tiles.length < nmin || tiles.length > nmax) {
            continue;
        }
        const b = geometry.bounds(tiles);
        if (b.cols > 7 || b.rows > 8) {
            continue;
        }
        const gen = {...gen0, pnew: Math.round((pmin + rng() * (pmax - pmin)) * 100) / 100};
        const board = geometry.build(tiles);
        tries++;
        const w = winRate(board, types, gen, SCREEN_GAMES, 1000 * level + phase);
        const cand = {silhouette: sil.name, recipe, tiles, types, gen, screen: w, bounds: b};
        if (!best || Math.abs(w - target) < Math.abs(best.screen - target)) {
            best = cand;
        }
        if (Math.abs(w - target) <= TOLERANCE) {
            break;
        }
    }
    if (!best) {
        throw new Error(`no layout found for level ${level} phase ${phase}`);
    }
    if (Math.abs(best.screen - target) > TOLERANCE) {
        tune(best, target, level, phase);
    }
    best.winrate = winRate(geometry.build(best.tiles), best.types, best.gen, CONFIRM_GAMES, 500000);
    best.target = target;
    uses.set(best.silhouette, (uses.get(best.silhouette) || 0) + 1);
    return best;
}

function needsRelief(slots, prevlast) {
    return prevlast !== null && slots[0].winrate < prevlast + RELIEF;
}

const chosen = [];
const levels = [];
for (let level = 1; level <= 10; level++) {
    if (only && !only.includes(level)) {
        continue;
    }
    const slots = [];
    for (let phase = 1; phase <= 10; phase++) {
        const c = searchSlot(level, phase, chosen);
        c.level = level;
        chosen.push(c);
        slots.push(c);
        process.stderr.write(`L${level}P${phase} ${c.silhouette} n=${c.tiles.length} z=${c.bounds.layers} ` +
            `target=${c.target.toFixed(2)} win=${c.winrate.toFixed(3)}\n`);
    }
    // Easiest first: the confirmed win rate decides the order inside the level.
    slots.sort((a, b) => b.winrate - a.winrate);
    // Sawtooth relief: the easiest phase must beat the previous level's last phase by RELIEF. If
    // not, that phase is searched again with an easier target.
    const prevlast = levels.length ? levels[levels.length - 1].phases[9].winrate : null;
    for (let retry = 0; retry < 4 && needsRelief(slots, prevlast); retry++) {
        const old = slots.shift();
        chosen.splice(chosen.indexOf(old), 1);
        uses.set(old.silhouette, uses.get(old.silhouette) - 1);
        const c = searchSlot(level, 1, chosen, Math.min(0.99, prevlast + 2 * RELIEF));
        c.level = level;
        chosen.push(c);
        slots.push(c);
        slots.sort((a, b) => b.winrate - a.winrate);
        process.stderr.write(`L${level} relief: replaced ${old.silhouette} (${old.winrate.toFixed(3)}) with ` +
            `${c.silhouette} (${c.winrate.toFixed(3)})\n`);
    }
    if (needsRelief(slots, prevlast)) {
        throw new Error(`level ${level}: no phase easier than the previous level's last one`);
    }
    levels.push({
        level,
        phases: slots.map((c, i) => ({
            phase: i + 1,
            silhouette: c.silhouette,
            recipe: c.recipe,
            types: c.types,
            gen: c.gen,
            winrate: Math.round(c.winrate * 1000) / 1000,
            count: c.tiles.length,
            cols: c.bounds.cols,
            rows: c.bounds.rows,
            layers: c.bounds.layers,
            tiles: c.tiles,
        })),
    });
}

const doc = {
    format: 1,
    generated: 'tools/layouts/build.js',
    tray: 6,
    maxcols: 7,
    maxrows: 8,
    levels,
};
// One tile per line keeps the file diffable without making it huge.
const json = JSON.stringify(doc, null, 1).replace(/\[\n\s+(-?\d+),\n\s+(-?\d+),\n\s+(-?\d+)\n\s+\]/g, '[$1,$2,$3]');
fs.writeFileSync(out, json + '\n');
process.stderr.write(`wrote ${out}\n`);
