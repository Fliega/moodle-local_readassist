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

/**
 * Reading toolbar of ReadAssist: the capsule, the selection bar, the dictionary popover, the study drawer and the
 * governance drawer.
 *
 * Everything is drawn in a shadow root, so theme styles and annotation tools never meet the toolbar, and the page is
 * never changed: the spoken sentence and word are painted with the CSS Custom Highlight API.
 *
 * @module     local_readassist/app
 * @author     Fliega
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

import Pending from 'core/pending';
import {add as addToast} from 'core/toast';
import {Dock} from 'local_readassist/dock';
import {createPageReader} from 'local_readassist/page_readers';
import {request} from 'local_readassist/request';
import {StudyDrawer} from 'local_readassist/study_drawer';
import {pageStyles, toolbarStyles} from 'local_readassist/toolbar_styles';
import {
    Reader,
    canSpeak,
    collectSentences,
    createNormaliser,
    paint,
    primaryLanguage,
    rangeIn,
    rankVoices,
    shortVoiceName,
    toBcp47,
} from 'local_readassist/tts_engine';

/** @type {number[]} Reading speeds offered by the speed button. */
const SPEEDS = [0.85, 1, 1.25, 1.5, 1.75];

/** @type {object} Policy modes, as in the resolver. */
const MODE = {INHERIT: -1, BLOCKED: 0, EXAMSAFE: 1, FULL: 2};

/** @type {string[]} Where the page content is, most specific first. */
const READ_ROOTS = ['#region-main', '[role="main"]', 'main', '#page-content'];

/** @type {number} Longest selection the selection bar offers to read. */
const MAX_SELECTION = 4000;

/** @type {RegExp} Selections that can be looked up: a word or a short phrase. */
const LOOKUP_TEXT = /^[\p{L}\p{M}'’-]+(?: [\p{L}\p{M}'’-]+){0,2}$/u;

/** @type {number} Milliseconds between usage reports. */
const USAGE_DELAY = 20000;

/** @type {number} Length of the progress ring around the play button. */
const RING = 125.7;

/** @type {number} Voices offered by the voice button. */
const MAX_VOICES = 6;

/** @type {string} Prefix of the settings kept in the browser. */
const STORE = 'local_readassist_';

/**
 * Reads a setting kept in the browser.
 *
 * @param {string} key Setting name.
 * @param {string} fallback Value when the setting is not stored.
 * @returns {string}
 */
const loadSetting = (key, fallback) => {
    try {
        const value = window.localStorage.getItem(STORE + key);
        return value === null ? fallback : value;
    } catch (e) {
        return fallback;
    }
};

/**
 * Keeps a setting in the browser, where storage is allowed.
 *
 * @param {string} key Setting name.
 * @param {string|number|boolean} value Value.
 * @returns {void}
 */
const saveSetting = (key, value) => {
    try {
        window.localStorage.setItem(STORE + key, String(value));
    } catch (e) {
        // Private browsing or blocked storage: the setting lasts for this page only.
    }
};

/**
 * Fills the placeholders of a language string.
 *
 * @param {string} text String with {$a} or {$a->name} placeholders.
 * @param {string|number|object} value Value or values.
 * @returns {string}
 */
const format = (text, value) => {
    let result = String(text);
    if (value !== null && typeof value === 'object') {
        Object.keys(value).forEach((key) => {
            result = result.split('{$a->' + key + '}').join(String(value[key]));
        });
        return result;
    }
    return result.split('{$a}').join(String(value));
};

/**
 * Escapes a text for a toast, which Moodle shows as HTML. The language in it may come from an attribute of the page.
 *
 * @param {string} text Text.
 * @returns {string}
 */
const escapeHtml = (text) => {
    const holder = document.createElement('div');
    holder.textContent = text;
    return holder.innerHTML;
};

/**
 * Whether the user prefers less motion.
 *
 * @returns {boolean}
 */
const reducedMotion = () => window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches;

/**
 * Creates an element with a class and text.
 *
 * @param {string} tag Tag name.
 * @param {string} className Class.
 * @param {string} text Text content.
 * @returns {HTMLElement}
 */
const make = (tag, className = '', text = '') => {
    const element = document.createElement(tag);
    if (className) {
        element.className = className;
    }
    if (text) {
        element.textContent = text;
    }
    return element;
};

/**
 * Adds a style sheet to a document or shadow root.
 *
 * @param {Document|ShadowRoot} owner Document or shadow root.
 * @param {Node} parent Where a style element goes in browsers without constructable style sheets.
 * @param {string} css Styles.
 * @returns {void}
 */
const addStyles = (owner, parent, css) => {
    if (window.CSSStyleSheet && 'replaceSync' in CSSStyleSheet.prototype && 'adoptedStyleSheets' in owner) {
        const sheet = new CSSStyleSheet();
        sheet.replaceSync(css);
        owner.adoptedStyleSheets = [...owner.adoptedStyleSheets, sheet];
    } else {
        parent.append(make('style', '', css));
    }
};

/**
 * Whether an event target is a field the user types in.
 *
 * @param {EventTarget} target Target.
 * @returns {boolean}
 */
const isEditable = (target) => target instanceof Element
    && (target.isContentEditable || /^(INPUT|TEXTAREA|SELECT)$/.test(target.tagName));

/**
 * The toolbar of one page.
 */
