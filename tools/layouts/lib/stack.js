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


// Stacking (SCOPE 4.6 step 2): turns a flat silhouette (a mask on the tile grid, at most 7 x 8)
// into a layered layout. Each new layer sits on the layer below with an offset of (0,0), (1,0),
// (0,1) or (1,1) half-tiles, and a position is used only if every half-cell under it is covered
// by the layer below (full support, so nothing floats). "thin" drops a share of the supported
// positions, mirrored left/right so symmetric silhouettes stay symmetric.
'use strict';

const {create} = require('./prng');

const OFFSETS = {A: [0, 0], H: [1, 0], V: [0, 1], O: [1, 1]};

// Next offset along one axis: 0 becomes 1 and 1 becomes 0.
function flip(offset) {
    return offset ? offset - 1 : offset + 1;
}

function parseSilhouettes(text) {
    const out = [];
    let cur = null;
    for (const raw of text.split('\n')) {
        const line = raw.trimEnd();
        if (line.startsWith('=')) {
            cur = {name: line.slice(1).trim(), rows: []};
            out.push(cur);
        } else if (cur && /^[.#]+$/.test(line)) {
            cur.rows.push(line);
        }
    }
    for (const s of out) {
        const w = Math.max(...s.rows.map(r => r.length));
        if (w > 7 || s.rows.length > 8) {
            throw new Error(`silhouette ${s.name} is larger than 7 x 8`);
        }
        s.width = w;
        s.height = s.rows.length;
    }
    return out;
}

// Recipe: {layers: 'OHA...' (one letter per layer above the base), thin: [0..1 per layer],
// seed}. Returns tiles [x, y, z] in half-tile units.
function stack(sil, recipe) {
    const rng = create(recipe.seed);
    const width2 = sil.width * 2;
    let layer = [];
    sil.rows.forEach((row, r) => {
        for (let c = 0; c < row.length; c++) {
            if (row[c] === '#') {
                layer.push([c * 2, r * 2]);
            }
        }
    });
    const tiles = layer.map(([x, y]) => [x, y, 0]);
    let ox = 0;
    let oy = 0;
    for (let z = 1; z <= recipe.layers.length; z++) {
        const [dx, dy] = OFFSETS[recipe.layers[z - 1]];
        // The offset alternates direction so repeated offset layers stay inside the base.
        const nx = dx ? flip(ox) : ox;
        const ny = dy ? flip(oy) : oy;
        const cells = new Set(layer.flatMap(([x, y]) => [`${x},${y}`, `${x + 1},${y}`, `${x},${y + 1}`,
            `${x + 1},${y + 1}`]));
        const cand = [];
        for (let y = ny; y < 16; y += 2) {
            for (let x = nx; x < 14; x += 2) {
                if (cells.has(`${x},${y}`) && cells.has(`${x + 1},${y}`) && cells.has(`${x},${y + 1}`) &&
                    cells.has(`${x + 1},${y + 1}`)) {
                    cand.push([x, y]);
                }
            }
        }
        const thin = recipe.thin[z - 1] || 0;
        const keep = new Map();
        for (const [x, y] of cand) {
            const mirror = `${width2 - 2 - x},${y}`;
            const key = `${x},${y}`;
            if (keep.has(mirror)) {
                keep.set(key, keep.get(mirror));
            } else {
                keep.set(key, rng() >= thin);
            }
        }
        const next = cand.filter(([x, y]) => keep.get(`${x},${y}`));
        if (next.length === 0) {
            break;
        }
        next.forEach(([x, y]) => tiles.push([x, y, z]));
        layer = next;
        ox = nx;
        oy = ny;
    }
    return trimToThree(tiles, width2);
}

// Removes one or two tiles from the top layer so the total is a multiple of 3: a tile on the
// vertical axis if there is one (keeps symmetry), else the most central tile. Only top-layer tiles
// are removed, so nothing is left without support.
function trimToThree(tiles, width2) {
    const axis = width2 / 2 - 1;
    while (tiles.length % 3 !== 0) {
        const topz = Math.max(...tiles.map(t => t[2]));
        const top = tiles.filter(t => t[2] === topz);
        top.sort((a, b) => Math.abs(a[0] - axis) - Math.abs(b[0] - axis) || a[1] - b[1]);
        tiles.splice(tiles.indexOf(top[0]), 1);
    }
    return tiles;
}

module.exports = {parseSilhouettes, stack};
