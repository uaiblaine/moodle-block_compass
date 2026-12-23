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
        // The observers run after the commit: with no transaction around the test they run at once on every database.
        $this->preventResetByRollback();
        foreach (['calendarstrip', 'news', 'inventory'] as $area) {
            cache::make('block_compass', $area)->purge();
        }
    }

    /**
     * An entry read before a drop and written back after it is a miss, through each writer of both definitions.
     *
     * The writers: a day kept in the strip's entry, that entry stored again (the completion of a counted entry and
     * Up next's pruning store it that way) and the open-courses entry. Control, in the same call: with no drop in
     * between the same write is a hit, so what refuses the entry is the drop. A purge or a lapse that takes the
     * drop's own trace away before the late store changes nothing.
     *
     * @return void
     */
    public function test_an_entry_held_across_a_drop_never_comes_back(): void {
        [$userid, $tz] = $this->learner();
        $now = time();
        $strip = fn(): array => strip::entry($userid, $now, 1, $tz, false);
        $read = fn(): array|false => calendar_cache::get($userid);
        $writers = [
            'a day' => [
                $strip,
                fn(array $entry) => calendar_cache::set_day($userid, $entry, 'learning_2026-12-23', ['items' => []]),
                $read,
            ],
            'the strip' => [$strip, fn(array $entry) => calendar_cache::set($userid, $entry), $read],
            'the open courses' => [
                fn(): array => news::get($now),
                fn(array $entry) => news_cache::set($userid, $entry),
                fn(): array|false => news_cache::get($userid),
            ],
        ];
        foreach ($writers as $what => [$build, $write, $read]) {
            foreach (['a drop', 'a drop, then a purge'] as $case) {
                // Each case starts as most users are: with nothing dropped lately.
                cache::make('block_compass', 'calendarstrip')->purge();
                cache::make('block_compass', 'news')->purge();
                $held = $build();
                $write($held);
                $this->assertNotFalse($read(), "{$what}: control, no drop");

                $this->other_process_drops($userid);
                if ($case !== 'a drop') {
                    cache::make('block_compass', 'calendarstrip')->purge();
                    cache::make('block_compass', 'news')->purge();
                }
                $this->assertFalse($read(), "{$what}: control, the drop");
                $write($held);
                $this->assertFalse($read(), "{$what}, {$case}: the dropped entry came back");

                $build();
                $this->assertNotFalse($read(), "{$what}: a build after the drop is not kept");
            }
        }
    }

    /**
     * A worker that has run for longer than the TTL drops an entry for good too.
     *
     * Core counts a TTL from the first cache call of the process (cache::now()), so what such a worker writes on a
     * store without a TTL of its own, Redis among them, has expired at birth. Both definitions are mapped to such a
     * store here, core's fixture, and the worker's clock is set back past the TTL for the drop alone. Control: the
     * store really expires what the worker writes.
     *
     * @return void
     */
    public function test_a_drop_by_a_long_running_worker_holds(): void {
        global $CFG;

        require_once($CFG->dirroot . '/cache/tests/fixtures/lib.php');
        \core_cache\factory::reset();
        \cache_config_testing::create_default_configuration();
        $config = \cache_config_testing::instance();
        $config->phpunit_add_file_store('compassttl', false);
        foreach (['calendarstrip', 'news'] as $area) {
            $config->phpunit_add_definition_mapping('block_compass/' . $area, 'compassttl', 1);
        }
        $clock = new \ReflectionProperty(cache::class, 'now');
        try {
            [$userid, $tz] = $this->learner();
            $now = time();
            $entries = [
                'calendarstrip' => strip::entry($userid, $now, 1, $tz, false),
                'news' => news::get($now),
            ];
            $this->assertNotFalse(calendar_cache::get($userid), 'control: the strip is served');
            $this->assertNotFalse(news_cache::get($userid), 'control: the open courses are served');

            $real = cache::now(true);
            $clock->setValue(null, $real - calendar_cache::TTL - 60);
            cache::make('block_compass', 'news')->set('worker', 'x');
            $this->other_process_drops($userid);
            $clock->setValue(null, $real);
            $this->forget_static_copies();
            $this->assertFalse(cache::make('block_compass', 'news')->get('worker'), 'control: expired at birth');

            calendar_cache::set($userid, $entries['calendarstrip']);
            news_cache::set($userid, $entries['news']);
            $this->forget_static_copies();

            $this->assertFalse(calendar_cache::get($userid), 'the dropped strip came back');
            $this->assertFalse(news_cache::get($userid), 'the dropped open courses came back');
        } finally {
            $clock->setValue(null, null);
            \core_cache\factory::reset();
        }
    }

    /**
     * Two builds at once settle: whichever stores last, the next build with no rival is kept.
     *
     * @return void
     */
    public function test_two_builds_at_once_settle_at_the_next_one(): void {
        [$userid, $tz] = $this->learner();
        $entry = strip::entry($userid, time(), 1, $tz, false);
        $orders = ['the later build stores last' => [0, 1], 'the earlier build stores last' => [1, 0]];
        foreach ($orders as $what => $order) {
            $builds = [];
            foreach ([0, 1] as $build) {
                $builds[$build] = ['gen' => calendar_cache::begin($userid), 'build' => $build] + $entry;
            }
            foreach ($order as $build) {
                calendar_cache::set($userid, $builds[$build]);
            }
            $served = calendar_cache::get($userid);
            $this->assertSame($order === [0, 1] ? 1 : false, $served ? $served['build'] : false, $what);

            strip::entry($userid, time(), 1, $tz, false);
            $this->assertNotFalse(calendar_cache::get($userid), $what . ': the next build is not kept');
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
     * A drop takes its own users' entries only, and leaves nothing of them in the store.
     *
     * The deletion of an account goes this way ({@see \block_compass\observer::user_deleted()}).
     *
     * @return void
     */
    public function test_a_drop_takes_only_its_own_users_and_leaves_nothing(): void {
        foreach ([calendar_cache::class => 'calendarstrip', news_cache::class => 'news'] as $wrapper => $area) {
            $raw = cache::make('block_compass', $area);
            foreach ([7, 8] as $userid) {
                $wrapper::set($userid, ['gen' => $wrapper::begin($userid)]);
                $this->assertNotFalse($raw->get(user_generation::key($userid)), $area . ': control, the mark is stored');
            }

            $wrapper::delete(7);

            $this->assertFalse($raw->get(7), $area);
            $this->assertFalse($raw->get(user_generation::key(7)), $area . ': the mark of a deleted account stays');
            $this->assertNotFalse($wrapper::get(8), $area . ': control, another user');
        }
    }

    /**
     * Each build marks its start before it reads anything.
     *
     * Marked afterwards, a drop that lands while the build reads would be overwritten by the build's own mark, and
     * what it had read before the drop served. No seam lets a test stop inside the reads, so the order is read in
     * the source.
     *
     * @return void
     */
    public function test_a_build_is_marked_before_it_reads(): void {
        $root = dirname(__DIR__, 2) . '/classes/local/';
        $builds = [
            'calendar/strip.php' => ['calendar_cache::begin(', 'self::compute($userid, $now, $tz, $whole)'],
            'news.php' => ['news_cache::begin(', 'self::build($catalogue, $depth)'],
        ];
        foreach ($builds as $file => [$begin, $build]) {
            $source = (string) file_get_contents($root . $file);
            $this->assertSame([1, 1], [substr_count($source, $begin), substr_count($source, $build)], $file);
            $this->assertLessThan(strpos($source, $build), strpos($source, $begin), $file . ': marked after its reads');
        }
    }

    /**
     * The mark costs the read path no command of its own: one read of the store for the entry and it.
     *
     * @return void
     */
    public function test_a_hit_reads_the_entry_and_its_mark_together(): void {
        $store = $this->getMockBuilder(cache::class)->disableOriginalConstructor()->onlyMethods(['get', 'get_many'])->getMock();
        $store->expects($this->never())->method('get');
        $store->expects($this->once())->method('get_many')
            ->with([7, user_generation::key(7)])
            ->willReturn([7 => ['gen' => 'a'], user_generation::key(7) => 'a']);

        $this->assertSame(['gen' => 'a'], user_generation::entry($store, 7));
    }

    /**
     * Drop this process's own copies, which core never checks against the TTL.
     *
     * @return void
     */
    private function forget_static_copies(): void {
        foreach (['calendarstrip', 'news'] as $area) {
            $cache = cache::make('block_compass', $area);
            (new \ReflectionMethod($cache, 'static_acceleration_purge'))->invoke($cache);
        }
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
