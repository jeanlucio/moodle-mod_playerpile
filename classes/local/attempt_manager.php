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
 * Attempts of the campaign phases.
 *
 * @package    mod_playerpile
 * @copyright  2026 Jean Lúcio
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace mod_playerpile\local;

/**
 * Starts, resumes, checkpoints and finishes attempts (SCOPE sections 4.5, 4.6 and 4.10).
 *
 * A student plays the campaign in order: the next phase is the one after the last phase won, up to the activity's
 * number of levels. One attempt is in progress at a time; it keeps its seed, the settings it started under and the
 * event log, so closing the tab and coming back rebuilds the same board. Every call replays the log with the
 * authoritative rules and refuses a log the rules reject. Every write runs under a lock per student and activity, so
 * two tabs can never create two attempts or merge the same events twice.
 */
class attempt_manager {
    /** @var string[] Scenery of each level (SCOPE section 4.7), the file names in pix/stages. */
    public const STAGES = ['ruins', 'nightforest', 'snow', 'desert', 'swamp', 'cemetery', 'sunnyforest', 'cave', 'volcano',
        'castle'];

    /** @var int Seconds to wait for the student's lock. */
    private const LOCK_TIMEOUT = 5;

    /**
     * The next phase of the student's campaign, or null when every phase is won.
     *
     * @param \stdClass $playerpile Activity instance.
     * @param int $userid Student.
     * @return array|null ['level' => int, 'phase' => int]
     */
    public static function next_phase(\stdClass $playerpile, int $userid): ?array {
        global $DB;
        $best = (int)$DB->get_field_sql(
            "SELECT MAX(attemptlevel * 100 + attemptphase)
               FROM {playerpile_attempts}
              WHERE playerpileid = :playerpileid AND userid = :userid AND status = :won",
            ['playerpileid' => $playerpile->id, 'userid' => $userid, 'won' => 'won']
        );
        return self::next_after($playerpile, $best);
    }

    /**
     * The phase after the furthest one won, or null when it was the campaign's last.
     *
     * @param \stdClass $playerpile Activity instance.
     * @param int $best Furthest phase won, as level * 100 + phase; 0 when none.
     * @return array|null ['level' => int, 'phase' => int]
     */
    public static function next_after(\stdClass $playerpile, int $best): ?array {
        if ($best === 0) {
            return ['level' => 1, 'phase' => 1];
        }
        $level = intdiv($best, 100);
        $phase = $best % 100 + 1;
        if ($phase > layout_repository::PHASES) {
            $level++;
            $phase = 1;
        }
        $levels = max(1, min(layout_repository::LEVELS, (int)$playerpile->levels));
        return $level > $levels ? null : ['level' => $level, 'phase' => $phase];
    }

