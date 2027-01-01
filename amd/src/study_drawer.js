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
 * Study drawer of the reading toolbar: key points, flashcards, outline and the reading display, plus the speed reader.
 *
 * The drawer lives in the toolbar's shadow root. The page is only painted with highlights and, for fonts and text
 * spacing, one style sheet that the user turns on. The reading display applies while the toolbar is open, so
 * closing the toolbar gives the page back as the theme draws it.
 *
 * @module     local_readassist/study_drawer
 * @author     Fliega
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

import {add as addToast} from 'core/toast';
import {collectSentences, paint, rangeIn, splitSentences} from 'local_readassist/tts_engine';
import {
    DeviceStore,
    FocusNoise,
    FONTS,
    ankiCsv,
    bionicRanges,
    canHighlight,
    cornellMarkdown,
    displayStyles,
    download,
    estimateTimes,
    fileName,
    outline,
    paintAll,
    rsvpWords,
    splitAtOrp,
    takeaways,
    wordDelay,
} from 'local_readassist/study_tools';

/** @type {string[]} Tabs of the drawer, in order. */
const TABS = ['points', 'cards', 'outline', 'display'];

/** @type {string[]} Colour tints offered. */
const TINTS = ['none', 'cream', 'peach', 'rose', 'mint', 'aqua', 'lavender', 'grey'];

/** @type {number[]} Lowest, default and highest speed reader speed, in words per minute. */
const WPM = [250, 300, 750];

/** @type {number} Words the speed reader goes back. */
const RSVP_BACK = 10;

/** @type {number} Longest context sentence kept on a flashcard. */
const MAX_CONTEXT = 280;

/** @type {number} Milliseconds a jump target stays highlighted. */
const JUMP_FLASH = 2500;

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
 * The study drawer and speed reader of one toolbar.
 */
export class StudyDrawer {
    /**
     * Creates the drawer.
     *
     * @param {object} toolbar Toolbar that owns the drawer: its elements, policy, strings and helpers.
     */
    constructor(toolbar) {
        this.toolbar = toolbar;
        this.el = toolbar.el;
        this.strings = toolbar.strings;
        this.store = new DeviceStore(toolbar.config.userkey);
        this.noise = new FocusNoise();
        this.tab = toolbar.load('studytab', 'points');
        this.display = {
            font: FONTS[toolbar.load('font', '')] ? toolbar.load('font', '') : 'default',
            spacing: toolbar.load('spacing', '0') === '1',
            tint: TINTS.includes(toolbar.load('tint', 'none')) ? toolbar.load('tint', 'none') : 'none',
            bionic: toolbar.load('bionic', '0') === '1',
        };
        this.sheet = null;
        this.css = '';
        this.bionicPainted = false;
        this.sentences = null;
        this.points = [];
        this.cards = [];
        this.counted = new Set();
        this.flashTimer = null;
        const wpm = parseInt(toolbar.load('wpm', String(WPM[1])), 10);
        this.rsvp = {words: [], index: 0, timer: null, wpm: wpm >= WPM[0] && wpm <= WPM[2] ? wpm : WPM[1], focus: null};
    }

