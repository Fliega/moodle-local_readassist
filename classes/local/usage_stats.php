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

use coding_exception;
use dml_write_exception;

/**
 * Anonymous daily usage counters per course.
 *
 * Each row counts how often read aloud, the dictionary and the study tools were used in one course on one day. No user
 * ids, page addresses or looked up words are stored.
 *
 * @package    local_readassist
 * @author     Fliega
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class usage_stats {
    /** @var string Counter table. */
    public const TABLE = 'local_readassist_stats';

    /** @var string[] Feature => counter field. */
    public const FIELDS = [
        'tts' => 'ttsplays',
        'dictionary' => 'dictlookups',
        'study' => 'studyuses',
    ];

    /** @var int Largest count one call may add, so a page can send its uses in batches. */
    public const MAX_BATCH = 100;

    /** @var int Days the counters are kept. */
    public const RETENTION_DAYS = 400;

    /**
     * Adds uses of a feature to today's counter of a course.
     *
     * Two requests may create the same day row at once. The loser of that race updates the row the winner wrote.
     *
     * @param int $courseid Course id, or the site id for pages outside courses.
     * @param string $feature One of the keys of FIELDS.
     * @param int $count Uses to add, from 1 to MAX_BATCH.
     * @param int|null $time Time of the uses, null for now.
     * @return void
     */
    public static function record(int $courseid, string $feature, int $count = 1, ?int $time = null): void {
        global $DB;

        if (!isset(self::FIELDS[$feature])) {
            throw new coding_exception('Unknown ReadAssist usage feature: ' . $feature);
        }
        if ($count < 1 || $count > self::MAX_BATCH) {
            throw new coding_exception('ReadAssist usage count out of range: ' . $count);
        }
        $field = self::FIELDS[$feature];
        $key = ['daystamp' => self::daystamp($time ?? time()), 'courseid' => $courseid];

        for ($attempt = 0; $attempt < 2; $attempt++) {
            $id = $DB->get_field(self::TABLE, 'id', $key);
            if ($id) {
                $DB->execute(
                    'UPDATE {' . self::TABLE . '} SET ' . $field . ' = ' . $field . ' + :count WHERE id = :id',
                    ['count' => $count, 'id' => (int)$id]
                );
                return;
            }
            $record = (object)($key + ['ttsplays' => 0, 'dictlookups' => 0, 'studyuses' => 0]);
            $record->{$field} = $count;
            try {
                $DB->insert_record(self::TABLE, $record, false);
                return;
            } catch (dml_write_exception $e) {
                // Another request created today's row first: update that row on the next attempt.
                continue;
            }
        }
    }

    /**
     * Returns the totals of a period, for the whole site and for the busiest courses.
     *
     * @param int $days Number of days up to and including today.
     * @param int $limit Most courses listed.
     * @param int|null $now Current time, null for now.
     * @return array With site (feature => total) and courses (list of courseid and feature totals).
     */
    public static function summary(int $days, int $limit, ?int $now = null): array {
        global $DB;

        $now = $now ?? time();
        $from = self::daystamp($now - ($days - 1) * DAYSECS);
        $sums = [];
        foreach (self::FIELDS as $feature => $field) {
            $sums[] = 'SUM(' . $field . ') AS ' . $feature;
        }
        $select = implode(', ', $sums);

        $site = $DB->get_record_sql('SELECT ' . $select . ' FROM {' . self::TABLE . '} WHERE daystamp >= :from', ['from' => $from]);
        $totals = [];
        foreach (array_keys(self::FIELDS) as $feature) {
            $totals[$feature] = (int)($site->{$feature} ?? 0);
        }

        $records = $DB->get_records_sql(
            'SELECT courseid, ' . $select . ', SUM(ttsplays + dictlookups + studyuses) AS total
               FROM {' . self::TABLE . '}
              WHERE daystamp >= :from
           GROUP BY courseid
           ORDER BY total DESC, courseid ASC',
            ['from' => $from],
            0,
            $limit
        );
        $courses = [];
        foreach ($records as $record) {
            $row = ['courseid' => (int)$record->courseid];
            foreach (array_keys(self::FIELDS) as $feature) {
                $row[$feature] = (int)$record->{$feature};
            }
            $courses[] = $row;
        }

        return ['site' => $totals, 'courses' => $courses];
    }

    /**
     * Deletes the counters of a course.
     *
     * @param int $courseid Course id.
     * @return void
     */
    public static function delete_course(int $courseid): void {
        global $DB;
        $DB->delete_records(self::TABLE, ['courseid' => $courseid]);
    }

    /**
     * Deletes the counters older than the retention period.
     *
     * @param int|null $now Current time, null for now.
     * @return int Number of day rows deleted.
     */
    public static function purge(?int $now = null): int {
        global $DB;
        $before = self::daystamp(($now ?? time()) - self::RETENTION_DAYS * DAYSECS);
        $count = $DB->count_records_select(self::TABLE, 'daystamp < :before', ['before' => $before]);
        if ($count) {
            $DB->delete_records_select(self::TABLE, 'daystamp < :before', ['before' => $before]);
        }
        return $count;
    }

    /**
     * Returns the day of a time as a number such as 20261220, in the server time zone.
     *
     * @param int $time Unix time.
     * @return int
     */
    public static function daystamp(int $time): int {
        return (int)userdate($time, '%Y%m%d', \core_date::get_server_timezone(), false);
    }
}
