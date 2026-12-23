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
 * The closed line's periods as the browser sums them: an event of several days is one item of each period.
 *
 * The server's twin is strip::periods() (tests/local/calendar/strip_test.php,
 * test_a_period_counts_an_event_of_several_days_once).
 *
 * @copyright  2026 Anderson Blaine
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

import {addDays, periodsOf} from '../src/calendar';
import type {StripDay} from '../src/types';

const TODAY = '2026-12-23';

/**
 * One day of the payload.
 *
 * @param {number} offset Days from today.
 * @param {number} event Its events.
 * @param {number} ongoing Those the day before counts too.
 * @returns {object} The day.
 */
const day = (offset: number, event: number, ongoing: number): StripDay => ({
    date: addDays(TODAY, offset), event, ongoing, weight: event / 2, step: 1, countstep: 1, courseids: [7],
});

describe('block_compass/calendar: periodsOf', () => {
    it('counts an event of several days once in each period it touches', () => {
        // One event from today to the eighth day from now, and an instant in five days.
        const days = [0, 1, 2, 3, 4, 5, 6, 7, 8].map((offset) => day(offset, offset === 5 ? 2 : 1, offset === 0 ? 0 : 1));

        const counted = periodsOf(days, 'learning', TODAY, true, false).periods.map(({key, count}) => [key, count]);

        expect(counted).toEqual([['late', 0], ['today', 1], ['tomorrow', 1], ['week', 2], ['later', 1]]);
    });

    it('still sums the events of different days', () => {
        const days = [2, 3, 4].map((offset) => day(offset, 1, 0));

        expect(periodsOf(days, 'learning', TODAY, true, false).periods[3].count).toBe(3);
    });
});
