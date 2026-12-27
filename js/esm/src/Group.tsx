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
 * One category group of tier 3: a disclosure holding its rows.
 *
 * The chevron in the summary is core's own pair, the two a course section header draws,
 * shown and hidden by core's icons-collapse-expand rule with less padding around the glyph.
 * The disclosure stays a native details/summary: core's button and its aria-expanded exist
 * for a div that cannot disclose on its own.
 *
 * @module     block_compass/Group
 * @copyright  2026 Anderson Blaine
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

import {memo, useCallback, useEffect, useRef} from 'react';
import type {ReactNode} from 'react';
import RetryNotice from './RetryNotice';
import RowList from './RowList';
import {failureText, fillCount} from './str';
import type {RowDetails} from './rowdetails';
import type {BlockConfig, Failure, InventoryRow, RowKind} from './types';
import {markup} from './markup';

type GroupProps = {
    id: number,
    name: string,
    count: number,
    rows: InventoryRow[],
    open: boolean,
    loading: boolean,
    failed: Failure | null,
    hasmore: boolean,
    config: BlockConfig,
    now: number,
    lang: string,
    view: string,
    columns: number,
    details: RowDetails,
    onToggle: (id: number, open: boolean) => void,
    onShowMore: (id: number) => void,
    onRetry: (id: number) => void,
    focusfrom: number | null,
    anchor: string,
    toolbar?: ReactNode,
    kinds: RowKind[],
    markhidden: boolean,
    archived: boolean,
    onArchive: (courseid: number, name: string, archived: boolean) => void,
    onToggleFavourite: (courseid: number, favourite: boolean, fullname: string) => Promise<void>,
    busy: boolean,
    scope: string,
};

/**
 * The group.
 *
 * @param {object} props The group's identity and rows, its open and paging state, the
 *     block config, the view, the column count, the details store, the kinds a row's kd
 *     indexes, whether a hidden row says so here, the archive and star actions, the callbacks and
 *     the scope the line is on; see GroupProps.
 * @returns {object} The rendered disclosure.
 */
const Group = ({
    id, name, count, rows, open, loading, failed, hasmore, config, now, lang, view, columns, details,
    onToggle, onShowMore, onRetry, focusfrom, anchor, toolbar, kinds, markhidden, archived, onArchive, onToggleFavourite,
    busy, scope,
}: GroupProps) => {
    const {labels, icons} = config;
    const more = useRef<HTMLButtonElement>(null);
    const list = useRef<HTMLDivElement>(null);

    /**
     * A card inside a group prints no category, because the group's own header is the
     * category and sits one line above it. The flat list names each row's group instead;
     * see categoryof in Explore.tsx.
     *
     * @returns {string} Nothing: the heading above already said it.
     */
    const categoryof = useCallback((): string => '', []);

    /*
     * The button that asked for a page was blurred when it disabled, so the keyboard has to
     * be put back somewhere deliberate - otherwise it falls to the body and a keyboard user
     * loses their place in a list they just made longer.
     *
     * Two cases. While more pages remain the button is still there and still the right
     * target. When the last page arrives the button unmounts, so focus goes to the first row
     * that page added, which is why the caller sends the index it starts at rather than a
     * bare flag.
     */
    useEffect(() => {
        if (focusfrom === null || loading) {
            return;
        }
        if (hasmore) {
            more.current?.focus();

            return;
        }
        // Both views name their link the same, so the target is found whichever is showing.
        const links = list.current?.querySelectorAll<HTMLAnchorElement>('.compass-row-link');
        links?.[focusfrom]?.focus();
    }, [focusfrom, loading, hasmore]);

    return (
        <details
            className="compass-group"
            id={anchor}
            open={open}
            onToggle={(event) => onToggle(id, event.currentTarget.open)}
        >
            <summary className="compass-group-summary d-flex justify-content-between align-items-center">
                <span className="compass-group-name fw-bold">
                    {/* Core's own show/hide rule reads the collapsed class on this span, the way it reads
                        it on a course section's toggle (theme/boost/scss/moodle/icons.scss). */}
                    <span
                        className={open
                            ? 'compass-group-chevron icons-collapse-expand'
                            : 'compass-group-chevron icons-collapse-expand collapsed'}
                        aria-hidden="true"
                    >
                        <span className="expanded-icon icon-no-margin p-1" dangerouslySetInnerHTML={markup(icons.expanded)} />
                        <span className="collapsed-icon icon-no-margin p-1">
                            <span className="dir-rtl-hide" dangerouslySetInnerHTML={markup(icons.collapsed)} />
                            <span className="dir-ltr-hide" dangerouslySetInnerHTML={markup(icons.collapsedrtl)} />
                        </span>
                    </span>
                    {name}
                </span>
                <span className="compass-group-count small text-muted">
                    {fillCount(labels, 'coursesingroup', count)}
                </span>
            </summary>
            {/* Inside the body rather than the summary: a button in a summary toggles the
                disclosure as well, and a control that opens and acts at once is two surprises. */}
            {toolbar}
            {/* A page that failed shows the way back inside the group it belongs to; pressing it
                asks for the group again from its first page. */}
            {failed && (
                <div className="compass-group-retry">
                    <RetryNotice
                        message={failureText(labels, failed)}
                        retrying={loading}
                        config={config}
                        onRetry={() => onRetry(id)}
                    />
                </div>
            )}
            {/* A closed group keeps its rows: the browser's find in page opens a closed details that holds the text
                (its toggle event reaches onToggle), and a search, which opens every group it matches, would
                otherwise mount those rows on its first term. Memoised, a closed group's rows render only when they
                change. */}
            <div className="compass-rows-shell" ref={list} aria-busy={loading || undefined}>
                <RowList
                    rows={rows}
                    view={view}
                    columns={columns}
                    categoryof={categoryof}
                    config={config}
                    now={now}
                    lang={lang}
                    details={details}
                    kinds={kinds}
                    markhidden={markhidden}
                    archived={archived}
                    onArchive={onArchive}
                    onToggleFavourite={onToggleFavourite}
                    busy={busy}
                    scope={scope}
                />
            </div>
            {/* Not beside the notice: a failed page keeps its cursor, and "Show more" would resume
                from it with no acknowledgement that anything failed, while Try again asks for the
                group again from the start. One way back while the group is failed. */}
            {(hasmore || loading) && !failed && (
                <button
                    type="button"
                    ref={more}
                    className="btn btn-link btn-sm compass-showmore"
                    disabled={loading}
                    onClick={() => onShowMore(id)}
                >
                    {loading ? labels.loadingrows : labels.showmore}
                </button>
            )}
        </details>
    );
};

// Memoised: a keystroke renders tier 3 again, and a group whose rows, state and handlers are the same
// objects as before renders nothing; Explore keeps them so (the stable props of explore_render_rules_test).
export default memo(Group);
