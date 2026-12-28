Compass (block_compass)
=======================

[![Moodle Plugin CI: main (Moodle 5.3)](https://github.com/uaiblaine/moodle-block_compass/actions/workflows/ci.yml/badge.svg?branch=main)](https://github.com/uaiblaine/moodle-block_compass/actions/workflows/ci.yml?query=branch%3Amain)
[![Moodle Plugin CI: MOODLE_502_STABLE (Moodle 5.2)](https://github.com/uaiblaine/moodle-block_compass/actions/workflows/ci.yml/badge.svg?branch=MOODLE_502_STABLE)](https://github.com/uaiblaine/moodle-block_compass/actions/workflows/ci.yml?query=branch%3AMOODLE_502_STABLE)

My courses by relevance, in three tiers, with a calendar strip above them. Built for very
large sites.

![The Compass block on a Dashboard: the open calendar strip and Up next above strips of course cards, the open-for-enrolment line between them, and the ghost card counting the remaining courses and the one archived](docs/screenshots/dashboard.png)

The standard Course overview block sorts courses by time: start and end dates. On sites where
most courses have no end date and no completion rule, that turns into one long "in progress"
list, expensive to build and hard to scan. Compass sorts the same enrolments by **relevance**:
what I was doing, what just arrived, what I marked as mine, and what is due.

- **Calendar strip** (optional). Closed, one line of counts by period; open, a scrolling row of
  days, from ten days ago to the end of next month (it opens on the last five, three on a
  phone), each coloured by what it holds and weighted by relevance. Pointing at a day opens its items with the actions the Timeline block offers.
- **Open for enrolment** (optional, `news_enabled`). A line of its own that tells each user
  which courses they could join start soon, grouped by a reference category (a category of one
  names its course), with a link to each and a × that hides it until the next sign-in. It counts
  only courses that are visible and listed, start inside a band of days around today and offer
  the user a way to enrol now, and never one where the user already holds an enrolment of any
  status or a role.

  ![The open-for-enrolment line on a busy day, one sentence (8 courses start by 15 December) with See and a hide button, and the list See opens: the categories as links with their counts, a category of one naming its course, a link to every open course and Hide](docs/screenshots/open-courses.png)
- **Tier 1, attention.** Full cards (image, progress, button) in four strips: *Continue where
  you left off*, *New enrolments*, *Starts soon* and *My favourites*. A strip that overflows
  says so in its heading ("+4 new").
- **Tier 2, frontier.** One ghost card that only counts: "+87 other courses". Counting is
  cheap; rendering is not. A line under the count names the courses a program still holds back and
  the *Hidden* and *Archived* groups of *All courses* when they hold something ("2 not yet released ·
  3 hidden · 1 archived"), and when every other course
  fits the strips the card is drawn for that line alone, as *Explore all*, so those groups are
  never out of reach.
- **Tier 3, exploration.** *All courses*, grouped by category, with a side index and one filter
  line: a scope, a search that suggests as you type, a favourites star, filters, Organise (a grouping and a sort) and a
  list or cards view. Rows fetch their progress and image only once they are on screen. Courses
  gone quiet gather in a *Dormant* group, courses hidden from students in a *Hidden* group shown
  only to those who may see them (a course's own teacher, as in the Course overview block), and
  archived ones in an *Archived* group shared with the Course overview block. Where a theme or
  plugin tells kinds of course apart (an event, a trail), each card and row says its kind. In the
  list view every row is two lines of one height: the course's name on one line (the whole name
  on hover) with the star and the archive control at its end, then one line of what qualifies it,
  in this order: the kind and *New*, the status label, *Hidden from students*, the course's first
  institutional crest (the cards show them all), when it was last opened, and the progress bar.
  That line never wraps: on a narrow block the date gives way first, then the bar narrows, then
  the chips, and the rest is cut at the line's end.

Compass owns no database tables: favourites are core's course star, archiving is the Course
overview block's "Removed from view", caches go through MUC and per-user state through user
preferences (see *Data stored*). The server ships a shell and the browser renders it (React); the shell
also draws the first strips' outline from the shape the user's last visit left (`block_compass_tier1`), so
the page does not jump when they load. Every web service has a query budget enforced by an automated test.


The calendar strip
------------------

![The open calendar strip: a scrolling row of days coloured by load with five past days, today marked, floating arrows over the row's ends, a map under it, one mark per kind of item below each day, then the legend and the relevance switch](docs/screenshots/calendar-strip.png)

The strip is off by default (`calendar_enabled`). When on, it sits above the first tier on the
Dashboard, on the Compass page, or on both (`calendar_where`), and loads after the first tier so
the cards always paint first.

- **Open or closed.** The strip's heading opens and closes it, and each user's choice is
  remembered; `calendar_start` decides how it first shows to someone who never chose (closed by
  default). Closed, the strip is one line of plain counts by period: *Late, still open*, *Today*,
  *Tomorrow*, *This week* (the five days after tomorrow) and *Later*. A period opens the strip on
  its days, and Today and Tomorrow also open that day's card. A closed strip asks only for these
  counts, never for the whole strip; closing an open strip asks nothing. A count made before the
  strip was opened that day has no *Late* period yet and says so.

  ![The closed strip: one line of counts for Late, Today, Tomorrow, This week and Later](docs/screenshots/calendar-line.png)
- **Up next.** Under the strip, open or closed, at most two rows show what is still open in the
  next hours: an assignment about to be due, a quiz about to close, an event about to start. Each
  row has its time, a countdown (amber under an hour), *Now* for an event that is on (one longer than
  a day, on the day it starts only), and the action; the ring on *Today* in the strip marks the same moment. It appears only while something
  is inside the horizon (`calendar_soon`) and asks nothing on a calm day. A reader can hide it
  until the urgency rises.

  ![Up next under the closed strip: an event on now and an assignment due in 40 minutes with its countdown, the ring on Today above](docs/screenshots/calendar-soon.png)
- **Scrolling.** The row holds the whole window and scrolls with a trackpad, touch or the
  keyboard (arrows, Page Up and Down, Home and End), asking the server nothing. It opens with five
  past days before today (three on a narrow block); two arrows over its ends move two weeks at a
  time, *Today* returns, and the month follows the days in view. A map under the row shows the
  whole window, today and the most relevant day ahead: press it to jump, drag it to move. Under
  each day, one mark per kind of item present, at most four, then "+N" more kinds.
- **Relevance.** Graded work, starred courses and work due today or tomorrow weigh more than a
  plain event; work that is late weighs little and closed work is not shown. Each user can
  switch the weighting off and see days by count alone; `calendar_relevance` sets the starting
  value.
- **A day card.** Hovering a day wholly in view, focusing it or clicking it opens a card listing
  the day's items, with the buttons core's Timeline offers, such as "Add submission". A click
  pins the card as a dialog; Escape closes it. On a narrow block it opens as a bottom sheet. Each
  item's button carries a short verb for what core's Timeline would do: Submit, Answer, Attempt,
  Grade, View or Open.

  ![A day card open over the course cards: the day's items with their action buttons (Attempt, Submit, View)](docs/screenshots/calendar-day-card.png)

- **Studying and Teaching.** A user who learns in some courses and teaches in others gets a
  switch between the two views; which courses are learning ones follows the site's graded roles
  (`gradebookroles`). The teaching view counts the submissions waiting to be graded, in the same
  group core's grading page shows that teacher first, beside the class's deadlines; a teacher
  in no group of an activity in separate groups, without access to all groups, is shown no
  grading work for it, since core's grading page lets them grade none of it. An
  *Everything* / *To do* / *Events* filter narrows either view. Both choices are remembered per
  user. Closed, the teaching line counts grading work only with `block_feedback_tracker` (below),
  as a *To grade* cell before the periods; without it, it counts the class's deadlines and
  events, and grading shows once it is open. The switch is two icons (Studying, Teaching) where
  the header is narrow.

  ![The Teaching view of the strip, open: the Studying and Teaching switch, days carrying grading work, and today's card pinned with six submissions waiting to be graded and the Grade button](docs/screenshots/calendar-teaching.png)

  ![The teaching line, closed, on a site without block_feedback_tracker: the icon switch, then Today, Tomorrow, This week and Later, and a note that grading work shows when the strip is open](docs/screenshots/calendar-line-teaching.png)

  The picture above is from a site without `block_feedback_tracker`. Where that plugin is
  installed and covers the teacher's courses, the line also carries the *To grade* cell, a divider
  and then the periods; the *To grade* cell and the days off from its calendar are not in any
  picture here.

- **Three styles** (`calendar_style`): dots, a ring per day (fewer days at once), or pulse bars.

  ![The same row drawn in the ring and pulse styles, side by side](docs/screenshots/calendar-styles.png)

  The pulse style draws each day's load as a bar, red where late work is still open:

  ![The pulse style: a bar per day sized by its load, red bars on days with late work still open, hatched weekends under the day names](docs/screenshots/calendar-pulse.png)

  ![The pulse style with a day card pinned: two graded quizzes due tomorrow, a submission to do and events](docs/screenshots/calendar-pulse-card.png)

- **Weekends and days off.** Empty weekend days are hatched. With
  [`block_feedback_tracker`](https://github.com/uaiblaine/moodle-block_feedback_tracker)
  installed, its academic calendar decides instead: its weekends, holidays and recesses, each
  named in the day's card.
- **Honest numbers.** A count of future work that may still shrink (an item already submitted,
  an activity that will close) is announced as "up to N" until the day is opened. Only
  activities the user can see are counted, and hidden and completed courses are left out.
- **Linked to the cards.** Pointing at a first-tier card lights the days that hold its course;
  opening a day outlines the cards of its courses. While a card is pointed at, the days that do
  not hold its course dim their fills; their numbers stay legible.

  ![Pointing at a course card: its days are ringed, the other days dim](docs/screenshots/calendar-dim.png)
- **Readable everywhere.** Month, weekday and time names come from the language pack, and every
  mark keeps its contrast in dark mode.

  ![The open strip with a day card pinned, in dark mode](docs/screenshots/calendar-dark.png)


All courses and the Compass page
--------------------------------

![All courses on the Compass page: the filter bar on one row (the scope with its counts, the result count, the star, Filters, Organise and the list/cards menu, and the search icon), the category index with the open group's link tinted and Archived last, and the first group open as a list of two-line rows (the name, with the star and the archive, then the chips, the state, the date and the progress bar)](docs/screenshots/explore.png)

*All courses* opens from the ghost card or from a strip's "+N" link. The ghost is there whenever
*All courses* has something tier 1 does not show, its *Hidden* and *Archived* groups included: a
teacher whose every course is hidden, or a learner whose other courses are all archived or held
back by a program, gets it with no count, as *Explore all* over the line naming them. Above it sits one compact
filter bar, 40 px tall, the one the Dimensions family's plugins share, in this order:

- **The scope**: All, New, Awaiting approval (with `enable_pending`) and Scheduled, each with its
  count. One is checked; the arrow keys move between them. A scope that would keep no course is
  left out unless it is the one checked; All always stays.
- **The number of courses the list shows** (not in the degraded paged mode, which shows no counts).
- **The star** (with `enable_favourites`): only the favourites, combined with the scope, so
  New and the star together are the new favourites.
- **Filters** (with `filter_fields`): a panel of the course custom fields the administrator
  chose, at most three, one value per field, the fields combined. Each field starts with *Any*,
  which releases it; one with more than eight values is a list with a search of its own. Its badge
  counts the values in force; at its foot, *Clear filters* releases everything and *Show N* closes it on the list.
- **Organise**: two independent choices, *Group by* (*Category* or *No grouping*) and *Sort by* (*Name* or
  *Most recent*); a list too large to load at once is always grouped by category.
- **View**: a menu of *Cards* and *List*.
- **The search**: an icon that opens the field in place, with an eraser for its text. `/` opens
  it while the bar is on screen; Escape, or leaving it empty, closes it.

The star, Filters, Organise and View are icons in one capsule beside the count. The panel and the
menus open as popovers under the bar; on a phone the panel is a sheet from the bottom of the screen. The
values in force and the star show as chips on a row under the bar, each with a cross to remove it,
and *Clear all* from two chips up; a search left in force once its field has closed shows as a chip
too. The scope stays on the bar and needs no chip.

![The Filters panel open under the bar with Hybrid chosen: each field's label above its values with their counts (Modality: Any, Online, In-person, Hybrid; Level: Any, Intermediate, Advanced), Clear filters and Show 4; Filters carries a badge of 1 and the chip Modality: Hybrid sits under the bar](docs/screenshots/explore-filters.png)

![The Organise menu open under the bar: Group by, with Category and No grouping, then Sort by, with Name and Most recent, the chosen one of each ticked](docs/screenshots/explore-organise.png)

The search suggests as you type, in one list under the line: first the **filters** (a scope,
the star, a field's value) whose name or field matches the text, each with the number of courses
it would leave, then up to five **courses** whose names match, accents and case ignored. Choosing
a filter applies it and empties the field for the next one; choosing a course opens it. Before
anything is typed, the list offers up to five filters, the largest first, under
*Start with a filter*. The arrow keys walk the list, Enter chooses and Escape closes it.

![The search opened in place at the bar's end with "on" typed, the scope's counts following it: under Filters, Online (12) and In-person (1) of the Modality field; under Courses, Facilitating Online Discussions, Creating Digital Content, Differentiated Instruction in Practice, Instructional Coaching Cycles and Instructional Leadership Foundations, the matched letters marked](docs/screenshots/explore-search.png)

**The bar folds to the width of the block, not of the screen**, in two steps measured on the bar
itself: everything on one row (the Compass page on a desktop); or, where that does not fit, the
scope on a line of its own under the controls, its choices sharing the width (a phone, the block
drawer, a narrow column). There, while the search is open, its field takes the first line. The chips
wrap to further lines rather than scrolling.

![All courses on the Dashboard, a search and a filter in force: only All with its count of 3, the result count, the star, Filters with a badge of 1, Organise, View and the search icon; under it the chips Modality: Hybrid and Search: instruction with Clear all, and the three courses left as two-line rows](docs/screenshots/explore-filtered.png)

![All courses on the Dashboard at 500 px, the narrow step: the result count, the star, Filters, Organise, View and the search icon on the first line, the scope on a line of its own after them, the group's rows two lines each](docs/screenshots/explore-narrow.png)

On a phone the Filters panel opens as a bottom sheet:

![All courses on a phone with Filters pressed: the panel as a bottom sheet with the Modality and Level values, Clear filters and Show 38, the list rows above it two lines each](docs/screenshots/explore-phone.png)

**Pointing at a filter previews it.** A mouse or a pen on a scope, the star, a panel value or a
suggestion, or the keyboard's focus on one, rings the courses on screen that it would keep,
combined with the filters already in force, and dims the others. The dim changes colours, never
transparency, and its text is checked for contrast in light and dark mode. A finger has no hover
and previews nothing, and a control that would only widen the list previews nothing either.

![The mouse on the New scope: Financial Accounting and Leadership and Team Dynamics, the new courses of the open group, ringed; Project Management Fundamentals dimmed](docs/screenshots/explore-preview.png)

An enrolment that starts later is a row with an *Access from {date}* status label; an application through
*Enrolment on application* (`enrol_apply`) is a row with an *Application under review* or *On the
waiting list* status label; a course a program (`tool_muprog`) still holds back is a row with a *Not yet
released* status label and the date it opens, or "Released after the previous step", and leads to the page of
the learner's program. A **Programs** scope, drawn only for a learner in a program, lists every course of
their programs, released or not, and a course a program has just released counts as new from the release.
Compass asks `local_unlistedcourses` for the learner's programs on every request, keeps no copy and prints
no program name. Every row and card carries the star and an archive control; *Dormant* has an
**Archive all** control. A course hidden from students (`visible = 0`) is listed only to a viewer
holding `moodle/course:viewhiddencourses` in that course, as core lists it, and then only in the
*Hidden* group, never in its category: the group shows its count with the others and loads its
rows when opened, like *Archived*; a search opens neither, the server's search of a long list
covers neither, and the Name and Most recent sorts list neither. An archived hidden course
stays in *Archived*, marked *Hidden from students*; inside *Hidden* no row is marked, the heading
says it. When a `course_kinds` listener names the course's kind, the cards and the list rows draw
it before *New*, both as light chips ("Event", "New"), the kind's icon before its word when the listener
gives one; the default kind, *course*, is never drawn. A card whose course has no image draws its kind's
icon as a watermark on the cover (a graduation cap for an ordinary course), and a course of a kind the
listener calls dated, such as an event, states its start date (or its first and last day) under its name. The line is remembered per user (grouping, sort, scope, star, filters and whether
the panel is open, which starts closed), the search text excepted. In the full list, no filter,
suggestion or preview asks the server anything.

A learner with more courses than `inventory_max` (default 250) gets the same list in **paged
mode**: groups start closed with their counts, open 100 courses at a time, and the search runs
on the server. The scope, the star and the suggestions then carry no counts, since nothing is
counted before a group's rows arrive. The server is asked for one scope at a time (Favourites
while the star is pressed) and the browser narrows the rows it holds by the rest; the course
suggestions are the server's search hits. Nothing is configured per learner.

![The Compass page: the block's content alone, from the calendar strip and Up next through the strips of course cards to the ghost card](docs/screenshots/page.png)

With `enable_page` on, `/blocks/compass/index.php` shows the block's content alone, on the
theme's page without block regions. While it is on, "Compass" is offered under *Site
administration > Appearance > Navigation > Start page for users* and in each user's home page
preference, unless the block type is hidden under *Manage blocks*. Off, or while the block type is hidden, the
page redirects to the Dashboard.
Guests are sent to the front page.

![Compass on a phone: the strip with three past days and a peek of the next, and a day card as a bottom sheet](docs/screenshots/mobile.png)

The cards count their columns from the block's own width (three, two or one), so the block works
in the block drawer and on a phone as well as on a wide Dashboard.


Requirements
------------

| Branch | Moodle | PHP | Maturity | Latest release |
|---|---|---|---|---|
| `main` (= `MOODLE_503_STABLE`) | 5.3 | 8.3 or later | Beta | v5.3-r6 |
| `MOODLE_502_STABLE` | 5.2 | 8.3 or later | Beta | v5.2-r6 |

Each branch supports exactly one Moodle version (`$plugin->supported`); its version number is in
`version.php` and each change is listed in `CHANGELOG.md`. Moodle 4.5 and 5.1 are not supported: the
client is React, which core builds and serves from 5.2 on.

- **Required: [`local_unlistedcourses`](https://github.com/uaiblaine/moodle-local_unlistedcourses)**
  from the branch matching your Moodle version (`MOODLE_502_STABLE` for 5.2, version 2026042003
  or later; `MOODLE_503_STABLE`, its `main`, for 5.3, version 2026100517 or later). It decides
  what each enrolment means (enrolled, starting later, awaiting approval, on the waiting list),
  and Compass asks it rather than keeping a rule of its own. Install it first.
- PHP's `intl` extension, which Moodle itself requires.
- **Moodle 5.3.1 or later on 5.3** (any 5.2 release on 5.2). Compass saves every choice a viewer
  makes (the calendar strip open or closed, the view, the filter line, the first tier's settled
  shape, archiving a course) through core's user preference route on Moodle's REST API,
  `POST /r.php/api/rest/v2/core_user/current/preferences`. On Moodle 5.3.0 that API needs a
  Composer library, `league/oauth2-server`, which the package downloaded from moodle.org does not
  carry (it has no `vendor/` folder): without it every call to the route answers an empty error
  500, no preference is saved, core's own included, and Compass puts the choice back with a notice
  (see *Troubleshooting*). Moodle 5.3.1 removed that dependency
  (MDL-90494), and 5.2 never had it, so neither
  needs Composer for Compass. On 5.3.0, update core, or run at the root of the Moodle checkout (one
  level above `public/`):

  ```sh
  composer install --no-dev --classmap-authoritative
  ```

  A site that does run Composer runs it again after every core update, so that `vendor/` matches
  the core.
- Configuring the router on the web server is **not** required. With `$CFG->routerconfigured`
  false, Moodle's default, core calls the route through `r.php`, which needs only that the web
  server pass the path after `r.php` to PHP (`PATH_INFO`; on nginx, `fastcgi_split_path_info`).
  Set `$CFG->routerconfigured = true` only once the web server rewrites `/api/...` to `r.php`;
  set without that rewrite, every call answers 404.
- Recommended: a shared in-memory cache store, Redis by preference (see *Cache stores*).
- Optional: *Enrolment on application* (`enrol_apply`) for the applications awaiting approval;
  *Programs* (`tool_muprog`, with its `enrol_muprog`) for the courses a program still holds back and the
  *Programs* scope;
  `block_feedback_tracker` for the academic calendar of the strip; a theme or plugin that answers
  the block's `course_badges` or `category_badges` hook for the institutional crests (*Course crests*, under
  *Settings*).


Installation
------------

**From a release.** Download the zip attached to the
[GitHub release](https://github.com/uaiblaine/moodle-block_compass/releases) for your Moodle
version (`v5.2.0.N` for 5.2, `v5.3.0.N` for 5.3; up to the sixth release of each, `v5.2-rN` and
`v5.3-rN`) and install it through *Site administration > Plugins > Install plugins*, or unpack it so
that the plugin sits in `blocks/compass` (the zip holds a `compass/` folder).

**From Git.** Clone the branch for your Moodle version into `blocks/compass` under Moodle's
public directory (`public/` in a 5.2 or 5.3 checkout):

```sh
# Moodle 5.2
git clone -b MOODLE_502_STABLE https://github.com/uaiblaine/moodle-local_unlistedcourses.git public/local/unlistedcourses
git clone -b MOODLE_502_STABLE https://github.com/uaiblaine/moodle-block_compass.git public/blocks/compass

# Moodle 5.3
git clone -b MOODLE_503_STABLE https://github.com/uaiblaine/moodle-local_unlistedcourses.git public/local/unlistedcourses
git clone -b MOODLE_503_STABLE https://github.com/uaiblaine/moodle-block_compass.git public/blocks/compass
```

Then run the upgrade (`php admin/cli/upgrade.php`, or visit *Site administration >
Notifications*). See [Installing plugins](https://docs.moodle.org/en/Installing_plugins).

The block works without configuration. Learners add it through *Edit mode > Add a block* on
their Dashboard, or an administrator adds it to the default Dashboard under *Site
administration > Appearance > Default Dashboard page*.


Settings
--------

![The calendar strip section of the Compass settings page, from Show the calendar strip to Up next: how far ahead](docs/screenshots/settings.png)

*Site administration > Plugins > Blocks > Compass* (each setting is stored as `block_compass/<name>`):

| Setting | Default | What it does |
|---|---|---|
| `attention_max` | 3 | Cards per strip in the first tier. |
| `new_days` | 30 | Days an unopened enrolment stays *New*. |
| `enable_favourites` | on | The *My favourites* strip and the star. Off hides them; core's favourites are untouched. |
| `group_depth` | 1 | Category depth that forms the groups of *All courses*. A category hidden or unlisted for the viewer, or whose course list they may not see (`moodle/category:viewcourselist`), heads no group: the course is listed under its own category. |
| `inventory_max` | 250 | Above this many courses, *All courses* switches to paged mode. |
| `enable_search` | on | The search of the filter line in *All courses*, with its suggestions. |
| `show_index` | on | The side index of categories, on wide blocks; it ends with the Archived group when the viewer has archived courses. |
| `dormant_months` | 12 | Months without a visit before a course moves to *Dormant*. |
| `default_view` | list | The view of *All courses* for a user who never chose (list or cards). |
| `hide_block_title` | off | Render the block without its title; the headings move one level up. |
| `show_category` | on | The category line above the course name on cards. |
| `show_theme_badges` | on | Institutional crests on cards; offered only while a theme or plugin answers the `course_badges` or `category_badges` hook. |
| `enable_page` | off | The Compass page and its offer as a start page. |
| `hide_page_title` | off | Hide the Compass page's heading from sight, keeping it for screen readers. |
| `filter_fields` | none | Course custom fields offered in the *Filters* panel of *All courses*: *Dropdown menu* and *Checkbox* fields visible to everyone, at most 3. None, and the line has no Filters. |
| `enable_pending` | off | List the learner's applications through `enrol_apply`. Does nothing without that plugin. |
| `progress_source` | Compass, for each learner | How a card's progress is computed when it is not cached: by core's rule, with the group and profile restrictions checked for the one learner, or by Moodle core's own function, which lists every group member per restricted activity. Both give the same percentage; choose Moodle core only if a Moodle upgrade ever makes them differ (see *Progress and Moodle core* below). |

**Calendar strip**

| Setting | Default | What it does |
|---|---|---|
| `calendar_enabled` | off | Show the strip. Off, it costs no request and no query. |
| `calendar_where` | Dashboard and the Compass page | Where the strip shows: both, the Dashboard only, or the Compass page only. |
| `calendar_sources` | deadlines, course, group and site events | What the strip counts: deadlines and grading work, course events, group events, site events, personal events, category events. |
| `calendar_soon` | 6 hours | The horizon of Up next: off, 3, 6 or 12 hours. Off draws nothing and asks nothing. |
| `calendar_style` | dots | How each day is drawn: dots, ring or pulse bars. |
| `calendar_relevance` | on | The starting value of each user's relevance switch. |
| `calendar_start` | closed | How the strip first shows to someone who never opened or closed it: open (the row of days) or closed (counts by period). |
| `calendar_grading` | Feedback Flow where it tracks the course | Offered only with `block_feedback_tracker`: where the teaching view's count of submissions waiting comes from. |

**Open for enrolment**

| Setting | Default | What it does |
|---|---|---|
| `block_compass/news_enabled` | off | Show the line. Off, it costs no request and no query. |
| `block_compass/news_depth` | 1 | The category level, counted from the top, that courses group under (1 to 4). A course in a shallower category groups under its own. |
| `block_compass/news_past` | 7 days | How many days after its start date a course still counts (none: from today, 7, 14 or 30), in the site timezone. |
| `block_compass/news_ahead` | 30 days | How many days after today a start date still counts (14, 30, 60 or 90), in the site timezone. |

**Progress and Moodle core.** A card's progress is core's course progress: the activities with
completion the learner sees on the course page, less those reserved for groups, groupings or
profiles the learner is not in. Moodle core decides the last part by listing every member of each
group, and every holder of the exemption capabilities, once per restricted activity; Compass asks
the same question for the one learner, from the learner's own groups. A test compares the two for
every learner of a course built to hold every case of core's rule, and a second test fails when
Moodle changes the core code the rule follows. After upgrading Moodle,
`php blocks/compass/cli/core_parity.php` says whether the site's core is the one the rule was
checked against; if it is not and progress ever differs from the course's own, set
`progress_source` to *Moodle core* until a Compass release that follows it.

**`block_feedback_tracker` integration.** When that plugin is installed, the strip reads its
academic calendar for weekends, holidays, recesses and school days on a weekend; without it,
weekends are core's *Weekend days* calendar setting. It also counts the submissions waiting to be
graded from the plugin's own ledger, in the courses the plugin tracks (a Feedback Flow block on
the course, a visible course unless its *Process hidden courses* is on), and from Moodle core
elsewhere; `calendar_grading` can keep Moodle core for every course. The two definitions of
waiting differ: the ledger counts a submission answered in the gradebook as answered, a team
submission once per member, files a student in several groups under the group joined most
recently, and leaves out a suspended enrolment only at its next sweep. Its README lists every
difference under *What counts as pending*. Only with the ledger does the closed strip show
grading work, led by the number of submissions waiting.

**Pre-warming (optional)**

| Setting | Default | What it does |
|---|---|---|
| `enable_prewarm` | off | Run the nightly task *Pre-warm the course inventory of recently active users* (04:00 site time, at a random minute). |
| `prewarm_days` | 7 | Warm only users active within this many days. |
| `prewarm_budget_seconds` | 10 minutes (minimum 1 minute) | Time budget per run; an unfinished sweep resumes the next night. |

Pre-warming moves the cost of building a learner's course list from their first visit of the
day into the night. It helps only very large sites, and only with a shared cache store: on a
multi-node site without one, the cron node warms a file cache no web node reads.

### Cache stores

Compass keeps nine MUC application caches (`coursemeta`, `categorymeta`, `coursefields`,
`filterfields`, `inventory`, `details`, `calendarstrip`, `catalogue`, `news`). Map all nine to a **shared in-memory
store, Redis by preference**, under *Site administration > Plugins > Caching > Configuration*:
add a Redis store instance, then use *Edit mappings* on each Compass definition, or set the
store as the default application store. The block works without it, but every web node then
rebuilds each user's caches in its own file store, and performance on a large site degrades
severely. The settings page repeats this notice.

The user's `calendarstrip`, `news` and `details` entries that role, enrolment, group, cohort and
completion events drop are deleted in batches, one delete per cache for up to 200 users, so an
enrolment sync or a cohort of 10,000 users does not send a delete per event to the store. A batch
is sent when it holds 200 entries, at the end of the process, at the next event once the oldest
pending delete has waited more than 5 seconds, and before the same process reads or writes one of those
entries. Another web node may therefore serve such an entry until the request that changed the user's
access ends. In a cron or CLI process the window is the gap to the next such event once the oldest delete
has waited 5 seconds, or until the process ends: 5 seconds is a floor, not a bound (measured on a two-node
cluster with events 8 seconds apart, the entry stayed 8 seconds). A process that is killed before then
never sends its batch, and the entries wait for their own TTLs (30 minutes for the strip and the news, one
hour for the progress). Deleting an account drops its entries at once.

After a course, enrolment method or discoverability change the shared `catalogue` entry is deleted, and
the next requests that miss it rebuild it; nothing serialises the rebuild across web nodes. On the
two-node cluster the number of concurrent rebuilds levelled off at 6 to 9 whatever the number of waiting
requests (8 CPUs; on production hardware, the web tier's concurrent PHP workers), each one statement of about one
sequential scan of `{course}` (18.5 ms for 101,206 courses). A burst of 64 requests added about 50 ms at
the median compared with the same burst on a warm entry. That is tens of milliseconds once per change, so
the block takes no lock. Revisit it on a site where such changes arrive many times a minute while very
many requests are in flight, or where `{course}` is far larger than that fixture.

Core's static acceleration in a cache checks no TTL, so a cron or CLI process keeps the copy of a shared
entry it has read (`coursemeta` keeps 50) for as long as it lives: a CLI loop kept answering a course as
visible for the 15 seconds a category was hidden. A web request lives too short for that. The only
long-lived reader in the block is the pre-warm task, which fills caches and renders nothing for learners.

**Course crests**

Compass names no theme. To draw a course's institutional crests it dispatches its own hook,
`\block_compass\hook\course_badges`, once per response with the ids of the courses it is
about to draw, and any theme or plugin answers from its `db/hooks.php`:

```php
// db/hooks.php of the answering component.
$callbacks = [
    [
        'hook' => \block_compass\hook\course_badges::class,
        'callback' => \theme_example\hook_callbacks::class . '::course_badges',
    ],
];

// classes/hook_callbacks.php: answer only for courses the current user may see.
public static function course_badges(\block_compass\hook\course_badges $hook): void {
    foreach (my_crests_for_the_viewer($hook->get_courseids()) as $courseid => $crests) {
        $hook->add_badges($courseid, $crests); // A list of ['url' => string, 'alt' => string].
    }
}
```

The answering component decides which courses the current user may see a crest for; Compass
keeps at most three a course and ignores an answer for a course it did not ask about. The
contract is the hook class's docblock and ADR-013 decision 9, amended 2026-10-14.

**Course kinds: icons and dates from any theme or plugin**

Compass names no theme here either. Which course custom field tells courses from events, trails or
any other offering, and how each kind looks, is answered through `\block_compass\hook\course_kinds`
by whatever theme or plugin listens, with as many kinds as its field has options:

```php
// db/hooks.php of the answering component.
$callbacks = [
    [
        'hook' => \block_compass\hook\course_kinds::class,
        'callback' => \theme_example\hook_callbacks::class . '::course_kinds',
    ],
];

// classes/hook_callbacks.php: answer from code and lang strings only; Compass asks on every response.
public static function course_kinds(\block_compass\hook\course_kinds $hook): void {
    $hook->set_field('offering'); // A course custom field of the select type, visible to everyone.
    $hook->add_kind(1, 'course', get_string('course'), get_string('courses'), 'fa-graduation-cap');
    $hook->add_kind(2, 'event', get_string('kind_event', 'theme_example'), get_string('kind_events', 'theme_example'),
        'fa-calendar-day', true);
    $hook->add_kind(3, 'workshop', get_string('kind_workshop', 'theme_example'),
        get_string('kind_workshops', 'theme_example'), 'fa-screwdriver-wrench', true);
}
```

`add_kind($value, $key, $one, $many, $icon = null, $dated = false)`: the select's stored value, a key of
1 to 20 lowercase letters, the nouns for one and for many in the current language, then optionally
the kind's icon, one Font Awesome class core ships (`fa-` and lowercase words joined by hyphens, at
most 40 characters; anything else is dropped and the kind kept without an icon), and whether a course
of the kind is dated: its cards then state the course's start date, or its first and last day. A kind
with no icon is drawn as its word alone and draws no watermark. The first listener to name a field
wins (set the callback's `priority` in `db/hooks.php` to come first), and so does the first kind given
to a value. The contract is the hook class's docblock, ADR-019 decision 4 and ADR-029.

**Boost Union settings that change the cards**

Compass draws the fleet's course card (its covers, its progress row, its completed seal) under any
theme. When the site's theme is [Boost Union](https://moodle.org/plugins/theme_boost_union), or a
child theme of it such as Dimensions, three of Boost Union's course overview settings decide
Compass's cards as well as Boost Union's own: the cards of the first strips and of *All courses* in
its cards view, and the rows of *All courses* in its list view. They apply only under Boost Union
or a child theme, and only while Boost Union is installed; Compass adds no setting of its own for
them, and under any other theme it keeps its own rule (progress shown, images shown, the theme colour
for a course with no image). An administrator finds them under *Site administration › Appearance ›
Boost Union › Look*, tab *Dashboard / My courses*.

- **Show course progress** (`courseoverviewshowcourseprogress`). *No* removes the progress row and
  its percentage from every Compass card and row. A completed course keeps its green *Completed*
  seal and the green base of its cover.
- **Course image source** (`courseoverviewimagesource`). Decides the picture of a course that has
  no course image of its own, which Compass asks the theme for once the card is on screen (in the
  same request as its progress). With *Course image with pattern fallback* (the default) that is
  the theme's generated pattern (with Dimensions, the course category's cover); with *Course image
  with fallback image* and a fallback image uploaded, every such course shows that image.
- **Show course images** (`courseoverviewshowcourseimages`). With *Card* unchecked the cards are
  drawn without their cover: the *New* chip, the crests and the star move to a row at the top of
  the card, over a thin top edge in the theme's primary colour, green once the course is completed.
  With *List* unchecked the rows of the list view lose their thumbnail and get the same edge at
  their start. *Summary* changes nothing in Compass, which has no summary view.


Capabilities
------------

- `block/compass:myaddinstance`: add the block to one's own Dashboard (and, for administrators,
  to the default Dashboard). Default: authenticated user. The block lives on the Dashboard only,
  so there is no `addinstance` capability.

The block also asks core's own capabilities, each at the context core asks it at:

- `moodle/course:viewhiddencourses`: a hidden course in *All courses* and in the cards' details, as in
  core's own course lists. The first strips and their counts list visible courses only, for every
  viewer: a hidden course is in *Hidden* alone, and the ghost's line counts it there.
- `moodle/category:viewcourselist` and `moodle/category:viewhiddencategories`: whether a category may
  head a group of *All courses* or of the open-for-enrolment line, and whether its events are in the
  calendar strip.
- `mod/assign:grade`, each activity's own view capability, `moodle/course:viewhiddenactivities`,
  `moodle/course:ignoreavailabilityrestrictions`, `moodle/site:accessallgroups` and
  `moodle/course:viewhiddengroups`: what the calendar strip counts and lists, for a learner and for a
  teacher.
- `moodle/course:isincompletionreports`, with the exemptions above: a card's progress, by core's rule.


Web services
------------

Ten read-only functions, callable over AJAX after login, never by the guest account. Each
answers for the current user (none accepts a user id) and runs without the session lock on a
site that enables read-only sessions:

| Function | Purpose |
|---|---|
| `block_compass_get_attention` | The first tier: strips, ghost counts and notices. |
| `block_compass_get_inventory` | *All courses*: every course grouped by category, or the group headers in paged mode. |
| `block_compass_get_inventory_rows` | Paged mode: one page of up to 100 courses of one group. |
| `block_compass_search_inventory` | Paged mode: up to 50 courses matching a search. |
| `block_compass_get_card_details` | Progress and image for up to 24 courses on screen. |
| `block_compass_get_strip` | The calendar strip: per-day counts for the window. |
| `block_compass_get_strip_counts` | The calendar strip closed: plain counts by period. |
| `block_compass_get_day` | One day of the strip: its items with core's actions. |
| `block_compass_get_soon` | Up next: the items still open from now to the horizon (`calendar_soon`). |
| `block_compass_get_news` | Open for enrolment: the groups of courses the user could still join, starting inside the band (`news_enabled`). |

Writes go to core's own services: the star through `core_course_set_favourite_courses`, the
view, the filter line, the strip's choices, the first strips' shape and archiving through core's
user preferences.

**Hooks.** Compass listens to three of core's hooks (`db/hooks.php`): the top of the body, where it
adds preload hints for its modules on the pages that show it; the default home page, where it offers
its own page; and a course about to be deleted, where it drops that course from its shared cache. It
also dispatches four hooks of its own, under `classes/hook/`, for other plugins and themes to answer.
A site where nothing listens pays nothing, and a listener that throws costs the response only that
answer (the exception is reported to developers): no crests, core's own links, every course counted
as a course.

- `\block_compass\hook\course_badges` (crests on cards, see *Course crests*). Dispatched once per
  response that draws cards, with the ids of the courses about to be drawn; the listener answers
  with `add_badges($courseid, $badges)`, a list of `['url' => ..., 'alt' => ...]` per course. Compass
  keeps at most three a course, drops a crest whose address is not on this site and cleans the
  alternative text to `PARAM_TEXT`. Never dispatched while *Show the theme's institutional badges on cards* is off.
- `\block_compass\hook\category_badges` (the crest of each group of the open-for-enrolment line).
  Dispatched once per response of that line with the ids of the categories it names, never while
  *Show the theme's institutional badges on cards* is off. The listener answers with `add_badges($categoryid, $badges)` in the
  same shape; Compass keeps the first crest of a category whose address is on this site and cleans
  the alternative text to `PARAM_TEXT`. A listener of either crest hook makes the setting appear.
- `\block_compass\hook\category_link` (where a category in the open-for-enrolment line leads).
  Dispatched once per response with the categories of the groups shown (0 for the root, "See every
  course open for enrolment"), the first and last day of the line's band (`Y-m-d`, site timezone)
  and the viewer's id; the listener answers with `set_url($categoryid, $url)` for the ids it can
  serve. Compass keeps an address only when it is on this site (`PARAM_LOCALURL` under the site
  address); anything else, and every id left unanswered, links to core's category page.
- `\block_compass\hook\course_kinds` (which custom field tells courses from other offerings, such
  as events). Dispatched when the open catalogue is built (for the field alone) and once per
  response of the open-for-enrolment line (for the nouns in the current language); it receives
  nothing. The listener names one course custom field of the select type by its shortname with
  `set_field()` (a plain shortname, `PARAM_ALPHANUMEXT`) and describes the stored values it gives a
  kind to with `add_kind($value, $key, $one, $many, $icon = null, $dated = false)`: the select's 1-based
  option index, a key of 1 to 20 lowercase letters, the noun for one and for many, cleaned to `PARAM_TEXT`
  and never empty, and optionally the kind's Font Awesome icon and whether it is dated (*Course kinds*,
  above). Also dispatched once per response of *All courses* that ships rows.
  Values sharing a key count together; a value given no kind, and a course with no value, count as
  `course`. The first listener to name a field wins, and so does the first kind given to a value.
  Compass uses the field only while it is visible to everyone; made teachers-only, retyped or deleted,
  it turns the kinds off.

None of the four sends personal data except the viewer's id that `category_link` receives: they
receive course or category ids and return crests (an image address and its alternative text), URLs
or field and kind names, and a listener answers only for courses and categories the current user may
see. Listeners are called on every `get_news` response and every batch of card details, outside any
cache, so they must answer from cached or already-loaded data in one batch, never with a query per
id, and must not reflect user-entered text into the addresses they return: Compass checks that an
address is on this site, not what it contains.


Data stored
-----------

**Database tables: none.** The plugin has no `db/install.xml`. What it keeps is:

| What | Where | What it holds | How long | What removes it |
|---|---|---|---|---|
| `block_compass_view` | User preference | The view of *All courses* the user chose: list or cards. | Until changed | Uninstalling the plugin; deleting the account |
| `block_compass_explore` | User preference | The filter line of *All courses* as the user left it: grouping, sort, scope, star, filters and whether the panel is open (never the search text). | Until changed | Uninstalling the plugin; deleting the account |
| `block_compass_calendar` | User preference | The strip as the user left it: studying or teaching view, filter, relevance switch, open or closed, the level at which the user hid Up next and whether the user hid the open-for-enrolment line, each for that sign-in: the hidden states keep the session's login time (`$USER->currentlogin`) and lapse at the next sign-in. | Until changed | Uninstalling the plugin; deleting the account |
| `block_compass_tier1` | User preference | The shape the first strips last settled to on the Dashboard and on the block's own page, so the next page holds their place before they load: which strips showed, how many cards each (at most 24) and whether any showed progress, whether the more-courses card and the applications notice showed. No course, name or date. Written by the browser only when the shape changes. | Until changed | Uninstalling the plugin; deleting the account |
| `inventory` | MUC cache, per user | The user's enrolment rows as integers (course, dates, status, last access, star, whether the course is completed and, for an application awaiting approval, its enrolment method's id) and the stamp that tells whether they are still current; no course data. | 24 hours | Its TTL; deleting the account; purging caches |
| `details` | MUC cache, per user and course | The user's progress percentage in a course, or that completion is not tracked for them. | 1 hour | Its TTL; the user's completion of an activity or the course (batched, see *Cache stores*); deleting the account; purging caches |
| `calendarstrip` | MUC cache, per user | The strip's counts per day of the user's calendar events, completion and grading work, the course ids behind each day, the sets of courses and groups a day reuses, the days opened, the first day, the timezone and the sign-in it was built for, the next instant one of the user's enrolments starts or ends, and the capability generation it was built under. Beside it, the random mark of the build that made it, dropped with it. | 30 minutes | Its TTL; a change of the user's role, enrolment, group or cohort (batched, see *Cache stores*); the start or end of one of the user's enrolments; a change of any role's capabilities; deleting the account; purging caches |
| `news` | MUC cache, per user | The open-for-enrolment line's answer for the user: up to 20 groups (category, count, link, with the category and course names already formatted in the user's language) and the sign-in, language, catalogue digest and capability generation it was built from. Beside it, the random mark of the build that made it, dropped with it. | 30 minutes | Its TTL; a change of the user's role, enrolment, group or cohort (batched, see *Cache stores*); a change of any role's capabilities; deleting the account; purging caches |
| `catalogue` | MUC cache, shared | The courses that are visible and listed, start inside the band and offer an enrolment route open now: course, category and start date, up to 500. No personal data. | Rebuilt after a course, enrolment method or discoverability change, and at most every 10 minutes | Core's events; purging caches |
| `coursemeta`, `categorymeta`, `coursefields` | MUC caches, shared | Course and category names, dates, visibility and custom field values: no personal data. | At most 10 minutes, and until the course, category or field changes | Core's events (after the commit); its TTL; purging caches |
| `filterfields` | MUC cache, shared | The course custom fields the filters use: no personal data. | Until a custom field changes | Core's events; purging caches |
| `prewarm_cursor`, `prewarm_since`, `prewarm_lastsweep` | Plugin configuration | Where the pre-warming task stopped (a user id), the activity window it walks and when it last finished a sweep. Site state. | Until the next run | Uninstalling the plugin |
| `capgeneration` | Plugin configuration | A random token that changes whenever a role's capabilities change (a definition, an override, a deleted role), so the per-user strip and line entries built before it are rebuilt. Site state, no personal data. | Until the next role change | Uninstalling the plugin |

Two kinds of row the block writes belong to core and stay core's: the favourite star is
`core_favourites` (component `core_course`), written through `core_course_set_favourite_courses`,
and archiving writes the Course overview block's `block_myoverview_hidden_course_<id>`
preferences. Compass never stamps a core row with its own component. Courses, enrolments,
progress and calendar events are read, never copied, except into the caches above.

Compass sends nothing to any external service, sets no cookie, uses neither `localStorage`,
`sessionStorage` nor IndexedDB, and ships no tracking or analytics code: everything it keeps is in the
places listed above.

**Events the block observes** (`db/events.php`). To keep the caches above in step, Compass observes
core's events for courses (created, updated, shown at the start date or hidden at the end date, deleted),
course categories (updated, deleted), enrolment instances and user enrolments, course custom fields, role
assignments, role capabilities (a definition or an override changed, a role deleted), group and cohort
membership, module and course completion, and account deletion, plus two events of `local_unlistedcourses`
(a course's or a category's state changed). Each observer deletes the block's own cache entries, by key
(`classes/observer.php`), with two exceptions: the custom field ones empty the two field caches, and the
role capability ones write the block's own `capgeneration` setting. None writes to another core table or logs anything. When an account is
deleted it drops that user's entries, as *A data deletion* below says.

**A data export** (*Site administration > Users > Privacy and policies*) carries the four
preferences: the view as its label, the filter line, the strip and the first strips' shape as the
JSON the user's browser wrote. The caches are not exported: they hold copies of core data that core's own export
carries. The star and the archive are exported by `core_course` and `block_myoverview`.

**A data deletion** of the user's own context removes every preference of the user through
core's user provider (`core_user\privacy\provider` deletes all of the user's `user_preferences`
rows), the four of Compass among them. Deleting the account removes them as well, and Compass drops
that user's `inventory`, `details`, `calendarstrip` and `news` entries at once;
whatever the account deletion cannot reach expires with the TTLs above. **Uninstalling** the
plugin removes its configuration, its task, its caches and the four preferences of every user;
the archive rows stay, since they are the Course overview block's.


Accessibility
-------------

The bar is WCAG 2.2 AA. Core's axe check runs inside every Behat scenario, scoped to the block,
and a static test reads what axe cannot (headings, names of icon-only controls, focus, target
sizes, contrast tokens for dark mode). A real screen reader and Windows forced-colours mode have
not been tested. Details: [ADR-008](docs/adr/008-accessibility-docs-and-release.md).


Performance
-----------

Every web service has a database-read budget asserted by a PHPUnit test: the first tier costs at
most 7 reads with the shared caches warm and a page of *All courses* or a search at most 3, each
plus one read of the web-service layer, and a calendar strip already cached costs 2 and a day of it opened before 4 (above
`inventory_max` courses, any course visit since then builds it again). Where courses are
grouped under an ancestor of their category, *All courses* asks `local_unlistedcourses` whether that ancestor may
be named: one read more, or four while the site has an unlisted category. On
PostgreSQL with over a million enrolments, an ordinary user's first paint took under 6 ms of
database time. The budgets are the block's own reads: they are asserted with the theme badges switched
off, so the listeners of the block's hooks (see *Hooks*) add theirs. On a two-node cluster whose theme
(theme_dimensions) answers the course badge and kind hooks, `get_attention` cost 16 to 19 reads warm for the
student viewers (13 for a course-level teacher), web-service layer included; for the 50-enrolment viewer, 7 of
the 16 were the theme's (6 context reads and 1 custom field read). Those are that site's figures; another
theme adds a different number. Methods, numbers and their dates
are in [`docs/perf/`](docs/perf/); the reasoning in [`docs/adr/`](docs/adr/README.md).

### Sizing

A Dashboard load makes these requests of the block's own: `get_attention`; `get_card_details`, only
when a card's progress is still pending; one request carrying both `get_strip_counts` (or `get_strip`
when the calendar strip is open) and `get_news`, through core's batched AJAX (`get_news` goes alone
when the calendar is off, and `get_strip_counts` alone while the open-for-enrolment line is hidden; a
read the batch did not answer is asked again on its own); and `get_soon`, only when its gate opens.
Each request pays Moodle's per-request bootstrap. One write is rare: core's preference route saves `block_compass_tier1` only when the first
strips settled to a shape other than the one stored (a strip gaining or losing cards), never per load. On the development stack the cheapest web service (`core_session_time_remaining`) took
24.5 ms, and the block's reads 26 to 65 ms warm; that is a development-stack number, so measure on
your own hardware. The cache stores that keep the reads cheap are under *Cache stores* above.

The client is one ES module, `js/esm/build/bundle.js` (about 199 KB, 63 KB compressed), announced in
the page with seven `modulepreload` hints beside core's own and served through core's import map with
the site's JavaScript revision, so a browser keeps it until the next upgrade or cache purge. The
release package carries no `.dev.js` files and no source maps: with developer debugging on, core
serves the production files instead.

The block's web services declare `readonlysession`, which core honours only when
`$CFG->enable_read_only_sessions` is true. Set it in config.php (`$CFG->enable_read_only_sessions = true;`)
or as a row of the site configuration, `php admin/cli/cfg.php --name=enable_read_only_sessions --set=1`:
core loads that configuration into `$CFG` before the session starts, and the configuration row was
measured to work. It is not on any admin page. Without it, one viewer's
requests wait for each other on the session lock, and on a Dashboard the block's reads also wait
for core's own. Measured on the development stack with four concurrent `get_attention` calls: sharing one session, 19
requests a second and a 95th percentile of 989 ms (1,467 ms at eight calls); on separate sessions,
59 to 69 requests a second and 75 to 192 ms. Measured on the two-node cluster (96 calls of a 50-enrolment
viewer, Redis sessions, the flag set as a configuration row): sharing one session without the flag, 36.8
requests a second and a 95th percentile of 346 ms at four concurrent calls, 40.3 and 765 ms at eight; with the
flag, 140.3 and 32.8 ms at four, 207.3 and 43.2 ms at eight, the same as separate sessions. The two sets come
from different hardware and fixtures; compare each set with itself. Before enabling it, map every cache definition in
session mode to a store other than the session store: core refuses to start a session otherwise.
*Site administration > Reports > Performance overview* shows a check that says whether the flag is set.

Redis memory, measured on the two-node cluster (core 5.3.1) after a pre-warm sweep of 3,008 users, with the
store instance on PHP's `serialize()` and no compressor: a typical user (5 enrolments) costs about 5.9 KB for
the three per-user entries as Redis stores them (hash field and TTL member): `inventory` 2,336 bytes,
`calendarstrip` 2,471 and `news` 1,097. A shared `coursemeta` entry takes 463 bytes per course read and a
`categorymeta` entry 370 per category. The inventory grows with the enrolments, about 157 bytes each: the
entry's value measured 8,149 bytes for 50 enrolments, 47,403 for 300 and 157,452 (157 KB) for 1,000. Re-encoding
the stored values with igbinary gave 878 bytes against 1,869 for the mean inventory and 68,005 against 157,452
for the 1,000-enrolment one, so igbinary roughly halves an entry; that is computed, the store's serializer
was not switched, and the CPU cost was not measured. Switching it needs the extension on every web and cron
node and a purge of the stores.


Troubleshooting
---------------

- **The block is not shown.** It renders only for logged-in, non-guest users.
- **"JavaScript is required".** The browser renders the block; JavaScript is not optional.
- **Slow Dashboard on a large site.** Check that the nine cache definitions are mapped to a
  shared in-memory store, not the default file store.
- **All courses opens with every group closed.** The learner has more than `inventory_max`
  courses: that is paged mode.
- **A course vanished from All courses.** Look in the *Dormant*, *Hidden* and *Archived* groups
  at the end of the list; a course removed from view in the Course overview block is under
  *Archived*, and a course hidden from students is under *Hidden* for its teachers and absent for
  its students. The first strips never list a hidden course, for anyone: the ghost's line counts
  it under *Hidden*.
- **No calendar strip.** Check `calendar_enabled` and `calendar_where`; the strip shows only
  where it is configured, and only after the first tier has loaded.
- **"Your choice could not be saved, so the calendar is back as it was."** (or *Your choice of view
  could not be saved.*) Core's preference route refused the write. In the browser's developer
  tools, find the `POST` to `.../api/rest/v2/core_user/current/preferences` and read its status.
  A 404 means the web server does not pass `PATH_INFO` to `r.php`, or `$CFG->routerconfigured` is
  true without the rewrite. An empty 500 on Moodle 5.3.0 is the missing `league/oauth2-server`
  (see *Requirements*); on any other version, the PHP error log names the cause.


Development
-----------

- Development happens on `main` (Moodle 5.3, identical to `MOODLE_503_STABLE`); fixes are
  carried to `MOODLE_502_STABLE`, whose `version.php` and CI workflow differ on purpose.
- Tests: PHPUnit (a behaviour test and a budget test beside every web service), Behat smoke
  scenarios with core's axe step, and mutation gates (`mutations/gates.conf`, one guard per
  line with the test that must fail when the guard is removed).
- CI runs [moodle-plugin-ci](https://github.com/moodle-an-hochschulen/moodle-workflows) for each
  branch's Moodle version, on PHP 8.3 and 8.4 against PostgreSQL and MariaDB, with the static
  gates at zero warnings.
- The client is TypeScript and React under `js/esm/src`, built into `js/esm/build` (tracked,
  including the bundle and its manifest). On Moodle 5.3 the build also writes a `.dev.js` twin
  of each module and `js/esm/src/swizzle.json`, which declares every component closed to theme
  overrides: the page loads the bundle, so an override of a single module would never apply.
  The twins and the source maps stay in git and out of the release package (`.gitattributes`).
- Design decisions: [`docs/adr/`](docs/adr/README.md). Measurements: [`docs/perf/`](docs/perf/).
  Changes: [`CHANGELOG.md`](CHANGELOG.md).


Credits
-------

The shape of a shell block rendered in the browser follows the sibling plugin
`block_dimensions`.


Translations
------------

The English strings and the Brazilian Portuguese translation (`lang/pt_br`) are maintained in
this repository and ship in its downloads and release zips. The package in the Moodle plugins
directory carries English only, as the directory requires; sites that install from there get the
translation through [AMOS](https://lang.moodle.org/).


License
-------

This plugin is licensed under the [GNU GPL v3 or later](http://www.gnu.org/copyleft/gpl.html).

Copyright: 2026 Anderson Blaine
