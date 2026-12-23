# ADR-001 — Two-layer cache: `coursemeta`, `categorymeta`, `inventory`, `details`

- **Status:** Accepted (2026-09-04, maintainer); amended 2026-09-04 with the
  category layer (the amendment at the end of this record; in-place notes mark
  what it supersedes); amended 2026-09-24: account deletion drops the per-user
  entries (the second amendment at the end)
- **Date:** 2026-09-04
- **Deciders:** Anderson Blaine (maintainer); drafted by the agent, then verified claim by
  claim against the 5.2 source by an adversarial pass (38 claims, 9 corrected before this
  version)
- **Builds on:** ADR-000 decisions 8, 10, 11, 12, 15

## Context

PLAN.md §6.2 rules out per-user cache invalidation from course events: one
`course_updated` on a course with 100 000 enrolments would touch 100 000
entries. It prescribes two layers with different keys and different
invalidation, and leaves to this record the exact content of each layer, how
each is filled and invalidated, and how the first paint stays inside six
database reads with the plugin's caches cold.

Three facts from the 5.2 source and the m502 stack shaped the decision.

1. **Formatting a course name is the expensive part, not fetching it.**
   `format_string()` runs the string filters for the course context;
   `filter_manager::load_filters()` calls `filter_get_active_in_context()`
   (`lib/filterlib.php`), which first consults a per-request array,
   `$FILTERLIB_PRIVATE->active[$contextid]`, and otherwise runs one
   `get_recordset_sql` over the context's path — on PostgreSQL a recordset is
   three statements (`DECLARE`, `FETCH`, `CLOSE`), each counted as a read
   (measured on m502). Formatting 500 inventory rows the naive way is 1 500
   reads. Core avoids the same blow-up for activities in
   `filter_preload_activities()`: it bulk-loads `{filter_active}` and
   `{filter_config}` for a set of contexts and fills that private array, which
   `filter_get_active_in_context()` then returns from without a query.
2. **The context object is the second hidden read.** `format_string()` needs a
   `\core\context`; `\core\context::instance_by_id()` queries `{context}` on
   a static-cache miss (`lib/classes/context.php`). Core avoids this by selecting
   the six context columns alongside the record
   (`context_helper::get_preload_record_columns_sql()`) and calling
   `context_helper::preload_from_record()`.
3. **Core already caches the course image, with its own invalidation.** The
   `core/course_image` definition (`lib/db/caches.php`) is an application cache
   with the datasource `\core_course\cache\course_image`, which loads a miss
   through `get_course()` and the file API; `update_course()` deletes the entry
   (`course/lib.php:2031`). Measured on m502, warm: 24
   `course_summary_exporter::get_course_image()` calls cost 0.224 ms and zero
   reads; one `coursemeta` `get_many()` over the same ids cost 0.149 ms. A cold
   miss costs 1.07 ms and two reads, once per course site-wide.

## Decision

### Layer 1 — `coursemeta` (application, shared by every user)

| | |
|---|---|
| Key | `courseid` |
| Value | `fullname` and `shortname` **raw** (unformatted), `category` (id only), `visible`, `enablecompletion`, and `ctx`: the six context columns named by `context_helper::get_preload_record_columns()` (`ctxid`, `ctxpath`, `ctxdepth`, `ctxlevel`, `ctxinstance`, `ctxlocked`), so the course context can be rebuilt without a query |
| Not stored | the image URL (read from `core/course_image`, fact 3), the category name (the category layer below, `categorymeta` — *amended 2026-09-04: the first version read it through `core_course_category::get_many()`, whose `coursecatrecords` cache is request-scoped*), anything formatted or language-dependent |
| Fill | one bounded query for the missing ids: `{course}` joined to `{context}` on `instanceid = c.id AND contextlevel = CONTEXT_COURSE`, `c.id IN (...)`, then `set_many()` |
| Invalidation | observers on `\core\event\course_updated` and `\core\event\course_deleted`, each a single `delete($courseid)`. `update_course()`, `move_courses()` and `course_change_visibility()` (which delegates to `update_course()`) all raise `course_updated`, so a rename, a category move, a visibility flip and a change of `enablecompletion` are covered by one observer. The `course_deleted` observer is the **only** invalidation deletion gets: `delete_course()` fires no cache event at all. No TTL |
| Static acceleration | 50 entries — enough for tier 1's ≤ 9 courses to be reused within a request; tier 3's `get_many()` of up to 250 keys (`inventory_max`, default lowered from 1 500 at the Phase 2 review — ADR-000 decision 21) streams past it, which is harmless |

**Names are formatted at response time, never at fill time.** The response
path collects the `ctx` records of every course it will show, calls
`context_helper::preload_from_record()` on each, runs **one** query for the
filter rows of all those course contexts and their ancestors, and fills
`$FILTERLIB_PRIVATE->active[$contextid]` for each course context. After that,
`format_string($fullname, true, ['context' => $ctx, 'escape' => false])` costs
no reads for any number of rows. The result is language-correct for every
viewer (the multilang filter reads `current_language()`), and the cache holds
one entry per course instead of one per course and language.

The preload, `classes/local/filters.php`, is **new code modelled on the shape of
core's bulk load, not a port of it**, and the distinction matters:

- The rule it must reproduce is the one in `filter_get_active_in_context()`'s
  SQL, because that is the function being short-circuited: over the rows of the
  contexts on the course's path, a filter is active iff
  `MAX(active × depth) > −MIN(active × depth)` (the deepest decision wins; a
  system-level disable, `−9999 × 1`, always loses to nothing). Core's
  `filter_preload_activities()` scores with a **different** formula
  (Σ (depth-index + 1)² × active > 0) and, with contradictory overrides at
  several levels, the two disagree. `filters.php` implements the MAX/−MIN rule in
  PHP over the bulk-loaded rows and never the scoring formula.
- The query is one `get_records_sql` over `{filter_active} fa JOIN {context} ctx
  ON ctx.id = fa.contextid LEFT JOIN {filter_config} fc ON fc.filter = fa.filter
  AND fc.contextid = fa.contextid`, with `fa.contextid IN (union of the path ids)`
  — not core's two `get_records_select` calls; one statement is what the budget
  below needs. Config values are applied from the **course's own context only**,
  as `filter_get_active_in_context()` does (`fc.contextid = <target>`).
