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
 * The courses of the viewer's programs, as local_unlistedcourses answers for them.
 *
 * @package    block_compass
 * @copyright  2026 Anderson Blaine
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace block_compass\local;

use local_unlistedcourses\access;

/**
 * The one door from Compass to the provider's program answer, {@see access::get_program_courses()}, and to the
 * page that leads a learner to their program, {@see access::program_page_url()}.
 *
 * A course belongs to the viewer's programs when the provider lists it: the viewer holds a row on one of its
 * program enrolment instances and their allocation to that program is live. It is locked when the provider says
 * so (`locked`): the viewer's strongest relationship in the course is a suspended row AND one of their programs
 * still holds the course back. The precedence is the provider's, so Compass reads `locked` and never derives it
 * from the programs or from the rows; a course another method enrols, schedules or holds an application for is
 * never locked. No class of tool_muprog or enrol_muprog is named here or anywhere in the block.
 *
 * The answer is per viewer and per request, and it is never cached: an allocation that ends changes no enrolment
 * row, so the inventory's stamp cannot see it, and the locks are therefore taken after the inventory entry, on
 * every request, from the shared database (two statements at most, memoised by the provider for the request). No
 * store of the block's holds them, shared or node-local. The provider asks only for the current user (it reads
 * `$USER`), so a call for anybody else answers nothing; and the provider is asked only when the viewer's inventory
 * holds a row on a program's enrolment method ({@see inventory::PROGRAM}), so a viewer without programs pays
 * nothing.
 *
 * Program names never leave this class: Compass prints no program, the program page does, so the raw `name` the
 * provider hands out has no sink here.
 *
 * @package    block_compass
 * @copyright  2026 Anderson Blaine
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class programs {
    /** @var string The enrolment method of a program's course, as enrol_muprog names its instances. */
    public const METHOD = 'muprog';

    /** @var string The situation of a course the viewer waits for in a program, beside access::RELATIONSHIP_*. */
    public const LOCKED = 'locked';

    /**
     * The courses of the viewer's live programs among those the inventory entry holds, each with its lock.
     *
     * @param int $userid The viewer; anybody but the current user gets nothing.
     * @param array $entry The viewer's inventory entry, from inventory::get().
     * @return array Course id => ['locked' => bool, 'opensat' => int]: opensat is when the program releases a
     *     locked course (0 for "after the previous step"), the first program's in the provider's order; 0 for a
     *     course that is not locked.
     */
    public static function of_viewer(int $userid, array $entry): array {
        global $USER;

        if ($userid !== (int) ($USER->id ?? 0) || !inventory::has_program_rows($entry)) {
            return [];
        }
        $courseids = [];
        foreach ($entry['rows'] as $row) {
            if (($row[inventory::PROGRAM] ?? 0) === 1) {
                $courseids[$row[inventory::COURSEID]] = true;
            }
        }

        $courses = [];
        foreach (access::get_program_courses(array_keys($courseids)) as $courseid => $answer) {
            $locked = !empty($answer['locked']);
            $courses[(int) $courseid] = [
                'locked' => $locked,
                'opensat' => $locked ? self::opens_at($answer['programs'] ?? []) : 0,
            ];
        }

        return $courses;
    }

    /**
     * The courses the provider calls locked for the current user among those given, for tier 1's door to tier 3.
     *
     * The caller passes the courses it holds a program's row in (attention reads them from its situations rows, at no
     * read); an empty list asks nothing, so a learner without such a row pays no statement.
     *
     * @param int $userid The viewer; anybody but the current user gets nothing.
     * @param array $courseids Course ids (int).
     * @return array The locked course ids (int), in the order given.
     */
    public static function locked_among(int $userid, array $courseids): array {
        global $USER;

        if ($userid !== (int) ($USER->id ?? 0) || $courseids === []) {
            return [];
        }
        $answer = access::get_program_courses($courseids);
        $locked = [];
        foreach ($courseids as $courseid) {
            if (!empty($answer[(int) $courseid]['locked'])) {
                $locked[] = (int) $courseid;
            }
        }

        return $locked;
    }

    /**
     * The release date of a locked course: the first entry's `opensat`, in the order the provider gives them (entries
     * waiting for the previous step first, then by date). Every entry of a locked course is locked: a program that
     * released the course holds an active row there, and an active row is never locked.
     *
     * @param array $programs The `programs` list of one course of access::get_program_courses().
     * @return int The timestamp, or 0 for "after the previous step".
     */
    private static function opens_at(array $programs): int {
        return (int) ($programs[0]['opensat'] ?? 0);
    }

    /**
     * The page that leads the current user to their program for a course: the one program's page, or the list of
     * their programs when several hold the course; the provider's page decides for whoever opens it.
     *
     * @param int $courseid The course id.
     * @return \core\url
     */
    public static function url(int $courseid): \core\url {
        return access::program_page_url($courseid);
    }
}
