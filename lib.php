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
 * Callbacks that Moodle still calls through lib.php: activity settings form, category and course navigation, user
 * preferences.
 *
 * @package    local_readassist
 * @author     Fliega
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

use local_readassist\local\policy_elements;
use local_readassist\policy\resolver;

/**
 * Adds the ReadAssist section to every activity settings form.
 *
 * @param moodleform_mod $formwrapper Activity form.
 * @param MoodleQuickForm $mform Form to extend.
 * @return void
 */
function local_readassist_coursemodule_standard_elements($formwrapper, $mform): void {
    if (!has_capability('local/readassist:configurecourse', $formwrapper->get_context())) {
        return;
    }
    policy_elements::add($mform, get_string('pluginname', 'local_readassist'));

    $cm = $formwrapper->get_coursemodule();
    if ($cm && !empty($cm->id)) {
        policy_elements::set_defaults($mform, resolver::get_rule(context_module::instance($cm->id)));
    }
}

/**
 * Saves the activity policy after the activity settings form is submitted.
 *
 * @param stdClass $moduleinfo Submitted activity data.
 * @param stdClass $course Course of the activity.
 * @return stdClass
 */
function local_readassist_coursemodule_edit_post_actions($moduleinfo, $course) {
    if (empty($moduleinfo->coursemodule) || !policy_elements::is_submitted($moduleinfo)) {
        return $moduleinfo;
    }
    $context = context_module::instance($moduleinfo->coursemodule);
    if (has_capability('local/readassist:configurecourse', $context)) {
        [$mode, $locks] = policy_elements::extract($moduleinfo);
        resolver::save_rule($context, $mode, $locks);
    }
    return $moduleinfo;
}

/**
 * Adds the category policy page to the category settings menu.
 *
 * @param navigation_node $parentnode Category settings node.
 * @param context_coursecat $context Category context.
 * @return void
 */
function local_readassist_extend_navigation_category_settings(navigation_node $parentnode, context_coursecat $context): void {
    if (!has_capability('local/readassist:managesite', $context)) {
        return;
    }
    $parentnode->add(
        get_string('categorypolicy', 'local_readassist'),
        new moodle_url('/local/readassist/admin/category_policy.php', ['contextid' => $context->id]),
        navigation_node::TYPE_SETTING,
        null,
        'local_readassist_categorypolicy',
        new pix_icon('i/settings', '')
    );
}

/**
 * Adds the course pronunciation rules page to the course administration menu.
 *
 * @param navigation_node $navigation Course administration node.
 * @param stdClass $course Course.
 * @param context_course $context Course context.
 * @return void
 */
function local_readassist_extend_navigation_course(navigation_node $navigation, stdClass $course, context_course $context): void {
    if ((int)$course->id === (int)SITEID || !has_capability('local/readassist:configurecourse', $context)) {
        return;
    }
    $navigation->add(
        get_string('pronunciationcourse', 'local_readassist'),
        new moodle_url('/local/readassist/pronunciation.php', ['courseid' => $course->id]),
        navigation_node::TYPE_SETTING,
        null,
        'local_readassist_pronunciation',
        new pix_icon('i/settings', '')
    );
}

/**
 * Declares the user preferences that users may set for themselves.
 *
 * @return array
 */
function local_readassist_user_preferences(): array {
    return [
        resolver::PREF_LANG => [
            'type' => PARAM_ALPHANUMEXT,
            'null' => NULL_NOT_ALLOWED,
            'default' => '',
            'permissioncallback' => [core_user::class, 'is_current_user'],
        ],
    ];
}
