# Changelog

All notable changes to this project will be documented in this file.

The format is based on [Keep a Changelog](https://keepachangelog.com/en/1.1.0/).

Each Moodle version has a branch of its own, and each branch numbers its versions in the
namespace of its Moodle version: `main` (identical to `MOODLE_503_STABLE`) is Moodle 5.3,
`20261005XX`; `MOODLE_502_STABLE` is Moodle 5.2, `20260420XX`. Releases are named
`v<Moodle version>.0.<N>`, counted per branch (up to v5.2-r6 and v5.3-r6, `v<Moodle version>-r<N>`).
The design behind each feature is in [`docs/adr/`](docs/adr/README.md) and the measurements in
[`docs/perf/`](docs/perf/).

## Unreleased (2026100566)

### Fixed

- **The filter bar is the family's kit 2026100508** (2026100566). A menu, a panel or a download whose button goes away or is held
  while it is open is closed: it took the page's next Escape and came back open by itself. A filter whose values all list
  nothing says so, instead of an empty panel. On a phone a panel left open inside a dialogue opens in it and not behind
  it, and in a narrow column a menu keeps to the column. A menu's link leads to web addresses alone, and one that is off
  leads nowhere and says why. The search no longer stays open for good after a press the page never saw end.
  An open panel or menu ends inside the window, a press outside gives the keyboard back to the button it came from, and `/`
  pressed in a dialogue opens no search behind it.

## Unreleased (2026100565)

### Changed

- **The filter bar of *All courses* is the one the Dimensions family shares** (ADR-031), a generated copy of its source.
  What is filtered, how it is counted and what is remembered do not change. What a learner sees:
  - each course field starts with **Any**, the way to release it, and a field of more than eight values is a list with a
    search of its own;
  - a chip names its field ("Delivery: Online"), the star in force has a chip too, and "Clear all" releases it with the
    others;
  - on a wide bar the count says what it counts ("38 courses");
  - in the full list, a search of a single letter offers its suggestions.
- In paged mode, a press on what is already chosen asks the server for nothing.

### Fixed

- In paged mode, the reason *No grouping* is not available is drawn as a quiet note, and the choice looks off.

## Unreleased (2026100564)

### Fixed

- **An assignment's cut-off date in the calendar strip is the viewer's own** (ADR-014 amendment 22). A deadline that
  passes while the strip or a day is cached was judged by the assignment's date alone. For up to 30 minutes, work that a
  user or group override, or an extension, keeps open left the strip, and work an override had closed stayed as late.
  The date a late item shows on its card is the viewer's too.
- **The calendar strip works on a site that uninstalled the assignment module.** The strip, its days and Up next
  stopped with a database error there.
- **All courses says "Connection lost" only when the connection was.** A search, or a page of a group, that the server
  answered with an error now says that the courses could not be loaded.

## Unreleased (2026100562)

### Fixed

- **An event added in Moodle's own calendar appears in the calendar strip** (ADR-014 amendment 21): personal, group,
  course, category and site events saved with "New event", or moved to another day there. Core stores them with a
  module name of `0`, which the strip read as an activity that no longer exists, so they were missing from the
  counts, the closed strip's line, Up next and the teaching day cards, though the learning day card listed them.

## Unreleased (2026100561)

### Security

- **A calendar or open-courses entry dropped when a user's access changes stays dropped** (ADR-001, amendment of
  2026-12-23). A request of that user already running could store the entry it had read before the change, and it was
  served for up to 30 minutes. Each entry now names the build that made it by a mark a drop takes away, and an entry
  whose mark is gone is a miss on every node. A hit still costs the cache one read.

### Fixed

- **An event of several days is counted on every day it covers** (ADR-014 amendment 20), one that started before the
  strip's first day included, as its day card already listed it. The closed strip counts it once in each period. The
  teaching day card and the teaching Up next list an event still on that started on an earlier day, as the learning
  ones did.
- **An event longer than a day is in Up next on the day it starts only** (ADR-016), in both views. A term-long event
  held its first row, and made every page view ask the server, until it ended. Its row says the date it ends on
  ("Now · until 28 December"); any later day used to be called "tomorrow".
- **Days are whole where the clock changes at midnight.** Where it skips it (Cairo, Santiago) an event just after the
  next midnight was listed a day early, and the strip and the open-for-enrolment band reached an hour too far; where it
  repeats it (the Azores, Havana) today, or a strip or band beginning that day, lost its first hour.
- **Enter in the course search with no suggestion highlighted no longer throws.** Core's own combobox handler drove
  the field beside the block's; it now leaves it alone. The way it is told to passes the accessibility checker Moodle
  ships.

## Unreleased (2026100560)

### Fixed

- **The first click after a search in All courses is no longer lost.** Pressing a course, or the Archived heading,
  with the search field open folded the field at once and brought its chip in above the list, so the list moved
  before the button was released and the click reached nothing. The field now folds as the click arrives, for a
  mouse and for a finger; the same holds for a press on the bar's own buttons with the field empty. Leaving the
  field with Tab still folds it at once.

## Unreleased (2026100559)

### Security

- **All courses never names a category withheld from the viewer** (ADR-004, amendment of 2026-12-23). A learner with
  a course below a hidden or unlisted top category read that category's name as the group's heading. The group is
  now the course's own category, the name core prints on the course's card, in full mode, paged mode and search.
- **A calendar day opened before an enrolment method was disabled no longer lists the course's events**
  (ADR-014 amendment 19). Disabling a method names no user, so the stored day was served until its 30 minutes
  ran out. A reopened day now checks the enrolment stamp and the groups first, as a new one does: 4 reads, from 2.
  Above `inventory_max` courses, any course visit since then builds it again.

### Fixed

- **A deadline that passed earlier today is late on its card**, with its cut-off date, as the strip already counted
  it. The card said "Due soon" until midnight. A deadline that passes while the strip or a day is cached is late at
  once on both, or gone where the activity closed, with nothing rebuilt.
- **A failed search says so.** With more than `inventory_max` courses, a first search that failed left the groups
  on screen as if nothing had been typed, and a later one kept the older results under the notice. The notice with
  Try again now stands alone in their place, and a retry that succeeds puts the keyboard on the first result.
- **Releasing a star while only favourites are shown keeps the keyboard in the list**: it goes to the star of the
  next course, not to the top of the page. The archive control no longer drops it when a write fails.
- **Announcements are more reliably read**: the two live regions are in the page from the first render and only their
  text is replaced.
- **Each star is named by its course** ("Favourite: Algebra") and its name no longer changes when it is pressed.
  The strings `addtofavourites` and `removefromfavourites` are gone; `favouritecourse` is new.
- **A course shown or hidden by core's dated tasks is seen at once** (`course_started`, `course_ended`), not up to
  ten minutes later.
- **The cache notice on the settings page names all nine caches**; `catalogue` and `news` were missing.

### Changed

- The tests that need `enrol_apply`, `enrol_conditional`, `block_feedback_tracker` or Boost Union run in the local
  gate (`.mdl-ci.yml`); they skipped everywhere but on a stack.
- A test lists every page and service from the tree and fails for one without its login gate.
- The CI workflow asks for a read-only token.

## Unreleased (2026100558)

### Fixed

- **Names are plain text on a site that has switched off "Remove HTML tags from all activity names"**
  (`formatstringstriptags`). There `format_string()` returns HTML even with escaping off, so "R&D" was drawn as
  "R&amp;D", and an event named after an activity with a tag made `get_day` or `get_soon` fail. Course, category
  and event names, filter labels and calendar notes are formatted by the new `local\plaintext` helper, held by a
  test that scans the plugin. Nothing changes with the setting on. No database changes.

## Unreleased (2026100557)

### Security

- **The strip's past counts no override of a course outside the learning set** (audit round 3, 2026-12-07, N-01;
  ADR-014 amendment 18). Core stores a learner's own override (a quiz's or a lesson's dates, an assignment's
  extension) with no course and finds it by the user, whatever courses were asked. So `strip::past()` counted
  the override as late or done work and named its course in the day, for a hidden course the learner may view
  or any course the strip leaves out. The past now keeps an event only of the site or of a course it was asked
  for, the rule a day's events already follow. No read is added.

## Unreleased (2026100556)

### Security

- **A long process moves the capability generation for every later role change** (re-audit 2026-12-07, R-01;
  ADR-014 amendment 17). The generation was written once per process. A cron run with keepalive, or a sync
  script, wrote it at its first role change and never again until it ended, so entries built under that token
  outlived a later revocation. A change now writes unless the process wrote less than a second ago (core's
  clock), and a role save still writes once. The write at the process's end is kept, registered once.
- **Opening a counted strip adds nothing of a course hidden since the count** (R-02). Completing a counted-only
  entry counted the deferred grading work and the past work of a course hidden between `get_strip_counts` and
  `get_strip`. Both now ask the stored days' rule (`strip::visible_courses()`). The completion budget is
  unchanged.
- **A stored day drops the events of a category no longer listable to the viewer** (R-02). A category event has
  no course, so a day opened before its category was hidden, or before the viewer lost
  `moodle/category:viewcourselist` there, kept listing it for up to 30 minutes. The day now records each
  category event's category in a member that never leaves the server. A reopened day asks
  `category_meta::lists_courses()` again, the rule of the strip's build and of the open-courses line, and
  still costs two reads.
- **The shell's props carry no raw `<`, `>`, `&`, `'` or `"` inside a value** (R-03). The block's JSON is
  encoded with `JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT`. Core's react helper already
  re-encodes it, so this is defence in depth. An encoding failure still never takes the Dashboard down.
- **`session.php` refuses a site administrator** (R-03), as its comment promised. Before, a `demo.*` account
  holding the role was signed in. The tool ships in no release package.

## Unreleased (2026100555)

### Security

- **The calendar strip refuses its entry once an enrolment ends or starts** (external audit 2026-12-06,
  F-01; ADR-014 amendment 16). An enrolment's end date passing writes no row, so a day stored before it kept
  naming the course's events for up to 30 minutes. The entry now stores `until`, the next start or end of one
  of the viewer's enrolments, and is refused from that instant.
- **A course hidden since the strip was built leaves every day and Up next** (F-01). A learning day, a
  stored day and Up next keep only the events of a course visible now and not being deleted
  (`strip::visible_courses()`). Counts and course ids of such a course remain until the entry's TTL; they
  carry no name.
