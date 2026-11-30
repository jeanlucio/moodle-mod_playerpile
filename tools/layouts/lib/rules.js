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


// Game rules (SCOPE 4.1), used to check that a deal really has the solution the generator built
// and by the solver. Tray: 6 open slots; equal figures group; three equal vanish; the game is
// lost when the tray holds 6 tiles after a move and no trio formed.
'use strict';

const TRAY = 6;

class Game {
    constructor(board, figures) {
        this.b = board;
        this.fig = figures;
        this.removed = new Uint8Array(board.n);
        this.block = new Int32Array(board.n);
        this.cell = [];
        for (let i = 0; i < board.n; i++) {
            this.block[i] = board.coverers[i].length;
            this.cell.push(board.cellCoverers[i].map(list => list.length));
        }
        this.left = board.n;
        this.tray = new Map();
        this.traySize = 0;
        this.lost = false;
    }

    isFree(i) {
        return !this.removed[i] && this.block[i] === 0;
    }

    isVisible(i) {
        if (this.removed[i]) {
            return false;
        }
        const c = this.cell[i];
        return c[0] === 0 || c[1] === 0 || c[2] === 0 || c[3] === 0;
    }

    freeTiles() {
        const out = [];
        for (let i = 0; i < this.b.n; i++) {
            if (this.isFree(i)) {
                out.push(i);
            }
        }
        return out;
    }

    // Moves a free tile to the tray. Returns false (and marks the game lost) on a full tray.
    take(i) {
        if (!this.isFree(i) || this.lost) {
            throw new Error(`tile ${i} is not free`);
        }
        this.removed[i] = 1;
        this.left--;
        for (const k of this.b.below[i]) {
            this.block[k]--;
            const cc = this.b.cellCoverers[k];
            for (let q = 0; q < 4; q++) {
                if (cc[q].includes(i)) {
                    this.cell[k][q]--;
                }
            }
        }
        const f = this.fig[i];
        const c = (this.tray.get(f) || 0) + 1;
        if (c === 3) {
            this.tray.delete(f);
            this.traySize -= 2;
        } else {
            this.tray.set(f, c);
            this.traySize++;
        }
        if (this.traySize >= TRAY) {
            this.lost = true;
        }
        return !this.lost;
    }

    won() {
        return this.left === 0 && this.traySize === 0;
    }
}

module.exports = {Game, TRAY};
