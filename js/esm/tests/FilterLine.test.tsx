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
 * The filter line's search folding when the reader leaves it: under a press only once the click has come, by the
 * keyboard at once.
 *
 * jsdom lays nothing out, so what is asserted is when the fold happens; that a fold in the middle of a press loses
 * the click is the browser's rule (press.ts).
 *
 * @copyright  2026 Anderson Blaine
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

import {act, fireEvent, render, screen} from '@testing-library/react';
import {useState} from 'react';
import type {ComponentProps} from 'react';
import FilterLine from '../src/FilterLine';
import type {LineChip} from '../src/FilterLine';
import type {BlockConfig} from '../src/types';

/** Every label is its own key, so a test names what it looks for by the string's id. */
const words = new Proxy({}, {get: (target, key) => String(key)}) as Record<string, string>;

const config = {
    labels: words,
    icons: new Proxy({}, {get: () => ''}),
    showsearch: true,
    favouritesenabled: true,
} as unknown as BlockConfig;

const nothing = (): void => undefined;

/** What the line is given beside its text: a list of courses under it is all these tests need. */
const rest = {
    config, total: 1, star: false, starcount: 0, onStar: nothing, hasfilters: false, badge: 0, panelopen: false,
    onPanel: nothing, panel: () => null, group: 'none', onGroup: nothing, sort: 'name', onSort: nothing, paged: false,
    view: 'list', onView: nothing, filters: [], onApply: nothing, courses: [], onRelease: nothing, onClearAll: nothing,
    onPreview: nothing, scopecells: [], onScope: nothing,
} satisfies Partial<ComponentProps<typeof FilterLine>>;

/**
 * The line over one row.
 *
 * @param {object} props The text in force, the panel's chips and what a press on the row does.
 * @returns {object} The rendered page.
 */
const Page = ({text, chips = [], onRow = nothing}: {text: string, chips?: LineChip[], onRow?: () => void}) => {
    const [query, setQuery] = useState(text);

    return (
        <>
            <FilterLine {...rest} chips={chips} query={query} onQuery={setQuery} onErase={() => setQuery('')} />
            <button type="button" onClick={onRow}>row</button>
        </>
    );
};

const isopen = (): boolean => document.querySelector('.compass-line-searching') !== null;
const chip = (): HTMLElement | null => document.querySelector('.compass-line-chip');
const field = (): HTMLElement => screen.getByRole('combobox', {hidden: true});
const opener = (): HTMLElement => document.querySelector('.compass-line-searchopen') as HTMLElement;
const row = (): HTMLElement => screen.getByText('row');

/**
 * Draw the page and open the search, the keyboard in the field.
 *
 * @param {object} page The page.
 * @returns {void}
 */
const openOn = (page: JSX.Element): void => {
    render(page);
    fireEvent.click(opener());
    expect(isopen()).toBe(true);
    expect(document.activeElement).toBe(field());
};

/**
 * What a browser does as a mouse button or a finger's tap goes down on a control: the press, and the focus moved.
 *
 * @param {object} element The control.
 * @returns {void}
 */
const mousedown = (element: HTMLElement): void => {
    fireEvent.mouseDown(element);
    act(() => element.focus());
};

