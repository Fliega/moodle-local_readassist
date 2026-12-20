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

use context_system;
use core_plugin_manager;
use local_readassist\policy\resolver;

/**
 * Accessibility conformance report (VPAT 2.5, WCAG 2.2 edition) and site checks.
 *
 * The conformance levels describe the ReadAssist interface itself: the reading toolbar, dictionary card, study drawer,
 * speed reader, policy drawer, control centre pages and the Moodle App player. Moodle and course content are out of
 * scope. The site checks look at the settings of this site that change what the report means for it.
 *
 * @package    local_readassist
 * @author     Fliega
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class compliance {
    /** @var string The interface meets the criterion. */
    public const SUPPORTS = 'supports';

    /** @var string Some functionality does not meet the criterion. */
    public const PARTIAL = 'partial';

    /** @var string The majority of functionality does not meet the criterion. */
    public const NOT_SUPPORTED = 'notsupported';

    /** @var string The criterion is not relevant to the interface. */
    public const NOT_APPLICABLE = 'notapplicable';

    /** @var string A site setting is as recommended. */
    public const CHECK_OK = 'ok';

    /** @var string A site setting weakens accessibility or privacy. */
    public const CHECK_WARNING = 'warning';

    /** @var string A site setting worth knowing about. */
    public const CHECK_INFO = 'info';

    /**
     * WCAG 2.2 success criteria at levels A and AA, with the conformance level of ReadAssist.
     *
     * 4.1.1 Parsing is left out: WCAG 2.2 marks it obsolete and removed.
     *
     * @var array<string, array{0: string, 1: string}> Criterion => [level, conformance].
     */
    public const CRITERIA = [
        '1.1.1' => ['A', self::SUPPORTS],
        '1.2.1' => ['A', self::NOT_APPLICABLE],
        '1.2.2' => ['A', self::NOT_APPLICABLE],
        '1.2.3' => ['A', self::NOT_APPLICABLE],
        '1.3.1' => ['A', self::SUPPORTS],
        '1.3.2' => ['A', self::SUPPORTS],
        '1.3.3' => ['A', self::SUPPORTS],
        '1.4.1' => ['A', self::SUPPORTS],
        '1.4.2' => ['A', self::SUPPORTS],
        '2.1.1' => ['A', self::PARTIAL],
        '2.1.2' => ['A', self::SUPPORTS],
        '2.1.4' => ['A', self::SUPPORTS],
        '2.2.1' => ['A', self::SUPPORTS],
        '2.2.2' => ['A', self::SUPPORTS],
        '2.3.1' => ['A', self::SUPPORTS],
        '2.4.1' => ['A', self::SUPPORTS],
        '2.4.2' => ['A', self::SUPPORTS],
        '2.4.3' => ['A', self::SUPPORTS],
        '2.4.4' => ['A', self::SUPPORTS],
        '2.5.1' => ['A', self::SUPPORTS],
        '2.5.2' => ['A', self::SUPPORTS],
        '2.5.3' => ['A', self::SUPPORTS],
        '2.5.4' => ['A', self::NOT_APPLICABLE],
        '3.1.1' => ['A', self::SUPPORTS],
        '3.2.1' => ['A', self::SUPPORTS],
        '3.2.2' => ['A', self::SUPPORTS],
        '3.2.6' => ['A', self::NOT_APPLICABLE],
        '3.3.1' => ['A', self::SUPPORTS],
        '3.3.2' => ['A', self::SUPPORTS],
        '3.3.7' => ['A', self::NOT_APPLICABLE],
        '4.1.2' => ['A', self::SUPPORTS],
        '1.2.4' => ['AA', self::NOT_APPLICABLE],
        '1.2.5' => ['AA', self::NOT_APPLICABLE],
        '1.3.4' => ['AA', self::SUPPORTS],
        '1.3.5' => ['AA', self::NOT_APPLICABLE],
        '1.4.3' => ['AA', self::SUPPORTS],
        '1.4.4' => ['AA', self::SUPPORTS],
        '1.4.5' => ['AA', self::SUPPORTS],
        '1.4.10' => ['AA', self::SUPPORTS],
        '1.4.11' => ['AA', self::SUPPORTS],
        '1.4.12' => ['AA', self::SUPPORTS],
        '1.4.13' => ['AA', self::SUPPORTS],
        '2.4.5' => ['AA', self::NOT_APPLICABLE],
        '2.4.6' => ['AA', self::SUPPORTS],
        '2.4.7' => ['AA', self::SUPPORTS],
        '2.4.11' => ['AA', self::PARTIAL],
        '2.5.7' => ['AA', self::SUPPORTS],
        '2.5.8' => ['AA', self::SUPPORTS],
        '3.1.2' => ['AA', self::SUPPORTS],
        '3.2.3' => ['AA', self::SUPPORTS],
        '3.2.4' => ['AA', self::SUPPORTS],
        '3.3.3' => ['AA', self::SUPPORTS],
        '3.3.4' => ['AA', self::SUPPORTS],
        '3.3.8' => ['AA', self::NOT_APPLICABLE],
        '4.1.3' => ['AA', self::SUPPORTS],
    ];

    /**
     * Returns the language string key part of a criterion, for example 1410 for 1.4.10.
     *
     * @param string $criterion Criterion number.
     * @return string
     */
    public static function key(string $criterion): string {
        return str_replace('.', '', $criterion);
    }

    /**
     * Returns the criteria of one level, ready for the report.
     *
     * @param string $level A or AA.
     * @return array[] Rows with number, name, conformance, conformancelabel and remarks.
     */
    public static function criteria(string $level): array {
        $rows = [];
        foreach (self::CRITERIA as $criterion => [$criterionlevel, $conformance]) {
            if ($criterionlevel !== $level) {
                continue;
            }
            $key = self::key((string)$criterion);
            $rows[] = [
                'number' => (string)$criterion,
                'name' => get_string('wcag' . $key, 'local_readassist'),
                'conformance' => $conformance,
                'conformancelabel' => get_string('conformance_' . $conformance, 'local_readassist'),
                'remarks' => get_string('wcag' . $key . '_note', 'local_readassist'),
                'partial' => $conformance === self::PARTIAL,
                'notapplicable' => $conformance === self::NOT_APPLICABLE,
            ];
        }
        return $rows;
    }

    /**
     * Counts the criteria by conformance level.
     *
     * @return array<string, int> Conformance => number of criteria, for every conformance level.
     */
    public static function totals(): array {
        $totals = array_fill_keys([self::SUPPORTS, self::PARTIAL, self::NOT_SUPPORTED, self::NOT_APPLICABLE], 0);
        foreach (self::CRITERIA as [, $conformance]) {
            $totals[$conformance]++;
        }
        return $totals;
    }

    /**
     * Looks at the site settings that change what the report means for this site.
     *
     * @return array[] Checks with name, status and detail.
     */
    public static function site_checks(): array {
        $site = resolver::get_site_policy();
        $checks = [];

        $checks[] = self::check(
            'check_enabled',
            $site->enabled ? self::CHECK_OK : self::CHECK_WARNING,
            $site->enabled ? 'check_enabled_on' : 'check_enabled_off'
        );

        $learners = self::learners_can_use();
        $checks[] = self::check(
            'check_learners',
            $learners ? self::CHECK_OK : self::CHECK_WARNING,
            $learners ? 'check_learners_yes' : 'check_learners_no'
        );

        $online = !empty(get_config('local_readassist', 'onlinevoices'));
        $checks[] = self::check(
            'check_voices',
            $online ? self::CHECK_WARNING : self::CHECK_OK,
            $online ? 'check_voices_online' : 'check_voices_device'
        );

        $checks[] = self::check(
            'check_seb',
            $site->seblockdown ? self::CHECK_OK : self::CHECK_INFO,
            $site->seblockdown ? 'check_seb_on' : 'check_seb_off'
        );

        $packs = resolver::get_installed_dictionaries();
        $checks[] = self::check(
            'check_packs',
            $packs ? self::CHECK_OK : self::CHECK_INFO,
            $packs ? 'check_packs_some' : 'check_packs_none',
            $packs ? implode(', ', array_keys($packs)) : null
        );

        $checks[] = self::check('check_retention', self::CHECK_OK, 'check_retention_detail', usage_stats::RETENTION_DAYS);
        return $checks;
    }

    /**
     * Builds one site check.
     *
     * @param string $name String key of the check name.
     * @param string $status One of the CHECK_ constants.
     * @param string $detail String key of the detail.
     * @param mixed $a Value for the detail string.
     * @return array
     */
    private static function check(string $name, string $status, string $detail, $a = null): array {
        return [
            'name' => get_string($name, 'local_readassist'),
            'status' => $status,
            'statuslabel' => get_string('checkstatus_' . $status, 'local_readassist'),
            'variant' => [self::CHECK_OK => 'success', self::CHECK_WARNING => 'warning', self::CHECK_INFO => 'info'][$status],
            'detail' => get_string($detail, 'local_readassist', $a),
        ];
    }

    /**
     * Tells whether a student role may use ReadAssist at site level.
     *
     * @return bool
     */
    public static function learners_can_use(): bool {
        foreach (get_roles_with_capability('local/readassist:use', CAP_ALLOW, context_system::instance()) as $role) {
            if ($role->archetype === 'student') {
                return true;
            }
        }
        return false;
    }

    /**
     * Returns the release and build of the installed plugin.
     *
     * @return array{0: string, 1: string} Release and build.
     */
    public static function product_version(): array {
        $info = core_plugin_manager::instance()->get_plugin_info('local_readassist');
        return [(string)($info->release ?? ''), (string)($info->versiondb ?? $info->versiondisk ?? '')];
    }

    /**
     * Returns everything the report template needs.
     *
     * @param int|null $time Report date, now if not given.
     * @return array Template context.
     */
    public static function export_for_template(?int $time = null): array {
        global $CFG, $SITE;

        [$release, $build] = self::product_version();
        $totals = self::totals();
        $summary = [];
        foreach ($totals as $conformance => $count) {
            $summary[] = [
                'conformance' => $conformance,
                'label' => get_string('conformance_' . $conformance, 'local_readassist'),
                'count' => $count,
            ];
        }

        $terms = [];
        foreach (array_keys($totals) as $conformance) {
            $terms[] = [
                'term' => get_string('conformance_' . $conformance, 'local_readassist'),
                'definition' => get_string('conformance_' . $conformance . '_desc', 'local_readassist'),
            ];
        }

        return [
            'productname' => get_string('pluginname', 'local_readassist'),
            'release' => $release,
            'build' => $build,
            'moodlerelease' => (string)$CFG->release,
            'sitename' => format_string($SITE->fullname, true, ['context' => context_system::instance()]),
            'reportdate' => userdate($time ?? time(), get_string('strftimedate', 'langconfig')),
            'summary' => $summary,
            'terms' => $terms,
            'levels' => [
                ['level' => 'a', 'title' => get_string('compliance_a', 'local_readassist'), 'rows' => self::criteria('A')],
                [
                    'level' => 'aa',
                    'title' => get_string('compliance_aa', 'local_readassist'),
                    'rows' => self::criteria('AA'),
                ],
            ],
            'checks' => self::site_checks(),
            'datarows' => self::data_inventory(),
        ];
    }

    /**
     * Lists where ReadAssist keeps data, for the privacy part of the report.
     *
     * @return array[] Rows with place and contents.
     */
    public static function data_inventory(): array {
        $rows = [];
        foreach (['policy', 'pron', 'stats', 'preference', 'packs', 'browser'] as $item) {
            $rows[] = [
                'place' => get_string('data_' . $item, 'local_readassist'),
                'contents' => get_string('data_' . $item . '_desc', 'local_readassist'),
            ];
        }
        return $rows;
    }
}
