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
 * Information cards opened by book trios.
 *
 * @package    mod_playerpile
 * @copyright  2026 Jean Lúcio
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace mod_playerpile\local;

/**
 * The activity's information cards: short subject notes a book trio opens (SCOPE section 4.4).
 *
 * Cards are optional: with none, phases are dealt without book tiles. A card can be meant for a level and a phase, with
 * the same rule as the questions. In an attempt a card is drawn only when the replayed log has a book trio not served
 * yet, never repeated while another fits, and every opening is recorded for the teacher's report and the student's
 * shelf in the Lobby. Images in the content live in the card file area of the module context, item id = card id.
 */
class card_repository {
    /** @var string File area of the card content. */
    public const FILEAREA = 'card';

    /** @var int Longest content, in characters of plain text: a long panel on a phone breaks the game's pace. */
    public const MAX_LENGTH = 1000;

    /**
     * Whether the activity has at least one card.
     *
     * @param int $playerpileid Activity instance.
     * @return bool
     */
    public static function has_cards(int $playerpileid): bool {
        global $DB;
        return $DB->record_exists('playerpile_cards', ['playerpileid' => $playerpileid]);
    }

    /**
     * Every card of the activity, in their order.
     *
     * @param int $playerpileid Activity instance.
     * @return \stdClass[]
     */
    public static function get_cards(int $playerpileid): array {
        global $DB;
        return $DB->get_records('playerpile_cards', ['playerpileid' => $playerpileid], 'sortorder ASC, id ASC');
    }

    /**
     * One card, only when it belongs to the activity.
     *
     * @param int $playerpileid Activity instance.
     * @param int $cardid Card.
     * @return \stdClass|null
     */
    public static function get_card(int $playerpileid, int $cardid): ?\stdClass {
        global $DB;
        return $DB->get_record('playerpile_cards', ['id' => $cardid, 'playerpileid' => $playerpileid]) ?: null;
    }

    /**
     * Editor options for the card content.
     *
     * @param \context $context Module context.
     * @return array
     */
    public static function editor_options(\context $context): array {
        return ['maxfiles' => 3, 'maxbytes' => 0, 'context' => $context, 'subdirs' => false, 'noclean' => false,
            'trusttext' => false, 'accepted_types' => ['web_image']];
    }

    /**
     * Creates or updates a card from the form data, with its editor files.
     *
     * @param int $playerpileid Activity instance.
     * @param \stdClass $data Form data: id (0 for a new card), title, content_editor, cardlevel, cardphase.
     * @param \context $context Module context.
     * @param int $userid Who saves it (recorded on a new card).
     * @return int The card id.
     */
    public static function save(int $playerpileid, \stdClass $data, \context $context, int $userid): int {
        global $DB;
        $now = time();
        $card = (object)[
            'playerpileid' => $playerpileid,
            'title' => $data->title,
            'cardlevel' => (int)$data->cardlevel,
            'cardphase' => (int)$data->cardphase,
            'timemodified' => $now,
        ];
        if (!empty($data->id) && self::get_card($playerpileid, (int)$data->id)) {
            $card->id = (int)$data->id;
        } else {
            $card->content = '';
            $card->contentformat = FORMAT_HTML;
            $card->sortorder = (int)$DB->get_field(
                'playerpile_cards',
                'COALESCE(MAX(sortorder), 0) + 1',
                ['playerpileid' => $playerpileid]
            );
            $card->addedby = $userid;
            $card->timecreated = $now;
            $card->id = $DB->insert_record('playerpile_cards', $card);
        }
        $editor = file_postupdate_standard_editor(
            (object)['id' => $card->id, 'content_editor' => $data->content_editor],
            'content',
            self::editor_options($context),
            $context,
            'mod_playerpile',
            self::FILEAREA,
            $card->id
        );
        $card->content = $editor->content;
        $card->contentformat = $editor->contentformat;
        $DB->update_record('playerpile_cards', $card);
        return (int)$card->id;
    }

    /**
     * Adds a card the teacher kept from an AI batch: plain text turned into paragraphs, no files.
     *
     * @param int $playerpileid Activity instance.
     * @param array $card ['title' => string, 'text' => string], as ai_card_generator::validate_card() returns it.
     * @param int $level Level it is meant for, 0 for any.
     * @param int $phase Phase it is meant for, 0 for any.
     * @param int $userid Who adds it.
     * @return int The card id.
     */
    public static function add_generated(int $playerpileid, array $card, int $level, int $phase, int $userid): int {
        global $DB;
        $now = time();
        return (int)$DB->insert_record('playerpile_cards', (object)[
            'playerpileid' => $playerpileid,
            'title' => $card['title'],
            'content' => ai_card_generator::to_html($card['text']),
            'contentformat' => FORMAT_HTML,
            'cardlevel' => max(0, min(layout_repository::LEVELS, $level)),
            'cardphase' => max(0, min(layout_repository::PHASES, $phase)),
            'sortorder' => (int)$DB->get_field(
                'playerpile_cards',
                'COALESCE(MAX(sortorder), 0) + 1',
                ['playerpileid' => $playerpileid]
            ),
            'addedby' => $userid,
            'timecreated' => $now,
            'timemodified' => $now,
        ]);
    }

