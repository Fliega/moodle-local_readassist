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

use advanced_testcase;
use local_readassist\policy\resolver;
use moodle_exception;

#[\PHPUnit\Framework\Attributes\CoversClass(pack_builder::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(sqlite_dict::class)]
/**
 * Tests for building dictionary packs and looking words up in them.
 *
 * @package    local_readassist
 * @author     Fliega
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \local_readassist\local\pack_builder
 * @covers     \local_readassist\local\sqlite_dict
 */
final class pack_builder_test extends advanced_testcase {
    /**
     * Skips the tests when the server cannot read SQLite files.
     *
     * @return void
     */
    protected function setUp(): void {
        parent::setUp();
        if (!sqlite_dict::is_supported()) {
            $this->markTestSkipped('The PHP sqlite3 extension is not enabled.');
        }
        $this->resetAfterTest();
        make_writable_directory(resolver::get_dictionary_dir());
    }

    /**
     * Closes the packs opened by a test.
     *
     * @return void
     */
    protected function tearDown(): void {
        sqlite_dict::close_all();
        parent::tearDown();
    }

    /**
     * Returns the sample source, gzip compressed, in a temporary folder.
     *
     * @return string Path of the file.
     */
    private function sample_source(): string {
        $path = make_request_directory() . '/sample.jsonl.gz';
        file_put_contents($path, gzencode((string)file_get_contents(__DIR__ . '/../fixtures/wiktextract_sample.jsonl')));
        return $path;
    }

    /**
     * A build keeps the entries of the language and maps inflected forms to their base form.
     *
     * @return void
     */
    public function test_build_and_lookup(): void {
        $progress = [];
        $builder = new pack_builder('en', function ($counts) use (&$progress): void {
            $progress[] = $counts;
        });
        $counts = $builder->build($this->sample_source(), sqlite_dict::pack_path('en'), ['sourcename' => 'Sample']);

        $this->assertSame(3, $counts->entries);
        $this->assertSame(8, $counts->lines);
        $this->assertFileExists(sqlite_dict::pack_path('en'));
        $this->assertFileDoesNotExist(sqlite_dict::pack_path('en') . '.part');
        $this->assertArrayHasKey('en', resolver::get_installed_dictionaries());

        $result = sqlite_dict::lookup('Study', 'en');
        $this->assertSame('study', $result['headword']);
        $this->assertCount(2, $result['entries']);
        $verb = $result['entries'][0];
        $this->assertSame('verb', $verb['pos']);
        $this->assertSame('/ˈstʌdi/', $verb['ipa']);
        $this->assertSame(['stud', 'y'], $verb['syllables']);
        $this->assertSame('To acquire knowledge on a subject.', $verb['senses'][0]['gloss']);
        $this->assertSame('I study French every evening.', $verb['senses'][0]['example']);
        $this->assertSame(['learn', 'examine'], $verb['synonyms']);
        $this->assertSame('noun', $result['entries'][1]['pos']);

        // Inflected forms, from the forms list and from form-of entries.
        $this->assertSame('study', sqlite_dict::lookup('studying', 'en')['headword']);
        $this->assertSame('study', sqlite_dict::lookup('studies', 'en')['headword']);
        $this->assertSame('study', sqlite_dict::lookup('“Studied,”', 'en')['headword']);
        // Redirect pages.
        $this->assertSame('study', sqlite_dict::lookup('studdy', 'en')['headword']);

        // Hyphenation written as one string, and the IPA after a sound without one.
        $color = sqlite_dict::lookup('color', 'en')['entries'][0];
        $this->assertSame(['col', 'or'], $color['syllables']);
        $this->assertSame('/ˈkʌlɚ/', $color['ipa']);

        // Other languages, entries without definitions and unknown words are not found.
        $this->assertNull(sqlite_dict::lookup('Haus', 'en'));
        $this->assertNull(sqlite_dict::lookup('colour', 'en'));
        $this->assertNull(sqlite_dict::lookup('unknown', 'en'));
        $this->assertNull(sqlite_dict::lookup('two words', 'en'));
        $this->assertNull(sqlite_dict::lookup('study', 'fr'));

        // Regional variants use the pack of their main language.
        $this->assertSame('en', sqlite_dict::pack_for_language('en_us'));
        $this->assertSame('en', sqlite_dict::lookup('study', 'en_us')['lang']);

        $info = sqlite_dict::info('en');
        $this->assertSame('3', $info['entries']);
        $this->assertSame('en', $info['langcode']);
        $this->assertSame('Sample', $info['sourcename']);
        $this->assertEquals(pack_builder::FORMAT, $info['format']);
    }