class Toolbar {
    /**
     * Builds the toolbar inside its host element.
     *
     * @param {HTMLElement} host Host element rendered by the server.
     * @param {object} config Policy, pronunciation rules, strings and the context the user may manage.
     */
    constructor(host, config) {
        this.host = host;
        this.config = config;
        this.policy = config.policy;
        this.strings = config.strings;
        this.target = config.target;
        this.preview = false;
        this.follow = true;
        this.selection = null;
        this.currentRange = null;
        this.scope = 'page';
        this.usage = {tts: 0, study: 0};
        this.usageTimer = null;
        this.voices = [];
        this.pointerY = null;
        this.frame = null;
        this.lookups = new Map();
        this.defining = 0;
        this.returnFocus = null;
        this.spotlight = loadSetting('spotlight', '0') === '1';
        const rate = parseFloat(loadSetting('rate', '1'));
        this.rate = SPEEDS.includes(rate) ? rate : 1;
        const roots = config.reader && config.reader.root ? [config.reader.root, ...READ_ROOTS] : READ_ROOTS;
        this.rootSelector = roots.find((selector) => document.querySelector(selector)) || 'body';
        this.root = document.querySelector(this.rootSelector);

        const template = host.querySelector('template');
        this.shadow = host.attachShadow({mode: 'open'});
        addStyles(document, document.head, pageStyles);
        addStyles(this.shadow, this.shadow, toolbarStyles);
        this.shadow.append(template.content.cloneNode(true));
        template.remove();

        this.el = {};
        this.shadow.querySelectorAll('[data-ra]').forEach((element) => {
            this.el[element.dataset.ra] = element;
        });

        this.reader = new Reader({
            normalise: createNormaliser(config.rules, this.strings.link),
            voiceFor: (lang) => this.voiceFor(lang),
            onsentence: (index, sentence) => this.showSentence(index, sentence),
            onword: (sentence, start, end) => paint(
                'readassist-word',
                rangeIn(sentence.paragraph, sentence.start + start, sentence.start + end)
            ),
            onstate: (state) => this.showState(state),
            onfinish: () => this.pageReader.finished(this.scope),
            onerror: () => {
                this.el.subtitle.textContent = this.strings.nospeech;
                this.announce(this.strings.nospeech);
            },
        });
        this.reader.rate = this.rate;
    }

    /**
     * Wires the events and shows the toolbar.
     *
     * @returns {void}
     */
    start() {
        this.study = new StudyDrawer(this);
        this.study.start();
        this.pageReader = createPageReader(this, this.config.reader);
        this.dock = new Dock(this.host, [this.el.launcher, this.el.capsule]);
        this.bindToolbar();
        this.bindPage();
        this.loadVoices();
        this.render();
        if (loadSetting('open', '0') === '1') {
            this.openCapsule(false);
        }
        this.pageReader.start();
        this.dock.start();
    }

    /**
     * Returns the features on for the current user, or for students during the student preview.
     *
     * @returns {{tts: boolean, spotlight: boolean, readingaids: boolean, dictionary: boolean, study: boolean,
     *     tldr: boolean, bionic: boolean, exports: boolean, shortcuts: boolean}}
     */
    features() {
        const features = this.policy.features || {};
        return {
            tts: !!features.tts && canSpeak(),
            spotlight: !!features.spotlight,
            readingaids: !!features.readingaids,
            dictionary: !!features.dictionary && !!this.config.loggedin,
            study: !!features.study,
            tldr: !!features.tldr,
            bionic: !!features.bionic,
            exports: !!features.exports,
            shortcuts: features.shortcuts !== false,
        };
    }

    /**
     * Reads a setting kept in the browser.
     *
     * @param {string} key Setting name.
     * @param {string} fallback Value when the setting is not stored.
     * @returns {string}
     */
    load(key, fallback) {
        return loadSetting(key, fallback);
    }

    /**
     * Keeps a setting in the browser.
     *
     * @param {string} key Setting name.
     * @param {string|number|boolean} value Value.
     * @returns {void}
     */
    save(key, value) {
        saveSetting(key, value);
    }

    /**
     * Fills the placeholders of a language string.
     *
     * @param {string} text String.
     * @param {string|number|object} value Value or values.
     * @returns {string}
     */
    format(text, value) {
        return format(text, value);
    }

    /**
     * Whether the user prefers less motion.
     *
     * @returns {boolean}
     */
    reducedMotion() {
        return reducedMotion();
    }

    /**
     * Whether the user sees the governance tools now.
     *
     * @returns {boolean}
     */
    managing() {
        return !!this.target && !this.preview;
    }

    /**
     * Wires the buttons of the toolbar.
     *
     * @returns {void}
     */
    bindToolbar() {
        const el = this.el;
        el.launcher.addEventListener('click', () => this.openCapsule(true));
        el.collapse.addEventListener('click', () => this.closeCapsule());
        el.play.addEventListener('click', () => this.togglePlay());
        el.prev.addEventListener('click', () => this.reader.move(-1));
        el.next.addEventListener('click', () => this.reader.move(1));
        el.speed.addEventListener('click', () => this.nextSpeed());
        el.voice.addEventListener('click', () => this.nextVoice());
        el.spotlight.addEventListener('click', () => this.toggleSpotlight());
        el.recenter.addEventListener('click', () => this.recenter());
        el.listen.addEventListener('click', () => this.readSelection());
        el.define.addEventListener('click', () => {
            if (this.selection) {
                this.define(this.selection.text, this.selection.range);
            }
        });
        el.speedread.addEventListener('click', () => {
            if (this.selection) {
                this.study.speedReadSelection(this.selection.range);
            }
        });
        el.addcard.addEventListener('click', () => {
            if (this.selection) {
                el.selbar.hidden = true;
                this.study.addCard(this.selection.text, this.selection.range);
            }
        });
        el.popclose.addEventListener('click', () => this.closePopover());
        el.previewexit.addEventListener('click', () => this.setPreview(false));
        if (el.shield) {
            el.shield.addEventListener('click', () => (el.drawer.hidden ? this.openDrawer() : this.closeDrawer()));
            el.drawerclose.addEventListener('click', () => this.closeDrawer());
            el.policyform.addEventListener('submit', (event) => {
                event.preventDefault();
                this.savePolicy();
            });
            el.policyform.addEventListener('change', (event) => {
                if (event.target.name === 'mode') {
                    this.syncLocks();
                }
            });
            el.preview.addEventListener('change', () => this.setPreview(el.preview.checked));
        }
    }

