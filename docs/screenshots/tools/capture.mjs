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
 * Capture the README screenshots from a development site seeded by seed_demo.php.
 *
 * Headless Google Chrome over the DevTools protocol (cdp.mjs), at a 2x device scale, with real
 * pointer events to open the calendar cards. Nothing here holds a credential: the session cookies
 * come from a JSON file named by COMPASS_SESSIONS ({"demo.student": "MoodleSession...=...", ...}),
 * written by running session.php once per user, and kept out of the repository.
 *
 *   COMPASS_SESSIONS=/path/sessions.json COMPASS_BASE=http://localhost:8503 \
 *       node capture.mjs [shot ...]
 *
 * The strip opens and closes from its heading and the choice is a user preference, so every shot
 * states the state it needs and presses the heading's toggle when the user is in the other one.
 * Wait for the strip's data (the closed line's counts, or the open row's days), never a fixed sleep.
 *
 * With no shot named, every shot runs except ring and pulse, which need the site's calendar_style
 * set to that style first (finish.py composes styles-ring.png and styles-pulse.png into
 * calendar-styles.png; pulse also writes calendar-pulse.png and calendar-pulse-card.png). Output goes to the
 * parent directory, docs/screenshots/, or to COMPASS_OUT.
 *
 * The news shot (open-courses.png) needs news_enabled=1 and the seeder's open courses; it waits for the line's
 * data and says on stdout whether it got the full line or the compact sentence.
 *
 * The tier 3 shots (explore, filtered, search, filters, organise, preview, phone, narrow) write
 * explore.png and explore-<shot>.png. The filter bar remembers its scope, star, fields, sort and
 * panel per user (block_compass_explore): a shot that presses a filter releases it before it ends.
 *
 * @copyright  2026 Anderson Blaine
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

import {launch, sleep} from './cdp.mjs';
import {readFileSync, writeFileSync} from 'node:fs';
import {dirname, join} from 'node:path';
import {fileURLToPath} from 'node:url';

const here = dirname(fileURLToPath(import.meta.url));
const BASE = process.env.COMPASS_BASE || 'http://localhost:8503';
const OUT = process.env.COMPASS_OUT || join(here, '..');
const SESSIONS = JSON.parse(readFileSync(process.env.COMPASS_SESSIONS, 'utf8'));
const DESKTOP = 1200;
// The bar of All courses is the plugin's copy of the family's filter bar (js/esm/src/dimensionskit).
const KIT = '.compass-explore .block-compass-kit';
const BAR = `${KIT}-bar`;
const FILTERS = `${KIT}-iconbtn[aria-label^="Filters"]`;
const ORGANISE = `${KIT}-iconbtn[aria-label^="Organise"]`;
const PANEL = `${KIT}-fpanel:not([hidden])`;
const SHEET = '.block-compass-kit-fpanel--sheet:not([hidden])';
const SEARCHBOX = `${KIT}-search`;
// A width where the Dashboard's column folds the filter bar to its narrow step (the bar folds below about
// 490 px of its own width; a tablet's 768 px still draws it full).
const NARROW = 500;
// What the search shot types: a word that matches a filter value and course names alike.
const SEARCH = 'on';
// What the filtered shot leaves in force beside Hybrid: a word in three of the seeded Hybrid courses' names.
const FILTERED = 'instruction';

// The day the calendar card opens on: tomorrow, the richest day of the seeded data.
const tomorrow = (() => {
    const date = new Date(Date.now() + 86400000);
    return date.toLocaleDateString('en-GB', {day: 'numeric', month: 'long', timeZone: 'Europe/London'});
})();
// The strip and the reload control at its top-right corner, which a crop of the strip alone would cut.
const STRIP = ['section.compass-cal', '.block_compass button[aria-label="Reload courses"]'];
const DAY = (label) => `.compass-cal-days button[aria-label*="${label}"]`;
// The open strip's data is there when its days exist; the closed one's when its counts have replaced the skeleton.
const OPEN_READY = `document.querySelector('.compass-cal-days .compass-cal-day') &&
    !document.querySelector('section.compass-cal[aria-busy="true"]')`;
