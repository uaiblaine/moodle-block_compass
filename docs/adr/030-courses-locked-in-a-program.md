# ADR-030: Courses locked in a program, the Programs scope and a release as the enrolment date

**Status:** Accepted (2026-12-06). Written with the code, on the owner's three requests of 2026-12-05 (below); the
owner answered the three questions on 2026-12-06: under the Programs scope a released course opens the course; tier 1
shows no locked card; the open-courses line offers a course of a program only to a viewer outside it.
**Date:** 2026-12-06
**Phase:** phase 3 of the fleet's "locked in a program" effort (phase 1 in `local_unlistedcourses`, phase 2 in
`theme_dimensions`). 5.3 only (`main` = `MOODLE_503_STABLE`): programs are a 5.3 plugin family.
**Amends:** ADR-013 (the situations of tier 3 gain a fifth, `locked`, which is not a relationship of the provider's
four but its per-course program answer), ADR-015 decision 1 (the scope gains a fifth cell, drawn only for a viewer
with programs), ADR-002 (an inventory row gains a thirteenth integer).

## Amendment 1 (2026-12-06): tier 1 opens the door to the locked courses

Checked in a browser with a learner holding one released step and two locked ones: the server listed the locks
right, but the learner had no way into tier 3, because the ghost card is drawn only for active courses left over or
for the special groups. Tier 1 now counts the courses the provider calls locked: the situations statement already
brings a program's suspended rows in courses the learner holds no active enrolment in, so attention collects the
visible, unarchived ones at no read and asks `programs::locked_among()` (the provider's statements, only for such a
learner; nobody else is told of the locks). `counts.locked` draws the ghost (`ghostDrawn()`) with the line "N not yet
released" first, before Hidden and Archived. A hidden locked course stays out of the count, as decided below. This
answers question 2 in part: tier 1 shows no locked card, only the door and its count.

## Context

The owner, 2026-12-05: in Compass the state line has "awaiting approval"; add another state, "locked in the program"
(or something shorter); add "Programs" to the filters, and the click leads to the program's page. And: the program
blocks do not have Compass's relevance yet; a course just released by the program goes to the New enrolments band,
for instance. "Programs" could read as "every course of my programs": correct, every course; what tells the courses of
a program the learner is in apart is the "A liberar" state badge. One course may be in several programs.

A program (tool_muprog) enrols its learner through enrol_muprog: at the allocation, one row per course, suspended;
when the program releases a course (the allocation has started and the previous step is complete) its sync activates
the row, a write that moves `status` and `timemodified` alone. So, before this ADR:

- a course the program holds back is a suspended row, which no situation of tier 3 lists: the learner did not see it;
- a released course's `timecreated` is the allocation date, months back, so it never entered New.

`local_unlistedcourses` 2026100517 answers the first question for the current user (`access::get_program_courses()`,
`locked` per course with the provider's precedence: any active, scheduled or awaited relationship wins over the
program; `programs[]` with each program's raw name, its own lock and its release date) and owns the page that leads a
learner to their program (`access::program_page_url()`). The theme reads the same two doors (phase 2).

## Decision

1. **One door, `classes/local/programs.php`.** The only reader of the two provider functions. It asks only for the
   current user (`$userid === $USER->id`; the provider reads `$USER`) and only when the viewer's inventory holds a row
   on an instance of the `muprog` method (`inventory::PROGRAM`), so a viewer without programs pays no statement. Its
   answer is never cached, by any store of the block, shared or node-local: an allocation that ends changes no
   enrolment row, so no stamp can see it. It is taken after the inventory entry on every request, from the shared
   database (at most two statements, memoised by the provider for the request). `locked` is read as given; the block
   never derives it and never names a class of tool_muprog or enrol_muprog.
2. **A fifth situation in tier 3, `programs::LOCKED`.** A course the provider calls locked that no other population
   listed (its strongest row is suspended) joins the listed courses, built from its earliest row (`inventory::any_row()`),
   with the archive honoured as the other populations honour it and the course's visibility through `course_meta` as
   for any course. Its row carries `lock`: the release date for the reader (`strftimedatefullshort`) or `''` for
   "after the previous step". Every course of the viewer's live programs, locked or released, carries `purl`, the
   provider's page (`PARAM_LOCALURL`). A locked course is not enrolled: no star, no progress, no archive control, no
   favourites chip, never dormant, never new.
3. **The pill, "Not yet released" / "A liberar"**, in the state vocabulary beside *Application under review*: the
   Design System's status label with the scheduled tone and `fa-unlock-keyhole`, as the theme draws it (phase 2). Its
   meta line says "Released after the previous step" or "Released on {date}". The click opens `purl`, followed only
   when it is this site's (`rowlink.ts`).
4. **The Programs scope** lists every course of the viewer's programs, locked and released (the owner's answer).
   `explore::CHIPS` and the scope gain `programs`; the payload carries `programs: true` only while a course of the
   viewer's programs is listed in some group (archived included), in paged mode too, and the line draws the cell for
   that viewer alone. A remembered Programs scope whose viewer no longer has programs falls back to All. Under the
   scope a released course opens the course too (the owner's answer, `RELEASED_UNDER_PROGRAMS = 'course'`); only a
   locked one opens the program page.
5. **A program's row is received when it is released.** `inventory::since()` (PHP) and `attention::since_sql()` (its
   SQL twin, a `CASE` on `e.enrol`, the same on PostgreSQL and MariaDB) answer `timemodified` for a row on the
   `muprog` method and `timecreated` for any other; New (tiers 1 and 3), the counts, the row each course keeps, the
   never-opened clause of dormancy read it. A course another method enrolled the learner in earlier keeps that earlier
   date. A locked course stays out of Starts soon: its row is suspended, which the situations statement never reads.
