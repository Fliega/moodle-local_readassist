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
 * Speech engine of ReadAssist: finds the readable text of a page, splits it into sentences, picks the best voice,
 * normalises what is spoken and highlights it without changing the page.
 *
 * @module     local_readassist/tts_engine
 * @author     Fliega
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

/** @type {Set<string>} Elements whose text is never read. */
const SKIP_TAGS = new Set([
    'AUDIO', 'BUTTON', 'CANVAS', 'CODE', 'IFRAME', 'INPUT', 'KBD', 'MATH', 'NOSCRIPT', 'OBJECT', 'OPTION', 'PRE',
    'SAMP', 'SCRIPT', 'SELECT', 'STYLE', 'SVG', 'TEMPLATE', 'TEXTAREA', 'VIDEO',
]);

/** @type {string} Elements that are hidden from readers or excluded on purpose. */
const SKIP_SELECTOR = '[data-readassist-ignore], [aria-hidden="true"], [hidden], [contenteditable="true"], '
    + '.sr-only, .visually-hidden, .accesshide';

/** @type {Set<string>} Headings, used to name the section being read. */
const HEADINGS = new Set(['H1', 'H2', 'H3', 'H4', 'H5', 'H6']);

/** @type {RegExp} Abbreviations after which a sentence does not end. */
const NO_BREAK_AFTER = new RegExp(
    '(?:^|[\\s(])(?:\\p{Lu}|Mr|Mrs|Ms|Dr|Prof|Sr|Jr|St|Mt|vs|e\\.g|i\\.e|cf|ca|approx|No|Nr|Fig|Vol|pp?|'
    + 'z\\.\\s?B|bzw|d\\.\\s?h|u\\.\\s?a|vgl|Mme|Mlle|M)\\.$',
    'u'
);

/** @type {number} Longer sentences are split at commas so the highlight keeps up. */
const LONG_SENTENCE = 280;

/** @type {RegExp} Voices made as sound effects. */
const NOVELTY_VOICES = new RegExp(
    '\\b(Albert|Bad News|Bahh|Bells|Boing|Bubbles|Cellos|Deranged|Good News|Hysterical|Jester|Organ|Superstar|'
    + 'Trinoids|Whisper|Wobble|Zarvox)\\b',
    'i'
);

/** @type {Set<string>} Speech errors that only affect one sentence, which is then skipped. */
const SKIPPABLE_ERRORS = new Set(['invalid-argument', 'language-unavailable', 'text-too-long']);

/** @type {RegExp} Letters and digits, so punctuation-only segments are skipped. */
const HAS_WORDS = /[\p{L}\p{N}]/u;

/**
 * Converts a Moodle language code such as de_ch to a BCP 47 tag such as de-CH.
 *
 * @param {string} code Language code.
 * @returns {string}
 */
export const toBcp47 = (code) => {
    const parts = String(code || 'en').replace(/_/g, '-').split('-').filter(Boolean);
    return parts.map((part, index) => {
        if (index === 0) {
            return part.toLowerCase();
        }
        return part.length === 2 ? part.toUpperCase() : part.toLowerCase();
    }).join('-') || 'en';
};

/**
 * Returns the primary language of a tag, such as de for de-CH.
 *
 * @param {string} tag Language tag.
 * @returns {string}
 */
export const primaryLanguage = (tag) => toBcp47(tag).split('-')[0];

/**
 * Scores a voice for a language; higher is better, null when the voice does not speak it.
 *
 * Neural and premium voices come first, then Google voices, then the rest, and sound effect voices last.
 *
 * @param {SpeechSynthesisVoice} voice Voice offered by the browser.
 * @param {string} lang Wanted language tag.
 * @returns {number|null}
 */
export const scoreVoice = (voice, lang) => {
    const want = toBcp47(lang).toLowerCase();
    const have = toBcp47(voice.lang).toLowerCase();
    let score;
    if (have === want) {
        score = 30;
    } else if (have.split('-')[0] === want.split('-')[0]) {
        score = 20;
    } else {
        return null;
    }
    const name = voice.name || '';
    if (/natural|neural/i.test(name)) {
        score += 40;
    } else if (/premium/i.test(name)) {
        score += 35;
    } else if (/enhanced/i.test(name)) {
        score += 30;
    } else if (/google/i.test(name)) {
        score += 20;
    }
    if (voice.localService) {
        score += 10;
    }
    if (voice.default) {
        score += 3;
    }
    if (/espeak|compact/i.test(name)) {
        score -= 20;
    }
    if (NOVELTY_VOICES.test(name)) {
        score -= 60;
    }
    return score;
};

