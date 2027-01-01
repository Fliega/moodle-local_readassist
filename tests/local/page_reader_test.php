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

use advanced_testcase;
use context_module;
use moodle_page;
use moodle_url;
use stdClass;

#[\PHPUnit\Framework\Attributes\CoversClass(\local_readassist\local\page_reader::class)]
/**
 * Tests for the quiz and Book readers.
 *
 * @package    local_readassist
 * @author     Fliega
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \local_readassist\local\page_reader
 */
final class page_reader_test extends advanced_testcase {
    /**
     * Creates a page of an activity.
     *
     * @param stdClass $course Course.
     * @param int $cmid Course module id.
     * @param string $pagetype Page type.
     * @param array $params URL parameters.
     * @return moodle_page
     */
    private function make_page(stdClass $course, int $cmid, string $pagetype, array $params = []): moodle_page {
        $cm = get_fast_modinfo($course)->get_cm($cmid);
        $page = new moodle_page();
        $page->set_cm($cm, $course);
        $page->set_context(context_module::instance($cmid));
        $page->set_pagetype($pagetype);
        $page->set_url(new moodle_url('/mod/' . $cm->modname . '/view.php', ['id' => $cmid] + $params));
        return $page;
    }

    /**
     * Quiz attempt and review pages get the question reader; other pages get none.
     *
     * @return void
     */
    public function test_quiz_pages(): void {
        $this->resetAfterTest();
        $course = $this->getDataGenerator()->create_course();
        $quiz = $this->getDataGenerator()->create_module('quiz', ['course' => $course->id]);

        $cmid = (int)$quiz->cmid;
        $this->assertSame(['type' => 'quiz'], page_reader::for_page($this->make_page($course, $cmid, 'mod-quiz-attempt')));
        $this->assertSame(['type' => 'quiz'], page_reader::for_page($this->make_page($course, $cmid, 'mod-quiz-review')));
        $this->assertSame([], page_reader::for_page($this->make_page($course, $cmid, 'mod-quiz-view')));
    }

    /**
     * A chapter leads to the next chapter the user can see; the last chapter leads nowhere.
     *
     * @return void
     */
    public function test_book_next_chapter(): void {
        $this->resetAfterTest();
        $generator = $this->getDataGenerator();
        $course = $generator->create_course();
        $book = $generator->create_module('book', ['course' => $course->id]);
        $bookgenerator = $generator->get_plugin_generator('mod_book');
        $first = $bookgenerator->create_chapter(['bookid' => $book->id, 'pagenum' => 1, 'title' => 'Cells']);
        $hidden = $bookgenerator->create_chapter(['bookid' => $book->id, 'pagenum' => 2, 'title' => 'Draft', 'hidden' => 1]);
        $last = $bookgenerator->create_chapter(['bookid' => $book->id, 'pagenum' => 3, 'title' => 'Membranes & walls']);
        $student = $generator->create_and_enrol($course, 'student');
        $teacher = $generator->create_and_enrol($course, 'editingteacher');

        $this->setUser($student);
        $reader = page_reader::for_page($this->make_page($course, (int)$book->cmid, 'mod-book-view', ['chapterid' => $first->id]));
        $this->assertSame('book', $reader['type']);
        $this->assertSame('#mod_book-chapter', $reader['root']);
        $this->assertSame((int)$first->id, $reader['chapterid']);
        $this->assertSame((int)$last->id, $reader['nextid']);
        $this->assertStringContainsString('Membranes & walls', $reader['nexttitle']);
        $this->assertStringEndsWith('chapterid=' . $last->id, $reader['next']);

        $reader = page_reader::for_page($this->make_page($course, (int)$book->cmid, 'mod-book-view', ['chapterid' => $last->id]));
        $this->assertSame('', $reader['next']);
        $this->assertSame(0, $reader['nextid']);

        $this->setUser($teacher);
        $reader = page_reader::for_page($this->make_page($course, (int)$book->cmid, 'mod-book-view', ['chapterid' => $first->id]));
        $this->assertSame((int)$hidden->id, $reader['nextid']);

        // The book start page without a chapter id gets no reader.
        $this->assertSame([], page_reader::for_page($this->make_page($course, (int)$book->cmid, 'mod-book-view')));
    }
}
