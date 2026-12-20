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

use core\event\base;
use local_readassist\policy\resolver;
use moodle_url;

/**
 * Fired when the ReadAssist policy of a course category, course or activity changes.
 *
 * The object is the policy rule. When a context goes back to Inherit with no locks, the rule is deleted and the event
 * names the deleted rule with mode -1.
 *
 * @property-read array $other {
 *      - int mode: the new mode, -1 for inherit.
 * }
 *
 * @package    local_readassist
 * @author     Fliega
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class policy_updated extends base {
    /**
     * Sets the static event data.
     *
     * @return void
     */
    protected function init() {
        $this->data['crud'] = 'u';
        $this->data['edulevel'] = self::LEVEL_OTHER;
        $this->data['objecttable'] = resolver::TABLE;
    }

    /**
     * Returns the event name.
     *
     * @return string
     */
    public static function get_name() {
        return get_string('eventpolicyupdated', 'local_readassist');
    }

    /**
     * Returns the event description.
     *
     * @return string
     */
    public function get_description() {
        return "The user with id '{$this->userid}' set the ReadAssist policy of the context with id " .
            "'{$this->contextid}' to mode '{$this->other['mode']}'.";
    }

    /**
     * Returns the page where the policy is set.
     *
     * @return moodle_url
     */
    public function get_url() {
        switch ((int)$this->contextlevel) {
            case CONTEXT_COURSECAT:
                return new moodle_url('/local/readassist/admin/category_policy.php', ['contextid' => $this->contextid]);
            case CONTEXT_MODULE:
                return new moodle_url('/course/modedit.php', ['update' => $this->contextinstanceid]);
            default:
                return new moodle_url('/course/edit.php', ['id' => $this->contextinstanceid]);
        }
    }

    /**
     * Checks the event data.
     *
     * @return void
     * @throws \coding_exception
     */
    protected function validate_data() {
        parent::validate_data();
        if (!isset($this->other['mode'])) {
            throw new \coding_exception('The \'mode\' value must be set in other.');
        }
        if (!in_array((int)$this->contextlevel, resolver::OVERRIDE_LEVELS, true)) {
            throw new \coding_exception('The context must be a course category, course or activity.');
        }
    }

    /**
     * Policy rules are restored with their course, so the id is not mapped.
     *
     * @return array
     */
    public static function get_objectid_mapping() {
        return ['db' => resolver::TABLE, 'restore' => base::NOT_MAPPED];
    }

    /**
     * The mode is not an id, so nothing in other needs mapping.
     *
     * @return bool
     */
    public static function get_other_mapping() {
        return false;
    }
}
