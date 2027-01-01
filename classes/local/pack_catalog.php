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

use curl;
use local_readassist\policy\resolver;
use moodle_exception;
use stdClass;

/**
 * Catalogue of dictionary sources: the list bundled with the plugin, optionally updated from a catalogue URL.
 *
 * The catalogue only names where open Wiktionary data can be downloaded. Packs are always built on this server.
 *
 * @package    local_readassist
 * @author     Fliega
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class pack_catalog {
    /** @var string Catalogue that the plugin reads when no other catalogue URL is set or it cannot be fetched. */
    public const DEFAULT_MANIFEST_URL = 'https://raw.githubusercontent.com/Fliega/moodle-local_readassist/main/dictionaries.json';

    /** @var int Seconds a fetched catalogue is kept. */
    private const MANIFEST_TTL = DAYSECS;

    /** @var int Largest catalogue accepted, in bytes. */
    private const MANIFEST_MAX = 5 * 1024 * 1024;

    /** @var int Seconds to wait before trying a catalogue URL again after it failed. */
    private const MANIFEST_RETRY = HOURSECS;

    /**
     * Returns the catalogue of known sources: the remote catalogue when it can be read, over the bundled one.
     *
     * @param bool $fetch Whether the remote catalogue may be fetched now when the cached copy is old.
     * @return stdClass[] Keyed by source id, each with id, lang, langcode, name, edition, url, sourcemb and note.
     */
    public static function get_catalog(bool $fetch = true): array {
        global $CFG;
        $catalog = self::parse_manifest((string)file_get_contents($CFG->dirroot . '/local/readassist/dictionaries.json'));
        return array_replace($catalog, self::get_remote_catalog($fetch));
    }

    /**
     * Returns one catalogue source.
     *
     * @param string $id Source id.
     * @return stdClass
     * @throws moodle_exception When the source is not in the catalogue.
     */
    public static function get_source(string $id): stdClass {
        $catalog = self::get_catalog(false);
        if (!isset($catalog[$id])) {
            throw new moodle_exception('packunknownsource', 'local_readassist');
        }
        return $catalog[$id];
    }

    /**
     * Returns the catalogue URL set by the administrator.
     *
     * @return string URL, or '' to use the bundled catalogue only.
     */
    public static function get_manifest_url(): string {
        $url = get_config('local_readassist', 'manifesturl');
        return $url === false ? self::DEFAULT_MANIFEST_URL : trim((string)$url);
    }

    /**
     * Whether the catalogue URL set by the administrator can be used. Older settings can hold an http address.
     *
     * @return bool
     */
    public static function is_manifest_url_valid(): bool {
        $url = self::get_manifest_url();
        return $url === '' || pack_manager::is_valid_url($url);
    }

    /**
     * Whether installed packs are rebuilt from their source every month.
     *
     * @return bool
     */
    public static function is_autosync_enabled(): bool {
        $value = get_config('local_readassist', 'autosync');
        return $value === false || !empty($value);
    }

    /**
     * Saves the catalogue URL and the monthly rebuild setting.
     *
     * @param string $url Catalogue URL, or '' for the bundled catalogue only.
     * @param bool $autosync Whether to rebuild installed packs every month.
     * @return void
     */
    public static function save_settings(string $url, bool $autosync): void {
        $url = trim($url);
        if ($url !== self::get_manifest_url()) {
            unset_config('manifestcache', 'local_readassist');
            unset_config('manifestfetched', 'local_readassist');
        }
        set_config('manifesturl', $url, 'local_readassist');
        set_config('autosync', $autosync ? 1 : 0, 'local_readassist');
    }

    /**
     * Parses and validates a catalogue.
     *
     * @param string $json Catalogue JSON.
     * @return stdClass[] Valid sources keyed by id. Invalid sources are left out.
     */
    public static function parse_manifest(string $json): array {
        $data = json_decode($json, true);
        $sources = [];
        foreach (is_array($data['packs'] ?? null) ? $data['packs'] : [] as $pack) {
            if (!is_array($pack)) {
                continue;
            }
            $id = clean_param((string)($pack['id'] ?? ''), PARAM_ALPHANUMEXT);
            $lang = resolver::clean_language((string)($pack['lang'] ?? ''));
            $langcode = pack_manager::clean_langcode((string)($pack['langcode'] ?? $lang));
            $url = (string)($pack['url'] ?? '');
            if ($id === '' || $lang === '' || $langcode === '' || !pack_manager::is_valid_url($url)) {
                continue;
            }
            $sources[$id] = (object)[
                'id' => $id,
                'lang' => $lang,
                'langcode' => $langcode,
                'name' => clean_param((string)($pack['name'] ?? $lang), PARAM_TEXT),
                'edition' => clean_param((string)($pack['edition'] ?? ''), PARAM_TEXT),
                'url' => $url,
                'sourcemb' => max(0, (int)($pack['sourcemb'] ?? 0)),
                'note' => clean_param((string)($pack['note'] ?? ''), PARAM_TEXT),
            ];
        }
        return $sources;
    }

    /**
     * Returns the remote catalogue, fetched at most once a day.
     *
     * @param bool $fetch Whether it may be fetched now.
     * @return stdClass[] Sources keyed by id, empty when no remote catalogue is available.
     */
    private static function get_remote_catalog(bool $fetch): array {
        $url = self::get_manifest_url();
        if ($url === '' || !self::is_manifest_url_valid()) {
            return [];
        }
        $cached = (string)get_config('local_readassist', 'manifestcache');
        $fetched = (int)get_config('local_readassist', 'manifestfetched');
        $age = time() - $fetched;
        $due = $cached === '' ? $age > self::MANIFEST_RETRY : $age > self::MANIFEST_TTL;
        if ($fetch && $due) {
            $curl = new curl();
            $json = $curl->get($url, [], pack_manager::VERIFY + [
                'CURLOPT_TIMEOUT' => 10,
                'CURLOPT_CONNECTTIMEOUT' => 5,
                'CURLOPT_NOPROGRESS' => 0,
                'CURLOPT_PROGRESSFUNCTION' => fn($handle, $total, $done): int => max($total, $done) > self::MANIFEST_MAX ? 1 : 0,
            ]);
            $info = $curl->get_info();
            $ok = !$curl->get_errno() && (int)($info['http_code'] ?? 0) === 200 && pack_manager::is_secure_response($info);
            if ($ok && self::parse_manifest((string)$json)) {
                $cached = (string)$json;
                set_config('manifestcache', $cached, 'local_readassist');
            }
            set_config('manifestfetched', time(), 'local_readassist');
        }
        return self::parse_manifest($cached);
    }
}
