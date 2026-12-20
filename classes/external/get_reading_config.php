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
use context_course;
use context_module;
use core_external\external_api;
use core_external\external_function_parameters;
use core_external\external_multiple_structure;
use core_external\external_single_structure;
use core_external\external_value;
use local_readassist\local\pronunciation;
use local_readassist\policy\resolver;
use moodle_url;

/**
 * Returns the policy, reading language and pronunciation rules of a course or activity, for the Moodle App.
 *
 * In the browser the toolbar gets all this inside the page. The app shows its own screens, so the reading player
 * of the app asks for it when a course or activity opens. The app keeps the answer for offline use.
 *
 * @package    local_readassist
 * @author     Fliega
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class get_reading_config extends external_api {
    /** @var string[] Features the app is told about, with their descriptions. */
    private const FEATURES = [
        'tts' => 'Read aloud',
        'readingaids' => 'Text spacing and colour tints',
        'study' => 'Study tools',
        'dictionary' => 'Dictionary lookups',
        'tldr' => 'Key points',
        'bionic' => 'Bionic reading',
        'exports' => 'Flashcard exports',
    ];

    /**
     * Describes the parameters.
     *
     * @return external_function_parameters
     */
    public static function execute_parameters(): external_function_parameters {
        return new external_function_parameters([
            'courseid' => new external_value(PARAM_INT, 'Course shown in the app, 0 for none', VALUE_DEFAULT, 0),
            'cmid' => new external_value(PARAM_INT, 'Activity shown in the app, 0 for none', VALUE_DEFAULT, 0),
        ]);
    }

    /**
     * Resolves the reading configuration.
     *
     * @param int $courseid Course id, or 0.
     * @param int $cmid Course module id, or 0.
     * @return array
     */
    public static function execute(int $courseid = 0, int $cmid = 0): array {
        [
            'courseid' => $courseid,
            'cmid' => $cmid,
        ] = self::validate_parameters(self::execute_parameters(), [
            'courseid' => $courseid,
            'cmid' => $cmid,
        ]);

        [$context, $url] = self::context_for($courseid, $cmid);
        self::validate_context($context);

        $allowed = has_capability('local/readassist:use', $context);
        $policy = resolver::resolve($context);
        $enabled = $allowed && $policy['enabled'];

        $features = [];
        foreach (array_keys(self::FEATURES) as $feature) {
            $features[$feature] = $enabled && !empty($policy['features'][$feature]);
        }

        return [
            'enabled' => $enabled,
            'mode' => $enabled ? (int)$policy['mode'] : resolver::MODE_BLOCKED,
            'contextid' => (int)$context->id,
            'courseid' => (int)$policy['courseid'],
            'lang' => $policy['lang'],
            'weburl' => $url->out(false),
            'features' => $features,
            'rules' => $enabled ? pronunciation::rules_for_page($context, $policy['lang']) : [],
        ];
    }

    /**
     * Returns the context and web address of what the app shows.
     *
     * @param int $courseid Course id, or 0.
     * @param int $cmid Course module id, or 0.
     * @return array Context and moodle_url.
     */
    private static function context_for(int $courseid, int $cmid): array {
        if ($cmid > 0) {
            $cm = get_coursemodule_from_id('', $cmid, 0, false, MUST_EXIST);
            return [
                context_module::instance((int)$cm->id),
                new moodle_url('/mod/' . $cm->modname . '/view.php', ['id' => $cm->id]),
            ];
        }
        if ($courseid > 0 && $courseid !== (int)SITEID) {
            return [context_course::instance($courseid), new moodle_url('/course/view.php', ['id' => $courseid])];
        }
        return [context_course::instance((int)SITEID), new moodle_url('/')];
    }

    /**
     * Describes the result.
     *
     * @return external_single_structure
     */
    public static function execute_returns(): external_single_structure {
        $features = [];
        foreach (self::FEATURES as $name => $description) {
            $features[$name] = new external_value(PARAM_BOOL, $description . ' allowed');
        }

        return new external_single_structure([
            'enabled' => new external_value(PARAM_BOOL, 'Whether ReadAssist runs here'),
            'mode' => new external_value(PARAM_INT, 'Effective mode: 0 No-Go, 1 Exam-Safe, 2 Full Study'),
            'contextid' => new external_value(PARAM_INT, 'Context the configuration was resolved for'),
            'courseid' => new external_value(PARAM_INT, 'Course of that context'),
            'lang' => new external_value(PARAM_ALPHANUMEXT, 'Reading language, such as en or de_ch'),
            'weburl' => new external_value(PARAM_URL, 'Address of the same page on the site'),
            'features' => new external_single_structure($features),
            'rules' => new external_multiple_structure(
                new external_single_structure([
                    'term' => new external_value(PARAM_RAW, 'Term or pattern'),
                    'replacement' => new external_value(PARAM_TEXT, 'What speech says instead'),
                    'isregex' => new external_value(PARAM_BOOL, 'Whether the term is a pattern'),
                ]),
                'Pronunciation rules of the site and course for the reading language'
            ),
        ]);
    }
}
