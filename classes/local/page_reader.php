<?php
// This file is part of Moodle - http://moodle.org/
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
// along with Moodle.  If not, see <http://www.gnu.org/licenses/>.

declare(strict_types=1);

namespace local_readassist\local;

use cm_info;
use context_module;
use moodle_page;
use moodle_url;

/**
 * Readers for particular pages: quiz questions one at a time, and Book chapters that lead on to the next chapter.
 *
 * @package    local_readassist
 * @author     Fliega
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class page_reader {
    /** @var string[] Quiz pages that show questions. */
    public const QUIZ_PAGES = ['mod-quiz-attempt', 'mod-quiz-review'];

    /** @var string Book chapter page. */
    public const BOOK_PAGE = 'mod-book-view';

    /**
     * Returns the reader for a page, for the toolbar configuration.
     *
     * @param moodle_page $page Page being rendered.
     * @return array Empty for ordinary pages; otherwise type and the details of that reader.
     */
    public static function for_page(moodle_page $page): array {
        if (in_array($page->pagetype, self::QUIZ_PAGES, true)) {
            return ['type' => 'quiz'];
        }
        if ($page->pagetype === self::BOOK_PAGE && $page->cm instanceof cm_info && $page->cm->modname === 'book') {
            $chapterid = (int)$page->url->get_param('chapterid');
            return $chapterid > 0 ? self::book($page->cm, $chapterid) : [];
        }
        return [];
    }

    /**
     * Returns the chapter reader of a book: the chapter content and the next chapter the user can see.
     *
     * @param cm_info $cm Book activity.
     * @param int $chapterid Chapter shown.
     * @return array With type, root, chapterid, next (address or ''), nextid and nexttitle.
     */
    public static function book(cm_info $cm, int $chapterid): array {
        global $CFG, $DB;
        require_once($CFG->dirroot . '/mod/book/locallib.php');

        $book = $DB->get_record('book', ['id' => $cm->instance], '*', MUST_EXIST);
        $context = context_module::instance((int)$cm->id);
        $chapters = book_preload_chapters($book);
        $viewhidden = has_capability('mod/book:viewhiddenchapters', $context);

        $next = null;
        $passed = false;
        foreach ($chapters as $chapter) {
            if ($passed && (!$chapter->hidden || $viewhidden)) {
                $next = $chapter;
                break;
            }
            $passed = $passed || (int)$chapter->id === $chapterid;
        }

        $reader = [
            'type' => 'book',
            'root' => '#mod_book-chapter',
            'chapterid' => $chapterid,
            'next' => '',
            'nextid' => 0,
            'nexttitle' => '',
        ];
        if ($passed && $next !== null) {
            $reader['next'] = (new moodle_url('/mod/book/view.php', ['id' => $cm->id, 'chapterid' => $next->id]))
                ->out(false);
            $reader['nextid'] = (int)$next->id;
            // The title is shown as text by the toolbar, so the escaping of the book is undone.
            $reader['nexttitle'] = html_entity_decode(
                book_get_chapter_title((int)$next->id, $chapters, $book, $context),
                ENT_QUOTES | ENT_HTML5,
                'UTF-8'
            );
        }
        return $reader;
    }
}