    /**
     * Wires the drawer, the speed reader and the reading display, and applies the saved display.
     *
     * @returns {void}
     */
    start() {
        const el = this.el;
        el.studybtn.addEventListener('click', () => (el.study.hidden ? this.open() : this.close()));
        el.studyclose.addEventListener('click', () => this.close());
        el.tabs.addEventListener('click', (event) => {
            const tab = event.target.closest('[data-tab]');
            if (tab) {
                this.showTab(tab.dataset.tab, true);
            }
        });
        el.tabs.addEventListener('keydown', (event) => this.onTabKey(event));
        el.points.addEventListener('click', (event) => {
            const button = event.target.closest('[data-point]');
            if (button) {
                this.jumpToSentence(this.points[parseInt(button.dataset.point, 10)]);
            }
        });
        el.outline.addEventListener('click', (event) => {
            const button = event.target.closest('[data-heading]');
            if (button) {
                this.jumpToHeading(this.headings[parseInt(button.dataset.heading, 10)]);
            }
        });
        el.cards.addEventListener('click', (event) => {
            const button = event.target.closest('[data-card]');
            // The second click of a double click would hit the card that moved up.
            if (button && event.detail < 2) {
                this.removeCard(parseInt(button.dataset.card, 10));
            }
        });
        el.anki.addEventListener('click', () => this.exportAnki());
        el.cornell.addEventListener('click', () => this.exportCornell());

        el.displayform.addEventListener('change', (event) => this.onDisplayChange(event.target));
        el.displayform.addEventListener('submit', (event) => event.preventDefault());
        el.noisevolume.value = this.toolbar.load('noisevolume', '30');
        this.noise.setVolume(parseInt(el.noisevolume.value, 10) / 100);
        el.noisevolume.addEventListener('input', () => {
            this.noise.setVolume(parseInt(el.noisevolume.value, 10) / 100);
            this.toolbar.save('noisevolume', el.noisevolume.value);
        });
        el.rsvpstart.addEventListener('click', () => this.speedReadPage());

        el.rsvpclose.addEventListener('click', () => this.closeRsvp());
        el.rsvpplay.addEventListener('click', () => this.toggleRsvp());
        el.rsvpback.addEventListener('click', () => this.stepRsvp(-RSVP_BACK));
        el.rsvpwpm.min = String(WPM[0]);
        el.rsvpwpm.max = String(WPM[2]);
        el.rsvpwpm.value = String(this.rsvp.wpm);
        el.rsvpwpm.addEventListener('input', () => this.setWpm(parseInt(el.rsvpwpm.value, 10)));
        el.rsvp.addEventListener('keydown', (event) => this.onRsvpKey(event));

        window.addEventListener('pagehide', () => {
            this.noise.stop();
            this.stopRsvp();
        });
        this.applyDisplay();
    }

    /**
     * Returns which parts of the drawer the policy allows.
     *
     * @returns {{points: boolean, cards: boolean, outline: boolean, display: boolean, bionic: boolean, study: boolean}}
     */
    allowed() {
        const features = this.toolbar.features();
        const enabled = !!this.toolbar.policy.enabled;
        return {
            points: enabled && features.tldr,
            cards: enabled && features.exports,
            outline: enabled && features.study,
            display: enabled && features.readingaids,
            bionic: enabled && features.bionic && canHighlight(),
            study: enabled && features.study,
        };
    }

    /**
     * Shows or hides the study button and the parts of the drawer, and reapplies the display, after a policy change.
     *
     * @returns {void}
     */
    render() {
        const allowed = this.allowed();
        const any = TABS.some((tab) => allowed[tab]);
        this.el.studybtn.hidden = !any;
        if (!any) {
            this.close(false);
        }
        TABS.forEach((tab) => {
            this.el.tabs.querySelector('[data-tab="' + tab + '"]').hidden = !allowed[tab];
        });
        this.el.bionicrow.hidden = !allowed.bionic;
        this.el.noiserow.hidden = !(allowed.study && FocusNoise.supported());
        this.el.rsvprow.hidden = !allowed.study;
        this.el.speedread.hidden = !allowed.study;
        this.el.addcard.hidden = !allowed.cards;
        if (!allowed.study) {
            this.noise.stop();
            this.el.noise.checked = false;
            this.closeRsvp(false);
        }
        if (!this.el.study.hidden && !allowed[this.tab]) {
            this.showTab(TABS.find((tab) => allowed[tab]), false);
        }
        this.applyDisplay();
    }