- `filter_preload_activities()` never writes an entry keyed by a course context
  (it fills module contexts), so core's test suite does not cover this case. The
  plugin's own test builds an ancestry with contradictory overrides at three or
  more levels, including the course's own row, clears `$FILTERLIB_PRIVATE`, and
  asserts that `filters.php`'s fill equals `filter_get_active_in_context()`'s
  answer for every course context. That test is the only guard on this code.

Why not store the formatted name? It would need a language in the key,
`delete_many()` over every installed language on invalidation, and the same
filter preload at fill time anyway. Why not skip filters (`'filter' => false`)?
Multilang course names would render with their markup stripped into a
concatenation of languages.

### Layer 1b — `categorymeta` (application, shared by every user) — amendment of 2026-09-04

| | |
|---|---|
| Key | `categoryid` |
| Value | `name` **raw**, `path` (`course_categories.path`, e.g. `/1/5`), `depth`, and `ctx`: the six preload columns of the **category** context (`CONTEXT_COURSECAT`), so the category context can be rebuilt without a query |
| Not stored | anything formatted or language-dependent; visibility (the plugin never filters by category visibility) |
| Fill | one bounded query for the missing ids: `{course_categories} cc` joined to `{context}` on `instanceid = cc.id AND contextlevel = CONTEXT_COURSECAT`, `cc.id IN (...)`, then `set_many()` — the primary key and the unique `(contextlevel, instanceid)` index. Ids with no record are absent from the result |
| Invalidation | observers on `\core\event\course_category_updated` and `\core\event\course_category_deleted`, each a `delete($categoryid)`; the update observer also deletes the **descendants'** entries, with one `LIKE` over the category table from the observer (the amendment explains why). No TTL |
| Static acceleration | 20 entries — the distinct categories of one response |
| Read | `explore.php` and `cards.php` format `name` with `format_string($name, true, ['context' => context_of($entry), 'escape' => false])`, the body of `core_course_category::get_formatted_name()` (`course/classes/category.php:2539-2546`); `explore.php` derives a course's group from `path` through `category_meta::group_id()` |

Why a layer of its own rather than core's: core's `coursecatrecords`
definition is `MODE_REQUEST` (`lib/db/caches.php:203-209`), so
`core_course_category::get_many()` reads `{course_categories}` on every
request for ids it fetched on the previous one. The full rationale, the move
rule and the accounting are in the amendment at the end of this record.

### Layer 2a — `inventory` (application, per user)

| | |
|---|---|
| Key | `userid` |
| Value | `stamp` = `[count, maxtimemodified, maxtimeaccess]` and `rows` = list of `[courseid, timecreated, timeaccess, enrol, timeend]`; **no course data** |
| Fill | one bounded query over the user's active enrolments (predicate of ADR-000 decision 13), one row per course (see "duplicate enrolments" below), `SITEID` excluded |
| Validity | the stamp of ADR-002 (ADR-000 decision 15); 24 h TTL as a safety net only |
| Invalidation from course events | **none** — the rule that makes the design hold. *(Amended 2026-09-24: the entry is deleted with the account, from `user_deleted`, which is not a course event — see the second amendment.)* |

Tier 3 renders it as: `inventory` → `coursemeta::get_many(courseids)` (misses
filled in one query) → filter preload (one query) →
`categorymeta::get_many(categoryids)`, then once more for the missing
ancestors that form the groups (one query each when cold) → `format_string()`
per row. Per request, with the user's inventory cold and the shared layers
warm: `get_inventory` = 1 (inventory fill) + 1 (preferences) + 1 (filters) = 3
reads, the PLAN.md §6.6 budget; each cold shared layer adds one read, so fully
cold is at most 6. *(Amended 2026-09-04: the first version read categories
through `core_course_category::get_many()` and counted them as free, and left
the preferences read outside the count; see the amendment and ADR-002.)*

### Layer 2b — `details` (application, per user and course)

| | |
|---|---|
| Key | `<userid>_<courseid>`, both operands cast to `int` by the wrapper. `simplekeys` restricts keys to `[a-zA-Z0-9_]`, but MUC enforces that only under `debugging()` (`cache/classes/helper.php`), so the wrapper enforces the shape by construction and its test asserts it |
| Value | the progress percentage as an integer 0–100, or **`null`** meaning "completion not available for this user in this course" (`progress::get_course_progress_percentage()` returned `null`). MUC tells a stored `null` from a miss — `cache::get()` reports a miss as `false` and `helper::result_found()` tests `!== false` — so the wrapper's `get_many()` returns `null` for "no completion" and `false` for "not cached", and the rule "an empty result is a cached value" holds without a sentinel |
| Fill | `\core_completion\progress::get_course_progress_percentage($course, $userid)` (`completion/classes/progress.php`), only from `get_card_details` — never on the first-paint path |
| Invalidation | observers on `\core\event\course_module_completion_updated` and `\core\event\course_completed` (both require `relateduserid`; `courseid` comes from the event base class): `delete("{$relateduserid}_{$courseid}")`. A change of completion criteria (`\core\event\course_completion_updated`, course-level, no user) and a course deletion cannot enumerate the affected users; the 1 h TTL bounds that staleness. *(Amended 2026-09-24: on account deletion, the keys of every course the user's cached `inventory` entry lists are deleted too — see the second amendment.)* |
| Skip | courses whose `coursemeta.enablecompletion` is 0 never get a `details` entry or a `pending` marker; the card says completion is not configured |

**Hybrid first paint (ADR-000 decision 10).** `get_attention` calls
`details::get_many()` for its ≤ 9 cards: hits are returned as percentages (or
"no completion"), misses as `pending`; the client then calls `get_card_details`
for the pending ids, which computes, stores and returns them. First paint
therefore never loads `course_modinfo`.

### Duplicate enrolments

A user enrolled in one course through two methods (manual and self, say) has
two `{user_enrolments}` rows; a plain `{user_enrolments} ⋈ {enrol}` join returns
the course twice — core's own comment in `lib/enrollib.php` warns of exactly
this, and `get_enrolled_sql()` uses `DISTINCT` for it. Every query in this plugin
therefore yields **one row per course**: `EXISTS` predicates where the enrolment
only qualifies the course (Continue, Favourites), and a grouped derived table
over the user's active enrolments (`GROUP BY e.courseid`,
`MIN(ue.timecreated)`) where enrolment columns are shown or counted (New, the
counts, the inventory). New and the counts measure the **same** row: the one
carrying that earliest `timecreated`, tie-broken by the lowest id through a
scalar subquery, so the method, the date and the deadline on a card all come
from one enrolment and a course is "new" only if its first enrolment is. A test
with a user holding two methods in one course, one inside the window and one
outside, pins that the strip and the count agree.

