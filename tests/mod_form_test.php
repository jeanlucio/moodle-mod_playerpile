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
 * Tests for the activity settings form.
 *
 * @package    mod_playerpile
 * @category   test
 * @copyright  2026 Jean Lúcio
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace mod_playerpile;

use mod_playerpile\tests\playerhud_fixture;

/**
 * Tests for mod_playerpile_mod_form: validation, the completion rule's names and clearing an unticked rule.
 *
 * @covers \mod_playerpile_mod_form
 */
final class mod_form_test extends \advanced_testcase {
    use playerhud_fixture;

    /** @var \stdClass Course with completion enabled. */
    private \stdClass $course;

    #[\Override]
    protected function setUp(): void {
        global $CFG, $PAGE;
        parent::setUp();
        $this->resetAfterTest();
        $this->setAdminUser();
        require_once($CFG->dirroot . '/mod/playerpile/mod_form.php');
        require_once($CFG->dirroot . '/mod/playerpile/lib.php');
        $this->course = $this->getDataGenerator()->create_course(['enablecompletion' => 1]);
        // The form reads the course through $COURSE (sections, completion), so the page is set on it once.
        $PAGE->set_course($this->course);
    }

    /**
     * The form of an existing activity.
     *
     * @param array $settings Activity settings.
     * @return array [form, instance]
     */
    private function build_form(array $settings = []): array {
        global $DB;
        $instance = $this->getDataGenerator()->create_module('playerpile', ['course' => $this->course->id] + $settings);
        $cm = get_coursemodule_from_instance('playerpile', $instance->id);
        $data = $DB->get_record('playerpile', ['id' => $instance->id]);
        $data->instance = $instance->id;
        $data->id = $cm->id;
        $data->course = $this->course->id;
        return [new \mod_playerpile_mod_form($data, 0, $cm, $this->course), $instance];
    }

    /**
     * The form behind an activity, to read its elements, defaults and rules.
     *
     * @param \moodleform_mod $form The form.
     * @return \MoodleQuickForm
     */
    private static function quickform(\moodleform_mod $form): \MoodleQuickForm {
        return (new \ReflectionProperty(\moodleform::class, '_form'))->getValue($form);
    }

    /**
     * The form of a new activity, as course/modedit.php?add=playerpile builds it.
     *
     * @return \mod_playerpile_mod_form
     */
    private function new_form(): \mod_playerpile_mod_form {
        $current = (object)['course' => $this->course->id, 'section' => 0, 'modulename' => 'playerpile',
            'add' => 'playerpile', 'instance' => '', 'coursemodule' => ''];
        return new \mod_playerpile_mod_form($current, 0, null, $this->course);
    }

    /**
     * A new activity starts with the values of SCOPE section 4.9.
     *
     * @return void
     */
    public function test_new_activity_defaults(): void {
        $defaults = self::quickform($this->new_form())->_defaultValues;

        $expected = ['startlevel' => 1, 'endlevel' => 10, 'maxattempts' => 0, 'questiontrios' => 2, 'questionhints' => 1,
            'booktrios' => 1, 'freeboosters' => 1, 'secondchance' => 1, 'hints' => 1, 'considererrors' => 0];
        foreach ($expected as $field => $value) {
            $this->assertEquals($value, $defaults[$field], $field);
        }
    }

    /**
     * The name keeps HTML out unless the site lets names carry it, and is capped at the column's 255 characters.
     *
     * @return void
     */
    public function test_name_field(): void {
        set_config('formatstringstriptags', 1);
        $mform = self::quickform($this->new_form());
        $this->assertSame(PARAM_TEXT, $mform->_types['name']);
        $rules = (new \ReflectionProperty(\HTML_QuickForm::class, '_rules'))->getValue($mform);
        $limits = array_column(array_filter($rules['name'], fn(array $r): bool => $r['type'] === 'maxlength'), 'format');
        $this->assertSame([255], array_map('intval', $limits));

        set_config('formatstringstriptags', 0);
        $this->assertSame(PARAM_CLEANHTML, self::quickform($this->new_form())->_types['name']);
    }

