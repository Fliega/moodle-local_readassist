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
 * Pronunciation rules of one course.
 *
 * @package    local_readassist
 * @author     Fliega
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

require_once(__DIR__ . '/../../config.php');

use core\output\notification;
use local_readassist\form\pron_rule_form;
use local_readassist\local\pronunciation;
use local_readassist\output\cockpit;

$courseid = required_param('courseid', PARAM_INT);
$action = optional_param('action', '', PARAM_ALPHA);
$id = optional_param('id', 0, PARAM_INT);

$course = get_course($courseid);
$context = context_course::instance($course->id);
$baseurl = new moodle_url('/local/readassist/pronunciation.php', ['courseid' => $course->id]);
// The full address, because people come back to it after they had to log in again.
$pageurl = new moodle_url($baseurl, ($action !== '' ? ['action' => $action] : []) + ($id ? ['id' => $id] : []));
$PAGE->set_url($pageurl);
require_login($course);
require_capability('local/readassist:configurecourse', $context);

$title = get_string('pronunciationcourse', 'local_readassist');
$contextid = (int)$context->id;

$PAGE->set_context($context);
$PAGE->set_pagelayout('incourse');
$PAGE->set_title($title . moodle_page::TITLE_SEPARATOR . format_string($course->shortname, true, ['context' => $context]));
$PAGE->set_heading(format_string($course->fullname, true, ['context' => $context]));

if ($action === 'edit') {
    // As text: a form drops the parameters of a moodle_url, and the page could not be opened again after a new login.
    $form = new pron_rule_form($pageurl->out(false));
    if ($id) {
        $form->set_data(pronunciation::get_rule($id, $contextid));
    }
    if ($form->is_cancelled()) {
        redirect($baseurl);
    }
    if ($data = $form->get_data()) {
        pronunciation::save_rule($contextid, $data);
        redirect($baseurl, get_string('pronsaved', 'local_readassist'), null, notification::NOTIFY_SUCCESS);
    }
    $body = $OUTPUT->heading(get_string($id ? 'pronedit' : 'pronadd', 'local_readassist'), 3) . $form->render();
} else if ($action === 'delete') {
    $id = required_param('id', PARAM_INT);
    $rule = pronunciation::get_rule($id, $contextid);
    if (optional_param('confirm', 0, PARAM_BOOL)) {
        require_sesskey();
        pronunciation::delete_rule($id, $contextid);
        redirect($baseurl, get_string('prondeleted', 'local_readassist'), null, notification::NOTIFY_SUCCESS);
    }
    $body = $OUTPUT->confirm(
        get_string('prondeleteconfirm', 'local_readassist', s($rule->term)),
        new moodle_url($baseurl, ['action' => 'delete', 'id' => $id, 'confirm' => 1, 'sesskey' => sesskey()]),
        $baseurl
    );
} else {
    $siterules = pronunciation::count_rules((int)context_system::instance()->id);
    $body = html_writer::tag('p', get_string('pronintrocourse', 'local_readassist'), ['class' => 'text-body-secondary']);
    if ($siterules) {
        $body .= html_writer::div(
            get_string('pronsiterules', 'local_readassist', $siterules),
            'alert alert-info',
            ['role' => 'status']
        );
    }
    $body .= cockpit::rule_list($contextid, $baseurl, 'pronnonecourse');
}

echo $OUTPUT->header();
echo $OUTPUT->heading($title);
echo $body;
echo $OUTPUT->footer();
