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
use moodle_url;

/**
 * Fired when the site-wide ReadAssist policy changes.
 *
 * @property-read array $other {
 *      - bool enabled: whether ReadAssist loads on the site.
 *      - int mode: the site default mode.
 *      - bool seblockdown: whether Safe Exam Browser forces Exam-Safe mode.
 * }
 *
 * @package    local_readassist
 * @author     Fliega
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class site_policy_updated extends base {
    /**
     * Sets the static event data.
     *
     * @return void
     */
    protected function init() {
        $this->data['crud'] = 'u';
        $this->data['edulevel'] = self::LEVEL_OTHER;
        $this->context = \context_system::instance();
    }

    /**
     * Returns the event name.
     *
     * @return string
     */
    public static function get_name() {
        return get_string('eventsitepolicyupdated', 'local_readassist');
    }

    /**
     * Returns the event description.
     *
     * @return string
     */
    public function get_description() {
        $state = empty($this->other['enabled']) ? 'off' : 'on';
        return "The user with id '{$this->userid}' changed the ReadAssist site policy: ReadAssist {$state}, " .
            "mode '{$this->other['mode']}'.";
    }

    /**
     * Returns the control centre page of the site policy.
     *
     * @return moodle_url
     */
    public function get_url() {
        return new moodle_url('/local/readassist/admin/manage.php', ['tab' => 'policy']);
    }

    /**
     * Checks the event data.
     *
     * @return void
     * @throws \coding_exception
     */
    protected function validate_data() {
        parent::validate_data();
        foreach (['enabled', 'mode', 'seblockdown'] as $name) {
            if (!isset($this->other[$name])) {
                throw new \coding_exception('The \'' . $name . '\' value must be set in other.');
            }
        }
    }

    /**
     * The values in other are settings, not ids, so nothing needs mapping.
     *
     * @return bool
     */
    public static function get_other_mapping() {
        return false;
    }
}
