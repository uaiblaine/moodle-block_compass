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
 * The only module that talks to the server.
 *
 * The core/ajax and core_user/repository modules are AMD, which an ES module cannot import,
 * so they are loaded through the bridge in amd.ts; every web service call and preference
 * write of the client goes through here.
 *
 * @module     block_compass/repository
 * @copyright  2026 Anderson Blaine
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

import {amd} from './amd';
import type {
    Attention, CalendarState, CalendarView, CardDetail, DayAnswer, ExploreState, Failure, FilterParam, Inventory, NewsAnswer,
    RowPage, SearchHits, SoonAnswer, StripCounts, StripPayload,
} from './types';

type AjaxRequest = {methodname: string, args: Record<string, unknown>};

type AjaxModule = {
    call: (requests: AjaxRequest[]) => Promise<unknown>[],
};

type UserPreference = {name: string, value: string, userid: number};

type UserRepository = {
    setUserPreferences: (preferences: UserPreference[]) => Promise<unknown>,
    setUserPreference: (name: string, value: string | null, userid: number) => Promise<unknown>,
};

/** Memoised so the bridge is crossed once per page, not once per call. */
let loading: Promise<AjaxModule> | null = null;

/**
 * How many times a failed read is asked again before the failure reaches the component.
 *
 * The owner's policy (ADR-010 decision 12, as amended): a first load failed once on a slow network
 * or environment, so every read gets two more tries, about two seconds apart, before "could not be
 * loaded" appears. Any failure counts, a dropped connection and a server exception alike. There is
 * no test seam: the client has no JS runner, and a PHPUnit rule over this file pins the constants.
 */
const RETRY_ATTEMPTS = 2;

/** The wait before each retry, in milliseconds, before its jitter. */
const RETRY_DELAY_MS = 2000;

/**
 * Each wait moves by a random offset of up to this much either way, drawn per wait: the reads of a
 * page, and of every page that failed with them, would otherwise come back together in two waves,
 * on the very server whose trouble made them fail.
 */
const RETRY_JITTER_MS = 500;

/**
 * The wait before one retry: the delay and its jitter, or the bare delay on a Behat site, so a
 * scenario's timing stays the same on every run.
 *
 * @returns {number} Milliseconds.
 */
const retryDelay = (): number => {
    if (document.body.classList.contains('behat-site')) {
        return RETRY_DELAY_MS;
    }

    return RETRY_DELAY_MS + Math.round((Math.random() * 2 - 1) * RETRY_JITTER_MS);
};

/**
 * Called before each retry with the retry's number (1 or 2) and the number of retries, and with
 * attempt 0 once no read is retrying any more - answered or given up - so the listener can clear
 * its notice whichever read lit it. Block shows it as "Reconnecting…".
 */
export type RetryListener = (attempt: number, attempts: number) => void;

let retrylistener: RetryListener | null = null;

/** How many reads are between a failed attempt and their next; the line clears when none is. */
let retrying = 0;

/**
 * Register the one listener the retries report to, or none.
 *
 * @param {Function|null} listener The listener.
 * @returns {void}
 */
export const onRetry = (listener: RetryListener | null): void => {
    retrylistener = listener;
};

/**
 * Whether a rejection is the network's rather than the server's.
 *
 * A web-service exception always carries a Moodle errorcode; core/ajax rejects a transport
 * failure with whatever jQuery reported, which has none. The browser's offline flag is the
 * second signal. This tells the two messages apart ("Connection lost" or not); it no longer
 * decides whether a read is retried, because every failed read is.
 *
 * @param {unknown} error The rejection.
 * @returns {boolean} Whether it is a transport failure.
 */
export const isTransportFailure = (error: unknown): boolean => {
    if (typeof navigator !== 'undefined' && navigator.onLine === false) {
        return true;
    }

    return !(error !== null && typeof error === 'object' && 'errorcode' in error);
};

