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
 * Tests for the instance callbacks in lib.php.
 *
 * @package    mod_playerpile
 * @category   test
 * @copyright  2026 Jean Lúcio
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace mod_playerpile;

/**
 * Tests for creating, updating and deleting a playerpile instance through the real course APIs.
 *
 * @covers ::playerpile_add_instance
 * @covers ::playerpile_clean_gradepass
 * @covers ::playerpile_update_instance
 * @covers ::playerpile_delete_instance
 * @covers ::playerpile_get_coursemodule_info
 * @covers ::playerpile_reset_userdata
 */
final class lib_instance_test extends \advanced_testcase {
    #[\Override]
    protected function setUp(): void {
        global $CFG;
        parent::setUp();
        $this->resetAfterTest();
        require_once($CFG->dirroot . '/course/lib.php');
        require_once($CFG->dirroot . '/mod/playerpile/lib.php');
    }

    /**
     * Adding an instance stores the row and the course module info exposes its name.
     *
     * @return void
     */
    public function test_add_instance_and_course_module_info(): void {
        global $DB;

        $course = $this->getDataGenerator()->create_course();
        $instance = $this->getDataGenerator()->create_module('playerpile', ['course' => $course->id, 'name' => 'First']);

        $this->assertTrue($DB->record_exists('playerpile', ['id' => $instance->id, 'course' => $course->id]));

        $cm = get_coursemodule_from_instance('playerpile', $instance->id, $course->id, false, MUST_EXIST);
        $info = playerpile_get_coursemodule_info($cm);
        $this->assertSame('First', $info->name);
    }

    /**
     * An empty "grade to pass", sent by the form as null, is stored as 0 on create and on update.
     *
     * @return void
     */
    public function test_empty_gradepass_is_stored_as_zero(): void {
        global $DB;
        $course = $this->getDataGenerator()->create_course();
        $instance = $this->getDataGenerator()->create_module('playerpile', ['course' => $course->id, 'gradepass' => null]);
        $this->assertSame(0.0, (float)$DB->get_field('playerpile', 'gradepass', ['id' => $instance->id]));

        $DB->set_field('playerpile', 'gradepass', 30, ['id' => $instance->id]);
        playerpile_update_instance((object)['instance' => $instance->id, 'gradepass' => null]);
        $this->assertSame(0.0, (float)$DB->get_field('playerpile', 'gradepass', ['id' => $instance->id]));
    }

    /**
     * Updating an instance changes the stored name and bumps timemodified.
     *
     * @return void
     */
    public function test_update_instance(): void {
        global $DB;

        $course = $this->getDataGenerator()->create_course();
        $instance = $this->getDataGenerator()->create_module('playerpile', ['course' => $course->id]);
        $DB->set_field('playerpile', 'timemodified', 1, ['id' => $instance->id]);

        $result = playerpile_update_instance((object)['instance' => $instance->id, 'name' => 'Renamed']);

        $this->assertTrue($result);
        $record = $DB->get_record('playerpile', ['id' => $instance->id], '*', MUST_EXIST);
        $this->assertSame('Renamed', $record->name);
        $this->assertGreaterThan(1, (int)$record->timemodified);
    }

    /**
     * Deleting the course module removes the instance row; the other course keeps its own.
     *
     * @return void
     */
    public function test_delete_course_module_removes_only_its_instance(): void {
        global $DB;

        $course = $this->getDataGenerator()->create_course();
        $other = $this->getDataGenerator()->create_course();
        $instance = $this->getDataGenerator()->create_module('playerpile', ['course' => $course->id]);
        $kept = $this->getDataGenerator()->create_module('playerpile', ['course' => $other->id]);

        $cm = get_coursemodule_from_instance('playerpile', $instance->id, $course->id, false, MUST_EXIST);
        self::delete_module($course, (int)$cm->id);

        $this->assertFalse($DB->record_exists('playerpile', ['id' => $instance->id]));
        $this->assertTrue($DB->record_exists('playerpile', ['id' => $kept->id]));
    }

    /**
     * Deleting an instance that does not exist reports failure instead of throwing.
     *
     * @return void
     */
    public function test_delete_instance_unknown_id(): void {
        $this->assertFalse(playerpile_delete_instance(999999));
    }

