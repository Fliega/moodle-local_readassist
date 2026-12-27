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

namespace local_readassist\external;

use context;
use core_external\external_api;
use core_external\external_function_parameters;
use core_external\external_multiple_structure;
use core_external\external_single_structure;
use core_external\external_value;
use local_readassist\local\sqlite_dict;
use local_readassist\local\usage_stats;
use local_readassist\policy\resolver;
use moodle_exception;

/**
 * Looks a word up in the dictionary pack of the reading language.
 *
 * The policy of the page context is checked on the server, so Exam-Safe and No-Go pages, Safe Exam Browser and locked
 * dictionaries get no definitions whatever the page sends.
 *
 * @package    local_readassist
 * @author     Fliega
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class lookup_word extends external_api {
    /**
     * Describes the parameters.
     *
     * @return external_function_parameters
     */
    public static function execute_parameters(): external_function_parameters {
        return new external_function_parameters([
            'contextid' => new external_value(PARAM_INT, 'Context of the page the word is on'),
            'word' => new external_value(PARAM_RAW, 'Word as selected on the page'),
            'lang' => new external_value(
                PARAM_ALPHANUMEXT,
                'Language of the word, such as en or de_ch; empty for the reading language of the page',
                VALUE_DEFAULT,
                ''
            ),
        ]);
    }

    /**
     * Looks the word up.
     *
     * @param int $contextid Page context id.
     * @param string $word Word to look up.
     * @param string $lang Language code, or '' for the reading language.
     * @return array
     * @throws moodle_exception When the dictionary is off in this context.
     */
    public static function execute(int $contextid, string $word, string $lang = ''): array {
        [
            'contextid' => $contextid,
            'word' => $word,
            'lang' => $lang,
        ] = self::validate_parameters(self::execute_parameters(), [
            'contextid' => $contextid,
            'word' => $word,
            'lang' => $lang,
        ]);

        $context = context::instance_by_id($contextid);
        self::validate_context($context);
        require_capability('local/readassist:use', $context);

        $policy = resolver::resolve($context);
        if (empty($policy['features']['dictionary'])) {
            throw new moodle_exception('dictionaryoff', 'local_readassist');
        }

        $lang = resolver::clean_language($lang);
        if ($lang === '') {
            $lang = $policy['lang'];
        }

        $query = sqlite_dict::normalise($word);
        $result = $query === '' ? null : sqlite_dict::lookup($query, $lang);
        if ($query !== '') {
            usage_stats::record($policy['courseid'], 'dictionary');
        }

        if ($result === null) {
            return [
                'found' => false,
                'query' => $query,
                'lang' => (string)(sqlite_dict::pack_for_language($lang) ?? $lang),
                'headword' => '',
                'baseforms' => [],
                'entries' => [],
            ];
        }
        return ['found' => true] + $result;
    }

    /**
     * Describes the result.
     *
     * @return external_single_structure
     */
    public static function execute_returns(): external_single_structure {
        return new external_single_structure([
            'found' => new external_value(PARAM_BOOL, 'Whether the word is in the dictionary'),
            'query' => new external_value(PARAM_RAW, 'Word as looked up: lower case, without punctuation, plain text'),
            'lang' => new external_value(PARAM_ALPHANUMEXT, 'Language of the pack that was searched'),
            'headword' => new external_value(PARAM_RAW, 'Dictionary form of the word, such as study for studying'),
            'baseforms' => new external_multiple_structure(
                new external_value(PARAM_RAW, 'Base form'),
                'Other base forms the word is an inflection of'
            ),
            'entries' => new external_multiple_structure(
                new external_single_structure([
                    'word' => new external_value(PARAM_RAW, 'Headword'),
                    'pos' => new external_value(PARAM_RAW, 'Part of speech, such as noun or verb'),
                    'ipa' => new external_value(PARAM_RAW, 'Pronunciation in IPA'),
                    'syllables' => new external_multiple_structure(new external_value(PARAM_RAW, 'Syllable')),
                    'senses' => new external_multiple_structure(
                        new external_single_structure([
                            'gloss' => new external_value(PARAM_RAW, 'Definition'),
                            'example' => new external_value(PARAM_RAW, 'Example sentence, may be empty'),
                        ])
                    ),
                    'synonyms' => new external_multiple_structure(new external_value(PARAM_RAW, 'Synonym')),
                ]),
                'Entries, one per part of speech'
            ),
        ]);
    }
}
