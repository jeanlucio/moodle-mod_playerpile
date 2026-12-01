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
 * Tests for backup, restore and duplication.
 *
 * @package    mod_playerpile
 * @category   test
 * @copyright  2026 Jean Lúcio
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace mod_playerpile;

use core_courseformat\local\cmactions;
use mod_playerpile\local\attempt_manager;
use mod_playerpile\local\layout_repository;
use mod_playerpile\local\questions_repository;
use mod_playerpile\tests\playerhud_fixture;

/**
 * Tests that backup and restore, and "Duplicate", carry the settings, the question bank, the information cards with
 * their files and links, and the students' attempts with every id remapped (CA15).
 *
 * @covers \backup_playerpile_activity_structure_step
 * @covers \restore_playerpile_activity_structure_step
 * @covers \restore_playerpile_activity_task
 * @covers \backup_playerpile_activity_task
 */
final class backup_restore_test extends \advanced_testcase {
    use playerhud_fixture;

    /** @var string[] Settings checked after a restore. */
    private const SETTINGS = ['name', 'startlevel', 'endlevel', 'questiontrios', 'booktrios', 'freeboosters', 'secondchance',
        'hints', 'questionhints', 'maxattempts', 'considererrors', 'grade', 'gradepass'];

    #[\Override]
    protected function setUp(): void {
        global $CFG;
        parent::setUp();
        $this->resetAfterTest();
        $this->setAdminUser();
        require_once($CFG->dirroot . '/course/lib.php');
        require_once($CFG->dirroot . '/mod/playerpile/lib.php');
        require_once($CFG->dirroot . '/backup/util/includes/backup_includes.php');
        require_once($CFG->dirroot . '/backup/util/includes/restore_includes.php');
    }

    /**
     * A course with an activity, a teacher's question and card (each with a link to the course and a file), and a
     * student's attempt that drew the question and opened the card.
     *
     * @return array [course, playerpile, teacher, student, ids: question, rightanswer, card, attempt]
     */
    private function make_course(): array {
        global $CFG, $DB;
        $course = $this->getDataGenerator()->create_course();
        $teacher = $this->getDataGenerator()->create_and_enrol($course, 'editingteacher');
        $student = $this->getDataGenerator()->create_and_enrol($course, 'student');
        $instance = $this->getDataGenerator()->create_module('playerpile', ['course' => $course->id, 'name' => 'Pile',
            'startlevel' => 2, 'endlevel' => 4, 'questiontrios' => 1, 'booktrios' => 1, 'freeboosters' => 2, 'secondchance' => 0,
            'hints' => 0, 'questionhints' => 0, 'maxattempts' => 4, 'considererrors' => 1, 'grade' => 50, 'gradepass' => 20]);
        $playerpile = $DB->get_record('playerpile', ['id' => $instance->id], '*', MUST_EXIST);
        $context = \context_module::instance($instance->cmid);
        $link = $CFG->wwwroot . '/course/view.php?id=' . $course->id;

        $questionid = questions_repository::add_question(
            (int)$playerpile->id,
            'multichoice',
            'Read <a href="' . $link . '">the course</a>.',
            'See <a href="' . $link . '">the course</a>.',
            [
                ['text' => 'In <a href="' . $link . '">the course</a>', 'iscorrect' => true],
                ['text' => 'Nowhere', 'iscorrect' => false],
            ],
            (int)$teacher->id,
            'manual',
            true,
            FORMAT_HTML
        );
        $right = (int)$DB->get_field('playerpile_question_answers', 'id', ['questionid' => $questionid, 'iscorrect' => 1]);
        $cardid = $DB->insert_record('playerpile_cards', (object)['playerpileid' => $playerpile->id, 'title' => 'Light',
            'content' => 'More in <a href="' . $link . '">the course</a>.', 'contentformat' => FORMAT_HTML, 'cardlevel' => 0,
            'cardphase' => 0, 'sortorder' => 1, 'addedby' => $teacher->id, 'timecreated' => time(),
            'timemodified' => time()]);
        $fs = get_file_storage();
        foreach (['questiontext' => $questionid, 'card' => $cardid] as $area => $itemid) {
            $fs->create_file_from_string(['contextid' => $context->id, 'component' => 'mod_playerpile', 'filearea' => $area,
                'itemid' => $itemid, 'filepath' => '/', 'filename' => "{$area}.txt"], $area);
        }

        $attempt = attempt_manager::start($playerpile, (int)$student->id);
        $now = time();
        $DB->insert_record('playerpile_attempt_questions', (object)['attemptid' => $attempt->id, 'questionid' => $questionid,
            'purpose' => 'tile', 'booster' => '', 'eventoffset' => 0, 'answerid' => $right, 'correct' => 1,
            'timeanswered' => $now, 'timecreated' => $now, 'timemodified' => $now]);
        $DB->insert_record('playerpile_attempt_cards', (object)['attemptid' => $attempt->id, 'cardid' => $cardid,
            'eventoffset' => 0, 'timeviewed' => $now, 'timecreated' => $now, 'timemodified' => $now]);

        return [$course, $playerpile, $teacher, $student,
            ['question' => $questionid, 'right' => $right, 'card' => (int)$cardid, 'attempt' => (int)$attempt->id]];
    }

