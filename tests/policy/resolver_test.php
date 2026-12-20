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

use advanced_testcase;
use coding_exception;
use context_course;
use context_coursecat;
use context_module;
use context_system;
use core_course_category;
use invalid_parameter_exception;
use stdClass;

#[\PHPUnit\Framework\Attributes\CoversClass(resolver::class)]
/**
 * Tests for the policy resolver.
 *
 * @package    local_readassist
 * @author     Fliega
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \local_readassist\policy\resolver
 */
final class resolver_test extends advanced_testcase {
    /** @var string Desktop browser user agent. */
    private const BROWSER = 'Mozilla/5.0 (X11; Linux x86_64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/140.0 Safari/537.36';

    /** @var string Safe Exam Browser user agent. */
    private const SEB = 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 Chrome/128.0 Safari/537.36 SEB/3.8.0';

    /** @var core_course_category Parent category. */
    private core_course_category $parentcat;

    /** @var core_course_category Child category. */
    private core_course_category $childcat;

    /** @var stdClass Course in the child category. */
    private stdClass $course;

    /** @var stdClass Quiz in the course. */
    private stdClass $quiz;

    /**
     * Creates a category tree with a course and a quiz.
     *
     * @return void
     */
    protected function setUp(): void {
        parent::setUp();
        $this->resetAfterTest();
        $this->setAdminUser();

        $generator = $this->getDataGenerator();
        $this->parentcat = $generator->create_category();
        $this->childcat = $generator->create_category(['parent' => $this->parentcat->id]);
        $this->course = $generator->create_course(['category' => $this->childcat->id]);
        $this->quiz = $generator->create_module('quiz', ['course' => $this->course->id]);
    }

    /**
     * Returns the quiz context.
     *
     * @return context_module
     */
    private function quiz_context(): context_module {
        return context_module::instance((int)$this->quiz->cmid);
    }

    /**
     * Without any policy, every page gets Full Study.
     *
     * @return void
     */
    public function test_site_defaults_after_install(): void {
        $policy = resolver::resolve($this->quiz_context(), self::BROWSER);

        $this->assertTrue($policy['enabled']);
        $this->assertSame(resolver::MODE_FULL, $policy['mode']);
        $this->assertTrue($policy['features']['tts']);
        $this->assertTrue($policy['features']['tldr']);
        $this->assertTrue($policy['features']['exports']);
        $this->assertTrue($policy['features']['study']);
        $this->assertTrue($policy['features']['readingaids']);
        $this->assertFalse($policy['features']['dictionary']);
        $this->assertSame([], $policy['cascade']);
        $this->assertSame((int)$this->course->id, $policy['courseid']);
    }

    /**
     * The site policy is only a baseline that courses can change.
     *
     * @return void
     */
    public function test_child_tier_can_tighten_and_loosen_the_site_default(): void {
        resolver::save_site_policy(true, resolver::MODE_EXAM_SAFE, [], true);
        $this->assertSame(resolver::MODE_EXAM_SAFE, resolver::resolve($this->quiz_context(), self::BROWSER)['mode']);

        resolver::save_rule(context_course::instance((int)$this->course->id), resolver::MODE_FULL);
        $this->assertSame(resolver::MODE_FULL, resolver::resolve($this->quiz_context(), self::BROWSER)['mode']);
    }

    /**
     * An Exam-Safe category can not be loosened by subcategories, courses or activities.
     *
     * @return void
     */
    public function test_exam_safe_category_can_not_be_loosened_below(): void {
        resolver::save_rule(context_coursecat::instance((int)$this->parentcat->id), resolver::MODE_EXAM_SAFE);
        resolver::save_rule(context_coursecat::instance((int)$this->childcat->id), resolver::MODE_FULL);
        resolver::save_rule(context_course::instance((int)$this->course->id), resolver::MODE_FULL);

        $policy = resolver::resolve($this->quiz_context(), self::BROWSER);

        $this->assertSame(resolver::MODE_EXAM_SAFE, $policy['mode']);
        $this->assertTrue($policy['features']['tts']);
        $this->assertTrue($policy['features']['spotlight']);
        $this->assertTrue($policy['features']['readingaids']);
        $this->assertFalse($policy['features']['study']);
        $this->assertFalse($policy['features']['tldr']);
        $this->assertFalse($policy['features']['bionic']);
        $this->assertFalse($policy['features']['exports']);
        $this->assertCount(3, $policy['cascade']);
        $this->assertSame(CONTEXT_COURSECAT, $policy['cascade'][0]['contextlevel']);
    }