    /**
     * Wires the events of the page: shortcuts, selection, double click, scrolling.
     *
     * @returns {void}
     */
    bindPage() {
        document.addEventListener('keydown', (event) => this.onKey(event));
        let selectionTimer = null;
        document.addEventListener('selectionchange', () => {
            clearTimeout(selectionTimer);
            selectionTimer = setTimeout(() => this.onSelection(), 300);
        });
        document.addEventListener('dblclick', (event) => this.onDoubleClick(event));
        document.addEventListener('pointerdown', (event) => {
            if (!event.composedPath().includes(this.host)) {
                this.closePopover(false);
            }
        });
        const userScroll = () => {
            if (this.reader.state === 'playing' && this.follow) {
                this.follow = false;
                this.el.recenter.hidden = false;
            }
        };
        window.addEventListener('wheel', userScroll, {passive: true});
        window.addEventListener('touchmove', userScroll, {passive: true});
        document.addEventListener('keydown', (event) => {
            if (/^(PageUp|PageDown|ArrowUp|ArrowDown|Home|End)$/.test(event.key) && !isEditable(event.target)
                    && !event.composedPath().includes(this.host)) {
                userScroll();
            }
        });
        window.addEventListener('scroll', () => {
            this.el.selbar.hidden = true;
            this.queueSpotlight();
        }, {passive: true});
        window.addEventListener('resize', () => this.queueSpotlight(), {passive: true});
        document.addEventListener('mousemove', (event) => {
            this.pointerY = event.clientY;
            if (this.reader.state !== 'playing') {
                this.queueSpotlight();
            }
        }, {passive: true});
        document.addEventListener('visibilitychange', () => {
            if (document.visibilityState === 'hidden') {
                this.flushUsage();
            }
        });
        window.addEventListener('pagehide', () => this.reader.cancel());
    }

    /**
     * Handles the keyboard: Alt+R reads or pauses, Alt+K opens or closes the toolbar, Escape closes popups.
     *
     * Shortcuts are off in Safe Exam Browser, where they could clash with its own keys.
     *
     * @param {KeyboardEvent} event Key event.
     * @returns {void}
     */
    onKey(event) {
        if (event.key === 'Escape') {
            if (!this.el.popover.hidden) {
                this.closePopover();
            } else if (this.study.rsvpOpen()) {
                this.study.closeRsvp();
            } else if (this.study.isOpen()) {
                this.study.close();
            } else if (this.el.drawer && !this.el.drawer.hidden) {
                this.closeDrawer();
            } else if (!this.el.selbar.hidden) {
                this.el.selbar.hidden = true;
            }
            return;
        }
        if (!this.features().shortcuts || !event.altKey || event.ctrlKey || event.metaKey || event.shiftKey) {
            return;
        }
        if (isEditable(event.composedPath()[0])) {
            return;
        }
        if (event.code === 'KeyR' && this.features().tts && this.policy.enabled) {
            event.preventDefault();
            if (this.el.capsule.hidden) {
                this.openCapsule(false);
            }
            this.togglePlay();
        } else if (event.code === 'KeyK') {
            event.preventDefault();
            if (this.el.capsule.hidden) {
                this.openCapsule(true);
            } else {
                this.closeCapsule();
            }
        }
    }

    /**
     * Shows the state of the policy, speech and preview in the toolbar.
     *
     * @returns {void}
     */
    render() {
        const el = this.el;
        const features = this.features();
        const enabled = !!this.policy.enabled;
        const hiddenforstudents = this.preview && !enabled;
        const speech = enabled && features.tts;

        el.launcher.hidden = hiddenforstudents || !el.capsule.hidden;
        if (hiddenforstudents) {
            el.capsule.hidden = true;
        }
        el.kbd.hidden = !features.shortcuts;
        ['play', 'prev', 'next', 'wave', 'speed', 'voice'].forEach((name) => {
            el[name].hidden = !speech;
        });
        el.spotlight.hidden = !(enabled && features.spotlight);
        el.spotlight.setAttribute('aria-pressed', this.spotlight ? 'true' : 'false');
        if (el.shield) {
            el.shield.hidden = !this.managing();
        }
        el.previewbar.hidden = !this.preview;
        el.define.hidden = !features.dictionary;
        el.listen.hidden = !speech;

        el.badge.hidden = false;
        el.badge.className = 'ra-badge';
        if (!enabled) {
            el.badge.textContent = this.strings.badge_nogo;
            el.badge.classList.add('ra-nogo');
        } else if (this.policy.seb) {
            el.badge.textContent = this.strings.badge_seb;
            el.badge.classList.add('ra-examsafe');
        } else if (this.policy.mode === MODE.EXAMSAFE) {
            el.badge.textContent = this.strings.badge_examsafe;
            el.badge.classList.add('ra-examsafe');
        } else {
            el.badge.hidden = true;
        }
        this.study.render();

        el.speed.textContent = this.rate + 'x';
        el.speed.setAttribute('aria-label', format(this.strings.speed, this.rate));
        this.renderVoice();

        if (this.reader.state === 'stopped') {
            el.title.textContent = this.pageTitle();
            if (!enabled) {
                el.subtitle.textContent = this.strings.nogohint;
            } else if (!canSpeak()) {
                el.subtitle.textContent = this.strings.nospeech;
            } else {
                el.subtitle.textContent = this.strings.ready;
            }
        }
        this.queueSpotlight();
        this.dock.queue();
    }

    /**
     * Returns the heading of the page, for the toolbar title.
     *
     * @returns {string}
     */
    pageTitle() {
        const heading = this.root.querySelector('h1, h2') || document.querySelector('#page-header h1, h1');
        return (heading ? heading.textContent : document.title).replace(/\s+/g, ' ').trim();
    }

    /**
     * Opens the capsule.
     *
     * @param {boolean} focus Whether to move the focus into it.
     * @returns {void}
     */
    openCapsule(focus) {
        if (this.preview && !this.policy.enabled) {
            return;
        }
        this.el.capsule.hidden = false;
        this.el.launcher.hidden = true;
        this.el.launcher.setAttribute('aria-expanded', 'true');
        saveSetting('open', 1);
        this.render();
        if (focus) {
            const first = [this.el.play, this.el.shield, this.el.collapse].find((button) => button && !button.hidden);
            first.focus();
        }
    }

