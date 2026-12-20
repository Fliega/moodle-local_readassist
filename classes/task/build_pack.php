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

use core\lock\lock_config;
use core\task\adhoc_task;
use local_readassist\local\pack_builder;
use local_readassist\local\pack_manager;
use local_readassist\local\sqlite_dict;
use local_readassist\policy\resolver;
use stdClass;
use Throwable;

/**
 * Downloads Wiktionary data and builds the dictionary pack of one language.
 *
 * A failed build leaves the installed pack in place and records the reason in the build status, where the control
 * centre shows it. The task is not retried by itself: the administrator starts it again once the cause is fixed.
 *
 * @package    local_readassist
 * @author     Fliega
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class build_pack extends adhoc_task {
    /**
     * Returns the name of the task.
     *
     * @return string
     */
    public function get_name(): string {
        return get_string('task_buildpack', 'local_readassist');
    }

    /**
     * Runs the build.
     *
     * @return void
     */
    public function execute(): void {
        $data = $this->get_custom_data();
        $lang = resolver::clean_language((string)($data->lang ?? ''));
        if ($lang === '') {
            mtrace('ReadAssist: build request without a language, skipped.');
            return;
        }

        $factory = lock_config::get_lock_factory('local_readassist_pack');
        $lock = $factory->get_lock($lang, 0);
        if (!$lock) {
            mtrace('ReadAssist: the ' . $lang . ' dictionary pack is already being built.');
            return;
        }
        try {
            $this->run($lang, $data);
        } finally {
            $lock->release();
        }
    }

    /**
     * Downloads or picks up the source, builds the pack and records the outcome.
     *
     * @param string $lang Language code of the pack.
     * @param stdClass $data Build request.
     * @return void
     */
    private function run(string $lang, stdClass $data): void {
        $sourcename = (string)($data->sourcename ?? '');
        $url = (string)($data->url ?? '');
        $source = '';
        $deletesource = $url !== '' || !empty($data->deletefile);
        try {
            if ($url !== '') {
                pack_manager::set_status($lang, pack_manager::STATE_DOWNLOADING, ['source' => $sourcename]);
                mtrace('ReadAssist: downloading ' . $url);
                $source = pack_manager::download($url, $lang, function (int $done, int $total) use ($lang): void {
                    $percent = $total > 0 ? (int)floor($done * 100 / $total) : 0;
                    pack_manager::set_status($lang, pack_manager::STATE_DOWNLOADING, [
                        'progress' => $percent,
                        'message' => display_size($done) . ($total > 0 ? ' / ' . display_size($total) : ''),
                    ]);
                });
            } else {
                $source = pack_manager::get_import_path((string)$data->file);
            }

            pack_manager::set_status($lang, pack_manager::STATE_BUILDING);
            mtrace('ReadAssist: building the ' . $lang . ' dictionary pack');
            $builder = new pack_builder((string)$data->langcode, function (stdClass $counts) use ($lang): void {
                pack_manager::set_status($lang, pack_manager::STATE_BUILDING, ['progress' => $counts->entries]);
            });
            make_writable_directory(resolver::get_dictionary_dir());
            $counts = $builder->build($source, sqlite_dict::pack_path($lang), [
                'lang' => $lang,
                'sourcename' => $sourcename,
                'sourceid' => (string)($data->sourceid ?? ''),
                'sourceurl' => $url,
            ]);

            pack_manager::set_status($lang, pack_manager::STATE_DONE, ['progress' => $counts->entries]);
            mtrace('ReadAssist: ' . $counts->entries . ' entries and ' . $counts->forms . ' word forms written.');
        } catch (Throwable $e) {
            pack_manager::set_status($lang, pack_manager::STATE_FAILED, ['message' => $e->getMessage()]);
            mtrace('ReadAssist: the ' . $lang . ' dictionary pack could not be built: ' . $e->getMessage());
        } finally {
            if ($deletesource && $source !== '' && file_exists($source)) {
                unlink($source);
            }
        }
    }
}
