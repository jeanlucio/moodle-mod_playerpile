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
 * Data generator for mod_playerpile.
 *
 * @package    mod_playerpile
 * @category   test
 * @copyright  2026 Jean Lúcio
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

/**
 * Data generator class for the playerpile activity module.
 */
class mod_playerpile_generator extends testing_module_generator {
    /**
     * Creates a new instance of the playerpile activity.
     *
     * @param array|\stdClass|null $record Field values for the instance.
     * @param array|null $options Module options (e.g. idnumber, section).
     * @return \stdClass Created course-module record.
     */
    public function create_instance($record = null, ?array $options = null): \stdClass {
        $record = (object)(array)$record;

        if (!isset($record->name)) {
            $record->name = 'Test activity ' . ($this->instancecount + 1);
        }

        return parent::create_instance($record, $options);
    }

    /**
     * Plays the student's next phase to the end through the attempt manager, as the game would.
     *
     * A win takes the deal's own solution order. A loss fills the tray greedily, so it needs an activity without
     * the second chance, and no question trio may be due (an activity without approved questions).
     *
     * @param \stdClass $playerpile Activity instance, as stored.
     * @param int $userid Student.
     * @param bool $win Whether to win the phase.
     * @return array What attempt_manager::finish() returns.
     */
    public function play_phase(\stdClass $playerpile, int $userid, bool $win = true): array {
        $attempt = \mod_playerpile\local\attempt_manager::start($playerpile, $userid);
        $phase = \mod_playerpile\local\layout_repository::get_phase((int)$attempt->attemptlevel, (int)$attempt->attemptphase);
        if ($win) {
            $deal = \mod_playerpile\local\deal_generator::generate(
                $phase['tiles'],
                $phase['types'],
                $phase['gen'],
                \mod_playerpile\local\prng::create((int)$attempt->seed),
                ['questions' => (int)$attempt->questiontrios, 'books' => (int)$attempt->booktrios]
            );
            $order = $deal['order'];
        } else {
            $rules = new \mod_playerpile\local\pile_rules(
                $phase['tiles'],
                \mod_playerpile\local\attempt_manager::deal($attempt, $phase)
            );
            $order = [];
            while (!$rules->is_full() && !$rules->is_cleared()) {
                // A figure not in the tray yet fills it fastest.
                $intray = array_map(fn(array $g): int => $g[0], $rules->tray_groups());
                $free = $rules->free_tiles();
                $pick = $free[0];
                foreach ($free as $t) {
                    if (!in_array($rules->figures()[$t], $intray, true)) {
                        $pick = $t;
                        break;
                    }
                }
                $rules->take($pick);
                $order[] = $pick;
            }
            if (!$rules->is_full()) {
                throw new \coding_exception('The greedy play did not fill the tray of this phase.');
            }
        }
        $events = array_map(fn(int $i): array => ['t' => 'take', 'i' => $i, 'b' => '', 'via' => ''], $order);
        return \mod_playerpile\local\attempt_manager::finish($playerpile, $userid, (int)$attempt->id, 0, $events);
    }

    /**
     * Adds an approved question to an activity's bank. Backs the "mod_playerpile > questions" Behat entity.
     *
     * @param array $record playerpileid, questiontext, correct, wrong (comma-separated wrong answers), and optionally
     *     hint, level and phase (0 = any).
     * @return int Question id.
     */
    public function create_question(array $record): int {
        $answers = [['text' => (string)$record['correct'], 'iscorrect' => true]];
        foreach (array_filter(array_map('trim', explode(',', (string)$record['wrong']))) as $wrong) {
            $answers[] = ['text' => $wrong, 'iscorrect' => false];
        }
        return \mod_playerpile\local\questions_repository::add_question(
            (int)$record['playerpileid'],
            'multichoice',
            (string)$record['questiontext'],
            (string)($record['hint'] ?? ''),
            $answers,
            (int)get_admin()->id,
            'manual',
            true,
            null,
            null,
            (int)($record['phase'] ?? 0),
            (int)($record['level'] ?? 0)
        );
    }

    /**
     * Adds an information card to an activity. Backs the "mod_playerpile > cards" Behat entity.
     *
     * @param array $record playerpileid, title, text (plain, paragraphs split by blank lines), and optionally level and
     *     phase (0 = any).
     * @return int Card id.
     */
    public function create_card(array $record): int {
        return \mod_playerpile\local\card_repository::add_generated(
            (int)$record['playerpileid'],
            ['title' => (string)$record['title'], 'text' => (string)$record['text']],
            (int)($record['level'] ?? 0),
            (int)($record['phase'] ?? 0),
            (int)get_admin()->id
        );
    }
}
