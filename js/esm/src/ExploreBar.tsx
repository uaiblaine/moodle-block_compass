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
 * The filter bar of "All courses": the family's bar (kit.ts) with this block's facts and nouns (ADR-031).
 *
 * The bar draws, folds and owns the keyboard; Explore owns what is in force, its counts and where it is kept.
 * This turns the one into the other: the scopes, the star, the course fields as single-value facets, Organise,
 * the view, and what the open search offers. Paged mode holds no rows to count (ADR-004): no count anywhere, and
 * No grouping in its place, off, with the reason.
 *
 * @module     block_compass/ExploreBar
 * @copyright  2026 Anderson Blaine
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

import {useId, useMemo} from 'react';
import type {Selection} from './filter';
import {FilterBar} from './kit';
import type {Cell, Criterion, Facet, FacetValues, Suggestion} from './kit';
import {fillCount} from './str';
import type {BlockConfig, FilterField} from './types';

/** Counts per option, when the browser holds the rows to count; null means no number is true yet. */
export type Facets = {
    status: Record<string, number> | null,
    star: number | null,
    fields: Map<string, Map<number, number>> | null,
};

/**
 * What a control would make the criteria: its own group's value replaced, every other kept; or one course, for a
 * course suggestion.
 */
export type Candidate = {
    scope?: string,
    star?: boolean,
    field?: string,
    value?: number,
    courseid?: number,
};

/** A course the suggestions may offer. */
export type BarCourse = {id: number, name: string, url: string};

/** A filter the suggestions may offer, and what it would put in force. */
type BarFilter = Suggestion & {candidate: Candidate};

type ExploreBarProps = {
    config: BlockConfig,
    paged: boolean,
    /** The number of courses the list shows; paged mode knows none. */
    shown: number,
    /** The scopes this viewer has. */
    scopes: string[],
    scope: string,
    star: boolean,
    fields: FilterField[],
    selection: Selection,
    /** The counts under the search, and those the suggestions state, which empty the field when chosen. */
    facets: Facets,
    untyped: Facets,
    group: string,
    sort: string,
    view: string,
    query: string,
    /** Whether paged mode's search is out. */
    searching: boolean,
    courses: BarCourse[],
    /** Whether the panel was left open. */
    panelopen: boolean,
    onCriteria: (scope: string, star: boolean) => void,
    onSelection: (selection: Selection) => void,
    onGroup: (group: string) => void,
    onSort: (sort: string) => void,
    onView: (view: string) => void,
    onQuery: (query: string) => void,
    onPanel: (open: boolean) => void,
    onClearFilters: () => void,
    onClearAll: () => void,
    onPreview: (candidate: Candidate | null) => void,
};

/**
 * The fewest characters that search: the browser filters by one, the server answers none under two
 * (explore::SEARCH_MIN_LENGTH).
 *
 * @param {boolean} paged Whether the server searches.
 * @returns {number} The characters.
 */
export const searchFloor = (paged: boolean): number => (paged ? 2 : 1);

/**
 * A scope's name, by the literal key of each.
 *
 * @param {object} labels The strings.
 * @param {string} scope The scope.
 * @returns {string} Its label.
 */
const scopeLabel = (labels: Record<string, string>, scope: string): string => ({
    all: labels.chip_all,
    "new": labels.chip_new,
    pending: labels.chip_pending,
    scheduled: labels.chip_scheduled,
    programs: labels.chip_programs,
}[scope] ?? scope);

/**
 * The scope's cells. The bar hides a cell that counts zero, and All is the way back to every course: at zero under
 * another scope it states no number, so it stays.
 *
 * @param {object} props See ExploreBarProps.
 * @returns {Array} The cells.
 */
const cellsOf = ({config, scopes, scope, facets}: ExploreBarProps): Cell[] => scopes.map((value) => {
    const count = facets.status === null ? undefined : facets.status[value] ?? 0;

    return {
        value,
        label: scopeLabel(config.labels, value),
        count: value === 'all' && scope !== 'all' && count === 0 ? undefined : count,
    };
});

