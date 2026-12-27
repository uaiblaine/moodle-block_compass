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


/**
 * The filter bar of "All courses" over the kit's: what this block tells it, and what it does with what comes back.
 *
 * How the bar draws, folds and moves the keyboard is the kit's, and tested there.
 *
 * @copyright  2026 Anderson Blaine
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

import {act, fireEvent, render, screen, within} from '@testing-library/react';
import type {ComponentProps} from 'react';
import ExploreBar from '../src/ExploreBar';
import type {BlockConfig, FilterField} from '../src/types';

/** Every word is its own key, but the ones with a value in them, so a test names what it looks for by its string. */
const words = (known: Record<string, string>) => new Proxy(known, {get: (target, key: string) => target[key] ?? key});

const config = {
    labels: words({'resultsshown': '{$a} courses shown'}),
    assets: {
        strings: words({
            count: '{$a->count} {$a->things}', facetchip: '{$a->facet}: {$a->value}', favouritescount: 'favourites {$a}',
            filtersinforce: 'filters {$a}', removefilter: 'remove {$a}', searchchip: 'search: {$a}', showcount: 'show {$a}',
        }),
        icons: new Proxy({}, {get: (_, name: string) => `<i class="i-${name}"></i>`}),
    },
    showsearch: true,
    favouritesenabled: true,
} as unknown as BlockConfig;

const fields: FilterField[] = [
    {key: 'delivery', label: 'Delivery', values: [{key: 1, label: 'Online'}, {key: 2, label: 'On campus'}, {key: 3, label: 'Hybrid'}]},
    {key: 'level', label: 'Level', values: [{key: 1, label: 'Basic'}]},
] as FilterField[];

const counts = {
    status: {all: 9, "new": 2, pending: 0, scheduled: 1},
    star: 3,
    fields: new Map([['delivery', new Map([[1, 5], [2, 4]])], ['level', new Map([[1, 7]])]]),
};
const unknown = {status: null, star: null, fields: null};

const on = {
    onCriteria: jest.fn(), onSelection: jest.fn(), onGroup: jest.fn(), onSort: jest.fn(), onView: jest.fn(), onQuery: jest.fn(),
    onPanel: jest.fn(), onClearFilters: jest.fn(), onClearAll: jest.fn(), onPreview: jest.fn(),
};

/**
 * Draw the bar.
 *
 * @param {object} props What differs from full mode with nothing in force.
 * @returns {object} The bar.
 */
const draw = (props: Partial<ComponentProps<typeof ExploreBar>> = {}): HTMLElement => {
    render(<ExploreBar config={config} paged={false} shown={9} scopes={['all', 'new', 'pending', 'scheduled']} scope="all"
        star={false} fields={fields} selection={{}} facets={counts} untyped={counts} group="none" sort="name" view="list" query=""
        searching={false} courses={[]} panelopen={false} {...on} {...props} />);

    return screen.getByRole('group', {name: 'filterby'});
};
const paged = {paged: true, facets: unknown, untyped: unknown};
const button = (name: string): HTMLElement => screen.getByRole('button', {name});
const open = (name: string): HTMLElement => {
    fireEvent.click(button(name));

    return document.getElementById(button(name).getAttribute('aria-controls') ?? '') as HTMLElement;
};
const cells = (): (string | null)[] => within(screen.getByRole('radiogroup', {name: 'status'})).getAllByRole('radio')
    .map((cell) => cell.textContent);
const search = (): HTMLElement => {
    fireEvent.click(button('searchcourses'));

    return screen.getByRole('combobox', {name: 'searchcourses'});
};
const options = (): (string | null)[] => screen.queryAllByRole('option').map((option) => option.textContent);

