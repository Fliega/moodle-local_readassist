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

// NOTE: no MOODLE_INTERNAL test here, this file may be required by behat before including /config.php.

require_once(__DIR__ . '/../../../../lib/behat/behat_base.php');

use Behat\Mink\Exception\ExpectationException;

/**
 * Steps for the ReadAssist toolbar, which lives in a shadow root that Mink selectors do not reach.
 *
 * Speech is replaced by a stand-in that ends each sentence at once and records what it was asked to say, so
 * scenarios run the same with or without voices on the test machine.
 *
 * @package    local_readassist
 * @author     Fliega
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class behat_local_readassist extends behat_base {
    /** @var string Script that returns the shadow root of the toolbar, or null. */
    private const ROOT = "(document.querySelector('.local-readassist-host') || {}).shadowRoot";

    /**
     * Replaces the speech of the browser with a stand-in on the current page.
     *
     * Each sentence ends 50 ms after it starts. What was said is kept in sessionStorage, so it survives page changes
     * such as the next Book chapter, where the stand-in is installed again by this step or by the next.
     *
     * @Given /^ReadAssist speech is simulated$/
     */
    public function readassist_speech_is_simulated(): void {
        $this->execute_script(<<<'JS'
(function() {
    if (window.__readassistSpeech) {
        return;
    }
    const real = window.speechSynthesis;
    const voices = [{name: 'Simulated', lang: 'en-GB', voiceURI: 'simulated-en', localService: true, default: true}];
    let current = null;
    const stub = {
        speaking: false, paused: false, pending: false,
        getVoices: () => voices,
        speak(utterance) {
            const said = JSON.parse(sessionStorage.getItem('readassist_said') || '[]');
            said.push(utterance.text);
            sessionStorage.setItem('readassist_said', JSON.stringify(said));
            current = utterance;
            stub.speaking = true;
            setTimeout(() => {
                if (current === utterance) {
                    current = null;
                    stub.speaking = false;
                    if (utterance.onend) {
                        utterance.onend({});
                    }
                }
            }, 50);
        },
        cancel() {
            current = null;
            stub.speaking = false;
        },
        pause() {
            stub.paused = true;
        },
        resume() {
            stub.paused = false;
        },
        addEventListener() {
            return undefined;
        },
    };
    // The real utterance only takes real voices, so it is replaced as well.
    const Utterance = function(text) {
        this.text = text;
    };
    Object.defineProperty(window, 'SpeechSynthesisUtterance', {value: Utterance, configurable: true, writable: true});
    Object.defineProperty(window, 'speechSynthesis', {value: stub, configurable: true});
    window.__readassistSpeech = true;
    if (real && typeof real.dispatchEvent === 'function') {
        real.dispatchEvent(new Event('voiceschanged'));
    }
})();
JS
        );
    }

    /**
     * Opens the toolbar if it is folded. The browser remembers the last state, also across users.
     *
     * @When /^I open the ReadAssist toolbar$/
     */
    public function i_open_the_readassist_toolbar(): void {
        $this->spin(function (): bool {
            $open = $this->evaluate_script("(function() {
                const root = " . self::ROOT . ";
                if (!root) {
                    return false;
                }
                const launcher = root.querySelector('[data-ra=\"launcher\"]');
                if (launcher && launcher.getClientRects().length) {
                    launcher.click();
                }
                return root.querySelector('[data-ra=\"capsule\"]').getClientRects().length > 0;
            })()");
            if (!$open) {
                throw new ExpectationException('The ReadAssist toolbar does not open', $this->getSession());
            }
            return true;
        });
    }

    /**
     * Presses a Listen button of the quiz reader, after scrolling it to the middle of the window.
     *
     * The folded toolbar sits in a lower corner of the window and may cover a button there.
     *
     * @When /^I press the ReadAssist quiz button "(?P<label_string>(?:[^"]|\\")*)"$/
     * @param string $label Text of the button, for example Listen to question 2.
     */
    public function i_press_the_readassist_quiz_button(string $label): void {
        $this->spin(function () use ($label): bool {
            $found = $this->evaluate_script("(function() {
                const buttons = Array.from(document.querySelectorAll('button.local-readassist-quiz'));
                const button = buttons.find((item) => item.textContent.trim() === " . json_encode($label) . ");
                if (!button) {
                    return false;
                }
                button.scrollIntoView({block: 'center'});
                button.click();
                return true;
            })()");
            if (!$found) {
                throw new ExpectationException("There is no ReadAssist quiz button \"$label\"", $this->getSession());
            }
            return true;
        });
    }

    /**
     * Presses a control of the toolbar by its data-ra name, for example launcher, play, studybtn or shield.
     *
     * @When /^I press the "(?P<name_string>(?:[^"]|\\")*)" ReadAssist control$/
     * @param string $name Control name.
     */
    public function i_press_the_readassist_control(string $name): void {
        $this->spin(function () use ($name): bool {
            $found = $this->evaluate_script("(function() {
                const root = " . self::ROOT . ";
                const el = root ? root.querySelector('[data-ra=\"' + " . json_encode($name) . " + '\"]') : null;
                if (!el || !el.getClientRects().length || el.disabled) {
                    return false;
                }
                el.click();
                return true;
            })()");
            if (!$found) {
                throw new ExpectationException("The ReadAssist control \"$name\" cannot be pressed", $this->getSession());
            }
            return true;
        });
    }

    /**
     * Picks a mode in the policy drawer of the toolbar by the start of its label.
     *
     * @When /^I choose the "(?P<mode_string>(?:[^"]|\\")*)" ReadAssist mode$/
     * @param string $mode Label of the mode, for example Exam-Safe.
     */
    public function i_choose_the_readassist_mode(string $mode): void {
        $this->spin(function () use ($mode): bool {
            $found = $this->evaluate_script("(function() {
                const root = " . self::ROOT . ";
                const labels = root ? Array.from(root.querySelectorAll('label.ra-mode')) : [];
                const label = labels.find((item) => item.textContent.trim().startsWith(" . json_encode($mode) . "));
                if (!label || !label.getClientRects().length) {
                    return false;
                }
                label.click();
                return true;
            })()");
            if (!$found) {
                throw new ExpectationException("The ReadAssist mode \"$mode\" cannot be chosen", $this->getSession());
            }
            return true;
        });
    }

    /**
     * Checks whether a control of the toolbar is shown.
     *
     * @Then /^the "(?P<name_string>(?:[^"]|\\")*)" ReadAssist control should (?P<not>not )?be visible$/
     * @param string $name Control name.
     * @param string $not Empty, or "not " when the control should be hidden.
     */
    public function the_readassist_control_should_be_visible(string $name, string $not = ''): void {
        $want = $not === '';
        $this->spin(function () use ($name, $want): bool {
            $visible = (bool)$this->evaluate_script("(function() {
                const root = " . self::ROOT . ";
                const el = root ? root.querySelector('[data-ra=\"' + " . json_encode($name) . " + '\"]') : null;
                return !!el && el.getClientRects().length > 0;
            })()");
            if ($visible !== $want) {
                throw new ExpectationException(
                    "The ReadAssist control \"$name\" is " . ($visible ? 'visible' : 'not visible'),
                    $this->getSession()
                );
            }
            return true;
        });
    }

    /**
     * Checks the text of a control of the toolbar.
     *
     * @Then /^the "(?P<name_string>(?:[^"]|\\")*)" ReadAssist control should contain "(?P<text_string>(?:[^"]|\\")*)"$/
     * @param string $name Control name.
     * @param string $text Text the control should contain.
     */
    public function the_readassist_control_should_contain(string $name, string $text): void {
        $this->spin(function () use ($name, $text): bool {
            $content = (string)$this->evaluate_script("(function() {
                const root = " . self::ROOT . ";
                const el = root ? root.querySelector('[data-ra=\"' + " . json_encode($name) . " + '\"]') : null;
                return el ? el.textContent : '';
            })()");
            if (strpos($content, $text) === false) {
                throw new ExpectationException(
                    "The ReadAssist control \"$name\" shows \"$content\", not \"$text\"",
                    $this->getSession()
                );
            }
            return true;
        });
    }

    /**
     * Checks that the toolbar is on the page, or not.
     *
     * @Then /^the ReadAssist toolbar should (?P<not>not )?be on the page$/
     * @param string $not Empty, or "not " when the toolbar should be missing.
     */
    public function the_readassist_toolbar_should_be_on_the_page(string $not = ''): void {
        $want = $not === '';
        $present = (bool)$this->evaluate_script('!!document.querySelector(".local-readassist-host")');
        if ($present !== $want) {
            throw new ExpectationException(
                'The ReadAssist toolbar is ' . ($present ? '' : 'not ') . 'on the page',
                $this->getSession()
            );
        }
    }

    /**
     * Checks that the simulated speech was asked to say a text.
     *
     * @Then /^ReadAssist should have said "(?P<text_string>(?:[^"]|\\")*)"$/
     * @param string $text Text, or part of a sentence.
     */
    public function readassist_should_have_said(string $text): void {
        $this->spin(function () use ($text): bool {
            $said = (array)json_decode((string)$this->evaluate_script(
                "sessionStorage.getItem('readassist_said') || '[]'"
            ), true);
            foreach ($said as $sentence) {
                if (strpos((string)$sentence, $text) !== false) {
                    return true;
                }
            }
            throw new ExpectationException(
                "ReadAssist did not say \"$text\". It said: " . implode(' | ', $said),
                $this->getSession()
            );
        });
    }

    /**
     * Checks that the simulated speech was not asked to say a text.
     *
     * @Then /^ReadAssist should not have said "(?P<text_string>(?:[^"]|\\")*)"$/
     * @param string $text Text, or part of a sentence.
     */
    public function readassist_should_not_have_said(string $text): void {
        $said = (array)json_decode((string)$this->evaluate_script("sessionStorage.getItem('readassist_said') || '[]'"), true);
        if (strpos(implode(' | ', $said), $text) !== false) {
            throw new ExpectationException("ReadAssist said \"$text\".", $this->getSession());
        }
    }

    /**
     * Forgets what the simulated speech said so far.
     *
     * @Given /^I clear what ReadAssist said$/
     */
    public function i_clear_what_readassist_said(): void {
        $this->execute_script("sessionStorage.removeItem('readassist_said')");
    }

    /**
     * Shows a notice in the corner of the window where the toolbar has its place.
     *
     * @Given /^another control (?P<way>is fixed|sticks) in the corner of the ReadAssist toolbar$/
     * @param string $way "is fixed" or "sticks".
     */
    public function another_control_is_in_the_corner(string $way): void {
        $position = $way === 'sticks' ? 'sticky' : 'fixed';
        $this->execute_script("(function() {
            const notice = document.createElement('div');
            notice.id = 'behat-corner-notice';
            notice.textContent = 'Notice in the corner';
            notice.style.cssText = 'position:{$position};bottom:12px;left:12px;width:220px;height:36px;z-index:9;background:#fff';
            document.body.append(notice);
        })();");
    }

    /**
     * Checks that launcher or capsule leave the notice free.
     *
     * @Then /^the ReadAssist toolbar should not cover the control in the corner$/
     */
    public function the_toolbar_should_not_cover_the_control(): void {
        $this->spin(function (): bool {
            $clear = $this->evaluate_script("(function() {
                const root = " . self::ROOT . ";
                const notice = document.getElementById('behat-corner-notice');
                if (!root || !notice) {
                    return false;
                }
                const part = ['launcher', 'capsule'].map((name) => root.querySelector('[data-ra=\"' + name + '\"]'))
                    .find((element) => element && element.getClientRects().length > 0);
                return !!part && part.getBoundingClientRect().bottom <= notice.getBoundingClientRect().top;
            })()");
            if (!$clear) {
                throw new ExpectationException('The toolbar covers the control in the corner.', $this->getSession());
            }
            return true;
        });
    }

    /**
     * Ends the session of a person while a page is open in the browser.
     *
     * @Given /^the session of "(?P<username_string>(?:[^"]|\\")*)" ends beside the ReadAssist toolbar$/
     * @param string $username User name.
     */
    public function the_session_ends(string $username): void {
        \core\session\manager::destroy_user_sessions($this->get_user_id_by_identifier($username));
    }

    /**
     * Scrolls through the page and checks that the launcher covers no link and no button when the page stands still.
     *
     * @Then /^the ReadAssist launcher should leave the controls of the page free$/
     */
    public function the_launcher_should_leave_the_controls_free(): void {
        $this->execute_script(<<<'JS'
(function() {
    const root = document.querySelector('.local-readassist-host').shadowRoot;
    const launcher = root.querySelector('[data-ra="launcher"]');
    const covered = [];
    let stops = 0;
    const check = () => {
        const area = launcher.getBoundingClientRect();
        document.querySelectorAll('a[href], button, input, select, textarea').forEach((control) => {
            [...control.getClientRects()].forEach((box) => {
                const x = (Math.max(box.left, area.left) + Math.min(box.right, area.right)) / 2;
                const y = (Math.max(box.top, area.top) + Math.min(box.bottom, area.bottom)) / 2;
                const crossing = box.left < area.right && box.right > area.left
                    && box.top < area.bottom && box.bottom > area.top;
                const nodes = crossing ? document.elementsFromPoint(x, y) : [];
                if (nodes[1] && (nodes[1] === control || control.contains(nodes[1]))) {
                    covered.push(control.textContent.trim());
                }
            });
        });
    };
    const next = (top) => {
        window.scrollTo({top, behavior: 'instant'});
        setTimeout(() => {
            stops++;
            check();
            if (top + window.innerHeight < document.documentElement.scrollHeight) {
                next(top + 211);
            } else {
                window.readassistCovered = JSON.stringify({covered, stops});
            }
        }, 400);
    };
    next(0);
})();
JS
        );
        $result = $this->spin(function (): string {
            $result = $this->evaluate_script('window.readassistCovered');
            if (!$result) {
                throw new ExpectationException('The page is still scrolling.', $this->getSession());
            }
            return $result;
        }, [], self::get_extended_timeout());
        if (json_decode($result)->covered) {
            throw new ExpectationException('The launcher covers: ' . $result, $this->getSession());
        }
    }

    /**
     * Checks that the launcher lies behind an open drawer of Moodle or its shade.
     *
     * @Then /^the ReadAssist launcher should be covered$/
     */
    public function the_readassist_launcher_should_be_covered(): void {
        $this->spin(function (): bool {
            $covered = $this->evaluate_script("(function() {
                const root = " . self::ROOT . ";
                const launcher = root ? root.querySelector('[data-ra=\"launcher\"]') : null;
                const box = launcher ? launcher.getBoundingClientRect() : {width: 0};
                return box.width > 0
                    && document.elementFromPoint((box.left + box.right) / 2, (box.top + box.bottom) / 2) !== root.host;
            })()");
            if (!$covered) {
                throw new ExpectationException('The ReadAssist launcher lies on the open drawer', $this->getSession());
            }
            return true;
        });
    }

    /**
     * Opens a page of ReadAssist with a form.
     *
     * @Given /^I open the ReadAssist "(?P<page_string>(?:[^"]|\\")*)" form$/
     * @param string $page Page name, such as "Site policy", "Packs", "Site rule", "Course rule of BIO1" or "Category of CAT1".
     */
    public function i_open_the_readassist_form(string $page): void {
        global $DB;
        [$name, $of] = explode(' of ', $page) + ['', ''];
        $manage = '/local/readassist/admin/manage.php';
        switch ($name) {
            case 'Site policy':
                $url = new moodle_url($manage, ['tab' => 'policy']);
                break;
            case 'Packs':
                $url = new moodle_url($manage, ['tab' => 'packs']);
                break;
            case 'Site rule':
                $url = new moodle_url($manage, ['tab' => 'pronunciation', 'action' => 'edit']);
                break;
            case 'Course rule':
            case 'Saved course rule':
                $courseid = $this->get_course_id($of);
                $params = ['courseid' => $courseid, 'action' => 'edit'];
                if ($name === 'Saved course rule') {
                    $contextid = \context_course::instance($courseid)->id;
                    $params['id'] = $DB->get_field('local_readassist_pron', 'id', ['contextid' => $contextid], MUST_EXIST);
                }
                $url = new moodle_url('/local/readassist/pronunciation.php', $params);
                break;
            case 'Category':
                $categoryid = (int)$DB->get_field('course_categories', 'id', ['idnumber' => $of], MUST_EXIST);
                $url = new moodle_url('/local/readassist/admin/category_policy.php', [
                    'contextid' => \context_coursecat::instance($categoryid)->id,
                ]);
                break;
            default:
                throw new ExpectationException("Unknown ReadAssist form \"$page\".", $this->getSession());
        }
        $this->execute('behat_general::i_visit', [$url]);
        // The forms of the dictionary packs are folded.
        $this->execute_script("document.querySelectorAll('#region-main details').forEach((part) => part.setAttribute('open', ''))");
    }

    /**
     * Requests the pronunciation rules of a course by address and checks that they are refused.
     *
     * @Then /^the ReadAssist rules of "(?P<course_string>(?:[^"]|\\")*)" are refused$/
     * @param string $course Short name of the course.
     */
    public function the_readassist_rules_are_refused(string $course): void {
        $url = new moodle_url('/local/readassist/pronunciation.php', ['courseid' => $this->get_course_id($course)]);
        $content = (string)$this->evaluate_script("(() => {
            const request = new XMLHttpRequest();
            request.open('GET', " . json_encode($url->out(false)) . ", false);
            request.send();
            return request.responseText;
        })()");
        if (!str_contains($content, 'nopermissions')) {
            throw new ExpectationException('The rules of the course are open.', $this->getSession());
        }
    }

    /**
     * Checks that only the visible part of the toolbar takes clicks: everywhere else they reach the page.
     *
     * @Then /^ReadAssist should take clicks only on its visible buttons$/
     */
    public function readassist_should_take_clicks_only_on_its_buttons(): void {
        $this->spin(function (): bool {
            $result = $this->evaluate_script("(function() {
                const host = document.querySelector('.local-readassist-host');
                const parts = ['launcher', 'capsule'].map((name) => host.shadowRoot.querySelector('[data-ra=\"' + name + '\"]'))
                    .filter((element) => element.getClientRects().length > 0).map((element) => element.getBoundingClientRect());
                const wrong = [];
                let inside = 0;
                for (let x = 2; x < window.innerWidth; x += 6) {
                    for (let y = 2; y < window.innerHeight; y += 6) {
                        if (document.elementFromPoint(x, y) !== host) {
                            continue;
                        }
                        if (parts.some((box) => x >= box.left && x <= box.right && y >= box.top && y <= box.bottom)) {
                            inside++;
                        } else {
                            wrong.push(x + ',' + y);
                        }
                    }
                }
                return JSON.stringify({inside, wrong});
            })()");
            $found = json_decode((string)$result);
            if (!$found || !$found->inside || $found->wrong) {
                throw new ExpectationException('ReadAssist takes clicks beside its buttons: ' . $result, $this->getSession());
            }
            return true;
        });
    }

    /**
     * Scrolls to the end of the page and checks that its last text lies above the toolbar.
     *
     * @Then /^the end of the page should be above the ReadAssist toolbar$/
     */
    public function the_end_of_the_page_should_be_above_the_toolbar(): void {
        $this->execute_script("window.scrollTo({top: document.documentElement.scrollHeight, behavior: 'instant'})");
        $this->spin(function (): bool {
            $result = $this->evaluate_script("(function() {
                const root = " . self::ROOT . ";
                const part = ['capsule', 'launcher'].map((name) => root.querySelector('[data-ra=\"' + name + '\"]'))
                    .find((element) => element.getClientRects().length > 0);
                const texts = document.querySelectorAll('#region-main p, #region-main a');
                const last = texts[texts.length - 1].getBoundingClientRect();
                return JSON.stringify({text: last.bottom, toolbar: part.getBoundingClientRect().top});
            })()");
            $found = json_decode((string)$result);
            if (!$found || $found->text > $found->toolbar) {
                throw new ExpectationException('The toolbar lies on the end of the page: ' . $result, $this->getSession());
            }
            return true;
        });
    }
}