/**
 * Why a read failed, for the state that keeps it until its notice is drawn.
 *
 * @param {unknown} error The rejection.
 * @returns {string} The failure; str.ts's failureText() words it.
 */
export const failureOf = (error: unknown): Failure => (isTransportFailure(error) ? 'transport' : 'server');

/**
 * Wait, as a promise.
 *
 * @param {number} ms How long.
 * @returns {Promise} Resolves afterwards.
 */
const sleep = (ms: number): Promise<void> => new Promise((resolve) => {
    window.setTimeout(resolve, ms);
});

/**
 * Core's AMD core/ajax, through the bridge, loaded once per page.
 *
 * @returns {Promise} The module.
 */
const ajaxModule = (): Promise<AjaxModule> => {
    if (!loading) {
        loading = amd<AjaxModule>('core/ajax');
    }

    return loading;
};

/**
 * Call one web service, once.
 *
 * @param {string} methodname The external function.
 * @param {object} args Its arguments.
 * @returns {Promise} The answer.
 */
const call = async<T>(methodname: string, args: Record<string, unknown>): Promise<T> => {
    const ajax = await ajaxModule();

    return await ajax.call([{methodname, args}])[0] as T;
};

/**
 * Call one READ web service, retrying any failure twice, about two seconds apart, before giving up.
 *
 * Reads only: the ten services below answer questions, so asking again changes nothing. Writes
 * are never retried - the star goes through call(), the view, the toolbar and the archive through
 * core_user/repository - because a write that may have landed must not be sent again. The
 * callers' sequence numbers already drop an answer that arrives after they moved on.
 *
 * A read that travelled in a batch (getStripWithNews()) hands its share of the batch in as first: that
 * is its first attempt, and each retry asks this read again alone, through call().
 *
 * @param {string} methodname The external function.
 * @param {object} args Its arguments.
 * @param {Promise|null} first The first attempt's answer when it was already asked in a batch; null asks it here.
 * @returns {Promise} The answer, or the last rejection.
 */
const read = async<T>(methodname: string, args: Record<string, unknown>, first: Promise<T> | null = null): Promise<T> => {
    let retried = false;
    /**
     * This read is over: if it had been retrying, say so once no read is.
     *
     * @returns {void}
     */
    const settle = (): void => {
        if (!retried) {
            return;
        }
        retrying--;
        if (retrying === 0 && retrylistener) {
            retrylistener(0, RETRY_ATTEMPTS);
        }
    };
    for (let attempt = 0; ; attempt++) {
        try {
            const answer = await (attempt === 0 && first !== null ? first : call<T>(methodname, args));
            settle();

            return answer;
        } catch (e) {
            if (attempt >= RETRY_ATTEMPTS) {
                settle();
                throw e;
            }
            if (!retried) {
                retried = true;
                retrying++;
            }
            if (retrylistener) {
                retrylistener(attempt + 1, RETRY_ATTEMPTS);
            }
            await sleep(retryDelay());
        }
    }
};

/**
 * Tier 1 for the current user: three strips and the counts.
 *
 * @returns {Promise} The payload.
 */
export const getAttention = (): Promise<Attention> =>
    read<Attention>('block_compass_get_attention', {});

/**
 * Progress and image for a batch of courses: tier 1 cards marked pending or without an image, tier 3 rows in view.
 *
 * @param {number[]} courseids At most 24 ids; the service refuses more.
 * @param {boolean} generated Whether a course with no image gets the theme's generated one (CardFlags.generated).
 * @returns {Promise} The details list.
 */
export const getCardDetails = (courseids: number[], generated = false): Promise<{details: CardDetail[]}> =>
    read<{details: CardDetail[]}>('block_compass_get_card_details', {courseids, generated});

/**
 * Set or unset the core course star, through core's own service, so it is the star the Course
 * overview block shows.
 *
 * @param {number} courseid The course.
 * @param {boolean} favourite Whether the course becomes a favourite.
 * @returns {Promise} Resolves when the star is written.
 */
