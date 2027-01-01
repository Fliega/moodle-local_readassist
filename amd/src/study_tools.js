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
 * Study tools of ReadAssist that run in the browser only: key takeaways, outline, bionic reading, speed reading,
 * focus sound, the device store for flashcards and looked-up words, and the Anki and Cornell exports.
 *
 * Nothing here talks to the server. Text, flashcards and notes stay on the device of the student.
 *
 * @module     local_readassist/study_tools
 * @author     Fliega
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

import {rangeIn} from 'local_readassist/tts_engine';

/** @type {number} Silent reading speed used for the reading time, in words per minute. */
export const READ_WPM = 220;

/** @type {number} Speaking speed at rate 1, in words per minute. */
export const LISTEN_WPM = 175;

/** @type {number} Shortest sentence that can be a key takeaway, in characters. */
const MIN_POINT = 45;

/** @type {number} Longest sentence that can be a key takeaway, in characters. */
const MAX_POINT = 280;

/** @type {number} Fewest sentences a page needs before key takeaways make sense. */
const MIN_SENTENCES = 6;

/** @type {number} Most words painted by bionic reading, to keep long pages fast. */
const MAX_BIONIC_WORDS = 20000;

/** @type {number} Days a looked-up word stays in the device store. */
const LOOKUP_DAYS = 30;

/** @type {number} Days a word the dictionary does not know stays in the device store. */
const MISS_DAYS = 1;

/** @type {number} Version of the device store layout. */
const STORE_VERSION = 1;

