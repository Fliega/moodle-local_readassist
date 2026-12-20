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
use coding_exception;
use local_readassist\task\purge_usage;

#[\PHPUnit\Framework\Attributes\CoversClass(usage_stats::class)]
/**
 * Tests for the anonymous usage counters.
 *
 * @package    local_readassist
 * @author     Fliega
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \local_readassist\local\usage_stats
 * @covers     \local_readassist\task\purge_usage
 */
final class usage_stats_test extends advanced_testcase {
    /**
     * Uses add up in one row per course and day.
     *
     * @return void
     */
    public function test_record_and_summary(): void {
        global $DB;
        $this->resetAfterTest();

        $now = time();
        usage_stats::record(5, 'tts', 3, $now);
        usage_stats::record(5, 'tts', 2, $now);
        usage_stats::record(5, 'dictionary', 1, $now);
        usage_stats::record(7, 'study', 4, $now);
        usage_stats::record(7, 'study', 9, $now - 40 * DAYSECS);

        $this->assertSame(3, $DB->count_records(usage_stats::TABLE));
        $row = $DB->get_record(usage_stats::TABLE, ['courseid' => 5]);
        $this->assertSame(5, (int)$row->ttsplays);
        $this->assertSame(1, (int)$row->dictlookups);
        $this->assertSame(usage_stats::daystamp($now), (int)$row->daystamp);

        $summary = usage_stats::summary(30, 10, $now);
        $this->assertSame(['tts' => 5, 'dictionary' => 1, 'study' => 4], $summary['site']);
        $this->assertSame([5, 7], array_column($summary['courses'], 'courseid'));

        $summary = usage_stats::summary(60, 1, $now);
        $this->assertSame(13, $summary['site']['study']);
        $this->assertSame([7], array_column($summary['courses'], 'courseid'));
    }

    /**
     * Unknown features and counts out of range are coding errors.
     *
     * @return void
     */
    public function test_record_validation(): void {
        $this->resetAfterTest();
        $this->expectException(coding_exception::class);
        usage_stats::record(1, 'words', 1);
    }

    /**
     * Old counters are purged by the task and course counters go with the course.
     *
     * @return void
     */
    public function test_purge_and_delete_course(): void {
        global $DB;
        $this->resetAfterTest();

        usage_stats::record(5, 'tts', 1, time() - (usage_stats::RETENTION_DAYS + 2) * DAYSECS);
        usage_stats::record(5, 'tts', 1);
        usage_stats::record(6, 'tts', 1);

        ob_start();
        (new purge_usage())->execute();
        ob_end_clean();
        $this->assertSame(2, $DB->count_records(usage_stats::TABLE));

        usage_stats::delete_course(5);
        $this->assertSame([6], array_map('intval', $DB->get_fieldset_select(usage_stats::TABLE, 'courseid', '1 = 1')));
    }
}