    /**
     * Closes the capsule, stopping speech and closing the drawer.
     *
     * @returns {void}
     */
    closeCapsule() {
        this.pageReader.cancel(false);
        this.reader.stop();
        this.closeDrawer(false);
        this.study.close(false);
        this.study.closeRsvp(false);
        this.el.capsule.hidden = true;
        this.el.launcher.setAttribute('aria-expanded', 'false');
        saveSetting('open', 0);
        this.render();
        this.el.launcher.focus();
    }

    /**
     * Plays, pauses or resumes.
     *
     * @returns {void}
     */
    togglePlay() {
        if (!this.features().tts) {
            return;
        }
        if (this.reader.state === 'playing') {
            this.reader.pause();
            return;
        }
        if (this.reader.state === 'paused') {
            this.reader.play();
            return;
        }
        if (!this.hasVoice(this.policy.lang)) {
            return;
        }
        this.scope = 'page';
        const sentences = collectSentences(this.root, this.policy.lang);
        if (!sentences.length) {
            this.nothingToRead();
            return;
        }
        const readable = this.withVoice(sentences);
        if (!readable.length) {
            return;
        }
        this.reader.load(readable);
        this.follow = true;
        this.reader.play(this.firstVisible(readable));
        this.countUse();
    }

    /**
     * Reads the current selection.
     *
     * @returns {void}
     */
    readSelection() {
        if (!this.selection || !this.features().tts || !this.hasVoice(this.policy.lang)) {
            return;
        }
        const range = this.selection.range;
        let root = range.commonAncestorContainer;
        if (root.nodeType !== Node.ELEMENT_NODE) {
            root = root.parentElement;
        }
        const sentences = collectSentences(root, this.policy.lang, range);
        this.el.selbar.hidden = true;
        if (!sentences.length) {
            this.nothingToRead();
            return;
        }
        if (this.el.capsule.hidden) {
            this.openCapsule(false);
        }
        const readable = this.withVoice(sentences);
        if (!readable.length) {
            return;
        }
        this.scope = 'selection';
        this.reader.load(readable);
        this.follow = true;
        this.reader.play(0);
        this.countUse();
    }

    /**
     * Reads sentences collected by a page reader, such as one quiz question.
     *
     * @param {Array} sentences Sentences from collectSentences().
     * @param {string} scope Name of what is read.
     * @returns {void}
     */
    readSentences(sentences, scope) {
        if (!this.features().tts || !this.hasVoice(this.policy.lang)) {
            return;
        }
        if (!sentences.length) {
            this.nothingToRead();
            return;
        }
        if (this.el.capsule.hidden) {
            this.openCapsule(false);
        }
        const readable = this.withVoice(sentences);
        if (!readable.length) {
            return;
        }
        this.scope = scope;
        this.reader.load(readable);
        this.follow = true;
        this.reader.play(0);
        this.countUse();
    }

    /**
     * Says that there is no text to read, in the toolbar and to screen readers.
     *
     * @returns {void}
     */
    nothingToRead() {
        if (this.el.capsule.hidden) {
            this.openCapsule(false);
        }
        this.el.subtitle.textContent = this.strings.nosentences;
        this.announce(this.strings.nosentences);
    }

    /**
     * Returns the first sentence on screen, so reading starts where the reader is.
     *
     * @param {Array} sentences Sentences.
     * @returns {number}
     */
    firstVisible(sentences) {
        for (let i = 0; i < sentences.length; i++) {
            const range = rangeIn(sentences[i].paragraph, sentences[i].start, sentences[i].end);
            const rect = range ? range.getBoundingClientRect() : null;
            if (rect && (rect.width || rect.height) && rect.bottom > 0 && rect.top < window.innerHeight) {
                return i;
            }
        }
        return 0;
    }

    /**
     * Highlights the sentence being read and keeps it on screen.
     *
     * @param {number} index Sentence index.
     * @param {object} sentence Sentence.
     * @returns {void}
     */
    showSentence(index, sentence) {
        const range = rangeIn(sentence.paragraph, sentence.start, sentence.end);
        this.currentRange = range;
        paint('readassist-sentence', range);
        paint('readassist-word', null);
        const total = this.reader.sentences.length;
        this.el.title.textContent = sentence.heading || this.pageTitle();
        this.el.subtitle.textContent = format(this.strings.position, {current: index + 1, total});
        this.el.ring.style.strokeDashoffset = String(RING * (1 - (index + 1) / total));
        if (this.follow && range) {
            this.scrollTo(range);
        }
        this.queueSpotlight();
    }

    /**
     * Shows whether speech is playing.
     *
     * @param {string} state playing, paused or stopped.
     * @returns {void}
     */
    showState(state) {
        const playing = state === 'playing';
        this.el.capsule.classList.toggle('ra-playing', playing);
        this.el.play.setAttribute('aria-label', playing ? this.strings.pause : this.strings.play);
        this.el.play.title = playing ? this.strings.pause : this.strings.play;
        if (this.pageReader) {
            this.pageReader.stateChanged(state);
        }
        if (state === 'stopped') {
            this.currentRange = null;
            this.el.recenter.hidden = true;
            this.el.ring.style.strokeDashoffset = String(RING);
            paint('readassist-sentence', null);
            paint('readassist-word', null);
            if (this.reader.sentences.length && this.scope === 'page') {
                this.announce(this.strings.finished);
            }
            this.render();
        }
        this.queueSpotlight();
    }

    /**
     * Scrolls a range into the comfortable middle of the screen when it is near an edge.
     *
     * @param {Range} range Range.
     * @returns {void}
     */
    scrollTo(range) {
        const rect = range.getBoundingClientRect();
        if (!rect.width && !rect.height) {
            return;
        }
        if (rect.top < 96 || rect.bottom > window.innerHeight - 140) {
            window.scrollTo({
                top: window.scrollY + rect.top - window.innerHeight * 0.35,
                behavior: reducedMotion() ? 'auto' : 'smooth',
            });
        }
    }