/** @type {RegExp} A word: letters and marks, with inner apostrophes and hyphens. */
const WORD = /[\p{L}\p{M}]+(?:['’-][\p{L}\p{M}]+)*/gu;

/**
 * Common words that say little about a text, per language. Words of one or two letters are always left out.
 *
 * @type {object<string, Set<string>>}
 */
const STOPWORDS = {
    en: 'about above after again against all also although among and any are because been before being below between '
        + 'both but can cannot could did does doing down during each either even ever every few for from further had has '
        + 'have having her here hers herself him himself his how however into its itself just least less many may might '
        + 'more most much must not now off once only other our ours out over own same she should since some such than '
        + 'that the their theirs them themselves then there these they this those through thus too under until upon very '
        + 'was were what when where whether which while who whom whose why will with within without would yet you your '
        + 'yours one two use used using also often called',
    de: 'aber alle allem allen aller alles als also auch auf aus bei beim bin bis bist das dass dem den denn der des '
        + 'dessen die dies diese diesem diesen dieser dieses doch dort durch ein eine einem einen einer eines etwa euch '
        + 'für gegen hat hatte hier ihm ihn ihr ihre ihrem ihren ihrer im ins ist jede jedem jeden jeder jedes jetzt kann '
        + 'kein keine können man mehr mit muss nach nicht noch nun nur oder ohne sehr seid sein seine seinem seinen '
        + 'seiner sich sie sind so soll sondern über um und uns unter vom von vor war waren was weil welche welchem '
        + 'welchen welcher wenn werden wie wieder wir wird wurde wurden zum zur zwischen',
    fr: 'aux avec ces cet cette comme dans des donc elle elles entre est été être eux leur leurs lui mais même mes moi '
        + 'nos notre nous par pas peu peut plus pour qu que quel quelle quels qui sans ses son sont sous sur tes toi ton '
        + 'tous tout toute toutes très une vos votre vous ainsi alors aussi autre autres avoir bien car chez dont encore',
    es: 'algo algunos ante antes como con contra cual cuando del desde donde durante ella ellas ellos entre era eran '
        + 'esa esas ese eso esos esta estas este esto estos fue fueron hay las los más mis muy nos nosotros otra otras '
        + 'otro otros para pero poco por porque que quien sea ser sin sobre son sus también tanto todo todos una uno '
        + 'unos usted ustedes cada así',
    it: 'alla alle anche come con contro dal dalla dei del della delle dello due fra gli hanno lei loro nei nel nella '
        + 'nelle non per più poi quale quando quella quelle quelli quello questa queste questi questo sono sua sue sui '
        + 'suo sul sulla tra tutti tutto una uno anche ancora essere',
    nl: 'aan als ben bij dan dat deze die dit doen door een eens geen heb hebben heeft het hier hij hoe hun iets ik '
        + 'kan kon maar meer met mij naar niet nog ook over omdat onder ons ook tot uit van veel voor want waren was '
        + 'wat wel werd wie wij wordt worden zal zich zijn zo zou',
    pt: 'aos aquela aquele as com como contra das dela dele deles depois dos ela elas ele eles entre era essa esse '
        + 'esta este isso isto mais mas muito nas nem nos num numa outra outro para pela pelo por porque quando que '
        + 'quem sem ser seu sua são também tem todo todos uma umas uns',
};

/** @type {Map<string, Set<string>>} Stopword sets, built on first use. */
const stopwordSets = new Map();

/**
 * Returns the stopwords of a language, or the English ones for languages without a list.
 *
 * @param {string} lang Language tag.
 * @returns {Set<string>}
 */
const stopwordsFor = (lang) => {
    const code = String(lang || 'en').toLowerCase().split(/[-_]/)[0];
    const key = STOPWORDS[code] ? code : 'en';
    if (!stopwordSets.has(key)) {
        stopwordSets.set(key, new Set(STOPWORDS[key].split(' ')));
    }
    return stopwordSets.get(key);
};

/**
 * Splits text into lower-case words.
 *
 * @param {string} text Text.
 * @returns {string[]}
 */
export const words = (text) => Array.from(String(text).matchAll(WORD), (match) => match[0].toLowerCase());

/**
 * Returns the words of a sentence that carry meaning.
 *
 * @param {string} text Sentence.
 * @param {string} lang Language tag.
 * @returns {string[]}
 */
const terms = (text, lang) => {
    const stop = stopwordsFor(lang);
    return words(text).filter((word) => word.length > 2 && !stop.has(word) && !/^\d+$/.test(word));
};

/**
 * Estimates how long a page takes to read and to listen to.
 *
 * @param {Array<{text: string}>} sentences Sentences from collectSentences().
 * @param {number} rate Speech rate.
 * @returns {{words: number, read: number, listen: number}} Word count and whole minutes, at least 1.
 */
export const estimateTimes = (sentences, rate = 1) => {
    const count = sentences.reduce((total, sentence) => total + words(sentence.text).length, 0);
    return {
        words: count,
        read: Math.max(1, Math.round(count / READ_WPM)),
        listen: Math.max(1, Math.round(count / (LISTEN_WPM * (rate || 1)))),
    };
};

/**
 * Picks the sentences that carry the most information, with TF-IDF over the paragraphs of the page.
 *
 * Each paragraph is a document. A sentence scores the sum of the TF-IDF weights of its meaningful words, divided by
 * the square root of its word count so long sentences do not win on length alone. Headings, very short and very
 * long sentences are left out. The best sentences come back in page order, so they read as a summary.
 *
 * @param {Array<{text: string, lang: string, paragraph: object}>} sentences Sentences from collectSentences().
 * @param {number} count Number of takeaways.
 * @returns {Array<{text: string, index: number, score: number}>} Empty when the page is too short.
 */
export const takeaways = (sentences, count = 4) => {
    if (sentences.length < MIN_SENTENCES) {
        return [];
    }
    const paragraphs = new Map();
    const sentenceTerms = sentences.map((sentence) => {
        const list = terms(sentence.text, sentence.lang);
        if (!paragraphs.has(sentence.paragraph)) {
            paragraphs.set(sentence.paragraph, new Set());
        }
        list.forEach((term) => paragraphs.get(sentence.paragraph).add(term));
        return list;
    });

    const documents = paragraphs.size;
    const frequency = new Map();
    paragraphs.forEach((set) => set.forEach((term) => frequency.set(term, (frequency.get(term) || 0) + 1)));
    const pageCounts = new Map();
    sentenceTerms.forEach((list) => list.forEach((term) => pageCounts.set(term, (pageCounts.get(term) || 0) + 1)));

    const scored = [];
    sentences.forEach((sentence, index) => {
        const length = sentence.text.length;
        const block = sentence.paragraph && sentence.paragraph.block;
        if (length < MIN_POINT || length > MAX_POINT || (block && /^H[1-6]$/.test(block.tagName))) {
            return;
        }
        const list = sentenceTerms[index];
        if (list.length < 3) {
            return;
        }
        let score = 0;
        new Set(list).forEach((term) => {
            const idf = Math.log((1 + documents) / (1 + frequency.get(term))) + 1;
            const tf = 1 + Math.log(pageCounts.get(term));
            score += tf * idf;
        });
        score /= Math.sqrt(words(sentence.text).length);
        scored.push({text: sentence.text, index, score});
    });

    return scored
        .sort((a, b) => b.score - a.score)
        .slice(0, count)
        .sort((a, b) => a.index - b.index);
};

/**
 * Lists the headings of the content, for the outline.
 *
 * @param {Element} root Content element.
 * @returns {Array<{level: number, text: string, element: Element}>}
 */
export const outline = (root) => Array.from(root.querySelectorAll('h1, h2, h3, h4'))
    .filter((heading) => !heading.closest('[data-readassist-ignore], [aria-hidden="true"], .sr-only, .visually-hidden')
        && heading.getClientRects().length > 0)
    .map((heading) => ({
        level: parseInt(heading.tagName.slice(1), 10),
        text: heading.textContent.replace(/\s+/g, ' ').trim(),
        element: heading,
    }))
    .filter((heading) => heading.text !== '')
    .slice(0, 60);

/**
 * Returns how many letters of a word bionic reading makes stronger.
 *
 * @param {number} length Word length.
 * @returns {number}
 */
export const bionicLength = (length) => {
    if (length <= 3) {
        return 1;
    }
    if (length <= 6) {
        return Math.ceil(length / 2);
    }
    return Math.round(length * 0.4);
};

/**
 * Returns the ranges bionic reading paints: the first letters of every word in the paragraphs of the sentences.
 *
 * @param {Array<{paragraph: object}>} sentences Sentences from collectSentences().
 * @returns {Range[]}
 */
export const bionicRanges = (sentences) => {
    const ranges = [];
    const seen = new Set();
    for (const sentence of sentences) {
        const paragraph = sentence.paragraph;
        if (seen.has(paragraph)) {
            continue;
        }
        seen.add(paragraph);
        for (const match of paragraph.text.matchAll(WORD)) {
            const range = rangeIn(paragraph, match.index, match.index + bionicLength(match[0].length));
            if (range) {
                ranges.push(range);
            }
            if (ranges.length >= MAX_BIONIC_WORDS) {
                return ranges;
            }
        }
    }
    return ranges;
};

/**
 * Paints many ranges with the CSS Custom Highlight API, or clears them.
 *
 * @param {string} name Highlight name.
 * @param {Range[]} ranges Ranges; none clears the highlight.
 * @param {number} priority Highlight priority; spoken text uses the default 0.
 * @returns {boolean} Whether the browser can paint highlights.
 */
export const paintAll = (name, ranges, priority = -1) => {
    if (!canHighlight()) {
        return false;
    }
    if (ranges.length) {
        const highlight = new window.Highlight(...ranges);
        highlight.priority = priority;
        CSS.highlights.set(name, highlight);
    } else {
        CSS.highlights.delete(name);
    }
    return true;
};

/**
 * Whether the browser supports the CSS Custom Highlight API.
 *
 * @returns {boolean}
 */
export const canHighlight = () => typeof CSS !== 'undefined' && !!CSS.highlights && typeof window.Highlight !== 'undefined';

/**
 * Returns the letter the eye should fix on in a word, its optimal recognition point.
 *
 * @param {string} word Word.
 * @returns {number} Index of the letter.
 */
export const orpIndex = (word) => {
    const length = Array.from(word.replace(/[^\p{L}\p{N}]+$/u, '')).length;
    if (length <= 1) {
        return 0;
    }
    if (length <= 5) {
        return 1;
    }
    if (length <= 9) {
        return 2;
    }
    if (length <= 13) {
        return 3;
    }
    return 4;
};

/**
 * Splits a word around its optimal recognition point.
 *
 * @param {string} word Word.
 * @returns {{before: string, focus: string, after: string}}
 */
export const splitAtOrp = (word) => {
    const letters = Array.from(word);
    const lead = letters.findIndex((letter) => /[\p{L}\p{N}]/u.test(letter));
    const index = Math.min(letters.length - 1, Math.max(0, lead) + orpIndex(letters.slice(Math.max(0, lead)).join('')));
    return {
        before: letters.slice(0, index).join(''),
        focus: letters[index] || '',
        after: letters.slice(index + 1).join(''),
    };
};

/**
 * Turns sentences into the words shown one by one by the speed reader.
 *
 * @param {Array<{text: string}>} sentences Sentences.
 * @returns {Array<{text: string, sentence: number}>}
 */
export const rsvpWords = (sentences) => {
    const list = [];
    sentences.forEach((sentence, index) => {
        sentence.text.split(/\s+/).filter(Boolean).forEach((text) => list.push({text, sentence: index}));
    });
    return list;
};

/**
 * Returns how long a word stays on screen in the speed reader.
 *
 * Words that end a sentence or a clause and long words stay longer, so the text keeps its rhythm.
 *
 * @param {string} word Word.
 * @param {number} wpm Words per minute.
 * @returns {number} Milliseconds.
 */
export const wordDelay = (word, wpm) => {
    let delay = 60000 / wpm;
    if (/[.!?…。！？]["'”’»)\]]*$/u.test(word)) {
        delay *= 2;
    } else if (/[,;:–—]["'”’»)\]]*$/u.test(word)) {
        delay *= 1.5;
    }
    if (Array.from(word).length > 8) {
        delay *= 1.3;
    }
    return Math.round(delay);
};

/**
 * Brown noise made in the browser with the Web Audio API, for concentration. No sound file is downloaded.
 */
export class FocusNoise {
    /**
     * Creates the player; audio starts on the first play.
     */
    constructor() {
        this.context = null;
        this.gain = null;
        this.source = null;
        this.wanted = false;
        this.volume = 0.3;
    }

    /**
     * Whether the browser can play the sound.
     *
     * @returns {boolean}
     */
    static supported() {
        return typeof (window.AudioContext || window.webkitAudioContext) === 'function';
    }

    /**
     * Whether the sound is playing.
     *
     * @returns {boolean}
     */
    get playing() {
        return this.source !== null;
    }

    /**
     * Makes eight seconds of brown noise that loops without a click.
     *
     * Brown noise is white noise integrated over time. The drift between the first and last sample is removed, so
     * the end meets the start.
     *
     * @param {BaseAudioContext} context Audio context.
     * @returns {AudioBuffer}
     */
    static buffer(context) {
        const length = context.sampleRate * 8;
        const buffer = context.createBuffer(2, length, context.sampleRate);
        for (let channel = 0; channel < 2; channel++) {
            const data = buffer.getChannelData(channel);
            let last = 0;
            for (let i = 0; i < length; i++) {
                last = (last + 0.02 * (Math.random() * 2 - 1)) / 1.02;
                data[i] = last * 3.5;
            }
            const drift = data[length - 1] - data[0];
            let peak = 0;
            for (let i = 0; i < length; i++) {
                data[i] -= drift * (i / (length - 1));
                peak = Math.max(peak, Math.abs(data[i]));
            }
            if (peak > 0.95) {
                for (let i = 0; i < length; i++) {
                    data[i] *= 0.95 / peak;
                }
            }
        }
        return buffer;
    }

    /**
     * Starts the sound with a short fade in.
     *
     * @returns {Promise<void>}
     */
    async play() {
        this.wanted = true;
        if (this.playing || !FocusNoise.supported()) {
            return;
        }
        if (!this.context) {
            const Context = window.AudioContext || window.webkitAudioContext;
            this.context = new Context();
            this.gain = this.context.createGain();
            this.gain.connect(this.context.destination);
            this.noise = FocusNoise.buffer(this.context);
        }
        if (this.context.state === 'suspended') {
            await this.context.resume();
            // Switched off, or on once more, while the browser started the audio.
            if (!this.wanted || this.playing) {
                return;
            }
        }
        const now = this.context.currentTime;
        this.gain.gain.cancelScheduledValues(now);
        this.gain.gain.setValueAtTime(0, now);
        this.gain.gain.linearRampToValueAtTime(this.volume, now + 0.8);
        this.source = this.context.createBufferSource();
        this.source.buffer = this.noise;
        this.source.loop = true;
        this.source.connect(this.gain);
        this.source.start();
    }

    /**
     * Stops the sound with a short fade out.
     *
     * @returns {void}
     */
    stop() {
        this.wanted = false;
        if (!this.playing) {
            return;
        }
        const source = this.source;
        const now = this.context.currentTime;
        this.source = null;
        this.gain.gain.cancelScheduledValues(now);
        this.gain.gain.setValueAtTime(this.gain.gain.value, now);
        this.gain.gain.linearRampToValueAtTime(0, now + 0.4);
        source.stop(now + 0.45);
    }

    /**
     * Changes the volume.
     *
     * @param {number} volume From 0 to 1.
     * @returns {void}
     */
    setVolume(volume) {
        this.volume = Math.min(1, Math.max(0, volume));
        if (this.playing) {
            this.gain.gain.setTargetAtTime(this.volume, this.context.currentTime, 0.1);
        }
    }
}

/**
 * Wraps an IndexedDB request in a promise.
 *
 * @param {IDBRequest} request Request.
 * @returns {Promise<*>}
 */
const done = (request) => new Promise((resolve, reject) => {
    request.onsuccess = () => resolve(request.result);
    request.onerror = () => reject(request.error);
});

/**
 * Store on the device for looked-up words and flashcards, in IndexedDB.
 *
 * Every user gets a database of their own, named with a key that does not reveal who they are, so people sharing a
 * computer do not see each other's cards. Where IndexedDB is blocked, the store lasts for the page only.
 */
export class DeviceStore {
    /**
     * Creates the store.
     *
     * @param {string} userkey Key of the user, from the server.
     */
    constructor(userkey) {
        this.name = 'local_readassist_' + String(userkey || 'guest').replace(/[^a-z0-9]/gi, '');
        this.db = null;
        this.opening = null;
        this.memory = {lookups: new Map(), cards: new Map(), next: 1};
    }

    /**
     * Opens the database once.
     *
     * @returns {Promise<IDBDatabase|null>} Null where IndexedDB cannot be used.
     */
    open() {
        if (!this.opening) {
            this.opening = new Promise((resolve) => {
                let request;
                try {
                    request = window.indexedDB.open(this.name, STORE_VERSION);
                } catch (e) {
                    resolve(null);
                    return;
                }
                request.onupgradeneeded = () => {
                    const db = request.result;
                    if (!db.objectStoreNames.contains('lookups')) {
                        db.createObjectStore('lookups', {keyPath: 'key'});
                    }
                    if (!db.objectStoreNames.contains('cards')) {
                        const cards = db.createObjectStore('cards', {keyPath: 'id', autoIncrement: true});
                        cards.createIndex('course', 'courseid');
                    }
                };
                request.onsuccess = () => {
                    this.db = request.result;
                    this.db.onversionchange = () => this.db.close();
                    resolve(this.db);
                };
                request.onerror = () => resolve(null);
                request.onblocked = () => resolve(null);
            });
        }
        return this.opening;
    }

    /**
     * Runs one request against an object store.
     *
     * @param {string} store Object store.
     * @param {string} mode readonly or readwrite.
     * @param {function(IDBObjectStore): IDBRequest} action Builds the request.
     * @returns {Promise<*>} Undefined where IndexedDB cannot be used.
     */
    async request(store, mode, action) {
        const db = await this.open();
        if (!db) {
            return undefined;
        }
        try {
            return await done(action(db.transaction(store, mode).objectStore(store)));
        } catch (e) {
            return undefined;
        }
    }

    /**
     * Returns a looked-up word that has not expired yet.
     *
     * @param {string} key Language and word.
     * @returns {Promise<object|null>} Lookup result.
     */
    async getLookup(key) {
        const db = await this.open();
        const row = db ? await this.request('lookups', 'readonly', (store) => store.get(key)) : this.memory.lookups.get(key);
        if (!row || row.expires < Date.now()) {
            return null;
        }
        return row.result;
    }

    /**
     * Keeps a looked-up word: a month when found, a day when not, so new dictionary packs are picked up.
     *
     * @param {string} key Language and word.
     * @param {object} result Lookup result.
     * @returns {Promise<void>}
     */
    async putLookup(key, result) {
        const days = result && result.found ? LOOKUP_DAYS : MISS_DAYS;
        const row = {key, result, expires: Date.now() + days * 86400000};
        const db = await this.open();
        if (db) {
            await this.request('lookups', 'readwrite', (store) => store.put(row));
        } else {
            this.memory.lookups.set(key, row);
        }
    }

    /**
     * Lists the flashcards of a course, oldest first.
     *
     * @param {number} courseid Course id.
     * @returns {Promise<object[]>}
     */
    async listCards(courseid) {
        const db = await this.open();
        let cards;
        if (db) {
            cards = await this.request('cards', 'readonly', (store) => store.index('course').getAll(courseid)) || [];
        } else {
            cards = Array.from(this.memory.cards.values()).filter((card) => card.courseid === courseid);
        }
        return cards.sort((a, b) => a.created - b.created);
    }

    /**
     * Adds a flashcard, or updates the card of the same course with the same word.
     *
     * @param {object} card Card without id.
     * @returns {Promise<object>} Card with id.
     */
    async saveCard(card) {
        const existing = (await this.listCards(card.courseid))
            .find((other) => other.word.toLowerCase() === card.word.toLowerCase());
        const row = Object.assign({}, existing || {}, card, existing ? {id: existing.id, created: existing.created} : {});
        const db = await this.open();
        if (db) {
            row.id = await this.request('cards', 'readwrite', (store) => store.put(row));
        } else {
            row.id = row.id || this.memory.next++;
            this.memory.cards.set(row.id, row);
        }
        return row;
    }

    /**
     * Deletes a flashcard.
     *
     * @param {number} id Card id.
     * @returns {Promise<void>}
     */
    async deleteCard(id) {
        const db = await this.open();
        if (db) {
            await this.request('cards', 'readwrite', (store) => store.delete(id));
        } else {
            this.memory.cards.delete(id);
        }
    }
}

/**
 * Makes a spreadsheet cell safe: quotes it and stops spreadsheet programs from running it as a formula.
 *
 * @param {string} value Cell text.
 * @returns {string}
 */
export const csvCell = (value) => {
    let text = String(value === null || value === undefined ? '' : value).replace(/\r\n?/g, '\n');
    if (/^[=+\-@\t\r]/.test(text)) {
        text = "'" + text;
    }
    return '"' + text.replace(/"/g, '""') + '"';
};

/**
 * Builds an Anki deck as CSV: front, back, context and tags, in UTF-8 with a byte order mark.
 *
 * @param {object[]} cards Flashcards.
 * @param {string} tag Tag for every card, such as the course short name.
 * @returns {string}
 */
export const ankiCsv = (cards, tag) => {
    const safetag = String(tag || '').trim().replace(/\s+/g, '_');
    const rows = ['#separator:Comma', '#html:false', '#columns:Front,Back,Context,Tags', '#tags column:4'];
    cards.forEach((card) => {
        const back = [card.pos, card.ipa, card.gloss].filter(Boolean).join(' · ') || card.context;
        rows.push([card.headword || card.word, back, card.context, safetag].map(csvCell).join(','));
    });
    return '\ufeff' + rows.join('\r\n') + '\r\n';
};

/**
 * Escapes text for a Markdown table cell or line.
 *
 * @param {string} text Text.
 * @returns {string}
 */
const mdText = (text) => String(text || '').replace(/\s+/g, ' ').replace(/([\\`*_[\]|<>#])/g, '\\$1').trim();

/**
 * Builds Cornell notes in Markdown: cues and notes side by side, then the summary.
 *
 * @param {object} notes Notes.
 * @param {string} notes.title Page title.
 * @param {string} notes.url Page address.
 * @param {object[]} notes.cards Flashcards: their words are the cues.
 * @param {Array<{text: string}>} notes.points Key takeaways, for the summary.
 * @param {Array<{level: number, text: string}>} notes.headings Outline of the page.
 * @param {object} strings Headings of the sections.
 * @returns {string}
 */
export const cornellMarkdown = (notes, strings) => {
    const lines = ['# ' + mdText(notes.title), '', '_' + mdText(strings.source) + ': <' + notes.url + '>_  ',
        '_' + mdText(strings.date) + ': ' + new Date().toISOString().slice(0, 10) + '_', ''];
    lines.push('| ' + mdText(strings.cues) + ' | ' + mdText(strings.notes) + ' |', '| --- | --- |');
    notes.headings.forEach((heading) => {
        lines.push('| **' + mdText(heading.text) + '** |  |');
    });
    notes.cards.forEach((card) => {
        const detail = [card.pos, card.ipa, card.gloss].filter(Boolean).map(mdText).join(' · ');
        const context = card.context ? '_' + mdText(card.context) + '_' : '';
        lines.push('| ' + mdText(card.headword || card.word) + ' | ' + [detail, context].filter(Boolean).join('<br>') + ' |');
    });
    if (!notes.headings.length && !notes.cards.length) {
        lines.push('|  |  |');
    }
    lines.push('', '## ' + mdText(strings.summary), '');
    if (notes.points.length) {
        notes.points.forEach((point) => lines.push('- ' + mdText(point.text)));
    } else {
        lines.push('- ');
    }
    return lines.join('\n') + '\n';
};

/**
 * Turns a title into a file name.
 *
 * @param {string} title Title.
 * @param {string} extension Extension without the dot.
 * @returns {string}
 */
export const fileName = (title, extension) => {
    const base = String(title || 'readassist').normalize('NFKD').replace(/[\u0300-\u036f]/g, '')
        .replace(/[^\w-]+/g, '-').replace(/^-+|-+$/g, '').slice(0, 60).toLowerCase();
    return (base || 'readassist') + '.' + extension;
};

/**
 * Saves text as a file on the device. The file is made in the browser and never sent anywhere.
 *
 * @param {string} name File name.
 * @param {string} text Content.
 * @param {string} type MIME type.
 * @returns {void}
 */
export const download = (name, text, type) => {
    const url = URL.createObjectURL(new Blob([text], {type}));
    const link = document.createElement('a');
    link.href = url;
    link.download = name;
    link.style.display = 'none';
    document.body.append(link);
    link.click();
    link.remove();
    setTimeout(() => URL.revokeObjectURL(url), 1000);
};

/** @type {object<string, string>} Font families offered, with the bundled files they use. */
export const FONTS = {
    atkinson: 'atkinson-hyperlegible',
    opendyslexic: 'opendyslexic',
};

/**
 * Builds the page styles of the reading display: font and text spacing for the content area only.
 *
 * The bundled fonts are always declared, so the font choices in the drawer show in their own font; browsers only
 * download a font once something uses it. Icons, code, formulas and the toolbar itself keep their own fonts.
 *
 * @param {string} selector Selector of the content area.
 * @param {object} display Display settings.
 * @param {string} display.font default, atkinson or opendyslexic.
 * @param {boolean} display.spacing Whether to widen line, letter and word spacing (WCAG 1.4.12).
 * @param {string} fontsurl Address of the bundled fonts.
 * @returns {string}
 */
export const displayStyles = (selector, display, fontsurl) => {
    const scope = selector + ', ' + selector + ' :not(i, .icon, .fa, [class*="fa-"], code, pre, kbd, samp, '
        + 'mjx-container, mjx-container *, .MathJax, .MathJax *, .katex, .katex *, [data-readassist-ignore])';
    let css = '';
    Object.keys(FONTS).forEach((font) => {
        [400, 700].forEach((weight) => {
            css += '@font-face { font-family: "readassist-' + font + '"; font-style: normal; font-weight: ' + weight + '; '
                + 'font-display: swap; src: url("' + fontsurl + '/' + FONTS[font] + '-' + weight + '.woff2") format("woff2"); }\n';
        });
    });
    if (FONTS[display.font]) {
        css += scope + ' { font-family: "readassist-' + display.font + '", system-ui, sans-serif !important; }\n';
    }
    if (display.spacing) {
        css += scope + ' { line-height: 1.8 !important; letter-spacing: .12em !important; word-spacing: .16em !important; }\n';
        css += selector + ' p { margin-block-end: 2em !important; }\n';
    }
    return css;
};