    /**
     * Backs up a course and restores it into a new one.
     *
     * @param \stdClass $course The course.
     * @param bool $users Whether user data goes in the backup.
     * @param bool $logs Whether the logs go in the backup.
     * @return \stdClass The new course.
     */
    private function backup_and_restore(\stdClass $course, bool $users = true, bool $logs = false): \stdClass {
        $admin = get_admin();
        $bc = new \backup_controller(
            \backup::TYPE_1COURSE,
            $course->id,
            \backup::FORMAT_MOODLE,
            \backup::INTERACTIVE_NO,
            \backup::MODE_GENERAL,
            $admin->id
        );
        $bc->get_plan()->get_setting('users')->set_value($users);
        $bc->get_plan()->get_setting('logs')->set_value($logs);
        $bc->execute_plan();
        $file = $bc->get_results()['backup_destination'];
        $bc->destroy();

        $newcourse = $this->getDataGenerator()->create_course();
        $tempdir = \restore_controller::get_tempdir_name($newcourse->id, $admin->id);
        $file->extract_to_pathname(get_file_packer('application/vnd.moodle.backup'), make_backup_temp_directory($tempdir));
        $rc = new \restore_controller(
            $tempdir,
            $newcourse->id,
            \backup::INTERACTIVE_NO,
            \backup::MODE_GENERAL,
            $admin->id,
            \backup::TARGET_EXISTING_ADDING
        );
        $rc->execute_precheck();
        $rc->execute_plan();
        $rc->destroy();
        // Core's grade_item_created event declares no restore mapping, and restoring its log row says so with debugging().
        $this->resetDebugging();
        return $newcourse;
    }

