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

namespace local_readassist\form;

use advanced_testcase;

#[\PHPUnit\Framework\Attributes\CoversClass(pron_rule_form::class)]
/**
 * Tests for the form of a pronunciation rule.
 *
 * @package    local_readassist
 * @author     Fliega
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \local_readassist\form\pron_rule_form
 */
final class pron_rule_form_test extends advanced_testcase {
    /**
     * Terms and patterns with a "less than" sign are kept as typed.
     *
     * @return void
     */
    public function test_less_than_sign(): void {
        $this->resetAfterTest();
        $this->setAdminUser();
        foreach ([['p<0.05', 'p < five percent', 0], ['(?<=\d)m', ' metres', 1]] as [$term, $replacement, $isregex]) {
            pron_rule_form::mock_submit(['term' => $term, 'replacement' => $replacement, 'lang' => '*', 'isregex' => $isregex]);
            $data = (new pron_rule_form())->get_data();
            $this->assertNotNull($data);
            $this->assertSame($term, $data->term);
            $this->assertSame($replacement, $data->replacement);
        }
    }
}
