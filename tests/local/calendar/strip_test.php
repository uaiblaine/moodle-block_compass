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
 * The calendar strip's two views, its counted statement's exclusions and its budget.
 *
 * @package    block_compass
 * @category   test
 * @copyright  2026 Anderson Blaine
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace block_compass\local\calendar;

use advanced_testcase;
use block_compass\local\budget;
use block_compass\local\calendar_cache;
use block_compass\local\config;
use block_compass\local\inventory;
use core_cache\cache;
use core_calendar\local\event\container;
use core_external\external_api;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * What the strip counts, view by view (ADR-014 decisions 4, 5 and 11).
 *
 * Every fixture instant is relative to the real clock, because the strip's split between the
 * counted future and the vault's past is the current instant, and the vault's callbacks read
 * time(). Days are compared through strip::local_day() in the user's own timezone.
 *
 * @package    block_compass
 * @category   test
 * @copyright  2026 Anderson Blaine
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[CoversClass(strip::class)]
#[CoversClass(grading::class)]
final class strip_test extends advanced_testcase {
    /**
     * Load the core libraries the fixtures call.
     *
     * @return void
     */
    public static function setUpBeforeClass(): void {
        global $CFG;

        parent::setUpBeforeClass();
        require_once($CFG->dirroot . '/calendar/lib.php');
        require_once($CFG->dirroot . '/course/lib.php');
        require_once($CFG->dirroot . '/mod/assign/locallib.php');
    }

    /**
     * Every case starts with the strip's own layer and the user layers empty.
     *
     * @return void
     */
    protected function setUp(): void {
        parent::setUp();

        $this->resetAfterTest();
        foreach (['inventory', 'details', 'calendarstrip'] as $area) {
            cache::make('block_compass', $area)->purge();
        }
    }

    /**
     * A course visit leaves an unbounded entry as it was: the access field is not compared.
     *
     * The learner's entry is built over two courses (inventory_max is far above), then the learner opens
     * one of them, as core's user_accesstime_log() records it. The control: the inventory's stamp moved
     * (its last access is the visit). The entry handed back is the one cached, with the stamp it was built
     * under; a rebuild would carry the new stamp. This is the commonest path there is, a course page and
     * back to the Dashboard, where Up next revalidates the entry (the performance audit's item 5).
     *
     * @return void
     */
    public function test_a_course_visit_leaves_an_unbounded_entry_as_it_was(): void {
        [$userid, $courses, $tz] = $this->revalidation_fixture();
        $now = time();
        $entry = strip::entry($userid, $now, 1700000000, $tz);
        $this->assertFalse($entry['payload']['bounded'], 'Precondition: the set is not bounded.');

        $this->visit($userid, (int) $courses[0]->id, $now + MINSECS);
        $this->new_request();
        $stamp = inventory::get($userid)['stamp'];
        $this->assertNotSame($entry['stamp']['maxaccess'], $stamp['maxaccess'], 'Control: the visit moved the stamp.');

        $kept = strip::revalidated($userid, $entry, $now, 1700000000, $tz);
        $this->assertSame($entry['stamp'], $kept['stamp'], 'A visit must not rebuild an unbounded entry.');
        $this->assertSame($entry, calendar_cache::get($userid), 'Nothing was written.');
    }

    /**
     * Revalidation reads the stamp statement and never the per-user inventory entry.
     *
     * The inventory entry is replaced by one no reader can use: a stamp that matches nothing and no rows.
     * Through inventory::get() it would be refilled (the stamp differs) and overwritten; through the stamp
     * statement it is never read, so it is still there after the revalidation. The control: nothing
     * changed since the build, so the entry handed back is the cached one, and the stamp the statement
     * answers is the one the strip entry was built under, which a fill would also derive.
     *
     * @return void
     */
    public function test_revalidation_never_loads_the_inventory_entry(): void {
        [$userid, , $tz] = $this->revalidation_fixture();
        $now = time();
        $entry = strip::entry($userid, $now, 1700000000, $tz);
        $this->assertSame($entry['stamp'], inventory::stamp($userid), 'Control: nothing changed since the build.');
        $unusable = ['stamp' => ['enrolments' => -1], 'rows' => []];
        cache::make('block_compass', 'inventory')->set($userid, $unusable);
        $this->new_request();

        $meter = budget::start();
        $kept = strip::revalidated($userid, $entry, $now, 1700000000, $tz);

        $this->assertSame($entry, $kept, 'Nothing changed: the cached entry is served.');
        $this->assertSame(2, $meter->reads(), 'the stamp statement and the groups');
        $this->assertSame($unusable, cache::make('block_compass', 'inventory')->get($userid), 'the inventory entry was refilled');
    }

    /**
     * A course visit rebuilds a bounded entry: above inventory_max the set keeps the most recently opened.
     *
     * The same visit with inventory_max at 1, so the set holds one of the two courses; the course
     * visited is the other one, which recency now brings into the set.
     *
     * @return void
     */
    public function test_a_course_visit_rebuilds_a_bounded_entry(): void {
        [$userid, $courses, $tz] = $this->revalidation_fixture();
        set_config('inventory_max', 1, 'block_compass');
        $now = time();
        $entry = strip::entry($userid, $now, 1700000000, $tz);
        $this->assertTrue($entry['payload']['bounded'], 'Precondition: the set is bounded.');
        $outside = array_values(array_diff(
            array_map(fn(\stdClass $course): int => (int) $course->id, $courses),
            array_keys($entry['sets']['courses'])
        ))[0];

        $this->visit($userid, $outside, $now + MINSECS);
        $this->new_request();
        $rebuilt = strip::revalidated($userid, $entry, $now, 1700000000, $tz);

        $this->assertNotSame($entry['stamp'], $rebuilt['stamp'], 'A bounded entry must be rebuilt after a visit.');
        $this->assertSame([$outside], array_keys($rebuilt['sets']['courses']), 'The course visited is the set now.');
    }

    /**
     * A suspended enrolment still rebuilds an unbounded entry, and the course leaves the set.
     *
     * The promise revalidated() keeps: a day is never built from a set holding a course the user is no
     * longer active in. Suspension is told by the user enrolment's modification time, a field still
     * compared; the enrolments are dated in the past first, so the suspension's time differs from theirs
     * whatever second the suite runs in.
     *
     * @return void
     */
    public function test_a_suspended_enrolment_still_rebuilds_an_unbounded_entry(): void {
        global $DB;

        [$userid, $courses, $tz] = $this->revalidation_fixture();
        $DB->set_field('user_enrolments', 'timemodified', 1700000000, ['userid' => $userid]);
        $now = time();
        $entry = strip::entry($userid, $now, 1700000000, $tz);
        $suspended = (int) $courses[0]->id;
        $this->assertArrayHasKey($suspended, $entry['sets']['courses'], 'Precondition: the course is in the set.');

        $instance = $DB->get_record('enrol', ['courseid' => $suspended, 'enrol' => 'manual'], '*', MUST_EXIST);
        enrol_get_plugin('manual')->update_user_enrol($instance, $userid, ENROL_USER_SUSPENDED);
        $this->new_request();
        $rebuilt = strip::revalidated($userid, $entry, $now, 1700000000, $tz);

        $this->assertNotSame($entry['stamp'], $rebuilt['stamp']);
        $this->assertArrayNotHasKey($suspended, $rebuilt['sets']['courses'], 'A suspended course must leave the set.');
    }

    /**
     * A star still rebuilds an unbounded entry: an item says whether its course is starred.
     *
     * @return void
     */
    public function test_a_star_still_rebuilds_an_unbounded_entry(): void {
        [$userid, $courses, $tz] = $this->revalidation_fixture();
        $now = time();
        $entry = strip::entry($userid, $now, 1700000000, $tz);
        $starred = (int) $courses[1]->id;
        $this->assertFalse($entry['sets']['courses'][$starred]['isfavourite'], 'Precondition: not starred.');

        \core_favourites\service_factory::get_service_for_user_context(\core\context\user::instance($userid))
            ->create_favourite('core_course', 'courses', $starred, \core\context\course::instance($starred));
        $this->new_request();
        $rebuilt = strip::revalidated($userid, $entry, $now, 1700000000, $tz);

        $this->assertNotSame($entry['stamp'], $rebuilt['stamp']);
        $this->assertTrue($rebuilt['sets']['courses'][$starred]['isfavourite'], 'The rebuilt set knows the star.');
    }

    /**
     * A course completed still rebuilds an unbounded entry, and the course leaves the set.
     *
     * The course set leaves out a completed course, and the inventory stamp counts completions, so the
     * next day built after a completion is built from a set without it. Control: the other course, not
     * completed, stays.
     *
     * @return void
     */
    public function test_a_completion_still_rebuilds_an_unbounded_entry(): void {
        [$userid, $courses, $tz] = $this->revalidation_fixture();
        $now = time();
        $entry = strip::entry($userid, $now, 1700000000, $tz);
        $completed = (int) $courses[0]->id;
        $kept = (int) $courses[1]->id;
        $this->assertArrayHasKey($completed, $entry['sets']['courses'], 'Precondition: the course is in the set.');

        $this->getDataGenerator()->get_plugin_generator('block_compass')->complete_at($userid, $completed, $now - HOURSECS);
        $this->new_request();
        $rebuilt = strip::revalidated($userid, $entry, $now, 1700000000, $tz);

        $this->assertNotSame($entry['stamp'], $rebuilt['stamp']);
        $this->assertArrayNotHasKey($completed, $rebuilt['sets']['courses'], 'A completed course must leave the set.');
        $this->assertArrayHasKey($kept, $rebuilt['sets']['courses']);
    }

