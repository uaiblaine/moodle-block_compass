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

/**
 * The calendar strip's cache entry: the five hit conditions and the opened days.
 *
 * @package    block_compass
 * @category   test
 * @copyright  2026 Anderson Blaine
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace block_compass\local;

use advanced_testcase;
use block_compass\local\calendar\strip;
use core_cache\cache;
use PHPUnit\Framework\Attributes\CoversClass;

/**
 * An entry is served only for the same sign-in, first day, timezone and within the TTL (ADR-014 decision 8).
 *
 * @package    block_compass
 * @category   test
 * @copyright  2026 Anderson Blaine
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[CoversClass(calendar_cache::class)]
#[CoversClass(strip::class)]
final class calendar_cache_test extends advanced_testcase {
    /**
     * Each hit condition alone turns a fresh entry stale; all five together keep it fresh.
     *
     * The first assertion is the control: the entry as built is served up to the last second of
     * the TTL, so every false that follows is the one condition that changed.
     *
     * @return void
     */
    public function test_each_hit_condition_alone_makes_an_entry_stale(): void {
        $now = 1760000000;
        $entry = calendar_cache::entry(['views' => []], ['courses' => []], 42, '2026-10-03', 'America/Sao_Paulo', $now);

        $tz = 'America/Sao_Paulo';
        $this->assertTrue(calendar_cache::is_fresh($entry, '2026-10-03', $tz, 42, $now + calendar_cache::TTL - 1, 'core', 'en'));
        $this->assertFalse(calendar_cache::is_fresh($entry, '2026-10-03', $tz, 43, $now, 'core', 'en'), 'another sign-in');
        $this->assertFalse(calendar_cache::is_fresh($entry, '2026-10-04', $tz, 42, $now, 'core', 'en'), 'the day turned');
        $this->assertFalse(calendar_cache::is_fresh($entry, '2026-10-03', 'UTC', 42, $now, 'core', 'en'), 'another timezone');
        $this->assertFalse(
            calendar_cache::is_fresh($entry, '2026-10-03', $tz, 42, $now + calendar_cache::TTL, 'core', 'en'),
            'too old'
        );

        $this->assertFalse(
            calendar_cache::is_fresh($entry, '2026-10-03', $tz, 42, $now, 'tracker', 'en'),
            'another grading source'
        );
        $this->assertFalse(calendar_cache::is_fresh($entry, '2026-10-03', $tz, 42, $now, 'core', 'pt_br'), 'another language');

        unset($entry['lang']);
        $this->assertFalse(
            calendar_cache::is_fresh($entry, '2026-10-03', $tz, 42, $now, 'core', 'en'),
            'an entry with no language'
        );

        unset($entry['sets']);
        $this->assertFalse(
            calendar_cache::is_fresh($entry, '2026-10-03', $tz, 42, $now, 'core', 'en'),
            'an entry of another shape'
        );
    }

    /**
     * An entry built under another grading source is rebuilt, and the rebuild records the current one.
     *
     * The entry is rewritten to say it was built under the ledger, which is what a build before an
     * admin flipped calendar_grading would have stored (the ledger plugin need not be installed).
     * The control: the same entry, recording the current source, is served as it is. Reading the
     * source costs no database read (config is cached), so the budgets are unchanged.
     *
     * The setting is pinned to core's count: with its default, the source is the ledger wherever
     * block_feedback_tracker is installed (grading::tracker_active()), and the test would depend
     * on what the site has rather than on the entry it rewrites.
     *
     * @return void
     */
    public function test_an_entry_built_under_another_grading_source_is_rebuilt(): void {
        $this->resetAfterTest();
        set_config('calendar_grading', 'core', 'block_compass');
        cache::make('block_compass', 'calendarstrip')->purge();
        $user = $this->getDataGenerator()->create_user();
        $this->setUser($user);
        $tz = \core_date::get_user_timezone_object();
        $now = time();
        $userid = (int) $user->id;

        $first = strip::entry($userid, $now, 100, $tz);
        $this->assertSame('core', $first['grading'], 'calendar_grading is core: core counts');
        $this->assertFalse(strip::counts($userid, $now + 60, 100, $tz)['grading']);
        $this->assertSame($now, strip::entry($userid, $now + 60, 100, $tz)['built'], 'control: same source, served');

        $first['grading'] = 'tracker';
        calendar_cache::set($userid, $first);
        $rebuilt = strip::entry($userid, $now + 120, 100, $tz);
        $this->assertSame($now + 120, $rebuilt['built'], 'another source, rebuilt');
        $this->assertSame('core', $rebuilt['grading']);

        $rebuilt['grading'] = 'tracker';
        calendar_cache::set($userid, $rebuilt);
        $this->assertFalse(strip::counts($userid, $now + 180, 100, $tz)['grading'], 'counts follow the rebuilt entry');
    }

    /**
     * An entry, and the days opened in it, built in one language are rebuilt when the language changes.
     *
     * The payload and the days hold localised text, so serving them after the user switched language
     * would show the old one until the TTL ran out. The control: the same language reuses the entry
     * and its day. The language is forced through $SESSION->forcelang, which current_language()
     * returns without asking whether the pack is installed.
     *
     * @return void
     */
    public function test_an_entry_built_in_another_language_is_rebuilt(): void {
        global $SESSION;
        $this->resetAfterTest();
        cache::make('block_compass', 'calendarstrip')->purge();
        $user = $this->getDataGenerator()->create_user();
        $this->setUser($user);
        $SESSION->forcelang = 'en';
        $tz = \core_date::get_user_timezone_object();
        $now = time();
        $userid = (int) $user->id;

        $first = strip::entry($userid, $now, 100, $tz);
        $this->assertSame('en', $first['lang'], 'the entry records the language it was built in');
        calendar_cache::set_day($userid, $first, calendar_cache::day_key('learning', $first['payload']['today']), ['items' => []]);

        $again = strip::entry($userid, $now + 60, 100, $tz);
        $this->assertSame($now, $again['built'], 'control: same language, served');
        $this->assertArrayHasKey('learning_' . $first['payload']['today'], $again['days']);

        $SESSION->forcelang = 'pt_br';
        $rebuilt = strip::entry($userid, $now + 120, 100, $tz);
        $this->assertSame($now + 120, $rebuilt['built'], 'another language, rebuilt');
        $this->assertSame('pt_br', $rebuilt['lang']);
        $this->assertSame([], $rebuilt['days'], 'the days opened in the old language are dropped');

        $this->assertSame($now + 120, strip::entry($userid, $now + 180, 100, $tz)['built'], 'the rebuild is served in turn');
    }

    /**
     * Through strip::entry(): a second call in the same sign-in is the cached entry, a new sign-in
     * rebuilds it and drops the days opened under the old one.
     *
     * @return void
     */
    public function test_a_new_sign_in_rebuilds_the_entry_and_forgets_its_days(): void {
        $this->resetAfterTest();
        cache::make('block_compass', 'calendarstrip')->purge();
        $user = $this->getDataGenerator()->create_user();
        $this->setUser($user);
        $tz = \core_date::get_user_timezone_object();
        $now = time();
        $userid = (int) $user->id;

        $first = strip::entry($userid, $now, 100, $tz);
        $this->assertSame(100, $first['signin']);
        $this->assertSame([], $first['days']);
        calendar_cache::set_day($userid, $first, calendar_cache::day_key('learning', $first['payload']['today']), ['items' => []]);

        $again = strip::entry($userid, $now + 60, 100, $tz);
        $this->assertSame($now, $again['built'], 'the same sign-in is served from the cache');
        $this->assertArrayHasKey('learning_' . $first['payload']['today'], $again['days']);

        $rebuilt = strip::entry($userid, $now + 60, 101, $tz);
        $this->assertSame(101, $rebuilt['signin']);
        $this->assertSame($now + 60, $rebuilt['built']);
        $this->assertSame([], $rebuilt['days']);
        $this->assertSame($rebuilt, calendar_cache::get($userid));
    }

    /**
     * A miss is false, and delete() drops one user's entry only.
     *
     * @return void
     */
    public function test_delete_drops_one_users_entry(): void {
        $this->resetAfterTest();
        cache::make('block_compass', 'calendarstrip')->purge();

        $this->assertFalse(calendar_cache::get(7));
        foreach ([7, 8] as $userid) {
            $entry = calendar_cache::entry([], [], 1, '2026-10-03', 'UTC', 1760000000, mark: calendar_cache::begin($userid));
            calendar_cache::set($userid, $entry);
        }
        calendar_cache::delete(7);

        $this->assertFalse(calendar_cache::get(7));
        $this->assertNotFalse(calendar_cache::get(8));
    }

    /**
     * An entry is refused from its until on, and under another capability generation (audit 2026-12-06).
     *
     * The control is the same entry one second before its until, under the generation it recorded; an until of 0
     * (no enrolment instant ahead) never refuses; an entry stored before either key existed is refused.
     *
     * @return void
     */
    public function test_until_and_the_capability_generation_make_an_entry_stale(): void {
        $this->resetAfterTest();
        $now = 1760000000;
        $tz = 'UTC';
        $make = fn(int $until): array => calendar_cache::entry(
            ['views' => []],
            ['courses' => []],
            42,
            '2026-10-03',
            $tz,
            $now,
            null,
            null,
            'core',
            'en',
            null,
            null,
            $until,
            capability_generation::current()
        );
        $entry = $make($now + 600);

        $this->assertTrue(calendar_cache::is_fresh($entry, '2026-10-03', $tz, 42, $now + 599, 'core', 'en'), 'Control.');
        $this->assertFalse(calendar_cache::is_fresh($entry, '2026-10-03', $tz, 42, $now + 600, 'core', 'en'), 'At its until.');
        $this->assertTrue(calendar_cache::is_fresh($make(0), '2026-10-03', $tz, 42, $now + 600, 'core', 'en'), 'No until.');

        capability_generation::write();
        $this->assertFalse(calendar_cache::is_fresh($entry, '2026-10-03', $tz, 42, $now, 'core', 'en'), 'Another generation.');
        $current = $make($now + 600);
        $this->assertTrue(calendar_cache::is_fresh($current, '2026-10-03', $tz, 42, $now, 'core', 'en'), 'Control: built now.');

        unset($current['until']);
        $this->assertFalse(calendar_cache::is_fresh($current, '2026-10-03', $tz, 42, $now, 'core', 'en'), 'No until key.');
        $current = $make($now + 600);
        unset($current['capgen']);
        $this->assertFalse(calendar_cache::is_fresh($current, '2026-10-03', $tz, 42, $now, 'core', 'en'), 'No generation key.');
    }

    /**
     * until is the first start or end of any enrolment row after the build instant, both directions; 0 for none.
     *
     * @return void
     */
    public function test_until_is_the_first_enrolment_instant_after_the_build(): void {
        $now = 1760000000;
        $row = fn(int $start, int $end): array => [
            inventory::COURSEID => 1,
            inventory::TIMESTART => $start,
            inventory::TIMEEND => $end,
        ];

        $this->assertSame(0, strip::until(['rows' => []], $now));
        $this->assertSame(0, strip::until(['rows' => [1 => $row(0, 0), 2 => $row($now - 10, $now)]], $now), 'Past or now only.');
        $this->assertSame($now + 50, strip::until(['rows' => [
            1 => $row(0, $now + 90),
            2 => $row($now + 50, 0),
            3 => $row($now - 5, $now + 70),
        ]], $now), 'A start ahead counts as an end does.');
        $this->assertSame($now + 70, strip::until(['rows' => [1 => $row(0, $now + 90), 3 => $row($now - 5, $now + 70)]], $now));
    }
}