    /**
     * An activity inside an Exam-Safe course can still become a No-Go zone.
     *
     * @return void
     */
    public function test_activity_can_tighten_further(): void {
        resolver::save_rule(context_coursecat::instance((int)$this->parentcat->id), resolver::MODE_EXAM_SAFE);
        resolver::save_rule($this->quiz_context(), resolver::MODE_BLOCKED);

        $policy = resolver::resolve($this->quiz_context(), self::BROWSER);
        $this->assertFalse($policy['enabled']);
        $this->assertSame(resolver::MODE_BLOCKED, $policy['mode']);
        $this->assertFalse($policy['features']['tts']);

        $coursepolicy = resolver::resolve(context_course::instance((int)$this->course->id), self::BROWSER);
        $this->assertSame(resolver::MODE_EXAM_SAFE, $coursepolicy['mode']);
    }

    /**
     * Inherit keeps the mode of the parent.
     *
     * @return void
     */
    public function test_inherit_keeps_parent_mode(): void {
        resolver::save_rule(context_course::instance((int)$this->course->id), resolver::MODE_EXAM_SAFE);
        resolver::save_rule($this->quiz_context(), resolver::MODE_INHERIT, ['dictionary' => true]);

        $policy = resolver::resolve($this->quiz_context(), self::BROWSER);
        $this->assertSame(resolver::MODE_EXAM_SAFE, $policy['mode']);
        $this->assertSame(resolver::MODE_INHERIT, $policy['cascade'][1]['mode']);
    }

    /**
     * Feature locks from every tier add up.
     *
     * @return void
     */
    public function test_locks_add_up_down_the_cascade(): void {
        resolver::save_site_policy(true, resolver::MODE_FULL, ['bionic' => true], true);
        resolver::save_rule(context_coursecat::instance((int)$this->childcat->id), resolver::MODE_INHERIT, ['tldr' => true]);
        resolver::save_rule($this->quiz_context(), resolver::MODE_FULL, ['exports' => true]);

        $policy = resolver::resolve($this->quiz_context(), self::BROWSER);

        $this->assertSame(resolver::MODE_FULL, $policy['mode']);
        $this->assertTrue($policy['locks']['bionic']);
        $this->assertTrue($policy['locks']['tldr']);
        $this->assertTrue($policy['locks']['exports']);
        $this->assertFalse($policy['locks']['dictionary']);
        $this->assertFalse($policy['features']['bionic']);
        $this->assertFalse($policy['features']['tldr']);
        $this->assertFalse($policy['features']['exports']);
        $this->assertTrue($policy['features']['tts']);
    }

    /**
     * Turning ReadAssist off for the site wins over every override.
     *
     * @return void
     */
    public function test_disabled_site_blocks_everywhere(): void {
        resolver::save_site_policy(false, resolver::MODE_FULL, [], true);
        resolver::save_rule(context_course::instance((int)$this->course->id), resolver::MODE_FULL);

        $policy = resolver::resolve($this->quiz_context(), self::BROWSER);
        $this->assertFalse($policy['enabled']);
        $this->assertTrue($policy['sitedisabled']);
    }

    /**
     * Safe Exam Browser gets Exam-Safe mode while the lockdown is on.
     *
     * @return void
     */
    public function test_safe_exam_browser_forces_exam_safe(): void {
        $policy = resolver::resolve($this->quiz_context(), self::SEB);
        $this->assertTrue($policy['seb']);
        $this->assertTrue($policy['sebforced']);
        $this->assertSame(resolver::MODE_EXAM_SAFE, $policy['mode']);
        $this->assertFalse($policy['features']['shortcuts']);
        $this->assertFalse($policy['features']['exports']);

        resolver::save_site_policy(true, resolver::MODE_FULL, [], false);
        $policy = resolver::resolve($this->quiz_context(), self::SEB);
        $this->assertFalse($policy['seb']);
        $this->assertSame(resolver::MODE_FULL, $policy['mode']);
    }

