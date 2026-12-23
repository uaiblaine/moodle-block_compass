# Review context for block_compass

`block_compass` ("Compass") is a Dashboard block that replaces a long "My courses" list
with three tiers for the logged-in learner: courses to continue, new and favourite, and a
filterable, grouped inventory of every course the learner is enrolled in. It also offers
the same content as a standalone page (`index.php`) that can be chosen as a start page, and,
when an admin turns them on, a calendar strip with an Up next list and an open-courses line.
It targets Moodle 5.3 only (`$plugin->supported = [503, 503]`), and **defines no database
tables of its own**: it reads core enrolment, course, completion, calendar and favourites data,
keeps derived copies in the Moodle caches, and stores four user preferences. It depends on
`local_unlistedcourses`, whose `access::classify_enrolment()` decides what each of the
viewer's own enrolment rows means (enrolled, starting later, an application awaiting a
decision or on the waiting list), and whose program answer (`classes/local/programs.php`,
ADR-030) says which of the viewer's courses are locked in a program.

## Who is trusted

- Site administrators are fully trusted; the plugin settings (thresholds, optional
  features) are admin-only.
- The one capability is `block/compass:myaddinstance` (system context, `captype` write,
  default `user`, cloned from `moodle/my:manageblocks`, no `riskbitmask`). It only lets a
  user put the block on their own Dashboard. The block is applicable to the Dashboard
  only and allows a single instance.
- There is no teacher, manager or administrator view: every endpoint answers for **the
  current user and nobody else**. Any code path that accepts a user id, or lets one user
  read another user's courses, progress or favourites, is a finding.
- Course names, category names and course custom field labels are untrusted input
  (teachers and managers set them).

## Surfaces

- 10 web service functions, all `read`, all `ajax`, session-based, none registering a
  capability in `db/services.php`: `block_compass_get_attention`, `get_inventory`,
  `get_inventory_rows`, `search_inventory`, `get_card_details`, and for the calendar and the
  open-courses line `get_strip`, `get_strip_counts`, `get_day`, `get_soon`, `get_news`. Each calls
  `require_login()`, rejects guests, validates the user context of `$USER`, and accepts
  no user id. `get_card_details` takes a batch of course ids and answers only for those in
  which the caller holds an enrolment row that `local_unlistedcourses` classifies as enrolled
  (everything), or as a later start or an application (image and crests only). Writes (favourites, archiving
  a course) are not ours: the browser calls core's own services and preference routes.
- Page script: `index.php` (`require_login()`, guests refused, redirects to the Dashboard
  while the page setting is off).
- Hooks: three callbacks in `db/hooks.php` (a preload hint at the top of the body on the
  Dashboard and on the block's own page; an extra start-page option; `before_course_deleted`,
  which drops the course's cache entry and marks it as being deleted in memory, never writing
  a claim of the deletion). The first two catch `\Throwable` on purpose so a half-upgraded
  copy cannot break every request.
