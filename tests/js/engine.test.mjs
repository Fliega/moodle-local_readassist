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
 * Speech and study tools: sentences, voices, reading in order, exports and the store on the device.
 *
 * @module     local_readassist/tests
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

import {test} from 'node:test';
import assert from 'node:assert/strict';
import {load, modules} from './kit/moodle.mjs';
import {end, prepare, voice} from './start.mjs';

const engine = async(html = '') => {
    prepare(html);
    return load('tts_engine');
};
const read = (tools, root = document.body, lang = 'en') => tools.collectSentences(root, lang).map(({text, lang: tag}) => `${tag}: ${text}`);

test('every module can be loaded', async() => {
    prepare('');
    for (const name of modules()) {
        assert.ok(Object.keys(await load(name)).length, name);
    }
});

test('a page in a language that is no valid tag for the browser is read as well', async() => {
    const tools = await engine('<p>The cell is small. It has a wall.</p><p lang="x">Another text. It goes on.</p>');
    for (const lang of ['en_us_k12', 'es_mx_kids', 'de_ch', 'c', '']) {
        assert.equal(tools.collectSentences(document.body, lang).length, 4, lang);
    }
});

test('titles and numbers do not end a sentence, and hidden text, code and fields are left out', async() => {
    const tools = await engine('<h2>Cells</h2><p>Dr. Ada <b>Lovelace</b> wrote it. See Fig. 3 for more!</p><p hidden>Secret.</p><pre>let a = 1;</pre>'
        + '<label>Name <input value="x"></label><p lang="fr">Bonjour à tous.</p><p>***</p>');
    const all = read(tools);
    assert.ok(all.includes('en: Dr. Ada Lovelace wrote it.'), all.join('|'));
    assert.ok(all.includes('fr: Bonjour à tous.'));
    assert.ok(!all.some((one) => /Secret|let a|\*/.test(one)));
});

test('a rule of the course changes how a term is said, and the marked word stays the one on the page', async() => {
    const tools = await engine();
    const say = tools.createNormaliser([{term: 'C++', replacement: 'C plus plus', isregex: 0}, {term: 'p<0.05', replacement: 'p below five percent', isregex: 0},
        {term: '(', replacement: 'broken', isregex: 1}], 'link');
    const {text, starts, ends} = say('Use C++ if p<0.05, see https://moodle.org/x.', 'en');
    assert.equal(text, 'Use C plus plus if p below five percent, see link.');
    assert.equal(starts.length, text.length);
    assert.deepEqual([starts[4], ends[10]], [4, 7]);
});

test('only voices of the device are used unless the site allows others', async() => {
    const tools = await engine();
    const voices = [{name: 'Google UK English', lang: 'en-GB', localService: false}, {name: 'Daniel', lang: 'en_GB', localService: true}, {name: 'Anna', lang: 'de-DE', localService: true}];
    assert.deepEqual(tools.rankVoices(voices, 'en_gb', false).map((one) => one.name), ['Daniel']);
    assert.equal(tools.rankVoices(voices, 'en_gb', true).length, 2);
    assert.deepEqual(tools.rankVoices(voices, 'fr', true), []);
});

const reader = async() => {
    const tools = await engine('<p>One is here. Two is here. Three is here.</p>');
    const states = [];
    const errors = [];
    const one = new tools.Reader({normalise: tools.createNormaliser([], 'link'), voiceFor: () => null, onsentence: () => undefined, onword: () => undefined,
        onstate: (state) => states.push(state), onerror: (error) => errors.push(error), onfinish: () => states.push('finished')});
    one.load(tools.collectSentences(document.body, 'en'));
    states.length = 0;
    return {one, states, errors};
};

test('reading goes from sentence to sentence and stops after the last', async() => {
    const {one, states} = await reader();
    one.play(0);
    end();
    end();
    end();
    assert.deepEqual(voice.said, ['One is here.', 'Two is here.', 'Three is here.']);
    assert.deepEqual(states, ['playing', 'stopped', 'finished']);
});

