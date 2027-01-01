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
use core_course\hook\after_form_submission;
use local_readassist\policy\resolver;
use stdClass;

#[\PHPUnit\Framework\Attributes\CoversClass(hook_callbacks::class)]
/**
 * Tests for the policy in the settings forms of courses and activities.
 *
 * @package    local_readassist
 * @author     Fliega
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \local_readassist\hook_callbacks
 * @covers     \local_readassist\local\policy_elements
 */
final class hook_callbacks_test extends advanced_testcase {
    /**
     * Returns what the form sends for a policy.
     *
     * @param int $mode Mode.
     * @param array $more Other fields.
     * @return stdClass
     */
    private function form_data(int $mode, array $more): stdClass {
        return (object)(local\policy_elements::to_form_data($mode, ['tldr' => true]) + $more);
    }

    /**
     * The course form saves the policy for people who may set it, and keeps it when the section was not in the form.
     *
     * @return void
     */
    public function test_course_form(): void {
        $this->resetAfterTest();
        $course = $this->getDataGenerator()->create_course();
        $context = context_course::instance($course->id);
        $submit = function (stdClass $data, bool $isnew = false): void {
            hook_callbacks::course_form_submission(new after_form_submission($data, $isnew));
        };

        // A person who may edit the course, but not the policy.
        $teacher = $this->getDataGenerator()->create_and_enrol($course, 'editingteacher');
        $roleid = (int)$this->getDataGenerator()->create_role();
        assign_capability('local/readassist:configurecourse', CAP_PROHIBIT, $roleid, $context->id);
        $limited = $this->getDataGenerator()->create_and_enrol($course, 'editingteacher');
        role_assign($roleid, $limited->id, $context->id);
        $this->setUser($limited);
        $submit($this->form_data(resolver::MODE_BLOCKED, ['id' => $course->id]));
        $this->assertNull(resolver::get_rule($context));

        $this->setUser($teacher);
        $submit($this->form_data(resolver::MODE_FULL, ['id' => $course->id]));
        $rule = resolver::get_rule($context);
        $this->assertSame([resolver::MODE_FULL, 1, 0], [(int)$rule->mode, (int)$rule->locktldr, (int)$rule->lockexports]);

        // A form without the section, such as an import of courses, changes nothing.
        $submit((object)['id' => $course->id]);
        $this->assertSame((int)$rule->id, (int)resolver::get_rule($context)->id);
    }

    /**
     * In a new course nobody has a role yet, so the role in the category decides.
     *
     * @return void
     */
    public function test_new_course(): void {
        $this->resetAfterTest();
        $generator = $this->getDataGenerator();
        $category = $generator->create_category();
        $course = $generator->create_course(['category' => $category->id]);
        $context = context_course::instance($course->id);
        $data = $this->form_data(resolver::MODE_EXAM_SAFE, ['id' => $course->id]);

        $this->setUser($generator->create_user());
        hook_callbacks::course_form_submission(new after_form_submission($data, true));
        $this->assertNull(resolver::get_rule($context));

        $manager = $generator->create_user();
        $generator->role_assign('manager', $manager->id, context_coursecat::instance($category->id)->id);
        $this->setUser($manager);
        hook_callbacks::course_form_submission(new after_form_submission($data, true));
        $this->assertSame(resolver::MODE_EXAM_SAFE, (int)resolver::get_rule($context)->mode);
    }

    /**
     * The activity form follows the same rights, for the activity itself.
     *
     * @return void
     */
    public function test_activity_form(): void {
        global $CFG;
        require_once($CFG->dirroot . '/local/readassist/lib.php');
        $this->resetAfterTest();
        $course = $this->getDataGenerator()->create_course();
        $page = $this->getDataGenerator()->create_module('page', ['course' => $course->id]);
        $context = context_module::instance($page->cmid);
        $data = $this->form_data(resolver::MODE_BLOCKED, ['coursemodule' => $page->cmid]);

        $this->setUser($this->getDataGenerator()->create_and_enrol($course, 'teacher'));
        $this->assertSame($data, local_readassist_coursemodule_edit_post_actions($data, $course));
        $this->assertNull(resolver::get_rule($context));

        $this->setUser($this->getDataGenerator()->create_and_enrol($course, 'editingteacher'));
        local_readassist_coursemodule_edit_post_actions($data, $course);
        $this->assertSame(resolver::MODE_BLOCKED, (int)resolver::get_rule($context)->mode);
    }
}
