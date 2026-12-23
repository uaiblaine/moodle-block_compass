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
 * Tests for the get_day web service.
 *
 * @package    block_compass
 * @category   test
 * @copyright  2026 Anderson Blaine
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace block_compass\external;

use advanced_testcase;
use block_compass\local\budget;
use block_compass\local\calendar\day;
use block_compass\local\calendar\strip;
use block_compass\local\calendar_cache;
use block_compass\local\inventory;
use core_cache\cache;
use core_external\external_api;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * One day of the strip, in either view, through the web service (ADR-014 decisions 7 and 10).
 *
 * The fixture's due dates follow the real clock (the module callbacks read time(), and the strip
 * splits its counted future from core's past at the current instant), pinned to noon three days
 * ahead so the instants of one day stay on it. Submissions are written as mod_assign stores them.
 *
 * @package    block_compass
 * @category   test
 * @copyright  2026 Anderson Blaine
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[CoversClass(get_day::class)]
final class get_day_test extends advanced_testcase {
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
     * @param string $name The service.
     * @param array $args Its arguments.
     * @return array The raw result of external_api::call_external_function().
     */
    private function raw(string $name, array $args): array {
        $_POST['sesskey'] = sesskey();

        return external_api::call_external_function($name, $args, true);
    }

    /**
     * Call get_day successfully.
     *
     * @param string $date The day.
     * @param string $view The view.
     * @return array Cleaned return value.
     */
    private function call(string $date, string $view): array {
        $result = $this->raw('block_compass_get_day', ['date' => $date, 'view' => $view]);
        $this->assertFalse($result['error'], json_encode($result['exception'] ?? null));

        return external_api::clean_returnvalue(get_day::execute_returns(), $result['data']);
    }

    /**
     * A user teaching one course (grading work with two submissions waiting, a class deadline) and
     * graded in another (a deadline with a submission plugin on, so core's action is actionable,
     * and a course event), all on one day at noon three days ahead.
     *
     * @return array The user, the teaching course, the learning course and the day's noon.
     */
    private function fixture(): array {
        $gen = $this->getDataGenerator();
        $at = $this->noon_in_three_days();
        $teacher = $gen->create_user();
        $teach = $gen->create_course();
        $learn = $gen->create_course();
        $gen->enrol_user($teacher->id, $teach->id, 'editingteacher');
        $gen->enrol_user($teacher->id, $learn->id, 'student');
        $grading = $gen->create_module('assign', ['course' => $teach->id, 'gradingduedate' => $at]);
        $gen->create_module('assign', ['course' => $teach->id, 'duedate' => $at + HOURSECS]);
        $gen->create_module('assign', [
            'course' => $learn->id,
            'duedate' => $at + 2 * HOURSECS,
            'assignsubmission_onlinetext_enabled' => 1,
        ]);
        $this->course_event((int) $learn->id, $at + 3 * HOURSECS);
        foreach ([1, 2] as $i) {
            $student = $gen->create_user();
            $gen->enrol_user($student->id, $teach->id, 'student');
            $this->submission((int) $grading->id, (int) $student->id, $at - $i * DAYSECS);
        }

        return [$teacher, $teach, $learn, $at];
    }