- **A role override or definition change refuses the strip and open-courses entries** (F-02; ADR-014
  amendment 16, ADR-017 amendment 3). `capability_assigned`, `capability_unassigned` and `role_deleted`
  move a site-wide generation (`capgeneration` in the plugin's configuration), which both entries carry and
  check. It is written at most once per request and again at shutdown, never during install or upgrade.
- **A category event needs the category listable to the viewer** (F-03). Core's calendar lists a
  category's events to a member of any course below it. The strip now asks the same rule as the
  open-courses line, `category_meta::lists_courses()` (visible or `viewhiddencategories`, and
  `viewcourselist`, core's `can_view_category()`), one function for both.
- **A malformed crest no longer takes the first paint with it** (F-07). A course or category crest a listener
  answers as an object, or with an `alt` that is not a string, reached the crest loops outside the dispatch's
  catch and threw, failing `get_attention`, `get_card_details` and `get_news` for everyone. Such a crest is
  skipped (`theme_badges::clean_crest()`, shared by both loops) and the others are kept.
- **Up next is never hidden under a sign-in of 0** (F-07), as the open-courses line already refused.
- **The screenshot tools run only on a development site** (F-05). `seed_demo.php` and `session.php` refuse
  unless debugging is Developer; the seeder writes the demo credentials to the dataroot with mode 0600, never
  beside itself under the web root; `session.php` signs in `demo.*` accounts only. They are not in the release
  package (`/docs` is export-ignored).
- **ADR-001 records how long a cron process can hold queued cache deletes** (F-06): past `cron_keepalive` while
  one task runs, and lost on a SIGKILL or an OOM kill, so the entries' TTL is the bound; run cron with
  `--keep-alive=0`. No code changed. `.mdlshield/context.md` describes the 5.3 plugin (F-08).

### Documentation

- **ADR-030's last two questions answered** (2026-12-06). Tier 1 shows no locked card beyond the *Explore all*
  line. The open-courses line offers a course of a program only when it has another open enrolment method and the
  viewer is in no program that holds it, which is the line as built: the program's suspended row excludes the course
  for its learners. `news_test::test_a_course_of_the_viewers_program_is_not_offered` pins it.

### Fixed

- **A learner whose other courses all fit tier 1 can reach the courses a program holds back** (ADR-030 amendment 1).
  Tier 1 drew the *Explore all* card only for active courses left over or for the Hidden and Archived groups, so a
  learner with one released step and the rest locked had no way into tier 3. `get_attention` now counts the visible,
  unarchived courses the provider calls locked (`counts.locked`, read from the program rows the situations statement
  already brings, so only a program learner pays the provider's statements) and the card is drawn for them with a
  line of its own, "N not yet released" / "N a liberar".

### Added

- **Courses locked in a program** (ADR-030). A course a program (tool_muprog) still holds back is listed in tier 3
  with the *Not yet released* status label and the date it opens, or "after the previous step", and leads to the page
  that takes the learner to their program. A **Programs** scope lists every course of the viewer's programs, locked or
  released (a released one opens the course), and is drawn only for a viewer who has one. Compass asks `local_unlistedcourses` (now 2026100517 or later)
  for the current user's programs on every request, never caches the answer, and prints no program name.
- A course a program releases is **new from the release**: an enrolment row on a program's method counts from its last
  change, not from the allocation, in New, the counts and dormancy (tiers 1 and 3).

Four new strings (`chip_programs`, `state_locked`, `lockedmeta_step`, `lockedmeta_until`); the inventory cache's rows
gain a field, emptied by the upgrade's cache purge. No schema change. tool_muprog stays optional.

### Changed

- The block's link-style buttons ("Show more", the strip's "See all", Up next's and the retry notice's links, the star
  and the archive icon) and the filter line's "Clear all" carry no underline, at rest or under the pointer, in light and
  dark mode (fleet design system D175, D176): the pointer changes their ink instead. The dark-mode card title rules
  outweigh core's underline of 2026-12-03 again. No schema change and no new string.
- Release zips and GitHub downloads now carry `lang/pt_br`, with every other language in the
  repository: many sites install straight from GitHub. The package for the Moodle plugins
  directory stays English-only and is built apart.

The open-courses line (ADR-017, amendment 2) counts a course whose only route is an `enrol_conditional` instance for a viewer who meets its conditions: `catalogue::ROUTE_METHODS` gains `conditional`, the shared prefilter stays viewer-independent and `local_unlistedcourses` judges the conditions per viewer. A condition that flips without a role, enrolment, group or cohort event can leave a viewer's 30-minute `news` entry stale until it expires. No schema change, no new string.

The filter bar's Filters button draws the funnel, core's `i/filter` (Font Awesome `fa-filter`), in place of the sliders (fleet design system D107). The plugin's own `block_compass:sliders` icon is gone from `block_compass_get_fontawesome_icon_map()`. No schema change and no new string.

## v5.3-r6 (2026100550) - 2026-11-18

Sixth release for Moodle 5.3, from `main`, `MATURITY_BETA`. Its headline is a card's progress computed for the one
learner by core's own rule, at a small fraction of its former cost on large courses (ADR-027). It also gives the
course card a kind's icon, a watermark and an event's date (ADR-029), and fixes the two findings of an MDL Shield
review. No schema change and no upgrade step of the block's own: one new setting, five new strings.

### Progress, judged for the one learner

When a card's progress is not cached (its one-hour entry expired, or the learner has just completed an activity),
Compass computed it with core's `get_course_progress_percentage()`. Since Moodle 5.1, that function checks each
restricted activity through core's filter for lists of users, which reads every member of each group and every
holder of the exemption capabilities, once per restricted activity, even when the list holds one learner. Compass
now follows core's rule step by step with core's own calls and answers those restrictions for the one learner
alone; every other condition, third-party ones included, still goes through its own filter. Measured on a course of
100,000 learners (medians of five, warm caches):

| | Before | After |
|---|---:|---:|
| One progress computation | 442 ms, 467 queries, 50.6 MB | 34 ms, 147 queries, 0.3 MB |
| The same, every section restricted to "any group" | 3,951 ms, 785 queries | 43 ms, 165 queries |
| A learner's 12 cards after their entries expired | 991 ms, 1,346 queries | 171 ms, 162 queries |

The percentage is meant to be exactly core's, and three things hold it there:

- **An oracle.** A test builds a course covering every case of core's rule (groups, groupings and profile
  conditions, AND, OR and NOT trees, restricted sections and subsections, hidden and stealth activities, the
  exemption capabilities, completion or availability turned off) and checks, for every learner, that Compass gives
  core's answer. It runs on every PHP version and database the plugin supports.
- **A fingerprint of core.** The 23 core functions the rule mirrors are recorded as audited against 5.3.1. A test
  fails the release build as soon as core changes any of them, and `docs/core-parity.md` holds the audit that
  follows.
- **A way back.** *Progress calculation* (`block_compass/progress_source`) switches to *Moodle core*'s own
  function, with no deploy.

**Please compare, and report any difference.** The oracle proves the two answers equal on its own matrix, and a
site's courses can combine restrictions in ways no matrix foresees. After upgrading, open a few courses whose
activities are restricted by group, grouping or user profile, and compare a learner's percentage on the Compass
card with the progress Moodle's *My courses* page shows the same learner. Allow for the card's cache: an entry is
recomputed within the hour, and at once after the learner's own completion. If the two differ:

1. Set *Progress calculation* to *Moodle core*, then purge the caches so that every card is recomputed.
2. Open an issue at https://github.com/uaiblaine/moodle-block_compass/issues with the Moodle version (with its
   point release), the course's completion settings, the restrictions of the activities involved, and both
   percentages.

### Changed

- **Progress is judged for the one learner, by core's rule** (ADR-027; 2026100548), as described above. The
  `details` cache keeps its key, its one-hour TTL and its invalidation on the learner's completion.

### Added

- **The course card shows a kind's icon, a watermark and an event's date** (ADR-029; 2026100550). The
  `course_kinds` hook's `add_kind()` takes two optional arguments, the kind's Font Awesome icon and whether the kind
  is dated, so any theme or plugin that answers it decides how its kinds look; the block names none. Explore's cards
  and list rows draw the icon before the kind's word; a cover with no image draws the kind's icon as a watermark (the
  block's own graduation cap for an ordinary course); and a course of a dated kind states its start date, or its
  start and end, as the card's facts line. The dates come with the course data the block already caches, so no
  request reads more. The README's *Course kinds: icons and dates from any theme or plugin* explains the hook.
- **`block_compass/progress_source`** (*Progress calculation*; 2026100548): *Compass, for each learner* (the default)
  or *Moodle core*. Four strings.
- **A fingerprint of the core code the progress rule mirrors** (`tests/fixtures/core_parity.json`, 23 functions
  audited against 5.3.1) and its test, which names what core changed; `cli/core_parity.php` compares any core tree
  with it.

### Fixed

- **Tier 1 lists visible courses only, for every viewer** (ADR-028; 2026100549). A holder of
  `moodle/course:viewhiddencourses` at the system context saw their hidden courses in the strips and the counts, even
  where a prohibit at the course or its category removed them from *All courses*, and a hidden course was counted
  twice on the ghost, in "+N" and in *N hidden*. A hidden course is now in *Hidden* alone and counted once, as tier 3
  and the cards' details already decided it per course. From an MDL Shield review (BAIXA-01).
- **A teaching day names an event without an activity in that event's own context** (2026100549). A category, site
  or personal event was formatted in the system context on the calendar's teaching side, so a filter enabled at the
  category or the user context was not applied, where core's event exporter on the learning side applies it. It now
  follows core's rule: the category's context, the course's (the site course for a site event), the owner's user
  context. From the same review (BAIXA-02).

## v5.2-r6 (2026042046) - 2026-11-18

Sixth release for Moodle 5.2, on the `MOODLE_502_STABLE` branch, `MATURITY_BETA`. It carries every change of v5.3-r6
(2026042044 to 2026042046 on this branch; 2026100548 to 2026100550 there): a card's progress judged for the one
learner by core's rule, the kind's icon, the cover's watermark and an event's date, and the two fixes of the MDL
Shield review. No schema change and no upgrade step of the block's own; the same setting and strings as on 5.3. It
needs `local_unlistedcourses` 2026042003 or later from that plugin's `MOODLE_502_STABLE` branch, as v5.2-r5 did.

### Changed

- **Progress is judged for the one learner, by core's rule** (ADR-027; 2026042045). The full description, the
  measurements and the request to compare and report any difference are in v5.3-r6's section; they hold on 5.2 as
  written, with the same oracle on every leg of this branch.

### Added

- **The additions of v5.3-r6**: the kind's icon, the cover's watermark and an event's date (2026042046); the
  *Progress calculation* setting; the fingerprint of the core code the rule mirrors, audited here against 5.2.5.

### Fixed

- **The fixes of v5.3-r6** (2026042044): tier 1 lists visible courses only, for every viewer; a teaching day names
  an event without an activity in that event's own context.

## v5.3-r5 (2026100547) - 2026-11-15

Fifth release for Moodle 5.3, from `main`, `MATURITY_BETA`. It brings the fleet's course card to the strips and to
*All courses* (ADR-020), a *Hidden* group and the course's kind in *All courses* (ADR-021), a way into *All courses*
from a ghost that counts nothing (ADR-022), and the fleet Design System: the colour tokens, the compact filter bar
(ADR-023), the menus, the filter panel and the containers (ADR-024), Organise's *Group by* and *Sort by*
(ADR-025), and a list view whose rows are all two lines high (ADR-026). It also carries the fixes of the audit of 2026-11-13, security among them, and a smaller package. No
schema change, no new setting and no upgrade step of the block's own: the version moves because every event
observer now runs after the commit and three shared cache definitions gain a 10-minute TTL, and core's upgrade
purges the caches. Fifteen new strings, five removed (`allcourses` becomes `allcourses_title`); a toolbar preference
stored before is read as it showed.

### Changed

- **Every row of the list view is two lines, of one height** (ADR-026; 2026100547). A row of *All courses* in the
  List view was a line that wrapped wherever its parts ran out of room, so rows of one list were 58, 72 or 92 px
  tall and a completed row's controls fell under its image. Every row is now 64 px at every width: the image spans
  both lines at its start; the first line is the course's name, on one line with an ellipsis and the whole name in
  its tooltip, and the star and the archive control at its end; the second line holds, in this order, the kind and
  *New* chips, the state label, *Hidden from students*, one crest, the date, the progress bar and the teacher's "No
  completion configured", and never wraps: the date gives way first with an ellipsis, then the bar narrows, then the
  chips, and past that the line is cut at its end. A row shows the first of the course's crests only, with no
  "+N"; the cards keep all of theirs. A completed row shows *Completed* and keeps no room for a bar; while a row's
  details are loading, a placeholder stands in the bar's place and nothing on the row moves when they arrive. A row
  without the image (Boost Union's setting) and a row without controls (an application awaiting approval) keep the
  same two lines. The chips are no longer part of the name's link, which a screen reader now names by the course
  alone. No string, service or preference changes.

- **The category index lists the Archived group** (2026100546). Grouped by category, the index beside the groups
  ends with a link to *Archived* when the viewer has archived courses; the link opens the group and is marked as
  the page reaches it, like a category's. Dormant and Hidden stay out of the index.

- **Comments and the README follow the audit of 2026-11-15** (2026100545). No behaviour change: comments, the README's
  captions and wording, and the rebuilt `js/esm/build` that carries the source comments.

- **Organise groups and sorts as two choices, and the bar's icon buttons name themselves quickly** (ADR-025;
  2026100544). The Organise menu has two sections, *Group by* (Category, No grouping) and, after a
  separator, *Sort by* (Name, Most recent), each a radio group with an icon and a tick on the chosen item; choosing
  in one never changes the other. The grouped list sorted by most recent is new: inside each group the courses
  opened last come first, the never-opened last, ties by name, the groups themselves still by name. A list too
  large to load at once is always grouped: there *No grouping* is drawn disabled with "Not available with this many
  courses" under it, and the viewer's stored grouping is kept for when the list fits again. The remembered toolbar
  (`block_compass_explore`) stores `group` beside `sort`; a value stored before reads as what it showed (By
  category as Category and Name, A–Z as No grouping and Name, Recent as No grouping and Most recent), with no
  upgrade step. The star, Filters, Organise, View, the search and its eraser show the block's own tooltip after
  100 ms instead of the browser's `title`: never while that button's menu or panel is open, never on a touch
  screen, and dismissed by Escape; the calendar's switch and Up next's hide draw the same component (`Tip.tsx`).
  New strings: `organise_groupby`, `organise_group_category`, `organise_group_none`, `organise_group_none_paged`,
  `organise_sortby`, `organise_sort_name`, `organise_sort_recent`; removed: `sortby`, `sort_category`, `sort_name`,
  `sort_recent`. No service or SQL changes.
- **The filter panel, the tooltips, the category index and the section titles are refined** (2026100543). A
  filter panel group's label is on a line of its own above its options at every width. The icon tooltips (the
  calendar's view switch and Up next's hide) show after 100 ms instead of 250 ms. The category index beside the
  groups names no count, gives each link more room (8 by 12 px, wrapping when long), and marks the group the page is
  at with the brand's tint and `aria-current="true"`, following the scroll through one IntersectionObserver; a
  click marks its link at once and still opens the group. "All courses" names no count (the `allcourses` string is
  now `allcourses_title`, with no placeholder); the bar, the scopes and the groups keep theirs. Continue where you
  left off, New enrolments, My favourites, All courses and Open enrolments share one title look (1rem, 600, the body
  text), and the sections are 2rem apart. The open-courses close rests on the surface instead of the panel's tint.
  No service or preference changes.
