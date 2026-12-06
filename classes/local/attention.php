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
 * Tier 1: the bounded queries behind the first paint.
 *
 * @package    block_compass
 * @copyright  2026 Anderson Blaine
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace block_compass\local;

use local_unlistedcourses\access;
use stdClass;

/**
 * Continue, New, Favourites and Starts soon, plus the counts the ghost, the overflow links and
 * the pending notice need.
 *
 * Five database reads, every one bounded by a LIMIT or an aggregate, never a
 * scan of the user's whole enrolment set; four when the favourites feature is
 * off, since a strip nobody is shown is not queried; past hidden_courses::SQL_LIMIT
 * hidden courses, one more count per chunk of them. The fifth is the situations read
 * (situations()), the rows the provider classifies for the pending notice and the Starts-soon
 * strip. Every strip query yields one row per
 * course (EXISTS predicates or a grouped derived table over the user's active
 * enrolments), carries the columns course_meta::select_sql() needs so the
 * course layer is filled from the rows, and excludes the courses the user hid
 * in SQL when there are few enough of them to bind.
 *
 * @package    block_compass
 * @copyright  2026 Anderson Blaine
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class attention {
    /** @var string Component of the core course star, shared with the Course overview block. */
    public const FAVOURITE_COMPONENT = 'core_course';

    /** @var string Item type of the core course star. */
    public const FAVOURITE_ITEMTYPE = 'courses';

    /** @var int Most rows the situations statement reads; past it the pending and scheduled counts are a floor. */
    public const SITUATIONS_LIMIT = 500;

    /** @var int The user. */
    private int $userid;

    /** @var int "Now", injectable for tests. */
    private int $now;

    /** @var int Cards per strip. */
    private int $max;

    /** @var int Seconds during which a never-accessed enrolment is new. */
    private int $newwindow;

    /** @var int[] Courses the user hid. */
    private array $hidden;

    /** @var bool Whether the hidden set is small enough to bind in SQL. */
    private bool $hiddeninsql;

    /** @var bool Whether enrolment applications awaiting approval are counted. */
    private bool $pending;

    /** @var bool Whether the favourites strip is shown, and therefore queried. */
    private bool $favourites;

    /** @var int Most rows the situations statement reads. */
    private int $situationslimit;

    /**
     * Constructor.
     *
     * @param int $userid The user whose Dashboard this is.
     * @param int|null $now Unix time to treat as now; null for time().
     * @param int|null $max Cards per strip; null for the setting.
     * @param int|null $newdays Days of the "new" window; null for the setting.
     * @param bool|null $pending Whether applications awaiting approval are counted; null for the setting.
     * @param bool|null $favourites Whether the favourites strip is shown; null for the setting.
     * @param int|null $situationslimit Most rows the situations statement reads; null for SITUATIONS_LIMIT.
     */
    public function __construct(
        int $userid,
        ?int $now = null,
        ?int $max = null,
        ?int $newdays = null,
        ?bool $pending = null,
        ?bool $favourites = null,
        ?int $situationslimit = null
    ) {
        $this->userid = $userid;
        $this->now = $now ?? time();
        $this->max = $max ?? config::attention_max();
        $this->newwindow = ($newdays ?? config::new_days()) * DAYSECS;
        $this->pending = $pending ?? config::pending_enabled();
        $this->favourites = $favourites ?? config::favourites_enabled();
        $this->situationslimit = max(1, $situationslimit ?? self::SITUATIONS_LIMIT);
        $this->hidden = hidden_courses::ids($userid);
        $this->hiddeninsql = count($this->hidden) <= hidden_courses::SQL_LIMIT;
    }

    /**
     * The four strips and the counts.
     *
     * Continue and New are disjoint by construction: one needs a last access, the other its
     * absence. The favourites strip does not skip a course that also sits in Continue or New,
     * which is why no id shown above is removed from it and why it is fetched at max plus the
     * hidden margin alone. With the favourites feature off the strip is empty and its query is
     * not run; the counts keep their favourites aggregate, which costs no read of its own. Rows
     * are stdClass objects carrying course_meta::select_sql()'s columns, isfavourite, and the
     * strip's own columns (timeaccess; timecreated, timeend, enrol, enrolenddate). The
     * Starts-soon strip (scheduled) shares no course with the other three, since its courses hold
     * no active enrolment, and comes from the situations read at no read of its own; its rows
     * carry course_meta::select_sql()'s columns and timestart, the course's earliest later start.
     *
     * The special groups (ADR-022) are tier 3's Hidden and Archived headers as tier 1 can count them
     * from the same two statements: invisible, the listed hidden courses, and archived, the archived
     * active courses, each hidden one only where course_meta::visible_to() allows it.
     *
     * @return array continue, new, favourites, scheduled (rows keyed by course id), counts
     *               (total, new, favourites, pending, scheduled) and special (invisible, archived) - all int.
     */
    public function build(): array {
        $margin = $this->hiddeninsql ? 0 : count($this->hidden);

        $continue = array_slice($this->without_hidden($this->continue_rows($this->max + $margin)), 0, $this->max, true);
        $new = array_slice($this->without_hidden($this->new_rows($this->max + $margin)), 0, $this->max, true);
        $favourites = [];
        if ($this->favourites) {
            $favourites = $this->without_hidden($this->favourite_rows($this->max + $margin));
        }

        $situations = $this->situations();
        $counts = $this->counts();
        $archivedvisible = $counts['archived'];
        unset($counts['archived']);

        return [
            'continue' => $continue,
            'new' => $new,
            'favourites' => array_slice($favourites, 0, $this->max, true),
            'scheduled' => array_slice($situations['scheduled'], 0, $this->max, true),
            'counts' => $counts + $situations['counts'],
            'special' => $this->special($situations['invisible'], $situations['enrolledinvisible'], $archivedvisible),
        ];
    }

    /**
     * The special groups' counts: tier 3's Hidden and Archived headers, as explore::resolve() decides them.
     *
     * A hidden course counts only where moodle/course:viewhiddencourses holds at its own course
     * context (course_meta::visible_to()), the rule tier 3 applies, so a student enrolled in a course
     * their teacher hid gets no count and no door from it. The context is rebuilt from the row's own
     * context columns and the capability is the current user's, answered from the session's access
     * data and the role definitions' cache: no read. A hidden course the viewer archived counts as
     * archived, as tier 3's precedence puts it (ADR-021 decision 1.3); a listed hidden course is never
     * an archived one, because the situations statement leaves archived courses out of that branch.
     *
     * @param array $listedinvisible Hidden courses starting later or applied to, course id => row with
     *     course_meta::select_sql()'s columns.
     * @param array $enrolledinvisible Hidden courses holding an active enrolment, course id => row with
     *     the same columns; disjoint from $listedinvisible by course.
     * @param int $archivedvisible Visible archived courses holding an active enrolment, from the counts.
     * @return array invisible and archived, both int.
     */
    private function special(array $listedinvisible, array $enrolledinvisible, int $archivedvisible): array {
        $archived = array_flip($this->hidden);
        $special = ['invisible' => 0, 'archived' => $archivedvisible];
        foreach ($enrolledinvisible + $listedinvisible as $courseid => $row) {
            if (!course_meta::visible_to(course_meta::entry_from_row($row), $this->userid)) {
                continue;
            }
            $special[isset($archived[$courseid]) ? 'archived' : 'invisible']++;
        }

        return $special;
    }

    /**
     * Remove hidden courses in PHP when there were too many to bind in SQL.
     *
     * @param array $rows Rows keyed by course id.
     * @return array
     */
    private function without_hidden(array $rows): array {
        if ($this->hiddeninsql || empty($this->hidden)) {
            return $rows;
        }
        foreach ($this->hidden as $courseid) {
            unset($rows[$courseid]);
        }

        return $rows;
    }

    /**
     * Continue: most recently accessed, actively enrolled, visible, not completed.
     *
     * Index: user_lastaccess (userid, courseid) drives the scan; the EXISTS uses
     * enrol (courseid) then user_enrolments (enrolid, userid); the NOT EXISTS
     * uses course_completions (userid, course).
     *
     * @param int $limit Rows to fetch.
     * @return stdClass[] Keyed by course id, most recent first.
     */
    private function continue_rows(int $limit): array {
        global $DB;

        $params = [
            'ctxlevel' => CONTEXT_COURSE,
            'lauser' => $this->userid,
            'siteid' => SITEID,
            'ccuser' => $this->userid,
        ];
        $sql = "SELECT " . course_meta::select_sql() . ", la.timeaccess, " . $this->favourite_flag_sql('fa') . "
                  FROM {user_lastaccess} la
                  JOIN {course} c ON c.id = la.courseid
                  JOIN {context} ctx ON ctx.instanceid = c.id AND ctx.contextlevel = :ctxlevel
                  " . $this->favourite_join_sql('fa', $params) . "
                 WHERE la.userid = :lauser AND c.id <> :siteid" . $this->visible_sql() . $this->not_hidden_sql('hc', $params) . "
                   AND " . $this->active_enrolment_sql('c.id', 'a', $params) . "
                   AND NOT EXISTS (
                           SELECT 1
                             FROM {course_completions} cc
                            WHERE cc.userid = :ccuser AND cc.course = c.id AND cc.timecompleted IS NOT NULL
                       )
              ORDER BY la.timeaccess DESC, c.fullname ASC, c.id ASC";

        return $DB->get_records_sql($sql, $params, 0, $limit);
    }

    /**
     * New: enrolled inside the window, never accessed, not completed, one row per course.
     *
     * The derived table yields the earliest active enrolment time of each course
     * (MIN of since_sql(): the creation, or a program row's release; the same aggregate the counts use), and the
     * join picks
     * the row carrying it — tie-broken by the lowest id — so the method, the date
     * and the deadline shown all come from one row and a course with two methods
     * is "new" only if its first enrolment is. Index: user_enrolments (userid) for
     * the derived table; enrol (courseid) then user_enrolments (enrolid, userid)
     * for the row lookup; user_lastaccess (userid, courseid) and course_completions
     * (userid, course) for the two anti-joins. A course completed without a visit (manual
     * completion, prior learning) is not new, as Continue already leaves it out.
     *
     * @param int $limit Rows to fetch.
     * @return stdClass[] Keyed by course id, newest first.
     */
    private function new_rows(int $limit): array {
        global $DB;

        $params = [
            'ctxlevel' => CONTEXT_COURSE,
            'siteid' => SITEID,
            'since' => $this->now - $this->newwindow,
            'lauser' => $this->userid,
            'ccuser' => $this->userid,
        ];
        $since = 'MIN(' . self::since_sql('uex', 'ex', 'nx', $params) . ') AS timecreated';
        $sql = "SELECT " . course_meta::select_sql() . ", " . self::since_sql('ue', 'e', 'ns', $params) . " AS timecreated,
                       ue.timeend, e.enrol, e.enrolenddate, " . $this->favourite_flag_sql('fa') . "
                  FROM (" . $this->per_course_enrolments_sql($since, 'x', $params) . ") x
                  JOIN {user_enrolments} ue ON ue.id = " . $this->earliest_enrolment_row_sql('x', 'z', $params) . "
                  JOIN {enrol} e ON e.id = ue.enrolid
                  JOIN {course} c ON c.id = x.courseid
                  JOIN {context} ctx ON ctx.instanceid = c.id AND ctx.contextlevel = :ctxlevel
                  " . $this->favourite_join_sql('fa', $params) . "
                 WHERE x.timecreated > :since AND c.id <> :siteid"
                    . $this->visible_sql() . $this->not_hidden_sql('hn', $params) . "
                   AND NOT EXISTS (
                           SELECT 1
                             FROM {user_lastaccess} la
                            WHERE la.userid = :lauser AND la.courseid = c.id
                       )
                   AND NOT EXISTS (
                           SELECT 1
                             FROM {course_completions} cc
                            WHERE cc.userid = :ccuser AND cc.course = c.id AND cc.timecompleted IS NOT NULL
                       )
              ORDER BY x.timecreated DESC, c.fullname ASC, c.id ASC";

        return $DB->get_records_sql($sql, $params, 0, $limit);
    }

    /**
     * Scalar subquery: the id of the active enrolment row that carries the course's
     * earliest active since_sql() (lowest id on a tie). inventory::keep_earliest() applies
     * the same rule in PHP, so the New strip and the inventory describe the same row.
     *
     * @param string $derivedalias Alias of the per-course derived table exposing courseid and timecreated.
     * @param string $suffix Placeholder suffix, unique within the statement.
     * @param array $params Placeholders, extended in place.
     * @return string A parenthesised scalar subquery.
     */
    private function earliest_enrolment_row_sql(string $derivedalias, string $suffix, array &$params): string {
        $params["u{$suffix}"] = $this->userid;
        $params["ua{$suffix}"] = ENROL_USER_ACTIVE;
        $params["ee{$suffix}"] = ENROL_INSTANCE_ENABLED;
        $params["n1{$suffix}"] = $this->now;
        $params["n2{$suffix}"] = $this->now;

        return "(SELECT MIN(ue{$suffix}.id)
                   FROM {user_enrolments} ue{$suffix}
                   JOIN {enrol} e{$suffix} ON e{$suffix}.id = ue{$suffix}.enrolid
                  WHERE e{$suffix}.courseid = {$derivedalias}.courseid AND ue{$suffix}.userid = :u{$suffix}
                    AND " . self::since_sql("ue{$suffix}", "e{$suffix}", "ne{$suffix}", $params) . " = {$derivedalias}.timecreated
                    AND ue{$suffix}.status = :ua{$suffix} AND e{$suffix}.status = :ee{$suffix}
                    AND ue{$suffix}.timestart <= :n1{$suffix}
                    AND (ue{$suffix}.timeend = 0 OR ue{$suffix}.timeend > :n2{$suffix}))";
    }

    /**
     * The instant a row gave the learner the course: the row's creation, or for a program's row its last
     * modification, which is the release.
     *
     * A program's row (enrol_muprog) is created suspended at the allocation and made active when the program
     * releases the course, a write of its status that moves timemodified alone; its creation is the allocation date.
     * The method is the instance's own recorded name, read from the row's enrol instance. The PHP twin is
     * {@see inventory::since()}; keep the two in step.
     *
     * @param string $ue Alias of {user_enrolments} in the statement.
     * @param string $e Alias of the row's {enrol} in the statement.
     * @param string $suffix Placeholder suffix, unique within the statement.
     * @param array $params Placeholders, extended in place.
     * @return string A CASE expression.
     */
    private static function since_sql(string $ue, string $e, string $suffix, array &$params): string {
        $params["pm{$suffix}"] = programs::METHOD;

        return "CASE WHEN {$e}.enrol = :pm{$suffix} THEN {$ue}.timemodified ELSE {$ue}.timecreated END";
    }

    /**
     * Favourites: the core star, actively enrolled, visible, by name.
     *
     * Index: favourite (userid) foreign key; the EXISTS as in Continue.
     *
     * @param int $limit Rows to fetch.
     * @return stdClass[] Keyed by course id, by name.
     */
    private function favourite_rows(int $limit): array {
        global $DB;

        $params = [
            'ctxlevel' => CONTEXT_COURSE,
            'siteid' => SITEID,
            'fuser' => $this->userid,
            'fcomponent' => self::FAVOURITE_COMPONENT,
            'fitemtype' => self::FAVOURITE_ITEMTYPE,
        ];
        $sql = "SELECT " . course_meta::select_sql() . ", 1 AS isfavourite
                  FROM {favourite} f
                  JOIN {course} c ON c.id = f.itemid
                  JOIN {context} ctx ON ctx.instanceid = c.id AND ctx.contextlevel = :ctxlevel
                 WHERE f.userid = :fuser AND f.component = :fcomponent AND f.itemtype = :fitemtype
                   AND c.id <> :siteid" . $this->visible_sql() . $this->not_hidden_sql('hf', $params) . "
                   AND " . $this->active_enrolment_sql('c.id', 'f', $params) . "
              ORDER BY c.fullname ASC, c.id ASC";

        return $DB->get_records_sql($sql, $params, 0, $limit);
    }

    /**
     * Counts in one statement: active courses, new-and-never-accessed, favourited, and the visible
     * archived ones.
     *
     * The derived table has one row per course (earliest since_sql()), so a
     * course with two methods counts once; the LEFT JOIN to favourite matches
     * at most one row thanks to its unique index and the single course-context
     * write path of the core star. Index: user_enrolments (userid).
     *
     * @return array total, new, favourites, archived — all int.
     */
    private function counts(): array {
        $counts = $this->count_courses();
        if ($this->hiddeninsql || empty($this->hidden)) {
            return $counts;
        }

        // Too many hidden ids to bind in one statement: count the hidden subset in chunks of
        // SQL_LIMIT and subtract it, so the ghost never counts what the learner archived. A chunk's
        // own archived count is its visible courses, the Archived header's share of it.
        foreach (array_chunk($this->hidden, hidden_courses::SQL_LIMIT) as $chunk) {
            $hidden = $this->count_courses($chunk);
            foreach (['total', 'new', 'favourites'] as $key) {
                $counts[$key] = max(0, $counts[$key] - $hidden[$key]);
            }
            $counts['archived'] += $hidden['archived'];
        }

        return $counts;
    }

    /**
     * One counting statement over the user's active courses, optionally restricted to one chunk of
     * the archived ones (used to count the archived subset when it is too long to bind at once).
     *
     * The visibility and the archive are columns of the derived table rather than filters of it, so
     * one statement yields both what the ghost counts (not archived, and visible: the rule of
     * visible_sql(), ADR-028) and the
     * visible archived courses, tier 3's Archived header minus its hidden courses, which the
     * situations statement brings (ADR-022). A chunk is archived by definition: its total, new and
     * favourites are what the unrestricted statement counted of it, to be subtracted.
     *
     * @param int[]|null $chunk Restrict to these archived course ids; null for all.
     * @return array total, new, favourites, archived — all int.
     */
    private function count_courses(?array $chunk = null): array {
        global $DB;

        $params = [
            'since' => $this->now - $this->newwindow,
            'lauser' => $this->userid,
            'ccuser' => $this->userid,
        ];
        $restrict = '';
        $archived = '0';
        if ($chunk !== null) {
            [$insql, $inparams] = $DB->get_in_or_equal($chunk, SQL_PARAMS_NAMED, 'oc');
            $params += $inparams;
            $restrict = " AND c.id {$insql}";
            $archived = '1';
        } else if ($this->hiddeninsql && !empty($this->hidden)) {
            [$insql, $inparams] = $DB->get_in_or_equal($this->hidden, SQL_PARAMS_NAMED, 'ar');
            $params += $inparams;
            $archived = "MAX(CASE WHEN ex.courseid {$insql} THEN 1 ELSE 0 END)";
        }
        $rule = [];
        if ($chunk === null) {
            $rule[] = 'x.arch = 0';
        }
        $rule[] = 'x.vis = 1';
        $counted = implode(' AND ', $rule);
        $columns = 'MIN(' . self::since_sql('uex', 'ex', 'cx', $params) . ") AS timecreated, MAX(c.visible) AS vis, "
            . "{$archived} AS arch";
        $sql = "SELECT SUM(CASE WHEN {$counted} THEN 1 ELSE 0 END) AS total,
                       SUM(CASE WHEN {$counted} AND x.timecreated > :since AND la.id IS NULL AND cc.id IS NULL
                                THEN 1 ELSE 0 END) AS newcount,
                       SUM(CASE WHEN {$counted} AND ffa.id IS NOT NULL THEN 1 ELSE 0 END) AS favcount,
                       SUM(CASE WHEN x.arch = 1 AND x.vis = 1 THEN 1 ELSE 0 END) AS archcount
                  FROM ("
                    . $this->per_course_enrolments_sql($columns, 'x', $params, true, $restrict)
                    . ") x
             LEFT JOIN {user_lastaccess} la ON la.userid = :lauser AND la.courseid = x.courseid
             LEFT JOIN {course_completions} cc ON cc.userid = :ccuser AND cc.course = x.courseid
                       AND cc.timecompleted IS NOT NULL
                  " . $this->favourite_join_sql('fa', $params, 'x.courseid');
        $row = $DB->get_record_sql($sql, $params);

        return [
            'total' => (int) ($row->total ?? 0),
            'new' => (int) ($row->newcount ?? 0),
            'favourites' => (int) ($row->favcount ?? 0),
            'archived' => (int) ($row->archcount ?? 0),
        ];
    }

    /**
     * The courses holding an enrolment of the learner's that starts later, soonest first, and how
     * many hold one, or an application awaiting a decision or on the waiting list: the Starts-soon
     * strip and the numbers behind its overflow link and the pending notice.
     *
     * Which situation a row is in is the provider's answer (relationship::of_record()), so the
     * statement selects rows rather than counting them: the learner's rows that have not ended,
     * in visible, non-hidden courses other than the front page, where the learner holds no active
     * enrolment — the last clause is core's own rule, the one every strip applies, because an
     * enrolment the learner can use outranks any of these. Not having ended is a necessary
     * condition of the three situations, not their rule: a row whose end has passed classifies as
     * expired or none whatever else it says, which attention_test holds over every row shape. PHP
     * then keeps each course's strongest relationship, in the order relationship::SHOWN gives, so
     * a course with a scheduled row and an application counts once, as scheduled, as tier 3 lists
     * it; of a scheduled course's later rows the earliest start is its date, as in tier 3
     * (inventory::scheduled()). Applications count only while the feature is on.
     *
     * Every row carries course_meta::select_sql()'s columns, so the strip's cards fill the course
     * layer from these rows and the strip costs no read of its own (ADR-013, 2026-10-08
     * amendment). The strip is ordered by start, then name, then id, in PHP over the rows read.
     *
     * Index: user_enrolments (userid) foreign key; enrol primary key; course primary key; context
     * (contextlevel, instanceid) unique; the NOT EXISTS as in Continue, correlated on the
     * instance's course so it attaches to the enrolment row rather than to {course}. Bounded by
     * SITUATIONS_LIMIT rows, read later starts first and soonest first, then the rest by id: past
     * the bound the strip still holds the soonest starts, and the two numbers are a floor - a
     * learner with more not-yet-ended inactive enrolments than that being told "at least", the
     * applications being the first left out. Past hidden_courses::SQL_LIMIT the archived courses
     * are dropped here, in PHP.
     *
     * The same statement carries the special groups' hidden courses (ADR-022), at no read of its
     * own: the visibility rule is decided in PHP rather than in the WHERE clause, so a hidden course
     * starting later or applied to reaches PHP and leaves the strip and the counts there, as
     * visible_sql() decides for every viewer (ADR-028); and a second branch reads the active rows of
     * hidden courses, archived ones included, which no other statement of tier 1 can see. Both kinds
     * are ordered after every other row, so they never take the bound's room from the strip and the
     * notice; past the bound their counts are a floor too.
     *
     * The first branch also brings the suspended rows of a program (enrol_muprog) in courses the learner holds no
     * active enrolment in: the visible, unarchived ones are asked of the provider, and the courses it calls locked
     * are counted, so tier 1 opens the door to tier 3 for a learner whose other courses are all held back (ADR-030
     * amendment 1). Only a learner holding such a row pays the provider's statements; past the bound the count is a
     * floor, like the others.
     *
     * @return array scheduled (rows keyed by course id, soonest first, every one of them), counts
     *               (pending, scheduled, locked - all int), invisible (hidden courses starting later or
     *               applied to, as tier 3 lists them: course id => row) and enrolledinvisible (hidden
     *               courses holding an active enrolment, course id => row).
     */
    private function situations(): array {
        global $DB;

        $params = [
            'sctxlevel' => CONTEXT_COURSE,
            'su' => $this->userid,
            'ssite' => SITEID,
            'snow' => $this->now,
            'sua' => ENROL_USER_ACTIVE,
            'sie' => ENROL_INSTANCE_ENABLED,
            'sstarted' => $this->now,
            'slater' => $this->now,
        ];
        $sql = "SELECT ue.id AS ueid, e.courseid, ue.status, ue.timestart, ue.timeend, e.enrol, e.status AS instancestatus, "
                    . course_meta::select_sql() . "
                  FROM {user_enrolments} ue
                  JOIN {enrol} e ON e.id = ue.enrolid
                  JOIN {course} c ON c.id = e.courseid
                  JOIN {context} ctx ON ctx.instanceid = c.id AND ctx.contextlevel = :sctxlevel
                 WHERE ue.userid = :su AND c.id <> :ssite AND (ue.timeend = 0 OR ue.timeend > :snow)"
                    . $this->not_deleting_sql('c') . "
                   AND ((NOT " . $this->active_enrolment_sql('e.courseid', 's', $params)
                        . $this->not_hidden_sql('hs', $params) . ")
                        OR (c.visible = 0 AND ue.status = :sua AND e.status = :sie AND ue.timestart <= :sstarted))
              ORDER BY CASE WHEN ue.timestart > :slater THEN 0 WHEN c.visible = 1 THEN 1 ELSE 2 END, ue.timestart ASC, ue.id ASC";
        $records = $DB->get_records_sql($sql, $params, 0, $this->situationslimit);

        $hidden = $this->hiddeninsql ? [] : array_flip($this->hidden);
        $programrows = [];
        $best = [];
        $soonest = [];
        $first = [];
        $enrolledinvisible = [];
        foreach ($records as $record) {
            $courseid = (int) $record->courseid;
            // Only the second branch yields an active row: the first one reads courses holding none.
            if ($this->is_active_row($record)) {
                $enrolledinvisible[$courseid] = $enrolledinvisible[$courseid] ?? $record;
                continue;
            }
            $type = relationship::of_record($record, $this->now);
            // A program's row the learner cannot use yet, in a visible course they did not archive: a candidate for
            // the door to tier 3, which lists the course as locked when the provider says so (programs::locked_among()).
            if ($record->enrol === programs::METHOD && (int) $record->visible === 1 && !isset($hidden[$courseid])) {
                $programrows[$courseid] = true;
            }
            if (isset($hidden[$courseid]) || !relationship::is_shown($type)) {
                continue;
            }
            $first[$courseid] = $first[$courseid] ?? $record;
            if (!isset($best[$courseid]) || relationship::outranks($type, $best[$courseid])) {
                $best[$courseid] = $type;
            }
            if (
                $type === access::RELATIONSHIP_SCHEDULED
                && (!isset($soonest[$courseid]) || (int) $record->timestart < (int) $soonest[$courseid]->timestart)
            ) {
                $soonest[$courseid] = $record;
            }
        }

        $counts = ['pending' => 0, 'scheduled' => 0, 'locked' => 0];
        $scheduled = [];
        $invisible = [];
        foreach ($best as $courseid => $type) {
            $listed = $type === access::RELATIONSHIP_SCHEDULED || ($this->pending && relationship::is_awaiting($type));
            if (!(int) $first[$courseid]->visible) {
                if ($listed) {
                    $invisible[$courseid] = $first[$courseid];
                }
                continue;
            }
            if ($type === access::RELATIONSHIP_SCHEDULED) {
                $counts['scheduled']++;
                $scheduled[] = $soonest[$courseid];
            } else if ($this->pending && relationship::is_awaiting($type)) {
                $counts['pending']++;
            }
        }

        // A course the learner holds a scheduled or awaited row in is not locked: the provider's precedence decides.
        $counts['locked'] = count(programs::locked_among($this->userid, array_keys($programrows)));

        return [
            'scheduled' => self::soonest_first($scheduled),
            'counts' => $counts,
            'invisible' => $invisible,
            'enrolledinvisible' => $enrolledinvisible,
        ];
    }

    /**
     * Whether a situations row is an active enrolment, by the second branch of that statement's
     * WHERE clause; the statement has already dropped every row that has ended.
     *
     * @param stdClass $record A situations row.
     * @return bool
     */
    private function is_active_row(stdClass $record): bool {
        return (int) $record->status === ENROL_USER_ACTIVE
            && (int) $record->instancestatus === ENROL_INSTANCE_ENABLED
            && (int) $record->timestart <= $this->now;
    }

    /**
     * The Starts-soon rows in the strip's order: start, then the raw name, then the course id.
     *
     * @param stdClass[] $rows One row per course, from situations().
     * @return stdClass[] Keyed by course id, soonest first.
     */
    private static function soonest_first(array $rows): array {
        usort($rows, static function (stdClass $a, stdClass $b): int {
            return [(int) $a->timestart, (string) $a->fullname, (int) $a->courseid]
                <=> [(int) $b->timestart, (string) $b->fullname, (int) $b->courseid];
        });
        $keyed = [];
        foreach ($rows as $row) {
            $keyed[(int) $row->courseid] = $row;
        }

        return $keyed;
    }

    /**
     * Derived table: the user's active enrolments grouped to one row per course.
     *
     * @param string $aggregate Aggregate column to select beside the course id.
     * @param string $suffix Placeholder suffix, unique within the statement.
     * @param array $params Placeholders, extended in place.
     * @param bool $withcourse Also join {course} c and apply the SITEID and deletion rules; the visibility
     *     and the archive are the caller's, as columns (count_courses()).
     * @param string $extrawhere Extra AND clause on the course alias c, placeholders already in $params.
     * @return string SQL without surrounding parentheses.
     */
    private function per_course_enrolments_sql(
        string $aggregate,
        string $suffix,
        array &$params,
        bool $withcourse = false,
        string $extrawhere = ''
    ): string {
        $params["u{$suffix}"] = $this->userid;
        $params["ua{$suffix}"] = ENROL_USER_ACTIVE;
        $params["ee{$suffix}"] = ENROL_INSTANCE_ENABLED;
        $params["n1{$suffix}"] = $this->now;
        $params["n2{$suffix}"] = $this->now;
        $coursejoin = '';
        $coursewhere = '';
        if ($withcourse) {
            $params["site{$suffix}"] = SITEID;
            $coursejoin = 'JOIN {course} c ON c.id = ex.courseid';
            $coursewhere = " AND c.id <> :site{$suffix}" . $this->not_deleting_sql('c') . $extrawhere;
        }

        return "SELECT ex.courseid, {$aggregate}
                  FROM {user_enrolments} uex
                  JOIN {enrol} ex ON ex.id = uex.enrolid
                  {$coursejoin}
                 WHERE uex.userid = :u{$suffix} AND uex.status = :ua{$suffix} AND ex.status = :ee{$suffix}
                   AND uex.timestart <= :n1{$suffix} AND (uex.timeend = 0 OR uex.timeend > :n2{$suffix}){$coursewhere}
              GROUP BY ex.courseid";
    }

    /**
     * EXISTS predicate: the user holds an active enrolment in the course, by the rule
     * enrol_get_my_courses() applies (lib/enrollib.php).
     *
     * @param string $courseidexpr SQL expression of the course id.
     * @param string $suffix Placeholder suffix, unique within the statement.
     * @param array $params Placeholders, extended in place.
     * @return string
     */
    private function active_enrolment_sql(string $courseidexpr, string $suffix, array &$params): string {
        $params["eu{$suffix}"] = $this->userid;
        $params["ea{$suffix}"] = ENROL_USER_ACTIVE;
        $params["es{$suffix}"] = ENROL_INSTANCE_ENABLED;
        $params["et1{$suffix}"] = $this->now;
        $params["et2{$suffix}"] = $this->now;

        return "EXISTS (
                    SELECT 1
                      FROM {user_enrolments} ue{$suffix}
                      JOIN {enrol} e{$suffix} ON e{$suffix}.id = ue{$suffix}.enrolid
                     WHERE ue{$suffix}.userid = :eu{$suffix} AND e{$suffix}.courseid = {$courseidexpr}
                       AND ue{$suffix}.status = :ea{$suffix} AND e{$suffix}.status = :es{$suffix}
                       AND ue{$suffix}.timestart <= :et1{$suffix}
                       AND (ue{$suffix}.timeend = 0 OR ue{$suffix}.timeend > :et2{$suffix})
                )";
    }

    /**
     * LEFT JOIN to the user's core course stars, for the isfavourite flag.
     *
     * @param string $suffix Placeholder suffix, unique within the statement.
     * @param array $params Placeholders, extended in place.
     * @param string $courseidexpr SQL expression of the course id to match.
     * @return string
     */
    private function favourite_join_sql(string $suffix, array &$params, string $courseidexpr = 'c.id'): string {
        $params["fu{$suffix}"] = $this->userid;
        $params["fc{$suffix}"] = self::FAVOURITE_COMPONENT;
        $params["ft{$suffix}"] = self::FAVOURITE_ITEMTYPE;

        return "LEFT JOIN {favourite} f{$suffix} ON f{$suffix}.userid = :fu{$suffix} AND f{$suffix}.component = :fc{$suffix}
                                        AND f{$suffix}.itemtype = :ft{$suffix} AND f{$suffix}.itemid = {$courseidexpr}";
    }

    /**
     * The isfavourite column derived from the favourite join of the same suffix.
     *
     * @param string $suffix The suffix given to favourite_join_sql().
     * @return string
     */
    private function favourite_flag_sql(string $suffix): string {
        return "CASE WHEN f{$suffix}.id IS NULL THEN 0 ELSE 1 END AS isfavourite";
    }

    /**
     * Visibility rule: visible courses only, for every viewer (ADR-028), and never a course core is
     * deleting.
     *
     * A hidden course lives in tier 3's Hidden group alone, where moodle/course:viewhiddencourses is
     * asked at that course's own context (course_meta::visible_to()); tier 1 counts it on the ghost's
     * line through special(), never in a strip or in total, so no viewer meets it twice and a prohibit
     * at a course or a category is obeyed. Moodle 5.3 marks a course it deletes asynchronously
     * (deletioninprogress 1, visible 0) and deletes it on the cron; until then require_login() refuses
     * it, so the deletion clause stands on its own, whatever the course's visibility. The column is
     * nullable (lib/db/install.xml), hence the COALESCE. It filters rows already reached through the
     * statement's own indexes.
     *
     * @param string $alias Alias of {course} in the statement.
     * @return string An AND clause.
     */
    private function visible_sql(string $alias = 'c'): string {
        return $this->not_deleting_sql($alias) . $this->visible_only_sql($alias);
    }

    /**
     * The hidden-course half of visible_sql().
     *
     * @param string $alias Alias of {course} in the statement.
     * @return string An AND clause.
     */
    private function visible_only_sql(string $alias): string {
        return " AND {$alias}.visible = 1";
    }

    /**
     * The deletion half of visible_sql().
     *
     * @param string $alias Alias of {course} in the statement.
     * @return string An AND clause.
     */
    private function not_deleting_sql(string $alias): string {
        return " AND COALESCE({$alias}.deletioninprogress, 0) = 0";
    }

    /**
     * Exclusion of the courses the user hid, when few enough to bind.
     *
     * @param string $prefix Placeholder prefix, unique within the statement.
     * @param array $params Placeholders, extended in place.
     * @param string $alias Alias of {course} in the statement.
     * @return string Empty, or an AND clause on the course id.
     */
    private function not_hidden_sql(string $prefix, array &$params, string $alias = 'c'): string {
        global $DB;

        if (!$this->hiddeninsql || empty($this->hidden)) {
            return '';
        }
        [$insql, $inparams] = $DB->get_in_or_equal($this->hidden, SQL_PARAMS_NAMED, $prefix, false);
        $params += $inparams;

        return " AND {$alias}.id {$insql}";
    }
}
