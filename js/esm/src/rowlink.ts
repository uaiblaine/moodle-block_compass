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
 * Where a tier 3 row leads: the one decision every surface that links a row asks (Row, RowCard, the preview).
 *
 * A course the learner can enter opens the course; one they cannot enter yet - an application, an enrolment that
 * starts later - opens its enrolment page; one they wait for in a program (lock) opens the page that leads to their
 * program (purl, built by local_unlistedcourses on the server: the one program's page, or the list of their programs
 * when several hold the course). A released course of their programs, under the Programs scope, opens what
 * RELEASED_UNDER_PROGRAMS says: the owner has not decided yet, and the recommendation, the course, is what ships.
 *
 * The program page's address comes from the server, so it is followed only when it is this site's: anything else
 * falls back to the address built from the id.
 *
 * @module     block_compass/rowlink
 * @copyright  2026 Anderson Blaine
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

import {isEnrolled} from './filter';
import type {InventoryRow} from './types';

/**
 * Where a released course of the viewer's programs leads under the Programs scope: 'course' (the course itself,
 * the recommendation) or 'program' (the program page). The one place the owner's open question is answered.
 */
export const RELEASED_UNDER_PROGRAMS: string = 'course';

/**
 * The program page of a row, when the server sent one of this site's.
 *
 * @param {object} row The row.
 * @returns {string|null} The address, or null.
 */
const programPage = (row: Pick<InventoryRow, 'purl'>): string | null => {
    const root = `${window.M.cfg.wwwroot}/`;

    return row.purl !== undefined && row.purl.startsWith(root) ? row.purl : null;
};

/**
 * The address a row opens under a scope.
 *
 * @param {object} row The row: its id and the facts that decide (pend, sched, lock, purl).
 * @param {string} scope The scope the line is on.
 * @returns {string} The address.
 */
export const rowUrl = (row: Pick<InventoryRow, 'id' | 'pend' | 'sched' | 'lock' | 'purl'>, scope: string): string => {
    const program = programPage(row);
    if (row.lock !== undefined && program !== null) {
        return program;
    }
    if (isEnrolled(row)) {
        if (scope === 'programs' && program !== null && RELEASED_UNDER_PROGRAMS === 'program') {
            return program;
        }

        return `${window.M.cfg.wwwroot}/course/view.php?id=${row.id}`;
    }

    return `${window.M.cfg.wwwroot}/enrol/index.php?id=${row.id}`;
};