    /**
     * "Consider errors" turns off without question trios, and the phases count without its box.
     *
     * @return void
     */
    public function test_field_dependencies(): void {
        $mform = self::quickform($this->new_form());
        $dependencies = (new \ReflectionProperty(\MoodleQuickForm::class, '_dependencies'))->getValue($mform);

        $this->assertContains('considererrors', $dependencies['questiontrios']['eq']['0']);
        $this->assertContains('completionphases', $dependencies['completionphasesenabled']['notchecked']['1']);
    }

    /**
     * The rule survives on the course's "Default activity completion" page, where core builds this form with a
     * suffix and silently drops any rule whose name lacks it.
     *
     * @return void
     */
    public function test_rule_kept_on_the_default_completion_page(): void {
        global $DB;
        $module = $DB->get_record('modules', ['name' => 'playerpile'], '*', MUST_EXIST);
        $module->formattedname = get_string('modulename', 'mod_playerpile');
        $defaultform = new \core_completion_defaultedit_form(null, [
            'course' => $this->course,
            'modules' => [$module->id => $module],
        ]);
        $mform = (new \ReflectionProperty($defaultform, '_form'))->getValue($defaultform);

        $this->assertTrue($mform->elementExists('completionphasesgroup_playerpile'));
        $names = array_map(
            fn($element) => $element->getName(),
            $mform->getElement('completionphasesgroup_playerpile')->getElements()
        );
        $this->assertSame(['completionphasesenabled_playerpile', 'completionphases_playerpile'], $names);
    }

    /**
     * A scale, a negative attempt limit and a number of phases the campaign does not have are refused.
     *
     * @return void
     */
    public function test_validation(): void {
        [$form, $instance] = $this->build_form();
        $base = ['name' => 'Pile', 'startlevel' => 1, 'endlevel' => 2, 'grade' => 100, 'maxattempts' => 0,
            'modulename' => 'playerpile', 'instance' => $instance->id, 'coursemodule' => $instance->cmid,
            'availabilityconditionsjson' => '', 'cmidnumber' => ''];

        $this->assertSame([], $form->validation($base, []));
        $this->assertSame([], $form->validation($base + ['completionphasesenabled' => 1, 'completionphases' => 20], []));

        $errors = $form->validation(['grade' => -3, 'maxattempts' => -1, 'completionphasesenabled' => 1,
            'completionphases' => 21] + $base, []);
        $this->assertArrayHasKey('grade', $errors);
        $this->assertArrayHasKey('maxattempts', $errors);
        $this->assertArrayHasKey('completionphasesgroup', $errors);

        $errors = $form->validation(['completionphasesenabled' => 1, 'completionphases' => 0] + $base, []);
        $this->assertArrayHasKey('completionphasesgroup', $errors);

        // The last level cannot come before the first, and the completion rule counts the phases of the range.
        $range = ['startlevel' => 6, 'endlevel' => 4] + $base;
        $this->assertArrayHasKey('endlevel', $form->validation($range, []));
        $range = ['startlevel' => 4, 'endlevel' => 6, 'completionphasesenabled' => 1, 'completionphases' => 30] + $base;
        $this->assertSame([], $form->validation($range, []));
        $range['completionphases'] = 31;
        $this->assertArrayHasKey('completionphasesgroup', $form->validation($range, []));
    }

    /**
     * On the "Default activity completion" page core adds a suffix and drops every rule element without it.
     *
     * @return void
     */
    public function test_completion_rule_names_carry_the_suffix(): void {
        [$form] = $this->build_form();
        $form->set_suffix('_playerpile');

        $this->assertSame(['completionphasesgroup_playerpile'], $form->add_completion_rules());
        $this->assertTrue($form->completion_rule_enabled([
            'completionphasesenabled_playerpile' => 1,
            'completionphases_playerpile' => 5,
        ]));
        $this->assertFalse($form->completion_rule_enabled(['completionphasesenabled' => 1, 'completionphases' => 5]));
    }

