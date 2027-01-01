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

use advanced_testcase;

#[\PHPUnit\Framework\Attributes\CoversClass(\local_readassist\output\mobile::class)]
/**
 * Tests for the Moodle App support.
 *
 * @package    local_readassist
 * @author     Fliega
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \local_readassist\output\mobile
 */
final class mobile_test extends advanced_testcase {
    /**
     * The handler in db/mobile.php points at methods that exist, and its strings exist.
     *
     * @return void
     */
    public function test_mobile_definition(): void {
        global $CFG;
        $addons = [];
        include($CFG->dirroot . '/local/readassist/db/mobile.php');
        $addon = $addons['local_readassist'];
        foreach ($addon['handlers'] as $handler) {
            $this->assertTrue(method_exists(mobile::class, $handler['method']));
            $this->assertTrue(method_exists(mobile::class, $handler['init']));
        }
        $manager = get_string_manager();
        foreach ($addon['lang'] as [$identifier, $component]) {
            $this->assertTrue($manager->string_exists($identifier, $component), $identifier);
        }
    }

    /**
     * The init method hands over the player with the shared modules and every string it shows.
     *
     * @return void
     */
    public function test_init_loads_player(): void {
        $this->resetAfterTest();
        $this->setUser($this->getDataGenerator()->create_user());
        $response = mobile::mobile_init([]);

        $script = $response['javascript'];
        foreach (['tts_engine', 'study_tools', 'toolbar_styles'] as $module) {
            $this->assertStringContainsString('define("local_readassist/' . $module . '"', $script);
        }
        $this->assertStringContainsString('function startPlayer(app, modules)', $script);
        $this->assertStringEndsWith('}).call(this, this);', $script);
        $this->assertStringNotContainsString('sourceMappingURL', $script);
        $this->assertArrayNotHasKey('disabled', $response);

        $strings = json_decode($response['otherdata']['strings'], true);
        $player = substr($script, strpos($script, 'function startPlayer'));
        preg_match_all('/strings\.([a-z_]+)/', $player, $used);
        $this->assertNotEmpty($used[1]);
        foreach (array_unique($used[1]) as $name) {
            $this->assertArrayHasKey($name, $strings, $name);
            $this->assertNotSame('', $strings[$name], $name);
        }
    }

    /**
     * The player is off when ReadAssist is off for the site.
     *
     * @return void
     */
    public function test_init_disabled_site(): void {
        $this->resetAfterTest();
        $this->setUser($this->getDataGenerator()->create_user());
        set_config('enabled', 0, 'local_readassist');
        $response = mobile::mobile_init([]);
        $this->assertTrue($response['disabled']);
        $this->assertSame('', $response['javascript']);
    }

    /**
     * The menu page offers the player, spacing and tint settings.
     *
     * @return void
     */
    public function test_view(): void {
        $this->resetAfterTest();
        $this->setUser($this->getDataGenerator()->create_user());
        $response = mobile::mobile_view(['userid' => 0]);

        $html = $response['templates'][0]['html'];
        $this->assertSame('main', $response['templates'][0]['id']);
        $this->assertStringContainsString("saveSetting('player', player)", $html);
        $this->assertStringContainsString('<ion-select-option value="lavender">Lavender</ion-select-option>', $html);
        $this->assertStringContainsString("{{ 'plugin.local_readassist.app_intro' | translate }}", $html);
        $this->assertStringContainsString('page.saveSetting', $response['javascript']);
    }
}
