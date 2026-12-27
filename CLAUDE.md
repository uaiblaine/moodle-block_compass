# Claude instructions for `block_compass`

This file is auto-loaded whenever Claude works in this repository. **Fleet-wide standards live
in `~/dev/CLAUDE.md`** and are not repeated here. This file keeps what is true only for this
plugin, where being **Moodle 5.3-only on this branch** (`main` = `MOODLE_503_STABLE`, BETA; `MOODLE_502_STABLE` is the 5.2 branch) changes the fleet default, and the plan's rules, each
with its one-line reason; the measurements behind them are in `docs/CLAUDE-long-form.md` (the
previous version of this file, kept whole, not auto-loaded) and in the ADRs. **Read `PLAN.md`
before any edit**; an accepted ADR supersedes the plan's wording.

Plugin context: a Moodle **block** ("Compass") that replaces the time-based "My courses" with a
relevance-based listing in three tiers: attention (full cards, first paint), frontier (a ghost
card with a count) and exploration (a light inventory grouped by category, filtered in the DOM).
Sized for a million users, so **every endpoint has a query budget enforced by a test**.
**Moodle 5.3 only on this branch** (`$plugin->supported = [503, 503]`, version `20261005XX`; the 5.2 branch is `MOODLE_502_STABLE`, `20260420XX`); **one hard dependency,
`local_unlistedcourses`** (ADR-013), which decides what every enrolment row means through
`classes/local/relationship.php` and nowhere else. No own tables: MUC entries, four user
preferences (`block_compass_view`, `block_compass_explore`, `block_compass_calendar`: one JSON of
`view`, `filter`, `relevance` and `open`, and `block_compass_tier1`: tier 1's settled shape per surface,
ADR-018; each JSON validated member by member on read), three `prewarm_*` config rows and `capgeneration`
(the capability generation the strip and news entries are checked against).
Favourites are core's course star; archiving writes the Course overview block's
`block_myoverview_hidden_course_*` preferences. CI: one MAH job (`MOODLE_503_STABLE`, full
matrix, `plugin-dependencies: local_unlistedcourses,MOODLE_503_STABLE`). Development on m503, m503b for
parallel runs (checkout `moodle-block_compass-503`); mounted at `blocks/compass`.

**5.3 specifics.** The modulepreload hints are `hook_callbacks::MODULES` minus core's own preload
allowlist (`import_map::get_preload_specifiers()`), each resolved through the themable import map
(`@moodle/lms/theme-<theme>/...`), never `loader . specifier`. `js/esm/build` must be exactly what
`mdl grunt m503 blocks/compass` writes (`X.js`, `X.dev.js`, `X.dev.js.map` per source, no production
`.js.map`, plus the bundle); `js/esm/src/swizzle.json` declares every component `prohibited` because the
page mounts the bundle. The release package leaves every `X.dev.js` and `.js.map` out (`.gitattributes`, ADR-011
amendment 8; `bundle_test` reads the rules); a second bundle for tier 3 was built, measured and not kept. `coursemeta` carries `deletioninprogress`: the `before_course_deleted` hook drops
the entry (now and at shutdown; never a write that claims the deletion) and every reader excludes a course being deleted, for everyone. The surface token is
`--bs-card-bg` falling back to the family's `--dimensions-surface`, then `--bs-body-bg` (5.3 Boost's page is grey).

## Agent orchestration budget (fleet rule, repeated here on purpose)

Section 6 of `~/dev/CLAUDE.md` (`moodle-dev/CLAUDE.fleet.md`) is the authority and says why.
This short copy reaches sessions that do not load that file: cloud sessions and checkouts
outside `~/dev`. Every subagent gets the model and effort of its role from its agent
definition, and none runs on the session model.

| Role | model | effort | agent |
|---|---|---|---|
| Mechanical sweeps, greps, renames, counts, log reading | `haiku` | `medium` | `fleet-sweeper` |
| Checklists against evidence (handoff counts, spec lines against a sweep log, lang lockstep) | `haiku` | `high` | `fleet-checker` |
| Readers, measurers, graders | `sonnet` | `medium` | `fleet-reader` |
| Refuters and verifiers of a blocking finding | `sonnet` | `high` | `fleet-verifier` |
| Well-scoped implementation (established cause, settled design, written recipe) | `sonnet` | `medium` | `fleet-fixer` |
| Non-trivial implementation (open design, several files, long tasks) | `opus` | `medium`, `high` for tier 3 | `fleet-implementer` |
| Consolidators, critics, estimators, ADR and documentation drafters | `opus` | `medium` | `fleet-synthesist` |

- Launch the `Agent` tool with `subagent_type: "fleet-*"`; the definition carries the role's
  model and effort (`mdl claude-setup` installs them). Where they are not installed, pass
  `model` and `effort`. Aliases only; never `fable`; raise an implementer to `high` for a tier-3
  change (SQL, upgrade steps, privacy, web services, authentication, capabilities, file serving),
  to `xhigh` only for a long-horizon task whose prompt says why; never `xhigh`/`max` on Sonnet or
  Haiku.