- **The Organise menu, the filter panel, the containers and the feedback follow the fleet Design System** (ADR-024;
  2026100542). Organise opens a menu like View's: its sorts are menu items with an icon and a tick on the
  chosen one, under the "Sort courses" heading, and Tab closes either menu. Each group of the filter panel is a
  labelled radio group of 28 px options at radius 6 px, with one tab stop and the arrow keys choosing, the chosen
  option in the brand tone; a press on the chosen option still releases it. The pill platter is gone. The calendar's
  day card, the open-courses popover, panel and their bottom sheets take the Design System's radii, elevations and
  layers; the open-courses groups and "+N" are rounded rectangles. The calendar's and the open-courses tooltips share
  one look. "No course matches." is the full empty state, with Clear filters while a filter is in force. The
  skeletons pulse slowly unless reduced motion is asked for; the calendar's shimmer is gone. Eyebrow labels are
  0.75rem in the muted ink. New tokens: `neutral-tint`, `neutral-ink`. No string, service or preference changes.
- **Status labels, action buttons, the calendar's segmented control and the counters follow the fleet Design
  System** (2026100541). The enrolment state labels (Access from, Application under review, On the waiting list,
  Completed, Hidden from students) are rounded rectangles at radius 6 px with a 1 px edge from their own tone, no
  longer pills. Filters' Clear filters and Show, the calendar's Today and the open-courses panel's close and See are
  core's buttons with no pill (Today at the default size, the others small); the panel keeps the body colour on its
  outline buttons, whose gray text does not read on its tinted end. The calendar's views and filter switch take the
  filter bar scope's measures: a 40 px inset platter, 32 px cells (36 px under a coarse pointer), the chosen one
  raised in the body text. A group's count in the open-courses panel and a filter option's count are quiet text,
  no longer boxes. Every focus ring outside the filter bar is the Design System's token ring, the course card's
  own on a card surface (a list row's link and every star included). New tokens: `scheduled-edge`,
  `awaiting-edge`, `success-edge`. No string, service or behaviour changes.
- **Tier 3's filter line is the fleet Design System's compact filter bar** (ADR-023; 2026100540). One
  40 px bar (44 px under a coarse pointer): the scope as a segmented control, then the number of courses the list
  shows and a capsule of the star, Filters, Organise and View, then the search in a capsule of its own; the chips
  of the filters in force on a row under it, which wraps instead of scrolling. View is one button with a chevron
  opening a menu of Cards and List. The search is an icon at every width that opens the field in place; Escape,
  or leaving it empty, closes it and gives the keyboard back to the search button, and its eraser clears the text
  and keeps it open. The line folds in two steps instead of four: full, then the scope on a line of its own with
  its cells sharing the width, the field taking the line while the search is open. Filters has no word at any
  width and carries the loud counter. Paged mode shows no result count, as it shows no other count. New tokens:
  `brand-fill`, `on-brand-fill`, `brand-edge`, `motion-fast`, `motion-ease`; the control line's Bootstrap link is
  gray-500 (D45). One new string, `line_view`.
- **The block's colours read the fleet Design System's tokens** (2026100539). Every colour token of `styles.css` is now the
  chain `var(--dimensions-X, var(--bs-Y, literal))`: a theme of the family (theme_dimensions) answers first,
  Bootstrap's property second, so the block is painted as before under Boost. The duplicate names are one
  token each (`ink`, `ink-dim`, `surface-alt`, `surface-inset`, `brand-ink`), no rule reads a `--bs-*`
  property itself any more, and the scale tokens of the Design System (radius, elevation, the focus ring and
  its width) are declared for the component steps that follow. `design_tokens_test` holds the contract.

### Fixed

- **No contradicting empty messages under the special groups.** Tier 1 no longer says "Nothing to show here right now" under a ghost that is drawn for the Hidden or Archived groups alone, and tier 3 no longer says "No course matches." under a Hidden, Archived or Dormant group that holds rows while nothing is typed, starred or filtered.

### Security

- **The cache observers run after the commit.** Every observer of `db/events.php` is now `'internal' => false`:
  core holds the event until the transaction that raised it commits, so a request reading the rows meanwhile can
  no longer store the old state again after the delete, in layers that have no expiry (a category hidden through
  core's category web service or a bulk operation, an enrolment sync).
- **The three JSON preferences have a size cap.** `block_compass_explore`, `block_compass_calendar` and
  `block_compass_tier1` are refused by core's preference route when longer than their reader reads (1 KB, 512 bytes
  and 1 KB, twice the largest value the block writes) or when their reader cannot decode them; core loads a user's
  preferences on every request and stored any length. A longer value stored earlier is ignored and the defaults
  apply.
- **The block's page follows the block type.** While Compass is hidden under *Manage blocks*, its page redirects to
  the Dashboard instead of drawing a shell whose every service refuses.
- **A listener's course kind cannot break the open-courses line.** A noun ending in a bare `<` (`Events < `) was
  trimmed into a value core's return validation refuses, which failed `block_compass_get_news` for every viewer;
  the noun is now cleaned until it is stable. Crest texts were already safe and are now pinned by a test through
  the service.
- **No raw HTML in a day's items.** `block_compass_get_day` and `block_compass_get_soon` no longer return
  `formattedtime`, core's rendered time period, which crossed the services unchecked as `PARAM_RAW` and which the
  client never read.
- **Grading work completed later is asked again.** When the open strip completes counts taken earlier, a deferred
  assignment's context is rebuilt from the course's current category and `mod/assign:grade` is checked again, so a
  course moved out of the grader's reach, or a capability lost, since the count shows no grading work.

### Fixed

- **The read-only sessions check names both ways to turn the flag on.** Its text said the flag could only be set in
  config.php; a configuration row stored with `admin/cli/cfg.php` works as well (measured on a two-node cluster), and
  the check now says so.
- **A hidden course no longer comes back in the shared course layer.** `get_attention` and the calendar strip stored
  `coursemeta` entries from rows they had read themselves, so a request that read before a category hide committed
  stored the old `visible` after the observer's delete, and nothing expired it (18 of 40 hides on a two-node cluster
  under load). `get_attention` now stores nothing there, the strip stores only entries that were absent before its
  statement, and `coursemeta`, `categorymeta` and `coursefields` expire after 10 minutes, which bounds the rare entry
  a request that missed before the change can still store (2026100535).

- **A teacher in no group is shown no grading work in separate groups.** In an assignment in separate groups, a
  grader without access to all groups and in none of the activity's groups was shown every participant's
  submissions waiting, on the strip, in the day card and in the opened strip of a closed count (core's own count,
  for its active group 0), although core's grading page lets that grader grade none of them. Such an assignment
  now counts nothing for that grader, with either grading source (ADR-014, amendment of 2026-11-13). Visible
  groups, activities without groups and graders with access to all groups count as before.
- **The start page option follows the block type.** "Compass" is no longer offered as a start page while the block
  type is hidden under *Manage blocks*, where the page only redirects to the Dashboard (ADR-012, amendment of
  2026-11-13). The check reads core's plugin list cache, not the database.
- **Pointing at a card or resizing the block renders only what it changes** (client audit, 2026-11-13). The block
  keeps in state the brackets its parts branch on (tier 1's column count and the narrow forms of the open-courses
  line and of the calendar strip), not its measured width, so a resize renders it only when one of them moves; the
  strip follows its own row through the observer on its head. The strips, their cards, the open-courses line and
  tier 3 are memoised with props kept between renders, so a card pointed at renders the calendar strip that lights
  its days and nothing else, and a new open day renders only the cards whose outline moves.
- **Icons keep their element across renders.** Every icon drawn from the server's markup (the card star, the archive
  box, a group's chevron, the calendar strip's glyphs, chevrons and arrows, Up next's and the open-courses line's
  icons) goes through `markup()`, one object per string, so React 19 no longer writes its HTML again on each render
  (a rewrite between a press and its release lost the click). A static rule now fails on any site that builds its
  own object.
- **Right-to-left polish.** Tier 3's category index draws its rule and its padding on the inline end, and the
  calendar's day card aligns its text to the start, so both follow a right-to-left language; nothing moves in a
  left-to-right one.
- **Read retries no longer return in step** (ADR-010 decision 12, amended 2026-11-13). Every failed read is still
  asked again twice, after any failure, with the same *Reconnecting…* line; each wait is now 2 s give or take up to
  500 ms, drawn per wait, so reads that failed together no longer come back together in two waves. A Behat site
  waits exactly 2 s.
- **A calendar day item no longer requires `formattedtime`.** The client never read it (the time is written from
  `timestart`), and its type no longer declares it.

- **A course in a hidden category leaves *All courses*.** Hiding a category hides its courses without an event of
  their own, so the course cache kept them visible, with no expiry: an enrolled student went on seeing the name,
  link, image and progress of such a course in *All courses*, in the search and in the card details (the first tier
  was right, and the course itself stayed closed). A category update now drops the cached courses of the category
  and of its subcategories, which also covers a category shown again and one moved under a hidden parent. The
  upgrade purges the entries a site already holds.
- **A completed course is never new.** A course completed without a visit (manual completion, prior learning) no
  longer lands in *New enrolments* or its count, as *Continue* already left it out; a card of *All courses* whose
  progress arrives complete drops its *New* chip. *All courses* applies the rule too: its *New* filter and count leave
  out a completed course, from a completion flag the inventory cache now keeps per enrolment, with two completion
  aggregates in its stamp (ADR-002, amendment of 2026-11-10; no read added). A course completed or reset rebuilds
  the calendar strip's entry when the next day opens, so a completed course leaves its deadlines sooner.
