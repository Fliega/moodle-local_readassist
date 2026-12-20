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
 * Web service functions of ReadAssist.
 *
 * @package    local_readassist
 * @author     Fliega
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

$functions = [
    'local_readassist_get_reading_config' => [
        'classname' => \local_readassist\external\get_reading_config::class,
        'description' => 'Returns the policy, reading language and pronunciation rules of a course or activity for the app.',
        'type' => 'read',
        'ajax' => true,
        'services' => [MOODLE_OFFICIAL_MOBILE_SERVICE],
    ],
    'local_readassist_lookup_word' => [
        'classname' => \local_readassist\external\lookup_word::class,
        'description' => 'Looks a word up in the dictionary pack of the reading language, where the policy allows it.',
        'type' => 'read',
        'ajax' => true,
        'capabilities' => 'local/readassist:use',
        'services' => [MOODLE_OFFICIAL_MOBILE_SERVICE],
    ],
    'local_readassist_record_usage' => [
        'classname' => \local_readassist\external\record_usage::class,
        'description' => 'Adds read aloud or study tool uses to the anonymous daily counters of the course.',
        'type' => 'write',
        'ajax' => true,
        'capabilities' => 'local/readassist:use',
        'services' => [MOODLE_OFFICIAL_MOBILE_SERVICE],
    ],
    'local_readassist_save_policy' => [
        'classname' => \local_readassist\external\save_policy::class,
        'description' => 'Sets the ReadAssist policy of a course category, course or activity.',
        'type' => 'write',
        'ajax' => true,
        'capabilities' => 'local/readassist:configurecourse, local/readassist:managesite',
    ],
];