    /**
     * A course where the user is graded is a learning course; one where they teach is a teaching course.
     *
     * The same kind of deadline lands in the learning view as graded work and in the teaching
     * view as the class's deadline, each with its own course only. The second user, a learner
     * alone, is the control for the switch: no teaching course, no teaching view.
     *
     * @return void
     */
    public function test_learning_and_teaching_courses_feed_their_own_view(): void {
        $gen = $this->getDataGenerator();
        $now = time();
        $user = $gen->create_user();
        $learner = $gen->create_user();
        $learn = $gen->create_course();
        $teach = $gen->create_course();
        $gen->enrol_user($user->id, $learn->id, 'student');
        $gen->enrol_user($user->id, $teach->id, 'teacher');
        $gen->enrol_user($learner->id, $learn->id, 'student');
        $due = $now + 3 * DAYSECS;
        $gen->create_module('assign', ['course' => $learn->id, 'duedate' => $due]);
        $gen->create_module('assign', ['course' => $teach->id, 'duedate' => $due]);

        $this->setUser($user);
        $tz = \core_date::get_user_timezone_object();
        $payload = strip::build((int) $user->id, $now, $tz);
        $day = strip::local_day($due, $tz);

        $learning = $payload['views']['learning']['days'][$day];
        $this->assertSame(1, $learning['graded']);
        $this->assertSame(0, $learning['todo'] + $learning['gradedsoon']);
        $this->assertSame([(int) $learn->id], $learning['courseids']);
        $teaching = $payload['views']['teaching']['days'][$day];
        $this->assertSame(1, $teaching['class']);
        $this->assertSame(0, $teaching['grade'] + $teaching['gradesoon']);
        $this->assertSame([(int) $teach->id], $teaching['courseids']);
        $this->assertEqualsWithDelta(0.5, $teaching['weight'], 0.0001);
        $this->assertTrue($payload['haslearning']);
        $this->assertTrue($payload['hasteaching']);
        $this->assertEqualsCanonicalizing([(int) $learn->id, (int) $teach->id], $payload['courseids']);

        $this->setUser($learner);
        $alone = strip::build((int) $learner->id, $now, $tz);
        $this->assertSame(1, $alone['views']['learning']['days'][$day]['graded']);
        $this->assertFalse($alone['hasteaching']);
        $this->assertSame([], $alone['views']['teaching']['days']);
    }

    /**
     * Grading work counts the submissions waiting, weighs them, and hides an assignment with none.
     *
     * The idle assignment's gradingdue row is in the counted statement (the control): it is the
     * zero count that hides it, as core hides an action whose item count is 0. The waiting count
     * on the day agrees with core's own counter for the same assignment.
     *
     * @return void
     */
    public function test_grading_work_counts_what_is_waiting_and_hides_nothing_to_grade(): void {
        global $DB;

        $gen = $this->getDataGenerator();
        $now = time();
        $teacher = $gen->create_user();
        $course = $gen->create_course();
        $gen->enrol_user($teacher->id, $course->id, 'editingteacher');
        $busy = $gen->create_module('assign', ['course' => $course->id, 'gradingduedate' => $now + 2 * DAYSECS]);
        $idle = $gen->create_module('assign', ['course' => $course->id, 'gradingduedate' => $now + 4 * DAYSECS]);
        foreach ([1, 2, 3] as $i) {
            $student = $gen->create_user();
            $gen->enrol_user($student->id, $course->id, 'student');
            $this->submission((int) $busy->id, (int) $student->id, $now - $i * HOURSECS);
        }

        $this->setUser($teacher);
        $tz = \core_date::get_user_timezone_object();
        $payload = strip::build((int) $teacher->id, $now, $tz);
        $days = $payload['views']['teaching']['days'];
        $busyday = strip::local_day($now + 2 * DAYSECS, $tz);
        $this->assertSame(1, $days[$busyday]['grade']);
        $this->assertSame(3, $days[$busyday]['waiting']);
        $this->assertEqualsWithDelta(1.8, $days[$busyday]['weight'], 0.0001);
        $this->assertArrayNotHasKey(strip::local_day($now + 4 * DAYSECS, $tz), $days, 'Nothing to grade is not grading work.');

        $rows = strip::future(
            (int) $teacher->id,
            [(int) $course->id],
            [(int) $course->id],
            [],
            [],
            ['deadlines'],
            $now,
            $now,
            $now + 10 * DAYSECS
        );
        $instances = [];
        foreach ($rows as $row) {
            if ($row->eventtype === strip::GRADINGDUE) {
                $instances[] = (int) $row->instance;
            }
        }
        $this->assertEqualsCanonicalizing([(int) $busy->id, (int) $idle->id], $instances);

        [$course, $cm] = get_course_and_cm_from_cmid($busy->cmid, 'assign');
        $assign = new \assign(\core\context\module::instance($cm->id), $cm, $course);
        $this->assertSame((int) $assign->count_submissions_need_grading(), $days[$busyday]['waiting']);
        $this->assertSame(3, (int) $DB->count_records('assign_submission', ['assignment' => $busy->id]));
    }

    /**
     * A teaching day records the courses of its grading work apart from its other courses.
     *
     * The grading cell of the closed line lights the cards of the courses with submissions waiting
     * (waitingcourseids), not every course with an item that day: here the same day holds course A's
     * grading work and course B's class deadline, so courseids names both and waitingcourseids A
     * alone. That is what add() records as each item is counted, with no read of its own.
     *
     * @return void
     */
    public function test_a_teaching_day_records_the_courses_of_its_grading_work(): void {
        $gen = $this->getDataGenerator();
        $now = time();
        $teacher = $gen->create_user();
        $grading = $gen->create_course();
        $class = $gen->create_course();
        $gen->enrol_user($teacher->id, $grading->id, 'editingteacher');
        $gen->enrol_user($teacher->id, $class->id, 'editingteacher');
        $busy = $gen->create_module('assign', ['course' => $grading->id, 'gradingduedate' => $now + 2 * DAYSECS]);
        $gen->create_module('assign', ['course' => $class->id, 'duedate' => $now + 2 * DAYSECS]);
        $student = $gen->create_user();
        $gen->enrol_user($student->id, $grading->id, 'student');
        $this->submission((int) $busy->id, (int) $student->id, $now - HOURSECS);

        $this->setUser($teacher);
        $tz = \core_date::get_user_timezone_object();
        $day = strip::build((int) $teacher->id, $now, $tz)['views']['teaching']['days'][strip::local_day($now + 2 * DAYSECS, $tz)];
        $this->assertSame(1, $day['grade']);
        $this->assertSame(1, $day['class']);
        $this->assertEqualsCanonicalizing([(int) $grading->id, (int) $class->id], $day['courseids'], 'control: both courses');
        $this->assertSame([(int) $grading->id], $day['waitingcourseids']);
    }

    /**
     * Grading due today or tomorrow is gradesoon and weighs two more.
     *
     * @return void
     */
    public function test_grading_due_tomorrow_is_gradesoon(): void {
        $gen = $this->getDataGenerator();
        $now = time();
        $teacher = $gen->create_user();
        $course = $gen->create_course();
        $gen->enrol_user($teacher->id, $course->id, 'editingteacher');
        $this->setUser($teacher);
        $tz = \core_date::get_user_timezone_object();
        $tomorrow = strip::window($now, $tz)['tomorrow'];
        $at = (new \DateTimeImmutable($tomorrow . ' 12:00:00', $tz))->getTimestamp();
        $assign = $gen->create_module('assign', ['course' => $course->id, 'gradingduedate' => $at]);
        $student = $gen->create_user();
        $gen->enrol_user($student->id, $course->id, 'student');
        $this->submission((int) $assign->id, (int) $student->id, $now - HOURSECS);

        $day = strip::build((int) $teacher->id, $now, $tz)['views']['teaching']['days'][$tomorrow];

        $this->assertSame(1, $day['gradesoon']);
        $this->assertSame(0, $day['grade']);
        $this->assertEqualsWithDelta(3.6, $day['weight'], 0.0001);
        $this->assertSame($tomorrow, strip::build((int) $teacher->id, $now, $tz)['views']['teaching']['needle']);
    }

    /**
     * Grading work needs the capability to grade that activity, not the course.
     *
     * A prohibition at the module context removes it; the other assignment of the same course, the
     * control, stays.
     *
     * @return void
     */
    public function test_grading_work_follows_the_capability_at_module_context(): void {
        global $DB;

        $gen = $this->getDataGenerator();
        $now = time();
        $teacher = $gen->create_user();
        $course = $gen->create_course();
        $gen->enrol_user($teacher->id, $course->id, 'teacher');
        $allowed = $gen->create_module('assign', ['course' => $course->id, 'gradingduedate' => $now + 2 * DAYSECS]);
        $denied = $gen->create_module('assign', ['course' => $course->id, 'gradingduedate' => $now + 5 * DAYSECS]);
        $student = $gen->create_user();
        $gen->enrol_user($student->id, $course->id, 'student');
        $this->submission((int) $allowed->id, (int) $student->id, $now - HOURSECS);
        $this->submission((int) $denied->id, (int) $student->id, $now - HOURSECS);
        $roleid = (int) $DB->get_field('role', 'id', ['shortname' => 'teacher']);
        assign_capability('mod/assign:grade', CAP_PROHIBIT, $roleid, \core\context\module::instance($denied->cmid)->id);

        $this->setUser($teacher);
        $tz = \core_date::get_user_timezone_object();
        $days = strip::build((int) $teacher->id, $now, $tz)['views']['teaching']['days'];

        $this->assertSame(1, $days[strip::local_day($now + 2 * DAYSECS, $tz)]['grade']);
        $this->assertArrayNotHasKey(strip::local_day($now + 5 * DAYSECS, $tz), $days);
    }

    /**
     * A hidden activity's deadline follows core: the teacher sees what core's factory would show them.
     *
     * Three assignments of one teaching course. The visible one is the control. The one created
     * hidden keeps a visible event (assign's update_calendar() writes no visibility), so the
     * teacher, who may view hidden activities, sees it as core's calendar would, while the learner
     * of the same course, whose rule is the course module's own visibility, does not. The one
     * hidden after creation had its events written invisible by core, so nobody sees it.
     *
     * @return void
     */
    public function test_a_hidden_activity_shows_to_the_teacher_only_where_core_would(): void {
        $gen = $this->getDataGenerator();
        $now = time();
        $teacher = $gen->create_user();
        $learner = $gen->create_user();
        $course = $gen->create_course();
        $gen->enrol_user($teacher->id, $course->id, 'editingteacher');
        $gen->enrol_user($learner->id, $course->id, 'student');
        $gen->create_module('assign', ['course' => $course->id, 'duedate' => $now + 3 * DAYSECS]);
        $gen->create_module('assign', ['course' => $course->id, 'duedate' => $now + 6 * DAYSECS, 'visible' => 0]);
        $later = $gen->create_module('assign', ['course' => $course->id, 'duedate' => $now + 9 * DAYSECS]);
        set_coursemodule_visible($later->cmid, 0);

        $this->setUser($teacher);
        $tz = \core_date::get_user_timezone_object();
        $days = strip::build((int) $teacher->id, $now, $tz)['views']['teaching']['days'];
        $this->assertSame(1, $days[strip::local_day($now + 3 * DAYSECS, $tz)]['class']);
        $this->assertSame(1, $days[strip::local_day($now + 6 * DAYSECS, $tz)]['class']);
        $this->assertArrayNotHasKey(strip::local_day($now + 9 * DAYSECS, $tz), $days);

        cache::make('block_compass', 'calendarstrip')->purge();
        $this->setUser($learner);
        $days = strip::build((int) $learner->id, $now, $tz)['views']['learning']['days'];
        $this->assertSame(1, $days[strip::local_day($now + 3 * DAYSECS, $tz)]['graded']);
        $this->assertArrayNotHasKey(strip::local_day($now + 6 * DAYSECS, $tz), $days);
        $this->assertArrayNotHasKey(strip::local_day($now + 9 * DAYSECS, $tz), $days);
    }