    /**
     * A restore into another course brings the settings, the content with its files and decoded links, and the
     * attempt with the drawn question, its answer and the opened card pointing at the restored rows.
     *
     * @return void
     */
    public function test_restore_with_users(): void {
        global $CFG, $DB;
        [$course, $playerpile, $teacher, $student, $old] = $this->make_course();

        $newcourse = $this->backup_and_restore($course);

        $restored = $DB->get_record('playerpile', ['course' => $newcourse->id], '*', MUST_EXIST);
        foreach (self::SETTINGS as $field) {
            $this->assertEquals($playerpile->$field, $restored->$field, $field);
        }
        $newlink = $CFG->wwwroot . '/course/view.php?id=' . $newcourse->id;
        $context = \context_module::instance(get_coursemodule_from_instance('playerpile', $restored->id)->id);
        $fs = get_file_storage();

        $question = $DB->get_record('playerpile_questions', ['playerpileid' => $restored->id], '*', MUST_EXIST);
        $this->assertNotEquals($old['question'], $question->id);
        $this->assertStringContainsString($newlink, $question->questiontext);
        $this->assertStringContainsString($newlink, $question->hint);
        $this->assertEquals($teacher->id, $question->addedby);
        $right = $DB->get_record(
            'playerpile_question_answers',
            ['questionid' => $question->id, 'iscorrect' => 1],
            '*',
            MUST_EXIST
        );
        $this->assertStringContainsString($newlink, $right->answertext);
        $this->assertTrue($fs->file_exists(
            $context->id,
            'mod_playerpile',
            'questiontext',
            $question->id,
            '/',
            'questiontext.txt'
        ));

        $card = $DB->get_record('playerpile_cards', ['playerpileid' => $restored->id], '*', MUST_EXIST);
        $this->assertStringContainsString($newlink, $card->content);
        $this->assertStringNotContainsString('$@', $card->content . $question->questiontext . $right->answertext);
        $this->assertEquals($teacher->id, $card->addedby);
        $this->assertTrue($fs->file_exists($context->id, 'mod_playerpile', 'card', $card->id, '/', 'card.txt'));

        $attempt = $DB->get_record('playerpile_attempts', ['playerpileid' => $restored->id], '*', MUST_EXIST);
        $original = $DB->get_record('playerpile_attempts', ['id' => $old['attempt']], '*', MUST_EXIST);
        $this->assertEquals($student->id, $attempt->userid);
        foreach (['seed', 'engineversion', 'attemptlevel', 'attemptphase', 'questiontrios', 'booktrios', 'status'] as $field) {
            $this->assertEquals($original->$field, $attempt->$field, $field);
        }
        $drawn = $DB->get_record('playerpile_attempt_questions', ['attemptid' => $attempt->id], '*', MUST_EXIST);
        $this->assertEquals($question->id, $drawn->questionid);
        $this->assertEquals($right->id, $drawn->answerid);
        $opened = $DB->get_record('playerpile_attempt_cards', ['attemptid' => $attempt->id], '*', MUST_EXIST);
        $this->assertEquals($card->id, $opened->cardid);

        // The restored attempt deals the same board: the deal is rebuilt from the seed and the special trios recorded.
        $phase = layout_repository::get_phase((int)$attempt->attemptlevel, (int)$attempt->attemptphase);
        $this->assertSame(attempt_manager::deal($original, $phase), attempt_manager::deal($attempt, $phase));
    }

    /**
     * Without user data the content comes through and the attempts stay behind.
     *
     * @return void
     */
    public function test_restore_without_users(): void {
        global $DB;
        [$course] = $this->make_course();

        $newcourse = $this->backup_and_restore($course, false);

        $restored = $DB->get_record('playerpile', ['course' => $newcourse->id], '*', MUST_EXIST);
        $this->assertSame(1, $DB->count_records('playerpile_questions', ['playerpileid' => $restored->id]));
        $this->assertSame(1, $DB->count_records('playerpile_cards', ['playerpileid' => $restored->id]));
        $this->assertSame(0, $DB->count_records('playerpile_attempts', ['playerpileid' => $restored->id]));
    }