test('the late end of a sentence that was cut off does not skip one', async() => {
    const {one} = await reader();
    one.play(0);
    const old = voice.current;
    one.move(1);
    old.onend({});
    old.onerror({error: 'interrupted'});
    assert.deepEqual(voice.said, ['One is here.', 'Two is here.']);
    one.pause();
    one.play();
    assert.equal(voice.said.at(-1), 'Two is here.');
    one.move(-9);
    assert.equal(voice.said.at(-1), 'One is here.');
});

test('a device that cannot speak stops the reading, a sentence it does not know is left out', async() => {
    const {one, errors} = await reader();
    one.play(0);
    voice.current.onerror({error: 'text-too-long'});
    assert.equal(voice.said.at(-1), 'Two is here.');
    voice.current.onerror({error: 'synthesis-failed'});
    assert.deepEqual([one.state, ...errors], ['paused', 'synthesis-failed']);
});

test('exported cards run no formula and break no table', async() => {
    prepare('');
    const tools = await load('study_tools');
    const cards = [{word: '=HYPERLINK("http://x")', pos: '', ipa: '', gloss: 'first\r\nsecond', context: '-1 | <b>'}];
    const csv = tools.ankiCsv(cards, 'Bio & co 1');
    assert.ok(csv.includes(`"'=HYPERLINK(""http://x"")","first\nsecond","'-1 | <b>","Bio_&_co_1"`), csv);
    const notes = tools.cornellMarkdown({title: 'A | B', url: 'https://moodle.test', cards, points: [], headings: []}, {source: 's', date: 'd', cues: 'c', notes: 'n', summary: 'z'});
    assert.ok(notes.includes('\\| \\<b\\>'), notes);
    assert.equal(tools.fileName('Übung: Zelle / 1', 'csv'), 'ubung-zelle-1.csv');
    assert.equal(tools.fileName('细胞', 'md'), 'readassist.md');
});

test('the store on the device keeps one card for a word and forgets old lookups', async(context) => {
    prepare('');
    const {DeviceStore} = await load('study_tools');
    const store = new DeviceStore('abc');
    await store.saveCard({courseid: 7, word: 'Cell', gloss: 'old', created: 1});
    await store.saveCard({courseid: 7, word: 'cell', gloss: 'new', created: 2});
    await store.saveCard({courseid: 8, word: 'cell', gloss: 'other', created: 3});
    assert.deepEqual((await store.listCards(7)).map(({gloss, created}) => [gloss, created]), [['new', 1]]);
    context.mock.timers.enable({apis: ['Date'], now: 1000});
    await store.putLookup('en|a', {found: true});
    await store.putLookup('en|b', {found: false});
    const now = Date.now();
    Date.now = () => now + 2 * 86400000;
    assert.deepEqual([await store.getLookup('en|a'), await store.getLookup('en|b')], [{found: true}, null]);
});

test('the sound stays off when it is switched off before the browser has started it', async() => {
    prepare('');
    const started = [];
    let ready;
    const gain = {value: 0, cancelScheduledValues: () => 0, setValueAtTime: () => 0, linearRampToValueAtTime: () => 0, setTargetAtTime: () => 0};
    window.AudioContext = class {
        state = 'suspended';
        sampleRate = 10;
        currentTime = 0;
        createGain = () => ({gain, connect: () => 0});
        createBuffer = (channels, length) => ({getChannelData: () => new Float32Array(length)});
        createBufferSource = () => ({connect: () => 0, start: () => started.push('start'), stop: () => started.push('stop')});
        resume = () => new Promise((resolve) => {
            ready = [...ready ?? [], resolve];
        });
    };
    const {FocusNoise} = await load('study_tools');
    const noise = new FocusNoise();
    const first = noise.play();
    noise.stop();
    ready.forEach((run) => run());
    await first;
    assert.deepEqual([noise.playing, started], [false, []]);
    // On, off and on again starts one sound, not two.
    ready = [];
    const all = [noise.play()];
    noise.stop();
    all.push(noise.play());
    ready.forEach((run) => run());
    await Promise.all(all);
    assert.deepEqual([noise.playing, started], [true, ['start']]);
});