    /**
     * A teacher without moodle/course:viewhiddenactivities does not see a hidden activity's class deadline.
     *
     * The other direction of the rule above. The activity is created hidden, so its event stays
     * visible (the premise of the test above). Before the prohibition the editing teacher sees
     * its deadline, the control that the row is in the counted statement and reaches the teacher
     * by the capability alone; after a role override prohibits the capability, the visible
     * activity beside it is still counted and the hidden one is not.
     *
     * @return void
     */
    public function test_a_teacher_without_the_hidden_activity_capability_does_not_see_a_hidden_deadline(): void {
        global $DB;

        $gen = $this->getDataGenerator();
        $now = time();
        $teacher = $gen->create_user();
        $course = $gen->create_course();
        $gen->enrol_user($teacher->id, $course->id, 'editingteacher');
        $gen->create_module('assign', ['course' => $course->id, 'duedate' => $now + 3 * DAYSECS]);
        $gen->create_module('assign', ['course' => $course->id, 'duedate' => $now + 6 * DAYSECS, 'visible' => 0]);
        $tz = \core_date::get_user_timezone_object();
        $visibleday = strip::local_day($now + 3 * DAYSECS, $tz);
        $hiddenday = strip::local_day($now + 6 * DAYSECS, $tz);

        $this->setUser($teacher);
        $days = strip::build((int) $teacher->id, $now, $tz)['views']['teaching']['days'];
        $this->assertSame(1, $days[$visibleday]['class']);
        $this->assertSame(1, $days[$hiddenday]['class'], 'With the capability the hidden activity shows: the control.');

        $roleid = (int) $DB->get_field('role', 'id', ['shortname' => 'editingteacher'], MUST_EXIST);
        assign_capability(
            'moodle/course:viewhiddenactivities',
            CAP_PROHIBIT,
            $roleid,
            \core\context\course::instance($course->id)->id
        );
        accesslib_clear_all_caches_for_unit_testing();
        cache::make('block_compass', 'calendarstrip')->purge();
        $this->setUser($teacher);

        $days = strip::build((int) $teacher->id, $now, $tz)['views']['teaching']['days'];
        $this->assertSame(1, $days[$visibleday]['class']);
        $this->assertArrayNotHasKey($hiddenday, $days);
    }

    /**
     * An action event that passed earlier today is not a counted due date: the past path decides it.
     *
     * Three assignments of one course, due an hour ago, exactly now and an hour ahead. The counted
     * statement returns the last two (the one at now is the boundary's control, and the one ahead
     * the plain control); the one due an hour ago exists as an event, and is core's to decide.
     *
     * @return void
     */
    public function test_an_action_event_before_now_is_not_counted_as_due(): void {
        global $DB;

        $gen = $this->getDataGenerator();
        $now = time();
        $user = $gen->create_user();
        $course = $gen->create_course();
        $gen->enrol_user($user->id, $course->id, 'student');
        $earlier = $gen->create_module('assign', ['course' => $course->id, 'duedate' => $now - HOURSECS]);
        $edge = $gen->create_module('assign', ['course' => $course->id, 'duedate' => $now]);
        $ahead = $gen->create_module('assign', ['course' => $course->id, 'duedate' => $now + HOURSECS]);
        $this->assertTrue($DB->record_exists('event', [
            'modulename' => 'assign',
            'instance' => $earlier->id,
            'eventtype' => 'due',
            'timesort' => $now - HOURSECS,
        ]));

        $this->setUser($user);
        $rows = strip::future(
            (int) $user->id,
            [(int) $course->id],
            [],
            [],
            [],
            ['deadlines'],
            $now,
            $now - DAYSECS,
            $now + 10 * DAYSECS
        );
        $instances = [];
        foreach ($rows as $row) {
            if ($row->eventtype === 'due') {
                $instances[] = (int) $row->instance;
            }
        }

        $this->assertEqualsCanonicalizing([(int) $edge->id, (int) $ahead->id], $instances);
    }

    /**
     * An activity restricted by an availability condition the learner does not meet is not counted.
     *
     * The activity whose condition the learner meets (available from yesterday) is the control:
     * it is restricted too, so both reach the modinfo question, and only the unmet one is dropped.
     *
     * @return void
     */
    public function test_an_activity_the_learner_cannot_access_is_not_counted(): void {
        $this->setAdminUser();
        set_config('enableavailability', 1);
        $gen = $this->getDataGenerator();
        $now = time();
        $user = $gen->create_user();
        $course = $gen->create_course();
        $gen->enrol_user($user->id, $course->id, 'student');
        $unmet = json_encode(\core_availability\tree::get_root_json(
            [\availability_date\condition::get_json('>=', $now + 365 * DAYSECS)]
        ));
        $met = json_encode(\core_availability\tree::get_root_json(
            [\availability_date\condition::get_json('>=', $now - DAYSECS)]
        ));
        $gen->create_module('assign', ['course' => $course->id, 'duedate' => $now + 3 * DAYSECS, 'availability' => $met]);
        $gen->create_module('assign', ['course' => $course->id, 'duedate' => $now + 6 * DAYSECS, 'availability' => $unmet]);

        $this->setUser($user);
        $tz = \core_date::get_user_timezone_object();
        $days = strip::build((int) $user->id, $now, $tz)['views']['learning']['days'];

        $this->assertSame(1, $days[strip::local_day($now + 3 * DAYSECS, $tz)]['graded']);
        $this->assertArrayNotHasKey(strip::local_day($now + 6 * DAYSECS, $tz), $days);
    }

    /**
     * An activity in a section restricted from the learner is not counted, in either view.
     *
     * The section's availability is not on the course module, so only the section join of the
     * statement flags the row for modinfo. The same section without the condition is the control
     * (counted); the teacher, who ignores availability restrictions, still sees it.
     *
     * @return void
     */
    public function test_an_activity_in_a_restricted_section_is_not_counted(): void {
        global $DB;

        $this->setAdminUser();
        set_config('enableavailability', 1);
        $gen = $this->getDataGenerator();
        $now = time();
        $user = $gen->create_user();
        $teacher = $gen->create_user();
        $course = $gen->create_course(['numsections' => 2]);
        $gen->enrol_user($user->id, $course->id, 'student');
        $gen->enrol_user($teacher->id, $course->id, 'editingteacher');
        $gen->create_module('assign', ['course' => $course->id, 'section' => 1, 'duedate' => $now + 3 * DAYSECS]);
        $unmet = json_encode(\core_availability\tree::get_root_json(
            [\availability_date\condition::get_json('>=', $now + 365 * DAYSECS)]
        ));
        $tz = \core_date::get_user_timezone_object();
        $day = strip::local_day($now + 3 * DAYSECS, $tz);

        $this->setUser($user);
        $days = strip::build((int) $user->id, $now, $tz)['views']['learning']['days'];
        $this->assertSame(1, $days[$day]['graded'], 'Without the restriction the activity is counted: the control.');

        $DB->set_field('course_sections', 'availability', $unmet, ['course' => $course->id, 'section' => 1]);
        rebuild_course_cache((int) $course->id, true);
        cache::make('block_compass', 'calendarstrip')->purge();
        $this->setUser($user);
        $days = strip::build((int) $user->id, $now, $tz)['views']['learning']['days'];
        $this->assertArrayNotHasKey($day, $days);

        cache::make('block_compass', 'calendarstrip')->purge();
        $this->setUser($teacher);
        $days = strip::build((int) $teacher->id, $now, $tz)['views']['teaching']['days'];
        $this->assertSame(1, $days[$day]['class'], 'The teacher ignores availability restrictions.');
    }

    /**
     * An activity inside a subsection of a restricted section is not counted, though no column of its row is restricted.
     *
     * A mod_subsection's section is delegated: core makes it unavailable when the section holding the
     * subsection is (section_info::check_delegated_available()), while the activity's own availability and
     * its own section's stay NULL. The control is the same activity before the outer section is restricted.
     *
     * @return void
     */
    public function test_an_activity_in_a_subsection_of_a_restricted_section_is_not_counted(): void {
        global $DB;

        $this->setAdminUser();
        set_config('enableavailability', 1);
        $gen = $this->getDataGenerator();
        $now = time();
        $user = $gen->create_user();
        $course = $gen->create_course(['numsections' => 2]);
        $gen->enrol_user($user->id, $course->id, 'student');
        $subsection = $gen->create_module('subsection', ['course' => $course->id, 'section' => 1]);
        $delegated = get_fast_modinfo($course->id)->get_section_info_by_component('mod_subsection', (int) $subsection->id);
        $gen->create_module('assign', ['course' => $course->id, 'section' => $delegated->section, 'duedate' => $now + 3 * DAYSECS]);
        $tz = \core_date::get_user_timezone_object();
        $day = strip::local_day($now + 3 * DAYSECS, $tz);

        $this->setUser($user);
        $days = strip::build((int) $user->id, $now, $tz)['views']['learning']['days'];
        $this->assertSame(1, $days[$day]['graded'], 'Without the restriction the activity is counted: the control.');

        $unmet = json_encode(\core_availability\tree::get_root_json(
            [\availability_date\condition::get_json('>=', $now + 365 * DAYSECS)]
        ));
        $DB->set_field('course_sections', 'availability', $unmet, ['course' => $course->id, 'section' => 1]);
        rebuild_course_cache((int) $course->id, true);
        cache::make('block_compass', 'calendarstrip')->purge();
        $this->setUser($user);
        $days = strip::build((int) $user->id, $now, $tz)['views']['learning']['days'];
        $this->assertArrayNotHasKey($day, $days);
    }

