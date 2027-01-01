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
 * The toolbar as a learner and a teacher use it, with a server that works, refuses, hangs or has ended the session.
 *
 * @module     local_readassist/tests
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

import {beforeEach, mock, test} from 'node:test';
import assert from 'node:assert/strict';
import {key, refusal, seen, send, server, settle} from './kit/moodle.mjs';
import {end, select, start, strings, voice} from './start.mjs';

const CELL = '<h2>Cells</h2><p>The cell is small. It has a wall.</p>';
const entry = (word, gloss = `Meaning of ${word}`) => ({found: true, query: word, lang: 'en', headword: word, baseforms: [],
    entries: [{word, pos: 'noun', ipa: '', syllables: [], senses: [{gloss, example: ''}], synonyms: []}]});
const words = () => document.querySelector('p').firstChild;
/** Selects a word and looks it up as a double click does. */
const lookup = async(word) => {
    select(words(), word);
    send(words().parentElement, 'dblclick');
    await settle();
};

beforeEach(() => mock.timers.reset());

test('a learner opens the toolbar, listens to the page, pauses and goes on', async() => {
    const el = await start(CELL);
    assert.equal(el.capsule.hidden, true);
    el.launcher.click();
    assert.deepEqual([el.capsule.hidden, el.launcher.hidden, el.shield], [false, true, undefined]);
    el.play.click();
    end();
    assert.deepEqual(voice.said, ['Cells', 'The cell is small.']);
    assert.equal(el.subtitle.textContent, 'Sentence 2 of 3');
    el.play.click();
    assert.equal(el.play.getAttribute('aria-label'), strings.play);
    el.play.click();
    assert.equal(voice.said.at(-1), 'The cell is small.');
    end();
    end();
    assert.equal(el.subtitle.textContent, strings.ready);
});

test('a page without text says so in the toolbar, not only to screen readers', async() => {
    const el = await start('<p><img src="x.png" alt=""></p>');
    el.launcher.click();
    el.play.click();
    assert.equal(el.subtitle.textContent, strings.nosentences);
    assert.deepEqual(voice.said, []);
});

test('a page in the language en_us_k12 can be read and studied', async() => {
    const el = await start(CELL, {policy: {lang: 'en_us_k12'}});
    el.launcher.click();
    el.play.click();
    assert.deepEqual(voice.said, ['Cells']);
    el.studybtn.click();
    assert.equal(el.study.hidden, false);
});

test('a voice is missing for one part: the rest is read and the message is no HTML', async() => {
    const el = await start('<p>The cell is small.</p><p lang="qq-<img src=x onerror=alert(1)>">Lorem ipsum.</p>');
    el.launcher.click();
    el.play.click();
    await settle();
    assert.deepEqual(voice.said, ['The cell is small.']);
    assert.equal(seen.toasts.length, 1);
    assert.ok(!seen.toasts[0].message.includes('<'), seen.toasts[0].message);
});

test('a double click on a word opens its entry, and the text of the dictionary is no HTML', async() => {
    const el = await start(CELL);
    server.answers({lookup_word: ({word}) => entry(word, '<img src=x onerror=alert(1)> A & B, p<0.05')});
    await lookup('cell');
    assert.equal(el.poptitle.textContent, 'cell');
    assert.equal(el.popbody.querySelector('li').textContent, '<img src=x onerror=alert(1)> A & B, p<0.05');
    assert.equal(el.popbody.querySelector('img'), null);
    assert.deepEqual(server.requests[0].args, {contextid: 40, word: 'cell', lang: ''});
    // Once per word: the second time it comes from the device.
    key(document.body, 'Escape');
    assert.equal(el.popover.hidden, true);
    await lookup('cell');
    assert.equal(server.named('lookup_word').length, 1);
});

test('a slow answer for one word never fills the card of the next', async() => {
    const el = await start(CELL);
    let answer;
    server.answers({lookup_word: ({word}) => (word === 'cell' ? new Promise((resolve) => {
        answer = resolve;
    }) : entry(word))});
    await lookup('cell');
    await lookup('wall');
    assert.match(el.popbody.textContent, /Meaning of wall/);
    answer(entry('cell'));
    await settle();
    assert.equal(el.poptitle.textContent, 'wall');
    assert.match(el.popbody.textContent, /Meaning of wall/);
});

test('a slow refusal does not replace the entry of the next word', async() => {
    const el = await start(CELL);
    let refuse;
    server.answers({lookup_word: ({word}) => (word === 'cell' ? new Promise((resolve, reject) => {
        refuse = () => reject(refusal('dictionaryoff', 'The dictionary is off.'));
    }) : entry(word))});
    await lookup('cell');
    await lookup('wall');
    refuse();
    await settle();
    assert.match(el.popbody.textContent, /Meaning of wall/);
});