    /**
     * Safe Exam Browser is recognised from its user agent.
     *
     * @return void
     */
    public function test_safe_exam_browser_detection(): void {
        $this->assertTrue(resolver::is_safe_exam_browser(self::SEB));
        $this->assertTrue(resolver::is_safe_exam_browser('SEB/2.4 (iOS)'));
        $this->assertFalse(resolver::is_safe_exam_browser(self::BROWSER));
        $this->assertFalse(resolver::is_safe_exam_browser('Mozilla/5.0 WEBSEB/1.0'));
    }

    /**
     * Saving Inherit with no locks removes the override row.
     *
     * @return void
     */
    public function test_save_rule_with_inherit_and_no_locks_removes_override(): void {
        global $DB;
        $context = context_course::instance((int)$this->course->id);

        resolver::save_rule($context, resolver::MODE_EXAM_SAFE, ['tldr' => true]);
        $rule = resolver::get_rule($context);
        $this->assertSame(resolver::MODE_EXAM_SAFE, (int)$rule->mode);
        $this->assertSame(1, (int)$rule->locktldr);

        resolver::save_rule($context, resolver::MODE_FULL);
        $this->assertSame(1, $DB->count_records(resolver::TABLE, ['contextid' => $context->id]));
        $this->assertSame(0, (int)resolver::get_rule($context)->locktldr);

        resolver::save_rule($context, resolver::MODE_INHERIT);
        $this->assertNull(resolver::get_rule($context));
    }

    /**
     * Overrides can not be stored for the system context.
     *
     * @return void
     */
    public function test_save_rule_rejects_system_context(): void {
        $this->expectException(coding_exception::class);
        resolver::save_rule(context_system::instance(), resolver::MODE_FULL);
    }

    /**
     * Unknown modes are rejected.
     *
     * @return void
     */
    public function test_save_rule_rejects_unknown_mode(): void {
        $this->expectException(invalid_parameter_exception::class);
        resolver::save_rule(context_course::instance((int)$this->course->id), 7);
    }

    /**
     * The reading language follows user preference, course language, then session language.
     *
     * @return void
     */
    public function test_language_cascade(): void {
        global $DB;
        $context = $this->quiz_context();
        $this->assertSame('en', resolver::resolve_language($context));

        $DB->set_field('course', 'lang', 'de', ['id' => $this->course->id]);
        $this->assertSame('de', resolver::resolve_language($context));

        set_user_preference(resolver::PREF_LANG, 'fr-CA');
        $this->assertSame('fr_ca', resolver::resolve_language($context));

        set_user_preference(resolver::PREF_LANG, '../etc');
        $this->assertSame('de', resolver::resolve_language($context));
    }

    /**
     * Dictionary packs are found in the dataroot and switch the dictionary on.
     *
     * @return void
     */
    public function test_installed_dictionaries_are_read_from_dataroot(): void {
        $dir = resolver::get_dictionary_dir();
        make_writable_directory($dir);
        file_put_contents($dir . '/en.sqlite', 'SQLite format 3');
        file_put_contents($dir . '/de.sqlite', '');
        file_put_contents($dir . '/Bad Name.sqlite', 'x');

        $packs = resolver::get_installed_dictionaries();
        $this->assertSame(['en'], array_keys($packs));

        $policy = resolver::resolve($this->quiz_context(), self::BROWSER);
        $this->assertSame(['en'], $policy['dictionaries']);
        $this->assertTrue($policy['features']['dictionary']);

        resolver::save_rule($this->quiz_context(), resolver::MODE_INHERIT, ['dictionary' => true]);
        $this->assertFalse(resolver::resolve($this->quiz_context(), self::BROWSER)['features']['dictionary']);
    }
}
