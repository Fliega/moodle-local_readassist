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
 * Restore of the ReadAssist policies and pronunciation rules of a course and its activities.
 *
 * @package    local_readassist
 * @author     Fliega
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

use local_readassist\local\restore_helper;

/**
 * Restores the course policy, the course pronunciation rules and the activity policies.
 *
 * Moodle restores course data into a new course, or into an existing one when the course settings are overwritten,
 * and the policy of the backup then replaces the course policy. Pronunciation rules are added unless the course
 * already has the same rule. Activity policies come with each restored or duplicated activity. Everything is skipped
 * when the user restoring may not set ReadAssist policies there.
 */
class restore_local_readassist_plugin extends restore_local_plugin {
    /**
     * Paths of the course data.
     *
     * @return restore_path_element[]
     */
    protected function define_course_plugin_structure() {
        return [
            new restore_path_element('readassist_policy', $this->get_pathfor('/policy')),
            new restore_path_element('readassist_pronrule', $this->get_pathfor('/pronrules/pronrule')),
        ];
    }

    /**
     * Paths of the activity data.
     *
     * @return restore_path_element[]
     */
    protected function define_module_plugin_structure() {
        return [
            new restore_path_element('readassist_policy', $this->get_pathfor('/policy')),
        ];
    }

    /**
     * Restores a course or activity policy.
     *
     * @param array|stdClass $data Policy from the backup.
     * @return void
     */
    public function process_readassist_policy($data) {
        $context = context::instance_by_id((int)$this->task->get_contextid());
        restore_helper::restore_policy($context, (object)$data, (int)$this->task->get_userid());
    }

    /**
     * Restores a course pronunciation rule.
     *
     * @param array|stdClass $data Rule from the backup.
     * @return void
     */
    public function process_readassist_pronrule($data) {
        $context = context::instance_by_id((int)$this->task->get_contextid());
        restore_helper::restore_pronunciation_rule($context, (object)$data, (int)$this->task->get_userid());
    }
}