export const setFavourite = (courseid: number, favourite: boolean): Promise<unknown> =>
    call<unknown>('core_course_set_favourite_courses', {courses: [{id: courseid, favourite}]});

/**
 * Tier 3 for the current user: every active course, grouped by category.
 *
 * In paged mode the groups arrive with their counts and an empty courses list; the rows
 * come through getInventoryRows() group by group.
 *
 * @returns {Promise} The payload.
 */
export const getInventory = (): Promise<Inventory> =>
    read<Inventory>('block_compass_get_inventory', {});

/**
 * One page of one group of tier 3: any group in paged mode, the archived and invisible groups in both modes.
 *
 * The chip, the sort and the custom-field filters are parameters because in paged mode the
 * browser does not hold the group's rows to filter or reorder them itself.
 *
 * @param {number} groupid The group: a category id, or GROUP_DORMANT, GROUP_ARCHIVED or GROUP_INVISIBLE.
 * @param {number} after Id of the last row the client holds; 0 for the first page.
 * @param {string} chip all, new, favourites or pending.
 * @param {string} sort name or recent.
 * @param {object[]} filters The pressed custom-field chips, one per field.
 * @returns {Promise} The rows, whether more remain, and the cursor to send back.
 */
export const getInventoryRows = (
    groupid: number,
    after: number,
    chip: string,
    sort: string,
    filters: FilterParam[],
): Promise<RowPage> =>
    read<RowPage>('block_compass_get_inventory_rows', {groupid, after, chip, sort, filters});

/**
 * Server-side search over the current user's courses, in paged mode.
 *
 * @param {string} query The raw query; the server normalises it the way filter.ts does.
 * @param {object[]} filters The pressed custom-field chips, one per field.
 * @returns {Promise} The rows, each carrying its groupid, and whether the list was cut.
 */
export const searchInventory = (query: string, filters: FilterParam[]): Promise<SearchHits> =>
    read<SearchHits>('block_compass_search_inventory', {query, filters});

/**
 * The calendar strip for the current user: both views' days over the window (ADR-014).
 *
 * A read like the others, so it gets the bounded retry. The block asks for it only once tier 1
 * has settled (decision 2).
 *
 * @returns {Promise} The payload.
 */
export const getStrip = (): Promise<StripPayload> =>
    read<StripPayload>('block_compass_get_strip', {});

/**
 * The closed strip's counts for the current user: plain numbers by period in both views (ADR-014
 * amendment 11).
 *
 * Asked once tier 1 has settled, and only while the strip is closed; an open strip that closes sums
 * its own payload instead (calendar.ts, countsOf()).
 *
 * @returns {Promise} The counts.
 */
export const getStripCounts = (): Promise<StripCounts> =>
    read<StripCounts>('block_compass_get_strip_counts', {});

/**
 * One day's items in one view, through core's pipeline for the learning view (decision 7).
 *
 * @param {string} date The day, Y-m-d in the user's timezone, inside the strip's window.
 * @param {string} view learning or teaching.
 * @returns {Promise} The day's items.
 */
export const getDay = (date: string, view: CalendarView): Promise<DayAnswer> =>
    read<DayAnswer>('block_compass_get_day', {date, view});

/**
 * Up next for the current user in one view: what is still open from now to the horizon (ADR-016).
 *
 * A read like the others, so it gets the bounded retry. Asked only when the gate the counts or the
 * strip carry opens (calendar.ts, gateOpens()), never per minute; the answer is never cached.
 *
 * @param {string} view learning or teaching.
 * @returns {Promise} The open items, the pruned gate lists and the server's clock.
 */
export const getSoon = (view: CalendarView): Promise<SoonAnswer> =>
    read<SoonAnswer>('block_compass_get_soon', {view});

/**
 * The courses open for enrolment for the current user, grouped by reference category (ADR-017).
 *
 * A read like the others, so it gets the bounded retry. Asked alone only with the calendar off, after tier 1
 * has settled, and when a batch's news failed and is asked again; with the calendar on it leaves beside the
 * strip's first read (getStripWithNews()). Never on a timer, and never while the line is hidden for this
 * sign-in (OpenCourses.tsx, useNews()).
 *
 * @returns {Promise} The band, the count, the groups and the link to everything open.
 */
