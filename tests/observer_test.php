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
 * Tests for the cache invalidation observers.
 *
 * @package    block_compass
 * @category   test
 * @copyright  2026 Anderson Blaine
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace block_compass;

use advanced_testcase;
use block_compass\local\attention;
use block_compass\local\calendar_cache;
use block_compass\local\capability_generation;
use block_compass\local\cards;
use block_compass\local\catalogue_cache;
use block_compass\local\category_meta;
use block_compass\local\course_fields;
use block_compass\local\course_meta;
use block_compass\local\details;
use block_compass\local\filter_fields;
use block_compass\local\inventory;
use block_compass\local\news_cache;
use completion_completion;
use completion_info;
use core\context\course as context_course;
use core\event\course_viewed;
use core\event\user_updated;
use core_cache\cache;
use core_course_category;
use local_unlistedcourses\category_discoverability;
use local_unlistedcourses\discoverability;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * Course, category, completion and account events delete only the affected keys, never a whole
 * definition.
 *
 * Only a custom field change purges, and only the two field layers. Every case but the last
 * raises the event through the core code that fires it (update_course(), delete_course(),
 * core_course_category's update(), change_parent(), delete_full() and delete_move(),
 * completion_info::update_state(), completion_completion::mark_complete(), the custom field
 * handler, delete_user(), the enrolment plugin API, local_unlistedcourses' set_state()) rather than
 * calling the observer, so it also pins the db/events.php entry, which a direct call would not
 * notice missing; the open catalogue's course_created and course_deleted cases raise the event alone,
 * each saying why, which pins the entry too. Each case carries a control that must
 * survive, an entry the delete had no business touching, so an observer that purged the
 * definition fails. Absence in the course, category, course-fields and inventory layers is read
 * from the raw definition: their wrappers refill a miss from the database and would hide it.
 *
 * @package    block_compass
 * @category   test
 * @copyright  2026 Anderson Blaine
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[CoversClass(observer::class)]
final class observer_test extends advanced_testcase {
    /**
     * update_course() and completion_completion live outside the autoloaded tree.
     *
     * @return void
     */
    public static function setUpBeforeClass(): void {
        global $CFG;

        require_once($CFG->dirroot . '/course/lib.php');
        require_once($CFG->libdir . '/completionlib.php');
        parent::setUpBeforeClass();
    }

    /**
     * Start every case cold: MUC is reset between tests, so every definition is purged.
     *
     * The observers run after the commit, and on PostgreSQL the test case wraps each test in a
     * transaction it rolls back for the reset: inside it every observer would wait for a commit
     * that never comes. Resetting without the rollback lets the events reach them as on a site.
     *
     * @return void
     */
    protected function setUp(): void {
        parent::setUp();

        $this->resetAfterTest();
        $this->preventResetByRollback();
        cache::make('block_compass', 'coursemeta')->purge();
        cache::make('block_compass', 'categorymeta')->purge();
        cache::make('block_compass', 'details')->purge();
        cache::make('block_compass', 'coursefields')->purge();
        cache::make('block_compass', 'filterfields')->purge();
        cache::make('block_compass', 'inventory')->purge();
        cache::make('block_compass', 'calendarstrip')->purge();
        cache::make('block_compass', 'catalogue')->purge();
        cache::make('block_compass', 'news')->purge();
    }

    /**
     * Seed the open catalogue and one viewer's open-courses entry, the control no catalogue event may touch.
     *
     * @return int The viewer whose entry is the control.
     */
    private function seed_open_layers(): int {
        $userid = (int) $this->getDataGenerator()->create_user()->id;
        catalogue_cache::set([
            'rows' => [],
            'truncated' => false,
            'built' => 1760000000,
            'until' => PHP_INT_MAX,
            'past' => 7,
            'ahead' => 30,
            'timezone' => 'UTC',
            'from' => '2026-10-22',
            'to' => '2026-11-28',
            'digest' => 'seeded',
        ]);
        news_cache::set($userid, ['gen' => news_cache::begin($userid), 'digest' => 'seeded']);
        $this->assertNotFalse(catalogue_cache::get());
        $this->assertNotFalse(news_cache::get($userid));

        return $userid;
    }

    /**
     * The event dropped the catalogue and left the viewer's entry: a per-key delete, never a per-user one.
     *
     * @param int $userid The viewer seed_open_layers() returned.
     * @return void
     */
    private function assert_catalogue_dropped(int $userid): void {
        $this->assertFalse(catalogue_cache::get(), 'the open catalogue outlived the event');
        $this->assertNotFalse(news_cache::get($userid), 'a course event touched a per-user entry');
    }

    /**
     * The raw inventory layer, for asserting absence without refilling it.
     *
     * @return cache
     */
    private function inventory(): cache {
        return cache::make('block_compass', 'inventory');
    }

    /**
     * The raw course-fields layer, for asserting absence without refilling it.
     *
     * @return cache
     */
    private function coursefields(): cache {
        return cache::make('block_compass', 'coursefields');
    }

    /**
     * A select custom field with its first option on the given courses, and both field layers warm.
     *
     * @param int[] $courseids The courses to give the first option to.
     * @return int The field id.
     */
    private function seed_fields(array $courseids): int {
        $plugin = $this->getDataGenerator()->get_plugin_generator('block_compass');
        $field = $plugin->course_field('select', 'modality', ['options' => "Online\nOn campus"]);
        foreach ($courseids as $courseid) {
            $plugin->field_value($field, $courseid, 1);
        }
        $fieldid = (int) $field->get('id');
        $this->warm_fields($courseids, $fieldid);

        return $fieldid;
    }

    /**
     * Fill both field layers for the given courses and prove every entry is there.
     *
     * The precondition is load-bearing, as seed_categories()' is: an observer that purges
     * nothing passes an absence check against an entry that was never stored.
     *
     * @param int[] $courseids The courses.
     * @param int $fieldid The seeded field.
     * @return void
     */
    private function warm_fields(array $courseids, int $fieldid): void {
        $this->assertArrayHasKey('modality', filter_fields::eligible());
        $values = course_fields::get_many($courseids, [$fieldid]);
        foreach ($courseids as $courseid) {
            $this->assertSame([$fieldid => 1], $values[$courseid]);
            $this->assertNotFalse($this->coursefields()->get($courseid), "course {$courseid} was not seeded");
        }
        $this->assertNotFalse(cache::make('block_compass', 'filterfields')->get('fields'));
    }

    /**
     * The raw course layer, for asserting absence without refilling it.
     *
     * course_meta::get_many() fills its misses from the database, so it can
     * never observe a deletion; the definition itself has to be read.
     *
     * @return cache
     */
    private function coursemeta(): cache {
        return cache::make('block_compass', 'coursemeta');
    }

    /**
     * The raw category layer, for the same reason.
     *
     * @return cache
     */
    private function categorymeta(): cache {
        return cache::make('block_compass', 'categorymeta');
    }

    /**
     * Fill the category layer for the given ids and prove every one of them is there.
     *
     * The precondition is load-bearing: an observer that deletes nothing passes an
     * absence check against an entry that was never stored.
     *
     * @param int[] $ids Category ids.
     * @return void
     */
    private function seed_categories(array $ids): void {
        category_meta::get_many($ids);
        foreach ($ids as $id) {
            $this->assertNotFalse($this->categorymeta()->get($id), "category {$id} was not seeded");
        }
    }

    /**
     * Two courses with completion on, two enrolled users, and a manual-completion activity.
     *
     * @return array The two courses, the two users and the course module, in that order.
     */
    private function completion_fixture(): array {
        $gen = $this->getDataGenerator();
        set_config('enablecompletion', 1);
        $course = $gen->create_course(['enablecompletion' => 1]);
        $othercourse = $gen->create_course(['enablecompletion' => 1]);
        $user = $gen->create_user();
        $bystander = $gen->create_user();
        foreach ([$course, $othercourse] as $each) {
            $gen->enrol_user($user->id, $each->id, 'student');
            $gen->enrol_user($bystander->id, $each->id, 'student');
        }
        $assign = $gen->create_module('assign', ['course' => $course->id], ['completion' => 1]);
        $cm = get_coursemodule_from_id('assign', $assign->cmid, 0, false, MUST_EXIST);

        return [$course, $othercourse, $user, $bystander, $cm];
    }

    /**
     * Seed the three details entries the completion cases assert on.
     *
     * @param int $userid The acting user.
     * @param int $bystanderid Another user enrolled in the same courses.
     * @param int $courseid The course whose entry must go.
     * @param int $othercourseid A second course of the acting user.
     * @return void
     */
    private function seed_details(int $userid, int $bystanderid, int $courseid, int $othercourseid): void {
        details::set($userid, $courseid, 10);
        details::set($userid, $othercourseid, 20);
        details::set($bystanderid, $courseid, 30);
    }

    /**
     * A rename drops that course from the course layer, and touches nothing else.
     *
     * The controls are the second course's entry (one delete, not a purge) and the user's
     * progress entry: course events never touch per-user entries, or one course_updated on a
     * course with 100 000 enrolments would mean 100 000 deletes.
     *
     * @return void
     */
    public function test_course_updated_drops_only_that_course_from_the_course_layer(): void {
        $gen = $this->getDataGenerator();
        $renamed = $gen->create_course();
        $untouched = $gen->create_course();
        $user = $gen->create_user();
        $renamedid = (int) $renamed->id;
        $untouchedid = (int) $untouched->id;
        $userid = (int) $user->id;
        course_meta::get_many([$renamedid, $untouchedid]);
        details::set($userid, $renamedid, 42);
        $this->assertNotFalse($this->coursemeta()->get($renamedid));
        $this->assertNotFalse($this->coursemeta()->get($untouchedid));

        update_course((object) ['id' => $renamedid, 'fullname' => 'A different name']);

        $this->assertFalse($this->coursemeta()->get($renamedid));
        $this->assertNotFalse($this->coursemeta()->get($untouchedid));
        $this->assertSame(42, details::get_many($userid, [$renamedid])[$renamedid]);
    }

    /**
     * The two tasks of core that show and hide courses by their dates, which write no course_updated.
     *
     * @return array Name => [task class, the date field read, the visibility the task starts from].
     */
    public static function dated_visibility(): array {
        return [
            'hidden at its end' => [\core\task\hide_ended_courses_task::class, 'enddate', 1],
            'shown at its start' => [\core\task\show_started_courses_task::class, 'startdate', 0],
        ];
    }

    /**
     * A course core's task hides at its end, or shows at its start, leaves the course layer and the catalogue.
     *
     * The task writes the column with set_field() and raises course_ended or course_started alone, so the entry
     * would keep the old visibility until its TTL. The controls: the row says the task ran, and a course whose
     * date is not due keeps its entry.
     *
     * @param string $task The task's class.
     * @param string $field The date the task reads.
     * @param int $visible The courses' visibility before the task.
     * @return void
     */
    #[DataProvider('dated_visibility')]
    public function test_a_course_shown_or_hidden_by_its_date_drops_its_entry(string $task, string $field, int $visible): void {
        global $DB;

        $gen = $this->getDataGenerator();
        $due = (int) $gen->create_course(['visible' => $visible])->id;
        $later = (int) $gen->create_course(['visible' => $visible])->id;
        $DB->set_field('course', $field, time() - HOURSECS, ['id' => $due]);
        $DB->set_field('course', $field, time() + WEEKSECS, ['id' => $later]);
        $this->coursemeta()->purge();
        course_meta::get_many([$due, $later]);
        $this->assertNotFalse($this->coursemeta()->get($due));
        $viewer = $this->seed_open_layers();

        $timezone = date_default_timezone_get();
        ob_start();
        (new $task())->execute();
        ob_end_clean();
        date_default_timezone_set($timezone);

        $this->assertSame(1 - $visible, (int) $DB->get_field('course', 'visible', ['id' => $due]), 'Control: the task ran.');
        $this->assertFalse($this->coursemeta()->get($due), 'The entry kept the old visibility.');
        $this->assertNotFalse($this->coursemeta()->get($later), 'Control: a course not due keeps its entry.');
        $this->assert_catalogue_dropped($viewer);
    }

    /**
     * A course update drops that course from the course-fields layer too, and no other.
     *
     * update_course() saves the custom field values before it raises course_updated, which is
     * what makes one delete enough (see observer::course_updated()). Control: the same update
     * changes the course's value, and the next read returns the new one, not the cached one.
     *
     * @return void
     */
    public function test_course_updated_drops_only_that_course_from_the_course_fields_layer(): void {
        $this->setAdminUser();
        $gen = $this->getDataGenerator();
        $changed = (int) $gen->create_course()->id;
        $untouched = (int) $gen->create_course()->id;
        $fieldid = $this->seed_fields([$changed, $untouched]);

        update_course((object) ['id' => $changed, 'customfield_modality' => 2]);

        $this->assertFalse($this->coursefields()->get($changed));
        $this->assertNotFalse($this->coursefields()->get($untouched));
        $this->assertSame([$fieldid => 2], course_fields::get_many([$changed], [$fieldid])[$changed]);
        $this->assertSame([$fieldid => 1], course_fields::get_many([$untouched], [$fieldid])[$untouched]);
    }

    /**
     * A course deletion drops that course from the course-fields layer, and leaves the others alone.
     *
     * @return void
     */
    public function test_course_deleted_drops_only_that_course_from_the_course_fields_layer(): void {
        $gen = $this->getDataGenerator();
        $doomed = $gen->create_course();
        $untouched = (int) $gen->create_course()->id;
        $this->seed_fields([(int) $doomed->id, $untouched]);

        delete_course($doomed, false);

        $this->assertFalse($this->coursefields()->get((int) $doomed->id));
        $this->assertNotFalse($this->coursefields()->get($untouched));
    }

    /**
     * A custom field created, updated or deleted, or its category deleted, drops the whole
     * vocabulary and every course's values.
     *
     * Each of the four events is raised through core's own path: save_field_configuration() for
     * created and updated (customfield/classes/api.php), delete_field_configuration() and
     * delete_category(). The control on each: the layers are seeded and non-empty before the
     * event, and the vocabulary read after it reflects the change.
     *
     * @return void
     */
    public function test_a_custom_field_change_drops_the_vocabulary_and_every_courses_values(): void {
        $this->setAdminUser();
        $gen = $this->getDataGenerator();
        $plugin = $gen->get_plugin_generator('block_compass');
        $courseid = (int) $gen->create_course()->id;
        $fieldid = $this->seed_fields([$courseid]);
        $handler = \core_course\customfield\course_handler::create();
        $vocabulary = cache::make('block_compass', 'filterfields');

        // Created: a second field appears in the vocabulary.
        $second = $plugin->course_field('checkbox', 'certified');
        $this->assertFalse($vocabulary->get('fields'), 'field_created must drop the vocabulary');
        $this->assertFalse($this->coursefields()->get($courseid), 'field_created must drop the values');
        $this->assertArrayHasKey('certified', filter_fields::eligible());
        $this->warm_fields([$courseid], $fieldid);

        // Updated: the option list changes, and the vocabulary follows.
        $field = \core_customfield\field_controller::create($fieldid);
        $record = $field->to_record();
        $record->configdata = json_decode($record->configdata, true);
        $record->configdata['options'] = "Online\nOn campus\nHybrid";
        $record->configdata = json_encode($record->configdata);
        $handler->save_field_configuration($field, $record);
        $this->assertFalse($vocabulary->get('fields'), 'field_updated must drop the vocabulary');
        $this->assertFalse($this->coursefields()->get($courseid), 'field_updated must drop the values');
        $this->assertSame([1 => 'Online', 2 => 'On campus', 3 => 'Hybrid'], filter_fields::eligible()['modality']['options']);
        $this->warm_fields([$courseid], $fieldid);

        // Deleted: the second field leaves the vocabulary.
        $handler->delete_field_configuration(\core_customfield\field_controller::create((int) $second->get('id')));
        $this->assertFalse($vocabulary->get('fields'), 'field_deleted must drop the vocabulary');
        $this->assertFalse($this->coursefields()->get($courseid), 'field_deleted must drop the values');
        $this->assertArrayNotHasKey('certified', filter_fields::eligible());
        $this->warm_fields([$courseid], $fieldid);

        // Category deleted: everything in it goes.
        $categoryid = (int) $field->get('categoryid');
        $handler->delete_category(\core_customfield\category_controller::create($categoryid));
        $this->assertFalse($vocabulary->get('fields'), 'category_deleted must drop the vocabulary');
        $this->assertFalse($this->coursefields()->get($courseid), 'category_deleted must drop the values');
        // The site may carry fields of its own; this test's are gone with their category.
        $this->assertArrayNotHasKey('modality', filter_fields::eligible());
        $this->assertArrayNotHasKey('certified', filter_fields::eligible());
    }

    /**
     * A deletion drops that course from the course layer, and leaves the others alone.
     *
     * The coursemeta definition has no invalidation events, so this observer is the only thing that
     * drops a deleted course's entry before its 10-minute TTL does.
     *
     * @return void
     */
    public function test_course_deleted_drops_only_that_course_from_the_course_layer(): void {
        $gen = $this->getDataGenerator();
        $doomed = $gen->create_course();
        $untouched = $gen->create_course();
        $doomedid = (int) $doomed->id;
        $untouchedid = (int) $untouched->id;
        course_meta::get_many([$doomedid, $untouchedid]);
        $this->assertNotFalse($this->coursemeta()->get($doomedid));

        delete_course($doomed, false);

        $this->assertFalse($this->coursemeta()->get($doomedid));
        $this->assertNotFalse($this->coursemeta()->get($untouchedid));
    }

    /**
     * Renaming a category drops its entry from the category layer, and its courses' entries.
     *
     * core_course_category::update() writes the row and raises course_category_updated with the
     * category as objectid. The event does not say what changed, so the courses of the category
     * go as they do for a hide. Two controls: the sibling's entry stays, and so does the
     * course-layer entry of a course in the sibling (a rename is a set of deletes, never a purge).
     *
     * @return void
     */
    public function test_course_category_updated_drops_only_that_category_from_the_category_layer(): void {
        global $DB;

        $this->setAdminUser();
        $gen = $this->getDataGenerator();
        $renamed = (int) $gen->create_category()->id;
        $sibling = (int) $gen->create_category()->id;
        $courseid = (int) $gen->create_course(['category' => $renamed])->id;
        $othercourseid = (int) $gen->create_course(['category' => $sibling])->id;
        $this->seed_categories([$renamed, $sibling]);
        course_meta::get_many([$courseid, $othercourseid]);
        $this->assertNotFalse($this->coursemeta()->get($courseid));

        core_course_category::get($renamed, MUST_EXIST, true)->update(['name' => 'A different name']);

        // Control: the rename really happened, so the event really fired.
        $this->assertSame('A different name', $DB->get_field('course_categories', 'name', ['id' => $renamed]));
        $this->assertFalse($this->categorymeta()->get($renamed));
        $this->assertNotFalse($this->categorymeta()->get($sibling));
        $this->assertFalse($this->coursemeta()->get($courseid));
        $this->assertNotFalse($this->coursemeta()->get($othercourseid));
    }

    /**
     * Hiding a category, then showing it, drops the course-layer entries of its whole subtree.
     *
     * core_course_category::hide() and show() write course.visible for the category and its
     * descendants and raise one course_category_updated, with no course_updated for any course.
     * The entries hold visible and core raises no event per course, so this observer is the only thing
     * that keeps a hidden course from being listed before the 10-minute TTL ends. Controls: the database really changed, and a
     * course outside the subtree keeps its entry.
     *
     * @return void
     */
    public function test_hiding_and_showing_a_category_drops_its_subtree_from_the_course_layer(): void {
        global $DB;

        $this->setAdminUser();
        $gen = $this->getDataGenerator();
        $top = (int) $gen->create_category()->id;
        $leaf = (int) $gen->create_category(['parent' => $top])->id;
        $unrelated = (int) $gen->create_category()->id;
        $direct = (int) $gen->create_course(['category' => $top])->id;
        $nested = (int) $gen->create_course(['category' => $leaf])->id;
        $outside = (int) $gen->create_course(['category' => $unrelated])->id;
        course_meta::get_many([$direct, $nested, $outside]);
        $this->assertSame(1, $this->coursemeta()->get($direct)['visible']);
        $this->assertSame(1, $this->coursemeta()->get($nested)['visible']);

        core_course_category::get($top, MUST_EXIST, true)->hide();

        // Control: core hid both courses, and raised no event that names either.
        $this->assertSame('0', (string) $DB->get_field('course', 'visible', ['id' => $direct]));
        $this->assertSame('0', (string) $DB->get_field('course', 'visible', ['id' => $nested]));
        $this->assertFalse($this->coursemeta()->get($direct));
        $this->assertFalse($this->coursemeta()->get($nested));
        $this->assertNotFalse($this->coursemeta()->get($outside));
        $this->assertSame(0, course_meta::get_many([$direct, $nested])[$nested]['visible']);

        core_course_category::get($top, MUST_EXIST, true)->show();

        $this->assertSame('1', (string) $DB->get_field('course', 'visible', ['id' => $nested]));
        $this->assertFalse($this->coursemeta()->get($direct));
        $this->assertFalse($this->coursemeta()->get($nested));
        $this->assertNotFalse($this->coursemeta()->get($outside));
    }

    /**
     * Moving a category under a hidden parent drops its courses from the course layer.
     *
     * change_parent() hides the moved subtree's courses through hide_raw() and rewrites their
     * context paths, again with one course_category_updated and no course_updated.
     *
     * @return void
     */
    public function test_moving_a_category_under_a_hidden_parent_drops_its_courses_from_the_course_layer(): void {
        global $DB;

        $this->setAdminUser();
        $gen = $this->getDataGenerator();
        $hidden = (int) $gen->create_category(['visible' => 0])->id;
        $moved = (int) $gen->create_category()->id;
        $courseid = (int) $gen->create_course(['category' => $moved])->id;
        $outside = (int) $gen->create_course()->id;
        course_meta::get_many([$courseid, $outside]);
        $this->assertSame(1, $this->coursemeta()->get($courseid)['visible']);

        core_course_category::get($moved, MUST_EXIST, true)->change_parent($hidden);

        // Control: the move hid the course.
        $this->assertSame('0', (string) $DB->get_field('course', 'visible', ['id' => $courseid]));
        $this->assertFalse($this->coursemeta()->get($courseid));
        $this->assertNotFalse($this->coursemeta()->get($outside));
    }

    /**
     * Every observer in db/events.php waits for the commit.
     *
     * Core runs an entry without the key at once, inside whatever transaction the caller holds
     * (lib/classes/event/manager.php), so the key is the whole difference; the behaviour test
     * below exercises one entry, this one holds the rest.
     *
     * @return void
     */
    public function test_every_observer_runs_after_the_commit(): void {
        global $CFG;

        $observers = null;
        require($CFG->dirroot . '/blocks/compass/db/events.php');

        $this->assertNotEmpty($observers);
        foreach ($observers as $observer) {
            $this->assertArrayHasKey('internal', $observer, $observer['eventname']);
            $this->assertFalse($observer['internal'], $observer['eventname']);
        }
    }

    /**
     * A category hidden inside a transaction drops its courses' entries only once it commits.
     *
     * Core's category and bulk web services write inside a delegated transaction; a delete run
     * before the commit leaves another request free to store the old row again, and a store after the
     * delete lasts until the TTL. Control: inside the transaction the row already says hidden, so the
     * entry that stays is the observer waiting, not a hide that changed nothing.
     *
     * @return void
     */
    public function test_a_category_hidden_inside_a_transaction_drops_its_courses_after_the_commit(): void {
        global $DB;

        $this->setAdminUser();
        $gen = $this->getDataGenerator();
        $categoryid = (int) $gen->create_category()->id;
        $courseid = (int) $gen->create_course(['category' => $categoryid])->id;
        course_meta::get_many([$courseid]);
        $this->assertSame(1, $this->coursemeta()->get($courseid)['visible']);

        $transaction = $DB->start_delegated_transaction();
        core_course_category::get($categoryid, MUST_EXIST, true)->hide();

        $this->assertSame('0', (string) $DB->get_field('course', 'visible', ['id' => $courseid]));
        $this->assertNotFalse($this->coursemeta()->get($courseid));

        $transaction->allow_commit();

        $this->assertFalse($this->coursemeta()->get($courseid));
    }

    /**
     * Moving a category drops its entry and its descendants', and leaves the rest of the tree alone.
     *
     * change_parent() rewrites the descendants' path and depth through fix_course_sortorder()
     * (_fix_course_cats() in lib/datalib.php), then raises course_category_updated for the moved
     * category only. Nothing fires for a descendant, whose stored path is wrong from that moment,
     * so the observer has to reach the subtree itself. Control: the leaf's row now sits under the
     * new parent. The old parent, the new parent and an unrelated category keep their paths and
     * their entries, so the drop is not a purge.
     *
     * @return void
     */
    public function test_moving_a_category_drops_it_and_its_descendants_from_the_category_layer(): void {
        global $DB;

        $this->setAdminUser();
        $gen = $this->getDataGenerator();
        $top = (int) $gen->create_category()->id;
        $mid = (int) $gen->create_category(['parent' => $top])->id;
        $leaf = (int) $gen->create_category(['parent' => $mid])->id;
        $newparent = (int) $gen->create_category()->id;
        $unrelated = (int) $gen->create_category()->id;
        $this->seed_categories([$top, $mid, $leaf, $newparent, $unrelated]);
        $this->assertSame("/{$top}/{$mid}/{$leaf}", $DB->get_field('course_categories', 'path', ['id' => $leaf]));

        core_course_category::get($mid, MUST_EXIST, true)->change_parent($newparent);

        // Control: the descendant's row was rewritten, which is why its entry cannot stay.
        $this->assertSame("/{$newparent}/{$mid}/{$leaf}", $DB->get_field('course_categories', 'path', ['id' => $leaf]));
        $this->assertFalse($this->categorymeta()->get($mid));
        $this->assertFalse($this->categorymeta()->get($leaf));
        $this->assertNotFalse($this->categorymeta()->get($top));
        $this->assertNotFalse($this->categorymeta()->get($newparent));
        $this->assertNotFalse($this->categorymeta()->get($unrelated));
    }

    /**
     * Deleting a category drops its entry, and leaves its sibling's alone.
     *
     * delete_full() deletes the row and the context, then raises course_category_deleted
     * (course/classes/category.php:2020-2092) — the only invalidation a deleted category
     * gets, since nothing will ever update it again.
     *
     * @return void
     */
    public function test_course_category_deleted_drops_only_that_category_from_the_category_layer(): void {
        global $DB;

        $this->setAdminUser();
        $gen = $this->getDataGenerator();
        $doomed = (int) $gen->create_category()->id;
        $sibling = (int) $gen->create_category()->id;
        $this->seed_categories([$doomed, $sibling]);

        core_course_category::get($doomed, MUST_EXIST, true)->delete_full(false);

        // Control: the row is gone, so the event fired.
        $this->assertFalse($DB->record_exists('course_categories', ['id' => $doomed]));
        $this->assertFalse($this->categorymeta()->get($doomed));
        $this->assertNotFalse($this->categorymeta()->get($sibling));
    }

    /**
     * delete_move() drops the deleted category and the children it moved out, through two events.
     *
     * Each child is re-parented with change_parent_raw() and gets its own
     * course_category_updated (course/classes/category.php:2208-2217) before the category's
     * course_category_deleted fires (:2259-2267): the child goes through the update observer,
     * the parent through the delete observer, and a child left cached would be served with
     * its old path. Controls: the child's row now sits under the target, and an unrelated
     * category's entry stays.
     *
     * @return void
     */
    public function test_delete_move_drops_the_deleted_category_and_the_children_it_moved(): void {
        global $DB;

        $this->setAdminUser();
        $gen = $this->getDataGenerator();
        $doomed = (int) $gen->create_category()->id;
        $child = (int) $gen->create_category(['parent' => $doomed])->id;
        $target = (int) $gen->create_category()->id;
        $unrelated = (int) $gen->create_category()->id;
        $this->seed_categories([$doomed, $child, $target, $unrelated]);

        core_course_category::get($doomed, MUST_EXIST, true)->delete_move($target, false);

        // Controls: the row is gone and the child was re-parented, so both events fired.
        $this->assertFalse($DB->record_exists('course_categories', ['id' => $doomed]));
        $this->assertSame($target, (int) $DB->get_field('course_categories', 'parent', ['id' => $child]));
        $this->assertFalse($this->categorymeta()->get($doomed));
        $this->assertFalse($this->categorymeta()->get($child));
        $this->assertNotFalse($this->categorymeta()->get($unrelated));
    }

    /**
     * Completing an activity drops that user's progress in that course, and no one else's.
     *
     * completion_info::update_state() raises course_module_completion_updated from
     * internal_set_data(), with the module context and relateduserid.
     *
     * @return void
     */
    public function test_module_completion_drops_only_that_user_and_course(): void {
        [$course, $othercourse, $user, $bystander, $cm] = $this->completion_fixture();
        $courseid = (int) $course->id;
        $othercourseid = (int) $othercourse->id;
        $userid = (int) $user->id;
        $bystanderid = (int) $bystander->id;
        $this->seed_details($userid, $bystanderid, $courseid, $othercourseid);
        $this->setUser($user);

        (new completion_info($course))->update_state($cm, COMPLETION_COMPLETE, $userid);

        $this->assertFalse(details::get_many($userid, [$courseid])[$courseid]);
        $this->assertSame(20, details::get_many($userid, [$othercourseid])[$othercourseid]);
        $this->assertSame(30, details::get_many($bystanderid, [$courseid])[$courseid]);
    }

    /**
     * Completing a course drops that user's progress in it, and no one else's.
     *
     * completion_completion::mark_complete() raises course_completed through
     * create_from_completion() (completion/completion_completion.php).
     *
     * @return void
     */
    public function test_course_completion_drops_only_that_user_and_course(): void {
        [$course, $othercourse, $user, $bystander] = $this->completion_fixture();
        $courseid = (int) $course->id;
        $othercourseid = (int) $othercourse->id;
        $userid = (int) $user->id;
        $bystanderid = (int) $bystander->id;
        $this->seed_details($userid, $bystanderid, $courseid, $othercourseid);

        $completion = new completion_completion(['course' => $courseid, 'userid' => $userid]);
        $completion->mark_complete();

        $this->assertFalse(details::get_many($userid, [$courseid])[$courseid]);
        $this->assertSame(20, details::get_many($userid, [$othercourseid])[$othercourseid]);
        $this->assertSame(30, details::get_many($bystanderid, [$courseid])[$courseid]);
    }

    /**
     * Deleting an account drops its inventory entry and the progress of every course it lists.
     *
     * delete_user() raises user_deleted after it has removed the enrolments, so the observer
     * learns the courses from the cached entry alone. The precondition that gives the absence a
     * meaning: before the delete, each user's entry lists both courses and each progress entry is
     * there. The control is a second user enrolled in the same courses, whose entry and progress
     * survive, so a delete keyed on anything but the deleted user's id, or a purge, fails. The
     * account row marked deleted proves the event fired.
     *
     * Changes that must make it fail: the user_deleted entry removed from db/events.php; the
     * observer's inventory delete or its details delete removed; the entry read after it is dropped.
     *
     * @return void
     */
    public function test_deleting_an_account_drops_its_inventory_entry_and_the_progress_it_lists(): void {
        global $DB;

        $gen = $this->getDataGenerator();
        $first = (int) $gen->create_course()->id;
        $second = (int) $gen->create_course()->id;
        $doomed = $gen->create_user();
        $doomedid = (int) $doomed->id;
        $bystanderid = (int) $gen->create_user()->id;
        foreach ([$doomedid, $bystanderid] as $userid) {
            $gen->enrol_user($userid, $first);
            $gen->enrol_user($userid, $second);
            inventory::fill($userid);
            details::set($userid, $first, 10);
            details::set($userid, $second, 20);
            $this->assertEqualsCanonicalizing([$first, $second], inventory::cached_courseids($userid));
            $this->assertSame(10, details::get_many($userid, [$first])[$first]);
            $this->assertSame(20, details::get_many($userid, [$second])[$second]);
        }

        delete_user($doomed);

        $this->assertSame(1, (int) $DB->get_field('user', 'deleted', ['id' => $doomedid]));
        $this->assertFalse($this->inventory()->get($doomedid), 'the deleted account kept its inventory entry');
        $this->assertFalse(details::get_many($doomedid, [$first])[$first], 'the deleted account kept its progress');
        $this->assertFalse(details::get_many($doomedid, [$second])[$second], 'the deleted account kept its progress');
        $this->assertNotFalse($this->inventory()->get($bystanderid));
        $this->assertSame(10, details::get_many($bystanderid, [$first])[$first]);
        $this->assertSame(20, details::get_many($bystanderid, [$second])[$second]);
    }

    /**
     * An event naming no user, or no course, deletes nothing.
     *
     * Both registered events always carry both, so no real path exercises the guard; the direct
     * calls are the only way to prove it does not turn a course-wide or a user-wide event into a
     * delete of an arbitrary key. The entries seeded beside the user's own are the ones an
     * unguarded observer would delete: 0_<courseid> for an event with no user, <userid>_0 for one
     * with no course. The last call is the control: an event naming both deletes that one entry.
     *
     * Changes that must make it fail: either half of the guard removed.
     *
     * @return void
     */
    public function test_completion_updated_ignores_an_event_that_names_no_user_or_no_course(): void {
        $gen = $this->getDataGenerator();
        $courseid = (int) $gen->create_course()->id;
        $userid = (int) $gen->create_user()->id;
        $context = context_course::instance($courseid);
        details::set($userid, $courseid, 55);
        details::set(0, $courseid, 56);
        details::set($userid, 0, 57);

        $nouser = course_viewed::create(['context' => $context]);
        $nocourse = user_updated::create_from_userid($userid);
        // Precondition: each event lacks exactly the half it is here for.
        $this->assertEmpty($nouser->relateduserid);
        $this->assertSame($courseid, (int) $nouser->courseid);
        $this->assertSame($userid, (int) $nocourse->relateduserid);
        $this->assertEmpty($nocourse->courseid);

        observer::completion_updated($nouser);
        observer::completion_updated($nocourse);

        $this->assertSame(56, details::get_many(0, [$courseid])[$courseid], 'an event with no user deleted 0_<courseid>');
        $this->assertSame(57, details::get_many($userid, [0])[0], 'an event with no course deleted <userid>_0');
        $this->assertSame(55, details::get_many($userid, [$courseid])[$courseid]);

        observer::completion_updated(course_viewed::create(['context' => $context, 'relateduserid' => $userid]));

        $this->assertFalse(details::get_many($userid, [$courseid])[$courseid]);
        $this->assertSame(56, details::get_many(0, [$courseid])[$courseid]);
        $this->assertSame(57, details::get_many($userid, [0])[0]);
    }

    /**
     * Deleting an account drops its calendar strip entry, and only its own.
     *
     * The bystander's entry is the control: a purge, or a delete keyed on anything but the deleted
     * user's id, fails on it. The account row marked deleted proves the event fired.
     *
     * Changes that must make it fail: the calendar delete removed from observer::user_deleted().
     *
     * @return void
     */
    public function test_deleting_an_account_drops_its_calendar_strip_entry(): void {
        global $DB;

        $gen = $this->getDataGenerator();
        $doomed = $gen->create_user();
        $doomedid = (int) $doomed->id;
        $bystanderid = (int) $gen->create_user()->id;
        foreach ([$doomedid, $bystanderid] as $userid) {
            $entry = calendar_cache::entry([], [], 1, '2026-10-03', 'UTC', 1760000000, mark: calendar_cache::begin($userid));
            calendar_cache::set($userid, $entry);
            $this->assertNotFalse(calendar_cache::get($userid));
        }

        delete_user($doomed);

        $this->assertSame(1, (int) $DB->get_field('user', 'deleted', ['id' => $doomedid]));
        // Read raw: the reader would send the batch the account's enrolment and role events queued.
        $raw = cache::make('block_compass', 'calendarstrip');
        $this->assertFalse($raw->get($doomedid), 'the account\'s strip waited for a batch');
        $this->assertFalse(calendar_cache::get($doomedid), 'the deleted account kept its calendar strip');
        $this->assertNotFalse(calendar_cache::get($bystanderid));
    }

    /**
     * A new course drops the open catalogue (ADR-017 decision 4).
     *
     * The event is raised alone: core's course creation also adds the default enrolment instances,
     * whose own events would drop the entry and hide a missing course_created entry in db/events.php.
     *
     * @return void
     */
    public function test_course_created_drops_the_open_catalogue(): void {
        $course = $this->getDataGenerator()->create_course();
        $userid = $this->seed_open_layers();

        \core\event\course_created::create([
            'objectid' => $course->id,
            'context' => context_course::instance($course->id),
            'other' => ['shortname' => $course->shortname, 'fullname' => $course->fullname],
        ])->trigger();

        $this->assert_catalogue_dropped($userid);
    }

    /**
     * A course update drops the open catalogue, and no per-user entry.
     *
     * @return void
     */
    public function test_course_updated_drops_the_open_catalogue(): void {
        $course = $this->getDataGenerator()->create_course();
        $userid = $this->seed_open_layers();

        update_course((object) ['id' => $course->id, 'startdate' => 1760000000]);

        $this->assert_catalogue_dropped($userid);
    }

    /**
     * A course deletion drops the open catalogue.
     *
     * The event is raised alone: delete_course() deletes the enrolment instances first, whose own
     * events would drop the entry and hide a missing delete in observer::course_deleted().
     *
     * @return void
     */
    public function test_course_deleted_drops_the_open_catalogue(): void {
        $course = $this->getDataGenerator()->create_course();
        $userid = $this->seed_open_layers();

        \core\event\course_deleted::create([
            'objectid' => $course->id,
            'context' => context_course::instance($course->id),
            'other' => ['shortname' => $course->shortname, 'fullname' => $course->fullname, 'idnumber' => ''],
        ])->trigger();

        $this->assert_catalogue_dropped($userid);
    }

    /**
     * A category update (a move rewrites the paths the catalogue filtered on) drops the open catalogue.
     *
     * @return void
     */
    public function test_course_category_updated_drops_the_open_catalogue(): void {
        $category = $this->getDataGenerator()->create_category();
        $userid = $this->seed_open_layers();

        core_course_category::get($category->id, MUST_EXIST, true)->update(['name' => 'Renamed']);

        $this->assert_catalogue_dropped($userid);
    }

    /**
     * A new enrolment instance drops the open catalogue.
     *
     * @return void
     */
    public function test_enrol_instance_created_drops_the_open_catalogue(): void {
        $course = $this->getDataGenerator()->create_course();
        $userid = $this->seed_open_layers();

        enrol_get_plugin('self')->add_instance($course, ['status' => ENROL_INSTANCE_ENABLED, 'customint6' => 1]);

        $this->assert_catalogue_dropped($userid);
    }

    /**
     * An enrolment instance switched off drops the open catalogue.
     *
     * @return void
     */
    public function test_enrol_instance_updated_drops_the_open_catalogue(): void {
        global $DB;

        $course = $this->getDataGenerator()->create_course();
        $plugin = enrol_get_plugin('self');
        $instanceid = $plugin->add_instance($course, ['status' => ENROL_INSTANCE_ENABLED, 'customint6' => 1]);
        $instance = $DB->get_record('enrol', ['id' => $instanceid], '*', MUST_EXIST);
        $userid = $this->seed_open_layers();

        $plugin->update_status($instance, ENROL_INSTANCE_DISABLED);

        $this->assert_catalogue_dropped($userid);
    }

    /**
     * A deleted enrolment instance drops the open catalogue.
     *
     * @return void
     */
    public function test_enrol_instance_deleted_drops_the_open_catalogue(): void {
        global $DB;

        $course = $this->getDataGenerator()->create_course();
        $plugin = enrol_get_plugin('self');
        $instanceid = $plugin->add_instance($course, ['status' => ENROL_INSTANCE_ENABLED, 'customint6' => 1]);
        $instance = $DB->get_record('enrol', ['id' => $instanceid], '*', MUST_EXIST);
        $userid = $this->seed_open_layers();

        $plugin->delete_instance($instance);

        $this->assert_catalogue_dropped($userid);
    }

    /**
     * A course made unlisted (local_unlistedcourses' course_state_updated) drops the open catalogue.
     *
     * @return void
     */
    public function test_course_state_updated_drops_the_open_catalogue(): void {
        $this->setAdminUser();
        $course = $this->getDataGenerator()->create_course();
        $userid = $this->seed_open_layers();

        discoverability::set_state((int) $course->id, discoverability::STATE_UNLISTED);

        $this->assert_catalogue_dropped($userid);
    }

    /**
     * A category made unlisted (local_unlistedcourses' category_state_updated) drops the open catalogue.
     *
     * @return void
     */
    public function test_category_state_updated_drops_the_open_catalogue(): void {
        $this->setAdminUser();
        $category = $this->getDataGenerator()->create_category();
        $userid = $this->seed_open_layers();

        category_discoverability::set_state((int) $category->id, category_discoverability::STATE_UNLISTED);

        $this->assert_catalogue_dropped($userid);
    }

    /**
     * Deleting an account drops its open-courses entry, and only its own.
     *
     * The bystander's entry is the control: a purge, or a delete keyed on anything but the deleted
     * user's id, fails on it. The account row marked deleted proves the event fired.
     *
     * @return void
     */
    public function test_deleting_an_account_drops_its_open_courses_entry(): void {
        global $DB;

        $gen = $this->getDataGenerator();
        $doomed = $gen->create_user();
        $doomedid = (int) $doomed->id;
        $bystanderid = (int) $gen->create_user()->id;
        foreach ([$doomedid, $bystanderid] as $userid) {
            news_cache::set($userid, ['gen' => news_cache::begin($userid), 'digest' => 'seeded']);
            $this->assertNotFalse(news_cache::get($userid));
        }

        delete_user($doomed);

        $this->assertSame(1, (int) $DB->get_field('user', 'deleted', ['id' => $doomedid]));
        $this->assertFalse(cache::make('block_compass', 'news')->get($doomedid), 'the account\'s entry waited for a batch');
        $this->assertFalse(news_cache::get($doomedid), 'the deleted account kept its open-courses entry');
        $this->assertNotFalse(news_cache::get($bystanderid));
    }

    /**
     * A custom field created or updated drops the open catalogue too: it read the classifier by its id and
     * its eligibility (ADR-019 decision 4). The control is the seeded catalogue, present before each event.
     *
     * @return void
     */
    public function test_a_custom_field_change_drops_the_open_catalogue(): void {
        $this->setAdminUser();
        $plugin = $this->getDataGenerator()->get_plugin_generator('block_compass');

        $userid = $this->seed_open_layers();
        $field = $plugin->course_field('select', 'model', ['options' => "Course\nEvent", 'visibility' => 2]);
        $this->assert_catalogue_dropped($userid);

        $userid = $this->seed_open_layers();
        $record = $field->to_record();
        $record->configdata = json_encode(['options' => "Course\nEvent", 'visibility' => 1]);
        \core_course\customfield\course_handler::create()->save_field_configuration($field, $record);
        $this->assert_catalogue_dropped($userid);
    }
    /**
     * Losing a role, an enrolment, a group or a cohort drops that user's strip and open-courses entries, and no one else's.
     *
     * A reopened day is served from the strip entry without asking again, and the line's candidates
     * were filtered by the user's roles and cohorts: either would keep showing what the lost membership
     * allowed until its TTL. The other user's entries are the control.
     *
     * The deletes are batched ({@see \block_compass\local\pending_deletes}): the entries are read
     * through their readers, as the strip and the line read them, which send this process's batch first.
     * The raw definition still holding the user's entry right after the event is the precondition that
     * the delete was batched, not sent per event.
     *
     * @return void
     */
    public function test_losing_access_drops_only_that_users_strip_and_news(): void {
        global $CFG, $DB;

        require_once($CFG->dirroot . '/cohort/lib.php');
        require_once($CFG->dirroot . '/group/lib.php');
        $this->resetAfterTest();
        $gen = $this->getDataGenerator();
        $user = $gen->create_user();
        $other = $gen->create_user();
        $course = $gen->create_course();
        $gen->enrol_user($user->id, $course->id, 'student');
        $group = $gen->create_group(['courseid' => $course->id]);
        $gen->create_group_member(['groupid' => $group->id, 'userid' => $user->id]);
        $cohort = $gen->create_cohort();
        cohort_add_member($cohort->id, $user->id);
        $strip = cache::make('block_compass', 'calendarstrip');
        $news = cache::make('block_compass', 'news');
        $studentrole = (int) $DB->get_field('role', 'id', ['shortname' => 'student']);
        $context = \core\context\course::instance((int) $course->id);

        $losses = [
            'cohort' => fn() => cohort_remove_member($cohort->id, $user->id),
            'group' => fn() => groups_remove_member($group->id, $user->id),
            'role' => fn() => role_unassign($studentrole, $user->id, $context->id),
            'enrolment' => fn() => enrol_get_plugin('manual')->unenrol_user(
                $DB->get_record('enrol', ['courseid' => $course->id, 'enrol' => 'manual']),
                $user->id
            ),
        ];
        foreach ($losses as $what => $lose) {
            // What the fixture's own events queued goes first, or it would take the entries seeded here.
            \block_compass\local\pending_deletes::instance()->flush();
            foreach ([(int) $user->id, (int) $other->id] as $userid) {
                $stripmark = calendar_cache::begin($userid);
                $newsmark = news_cache::begin($userid);
                $strip->set($userid, ['marker' => $what, 'gen' => $stripmark]);
                $news->set($userid, ['marker' => $what, 'gen' => $newsmark]);
                $this->assertNotFalse(calendar_cache::get($userid), $what . ': control, the strip entry is served');
                $this->assertNotFalse(news_cache::get($userid), $what . ': control, the news entry is served');
            }

            $lose();

            $this->assertSame($what, $strip->get((int) $user->id)['marker'], $what . ': the delete was not batched');
            $this->assertFalse(calendar_cache::get((int) $user->id), $what . ': the strip entry survived');
            $this->assertFalse(news_cache::get((int) $user->id), $what . ': the news entry survived');
            $this->assertFalse($strip->get((int) $user->id), $what . ': the batch was not sent');
            $this->assertFalse($news->get((int) $user->id));
            $this->assertSame($what, calendar_cache::get((int) $other->id)['marker'], $what . ': another user lost theirs');
            $this->assertSame($what, news_cache::get((int) $other->id)['marker']);
        }
    }

    /**
     * Tier 1 holds rows read before a hide, the hide commits and its observer deletes the entry, and
     * the stale build then runs: it leaves no entry behind.
     *
     * The race of ADR-001's amendment of 2026-11-14, in one process: cards::build() used to store
     * coursemeta from the rows it was handed, so these rows (visible) would have been stored after the
     * delete. The observers run after the commit, hence preventResetByRollback() in setUp(). Controls:
     * the entry was warm and is deleted by the hide, the database really says hidden, and the rows the
     * build received said visible.
     *
     * @return void
     */
    public function test_a_tier_one_build_over_rows_read_before_a_hide_stores_no_entry(): void {
        global $DB;

        $this->setAdminUser();
        $gen = $this->getDataGenerator();
        $user = $gen->create_user();
        $categoryid = (int) $gen->create_category()->id;
        $courseid = (int) $gen->create_course(['category' => $categoryid])->id;
        $gen->get_plugin_generator('block_compass')->enrol_at((int) $user->id, $courseid, time() - DAYSECS);
        course_meta::get_many([$courseid]);
        $this->assertNotFalse($this->coursemeta()->get($courseid), 'Control: the entry is warm.');

        $now = time();
        $tier = (new attention((int) $user->id, $now, 12, 30))->build();
        $strips = ['continue' => $tier['continue'], 'new' => $tier['new'], 'favourites' => $tier['favourites']];
        $rows = array_replace($tier['continue'], $tier['new'], $tier['favourites']);
        $this->assertSame(1, (int) $rows[$courseid]->visible, 'Control: the rows were read before the hide.');

        core_course_category::get($categoryid, MUST_EXIST, true)->hide();
        $this->assertSame('0', (string) $DB->get_field('course', 'visible', ['id' => $courseid]));
        $this->assertFalse($this->coursemeta()->get($courseid), 'Control: the observer deleted the entry.');

        cards::build((int) $user->id, $strips, $now);

        $this->assertFalse($this->coursemeta()->get($courseid), 'The stale build stored nothing.');
        $this->assertSame(0, (int) course_meta::get_many([$courseid])[$courseid]['visible'], 'A reader refills from the live row.');
    }

    /**
     * Each of the three role events moves the capability generation, raised through core's own API.
     *
     * assign_capability() raises capability_assigned, unassign_capability() capability_unassigned and
     * delete_role() role_deleted (lib/accesslib.php), none naming a user. Each change runs in a request of its
     * own (the cooldown that saves writes is per process). The control, before each: a role assigned to a user,
     * which is access_changed()'s and must not move it.
     *
     * @return void
     */
    public function test_each_role_change_moves_the_capability_generation(): void {
        $gen = $this->getDataGenerator();
        $role = $gen->create_role();
        $other = $gen->create_role();
        $user = $gen->create_user();
        $system = \core\context\system::instance();
        $changes = [
            'capability_assigned' => fn() => assign_capability('moodle/category:viewcourselist', CAP_ALLOW, $role, $system),
            'capability_unassigned' => fn() => unassign_capability('moodle/category:viewcourselist', $role, $system),
            'role_deleted' => fn() => delete_role($role),
        ];
        foreach ($changes as $what => $change) {
            $gen->get_plugin_generator('block_compass')->simulate_new_request();
            $before = capability_generation::current();
            role_assign($other, (int) $user->id, $system->id);
            role_unassign($other, (int) $user->id, $system->id);
            $this->assertSame($before, capability_generation::current(), $what . ': control, a role assignment moved it');

            $change();

            $this->assertNotSame($before, capability_generation::current(), $what);
        }
    }

    /**
     * The generation moves once a second however many capabilities a save changes, and never during an
     * upgrade, when core assigns every capability of every plugin.
     *
     * The clock is frozen, so the two assignments fall in one second whatever the machine's speed. Control: the
     * same assignment with the upgrade flag cleared, in a new request, moves it.
     *
     * @return void
     */
    public function test_the_generation_moves_once_a_second_and_not_during_an_upgrade(): void {
        global $CFG;

        $this->mock_clock_with_frozen();
        $role = $this->getDataGenerator()->create_role();
        $system = \core\context\system::instance();
        $plugin = $this->getDataGenerator()->get_plugin_generator('block_compass');
        $plugin->simulate_new_request();
        $before = capability_generation::current();
        assign_capability('moodle/category:viewcourselist', CAP_ALLOW, $role, $system);
        $first = capability_generation::current();
        $this->assertNotSame($before, $first);
        assign_capability('moodle/category:viewhiddencategories', CAP_ALLOW, $role, $system);
        $this->assertSame($first, capability_generation::current(), 'A second capability in the same second.');

        $plugin->simulate_new_request();
        $CFG->upgraderunning = time();
        try {
            assign_capability('moodle/course:viewhiddencourses', CAP_ALLOW, $role, $system);
        } finally {
            unset($CFG->upgraderunning);
        }
        $this->assertSame($first, capability_generation::current(), 'During an upgrade.');

        assign_capability('moodle/course:viewhiddenactivities', CAP_ALLOW, $role, $system);
        $this->assertNotSame($first, capability_generation::current(), 'Control: the same request after the upgrade.');
    }

    /**
     * A long process (cron with keepalive, a sync script) moves the generation again for a change a second or
     * more after its last write (re-audit 2026-12-07, R-01).
     *
     * One process throughout: no simulated request between the changes, so a per-process "already bumped" flag
     * would keep the first token until shutdown, and every entry built under it would stay current after the
     * revocation. The convenient fact: the change in the same second as the write does not move it (the
     * cooldown); the control is the clock moved a second on, the same kind of change, which must.
     *
     * @return void
     */
    public function test_a_later_change_in_the_same_process_moves_the_generation_again(): void {
        $clock = $this->mock_clock_with_frozen();
        $role = $this->getDataGenerator()->create_role();
        $system = \core\context\system::instance();
        $this->getDataGenerator()->get_plugin_generator('block_compass')->simulate_new_request();
        assign_capability('moodle/category:viewcourselist', CAP_ALLOW, $role, $system);
        $first = capability_generation::current();
        assign_capability('moodle/category:viewhiddencategories', CAP_ALLOW, $role, $system);
        $this->assertSame($first, capability_generation::current(), 'The same second: the cooldown holds the write.');

        $clock->bump(1);
        unassign_capability('moodle/category:viewcourselist', $role, $system);

        $second = capability_generation::current();
        $this->assertNotSame($first, $second, 'A revocation a second later in the same process.');
        $clock->bump(HOURSECS);
        unassign_capability('moodle/category:viewhiddencategories', $role, $system);
        $this->assertNotSame($second, capability_generation::current(), 'And an hour later, as cron with keepalive runs.');
    }

    /**
     * The write at the end of the process is registered once, however many seconds the bumps span.
     *
     * The control is the first bump, which registers it; the later ones, each in a second of its own and each
     * writing at once, add nothing to core's shutdown list.
     *
     * @return void
     */
    public function test_the_shutdown_write_is_registered_once_per_process(): void {
        $clock = $this->mock_clock_with_frozen();
        $role = $this->getDataGenerator()->create_role();
        $system = \core\context\system::instance();
        $this->getDataGenerator()->get_plugin_generator('block_compass')->simulate_new_request();
        $registered = function (): int {
            $callbacks = (new \ReflectionProperty(\core_shutdown_manager::class, 'callbacks'))->getValue();

            return count(array_filter(
                $callbacks,
                fn(array $callback): bool => $callback[0] === [capability_generation::class, 'write']
            ));
        };
        $before = $registered();

        assign_capability('moodle/category:viewcourselist', CAP_ALLOW, $role, $system);
        $this->assertSame($before + 1, $registered(), 'Control: the first bump registers the shutdown write.');
        foreach (['moodle/category:viewhiddencategories', 'moodle/course:viewhiddencourses'] as $capability) {
            $clock->bump(1);
            $generation = capability_generation::current();
            assign_capability($capability, CAP_ALLOW, $role, $system);
            $this->assertNotSame($generation, capability_generation::current(), $capability . ': written at once.');
        }

        $this->assertSame($before + 1, $registered());
    }
}
