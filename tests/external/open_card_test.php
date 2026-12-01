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
}
