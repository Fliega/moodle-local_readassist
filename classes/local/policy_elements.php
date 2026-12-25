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

use local_readassist\policy\resolver;
use MoodleQuickForm;
use stdClass;

/**
 * Adds the policy fields to Moodle forms: course settings, activity settings, category and site policy forms.
 *
 * @package    local_readassist
 * @author     Fliega
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class policy_elements {
    /** @var string Name of the mode field. */
    public const MODE = 'readassist_mode';

    /** @var string Prefix of the lock fields. */
    public const LOCK_PREFIX = 'readassist_lock';

    /**
     * Adds the mode menu and the feature locks.
     *
     * @param MoodleQuickForm $mform Form to extend.
     * @param string|null $header Section heading, or null to add the fields to the current section.
     * @param bool $includeinherit Whether Inherit is offered.
     * @return void
     */
    public static function add(MoodleQuickForm $mform, ?string $header, bool $includeinherit = true): void {
        if ($header !== null) {
            $mform->addElement('header', 'readassist_header', $header);
        }

        $mform->addElement(
            'select',
            self::MODE,
            get_string('policymode', 'local_readassist'),
            resolver::mode_options($includeinherit)
        );
        $mform->addHelpButton(self::MODE, 'policymode', 'local_readassist');
        $mform->setType(self::MODE, PARAM_INT);
        $mform->setDefault(self::MODE, $includeinherit ? resolver::MODE_INHERIT : resolver::MODE_FULL);

        $checkboxes = [];
        foreach (resolver::LOCKS as $lock) {
            $checkboxes[] = $mform->createElement('advcheckbox', $lock, '', get_string('lock' . $lock, 'local_readassist'));
        }
        // Boost lays groups out as a wrapping flex row, where a line break has no effect.
        $mform->addGroup(
            $checkboxes,
            self::LOCK_PREFIX,
            get_string('locks', 'local_readassist'),
            '<div class="w-100"></div>'
        );
        $mform->addHelpButton(self::LOCK_PREFIX, 'locks', 'local_readassist');
        $mform->hideIf(self::LOCK_PREFIX, self::MODE, 'in', [resolver::MODE_BLOCKED, resolver::MODE_EXAM_SAFE]);
    }

    /**
     * Sets the field values from a stored rule.
     *
     * @param MoodleQuickForm $mform Form holding the fields.
     * @param stdClass|null $rule Stored rule, or null for none.
     * @return void
     */
    public static function set_defaults(MoodleQuickForm $mform, ?stdClass $rule): void {
        if (!$rule || !$mform->elementExists(self::MODE)) {
            return;
        }
        $mform->setDefault(self::MODE, (int)$rule->mode);
        $locks = [];
        foreach (resolver::LOCKS as $lock) {
            $locks[$lock] = empty($rule->{'lock' . $lock}) ? 0 : 1;
        }
        $mform->setDefault(self::LOCK_PREFIX, $locks);
    }

    /**
     * Returns the default values for a moodleform set_data() call.
     *
     * @param int $mode Mode to show.
     * @param array $locks Lock name => bool.
     * @return array
     */
    public static function to_form_data(int $mode, array $locks): array {
        $values = [];
        foreach (resolver::LOCKS as $lock) {
            $values[$lock] = empty($locks[$lock]) ? 0 : 1;
        }
        return [self::MODE => $mode, self::LOCK_PREFIX => $values];
    }

    /**
     * Whether submitted data holds the policy fields.
     *
     * @param stdClass $data Submitted form data.
     * @return bool
     */
    public static function is_submitted(stdClass $data): bool {
        return isset($data->{self::MODE});
    }

    /**
     * Reads the mode and locks from submitted form data.
     *
     * @param stdClass $data Submitted form data.
     * @return array [int mode, array locks]
     */
    public static function extract(stdClass $data): array {
        $mode = (int)$data->{self::MODE};
        $submitted = (array)($data->{self::LOCK_PREFIX} ?? []);
        $locks = [];
        foreach (resolver::LOCKS as $lock) {
            $locks[$lock] = !empty($submitted[$lock]);
        }
        return [$mode, $locks];
    }
}
