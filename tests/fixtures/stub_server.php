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

/**
 * A small https server on this computer for the tests of the downloads. It answers every request with the same text.
 *
 * It is started by the test, prints its port, and ends when the test closes its input.
 *
 * @package    local_readassist
 * @author     Fliega
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

// phpcs:disable moodle.Files.RequireLogin.Missing, moodle.Files.MoodleInternal.MoodleInternalGlobalState
if (PHP_SAPI !== 'cli') {
    exit;
}
[, $certificate, $answer] = $argv;
$server = stream_socket_server(
    'tls://127.0.0.1:0',
    $errno,
    $error,
    STREAM_SERVER_BIND | STREAM_SERVER_LISTEN,
    stream_context_create(['ssl' => ['local_cert' => $certificate]])
);
$name = stream_socket_get_name($server, false);
echo substr($name, strrpos($name, ':') + 1) . "\n";
while (true) {
    $read = [$server, STDIN];
    $write = $except = null;
    if (!stream_select($read, $write, $except, 60) || in_array(STDIN, $read, true)) {
        exit;
    }
    $client = @stream_socket_accept($server, 5);
    if (!$client) {
        // The other side refused the certificate.
        continue;
    }
    $head = '';
    while (($line = fgets($client)) !== false && trim($line) !== '') {
        $head .= $line;
    }
    $body = str_starts_with($head, 'HEAD') ? '' : $answer;
    @fwrite($client, "HTTP/1.1 200 OK\r\nConnection: close\r\nContent-Length: " . strlen($answer) . "\r\n\r\n" . $body);
    fclose($client);
}
