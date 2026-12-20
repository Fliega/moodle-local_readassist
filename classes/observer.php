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

use core\event\base;
use core\event\course_category_deleted;
use core\event\course_deleted;
use core\event\course_module_deleted;
use local_readassist\local\pronunciation;
use local_readassist\local\usage_stats;
use local_readassist\policy\resolver;

/**
 * Removes the policies, pronunciation rules and usage counters of deleted categories, courses and activities.
 *
 * @package    local_readassist
 * @author     Fliega
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class observer {
    /**
     * A course was deleted: remove its rules, the rules of its activities and its usage counters.
     *
     * @param course_deleted $event Event.
     * @return void
     */
    public static function course_deleted(course_deleted $event): void {
        self::context_deleted($event);
        usage_stats::delete_course((int)$event->objectid);
    }

    /**
     * An activity was deleted: remove its policy.
     *
     * @param course_module_deleted $event Event.
     * @return void
     */
    public static function course_module_deleted(course_module_deleted $event): void {
        self::context_deleted($event);
    }

    /**
     * A course category was deleted: remove its policy and the rules of everything deleted with it.
     *
     * @param course_category_deleted $event Event.
     * @return void
     */
    public static function course_category_deleted(course_category_deleted $event): void {
        self::context_deleted($event);
    }

    /**
     * Removes the rules of the event context, then the rules of any other context that no longer exists.
     *
     * @param base $event Deletion event.
     * @return void
     */
    private static function context_deleted(base $event): void {
        $contextid = (int)$event->contextid;
        resolver::delete_rule($contextid);
        pronunciation::delete_context_rules($contextid);
        resolver::delete_orphaned_rules();
        pronunciation::delete_orphaned_rules();
    }
}
