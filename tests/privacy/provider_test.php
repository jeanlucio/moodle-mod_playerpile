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

namespace mod_playerpile\privacy;

use core_privacy\local\metadata\collection;
use core_privacy\local\request\approved_contextlist;
use core_privacy\local\request\approved_userlist;
use core_privacy\local\request\userlist;
use core_privacy\local\request\writer;
use core_privacy\tests\provider_testcase;
use mod_playerpile\local\attempt_manager;

/**
 * Tests for the Privacy API provider (CA16).
 *
 * @package    mod_playerpile
 * @category   test
 * @copyright  2026 Jean Lúcio
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \mod_playerpile\privacy\provider
 */
final class provider_test extends provider_testcase {
    /**
     * Creates a course with an activity and two students who started an attempt each.
     *
     * @return array [cm, context, student1, student2, playerpile]
     */
    private function setup_attempts(): array {
        global $DB;
        $this->resetAfterTest();
        $course = $this->getDataGenerator()->create_course();
        $instance = $this->getDataGenerator()->create_module('playerpile', ['course' => $course->id]);
        $cm = get_coursemodule_from_instance('playerpile', $instance->id);
        $context = \context_module::instance($cm->id);
        $playerpile = $DB->get_record('playerpile', ['id' => $instance->id]);
        $s1 = $this->getDataGenerator()->create_and_enrol($course, 'student');
        $s2 = $this->getDataGenerator()->create_and_enrol($course, 'student');
        foreach ([$s1, $s2] as $student) {
            self::add_children($playerpile, (int)attempt_manager::start($playerpile, (int)$student->id)->id);
        }
        return [$cm, $context, $s1, $s2, $playerpile];
    }

    /**
     * Gives an attempt a question it answered, a card it opened and a help bought, as the game records them.
     *
     * @param \stdClass $playerpile Activity.
     * @param int $attemptid Attempt.
     * @return void
     */
    private static function add_children(\stdClass $playerpile, int $attemptid): void {
        global $DB;
        $now = time();
        $questionid = $DB->get_field('playerpile_questions', 'id', ['playerpileid' => $playerpile->id])
            ?: \mod_playerpile\local\questions_repository::add_question(
                (int)$playerpile->id,
                'truefalse',
                'Q',
                '',
                [['text' => 'True', 'iscorrect' => true], ['text' => 'False', 'iscorrect' => false]],
                0
            );
        $cardid = $DB->get_field('playerpile_cards', 'id', ['playerpileid' => $playerpile->id])
            ?: $DB->insert_record('playerpile_cards', (object)['playerpileid' => $playerpile->id, 'title' => 'C',
                'content' => '', 'contentformat' => FORMAT_HTML, 'cardlevel' => 0, 'cardphase' => 0, 'sortorder' => 1,
                'addedby' => 0, 'timecreated' => $now, 'timemodified' => $now]);
        $DB->insert_record('playerpile_attempt_questions', (object)['attemptid' => $attemptid, 'questionid' => $questionid,
            'purpose' => 'tile', 'booster' => '', 'eventoffset' => 0, 'correct' => 1, 'timeanswered' => $now,
            'answerid' => $DB->get_field('playerpile_question_answers', 'id', ['questionid' => $questionid, 'iscorrect' => 1]),
            'timecreated' => $now, 'timemodified' => $now]);
        $DB->insert_record('playerpile_attempt_cards', (object)['attemptid' => $attemptid, 'cardid' => $cardid,
            'eventoffset' => 0, 'timeviewed' => $now, 'timecreated' => $now, 'timemodified' => $now]);
        // A help bought with a PlayerHUD item, as hud_shop records it.
        $DB->insert_record('playerpile_hud_spends', (object)['playerpileid' => $playerpile->id, 'purpose' => 'help',
            'userid' => $DB->get_field('playerpile_attempts', 'userid', ['id' => $attemptid]), 'attemptid' => $attemptid,
            'booster' => 'undo', 'eventoffset' => 0, 'itemid' => 1, 'qty' => 1, 'timecreated' => $now]);
    }