    /**
     * Deleting the activity deletes its attempts and leaves other activities' attempts alone.
     *
     * @return void
     */
    public function test_delete_instance_removes_attempts(): void {
        global $DB;
        $this->resetAfterTest();
        $course = $this->getDataGenerator()->create_course();
        $a = $this->getDataGenerator()->create_module('playerpile', ['course' => $course->id]);
        $b = $this->getDataGenerator()->create_module('playerpile', ['course' => $course->id]);
        $student = $this->getDataGenerator()->create_and_enrol($course, 'student');
        foreach ([$a, $b] as $instance) {
            \mod_playerpile\local\attempt_manager::start($DB->get_record('playerpile', ['id' => $instance->id]), (int)$student->id);
        }

        self::delete_module($course, (int)$a->cmid);

        $this->assertSame(0, $DB->count_records('playerpile_attempts', ['playerpileid' => $a->id]));
        $this->assertSame(1, $DB->count_records('playerpile_attempts', ['playerpileid' => $b->id]));
    }

    /**
     * Resetting a course through core deletes its attempts only when the box is ticked, and never another course's.
     *
     * @return void
     */
    public function test_course_reset_deletes_attempts(): void {
        global $CFG, $DB;
        require_once($CFG->dirroot . '/course/lib.php');
        $this->resetAfterTest();
        $course = $this->getDataGenerator()->create_course();
        $other = $this->getDataGenerator()->create_course();
        $student = $this->getDataGenerator()->create_and_enrol($course, 'student');
        $this->getDataGenerator()->enrol_user($student->id, $other->id, 'student');
        foreach ([$course, $other] as $c) {
            $instance = $this->getDataGenerator()->create_module('playerpile', ['course' => $c->id]);
            \mod_playerpile\local\attempt_manager::start($DB->get_record('playerpile', ['id' => $instance->id]), (int)$student->id);
        }

        reset_course_userdata((object)['id' => $course->id, 'courseid' => $course->id, 'reset_playerpile_attempts' => 0]);
        $this->assertSame(2, $DB->count_records('playerpile_attempts'));

        reset_course_userdata((object)['id' => $course->id, 'courseid' => $course->id, 'reset_playerpile_attempts' => 1]);
        $this->assertSame(1, $DB->count_records('playerpile_attempts'));
        $remaining = $DB->get_record('playerpile_attempts', []);
        $this->assertSame((int)$other->id, (int)$DB->get_field('playerpile', 'course', ['id' => $remaining->playerpileid]));
    }

    /**
     * Gives an activity a question with its answers and a card, a student's attempt that answered and opened them, and a
     * defeat the student bought with a PlayerHUD item.
     *
     * @param \stdClass $playerpile Activity, as stored.
     * @param int $userid Student.
     * @return void
     */
    private static function fill(\stdClass $playerpile, int $userid): void {
        global $DB;
        $now = time();
        $questionid = \mod_playerpile\local\questions_repository::add_question(
            (int)$playerpile->id,
            'truefalse',
            'Q',
            '',
            [['text' => 'True', 'iscorrect' => true], ['text' => 'False', 'iscorrect' => false]],
            0
        );
        $cardid = $DB->insert_record('playerpile_cards', (object)['playerpileid' => $playerpile->id, 'title' => 'C',
            'content' => '', 'contentformat' => FORMAT_HTML, 'cardlevel' => 0, 'cardphase' => 0, 'sortorder' => 1,
            'addedby' => 0, 'timecreated' => $now, 'timemodified' => $now]);
        $attempt = \mod_playerpile\local\attempt_manager::start($playerpile, $userid);
        $DB->insert_record('playerpile_attempt_questions', (object)['attemptid' => $attempt->id, 'questionid' => $questionid,
            'purpose' => 'tile', 'booster' => '', 'eventoffset' => 0, 'timecreated' => $now, 'timemodified' => $now]);
        $DB->insert_record('playerpile_attempt_cards', (object)['attemptid' => $attempt->id, 'cardid' => $cardid,
            'eventoffset' => 0, 'timeviewed' => $now, 'timecreated' => $now, 'timemodified' => $now]);
        // A defeat bought with a PlayerHUD item, as hud_shop records it.
        $DB->insert_record('playerpile_hud_spends', (object)['playerpileid' => $playerpile->id, 'userid' => $userid,
            'purpose' => 'retry', 'eventoffset' => 0, 'itemid' => 1, 'qty' => 1, 'timecreated' => $now]);
    }

