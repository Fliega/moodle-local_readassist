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

use core_text;
use local_readassist\local\pronunciation;
use moodleform;

/**
 * Form to add or edit one pronunciation rule.
 *
 * @package    local_readassist
 * @author     Fliega
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class pron_rule_form extends moodleform {
    /**
     * Defines the form.
     *
     * @return void
     */
    protected function definition(): void {
        $mform = $this->_form;

        $mform->addElement('hidden', 'id', 0);
        $mform->setType('id', PARAM_INT);

        $mform->addElement('text', 'term', get_string('pronterm', 'local_readassist'), ['size' => 40, 'maxlength' => 128]);
        $mform->setType('term', PARAM_TEXT);
        $mform->addRule('term', null, 'required', null, 'client');
        $mform->addHelpButton('term', 'pronterm', 'local_readassist');

        $mform->addElement(
            'text',
            'replacement',
            get_string('pronreplacement', 'local_readassist'),
            ['size' => 40, 'maxlength' => 255]
        );
        $mform->setType('replacement', PARAM_TEXT);
        $mform->addRule('replacement', null, 'required', null, 'client');
        $mform->addHelpButton('replacement', 'pronreplacement', 'local_readassist');

        $mform->addElement('select', 'lang', get_string('pronlang', 'local_readassist'), pronunciation::language_options());
        $mform->setType('lang', PARAM_RAW);
        $mform->setDefault('lang', pronunciation::ALL_LANGUAGES);

        $mform->addElement(
            'advcheckbox',
            'isregex',
            get_string('pronisregex', 'local_readassist'),
            get_string('pronisregex_label', 'local_readassist')
        );
        $mform->addHelpButton('isregex', 'pronisregex', 'local_readassist');

        $this->add_action_buttons(true, get_string('savechanges'));
    }

    /**
     * Validates the rule.
     *
     * @param array $data Submitted data.
     * @param array $files Submitted files.
     * @return array Field => error message.
     */
    public function validation($data, $files): array {
        $errors = parent::validation($data, $files);

        $term = trim((string)($data['term'] ?? ''));
        if ($term === '') {
            $errors['term'] = get_string('required');
        } else if (core_text::strlen($term) > 128) {
            $errors['term'] = get_string('maximumchars', '', 128);
        } else if (!empty($data['isregex']) && !pronunciation::is_valid_pattern($term)) {
            $errors['term'] = get_string('pronregexinvalid', 'local_readassist');
        }

        $replacement = trim((string)($data['replacement'] ?? ''));
        if ($replacement === '') {
            $errors['replacement'] = get_string('required');
        } else if (core_text::strlen($replacement) > 255) {
            $errors['replacement'] = get_string('maximumchars', '', 255);
        }

        if (!array_key_exists((string)($data['lang'] ?? ''), pronunciation::language_options())) {
            $errors['lang'] = get_string('invaliddata', 'error');
        }

        return $errors;
    }
}
