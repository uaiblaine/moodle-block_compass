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
 * Tests for the courses of the viewer's programs: locked, released, and when they count as new.
 *
 * @package    block_compass
 * @category   test
 * @copyright  2026 Anderson Blaine
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace block_compass\local;

defined('MOODLE_INTERNAL') || die();

require_once(__DIR__ . '/programfixture.php');

use advanced_testcase;
use core_cache\cache;
use PHPUnit\Framework\Attributes\CoversClass;
use stdClass;

/**
 * A course a program holds back is listed as locked and leads to the program; a course it released is new from the
 * release; the program's answer is the current viewer's, per request.
 *
 * Two kinds of fixture. The release date tests write a program's row by hand (the generator's program_row_at(), as
 * apply_at() writes enrol_apply's) beside a manual row with the same two dates, so the enrolment method is the only
 * difference between the two courses, and they run wherever the block does, GitHub's CI included. The lock tests drive
 * tool_muprog's own generator and sync (programfixture) and skip without it; those build tier 3 at the real clock,
 * because the program writes its rows and its allocation at time() and the provider judges them at time().
 *
 * @package    block_compass
 * @category   test
 * @copyright  2026 Anderson Blaine
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[CoversClass(programs::class)]
#[CoversClass(inventory::class)]
#[CoversClass(explore::class)]
#[CoversClass(attention::class)]
final class programs_test extends advanced_testcase {
    use programfixture;

    /** @var int The instant the hand-written fixtures are expressed against: 2026-01-01 00:00:00 UTC. */
    private const NOW = 1767225600;

    /** @var stdClass The learner. */
    private stdClass $user;

    /** @var \block_compass_generator The plugin's fixture helpers. */
    private $plugingen;

    /**
     * A fresh learner, the plugin generator, the plugin's caches and the provider's memos emptied.
     *
     * @return void
     */
    protected function setUp(): void {
        parent::setUp();
        $this->resetAfterTest();
        foreach (['inventory', 'coursemeta', 'categorymeta', 'coursefields', 'filterfields', 'details'] as $definition) {
            cache::make('block_compass', $definition)->purge();
        }
        \local_unlistedcourses\access::reset_caches();
        $this->user = $this->getDataGenerator()->create_user();
        $this->plugingen = $this->getDataGenerator()->get_plugin_generator('block_compass');
    }

    /**
     * A payload's rows keyed by course id, whatever group they landed in.
     *
     * @param array $payload explore::build()'s payload.
     * @return array Course id => row.
     */
    private function rows_by_id(array $payload): array {
        $rows = [];
        foreach ($payload['groups'] as $group) {
            foreach ($group['courses'] as $row) {
                $rows[(int) $row['id']] = $row;
            }
        }

        return $rows;
    }

    /**
     * Two courses that differ only by their enrolment method: a program's row and a manual row, each created on
     * $created and last modified on $modified, both active.
     *
     * @param int $created Both rows' timecreated.
     * @param int $modified Both rows' timemodified.
     * @return array 'program' and 'manual' course ids.
     */
    private function twins(int $created, int $modified): array {
        global $DB;

        $program = $this->getDataGenerator()->create_course(['fullname' => 'Program course']);
        $manual = $this->getDataGenerator()->create_course(['fullname' => 'Manual course']);
        $this->plugingen->program_row_at((int) $this->user->id, (int) $program->id, $created, $modified);
        $ueid = $this->plugingen->enrol_at((int) $this->user->id, (int) $manual->id, $created);
        $DB->set_field('user_enrolments', 'timemodified', $modified, ['id' => $ueid]);

        return ['program' => (int) $program->id, 'manual' => (int) $manual->id];
    }

    /**
     * A program's row is received when it was last modified; any other row when it was created; a cached row from
     * before the program column reads as an ordinary row.
     *
     * @return void
     */
    public function test_since_reads_the_release_of_a_programs_row_and_the_creation_of_any_other(): void {
        $row = [
            inventory::TIMECREATED => 100,
            inventory::UEMODIFIED => 200,
            inventory::PROGRAM => 1,
        ];

        $this->assertSame(200, inventory::since($row));
        $this->assertSame(100, inventory::since([inventory::PROGRAM => 0] + $row));
        unset($row[inventory::PROGRAM]);
        $this->assertSame(100, inventory::since($row));
    }

    /**
     * any_row() keeps a course's row received first, whatever its status, and only the course asked for.
     *
     * @return void
     */
    public function test_any_row_keeps_the_course_row_received_first_whatever_its_status(): void {
        $base = [
            inventory::TIMESTART => 0,
            inventory::TIMEEND => 0,
            inventory::ESTATUS => ENROL_INSTANCE_ENABLED,
            inventory::EMODIFIED => 0,
            inventory::TIMEACCESS => 0,
            inventory::ISFAVOURITE => 0,
            inventory::COMPLETED => 0,
        ];
        $entry = ['rows' => [
            // Created first, received last: a program row released at 900.
            5 => [inventory::COURSEID => 7, inventory::TIMECREATED => 10, inventory::UEMODIFIED => 900,
                inventory::UESTATUS => ENROL_USER_SUSPENDED, inventory::PROGRAM => 1] + $base,
            9 => [inventory::COURSEID => 7, inventory::TIMECREATED => 500, inventory::UEMODIFIED => 500,
                inventory::UESTATUS => ENROL_USER_SUSPENDED, inventory::PROGRAM => 0] + $base,
            3 => [inventory::COURSEID => 8, inventory::TIMECREATED => 1, inventory::UEMODIFIED => 1,
                inventory::UESTATUS => ENROL_USER_ACTIVE, inventory::PROGRAM => 0] + $base,
        ]];

        $course = inventory::any_row($entry, 7);

        $this->assertSame(9, $course['ueid']);
        $this->assertSame(500, $course['timecreated']);
        $this->assertNull(inventory::any_row($entry, 99));
        $this->assertTrue(inventory::has_program_rows($entry));
        unset($entry['rows'][5]);
        $this->assertFalse(inventory::has_program_rows($entry));
    }

    /**
     * A course a program released two days ago is new in tier 1, counted new and dated from the release; the manual
     * twin with the same two dates is not, because its enrolment is two months old.
     *
     * @return void
     */
    public function test_a_released_program_course_is_new_in_tier_one_from_its_release(): void {
        $ids = $this->twins(self::NOW - 60 * DAYSECS, self::NOW - 2 * DAYSECS);

        $tier = (new attention((int) $this->user->id, self::NOW, 5, 30, false))->build();

        $this->assertSame([$ids['program']], array_map('intval', array_keys($tier['new'])));
        $this->assertSame(self::NOW - 2 * DAYSECS, (int) $tier['new'][$ids['program']]->timecreated);
        $this->assertSame(programs::METHOD, $tier['new'][$ids['program']]->enrol);
        $this->assertSame(1, $tier['counts']['new']);
        $this->assertSame(2, $tier['counts']['total']);
    }

    /**
     * A course another method enrolled the learner in long before the program released it is not new: the course
     * was theirs since the first row.
     *
     * @return void
     */
    public function test_an_older_enrolment_in_the_same_course_outranks_the_release(): void {
        $course = $this->getDataGenerator()->create_course();
        $this->plugingen->enrol_at((int) $this->user->id, (int) $course->id, self::NOW - 60 * DAYSECS);
        $this->plugingen->program_row_at((int) $this->user->id, (int) $course->id, self::NOW - 90 * DAYSECS, self::NOW - DAYSECS);

        $tier = (new attention((int) $this->user->id, self::NOW, 5, 30, false))->build();
        $payload = explore::build((int) $this->user->id, self::NOW, 1, 30);

        $this->assertSame([], $tier['new']);
        $this->assertSame(0, $tier['counts']['new']);
        $this->assertFalse($this->rows_by_id($payload)[(int) $course->id]['new']);
    }

    /**
     * Tier 3 agrees: the released course is new and, never opened, not dormant; its manual twin, created long ago,
     * is neither new nor spared by dormancy.
     *
     * @return void
     */
    public function test_a_released_program_course_is_new_and_awake_in_tier_three(): void {
        $ids = $this->twins(self::NOW - 800 * DAYSECS, self::NOW - 2 * DAYSECS);

        $rows = $this->rows_by_id(explore::build((int) $this->user->id, self::NOW, 1, 30, null, 12));

        $this->assertTrue($rows[$ids['program']]['new']);
        $this->assertFalse($rows[$ids['program']]['dorm']);
        $this->assertFalse($rows[$ids['manual']]['new']);
        $this->assertTrue($rows[$ids['manual']]['dorm']);
    }

    /**
     * A course a program still holds back never starts soon, whatever its start date; the manual enrolment that
     * starts on the same day does.
     *
     * @return void
     */
    public function test_a_locked_course_never_starts_soon(): void {
        $locked = $this->getDataGenerator()->create_course(['fullname' => 'Locked course']);
        $later = $this->getDataGenerator()->create_course(['fullname' => 'Later course']);
        $start = self::NOW + 3 * DAYSECS;
        $this->plugingen->program_row_at(
            (int) $this->user->id,
            (int) $locked->id,
            self::NOW - 5 * DAYSECS,
            self::NOW - 5 * DAYSECS,
            ENROL_USER_SUSPENDED,
            $start
        );
        $this->plugingen->enrol_at(
            (int) $this->user->id,
            (int) $later->id,
            self::NOW - 5 * DAYSECS,
            'manual',
            ENROL_USER_ACTIVE,
            $start
        );

        $tier = (new attention((int) $this->user->id, self::NOW, 5, 30, false))->build();

        $this->assertSame([(int) $later->id], array_map('intval', array_keys($tier['scheduled'])));
        $this->assertSame(1, $tier['counts']['scheduled']);
        $this->assertSame(0, $tier['counts']['total']);
        $this->assertSame([], $tier['new']);
    }

    /**
     * The provider is asked only for the current user, and only when their inventory holds a program's row.
     *
     * @return void
     */
    public function test_the_provider_is_asked_for_the_current_viewer_with_a_programs_row_alone(): void {
        $course = $this->getDataGenerator()->create_course();
        $other = $this->getDataGenerator()->create_user();
        $this->plugingen->enrol_at((int) $other->id, (int) $course->id, self::NOW - DAYSECS);
        $this->setUser($this->user);

        // No program row: nothing asked.
        $this->plugingen->enrol_at((int) $this->user->id, (int) $course->id, self::NOW - DAYSECS);
        $this->assertFalse($this->asks_programs(fn() => programs::of_viewer(
            (int) $this->user->id,
            inventory::get((int) $this->user->id)
        )));

        // A program row: asked (the control).
        $program = $this->getDataGenerator()->create_course();
        $this->plugingen->program_row_at((int) $this->user->id, (int) $program->id, self::NOW - DAYSECS, self::NOW - DAYSECS);
        $this->plugingen->program_row_at((int) $other->id, (int) $program->id, self::NOW - DAYSECS, self::NOW - DAYSECS);
        inventory::delete((int) $this->user->id);
        $this->assertTrue($this->asks_programs(fn() => programs::of_viewer(
            (int) $this->user->id,
            inventory::get((int) $this->user->id)
        )));

        // Somebody else's inventory, even with a program row: nothing asked, nothing answered.
        $entry = inventory::get((int) $other->id);
        $this->assertTrue(inventory::has_program_rows($entry));
        $answer = null;
        $this->assertFalse($this->asks_programs(function () use ($other, $entry, &$answer): void {
            $answer = programs::of_viewer((int) $other->id, $entry);
        }));
        $this->assertSame([], $answer);
    }

    /**
     * Seed a learner in a program of two courses, the second waiting for the first, beside a course of no program.
     *
     * @param string $name The program's full name.
     * @return array 'first', 'second', 'free' course records, 'program' the program record.
     */
    private function seed_program(string $name = 'Path program'): array {
        $this->programs_or_skip();
        set_config('enablecompletion', 1);
        $generator = $this->getDataGenerator();
        $first = $generator->create_course(['fullname' => 'First step', 'enablecompletion' => 1]);
        $second = $generator->create_course(['fullname' => 'Second step', 'enablecompletion' => 1]);
        $free = $generator->create_course(['fullname' => 'Free course']);
        $generator->enrol_user((int) $this->user->id, (int) $free->id);
        $program = $this->program($name, [$first, $second]);
        $this->allocate($program, $this->user);
        $this->setUser($this->user);

        return ['first' => $first, 'second' => $second, 'free' => $free, 'program' => $program];
    }

    /**
     * The course a program still holds back is listed, locked, after the previous step, and leads to the program
     * page; the released one is an ordinary enrolled row that leads there too; a course of no program carries
     * neither; the payload says the viewer has programs.
     *
     * @return void
     */
    public function test_the_locked_course_is_listed_and_leads_to_its_program(): void {
        $seed = $this->seed_program();

        $payload = explore::build((int) $this->user->id, time(), 1, 30);
        $rows = $this->rows_by_id($payload);

        $second = $rows[(int) $seed['second']->id];
        $this->assertSame('', $second['lock']);
        $this->assertSame(
            (new \core\url('/local/unlistedcourses/program.php', ['courseid' => $seed['second']->id]))->out(false),
            $second['purl']
        );
        $this->assertArrayNotHasKey('sched', $second);
        $this->assertArrayNotHasKey('pend', $second);
        $this->assertArrayNotHasKey('comp', $second);
        $first = $rows[(int) $seed['first']->id];
        $this->assertArrayNotHasKey('lock', $first);
        $this->assertArrayHasKey('purl', $first);
        $free = $rows[(int) $seed['free']->id];
        $this->assertArrayNotHasKey('lock', $free);
        $this->assertArrayNotHasKey('purl', $free);
        $this->assertTrue($payload['programs']);
        $this->assertSame(3, $payload['total']);
    }

    /**
     * Once the first step is complete the program releases the second, which leaves the locked situation.
     *
     * @return void
     */
    public function test_completing_the_previous_step_releases_the_course(): void {
        $seed = $this->seed_program();
        $this->complete($seed['first'], $this->user);
        \local_unlistedcourses\access::reset_caches();

        $rows = $this->rows_by_id(explore::build((int) $this->user->id, time(), 1, 30));

        $this->assertArrayNotHasKey('lock', $rows[(int) $seed['second']->id]);
        $this->assertArrayHasKey('purl', $rows[(int) $seed['second']->id]);
    }

    /**
     * An allocation that starts later locks its first course until a date, which the row says.
     *
     * @return void
     */
    public function test_a_program_that_starts_later_names_the_release_date(): void {
        $this->programs_or_skip();
        $course = $this->getDataGenerator()->create_course(['fullname' => 'Dated step', 'enablecompletion' => 1]);
        $startsat = time() + 5 * DAYSECS;
        $this->allocate($this->program('Dated program', [$course]), $this->user, ['timestart' => $startsat]);
        $this->setUser($this->user);

        $row = $this->rows_by_id(explore::build((int) $this->user->id, time(), 1, 30))[(int) $course->id];

        $this->assertSame(userdate($startsat, get_string('strftimedatefullshort', 'langconfig')), $row['lock']);
    }

    /**
     * A course two programs hold is locked only while no program released it: the provider's precedence, read as
     * given.
     *
     * @return void
     */
    public function test_a_course_another_program_released_is_not_locked(): void {
        $seed = $this->seed_program();
        $this->allocate($this->program('Short program', [$seed['second']]), $this->user);
        \local_unlistedcourses\access::reset_caches();
        cache::make('block_compass', 'inventory')->purge();

        $row = $this->rows_by_id(explore::build((int) $this->user->id, time(), 1, 30))[(int) $seed['second']->id];

        $this->assertArrayNotHasKey('lock', $row);
        $this->assertArrayHasKey('purl', $row);
    }

    /**
     * An allocation that ended leaves no program: its locked course leaves tier 3 and nothing leads to it; the
     * inventory's rows did not change, so only the per-request answer can see it.
     *
     * @return void
     */
    public function test_an_ended_allocation_lists_no_program(): void {
        global $DB;

        $seed = $this->seed_program();
        $before = explore::build((int) $this->user->id, time(), 1, 30);
        $this->assertArrayHasKey((int) $seed['second']->id, $this->rows_by_id($before));
        $DB->set_field('tool_muprog_allocation', 'timeend', time() - 60, ['programid' => $seed['program']->id]);
        \local_unlistedcourses\access::reset_caches();

        $after = explore::build((int) $this->user->id, time(), 1, 30);
        $rows = $this->rows_by_id($after);

        $this->assertArrayNotHasKey((int) $seed['second']->id, $rows);
        $this->assertArrayNotHasKey('purl', $rows[(int) $seed['first']->id] ?? []);
        $this->assertArrayNotHasKey('programs', $after);
    }

    /**
     * Built for a learner while somebody else is the current user, tier 3 carries no lock and no program.
     *
     * @return void
     */
    public function test_another_viewer_gets_no_program_of_the_learner(): void {
        $seed = $this->seed_program();
        $this->setUser($this->getDataGenerator()->create_user());

        $payload = explore::build((int) $this->user->id, time(), 1, 30);
        $rows = $this->rows_by_id($payload);

        $this->assertArrayNotHasKey((int) $seed['second']->id, $rows);
        $this->assertArrayNotHasKey('purl', $rows[(int) $seed['first']->id]);
        $this->assertArrayNotHasKey('programs', $payload);
    }

    /**
     * The archive wins over the lock: a locked course the learner archived is listed nowhere, and a released one they
     * archived pages in the archive, still leading to its program, which is enough for the payload to say the viewer
     * has programs.
     *
     * @return void
     */
    public function test_the_archive_holds_the_courses_of_a_program(): void {
        $seed = $this->seed_program();
        $this->plugingen->hide((int) $this->user->id, (int) $seed['first']->id);
        $this->plugingen->hide((int) $this->user->id, (int) $seed['second']->id);

        $payload = explore::build((int) $this->user->id, time(), 1, 30);
        $archived = explore::rows((int) $this->user->id, time(), dormancy::GROUP_ARCHIVED, 0, 'all', 'name', [], null, 1, 30);

        $this->assertSame([(int) $seed['free']->id], array_keys($this->rows_by_id($payload)));
        $this->assertSame([(int) $seed['first']->id], array_map('intval', array_column($archived['rows'], 'id')));
        $this->assertArrayHasKey('purl', $archived['rows'][0]);
        $this->assertArrayNotHasKey('lock', $archived['rows'][0]);
        $this->assertTrue($payload['programs']);
    }

    /**
     * A course of the viewer's programs hidden from students is listed to no student, and with every one of them
     * hidden the payload does not say the viewer has programs.
     *
     * @return void
     */
    public function test_hidden_program_courses_are_listed_to_no_student(): void {
        global $DB;

        $seed = $this->seed_program();
        $DB->set_field('course', 'visible', 0, ['id' => $seed['second']->id]);
        cache::make('block_compass', 'coursemeta')->purge();

        $rows = $this->rows_by_id(explore::build((int) $this->user->id, time(), 1, 30));
        $this->assertArrayNotHasKey((int) $seed['second']->id, $rows);
        $this->assertArrayHasKey((int) $seed['first']->id, $rows);

        $DB->set_field('course', 'visible', 0, ['id' => $seed['first']->id]);
        cache::make('block_compass', 'coursemeta')->purge();
        $payload = explore::build((int) $this->user->id, time(), 1, 30);

        $this->assertSame([(int) $seed['free']->id], array_keys($this->rows_by_id($payload)));
        $this->assertArrayNotHasKey('programs', $payload);
    }

    /**
     * An application awaiting approval outranks the program, by the provider's precedence: the course is not
     * locked, so with the pending feature off it is not listed at all, and with it on it is listed as an application
     * that still leads to its program.
     *
     * @return void
     */
    public function test_an_application_beside_the_program_is_never_locked(): void {
        $seed = $this->seed_program();
        $this->plugingen->apply_at((int) $this->user->id, (int) $seed['second']->id, time() - 60);
        \local_unlistedcourses\access::reset_caches();
        cache::make('block_compass', 'inventory')->purge();

        $off = $this->rows_by_id(explore::build((int) $this->user->id, time(), 1, 30, null, null, false));
        $on = $this->rows_by_id(explore::build((int) $this->user->id, time(), 1, 30, null, null, true));

        $this->assertArrayNotHasKey((int) $seed['second']->id, $off);
        $this->assertTrue($on[(int) $seed['second']->id]['pend']);
        $this->assertArrayNotHasKey('lock', $on[(int) $seed['second']->id]);
        $this->assertArrayHasKey('purl', $on[(int) $seed['second']->id]);
    }

    /**
     * The program's name never leaves the server: Compass prints no program, so a name with markup, an ampersand
     * and multilang spans reaches no row and no key of the payload.
     *
     * @return void
     */
    public function test_the_program_name_never_reaches_the_payload(): void {
        $name = 'Qzprogram <b>bold</b> & <span lang="en" class="multilang">Qzenglish</span>';
        $this->seed_program($name);

        $json = json_encode(explore::build((int) $this->user->id, time(), 1, 30));

        $this->assertStringNotContainsString('Qzprogram', $json);
        $this->assertStringNotContainsString('Qzenglish', $json);
    }

    /**
     * In paged mode the Programs chip keeps the courses of the viewer's programs, the locked one included, and
     * nothing else; the favourites chip keeps the released one alone.
     *
     * @return void
     */
    public function test_the_programs_chip_pages_every_course_of_the_programs(): void {
        $seed = $this->seed_program();
        $groupid = (int) $seed['first']->category;

        $page = explore::rows((int) $this->user->id, time(), $groupid, 0, 'programs', 'name', [], null, 1, 30);
        $all = explore::rows((int) $this->user->id, time(), $groupid, 0, 'all', 'name', [], null, 1, 30);

        $ids = array_map('intval', array_column($page['rows'], 'id'));
        sort($ids);
        $expected = [(int) $seed['first']->id, (int) $seed['second']->id];
        sort($expected);
        $this->assertSame($expected, $ids);
        $this->assertCount(3, $all['rows']);

        // A star on the locked course does not make it a favourite the learner can enter; the released one is.
        $this->plugingen->favourite((int) $this->user->id, (int) $seed['first']->id);
        $this->plugingen->favourite((int) $this->user->id, (int) $seed['second']->id);
        cache::make('block_compass', 'inventory')->purge();
        $starred = explore::rows((int) $this->user->id, time(), $groupid, 0, 'favourites', 'name', [], null, 1, 30);
        $this->assertSame([(int) $seed['first']->id], array_map('intval', array_column($starred['rows'], 'id')));
    }

    /**
     * A viewer with programs pays the provider's two statements over the block's three on a valid hit.
     *
     * @return void
     */
    public function test_a_program_viewer_pays_at_most_two_statements_more(): void {
        $seed = $this->seed_program();
        explore::build((int) $this->user->id, time(), 1, 30);
        $this->plugingen->simulate_new_request();
        \local_unlistedcourses\access::reset_caches();

        $meter = budget::start();
        $payload = explore::build((int) $this->user->id, time(), 1, 30);
        $reads = $meter->reads();

        $this->assertArrayHasKey((int) $seed['second']->id, $this->rows_by_id($payload));
        $this->assertLessThanOrEqual(5, $reads, "a program viewer's build cost {$reads} reads; the budget is 3 + 2");
    }

    /**
     * Tier 1 counts the courses a program still holds back, so the ghost opens tier 3 for a learner whose other
     * courses all fit the strips; the count follows the provider, so completing the previous step empties it.
     *
     * @return void
     */
    public function test_tier_one_counts_the_locked_courses_for_the_door(): void {
        $seed = $this->seed_program();

        $tier = (new attention((int) $this->user->id, time(), 6, 30, true))->build();
        $this->assertSame(1, $tier['counts']['locked']);
        $this->assertSame(0, $tier['counts']['scheduled']);

        $this->complete($seed['first'], $this->user);
        \local_unlistedcourses\access::reset_caches();
        $tier = (new attention((int) $this->user->id, time(), 6, 30, true))->build();
        $this->assertSame(0, $tier['counts']['locked']);
    }

    /**
     * The door counts only what tier 3 lists in a category: a locked course the learner archived, or one hidden from
     * students, is not counted; and nobody but the learner is told of their locks.
     *
     * @return void
     */
    public function test_the_door_skips_archived_hidden_and_other_viewers(): void {
        global $DB;

        $seed = $this->seed_program();
        // Another learner of the same program, whose own answer calls the same course locked: asked for the learner,
        // the provider would answer for them, so only the door's own guard keeps the count at zero.
        $other = $this->getDataGenerator()->create_user();
        $this->allocate($seed['program'], $other);
        $this->setUser($other);
        $tier = (new attention((int) $this->user->id, time(), 6, 30, true))->build();
        $this->assertSame(0, $tier['counts']['locked'], 'another viewer was told of the learner\'s locks');
        $this->assertSame([(int) $seed['second']->id], programs::locked_among((int) $other->id, [(int) $seed['second']->id]));

        $this->setUser($this->user);
        $this->plugingen->hide((int) $this->user->id, (int) $seed['second']->id);
        \local_unlistedcourses\access::reset_caches();
        $tier = (new attention((int) $this->user->id, time(), 6, 30, true))->build();
        $this->assertSame(0, $tier['counts']['locked'], 'an archived locked course was counted');

        unset_user_preference('block_myoverview_hidden_course_' . $seed['second']->id, $this->user);
        $DB->set_field('course', 'visible', 0, ['id' => $seed['second']->id]);
        \local_unlistedcourses\access::reset_caches();
        $tier = (new attention((int) $this->user->id, time(), 6, 30, true))->build();
        $this->assertSame(0, $tier['counts']['locked'], 'a hidden locked course was counted');

        $DB->set_field('course', 'visible', 1, ['id' => $seed['second']->id]);
        \local_unlistedcourses\access::reset_caches();
        $tier = (new attention((int) $this->user->id, time(), 6, 30, true))->build();
        $this->assertSame(1, $tier['counts']['locked'], 'the control: the visible, unarchived locked course counts');
    }

    /**
     * A learner without a program's row asks the provider nothing from tier 1, even with an enrolment that starts later
     * (a row the situations statement brings); a program learner pays at most its two statements over that twin.
     *
     * @return void
     */
    public function test_tier_one_asks_the_provider_only_for_a_program_learner(): void {
        $this->seed_program();
        $twin = $this->getDataGenerator()->create_user();
        $this->getDataGenerator()->enrol_user((int) $twin->id, (int) $this->getDataGenerator()->create_course()->id);
        $later = (int) $this->getDataGenerator()->create_course()->id;
        $this->getDataGenerator()->enrol_user((int) $twin->id, $later, null, 'manual', time() + WEEKSECS);

        $reads = [];
        foreach (['twin' => $twin, 'learner' => $this->user] as $who => $user) {
            $this->setUser($user);
            (new attention((int) $user->id, time(), 6, 30, true))->build();
            $asked = $this->asks_programs(fn() => (new attention((int) $user->id, time(), 6, 30, true))->build());
            $this->assertSame($who === 'learner', $asked, $who);
            \local_unlistedcourses\access::reset_caches();
            $this->plugingen->simulate_new_request();
            $meter = budget::start();
            (new attention((int) $user->id, time(), 6, 30, true))->build();
            $reads[$who] = $meter->reads();
        }

        $this->assertLessThanOrEqual(
            $reads['twin'] + 2,
            $reads['learner'],
            "tier 1 cost a program learner {$reads['learner']} reads against {$reads['twin']} for the twin"
        );
    }

    /**
     * Past hidden_courses::SQL_LIMIT archived courses the statement no longer drops them, and the door drops an archived
     * locked course in PHP: the count stays what tier 3 lists.
     *
     * @return void
     */
    public function test_the_door_skips_an_archived_locked_course_past_the_sql_limit(): void {
        global $DB;

        $seed = $this->seed_program();
        $this->plugingen->hide((int) $this->user->id, (int) $seed['second']->id);
        $padding = [];
        for ($i = 0; $i < hidden_courses::SQL_LIMIT; $i++) {
            $padding[] = [
                'userid' => (int) $this->user->id,
                'name' => hidden_courses::PREFIX . (900000 + $i),
                'value' => 1,
            ];
        }
        $DB->insert_records('user_preferences', $padding);
        $this->assertGreaterThan(hidden_courses::SQL_LIMIT, count(hidden_courses::ids((int) $this->user->id)));

        $tier = (new attention((int) $this->user->id, time(), 6, 30, true))->build();

        $this->assertSame(0, $tier['counts']['locked']);
    }

    /**
     * A course the learner also holds an enrolment in that starts later is scheduled, not locked: tier 1 reads the
     * provider's `locked`, which its precedence decides, never the mere presence of a program's row.
     *
     * @return void
     */
    public function test_a_later_start_beside_the_program_is_scheduled_not_locked_in_tier_one(): void {
        $seed = $this->seed_program();
        $this->getDataGenerator()->enrol_user((int) $this->user->id, (int) $seed['second']->id, null, 'manual', time() + WEEKSECS);
        \local_unlistedcourses\access::reset_caches();

        $tier = (new attention((int) $this->user->id, time(), 6, 30, true))->build();

        $this->assertSame(1, $tier['counts']['scheduled']);
        $this->assertSame(0, $tier['counts']['locked']);
    }
}