    /**
     * Opens the drawer on the last tab used.
     *
     * @returns {void}
     */
    open() {
        const allowed = this.allowed();
        if (!TABS.some((tab) => allowed[tab])) {
            return;
        }
        this.toolbar.closeDrawer(false);
        this.toolbar.closePopover(false);
        this.sentences = null;
        const times = estimateTimes(this.pageSentences(), this.toolbar.rate);
        this.el.readtime.textContent = this.toolbar.format(this.strings.readtime, {
            read: times.read,
            listen: times.listen,
            words: times.words,
        });
        this.el.study.hidden = false;
        this.el.studybtn.setAttribute('aria-expanded', 'true');
        this.syncDisplayForm();
        this.showTab(allowed[this.tab] ? this.tab : TABS.find((tab) => allowed[tab]), false);
        this.el.studytitle.focus();
    }

    /**
     * Closes the drawer.
     *
     * @param {boolean} restore Whether to move the focus back to the study button.
     * @returns {void}
     */
    close(restore = true) {
        if (this.el.study.hidden) {
            return;
        }
        this.el.study.hidden = true;
        this.el.studybtn.setAttribute('aria-expanded', 'false');
        if (restore && !this.el.studybtn.hidden && !this.el.capsule.hidden) {
            this.el.studybtn.focus();
        }
    }

    /**
     * Whether the drawer is open.
     *
     * @returns {boolean}
     */
    isOpen() {
        return !this.el.study.hidden;
    }

    /**
     * Returns the sentences of the page, collected once per opening of the drawer.
     *
     * @returns {Array}
     */
    pageSentences() {
        if (!this.sentences) {
            this.sentences = collectSentences(this.toolbar.root, this.toolbar.policy.lang);
        }
        return this.sentences;
    }

    /**
     * Shows one tab of the drawer.
     *
     * @param {string} name Tab name.
     * @param {boolean} focus Whether to move the focus to the tab.
     * @returns {void}
     */
    showTab(name, focus) {
        if (!name) {
            return;
        }
        this.tab = name;
        this.toolbar.save('studytab', name);
        this.el.tabs.querySelectorAll('[data-tab]').forEach((tab) => {
            const selected = tab.dataset.tab === name;
            tab.setAttribute('aria-selected', selected ? 'true' : 'false');
            tab.tabIndex = selected ? 0 : -1;
            if (selected && focus) {
                tab.focus();
            }
        });
        this.el.study.querySelectorAll('[data-panel]').forEach((panel) => {
            panel.hidden = panel.dataset.panel !== name;
        });
        if (name === 'points') {
            this.renderPoints();
        } else if (name === 'cards') {
            this.renderCards();
        } else if (name === 'outline') {
            this.renderOutline();
        }
    }

    /**
     * Moves between tabs with the arrow, Home and End keys.
     *
     * @param {KeyboardEvent} event Key event.
     * @returns {void}
     */
    onTabKey(event) {
        const tabs = Array.from(this.el.tabs.querySelectorAll('[data-tab]')).filter((tab) => !tab.hidden);
        const current = tabs.findIndex((tab) => tab.dataset.tab === this.tab);
        let next = null;
        const rtl = getComputedStyle(this.el.tabs).direction === 'rtl';
        if (event.key === (rtl ? 'ArrowLeft' : 'ArrowRight')) {
            next = (current + 1) % tabs.length;
        } else if (event.key === (rtl ? 'ArrowRight' : 'ArrowLeft')) {
            next = (current - 1 + tabs.length) % tabs.length;
        } else if (event.key === 'Home') {
            next = 0;
        } else if (event.key === 'End') {
            next = tabs.length - 1;
        }
        if (next !== null) {
            event.preventDefault();
            this.showTab(tabs[next].dataset.tab, true);
        }
    }

    /**
     * Counts a study tool use once per page and tool.
     *
     * @param {string} tool Tool name.
     * @returns {void}
     */
    countOnce(tool) {
        if (!this.counted.has(tool)) {
            this.counted.add(tool);
            this.toolbar.countUse('study');
        }
    }

