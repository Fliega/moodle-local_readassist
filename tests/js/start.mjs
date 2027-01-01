// This file is part of Moodle - https://moodle.org/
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
// along with Moodle.  If not, see <https://www.gnu.org/licenses/>.

/**
 * Starts the toolbar on a page, with a voice that says everything at once when the test asks for it.
 *
 * @module     local_readassist/tests
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

import assert from 'node:assert/strict';
import {readFileSync} from 'node:fs';
import {load, page, settle, template, texts} from './kit/moodle.mjs';
import * as dom from './kit/dom.mjs';

const php = (file) => readFileSync(new URL(`../../${file}`, import.meta.url), 'utf8');

/** The texts that the server hands over, as listed in the class of the toolbar. */
export const strings = Object.fromEntries([...(/JS_STRINGS = \[([^\]]+)\]/.exec(php('classes/output/toolbar.php'))[1]).matchAll(/'(\w+)'/g)]
    .map(([, name]) => {
        assert.ok(texts[`js_${name}`], `js_${name}`);
        return [name, texts[`js_${name}`]];
    }));
Object.assign(strings, {'mode-1': 'Inherit', mode0: 'No-Go', mode1: 'Exam-Safe', mode2: 'Full Study'});

const INLINE = ['a', 'abbr', 'b', 'button', 'cite', 'code', 'em', 'i', 'img', 'mark', 'q', 'small', 'span', 'strong', 'sub', 'sup', 'u'];

// Timers of the page that run for long do not keep the test alive.
for (const name of ['setTimeout', 'setInterval']) {
    const own = globalThis[name];
    globalThis[name] = (run, time = 0, ...all) => {
        const timer = own(run, time, ...all);
        if (time >= 1000) {
            timer.unref?.();
        }
        return timer;
    };
}

/** What the voice was asked to say. The test ends an utterance with end(). */
export const voice = {said: [], current: null, voices: []};

/** Ends the sentence that is being said. */
export const end = () => {
    const utterance = voice.current;
    voice.current = null;
    utterance?.onend?.({});
};

/** Gives the page of the kit what only this plugin needs: shadow roots, speech, sizes of text. */
export const prepare = (html, options) => {
    const document = page(html, options);
    dom.Element.prototype.attachShadow = function() {
        const root = document.createDocumentFragment();
        root.host = this;
        // So that the content counts as part of the page, without being found from outside.
        root.parentNode = this;
        root.elementsFromPoint = () => [];
        this.shadowRoot = root;
        return root;
    };
    window.HTMLStyleElement = globalThis.HTMLStyleElement = dom.Element;
    document.elementsFromPoint = () => [];
    document.getSelection = () => window.getSelection();
    const style = window.getComputedStyle;
    window.getComputedStyle = globalThis.getComputedStyle = (node) => ({...style(node),
        display: node.hidden || node.style.display === 'none' ? 'none' : INLINE.includes(node.localName) ? 'inline' : 'block'});
    document.createRange = () => ({setStart(node, offset) {
        Object.assign(this, {startContainer: node, startOffset: offset, commonAncestorContainer: node});
    }, setEnd(node, offset) {
        Object.assign(this, {endContainer: node, endOffset: offset});
    }, selectNodeContents(node) {
        Object.assign(this, {startContainer: node, startOffset: 0, commonAncestorContainer: node});
    }, cloneRange() {
        return this;
    }, intersectsNode: () => true, getBoundingClientRect: () => ({left: 10, right: 60, top: 200, bottom: 220, width: 50, height: 20})});
    Object.assign(voice, {said: [], current: null, voices: [{name: 'Anna', lang: 'en-GB', voiceURI: 'anna', localService: true, default: true}]});
    window.speechSynthesis = globalThis.speechSynthesis = Object.assign(new dom.EventTarget(), {
        speaking: false, getVoices: () => voice.voices,
        speak: (utterance) => {
            voice.said.push(utterance.text);
            voice.current = utterance;
        },
        cancel: () => {
            voice.current = null;
        },
    });
    window.SpeechSynthesisUtterance = globalThis.SpeechSynthesisUtterance = class {
        constructor(words) {
            this.text = words;
        }
    };
    return document;
};

/** Opens a page with the toolbar of a learner. Returns its parts by name. */
export const start = async(html, {policy = {}, features = {}, options, ...config} = {}) => {
    const settings = {
        policy: {enabled: true, mode: 2, contextid: 40, courseid: 7, lang: 'en', cascade: [], ...policy, features: {tts: true, spotlight: true, readingaids: true,
            study: true, dictionary: true, tldr: true, bionic: true, exports: true, shortcuts: true, ...features}},
        rules: [], loggedin: true, onlinevoices: false, target: null, userkey: 'abc', coursename: 'BIO1', fontsurl: 'https://moodle.test/fonts', reader: null, strings, ...config,
    };
    const document = prepare('', options);
    // Parsed without the page, so that nothing is observed twice.
    document.body.innerHTML = `<div id="page"><div id="region-main">${html}</div></div>` + template('toolbar', {
        id: 'ra', config: JSON.stringify(settings), canmanage: settings.target !== null,
        modes: [-1, 0, 1, 2].map((value) => ({value, label: strings[`mode${value}`], id: `ra-mode-${value + 1}`})),
        locks: ['dictionary', 'tldr', 'bionic', 'exports'].map((name) => ({name, label: name})),
        tints: ['none', 'cream'].map((name) => ({name, label: name})),
    });
    (await load('app')).init('#ra');
    await settle();
    const root = document.getElementById('ra').shadowRoot;
    return Object.fromEntries([...root.querySelectorAll('[data-ra]')].map((element) => [element.dataset.ra, element]));
};

/** Selects a word of the page. */
export const select = (node, word) => {
    const range = document.createRange();
    const from = node.data.indexOf(word);
    range.setStart(node, from);
    range.setEnd(node, from + word.length);
    window.getSelection = () => ({rangeCount: 1, isCollapsed: false, anchorNode: node, toString: () => word, getRangeAt: () => range});
};