- No long command inside a subagent: `mdl ci --matrix`, `mdl mutate` and Behat run from the
  main session in a background Bash command; a subagent runs the fast gate its prompt names and
  reports the command with its counts.
- Workflows only on the user's opt-in, every `agent()` with `agentType: 'fleet-*'`, under 10
  agents. Advisor off by default.
- Check once, in proportion: the tests of what you changed once, the tier's gate once on the
  final head, no benchmark or re-run of a passing test unless asked. Checks a rule requires
  (refusal tests, mutation sweep) stay, and a tier-3 change or a bug that is hard to reproduce
  gets as much checking as it needs.
- Do what was asked; list other work worth doing at the end and leave it alone. The same defect
  at a sibling is part of the fix.
- Think independently: another agent's finding or objection is a claim to check against the
  source, not an order, and only the owner authorises a commit, a push or a merge.

## Commands

```sh
mdl ci moodle-block_compass --matrix --behat   # the pre-merge gate
mdl ci moodle-block_compass --only phpcs,phpdoc,mustache
mdl ci moodle-block_compass --coverage         # block_compass.php is measured via tests/coverage.php
mdl ci moodle-block_compass --strict           # keep phpmd at zero findings
mdl phpunit m502 block_compass                 # re-init first if any mounted version.php moved
mdl behat m502 @block_compass
mdl grunt m502 blocks/compass                  # js/esm/build, bundle.js and its manifest; commit with src + version bump
mdl purge m502                                 # a rebuilt ESM module is invisible until the JS revision moves
mdl mutate moodle-block_compass mutations/gates.conf --fast   # both --db families; before the commit that adds gates
psql -h localhost -p 5502 -U moodle moodle     # EXPLAIN ANALYZE for classes/local/
```

## Non-negotiables (PLAN.md §3)

Breaking one is a design change: stop and raise it with the maintainer.

1. **No own tables** (`db/install.xml` never exists): core star, MUC, user preferences.
2. **The server ships a shell; the browser renders** (React since ADR-006). No `$DB`, cache or
   course data in `block_compass.php` or `classes/output/`.
3. **Pay only for what is visible**: image and progress fetched for on-screen cards, batches
   of at most 24 ids.
4. **Tier 1 never depends on the full inventory** and stays correct with the inventory cold.
5. **A filter the browser can answer costs no request**: count the requests.
6. **Core first**; own SQL only in `classes/local/`, every statement with a comment naming its
   index and a `LIMIT` or an aggregate.
7. **WCAG 2.1 AA** on Boost: theme tokens, reduced motion, live regions, keyboard-reachable
   ghost card.
8. **Scale is a requirement**: every endpoint has a query budget and a PHPUnit test that fails
   when it is exceeded.

## Scale rules (PLAN.md §6; ADR-001 to ADR-004)

- **Tier 1** is four bounded indexed queries, one count and the situations read: at most 7
  reads (6 with favourites off), `LIMIT attention_max`, progress from the `details` cache
  with `pending` for the rest. Exclusivity Continue › New; the favourites strip lists every
  favourite (ADR-009). The pending notice and the Starts-soon strip come from
  `attention::situations()`, bounded by `SITUATIONS_LIMIT` (500), read later starts first, and
  classified by `local_unlistedcourses` in PHP; its rows carry `course_meta::select_sql()`, so the
  strip costs no read, and its courses stay out of `counts.total` and the ghost (ADR-013, 2026-10-08).
- **Two-layer cache** (ADR-001): `coursemeta` and `categorymeta` (shared, per-key deletes from
  events, no TTL), `inventory` (per user, enrolment rows as integers, no course data, stamp
  validation, 24 h TTL, deleted with the account), `details` (per user+course, 1 h TTL),
  `coursefields` and `filterfields` (ADR-009), `calendarstrip` (per user, the strip and its sets
  for the sign-in, first day and timezone, 30 min TTL; ADR-014), `catalogue` (shared, one key, the
  courses open for enrolment in the band, no TTL: per-key deletes from the eleven course, enrol
  instance and discoverability events, and its own `until`; ADR-017) and `news` (per user, the
  open-courses groups, 30 min TTL, keyed to the sign-in, the band, the language, `news_depth` and
  the catalogue's digest, deleted with the account). **Never invalidate `inventory`, `details`,
  `calendarstrip` or `news` from course or calendar events.** One user's role, enrolment
  (updated, deleted), group and cohort membership events drop that user's `calendarstrip` and `news` by key
  (`observer::access_changed()`) and the mark of the build that made it (`user_generation`: written by `begin()` before a build
  reads anything, checked by both wrappers' `get()`, an absent mark matching nothing; an entry a running request stores
  after the drop is a miss, ADR-001): a reopened day and the line's candidates were decided under them. Every day,
reopened or new, asks the enrolment stamp and the groups first (`strip::revalidated()`, ADR-014 amendment 19): a
disabled enrolment method names no user. What names no
user refuses the entries in `is_fresh()` instead (audit 2026-12-06; a deadline that passes while an entry is
served rebuilds nothing: `strip::payload()` and `day::shown()` make it late, or drop it where it closed): a role definition or override moves
`capability_generation` (capability_assigned, capability_unassigned, role_deleted), and a strip entry carries
`until`, the next start or end of one of the user's enrolments; a learning day and a stored day drop the items
of a course not strictly visible now (`strip::visible_courses()`), and every category event asks
`category_meta::lists_courses()`, news's rule too. A `calendarstrip` entry is whole
  or counted only (`past` false: no past, no days off, grading deferred without the ledger);
  `strip::complete()` adds the rest when the strip opens, the past to the entry's build instant.
  Names are formatted at response time with the filters of every shown context preloaded in one
  query (`filters.php`), in an explicit context, never `$PAGE`'s (a service leaves it on the user
  context). **The one stated exception is `news`** (ADR-017, accepted 2026-10-29): its entry keeps
  the category and course names already formatted, so a hit costs the floor; the entry is keyed to
  the language and lives 30 minutes. Redis recommended for all nine.
