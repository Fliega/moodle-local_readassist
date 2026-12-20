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
 * Uninstall steps for ReadAssist.
 *
 * @package    local_readassist
 * @author     Fliega
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

/**
 * Removes the dictionary packs and user preferences that live outside the plugin tables.
 *
 * @return bool
 */
function xmldb_local_readassist_uninstall(): bool {
    global $CFG, $DB;

    $DB->delete_records('user_preferences', ['name' => \local_readassist\policy\resolver::PREF_LANG]);

    $dir = $CFG->dataroot . '/' . \local_readassist\policy\resolver::DATAROOT_DIR;
    if (is_dir($dir)) {
        remove_dir($dir);
    }

    return true;
}