    /**
     * A learner whose role cannot view the activity does not get its deadline counted.
     *
     * mod/assign:view prohibited in one activity's context; the untouched sibling is the control.
     *
     * @return void
     */
    public function test_an_activity_without_the_view_capability_is_not_counted(): void {
        global $DB;

        $gen = $this->getDataGenerator();
        $now = time();
        $user = $gen->create_user();
        $course = $gen->create_course();
        $gen->enrol_user($user->id, $course->id, 'student');
        $gen->create_module('assign', ['course' => $course->id, 'duedate' => $now + 3 * DAYSECS]);
        $blocked = $gen->create_module('assign', ['course' => $course->id, 'duedate' => $now + 6 * DAYSECS]);
        $tz = \core_date::get_user_timezone_object();
        $open = strip::local_day($now + 3 * DAYSECS, $tz);
        $closed = strip::local_day($now + 6 * DAYSECS, $tz);

        $this->setUser($user);
        $days = strip::build((int) $user->id, $now, $tz)['views']['learning']['days'];
        $this->assertSame(1, $days[$closed]['graded'], 'With the capability it is counted: the control.');

        $roleid = (int) $DB->get_field('role', 'id', ['shortname' => 'student'], MUST_EXIST);
        assign_capability('mod/assign:view', CAP_PROHIBIT, $roleid, \core\context\module::instance((int) $blocked->cmid)->id);
        accesslib_clear_all_caches_for_unit_testing();
        cache::make('block_compass', 'calendarstrip')->purge();
        $this->setUser($user);

        $days = strip::build((int) $user->id, $now, $tz)['views']['learning']['days'];
        $this->assertSame(1, $days[$open]['graded']);
        $this->assertArrayNotHasKey($closed, $days);
    }

    /**
     * A site event counts for its day without putting the site in the day's courses.
     *
     * The course event of the same day is the control: its course is listed, the site's is not.
     *
     * @return void
     */
    public function test_a_site_event_does_not_list_the_site_among_a_days_courses(): void {
        $gen = $this->getDataGenerator();
        $now = time();
        $user = $gen->create_user();
        $course = $gen->create_course();
        $gen->enrol_user($user->id, $course->id, 'student');
        $this->setUser($user);
        $at = $now + 4 * DAYSECS;
        $this->event('course', (int) $course->id, 0, 0, $at);
        $this->event('site', SITEID, 0, 0, $at);
        unset_config('calendar_sources', 'block_compass');

        $tz = \core_date::get_user_timezone_object();
        $day = strip::build((int) $user->id, $now, $tz)['views']['learning']['days'][strip::local_day($at, $tz)];

        $this->assertSame(2, $day['event'], 'Both events count: the control that the site event is on the day.');
        $this->assertSame([(int) $course->id], $day['courseids']);
    }

    /**
     * An event of several days counts on every day it covers inside the window, as the day card lists it.
     *
     * Three course events in each of a learning and a teaching course: one that started twenty days ago (before the
     * window) and ends in the middle of tomorrow, one from in three days to the midnight that ends the fifth day
     * from now, and an instant in four days. The days before the window have no counter; a day that only the end at
     * midnight touches has none either. Each covered day's card lists as many events as the strip counts, in both
     * views, the first day of the window and a day with nothing included: the two are one answer.
     *
     * @return void
     */
    public function test_an_event_of_several_days_counts_on_each_day_it_covers(): void {
        global $PAGE;

        $gen = $this->getDataGenerator();
        $user = $gen->create_user(['timezone' => 'America/Sao_Paulo']);
        $learning = $gen->create_course();
        $teaching = $gen->create_course();
        $gen->enrol_user($user->id, $learning->id, 'student');
        $gen->enrol_user($user->id, $teaching->id, 'editingteacher');
        $this->setUser($user);
        $tz = \core_date::get_user_timezone_object();
        $now = time();
        $midnight = fn(int $days): int => (new \DateTimeImmutable('@' . $now))->setTimezone($tz)->setTime(0, 0)
            ->modify("{$days} days")->getTimestamp();
        foreach ([$learning, $teaching] as $course) {
            $this->event('course', (int) $course->id, 0, 0, $midnight(-20), $midnight(1) + 12 * HOURSECS - $midnight(-20));
            $this->event('course', (int) $course->id, 0, 0, $midnight(3), $midnight(6) - $midnight(3));
            $this->event('course', (int) $course->id, 0, 0, $midnight(4) + HOURSECS);
        }

        $built = strip::compute((int) $user->id, $now, $tz);
        $output = $PAGE->get_renderer('core');
        foreach (strip::VIEWS as $view) {
            $days = $built['payload']['views'][$view]['days'];
            $counted = [];
            $listed = [];
            foreach ([-10, -1, 0, 1, 2, 3, 4, 5, 6] as $offset) {
                $date = strip::local_day($midnight($offset), $tz);
                $counted[$offset] = $days[$date]['event'] ?? 0;
                $items = day::build((int) $user->id, $date, $view, $built['sets'], $now, $tz, $output)['items'];
                $listed[$offset] = count($items);
            }
            $this->assertSame([-10 => 1, -1 => 1, 0 => 1, 1 => 1, 2 => 0, 3 => 1, 4 => 2, 5 => 1, 6 => 0], $counted, $view);
            $this->assertSame($counted, $listed, $view . ': the card and the strip disagree');
            $this->assertArrayNotHasKey(strip::local_day($midnight(-11), $tz), $days, $view . ': before the window');
            $this->assertSame(1.0, $days[strip::local_day($midnight(4), $tz)]['weight'], $view . ': each event weighs 0.5 a day');
            $this->assertSame(
                [(int) ($view === 'learning' ? $learning->id : $teaching->id)],
                $days[strip::local_day($midnight(5), $tz)]['courseids'],
                $view . ': a covered day lights the course'
            );
        }
    }

    /**
     * The five types of event a person can add.
     *
     * @return array
     */
    public static function event_types(): array {
        return [
            'personal' => ['user'],
            'group' => ['group'],
            'course' => ['course'],
            'category' => ['category'],
            'site' => ['site'],
        ];
    }

    /**
     * An event saved in Moodle's own dialogue counts as one with an empty module name does, whatever its type.
     *
     * Core's form stores the module name '0'; other writers store ''. An instant tomorrow and an event from the
     * second to the fourth day from now, each saved both ways, with the type's own source alone on: two on every
     * day covered, none beside them, in the strip and on the day's card, where neither names an activity and both
     * wear the same icon.
     *
     * @param string $type The event type.
     * @return void
     */
    #[DataProvider('event_types')]
    public function test_an_event_from_cores_dialogue_counts_on_each_day_it_covers(string $type): void {
        global $DB, $PAGE;

        $gen = $this->getDataGenerator();
        $user = $gen->create_user(['timezone' => 'UTC']);
        $category = $gen->create_category();
        $courses = [];
        foreach (['learning' => 'student', 'teaching' => 'editingteacher'] as $view => $role) {
            $course = $gen->create_course(['category' => $category->id]);
            $gen->enrol_user($user->id, $course->id, $role);
            $group = $gen->create_group(['courseid' => $course->id]);
            $gen->create_group_member(['groupid' => $group->id, 'userid' => $user->id]);
            $courses[$view] = [(int) $course->id, (int) $group->id];
        }
        set_config('calendar_sources', $type, 'block_compass');
        $tz = new \DateTimeZone('UTC');
        $now = time();
        $today = $now - $now % DAYSECS;
        $spans = [[$today + DAYSECS + 9 * HOURSECS, 0], [$today + 2 * DAYSECS + 9 * HOURSECS, 2 * DAYSECS]];

        // A personal event is its owner's to add; the administrator adds the rest.
        $type === 'user' ? $this->setUser($user) : $this->setAdminUser();
        $inboth = !in_array($type, ['course', 'group'], true);
        foreach ($inboth ? [$courses['learning']] : $courses as [$courseid, $groupid]) {
            foreach ($spans as [$start, $duration]) {
                [$fields, $row] = match ($type) {
                    'user' => [[], [0, 0, (int) $user->id, 0]],
                    'group' => [['groupcourseid' => $courseid, 'groupid' => $groupid], [$courseid, $groupid, 0, 0]],
                    'course' => [['courseid' => $courseid], [$courseid, 0, 0, 0]],
                    'category' => [['categoryid' => $category->id], [0, 0, 0, (int) $category->id]],
                    'site' => [[], [(int) SITEID, 0, 0, 0]],
                };
                $id = $this->dialogue_event($type, $fields, $start, $duration);
                $stored = $DB->get_record('event', ['id' => $id], '*', MUST_EXIST);
                $this->assertSame(
                    ['0', $start, $duration],
                    [$stored->modulename, (int) $stored->timestart, (int) $stored->timeduration],
                    'Precondition: how core stores it.'
                );
                $this->event($type, $row[0], $row[1], $row[2], $start, $duration, $row[3]);
            }
        }
        $this->assertSame(
            $DB->count_records('event', ['modulename' => '0']),
            $DB->count_records('event', ['modulename' => '']),
            'Precondition: as many events of the other kind.'
        );

        $this->setUser($user);
        $built = strip::compute((int) $user->id, $now, $tz);
        $output = $PAGE->get_renderer('core');
        foreach (strip::VIEWS as $view) {
            $counted = [];
            $listed = [];
            $drawn = [];
            for ($offset = 0; $offset <= 5; $offset++) {
                $date = strip::local_day($today + $offset * DAYSECS, $tz);
                $counted[$offset] = $built['payload']['views'][$view]['days'][$date]['event'] ?? 0;
                $items = day::build((int) $user->id, $date, $view, $built['sets'], $now, $tz, $output)['items'];
                $listed[$offset] = count($items);
                foreach ($items as $item) {
                    $drawn[json_encode([$item['modulename'], $item['purpose'], $item['iconurl']])] = $item['modulename'];
                }
            }
            $this->assertSame([0, 2, 2, 2, 2, 0], $counted, $view);
            $this->assertSame($counted, $listed, $view . ': the card and the strip disagree');
            $this->assertSame([''], array_values($drawn), $view . ': one look for both, and no activity named');
        }
    }

    /**
     * An event saved in Moodle's own dialogue is no activity's, and an activity's event is still told apart.
     *
     * On one day: a personal and a course event from the dialogue, and a quiz that opens. Each source admits its
     * own: the quiz belongs to the course source, the personal event to its own. Once the quiz's event points at
     * no quiz it is dropped, and is not taken for an event with no activity.
     *
     * @return void
     */
    public function test_an_event_from_cores_dialogue_is_told_apart_from_an_activitys(): void {
        global $DB;

        $gen = $this->getDataGenerator();
        $user = $gen->create_user(['timezone' => 'UTC']);
        $course = $gen->create_course();
        $gen->enrol_user($user->id, $course->id, 'student');
        $tz = new \DateTimeZone('UTC');
        $now = time();
        $at = $now - $now % DAYSECS + 3 * DAYSECS + 9 * HOURSECS;
        $this->setAdminUser();
        // With a closing time too, the opening is a standard event; alone it would be an action.
        $quiz = $gen->create_module('quiz', ['course' => $course->id, 'timeopen' => $at, 'timeclose' => $at + 5 * DAYSECS]);
        $this->dialogue_event('course', ['courseid' => $course->id], $at);
        $this->setUser($user);
        $this->dialogue_event('user', [], $at);
        $count = function (string $sources) use ($user, $now, $tz, $at): int {
            set_config('calendar_sources', $sources, 'block_compass');
            $days = strip::build((int) $user->id, $now, $tz)['views']['learning']['days'];
            return $days[strip::local_day($at, $tz)]['event'] ?? 0;
        };

        $this->assertSame(1, $count('user'), 'the personal event alone');
        $this->assertSame(2, $count('course'), 'the course event and the quiz');
        $this->assertSame(3, $count('course,user'));
        $this->assertSame(0, $count('site'));

        $DB->set_field('event', 'instance', $quiz->id + 1000, ['modulename' => 'quiz', 'instance' => $quiz->id]);
        $this->assertSame(1, $count('course'), 'an activity that is gone');
    }

