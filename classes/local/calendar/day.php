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
 * A day's items for the calendar strip (ADR-014 decisions 7 and 11).
 *
 * @package    block_compass
 * @copyright  2026 Anderson Blaine
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace block_compass\local\calendar;

use block_compass\local\calendar_cache;
use block_compass\local\category_meta;
use block_compass\local\config;
use block_compass\local\course_meta;
use block_compass\local\days;
use block_compass\local\filters;
use block_compass\local\plaintext;
use core\output\renderer_base;
use core\url;
use core_calendar\external\event_exporter;
use core_calendar\external\events_related_objects_cache;
use core_calendar\local\api;
use core_calendar\local\event\entities\action_event_interface;
use core_calendar\local\event\entities\event_interface;
use core_course\output\activity_icon;

/**
 * One day's items, in the block's allowlist, for the learning or the teaching view.
 *
 * The answer is {date, view, items, truncated}: items is a list of at most LIMIT entries, each
 * with exactly the ALLOWLIST keys, and truncated says the day held more (the client links to
 * core's day view for the rest).
 *
 * The learning day is core's truth: \core_calendar\local\api::get_events() over the day with the
 * filter calendar_get_view() passes, for the learning courses, then one statement of the block's
 * own for what core's entity does not carry, then core's exporter. The teaching day is the strip's
 * own counted statement over the day, with the grading statement's count on each grading item,
 * exported without callbacks: core would drop a class deadline for a non-participant, after paying
 * the callbacks to learn it (decision 11).
 *
 * Both pipelines take an instant range, not a date: a day passes its bounds ({@see bounds()}), and
 * Up next ({@see soon}, ADR-016 decision 4) a range of its own, through the same steps.
 *
 * A day opened once in a sign-in is kept in the strip's cache entry, so reopening it exports nothing
 * again: it costs the two reads that ask whether its sets still hold (decision 8, {@see get()}). A kept day
 * goes with its entry when an enrolment or an enrolment method changes, an enrolment starts or ends, the
 * user's roles or groups change, or a role's capabilities do ({@see strip::revalidated()},
 * {@see calendar_cache::is_fresh()}, {@see \block_compass\observer::access_changed()}); its items of a
 * course hidden since are left out ({@see shown()}). Residual: a kept day lags an edit of its events until TTL (ADR-014).
 *
 * @package    block_compass
 * @copyright  2026 Anderson Blaine
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class day {
    /** @var int Items a day returns at most, core's ceiling for action lists (decision 7). */
    public const LIMIT = 50;

    /**
     * @var string[] The keys an item carries: the allowlist of decision 7, with ADR-016 decision 4's
     *     timeduration (seconds, 0 for an instant), so a client can tell an event in progress from one that ended.
     */
    public const ALLOWLIST = [
        'id', 'name', 'courseid', 'courseshortname', 'modulename', 'purpose', 'iconurl', 'timestart', 'timeduration',
        'viewurl', 'action', 'kind', 'graded', 'gradedsoon', 'criterion', 'lateuntil', 'starred',
    ];

    /**
     * @var string The member of a built day that maps each category event's id to its category id, kept in the
     *     stored day so {@see shown()} can ask the category again; get() returns no day that carries it.
     */
    public const CATEGORIES = 'eventcategories';

    /**
     * @var string The member of a built day that maps each open item's event id to its deadline (time, eventtype,
     *     cutoff), kept in the stored day so {@see shown()} can tell what is late now; never returned either.
     */
    public const DEADLINES = 'eventdeadlines';

    /**
     * A day of the current user's window, from the sign-in's cache entry when it was opened before.
     *
     * The strip's entry is read (or rebuilt) first: its sets are the day's course, group and
     * category sets, and its freshness is the day's. Before a day is served or built, the sets are
     * checked against the enrolment stamp and the user's groups, and the entry is rebuilt, its days gone,
     * when either differs ({@see strip::revalidated()}): a user who left a course or a group inside TTL,
     * or whose enrolment method was disabled, which no event about the user says, is not shown its events.
     * That costs two reads, on a reopened day too.
     *
     * @param int $userid The current user.
     * @param string $date The day, Y-m-d in the user's timezone.
     * @param string $view learning or teaching.
     * @param int $now Unix time to treat as now.
     * @param int $signin The sign-in marker, $USER->currentlogin.
     * @param \DateTimeZone $tz The user's timezone.
     * @param renderer_base|\Closure $output A renderer, or a closure that returns one. Only a cache
     *     miss calls it: fetching core's renderer initialises the theme and core's globally available
     *     filters (moodle_page::initialise_theme_and_output(), a recordset: three reads on
     *     PostgreSQL), which a reopened day must not pay.
     * @return array|null The day's answer, or null when the date is not a day of the window or the
     *     view is not one of strip::VIEWS; the service turns null into its own error.
     */
    public static function get(
        int $userid,
        string $date,
        string $view,
        int $now,
        int $signin,
        \DateTimeZone $tz,
        renderer_base|\Closure $output
    ): ?array {
        if (!in_array($view, strip::VIEWS, true) || !self::in_window($date, strip::window($now, $tz))) {
            return null;
        }
        // The sets suffice for a day: an entry that only counted is not completed here (amendment 11).
        $entry = strip::entry($userid, $now, $signin, $tz, false);
        // Asked before a stored day too (two reads): a disabled enrolment method names no user, so no event drops the entry.
        $entry = strip::revalidated($userid, $entry, $now, $signin, $tz);
        $key = calendar_cache::day_key($view, $date);
        if (isset($entry['days'][$key])) {
            // Kept under the entry's sets: a course hidden since then names nothing, nor a category no longer listed.
            return self::shown($entry['days'][$key], $userid, $now);
        }
        $day = self::build($userid, $date, $view, $entry['sets'], $now, $tz, $output instanceof \Closure ? $output() : $output);
        calendar_cache::set_day($userid, $entry, $key, $day);
        // Built now, its items passed every rule at the build: only the stored copy needs these.
        unset($day[self::DEADLINES]);
        unset($day[self::CATEGORIES]);

        return $day;
    }

    /**
     * A stored day as it stands now: what became late says so, and the items the strip may no longer name are
     * out: of a course not strictly visible now ({@see strip::visible_courses()}), or a category event of a
     * category the viewer may no longer list.
     *
     * An item's kind was decided at the build. An open one whose deadline has passed since is late now with its
     * cut-off date, or leaves the day if the activity closed with it ({@see overdue()}).
     *
     * A day is kept in the entry for the sign-in (decision 8) and the entry outlives a hide: core's
     * course_updated drops the course layer's entry, and course_category_updated the category layer's, never
     * the user's (ADR-001). A category event carries no course (courseid 0), so the build records its category
     * (CATEGORIES) and the day keeps it only while {@see category_meta::lists_courses()} holds there for the
     * viewer, the rule the build applied ({@see strip::collect()} for the teaching view, core's
     * is_uservisible() for the learning one) and news::listable() applies (re-audit 2026-12-07, R-02). A
     * category the layer no longer holds (deleted) lists nothing. A personal event or one of the site stays.
     * A day stored before CATEGORIES existed keeps its category events: the upgrade purges every cache. The
     * truncated flag is the day's as built. The answer never carries CATEGORIES or DEADLINES. Reads: none while the
     * course and category layers hold the items' courses and categories; one statement for each layer's
     * misses, which a hide's own delete makes.
     *
     * @param array $day A day as get() stores it.
     * @param int $userid The viewer.
     * @param int $now Unix time to treat as now.
     * @return array The day, its items filtered, without CATEGORIES and DEADLINES.
     */
    public static function shown(array $day, int $userid, int $now): array {
        $day['items'] = self::overdue($day['items'], $day[self::DEADLINES] ?? [], $now);
        unset($day[self::DEADLINES]);
        $categoryof = array_map('intval', $day[self::CATEGORIES] ?? []);
        unset($day[self::CATEGORIES]);
        $ids = [];
        foreach ($day['items'] as $item) {
            $courseid = (int) $item['courseid'];
            if ($courseid !== 0 && $courseid !== (int) SITEID) {
                $ids[$courseid] = $courseid;
            }
        }
        if (!$ids && !$categoryof) {
            return $day;
        }
        $named = $ids ? array_flip(strip::visible_courses($ids)) : [];
        $listed = $categoryof ? self::listed_categories($categoryof, $userid) : [];
        $day['items'] = array_values(array_filter(
            $day['items'],
            function (array $item) use ($ids, $named, $categoryof, $listed): bool {
                $courseid = (int) $item['courseid'];
                if (isset($ids[$courseid]) && !isset($named[$courseid])) {
                    return false;
                }
                $categoryid = $categoryof[(int) $item['id']] ?? 0;

                return $categoryid === 0 || isset($listed[$categoryid]);
            }
        ));

        return $day;
    }

    /**
     * A stored day's items with the open work whose deadline has passed made late, or left out where it closed.
     *
     * No read and no callback: {@see strip::still_open()} decides it as the strip's own counts do
     * ({@see strip::payload()}).
     *
     * @param array $items The day's items.
     * @param array $deadlines Event id => time, eventtype and cutoff, from {@see deadlines()}.
     * @param int $now Unix time to treat as now.
     * @return array The items, in their order.
     */
    private static function overdue(array $items, array $deadlines, int $now): array {
        $kept = [];
        foreach ($items as $item) {
            $deadline = $deadlines[(int) $item['id']] ?? null;
            if ($deadline !== null && $deadline['time'] < $now) {
                if (!strip::still_open($deadline['eventtype'], $deadline['cutoff'], $now)) {
                    continue;
                }
                $item['kind'] = 'late';
                $item['gradedsoon'] = false;
                $item['lateuntil'] = $deadline['cutoff'];
            }
            $kept[] = $item;
        }

        return $kept;
    }

    /**
     * The deadline of each open item of a learning day, for DEADLINES.
     *
     * @param array $kept List of [event, fact, kind], from {@see learning_kept()}.
     * @return array Event id => time, eventtype and cutoff.
     */
    private static function deadlines(array $kept): array {
        $deadlines = [];
        foreach ($kept as [$event, $fact, $kind]) {
            if (in_array($kind, strip::OPEN_KINDS, true)) {
                $deadlines[(int) $event->get_id()] = [
                    'time' => $event->get_times()->get_sort_time()->getTimestamp(),
                    'eventtype' => (string) ($fact->eventtype ?? ''),
                    'cutoff' => (int) ($fact->cutoffdate ?? 0),
                ];
            }
        }

        return $deadlines;
    }

    /**
     * Of the given categories, those whose items the viewer may see now ({@see category_meta::lists_courses()}).
     *
     * @param int[] $categoryids Category ids, any order, repeats allowed.
     * @param int $userid The viewer.
     * @return array Category id => true for each one listed.
     */
    private static function listed_categories(array $categoryids, int $userid): array {
        $listed = [];
        foreach (category_meta::get_many($categoryids) as $id => $entry) {
            if (category_meta::lists_courses($entry, $userid)) {
                $listed[(int) $id] = true;
            }
        }

        return $listed;
    }

    /**
     * The category of each category event among a day's events, for CATEGORIES.
     *
     * A category event is one with a category and no course module (calendar_event::calculate_context() reads
     * it the same way), as {@see strip::collect()} tells one from the counted statement's row.
     *
     * @param event_interface[] $events The learning events the day exports.
     * @return array Event id => category id.
     */
    private static function event_categories(array $events): array {
        $categoryof = [];
        foreach ($events as $event) {
            $category = $event->get_course_module() ? null : $event->get_category();
            if ($category) {
                $categoryof[(int) $event->get_id()] = (int) $category->get('id');
            }
        }

        return $categoryof;
    }

    /**
     * Whether a string is a calendar date inside the window.
     *
     * @param string $date The candidate, expected Y-m-d.
     * @param array $window From strip::window().
     * @return bool
     */
    public static function in_window(string $date, array $window): bool {
        if (!preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $date, $m) || !checkdate((int) $m[2], (int) $m[3], (int) $m[1])) {
            return false;
        }

        return $date >= $window['firstday'] && $date <= $window['lastday'];
    }

    /**
     * Compute a day: no cache read or write.
     *
     * @param int $userid The current user.
     * @param string $date The day, Y-m-d in the user's timezone.
     * @param string $view learning or teaching.
     * @param array $sets The sets strip::compute() returns.
     * @param int $now Unix time to treat as now.
     * @param \DateTimeZone $tz The user's timezone.
     * @param renderer_base $output A renderer.
     * @return array date, view, items, truncated, and CATEGORIES and, for the learning view, DEADLINES
     *     ({@see shown()}), which get() stores and never returns.
     */
    public static function build(
        int $userid,
        string $date,
        string $view,
        array $sets,
        int $now,
        \DateTimeZone $tz,
        renderer_base $output
    ): array {
        $sources = config::calendar_sources();
        [$from, $to] = self::bounds($date, $tz);
        if ($view === 'teaching') {
            $result = self::teaching($userid, $from, $to, $sets, $sources, $now, $tz, $output);
        } else {
            $result = self::learning(
                $userid,
                $from,
                $to,
                $sets['learning'],
                strip::groups_in($sets['groups'], $sets['learning']),
                $sets['categories'],
                $sources,
                $now,
                $tz,
                $output,
                self::starred($sets)
            );
        }

        return ['date' => $date, 'view' => $view] + $result;
    }

    /**
     * The courses of the entry's set the user starred: the inventory's favourite flag, the fact the
     * strip already weighs (decision 4), so a day's "Starred course" badge needs no read. Whether
     * the badge shows is the client's, behind enable_favourites, which hides the star's UI.
     *
     * @param array $sets The sets strip::compute() returns.
     * @return int[] Course ids.
     */
    public static function starred(array $sets): array {
        $starred = [];
        foreach ($sets['courses'] as $courseid => $course) {
            if ($course['isfavourite']) {
                $starred[] = (int) $courseid;
            }
        }

        return $starred;
    }

    /**
     * The learning day's items over the default sources: the learning() pipeline without the cap flag.
     *
     * @param int $userid The current user.
     * @param string $date The day, Y-m-d in the user's timezone.
     * @param int[] $courseids The learning courses.
     * @param int[] $groupids The user's groups in them.
     * @param int $now Unix time to treat as now.
     * @param \DateTimeZone $tz The user's timezone.
     * @param renderer_base $output A renderer, fetched before any meter starts.
     * @return array List of items, each with exactly the ALLOWLIST keys, at most LIMIT.
     */
    public static function items(
        int $userid,
        string $date,
        array $courseids,
        array $groupids,
        int $now,
        \DateTimeZone $tz,
        renderer_base $output
    ): array {
        $sources = config::calendar_sources();
        [$from, $to] = self::bounds($date, $tz);

        return self::learning($userid, $from, $to, $courseids, $groupids, [], $sources, $now, $tz, $output)['items'];
    }

    /**
     * The learning items of a range: core's pipeline, kinds by decision 4, the first LIMIT exported.
     *
     * get_day passes a day's bounds ({@see bounds()}); Up next composes the same steps itself
     * ({@see learning_kept()}, {@see export_learning()}) to apply its time rule before the cap.
     *
     * @param int $userid The current user.
     * @param int $from First instant, inclusive.
     * @param int $to Last instant, inclusive.
     * @param int[] $courseids The learning courses.
     * @param int[] $groupids The user's groups in them.
     * @param int[] $categoryids The categories whose events count; empty for none.
     * @param string[] $sources The calendar sources.
     * @param int $now Unix time to treat as now.
     * @param \DateTimeZone $tz The user's timezone.
     * @param renderer_base $output A renderer.
     * @param int[] $starred The courses of the set the user starred, from the entry's sets ({@see starred()}).
     * @return array items, truncated, and CATEGORIES and DEADLINES for the items exported ({@see shown()}).
     */
    public static function learning(
        int $userid,
        int $from,
        int $to,
        array $courseids,
        array $groupids,
        array $categoryids,
        array $sources,
        int $now,
        \DateTimeZone $tz,
        renderer_base $output,
        array $starred = []
    ): array {
        $kept = self::learning_kept($userid, $from, $to, $courseids, $groupids, $categoryids, $sources, $now, $tz);
        $exported = array_slice($kept, 0, self::LIMIT);

        return [
            'items' => self::export_learning($exported, $output, $starred),
            'truncated' => count($kept) > self::LIMIT,
            self::CATEGORIES => self::event_categories(array_column($exported, 0)),
            self::DEADLINES => self::deadlines($exported),
        ];
    }

    /**
     * The learning events of a range that decision 4 shows, with their facts and kinds: nothing exported.
     *
     * Grading work is the teaching day's, so gradingdue is left out here. Core's action callbacks
     * have run (api::get_events() builds the entities), so an action that is not actionable (a
     * submitted, attempted or closed item) is already no action, and kind() drops it unless
     * completion recorded it done. In core's order (the vault's).
     *
     * @param int $userid The current user.
     * @param int $from First instant, inclusive.
     * @param int $to Last instant, inclusive.
     * @param int[] $courseids The learning courses.
     * @param int[] $groupids The user's groups in them.
     * @param int[] $categoryids The categories whose events count; empty for none.
     * @param string[] $sources The calendar sources.
     * @param int $now Unix time to treat as now.
     * @param \DateTimeZone $tz The user's timezone.
     * @return array List of [event_interface, fact record or null, kind].
     */
    public static function learning_kept(
        int $userid,
        int $from,
        int $to,
        array $courseids,
        array $groupids,
        array $categoryids,
        array $sources,
        int $now,
        \DateTimeZone $tz
    ): array {
        $events = self::readable(self::events($userid, $courseids, $groupids, $from, $to, $categoryids), $courseids);
        $facts = self::facts($userid, $events, $groupids);
        $window = strip::window($now, $tz);
        $kept = [];
        foreach ($events as $event) {
            $fact = $facts[$event->get_id()] ?? null;
            if ($event->get_type() === strip::GRADINGDUE || !self::source_admits($event, $fact, $sources)) {
                continue;
            }
            $kind = self::kind($event, $fact, $window, $tz, $now);
            if ($kind !== null) {
                $kept[] = [$event, $fact, $kind];
            }
        }

        return $kept;
    }

    /**
     * The events whose course the strip may still name: none of a course hidden or being deleted since the entry's build.
     *
     * The learning courses are the entry's set, decided at its build (strip::courses(), c.visible = 1); core's
     * vault filters only the event's and the module's visible flags (raw_event_retrieval_strategy), and the
     * filter of events() asks the module's uservisible, never the course's. So an event is kept when its course
     * (the entity's course; a module event core stored without one is given its module's,
     * event_abstract_factory) is 0, the site, or one of $courseids that {@see strip::visible_courses()} keeps.
     * One filter over every event, after the vault: a group event or a learner's own override is found by its
     * group or user, not by the course ids, and goes too. The strip's past applies the same rule
     * ({@see strip::past()}).
     *
     * @param event_interface[] $events From events().
     * @param int[] $courseids The learning courses the events were asked for.
     * @return event_interface[] The events kept, in order.
     */
    private static function readable(array $events, array $courseids): array {
        if (!$events) {
            return $events;
        }
        $named = array_flip(strip::visible_courses($courseids));
        $kept = [];
        foreach ($events as $event) {
            $course = $event->get_course();
            $courseid = $course ? (int) $course->get('id') : 0;
            if ($courseid === 0 || $courseid === (int) SITEID || isset($named[$courseid])) {
                $kept[] = $event;
            }
        }

        return $kept;
    }

    /**
     * The day's first and last instant in the user's timezone.
     *
     * @param string $date Y-m-d.
     * @param \DateTimeZone $tz The user's timezone.
     * @return int[] [start, end], both inclusive, as calendar_get_view() bounds a day.
     */
    public static function bounds(string $date, \DateTimeZone $tz): array {
        return [days::start($date, $tz), days::start(days::move($date, '+1 day'), $tz) - 1];
    }

    /**
     * The day's events as core's day view selects them.
     *
     * \core_calendar\local\api::get_events() over the day's timestart range with the filter
     * calendar_get_view() passes (calendar/lib.php, the closure after api::get_events()): an
     * activity's event survives when its cm_info is uservisible, a category's when the category
     * is. limitnum 0, as calendar_get_view() asks for a day (calendar/lib.php, $eventlimit): the
     * vault fetches one page and stops instead of paying the raw strategy again for an empty page.
     *
     * @param int $userid The current user.
     * @param int[] $courseids The course set; SITEID is added here.
     * @param int[] $groupids The user's groups.
     * @param int $start First instant, inclusive.
     * @param int $end Last instant, inclusive.
     * @param int[] $categoryids The categories whose events count; empty for none.
     * @return event_interface[]
     */
    public static function events(
        int $userid,
        array $courseids,
        array $groupids,
        int $start,
        int $end,
        array $categoryids = []
    ): array {
        strip::require_core();

        return api::get_events(
            $start,
            $end,
            null,
            null,
            null,
            null,
            0,
            null,
            [$userid],
            $groupids,
            array_merge($courseids, [SITEID]),
            $categoryids,
            true,
            true,
            function ($event) {
                if ($proxy = $event->get_course_module()) {
                    return $proxy->get_proxied_instance()->uservisible;
                }
                if ($proxy = $event->get_category()) {
                    return $proxy->get_proxied_instance()->is_uservisible();
                }

                return true;
            }
        );
    }

    /**
     * What core's event entity does not carry, for the day's activity events: one statement.
     *
     * The entity has no event type (event_mapper builds no 'type'), so an activity event that
     * came back without an action cannot tell a standard event (a quiz's "open") from an action
     * event whose callback returned nothing (done, submitted, closed) without reading the row.
     * The same statement reads completion, the grade item, the completion criterion and the cut-off
     * date an assignment has for the user ({@see strip::cutoff()}) for the badges.
     * Index: event primary key, then modules (name), course_modules (instance),
     * course_modules_completion unique (userid, coursemoduleid), grade_items
     * (itemtype, itemmodule, iteminstance, courseid), course_completion_criteria (course),
     * those of strip::cutoff(). Bound: the day's activity event ids.
     *
     * @param int $userid The current user.
     * @param event_interface[] $events From events().
     * @param int[] $groupids The user's groups in the events' courses.
     * @return array Event id => record (type, eventtype, completionstate, gradeitemid, criterionid, cutoffdate).
     */
    public static function facts(int $userid, array $events, array $groupids): array {
        global $DB;

        $ids = [];
        foreach ($events as $event) {
            if ($event->get_course_module()) {
                $ids[] = (int) $event->get_id();
            }
        }
        if (!$ids) {
            return [];
        }
        [$in, $params] = $DB->get_in_or_equal($ids, SQL_PARAMS_NAMED, 'ev');
        [$cutoff, $cutoffjoins, $cutoffparams] = strip::cutoff($userid, $groupids, 'f');
        $params += $cutoffparams + [
            'userid' => $userid,
            'gradenone' => GRADE_TYPE_NONE,
            'crittype' => COMPLETION_CRITERIA_TYPE_ACTIVITY,
        ];

        return $DB->get_records_sql(
            "SELECT e.id, e.type, e.eventtype, cmc.completionstate, gi.id AS gradeitemid, ccc.id AS criterionid,
                    {$cutoff} AS cutoffdate
               FROM {event} e
               JOIN {modules} mo ON mo.name = e.modulename
               JOIN {course_modules} cm ON cm.instance = e.instance AND cm.module = mo.id
          LEFT JOIN {course_modules_completion} cmc ON cmc.userid = :userid AND cmc.coursemoduleid = cm.id
          LEFT JOIN {grade_items} gi ON gi.itemtype = 'mod' AND gi.itemmodule = e.modulename
                                    AND gi.iteminstance = e.instance AND gi.courseid = cm.course
                                    AND gi.itemnumber = 0 AND gi.gradetype <> :gradenone
          LEFT JOIN {course_completion_criteria} ccc ON ccc.course = cm.course AND ccc.criteriatype = :crittype
                                                    AND ccc.moduleinstance = cm.id
             {$cutoffjoins}
              WHERE e.id {$in}",
            $params,
            0,
            count($ids)
        );
    }

    /**
     * Whether the calendar sources admit an event, by the same reading as the strip's statement.
     *
     * An action event is a deadline; any other activity event belongs to the course source; any
     * other event to the source named by its eventtype, and an eventtype no source names (a
     * component's own) to none ({@see strip::future()}).
     *
     * @param event_interface $event The event.
     * @param \stdClass|null $fact Its row from facts(), null for a non-activity event.
     * @param string[] $sources The calendar sources.
     * @return bool
     */
    private static function source_admits(event_interface $event, ?\stdClass $fact, array $sources): bool {
        if ($fact !== null) {
            $source = (int) $fact->type === CALENDAR_EVENT_TYPE_ACTION ? 'deadlines' : 'course';
        } else if ($event instanceof action_event_interface) {
            $source = 'deadlines';
        } else {
            $source = $event->get_type();
        }

        return in_array($source, $sources, true);
    }

    /**
     * Kept learning events through core's exporter, reduced to the allowlist.
     *
     * Exported through event_exporter with events_related_objects_cache, as core's day view does.
     *
     * @param array $kept List of [event, fact, kind], from learning_kept().
     * @param renderer_base $output A renderer.
     * @param int[] $starred The courses the user starred.
     * @return array List of items, each with exactly the ALLOWLIST keys.
     */
    public static function export_learning(array $kept, renderer_base $output, array $starred): array {
        $cache = new events_related_objects_cache(array_column($kept, 0));
        // Every name below is formatted in a context on the preloaded paths (the event's, and the
        // course's for the course short name), so one read fills the filter cache for all of them;
        // never in $PAGE's, which validate_context() leaves on the user context.
        $contexts = [];
        foreach ($kept as [$event]) {
            $contexts[] = $cache->get_context($event);
        }
        filters::preload($contexts);
        $items = [];
        foreach ($kept as [$event, $fact, $kind]) {
            $context = $cache->get_context($event);
            $course = $cache->get_course($event);
            $exported = (new event_exporter($event, ['context' => $context, 'course' => $course]))->export($output);
            $action = null;
            if (isset($exported->action)) {
                $action = [
                    'name' => (string) $exported->action->name,
                    'url' => (string) $exported->action->url,
                    'itemcount' => (int) $exported->action->itemcount,
                    'actionable' => (bool) $exported->action->actionable,
                ];
            }
            $items[] = [
                'id' => (int) $event->get_id(),
                'name' => plaintext::format($event->get_name(), $context),
                'courseid' => $course ? (int) $course->id : 0,
                'courseshortname' => $course ? plaintext::format(
                    $course->shortname,
                    $context->get_course_context(false) ?: $context
                ) : '',
                'modulename' => $event->get_course_module() ? (string) $event->get_course_module()->get('modname') : '',
                'purpose' => (string) $exported->purpose,
                'iconurl' => self::icon_url($exported->icon, $output),
                'timestart' => (int) $exported->timestart,
                // The exporter's end minus start (event_exporter_base), the entity's get_end_time() underneath.
                'timeduration' => (int) $exported->timeduration,
                'viewurl' => (string) $exported->viewurl,
                'action' => $action,
                'kind' => $kind,
                'graded' => $fact !== null && $fact->gradeitemid !== null,
                'gradedsoon' => $kind === 'gradedsoon',
                'criterion' => $fact !== null && $fact->criterionid !== null,
                'lateuntil' => $kind === 'late' && $fact !== null ? (int) $fact->cutoffdate : 0,
                'starred' => $course && in_array((int) $course->id, $starred, true),
            ];
        }

        return $items;
    }

    /**
     * An event's kind, or null when decision 4 does not show it.
     *
     * An action that is actionable is open, and late once its time is before now, earlier today included:
     * the boundary is the instant, as {@see strip::collect()} counts it (decision 5). An action that is not
     * actionable, or an activity event without one, is dropped unless completion recorded it done; a
     * standard event is an event.
     *
     * @param event_interface $event The event.
     * @param \stdClass|null $fact Its row from facts(), null for a non-activity event.
     * @param array $window From strip::window().
     * @param \DateTimeZone $tz The user's timezone.
     * @param int $now Unix time to treat as now.
     * @return string|null
     */
    private static function kind(
        event_interface $event,
        ?\stdClass $fact,
        array $window,
        \DateTimeZone $tz,
        int $now
    ): ?string {
        $done = $fact !== null && $fact->completionstate !== null && (int) $fact->completionstate !== COMPLETION_INCOMPLETE;
        if ($event instanceof action_event_interface) {
            if (!$event->get_action()->is_actionable()) {
                return $done ? 'done' : null;
            }
            $time = $event->get_times()->get_sort_time()->getTimestamp();
            if ($time < $now) {
                return 'late';
            }
            if ($fact === null || $fact->gradeitemid === null) {
                return 'todo';
            }

            $day = strip::local_day($time, $tz);

            return ($day === $window['today'] || $day === $window['tomorrow']) ? 'gradedsoon' : 'graded';
        }
        if ($fact === null || (int) $fact->type === CALENDAR_EVENT_TYPE_STANDARD) {
            return 'event';
        }

        return $done ? 'done' : null;
    }

    /**
     * The teaching items of a range: the strip's own rows, grading counts on, no callbacks.
     *
     * The rows are the counted statement's over the range and collect()'s teaching items, the same
     * rules the strip's teaching view counted, plus the events of both views ({@see teaching_kept()}).
     * Kinds: grade and gradesoon carry a Grade action (mod_assign_core_calendar_provide_event_action()'s
     * grader URL and count waiting, named with this plugin's cal_act_grade verb rather than core's
     * gradeverb, which Portuguese reads as "Nota", a noun); class carries a View action to the
     * activity; an event carries none. Names come from one statement over the kept ids, since the
     * strip's statement does not carry them ({@see export_teaching_items()}).
     *
     * @param int $userid The current user.
     * @param int $from First instant, inclusive.
     * @param int $to Last instant, inclusive.
     * @param array $sets The sets strip::compute() returns.
     * @param string[] $sources The calendar sources.
     * @param int $now Unix time to treat as now.
     * @param \DateTimeZone $tz The user's timezone.
     * @param renderer_base $output A renderer.
     * @return array items, truncated, and CATEGORIES for the items exported ({@see shown()}).
     */
    private static function teaching(
        int $userid,
        int $from,
        int $to,
        array $sets,
        array $sources,
        int $now,
        \DateTimeZone $tz,
        renderer_base $output
    ): array {
        [$kept] = self::teaching_kept($userid, $from, $to, $sets, $sources, $now, $tz);
        $truncated = count($kept) > self::LIMIT;
        $kept = array_slice($kept, 0, self::LIMIT);
        if (!$kept) {
            return ['items' => [], 'truncated' => false, self::CATEGORIES => []];
        }
        $names = self::names(array_map(fn(array $item): int => (int) $item['row']->id, $kept));
        // The counted statement's own reading of a category event ({@see strip::collect()}).
        $categoryof = [];
        foreach ($kept as $item) {
            $row = $item['row'];
            if ($row->cmid === null && (int) ($row->eventcategoryid ?? 0) > 0) {
                $categoryof[(int) $row->id] = (int) $row->eventcategoryid;
            }
        }

        return [
            'items' => self::export_teaching_items($kept, $names, $sets, $output),
            'truncated' => $truncated,
            self::CATEGORIES => $categoryof,
        ];
    }

    /**
     * The teaching items of a range from the counted statement: nothing named, nothing exported.
     *
     * An item is kept when it belongs to the teaching view (or both) and its time (the row's
     * sorttime: timesort for an action event, timestart otherwise) lies in the range, or it is an event
     * that started earlier and is still on at $from, as core's vault finds one on the learning side.
     *
     * @param int $userid The current user.
     * @param int $from First instant, inclusive.
     * @param int $to Last instant, inclusive.
     * @param array $sets The sets strip::compute() returns.
     * @param string[] $sources The calendar sources.
     * @param int $now Unix time to treat as now.
     * @param \DateTimeZone $tz The user's timezone.
     * @return array [list of items from strip::collect(), whether the statement hit strip::FUTURE_LIMIT].
     */
    public static function teaching_kept(
        int $userid,
        int $from,
        int $to,
        array $sets,
        array $sources,
        int $now,
        \DateTimeZone $tz
    ): array {
        $rows = strip::future(
            $userid,
            array_keys($sets['courses']),
            $sets['teaching'],
            array_keys($sets['groups']),
            $sets['categories'],
            $sources,
            $now,
            $from,
            $to + 1,
            strip::ongoing($sets, $from)
        );
        [$items] = strip::collect($userid, $rows, $sets, $now, strip::window($now, $tz), $tz);
        $kept = [];
        foreach ($items as $item) {
            $time = (int) $item['row']->sorttime;
            $on = $time >= $from || ($item['kind'] === 'event' && $time + (int) $item['row']->timeduration > $from);
            if ($item['view'] !== 'learning' && $on && $time <= $to) {
                $kept[] = $item;
            }
        }

        return [$kept, count($rows) >= strip::FUTURE_LIMIT];
    }

    /**
     * Kept teaching items in the allowlist's shape, their names and course short names formatted.
     *
     * @param array $kept Items from teaching_kept(), at most LIMIT.
     * @param array $names Their rows from names(), keyed by event id.
     * @param array $sets The sets strip::compute() returns.
     * @param renderer_base $output A renderer.
     * @return array List of items, each with exactly the ALLOWLIST keys.
     */
    public static function export_teaching_items(array $kept, array $names, array $sets, renderer_base $output): array {
        $courses = course_meta::get_many(array_column($kept, 'courseid'));
        // The names are formatted in the module context, the short names in the course context:
        // one read fills the filter cache for both and for every ancestor.
        $contexts = [];
        foreach ($kept as $item) {
            $contexts[] = self::event_context($item['row'], $courses[(int) $item['courseid']] ?? null);
            if ($item['row']->cmid !== null) {
                $contexts[] = \core\context\module::instance((int) $item['row']->cmid);
            }
        }
        filters::preload($contexts);
        $exported = [];
        $starred = self::starred($sets);
        foreach ($kept as $item) {
            $exported[] = self::export_teaching($item, $names[(int) $item['row']->id] ?? null, $courses, $output)
                + ['starred' => in_array((int) $item['courseid'], $starred, true)];
        }

        return $exported;
    }

    /**
     * The context a teaching item's name and course are formatted in, when it has no activity.
     *
     * Mirrors {@see \calendar_event::calculate_context()}, the context core's event exporter formats an
     * event in on the learning side: a category event in its category's context, an event of a course
     * in that course's, a personal event in its owner's user context, and the system context only when
     * none of these applies. A filter enabled at a category or a user context is then applied here as
     * core applies it.
     *
     * @param \stdClass $row A row from strip::future().
     * @param array|null $course The item's course entry from course_meta::get_many(), null for none.
     * @return \core\context
     */
    private static function event_context(\stdClass $row, ?array $course): \core\context {
        $categoryid = (int) ($row->eventcategoryid ?? 0);
        if ($categoryid > 0) {
            $category = \core\context\coursecat::instance($categoryid, IGNORE_MISSING);
            if ($category) {
                return $category;
            }
        }
        if ($course !== null) {
            return course_meta::context_of($course);
        }
        $userid = (int) ($row->eventuserid ?? 0);
        if ($userid > 0) {
            $context = \core\context\user::instance($userid, IGNORE_MISSING);
            if ($context) {
                return $context;
            }
        }
        return \core\context\system::instance();
    }

    /**
     * Names, start and duration of the kept teaching items: one statement.
     *
     * Index: event primary key. Bound: the ids passed (at most LIMIT from a day, at most soon::LIMIT
     * from Up next).
     *
     * @param int[] $ids Event ids.
     * @return array Event id => record (name, timestart, timeduration).
     */
    public static function names(array $ids): array {
        global $DB;

        [$in, $params] = $DB->get_in_or_equal($ids, SQL_PARAMS_NAMED, 'tn');

        return $DB->get_records_sql(
            "SELECT e.id, e.name, e.timestart, e.timeduration
               FROM {event} e
              WHERE e.id {$in}",
            $params,
            0,
            count($ids)
        );
    }

    /**
     * One teaching item in the allowlist's shape.
     *
     * The view URL and the icon are built the way core's exporters build them (event_exporter_base:
     * the calendar's day view anchored on the event; event_icon_exporter: the activity's monologo, or
     * core's icon for the event's type), from the row instead of the entity, so no callback and no
     * modinfo runs.
     *
     * @param array $item An item from strip::collect().
     * @param \stdClass|null $event Its row from names(), null if the event vanished meanwhile.
     * @param array $courses Course entries from course_meta::get_many().
     * @param renderer_base $output A renderer.
     * @return array The item, with the ALLOWLIST keys but the last, starred, which export_teaching_items() adds.
     */
    private static function export_teaching(array $item, ?\stdClass $event, array $courses, renderer_base $output): array {
        $row = $item['row'];
        $courseid = (int) $item['courseid'];
        $course = $courses[$courseid] ?? null;
        $coursecontext = $course !== null ? course_meta::context_of($course) : null;
        $context = $row->cmid !== null ? \core\context\module::instance((int) $row->cmid) : self::event_context($row, $course);
        $modname = (string) $row->modulename;
        $timestart = $event !== null ? (int) $event->timestart : (int) $row->sorttime;
        $duration = $event !== null ? (int) $event->timeduration : 0;

        $action = null;
        if ($item['kind'] === 'grade' || $item['kind'] === 'gradesoon') {
            $action = [
                'name' => get_string('cal_act_grade', 'block_compass'),
                'url' => (new url('/mod/assign/view.php', ['id' => (int) $row->cmid, 'action' => 'grader']))->out(false),
                'itemcount' => (int) $item['waiting'],
                'actionable' => true,
            ];
        } else if ($item['kind'] === 'class' && $row->cmid !== null) {
            $action = [
                'name' => get_string('view'),
                'url' => (new url('/mod/' . $modname . '/view.php', ['id' => (int) $row->cmid]))->out(false),
                'itemcount' => 1,
                'actionable' => true,
            ];
        }

        $iconurl = '';
        $purpose = 'none';
        if ($modname !== '') {
            $icon = activity_icon::from_modname($modname);
            $iconurl = $icon->get_icon_url($output)->out(false);
            $purpose = (string) plugin_supports('mod', $modname, FEATURE_MOD_PURPOSE, 'none');
        } else {
            $iconurl = $output->image_url(self::icon_key($row), 'core')->out(false);
        }

        $viewurl = new url('/calendar/view.php', ['view' => 'day', 'course' => $courseid, 'time' => (int) $row->sorttime]);
        $viewurl->set_anchor('event_' . (int) $row->id);

        return [
            'id' => (int) $row->id,
            'name' => $event !== null ? plaintext::format($event->name, $context) : '',
            'courseid' => $courseid,
            'courseshortname' => $course !== null
                ? plaintext::format($course['shortname'], $coursecontext)
                : '',
            'modulename' => $modname,
            'purpose' => $purpose,
            'iconurl' => $iconurl,
            'timestart' => $timestart,
            'timeduration' => $duration,
            'viewurl' => $viewurl->out(false),
            'action' => $action,
            'kind' => $item['kind'],
            'graded' => $row->gradeitemid !== null,
            'gradedsoon' => false,
            'criterion' => $row->criterionid !== null,
            'lateuntil' => 0,
        ];
    }

    /**
     * An item's icon from core's event icon exporter: the activity's icon, or for any other event
     * the image its key and component name (i/courseevent and the like), which core leaves
     * without a URL because its own templates render it through pix.
     *
     * @param \stdClass $icon The exported event's icon (event_icon_exporter).
     * @param renderer_base $output Core's renderer.
     * @return string The icon's URL.
     */
    private static function icon_url(\stdClass $icon, renderer_base $output): string {
        if ((string) ($icon->iconurl ?? '') !== '') {
            return (string) $icon->iconurl;
        }

        return $output->image_url((string) $icon->key, (string) $icon->component)->out(false);
    }

    /**
     * Core's icon for a non-activity event, by its type (event_icon_exporter's choice).
     *
     * @param \stdClass $row A row from strip::future().
     * @return string The icon key in core.
     */
    private static function icon_key(\stdClass $row): string {
        if ((int) $row->courseid === (int) SITEID) {
            return 'i/siteevent';
        }

        return match ((string) $row->eventtype) {
            'category' => 'i/categoryevent',
            'group' => 'i/groupevent',
            'user' => 'i/userevent',
            'course' => 'i/courseevent',
            default => 'i/otherevent',
        };
    }
}