    /**
     * Resumes the attempt in progress at the next phase, or starts one.
     *
     * An attempt in progress at another phase, or dealt under other rules (engine_version), is abandoned first.
     *
     * @param \stdClass $playerpile Activity instance.
     * @param int $userid Student.
     * @return \stdClass|null The attempt, or null when the campaign is complete.
     */
    public static function start(\stdClass $playerpile, int $userid): ?\stdClass {
        return self::locked($playerpile, $userid, function () use ($playerpile, $userid): ?\stdClass {
            global $DB;
            $next = self::next_phase($playerpile, $userid);
            $current = self::in_progress($playerpile, $userid);
            if ($current) {
                $same = $next && (int)$current->attemptlevel === $next['level'] && (int)$current->attemptphase === $next['phase']
                    && (int)$current->engineversion === engine_version::VERSION;
                if ($same) {
                    return $current;
                }
                $DB->update_record('playerpile_attempts', (object)[
                    'id' => $current->id,
                    'status' => 'abandoned',
                    'timefinished' => time(),
                    'timemodified' => time(),
                ]);
            }
            if (!$next) {
                return null;
            }
            if (self::attempts_left($playerpile, $userid) === 0) {
                throw new \moodle_exception('noattemptsleft', 'mod_playerpile');
            }
            $phase = layout_repository::get_phase($next['level'], $next['phase']);
            // Question tiles only when there is a question to ask, book tiles only when there is a card to open.
            $questions = questions_repository::has_approved_question((int)$playerpile->id) ? (int)$playerpile->questiontrios : 0;
            $books = card_repository::has_cards((int)$playerpile->id) ? (int)$playerpile->booktrios : 0;
            $specials = deal_generator::special_counts(intdiv($phase['count'], 3), $questions, $books);
            $deal = deal_generator::deal_for_attempt($phase, $specials, random_int(1, 0xFFFFFFFF));
            $now = time();
            $attempt = (object)[
                'playerpileid' => $playerpile->id,
                'userid' => $userid,
                'attemptlevel' => $next['level'],
                'attemptphase' => $next['phase'],
                'seed' => $deal['seed'],
                'engineversion' => engine_version::VERSION,
                'questiontrios' => $specials['questions'],
                'booktrios' => $specials['books'],
                'freeboosters' => (int)$playerpile->freeboosters,
                'secondchance' => (int)$playerpile->secondchance,
                'hints' => (int)$playerpile->hints,
                'status' => 'inprogress',
                'eventlog' => null,
                'eventoffset' => 0,
                'timestarted' => $now,
                'timecreated' => $now,
                'timemodified' => $now,
            ];
            $attempt->id = $DB->insert_record('playerpile_attempts', $attempt);
            self::trigger('attempt_started', $playerpile, $attempt, $userid);
            return $DB->get_record('playerpile_attempts', ['id' => $attempt->id], '*', MUST_EXIST);
        });
    }

    /**
     * What the client needs to draw the attempt: the layout, the deal, the settings and the events already accepted.
     *
     * @param \stdClass $attempt The attempt.
     * @return array
     */
    public static function client_data(\stdClass $attempt): array {
        $phase = layout_repository::get_phase((int)$attempt->attemptlevel, (int)$attempt->attemptphase);
        [, $result] = self::merge_and_replay($attempt, (int)$attempt->eventoffset, []);
        return [
            'attemptid' => (int)$attempt->id,
            'level' => (int)$attempt->attemptlevel,
            'phase' => (int)$attempt->attemptphase,
            'stage' => self::STAGES[(int)$attempt->attemptlevel - 1],
            'tiles' => array_map(fn(array $t): array => ['x' => $t[0], 'y' => $t[1], 'z' => $t[2]], $phase['tiles']),
            // The figures after the replay: a shuffle changes only tiles still on the board, so replaying every tap on
            // these final figures gives the same trios as the original play did.
            'figures' => $result['figures'],
            'types' => (int)$phase['types'],
            'seed' => (int)$attempt->seed,
            'freeboosters' => (int)$attempt->freeboosters,
            'secondchance' => (bool)$attempt->secondchance,
            'hints' => (bool)$attempt->hints,
            'eventoffset' => (int)$attempt->eventoffset,
            'state' => self::resume_state($attempt, $result),
            'events' => array_map(
                fn(array $e): array => $e + ['i' => -1, 'b' => '', 'via' => ''],
                event_log::decode($attempt->eventlog)
            ),
        ];
    }

    /**
     * What a resumed client cannot rebuild from the events alone: the free helps and paid helps left, the helps a wrong
     * answer blocked, and the question trios still waiting for their question.
     *
     * @param \stdClass $attempt The attempt.
     * @param array $result Replay of its stored log.
     * @return array
     */
    private static function resume_state(\stdClass $attempt, array $result): array {
        global $DB;
        $open = $DB->count_records_select(
            'playerpile_attempt_questions',
            'attemptid = :attemptid AND purpose = :purpose AND correct IS NULL',
            ['attemptid' => $attempt->id, 'purpose' => 'tile']
        );
        $credits = [];
        foreach ($result['credits'] as $booster => $count) {
            $credits[] = ['booster' => $booster, 'count' => $count];
        }
        return [
            'freecredits' => $result['freecredits'],
            'credits' => $credits,
            'blocked' => $result['blocked'],
            'pendingquestions' => $result['pendingquestions'] + $open,
            'pendingbooks' => $result['pendingbooks'],
        ];
    }

