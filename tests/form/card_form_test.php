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

namespace mod_playerpile\form;

/**
 * Tests for the information form: its fields and the length and emptiness of the content.
 *
 * @package    mod_playerpile
 * @category   test
 * @copyright  2026 Jean Lúcio
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \mod_playerpile\form\card_form
 */
final class card_form_test extends \advanced_testcase {
    /**
     * The form of an activity with levels 2 to 4.
     *
     * @return card_form
     */
    private function form(): card_form {
        $this->resetAfterTest();
        $this->setAdminUser();
        $course = $this->getDataGenerator()->create_course();
        $instance = $this->getDataGenerator()->create_module('playerpile', ['course' => $course->id]);
        return new card_form(null, ['context' => \context_module::instance($instance->cmid), 'levelrange' => [2, 4]]);
    }

    /**
     * The level list offers the activity's range, and the hidden id is not called id (the page's own parameter).
     *
     * @return void
     */
    public function test_fields(): void {
        $mform = (new \ReflectionProperty(\moodleform::class, '_form'))->getValue($this->form());
        $this->assertTrue($mform->elementExists('cardid'));
        $this->assertFalse($mform->elementExists('id'));
        $levels = array_column($mform->getElement('cardlevel')->_options, 'attr');
        $this->assertSame(['0', '2', '3', '4'], array_map(fn(array $a): string => (string)$a['value'], $levels));
    }

    /**
     * The content is required (an image alone is enough) and limited to the card's length in text.
     *
     * @return void
     */
    public function test_validation(): void {
        $form = $this->form();
        $data = fn(string $text): array => ['title' => 'Light', 'content_editor' => ['text' => $text, 'format' => FORMAT_HTML]];

        $this->assertSame([], $form->validation($data('<p>Plants turn light into sugar.</p>'), []));
        $this->assertSame([], $form->validation($data('<p><img src="a.png" alt=""></p>'), []));
        $this->assertArrayHasKey('content_editor', $form->validation($data('<p>&nbsp; </p>'), []));
        $long = str_repeat('a', \mod_playerpile\local\card_repository::MAX_LENGTH + 1);
        $this->assertSame(
            get_string('cardtoolong', 'mod_playerpile', \mod_playerpile\local\card_repository::MAX_LENGTH),
            $form->validation($data("<p>{$long}</p>"), [])['content_editor']
        );
    }
}