    /**
     * Lists the key points of the page.
     *
     * @returns {void}
     */
    renderPoints() {
        this.points = takeaways(this.pageSentences(), 4).map((point) => this.pageSentences()[point.index]);
        const list = this.el.points;
        list.replaceChildren();
        this.el.pointsempty.hidden = this.points.length > 0;
        this.points.forEach((sentence, index) => {
            const item = make('li');
            const button = make('button', 'ra-point');
            button.type = 'button';
            button.dataset.point = String(index);
            button.append(make('span', 'ra-point-label', this.toolbar.format(this.strings.point, index + 1)));
            const text = make('span', 'ra-point-text', sentence.text);
            text.dir = 'auto';
            button.append(text);
            item.append(button);
            list.append(item);
        });
        if (this.points.length) {
            this.countOnce('points');
        }
    }

    /**
     * Scrolls to a sentence of the page and highlights it for a moment.
     *
     * @param {object} sentence Sentence.
     * @returns {void}
     */
    jumpToSentence(sentence) {
        if (!sentence) {
            return;
        }
        this.flash(rangeIn(sentence.paragraph, sentence.start, sentence.end));
    }

    /**
     * Scrolls to a heading and highlights it for a moment.
     *
     * @param {object} heading Heading from outline().
     * @returns {void}
     */
    jumpToHeading(heading) {
        if (!heading || !heading.element.isConnected) {
            return;
        }
        const range = document.createRange();
        range.selectNodeContents(heading.element);
        this.flash(range);
    }

    /**
     * Scrolls a range to the upper third of the screen and highlights it for a moment.
     *
     * @param {Range|null} range Range.
     * @returns {void}
     */
    flash(range) {
        if (!range) {
            return;
        }
        const rect = range.getBoundingClientRect();
        window.scrollTo({
            top: window.scrollY + rect.top - window.innerHeight * 0.3,
            behavior: this.toolbar.reducedMotion() ? 'auto' : 'smooth',
        });
        paint('readassist-jump', range);
        clearTimeout(this.flashTimer);
        this.flashTimer = setTimeout(() => paint('readassist-jump', null), JUMP_FLASH);
        if (window.innerWidth < 768) {
            this.close(false);
        }
    }

    /**
     * Lists the headings of the page.
     *
     * @returns {void}
     */
    renderOutline() {
        this.headings = outline(this.toolbar.root);
        const list = this.el.outline;
        list.replaceChildren();
        this.el.outlineempty.hidden = this.headings.length > 0;
        const top = Math.min(...this.headings.map((heading) => heading.level));
        this.headings.forEach((heading, index) => {
            const item = make('li', 'ra-level-' + Math.min(3, heading.level - top));
            const button = make('button', 'ra-outline-link', heading.text);
            button.type = 'button';
            button.dataset.heading = String(index);
            item.append(button);
            list.append(item);
        });
    }

    /**
     * Lists the flashcards of the course.
     *
     * @returns {Promise<void>}
     */
    async renderCards() {
        this.cards = await this.store.listCards(this.toolbar.policy.courseid);
        const list = this.el.cards;
        list.replaceChildren();
        this.el.cardsempty.hidden = this.cards.length > 0;
        this.el.anki.disabled = !this.cards.length;
        this.cards.forEach((card) => {
            const item = make('li', 'ra-card');
            const text = make('div', 'ra-card-text');
            text.append(make('strong', 'ra-card-word', card.headword || card.word));
            const detail = [card.pos, card.ipa].filter(Boolean).join(' · ');
            if (detail) {
                text.append(make('span', 'ra-card-detail', detail));
            }
            if (card.gloss) {
                text.append(make('span', 'ra-card-gloss', card.gloss));
            }
            if (card.context) {
                text.append(make('span', 'ra-card-context', card.context));
            }
            const remove = make('button', 'ra-btn ra-round');
            remove.type = 'button';
            remove.dataset.card = String(card.id);
            remove.setAttribute('aria-label', this.toolbar.format(this.strings.card_remove, card.headword || card.word));
            remove.title = remove.getAttribute('aria-label');
            remove.innerHTML = '<svg class="ra-icon ra-stroke" viewBox="0 0 24 24" aria-hidden="true" focusable="false">'
                + '<path d="M6 6l12 12M18 6 6 18"/></svg>';
            item.append(text, remove);
            list.append(item);
        });
    }

