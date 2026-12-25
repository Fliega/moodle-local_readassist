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

namespace local_readassist\policy;

use cache;
use coding_exception;
use context;
use core_useragent;
use invalid_parameter_exception;
use local_readassist\event\policy_updated;
use local_readassist\event\site_policy_updated;
use stdClass;

/**
 * Resolves the ReadAssist policy that applies in a context.
 *
 * The cascade runs Site > Course category (every level) > Course > Activity. The site policy is the baseline and
 * any tier may change it, but once a tier sets Exam-Safe or No-Go, the tiers below it can only make the policy
 * stricter. Feature locks add up down the cascade. Safe Exam Browser always lowers Full Study to Exam-Safe while the
 * site keeps the exam browser lockdown on.
 *
 * @package    local_readassist
 * @author     Fliega
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class resolver {
    /** @var int Use the policy of the parent context. */
    public const MODE_INHERIT = -1;

    /** @var int No-Go zone: ReadAssist does not load at all. */
    public const MODE_BLOCKED = 0;

    /** @var int Exam-Safe: speech and line spotlight only. */
    public const MODE_EXAM_SAFE = 1;

    /** @var int Full study tools. */
    public const MODE_FULL = 2;

    /** @var string[] Study features that a policy can lock while the mode stays Full Study. */
    public const LOCKS = ['dictionary', 'tldr', 'bionic', 'exports'];

    /** @var int[] Context levels that can hold a policy override. */
    public const OVERRIDE_LEVELS = [CONTEXT_COURSECAT, CONTEXT_COURSE, CONTEXT_MODULE];

    /** @var string Policy override table. */
    public const TABLE = 'local_readassist_policy';

    /** @var string User preference holding the reading language chosen by the user. */
    public const PREF_LANG = 'local_readassist_lang';

    /** @var string Cache of the policy rules, keyed by context id. Contexts without a rule hold 0. */
    public const CACHE_RULES = 'rules';

    /** @var string Folder inside $CFG->dataroot that holds everything ReadAssist stores on disk. */
    public const DATAROOT_DIR = 'readassist';

    /**
     * Resolves the effective policy for a context.
     *
     * @param context $context Page or activity context.
     * @param string|null $useragent User agent to check for Safe Exam Browser, null for the current request.
     * @return array Policy, ready to pass to the page as JSON.
     */
    public static function resolve(context $context, ?string $useragent = null): array {
        $site = self::get_site_policy();
        $mode = $site->mode;
        $locks = $site->locks;
        $ceiling = self::MODE_FULL;
        $cascade = [];

        foreach (self::get_cascade_rules($context) as [$ctx, $rule]) {
            $rulemode = (int)$rule->mode;
            if ($rulemode !== self::MODE_INHERIT) {
                $mode = min($rulemode, $ceiling);
                $ceiling = min($ceiling, $rulemode);
            }
            foreach (self::LOCKS as $lock) {
                $locks[$lock] = $locks[$lock] || !empty($rule->{'lock' . $lock});
            }
            $cascade[] = [
                'contextid' => (int)$ctx->id,
                'contextlevel' => (int)$ctx->contextlevel,
                'name' => $ctx->get_context_name(false, true, false),
                'mode' => $rulemode,
            ];
        }

        if (!$site->enabled) {
            $mode = self::MODE_BLOCKED;
        }

        $seb = $site->seblockdown && self::is_safe_exam_browser($useragent);
        $sebforced = $seb && $mode === self::MODE_FULL;
        if ($sebforced) {
            $mode = self::MODE_EXAM_SAFE;
        }

        $dictionaries = array_keys(self::get_installed_dictionaries());
        $full = $mode === self::MODE_FULL;
        $coursecontext = $context->get_course_context(false);

        return [
            'enabled' => $mode > self::MODE_BLOCKED,
            'mode' => $mode,
            'sitedisabled' => !$site->enabled,
            'seb' => $seb,
            'sebforced' => $sebforced,
            'contextid' => (int)$context->id,
            'contextlevel' => (int)$context->contextlevel,
            'courseid' => $coursecontext ? (int)$coursecontext->instanceid : (int)SITEID,
            'lang' => self::resolve_language($context),
            'dictionaries' => $dictionaries,
            'canconfigure' => has_capability('local/readassist:configurecourse', $context),
            'locks' => $locks,
            'features' => [
                'tts' => $mode >= self::MODE_EXAM_SAFE,
                'spotlight' => $mode >= self::MODE_EXAM_SAFE,
                'readingaids' => $mode >= self::MODE_EXAM_SAFE,
                'study' => $full,
                'dictionary' => $full && !$locks['dictionary'] && !empty($dictionaries),
                'tldr' => $full && !$locks['tldr'],
                'bionic' => $full && !$locks['bionic'],
                'exports' => $full && !$locks['exports'] && !$seb,
                'shortcuts' => !$seb,
            ],
            'cascade' => $cascade,
        ];
    }

    /**
     * Returns the site-wide policy from the plugin settings.
     *
     * @return stdClass With enabled, mode, seblockdown and locks.
     */
    public static function get_site_policy(): stdClass {
        $config = get_config('local_readassist');
        $mode = isset($config->defaultmode) ? (int)$config->defaultmode : self::MODE_FULL;
        if (!in_array($mode, [self::MODE_BLOCKED, self::MODE_EXAM_SAFE, self::MODE_FULL], true)) {
            $mode = self::MODE_FULL;
        }
        $locks = [];
        foreach (self::LOCKS as $lock) {
            $locks[$lock] = !empty($config->{'lock' . $lock});
        }
        return (object)[
            'enabled' => !isset($config->enabled) || !empty($config->enabled),
            'mode' => $mode,
            'seblockdown' => !isset($config->seblockdown) || !empty($config->seblockdown),
            'locks' => $locks,
        ];
    }

    /**
     * Saves the site-wide policy and logs the change.
     *
     * @param bool $enabled Whether ReadAssist loads anywhere on the site.
     * @param int $mode Site default mode (not inherit).
     * @param array $locks Lock name => bool.
     * @param bool $seblockdown Whether Safe Exam Browser forces Exam-Safe mode.
     * @param bool $log Whether to fire the site_policy_updated event when something changed.
     * @return bool Whether anything changed.
     */
    public static function save_site_policy(bool $enabled, int $mode, array $locks, bool $seblockdown, bool $log = true): bool {
        if (!in_array($mode, [self::MODE_BLOCKED, self::MODE_EXAM_SAFE, self::MODE_FULL], true)) {
            throw new invalid_parameter_exception('Invalid site policy mode: ' . $mode);
        }
        $config = get_config('local_readassist');
        $values = ['enabled' => $enabled ? 1 : 0, 'defaultmode' => $mode, 'seblockdown' => $seblockdown ? 1 : 0];
        foreach (self::LOCKS as $lock) {
            $values['lock' . $lock] = empty($locks[$lock]) ? 0 : 1;
        }

        $changed = false;
        foreach ($values as $name => $value) {
            if (!isset($config->{$name}) || (string)$config->{$name} !== (string)$value) {
                set_config($name, $value, 'local_readassist');
                $changed = true;
            }
        }

        if ($changed && $log) {
            site_policy_updated::create([
                'other' => ['enabled' => $enabled, 'mode' => $mode, 'seblockdown' => $seblockdown],
            ])->trigger();
        }
        return $changed;
    }

    /**
     * Returns the override rules along the context path, from the top category down to the context itself.
     *
     * @param context $context Context to resolve.
     * @return array List of [context, rule record] pairs.
     */
    private static function get_cascade_rules(context $context): array {
        global $DB;

        $path = [];
        foreach (array_reverse($context->get_parent_contexts(true)) as $ctx) {
            if (in_array((int)$ctx->contextlevel, self::OVERRIDE_LEVELS, true)) {
                $path[(int)$ctx->id] = $ctx;
            }
        }
        if (!$path) {
            return [];
        }

        $cache = cache::make('local_readassist', self::CACHE_RULES);
        $rules = $cache->get_many(array_keys($path));
        $missing = array_keys(array_filter($rules, fn($rule) => $rule === false));
        if ($missing) {
            $found = $DB->get_records_list(self::TABLE, 'contextid', $missing, '', 'contextid, ' . self::rule_fields());
            $fill = [];
            foreach ($missing as $id) {
                $fill[$id] = $found[$id] ?? 0;
                $rules[$id] = $fill[$id];
            }
            $cache->set_many($fill);
        }

        $result = [];
        foreach ($path as $id => $ctx) {
            if (!empty($rules[$id])) {
                $result[] = [$ctx, $rules[$id]];
            }
        }
        return $result;
    }

    /**
     * Returns the policy override stored for a context.
     *
     * @param context $context Category, course or module context.
     * @return stdClass|null The rule, or null when the context inherits everything.
     */
    public static function get_rule(context $context): ?stdClass {
        global $DB;
        $rule = $DB->get_record(self::TABLE, ['contextid' => $context->id]);
        return $rule ?: null;
    }

    /**
     * Saves the policy override of a context and logs the change. Inherit with no locks removes the override.
     *
     * @param context $context Category, course or module context.
     * @param int $mode One of the MODE_ constants.
     * @param array $locks Lock name => bool.
     * @return bool Whether anything changed.
     */
    public static function save_rule(context $context, int $mode, array $locks = []): bool {
        global $DB;

        if (!in_array((int)$context->contextlevel, self::OVERRIDE_LEVELS, true)) {
            throw new coding_exception('ReadAssist policies can only be set on categories, courses and activities.');
        }
        if (!in_array($mode, [self::MODE_INHERIT, self::MODE_BLOCKED, self::MODE_EXAM_SAFE, self::MODE_FULL], true)) {
            throw new invalid_parameter_exception('Invalid policy mode: ' . $mode);
        }

        $record = (object)['contextid' => (int)$context->id, 'mode' => $mode];
        $haslock = false;
        foreach (self::LOCKS as $lock) {
            $record->{'lock' . $lock} = empty($locks[$lock]) ? 0 : 1;
            $haslock = $haslock || !empty($locks[$lock]);
        }

        $existing = $DB->get_record(self::TABLE, ['contextid' => $context->id]);
        if ($mode === self::MODE_INHERIT && !$haslock) {
            if (!$existing) {
                return false;
            }
            $DB->delete_records(self::TABLE, ['id' => $existing->id]);
            self::rule_changed($context, (int)$existing->id, $mode);
            return true;
        }

        if ($existing && !self::differs($existing, $record)) {
            return false;
        }
        $record->timemodified = time();
        if ($existing) {
            $record->id = (int)$existing->id;
            $DB->update_record(self::TABLE, $record);
        } else {
            $record->timecreated = $record->timemodified;
            $record->id = (int)$DB->insert_record(self::TABLE, $record);
        }
        self::rule_changed($context, $record->id, $mode);
        return true;
    }

    /**
     * Whether a stored rule has a different mode or locks than a new one.
     *
     * @param stdClass $existing Stored rule.
     * @param stdClass $record New rule.
     * @return bool
     */
    private static function differs(stdClass $existing, stdClass $record): bool {
        if ((int)$existing->mode !== (int)$record->mode) {
            return true;
        }
        foreach (self::LOCKS as $lock) {
            if ((int)$existing->{'lock' . $lock} !== (int)$record->{'lock' . $lock}) {
                return true;
            }
        }
        return false;
    }

    /**
     * Drops the cached rule of a context and logs the change.
     *
     * @param context $context Context of the rule.
     * @param int $ruleid Rule id.
     * @param int $mode New mode.
     * @return void
     */
    private static function rule_changed(context $context, int $ruleid, int $mode): void {
        cache::make('local_readassist', self::CACHE_RULES)->delete((int)$context->id);
        policy_updated::create([
            'context' => $context,
            'objectid' => $ruleid,
            'other' => ['mode' => $mode],
        ])->trigger();
    }

    /**
     * Removes the policy override of a context, for example when the context is deleted.
     *
     * @param int $contextid Context id.
     * @return void
     */
    public static function delete_rule(int $contextid): void {
        global $DB;
        $DB->delete_records(self::TABLE, ['contextid' => $contextid]);
        cache::make('local_readassist', self::CACHE_RULES)->delete($contextid);
    }

    /**
     * Removes the policy overrides of contexts that no longer exist.
     *
     * Deleting a course removes its activities without an event for each, so their rules are found this way.
     *
     * @return int Number of rules removed.
     */
    public static function delete_orphaned_rules(): int {
        global $DB;
        $select = 'NOT EXISTS (SELECT 1 FROM {context} ctx WHERE ctx.id = {' . self::TABLE . '}.contextid)';
        $count = $DB->count_records_select(self::TABLE, $select);
        if ($count) {
            $DB->delete_records_select(self::TABLE, $select);
            cache::make('local_readassist', self::CACHE_RULES)->purge();
        }
        return $count;
    }

    /**
     * Whether the request comes from Safe Exam Browser.
     *
     * @param string|null $useragent User agent to check, null for the current request.
     * @return bool
     */
    public static function is_safe_exam_browser(?string $useragent = null): bool {
        if ($useragent === null) {
            $configkeyhash = $_SERVER['HTTP_X_SAFEEXAMBROWSER_CONFIGKEYHASH'] ?? '';
            if ($configkeyhash !== '') {
                return true;
            }
            $useragent = (string)core_useragent::get_user_agent_string();
        }
        return (bool)preg_match('~(^|[\s;(])SEB/\d~', $useragent);
    }

    /**
     * Resolves the reading language: user preference, then course language, then session language, then English.
     *
     * The closest lang attribute in the page is applied in the browser on top of this.
     *
     * @param context $context Page context.
     * @return string Moodle style language code, such as en or de_ch.
     */
    public static function resolve_language(context $context): string {
        $preference = self::clean_language((string)get_user_preferences(self::PREF_LANG, ''));
        if ($preference !== '') {
            return $preference;
        }

        $coursecontext = $context->get_course_context(false);
        if ($coursecontext && (int)$coursecontext->instanceid !== (int)SITEID) {
            $courselang = self::clean_language((string)get_course((int)$coursecontext->instanceid)->lang);
            if ($courselang !== '') {
                return $courselang;
            }
        }

        $current = self::clean_language((string)current_language());
        return $current !== '' ? $current : 'en';
    }

    /**
     * Normalises a language code, or returns an empty string when it is not one.
     *
     * @param string $lang Code such as en, de_ch or pt-BR.
     * @return string Lower case code with underscores, or ''.
     */
    public static function clean_language(string $lang): string {
        $lang = str_replace('-', '_', strtolower(trim($lang)));
        return preg_match('/^[a-z]{2,3}(_[a-z0-9]{2,8}){0,2}$/', $lang) ? $lang : '';
    }

    /**
     * Returns the folder that holds the dictionary packs.
     *
     * @return string Absolute path, which may not exist yet.
     */
    public static function get_dictionary_dir(): string {
        global $CFG;
        return $CFG->dataroot . '/' . self::DATAROOT_DIR . '/dict';
    }

    /**
     * Lists the dictionary packs installed in the dataroot.
     *
     * @return stdClass[] Keyed by language code, each with lang, size and timemodified.
     */
    public static function get_installed_dictionaries(): array {
        $dir = self::get_dictionary_dir();
        if (!is_dir($dir)) {
            return [];
        }
        $packs = [];
        foreach (glob($dir . '/*.sqlite') ?: [] as $file) {
            $lang = self::clean_language(basename($file, '.sqlite'));
            $size = is_readable($file) ? (int)filesize($file) : 0;
            if ($lang === '' || $size === 0) {
                continue;
            }
            $packs[$lang] = (object)['lang' => $lang, 'size' => $size, 'timemodified' => (int)filemtime($file)];
        }
        ksort($packs);
        return $packs;
    }

    /**
     * Returns the policy modes as menu options.
     *
     * @param bool $includeinherit Whether to offer Inherit.
     * @return string[] Mode => label.
     */
    public static function mode_options(bool $includeinherit = true): array {
        $options = [];
        if ($includeinherit) {
            $options[self::MODE_INHERIT] = get_string('mode_inherit', 'local_readassist');
        }
        $options[self::MODE_FULL] = get_string('mode_full', 'local_readassist');
        $options[self::MODE_EXAM_SAFE] = get_string('mode_examsafe', 'local_readassist');
        $options[self::MODE_BLOCKED] = get_string('mode_blocked', 'local_readassist');
        return $options;
    }

    /**
     * Returns the short label of a mode.
     *
     * @param int $mode One of the MODE_ constants.
     * @return string
     */
    public static function mode_label(int $mode): string {
        $options = self::mode_options();
        return $options[$mode] ?? $options[self::MODE_INHERIT];
    }

    /**
     * Returns the fields read from the policy table.
     *
     * @return string Comma separated field list, without contextid.
     */
    private static function rule_fields(): string {
        $fields = ['id', 'mode'];
        foreach (self::LOCKS as $lock) {
            $fields[] = 'lock' . $lock;
        }
        return implode(', ', $fields);
    }
}