    /**
     * Rows a student has in the attempt tables of an activity: attempts, questions answered, cards opened, items spent.
     *
     * @param int $playerpileid Activity.
     * @param int $userid Student.
     * @return int[]
     */
    private static function rows(int $playerpileid, int $userid): array {
        global $DB;
        $params = ['ppid' => $playerpileid, 'userid' => $userid];
        $where = 'attemptid IN (SELECT id FROM {playerpile_attempts} WHERE playerpileid = :ppid AND userid = :userid)';
        return [
            $DB->count_records('playerpile_attempts', ['playerpileid' => $playerpileid, 'userid' => $userid]),
            $DB->count_records_select('playerpile_attempt_questions', $where, $params),
            $DB->count_records_select('playerpile_attempt_cards', $where, $params),
            $DB->count_records('playerpile_hud_spends', ['playerpileid' => $playerpileid, 'userid' => $userid]),
        ];
    }

    /**
     * The declared columns of the students' tables are exactly their columns, and every column of the content
     * tables is declared or listed as left out, so a new column cannot go undeclared.
     *
     * @return void
     */
    public function test_declared_fields_match_the_tables(): void {
        global $DB;
        $tables = [
            'playerpile_attempts' => provider::ATTEMPT_FIELDS,
            'playerpile_attempt_questions' => provider::DRAWN_FIELDS,
            'playerpile_attempt_cards' => provider::OPENED_FIELDS,
            'playerpile_hud_spends' => provider::SPEND_FIELDS,
        ];
        foreach ($tables as $table => $declared) {
            $columns = array_values(array_diff(array_keys($DB->get_columns($table)), ['id']));
            sort($columns);
            sort($declared);
            $this->assertSame($columns, $declared, $table);
        }

        $items = provider::get_metadata(new collection('mod_playerpile'))->get_collection();
        $this->assertCount(7, $items);

        // The questions and cards are the teacher's content: only who added them identifies a person, so the
        // rest is left out on purpose. A new column must be declared or added to this list.
        $leftout = [
            'playerpile_cards' => ['playerpileid', 'content', 'contentformat', 'cardlevel', 'cardphase', 'sortorder',
                'timemodified'],
            'playerpile_questions' => ['playerpileid', 'qtype', 'questiontextformat', 'generalfeedback', 'hint',
                'source', 'sourceid', 'approved', 'phase', 'questionlevel', 'timemodified'],
        ];
        $declaredbytable = [];
        foreach ($items as $item) {
            $declaredbytable[$item->get_name()] = array_keys($item->get_privacy_fields() ?? []);
        }
        foreach ($leftout as $table => $omitted) {
            $columns = array_values(array_diff(array_keys($DB->get_columns($table)), ['id']));
            $accounted = array_merge($declaredbytable[$table], $omitted);
            sort($columns);
            sort($accounted);
            $this->assertSame($columns, $accounted, $table);
        }
        foreach ($items as $item) {
            $this->assertTrue(get_string_manager()->string_exists($item->get_summary(), 'mod_playerpile'));
            foreach ($item->get_privacy_fields() ?? [] as $string) {
                $this->assertTrue(get_string_manager()->string_exists($string, 'mod_playerpile'), $string);
            }
        }
    }

    /**
     * Deleting a teacher's data keeps the questions they added but no longer attributes them.
     *
     * @return void
     */
    public function test_question_author_is_anonymised(): void {
        global $DB;
        [$cm, $context] = $this->setup_attempts();
        $teacher = $this->getDataGenerator()->create_user();
        $DB->insert_record('playerpile_questions', (object)[
            'playerpileid' => $cm->instance, 'qtype' => 'truefalse', 'questiontext' => 'Q', 'questiontextformat' => 2,
            'source' => 'manual', 'approved' => 1, 'phase' => 0, 'questionlevel' => 0, 'timecreated' => time(),
            'timemodified' => time(), 'addedby' => $teacher->id,
        ]);
        $contexts = array_map('intval', provider::get_contexts_for_userid($teacher->id)->get_contextids());
        $this->assertContains((int)$context->id, $contexts);

        provider::delete_data_for_user(new approved_contextlist($teacher, 'mod_playerpile', [$context->id]));

        $this->assertSame(0, $DB->count_records('playerpile_questions', ['addedby' => $teacher->id]));
        $this->assertSame(2, $DB->count_records('playerpile_questions', ['playerpileid' => $cm->instance]));
    }