/**
 * A course field as a facet of the panel.
 *
 * @param {object} field The field.
 * @param {Map|null} counts What each of its values would keep, or null where none is known.
 * @returns {object} The facet.
 */
const facetOf = (field: FilterField, counts: Map<number, number> | null): Facet => ({
    key: field.key,
    label: field.label,
    kind: 'single',
    options: field.values.map((value) => ({
        value: String(value.key),
        label: value.label,
        count: counts === null ? undefined : counts.get(value.key) ?? 0,
    })),
});

/**
 * The selection as the bar holds it: a list of texts per field.
 *
 * @param {object} selection Field key => value key.
 * @returns {object} Field key => its one value.
 */
const valuesOf = (selection: Selection): FacetValues => Object.fromEntries(
    Object.entries(selection).map(([field, value]) => [field, [String(value)]])
);

/**
 * The selection the bar hands back.
 *
 * @param {object} values Field key => its one value.
 * @returns {object} Field key => value key.
 */
const selectionOf = (values: FacetValues): Selection => Object.fromEntries(
    Object.entries(values).map(([field, [value]]) => [field, Number(value)])
);

/**
 * Whether two selections are the same, so a press on what is chosen already asks nothing.
 *
 * @param {object} one Field key => value key.
 * @param {object} other Field key => value key.
 * @returns {boolean} Whether they are.
 */
const isSame = (one: Selection, other: Selection): boolean => {
    const keys = Object.keys(one);

    return keys.length === Object.keys(other).length && keys.every((key) => one[key] === other[key]);
};

/**
 * What the open search may put in force: each scope, the star and each field value not in force, with what it would
 * keep without the text.
 *
 * @param {object} props See ExploreBarProps.
 * @returns {Array} The filters.
 */
const filtersOf = ({config, scopes, scope, star, fields, selection, untyped}: ExploreBarProps): BarFilter[] => {
    const {labels} = config;
    const filters: BarFilter[] = scopes.filter((value) => value !== scope).map((value) => ({
        key: `scope-${value}`,
        label: scopeLabel(labels, value),
        group: labels.status,
        count: untyped.status === null ? undefined : untyped.status[value] ?? 0,
        candidate: {scope: value},
    }));
    if (config.favouritesenabled && !star) {
        filters.push({key: 'star', label: labels.chip_favourites, count: untyped.star ?? undefined, candidate: {star: true}});
    }
    fields.forEach((field) => {
        const counts = untyped.fields?.get(field.key) ?? null;
        field.values.filter((value) => selection[field.key] !== value.key).forEach((value) => filters.push({
            key: `cf-${field.key}-${value.key}`,
            label: value.label,
            group: field.label,
            count: counts === null ? undefined : counts.get(value.key) ?? 0,
            candidate: {field: field.key, value: value.key},
        }));
    });

    return filters;
};

/**
 * What a control the bar points at would make the criteria.
 *
 * @param {object} criterion What the bar says.
 * @param {Array} filters The filters the search offers.
 * @returns {object|null} The candidate, or null for a filter that has gone.
 */
const candidateOf = (criterion: Criterion, filters: BarFilter[]): Candidate | null => {
    switch (criterion.kind) {
        case 'scope':
            return {scope: criterion.value};
        case 'favourites':
            return {star: true};
        case 'facet':
            return {field: criterion.facet, value: Number(criterion.value)};
        case 'item':
            return {courseid: Number(criterion.key)};
        default:
            return filters.find((filter) => filter.key === criterion.key)?.candidate ?? null;
    }
};

/**
 * The bar.
 *
 * @param {object} props See ExploreBarProps.
 * @returns {object} The bar.
 */