- **Stamp validation** (ADR-002): one statement of nine `userid`-indexed aggregates decides
  whether a cached inventory is valid; on a miss the stamp comes from the fill's own rows.
- **Pre-warming** (ADR-003): the task is always scheduled and gated by `enable_prewarm` (never
  set means off); keyset selection in batches of 200; cursor persisted after every batch;
  `fill()` not `get()`; never `details`; budget checked between users; permanent failures
  `mtrace()` and return. Warms nothing on a multi-node site without Redis.
- **Degraded mode** (ADR-004): `mode: 'paged'` above `inventory_max` (default 250), derived
  from the entry, no new SQL; `get_inventory_rows` (one page of one group, chip and sort as
  parameters) and `search_inventory` (PHP matching with `filter.ts`'s rule, never `sql_like()`:
  it cannot be accent-insensitive on PostgreSQL).
- **Budgets** (§6.6; the block's own reads, hook listeners excluded: the tests switch `show_theme_badges` off):
  `get_attention` ≤ 7 warm / 8 cold (+2, the provider's, for a learner holding a program's row it cannot use yet; ADR-030
  amendment 1); `get_inventory` ≤ 3 / 6;
  rows, search and paged headers ≤ 3; each + the provider's own reads when a group rolls up to an ancestor
  (`explore::without_withheld()`: 1, or 4 while a category is unlisted); `get_card_details` 1 + computed courses (plus the theme's initialisation, 3 on
  PostgreSQL, +1 with Boost Union's fallback image, only for a batch that asks for and needs a generated image; ADR-020);
  `prewarm::run()` 1 per user plus a fixed 7 per sweep; all "+ 1" at the web-service layer.
  `get_strip` 2 on a hit, ≤ 61 cold or warm (62 with `block_feedback_tracker` installed: its
  calendar's one statement, ADR-014 amendment 10), 6 to complete a counted-only entry (7 with
  it); `get_strip_counts` 2 on a fresh entry (whole or counted only), 11 cold and 11 warm (the
  counts pass: no vault, no days off, grading only with the ledger; ADR-014 amendment 11); `get_day` 4 reopened (above `inventory_max` any course visit since the build
  moves the bounded entry's stamp and rebuilds it), 11 teaching (PostgreSQL),
  ≤ 66 learning (every day re-validates the entry's stamp and groups, +2) (ADR-014 amendments 5 and 19);
  `get_soon` (ADR-016) never cached, its fixture stated in its budget test: learning 46 cold / 41 warm
  for three open items, teaching 16 / 11 (19 / 12 with the ledger), about 12 reads per open event
  in the range, and a prune write adds none. `get_news` (ADR-017; 14a's fixture, 20 band courses
  over 4 categories): off 2, hidden 2, a fresh entry 2, a warm build 8, a cold build (catalogue
  purged) 10, the provider's worst case (capped and cohort-restricted self instances) 10 warm / 12
  cold, flat for 2 and 200 candidates; the hook dispatch and the URLs read nothing. Every service's
  floor is 2 reads (the per-request preference reload and `validate_context()`'s context), so a
  "zero" through a service is 2.
  `classes/local/budget.php` wraps `perf_get_reads()`; the measurement protocol (warm core,
  reset per-request state, purge the user's layers, keep the shared ones warm, measure the second
  call) is stated in each test's docblock. **No recordsets** (three reads on PostgreSQL, one on
  MariaDB).
- **What not to do**: `enrol_get_my_courses()`, the timeline service, `course_modinfo`
  outside progress and the strip's restricted rows (ADR-014 decision 6), PHP visibility loops,
  a session cache for the inventory, user-cache invalidation from course events.

## Definition of done (PLAN.md §11), every phase

`mdl ci --matrix --behat` green with axe in every scenario; budget tests for every touched
endpoint and a mutation check per guard; lang lockstep; no `$DB` outside `classes/local/`;
the phase's ADRs accepted; privacy provider, `CHANGELOG.md` and `version.php` (JS, services,
caches, events, tasks, hooks) updated; `mutations/gates.conf` extended, dry-run first.

## ADRs

`docs/adr/NNN-kebab-title.md`, indexed in `docs/adr/README.md`: Title, Status, Date, Context,
Decision, Consequences, **Evidence** (SQL, `EXPLAIN ANALYZE`, payload sizes, rejected
alternatives). **The ADR is written as `Proposed` before the phase's code and waits for the
maintainer's review**; it flips to `Accepted` in the implementation commit. A later change of
mind supersedes; rejected and deferred ideas get a record too. ADR-000 holds the maintainer's
pre-Phase-0 decisions; ADR-001 cache, 002 stamp, 003 pre-warming, 004 paged mode, 005 lazy
details, 006 React, 007 dormancy and archiving, 008 accessibility as a gate, 009 favourites and
filters, 010 the maintainer's twelve, 011 one bundle and preload hints, 012 the block's own
page, 013 enrolment state from `local_unlistedcourses`, 014 the calendar strip, 015 the filter
line in tier 3, 023 the compact filter bar, 024 the menus, the panel and the containers in the Design
System's form, 025 Organise's Group by and Sort by and the bar's icon tooltips, 026 every list row two lines of one
height (table with dates in the long form), 030 courses locked in a program, the Programs scope and a
release as the enrolment date.

## Code layout

```
block_compass.php, index.php (the block's page, ADR-012), settings.php, lib.php (preference declarations,
                           the two archive icons), version.php
classes/external/          ten READ functions in the USER context, all readonlysession, none accepting a
                           userid; writes go to core's own services from the browser
classes/local/             THE ONLY place $DB is allowed: budget, config (reads get_config() every call),
                           hidden_courses, attention, cards, filters, course_meta, category_meta, details,
                           inventory, explore, matcher, prewarm, dormancy, relationship, filter_fields,
                           course_fields, explore_preference, calendar_cache, calendar_preference,
                           tier1_preference (tier 1's settled shape per surface, ADR-018),
                           catalogue (the shared open catalogue, ADR-017) and catalogue_cache, news (the
                           viewer's open-courses groups) and news_cache, category_link (the one door to
                           the line's destinations, dispatching the hook once per response, catching
                           \Throwable), uninstall (the four preferences, which core's uninstall leaves)
classes/local/calendar/    the strip (ADR-014): strip (window, counted statement, past vault path, the grader's
                           default active group, the counts pass and its completion, periods), day, grading
                           (mirrors count_submissions_need_grading_with_groups(), the list bound on s.assignment
                           too; grading::source() is the one selection point behind grading_source),
                           tracker_grading (block_feedback_tracker's ledger where it covers the course, core's
                           count elsewhere; amendment 11), days_off (weekends from core, or
                           block_feedback_tracker's calendar in one statement)
classes/observer.php       per-key deletes on course, category, completion, account and customfield events
classes/hook_callbacks.php modulepreload hints (after the import map) and the start-page offer, each catching \Throwable
classes/hook/course_badges.php the block's own hook, dispatched by local/theme_badges: course ids in, crests out
classes/hook/category_link.php the block's own hook, dispatched by local/category_link: category ids and the band in,
                           a local URL per id out (ADR-017 decision 8)
classes/hook/category_badges.php the block's own hook, dispatched by local/theme_badges: category ids in, crests out
                           (ADR-019 decision 1)
classes/hook/course_kinds.php the block's own hook, dispatched by local/course_kinds: the classifier field's shortname
                           and each value's kind, nouns, icon and dated flag out (ADR-019 decision 4, ADR-029)
classes/task/warm_active_users.php, classes/output/ (block, page), classes/privacy/provider.php
js/esm/src/                the WHOLE client (React, TypeScript): Block, Strip, Card, Explore, FilterLine, ScopeGroup,
                           StarToggle, OrganiseMenu, FilterPanel, FilterToggle, LineMenu, ViewToggle, Tip, RowList, Row,
                           RowCard, Archive, RetryNotice, StatePill, CalendarStrip, CalendarLine, CalendarCard, UpNext,
                           OpenCourses (ADR-017's line), Tier1Skeleton (the shell's skeleton, drawn alike; ADR-018),
                           calendar, calendarpref (every member of block_compass_calendar, for every writer), tier1shape
                           (the settled shape, written on change), rowdetails, repository, amd (the only file that knows
                           RequireJS), notify,
                           filter, heading, press (what waits for a press to end), str, types; .eslintrc is load-bearing
js/esm/bundle.json, js/esm/build/ (tracked: per-file outputs, bundle.js, its map and manifest)
templates/ (block, page, preload, tier1_skeleton and calendar_skeleton: the shell's skeleton)
db/ (access, services, caches, events, tasks, hooks, uninstall; NO install.xml)
docs/adr/, docs/perf/, mutations/gates.conf, tests/ (budget test beside each external test; generator)
```

## Architecture rules

- **The block class is a shell**: `['my' => true]`, no multiples, labels exported once as one
  JSON props object through `data-react-props` (triple stash; never `quote`; never nested). Inside
  the mount point, tier 1's skeleton and the calendar's head (ADR-018): aria-hidden, no heading and no
  control, shown only under `body.jsenabled`, given way to the never-mounts sentence by a CSS step about
  10 s after the first paint; its two copies (`templates/tier1_skeleton.mustache`, `Tier1Skeleton.tsx`)
  name the same class sequence (`tier1_skeleton_rules_test`), and its grid is CSS, never the measured count.
- **Data flow**: the shell draws tier 1's skeleton in the shape it last settled to on this surface
  (`tier1_preference`, ADR-018), and React's first render draws the same markup from the props; `get_attention`
  on first paint; once tier 1 has settled (no card's progress pending, no failure), the client writes
  `block_compass_tier1` through `core_user/repository` only when the shape differs from the one the shell
  shipped, carrying the other surface's member (`tier1shape.ts`); `get_inventory` on the ghost; `get_card_details`
  in batches ≤ 24 for rows entering the viewport; paged mode adds `get_inventory_rows` per
  group/page and `search_inventory` per settled query. Writes go to core: the star through
  `core_course_set_favourite_courses`, preferences and the archive through
  `core_user/repository` to the router endpoint (batches of 50 to archive, one at a time to
  bring back; a `null` in the batch route is a 500). An archive reloads both tiers. The calendar
  strip asks only once `get_attention` settles (tier 1 paints first, ADR-014): closed,
  `get_strip_counts` and nothing else (no `get_strip`, no `get_day`); open, `get_strip`, and
  `get_day` per opened day; closing sums the payload in hand (`calendar.ts` `countsOf()`, the
  twin of `strip::periods()`). Then, open or closed, `get_soon` only when the view's gate lists
  open the gate (`calendar.ts` `gateOpens()`, the twin of `strip::gate_opens()`), else one timer
  to `gateNext()`; a minute timer only while an answer holds items, no request per tick, and a
  new ask on `visibilitychange` after 15 min hidden (ADR-016, `UpNext.tsx`). `get_news` asks
  once, after `get_attention` settles: in the same request as the strip's first read,
  `get_strip_counts` closed or `get_strip` open (core's batch, `fetchMany`, the strip's read first; a
  read the batch did not answer is asked again alone; ADR-017 amendment 1), and with the calendar off
  alone; the line is placed once the strip's answer is in (its weight depends on it); no timer, no ask
  on `visibilitychange`, and nothing while the line is hidden for this sign-in, when
  `get_strip_counts` goes alone (the `news` member of `block_compass_calendar`; ADR-017). Every write of
  `block_compass_calendar` carries its `soon` and `news` members (`calendarpref.ts` holds them all). The open/closed toggle is the `open` member of
  `block_compass_calendar`, written optimistically and put back with a notice on failure;
  `calendar_start` (default closed) decides for a viewer who never toggled, and the shell ships
  the state so the first paint has the right shape. The grading count comes from
  `block_feedback_tracker`'s ledger where that plugin covers the course (`calendar_grading`,
  offered only with the plugin; its definition of pending differs from core's), and only then
  does the closed teaching line count grading work.
- **Favourites are the core star**; `enable_favourites` only hides the UI and skips the strip's
  query. **Archived courses are the Course overview block's rows: never delete them on
  uninstall.** The plugin's own preference families are declared in `lib.php` and exported by
  the privacy provider in the same commit.
- **Caches are wrapped, never called raw**: nine definitions, nine wrappers in `classes/local/`,
  no `invalidate()`, keys without `:`. An empty result is a cached value, not a miss (identity
  check against `false`); every per-user key carries the user id explicitly; deleting an account
  drops the per-user layers (`observer::user_deleted()` reads the cached entry first); every
  cache test purges first.
- **SQL in `classes/local/`**: named placeholders used once; index comment and bound on every
  statement; visibility in SQL, tier 1 visible courses only for every viewer (ADR-028), `viewhiddencourses` per hidden
  course at its course context in tier 3 and the details (`course_meta::visible_to()`, ADR-021); `SITEID`
  excluded explicitly; `get_records_sql()` keys on the first selected column; search in PHP.
- **`SITEID` is a string** (`$SITE->id` as the database returned it, `lib/setup.php`): compare it
  with an int as `(int) SITEID`, or the strict comparison is false (it dropped every site event).
- **An event with no activity has `modulename` `''` or `'0'`** (core's own event form stores `'0'`): ask through
  `strip::NO_ACTIVITY`, or events added in Moodle's calendar vanish (ADR-014 amendment 21).
- **An assignment's cut-off date is asked through `strip::cutoff()`** (override, extension, and no table to join on a site
  without `mod_assign`), never of `{assign}` directly: the assignment's own date is not the viewer's (ADR-014 amendment 22).
- **Never create core's renderer before a cache hit is ruled out**: `get_renderer()` initialises
  the theme and core's global filters, a recordset of 3 reads on PostgreSQL; pass a closure
  (`day::get()`), as a reopened day must cost the floor and its two checks only.
- **The strip's visibility is core's `uservisible`, per activity**: `mod/<name>:view` at the
  module context, the activity's or its section's availability asked of modinfo, the teacher's
  `viewhiddenactivities` and `ignoreavailabilityrestrictions`; reading `cm.availability` alone was
  the convenient fact the security read caught (ADR-014 amendment 2).
- **Core APIs** (verified on the 5.2 checkout; read the source before writing a call):
  `progress::get_course_progress_percentage()` returns null when completion is off (render as
  "no completion", never 0 %); `course_summary_exporter::get_course_image()`;
  `core_favourites\service_factory`; `course_category_updated` cannot tell a move from a rename
  (observer drops descendants); `user_deleted` fires after the enrolments are gone;
  `core_course_category::get_many()` is request-scoped, so the hot path reads `categorymeta`.
- **Who is served** (`local/session_guard.php`): every service calls `require_service()` right after the
  guest check, the page `require_unconfined()` and the block draws nothing, because a "log in as" session
  started at a course context is confined to that course and core never checks the site course against it
  (the plugin's own SQL reads every course of the user); the services also refuse while the block type is
  hidden (core's plugin list cache, no read). `block_compass_tier1` refuses any "log in as" write.
- **Web services**: the fleet checklist; all ten are reads and declare `readonlysession`
  (core's `$SESSION->calendarshoweventtype` memo is the one key tolerated, for `get_strip`, `get_day`
  and `get_soon`; `get_strip_counts` and `get_news` never reach core's vault; `get_soon`'s one write is the
  `calendarstrip` entry's gate lists, a MUC set, when it prunes them); course names through
  `local\plaintext::format()` before a `PARAM_TEXT` return (`get_news` returns the
  names its entry already formatted that way); vocabularies checked
  before any work; a request answerable without work returns before any check that could throw.
  One `cachedef_<name>` per definition (a missing one is fatal on 5.x); `{$a}` parity between
  lang files.
- **Client**: a component cannot import an AMD module (only `amd.ts` knows RequireJS); strings
  are props; the strip writes dates from lang strings (`cal_month_*`, `cal_weekday*`,
  `cal_format_*`), `Intl` only reads an instant's numbers (`calendar.ts`); `.eslintrc` under
  `js/esm/src` restores jsdoc and relaxes `no-unused-vars`;
  `tsc --noEmit` is a gate; a badge names its classes in a string literal; a heading tag is
  never written literally (`heading.ts` picks from `headinglevel` 4/3/2); brand text is painted
  with `--block_compass-accent-text`, whose dark override is scoped to html-or-body in two
  selectors, never `:root` alone and never `.theme-dark`; brand marks (dots, rings, the needle, a checked
  switch, an outline button) use `--block_compass-accent`, which that override lightens; there is no React eslint plugin, so
  write code that needs no hook rule; server-rendered markup reaches React only as core's own
  output. Tier 3: two modes in one component, sequence numbers not cancellation, debounce 150
  full / 300 paged, one name order on both sides (`localeCompare` numeric), live region mounted
  for good with its text in a child keyed on a counter, index hidden below 640 px of the section, focus moved deliberately after
  "Show more", after an archive and after a star whose row leaves (the next row's star), rows filled once if seen (`rowdetails.ts`), dormant,
  archived and invisible (Hidden) groups `-1`/`-2`/`-3`, the last two fetched on open in both modes
  (`ondemand()`), the filter line remembered through `explore_preference` (`{group, sort,
  scope, star, cf, panel}`, an old `chip` and a sort stored before ADR-025 migrated on read; shape validated server-side,
  membership client-side), resilience in `repository.ts` (bounded retry:
  every failed read twice, 2 s ± 500 ms apart, no jitter under Behat), then `RetryNotice` (Try again, Reload page): **no
  permanent reload control**, a way back appears only once a load has failed, and every failed
  read offers one; tier 1's Try again re-asks tier 1, then whatever of the strip failed. Busy
  controls `aria-disabled`, never `disabled`. "No completion configured" is addressed to the teacher by capability. The
  strip's row is one native scroller (ADR-014 amendment 12): it scrolls itself through `scrollRow()` (never
  `scrollIntoView`; a day is focused with `preventScroll`), its own scrolls are flagged so they close no card and hold the
  pending counter until they settle, the day card is the scroller's sibling, and a day opens on hover only while wholly in
  view (`calendar.ts` `whollyInView()`). Long form: "Client side".
- **The crests go through `classes/local/theme_badges.php` only**, which dispatches the block's
  own hooks, `\block_compass\hook\course_badges` (ADR-013 decision 9, amended 2026-10-14) and
  `category_badges` (ADR-019), and the course kinds through `classes/local/course_kinds.php` only: no
  plugin or theme is ever named here, the dispatch catches `\Throwable` (a listener's failure
  costs the crests, never the first paint), and the listener, not the block, decides which
  courses the current user may see a crest for.
- **The filter line** (ADR-015, ADR-023 and ADR-024; `moodle-dev/docs/filter-line/CONTRACT.md` and the Design
  System's `components/filter-bar.md`): `FilterLine.tsx` draws the compact bar in the contract's order - the
  scope, a spacer, the cluster (the result count, then a capsule of the star, Filters, Organise and View), the
  search in a capsule of its own - with the chips on a row under it that wraps (no sideways scroll, no fades).
  It folds on its own width in two steps (a ResizeObserver, every scope cell drawn and the search measured
  open at its narrowest, no `@container`): full, or narrow with the scope on a line of its own after the
  controls. The search is an icon at every width that opens the field in place (Escape or leaving it empty
  closes it back to its button, the eraser keeps it open, a text left in force is a chip; a press
  that leaves it folds it as the click arrives, never before, `press.ts`: the layout never moves between a press and its
  click); the combobox
  (`role="combobox "`, with the space, so that `theme_boost/aria` does not drive it as well) and
  its one listbox are FilterLine's. View (`ViewToggle.tsx`) and Organise (`OrganiseMenu.tsx`) are one button each
  opening the same `LineMenu.tsx`: a `role="menu"` of sections of `menuitemradio` items, an icon before each word and
  a tick after the chosen one's (ADR-024); Organise is two sections, Group by and Sort by, independent (ADR-025), and
  paged mode, always grouped, draws No grouping `aria-disabled` with its reason and keeps the stored grouping; Escape,
  Tab, a choice and a press outside close it. Every icon button of the bar carries the block's icon tooltip
  (`Tip.tsx`, never a `title`): above the bar, never while its own menu or panel is open, never on touch, put off by
  Escape. The panel (`FilterPanel.tsx`)
  is one labelled `radiogroup` per field (one tab stop, arrows that choose, a press on the chosen option releases
  it); no platter of pills is left. The panel, the suggestions and the two menus hang under the bar's measured
  bottom (a bottom sheet at the narrow step). The scope is a `radiogroup` (`ScopeGroup.tsx`), the star an `aria-pressed`
  toggle ANDed with it (`filter.ts` `passesStar()`, the favourites chip's rule). Paged mode tells the server
  one chip (`star ? 'favourites' : scope`), narrows what it holds in the browser, asks nothing for the star
  with Awaiting or Scheduled, and shows no counts, the bar's result count included. The preview writes
  `compass-preview-lit/-dim` on the drawn rows outside React's render, mouse, pen and keyboard only; dim is a
  token, never opacity. Every new guard is a gate under "Phase 12" or "The compact filter bar" in
  `mutations/gates.conf`; `filter_line_rules_test` reads the sources.
- **Containers and feedback follow the Design System** (ADR-024; `moodle-dev/docs/design-system/components/`): every
  radius, elevation and layer of a menu, panel, popover or sheet is a scale token (the two absolute popovers, the day
  card and the open-courses one, on the anchored rung, z 20, under core's navbar and drawers; sheets 1050); one
  tooltip look for the icon tooltip (`Tip.tsx`: the calendar's switch, Up next's hide, the bar) and the open-courses
  group's; tier 3's empty result is the full empty state, other
  empties the compact line; skeletons pulse only under `prefers-reduced-motion: no-preference`; no control is a pill
  but the loud counter, the card's kind chip and Up next's countdown. `design_system_rules_test` pins them, the
  skeleton's pulse `tier1_skeleton_rules_test`; a guard's gate goes under "The Design System's containers and
  feedback".
- **Text that runs long has one system** (a Portuguese label is often twice its English one): a
  name or line that can run long is clamped to two lines (`.compass-clamp`) or cut to one with an
  ellipsis, and the element carries its whole text in `title` (`accessibility_rules_test` reads
  every ellipsis rule's class and every clamp). One stated exception: the open-courses pill's name and a
  no-enrolment tile's name and second line, whose whole text is in the group's own `aria-hidden` tooltip
  (`GroupTip`, ADR-019 decision 3; on a tile only while it cuts a text), never a `title`. A day's action shows a short verb of this plugin's
  (`CalendarCard.tsx` `ACTION_VERBS` by module, Grade and View for the teaching kinds, core's name
  when it fits 16 characters, else Open; every verb at most 12 characters in both languages), with
  core's whole name as its `title` and after the verb in its accessible name (`cal_act_label`,
  "{$a->action}: {$a->name}", WCAG 2.5.3); never core's HTML; the server names Grade with
  `cal_act_grade`, never core's `gradeverb` ("Nota" in Portuguese). Action buttons are bounded (4.5 to
  8.5 rem, one line); a failure notice wraps and keeps its two controls whole.
- **The closed line** (ADR-014 amendment 13): the teaching view's grading cell exists only with the
  ledger (`counts.grading`), outside the periods' list, named by a sentence that starts with its label,
  lighting `waitingcourseids` (recorded per day by `strip::add()`, never the days' `courseids`); the
  view switch is icons beside the title with the block's own `aria-hidden` tooltip (`Tip.tsx`; `:hover`,
  `:focus-visible`, Escape), never core's Bootstrap tooltip and never a `title`, and keeps its words on a narrow block and
  in the open strip. One row or the cells on a row of their own is measured in a layout effect (the
  head's children summed while nothing wraps; a ResizeObserver; no `@container`), and the same flag
  (`compact`) shows a period's `_short` twin, which is part of the whole name.
- **A fill and its text are one pair** (ADR-014 amendment 13, contrast): every rule that fills a
  background declares its paired foreground at equal or higher specificity than, and after, any
  colour-only rule that could match the same element, or that rule carries a `:not()` guard for the
  fill (today's ink first); a text colour comes from its background family's token
  (`--block_compass-cal-fg-on-ink`, `-fg-on-heat-N`, `-muted-on-surface`, `-muted-on-heat-N`), never
  a guess; a receding state (the lighting's dim, a disabled control) remaps fill and text tokens in
  its scope and never uses opacity. `contrast_rules_test` holds the guard pairs and computes every
  declared pair, light and dark, two brands: add a new fill there.
- Root class `.block_compass`; custom properties `--block_compass-*`, every colour through the
  fleet Design System's chain `var(--dimensions-X, var(--bs-Y, literal))` and no rule reading
  `--bs-*` itself (`design_tokens_test` holds the chain, the block's own tokens and the scale
  tokens); inner classes `compass-*`; never `--mds-*`; the stylesheet styles no class
  nothing renders (`accessibility_rules_test`).

## Moodle 5.2-only departures from the fleet default

PHPUnit attributes from day one (a `@covers` docblock is a finding); Bootstrap 5 vocabulary
only, no BS4 names and no polyfill (`bootstrap_compat_test` asserts their absence); namespaced
core classes; Hooks API only, every callback catching `\Throwable` and checking the plugin is
installed; dark mode is a first-class target; never hardcode `public/`; `validate` on 5.02
forbids two-modifier members in `db/upgrade.php`, the lang file and `block_compass.php`.

## Testing notes

- Behaviour test and budget test beside every external function; a zero-query assertion first
  proves the cache was warm; `get_renderer()` before the meter on a render test (core charges
  one recordset per fresh page); `\core\context_helper::reset_caches()` before a budget
  measurement; warm the config bundle before a zero-read assertion on the domain; sizes and
  clocks are injectable, never fixtures; a "did nothing" assertion on the task needs a control.
- Generator helpers set explicit timestamps (no `time()`-relative fixtures); assert on ids,
  never on generated names; `set_config()` is seen at once because `local\config` memoises
  nothing. Matcher parity fixture pins `matcher.php` to `filter.ts` ("Strøm" must not match
  "strom"). A test listing eligible custom fields asserts about the fields it created.
- **A program's enrolment row counts from its release** (ADR-030): enrol_muprog creates every row suspended at
  the allocation and activating it moves `status` and `timemodified` alone, so New, the counts and dormancy read
  `inventory::since()` / `attention::since_sql()`, never `timecreated`, on a row of the `muprog` method. The
  program's lock comes from `classes/local/programs.php` alone, for the current user, never cached. Its tests
  need tool_muprog: they skip on GitHub and run under `mdl ci` through `.mdl-ci.yml`, as do the tests that need
  enrol_apply, enrol_conditional, block_feedback_tracker and Boost Union.
- Behat: seven smoke scenarios at most (five until the maintainer kept the seventh, Up next's, on
  2026-10-21), every one with core's axe step scoped to the block; an announcement held by a live region alone is
  asserted with `"…" "text" should exist in the ".compass-explore > [role='status']" "css_element"`, never `I should
  see` (its keyed child is not "displayed" for WebDriver);
  `accessibility_rules_test` (24 static rules with vacuity guards) is the other half; a hidden
  element with a display utility shows anyway (`bootstrap_compat_test` holds it). Re-run
  `phpunit-init` when any mounted `version.php` moved; Behat and `mdl ci` never on the same
  stack at once; **run nothing else against this plugin on any stack while a sweep holds a
  mutation on the shared checkout**, and do not edit tests during a sweep.
- WS tests re-set `$_POST['sesskey']` after every `setUser()` and assert on
  `$result['exception']->errorcode`.

## Git, delivery, language

Fleet rules apply. Release zips: `git archive` of a commit, `--prefix=compass/`, named
`moodle-block_compass-<version>-<shortSHA>.zip`. Everything in English; PLAN.md is the one
inherited Portuguese document.

## MDL Shield reviews

Manual only (`!mdlshield review` / `review full`, by the owner), 100 a month shared by every
repo, 3,000 effective lines soft limit (`mdl mdlshield size`). Config and context read from
`main` only; `moodle.versions: ["5.3"]`; `fail_on.severity: high`. Ask for a review early on any
change to the ten services, the relationship door or the hooks, after the
`security-diff-read` skill. Rules and reasons: fleet file, "MDL Shield reviews".

## When in doubt

Read PLAN.md, then the fleet file, then `block_dimensions` for the shape of a shell block with
client-side rendering. If a new file matches no existing shape in the fleet, re-examine the
approach before writing it.
