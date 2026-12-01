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
 * The event log of an attempt.
 *
 * @package    mod_playerpile
 * @copyright  2026 Jean Lúcio
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace mod_playerpile\local;

use core_external\external_multiple_structure;
use core_external\external_single_structure;
use core_external\external_value;

/**
 * Reads, checks and merges the JSON log in playerpile_attempts.eventlog (SCOPE section 4.10), after mod_playerpuzzle's
 * move_log.
 *
 * Every call during a phase sends the events the server does not have yet, with the index of the first one
 * (eventoffset). The log is cumulative for the whole phase and merged by position, so a resend (a retried request,
 * a lost response) never duplicates events nor drops new ones. The shape of each event is checked here; whether it
 * is legal in the game is the replay's job.
 */
class event_log {
    /** @var int Events accepted in one call: generous for a checkpoint every few seconds, refused when exceeded. */
    public const MAX_EVENTS_PER_CALL = 300;

    /** @var int Events stored for one phase: the largest layout has under 150 tiles, plus helps and undos. */
    public const MAX_EVENTS_PER_PHASE = 2000;

    /**
     * Web service structure of a list of events.
     *
     * @return external_multiple_structure
     */
    public static function structure(): external_multiple_structure {
        return new external_multiple_structure(
            new external_single_structure([
                't' => new external_value(PARAM_ALPHA, 'Event type: take or boost'),
                'i' => new external_value(PARAM_INT, 'Tile index, for take', VALUE_DEFAULT, -1),
                'b' => new external_value(PARAM_ALPHA, 'Help, for boost', VALUE_DEFAULT, ''),
                'via' => new external_value(PARAM_ALPHA, 'How a help was paid: answer or free', VALUE_DEFAULT, ''),
            ]),
            'Events, in order',
            VALUE_DEFAULT,
            []
        );
    }

    /**
     * Turns events received by a web service into the compact shape stored and replayed, rejecting malformed ones.
     *
     * @param array $events Events as validated by structure().
     * @return array|null The events, or null when the batch is too long or an event is malformed.
     */
    public static function normalise(array $events): ?array {
        if (count($events) > self::MAX_EVENTS_PER_CALL) {
            return null;
        }
        $out = [];
        foreach ($events as $event) {
            if ($event['t'] === 'take' && $event['i'] >= 0) {
                $out[] = ['t' => 'take', 'i' => (int)$event['i']];
            } else if (
                $event['t'] === 'boost' && in_array($event['b'], replay::BOOSTERS, true)
                    && in_array($event['via'], ['answer', 'free'], true)
            ) {
                $out[] = ['t' => 'boost', 'b' => $event['b'], 'via' => $event['via']];
            } else {
                return null;
            }
        }
        return $out;
    }

    /**
     * Merges a batch into the stored log by position; a batch starting past the end would leave a hole and is ignored.
     *
     * @param array $existing Events already stored.
     * @param int $offset Index in the phase's log of the batch's first event.
     * @param array $incoming The batch, normalised.
     * @return array The merged log.
     */
    public static function merge(array $existing, int $offset, array $incoming): array {
        $count = count($existing);
        if ($offset < 0 || $offset > $count) {
            return $existing;
        }
        return array_merge($existing, array_slice($incoming, $count - $offset));
    }

    /**
     * JSON stored in the attempt.
     *
     * @param array $events The whole log.
     * @return string|null Null for an empty log.
     */
    public static function encode(array $events): ?string {
        return $events === [] ? null : json_encode($events);
    }

    /**
     * Stored JSON back to a list; a broken value reads as an empty log.
     *
     * @param string|null $raw Value of the eventlog column.
     * @return array
     */
    public static function decode(?string $raw): array {
        if ($raw === null || $raw === '') {
            return [];
        }
        $decoded = json_decode($raw, true);
        return is_array($decoded) ? $decoded : [];
    }
}