    /**
     * An event moved to another day in Moodle's calendar stays in the strip.
     *
     * Core writes the module name '0' over the empty one it had.
     *
     * @return void
     */
    public function test_an_event_moved_in_cores_calendar_is_counted_on_its_new_day(): void {
        global $DB;

        $gen = $this->getDataGenerator();
        $user = $gen->create_user(['timezone' => 'UTC']);
        $this->setUser($user);
        $tz = new \DateTimeZone('UTC');
        $now = time();
        $at = $now - $now % DAYSECS + 3 * DAYSECS + 9 * HOURSECS;
        $this->event('user', 0, 0, (int) $user->id, $at);
        set_config('calendar_sources', 'user', 'block_compass');
        $counted = fn(): array => array_filter(array_map(
            fn(array $day): int => $day['event'],
            strip::build((int) $user->id, $now, $tz)['views']['learning']['days']
        ));
        $this->assertSame([strip::local_day($at, $tz) => 1], $counted(), 'Control: before the move.');

        $this->calendar_service('core_calendar_update_event_start_day', [
            'eventid' => (int) $DB->get_field('event', 'id', ['userid' => $user->id]),
            'daytimestamp' => $at + 2 * DAYSECS,
        ]);

        $this->assertSame('0', $DB->get_field('event', 'modulename', ['userid' => $user->id]), 'Precondition: what core wrote.');
        $this->assertSame([strip::local_day($at + 2 * DAYSECS, $tz) => 1], $counted());
    }

    /**
     * Events with no activity never replace each other: the override rule is an activity's.
     *
     * Asked of them, the rule would walk every such event of the site for each row, since they share a module name,
     * an instance and a type. The priorities stand in for that cost: with the rule asked, the second event is
     * replaced by the first. The control: the same two rows, made an assignment's, are one event.
     *
     * @return void
     */
    public function test_events_from_cores_dialogue_never_replace_each_other(): void {
        global $DB;

        $gen = $this->getDataGenerator();
        $user = $gen->create_user(['timezone' => 'UTC']);
        $course = $gen->create_course();
        $gen->enrol_user($user->id, $course->id, 'student');
        $group = $gen->create_group(['courseid' => $course->id]);
        $gen->create_group_member(['groupid' => $group->id, 'userid' => $user->id]);
        $assign = $gen->create_module('assign', ['course' => $course->id]);
        $tz = new \DateTimeZone('UTC');
        $now = time();
        $at = $now - $now % DAYSECS + 3 * DAYSECS + 9 * HOURSECS;
        $this->setAdminUser();
        $ids = [];
        foreach ([1, 2] as $priority) {
            $ids[] = $id = $this->dialogue_event('group', ['groupcourseid' => $course->id, 'groupid' => $group->id], $at);
            $DB->set_field('event', 'priority', $priority, ['id' => $id]);
        }
        $this->setUser($user);
        set_config('calendar_sources', 'course,group', 'block_compass');
        $count = function () use ($user, $now, $tz, $at): int {
            $days = strip::build((int) $user->id, $now, $tz)['views']['learning']['days'];
            return $days[strip::local_day($at, $tz)]['event'] ?? 0;
        };

        $this->assertSame(2, $count());

        foreach ($ids as $id) {
            $DB->update_record('event', (object) ['id' => $id, 'modulename' => 'assign', 'instance' => $assign->id]);
        }
        $this->assertSame(1, $count(), 'Control: an activity\'s are asked the rule.');
    }

    /**
     * A period counts an event of several days once, however many of its days the event covers.
     *
     * One event from today to the end of the eighth day from now, and an instant in five days: Today 1, Tomorrow 1,
     * This week 2 (not 6) and Later 1 (not 2).
     *
     * @return void
     */
    public function test_a_period_counts_an_event_of_several_days_once(): void {
        [$userid, $courses, $tz] = $this->revalidation_fixture();
        $now = time();
        $midnight = fn(int $days): int => (new \DateTimeImmutable('@' . $now))->setTimezone($tz)->setTime(0, 0)
            ->modify("{$days} days")->getTimestamp();
        $this->event('course', (int) $courses[0]->id, 0, 0, $midnight(0), $midnight(9) - $midnight(0));
        $this->event('course', (int) $courses[0]->id, 0, 0, $midnight(5) + HOURSECS);

        $counts = strip::counts($userid, $now, 1, $tz);

        $periods = array_column($counts['views']['learning']['periods'], 'count', 'key');
        $this->assertSame(['today' => 1, 'tomorrow' => 1, 'week' => 2, 'later' => 1], $periods);
    }

    /**
     * The zones whose clock skips midnight, on the day it does: from 00:00 to 01:00.
     *
     * @return array
     */
    public static function skipped_midnights(): array {
        return ['Cairo' => ['Africa/Cairo', '2026-04-24'], 'Santiago' => ['America/Santiago', '2026-09-06']];
    }

    /**
     * Where the clock skips midnight, a day still begins and ends at its own first instant.
     *
     * The day's successive bounds touch with no overlap, from two days before the skip to two after; the window of
     * that day begins with its first day's bound and ends with its last's. An event at 00:30 of the day after the
     * skip is counted and listed on that day alone, and one at 00:30 of the day after the window nowhere, in both
     * views. Control: the zone does skip midnight on that date.
     *
     * @param string $zone The timezone.
     * @param string $date The day without a midnight, Y-m-d.
     * @return void
     */
    #[DataProvider('skipped_midnights')]
    public function test_a_day_without_a_midnight_keeps_its_bounds(string $zone, string $date): void {
        global $PAGE;

        $tz = new \DateTimeZone($zone);
        $noon = new \DateTimeImmutable($date . ' 12:00:00', $tz);
        $this->assertSame('01:00', $noon->setTime(0, 0)->format('H:i'), 'control: the clock skips midnight');
        $offset = fn(int $days): string => $noon->modify("{$days} days")->format('Y-m-d');
        foreach ([-2, -1, 0, 1] as $days) {
            $this->assertSame(
                day::bounds($offset($days), $tz)[1] + 1,
                day::bounds($offset($days + 1), $tz)[0],
                "{$offset($days)} ends where the next day begins"
            );
        }
        $now = $noon->getTimestamp();
        $window = strip::window($now, $tz);
        $this->assertSame(day::bounds($window['firstday'], $tz)[0], $window['from']);
        $this->assertSame(day::bounds($window['lastday'], $tz)[1] + 1, $window['to']);

        $gen = $this->getDataGenerator();
        $user = $gen->create_user(['timezone' => $zone]);
        $this->setUser($user);
        $courses = ['learning' => $gen->create_course(), 'teaching' => $gen->create_course()];
        $gen->enrol_user($user->id, $courses['learning']->id, 'student');
        $gen->enrol_user($user->id, $courses['teaching']->id, 'editingteacher');
        foreach ($courses as $course) {
            foreach ([$offset(1), (new \DateTimeImmutable($window['lastday']))->modify('+1 day')->format('Y-m-d')] as $day) {
                $time = (new \DateTimeImmutable($day . ' 00:30:00', $tz))->getTimestamp();
                $this->event('course', (int) $course->id, 0, 0, $time);
            }
        }

        $built = strip::compute((int) $user->id, $now, $tz, false);
        $output = $PAGE->get_renderer('core');
        foreach (strip::VIEWS as $view) {
            $this->assertSame([$offset(1)], array_keys($built['payload']['views'][$view]['days']), $view . ': counted');
            $listed = fn(string $day): int => count(
                day::build((int) $user->id, $day, $view, $built['sets'], $now, $tz, $output)['items']
            );
            $this->assertSame([0, 1], [$listed($date), $listed($offset(1))], $view . ': listed');
        }
    }

    /**
     * The zones whose clock repeats midnight, on the day it does: from 01:00 back to 00:00.
     *
     * @return array
     */
    public static function repeated_midnights(): array {
        return ['Azores' => ['Atlantic/Azores', '2026-10-25'], 'Havana' => ['America/Havana', '2024-11-03']];
    }

    /**
     * Where the clock repeats midnight, a day begins at the first of the two, for the window as for the card.
     *
     * Asked at noon of each day from the one before the repeat to the one on which it is the window's first: the
     * window's first instant, today's and its last are those of the days' cards. An event at the first 00:30 of the
     * repeated day is counted on it from every one of them, the last included. Control: midnight does come twice.
     *
     * @param string $zone The timezone.
     * @param string $date The day with two midnights, Y-m-d.
     * @return void
     */
    #[DataProvider('repeated_midnights')]
    public function test_a_day_with_two_midnights_begins_at_the_first(string $zone, string $date): void {
        $tz = new \DateTimeZone($zone);
        $first = (new \DateTimeImmutable($date . ' 00:00:00', $tz))->getTimestamp();
        $this->assertSame($date . ' 00:00', (new \DateTimeImmutable('@' . ($first + HOURSECS)))->setTimezone($tz)
            ->format('Y-m-d H:i'), 'control: the clock repeats midnight');
        $user = $this->getDataGenerator()->create_user(['timezone' => $zone]);
        $this->setUser($user);
        $this->event('user', 0, 0, (int) $user->id, $first + 30 * MINSECS);
        set_config('calendar_sources', 'user', 'block_compass');
        $this->assertSame([$first, $first + 25 * HOURSECS - 1], day::bounds($date, $tz));

        for ($days = -1; $days <= strip::PAST_DAYS; $days++) {
            $now = (new \DateTimeImmutable($date . ' 12:00:00', $tz))->modify("{$days} days")->getTimestamp();
            $window = strip::window($now, $tz);
            $this->assertSame(
                [
                    day::bounds($window['firstday'], $tz)[0],
                    day::bounds($window['today'], $tz)[0],
                    day::bounds($window['lastday'], $tz)[1] + 1,
                ],
                [$window['from'], $window['todaystart'], $window['to']],
                "from {$window['today']}"
            );
            $counted = strip::compute((int) $user->id, $now, $tz, false)['payload']['views']['learning']['days'];
            $this->assertSame([$date], array_keys($counted), "counted from {$window['today']}");
        }
    }