    /**
     * The logs of the attempt events point at the restored attempt, not at the original one.
     *
     * @return void
     */
    public function test_restore_remaps_the_attempt_events(): void {
        global $DB;
        $this->preventResetByRollback();
        set_config('enabled_stores', 'logstore_standard', 'tool_log');
        set_config('buffersize', 0, 'logstore_standard');
        get_log_manager(true);
        $course = $this->getDataGenerator()->create_course();
        $student = $this->getDataGenerator()->create_and_enrol($course, 'student');
        $instance = $this->getDataGenerator()->create_module('playerpile', ['course' => $course->id]);
        $playerpile = $DB->get_record('playerpile', ['id' => $instance->id], '*', MUST_EXIST);
        $this->getDataGenerator()->get_plugin_generator('mod_playerpile')->play_phase($playerpile, (int)$student->id);

        $newcourse = $this->backup_and_restore($course, true, true);

        $restored = $DB->get_record('playerpile', ['course' => $newcourse->id], '*', MUST_EXIST);
        $attempt = $DB->get_record('playerpile_attempts', ['playerpileid' => $restored->id], '*', MUST_EXIST);
        foreach (['attempt_started', 'attempt_finished'] as $event) {
            $log = $DB->get_record('logstore_standard_log', ['eventname' => "\\mod_playerpile\\event\\{$event}",
                'courseid' => $newcourse->id], '*', MUST_EXIST);
            $this->assertEquals($attempt->id, $log->objectid, $event);
        }
    }

    /**
     * Duplicating copies the instance, its questions and cards, renames the copy and registers the context mapping;
     * the students' attempts stay with the original.
     *
     * A restore step that returns its paths without prepare_activity_structure() leaves the
     * old-to-new context mapping unset, and duplicating then throws unknown_context_mapping.
     *
     * @return void
     */
    public function test_duplicate_activity(): void {
        global $DB;
        [$course, $playerpile] = $this->make_course();
        $cm = get_coursemodule_from_instance('playerpile', $playerpile->id, $course->id, false, MUST_EXIST);

        // Core's duplicate_module() is deprecated since Moodle 5.2 (MDL-86858), replaced by
        // cmactions::duplicate(), which does not exist before 5.2.
        if (method_exists(cmactions::class, 'duplicate')) {
            $newcm = (new cmactions($course))->duplicate($cm->id);
        } else {
            $newcm = duplicate_module($course, $cm);
        }

        $this->assertNotNull($newcm);
        $this->assertNotSame((int)$cm->id, (int)$newcm->id);
        $this->assertStringContainsString('(copy)', $newcm->name);
        $copy = (int)$newcm->instance;
        $this->assertSame(2, $DB->count_records('playerpile', ['course' => $course->id]));
        $this->assertSame(1, $DB->count_records('playerpile_questions', ['playerpileid' => $copy]));
        $this->assertSame(2, $DB->count_records_sql(
            'SELECT COUNT(1) FROM {playerpile_question_answers} a JOIN {playerpile_questions} q ON q.id = a.questionid
              WHERE q.playerpileid = ?',
            [$copy]
        ));
        $this->assertSame(1, $DB->count_records('playerpile_cards', ['playerpileid' => $copy]));
        $this->assertSame(0, $DB->count_records('playerpile_attempts', ['playerpileid' => $copy]));
    }