    /**
     * A file that is not wiktextract data fails and leaves the installed pack alone.
     *
     * @return void
     */
    public function test_invalid_source_keeps_pack(): void {
        $target = sqlite_dict::pack_path('en');
        (new pack_builder('en'))->build($this->sample_source(), $target);
        $size = filesize($target);

        $junk = make_request_directory() . '/junk.jsonl';
        file_put_contents($junk, "hello\nworld\n");
        try {
            (new pack_builder('en'))->build($junk, $target);
            $this->fail('A file without word entries must be refused.');
        } catch (moodle_exception $e) {
            $this->assertSame('packsourceinvalid', $e->errorcode);
        }
        $this->assertSame($size, filesize($target));
        $this->assertFileDoesNotExist($target . '.part');
        $this->assertSame('study', sqlite_dict::lookup('study', 'en')['headword']);
    }

    /**
     * A source that unpacks to more than the limit is refused and leaves nothing behind.
     *
     * @return void
     */
    public function test_source_size_limit(): void {
        $target = sqlite_dict::pack_path('en');
        $size = filesize(__DIR__ . '/../fixtures/wiktextract_sample.jsonl');
        try {
            (new pack_builder('en', null, $size - 1))->build($this->sample_source(), $target);
            $this->fail('A source over the limit must be refused.');
        } catch (moodle_exception $e) {
            $this->assertSame('packsourcetoolarge', $e->errorcode);
        }
        $this->assertFileDoesNotExist($target);
        $this->assertFileDoesNotExist($target . '.part');

        $this->assertSame(3, (new pack_builder('en', null, $size))->build($this->sample_source(), $target)->entries);
    }

    /**
     * A line without an end is not read into memory as a whole.
     *
     * @return void
     */
    public function test_line_length_limit(): void {
        $path = make_request_directory() . '/line.jsonl.gz';
        $handle = gzopen($path, 'wb1');
        for ($written = 0; $written <= pack_builder::MAX_LINE; $written += 1048576) {
            gzwrite($handle, str_repeat('a', 1048576));
        }
        gzclose($handle);

        $target = sqlite_dict::pack_path('en');
        try {
            (new pack_builder('en'))->build($path, $target);
            $this->fail('An overlong line must be refused.');
        } catch (moodle_exception $e) {
            $this->assertSame('packsourcelinetoolong', $e->errorcode);
        }
        $this->assertFileDoesNotExist($target . '.part');
    }

    /**
     * A source without entries of the language fails.
     *
     * @return void
     */
    public function test_source_without_language(): void {
        $this->expectException(moodle_exception::class);
        $this->expectExceptionMessage(get_string('packsourceempty', 'local_readassist', 'fr'));
        (new pack_builder('fr'))->build($this->sample_source(), sqlite_dict::pack_path('fr'));
    }

    /**
     * A missing source fails.
     *
     * @return void
     */
    public function test_missing_source(): void {
        $this->expectException(moodle_exception::class);
        $this->expectExceptionMessage(get_string('packsourceunreadable', 'local_readassist'));
        (new pack_builder('en'))->build('/nonexistent/file.jsonl.gz', sqlite_dict::pack_path('en'));
    }

    /**
     * Words are normalised the way packs store them.
     *
     * @return void
     */
    public function test_normalise(): void {
        $this->assertSame('study', sqlite_dict::normalise(' (Study!) '));
        $this->assertSame("don't", sqlite_dict::normalise("Don't"));
        $this->assertSame('straße', sqlite_dict::normalise('Straße'));
        $this->assertSame('', sqlite_dict::normalise('...'));
        $this->assertSame('', sqlite_dict::normalise('two words'));
        $this->assertSame('', sqlite_dict::normalise(str_repeat('a', sqlite_dict::MAX_WORD + 1)));
    }
}
