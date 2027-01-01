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
use html_writer;
use local_readassist\local\page_reader;
use local_readassist\local\pronunciation;
use local_readassist\policy\resolver;
use moodle_page;
use moodle_url;
use renderable;
use renderer_base;
use templatable;

/**
 * The reading toolbar added to the end of every page where ReadAssist is allowed.
 *
 * Everything the toolbar needs is resolved while the page renders and handed over in a data attribute, so the page
 * makes no extra request on load and the arguments of the JavaScript call stay short.
 *
 * @package    local_readassist
 * @author     Fliega
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class toolbar implements renderable, templatable {
    /** @var string[] Page layouts that never get the toolbar. */
    public const SKIP_LAYOUTS = ['embedded', 'frametop', 'login', 'maintenance', 'print', 'redirect'];

    /** @var string[] Strings the toolbar fills in while it runs. */
    private const JS_STRINGS = [
        'badge_examsafe', 'badge_nogo', 'badge_seb', 'baseform', 'book_continue', 'book_next', 'book_stay', 'card_add',
        'card_added', 'card_remove', 'card_saved', 'cornell_cues', 'cornell_date', 'cornell_notes', 'cornell_source',
        'cornell_summary', 'dict_error', 'dict_loading', 'dict_notfound', 'dict_slow', 'dict_speak', 'effective',
        'exported', 'finished', 'link', 'nogohint', 'nosentences', 'nospeech', 'novoice', 'pause', 'play', 'point',
        'policy_ceiling', 'policy_failed', 'policy_saved', 'position', 'quiz_listen', 'quiz_stop', 'readtime', 'ready',
        'rsvp_position', 'rsvp_start', 'site', 'speed', 'synonyms', 'voice', 'voicedefault', 'voiceonline', 'wpm',
    ];

    /** @var string[] Colour tints of the reading display, as named in the toolbar styles. */
    public const TINTS = ['none', 'cream', 'peach', 'rose', 'mint', 'aqua', 'lavender', 'grey'];

    /** @var string Id of the element that holds the toolbar. */
    private string $id;

    /**
     * Creates the toolbar for a page.
     *
     * @param context $context Page context.
     * @param array $policy Policy resolved for the page.
     * @param context|null $target Context whose policy the user may change from the toolbar, if any.
     * @param array $reader Reader of the page, such as quiz or book, from page_reader::for_page().
     */
    public function __construct(
        /** @var context Page context. */
        private context $context,
        /** @var array Policy resolved for the page. */
        private array $policy,
        /** @var context|null Context whose policy the user may change from the toolbar. */
        private ?context $target = null,
        /** @var array Reader of the page, such as quiz or book, from page_reader::for_page(). */
        private array $reader = []
    ) {
        $this->id = html_writer::random_id('local_readassist_');
    }

    /**
     * Returns the toolbar for a page, or null when ReadAssist does not load there.
     *
     * Pages where the policy is No-Go still get the toolbar for users who may change that policy, so they can see
     * and undo it, but with every reading tool off.
     *
     * @param moodle_page $page Page being rendered.
     * @return self|null
     */
    public static function for_page(moodle_page $page): ?self {
        global $CFG;

        if (during_initial_install() || !empty($CFG->upgraderunning) || (defined('AJAX_SCRIPT') && AJAX_SCRIPT)) {
            return null;
        }
        if (CLI_SCRIPT && !(defined('PHPUNIT_TEST') && PHPUNIT_TEST)) {
            return null;
        }
        if (in_array($page->pagelayout, self::SKIP_LAYOUTS, true)) {
            return null;
        }
        $context = $page->context;
        if (!has_capability('local/readassist:use', $context)) {
            return null;
        }

        $policy = resolver::resolve($context);
        if ($policy['sitedisabled']) {
            return null;
        }
        $target = self::target_context($context);
        if ($target !== null && !self::can_manage($target)) {
            $target = null;
        }
        if (!$policy['enabled'] && $target === null) {
            return null;
        }
        return new self($context, $policy, $target, $policy['enabled'] ? page_reader::for_page($page) : []);
    }

    /**
     * Returns the context whose policy the toolbar offers to change on a page.
     *
     * @param context $context Page context.
     * @return context|null Activity, course or category; null on pages outside them.
     */
    public static function target_context(context $context): ?context {
        $level = (int)$context->contextlevel;
        if ($level === CONTEXT_MODULE || $level === CONTEXT_COURSECAT) {
            return $context;
        }
        $course = $context->get_course_context(false);
        if ($course && (int)$course->instanceid !== (int)SITEID) {
            return $course;
        }
        return null;
    }

    /**
     * Whether the current user may change the policy of a context.
     *
     * @param context $context Category, course or activity context.
     * @return bool
     */
    public static function can_manage(context $context): bool {
        $capability = (int)$context->contextlevel === CONTEXT_COURSECAT
            ? 'local/readassist:managesite'
            : 'local/readassist:configurecourse';
        return has_capability($capability, $context);
    }

    /**
     * Returns the id of the element that holds the toolbar.
     *
     * @return string
     */
    public function get_id(): string {
        return $this->id;
    }

    /**
     * Returns everything the toolbar script needs, as handed over in the page.
     *
     * @return array
     */
    public function get_config(): array {
        $strings = [];
        foreach (self::JS_STRINGS as $name) {
            $strings[$name] = get_string('js_' . $name, 'local_readassist');
        }
        foreach (resolver::mode_options() as $mode => $label) {
            $strings['mode' . $mode] = $label;
        }

        // The names of the categories and courses with a policy are only for people who may change one.
        $policy = $this->policy;
        if ($this->target === null) {
            $policy['cascade'] = [];
        }

        return [
            'policy' => $policy,
            'rules' => pronunciation::rules_for_page($this->context, $this->policy['lang']),
            'loggedin' => isloggedin(),
            'onlinevoices' => !empty(get_config('local_readassist', 'onlinevoices')),
            'target' => $this->target_config(),
            'userkey' => self::user_key(),
            'coursename' => $this->course_name(),
            'fontsurl' => (new moodle_url('/local/readassist/fonts'))->out(false),
            'reader' => $this->reader ?: null,
            'strings' => $strings,
        ];
    }

    /**
     * Returns the key that names the user's flashcard store in the browser.
     *
     * The key is a hash of the user and the site, so the browser store tells nobody who the user is, and people who
     * share a computer each get their own store. Guests and visitors share one.
     *
     * @return string
     */
    public static function user_key(): string {
        global $USER;
        if (!isloggedin() || isguestuser()) {
            return 'guest';
        }
        return substr(hash('sha256', $USER->id . '|' . get_site_identifier()), 0, 24);
    }

    /**
     * Returns the short name of the page's course, used as the tag of exported flashcards.
     *
     * @return string Empty outside courses.
     */
    private function course_name(): string {
        $coursecontext = $this->context->get_course_context(false);
        if (!$coursecontext || (int)$coursecontext->instanceid === (int)SITEID) {
            return '';
        }
        $course = get_course((int)$coursecontext->instanceid);
        return format_string($course->shortname, true, ['context' => $coursecontext, 'escape' => false]);
    }

    /**
     * Returns the policy of the context the user may change, for the governance drawer.
     *
     * @return array|null
     */
    private function target_config(): ?array {
        if ($this->target === null) {
            return null;
        }
        $rule = resolver::get_rule($this->target);
        $locks = [];
        foreach (resolver::LOCKS as $lock) {
            $locks[$lock] = $rule !== null && !empty($rule->{'lock' . $lock});
        }
        // Once a parent tier sets Exam-Safe or No-Go, this context can only be made stricter.
        $ceiling = resolver::MODE_FULL;
        $parent = $this->target->get_parent_context();
        if ($parent instanceof context) {
            foreach (resolver::resolve($parent)['cascade'] as $tier) {
                if ($tier['mode'] !== resolver::MODE_INHERIT) {
                    $ceiling = min($ceiling, $tier['mode']);
                }
            }
        }

        return [
            'contextid' => (int)$this->target->id,
            'contextlevel' => (int)$this->target->contextlevel,
            'name' => $this->target->get_context_name(true, true, false),
            'mode' => $rule !== null ? (int)$rule->mode : resolver::MODE_INHERIT,
            'locks' => $locks,
            'ceiling' => $ceiling,
            'sitemode' => resolver::get_site_policy()->mode,
        ];
    }

    /**
     * Exports the toolbar for the template.
     *
     * @param renderer_base $output Renderer.
     * @return array
     */
    public function export_for_template(renderer_base $output): array {
        $modes = [];
        foreach (resolver::mode_options() as $mode => $label) {
            $modes[] = ['value' => $mode, 'label' => $label, 'id' => 'ra-mode-' . ($mode + 1)];
        }
        $locks = [];
        foreach (resolver::LOCKS as $lock) {
            $locks[] = ['name' => $lock, 'label' => get_string('lock' . $lock, 'local_readassist')];
        }
        $tints = [];
        foreach (self::TINTS as $tint) {
            $tints[] = ['name' => $tint, 'label' => get_string('tint_' . $tint, 'local_readassist')];
        }
        $controlcentre = has_capability('local/readassist:managesite', context_system::instance())
            ? (new moodle_url('/local/readassist/admin/manage.php'))->out(false)
            : '';

        return [
            'id' => $this->id,
            'config' => json_encode($this->get_config(), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
            'canmanage' => $this->target !== null,
            'modes' => $modes,
            'locks' => $locks,
            'controlcentreurl' => $controlcentre,
            'tints' => $tints,
        ];
    }
}
