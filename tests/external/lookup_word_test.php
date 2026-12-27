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

namespace local_readassist\external;

use advanced_testcase;
use context_course;
use context_module;
use core_external\external_api;
use local_readassist\local\pack_builder;
use local_readassist\local\sqlite_dict;
use local_readassist\local\usage_stats;
use local_readassist\policy\resolver;
use moodle_exception;
use stdClass;

#[\PHPUnit\Framework\Attributes\CoversClass(lookup_word::class)]
/**
 * Tests for the word lookup web service.
 *
 * @package    local_readassist
 * @author     Fliega
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \local_readassist\external\lookup_word
 */
final class lookup_word_test extends advanced_testcase {
    /** @var stdClass Course. */
    private stdClass $course;

    /** @var stdClass Student enrolled in the course. */
    private stdClass $student;

    /**
     * Builds an English pack from the sample data and enrols a student.
     *
     * @return void
     */
    protected function setUp(): void {
        parent::setUp();
        $this->resetAfterTest();
        if (!sqlite_dict::is_supported()) {
            $this->markTestSkipped('The PHP sqlite3 extension is not enabled.');
        }
        make_writable_directory(resolver::get_dictionary_dir());
        (new pack_builder('en'))->build(__DIR__ . '/../fixtures/wiktextract_sample.jsonl', sqlite_dict::pack_path('en'), [
            'sourcename' => 'Sample',
        ]);

        $generator = $this->getDataGenerator();
        $this->course = $generator->create_course();
        $this->student = $generator->create_and_enrol($this->course, 'student');
    }

    /**
     * Closes the packs so the next test can replace them.
     *
     * @return void
     */
    protected function tearDown(): void {
        sqlite_dict::close_all();
        parent::tearDown();
    }

    /**
     * Calls the service and cleans the result as the web service layer does.
     *
     * @param int $contextid Context id.
     * @param string $word Word.
     * @param string $lang Language.
     * @return array
     */
    private function lookup(int $contextid, string $word, string $lang = ''): array {
        $result = lookup_word::execute($contextid, $word, $lang);
        return external_api::clean_returnvalue(lookup_word::execute_returns(), $result);
    }

    /**
     * An inflected word resolves to its base form and the lookup is counted.
     *
     * @return void
     */
    public function test_lookup_found(): void {
        $this->setUser($this->student);
        $contextid = (int)context_course::instance($this->course->id)->id;

        $result = $this->lookup($contextid, 'Studying,', 'en');
        $this->assertTrue($result['found']);
        $this->assertSame('studying', $result['query']);
        $this->assertSame('en', $result['lang']);
        $this->assertSame('study', $result['headword']);
        $this->assertSame('verb', $result['entries'][0]['pos']);
        $this->assertSame('To acquire knowledge on a subject.', $result['entries'][0]['senses'][0]['gloss']);

        $summary = usage_stats::summary(1, 10);
        $this->assertSame(1, $summary['site']['dictionary']);
        $this->assertSame((int)$this->course->id, $summary['courses'][0]['courseid']);
    }

    /**
     * A definition with a "less than" sign arrives complete.
     *
     * @return void
     */
    public function test_lookup_keeps_less_than_sign(): void {
        $source = make_request_directory() . '/source.jsonl';
        file_put_contents($source, json_encode([
            'word' => 'significant', 'lang_code' => 'en', 'pos' => 'adj', 'sounds' => [['ipa' => '/sɪɡˈnɪfɪkənt/']],
            'senses' => [['glosses' => ['Unlikely to be chance, as in p<0.05.'], 'examples' => [['text' => 'n<30 is too few.']]]],
        ]) . "\n");
        sqlite_dict::close_all();
        (new pack_builder('en'))->build($source, sqlite_dict::pack_path('en'));
        $this->setUser($this->student);

        $result = $this->lookup((int)context_course::instance($this->course->id)->id, 'significant');
        $this->assertSame('Unlikely to be chance, as in p<0.05.', $result['entries'][0]['senses'][0]['gloss']);
        $this->assertSame('n<30 is too few.', $result['entries'][0]['senses'][0]['example']);
    }

    /**
     * A selection with signs of markup is looked up like any other word.
     *
     * @return void
     */
    public function test_lookup_of_signs(): void {
        $this->setUser($this->student);
        $contextid = (int)context_course::instance($this->course->id)->id;
        $result = $this->lookup($contextid, 'p<b>0.05', 'en');
        $this->assertFalse($result['found']);
        $this->assertSame('p<b>0.05', $result['query']);
    }

    /**
     * Unknown words and regional codes fall back cleanly.
     *
     * @return void
     */
    public function test_lookup_not_found_and_fallback(): void {
        $this->setUser($this->student);
        $contextid = (int)context_course::instance($this->course->id)->id;

        $result = $this->lookup($contextid, 'zyzzyva', 'en_gb');
        $this->assertFalse($result['found']);
        $this->assertSame('en', $result['lang']);
        $this->assertSame([], $result['entries']);

        $result = $this->lookup($contextid, '...', 'en');
        $this->assertFalse($result['found']);
        $this->assertSame('', $result['query']);
        $this->assertSame(1, usage_stats::summary(1, 10)['site']['dictionary']);

        // Without a language the reading language of the page is used.
        $this->assertSame('study', $this->lookup($contextid, 'study')['headword']);
    }

    /**
     * Exam-Safe activities and locked dictionaries refuse lookups on the server.
     *
     * @return void
     */
    public function test_policy_blocks_lookup(): void {
        $this->setAdminUser();
        $quiz = $this->getDataGenerator()->create_module('quiz', ['course' => $this->course->id]);
        $quizcontext = context_module::instance($quiz->cmid);
        resolver::save_rule($quizcontext, resolver::MODE_EXAM_SAFE);
        resolver::save_rule(context_course::instance($this->course->id), resolver::MODE_INHERIT, ['dictionary' => true]);

        $this->setUser($this->student);
        foreach ([$quizcontext, context_course::instance($this->course->id)] as $context) {
            try {
                lookup_word::execute((int)$context->id, 'study', 'en');
                $this->fail('The lookup should be refused.');
            } catch (moodle_exception $e) {
                $this->assertSame('dictionaryoff', $e->errorcode);
            }
        }
        $this->assertSame(0, usage_stats::summary(1, 10)['site']['dictionary']);
    }

    /**
     * Users who cannot see the course cannot look words up in it.
     *
     * @return void
     */
    public function test_requires_course_access(): void {
        $this->setUser($this->getDataGenerator()->create_user());
        $this->expectException(\require_login_exception::class);
        lookup_word::execute((int)context_course::instance($this->course->id)->id, 'study', 'en');
    }
}
