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
 * ReadAssist policy of one course category.
 *
 * @package    local_readassist
 * @author     Fliega
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

require_once(__DIR__ . '/../../../config.php');

use local_readassist\form\policy_form;
use local_readassist\local\policy_elements;
use local_readassist\policy\resolver;

$contextid = required_param('contextid', PARAM_INT);
$context = context::instance_by_id($contextid, MUST_EXIST);
if ((int)$context->contextlevel !== CONTEXT_COURSECAT) {
    throw new moodle_exception('invalidcontext');
}

require_login();
require_capability('local/readassist:managesite', $context);

$url = new moodle_url('/local/readassist/admin/category_policy.php', ['contextid' => $context->id]);
$categoryurl = new moodle_url('/course/index.php', ['categoryid' => $context->instanceid]);
$title = get_string('categorypolicy', 'local_readassist');

$PAGE->set_context($context);
$PAGE->set_url($url);
$PAGE->set_pagelayout('admin');
$PAGE->set_title($title . ': ' . $context->get_context_name(false));
$PAGE->set_heading($context->get_context_name(false));

$rule = resolver::get_rule($context);
// As text: a form drops the parameters of a moodle_url, and the page could not be opened again after a new login.
$form = new policy_form($url->out(false));
$locks = [];
foreach (resolver::LOCKS as $lock) {
    $locks[$lock] = $rule && !empty($rule->{'lock' . $lock});
}
$form->set_data(policy_elements::to_form_data($rule ? (int)$rule->mode : resolver::MODE_INHERIT, $locks));

if ($form->is_cancelled()) {
    redirect($categoryurl);
}
if ($data = $form->get_data()) {
    [$mode, $locks] = policy_elements::extract($data);
    resolver::save_rule($context, $mode, $locks);
    redirect($url, get_string('policysaved', 'local_readassist'), null, \core\output\notification::NOTIFY_SUCCESS);
}

$effective = resolver::resolve($context);

echo $OUTPUT->header();
echo $OUTPUT->heading($title);
echo html_writer::tag('p', get_string('categorypolicyintro', 'local_readassist'), ['class' => 'text-body-secondary']);
echo html_writer::div(
    get_string('effectivemode', 'local_readassist', html_writer::tag('strong', s(resolver::mode_label($effective['mode'])))),
    'alert alert-info',
    ['role' => 'status']
);
echo $form->render();
echo $OUTPUT->footer();