    /**
     * Checkpoint: merges the new events, replays the whole log and stores it.
     *
     * @param \stdClass $playerpile Activity instance.
     * @param int $userid Student.
     * @param int $attemptid Attempt.
     * @param int $offset Index of the first event sent.
     * @param array $events New events, as received by the web service.
     * @return array ['eventoffset' => events stored, 'status' => 'playing'|'won'|'lost', 'figures' => current figure of each
     *     tile (changed by a shuffle)].
     * @throws \moodle_exception When the attempt is not the student's, is over, or the log is rejected.
     */
    public static function save(\stdClass $playerpile, int $userid, int $attemptid, int $offset, array $events): array {
        return self::locked($playerpile, $userid, function () use ($playerpile, $userid, $attemptid, $offset, $events): array {
            global $DB;
            $attempt = self::own_attempt($playerpile, $userid, $attemptid);
            [$log, $result] = self::merge_and_replay($attempt, $offset, $events);
            $DB->update_record('playerpile_attempts', (object)[
                'id' => $attempt->id,
                'eventlog' => event_log::encode($log),
                'eventoffset' => count($log),
                'boostersused' => $result['boostersused'],
                'timemodified' => time(),
            ]);
            return ['eventoffset' => count($log), 'status' => $result['status'], 'figures' => $result['figures']];
        });
    }

    /**
     * Finishes the attempt with the outcome of the replayed log: won when the board and tray are empty, lost when the
     * tray is full and the student gives up (or has no second chance left).
     *
     * @param \stdClass $playerpile Activity instance.
     * @param int $userid Student.
     * @param int $attemptid Attempt.
     * @param int $offset Index of the first event sent.
     * @param array $events Last events, as received by the web service.
     * @return array ['status' => 'won'|'lost', 'next' => next phase or null when the campaign is complete].
     * @throws \moodle_exception When the attempt is not the student's, the log is rejected or the phase is not over.
     */
    public static function finish(\stdClass $playerpile, int $userid, int $attemptid, int $offset, array $events): array {
        return self::locked($playerpile, $userid, function () use ($playerpile, $userid, $attemptid, $offset, $events): array {
            global $DB;
            $attempt = self::own_attempt($playerpile, $userid, $attemptid);
            [$log, $result] = self::merge_and_replay($attempt, $offset, $events);
            if ($result['status'] === 'playing') {
                throw new \moodle_exception('attemptnotover', 'mod_playerpile');
            }
            // Every question trio of a won phase must have been asked and answered (CA05).
            $unanswered = $DB->record_exists_select(
                'playerpile_attempt_questions',
                'attemptid = :attemptid AND purpose = :purpose AND correct IS NULL',
                ['attemptid' => $attempt->id, 'purpose' => 'tile']
            );
            if ($result['status'] === 'won' && ($result['pendingquestions'] > 0 || $unanswered)) {
                throw new \moodle_exception('questionspending', 'mod_playerpile');
            }
            $now = time();
            $DB->update_record('playerpile_attempts', (object)[
                'id' => $attempt->id,
                'eventlog' => event_log::encode($log),
                'eventoffset' => count($log),
                'boostersused' => $result['boostersused'],
                'status' => $result['status'],
                'timefinished' => $now,
                'timemodified' => $now,
            ]);
            self::after_finish($playerpile, $attempt, $userid, $result['status']);
            return [
                'status' => $result['status'],
                'next' => self::next_phase($playerpile, $userid),
                'attemptsleft' => self::attempts_left($playerpile, $userid),
            ];
        });
    }

    /**
     * The figures of the attempt's deal, rebuilt from its seed and the special trios it was dealt with.
     *
     * @param \stdClass $attempt The attempt.
     * @param array $phase Its phase from layout_repository.
     * @return int[]
     */
    public static function deal(\stdClass $attempt, array $phase): array {
        $specials = ['questions' => (int)$attempt->questiontrios, 'books' => (int)$attempt->booktrios];
        return deal_generator::generate(
            $phase['tiles'],
            (int)$phase['types'],
            $phase['gen'],
            prng::create((int)$attempt->seed),
            $specials
        )['figures'];
    }