    /**
     * Deletes a card, its files and the record of where it was opened.
     *
     * @param int $playerpileid Activity instance.
     * @param int $cardid Card.
     * @param \context $context Module context.
     * @return void
     */
    public static function delete(int $playerpileid, int $cardid, \context $context): void {
        global $DB;
        if (!self::get_card($playerpileid, $cardid)) {
            return;
        }
        $DB->delete_records('playerpile_attempt_cards', ['cardid' => $cardid]);
        $DB->delete_records('playerpile_cards', ['id' => $cardid]);
        get_file_storage()->delete_area_files($context->id, 'mod_playerpile', self::FILEAREA, $cardid);
    }

    /**
     * A card ready to show: plain title (the template escapes it) and formatted content with its images.
     *
     * @param \stdClass $card The card.
     * @param \context $context Module context.
     * @return array ['id' => int, 'title' => string, 'content' => formatted HTML]
     */
    public static function export(\stdClass $card, \context $context): array {
        $content = file_rewrite_pluginfile_urls(
            $card->content,
            'pluginfile.php',
            $context->id,
            'mod_playerpile',
            self::FILEAREA,
            $card->id
        );
        $title = format_string($card->title, true, ['context' => $context]);
        return [
            'id' => (int)$card->id,
            'title' => html_entity_decode(strip_tags($title), ENT_QUOTES | ENT_HTML5, 'UTF-8'),
            'content' => format_text($content, $card->contentformat, ['context' => $context]),
        ];
    }

    /**
     * Opens the card of a book trio formed and not served yet, after taking in the events the client sent.
     *
     * @param \stdClass $playerpile Activity instance.
     * @param \context $context Module context.
     * @param int $userid Student.
     * @param int $attemptid Attempt.
     * @param int $offset Index of the first event sent.
     * @param array $events New events.
     * @return array The card, as export() gives it.
     * @throws \moodle_exception When no book trio is waiting or the activity has no card.
     */
    public static function open(
        \stdClass $playerpile,
        \context $context,
        int $userid,
        int $attemptid,
        int $offset,
        array $events
    ): array {
        return attempt_manager::locked($playerpile, $userid, function () use (
            $playerpile,
            $context,
            $userid,
            $attemptid,
            $offset,
            $events
): array {
            global $DB;
            $attempt = attempt_manager::own_attempt($playerpile, $userid, $attemptid);
            [$log, $result] = attempt_manager::merge_and_replay($attempt, $offset, $events);
            $DB->update_record('playerpile_attempts', (object)[
                'id' => $attempt->id,
                'eventlog' => event_log::encode($log),
                'eventoffset' => count($log),
                'timemodified' => time(),
            ]);
            if ($result['pendingbooks'] < 1) {
                throw new \moodle_exception('cardnotdue', 'mod_playerpile');
            }
            $card = self::pick($playerpile, $attempt);
            if (!$card) {
                throw new \moodle_exception('nocards', 'mod_playerpile');
            }
            $now = time();
            $DB->insert_record('playerpile_attempt_cards', (object)[
                'attemptid' => $attempt->id,
                'cardid' => $card->id,
                'eventoffset' => count($log),
                'timeviewed' => $now,
                'timecreated' => $now,
                'timemodified' => $now,
            ]);
            return self::export($card, $context);
        });
    }

    /**
     * The cards a student already opened in the activity, for the shelf in the Lobby: each once, most recent first,
     * only those that still exist.
     *
     * @param int $playerpileid Activity instance.
     * @param int $userid Student.
     * @return \stdClass[]
     */
    public static function shelf(int $playerpileid, int $userid): array {
        global $DB;
        return $DB->get_records_sql(
            "SELECT c.*, v.lastviewed
               FROM {playerpile_cards} c
               JOIN (SELECT ac.cardid, MAX(ac.timeviewed) AS lastviewed
                       FROM {playerpile_attempt_cards} ac
                       JOIN {playerpile_attempts} a ON a.id = ac.attemptid
                      WHERE a.playerpileid = :ppid2 AND a.userid = :userid
                   GROUP BY ac.cardid) v ON v.cardid = c.id
              WHERE c.playerpileid = :ppid
           ORDER BY v.lastviewed DESC, c.id DESC",
            ['ppid' => $playerpileid, 'ppid2' => $playerpileid, 'userid' => $userid]
        );
    }

    /**
     * The card to open: one meant for the attempt's level and phase (or any) not opened yet in this attempt; when all
     * were opened, the one opened longest ago.
     *
     * @param \stdClass $playerpile Activity instance.
     * @param \stdClass $attempt The attempt.
     * @return \stdClass|null
     */
    private static function pick(\stdClass $playerpile, \stdClass $attempt): ?\stdClass {
        global $DB;
        $cards = $DB->get_records_select(
            'playerpile_cards',
            'playerpileid = :ppid AND (cardlevel = 0 OR cardlevel = :level) AND (cardphase = 0 OR cardphase = :phase)',
            ['ppid' => $playerpile->id, 'level' => $attempt->attemptlevel, 'phase' => $attempt->attemptphase],
            'sortorder ASC, id ASC'
        );
        if (!$cards) {
            $cards = self::get_cards((int)$playerpile->id);
        }
        if (!$cards) {
            return null;
        }
        $opened = array_map('intval', $DB->get_fieldset_select(
            'playerpile_attempt_cards',
            'cardid',
            'attemptid = :attemptid ORDER BY id ASC',
            ['attemptid' => $attempt->id]
        ));
        $fresh = array_values(array_filter($cards, fn(\stdClass $c): bool => !in_array((int)$c->id, $opened, true)));
        if ($fresh) {
            return $fresh[random_int(0, count($fresh) - 1)];
        }
        foreach (array_unique($opened) as $id) {
            if (isset($cards[$id])) {
                return $cards[$id];
            }
        }
        return reset($cards);
    }
}
