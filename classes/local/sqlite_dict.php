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

use local_readassist\policy\resolver;
use SQLite3;
use Throwable;

/**
 * Read-only word lookup in the dictionary packs.
 *
 * A pack is one SQLite file per language, built by {@see pack_builder}. Lookups open it read-only, so any number of
 * requests can read a pack at once, also while a rebuild writes the next version to a separate file.
 *
 * @package    local_readassist
 * @author     Fliega
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class sqlite_dict {
    /** @var int Longest word, in characters, that a lookup accepts. */
    public const MAX_WORD = 64;

    /** @var int Most base forms returned for one word. */
    private const MAX_BASEFORMS = 5;

    /** @var SQLite3[] Open packs of this request, keyed by language. */
    private static array $connections = [];

    /**
     * Whether this server can read dictionary packs.
     *
     * @return bool
     */
    public static function is_supported(): bool {
        return class_exists(SQLite3::class);
    }

    /**
     * Returns the file of the pack for a language.
     *
     * @param string $lang Moodle language code.
     * @return string Absolute path, which may not exist.
     */
    public static function pack_path(string $lang): string {
        return resolver::get_dictionary_dir() . '/' . $lang . '.sqlite';
    }

    /**
     * Finds the installed pack that serves a language: the exact code first, then its main language.
     *
     * @param string $lang Moodle language code, such as de_ch.
     * @return string|null Language code of the pack, or null when none is installed.
     */
    public static function pack_for_language(string $lang): ?string {
        $lang = resolver::clean_language($lang);
        if ($lang === '') {
            return null;
        }
        foreach (array_unique([$lang, explode('_', $lang)[0]]) as $candidate) {
            if (is_readable(self::pack_path($candidate))) {
                return $candidate;
            }
        }
        return null;
    }

    /**
     * Normalises a word the way packs store their keys.
     *
     * @param string $word Word as selected on the page.
     * @return string Lower case word without surrounding punctuation, or '' when it is not a word.
     */
    public static function normalise(string $word): string {
        $word = trim((string)preg_replace('/^[^\p{L}\p{N}]+|[^\p{L}\p{N}]+$/u', '', trim($word)));
        if ($word === '' || preg_match('/\s/u', $word) || \core_text::strlen($word) > self::MAX_WORD) {
            return '';
        }
        return \core_text::strtolower($word);
    }

    /**
     * Looks a word up. Inflected forms resolve to their base form, such as studying to study.
     *
     * @param string $word Word to look up.
     * @param string $lang Moodle language code.
     * @return array|null Query, pack language, headword, base forms and entries; null when the word is not found.
     */
    public static function lookup(string $word, string $lang): ?array {
        $key = self::normalise($word);
        $pack = self::pack_for_language($lang);
        if ($key === '' || $pack === null) {
            return null;
        }
        $db = self::connect($pack);
        if (!$db) {
            return null;
        }

        $baseforms = [];
        $stmt = $db->prepare('SELECT lemma FROM lemmas WHERE form = :form ORDER BY lemma LIMIT ' . self::MAX_BASEFORMS);
        $stmt->bindValue(':form', $key, SQLITE3_TEXT);
        $result = $stmt->execute();
        while ($row = $result->fetchArray(SQLITE3_ASSOC)) {
            if (\core_text::strtolower((string)$row['lemma']) !== $key) {
                $baseforms[] = (string)$row['lemma'];
            }
        }
        $stmt->close();

        $entries = self::entries($db, $key);
        foreach ($entries ? [] : $baseforms as $baseform) {
            $entries = self::entries($db, \core_text::strtolower($baseform));
            if ($entries) {
                break;
            }
        }
        if (!$entries) {
            return null;
        }
        $headword = $entries[0]['word'];

        return [
            'query' => $key,
            'lang' => $pack,
            'headword' => $headword,
            'baseforms' => array_values(array_diff($baseforms, [$headword])),
            'entries' => $entries,
        ];
    }

    /**
     * Returns the build details stored in a pack.
     *
     * @param string $lang Language code of the pack.
     * @return array Name => value, empty when the pack cannot be read.
     */
    public static function info(string $lang): array {
        $db = self::connect($lang);
        if (!$db) {
            return [];
        }
        $meta = [];
        $result = $db->query('SELECT name, value FROM meta');
        while ($row = $result->fetchArray(SQLITE3_ASSOC)) {
            $meta[(string)$row['name']] = (string)$row['value'];
        }
        return $meta;
    }

    /**
     * Closes the open packs, for example before a pack file is replaced or deleted.
     *
     * @return void
     */
    public static function close_all(): void {
        foreach (self::$connections as $db) {
            $db->close();
        }
        self::$connections = [];
    }

    /**
     * Reads the entries stored under a key.
     *
     * @param SQLite3 $db Open pack.
     * @param string $key Lower case word.
     * @return array List of entries.
     */
    private static function entries(SQLite3 $db, string $key): array {
        $stmt = $db->prepare('SELECT word, pos, ipa, syllables, senses, synonyms FROM entries WHERE wordkey = :key ORDER BY seq');
        $stmt->bindValue(':key', $key, SQLITE3_TEXT);
        $result = $stmt->execute();
        $entries = [];
        while ($row = $result->fetchArray(SQLITE3_ASSOC)) {
            $entries[] = [
                'word' => (string)$row['word'],
                'pos' => (string)$row['pos'],
                'ipa' => (string)$row['ipa'],
                'syllables' => self::decode_list((string)$row['syllables']),
                'senses' => self::decode_list((string)$row['senses']),
                'synonyms' => self::decode_list((string)$row['synonyms']),
            ];
        }
        $stmt->close();
        return $entries;
    }

    /**
     * Decodes a JSON list stored in a pack.
     *
     * @param string $json JSON text.
     * @return array The list, or an empty list when the text is not one.
     */
    private static function decode_list(string $json): array {
        $list = json_decode($json, true);
        return is_array($list) ? array_values($list) : [];
    }

    /**
     * Opens a pack read-only, once per request.
     *
     * @param string $lang Language code of the pack.
     * @return SQLite3|null Null when the pack is missing, unreadable or of another format.
     */
    private static function connect(string $lang): ?SQLite3 {
        if (isset(self::$connections[$lang])) {
            return self::$connections[$lang];
        }
        $path = self::pack_path($lang);
        if (!self::is_supported() || !is_readable($path)) {
            return null;
        }
        try {
            $db = new SQLite3($path, SQLITE3_OPEN_READONLY);
            $db->enableExceptions(true);
            $db->busyTimeout(200);
            $format = $db->querySingle("SELECT value FROM meta WHERE name = 'format'");
            if ((int)$format !== pack_builder::FORMAT) {
                $db->close();
                return null;
            }
        } catch (Throwable $e) {
            debugging('ReadAssist cannot open the dictionary pack ' . $lang . ': ' . $e->getMessage(), DEBUG_DEVELOPER);
            return null;
        }
        self::$connections[$lang] = $db;
        return $db;
    }
}
