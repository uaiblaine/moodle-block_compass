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

namespace block_compass\external;

use advanced_testcase;
use block_compass\local\budget;
use block_compass\local\explore;
use core_cache\cache;
use core_external\external_api;
use local_unlistedcourses\category_access;
use local_unlistedcourses\category_discoverability;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * The top category that heads a group of All courses is named only to a viewer who may see it.
 *
 * Every case has a course two levels below a withheld top category and one two levels below a visible top
 * category, and goes through the three services of tier 3: the whole payload, the paged headers with a page
 * of rows, and the search. A withheld group falls back to the course's own category, the name core prints on
 * the course's card.
 *
 * @package    block_compass
 * @category   test
 * @copyright  2026 Anderson Blaine
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[CoversClass(explore::class)]
#[CoversClass(get_inventory::class)]
#[CoversClass(get_inventory_rows::class)]
#[CoversClass(search_inventory::class)]
final class withheld_group_test extends advanced_testcase {
    /**
     * Every test writes.
     *
     * @return void
     */
    protected function setUp(): void {
        parent::setUp();
        $this->resetAfterTest();
        $this->forget();
    }

    /**
     * resetAfterTest() restores neither superglobals nor the provider's request memo.
     *
     * @return void
     */
    protected function tearDown(): void {
        unset($_POST['sesskey']);
        category_access::reset_caches();
        parent::tearDown();
    }

    /**
     * Drop what an earlier request of the same process would have kept.
     *
     * @return void
     */
    private function forget(): void {
        foreach (['coursemeta', 'categorymeta', 'inventory'] as $area) {
            cache::make('block_compass', $area)->purge();
        }
        category_access::reset_caches();
    }

    /**
     * The two states that withhold a category from a learner.
     *
     * @return array Name => [unlisted].
     */
    public static function withheld(): array {
        return ['hidden' => [false], 'unlisted' => [true]];
    }

    /**
     * Call one of the services the way the browser does.
     *
     * @param string $class The external class.
     * @param array $args Its arguments.
     * @return array The cleaned answer.
     */
    private function call(string $class, array $args = []): array {
        $_POST['sesskey'] = sesskey();
        $name = 'block_compass_' . substr((string) strrchr('\\' . $class, '\\'), 1);
        $result = external_api::call_external_function($name, $args, true);
        $this->assertFalse($result['error'], json_encode($result['exception'] ?? null));

        return external_api::clean_returnvalue($class::execute_returns(), $result['data']);
    }

    /**
     * A learner with one course below each of two top categories, and the first one withheld.
     *
     * @param bool $unlisted Whether the first is unlisted; hidden otherwise.
     * @return array The learner, and the ids 'top', 'own' and 'course' of the withheld branch, 'opentop' and
     *     'opencourse' of the visible one.
     */
    private function fixture(bool $unlisted): array {
        global $DB;

        $gen = $this->getDataGenerator();
        $top = $gen->create_category(['name' => 'Sealed faculty']);
        $own = $gen->create_category(['name' => 'Evening classes', 'parent' => $top->id]);
        $opentop = $gen->create_category(['name' => 'Open faculty']);
        $openown = $gen->create_category(['name' => 'Morning classes', 'parent' => $opentop->id]);
        $course = $gen->create_course(['fullname' => 'Subject one', 'category' => $own->id]);
        $opencourse = $gen->create_course(['fullname' => 'Subject two', 'category' => $openown->id]);
        $learner = $gen->create_user();
        $gen->enrol_user($learner->id, $course->id, 'student');
        $gen->enrol_user($learner->id, $opencourse->id, 'student');

        $this->setAdminUser();
        if ($unlisted) {
            category_discoverability::set_state((int) $top->id, category_discoverability::STATE_UNLISTED);
        } else {
            // Core hides what is below too; a course somebody shows again is listed under a hidden top category.
            \core_course_category::get($top->id)->hide();
            course_change_visibility($course->id, true);
            $this->assertSame('0', $DB->get_field('course_categories', 'visible', ['id' => $top->id]));
        }
        $this->assertSame('1', $DB->get_field('course', 'visible', ['id' => $course->id]));
        $this->forget();

        return [$learner, [
            'top' => (int) $top->id, 'own' => (int) $own->id, 'course' => (int) $course->id,
            'opentop' => (int) $opentop->id, 'opencourse' => (int) $opencourse->id,
        ]];
    }

    /**
     * The groups and the names, by group id, that the three doors give the withheld and the open course.
     *
     * @param array $ids From fixture().
     * @param int $group The group the withheld branch's course must be in.
     * @param string $name That group's name.
     * @param string $who The viewer, for the messages.
     * @return void
     */
    private function assert_group(array $ids, int $group, string $name, string $who): void {
        $expected = [$group => $name, $ids['opentop'] => 'Open faculty'];

        set_config('inventory_max', 250, 'block_compass');
        $full = $this->call(get_inventory::class);
        $this->assertSame('full', $full['mode']);
        $this->assertEquals($expected, array_column($full['groups'], 'name', 'id'), "{$who}: full mode's groups.");
        $courses = array_column($full['groups'], 'courses', 'id');
        $this->assertSame([$ids['course']], array_column($courses[$group], 'id'), "{$who}: the course is in its group.");

        $hits = $this->call(search_inventory::class, ['query' => 'subject']);
        $this->assertEquals(
            [$ids['course'] => $group, $ids['opencourse'] => $ids['opentop']],
            array_column($hits['rows'], 'groupid', 'id'),
            "{$who}: the group each hit names."
        );

        set_config('inventory_max', 1, 'block_compass');
        $paged = $this->call(get_inventory::class);
        $this->assertSame('paged', $paged['mode']);
        $this->assertEquals($expected, array_column($paged['groups'], 'name', 'id'), "{$who}: paged mode's headers.");
        $page = $this->call(get_inventory_rows::class, ['groupid' => $group]);
        $this->assertSame([$ids['course']], array_column($page['rows'], 'id'), "{$who}: a page of that group.");
        $this->assertSame(
            $group === $ids['top'] ? 1 : 0,
            count($this->call(get_inventory_rows::class, ['groupid' => $ids['top']])['rows']),
            "{$who}: a page asked by the top category's id."
        );
    }

