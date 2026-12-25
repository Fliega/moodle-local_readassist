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

namespace local_readassist\output;

use context;
use context_course;
use context_system;
use html_table;
use html_writer;
use local_readassist\local\pack_catalog;
use local_readassist\local\pack_manager;
use local_readassist\local\pronunciation;
use local_readassist\local\sqlite_dict;
use local_readassist\local\usage_stats;
use local_readassist\policy\resolver;
use moodle_url;
use pix_icon;
use stdClass;
use tabobject;

/**
 * Builds the sections of the ReadAssist control centre.
 *
 * @package    local_readassist
 * @author     Fliega
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class cockpit {
    /** @var string[] Tabs of the control centre, in display order. */
    public const TABS = ['overview', 'policy', 'pronunciation', 'packs', 'usage'];

    /** @var int Most overrides listed on the overview. */
    private const OVERRIDE_LIMIT = 50;

    /** @var int Days covered by the usage tab. */
    public const USAGE_DAYS = 30;

    /** @var int Most courses listed on the usage tab. */
    private const USAGE_COURSES = 20;

    /**
     * Returns the tab row.
     *
     * @return tabobject[]
     */
    public static function tabs(): array {
        $tabs = [];
        foreach (self::TABS as $tab) {
            $tabs[] = new tabobject($tab, self::url($tab), get_string('tab_' . $tab, 'local_readassist'));
        }
        $tabs[] = new tabobject(
            'compliance',
            new moodle_url('/local/readassist/admin/compliance.php'),
            get_string('tab_compliance', 'local_readassist')
        );
        return $tabs;
    }

    /**
     * Returns the URL of a tab.
     *
     * @param string $tab Tab name.
     * @param array $params Extra parameters.
     * @return moodle_url
     */
    public static function url(string $tab, array $params = []): moodle_url {
        return new moodle_url('/local/readassist/admin/manage.php', ['tab' => $tab] + $params);
    }

    /**
     * Renders the readiness strip shown above every tab.
     *
     * @return string HTML.
     */
    public static function readiness_strip(): string {
        $site = resolver::get_site_policy();
        $packs = resolver::get_installed_dictionaries();
        $rules = pronunciation::count_rules((int)context_system::instance()->id);

        $items = [
            self::pill(
                get_string('status', 'local_readassist'),
                get_string($site->enabled ? 'status_on' : 'status_off', 'local_readassist'),
                $site->enabled ? 'success' : 'secondary'
            ),
            self::pill(
                get_string('sitedefault', 'local_readassist'),
                resolver::mode_label($site->mode),
                $site->mode === resolver::MODE_FULL ? 'primary' : 'warning'
            ),
            self::pill(
                get_string('seblockdown', 'local_readassist'),
                get_string($site->seblockdown ? 'status_on' : 'status_off', 'local_readassist'),
                $site->seblockdown ? 'success' : 'secondary'
            ),
            self::pill(get_string('tab_packs', 'local_readassist'), (string)count($packs), $packs ? 'success' : 'secondary'),
            self::pill(get_string('tab_pronunciation', 'local_readassist'), (string)$rules, 'info'),
        ];

        $strip = html_writer::div(implode('', $items), 'd-flex flex-wrap gap-2 mb-3', ['role' => 'list']);
        $next = html_writer::div(
            html_writer::tag('strong', get_string('nextaction', 'local_readassist') . ' ') . self::next_action($site, $packs),
            'alert alert-info mb-4',
            ['role' => 'status']
        );
        return $strip . $next;
    }

    /**
     * Renders one readiness pill.
     *
     * @param string $label What the pill reports.
     * @param string $value Current value.
     * @param string $variant Bootstrap colour variant.
     * @return string HTML.
     */
    private static function pill(string $label, string $value, string $variant): string {
        return html_writer::span(
            s($label) . ': ' . html_writer::tag('strong', s($value)),
            'badge rounded-pill text-bg-' . $variant . ' fw-normal px-3 py-2',
            ['role' => 'listitem']
        );
    }

    /**
     * Returns the next recommended action, in plain words.
     *
     * @param stdClass $site Site policy.
     * @param array $packs Installed dictionary packs.
     * @return string HTML-safe text.
     */
    private static function next_action(stdClass $site, array $packs): string {
        if (!$site->enabled) {
            return get_string('next_enable', 'local_readassist');
        }
        if (!sqlite_dict::is_supported()) {
            return get_string('next_sqlite', 'local_readassist');
        }
        if (!$packs) {
            return get_string('next_packs', 'local_readassist');
        }
        return get_string('next_ready', 'local_readassist');
    }

    /**
     * Renders the overview tab: how the cascade works and every override on the site.
     *
     * @return string HTML.
     */
    public static function overview(): string {
        global $DB;

        $out = html_writer::tag('h3', get_string('cascadeheading', 'local_readassist'), ['class' => 'h5']);
        $out .= html_writer::tag('p', get_string('cascadeintro', 'local_readassist'), ['class' => 'text-body-secondary']);
        $out .= html_writer::alist([
            get_string('mode_full_desc', 'local_readassist'),
            get_string('mode_examsafe_desc', 'local_readassist'),
            get_string('mode_blocked_desc', 'local_readassist'),
        ], ['class' => 'mb-4']);

        $out .= html_writer::tag('h3', get_string('overrides', 'local_readassist'), ['class' => 'h5']);
        $total = $DB->count_records(resolver::TABLE);
        $records = $DB->get_records(resolver::TABLE, null, 'timemodified DESC, id DESC', '*', 0, self::OVERRIDE_LIMIT);
        if (!$records) {
            return $out . html_writer::tag(
                'p',
                get_string('overrides_none', 'local_readassist'),
                ['class' => 'text-body-secondary']
            );
        }

        $table = new html_table();
        $table->attributes['class'] = 'generaltable table-sm';
        $table->head = [
            get_string('overridewhere', 'local_readassist'),
            get_string('policymode', 'local_readassist'),
            get_string('locks', 'local_readassist'),
            get_string('lastmodified'),
        ];
        foreach ($records as $record) {
            $context = context::instance_by_id((int)$record->contextid, IGNORE_MISSING);
            if (!$context) {
                continue;
            }
            $table->data[] = [
                html_writer::link($context->get_url(), s($context->get_context_name(true, true, false))),
                s(resolver::mode_label((int)$record->mode)),
                s(self::lock_summary($record)),
                userdate((int)$record->timemodified, get_string('strftimedatetimeshort', 'langconfig')),
            ];
        }
        $out .= html_writer::table($table);
        if ($total > count($records)) {
            $out .= html_writer::tag(
                'p',
                get_string('overrides_more', 'local_readassist', $total - count($records)),
                ['class' => 'text-body-secondary small']
            );
        }
        return $out;
    }

    /**
     * Lists the locks set on a rule.
     *
     * @param stdClass $record Policy rule.
     * @return string Plain text.
     */
    private static function lock_summary(stdClass $record): string {
        $names = [];
        foreach (resolver::LOCKS as $lock) {
            if (!empty($record->{'lock' . $lock})) {
                $names[] = get_string('lock' . $lock, 'local_readassist');
            }
        }
        return $names ? implode(', ', $names) : '-';
    }

    /**
     * Renders the site pronunciation rules.
     *
     * @return string HTML.
     */
    public static function pronunciation_rules(): string {
        return html_writer::tag('p', get_string('pronintro', 'local_readassist'), ['class' => 'text-body-secondary'])
            . self::rule_list((int)context_system::instance()->id, self::url('pronunciation'), 'pronnone');
    }

    /**
     * Renders the pronunciation rules of a context with an add button and edit and delete actions.
     *
     * @param int $contextid System or course context id.
     * @param moodle_url $baseurl Page that handles the edit and delete actions.
     * @param string $nonestring String shown when there are no rules.
     * @return string HTML.
     */
    public static function rule_list(int $contextid, moodle_url $baseurl, string $nonestring): string {
        global $OUTPUT;

        $languages = pronunciation::language_options();
        $rules = pronunciation::list_rules($contextid);

        $out = html_writer::div(
            $OUTPUT->single_button(
                new moodle_url($baseurl, ['action' => 'edit']),
                get_string('pronadd', 'local_readassist'),
                'get',
                ['type' => 'primary']
            ),
            'mb-3'
        );
        if (!$rules) {
            return $out . html_writer::tag('p', get_string($nonestring, 'local_readassist'), ['class' => 'text-body-secondary']);
        }

        $table = new html_table();
        $table->attributes['class'] = 'generaltable table-sm';
        $table->head = [
            get_string('pronterm', 'local_readassist'),
            get_string('pronreplacement', 'local_readassist'),
            get_string('pronlang', 'local_readassist'),
            get_string('actions'),
        ];
        foreach ($rules as $rule) {
            $term = html_writer::tag('code', s($rule->term));
            if (!empty($rule->isregex)) {
                $term .= ' ' . html_writer::span(get_string('pronpattern', 'local_readassist'), 'badge text-bg-secondary');
            }
            $actions = $OUTPUT->action_icon(
                new moodle_url($baseurl, ['action' => 'edit', 'id' => $rule->id]),
                new pix_icon('t/edit', get_string('edit'))
            )
                . $OUTPUT->action_icon(
                    new moodle_url($baseurl, ['action' => 'delete', 'id' => $rule->id]),
                    new pix_icon('t/delete', get_string('delete'))
                );
            $table->data[] = [$term, s($rule->replacement), s($languages[$rule->lang] ?? $rule->lang), $actions];
        }
        return $out . html_writer::table($table);
    }

    /**
     * Renders the usage tab: anonymous totals of the last days, for the site and the busiest courses.
     *
     * @return string HTML.
     */
    public static function usage(): string {
        global $DB;

        $summary = usage_stats::summary(self::USAGE_DAYS, self::USAGE_COURSES);
        $out = html_writer::tag(
            'p',
            get_string('usageintro', 'local_readassist', self::USAGE_DAYS),
            ['class' => 'text-body-secondary']
        );

        $tiles = '';
        foreach ($summary['site'] as $feature => $total) {
            $tiles .= html_writer::div(
                html_writer::div(
                    html_writer::div(get_string('usage_' . $feature, 'local_readassist'), 'text-body-secondary small')
                    . html_writer::div(s(format_float($total, 0)), 'fs-3 fw-semibold'),
                    'card-body'
                ),
                'card bg-body-tertiary border-secondary-subtle flex-fill'
            );
        }
        $out .= html_writer::div($tiles, 'd-flex flex-wrap gap-3 mb-4');

        if (!$summary['courses']) {
            return $out . html_writer::tag('p', get_string('usagenone', 'local_readassist'), ['class' => 'text-body-secondary']);
        }

        $courseids = array_column($summary['courses'], 'courseid');
        $names = $DB->get_records_list('course', 'id', $courseids, '', 'id, fullname');
        $table = new html_table();
        $table->attributes['class'] = 'generaltable table-sm';
        $table->head = [get_string('course')];
        foreach (array_keys(usage_stats::FIELDS) as $feature) {
            $table->head[] = get_string('usage_' . $feature, 'local_readassist');
        }
        foreach ($summary['courses'] as $row) {
            $courseid = $row['courseid'];
            if ($courseid === (int)SITEID) {
                $name = s(get_string('usagesite', 'local_readassist'));
            } else if (isset($names[$courseid])) {
                $name = html_writer::link(
                    new moodle_url('/course/view.php', ['id' => $courseid]),
                    format_string($names[$courseid]->fullname, true, ['context' => context_course::instance($courseid)])
                );
            } else {
                continue;
            }
            $cells = [$name];
            foreach (array_keys(usage_stats::FIELDS) as $feature) {
                $cells[] = s(format_float($row[$feature], 0));
            }
            $table->data[] = $cells;
        }
        $out .= html_writer::tag('h3', get_string('usagecourses', 'local_readassist'), ['class' => 'h5']);
        return $out . html_writer::table($table);
    }

    /**
     * Renders the dictionary packs tab.
     *
     * @param string $settingsform Rendered catalogue and update settings form.
     * @param string $sourceform Rendered form to build from a URL, an upload or a dropped file.
     * @return string HTML.
     */
    public static function packs(string $settingsform, string $sourceform): string {
        $out = html_writer::tag('p', get_string('packsintro', 'local_readassist'), ['class' => 'text-body-secondary']);
        if (!sqlite_dict::is_supported()) {
            $out .= html_writer::div(get_string('packsnosqlite', 'local_readassist'), 'alert alert-warning');
        }
        if (!pack_catalog::is_manifest_url_valid()) {
            $out .= html_writer::div(get_string('manifesturlinsecure', 'local_readassist'), 'alert alert-danger');
        }
        $out .= self::disclosure(get_string('packsettings', 'local_readassist'), $settingsform);

        $out .= html_writer::tag('h3', get_string('packsinstalled', 'local_readassist'), ['class' => 'h5 mt-4']);
        $out .= self::installed_packs();

        $out .= html_writer::tag('h3', get_string('packscatalog', 'local_readassist'), ['class' => 'h5 mt-4']);
        $out .= html_writer::tag('p', get_string('packscatalogintro', 'local_readassist'), ['class' => 'text-body-secondary']);
        $out .= self::catalog();

        $out .= self::disclosure(
            get_string('packsownsource', 'local_readassist'),
            html_writer::tag('p', get_string('packsownsourceintro', 'local_readassist', html_writer::tag(
                'code',
                s(pack_manager::get_import_dir())
            )), ['class' => 'text-body-secondary']) . $sourceform
        );
        return $out . html_writer::tag('p', get_string(
            'packsfolder',
            'local_readassist',
            html_writer::tag('code', s(resolver::get_dictionary_dir()))
        ), ['class' => 'text-body-secondary small mt-3']);
    }

    /**
     * Renders a collapsible section.
     *
     * @param string $title Summary line.
     * @param string $content HTML shown when open.
     * @return string HTML.
     */
    private static function disclosure(string $title, string $content): string {
        return html_writer::tag(
            'details',
            html_writer::tag('summary', s($title), ['class' => 'fw-bold'])
                . html_writer::div($content, 'pt-3'),
            ['class' => 'border border-secondary-subtle rounded p-3 my-3 bg-body-tertiary']
        );
    }

    /**
     * Renders the installed packs, and the languages with a build under way or failed.
     *
     * @return string HTML.
     */
    private static function installed_packs(): string {
        $installed = resolver::get_installed_dictionaries();
        $langs = array_unique(array_merge(array_keys($installed), self::languages_with_status()));
        sort($langs);
        if (!$langs) {
            return html_writer::tag('p', get_string('packsnone', 'local_readassist'), ['class' => 'text-body-secondary']);
        }

        $table = new html_table();
        $table->attributes['class'] = 'generaltable table-sm';
        $table->head = [
            get_string('language'),
            get_string('packsourcename', 'local_readassist'),
            get_string('packentries', 'local_readassist'),
            get_string('size'),
            get_string('packbuilt', 'local_readassist'),
            get_string('status', 'local_readassist'),
            get_string('actions'),
        ];
        foreach ($langs as $lang) {
            $pack = $installed[$lang] ?? null;
            $meta = $pack ? sqlite_dict::info($lang) : [];
            $table->data[] = [
                s(self::language_name($lang)) . ' ' . html_writer::tag('code', s($lang)),
                s($meta['sourcename'] ?? pack_manager::get_status($lang)->source ?? '-'),
                isset($meta['entries']) ? format_float((float)$meta['entries'], 0) : '-',
                $pack ? display_size($pack->size) : '-',
                isset($meta['built']) ? userdate((int)$meta['built'], get_string('strftimedatetimeshort', 'langconfig')) : '-',
                self::status_badge($lang, (bool)$pack),
                $pack && !pack_manager::is_busy($lang) ? self::pack_actions($lang, !empty($meta['sourceurl'])) : '',
            ];
        }
        return html_writer::table($table);
    }

    /**
     * Renders the Rebuild and Delete buttons of an installed pack.
     *
     * @param string $lang Language code of the pack.
     * @param bool $rebuildable Whether the pack was built from a URL and can be rebuilt.
     * @return string HTML.
     */
    private static function pack_actions(string $lang, bool $rebuildable): string {
        global $OUTPUT;
        $actions = '';
        if ($rebuildable) {
            $actions .= $OUTPUT->single_button(
                self::url('packs', ['action' => 'rebuild', 'lang' => $lang]),
                get_string('packrebuild', 'local_readassist'),
                'post',
                ['type' => 'secondary']
            );
        }
        $actions .= $OUTPUT->single_button(
            self::url('packs', ['action' => 'deletepack', 'lang' => $lang]),
            get_string('delete'),
            'get',
            ['type' => 'danger']
        );
        return html_writer::div($actions, 'd-flex flex-wrap gap-2');
    }

    /**
     * Renders the catalogue of sources with their Install buttons.
     *
     * @return string HTML.
     */
    private static function catalog(): string {
        global $OUTPUT;

        $catalog = pack_catalog::get_catalog();
        if (!$catalog) {
            return html_writer::tag('p', get_string('packscatalogempty', 'local_readassist'), ['class' => 'text-body-secondary']);
        }
        $installed = resolver::get_installed_dictionaries();

        $table = new html_table();
        $table->attributes['class'] = 'generaltable table-sm';
        $table->head = [
            get_string('language'),
            get_string('packedition', 'local_readassist'),
            get_string('packsourcesize', 'local_readassist'),
            get_string('actions'),
        ];
        foreach ($catalog as $source) {
            $name = html_writer::tag('strong', s($source->name)) . ' ' . html_writer::tag('code', s($source->lang));
            if ($source->note !== '') {
                $name .= html_writer::div(s($source->note), 'small text-body-secondary');
            }
            if (pack_manager::is_busy($source->lang)) {
                $action = self::status_badge($source->lang, isset($installed[$source->lang]));
            } else {
                $replaces = isset($installed[$source->lang]);
                $action = $OUTPUT->single_button(
                    self::url('packs', ['action' => 'install', 'source' => $source->id]),
                    get_string($replaces ? 'packinstallreplace' : 'packinstall', 'local_readassist'),
                    'post',
                    ['type' => $replaces ? 'secondary' : 'primary']
                );
            }
            $table->data[] = [
                $name,
                s($source->edition),
                $source->sourcemb > 0 ? display_size($source->sourcemb * 1048576) : '-',
                $action,
            ];
        }
        return html_writer::table($table);
    }

    /**
     * Renders the build status of a language as a badge.
     *
     * @param string $lang Language code of the pack.
     * @param bool $installed Whether a pack of the language is installed.
     * @return string HTML.
     */
    private static function status_badge(string $lang, bool $installed): string {
        $status = pack_manager::get_status($lang);
        $state = $status->state ?? pack_manager::STATE_DONE;
        $running = [pack_manager::STATE_QUEUED, pack_manager::STATE_DOWNLOADING, pack_manager::STATE_BUILDING];
        if (in_array($state, $running, true) && !pack_manager::is_busy($lang)) {
            $state = 'stalled';
        }
        $variants = [
            pack_manager::STATE_QUEUED => 'info',
            pack_manager::STATE_DOWNLOADING => 'info',
            pack_manager::STATE_BUILDING => 'info',
            pack_manager::STATE_FAILED => 'danger',
            'stalled' => 'warning',
        ];
        if (!isset($variants[$state])) {
            return $installed ? html_writer::span(get_string('packready', 'local_readassist'), 'badge text-bg-success') : '-';
        }
        $a = (object)[
            'progress' => format_float((float)($status->progress ?? 0), 0),
            'message' => s($status->message ?? ''),
        ];
        $badge = html_writer::span(get_string('packstate_' . $state, 'local_readassist', $a), 'badge text-bg-' . $variants[$state]);
        if ($state === pack_manager::STATE_FAILED && $a->message !== '') {
            $badge .= html_writer::div($a->message, 'small text-danger mt-1');
        }
        return $badge;
    }

    /**
     * Returns the languages that have a recorded build status.
     *
     * @return string[] Language codes.
     */
    private static function languages_with_status(): array {
        $langs = [];
        foreach (array_keys((array)get_config('local_readassist')) as $name) {
            if (str_starts_with($name, 'packstatus_')) {
                $langs[] = substr($name, strlen('packstatus_'));
            }
        }
        return $langs;
    }

    /**
     * Returns the name of a language.
     *
     * @param string $lang Language code such as de or pt_br.
     * @return string
     */
    private static function language_name(string $lang): string {
        $languages = get_string_manager()->get_list_of_languages();
        return $languages[$lang] ?? $languages[explode('_', $lang)[0]] ?? $lang;
    }
}