    /**
     * Rows an activity has in each of its tables.
     *
     * @param int $playerpileid Activity.
     * @return int[] Keyed by table.
     */
    private static function rows(int $playerpileid): array {
        global $DB;
        $byattempt = 'attemptid IN (SELECT id FROM {playerpile_attempts} WHERE playerpileid = :ppid)';
        return [
            'questions' => $DB->count_records('playerpile_questions', ['playerpileid' => $playerpileid]),
            'answers' => $DB->count_records_select(
                'playerpile_question_answers',
                'questionid IN (SELECT id FROM {playerpile_questions} WHERE playerpileid = :ppid)',
                ['ppid' => $playerpileid]
            ),
            'cards' => $DB->count_records('playerpile_cards', ['playerpileid' => $playerpileid]),
            'attempts' => $DB->count_records('playerpile_attempts', ['playerpileid' => $playerpileid]),
            'drawn' => $DB->count_records_select('playerpile_attempt_questions', $byattempt, ['ppid' => $playerpileid]),
            'opened' => $DB->count_records_select('playerpile_attempt_cards', $byattempt, ['ppid' => $playerpileid]),
            'spends' => $DB->count_records('playerpile_hud_spends', ['playerpileid' => $playerpileid]),
        ];
    }

    /**
     * Deleting the activity empties every one of its tables and leaves another activity whole.
     *
     * @return void
     */
    public function test_delete_instance_removes_every_table(): void {
        global $DB;
        $course = $this->getDataGenerator()->create_course();
        $student = $this->getDataGenerator()->create_and_enrol($course, 'student');
        $ids = [];
        foreach (['a', 'b'] as $key) {
            $instance = $this->getDataGenerator()->create_module('playerpile', ['course' => $course->id]);
            self::fill($DB->get_record('playerpile', ['id' => $instance->id]), (int)$student->id);
            $ids[$key] = $instance;
        }
        $full = ['questions' => 1, 'answers' => 2, 'cards' => 1, 'attempts' => 1, 'drawn' => 1, 'opened' => 1,
            'spends' => 1];
        $this->assertSame($full, self::rows((int)$ids['a']->id));

        self::delete_module($course, (int)$ids['a']->cmid);

        $this->assertSame(array_fill_keys(array_keys($full), 0), self::rows((int)$ids['a']->id));
        $this->assertSame($full, self::rows((int)$ids['b']->id));
    }

    /**
     * Resetting the course empties the students' tables and their grades, and keeps the questions and cards.
     *
     * @return void
     */
    public function test_course_reset_clears_the_students_tables_and_grades(): void {
        global $CFG, $DB;
        require_once($CFG->libdir . '/gradelib.php');
        $course = $this->getDataGenerator()->create_course();
        $student = $this->getDataGenerator()->create_and_enrol($course, 'student');
        $instance = $this->getDataGenerator()->create_module('playerpile', ['course' => $course->id]);
        $playerpile = $DB->get_record('playerpile', ['id' => $instance->id]);
        $this->getDataGenerator()->get_plugin_generator('mod_playerpile')->play_phase($playerpile, (int)$student->id);
        self::fill($playerpile, (int)$student->id);
        $grades = grade_get_grades($course->id, 'mod', 'playerpile', $playerpile->id, $student->id);
        $this->assertNotNull($grades->items[0]->grades[$student->id]->grade);

        reset_course_userdata((object)['id' => $course->id, 'courseid' => $course->id, 'reset_playerpile_attempts' => 1]);

        $this->assertSame(
            ['questions' => 1, 'answers' => 2, 'cards' => 1, 'attempts' => 0, 'drawn' => 0, 'opened' => 0, 'spends' => 0],
            self::rows((int)$playerpile->id)
        );
        $grades = grade_get_grades($course->id, 'mod', 'playerpile', $playerpile->id, $student->id);
        $this->assertNull($grades->items[0]->grades[$student->id]->grade);
    }

    /**
     * Deletes a course module the way the running core version does.
     *
     * course_delete_module() is deprecated since Moodle 5.2 (MDL-86856) in favour of cmactions::delete(), which does
     * not exist before 5.2.
     *
     * @param \stdClass $course The course.
     * @param int $cmid The course module.
     * @return void
     */
    private static function delete_module(\stdClass $course, int $cmid): void {
        if (method_exists(\core_courseformat\local\cmactions::class, 'delete')) {
            (new \core_courseformat\local\cmactions($course))->delete($cmid);
        } else {
            course_delete_module($cmid);
        }
    }
}
