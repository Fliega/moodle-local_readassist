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
use context_system;
use invalid_parameter_exception;
use local_readassist\local\usage_stats;
use local_readassist\policy\resolver;

#[\PHPUnit\Framework\Attributes\CoversClass(record_usage::class)]
/**
 * Tests for the usage web service.
 *
 * @package    local_readassist
 * @author     Fliega
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \local_readassist\external\record_usage
 */
final class record_usage_test extends advanced_testcase {
    /**
     * Uses are counted per course, and study uses only in Full Study.
     *
     * @return void
     */
    public function test_record_usage(): void {
        $this->resetAfterTest();
        $course = $this->getDataGenerator()->create_course();
        $this->setUser($this->getDataGenerator()->create_and_enrol($course, 'student'));
        $contextid = (int)context_course::instance($course->id)->id;

        $this->assertTrue(record_usage::execute($contextid, 'tts', 5)['recorded']);
        $this->assertTrue(record_usage::execute($contextid, 'tts')['recorded']);
        $this->assertTrue(record_usage::execute($contextid, 'study', 2)['recorded']);
        $this->assertTrue(record_usage::execute((int)context_system::instance()->id, 'tts')['recorded']);

        resolver::save_rule(context_course::instance($course->id), resolver::MODE_EXAM_SAFE);
        $this->assertFalse(record_usage::execute($contextid, 'study')['recorded']);
        $this->assertTrue(record_usage::execute($contextid, 'tts')['recorded']);

        resolver::save_rule(context_course::instance($course->id), resolver::MODE_BLOCKED);
        $this->assertFalse(record_usage::execute($contextid, 'tts')['recorded']);

        $summary = usage_stats::summary(1, 10);
        $this->assertSame(['tts' => 8, 'dictionary' => 0, 'study' => 2], $summary['site']);
        $this->assertSame((int)$course->id, $summary['courses'][0]['courseid']);
        $this->assertSame(7, $summary['courses'][0]['tts']);
        $this->assertSame((int)SITEID, $summary['courses'][1]['courseid']);
    }

    /**
     * Unknown features and counts out of range are refused.
     *
     * @return void
     */
    public function test_invalid_requests(): void {
        $this->resetAfterTest();
        $this->setAdminUser();
        $contextid = (int)context_system::instance()->id;
        foreach ([['dictionary', 1], ['tts', 0], ['tts', usage_stats::MAX_BATCH + 1]] as [$feature, $count]) {
            try {
                record_usage::execute($contextid, $feature, $count);
                $this->fail('The request should be refused.');
            } catch (invalid_parameter_exception $e) {
                $this->assertInstanceOf(invalid_parameter_exception::class, $e);
            }
        }
    }
}
