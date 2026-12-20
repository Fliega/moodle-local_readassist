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

namespace local_readassist\form;

defined('MOODLE_INTERNAL') || die();

require_once($CFG->libdir . '/formslib.php');

use local_readassist\local\policy_elements;
use moodleform;

/**
 * Policy form for the site and for course categories.
 *
 * Custom data: 'site' (bool) adds the site switches and hides Inherit.
 *
 * @package    local_readassist
 * @author     Fliega
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class policy_form extends moodleform {
    /**
     * Defines the form.
     *
     * @return void
     */
    protected function definition(): void {
        $mform = $this->_form;
        $site = !empty($this->_customdata['site']);

        if ($site) {
            $mform->addElement(
                'advcheckbox',
                'enabled',
                get_string('enabled', 'local_readassist'),
                get_string('enabled_label', 'local_readassist')
            );
            $mform->addHelpButton('enabled', 'enabled', 'local_readassist');
            $mform->setDefault('enabled', 1);
        }

        policy_elements::add($mform, null, !$site);

        if ($site) {
            $mform->addElement(
                'advcheckbox',
                'seblockdown',
                get_string('seblockdown', 'local_readassist'),
                get_string('seblockdown_label', 'local_readassist')
            );
            $mform->addHelpButton('seblockdown', 'seblockdown', 'local_readassist');
            $mform->setDefault('seblockdown', 1);

            $mform->addElement(
                'advcheckbox',
                'onlinevoices',
                get_string('onlinevoices', 'local_readassist'),
                get_string('onlinevoices_label', 'local_readassist')
            );
            $mform->addHelpButton('onlinevoices', 'onlinevoices', 'local_readassist');
            $mform->setDefault('onlinevoices', 0);
        }

        $this->add_action_buttons(!$site, get_string('savepolicy', 'local_readassist'));
    }
}
