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
 * Compass block data generator.
 *
 * @package    block_compass
 * @category   test
 * @copyright  2026 Anderson Blaine
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

/**
 * Block generator plus the fixtures tier 1 is defined by: enrolments with explicit
 * timestamps and last-access rows.
 *
 * "New" and "Continue" are functions of user_enrolments.timecreated and
 * user_lastaccess.timeaccess, so every fixture takes them as arguments instead of
 * relying on time(), and a test can pin them against a fixed instant.
 *
 * @package    block_compass
 * @category   test
 * @copyright  2026 Anderson Blaine
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class block_compass_generator extends testing_block_generator {
    /** @var int|null The custom field category course_field() creates once per test. */
    private ?int $fieldcategoryid = null;

    /**
     * Forget the per-test state; core resets the generator between tests through this.
     *
     * @return void
     */
    public function reset() {
        $this->fieldcategoryid = null;
        parent::reset();
    }

    /**
     * Enrol a user with an explicit creation time, status, window and method.
     *
     * @param int $userid The user.
     * @param int $courseid The course.
     * @param int $timecreated user_enrolments.timecreated.
     * @param string $method Enrolment plugin name ('manual', 'self', ...); its instance is created if missing.
     * @param int $status ENROL_USER_ACTIVE or ENROL_USER_SUSPENDED.
     * @param int $timestart Enrolment start, 0 for none.
     * @param int $timeend Enrolment end, 0 for none.
     * @return int The user_enrolments id.
     */
    public function enrol_at(
        int $userid,
        int $courseid,
        int $timecreated,
        string $method = 'manual',
        int $status = ENROL_USER_ACTIVE,
        int $timestart = 0,
        int $timeend = 0
    ): int {
        global $DB;

        $this->datagenerator->enrol_user($userid, $courseid, null, $method, $timestart, $timeend, $status);
        $instance = $DB->get_record('enrol', ['courseid' => $courseid, 'enrol' => $method], '*', MUST_EXIST);
        $ue = $DB->get_record('user_enrolments', ['userid' => $userid, 'enrolid' => $instance->id], '*', MUST_EXIST);
        $DB->set_field('user_enrolments', 'timecreated', $timecreated, ['id' => $ue->id]);
        $DB->set_field('user_enrolments', 'timemodified', $timecreated, ['id' => $ue->id]);

        return (int) $ue->id;
    }

    /**
     * An enrolment application awaiting approval, as enrol_apply writes one.
     *
     * A {user_enrolments} row that is not active, with no period, on an instance of the "apply"
     * method — which is what enrol_apply_plugin::apply() creates, at ENROL_USER_SUSPENDED; a
     * manager's "wait" action later writes 2. Both rows go straight to the tables, so the
     * fixture works without enrol_apply installed: this block does not declare it as a
     * dependency. The instance is created enabled and reused by every later application in the
     * same course.
     *
     * @param int $userid The applicant.
     * @param int $courseid The course.
     * @param int $timecreated user_enrolments.timecreated.
     * @param int $status ENROL_USER_SUSPENDED as submitted, or 2 once deferred to the waiting list.
     * @param int $timeend Enrolment end, 0 for none — the re-suspended, once-approved case sets a past one.
     * @return int The user_enrolments id.
     */
    public function apply_at(
        int $userid,
        int $courseid,
        int $timecreated,
        int $status = ENROL_USER_SUSPENDED,
        int $timeend = 0
    ): int {
        global $DB;

        $method = \block_compass\local\relationship::APPLY_METHOD;
        $instanceid = $DB->get_field('enrol', 'id', ['courseid' => $courseid, 'enrol' => $method]);
        if (!$instanceid) {
            $instanceid = $DB->insert_record('enrol', (object) [
                'enrol' => $method,
                'status' => ENROL_INSTANCE_ENABLED,
                'courseid' => $courseid,
                'sortorder' => 0,
                'timecreated' => $timecreated,
                'timemodified' => $timecreated,
            ]);
        }

        return (int) $DB->insert_record('user_enrolments', (object) [
            'status' => $status,
            'enrolid' => (int) $instanceid,
            'userid' => $userid,
            'timestart' => 0,
            'timeend' => $timeend,
            'modifierid' => 0,
            'timecreated' => $timecreated,
            'timemodified' => $timecreated,
        ]);
    }

    /**
     * A row on a program's enrolment method, as enrol_muprog's sync leaves one, with its two dates apart.
     *
     * A {user_enrolments} row on an enabled instance of the "muprog" method: enrol_muprog creates it suspended
     * when the learner is allocated (timecreated) and its sync activates it when the program releases the course,
     * which changes only the status and timemodified. Both rows go straight to the tables, as apply_at() writes
     * enrol_apply's, so the fixture works without enrol_muprog or tool_muprog installed (GitHub's CI): the
     * block decides on the method's name alone, and without an allocation the provider lists no program for
     * the row. One instance per course, reused.
     *
     * @param int $userid The learner.
     * @param int $courseid The course.
     * @param int $timecreated user_enrolments.timecreated: the allocation.
     * @param int $timemodified user_enrolments.timemodified: the release, for an active row.
     * @param int $status ENROL_USER_ACTIVE once released, ENROL_USER_SUSPENDED while the program holds it back.
     * @param int $timestart Enrolment start, 0 for none.
     * @return int The user_enrolments id.
     */
    public function program_row_at(
        int $userid,
        int $courseid,
        int $timecreated,
        int $timemodified,
        int $status = ENROL_USER_ACTIVE,
        int $timestart = 0
    ): int {
        global $DB;

        $method = \block_compass\local\programs::METHOD;
        $instanceid = $DB->get_field('enrol', 'id', ['courseid' => $courseid, 'enrol' => $method]);
        if (!$instanceid) {
            $instanceid = $DB->insert_record('enrol', (object) [
                'enrol' => $method,
                'status' => ENROL_INSTANCE_ENABLED,
                'courseid' => $courseid,
                'sortorder' => 0,
                'customint1' => 0,
                'timecreated' => $timecreated,
                'timemodified' => $timecreated,
            ]);
        }

        return (int) $DB->insert_record('user_enrolments', (object) [
            'status' => $status,
            'enrolid' => (int) $instanceid,
            'userid' => $userid,
            'timestart' => $timestart,
            'timeend' => 0,
            'modifierid' => 0,
            'timecreated' => $timecreated,
            'timemodified' => $timemodified,
        ]);
    }

    /**
     * A course custom field, through core's own generator, in a category of this generator's.
     *
     * @param string $type select, checkbox, text...
     * @param string $shortname The shortname; the key the filter panel uses.
     * @param array $configdata Configuration to merge over core's defaults: for a select, 'options'
     *     as one option per line; 'visibility' (2 everyone, 1 teachers, 0 nobody); 'defaultvalue';
     *     'checkbydefault'.
     * @param string|null $name The display name; null for the shortname.
     * @return \core_customfield\field_controller
     */
    public function course_field(
        string $type,
        string $shortname,
        array $configdata = [],
        ?string $name = null
    ): \core_customfield\field_controller {
        $generator = $this->datagenerator->get_plugin_generator('core_customfield');
        if ($this->fieldcategoryid === null) {
            $this->fieldcategoryid = (int) $generator->create_category(['name' => 'Compass fields'])->get('id');
        }

        return $generator->create_field([
            'categoryid' => $this->fieldcategoryid,
            'type' => $type,
            'shortname' => $shortname,
            'name' => $name ?? $shortname,
            'configdata' => $configdata,
        ]);
    }

    /**
     * Give a course a value for a custom field, through core's own data controller.
     *
     * @param \core_customfield\field_controller $field The field.
     * @param int $courseid The course.
     * @param mixed $value For a select the option's 1-based index; for a checkbox 1 or 0.
     * @return void
     */
    public function field_value(\core_customfield\field_controller $field, int $courseid, $value): void {
        $this->datagenerator->get_plugin_generator('core_customfield')->add_instance_data($field, $courseid, $value);
    }

    /**
     * Record that the user opened the course at the given time.
     *
     * @param int $userid The user.
     * @param int $courseid The course.
     * @param int $timeaccess The access time.
     * @return void
     */
    public function access_at(int $userid, int $courseid, int $timeaccess): void {
        global $DB;

        if ($existing = $DB->get_record('user_lastaccess', ['userid' => $userid, 'courseid' => $courseid])) {
            $DB->set_field('user_lastaccess', 'timeaccess', $timeaccess, ['id' => $existing->id]);
            return;
        }
        $DB->insert_record('user_lastaccess', (object) [
            'userid' => $userid,
            'courseid' => $courseid,
            'timeaccess' => $timeaccess,
        ]);
    }

    /**
     * Mark the course complete for the user at the given time.
     *
     * @param int $userid The user.
     * @param int $courseid The course.
     * @param int $timecompleted The completion time.
     * @return void
     */
    public function complete_at(int $userid, int $courseid, int $timecompleted): void {
        global $DB;

        $record = (object) [
            'userid' => $userid,
            'course' => $courseid,
            'timeenrolled' => $timecompleted - DAYSECS,
            'timestarted' => $timecompleted - DAYSECS,
            'timecompleted' => $timecompleted,
            'reaggregate' => 0,
        ];
        if ($existing = $DB->get_record('course_completions', ['userid' => $userid, 'course' => $courseid])) {
            $record->id = $existing->id;
            $DB->update_record('course_completions', $record);
            return;
        }
        $DB->insert_record('course_completions', $record);
    }

    /**
     * Star a course for the user the way the Course overview block does.
     *
     * @param int $userid The user.
     * @param int $courseid The course.
     * @return void
     */
    public function favourite(int $userid, int $courseid): void {
        $usercontext = \core\context\user::instance($userid);
        $service = \core_favourites\service_factory::get_service_for_user_context($usercontext);
        $service->create_favourite(
            \block_compass\local\attention::FAVOURITE_COMPONENT,
            \block_compass\local\attention::FAVOURITE_ITEMTYPE,
            $courseid,
            \core\context\course::instance($courseid)
        );
    }

    /**
     * Hide a course for the user the way the Course overview block does.
     *
     * @param int $userid The user.
     * @param int $courseid The course.
     * @return void
     */
    public function hide(int $userid, int $courseid): void {
        set_user_preference(\block_compass\local\hidden_courses::PREFIX . $courseid, 1, $userid);
    }

    /**
     * Make the next call in this process pay what a fresh HTTP request pays for the state
     * core keeps in PHP globals.
     *
     * A budget test warms core with one call and measures a second, and inside one process
     * four per-request memos survive between the two that never survive between two
     * requests — so a bound measured without this step is lower than what any real request
     * pays. Each memo is reset here by the mechanism that makes it a memo:
     *
     * - The filter preload. filter_get_active_in_context() (lib/filterlib.php:518-529) answers
     *   from $FILTERLIB_PRIVATE->active when the context id is there, and the plugin's
     *   filters::preload() fills that array and skips contexts already in it, so a second call
     *   would pay no filter read. The global is set to null: an unset() through a `global`
     *   import only drops the local reference, and every reader tests the variable with
     *   isset() and recreates it (lib/filterlib.php:521-523 and :590-592). filter_manager keeps
     *   a per-context copy of the same answer (filter/classes/filter_manager.php:101-116,
     *   $this->stringfilters[$contextid]), so filter_manager::reset_caches() (:80-85) drops
     *   that too; a new manager reads $CFG->stringfilters in its constructor
     *   (filter_get_string_filters(), lib/filterlib.php:345-353) and queries nothing.
     * - Core's category records. The coursecatrecords definition is MODE_REQUEST
     *   (lib/db/caches.php:203-209): a real request starts with it empty, so it is purged.
     * - The preference bundle. get_user_preferences() resolves the current user's id to $USER
     *   itself (lib/moodlelib.php:1688-1689), and check_user_preferences_loaded()
     *   (lib/moodlelib.php:1429-1470) reloads the bundle with one get_records_menu() whenever
     *   $user->preference is not set — the branch that never consults its static $loadedusers,
     *   which nothing can reset. Unsetting the property is what a fresh request's $USER looks
     *   like before its first preference read.
     * - The context cache (lib/classes/context.php), a per-request static, reset through
     *   context_helper::reset_caches() and then warmed back to what core has loaded before any
     *   block code runs: the system context (SYSCONTEXTID, no read) and the site course
     *   context (require_login()). Contexts the plugin preloads from its own rows stay free;
     *   the user context validate_context() asks for costs the read it costs a real request.
     *
     * Deliberately not reset, because they are core's cost and the protocol's "warm core"
     * excludes them (classes/local/budget.php): the access data behind has_capability(), the
     * string manager and config, and the plugin's own MUC definitions — a budget test purges
     * those explicitly, per layer, so its docblock can say which layers were cold.
     *
     * @return void
     */
    public function simulate_new_request(): void {
        global $USER, $FILTERLIB_PRIVATE;

        $FILTERLIB_PRIVATE = null;
        // A request starts without having moved the capability generation yet.
        \core\di::set(\block_compass\local\capability_generation::class, new \block_compass\local\capability_generation());
        \core_filters\filter_manager::reset_caches();
        \core_cache\cache::make('core', 'coursecatrecords')->purge();
        unset($USER->preference);
        // Reset the context cache, then warm back the two contexts core loads before any block code runs.
        \core\context_helper::reset_caches();
        \core\context\system::instance();
        \core\context\course::instance(SITEID);
    }

    /**
     * Query/name pairs pinning the search rule shared by js/esm/src/filter.ts and classes/local/matcher.php.
     *
     * Two consumers: matcher_test feeds each pair to the PHP rule, and explore_test creates one
     * course per distinct name and asks explore::search() the same questions. Nothing runs
     * filter.ts against the pairs, so they are also the written statement of the browser's rule,
     * kept as plain [query, name, matches] data: a change to either side must be reflected here.
     * "Strøm" and "Straße" are the two that separate NFD from a transliterator: neither ø nor ß
     * has a canonical decomposition, so the browser does not fold them and the server must not
     * either. No query word occurs in the generated short names (compass1, compass2, ...), so a
     * hit can only come from the full name.
     *
     * @return array Case name => [query, course full name, whether the course matches].
     */
    public static function search_pairs(): array {
        return [
            'accent-insensitive' => ['sensivel', 'Curso Sensível', true],
            'accent in the query, none in the name' => ['ação', 'Acao e reacao', true],
            'case-insensitive both ways' => ['SENSÍVEL', 'curso sensivel', true],
            'words in another order than the name' => ['tactics approach', 'Approach tactics', true],
            'a word missing from the name' => ['approach missing', 'Approach tactics', false],
            'a substring, not a whole word' => ['proach', 'Approach tactics', true],
            'runs of whitespace around and between words' => ["  approach \t tactics  ", 'Approach tactics', true],
            'o-slash is not folded (NFD, not a transliterator)' => ['strom', 'Strøm', false],
            'o-slash typed as such' => ['strøm', 'Strøm', true],
            'sharp s is not folded' => ['strasse', 'Straße', false],
            'sharp s typed as such' => ['straße', 'Straße', true],
            'an empty query matches nothing' => ['', 'Approach tactics', false],
            'a whitespace-only query matches nothing' => ['   ', 'Approach tactics', false],
        ];
    }
}
