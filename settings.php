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
 * Registers the ReadAssist control centre in Site administration.
 *
 * @package    local_readassist
 * @author     Fliega
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

if ($hassiteconfig || has_capability('local/readassist:managesite', context_system::instance())) {
    // In Moodle 4.5, this category exists for administrators only, but managers need the pages below.
    if (!$ADMIN->locate('localplugins')) {
        $ADMIN->add('modules', new admin_category('localplugins', new lang_string('localplugins')));
    }
    $ADMIN->add('localplugins', new admin_externalpage(
        'local_readassist_manage',
        get_string('controlcentre', 'local_readassist'),
        new moodle_url('/local/readassist/admin/manage.php'),
        'local/readassist:managesite'
    ));
}
