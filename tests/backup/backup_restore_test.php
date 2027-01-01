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

namespace local_readassist\backup;

use advanced_testcase;
use backup;
use backup_controller;
use context_course;
use context_module;
use local_readassist\local\pronunciation;
use local_readassist\local\restore_helper;
use local_readassist\policy\resolver;
use restore_controller;
use restore_dbops;
use stdClass;

defined('MOODLE_INTERNAL') || die();

global $CFG;
require_once($CFG->dirroot . '/backup/util/includes/backup_includes.php');
require_once($CFG->dirroot . '/backup/util/includes/restore_includes.php');
require_once($CFG->dirroot . '/course/lib.php');

#[\PHPUnit\Framework\Attributes\CoversClass(\backup_local_readassist_plugin::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\restore_local_readassist_plugin::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\local_readassist\local\restore_helper::class)]
/**
 * Tests for backup and restore of policies and pronunciation rules.
 *
 * @package    local_readassist
 * @author     Fliega
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \backup_local_readassist_plugin
 * @covers     \restore_local_readassist_plugin
 * @covers     \local_readassist\local\restore_helper
 */
final class backup_restore_test extends advanced_testcase {
    /** @var stdClass Course with ReadAssist settings. */
    private stdClass $course;

    /** @var stdClass Quiz of the course. */
    private stdClass $quiz;

    /** @var stdClass Page of the course. */
    private stdClass $page;

    /**
     * Creates a course with an Exam-Safe quiz, a No-Go page, a course policy and two pronunciation rules.
     *
     * @return void
     */
    protected function setUp(): void {
        parent::setUp();
        $this->resetAfterTest();
        $this->setAdminUser();
        $generator = $this->getDataGenerator();
        $this->course = $generator->create_course(['shortname' => 'BIO204']);
        $this->quiz = $generator->create_module('quiz', ['course' => $this->course->id]);
        $this->page = $generator->create_module('page', ['course' => $this->course->id]);

        $coursecontext = context_course::instance($this->course->id);
        resolver::save_rule($coursecontext, resolver::MODE_FULL, ['exports' => true]);
        resolver::save_rule(context_module::instance($this->quiz->cmid), resolver::MODE_EXAM_SAFE);
        resolver::save_rule(context_module::instance($this->page->cmid), resolver::MODE_BLOCKED, ['tldr' => true]);
        pronunciation::save_rule((int)$coursecontext->id, (object)[
            'term' => 'ATP', 'replacement' => 'A T P', 'lang' => '*', 'isregex' => 0,
        ]);
        pronunciation::save_rule((int)$coursecontext->id, (object)[
            'term' => '\bBIO(\d+)\b', 'replacement' => 'Biology $1', 'lang' => 'en', 'isregex' => 1,
        ]);
    }

    /**
     * Backs up a course and restores it.
     *
     * @param int $courseid Course to back up.
     * @param int $targetid Course to restore into, 0 for a new course.
     * @param int $target One of the backup::TARGET_ constants.
     * @param bool $overwrite Whether to overwrite the course settings of an existing course.
     * @return int Id of the restored course.
     */
    private function backup_and_restore(
        int $courseid,
        int $targetid = 0,
        int $target = backup::TARGET_NEW_COURSE,
        bool $overwrite = false
    ): int {
        global $USER;

        $bc = new backup_controller(
            backup::TYPE_1COURSE,
            $courseid,
            backup::FORMAT_MOODLE,
            backup::INTERACTIVE_NO,
            backup::MODE_IMPORT,
            $USER->id
        );
        $backupid = $bc->get_backupid();
        $bc->execute_plan();
        $bc->destroy();

        if (!$targetid) {
            $targetid = (int)restore_dbops::create_new_course('Copy', 'COPY' . random_string(4), $this->course->category);
        }
        $rc = new restore_controller($backupid, $targetid, backup::INTERACTIVE_NO, backup::MODE_IMPORT, $USER->id, $target);
        if ($overwrite) {
            $rc->get_plan()->get_setting('overwrite_conf')->set_value(true);
        }
        $this->assertTrue($rc->execute_precheck());
        $rc->execute_plan();
        $rc->destroy();
        return $targetid;
    }

