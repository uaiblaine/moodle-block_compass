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
 * The mark of the build that owns a user's cached entry.
 *
 * @package    block_compass
 * @copyright  2026 Anderson Blaine
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace block_compass\local;

use core_cache\cache;

/**
 * Drops one user's entry of a definition for good, whoever still holds a copy of it.
 *
 * A delete alone can be undone: a request of the user that read or was building the entry when another process
 * deleted it stores it again afterwards, and it is served until its TTL. The cache API has no conditional write,
 * so the entry says which build made it. A build writes a random mark of its own before it reads anything
 * ({@see self::begin()}) and records it in the entry's member MEMBER; {@see self::entry()} serves an entry only
 * while that very mark is stored; and a drop deletes the mark with the entry. What a late request stores then
 * names a mark that is gone, on every node.
 *
 * An absent mark matches nothing, and a mark is never written twice. So whatever takes one away early (its TTL,
 * which core counts from the first cache call of the process that wrote it, a purge, an eviction) costs the next
 * request a build, and never serves an entry decided before a drop.
 *
 * Two builds of one user at once: the later mark stands and the entry of the other build is a miss. Whichever stores
 * last, the next build has no rival and settles it.
 *
 * The mark lives in the entry's own definition under a key of its own: one get_many reads both, so a hit is the one
 * command it would be without it, and a build adds one write. Nothing is left of a user whose entry was dropped.
 *
 * @package    block_compass
 * @copyright  2026 Anderson Blaine
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class user_generation {
    /** @var string The member of an entry that holds the mark of the build that made it. */
    public const MEMBER = 'gen';

    /**
     * The key a user's mark is kept under, beside the entry's (the bare user id).
     *
     * @param int $userid The user.
     * @return string
     */
    public static function key(int $userid): string {
        return $userid . '_gen';
    }

    /**
     * Mark the start of a build: called before the build reads anything, recorded in what it stores.
     *
     * @param cache $cache The definition.
     * @param int $userid The user.
     * @return string The build's mark.
     */
    public static function begin(cache $cache, int $userid): string {
        $mark = random_string(20);
        $cache->set(self::key($userid), $mark);

        return $mark;
    }

    /**
     * The user's entry, or false on a miss and for an entry whose build's mark is not the one stored.
     *
     * @param cache $cache The definition.
     * @param int $userid The user.
     * @return array|false
     */
    public static function entry(cache $cache, int $userid): array|false {
        $key = self::key($userid);
        $found = $cache->get_many([$userid, $key]);
        $entry = $found[$userid] ?? false;

        // A mark that is not stored reads as false, which no entry holds.
        return is_array($entry) && ($entry[self::MEMBER] ?? null) === ($found[$key] ?? false) ? $entry : false;
    }

    /**
     * Drop the users' entries and the marks they were built under, in one delete_many.
     *
     * @param cache $cache The definition.
     * @param int[] $userids The users.
     * @return void
     */
    public static function drop(cache $cache, array $userids): void {
        $userids = array_values(array_map('intval', $userids));
        $cache->delete_many(array_merge(array_map([self::class, 'key'], $userids), $userids));
    }
}
