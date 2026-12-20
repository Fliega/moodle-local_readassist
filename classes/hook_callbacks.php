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

use context;
use context_course;
use core\hook\output\before_footer_html_generation;
use core_course\hook\after_form_definition;
use core_course\hook\after_form_definition_after_data;
use core_course\hook\after_form_submission;
use local_readassist\local\policy_elements;
use local_readassist\output\toolbar;
use local_readassist\policy\resolver;

/**
 * Hook callbacks: the course policy section in the course settings form and the reading toolbar.
 *
 * @package    local_readassist
 * @author     Fliega
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class hook_callbacks {
    /**
     * Adds the ReadAssist section to the course settings form.
     *
     * @param after_form_definition $hook Hook carrying the form.
     * @return void
     */
    public static function course_form_definition(after_form_definition $hook): void {
        if (!has_capability('local/readassist:configurecourse', $hook->formwrapper->get_context())) {
            return;
        }
        policy_elements::add($hook->mform, get_string('pluginname', 'local_readassist'));
    }

    /**
     * Fills the ReadAssist section with the stored course policy.
     *
     * @param after_form_definition_after_data $hook Hook carrying the form.
     * @return void
     */
    public static function course_form_definition_after_data(after_form_definition_after_data $hook): void {
        $course = $hook->formwrapper->get_course();
        if (empty($course->id)) {
            return;
        }
        policy_elements::set_defaults($hook->mform, resolver::get_rule(context_course::instance((int)$course->id)));
    }

    /**
     * Saves the course policy when the course settings form is submitted.
     *
     * @param after_form_submission $hook Hook carrying the submitted data.
     * @return void
     */
    public static function course_form_submission(after_form_submission $hook): void {
        $data = $hook->get_data();
        if (empty($data->id) || !policy_elements::is_submitted($data)) {
            return;
        }
        $context = context_course::instance((int)$data->id);
        // A new course has no role assignments yet, so the category decides.
        $checkcontext = $hook->isnewcourse ? $context->get_parent_context() : $context;
        if (!$checkcontext instanceof context || !has_capability('local/readassist:configurecourse', $checkcontext)) {
            return;
        }
        [$mode, $locks] = policy_elements::extract($data);
        resolver::save_rule($context, $mode, $locks);
    }

    /**
     * Adds the reading toolbar to the end of the page.
     *
     * @param before_footer_html_generation $hook Hook collecting the footer HTML.
     * @return void
     */
    public static function before_footer(before_footer_html_generation $hook): void {
        global $PAGE;

        $toolbar = toolbar::for_page($PAGE);
        if ($toolbar === null) {
            return;
        }
        $hook->add_html($hook->renderer->render($toolbar));
        $PAGE->requires->js_call_amd('local_readassist/app', 'init', ['#' . $toolbar->get_id()]);
    }
}