describe('block_compass/FilterLine: leaving the search', () => {
    beforeEach(() => {
        jest.useFakeTimers();
        // The sheet draws the field only while the search is open, and the button only while it is not.
        jest.spyOn(HTMLElement.prototype, 'getClientRects').mockImplementation(function(this: HTMLElement) {
            const hidden = (this === field() && !isopen()) || (this === opener() && isopen());

            return (hidden ? [] : [{}]) as unknown as DOMRectList;
        });
    });

    afterEach(() => {
        jest.restoreAllMocks();
        jest.useRealTimers();
    });

    it('keeps the layout under a mouse press until its click, which finds the field folded', () => {
        const seen: boolean[] = [];
        openOn(<Page text="ca" onRow={() => seen.push(isopen())} />);

        fireEvent.pointerDown(row());
        mousedown(row());
        expect(isopen()).toBe(true);
        expect(chip()).toBeNull();
        fireEvent.pointerUp(row());
        fireEvent.mouseUp(row());
        expect(isopen()).toBe(true);
        expect(chip()).toBeNull();

        fireEvent.click(row());
        expect(seen).toHaveLength(1);
        expect(isopen()).toBe(false);
        expect(chip()).not.toBeNull();
    });

    it('keeps it under a tap, whose focus moves after the finger has left', () => {
        openOn(<Page text="ca" />);

        fireEvent.pointerDown(row());
        fireEvent.pointerUp(row());
        act(() => {
            jest.advanceTimersByTime(350);
        });
        mousedown(row());
        fireEvent.mouseUp(row());
        expect(isopen()).toBe(true);

        fireEvent.click(row());
        expect(isopen()).toBe(false);
    });

    it('folds after a press that ends in no click', () => {
        openOn(<Page text="ca" />);
        fireEvent.pointerDown(document.body);
        fireEvent.pointerUp(document.body);
        expect(isopen()).toBe(true);
        act(() => {
            jest.advanceTimersByTime(400);
        });
        expect(isopen()).toBe(false);
    });

    it.each(['pointerCancel', 'contextMenu'] as const)('folds on %s, after which no click comes', (event) => {
        openOn(<Page text="ca" />);
        fireEvent.pointerDown(document.body);
        expect(isopen()).toBe(true);
        fireEvent[event](document.body);
        expect(isopen()).toBe(false);
    });

    it('folds at once when Tab leaves the field, a press just before it included', () => {
        openOn(<Page text="ca" />);
        fireEvent.keyDown(field(), {key: 'Tab'});
        act(() => row().focus());
        expect(isopen()).toBe(false);
        expect(chip()).not.toBeNull();

        fireEvent.click(opener());
        fireEvent.pointerDown(field());
        fireEvent.pointerUp(field());
        fireEvent.keyDown(field(), {key: 'Tab'});
        act(() => row().focus());
        expect(isopen()).toBe(false);
    });

    it('lets a press on a control of the line land before the empty field folds', () => {
        openOn(<Page text="" />);
        const organise = screen.getByRole('button', {name: /line_organise/});

        fireEvent.pointerDown(organise);
        mousedown(organise);
        expect(isopen()).toBe(true);
        fireEvent.pointerUp(organise);
        fireEvent.click(organise);
        expect(isopen()).toBe(false);
        expect(organise.getAttribute('aria-expanded')).toBe('true');
    });

    it('gives the keyboard to the search button, not to a field about to fold, after a chip is pressed', () => {
        openOn(<Page text="" chips={[{key: 'cf-area', label: 'Area', title: 'Area', field: null}]} />);
        const pressed = chip() as HTMLElement;
        // The row redraws without the chip it stands for.
        pressed.addEventListener('click', () => pressed.classList.remove('compass-line-chip'));

        fireEvent.pointerDown(pressed);
        mousedown(pressed);
        fireEvent.pointerUp(pressed);
        fireEvent.click(pressed);
        expect(isopen()).toBe(false);
        expect(document.activeElement).toBe(opener());
    });

    it('forgets a fold that waits when the search is asked for again', () => {
        openOn(<Page text="ca" />);
        // The slash key asks for a line that is on screen.
        jest.spyOn(HTMLElement.prototype, 'getBoundingClientRect').mockReturnValue(new DOMRect(0, 0, 600, 40));
        fireEvent.pointerDown(row());
        mousedown(row());
        fireEvent.pointerUp(row());
        fireEvent.keyDown(document.body, {key: '/'});
        act(() => {
            jest.advanceTimersByTime(400);
        });
        expect(isopen()).toBe(true);
        expect(document.activeElement).toBe(field());
    });
});

describe('block_compass/FilterLine: the search and core\'s own combobox handler', () => {
    /** How theme_boost/aria finds the comboboxes it drives (theme/boost/amd/src/aria.js, comboboxFix()). */
    const CORE = '[role="combobox"][aria-controls]:not([aria-haspopup=dialog])';

    it('is a combobox core does not drive, so Enter with nothing highlighted is left to the line', () => {
        const core: string[] = [];
        const listen = (event: KeyboardEvent): void => {
            if ((event.target as HTMLElement).matches(CORE)) {
                core.push(event.key);
            }
        };
        document.addEventListener('keydown', listen, true);
        openOn(<Page text="ca" />);

        // The control: the selector finds a plain combobox, in the same document.
        const plain = document.createElement('input');
        plain.setAttribute('role', 'combobox');
        plain.setAttribute('aria-controls', 'nothing');
        document.body.append(plain);
        fireEvent.keyDown(plain, {key: 'Enter'});
        expect(core).toEqual(['Enter']);
        plain.remove();

        ['Enter', 'ArrowDown', 'ArrowUp', 'Escape'].forEach((key) => fireEvent.keyDown(field(), {key}));
        document.removeEventListener('keydown', listen, true);

        expect(core).toEqual(['Enter']);
        expect(field().getAttribute('aria-controls')).not.toBeNull();
        expect(field().getAttribute('aria-expanded')).toBe('false');
    });
});
