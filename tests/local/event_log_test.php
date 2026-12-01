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

namespace mod_playerpile\local;

/**
 * Tests for the event log of an attempt (SCOPE section 4.10).
 *
 * @package    mod_playerpile
 * @category   test
 * @copyright  2026 Jean Lúcio
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \mod_playerpile\local\event_log
 */
final class event_log_test extends \basic_testcase {
    /**
     * Web service events become the compact stored shape; malformed ones reject the batch.
     *
     * @return void
     */
    public function test_normalise(): void {
        $this->assertSame(
            [['t' => 'take', 'i' => 4], ['t' => 'boost', 'b' => 'undo', 'via' => 'free']],
            event_log::normalise([
                ['t' => 'take', 'i' => 4, 'b' => '', 'via' => ''],
                ['t' => 'boost', 'i' => -1, 'b' => 'undo', 'via' => 'free'],
            ])
        );
        $this->assertNull(event_log::normalise([['t' => 'take', 'i' => -1, 'b' => '', 'via' => '']]));
        $this->assertNull(event_log::normalise([['t' => 'boost', 'i' => -1, 'b' => 'fly', 'via' => 'free']]));
        $this->assertNull(event_log::normalise([['t' => 'boost', 'i' => -1, 'b' => 'undo', 'via' => 'gift']]));
        $this->assertNull(event_log::normalise([['t' => 'peek', 'i' => 1, 'b' => '', 'via' => '']]));
        $many = array_fill(0, event_log::MAX_EVENTS_PER_CALL + 1, ['t' => 'take', 'i' => 0, 'b' => '', 'via' => '']);
        $this->assertNull(event_log::normalise($many));
    }

    /**
     * A resent batch never duplicates events, and a batch past the end is ignored.
     *
     * @return void
     */
    public function test_merge_by_position(): void {
        $a = ['t' => 'take', 'i' => 1];
        $b = ['t' => 'take', 'i' => 2];
        $c = ['t' => 'take', 'i' => 3];

        $this->assertSame([$a, $b, $c], event_log::merge([$a, $b], 1, [$b, $c]));
        $this->assertSame([$a, $b], event_log::merge([$a, $b], 0, [$a]));
        $this->assertSame([$a], event_log::merge([$a], 3, [$c]));
        $this->assertSame([$a], event_log::merge([$a], -1, [$c]));
    }

    /**
     * Encoding and decoding round-trip; an empty or broken value reads as an empty log.
     *
     * @return void
     */
    public function test_encode_decode(): void {
        $log = [['t' => 'take', 'i' => 1]];
        $this->assertSame($log, event_log::decode(event_log::encode($log)));
        $this->assertNull(event_log::encode([]));
        $this->assertSame([], event_log::decode(null));
        $this->assertSame([], event_log::decode('{broken'));
    }
}
