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
use local_readassist\policy\resolver;

/**
 * Sets the ReadAssist policy of a course category, course or activity, as the governance drawer does.
 *
 * Categories need local/readassist:managesite, courses and activities local/readassist:configurecourse.
 *
 * @package    local_readassist
 * @author     Fliega
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class save_policy extends external_api {
    /**
     * Describes the parameters.
     *
     * @return external_function_parameters
     */
    public static function execute_parameters(): external_function_parameters {
        $locks = [];
        foreach (resolver::LOCKS as $lock) {
            $locks[$lock] = new external_value(PARAM_BOOL, 'Turn off ' . $lock, VALUE_DEFAULT, false);
        }
        return new external_function_parameters([
            'contextid' => new external_value(PARAM_INT, 'Course category, course or activity context'),
            'mode' => new external_value(PARAM_INT, 'Mode: -1 inherit, 0 No-Go, 1 Exam-Safe, 2 Full Study'),
            'locks' => new external_single_structure($locks, 'Study features to turn off', VALUE_DEFAULT, []),
        ]);
    }

    /**
     * Saves the policy.
     *
     * @param int $contextid Context id.
     * @param int $mode One of the resolver MODE_ constants.
     * @param array $locks Lock name => bool.
     * @return array
     */
    public static function execute(int $contextid, int $mode, array $locks = []): array {
        [
            'contextid' => $contextid,
            'mode' => $mode,
            'locks' => $locks,
        ] = self::validate_parameters(self::execute_parameters(), [
            'contextid' => $contextid,
            'mode' => $mode,
            'locks' => $locks,
        ]);

        $context = context::instance_by_id($contextid);
        self::validate_context($context);

        $level = (int)$context->contextlevel;
        if (!in_array($level, resolver::OVERRIDE_LEVELS, true)) {
            throw new invalid_parameter_exception('ReadAssist policies can only be set on categories, courses and activities.');
        }
        require_capability(
            $level === CONTEXT_COURSECAT ? 'local/readassist:managesite' : 'local/readassist:configurecourse',
            $context
        );

        $changed = resolver::save_rule($context, $mode, $locks);

        return [
            'changed' => $changed,
            'policy' => json_encode(resolver::resolve($context)),
        ];
    }

    /**
     * Describes the result.
     *
     * @return external_single_structure
     */
    public static function execute_returns(): external_single_structure {
        return new external_single_structure([
            'changed' => new external_value(PARAM_BOOL, 'Whether the stored policy changed'),
            'policy' => new external_value(PARAM_RAW, 'Policy now in effect in the context, as JSON'),
        ]);
    }
}
