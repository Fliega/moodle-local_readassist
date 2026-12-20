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
 * Backup of the ReadAssist policies and pronunciation rules of a course and its activities.
 *
 * @package    local_readassist
 * @author     Fliega
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

/**
 * Adds the course policy and pronunciation rules to course backups, and the activity policy to activity backups.
 *
 * Nothing in these tables names a user, so they go into every backup, with or without user data.
 */
class backup_local_readassist_plugin extends backup_local_plugin {
    /** @var string[] Fields of a policy, as stored. */
    private const POLICY_FIELDS = [
        'mode', 'lockdictionary', 'locktldr', 'lockbionic', 'lockexports', 'timecreated', 'timemodified',
    ];

    /**
     * Course: the course policy and the course pronunciation rules.
     *
     * @return backup_plugin_element
     */
    protected function define_course_plugin_structure() {
        $plugin = $this->get_plugin_element();
        $wrapper = new backup_nested_element($this->get_recommended_name());
        $policy = new backup_nested_element('policy', ['id'], self::POLICY_FIELDS);
        $rules = new backup_nested_element('pronrules');
        $rule = new backup_nested_element('pronrule', ['id'], [
            'lang', 'term', 'replacement', 'isregex', 'timecreated', 'timemodified',
        ]);

        $plugin->add_child($wrapper);
        $wrapper->add_child($policy);
        $wrapper->add_child($rules);
        $rules->add_child($rule);

        $policy->set_source_table('local_readassist_policy', ['contextid' => backup::VAR_CONTEXTID]);
        $rule->set_source_table('local_readassist_pron', ['contextid' => backup::VAR_CONTEXTID], 'id ASC');
        return $plugin;
    }

    /**
     * Activity: the activity policy, such as Exam-Safe on a quiz.
     *
     * @return backup_plugin_element
     */
    protected function define_module_plugin_structure() {
        $plugin = $this->get_plugin_element();
        $wrapper = new backup_nested_element($this->get_recommended_name());
        $policy = new backup_nested_element('policy', ['id'], self::POLICY_FIELDS);

        $plugin->add_child($wrapper);
        $wrapper->add_child($policy);

        $policy->set_source_table('local_readassist_policy', ['contextid' => backup::VAR_CONTEXTID]);
        return $plugin;
    }
}
