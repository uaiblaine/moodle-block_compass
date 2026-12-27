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
 * Tests for the get_strip web service.
 *
 * @package    block_compass
 * @category   test
 * @copyright  2026 Anderson Blaine
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace block_compass\external;

use advanced_testcase;
use block_compass\local\budget;
use block_compass\local\calendar\days_off;
use block_compass\local\calendar\strip;
use block_compass\local\calendar_cache;
use core_cache\cache;
use core_external\external_api;
use PHPUnit\Framework\Attributes\CoversClass;

/**
 * The strip's payload as a list-shaped, allowlisted structure (ADR-014 decisions 2 and 10).
 *
 * The fixture's due dates follow the real clock: the strip's split between the counted future and
 * the vault's past is the current instant and the module callbacks read time(), so the dates are
 * fixed relative to noon three days ahead, never to a bare offset that could cross midnight.
 *
 * @package    block_compass
 * @category   test
 * @copyright  2026 Anderson Blaine
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[CoversClass(get_strip::class)]
final class get_strip_test extends advanced_testcase {
    /** @var string[] The keys the service returns at the top level, in order. */
    private const TOP_KEYS = [
        'enabled', 'firstday', 'today', 'from', 'to', 'truncated', 'bounded', 'haslearning', 'hasteaching', 'views',
        'weekend', 'specialdays', 'now',
    ];

    /**
     * Every case starts with the strip's own layer and the user layers empty, and the calendar on.
     *
     * @return void
     */
    protected function setUp(): void {
        parent::setUp();

        $this->resetAfterTest();
        set_config('calendar_enabled', 1, 'block_compass');
        foreach (['inventory', 'details', 'calendarstrip'] as $area) {
            cache::make('block_compass', $area)->purge();
        }
    }

    /**
     * resetAfterTest() does not restore superglobals: drop the sesskey call() plants in $_POST.
     *
     * @return void
     */
    protected function tearDown(): void {
        unset($_POST['sesskey']);
        parent::tearDown();
    }

    /**
     * Call the service the way the browser does.
     *
     * @return array Cleaned return value.
     */
    private function call(): array {
        $_POST['sesskey'] = sesskey();
        $result = external_api::call_external_function('block_compass_get_strip', [], true);
        $this->assertFalse($result['error'], json_encode($result['exception'] ?? null));

        return external_api::clean_returnvalue(get_strip::execute_returns(), $result['data']);
    }

    /**
     * A user graded in one course and teaching another, each with an assignment due at noon three days ahead.
     *
     * @return array The user, the learning course, the teaching course and the due instant.
     */
    private function fixture(): array {
        $gen = $this->getDataGenerator();
        $tz = \core_date::get_user_timezone_object();
        $due = (new \DateTimeImmutable('@' . time()))->setTimezone($tz)->setTime(12, 0)->modify('+3 days')->getTimestamp();
        $user = $gen->create_user();
        $learn = $gen->create_course();
        $teach = $gen->create_course();
        $gen->enrol_user($user->id, $learn->id, 'student');
        $gen->enrol_user($user->id, $teach->id, 'editingteacher');
        $options = ['duedate' => $due, 'assignsubmission_onlinetext_enabled' => 1];
        $gen->create_module('assign', ['course' => $learn->id] + $options);
        $gen->create_module('assign', ['course' => $teach->id] + $options);

        return [$user, $learn, $teach, $due];
    }

    /**
     * The result has exactly the allowlisted keys, both views as date-sorted lists, and no internal set.
     *
     * The learning day carries the learning counters and the learning course; the teaching day
     * the teaching counters, waiting included, and the teaching course. The two lists agree with
     * strip::get(), the domain's payload for the same user, day by day.
     *
     * @return void
     */
    public function test_the_payload_is_an_allowlisted_list_shaped_structure(): void {
        global $USER;

        [$user, $learn, $teach, $due] = $this->fixture();
        $this->setUser($user);
        $tz = \core_date::get_user_timezone_object();
        $date = strip::local_day($due, $tz);

        $data = $this->call();

        $this->assertSame(self::TOP_KEYS, array_keys($data));
        $this->assertTrue($data['enabled']);
        $this->assertTrue($data['haslearning']);
        $this->assertTrue($data['hasteaching']);
        $this->assertSame(['learning', 'teaching'], array_keys($data['views']));
        $days = array_column($data['views']['learning']['days'], null, 'date');
        $this->assertSame(
            array_merge(['date'], strip::KINDS, ['ongoing', 'weight', 'step', 'countstep', 'courseids']),
            array_keys($days[$date])
        );
        $this->assertSame(1, $days[$date]['graded']);
        $this->assertSame([(int) $learn->id], $days[$date]['courseids']);
        $teaching = array_column($data['views']['teaching']['days'], null, 'date');
        $this->assertSame(
            array_merge(
                ['date'],
                strip::TEACHING_KINDS,
                ['waiting', 'ongoing', 'weight', 'step', 'countstep', 'courseids', 'waitingcourseids']
            ),
            array_keys($teaching[$date])
        );
        $this->assertSame(1, $teaching[$date]['class']);
        $this->assertSame([(int) $teach->id], $teaching[$date]['courseids']);
        $this->assertSame([], $teaching[$date]['waitingcourseids'], 'a class deadline is no grading work');
        $this->assertSame($date, $data['views']['learning']['needle']);

        // The domain's payload is the control: same days, same counters, only the shape differs.
        $payload = strip::get((int) $user->id, time(), (int) $USER->currentlogin, $tz);
        foreach (strip::VIEWS as $view) {
            $dates = array_column($data['views'][$view]['days'], 'date');
            $this->assertSame(array_keys($payload['views'][$view]['days']), $dates);
            $sorted = $dates;
            sort($sorted);
            $this->assertSame($sorted, $dates);
        }
        foreach (['firstday', 'today', 'from', 'to', 'truncated', 'bounded', 'haslearning', 'hasteaching'] as $key) {
            $this->assertSame($payload[$key], $data[$key], $key);
        }

        // Up next's gate (ADR-016 decision 3): each view carries the entry's lists, as the counts do,
        // so an open strip gates get_soon without asking for the counts.
        $entry = calendar_cache::get((int) $user->id);
        $this->assertIsArray($entry);
        foreach (strip::VIEWS as $view) {
            $this->assertSame(['days', 'needle', 'upcoming', 'events'], array_keys($data['views'][$view]), $view);
            $this->assertSame(strip::gate_lists($entry, $view), [
                'upcoming' => $data['views'][$view]['upcoming'],
                'events' => $data['views'][$view]['events'],
            ], $view);
        }
        $this->assertEqualsWithDelta(time(), $data['now'], 5, 'the server\'s clock');
    }

    /**
     * An open strip carries the gate get_strip_counts carries: a deadline in two hours is in the learning
     * view's upcoming, as an integer through the allowlist, and the teaching view of a learner holds none.
     *
     * @return void
     */
    public function test_each_view_carries_the_gate_lists(): void {
        $gen = $this->getDataGenerator();
        $user = $gen->create_user(['timezone' => 'America/Sao_Paulo']);
        $course = $gen->create_course();
        $gen->enrol_user($user->id, $course->id, 'student');
        $due = time() + 2 * HOURSECS;
        $gen->create_module('assign', ['course' => $course->id, 'duedate' => $due, 'assignsubmission_onlinetext_enabled' => 1]);
        $this->setUser($user);

        $data = $this->call();

        $this->assertSame([$due], $data['views']['learning']['upcoming']);
        $this->assertSame([], $data['views']['learning']['events']);
        $this->assertSame([[], []], [$data['views']['teaching']['upcoming'], $data['views']['teaching']['events']]);
    }

    /**
     * A deadline that passes after the strip was built is late in the service's next answer, from the same entry.
     *
     * The control is the first answer, which counts it as due, and the entry's build instant, unchanged.
     *
     * @return void
     */
    public function test_a_deadline_passed_since_the_build_is_late_through_the_service(): void {
        global $DB;

        $gen = $this->getDataGenerator();
        $user = $gen->create_user();
        $course = $gen->create_course();
        $gen->enrol_user($user->id, $course->id, 'student');
        $this->setUser($user);
        $assign = $gen->create_module('assign', [
            'course' => $course->id,
            'duedate' => time() + HOURSECS,
            'assignsubmission_onlinetext_enabled' => 1,
        ]);
        // Set once the slow fixture is made, so only the first answer has to come before it.
        $due = time() + 4;
        $event = ['modulename' => 'assign', 'instance' => $assign->id, 'eventtype' => 'due'];
        $DB->set_field('event', 'timesort', $due, $event);
        $date = strip::local_day($due, \core_date::get_user_timezone_object());
        $counts = function () use ($date): array {
            $day = array_column($this->call()['views']['learning']['days'], null, 'date')[$date];

            return [$day['gradedsoon'], $day['late']];
        };

        $this->assertSame([1, 0], $counts(), 'Control: due when the strip was built.');
        $built = calendar_cache::get((int) $user->id)['built'];
        while (time() <= $due) {
            $this->waitForSecond();
        }

        $this->assertSame([0, 1], $counts());
        $this->assertSame($built, calendar_cache::get((int) $user->id)['built'], 'Nothing was rebuilt.');
    }

    /**
     * A learner alone has no teaching view, and the switch's flags say so.
     *
     * @return void
     */
    public function test_a_learner_alone_has_no_teaching_days(): void {
        [, $learn, , $due] = $this->fixture();
        $learner = $this->getDataGenerator()->create_user();
        $this->getDataGenerator()->enrol_user($learner->id, $learn->id, 'student');
        $this->setUser($learner);

        $data = $this->call();

        $this->assertTrue($data['haslearning']);
        $this->assertFalse($data['hasteaching']);
        $this->assertSame([], $data['views']['teaching']['days']);
        $this->assertNull($data['views']['teaching']['needle']);
        $date = strip::local_day($due, \core_date::get_user_timezone_object());
        $this->assertContains($date, array_column($data['views']['learning']['days'], 'date'));
    }

    /**
     * With the setting off the answer is the empty shape, and it costs no domain read.
     *
     * The control is the same user with the setting on: the strip then has days. The second
     * disabled call is measured, so the setting read and the user context are warm; what is left
     * must be zero reads, the strip's cache layer untouched included.
     *
     * @return void
     */
    public function test_disabled_returns_an_empty_result_without_a_read(): void {
        [$user] = $this->fixture();
        $this->setUser($user);
        $this->assertNotSame([], $this->call()['views']['learning']['days']);

        set_config('calendar_enabled', 0, 'block_compass');
        cache::make('block_compass', 'calendarstrip')->purge();
        $data = $this->call();

        $this->assertFalse($data['enabled']);
        $this->assertSame(['', '', 0, 0], [$data['firstday'], $data['today'], $data['from'], $data['to']]);
        $this->assertSame(
            [false, false, false, false],
            [$data['truncated'], $data['bounded'], $data['haslearning'], $data['hasteaching']]
        );
        $this->assertSame([], $data['views']['learning']['days']);
        $this->assertSame([], $data['views']['teaching']['days']);
        $this->assertNull($data['views']['learning']['needle']);
        $this->assertSame([0, []], [$data['weekend'], $data['specialdays']]);

        $meter = budget::start();
        get_strip::execute();
        $this->assertSame(0, $meter->reads(), 'An off calendar must cost no read.');
        $this->assertFalse(calendar_cache::get((int) $user->id), 'It must not build the entry.');
    }

    /**
     * The weekend and the institution's marked days travel with the strip (ADR-014 amendment 10).
     *
     * Without block_feedback_tracker the weekend is core's calendar_weekend and no day is marked; the
     * setting is moved off its default (Saturday and Sunday) to Sunday and Monday, so the mask read is
     * the setting's and not a constant. With the plugin installed its calendar is the truth: its ISO
     * mask, moved to Monday and Tuesday (ISO bits 0 and 1, core's 1 and 2: 6), and a holiday in the
     * window whose note, admin text, comes back through format_string() (tags gone, the ampersand
     * kept unescaped for a PARAM_TEXT field) and whose label is the plugin's own word.
     *
     * @return void
     */
    public function test_the_weekend_and_the_marked_days_travel_with_the_strip(): void {
        global $DB;

        [$user] = $this->fixture();
        $this->setUser($user);
        set_config('calendar_weekend', 3);
        $today = strip::window(time(), \core_date::get_user_timezone_object())['today'];
        if (days_off::tracked()) {
            set_config('weekendmask', 3, 'block_feedback_tracker');
            $DB->insert_record('block_feedback_tracker_cday', (object) [
                'daydate' => (int) str_replace('-', '', $today),
                'daytype' => 'holiday',
                'note' => '<b>Founders</b> & friends',
                'timecreated' => 1,
                'timemodified' => 1,
            ]);
        }

        $data = $this->call();

        if (!days_off::tracked()) {
            $this->assertSame(3, $data['weekend'], 'core\'s calendar_weekend, Sunday and Monday');
            $this->assertSame([], $data['specialdays']);
            return;
        }
        $this->assertSame(6, $data['weekend'], 'block_feedback_tracker\'s ISO Monday and Tuesday, in core\'s numbering');
        $this->assertSame([[
            'date' => $today,
            'type' => 'holiday',
            'label' => get_string('caleditor_type_holiday', 'block_feedback_tracker'),
            'note' => 'Founders & friends',
        ]], $data['specialdays']);
    }

    /**
     * Guests are refused.
     *
     * @return void
     */
    public function test_guests_are_refused(): void {
        $this->setGuestUser();

        $this->expectException(\moodle_exception::class);
        get_strip::execute();
    }

    /**
     * A course hidden between the closed strip's count and the open strip's completion adds neither grading work
     * nor past work (re-audit 2026-12-07, R-02).
     *
     * The count (get_strip_counts) stores a counted-only entry: core's grading count deferred (calendar_grading
     * core) and no past. Then two of the four courses are hidden: one taught, with a submission waiting, and one
     * learnt, with late work two days back. The convenient facts: the stored entry is still counted only and still
     * names both hidden courses (its deferred candidate and its learning set); core's course_updated dropped the
     * course layer's entry, never the user's. get_strip completes that entry. The control, in the same answer:
     * the two courses left visible, each with the same kind of work, contribute theirs. The learner holds
     * moodle/course:viewhiddencourses in the hidden learnt course: without it core's vault already drops a hidden
     * course's action events (the activity is not uservisible), and only the strip's own rule (ADR-028: no hidden
     * course for anyone) is left to refuse them.
     *
     * @return void
     */
    public function test_a_course_hidden_before_the_open_strip_completes_the_count_adds_nothing(): void {
        global $CFG, $DB, $USER;

        require_once($CFG->dirroot . '/course/lib.php');
        require_once($CFG->dirroot . '/mod/assign/locallib.php');
        // Observers run after the commit; the test transaction would hold course_updated back.
        $this->preventResetByRollback();
        set_config('calendar_grading', 'core', 'block_compass');
        $gen = $this->getDataGenerator();
        $now = time();
        $user = $gen->create_user();
        $courses = [];
        $assigns = [];
        foreach (['teachhidden' => 2, 'teachkept' => 3] as $name => $days) {
            $courses[$name] = $gen->create_course();
            $gen->enrol_user($user->id, $courses[$name]->id, 'editingteacher');
            $assigns[$name] = $gen->create_module(
                'assign',
                ['course' => $courses[$name]->id, 'gradingduedate' => $now + $days * DAYSECS]
            );
            $student = $gen->create_user();
            $gen->enrol_user($student->id, $courses[$name]->id, 'student');
            $this->submission((int) $assigns[$name]->id, (int) $student->id, $now - HOURSECS);
        }
        foreach (['learnhidden' => 2, 'learnkept' => 3] as $name => $days) {
            $courses[$name] = $gen->create_course();
            $gen->enrol_user($user->id, $courses[$name]->id, 'student');
            $assigns[$name] = $gen->create_module('assign', [
                'course' => $courses[$name]->id,
                'duedate' => $now - $days * DAYSECS,
                'assignsubmission_onlinetext_enabled' => 1,
            ]);
        }
        $ids = array_map(fn(\stdClass $course): int => (int) $course->id, $courses);
        $hiddenctx = \core\context\course::instance($ids['learnhidden']);
        $studentrole = (int) $DB->get_field('role', 'id', ['shortname' => 'student']);
        assign_capability('moodle/course:viewhiddencourses', CAP_ALLOW, $studentrole, $hiddenctx);
        $this->setUser($user);

        $_POST['sesskey'] = sesskey();
        $result = external_api::call_external_function('block_compass_get_strip_counts', [], true);
        $this->assertFalse($result['error'], json_encode($result['exception'] ?? null));
        $this->setAdminUser();
        course_change_visibility($ids['teachhidden'], false);
        course_change_visibility($ids['learnhidden'], false);
        $this->setUser($user);
        $gen->get_plugin_generator('block_compass')->simulate_new_request();

        $this->assertTrue(
            has_capability('moodle/course:viewhiddencourses', $hiddenctx),
            'The convenient fact: core still lets this learner see the hidden course and its activity.'
        );
        $entry = calendar_cache::get((int) $USER->id);
        $this->assertNotFalse($entry, 'The counted entry outlived the hide.');
        $this->assertFalse(calendar_cache::is_complete($entry), 'It is still counted only: the open completes it.');
        $this->assertContains((int) $assigns['teachhidden']->id, array_column($entry['deferred'], 'instance'));
        $this->assertContains($ids['learnhidden'], array_map('intval', $entry['sets']['learning']));

        $data = $this->call();

        $completed = calendar_cache::get((int) $USER->id);
        $this->assertTrue(calendar_cache::is_complete($completed));
        // A rebuild would have left the hidden course out of the sets; a completion keeps them as counted.
        $this->assertContains($ids['learnhidden'], array_map('intval', $completed['sets']['learning']), 'Completed, not rebuilt.');
        $teaching = array_merge(...array_column($data['views']['teaching']['days'], 'courseids'));
        $learning = array_merge(...array_column($data['views']['learning']['days'], 'courseids'));
        $this->assertContains($ids['teachkept'], $teaching, 'Control: the visible course\'s grading work.');
        $this->assertContains($ids['learnkept'], $learning, 'Control: the visible course\'s late work.');
        $this->assertSame(1, array_sum(array_column($data['views']['learning']['days'], 'late')), 'One late item alone.');
        $this->assertSame(1, array_sum(array_column($data['views']['teaching']['days'], 'grade')), 'One grading item alone.');
        $this->assertNotContains($ids['teachhidden'], $teaching);
        $this->assertNotContains($ids['learnhidden'], $learning);
    }

    /**
     * A learner's own override in a course outside the strip's learning set adds no past work (audit 2026-12-07,
     * round 3, N-01).
     *
     * Core stores a user override of a quiz with no course id and the learner's user id (quiz_update_events()),
     * so the vault finds it by the user, whatever course ids it was asked for, and gives it its module's course
     * afterwards (event_abstract_factory). Two courses, each with a quiz the learner was given an override for,
     * opened two days ago with no close: an open action, late. One course is hidden, so strip::courses() leaves
     * it out of the learning set; the learner holds moodle/course:viewhiddencourses there, so core's vault keeps
     * the event (container.php, the bail-out check: the activity is uservisible and the hidden course viewable).
     * The convenient fact, asserted: core's own calendar API returns the hidden course's override to this
     * learner. The control, in the same answer: the visible course's override counts as late work.
     *
     * @return void
     */
    public function test_an_override_of_a_course_outside_the_learning_set_adds_no_past_work(): void {
        global $DB;

        $gen = $this->getDataGenerator();
        $quizgen = $gen->get_plugin_generator('mod_quiz');
        $now = time();
        $user = $gen->create_user();
        $courses = [];
        $quizzes = [];
        foreach (['kept' => 1, 'outside' => 0] as $name => $visible) {
            $courses[$name] = $gen->create_course(['visible' => $visible]);
            $gen->enrol_user($user->id, $courses[$name]->id, 'student');
            $quizzes[$name] = $quizgen->create_instance(['course' => $courses[$name]->id, 'timeopen' => 0, 'timeclose' => 0]);
            $quizgen->create_override([
                'quiz' => $quizzes[$name]->id,
                'userid' => $user->id,
                'timeopen' => $now - 2 * DAYSECS,
            ]);
        }
        $ids = array_map(fn(\stdClass $course): int => (int) $course->id, $courses);
        $outsidectx = \core\context\course::instance($ids['outside']);
        $studentrole = (int) $DB->get_field('role', 'id', ['shortname' => 'student']);
        assign_capability('moodle/course:viewhiddencourses', CAP_ALLOW, $studentrole, $outsidectx);
        $this->setUser($user);

        $this->assertSame(
            0,
            (int) $DB->get_field('event', 'courseid', ['modulename' => 'quiz', 'instance' => $quizzes['outside']->id,
                'userid' => $user->id]),
            'Core stores the override with no course id.'
        );
        $vault = \core_calendar\local\api::get_events(
            $now - 3 * DAYSECS,
            $now,
            null,
            null,
            null,
            null,
            0,
            CALENDAR_EVENT_TYPE_ACTION,
            [(int) $user->id],
            [],
            [$ids['kept']],
            []
        );
        $this->assertContains(
            $ids['outside'],
            array_map(fn($event): int => (int) $event->get_course()->get('id'), $vault),
            'The convenient fact: core\'s vault returns the hidden course\'s override, asked only for the kept course.'
        );

        $data = $this->call();

        $learning = array_merge(...array_column($data['views']['learning']['days'], 'courseids'));
        $this->assertContains($ids['kept'], $learning, 'Control: the kept course\'s override is late work.');
        $this->assertSame(1, array_sum(array_column($data['views']['learning']['days'], 'late')), 'One late item alone.');
        $this->assertNotContains($ids['outside'], $learning);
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
}