const ExploreBar = (props: ExploreBarProps) => {
    const {config, paged, shown, scope, star, fields, selection, facets, untyped, courses, onCriteria, onSelection} = props;
    const {labels} = config;
    const id = useId();
    const filters = useMemo(() => filtersOf(props), [config, props.scopes, scope, star, fields, selection, untyped]);
    /**
     * Put a suggested filter in force, the rest kept.
     *
     * @param {string} key The filter.
     * @returns {void}
     */
    const applyFilter = (key: string): void => {
        const candidate = filters.find((filter) => filter.key === key)?.candidate;
        if (candidate?.field !== undefined && candidate.value !== undefined) {
            onSelection({...selection, [candidate.field]: candidate.value});
        } else if (candidate) {
            onCriteria(candidate.scope ?? scope, candidate.star ?? star);
        }
    };
    /**
     * Hand over the course fields' new selection.
     *
     * @param {object} values The bar's values.
     * @returns {void}
     */
    const changeFields = (values: FacetValues): void => {
        const next = selectionOf(values);
        if (!isSame(next, selection)) {
            onSelection(next);
        }
    };
    /**
     * Go to a suggested course.
     *
     * @param {string} key The course's id.
     * @returns {void}
     */
    const openCourse = (key: string): void => {
        const course = courses.find((entry) => String(entry.id) === key);
        if (course) {
            window.location.assign(course.url);
        }
    };
    /**
     * Check a scope; the star stays as it is.
     *
     * @param {string} value The scope.
     * @returns {void}
     */
    const checkScope = (value: string): void => onCriteria(value, star);
    /**
     * Press or release the star; the scope stays as it is.
     *
     * @returns {void}
     */
    const toggleStar = (): void => onCriteria(scope, !star);

    return (
        <div className="compass-explore-filters">
            <FilterBar
                id={id}
                label={labels.filterby}
                assets={config.assets}
                words={{things: labels.line_things, thingsOne: labels.line_thing}}
                // Tier 3's own live region says the count, with the rest of what happens to the list.
                count={paged
                    ? {total: null, silent: true}
                    : {total: shown, spoken: fillCount(labels, 'resultsshown', shown), silent: true}}
                scope={{
                    label: labels.status,
                    value: scope,
                    cells: cellsOf(props),
                    onChange: checkScope,
                }}
                favourites={config.favouritesenabled ? {
                    pressed: star,
                    count: facets.star ?? undefined,
                    onToggle: toggleStar,
                } : undefined}
                facets={fields.map((field) => facetOf(field, facets.fields?.get(field.key) ?? null))}
                values={valuesOf(selection)}
                onFacets={changeFields}
                onPreview={(criterion) => props.onPreview(criterion === null ? null : candidateOf(criterion, filters))}
                panelOpen={props.panelopen}
                onPanel={props.onPanel}
                organise={{
                    group: {
                        // The rows of paged mode come a page of one group at a time: it is grouped whatever is stored.
                        value: paged ? 'category' : props.group,
                        choices: [
                            {value: 'category', label: labels.organise_group_category, icon: 'groupcategory'},
                            {
                                value: 'none',
                                label: labels.organise_group_none,
                                icon: 'groupnone',
                                unavailable: paged ? labels.organise_group_none_paged : undefined,
                            },
                        ],
                        onChange: props.onGroup,
                    },
                    sort: {
                        value: props.sort,
                        choices: [
                            {value: 'name', label: labels.organise_sort_name, icon: 'sortname'},
                            {value: 'recent', label: labels.organise_sort_recent, icon: 'sortrecent'},
                        ],
                        onChange: props.onSort,
                    },
                }}
                view={{value: props.view, choices: [{value: 'cards'}, {value: 'list'}], onChange: props.onView}}
                search={config.showsearch ? {
                    value: props.query,
                    min: searchFloor(paged),
                    placeholder: labels.searchcourses,
                    'short': labels.searchplaceholder,
                    busy: props.searching,
                    onChange: props.onQuery,
                    suggestions: {
                        filters,
                        items: courses.map((course) => ({key: String(course.id), label: course.name})),
                        itemsLabel: labels.line_suggestcourses,
                        onFilter: applyFilter,
                        onItem: openCourse,
                    },
                } : undefined}
                onClearFilters={props.onClearFilters}
                onClearAll={props.onClearAll}
            />
        </div>
    );
};

export default ExploreBar;
