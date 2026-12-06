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
 * Tests for the get_inventory_rows web service, budget included.
 *
 * @package    block_compass
 * @category   test
 * @copyright  2026 Anderson Blaine
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace block_compass\external;

use advanced_testcase;
use block_compass\fixtures\course_kinds_listener;
use block_compass\local\budget;
use block_compass\local\dormancy;
use block_compass\local\inventory;
use core\exception\invalid_parameter_exception;
use core\hook\manager;
use core_cache\cache;
use core_external\external_api;
use PHPUnit\Framework\Attributes\CoversClass;

/**
 * One page of one group in paged mode.
 *
 * Pinned here: the vocabularies of chip and sort, refused before any work; the
 * guest gate; the key set of the page and of every row, because
 * execute_returns() is an allowlist and clean_returnvalue() drops silently
 * whatever it does not declare; that a page's rows are exactly full mode's rows,
 * so the client renders both with the same components; that a cursor from
 * another user's course restarts the page and leaks nothing; and the read
 * budget, measured as a fresh request pays it.
 *
 * @package    block_compass
 * @category   test
 * @copyright  2026 Anderson Blaine
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[CoversClass(get_inventory_rows::class)]
final class get_inventory_rows_test extends advanced_testcase {
    /**
     * A user with three courses across two categories.
     *
     * One course is opened, one is a brand-new starred enrolment and one is an
     * old enrolment never opened, so opened, new and fav each take both values
     * in Cat A's group. Flat, the two categories are top-level and form two
     * groups; nested, both sit under one "Faculty" category and roll up to a
     * single group at depth 1 — the ancestor the category layer has to fetch in
     * a second list when it is cold.
     *
     * @param bool $nested Whether the two categories sit under a common parent.
     * @return array The user, the courses keyed by role, the two categories, the instant used and
     *     the parent category (null when flat).
     */
    private function fixture(bool $nested = false): array {
        $gen = $this->getDataGenerator();
        $plugin = $gen->get_plugin_generator('block_compass');
        $user = $gen->create_user();
        $now = time();

        $faculty = $nested ? $gen->create_category(['name' => 'Faculty']) : null;
        $parent = $nested ? ['parent' => $faculty->id] : [];
        $cata = $gen->create_category(['name' => 'Cat A'] + $parent);
        $catb = $gen->create_category(['name' => 'Cat B'] + $parent);
        $courses = [
            'alpha' => $gen->create_course([
                'fullname' => 'Alpha course',
                'shortname' => 'compassalpha',
                'category' => $cata->id,
            ]),
            'beta' => $gen->create_course([
                'fullname' => 'Beta course',
                'shortname' => 'compassbeta',
                'category' => $cata->id,
            ]),
            'gamma' => $gen->create_course([
                'fullname' => 'Gamma course',
                'shortname' => 'compassgamma',
                'category' => $catb->id,
            ]),
        ];

        $plugin->enrol_at((int) $user->id, (int) $courses['alpha']->id, $now - 40 * DAYSECS);
        $plugin->enrol_at((int) $user->id, (int) $courses['beta']->id, $now - 2 * DAYSECS);
        $plugin->enrol_at((int) $user->id, (int) $courses['gamma']->id, $now - 40 * DAYSECS);
        $plugin->access_at((int) $user->id, (int) $courses['alpha']->id, $now - HOURSECS);
        $plugin->favourite((int) $user->id, (int) $courses['beta']->id);

        return [$user, $courses, $cata, $catb, $now, $faculty];
    }

    /**
     * Purge coursemeta, categorymeta, details and inventory: the fully cold state of a fresh install.
     *
     * coursefields and filterfields are not purged: the budget tests configure no filter field,
     * and without one neither layer is read.
     *
     * @return void
     */
    private function purge_plugin_caches(): void {
        cache::make('block_compass', 'coursemeta')->purge();
        cache::make('block_compass', 'categorymeta')->purge();
        cache::make('block_compass', 'details')->purge();
        cache::make('block_compass', 'inventory')->purge();
    }

    /**
     * Purge the two user layers only, leaving the shared course and category layers warm.
     *
     * @return void
     */
    private function purge_user_caches(): void {
        cache::make('block_compass', 'details')->purge();
        cache::make('block_compass', 'inventory')->purge();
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
     * @param array $params groupid, and optionally after, chip and sort.
     * @return array Cleaned return value.
     */
    private function call(array $params): array {
        $_POST['sesskey'] = sesskey();
        $result = external_api::call_external_function('block_compass_get_inventory_rows', $params, true);
        $this->assertFalse($result['error'], json_encode($result['exception'] ?? null));

        return external_api::clean_returnvalue(get_inventory_rows::execute_returns(), $result['data']);
    }

    /**
     * Call the service expecting it to fail, and report the error code.
     *
     * @param array $params groupid, and optionally after, chip and sort.
     * @return string The exception's errorcode.
     */
    private function failing_call(array $params): string {
        $_POST['sesskey'] = sesskey();
        $result = external_api::call_external_function('block_compass_get_inventory_rows', $params, true);
        $this->assertTrue($result['error']);

        return (string) $result['exception']->errorcode;
    }

    /**
     * The controls every budget case shares: the measured call built the whole nested page.
     *
     * A "cheap" call that returned no rows would pass a read bound just as well, so the three
     * courses must be there, in the one ancestor group — which is also the proof that the
     * ancestor list was resolved.
     *
     * @param array $page The service's return value.
     * @param int $facultyid The parent category the nested fixture rolls up to.
     * @return void
     */
    private function assert_page_is_the_faculty(array $page, int $facultyid): void {
        $this->assertSame($facultyid, $page['groupid']);
        $this->assertSame(['Alpha course', 'Beta course', 'Gamma course'], array_column($page['rows'], 'name'));
        $this->assertFalse($page['hasmore']);
    }

    /**
     * Guests are refused, by the guest gate and not by something upstream of it.
     *
     * @return void
     */
    public function test_guests_are_refused(): void {
        $this->resetAfterTest();
        $this->setGuestUser();

        $this->assertSame('noguest', $this->failing_call(['groupid' => SITEID]));
    }

    /**
     * A chip outside all, new, favourites and pending is refused before any work, at both layers.
     *
     * PARAM_ALPHA only strips, so 'bogus' passes validate_parameters() and the vocabulary check
     * is the service's own. Zero reads is the "before any work" half: nothing was resolved for
     * a request that could not be answered.
     *
     * @return void
     */
    public function test_a_chip_outside_the_vocabulary_is_refused_before_any_work(): void {
        $this->resetAfterTest();
        [$user, , $cata] = $this->fixture();
        $this->setUser($user);

        $meter = budget::start();
        try {
            get_inventory_rows::execute((int) $cata->id, 0, 'bogus', 'name');
            $this->fail('a chip outside the vocabulary must be refused');
        } catch (invalid_parameter_exception $e) {
            $this->assertStringContainsString('chip', $e->getMessage());
        }
        $this->assertSame(0, $meter->reads(), 'a refused chip must cost nothing');

        $this->assertSame('invalidparameter', $this->failing_call(['groupid' => (int) $cata->id, 'chip' => 'bogus']));
        $this->assertSame(['all', 'new', 'favourites', 'pending', 'scheduled', 'programs'], get_inventory_rows::CHIPS);
    }

    /**
     * A filter outside the allowlist is refused before any work, at both layers.
     *
     * The shape half — a field named twice — costs nothing at all. The membership half — a field
     * that is not configured, a value that is not one of its chips — needs the vocabulary, one
     * cache read when warm, and is refused before the population is resolved. The good case is
     * the control: a valid filter narrows the page to the one course carrying the value.
     *
     * @return void
     */
    public function test_a_filter_outside_the_allowlist_is_refused_before_any_work(): void {
        $this->resetAfterTest();
        [$user, $courses, $cata] = $this->fixture();
        $plugin = $this->getDataGenerator()->get_plugin_generator('block_compass');
        $field = $plugin->course_field('select', 'modality', ['options' => "Online\nOn campus"]);
        $plugin->field_value($field, (int) $courses['alpha']->id, 1);
        $plugin->field_value($field, (int) $courses['beta']->id, 2);
        set_config('filter_fields', 'modality', 'block_compass');
        $this->setUser($user);
        $groupid = (int) $cata->id;

        // The control: a valid filter reaches the domain and narrows the page.
        $page = $this->call(['groupid' => $groupid, 'filters' => [['field' => 'modality', 'value' => 2]]]);
        $this->assertSame([(int) $courses['beta']->id], array_column($page['rows'], 'id'));
        $this->assertSame([0, 2], $page['rows'][0]['cf'], 'the row carries the field index and the value key');

        // The vocabulary is made cold on purpose: a shape refusal must not need it, and a check that
        // reached the vocabulary would pay core's handler here and fail the zero-read assertion.
        // Each refusal is measured as a fresh request pays it: filter_fields::validate() refuses a
        // duplicate too, before its own vocabulary read, so in a warm process a shape check moved after
        // require_login() and validate_context() would still cost nothing here; a new request's
        // validate_context() reads the user context, and that read is what the early refusal saves.
        // Every group takes the same path, the three reserved ids included.
        cache::make('block_compass', 'filterfields')->purge();
        foreach ([$groupid, dormancy::GROUP_DORMANT, dormancy::GROUP_ARCHIVED, dormancy::GROUP_INVISIBLE] as $group) {
            $plugin->simulate_new_request();
            $meter = budget::start();
            try {
                get_inventory_rows::execute($group, 0, 'all', 'name', [
                    ['field' => 'modality', 'value' => 1],
                    ['field' => 'modality', 'value' => 2],
                ]);
                $this->fail("a field named twice must be refused for group {$group}");
            } catch (invalid_parameter_exception $e) {
                $this->assertStringContainsString('filters', $e->getMessage());
            }
            $this->assertSame(0, $meter->reads(), "a refused shape must cost nothing, group {$group}");
        }

        $this->assertSame(
            'invalidparameter',
            $this->failing_call(['groupid' => $groupid, 'filters' => [['field' => 'campus', 'value' => 1]]])
        );
        $this->assertSame(
            'invalidparameter',
            $this->failing_call(['groupid' => $groupid, 'filters' => [['field' => 'modality', 'value' => 9]]])
        );
        // A name outside the shortname alphabet never reaches the allowlist: validate_parameters()
        // refuses any value that PARAM_ALPHANUMEXT cleaning would change.
        $this->assertSame(
            'invalidparameter',
            $this->failing_call(['groupid' => $groupid, 'filters' => [['field' => 'mod ality', 'value' => 1]]])
        );
    }

    /**
     * pend and cf survive the allowlist and are omitted where they do not apply.
     *
     * A row that is not an application has no pend key at all, which keeps the wire shape of an
     * ordinary row unchanged. A checkbox field always yields a cf pair, since a course with no
     * stored value takes the field's default. No row carries an enrol instance id, because the
     * link needs nothing from it.
     *
     * @return void
     */
    public function test_pend_and_cf_survive_the_allowlist_and_are_omitted_where_they_do_not_apply(): void {
        $this->resetAfterTest();
        [$user, $courses, $cata] = $this->fixture();
        $plugin = $this->getDataGenerator()->get_plugin_generator('block_compass');
        $field = $plugin->course_field('checkbox', 'certified');
        $plugin->field_value($field, (int) $courses['alpha']->id, 1);
        set_config('filter_fields', 'certified', 'block_compass');
        $this->setUser($user);

        $page = $this->call(['groupid' => (int) $cata->id]);

        $rows = array_column($page['rows'], null, 'id');
        $alpha = $rows[(int) $courses['alpha']->id];
        $beta = $rows[(int) $courses['beta']->id];
        $this->assertSame(['id', 'name', 'opened', 'new', 'fav', 'dorm', 'cf'], array_keys($alpha));
        $this->assertSame([0, 1], $alpha['cf']);
        // A checkbox with no stored value takes its default, as core displays it: "No", key 0.
        $this->assertSame(['id', 'name', 'opened', 'new', 'fav', 'dorm', 'cf'], array_keys($beta));
        $this->assertSame([0, 0], $beta['cf']);
        foreach ($rows as $row) {
            $this->assertArrayNotHasKey('pend', $row, 'a row that is not an application carries no pend key');
            $this->assertArrayNotHasKey('pendinstance', $row);
            $this->assertArrayNotHasKey('url', $row);
        }
    }

    /**
     * The three reserved group ids are accepted and any other negative is refused before any work.
     *
     * A negative id is not a category, so letting it through would answer an empty page that
     * reads like a category the user has no course in — a client bug made invisible. The three
     * reserved ones are the dormant, archived and hidden groups.
     *
     * @return void
     */
    public function test_the_reserved_group_ids_are_accepted_and_other_negatives_refused(): void {
        $this->resetAfterTest();
        [$user] = $this->fixture();
        $this->setUser($user);

        $this->assertSame(dormancy::GROUP_DORMANT, $this->call(['groupid' => dormancy::GROUP_DORMANT])['groupid']);
        $this->assertSame(dormancy::GROUP_ARCHIVED, $this->call(['groupid' => dormancy::GROUP_ARCHIVED])['groupid']);
        $this->assertSame(dormancy::GROUP_INVISIBLE, $this->call(['groupid' => dormancy::GROUP_INVISIBLE])['groupid']);

        $meter = budget::start();
        try {
            get_inventory_rows::execute(-4, 0, 'all', 'name');
            $this->fail('an unknown negative group id must be refused');
        } catch (invalid_parameter_exception $e) {
            $this->assertStringContainsString('groupid', $e->getMessage());
        }
        $this->assertSame(0, $meter->reads(), 'a refused group id must cost nothing');
        $this->assertSame('invalidparameter', $this->failing_call(['groupid' => -4]));
        $this->assertSame(
            [dormancy::GROUP_DORMANT, dormancy::GROUP_ARCHIVED, dormancy::GROUP_INVISIBLE],
            get_inventory_rows::RESERVED_GROUPS
        );
    }

    /**
     * A student asking for the Hidden group by its id gets an empty page; the course's teacher gets its rows, with invis.
     *
     * The id is public (the client holds it), so the capability is the guard, not the header: a
     * student who never saw a Hidden header can still ask for -3. Both users hold the same
     * enrolments; the teacher's page is the control, read through clean_returnvalue(), so it also
     * proves invis is on the allowlist.
     *
     * @return void
     */
    public function test_a_student_asking_for_the_hidden_group_gets_an_empty_page(): void {
        $this->resetAfterTest();
        $gen = $this->getDataGenerator();
        $plugin = $gen->get_plugin_generator('block_compass');
        $hidden = $gen->create_course(['fullname' => 'Hidden course', 'visible' => 0]);
        $student = $gen->create_user();
        $teacher = $gen->create_user();
        foreach ([$student, $teacher] as $user) {
            $plugin->enrol_at((int) $user->id, (int) $hidden->id, time() - DAYSECS);
        }
        $gen->role_assign('editingteacher', $teacher->id, \core\context\course::instance($hidden->id)->id);

        $this->setUser($student);
        $this->assertSame([], $this->call(['groupid' => dormancy::GROUP_INVISIBLE])['rows']);

        $this->setUser($teacher);
        $page = $this->call(['groupid' => dormancy::GROUP_INVISIBLE]);
        $this->assertSame([(int) $hidden->id], array_column($page['rows'], 'id'));
        $this->assertTrue($page['rows'][0]['invis']);
    }

    /**
     * A row's kd survives the allowlist, and a row of the default kind carries none.
     *
     * @return void
     */
    public function test_the_kind_of_a_row_survives_the_allowlist(): void {
        $this->resetAfterTest();
        [$user, $courses, $cata] = $this->fixture();
        require_once(__DIR__ . '/../fixtures/course_kinds_listener.php');
        course_kinds_listener::reset();
        \core\di::set(manager::class, manager::phpunit_get_instance([
            'block_compass_kinds' => __DIR__ . '/../fixtures/course_kinds_hooks.php',
        ]));
        $plugin = $this->getDataGenerator()->get_plugin_generator('block_compass');
        $model = $plugin->course_field('select', 'model', ['options' => "Course\nEvent", 'visibility' => 2]);
        course_kinds_listener::$field = 'model';
        course_kinds_listener::$kinds = [[1, 'course', 'curso', 'cursos'], [2, 'event', 'evento', 'eventos']];
        $plugin->field_value($model, (int) $courses['alpha']->id, 2);
        $plugin->field_value($model, (int) $courses['beta']->id, 1);
        $this->setUser($user);

        $rows = array_column($this->call(['groupid' => (int) $cata->id])['rows'], null, 'id');

        $this->assertSame(0, $rows[(int) $courses['alpha']->id]['kd']);
        $this->assertArrayNotHasKey('kd', $rows[(int) $courses['beta']->id]);
        $this->assertSame(1, course_kinds_listener::$calls);
    }

    /**
     * A sort outside name and recent is refused before any work, at both layers.
     *
     * @return void
     */
    public function test_a_sort_outside_the_vocabulary_is_refused_before_any_work(): void {
        $this->resetAfterTest();
        [$user, , $cata] = $this->fixture();
        $this->setUser($user);

        $meter = budget::start();
        try {
            get_inventory_rows::execute((int) $cata->id, 0, 'all', 'sideways');
            $this->fail('a sort outside the vocabulary must be refused');
        } catch (invalid_parameter_exception $e) {
            $this->assertStringContainsString('sort', $e->getMessage());
        }
        $this->assertSame(0, $meter->reads(), 'a refused sort must cost nothing');

        $this->assertSame('invalidparameter', $this->failing_call(['groupid' => (int) $cata->id, 'sort' => 'sideways']));
        $this->assertSame(['name', 'recent'], get_inventory_rows::SORTS);
    }

    /**
     * The page carries the documented keys, and its rows are full mode's rows for the same group.
     *
     * The key-set assertions are the point: execute_returns() is an allowlist, so a field added
     * to the domain and forgotten in the returns is dropped without a word. The comparison with
     * get_inventory pins that the client can render both payloads with the same components.
     *
     * @return void
     */
    public function test_a_page_has_the_documented_keys_and_full_modes_rows(): void {
        $this->resetAfterTest();
        [$user, $courses, $cata, $catb, $now] = $this->fixture();
        $this->setUser($user);

        $page = $this->call(['groupid' => (int) $cata->id]);

        $this->assertSame(['groupid', 'rows', 'hasmore', 'after'], array_keys($page));
        $this->assertSame((int) $cata->id, $page['groupid']);
        $this->assertFalse($page['hasmore']);
        $this->assertSame((int) $courses['beta']->id, $page['after']);
        $this->assertCount(2, $page['rows']);

        $rowkeys = ['id', 'name', 'opened', 'new', 'fav', 'dorm'];
        $this->assertSame($rowkeys, array_keys($page['rows'][0]));
        $this->assertSame($rowkeys, array_keys($page['rows'][1]));
        [$alpha, $beta] = $page['rows'];
        $this->assertSame((int) $courses['alpha']->id, $alpha['id']);
        $this->assertSame('Alpha course', $alpha['name']);
        $this->assertSame($now - HOURSECS, $alpha['opened']);
        $this->assertFalse($alpha['new']);
        $this->assertFalse($alpha['fav']);
        $this->assertSame((int) $courses['beta']->id, $beta['id']);
        $this->assertNull($beta['opened']);
        $this->assertTrue($beta['new']);
        $this->assertTrue($beta['fav']);

        // Full mode's rows for the same group, through the same cleaning, are these very rows.
        $inventory = external_api::clean_returnvalue(get_inventory::execute_returns(), get_inventory::execute());
        $this->assertSame('full', $inventory['mode']);
        $groups = array_column($inventory['groups'], null, 'id');
        $this->assertSame($groups[(int) $cata->id]['courses'], $page['rows']);

        // The other group has its own page.
        $other = $this->call(['groupid' => (int) $catb->id]);
        $this->assertSame([(int) $courses['gamma']->id], array_column($other['rows'], 'id'));
        $this->assertSame((int) $courses['gamma']->id, $other['after']);
    }

    /**
     * The chip and the sort reach the domain: a favourites page, a new page and a recent order.
     *
     * @return void
     */
    public function test_the_chip_and_the_sort_reach_the_domain(): void {
        $this->resetAfterTest();
        [$user, $courses, $cata] = $this->fixture();
        $this->setUser($user);
        $alphaid = (int) $courses['alpha']->id;
        $betaid = (int) $courses['beta']->id;

        $favourites = $this->call(['groupid' => (int) $cata->id, 'chip' => 'favourites']);
        $new = $this->call(['groupid' => (int) $cata->id, 'chip' => 'new']);
        $recent = $this->call(['groupid' => (int) $cata->id, 'sort' => 'recent']);

        $this->assertSame([$betaid], array_column($favourites['rows'], 'id'));
        $this->assertSame([$betaid], array_column($new['rows'], 'id'));
        // Recent: the opened course first, the never-opened one after it.
        $this->assertSame([$alphaid, $betaid], array_column($recent['rows'], 'id'));
    }

    /**
     * A group the user has no course in yields an empty page and no error.
     *
     * @return void
     */
    public function test_a_group_the_user_has_no_course_in_yields_an_empty_page(): void {
        $this->resetAfterTest();
        [$user] = $this->fixture();
        $unrelated = (int) $this->getDataGenerator()->create_category(['name' => 'Unrelated'])->id;
        $this->setUser($user);

        $page = $this->call(['groupid' => $unrelated]);

        $this->assertSame(['groupid' => $unrelated, 'rows' => [], 'hasmore' => false, 'after' => 0], $page);
    }

    /**
     * A cursor naming another user's course restarts the page and leaks nothing.
     *
     * The id is a real course in the same category, enrolled by somebody else: the
     * enumeration attempt an unvalidated cursor would be. The answer is the first page,
     * byte for byte, and the foreign course is on it nowhere.
     *
     * @return void
     */
    public function test_a_cursor_from_another_users_course_restarts_the_page_and_leaks_nothing(): void {
        $this->resetAfterTest();
        [$user, , $cata] = $this->fixture();
        $gen = $this->getDataGenerator();
        $other = $gen->create_user();
        $foreign = $gen->create_course(['fullname' => 'Foreign course', 'shortname' => 'compassforeign', 'category' => $cata->id]);
        $gen->get_plugin_generator('block_compass')->enrol_at((int) $other->id, (int) $foreign->id, time() - 40 * DAYSECS);
        $this->setUser($user);

        $first = $this->call(['groupid' => (int) $cata->id]);
        $restarted = $this->call(['groupid' => (int) $cata->id, 'after' => (int) $foreign->id]);

        $this->assertCount(2, $first['rows']);
        $this->assertSame($first, $restarted);
        $this->assertNotContains((int) $foreign->id, array_column($restarted['rows'], 'id'));
    }

    /**
     * Three reads per request with the user's layers cold and the shared layers warm, plus one.
     *
     * Protocol (classes/local/budget.php; tests/generator/lib.php, simulate_new_request()):
     * call once so core is warm; purge inventory and details only; reset the per-request memos
     * a second call in one process would otherwise inherit; measure the second call.
     * Accounting: the inventory fill, the preference load, the filter preload of the page's
     * contexts — three — plus the user context validate_context() reads once per request.
     * coursemeta and categorymeta are warm from the first call, the steady state of a busy site;
     * every cold shared layer adds one read (at most 6 + 1 fully cold, as get_inventory).
     *
     * @return void
     */
    public function test_a_page_stays_within_three_reads_with_the_user_layers_cold(): void {
        $this->resetAfterTest();
        $fixture = $this->fixture(true);
        $user = $fixture[0];
        $facultyid = (int) $fixture[5]->id;
        $this->setUser($user);
        $plugin = $this->getDataGenerator()->get_plugin_generator('block_compass');

        get_inventory_rows::execute($facultyid);
        $this->purge_user_caches();
        $plugin->simulate_new_request();

        $meter = budget::start();
        $page = get_inventory_rows::execute($facultyid);
        $reads = $meter->reads();

        $this->assert_page_is_the_faculty($page, $facultyid);
        $this->assertLessThanOrEqual(
            4,
            $reads,
            "get_inventory_rows cost {$reads} reads with the user layers cold and the shared layers warm; the budget is 3 + 1."
        );
    }

    /**
     * Four reads per request on a valid hit: the stamp instead of the fill, the two request costs, the context.
     *
     * The hit is proved before its number is trusted: the stored stamp still equals the
     * statement's, so the entry was validated rather than rebuilt, and the page is identical
     * to the warm call's.
     *
     * @return void
     */
    public function test_a_page_stays_within_three_reads_on_a_valid_hit_in_a_new_request(): void {
        $this->resetAfterTest();
        $fixture = $this->fixture(true);
        $user = $fixture[0];
        $facultyid = (int) $fixture[5]->id;
        $this->setUser($user);
        $plugin = $this->getDataGenerator()->get_plugin_generator('block_compass');

        $this->purge_plugin_caches();
        $warm = get_inventory_rows::execute($facultyid);
        $plugin->simulate_new_request();

        $meter = budget::start();
        $hit = get_inventory_rows::execute($facultyid);
        $reads = $meter->reads();

        $entry = cache::make('block_compass', 'inventory')->get((int) $user->id);
        $this->assertNotFalse($entry);
        $this->assertSame(inventory::stamp((int) $user->id), $entry['stamp']);
        $this->assertCount(3, $entry['rows']);
        $this->assertSame($warm, $hit);
        $this->assert_page_is_the_faculty($hit, $facultyid);
        $this->assertLessThanOrEqual(
            4,
            $reads,
            "get_inventory_rows cost {$reads} reads on a valid hit in a new request; the budget is 3 + 1."
        );
    }

    /**
     * Budget: opening the archived group costs what opening any group costs.
     *
     * The archived rows never travel in the first payload, so their first open is one rows
     * request — the same resolve() every page pays, over the same cached entry, plus the filter
     * preload of the names it ships. The archived population is resolved in the same get_many()
     * as the active one, so it costs no read of its own, and this is the assertion that would
     * catch a second lookup. Protocol as the other rows budgets: warm, then a new request, then
     * measure.
     *
     * @return void
     */
    public function test_opening_the_archived_group_stays_within_three_reads_on_a_valid_hit(): void {
        $this->resetAfterTest();
        [$user, $courses, $cata] = $this->fixture();
        $this->setUser($user);
        $plugin = $this->getDataGenerator()->get_plugin_generator('block_compass');
        $plugin->hide((int) $user->id, (int) $courses['gamma']->id);

        $this->purge_plugin_caches();
        $warm = get_inventory_rows::execute(dormancy::GROUP_ARCHIVED);
        $plugin->simulate_new_request();

        $meter = budget::start();
        $hit = get_inventory_rows::execute(dormancy::GROUP_ARCHIVED);
        $reads = $meter->reads();

        // Controls: the page is the archived course and nothing else, and a category page of the
        // same request shape still excludes it.
        $this->assertSame($warm, $hit);
        $this->assertSame([(int) $courses['gamma']->id], array_column($hit['rows'], 'id'));
        $category = get_inventory_rows::execute((int) $cata->id);
        $this->assertNotContains((int) $courses['gamma']->id, array_column($category['rows'], 'id'));
        $this->assertLessThanOrEqual(
            4,
            $reads,
            "opening the archived group cost {$reads} reads on a valid hit in a new request; the budget is 3 + 1."
        );
    }

    /**
     * Budget: opening the Hidden group costs what opening the Archived group costs.
     *
     * The hidden population comes out of the same get_many() as the rest, and the capability is
     * asked per hidden course of the current user from the session's access data: no read of its
     * own (ADR-021 decision 1.5). Same protocol as the archived budget, same fixture, with the
     * course hidden from students and taught by the user instead of archived; the two opens are
     * measured in the same test and compared.
     *
     * @return void
     */
    public function test_opening_the_hidden_group_costs_what_opening_the_archived_group_costs(): void {
        global $DB;

        $this->resetAfterTest();
        [$user, $courses] = $this->fixture();
        $this->setUser($user);
        $plugin = $this->getDataGenerator()->get_plugin_generator('block_compass');
        $gammaid = (int) $courses['gamma']->id;

        $plugin->hide((int) $user->id, $gammaid);
        $this->purge_plugin_caches();
        get_inventory_rows::execute(dormancy::GROUP_ARCHIVED);
        $plugin->simulate_new_request();
        $meter = budget::start();
        $archived = get_inventory_rows::execute(dormancy::GROUP_ARCHIVED);
        $archivedreads = $meter->reads();

        unset_user_preference('block_myoverview_hidden_course_' . $gammaid);
        $DB->set_field('course', 'visible', 0, ['id' => $gammaid]);
        $this->getDataGenerator()->role_assign('editingteacher', $user->id, \core\context\course::instance($gammaid)->id);
        accesslib_clear_all_caches_for_unit_testing();
        $this->setUser($user);
        $this->purge_plugin_caches();
        get_inventory_rows::execute(dormancy::GROUP_INVISIBLE);
        $plugin->simulate_new_request();
        $meter = budget::start();
        $hidden = get_inventory_rows::execute(dormancy::GROUP_INVISIBLE);
        $hiddenreads = $meter->reads();

        // Controls: each page is the one course, so each measured call did the work.
        $this->assertSame([$gammaid], array_column($archived['rows'], 'id'));
        $this->assertSame([$gammaid], array_column($hidden['rows'], 'id'));
        $this->assertTrue($hidden['rows'][0]['invis']);
        $this->assertSame($archivedreads, $hiddenreads, "Hidden cost {$hiddenreads} reads, Archived {$archivedreads}.");
        $this->assertLessThanOrEqual(4, $hiddenreads, "opening the hidden group cost {$hiddenreads} reads; the budget is 3 + 1.");
    }
}
