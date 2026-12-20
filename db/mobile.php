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
 * Moodle App support of ReadAssist.
 *
 * The init method loads the reading player, which shows on course and activity pages. The menu item opens a page
 * with the settings of the player on the device.
 *
 * @package    local_readassist
 * @author     Fliega
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

$addons = [
    'local_readassist' => [
        'handlers' => [
            'readassist' => [
                'delegate' => 'CoreMainMenuDelegate',
                'init' => 'mobile_init',
                'method' => 'mobile_view',
                'displaydata' => [
                    'title' => 'pluginname',
                    'icon' => 'fas-headphones',
                ],
                'priority' => 0,
                'ptrenabled' => false,
            ],
        ],
        'lang' => [
            ['pluginname', 'local_readassist'],
            ['app_intro', 'local_readassist'],
            ['app_player', 'local_readassist'],
            ['app_playerhelp', 'local_readassist'],
            ['app_speechno', 'local_readassist'],
            ['app_speechyes', 'local_readassist'],
            ['app_spacing', 'local_readassist'],
            ['app_tint', 'local_readassist'],
            ['app_display', 'local_readassist'],
            ['app_offline', 'local_readassist'],
        ],
    ],
];
