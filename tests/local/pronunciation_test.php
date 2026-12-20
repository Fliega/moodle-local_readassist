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
use context_course;
use context_module;
use context_system;
use dml_missing_record_exception;
use invalid_parameter_exception;

#[\PHPUnit\Framework\Attributes\CoversClass(pronunciation::class)]
/**
 * Tests for pronunciation rules.
 *
 * @package    local_readassist
 * @author     Fliega
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \local_readassist\local\pronunciation
 */
final class pronunciation_test extends advanced_testcase {
    /**
     * Patterns are checked for PHP and browser support.
     *
     * @return void
     */
    public function test_is_valid_pattern(): void {
        $this->assertTrue(pronunciation::is_valid_pattern('[A-Z]{3}[0-9]{3}'));
        $this->assertTrue(pronunciation::is_valid_pattern('colou?r'));
        $this->assertFalse(pronunciation::is_valid_pattern(''));
        $this->assertFalse(pronunciation::is_valid_pattern('[a-z'));
        $this->assertFalse(pronunciation::is_valid_pattern('(?>abc)'));
        $this->assertFalse(pronunciation::is_valid_pattern('a++'));
    }

    /**
     * Rules can be added, edited and deleted, and stay in their context.
     *
     * @return void
     */
    public function test_save_and_delete_rules(): void {
        $this->resetAfterTest();
        $systemid = (int)context_system::instance()->id;
        $course = $this->getDataGenerator()->create_course();
        $courseid = (int)context_course::instance((int)$course->id)->id;

        $id = pronunciation::save_rule($systemid, (object)[
            'term' => ' SQL ', 'replacement' => 'sequel', 'lang' => 'en', 'isregex' => 0,
        ]);
        $rule = pronunciation::get_rule($id, $systemid);
        $this->assertSame('SQL', $rule->term);
        $this->assertSame(1, pronunciation::count_rules($systemid));

        pronunciation::save_rule($systemid, (object)[
            'id' => $id, 'term' => 'SQL', 'replacement' => 'S Q L', 'lang' => '*', 'isregex' => 0,
        ]);
        $this->assertSame('S Q L', pronunciation::get_rule($id, $systemid)->replacement);

        // A rule can not be read or deleted through another context.
        pronunciation::delete_rule($id, $courseid);
        $this->assertSame(1, pronunciation::count_rules($systemid));
        $this->expectException(dml_missing_record_exception::class);
        pronunciation::get_rule($id, $courseid);
    }

    /**
     * Invalid rules are rejected.
     *
     * @return void
     */
    public function test_save_rejects_invalid_pattern(): void {
        $this->resetAfterTest();
        $this->expectException(invalid_parameter_exception::class);
        pronunciation::save_rule((int)context_system::instance()->id, (object)[
            'term' => '(unclosed', 'replacement' => 'x', 'lang' => 'en', 'isregex' => 1,
        ]);
    }

    /**
     * Pages get site rules and their own course rules for the reading language.
     *
     * @return void
     */
    public function test_rules_for_page(): void {
        $this->resetAfterTest();
        $generator = $this->getDataGenerator();
        $course = $generator->create_course();
        $othercourse = $generator->create_course();
        $page = $generator->create_module('page', ['course' => $course->id]);
        $systemid = (int)context_system::instance()->id;

        pronunciation::save_rule($systemid, (object)['term' => 'Dr.', 'replacement' => 'Doctor', 'lang' => '*']);
        pronunciation::save_rule($systemid, (object)['term' => 'Str.', 'replacement' => 'Strasse', 'lang' => 'de']);
        pronunciation::save_rule(
            (int)context_course::instance((int)$course->id)->id,
            (object)['term' => 'BIO101', 'replacement' => 'Biology one oh one', 'lang' => 'en']
        );
        pronunciation::save_rule(
            (int)context_course::instance((int)$othercourse->id)->id,
            (object)['term' => 'CHE200', 'replacement' => 'Chemistry two hundred', 'lang' => 'en']
        );

        $rules = pronunciation::rules_for_page(context_module::instance((int)$page->cmid), 'en_us');
        $this->assertSame(['Dr.', 'BIO101'], array_column($rules, 'term'));

        $rules = pronunciation::rules_for_page(context_module::instance((int)$page->cmid), 'de');
        $this->assertSame(['Dr.', 'Str.'], array_column($rules, 'term'));
    }
}
