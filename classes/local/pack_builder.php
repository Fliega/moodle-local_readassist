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

use moodle_exception;
use SQLite3;
use SQLite3Stmt;
use stdClass;
use Throwable;

/**
 * Builds a dictionary pack from Wiktionary data extracted by wiktextract, as published on kaikki.org.
 *
 * The source is a JSON Lines file, gzip compressed or not, with one word entry per line. It is read line by line, so
 * even the largest dumps never sit in memory. Entries of the chosen language are written to a new SQLite file in
 * batched transactions. Only when the build has finished does the file replace the installed pack, in one rename, so
 * readers always see either the old pack or the new one.
 *
 * @package    local_readassist
 * @author     Fliega
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class pack_builder {
    /** @var int Pack file format. Lookups refuse packs of another format. */
    public const FORMAT = 1;

    /** @var int Rows written per transaction. */
    private const BATCH = 5000;

    /** @var int Source lines read between two progress reports. */
    private const PROGRESS_EVERY = 25000;

    /** @var int Longest source line accepted, in bytes. */
    public const MAX_LINE = 16 * 1024 * 1024;

    /** @var int Most bytes read from a source, counted after unpacking. The largest known source has about 25 GB. */
    public const MAX_SOURCE = 100 * 1024 * 1024 * 1024;

    /** @var int Bytes read at once. */
    private const CHUNK = 65536;

    /** @var int Most senses kept per entry. */
    private const MAX_SENSES = 12;

    /** @var int Longest definition or example kept, in characters. */
    private const MAX_TEXT = 400;

    /** @var int Most synonyms kept per entry. */
    private const MAX_SYNONYMS = 12;

    /** @var int Longest IPA transcription kept, in characters. */
    private const MAX_IPA = 80;

    /** @var string[] Form tags that mark table headings and templates rather than real word forms. */
    private const SKIP_FORM_TAGS = ['table-tags', 'inflection-template', 'class', 'romanization', 'auxiliary', 'dummy-tag'];

    /** @var SQLite3|null Pack being written. */
    private ?SQLite3 $db = null;

    /** @var SQLite3Stmt[] Prepared insert statements. */
    private array $stmts = [];

    /** @var int Rows written in the open transaction. */
    private int $pending = 0;

    /** @var array Counters: lines, words, entries, forms. */
    private array $counts = [];

    /** @var string Wiktionary language code of the entries to keep. */
    private string $langcode;

    /** @var callable|null Progress callback. */
    private $progress;

    /** @var int Most bytes read from the source. */
    private int $maxsource;

    /** @var int Bytes read from the source so far. */
    private int $bytes = 0;

    /** @var string Folder the pack is written to. */
    private string $dir = '';

    /**
     * Creates a builder for one language.
     *
     * @param string $langcode Wiktionary language code of the entries to keep, such as en or de.
     * @param callable|null $progress Called with the counters now and then while the build runs.
     * @param int $maxsource Most bytes read from the source, counted after unpacking.
     */
    public function __construct(string $langcode, ?callable $progress = null, int $maxsource = self::MAX_SOURCE) {
        $this->langcode = $langcode;
        $this->progress = $progress;
        $this->maxsource = $maxsource;
    }

    /**
     * Builds a pack.
     *
     * @param string $source JSON Lines file, gzip compressed or not.
     * @param string $target Pack file to create or replace.
     * @param array $meta Extra build details to store in the pack, name => value.
     * @return stdClass Counters: lines, words, entries and forms.
     * @throws moodle_exception When the source cannot be read, is too large or holds no entry of the language, or when
     *     the disk is almost full.
     */
    public function build(string $source, string $target, array $meta = []): stdClass {
        if (!sqlite_dict::is_supported()) {
            throw new moodle_exception('packsnosqlite', 'local_readassist');
        }
        $handle = is_readable($source) ? gzopen($source, 'rb') : false;
        if ($handle === false) {
            throw new moodle_exception('packsourceunreadable', 'local_readassist');
        }

        $partial = $target . '.part';
        $this->dir = dirname($target);
        $this->bytes = 0;
        $this->counts = ['lines' => 0, 'words' => 0, 'entries' => 0, 'forms' => 0];
        try {
            $this->open($partial);
            $this->read($handle);
            $this->finish($meta);
            if ($this->counts['words'] === 0) {
                throw new moodle_exception('packsourceinvalid', 'local_readassist');
            }
            if ($this->counts['entries'] === 0) {
                throw new moodle_exception('packsourceempty', 'local_readassist', '', $this->langcode);
            }
            sqlite_dict::close_all();
            if (!rename($partial, $target)) {
                throw new moodle_exception('packwritefailed', 'local_readassist');
            }
        } catch (Throwable $e) {
            $this->close();
            if (file_exists($partial)) {
                unlink($partial);
            }
            throw $e;
        } finally {
            gzclose($handle);
        }
        return (object)$this->counts;
    }

    /**
     * Creates the new pack file and its tables.
     *
     * @param string $path File to create.
     * @return void
     */
    private function open(string $path): void {
        if (file_exists($path)) {
            unlink($path);
        }
        $this->db = new SQLite3($path, SQLITE3_OPEN_READWRITE | SQLITE3_OPEN_CREATE);
        $this->db->enableExceptions(true);
        // The file is not in use until the build has finished, so a crash only loses the partial file.
        $this->db->exec('PRAGMA journal_mode = OFF');
        $this->db->exec('PRAGMA synchronous = OFF');
        $this->db->exec('PRAGMA temp_store = MEMORY');
        $this->db->exec('PRAGMA cache_size = -65536');
        $this->db->exec('CREATE TABLE meta (name TEXT PRIMARY KEY, value TEXT NOT NULL) WITHOUT ROWID');
        $this->db->exec('CREATE TABLE entries (wordkey TEXT NOT NULL, seq INTEGER NOT NULL, word TEXT NOT NULL,
            pos TEXT NOT NULL, ipa TEXT NOT NULL, syllables TEXT NOT NULL, senses TEXT NOT NULL, synonyms TEXT NOT NULL,
            PRIMARY KEY (wordkey, seq)) WITHOUT ROWID');
        $this->db->exec('CREATE TABLE lemmas (form TEXT NOT NULL, lemma TEXT NOT NULL,
            PRIMARY KEY (form, lemma)) WITHOUT ROWID');

        $this->stmts = [
            'entry' => $this->db->prepare('INSERT INTO entries (wordkey, seq, word, pos, ipa, syllables, senses, synonyms)
                VALUES (:key, (SELECT COUNT(1) FROM entries WHERE wordkey = :key), :word, :pos, :ipa, :syllables, :senses,
                :synonyms)'),
            'lemma' => $this->db->prepare('INSERT OR IGNORE INTO lemmas (form, lemma) VALUES (:form, :lemma)'),
            'meta' => $this->db->prepare('INSERT OR REPLACE INTO meta (name, value) VALUES (:name, :value)'),
        ];
        $this->pending = 0;
        $this->db->exec('BEGIN');
    }

    /**
     * Reads the source line by line and writes the entries of the language.
     *
     * @param resource $handle Open gzip stream.
     * @return void
     * @throws moodle_exception When the source or one of its lines is too large.
     */
    private function read($handle): void {
        $needle = '"' . $this->langcode . '"';
        while (($line = $this->read_line($handle)) !== null) {
            $this->counts['lines']++;
            if ($this->counts['lines'] % self::PROGRESS_EVERY === 0 && $this->progress) {
                ($this->progress)((object)$this->counts);
            }
            // Skip other languages before paying for the JSON decoding.
            if (strpos($line, $needle) === false && strpos($line, '"lang_code"') !== false) {
                continue;
            }
            $data = json_decode($line, true);
            if (!is_array($data) || (!isset($data['word']) && !isset($data['redirect']))) {
                continue;
            }
            $this->counts['words']++;
            $this->add($data);
        }
    }

    /**
     * Reads one line of the source.
     *
     * A small file can unpack to any size, so the length of a line and of the whole source are limited.
     *
     * @param resource $handle Open gzip stream.
     * @return string|null Null at the end of the source.
     * @throws moodle_exception When the source or the line is too large.
     */
    private function read_line($handle): ?string {
        $line = '';
        while (($part = gzgets($handle, self::CHUNK)) !== false) {
            $line .= $part;
            $this->bytes += strlen($part);
            if ($this->bytes > $this->maxsource) {
                throw new moodle_exception('packsourcetoolarge', 'local_readassist', '', display_size($this->maxsource));
            }
            if (strlen($line) > self::MAX_LINE) {
                throw new moodle_exception('packsourcelinetoolong', 'local_readassist', '', display_size(self::MAX_LINE));
            }
            if (str_ends_with($part, "\n")) {
                break;
            }
        }
        return $line === '' ? null : $line;
    }

    /**
     * Adds one source record to the pack.
     *
     * @param array $data Decoded wiktextract record.
     * @return void
     */
    private function add(array $data): void {
        $langcode = (string)($data['lang_code'] ?? '');
        if ($langcode !== '' && $langcode !== $this->langcode) {
            return;
        }
        if (isset($data['redirect'], $data['title'])) {
            $this->add_lemma((string)$data['title'], (string)$data['redirect']);
            return;
        }
        $word = trim((string)$data['word']);
        $key = sqlite_dict::normalise($word);
        if ($key === '') {
            return;
        }

        [$senses, $baseforms] = $this->senses($data['senses'] ?? []);
        foreach ($baseforms as $baseform) {
            $this->add_lemma($key, $baseform);
        }
        if (!$senses) {
            return;
        }
        foreach ($this->forms($data['forms'] ?? [], $key) as $form) {
            $this->add_lemma($form, $word);
        }

        $stmt = $this->stmts['entry'];
        $stmt->bindValue(':key', $key, SQLITE3_TEXT);
        $stmt->bindValue(':word', $word, SQLITE3_TEXT);
        $stmt->bindValue(':pos', \core_text::substr((string)($data['pos'] ?? ''), 0, 32), SQLITE3_TEXT);
        $stmt->bindValue(':ipa', $this->ipa($data['sounds'] ?? []), SQLITE3_TEXT);
        $stmt->bindValue(':syllables', $this->json($this->syllables($data)), SQLITE3_TEXT);
        $stmt->bindValue(':senses', $this->json($senses), SQLITE3_TEXT);
        $stmt->bindValue(':synonyms', $this->json($this->synonyms($data, $word)), SQLITE3_TEXT);
        $stmt->execute();
        $stmt->reset();
        $this->counts['entries']++;
        $this->written();
    }

    /**
     * Collects the definitions of an entry and the base forms its senses point to.
     *
     * @param mixed $senses Senses of the record.
     * @return array [definitions, base forms]. Each definition has gloss and example.
     */
    private function senses($senses): array {
        $definitions = [];
        $baseforms = [];
        foreach (is_array($senses) ? $senses : [] as $sense) {
            if (!is_array($sense)) {
                continue;
            }
            $pointers = $this->pointers($sense);
            array_push($baseforms, ...$pointers);
            $glosses = $sense['glosses'] ?? [];
            if ($pointers || !is_array($glosses) || !$glosses || in_array('no-gloss', $sense['tags'] ?? [], true)) {
                continue;
            }
            if (count($definitions) < self::MAX_SENSES) {
                $definitions[] = [
                    'gloss' => $this->text((string)end($glosses)),
                    'example' => $this->text((string)($sense['examples'][0]['text'] ?? '')),
                ];
            }
        }
        return [$definitions, array_unique($baseforms)];
    }

    /**
     * Returns the words a sense points to as its base form or main spelling.
     *
     * @param array $sense Sense of the record.
     * @return string[]
     */
    private function pointers(array $sense): array {
        $words = [];
        foreach (array_merge((array)($sense['form_of'] ?? []), (array)($sense['alt_of'] ?? [])) as $pointer) {
            if (is_array($pointer) && !empty($pointer['word'])) {
                $words[] = (string)$pointer['word'];
            }
        }
        return $words;
    }

    /**
     * Returns the inflected forms of an entry that can be looked up as single words.
     *
     * @param mixed $forms Forms of the record.
     * @param string $key Lower case headword.
     * @return string[] Lower case forms.
     */
    private function forms($forms, string $key): array {
        $result = [];
        foreach (is_array($forms) ? $forms : [] as $form) {
            if (!is_array($form) || array_intersect(self::SKIP_FORM_TAGS, $form['tags'] ?? [])) {
                continue;
            }
            $value = sqlite_dict::normalise((string)($form['form'] ?? ''));
            if ($value !== '' && $value !== $key && $value !== '-') {
                $result[$value] = $value;
            }
        }
        return array_values($result);
    }

    /**
     * Returns the first IPA transcription of an entry.
     *
     * @param mixed $sounds Sounds of the record.
     * @return string
     */
    private function ipa($sounds): string {
        foreach (is_array($sounds) ? $sounds : [] as $sound) {
            if (!empty($sound['ipa']) && is_string($sound['ipa'])) {
                return \core_text::substr(trim($sound['ipa']), 0, self::MAX_IPA);
            }
        }
        return '';
    }

    /**
     * Returns the syllables of an entry, from whichever hyphenation field the Wiktionary edition uses.
     *
     * @param array $data Decoded record.
     * @return string[]
     */
    private function syllables(array $data): array {
        $parts = [];
        if (!empty($data['hyphenations'][0]['parts']) && is_array($data['hyphenations'][0]['parts'])) {
            $parts = $data['hyphenations'][0]['parts'];
        } else if (!empty($data['hyphenation'])) {
            $hyphenation = $data['hyphenation'];
            $parts = is_array($hyphenation) ? (array)reset($hyphenation) : preg_split('/[‧·\-]/u', (string)$hyphenation);
        }
        $parts = array_values(array_filter(array_map(fn($part) => trim((string)$part), $parts), 'strlen'));
        return count($parts) > 1 ? array_slice($parts, 0, 16) : [];
    }

    /**
     * Returns the synonyms of an entry, from the entry and from its senses.
     *
     * @param array $data Decoded record.
     * @param string $word Headword, left out of its own synonyms.
     * @return string[]
     */
    private function synonyms(array $data, string $word): array {
        $lists = [$data['synonyms'] ?? []];
        foreach ($data['senses'] ?? [] as $sense) {
            $lists[] = $sense['synonyms'] ?? [];
        }
        $synonyms = [];
        foreach ($lists as $list) {
            foreach (is_array($list) ? $list : [] as $item) {
                $synonym = trim((string)($item['word'] ?? ''));
                if ($synonym !== '' && $synonym !== $word && \core_text::strlen($synonym) <= sqlite_dict::MAX_WORD) {
                    $synonyms[$synonym] = $synonym;
                }
                if (count($synonyms) >= self::MAX_SYNONYMS) {
                    return array_values($synonyms);
                }
            }
        }
        return array_values($synonyms);
    }

    /**
     * Records that a word form belongs to a base form.
     *
     * @param string $form Word form, any case.
     * @param string $lemma Base form as written in the dictionary.
     * @return void
     */
    private function add_lemma(string $form, string $lemma): void {
        $form = sqlite_dict::normalise($form);
        $lemma = trim($lemma);
        if ($form === '' || $lemma === '' || \core_text::strlen($lemma) > sqlite_dict::MAX_WORD) {
            return;
        }
        $stmt = $this->stmts['lemma'];
        $stmt->bindValue(':form', $form, SQLITE3_TEXT);
        $stmt->bindValue(':lemma', $lemma, SQLITE3_TEXT);
        $stmt->execute();
        $stmt->reset();
        $this->counts['forms']++;
        $this->written();
    }

    /**
     * Commits the open transaction once it holds a full batch.
     *
     * @return void
     * @throws moodle_exception When the disk is almost full.
     */
    private function written(): void {
        if (++$this->pending >= self::BATCH) {
            $this->db->exec('COMMIT');
            $this->db->exec('BEGIN');
            $this->pending = 0;
            if ($problem = pack_manager::space_problem(@disk_free_space($this->dir))) {
                throw $problem;
            }
        }
    }

    /**
     * Stores the build details, commits and closes the pack.
     *
     * @param array $meta Extra build details.
     * @return void
     */
    private function finish(array $meta): void {
        $meta = [
            'format' => self::FORMAT,
            'langcode' => $this->langcode,
            'built' => time(),
            'entries' => $this->counts['entries'],
            'forms' => $this->counts['forms'],
        ] + $meta;
        foreach ($meta as $name => $value) {
            $this->stmts['meta']->bindValue(':name', (string)$name, SQLITE3_TEXT);
            $this->stmts['meta']->bindValue(':value', (string)$value, SQLITE3_TEXT);
            $this->stmts['meta']->execute();
            $this->stmts['meta']->reset();
        }
        $this->db->exec('COMMIT');
        $this->close();
    }

    /**
     * Closes the pack being written.
     *
     * @return void
     */
    private function close(): void {
        foreach ($this->stmts as $stmt) {
            $stmt->close();
        }
        $this->stmts = [];
        if ($this->db) {
            $this->db->close();
            $this->db = null;
        }
    }

    /**
     * Cleans and shortens a definition or example.
     *
     * @param string $text Source text.
     * @return string
     */
    private function text(string $text): string {
        $text = trim((string)preg_replace('/\s+/u', ' ', $text));
        if (\core_text::strlen($text) > self::MAX_TEXT) {
            $text = rtrim(\core_text::substr($text, 0, self::MAX_TEXT - 1)) . '…';
        }
        return $text;
    }

    /**
     * Encodes a list for storage.
     *
     * @param array $list List to encode.
     * @return string JSON.
     */
    private function json(array $list): string {
        return (string)json_encode($list, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE);
    }
}
