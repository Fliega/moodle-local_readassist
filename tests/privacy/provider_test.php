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

namespace local_readassist\privacy;

use context_system;
use core_privacy\local\metadata\collection;
use core_privacy\local\request\writer;
use core_privacy\tests\provider_testcase;
use local_readassist\policy\resolver;

#[\PHPUnit\Framework\Attributes\CoversClass(provider::class)]
/**
 * Tests for the privacy provider.
 *
 * @package    local_readassist
 * @author     Fliega
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \local_readassist\privacy\provider
 */
final class provider_test extends provider_testcase {
    /**
     * The reading language preference is the only personal data described.
     *
     * @return void
     */
    public function test_get_metadata(): void {
        $items = provider::get_metadata(new collection('local_readassist'))->get_collection();
        $this->assertCount(1, $items);
        $this->assertSame(resolver::PREF_LANG, reset($items)->get_name());
    }

    /**
     * The reading language preference is exported when set.
     *
     * @return void
     */
    public function test_export_user_preferences(): void {
        $this->resetAfterTest();
        $user = $this->getDataGenerator()->create_user();
        $other = $this->getDataGenerator()->create_user();
        set_user_preference(resolver::PREF_LANG, 'de', $user);

        provider::export_user_preferences((int)$other->id);
        $this->assertFalse(writer::with_context(context_system::instance())->has_any_data());

        provider::export_user_preferences((int)$user->id);
        $prefs = writer::with_context(context_system::instance())->get_user_preferences('local_readassist');
        $this->assertSame('de', $prefs->{resolver::PREF_LANG}->value);
    }
}
