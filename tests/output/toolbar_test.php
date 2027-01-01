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

namespace local_readassist\output;

use advanced_testcase;
use context;
use context_block;
use context_course;
use context_coursecat;
use context_module;
use context_system;
use context_user;
use core\hook\output\before_footer_html_generation;
use local_readassist\local\pronunciation;
use local_readassist\policy\resolver;
use moodle_page;
use moodle_url;
use stdClass;

#[\PHPUnit\Framework\Attributes\CoversClass(toolbar::class)]
/**
 * Tests for the reading toolbar.
 *
 * @package    local_readassist
 * @author     Fliega
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \local_readassist\output\toolbar
 */
final class toolbar_test extends advanced_testcase {
    /** @var stdClass Category. */
    private stdClass $category;

    /** @var stdClass Course in the category. */
    private stdClass $course;

    /** @var stdClass Page activity in the course. */
    private stdClass $page;

    /** @var stdClass Student of the course. */
    private stdClass $student;

    /** @var stdClass Editing teacher of the course. */
    private stdClass $teacher;

    /**
     * Creates a category, a course with a page activity, a student and a teacher.
     *
     * @return void
     */
    protected function setUp(): void {
        parent::setUp();
        $this->resetAfterTest();
        $generator = $this->getDataGenerator();
        $this->category = $generator->create_category()->get_db_record();
        $this->course = $generator->create_course(['category' => $this->category->id, 'fullname' => 'Biology 204']);
        $this->page = $generator->create_module('page', ['course' => $this->course->id, 'name' => 'Cell membranes']);
        $this->student = $generator->create_and_enrol($this->course, 'student');
        $this->teacher = $generator->create_and_enrol($this->course, 'editingteacher');
    }

    /**
     * Creates a page in a context.
     *
     * @param context $context Page context.
     * @param string $layout Page layout.
     * @return moodle_page
     */
    private function make_page(context $context, string $layout = 'incourse'): moodle_page {
        $page = new moodle_page();
        $page->set_context($context);
        $page->set_pagelayout($layout);
        $page->set_url(new moodle_url('/'));
        return $page;
    }

    /**
     * Students get the toolbar with the policy, rules and strings, but no governance drawer.
     *
     * @return void
     */
    public function test_student_gets_toolbar_without_governance(): void {
        $coursecontext = context_course::instance($this->course->id);
        pronunciation::save_rule((int)context_system::instance()->id, (object)[
            'term' => 'ATP', 'replacement' => 'A T P', 'lang' => '*', 'isregex' => 0,
        ]);
        pronunciation::save_rule((int)$coursecontext->id, (object)[
            'term' => 'BIO204', 'replacement' => 'Biology two oh four', 'lang' => 'en', 'isregex' => 0,
        ]);
        $this->setUser($this->student);

        $toolbar = toolbar::for_page($this->make_page(context_module::instance($this->page->cmid)));
        $this->assertInstanceOf(toolbar::class, $toolbar);

        $config = $toolbar->get_config();
        $this->assertTrue($config['policy']['enabled']);
        $this->assertSame(resolver::MODE_FULL, $config['policy']['mode']);
        $this->assertNull($config['target']);
        $this->assertTrue($config['loggedin']);
        $this->assertFalse($config['onlinevoices']);
        $this->assertSame(['ATP', 'BIO204'], array_column($config['rules'], 'term'));
        foreach ($config['strings'] as $name => $string) {
            $this->assertNotSame('', $string, $name);
            $this->assertStringNotContainsString('[[', $string, $name);
        }
        $this->assertArrayHasKey('mode' . resolver::MODE_EXAM_SAFE, $config['strings']);
        $this->assertTrue($config['policy']['features']['study']);
        $this->assertTrue($config['policy']['features']['readingaids']);
        $this->assertSame($this->course->shortname, $config['coursename']);
        $this->assertStringEndsWith('/local/readassist/fonts', $config['fontsurl']);
        $this->assertSame(toolbar::user_key(), $config['userkey']);
    }

    /**
     * Quiz pages hand the question reader to the toolbar; ordinary pages and No-Go pages hand none.
     *
     * @return void
     */
    public function test_page_reader_config(): void {
        $quiz = $this->getDataGenerator()->create_module('quiz', ['course' => $this->course->id]);
        $this->setUser($this->student);

        $page = $this->make_page(context_module::instance($quiz->cmid));
        $page->set_pagetype('mod-quiz-attempt');
        $this->assertSame(['type' => 'quiz'], toolbar::for_page($page)->get_config()['reader']);

        $this->assertNull(toolbar::for_page($this->make_page(context_module::instance($this->page->cmid)))->get_config()['reader']);

        $this->setUser($this->teacher);
        resolver::save_rule(context_module::instance($quiz->cmid), resolver::MODE_BLOCKED);
        $page = $this->make_page(context_module::instance($quiz->cmid));
        $page->set_pagetype('mod-quiz-attempt');
        $this->assertNull(toolbar::for_page($page)->get_config()['reader']);
    }

