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
use moodle_exception;

#[\PHPUnit\Framework\Attributes\CoversClass(pack_catalog::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(pack_manager::class)]
/**
 * Real downloads from a small https server on this computer, whose certificate nobody vouches for.
 *
 * @package    local_readassist
 * @author     Fliega
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \local_readassist\local\pack_catalog
 * @covers     \local_readassist\local\pack_manager
 */
final class download_test extends advanced_testcase {
    /** @var string What the server sends. */
    private const ANSWER = '{"packs": [{"id": "xx-own", "lang": "de", "url": "https://example.com/de.jsonl.gz"}]}';

    /** @var resource|null The server. */
    private $process = null;

    /** @var array Its input and output. */
    private array $pipes = [];

    /** @var string File with the certificate and its key. */
    private string $certificate;

    /** @var string Address of the server. */
    private string $url;

    /**
     * Starts the server with a new certificate.
     *
     * @return void
     */
    protected function setUp(): void {
        parent::setUp();
        $this->resetAfterTest();
        // Moodle blocks addresses of the own computer unless an administrator allows them.
        set_config('curlsecurityblockedhosts', '');
        set_config('curlsecurityallowedport', '');

        $this->certificate = make_request_directory() . '/server.pem';
        $key = openssl_pkey_new(['private_key_bits' => 2048]);
        $request = openssl_csr_new(['commonName' => '127.0.0.1'], $key);
        openssl_x509_export(openssl_csr_sign($request, null, $key, 2), $certificate);
        openssl_pkey_export($key, $private);
        file_put_contents($this->certificate, $certificate . $private);

        $command = [PHP_BINARY, __DIR__ . '/../fixtures/stub_server.php', $this->certificate, self::ANSWER];
        $this->process = proc_open($command, [['pipe', 'r'], ['pipe', 'w']], $this->pipes);
        $this->url = 'https://127.0.0.1:' . trim(fgets($this->pipes[1])) . '/list.jsonl';
        set_config('manifesturl', $this->url, 'local_readassist');
        foreach (['manifestcache', 'manifestfetched'] as $name) {
            unset_config($name, 'local_readassist');
        }
    }

    /**
     * Stops the server.
     *
     * @return void
     */
    protected function tearDown(): void {
        global $CFG;
        @unlink($CFG->dataroot . '/moodleorgca.crt');
        if ($this->process) {
            array_map('fclose', $this->pipes);
            proc_close($this->process);
            $this->process = null;
        }
        parent::tearDown();
    }

    /**
     * Nothing is taken from a server with an unknown certificate, and the message names the reason.
     *
     * @return void
     */
    public function test_unknown_certificate(): void {
        $this->assertArrayNotHasKey('xx-own', pack_catalog::get_catalog(true));
        $this->assertEmpty(get_config('local_readassist', 'manifestcache'));
        try {
            pack_manager::download($this->url, 'de');
            $this->fail('The source was downloaded.');
        } catch (moodle_exception $e) {
            $this->assertSame('packdownloadfailed', $e->errorcode);
            $this->assertStringContainsString('certificate', $e->getMessage());
        }
        $this->assertSame([], glob(pack_manager::get_import_dir() . '/.download-de-*'));
    }

    /**
     * Once the site knows the authority of the certificate, both downloads work.
     *
     * @return void
     */
    public function test_known_certificate(): void {
        global $CFG;
        // Moodle takes this file before the one named in curl.cainfo.
        copy($this->certificate, $CFG->dataroot . '/moodleorgca.crt');
        $this->assertArrayHasKey('xx-own', pack_catalog::get_catalog(true));
        $path = pack_manager::download($this->url, 'de');
        $this->assertSame(self::ANSWER, file_get_contents($path));
        unlink($path);
    }
}
