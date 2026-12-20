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

namespace local_readassist\event;

use advanced_testcase;
use context_course;
use context_system;
use local_readassist\policy\resolver;

#[\PHPUnit\Framework\Attributes\CoversClass(policy_updated::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(site_policy_updated::class)]
/**
 * Tests for the policy events and the rule cache.
 *
 * @package    local_readassist
 * @author     Fliega
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \local_readassist\event\policy_updated
 * @covers     \local_readassist\event\site_policy_updated
 */
final class events_test extends advanced_testcase {
    /**
     * Each real change of a rule fires one event; saving the same rule again fires none.
     *
     * @return void
     */
    public function test_policy_updated(): void {
        $this->resetAfterTest();
        $this->setAdminUser();
        $course = $this->getDataGenerator()->create_course();
        $context = context_course::instance($course->id);

        $sink = $this->redirectEvents();
        $this->assertTrue(resolver::save_rule($context, resolver::MODE_EXAM_SAFE));
        $this->assertFalse(resolver::save_rule($context, resolver::MODE_EXAM_SAFE));
        $this->assertTrue(resolver::save_rule($context, resolver::MODE_EXAM_SAFE, ['exports' => true]));
        $this->assertTrue(resolver::save_rule($context, resolver::MODE_INHERIT));
        $this->assertFalse(resolver::save_rule($context, resolver::MODE_INHERIT));
        $events = $sink->get_events();
        $sink->close();

        $this->assertCount(3, $events);
        $event = end($events);
        $this->assertInstanceOf(policy_updated::class, $event);
        $this->assertSame(resolver::MODE_INHERIT, $event->other['mode']);
        $this->assertSame((int)$context->id, (int)$event->contextid);
        $this->assertSame((int)$course->id, (int)$event->courseid);
        $this->assertEquals(new \moodle_url('/course/edit.php', ['id' => $course->id]), $event->get_url());
        $this->assertNotEmpty($event->get_description());
        $this->assertEventContextNotUsed($event);
    }

    /**
     * Site policy changes fire an event in the system context.
     *
     * @return void
     */
    public function test_site_policy_updated(): void {
        $this->resetAfterTest();
        $this->setAdminUser();

        $sink = $this->redirectEvents();
        $this->assertFalse(resolver::save_site_policy(true, resolver::MODE_FULL, [], true));
        $this->assertTrue(resolver::save_site_policy(true, resolver::MODE_EXAM_SAFE, [], true));
        $events = $sink->get_events();
        $sink->close();

        $this->assertCount(1, $events);
        $this->assertInstanceOf(site_policy_updated::class, $events[0]);
        $this->assertSame((int)context_system::instance()->id, (int)$events[0]->contextid);
        $this->assertSame(resolver::MODE_EXAM_SAFE, $events[0]->other['mode']);
        $this->assertEventContextNotUsed($events[0]);
    }

    /**
     * Resolving uses cached rules, and saving a rule drops the cached copy.
     *
     * @return void
     */
    public function test_rule_cache(): void {
        $this->resetAfterTest();
        $this->setAdminUser();
        $course = $this->getDataGenerator()->create_course();
        $context = context_course::instance($course->id);

        $this->assertSame(resolver::MODE_FULL, resolver::resolve($context)['mode']);
        resolver::save_rule($context, resolver::MODE_BLOCKED);
        $this->assertSame(resolver::MODE_BLOCKED, resolver::resolve($context)['mode']);
        resolver::delete_rule((int)$context->id);
        $this->assertSame(resolver::MODE_FULL, resolver::resolve($context)['mode']);
    }
}
