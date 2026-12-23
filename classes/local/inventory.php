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
 * The user layer of the cache: every enrolment, validated by a stamp.
 *
 * @package    block_compass
 * @copyright  2026 Anderson Blaine
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace block_compass\local;

use core_cache\cache;
use local_unlistedcourses\access;

/**
 * Wrapper of the block_compass/inventory definition.
 *
 * Key: user id. Value: a nine-field stamp and one row per enrolment, keyed by
 * the user_enrolments id — thirteen integers, no course data. Nothing invalidates
 * the entry from events: before it is trusted, one statement recomputes the
 * stamp and any difference recomputes the entry. "Active" is decided at read
 * time from the stored window and statuses, because a window opening or
 * closing writes nothing any stamp could see.
 *
 * @package    block_compass
 * @copyright  2026 Anderson Blaine
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class inventory {
    /** @var int Row field: course id. */
    public const COURSEID = 0;
    /** @var int Row field: user_enrolments.timecreated. */
    public const TIMECREATED = 1;
    /** @var int Row field: user_enrolments.timestart. */
    public const TIMESTART = 2;
    /** @var int Row field: user_enrolments.timeend. */
    public const TIMEEND = 3;
    /** @var int Row field: user_enrolments.status. */
    public const UESTATUS = 4;
    /** @var int Row field: enrol.status. */
    public const ESTATUS = 5;
    /** @var int Row field: user_enrolments.timemodified. */
    public const UEMODIFIED = 6;
    /** @var int Row field: enrol.timemodified. */
    public const EMODIFIED = 7;
    /** @var int Row field: user_lastaccess.timeaccess, 0 when never opened. */
    public const TIMEACCESS = 8;
    /** @var int Row field: 1 when the core course star is set. */
    public const ISFAVOURITE = 9;
    /**
     * @var int Row field: the enrol instance id when the method is "apply", 0 for every other method.
     *
     * Non-zero says the row is on an enrol_apply instance, the one method the provider's rule
     * names (relationship::of_row()): it is what tells an application apart from a suspended
     * enrolment on some other method. It never leaves the server — an application's row links to
     * the course's own enrolment page, built from the course id — and a cached row that lacks it
     * reads as 0.
     */
    public const APPLYINSTANCE = 10;
    /**
     * @var int Row field: 1 when core records the course completed for the user, else 0.
     *
     * It keeps a completed course out of New (explore::is_new()), the rule tier 1 applies in its own
     * statement (attention::new_rows()); a cached row that lacks it reads as 0.
     */
    public const COMPLETED = 11;
    /**
     * @var int Row field: 1 when the row is on an enrol_muprog instance (a program's), else 0.
     *
     * Such a row is created, suspended, when the learner is allocated to the program, and only made
     * active when the program releases the course, which writes the row's timemodified and nothing
     * else; so for these rows the release is the date the learner received the course
     * ({@see self::since()}). Non-zero is also what tells {@see programs} the viewer has program
     * rows at all, so nobody else pays for the program question; a cached row that lacks it reads as 0.
     */
    public const PROGRAM = 12;

    /**
     * @var string[] The stamp's fields, in the order they are compared.
     *
     * The two completion aggregates count only rows with a timecompleted, so module completion,
     * which writes course_completions without finishing the course, never moves the stamp.
     */
    public const STAMP_FIELDS = [
        'enrolments', 'maxid', 'maxuemodified', 'maxemodified', 'maxaccess', 'favourites', 'maxfavourite',
        'completions', 'maxcompleted',
    ];

    /**
     * The cache instance (never memoised here: see course_meta::cache()).
     *
     * @return cache
     */
    private static function cache(): cache {
        return cache::make('block_compass', 'inventory');
    }

    /**
     * A valid entry for the user: cached and confirmed by the stamp, or rebuilt.
     *
     * Reads: 1 on a valid hit (the stamp statement), 1 on a miss with rows (the
     * fill), 2 on a miss with no rows or on a stale hit, 3 on a stale hit whose fill
     * finds no rows.
     *
     * @param int $userid The user.
     * @return array 'stamp' (see STAMP_FIELDS) and 'rows' keyed by user_enrolments id.
     */
    public static function get(int $userid): array {
        $entry = self::cache()->get($userid);
        if ($entry !== false && isset($entry['stamp'], $entry['rows']) && self::stamp($userid) === $entry['stamp']) {
            return $entry;
        }

        return self::fill($userid);
    }

    /**
     * Rebuild and store the entry from one query.
     *
     * The stamp is derived from the rows themselves: they are the same row set
     * the stamp statement aggregates over, and the three aggregates that reach
     * beyond it travel as scalar subqueries in this statement. With no rows there
     * is nothing to carry them, so the stamp statement runs instead.
     * Index: user_enrolments (userid) foreign key; enrol primary key;
     * user_lastaccess (userid, courseid); favourite (userid) foreign key;
     * course_completions (userid, course) unique. The latest completion is
     * MAX(timecompleted + 0) for the reason given at {@see self::stamp()}.
     *
     * @param int $userid The user.
     * @return array The stored entry.
     */
    public static function fill(int $userid): array {
        global $DB;

        $params = [
            'userid' => $userid,
            'siteid' => SITEID,
            'fcomp' => attention::FAVOURITE_COMPONENT,
            'ftype' => attention::FAVOURITE_ITEMTYPE,
            'lauser' => $userid,
            'fuser3' => $userid,
            'fcomp3' => attention::FAVOURITE_COMPONENT,
            'ftype3' => attention::FAVOURITE_ITEMTYPE,
            'fuser4' => $userid,
            'fcomp4' => attention::FAVOURITE_COMPONENT,
            'ftype4' => attention::FAVOURITE_ITEMTYPE,
            'applymethod' => relationship::APPLY_METHOD,
            'programmethod' => programs::METHOD,
            'ccuser5' => $userid,
            'ccuser6' => $userid,
        ];
        $records = $DB->get_records_sql(
            "SELECT ue.id, e.courseid, ue.timecreated, ue.timestart, ue.timeend, ue.status AS uestatus, e.status AS estatus,
                    ue.timemodified AS uemodified, e.timemodified AS emodified,
                    la.timeaccess, CASE WHEN f.id IS NULL THEN 0 ELSE 1 END AS isfavourite,
                    CASE WHEN e.enrol = :applymethod THEN e.id ELSE 0 END AS applyinstance,
                    CASE WHEN e.enrol = :programmethod THEN 1 ELSE 0 END AS program,
                    CASE WHEN cc.id IS NULL THEN 0 ELSE 1 END AS completed,
                    (SELECT MAX(la2.timeaccess) FROM {user_lastaccess} la2 WHERE la2.userid = :lauser) AS maxaccess,
                    (SELECT COUNT(*) FROM {favourite} f3
                      WHERE f3.userid = :fuser3 AND f3.component = :fcomp3 AND f3.itemtype = :ftype3) AS favourites,
                    (SELECT MAX(f4.timemodified) FROM {favourite} f4
                      WHERE f4.userid = :fuser4 AND f4.component = :fcomp4 AND f4.itemtype = :ftype4) AS maxfavourite,
                    (SELECT COUNT(*) FROM {course_completions} cc5
                      WHERE cc5.userid = :ccuser5 AND cc5.timecompleted IS NOT NULL) AS completions,
                    (SELECT MAX(cc6.timecompleted + 0) FROM {course_completions} cc6
                      WHERE cc6.userid = :ccuser6) AS maxcompleted
               FROM {user_enrolments} ue
               JOIN {enrol} e ON e.id = ue.enrolid
          LEFT JOIN {user_lastaccess} la ON la.userid = ue.userid AND la.courseid = e.courseid
          LEFT JOIN {favourite} f ON f.userid = ue.userid AND f.component = :fcomp AND f.itemtype = :ftype
                                  AND f.itemid = e.courseid
          LEFT JOIN {course_completions} cc ON cc.userid = ue.userid AND cc.course = e.courseid
                                           AND cc.timecompleted IS NOT NULL
              WHERE ue.userid = :userid AND e.courseid <> :siteid",
            $params
        );

        $rows = [];
        $stamp = ['enrolments' => 0, 'maxid' => null, 'maxuemodified' => null, 'maxemodified' => null,
            'maxaccess' => null, 'favourites' => 0, 'maxfavourite' => null, 'completions' => 0, 'maxcompleted' => null];
        foreach ($records as $record) {
            $ueid = (int) $record->id;
            $rows[$ueid] = [
                self::COURSEID => (int) $record->courseid,
                self::TIMECREATED => (int) $record->timecreated,
                self::TIMESTART => (int) $record->timestart,
                self::TIMEEND => (int) $record->timeend,
                self::UESTATUS => (int) $record->uestatus,
                self::ESTATUS => (int) $record->estatus,
                self::UEMODIFIED => (int) $record->uemodified,
                self::EMODIFIED => (int) $record->emodified,
                self::TIMEACCESS => (int) $record->timeaccess,
                self::ISFAVOURITE => (int) $record->isfavourite,
                self::APPLYINSTANCE => (int) $record->applyinstance,
                self::COMPLETED => (int) $record->completed,
                self::PROGRAM => (int) $record->program,
            ];
            $stamp['enrolments']++;
            $stamp['maxid'] = max($stamp['maxid'] ?? 0, $ueid);
            $stamp['maxuemodified'] = max($stamp['maxuemodified'] ?? 0, (int) $record->uemodified);
            $stamp['maxemodified'] = max($stamp['maxemodified'] ?? 0, (int) $record->emodified);
            $stamp['maxaccess'] = $record->maxaccess === null ? null : (int) $record->maxaccess;
            $stamp['favourites'] = (int) $record->favourites;
            $stamp['maxfavourite'] = $record->maxfavourite === null ? null : (int) $record->maxfavourite;
            $stamp['completions'] = (int) $record->completions;
            $stamp['maxcompleted'] = $record->maxcompleted === null ? null : (int) $record->maxcompleted;
        }
        if (empty($rows)) {
            // No row can carry the cross-table aggregates: ask the statement.
            $stamp = self::stamp($userid);
        }

        $entry = ['stamp' => $stamp, 'rows' => $rows];
        self::cache()->set($userid, $entry);

        return $entry;
    }

    /**
     * The stamp statement: nine aggregates over the same row set as fill(), one read.
     * Index: user_enrolments (userid) foreign key; enrol primary key;
     * user_lastaccess (userid, courseid); favourite (userid) foreign key;
     * course_completions (userid, course) unique.
     *
     * The latest completion is MAX(timecompleted + 0), the same value as MAX(timecompleted) (NULL
     * stays NULL). On the bare column the planner may answer the aggregate from the site-wide
     * timecompleted index, walking it backwards from the newest completion of anyone until it meets
     * one of this user's; an expression no index holds leaves it the user's own rows, which the
     * userid indexes reach directly, whatever the statistics say. The fill keeps the same form.
     *
     * @param int $userid The user.
     * @return array Keyed by STAMP_FIELDS; counts as int, maxima as int or null.
     */
    public static function stamp(int $userid): array {
        global $DB;

        $params = [
            'u1' => $userid,
            'siteid' => SITEID,
            'u2' => $userid,
            'u3' => $userid,
            'fcomponent' => attention::FAVOURITE_COMPONENT,
            'fitemtype' => attention::FAVOURITE_ITEMTYPE,
            'u4' => $userid,
            'fcomponent2' => attention::FAVOURITE_COMPONENT,
            'fitemtype2' => attention::FAVOURITE_ITEMTYPE,
            'u5' => $userid,
            'u6' => $userid,
        ];
        $record = $DB->get_record_sql(
            "SELECT COUNT(*) AS enrolments,
                    MAX(ue.id) AS maxid,
                    MAX(ue.timemodified) AS maxuemodified,
                    MAX(e.timemodified) AS maxemodified,
                    (SELECT MAX(la.timeaccess) FROM {user_lastaccess} la WHERE la.userid = :u2) AS maxaccess,
                    (SELECT COUNT(*) FROM {favourite} f
                      WHERE f.userid = :u3 AND f.component = :fcomponent AND f.itemtype = :fitemtype) AS favourites,
                    (SELECT MAX(f2.timemodified) FROM {favourite} f2
                      WHERE f2.userid = :u4 AND f2.component = :fcomponent2 AND f2.itemtype = :fitemtype2) AS maxfavourite,
                    (SELECT COUNT(*) FROM {course_completions} cc
                      WHERE cc.userid = :u5 AND cc.timecompleted IS NOT NULL) AS completions,
                    (SELECT MAX(cc2.timecompleted + 0) FROM {course_completions} cc2 WHERE cc2.userid = :u6) AS maxcompleted
               FROM {user_enrolments} ue
               JOIN {enrol} e ON e.id = ue.enrolid
              WHERE ue.userid = :u1
                AND e.courseid <> :siteid",
            $params
        );

        $stamp = [];
        foreach (self::STAMP_FIELDS as $field) {
            $value = $record->$field ?? null;
            if ($field === 'enrolments' || $field === 'favourites' || $field === 'completions') {
                $stamp[$field] = (int) $value;
            } else {
                $stamp[$field] = $value === null ? null : (int) $value;
            }
        }

        return $stamp;
    }

    /**
     * Drop the entry.
     *
     * @param int $userid The user.
     * @return void
     */
    public static function delete(int $userid): void {
        self::cache()->delete($userid);
    }

    /**
     * The courses the cached entry lists, read as it is cached: no stamp statement and no fill.
     *
     * For dropping what the cache holds about a user ({@see \block_compass\observer::user_deleted()}),
     * which must cost no query and must not write a fresh entry. Every row counts, active or not:
     * progress may have been cached while an enrolment that has since ended was still active.
     *
     * @param int $userid The user.
     * @return int[] Distinct course ids; empty when nothing is cached.
     */
    public static function cached_courseids(int $userid): array {
        $entry = self::cache()->get($userid);
        $courseids = [];
        // A miss is false; reading its rows through the null-coalescing operator gives null, with no warning.
        foreach ($entry['rows'] ?? [] as $row) {
            $courseids[(int) $row[self::COURSEID]] = true;
        }

        return array_keys($courseids);
    }

    /**
     * One entry per course the user is actively enrolled in now, from the stored rows.
     *
     * Active is the provider's ENROLLED relationship at $now (relationship::of_row()), which is
     * core's own rule, the one attention's SQL applies. Of several active rows for one course
     * the earliest since() wins (the creation, or a program row's release), tie-broken by the lowest
     * user_enrolments id — the row attention's New strip and counts use.
     *
     * Two modes over the hidden set, and they are complements of each other. By default
     * the hidden courses are left out, which is what every tier 3 answer means by "active".
     * With $onlyhidden the same active test runs over exactly the hidden courses and nothing
     * else, so that the archived group can be built from the same cached entry, in PHP, with
     * no second read: an archived course whose enrolment has since ended must not come back
     * from the archive, and only the active test knows that.
     *
     * @param array $entry An entry from get().
     * @param int $now Unix time to treat as now.
     * @param int[] $hidden Course ids the user hid (archived).
     * @param bool $onlyhidden Return the hidden courses instead of the rest.
     * @return array Course id => ['courseid', 'ueid', 'timecreated', 'timeaccess', 'isfavourite', 'completed'].
     */
    public static function courses(array $entry, int $now, array $hidden = [], bool $onlyhidden = false): array {
        $hidden = array_flip(array_map('intval', $hidden));
        $courses = [];
        $rows = $entry['rows'];
        ksort($rows);
        foreach ($rows as $ueid => $row) {
            $courseid = $row[self::COURSEID];
            if (isset($hidden[$courseid]) !== $onlyhidden) {
                continue;
            }
            if (relationship::of_row($row, $now) !== access::RELATIONSHIP_ENROLLED) {
                continue;
            }
            self::keep_earliest($courses, $courseid, (int) $ueid, $row);
        }

        return $courses;
    }

    /**
     * The courses whose enrolment starts later, from the stored rows: tier 3's Scheduled situation.
     *
     * The provider's SCHEDULED relationship (relationship::of_row()): an active row on an enabled
     * instance whose start is still ahead. A course the active pass selected is excluded, because
     * an enrolment the learner can use now outranks one that opens later, and the hidden set is
     * honoured as the active pass honours it. Of several scheduled rows in one course the earliest
     * start wins, tie-broken by the lower id: it is the date the learner waits for, the one
     * {@see \local_unlistedcourses\access::get_enrolment_state()} reports.
     *
     * @param array $entry An entry from get().
     * @param int $now Unix time to treat as now.
     * @param int[] $hidden Course ids the user hid (archived).
     * @param int[] $activecourseids The course ids courses() returned for the same entry and instant.
     * @return array Course id => ['courseid', 'ueid', 'timecreated', 'timeaccess', 'isfavourite', 'completed', 'timestart'].
     */
    public static function scheduled(array $entry, int $now, array $hidden, array $activecourseids): array {
        $skip = array_flip(array_merge(array_map('intval', $hidden), array_map('intval', $activecourseids)));
        $courses = [];
        $rows = $entry['rows'];
        ksort($rows);
        foreach ($rows as $ueid => $row) {
            $courseid = $row[self::COURSEID];
            if (isset($skip[$courseid]) || relationship::of_row($row, $now) !== access::RELATIONSHIP_SCHEDULED) {
                continue;
            }
            if (isset($courses[$courseid]) && $courses[$courseid]['timestart'] <= $row[self::TIMESTART]) {
                continue;
            }
            $courses[$courseid] = self::entry($courseid, (int) $ueid, $row) + ['timestart' => $row[self::TIMESTART]];
        }

        return $courses;
    }

    /**
     * The courses the user holds an enrolment application in, from the stored rows.
     *
     * The provider's PENDING and WAITLISTED relationships (relationship::of_row()), the rule
     * enrol_apply's queue decides by, given the course ids no application may claim: the ones the
     * active pass and the scheduled pass selected, because a learner holding an enrolment on
     * another method is in a course they can enter, now or later, and that enrolment outranks the
     * application. The hidden set is honoured exactly as the active pass honours it. Of several
     * applications in one course an awaiting decision outranks the waiting list, and between two
     * of the same kind the earliest wins, tie-broken by the lower id, as in courses(). Same cached
     * entry, one visit over its rows, no query.
     *
     * @param array $entry An entry from get().
     * @param int $now Unix time to treat as now.
     * @param int[] $hidden Course ids the user hid (archived).
     * @param int[] $excludedcourseids The course ids courses() and scheduled() returned for the same entry and instant.
     * @return array Course id => ['courseid', 'ueid', 'timecreated', 'timeaccess', 'isfavourite', 'completed', 'waitlisted'].
     */
    public static function pending(array $entry, int $now, array $hidden, array $excludedcourseids): array {
        $skip = array_flip(array_merge(array_map('intval', $hidden), array_map('intval', $excludedcourseids)));
        $courses = [];
        $rows = $entry['rows'];
        ksort($rows);
        foreach ($rows as $ueid => $row) {
            $courseid = $row[self::COURSEID];
            $type = relationship::of_row($row, $now);
            if (isset($skip[$courseid]) || !relationship::is_awaiting($type)) {
                continue;
            }
            if (isset($courses[$courseid])) {
                $kept = $courses[$courseid]['waitlisted'] ? access::RELATIONSHIP_WAITLISTED : access::RELATIONSHIP_PENDING;
                $earlier = $kept === $type && self::since($row) < $courses[$courseid]['timecreated'];
                if (!relationship::outranks($type, $kept) && !$earlier) {
                    continue;
                }
            }
            $courses[$courseid] = self::entry($courseid, (int) $ueid, $row)
                + ['waitlisted' => $type === access::RELATIONSHIP_WAITLISTED];
        }

        return $courses;
    }

    /**
     * Keep the row for a course unless one with an earlier since() is already kept.
     *
     * Rows are visited in id order, so an equal since() keeps the lower id — the same row
     * {@see attention::earliest_enrolment_row_sql()} picks for the New strip; keep the two in step.
     *
     * @param array $courses The per-course entries built so far, extended in place.
     * @param int $courseid The row's course.
     * @param int $ueid The row's user_enrolments id.
     * @param array $row The row.
     * @return void
     */
    private static function keep_earliest(array &$courses, int $courseid, int $ueid, array $row): void {
        if (isset($courses[$courseid]) && $courses[$courseid]['timecreated'] <= self::since($row)) {
            return;
        }
        $courses[$courseid] = self::entry($courseid, $ueid, $row);
    }

    /**
     * The instant the learner received the course through a row: when the row was created, or, for a
     * program's row, when it was last modified.
     *
     * A program's row is created at the allocation, suspended, and becomes active when the program
     * releases the course, a write that changes its timemodified alone (tool_muprog's sync passes the
     * status and nothing else); so its creation is the allocation date, months before the learner could
     * open the course, and its last modification is the release. New (explore::is_new()), the
     * never-opened clause of dormancy and the row each course keeps read this, and tier 1's statements
     * apply the same rule in SQL ({@see attention::since_sql()}); keep the two in step. A cached row that
     * lacks PROGRAM reads as an ordinary row.
     *
     * @param array $row An inventory row.
     * @return int Unix time.
     */
    public static function since(array $row): int {
        return ($row[self::PROGRAM] ?? 0) === 1 ? $row[self::UEMODIFIED] : $row[self::TIMECREATED];
    }

    /**
     * Whether the entry holds a row on a program's enrolment method, active or not.
     *
     * @param array $entry An entry from get().
     * @return bool
     */
    public static function has_program_rows(array $entry): bool {
        foreach ($entry['rows'] as $row) {
            if (($row[self::PROGRAM] ?? 0) === 1) {
                return true;
            }
        }

        return false;
    }

    /**
     * The per-course entry of a course the entry holds rows in, from its earliest row by since(), whatever
     * the rows' status: the population entry of a course no other population selected
     * ({@see explore::resolve()}'s locked courses), whose rows are all inactive.
     *
     * @param array $entry An entry from get().
     * @param int $courseid The course.
     * @return array|null The entry, as courses() builds it; null when no row is in the course.
     */
    public static function any_row(array $entry, int $courseid): ?array {
        $courses = [];
        $rows = $entry['rows'];
        ksort($rows);
        foreach ($rows as $ueid => $row) {
            if ($row[self::COURSEID] === $courseid) {
                self::keep_earliest($courses, $courseid, (int) $ueid, $row);
            }
        }

        return $courses[$courseid] ?? null;
    }

    /**
     * The per-course entry every population hands on, built from the row that won the course.
     *
     * @param int $courseid The row's course.
     * @param int $ueid The row's user_enrolments id.
     * @param array $row The row.
     * @return array 'courseid', 'ueid', 'timecreated' (the row's since(), not always its creation), 'timeaccess',
     *     'isfavourite', 'completed'.
     */
    private static function entry(int $courseid, int $ueid, array $row): array {
        return [
            'courseid' => $courseid,
            'ueid' => $ueid,
            'timecreated' => self::since($row),
            'timeaccess' => $row[self::TIMEACCESS],
            'isfavourite' => $row[self::ISFAVOURITE] === 1,
            'completed' => ($row[self::COMPLETED] ?? 0) === 1,
        ];
    }
}
