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
use core_text;
use local_readassist\policy\resolver;
use stdClass;

/**
 * Writes the policies and pronunciation rules of a backup into the restored course and activities.
 *
 * Values come from a backup file, which may have been made on another site or edited, so each one is checked the
 * same way as a value typed into the forms.
 *
 * @package    local_readassist
 * @author     Fliega
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class restore_helper {
    /** @var int[] Modes a restored policy may hold. */
    private const MODES = [
        resolver::MODE_INHERIT, resolver::MODE_BLOCKED, resolver::MODE_EXAM_SAFE, resolver::MODE_FULL,
    ];

    /**
     * Restores the policy of a course or activity.
     *
     * @param context $context Restored course or activity context.
     * @param stdClass $data Policy from the backup.
     * @param int $userid User restoring.
     * @return bool Whether the policy changed.
     */
    public static function restore_policy(context $context, stdClass $data, int $userid): bool {
        $level = (int)$context->contextlevel;
        if (($level !== CONTEXT_COURSE && $level !== CONTEXT_MODULE) || !self::can_configure($context, $userid)) {
            return false;
        }
        $mode = isset($data->mode) ? (int)$data->mode : resolver::MODE_INHERIT;
        if (!in_array($mode, self::MODES, true)) {
            return false;
        }
        $locks = [];
        foreach (resolver::LOCKS as $lock) {
            $locks[$lock] = !empty($data->{'lock' . $lock});
        }
        return resolver::save_rule($context, $mode, $locks);
    }

    /**
     * Adds a pronunciation rule of the backup to the restored course, unless the course has the same rule.
     *
     * @param context $context Restored course context.
     * @param stdClass $data Rule from the backup.
     * @param int $userid User restoring.
     * @return int|null Id of the new rule, or null when nothing was added.
     */
    public static function restore_pronunciation_rule(context $context, stdClass $data, int $userid): ?int {
        global $DB;

        if ((int)$context->contextlevel !== CONTEXT_COURSE || !self::can_configure($context, $userid)) {
            return null;
        }
        $term = trim((string)($data->term ?? ''));
        $replacement = trim((string)($data->replacement ?? ''));
        $isregex = !empty($data->isregex) ? 1 : 0;
        $lang = (string)($data->lang ?? '');
        if ($lang !== pronunciation::ALL_LANGUAGES) {
            $lang = resolver::clean_language($lang);
        }
        $valid = $term !== '' && $replacement !== '' && $lang !== ''
            && core_text::strlen($term) <= 128 && core_text::strlen($replacement) <= 255
            && (!$isregex || pronunciation::is_valid_pattern($term));
        if (!$valid) {
            return null;
        }

        $record = ['contextid' => (int)$context->id, 'lang' => $lang, 'term' => $term, 'isregex' => $isregex];
        // Compared here: some databases take \d and \D, or "resume" and "résumé", for the same term.
        if (in_array($term, $DB->get_records_menu(pronunciation::TABLE, $record, '', 'id, term'), true)) {
            return null;
        }
        $now = time();
        $record += ['replacement' => $replacement, 'timecreated' => $now, 'timemodified' => $now];
        return (int)$DB->insert_record(pronunciation::TABLE, (object)$record);
    }

    /**
     * Whether the user restoring may set ReadAssist policies in the context.
     *
     * A course made by the restore has no role assignments yet, so its category decides, as in the course form.
     *
     * @param context $context Course or activity context.
     * @param int $userid User restoring.
     * @return bool
     */
    public static function can_configure(context $context, int $userid): bool {
        if (has_capability('local/readassist:configurecourse', $context, $userid)) {
            return true;
        }
        $course = $context->get_course_context(false);
        $category = $course ? $course->get_parent_context() : null;
        return $category instanceof context && has_capability('local/readassist:configurecourse', $category, $userid);
    }
}