for (const [state, message] of Object.entries({refused: strings.dict_error, down: strings.dict_error, garbage: strings.dict_error, loggedout: /session/})) {
    test(`a lookup says what happened when the server is ${state}, and the page stays`, async() => {
        const el = await start(CELL);
        server.state = state;
        await lookup('cell');
        assert.match(el.popbody.textContent, message instanceof RegExp ? message : new RegExp(message.slice(0, 30)));
        assert.deepEqual([seen.signin, seen.went], [[], []]);
        // The failure is not kept.
        server.state = 'ok';
        server.answers({lookup_word: ({word}) => entry(word)});
        await lookup('cell');
        assert.match(el.popbody.textContent, /Meaning of cell/);
    });
}

test('a server that never answers is given up after a minute', async() => {
    const el = await start(CELL);
    server.state = 'hanging';
    mock.timers.enable({apis: ['setTimeout']});
    await lookup('cell');
    assert.equal(el.popbody.textContent, strings.dict_loading);
    mock.timers.tick(60000);
    await settle();
    assert.equal(el.popbody.textContent, strings.dict_error);
});

test('a card from the selection bar is confirmed for everybody, and a double click removes one card only', async() => {
    const el = await start(CELL);
    server.answers({lookup_word: ({word}) => entry(word)});
    for (const word of ['cell', 'small', 'wall']) {
        const node = [...document.querySelectorAll('p')].at(0).firstChild;
        select(node, word);
        mock.timers.enable({apis: ['setTimeout']});
        document.dispatchEvent(new Event('selectionchange'));
        mock.timers.tick(300);
        mock.timers.reset();
        assert.deepEqual([el.selbar.hidden, el.addcard.hidden], [false, false], word);
        el.addcard.click();
        await settle();
    }
    assert.equal(seen.toasts.length, 3);
    assert.match(seen.toasts[2].message, /\(3 in this course\)/);
    el.launcher.click();
    el.studybtn.click();
    el.tabs.querySelector('[data-tab="cards"]').click();
    await settle();
    assert.equal(el.cards.querySelectorAll('.ra-card').length, 3);
    send(el.cards.querySelector('[data-card]'), 'click', {detail: 1});
    await settle();
    send(el.cards.querySelector('[data-card]'), 'click', {detail: 2});
    await settle();
    assert.equal(el.cards.querySelectorAll('.ra-card').length, 2);
});

const TARGET = {contextid: 40, contextlevel: 70, name: 'Exam <b>notes</b>', mode: -1, locks: {dictionary: false, tldr: true, bionic: false, exports: false}, ceiling: 2, sitemode: 2};
const teacher = async() => {
    const el = await start(CELL, {target: structuredClone(TARGET), policy: {cascade: [{contextid: 9, name: 'A & B', mode: 2}]}});
    el.launcher.click();
    el.shield.click();
    return el;
};
const saved = {policy: JSON.stringify({enabled: true, mode: 1, features: {tts: true, spotlight: true, readingaids: true}, cascade: [], courseid: 7})};
const mode = (el, value) => {
    const field = el.policyform.querySelector(`input[name="mode"][value="${value}"]`);
    field.checked = true;
    send(field, 'change');
};

test('a teacher makes the page Exam-Safe, and only the reading display stays', async() => {
    const el = await teacher();
    assert.equal(el.targetname.textContent, TARGET.name);
    assert.deepEqual(el.cascade.children.map((one) => one.textContent), ['Site: Full Study', 'A & B: Full Study', 'Exam <b>notes</b>: Inherit']);
    server.answers({save_policy: saved});
    mode(el, 1);
    send(el.policyform, 'submit');
    // A second press while the first one is on its way.
    assert.equal(el.save.disabled, true);
    await settle();
    assert.deepEqual(server.requests.map(({args}) => args), [{contextid: 40, mode: 1, locks: TARGET.locks}]);
    assert.match(el.effective.textContent, /Exam-Safe/);
    assert.deepEqual([el.save.disabled, el.policyerror.hidden], [false, true]);
    // The reading display stays.
    assert.deepEqual(el.tabs.querySelectorAll('[data-tab]').filter((tab) => !tab.hidden).map((tab) => tab.dataset.tab), ['display']);
});