const LINE_READY = `document.querySelector('.compass-cal-periods:not([aria-busy]) .compass-cal-period') &&
    !document.querySelector('section.compass-cal[aria-busy="true"]')`;

/**
 * Open a page as a user and wait for the block: cards first, then the strip (ADR-014 decision 2).
 *
 * @param {object} browser From launch().
 * @param {string} user A key of the sessions file.
 * @param {string} path Site-relative URL.
 * @param {object} options width, height, mobile, strip ('open', 'closed' or false: the state the strip
 *     is put in, and waited for), dark.
 * @returns {Promise<object>} The page.
 */
const open = async(browser, user, path, options = {}) => {
    const {width = DESKTOP, height = 1000, mobile = false, strip = 'open', dark = false} = options;
    const page = await browser.newPage();
    await page.viewport(width, height, mobile);
    await page.cookie(BASE, SESSIONS[user]);
    await page.goto(BASE + path);
    if (dark) {
        await page.eval(`document.documentElement.setAttribute('data-bs-theme', 'dark')`);
    }
    if (path.startsWith('/admin/')) {
        return page;
    }
    await page.until(`document.querySelector('.block_compass .compass-card, .compass-page .compass-card')`);
    if (strip) {
        await setStrip(page, strip === 'open');
    }
    await settle(page);
    return page;
};

/**
 * Put the strip in the open or the closed state by its heading's toggle, then wait for that state's data.
 * The choice is remembered per user, so the press is made only when the user is in the other state.
 *
 * @param {object} page The page.
 * @param {boolean} wantOpen Whether the row of days (true) or the line of counts (false) is wanted.
 */
const setStrip = async(page, wantOpen) => {
    await page.until(`document.querySelector('.compass-cal-toggle')`);
    const isOpen = await page.eval(`document.querySelector('.compass-cal-toggle').getAttribute('aria-expanded') === 'true'`);
    if (isOpen !== wantOpen) {
        await page.click('.compass-cal-toggle');
    }
    await page.until(wantOpen ? OPEN_READY : LINE_READY, 30000);
    await sleep(400);
    await page.until(wantOpen ? OPEN_READY : LINE_READY, 30000);
};

/**
 * The strip's clip without Up next: Up next sits inside the strip's section, under its legend, and has a
 * picture of its own (soon), so a picture of the row or the line stops above it when it shows.
 *
 * @param {object} page The page.
 * @returns {Promise<object>} The clip.
 */
const stripAlone = async(page) => {
    const clip = await page.box(STRIP, 12);
    const soon = await page.eval(`(() => {
        const wrap = document.querySelector('.block_compass .compass-soon-wrap');
        const rect = wrap && wrap.getBoundingClientRect();
        return rect && rect.height > 0 ? rect.top + scrollY : null;
    })()`);
    return soon === null || soon <= clip.y ? clip : {...clip, height: soon - clip.y};
};

/**
 * Take the pointer off the page and wait until no icon tooltip is drawn and no CSS transition runs: a
 * tooltip raised by a control that appeared under the resting pointer, or the hover ground of the control
 * just pressed fading out, would otherwise be in the picture.
 *
 * @param {object} page The page.
 */
const rest = async(page) => {
    await page.mouseAway();
    await page.until(`[...document.querySelectorAll('.block_compass .compass-tip')]
        .every((tip) => getComputedStyle(tip).opacity === '0') &&
        !document.getAnimations().some((animation) => animation instanceof CSSTransition)`, 5000);
};

/**
 * Press and release a key on the focused element.
 *
 * @param {object} page The page.
 * @param {string} key The key's name.
 * @param {number} code Its Windows virtual key code.
 */
