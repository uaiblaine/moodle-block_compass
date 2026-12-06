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
 * The state area of a tier 3 row or card, and of a tier 1 Starts-soon card: one pill, an icon and
 * a sentence.
 *
 * The state area the theme's course card and local_dimensions draw too, with the theme's wording,
 * colour families and icons: Access from a date for an enrolment that starts later, Not yet released for a course
 * the learner waits for in a program (the theme's tone for it, the scheduled one, and its key), Application
 * under review for one awaiting a decision, On the waiting list for one a manager deferred. A row
 * the learner can enter draws none, because every course Compass lists is the learner's own and
 * Enrolled would be said on every card. Beside it, InvisiblePill says a tier 3 course is hidden from students.
 *
 * The colours are the plugin's own tokens (styles.css), each pair stating its text colour, and
 * every situation is a whole literal class: the sentence carries the meaning, the icon repeats it
 * and is hidden from assistive technology.
 *
 * @module     block_compass/StatePill
 * @copyright  2026 Anderson Blaine
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

import {fill} from './str';
import type {InventoryRow} from './types';

type StatePillProps = {
    // A tier 3 row, or a tier 1 card, which carries sched alone: the three fields are all the pill reads.
    row: Pick<InventoryRow, 'sched' | 'pend' | 'wait' | 'lock'>,
    labels: Record<string, string>,
    // The course is complete for this learner: the green seal, under the progress setting or not (D4, D13).
    complete?: boolean,
};

/**
 * The pill, or nothing for a row the learner can enter and has not completed.
 *
 * A completed course's pill is the green seal (the course card contract, section 3, D4): the bar goes and the
 * seal says it, with the progress row turned off as well (D13). It is drawn only for a course the learner can
 * enter, since one they cannot has no progress to complete.
 *
 * @param {object} props The row, the block labels and whether it is complete; see StatePillProps.
 * @returns {object} The rendered pill, or null.
 */
const StatePill = ({row, labels, complete = false}: StatePillProps) => {
    if (row.lock !== undefined) {
        return (
            <span className="compass-state compass-state-locked">
                <i className="fa fa-unlock-keyhole" aria-hidden="true"></i>
                <span>{labels.state_locked}</span>
            </span>
        );
    }
    if (row.sched !== undefined) {
        return (
            <span className="compass-state compass-state-scheduled">
                <i className="fa fa-calendar" aria-hidden="true"></i>
                <span>{fill(labels.state_scheduled, row.sched)}</span>
            </span>
        );
    }
    if (row.pend && row.wait) {
        return (
            <span className="compass-state compass-state-waitlisted">
                <i className="fa fa-list-ul" aria-hidden="true"></i>
                <span>{labels.state_waitlisted}</span>
            </span>
        );
    }
    if (row.pend) {
        return (
            <span className="compass-state compass-state-pending">
                <i className="fa fa-hourglass-half" aria-hidden="true"></i>
                <span>{labels.state_pending}</span>
            </span>
        );
    }
    if (complete) {
        return (
            <span className="compass-state compass-state-done">
                <i className="fa fa-check" aria-hidden="true"></i>
                <span>{labels.completed}</span>
            </span>
        );
    }

    return null;
};

/**
 * The pill of a course hidden from students (ADR-021 decision 1.8), drawn beside the state pill, in the same
 * slot: core's own words (hiddenfromstudents) after a decorative eye, on the card's quiet pair, no new colour.
 *
 * Drawn only where a hidden row sits among visible ones, which is the archived group: inside the invisible
 * group the heading already says it, and a state that is the normal one for its list is not said on every card
 * (the course card contract, section 3). The caller decides that (markhidden, from Explore's Group tag); this
 * draws the pill.
 *
 * @param {object} props The sentence, core's hiddenfromstudents.
 * @param {string} props.label The sentence.
 * @returns {object} The rendered pill.
 */
export const InvisiblePill = ({label}: {label: string}) => (
    <span className="compass-state compass-state-invisible">
        <i className="fa fa-eye-slash" aria-hidden="true"></i>
        <span>{label}</span>
    </span>
);

export default StatePill;
