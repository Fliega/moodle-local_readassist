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
 * Readers for particular pages: quiz questions one at a time, and Book chapters that lead on to the next chapter.
 *
 * @module     local_readassist/page_readers
 * @author     Fliega
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

import {collectSentences} from 'local_readassist/tts_engine';

/** @type {string} Session key that asks the next Book chapter to go on reading. */
const CONTINUE_KEY = 'local_readassist_continue';

/** @type {number} Seconds before the next chapter opens. */
const COUNTDOWN = 5;

/** @type {number} Milliseconds within which the next chapter goes on reading. */
const CONTINUE_WINDOW = 120000;

/** @type {number} Milliseconds to wait for speech to start on the next chapter. */
const START_CHECK = 1500;

/**
 * A page without its own reader.
 */
class PageReader {
    /**
     * Creates the reader.
     *
     * @param {object} toolbar Reading toolbar.
     * @param {object} config Reader settings from the server.
     */
    constructor(toolbar, config) {
        this.toolbar = toolbar;
        this.config = config || {};
    }

    /**
     * Adds what the page needs.
     *
     * @returns {void}
     */
    start() {
        return;
    }

    /**
     * Called when reading reached the end.
     *
     * @param {string} scope What was read: page, selection or a quiz question.
     * @returns {void}
     */
    finished(scope) { // eslint-disable-line no-unused-vars
        return;
    }

    /**
     * Called when speech starts, pauses or stops.
     *
     * @param {string} state playing, paused or stopped.
     * @returns {void}
     */
    stateChanged(state) { // eslint-disable-line no-unused-vars
        return;
    }

    /**
     * Stops whatever the reader is about to do.
     *
     * @returns {void}
     */
    cancel() {
        return;
    }
}

/**
 * Quiz attempt and review pages: a Listen button on each question reads its number, text and answer options.
 *
 * The button is the only thing added to the question, next to its number; the question itself is never changed.
 */
class QuizReader extends PageReader {
    /**
     * Adds a Listen button to each question.
     *
     * @returns {void}
     */
    start() {
        this.buttons = [];
        if (!this.toolbar.features().tts || !this.toolbar.policy.enabled) {
            return;
        }
        this.toolbar.root.querySelectorAll('.que').forEach((question, index) => this.addButton(question, index));
    }

    /**
     * Adds the Listen button of a question.
     *
     * @param {HTMLElement} question Question element.
     * @param {number} index Position on the page.
     * @returns {void}
     */
    addButton(question, index) {
        const info = question.querySelector('.info');
        const formulation = question.querySelector('.formulation');
        if (!info || !formulation || info.querySelector('.local-readassist-quiz')) {
            return;
        }
        const number = question.querySelector('.info .qno');
        const button = document.createElement('button');
        button.type = 'button';
        button.className = 'btn btn-sm btn-outline-secondary mt-2 local-readassist-quiz';
        button.dataset.readassistIgnore = 'true';
        button.dataset.scope = 'quiz-' + (question.id || index);
        button.setAttribute('aria-pressed', 'false');
        button.dataset.number = number ? number.textContent.trim() : String(index + 1);
        this.label(button, false);
        button.addEventListener('click', () => this.toggle(question, button));
        info.append(button);
        this.buttons.push(button);
    }

    /**
     * Sets the text of a Listen button.
     *
     * @param {HTMLButtonElement} button Button.
     * @param {boolean} playing Whether its question is being read.
     * @returns {void}
     */
    label(button, playing) {
        const strings = this.toolbar.strings;
        button.textContent = this.toolbar.format(playing ? strings.quiz_stop : strings.quiz_listen, button.dataset.number);
        button.setAttribute('aria-pressed', playing ? 'true' : 'false');
    }

    /**
     * Reads a question, or pauses and resumes it.
     *
     * @param {HTMLElement} question Question element.
     * @param {HTMLButtonElement} button Its Listen button.
     * @returns {void}
     */
    toggle(question, button) {
        const toolbar = this.toolbar;
        const scope = button.dataset.scope;
        if (toolbar.scope === scope && toolbar.reader.state === 'playing') {
            toolbar.reader.pause();
            return;
        }
        if (toolbar.scope === scope && toolbar.reader.state === 'paused') {
            toolbar.reader.play();
            return;
        }
        const lang = toolbar.policy.lang;
        const heading = question.querySelector('.info .no');
        const sentences = [
            ...(heading ? collectSentences(heading, lang) : []),
            ...collectSentences(question.querySelector('.formulation'), lang),
        ];
        toolbar.readSentences(sentences, scope);
    }

