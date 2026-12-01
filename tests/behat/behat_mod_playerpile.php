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
 * Behat steps for mod_playerpile.
 *
 * @package    mod_playerpile
 * @category   test
 * @copyright  2026 Jean Lúcio
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

// NOTE: no MOODLE_INTERNAL test here, this file may be required by behat before including /config.php.
require_once(__DIR__ . '/../../../../lib/behat/behat_base.php');

/**
 * Steps that play a PlayerPile phase in the browser.
 *
 * The board is dealt from a seed on the server, so the step reads the attempt the student has in progress and taps
 * its tiles in the deal's own winning order, answering the question dialogs and closing the information dialogs that
 * open on the way, as a student would.
 */
class behat_mod_playerpile extends behat_base {
    /** @var int Seconds an animation or a server answer may take under a slow test browser. */
    private const TIMEOUT = 30;

    /**
     * Waits until the PlayerPile board is drawn and ready for the first tap.
     *
     * @Given /^I wait until the PlayerPile board is ready$/
     * @return void
     */
    public function i_wait_until_the_playerpile_board_is_ready(): void {
        $this->spin(
            fn(behat_mod_playerpile $context): bool => $context->getSession()->getPage()->find('css', '[data-tile]') !== null,
            $this,
            self::TIMEOUT
        );
    }

    /**
     * Taps the tiles of the phase in progress in the PlayerPile activity in its winning order, answering every question
     * with the given answer and closing every information card.
     *
     * @Given /^I play the PlayerPile phase of "([^"]*)" to the end answering "([^"]*)"$/
     * @param string $name Activity name.
     * @param string $answer Text of the answer to choose in every question.
     * @return void
     */
    public function i_play_the_playerpile_phase_to_the_end(string $name, string $answer): void {
        foreach ($this->winning_order($name) as $tile) {
            $selector = "[data-tile=\"{$tile}\"]";
            $node = $this->getSession()->getPage()->find('css', $selector);
            if ($node === null || !$node->isVisible()) {
                continue;
            }
            $this->execute('behat_general::i_click_on', [$selector, 'css_element']);
            // The tile flies to the tray and leaves the board before the next tap is taken.
            $this->spin(function (behat_mod_playerpile $context) use ($selector): bool {
                $node = $context->getSession()->getPage()->find('css', $selector);
                return $node === null || !$node->isVisible();
            }, $this, self::TIMEOUT);
            $this->serve_dialogs($answer);
        }
    }

    /**
     * Answers the question dialogs and closes the information dialogs a trio opened, until none is left.
     *
     * @param string $answer Text of the answer to choose.
     * @return void
     */
    private function serve_dialogs(string $answer): void {
        // A trio opens its dialog after its animation and a server call: give it a moment to show up.
        $this->getSession()->wait(800);
        while (true) {
            $page = $this->getSession()->getPage();
            $card = $page->find('css', '.modal.show [data-action="pl-card-close"]');
            if ($card !== null && $card->isVisible()) {
                $this->execute('behat_general::i_click_on', ['.modal.show [data-action="pl-card-close"]', 'css_element']);
                $this->execute('behat_general::wait_until_the_page_is_ready');
                $this->getSession()->wait(800);
                continue;
            }
            $option = $page->find('css', '.modal.show .pl-question-option');
            if ($option === null || !$option->isVisible()) {
                return;
            }
            $this->execute('behat_general::i_click_on_in_the', [$answer, 'button', '.modal.show', 'css_element']);
            $continue = '.modal.show [data-region="pl-question-continue"] button';
            $this->spin(function (behat_mod_playerpile $context) use ($continue): bool {
                $node = $context->getSession()->getPage()->find('css', $continue);
                return $node !== null && $node->isVisible();
            }, $this, self::TIMEOUT);
            $this->execute('behat_general::i_click_on', [$continue, 'css_element']);
            $this->getSession()->wait(800);
        }
    }

    /**
     * The winning order of the attempt in progress in an activity: the deal's own solution.
     *
     * @param string $name Activity name.
     * @return int[] Tile indexes.
     */
    private function winning_order(string $name): array {
        global $DB;
        $cm = $this->get_cm_by_activity_name('playerpile', $name);
        $attempts = $DB->get_records(
            'playerpile_attempts',
            ['playerpileid' => $cm->instance, 'status' => 'inprogress'],
            'id DESC',
            '*',
            0,
            1
        );
        if (!$attempts) {
            throw new \Behat\Mink\Exception\ExpectationException(
                "No PlayerPile attempt in progress in {$name}",
                $this->getSession()
            );
        }
        $attempt = reset($attempts);
        $phase = \mod_playerpile\local\layout_repository::get_phase((int)$attempt->attemptlevel, (int)$attempt->attemptphase);
        return \mod_playerpile\local\deal_generator::generate(
            $phase['tiles'],
            $phase['types'],
            $phase['gen'],
            \mod_playerpile\local\prng::create((int)$attempt->seed),
            ['questions' => (int)$attempt->questiontrios, 'books' => (int)$attempt->booktrios]
        )['order'];
    }
}
