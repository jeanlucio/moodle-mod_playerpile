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


// Difficulty curve of the campaign (SCOPE 4.6). Win rates are the solver's (no helps).
'use strict';

// Sawtooth: each level starts below the previous level's start and drops 0.12 over its 10 phases,
// so phase 1 of a level is easier than phase 10 of the one before.
function target(level, phase) {
    const base = 0.99 - 0.055 * (level - 1);
    return base - 0.12 * (phase - 1) / 9;
}

// Figure types: 6 in level 1 up to 18 in level 10.
function types(level) {
    return 6 + Math.round((level - 1) * 12 / 9);
}

// Tile count range, growing with the level and a little along the phases.
function tiles(level, phase) {
    const mid = 30 + (level - 1) * 10 + (phase - 1) * 1;
    return [Math.floor(mid * 0.8), Math.ceil(mid * 1.2)];
}

// Layers (base included).
function layers(level) {
    return [[2, 3], [2, 3], [2, 3], [3, 4], [3, 4], [3, 5], [4, 6], [4, 6], [5, 7], [5, 8]][level - 1];
}

function maxThin(level) {
    return level <= 3 ? 0.5 : 0.35;
}

// Deal generator parameters, rising along the 100 phases: how many trios may be open at once
// while the deal is built, and how full the virtual tray may get.
function gen(level, phase) {
    const s = (level - 1) * 10 + phase - 1;
    if (s < 3) {
        return {maxopen: 1, maxtray: 2};
    }
    if (s < 25) {
        return {maxopen: 2, maxtray: 3};
    }
    if (s < 50) {
        return {maxopen: 2, maxtray: 4};
    }
    if (s < 70) {
        return {maxopen: 3, maxtray: 4};
    }
    return {maxopen: 3, maxtray: 5};
}

function pnew() {
    return [0.3, 0.95];
}

module.exports = {target, types, tiles, layers, maxThin, gen, pnew};