    /**
     * An unticked rule, or tracking that is not automatic, is stored as 0; a locked form leaves it alone.
     *
     * @return void
     */
    public function test_unticked_rule_is_submitted_as_zero(): void {
        [$form] = $this->build_form();

        $unticked = (object)['completionunlocked' => 1, 'completion' => COMPLETION_TRACKING_AUTOMATIC,
            'completionphases' => 4];
        $form->data_postprocessing($unticked);
        $this->assertSame(0, (int)$unticked->completionphases);

        $manual = (object)['completionunlocked' => 1, 'completion' => COMPLETION_TRACKING_MANUAL,
            'completionphasesenabled' => 1, 'completionphases' => 4];
        $form->data_postprocessing($manual);
        $this->assertSame(0, (int)$manual->completionphases);

        $kept = (object)['completionunlocked' => 1, 'completion' => COMPLETION_TRACKING_AUTOMATIC,
            'completionphasesenabled' => 1, 'completionphases' => 4];
        $form->data_postprocessing($kept);
        $this->assertSame(4, (int)$kept->completionphases);

        $locked = (object)['completion' => COMPLETION_TRACKING_MANUAL, 'completionphases' => 4];
        $form->data_postprocessing($locked);
        $this->assertSame(4, (int)$locked->completionphases);
    }

    /**
     * The whole save: once the box is unticked, the rule really goes to 0 in the database.
     *
     * @return void
     */
    public function test_saving_with_the_rule_unticked_clears_it(): void {
        global $DB;
        [$form, $instance] = $this->build_form(['completion' => COMPLETION_TRACKING_AUTOMATIC, 'completionphases' => 3]);
        $this->assertSame(3, (int)$DB->get_field('playerpile', 'completionphases', ['id' => $instance->id]));

        // What the form hands back after the teacher unticked the rule: the count falls back to the stored 3.
        $data = $DB->get_record('playerpile', ['id' => $instance->id], '*', MUST_EXIST);
        $data->instance = $instance->id;
        $data->completionunlocked = 1;
        $data->completion = COMPLETION_TRACKING_AUTOMATIC;
        $form->data_postprocessing($data);
        playerpile_update_instance($data);

        $this->assertSame(0, (int)$DB->get_field('playerpile', 'completionphases', ['id' => $instance->id]));
    }

    /**
     * Editing an activity ticks the rule's box when it already has a value.
     *
     * @return void
     */
    public function test_preprocessing_ticks_the_rule(): void {
        [$form] = $this->build_form();
        $values = ['completionphases' => 6];
        $form->data_preprocessing($values);
        $this->assertSame(1, $values['completionphasesenabled']);

        $values = ['completionphases' => 0];
        $form->data_preprocessing($values);
        $this->assertArrayNotHasKey('completionphasesenabled', $values);
    }

    /**
     * The PlayerHUD section shows only with the block in the course, lists its enabled items, keeps an item the
     * activity already uses after it was disabled, and asks for a quantity of at least 1 for each item set.
     *
     * @return void
     */
    public function test_playerhud_section(): void {
        $fields = ['hud_win_grant_item', 'hud_win_grant_qty', 'hud_retry_cost_item', 'hud_retry_cost_qty', 'hud_hint_item',
            'hud_hint_qty', 'hud_help_item', 'hud_help_qty'];
        $this->assertFalse(self::quickform($this->new_form())->elementExists('hudheader'));
        $this->require_playerhud();
        $block = $this->add_playerhud_block($this->course);
        $potion = $this->add_playerhud_item($block, 'Potion');
        $old = $this->add_playerhud_item($block, 'Old', 0, false);

        $mform = self::quickform($this->new_form());
        foreach ($fields as $field) {
            $this->assertTrue($mform->elementExists($field), $field);
        }
        $options = fn(\MoodleQuickForm $form): array => array_map(
            fn(array $o): string => $o['text'],
            $form->getElement('hud_help_item')->_options
        );
        $this->assertSame([get_string('hud_noitem', 'mod_playerpile'), 'Potion'], $options($mform));

        [$form, $instance] = $this->build_form(['hud_help_item' => $old]);
        $this->assertContains(get_string('hud_item_disabled', 'mod_playerpile', 'Old'), $options(self::quickform($form)));

        $base = ['name' => 'Pile', 'startlevel' => 1, 'endlevel' => 1, 'grade' => 100, 'maxattempts' => 0,
            'modulename' => 'playerpile', 'instance' => $instance->id, 'coursemodule' => $instance->cmid,
            'availabilityconditionsjson' => '', 'cmidnumber' => ''];
        $errors = $form->validation(['hud_help_item' => $potion, 'hud_help_qty' => 0, 'hud_hint_item' => 0,
            'hud_hint_qty' => 0] + $base, []);
        $this->assertArrayHasKey('hud_help_qty', $errors);
        $this->assertArrayNotHasKey('hud_hint_qty', $errors);
    }
}