    /**
     * A learner who may not see the top category gets the course's own category, on every door.
     *
     * The controls: the same learner, once the category is theirs to see (shown again, or by a cohort of it),
     * gets the top category; the visible top category heads its group throughout.
     *
     * @param bool $unlisted Whether the category is unlisted; hidden otherwise.
     * @return void
     */
    #[DataProvider('withheld')]
    public function test_a_withheld_top_category_is_never_named(bool $unlisted): void {
        [$learner, $ids] = $this->fixture($unlisted);

        $this->setUser($learner);
        $this->assert_group($ids, $ids['own'], 'Evening classes', 'Withheld');

        if ($unlisted) {
            $gen = $this->getDataGenerator();
            $cohort = $gen->create_cohort(['contextid' => \core\context\coursecat::instance($ids['top'])->id]);
            cohort_add_member($cohort->id, $learner->id);
        } else {
            $this->setAdminUser();
            \core_course_category::get($ids['top'])->show();
            $this->setUser($learner);
        }
        $this->forget();
        $this->assert_group($ids, $ids['top'], 'Sealed faculty', 'Control: may see it');
    }

    /**
     * A viewer who sees hidden and unlisted categories keeps the top category, on every door.
     *
     * @param bool $unlisted Whether the category is unlisted; hidden otherwise.
     * @return void
     */
    #[DataProvider('withheld')]
    public function test_an_administrator_keeps_the_top_category(bool $unlisted): void {
        [, $ids] = $this->fixture($unlisted);
        $gen = $this->getDataGenerator();
        $admin = get_admin();
        $gen->enrol_user($admin->id, $ids['course'], 'student');
        $gen->enrol_user($admin->id, $ids['opencourse'], 'student');
        $this->setAdminUser();
        $this->forget();

        $this->assert_group($ids, $ids['top'], 'Sealed faculty', 'Administrator');
    }

    /**
     * Budget: asking whether a group is withheld costs the provider's one statement, and none on a flat site.
     *
     * The other budget tests of tier 3 run with the provider's request memo warm, so its reads are counted
     * here, with the memo dropped as a fresh request starts: one for the unlisted ids when nothing is
     * unlisted, three more (paths, cohorts, roles) while something is. Depth 2 is the flat site's shape:
     * every course sits in the category that heads its group, and the provider is not asked.
     *
     * @return void
     */
    public function test_the_withheld_question_costs_the_providers_reads_alone(): void {
        [$learner, $ids] = $this->fixture(false);
        $this->setUser($learner);
        $generator = $this->getDataGenerator()->get_plugin_generator('block_compass');
        $measure = function (int $depth) use ($learner, $generator): int {
            explore::build((int) $learner->id, time(), $depth);
            $generator->simulate_new_request();
            $warm = budget::start();
            explore::build((int) $learner->id, time(), $depth);
            $base = $warm->reads();
            $generator->simulate_new_request();
            category_access::reset_caches();
            $meter = budget::start();
            explore::build((int) $learner->id, time(), $depth);

            return $meter->reads() - $base;
        };

        $this->assertSame(0, $measure(2), 'Every course sits in its group: nothing is asked.');
        $this->assertSame(1, $measure(1), 'Nothing is unlisted: the unlisted ids alone.');

        $this->setAdminUser();
        category_discoverability::set_state($ids['opentop'], category_discoverability::STATE_UNLISTED);
        $this->setUser($learner);
        $this->assertSame(4, $measure(1), 'A category is unlisted: its paths, the cohorts and the roles as well.');
    }

    /**
     * Budget: unlisted categories above the group depth add no read each.
     *
     * The provider asks a capability at every unlisted category of a group's path. At depth 3 two of them lie
     * above the group, whose contexts the group's own entry does not bring. The answer is the control that the
     * path was read: the group is withheld.
     *
     * @return void
     */
    public function test_unlisted_ancestors_above_the_group_depth_cost_no_read_each(): void {
        $gen = $this->getDataGenerator();
        $ids = [];
        $parent = 0;
        foreach (['Campus', 'Faculty', 'Department', 'Programme'] as $name) {
            $parent = $ids[] = (int) $gen->create_category(['name' => $name, 'parent' => $parent])->id;
        }
        $course = $gen->create_course(['category' => $parent]);
        $learner = $gen->create_user();
        $gen->enrol_user($learner->id, $course->id, 'student');
        $this->setAdminUser();
        category_discoverability::set_state($ids[0], category_discoverability::STATE_UNLISTED);
        category_discoverability::set_state($ids[1], category_discoverability::STATE_UNLISTED);
        $this->setUser($learner);
        $generator = $gen->get_plugin_generator('block_compass');
        explore::build((int) $learner->id, time(), 3);
        $generator->simulate_new_request();
        $meter = budget::start();
        explore::build((int) $learner->id, time(), 3);
        $base = $meter->reads();

        $generator->simulate_new_request();
        category_access::reset_caches();
        $meter = budget::start();
        $built = explore::build((int) $learner->id, time(), 3);

        $this->assertSame(4, $meter->reads() - $base);
        $this->assertSame(['Programme'], array_column($built['groups'], 'name'));
    }
}