    /**
     * Noon, three days ahead, in the user's timezone: three instants an hour apart stay on one day.
     *
     * @return int
     */
    private function noon_in_three_days(): int {
        $tz = \core_date::get_user_timezone_object();

        return (new \DateTimeImmutable('@' . time()))->setTimezone($tz)->setTime(12, 0)->modify('+3 days')->getTimestamp();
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
     * @return int The event id.
     */
    private function course_event(int $courseid, int $timestart): int {
        $event = \calendar_event::create((object) [
            'name' => 'Day event ' . $timestart,
            'description' => '',
            'format' => FORMAT_HTML,
            'eventtype' => 'course',
            'courseid' => $courseid,
            'groupid' => 0,
            'userid' => 0,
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
     * No field of an item is raw HTML: every value the day and Up next return is checked text, a URL or a number.
     *
     * A PARAM_RAW field crosses the service unchecked and the client would have to trust it; the
     * allowlist is the builders' side of the same rule. Control: the structure has fields to walk.
     *
     * @return void
     */
    public function test_no_item_field_is_raw_html(): void {
        $types = [];
        $walk = function (\core_external\external_description $description, string $path) use (&$walk, &$types): void {
            if ($description instanceof \core_external\external_value) {
                $types[$path] = $description->type;
            } else if ($description instanceof \core_external\external_single_structure) {
                foreach ($description->keys as $key => $child) {
                    $walk($child, $path . '/' . $key);
                }
            } else if ($description instanceof \core_external\external_multiple_structure) {
                $walk($description->content, $path . '/*');
            }
        };
        $walk(get_day::item_structure(), '');

        $this->assertArrayHasKey('/name', $types);
        $this->assertSame([], array_keys(array_filter($types, fn(string $type): bool => $type === PARAM_RAW)));
        $this->assertNotContains('formattedtime', day::ALLOWLIST);
    }

    /**
     * Both views return the day's items with exactly the allowlist, and the kinds agree with the strip.
     *
     * The teaching day holds grading work (core's Grade action and the two submissions waiting)
     * and the class's deadline; the learning day the user's own deadline and the course event.
     * For each view the number of items of each kind equals the strip's counter of that kind for
     * the day (service against service), and neither list is empty (the control that the
     * comparison compares something).
     *
     * @return void
     */
    public function test_each_view_returns_its_items_and_they_agree_with_the_strip(): void {
        [$teacher, $teach, $learn, $at] = $this->fixture();
        $this->setUser($teacher);
        $date = strip::local_day($at, \core_date::get_user_timezone_object());
        $_POST['sesskey'] = sesskey();
        $strip = external_api::clean_returnvalue(get_strip::execute_returns(), get_strip::execute());

        foreach ([['learning', strip::KINDS], ['teaching', strip::TEACHING_KINDS]] as [$view, $kinds]) {
            $data = $this->call($date, $view);

            $this->assertSame(['date', 'view', 'items', 'truncated'], array_keys($data));
            $this->assertSame([$date, $view, false], [$data['date'], $data['view'], $data['truncated']]);
            $this->assertNotSame([], $data['items'], $view);
            $counts = array_count_values(array_column($data['items'], 'kind'));
            $stripday = array_column($strip['views'][$view]['days'], null, 'date')[$date];
            foreach ($kinds as $kind) {
                $this->assertSame($stripday[$kind], $counts[$kind] ?? 0, "{$view} {$kind}");
            }
            foreach ($data['items'] as $item) {
                $this->assertSame(day::ALLOWLIST, array_keys($item));
            }
        }

        $teaching = array_column($this->call($date, 'teaching')['items'], null, 'kind');
        $this->assertSame((int) $teach->id, $teaching['grade']['courseid']);
        $this->assertSame(2, $teaching['grade']['action']['itemcount']);
        $this->assertSame(get_string('cal_act_grade', 'block_compass'), $teaching['grade']['action']['name']);
        $learning = array_column($this->call($date, 'learning')['items'], null, 'kind');
        $this->assertSame((int) $learn->id, $learning['graded']['courseid']);
        $this->assertSame([], array_diff(array_keys($learning), ['graded', 'event']));
    }

    /**
     * On a site with formatstringstriptags off, both views still return plain text: an activity's event named with
     * markup does not fail the PARAM_TEXT fields, and a course short name is decoded once.
     *
     * @return void
     */
    public function test_names_are_plain_text_with_formatstringstriptags_off(): void {
        global $DB;

        [$teacher, $teach, $learn, $at] = $this->fixture();
        $DB->set_field('assign', 'name', '<b>Aula</b> 1');
        $DB->set_field('event', 'name', '<b>Aula</b> 1', ['modulename' => 'assign']);
        $DB->set_field('course', 'shortname', 'P&amp;D', ['id' => $teach->id]);
        $DB->set_field('course', 'shortname', '<i>R&D</i>', ['id' => $learn->id]);
        rebuild_course_cache((int) $teach->id, true);
        rebuild_course_cache((int) $learn->id, true);
        set_config('formatstringstriptags', 0);
        \core\di::reset_container();

        $this->setUser($teacher);
        $date = strip::local_day($at, \core_date::get_user_timezone_object());

        foreach (['learning' => 'R&D', 'teaching' => 'P&D'] as $view => $shortname) {
            $items = $this->call($date, $view)['items'];
            $activities = array_filter($items, fn(array $item): bool => $item['modulename'] === 'assign');
            $this->assertNotSame([], $activities, $view);
            foreach ($activities as $item) {
                $this->assertSame('Aula 1', $item['name'], $view);
                $this->assertSame($shortname, $item['courseshortname'], $view);
            }
        }
    }

    /**
     * An item says when its course is one the user starred (the mockup's "Starred course" badge).
     *
     * The learning course is starred through core's favourites service before the inventory is
     * first read, so the strip's sets carry the flag; the teaching course is not starred and is the
     * control. The flag is the inventory's ISFAVOURITE, the fact the strip already weighs, so the
     * item costs no read for it.
     *
     * @return void
     */
    public function test_an_item_of_a_starred_course_says_so(): void {
        [$teacher, $teach, $learn, $at] = $this->fixture();
        $this->setUser($teacher);
        $usercontext = \core\context\user::instance((int) $teacher->id);
        \core_favourites\service_factory::get_service_for_user_context($usercontext)->create_favourite(
            'core_course',
            'courses',
            (int) $learn->id,
            \core\context\course::instance((int) $learn->id)
        );
        $date = strip::local_day($at, \core_date::get_user_timezone_object());

        $learning = $this->call($date, 'learning')['items'];
        $teaching = $this->call($date, 'teaching')['items'];

        $this->assertNotSame([], $learning);
        $this->assertNotSame([], $teaching);
        foreach ($learning as $item) {
            $this->assertSame((int) $learn->id === $item['courseid'], $item['starred'], $item['name']);
        }
        $this->assertContains(true, array_column($learning, 'starred'), 'the starred course\'s deadline says so');
        foreach ($teaching as $item) {
            $this->assertSame((int) $teach->id, $item['courseid']);
            $this->assertFalse($item['starred'], 'the control: a course not starred');
        }
    }

    /**
     * A date outside the window, a date that is not a day and a view outside the vocabulary are invalid parameters.
     *
     * The last case, a day of the window in a known view, is the control that the service answers.
     *
     * @return void
     */
    public function test_a_date_outside_the_window_and_a_bad_view_are_invalid_parameters(): void {
        [$teacher] = $this->fixture();
        $this->setUser($teacher);
        $tz = \core_date::get_user_timezone_object();
        $window = strip::window(time(), $tz);
        $before = (new \DateTimeImmutable($window['firstday'], $tz))->modify('-1 day')->format('Y-m-d');
        $after = (new \DateTimeImmutable($window['lastday'], $tz))->modify('+1 day')->format('Y-m-d');

        $refused = [
            [$before, 'learning'],
            [$after, 'teaching'],
            ['2026-02-30', 'learning'],
            ['today', 'learning'],
            [$window['today'], 'other'],
        ];
        foreach ($refused as [$date, $view]) {
            $result = $this->raw('block_compass_get_day', ['date' => $date, 'view' => $view]);
            $this->assertTrue($result['error'], "{$date} {$view}");
            $this->assertSame('invalidparameter', $result['exception']->errorcode, "{$date} {$view}");
        }

        $this->assertSame([$window['lastday'], 'learning', []], array_values(array_diff_key(
            $this->call($window['lastday'], 'learning'),
            ['truncated' => 1]
        )));
    }

    /**
     * With the setting off the answer is the empty day, whatever was asked, and it costs no read.
     *
     * The off site answers before it validates the date and the view, so a request with a bad view
     * is not an error there. The second call is measured, with the setting and the user context
     * warm; the strip's cache layer stays untouched.
     *
     * @return void
     */
    public function test_disabled_returns_an_empty_day_without_a_read(): void {
        [$teacher] = $this->fixture();
        $this->setUser($teacher);
        set_config('calendar_enabled', 0, 'block_compass');
        $today = strip::window(time(), \core_date::get_user_timezone_object())['today'];

        $data = $this->call($today, 'other');

        $this->assertSame([$today, 'other', [], false], [$data['date'], $data['view'], $data['items'], $data['truncated']]);
        $meter = budget::start();
        get_day::execute($today, 'learning');
        $this->assertSame(0, $meter->reads(), 'An off calendar must cost no read.');
        $this->assertFalse(\block_compass\local\calendar_cache::get((int) $teacher->id), 'It must not build the entry.');
    }

    /**
     * Guests are refused, in either state of the setting.
     *
     * @param bool $enabled Whether the calendar is on.
     * @return void
     */
    #[DataProvider('setting_provider')]
    public function test_guests_are_refused(bool $enabled): void {
        set_config('calendar_enabled', (int) $enabled, 'block_compass');
        $this->setGuestUser();

        $this->expectException(\moodle_exception::class);
        get_day::execute(date('Y-m-d'), 'learning');
    }

    /**
     * The two states of the setting.
     *
     * @return array Name => [enabled].
     */
    public static function setting_provider(): array {
        return ['on' => [true], 'off' => [false]];
    }

    /**
     * An enrolment that ends with no write refuses the entry at its timeend: the stored day and a new one
     * name nothing of that course any more (audit 2026-12-06, F-01).
     *
     * Core's manual enrolment keeps the row past its timeend (expiredaction KEEP) and writes nothing then, so
     * the inventory stamp does not move and strip::revalidated() cannot see it; core's calendar vault does not
     * ask about enrolment. The control is the same day opened while the enrolment ran, which lists both
     * courses' events and records the timeend as the entry's until; the second course, enrolled with no end,
     * stays after it. The stamp read before and after is the convenient fact, unchanged.
     *
     * @return void
     */
    public function test_an_enrolment_that_ends_refuses_the_entry_and_its_stored_days(): void {
        $gen = $this->getDataGenerator();
        $at = $this->noon_in_three_days();
        $learner = $gen->create_user();
        $ending = $gen->create_course();
        $staying = $gen->create_course();
        $this->course_event((int) $ending->id, $at);
        $this->course_event((int) $staying->id, $at + HOURSECS);
        $nextday = $this->course_event((int) $ending->id, $at + DAYSECS);
        $gen->enrol_user($learner->id, $staying->id, 'student');
        $timeend = time() + 4;
        $gen->enrol_user($learner->id, $ending->id, 'student', 'manual', 0, $timeend);
        $this->setUser($learner);
        $tz = \core_date::get_user_timezone_object();
        $date = strip::local_day($at, $tz);
        $stamp = inventory::stamp((int) $learner->id);

        $this->assertSame(
            [(int) $ending->id, (int) $staying->id],
            array_column($this->call($date, 'learning')['items'], 'courseid'),
            'Control: while the enrolment runs, the day lists both courses.'
        );
        $this->assertSame($timeend, calendar_cache::get((int) $learner->id)['until']);

        while (time() < $timeend) {
            $this->waitForSecond();
        }

        $this->assertSame($stamp, inventory::stamp((int) $learner->id), 'Nothing was written when the enrolment ended.');
        $this->assertSame(
            [(int) $staying->id],
            array_column($this->call($date, 'learning')['items'], 'courseid'),
            'The stored day went with the entry.'
        );
        $later = $this->call(strip::local_day($at + DAYSECS, $tz), 'learning')['items'];
        $this->assertNotContains($nextday, array_column($later, 'id'), 'A new day does not list the ended course either.');
    }

    /**
     * A day stored before an enrolment method was disabled lists nothing of its course when it is reopened,
     * in either view.
     *
     * Disabling a method names no user (enrol_instance_updated), so nothing drops the entry: asserted. Only
     * the inventory stamp moves (enrol.timemodified), and a reopened day asks it as a new one does. The
     * controls: the same day before, listing both courses, and the other course's event after.
     *
     * @return void
     */
    public function test_a_stored_day_lists_no_course_whose_enrolment_method_was_disabled(): void {
        global $DB;

        $gen = $this->getDataGenerator();
        $at = $this->noon_in_three_days();
        foreach (['learning' => 'student', 'teaching' => 'editingteacher'] as $view => $role) {
            $user = $gen->create_user();
            $closed = $gen->create_course();
            $kept = $gen->create_course();
            foreach ([$closed, $kept] as $offset => $course) {
                $gen->enrol_user($user->id, $course->id, $role);
                $this->course_event((int) $course->id, $at + $offset * HOURSECS);
            }
            $instance = $DB->get_record('enrol', ['courseid' => $closed->id, 'enrol' => 'manual'], '*', MUST_EXIST);
            // The stamp counts in seconds: the method's last change is put behind the one made below.
            $DB->set_field('enrol', 'timemodified', time() - HOURSECS, ['courseid' => $closed->id]);
            $DB->set_field('enrol', 'timemodified', time() - HOURSECS, ['courseid' => $kept->id]);
            $this->setUser($user);
            $date = strip::local_day($at, \core_date::get_user_timezone_object());

            $this->assertSame(
                [(int) $closed->id, (int) $kept->id],
                array_column($this->call($date, $view)['items'], 'courseid'),
                "Control: before, the {$view} day lists both courses."
            );

            enrol_get_plugin('manual')->update_status($instance, ENROL_INSTANCE_DISABLED);
            $stored = calendar_cache::get((int) $user->id);
            $this->assertArrayHasKey(calendar_cache::day_key($view, $date), $stored['days'], 'No event dropped the stored day.');

            $this->assertSame(
                [(int) $kept->id],
                array_column($this->call($date, $view)['items'], 'courseid'),
                "The reopened {$view} day names the course whose method is disabled."
            );
        }
    }

    /**
     * A course hidden after the entry was built is named by no day: neither the day stored before the hide nor a
     * new one (F-01). Core's course_updated drops the course layer's entry, never the user's strip entry (ADR-001).
     *
     * The control is the same day opened before the hide, listing both courses; after the hide the entry and its
     * stored day are still cached (the convenient fact: nothing dropped them), and the visible course's events stay.
     *
     * @return void
     */
    public function test_a_course_hidden_since_the_build_is_named_by_no_day(): void {
        global $CFG;

        require_once($CFG->dirroot . '/course/lib.php');
        // Observers run after the commit; the test transaction would hold course_updated back.
        $this->preventResetByRollback();
        $gen = $this->getDataGenerator();
        $at = $this->noon_in_three_days();
        $learner = $gen->create_user();
        $hidden = $gen->create_course();
        $kept = $gen->create_course();
        $gen->enrol_user($learner->id, $hidden->id, 'student');
        $gen->enrol_user($learner->id, $kept->id, 'student');
        $this->course_event((int) $hidden->id, $at);
        $this->course_event((int) $kept->id, $at + HOURSECS);
        $this->course_event((int) $hidden->id, $at + DAYSECS);
        $this->course_event((int) $kept->id, $at + DAYSECS + HOURSECS);
        $this->setUser($learner);
        $tz = \core_date::get_user_timezone_object();
        $date = strip::local_day($at, $tz);
        $next = strip::local_day($at + DAYSECS, $tz);
        $stamp = inventory::stamp((int) $learner->id);

        $this->assertSame(
            [(int) $hidden->id, (int) $kept->id],
            array_column($this->call($date, 'learning')['items'], 'courseid'),
            'Control: before the hide, the day lists both courses.'
        );

        $this->setAdminUser();
        course_change_visibility((int) $hidden->id, false);
        $this->setUser($learner);
        $this->getDataGenerator()->get_plugin_generator('block_compass')->simulate_new_request();

        $this->assertSame($stamp, inventory::stamp((int) $learner->id), 'The hide moved no enrolment: no rebuild.');
        $entry = calendar_cache::get((int) $learner->id);
        $this->assertNotFalse($entry, 'The entry built before the hide is still cached.');
        $stored = $entry['days'][calendar_cache::day_key('learning', $date)]['items'];
        $this->assertContains((int) $hidden->id, array_column($stored, 'courseid'), 'Its stored day still holds the item.');
        $this->assertSame([(int) $kept->id], array_column($this->call($date, 'learning')['items'], 'courseid'));
        $this->assertSame([(int) $kept->id], array_column($this->call($next, 'learning')['items'], 'courseid'));
    }

    /**
     * A role override made after a teaching day was stored refuses the entry: the day no longer lists the
     * deadline the teacher may no longer view (F-02).
     *
     * mod/assign:view prohibited for the teacher's role at the class deadline's module, through core's
     * assign_capability(), which raises capability_assigned and names no user. The convenient fact: the stored
     * day is still in the entry (no event about the teacher dropped it). The control in the same answer: the
     * grading item of the other assignment of the course, which the override does not touch, stays.
     *
     * @return void
     */
    public function test_a_role_override_refuses_a_stored_teaching_day(): void {
        global $DB;

        $this->preventResetByRollback();
        [$teacher, $teach, , $at] = $this->fixture();
        $this->setUser($teacher);
        $date = strip::local_day($at, \core_date::get_user_timezone_object());
        $kinds = array_column($this->call($date, 'teaching')['items'], 'kind');
        $this->assertSame(['grade', 'class'], $kinds, 'Control: both teaching items before the override.');

        $instance = $DB->get_field('assign', 'id', ['course' => $teach->id, 'duedate' => $at + HOURSECS], MUST_EXIST);
        $cm = get_coursemodule_from_instance('assign', $instance, $teach->id, false, MUST_EXIST);
        $this->getDataGenerator()->get_plugin_generator('block_compass')->simulate_new_request();
        assign_capability(
            'mod/assign:view',
            CAP_PROHIBIT,
            (int) $DB->get_field('role', 'id', ['shortname' => 'editingteacher'], MUST_EXIST),
            \core\context\module::instance((int) $cm->id)->id
        );
        accesslib_clear_all_caches_for_unit_testing();

        $entry = calendar_cache::get((int) $teacher->id);
        $this->assertArrayHasKey(calendar_cache::day_key('teaching', $date), $entry['days'], 'The stored day survived.');
        $this->assertSame(['grade'], array_column($this->call($date, 'teaching')['items'], 'kind'));
    }

    /**
     * A category event is listed, and counted, only where the viewer may list the category's courses (F-03).
     *
     * Core's calendar shows a category event through can_view_category(): viewcourselist at the category, besides
     * its visibility. The statement asked visible alone. Two visible categories, a course taught in each and an
     * event in each; the authenticated role is refused viewcourselist at one. The other category's event is the
     * control, in the same answer and the same count. Two doors of strip::collect(): the teaching day and the
     * closed strip's counts.
     *
     * @return void
     */
    public function test_a_category_event_needs_the_category_listable(): void {
        global $CFG, $DB;

        set_config('calendar_sources', 'deadlines,course,group,site,category', 'block_compass');
        $gen = $this->getDataGenerator();
        $at = $this->noon_in_three_days();
        $open = $gen->create_category();
        $closed = $gen->create_category();
        $teacher = $gen->create_user();
        foreach ([$open, $closed] as $category) {
            $course = $gen->create_course(['category' => $category->id]);
            $gen->enrol_user($teacher->id, $course->id, 'editingteacher');
        }
        $shown = $this->category_event((int) $open->id, $at);
        $refused = $this->category_event((int) $closed->id, $at + HOURSECS);
        assign_capability(
            'moodle/category:viewcourselist',
            CAP_PROHIBIT,
            (int) $CFG->defaultuserroleid,
            \core\context\coursecat::instance((int) $closed->id)->id
        );
        accesslib_clear_all_caches_for_unit_testing();
        $this->setUser($teacher);
        $visible = (int) $DB->get_field('course_categories', 'visible', ['id' => $closed->id]);
        $this->assertSame(1, $visible, 'Visible: the statement admits it.');
        $date = strip::local_day($at, \core_date::get_user_timezone_object());

        $ids = array_column($this->call($date, 'teaching')['items'], 'id');
        $this->assertContains($shown, $ids, 'Control: the listable category\'s event.');
        $this->assertNotContains($refused, $ids);

        $result = $this->raw('block_compass_get_strip_counts', []);
        $this->assertFalse($result['error'], json_encode($result['exception'] ?? null));
        $counts = external_api::clean_returnvalue(get_strip_counts::execute_returns(), $result['data']);
        $total = array_sum(array_column($counts['views']['teaching']['periods'], 'count'));
        $this->assertSame(1, $total, 'The count holds the listable category\'s event alone.');
    }

    /**
     * A category hidden after a day was stored lists none of its events when the day is reopened, in either view
     * (re-audit 2026-12-07, R-02).
     *
     * Core's course_category_updated drops the category layer's entry, never the user's strip entry (ADR-001),
     * and a category event carries no course, so the course rule of a stored day never reached it. Two
     * categories, a course taught and a course learnt in each, an event in each. The convenient fact: after the
     * hide the entry and its stored day are still cached and still hold the event, before and after the
     * reopen (no rebuild happened). The control, in the same answer: the other category's event.
     *
     * @return void
     */
    public function test_a_category_hidden_since_a_day_was_stored_lists_none_of_its_events(): void {
        $this->preventResetByRollback();
        [$learner, $closing, $open, $date] = $this->category_fixture();

        $this->setAdminUser();
        \core_course_category::get((int) $closing['category'], MUST_EXIST, true)->hide();
        $this->setUser($learner);
        $this->getDataGenerator()->get_plugin_generator('block_compass')->simulate_new_request();

        $this->assert_category_dropped((int) $learner->id, $date, $closing['event'], $open['event']);
    }

    /**
     * A viewer refused moodle/category:viewcourselist at a category after a day was stored no longer sees its
     * events there when the day is reopened, in either view (re-audit 2026-12-07, R-02).
     *
     * The override moves the capability generation, which refuses the whole entry; that write is put back here,
     * as a change in the cooldown second after another write leaves it ({@see capability_generation}), so only
     * the stored day's own filter, {@see day::shown()}, can drop the event. Convenient facts: the category is
     * still visible and the stored day still holds the event after the reopen. Control in the same answer: the
     * other category's event.
     *
     * @return void
     */
    public function test_a_category_no_longer_listable_since_a_day_was_stored_lists_none_of_its_events(): void {
        global $CFG, $DB;

        // The capability observer runs after the commit; the test transaction would hold it back.
        $this->preventResetByRollback();
        [$learner, $closing, $open, $date] = $this->category_fixture();
        $this->getDataGenerator()->get_plugin_generator('block_compass')->simulate_new_request();
        $generation = \block_compass\local\capability_generation::current();
        assign_capability(
            'moodle/category:viewcourselist',
            CAP_PROHIBIT,
            (int) $CFG->defaultuserroleid,
            \core\context\coursecat::instance((int) $closing['category'])->id
        );
        $this->assertNotSame($generation, \block_compass\local\capability_generation::current(), 'The override moved it.');
        set_config(\block_compass\local\capability_generation::NAME, $generation, 'block_compass');
        accesslib_clear_all_caches_for_unit_testing();
        $this->getDataGenerator()->get_plugin_generator('block_compass')->simulate_new_request();
        $this->assertSame(1, (int) $DB->get_field('course_categories', 'visible', ['id' => $closing['category']]));

        $this->assert_category_dropped((int) $learner->id, $date, $closing['event'], $open['event']);
    }

    /**
     * Two categories, each with a course the user teaches, a course they learn and a category event on one day;
     * the day opened in both views while both categories are listable, and stored.
     *
     * Asserts the control: each view lists both events, the answer carries no internal member, and the stored
     * day records each event's category under day::CATEGORIES.
     *
     * @return array The user, the closing category's [category, event], the open one's, and the day.
     */
    private function category_fixture(): array {
        global $PAGE, $USER;

        set_config('calendar_sources', 'deadlines,course,group,site,category', 'block_compass');
        $gen = $this->getDataGenerator();
        $at = $this->noon_in_three_days();
        $user = $gen->create_user();
        $made = [];
        foreach (['closing' => 0, 'open' => HOURSECS] as $name => $offset) {
            $category = $gen->create_category();
            foreach (['editingteacher', 'student'] as $role) {
                $gen->enrol_user($user->id, $gen->create_course(['category' => $category->id])->id, $role);
            }
            $made[$name] = [
                'category' => (int) $category->id,
                'event' => $this->category_event((int) $category->id, $at + $offset),
            ];
        }
        $this->setUser($user);
        $tz = \core_date::get_user_timezone_object();
        $date = strip::local_day($at, $tz);
        $PAGE->set_context(\core\context\system::instance());
        foreach (strip::VIEWS as $view) {
            // Opened through the domain first, so the fresh day's own answer is seen whole; then reopened by the service.
            $output = $PAGE->get_renderer('core');
            $fresh = day::get((int) $USER->id, $date, $view, time(), (int) $USER->currentlogin, $tz, $output);
            $this->assertArrayNotHasKey(day::CATEGORIES, $fresh, "{$view}: a fresh day carries no internal member.");
            $data = $this->call($date, $view);
            $this->assertSame(['date', 'view', 'items', 'truncated'], array_keys($data));
            $ids = array_column($data['items'], 'id');
            $this->assertContains($made['closing']['event'], $ids, "Control: {$view} lists the event before the change.");
            $this->assertContains($made['open']['event'], $ids, $view);
            $stored = calendar_cache::get((int) $USER->id)['days'][calendar_cache::day_key($view, $date)];
            $this->assertSame($made['closing']['category'], $stored[day::CATEGORIES][$made['closing']['event']], $view);
            $this->assertSame($made['open']['category'], $stored[day::CATEGORIES][$made['open']['event']], $view);
        }

        return [$user, $made['closing'], $made['open'], $date];
    }

    /**
     * Reopen the day in both views: the closing category's event is gone from the answer though the stored day
     * still holds it; the open category's stays; neither the service nor day::get() returns the internal member.
     *
     * @param int $userid The viewer, the current user.
     * @param string $date The day.
     * @param int $closed The event of the category no longer listable.
     * @param int $kept The event of the category still listable.
     * @return void
     */
    private function assert_category_dropped(int $userid, string $date, int $closed, int $kept): void {
        global $USER;

        $tz = \core_date::get_user_timezone_object();
        foreach (strip::VIEWS as $view) {
            $key = calendar_cache::day_key($view, $date);
            $this->assertArrayHasKey($key, calendar_cache::get($userid)['days'], "{$view}: the stored day survived.");

            $ids = array_column($this->call($date, $view)['items'], 'id');
            $norenderer = fn() => $this->fail('A reopened day asks for no renderer.');
            $direct = day::get($userid, $date, $view, time(), (int) $USER->currentlogin, $tz, $norenderer);

            $this->assertContains($kept, $ids, "Control: {$view} keeps the listable category's event.");
            $this->assertNotContains($closed, $ids, $view);
            $this->assertSame($ids, array_column($direct['items'], 'id'), $view);
            $this->assertArrayNotHasKey(day::CATEGORIES, $direct, $view);
            $stored = calendar_cache::get($userid)['days'][$key];
            $this->assertContains($closed, array_column($stored['items'], 'id'), "{$view}: reopened, not rebuilt.");
        }
    }

    /**
     * A category event created the way core's tests create one.
     *
     * @param int $categoryid The category.
     * @param int $timestart When.
     * @return int The event id.
     */
    private function category_event(int $categoryid, int $timestart): int {
        $event = \calendar_event::create((object) [
            'name' => 'Category event ' . $timestart,
            'description' => '',
            'format' => FORMAT_HTML,
            'eventtype' => 'category',
            'categoryid' => $categoryid,
            'courseid' => 0,
            'groupid' => 0,
            'userid' => 2,
            'modulename' => '',
            'instance' => 0,
            'type' => CALENDAR_EVENT_TYPE_STANDARD,
            'timestart' => $timestart,
            'timeduration' => 0,
            'timesort' => $timestart,
        ], false);

        return (int) $event->id;
    }
}
