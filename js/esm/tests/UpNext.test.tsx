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
 * What an Up next row says of the end of an event on now: the time today, "tomorrow" for tomorrow alone, else the date.
 *
 * @copyright  2026 Anderson Blaine
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

import {render} from '@testing-library/react';
import type {ComponentProps} from 'react';
import UpNext from '../src/UpNext';

const HOUR = 3600;
// 2026-12-31 22:00 in the zone, already 2027 in UTC: the day after is in another month and year.
const NOW = Date.UTC(2027, 0, 1, 1) / 1000;
const ZONE = 'America/Sao_Paulo';

/** The strings of lang/en and lang/pt_br the sentence is made of. */
const languages = {
    en: {
        'cal_format_clock': '12', 'cal_format_time12': '{$a->hour}:{$a->minute} {$a->ampm}', 'cal_am': 'AM', 'cal_pm': 'PM',
        'cal_format_daymonth': '{$a->day} {$a->month}', 'cal_month_01': 'January',
        'cal_soon_now_until': 'Now · until {$a}', 'cal_soon_tomorrow_at': 'tomorrow {$a}',
    },
    'pt_br': {
        'cal_format_clock': '24', 'cal_format_time24': '{$a->hour}:{$a->minute}',
        'cal_format_daymonth': '{$a->day} de {$a->month}', 'cal_month_01': 'janeiro',
        'cal_soon_now_until': 'Agora · até {$a}', 'cal_soon_tomorrow_at': 'amanhã {$a}',
    },
};

/**
 * What the row of one event says, the event on since an hour ago.
 *
 * @param {string} lang en or pt_br.
 * @param {number} end Seconds from now to its end.
 * @returns {string} The countdown.
 */
const says = (lang: keyof typeof languages, end: number): string => {
    const nothing = (): void => undefined;
    const props = {
        config: {headinglevel: 3, icons: {close: ''}},
        calendar: {strings: languages[lang], timezone: ZONE, soon: {hours: 6}},
        soon: {
            view: 'learning', settled: true, failed: false, retrying: false, retry: nothing, horizon: 6 * HOUR, now: NOW,
            advance: () => NOW, serverMs: () => NOW * 1000,
            answer: {items: [{
                id: 1, kind: 'event', name: 'Term', courseid: 2, courseshortname: '', purpose: '', iconurl: '', viewurl: '#',
                timestart: NOW - HOUR, timeduration: HOUR + end,
            }], more: 0},
        },
        hiddenrank: null, tipsoff: true, onTipsOn: nothing, onHide: nothing, onShow: nothing, onOpenToday: nothing,
        onPoint: nothing, onAnnounce: nothing,
    } as unknown as ComponentProps<typeof UpNext>;
    const {container, unmount} = render(<UpNext {...props} />);
    const text = container.querySelector('.compass-soon-rel')?.textContent ?? '';
    unmount();

    return text;
};

describe('block_compass/UpNext: until when an event is on', () => {
    it('says the time today and "tomorrow" with the time for tomorrow', () => {
        expect(says('en', HOUR)).toBe('Now · until 11:00 PM');
        expect(says('en', 11 * HOUR)).toBe('Now · until tomorrow 9:00 AM');
        expect(says('pt_br', 11 * HOUR)).toBe('Agora · até amanhã 09:00');
    });

    it('says the date for a later day, as the late pill does', () => {
        expect(says('en', 5 * 24 * HOUR)).toBe('Now · until 5 January');
        expect(says('pt_br', 5 * 24 * HOUR)).toBe('Agora · até 5 de janeiro');
    });

    it('names the last day the event covers when it ends at midnight', () => {
        // 5 January 00:00: the strip and the card show the event until the 4th.
        expect(says('en', 4 * 24 * HOUR + 2 * HOUR)).toBe('Now · until 4 January');
    });
});