    /**
     * The questions drawn in an attempt, in the shape the replay reads: where each was drawn and its outcome.
     *
     * @param \stdClass $attempt The attempt.
     * @return array
     */
    public static function answers(\stdClass $attempt): array {
        global $DB;
        $rows = $DB->get_records('playerpile_attempt_questions', ['attemptid' => $attempt->id], 'eventoffset ASC, id ASC');
        return array_values(array_map(fn(\stdClass $r): array => [
            'at' => (int)$r->eventoffset,
            'purpose' => $r->purpose,
            'booster' => $r->booster,
            'correct' => $r->correct === null ? null : (bool)$r->correct,
        ], $rows));
    }

    /**
     * The cards opened in an attempt, in the shape the replay reads: where each was opened.
     *
     * @param \stdClass $attempt The attempt.
     * @return array
     */
    public static function cards(\stdClass $attempt): array {
        global $DB;
        $offsets = $DB->get_fieldset_select(
            'playerpile_attempt_cards',
            'eventoffset',
            'attemptid = :attemptid ORDER BY eventoffset ASC, id ASC',
            ['attemptid' => $attempt->id]
        );
        return array_map(fn($at): array => ['at' => (int)$at], $offsets);
    }

    /**
     * Losses the student still has before the campaign closes, or null when the activity has no limit.
     *
     * @param \stdClass $playerpile Activity instance.
     * @param int $userid Student.
     * @return int|null
     */
    public static function attempts_left(\stdClass $playerpile, int $userid): ?int {
        global $DB;
        if ((int)$playerpile->maxattempts <= 0) {
            return null;
        }
        $lost = $DB->count_records('playerpile_attempts', ['playerpileid' => $playerpile->id, 'userid' => $userid,
            'status' => 'lost']);
        return max(0, (int)$playerpile->maxattempts - $lost);
    }

    /**
     * What a finished phase changes in the rest of Moodle: the grade, the completion state and the log.
     *
     * Moodle has no task that re-evaluates automatic completion, so the state is updated right here.
     *
     * @param \stdClass $playerpile Activity instance.
     * @param \stdClass $attempt The attempt.
     * @param int $userid Student.
     * @param string $status won or lost.
     * @return void
     */
    private static function after_finish(\stdClass $playerpile, \stdClass $attempt, int $userid, string $status): void {
        global $CFG, $DB;
        require_once($CFG->dirroot . '/mod/playerpile/lib.php');
        require_once($CFG->libdir . '/completionlib.php');
        $instance = $DB->get_record('playerpile', ['id' => $playerpile->id], '*', MUST_EXIST);
        playerpile_update_grades($instance, $userid);
        $cm = get_coursemodule_from_instance('playerpile', $instance->id, $instance->course, false, MUST_EXIST);
        $course = get_course($instance->course);
        $completion = new \completion_info($course);
        if ($completion->is_enabled($cm)) {
            $completion->update_state($cm, COMPLETION_UNKNOWN, $userid);
        }
        self::trigger('attempt_finished', $instance, $attempt, $userid, $status);
    }

    /**
     * Triggers an attempt event in the activity's context.
     *
     * @param string $name attempt_started or attempt_finished.
     * @param \stdClass $playerpile Activity instance.
     * @param \stdClass $attempt The attempt.
     * @param int $userid Student.
     * @param string|null $status won or lost, for attempt_finished.
     * @return void
     */
    private static function trigger(
        string $name,
        \stdClass $playerpile,
        \stdClass $attempt,
        int $userid,
        ?string $status = null
    ): void {
        $cm = get_coursemodule_from_instance('playerpile', $playerpile->id, $playerpile->course, false, MUST_EXIST);
        $other = ['level' => (int)$attempt->attemptlevel, 'phase' => (int)$attempt->attemptphase];
        if ($status !== null) {
            $other['status'] = $status;
        }
        $class = "\\mod_playerpile\\event\\{$name}";
        $class::create([
            'objectid' => $attempt->id,
            'context' => \context_module::instance($cm->id),
            'relateduserid' => $userid,
            'other' => $other,
        ])->trigger();
    }

