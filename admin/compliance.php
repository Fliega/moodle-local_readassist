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
 * ReadAssist accessibility conformance report (VPAT 2.5, WCAG 2.2) and site checks.
 *
 * @package    local_readassist
 * @author     Fliega
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

require_once(__DIR__ . '/../../../config.php');
require_once($CFG->libdir . '/adminlib.php');

use local_readassist\local\compliance;
use local_readassist\output\cockpit;

$download = optional_param('download', 0, PARAM_BOOL);
$pageurl = new moodle_url('/local/readassist/admin/compliance.php');

admin_externalpage_setup('local_readassist_manage', '', null, $pageurl);
$PAGE->set_url($pageurl);
$PAGE->set_title(get_string('compliance_title', 'local_readassist'));

$context = compliance::export_for_template();

if ($download) {
    $title = get_string('pluginname', 'local_readassist') . ' ' . $context['release'] . ': '
        . get_string('compliance_title', 'local_readassist');
    $html = $OUTPUT->render_from_template('local_readassist/compliance_document', $context + [
        'standalone' => true,
        'lang' => current_language(),
        'dir' => right_to_left() ? 'rtl' : 'ltr',
        'title' => $title,
    ]);
    $filename = clean_filename('readassist-' . $context['release'] . '-accessibility-conformance-report.html');
    send_file($html, $filename, 0, 0, true, true, 'text/html');
}

echo $OUTPUT->header();
echo $OUTPUT->heading(get_string('controlcentre', 'local_readassist'));
echo cockpit::readiness_strip();
echo $OUTPUT->tabtree(cockpit::tabs(), 'compliance');
echo html_writer::div($OUTPUT->render_from_template('local_readassist/compliance_report', $context + [
    'standalone' => false,
    'downloadurl' => (new moodle_url($pageurl, ['download' => 1]))->out(false),
]), 'pt-3');
echo $OUTPUT->footer();
