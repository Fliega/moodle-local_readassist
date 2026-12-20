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

use local_readassist\local\pack_manager;
use moodleform;

/**
 * Form for the dictionary catalogue URL and the monthly rebuild.
 *
 * @package    local_readassist
 * @author     Fliega
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class pack_settings_form extends moodleform {
    /**
     * Defines the form.
     *
     * @return void
     */
    protected function definition(): void {
        $mform = $this->_form;

        $mform->addElement('text', 'manifesturl', get_string('manifesturl', 'local_readassist'), ['size' => 70]);
        $mform->setType('manifesturl', PARAM_URL);
        $mform->addHelpButton('manifesturl', 'manifesturl', 'local_readassist');

        $mform->addElement(
            'advcheckbox',
            'autosync',
            get_string('autosync', 'local_readassist'),
            get_string('autosync_label', 'local_readassist')
        );
        $mform->addHelpButton('autosync', 'autosync', 'local_readassist');

        $this->add_action_buttons(false, get_string('savechanges'));
    }

    /**
     * Validates the settings.
     *
     * @param array $data Submitted data.
     * @param array $files Submitted files.
     * @return array Field => error message.
     */
    public function validation($data, $files): array {
        $errors = parent::validation($data, $files);
        $url = trim((string)($data['manifesturl'] ?? ''));
        if ($url !== '' && !pack_manager::is_valid_url($url)) {
            $errors['manifesturl'] = get_string('packinvalidurl', 'local_readassist');
        }
        return $errors;
    }
}
