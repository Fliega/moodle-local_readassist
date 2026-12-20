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
use local_readassist\policy\resolver;
use moodleform;

/**
 * Form to build a dictionary pack from a source the catalogue does not list: a URL, an upload or a dropped file.
 *
 * @package    local_readassist
 * @author     Fliega
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class pack_source_form extends moodleform {
    /**
     * Defines the form.
     *
     * @return void
     */
    protected function definition(): void {
        global $CFG;
        $mform = $this->_form;
        $importfiles = pack_manager::list_import_files();

        $types = [
            'url' => get_string('packsource_url', 'local_readassist'),
            'upload' => get_string('packsource_upload', 'local_readassist'),
        ];
        if ($importfiles) {
            $types['import'] = get_string('packsource_import', 'local_readassist');
        }
        $radios = [];
        foreach ($types as $value => $label) {
            $radios[] = $mform->createElement('radio', 'sourcetype', '', $label, $value);
        }
        $mform->addGroup($radios, 'sourcetypegroup', get_string('packsource', 'local_readassist'), ' ', false);
        $mform->setDefault('sourcetype', 'url');

        $mform->addElement('text', 'url', get_string('packurl', 'local_readassist'), ['size' => 70]);
        $mform->setType('url', PARAM_URL);
        $mform->addHelpButton('url', 'packurl', 'local_readassist');
        $mform->hideIf('url', 'sourcetype', 'neq', 'url');

        $mform->addElement('filepicker', 'sourcefile', get_string('packupload', 'local_readassist'), null, [
            'accepted_types' => ['.gz', '.jsonl'],
            'maxbytes' => get_max_upload_file_size($CFG->maxbytes),
        ]);
        $mform->addHelpButton('sourcefile', 'packupload', 'local_readassist');
        $mform->hideIf('sourcefile', 'sourcetype', 'neq', 'upload');

        if ($importfiles) {
            $options = [];
            foreach ($importfiles as $file) {
                $options[$file->name] = $file->name . ' (' . display_size($file->size) . ')';
            }
            $mform->addElement('select', 'importfile', get_string('packimportfile', 'local_readassist'), $options);
            $mform->setType('importfile', PARAM_FILE);
            $mform->hideIf('importfile', 'sourcetype', 'neq', 'import');
        }

        $languages = get_string_manager()->get_list_of_languages();
        asort($languages);
        $mform->addElement('select', 'lang', get_string('packlanguage', 'local_readassist'), $languages);
        $mform->setType('lang', PARAM_ALPHANUMEXT);
        $mform->setDefault('lang', explode('_', current_language())[0]);
        $mform->addHelpButton('lang', 'packlanguage', 'local_readassist');

        $mform->addElement('text', 'langcode', get_string('packlangcode', 'local_readassist'), ['size' => 8, 'maxlength' => 16]);
        $mform->setType('langcode', PARAM_ALPHANUMEXT);
        $mform->addHelpButton('langcode', 'packlangcode', 'local_readassist');

        $this->add_action_buttons(false, get_string('packbuild', 'local_readassist'));
    }

    /**
     * Validates the build request.
     *
     * @param array $data Submitted data.
     * @param array $files Submitted files.
     * @return array Field => error message.
     */
    public function validation($data, $files): array {
        $errors = parent::validation($data, $files);

        $errors += $this->validate_source((string)($data['sourcetype'] ?? ''), $data);

        if (resolver::clean_language((string)($data['lang'] ?? '')) === '') {
            $errors['lang'] = get_string('invaliddata', 'error');
        }
        $langcode = trim((string)($data['langcode'] ?? ''));
        if ($langcode !== '' && pack_manager::clean_langcode($langcode) === '') {
            $errors['langcode'] = get_string('packlangcodeinvalid', 'local_readassist');
        }
        return $errors;
    }

    /**
     * Validates the chosen source.
     *
     * @param string $type Source type: url, upload or import.
     * @param array $data Submitted data.
     * @return array Field => error message.
     */
    private function validate_source(string $type, array $data): array {
        if ($type === 'url') {
            $valid = pack_manager::is_valid_url(trim((string)($data['url'] ?? '')));
            return $valid ? [] : ['url' => get_string('packinvalidurl', 'local_readassist')];
        }
        if ($type === 'import') {
            $exists = isset(pack_manager::list_import_files()[(string)($data['importfile'] ?? '')]);
            return $exists ? [] : ['importfile' => get_string('packimportmissing', 'local_readassist')];
        }
        if ($type !== 'upload') {
            return ['sourcetypegroup' => get_string('required')];
        }
        $file = file_get_drafarea_files((int)($data['sourcefile'] ?? 0), '/')->list[0] ?? null;
        if (!$file) {
            return ['sourcefile' => get_string('required')];
        }
        if (!pack_manager::is_source_name((string)$file->filename)) {
            return ['sourcefile' => get_string('packuploadtype', 'local_readassist')];
        }
        return [];
    }
}
