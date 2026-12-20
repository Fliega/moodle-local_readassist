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
use context_system;
use html_table;
use html_writer;
use local_readassist\local\pronunciation;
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
    public const TABS = ['overview', 'policy', 'pronunciation', 'packs'];

    /** @var int Most overrides listed on the overview. */
    private const OVERRIDE_LIMIT = 50;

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
        if (!class_exists('\SQLite3')) {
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
                html_writer::link($context->get_url(), s($context->get_context_name(true, true))),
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
        global $OUTPUT;

        $languages = pronunciation::language_options();
        $rules = pronunciation::list_rules((int)context_system::instance()->id);

        $out = html_writer::tag('p', get_string('pronintro', 'local_readassist'), ['class' => 'text-body-secondary']);
        $out .= html_writer::div(
            $OUTPUT->single_button(
                self::url('pronunciation', ['action' => 'edit']),
                get_string('pronadd', 'local_readassist'),
                'get',
                ['type' => 'primary']
            ),
            'mb-3'
        );
        if (!$rules) {
            return $out . html_writer::tag('p', get_string('pronnone', 'local_readassist'), ['class' => 'text-body-secondary']);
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
                self::url('pronunciation', ['action' => 'edit', 'id' => $rule->id]),
                new pix_icon('t/edit', get_string('edit'))
            )
                . $OUTPUT->action_icon(
                    self::url('pronunciation', ['action' => 'delete', 'id' => $rule->id]),
                    new pix_icon('t/delete', get_string('delete'))
                );
            $table->data[] = [$term, s($rule->replacement), s($languages[$rule->lang] ?? $rule->lang), $actions];
        }
        return $out . html_writer::table($table);
    }

    /**
     * Renders the installed dictionary packs.
     *
     * @return string HTML.
     */
    public static function packs(): string {
        $languages = get_string_manager()->get_list_of_languages();
        $packs = resolver::get_installed_dictionaries();

        $out = html_writer::tag('p', get_string('packsintro', 'local_readassist'), ['class' => 'text-body-secondary']);
        if (!class_exists('\SQLite3')) {
            $out .= html_writer::div(get_string('packsnosqlite', 'local_readassist'), 'alert alert-warning');
        }
        $out .= html_writer::tag('p', get_string(
            'packsfolder',
            'local_readassist',
            html_writer::tag('code', s(resolver::get_dictionary_dir()))
        ));

        if (!$packs) {
            return $out . html_writer::tag('p', get_string('packsnone', 'local_readassist'), ['class' => 'text-body-secondary']);
        }

        $table = new html_table();
        $table->attributes['class'] = 'generaltable table-sm';
        $table->head = [
            get_string('language'),
            get_string('packcode', 'local_readassist'),
            get_string('size'),
            get_string('lastmodified'),
        ];
        foreach ($packs as $pack) {
            $primary = explode('_', $pack->lang)[0];
            $table->data[] = [
                s($languages[$primary] ?? $pack->lang),
                html_writer::tag('code', s($pack->lang)),
                display_size($pack->size),
                userdate($pack->timemodified, get_string('strftimedatetimeshort', 'langconfig')),
            ];
        }
        return $out . html_writer::table($table);
    }
}