export const getNews = (): Promise<NewsAnswer> =>
    read<NewsAnswer>('block_compass_get_news', {});

/**
 * The strip's first read and the news, as the block hands them out: the strip's answer for the shape the
 * strip had when the pair left (open: the row; closed: the counts), and the news.
 */
export type StripFirst = {open: true, answer: Promise<StripPayload>} | {open: false, answer: Promise<StripCounts>};

/** The pair one batch carries; see getStripWithNews(). */
export type StripWithNews = {strip: StripFirst, news: Promise<NewsAnswer>};

/**
 * The strip's first read and the open-courses line in ONE request (ADR-017 amendment 1): get_strip_counts
 * with the strip closed or get_strip with it open, then get_news, through core's batch. One bootstrap and
 * one session check instead of two, and the news lands with the counts.
 *
 * On 5.2 the batch is AMD core/ajax's call([...]) (amendment 1, decision 5): one request, and one promise
 * per call. The strip's read goes first: core's service.php runs the calls in order and, with a Moodle
 * cookie, stops at the first that fails, so the strip's read, the one the page needs most, always runs.
 * Each call's promise settles on its own (lib/amd/src/ajax.js, requestSuccess()): an answered strip read
 * keeps its answer when get_news fails, and a failed strip read rejects both, get_news having not run. Each
 * read the batch did not answer is asked again alone, through its own read() - the batch was its first
 * attempt, two retries 2 s apart follow, then its own notice. Retrying the pair together would let a fault
 * in one fail the other three times. get_soon never joins (its gate opens from the counts' own answer), and
 * a later get_strip or get_day is never batched: the news has been asked by then.
 *
 * Asked once per load, by the block, once tier 1 has settled and only with the line on and not hidden.
 *
 * @param {boolean} open Whether the strip is open: its first read is then get_strip, else get_strip_counts.
 * @returns {object} Each read's promise; see StripWithNews.
 */
export const getStripWithNews = (open: boolean): StripWithNews => {
    const stripmethod = open ? 'block_compass_get_strip' : 'block_compass_get_strip_counts';
    const batch = ajaxModule().then((ajax) => ajax.call([
        {methodname: stripmethod, args: {}},
        {methodname: 'block_compass_get_news', args: {}},
    ]));
    const news = read<NewsAnswer>('block_compass_get_news', {}, batch.then((calls) => calls[1] as Promise<NewsAnswer>));
    const strip: StripFirst = open
        ? {open: true, answer: read<StripPayload>(stripmethod, {}, batch.then((calls) => calls[0] as Promise<StripPayload>))}
        : {open: false, answer: read<StripCounts>(stripmethod, {}, batch.then((calls) => calls[0] as Promise<StripCounts>))};

    return {strip, news};
};

/**
 * Remember the calendar strip as the viewer left it: the view, the filter, the relevance switch,
 * whether it is open, Up next hidden (soon) and the open-courses line hidden (news) when they are.
 * Called only through calendarpref.ts, which holds every member so that no writer drops another's.
 *
 * One JSON object through core's preference route, as the tier 3 toolbar is; the shell validates
 * its shape when it reads it back (classes/local/calendar_preference.php). A write, so never retried.
 *
 * @param {object} state The view, the filter, the relevance switch, the open flag and the soon member.
 * @returns {Promise} Resolves once the preference is written.
 */
export const setCalendarPreference = async(state: CalendarState): Promise<void> => {
    const repository = await amd<UserRepository>('core_user/repository');
    await repository.setUserPreferences([{name: 'block_compass_calendar', value: JSON.stringify(state), userid: 0}]);
};