const press = async(page, key, code) => {
    await page.send('Input.dispatchKeyEvent', {type: 'keyDown', key, code: key, windowsVirtualKeyCode: code});
    await page.send('Input.dispatchKeyEvent', {type: 'keyUp', key, code: key, windowsVirtualKeyCode: code});
};

/**
 * Let the rows' details, lazy images and transitions finish.
 *
 * @param {object} page The page.
 */
const settle = async(page) => {
    await page.until(`[...document.querySelectorAll('.compass-explore .compass-skeleton')]
        .every((e) => e.getBoundingClientRect().top >= innerHeight)`, 20000);
    await page.until(`[...document.querySelectorAll('img')]
        .filter((i) => i.getBoundingClientRect().top < innerHeight).every((i) => i.complete)`, 15000);
    await sleep(1800);
};

/**
 * Open a day's card by a click, so that it is pinned, and wait for its items.
 *
 * @param {object} page The page.
 * @param {string} label Part of the day button's accessible name.
 */
const pinDay = async(page, label) => {
    await page.click(DAY(label));
    await page.until(`document.querySelector('.compass-cal-card') &&
        !document.querySelector('.compass-cal-card [aria-busy="true"], .compass-cal-card .compass-cal-sk')`);
    await sleep(900);
};

/**
 * Switch the strip to the Teaching view with its icon-only switch, unless it is already drawn.
 *
 * @param {object} page The page.
 */
const teachingView = async(page) => {
    // Icon-only (an aria-label) in a block wide enough for the switch's text, text otherwise.
    const teaching = `[...document.querySelectorAll('.compass-cal-segbtn')]
        .find((b) => (b.getAttribute('aria-label') || b.textContent).trim() === 'Teaching')`;
    await page.until(`${teaching}`);
    if (!(await page.eval(`${teaching}.getAttribute('aria-pressed') === 'true'`))) {
        await page.eval(`${teaching}.setAttribute('data-capture', 'teaching')`);
        await page.click('[data-capture="teaching"]');
        await sleep(1500);
        await page.until(`!document.querySelector('section.compass-cal[aria-busy="true"]')`, 30000);
        await sleep(600);
    }
};

/**
 * The accessible-name part of the first upcoming day whose label mentions submissions to grade, in the
 * open Teaching view; tomorrow when none does.
 *
 * @param {object} page The page.
 * @returns {Promise<string>} Part of a day button's name.
 */
const gradingDay = async(page) => {
    const label = await page.eval(`(() => {
        const days = [...document.querySelectorAll('.compass-cal-days button')];
        const hit = days.find((b) => /grad|submission/i.test(b.getAttribute('aria-label')));
        return hit ? hit.getAttribute('aria-label') : '';
    })()`);
    // The day's label starts with its date ("Tomorrow, 17 October, ..." or "17 October ..."): pick "17 October".
    const match = /(\d{1,2} [A-Z][a-z]+)/.exec(label);
    return match ? match[1] : tomorrow;
};

/**
 * Open tier 3 from the ghost and wait for the filter bar and the rows' details.
 *
 * @param {object} page The page.
 * @param {boolean} touch Press the ghost with a tap instead of a click.
 * @returns {Promise<string>} The step the bar folded to (full or narrow).
 */
const openExplore = async(page, touch = false) => {
    // A press during the first tier's last layout can be lost: press again until the bar is there.
    for (let i = 0; i < 4 && !(await page.eval(`!!document.querySelector('${BAR}')`)); i++) {
        // The ghost leaves with the press, and the bar may come later than the pause on a busy machine.
        if (await page.eval(`!!document.querySelector('.compass-ghost')`)) {
            await (touch ? page.tap('.compass-ghost') : page.click('.compass-ghost'));
        }
        await sleep(1500);
    }
    await page.until(`document.querySelector('${BAR}') &&
        document.querySelector('.compass-explore-body [data-course-id]')`);
    // The panel's open state is remembered (block_compass_explore's panel): every shot starts from it closed.
    if (await page.eval(`!!document.querySelector('${FILTERS}[aria-expanded="true"]')`)) {
        await (touch ? page.tap(FILTERS) : page.click(FILTERS));
        await page.until(`document.querySelector('${FILTERS}[aria-expanded="false"]')`);
    }
    await settle(page);
    return page.eval(`document.querySelector('${BAR}').matches('.block-compass-kit-bar--narrow') ? 'narrow' : 'full'`);
};