### Hidden courses are excluded in SQL, not by a margin

The hidden set is known before any query runs:
`block_myoverview_hidden_course_<id>` preference names carry the course ids, and
`get_user_preferences()` returns them all in one call. Rows 1–3 and the counts
therefore take `c.id NOT IN (...)` through `get_in_or_equal()` and are fetched
at exactly `attention_max`; no strip can come up short because a hidden course
was stripped afterwards. Past 500 hidden courses (a bound on bound parameters,
not on correctness) the strips are filtered in PHP with a margin of the same
size — the one case the plan's margin still serves — and the counts subtract
the archived subset, counted in chunks of 500 with the same statement, so the
ghost stays exact. *(Amended during Phase 1, 2026-09-04: the first draft said
200 and left the counts unfiltered on that path.)*

### What is deliberately not used

- `'invalidationevents' => ['changesincourse']` on any definition. Core fires
  `cache_helper::purge_by_event('changesincourse')` on course create, update and
  reorder (`course/lib.php` 1595, 1850, 2048, 2691, 2759 — the last two are
  sort-order changes within a category), and a definition subscribed to it is
  **purged whole** (`cache/classes/helper.php` `purge_by_event()`): 100 000
  `coursemeta` entries gone on one course rename. And deletion fires no such
  event at all. Per-key deletes in observers instead.
- *(Superseded by the amendment of 2026-09-04.)* An observer on
  `\core\event\course_category_updated`: the first version cached no category
  name, so a rename needed nothing from this plugin. `categorymeta` holds the
  name now, and the observer exists — one key plus the descendants' keys, never
  a purge.
- Observers on `user_enrolment_created` / `_updated` / `_deleted` for the
  inventory. Bulk enrolment paths bypass events (fleet note: `tool_dynamic_cohorts`
  writes `{cohort_members}` directly), which is the empirical case for the
  stamp (ADR-002).

### First-paint accounting (PLAN.md §6.1, ≤ 6 reads, plugin caches cold)

| # | Query | Bound | Index it rides |
|---|---|---|---|
| 1 | Continue: `{user_lastaccess}` of the user joined to `{course}` and `{context}` (preload columns), visible, not hidden, `EXISTS` active enrolment, `NOT EXISTS` `{course_completions}.timecompleted IS NOT NULL`, `ORDER BY timeaccess DESC` | `LIMIT attention_max` | `user_lastaccess (userid, courseid)`; `course_completions (userid, course)`; `enrol (courseid)` → `user_enrolments (enrolid, userid)` |
| 2 | New: grouped derived table of the user's active enrolments (one row per course, `MIN(ue.timecreated)`), joined to the row carrying that time (scalar subquery, lowest id on a tie) ⋈ `{enrol}` for `enrol`, `timeend`, `enrolenddate`, then `{course}` ⋈ `{context}`, `timecreated > now − new_days`, visible, not hidden, `NOT EXISTS` `{user_lastaccess}`, `ORDER BY timecreated DESC` | `LIMIT attention_max` | `user_enrolments (userid)` FK index; `enrol (courseid)` → `user_enrolments (enrolid, userid)`; `user_lastaccess (userid, courseid)` |
| 3 | Favourites: `{favourite}` of the user (`core_course`/`courses`) ⋈ `{course}` ⋈ `{context}`, `EXISTS` active enrolment, visible, not hidden, `ORDER BY fullname` | `LIMIT attention_max` | `favourite (userid)` FK index; unique `(component, itemtype, itemid, contextid, userid)` |
| 4 | Counts, one statement over the same grouped derived table: `COUNT(*)` of active courses, `SUM(CASE …)` of those new and never accessed (`LEFT JOIN {user_lastaccess}`), `SUM(CASE …)` of those favourited (`LEFT JOIN {favourite}`; at most one row can match thanks to the unique index and the single course-context write path in `course/externallib.php`) | aggregate | `user_enrolments (userid)` |
| 5 | Filters: one `get_records_sql` over `{filter_active}` ⋈ `{context}` `LEFT JOIN {filter_config}` for the union of the context ids on the paths of the ≤ 9 courses | `IN (...)` over ≤ ~30 ids | the FK-generated index on `filter_active.contextid`, or the leading column of the unique `(contextid, filter)` index |
| 6 | `get_user_preferences()`: `check_user_preferences_loaded()` caches only in a function-static array that starts empty in every PHP process, so the first call of **every** request reloads `{user_preferences}` in one query — browser, AJAX and web service alike | one row set | unique `user_preferences (userid, name)` |
| — | `coursemeta::set_many()` from rows 1–3, `details::get_many()` for the ≤ 9 keys, `categorymeta::get_many()` for their categories (one read when that layer is cold — the seventh; amendment of 2026-09-04) | MUC | — |

**Six reads, no slack.** The bound holds only because row 5 is a single
statement (the two-query shape of `filter_preload_activities()` would make it
seven) and because rows 1–3 carry the course columns themselves, so
`coursemeta` is filled from them rather than by a fill query. The budget test
asserts ≤ 6 per request with the user's layers purged and the shared layers
warm, per the protocol in `classes/local/budget.php`, which resets the state
core keeps only for one request (the preference bundle, the filter array)
between the warm-up call and the measured call — so the test measures the six
a real request costs, not the five of a second call in the same process.
`categorymeta::get_many()` costs one read when that layer is cold, the seventh,
and the test states that bound beside the figure; `coursemeta` is filled from
rows 1–3 and costs nothing here. *(Amended 2026-09-04: the first version
counted category records as free because core's `coursecatrecords` cache
"owned" them — a request-scoped cache, cold on every fresh request.)* One more
cost sits outside the table on
purpose: `has_capability('moodle/course:viewhiddencourses', system)` reads
`{role_assignments}` and friends only when `$USER->access` is cold, and it never
is on this endpoint — it is `ajax => true`, reachable only from JavaScript that a
full Dashboard render in the same session already loaded, and `$USER->access`
persists in the session. The budget test does not unset `$USER->access` to
simulate a state the endpoint cannot reach.
*(Amended 2026-11-13 by [ADR-021](021-hidden-courses-group-and-kind-pill.md): the system-context
read is tier 1's alone. Tier 3 and `get_card_details` ask the capability per hidden course at the
course context, `course_meta::visible_to()`, from the same session access data, at no read once core
is warm.)*

