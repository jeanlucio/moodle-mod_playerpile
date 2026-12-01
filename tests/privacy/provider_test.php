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
        attempt_manager::start($playerpile, (int)$s1->id);
        attempt_manager::start($playerpile, (int)$s2->id);
        return [$cm, $context, $s1, $s2, $playerpile];
    }

    /**
     * The declared columns of the students' tables are exactly their columns, so a new column cannot go undeclared.
     *
     * @return void
     */
    public function test_declared_fields_match_the_tables(): void {
        global $DB;
        $tables = [
            'playerpile_attempts' => provider::ATTEMPT_FIELDS,
            'playerpile_attempt_questions' => provider::DRAWN_FIELDS,
            'playerpile_attempt_cards' => provider::OPENED_FIELDS,
        ];
        foreach ($tables as $table => $declared) {
            $columns = array_values(array_diff(array_keys($DB->get_columns($table)), ['id']));
            sort($columns);
            sort($declared);
            $this->assertSame($columns, $declared, $table);
        }

        $items = provider::get_metadata(new collection('mod_playerpile'))->get_collection();
        $this->assertCount(6, $items);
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

        $this->assertSame(1, $DB->count_records('playerpile_questions', ['playerpileid' => $cm->instance, 'addedby' => 0]));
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
    }

    /**
     * Deleting for one user, for a list and for the whole context removes only the right attempts.
     *
     * @return void
     */
    public function test_delete(): void {
        global $DB;
        [$cm, $context, $s1, $s2, $playerpile] = $this->setup_attempts();

        provider::delete_data_for_user(new approved_contextlist($s1, 'mod_playerpile', [$context->id]));
        $this->assertSame(0, $DB->count_records('playerpile_attempts', ['userid' => $s1->id]));
        $this->assertSame(1, $DB->count_records('playerpile_attempts', ['userid' => $s2->id]));

        attempt_manager::start($playerpile, (int)$s1->id);
        provider::delete_data_for_users(new approved_userlist($context, 'mod_playerpile', [$s2->id]));
        $this->assertSame(1, $DB->count_records('playerpile_attempts', ['userid' => $s1->id]));
        $this->assertSame(0, $DB->count_records('playerpile_attempts', ['userid' => $s2->id]));

        provider::delete_data_for_all_users_in_context($context);
        $this->assertSame(0, $DB->count_records('playerpile_attempts', ['playerpileid' => $cm->instance]));
    }
}
