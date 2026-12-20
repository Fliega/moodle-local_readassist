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
 * ReadAssist control centre: site policy, pronunciation rules and dictionary packs.
 *
 * @package    local_readassist
 * @author     Fliega
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

require_once(__DIR__ . '/../../../config.php');
require_once($CFG->libdir . '/adminlib.php');

use local_readassist\form\policy_form;
use local_readassist\form\pron_rule_form;
use local_readassist\local\policy_elements;
use local_readassist\local\pronunciation;
use local_readassist\output\cockpit;
use local_readassist\policy\resolver;

$tab = optional_param('tab', 'overview', PARAM_ALPHA);
if (!in_array($tab, cockpit::TABS, true)) {
    $tab = 'overview';
}
$action = optional_param('action', '', PARAM_ALPHA);

admin_externalpage_setup('local_readassist_manage', '', ['tab' => $tab]);
$PAGE->set_url(cockpit::url($tab));
$systemcontextid = (int)context_system::instance()->id;
$body = '';

if ($tab === 'policy') {
    $form = new policy_form(cockpit::url('policy'), ['site' => true]);
    $site = resolver::get_site_policy();
    $form->set_data(['enabled' => (int)$site->enabled, 'seblockdown' => (int)$site->seblockdown]
        + policy_elements::to_form_data($site->mode, $site->locks));
    if ($data = $form->get_data()) {
        [$mode, $locks] = policy_elements::extract($data);
        resolver::save_site_policy(!empty($data->enabled), $mode, $locks, !empty($data->seblockdown));
        redirect(
            cockpit::url('policy'),
            get_string('policysaved', 'local_readassist'),
            null,
            \core\output\notification::NOTIFY_SUCCESS
        );
    }
    $body = html_writer::tag('p', get_string('sitepolicyintro', 'local_readassist'), ['class' => 'text-body-secondary'])
        . $form->render();
} else if ($tab === 'pronunciation' && $action === 'edit') {
    $id = optional_param('id', 0, PARAM_INT);
    $form = new pron_rule_form(cockpit::url('pronunciation', ['action' => 'edit']));
    if ($id) {
        $form->set_data(pronunciation::get_rule($id, $systemcontextid));
    }
    if ($form->is_cancelled()) {
        redirect(cockpit::url('pronunciation'));
    }
    if ($data = $form->get_data()) {
        pronunciation::save_rule($systemcontextid, $data);
        redirect(
            cockpit::url('pronunciation'),
            get_string('pronsaved', 'local_readassist'),
            null,
            \core\output\notification::NOTIFY_SUCCESS
        );
    }
    $body = $OUTPUT->heading(get_string($id ? 'pronedit' : 'pronadd', 'local_readassist'), 3) . $form->render();
} else if ($tab === 'pronunciation' && $action === 'delete') {
    $id = required_param('id', PARAM_INT);
    $rule = pronunciation::get_rule($id, $systemcontextid);
    if (optional_param('confirm', 0, PARAM_BOOL)) {
        require_sesskey();
        pronunciation::delete_rule($id, $systemcontextid);
        redirect(
            cockpit::url('pronunciation'),
            get_string('prondeleted', 'local_readassist'),
            null,
            \core\output\notification::NOTIFY_SUCCESS
        );
    }
    $body = $OUTPUT->confirm(
        get_string('prondeleteconfirm', 'local_readassist', s($rule->term)),
        cockpit::url('pronunciation', ['action' => 'delete', 'id' => $id, 'confirm' => 1, 'sesskey' => sesskey()]),
        cockpit::url('pronunciation')
    );
} else if ($tab === 'pronunciation') {
    $body = cockpit::pronunciation_rules();
} else if ($tab === 'packs') {
    $body = cockpit::packs();
} else {
    $body = cockpit::overview();
}

echo $OUTPUT->header();
echo $OUTPUT->heading(get_string('controlcentre', 'local_readassist'));
echo cockpit::readiness_strip();
echo $OUTPUT->tabtree(cockpit::tabs(), $tab);
echo html_writer::div($body, 'pt-3');
echo $OUTPUT->footer();
