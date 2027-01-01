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
 * Reading player of ReadAssist in the Moodle App.
 *
 * \local_readassist\output\mobile::player_script() puts this file after the shared speech and study modules and
 * calls startPlayer() once per login. The player docks above the tab bar on course and activity pages, reads the
 * formatted text of the page with the voices of the device and offers key points, the dictionary and reading aids
 * where the policy of the course or activity allows them. The app pages themselves are never changed: highlights
 * use the CSS Custom Highlight API and the player lives in a shadow root.
 *
 * Android builds of the app have no speech synthesis in their web view, so there the play button opens the same
 * page in the browser of the device instead.
 *
 * @author     Fliega
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

/* exported startPlayer */

/**
 * Starts the player, replacing the one of an earlier login.
 *
 * @param {object} app The site plugin handler, with the app services and INIT_OTHERDATA.
 * @param {object} modules Shared modules by name.
 * @returns {object} The player.
 */
function startPlayer(app, modules) {
    'use strict';

    const engine = modules['local_readassist/tts_engine'];
    const tools = modules['local_readassist/study_tools'];
    const styles = modules['local_readassist/toolbar_styles'];

    /** Speeds offered by the speed button. */
    const SPEEDS = [1, 1.25, 1.5, 0.85];

    /** Prefix of the settings kept on the device. */
    const PREFIX = 'local_readassist_app_';

    /** Colour tints of the reading display. */
    const TINTS = {
        none: '', cream: '#fff4d6', peach: '#ffe1c8', rose: '#ffd9e2', mint: '#d9f5e3', aqua: '#d4f1f7',
        lavender: '#e7defe', grey: '#e3e3e3',
    };

    /** Selections that can be looked up: a word or a short phrase. */
    const LOOKUP_TEXT = /^[\p{L}\p{M}'’-]+(?: [\p{L}\p{M}'’-]+){0,2}$/u;

    /** Policy modes, as in the resolver. */
    const EXAM_SAFE = 1;

    const data = app.INIT_OTHERDATA || {};
    let strings = data.strings || {};
    if (typeof strings === 'string') {
        try {
            strings = JSON.parse(strings);
        } catch (e) {
            strings = {};
        }
    }

    const load = (name, fallback) => {
        try {
            const value = window.localStorage.getItem(PREFIX + name);
            return value === null ? fallback : value;
        } catch (e) {
            return fallback;
        }
    };
    const save = (name, value) => {
        try {
            window.localStorage.setItem(PREFIX + name, String(value));
        } catch (e) {
            // Private mode: the setting lasts until the app closes.
        }
    };
    const format = (text, value) => {
        let result = String(text || '');
        if (value !== null && typeof value === 'object') {
            Object.keys(value).forEach((key) => {
                result = result.split('{$a->' + key + '}').join(String(value[key]));
            });
            return result;
        }
        return result.split('{$a}').join(String(value));
    };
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
    const reducedMotion = () => !!window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches;
    const visible = (element) => !!element && element.getClientRects().length > 0;

    const PAGE_STYLES = styles.pageStyles + `
body.local-readassist-app-spacing core-format-text,
body.local-readassist-app-spacing core-format-text * {
    line-height: 1.5 !important; letter-spacing: .12em !important; word-spacing: .16em !important;
}
body.local-readassist-app-spacing core-format-text p { margin-bottom: 2em !important; }
.local-readassist-app-tint {
    position: fixed; inset: 0; z-index: 99998; pointer-events: none; mix-blend-mode: multiply;
}
`;

    const PLAYER_STYLES = `
:host { all: initial; }
* { box-sizing: border-box; }
[hidden] { display: none !important; }
.ra {
    --ra-bg: #0f172a; --ra-raised: #1e293b; --ra-text: #f8fafc; --ra-muted: #cbd5e1; --ra-accent: #38bdf8;
    font: 15px/1.4 -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, sans-serif; color: var(--ra-text);
}
button { font: inherit; color: inherit; cursor: pointer; }
button:focus-visible, input:focus-visible { outline: 3px solid var(--ra-accent); outline-offset: 2px; }
.vh { position: absolute; width: 1px; height: 1px; overflow: hidden; clip: rect(0 0 0 0); white-space: nowrap; }
.launcher {
    position: fixed; inset-inline-end: 16px;
    bottom: calc(var(--ra-bottom, 0px) + 16px + env(safe-area-inset-bottom));
    z-index: 99999; width: 52px; height: 52px; border-radius: 26px; border: 0; background: var(--ra-bg);
    box-shadow: 0 6px 20px rgba(15, 23, 42, .35); display: grid; place-items: center;
}
.bar {
    position: fixed; inset-inline: 8px; bottom: calc(var(--ra-bottom, 0px) + 8px + env(safe-area-inset-bottom));
    z-index: 99999; display: flex; align-items: center; gap: 6px; padding: 8px 10px; min-height: 64px;
    border-radius: 18px; background: var(--ra-bg); box-shadow: 0 8px 28px rgba(15, 23, 42, .4);
    max-width: 560px; margin-inline: auto; touch-action: pan-x;
}
.play {
    flex: none; width: 44px; height: 44px; border-radius: 22px; border: 0; background: var(--ra-accent);
    color: #0f172a; display: grid; place-items: center;
}
.round {
    flex: none; min-width: 40px; height: 40px; border-radius: 20px; border: 0; background: transparent;
    display: grid; place-items: center; padding: 0 8px;
}
.chip { background: var(--ra-raised); font-weight: 600; font-size: 13px; }
.status { flex: 1 1 auto; min-width: 0; display: flex; flex-direction: column; }
.title { font-weight: 700; font-size: 14px; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
.subtitle { color: var(--ra-muted); font-size: 12px; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
.badge {
    flex: none; font-size: 11px; font-weight: 700; padding: 2px 8px; border-radius: 10px;
    background: #fef3c7; color: #78350f;
}
svg { width: 22px; height: 22px; fill: currentColor; }
.stroke { fill: none; stroke: currentColor; stroke-width: 2; stroke-linecap: round; }
.playing .icon-play, .icon-pause { display: none; }
.playing .icon-pause { display: block; }
.sheet {
    position: fixed; inset-inline: 0; bottom: 0; z-index: 100000; max-height: 75vh; overflow-y: auto;
    padding: 8px 20px calc(24px + env(safe-area-inset-bottom)); border-radius: 22px 22px 0 0;
    background: var(--ra-bg); box-shadow: 0 -10px 30px rgba(15, 23, 42, .45);
    max-width: 640px; margin-inline: auto;
}
.grip { width: 40px; height: 4px; border-radius: 2px; background: #475569; margin: 4px auto 10px; }
.sheet-head { display: flex; align-items: center; justify-content: space-between; }
h2 { font-size: 17px; margin: 0; }
h3 { font-size: 12px; letter-spacing: .06em; text-transform: uppercase; color: var(--ra-muted); margin: 18px 0 8px; }
p { margin: 0 0 10px; }
.muted { color: var(--ra-muted); font-size: 13px; }
ol { margin: 0; padding: 0; list-style: none; display: grid; gap: 8px; }
.point {
    width: 100%; text-align: start; border: 0; border-radius: 12px; padding: 10px 12px;
    background: var(--ra-raised); line-height: 1.35;
}
.check { display: flex; align-items: center; gap: 10px; min-height: 44px; }
.check input { width: 22px; height: 22px; accent-color: var(--ra-accent); }
.tints { display: flex; flex-wrap: wrap; gap: 10px; }
.swatch {
    width: 40px; height: 40px; border-radius: 20px; border: 2px solid #475569;
}
.swatch[aria-pressed="true"] { box-shadow: 0 0 0 2px var(--ra-bg), 0 0 0 4px var(--ra-accent); }
.swatch[data-tint="none"] { background: linear-gradient(135deg, #f8fafc 45%, #94a3b8 45%, #94a3b8 55%, #f8fafc 55%); }
.wide {
    width: 100%; min-height: 48px; border: 0; border-radius: 14px; background: var(--ra-accent); color: #0f172a;
    font-weight: 800;
}
.entry { background: var(--ra-raised); border-radius: 14px; padding: 12px 14px; }
.headword { font-size: 18px; font-weight: 800; margin: 0; }
.ipa { font-family: ui-monospace, Menlo, monospace; color: var(--ra-accent); }
@media (forced-colors: active) {
    .bar, .sheet, .launcher { border: 1px solid CanvasText; }
}
@media (prefers-reduced-motion: no-preference) {
    .sheet { animation: rise .2s ease-out; }
    @keyframes rise { from { transform: translateY(24px); opacity: 0; } to { transform: none; opacity: 1; } }
}
`;

    const ICONS = {
        headphones: '<svg viewBox="0 0 24 24" aria-hidden="true"><path d="M12 3a9 9 0 0 0-9 9v6a3 3 0 0 0 3 3h2v-8H5v-1'
            + 'a7 7 0 0 1 14 0v1h-3v8h2a3 3 0 0 0 3-3v-6a9 9 0 0 0-9-9z"/></svg>',
        play: '<svg class="icon-play" viewBox="0 0 24 24" aria-hidden="true"><path d="M8 5v14l11-7z"/></svg>'
            + '<svg class="icon-pause" viewBox="0 0 24 24" aria-hidden="true"><path d="M7 5h4v14H7zM13 5h4v14h-4z"/></svg>',
        prev: '<svg viewBox="0 0 24 24" aria-hidden="true"><path d="M6 5h2v14H6zM19 5v14L9 12z"/></svg>',
        next: '<svg viewBox="0 0 24 24" aria-hidden="true"><path d="M16 5h2v14h-2zM5 5v14l10-7z"/></svg>',
        more: '<svg viewBox="0 0 24 24" aria-hidden="true"><path class="stroke" d="M6 15l6-6 6 6"/></svg>',
        close: '<svg viewBox="0 0 24 24" aria-hidden="true"><path class="stroke" d="M6 6l12 12M18 6 6 18"/></svg>',
    };

    /**
     * The reading player.
     */
    class Player {
        /**
         * Builds the player and starts following the pages of the app.
         */
        constructor() {
            this.config = null;
            this.content = null;
            this.pageToken = 0;
            this.counted = {};
            this.follow = true;
            this.selectionText = '';
            this.defining = 0;
            this.voices = [];
            const rate = parseFloat(load('rate', '1'));
            this.rate = SPEEDS.includes(rate) ? rate : 1;
            this.listeners = [];

            this.pageStyle = make('style');
            this.pageStyle.textContent = PAGE_STYLES;
            document.head.append(this.pageStyle);
            this.tint = make('div', 'local-readassist-app-tint');
            this.tint.dataset.readassistIgnore = 'true';
            this.tint.hidden = true;
            document.body.append(this.tint);

            this.host = make('div', 'local-readassist-app');
            this.host.dataset.readassistIgnore = 'true';
            this.shadow = this.host.attachShadow({mode: 'open'});
            this.build();
            document.body.append(this.host);

            this.reader = new engine.Reader({
                normalise: engine.createNormaliser([], strings.link),
                voiceFor: (lang) => this.voiceFor(lang),
                onsentence: (index, sentence) => this.showSentence(index, sentence),
                onword: (sentence, start, end) => engine.paint(
                    'readassist-word',
                    engine.rangeIn(sentence.paragraph, sentence.start + start, sentence.start + end)
                ),
                onstate: (state) => this.showState(state),
                onerror: () => this.showStatus(strings.pluginname, strings.browserhint),
            });
            this.reader.rate = this.rate;

            this.listen(document, 'ionViewDidEnter', () => this.queuePage(), true);
            this.listen(document, 'ionViewWillLeave', () => this.reader.stop(), true);
            this.listen(document, 'selectionchange', () => this.onSelection());
            this.listen(document, 'touchmove', (event) => {
                if (!event.composedPath().includes(this.host)) {
                    this.follow = false;
                }
            }, {passive: true});
            this.listen(window, 'resize', () => this.place());
            if (engine.canSpeak()) {
                this.voices = window.speechSynthesis.getVoices();
                this.listen(window.speechSynthesis, 'voiceschanged', () => {
                    this.voices = window.speechSynthesis.getVoices();
                });
            }
            this.queuePage();
        }

        /**
         * Adds an event listener that destroy() removes again.
         *
         * @param {EventTarget} target Target.
         * @param {string} type Event type.
         * @param {function} handler Handler.
         * @param {boolean|object} options Listener options.
         * @returns {void}
         */
        listen(target, type, handler, options = false) {
            target.addEventListener(type, handler, options);
            this.listeners.push([target, type, handler, options]);
        }

        /**
         * Draws the launcher, the bar and the study sheet.
         *
         * @returns {void}
         */
        build() {
            const style = make('style');
            style.textContent = PLAYER_STYLES;
            const root = make('div', 'ra');
            root.innerHTML = `
<div class="vh" role="status" aria-live="polite" data-ra="live"></div>
<button type="button" class="launcher" data-ra="launcher">${ICONS.headphones}</button>
<div class="bar" role="toolbar" data-ra="bar" hidden>
    <button type="button" class="play" data-ra="play">${ICONS.play}</button>
    <button type="button" class="round" data-ra="prev">${ICONS.prev}</button>
    <button type="button" class="round" data-ra="next">${ICONS.next}</button>
    <span class="status"><span class="title" data-ra="title"></span><span class="subtitle" data-ra="subtitle"></span></span>
    <span class="badge" data-ra="badge" hidden></span>
    <button type="button" class="round chip" data-ra="speed"></button>
    <button type="button" class="round chip" data-ra="define" hidden></button>
    <button type="button" class="round" data-ra="more" aria-expanded="false">${ICONS.more}</button>
    <button type="button" class="round" data-ra="hide">${ICONS.close}</button>
</div>
<div class="sheet" role="dialog" data-ra="sheet" hidden>
    <div class="grip" aria-hidden="true"></div>
    <div class="sheet-head">
        <h2 data-ra="sheettitle" tabindex="-1"></h2>
        <button type="button" class="round" data-ra="sheetclose">${ICONS.close}</button>
    </div>
    <section data-ra="dict" hidden></section>
    <section data-ra="browser" hidden>
        <p class="muted" data-ra="browserhint"></p>
        <button type="button" class="wide" data-ra="browserbtn"></button>
    </section>
    <section data-ra="points" hidden>
        <h3 data-ra="pointstitle"></h3>
        <p class="muted" data-ra="pointsintro"></p>
        <ol data-ra="pointlist"></ol>
    </section>
    <section data-ra="display" hidden>
        <h3 data-ra="displaytitle"></h3>
        <label class="check"><input type="checkbox" data-ra="spacing"><span data-ra="spacinglabel"></span></label>
        <div class="tints" role="group" data-ra="tints"></div>
    </section>
</div>`;
            this.shadow.append(style, root);
            this.el = {};
            root.querySelectorAll('[data-ra]').forEach((element) => {
                this.el[element.dataset.ra] = element;
            });

            const el = this.el;
            const label = (element, text) => {
                element.setAttribute('aria-label', text);
                element.title = text;
            };
            label(el.launcher, strings.open);
            el.bar.setAttribute('aria-label', strings.pluginname);
            label(el.prev, strings.previoussentence);
            label(el.next, strings.nextsentence);
            label(el.more, strings.studytools);
            label(el.hide, strings.hide);
            label(el.sheetclose, strings.close);
            el.define.textContent = strings.define;
            el.sheet.setAttribute('aria-labelledby', 'ra-sheet-title');
            el.sheettitle.id = 'ra-sheet-title';
            el.sheettitle.textContent = strings.studytools;
            el.browserhint.textContent = strings.browserhint;
            el.browserbtn.textContent = strings.browser;
            el.pointstitle.textContent = strings.tab_points;
            el.pointsintro.textContent = strings.points_intro;
            el.displaytitle.textContent = strings.display;
            el.spacinglabel.textContent = strings.spacing;
            el.tints.setAttribute('aria-label', strings.tint);
            Object.keys(TINTS).forEach((name) => {
                const swatch = make('button', 'swatch');
                swatch.type = 'button';
                swatch.dataset.tint = name;
                if (TINTS[name]) {
                    swatch.style.background = TINTS[name];
                }
                label(swatch, strings['tint_' + name] || name);
                swatch.addEventListener('click', () => {
                    save('tint', name);
                    this.applyDisplay();
                });
                el.tints.append(swatch);
            });

            el.launcher.addEventListener('click', () => this.setOpen(true));
            el.hide.addEventListener('click', () => this.setOpen(false));
            el.play.addEventListener('click', () => this.togglePlay());
            el.prev.addEventListener('click', () => this.step(-1));
            el.next.addEventListener('click', () => this.step(1));
            el.speed.addEventListener('click', () => this.nextSpeed());
            el.more.addEventListener('click', () => (el.sheet.hidden ? this.openSheet() : this.closeSheet()));
            el.sheetclose.addEventListener('click', () => this.closeSheet());
            el.define.addEventListener('click', () => this.define(this.selectionText));
            el.browserbtn.addEventListener('click', () => this.openInBrowser());
            el.spacing.addEventListener('change', () => {
                save('spacing', el.spacing.checked ? 1 : 0);
                this.applyDisplay();
            });

            let startY = null;
            const swipeStart = (event) => {
                startY = event.touches.length === 1 ? event.touches[0].clientY : null;
            };
            const swipeEnd = (open) => (event) => {
                if (startY === null || !event.changedTouches.length) {
                    return;
                }
                const distance = event.changedTouches[0].clientY - startY;
                startY = null;
                if (open && distance < -40) {
                    this.openSheet();
                } else if (!open && distance > 60 && el.sheet.scrollTop <= 0) {
                    this.closeSheet();
                }
            };
            el.bar.addEventListener('touchstart', swipeStart, {passive: true});
            el.bar.addEventListener('touchend', swipeEnd(true), {passive: true});
            el.sheet.addEventListener('touchstart', swipeStart, {passive: true});
            el.sheet.addEventListener('touchend', swipeEnd(false), {passive: true});
        }

        /**
         * Looks at the page shortly after the app shows it, once nested pages have entered too.
         *
         * @returns {void}
         */
        queuePage() {
            clearTimeout(this.pageTimer);
            this.pageTimer = setTimeout(() => this.onPage(), 250);
        }

        /**
         * Shows the player on course and activity pages where the policy allows it, and hides it elsewhere.
         *
         * @returns {void}
         */
        onPage() {
            this.reader.stop();
            this.closeSheet(false);
            const token = ++this.pageToken;
            const site = app.CoreSitesProvider && app.CoreSitesProvider.getCurrentSite
                ? app.CoreSitesProvider.getCurrentSite() : null;
            const ids = this.routeIds();
            if (!site || (!ids.courseid && !ids.cmid) || load('player', '1') === '0') {
                this.hide();
                return;
            }
            site.read('local_readassist_get_reading_config', ids).then((config) => {
                if (token === this.pageToken) {
                    this.show(config, site);
                }
                return config;
            }).catch(() => {
                if (token === this.pageToken) {
                    this.hide();
                }
            });
        }

        /**
         * Returns the course and activity of the page shown, from the parameters of its route.
         *
         * @returns {{courseid: number, cmid: number}}
         */
        routeIds() {
            const navigator = app.CoreNavigatorService;
            const number = (name) => {
                try {
                    const value = navigator ? navigator.getRouteNumberParam(name) : undefined;
                    return Number.isInteger(value) && value > 0 ? value : 0;
                } catch (e) {
                    return 0;
                }
            };
            return {courseid: number('courseId'), cmid: number('cmId')};
        }

        /**
         * Returns the content of the page in front: the innermost visible page, the last one in split view.
         *
         * @returns {HTMLElement|null}
         */
        activeContent() {
            const pages = Array.from(document.querySelectorAll('.ion-page:not(.ion-page-hidden)')).filter(visible);
            const leaves = pages.filter((page) => !pages.some((other) => other !== page && page.contains(other)));
            for (let i = leaves.length - 1; i >= 0; i--) {
                const content = leaves[i].querySelector('ion-content');
                if (content && visible(content)) {
                    return content;
                }
            }
            return null;
        }

        /**
         * Collects the sentences of the formatted text on the page: content, book chapters, quiz questions.
         *
         * @returns {Array}
         */
        sentences() {
            this.content = this.activeContent();
            if (!this.content || !this.config) {
                return [];
            }
            const blocks = Array.from(this.content.querySelectorAll('core-format-text'))
                .filter((block) => visible(block) && !block.parentElement.closest('core-format-text'));
            return blocks.flatMap((block) => engine.collectSentences(block, this.config.lang));
        }

        /**
         * Shows the player with the configuration of the page.
         *
         * @param {object} config Answer of local_readassist_get_reading_config.
         * @param {object} site Current site of the app.
         * @returns {void}
         */
        show(config, site) {
            this.site = site;
            this.config = config;
            this.counted = {};
            if (!config.enabled || !(config.features.tts || config.features.readingaids)) {
                this.hide();
                return;
            }
            this.reader.options.normalise = engine.createNormaliser(config.rules || [], strings.link);
            this.applyDisplay();
            this.setOpen(load('open', '1') === '1', false);
            this.render();
            this.place();
        }

        /**
         * Hides the player and undoes the reading display.
         *
         * @returns {void}
         */
        hide() {
            this.config = null;
            this.reader.stop();
            this.el.launcher.hidden = true;
            this.el.bar.hidden = true;
            this.closeSheet(false);
            this.applyDisplay();
        }

        /**
         * Opens or collapses the bar.
         *
         * @param {boolean} open Whether to show the bar.
         * @param {boolean} remember Whether to keep the choice for the next pages.
         * @returns {void}
         */
        setOpen(open, remember = true) {
            if (!this.config) {
                return;
            }
            if (remember) {
                save('open', open ? 1 : 0);
            }
            if (!open) {
                this.reader.stop();
                this.closeSheet(false);
            }
            this.el.bar.hidden = !open;
            this.el.launcher.hidden = open;
            if (remember) {
                (open ? this.el.play : this.el.launcher).focus();
            }
        }

        /**
         * Shows the policy, speed and speech state in the bar.
         *
         * @returns {void}
         */
        render() {
            const el = this.el;
            const features = this.config.features;
            const speech = !!features.tts;
            const canSpeak = engine.canSpeak();
            el.play.hidden = !speech;
            el.prev.hidden = !speech || !canSpeak;
            el.next.hidden = !speech || !canSpeak;
            el.speed.hidden = !speech || !canSpeak;
            el.speed.textContent = this.rate + 'x';
            el.speed.setAttribute('aria-label', format(strings.speed, this.rate));
            el.badge.hidden = this.config.mode !== EXAM_SAFE;
            el.badge.textContent = strings.badge_examsafe;
            el.define.hidden = true;
            this.showStatus(strings.pluginname, speech && !canSpeak ? strings.browserhint : strings.ready);
            this.showState(this.reader.state);
        }

        /**
         * Shows a title and subtitle in the bar.
         *
         * @param {string} title Title.
         * @param {string} subtitle Subtitle.
         * @returns {void}
         */
        showStatus(title, subtitle) {
            this.el.title.textContent = title || '';
            this.el.subtitle.textContent = subtitle || '';
        }

        /**
         * Keeps the bar above the tab bar and page footers of the app.
         *
         * @returns {void}
         */
        place() {
            let offset = 0;
            const page = this.content ? this.content.closest('.ion-page') : null;
            const bars = Array.from(document.querySelectorAll('ion-tab-bar'));
            if (page) {
                bars.push(...page.querySelectorAll('ion-footer'));
            }
            bars.filter(visible).forEach((bar) => {
                const rect = bar.getBoundingClientRect();
                if (rect.height && rect.bottom >= window.innerHeight - 2) {
                    offset = Math.max(offset, window.innerHeight - rect.top);
                }
            });
            this.host.style.setProperty('--ra-bottom', offset + 'px');
        }

        /**
         * Plays or pauses; where the app cannot speak, opens the page in the browser.
         *
         * @returns {void}
         */
        togglePlay() {
            if (!this.config || !this.config.features.tts) {
                return;
            }
            if (!engine.canSpeak()) {
                this.openInBrowser();
                return;
            }
            if (this.reader.state === 'playing') {
                this.reader.pause();
                return;
            }
            if (this.reader.state === 'paused') {
                this.follow = true;
                this.reader.play();
                return;
            }
            const sentences = this.sentences();
            if (!sentences.length) {
                this.announce(strings.nosentences);
                this.showStatus(strings.pluginname, strings.nosentences);
                return;
            }
            this.place();
            this.reader.load(sentences);
            this.follow = true;
            this.reader.play(this.firstVisible(sentences));
            this.countUse('tts');
        }

        /**
         * Moves by one sentence.
         *
         * @param {number} step 1 or -1.
         * @returns {void}
         */
        step(step) {
            this.follow = true;
            this.reader.move(step);
        }

        /**
         * Returns the first sentence on screen.
         *
         * @param {Array} sentences Sentences.
         * @returns {number}
         */
        firstVisible(sentences) {
            for (let i = 0; i < sentences.length; i++) {
                const range = engine.rangeIn(sentences[i].paragraph, sentences[i].start, sentences[i].end);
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
            const range = engine.rangeIn(sentence.paragraph, sentence.start, sentence.end);
            engine.paint('readassist-sentence', range);
            engine.paint('readassist-word', null);
            this.showStatus(
                sentence.heading || strings.pluginname,
                format(strings.position, {current: index + 1, total: this.reader.sentences.length})
            );
            if (this.follow && range) {
                this.scrollTo(range);
            }
        }

        /**
         * Shows whether speech is playing.
         *
         * @param {string} state playing, paused or stopped.
         * @returns {void}
         */
        showState(state) {
            const playing = state === 'playing';
            this.el.bar.classList.toggle('playing', playing);
            let text = playing ? strings.pause : strings.play;
            if (!engine.canSpeak()) {
                text = strings.browser;
            }
            this.el.play.setAttribute('aria-label', text);
            this.el.play.title = text;
            if (state === 'stopped') {
                engine.paint('readassist-sentence', null);
                engine.paint('readassist-word', null);
                if (this.config && this.reader.sentences.length) {
                    this.showStatus(strings.pluginname, strings.finished);
                }
            }
        }

        /**
         * Scrolls the page so a range sits in the upper half of the screen, clear of the bar.
         *
         * @param {Range} range Range.
         * @param {boolean} force Whether to scroll even when the range is on screen.
         * @returns {void}
         */
        scrollTo(range, force = false) {
            const rect = range.getBoundingClientRect();
            if (!this.content || (!rect.width && !rect.height)) {
                return;
            }
            const bar = this.el.bar.hidden ? this.el.launcher : this.el.bar;
            const limit = bar.getBoundingClientRect().top - 24;
            if (force || rect.top < 96 || rect.bottom > limit) {
                const delta = rect.top - window.innerHeight * 0.3;
                if (typeof this.content.scrollByPoint === 'function') {
                    this.content.scrollByPoint(0, delta, reducedMotion() ? 0 : 300);
                }
            }
        }

        /**
         * Moves to the next reading speed.
         *
         * @returns {void}
         */
        nextSpeed() {
            this.rate = SPEEDS[(SPEEDS.indexOf(this.rate) + 1) % SPEEDS.length];
            save('rate', this.rate);
            this.reader.setRate(this.rate);
            this.render();
        }

        /**
         * Picks the best voice of the device for a language.
         *
         * @param {string} lang Language tag.
         * @returns {SpeechSynthesisVoice|null}
         */
        voiceFor(lang) {
            const ranked = engine.rankVoices(this.voices, lang, false);
            return ranked.length ? ranked[0] : null;
        }

        /**
         * Opens the page in the browser of the device, logged in, where the full toolbar can read it.
         *
         * @returns {void}
         */
        openInBrowser() {
            if (this.site && this.config && this.config.weburl) {
                this.site.openInBrowserWithAutoLogin(this.config.weburl).catch(() => null);
            }
        }

        /**
         * Opens the study sheet with what the policy allows.
         *
         * @returns {void}
         */
        openSheet() {
            if (!this.config) {
                return;
            }
            const el = this.el;
            const features = this.config.features;
            el.browser.hidden = !(features.tts && !engine.canSpeak());
            el.display.hidden = !features.readingaids;
            el.points.hidden = !features.tldr;
            if (features.tldr) {
                this.renderPoints();
            }
            el.sheet.hidden = false;
            el.more.setAttribute('aria-expanded', 'true');
            el.sheettitle.focus();
        }

        /**
         * Closes the study sheet.
         *
         * @param {boolean} restore Whether to move the focus back to the bar.
         * @returns {void}
         */
        closeSheet(restore = true) {
            if (this.el.sheet.hidden) {
                return;
            }
            this.el.sheet.hidden = true;
            this.el.dict.hidden = true;
            this.el.more.setAttribute('aria-expanded', 'false');
            if (restore && !this.el.bar.hidden) {
                this.el.more.focus();
            }
        }

        /**
         * Lists the key points of the page.
         *
         * @returns {void}
         */
        renderPoints() {
            const list = this.el.pointlist;
            list.textContent = '';
            const sentences = this.sentences();
            const points = tools.takeaways(sentences, 4);
            if (!points.length) {
                const item = make('li', 'muted', strings.points_none);
                list.append(item);
                return;
            }
            points.forEach((point, index) => {
                const item = make('li');
                const button = make('button', 'point', point.text);
                button.type = 'button';
                button.dir = 'auto';
                button.setAttribute('aria-label', format(strings.point, index + 1) + ': ' + point.text);
                button.addEventListener('click', () => this.jumpTo(sentences[point.index]));
                item.append(button);
                list.append(item);
            });
            this.countUse('study');
        }

        /**
         * Scrolls to a sentence and marks it for a moment.
         *
         * @param {object} sentence Sentence.
         * @returns {void}
         */
        jumpTo(sentence) {
            const range = engine.rangeIn(sentence.paragraph, sentence.start, sentence.end);
            this.closeSheet(false);
            if (!range) {
                return;
            }
            engine.paint('readassist-jump', range);
            this.scrollTo(range, true);
            clearTimeout(this.jumpTimer);
            this.jumpTimer = setTimeout(() => engine.paint('readassist-jump', null), 2500);
        }

        /**
         * Applies text spacing and the colour tint where reading aids are allowed, and removes them elsewhere.
         *
         * @returns {void}
         */
        applyDisplay() {
            const allowed = !!(this.config && this.config.features.readingaids);
            const spacing = allowed && load('spacing', '0') === '1';
            const tint = load('tint', 'none');
            const colour = allowed ? TINTS[tint] || '' : '';
            document.body.classList.toggle('local-readassist-app-spacing', spacing);
            this.tint.hidden = !colour;
            this.tint.style.background = colour;
            this.el.spacing.checked = load('spacing', '0') === '1';
            this.el.tints.querySelectorAll('.swatch').forEach((swatch) => {
                swatch.setAttribute('aria-pressed', swatch.dataset.tint === tint ? 'true' : 'false');
            });
        }

        /**
         * Offers the dictionary when a word of the page is selected.
         *
         * @returns {void}
         */
        onSelection() {
            if (!this.config || !this.config.features.dictionary || this.el.bar.hidden) {
                return;
            }
            const selection = document.getSelection();
            const text = selection && !selection.isCollapsed ? selection.toString().trim() : '';
            const inside = text && this.content && this.content.contains(selection.anchorNode);
            this.selectionText = inside && LOOKUP_TEXT.test(text) ? text : '';
            this.el.define.hidden = !this.selectionText;
        }

        /**
         * Looks a word up and shows the entry in the sheet.
         *
         * @param {string} word Word.
         * @returns {void}
         */
        define(word) {
            if (!word || !this.site || !this.config) {
                return;
            }
            // Only the last word asked for may fill the sheet, whatever answer comes first.
            const turn = ++this.defining;
            const box = this.el.dict;
            box.textContent = '';
            box.append(make('p', 'muted', strings.dict_loading));
            this.openSheet();
            box.hidden = false;
            this.site.read('local_readassist_lookup_word', {contextid: this.config.contextid, word, lang: ''})
                .then((result) => (turn === this.defining ? this.showEntry(word, result) : result))
                .catch(() => {
                    if (turn === this.defining) {
                        box.textContent = '';
                        box.append(make('p', 'muted', strings.dict_error));
                    }
                });
        }

        /**
         * Shows a dictionary entry.
         *
         * @param {string} word Word looked up.
         * @param {object} result Answer of local_readassist_lookup_word.
         * @returns {object} The result.
         */
        showEntry(word, result) {
            const box = this.el.dict;
            box.textContent = '';
            if (!result.found || !result.entries.length) {
                box.append(make('p', 'muted', format(strings.dict_notfound, word)));
                return result;
            }
            const card = make('div', 'entry');
            card.lang = (result.lang || this.config.lang || '').replace('_', '-');
            card.dir = 'auto';
            card.append(make('p', 'headword', result.headword || word));
            result.entries.slice(0, 2).forEach((entry) => {
                const line = [entry.pos, entry.ipa ? '/' + entry.ipa.replace(/^\/|\/$/g, '') + '/' : '']
                    .filter(Boolean).join(' · ');
                if (line) {
                    card.append(make('p', 'ipa', line));
                }
                const senses = make('ol');
                entry.senses.slice(0, 2).forEach((sense) => senses.append(make('li', '', sense.gloss)));
                card.append(senses);
                if (entry.synonyms.length) {
                    card.append(make('p', 'muted', format(strings.synonyms, entry.synonyms.slice(0, 5).join(', '))));
                }
            });
            box.append(card);
            return result;
        }

        /**
         * Counts a use for the anonymous course statistics, once per page and feature.
         *
         * @param {string} feature tts or study.
         * @returns {void}
         */
        countUse(feature) {
            if (!this.site || !this.config || this.counted[feature]) {
                return;
            }
            this.counted[feature] = true;
            this.site.write('local_readassist_record_usage', {contextid: this.config.contextid, feature, count: 1})
                .catch(() => null);
        }

        /**
         * Tells screen reader users about a change.
         *
         * @param {string} message Message.
         * @returns {void}
         */
        announce(message) {
            this.el.live.textContent = '';
            setTimeout(() => {
                this.el.live.textContent = message;
            }, 50);
        }

        /**
         * Looks at the page again, for example after a setting changed.
         *
         * @returns {void}
         */
        refresh() {
            this.applyDisplay();
            this.queuePage();
        }

        /**
         * Removes the player, its listeners and anything it added to the page.
         *
         * @returns {void}
         */
        destroy() {
            this.pageToken++;
            clearTimeout(this.pageTimer);
            clearTimeout(this.jumpTimer);
            this.reader.stop();
            this.listeners.forEach(([target, type, handler, options]) => target.removeEventListener(type, handler, options));
            document.body.classList.remove('local-readassist-app-spacing');
            this.host.remove();
            this.tint.remove();
            this.pageStyle.remove();
        }
    }

    if (window.localReadassistApp) {
        window.localReadassistApp.destroy();
    }
    window.localReadassistApp = new Player();
    return window.localReadassistApp;
}
