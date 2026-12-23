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
 * Event observers.
 *
 * @package    block_compass
 * @copyright  2026 Anderson Blaine
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace block_compass;

use block_compass\local\calendar_cache;
use block_compass\local\capability_generation;
use block_compass\local\catalogue_cache;
use block_compass\local\category_meta;
use block_compass\local\course_fields;
use block_compass\local\course_meta;
use block_compass\local\details;
use block_compass\local\filter_fields;
use block_compass\local\inventory;
use block_compass\local\news_cache;
use block_compass\local\pending_deletes;
use core\event\course_category_deleted;
use core\event\course_category_updated;
use core\event\course_deleted;
use core\event\course_updated;
use core\event\user_deleted;

/**
 * Per-key cache invalidation: each event deletes the keys it affects, never a whole definition,
 * except the rare custom field definition events, which purge the two field layers
 * ({@see observer::customfield_changed()}).
 *
 * The open catalogue (ADR-017 decision 4) is one key for the site: the eleven events that change
 * which courses it holds delete that key, and never a per-user entry (ADR-001's rule).
 *
 * Every observer runs after the commit ('internal' => false in db/events.php): run inside a
 * transaction, a delete would come before the rows were visible to other requests, and any request
 * could refill the entry from the old rows. After the commit that is closed only for readers whose
 * store depends on a miss they saw before reading (a request that read the rows before the commit and
 * stores them after the delete still re-stores the old state), so the writers that stored
 * unconditionally were changed (tier 1 stores nothing; the calendar strip stores only absent
 * entries) and coursemeta, categorymeta and coursefields carry a 10-minute TTL for what is left
 * (ADR-001, amendment of 2026-11-14). None needs the transaction: each reads only ids from the
 * event, and user_deleted the cached inventory entry, not the user row.
 *
 * @package    block_compass
 * @copyright  2026 Anderson Blaine
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class observer {
    /**
     * A course changed: name, category, visibility or completion flag.
     *
     * @param course_updated $event The event.
     * @return void
     */
    public static function course_updated(course_updated $event): void {
        course_meta::delete((int) $event->objectid);
        // Core's update_course() saves the custom field values before it triggers this event, so
        // one delete keeps the sibling layer honest too.
        course_fields::delete((int) $event->objectid);
        // Visibility, start date or category may have moved; an edit that changes no row rebuilds the
        // catalogue with the same digest, so no viewer's entry is lost to it (ADR-017 decision 5).
        catalogue_cache::delete();
    }

    /**
     * Core's task showed a course at its start date, or hid it at its end date.
     *
     * The tasks (show_started_courses_task, hide_ended_courses_task) write the visible column and nothing
     * else, so the course's entry and the catalogue go and its field values stay.
     *
     * @param \core\event\base $event A course_started or course_ended event; objectid is the course id.
     * @return void
     */
    public static function course_dated(\core\event\base $event): void {
        course_meta::delete((int) $event->objectid);
        catalogue_cache::delete();
    }

    /**
     * A course was deleted — the only invalidation deletion gets.
     *
     * @param course_deleted $event The event.
     * @return void
     */
    public static function course_deleted(course_deleted $event): void {
        course_meta::delete((int) $event->objectid);
        course_fields::delete((int) $event->objectid);
        catalogue_cache::delete();
    }

    /**
     * Something that decides which courses the open catalogue holds changed (ADR-017 decision 4).
     *
     * A course was created; an enrolment instance was created, updated or deleted (its status, its
     * window, its method); or local_unlistedcourses changed a course's or a category's state. The
     * catalogue is one key for the site, so this is a per-key delete; the per-user layer keeps its
     * entries and compares the catalogue's digest on its next read.
     *
     * @param \core\event\base $event One of course_created, enrol_instance_created, enrol_instance_updated,
     *     enrol_instance_deleted, or local_unlistedcourses' course_state_updated or category_state_updated.
     * @return void
     */
    public static function catalogue_changed(\core\event\base $event): void {
        catalogue_cache::delete();
    }

    /**
     * A custom field definition or category changed: created, updated or deleted.
     *
     * The vocabulary of the filter panel is one entry for the whole site and is dropped whole.
     * The per-course values go with it, because the set of eligible fields may have changed —
     * a new field, or one made visible to everyone — and no existing entry can carry a field it
     * was written without. Both are rare administrator events.
     *
     * @param \core\event\base $event One of core_customfield's field_created, field_updated,
     *     field_deleted or category_deleted events.
     * @return void
     */
    public static function customfield_changed(\core\event\base $event): void {
        filter_fields::purge();
        course_fields::purge();
        // The catalogue read the classifier field by its id, eligible then (ADR-019 decision 4).
        catalogue_cache::delete();
    }

    /**
     * A category changed: name, parent, visibility or sort order.
     *
     * The event does not say which (course/classes/category.php creates it with
     * objectid and context only), and a new parent rewrites the path, depth and
     * context path of every descendant, so the subtree's entries go with it — a
     * bounded set of per-key deletes from the observer, not a purge.
     *
     * The courses of the subtree go too: hiding or showing a category rewrites their visible
     * column, and a move their context path, with no course_updated for any of them
     * ({@see course_meta::delete_in_category()}).
     *
     * @param course_category_updated $event The event; objectid is the category id.
     * @return void
     */
    public static function course_category_updated(course_category_updated $event): void {
        category_meta::delete((int) $event->objectid);
        category_meta::delete_descendants((int) $event->objectid);
        // Hiding a category hides its courses without an event of their own.
        course_meta::delete_in_category((int) $event->objectid);
        // A move rewrites the category paths the catalogue filtered its rows on.
        catalogue_cache::delete();
    }

    /**
     * A category was deleted. Its children were deleted (delete_full(), one event
     * each) or moved (delete_move(), one course_category_updated each) before this
     * fires, so one delete covers it.
     *
     * @param course_category_deleted $event The event; objectid is the category id.
     * @return void
     */
    public static function course_category_deleted(course_category_deleted $event): void {
        category_meta::delete((int) $event->objectid);
    }

    /**
     * A user's completion in a course changed: drop that one progress entry, with the process's next batch.
     *
     * Batched as access_changed() is ({@see pending_deletes}): a bulk completion raises one event per user
     * and activity, and a reader of the entry in this process sends the batch first.
     *
     * @param \core\event\base $event A course_module_completion_updated or course_completed event.
     * @return void
     */
    public static function completion_updated(\core\event\base $event): void {
        if (empty($event->relateduserid) || empty($event->courseid)) {
            return;
        }
        pending_deletes::instance()->drop_progress((int) $event->relateduserid, (int) $event->courseid);
    }

    /**
     * What the user may see changed - a role, an enrolment's status or its removal, a group, a cohort:
     * drop the user's calendar strip and open-courses entries.
     *
     * Both entries hold answers decided under the user's roles and memberships: the strip's sets (which
     * courses are taught, which groups an item is read through) and the days opened from them, of which a
     * reopened day asks only the enrolment stamp and the groups again (ADR-014 amendment 19); the line's
     * candidates, filtered by the roles on each course's path and by local_unlistedcourses' cohort rule.
     * Without this, a role or a membership taken away would keep showing what it allowed until the entry's
     * 30 minutes ran out. These are events about one user, so the deletes are per key, never a purge. The
     * inventory checks its own stamp and the progress entries are the user's own completion: neither goes.
     * A sync raises these by the thousand, so the keys are collected and deleted in batches
     * ({@see pending_deletes}, which states the window that adds); a reader in this process sends the
     * batch before it reads.
     *
     * @param \core\event\base $event A role, user enrolment, group member or cohort member event; relateduserid
     *     is the user.
     * @return void
     */
    public static function access_changed(\core\event\base $event): void {
        if (empty($event->relateduserid)) {
            return;
        }
        pending_deletes::instance()->drop_access((int) $event->relateduserid);
    }

    /**
     * What a role allows changed, at the system context or as an override anywhere, or a role was deleted:
     * move the site-wide generation the strip and news entries are checked against.
     *
     * Unlike access_changed(), these events name no user: a role's definition changes what every holder may
     * see at once, so no entry can be dropped by key and the definitions are never purged. Each entry
     * records the generation it was built under and is refused under another
     * ({@see \block_compass\local\capability_generation}). A role saved from its page raises one event per
     * capability; the generation moves at most twice per process.
     *
     * @param \core\event\base $event A capability_assigned, capability_unassigned or role_deleted event.
     * @return void
     */
    public static function capabilities_changed(\core\event\base $event): void {
        capability_generation::instance()->bump();
    }

    /**
     * An account was deleted: drop what the three user layers hold about it, at once, never batched.
     *
     * The inventory entry is read before it is dropped, because it is the only list of the
     * details keys the user can have: those keys are "<userid>_<courseid>" and a cache store
     * cannot delete by prefix. delete_user() removes the enrolments before it raises this event
     * (lib/moodlelib.php), so the database no longer knows the courses either. Progress cached for
     * a course the entry does not list — no entry cached, or one that expired first — is out of
     * reach here and lapses with the details TTL. The calendar strip and open-courses entries are
     * keyed by the user alone, so they go by their keys.
     *
     * @param user_deleted $event The event; objectid is the deleted user's id.
     * @return void
     */
    public static function user_deleted(user_deleted $event): void {
        $userid = (int) $event->objectid;
        $courseids = inventory::cached_courseids($userid);
        inventory::delete($userid);
        details::delete_many($userid, $courseids);
        calendar_cache::delete($userid);
        news_cache::delete($userid);
    }
}