    /**
     * Shows which question is being read.
     *
     * @param {string} state playing, paused or stopped.
     * @returns {void}
     */
    stateChanged(state) {
        const scope = this.toolbar.scope;
        this.buttons.forEach((button) => this.label(button, state === 'playing' && button.dataset.scope === scope));
    }
}

/**
 * Book chapters: reading the chapter only, and opening the next chapter when the reading ends.
 *
 * Browsers only let a page speak after the user touched it, so the next chapter tries to go on reading and, when the
 * browser does not allow it, asks for one press of play.
 */
class BookReader extends PageReader {
    /**
     * Goes on reading when the previous chapter opened this one.
     *
     * @returns {void}
     */
    start() {
        this.timer = null;
        const toolbar = this.toolbar;
        const button = toolbar.el.booknext;
        if (button) {
            button.addEventListener('click', () => this.cancel());
        }
        let pending = null;
        try {
            pending = JSON.parse(window.sessionStorage.getItem(CONTINUE_KEY) || 'null');
            window.sessionStorage.removeItem(CONTINUE_KEY);
        } catch (e) {
            pending = null;
        }
        if (!pending || pending.chapterid !== this.config.chapterid || Date.now() - pending.time > CONTINUE_WINDOW
                || !toolbar.features().tts || !toolbar.policy.enabled) {
            return;
        }
        if (toolbar.el.capsule.hidden) {
            toolbar.openCapsule(false);
        }
        toolbar.togglePlay();
        setTimeout(() => {
            if (toolbar.scope === 'page' && toolbar.reader.state !== 'stopped' && !window.speechSynthesis.speaking) {
                toolbar.reader.stop();
                toolbar.el.subtitle.textContent = toolbar.strings.book_continue;
                toolbar.announce(toolbar.strings.book_continue);
                toolbar.el.play.focus();
            }
        }, START_CHECK);
    }

    /**
     * Counts down to the next chapter after the chapter was read to the end.
     *
     * @param {string} scope What was read.
     * @returns {void}
     */
    finished(scope) {
        const toolbar = this.toolbar;
        if (scope !== 'page' || !this.config.next || !toolbar.features().tts || !toolbar.el.booknext) {
            return;
        }
        let remaining = COUNTDOWN;
        const show = () => {
            toolbar.el.subtitle.textContent = toolbar.format(toolbar.strings.book_next, {
                seconds: remaining,
                title: this.config.nexttitle,
            });
        };
        toolbar.el.booknext.textContent = toolbar.strings.book_stay;
        toolbar.el.booknext.hidden = false;
        show();
        toolbar.announce(toolbar.el.subtitle.textContent);
        this.timer = setInterval(() => {
            remaining--;
            if (remaining > 0) {
                show();
                return;
            }
            this.cancel(false);
            try {
                window.sessionStorage.setItem(CONTINUE_KEY, JSON.stringify({chapterid: this.config.nextid, time: Date.now()}));
            } catch (e) {
                // Without session storage the next chapter opens without reading on.
            }
            window.location.assign(this.config.next);
        }, 1000);
    }

    /**
     * A new reading cancels the countdown.
     *
     * @param {string} state playing, paused or stopped.
     * @returns {void}
     */
    stateChanged(state) {
        if (state === 'playing') {
            this.cancel(false);
        }
    }

    /**
     * Stops the countdown and stays on this chapter.
     *
     * @param {boolean} render Whether to show the toolbar state again.
     * @returns {void}
     */
    cancel(render = true) {
        if (!this.timer) {
            return;
        }
        clearInterval(this.timer);
        this.timer = null;
        this.toolbar.el.booknext.hidden = true;
        if (render) {
            this.toolbar.render();
            this.toolbar.el.play.focus();
        }
    }
}

/**
 * Returns the reader of the page.
 *
 * @param {object} toolbar Reading toolbar.
 * @param {object|null} config Reader settings from the server, with type quiz or book.
 * @returns {PageReader}
 */
export const createPageReader = (toolbar, config) => {
    const type = config && config.type;
    if (type === 'quiz') {
        return new QuizReader(toolbar, config);
    }
    if (type === 'book') {
        return new BookReader(toolbar, config);
    }
    return new PageReader(toolbar, config);
};
