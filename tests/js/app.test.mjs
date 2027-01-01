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
 * The reading player of the Moodle App, with an app that stands still.
 *
 * @module     local_readassist/tests
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

import {test} from 'node:test';
import assert from 'node:assert/strict';
import {readFileSync} from 'node:fs';
import {load, send, settle, texts} from './kit/moodle.mjs';
import {end, prepare, select, voice} from './start.mjs';

const file = (name) => readFileSync(new URL(`../../${name}`, import.meta.url), 'utf8');

/** The texts as the class for the app hands them over. */
const strings = Object.fromEntries([.../STRINGS = \[([^\]]+)\]/.exec(file('classes/output/mobile.php'))[1].matchAll(/'(\w+)'/g)]
    .map(([, name]) => {
        assert.ok(texts[name], name);
        return [name.replace(/^(js|app)_/, ''), texts[name]];
    }));

/** Opens a page of the app. "site" answers read() and write(). */
const open = async(html, {config = {}, site = {}, route = {courseId: 7, cmId: 40}} = {}) => {
    prepare('');
    document.body.innerHTML = `<div class="ion-page"><ion-content><core-format-text>${html}</core-format-text></ion-content></div>`;
    const sent = [];
    const policy = {enabled: true, mode: 2, contextid: 40, lang: 'en', weburl: 'https://moodle.test/mod/page/view.php?id=40', rules: [],
        features: {tts: true, readingaids: true, dictionary: true, tldr: true}, ...config};
    const app = {
        INIT_OTHERDATA: {strings: JSON.stringify(strings)},
        CoreNavigatorService: {getRouteNumberParam: (name) => route[name]},
        CoreSitesProvider: {getCurrentSite: () => ({
            read: async(name, args) => {
                sent.push([name, args]);
                return name.endsWith('get_reading_config') ? policy : site.read(args);
            },
            write: async(name, args) => sent.push([name, args]),
            openInBrowserWithAutoLogin: async(url) => sent.push(['browser', url]),
        })},
    };
    const modules = {};
    for (const name of ['tts_engine', 'study_tools', 'toolbar_styles']) {
        modules[`local_readassist/${name}`] = await load(name);
    }
    const player = new Function('app', 'modules', `${file('js/mobileapp/player.js')}\nreturn startPlayer(app, modules);`)(app, modules);
    // The player waits a moment until nested pages have come in as well.
    clearTimeout(player.pageTimer);
    player.onPage();
    await settle();
    return {player, el: player.el, sent, app, modules};
};
const entry = (word) => ({found: true, headword: word, lang: 'en', entries: [{pos: 'noun', ipa: '', senses: [{gloss: `Meaning of ${word}`}], synonyms: []}]});

test('the player reads the page and counts one use', async() => {
    const {el, sent} = await open('<p>The cell is small. It has a wall.</p>');
    assert.equal(el.bar.hidden, false);
    el.play.click();
    end();
    assert.deepEqual(voice.said, ['The cell is small.', 'It has a wall.']);
    end();
    assert.equal(el.subtitle.textContent, strings.finished);
    el.play.click();
    assert.deepEqual(sent.filter(([name]) => name.endsWith('record_usage')).map(([, args]) => args), [{contextid: 40, feature: 'tts', count: 1}]);
});

test('no player where the policy forbids it, outside of courses and when the site does not answer', async() => {
    let {el} = await open('<p>Exam.</p>', {config: {enabled: false}});
    assert.deepEqual([el.bar.hidden, el.launcher.hidden], [true, true]);
    ({el} = await open('<p>Home.</p>', {route: {}}));
    assert.deepEqual([el.bar.hidden, el.launcher.hidden], [true, true]);
    const {player, el: other, app} = await open('<p>Text.</p>');
    app.CoreSitesProvider.getCurrentSite = () => ({read: () => Promise.reject(new Error('offline'))});
    player.onPage();
    await settle();
    assert.deepEqual([other.bar.hidden, other.launcher.hidden], [true, true]);
});

test('a phone without a voice opens the page in the browser', async() => {
    const {player, el, sent} = await open('<p>The cell is small.</p>');
    delete window.speechSynthesis;
    player.render();
    assert.equal(el.play.getAttribute('aria-label'), strings.browser);
    el.play.click();
    assert.deepEqual(sent.at(-1), ['browser', 'https://moodle.test/mod/page/view.php?id=40']);
});

test('a slow answer for one word never fills the sheet of the next', async() => {
    const waiting = {};
    const {player, el} = await open('<p>The cell has a wall.</p>', {site: {read: ({word}) => new Promise((resolve, reject) => {
        waiting[word] = {resolve, reject};
    })}});
    player.sentences();
    const node = document.querySelector('p').firstChild;
    for (const word of ['cell', 'wall']) {
        select(node, word);
        send(document, 'selectionchange');
        assert.equal(el.define.hidden, false);
        el.define.click();
    }
    waiting.wall.resolve(entry('wall'));
    await settle();
    waiting.cell.resolve(entry('cell'));
    await settle();
    assert.match(el.dict.textContent, /Meaning of wall/);
    assert.doesNotMatch(el.dict.textContent, /cell/);
});

test('a new login replaces the player and leaves nothing behind', async() => {
    const {player, app, modules} = await open('<p>The cell is small.</p>');
    player.el.play.click();
    new Function('app', 'modules', `${file('js/mobileapp/player.js')}\nreturn startPlayer(app, modules);`)(app, modules);
    assert.equal(document.querySelectorAll('.local-readassist-app').length, 1);
    assert.equal(voice.current, null);
    window.localReadassistApp.destroy();
    assert.equal(document.querySelectorAll('.local-readassist-app, .local-readassist-app-tint').length, 0);
});

test('the settings of the menu page reach the player', async() => {
    const {player, el} = await open('<p>The cell is small.</p>');
    const page = {};
    new Function(file('js/mobileapp/settings.js')).call(page);
    assert.deepEqual([page.canSpeak, page.player, page.spacing, page.tint], [true, true, false, 'none']);
    page.saveSetting('spacing', true);
    page.saveSetting('tint', 'mint');
    assert.equal(document.body.classList.contains('local-readassist-app-spacing'), true);
    assert.equal(player.tint.hidden, false);
    page.saveSetting('player', false);
    clearTimeout(player.pageTimer);
    player.onPage();
    assert.equal(el.bar.hidden, true);
    assert.equal(document.body.classList.contains('local-readassist-app-spacing'), false);
});
