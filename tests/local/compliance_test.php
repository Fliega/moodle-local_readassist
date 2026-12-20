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
use context_system;
use local_readassist\output\cockpit;
use local_readassist\policy\resolver;

#[\PHPUnit\Framework\Attributes\CoversClass(compliance::class)]
/**
 * Tests for the accessibility conformance report and its site checks.
 *
 * @package    local_readassist
 * @author     Fliega
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \local_readassist\local\compliance
 */
final class compliance_test extends advanced_testcase {
    /**
     * The report lists the 31 level A and 24 level AA criteria of WCAG 2.2, each with a name and remarks.
     *
     * @return void
     */
    public function test_criteria(): void {
        $levela = compliance::criteria('A');
        $levelaa = compliance::criteria('AA');
        $this->assertCount(31, $levela);
        $this->assertCount(24, $levelaa);
        $this->assertArrayNotHasKey('4.1.1', compliance::CRITERIA);

        $sm = get_string_manager();
        foreach (compliance::CRITERIA as $criterion => [$level, $conformance]) {
            $key = compliance::key((string)$criterion);
            $this->assertContains($level, ['A', 'AA']);
            $this->assertTrue($sm->string_exists('wcag' . $key, 'local_readassist'), $criterion);
            $this->assertTrue($sm->string_exists('wcag' . $key . '_note', 'local_readassist'), $criterion);
            $this->assertTrue($sm->string_exists('conformance_' . $conformance, 'local_readassist'));
        }

        $this->assertSame('1.4.10', $levelaa[array_search('1.4.10', array_column($levelaa, 'number'))]['number']);
        $this->assertSame('1410', compliance::key('1.4.10'));
        $focus = $levelaa[array_search('2.4.11', array_column($levelaa, 'number'))];
        $this->assertTrue($focus['partial']);
        $this->assertSame(get_string('conformance_partial', 'local_readassist'), $focus['conformancelabel']);
    }

    /**
     * The totals count every criterion once.
     *
     * @return void
     */
    public function test_totals(): void {
        $totals = compliance::totals();
        $this->assertSame(
            [compliance::SUPPORTS, compliance::PARTIAL, compliance::NOT_SUPPORTED, compliance::NOT_APPLICABLE],
            array_keys($totals)
        );
        $this->assertSame(count(compliance::CRITERIA), array_sum($totals));
        $this->assertSame(0, $totals[compliance::NOT_SUPPORTED]);
    }

    /**
     * The site checks follow the site policy, online voices and the student role.
     *
     * @return void
     */
    public function test_site_checks(): void {
        $this->resetAfterTest();

        $checks = array_column(compliance::site_checks(), 'status', 'name');
        $this->assertSame(compliance::CHECK_OK, $checks[get_string('check_enabled', 'local_readassist')]);
        $this->assertSame(compliance::CHECK_OK, $checks[get_string('check_voices', 'local_readassist')]);
        $this->assertSame(compliance::CHECK_OK, $checks[get_string('check_learners', 'local_readassist')]);
        $this->assertSame(compliance::CHECK_INFO, $checks[get_string('check_packs', 'local_readassist')]);

        resolver::save_site_policy(false, resolver::MODE_FULL, [], false, false);
        set_config('onlinevoices', 1, 'local_readassist');
        $studentrole = (int)get_archetype_roles('student')[array_key_first(get_archetype_roles('student'))]->id;
        assign_capability('local/readassist:use', CAP_INHERIT, $studentrole, context_system::instance()->id, true);
        unassign_capability('local/readassist:use', $studentrole);
        accesslib_clear_all_caches_for_unit_testing();

        $checks = compliance::site_checks();
        $byname = array_column($checks, 'status', 'name');
        $this->assertSame(compliance::CHECK_WARNING, $byname[get_string('check_enabled', 'local_readassist')]);
        $this->assertSame(compliance::CHECK_WARNING, $byname[get_string('check_voices', 'local_readassist')]);
        $this->assertSame(compliance::CHECK_WARNING, $byname[get_string('check_learners', 'local_readassist')]);
        $this->assertSame(compliance::CHECK_INFO, $byname[get_string('check_seb', 'local_readassist')]);
        $this->assertFalse(compliance::learners_can_use());
        foreach ($checks as $check) {
            $this->assertContains($check['variant'], ['success', 'warning', 'info']);
            $this->assertNotEmpty($check['detail']);
        }
    }

    /**
     * The template context has the product, both tables and the data inventory, and renders.
     *
     * @return void
     */
    public function test_export_for_template(): void {
        global $OUTPUT;
        $this->resetAfterTest();

        $context = compliance::export_for_template(make_timestamp(2026, 12, 20));
        $this->assertSame(get_string('pluginname', 'local_readassist'), $context['productname']);
        $this->assertSame(get_config('local_readassist', 'version'), $context['build']);
        $this->assertSame(['a', 'aa'], array_column($context['levels'], 'level'));
        $this->assertCount(6, $context['datarows']);
        $this->assertCount(4, $context['summary']);

        $html = $OUTPUT->render_from_template('local_readassist/compliance_document', $context + [
            'standalone' => true,
            'lang' => 'en',
            'dir' => 'ltr',
            'title' => 'Report',
        ]);
        $this->assertStringStartsWith('<!DOCTYPE html>', trim($html));
        $this->assertStringContainsString('data-criterion="2.4.11"', $html);
        $this->assertStringNotContainsString(get_string('compliance_download', 'local_readassist'), $html);
    }

    /**
     * The control centre has a Compliance tab.
     *
     * @return void
     */
    public function test_tab(): void {
        $tabs = array_map(fn($tab) => $tab->id, cockpit::tabs());
        $this->assertSame('compliance', end($tabs));
    }
}