    /**
     * Returns the sentence around a selection, for the back of a flashcard.
     *
     * @param {Range} range Selection.
     * @param {string} word Selected word.
     * @returns {string}
     */
    contextOf(range, word) {
        let holder = range.startContainer;
        if (holder.nodeType !== Node.ELEMENT_NODE) {
            holder = holder.parentElement;
        }
        const block = holder ? holder.closest('p, li, dd, dt, td, th, blockquote, figcaption, h1, h2, h3, h4, h5, h6') : null;
        const text = (block || holder || document.body).textContent.replace(/\s+/g, ' ').trim();
        const lower = word.toLowerCase();
        const spans = splitSentences(text, this.toolbar.policy.lang);
        const found = spans.map((span) => text.slice(span.start, span.end).trim())
            .find((sentence) => sentence.toLowerCase().includes(lower));
        const sentence = found || text;
        return sentence.length > MAX_CONTEXT ? sentence.slice(0, MAX_CONTEXT - 1).trimEnd() + '…' : sentence;
    }

    /**
     * Saves a flashcard for a word, with its dictionary entry when there is one.
     *
     * @param {string} word Word.
     * @param {Range} range Where the word is.
     * @param {object|null} result Dictionary result, or null to look it up when the dictionary is on.
     * @returns {Promise<void>}
     */
    async addCard(word, range, result = null) {
        if (!this.allowed().cards) {
            return;
        }
        let entry = result;
        if (!entry && this.toolbar.features().dictionary) {
            entry = await this.toolbar.lookup(word, range).catch(() => null);
        }
        const first = entry && entry.found && entry.entries.length ? entry.entries[0] : null;
        const card = {
            courseid: this.toolbar.policy.courseid,
            word,
            headword: entry && entry.found ? entry.headword || word : word,
            pos: first ? first.pos || '' : '',
            ipa: first ? first.ipa || '' : '',
            gloss: first && first.senses.length ? first.senses[0].gloss : '',
            context: this.contextOf(range, word),
            created: Date.now(),
        };
        await this.store.saveCard(card);
        const count = (await this.store.listCards(card.courseid)).length;
        const message = this.toolbar.format(this.strings.card_saved, count);
        if (result) {
            // The button in the dictionary shows it as well.
            this.toolbar.announce(message);
        } else {
            addToast(message);
        }
        this.countOnce('cards');
        if (this.isOpen() && this.tab === 'cards') {
            await this.renderCards();
        }
    }

    /**
     * Deletes a flashcard.
     *
     * @param {number} id Card id.
     * @returns {Promise<void>}
     */
    async removeCard(id) {
        await this.store.deleteCard(id);
        await this.renderCards();
        const next = this.el.cards.querySelector('[data-card]') || this.el.studytitle;
        next.focus();
    }

    /**
     * Saves the flashcards of the course as an Anki deck.
     *
     * @returns {Promise<void>}
     */
    async exportAnki() {
        if (!this.allowed().cards) {
            return;
        }
        const cards = await this.store.listCards(this.toolbar.policy.courseid);
        if (!cards.length) {
            return;
        }
        const name = fileName(this.toolbar.config.coursename || this.toolbar.pageTitle(), 'csv');
        download(name, ankiCsv(cards, this.toolbar.config.coursename), 'text/csv;charset=utf-8');
        this.toolbar.announce(this.toolbar.format(this.strings.exported, name));
        this.countOnce('anki');
    }