    /**
     * Follows the spoken text again after the user scrolled away.
     *
     * @returns {void}
     */
    recenter() {
        this.follow = true;
        this.el.recenter.hidden = true;
        if (this.currentRange) {
            this.scrollTo(this.currentRange);
        }
    }

    /**
     * Moves to the next reading speed.
     *
     * @returns {void}
     */
    nextSpeed() {
        this.rate = SPEEDS[(SPEEDS.indexOf(this.rate) + 1) % SPEEDS.length];
        saveSetting('rate', this.rate);
        this.reader.setRate(this.rate);
        this.render();
    }

    /**
     * Loads the voices of the browser, which some browsers only list after a while.
     *
     * @returns {void}
     */
    loadVoices() {
        if (!canSpeak()) {
            return;
        }
        const update = () => {
            this.voices = window.speechSynthesis.getVoices() || [];
            this.renderVoice();
        };
        update();
        if (typeof window.speechSynthesis.addEventListener === 'function') {
            window.speechSynthesis.addEventListener('voiceschanged', update);
        } else {
            window.speechSynthesis.onvoiceschanged = update;
        }
    }

    /**
     * Lists the voices allowed for a language, best first.
     *
     * @param {string} lang Language.
     * @returns {SpeechSynthesisVoice[]}
     */
    voicesFor(lang) {
        return rankVoices(this.voices, lang, !!this.config.onlinevoices);
    }

    /**
     * Returns the voice for a language: the one the user picked, or the best one.
     *
     * @param {string} lang Language.
     * @returns {SpeechSynthesisVoice|null}
     */
    voiceFor(lang) {
        const voices = this.voicesFor(lang);
        const picked = loadSetting('voice_' + primaryLanguage(lang), '');
        return voices.find((voice) => voice.voiceURI === picked) || voices[0] || null;
    }

    /**
     * Whether the page language can be read with an allowed voice; tells the user when not.
     *
     * Browsers that have not listed their voices yet are trusted to use their own.
     *
     * @param {string} lang Language.
     * @returns {boolean}
     */
    hasVoice(lang) {
        if (!this.voices.length || this.voicesFor(lang).length) {
            return true;
        }
        const message = this.noVoiceMessage(lang);
        this.announce(message);
        this.el.subtitle.textContent = message;
        return false;
    }

    /**
     * Says that there is no voice for a language.
     *
     * @param {string} lang Language.
     * @returns {string}
     */
    noVoiceMessage(lang) {
        let name = toBcp47(lang);
        try {
            name = new Intl.DisplayNames([document.documentElement.lang || 'en'], {type: 'language'}).of(name) || name;
        } catch (e) {
            // Older browsers show the code.
        }
        return format(this.strings.novoice, name);
    }

    /**
     * Leaves out sentences in a language without an allowed voice, and tells the user.
     *
     * Without a voice of its own choice the browser would take any voice, also one that sends the text online.
     *
     * @param {Array} sentences Sentences from collectSentences().
     * @returns {Array}
     */
    withVoice(sentences) {
        if (!this.voices.length) {
            return sentences;
        }
        const missing = new Set([...new Set(sentences.map((sentence) => sentence.lang))]
            .filter((lang) => !this.voicesFor(lang).length));
        const readable = sentences.filter((sentence) => !missing.has(sentence.lang));
        // The toolbar shows the position while it reads the rest, so the message needs a place of its own.
        missing.forEach((lang) => readable.length ? addToast(escapeHtml(this.noVoiceMessage(lang))) : this.hasVoice(lang));
        return readable;
    }

    /**
     * Shows the voice in use on the voice button.
     *
     * @returns {void}
     */
    renderVoice() {
        const voice = this.voiceFor(this.policy.lang);
        let label = this.strings.voicedefault;
        let full = label;
        if (voice) {
            label = shortVoiceName(voice);
            full = voice.name;
            if (!voice.localService) {
                label = format(this.strings.voiceonline, label);
                full = format(this.strings.voiceonline, full);
            }
        }
        this.el.voice.textContent = label;
        this.el.voice.title = format(this.strings.voice, full);
        this.el.voice.setAttribute('aria-label', format(this.strings.voice, full));
        this.el.voice.disabled = this.voicesFor(this.policy.lang).length < 2;
    }

    /**
     * Moves to the next good voice for the page language.
     *
     * @returns {void}
     */
    nextVoice() {
        const voices = this.voicesFor(this.policy.lang).slice(0, MAX_VOICES);
        if (voices.length < 2) {
            return;
        }
        const current = this.voiceFor(this.policy.lang);
        const next = voices[(voices.indexOf(current) + 1) % voices.length];
        saveSetting('voice_' + primaryLanguage(this.policy.lang), next.voiceURI);
        this.renderVoice();
        this.announce(this.el.voice.title);
        this.reader.restart();
    }

    /**
     * Turns the line spotlight on or off.
     *
     * @returns {void}
     */
    toggleSpotlight() {
        this.spotlight = !this.spotlight;
        saveSetting('spotlight', this.spotlight ? 1 : 0);
        this.render();
    }

    /**
     * Redraws the line spotlight at the next frame.
     *
     * @returns {void}
     */
    queueSpotlight() {
        if (this.frame) {
            return;
        }
        this.frame = window.requestAnimationFrame(() => {
            this.frame = null;
            this.drawSpotlight();
        });
    }

    /**
     * Dims the page except a band around the spoken sentence, or around the pointer when not reading.
     *
     * @returns {void}
     */
    drawSpotlight() {
        const on = this.spotlight && this.features().spotlight && this.policy.enabled && !this.el.capsule.hidden;
        this.el.spot.hidden = !on;
        if (!on) {
            return;
        }
        let top;
        let bottom;
        const rect = this.currentRange && this.reader.state !== 'stopped' ? this.currentRange.getBoundingClientRect() : null;
        if (rect && (rect.width || rect.height)) {
            top = rect.top - 6;
            bottom = rect.bottom + 6;
        } else {
            const y = this.pointerY === null ? window.innerHeight / 2 : this.pointerY;
            top = y - 30;
            bottom = y + 30;
        }
        this.el.spottop.style.height = Math.max(0, top) + 'px';
        this.el.spotbottom.style.top = Math.max(0, bottom) + 'px';
        this.el.spotbottom.style.bottom = '0';
    }