## Consequences

- `db/caches.php` keeps its three definitions; the `coursemeta` comment
  changes (no image URL; raw names plus context columns). No new definition.
  *(Amended 2026-09-04: a fourth definition, `categorymeta`, and two more
  observers — see the amendment.)*
- New in Phase 1: `db/events.php` with four observers (`course_updated`,
  `course_deleted`, `course_module_completion_updated`, `course_completed`) —
  a `version.php` bump, since observers register only on upgrade — and
  `classes/local/filters.php`, the bulk filter preload described above.
- The wrapper classes (`course_meta`, `category_meta`, `inventory`, `details`)
  are the only callers of `\core_cache\cache::make()`; their tests purge first and assert
  the "empty result is a value" rule (`null` in `details`, an empty `rows` list
  in `inventory`).
- TTLs are enforced on every store `get()` — by `filemtime` on the file store
  and by a `ttl_wrapper` core adds on Redis, which declines native TTL — but
  **not** inside static acceleration: a value already pulled into the per-request
  array is served for the rest of that request past its TTL. Harmless at request
  scale, and never to be relied on as an invalidation path.
- The bulk filter preload writes to `$FILTERLIB_PRIVATE`, a plain global
  `stdClass` that core creates lazily, never resets in production code, and
  fills itself in `filter_preload_activities()` for the same purpose. If a core
  change ever stops `filter_get_active_in_context()` consulting it, formatting
  falls back to one recordset per context and the `get_inventory` budget test
  goes red — the alarm we want, not a silent slowdown.
- `simpledata => true` is documented as "scalar, or an array of scalar vars";
  `coursemeta.ctx` and `inventory.rows` nest one level deeper. That is safe by
  mechanism rather than by contract: with `simpledata` MUC skips type
  inspection, serialisation and dereferencing and passes the PHP value through
  by assignment, and nested arrays of scalars copy by value. Nothing enforces the
  documented shape at runtime; no object may ever enter these values.
- CLAUDE.md §6.2 table and `db/caches.php` comments are updated to this
  record in the Phase 1 commit (the record wins where they disagree).

## Alternatives considered

| Alternative | Why not |
|---|---|
| Store the formatted name per language (`courseid_lang`) | Same filter preload needed at fill time; one entry per course per language; invalidation over every installed language. Gains only the per-row `format_string()` call, which costs no reads |
| Store the image URL in `coursemeta` | Duplicates a core cache that has its own datasource and invalidation; saves 0.075 ms per 24 courses (measured); adds a field to refresh |
| `invalidationevents => ['changesincourse']` | Purges the whole definition on any course create, update or reorder site-wide, and still misses deletion, which fires no such event |
| Cache the category name in `coursemeta` | Needs a `course_category_updated` observer that fans out to every course in the category. *(The first version added "core's `coursecatrecords` cache already does the job" — wrong, that cache is request-scoped; the amendment of 2026-09-04 caches the name per category in `categorymeta` instead.)* |
| One `details` entry per user holding all courses | Invalidating one course's progress would rewrite the whole entry; per-course keys make the observer a single `delete()` |
| Progress computed inline on first paint | Unbounded reads with `details` cold (`completion_info` loads `course_modinfo`); breaks the six-read budget on exactly the request that matters most |
| A `-1` sentinel for "no completion" in `details` | Unnecessary: MUC distinguishes a stored `null` from a miss; `null` keeps the wrapper honest and the value the same type the completion API returns |
| Port `filter_preload_activities()` as is | Its activation formula differs from `filter_get_active_in_context()`'s, it fills module contexts not course contexts, and it costs two queries |

## Evidence

- `lib/filterlib.php` (5.2): `filter_get_active_in_context()` — per-request
  cache check on `$FILTERLIB_PRIVATE->active[$contextid]`, then a
  `get_recordset_sql` over the context path with `HAVING MAX(fa.active *
  ctx.depth) > -MIN(fa.active * ctx.depth)` and `fc.contextid = <target>`;
  `filter_preload_activities()` — two `get_records_select` calls, a
  squared-depth scoring formula, entries written for module contexts only.
- `filter/classes/filter_manager.php` (5.2): `load_filters()` calls
  `filter_get_active_in_context()`.
- `filter/multilang/classes/text_filter.php` (5.2): output depends on
  `current_language()` and its parents.
- `lib/classes/context_helper.php` (5.2): `get_preload_record_columns()` (six
  columns), `get_preload_record_columns_sql()`, `preload_from_record()`;
  `lib/classes/context.php`: `instance_by_id()` queries on a miss.
- `lib/weblib.php` (5.2), `format_string()`: accepts `['context' => …,
  'filter' => bool, 'escape' => bool]`.
- `lib/moodlelib.php` (5.2): `check_user_preferences_loaded()` — function-static
  cache, reload on the first call of each process; `complete_user_login()` unsets
  `$USER->preference`; `delete_course()` — no `purge_by_event()`, raises
  `course_deleted` with the course id as `objectid`.
- `lib/db/caches.php` (5.2): `course_image` definition with datasource
  `\core_course\cache\course_image`; `course/lib.php:2031` deletes the entry in
  `update_course()`; `course/classes/cache/course_image.php`
  `load_for_cache()` / `load_many_for_cache()`.
- `course/lib.php` (5.2): `course_updated` raised at 1585 (`move_courses`) and
  2068 (`update_course`); `course_change_visibility()` (2657) delegates to
  `update_course()`; `purge_by_event('changesincourse')` at 1595, 1850, 2048,
  2691, 2759.
- `lib/classes/event/` (5.2): `course_module_completion_updated` and
  `course_completed` require `relateduserid`; `courseid` is set by
  `\core\event\base`; `course_completion_updated` carries no user.
- `lib/enrollib.php` (5.2): the duplicate-rows warning on the enrolment join and
  the `DISTINCT` in `get_enrolled_sql()`.
- `course/classes/category.php` (5.2): `get_many()` reads
  `core/coursecatrecords` and loads misses in one query — and
  `lib/db/caches.php:203-209` declares that definition `MODE_REQUEST`, so the
  misses recur on every request (the amendment below).
- `cache/classes/cache.php`, `cache/classes/helper.php`,
  `cache/stores/file/lib.php`, `cache/stores/redis/lib.php` (5.2): `get_many()`,
  `set_many()`, `delete()`, `delete_many()`; a miss is `false` and
  `result_found()` tests `!== false`; `simplekeys` regex `[^a-zA-Z0-9_]` under
  `debugging()`; TTL enforced by `filemtime` and by the Redis `ttl_wrapper`;
  static acceleration evicts least-recently-touched past `staticaccelerationsize`
  and ignores TTL.
