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
use core_external\external_single_structure;
use core_external\external_value;
use invalid_parameter_exception;
use local_readassist\local\usage_stats;
use local_readassist\policy\resolver;

/**
 * Adds read aloud and study tool uses to the anonymous daily counters of the course.
 *
 * Pages send their uses in batches. Dictionary lookups are counted by lookup_word itself. Nothing about the user is
 * stored: only the course, the day and the number of uses.
 *
 * @package    local_readassist
 * @author     Fliega
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class record_usage extends external_api {
    /** @var string[] Features a page may report. */
    private const FEATURES = ['tts', 'study'];

    /**
     * Describes the parameters.
     *
     * @return external_function_parameters
     */
    public static function execute_parameters(): external_function_parameters {
        return new external_function_parameters([
            'contextid' => new external_value(PARAM_INT, 'Context of the page'),
            'feature' => new external_value(PARAM_ALPHA, 'tts for read aloud, study for the study tools'),
            'count' => new external_value(
                PARAM_INT,
                'Uses since the last report, from 1 to ' . usage_stats::MAX_BATCH,
                VALUE_DEFAULT,
                1
            ),
        ]);
    }

    /**
     * Records the uses.
     *
     * @param int $contextid Page context id.
     * @param string $feature tts or study.
     * @param int $count Number of uses.
     * @return array
     */
    public static function execute(int $contextid, string $feature, int $count = 1): array {
        [
            'contextid' => $contextid,
            'feature' => $feature,
            'count' => $count,
        ] = self::validate_parameters(self::execute_parameters(), [
            'contextid' => $contextid,
            'feature' => $feature,
            'count' => $count,
        ]);

        if (!in_array($feature, self::FEATURES, true)) {
            throw new invalid_parameter_exception('Unknown feature: ' . $feature);
        }
        if ($count < 1 || $count > usage_stats::MAX_BATCH) {
            throw new invalid_parameter_exception('The count must be between 1 and ' . usage_stats::MAX_BATCH . '.');
        }

        $context = context::instance_by_id($contextid);
        self::validate_context($context);
        require_capability('local/readassist:use', $context);

        // Read aloud counts wherever it is on; the study tools only exist in Full Study.
        $policy = resolver::resolve($context);
        $allowed = $feature === 'tts' ? !empty($policy['features']['tts']) : $policy['mode'] === resolver::MODE_FULL;
        if ($allowed) {
            usage_stats::record($policy['courseid'], $feature, $count);
        }

        return ['recorded' => $allowed];
    }

    /**
     * Describes the result.
     *
     * @return external_single_structure
     */
    public static function execute_returns(): external_single_structure {
        return new external_single_structure([
            'recorded' => new external_value(
                PARAM_BOOL,
                'Whether the uses were counted; false where the policy turns the feature off'
            ),
        ]);
    }
}
