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
 * Rules of the tile pile in the browser, a mirror of classes/local/pile_rules.php (SCOPE section 4.1).
 *
 * The client applies them only to draw the game and react at once; the server replays every move with the PHP rules
 * and decides. A tile at (x, y, z) covers the half-cells [x, x + 2) x [y, y + 2) on layer z; it is free when no tile
 * on a higher layer overlaps it at all, and its figure shows while one of its four half-cells is uncovered. The tray
 * keeps the tiles in arrival order; three of the same figure vanish, and the tray is full when it holds as many tiles
 * as its capacity.
 *
 * UMD-wrapped like the stage modules, so the same file runs in Node tests.
 *
 * @module     mod_playerpile/engine/pile_rules
 * @copyright  2026 Jean Lúcio
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

/* global module */
((define) => {
    define([], () => {
        'use strict';

        const TRAY = 6;
        const EXTRA_CAPACITY = 7;

        /**
         * Works out which tiles block which.
         *
         * @param {Array<Array<number>>} tiles Positions [x, y, z].
         * @return {{coverers: Array<number[]>, below: Array<number[]>, cellCoverers: Array<Array<number[]>>}}
         */
        const geometry = tiles => {
            const n = tiles.length;
            const coverers = tiles.map(() => []);
            const below = tiles.map(() => []);
            const cellCoverers = tiles.map(() => [[], [], [], []]);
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
                        const cx = xi + (q % 2);
                        const cy = yi + Math.floor(q / 2);
                        if (cx >= xj && cx < xj + 2 && cy >= yj && cy < yj + 2) {
                            cellCoverers[i][q].push(j);
                        }
                    }
                }
            }
            return {coverers, below, cellCoverers};
        };

        class PileRules {
            /**
             * @param {Array<Array<number>>} tiles Positions [x, y, z], in canonical order.
             * @param {number[]} figures Figure of each tile.
             * @param {number} [capacity] Tray capacity.
             */
            constructor(tiles, figures, capacity = TRAY) {
                this.tiles = tiles;
                Object.assign(this, geometry(tiles));
                this.figures = figures.slice();
                this.capacity = capacity;
                this.removed = tiles.map(() => false);
                this.block = this.coverers.map(list => list.length);
                this.cell = this.cellCoverers.map(cells => cells.map(list => list.length));
                this.tray = [];
                this.left = tiles.length;
            }

            /**
             * @param {number} i Tile index.
             * @return {boolean} Whether the tile is on the board with nothing above it.
             */
            isFree(i) {
                return this.removed[i] === false && this.block[i] === 0;
            }

            /**
             * @param {number} i Tile index.
             * @return {boolean} Whether part of the tile is uncovered, so its figure shows.
             */
            isVisible(i) {
                return this.removed[i] === false && this.cell[i].includes(0);
            }

            /**
             * Moves a free tile to the tray and makes a trio vanish if it completes one.
             *
             * @param {number} i Tile index.
             * @return {number|null} Figure of the trio that vanished, null when none did.
             */
            take(i) {
                if (!this.isFree(i)) {
                    throw new Error(`Tile ${i} is not free`);
                }
                this.removed[i] = true;
                this.left--;
                this.below[i].forEach(k => {
                    this.block[k]--;
                    for (let q = 0; q < 4; q++) {
                        if (this.cellCoverers[k][q].includes(i)) {
                            this.cell[k][q]--;
                        }
                    }
                });
                this.tray.push(i);
                const figure = this.figures[i];
                const same = this.tray.filter(t => this.figures[t] === figure);
                if (same.length < 3) {
                    return null;
                }
                const gone = same.slice(0, 3);
                this.tray = this.tray.filter(t => !gone.includes(t));
                return figure;
            }

            /**
             * Puts a tray tile back in its place (undo and second chance helps).
             *
             * @param {number} i Tile index.
             */
            restore(i) {
                const pos = this.tray.indexOf(i);
                if (pos < 0) {
                    throw new Error(`Tile ${i} is not in the tray`);
                }
                this.tray.splice(pos, 1);
                this.removed[i] = false;
                this.left++;
                this.block[i] = this.coverers[i].filter(j => !this.removed[j]).length;
                this.cell[i] = this.cellCoverers[i].map(list => list.filter(j => !this.removed[j]).length);
                this.below[i].forEach(k => {
                    this.block[k]++;
                    for (let q = 0; q < 4; q++) {
                        if (this.cellCoverers[k][q].includes(i)) {
                            this.cell[k][q]++;
                        }
                    }
                });
            }

            /**
             * @return {Array<Array<number>>} Tray contents grouped by figure, in order of first arrival: [figure, count].
             */
            trayGroups() {
                const counts = new Map();
                this.tray.forEach(t => counts.set(this.figures[t], (counts.get(this.figures[t]) || 0) + 1));
                return [...counts.entries()];
            }

            /**
             * @return {number[]} Tray tiles grouped by figure (equal figures side by side), as the tray shows them.
             */
            trayDisplay() {
                const order = this.trayGroups().map(([figure]) => figure);
                return order.flatMap(figure => this.tray.filter(t => this.figures[t] === figure));
            }

            /**
             * @return {boolean} Whether the tray holds as many tiles as it can.
             */
            isFull() {
                return this.tray.length >= this.capacity;
            }

            /**
             * @return {boolean} Whether board and tray are both empty.
             */
            isCleared() {
                return this.left === 0 && this.tray.length === 0;
            }

            /**
             * @return {number[]} Free tiles, in index order.
             */
            freeTiles() {
                return this.tiles.map((t, i) => i).filter(i => this.isFree(i));
            }
        }

        return {PileRules, TRAY, EXTRA_CAPACITY};
    });
})(typeof define === 'function' && define.amd ? define : (deps, factory) => {
    module.exports = factory(...deps.map(dep => require(`./${dep.split('/').pop()}`)));
});