- `lib/db/install.xml` (5.2): indexes named in the accounting table; an XMLDB
  foreign `KEY` always generates an index (`lib/ddl/sql_generator.php`), and no
  real constraint on either CI database.
- Core's use of `SUM(CASE WHEN … THEN 1 ELSE 0 END)` on both CI databases:
  `lib/statslib.php`, `lib/grade/grade_item.php`.
- m502 measurements, 2026-09-04: image lookup costs quoted above; a fresh
  `moodle_page` costs one `filter_get_active_in_context()` (3 reads on pgsql);
  `perf_get_reads()` counts statements, so a recordset is 3 reads on pgsql
  and 1 on MariaDB.

## Amendment (2026-09-04): the category layer

### Context

Layer 1 deliberately left the category name out of `coursemeta` and read it
through `core_course_category::get_many()`, on the premise that core's
`coursecatrecords` cache owns it. That cache is declared in
`lib/db/caches.php:203-209` with `'mode' => cache_store::MODE_REQUEST`: it
lives for one request. So `get_many()` reads `{course_categories}` on **every**
request for every id it is given — one read in `cards.php` for the tier 1
cards, and one or two in `explore.php` (the courses' categories, then the
ancestors that form the groups on a nested site) — and the "free" category
lookup in the accounting above was one to three reads per request on the
plugin's two hot endpoints. A warm-up call and a measured call in one PHP
process cannot see it, because a request-scoped cache survives between them;
the protocol now resets that state (ADR-002, "When the stamp is not run").

The same reading sharpens every budget figure: reads are counted **per
request**, and core keeps some state only for the request, in PHP globals —
`$FILTERLIB_PRIVATE`, the user's preference bundle
(`check_user_preferences_loaded()` in `lib/moodlelib.php` reloads it whenever
`$USER->preference` is unset), and its `MODE_REQUEST` caches. A protocol that
warms core once and measures the second call in the same process counts none
of that; a real second request pays all of it.

### Decision