/**
 * Type into the focused field as a keyboard would, one character at a time, so that every input
 * event reaches React.
 *
 * @param {object} page The page.
 * @param {string} text The text.
 */
const typeText = async(page, text) => {
    for (const character of text) {
        await page.send('Input.insertText', {text: character});
        await sleep(60);
    }
};

/**
 * The top of tier 3 as one clip: the section's whole width, from its heading to the lowest of the
 * given elements (the line, a layer hung under it, a few rows), padded.
 *
 * @param {object} page The page.
 * @param {string[]} selectors Elements the clip must hold below the heading.
 * @param {number} below CSS pixels kept under the lowest of them.
 * @returns {Promise<object>} The clip.
 */
const exploreTop = async(page, selectors, below = 12) => {
    const section = await page.box('.compass-explore', 12);
    const parts = await page.box(['.compass-explore-title', ...selectors], 0);
    const top = parts.y - 12;
    return {x: section.x, y: top, width: section.width, height: parts.y + parts.height + below - top};
};

/**
 * Release every filter of tier 3 through the panel's Clear filters, so the remembered line is back
 * at scope All, star off, no field and no search; the panel is closed afterwards.
 *
 * @param {object} page The page.
 */
const releaseExplore = async(page) => {
    const open = `!!document.querySelector('${FILTERS}[aria-expanded="true"]')`;
    if (!(await page.eval(open))) {
        await page.click(FILTERS);
        await sleep(800);
    }
    await page.eval(`(() => {
        document.querySelector('${PANEL} .block-compass-kit-fpanel-foot .btn-outline-secondary')?.click();
        return true;
    })()`);
    await sleep(800);
    if (await page.eval(open)) {
        await page.click(FILTERS);
        await sleep(800);
    }
};

/**
 * Mark the first element of a list whose text starts with a label, so that a real pointer can press it.
 *
 * @param {object} page The page.
 * @param {string} selector The list's elements.
 * @param {string} label The visible text's start.
 * @param {string} tag The data-capture value written.
 */
const mark = async(page, selector, label, tag) => {
    const found = await page.eval(`(() => {
        const hit = [...document.querySelectorAll(${JSON.stringify(selector)})]
            .find((e) => e.textContent.trim().startsWith(${JSON.stringify(label)}));
        if (hit) {
            hit.setAttribute('data-capture', ${JSON.stringify(tag)});
        }
        return !!hit;
    })()`);
    if (!found) {
        throw new Error(`No ${selector} labelled ${label}`);
    }
};

const save = (name, png) => {
    writeFileSync(join(OUT, name), png);
    // eslint-disable-next-line no-console
    console.log(`wrote ${name} (${png.length} bytes)`);
};

