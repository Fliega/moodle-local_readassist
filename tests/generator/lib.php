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

/**
 * Data generator of ReadAssist.
 *
 * @package    local_readassist
 * @author     Fliega
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class local_readassist_generator extends component_generator_base {
    /**
     * Sets the policy of a category, course or activity.
     *
     * @param array|stdClass $record categoryid, courseid or cmid; mode; locks as a list or comma separated.
     * @return context The context the policy was set on.
     */
    public function create_policy($record): context {
        $record = (array)$record;
        if (!empty($record['cmid'])) {
            $context = context_module::instance((int)$record['cmid']);
        } else if (!empty($record['courseid'])) {
            $context = context_course::instance((int)$record['courseid']);
        } else if (!empty($record['categoryid'])) {
            $context = context_coursecat::instance((int)$record['categoryid']);
        } else {
            throw new coding_exception('A policy needs a categoryid, courseid or cmid.');
        }
        $locks = $record['locks'] ?? [];
        if (is_string($locks)) {
            $locks = array_values(array_filter(array_map('trim', explode(',', $locks))));
        }
        \local_readassist\policy\resolver::save_rule($context, (int)$record['mode'], $locks);
        return $context;
    }
}
