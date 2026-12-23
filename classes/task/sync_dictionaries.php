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

namespace local_readassist\task;

use core\task\scheduled_task;
use local_readassist\local\pack_catalog;
use local_readassist\local\pack_manager;
use local_readassist\policy\resolver;
use moodle_exception;

/**
 * Rebuilds the installed dictionary packs from their source every month, so they follow Wiktionary.
 *
 * Packs built from an uploaded or dropped file have no source to fetch again and are left alone.
 *
 * @package    local_readassist
 * @author     Fliega
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class sync_dictionaries extends scheduled_task {
    /**
     * Returns the name of the task.
     *
     * @return string
     */
    public function get_name(): string {
        return get_string('task_syncdictionaries', 'local_readassist');
    }

    /**
     * Queues a rebuild of every installed pack that was built from a URL.
     *
     * @return void
     */
    public function execute(): void {
        if (!pack_catalog::is_autosync_enabled()) {
            mtrace('ReadAssist: monthly dictionary updates are off.');
            return;
        }
        foreach (array_keys(resolver::get_installed_dictionaries()) as $lang) {
            try {
                $queued = pack_manager::queue_rebuild($lang);
                mtrace('ReadAssist: ' . $lang . ($queued ? ' rebuild queued.' : ' was built from a file, skipped.'));
            } catch (moodle_exception $e) {
                if ($e->errorcode === 'packinvalidurl') {
                    // The source has to be changed by hand, so the reason is shown with the pack as well.
                    pack_manager::set_status($lang, pack_manager::STATE_FAILED, ['message' => $e->getMessage()]);
                }
                mtrace('ReadAssist: ' . $lang . ' skipped: ' . $e->getMessage());
            }
        }
    }
}