- **No flash on a cover without an image.** The grey hatch is gone: such a cover is the theme colour under the
  overlay (the contract's fallback), which is also the ground of an image still loading, so Boost Union's generated
  image replaces it without a flash.
- **The action button has its own hover.** It sits above the card's stretched link, as the star does.
- **Completed sits apart from Review.** A state pill keeps the progress row's gap from the button below it.

### Changed

- **The release package leaves the development build out**: the `.dev.js` twin of every module and every source map
  (`.gitattributes`, ADR-011 amendment 8). A site in developer debugging mode serves the production file instead, as
  core does whenever the twin is missing.
- **Access and completion changes drop the user's cache entries in batches** (ADR-001, amendment of 2026-11-13).
  A role, enrolment, group or cohort change dropped that user's calendar strip and open-courses entries, and a
  completion their progress entry, one delete per event: two store commands each on Redis, so a sync of 10,000
  users sent tens of thousands while it waited. The deletes are now collected and sent as one delete per cache for
  up to 200 entries, at the end of the request, or after 5 seconds at the next event in a long cron process; a
  read or write of one of those entries in the same request sends them first. Another web node may serve such an entry
  until then, within its own expiry. Deleting an account still drops its entries at once.
- **Opening a new calendar day no longer loads the course list** (ADR-002, amendment of 2026-11-13). The check
  that a cached strip still matches the user's enrolments asked the cached course list for its stamp, which read
  the whole list (about 163 KB for 1,000 enrolments) and rewrote it when stale; it now asks the stamp's own
  statement, the same one read. No read is added and the stamp is unchanged.
- **New enrolments keep their 2 px brand edge**, the card's one variant from before the contract.
- **The fleet's course card** (ADR-020, `moodle-dev/docs/course-card/CONTRACT.md`). The first strips' cards, the
  cards of *All courses* and its list rows follow one anatomy: the cover, *New* as a light chip in its top-left
  corner, the star as a 32 px light disc in its top-right corner, the category in sentence case on one line, the
  title on two lines at most, the last access or the enrolment on one line after a clock, the state, a 6 px progress
  bar with its percentage, and the main action. The whole card is one link, named by the course; a hover raises its
  shadow and underlines the title, and nothing moves. Every colour and measure is a `--block_compass-card-*` custom
  property that reads the Dimensions theme's `--dimensions-card-*` first. Loading cards are grey blocks, without the
  shimmer.
- **A completed course** shows a green *Completed* seal in place of its bar, a green base under its cover, and
  *Review* as its action, also when it is a new enrolment (it read *Start*). The first strips' *Review* is an
  outline button, every other action a filled one; the cards of *All courses* show no action button.
- **`block_compass_get_card_details`** takes an optional `generated` parameter and returns `imageurl` as raw text:
  a generated image is an SVG data URI, which `PARAM_URL` refuses, or a URL of the site's `pluginfile.php`, and
  nothing else is returned.
- **A role held at the course is matched by equality.** The calendar strip's learning courses and the open-courses
  line's held courses joined every role of the viewer to every course by context path, which nothing can hash; a
  course role now joins its own context, and only a role at a category (and, for the strip, the system) is matched
  by path. The answers are the same at every context level; for a viewer with 1,000 student roles the strip's
  statement went from 73 ms to 1.4 ms over 1,000 courses and from 21 ms to 0.6 ms over 250.
- **The inventory stamp reads the latest completion from the viewer's own rows.** `MAX(timecompleted + 0)` keeps
  the planner off the site-wide `timecompleted` index, which it could walk backwards from everyone's newest
  completion until it met the viewer's; the stamp's value is unchanged (ADR-002).
- **The calendar strip's groups are bounded within the course set.** The statement filters the course set before
  its `GROUPS_LIMIT`, in group order, so a member of many groups elsewhere no longer loses the groups of the
  strip's courses to them, and the groups kept are the same on every call.
- **The calendar strip warms the course layer for the courses it keeps.** Above `inventory_max` the courses cut
  from the set are no longer written to `coursemeta`; nothing on the strip's paths reads them.
- **Hidden courses follow core's rule in *All courses* and the cards' details** (ADR-021). A course hidden from
  students (`visible = 0`) is listed when `moodle/course:viewhiddencourses` holds at that course's context, asked
  per hidden course as `enrol_get_my_courses()` asks it, at no read: a teacher whose role is in the course now sees
  it, as in the Course overview block, and a prohibit at a category or the course now counts. It is listed only in
  the new *Hidden* group, never in a category group or *Dormant*, for every viewer: a holder of the capability at
  the system context sees those courses leave their categories, and *All courses (N)* stops counting them. An
  archived hidden course is in *Archived* (Archived, then Hidden, then Dormant). The first strips keep their one
  system-context read.
- **`block_compass_get_inventory`, `block_compass_get_inventory_rows` and `block_compass_search_inventory`
  return more, all optional:** `get_inventory`'s top-level `kinds`, and the rows' `invis` and `kd`; a site with no
  hidden course to show and no `course_kinds` listener sends exactly the same bytes. `get_inventory_rows` accepts
  `-3`, the *Hidden* group.
- **The Portuguese *New* chip reads "Novidade"** (`badge_new`), gender-neutral beside a kind noun; the strings that
  name a set of courses keep "Novos" and "Novas".
- **The list view of *All courses* draws *New* as the course card's light chip**, outlined as on a card without its
  cover, no longer a primary Bootstrap badge, so the list and the cards agree (ADR-021 decision 2.6); a list row's
  state pills sit on the row's centre line. The cards and tier 1 are unchanged.

### Added

- **Boost Union's course overview settings decide the cards** under Boost Union or a child theme
  (`courseoverviewshowcourseprogress`, `courseoverviewimagesource`, `courseoverviewshowcourseimages`; README):
  the progress row can be turned off (the seal stays), the covers of the card views and the thumbnails of the list
  view can be turned off (a 4 px coloured edge instead), and a course with no image shows the theme's generated
  image, asked with the progress of the cards on screen. Under any other theme nothing changes.
- One string, `progressvalue` (the percentage beside the bar).
- **A way into *All courses* when the ghost counts nothing** (ADR-022): the ghost card names the *Hidden* and
  *Archived* groups that hold something on a line of its own ("3 hidden · 1 archived"), and is drawn for that line
  alone, as *Explore all* with no "+0", when every other course fits the strips or every course is hidden. The
  hidden count is the viewer's only where `moodle/course:viewhiddencourses` holds at the course's context, so a
  student enrolled in a hidden course gets no count and no door from it. `block_compass_get_attention`'s counts gain
  `invisible` and `archived`, carried by the counting and the situations statements: no read is added, warm or
  cold (`test_the_special_counts_add_no_read_warm_or_cold`). Four strings, `ghost_invisible`, `ghost_archived` and
  their `_one` twins; with only those groups to show, the empty state no longer says "You are not enrolled in any
  course yet".
- **A *Hidden* group in *All courses*** (ADR-021): the hidden courses the viewer may see, collapsed, after
  *Dormant* and before *Archived*, its exact count in the first answer and its rows loaded when it is opened,
  through `block_compass_get_inventory_rows` with the reserved id `-3`. A hidden row carries `invis`, from which
  *Archived* draws core's *Hidden from students*. One string, `invisible` (the group's heading); the shell also
  ships core's `hiddenfromstudents`.
- **The course's kind on the rows of *All courses*** (ADR-021 decision 2): with a `course_kinds` listener, a row
  carries `kd`, the index of its kind in `get_inventory`'s new `kinds` list (the listener's noun, capitalised), read
  from the `coursefields` layer in one hook dispatch per response; the default kind is never sent. With no listener
  nothing changes. Warm, no read is added; cold, the `coursefields` fill and, with no filter field configured, the
  `filterfields` fill.
- **The client of the *Hidden* group** (ADR-021 decision 1.4): the group takes the archive's path everywhere: fetched
  page after page on first open in full mode and then filtered in the browser by the scope, the star, the field
  chips and the search, drawn closed under any filter, never opened by a search, its matching rows counted in
  "N courses shown" and not in the chips' numbers, left out of the side index and of the A to Z and Recent lists,
  its rows starred and archived like any other (archiving moves the course to *Archived*, bringing it back returns it
  to *Hidden*, through the reload the archive already makes). *Hidden from students* is drawn on a hidden row in
  *Archived* and never inside *Hidden*, on the card's quiet pair with its outline.
- **The kind chip on Explore's cards and rows** (ADR-021 decision 2.4): the course's kind before *New* in slot 2, on
  the cards' cover and after the name on the list; the kinds of the first `get_inventory` answer are kept for the
  section's life and index every page and search hit; a row whose `kd` names no held kind draws nothing.

## v5.2-r5 (2026042043) - 2026-11-15

Fifth release for Moodle 5.2, on the `MOODLE_502_STABLE` branch, `MATURITY_BETA`. It carries every change of
v5.3-r5 (2026042026 to 2026042043 on this branch; 2026100529 to 2026100547 there): the fleet's course card, the
*Hidden* group and the kinds in *All courses*, the ghost's way into *All courses*, the fleet Design System and the
fixes of the audit of 2026-11-13. No schema change, no new setting and no upgrade step of the block's own; the same
event observers, cache definitions and strings change as on 5.3. No 5.3-only API was needed. It needs
`local_unlistedcourses` 2026042003 or later from that plugin's `MOODLE_502_STABLE` branch, as v5.2-r4 did.

### Added

- **The additions of v5.3-r5**, whose full descriptions are in that section: the *Hidden* group and the course's
  kind on the rows and cards of *All courses*; the ghost's line naming the *Hidden* and *Archived* groups, and its
  way into *All courses* when it counts nothing else; Boost Union's course overview settings deciding the cards.

### Changed

- **The changes of v5.3-r5**: the fleet's course card; the colours on the Design System's tokens; the compact
  filter bar; the menus, the filter panel, the containers and the feedback; the status labels, the action buttons
  and the calendar's segmented control; Organise's *Group by* and *Sort by* and the bar's tooltips; the category
  index listing *Archived*; batched cache deletes, a lighter revalidation and cheaper role joins; a smaller package.
- **What differs from v5.3-r5.**
  - The `surface` token reads `--dimensions-surface`, then `--bs-body-bg`: Boost's page is white on 5.2, where
    5.3's chain puts `--bs-card-bg` first on a grey page. The dark accent keeps 5.2's 35 % mix.
  - The package leaves out the source maps only: 5.2's build writes no `.dev.js` twin. There is no
    `js/esm/src/swizzle.json` on 5.2.
  - 5.2 has no asynchronous course deletion, so the *Hidden* group and the ghost's counts carry no clause for a
    course core is deleting; the cards keep no dark title override, as core 5.2 draws no dark underline under the
    page's links.
  - Eight of the README's screenshots are this branch's own, taken on 5.2: they predate the calendar's segmented
    control and the status labels' new form.

### Fixed

- **The fixes of v5.3-r5**: no contradicting empty messages under the special groups; a hidden course no longer
  comes back in the shared course layer; a course in a hidden category leaves *All courses*; a completed course is
  never new; a teacher in no group is shown no grading work in separate groups; the start page option and the
  read-only sessions check; the cards' cover, button and pills; a hover or a resize renders only what it
  changes; icons, right-to-left and read retries.

### Security

- **The fixes of v5.3-r5**: the cache observers run after the commit; the three JSON preferences have a size cap;
  the block's page follows the block type; a listener's course kind cannot break the open-courses line; no raw
  HTML in a day's items; grading work completed later is asked again.

## v5.3-r4 (2026100528) - 2026-11-05

Fourth release for Moodle 5.3, from `main`, `MATURITY_BETA`. A security release: the fixes of an external
report (2026-11-04, #116), each listed below. No schema change, no new string or setting; the version moves so
that the eight new event observers register. A theme's crest served from another host is now left out.

### Security

- **A "log in as" session confined to one course is refused.** Such a session may act as the user only inside
  that course, and core keeps it there through `require_login($course)`; the block's services validate the user
  context and its page logs in to the site, which core never checks, and its own statements read every course
  of the user. The ten services now refuse it with core's `loginasonecourse` error, the page does the same, and
  the block draws nothing. This also keeps the shared per-user caches from being filled under a capability set
  that answers false outside the one course. A "log in as" from the system context is served as before.
- **The tier 1 shape is never written during "log in as".** The client writes `block_compass_tier1` on its own
  once tier 1 settles; its permission callback now refuses an impersonation, so only looking at a dashboard
  leaves no trace in the real user's preferences. The three preferences set by hand keep core's rule.
- **Card details answer only what tier 3 lists.** `block_compass_get_card_details` takes ids from the client:
  it now drops a hidden course for a viewer without `moodle/course:viewhiddencourses`, an application while
  `enable_pending` is off and, on Moodle 5.3, a course being deleted.
- **The open-courses line follows core's category listing rule.** A course is offered only when the viewer
  holds `moodle/category:viewcourselist` in its category and in the group's, and every category on its path is
  visible or the viewer may see hidden categories. The category layer now keeps each category's `visible` flag.
- **A course queued for asynchronous deletion leaves the open catalogue at once** (Moodle 5.3). The mark comes
  without an event, so the deletion hook now drops the catalogue entry, now and at the end of the request.
- **An activity inside a subsection of a restricted section is no longer counted in the calendar strip.** The
  strip asks modinfo about every activity of a delegated section, since core makes one unavailable through the
  section that holds it.
- **Losing a role, an enrolment, a group or a cohort drops the user's strip and open-courses entries.** A
  reopened day and the line's candidates were otherwise served for up to 30 minutes after the change.
- **The services refuse while the block type is hidden on Manage blocks** (core runs a hidden plugin's
  services). The check reads core's plugin list cache: no database read.
- **Crests point at this site only.** A listener's image address is kept only when it is on `wwwroot` (or a
  root-relative path); an image elsewhere would tell another host who reads the dashboard.

## v5.2-r4 (2026042025) - 2026-11-05

Fourth release for Moodle 5.2, on the `MOODLE_502_STABLE` branch, `MATURITY_BETA`. It carries the security
fixes of v5.3-r4 (#117 here, #116 there) except the two about Moodle 5.3's asynchronous course deletion, which
5.2 does not have. No schema change, no new string or setting. It needs `local_unlistedcourses` 2026042003 or
later from that plugin's `MOODLE_502_STABLE` branch, as v5.2-r3 did.

### Security

- **The fixes of v5.3-r4** (2026042025 on this branch): every item of that section but the two marked
  Moodle 5.3. "Log in as" confined to one course is refused by the ten services, the page and the block; the
  tier 1 shape is never written during "log in as"; card details answer only what tier 3 lists; the
  open-courses line follows core's category listing rule; an activity in a subsection of a restricted section
  leaves the strip; losing a role, an enrolment, a group or a cohort drops the user's strip and open-courses
  entries; the services refuse while the block type is hidden; crests point at this site only.

## v5.3-r3 (2026100527) - 2026-11-01

Third release for Moodle 5.3, from `main`, `MATURITY_BETA`. It brings ADR-019 to the open-for-enrolment
line: each group shows its category's first crest from the theme, a tooltip of the block's own carries a
cut name in full, and with a theme that names a course classifier field the texts count courses and events
apart. Two hooks for those (`category_badges`, `course_kinds`), no schema change, six new strings. The
no-enrolment tiles also align their second line, give a lone name the row and open the tooltip when a text
is cut.

### Added

- **The open-for-enrolment line draws each group's crest, a tooltip with the whole name, and courses told
  from events.** Version 2026100526; ADR-019 stage S3.
  - **The pill:** the category's first crest beside the name (22×24, never cropped; a light tile in dark
    mode). The name stops at 12.5 rem, and its whole text is in the group's tooltip, not in a title.
  - **The tooltip:** the block's own, never core's: the crest, the whole name and the group's kinds (or
    the course of a group of one). It opens after a 300 ms hover or at once on keyboard focus, stays while
    the pointer is on it, closes on Escape without moving focus, and is hidden from assistive technology,
    as the pill's accessible name already says it all. None below 640 px of the block, where the pill
    takes the row and its name wraps to two lines.
  - **The popover and the tiles:** the crest in a slot, kept empty for a group without one while another
    has one; the second line counts the kinds ("2 courses · 1 event").
  - **The text:** with a theme naming kinds, the summary reads "8 courses and 4 events start by …" and a
    group's accessible name names its kinds. Six new strings. Without such a theme, every text is as before.
  - Eleven mutation gates under "Phase 15, S3". The Behat scenario is unchanged: steps for a crest and a
    kind wait for the theme's listeners (S4).

