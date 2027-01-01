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

namespace local_readassist\external;

use advanced_testcase;
use context_course;
use context_module;
use context_system;
use core_external\external_api;
use local_readassist\local\pronunciation;
use local_readassist\policy\resolver;
use stdClass;

#[\PHPUnit\Framework\Attributes\CoversClass(\local_readassist\external\get_reading_config::class)]
/**
 * Tests for the reading configuration web service of the app.
 *
 * @package    local_readassist
 * @author     Fliega
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \local_readassist\external\get_reading_config
 */
final class get_reading_config_test extends advanced_testcase {
    /** @var stdClass Course. */
    private stdClass $course;

    /** @var stdClass Quiz in the course. */
    private stdClass $quiz;

    /** @var stdClass Student of the course. */
    private stdClass $student;

    /**
     * Creates a course with a quiz, a student and a course pronunciation rule.
     *
     * @return void
     */
    protected function setUp(): void {
        parent::setUp();
        $this->resetAfterTest();
        $generator = $this->getDataGenerator();
        $this->course = $generator->create_course(['lang' => '']);
        $this->quiz = $generator->create_module('quiz', ['course' => $this->course->id]);
        $this->student = $generator->create_and_enrol($this->course, 'student');
        pronunciation::save_rule((int)context_course::instance($this->course->id)->id, (object)[
            'term' => 'ATP', 'replacement' => 'A T P <short>', 'lang' => '*', 'isregex' => 0,
        ]);
    }

    /**
     * Calls the service as the app does.
     *
     * @param int $courseid Course id.
     * @param int $cmid Course module id.
     * @return array
     */
    private function call(int $courseid, int $cmid = 0): array {
        $result = get_reading_config::execute($courseid, $cmid);
        return external_api::clean_returnvalue(get_reading_config::execute_returns(), $result);
    }

    /**
     * A course in Full Study gets every tool, the course rules and the address of the course.
     *
     * @return void
     */
    public function test_course_in_full_study(): void {
        $this->setUser($this->student);
        $config = $this->call((int)$this->course->id);

        $this->assertTrue($config['enabled']);
        $this->assertSame(resolver::MODE_FULL, $config['mode']);
        $this->assertSame((int)context_course::instance($this->course->id)->id, $config['contextid']);
        $this->assertSame((int)$this->course->id, $config['courseid']);
        $this->assertSame('en', $config['lang']);
        $this->assertStringEndsWith('/course/view.php?id=' . $this->course->id, $config['weburl']);
        $this->assertTrue($config['features']['tts']);
        $this->assertTrue($config['features']['tldr']);
        $this->assertFalse($config['features']['dictionary'], 'No dictionary pack is installed.');
        $this->assertSame(['ATP'], array_column($config['rules'], 'term'));
        $this->assertSame(['A T P <short>'], array_column($config['rules'], 'replacement'));
    }

    /**
     * An Exam-Safe quiz gets speech and reading aids only.
     *
     * @return void
     */
    public function test_exam_safe_quiz(): void {
        resolver::save_rule(context_module::instance($this->quiz->cmid), resolver::MODE_EXAM_SAFE);
        $this->setUser($this->student);
        $config = $this->call((int)$this->course->id, (int)$this->quiz->cmid);

        $this->assertTrue($config['enabled']);
        $this->assertSame(resolver::MODE_EXAM_SAFE, $config['mode']);
        $this->assertSame((int)context_module::instance($this->quiz->cmid)->id, $config['contextid']);
        $this->assertStringEndsWith('/mod/quiz/view.php?id=' . $this->quiz->cmid, $config['weburl']);
        $this->assertTrue($config['features']['tts']);
        $this->assertTrue($config['features']['readingaids']);
        $this->assertFalse($config['features']['study']);
        $this->assertFalse($config['features']['tldr']);
        $this->assertFalse($config['features']['exports']);
    }

    /**
     * No-Go, and users without the use capability, get nothing at all.
     *
     * @return void
     */
    public function test_no_go_and_no_capability(): void {
        global $DB;
        resolver::save_rule(context_module::instance($this->quiz->cmid), resolver::MODE_BLOCKED);
        $this->setUser($this->student);
        $config = $this->call((int)$this->course->id, (int)$this->quiz->cmid);
        $this->assertFalse($config['enabled']);
        $this->assertSame(resolver::MODE_BLOCKED, $config['mode']);
        $this->assertSame([], $config['rules']);
        $this->assertNotContains(true, $config['features']);

        $roleid = (int)$DB->get_field('role', 'id', ['shortname' => 'student']);
        assign_capability('local/readassist:use', CAP_PROHIBIT, $roleid, context_system::instance()->id, true);
        $config = $this->call((int)$this->course->id);
        $this->assertFalse($config['enabled']);
        $this->assertSame([], $config['rules']);
    }

    /**
     * Without a course the front page context is used, and courses the user cannot enter are refused.
     *
     * @return void
     */
    public function test_front_page_and_access(): void {
        $this->setUser($this->student);
        $config = $this->call(0);
        $this->assertSame((int)context_course::instance(SITEID)->id, $config['contextid']);
        $this->assertSame((int)SITEID, $config['courseid']);

        $other = $this->getDataGenerator()->create_course();
        $this->expectException(\require_login_exception::class);
        $this->call((int)$other->id);
    }
}
