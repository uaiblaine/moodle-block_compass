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
 * A day's items for the calendar strip, in both views.
 *
 * @package    block_compass
 * @category   test
 * @copyright  2026 Anderson Blaine
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace block_compass\local\calendar;

use advanced_testcase;
use block_compass\local\budget;
use core_cache\cache;
use core_calendar\local\event\container;
use PHPUnit\Framework\Attributes\CoversClass;

/**
 * What a day returns (ADR-014 decisions 7, 8 and 11), and what it costs.
 *
 * @package    block_compass
 * @category   test
 * @copyright  2026 Anderson Blaine
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[CoversClass(day::class)]
final class day_test extends advanced_testcase {
    /**
     * Load the core libraries the fixtures call.
     *
     * @return void
     */
    public static function setUpBeforeClass(): void {
        global $CFG;

        parent::setUpBeforeClass();
        require_once($CFG->dirroot . '/calendar/lib.php');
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
     * The teaching day: grading work with a Grade action (this plugin's verb, core's grader URL) and the
     * count waiting, the class's deadline with a View action, and no learner item.
     *
     * The same day of the learning view, the control, holds the user's own deadline in the course
     * where they are graded, and neither teaching item.
     *
     * @return void
     */
    public function test_a_teaching_day_carries_grading_work_and_class_deadlines(): void {
        global $PAGE;

        $gen = $this->getDataGenerator();
        $now = time();
        $teacher = $gen->create_user();
        $teach = $gen->create_course();
        $learn = $gen->create_course();
        $gen->enrol_user($teacher->id, $teach->id, 'editingteacher');
        $gen->enrol_user($teacher->id, $learn->id, 'student');
        $at = $this->noon_in_three_days();
        $grading = $gen->create_module('assign', ['course' => $teach->id, 'gradingduedate' => $at]);
        $class = $gen->create_module('assign', ['course' => $teach->id, 'duedate' => $at + HOURSECS]);
        // A submission plugin enabled, or core's action is not actionable and the learner's day drops it.
        $own = $gen->create_module('assign', [
            'course' => $learn->id,
            'duedate' => $at + 2 * HOURSECS,
            'assignsubmission_onlinetext_enabled' => 1,
        ]);
        foreach ([1, 2] as $i) {
            $student = $gen->create_user();
            $gen->enrol_user($student->id, $teach->id, 'student');
            $this->submission((int) $grading->id, (int) $student->id, $now - $i * HOURSECS);
        }

        $this->setUser($teacher);
        $PAGE->set_context(\core\context\system::instance());
        $output = $PAGE->get_renderer('core');
        $tz = \core_date::get_user_timezone_object();
        $date = strip::local_day($at, $tz);
        $signin = 1700000000;

        $teaching = day::get((int) $teacher->id, $date, 'teaching', $now, $signin, $tz, $output);
        $this->assertSame($date, $teaching['date']);
        $this->assertFalse($teaching['truncated']);
        $bykind = [];
        foreach ($teaching['items'] as $item) {
            $this->assertSame(day::ALLOWLIST, array_keys($item));
            $bykind[$item['kind']] = $item;
        }
        $this->assertEqualsCanonicalizing(['grade', 'class'], array_keys($bykind));
        $this->assertSame(get_string('cal_act_grade', 'block_compass'), $bykind['grade']['action']['name']);
        $this->assertSame(2, $bykind['grade']['action']['itemcount']);
        $this->assertStringContainsString('action=grader', $bykind['grade']['action']['url']);
        $this->assertSame((int) $teach->id, $bykind['grade']['courseid']);
        $this->assertSame(get_string('view'), $bykind['class']['action']['name']);
        $this->assertStringContainsString('id=' . $class->cmid, $bykind['class']['action']['url']);
        $this->assertNotSame('', $bykind['class']['name']);

        $learning = day::get((int) $teacher->id, $date, 'learning', $now, $signin, $tz, $output);
        $this->assertCount(1, $learning['items']);
        $this->assertSame((int) $learn->id, $learning['items'][0]['courseid']);
        $this->assertSame('graded', $learning['items'][0]['kind']);
        $this->assertSame($this->event_id((int) $own->cmid, 'due'), $learning['items'][0]['id']);
    }

    /**
     * An event without an activity is named in its own context on the teaching day, as core names it.
     *
     * The multilang filter is on at one category and at the site course only, with filters applied to
     * every string: the category's event and the site event show one language's name, as core's event
     * exporter shows them on the learning side ({@see \calendar_event::calculate_context()}). The
     * teacher's personal event carrying the same name is the control: the filter is not on in its
     * context, so both spans' text stays, which is also what the other two showed while they were
     * formatted in the system context.
     *
     * @return void
     */
    public function test_a_teaching_day_names_an_event_without_an_activity_in_its_own_context(): void {
        global $PAGE;

        $gen = $this->getDataGenerator();
        $now = time();
        $category = $gen->create_category();
        $teach = $gen->create_course(['category' => $category->id]);
        $teacher = $gen->create_user();
        $gen->enrol_user($teacher->id, $teach->id, 'editingteacher');
        set_config('calendar_sources', 'deadlines,course,group,site,user,category', 'block_compass');
        set_config('filterall', 1);
        filter_set_global_state('multilang', TEXTFILTER_OFF);
        filter_set_applies_to_strings('multilang', true);
        filter_set_local_state('multilang', \core\context\coursecat::instance($category->id)->id, TEXTFILTER_ON);
        filter_set_local_state('multilang', \core\context\course::instance(SITEID)->id, TEXTFILTER_ON);
        $name = '<span lang="en" class="multilang">Kick-off</span><span lang="pt_br" class="multilang">Abertura</span>';
        $at = $this->noon_in_three_days();
        $this->setAdminUser();
        $owners = [
            'category' => ['categoryid' => $category->id, 'userid' => get_admin()->id],
            'site' => ['courseid' => SITEID, 'userid' => get_admin()->id],
            'user' => ['userid' => $teacher->id],
        ];
        $offset = 0;
        foreach ($owners as $type => $owner) {
            \calendar_event::create((object) ($owner + [
                'name' => $name,
                'eventtype' => $type,
                'timestart' => $at + HOURSECS * $offset++,
                'timeduration' => 0,
            ]), false);
        }

        $this->setUser($teacher);
        $PAGE->set_context(\core\context\system::instance());
        $tz = \core_date::get_user_timezone_object();
        $output = $PAGE->get_renderer('core');
        $date = strip::local_day($at, $tz);
        $teaching = day::get((int) $teacher->id, $date, 'teaching', $now, 1700000000, $tz, $output);

        $names = array_column($teaching['items'], 'name');
        sort($names);
        $this->assertSame(['Kick-off', 'Kick-off', 'Kick-offAbertura'], $names);
    }

    /**
     * The teaching day does not name a class deadline of an activity the user may not view.
     *
     * mod/assign:view prohibited for the teacher in one activity's context; the sibling due the
     * same day is the control and keeps its name. Before the prohibition both are shown.
     *
     * @return void
     */
    public function test_a_teaching_day_does_not_name_an_activity_the_user_cannot_view(): void {
        global $DB, $PAGE;

        $gen = $this->getDataGenerator();
        $now = time();
        $teacher = $gen->create_user();
        $course = $gen->create_course();
        $gen->enrol_user($teacher->id, $course->id, 'editingteacher');
        $at = $this->noon_in_three_days();
        $gen->create_module('assign', ['course' => $course->id, 'name' => 'Openwork', 'duedate' => $at]);
        $blocked = $gen->create_module('assign', ['course' => $course->id, 'name' => 'Sealedwork', 'duedate' => $at + HOURSECS]);

        $this->setUser($teacher);
        $PAGE->set_context(\core\context\system::instance());
        $output = $PAGE->get_renderer('core');
        $tz = \core_date::get_user_timezone_object();
        $date = strip::local_day($at, $tz);

        $before = day::get((int) $teacher->id, $date, 'teaching', $now, 1700000000, $tz, $output);
        $this->assertCount(2, $before['items'], 'With the capability both show: the control.');

        $roleid = (int) $DB->get_field('role', 'id', ['shortname' => 'editingteacher'], MUST_EXIST);
        assign_capability('mod/assign:view', CAP_PROHIBIT, $roleid, \core\context\module::instance((int) $blocked->cmid)->id);
        accesslib_clear_all_caches_for_unit_testing();
        cache::make('block_compass', 'calendarstrip')->purge();
        $this->setUser($teacher);

        $after = day::get((int) $teacher->id, $date, 'teaching', $now, 1700000000, $tz, $output);
        $this->assertCount(1, $after['items']);
        $this->assertStringContainsString('Openwork', $after['items'][0]['name']);
        $this->assertStringNotContainsString('Sealedwork', json_encode($after['items']));
    }

    /**
     * A learning day shows at most LIMIT items and says when it held more.
     *
     * Fifty events are the control: exactly the limit, nothing cut.
     *
     * @return void
     */
    public function test_a_learning_day_is_capped_with_a_flag(): void {
        global $PAGE;

        $gen = $this->getDataGenerator();
        $now = time();
        $user = $gen->create_user();
        $course = $gen->create_course();
        $gen->enrol_user($user->id, $course->id, 'student');
        $this->setUser($user);
        $tz = \core_date::get_user_timezone_object();
        $date = strip::local_day($now + 4 * DAYSECS, $tz);
        $start = (new \DateTimeImmutable($date . ' 08:00:00', $tz))->getTimestamp();
        $ids = [];
        for ($i = 0; $i < day::LIMIT + 1; $i++) {
            $ids[] = $this->course_event((int) $course->id, $start + $i * 60);
        }
        $PAGE->set_context(\core\context\system::instance());
        $output = $PAGE->get_renderer('core');
        [$from, $to] = day::bounds($date, $tz);

        $day = day::learning((int) $user->id, $from, $to, [(int) $course->id], [], [], ['course'], $now, $tz, $output);
        $this->assertCount(day::LIMIT, $day['items']);
        $this->assertTrue($day['truncated']);

        \calendar_event::load(array_pop($ids))->delete();
        $day = day::learning((int) $user->id, $from, $to, [(int) $course->id], [], [], ['course'], $now, $tz, $output);
        $this->assertCount(day::LIMIT, $day['items']);
        $this->assertFalse($day['truncated']);
    }

    /**
     * A teaching day shows at most LIMIT items and says when it held more.
     *
     * The seam is day::get(): LIMIT plus one class events of a teaching course, standard events
     * because they cost a row each where an assignment costs a module. Exactly LIMIT is the
     * control: nothing cut, no flag.
     *
     * @return void
     */
    public function test_a_teaching_day_is_capped_with_a_flag(): void {
        global $PAGE;

        $gen = $this->getDataGenerator();
        $now = time();
        $teacher = $gen->create_user();
        $course = $gen->create_course();
        $gen->enrol_user($teacher->id, $course->id, 'editingteacher');
        $this->setUser($teacher);
        $tz = \core_date::get_user_timezone_object();
        $date = strip::local_day($now + 4 * DAYSECS, $tz);
        $start = (new \DateTimeImmutable($date . ' 08:00:00', $tz))->getTimestamp();
        $ids = [];
        for ($i = 0; $i < day::LIMIT + 1; $i++) {
            $ids[] = $this->course_event((int) $course->id, $start + $i * 60);
        }
        $PAGE->set_context(\core\context\system::instance());
        $output = $PAGE->get_renderer('core');
        $signin = 1700000000;

        $day = day::get((int) $teacher->id, $date, 'teaching', $now, $signin, $tz, $output);
        $this->assertCount(day::LIMIT, $day['items']);
        $this->assertTrue($day['truncated']);

        \calendar_event::load(array_pop($ids))->delete();
        cache::make('block_compass', 'calendarstrip')->purge();
        $day = day::get((int) $teacher->id, $date, 'teaching', $now, $signin, $tz, $output);
        $this->assertCount(day::LIMIT, $day['items']);
        $this->assertFalse($day['truncated']);
    }

    /**
     * A date outside the window, a malformed date and an unknown view are refused before any work.
     *
     * The last call, a day of the window, is the control.
     *
     * @return void
     */
    public function test_only_a_day_of_the_window_and_a_known_view_are_answered(): void {
        global $PAGE;

        $user = $this->getDataGenerator()->create_user();
        $this->setUser($user);
        $PAGE->set_context(\core\context\system::instance());
        $output = $PAGE->get_renderer('core');
        $tz = \core_date::get_user_timezone_object();
        $now = time();
        $window = strip::window($now, $tz);
        $before = (new \DateTimeImmutable($window['firstday'], $tz))->modify('-1 day')->format('Y-m-d');
        $after = (new \DateTimeImmutable($window['lastday'], $tz))->modify('+1 day')->format('Y-m-d');

        $refused = [
            [$before, 'learning'],
            [$after, 'learning'],
            ['2026-02-30', 'learning'],
            ['today', 'learning'],
            [$window['today'], 'other'],
        ];
        foreach ($refused as [$date, $view]) {
            $this->assertNull(day::get((int) $user->id, $date, $view, $now, 1, $tz, $output), "{$date} {$view}");
        }
        $this->assertSame([], day::get((int) $user->id, $window['lastday'], 'learning', $now, 1, $tz, $output)['items']);
    }

    /**
     * A deadline that passed earlier today is late on the day's card, as the strip counts it.
     *
     * The boundary is the current instant on both sides (ADR-014 decision 5), not midnight. Now is three in
     * the afternoon of today, so the deadline of one o'clock and the control of five are of one local day.
     * The control stays due soon in both; the late item carries its cut-off date.
     *
     * @return void
     */
    public function test_a_deadline_passed_earlier_today_is_late_on_the_card_and_the_strip(): void {
        global $PAGE;

        $gen = $this->getDataGenerator();
        $learner = $gen->create_user();
        $course = $gen->create_course();
        $gen->enrol_user($learner->id, $course->id, 'student');
        $this->setUser($learner);
        $tz = \core_date::get_user_timezone_object();
        $now = (new \DateTimeImmutable('@' . time()))->setTimezone($tz)->setTime(15, 0)->getTimestamp();
        $cutoff = $now + 5 * DAYSECS;
        $assign = fn(int $due): \stdClass => $gen->create_module('assign', [
            'course' => $course->id,
            'duedate' => $due,
            'cutoffdate' => $cutoff,
            'assignsubmission_onlinetext_enabled' => 1,
        ]);
        $late = $assign($now - 2 * HOURSECS);
        $soon = $assign($now + 2 * HOURSECS);
        $PAGE->set_context(\core\context\system::instance());
        $output = $PAGE->get_renderer('core');
        $date = strip::local_day($now, $tz);
        $userid = (int) $learner->id;

        $strip = strip::get($userid, $now, 1700000000, $tz);
        $counted = $strip['views']['learning']['days'][$date];
        $this->assertSame([1, 1], [$counted['late'], $counted['gradedsoon']], 'The strip counts one late and one due soon.');

        $day = day::get($userid, $date, 'learning', $now, 1700000000, $tz, $output);
        $items = array_column($day['items'], null, 'id');
        $lateitem = $items[$this->event_id((int) $late->cmid, 'due')];
        $soonitem = $items[$this->event_id((int) $soon->cmid, 'due')];
        $this->assertSame(['late', false, $cutoff], [$lateitem['kind'], $lateitem['gradedsoon'], $lateitem['lateuntil']]);
        $this->assertSame(['gradedsoon', true, 0], [$soonitem['kind'], $soonitem['gradedsoon'], $soonitem['lateuntil']]);
    }

    /**
     * A deadline that passes while the day and the strip are cached is late on both, or gone where it closed.
     *
     * Two instants, a quarter of an hour apart, the deadlines between them and nothing rebuilt: the entry's build
     * instant is asserted unchanged, and serving costs what a hit costs. An assignment still open past its due
     * date becomes late, with its cut-off date. One whose cut-off is its due date, and a quiz that closed, leave
     * the day, as core decides it at a build ({@see strip::still_open()}). The controls: all four are due soon at
     * the first instant, and the one due later stays so. The instants lie three days ahead, so that core's
     * callbacks, which read the real clock, find every activity open at the build.
     *
     * @return void
     */
    public function test_a_deadline_that_passes_while_cached_is_late_where_it_is_still_open(): void {
        global $PAGE;

        $gen = $this->getDataGenerator();
        $learner = $gen->create_user();
        $course = $gen->create_course();
        $gen->enrol_user($learner->id, $course->id, 'student');
        $before = $this->noon_in_three_days();
        $after = $before + 15 * MINSECS;
        $passed = $before + 10 * MINSECS;
        $cutoff = $before + 5 * DAYSECS;
        $assign = fn(int $due, int $cut): int => $this->event_id((int) $gen->create_module('assign', [
            'course' => $course->id,
            'duedate' => $due,
            'cutoffdate' => $cut,
            'assignsubmission_onlinetext_enabled' => 1,
        ])->cmid, 'due');
        $open = $assign($passed, $cutoff);
        $shut = $assign($passed, $passed);
        $quiz = $gen->create_module('quiz', ['course' => $course->id, 'timeclose' => $passed]);
        $quiz = $this->event_id((int) $quiz->cmid, 'close');
        $later = $assign($before + 2 * HOURSECS, 0);
        $this->setUser($learner);
        $PAGE->set_context(\core\context\system::instance());
        $output = $PAGE->get_renderer('core');
        $tz = \core_date::get_user_timezone_object();
        $userid = (int) $learner->id;
        $signin = 1700000000;
        $date = strip::local_day($before, $tz);
        $counts = fn(array $day): array => [$day['gradedsoon'], $day['late'], $day['countstep'], $day['weight']];
        $periods = fn(int $now): array => array_column(
            strip::counts($userid, $now, $signin, $tz)['views']['learning']['periods'],
            'count',
            'key'
        );

        // The closed strip's counts first, then the open strip, which completes the same entry, then the day.
        $this->assertSame(4, $periods($before)['today']);
        $this->assertSame(2, $periods($after)['today'], 'A counted-only entry: the late one and the later one.');
        $this->assertSame([4, 0, 4, 18.0], $counts(strip::get($userid, $before, $signin, $tz)['views']['learning']['days'][$date]));
        $first = day::get($userid, $date, 'learning', $before, $signin, $tz, $output);
        $this->assertEqualsCanonicalizing([$open, $shut, $quiz, $later], array_column($first['items'], 'id'));
        $this->assertSame(['gradedsoon'], array_values(array_unique(array_column($first['items'], 'kind'))));

        $meter = budget::start();
        $served = strip::get($userid, $after, $signin, $tz);
        $this->assertSame(0, $meter->reads(), 'The strip is served, not counted again.');
        $this->assertSame([1, 1, 2, 5.5], $counts($served['views']['learning']['days'][$date]));
        $this->assertSame(2, $periods($after)['today']);

        $meter = budget::start();
        $day = day::get($userid, $date, 'learning', $after, $signin, $tz, $output);
        $this->assertSame(2, $meter->reads(), 'The stored day is served, not built again.');
        $this->assertSame($before, cache::make('block_compass', 'calendarstrip')->get($userid)['built']);
        $items = array_column($day['items'], null, 'id');
        $this->assertEqualsCanonicalizing([$open, $later], array_keys($items));
        $this->assertSame(
            ['late', false, $cutoff],
            [$items[$open]['kind'], $items[$open]['gradedsoon'], $items[$open]['lateuntil']]
        );
        $this->assertSame(
            ['gradedsoon', true, 0],
            [$items[$later]['kind'], $items[$later]['gradedsoon'], $items[$later]['lateuntil']]
        );
        foreach ($day['items'] as $item) {
            $this->assertSame(day::ALLOWLIST, array_keys($item));
        }
        $this->assertSame(['date', 'view', 'items', 'truncated'], array_keys($day), 'No internal member leaves.');
        $this->assertSame(['date', 'view', 'items', 'truncated'], array_keys($first), 'Nor from a fresh day.');

        // The entry keeps what was built: the first instant is answered as before.
        $this->assertSame([4, 0, 4, 18.0], $counts(strip::get($userid, $before, $signin, $tz)['views']['learning']['days'][$date]));
    }

    /**
     * Whether an assignment that falls due while cached still takes work is decided by the cut-off date that holds
     * for the viewer, which is the date a late item shows.
     *
     * Core takes the user's own override, else that of the user's groups with the lowest sort order, as a whole: a
     * date unset there is the assignment's own (assign::override_exists()). An extension moves a cut-off date it is
     * later than, and never makes one (assign::submissions_open()). Every assignment here is due between the two
     * instants, and nothing is built in between; the first two, with no override, are the controls. Core's own answer
     * is asked for each at the second instant, and a day and a strip built then must say what the served ones do.
     *
     * @return void
     */
    public function test_a_deadline_that_passes_while_cached_is_judged_by_the_viewers_own_cut_off_date(): void {
        global $PAGE;

        $gen = $this->getDataGenerator();
        $assigngen = $gen->get_plugin_generator('mod_assign');
        [$learner, $mate] = [$gen->create_user(), $gen->create_user()];
        $course = $gen->create_course();
        $gen->enrol_user($learner->id, $course->id, 'student');
        $gen->enrol_user($mate->id, $course->id, 'student');
        // The mate's group is made first, so the learner's have the higher ids.
        [$others, $first, $second] = array_map(fn() => (int) $gen->create_group(['courseid' => $course->id])->id, [1, 2, 3]);
        $gen->create_group_member(['groupid' => $others, 'userid' => $mate->id]);
        $gen->create_group_member(['groupid' => $first, 'userid' => $learner->id]);
        $gen->create_group_member(['groupid' => $second, 'userid' => $learner->id]);

        $before = $this->noon_in_three_days();
        $after = $before + 15 * MINSECS;
        $passed = $before + 10 * MINSECS;
        $later = $before + 2 * DAYSECS;
        $latest = $before + 4 * DAYSECS;
        $user = fn(?int $cutoff): array => ['userid' => $learner->id, 'cutoffdate' => $cutoff];
        $group = fn(int $id, int $order, ?int $cutoff): array => ['groupid' => $id, 'sortorder' => $order, 'cutoffdate' => $cutoff];
        // The assignment's own date, its overrides in the order they are stored, the extensions by user, and the date a
        // late item shows (0 for none), or null when no more work is taken.
        $cases = [
            'closed' => [$passed, [], [], null],
            'open' => [$later, [], [], $later],
            'closed for the user' => [$later, [$user($passed)], [], null],
            'open for the user' => [$passed, [$user($later)], [], $later],
            'never closed for the user' => [$passed, [$user(0)], [], 0],
            'open for a group' => [$passed, [$group($first, 1, $later)], [], $later],
            'open for the first group' => [$passed, [$group($first, 2, $passed), $group($second, 1, $later)], [], $later],
            'closed for the first group' => [$later, [$group($first, 2, $later), $group($second, 1, $passed)], [], null],
            'the user before the group' => [$passed, [$group($first, 1, $later), $user($passed)], [], null],
            'unset for the user' => [$passed, [$group($first, 1, $later), $user(null)], [], null],
            'extended' => [$passed, [], [$learner->id => $later], $later],
            'extended past the override' => [$passed, [$user($later)], [$learner->id => $latest], $latest],
            'extended before the cut-off date' => [$latest, [], [$learner->id => $later], $latest],
            'extended with no cut-off date' => [0, [], [$learner->id => $later], 0],
            'open for others' => [
                $passed,
                [$group($others, 1, $later), ['userid' => $mate->id, 'cutoffdate' => $later]],
                [$mate->id => $later],
                null,
            ],
        ];

        $this->setAdminUser();
        $clock = $this->mock_clock_with_frozen($before);
        $assigns = [];
        $names = [];
        foreach ($cases as $name => [$own, $overrides, $extensions]) {
            $module = $gen->create_module('assign', [
                'course' => $course->id,
                'duedate' => $passed,
                'cutoffdate' => $own,
                'assignsubmission_onlinetext_enabled' => 1,
            ]);
            foreach ($overrides as $override) {
                $assigngen->create_override(['assignid' => $module->id] + $override);
            }
            $assigns[$name] = new \assign(\core\context\module::instance($module->cmid), null, null);
            foreach ($extensions as $userid => $date) {
                $this->assertTrue($assigns[$name]->save_user_extension($userid, $date), $name);
            }
            $names[$this->event_id((int) $module->cmid, 'due')] = $name;
        }

        $this->setUser($learner);
        $PAGE->set_context(\core\context\system::instance());
        $output = $PAGE->get_renderer('core');
        $tz = \core_date::get_user_timezone_object();
        $userid = (int) $learner->id;
        $date = strip::local_day($before, $tz);
        // Case name => what the day says of it: due, or the date up to which it is late.
        $day = function (int $now) use ($userid, $date, $tz, $output, $names): array {
            $said = [];
            foreach (day::get($userid, $date, 'learning', $now, 1700000000, $tz, $output)['items'] as $item) {
                $said[$names[$item['id']]] = $item['kind'] === 'late' ? $item['lateuntil'] : $item['kind'];
            }
            ksort($said);

            return $said;
        };
        $strip = function (int $now) use ($userid, $date, $tz): array {
            $counted = strip::get($userid, $now, 1700000000, $tz)['views']['learning']['days'][$date];

            return [$counted['gradedsoon'], $counted['late']];
        };
        $open = array_filter(array_map(fn(array $case): ?int => $case[3], $cases), fn(?int $until): bool => $until !== null);
        ksort($open);

        $this->assertSame([count($cases), 0], $strip($before));
        $this->assertSame(['gradedsoon'], array_values(array_unique($day($before))));
        $this->assertCount(count($cases), $day($before));

        $clock->set_to($after);
        $core = array_filter($assigns, fn(\assign $assign): bool => $assign->submissions_open($userid));
        ksort($core);
        $this->assertSame(array_keys($core), array_keys($open), 'The table says what core does.');
        $this->assertSame($open, $day($after), 'The stored day.');
        $this->assertSame([0, count($open)], $strip($after), 'The stored strip.');
        $this->assertSame($before, cache::make('block_compass', 'calendarstrip')->get($userid)['built'], 'Nothing was built.');

        cache::make('block_compass', 'calendarstrip')->purge();
        $this->assertSame($open, $day($after), 'A day built now.');
        $this->assertSame([0, count($open)], $strip($after), 'A strip built now.');
    }

    /**
     * A site that uninstalled the assignment module keeps its strip and its days.
     *
     * Core's uninstall drops the module's tables, its version and its events (uninstall_plugin()), so the test takes
     * the tables away under other names, every one of them, and puts them back. What is served is what was served
     * with the module there: a quiz due that day.
     *
     * @return void
     */
    public function test_a_site_without_the_assignment_module_has_its_strip_and_its_days(): void {
        global $DB, $PAGE;

        $gen = $this->getDataGenerator();
        $learner = $gen->create_user();
        $course = $gen->create_course();
        $gen->enrol_user($learner->id, $course->id, 'student');
        $at = $this->noon_in_three_days();
        $quiz = $gen->create_module('quiz', ['course' => $course->id, 'timeclose' => $at]);
        $this->setUser($learner);
        $PAGE->set_context(\core\context\system::instance());
        $output = $PAGE->get_renderer('core');
        $tz = \core_date::get_user_timezone_object();
        $date = strip::local_day($at, $tz);
        $served = function () use ($learner, $date, $tz, $output): array {
            cache::make('block_compass', 'calendarstrip')->purge();
            $strip = strip::get((int) $learner->id, time(), 1700000000, $tz);
            $day = day::get((int) $learner->id, $date, 'learning', time(), 1700000000, $tz, $output);

            return [$strip['views']['learning']['days'][$date]['graded'], array_column($day['items'], 'id')];
        };
        $with = $served();
        $this->assertSame([1, [$this->event_id((int) $quiz->cmid, 'close')]], $with);

        $manager = $DB->get_manager();
        $tables = preg_grep('/^assign(_|$)/', $DB->get_tables(false));
        $this->assertContains('assign', $tables);
        unset_all_config_for_plugin('mod_assign');
        $DB->delete_records('modules', ['name' => 'assign']);
        foreach ($tables as $table) {
            $manager->rename_table(new \xmldb_table($table), "gone_{$table}");
        }
        try {
            $this->assertFalse($manager->table_exists('assign'));
            $without = $served();
        } finally {
            foreach ($tables as $table) {
                $manager->rename_table(new \xmldb_table("gone_{$table}"), $table);
            }
        }
        $this->assertSame($with, $without);
    }

    /**
     * Budget: reopening a day in the same sign-in costs the two reads that check its sets; the first
     * opening stays within its ceiling.
     *
     * Protocol of the strip's budget test (strip_test): the strip and the day computed once so
     * core is warm, the strip's entry purged, a new request simulated, the strip rebuilt outside
     * the meter (the day reads the entry it belongs to), a new request, and the day measured.
     * Teaching day accounting, five reads: the counted statement over the day, the grading
     * statement, the names statement, one filter preload (filters::preload(), ADR-001's rule for
     * every formatted name), and the user preferences. The last is core's: the time of
     * each item is rendered by core_calendar\output\humandate, whose format_time() calls
     * get_user_preferences('calendar_timeformat'), and new_request() unsets $USER->preference as a
     * fresh request starts without it (a hit on the strip's entry never reaches hidden_courses,
     * which pays that load on a rebuild). The course entries come from the coursemeta layer the
     * strip warmed, the module contexts from the counted statement's rows. Learning day: E2's 63 reads for
     * a six-item day is the ceiling, pending the re-measure after the limit-0 change. Every opening also
     * revalidates the entry's sets (strip::revalidated()): the inventory stamp statement (1 read on a
     * valid hit) and the groups statement (1 read), so the ceilings are the domain's 5 and 63
     * plus those 2. The second opening of each must cost those 2 alone, and the first's reads, above 2,
     * are the control that it was computed.
     *
     * @return void
     */
    public function test_a_day_stays_within_its_budget_and_reopens_for_two_reads(): void {
        global $PAGE, $USER;

        $gen = $this->getDataGenerator();
        $now = time();
        $teacher = $gen->create_user();
        $teach = $gen->create_course();
        $learn = $gen->create_course();
        $gen->enrol_user($teacher->id, $teach->id, 'editingteacher');
        $gen->enrol_user($teacher->id, $learn->id, 'student');
        $at = $this->noon_in_three_days();
        $grading = $gen->create_module('assign', ['course' => $teach->id, 'gradingduedate' => $at]);
        $gen->create_module('assign', ['course' => $teach->id, 'duedate' => $at + HOURSECS]);
        $gen->create_module('assign', [
            'course' => $learn->id,
            'duedate' => $at + 2 * HOURSECS,
            'assignsubmission_onlinetext_enabled' => 1,
        ]);
        $student = $gen->create_user();
        $gen->enrol_user($student->id, $teach->id, 'student');
        $this->submission((int) $grading->id, (int) $student->id, $now - HOURSECS);

        $this->setUser($teacher);
        $PAGE->set_context(\core\context\system::instance());
        $output = $PAGE->get_renderer('core');
        $tz = \core_date::get_user_timezone_object();
        $date = strip::local_day($at, $tz);
        $userid = (int) $USER->id;
        $signin = (int) $USER->currentlogin;
        day::get($userid, $date, 'teaching', $now, $signin, $tz, $output);
        day::get($userid, $date, 'learning', $now, $signin, $tz, $output);

        // With block_feedback_tracker's ledger as the grading source, the coverage statement is one
        // more read; the fixture's course carries no Feedback Flow block, so core's count still runs.
        $ledger = grading::tracker_active() ? 1 : 0;
        $ceilings = ['teaching' => 5 + 2 + $ledger, 'learning' => 63 + 2];
        foreach ($ceilings as $view => $ceiling) {
            cache::make('block_compass', 'calendarstrip')->purge();
            $this->new_request();
            strip::get($userid, $now, $signin, $tz);
            $this->new_request();
            $meter = budget::start();
            $first = day::get($userid, $date, $view, $now, $signin, $tz, $output);
            $reads = $meter->reads();
            $this->assertGreaterThan(2, $reads, "The first {$view} opening must read the day: the control for the second.");
            $this->assertLessThanOrEqual($ceiling, $reads, "A {$view} day cost {$reads} reads; the ceiling is {$ceiling}.");

            $this->new_request();
            $meter = budget::start();
            $again = day::get($userid, $date, $view, $now, $signin, $tz, $output);
            $this->assertSame(2, $meter->reads(), "Reopening a {$view} day costs the stamp and the groups alone.");
            $this->assertSame($first, $again);
            $this->assertNotSame([], $first['items']);
        }
    }

    /**
     * A learning day's course event carries core's course-event icon, as an activity's carries its own.
     *
     * Core's event icon exporter leaves the URL empty for every event that is not an activity's (its
     * templates render the key through pix), so the day resolves the key itself; without it the card
     * draws an empty icon box.
     *
     * @return void
     */
    public function test_a_course_event_carries_cores_course_event_icon(): void {
        global $PAGE, $USER;

        $gen = $this->getDataGenerator();
        $now = time();
        $learner = $gen->create_user();
        $course = $gen->create_course();
        $gen->enrol_user($learner->id, $course->id, 'student');
        $at = $this->noon_in_three_days();
        $this->setUser($learner);
        $event = $this->course_event((int) $course->id, $at);
        $PAGE->set_context(\core\context\system::instance());
        $output = $PAGE->get_renderer('core');
        $tz = \core_date::get_user_timezone_object();

        $day = day::get((int) $USER->id, strip::local_day($at, $tz), 'learning', $now, 1700000000, $tz, $output);

        $this->assertSame([$event], array_column($day['items'], 'id'));
        $this->assertSame($output->image_url('i/courseevent', 'core')->out(false), $day['items'][0]['iconurl']);
    }

    /**
     * A user unenrolled inside the strip's cache entry is not shown the course events of the course.
     *
     * The strip is opened (the entry is built with the course in its sets) and a day of the course's
     * events is opened first: the control that the event is listed while the user is enrolled. The
     * enrolment row is then deleted without core's API, as a sync writing the table directly would, so
     * no user_enrolment_deleted event drops the entry (observer::access_changed(), whose own test is in
     * observer_test): the entry is still cached. A second day of the same course, never opened, is built
     * from it: the inventory stamp differs, the entry is rebuilt, and the event is not listed. The course
     * has no group, so the group comparison cannot be what rebuilt the entry.
     *
     * @return void
     */
    public function test_a_day_opened_after_unenrolment_does_not_list_the_courses_events(): void {
        global $DB, $PAGE, $USER;

        $gen = $this->getDataGenerator();
        $now = time();
        $learner = $gen->create_user();
        $course = $gen->create_course();
        $gen->enrol_user($learner->id, $course->id, 'student');
        $at = $this->noon_in_three_days();
        $this->setUser($learner);
        $first = $this->course_event((int) $course->id, $at);
        $second = $this->course_event((int) $course->id, $at + DAYSECS);
        $PAGE->set_context(\core\context\system::instance());
        $output = $PAGE->get_renderer('core');
        $tz = \core_date::get_user_timezone_object();
        $userid = (int) $USER->id;
        $signin = 1700000000;
        strip::get($userid, $now, $signin, $tz);

        $before = day::get($userid, strip::local_day($at, $tz), 'learning', $now, $signin, $tz, $output);
        $this->assertSame([$first], array_column($before['items'], 'id'), 'Control: enrolled, the event is listed.');

        $instance = $DB->get_record('enrol', ['courseid' => $course->id, 'enrol' => 'manual'], '*', MUST_EXIST);
        $DB->delete_records('user_enrolments', ['enrolid' => $instance->id, 'userid' => $userid]);
        $this->new_request();
        $this->assertNotFalse(cache::make('block_compass', 'calendarstrip')->get($userid), 'no event dropped the entry');
        $after = day::get($userid, strip::local_day($at + DAYSECS, $tz), 'learning', $now, $signin, $tz, $output);
        $this->assertNotContains($second, array_column($after['items'], 'id'));
        $this->assertSame([], $after['items']);
    }

    /**
     * A user removed from a group inside the strip's cache entry is not shown the group's events.
     *
     * The same protocol as the unenrolment, with the enrolment untouched (the inventory stamp is the
     * same). Core's raw strategy re-reads the user's groups itself (calendar_set_filters() in
     * raw_event_retrieval_strategy.php), so this behaviour holds even from a stale entry; the
     * entry's group comparison is held by the teaching group-event test below. The course event of the second
     * day is the control that the course is still in the sets.
     *
     * @return void
     */
    public function test_a_day_opened_after_leaving_a_group_does_not_list_the_groups_events(): void {
        global $DB, $PAGE, $USER;

        $gen = $this->getDataGenerator();
        $now = time();
        $learner = $gen->create_user();
        $course = $gen->create_course();
        $gen->enrol_user($learner->id, $course->id, 'student');
        $group = $gen->create_group(['courseid' => $course->id]);
        $gen->create_group_member(['groupid' => $group->id, 'userid' => $learner->id]);
        $at = $this->noon_in_three_days();
        $this->setUser($learner);
        $firstgroup = $this->course_event((int) $course->id, $at, (int) $group->id);
        $secondgroup = $this->course_event((int) $course->id, $at + DAYSECS, (int) $group->id);
        $secondcourse = $this->course_event((int) $course->id, $at + DAYSECS + HOURSECS);
        $PAGE->set_context(\core\context\system::instance());
        $output = $PAGE->get_renderer('core');
        $tz = \core_date::get_user_timezone_object();
        $userid = (int) $USER->id;
        $signin = 1700000000;
        strip::get($userid, $now, $signin, $tz);

        $before = day::get($userid, strip::local_day($at, $tz), 'learning', $now, $signin, $tz, $output);
        $this->assertSame([$firstgroup], array_column($before['items'], 'id'), 'Control: a member sees the group event.');

        // Without core's API, as a sync writing the table directly would: no group_member_removed event drops
        // the entry (observer::access_changed()), so only the group comparison can rebuild it.
        $DB->delete_records('groups_members', ['groupid' => $group->id, 'userid' => $userid]);
        $this->new_request();
        $this->assertNotFalse(cache::make('block_compass', 'calendarstrip')->get($userid), 'no event dropped the entry');
        $after = day::get($userid, strip::local_day($at + DAYSECS, $tz), 'learning', $now, $signin, $tz, $output);
        $ids = array_column($after['items'], 'id');
        $this->assertNotContains($secondgroup, $ids);
        $this->assertSame([$secondcourse], $ids, 'Control: the course event of the same day is still listed.');
    }

    /**
     * A teacher removed from a group inside the strip's cache entry is not shown the group's events.
     *
     * The teaching day reads group events through the strip's own statement with the entry's group
     * set, which core does not re-filter. The protocol of the learning test above, in a course
     * where the user is not graded: only the comparison of the entry's group set with the user's
     * groups can rebuild the entry. The course event of the second day is the control that the
     * course is still in the sets.
     *
     * @return void
     */
    public function test_a_teaching_day_opened_after_leaving_a_group_does_not_list_the_groups_events(): void {
        global $DB, $PAGE;

        $gen = $this->getDataGenerator();
        $now = time();
        $teacher = $gen->create_user();
        $course = $gen->create_course();
        $gen->enrol_user($teacher->id, $course->id, 'teacher');
        $group = $gen->create_group(['courseid' => $course->id]);
        $gen->create_group_member(['groupid' => $group->id, 'userid' => $teacher->id]);
        $at = $this->noon_in_three_days();
        $this->setUser($teacher);
        $firstgroup = $this->course_event((int) $course->id, $at, (int) $group->id);
        $secondgroup = $this->course_event((int) $course->id, $at + DAYSECS, (int) $group->id);
        $secondcourse = $this->course_event((int) $course->id, $at + DAYSECS + HOURSECS);
        $PAGE->set_context(\core\context\system::instance());
        $output = $PAGE->get_renderer('core');
        $tz = \core_date::get_user_timezone_object();
        $userid = (int) $teacher->id;
        $signin = 1700000000;
        strip::get($userid, $now, $signin, $tz);

        $before = day::get($userid, strip::local_day($at, $tz), 'teaching', $now, $signin, $tz, $output);
        $this->assertSame([$firstgroup], array_column($before['items'], 'id'), 'Control: a member sees the group event.');

        // Without core's API, as a sync writing the table directly would: no group_member_removed event drops
        // the entry (observer::access_changed()), so only the group comparison can rebuild it.
        $DB->delete_records('groups_members', ['groupid' => $group->id, 'userid' => $userid]);
        $this->new_request();
        $this->assertNotFalse(cache::make('block_compass', 'calendarstrip')->get($userid), 'no event dropped the entry');
        $after = day::get($userid, strip::local_day($at + DAYSECS, $tz), 'teaching', $now, $signin, $tz, $output);
        $ids = array_column($after['items'], 'id');
        $this->assertNotContains($secondgroup, $ids);
        $this->assertSame([$secondcourse], $ids, 'Control: the course event of the same day is still listed.');
    }

    /**
     * A grader moved to another group inside the strip's cache entry counts the new group's work.
     *
     * Separate groups, a non-editing teacher (no moodle/site:accessallgroups) in group A, one
     * submission waiting in A and two in B on each of two assignments graded on consecutive days.
     * The first day, opened while the teacher is in A, counts one: the control. The teacher is
     * then moved to B, which leaves the enrolment and so the inventory stamp untouched, and the
     * second day, never opened, counts B's two. The grading count reads the grader's groups in
     * its own statement (strip::course_groups()), so this holds even from a stale entry.
     *
     * @return void
     */
    public function test_a_grading_day_opened_after_changing_groups_counts_the_new_group(): void {
        global $PAGE;

        $gen = $this->getDataGenerator();
        $now = time();
        $teacher = $gen->create_user();
        $course = $gen->create_course(['groupmode' => SEPARATEGROUPS, 'groupmodeforce' => 1]);
        $gen->enrol_user($teacher->id, $course->id, 'teacher');
        $a = $gen->create_group(['courseid' => $course->id]);
        $b = $gen->create_group(['courseid' => $course->id]);
        $gen->create_group_member(['groupid' => $a->id, 'userid' => $teacher->id]);
        $at = $this->noon_in_three_days();
        $first = $gen->create_module('assign', ['course' => $course->id, 'gradingduedate' => $at]);
        $second = $gen->create_module('assign', ['course' => $course->id, 'gradingduedate' => $at + DAYSECS]);
        foreach ([$a, $b, $b] as $group) {
            $student = $gen->create_user();
            $gen->enrol_user($student->id, $course->id, 'student');
            $gen->create_group_member(['groupid' => $group->id, 'userid' => $student->id]);
            foreach ([$first, $second] as $assign) {
                $this->submission((int) $assign->id, (int) $student->id, $now - HOURSECS);
            }
        }

        $this->setUser($teacher);
        $PAGE->set_context(\core\context\system::instance());
        $output = $PAGE->get_renderer('core');
        $tz = \core_date::get_user_timezone_object();
        $userid = (int) $teacher->id;
        $signin = 1700000000;
        strip::get($userid, $now, $signin, $tz);

        $before = day::get($userid, strip::local_day($at, $tz), 'teaching', $now, $signin, $tz, $output);
        $grade = array_values(array_filter($before['items'], fn(array $item): bool => $item['kind'] === 'grade'));
        $this->assertCount(1, $grade);
        $this->assertSame(1, $grade[0]['action']['itemcount'], 'Control: in group A, A\'s one submission waits.');

        groups_remove_member($a->id, $userid);
        groups_add_member($b->id, $userid);
        $this->new_request();
        $after = day::get($userid, strip::local_day($at + DAYSECS, $tz), 'teaching', $now, $signin, $tz, $output);
        $grade = array_values(array_filter($after['items'], fn(array $item): bool => $item['kind'] === 'grade'));
        $this->assertCount(1, $grade);
        $this->assertSame(2, $grade[0]['action']['itemcount']);
    }

    /**
     * In SEPARATEGROUPS the teaching day of a grader in no group carries no grading work.
     *
     * Core's grading page refuses that grader (assign::can_view_grades() false: the control that the
     * case is the excluded one); a grader in group A, the other control, gets the Grade action with A's
     * one submission, and core lets them in. The class deadline of the same day stays for both, so the
     * day is built and only the grading item is withheld.
     *
     * @return void
     */
    public function test_a_separate_groups_grader_in_no_group_gets_no_grading_on_the_day(): void {
        global $PAGE, $SESSION;

        $gen = $this->getDataGenerator();
        $now = time();
        $course = $gen->create_course(['groupmode' => SEPARATEGROUPS, 'groupmodeforce' => 1]);
        $a = $gen->create_group(['courseid' => $course->id]);
        $b = $gen->create_group(['courseid' => $course->id]);
        $at = $this->noon_in_three_days();
        $assign = $gen->create_module('assign', ['course' => $course->id, 'gradingduedate' => $at, 'duedate' => $at]);
        foreach ([$a, $b, $b] as $group) {
            $student = $gen->create_user();
            $gen->enrol_user($student->id, $course->id, 'student');
            $gen->create_group_member(['groupid' => $group->id, 'userid' => $student->id]);
            $this->submission((int) $assign->id, (int) $student->id, $now - HOURSECS);
        }
        $member = $gen->create_user();
        $loose = $gen->create_user();
        foreach ([$member, $loose] as $teacher) {
            $gen->enrol_user($teacher->id, $course->id, 'teacher');
        }
        $gen->create_group_member(['groupid' => $a->id, 'userid' => $member->id]);
        [, $cm] = get_course_and_cm_from_cmid((int) $assign->cmid, 'assign');

        foreach ([[$member, true], [$loose, false]] as [$teacher, $allowed]) {
            $this->setUser($teacher);
            unset($SESSION->activegroup);
            $core = new \assign(\core\context\module::instance((int) $cm->id), $cm, $course);
            $this->assertSame($allowed, $core->can_view_grades(), 'core\'s grading page');
            cache::make('block_compass', 'calendarstrip')->purge();
            $PAGE->set_context(\core\context\system::instance());
            $tz = \core_date::get_user_timezone_object();
            $userid = (int) $teacher->id;
            $result = day::get($userid, strip::local_day($at, $tz), 'teaching', $now, 1700000000, $tz, $PAGE->get_renderer('core'));
            $kinds = array_column($result['items'], 'kind');
            $this->assertContains('class', $kinds, 'the class deadline is on the day');
            $grade = array_values(array_filter($result['items'], fn(array $item): bool => $item['kind'] === 'grade'));
            $this->assertCount($allowed ? 1 : 0, $grade);
            if ($allowed) {
                $this->assertSame(1, $grade[0]['action']['itemcount']);
            }
            $this->new_request();
        }
    }

    /**
     * In Portuguese the Grade action says this plugin's verb, Avaliar, never core's gradeverb ("Nota").
     *
     * English cannot tell the two apart (both read "Grade"), so the day is built in pt_br: a
     * langconfig of its own makes the plugin's lang/pt_br file count where no Portuguese pack is
     * installed (core's string manager reads a plugin's own translation only for a language it knows),
     * and the plugin's file is read for the expected word. The control: core's gradeverb in that same
     * language is another word, so the assertion can see the difference.
     *
     * @return void
     */
    public function test_the_grade_action_says_this_plugins_verb_in_portuguese(): void {
        global $CFG, $PAGE, $SESSION;

        if (!is_file($CFG->dirroot . '/blocks/compass/lang/pt_br/block_compass.php')) {
            $this->markTestSkipped('The release package ships English only: lang/pt_br is in the git checkout alone.');
        }
        $gen = $this->getDataGenerator();
        $now = time();
        $teacher = $gen->create_user();
        $course = $gen->create_course();
        $gen->enrol_user($teacher->id, $course->id, 'editingteacher');
        $at = $this->noon_in_three_days();
        $grading = $gen->create_module('assign', ['course' => $course->id, 'gradingduedate' => $at]);
        $student = $gen->create_user();
        $gen->enrol_user($student->id, $course->id, 'student');
        $this->submission((int) $grading->id, (int) $student->id, $now - HOURSECS);

        $string = [];
        include($CFG->dirroot . '/blocks/compass/lang/pt_br/block_compass.php');
        $avaliar = $string['cal_act_grade'];
        $pack = $CFG->langotherroot . '/pt_br';
        $made = !is_dir($pack);
        if ($made) {
            make_writable_directory($pack);
            file_put_contents(
                $pack . '/langconfig.php',
                "<?php\n\$string['parentlanguage'] = '';\n\$string['thislanguage'] = 'Português - Brasil';\n"
            );
        }
        try {
            get_string_manager()->reset_caches();
            $SESSION->forcelang = 'pt_br';
            $this->assertSame($avaliar, get_string('cal_act_grade', 'block_compass'), 'the plugin\'s pt_br file is read');
            $this->assertNotSame($avaliar, get_string('gradeverb'), 'control: core\'s word differs');

            $this->setUser($teacher);
            $SESSION->forcelang = 'pt_br';
            $PAGE->set_context(\core\context\system::instance());
            $tz = \core_date::get_user_timezone_object();
            $date = strip::local_day($at, $tz);
            $day = day::get((int) $teacher->id, $date, 'teaching', $now, 1700000000, $tz, $PAGE->get_renderer('core'));
            $bykind = array_column($day['items'], null, 'kind');
            $this->assertSame($avaliar, $bykind['grade']['action']['name']);
        } finally {
            unset($SESSION->forcelang);
            if ($made) {
                remove_dir($pack);
            }
            get_string_manager()->reset_caches();
        }
    }

    /**
     * Noon, three days ahead, in the user's timezone: the fixtures' items an hour or two apart stay on
     * one day whatever hour the suite runs (PHPUnit's timezone is Australia/Perth, so an anchor of
     * now + 3 days crossed midnight for any run after 14:00 UTC).
     *
     * @return int
     */
    private function noon_in_three_days(): int {
        $tz = \core_date::get_user_timezone_object();

        return (new \DateTimeImmutable('@' . time()))->setTimezone($tz)->setTime(12, 0)->modify('+3 days')->getTimestamp();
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
     * A course event created the way core's tests create one.
     *
     * @param int $courseid The course.
     * @param int $timestart When.
     * @param int $groupid A group id for a group event, 0 for a course event.
     * @return int The event id.
     */
    private function course_event(int $courseid, int $timestart, int $groupid = 0): int {
        global $USER;

        $event = \calendar_event::create((object) [
            'name' => 'Day event ' . $timestart,
            'description' => '',
            'format' => FORMAT_HTML,
            'eventtype' => $groupid ? 'group' : 'course',
            'courseid' => $courseid,
            'groupid' => $groupid,
            'userid' => $USER->id,
            'modulename' => '',
            'instance' => 0,
            'type' => CALENDAR_EVENT_TYPE_STANDARD,
            'timestart' => $timestart,
            'timeduration' => 0,
            'timesort' => $timestart,
        ], false);

        return (int) $event->id;
    }

    /**
     * The id of an activity's calendar event.
     *
     * @param int $cmid The course module.
     * @param string $eventtype The module's event type.
     * @return int
     */
    private function event_id(int $cmid, string $eventtype): int {
        global $DB;

        $cm = $DB->get_record('course_modules', ['id' => $cmid], '*', MUST_EXIST);
        $modname = $DB->get_field('modules', 'name', ['id' => $cm->module], MUST_EXIST);

        return (int) $DB->get_field(
            'event',
            'id',
            ['modulename' => $modname, 'instance' => $cm->instance, 'eventtype' => $eventtype],
            MUST_EXIST
        );
    }
}
