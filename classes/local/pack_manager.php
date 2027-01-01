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

namespace local_readassist\local;

use core\task\manager as task_manager;
use curl;
use local_readassist\policy\resolver;
use local_readassist\task\build_pack;
use moodle_exception;
use stdClass;
use stored_file;

/**
 * Manages dictionary packs: the catalogue of sources, build requests, build status, downloads and removal.
 *
 * Packs are never downloaded ready-made. Moodle downloads open Wiktionary data and builds each pack itself in an ad hoc
 * task, see {@see build_pack}. Sites without internet access drop or upload the source file instead.
 *
 * @package    local_readassist
 * @author     Fliega
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class pack_manager {
    /** @var array Options of every request: Moodle accepts any certificate unless it is told to check them. */
    public const VERIFY = ['CURLOPT_SSL_VERIFYPEER' => 1, 'CURLOPT_SSL_VERIFYHOST' => 2];

    /** @var string Build waits for its turn in the task queue. */
    public const STATE_QUEUED = 'queued';

    /** @var string Source is downloading. */
    public const STATE_DOWNLOADING = 'downloading';

    /** @var string Pack is being built. */
    public const STATE_BUILDING = 'building';

    /** @var string Last build finished. */
    public const STATE_DONE = 'done';

    /** @var string Last build failed. */
    public const STATE_FAILED = 'failed';

    /** @var int Seconds without progress after which a running build counts as stopped. */
    private const STALE_AFTER = 3 * HOURSECS;

    /** @var int Free disk space wanted per byte of download: the download, the pack and room to spare. */
    private const SPACE_FACTOR = 3;

    /** @var int Largest download accepted, in bytes. The largest known source has about 3 GB. */
    public const MAX_DOWNLOAD = 20 * 1024 * 1024 * 1024;

    /** @var int Free disk space that downloads and builds leave untouched, in bytes. */
    public const MIN_FREE = 500 * 1024 * 1024;

    /** @var string[] File extensions accepted as sources. */
    public const SOURCE_EXTENSIONS = ['.jsonl.gz', '.jsonl', '.json.gz'];

    /**
     * Returns the build status of a language.
     *
     * @param string $lang Language code of the pack.
     * @return stdClass|null With state, message, progress, source and timeupdated; null when nothing was built yet.
     */
    public static function get_status(string $lang): ?stdClass {
        $json = get_config('local_readassist', 'packstatus_' . $lang);
        $status = $json ? json_decode((string)$json) : null;
        return $status instanceof stdClass ? $status : null;
    }

    /**
     * Records the build status of a language.
     *
     * @param string $lang Language code of the pack.
     * @param string $state One of the STATE_ constants.
     * @param array $details Extra details: message, progress, source.
     * @return void
     */
    public static function set_status(string $lang, string $state, array $details = []): void {
        $previous = self::get_status($lang);
        $status = [
            'state' => $state,
            'message' => (string)($details['message'] ?? ''),
            'progress' => (int)($details['progress'] ?? 0),
            'source' => (string)($details['source'] ?? ($previous->source ?? '')),
            'timeupdated' => time(),
        ];
        set_config('packstatus_' . $lang, json_encode($status), 'local_readassist');
    }

    /**
     * Whether a build of a language is queued or running.
     *
     * @param string $lang Language code of the pack.
     * @return bool
     */
    public static function is_busy(string $lang): bool {
        $status = self::get_status($lang);
        if (!$status || !in_array($status->state, [self::STATE_QUEUED, self::STATE_DOWNLOADING, self::STATE_BUILDING], true)) {
            return false;
        }
        // A queued build waits for cron, so only a running build can go stale.
        return $status->state === self::STATE_QUEUED || time() - (int)$status->timeupdated < self::STALE_AFTER;
    }

    /**
     * Queues the build of a catalogue source.
     *
     * @param string $id Source id.
     * @return void
     */
    public static function queue_catalog(string $id): void {
        $source = pack_catalog::get_source($id);
        self::queue_build($source->lang, $source->langcode, $source->name, ['url' => $source->url, 'sourceid' => $source->id]);
    }

    /**
     * Queues a pack build.
     *
     * @param string $lang Moodle language code of the pack.
     * @param string $langcode Wiktionary language code of the entries to keep.
     * @param string $sourcename Name of the source, shown to administrators.
     * @param array $origin Either url (download) or file (a file in the import folder), plus optional sourceid and
     *     deletefile (remove the file after the build).
     * @return void
     * @throws moodle_exception When the input is invalid or a build of the language is already queued or running.
     */
    public static function queue_build(string $lang, string $langcode, string $sourcename, array $origin): void {
        $lang = resolver::clean_language($lang);
        $langcode = self::clean_langcode($langcode);
        $url = (string)($origin['url'] ?? '');
        $file = (string)($origin['file'] ?? '');
        if ($lang === '' || $langcode === '' || ($url === '') === ($file === '')) {
            throw new moodle_exception('packinvalidrequest', 'local_readassist');
        }
        if ($url !== '' && !self::is_valid_url($url)) {
            throw new moodle_exception('packinvalidurl', 'local_readassist');
        }
        if ($file !== '') {
            self::get_import_path($file);
        }
        if (self::is_busy($lang)) {
            throw new moodle_exception('packbusy', 'local_readassist');
        }

        $task = new build_pack();
        $task->set_custom_data((object)[
            'lang' => $lang,
            'langcode' => $langcode,
            'sourcename' => clean_param($sourcename, PARAM_TEXT),
            'sourceid' => clean_param((string)($origin['sourceid'] ?? ''), PARAM_ALPHANUMEXT),
            'url' => $url,
            'file' => $file,
            'deletefile' => !empty($origin['deletefile']),
        ]);
        self::set_status($lang, self::STATE_QUEUED, ['source' => $sourcename]);
        task_manager::queue_adhoc_task($task, true);
    }

    /**
     * Queues a build requested with the own source form: a URL, an uploaded file or a file in the import folder.
     *
     * @param stdClass $data Data of {@see \local_readassist\form\pack_source_form}.
     * @param int $userid User who uploaded the file, for the draft area.
     * @return void
     */
    public static function queue_from_form(stdClass $data, int $userid): void {
        $lang = (string)$data->lang;
        $langcode = trim((string)($data->langcode ?? '')) ?: explode('_', $lang)[0];
        if ($data->sourcetype === 'url') {
            $url = trim((string)$data->url);
            self::queue_build($lang, $langcode, $url, ['url' => $url]);
            return;
        }
        if ($data->sourcetype === 'import') {
            $name = (string)$data->importfile;
            self::queue_build($lang, $langcode, $name, ['file' => $name]);
            return;
        }

        $files = get_file_storage()->get_area_files(
            \context_user::instance($userid)->id,
            'user',
            'draft',
            (int)$data->sourcefile,
            'id DESC',
            false
        );
        $file = reset($files);
        if (!$file) {
            throw new moodle_exception('packimportmissing', 'local_readassist');
        }
        $name = self::store_upload($file);
        try {
            self::queue_build($lang, $langcode, $file->get_filename(), ['file' => $name, 'deletefile' => true]);
        } catch (moodle_exception $e) {
            unlink(self::get_import_dir() . '/' . $name);
            throw $e;
        }
    }

    /**
     * Queues a rebuild of an installed pack from the source it was built from.
     *
     * @param string $lang Language code of the pack.
     * @return bool False when the pack was built from a file and cannot be rebuilt by itself.
     */
    public static function queue_rebuild(string $lang): bool {
        $meta = sqlite_dict::info($lang);
        $url = (string)($meta['sourceurl'] ?? '');
        if ($url === '' || empty($meta['langcode'])) {
            return false;
        }
        self::queue_build($lang, $meta['langcode'], (string)($meta['sourcename'] ?? $url), [
            'url' => $url,
            'sourceid' => (string)($meta['sourceid'] ?? ''),
        ]);
        return true;
    }

    /**
     * Removes an installed pack and its build status.
     *
     * @param string $lang Language code of the pack.
     * @return void
     */
    public static function delete_pack(string $lang): void {
        $lang = resolver::clean_language($lang);
        if ($lang === '' || self::is_busy($lang)) {
            throw new moodle_exception('packbusy', 'local_readassist');
        }
        sqlite_dict::close_all();
        $path = sqlite_dict::pack_path($lang);
        if (file_exists($path)) {
            unlink($path);
        }
        unset_config('packstatus_' . $lang, 'local_readassist');
    }

    /**
     * Returns the folder where administrators drop source files, and where uploads wait for their build.
     *
     * @param bool $create Whether to create the folder.
     * @return string Absolute path.
     */
    public static function get_import_dir(bool $create = false): string {
        global $CFG;
        $dir = $CFG->dataroot . '/' . resolver::DATAROOT_DIR . '/import';
        if ($create) {
            make_writable_directory($dir);
        }
        return $dir;
    }

    /**
     * Lists the source files in the import folder.
     *
     * @return stdClass[] Keyed by file name, each with name, size and timemodified.
     */
    public static function list_import_files(): array {
        $dir = self::get_import_dir();
        $files = [];
        foreach (is_dir($dir) ? scandir($dir) : [] as $name) {
            if (self::is_source_name($name) && is_file($dir . '/' . $name)) {
                $files[$name] = (object)[
                    'name' => $name,
                    'size' => (int)filesize($dir . '/' . $name),
                    'timemodified' => (int)filemtime($dir . '/' . $name),
                ];
            }
        }
        ksort($files);
        return $files;
    }

    /**
     * Returns the full path of a file in the import folder.
     *
     * @param string $name File name, without folders.
     * @return string Absolute path.
     * @throws moodle_exception When the name is not a source file in the import folder.
     */
    public static function get_import_path(string $name): string {
        $path = self::get_import_dir() . '/' . $name;
        if ($name !== basename($name) || !self::is_source_name($name) || !is_file($path)) {
            throw new moodle_exception('packimportmissing', 'local_readassist');
        }
        return $path;
    }

    /**
     * Moves an uploaded source file into the import folder.
     *
     * @param stored_file $file Uploaded file.
     * @return string Name of the file in the import folder.
     */
    public static function store_upload(stored_file $file): string {
        $original = clean_param($file->get_filename(), PARAM_FILE);
        if (!self::is_source_name($original)) {
            throw new moodle_exception('packuploadtype', 'local_readassist');
        }
        $name = 'upload-' . time() . '-' . random_string(6) . '-' . $original;
        $file->copy_content_to(self::get_import_dir(true) . '/' . $name);
        return $name;
    }

    /**
     * Downloads a source file into the import folder.
     *
     * @param string $url Source URL.
     * @param string $lang Language code of the pack, used in the file name.
     * @param callable|null $progress Called with the bytes downloaded so far, at most every few seconds.
     * @return string Absolute path of the downloaded file.
     * @throws moodle_exception When the download fails or is too large, or the disk is too full.
     */
    public static function download(string $url, string $lang, ?callable $progress = null): string {
        if (!self::is_valid_url($url)) {
            throw new moodle_exception('packinvalidurl', 'local_readassist');
        }
        $dir = self::get_import_dir(true);
        self::check_space($url, $dir);

        $path = $dir . '/.download-' . $lang . '-' . time() . (str_ends_with($url, '.gz') ? '.jsonl.gz' : '.jsonl');
        $curl = new curl();
        $problem = null;
        $result = $curl->download_one($url, null, self::VERIFY + [
            'filepath' => $path,
            'CURLOPT_FOLLOWLOCATION' => 1,
            'CURLOPT_MAXREDIRS' => 5,
            'CURLOPT_CONNECTTIMEOUT' => 30,
            'CURLOPT_TIMEOUT' => 12 * HOURSECS,
            'CURLOPT_NOPROGRESS' => 0,
            'CURLOPT_PROGRESSFUNCTION' => self::progress_reporter($progress, $dir, $problem),
        ]);
        $info = $curl->get_info();
        $code = (int)($info['http_code'] ?? 0);
        if (!$problem && !self::is_secure_response($info)) {
            $problem = new moodle_exception('packinvalidurl', 'local_readassist');
        }
        if ($problem || $result !== true || $code !== 200 || !is_file($path) || filesize($path) === 0) {
            if (file_exists($path)) {
                unlink($path);
            }
            if ($problem) {
                throw $problem;
            }
            $reason = is_string($result) && $result !== '' ? $result : 'HTTP ' . $code;
            throw new moodle_exception('packdownloadfailed', 'local_readassist', '', s($reason));
        }
        return $path;
    }

    /**
     * Stops a download early when the data folder has too little free space for it.
     *
     * @param string $url Source URL.
     * @param string $dir Folder the file is saved in.
     * @return void
     * @throws moodle_exception When the disk is too full.
     */
    private static function check_space(string $url, string $dir): void {
        $curl = new curl();
        $curl->head($url, self::VERIFY + [
            'CURLOPT_FOLLOWLOCATION' => 1,
            'CURLOPT_MAXREDIRS' => 5,
            'CURLOPT_TIMEOUT' => 30,
        ]);
        $length = (int)($curl->get_info()['download_content_length'] ?? -1);
        $free = @disk_free_space($dir);
        if ($length > 0 && $free !== false && $free < $length * self::SPACE_FACTOR) {
            throw new moodle_exception('packnospace', 'local_readassist', '', (object)[
                'needed' => display_size($length * self::SPACE_FACTOR),
                'free' => display_size((int)$free),
            ]);
        }
    }

    /**
     * Whether an answer came from an https address, also after redirects.
     *
     * @param array $info Details of the request from curl.
     * @return bool True as well when the request was not made, so that the error of the request is reported.
     */
    public static function is_secure_response(array $info): bool {
        $url = (string)($info['url'] ?? '');
        return $url === '' || stripos($url, 'https://') === 0;
    }

    /**
     * Returns the reason to stop writing when the disk is almost full.
     *
     * @param float|false $free Free bytes, or false when unknown.
     * @return moodle_exception|null
     */
    public static function space_problem(float|false $free): ?moodle_exception {
        if ($free === false || $free >= self::MIN_FREE) {
            return null;
        }
        return new moodle_exception('packdiskfull', 'local_readassist', '', display_size(self::MIN_FREE));
    }

    /**
     * Creates the curl progress function of a download.
     *
     * It stops downloads that are too large or fill the disk, whatever size the server announced, and runs the progress
     * callback at most every ten seconds.
     *
     * @param callable|null $progress Called with the bytes downloaded and the total, when known.
     * @param string $dir Folder the file is saved in.
     * @param moodle_exception|null $problem Set to the reason when the download is stopped.
     * @return callable Curl progress function.
     */
    public static function progress_reporter(?callable $progress, string $dir, ?moodle_exception &$problem): callable {
        $lastreport = 0;
        $lastcheck = 0;
        return function ($handle, $total, $done) use ($progress, $dir, &$problem, &$lastreport, &$lastcheck): int {
            if (max($total, $done) > self::MAX_DOWNLOAD) {
                $problem = new moodle_exception('packsourcetoolarge', 'local_readassist', '', display_size(self::MAX_DOWNLOAD));
            } else if (time() !== $lastcheck) {
                $lastcheck = time();
                $problem = self::space_problem(@disk_free_space($dir));
            }
            if ($problem) {
                return 1;
            }
            if ($progress && $done > 0 && time() - $lastreport >= 10) {
                $lastreport = time();
                $progress((int)$done, (int)$total);
            }
            return 0;
        };
    }

    /**
     * Whether a URL can be used as a source: a full https address, so that nobody can change the data on its way.
     *
     * The site's HTTP security settings are applied when the file is downloaded, so that the catalogue still shows on
     * servers that cannot resolve or reach the source.
     *
     * @param string $url URL to check.
     * @return bool
     */
    public static function is_valid_url(string $url): bool {
        return (bool)preg_match('~^https://[^\s/?#]+\.[^\s/?#]+~i', $url) && clean_param($url, PARAM_URL) === $url;
    }

    /**
     * Whether a file name has a source file extension.
     *
     * @param string $name File name.
     * @return bool
     */
    public static function is_source_name(string $name): bool {
        if ($name === '' || $name[0] === '.') {
            return false;
        }
        foreach (self::SOURCE_EXTENSIONS as $extension) {
            if (str_ends_with(strtolower($name), $extension)) {
                return true;
            }
        }
        return false;
    }

    /**
     * Normalises a Wiktionary language code.
     *
     * @param string $code Code such as en, de or zh.
     * @return string Lower case code, or '' when it is not one.
     */
    public static function clean_langcode(string $code): string {
        $code = strtolower(trim($code));
        return preg_match('/^[a-z]{2,3}(-[a-z0-9]{2,8})*$/', $code) ? $code : '';
    }
}