- **The open-for-enrolment line's server tells courses from events and carries each group's crest.**
  Version 2026100525; ADR-019 stage S2. The client draws them in S3.
  - **The catalogue:** with a theme naming a classifier field (`course_kinds`), the catalogue reads each
    course's model by a join after its LIMIT, and the model is part of the digest. Measured +0.6 ms on
    PostgreSQL and +0.7 ms on MariaDB per build at 50,000 courses.
  - **The counts:** the per-user entry counts each group by model. An entry stored before this is rebuilt.
  - **`get_news`:** the answer gains `kinds` (key, count and the nouns for one and many, the default kind
    first), and each group gains its `kinds` plus `crest` and `crestalt` when the `category_badges` hook
    gives one. No read is added: every budget ceiling holds with both listeners answering.
  - **Invalidation:** a custom field change now drops the catalogue too.
  - Eight mutation gates.

- **Two hooks for the open-for-enrolment line, and the block's doors to them.** Version 2026100524;
  ADR-019 stage S1. The line does not use them yet; that starts in S2.
  - **`\block_compass\hook\category_badges`** is the twin of `course_badges` for categories. Through it
    a theme or plugin gives each category the line names its crest. It is dispatched by
    `theme_badges::for_categories()`, which keeps a category's first crest with a clean address and
    asks nothing while `show_theme_badges` is off. `theme_badges::has_answerer()` now counts a listener
    of either hook, so a theme that crests only categories still offers the setting.
  - **`\block_compass\hook\course_kinds`** lets a theme or plugin name the course custom field that
    tells courses from events and say what each value is called. The new `local\course_kinds` uses the
    field only while it is a select visible to everyone (`filter_fields::eligible()`). It folds counts
    by kind, with a course of no value or an unknown value counted as a course.
  - Fifteen mutation gates under "Phase 15" in `mutations/gates.conf`.

### Fixed

- **The no-enrolment tiles of the open-for-enrolment line: the second line, the room for a name and the
  tooltip.** Version 2026100527.
  - The second line ("154 courses · 1 event") starts under the name, past the crest slot, instead of under
    the crest.
  - Fewer tiles than the row's three tracks are as wide as their names need, up to the whole row, so a
    lone category's name is no longer cut at a third of the block.
  - A tile whose name or second line is still cut opens the group's tooltip on hover or keyboard focus,
    as the pill does, in place of the browser's title; below 640 px of the block both wrap to two lines.

## v5.2-r3 (2026042024) - 2026-11-01