    /**
     * A teaching day finds the events already on through the entry, not by looking through the table again.
     *
     * The day's statement reads the starts of its own range and the ids the entry recorded, so its cost is the
     * day's. Without the recorded ids the event of several days is not in the day (what shows the table is not
     * searched), and sets without the list, which no build makes, search it. An event shortened since the build so
     * that it no longer reaches the day is left out, and one moved into the day is listed once: its row is read again.
     *
     * @return void
     */
    public function test_a_teaching_day_finds_the_events_already_on_through_the_entry(): void {
        global $DB, $PAGE;

        $gen = $this->getDataGenerator();
        $user = $gen->create_user(['timezone' => 'UTC']);
        $course = $gen->create_course();
        $gen->enrol_user($user->id, $course->id, 'editingteacher');
        $this->setUser($user);
        $tz = new \DateTimeZone('UTC');
        $now = time();
        $midnight = $now - $now % DAYSECS;
        $this->event('course', (int) $course->id, 0, 0, $midnight - 20 * DAYSECS, 25 * DAYSECS);
        $this->event('course', (int) $course->id, 0, 0, $midnight + HOURSECS, HOURSECS);
        $sets = strip::compute((int) $user->id, $now, $tz)['sets'];
        $output = $PAGE->get_renderer('core');
        $listed = fn(array $sets, int $days): int => count(day::build(
            (int) $user->id,
            strip::local_day($midnight + $days * DAYSECS, $tz),
            'teaching',
            $sets,
            $now,
            $tz,
            $output
        )['items']);

        $this->assertCount(1, $sets['spans'], 'the event inside one day is not recorded');
        $this->assertSame([2, 1, 0], [$listed($sets, 0), $listed($sets, 4), $listed($sets, 5)]);
        $this->assertSame([1, 0], [$listed(['spans' => []] + $sets, 0), $listed(['spans' => []] + $sets, 4)]);
        $this->assertSame(1, $listed(array_diff_key($sets, ['spans' => true]), 4), 'control: the search finds it');

        $DB->set_field('event', 'timeduration', 21 * DAYSECS, ['id' => $sets['spans'][0][0]]);
        $this->assertSame([2, 0], [$listed($sets, 0), $listed($sets, 4)], 'an event shortened since');
        $DB->set_field('event', 'timestart', $midnight + 2 * HOURSECS, ['id' => $sets['spans'][0][0]]);
        $this->assertSame(2, $listed($sets, 0), 'an event moved into the day since is listed once');
        $this->assertDebuggingNotCalled('and read once: core complains of a row that comes twice');
    }

    /**
     * An event longer than a day opens Up next's gate on the day it starts, and never again.
     *
     * A calm day in the middle of a term-long event costs no request (ADR-016 decision 3). Kept as the controls: an
     * appointment that began yesterday evening and is still on, its whole length, and a long event from today,
     * until midnight.
     *
     * @return void
     */
    public function test_a_long_event_opens_the_gate_only_on_its_first_day(): void {
        $tz = new \DateTimeZone('UTC');
        $midnight = 1760000000 - 1760000000 % DAYSECS;
        $now = $midnight + 12 * HOURSECS;
        $window = strip::window($now, $tz);
        $item = fn(int $start, int $duration): array =>
            $this->upcoming_item('event', 'both', strip::local_day($start, $tz), $start, $duration);
        $gate = fn(array $items, int $at): bool => strip::gate_opens(
            ['upcoming' => [], 'events' => strip::events($items, $at, $window, $tz)['teaching']],
            $at,
            6 * HOURSECS
        );

        $term = $item($midnight - 5 * DAYSECS, 40 * DAYSECS);
        $this->assertSame(['learning' => [], 'teaching' => []], strip::events([$term], $now, $window, $tz));
        $this->assertFalse($gate([$term], $now), 'a calm day asks');

        $night = $item($midnight - 2 * HOURSECS, DAYSECS);
        $pairs = strip::events([$night], $now, $window, $tz)['learning'];
        $this->assertSame([[$midnight - 2 * HOURSECS, $midnight + 22 * HOURSECS]], $pairs);
        $this->assertTrue($gate([$night], $now), 'control: an appointment past midnight is on');

        $week = $item($midnight + 9 * HOURSECS, 5 * DAYSECS);
        $pairs = strip::events([$week], $now, $window, $tz)['learning'];
        $this->assertSame([[$midnight + 9 * HOURSECS, $midnight + DAYSECS]], $pairs);
        $this->assertTrue($gate([$week], $now), 'control: the day it starts');
        $this->assertFalse($gate([$week], $midnight + DAYSECS));
    }

    /**
     * Above inventory_max the course set keeps the starred courses, then the most recently opened.
     *
     * Four courses and a bound of two: the starred one that was never opened and the most recently
     * opened of the rest are kept. At a bound of four the same set is whole and not flagged, which
     * is also the edge where the count equals the bound.
     *
     * @return void
     */
    public function test_the_course_set_is_bounded_at_inventory_max_keeping_starred_then_recent(): void {
        $gen = $this->getDataGenerator();
        $plugin = $gen->get_plugin_generator('block_compass');
        $now = time();
        $user = $gen->create_user();
        $starred = $gen->create_course();
        $recent = $gen->create_course();
        $older = $gen->create_course();
        $never = $gen->create_course();
        foreach ([$starred, $recent, $older, $never] as $course) {
            $plugin->enrol_at((int) $user->id, (int) $course->id, $now - 10 * DAYSECS);
        }
        $plugin->favourite((int) $user->id, (int) $starred->id);
        $plugin->access_at((int) $user->id, (int) $recent->id, $now - HOURSECS);
        $plugin->access_at((int) $user->id, (int) $older->id, $now - 5 * DAYSECS);
        $this->setUser($user);

        set_config('inventory_max', 4, 'block_compass');
        [$courses, $bounded] = strip::courses((int) $user->id, $now);
        $this->assertCount(4, $courses);
        $this->assertFalse($bounded, 'A set equal to the bound is not cut.');

        set_config('inventory_max', 2, 'block_compass');
        [$courses, $bounded] = strip::courses((int) $user->id, $now);
        $this->assertEqualsCanonicalizing(
            [(int) $starred->id, (int) $recent->id],
            array_map('intval', array_keys($courses))
        );
        $this->assertTrue($bounded);

        $payload = strip::build((int) $user->id, $now, \core_date::get_user_timezone_object());
        $this->assertTrue($payload['bounded']);
        $this->assertEqualsCanonicalizing([(int) $starred->id, (int) $recent->id], $payload['courseids']);
    }

    /**
     * An override replaces the base event: core's lowest-priority rule (bench P5).
     *
     * Learner A is in the overridden group, so the group override (priority 1) replaces the base
     * deadline; learner B holds a user override (priority 0, courseid 0), found through the
     * activity's course; learner C, the control, has neither and keeps the base deadline.
     *
     * @return void
     */
    public function test_an_override_replaces_the_base_event(): void {
        $gen = $this->getDataGenerator();
        $now = time();
        $course = $gen->create_course();
        [$a, $b, $c] = [$gen->create_user(), $gen->create_user(), $gen->create_user()];
        foreach ([$a, $b, $c] as $user) {
            $gen->enrol_user($user->id, $course->id, 'student');
        }
        $group = $gen->create_group(['courseid' => $course->id]);
        $gen->create_group_member(['groupid' => $group->id, 'userid' => $a->id]);
        $assign = $gen->create_module('assign', ['course' => $course->id, 'duedate' => $now + 3 * DAYSECS]);
        $assigngen = $gen->get_plugin_generator('mod_assign');
        $assigngen->create_override([
            'assignid' => $assign->id,
            'groupid' => $group->id,
            'duedate' => $now + 6 * DAYSECS,
            'sortorder' => 1,
        ]);
        $assigngen->create_override(['assignid' => $assign->id, 'userid' => $b->id, 'duedate' => $now + 8 * DAYSECS]);

        $expected = [
            [$a, 6],
            [$b, 8],
            [$c, 3],
        ];
        foreach ($expected as [$user, $offset]) {
            cache::make('block_compass', 'calendarstrip')->purge();
            $this->setUser($user);
            $tz = \core_date::get_user_timezone_object();
            $days = strip::build((int) $user->id, $now, $tz)['views']['learning']['days'];
            $counted = [];
            foreach ($days as $date => $data) {
                if ($data['graded'] + $data['gradedsoon'] > 0) {
                    $counted[] = $date;
                }
            }
            $this->assertSame([strip::local_day($now + $offset * DAYSECS, $tz)], $counted, "user {$user->id}");
        }
    }

    /**
     * The admin's sources decide what is counted; an empty choice counts nothing.
     *
     * Default sources: the course and the site event count, the personal event does not. Only
     * deadlines and personal: the personal event and the assignment count, the course and site
     * events do not. Nothing ticked: nothing counts, the assignment included.
     *
     * @return void
     */
    public function test_the_calendar_sources_decide_what_is_counted(): void {
        $gen = $this->getDataGenerator();
        $now = time();
        $user = $gen->create_user();
        $course = $gen->create_course();
        $gen->enrol_user($user->id, $course->id, 'student');
        $gen->create_module('assign', ['course' => $course->id, 'duedate' => $now + 3 * DAYSECS]);
        $this->setUser($user);
        $at = $now + 5 * DAYSECS;
        $this->event('course', (int) $course->id, 0, 0, $at);
        $this->event('site', SITEID, 0, 0, $at);
        $this->event('user', 0, 0, (int) $user->id, $at);
        $tz = \core_date::get_user_timezone_object();
        $eventday = strip::local_day($at, $tz);
        $dueday = strip::local_day($now + 3 * DAYSECS, $tz);

        unset_config('calendar_sources', 'block_compass');
        $days = strip::build((int) $user->id, $now, $tz)['views']['learning']['days'];
        $window = strip::window($now, $tz);
        $rows = strip::future(
            (int) $user->id,
            [(int) $course->id],
            [],
            [],
            [],
            config::calendar_sources(),
            $now,
            $window['from'],
            $window['to']
        );
        $found = array_map(fn(\stdClass $row): string => $row->eventtype . '@' . $row->courseid, $rows);
        $message = 'Rows: ' . implode(', ', $found) . '; day: ' . json_encode($days[$eventday]);
        $this->assertSame(2, $days[$eventday]['event'], $message);
        $this->assertSame(1, $days[$dueday]['graded']);

        set_config('calendar_sources', 'deadlines,user', 'block_compass');
        $days = strip::build((int) $user->id, $now, $tz)['views']['learning']['days'];
        $this->assertSame(1, $days[$eventday]['event']);
        $this->assertSame(1, $days[$dueday]['graded']);

        set_config('calendar_sources', '', 'block_compass');
        $this->assertSame([], strip::build((int) $user->id, $now, $tz)['views']['learning']['days']);
    }

