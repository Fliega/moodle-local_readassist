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
 * Styles of the reading toolbar, applied inside its shadow root, and of the highlights it paints in the page.
 *
 * Colours come from the theme's Bootstrap variables, which reach the shadow root through the host element, so the
 * toolbar follows the light and dark colour modes of the theme. Fallbacks cover themes without them.
 *
 * @module     local_readassist/toolbar_styles
 * @author     Fliega
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

/**
 * Highlights of the spoken sentence and word, added to the page itself because highlights belong to the page text.
 *
 * @type {string}
 */
export const pageStyles = `
::highlight(readassist-sentence) {
    background-color: rgba(15, 108, 191, .14);
    background-color: color-mix(in srgb, var(--bs-primary, #0f6cbf) 16%, transparent);
}
::highlight(readassist-word) {
    background-color: rgba(15, 108, 191, .38);
    background-color: color-mix(in srgb, var(--bs-primary, #0f6cbf) 40%, transparent);
}
@media (forced-colors: active) {
    ::highlight(readassist-sentence) { background-color: Highlight; color: HighlightText; }
    ::highlight(readassist-word) { background-color: Mark; color: MarkText; }
}
`;

/**
 * Styles of the toolbar itself.
 *
 * @type {string}
 */
export const toolbarStyles = `
:host {
    --ra-fg: var(--bs-body-color, #1d2125);
    --ra-bg: var(--bs-body-bg, #ffffff);
    --ra-muted: var(--bs-secondary-color, #5c6670);
    --ra-border: var(--bs-border-color, #dee2e6);
    --ra-surface: var(--bs-tertiary-bg, #f5f6f7);
    --ra-accent: var(--bs-primary, var(--primary, #0f6cbf));
    --ra-accent-fg: var(--bs-white, #ffffff);
    --ra-warn-bg: var(--bs-warning-bg-subtle, #fff3cd);
    --ra-warn-fg: var(--bs-warning-text-emphasis, #664d03);
    --ra-danger-bg: var(--bs-danger-bg-subtle, #f8d7da);
    --ra-danger-fg: var(--bs-danger-text-emphasis, #58151c);
    --ra-glass: color-mix(in srgb, var(--ra-bg) 86%, transparent);
    --ra-shadow: 0 12px 32px rgba(0, 0, 0, .22);
    --ra-radius: 999px;
    --ra-z: 1040;
    all: initial;
    font-family: var(--bs-body-font-family, system-ui, -apple-system, "Segoe UI", Roboto, sans-serif);
    font-size: 15px;
    line-height: 1.4;
    color: var(--ra-fg);
}
*, *::before, *::after { box-sizing: border-box; }
[hidden] { display: none !important; }
button, input { font: inherit; color: inherit; }
button { cursor: pointer; }
:focus-visible { outline: 3px solid var(--ra-accent); outline-offset: 2px; }
.ra-vh {
    position: absolute; width: 1px; height: 1px; margin: -1px; padding: 0; overflow: hidden;
    clip: rect(0 0 0 0); white-space: nowrap; border: 0;
}
.ra-icon { width: 20px; height: 20px; fill: currentColor; flex: none; }
.ra-icon .ra-stroke, .ra-icon.ra-stroke, .ra-stroke path {
    fill: none; stroke: currentColor; stroke-width: 2; stroke-linecap: round;
}
.ra-launcher, .ra-capsule, .ra-recenter, .ra-previewbar {
    position: fixed; z-index: var(--ra-z); inset-block-end: 16px; inset-inline-start: 16px;
    background: var(--ra-glass); color: var(--ra-fg);
    border: 1px solid var(--ra-border); border-radius: var(--ra-radius); box-shadow: var(--ra-shadow);
    -webkit-backdrop-filter: blur(16px); backdrop-filter: blur(16px);
}
.ra-launcher {
    display: inline-flex; align-items: center; gap: 8px; padding: 8px 14px 8px 10px; font-weight: 600;
}
.ra-launcher:hover { border-color: var(--ra-accent); }
.ra-kbd, .ra-badge {
    font-size: 11px; font-weight: 700; padding: 2px 8px; border-radius: var(--ra-radius);
    background: var(--ra-surface); color: var(--ra-muted); border: 1px solid var(--ra-border); white-space: nowrap;
}
.ra-capsule {
    display: flex; align-items: center; gap: 6px; padding: 6px 8px 6px 6px;
    max-width: calc(100vw - 32px); flex-wrap: wrap;
}
.ra-btn {
    display: inline-flex; align-items: center; justify-content: center; gap: 4px;
    border: 1px solid transparent; background: transparent; border-radius: var(--ra-radius);
}
.ra-btn:hover { background: var(--ra-surface); }
.ra-btn:disabled { opacity: .45; cursor: default; }
.ra-round { width: 36px; height: 36px; padding: 0; }
.ra-chip {
    height: 32px; padding: 0 12px; font-size: 13px; font-weight: 700;
    background: var(--ra-surface); border-color: var(--ra-border);
}
.ra-voice { max-width: 12rem; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; display: inline-block; }
.ra-btn[aria-pressed="true"], .ra-shield[aria-expanded="true"] {
    background: var(--ra-accent); color: var(--ra-accent-fg);
}
.ra-play {
    position: relative; width: 44px; height: 44px; padding: 0; border: 0; border-radius: 50%;
    background: var(--ra-accent); color: var(--ra-accent-fg);
    display: inline-flex; align-items: center; justify-content: center;
}
.ra-play .ra-icon { width: 22px; height: 22px; position: relative; }
.ra-icon-pause, .ra-playing .ra-icon-play { display: none; }
.ra-playing .ra-icon-pause { display: block; }
.ra-ring { position: absolute; inset: -4px; width: 52px; height: 52px; transform: rotate(-90deg); }
.ra-ring circle { fill: none; stroke-width: 3; }
.ra-ring-track { stroke: transparent; }
.ra-ring-bar {
    stroke: var(--ra-accent); stroke-linecap: round; stroke-dasharray: 125.7; stroke-dashoffset: 125.7;
    transition: stroke-dashoffset .3s ease;
}
.ra-wave { display: inline-flex; align-items: center; gap: 2px; height: 24px; padding: 0 4px; }
.ra-wave i {
    display: block; width: 3px; height: 8px; border-radius: 2px; background: var(--ra-accent);
    opacity: .5; transform-origin: center;
}
.ra-playing .ra-wave i { animation: ra-wave 1s ease-in-out infinite; opacity: 1; }
.ra-playing .ra-wave i:nth-child(2) { animation-delay: -.8s; }
.ra-playing .ra-wave i:nth-child(3) { animation-delay: -.6s; }
.ra-playing .ra-wave i:nth-child(4) { animation-delay: -.4s; }
.ra-playing .ra-wave i:nth-child(5) { animation-delay: -.2s; }
@keyframes ra-wave { 0%, 100% { transform: scaleY(.6); } 50% { transform: scaleY(2.6); } }
.ra-status { display: flex; flex-direction: column; min-width: 8rem; max-width: 18rem; padding: 0 6px; }
.ra-title, .ra-subtitle { overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
.ra-title { font-size: 13px; font-weight: 600; }
.ra-subtitle { font-size: 12px; color: var(--ra-muted); }
.ra-badge.ra-examsafe { background: var(--ra-warn-bg); color: var(--ra-warn-fg); border-color: transparent; }
.ra-badge.ra-nogo { background: var(--ra-danger-bg); color: var(--ra-danger-fg); border-color: transparent; }
.ra-recenter {
    inset-inline-start: 50%; transform: translateX(-50%); inset-block-end: 84px;
    padding: 6px 14px; font-size: 13px; font-weight: 700;
}
.ra-previewbar {
    inset-block-end: auto; inset-block-start: 12px; inset-inline-start: 50%; transform: translateX(-50%);
    display: flex; align-items: center; gap: 10px; padding: 6px 6px 6px 14px; font-size: 13px; font-weight: 600;
    background: var(--ra-warn-bg); color: var(--ra-warn-fg);
}
.ra-selbar {
    position: fixed; z-index: calc(var(--ra-z) + 1); display: flex; overflow: hidden;
    background: var(--ra-fg); color: var(--ra-bg); border-radius: var(--ra-radius); box-shadow: var(--ra-shadow);
}
.ra-selbtn { border: 0; background: transparent; padding: 7px 14px; font-size: 13px; font-weight: 700; }
.ra-selbtn + .ra-selbtn { border-inline-start: 1px solid color-mix(in srgb, var(--ra-bg) 30%, transparent); }
.ra-selbtn:hover { background: color-mix(in srgb, var(--ra-bg) 18%, transparent); }
.ra-popover {
    position: fixed; z-index: calc(var(--ra-z) + 2); width: min(26rem, calc(100vw - 24px));
    max-height: min(28rem, calc(100vh - 24px)); overflow: auto;
    background: var(--ra-bg); color: var(--ra-fg); border: 1px solid var(--ra-border);
    border-radius: 14px; box-shadow: var(--ra-shadow); padding: 14px 16px 16px;
}
.ra-popover-head, .ra-drawer-head { display: flex; align-items: center; justify-content: space-between; gap: 8px; }
.ra-popover-title { margin: 0; font-size: 22px; font-weight: 800; line-height: 1.2; }
.ra-popover-title:focus { outline: none; }
.ra-syl { color: var(--ra-accent); }
.ra-syl-alt { color: var(--ra-fg); }
.ra-dot { color: var(--ra-muted); padding: 0 1px; }
.ra-meta { display: flex; flex-wrap: wrap; align-items: center; gap: 6px; margin: 8px 0 4px; }
.ra-ipa { font-family: ui-monospace, SFMono-Regular, Menlo, Consolas, monospace; color: var(--ra-muted); }
.ra-pos { font-size: 12px; font-weight: 700; padding: 2px 8px; border-radius: var(--ra-radius); background: var(--ra-surface); }
.ra-entry + .ra-entry { margin-top: 12px; padding-top: 12px; border-top: 1px solid var(--ra-border); }
.ra-senses { margin: 6px 0 0; padding-inline-start: 1.25rem; }
.ra-senses li + li { margin-top: 4px; }
.ra-example { display: block; color: var(--ra-muted); font-style: italic; font-size: 13px; }
.ra-related { margin: 8px 0 0; font-size: 13px; color: var(--ra-muted); }
.ra-msg { margin: 8px 0 0; color: var(--ra-muted); }
.ra-drawer {
    position: fixed; z-index: calc(var(--ra-z) + 3); inset-block: 0; inset-inline-end: 0;
    width: min(24rem, 100vw); overflow: auto; padding: 16px 18px 24px;
    background: var(--ra-bg); color: var(--ra-fg); border-inline-start: 1px solid var(--ra-border);
    box-shadow: var(--ra-shadow);
}
.ra-drawer-title { margin: 0; font-size: 18px; font-weight: 700; }
.ra-drawer-title:focus { outline: none; }
.ra-context { margin: 4px 0 14px; color: var(--ra-muted); font-size: 14px; }
.ra-label { display: block; margin: 0 0 6px; padding: 0; font-size: 12px; font-weight: 700; letter-spacing: .04em;
    text-transform: uppercase; color: var(--ra-muted); }
.ra-cascade { list-style: none; margin: 0 0 8px; padding: 0; display: flex; flex-wrap: wrap; gap: 4px; font-size: 13px; }
.ra-cascade li {
    padding: 3px 10px; border-radius: var(--ra-radius); background: var(--ra-surface); border: 1px solid var(--ra-border);
}
.ra-cascade li.ra-current { border-color: var(--ra-accent); font-weight: 700; }
.ra-effective { margin: 0 0 16px; font-size: 14px; }
.ra-fieldset { border: 0; margin: 0 0 16px; padding: 0; }
.ra-modes { display: grid; gap: 6px; }
.ra-mode-input { position: absolute; opacity: 0; width: 1px; height: 1px; }
.ra-mode {
    display: block; padding: 9px 12px; border: 1px solid var(--ra-border); border-radius: 10px; cursor: pointer;
    font-size: 14px; font-weight: 600;
}
.ra-mode-input:checked + .ra-mode { border-color: var(--ra-accent); box-shadow: inset 0 0 0 1px var(--ra-accent);
    background: color-mix(in srgb, var(--ra-accent) 10%, transparent); }
.ra-mode-input:focus-visible + .ra-mode { outline: 3px solid var(--ra-accent); outline-offset: 2px; }
.ra-mode-input:disabled + .ra-mode { opacity: .45; cursor: default; }
.ra-note { margin: 8px 0 0; font-size: 13px; color: var(--ra-warn-fg); background: var(--ra-warn-bg);
    padding: 6px 10px; border-radius: 8px; }
.ra-check, .ra-switch { display: flex; align-items: center; gap: 8px; margin: 6px 0; font-size: 14px; cursor: pointer; }
.ra-check input, .ra-switch input { width: 18px; height: 18px; margin: 0; accent-color: var(--ra-accent); }
.ra-actions { display: flex; flex-wrap: wrap; align-items: center; justify-content: space-between; gap: 12px; }
.ra-primary {
    border: 0; border-radius: 10px; padding: 9px 18px; font-weight: 700;
    background: var(--ra-accent); color: var(--ra-accent-fg);
}
.ra-primary:disabled { opacity: .6; cursor: default; }
.ra-foot { margin: 20px 0 0; font-size: 14px; }
.ra-foot a { color: var(--ra-accent); }
.ra-spot { position: fixed; inset: 0; z-index: calc(var(--ra-z) - 1); pointer-events: none; }
.ra-spot-shade {
    position: absolute; inset-inline: 0; background: rgba(0, 0, 0, .42); transition: height .15s ease, top .15s ease;
}
.ra-spot-shade:first-child { top: 0; }
@media (max-width: 575.98px) {
    .ra-capsule { inset-inline-end: 16px; }
    .ra-status { min-width: 0; flex: 1 1 8rem; }
    .ra-wave, .ra-kbd { display: none; }
}
@media (prefers-reduced-motion: reduce) {
    *, *::before, *::after { animation: none !important; transition: none !important; }
}
@media (forced-colors: active) {
    .ra-launcher, .ra-capsule, .ra-popover, .ra-drawer, .ra-selbar { border: 1px solid CanvasText; }
    .ra-play, .ra-primary { border: 1px solid ButtonText; }
}
`;
