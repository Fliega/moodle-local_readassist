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
 * ReadAssist page of the Moodle App menu: the player settings of this device.
 *
 * The app runs this with the page component as this, so the values below are what the template binds to.
 *
 * @author     Fliega
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

(function(page) {
    'use strict';

    var prefix = 'local_readassist_app_';
    var load = function(name, fallback) {
        try {
            var value = window.localStorage.getItem(prefix + name);
            return value === null ? fallback : value;
        } catch (e) {
            return fallback;
        }
    };

    page.canSpeak = typeof window.speechSynthesis !== 'undefined'
        && typeof window.SpeechSynthesisUtterance !== 'undefined';
    page.player = load('player', '1') !== '0';
    page.spacing = load('spacing', '0') === '1';
    page.tint = load('tint', 'none');

    page.saveSetting = function(name, value) {
        try {
            var text = String(value);
            if (typeof value === 'boolean') {
                text = value ? '1' : '0';
            }
            window.localStorage.setItem(prefix + name, text);
        } catch (e) {
            return;
        }
        if (window.localReadassistApp) {
            window.localReadassistApp.refresh();
        }
    };
})(this);