A third shared definition, `categorymeta`, exactly the shape of `coursemeta`
(layer 1b above): key `categoryid`; value the raw `name`, `path`, `depth` and
the six preload columns of the category context; filled for the missing ids
in one query (`{course_categories}` ⋈ `{context}` on `instanceid` and
`contextlevel = CONTEXT_COURSECAT`, the primary key and the unique
`(contextlevel, instanceid)` index); no TTL; wrapper
`classes/local/category_meta.php`, the only caller of `cache::make()` for it,
which also owns the group rule (`group_id()`: the id at the group depth on
the entry's path, root first — the entry itself when it is that shallow).

Names are formatted at response time, as for courses:
`format_string($name, true, ['context' => category_meta::context_of($entry),
'escape' => false])` — the body of `core_course_category::get_formatted_name()`
(`course/classes/category.php:2539-2546`) with the context rebuilt from the
entry. The group category's context needs no addition to the filter preload:
it is an ancestor-or-self of the course's category, so it is on the course
context's path, and `filters.php` resolves every context on every path it is
given. A category id the layer cannot resolve (deleted under a course that
still points at it) is absent from `get_many()`, and the course groups under
its own category id with the `uncategorised` string as the label — never the
empty string, because a group needs a label to be reachable. Groups and the
courses inside them are ordered with
`core_collator::asort_array_of_arrays_by_key(..., core_collator::SORT_NATURAL)`
(`lib/classes/collator.php:317`), locale-aware and case-insensitive, and
re-indexed with `array_values()` because `asort` keeps keys and a
non-contiguous integer-keyed list serialises as a JSON object.

**Invalidation: per key, from two observers.** `course_category_deleted` →
`delete($objectid)`. `course_category_updated` → `delete($objectid)` **and
the descendants' entries**. The second rule is forced by two facts from
`course/classes/category.php`: the event is created with `objectid` and
`context` only, at every site (`update()`, `change_parent()`, `hide()`,
`show()`, `change_sortorder_by_one()`, `delete_move()`), so a move cannot be
told from a rename; and a move rewrites the whole subtree —
`course_categories.path` and `depth` through `fix_course_sortorder()`
(`lib/datalib.php`, `_fix_course_cats()`), the context paths through
`context::update_moved()` (`lib/classes/context.php`) — so every descendant's
entry is stale after it. The descendants are found with one statement in the
wrapper, `{course_categories} WHERE path LIKE '%/<id>/%'` through
`$DB->sql_like()`: a descendant's path holds the ancestor's id delimited on
both sides and no other category's does, so the predicate is right whether the
paths are the old ones or the rebuilt ones (`delete_move()` fires the event
for each child before its own `fix_course_sortorder()`), and it needs no read
of the category's own path first — a prefix predicate would need one, and a
prefix taken from the cached entry would be the pre-move path and match
nothing. `course_categories` has no index on `path` (`lib/db/install.xml`: the
primary key and the `parent` foreign key only), so either form scans the
category table; that table holds categories, not courses, and the statement
runs from an observer, never on a request that renders. Both observers are
per-key deletes over a bounded set, not a purge: the rule of this record
stands.

Deletion paths are covered by construction: `delete_full()` recurses into the
children first and fires one `course_category_deleted` per category;
`delete_move()` fires one `course_category_updated` per child moved to the
new parent (each drops that child and its subtree), one `course_updated` per
course moved (the `coursemeta` observer), then the deletion event.

### Consequences

- `db/caches.php` gains `categorymeta` (application, `simplekeys`,
  `simpledata`, static acceleration 20, no TTL); `db/events.php` gains the two
  observers; `version.php` is bumped for both; `lang` gains
  `cachedef_categorymeta` and `uncategorised`.
- `explore.php` and `cards.php` no longer call `core_course_category`; the
  plugin reads none of core's `MODE_REQUEST` caches on its hot path.
- The accounting, per request, with the shared layers warm — the PLAN.md §6.6
  figures: `get_attention` 6 (four strip and count statements, preferences,
  filters); `get_inventory` 3 on a miss (fill, preferences, filters) and 3 on a
  valid hit (stamp, preferences, filters). Each cold shared layer adds one
  read: `get_attention` 7 (`categorymeta`; `coursemeta` is filled from the
  strip rows), `get_inventory` at most 6 (`coursemeta`, `categorymeta`, and a
  second `categorymeta` fill for the ancestors on a nested site). The budget
  tests assert the shared-warm figure and state the fully-cold bound beside it.
- A known limit, recorded so it is not rediscovered: `coursemeta` stores the
  **course** context's path, which a category move also rewrites, and nothing
  invalidates those entries until the course itself is updated. The effect is
  confined to which ancestors `filters.php` consults when formatting that
  course's name — a category-level filter override, rare in practice — and the
  entries refresh on the next `course_updated`. Fanning a category move out to
  every course under it is the per-course fan-out this record rejects; the
  limit is accepted. Kept at the Phase 2 review (2026-09-04, ADR-000 decision
  22) on the maintainer's instruction that it stay noted so that an alternative
  is evaluated if one appears in a later phase; the revisit triggers are Phase 3
  pre-warming (ADR-003), which touches the `coursemeta` fills, and any report of
  a stale course name after a category move.


### Evidence

- `lib/db/caches.php` (5.2), lines 203–209: `'coursecatrecords' => ['mode' =>
  cache_store::MODE_REQUEST, 'simplekeys' => true, 'invalidationevents' =>
  ['changesincoursecat']]`.
- `course/classes/category.php` (5.2): `get_many()` (340) reads that cache and
  loads misses in one query; `get_formatted_name()` (2539–2546);
  `course_category_updated::create()` with `objectid` and `context` only at
  648, 2212, 2396, 2467, 2525 and 3088; `course_category_deleted::create()` at
  2081 (`delete_full()`) and 2260 (`delete_move()`); `change_parent_raw()`
  (2325) calls `$context->update_moved()`; `delete_move()` triggers the child
  events before `fix_course_sortorder()`.
- `lib/classes/event/course_category_updated.php` and
  `course_category_deleted.php` (5.2): `objecttable = 'course_categories'`,
  `objectid` is the category id; the deleted event carries `other['name']`
  and, from `delete_move()`, `other['contentmovedcategoryid']`.
- `lib/datalib.php` (5.2): `_fix_course_cats()` rewrites `path` as
  `$path.'/'.$cat->id` and `depth`; `lib/classes/context.php`:
  `update_moved()` rewrites the subtree's context paths with
  `WHERE path LIKE '<frompath>/%'`.
- `lib/classes/context/coursecat.php` (5.2): `instance()` returns from
  `context::cache_get()` before reading `{context}`; `LEVEL = 40`
  (`CONTEXT_COURSECAT`, `lib/accesslib.php:126`).
- `lib/db/install.xml` (5.2): `course_categories` keys `primary` and `parent`
  only — no index on `path`; `context` has an index on `path`
  (`varchar_pattern_ops`), which core's own `update_moved()` prefix `LIKE` rides.
- `lib/dml/moodle_database.php` (5.2): `sql_like()` (2290) emits
  `<field> LIKE <param> ESCAPE '\'` and `sql_like_escape()` (2305) escapes `_`
  and `%`; `get_fieldset_select()` (1782).
- `lib/classes/collator.php` (5.2): `asort_array_of_arrays_by_key()` (317)
  sorts by one key through `asort()`, which sets `Collator::CASE_FIRST` to
  `OFF` unless `CASE_SENSITIVE` is OR-ed into the flag, and keeps keys.
- `lib/moodlelib.php` (5.2): `check_user_preferences_loaded()` reloads
  `{user_preferences}` when `$user->preference` is unset or older than its
  lifetime.


## Amendment (2026-09-24): account deletion drops the per-user entries

Nothing above reached the two per-user layers when an account was deleted: account
deletion is neither a course event nor one of the completion events, so a deleted user's
`inventory` entry (each enrolment's dates and status, the last access, the star) stayed
cached for up to its 24 h TTL and their `details` entries for up to 1 h. From version
2026092401 an observer of `\core\event\user_deleted`, `observer::user_deleted()`, drops them.

It reads the cached entry before deleting it, through `inventory::cached_courseids()` — the
entry as cached, with no stamp statement and no fill, every row counted whether active or
not — because that entry is the only list of the `details` keys the user can have:
`delete_user()` removes the enrolments before it raises the event, and a cache store cannot
delete by key prefix. It then deletes the entry and `details::delete_many($userid,
$courseids)`. It costs no database read. Progress cached for a course the entry does not list
(no entry cached, or one that expired first) is out of reach and lapses at the 1 h TTL; a
deletion that does not go through `delete_user()` leaves the entry to its 24 h TTL.

This is not the per-user invalidation from course events that this record rules out: one
event concerns one user and a bounded set of keys. Pinned by
`observer_test::test_deleting_an_account_drops_its_inventory_entry_and_the_progress_it_lists`,
which calls the real `delete_user()` beside a bystander whose entries must survive, and by
three mutation gates (`observer_user_deleted_inventory`, `observer_user_deleted_details`,
`inventory_cached_courseids_raw`).

### Evidence

- `lib/moodlelib.php` (5.2): `delete_user()` (3603) calls `enrol_user_delete()` (3664) and
  deletes the `user_enrolments` rows (3688) before it triggers `user_deleted` (3771–3786).

## Amendment (2026-10-14, `MOODLE_503_STABLE` only): a course being deleted

**Status: Proposed**, written with the 5.3 port and waiting for the maintainer's review.

Moodle 5.3 can delete a course asynchronously (`moodlecourse/enablecourseasyncdeletion`, off by
default). `delete_course()` dispatches `before_course_deleted`, then
`helper::action_course_mark_for_deletioninprogress()` sets `visible = 0` and
`deletioninprogress = 1` with `set_field()` - no `course_updated` - and queues
`course_async_deletion`; `course_deleted` fires only when the cron deletes the course
(`public/lib/moodlelib.php:4494-4530`, `public/course/classes/management/helper.php:702-724`).
Meanwhile `require_login()` refuses the course (`deletingcourseasynchronously_exception`). The
`coursemeta` entry, which nothing invalidates in that window, would keep it listed in tier 3.

Decision: the entry carries `deletioninprogress` (nullable in `{course}`, 0 when null), and the
plugin listens to `before_course_deleted` and drops the cached entry, now and again at the end
of the request (`course_meta::forget_until_marked()`, a `core_shutdown_manager` function). The
hook runs before the effect and the hook manager has no try/catch, so a later listener of another
plugin can abort `delete_course()` with the course still live: a rewrite to `visible = 0`,
`deletioninprogress = 1` (an earlier draft) has no TTL and would hide a live course from everyone
until a purge. Deciding from the recorded fact, a refill after the request reads the two columns
as the database finally holds them, marked if the deletion went ahead, live if it was aborted;
the second delete drops anything a request in between refilled. Readers leave a
marked course out for everyone, the holder of `viewhiddencourses` included: tier 3 through
`course_meta::is_being_deleted()`, tier 1 through `COALESCE(c.deletioninprogress, 0) = 0` in
`attention::visible_sql()`. The calendar strip's course set already requires `c.visible = 1`.
The per-user layers are still never invalidated from course events; the `calendarstrip` entry
keeps the course for at most its 30 minutes, as for any course change.

Pinned by `explore_test::test_a_course_queued_for_deletion_leaves_tier_3_at_once`,
`…_is_left_out_for_a_hidden_course_viewer`, `attention_test::test_a_course_queued_for_deletion_leaves_tier_1_for_a_hidden_course_viewer`
and `hook_callbacks_test::test_queuing_a_deletion_drops_the_course_entry` and its three siblings, with the gates
`deletion_hook_forget`, `deletion_forget_now`, `deletion_forget_shutdown`, `explore_deleting` and `attention_not_deleting`.

## Amendment (2026-10-15): localised text in a cache

None of the four layers above stores localised text (raw names, ids and numbers; the formatting
happens at read time), so none is keyed by language. A cache that does store it, as the
`calendarstrip` entry does (ADR-014 decision 8), must record `current_language()` and treat
another language as a miss.

## Amendment (2026-11-13): the access and completion deletes go in batches

The maintainer decided on 2026-11-13. Since every observer runs after the commit (`'internal' => false`),
`observer::access_changed()` (role assigned or unassigned, user enrolment updated or deleted, group member added
or removed, cohort member added or removed) deleted the user's `calendarstrip` and `news` entries per event, and
`observer::completion_updated()` one `details` entry. All three definitions have a TTL, so on Redis each delete
is two commands (the hash field and the TTL set's member): a cohort sync or a CSV enrolment of 10,000 users sent
40,000 to 120,000 commands while it waited.

**Decision.** The two observers hand their keys to `classes/local/pending_deletes.php`, which sends them as one
`delete_many` per definition, through the wrappers (`calendar_cache::delete_many()`, `news_cache::delete_many()`,
`details::delete_keys()`):
- when 200 entries are pending (`BOUND`: two hundredfold fewer commands for a large sync, a batch of a few
  kilobytes of keys, and a burst waiting well under a second; a larger bound gains little and widens the window);
- at the end of the request, through `\core_shutdown_manager::register_function()`, registered once per
  instance; core runs it after an uncaught exception too;
- at the next event once the oldest pending delete has waited more than 5 seconds (`WAIT`), in any process. In
  CLI the end of the request may be minutes away: cron runs task after task in one process and keeps it alive
  between runs. Core 5.3 dispatches no hook and triggers no event when a scheduled or adhoc task ends (the one
  task hook, `after_failed_task_max_delay`, fires on exhaustion only, `lib/classes/task/manager.php:1372-1375`),
  so the time bound is the only seam there; a cron container that exits after its run flushes at its shutdown;
- before the same process reads or writes an entry of a pending user: the wrappers' readers
  (`calendar_cache::get()`, `news_cache::get()`, `details::get_many()`) and writers (`calendar_cache::set()` and
  `set_day()`, `news_cache::set()`, `details::set()`) call `pending_deletes::before_access()` first, two lookups
  in memory when nothing is pending for that user. A web request that enrols the current user and then renders
  their strip never reads the dropped entry, a value computed after the event is never dropped by the later
  batch, and neither holds less for a task that reads or writes entries after changing access: within the
  process the order is the one immediate deletes had. This was chosen over keeping immediate deletes for the
  current `$USER`, which a CLI process has not.
A delete that throws keeps its keys pending, so the next flush (at the latest the shutdown's) sends them again.
`user_deleted` is not batched: an account's entries go at once.

**Staleness added**, for a reader in another process on any node: the dropped entry may be served until this
process sends the batch, at most 5 seconds after its oldest delete when another event follows, else until the
request ends or the CLI process does (a cron's keepalive, three minutes by default). The entries' own TTLs
still bound it (30 minutes for `calendarstrip` and `news`, one hour for `details`), and a `calendarstrip` entry
is checked against the inventory stamp and the group set whenever a new day opens (`strip::revalidated()`).

**Note (2026-12-06): how long a cron process can hold pending deletes.** The 2026-12-06 audit's finding F-06 was
answered here, with no code change. "A cron's keepalive, three minutes by default" is not an upper bound on the
process: `cron_keepalive` (3 minutes by default, capped at 15 minutes, `lib/classes/cron.php`) only stops the
runner from starting another round, and a single long task is not interrupted, so the process can outlive it by the
length of that task. What it does at the end: on SIGTERM or SIGINT core's signal handler lets the shutdown
functions run when `pcntl` is loaded, so the flush happens; on SIGKILL or a kernel out-of-memory kill nothing runs
and the queued deletes are lost. The bound that always holds is therefore the entries' own TTL (30 minutes for
`calendarstrip` and `news`, one hour for `details`). A site that wants the bound to be the process runs cron with
`--keep-alive=0` (one round per process, as the fleet's own mini cluster does), which makes the end of the process
the end of each cron run. No code changed because core has no seam for "a task ended" (see above), and a timer that
flushed in the middle of a long task would send Redis commands from a signal or tick handler while the same
connection may be inside another command, which is unsafe.

**Cluster.** The pending set is node-local, per-process state, held by core's DI container (`\core\di`, so
PHPUnit resets it between tests). That is correct here: it only delays deletes of shared entries that this
process's own events asked for; nothing else reads it and no node decides anything from it.

Pinned by `tests/local/pending_deletes_test.php` (the deletes counted at the class's `delete()` seam through a
recorder put in the DI container: many events send one delete per definition, the bound, the wait, the shutdown
after an exception, a failed delete kept, every reader and writer sending the batch first and a reader of
another user sending nothing) and by `observer_test`, whose access case now reads the entries through their readers and checks
the raw definition first (batched) and after (sent), and whose two account-deletion cases read the raw
definition (immediate). Gates `observer_access_batched`, `observer_completion_batched`,
`observer_user_deleted_immediate`, `pending_bound`, `pending_wait`, `pending_shutdown`, `pending_keep_on_failure`,
`pending_reader_scope`, `pending_read_strip`, `pending_read_news`, `pending_read_details`, `pending_write_strip`,
`pending_write_day`, `pending_write_news`, `pending_write_details`; `sec_obs_access_strip`
and `sec_obs_access_news` re-pointed at the batch.

## Amendment (2026-11-14): a pre-commit read must not refill the shared course layers

**Status: Accepted** (2026-11-14; proposed the same day and accepted by the maintainer as written).

**Measurement.** On a two-node cluster (one 5.3 site, Redis MUC, no stickiness) a category was hidden on one node
while twelve reader threads called `get_attention` on the other: 18 of 40 hides left one to three stale
`coursemeta` entries (`visible = 1`), all still there 60 seconds after the readers stopped, and a learner then saw
the hidden course in *All courses* through the second node. `get_inventory` alone left none in 40.

**Cause.** `cards::build()` stored `coursemeta` from the rows tier 1's statements had read, on every call, and the
calendar strip did the same for its kept courses. A request that read its rows before the hide committed stored
them after the observer's delete, and the definition has no TTL. Tier 3, card details, the day card and the news
line then decided visibility from that entry. The after-commit observers of the second amendment close the
window only for readers that fill on a miss.

**Why "write only on a miss" alone does not close it.** Checked after the statement, just before the store, the
entry is absent exactly because the observer deleted it, so the stale store goes ahead. Checked before the
statement, the writer shrinks to the window of a miss-then-fill reader (`course_meta::get_many()`) that missed
before the hide and stored after the delete: smaller, still open, and without a TTL still permanent.

**Decision.**
1. Tier 1 stores nothing in `coursemeta`: `cards::build()` builds its entries from the rows with
   `course_meta::entry_from_row()`. It costs one Redis write less and no database read; later readers fill on
   their own miss.
2. The calendar strip stores only the entries that were absent before its statement
   (`course_meta::absent()`, one cache read, no database read), so the day card keeps the saving the strip's
   write gave it.
3. `coursemeta`, `categorymeta` and `coursefields` get `'ttl' => 600`, the catalogue's `MAX_AGE`. On Redis core
   wraps the value (the store has no native TTL), so a read is still one HMGET and a write adds a sorted-set
   member. Static acceleration holds the unwrapped value and checks no TTL: the bound does not apply inside a
   long-lived process.

**Left open, on purpose.** A reader that missed before the hide (an entry absent after a purge, an earlier edit
or an expiry) and stores after the observer's delete can still leave a stale entry, for at most 600 seconds. The
same shape exists on `course_updated` (rename, move) and for core write paths that raise no event.

**Considered and not built.** A per-course generation key: the observer writes a new token per course instead of
only deleting, `get_many()` reads entries and tokens in its one HMGET and stores entries tagged with the token it
saw before its statement, and a tag different from the current token counts as a miss. That closes the window
for fills exactly, at about fifty lines in `course_meta.php` and the observer, a doubled HMGET and tokens that
never expire. Not worth it while the residue is rare and bounded.

**Amends** the Layer 1 table (`Invalidation`: "No TTL" is now a 600-second TTL, and tier 1 no longer writes the
layer) and the first-paint accounting (`coursemeta::set_many()` from rows 1-3: tier 1 stores nothing; the
entries come from the rows).

## Amendment (2026-12-23): core's dated tasks

`show_started_courses_task` and `hide_ended_courses_task` write `course.visible` with `set_field()` and raise
`course_started` or `course_ended` alone. No observer read them, so `coursemeta` kept the old visibility until its
10-minute TTL, and the open catalogue until its own `until`. Both events now delete the course's `coursemeta` key and
the catalogue (`observer::course_dated()`), and no per-user entry. Pinned by
`observer_test::test_a_course_shown_or_hidden_by_its_date_drops_its_entry` through the two tasks.

## Amendment (2026-12-23): a drop a running request cannot undo (family audit, S31)

`observer::access_changed()` deletes the user's `calendarstrip` and `news` entries. A request of that user already
running, on any node, held the entry it had read, or was building one from what it had read, and stored it after the
delete: the day it opened (`calendar_cache::set_day()`), the completion of a counted entry, Up next's pruning, or the
build itself. The entry was then served for the rest of its 30 minutes, with the sets and the opened days of the
access just lost. (A day asks the enrolment stamp and the groups again; a role or a cohort nothing asked again.)

**Decision.** `classes/local/user_generation.php`: a build writes a random mark of its own before it reads anything
(`begin()`) and records it in the entry (`gen`, beside `capgen`); the wrappers' `get()` serves an entry only while that
very mark is stored; a drop deletes the mark with the entry. The cache API has no conditional write, so nothing stops
the late store; it is refused when read, on every node. `user_deleted` goes the same way, and leaves nothing of the
account in either definition.

**An absent mark matches nothing.** The first draft had the drop write the mark and read an absent one as "nothing was
dropped", counting on the mark to outlive the entries by its TTL. It does not on Redis: the store declares no native
TTL, so core wraps the value with an expiry counted from `cache::now()`, which is fixed at the first cache call of the
process, and a sync or cron worker older than 30 minutes wrote a mark that had expired at birth. A purge between the drop
and the late store lost it as well. A mark that is never written twice and never assumed turns each of those (a lapse, a
purge, an eviction, core's delete of an expired key another node has just rewritten) into one build.

**Two builds of one user at once.** The later mark stands and the other build's entry is a miss, whichever stores last;
each request still gets the answer it built. The next build has no rival and is kept.

**Cost.** The mark lives in the entry's own definition, under `<userid>_gen`, and `get()` reads both keys with one
`get_many()`: one HMGET on Redis, where it was one HGET, and no database read. A build adds one cache write. A batch of
drops is still one `delete_many()` per definition, of two keys a user.

**Left open, on purpose.** The window of the pending batch itself (amendment of 2026-11-13) is unchanged. A build
writes its mark after the request loaded `$USER->access`, so a role changed between the two is not seen by that
build, as with `capgen`; that gap is the start of one request. `details` keeps the same shape (a progress computed
before a completion and stored after its delete), for at most its hour: it shows a percentage, not what a user may see.
`coursemeta` keeps its own answer (amendment of 2026-11-14).

Pinned by `tests/local/user_generation_test.php` (the worker's clock included, on core's store without a TTL of its
own); gates `usergen_*`.