    /**
     * Up next's deadline list holds action-event times only, from the build instant, today or tomorrow.
     *
     * Kept: a to-do in an hour, graded work tomorrow, a class deadline in the teaching view. Left out:
     * a standard event later today (the events list holds it, {@see strip::events()}), a to-do whose
     * time passed before the build, and a to-do in three days.
     *
     * @return void
     */
    public function test_upcoming_holds_only_deadlines_from_the_build_instant(): void {
        [$now, $window] = $this->upcoming_clock();
        $items = [
            $this->upcoming_item('todo', 'learning', $window['today'], $now + HOURSECS, 0),
            $this->upcoming_item('graded', 'learning', $window['tomorrow'], $now + DAYSECS, 0),
            $this->upcoming_item('class', 'teaching', $window['today'], $now + 2 * HOURSECS, 0),
            $this->upcoming_item('event', 'both', $window['today'], $now + 30 * MINSECS, HOURSECS),
            $this->upcoming_item('todo', 'learning', $window['today'], $now - HOURSECS, 0),
            $this->upcoming_item('todo', 'learning', gmdate('Y-m-d', $now + 3 * DAYSECS), $now + 3 * DAYSECS, 0),
        ];

        $upcoming = strip::upcoming($items, $now, $window, false);

        $this->assertSame([$now + HOURSECS, $now + DAYSECS], $upcoming['learning']);
        $this->assertSame([$now + 2 * HOURSECS], $upcoming['teaching']);
    }

    /**
     * The events list: every standard event that starts by the end of tomorrow and is not over at the build.
     *
     * Kept, as [start, end]: one that started yesterday evening and runs into today, one running at the
     * build, a site event running (in both views), one later today, an instant later today (end equal to
     * start), one late tomorrow. Left out: one that ended before the build, one that ends at the build
     * instant, an instant before the build, one the day after tomorrow, and a to-do (only events).
     *
     * @return void
     */
    public function test_events_lists_the_events_not_over_at_the_build_instant(): void {
        [$now, $window] = $this->upcoming_clock();
        $yesterday = gmdate('Y-m-d', $now - DAYSECS);
        $items = [
            $this->upcoming_item('event', 'learning', $window['today'], $now - HOURSECS, 3 * HOURSECS),
            $this->upcoming_item('event', 'learning', $yesterday, $now - 14 * HOURSECS, 16 * HOURSECS),
            $this->upcoming_item('event', 'both', $window['today'], $now - 30 * MINSECS, HOURSECS),
            $this->upcoming_item('event', 'learning', $window['today'], $now + 2 * HOURSECS, HOURSECS),
            $this->upcoming_item('event', 'learning', $window['today'], $now + 4 * HOURSECS, 0),
            $this->upcoming_item('event', 'learning', $window['tomorrow'], $now + DAYSECS + 11 * HOURSECS, 0),
            $this->upcoming_item('event', 'learning', $window['today'], $now - 3 * HOURSECS, HOURSECS),
            $this->upcoming_item('event', 'learning', $window['today'], $now - 2 * HOURSECS, 2 * HOURSECS),
            $this->upcoming_item('event', 'learning', $window['today'], $now - MINSECS, 0),
            $this->upcoming_item('event', 'learning', gmdate('Y-m-d', $now + 2 * DAYSECS), $now + DAYSECS + 13 * HOURSECS, 0),
            $this->upcoming_item('todo', 'learning', $window['today'], $now + HOURSECS, 3 * HOURSECS),
        ];

        $events = strip::events($items, $now, $window, new \DateTimeZone('UTC'));

        $this->assertSame(
            [
                [$now - 14 * HOURSECS, $now + 2 * HOURSECS],
                [$now - HOURSECS, $now + 2 * HOURSECS],
                [$now - 30 * MINSECS, $now + 30 * MINSECS],
                [$now + 2 * HOURSECS, $now + 3 * HOURSECS],
                [$now + 4 * HOURSECS, $now + 4 * HOURSECS],
                [$now + DAYSECS + 11 * HOURSECS, $now + DAYSECS + 11 * HOURSECS],
            ],
            $events['learning']
        );
        $this->assertSame([[$now - 30 * MINSECS, $now + 30 * MINSECS]], $events['teaching'], 'An event of both views is in both.');
    }

    /**
     * The events list is distinct, ordered by start then end, and cut at UPCOMING_LIMIT.
     *
     * Twenty-four events today, latest first, two of them the same pair, and two sharing a start.
     *
     * @return void
     */
    public function test_events_are_distinct_ordered_and_cut_at_the_limit(): void {
        [$now, $window] = $this->upcoming_clock();
        $items = [];
        for ($i = 21; $i >= 0; $i--) {
            $items[] = $this->upcoming_item('event', 'learning', $window['today'], $now + HOURSECS + $i * MINSECS, HOURSECS);
        }
        $items[] = $this->upcoming_item('event', 'learning', $window['today'], $now + HOURSECS, HOURSECS);
        $items[] = $this->upcoming_item('event', 'learning', $window['today'], $now + HOURSECS, MINSECS);

        $expected = [[$now + HOURSECS, $now + HOURSECS + MINSECS]];
        for ($i = 0; $i < strip::UPCOMING_LIMIT - 1; $i++) {
            $expected[] = [$now + HOURSECS + $i * MINSECS, $now + 2 * HOURSECS + $i * MINSECS];
        }
        $this->assertSame($expected, strip::events($items, $now, $window, new \DateTimeZone('UTC'))['learning']);
    }

    /**
     * The gate opens on a deadline inside [now, now + horizon] and nowhere else.
     *
     * @return void
     */
    public function test_the_gate_opens_on_a_deadline_inside_the_horizon(): void {
        $now = 1773144000;
        $h = 6 * HOURSECS;
        $deadline = fn(int $time): array => ['upcoming' => [$time], 'events' => []];

        $this->assertTrue(strip::gate_opens($deadline($now), $now, $h), 'due at now');
        $this->assertTrue(strip::gate_opens($deadline($now + $h), $now, $h), 'due at the horizon');
        $this->assertFalse(strip::gate_opens($deadline($now + $h + 1), $now, $h), 'due past the horizon');
        $this->assertFalse(strip::gate_opens($deadline($now - 1), $now, $h), 'due before now');
        $this->assertFalse(strip::gate_opens(['upcoming' => [], 'events' => []], $now, $h), 'nothing');
        $this->assertFalse(strip::gate_opens($deadline($now), $now, 0), 'the setting off asks nothing');
    }

    /**
     * The gate opens on an event that starts by now + horizon and has not ended at now.
     *
     * @return void
     */
    public function test_the_gate_opens_on_an_event_running_or_starting_inside_the_horizon(): void {
        $now = 1773144000;
        $h = 6 * HOURSECS;
        $event = fn(int $start, int $end): array => ['upcoming' => [], 'events' => [[$start, $end]]];

        $this->assertTrue(strip::gate_opens($event($now - HOURSECS, $now + HOURSECS), $now, $h), 'running');
        $this->assertTrue(strip::gate_opens($event($now + $h, $now + $h + HOURSECS), $now, $h), 'starting at the horizon');
        $this->assertTrue(strip::gate_opens($event($now + HOURSECS, $now + HOURSECS), $now, $h), 'an instant inside');
        $this->assertFalse(strip::gate_opens($event($now + $h + 1, $now + $h + HOURSECS), $now, $h), 'starting past it');
        $this->assertFalse(strip::gate_opens($event($now - HOURSECS, $now), $now, $h), 'ending at now');
        $this->assertFalse(strip::gate_opens($event($now - HOURSECS, $now + HOURSECS), $now, 0), 'the setting off');
    }

    /**
     * The client's timer: the first instant after now at which the gate would open, or null.
     *
     * @return void
     */
    public function test_the_gate_next_opens_at_the_earliest_time_less_the_horizon(): void {
        $now = 1773144000;
        $h = 6 * HOURSECS;
        $view = ['upcoming' => [$now + $h + 600, $now + 2 * $h], 'events' => [[$now + $h + 300, $now + $h + 900]]];

        $this->assertSame($now + 300, strip::gate_next($view, $now, $h));
        $this->assertSame($now + 600, strip::gate_next(['upcoming' => [$now + $h + 600], 'events' => []], $now, $h));
        $this->assertNull(strip::gate_next(['upcoming' => [$now + $h], 'events' => []], $now, $h), 'open now, not later');
        $this->assertNull(strip::gate_next(['upcoming' => [], 'events' => []], $now, $h), 'nothing');
        $this->assertNull(strip::gate_next($view, $now, 0), 'the setting off');
    }

    /**
     * Done items never open the gate; the open item beside them does.
     *
     * @return void
     */
    public function test_upcoming_leaves_out_done_items(): void {
        [$now, $window] = $this->upcoming_clock();
        $items = [
            $this->upcoming_item('done', 'learning', $window['today'], $now + HOURSECS, 0),
            $this->upcoming_item('todo', 'learning', $window['today'], $now + 2 * HOURSECS, 0),
        ];

        $this->assertSame([$now + 2 * HOURSECS], strip::upcoming($items, $now, $window, false)['learning']);
    }

    /**
     * A view's list is distinct, ascending and cut at UPCOMING_LIMIT, the earliest times kept.
     *
     * Twenty-five to-do items today, given latest first, two of them at the same instant.
     *
     * @return void
     */
    public function test_upcoming_is_distinct_ascending_and_cut_at_its_limit(): void {
        [$now, $window] = $this->upcoming_clock();
        $items = [];
        for ($i = 24; $i >= 0; $i--) {
            $items[] = $this->upcoming_item('todo', 'learning', $window['today'], $now + HOURSECS + $i * MINSECS, 0);
        }
        $items[] = $this->upcoming_item('todo', 'learning', $window['today'], $now + HOURSECS, 0);

        $expected = [];
        for ($i = 0; $i < strip::UPCOMING_LIMIT; $i++) {
            $expected[] = $now + HOURSECS + $i * MINSECS;
        }
        $this->assertSame(20, strip::UPCOMING_LIMIT);
        $this->assertSame($expected, strip::upcoming($items, $now, $window, false)['learning']);
    }

