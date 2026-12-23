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
use core\task\manager as task_manager;
use local_readassist\policy\resolver;
use local_readassist\task\build_pack;
use local_readassist\task\sync_dictionaries;
use moodle_exception;

#[\PHPUnit\Framework\Attributes\CoversClass(pack_catalog::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(pack_manager::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(build_pack::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(sync_dictionaries::class)]
/**
 * Tests for the dictionary pack catalogue, build requests and tasks.
 *
 * @package    local_readassist
 * @author     Fliega
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \local_readassist\local\pack_catalog
 * @covers     \local_readassist\local\pack_manager
 * @covers     \local_readassist\task\build_pack
 * @covers     \local_readassist\task\sync_dictionaries
 */
final class pack_manager_test extends advanced_testcase {
    /**
     * Resets the site after each test and keeps the catalogue offline.
     *
     * @return void
     */
    protected function setUp(): void {
        parent::setUp();
        $this->resetAfterTest();
        set_config('manifesturl', '', 'local_readassist');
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
     * The bundled catalogue is valid and lists English.
     *
     * @return void
     */
    public function test_bundled_catalog(): void {
        $catalog = pack_catalog::get_catalog();
        $this->assertArrayHasKey('en-simple', $catalog);
        $this->assertArrayHasKey('de', $catalog);
        foreach ($catalog as $source) {
            $this->assertNotSame('', resolver::clean_language($source->lang));
            $this->assertMatchesRegularExpression('~^https://kaikki\.org/~', $source->url);
        }
    }

    /**
     * Invalid catalogue entries are left out, and a fetched catalogue overrides the bundled one.
     *
     * @return void
     */
    public function test_parse_manifest_and_cache(): void {
        $json = json_encode(['packs' => [
            [
                'id' => 'de', 'lang' => 'de', 'langcode' => 'de', 'name' => 'German mirror',
                'url' => 'https://example.com/de.jsonl.gz',
            ],
            ['id' => 'bad-url', 'lang' => 'fr', 'url' => 'ftp://example.com/fr.jsonl.gz'],
            ['id' => 'bad-lang', 'lang' => 'not a language', 'url' => 'https://example.com/x.jsonl.gz'],
            ['id' => '', 'lang' => 'it', 'url' => 'https://example.com/it.jsonl.gz'],
            'not an entry',
        ]]);
        $parsed = pack_catalog::parse_manifest($json);
        $this->assertSame(['de'], array_keys($parsed));
        $this->assertSame('de', $parsed['de']->langcode);
        $this->assertSame([], pack_catalog::parse_manifest('not json'));

        set_config('manifesturl', 'https://example.com/catalogue.json', 'local_readassist');
        set_config('manifestcache', $json, 'local_readassist');
        set_config('manifestfetched', time(), 'local_readassist');
        $catalog = pack_catalog::get_catalog();
        $this->assertSame('German mirror', $catalog['de']->name);
        $this->assertArrayHasKey('en-simple', $catalog);

        // Changing the URL drops the cached copy.
        pack_catalog::save_settings('', false);
        $this->assertSame('', pack_catalog::get_manifest_url());
        $this->assertFalse(get_config('local_readassist', 'manifestcache'));
        $this->assertFalse(pack_catalog::is_autosync_enabled());
    }

    /**
     * Defaults apply while the settings were never saved.
     *
     * @return void
     */
    public function test_setting_defaults(): void {
        unset_config('manifesturl', 'local_readassist');
        unset_config('autosync', 'local_readassist');
        $this->assertSame(pack_catalog::DEFAULT_MANIFEST_URL, pack_catalog::get_manifest_url());
        $this->assertTrue(pack_catalog::is_autosync_enabled());
    }

    /**
     * A catalogue install queues one task and blocks a second request for the language.
     *
     * @return void
     */
    public function test_queue_catalog(): void {
        pack_manager::queue_catalog('en-simple');

        $tasks = task_manager::get_adhoc_tasks(build_pack::class);
        $this->assertCount(1, $tasks);
        $data = reset($tasks)->get_custom_data();
        $this->assertSame('en', $data->lang);
        $this->assertSame('en', $data->langcode);
        $this->assertSame('en-simple', $data->sourceid);
        $this->assertStringEndsWith('simple-extract.jsonl.gz', $data->url);
        $this->assertSame(pack_manager::STATE_QUEUED, pack_manager::get_status('en')->state);
        $this->assertTrue(pack_manager::is_busy('en'));

        try {
            pack_manager::queue_catalog('en');
            $this->fail('A second build of the same language must be refused.');
        } catch (moodle_exception $e) {
            $this->assertSame('packbusy', $e->errorcode);
        }

        $this->expectException(moodle_exception::class);
        pack_manager::queue_catalog('missing');
    }

    /**
     * A build that stopped reporting progress no longer blocks a new one.
     *
     * @return void
     */
    public function test_stale_build_is_not_busy(): void {
        pack_manager::set_status('de', pack_manager::STATE_BUILDING, ['progress' => 10]);
        $this->assertTrue(pack_manager::is_busy('de'));
        $status = json_decode(get_config('local_readassist', 'packstatus_de'));
        $status->timeupdated = time() - 4 * HOURSECS;
        set_config('packstatus_de', json_encode($status), 'local_readassist');
        $this->assertFalse(pack_manager::is_busy('de'));
    }

    /**
     * Requests with bad input are refused.
     *
     * @return void
     */
    public function test_queue_build_validation(): void {
        $cases = [
            ['', 'en', ['url' => 'https://example.com/a.jsonl.gz']],
            ['en', 'not a code', ['url' => 'https://example.com/a.jsonl.gz']],
            ['en', 'en', []],
            ['en', 'en', ['url' => 'https://example.com/a.jsonl.gz', 'file' => 'a.jsonl.gz']],
            ['en', 'en', ['url' => 'file:///etc/passwd']],
            ['en', 'en', ['url' => 'http://example.com/a.jsonl.gz']],
            ['en', 'en', ['file' => '../../config.php']],
            ['en', 'en', ['file' => 'missing.jsonl.gz']],
        ];
        foreach ($cases as [$lang, $langcode, $origin]) {
            try {
                pack_manager::queue_build($lang, $langcode, 'Test', $origin);
                $this->fail('Request must be refused: ' . json_encode([$lang, $langcode, $origin]));
            } catch (moodle_exception $e) {
                $this->assertNotEmpty($e->errorcode);
            }
        }
        $this->assertSame([], task_manager::get_adhoc_tasks(build_pack::class));
    }

    /**
     * Only full https addresses are sources, and a redirect must not lead away from https.
     *
     * @return void
     */
    public function test_https_only(): void {
        $this->assertTrue(pack_manager::is_valid_url('https://example.com/a.jsonl.gz'));
        $this->assertFalse(pack_manager::is_valid_url('http://example.com/a.jsonl.gz'));
        $this->assertFalse(pack_manager::is_valid_url('https://localhost'));

        $this->assertTrue(pack_manager::is_secure_response(['url' => 'https://example.com/a.jsonl.gz']));
        $this->assertFalse(pack_manager::is_secure_response(['url' => 'http://example.com/a.jsonl.gz']));

        $this->expectException(moodle_exception::class);
        $this->expectExceptionMessage(get_string('packinvalidurl', 'local_readassist'));
        pack_manager::download('http://example.com/a.jsonl.gz', 'en');
    }

    /**
     * A download is stopped when it gets too large, whether or not the server announced the size.
     *
     * @return void
     */
    public function test_download_limits(): void {
        $problem = null;
        $reported = [];
        $report = pack_manager::progress_reporter(function (int $done, int $total) use (&$reported): void {
            $reported[] = [$done, $total];
        }, make_request_directory(), $problem);
        $this->assertSame(0, $report(null, 0, 1000));
        $this->assertNull($problem);
        $this->assertSame([[1000, 0]], $reported);

        $this->assertSame(1, $report(null, 0, pack_manager::MAX_DOWNLOAD + 1));
        $this->assertSame('packsourcetoolarge', $problem->errorcode);
        $problem = null;
        $this->assertSame(1, $report(null, pack_manager::MAX_DOWNLOAD + 1, 0));
        $this->assertSame('packsourcetoolarge', $problem->errorcode);

        $this->assertNull(pack_manager::space_problem(false));
        $this->assertNull(pack_manager::space_problem((float)pack_manager::MIN_FREE));
        $this->assertSame('packdiskfull', pack_manager::space_problem(pack_manager::MIN_FREE - 1.0)->errorcode);
    }

    /**
     * A catalogue URL saved with http is not read any more, and the dictionary packs tab says why.
     *
     * @return void
     */
    public function test_insecure_catalog_url(): void {
        $this->setAdminUser();
        $warning = get_string('manifesturlinsecure', 'local_readassist');
        $this->assertTrue(pack_catalog::is_manifest_url_valid());
        $this->assertStringNotContainsString($warning, \local_readassist\output\cockpit::packs('', ''));

        set_config('manifesturl', 'http://example.com/catalogue.json', 'local_readassist');
        set_config('manifestfetched', time(), 'local_readassist');
        set_config('manifestcache', json_encode(['packs' => [
            ['id' => 'xx-old', 'lang' => 'de', 'url' => 'https://example.com/de.jsonl.gz'],
        ]]), 'local_readassist');
        $this->assertFalse(pack_catalog::is_manifest_url_valid());
        $this->assertArrayNotHasKey('xx-old', pack_catalog::get_catalog());
        $this->assertStringContainsString($warning, \local_readassist\output\cockpit::packs('', ''));
    }

    /**
     * Source file names and import paths are checked.
     *
     * @return void
     */
    public function test_import_files(): void {
        $dir = pack_manager::get_import_dir(true);
        file_put_contents($dir . '/words.jsonl.gz', 'x');
        file_put_contents($dir . '/notes.txt', 'x');
        file_put_contents($dir . '/.download-en-1.jsonl.gz', 'x');

        $this->assertSame(['words.jsonl.gz'], array_keys(pack_manager::list_import_files()));
        $this->assertSame($dir . '/words.jsonl.gz', pack_manager::get_import_path('words.jsonl.gz'));
        $this->assertTrue(pack_manager::is_source_name('Data.JSONL'));
        $this->assertFalse(pack_manager::is_source_name('.hidden.jsonl'));
        $this->assertFalse(pack_manager::is_source_name('pack.sqlite'));

        $this->expectException(moodle_exception::class);
        pack_manager::get_import_path('notes.txt');
    }

    /**
     * The build task turns a dropped file into an installed pack, which the monthly task leaves alone.
     *
     * @return void
     */
    public function test_build_task_from_import_file(): void {
        if (!sqlite_dict::is_supported()) {
            $this->markTestSkipped('The PHP sqlite3 extension is not enabled.');
        }
        $dir = pack_manager::get_import_dir(true);
        copy(__DIR__ . '/../fixtures/wiktextract_sample.jsonl', $dir . '/sample.jsonl');

        pack_manager::queue_build('en', 'en', 'sample.jsonl', ['file' => 'sample.jsonl']);
        ob_start();
        $this->runAdhocTasks(build_pack::class);
        ob_end_clean();

        $status = pack_manager::get_status('en');
        $this->assertSame(pack_manager::STATE_DONE, $status->state);
        $this->assertSame(3, $status->progress);
        $this->assertFileExists($dir . '/sample.jsonl');
        $this->assertSame('study', sqlite_dict::lookup('studying', 'en')['headword']);
        $this->assertSame('', sqlite_dict::info('en')['sourceurl']);

        $this->assertFalse(pack_manager::queue_rebuild('en'));
        ob_start();
        (new sync_dictionaries())->execute();
        ob_end_clean();
        $this->assertSame([], task_manager::get_adhoc_tasks(build_pack::class));

        pack_manager::delete_pack('en');
        $this->assertFileDoesNotExist(sqlite_dict::pack_path('en'));
        $this->assertNull(pack_manager::get_status('en'));
    }

    /**
     * An uploaded source is removed after its build, also when the build fails.
     *
     * @return void
     */
    public function test_build_task_failure_is_recorded(): void {
        $dir = pack_manager::get_import_dir(true);
        file_put_contents($dir . '/upload-1-bad.jsonl', "not json\n");

        pack_manager::queue_build('en', 'en', 'bad.jsonl', ['file' => 'upload-1-bad.jsonl', 'deletefile' => true]);
        ob_start();
        $this->runAdhocTasks(build_pack::class);
        ob_end_clean();

        $status = pack_manager::get_status('en');
        $this->assertSame(pack_manager::STATE_FAILED, $status->state);
        $this->assertNotSame('', $status->message);
        $this->assertFileDoesNotExist($dir . '/upload-1-bad.jsonl');
        $this->assertFalse(pack_manager::is_busy('en'));
    }

    /**
     * The monthly task queues a rebuild of packs installed from a URL.
     *
     * @return void
     */
    public function test_sync_queues_url_packs(): void {
        if (!sqlite_dict::is_supported()) {
            $this->markTestSkipped('The PHP sqlite3 extension is not enabled.');
        }
        make_writable_directory(resolver::get_dictionary_dir());
        (new pack_builder('en'))->build(__DIR__ . '/../fixtures/wiktextract_sample.jsonl', sqlite_dict::pack_path('en'), [
            'sourcename' => 'Sample',
            'sourceurl' => 'https://example.com/sample.jsonl.gz',
        ]);

        set_config('autosync', 0, 'local_readassist');
        ob_start();
        (new sync_dictionaries())->execute();
        ob_end_clean();
        $this->assertSame([], task_manager::get_adhoc_tasks(build_pack::class));

        set_config('autosync', 1, 'local_readassist');
        ob_start();
        (new sync_dictionaries())->execute();
        ob_end_clean();
        $tasks = task_manager::get_adhoc_tasks(build_pack::class);
        $this->assertCount(1, $tasks);
        $this->assertSame('https://example.com/sample.jsonl.gz', reset($tasks)->get_custom_data()->url);
    }

    /**
     * A pack installed from an http address stays installed, and the monthly task shows why it is not rebuilt.
     *
     * @return void
     */
    public function test_sync_reports_insecure_source(): void {
        if (!sqlite_dict::is_supported()) {
            $this->markTestSkipped('The PHP sqlite3 extension is not enabled.');
        }
        make_writable_directory(resolver::get_dictionary_dir());
        (new pack_builder('en'))->build(__DIR__ . '/../fixtures/wiktextract_sample.jsonl', sqlite_dict::pack_path('en'), [
            'sourcename' => 'Sample',
            'sourceurl' => 'http://example.com/sample.jsonl.gz',
        ]);

        ob_start();
        (new sync_dictionaries())->execute();
        $log = (string)ob_get_clean();

        $message = get_string('packinvalidurl', 'local_readassist');
        $this->assertStringContainsString($message, $log);
        $this->assertSame([], task_manager::get_adhoc_tasks(build_pack::class));
        $this->assertSame(pack_manager::STATE_FAILED, pack_manager::get_status('en')->state);
        $this->assertSame($message, pack_manager::get_status('en')->message);
        $this->assertSame('study', sqlite_dict::lookup('study', 'en')['headword']);
    }
}