    /**
     * Returns the course module of the restored copy of an activity.
     *
     * @param int $courseid Restored course.
     * @param string $modname Module name.
     * @return int Course module id.
     */
    private function cmid_in(int $courseid, string $modname): int {
        $instances = get_fast_modinfo($courseid)->get_instances_of($modname);
        $this->assertCount(1, $instances);
        return (int)reset($instances)->id;
    }

    /**
     * A restored course keeps its policy, its activity policies and its pronunciation rules.
     *
     * @return void
     */
    public function test_restore_into_new_course(): void {
        $newid = $this->backup_and_restore((int)$this->course->id);

        $rule = resolver::get_rule(context_course::instance($newid));
        $this->assertSame(resolver::MODE_FULL, (int)$rule->mode);
        $this->assertSame(1, (int)$rule->lockexports);
        $this->assertSame(0, (int)$rule->locktldr);

        $quizrule = resolver::get_rule(context_module::instance($this->cmid_in($newid, 'quiz')));
        $this->assertSame(resolver::MODE_EXAM_SAFE, (int)$quizrule->mode);
        $pagecontext = context_module::instance($this->cmid_in($newid, 'page'));
        $pagerule = resolver::get_rule($pagecontext);
        $this->assertSame(resolver::MODE_BLOCKED, (int)$pagerule->mode);
        $this->assertSame(1, (int)$pagerule->locktldr);
        $this->assertFalse(resolver::resolve($pagecontext)['enabled']);

        $rules = pronunciation::list_rules((int)context_course::instance($newid)->id);
        $this->assertSame(['ATP', '\bBIO(\d+)\b'], array_column($rules, 'term'));
        $this->assertSame(['*', 'en'], array_column($rules, 'lang'));

        // The original course is unchanged.
        $this->assertCount(2, pronunciation::list_rules((int)context_course::instance($this->course->id)->id));
    }

    /**
     * Restoring into an existing course with its settings overwritten brings the course policy of the backup and
     * adds only the pronunciation rules the course does not have.
     *
     * @return void
     */
    public function test_restore_into_existing_course_with_overwrite(): void {
        $target = $this->getDataGenerator()->create_course();
        $targetcontext = context_course::instance($target->id);
        resolver::save_rule($targetcontext, resolver::MODE_EXAM_SAFE);
        pronunciation::save_rule((int)$targetcontext->id, (object)[
            'term' => 'ATP', 'replacement' => 'adenosine triphosphate', 'lang' => '*', 'isregex' => 0,
        ]);

        $this->backup_and_restore((int)$this->course->id, (int)$target->id, backup::TARGET_EXISTING_ADDING, true);

        $rule = resolver::get_rule($targetcontext);
        $this->assertSame(resolver::MODE_FULL, (int)$rule->mode);
        $this->assertSame(1, (int)$rule->lockexports);
        $rules = pronunciation::list_rules((int)$targetcontext->id);
        $this->assertCount(2, $rules);
        $this->assertSame('adenosine triphosphate', $rules[array_search('ATP', array_column($rules, 'term'))]->replacement);
    }

    /**
     * Restoring into an existing course without overwriting its settings leaves the course policy alone.
     *
     * @return void
     */
    public function test_restore_into_existing_course_keeps_settings(): void {
        $target = $this->getDataGenerator()->create_course();
        $targetcontext = context_course::instance($target->id);
        resolver::save_rule($targetcontext, resolver::MODE_EXAM_SAFE);

        $this->backup_and_restore((int)$this->course->id, (int)$target->id, backup::TARGET_EXISTING_ADDING);

        $this->assertSame(resolver::MODE_EXAM_SAFE, (int)resolver::get_rule($targetcontext)->mode);
        $this->assertSame(0, pronunciation::count_rules((int)$targetcontext->id));
        $quizrule = resolver::get_rule(context_module::instance($this->cmid_in((int)$target->id, 'quiz')));
        $this->assertSame(resolver::MODE_EXAM_SAFE, (int)$quizrule->mode);
    }