/**
 * Lists the voices for a language, best first.
 *
 * Voices that run online send the text to the browser maker, so they are only used when the site allows it.
 *
 * @param {SpeechSynthesisVoice[]} voices Voices offered by the browser.
 * @param {string} lang Wanted language tag.
 * @param {boolean} allowonline Whether voices that run online may be used.
 * @returns {SpeechSynthesisVoice[]}
 */
export const rankVoices = (voices, lang, allowonline) => voices
    .filter((voice) => allowonline || voice.localService)
    .map((voice) => ({voice, score: scoreVoice(voice, lang)}))
    .filter((item) => item.score !== null)
    .sort((a, b) => b.score - a.score || a.voice.name.localeCompare(b.voice.name))
    .map((item) => item.voice);

/**
 * Shortens a voice name for the toolbar, such as Aria (Natural) for Microsoft Aria Online (Natural) - English.
 *
 * @param {SpeechSynthesisVoice} voice Voice.
 * @returns {string}
 */
export const shortVoiceName = (voice) => voice.name
    .replace(/^(Microsoft|Google|Apple)\s+/i, '')
    .replace(/\s+-\s+.*$/, '')
    .replace(/\s+Online\s+/i, ' ')
    .trim();

/**
 * Escapes text for use in a regular expression.
 *
 * @param {string} text Text.
 * @returns {string}
 */
const escapeRegExp = (text) => text.replace(/[.*+?^${}()|[\]\\]/g, '\\$&');

/**
 * Compiles a pronunciation rule into a regular expression that matches whole words, ignoring case.
 *
 * @param {{term: string, isregex: boolean}} rule Rule.
 * @returns {RegExp|null} Null when the browser cannot run the pattern.
 */
export const compileRule = (rule) => {
    const body = rule.isregex ? rule.term : escapeRegExp(rule.term);
    try {
        return new RegExp('(?<![\\p{L}\\p{N}_])(?:' + body + ')(?![\\p{L}\\p{N}_])', 'giu');
    } catch (e) {
        try {
            return new RegExp('(?<![A-Za-z0-9_])(?:' + body + ')(?![A-Za-z0-9_])', 'gi');
        } catch (e2) {
            return null;
        }
    }
};

/**
 * Replaces matches in spoken text while remembering which part of the original text each spoken character reads.
 *
 * @param {{text: string, starts: number[], ends: number[]}} state Spoken text with its map to the original.
 * @param {RegExp} regex Global regular expression.
 * @param {string|function(RegExpMatchArray): string} replacement Replacement text, or a function returning it.
 * @returns {{text: string, starts: number[], ends: number[]}}
 */
const replaceMapped = (state, regex, replacement) => {
    let text = '';
    const starts = [];
    const ends = [];
    let last = 0;
    let changed = false;
    for (const match of state.text.matchAll(regex)) {
        if (match[0] === '') {
            continue;
        }
        const index = match.index;
        const value = typeof replacement === 'function' ? replacement(match) : replacement;
        text += state.text.slice(last, index);
        starts.push(...state.starts.slice(last, index));
        ends.push(...state.ends.slice(last, index));
        const from = state.starts[index];
        const to = state.ends[index + match[0].length - 1];
        text += value;
        for (let i = 0; i < value.length; i++) {
            starts.push(from);
            ends.push(to);
        }
        last = index + match[0].length;
        changed = true;
    }
    if (!changed) {
        return state;
    }
    text += state.text.slice(last);
    starts.push(...state.starts.slice(last));
    ends.push(...state.ends.slice(last));
    return {text, starts, ends};
};

/**
 * Abbreviations spoken in full in English. The first that matches wins.
 *
 * @type {Array<Array>}
 */
