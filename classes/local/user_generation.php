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
 * The generation of what one user may see, kept beside that user's cached entries.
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
 * so the entry says what it was built under instead. A drop writes a new random generation for the user and
 * deletes the entry; an entry carries, in its member MEMBER, the generation read BEFORE it was built; and
 * {@see self::entry()} answers an entry of another generation as a miss. What a late request stores is then
 * refused on every node, as the site-wide generation refuses it for a role's definition
 * ({@see capability_generation}).
 *
 * The generation lives in the entry's own definition, under a key of its own: one get_many reads both, so a hit
 * costs the store the one command it cost before, and a purge takes both. Absent (no drop within the TTL) it reads
 * as an empty string. It lapses with the definition's TTL, counted from the drop, and every entry built under an
 * earlier one is older than that by then: the wrappers refuse an entry of that age themselves.
 *
 * The value is random, never a counter: two nodes dropping at once must not both write the same next number.
 *
 * @package    block_compass
 * @copyright  2026 Anderson Blaine
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class user_generation {
    /** @var string The member of an entry that holds the generation it was built under. */
    public const MEMBER = 'gen';

    /**
     * The key a user's generation is kept under, beside the entry's (the bare user id).
     *
     * @param int $userid The user.
     * @return string
     */
    public static function key(int $userid): string {
        return $userid . '_gen';
    }

    /**
     * The user's generation now, for a build about to start.
     *
     * @param cache $cache The definition.
     * @param int $userid The user.
     * @return string An empty string when nothing was dropped within the TTL.
     */
    public static function current(cache $cache, int $userid): string {
        return (string) ($cache->get(self::key($userid)) ?: '');
    }

    /**
     * The user's entry, or false on a miss and for an entry built under another generation.
     *
     * An entry without the member was built under none.
     *
     * @param cache $cache The definition.
     * @param int $userid The user.
     * @return array|false
     */
    public static function entry(cache $cache, int $userid): array|false {
        $key = self::key($userid);
        $found = $cache->get_many([$userid, $key]);
        $entry = $found[$userid] ?? false;
        if (!is_array($entry) || (string) ($entry[self::MEMBER] ?? '') !== (string) (($found[$key] ?? false) ?: '')) {
            return false;
        }

        return $entry;
    }

    /**
     * Drop the users' entries: a new generation each, then the entries.
     *
     * In that order: a request that reads between the two finds the entry refused already.
     *
     * @param cache $cache The definition.
     * @param int[] $userids The users.
     * @return void
     */
    public static function drop(cache $cache, array $userids): void {
        $userids = array_values(array_map('intval', $userids));
        if (!$userids) {
            return;
        }
        $cache->set_many(array_fill_keys(array_map([self::class, 'key'], $userids), random_string(20)));
        $cache->delete_many($userids);
    }
}