    /**
     * Duplicating an activity copies its policy.
     *
     * @return void
     */
    public function test_duplicate_activity_keeps_policy(): void {
        $cm = get_fast_modinfo($this->course->id)->get_cm($this->quiz->cmid);
        // The function duplicate_module() is deprecated since Moodle 5.2.
        $actions = \core_courseformat\formatactions::cm($this->course);
        $copy = method_exists($actions, 'duplicate') ? $actions->duplicate((int)$cm->id) : duplicate_module($this->course, $cm);
        $this->assertNotNull($copy);
        $rule = resolver::get_rule(context_module::instance((int)$copy->id));
        $this->assertSame(resolver::MODE_EXAM_SAFE, (int)$rule->mode);
    }

    /**
     * Values a backup file should never hold are left out.
     *
     * @return void
     */
    public function test_invalid_backup_values_are_skipped(): void {
        global $USER;
        $context = context_course::instance($this->getDataGenerator()->create_course()->id);
        $userid = (int)$USER->id;

        $this->assertFalse(restore_helper::restore_policy($context, (object)['mode' => 7], $userid));
        $this->assertNull(resolver::get_rule($context));

        $base = ['term' => 'ATP', 'replacement' => 'A T P', 'lang' => 'en', 'isregex' => 0];
        $this->assertNull(restore_helper::restore_pronunciation_rule($context, (object)(['term' => ''] + $base), $userid));
        $this->assertNull(restore_helper::restore_pronunciation_rule($context, (object)(['lang' => 'x!'] + $base), $userid));
        $this->assertNull(restore_helper::restore_pronunciation_rule(
            $context,
            (object)(['term' => '(?>atomic)', 'isregex' => 1] + $base),
            $userid
        ));
        $this->assertNull(restore_helper::restore_pronunciation_rule(
            $context,
            (object)(['term' => str_repeat('a', 129)] + $base),
            $userid
        ));
        $this->assertIsInt(restore_helper::restore_pronunciation_rule($context, (object)$base, $userid));
        $this->assertNull(restore_helper::restore_pronunciation_rule($context, (object)$base, $userid));
        $this->assertSame(1, pronunciation::count_rules((int)$context->id));
    }

    /**
     * Terms that only differ in case or accents are rules of their own, whatever the database takes for equal.
     *
     * @return void
     */
    public function test_terms_are_compared_exactly(): void {
        $this->setAdminUser();
        $target = $this->getDataGenerator()->create_course();
        $contextid = (int)context_course::instance($target->id)->id;
        $source = (int)context_course::instance($this->course->id)->id;
        $rules = ['\\d+ mg' => 1, '\\D+ mg' => 1, 'resume' => 0, 'résumé' => 0, 'p<0.05' => 0];
        foreach ($rules as $term => $isregex) {
            pronunciation::save_rule($source, (object)[
                'term' => $term, 'replacement' => 'A & <b>B</b>', 'lang' => '*', 'isregex' => $isregex,
            ]);
        }

        // The second restore adds nothing.
        foreach ([1, 2] as $round) {
            $this->backup_and_restore((int)$this->course->id, (int)$target->id, backup::TARGET_EXISTING_ADDING, true);
            $terms = array_column(pronunciation::list_rules($contextid), 'term');
            foreach (array_keys($rules) as $term) {
                $this->assertCount(1, array_keys($terms, $term, true), $term . ' in round ' . $round);
            }
        }
    }

    /**
     * Users who may not set ReadAssist policies restore none.
     *
     * @return void
     */
    public function test_restore_needs_configure_capability(): void {
        $course = $this->getDataGenerator()->create_course();
        $context = context_course::instance($course->id);
        $student = $this->getDataGenerator()->create_and_enrol($course, 'student');
        $teacher = $this->getDataGenerator()->create_and_enrol($course, 'editingteacher');
        $policy = (object)['mode' => resolver::MODE_BLOCKED];
        $rule = (object)['term' => 'ATP', 'replacement' => 'A T P', 'lang' => '*', 'isregex' => 0];

        $this->assertFalse(restore_helper::restore_policy($context, $policy, (int)$student->id));
        $this->assertNull(restore_helper::restore_pronunciation_rule($context, $rule, (int)$student->id));
        $this->assertTrue(restore_helper::restore_policy($context, $policy, (int)$teacher->id));
        $this->assertIsInt(restore_helper::restore_pronunciation_rule($context, $rule, (int)$teacher->id));
    }
}
