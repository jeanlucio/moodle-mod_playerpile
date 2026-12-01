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
use mod_playerpile\local\deal_generator;
use mod_playerpile\local\layout_repository;
use mod_playerpile\local\prng;

/**
 * Tests for the finish_attempt web service.
 *
 * @package    mod_playerpile
 * @category   test
 * @copyright  2026 Jean Lúcio
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \mod_playerpile\external\finish_attempt
 */
final class finish_attempt_test extends \advanced_testcase {
    /**
     * Winning the first phase is recorded and points to the second.
     *
     * @return void
     */
    public function test_win_points_to_the_next_phase(): void {
        global $DB;
        $this->resetAfterTest();
        $course = $this->getDataGenerator()->create_course();
        $cm = $this->getDataGenerator()->create_module('playerpile', ['course' => $course->id]);
        $student = $this->getDataGenerator()->create_and_enrol($course, 'student');
        $this->setUser($student);
        $start = start_attempt::execute($cm->cmid);
        $phase = layout_repository::get_phase(1, 1);
        $order = deal_generator::generate($phase['tiles'], $phase['types'], $phase['gen'], prng::create($start['seed']))['order'];
        $events = array_map(fn(int $i): array => ['t' => 'take', 'i' => $i, 'b' => '', 'via' => ''], $order);

        $result = external_api::clean_returnvalue(
            finish_attempt::execute_returns(),
            finish_attempt::execute($cm->cmid, $start['attemptid'], 0, $events)
        );

        $this->assertSame(
            ['status' => 'won', 'complete' => false, 'nextlevel' => 1, 'nextphase' => 2, 'attemptsleft' => -1,
                'canbuyretry' => false],
            $result
        );
        $this->assertSame('won', $DB->get_field('playerpile_attempts', 'status', ['id' => $start['attemptid']]));
    }
}
