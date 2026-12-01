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

namespace mod_playerpile\external;

use core_external\external_api;
use mod_playerpile\local\attempt_manager;
use mod_playerpile\local\deal_generator;
use mod_playerpile\local\layout_repository;
use mod_playerpile\local\pile_rules;
use mod_playerpile\local\prng;

/**
 * Tests for the open_card web service.
 *
 * @package    mod_playerpile
 * @category   test
 * @copyright  2026 Jean Lúcio
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \mod_playerpile\external\open_card
 */
final class open_card_test extends \advanced_testcase {
    /**
     * Without a book trio formed the web service refuses to open a card.
     *
     * @return void
     */
    public function test_refused_without_a_book_trio(): void {
        $this->resetAfterTest();
        $course = $this->getDataGenerator()->create_course();
        $cm = $this->getDataGenerator()->create_module('playerpile', ['course' => $course->id]);
        $student = $this->getDataGenerator()->create_and_enrol($course, 'student');
        $this->setUser($student);
        $start = start_attempt::execute($cm->cmid);

        $this->assertInstanceOf(external_api::class, new open_card());
        $this->expectExceptionMessage(get_string('cardnotdue', 'mod_playerpile'));
        open_card::execute($cm->cmid, $start['attemptid'], 0, []);
    }

    /**
     * A title with characters that look like markup reaches the client as the same plain text: the return type does
     * not reject it, and the client escapes it (a PARAM_TEXT return made "x < y" fail with "invalid response value").
     *
     * @return void
     */
    public function test_title_with_markup_characters(): void {
        global $DB;
        $this->resetAfterTest();
        $course = $this->getDataGenerator()->create_course();
        $cm = $this->getDataGenerator()->create_module('playerpile', ['course' => $course->id, 'booktrios' => 1,
            'questiontrios' => 0]);
        $title = '&lt;img src=x&gt; x < y & B';
        $DB->insert_record('playerpile_cards', (object)['playerpileid' => $cm->id, 'title' => $title, 'content' => '<p>c</p>',
            'contentformat' => FORMAT_HTML, 'cardlevel' => 0, 'cardphase' => 0, 'sortorder' => 1, 'addedby' => 0,
            'timecreated' => time(), 'timemodified' => time()]);
        $student = $this->getDataGenerator()->create_and_enrol($course, 'student');
        $this->setUser($student);
        $start = start_attempt::execute($cm->cmid);
        $attempt = $DB->get_record('playerpile_attempts', ['id' => $start['attemptid']], '*', MUST_EXIST);
        $phase = layout_repository::get_phase((int)$attempt->attemptlevel, (int)$attempt->attemptphase);
        $order = deal_generator::generate(
            $phase['tiles'],
            $phase['types'],
            $phase['gen'],
            prng::create((int)$attempt->seed),
            ['questions' => 0, 'books' => (int)$attempt->booktrios]
        )['order'];
        $rules = new pile_rules($phase['tiles'], attempt_manager::deal($attempt, $phase));
        $events = [];
        foreach ($order as $tile) {
            $events[] = ['t' => 'take', 'i' => $tile, 'b' => '', 'via' => ''];
            if ($rules->take($tile) === deal_generator::BOOK) {
                break;
            }
        }

        $card = external_api::clean_returnvalue(
            open_card::execute_returns(),
            open_card::execute($cm->cmid, $start['attemptid'], 0, $events)
        );

        $this->assertSame('<img src=x> x < y & B', $card['title']);
    }
}