    /**
     * A fixed build instant, a day's noon in UTC, and its window: upcoming() reads no clock.
     *
     * @return array [now, window].
     */
    private function upcoming_clock(): array {
        $now = (new \DateTimeImmutable('2026-03-10 12:00:00', new \DateTimeZone('UTC')))->getTimestamp();

        return [$now, strip::window($now, new \DateTimeZone('UTC'))];
    }

    /**
     * An item as collect() returns it, with only what upcoming() reads.
     *
     * @param string $kind Its kind.
     * @param string $view learning, teaching or both.
     * @param string $day Its local day, Y-m-d.
     * @param int $time Its row's sorttime.
     * @param int $duration Its row's timeduration.
     * @return array
     */
    private function upcoming_item(string $kind, string $view, string $day, int $time, int $duration): array {
        return [
            'view' => $view,
            'kind' => $kind,
            'day' => $day,
            'row' => (object) ['sorttime' => $time, 'timeduration' => $duration],
        ];
    }

    /**
     * Budget: a cache hit costs no read; a rebuild costs at most E2's measured ceiling.
     *
     * Protocol (classes/local/budget.php, tests/external/get_attention_test.php's budget tests):
     * build once so core is warm; reset the per-request state a second call in one process would
     * inherit (simulate_new_request(), the calendar container's statics, the modinfo instance
     * cache); purge the user layers the case says, keep the shared ones warm; measure the second
     * call. Warm: inventory warm, strip entry purged. Cold: every user layer purged. Hit: nothing
     * purged. The ceiling of a rebuild is E2's 60 reads for eight courses
     * (docs/perf/2026-10-13-bench-calendar-e2.md), pending the re-measure after the limit-0 change,
     * plus one where block_feedback_tracker is installed (its calendar's statement, ADR-014
     * amendment 10); the warm rebuild proves the hit's zero is a cache hit and not an empty strip.
     *
     * @return void
     */
    public function test_the_strip_stays_within_its_budget_and_a_hit_costs_nothing(): void {
        global $USER;

        [$user] = $this->budget_fixture();
        $this->setUser($user);
        $tz = \core_date::get_user_timezone_object();
        $now = time();
        $userid = (int) $USER->id;
        $signin = (int) $USER->currentlogin;
        strip::get($userid, $now, $signin, $tz);
        $ceiling = days_off::tracked() ? 61 : 60;

        foreach (['inventory', 'details', 'calendarstrip'] as $area) {
            cache::make('block_compass', $area)->purge();
        }
        $this->new_request();
        $meter = budget::start();
        $cold = strip::get($userid, $now, $signin, $tz);
        $coldreads = $meter->reads();
        $this->assertLessThanOrEqual($ceiling, $coldreads, "The cold strip cost {$coldreads} reads; the ceiling is {$ceiling}.");

        cache::make('block_compass', 'calendarstrip')->purge();
        $this->new_request();
        $meter = budget::start();
        $warm = strip::get($userid, $now, $signin, $tz);
        $warmreads = $meter->reads();
        $this->assertGreaterThan(0, $warmreads, 'The warm rebuild must read: the control for the hit.');
        $this->assertLessThanOrEqual($ceiling, $warmreads, "The warm strip cost {$warmreads} reads; the ceiling is {$ceiling}.");

        $this->new_request();
        $meter = budget::start();
        $hit = strip::get($userid, $now, $signin, $tz);
        $this->assertSame(0, $meter->reads(), 'A cache hit must cost no read.');

        $this->assertSame($cold, $warm);
        $this->assertSame($warm, $hit);
        $this->assertNotSame([], $hit['views']['learning']['days']);
    }

    /**
     * A learner in three courses with a graded deadline, a to-do and an event in each, and one
     * activity restricted from the learner, so the budget includes decision 6's modinfo check.
     *
     * Everything is created as the administrator: mod_forum writes its calendar events with the
     * capability check on, which refuses a session with no user. The caller switches to the learner.
     *
     * @return array The user and the courses.
     */
    private function budget_fixture(): array {
        $this->setAdminUser();
        set_config('enableavailability', 1);
        $gen = $this->getDataGenerator();
        $now = time();
        $user = $gen->create_user();
        $courses = [];
        for ($i = 0; $i < 3; $i++) {
            $course = $gen->create_course();
            $courses[] = $course;
            $gen->enrol_user($user->id, $course->id, 'student');
            $gen->create_module('assign', ['course' => $course->id, 'duedate' => $now + ($i + 2) * DAYSECS]);
            $gen->create_module('forum', ['course' => $course->id, 'duedate' => $now + ($i + 3) * DAYSECS]);
            $this->event('course', (int) $course->id, 0, 0, $now + ($i + 4) * DAYSECS);
        }
        $restricted = json_encode(\core_availability\tree::get_root_json(
            [\availability_date\condition::get_json('>=', $now + 365 * DAYSECS)]
        ));
        $gen->create_module('assign', [
            'course' => $courses[0]->id,
            'duedate' => $now + 5 * DAYSECS,
            'availability' => $restricted,
        ]);

        return [$user, $courses];
    }

    /**
     * What a fresh HTTP request starts without, on top of the generator's reset.
     *
     * @return void
     */
    private function new_request(): void {
        $this->getDataGenerator()->get_plugin_generator('block_compass')->simulate_new_request();
        container::reset_caches();
        \core_course\modinfo::clear_instance_cache();
    }

    /**
     * A submitted submission, latest attempt, written as mod_assign stores it.
     *
     * @param int $assignid The assignment instance.
     * @param int $userid The student.
     * @param int $time Its modification time.
     * @return void
     */
    private function submission(int $assignid, int $userid, int $time): void {
        global $DB;

        $DB->insert_record('assign_submission', (object) [
            'assignment' => $assignid,
            'userid' => $userid,
            'timecreated' => $time,
            'timemodified' => $time,
            'status' => ASSIGN_SUBMISSION_STATUS_SUBMITTED,
            'groupid' => 0,
            'attemptnumber' => 0,
            'latest' => 1,
        ]);
    }

    /**
     * A standard event created the way core's tests create one.
     *
     * @param string $eventtype course, group, site, user or category.
     * @param int $courseid The course, 0 for a personal or a category event.
     * @param int $groupid The group, 0 for none.
     * @param int $userid The owner of a personal event, 0 for the current user.
     * @param int $timestart When.
     * @param int $duration Seconds it lasts, 0 for an instant.
     * @param int $categoryid The category of a category event, 0 for none.
     * @return void
     */
    private function event(
        string $eventtype,
        int $courseid,
        int $groupid,
        int $userid,
        int $timestart,
        int $duration = 0,
        int $categoryid = 0
    ): void {
        global $USER;

        \calendar_event::create((object) [
            'name' => 'Strip ' . $eventtype . ' event',
            'description' => '',
            'format' => FORMAT_HTML,
            'eventtype' => $eventtype,
            'courseid' => $courseid,
            'groupid' => $groupid,
            'categoryid' => $categoryid,
            'userid' => $userid ?: $USER->id,
            'modulename' => '',
            'instance' => 0,
            'type' => CALENDAR_EVENT_TYPE_STANDARD,
            'timestart' => $timestart,
            'timeduration' => $duration,
            'timesort' => $timestart,
        ], false);
    }

    /**
     * A standard event saved the way Moodle's "New event" dialogue saves one: its form, through its service.
     *
     * The current user saves it, so the form reads the date in that user's timezone.
     *
     * @param string $eventtype course, group, site, user or category.
     * @param array $fields The form's own fields for that type: courseid, groupcourseid and groupid, or categoryid.
     * @param int $timestart When, on a whole minute.
     * @param int $duration Seconds it lasts, 0 for an instant.
     * @return int The event's id.
     */
    private function dialogue_event(string $eventtype, array $fields, int $timestart, int $duration = 0): int {
        global $USER;

        $date = function (int $time): array {
            $parts = usergetdate($time);
            return [
                'day' => $parts['mday'],
                'month' => $parts['mon'],
                'year' => $parts['year'],
                'hour' => $parts['hours'],
                'minute' => $parts['minutes'],
            ];
        };
        $formdata = \core_calendar\local\event\forms\create::mock_generate_submit_keys($fields + [
            'id' => 0,
            'userid' => $USER->id,
            'modulename' => '',
            'instance' => 0,
            'visible' => 1,
            'name' => 'Dialogue ' . $eventtype . ' event',
            'timestart' => $date($timestart),
            'eventtype' => $eventtype,
            'description' => ['text' => '', 'format' => FORMAT_HTML, 'itemid' => 0],
            'location' => '',
            'duration' => $duration ? 1 : 0,
            'timedurationuntil' => $date($timestart + $duration),
        ]);
        $data = $this->calendar_service('core_calendar_submit_create_update_form', ['formdata' => http_build_query($formdata)]);
        $this->assertArrayHasKey('event', $data, 'The form refused the event: ' . json_encode($data));

        return (int) $data['event']['id'];
    }

    /**
     * One of core's calendar services, called as the browser calls it.
     *
     * @param string $name The function.
     * @param array $args Its arguments.
     * @return array Its data.
     */
    private function calendar_service(string $name, array $args): array {
        $_POST['sesskey'] = sesskey();
        try {
            $response = external_api::call_external_function($name, $args, true);
        } finally {
            unset($_POST['sesskey']);
        }
        $this->assertFalse($response['error'], json_encode($response['exception'] ?? null));

        return $response['data'];
    }

    /**
     * A learner in two courses, each opened once long ago, as the current user.
     *
     * @return array [user id, the two courses, the user's timezone].
     */
    private function revalidation_fixture(): array {
        $gen = $this->getDataGenerator();
        $learner = $gen->create_user();
        $courses = [$gen->create_course(), $gen->create_course()];
        foreach ($courses as $at => $course) {
            $gen->enrol_user($learner->id, $course->id, 'student');
            $this->visit((int) $learner->id, (int) $course->id, 1700000000 + $at * DAYSECS);
        }
        $this->setUser($learner);

        return [(int) $learner->id, $courses, \core_date::get_user_timezone_object()];
    }

    /**
     * A course visit as core records it: the user's last access to the course, one row per course.
     *
     * @param int $userid The user.
     * @param int $courseid The course.
     * @param int $time When.
     * @return void
     */
    private function visit(int $userid, int $courseid, int $time): void {
        global $DB;

        $row = $DB->get_record('user_lastaccess', ['userid' => $userid, 'courseid' => $courseid]);
        if ($row) {
            $DB->set_field('user_lastaccess', 'timeaccess', $time, ['id' => $row->id]);
        } else {
            $DB->insert_record('user_lastaccess', (object) ['userid' => $userid, 'courseid' => $courseid, 'timeaccess' => $time]);
        }
    }
}