    /**
     * Saves Cornell notes of the page: headings and flashcards as cues, key points as the summary.
     *
     * @returns {Promise<void>}
     */
    async exportCornell() {
        if (!this.allowed().cards) {
            return;
        }
        const header = document.querySelector('#page-header h1, .page-header-headings h1, #region-main h1, h1');
        const title = header ? header.textContent.replace(/\s+/g, ' ').trim() : document.title;
        const points = this.allowed().points
            ? takeaways(this.pageSentences(), 4).map((point) => this.pageSentences()[point.index]) : [];
        const markdown = cornellMarkdown({
            title,
            url: window.location.href,
            cards: await this.store.listCards(this.toolbar.policy.courseid),
            points,
            headings: outline(this.toolbar.root),
        }, {
            source: this.strings.cornell_source,
            date: this.strings.cornell_date,
            cues: this.strings.cornell_cues,
            notes: this.strings.cornell_notes,
            summary: this.strings.cornell_summary,
        });
        const name = fileName(title, 'md');
        download(name, markdown, 'text/markdown;charset=utf-8');
        this.toolbar.announce(this.toolbar.format(this.strings.exported, name));
        this.countOnce('cornell');
    }

    /**
     * Sets the reading display form to the saved display.
     *
     * @returns {void}
     */
    syncDisplayForm() {
        const form = this.el.displayform;
        const font = form.querySelector('input[name="font"][value="' + this.display.font + '"]');
        if (font) {
            font.checked = true;
        }
        const tint = form.querySelector('input[name="tint"][value="' + this.display.tint + '"]');
        if (tint) {
            tint.checked = true;
        }
        this.el.spacing.checked = this.display.spacing;
        this.el.bionic.checked = this.display.bionic;
        this.el.noise.checked = this.noise.playing;
    }

    /**
     * Applies a change made in the reading display form.
     *
     * @param {HTMLInputElement} input Changed input.
     * @returns {void}
     */
    onDisplayChange(input) {
        if (input.name === 'font' && (input.value === 'default' || FONTS[input.value])) {
            this.display.font = input.value;
            this.toolbar.save('font', input.value);
        } else if (input.name === 'tint' && TINTS.includes(input.value)) {
            this.display.tint = input.value;
            this.toolbar.save('tint', input.value);
        } else if (input === this.el.spacing) {
            this.display.spacing = input.checked;
            this.toolbar.save('spacing', input.checked ? 1 : 0);
        } else if (input === this.el.bionic) {
            this.display.bionic = input.checked;
            this.toolbar.save('bionic', input.checked ? 1 : 0);
            if (input.checked) {
                this.countOnce('bionic');
            }
        } else if (input === this.el.noise) {
            this.toggleNoise(input.checked);
            return;
        } else {
            return;
        }
        this.applyDisplay();
    }

    /**
     * Applies the font, spacing, tint and bionic reading allowed by the policy to the page.
     *
     * @returns {void}
     */
    applyDisplay() {
        const allowed = this.allowed();
        const on = allowed.display && !this.el.capsule.hidden;
        const display = on ? this.display : {font: 'default', spacing: false, tint: 'none'};
        const css = displayStyles(this.toolbar.rootSelector, display, this.toolbar.config.fontsurl);
        if (css !== this.css) {
            this.css = css;
            this.setPageStyles(css);
        }

        this.el.tint.hidden = display.tint === 'none';
        this.el.tint.dataset.tint = display.tint;

        const bionic = on && allowed.bionic && this.display.bionic;
        if (bionic !== this.bionicPainted) {
            this.bionicPainted = bionic;
            const ranges = bionic ? bionicRanges(collectSentences(this.toolbar.root, this.toolbar.policy.lang)) : [];
            paintAll('readassist-bionic', ranges);
        }
    }

    /**
     * Replaces the page style sheet of the reading display.
     *
     * @param {string} css Styles.
     * @returns {void}
     */
    setPageStyles(css) {
        if (!this.sheet) {
            if (!css) {
                return;
            }
            if (window.CSSStyleSheet && 'replaceSync' in CSSStyleSheet.prototype && 'adoptedStyleSheets' in document) {
                this.sheet = new CSSStyleSheet();
                document.adoptedStyleSheets = [...document.adoptedStyleSheets, this.sheet];
            } else {
                this.sheet = make('style');
                document.head.append(this.sheet);
            }
        }
        if (this.sheet instanceof HTMLStyleElement) {
            this.sheet.textContent = css;
        } else {
            this.sheet.replaceSync(css);
        }
    }