/**
 * Remember the shape tier 1 settled to (ADR-018), every surface's member in one value. Called only through
 * tier1shape.ts, which writes only on a change and carries the other surface's member along.
 *
 * One JSON object through core's preference route, as the strip's state is; the shell validates it member by
 * member when it reads it back (classes/local/tier1_preference.php). A write, so never retried.
 *
 * @param {object} value The version and the members, keyed by surface.
 * @returns {Promise} Resolves once the preference is written.
 */
export const setTier1Preference = async(value: Record<string, unknown>): Promise<void> => {
    const repository = await amd<UserRepository>('core_user/repository');
    await repository.setUserPreferences([{name: 'block_compass_tier1', value: JSON.stringify(value), userid: 0}]);
};

/**
 * Remember the tier 3 toolbar as the viewer left it.
 *
 * One JSON object through the same route as the view. It is declared PARAM_RAW, so cleaning
 * changes nothing and the route accepts it; the shell validates the shape when it reads it
 * back, and the client the field membership when the inventory's fields arrive.
 *
 * @param {object} state The grouping, the sort, the scope, the star, the field selection and the panel.
 * @returns {Promise} Resolves once the preference is written.
 */
export const setExplorePreference = async(state: ExploreState): Promise<void> => {
    const repository = await amd<UserRepository>('core_user/repository');
    await repository.setUserPreferences([{name: 'block_compass_explore', value: JSON.stringify(state), userid: 0}]);
};

/**
 * Persist the viewer's choice of tier 3 view, through core's own preference route.
 *
 * Compass ships no write service for this: core_user/repository posts to core's own
 * preference route, which refuses a value outside the choices lib.php declares. The userid
 * must be passed, as 0: the module's checkUserId() compares Number(userid) against 0 and the
 * current user, and an omitted one is NaN, which matches neither and throws
 * (user/amd/src/repository.js).
 *
 * @param {string} view list or cards.
 * @returns {Promise} Resolves once the preference is written.
 */
export const setViewPreference = async(view: string): Promise<void> => {
    const repository = await amd<UserRepository>('core_user/repository');
    await repository.setUserPreferences([{name: 'block_compass_view', value: view, userid: 0}]);
};

/** The most preferences one archive request carries; see setArchived(). */
export const ARCHIVE_BATCH = 50;

/**
 * Archive or bring back courses, through core's own preference routes.
 *
 * The preference is the Course overview block's own, block_myoverview_hidden_course_<id>, so
 * both blocks share one archive: 1 archives, null deletes the row, which is how core's own
 * block brings a course back.
 *
 * Archiving is batched at ARCHIVE_BATCH, because each write is one row plus about three reads
 * with no bulk SQL, and because the batch route abandons the rest of a batch at the first item
 * it cannot write, with no transaction - so this stops at the first failed batch and lets the
 * error travel rather than retrying over a state it no longer knows.
 *
 * Bringing back goes one course at a time through the single-preference route: the batch
 * route's body is declared as a map of strings, and a null in it makes core answer with a
 * 500. The single route treats a null value as a delete and is the one core's own block uses
 * for exactly this (blocks/myoverview/amd/src/view.js). The client only ever brings back one
 * course at a time, so the loop costs nothing a batch would save.
 *
 * @param {number[]} courseids The courses, in the order they are written.
 * @param {boolean} archived Whether they become archived.
 * @returns {Promise} Resolves once everything is written; rejects at the first write that is not.
 */
export const setArchived = async(courseids: number[], archived: boolean): Promise<void> => {
    const repository = await amd<UserRepository>('core_user/repository');
    if (!archived) {
        for (const id of courseids) {
            await repository.setUserPreference(`block_myoverview_hidden_course_${id}`, null, 0);
        }

        return;
    }
    for (let at = 0; at < courseids.length; at += ARCHIVE_BATCH) {
        const batch = courseids.slice(at, at + ARCHIVE_BATCH).map((id) => ({
            name: `block_myoverview_hidden_course_${id}`,
            value: '1',
            userid: 0,
        }));
        await repository.setUserPreferences(batch);
    }
};