const SHOTS = {
    // The Dashboard: the strip above tier 1 and the tier 2 ghost, the block cropped.
    async dashboard(browser) {
        const page = await open(browser, 'demo.student', '/my/');
        await page.fit(DESKTOP);
        await settle(page);
        await rest(page);
        save('dashboard.png', await page.shot(await page.box('.block_compass', 12)));
    },

    // The open strip alone, nothing hovered: the scroller at home, floating arrows, the scrubber map, one mark per kind.
    async strip(browser) {
        const page = await open(browser, 'demo.student', '/my/');
        await rest(page);
        save('calendar-strip.png', await page.shot(await stripAlone(page)));
    },

    // Tomorrow's card, pinned by a click.
    async card(browser) {
        const page = await open(browser, 'demo.student', '/my/');
        await page.fit(DESKTOP);
        await pinDay(page, tomorrow);
        save('calendar-day-card.png', await page.shot(await page.box([...STRIP, '.compass-cal-card'], 12)));
    },

    // The teacher's Teaching view open, a day holding submissions to grade pinned: grading counts and class deadlines.
    async teaching(browser) {
        const page = await open(browser, 'demo.teacher', '/my/');
        await page.fit(DESKTOP);
        await teachingView(page);
        const day = await gradingDay(page);
        await pinDay(page, day);
        save('calendar-teaching.png', await page.shot(await page.box([...STRIP, '.compass-cal-card'], 12)));
    },

    // The closed line for the student: Late, Today, Tomorrow, This week and Later.
    async line(browser) {
        const page = await open(browser, 'demo.student', '/my/', {strip: 'closed'});
        await rest(page);
        save('calendar-line.png', await page.shot(await stripAlone(page)));
    },

    // Open for enrolment (ADR-017) under the closed line, for demo.student. The line is drawn full only on a calm
    // day (nothing late, due today or tomorrow, no Up next); the seeded week is busy, so the shot is usually the
    // compact sentence, and it says which one it got. A calm picture needs the strip's tomorrow and today empty.
    async news(browser) {
        const page = await open(browser, 'demo.student', '/my/', {strip: 'closed'});
        await page.until(`document.querySelector('.block_compass .compass-news-wrap-open')`, 30000);
        await sleep(800);
        const compact = await page.eval(`!!document.querySelector('.block_compass .compass-news-compact')`);
        if (compact) {
            // eslint-disable-next-line no-console
            console.log('NOTE open-courses.png: the compact sentence (a busy day) with its list open; the full line shows on a calm one');
            // A busy day puts the sentence under tier 1's first strip, or below it while Up next shows: the picture is
            // the sentence and the list its "See" opens, not the strip above it. The whole page in the viewport, so
            // the list hung under the sentence is not cut by the viewport's bottom.
            await page.fit(DESKTOP);
            await settle(page);
            await page.click('.block_compass .compass-news-compact .compass-news-see');
            await page.until(`document.querySelector('.block_compass .compass-news-pop')`, 10000);
            await sleep(400);
            await rest(page);
            save('open-courses.png', await page.shot(await page.box(['.compass-news-wrap-open', '.compass-news-pop'], 12)));
            return;
        }
        await rest(page);
        save('open-courses.png', await page.shot(await page.box([...STRIP, '.compass-news-wrap-open'], 12)));
    },

    // Up next under the closed line: the assignments about to close and the event on now, the strip and the section boxed.
    async soon(browser) {
        const page = await open(browser, 'demo.student', '/my/', {strip: 'closed'});
        await page.until(`document.querySelector('.block_compass .compass-soon .compass-soon-row')`, 30000);
        await sleep(600);
        await rest(page);
        save('calendar-soon.png', await page.shot(await page.box([...STRIP, 'section.compass-soon'], 12)));
    },

    // The closed line for the teacher: the To grade cell first when block_feedback_tracker is installed, then the periods.
    async lineteaching(browser) {
        const page = await open(browser, 'demo.teacher', '/my/', {strip: 'closed'});
        await teachingView(page);
        await page.until(LINE_READY, 30000);
        await sleep(600);
        if (!(await page.eval(`!!document.querySelector('.compass-cal-queue')`))) {
            // Without block_feedback_tracker (m503) the line has no To grade cell: the picture shows the line as it is.
            // eslint-disable-next-line no-console
            console.log('NOTE calendar-line-teaching.png: no To grade cell (block_feedback_tracker is not installed)');
        }
        await rest(page);
        save('calendar-line-teaching.png', await page.shot(await stripAlone(page)));
    },

    // Pointing at a first-tier card: the days that do not hold its course dim, their numbers stay legible.
    async dim(browser) {
        const page = await open(browser, 'demo.student', '/my/');
        await page.fit(DESKTOP);
        await page.hover('.block_compass .compass-card');
        await sleep(900);
        save('calendar-dim.png', await page.shot(await page.box([...STRIP, '.block_compass .compass-card'], 12)));
    },

    // The ring style (calendar_style = ring on the site), for calendar-styles.png.
    async ring(browser) {
        const page = await open(browser, 'demo.student', '/my/');
        await rest(page);
        save('styles-ring.png', await page.shot(await stripAlone(page)));
    },

    // The pulse style (calendar_style = pulse on the site): the strip on its own, which is also
    // calendar-styles.png's right half, and a second picture with tomorrow pinned.
    async pulse(browser) {
        const page = await open(browser, 'demo.student', '/my/');
        await rest(page);
        const png = await page.shot(await stripAlone(page));
        save('calendar-pulse.png', png);
        save('styles-pulse.png', png);
        await page.fit(DESKTOP);
        await pinDay(page, tomorrow);
        save('calendar-pulse-card.png', await page.shot(await page.box([...STRIP, '.compass-cal-card'], 12)));
    },

    // Dark mode through Bootstrap's colour-mode attribute, tomorrow pinned.
    async dark(browser) {
        const page = await open(browser, 'demo.student', '/my/', {dark: true});
        await page.fit(DESKTOP);
        await pinDay(page, tomorrow);
        save('calendar-dark.png', await page.shot(await page.box([...STRIP, '.compass-cal-card'], 12)));
    },

    // Tier 3 on the block's own page, the bar full: at rest, nothing pressed; the category index beside the
    // groups, the open group's link tinted, Archived last (the seeder archives a course for demo.student).
    async explore(browser) {
        const page = await open(browser, 'demo.student', '/blocks/compass/index.php', {strip: false});
        await page.fit(DESKTOP);
        await openExplore(page);
        await page.fit(DESKTOP);
        await settle(page);
        await rest(page);
        save('explore.png', await page.shot(await page.box('.compass-explore', 12)));
    },

    // The Dashboard's column, the bar full: a field value chosen in the panel and a search left in force,
    // the field closed by Escape, so the row under the bar holds two chips and Clear all.
    async filtered(browser) {
        const page = await open(browser, 'demo.student', '/my/', {strip: false});
        await page.fit(DESKTOP);
        await openExplore(page);
        await page.click(FILTERS);
        await page.until(`document.querySelector('${PANEL} .block-compass-kit-fpanel-opt')`);
        await sleep(600);
        await mark(page, `${PANEL} .block-compass-kit-fpanel-opt`, 'Hybrid', 'value');
        await page.click('[data-capture="value"]');
        await sleep(600);
        await page.click(`${PANEL} .block-compass-kit-fpanel-foot .btn-primary`);
        await sleep(600);
        await page.click(`${SEARCHBOX} button`);
        await page.until(`document.activeElement && document.activeElement.matches('.block-compass-kit-search-input')`);
        await typeText(page, FILTERED);
        await sleep(600);
        // Escape closes the field whatever it holds, and the text left in force becomes a chip.
        await press(page, 'Escape', 27);
        await page.until(`!document.querySelector('.block-compass-kit-search-input') &&
            document.querySelector('${KIT}-clearall')`);
        // The keyboard's focus lands on the search button: no focus ring in the picture.
        await page.eval(`document.activeElement && document.activeElement.blur()`);
        await page.fit(DESKTOP);
        await settle(page);
        await rest(page);
        save('explore-filtered.png', await page.shot(await page.box('.compass-explore', 12)));
        await releaseExplore(page);
    },

    // The search opened in place at the bar's end, its listbox under it: filters, then courses.
    async search(browser) {
        const page = await open(browser, 'demo.student', '/my/', {strip: false});
        await page.fit(DESKTOP);
        await openExplore(page);
        await page.click(`${SEARCHBOX} button`);
        await page.until(`document.activeElement && document.activeElement.matches('.block-compass-kit-search-input')`);
        // Off the field's end before the eraser appears there, under the pointer, with its tooltip.
        await rest(page);
        await typeText(page, SEARCH);
        await page.until(`document.querySelector('${KIT}-suggest [role="option"]')`);
        await settle(page);
        await rest(page);
        save('explore-search.png', await page.shot(await exploreTop(page, [BAR, `${KIT}-suggest`], 24)));
        await releaseExplore(page);
    },

    // The Filters panel on the block's page, the bar full: each field's label above its values with their
    // counts, one value chosen (Hybrid) so the chosen state shows, Clear filters and Show N at the foot.
    async filters(browser) {
        const page = await open(browser, 'demo.student', '/blocks/compass/index.php', {strip: false});
        await page.fit(DESKTOP);
        await openExplore(page);
        await page.click(FILTERS);
        await page.until(`document.querySelector('${PANEL} .block-compass-kit-fpanel-opt')`);
        await mark(page, `${PANEL} .block-compass-kit-fpanel-opt`, 'Hybrid', 'value');
        await page.click('[data-capture="value"]');
        await page.until(`document.querySelector('[data-capture="value"][aria-checked="true"]')`);
        await sleep(900);
        await rest(page);
        save('explore-filters.png', await page.shot(await exploreTop(page, [BAR, PANEL], 24)));
        await releaseExplore(page);
    },

    // The Organise menu on the block's page, the bar full: Group by (Category, No grouping) and Sort by
    // (Name, Most recent), the chosen one of each ticked.
    async organise(browser) {
        const page = await open(browser, 'demo.student', '/blocks/compass/index.php', {strip: false});
        await page.fit(DESKTOP);
        await openExplore(page);
        await page.click(ORGANISE);
        await page.until(`document.querySelector('${ORGANISE}[aria-expanded="true"]') &&
            document.querySelector('${KIT}-menu:not([hidden]) [role="menuitemradio"]')`);
        await sleep(700);
        await rest(page);
        save('explore-organise.png', await page.shot(await exploreTop(page, [BAR, `${KIT}-menu:not([hidden])`], 48)));
        await press(page, 'Escape', 27);
    },

    // The preview on the block's page: the mouse on the New cell rings the rows it would keep and dims the others.
    async preview(browser) {
        const page = await open(browser, 'demo.student', '/blocks/compass/index.php', {strip: false});
        await page.fit(DESKTOP);
        await openExplore(page);
        await mark(page, `${KIT}-seg-cell`, 'New', 'scope');
        await page.hover('[data-capture="scope"]');
        await page.until(`document.querySelector('.compass-preview-lit')`);
        await sleep(700);
        // Down to the first group, the one open, whose rows or cards the preview rings or dims.
        save('explore-preview.png', await page.shot(await exploreTop(page, [BAR, '.compass-group'], 12)));
    },

    // A phone: tier 3 from the ghost, Filters pressed, the panel as a bottom sheet over the list.
    async phone(browser) {
        const page = await open(browser, 'demo.student', '/my/', {width: 390, height: 844, mobile: true, strip: false});
        await openExplore(page, true);
        const top = await page.eval(`document.querySelector('.compass-explore').getBoundingClientRect().top + scrollY`);
        await page.eval(`scrollTo(0, ${Math.max(0, top - 70)})`);
        await sleep(500);
        await page.tap(FILTERS);
        await page.until(`document.querySelector('${SHEET}')`);
        await sleep(1200);
        save('explore-phone.png', await page.screen());
        await page.tap(FILTERS);
        await sleep(600);
    },

    // The Dashboard at a narrow width: the bar folds to its narrow step, the controls first and the scope on a
    // line of its own after them.
    async narrow(browser) {
        const page = await open(browser, 'demo.student', '/my/', {width: NARROW, strip: false});
        await page.fit(NARROW);
        const step = await openExplore(page);
        if (step !== 'narrow') {
            throw new Error(`The bar is at its ${step} step at ${NARROW} px, not narrow`);
        }
        await page.fit(NARROW);
        await settle(page);
        await rest(page);
        save('explore-narrow.png', await page.shot(await page.box('.compass-explore', 12)));
    },

    // The block's own page (enable_page).
    async page(browser) {
        const page = await open(browser, 'demo.student', '/blocks/compass/index.php');
        await page.fit(DESKTOP);
        await settle(page);
        await rest(page);
        save('page.png', await page.shot(await page.box(['#page-header', '#region-main'], 12)));
    },

    // A phone: three past days, a tap opens tomorrow as a bottom sheet; the screen as the phone shows it.
    async mobile(browser) {
        const page = await open(browser, 'demo.student', '/my/', {width: 390, height: 844, mobile: true});
        // Three past days at home, a half-day peek of the next one at the row's edge.
        const top = await page.eval(`document.querySelector('section.compass-cal').getBoundingClientRect().top + scrollY`);
        await page.eval(`scrollTo(0, ${Math.max(0, top - 70)})`);
        await sleep(500);
        await page.tap(DAY(tomorrow));
        await page.until(`document.querySelector('.compass-cal-card') &&
            !document.querySelector('.compass-cal-card [aria-busy="true"], .compass-cal-card .compass-cal-sk')`);
        await sleep(1200);
        save('mobile.png', await page.screen());
    },

    // The calendar section of the block's settings, as the admin.
    async settings(browser) {
        const page = await open(browser, 'admin', '/admin/settings.php?section=blocksettingcompass', {strip: false});
        await page.fit(DESKTOP);
        const heading = await page.eval(`(() => {
            const h = [...document.querySelectorAll('#region-main h3')].find((e) => e.textContent.trim() === 'Calendar strip');
            h.setAttribute('data-capture', 'calendar');
            return true;
        })()`);
        if (!heading) {
            throw new Error('No calendar heading');
        }
        // The settings page's own column, from the section heading to its last setting.
        const column = await page.box('#region-main', 0);
        // The last of the section's settings, the last one before the next heading (calendar_grading exists only
        // with block_feedback_tracker, so the section's end is found, not named).
        const last = await page.eval(`(() => {
            const heading = document.querySelector('[data-capture="calendar"]');
            const headings = [...document.querySelectorAll('#region-main h3')];
            const next = headings[headings.indexOf(heading) + 1] || null;
            const rows = [...document.querySelectorAll('#region-main .form-item[id^="admin-"]')].filter((row) =>
                (heading.compareDocumentPosition(row) & Node.DOCUMENT_POSITION_FOLLOWING) &&
                (!next || (next.compareDocumentPosition(row) & Node.DOCUMENT_POSITION_PRECEDING)));
            return rows.length ? '#' + rows[rows.length - 1].id : '';
        })()`);
        if (!last) {
            throw new Error('No setting under the calendar heading');
        }
        const rows = await page.box(['[data-capture="calendar"]', last], 16);
        save('settings.png', await page.shot({x: column.x, y: rows.y, width: column.width, height: rows.height}));
    },
};

const DEFAULT = ['dashboard', 'strip', 'card', 'teaching', 'line', 'soon', 'news', 'lineteaching', 'dim', 'dark', 'explore', 'filtered', 'search',
    'filters', 'organise', 'preview', 'phone', 'narrow', 'page', 'mobile', 'settings'];
const names = process.argv.slice(2).length ? process.argv.slice(2) : DEFAULT;
const browser = await launch();
try {
    for (const name of names) {
        if (!SHOTS[name]) {
            throw new Error(`Unknown shot ${name}`);
        }
        await SHOTS[name](browser);
    }
} finally {
    await browser.close();
}