const ENGLISH_ABBREVIATIONS = [
    [/\bDr\.(?=\s+\p{Lu})/gu, 'Doctor'],
    [/(?<=\p{L}\s)Dr\./gu, 'Drive'],
    [/\bSt\.(?=\s+\p{Lu})/gu, 'Saint'],
    [/(?<=\p{L}\s)St\./gu, 'Street'],
    [/\bProf\.(?=\s)/gu, 'Professor'],
    [/\be\.\s?g\.(?=[\s,]|$)/giu, 'for example'],
    [/\bi\.\s?e\.(?=[\s,]|$)/giu, 'that is'],
    [/\betc\./giu, 'et cetera'],
    [/\bvs\.(?=\s)/giu, 'versus'],
    [/\bapprox\.(?=\s)/giu, 'approximately'],
    [/\bcf\.(?=\s)/giu, 'compare'],
    [/\bFig\.(?=\s*\d)/gu, 'Figure'],
    [/\bNo\.(?=\s*\d)/gu, 'Number'],
];

/**
 * Creates the text normaliser of a page.
 *
 * It removes citation marks such as [12], reads web addresses as a short phrase, applies the site and course
 * pronunciation rules and reads common English abbreviations in full, telling Dr. Smith (Doctor) from Oak Dr.
 * (Drive). The result keeps a map to the original text, so the spoken word can be highlighted.
 *
 * @param {Array<{term: string, replacement: string, isregex: boolean}>} rules Pronunciation rules, site rules first.
 * @param {string} linktext Phrase spoken instead of a web address.
 * @returns {function(string, string): {text: string, starts: number[], ends: number[]}} Takes text and language.
 */
