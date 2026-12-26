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

namespace local_readassist;

use advanced_testcase;
use context_course;
use context_coursecat;
use context_module;
use context_system;
use core_course_category;
use local_readassist\local\pronunciation;
use local_readassist\local\usage_stats;
use local_readassist\policy\resolver;

#[\PHPUnit\Framework\Attributes\CoversClass(observer::class)]
/**
 * Tests that deleting categories, courses and activities removes their rules.
 *
 * @package    local_readassist
 * @author     Fliega
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \local_readassist\observer
 */
final class observer_test extends advanced_testcase {
    /**
     * Adds a pronunciation rule to a context.
     *
     * @param int $contextid Context id.
     * @return void
     */
    private function add_pron_rule(int $contextid): void {
        pronunciation::save_rule($contextid, (object)['term' => 'CS101', 'replacement' => 'C S one oh one', 'lang' => '*']);
    }

    /**
     * Deleting a course removes its policy, its activity policies, its pronunciation rules and its counters.
     *
     * @return void
     */
    public function test_course_deleted(): void {
        global $DB;
        $this->resetAfterTest();
        $this->setAdminUser();

        $course = $this->getDataGenerator()->create_course();
        $other = $this->getDataGenerator()->create_course();
        $quiz = $this->getDataGenerator()->create_module('quiz', ['course' => $course->id]);
        $coursecontext = context_course::instance($course->id);
        resolver::save_rule($coursecontext, resolver::MODE_EXAM_SAFE);
        resolver::save_rule(context_module::instance($quiz->cmid), resolver::MODE_BLOCKED);
        resolver::save_rule(context_course::instance($other->id), resolver::MODE_BLOCKED);
        $this->add_pron_rule((int)$coursecontext->id);
        $this->add_pron_rule((int)context_system::instance()->id);
        usage_stats::record((int)$course->id, 'tts');
        usage_stats::record((int)$other->id, 'tts');

        delete_course($course, false);

        $this->assertSame(1, $DB->count_records(resolver::TABLE));
        $this->assertNotNull(resolver::get_rule(context_course::instance($other->id)));
        $this->assertSame(1, $DB->count_records(pronunciation::TABLE));
        $this->assertSame(1, $DB->count_records(usage_stats::TABLE, ['courseid' => $other->id]));
        $this->assertSame(0, $DB->count_records(usage_stats::TABLE, ['courseid' => $course->id]));
    }

    /**
     * Deleting an activity removes its policy.
     *
     * @return void
     */
    public function test_module_deleted(): void {
        global $DB;
        $this->resetAfterTest();
        $this->setAdminUser();

        $course = $this->getDataGenerator()->create_course();
        $quiz = $this->getDataGenerator()->create_module('quiz', ['course' => $course->id]);
        resolver::save_rule(context_module::instance($quiz->cmid), resolver::MODE_EXAM_SAFE);

        // The function course_delete_module() is deprecated since Moodle 5.2.
        $actions = \core_courseformat\formatactions::cm($course);
        if (method_exists($actions, 'delete')) {
            $actions->delete((int)$quiz->cmid);
        } else {
            course_delete_module($quiz->cmid);
        }
        $this->assertSame(0, $DB->count_records(resolver::TABLE));
    }

    /**
     * Deleting a category with its content removes the rules of everything in it.
     *
     * @return void
     */
    public function test_category_deleted(): void {
        global $DB;
        $this->resetAfterTest();
        $this->setAdminUser();

        $category = $this->getDataGenerator()->create_category();
        $course = $this->getDataGenerator()->create_course(['category' => $category->id]);
        resolver::save_rule(context_coursecat::instance($category->id), resolver::MODE_EXAM_SAFE);
        resolver::save_rule(context_course::instance($course->id), resolver::MODE_BLOCKED);

        core_course_category::get($category->id)->delete_full(false);
        $this->assertSame(0, $DB->count_records(resolver::TABLE));
    }
}