    /**
     * Offers the selection bar for text selected in the page.
     *
     * @returns {void}
     */
    onSelection() {
        const selection = document.getSelection();
        const bar = this.el.selbar;
        if (!this.el.popover.hidden) {
            bar.hidden = true;
            return;
        }
        if (!selection || selection.isCollapsed || !selection.rangeCount || !this.policy.enabled) {
            if (!bar.contains(this.shadow.activeElement)) {
                bar.hidden = true;
            }
            return;
        }
        const range = selection.getRangeAt(0);
        const text = selection.toString().replace(/\s+/g, ' ').trim();
        let container = range.commonAncestorContainer;
        if (container.nodeType !== Node.ELEMENT_NODE) {
            container = container.parentElement;
        }
        const actions = this.selectionActions(text);
        const offered = Object.values(actions).some(Boolean);
        if (!text || !container || this.host.contains(container) || container.closest('[data-readassist-ignore]')
                || isEditable(container) || !offered) {
            bar.hidden = true;
            return;
        }
        this.selection = {range: range.cloneRange(), text};
        Object.keys(actions).forEach((name) => {
            this.el[name].hidden = !actions[name];
        });
        bar.hidden = false;
        this.placeSelectionBar(range.getBoundingClientRect());
    }

    /**
     * Returns which selection bar buttons apply to a selected text.
     *
     * @param {string} text Selected text, with spaces collapsed.
     * @returns {{listen: boolean, define: boolean, speedread: boolean, addcard: boolean}}
     */
    selectionActions(text) {
        const features = this.features();
        const study = this.study.allowed();
        const short = text.length <= MAX_SELECTION;
        const word = LOOKUP_TEXT.test(text);
        return {
            listen: features.tts && short,
            define: features.dictionary && word,
            speedread: study.study && short && /\s/.test(text),
            addcard: study.cards && word,
        };
    }

    /**
     * Places the selection bar above the selection, or below it near the top of the screen.
     *
     * @param {DOMRect} rect Where the selection is.
     * @returns {void}
     */
    placeSelectionBar(rect) {
        const bar = this.el.selbar;
        const width = bar.offsetWidth;
        const height = bar.offsetHeight;
        let top = rect.top - height - 8;
        if (top < 8) {
            top = rect.bottom + 8;
        }
        const left = Math.min(Math.max(8, rect.left + rect.width / 2 - width / 2), window.innerWidth - width - 8);
        bar.style.top = top + 'px';
        bar.style.left = left + 'px';
    }

    /**
     * Looks up a double-clicked word.
     *
     * @param {MouseEvent} event Double click.
     * @returns {void}
     */
    onDoubleClick(event) {
        if (!this.features().dictionary || !this.policy.enabled || event.composedPath().includes(this.host)
                || isEditable(event.target)) {
            return;
        }
        const selection = document.getSelection();
        const text = selection ? selection.toString().trim() : '';
        if (!text || !LOOKUP_TEXT.test(text) || !selection.rangeCount) {
            return;
        }
        this.el.selbar.hidden = true;
        this.define(text, selection.getRangeAt(0).cloneRange());
    }

    /**
     * Opens the dictionary popover for a word.
     *
     * @param {string} word Word or short phrase.
     * @param {Range} range Where the word is.
     * @returns {Promise<void>}
     */
    async define(word, range) {
        if (!this.features().dictionary) {
            return;
        }
        // Only the last word asked for may fill the card, whatever answer comes first.
        const turn = ++this.defining;
        this.el.selbar.hidden = true;
        this.returnFocus = document.activeElement;
        this.el.poptitle.textContent = word;
        this.el.poptitle.removeAttribute('lang');
        this.el.popbody.replaceChildren(make('p', 'ra-msg', this.strings.dict_loading));
        this.el.popover.hidden = false;
        this.placePopover(range.getBoundingClientRect());
        this.el.poptitle.focus();

        const pending = new Pending('local_readassist/define');
        try {
            const result = await this.lookup(word, range);
            if (turn === this.defining) {
                this.showEntry(word, result, range);
            }
        } catch (error) {
            if (turn !== this.defining) {
                return;
            }
            const message = (error && error.errorcode && error.message) || this.strings.dict_error;
            this.el.popbody.replaceChildren(make('p', 'ra-msg', message));
        } finally {
            pending.resolve();
        }
    }

    /**
     * Looks a word up: from this page's results, then the store on the device, then the server.
     *
     * @param {string} word Word or short phrase.
     * @param {Range} range Where the word is, for its language.
     * @returns {Promise<object>} Result of local_readassist_lookup_word.
     */
    async lookup(word, range) {
        let holder = range.commonAncestorContainer;
        if (holder.nodeType !== Node.ELEMENT_NODE) {
            holder = holder.parentElement;
        }
        const langholder = holder ? holder.closest('[lang]') : null;
        const lang = langholder && langholder !== document.documentElement ? langholder.getAttribute('lang') : '';
        const key = (lang || this.policy.lang) + '|' + word.toLowerCase();
        if (this.lookups.has(key)) {
            return this.lookups.get(key);
        }
        let result = await this.study.store.getLookup(key);
        if (!result) {
            result = await request('local_readassist_lookup_word', {
                contextid: this.policy.contextid,
                word,
                lang: lang.replace(/-/g, '_'),
            });
            await this.study.store.putLookup(key, result);
        }
        this.lookups.set(key, result);
        return result;
    }