export const createNormaliser = (rules, linktext) => {
    const compiled = (rules || [])
        .map((rule) => ({regex: compileRule(rule), replacement: String(rule.replacement)}))
        .filter((rule) => rule.regex !== null);

    return (text, lang) => {
        let state = {
            text,
            starts: Array.from({length: text.length}, (value, i) => i),
            ends: Array.from({length: text.length}, (value, i) => i + 1),
        };
        state = replaceMapped(state, /\s+/g, ' ');
        state = replaceMapped(state, /\s?\[\d+(?:\s*[-–,]\s*\d+)*\]/g, '');
        state = replaceMapped(state, /\b(?:https?:\/\/|www\.)[^\s<>"']*[^\s<>"'.,;:!?)\]]/gi, linktext);
        for (const rule of compiled) {
            state = replaceMapped(state, rule.regex, rule.replacement);
        }
        if (primaryLanguage(lang) === 'en') {
            for (const [regex, replacement] of ENGLISH_ABBREVIATIONS) {
                state = replaceMapped(state, regex, replacement);
            }
        }
        return state;
    };
};

/**
 * Whether a sentence is quoted speech, which is read with a slightly higher pitch.
 *
 * @param {string} text Sentence.
 * @returns {boolean}
 */
export const isQuoted = (text) => /^["“„«‘‚'»]/.test(text.trim());

/**
 * Whether an element hides its content from readers.
 *
 * @param {Element} element Element.
 * @returns {boolean}
 */
const isSkipped = (element) => {
    if (SKIP_TAGS.has(element.tagName.toUpperCase()) || element.matches(SKIP_SELECTOR)) {
        return true;
    }
    const style = window.getComputedStyle(element);
    return style.display === 'none' || style.visibility === 'hidden' || style.visibility === 'collapse';
};

/**
 * Returns the block element a text node belongs to.
 *
 * @param {Element} element Parent element of the text node.
 * @param {Element} root Element being read.
 * @param {WeakMap} cache Cache of earlier answers.
 * @returns {Element}
 */
const blockOf = (element, root, cache) => {
    let current = element;
    const visited = [];
    while (current && current !== root) {
        if (cache.has(current)) {
            const block = cache.get(current);
            visited.forEach((el) => cache.set(el, block));
            return block;
        }
        visited.push(current);
        const display = window.getComputedStyle(current).display;
        if (!/^(inline|contents|ruby)/.test(display)) {
            const block = current;
            visited.forEach((el) => cache.set(el, block));
            return block;
        }
        current = current.parentElement;
    }
    visited.forEach((el) => cache.set(el, root));
    return root;
};

/**
 * Returns the language of a block: its closest lang attribute below the html element, or the reading language.
 *
 * @param {Element} block Block element.
 * @param {string} fallback Reading language of the page.
 * @returns {string} BCP 47 tag.
 */
const languageOf = (block, fallback) => {
    const holder = block.closest('[lang]');
    if (holder && holder !== document.documentElement && holder.getAttribute('lang')) {
        return toBcp47(holder.getAttribute('lang'));
    }
    return toBcp47(fallback);
};

/**
 * Creates the sentence splitter of the browser for a language.
 *
 * Moodle has languages such as en_us_k12, and texts carry any lang attribute. Browsers refuse tags they cannot read, so
 * the primary language is tried next, and then the language of the browser.
 *
 * @param {string} lang Language tag.
 * @returns {Intl.Segmenter}
 */
const segmenterFor = (lang) => {
    for (const tag of [lang, primaryLanguage(lang)]) {
        try {
            return new Intl.Segmenter(tag, {granularity: 'sentence'});
        } catch (e) {
            // Not a language tag.
        }
    }
    return new Intl.Segmenter(undefined, {granularity: 'sentence'});
};

/**
 * Splits text into sentence spans, keeping abbreviations such as Dr. inside their sentence.
 *
 * @param {string} text Paragraph text.
 * @param {string} lang Language tag.
 * @returns {Array<{start: number, end: number}>}
 */
export const splitSentences = (text, lang) => {
    let spans = [];
    if (typeof Intl !== 'undefined' && Intl.Segmenter) {
        const segmenter = segmenterFor(lang);
        for (const part of segmenter.segment(text)) {
            spans.push({start: part.index, end: part.index + part.segment.length});
        }
    } else {
        const pattern = /[^.!?…。！？]+(?:[.!?…。！？]+["'”’»)\]]*|$)\s*/gu;
        for (const match of text.matchAll(pattern)) {
            spans.push({start: match.index, end: match.index + match[0].length});
        }
    }

    // Join segments split after an abbreviation or an initial.
    const joined = [];
    for (const span of spans) {
        const previous = joined[joined.length - 1];
        if (previous && NO_BREAK_AFTER.test(text.slice(previous.start, previous.end).trim())) {
            previous.end = span.end;
        } else {
            joined.push({...span});
        }
    }

    // Split very long sentences after commas and semicolons.
    spans = [];
    for (const span of joined) {
        let start = span.start;
        while (span.end - start > LONG_SENTENCE) {
            const chunk = text.slice(start + 80, start + LONG_SENTENCE);
            const cut = Math.max(chunk.lastIndexOf(', '), chunk.lastIndexOf('; '), chunk.lastIndexOf(': '));
            if (cut < 0) {
                break;
            }
            spans.push({start, end: start + 80 + cut + 2});
            start = start + 80 + cut + 2;
        }
        spans.push({start, end: span.end});
    }
    return spans;
};

/**
 * Turns an offset in a paragraph into a position in one of its text nodes.
 *
 * @param {Array<{node: Text, offset: number, start: number, end: number}>} pieces Text nodes of the paragraph.
 * @param {number} position Offset in the paragraph text.
 * @param {boolean} isend Whether the position ends a range.
 * @returns {{node: Text, offset: number}}
 */
const pointAt = (pieces, position, isend) => {
    for (const piece of pieces) {
        if (isend ? position <= piece.end : position < piece.end) {
            return {node: piece.node, offset: piece.offset + Math.max(0, position - piece.start)};
        }
    }
    const last = pieces[pieces.length - 1];
    return {node: last.node, offset: last.offset + (last.end - last.start)};
};

/**
 * Creates a DOM range over part of a paragraph.
 *
 * @param {object} paragraph Paragraph with its text pieces.
 * @param {number} start Start offset in the paragraph text.
 * @param {number} end End offset in the paragraph text.
 * @returns {Range|null}
 */
export const rangeIn = (paragraph, start, end) => {
    if (end <= start) {
        return null;
    }
    const from = pointAt(paragraph.pieces, start, false);
    const to = pointAt(paragraph.pieces, end, true);
    try {
        const range = document.createRange();
        range.setStart(from.node, from.offset);
        range.setEnd(to.node, to.offset);
        return range;
    } catch (e) {
        return null;
    }
};

/**
 * Collects the sentences to read inside an element, optionally only within a selection.
 *
 * Hidden elements, code, form controls and anything marked data-readassist-ignore are skipped, so filtered
 * translations and screen reader only text are not read twice. The page itself is not changed.
 *
 * @param {Element} root Element to read.
 * @param {string} lang Reading language of the page.
 * @param {Range|null} limit Selection to read, or null for everything.
 * @returns {Array<{text: string, start: number, end: number, lang: string, heading: string, paragraph: object}>}
 */
export const collectSentences = (root, lang, limit = null) => {
    const blocks = new WeakMap();
    const paragraphs = [];
    let current = null;
    let heading = '';

    const flush = () => {
        if (current && HAS_WORDS.test(current.text)) {
            paragraphs.push(current);
            if (HEADINGS.has(current.block.tagName)) {
                heading = current.text.replace(/\s+/g, ' ').trim();
            }
        }
        current = null;
    };

    const walker = document.createTreeWalker(root, NodeFilter.SHOW_ELEMENT + NodeFilter.SHOW_TEXT, {
        acceptNode: (node) => {
            if (node.nodeType === Node.ELEMENT_NODE) {
                return isSkipped(node) ? NodeFilter.FILTER_REJECT : NodeFilter.FILTER_ACCEPT;
            }
            if (limit && !limit.intersectsNode(node)) {
                return NodeFilter.FILTER_SKIP;
            }
            return node.data.length ? NodeFilter.FILTER_ACCEPT : NodeFilter.FILTER_SKIP;
        },
    });

    for (let node = walker.nextNode(); node; node = walker.nextNode()) {
        if (node.nodeType === Node.ELEMENT_NODE) {
            if (node.tagName === 'BR') {
                flush();
            }
            continue;
        }
        const block = blockOf(node.parentElement, root, blocks);
        if (!current || current.block !== block) {
            flush();
            current = {block, text: '', pieces: [], lang: languageOf(block, lang), heading};
        }
        let from = 0;
        let to = node.data.length;
        if (limit) {
            if (node === limit.startContainer) {
                from = limit.startOffset;
            }
            if (node === limit.endContainer) {
                to = limit.endOffset;
            }
        }
        if (to <= from) {
            continue;
        }
        const start = current.text.length;
        current.text += node.data.slice(from, to);
        current.pieces.push({node, offset: from, start, end: current.text.length});
    }
    flush();

    const sentences = [];
    for (const paragraph of paragraphs) {
        for (const span of splitSentences(paragraph.text, paragraph.lang)) {
            const raw = paragraph.text.slice(span.start, span.end);
            if (!HAS_WORDS.test(raw)) {
                continue;
            }
            const lead = raw.length - raw.trimStart().length;
            const text = raw.trim();
            sentences.push({
                text,
                start: span.start + lead,
                end: span.start + lead + text.length,
                lang: paragraph.lang,
                heading: paragraph.heading,
                paragraph,
            });
        }
    }
    return sentences;
};

/**
 * Highlights a range with the CSS Custom Highlight API. Browsers without it get no highlight.
 *
 * @param {string} name Highlight name, styled with ::highlight(name) in styles.css.
 * @param {Range|null} range Range to highlight, or null to clear it.
 * @returns {void}
 */
export const paint = (name, range) => {
    if (typeof CSS === 'undefined' || !CSS.highlights || typeof window.Highlight === 'undefined') {
        return;
    }
    if (range) {
        CSS.highlights.set(name, new window.Highlight(range));
    } else {
        CSS.highlights.delete(name);
    }
};

/**
 * Whether the browser can speak.
 *
 * @returns {boolean}
 */
export const canSpeak = () => typeof window.speechSynthesis !== 'undefined'
    && typeof window.SpeechSynthesisUtterance !== 'undefined';

/**
 * Reads sentences aloud one at a time.
 *
 * Pausing cancels speech and resuming starts the sentence again, because pause and resume of the Web Speech API
 * are unreliable on several platforms.
 */
export class Reader {
    /**
     * Creates a reader.
     *
     * @param {object} options Options.
     * @param {function(string, string): object} options.normalise Text normaliser.
     * @param {function(string): (SpeechSynthesisVoice|null)} options.voiceFor Picks the voice for a language.
     * @param {function(number, object): void} options.onsentence Called when a sentence starts.
     * @param {function(object, number, number): void} options.onword Called with a sentence and word offsets.
     * @param {function(string): void} options.onstate Called with playing, paused or stopped.
     * @param {function(string): void} options.onerror Called with the error when the device cannot speak.
     * @param {function(): void} [options.onfinish] Called after the last sentence was read to the end.
     */
    constructor(options) {
        this.options = options;
        this.sentences = [];
        this.index = 0;
        this.rate = 1;
        this.state = 'stopped';
        this.token = 0;
    }

    /**
     * Sets the sentences to read and stops.
     *
     * @param {Array} sentences Sentences from collectSentences().
     * @returns {void}
     */
    load(sentences) {
        this.stop();
        this.sentences = sentences;
        this.index = 0;
    }

    /**
     * Starts reading at a sentence.
     *
     * @param {number} index Sentence index.
     * @returns {void}
     */
    play(index = this.index) {
        if (!this.sentences.length) {
            return;
        }
        this.index = Math.max(0, Math.min(index, this.sentences.length - 1));
        this.setState('playing');
        this.speak();
    }

    /**
     * Pauses at the current sentence.
     *
     * @returns {void}
     */
    pause() {
        this.cancel();
        this.setState('paused');
    }

    /**
     * Stops and goes back to the start.
     *
     * @returns {void}
     */
    stop() {
        this.cancel();
        this.index = 0;
        this.setState('stopped');
    }

    /**
     * Moves by a number of sentences, keeping the current state.
     *
     * @param {number} step Sentences to move, negative to go back.
     * @returns {void}
     */
    move(step) {
        if (!this.sentences.length) {
            return;
        }
        const index = Math.max(0, Math.min(this.index + step, this.sentences.length - 1));
        if (this.state === 'playing') {
            this.cancel();
            this.play(index);
        } else {
            this.index = index;
            this.options.onsentence(index, this.sentences[index]);
        }
    }

    /**
     * Changes the speed, restarting the current sentence when playing.
     *
     * @param {number} rate Speech rate, 1 is normal.
     * @returns {void}
     */
    setRate(rate) {
        this.rate = rate;
        this.restart();
    }

    /**
     * Restarts the current sentence when playing, for example after the voice changed.
     *
     * @returns {void}
     */
    restart() {
        if (this.state === 'playing') {
            this.cancel();
            this.play(this.index);
        }
    }

    /**
     * Cancels speech and ignores events of the cancelled utterance.
     *
     * @returns {void}
     */
    cancel() {
        this.token++;
        if (canSpeak()) {
            window.speechSynthesis.cancel();
        }
    }

    /**
     * Records the state and reports it.
     *
     * @param {string} state playing, paused or stopped.
     * @returns {void}
     */
    setState(state) {
        this.state = state;
        this.options.onstate(state);
    }

    /**
     * Speaks the current sentence and moves on when it ends.
     *
     * @returns {void}
     */
    speak() {
        const token = ++this.token;
        const sentence = this.sentences[this.index];
        const spoken = this.options.normalise(sentence.text, sentence.lang);
        this.options.onsentence(this.index, sentence);
        if (!HAS_WORDS.test(spoken.text)) {
            this.advance(token);
            return;
        }

        const utterance = new SpeechSynthesisUtterance(spoken.text);
        utterance.lang = sentence.lang;
        const voice = this.options.voiceFor(sentence.lang);
        if (voice) {
            utterance.voice = voice;
        }
        utterance.rate = this.rate;
        utterance.pitch = isQuoted(sentence.text) ? 1.05 : 1;
        utterance.onboundary = (event) => {
            if (token !== this.token || (event.name && event.name !== 'word')) {
                return;
            }
            const from = event.charIndex;
            let length = event.charLength;
            if (!length) {
                const match = spoken.text.slice(from).match(/^[\p{L}\p{N}'’-]+/u);
                length = match ? match[0].length : 1;
            }
            const to = Math.min(from + length, spoken.text.length) - 1;
            if (from < spoken.starts.length && to >= from) {
                this.options.onword(sentence, spoken.starts[from], spoken.ends[to]);
            }
        };
        utterance.onend = () => this.advance(token);
        utterance.onerror = (event) => {
            if (token !== this.token || event.error === 'interrupted' || event.error === 'canceled') {
                return;
            }
            if (SKIPPABLE_ERRORS.has(event.error)) {
                this.advance(token);
                return;
            }
            // The device cannot speak at all: stop instead of running through the page in silence.
            this.token++;
            this.setState('paused');
            this.options.onerror(event.error);
        };
        window.speechSynthesis.speak(utterance);
    }

    /**
     * Goes on with the next sentence, or stops after the last one.
     *
     * @param {number} token Token of the utterance that ended.
     * @returns {void}
     */
    advance(token) {
        if (token !== this.token || this.state !== 'playing') {
            return;
        }
        if (this.index + 1 >= this.sentences.length) {
            this.index = 0;
            this.token++;
            this.setState('stopped');
            if (this.options.onfinish) {
                this.options.onfinish();
            }
            return;
        }
        this.index++;
        this.speak();
    }
}