describe('the scope and the star', () => {
    it('counts each scope and leaves out one that would list nothing', () => {
        draw();
        expect(cells()).toEqual(['chip_all 9', 'chip_new 2', 'chip_scheduled 1']);
    });

    it('keeps All, the way back, when another scope lists nothing', () => {
        draw({scope: 'new', facets: {...counts, status: {all: 0, "new": 0}}});
        expect(cells()).toEqual(['chip_all ', 'chip_new 0']);
    });

    it('changes one and keeps the other', () => {
        draw({scope: 'new', star: true});
        fireEvent.click(screen.getByRole('radio', {name: 'chip_scheduled 1'}));
        expect(on.onCriteria).toHaveBeenLastCalledWith('scheduled', true);
        fireEvent.click(button('favourites 3'));
        expect(on.onCriteria).toHaveBeenLastCalledWith('new', false);
    });

    it('has no star where favourites are off, and no search where the site has none', () => {
        const bar = draw({config: {...config, favouritesenabled: false, showsearch: false}});
        expect(within(bar).getAllByRole('button').map((one) => one.getAttribute('aria-label')))
            .toEqual(['filters', 'organise', 'view']);
    });
});

describe('the course fields', () => {
    it('are single choices led by "Any", an option nobody has left out', () => {
        draw();
        const panel = open('filters');
        expect(within(within(panel).getByRole('radiogroup', {name: 'Delivery'})).getAllByRole('radio').map((one) => one.textContent))
            .toEqual(['any ', 'Online 5', 'On campus 4']);
    });

    it('change one field and keep the others, with numbers for keys', () => {
        draw({selection: {level: 1}});
        fireEvent.click(within(open('filters 1')).getByRole('radio', {name: 'On campus 4'}));
        expect(on.onSelection).toHaveBeenLastCalledWith({level: 1, delivery: 2});
        fireEvent.click(button('remove Level: Basic'));
        expect(on.onSelection).toHaveBeenLastCalledWith({});
    });

    it('ask nothing for a press on what is chosen already', () => {
        draw({selection: {level: 1}});
        const panel = open('filters 1');
        fireEvent.click(within(panel).getByRole('radio', {name: 'Basic 7'}));
        fireEvent.click(within(within(panel).getByRole('radiogroup', {name: 'Delivery'})).getByRole('radio', {name: 'any'}));
        expect(on.onSelection).not.toHaveBeenCalled();
        fireEvent.click(within(within(panel).getByRole('radiogroup', {name: 'Level'})).getByRole('radio', {name: 'any'}));
        expect(on.onSelection.mock.calls).toEqual([[{}]]);
    });

    it('open the panel for a reader who left it open, and say when it closes', () => {
        draw({panelopen: true});
        expect(button('filters')).toHaveAttribute('aria-expanded', 'true');
        fireEvent.click(button('filters'));
        expect(on.onPanel.mock.calls).toEqual([[false]]);
    });
});

describe('the count', () => {
    const total = (bar: HTMLElement): Element => bar.querySelector('[data-region="block-compass-kit-total"]') as Element;

    it('is said by tier 3\'s own live region, never by the bar too', () => {
        const count = total(draw());
        expect(within(count as HTMLElement).getByText('9 line_things')).toBeInTheDocument();
        expect(within(count as HTMLElement).getByText('9 courses shown')).toHaveClass('visually-hidden');
        expect(count).not.toHaveAttribute('aria-live');
    });

    it('is nowhere in paged mode: the bar, the scope, the star, the options and Show', () => {
        const bar = draw(paged);
        expect(total(bar)).toBeEmptyDOMElement();
        expect(cells()).toEqual(['chip_all ', 'chip_new ', 'chip_pending ', 'chip_scheduled ']);
        expect(button('favourites')).toBeInTheDocument();
        const panel = open('filters');
        expect(panel).not.toHaveTextContent(/\d/);
        expect(within(panel).getByRole('radio', {name: 'Hybrid'})).toBeInTheDocument();
        expect(within(panel).getByRole('button', {name: 'show'})).toBeInTheDocument();
    });
});