for (const state of ['refused', 'down', 'garbage', 'loggedout']) {
    test(`a policy that was not saved is said where the teacher looks: ${state}`, async() => {
        const el = await teacher();
        server.state = state;
        mode(el, 1);
        send(el.policyform, 'submit');
        await settle();
        assert.equal(el.policyerror.hidden, false);
        assert.match(el.policyerror.textContent, /^The policy was not saved\./);
        assert.doesNotMatch(el.policyerror.textContent, /HTTP|fetch|JSON/);
        assert.deepEqual([el.drawer.hidden, el.save.disabled, seen.signin.length], [false, false, 0]);
        server.state = 'ok';
        server.answers({save_policy: saved});
        send(el.policyform, 'submit');
        await settle();
        assert.equal(el.policyerror.hidden, true);
    });
}

test('a level above that is stricter closes the modes it does not allow', async() => {
    const el = await start(CELL, {target: {...TARGET, ceiling: 1}});
    el.launcher.click();
    el.shield.click();
    assert.deepEqual(el.policyform.querySelectorAll('input[name="mode"]').map((one) => [one.value, one.disabled]),
        [['-1', false], ['0', false], ['1', false], ['2', true]]);
    assert.equal(el.ceiling.hidden, false);
});

test('the preview shows the page without the tools of the teacher and leads back', async() => {
    const el = await teacher();
    el.preview.checked = true;
    send(el.preview, 'change');
    assert.deepEqual([el.shield.hidden, el.drawer.hidden, el.previewbar.hidden], [true, true, false]);
    el.previewexit.click();
    assert.deepEqual([el.shield.hidden, el.previewbar.hidden], [false, true]);
});

test('keys: Alt+K opens, Alt+R reads, never while somebody types and not in the exam browser', async() => {
    let el = await start(CELL + '<input id="answer">');
    const field = document.getElementById('answer');
    key(field, 'r', {code: 'KeyR', altKey: true});
    assert.deepEqual([voice.said, el.capsule.hidden], [[], true]);
    key(document.body, 'k', {code: 'KeyK', altKey: true});
    assert.equal(el.capsule.hidden, false);
    key(document.body, 'r', {code: 'KeyR', altKey: true});
    assert.equal(voice.said.length, 1);
    el = await start(CELL, {features: {shortcuts: false}});
    key(document.body, 'r', {code: 'KeyR', altKey: true});
    assert.deepEqual([voice.said, el.capsule.hidden], [[], true]);
});

test('uses are counted in one request, without any text, and a lost one disturbs nobody', async() => {
    const el = await start(CELL);
    server.answers({record_usage: {}});
    el.launcher.click();
    el.play.click();
    el.play.click();
    document.visibilityState = 'hidden';
    send(document, 'visibilitychange');
    await settle();
    assert.deepEqual(server.requests.map(({args}) => args), [{contextid: 40, feature: 'tts', count: 1}]);
    server.state = 'down';
    el.play.click();
    send(document, 'visibilitychange');
    await settle();
    assert.equal(seen.exceptions.length, 0);
});

const BOOK = {type: 'book', chapterid: 1, next: 'https://moodle.test/next', nextid: 2, nexttitle: 'A & <b>B</b>'};
const finish = async() => {
    const el = await start('<p>The cell is small.</p>', {reader: BOOK});
    el.launcher.click();
    mock.timers.enable({apis: ['setInterval', 'setTimeout']});
    el.play.click();
    end();
    return el;
};

test('the next chapter opens after five seconds', async() => {
    const el = await finish();
    assert.match(el.subtitle.textContent, /A & <b>B<\/b>/);
    mock.timers.tick(4000);
    assert.deepEqual(seen.went, []);
    mock.timers.tick(1000);
    assert.deepEqual(seen.went, [BOOK.next]);
});

for (const [what, act] of Object.entries({'Stay here': (el) => el.booknext.click(), 'closing the toolbar': (el) => el.collapse.click(), 'reading again': (el) => el.play.click()})) {
    test(`${what} keeps the learner on the chapter`, async() => {
        const el = await finish();
        act(el);
        mock.timers.tick(20000);
        assert.deepEqual([seen.went, el.booknext.hidden], [[], true]);
    });
}

test('the Listen button reads its own question and stops it again', async() => {
    const question = (number, words) => `<div class="que" id="q${number}"><div class="info"><h3 class="no">Question <span class="qno">${number}</span></h3></div>
        <div class="formulation"><p>${words}</p><input type="radio"><label>Yes</label></div></div>`;
    await start(question(1, 'Cells live.') + question(2, 'Viruses live.'), {reader: {type: 'quiz'}});
    const [first, second] = document.querySelectorAll('.local-readassist-quiz');
    second.click();
    end();
    assert.deepEqual(voice.said, ['Question 2', 'Viruses live.']);
    assert.deepEqual([first, second].map((one) => one.getAttribute('aria-pressed')), ['false', 'true']);
    second.click();
    assert.equal(second.getAttribute('aria-pressed'), 'false');
    first.click();
    assert.equal(voice.said.at(-1), 'Question 1');
});
