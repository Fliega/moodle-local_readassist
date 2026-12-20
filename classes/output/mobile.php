<?php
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

declare(strict_types=1);

namespace local_readassist\output;

use context_system;
use local_readassist\policy\resolver;

/**
 * Moodle App support: the reading player shown on course and activity pages, and the ReadAssist page in the menu.
 *
 * The player is a script that the app loads when the user logs in. It is built from the same speech and study
 * modules as the browser toolbar, so sentence splitting, voices, pronunciation rules and key points work the same in
 * both. The policy of each course or activity comes from local_readassist_get_reading_config.
 *
 * @package    local_readassist
 * @author     Fliega
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class mobile {
    /** @var string[] Shared modules the player uses, in load order. */
    private const MODULES = ['tts_engine', 'study_tools', 'toolbar_styles'];

    /** @var string[] Strings of the plugin the player shows. */
    private const STRINGS = [
        'app_browser', 'app_browserhint', 'app_display', 'app_hide', 'app_open', 'app_spacing', 'app_tint', 'define',
        'js_badge_examsafe', 'js_dict_error', 'js_dict_loading', 'js_dict_notfound', 'js_finished', 'js_link',
        'js_nosentences', 'js_pause', 'js_play', 'js_point', 'js_position', 'js_ready', 'js_speed', 'js_synonyms',
        'nextsentence', 'points_intro', 'points_none', 'pluginname', 'previoussentence', 'studytools', 'tab_points',
    ];

    /**
     * Start-up of the app: the reading player script.
     *
     * @param array $args Arguments from the app, such as userid and applang.
     * @return array Content response.
     */
    public static function mobile_init(array $args): array {
        $enabled = resolver::get_site_policy()->enabled
            && has_capability('local/readassist:use', context_system::instance());
        if (!$enabled) {
            return ['templates' => [], 'javascript' => '', 'disabled' => true];
        }
        return [
            'templates' => [],
            'javascript' => self::player_script(),
            'otherdata' => ['strings' => json_encode(self::strings(), JSON_UNESCAPED_UNICODE)],
        ];
    }

    /**
     * The ReadAssist page of the app menu: what the player does and the settings of this device.
     *
     * @param array $args Arguments from the app.
     * @return array Content response.
     */
    public static function mobile_view(array $args): array {
        global $OUTPUT;

        $tints = [];
        foreach (toolbar::TINTS as $tint) {
            $tints[] = ['name' => $tint, 'label' => get_string('tint_' . $tint, 'local_readassist')];
        }
        $html = $OUTPUT->render_from_template('local_readassist/mobileapp/main', ['tints' => $tints]);

        return [
            'templates' => [['id' => 'main', 'html' => $html]],
            'javascript' => self::read_file('/js/mobileapp/settings.js'),
        ];
    }

    /**
     * Builds the player script: a small module loader, the shared modules and the player itself.
     *
     * The app runs the script once per login with the handler as this. Everything stays inside one function, so
     * nothing but the player instance is left on window.
     *
     * @return string JavaScript.
     */
    public static function player_script(): string {
        $parts = [
            '(function(app) {',
            '"use strict";',
            'var modules = {};',
            'var define = function(name, deps, factory) {',
            '    var exports = {};',
            '    factory.apply(null, deps.map(function(dep) { return dep === "exports" ? exports : modules[dep]; }));',
            '    modules[name] = exports;',
            '};',
        ];
        foreach (self::MODULES as $module) {
            $parts[] = preg_replace('~\s*//# sourceMappingURL=\S*\s*$~', '', self::read_file("/amd/build/{$module}.min.js"));
            $parts[] = ';';
        }
        $parts[] = self::read_file('/js/mobileapp/player.js');
        $parts[] = 'startPlayer(app, modules);';
        $parts[] = '}).call(this, this);';
        return implode("\n", $parts);
    }

    /**
     * Returns the strings the player shows.
     *
     * @return string[] Name => text.
     */
    public static function strings(): array {
        $strings = [];
        foreach (self::STRINGS as $name) {
            $strings[preg_replace('/^(js|app)_/', '', $name)] = get_string($name, 'local_readassist');
        }
        $strings['close'] = get_string('closebuttontitle');
        foreach (toolbar::TINTS as $tint) {
            $strings['tint_' . $tint] = get_string('tint_' . $tint, 'local_readassist');
        }
        return $strings;
    }

    /**
     * Reads a file of the plugin.
     *
     * @param string $path Path inside the plugin, starting with a slash.
     * @return string Contents, or an empty string when the file cannot be read.
     */
    private static function read_file(string $path): string {
        $contents = @file_get_contents(dirname(__DIR__, 2) . $path);
        return $contents === false ? '' : $contents;
    }
}