Third release for Moodle 5.2, on the `MOODLE_502_STABLE` branch, `MATURITY_BETA`. It ports the block's part
of v5.3-r3 (ADR-019 stage S6, #110): the `category_badges` and `course_kinds` hooks, the course model in the
catalogue and the counts by kind, the crests and kinds in `get_news`, the group tooltip, and the fixes to the
no-enrolment tiles. No theme answers the two hooks on 5.2 (`theme_dimensions` supports 5.3 only), so crests
and kinds stay off until one does, and every text reads as in v5.2-r2. The tooltip on a capped name and the
tiles' fixes work without them. No schema change. It needs `local_unlistedcourses` 2026042003 or later from
that plugin's `MOODLE_502_STABLE` branch, as v5.2-r2 did.

### Added

- **Crests and courses told from events in the open-for-enrolment line**, ported from the 5.3 branch
  (2026042024 on this branch; 2026100524 to 2026100526 there, #105-#107). The full description is in the
  v5.3-r3 section.
  - **Two hooks:** through `\block_compass\hook\category_badges` a theme gives each category its crest, and
    through `\block_compass\hook\course_kinds` it names the course field that tells courses from events.
  - **The server:** with a classifier field, the catalogue reads each course's model by one join after
    its LIMIT and `get_news` counts each group by kind. A group's crest comes from the first hook.
  - **The client:** the crest beside the name in the pill, the popover and the tiles; the pill's name cut at
    12.5 rem with its whole text in a tooltip of the block's own; "8 courses and 4 events start by …".
    Six new strings.

### Fixed

- **The no-enrolment tiles** (#108 on the 5.3 branch). The second line starts under the name, past the crest.
  Fewer tiles than the row's three tracks are as wide as their names need, up to the whole row. A tile whose
  name or second line is still cut opens the same tooltip as the pill, in place of the browser's title.

## v5.3-r2 (2026100523) - 2026-10-30

Second release for Moodle 5.3, from `main`, `MATURITY_BETA`. Most of it is the performance audit
(`docs/performance-audit/PLAN.md`): tier 1 holds its place from the first paint with a skeleton the server
renders (ADR-018), the calendar strip's first read and the open-for-enrolment line travel in one batched
request, the web service calls go straight to core's ES module ajax, the client reads layout only when it
changed, typing in tier 3 and an idle Up next render less, a course visit no longer rebuilds the strip's
cached entry, and a Performance overview check recommends read-only sessions. It also brings the
open-for-enrolment line (ADR-017, stage 14 and its round 2 panel) and fixes to uninstall, the AMD bundle's
download and the pending-JavaScript counter. It depends on `local_unlistedcourses` 2026100505 or later from
that plugin's `MOODLE_503_STABLE` branch, as v5.3-r1 did.

### Added

- A Performance overview check for read-only sessions (2026100519; the performance audit's item 7,
  `docs/performance-audit/PLAN.md`). The block's web services declare `readonlysession`, which core
  honours only with `$CFG->enable_read_only_sessions` in config.php; the check warns while it is unset
  (four concurrent reads on one session: 95th percentile 989 ms, against 75 ms on separate sessions)
  and passes once it is set. It links to no page, because the flag is not an admin setting. The README
  gains a *Sizing* section: the block's requests per load, the bootstrap floor and the flag's prerequisite.

- Open for enrolment, smoke and documentation (2026100514; ADR-017 stage 14e): a Behat scenario for a
  learner with open courses in the band and a course they teach, the demo seed's `compassdemo_open_*`
  courses, the `news` screenshot shot and the README's bullet, four settings and two caches.

- Open for enrolment, the client (2026100513; ADR-017 stage 14d). With `news_enabled` on, the
  block draws a line of its own, *Open for enrolment*: how many courses the viewer could join start
  by the band's last day, up to three categories as links (a category of one names its course),
  "+N" for the rest and a × that hides the line until the next sign-in. It is asked for once, after
  tier 1 and, with the calendar on, after the calendar's counts, and placed by what the block
  already holds: the full line under the calendar when nothing is late, due today or tomorrow;
  one muted sentence with "See" when there is; below tier 1's first strip while Up next shows; the
  full line at the top when the calendar is off; and, for a viewer with no active course, tier 1's
  empty state lists the categories as tiles with the way to every course open for enrolment. "See"
  and "+N" open the list in a popover, a bottom sheet on a narrow block. Nothing is drawn when no
  course counts. The line grows in as Up next does, at once under reduced motion. Every write of
  the calendar preference now carries every member, so hiding the line keeps the calendar as the
  viewer left it and the calendar's toggles keep the line hidden. Eleven strings in English and
  Brazilian Portuguese.
- Open for enrolment, the web service (2026100512; ADR-017 stage 14c, no client yet):
  `block_compass_get_news`, the tenth read service, no parameters, current user only, read-only
  session. It answers the band's two days, the total, the group count, whether the catalogue was
  truncated, at most 20 groups (category, name, count, destination, and for a group of one the
  course and its name) and the address of every open course. Off, or hidden by the user until the
  next sign-in, it answers empty at the cost of the two reads every service pays; a fresh entry
  costs the same. A group of one leads to its course's enrolment page; the other groups and the
  root lead where the `category_link` hook says, in one dispatch per response, else to core's
  category pages.
- Open for enrolment, the server half (2026100511; ADR-017 stage 14b, no client yet). Four
  settings in a section of their own after the calendar's: `news_enabled` (off by default),
  `news_depth` (1 to 4), `news_past` (0, 7, 14 or 30 days) and `news_ahead` (14, 30, 60 or 90
  days). Two cache definitions: `catalogue`, shared, the courses that are visible and listed,
  start in the band (site-timezone days) and offer an enrolment route open now, rebuilt after any
  course, enrolment-instance or discoverability event (`db/events.php` gains course_created, the
  three enrol_instance events and local_unlistedcourses' two state events); and `news`, per user
  for 30 minutes, the groups of courses the user could join, never one where they hold an
  enrolment row of any status or a role on the course's path, deleted with the account. A new
  hook, `\block_compass\hook\category_link`, lets a theme lead a group to a filtered category
  page; with no listener, the line links to core's category pages. The `block_compass_calendar`
  preference gains its `news` member (`{signin}`, the line hidden until the next sign-in), exported
  with the rest of the preference.

### Changed

- Tier 1 holds its place from the first paint (2026100522; ADR-018, the performance audit's item 4,
  `docs/performance-audit/PLAN.md`). The shell draws, inside the React mount point, a skeleton of the strips in
  the shape they last settled to for this viewer on this surface (which strips, how many cards, whether a
  completion area, the ghost and the pending notice), with the calendar's head above it where the strip
  renders; React's first render draws the same markup from the props, so the mount no longer moves the page,
  and the cards then replace it. Its columns come from CSS (`cardColumns()`'s 264 px track, 16 px gap and
  three-track cap, and the 373 px card cap, as custom properties), so they need no measure. Without a
  remembered shape one strip of one row stands in. It shows only with JavaScript; if the bundle never runs, a
  CSS step about 10 s after the first paint replaces it with the "could not be loaded" sentence. The loading
  line becomes a visually hidden status region. A new user preference, `block_compass_tier1`, keeps the shape
  per surface: written by the browser through core's preference route only when the settled shape differs from
  the stored one (never after a failure), validated member by member on read
  (`classes/local/tier1_preference.php`), exported by the privacy provider and deleted on uninstall. The shell
  still reads nothing from the database.

- Up next idles lighter (2026100521; the performance audit's item 8, `docs/performance-audit/PLAN.md`). The
  minute tick moved from the strip's hook into the Up next region, so a minute re-renders that region alone
  and the strip hears of it only when the rows' count or the level changes; the tick pauses while the tab
  is hidden and evaluates at once when it is shown. The "now" dot's pulse is a pseudo-element animating
  `transform` and `opacity` (the compositor's), where a `box-shadow` keyframe restyled the page every frame.
  The look, the levels, the texts and the requests are unchanged.

- The calendar strip's first read and the open-courses line travel in one request (2026100520; the
  performance audit's item 6, `docs/performance-audit/PLAN.md`; ADR-017 amendment 1). Once tier 1 has
  settled, with the line on and not hidden, `get_strip_counts` (the strip closed) or `get_strip` (open) and
  `get_news` go in one batch of core's `fetchMany`, the strip's read first: one bootstrap and one session
  check fewer per load, and the news lands with the counts instead of a round trip after them. The block
  starts the pair once and hands the strip and the line each its share, awaited under its own sequence
  number and held on Moodle's pending counter until its own answer is drawn. A read the batch did not answer
  is asked again alone, the batch counting as its first attempt: two retries 2 s apart, then its own notice
  (on 5.3 a failed news re-asks the counts too). Unchanged: the news once per load, the strip's read alone
  while the line is hidden, the news alone with the calendar off, `get_soon` never in a batch, and opening
  the strip or a day asks alone. No server change; budgets unchanged.

- Typing in tier 3 renders only what the keystroke changed (2026100518; the performance audit's item 2,
  `docs/performance-audit/PLAN.md`). The rows, the cards, their list and the category groups are memoised,
  and every prop tier 3 hands them is kept between renders (the group handlers, the Archive all bar, the
  empty lists, the details store's object). Full mode filters from deferred copies of the applied term and
  of the search box (React's `useDeferredValue`), so the keystroke commits first and the rows, the counts and
  the suggestions follow in a render React may interrupt for the next key; the 150 / 300 ms debounces, paged
  mode's requests and their sequence numbers are unchanged. The facet count normalises the query and reads the
  selection once per count, not per row. Same rows, order, counts, announcements, focus and preview lighting;
  a closed group still holds its rows, so the browser's find in page still opens it. Measurements to follow.
  Held by `tests/local/explore_render_rules_test.php` and mutation gates.

- The client's web service calls go straight to core's ES module `@moodle/lms/core/ajax` (`fetchOne`),
  no longer through the AMD bridge (2026100517; the performance audit's item 3, Moodle 5.3 only: 5.2 has no
  such module). The bridge waits for `core/first`, RequireJS's bundle of every AMD module, before it asks for a
  module. Measured on m503b at 4x CPU (interleaved, bundle only): `get_attention` starts 50-70 ms sooner after
  the mount on the block's page and 37-62 ms sooner on the Dashboard; the first card and the LCP move within
  noise, because `core/first` still runs on the main thread in that window. Errors, the pending counter and the
  retry are unchanged: 5.3's AMD `core/ajax` was already a wrapper of the same module. Preference writes and
  notifications still cross the bridge, after the first paint. Held by `amd_bridge_rules_test` and a mutation
  gate.

- The client reads layout when what it measures changed, never on every render (2026100516; the performance
  audit's item 1, `docs/performance-audit/PLAN.md`). The calendar's closed line is measured when its contents,
  its state, its width class, its fit or its size change, instead of after every render of the strip; tier 3's
  chip and scope fades are drawn when the chips, the step or the line's width change and on their own scroll;
  the strip is memoised and hands the block one empty course list, so it no longer renders for each of the
  block's renders. Measured on m503b at 4x CPU (interleaved, bundle only): the line's measures per load fall
  from 8 to 4; typing in tier 3 forces 42-54 % less layout and its INP falls from 256-288 to 200-224 ms; the
  Dashboard's load is unchanged within noise. Held by `tests/local/layout_measure_rules_test.php` and four
  mutation gates.

- Open for enrolment, round 2 (2026100515; ADR-017): the line is a panel of its own, drawn in the
  maintainer's approved design (`docs/mockup-new-courses/Rodada2.dc.html`), client only. The full
  line, the slim panel (the compact sentence) and the empty state's tiles share one container: a
  gradient from a warm stop through the surface to the primary's subtle tint, a soft border, radius 16
  (14 slim), three static sparkles. The head is the 40 px icon tile (the enrolment icon at 18 px), the
  eyebrow ("Open for enrolment", sentence case, never capitals) and the summary; the groups are chips
  on a row of their own, indented to the text, with the count in a 26 px circle and a group of one
  showing its course muted; the × becomes a labelled close in the corner ("Hide", new string
  `news_hide_short`, named in full by `news_hide`), its cross alone on a block under 640 px and in the
  slim panel, where "See" is a pill beside it. Two new tokens, `--block_compass-news-warm` and
  `--block_compass-news-sand`, with dark values. The contrast test computes the eyebrow, the summary
  and the close on every stop of the gradient, light and dark, two brands (lowest 5.21:1), and a new
  rule test pins the groups' own row, the close's name, its narrow shape and the absence of any
  case transform. Twelve new mutation gates.
  The popover and the bottom sheet of "See" are the same family (same 2026100515): the panel's
  gradient and soft border, radius 14 (18 on top for the sheet), one sparkle, a head of the 34 px tile,
  the eyebrow and the summary, each group a card on the surface (the accent at 55 % on hover), the
  foot link in the accent's text at 700 and "Hide until the next sign-in" as the close's pill (cross
  and `news_hide_short`, still named by `news_hide`). The contrast test reads the popover's texts on
  every stop and on the row surface (lowest 5.21:1), and nine new mutation gates pin it.
- The calendar strip's open and close chevron is drawn in the box a course section's toggle uses,
  core's `btn btn-icon icons-collapse-expand` (2026100510), so the strip reads as expandable the
  way a section does, in each Moodle version's own look; hovering the strip's toggle rings the box
  as hovering a section's does.
- The React sources lint with no warning under core's eslint, which `mdl ci` runs over
  `js/esm/src` too (2026100509): the nested ternaries in `heading.ts`, the tier 3 column count and
  the filter line's active option became plain conditions or lookups, and the six component bodies
  whose render branches pass core's complexity cap (`Block`, `CalendarStrip`, `Explore`,
  `FilterLine`, `Row`, `RowCard`) carry an acknowledged `complexity` exception. No behaviour changes.
- Plugins directory readiness (2026100508): the package carries `LICENSE` beside `COPYING.txt`,
  both the GPL v3 text, and ships English only: `lang/pt_br` stays in git, in step with `lang/en`,
  but is left out of the release zip, and Portuguese reaches sites through AMOS. The tests that
  read the Portuguese pack check it where the plugin directory carries it. The Compass page's
  width cap keys on the page's own body class, `block_compass-page`, rather than the page's body
  id, so every selector of `styles.css` names the plugin. The README gains *Data stored*,
  *Settings* and *Translations* sections and lists the ninth web service, `block_compass_get_soon`.
  `tests/marketplace_readiness_test.php`, the fleet's copy, holds these rules.

### Fixed

- Tier 3's category index and the groups its links open clear Boost's fixed navbar (2026100523, #99): the
  index stuck at the viewport's edge and a link landed its group's head behind the navbar. Both offsets read
  core's `--navbar-height`, and a theme without a fixed navbar keeps the plain half-rem margin.
- A course visit no longer rebuilds the calendar strip's cached entry on the next Up next or day (the
  performance audit's item 5). `strip::revalidated()` compared the whole inventory stamp, whose last access
  moves on every course visit, so the commonest navigation (a course page, then the Dashboard) rebuilt the
  strip: the counts pass and its statements. The access field is now compared only when the entry's course set
  was bounded at `inventory_max`, where recency chooses the set; the enrolment and star fields and the group
  set are compared as before, so leaving, being suspended in or losing a course still rebuilds it. Measured on
  m503b for a learner with 50 courses: `get_soon` after a visit 20 → 10 reads and 24 → 10 ms (warm: 9 reads,
  8 ms). Above `inventory_max` it still rebuilds. Held by four tests in `strip_test`, a budget test in
  `get_soon_budget_test` and three mutation gates.

- The open-for-enrolment line's title takes the section rung of the heading ladder: with the calendar
  off it is the block's first heading, and a card title's rung skipped a level (axe `heading-order`).
- Every write of `block_compass_calendar` (the strip's toggle, Up next's hide, the line's hide) holds
  Moodle's pending-JavaScript counter until it settles, so a reload right after it reads the new value.
- The block no longer downloads the site's whole AMD bundle a second time on a cold cache
  (2026100511). With the JS cache on, Moodle serves every AMD module name as that one bundle, and
  the block asked RequireJS for `core/ajax` while the page's own copy (`core/first`) was still
  downloading, so RequireJS fetched it again under the module's name. The block's one door to
  RequireJS (`amd.ts`) now waits for `core/first`, which the page has already asked for.
- Uninstalling the plugin removes every user's `block_compass_view`, `block_compass_explore` and
  `block_compass_calendar` preferences (`db/uninstall.php`, 2026100508): core's uninstall drops
  the settings, the task and the caches but leaves user preferences. The Course overview block's
  archive rows stay, since they are that block's.

## v5.2-r2 (2026042023) - 2026-10-30

Second release for Moodle 5.2, on the `MOODLE_502_STABLE` branch, `MATURITY_BETA`. It ports the 5.3
branch's performance audit: tier 1's skeleton rendered by the server (ADR-018), the calendar strip's first
read and the open-for-enrolment line in one batched request (through AMD `core/ajax`), layout read only when
it changed, lighter typing in tier 3 and a lighter idle Up next, no strip rebuild after a course visit, and
the read-only sessions check; the one item left out is the ES module ajax, which core 5.2 does not have. It
also brings the open-for-enrolment line (ADR-017, stage 14 and its round 2 panel) and fixes to uninstall, the
AMD bundle's download and the pending-JavaScript counter. It needs `local_unlistedcourses` 2026042003 or later
from that plugin's `MOODLE_502_STABLE` branch, as v5.2-r1 did.

### Added

- A Performance overview check for read-only sessions (2026042019 on this branch, ported from the 5.3 branch,
  #91; the performance audit's item 7). The block's web services declare `readonlysession`, which core
  honours only with `$CFG->enable_read_only_sessions` in config.php; the check warns while it is unset
  (four concurrent reads on one session, measured on the 5.3 branch: 95th percentile 989 ms, against 75 ms on
  separate sessions) and passes once it is set. Core 5.2 collects it the same way, through
  `block_compass_performance_checks()`. It links to no page, because the flag is not an admin setting. The
  README gains a *Sizing* section: the block's requests per load, the bootstrap floor and the flag's
  prerequisite.

- Open for enrolment, smoke and documentation (2026042015 on this branch; ADR-017 stage 14e): a Behat scenario for a
  learner with open courses in the band and a course they teach, the demo seed's `compassdemo_open_*`
  courses, the `news` screenshot shot and the README's bullet, four settings and two caches.

- Open for enrolment, the client (2026042015 on this branch; ADR-017 stage 14d). With `news_enabled` on, the
  block draws a line of its own, *Open for enrolment*: how many courses the viewer could join start
  by the band's last day, up to three categories as links (a category of one names its course),
  "+N" for the rest and a × that hides the line until the next sign-in. It is asked for once, after
  tier 1 and, with the calendar on, after the calendar's counts, and placed by what the block
  already holds: the full line under the calendar when nothing is late, due today or tomorrow;
  one muted sentence with "See" when there is; below tier 1's first strip while Up next shows; the
  full line at the top when the calendar is off; and, for a viewer with no active course, tier 1's
  empty state lists the categories as tiles with the way to every course open for enrolment. "See"
  and "+N" open the list in a popover, a bottom sheet on a narrow block. Nothing is drawn when no
  course counts. The line grows in as Up next does, at once under reduced motion. Every write of
  the calendar preference now carries every member, so hiding the line keeps the calendar as the
  viewer left it and the calendar's toggles keep the line hidden. Eleven strings in English and
  Brazilian Portuguese.
- Open for enrolment, the web service (2026042015 on this branch; ADR-017 stage 14c, no client yet):
  `block_compass_get_news`, the tenth read service, no parameters, current user only, read-only
  session. It answers the band's two days, the total, the group count, whether the catalogue was
  truncated, at most 20 groups (category, name, count, destination, and for a group of one the
  course and its name) and the address of every open course. Off, or hidden by the user until the
  next sign-in, it answers empty at the cost of the two reads every service pays; a fresh entry
  costs the same. A group of one leads to its course's enrolment page; the other groups and the
  root lead where the `category_link` hook says, in one dispatch per response, else to core's
  category pages.
- Open for enrolment, the server half (2026042015 on this branch; ADR-017 stage 14b, no client yet). Four
  settings in a section of their own after the calendar's: `news_enabled` (off by default),
  `news_depth` (1 to 4), `news_past` (0, 7, 14 or 30 days) and `news_ahead` (14, 30, 60 or 90
  days). Two cache definitions: `catalogue`, shared, the courses that are visible and listed,
  start in the band (site-timezone days) and offer an enrolment route open now, rebuilt after any
  course, enrolment-instance or discoverability event (`db/events.php` gains course_created, the
  three enrol_instance events and local_unlistedcourses' two state events); and `news`, per user
  for 30 minutes, the groups of courses the user could join, never one where they hold an
  enrolment row of any status or a role on the course's path, deleted with the account. A new
  hook, `\block_compass\hook\category_link`, lets a theme lead a group to a filtered category
  page; with no listener, the line links to core's category pages. The `block_compass_calendar`
  preference gains its `news` member (`{signin}`, the line hidden until the next sign-in), exported
  with the rest of the preference.

### Changed

- Tier 1 holds its place from the first paint (2026042022 on this branch, ported from the 5.3 branch, #94;
  ADR-018, the performance audit's item 4). The shell draws, inside the React mount point, a skeleton of the
  strips in the shape they last settled to for this viewer on this surface (which strips, how many cards,
  whether a completion area, the ghost and the pending notice), with the calendar's head above it where the
  strip renders; React's first render draws the same markup from the props, so the mount no longer moves the
  page, and the cards then replace it. Its columns come from CSS (`cardColumns()`'s 264 px track, 16 px gap and
  three-track cap, and the 373 px card cap, as custom properties), so they need no measure. Without a
  remembered shape one strip of one row stands in. It shows only with JavaScript; if the bundle never runs, a
  CSS step about 10 s after the first paint replaces it with the "could not be loaded" sentence. The loading
  line becomes a visually hidden status region. A new user preference, `block_compass_tier1`, keeps the shape
  per surface: written by the browser through core's preference route only when the settled shape differs from
  the stored one (never after a failure), validated member by member on read
  (`classes/local/tier1_preference.php`), exported by the privacy provider and deleted on uninstall. The shell
  still reads nothing from the database. Core 5.2 keeps the react helper's inner content in the mount `<div>`,
  mounts with `createRoot` and sets `body.jsenabled` at the top of the body, as 5.3 does (ADR-018 decision 10).

- Up next idles lighter (2026042021 on this branch, ported from the 5.3 branch, #93; the performance audit's
  item 8). The minute tick moved from the strip's hook into the Up next region, so a minute re-renders that
  region alone and the strip hears of it only when the rows' count or the level changes; the tick pauses while
  the tab is hidden and evaluates at once when it is shown. The "now" dot's pulse is a pseudo-element
  animating `transform` and `opacity` (the compositor's), where a `box-shadow` keyframe restyled the page
  every frame. The look, the levels, the texts and the requests are unchanged. Held by
  `tests/local/upnext_idle_rules_test.php`, `accessibility_rules_test` and ten mutation gates.

- The calendar strip's first read and the open-courses line travel in one request (2026042020 on this branch,
  ported from the 5.3 branch, #92; the performance audit's item 6; ADR-017 amendment 1). Once tier 1 has
  settled, with the line on and not hidden, `get_strip_counts` (the strip closed) or `get_strip` (open) and
  `get_news` go in one batch of core's AMD `core/ajax` (`call([...])`, through the bridge: 5.2 has no ES
  module ajax), the strip's read first: one bootstrap and one session check fewer per load, and the news lands
  with the counts instead of a round trip after them. The block starts the pair once and hands the strip and
  the line each its share, awaited under its own sequence number and held on Moodle's pending counter until
  its own answer is drawn. `call([...])` gives each call its own promise, so an answered strip read survives a
  failed news; a read the batch did not answer is asked again alone, the batch counting as its first attempt:
  two retries 2 s apart, then its own notice. Unchanged: the news once per load, the strip's read alone while
  the line is hidden, the news alone with the calendar off, `get_soon` never in a batch, and opening the strip
  or a day asks alone. No server change; budgets unchanged. Held by `tests/local/batch_rules_test.php` and ten
  mutation gates.

- Typing in tier 3 renders only what the keystroke changed (2026042018 on this branch, ported from the 5.3
  branch, #90; the performance audit's item 2). The rows, the cards, their list and the category groups are
  memoised, and every prop tier 3 hands them is kept between renders (the group handlers, the Archive all bar,
  the empty lists, the details store's object). Full mode filters from deferred copies of the applied term and
  of the search box (React's `useDeferredValue`), so the keystroke commits first and the rows, the counts and
  the suggestions follow in a render React may interrupt for the next key; the 150 / 300 ms debounces, paged
  mode's requests and their sequence numbers are unchanged. The facet count normalises the query and reads the
  selection once per count, not per row. Same rows, order, counts, announcements, focus and preview lighting;
  a closed group still holds its rows, so the browser's find in page still opens it. Measured on the 5.3
  branch at 4x CPU (interleaved, bundle only), typing "cour": INP 248/200 → 152/144 ms over 50 rows and
  552/720 → 296/288 ms over 250. Held by `tests/local/explore_render_rules_test.php` and twelve mutation gates.

- The client reads layout when what it measures changed, never on every render (2026042016 on this branch,
  ported from the 5.3 branch, #87; the performance audit's item 1, whose plan and logs stay on `main` in
  `docs/performance-audit/PLAN.md`). The calendar's closed line is measured when its contents, its state, its
  width class, its fit or its size change, instead of after every render of the strip; tier 3's chip and scope
  fades are drawn when the chips, the step or the line's width change and on their own scroll; the strip is
  memoised and hands the block one empty course list, so it no longer renders for each of the block's renders.
  Measured on the 5.3 branch at 4x CPU (interleaved, bundle only): the line's measures per load fall from 8 to
  4; typing in tier 3 forces 42-54 % less layout and its INP falls from 256-288 to 200-224 ms. Held by
  `tests/local/layout_measure_rules_test.php` and four mutation gates.

- Open for enrolment, round 2 (2026042015 on this branch; ADR-017): the line is a panel of its own, drawn in the
  maintainer's approved design (`docs/mockup-new-courses/Rodada2.dc.html`), client only. The full
  line, the slim panel (the compact sentence) and the empty state's tiles share one container: a
  gradient from a warm stop through the surface to the primary's subtle tint, a soft border, radius 16
  (14 slim), three static sparkles. The head is the 40 px icon tile (the enrolment icon at 18 px), the
  eyebrow ("Open for enrolment", sentence case, never capitals) and the summary; the groups are chips
  on a row of their own, indented to the text, with the count in a 26 px circle and a group of one
  showing its course muted; the × becomes a labelled close in the corner ("Hide", new string
  `news_hide_short`, named in full by `news_hide`), its cross alone on a block under 640 px and in the
  slim panel, where "See" is a pill beside it. Two new tokens, `--block_compass-news-warm` and
  `--block_compass-news-sand`, with dark values. The contrast test computes the eyebrow, the summary
  and the close on every stop of the gradient, light and dark, two brands (lowest 5.21:1), and a new
  rule test pins the groups' own row, the close's name, its narrow shape and the absence of any
  case transform. Twelve new mutation gates.
  The popover and the bottom sheet of "See" are the same family (same 2026042015): the panel's
  gradient and soft border, radius 14 (18 on top for the sheet), one sparkle, a head of the 34 px tile,
  the eyebrow and the summary, each group a card on the surface (the accent at 55 % on hover), the
  foot link in the accent's text at 700 and "Hide until the next sign-in" as the close's pill (cross
  and `news_hide_short`, still named by `news_hide`). The contrast test reads the popover's texts on
  every stop and on the row surface (lowest 5.21:1), and nine new mutation gates pin it.
- The calendar strip's open and close chevron is drawn in the box a course section's toggle uses,
  core's `btn btn-icon icons-collapse-expand` (2026042013), so the strip reads as expandable the
  way a section does, in each Moodle version's own look; hovering the strip's toggle rings the box
  as hovering a section's does.
- The React sources lint with no warning under core's eslint, which `mdl ci` runs over
  `js/esm/src` too (2026042012): the nested ternaries in `heading.ts`, the tier 3 column count and
  the filter line's active option became plain conditions or lookups, and the six component bodies
  whose render branches pass core's complexity cap (`Block`, `CalendarStrip`, `Explore`,
  `FilterLine`, `Row`, `RowCard`) carry an acknowledged `complexity` exception. No behaviour changes.
- Plugins directory readiness (2026042011): the package carries `LICENSE` beside `COPYING.txt`,
  both the GPL v3 text, and ships English only: `lang/pt_br` stays in git, in step with `lang/en`,
  but is left out of the release zip, and Portuguese reaches sites through AMOS. The tests that
  read the Portuguese pack check it where the plugin directory carries it. The Compass page's
  width cap keys on the page's own body class, `block_compass-page`, rather than the page's body
  id, so every selector of `styles.css` names the plugin. The README gains *Data stored*,
  *Settings* and *Translations* sections and lists the ninth web service, `block_compass_get_soon`.
  `tests/marketplace_readiness_test.php`, the fleet's copy, holds these rules.

### Fixed

- Tier 3's category index and the groups its links open clear Boost's fixed navbar (2026042023 on this
  branch, #100): the index stuck at the viewport's edge and a link landed its group's head behind the navbar.
  Both offsets read core's `--navbar-height`, and a theme without a fixed navbar keeps the plain half-rem margin.
- A course visit no longer rebuilds the calendar strip's cached entry on the next Up next or day (2026042017 on
  this branch, ported from the 5.3 branch, #89; the performance audit's item 5). `strip::revalidated()` compared the whole inventory stamp, whose last access
  moves on every course visit, so the commonest navigation (a course page, then the Dashboard) rebuilt the
  strip: the counts pass and its statements. The access field is now compared only when the entry's course set
  was bounded at `inventory_max`, where recency chooses the set; the enrolment and star fields and the group
  set are compared as before, so leaving, being suspended in or losing a course still rebuilds it. Measured on
  the 5.3 branch for a learner with 50 courses: `get_soon` after a visit 20 → 10 reads and 24 → 10 ms (warm: 9 reads,
  8 ms). Above `inventory_max` it still rebuilds. Held by four tests in `strip_test`, a budget test in
  `get_soon_budget_test` and three mutation gates.

- The open-for-enrolment line's title takes the section rung of the heading ladder: with the calendar
  off it is the block's first heading, and a card title's rung skipped a level (axe `heading-order`).
- Every write of `block_compass_calendar` (the strip's toggle, Up next's hide, the line's hide) holds
  Moodle's pending-JavaScript counter until it settles, so a reload right after it reads the new value.
- The block no longer downloads the site's whole AMD bundle a second time on a cold cache
  (2026042014). With the JS cache on, Moodle serves every AMD module name as that one bundle, and
  the block asked RequireJS for `core/ajax` while the page's own copy (`core/first`) was still
  downloading, so RequireJS fetched it again under the module's name. The block's one door to
  RequireJS (`amd.ts`) now waits for `core/first`, which the page has already asked for.
- Uninstalling the plugin removes every user's `block_compass_view`, `block_compass_explore` and
  `block_compass_calendar` preferences (`db/uninstall.php`, 2026042011): core's uninstall drops
  the settings, the task and the caches but leaves user preferences. The Course overview block's
  archive rows stay, since they are that block's.

## v5.3-r1 (2026100507) - 2026-10-22

First release for Moodle 5.3, on the `MOODLE_503_STABLE` branch (`main`), `MATURITY_BETA`. It carries
the features of v5.2-r1 below and depends on `local_unlistedcourses` from that plugin's
`MOODLE_503_STABLE` branch.

### Added

- The calendar strip's closed state (2026100502, the same work as v5.2-r1's 2026042001): the
  strip opens and closes from its heading and each user's choice is remembered; closed, it is
  one line of plain counts by period from the new read service `block_compass_get_strip_counts`
  (`calendar_start` decides the first state, closed by default). There is no permanent reload
  control any more: *Try again* and *Reload page* appear only once a load has failed. With
  `block_feedback_tracker` installed, the teaching view counts the submissions waiting from that
  plugin's ledger where it tracks the course (`calendar_grading`), and core's count reads the
  assignments' index. Details under v5.2-r1 below.
- The calendar strip scrolls across the whole window (2026100503, the same work as v5.2-r1's
  2026042002): one native scroller with a day every 50 px, five past days at home (three on a
  narrow block), two arrows over its ends, a map under the row that scrubs, hover only on a day
  wholly in view, and one mark per kind in four slots. Details under v5.2-r1 below.
- The calendar strip's visual pass and contrast (2026100504, the same work as v5.2-r1's
  2026042004): short action verbs with core's whole name in the title and the accessible name,
  two-line clamps and ellipses with their whole text in a title, the teaching line's grading cell
  and icon switch, and every fill paired with a text colour that keeps 4.5:1 in both colour modes,
  the lighting's dim included. Details under v5.2-r1 below.
- Up next (2026100506, the same work as v5.2-r1's 2026042008 and 2026042009; ADR-016): under
  the calendar, above tier 1, while something open is inside the horizon (`calendar_soon`: off,
  3, 6 or 12 hours; default 6), at most two rows with the clock time and a countdown, the
  activity, the course, the kind and the action, then one line for the rest that opens the strip
  on today. Under an hour the countdown is an amber pill and Today carries an amber ring; a
  meeting on now shows "Now · until" and an ink ring. The region slides in (none under reduced
  motion), can be hidden until the urgency rises, lights its course's card when pointed at, and
  announces a rise once. It asks the new read service `block_compass_get_soon` only when the gate
  carried by the counts opens, so a calm day costs no request; `get_strip` and
  `get_strip_counts` return each view's gate lists and the server's `now`, `get_day` returns
  `timeduration`, and the `block_compass_calendar` preference gains its `soon` member. The new
  component is declared in `js/esm/src/swizzle.json`, closed to theme overrides like the others.

### Changed

- *All courses* has the fleet's filter line (2026100505, the same work as v5.2-r1's 2026042006;
  ADR-015). One line holds the scope (All, New, Scheduled, Awaiting approval: a radio group of
  counted cells, a zero cell drawn only when chosen), the search, a favourites star that combines
  with the scope, **Filters** (the course field panel) and **Organise** (the sort: By category,
  A-Z, Recent), then the list/cards switch. The line folds on its own width in four steps:
  Filters loses its word, the search becomes an icon, then two lines with the scope on the second
  and the view inside Organise. The search grows over the line when the line is narrow, with a
  close button; it suggests filters (with the number each would show) and courses as you type,
  and `/` focuses it. The field values in force show as chips under the line, with *Clear all*
  from two. The panel opens as a popover under the line, or as a bottom sheet on a narrow block,
  and now starts closed. Pointing at a scope cell, the star, a panel option or a suggestion
  lights the courses it would keep; nothing is asked of the server for it. Above
  `inventory_max` the line shows no counts and asks nothing new. The four new components are
  declared in `js/esm/src/swizzle.json`, closed to theme overrides like the others.
- The remembered toolbar (`block_compass_explore`) is now `{sort, scope, star, cf, panel}`; a
  state stored with the old status chip is read as the matching scope, or as the star for
  Favourites.
- The institutional crests on cards come from the block's own hook,
  `\block_compass\hook\course_badges`, which any theme or plugin answers from its `db/hooks.php`;
  the block no longer names a theme (ADR-013, amendment of 2026-10-14). The answering component
  decides which courses the current user may see a crest for, the block keeps at most three a
  course and ignores answers for courses it did not ask about, and a listener that fails costs
  the crests, never the page. The *Show the theme's institutional badges* setting is offered
  while something answers the hook, and its description no longer names a theme.
- The modulepreload hints follow Moodle 5.3's import map. Each URL is the one the page's map
  resolves the module to: on 5.3 core modules and the bundle are served through the current
  theme (`@moodle/lms/theme-<theme>/...`), so the 5.2 URLs pointed at files the loader never
  requested. Modules core already preloads from the head (React) are no longer repeated, and
  `core/pending`, which 5.3's `react_autoinit` imports, is announced too: seven hints.
- A course queued for asynchronous deletion (5.3, *enablecourseasyncdeletion*) leaves every
  list at once, including for users who may see hidden courses, instead of staying in *All
  courses* until the cron deletes it. Core marks such a course without an event, so the block
  listens to the `before_course_deleted` hook, which drops the course's cache entry now and at the
  end of the request (an aborted deletion leaves the course live), and the entry records `deletioninprogress`.
- Cards and rows are painted with the colour behind the block: the block card on the Dashboard
  and the page background on the block's own page. Boost 5.3's page is light grey while its
  cards stay white, and the 5.2 surface would have turned the cards grey inside a white block.
- In dark mode the brand ink is mixed at 30 % instead of 35 %, so it keeps 4.5:1 on Boost
  5.3's raised card surface, which is lighter than the page.
- The build is Moodle 5.3's: each module has a minified file and a `.dev.js` twin with its map
  (the 5.2 `.js.map` files are gone), and `js/esm/src/swizzle.json` closes every component to
  theme overrides, because the page loads the bundle, which contains them all.

## v5.2-r1 (2026042010) - 2026-10-22

First release, for Moodle 5.2 only, on the `MOODLE_502_STABLE` branch, `MATURITY_BETA`. It needs
`local_unlistedcourses` 2026042003 or later.

### Changed

- Up next is shown (ADR-016, stage 13c; 2026042009). Under the calendar, above tier 1, while something open
  is inside the horizon:
  - **Rows:** at most two, each with the clock time and a countdown, the activity, the course, the
    kind and the action; the rest of the horizon is one "more" line that opens the strip on today.
  - **Urgency:** under an hour the countdown is an amber pill and Today's chip and disc carry an
    amber ring; a meeting on now shows "Now · until" with the action primary and an ink ring.
  - **Behaviour:**
    - It slides in (200 ms, none under reduced motion).
    - It can be hidden until the urgency rises, for the sign-in.
    - Pointing at a row lights its course's card.
    - A rise is announced once.
  - **Requests:** it asks only when the gate opens: none on a calm day.
  - **Services:** `get_strip` and `get_strip_counts` return each view's gate lists and the
    server's `now`.
- Up next's service, `block_compass_get_soon` (ADR-016, stage 13b; 2026042008). It is read-only
  and works for the current user only, in the user context and in a read-only session; it answers
  empty when the calendar or the horizon is off. It lists what is still open from now to the
  horizon (at most ten items, in `get_day`'s item shape) and returns the pruned gate lists. The
  client comes in 13c. `block_compass_get_strip_counts` also returns each view's `upcoming` and
  `events`.
- Up next, server side (ADR-016, stage 13a; nothing is shown yet, the service and the client
  follow). The closed line's counts carry the gate of Up next: `upcoming` holds the counted
  deadlines of today and tomorrow, and `events` holds the events as start and end pairs, so a
  meeting already in progress opens the gate too (`strip::gate_opens()`, `strip::gate_next()`).
  `soon::get()` lists what is still open from now to the horizon, never cached. It prunes from
  the gate what core just dropped (submitted, attempted, closed, ended). It starts the learning
  range at now, which spares core's action callbacks for the day's passed items. Also added:
  - the `calendar_soon` setting (off, 3, 6 or 12 hours; default 6);
  - the `soon` member of the `block_compass_calendar` preference (hidden until the urgency rises,
    for the sign-in);
  - the `cal_soon_*` strings, shipped with the calendar's strings;
  - `timeduration` on a day's items.
- The filter panel stays a popover where an ancestor would clip a fixed child (a `clip-path`,
  `transform`, `filter` or paint containment on the way up, as Moodle 5.3 puts on the open block
  drawer), instead of a bottom sheet that would be cut off and pass its clicks to the page
  (2026042007).
- *All courses* has the fleet's filter line (ADR-015). One line holds the scope (All, New,
  Awaiting approval, Scheduled: a radio group of counted cells, a zero cell drawn only when
  chosen), the search, a favourites star that combines with the scope, **Filters** (the course
  field panel) and **Organise** (the sort: By category, A-Z, Recent), then the list/cards switch.
  The line folds on its own width in four steps: Filters loses its word, the search becomes an
  icon, then two lines with the scope on the second and the view inside Organise. The search
  grows over the line when the line is narrow, with a close button; it suggests filters (with the
  number each would show) and courses as you type, and `/` focuses it. The field values in force
  show as chips under the line, with *Clear all* from two. The panel opens as a popover under the
  line, or as a bottom sheet on a narrow block, and now starts closed. Pointing at a scope cell,
  the star, a panel option or a suggestion lights the courses it would keep; nothing is asked of
  the server for it. Above `inventory_max` the line shows no counts and asks nothing new.
- The remembered toolbar (`block_compass_explore`) is now `{sort, scope, star, cf, panel}`; a
  state stored with the old status chip is read as the matching scope, or as the star for
  Favourites.
- The institutional crests on cards come from the block's own hook,
  `\block_compass\hook\course_badges`, which any theme or plugin answers from its `db/hooks.php`;
  the block no longer names a theme (ADR-013, amendment of 2026-10-16). The answering component
  decides which courses the current user may see a crest for, the block keeps at most three a
  course and ignores answers for courses it did not ask about, and a listener that fails costs
  the crests, never the page. The *Show the theme's institutional badges* setting is offered
  while something answers the hook, and its description no longer names a theme.

### Added

**My courses by relevance, in three tiers**

- *Continue where you left off*: the courses opened most recently, as full cards with image,
  progress and a button.
- *New enrolments*: courses enrolled in during the last `new_days` days and never opened, with
  the enrolment method and the enrolment deadline.
- *Starts soon*: enrolments that start later, soonest first, with an *Access from {date}* pill
  and a link to the course's enrolment page.
- *My favourites*: every course carrying core's course star, the same star the Course overview
  block sets.
- One ghost card closes the strips and counts every other course; a strip that overflows says
  so in its heading ("+4 new") and opens the full list on the matching filter.
- *All courses*: every course grouped by category, with a side index, a sort (category, name,
  last opened), a search with suggestions, and a list or a cards view, on the fleet's filter line.
- A scope (All, New, Awaiting approval, Scheduled), a favourites star and a filter panel with up
  to three course custom fields chosen by the administrator.
- Progress and the course image load only for the rows a learner can see.
- A *Dormant* group gathers courses not opened for `dormant_months`, with an *Archive all*
  control; an *Archived* group holds the courses removed from view.
- Archiving is the Course overview block's own "Removed from view": a course archived in one
  block is archived in the other.
- Enrolment applications through *Enrolment on application* (`enrol_apply`) are listed with an
  *Application under review* or *On the waiting list* pill, when `enable_pending` is on.
- Learners above `inventory_max` courses get a paged list: groups load 100 courses at a time
  and the search runs on the server.
- The view, the sort, the chips and the open filter panel are remembered for each user.
- "No completion configured" is said to teachers only.
- With a theme answering the `course_badges` hook, cards and rows show the course's institutional crests.
- A failed read retries itself, then offers *Try again* and *Reload page*. There is no
  permanent reload control: the way back appears only once a load has failed.

**Calendar strip** (off by default)

- A row of days above the first tier, from ten days ago to the end of next month, each day
  coloured by what it holds, on the Dashboard, the Compass page or both.
- The row scrolls across the whole window with a trackpad, touch or the keyboard, and scrolling
  asks the server nothing. It opens with five past days before today (three on a narrow block),
  a day every 50 px. Two arrows over the row's ends move two weeks at a time and are disabled at
  each end; *Today* returns; the month follows the days in view. A map under the row shows the
  whole window, today and the most relevant day ahead: press it to jump, drag it to move. A day
  opens on hover only when it is wholly in view, and a day partly hidden scrolls into view when it
  is pressed or focused.
- Under each day, one mark per kind of item present, never repeated: four at most, then "+N"
  for the further kinds. The day's sentence names every kind with its count in the same order.
- The strip opens and closes from its heading, and each user's choice is remembered.
  Closed, it is one line of plain counts by period: *Late, still open*, *Today*, *Tomorrow*,
  *This week* and *Later*; a period opens the strip on its days. Closed costs one small count
  and never the whole strip; `calendar_start` decides how the strip first shows (closed by
  default).
- Relevance weighting: graded work, starred courses and work due today or tomorrow weigh more;
  each user can switch it off.
- Three styles: dots, a ring and pulse bars.
- A *Studying* / *Teaching* switch for users who learn in some courses and teach in others,
  and an *Everything* / *To do* / *Events* filter, both remembered.
- Pointing at a day, focusing it or clicking it opens a day card with the day's items and the
  action buttons core's Timeline offers (a bottom sheet on a narrow block).
- The teaching view counts submissions waiting to be graded, in the group core shows the
  grader first. With `block_feedback_tracker` installed, the courses it tracks are counted from
  its own ledger and the closed line shows the submissions waiting too (`calendar_grading`);
  the two plugins define "waiting" differently.
- The calendar strip's cached entry records the language it was built in and is rebuilt when the
  user's language changes, so the days off, item names and action labels follow the interface.
- Weekends are hatched; with `block_feedback_tracker` installed, its academic calendar marks
  weekends, holidays and recesses.
- A future count that may still shrink reads "up to N" until the day is opened.
- Month, weekday and time names come from the language pack.
- Pointing at a first-tier card lights its days on the strip; opening a day outlines its cards.
- Only activities the user can see are counted; hidden and completed courses are left out.
- Long text keeps its layout in every language: a day's action button shows a short verb
  (*Attempt*/*Responder* for a quiz, *Answer*/*Responder*, *Submit*/*Enviar*, *Start*/*Iniciar*,
  *Grade*/*Avaliar*, *View*/*Ver*, or *Open*/*Abrir* for a workshop or a long name of another
  activity) instead of core's name ("Tentar responder o questionário agora"), with core's name as its
  tooltip and after the verb in its accessible name; the grading action says *Avaliar* in Portuguese,
  not core's *Nota*; item names and a list row's date stop at two lines and pills, chips, course short
  names and a holiday's note at one, each with its whole text as a tooltip; the header keeps the month
  beside the toggle when the switches wrap; a failure notice moves its two controls under the message
  instead of breaking them.
- The closed teaching line leads with a *To grade* cell (with `block_feedback_tracker`'s ledger):
  pressing it opens the strip on the days with grading work, and pointing at it outlines the cards of
  the courses where submissions wait. The Studying/Teaching switch shows two icons beside the title,
  each with its name and a tooltip on hover and keyboard focus (Escape hides it); a narrow block and
  the open strip keep the words. The line stays on one row when it fits; otherwise its cells move to a
  second row whole and the periods show their short names (*Late*/*Atrasadas*). On a phone the grading
  cell has a row of its own above the five periods.
- Every number on the strip reads in light and dark mode: today's day and period keep their dark disc
  and its text when nothing is due and under the pointer, a past day's number is legible on a busy day
  in dark mode, and pointing at a course card quiets the other days and periods by lowering their
  colour instead of fading them, so their numbers stay readable; a disabled *Today* or arrow is greyed
  rather than faded.

**The Compass page**

- `/blocks/compass/index.php`, behind `enable_page`: the block alone on the theme's page,
  offered as a start page for the site and for each user.
- The page title can be hidden from sight (`hide_page_title`) and kept for screen readers.

**Administration and scale**

- Eight read-only web services that do not hold the session lock, each with a read budget
  enforced by a test.
- Core's count of submissions waiting is read through the assignments' index, not by a scan of
  every submission.
- Seven application caches; a shared in-memory store (Redis) is recommended for all of them.
- An optional nightly task pre-warms the course lists of recently active users.
- The client is one React bundle, announced with preload hints only where the block renders.

### Notes

- Privacy: three user preferences of its own (`block_compass_view`, `block_compass_explore`,
  `block_compass_calendar`); deleting an account drops that user's cached entries at once.
- Accessibility: WCAG 2.2 AA, checked by axe in every Behat scenario and by static rules over
  the client; dark mode is supported.
- Languages: English and Brazilian Portuguese.

### Upgrading from a development build

There is no upgrade path from the date-numbered development builds (`2026090400` to
`2026101400`, never published): this release is a fresh install. A site that ran one of those
builds sets the stored version back, then upgrades; its settings are kept:

```sh
php admin/cli/cfg.php --component=block_compass --name=version --set=2026041999
php admin/cli/upgrade.php
```

A site that installed a build of this release from its branch upgrades in place: `2026042000` to
`2026042009` from `MOODLE_502_STABLE`, `2026100500` to `2026100506` from `MOODLE_503_STABLE`.
