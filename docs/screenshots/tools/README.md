# Screenshot tools

How the pictures in `docs/screenshots/` are made, and how to use the demo site they come from.
Development sites only: `seed_demo.php` and `session.php` refuse to run unless the site's debugging is
set to Developer (`php admin/cli/cfg.php --name=debug --set=32767` and `--name=debugdisplay --set=1`, or
the admin setting), and `session.php` signs in only usernames starting with `demo.`. Written for the m503 stack (`http://localhost:8503`, container
`m503-webserver-1`, plugin at `/var/www/html/public/blocks/compass`).

| File | What it does |
|---|---|
| `seed_demo.php` | Idempotent CLI seeder: 16 courses in four top-level categories (idnumbers `compassdemo_*`), seven more `compassdemo_open_*` courses with an open self enrolment (six that `demo.student` can join, three in Health, two in Technology, one in Business, and one that `demo.teacher` teaches, which the line never counts), re-dated to start from 3 days back to 20 ahead, ten demo users, activities, submissions, completion, events, stars, an archived course, an application awaiting approval, and a Dashboard holding Compass alone for `demo.student` and `demo.teacher`. Each run moves the dates so they sit around the day it runs. |
| `holidays.php` | `--add` writes a recess (today + 5) and a holiday (today + 9) into `block_feedback_tracker_cday` and records their ids in `holidays-state.json`; `--remove` deletes exactly those ids. Both purge the `calendarstrip` cache. |
| `session.php` | Prints a session cookie for a user without a password (`--username=`), or ends one (`--destroy=SID`). |
| `cdp.mjs`, `capture.mjs` | Headless Chrome over the DevTools protocol, on a pipe and so on no port of the machine, gone with its temporary profile when the script ends, an error or Ctrl-C included; one function per screenshot. |
| `finish.py` | Composes `calendar-styles.png` from the ring and pulse captures, then recompresses every PNG (Pillow). |

## Logging in as the demo users

The demo accounts are `demo.student` (Alex Morgan, learner) and `demo.teacher` (Jordan Lee,
teacher of Clinical Skills Lab, Research Methods in Health and Human Anatomy and Physiology, and a
learner in two courses), plus eight classmates `demo.priya`, `demo.marcus`, `demo.sofia`,
`demo.daniel`, `demo.emma`, `demo.lucas`, `demo.hannah` and `demo.omar`.

Their passwords were generated at random by the first run of `seed_demo.php` and are written
only to **`<dataroot>/block_compass-demo-credentials.txt`** (one `username password` per line, mode 0600, outside the
web root; `--credentials=FILE` chooses another path). Sign in at
`http://localhost:8503/login/index.php`; while `auth_loginsteps` is enabled on the stack and asks
for a CPF first, use `http://localhost:8503/login/index.php?nocpf=1`. The site theme is
a Boost Union child theme; the screenshots show Boost, which `session.php` puts in the session (any
session can do the same with `?theme=boost` while `allowthemechangeonurl` is on).

Without a password, from a shell on the server:

```sh
docker exec m503-webserver-1 php /var/www/html/public/blocks/compass/docs/screenshots/tools/session.php --username=demo.student
# prints MoodleSession503=<sid>: set it as a cookie for localhost:8503; end it afterwards with
docker exec m503-webserver-1 php /var/www/html/public/blocks/compass/docs/screenshots/tools/session.php --destroy=<sid>
```

## Taking the screenshots again

```sh
T=/var/www/html/public/blocks/compass/docs/screenshots/tools
docker exec m503-webserver-1 php $T/seed_demo.php           # refresh the dates
docker exec m503-webserver-1 php $T/holidays.php --add      # only where block_feedback_tracker is installed (not on m503)
# block_compass settings the strip needs: calendar_enabled=1, calendar_sources with "user"
# and the open-courses line (the news shot): news_enabled=1 (defaults for the band: 7 days back, 30 ahead)
# One cookie per user, in a JSON file outside the repository:
#   {"demo.student": "MoodleSession503=...", "demo.teacher": "...", "admin": "..."}
COMPASS_SESSIONS=/path/sessions.json node capture.mjs        # every shot but ring and pulse
# calendar_style=ring: node capture.mjs ring; calendar_style=pulse: node capture.mjs pulse (also calendar-pulse.png and calendar-pulse-card.png);
# calendar_style back to dots. The setting, from the host:
#   docker exec m503-webserver-1 php /var/www/html/admin/cli/cfg.php --component=block_compass --name=calendar_style --set=ring
python3 finish.py
```

Each shot puts the strip in the state it needs (open or closed) by pressing the heading's toggle,
which writes the user's `block_compass_calendar` preference, and waits for that state's data: the
open row's days, or the closed line's counts. Note each demo user's `open` value before a run and
restore it afterwards, with the `block_compass_explore` and `block_compass_tier1` preferences the
pages write as they settle (a user who had none gets one: delete it). Up next sits inside the strip's
section and has its own shot (`soon`), so `strip`, `line`, `lineteaching`, `ring` and `pulse` stop
above it when it shows. Every shot takes the pointer off the page and waits for no tooltip and no
transition before it captures. The shots are `dashboard`, `strip` (open, student), `card`, `teaching`
(open, a day with submissions to grade pinned), `line` (closed, student), `soon` (Up next under the closed line), `news` (closed strip, student: `open-courses.png`, the open-for-enrolment line; the full line only on a calm day, else the compact sentence with the list its See opens, and the shot prints which), `lineteaching` (closed,
teacher; the *To grade* cell is there only with block_feedback_tracker, which m503 lacks, so the shot
shows the line without it and prints a NOTE), `dim` (a tier 1 card hovered, the other days dimmed), `dark`, the tier 3 shots, `page`,
`mobile` and `settings` (the calendar section, down to its last setting before the next heading),
plus `ring` and `pulse`.

The tier 3 shots open *All courses* from the ghost, close the Filters panel when the user's
remembered state has it open, and leave the strip as it is: `explore` (the bar at rest on the
Compass page, on one row, the category index with the open group's link tinted and *Archived*
last), `filtered` (the Dashboard, Hybrid chosen in the panel and a search left in force by Escape:
two chips and Clear all), `search` (the search opened in place at the bar's end, its suggestions
open), `filters` (the panel on the Compass page, each field's label above its values, Hybrid
chosen so the chosen state shows), `organise` (the menu on the Compass page, its Group by and Sort
by sections), `preview` (the mouse on the New scope, the open group ringed and dimmed), `phone` (a
phone, the panel as a bottom sheet) and `narrow` (the Dashboard at 500 px, the narrow step: the
scope on a line of its own after the controls; a tablet's 768 px still draws the bar full, and the
shot fails if the bar is not at its narrow step). `filtered`, `search` and `filters` release what
they pressed through *Clear filters* and every shot closes what it opened; they press the value *Hybrid*, so the
site's Modality and Level course fields must carry English names and options while they run; the panel's remembered
state still changes, so put `block_compass_explore` back after a run.

Node 22 or later, no npm package, Google Chrome at its macOS path or `CHROME_BIN`. The card
opens on tomorrow, the richest day of the seeded data. The texts that depend on the clock ("Last
access 2 hours ago", the month in the header) change with the day of the capture.