6. **Program names never leave the server.** Compass prints no program; the program page does. The provider's raw
   `name` has no sink in the block.

## Consequences

- The inventory row is thirteen integers; an entry cached before the upgrade lacks `PROGRAM` and reads as ordinary
  rows until the upgrade's cache purge (every plugin upgrade purges MUC).
- A program viewer's `get_inventory` costs the provider's statements over the block's budget (≤ 3 + 2 on a valid hit,
  `programs_test::test_a_program_viewer_pays_at_most_two_statements_more`); nobody else pays anything.
- Tier 1 shows no locked card: its strips read active rows; it counts the locked courses for the ghost's line
  (amendment 1). A released course is in New.
- `timemodified` moves with any later write to a program's row (an administrator editing its end, a sync touching
  it), so such a write makes a released course new again. enrol_muprog writes the row at the allocation and at the
  release; a later edit is rare and the cost is one course back in New, never a course shown that should not be.
- A hidden course the program holds back, listed to a viewer holding `viewhiddencourses` there, counts in tier 3's
  Hidden header but not in tier 1's door to it (`attention::special()` reads no program answer, by non-negotiable 4).
- tool_muprog is not a dependency; the tests that need it skip on GitHub and run under `mdl ci` through `.mdl-ci.yml`.

## Questions for the owner

1. ~~Under the Programs scope, where does a released course lead?~~ Answered 2026-12-06: the course. The constant
   `RELEASED_UNDER_PROGRAMS` in `js/esm/src/rowlink.ts` keeps the other answer one word away.
2. ~~Tier 1: should a locked course show anywhere beyond the ghost's line (amendment 1), as a card or beside
   *Awaiting*?~~ Answered 2026-12-06: no. Tier 1 keeps the ghost's line and count only, as built.
3. ~~The open-courses line (ADR-017) may list a course whose enrolment the program holds back, if it also has an open
   route; is that wanted?~~ Answered 2026-12-06: only when the course has another enrolment method and the viewer is
   in no program that holds the course. That is the line as built, with no program-specific code: condition 3 of
   ADR-017 decision 2 asks for an open route of another method (`muprog` is not one of them), and condition 4
   excludes any course where the viewer holds a `{user_enrolments}` row, whatever its status; enrol_muprog writes
   that row, suspended, in every course of the program as soon as the learner is allocated, and removes it only
   with the allocation. A course of a program the viewer is not in is offered like any other.
   `news_test::test_a_course_of_the_viewers_program_is_not_offered` pins both halves. An archived allocation keeps
   its suspended rows, so its courses stay out of the line too: the line errs towards not offering.

## Evidence

- `tests/local/programs_test.php` (19 tests: the release date in tiers 1 and 3 with a hand-written program row beside a
  manual twin; the door's two guards; the lock, the date, the precedence of an application and of a second program, an
  ended allocation, another viewer, the archive, the visibility, the raw name, the chip, the budget, through
  tool_muprog's own generator) and `tests/local/program_client_rules_test.php` (the client sources).
- Mutation gates: the block "Courses locked in a program" at the end of `mutations/gates.conf`, swept on PostgreSQL
  and MariaDB.
