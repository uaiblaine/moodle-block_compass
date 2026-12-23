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
 * Web service: tier 1 and the ghost counts.
 *
 * @package    block_compass
 * @copyright  2026 Anderson Blaine
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace block_compass\external;

use block_compass\local\attention;
use block_compass\local\cards;
use block_compass\local\config;
use block_compass\local\session_guard;
use block_compass\local\theme_badges;
use core\context\user as context_user;
use core_external\external_api;
use core_external\external_function_parameters;
use core_external\external_multiple_structure;
use core_external\external_single_structure;
use core_external\external_value;

/**
 * The one call behind the first paint: four strips and the counts.
 *
 * Read-only, current user only, seven database reads per request with the shared
 * layers warm (four strip and count statements, the situations read, preferences,
 * filters), eight with every plugin cache cold (one categorymeta fill; coursemeta is
 * neither read nor written here: the cards are built from the strip rows) — plus the one read validate_context() costs here, the
 * user context, since the context cache starts empty every request. One read fewer
 * with the favourites feature off, whose strip is then not queried. Asserted by its
 * budget tests, which switch the theme badges off: these are the block's own reads, and a site whose
 * theme answers the block's hooks pays that theme's reads on top. The situations read is the price
 * of asking local_unlistedcourses which rows are applications and which start later (ADR-013): it
 * carries the pending count and the whole Starts-soon strip, course columns included, so that strip costs no read of its own.
 * The special groups' counts, which let the ghost open tier 3 when nothing else is left to count (ADR-022), ride on
 * the counting and situations statements and cost no read either: the capability behind the hidden count is the
 * current user's, answered from the session's access data.
 *
 * @package    block_compass
 * @copyright  2026 Anderson Blaine
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class get_attention extends external_api {
    /**
     * No parameters: the viewer is the current user, always.
     *
     * @return external_function_parameters
     */
    public static function execute_parameters(): external_function_parameters {
        return new external_function_parameters([]);
    }

    /**
     * Build tier 1 for the current user.
     *
     * @return array
     */
    public static function execute(): array {
        global $USER;

        self::validate_parameters(self::execute_parameters(), []);

        require_login();
        if (isguestuser()) {
            throw new \moodle_exception('noguest');
        }
        session_guard::require_service();
        $userid = (int) $USER->id;
        self::validate_context(context_user::instance($userid));

        $now = time();
        $favouritesenabled = config::favourites_enabled();
        $tier = (new attention($userid, $now, null, null, null, $favouritesenabled))->build();
        $strips = cards::build($userid, [
            'continue' => $tier['continue'],
            'new' => $tier['new'],
            'favourites' => $tier['favourites'],
            cards::SCHEDULED_STRIP => $tier['scheduled'],
        ], $now);

        // A favourite may also sit in Continue or New, so what tier 1 shows is the distinct courses
        // across the three active strips, and the ghost counts the active courses not represented up
        // here rather than the cards drawn. The favourites overflow is the favourite total minus the
        // strip's own size, because that strip does not skip the favourites shown in Continue or New.
        // The Starts-soon strip is left out of both: its courses are not active, so total never
        // counted them and the ghost must not shrink by them.
        $shownids = [];
        foreach (['continue', 'new', 'favourites'] as $strip) {
            foreach ($strips[$strip] as $card) {
                $shownids[$card['id']] = true;
            }
        }
        $shown = count($shownids);
        $counts = $tier['counts'];

        return [
            'continue' => $strips['continue'],
            'new' => $strips['new'],
            'favourites' => $strips['favourites'],
            'scheduled' => $strips[cards::SCHEDULED_STRIP],
            'counts' => [
                'total' => $counts['total'],
                'shown' => $shown,
                'more' => max(0, $counts['total'] - $shown),
                'newmore' => max(0, $counts['new'] - count($strips['new'])),
                'favouritesmore' => $favouritesenabled ? max(0, $counts['favourites'] - count($strips['favourites'])) : 0,
                'pending' => $counts['pending'],
                'scheduled' => $counts['scheduled'],
                'scheduledmore' => max(0, $counts['scheduled'] - count($strips[cards::SCHEDULED_STRIP])),
                'invisible' => $tier['special']['invisible'],
                'archived' => $tier['special']['archived'],
                'locked' => $counts['locked'],
            ],
            'favouritesenabled' => $favouritesenabled,
        ];
    }

    /**
     * One card. Names are formatted but unescaped (the client escapes them); URLs are absolute.
     *
     * @return external_single_structure
     */
    public static function card_structure(): external_single_structure {
        return new external_single_structure([
            'id' => new external_value(PARAM_INT, 'Course id'),
            'fullname' => new external_value(PARAM_TEXT, 'Course full name, formatted, unescaped'),
            'shortname' => new external_value(PARAM_TEXT, 'Course short name, formatted, unescaped'),
            'url' => new external_value(PARAM_URL, 'Course URL; the course\'s enrolment page on a Starts-soon card'),
            'imageurl' => new external_value(PARAM_URL, 'Course image URL, empty when none'),
            'hasimage' => new external_value(PARAM_BOOL, 'Whether imageurl is set'),
            'category' => new external_value(PARAM_TEXT, 'Category name, formatted, unescaped'),
            'hascompletion' => new external_value(PARAM_BOOL, 'Whether completion is tracked for this course'),
            'progress' => new external_value(PARAM_INT, 'Progress percentage when cached', VALUE_OPTIONAL, null, NULL_ALLOWED),
            'pending' => new external_value(PARAM_BOOL, 'Whether progress must be fetched through get_card_details'),
            'teacher' => new external_value(
                PARAM_BOOL,
                'Present, and true, only when completion is off and the viewer is not a learner of the course: the one '
                    . 'reader "No completion configured" is said to',
                VALUE_OPTIONAL
            ),
            'iscomplete' => new external_value(PARAM_BOOL, 'Whether the course is complete'),
            'isfavourite' => new external_value(PARAM_BOOL, 'Whether the core course star is set'),
            'isnew' => new external_value(PARAM_BOOL, 'Whether this is a new-enrolment card'),
            'lastaccess' => new external_value(PARAM_INT, 'Last access timestamp', VALUE_OPTIONAL, null, NULL_ALLOWED),
            'lastaccesstext' => new external_value(PARAM_TEXT, 'Last access, formatted'),
            'enrolmethod' => new external_value(PARAM_TEXT, 'Enrolment method name'),
            'enrolledtext' => new external_value(PARAM_TEXT, 'Enrolment date and method, formatted'),
            'deadline' => new external_value(PARAM_INT, 'Enrolment end timestamp', VALUE_OPTIONAL, null, NULL_ALLOWED),
            'deadlinetext' => new external_value(PARAM_TEXT, 'Enrolment end, formatted'),
            'actiontext' => new external_value(PARAM_TEXT, 'Label of the card button, empty on a Starts-soon card'),
            'sched' => new external_value(
                PARAM_TEXT,
                'Present only on a Starts-soon card: the date the enrolment starts, formatted for the reader',
                VALUE_OPTIONAL
            ),
            'badges' => theme_badges::structure(),
        ]);
    }

    /**
     * Return structure: an allowlist, so a new card field must be added here too.
     *
     * @return external_single_structure
     */
    public static function execute_returns(): external_single_structure {
        return new external_single_structure([
            'continue' => new external_multiple_structure(self::card_structure(), 'Continue strip'),
            'new' => new external_multiple_structure(self::card_structure(), 'New enrolments strip'),
            'favourites' => new external_multiple_structure(self::card_structure(), 'Favourites strip'),
            'scheduled' => new external_multiple_structure(
                self::card_structure(),
                'Starts-soon strip: enrolments that start later, soonest first'
            ),
            'counts' => new external_single_structure([
                'total' => new external_value(PARAM_INT, 'Active, visible, not hidden courses'),
                'shown' => new external_value(PARAM_INT, 'Distinct courses drawn in tier 1, a favourite that repeats counted once'),
                'more' => new external_value(PARAM_INT, 'Courses not represented in tier 1 (the ghost)'),
                'newmore' => new external_value(PARAM_INT, 'New enrolments not shown in the strip'),
                'favouritesmore' => new external_value(PARAM_INT, 'Favourites not shown in the favourites strip'),
                'pending' => new external_value(
                    PARAM_INT,
                    'Courses holding an enrolment application awaiting approval or on the waiting list (0 when '
                        . 'the feature is off)'
                ),
                'scheduled' => new external_value(PARAM_INT, 'Courses holding an enrolment that starts later'),
                'scheduledmore' => new external_value(PARAM_INT, 'Enrolments that start later not shown in the Starts-soon strip'),
                'invisible' => new external_value(
                    PARAM_INT,
                    'Hidden courses tier 3 lists in its Hidden group: only those where the viewer holds '
                        . 'moodle/course:viewhiddencourses at the course context'
                ),
                'archived' => new external_value(
                    PARAM_INT,
                    'Archived courses tier 3 lists in its Archived group, a hidden one only where the viewer may see it'
                ),
                'locked' => new external_value(
                    PARAM_INT,
                    'Visible courses a program of the viewer still holds back, which tier 3 lists as not yet released'
                ),
            ]),
            'favouritesenabled' => new external_value(PARAM_BOOL, 'Whether the favourites feature is on'),
        ]);
    }
}
