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


// Board geometry on the half-tile grid. A tile at (x, y, z) covers the half-cells
// [x, x + 2) x [y, y + 2) on layer z. Tile A blocks tile B when A is on a higher layer and
// their squares overlap at all (no "free side" rule, unlike Mahjong solitaire).
'use strict';

// Canonical tile order used everywhere (JSON, generator, PHP): by z, then y, then x.
function sortTiles(tiles) {
    return tiles.slice().sort((a, b) => a[2] - b[2] || a[1] - b[1] || a[0] - b[0]);
}

// Precomputes, for each tile, the tiles above it that block it (coverers) and, for each of its
// four half-cells, the tiles above that cover that cell (to know when a figure is visible).
function build(tiles) {
    const n = tiles.length;
    const coverers = [];
    const below = [];
    const cellCoverers = [];
    for (let i = 0; i < n; i++) {
        coverers.push([]);
        below.push([]);
        cellCoverers.push([[], [], [], []]);
    }
    for (let i = 0; i < n; i++) {
        const [xi, yi, zi] = tiles[i];
        for (let j = 0; j < n; j++) {
            const [xj, yj, zj] = tiles[j];
            if (zj <= zi || Math.abs(xi - xj) >= 2 || Math.abs(yi - yj) >= 2) {
                continue;
            }
            coverers[i].push(j);
            below[j].push(i);
            for (let q = 0; q < 4; q++) {
                const cx = xi + (q & 1);
                const cy = yi + (q >> 1);
                if (cx >= xj && cx < xj + 2 && cy >= yj && cy < yj + 2) {
                    cellCoverers[i][q].push(j);
                }
            }
        }
    }
    return {tiles, n, coverers, below, cellCoverers};
}

function bounds(tiles) {
    let maxx = 0;
    let maxy = 0;
    let maxz = 0;
    for (const [x, y, z] of tiles) {
        maxx = Math.max(maxx, x + 2);
        maxy = Math.max(maxy, y + 2);
        maxz = Math.max(maxz, z);
    }
    return {cols: maxx / 2, rows: maxy / 2, layers: maxz + 1};
}

module.exports = {sortTiles, build, bounds};