    /**
     * The student's attempt in progress, if any.
     *
     * @param \stdClass $playerpile Activity instance.
     * @param int $userid Student.
     * @return \stdClass|null
     */
    private static function in_progress(\stdClass $playerpile, int $userid): ?\stdClass {
        global $DB;
        $records = $DB->get_records(
            'playerpile_attempts',
            ['playerpileid' => $playerpile->id, 'userid' => $userid, 'status' => 'inprogress'],
            'id DESC',
            '*',
            0,
            1
        );
        return $records ? reset($records) : null;
    }

    /**
     * An attempt in progress that belongs to this student and this activity.
     *
     * @param \stdClass $playerpile Activity instance.
     * @param int $userid Student.
     * @param int $attemptid Attempt id received from the client.
     * @return \stdClass
     * @throws \moodle_exception When no such attempt is in progress.
     */
    public static function own_attempt(\stdClass $playerpile, int $userid, int $attemptid): \stdClass {
        global $DB;
        $attempt = $DB->get_record('playerpile_attempts', [
            'id' => $attemptid,
            'playerpileid' => $playerpile->id,
            'userid' => $userid,
            'status' => 'inprogress',
        ]);
        if (!$attempt || (int)$attempt->engineversion !== engine_version::VERSION) {
            throw new \moodle_exception('attemptgone', 'mod_playerpile');
        }
        return $attempt;
    }

    /**
     * Merges the new events into the attempt's log and replays it whole.
     *
     * @param \stdClass $attempt The attempt.
     * @param int $offset Index of the first event sent.
     * @param array $events New events, as received by the web service.
     * @return array [the merged log, the replay result].
     * @throws \moodle_exception When the batch is malformed, too long, or the rules reject the log.
     */
    public static function merge_and_replay(\stdClass $attempt, int $offset, array $events): array {
        $incoming = event_log::normalise($events);
        if ($incoming === null) {
            throw new \moodle_exception('invalideventlog', 'mod_playerpile');
        }
        $log = event_log::merge(event_log::decode($attempt->eventlog), $offset, $incoming);
        if (count($log) > event_log::MAX_EVENTS_PER_PHASE) {
            throw new \moodle_exception('invalideventlog', 'mod_playerpile');
        }
        $phase = layout_repository::get_phase((int)$attempt->attemptlevel, (int)$attempt->attemptphase);
        $config = [
            'freeboosters' => (int)$attempt->freeboosters,
            'secondchance' => (bool)$attempt->secondchance,
            'hints' => (bool)$attempt->hints,
        ];
        $result = replay::run(
            $phase,
            self::deal($attempt, $phase),
            (int)$attempt->seed,
            $config,
            $log,
            self::answers($attempt),
            self::cards($attempt)
        );
        if (!$result['valid']) {
            throw new \moodle_exception('invalideventlog', 'mod_playerpile');
        }
        return [$log, $result];
    }

    /**
     * Runs a function under the lock of one student in one activity.
     *
     * @param \stdClass $playerpile Activity instance.
     * @param int $userid Student.
     * @param callable $work The function.
     * @return mixed What the function returns.
     * @throws \moodle_exception When the lock is not obtained in time.
     */
    public static function locked(\stdClass $playerpile, int $userid, callable $work): mixed {
        $factory = \core\lock\lock_config::get_lock_factory('mod_playerpile');
        $lock = $factory->get_lock("attempt_{$playerpile->id}_{$userid}", self::LOCK_TIMEOUT);
        if (!$lock) {
            throw new \moodle_exception('busy', 'mod_playerpile');
        }
        try {
            return $work();
        } finally {
            $lock->release();
        }
    }
}
