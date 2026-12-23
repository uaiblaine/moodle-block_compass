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
 * An access drop that lands while a request of the same user is running.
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
 * No request brings back an entry another process dropped while it ran.
 *
 * The other process is staged in this one: its delete is sent by the wrappers' own batch call, which deletes
 * the shared entry exactly as another node does, between the moment the running request read or built the
 * entry and the moment it stores it.
 *
 * @package    block_compass
 * @category   test
 * @copyright  2026 Anderson Blaine
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[CoversClass(user_generation::class)]
#[CoversClass(calendar_cache::class)]
#[CoversClass(news_cache::class)]
final class user_generation_test extends advanced_testcase {
    /**
     * Every case starts with both definitions empty.
     *
     * @return void
     */
    protected function setUp(): void {
        parent::setUp();

        $this->resetAfterTest();
        foreach (['calendarstrip', 'news', 'inventory'] as $area) {
            cache::make('block_compass', $area)->purge();
        }
    }

    /**
     * An entry read before a drop and written back after it is a miss, through each writer of the strip's entry.
     *
     * The writers: a day kept in the entry, the entry stored again (the completion of a counted entry and Up
     * next's pruning store it that way). Control, in the same call: with no drop in between the same write is a
     * hit, so what refuses the entry is the drop.
     *
     * @return void
     */
    public function test_an_entry_held_across_a_drop_never_comes_back(): void {
        [$userid, $tz] = $this->learner();
        $now = time();
        $writers = [
            'a day' => fn(array $entry) => calendar_cache::set_day($userid, $entry, 'learning_2026-12-23', ['items' => []]),
            'the entry' => fn(array $entry) => calendar_cache::set($userid, $entry),
        ];
        foreach ($writers as $what => $write) {
            $held = strip::entry($userid, $now, 1, $tz, false);

            $write($held);
            $this->assertNotFalse(calendar_cache::get($userid), $what . ': control, no drop');

            $this->other_process_drops($userid);
            $this->assertFalse(calendar_cache::get($userid), $what . ': control, the drop');
            $write($held);
            $this->assertFalse(calendar_cache::get($userid), $what . ': the dropped entry came back');

            strip::entry($userid, $now, 1, $tz, false);
            $this->assertNotFalse(calendar_cache::get($userid), $what . ': a build after the drop is not kept');
        }
    }

    /**
     * An entry built while the drop lands is a miss: the strip's and the open-courses line's builds.
     *
     * The drop is sent when the build is about to store its answer. The build's own answer is still returned to
     * the request that made it. Control: the next build, with no drop, is kept.
     *
     * @return void
     */
    public function test_an_entry_built_across_a_drop_is_never_served(): void {
        [$userid, $tz] = $this->learner();
        $now = time();
        $builds = [
            'the strip' => [
                fn() => strip::entry($userid, $now, 1, $tz, false),
                fn() => calendar_cache::get($userid),
            ],
            'the open courses' => [
                fn() => news::get($now),
                fn() => news_cache::get($userid),
            ],
        ];
        foreach ($builds as $what => [$build, $read]) {
            $this->drop_before_the_next_store($userid);
            $this->assertNotEmpty($build(), $what);
            \core\di::set(pending_deletes::class, new pending_deletes());
            $this->assertFalse($read(), $what . ': an entry decided before the drop is served');

            $build();
            $this->assertNotFalse($read(), $what . ': control, a build with no drop');
        }
    }

    /**
     * A drop refuses the entries of its own users only, and the deletion of an account refuses its own.
     *
     * @return void
     */
    public function test_a_drop_refuses_only_its_own_users(): void {
        [$userid, $tz] = $this->learner();
        $entry = strip::entry($userid, time(), 1, $tz, false);
        calendar_cache::set($userid + 1, $entry);
        news_cache::set($userid, ['marker' => 1]);
        news_cache::set($userid + 1, ['marker' => 1]);

        calendar_cache::delete($userid);
        news_cache::delete($userid);
        calendar_cache::set($userid, $entry);
        news_cache::set($userid, ['marker' => 1]);

        $this->assertFalse(calendar_cache::get($userid), 'the deleted account\'s strip came back');
        $this->assertFalse(news_cache::get($userid), 'the deleted account\'s open courses came back');
        $this->assertNotFalse(calendar_cache::get($userid + 1), 'control: another user\'s strip');
        $this->assertNotFalse(news_cache::get($userid + 1), 'control: another user\'s open courses');
    }

    /**
     * The generation costs the read path no command of its own: one read of the store for the entry and it.
     *
     * @return void
     */
    public function test_a_hit_reads_the_entry_and_its_generation_together(): void {
        $store = $this->getMockBuilder(cache::class)->disableOriginalConstructor()->onlyMethods(['get', 'get_many'])->getMock();
        $store->expects($this->never())->method('get');
        $store->expects($this->once())->method('get_many')
            ->with([7, user_generation::key(7)])
            ->willReturn([7 => ['gen' => 'a'], user_generation::key(7) => 'a']);

        $this->assertSame(['gen' => 'a'], user_generation::entry($store, 7));
    }

    /**
     * A learner of one course, as the current user.
     *
     * @return array [user id, the user's timezone].
     */
    private function learner(): array {
        $gen = $this->getDataGenerator();
        $user = $gen->create_user();
        $gen->enrol_user($user->id, $gen->create_course()->id, 'student');
        pending_deletes::instance()->flush();
        $this->setUser($user);

        return [(int) $user->id, \core_date::get_user_timezone_object()];
    }

    /**
     * What another process sends when an event changes the user's access.
     *
     * @param int $userid The user.
     * @return void
     */
    private function other_process_drops(int $userid): void {
        calendar_cache::delete_many([$userid]);
        news_cache::delete_many([$userid]);
    }

    /**
     * Send another process's drop at the second access of the user's entry: the store that ends a build.
     *
     * The first access is the read that misses and the last thing before a build; a wrapper announces each of its
     * accesses to {@see pending_deletes::before_access()}.
     *
     * @param int $userid The user.
     * @return void
     */
    private function drop_before_the_next_store(int $userid): void {
        $drop = function () use ($userid): void {
            $this->other_process_drops($userid);
        };
        \core\di::set(pending_deletes::class, new class ($drop) extends pending_deletes {
            /** @var int Accesses seen. */
            private int $seen = 0;

            /**
             * Keep what the other process sends.
             *
             * @param \Closure $drop Sends its drop.
             */
            public function __construct(
                /** @var \Closure Sends the other process's drop. */
                private \Closure $drop
            ) {
            }

            /**
             * Let the read pass and send the drop just before the store.
             *
             * @param int $userid The user whose entry is about to be read or written.
             * @return void
             */
            public function before_access(int $userid): void {
                $this->seen++;
                if ($this->seen === 2) {
                    ($this->drop)();
                }
            }
        });
    }
}