    /**
     * Places the popover below the word, or above it when there is no room.
     *
     * @param {DOMRect} rect Where the word is.
     * @returns {void}
     */
    placePopover(rect) {
        const popover = this.el.popover;
        const width = popover.offsetWidth;
        popover.style.maxHeight = '';
        const below = window.innerHeight - rect.bottom - 18;
        const above = rect.top - 18;
        const under = popover.offsetHeight <= below || below >= above;
        const room = under ? below : above;
        // Where neither side is high enough, the card scrolls instead of lying on the word.
        if (popover.offsetHeight > room && room >= 140) {
            popover.style.maxHeight = room + 'px';
        }
        const height = popover.offsetHeight;
        const wanted = under ? rect.bottom + 10 : rect.top - height - 10;
        const top = Math.max(8, Math.min(wanted, window.innerHeight - height - 8));
        const left = Math.min(Math.max(8, rect.left), window.innerWidth - width - 8);
        popover.style.top = top + 'px';
        popover.style.left = left + 'px';
    }

    /**
     * Shows a dictionary result in the popover.
     *
     * @param {string} word Word as selected.
     * @param {object} result Result of local_readassist_lookup_word.
     * @param {Range} range Where the word is, for a flashcard.
     * @returns {void}
     */
    showEntry(word, result, range) {
        const body = this.el.popbody;
        body.replaceChildren();
        if (!result.found || !result.entries.length) {
            body.append(make('p', 'ra-msg', format(this.strings.dict_notfound, word)));
            return;
        }
        const entries = result.entries.slice(0, 3);
        const syllables = entries[0].syllables || [];
        const textlang = toBcp47(result.lang || this.policy.lang);
        const title = this.el.poptitle;
        title.replaceChildren();
        title.lang = textlang;
        if (syllables.length > 1) {
            syllables.forEach((syllable, index) => {
                if (index) {
                    title.append(make('span', 'ra-dot', '·'));
                }
                title.append(make('span', index % 2 ? 'ra-syl ra-syl-alt' : 'ra-syl', syllable));
            });
        } else {
            title.textContent = result.headword || word;
        }

        const meta = make('div', 'ra-meta');
        if (result.headword && result.headword !== result.query) {
            meta.append(make('span', 'ra-msg', format(this.strings.baseform, result.headword)));
        }
        if (this.features().tts && this.policy.enabled) {
            const speaklang = textlang;
            [[1, this.strings.dict_speak], [0.6, this.strings.dict_slow]].forEach(([rate, label]) => {
                const button = make('button', 'ra-btn ra-chip', label);
                button.type = 'button';
                button.addEventListener('click', () => this.speakWord(result.headword || word, speaklang, rate));
                meta.append(button);
            });
        }
        if (this.study.allowed().cards) {
            const button = make('button', 'ra-btn ra-chip ra-addcard', this.strings.card_add);
            button.type = 'button';
            button.addEventListener('click', async() => {
                button.disabled = true;
                await this.study.addCard(word, range, result);
                button.textContent = this.strings.card_added;
            });
            meta.append(button);
        }
        body.append(meta);

        entries.forEach((entry) => {
            const block = make('div', 'ra-entry');
            block.lang = textlang;
            block.dir = 'auto';
            const line = make('div', 'ra-meta');
            if (entry.pos) {
                line.append(make('span', 'ra-pos', entry.pos));
            }
            if (entry.ipa) {
                line.append(make('span', 'ra-ipa', entry.ipa));
            }
            block.append(line);
            const senses = make('ol', 'ra-senses');
            entry.senses.slice(0, 3).forEach((sense) => {
                const item = make('li', '', sense.gloss);
                if (sense.example) {
                    item.append(make('span', 'ra-example', sense.example));
                }
                senses.append(item);
            });
            block.append(senses);
            if (entry.synonyms && entry.synonyms.length) {
                block.append(make('p', 'ra-related', format(this.strings.synonyms, entry.synonyms.slice(0, 6).join(', '))));
            }
            body.append(block);
        });
        // The entry is taller than the waiting message: place it again, still beside the word.
        const place = range.getBoundingClientRect();
        this.placePopover(place.width || place.height ? place : this.el.popover.getBoundingClientRect());
    }

    /**
     * Says a word, pausing the page reading first.
     *
     * @param {string} word Word.
     * @param {string} lang Language tag.
     * @param {number} rate Speech rate.
     * @returns {void}
     */
    speakWord(word, lang, rate) {
        if (!this.hasVoice(lang)) {
            return;
        }
        if (this.reader.state === 'playing') {
            this.reader.pause();
        } else {
            this.reader.cancel();
        }
        const utterance = new SpeechSynthesisUtterance(word);
        utterance.lang = lang;
        utterance.rate = rate;
        const voice = this.voiceFor(lang);
        if (voice) {
            utterance.voice = voice;
        }
        window.speechSynthesis.speak(utterance);
    }

    /**
     * Closes the dictionary popover.
     *
     * @param {boolean} restore Whether to move the focus back to where it was.
     * @returns {void}
     */
    closePopover(restore = true) {
        if (this.el.popover.hidden) {
            return;
        }
        this.defining++;
        this.el.popover.hidden = true;
        if (restore && this.returnFocus instanceof HTMLElement && this.returnFocus.isConnected) {
            this.returnFocus.focus();
        }
        this.returnFocus = null;
    }

    /**
     * Opens the governance drawer.
     *
     * @returns {void}
     */
    openDrawer() {
        if (!this.managing()) {
            return;
        }
        this.study.close(false);
        this.renderDrawer();
        const form = this.el.policyform;
        const mode = form.querySelector('input[name="mode"][value="' + this.target.mode + '"]');
        if (mode) {
            mode.checked = true;
        }
        form.querySelectorAll('input[name="lock"]').forEach((box) => {
            box.checked = !!this.target.locks[box.value];
        });
        this.el.preview.checked = this.preview;
        this.el.policyerror.hidden = true;
        this.syncLocks();
        this.el.drawer.hidden = false;
        this.el.shield.setAttribute('aria-expanded', 'true');
        this.el.drawer.querySelector('h2').focus();
    }

