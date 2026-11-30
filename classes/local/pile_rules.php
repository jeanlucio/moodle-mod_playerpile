<?php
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
 * Authoritative rules of the tile pile.
 *
 * @package    mod_playerpile
 * @copyright  2026 Jean Lúcio
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace mod_playerpile\local;

/**
 * The board and the tray of one phase (SCOPE section 4.1), mirrored by tools/layouts/lib/rules.js.
 *
 * Tiles sit on a half-tile grid: a tile at (x, y, z) covers the half-cells [x, x + 2) x [y, y + 2) on layer z. A tile
 * is free when no tile on a higher layer overlaps it at all (no "free side" rule), and its figure is visible while at
 * least one of its four half-cells is uncovered. The tray keeps the tiles in the order they arrived; three tiles of the
 * same figure vanish at once, and the tray is full (the phase is lost) when it holds as many tiles as its capacity.
 */
class pile_rules {
    /** @var int Open tray slots at the start of a phase (the 7th is the extra slot help). */
    public const TRAY = 6;

    /** @var array Tile positions [x, y, z], in canonical order. */
    private array $tiles;

    /** @var array Per tile, the tiles above that block it. */
    private array $coverers;

    /** @var array Per tile, the tiles below that it blocks. */
    private array $below;

    /** @var array Per tile and half-cell (0 to 3), the tiles above covering that cell. */
    private array $cellcoverers;

    /** @var int[] Figure of each tile. */
    private array $figures;

    /** @var bool[] Whether each tile has left the board (in the tray or vanished). */
    private array $removed;

    /** @var int[] Per tile, how many tiles still on the board block it. */
    private array $block;

    /** @var array Per tile and half-cell, how many tiles still on the board cover it. */
    private array $cell;

    /** @var int[] Tiles in the tray, in arrival order. */
    private array $tray = [];

    /** @var int Tray capacity. */
    private int $capacity;

    /** @var int Tiles still on the board. */
    private int $left;

    /**
     * Builds the board with every tile in place and an empty tray.
     *
     * @param array $tiles Tile positions [x, y, z], in canonical order (z, then y, then x).
     * @param int[] $figures Figure of each tile.
     * @param int $capacity Tray capacity.
     */
    public function __construct(array $tiles, array $figures, int $capacity = self::TRAY) {
        $this->tiles = array_values($tiles);
        $geometry = self::geometry($this->tiles);
        $this->coverers = $geometry['coverers'];
        $this->below = $geometry['below'];
        $this->cellcoverers = $geometry['cellcoverers'];
        $this->figures = array_values($figures);
        $this->capacity = $capacity;
        $n = count($this->tiles);
        $this->left = $n;
        $this->removed = array_fill(0, $n, false);
        for ($i = 0; $i < $n; $i++) {
            $this->block[$i] = count($this->coverers[$i]);
            $this->cell[$i] = array_map('count', $this->cellcoverers[$i]);
        }
    }

    /**
     * Works out which tiles block which.
     *
     * @param array $tiles Tile positions [x, y, z].
     * @return array ['coverers' => tiles above each tile, 'below' => tiles below each tile,
     *     'cellcoverers' => per tile and half-cell, the tiles above covering it].
     */
    public static function geometry(array $tiles): array {
        $n = count($tiles);
        $coverers = array_fill(0, $n, []);
        $below = array_fill(0, $n, []);
        $cellcoverers = array_fill(0, $n, [[], [], [], []]);
        for ($i = 0; $i < $n; $i++) {
            [$xi, $yi, $zi] = $tiles[$i];
            for ($j = 0; $j < $n; $j++) {
                [$xj, $yj, $zj] = $tiles[$j];
                if ($zj <= $zi || abs($xi - $xj) >= 2 || abs($yi - $yj) >= 2) {
                    continue;
                }
                $coverers[$i][] = $j;
                $below[$j][] = $i;
                for ($q = 0; $q < 4; $q++) {
                    $cx = $xi + ($q & 1);
                    $cy = $yi + ($q >> 1);
                    if ($cx >= $xj && $cx < $xj + 2 && $cy >= $yj && $cy < $yj + 2) {
                        $cellcoverers[$i][$q][] = $j;
                    }
                }
            }
        }
        return ['coverers' => $coverers, 'below' => $below, 'cellcoverers' => $cellcoverers];
    }

    /**
     * Whether a tile is on the board with nothing above it.
     *
     * @param int $i Tile index.
     * @return bool
     */
    public function is_free(int $i): bool {
        return isset($this->removed[$i]) && !$this->removed[$i] && $this->block[$i] === 0;
    }

    /**
     * Whether a tile is on the board with at least part of it uncovered, so its figure shows.
     *
     * @param int $i Tile index.
     * @return bool
     */
    public function is_visible(int $i): bool {
        if (!isset($this->removed[$i]) || $this->removed[$i]) {
            return false;
        }
        return in_array(0, $this->cell[$i], true);
    }

