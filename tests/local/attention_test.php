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
 * Tests for the tier 1 queries.
 *
 * @package    block_compass
 * @category   test
 * @copyright  2026 Anderson Blaine
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace block_compass\local;

use advanced_testcase;
use core\context\system as context_system;
use PHPUnit\Framework\Attributes\CoversClass;
use stdClass;

/**
 * One test per rule of the tier 1 strips and counts.
 *
 * Every fixture is expressed against a fixed instant passed to the constructor,
 * never against time(), and every test carries a control the rule must leave
 * alone: a course identical to the excluded one but for the single attribute
 * under test. Without that control an exclusion test passes when the query
 * returns nothing at all.
 *
 * attention reads no globals of its own — the user, the instant, the strip size
 * and the window are all constructor arguments — so these tests deliberately do
 * not log anybody in. That also keeps get_user_preferences() reading the
 * database rather than the $USER copy, which matters where a test writes
 * preferences directly.
 *
 * @package    block_compass
 * @category   test
 * @copyright  2026 Anderson Blaine
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[CoversClass(attention::class)]
final class attention_test extends advanced_testcase {
    /** @var int The instant every fixture is expressed against: 2026-01-01 00:00:00 UTC. */
    private const NOW = 1767225600;

    /** @var int The fixture user. */
    private int $userid;

    /** @var \block_compass_generator The plugin's fixture helpers. */
    private $plugingen;

    /** @var int Counter making each generated course's shortname unique. */
    private int $coursecount = 0;

    /**
     * A fresh user and the plugin generator.
     *
     * @return void
     */
    protected function setUp(): void {
        parent::setUp();
        $this->resetAfterTest();
        $this->userid = (int) $this->getDataGenerator()->create_user()->id;
        $this->plugingen = $this->getDataGenerator()->get_plugin_generator('block_compass');
    }

    /**
     * A course with a controlled full name, so ORDER BY fullname is deterministic.
     *
     * @param string $fullname The full name.
     * @param array $extra Extra course fields, overriding the defaults.
     * @return stdClass The course record.
     */
    private function course(string $fullname, array $extra = []): stdClass {
        $this->coursecount++;

        return $this->getDataGenerator()->create_course($extra + [
            'fullname' => $fullname,
            'shortname' => 'compass' . $this->coursecount,
        ]);
    }

    /**
     * Build tier 1 for the fixture user at the fixed instant.
     *
     * @param int $max Cards per strip.
     * @param int $newdays Days of the "new" window.
     * @param bool $pending Whether applications awaiting approval are counted.
     * @return array attention::build()'s result.
     */
    private function build(int $max = 3, int $newdays = 30, bool $pending = false): array {
        return (new attention($this->userid, self::NOW, $max, $newdays, $pending))->build();
    }

    /**
     * The course ids of a strip, in the order the strip returns them.
     *
     * @param array $rows Rows keyed by course id.
     * @return int[]
     */
    private function ids(array $rows): array {
        return array_map('intval', array_keys($rows));
    }

    /**
     * Continue is the most recently accessed courses, capped at max, minus the completed ones.
     *
     * Controls: "Twin" differs from "Completed" only by the {course_completions} row,
     * and "Oldest" differs from the others only by being one place past the cap.
     *
     * @return void
     */
    public function test_continue_is_ordered_by_last_access_capped_and_free_of_completed_courses(): void {
        $completed = $this->course('Completed course');
        $twin = $this->course('Twin course');
        $recent = $this->course('Recent course');
        $older = $this->course('Older course');
        $oldest = $this->course('Oldest course');
        $accesses = [
            [$completed, 30 * MINSECS],
            [$twin, 31 * MINSECS],
            [$recent, HOURSECS],
            [$older, 2 * HOURSECS],
            [$oldest, 3 * HOURSECS],
        ];
        foreach ($accesses as [$course, $ago]) {
            $this->plugingen->enrol_at($this->userid, (int) $course->id, self::NOW - 200 * DAYSECS);
            $this->plugingen->access_at($this->userid, (int) $course->id, self::NOW - $ago);
        }
        $this->plugingen->complete_at($this->userid, (int) $completed->id, self::NOW - DAYSECS);

        $tier = $this->build(3);

        $expected = [(int) $twin->id, (int) $recent->id, (int) $older->id];
        $this->assertSame($expected, $this->ids($tier['continue']));
        $this->assertArrayNotHasKey((int) $completed->id, $tier['continue']);
        $this->assertArrayNotHasKey((int) $oldest->id, $tier['continue']);
        // Completion leaves Continue only; the course is still an active enrolment.
        $this->assertSame(5, $tier['counts']['total']);
    }

    /**
     * Continue and New stay exclusive between themselves; the favourites strip lists every
     * favourite, the ones already shown in Continue or New included.
     *
     * Two controls. A favourite that sits in neither Continue nor New ("CCC") must appear exactly
     * once, in the favourites strip, so the test is not satisfied by a strip that merely copies
     * the other two. And the strip is capped at max and backfills in name order: with max = 3 and
     * five favourites, the three first names are shown and two are left for the heading link.
     *
     * @return void
     */
    public function test_continue_and_new_stay_exclusive_and_the_favourites_strip_lists_every_favourite(): void {
        $continue = $this->course('AAA continue and starred');
        $new = $this->course('BBB new and starred');
        $first = $this->course('CCC starred one');
        $second = $this->course('DDD starred two');
        $third = $this->course('EEE starred three');
        foreach ([$continue, $first, $second, $third] as $course) {
            $this->plugingen->enrol_at($this->userid, (int) $course->id, self::NOW - 200 * DAYSECS);
        }
        $this->plugingen->enrol_at($this->userid, (int) $new->id, self::NOW - 2 * DAYSECS);
        $this->plugingen->access_at($this->userid, (int) $continue->id, self::NOW - HOURSECS);
        foreach ([$continue, $new, $first, $second, $third] as $course) {
            $this->plugingen->favourite($this->userid, (int) $course->id);
        }

        $tier = $this->build(3);

        $this->assertSame([(int) $continue->id], $this->ids($tier['continue']));
        $this->assertSame([(int) $new->id], $this->ids($tier['new']));
        // Repetition is deliberate: the two courses shown above are favourites and are listed here too.
        $this->assertSame([(int) $continue->id, (int) $new->id, (int) $first->id], $this->ids($tier['favourites']));
        $this->assertArrayNotHasKey((int) $first->id, $tier['continue']);
        $this->assertArrayNotHasKey((int) $first->id, $tier['new']);
        // The star is lit wherever the course is drawn.
        $this->assertSame(1, (int) $tier['continue'][(int) $continue->id]->isfavourite);
        $this->assertSame(1, (int) $tier['new'][(int) $new->id]->isfavourite);
        $this->assertSame(1, (int) $tier['favourites'][(int) $continue->id]->isfavourite);
        // The counts are the true totals and do not move with the strips: five favourites, three shown.
        $this->assertSame(
            ['total' => 5, 'new' => 1, 'favourites' => 5, 'pending' => 0, 'scheduled' => 0, 'locked' => 0],
            $tier['counts']
        );

        // The strip hides only when there is no favourite at all: a smaller cap still lists.
        $this->assertSame([(int) $continue->id], $this->ids($this->build(1)['favourites']));
    }

    /**
     * The count of enrolment applications awaiting approval is enrol_apply's own rule and it
     * leaves the three other counts alone.
     *
     * Counted: an application as submitted, at ENROL_USER_SUSPENDED — what apply() writes and
     * where every application stays until a manager acts — and one deferred to the waiting list
     * (status 2). Not counted: an apply row whose period has passed (the re-suspended,
     * once-approved enrolment), a suspended row on another method, an active row on an apply
     * instance (a course the learner can enter), a course where an active manual enrolment sits
     * beside a pending application (the active enrolment wins), and an archived course's
     * application. The control that stops the test being vacuous: total, new and favourites are
     * identical with the feature on and off, because the count rides in a statement of its own
     * (attention::situations()) and not in the counts aggregate.
     *
     * @return void
     */
    public function test_the_pending_count_is_enrol_applys_rule_and_leaves_the_other_counts_alone(): void {
        $submitted = $this->course('Submitted application');
        $deferred = $this->course('Deferred application');
        $expired = $this->course('Expired application');
        $manual = $this->course('Suspended manual enrolment');
        $approved = $this->course('Approved application');
        $both = $this->course('Active and applied');
        $archived = $this->course('Archived application');
        $control = $this->course('Fresh control');
        $this->plugingen->apply_at($this->userid, (int) $submitted->id, self::NOW - DAYSECS);
        $this->plugingen->apply_at($this->userid, (int) $deferred->id, self::NOW - DAYSECS, 2);
        $this->plugingen->apply_at(
            $this->userid,
            (int) $expired->id,
            self::NOW - 100 * DAYSECS,
            ENROL_USER_SUSPENDED,
            self::NOW - DAYSECS
        );
        $this->plugingen->enrol_at($this->userid, (int) $manual->id, self::NOW - DAYSECS, 'manual', ENROL_USER_SUSPENDED);
        $this->plugingen->apply_at($this->userid, (int) $approved->id, self::NOW - DAYSECS, ENROL_USER_ACTIVE);
        $this->plugingen->enrol_at($this->userid, (int) $both->id, self::NOW - 2 * DAYSECS);
        $this->plugingen->apply_at($this->userid, (int) $both->id, self::NOW - DAYSECS);
        $this->plugingen->apply_at($this->userid, (int) $archived->id, self::NOW - DAYSECS);
        $this->plugingen->hide($this->userid, (int) $archived->id);
        $this->plugingen->enrol_at($this->userid, (int) $control->id, self::NOW - 2 * DAYSECS);
        $this->plugingen->favourite($this->userid, (int) $control->id);

        $on = $this->build(5, 30, true);
        $off = $this->build(5, 30, false);

        $this->assertSame(2, $on['counts']['pending'], 'the submitted and the deferred application, and nothing else');
        $this->assertSame(0, $off['counts']['pending'], 'the feature off reports none');
        // The control: the three other counts are the same statement's, and do not move.
        $this->assertSame(['total' => 3, 'new' => 3, 'favourites' => 1], array_slice($on['counts'], 0, 3));
        $this->assertSame(array_slice($on['counts'], 0, 3), array_slice($off['counts'], 0, 3));
        // An application is not an active enrolment: it is in no strip.
        $expected = [(int) $approved->id, (int) $both->id, (int) $control->id];
        sort($expected);
        $shown = $this->ids($on['new']);
        sort($shown);
        $this->assertSame($expected, $shown);
        $this->assertSame([], $this->ids($on['continue']));
    }

    /**
     * The two notice counts cost one read, the situations statement, and no more.
     *
     * Same protocol as the five-read budget below, with the feature on and a fixture that makes
     * both counts non-zero — a cheap path that skipped the statement would pass a read bound
     * while answering 0.
     *
     * @return void
     */
    public function test_the_notice_counts_cost_one_read(): void {
        $accessed = $this->course('AAA accessed course');
        $applied = $this->course('BBB applied course');
        $this->plugingen->enrol_at($this->userid, (int) $accessed->id, self::NOW - 200 * DAYSECS);
        $this->plugingen->access_at($this->userid, (int) $accessed->id, self::NOW - HOURSECS);
        $this->plugingen->apply_at($this->userid, (int) $applied->id, self::NOW - DAYSECS);
        $later = $this->course('CCC course that starts later');
        $this->plugingen->enrol_at(
            $this->userid,
            (int) $later->id,
            self::NOW - DAYSECS,
            'manual',
            ENROL_USER_ACTIVE,
            self::NOW + DAYSECS
        );
        $attention = new attention($this->userid, self::NOW, 3, 30, true);
        $attention->build();

        $meter = budget::start();
        $tier = $attention->build();
        $reads = $meter->reads();

        $this->assertSame([(int) $accessed->id], $this->ids($tier['continue']));
        $this->assertSame(
            ['total' => 1, 'new' => 0, 'favourites' => 0, 'pending' => 1, 'scheduled' => 1, 'locked' => 0],
            $tier['counts']
        );
        $this->assertSame(5, $reads, "attention::build() with both notice counts cost {$reads} reads; the budget is 5.");
    }

    /**
     * The scheduled count is the provider's rule, one course once, and it leaves every other count alone.
     *
     * Counted: a course whose only enrolment starts later, and one holding a later start beside an
     * application (scheduled outranks pending, so it counts here and not as an application, as
     * tier 3 lists it). Not counted: a later start on a disabled method (none), a suspended later
     * start (suspended), one that ends before it starts (none), a course with an active enrolment
     * beside a later one (the active one wins), an archived one and an invisible one. The control
     * that the count is not vacuous: the same course counted once its start has passed is in
     * total instead, read at that instant.
     *
     * @return void
     */
    public function test_the_scheduled_count_is_the_providers_rule_and_leaves_the_other_counts_alone(): void {
        global $DB;

        $start = self::NOW + 10 * DAYSECS;
        $later = (int) $this->course('Starts later')->id;
        $applied = (int) $this->course('Later and applied')->id;
        $disabled = (int) $this->course('Later on a disabled method')->id;
        $suspended = (int) $this->course('Later and suspended')->id;
        $inverted = (int) $this->course('Ends before it starts')->id;
        $both = (int) $this->course('Active now and later')->id;
        $archived = (int) $this->course('Archived and later')->id;
        $invisible = (int) $this->course('Invisible and later', ['visible' => 0])->id;
        // The application beside a later start: the order the statement reads them in is pinned by
        // test_the_strongest_relationship_wins_whichever_row_is_read_first(), not by row ids here.
        $this->plugingen->apply_at($this->userid, $applied, self::NOW - DAYSECS);
        foreach ([$later, $applied, $disabled, $archived, $invisible] as $courseid) {
            $this->plugingen->enrol_at($this->userid, $courseid, self::NOW - DAYSECS, 'manual', ENROL_USER_ACTIVE, $start);
        }
        $DB->set_field('enrol', 'status', ENROL_INSTANCE_DISABLED, ['courseid' => $disabled, 'enrol' => 'manual']);
        $this->plugingen->enrol_at($this->userid, $suspended, self::NOW - DAYSECS, 'manual', ENROL_USER_SUSPENDED, $start);
        $this->plugingen->enrol_at(
            $this->userid,
            $inverted,
            self::NOW - DAYSECS,
            'manual',
            ENROL_USER_ACTIVE,
            $start,
            $start - DAYSECS
        );
        $this->plugingen->enrol_at($this->userid, $both, self::NOW - 2 * DAYSECS);
        // A second method: enrol_user() on the same instance would move the first row's start instead.
        $DB->set_field('enrol', 'status', ENROL_INSTANCE_ENABLED, ['courseid' => $both, 'enrol' => 'self']);
        $this->plugingen->enrol_at($this->userid, $both, self::NOW - DAYSECS, 'self', ENROL_USER_ACTIVE, $start);
        $this->plugingen->hide($this->userid, $archived);

        $counts = $this->build(3, 30, true)['counts'];

        $this->assertSame(['total' => 1, 'new' => 1, 'favourites' => 0, 'pending' => 0, 'scheduled' => 2, 'locked' => 0], $counts);
        $this->assertSame(0, (new attention($this->userid, self::NOW, 3, 30, false))->build()['counts']['pending']);
        $this->assertSame(2, (new attention($this->userid, self::NOW, 3, 30, false))->build()['counts']['scheduled']);
        // Control: at the start the later enrolments are active courses, so nothing starts later.
        $started = (new attention($this->userid, $start, 3, 30, true))->build()['counts'];
        $this->assertSame(0, $started['scheduled']);
        $this->assertSame(3, $started['total'], 'starts later, later and applied, active now and later');
        $this->assertSame(0, $started['pending'], 'the active enrolment outranks the application');
    }

    /**
     * A course holding a later start and an application counts as scheduled, whichever row is read first.
     *
     * The statement reads later starts first and soonest first, and the provider's queue rule
     * ignores an application's start date, so an application given a start earlier than the
     * course's scheduled one is read before it. A pass that kept the first relationship it met
     * would then count the course as an application, against tier 3's listing. Control: the same
     * statement's order puts the application's row first, and a course where the application is
     * read last (no start of its own) gives the same counts.
     *
     * @return void
     */
    public function test_the_strongest_relationship_wins_whichever_row_is_read_first(): void {
        global $DB;

        $start = self::NOW + 10 * DAYSECS;
        $first = (int) $this->course('Application read first')->id;
        $last = (int) $this->course('Application read last')->id;
        $ids = [];
        $ids['first'] = $this->plugingen->apply_at($this->userid, $first, self::NOW - DAYSECS);
        $DB->set_field('user_enrolments', 'timestart', $start - 5 * DAYSECS, ['id' => $ids['first']]);
        $ids['firstlater'] = $this->plugingen->enrol_at(
            $this->userid,
            $first,
            self::NOW - DAYSECS,
            'manual',
            ENROL_USER_ACTIVE,
            $start
        );
        $ids['last'] = $this->plugingen->apply_at($this->userid, $last, self::NOW - DAYSECS);
        $ids['lastlater'] = $this->plugingen->enrol_at(
            $this->userid,
            $last,
            self::NOW - DAYSECS,
            'manual',
            ENROL_USER_ACTIVE,
            $start
        );

        // Control: the statement's own order (later starts first, then soonest, then id) reads the
        // application of the first course before its scheduled row, and the other course's after.
        $order = $DB->get_fieldset_sql(
            "SELECT ue.id
               FROM {user_enrolments} ue
              WHERE ue.userid = :userid
           ORDER BY CASE WHEN ue.timestart > :later THEN 0 ELSE 1 END, ue.timestart ASC, ue.id ASC",
            ['userid' => $this->userid, 'later' => self::NOW]
        );
        $order = array_map('intval', $order);
        $this->assertLessThan(array_search($ids['firstlater'], $order, true), array_search($ids['first'], $order, true));
        $this->assertGreaterThan(array_search($ids['lastlater'], $order, true), array_search($ids['last'], $order, true));
        $record = $DB->get_record('user_enrolments', ['id' => $ids['first']], '*', MUST_EXIST);
        $record->enrol = 'apply';
        $record->instancestatus = ENROL_INSTANCE_ENABLED;
        $this->assertSame(
            \local_unlistedcourses\access::RELATIONSHIP_PENDING,
            relationship::of_record($record, self::NOW),
            'the early row is an application'
        );

        $built = $this->build(3, 30, true);

        $this->assertSame(2, $built['counts']['scheduled']);
        $this->assertSame(0, $built['counts']['pending']);
        $this->assertEqualsCanonicalizing([$first, $last], $this->ids($built['scheduled']));
    }

    /**
     * Every row the situations statement leaves out classifies as something Compass never shows.
     *
     * The statement keeps the rows that have not ended, in courses with no active enrolment;
     * the provider decides the rest. Not having ended is a necessary condition, not the rule:
     * this runs every shape of row the provider tells apart through it — status active,
     * suspended and on the waiting list, on manual and on enrol_apply, on an enabled and a
     * disabled instance, with no start, a past and a future one, with no end, an end ahead, an
     * end passed and an end before the start — and asserts that each one an ended clause drops
     * is suspended, expired or none. Vacuity guard: the shapes kept do reach every shown
     * relationship but enrolled, which the active-enrolment clause leaves to the strips.
     *
     * @return void
     */
    public function test_the_situations_statement_drops_only_rows_compass_never_shows(): void {
        $now = self::NOW;
        $kept = [];
        $dropped = 0;
        foreach ([ENROL_USER_ACTIVE, ENROL_USER_SUSPENDED, 2] as $status) {
            foreach (['manual', relationship::APPLY_METHOD] as $enrol) {
                foreach ([ENROL_INSTANCE_ENABLED, ENROL_INSTANCE_DISABLED] as $instancestatus) {
                    foreach ([0, $now - DAYSECS, $now + DAYSECS] as $timestart) {
                        foreach ([0, $now + 2 * DAYSECS, $now - 2 * DAYSECS, $now] as $timeend) {
                            $record = (object) compact('status', 'enrol', 'instancestatus', 'timestart', 'timeend');
                            $type = relationship::of_record($record, $now);
                            $ended = $timeend !== 0 && $timeend <= $now;
                            if ($ended) {
                                $dropped++;
                                $this->assertFalse(relationship::is_shown($type), json_encode($record) . " is {$type}");
                            } else if (relationship::is_shown($type)) {
                                $kept[$type] = true;
                            }
                        }
                    }
                }
            }
        }
        $this->assertGreaterThan(0, $dropped);
        $kept = array_keys($kept);
        sort($kept);
        $this->assertSame(
            [
                \local_unlistedcourses\access::RELATIONSHIP_ENROLLED, \local_unlistedcourses\access::RELATIONSHIP_PENDING,
                \local_unlistedcourses\access::RELATIONSHIP_SCHEDULED, \local_unlistedcourses\access::RELATIONSHIP_WAITLISTED,
            ],
            $kept
        );
    }

    /**
     * Courses written straight to the tables, each with one enrolment row of the given shape.
     *
     * The situations statement reads nothing a generated course adds: the course row, its
     * context (the Starts-soon cards' context columns ride on the statement), one enabled manual
     * instance and the row are all it needs.
     *
     * @param int $count How many courses.
     * @param array $row The user_enrolments fields that vary: status, timestart, timeend.
     * @return int[] The user_enrolments ids, in creation order.
     */
    private function bulk(int $count, array $row): array {
        global $DB;

        $category = (int) $this->getDataGenerator()->create_category()->id;
        $ueids = [];
        for ($i = 0; $i < $count; $i++) {
            $this->coursecount++;
            $courseid = (int) $DB->insert_record('course', (object) [
                'category' => $category,
                'fullname' => "Bulk {$this->coursecount}",
                'shortname' => "compassbulk{$this->coursecount}",
                'visible' => 1,
            ]);
            \core\context\course::instance($courseid);
            $instanceid = (int) $DB->insert_record('enrol', (object) [
                'enrol' => 'manual',
                'status' => ENROL_INSTANCE_ENABLED,
                'courseid' => $courseid,
                'timecreated' => self::NOW,
                'timemodified' => self::NOW,
            ]);
            $ueids[] = (int) $DB->insert_record('user_enrolments', (object) ($row + [
                'enrolid' => $instanceid,
                'userid' => $this->userid,
                'modifierid' => 0,
                'timecreated' => self::NOW - DAYSECS,
                'timemodified' => self::NOW - DAYSECS,
            ]));
        }

        return $ueids;
    }

    /**
     * A second enrolment row, on an enabled self instance, in the course of a bulk() row.
     *
     * @param int $ueid A user_enrolments id bulk() returned.
     * @param array $row The user_enrolments fields that vary: status, timestart, timeend.
     * @return int The new user_enrolments id.
     */
    private function bulk_beside(int $ueid, array $row): int {
        global $DB;

        $instanceid = (int) $DB->insert_record('enrol', (object) [
            'enrol' => 'self',
            'status' => ENROL_INSTANCE_ENABLED,
            'courseid' => $this->course_of($ueid),
            'timecreated' => self::NOW,
            'timemodified' => self::NOW,
        ]);

        return (int) $DB->insert_record('user_enrolments', (object) ($row + [
            'enrolid' => $instanceid,
            'userid' => $this->userid,
            'modifierid' => 0,
            'timecreated' => self::NOW - DAYSECS,
            'timemodified' => self::NOW - DAYSECS,
        ]));
    }

    /**
     * The course of an enrolment row.
     *
     * @param int $ueid A user_enrolments id.
     * @return int The course id.
     */
    private function course_of(int $ueid): int {
        global $DB;

        return (int) $DB->get_field_sql(
            'SELECT e.courseid FROM {user_enrolments} ue JOIN {enrol} e ON e.id = ue.enrolid WHERE ue.id = :ueid',
            ['ueid' => $ueid]
        );
    }

    /**
     * The counts of the situations statement, read with a bound of three rows.
     *
     * The bound is injectable, in the house style of the other sizes: a fixture of a handful of
     * rows exercises it, where SITUATIONS_LIMIT itself would need hundreds of courses.
     *
     * @return array attention::build()'s counts.
     */
    private function counts_bounded_at_three(): array {
        return (new attention($this->userid, self::NOW, 3, 30, false, null, 3))->build()['counts'];
    }

    /**
     * Past its bound the situations statement stops counting: the bound holds, and the count is a floor.
     *
     * One more course than the bound, each with an enrolment that starts later; the count is the
     * bound itself. The control is the same fixture two rows short, which counts every course.
     * The production bound is pinned beside it.
     *
     * @return void
     */
    public function test_the_situations_statement_is_bounded(): void {
        global $DB;

        $ueids = $this->bulk(4, ['status' => ENROL_USER_ACTIVE, 'timestart' => self::NOW + DAYSECS, 'timeend' => 0]);

        $this->assertSame(3, $this->counts_bounded_at_three()['scheduled']);
        // Control: two rows fewer, under the bound, and every course is counted.
        $DB->delete_records_list('user_enrolments', 'id', array_slice($ueids, 0, 2));
        $this->assertSame(2, $this->counts_bounded_at_three()['scheduled']);
        $this->assertSame(500, attention::SITUATIONS_LIMIT);
    }

    /**
     * Under the bound, the statement spends no row on one Compass would never count.
     *
     * A full bound of ended rows and a full bound of active courses each holding a later row too,
     * all of them starting a day before the one enrolment that starts later, so they come first in
     * the statement's order (later starts first, soonest first): had either clause gone - the
     * not-yet-ended one or core's no-active-enrolment one - those rows would fill the bound and the
     * later start would not be counted. The provider would still classify the extra rows
     * correctly, which is why only the bound can tell the clauses are there.
     *
     * @return void
     */
    public function test_the_situations_statement_reads_no_ended_row_and_no_enrolled_course(): void {
        // Ended before they start: none, whatever the order.
        $this->bulk(3, ['status' => ENROL_USER_ACTIVE, 'timestart' => self::NOW + DAYSECS, 'timeend' => self::NOW - DAYSECS]);
        foreach ($this->bulk(3, ['status' => ENROL_USER_ACTIVE, 'timestart' => 0, 'timeend' => 0]) as $ueid) {
            $this->bulk_beside($ueid, ['status' => ENROL_USER_ACTIVE, 'timestart' => self::NOW + DAYSECS, 'timeend' => 0]);
        }
        $this->bulk(1, ['status' => ENROL_USER_ACTIVE, 'timestart' => self::NOW + 2 * DAYSECS, 'timeend' => 0]);

        $counts = $this->counts_bounded_at_three();

        $this->assertSame(1, $counts['scheduled']);
        // Control: the active courses are there, and counted where they belong.
        $this->assertSame(3, $counts['total']);
    }

    /**
     * Starts soon lists the courses whose best relationship is a later start, soonest first, capped.
     *
     * Five courses start later: First to start (two later rows, the earlier written second, so the
     * date is the earliest and not the first row's), Zeta and Alpha on the same day (written in
     * that order, so the name breaks the tie and not the row id), Last to start, and one holding an
     * application beside its later start (scheduled outranks pending, as tier 3 lists it). Left
     * out: a course with an active enrolment beside a later one, which is New's, and an application
     * alone, which is the pending notice's. Max 3 shows the three soonest; the count says five.
     * Control: max 6 shows all five in the same order. The rows carry the course layer's columns,
     * which is what lets the cards cost no read.
     *
     * @return void
     */
    public function test_the_starts_soon_strip_is_soonest_first_capped_and_one_course_once(): void {
        global $DB;

        $first = (int) $this->course('First to start')->id;
        $zeta = (int) $this->course('Zeta on the same day')->id;
        $alpha = (int) $this->course('Alpha on the same day')->id;
        $last = (int) $this->course('Last to start')->id;
        $applied = (int) $this->course('Later and applied')->id;
        $both = (int) $this->course('Active now and later')->id;
        $pending = (int) $this->course('Applied only')->id;
        $later = fn(int $courseid, int $days, string $method = 'manual'): int => $this->plugingen->enrol_at(
            $this->userid,
            $courseid,
            self::NOW - DAYSECS,
            $method,
            ENROL_USER_ACTIVE,
            self::NOW + $days * DAYSECS
        );
        $later($first, 8);
        $DB->set_field('enrol', 'status', ENROL_INSTANCE_ENABLED, ['courseid' => $first, 'enrol' => 'self']);
        $later($first, 5, 'self');
        $later($zeta, 10);
        $later($alpha, 10);
        $later($last, 30);
        $this->plugingen->apply_at($this->userid, $applied, self::NOW - DAYSECS);
        $later($applied, 40);
        $this->plugingen->enrol_at($this->userid, $both, self::NOW - 2 * DAYSECS);
        $DB->set_field('enrol', 'status', ENROL_INSTANCE_ENABLED, ['courseid' => $both, 'enrol' => 'self']);
        $later($both, 3, 'self');
        $this->plugingen->apply_at($this->userid, $pending, self::NOW - DAYSECS);

        $tier = $this->build(3, 30, true);

        $this->assertSame([$first, $alpha, $zeta], $this->ids($tier['scheduled']));
        $this->assertSame(self::NOW + 5 * DAYSECS, (int) $tier['scheduled'][$first]->timestart, 'the earliest of its later starts');
        $this->assertSame('First to start', $tier['scheduled'][$first]->fullname);
        $this->assertSame(
            (int) \core\context\course::instance($first)->id,
            (int) $tier['scheduled'][$first]->ctxid,
            'the context columns ride on the row'
        );
        $this->assertSame(5, $tier['counts']['scheduled']);
        $this->assertSame(1, $tier['counts']['pending']);
        $this->assertSame([$both], $this->ids($tier['new']), 'an active enrolment beside a later one is New\'s');
        // Control: room for every one of them, in the same order.
        $this->assertSame([$first, $alpha, $zeta, $last, $applied], $this->ids($this->build(6, 30, true)['scheduled']));
    }

    /**
     * Past its bound the situations statement still holds the soonest later starts.
     *
     * Two suspended rows, which Compass never shows, written first, then four later starts written
     * latest first, all under a bound of three: the statement reads later starts first and soonest
     * first, so the strip is the three soonest - by row id it would be the latest alone, and by
     * start alone the suspended rows (no start) would take two of the three. The count is the floor
     * the bound allows. Control: at the production bound every start is counted and the strip is
     * the same.
     *
     * @return void
     */
    public function test_the_starts_soon_strip_keeps_the_soonest_starts_past_the_bound(): void {
        $this->bulk(2, ['status' => ENROL_USER_SUSPENDED, 'timestart' => 0, 'timeend' => 0]);
        $courses = [];
        foreach ([40, 30, 20, 10] as $days) {
            $ueid = $this->bulk(1, ['status' => ENROL_USER_ACTIVE, 'timestart' => self::NOW + $days * DAYSECS, 'timeend' => 0])[0];
            $courses[$days] = $this->course_of($ueid);
        }
        $soonest = [$courses[10], $courses[20], $courses[30]];

        $bounded = (new attention($this->userid, self::NOW, 3, 30, false, null, 3))->build();

        $this->assertSame($soonest, $this->ids($bounded['scheduled']));
        $this->assertSame(3, $bounded['counts']['scheduled']);
        // Control: the production bound reads every row.
        $unbounded = $this->build(3);
        $this->assertSame($soonest, $this->ids($unbounded['scheduled']));
        $this->assertSame(4, $unbounded['counts']['scheduled']);
    }

    /**
     * Two active enrolment methods in one course still produce exactly one row.
     *
     * Control: max is 2 and there are exactly 2 courses, so a duplicated row would
     * consume a slot of the LIMIT and drop the second course entirely — the strip
     * would come back one card short rather than with a visible duplicate, because
     * get_records_sql() keys on the course id and silently overwrites.
     *
     * @return void
     */
    public function test_two_enrolment_methods_in_one_course_yield_one_row_everywhere(): void {
        global $DB;

        $twice = $this->course('AAA enrolled twice');
        $once = $this->course('BBB enrolled once');
        $this->plugingen->enrol_at($this->userid, (int) $twice->id, self::NOW - 2 * DAYSECS, 'manual');
        $this->ensure_enrol_instance((int) $twice->id, 'self');
        $this->plugingen->enrol_at($this->userid, (int) $twice->id, self::NOW - DAYSECS, 'self');
        $this->plugingen->enrol_at($this->userid, (int) $once->id, self::NOW - 3 * DAYSECS, 'manual');
        $DB->set_field('enrol', 'status', ENROL_INSTANCE_ENABLED, ['courseid' => $twice->id]);

        // Precondition: two enrolments of the one course are active by the plugin's own
        // rule, so the assertions below are about the grouping and not about a fixture
        // that quietly produced one qualifying row.
        $this->assertSame(3, $DB->count_records('user_enrolments', ['userid' => $this->userid]));
        $this->assertSame(2, $this->active_enrolments((int) $twice->id));

        $tier = $this->build(2);

        $this->assertSame([(int) $twice->id, (int) $once->id], $this->ids($tier['new']));
        // The method shown is the one of the earliest enrolment, not of the latest.
        $this->assertSame('manual', $tier['new'][(int) $twice->id]->enrol);
        $this->assertSame(2, $tier['counts']['total']);
        $this->assertSame(2, $tier['counts']['new']);
    }

    /**
     * "New" is an enrolment strictly inside the window, and the window is the only reason.
     *
     * Control: the same fixture with a wider window returns all three courses, so the
     * two exclusions come from the boundary and not from anything else in the rows.
     *
     * @return void
     */
    public function test_new_covers_only_enrolments_strictly_inside_the_window(): void {
        $inside = $this->course('Inside the window');
        $boundary = $this->course('On the boundary');
        $outside = $this->course('Outside the window');
        $this->plugingen->enrol_at($this->userid, (int) $inside->id, self::NOW - 10 * DAYSECS + 1);
        $this->plugingen->enrol_at($this->userid, (int) $boundary->id, self::NOW - 10 * DAYSECS);
        $this->plugingen->enrol_at($this->userid, (int) $outside->id, self::NOW - 11 * DAYSECS);

        $tier = $this->build(5, 10);

        $this->assertSame([(int) $inside->id], $this->ids($tier['new']));
        $this->assertSame(1, $tier['counts']['new']);
        $this->assertSame(3, $tier['counts']['total']);

        $wider = $this->build(5, 12);

        $expected = [(int) $inside->id, (int) $boundary->id, (int) $outside->id];
        $this->assertSame($expected, $this->ids($wider['new']));
        $this->assertSame(3, $wider['counts']['new']);
    }

    /**
     * A course completed without a visit (manual completion, prior learning) is not new: it leaves
     * the New strip and its count, and lands in no strip, as Continue already leaves it out.
     *
     * Control: "Twin" differs from "Completed" only by the {course_completions} row, and is new.
     *
     * @return void
     */
    public function test_a_completed_course_is_never_new(): void {
        $completed = $this->course('Completed course');
        $twin = $this->course('Twin course');
        foreach ([$completed, $twin] as $course) {
            $this->plugingen->enrol_at($this->userid, (int) $course->id, self::NOW - 2 * DAYSECS);
        }
        $this->plugingen->complete_at($this->userid, (int) $completed->id, self::NOW - DAYSECS);

        $tier = $this->build(5, 30);

        $this->assertSame([(int) $twin->id], $this->ids($tier['new']));
        $this->assertSame(1, $tier['counts']['new']);
        $this->assertSame([], $this->ids($tier['continue']));
        // Completion leaves New only; the course is still an active enrolment.
        $this->assertSame(2, $tier['counts']['total']);
    }

    /**
     * Opening a new course moves it from New to Continue, with nothing else changed.
     *
     * @return void
     */
    public function test_accessing_a_new_course_moves_it_from_new_to_continue(): void {
        $course = $this->course('Fresh course');
        $courseid = (int) $course->id;
        $this->plugingen->enrol_at($this->userid, $courseid, self::NOW - 2 * DAYSECS);
        $attention = new attention($this->userid, self::NOW, 3, 30);

        $before = $attention->build();

        $this->assertSame([$courseid], $this->ids($before['new']));
        $this->assertSame([], $this->ids($before['continue']));
        $this->assertSame(1, $before['counts']['new']);

        $this->plugingen->access_at($this->userid, $courseid, self::NOW - MINSECS);
        $after = $attention->build();

        $this->assertSame([], $this->ids($after['new']));
        $this->assertSame([$courseid], $this->ids($after['continue']));
        $this->assertSame(0, $after['counts']['new']);
        $this->assertSame(1, $after['counts']['total']);
    }

    /**
     * A suspended enrolment, an expired one and a disabled instance are not enrolments.
     *
     * Each of the three reasons gets two courses: one accessed, which Continue would
     * otherwise show, and one recently enrolled and starred, which New and Favourites
     * would otherwise show. The two controls differ only by being active.
     *
     * @return void
     */
    public function test_inactive_enrolments_are_excluded_from_every_strip_and_from_the_counts(): void {
        global $DB;

        $shapes = ['control', 'suspended', 'expired', 'disabled'];
        $accessed = [];
        $fresh = [];
        foreach ($shapes as $shape) {
            $accessed[$shape] = $this->course(ucfirst($shape) . ' accessed');
            $fresh[$shape] = $this->course(ucfirst($shape) . ' fresh');
            foreach ([$accessed[$shape], $fresh[$shape]] as $course) {
                $courseid = (int) $course->id;
                $status = $shape === 'suspended' ? ENROL_USER_SUSPENDED : ENROL_USER_ACTIVE;
                $timeend = $shape === 'expired' ? self::NOW - HOURSECS : 0;
                $this->plugingen->enrol_at(
                    $this->userid,
                    $courseid,
                    self::NOW - 2 * DAYSECS,
                    'manual',
                    $status,
                    0,
                    $timeend
                );
                if ($shape === 'disabled') {
                    $DB->set_field(
                        'enrol',
                        'status',
                        ENROL_INSTANCE_DISABLED,
                        ['courseid' => $courseid, 'enrol' => 'manual']
                    );
                }
            }
            $this->plugingen->access_at($this->userid, (int) $accessed[$shape]->id, self::NOW - HOURSECS);
            $this->plugingen->favourite($this->userid, (int) $fresh[$shape]->id);
        }

        $tier = $this->build(5);

        $this->assertSame([(int) $accessed['control']->id], $this->ids($tier['continue']));
        $this->assertSame([(int) $fresh['control']->id], $this->ids($tier['new']));
        // The only active star is on the course New shows, and the favourites strip lists it too;
        // the three inactive stars are on courses the strip must not reach.
        $this->assertSame([(int) $fresh['control']->id], $this->ids($tier['favourites']));
        $this->assertSame(
            ['total' => 2, 'new' => 1, 'favourites' => 1, 'pending' => 0, 'scheduled' => 0, 'locked' => 0],
            $tier['counts']
        );
    }

    /**
     * A course with visible = 0 never enters a strip or the total, for any viewer (ADR-028).
     *
     * Three hidden courses, one per path into tier 1: last opened (Continue), new and starred (New,
     * Favourites) and starting later (Starts soon, decided in PHP). The holder of
     * moodle/course:viewhiddencourses at the system context meets each one once, on the ghost's line
     * (special.invisible), as tier 3 lists it in Hidden alone; a prohibit at their category takes even
     * that away. The capability is given to a role rather than to the admin
     * account, so the test is about the capability and not about being an administrator; the visible
     * course is the control that the strip and the count do list.
     *
     * @return void
     */
    public function test_invisible_courses_never_enter_tier_1_for_any_viewer(): void {
        $category = $this->getDataGenerator()->create_category();
        $hidden = $this->course('Invisible course', ['visible' => 0, 'category' => $category->id]);
        $hiddennew = $this->course('Invisible new starred course', ['visible' => 0, 'category' => $category->id]);
        $hiddenlater = $this->course('Invisible later course', ['visible' => 0, 'category' => $category->id]);
        $visible = $this->course('Visible course');
        $viewer = (int) $this->getDataGenerator()->create_user()->id;
        $prohibited = (int) $this->getDataGenerator()->create_user()->id;
        foreach ([$this->userid, $viewer, $prohibited] as $userid) {
            foreach ([$hidden, $visible] as $course) {
                $this->plugingen->enrol_at($userid, (int) $course->id, self::NOW - 200 * DAYSECS);
            }
            $this->plugingen->access_at($userid, (int) $hidden->id, self::NOW - HOURSECS);
            $this->plugingen->access_at($userid, (int) $visible->id, self::NOW - 2 * HOURSECS);
            // New (enrolled two days ago, never opened) and starred: the New and Favourites strips' path.
            $this->plugingen->enrol_at($userid, (int) $hiddennew->id, self::NOW - 2 * DAYSECS);
            $this->plugingen->favourite($userid, (int) $hiddennew->id);
            // A later start: the Starts-soon strip's path, decided in PHP.
            $later = self::NOW + 3 * DAYSECS;
            $this->plugingen->enrol_at($userid, (int) $hiddenlater->id, self::NOW - DAYSECS, 'manual', ENROL_USER_ACTIVE, $later);
        }
        $syscontext = context_system::instance();
        $categorycontext = \core\context\coursecat::instance((int) $category->id);
        $roleid = create_role('Compass hidden course viewer', 'compasshiddenviewer', 'Sees hidden courses');
        assign_capability('moodle/course:viewhiddencourses', CAP_ALLOW, $roleid, $syscontext->id, true);
        role_assign($roleid, $viewer, $syscontext->id);
        role_assign($roleid, $prohibited, $syscontext->id);
        $prohibitrole = create_role('Compass hidden course refused', 'compasshiddenrefused', 'Refused here');
        assign_capability('moodle/course:viewhiddencourses', CAP_PROHIBIT, $prohibitrole, $categorycontext->id, true);
        role_assign($prohibitrole, $prohibited, $categorycontext->id);
        accesslib_clear_all_caches_for_unit_testing();

        // Precondition: the three users differ on the capability under test, at the two contexts.
        $hiddencontext = \core\context\course::instance((int) $hidden->id);
        $this->assertFalse(has_capability('moodle/course:viewhiddencourses', $syscontext, $this->userid));
        $this->assertTrue(has_capability('moodle/course:viewhiddencourses', $syscontext, $viewer));
        $this->assertTrue(has_capability('moodle/course:viewhiddencourses', $hiddencontext, $viewer));
        $this->assertTrue(has_capability('moodle/course:viewhiddencourses', $syscontext, $prohibited));
        $this->assertFalse(has_capability('moodle/course:viewhiddencourses', $hiddencontext, $prohibited));

        foreach (['plain' => $this->userid, 'holder' => $viewer, 'prohibited' => $prohibited] as $who => $userid) {
            $tier = (new attention($userid, self::NOW, 5, 30))->build();
            $this->assertSame([(int) $visible->id], $this->ids($tier['continue']), $who);
            $this->assertSame([], $this->ids($tier['new']), $who);
            $this->assertSame([], $this->ids($tier['favourites']), $who);
            $this->assertSame([], $this->ids($tier['scheduled']), $who);
            $counts = ['total' => 1, 'new' => 0, 'favourites' => 0, 'pending' => 0, 'scheduled' => 0, 'locked' => 0];
            $this->assertSame($counts, $tier['counts'], $who);
            // The holder meets each hidden course once, on the line; the prohibit at the category takes that away.
            $this->assertSame($who === 'holder' ? 3 : 0, $tier['special']['invisible'], $who);
        }
    }

    /**
     * A course queued for asynchronous deletion leaves tier 1 for a viewer of hidden courses too.
     *
     * Moodle 5.3 marks the course (deletioninprogress 1) and hides it, and deletes it on the cron;
     * require_login() refuses it meanwhile. The queued course is shown again in the database, so
     * only the deletion clause keeps it out of Continue and the count (ADR-028 keeps every hidden
     * course out on visibility alone); the precondition shows it listed before, and the second course
     * is the control.
     *
     * @return void
     */
    public function test_a_course_queued_for_deletion_leaves_tier_1_for_a_hidden_course_viewer(): void {
        global $DB;

        $doomed = $this->course('Doomed course');
        $kept = $this->course('Kept course');
        foreach ([$doomed, $kept] as $at => $course) {
            $this->plugingen->enrol_at($this->userid, (int) $course->id, self::NOW - 200 * DAYSECS);
            $this->plugingen->access_at($this->userid, (int) $course->id, self::NOW - ($at + 1) * HOURSECS);
        }
        $syscontext = context_system::instance();
        $roleid = create_role('Compass hidden course viewer', 'compasshiddenviewer', 'Sees hidden courses');
        assign_capability('moodle/course:viewhiddencourses', CAP_ALLOW, $roleid, $syscontext->id, true);
        role_assign($roleid, $this->userid, $syscontext->id);
        accesslib_clear_all_caches_for_unit_testing();
        $this->assertSame([(int) $doomed->id, (int) $kept->id], $this->ids($this->build(5)['continue']));

        set_config('enablecourseasyncdeletion', 1, 'moodlecourse');
        delete_course($doomed, false);
        $this->assertSame(
            1,
            (int) $DB->get_field('course', 'deletioninprogress', ['id' => $doomed->id]),
            'Precondition: the deletion is queued, not done.'
        );

        // Core hides the course it queues; shown again, only the deletion clause keeps it out (ADR-028
        // left visibility alone in charge of every other hidden course).
        $DB->set_field('course', 'visible', 1, ['id' => $doomed->id]);
        $tier = $this->build(5);
        $this->assertSame([(int) $kept->id], $this->ids($tier['continue']));
        $this->assertSame(1, $tier['counts']['total']);
    }

    /**
     * The front page never appears, although core treats everybody as enrolled there.
     *
     * The fixture gives the site course everything a strip needs — an active
     * enrolment row, the most recent last access, and a star — because core forbids
     * adding an enrol instance to SITEID through the API (enrol_plugin::add_instance()
     * throws), so the rows go in directly. Without the "c.id <> :siteid" clause the
     * site course would win Continue outright.
     *
     * @return void
     */
    public function test_the_front_page_never_appears(): void {
        global $DB;

        $continue = $this->course('Continue control');
        $new = $this->course('New control');
        $this->plugingen->enrol_at($this->userid, (int) $continue->id, self::NOW - 200 * DAYSECS);
        $this->plugingen->enrol_at($this->userid, (int) $new->id, self::NOW - 2 * DAYSECS);
        $this->plugingen->access_at($this->userid, (int) $continue->id, self::NOW - HOURSECS);
        $enrolid = $DB->insert_record('enrol', (object) [
            'enrol' => 'manual',
            'status' => ENROL_INSTANCE_ENABLED,
            'courseid' => SITEID,
            'sortorder' => 0,
            'timecreated' => self::NOW - DAYSECS,
            'timemodified' => self::NOW - DAYSECS,
        ]);
        $DB->insert_record('user_enrolments', (object) [
            'status' => ENROL_USER_ACTIVE,
            'enrolid' => $enrolid,
            'userid' => $this->userid,
            'timestart' => 0,
            'timeend' => 0,
            'modifierid' => 0,
            'timecreated' => self::NOW - DAYSECS,
            'timemodified' => self::NOW - DAYSECS,
        ]);
        $this->plugingen->access_at($this->userid, SITEID, self::NOW - MINSECS);
        $this->plugingen->favourite($this->userid, SITEID);

        $tier = $this->build(5);

        $this->assertSame([(int) $continue->id], $this->ids($tier['continue']));
        $this->assertSame([(int) $new->id], $this->ids($tier['new']));
        $this->assertSame([], $this->ids($tier['favourites']));
        $this->assertSame(
            ['total' => 2, 'new' => 1, 'favourites' => 0, 'pending' => 0, 'scheduled' => 0, 'locked' => 0],
            $tier['counts']
        );

        // With the last access gone the site course is a candidate for New instead, and
        // is refused there too; the control is still returned, so the query did run.
        $DB->delete_records('user_lastaccess', ['userid' => $this->userid, 'courseid' => SITEID]);
        $afterwards = $this->build(5);

        $this->assertSame([(int) $new->id], $this->ids($afterwards['new']));
        $this->assertSame([(int) $continue->id], $this->ids($afterwards['continue']));
        $this->assertSame(2, $afterwards['counts']['total']);
    }

    /**
     * Courses the user archived leave every strip and every count.
     *
     * @return void
     */
    public function test_hidden_courses_are_excluded_from_the_strips_and_the_counts(): void {
        $archivedaccessed = $this->course('Archived accessed');
        $accessed = $this->course('Accessed control');
        $archivedfresh = $this->course('Archived fresh');
        $fresh = $this->course('Fresh control');
        foreach ([$archivedaccessed, $accessed] as $course) {
            $this->plugingen->enrol_at($this->userid, (int) $course->id, self::NOW - 200 * DAYSECS);
            $this->plugingen->access_at($this->userid, (int) $course->id, self::NOW - HOURSECS);
        }
        foreach ([$archivedfresh, $fresh] as $course) {
            $this->plugingen->enrol_at($this->userid, (int) $course->id, self::NOW - 2 * DAYSECS);
        }
        $this->plugingen->favourite($this->userid, (int) $archivedaccessed->id);
        $this->plugingen->hide($this->userid, (int) $archivedaccessed->id);
        $this->plugingen->hide($this->userid, (int) $archivedfresh->id);

        $tier = $this->build(5);

        $this->assertSame([(int) $accessed->id], $this->ids($tier['continue']));
        $this->assertSame([(int) $fresh->id], $this->ids($tier['new']));
        $this->assertSame([], $this->ids($tier['favourites']));
        // The one star in the fixture is on an archived course, so it counts for nothing.
        $this->assertSame(
            ['total' => 2, 'new' => 1, 'favourites' => 0, 'pending' => 0, 'scheduled' => 0, 'locked' => 0],
            $tier['counts']
        );
    }

    /**
     * Past hidden_courses::SQL_LIMIT the archived set is applied in PHP, and still applies.
     *
     * The padding ids need not exist: only their number decides which path runs. Above
     * the limit the counts statement cannot bind the set either, so the archived subset
     * is counted in chunks and subtracted; the counts are asserted with the archived
     * course as the control.
     *
     * @return void
     */
    public function test_hidden_courses_beyond_the_sql_limit_are_excluded_in_php(): void {
        global $DB;

        $archived = $this->course('Archived course');
        $control = $this->course('Control course');
        foreach ([$archived, $control] as $course) {
            $this->plugingen->enrol_at($this->userid, (int) $course->id, self::NOW - 200 * DAYSECS);
            $this->plugingen->access_at($this->userid, (int) $course->id, self::NOW - HOURSECS);
        }
        $this->plugingen->hide($this->userid, (int) $archived->id);
        // The same pair for the situations statement: an archived and a listed later start.
        $archivedlater = (int) $this->course('Archived later start')->id;
        $listedlater = (int) $this->course('Listed later start')->id;
        foreach ([$archivedlater, $listedlater] as $courseid) {
            $this->plugingen->enrol_at(
                $this->userid,
                $courseid,
                self::NOW - DAYSECS,
                'manual',
                ENROL_USER_ACTIVE,
                self::NOW + DAYSECS
            );
        }
        $this->plugingen->hide($this->userid, $archivedlater);
        // Pad with ids of courses that never existed. Written straight to the table because
        // each preference written through the API costs two statements, and only the size
        // of the set decides which path runs.
        $padding = [];
        for ($i = 0; $i < hidden_courses::SQL_LIMIT; $i++) {
            $padding[] = [
                'userid' => $this->userid,
                'name' => hidden_courses::PREFIX . (900000 + $i),
                'value' => 1,
            ];
        }
        $DB->insert_records('user_preferences', $padding);

        // Precondition: the set really is over the limit, so the PHP path is the one taken.
        $hidden = hidden_courses::ids($this->userid);
        $this->assertCount(hidden_courses::SQL_LIMIT + 2, $hidden);
        $this->assertGreaterThan(hidden_courses::SQL_LIMIT, count($hidden));

        $tier = $this->build(5);

        $this->assertSame([(int) $control->id], $this->ids($tier['continue']));
        $this->assertArrayNotHasKey((int) $archived->id, $tier['continue']);
        // Two active courses, one archived: the chunked subtraction leaves exactly one; and of the
        // two later starts the archived one is dropped in PHP.
        $this->assertSame(
            ['total' => 1, 'new' => 0, 'favourites' => 0, 'pending' => 0, 'scheduled' => 1, 'locked' => 0],
            $tier['counts']
        );
        $this->assertSame([$listedlater], $this->ids($tier['scheduled']));
        // The Archived header's count on the same path (ADR-022): the chunk's own visible archived
        // course, and nothing of the archived later start, which tier 3's archive never lists.
        $this->assertSame(['invisible' => 0, 'archived' => 1], $tier['special']);

        // A hidden archived course the user teaches joins it through the situations statement,
        // whose active branch the archived set never filters.
        $taught = (int) $this->course('Archived hidden taught course', ['visible' => 0])->id;
        $this->plugingen->enrol_at($this->userid, $taught, self::NOW - 200 * DAYSECS);
        $teacher = (int) $DB->get_field('role', 'id', ['shortname' => 'editingteacher'], MUST_EXIST);
        role_assign($teacher, $this->userid, \core\context\course::instance($taught)->id);
        accesslib_clear_all_caches_for_unit_testing();
        $this->plugingen->hide($this->userid, $taught);

        $tier = $this->build(5);

        $this->assertSame(['invisible' => 0, 'archived' => 2], $tier['special']);
        $this->assertSame(1, $tier['counts']['total'], 'the chunked subtraction still leaves the control alone');
    }

    /**
     * On the PHP fallback path the strips are over-fetched; a starred course sitting in the
     * unshown tail of Continue must still be a favourite, not vanish from the response.
     *
     * @return void
     */
    public function test_a_star_in_the_unshown_tail_stays_a_favourite_on_the_php_path(): void {
        global $DB;

        $newest = $this->course('Newest accessed');
        $middle = $this->course('Middle accessed');
        $oldest = $this->course('Oldest accessed and starred');
        foreach ([[$newest, HOURSECS], [$middle, 2 * HOURSECS], [$oldest, 3 * HOURSECS]] as [$course, $ago]) {
            $this->plugingen->enrol_at($this->userid, (int) $course->id, self::NOW - 200 * DAYSECS);
            $this->plugingen->access_at($this->userid, (int) $course->id, self::NOW - $ago);
        }
        $this->plugingen->favourite($this->userid, (int) $oldest->id);
        $padding = [];
        for ($i = 0; $i <= hidden_courses::SQL_LIMIT; $i++) {
            $padding[] = ['userid' => $this->userid, 'name' => hidden_courses::PREFIX . (800000 + $i), 'value' => 1];
        }
        $DB->insert_records('user_preferences', $padding);
        $this->assertGreaterThan(hidden_courses::SQL_LIMIT, count(hidden_courses::ids($this->userid)));

        $tier = $this->build(2);

        $this->assertSame([(int) $newest->id, (int) $middle->id], $this->ids($tier['continue']));
        $this->assertSame([(int) $oldest->id], $this->ids($tier['favourites']));
        $this->assertSame(
            ['total' => 3, 'new' => 0, 'favourites' => 1, 'pending' => 0, 'scheduled' => 0, 'locked' => 0],
            $tier['counts']
        );
    }

    /**
     * New and the counts describe the same enrolment row: the one carrying the course's
     * earliest active timecreated. A second, later method inside the window does not make
     * an old enrolment new, and when both are inside the window the card describes the
     * earlier one.
     *
     * @return void
     */
    public function test_new_and_the_counts_agree_on_the_earliest_enrolment_row(): void {
        global $DB;

        // Manual first (lower id) but recent; self later (higher id) but old: not new.
        $mixed = $this->course('Old enrolment with a new method');
        $this->ensure_enrol_instance((int) $mixed->id, 'self');
        $this->plugingen->enrol_at($this->userid, (int) $mixed->id, self::NOW - 2 * DAYSECS, 'manual');
        $this->plugingen->enrol_at($this->userid, (int) $mixed->id, self::NOW - 60 * DAYSECS, 'self');
        // Both inside the window: shown once, described by the earlier (self) row.
        $twice = $this->course('New twice');
        $this->ensure_enrol_instance((int) $twice->id, 'self');
        $this->plugingen->enrol_at($this->userid, (int) $twice->id, self::NOW - 3 * DAYSECS, 'manual');
        $this->plugingen->enrol_at($this->userid, (int) $twice->id, self::NOW - 5 * DAYSECS, 'self');
        // A fresh self instance is disabled by default, and a disabled method is not an active
        // enrolment; the test is about two ACTIVE methods.
        $DB->set_field('enrol', 'status', ENROL_INSTANCE_ENABLED, ['enrol' => 'self', 'courseid' => $mixed->id]);
        $DB->set_field('enrol', 'status', ENROL_INSTANCE_ENABLED, ['enrol' => 'self', 'courseid' => $twice->id]);
        $this->assertSame(2, $DB->count_records_select(
            'user_enrolments',
            'userid = ? AND enrolid IN (SELECT id FROM {enrol} WHERE courseid = ?)',
            [$this->userid, $mixed->id]
        ));

        $tier = $this->build(3);

        $this->assertSame([(int) $twice->id], $this->ids($tier['new']));
        $this->assertSame('self', $tier['new'][(int) $twice->id]->enrol);
        $this->assertSame(self::NOW - 5 * DAYSECS, (int) $tier['new'][(int) $twice->id]->timecreated);
        $this->assertSame(
            ['total' => 2, 'new' => 1, 'favourites' => 0, 'pending' => 0, 'scheduled' => 0, 'locked' => 0],
            $tier['counts']
        );
    }

    /**
     * The counts describe active, visible, unarchived courses and nothing else.
     *
     * @return void
     */
    public function test_counts_ignore_archived_courses_and_stars_without_an_active_enrolment(): void {
        $accessed = $this->course('Accessed course');
        $fresh = $this->course('Fresh starred course');
        $archived = $this->course('Archived starred course');
        $left = $this->course('Left starred course');
        foreach ([$accessed, $archived] as $course) {
            $this->plugingen->enrol_at($this->userid, (int) $course->id, self::NOW - 200 * DAYSECS);
        }
        $this->plugingen->enrol_at($this->userid, (int) $fresh->id, self::NOW - 2 * DAYSECS);
        $this->plugingen->enrol_at(
            $this->userid,
            (int) $left->id,
            self::NOW - 200 * DAYSECS,
            'manual',
            ENROL_USER_SUSPENDED
        );
        $this->plugingen->access_at($this->userid, (int) $accessed->id, self::NOW - HOURSECS);
        foreach ([$fresh, $archived, $left] as $course) {
            $this->plugingen->favourite($this->userid, (int) $course->id);
        }
        $this->plugingen->hide($this->userid, (int) $archived->id);

        $tier = $this->build(5);

        $this->assertSame(
            ['total' => 2, 'new' => 1, 'favourites' => 1, 'pending' => 0, 'scheduled' => 0, 'locked' => 0],
            $tier['counts']
        );
        // Control: the one star that counts is the one the strips can also reach.
        $this->assertSame([(int) $fresh->id], $this->ids($tier['new']));
    }

    /**
     * The three strips, the counts and the situations read are five bounded queries, no more.
     *
     * Protocol (classes/local/budget.php): the constructor's two per-request costs —
     * the preference load behind hidden_courses::ids() and the system-context
     * capability check — are paid before the meter starts, which is why the object is
     * built and run once first; the meter then covers a second build() on the same
     * object, which is the five queries and nothing else.
     *
     * @return void
     */
    public function test_build_costs_five_database_reads_when_core_is_warm(): void {
        $accessed = $this->course('AAA accessed course');
        $fresh = $this->course('BBB fresh course');
        $starred = $this->course('CCC starred course');
        foreach ([$accessed, $starred] as $course) {
            $this->plugingen->enrol_at($this->userid, (int) $course->id, self::NOW - 200 * DAYSECS);
        }
        $this->plugingen->enrol_at($this->userid, (int) $fresh->id, self::NOW - 2 * DAYSECS);
        $this->plugingen->access_at($this->userid, (int) $accessed->id, self::NOW - HOURSECS);
        $this->plugingen->favourite($this->userid, (int) $starred->id);
        $attention = new attention($this->userid, self::NOW, 3, 30);
        $attention->build();

        $meter = budget::start();
        $tier = $attention->build();
        $reads = $meter->reads();

        // Control: the measured call really produced all three strips and the counts.
        $this->assertSame([(int) $accessed->id], $this->ids($tier['continue']));
        $this->assertSame([(int) $fresh->id], $this->ids($tier['new']));
        $this->assertSame([(int) $starred->id], $this->ids($tier['favourites']));
        $this->assertSame(3, $tier['counts']['total']);
        $this->assertSame(5, $reads, "attention::build() cost {$reads} reads; the budget is 5.");
    }

    /**
     * With the favourites feature off the strip is not queried: four reads instead of five.
     *
     * Same protocol as the five-read budget above, over one fixture measured with the feature on
     * and off. The control is the feature on, which lists the starred course and costs the five.
     * Off, the strip is empty while the counts still carry the favourite, because that aggregate
     * rides in the counts statement for free.
     *
     * Changes that must make it fail: querying the favourites strip whatever the setting.
     *
     * @return void
     */
    public function test_the_favourites_strip_is_not_queried_when_the_feature_is_off(): void {
        $accessed = $this->course('AAA accessed course');
        $starred = $this->course('CCC starred course');
        foreach ([$accessed, $starred] as $course) {
            $this->plugingen->enrol_at($this->userid, (int) $course->id, self::NOW - 200 * DAYSECS);
        }
        $this->plugingen->access_at($this->userid, (int) $accessed->id, self::NOW - HOURSECS);
        $this->plugingen->favourite($this->userid, (int) $starred->id);

        $tiers = [];
        $reads = [];
        foreach (['on' => true, 'off' => false] as $state => $enabled) {
            $attention = new attention($this->userid, self::NOW, 3, 30, false, $enabled);
            $attention->build();
            $meter = budget::start();
            $tiers[$state] = $attention->build();
            $reads[$state] = $meter->reads();
        }

        $this->assertSame([(int) $starred->id], $this->ids($tiers['on']['favourites']));
        $this->assertSame([], $tiers['off']['favourites']);
        foreach ($tiers as $state => $tier) {
            $this->assertSame([(int) $accessed->id], $this->ids($tier['continue']), "continue with favourites {$state}");
            $this->assertSame(
                ['total' => 2, 'new' => 0, 'favourites' => 1, 'pending' => 0, 'scheduled' => 0, 'locked' => 0],
                $tier['counts'],
                "counts with favourites {$state}"
            );
        }
        $this->assertSame(5, $reads['on'], "attention::build() with favourites on cost {$reads['on']} reads; the budget is 5.");
        $this->assertSame(4, $reads['off'], "attention::build() with favourites off cost {$reads['off']} reads; the budget is 4.");
    }

    /**
     * How many of the fixture user's enrolments in a course are active right now.
     *
     * The predicate is enrol_get_my_courses()'s active-enrolment test, the one the queries
     * use, so a precondition written with it cannot drift from what the queries look for.
     *
     * @param int $courseid The course.
     * @return int
     */
    private function active_enrolments(int $courseid): int {
        global $DB;

        return (int) $DB->count_records_sql(
            "SELECT COUNT(*)
               FROM {user_enrolments} ue
               JOIN {enrol} e ON e.id = ue.enrolid
              WHERE ue.userid = :userid AND e.courseid = :courseid
                AND ue.status = :ustatus AND e.status = :estatus
                AND ue.timestart <= :now1 AND (ue.timeend = 0 OR ue.timeend > :now2)",
            [
                'userid' => $this->userid,
                'courseid' => $courseid,
                'ustatus' => ENROL_USER_ACTIVE,
                'estatus' => ENROL_INSTANCE_ENABLED,
                'now1' => self::NOW,
                'now2' => self::NOW,
            ]
        );
    }

    /**
     * Make sure the course has exactly one instance of the given enrolment plugin.
     *
     * A course created by the generator already carries the instances every enabled
     * plugin adds by default (enrol_plugin::course_updated(), lib/enrollib.php), but
     * that depends on site settings; the generator's enrol_user() returns false
     * without saying so when the count is not exactly one.
     *
     * @param int $courseid The course.
     * @param string $method The enrolment plugin name.
     * @return void
     */
    private function ensure_enrol_instance(int $courseid, string $method): void {
        global $DB;

        $existing = $DB->count_records('enrol', ['courseid' => $courseid, 'enrol' => $method]);
        $this->assertLessThanOrEqual(1, $existing, "More than one {$method} instance in course {$courseid}.");
        if ($existing === 1) {
            return;
        }
        $course = $DB->get_record('course', ['id' => $courseid], '*', MUST_EXIST);
        enrol_get_plugin($method)->add_instance($course);
    }
}