    /**
     * The flashcard store key is the same for one user, differs between users, and does not contain the user id.
     *
     * @return void
     */
    public function test_user_key(): void {
        $this->setUser(null);
        $this->assertSame('guest', toolbar::user_key());
        $this->setGuestUser();
        $this->assertSame('guest', toolbar::user_key());

        $this->setUser($this->student);
        $studentkey = toolbar::user_key();
        $this->assertMatchesRegularExpression('/^[0-9a-f]{24}$/', $studentkey);
        $this->assertSame($studentkey, toolbar::user_key());
        $this->assertNotSame(substr(hash('sha256', (string)$this->student->id), 0, 24), $studentkey);

        $this->setUser($this->teacher);
        $this->assertNotSame($studentkey, toolbar::user_key());
    }

    /**
     * Fonts of the reading display are bundled with their licences and declared as third party files.
     *
     * @return void
     */
    public function test_bundled_fonts_are_declared(): void {
        $dir = \core_component::get_component_directory('local_readassist');
        $xml = file_get_contents($dir . '/thirdpartylibs.xml');
        foreach (['atkinson-hyperlegible', 'opendyslexic'] as $font) {
            foreach ([400, 700] as $weight) {
                $file = 'fonts/' . $font . '-' . $weight . '.woff2';
                $this->assertFileExists($dir . '/' . $file);
                $this->assertSame('wOF2', file_get_contents($dir . '/' . $file, false, null, 0, 4));
                $this->assertStringContainsString('<location>' . $file . '</location>', $xml);
            }
        }
        $this->assertFileExists($dir . '/fonts/OFL-AtkinsonHyperlegible.txt');
        $this->assertFileExists($dir . '/fonts/OFL-OpenDyslexic.txt');
    }

    /**
     * Teachers can change the activity policy, and see the stricter ceiling a category sets.
     *
     * @return void
     */
    public function test_teacher_gets_target_with_ceiling(): void {
        resolver::save_rule(context_coursecat::instance($this->category->id), resolver::MODE_EXAM_SAFE);
        $modcontext = context_module::instance($this->page->cmid);
        resolver::save_rule($modcontext, resolver::MODE_BLOCKED, ['dictionary' => true]);
        $this->setUser($this->teacher);

        $toolbar = toolbar::for_page($this->make_page($modcontext));
        $this->assertInstanceOf(toolbar::class, $toolbar);
        $config = $toolbar->get_config();

        // No-Go is in effect, but the teacher still gets the toolbar to see and undo it.
        $this->assertFalse($config['policy']['enabled']);
        $target = $config['target'];
        $this->assertSame((int)$modcontext->id, $target['contextid']);
        $this->assertSame(resolver::MODE_BLOCKED, $target['mode']);
        $this->assertTrue($target['locks']['dictionary']);
        $this->assertFalse($target['locks']['tldr']);
        $this->assertSame(resolver::MODE_EXAM_SAFE, $target['ceiling']);
        $this->assertSame(resolver::MODE_FULL, $target['sitemode']);
    }

    /**
     * The names of the levels with a policy are only in the page for people who may change a policy there.
     *
     * @return void
     */
    public function test_names_of_levels_are_not_for_learners(): void {
        $generator = $this->getDataGenerator();
        $hidden = $generator->create_category(['name' => 'Repeat exams <draft>', 'visible' => 0]);
        $category = $generator->create_category(['parent' => $hidden->id]);
        $course = $generator->create_course(['category' => $category->id]);
        $context = context_course::instance($course->id);
        resolver::save_rule(context_coursecat::instance($hidden->id), resolver::MODE_EXAM_SAFE);

        foreach (['student', 'teacher'] as $role) {
            $this->setUser($generator->create_and_enrol($course, $role));
            $config = toolbar::for_page($this->make_page($context))->get_config();
            $this->assertNull($config['target'], $role);
            $this->assertSame(resolver::MODE_EXAM_SAFE, $config['policy']['mode'], $role);
            $this->assertStringNotContainsString('Repeat exams', json_encode($config), $role);
        }

        $this->setUser($generator->create_and_enrol($course, 'editingteacher'));
        $config = toolbar::for_page($this->make_page($context))->get_config();
        $this->assertCount(1, $config['policy']['cascade']);
        $this->assertSame(resolver::MODE_EXAM_SAFE, $config['target']['ceiling']);
    }

    /**
     * The toolbar shows names as text, so they are not escaped in its configuration.
     *
     * @return void
     */
    public function test_names_are_plain_text(): void {
        $generator = $this->getDataGenerator();
        $course = $generator->create_course(['shortname' => 'Bio & Co']);
        $page = $generator->create_module('page', ['course' => $course->id, 'name' => 'Cells & tissue']);
        $context = context_module::instance($page->cmid);
        resolver::save_rule($context, resolver::MODE_FULL, ['tldr' => true]);
        $this->setAdminUser();

        $config = toolbar::for_page($this->make_page($context))->get_config();
        $this->assertSame('Bio & Co', $config['coursename']);
        $this->assertStringEndsWith('Cells & tissue', $config['target']['name']);
        $this->assertSame('Cells & tissue', end($config['policy']['cascade'])['name']);
        $this->assertStringNotContainsString('&amp;amp;', \local_readassist\output\cockpit::overview());
    }

