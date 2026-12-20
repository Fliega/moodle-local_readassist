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

use context;
use context_system;
use dml_missing_record_exception;
use invalid_parameter_exception;
use stdClass;

/**
 * Pronunciation rules: terms that speech reads in a different way, for the whole site or for one course.
 *
 * @package    local_readassist
 * @author     Fliega
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class pronunciation {
    /** @var string Rules table. */
    public const TABLE = 'local_readassist_pron';

    /** @var string Language value for rules that apply to every language. */
    public const ALL_LANGUAGES = '*';

    /** @var string[] Pattern tokens that browsers can't run. */
    private const UNSUPPORTED_TOKENS = ['(?>', '*+', '++', '?+', '}+', '(?R', '(?P', '\\A', '\\Z', '\\z', '\\G'];

    /**
     * Returns the language menu for a rule.
     *
     * @return string[] Code => name, starting with every language.
     */
    public static function language_options(): array {
        return [self::ALL_LANGUAGES => get_string('alllanguages', 'local_readassist')]
            + get_string_manager()->get_list_of_languages();
    }

    /**
     * Whether a pattern compiles and only uses syntax that both PHP and browsers support.
     *
     * @param string $pattern Pattern without delimiters.
     * @return bool
     */
    public static function is_valid_pattern(string $pattern): bool {
        if ($pattern === '' || strpos($pattern, "\x01") !== false) {
            return false;
        }
        foreach (self::UNSUPPORTED_TOKENS as $token) {
            if (strpos($pattern, $token) !== false) {
                return false;
            }
        }
        // Control character delimiters can't clash with anything typed into the form.
        return @preg_match("\x01" . $pattern . "\x01u", '') !== false;
    }

    /**
     * Lists the rules of a context.
     *
     * @param int $contextid System or course context id.
     * @return stdClass[]
     */
    public static function list_rules(int $contextid): array {
        global $DB;
        return array_values($DB->get_records(self::TABLE, ['contextid' => $contextid], 'lang ASC, term ASC, id ASC'));
    }

    /**
     * Counts the rules of a context.
     *
     * @param int $contextid System or course context id.
     * @return int
     */
    public static function count_rules(int $contextid): int {
        global $DB;
        return $DB->count_records(self::TABLE, ['contextid' => $contextid]);
    }

    /**
     * Returns one rule of a context.
     *
     * @param int $id Rule id.
     * @param int $contextid Context the rule must belong to.
     * @return stdClass
     * @throws dml_missing_record_exception When the rule does not exist in that context.
     */
    public static function get_rule(int $id, int $contextid): stdClass {
        global $DB;
        return $DB->get_record(self::TABLE, ['id' => $id, 'contextid' => $contextid], '*', MUST_EXIST);
    }

    /**
     * Adds or updates a rule.
     *
     * @param int $contextid System or course context id.
     * @param stdClass $data With term, replacement, lang, isregex and an optional id.
     * @return int Rule id.
     */
    public static function save_rule(int $contextid, stdClass $data): int {
        global $DB;

        $term = trim((string)$data->term);
        $replacement = trim((string)$data->replacement);
        $lang = (string)$data->lang;
        $isregex = !empty($data->isregex);
        if ($term === '' || $replacement === '' || !array_key_exists($lang, self::language_options())) {
            throw new invalid_parameter_exception('Incomplete pronunciation rule.');
        }
        if ($isregex && !self::is_valid_pattern($term)) {
            throw new invalid_parameter_exception('Invalid pronunciation pattern.');
        }

        $record = (object)[
            'contextid' => $contextid,
            'lang' => $lang,
            'term' => $term,
            'replacement' => $replacement,
            'isregex' => $isregex ? 1 : 0,
            'timemodified' => time(),
        ];
        if (!empty($data->id)) {
            $record->id = (int)self::get_rule((int)$data->id, $contextid)->id;
            $DB->update_record(self::TABLE, $record);
            return $record->id;
        }
        $record->timecreated = $record->timemodified;
        return (int)$DB->insert_record(self::TABLE, $record);
    }

    /**
     * Deletes a rule.
     *
     * @param int $id Rule id.
     * @param int $contextid Context the rule must belong to.
     * @return void
     */
    public static function delete_rule(int $id, int $contextid): void {
        global $DB;
        $DB->delete_records(self::TABLE, ['id' => $id, 'contextid' => $contextid]);
    }

    /**
     * Returns the rules that speech applies on a page: site rules, then course rules, for one language.
     *
     * @param context $context Page context.
     * @param string $lang Reading language, such as en or de_ch.
     * @return array[] Each with term, replacement and isregex.
     */
    public static function rules_for_page(context $context, string $lang): array {
        global $DB;

        $contextids = [context_system::instance()->id];
        $coursecontext = $context->get_course_context(false);
        if ($coursecontext) {
            $contextids[] = (int)$coursecontext->id;
        }
        $primary = explode('_', $lang)[0];

        [$ctxsql, $params] = $DB->get_in_or_equal($contextids, SQL_PARAMS_NAMED, 'ctx');
        [$langsql, $langparams] = $DB->get_in_or_equal(
            array_unique([self::ALL_LANGUAGES, $primary, $lang]),
            SQL_PARAMS_NAMED,
            'lang'
        );
        $records = $DB->get_records_select(
            self::TABLE,
            "contextid $ctxsql AND lang $langsql",
            $params + $langparams,
            'contextid ASC, id ASC',
            'id, term, replacement, isregex'
        );

        $rules = [];
        foreach ($records as $record) {
            $rules[] = [
                'term' => (string)$record->term,
                'replacement' => (string)$record->replacement,
                'isregex' => !empty($record->isregex),
            ];
        }
        return $rules;
    }

    /**
     * Removes every rule of a context, for example when the course is deleted.
     *
     * @param int $contextid Context id.
     * @return void
     */
    public static function delete_context_rules(int $contextid): void {
        global $DB;
        $DB->delete_records(self::TABLE, ['contextid' => $contextid]);
    }

    /**
     * Removes the rules of contexts that no longer exist.
     *
     * @return int Number of rules removed.
     */
    public static function delete_orphaned_rules(): int {
        global $DB;
        $select = 'NOT EXISTS (SELECT 1 FROM {context} ctx WHERE ctx.id = {' . self::TABLE . '}.contextid)';
        $count = $DB->count_records_select(self::TABLE, $select);
        if ($count) {
            $DB->delete_records_select(self::TABLE, $select);
        }
        return $count;
    }
}