    /**
     * A full course restore points the PlayerHUD resources at the restored block's items and brings the students'
     * spends, tied to the restored attempt and question; a duplicate in the same course keeps the same items.
     *
     * @return void
     */
    public function test_playerhud_items_and_spends(): void {
        global $DB;
        $this->require_playerhud();
        [$course, $playerpile, , $student, $old] = $this->make_course();
        $block = $this->add_playerhud_block($course);
        $names = ['hud_win_grant_item' => 'Prize', 'hud_retry_cost_item' => 'Ticket', 'hud_hint_item' => 'Lamp',
            'hud_help_item' => 'Potion'];
        $items = [];
        foreach ($names as $field => $name) {
            $items[$field] = $this->add_playerhud_item($block, $name);
            $DB->set_field('playerpile', $field, $items[$field], ['id' => $playerpile->id]);
        }
        $drawnid = (int)$DB->get_field('playerpile_attempt_questions', 'id', ['attemptid' => $old['attempt']]);
        $now = time();
        $spends = [
            ['purpose' => 'help', 'attemptid' => $old['attempt'], 'booster' => 'undo', 'eventoffset' => 3,
                'itemid' => $items['hud_help_item']],
            ['purpose' => 'hint', 'attemptid' => $old['attempt'], 'attemptquestionid' => $drawnid,
                'itemid' => $items['hud_hint_item']],
            ['purpose' => 'retry', 'itemid' => $items['hud_retry_cost_item']],
        ];
        foreach ($spends as $spend) {
            $DB->insert_record('playerpile_hud_spends', (object)($spend + ['playerpileid' => $playerpile->id,
                'userid' => $student->id, 'qty' => 2, 'timecreated' => $now]));
        }

        $newcourse = $this->backup_and_restore($course);

        $restored = $DB->get_record('playerpile', ['course' => $newcourse->id], '*', MUST_EXIST);
        $newblock = (int)$DB->get_field_sql(
            "SELECT bi.id FROM {block_instances} bi JOIN {context} ctx ON ctx.id = bi.parentcontextid
              WHERE bi.blockname = 'playerhud' AND ctx.contextlevel = :level AND ctx.instanceid = :courseid",
            ['level' => CONTEXT_COURSE, 'courseid' => $newcourse->id]
        );
        $newitems = $DB->get_records_menu('block_playerhud_items', ['blockinstanceid' => $newblock], '', 'name, id');
        foreach ($names as $field => $name) {
            $this->assertEquals($newitems[$name], $restored->$field, $field);
            $this->assertNotEquals($items[$field], $restored->$field, $field);
        }
        $attempt = $DB->get_record('playerpile_attempts', ['playerpileid' => $restored->id], '*', MUST_EXIST);
        $drawn = $DB->get_record('playerpile_attempt_questions', ['attemptid' => $attempt->id], '*', MUST_EXIST);
        $spends = $DB->get_records('playerpile_hud_spends', ['playerpileid' => $restored->id], 'purpose');
        $this->assertCount(3, $spends);
        $bypurpose = array_column(array_values($spends), null, 'purpose');
        $this->assertEquals($attempt->id, $bypurpose['help']->attemptid);
        $this->assertSame(['undo', 3], [$bypurpose['help']->booster, (int)$bypurpose['help']->eventoffset]);
        $this->assertEquals($newitems['Potion'], $bypurpose['help']->itemid);
        $this->assertEquals($drawn->id, $bypurpose['hint']->attemptquestionid);
        $this->assertNull($bypurpose['retry']->attemptid);
        $this->assertEquals($student->id, $bypurpose['retry']->userid);
        $this->assertSame(1, \mod_playerpile\local\hud_shop::retries_bought($restored, (int)$student->id));

        $cm = get_coursemodule_from_instance('playerpile', $playerpile->id, $course->id, false, MUST_EXIST);
        $newcm = method_exists(cmactions::class, 'duplicate')
            ? (new cmactions($course))->duplicate($cm->id) : duplicate_module($course, $cm);
        $copy = $DB->get_record('playerpile', ['id' => $newcm->instance], '*', MUST_EXIST);
        foreach ($items as $field => $itemid) {
            $this->assertEquals($itemid, $copy->$field, $field);
        }
    }

    /**
     * An item of another course's PlayerHUD block is dropped on restore: item ids are one site-wide sequence.
     *
     * @return void
     */
    public function test_playerhud_item_of_another_course_is_dropped(): void {
        global $DB;
        $this->require_playerhud();
        [$course, $playerpile] = $this->make_course();
        $this->add_playerhud_block($course);
        $foreign = $this->add_playerhud_item($this->add_playerhud_block($this->getDataGenerator()->create_course()), 'X');
        $DB->set_field('playerpile', 'hud_help_item', $foreign, ['id' => $playerpile->id]);

        $newcourse = $this->backup_and_restore($course, false);

        $this->assertSame(0, (int)$DB->get_field('playerpile', 'hud_help_item', ['course' => $newcourse->id]));
    }
}