    /**
     * Free tiles, in index order.
     *
     * @return int[]
     */
    public function free_tiles(): array {
        $out = [];
        foreach ($this->removed as $i => $gone) {
            if (!$gone && $this->block[$i] === 0) {
                $out[] = $i;
            }
        }
        return $out;
    }

    /**
     * Moves a free tile to the tray and makes a trio vanish if it completes one.
     *
     * @param int $i Tile index.
     * @return int|null Figure of the trio that vanished, null when none did.
     * @throws \coding_exception When the tile is not free.
     */
    public function take(int $i): ?int {
        if (!$this->is_free($i)) {
            throw new \coding_exception("Tile {$i} is not free");
        }
        $this->removed[$i] = true;
        $this->left--;
        foreach ($this->below[$i] as $k) {
            $this->block[$k]--;
            for ($q = 0; $q < 4; $q++) {
                if (in_array($i, $this->cellcoverers[$k][$q], true)) {
                    $this->cell[$k][$q]--;
                }
            }
        }
        $this->tray[] = $i;
        $figure = $this->figures[$i];
        $same = array_values(array_filter($this->tray, fn(int $t): bool => $this->figures[$t] === $figure));
        if (count($same) < 3) {
            return null;
        }
        $this->tray = array_values(array_diff($this->tray, array_slice($same, 0, 3)));
        return $figure;
    }

    /**
     * Puts a tray tile back in its place on the board (undo and second chance helps).
     *
     * @param int $i Tile index, which must be in the tray.
     * @return void
     * @throws \coding_exception When the tile is not in the tray.
     */
    public function restore(int $i): void {
        $pos = array_search($i, $this->tray, true);
        if ($pos === false) {
            throw new \coding_exception("Tile {$i} is not in the tray");
        }
        array_splice($this->tray, $pos, 1);
        $this->removed[$i] = false;
        $this->left++;
        // Counted from scratch: the tiles above may have left the board since this one did.
        $this->block[$i] = count(array_filter($this->coverers[$i], fn(int $j): bool => !$this->removed[$j]));
        for ($q = 0; $q < 4; $q++) {
            $this->cell[$i][$q] = count(array_filter($this->cellcoverers[$i][$q], fn(int $j): bool => !$this->removed[$j]));
        }
        foreach ($this->below[$i] as $k) {
            $this->block[$k]++;
            for ($q = 0; $q < 4; $q++) {
                if (in_array($i, $this->cellcoverers[$k][$q], true)) {
                    $this->cell[$k][$q]++;
                }
            }
        }
    }

    /**
     * Tiles in the tray, in arrival order.
     *
     * @return int[]
     */
    public function tray(): array {
        return $this->tray;
    }

    /**
     * Tray contents grouped by figure, in order of first arrival.
     *
     * @return array List of [figure, count].
     */
    public function tray_groups(): array {
        $counts = [];
        foreach ($this->tray as $t) {
            $f = $this->figures[$t];
            $counts[$f] = ($counts[$f] ?? 0) + 1;
        }
        $out = [];
        foreach ($counts as $f => $c) {
            $out[] = [(int)$f, $c];
        }
        return $out;
    }

    /**
     * Whether the tray holds as many tiles as it can (the phase is lost unless a help rescues it).
     *
     * @return bool
     */
    public function is_full(): bool {
        return count($this->tray) >= $this->capacity;
    }

    /**
     * Whether board and tray are both empty (the phase is won).
     *
     * @return bool
     */
    public function is_cleared(): bool {
        return $this->left === 0 && !$this->tray;
    }

    /**
     * Tray capacity.
     *
     * @return int
     */
    public function capacity(): int {
        return $this->capacity;
    }

    /**
     * Changes the tray capacity (extra slot help).
     *
     * @param int $capacity New capacity.
     * @return void
     */
    public function set_capacity(int $capacity): void {
        $this->capacity = $capacity;
    }

    /**
     * Figure of each tile.
     *
     * @return int[]
     */
    public function figures(): array {
        return $this->figures;
    }

    /**
     * Replaces the figures of the tiles (shuffle help).
     *
     * @param int[] $figures Figure of each tile.
     * @return void
     */
    public function set_figures(array $figures): void {
        $this->figures = array_values($figures);
    }

    /**
     * Whether each tile has left the board.
     *
     * @return bool[]
     */
    public function removed(): array {
        return $this->removed;
    }

    /**
     * Tiles still on the board.
     *
     * @return int
     */
    public function left(): int {
        return $this->left;
    }

    /**
     * Tiles above each tile (geometry, for the deal generator).
     *
     * @return array
     */
    public function coverers(): array {
        return $this->coverers;
    }

    /**
     * Tiles below each tile (geometry, for the deal generator).
     *
     * @return array
     */
    public function below(): array {
        return $this->below;
    }
}