    /**
     * The activity context is found for a student with attempts, and both students are listed in it.
     *
     * @return void
     */
    public function test_contexts_and_users(): void {
        [, $context, $s1, $s2] = $this->setup_attempts();

        $this->assertSame([(int)$context->id], array_map('intval', provider::get_contexts_for_userid($s1->id)->get_contextids()));
        $userlist = new userlist($context, 'mod_playerpile');
        provider::get_users_in_context($userlist);
        $ids = $userlist->get_userids();
        sort($ids);
        $this->assertEquals([$s1->id, $s2->id], $ids);
    }

    /**
     * The "seen the rules" preference is exported only for a user who has it.
     *
     * @return void
     */
    public function test_export_user_preferences(): void {
        $this->resetAfterTest();
        $seen = $this->getDataGenerator()->create_user();
        $other = $this->getDataGenerator()->create_user();
        \mod_playerpile\local\intro_service::first_time((int)$seen->id);

        provider::export_user_preferences((int)$seen->id);
        $prefs = writer::with_context(\context_system::instance())->get_user_preferences('mod_playerpile');
        $this->assertTrue(property_exists($prefs, 'mod_playerpile_introseen'));

        writer::reset();
        provider::export_user_preferences((int)$other->id);
        $this->assertEmpty((array)writer::with_context(\context_system::instance())->get_user_preferences('mod_playerpile'));
    }

    /**
     * A student's attempts are exported in the activity context.
     *
     * @return void
     */
    public function test_export(): void {
        [, $context, $s1] = $this->setup_attempts();

        $this->export_context_data_for_user($s1->id, $context, 'mod_playerpile');

        $data = writer::with_context($context)->get_data([]);
        $this->assertCount(1, $data->attempts);
        $this->assertSame('inprogress', $data->attempts[0]['status']);
        $this->assertCount(1, $data->attempts[0]['questions']);
        $this->assertSame('Yes', $data->attempts[0]['questions'][0]['correct']);
        $this->assertSame('Q', $data->attempts[0]['questions'][0]['question']);
        $this->assertSame('True', $data->attempts[0]['questions'][0]['answer']);
        $this->assertNotSame('-', $data->attempts[0]['questions'][0]['timeanswered']);
        $this->assertCount(1, $data->attempts[0]['cardsopened']);
        $this->assertSame(['help', 'undo', 1], [$data->hudspends[0]['purpose'], $data->hudspends[0]['booster'],
            $data->hudspends[0]['qty']]);
    }

    /**
     * Deleting for one user, for a list and for the whole context removes only the right attempts.
     *
     * @return void
     */
    public function test_delete(): void {
        global $DB;
        [$cm, $context, $s1, $s2, $playerpile] = $this->setup_attempts();
        // The same students in another activity, whose data must survive every deletion below.
        $other = $this->getDataGenerator()->create_module('playerpile', ['course' => $cm->course]);
        $otherpile = $DB->get_record('playerpile', ['id' => $other->id]);
        foreach ([$s1, $s2] as $student) {
            self::add_children($otherpile, (int)attempt_manager::start($otherpile, (int)$student->id)->id);
        }
        $ppid = (int)$playerpile->id;

        provider::delete_data_for_user(new approved_contextlist($s1, 'mod_playerpile', [$context->id]));
        $this->assertSame([0, 0, 0, 0], self::rows($ppid, (int)$s1->id));
        $this->assertSame([1, 1, 1, 1], self::rows($ppid, (int)$s2->id));

        self::add_children($playerpile, (int)attempt_manager::start($playerpile, (int)$s1->id)->id);
        provider::delete_data_for_users(new approved_userlist($context, 'mod_playerpile', [$s2->id]));
        $this->assertSame([1, 1, 1, 1], self::rows($ppid, (int)$s1->id));
        $this->assertSame([0, 0, 0, 0], self::rows($ppid, (int)$s2->id));

        provider::delete_data_for_all_users_in_context($context);
        $this->assertSame([0, 0, 0, 0], self::rows($ppid, (int)$s1->id));
        foreach ([$s1, $s2] as $student) {
            $this->assertSame([1, 1, 1, 1], self::rows((int)$otherpile->id, (int)$student->id));
        }
    }
}