    /**
     * Starts or stops the focus sound.
     *
     * @param {boolean} on Whether to play.
     * @returns {Promise<void>}
     */
    async toggleNoise(on) {
        if (on && this.allowed().study) {
            try {
                await this.noise.play();
                this.countOnce('noise');
            } catch (e) {
                this.el.noise.checked = false;
            }
        } else {
            this.noise.stop();
        }
    }

    /**
     * Speed reads the page from the first sentence on screen.
     *
     * @returns {void}
     */
    speedReadPage() {
        const sentences = this.pageSentences();
        if (!sentences.length) {
            this.toolbar.announce(this.strings.nosentences);
            return;
        }
        this.openRsvp(sentences.slice(this.toolbar.firstVisible(sentences)));
    }

    /**
     * Speed reads the selected text.
     *
     * @param {Range} range Selection.
     * @returns {void}
     */
    speedReadSelection(range) {
        let root = range.commonAncestorContainer;
        if (root.nodeType !== Node.ELEMENT_NODE) {
            root = root.parentElement;
        }
        const sentences = collectSentences(root, this.toolbar.policy.lang, range);
        if (!sentences.length) {
            this.toolbar.announce(this.strings.nosentences);
            return;
        }
        this.openRsvp(sentences);
    }

    /**
     * Opens the speed reader with sentences and starts it.
     *
     * @param {Array} sentences Sentences.
     * @returns {void}
     */
    openRsvp(sentences) {
        if (!this.allowed().study) {
            return;
        }
        if (this.toolbar.reader.state === 'playing') {
            this.toolbar.reader.pause();
        }
        this.rsvp.words = rsvpWords(sentences);
        this.rsvp.index = 0;
        this.rsvp.focus = this.toolbar.shadow.activeElement || document.activeElement;
        this.el.selbar.hidden = true;
        this.el.rsvp.hidden = false;
        this.showWord();
        this.el.rsvpplay.focus();
        this.playRsvp();
        this.countOnce('rsvp');
    }

    /**
     * Closes the speed reader.
     *
     * @param {boolean} restore Whether to move the focus back to where it was.
     * @returns {void}
     */
    closeRsvp(restore = true) {
        if (this.el.rsvp.hidden) {
            return;
        }
        this.stopRsvp();
        this.el.rsvp.hidden = true;
        const focus = this.rsvp.focus;
        this.rsvp.focus = null;
        if (restore && focus instanceof HTMLElement && focus.isConnected && focus.getClientRects().length) {
            focus.focus();
        }
    }

    /**
     * Whether the speed reader is open.
     *
     * @returns {boolean}
     */
    rsvpOpen() {
        return !this.el.rsvp.hidden;
    }

    /**
     * Shows the current word with its focus letter, and the progress.
     *
     * @returns {void}
     */
    showWord() {
        const total = this.rsvp.words.length;
        const word = this.rsvp.words[Math.min(this.rsvp.index, total - 1)];
        const parts = splitAtOrp(word ? word.text : '');
        this.el.rsvpbefore.textContent = parts.before;
        this.el.rsvpfocus.textContent = parts.focus;
        this.el.rsvpafter.textContent = parts.after;
        const current = Math.min(this.rsvp.index + 1, total);
        this.el.rsvpbar.style.width = (total ? (current / total) * 100 : 0) + '%';
        this.el.rsvpstatus.textContent = this.toolbar.format(this.strings.rsvp_position, {current, total});
        this.el.rsvpwpmout.textContent = this.toolbar.format(this.strings.wpm, this.rsvp.wpm);
    }

