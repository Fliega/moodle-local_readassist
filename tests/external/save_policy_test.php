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
use context_coursecat;
use context_system;
use core_external\external_api;
use invalid_parameter_exception;
use local_readassist\event\policy_updated;
use local_readassist\policy\resolver;
use required_capability_exception;

#[\PHPUnit\Framework\Attributes\CoversClass(save_policy::class)]
/**
 * Tests for the save policy web service.
 *
 * @package    local_readassist
 * @author     Fliega
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \local_readassist\external\save_policy
 */
final class save_policy_test extends advanced_testcase {
    /**
     * A teacher sets the course policy, which is stored, logged and returned.
     *
     * @return void
     */
    public function test_teacher_saves_course_policy(): void {
        $this->resetAfterTest();
        $course = $this->getDataGenerator()->create_course();
        $teacher = $this->getDataGenerator()->create_and_enrol($course, 'editingteacher');
        $context = context_course::instance($course->id);
        $this->setUser($teacher);

        $sink = $this->redirectEvents();
        $result = save_policy::execute((int)$context->id, resolver::MODE_FULL, ['tldr' => true]);
        $result = external_api::clean_returnvalue(save_policy::execute_returns(), $result);
        $events = array_values(array_filter($sink->get_events(), fn($e) => $e instanceof policy_updated));
        $sink->close();

        $this->assertTrue($result['changed']);
        $policy = json_decode($result['policy'], true);
        $this->assertSame(resolver::MODE_FULL, $policy['mode']);
        $this->assertFalse($policy['features']['tldr']);
        $this->assertTrue($policy['features']['bionic']);

        $rule = resolver::get_rule($context);
        $this->assertSame(1, (int)$rule->locktldr);
        $this->assertCount(1, $events);
        $this->assertSame((int)$context->id, (int)$events[0]->contextid);
        $this->assertSame((int)$rule->id, (int)$events[0]->objectid);

        // Saving the same policy again changes nothing.
        $result = save_policy::execute((int)$context->id, resolver::MODE_FULL, ['tldr' => true]);
        $this->assertFalse($result['changed']);
    }

    /**
     * Students cannot change policies.
     *
     * @return void
     */
    public function test_student_cannot_save(): void {
        $this->resetAfterTest();
        $course = $this->getDataGenerator()->create_course();
        $this->setUser($this->getDataGenerator()->create_and_enrol($course, 'student'));
        $this->expectException(required_capability_exception::class);
        save_policy::execute((int)context_course::instance($course->id)->id, resolver::MODE_BLOCKED, []);
    }

    /**
     * Category policies need the site management capability, which teachers do not have.
     *
     * @return void
     */
    public function test_category_needs_managesite(): void {
        $this->resetAfterTest();
        $category = $this->getDataGenerator()->create_category();
        $context = context_coursecat::instance($category->id);
        $teacher = $this->getDataGenerator()->create_user();
        $roleid = (int)$this->getDataGenerator()->create_role(['archetype' => 'editingteacher']);
        $this->getDataGenerator()->role_assign($roleid, $teacher->id, $context->id);

        $this->setAdminUser();
        $result = save_policy::execute((int)$context->id, resolver::MODE_EXAM_SAFE, []);
        $this->assertTrue($result['changed']);

        $this->setUser($teacher);
        $this->expectException(required_capability_exception::class);
        save_policy::execute((int)$context->id, resolver::MODE_FULL, []);
    }

    /**
     * The site policy is not set through this service.
     *
     * @return void
     */
    public function test_system_context_refused(): void {
        $this->resetAfterTest();
        $this->setAdminUser();
        $this->expectException(invalid_parameter_exception::class);
        save_policy::execute((int)context_system::instance()->id, resolver::MODE_BLOCKED, []);
    }
}
