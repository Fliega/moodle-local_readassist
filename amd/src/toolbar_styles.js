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
 * Highlights of the spoken sentence and word, of bionic reading and of jump targets, added to the page itself because
 * highlights belong to the page text. Bionic reading draws the first letters stronger with a hairline text shadow,
 * since highlights cannot change the font weight.
 *
 * @type {string}
 */
export const pageStyles = `
::highlight(readassist-bionic) {
    color: var(--bs-emphasis-color, currentColor);
    text-shadow: .03em 0 0 currentColor, -.01em 0 0 currentColor;
}
::highlight(readassist-jump) {
    background-color: rgba(255, 193, 7, .45);
    background-color: color-mix(in srgb, var(--bs-warning, #ffc107) 45%, transparent);
}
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
    ::highlight(readassist-jump) { background-color: Mark; color: MarkText; }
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
    --ra-accent-fg: #ffffff;
    --ra-link: var(--bs-link-color, var(--ra-accent));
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
    position: fixed; z-index: var(--ra-z); inset-block-end: calc(16px + var(--ra-lift, 0px)); inset-inline-start: 16px;
    background: var(--ra-glass); color: var(--ra-fg);
    border: 1px solid var(--ra-border); border-radius: var(--ra-radius); box-shadow: var(--ra-shadow);
    -webkit-backdrop-filter: blur(16px); backdrop-filter: blur(16px);
}
.ra-launcher {
    display: inline-flex; align-items: center; gap: 8px; padding-block: 8px; padding-inline: 10px 14px; font-weight: 600;
}
/* Below the drawers of Boost that lie over the page on phones (from 1020), above those beside the page (1015). */
.ra-launcher { z-index: 1018; }
.ra-launcher:hover { border-color: var(--ra-accent); }
.ra-launcher { inset-inline-start: calc(16px + var(--ra-shift, 0px)); }
.ra-launcher.ra-end { inset-inline: auto 16px; }
.ra-launcher.ra-compact { padding: 9px; }
.ra-compact > span, .ra-compact > .ra-kbd {
    position: absolute; width: 1px; height: 1px; margin: -1px; padding: 0; overflow: hidden;
    clip: rect(0 0 0 0); white-space: nowrap; border: 0;
}
.ra-launcher.ra-away { opacity: 0; pointer-events: none; }
.ra-kbd, .ra-badge {
    font-size: 11px; font-weight: 700; padding: 2px 8px; border-radius: var(--ra-radius);
    background: var(--ra-surface); color: var(--ra-muted); border: 1px solid var(--ra-border); white-space: nowrap;
}
.ra-capsule {
    display: flex; align-items: center; gap: 6px; padding-block: 6px; padding-inline: 6px 8px;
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
    inset-inline: 0; margin-inline: auto; width: max-content; max-width: calc(100vw - 32px);
    inset-block-end: calc(84px + var(--ra-lift, 0px));
    padding: 6px 14px; font-size: 13px; font-weight: 700;
}
.ra-previewbar {
    inset-block-end: auto; inset-block-start: 12px; inset-inline: 0; margin-inline: auto; width: max-content;
    max-width: calc(100vw - 32px); display: flex; align-items: center; gap: 10px; padding-block: 6px;
    padding-inline: 14px 6px; font-size: 13px; font-weight: 600;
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
.ra-syl { color: var(--ra-link); }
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
.ra-check, .ra-switch {
    display: flex; align-items: center; gap: 8px; min-height: 24px; margin: 6px 0; font-size: 14px; cursor: pointer;
}
.ra-check input, .ra-switch input { width: 18px; height: 18px; margin: 0; accent-color: var(--ra-accent); }
.ra-actions { display: flex; flex-wrap: wrap; align-items: center; justify-content: space-between; gap: 12px; }
.ra-primary {
    border: 0; border-radius: 10px; padding: 9px 18px; font-weight: 700;
    background: var(--ra-accent); color: var(--ra-accent-fg);
}
.ra-primary:disabled { opacity: .6; cursor: default; }
.ra-foot { margin: 20px 0 0; font-size: 14px; }
.ra-foot a { display: inline-block; padding-block: 4px; color: var(--ra-link); }
.ra-study .ra-context { margin-bottom: 10px; }
.ra-tabs { display: flex; gap: 2px; margin: 0 0 14px; border-bottom: 1px solid var(--ra-border); }
.ra-tab {
    flex: 1 1 auto; border: 0; border-bottom: 3px solid transparent; background: transparent; padding: 8px 6px;
    font-size: 13px; font-weight: 700; color: var(--ra-muted); margin-bottom: -1px;
}
.ra-tab:hover { color: var(--ra-fg); }
.ra-tab[aria-selected="true"] { color: var(--ra-link); border-bottom-color: var(--ra-accent); }
.ra-note-muted { margin: 0 0 12px; font-size: 13px; color: var(--ra-muted); }
.ra-points, .ra-cards, .ra-outline { list-style: none; margin: 0; padding: 0; display: grid; gap: 8px; }
.ra-point {
    display: block; width: 100%; text-align: start; padding: 10px 12px; border-radius: 10px;
    border: 1px solid var(--ra-border); background: var(--ra-surface);
}
.ra-point:hover { border-color: var(--ra-accent); }
.ra-point-label { display: block; font-size: 11px; font-weight: 800; letter-spacing: .04em; text-transform: uppercase;
    color: var(--ra-link); margin-bottom: 2px; }
.ra-point-text { display: block; font-size: 14px; }
.ra-card {
    display: flex; align-items: flex-start; gap: 8px; padding: 10px 8px 10px 12px; border-radius: 10px;
    border: 1px solid var(--ra-border);
}
.ra-card-text { flex: 1 1 auto; min-width: 0; display: grid; gap: 2px; font-size: 14px; }
.ra-card-detail, .ra-card-context { font-size: 12px; color: var(--ra-muted); }
.ra-card-context { font-style: italic; }
.ra-export { display: flex; flex-wrap: wrap; gap: 8px; margin-top: 14px; }
.ra-secondary {
    border: 1px solid var(--ra-border); border-radius: 10px; padding: 8px 16px; font-weight: 700;
    background: var(--ra-surface);
}
.ra-secondary:hover { border-color: var(--ra-accent); }
.ra-outline { gap: 2px; }
.ra-outline-link {
    display: block; width: 100%; text-align: start; border: 0; background: transparent; padding: 6px 8px;
    border-radius: 8px; font-size: 14px;
}
.ra-outline-link:hover { background: var(--ra-surface); }
.ra-level-0 .ra-outline-link { font-weight: 700; }
.ra-level-1 { padding-inline-start: 14px; }
.ra-level-2 { padding-inline-start: 28px; }
.ra-level-3 { padding-inline-start: 42px; }
.ra-font-atkinson { font-family: "readassist-atkinson", system-ui, sans-serif; }
.ra-font-opendyslexic { font-family: "readassist-opendyslexic", system-ui, sans-serif; }
.ra-tints { margin-top: 14px; }
.ra-swatches { display: flex; flex-wrap: wrap; gap: 8px; }
.ra-swatch {
    width: 34px; height: 34px; border-radius: 50%; border: 1px solid var(--ra-border); cursor: pointer;
    background: var(--ra-tint, var(--ra-bg));
}
.ra-swatch[data-tint="none"] {
    background: linear-gradient(135deg, var(--ra-bg) 45%, var(--ra-muted) 45%, var(--ra-muted) 55%, var(--ra-bg) 55%);
}
.ra-mode-input:checked + .ra-swatch { box-shadow: 0 0 0 2px var(--ra-bg), 0 0 0 4px var(--ra-accent); }
.ra-mode-input:focus-visible + .ra-swatch { outline: 3px solid var(--ra-accent); outline-offset: 4px; }
[data-tint="cream"] { --ra-tint: #fff4d6; }
[data-tint="peach"] { --ra-tint: #ffe1c8; }
[data-tint="rose"] { --ra-tint: #ffd9e2; }
[data-tint="mint"] { --ra-tint: #d9f5e3; }
[data-tint="aqua"] { --ra-tint: #d4f1f7; }
[data-tint="lavender"] { --ra-tint: #e7defe; }
[data-tint="grey"] { --ra-tint: #e3e3e3; }
.ra-tint {
    position: fixed; inset: 0; z-index: calc(var(--ra-z) - 2); pointer-events: none;
    background: var(--ra-tint); mix-blend-mode: multiply;
}
.ra-noise, .ra-rsvp-row { margin-top: 10px; }
.ra-range { display: flex; align-items: center; gap: 10px; font-size: 13px; color: var(--ra-muted); }
.ra-range input { flex: 1 1 auto; accent-color: var(--ra-accent); }
.ra-noise .ra-range { padding-inline-start: 26px; }
.ra-rsvp {
    position: fixed; inset: 0; z-index: calc(var(--ra-z) + 4); display: flex; align-items: center; justify-content: center;
    padding: 16px; background: rgba(0, 0, 0, .45);
}
.ra-rsvp-card {
    width: min(40rem, 100%); padding: 16px 20px 18px; border-radius: 18px; background: var(--ra-bg);
    color: var(--ra-fg); border: 1px solid var(--ra-border); box-shadow: var(--ra-shadow);
}
.ra-rsvp-stage {
    display: grid; grid-template-columns: 1fr auto 1fr; align-items: baseline; margin: 28px 0 18px;
    font-size: clamp(28px, 6vw, 48px); font-weight: 600; line-height: 1.2; white-space: pre;
    border-block: 1px solid var(--ra-border); padding: 22px 0; position: relative;
}
.ra-rsvp-stage::before {
    content: ""; position: absolute; inset-block-start: 0; inset-inline-start: 50%; width: 2px; height: 10px;
    background: var(--ra-accent);
}
.ra-rsvp-before { text-align: end; overflow: hidden; }
.ra-rsvp-focus { color: var(--bs-danger, #ca3120); }
.ra-rsvp-after { text-align: start; overflow: hidden; }
.ra-rsvp-progress { height: 4px; border-radius: 2px; background: var(--ra-surface); overflow: hidden; }
.ra-rsvp-progress i { display: block; height: 100%; width: 0; background: var(--ra-accent); }
.ra-rsvp-status { margin: 6px 0 12px; font-size: 12px; color: var(--ra-muted); text-align: center; }
.ra-rsvp-controls { display: flex; align-items: center; gap: 12px; }
.ra-rsvp .ra-icon-play { display: block; }
.ra-rsvp.ra-running .ra-icon-play { display: none; }
.ra-rsvp.ra-running .ra-icon-pause { display: block; }
.ra-wpm { flex: 1 1 auto; }
.ra-wpm span { min-width: 9rem; }
.ra-rsvp .ra-note-muted { margin: 12px 0 0; font-size: 12px; }
.ra-spot { position: fixed; inset: 0; z-index: calc(var(--ra-z) - 1); pointer-events: none; }
.ra-spot-shade {
    position: absolute; inset-inline: 0; background: rgba(0, 0, 0, .42); transition: height .15s ease, top .15s ease;
}
.ra-spot-shade:first-child { top: 0; }
@media (max-width: 575.98px) {
    .ra-capsule { inset-inline-end: 16px; }
    .ra-status { min-width: 0; flex: 1 1 8rem; }
    .ra-wave, .ra-kbd { display: none; }
    .ra-wpm span { min-width: 0; }
}
@media (prefers-reduced-motion: reduce) {
    *, *::before, *::after { animation: none !important; transition: none !important; }
}
@media (forced-colors: active) {
    .ra-launcher, .ra-capsule, .ra-popover, .ra-drawer, .ra-selbar, .ra-rsvp-card { border: 1px solid CanvasText; }
    .ra-tint { display: none; }
    .ra-tab[aria-selected="true"] { border-bottom-color: Highlight; }
    .ra-play, .ra-primary { border: 1px solid ButtonText; }
}
`;