- Event observers (`db/events.php`) only drop cache entries or bump a stamp, never write
  data: course created, updated and deleted, category updated and deleted, custom field
  events, completion events, enrolment instance events, `local_unlistedcourses` course and
  category state events (the open catalogue), and the access events (role assigned and
  unassigned, user enrolment updated and deleted, group and cohort member added and removed,
  user deleted) that drop one user's strip and news entries. Those deletes are queued and sent
  in batches by `classes/local/pending_deletes.php` (at 200 entries, after 5 seconds on a
  later event, before the same process reads that user's entry, and at shutdown); a killed
  process loses its queue and the entries' TTL (30 minutes) is the bound (ADR-001). The
  capability observers (`capability_assigned`, `capability_unassigned`, `role_deleted`) bump a
  site-wide capability generation that makes every stored `news` and `calendarstrip` entry
  stale, since those entries embed what a capability allowed.
- One scheduled task, `warm_active_users`, which does nothing unless an admin turns on
  `enable_prewarm`; it only fills caches and keeps its own cursor in plugin config.
- Nine application caches (`db/caches.php`): `coursemeta`, `categorymeta`, `coursefields`,
  `filterfields`, `inventory`, `details`, and for the calendar and the open-courses line
  `calendarstrip` (per user, 30 minutes), `catalogue` (one key for the whole site: the open
  courses that may be named on a push surface) and `news` (per user, 30 minutes). They hold
  copies of data core already shows the same user; `calendarstrip` and `news` hold localised
  text and record the language they were built in.
- Optional display of enrolment applications awaiting approval needs `enable_pending` and
  the `enrol_apply` plugin installed; otherwise the code path is inert.
- With `show_theme_badges` on, cards and the open-courses line show the crests that answer
  the block's own hooks, `\block_compass\hook\course_badges` and `category_badges`, for the
  ids the block asks about; the answering component applies its own rule of who may see them,
  the block names no theme, builds no URL, keeps at most three a course, drops a crest that is
  malformed or not an address on this site, and ignores answers for ids it did not ask about.
  Two more hooks are answered the same way: `category_link` (where a group of open courses
  leads; kept only when on this site) and `course_kinds` (the course custom field that
  classifies courses, only while it is visible to everyone).
- The calendar strip (`get_strip`, `get_strip_counts`, `get_day`) and Up next (`get_soon`)
  list the viewer's own deadlines and events, filtered by core's own calendar callbacks and
  visibility; for a teacher they count submissions waiting to be graded in the courses the
  teacher may grade. The optional `block_feedback_tracker` ledger
  (`classes/local/calendar/tracker_grading.php`) is read for that count only when the plugin
  is installed, and only for the assignments asked; core's counter answers for the rest.
- No file serving, no outbound HTTP, no SQL built from user input (every statement uses
  placeholders and `get_in_or_equal`), no evaluation of user input. The client is React
  under `js/esm`; `dangerouslySetInnerHTML` appears only for icon markup that the server
  renders from `pix_icon`, never for course data.
- Privacy provider: metadata plus `user_preference_provider` for the four stored
  preferences (`block_compass_view`, `block_compass_explore`, `block_compass_calendar`,
  `block_compass_tier1`; each JSON is validated member by member on read); a test pins `component_is_compliant()`.

## Facts that look like findings but are by design

- **Hidden courses follow core's rule.** A course with `visible = 0` is listed only for a
  holder of `moodle/course:viewhiddencourses`, evaluated once per request. Every course
  shown in the tiers is one the viewer holds an enrolment row in: an active one everywhere, and
  in the third tier also one that starts later, an application of their own, or a course
  locked in one of their programs, each linking to the course's enrolment page (or the
  program page) with no progress, star or archive control. The one deliberate exception is
  the open-courses line (`get_news`), which lists courses the viewer may *join* (open for
  enrolment, starting in the band, discoverable by the viewer, not a course they already
  hold a row in), grouped by category with a link and no progress.
- **"Archived" courses reuse the Course overview block's preference**
  (`block_myoverview_hidden_course_<id>`), so archiving here and there agree. These rows
  are never deleted on uninstall because they belong to the learner and to core's block.
- **Favourites are core's star**, written by core's service from the browser. Core does not
  check enrolment on that write; Compass does not show a favourite on a course the user
  left, because its queries join active enrolments.
- **Course and category names enter `PARAM_TEXT` return fields through
  `format_string(..., ['escape' => false])`**, so a bare `<` in a name cannot fail the
  whole response; React escapes on output. Image URLs are `PARAM_URL`.
- **Own SQL lives only in `classes/local/`**, the plugin's rule being that each statement
  carries a `LIMIT` or is an aggregate. `$DB` outside that directory is a finding; a new
  unbounded query is one too.
- Return structures are an allowlist: a field added to a shared builder must be declared
  in the returns of every function that uses it.

## De-emphasise

- `js/esm/build/**` is generated output of `js/esm/src/**`; review the source.
- `docs/**`, `PLAN.md`, `mutations/**`, `lang/**` and `tests/**` carry no production
  behaviour.
- Visual details of `styles.css` and the Mustache templates, unless they show data the
  viewer should not see.
