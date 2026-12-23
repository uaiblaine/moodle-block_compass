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
 * The browser's twins of the strip's rules for an event of several days.
 *
 * periodsOf(): one item of each period (strip::periods()). soonLevel(): on now for its first day only
 * (strip::on_until()). Their server tests are in tests/local/calendar/strip_test.php.
 *
 * @copyright  2026 Anderson Blaine
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

import {LEVEL_NOW, LEVEL_PASSED, LEVEL_SOON, addDays, periodsOf, soonLevel} from '../src/calendar';
import type {DayItem, StripDay} from '../src/types';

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

describe('block_compass/calendar: soonLevel', () => {
    const HOUR = 3600;
    const ZONE = 'America/Sao_Paulo';
    // 2026-12-23 09:00 in the zone; its midnight comes at 03:00 UTC, so a UTC day would answer otherwise.
    const nine = Date.UTC(2026, 11, 23, 12) / 1000;
    const midnight = nine + 15 * HOUR;

    /**
     * An event's rung.
     *
     * @param {number} start When it starts.
     * @param {number} duration Seconds it lasts.
     * @param {number} now Now.
     * @returns {number} The rung.
     */
    const rung = (start: number, duration: number, now: number): number =>
        soonLevel({kind: 'event', timestart: start, timeduration: duration} as DayItem, 'learning', now, 6 * HOUR, ZONE);

    it('keeps an event longer than a day on now until its first midnight, then lets it go', () => {
        const days = 5 * 24 * HOUR;
        expect(rung(nine, days, nine - 2 * HOUR)).toBe(LEVEL_SOON);
        expect(rung(nine, days, midnight - 1)).toBe(LEVEL_NOW);
        expect(rung(nine, days, midnight)).toBe(LEVEL_PASSED);
    });

    it('keeps an appointment of up to a day on now until it ends, past midnight too', () => {
        const start = midnight - 2 * HOUR;
        expect(rung(start, 24 * HOUR, midnight + 21 * HOUR)).toBe(LEVEL_NOW);
        expect(rung(start, 24 * HOUR, midnight + 22 * HOUR)).toBe(LEVEL_PASSED);
    });
});
