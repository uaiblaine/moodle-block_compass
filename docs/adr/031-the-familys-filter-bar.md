# ADR-031: "All courses" draws the family's filter bar, a generated copy, in place of the block's own

**Status:** Accepted (2026-12-27). Written with the implementation, version `2026100563`.
**Date:** 2026-12-27
**Phase:** step 3 of the shared filter bar (`moodle-dev/docs/designs/shared-filter-bar.md`), 5.3 only (`main` =
`MOODLE_503_STABLE`). `MOODLE_502_STABLE` keeps the block's own bar.
**Supersedes:** the drawing in ADR-015 (decisions 1, 3 and 5's markup), ADR-023, ADR-024 decisions 1 to 3 (the menus and
the panel) and ADR-025 decision 4 (the bar's tooltips). What those records decide about the criteria, the requests, the
counts and what is remembered stands.

## Context

Eight plugins of the family drew one bar by hand, and each repaired the same defects alone. The maintainer's route since
2026-12-23 is one source, `local_dimensionskit`, copied by a tool into each 5.3 plugin until it is complete enough to be
published. This block's bar was about 2,500 lines of client in nine files and 720 of CSS, held by a test that read its
source for spelling, since no test ran it.

## Decision

1. **The bar is the kit's.** `mdl kit sync` writes `js/esm/src/dimensionskit/`, `classes/local/dimensionskit/`, the
   `kit_` strings and the marked block of `styles.css`; `js/esm/src/kit.ts` is the one door; `dimensionskit_copy_test`
   fails on a hand edit. What the bar lacks is changed in the kit first.
2. **`ExploreBar.tsx` is the adapter**, the only file that knows both sides: scopes, star, course fields as single-value
   facets, Organise, View, the suggestions, and what each control would preview. `Explore.tsx` keeps the state, the
   counts, the requests and the preference, whose JSON does not change.
3. **What the kit gained for this block**, for every copy: the preview of the pointed control; a panel restored open
   without taking the focus; an Organise choice kept off with its reason; a silent count; no group for a facet with
   nothing to offer; tooltips put off by Escape; a fold where the line does not fit; and the panel kept in its column on a
   wide screen. The last one replaces `fixedTrapped`: the block's old bar read its ancestors' styles to find a block drawer
   that would clip a sheet. The kit draws the sheet under `body`, which no drawer clips, but in a 268 px column of a
   1440 px screen it was a sheet across the window. The sheet is now for a narrow screen alone.
4. **The count has one voice.** Tier 3's live region says it with the rest of what happens to the list, so the bar's own
   is not one.
5. **Clear all releases the star**, since the star in force is a chip of the row now. The scope has no chip and stays.
6. **A press on what is chosen asks nothing.** "Any" is a press on nothing new for a field that filters nothing; in paged
   mode it would have dropped and fetched every open group again (non-negotiable 5).

## What a learner sees change

| | Before | Now |
|---|---|---|
| A field's release | a second press on the chosen value | "Any", its first option |
| A field of more than eight values | every value drawn | a searched list |
| A chip | "Online" | "Delivery: Online" |
| The star in force | lit, no chip | lit in the family's favourite colour, with a chip |
| Clear all | the fields and the search | the star too |
| The count at the full step | "38" | "38 courses" |
| Organise | no chevron | a chevron, as every button that opens a menu |
| Clear filters with nothing in force | looks off | stays on, and does nothing |
| Show, in paged mode | "Show courses" | "Show results" |
| The controls at the narrow step | at the line's start | at its end |
| A search of one letter, full mode | narrows the list, offers the starting filters | narrows the list, offers what matches |
| A long scope at the narrow step | cut with an ellipsis | on two lines |

## Consequences

- The client's own sources lose about 2,300 lines and the block's own CSS about 700; the bundle grows by 1.3 KB
  compressed, with the kit's parts this block does not use (columns, downloads).
- The bar's behaviour is tested by running it, in the kit's suite and in `js/esm/tests/ExploreBar.test.tsx`.
- A defect of the bar is repaired in the kit and reaches this block by a sync.
- When the kit is published, the copy goes and a dependency comes; no other file changes.

## Evidence

Measured on 2026-12-27 on a private copy of the 5.3 demonstration site (38 courses, two fields), the same walk run on
both versions in a browser: the block's page at 1440, 820 and 390 px, light and dark, English and Portuguese; the block in
the Dashboard's drawer; and paged mode (`inventory_max` 10).

- The rows listed, what the live region says and where the keyboard goes are the same at every step: opening the panel,
  choosing a value, Escape, the star, both menus, `/`, a typed text, a suggestion reached with the arrows.
- The bar is 40 px tall at the full step and 88 px at the narrow one, 8 px under the title and 12 px over the list, as
  before.
- A preference written by the old bar is read and not rewritten; a stored grouping of `none` survives paged mode.
- Paged mode: choosing a value costs one `get_inventory_rows` for the open group; choosing it again, or "Any" while
  nothing is chosen, costs none.
- A dashboard with block_dimensions too (two copies of the kit): opening one bar's panel closes the other's, and `/`
  opens one search.
- `bundle.js`: 211,954 bytes (66.6 KB compressed) before, about 218,300 (68.0 KB) after. The bar's words and icons are
  2.9 KB of the shell's 19.6 KB of props.

Rejected: keeping the old bar's popover test (`fixedTrapped`) in the kit, since it knows one clipping property of one
theme's drawer where the screen's width answers the question.
