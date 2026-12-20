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

namespace local_readassist\privacy;

use core_privacy\local\metadata\collection;
use core_privacy\local\request\writer;
use local_readassist\policy\resolver;

/**
 * Privacy provider.
 *
 * The plugin tables hold no user ids: policies and pronunciation rules belong to contexts, and usage counters are
 * anonymous totals per course and day. Study notes, flashcards and voice settings stay in the user's browser. The only
 * personal data on the server is the reading language a user picks, kept as a user preference.
 *
 * @package    local_readassist
 * @author     Fliega
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class provider implements
    \core_privacy\local\metadata\provider,
    \core_privacy\local\request\user_preference_provider {
    /**
     * Describes the personal data the plugin stores.
     *
     * @param collection $collection Collection to add to.
     * @return collection
     */
    public static function get_metadata(collection $collection): collection {
        $collection->add_user_preference(resolver::PREF_LANG, 'privacy:metadata:preference:lang');
        return $collection;
    }

    /**
     * Exports the user's ReadAssist preferences.
     *
     * @param int $userid User id.
     * @return void
     */
    public static function export_user_preferences(int $userid): void {
        $lang = get_user_preferences(resolver::PREF_LANG, null, $userid);
        if ($lang === null || $lang === '') {
            return;
        }
        writer::export_user_preference(
            'local_readassist',
            resolver::PREF_LANG,
            $lang,
            get_string('privacy:metadata:preference:lang', 'local_readassist')
        );
    }
}
