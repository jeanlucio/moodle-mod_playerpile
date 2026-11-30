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


// Draws every layout of campaign.json as an SVG sheet (one row per level), to review the shapes.
// Lower layers are darker; each layer is drawn a little up and to the left, like the game does.
// Run: node preview.js [--file ../../layouts/campaign.json] [--out preview.svg]
'use strict';

const fs = require('fs');
const path = require('path');

const args = process.argv.slice(2);
const opt = (name, def) => (args.includes(name) ? args[args.indexOf(name) + 1] : def);
const file = opt('--file', path.join(__dirname, '../../layouts/campaign.json'));
const out = opt('--out', path.join(__dirname, 'preview.svg'));
const doc = JSON.parse(fs.readFileSync(file, 'utf8'));

const T = 16;
const LIFT = 3;
const CELLW = 7 * T + 40;
const CELLH = 8 * T + 70;
const shades = ['#b9a37a', '#cdb88d', '#ddc9a0', '#e9d8b2', '#f3e6c4', '#f8eed6', '#fcf6e8', '#ffffff'];
const parts = [];
doc.levels.forEach((lv, li) => {
    lv.phases.forEach((ph, pi) => {
        const ox = pi * CELLW + 20;
        const oy = li * CELLH + 30;
        const w = ph.cols * T;
        const h = ph.rows * T;
        const bx = ox + (7 * T - w) / 2 + LIFT * ph.layers;
        const by = oy + (8 * T - h) / 2 + LIFT * ph.layers;
        for (const [x, y, z] of ph.tiles) {
            const px = bx + x * T / 2 - z * LIFT;
            const py = by + y * T / 2 - z * LIFT;
            parts.push(`<rect x="${px}" y="${py}" width="${T - 1}" height="${T - 1}" rx="3" ` +
                `fill="${shades[Math.min(z, 7)]}" stroke="#6b4a2a" stroke-width="1"/>`);
        }
        parts.push(`<text x="${ox}" y="${oy + 8 * T + 30}" font-family="sans-serif" font-size="11" fill="#222">` +
            `L${lv.level}P${ph.phase} ${ph.silhouette}</text>`);
        parts.push(`<text x="${ox}" y="${oy + 8 * T + 44}" font-family="sans-serif" font-size="10" fill="#555">` +
            `${ph.count} pc, ${ph.layers} cam, ${ph.types} fig, ${Math.round(ph.winrate * 100)}%</text>`);
    });
});
const width = 10 * CELLW + 20;
const height = doc.levels.length * CELLH + 20;
fs.writeFileSync(out, `<svg xmlns="http://www.w3.org/2000/svg" width="${width}" height="${height}">` +
    `<rect width="100%" height="100%" fill="#dfe8dc"/>${parts.join('')}</svg>\n`);
process.stderr.write(`wrote ${out}\n`);