describe('Organise and View', () => {
    it('groups and orders, each on its own', () => {
        draw();
        const menu = open('organise');
        expect(within(menu).getAllByRole('menuitemradio', {checked: true}).map((item) => item.textContent))
            .toEqual(['organise_group_none', 'organise_sort_name']);
        fireEvent.click(within(menu).getByRole('menuitemradio', {name: 'organise_sort_recent'}));
        expect(on.onSort).toHaveBeenCalledWith('recent');
        expect(on.onGroup).not.toHaveBeenCalled();
    });

    it('draws paged mode grouped whatever is stored, No grouping off with its reason', () => {
        draw(paged);
        const menu = open('organise');
        const none = within(menu).getByRole('menuitemradio', {name: 'organise_group_none'});
        expect(within(menu).getByRole('menuitemradio', {name: 'organise_group_category'})).toBeChecked();
        expect(none).toHaveAccessibleDescription('organise_group_none_paged');
        fireEvent.click(none);
        expect(on.onGroup).not.toHaveBeenCalled();
    });

    it('offers cards and list, and nothing automatic', () => {
        draw();
        expect(within(open('view')).getAllByRole('menuitemradio').map((item) => item.textContent)).toEqual(['cards', 'list']);
    });
});

describe('the search', () => {
    const courses = [{id: 7, name: 'Online safety', url: '/course/view.php?id=7'}];

    it('starts with the filters that keep most, the ones in force left out', () => {
        draw({scope: 'new', selection: {level: 1}});
        search();
        expect(options()).toEqual(['chip_all status 9', 'Online Delivery 5', 'On campus Delivery 4', 'chip_favourites 3',
            'chip_scheduled status 1']);
    });

    it('counts what a filter would keep without the text, which choosing it empties', () => {
        draw({query: 'on', facets: {status: {all: 0}, star: 0, fields: new Map([['delivery', new Map([[1, 0], [2, 0]])]])}});
        search();
        expect(options()).toEqual(['Online Delivery 5', 'On campus Delivery 4']);
    });

    it.each([
        ['chip_new', 'onCriteria', ['new', true]],
        ['Hybrid', 'onSelection', [{level: 1, delivery: 3}]],
    ] as const)('puts %s in force, the rest kept', (name, callback, expected) => {
        draw({...paged, star: true, selection: {level: 1}, query: name});
        search();
        fireEvent.click(screen.getAllByRole('option')[0]);
        expect(on.onQuery).toHaveBeenLastCalledWith('');
        expect(on[callback]).toHaveBeenLastCalledWith(...expected);
    });

    it('presses the star, the scope kept', () => {
        draw({scope: 'new', query: 'chip_fav'});
        search();
        fireEvent.click(screen.getAllByRole('option')[0]);
        expect(on.onCriteria).toHaveBeenLastCalledWith('new', true);
    });

    it.each([[false, 'search: o'], [true, null]])('says a text of one letter where it narrows the list: paged %s', (served, chip) => {
        const bar = draw({...(served ? paged : {}), query: 'o'});
        const chips = within(bar).queryAllByRole('button', {name: /^remove/}).map((one) => one.textContent);
        expect(chips).toEqual(chip === null ? [] : [chip]);
    });

    it('lists the courses after the filters', () => {
        draw({query: 'onl', courses});
        search();
        expect(options()).toEqual(['Online Delivery 5', 'Online safety']);
        expect(screen.getByRole('group', {name: 'line_suggestcourses'})).toBeInTheDocument();
    });

    it('previews what each kind of control would keep', () => {
        draw({query: 'onl', courses, scope: 'all'});
        const field = search();
        const told = (): unknown => on.onPreview.mock.calls.at(-1)?.[0];
        fireEvent.keyDown(field, {key: 'ArrowDown'});
        expect(told()).toEqual({field: 'delivery', value: 1});
        fireEvent.keyDown(field, {key: 'ArrowDown'});
        expect(told()).toEqual({courseid: 7});
        fireEvent.keyDown(field, {key: 'Escape'});
        expect(told()).toBeNull();
        act(() => screen.getByRole('radio', {name: 'chip_new 2'}).focus());
        expect(told()).toEqual({scope: 'new'});
        act(() => button('favourites 3').focus());
        expect(told()).toEqual({star: true});
        const panel = open('filters');
        act(() => within(panel).getByRole('radio', {name: 'Basic 7'}).focus());
        expect(told()).toEqual({field: 'level', value: 1});
    });
});