    /**
     * No-Go pages, blocked layouts and a disabled site get no toolbar.
     *
     * @return void
     */
    public function test_no_toolbar_where_not_allowed(): void {
        $modcontext = context_module::instance($this->page->cmid);
        resolver::save_rule($modcontext, resolver::MODE_BLOCKED);
        $this->setUser($this->student);
        $this->assertNull(toolbar::for_page($this->make_page($modcontext)));

        $coursecontext = context_course::instance($this->course->id);
        $this->assertInstanceOf(toolbar::class, toolbar::for_page($this->make_page($coursecontext, 'course')));
        $this->assertNull(toolbar::for_page($this->make_page($coursecontext, 'embedded')));
        $this->assertNull(toolbar::for_page($this->make_page($coursecontext, 'print')));

        set_config('enabled', 0, 'local_readassist');
        $this->setUser($this->teacher);
        $this->assertNull(toolbar::for_page($this->make_page($coursecontext, 'course')));
    }

    /**
     * Users without the use capability get no toolbar.
     *
     * @return void
     */
    public function test_no_toolbar_without_capability(): void {
        $coursecontext = context_course::instance($this->course->id);
        $roleid = (int)$this->getDataGenerator()->create_role();
        assign_capability('local/readassist:use', CAP_PROHIBIT, $roleid, $coursecontext->id);
        role_assign($roleid, $this->student->id, $coursecontext->id);
        $this->setUser($this->student);

        $this->assertNull(toolbar::for_page($this->make_page($coursecontext, 'course')));
    }

    /**
     * The drawer manages the activity, the course or the category of a page, and nothing on site pages.
     *
     * @return void
     */
    public function test_target_context(): void {
        $modcontext = context_module::instance($this->page->cmid);
        $coursecontext = context_course::instance($this->course->id);
        $catcontext = context_coursecat::instance($this->category->id);
        $block = $this->getDataGenerator()->create_block('online_users', [
            'parentcontextid' => $coursecontext->id,
            'pagetypepattern' => 'course-view-*',
        ]);

        $this->assertSame((int)$modcontext->id, (int)toolbar::target_context($modcontext)->id);
        $this->assertSame((int)$coursecontext->id, (int)toolbar::target_context($coursecontext)->id);
        $this->assertSame((int)$catcontext->id, (int)toolbar::target_context($catcontext)->id);
        $this->assertSame((int)$coursecontext->id, (int)toolbar::target_context(context_block::instance($block->id))->id);
        $this->assertNull(toolbar::target_context(context_system::instance()));
        $this->assertNull(toolbar::target_context(context_user::instance($this->student->id)));
        $this->assertNull(toolbar::target_context(context_course::instance(SITEID)));
    }

    /**
     * Categories need the site capability; courses and activities the course capability.
     *
     * @return void
     */
    public function test_can_manage(): void {
        $this->setUser($this->teacher);
        $this->assertTrue(toolbar::can_manage(context_course::instance($this->course->id)));
        $this->assertTrue(toolbar::can_manage(context_module::instance($this->page->cmid)));
        $this->assertFalse(toolbar::can_manage(context_coursecat::instance($this->category->id)));

        $this->setUser($this->student);
        $this->assertFalse(toolbar::can_manage(context_course::instance($this->course->id)));

        $this->setAdminUser();
        $this->assertTrue(toolbar::can_manage(context_coursecat::instance($this->category->id)));
    }

    /**
     * The footer hook renders the template with the configuration and starts the script.
     *
     * @return void
     */
    public function test_footer_hook_renders_toolbar(): void {
        global $PAGE;

        $this->setUser($this->teacher);
        $PAGE->set_context(context_course::instance($this->course->id));
        $PAGE->set_pagelayout('course');
        $PAGE->set_url(new moodle_url('/course/view.php', ['id' => $this->course->id]));

        $hook = new before_footer_html_generation($PAGE->get_renderer('core'));
        \core\di::get(\core\hook\manager::class)->dispatch($hook);
        $html = $hook->get_output();

        $this->assertStringContainsString('data-region="local_readassist-root"', $html);
        $this->assertStringContainsString('data-readassist-ignore="true"', $html);
        $this->assertStringContainsString('<template>', $html);
        $this->assertStringContainsString('data-ra="drawer"', $html);
        $this->assertStringContainsString('data-ra="study"', $html);
        $this->assertStringContainsString('data-ra="rsvp"', $html);
        $this->assertSame(count(toolbar::TINTS), substr_count($html, 'name="tint"'));
        $this->assertMatchesRegularExpression('/id="(local_readassist_[^"]+)"/', $html);

        preg_match('/data-config="([^"]*)"/', $html, $matches);
        $config = json_decode(html_entity_decode($matches[1], ENT_QUOTES), true);
        $this->assertSame((int)$PAGE->context->id, $config['policy']['contextid']);
        $this->assertSame((int)$PAGE->context->id, $config['target']['contextid']);

        $this->assertStringContainsString('local_readassist/app', $PAGE->requires->get_end_code());
    }
}
