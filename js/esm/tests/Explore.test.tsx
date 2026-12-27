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
 * What paged mode says when a read of it fails: the network's failure as one, the server's error as one.
 *
 * @copyright  2026 Anderson Blaine
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

import {fireEvent, render, screen, waitFor} from '@testing-library/react';
import type {ComponentProps} from 'react';
import Explore from '../src/Explore';
import {getInventory, getInventoryRows, searchInventory} from '../src/repository';
import type {BlockConfig} from '../src/types';

// The reads alone are replaced: which failure is which stays the repository's to say.
jest.mock('../src/repository', () => ({
    ...jest.requireActual('../src/repository'),
    getInventory: jest.fn(),
    getInventoryRows: jest.fn(),
    searchInventory: jest.fn(),
}));

/** Every label is its own key, so a test names what it looks for by the string's id. */
const words = new Proxy({}, {get: (target, key) => String(key)}) as Record<string, string>;

const config = {
    labels: words,
    icons: new Proxy({}, {get: () => ''}),
    assets: {strings: words, icons: new Proxy({}, {get: () => ''})},
    strips: [],
    showsearch: true,
    showindex: false,
    favouritesenabled: true,
    pendingenabled: false,
    headinglevel: 3,
    card: {progress: true, cover: true, thumb: true, generated: false},
    view: 'list',
    explore: {group: 'category', sort: 'name', scope: 'all', star: false, cf: {}, panel: false},
} as unknown as BlockConfig;

const nothing = (): void => undefined;

/** Both ways a read fails, and the message of each. */
const failures: [string, unknown, string][] = [
    ['the server answered with an error', {errorcode: 'invalidparameter', message: 'Invalid'}, 'loaderror'],
    ['nothing came back', new Error('HTTP 502'), 'connectionlost'],
];

/**
 * Draw All courses in paged mode, one closed group of three courses, and wait for it.
 *
 * @returns {Promise} Resolves once the group is on the page.
 */
const open = async(): Promise<void> => {
    (getInventory as jest.Mock).mockResolvedValue({
        total: 3, mode: 'paged', fields: [], groups: [{id: 7, name: 'Physics', count: 3, courses: []}],
    });
    const props = {
        config, chip: null, reveal: 0, starred: null, reconnecting: null, kept: {current: null}, announce: nothing,
        onChanged: async() => undefined,
    } as unknown as ComponentProps<typeof Explore>;
    render(<Explore {...props} />);
    await screen.findByText('Physics');
};

const notice = (): string | null | undefined => document.querySelector('.compass-retry-message')?.textContent;

describe('block_compass/Explore: a read of paged mode that fails', () => {
    it.each(failures)('says of a search why it failed: %s', async(why, error, said) => {
        (searchInventory as jest.Mock).mockRejectedValue(error);
        await open();
        expect(notice()).toBeUndefined();

        fireEvent.click(screen.getByRole('button', {name: 'searchcourses'}));
        fireEvent.change(screen.getByRole('combobox', {name: 'searchcourses'}), {target: {value: 'optics'}});

        await waitFor(() => expect(notice()).toBe(said));
        expect(searchInventory).toHaveBeenCalledTimes(1);
    });

    it.each(failures)('says of a page of a group why it failed: %s', async(why, error, said) => {
        (getInventoryRows as jest.Mock).mockRejectedValue(error);
        await open();
        expect(notice()).toBeUndefined();

        fireEvent.click(screen.getByText('Physics'));

        await waitFor(() => expect(notice()).toBe(said));
        expect(getInventoryRows).toHaveBeenCalledTimes(1);
    });
});