    /**
     * Closes the governance drawer.
     *
     * @param {boolean} restore Whether to move the focus back to the shield.
     * @returns {void}
     */
    closeDrawer(restore = true) {
        if (!this.el.drawer || this.el.drawer.hidden) {
            return;
        }
        this.el.drawer.hidden = true;
        this.el.shield.setAttribute('aria-expanded', 'false');
        if (restore && !this.el.shield.hidden) {
            this.el.shield.focus();
        }
    }

    /**
     * Fills the drawer with the cascade and the policy in effect.
     *
     * @returns {void}
     */
    renderDrawer() {
        const strings = this.strings;
        const target = this.target;
        this.el.targetname.textContent = target.name;

        const tiers = [{name: strings.site, mode: target.sitemode, current: false}];
        let listed = false;
        (this.policy.cascade || []).forEach((tier) => {
            const current = tier.contextid === target.contextid;
            listed = listed || current;
            tiers.push({name: tier.name, mode: tier.mode, current});
        });
        if (!listed) {
            tiers.push({name: target.name, mode: target.mode, current: true});
        }
        const list = this.el.cascade;
        list.replaceChildren();
        tiers.forEach((tier) => {
            const item = make('li', tier.current ? 'ra-current' : '', tier.name + ': ' + strings['mode' + tier.mode]);
            if (tier.current) {
                item.setAttribute('aria-current', 'true');
            }
            list.append(item);
        });
        this.el.effective.textContent = format(strings.effective, strings['mode' + this.policy.mode]);

        const ceiling = target.ceiling;
        this.el.ceiling.hidden = ceiling >= MODE.FULL;
        this.el.ceiling.textContent = format(strings.policy_ceiling, strings['mode' + ceiling]);
        this.el.policyform.querySelectorAll('input[name="mode"]').forEach((input) => {
            const value = parseInt(input.value, 10);
            input.disabled = value !== MODE.INHERIT && value > ceiling;
        });
    }

    /**
     * Turns the lock boxes off where the chosen mode turns every study feature off anyway.
     *
     * @returns {void}
     */
    syncLocks() {
        const checked = this.el.policyform.querySelector('input[name="mode"]:checked');
        const mode = checked ? parseInt(checked.value, 10) : MODE.INHERIT;
        const off = mode === MODE.BLOCKED || mode === MODE.EXAMSAFE;
        this.el.locks.querySelectorAll('input').forEach((box) => {
            box.disabled = off;
        });
    }

    /**
     * Saves the policy chosen in the drawer and applies the result to the page.
     *
     * @returns {Promise<void>}
     */
    async savePolicy() {
        const form = this.el.policyform;
        const checked = form.querySelector('input[name="mode"]:checked');
        if (!checked) {
            return;
        }
        const mode = parseInt(checked.value, 10);
        const locks = {};
        form.querySelectorAll('input[name="lock"]').forEach((box) => {
            locks[box.value] = box.checked;
        });

        const pending = new Pending('local_readassist/savepolicy');
        this.el.save.disabled = true;
        this.el.policyerror.hidden = true;
        try {
            const result = await request('local_readassist_save_policy', {
                contextid: this.target.contextid,
                mode,
                locks,
            });
            const policy = JSON.parse(result.policy);
            this.policy = Object.assign({}, policy, {contextid: this.policy.contextid, lang: this.policy.lang});
            this.target.mode = mode;
            this.target.locks = locks;
            if (!this.policy.enabled || !this.features().tts) {
                this.reader.stop();
            }
            this.renderDrawer();
            this.render();
            this.announce(this.strings.policy_saved);
        } catch (error) {
            const message = format(this.strings.policy_failed, (error && error.errorcode && error.message) || '').trim();
            this.el.policyerror.textContent = message;
            this.el.policyerror.hidden = false;
            this.announce(message);
        } finally {
            this.el.save.disabled = false;
            pending.resolve();
        }
    }

    /**
     * Shows the page as students see it, or goes back.
     *
     * @param {boolean} on Whether the preview is on.
     * @returns {void}
     */
    setPreview(on) {
        this.preview = on;
        this.closeDrawer(false);
        this.closePopover(false);
        if (on && !this.policy.enabled) {
            this.reader.stop();
        }
        this.render();
        if (on) {
            this.el.previewexit.focus();
        } else if (this.el.shield && !this.el.capsule.hidden) {
            this.el.shield.focus();
        } else {
            this.el.launcher.focus();
        }
    }

    /**
     * Counts one use of read aloud or a study tool; counts are sent in batches.
     *
     * @param {string} feature tts or study.
     * @returns {void}
     */
    countUse(feature = 'tts') {
        if (!this.config.loggedin) {
            return;
        }
        this.usage[feature] = (this.usage[feature] || 0) + 1;
        if (!this.usageTimer) {
            this.usageTimer = setTimeout(() => this.flushUsage(), USAGE_DELAY);
        }
    }

    /**
     * Sends the counted uses. Only a number is sent: no text, page or user details.
     *
     * @returns {void}
     */
    flushUsage() {
        clearTimeout(this.usageTimer);
        this.usageTimer = null;
        Object.keys(this.usage).filter((feature) => this.usage[feature] > 0).forEach((feature) => {
            const count = Math.min(this.usage[feature], 100);
            this.usage[feature] = 0;
            request('local_readassist_record_usage', {contextid: this.policy.contextid, feature, count}).catch(() => null);
        });
    }

    /**
     * Tells screen reader users about a change.
     *
     * @param {string} message Message.
     * @returns {void}
     */
    announce(message) {
        const live = this.el.live;
        live.textContent = '';
        setTimeout(() => {
            live.textContent = message;
        }, 50);
    }
}

/**
 * Starts the reading toolbar.
 *
 * @param {string} selector Selector of the host element rendered by the server.
 * @returns {void}
 */
export const init = (selector) => {
    const host = document.querySelector(selector);
    if (!host || host.shadowRoot || !host.querySelector('template')) {
        return;
    }
    let config;
    try {
        config = JSON.parse(host.dataset.config);
    } catch (e) {
        return;
    }
    const toolbar = new Toolbar(host, config);
    toolbar.start();
};