    /**
     * Shows the next word after the time the current one needs.
     *
     * @returns {void}
     */
    playRsvp() {
        if (this.rsvp.index >= this.rsvp.words.length) {
            this.rsvp.index = 0;
            this.showWord();
        }
        this.el.rsvp.classList.add('ra-running');
        this.el.rsvpplay.setAttribute('aria-label', this.strings.pause);
        this.el.rsvpplay.title = this.strings.pause;
        const tick = () => {
            const word = this.rsvp.words[this.rsvp.index];
            this.rsvp.timer = setTimeout(() => {
                this.rsvp.index++;
                if (this.rsvp.index >= this.rsvp.words.length) {
                    this.stopRsvp();
                    this.toolbar.announce(this.strings.finished);
                    return;
                }
                this.showWord();
                tick();
            }, wordDelay(word.text, this.rsvp.wpm));
        };
        clearTimeout(this.rsvp.timer);
        tick();
    }

    /**
     * Pauses the speed reader.
     *
     * @returns {void}
     */
    stopRsvp() {
        clearTimeout(this.rsvp.timer);
        this.rsvp.timer = null;
        this.el.rsvp.classList.remove('ra-running');
        this.el.rsvpplay.setAttribute('aria-label', this.strings.rsvp_start);
        this.el.rsvpplay.title = this.strings.rsvp_start;
    }

    /**
     * Plays or pauses the speed reader.
     *
     * @returns {void}
     */
    toggleRsvp() {
        if (this.rsvp.timer) {
            this.stopRsvp();
        } else {
            this.playRsvp();
        }
    }

    /**
     * Moves the speed reader back or forward by some words.
     *
     * @param {number} delta Words to move.
     * @returns {void}
     */
    stepRsvp(delta) {
        this.rsvp.index = Math.max(0, Math.min(this.rsvp.words.length - 1, this.rsvp.index + delta));
        this.showWord();
        if (this.rsvp.timer) {
            this.playRsvp();
        }
    }

    /**
     * Changes the speed reader speed.
     *
     * @param {number} wpm Words per minute.
     * @returns {void}
     */
    setWpm(wpm) {
        if (!Number.isFinite(wpm)) {
            return;
        }
        this.rsvp.wpm = Math.max(WPM[0], Math.min(WPM[2], wpm));
        this.el.rsvpwpm.value = String(this.rsvp.wpm);
        this.toolbar.save('wpm', this.rsvp.wpm);
        this.showWord();
    }

    /**
     * Handles the keys of the speed reader: Space plays or pauses, arrows move and change the speed,
     * Escape closes, Tab stays inside the dialog.
     *
     * @param {KeyboardEvent} event Key event.
     * @returns {void}
     */
    onRsvpKey(event) {
        const target = event.composedPath()[0];
        const onrange = target === this.el.rsvpwpm;
        if (event.key === 'Escape') {
            event.preventDefault();
            event.stopPropagation();
            this.closeRsvp();
        } else if (event.key === ' ' && target.tagName !== 'BUTTON') {
            event.preventDefault();
            this.toggleRsvp();
        } else if (!onrange && (event.key === 'ArrowLeft' || event.key === 'ArrowRight')) {
            event.preventDefault();
            this.stepRsvp(event.key === 'ArrowLeft' ? -RSVP_BACK : RSVP_BACK);
        } else if (!onrange && (event.key === 'ArrowUp' || event.key === 'ArrowDown')) {
            event.preventDefault();
            this.setWpm(this.rsvp.wpm + (event.key === 'ArrowUp' ? 25 : -25));
        } else if (event.key === 'Tab') {
            const focusable = Array.from(this.el.rsvp.querySelectorAll('button, input')).filter((item) => !item.disabled);
            const first = focusable[0];
            const last = focusable[focusable.length - 1];
            const active = this.toolbar.shadow.activeElement;
            if (event.shiftKey && active === first) {
                event.preventDefault();
                last.focus();
            } else if (!event.shiftKey && active === last) {
                event.preventDefault();
                first.focus();
            }
        }
    }
}

