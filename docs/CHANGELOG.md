# Changelog

## 2026-12-31 — Database: a slow health check no longer restarts PostgreSQL

- On live, PostgreSQL restarted itself twice at 15:17 UTC and pages failed for about 40 seconds. Most likely cause: a
  health check timed out on a slow server, its leftover `pg_isready` ended with code 2, and PostgreSQL, being the
  container's first process, took that for a crash of its own.
  A test with a stalled database gave the same log line with the old settings and no restart with the new ones.
- The postgres container now has an init process (`init: true`), and the health check may take 10 seconds instead of 3.
- Release with `--infra` in a quiet hour. A normal release leaves the postgres container alone, so afterwards run
  `HIKMAH_ENV=prod scripts/dc.sh up -d --no-deps postgres` on the server (a short interruption), then the smoke test.

## 2026-12-29 — News by email: everyone is asked, and every address has a label

- Sign-up form: the optional checkbox is now the question "Would you like to hear about new courses?" with Yes or No.
  Neither is chosen beforehand and one is needed, so "no" and "never asked" are no longer the same.
- Continue with Google keeps that answer (it was lost before). People who never answered, which is most Google accounts, are
  asked once on their dashboard (`news_choice.php`).
- "Newsletter list" is now "Email list": all active accounts and confirmed footer addresses, labelled Wants news and offers, Said
  no or Not answered, with a download per label. `news::audience()` is still only those who said yes; an account's "no" now
  counts for more than the same address on the footer list, and unsubscribing or confirming by link also updates the account.
- Newsletter form in the footer: visitors confirm "I'm not a robot" on a second step before any email is sent. A bot had
  entered 42 addresses since 22 December, none confirmed.
- local_hikmahaccess version 2026122901, theme_hikmah 2026122900.

## 2026-12-28 — The Sacred Bond in its own category

- New category "Family and Community" (a home page topic); The Sacred Bond moved there from "Sharia and Ethics" on live.
  `scripts/courses/sacred-bond.php` uses it too.

## 2026-12-28 — Hikmah recording player; Previous and Next buttons

- Class recordings (Video) play in a player with our own buttons: play, 10 seconds back and forward, timeline, sound,
  speed (up to 2x, the most that counts), full screen, keyboard keys.
- The grey and white bars BigBlueButton films around the slides and the teacher are cut out while the video plays
  (`theme_hikmah/recording_picture`), also for old recordings. An empty white screen shows a Hikmah panel instead.
  `live_classes::video_source()` finds the file behind the recording server's redirect, because only that one may be read. If it may not,
  the video plays with its bars and watching still counts.
- Previous and Next: buttons on section pages (`section_nav`) and in the recording player; the links on activity pages look like
  buttons. The live class page is unchanged.

## 2026-12-27 — Student pages: steadier, and nothing said twice

- Every page has the same frame (class list, title, card, full-width footer), so nothing jumps between pages. The
  entrance animation of the page and the counting numbers are gone; the soft cross-fade stays. The class list's height
  is worked out at most once per frame while scrolling.
- Said once instead of two or three times: class title on the class page, "Session N" on open classes (locked classes
  keep it), "Done", the date in the recordings list, category on course cards, language and length on the course page.
- Dashboard: upcoming classes read "Session N" instead of "Live class is scheduled for".
- Footer: "Log In" only for visitors. Course page: "1 item".
- Log in, sign up and password pages: the cookie box is back at the bottom of the window (it was partly off screen on
  phones); fields line up with their heading. Contact page: "I'm not a robot" fits small phones.
- `config/settings/010-site.php`: activity names in texts are no longer turned into links; every class has a "Live class"
  and "Study material", so the links opened the wrong class.
- `scripts/courses/islamic-ruling.php`: section texts without the title and date the page already shows.

## 2026-12-27 — Watched recordings count towards the certificate

- Owner's decision: a live class counts when the learner was marked Present, or has really played at least 90% of its
  recording. Applies to every course with a certificate, scheduled live classes and a minimum attendance above 0. Every
  such class must count (before: the register had to reach the minimum, 75% by default).
- `bbbext_hikmah`: table `bbbext_hikmah_watch` (parts played, where to carry on), completion rule
  `completionhikmahclass`, web service `bbbext_hikmah_save_watch`, privacy provider. More than could have been played
  since the page opened (at double speed) is not credited.
- `theme_hikmah`: the Video format of a class recording plays in our own player, which carries on where the learner stopped
  and shows how much is watched. If the file cannot be played, BigBlueButton's page opens instead (not counted). Slides
  and the Moodle app are not counted.
- `local_hikmahcompletion`: switches the rule on per class; the register is then no condition itself, nor is the course
  grade when nothing but attendance is graded. Courses with a minimum attendance of 0 (course 17) stay as they were.
- `local_hikmahattendance`: marks in the register, by hand or automatic, update the class's completion. A cancelled class
  counts as attended; for someone who enrolls after the cancellation, tick it in the activity completion report.
- `scripts/courses/sacred-bond.php`: texts as on live (one teacher, shorter access text).

## 2026-12-26 — Payment wording: bank transfer only

- Course page, home page, FAQ, contact page and payment gateway description name only bank transfer (owner: JazzCash,
  Easypaisa and Raast are not accepted). The payment page already showed only the methods that are filled in.
- Terms of Use still name all four: a new revision would ask every learner to accept again.

## 2026-12-26 — Free masterclass inside a paid course

- One course, one registration: a learner joins the free masterclass and can pay for the rest of the same course later.
  `paygw_hikmahtransfer\freeplace`: a course with a group of id number `hikmah-fullcourse` has free places (self
  enrollment); anyone enrolled another way (paid, by hand) goes into the group and their free place is dropped.
  The paid classes are restricted to that group. A learner on a free place may pay; everyone else already enrolled may not.
- Course page: "Join the free masterclass" and "Enroll in the full course"; inside the course a banner with "Unlock the
  full course". Home page box and catalog chip say the masterclass is free.
- Attendance: learners who may not open a class (group restriction) are not marked absent for it.
- Dashboard: upcoming classes leave out activities the learner cannot open.
- `scripts/courses/sacred-bond.php`: The Sacred Bond, free masterclass 31 December 2026, paid classes 5, 7, 9 and 11
  January 2027, PKR 4,000, paid enrollment without a closing date. Created hidden; `--publish` shows it.
- Course 20 (How Islam Approached Slavery?) hidden on live: not continuing (owner).

## 2026-12-17 — Wide tables stay inside their box

- `_pages.scss`: wide tables (attendance report, completion and progress reports) scroll
  sideways inside the content box instead of spilling past it and making the whole page scroll. The gradebook is
  left as Moodle has it (its pinned "Overall average" row would cover the last learner).
- Gradebook: the "Overall average" row stays at the end of the table instead of floating over learners' rows.
- Gradebook: the row that only repeats the course name above the columns is hidden (kept when there are
  sub-categories).

## 2026-12-17 — New footer wording and links

- Footer text under the logo, a "Stay Connected" heading over the newsletter box, and four link groups: Explore, About
  Us (with a Hikmah Institute link), Student Support (with Log In) and Policies (owner's wording).
- `footer::DEFAULT_LINKS` changed; live's `theme_hikmah | footerlinks` was the old default and is set to the new one
  after the release. Theme version bumped for the new string.

## 2026-12-17 — Previous/next bar no longer covers page content

- `_pages.scss`: the previous/next activity bar is part of the page on every activity and section page (was the
  live class page only), so it no longer floats over the content. Save-button footers on forms are unchanged.

## 2026-12-17 — Home page: no repeated date in "What you'll cover"

- `featured::rooms()` leaves out a day's name when it is just the class date ("Tuesday 22 December"), so the list
  reads "Session 1 (Tue 22 Dec)" instead of repeating the date.
## 2026-12-17 — Live classes open 15 minutes early

- `bbbext_hikmah` `schedule::EARLY` is 900 (was 300); upgrade step 2026121700 opens every class 10 minutes earlier so
  its start stays the same. Live: applied by hand on 2026-12-17 (setting + rooms), so the step skips there.
- Course 20 (How Islam Approached Slavery?) moved to 8:30-9:30 PM PKT on live: rooms open 8:15, attendance windows,
  calendar, feedback opening and schedule text updated.

## 2026-12-16 — Course creators join new courses as Manager

- `creatornewroleid` = Manager (`050-roles.php`): the site admin is in every new course without showing as its
  instructor. Live: set with cfg.php; the admin was also added as Manager to the existing courses (17–20) and the
  Teacher role in the hidden test course 19 removed.
## 2026-12-16 — Certificate: title on one line, right dates, no "Hikmah Institute"

- The course name shrinks to fit one line (it wrapped into the sub-line below on long names).
- The sub-line dates come from the course's live classes (first to last), in the site timezone; before, they used the
  course start date in UTC, so the Islamic Ruling course showed 13 December instead of 14–16 December.
- "Hikmah Institute" removed from the header; the course category sits beside the logo, centred on the divider.
  Background re-rendered (`scripts/dev/make_certificate_bg.py`); layout `2026-12-16.1`.
- Live data: the Islamic Ruling certificate's description read "Test coursecertificate 1" (test-data default);
  replaced, and the course script now sets it.
## 2026-12-16 — Certificate rules: 0 means "no check" (recorded courses)

- A course's minimum attendance of 0 leaves the attendance register out of the certificate rules (no attendance
  completion, no attendance grade condition), and a minimum course grade of 0 drops the grade check. Used for "The
  World Behind an Islamic Ruling", which is now sold as recorded: watching the classes and the feedback are enough.
  PHPUnit case added.

## 2026-12-16 — Class page leftovers

- Watch now sits on the left under the status text, on desktop and phones. Core's "This room is ready" line is hidden
  once Watch now is there.
- A class with no end time shows "date · start time" instead of Moodle's "Opened:".
- Phone recordings card: "Slides" under the title, no boxes around the cells.
- Live data: class 21 (Session 2) got its missing end time, and the stale recording sentence was removed from classes
  20 and 21 (`fix-live-classes.php`, limited to those two).

## 2026-12-16 — Watch now opens the class, not a short re-join

- With more than one playable recording in the class window, Watch now picks the longest (BigBlueButton's end minus
  start time) instead of the newest; if no length is known it stays the newest. PHPUnit case added.

## 2026-12-16 — Recordings: a clean list for learners, tidy class page

- Learners no longer get core's recordings table patched in the browser. The class page builds its own list on the
  server (`live_classes::learner_list()`, from `recording::get_recordings_for_instance`): playable recordings inside the
  class window and longer than 0 minutes, as Recording | Date | Length. The title ("Session 1 – Mon 14 Dec 2026") links
  to the in-portal video; "Slides" is a small muted link under it. Core's table is hidden by CSS once the list is in place
  (and stays if the list cannot be built). Own empty state "No recordings yet.". Cards on phones.
- Teachers keep core's table, restyled in the site fonts (no Arial), no-wrap date and length, toolbar icons in one line.
  The learner Watch recording button and format rewrite are gone from the page script (the top Watch now stays).
- The page header shows one schedule line ("Mon 14 Dec 2026 · 3:00 PM–4:20 PM", viewer's time zone) instead of
  "Started … Duration …". The description loses "The recording appears here a few hours after the class." and any
  typed "… is live here on …" sentence on screen only (nothing saved). Watch now sits left under the description.
- New strings `live_col_*`, `live_recordings`, `live_schedule`, `live_staleintro`; version bump. Builds on PR #136.

## 2026-12-15 — Live classes are named "Session N"

- Every class that has an opening time is numbered by date within its course (`live_classes::session_numbers()`, one
  query; ties go to the lower activity id; rooms without an opening time get no number; numbers follow the dates, so
  moving a class renumbers).
- Shown as "Session N" in the course index and next-up label, the course page's class cards and timetable, the class
  page heading ("Session N · Class recording" once held), recording titles ("Session N – Mon 14 Dec 2026"), the
  in-portal player bar and the dashboard's upcoming list. Teachers in edit mode keep the real activity name; classes
  without a number keep their old names.
- New string `live_session`; `theme_hikmah` version bump. PHPUnit: ordering, ties, no opening time, course isolation.

## 2026-12-15 — Script: fix live-class data (closing time, stale recording sentence)

- New `scripts/courses/fix-live-classes.php`: for every live class with an opening time and a missing or not-later closing
  time, sets closing = opening + 90 minutes; removes only the exact sentence "The recording appears here a few hours
  after the class." from intros (typed days and times are never touched). Idempotent. Dry run by default; `--apply`
  writes and rebuilds the course cache of changed courses.


## 2026-12-15 — Recordings: each class page shows only its own recordings

- One live room is often reused on other days, and core lists every recording of the room. A recording now belongs to a
  class when it started (`bigbluebuttonbn_recordings.timecreated`) between 1 hour before the room opens and 3 hours after
  it closes (`live_classes::WINDOW_BEFORE` / `WINDOW_AFTER`). A room with an opening time but no closing time uses
  opening + 12 hours as the end (`WINDOW_OPEN_ENDED`). A room with no schedule is unchanged.
- The class page's recordings table (page script, matched by recording id from the playback links) hides, for learners,
  recordings outside that window and 0-minute recordings, and shows "No recordings yet." if nothing is left. Teachers
  (`mod/bigbluebuttonbn:addinstance`) see every row; other-session rows are dimmed with an "Other session" label.
- "Watch now" and the course page's "Watch recording" pick the newest playable recording inside the window.
- New string `live_othersession`; `theme_hikmah` version bump. PHPUnit: window, selection, allow-list.
- Based on feat/recordings-mobile-i18n (PRs #130/#131); includes their commits until they merge.

## 2026-12-15 — Recordings: phone cards and Urdu/Arabic-safe text

- On phones (under 768px) each recording is a card: name, date and length, a full-width Watch button, a small Slides link
  and, for teachers, the toolbar icons at 44px. Desktop keeps the table. CSS only, logical properties (RTL safe).
- The recordings date, duration and "No recordings yet." message are no longer English in code or CSS: the date uses
  Intl.DateTimeFormat in the page language, the duration and empty message come from theme_hikmah strings
  (live_dur_*, new live_norecordings) via live_classes::table_script(). The CSS " min" suffix and the CSS empty message
  are removed. Retargets onto feat/recordings-formats until that is in main. No version bump (purge caches).

## 2026-12-15 — Recording page: dark all the way round

- The in-portal classroom page (live class and recording) is dark behind and around the player: page wrapper, stage and
  frame now use the same ink colour as the waiting screen, and the frame declares a dark colour scheme.
- On phones the top bar wraps (logo and buttons on the first row, title below) and the buttons become icon-only at a 44px
  touch size (names stay for screen readers). Focus rings and logical properties are kept (RTL safe).
- Not changeable from here: the recording's own page (title strip, player background) comes from the BigBlueButton
  server in a cross-origin frame. SCSS only; no version bump (purge caches after deploy).

## 2026-12-15 — Recordings: learners get Video first, extra formats are opt-in per class

- Learners see one main button per recording, "Watch recording" (the Video format, opened in the in-portal classroom),
  with the Presentation as a small "Slides" link under it. Podcast, Summary and Quiz are hidden unless the teacher
  ticks them in the class settings, section "Recordings" ("Show extra recording formats to learners", all off by
  default). Teachers and admins (`mod/bigbluebuttonbn:addinstance`) still see every format.
- Storage: new table `bbbext_hikmah` (`bigbluebuttonbnid`, `extraformats`), saved by `mod_instance_helper`, read by
  `bbbext_hikmah\local\formats`; `bbbext_hikmah` 0.3.0 (upgrade step creates the table) and a `theme_hikmah` version
  bump (new lang strings). No personal data, so the privacy provider is unchanged.
- "Watch now" and the course page's "Watch recording" now open the Video format instead of Presentation.
- Enforcement: `classroom.php` turns a learner's request for a format that is not allowed (podcast/summary/quiz, or an
  unknown one) into the Video. NOT enforced on core's own `/mod/bigbluebuttonbn/bbb_view.php?action=play&rtype=...`:
  Moodle has no hook there without editing core, so a learner who types that address (or uses the class page with
  scripts off) can still open Podcast, Summary or Quiz. It is display-only hiding on the class page.
- Not run: PHPUnit (`formats_test.php`, `live_classes_test.php`) and the browser check (no PHP or Moodle here).
  Link ids follow the markup captured from the live page; if a recording has no Video format the main button shows
  but BigBlueButton cannot play it.

## 2026-12-15 — Live class page: "Watch now" after the class, readable recording names

- Class page (`/mod/bigbluebuttonbn/view.php`), every live class with a start and end time, no setting: once the
  class has ended, "Join session" becomes "Watch now" (newest playable recording, opened in
  `/theme/hikmah/classroom.php`, same as the course page's "Watch recording"). Ended but no playable recording yet
  (or none and under 6 hours since the end): "Recording is being prepared". Upcoming and running classes unchanged.
  Teachers and editors (`mod/bigbluebuttonbn:addinstance`) keep "Join session" and also get "Watch now".
  Applies only while "In-portal classroom" (`embedclassroom`) is on.
- Recordings table: each name shows as "<class title> – Mon 14 Dec 2026" (date via `userdate()`), durations as
  "1h 49m" instead of "109 min". Done by a script from the theme's page-end hook (no core edits); pure logic is
  `live_classes::choose()`, `duration_label()`, `recording_name()`, tested in `live_classes_test.php`.
- Not run: PHPUnit and the browser check (no PHP or Moodle here). Selectors follow the markup captured from the live page.

## 2026-12-14 — Email sender name without "(via Hikmah)"

- `110-messaging.php`: `emailfromvia` 1 → 0 (owner's decision after a class email landed in Gmail's spam folder).
  Site emails now come from "Hikmah Online"; emails sent on a person's behalf, such as a teacher's announcement, show
  that person's name alone. The address stays the no-reply one. Already set on the live site.

## 2026-12-09 — PostHog gaps: reset on logout, no internal traffic, more events

- Snippet: in `posthog.init`'s `loaded` callback, `posthog.reset()` when the stored id is a Hikmah id (`u<number>`)
  that is not the person on this page (logged out or another user), then identify and captures.
- `analytics::enabled_for()`: analytics only when `SITE_ENV=prod` (config.php forces it into `theme_hikmah` `siteenv`,
  default dev) and never for admin or staff (site-level role) users. Used by the snippet, the cookie banner and
  `analytics::observe` (checks the person the event is about, not the actor). Teachers and students stay tracked.
- New events: logged in, course completed, quiz started, quiz submitted, payment rejected, payment resubmission
  requested; "enrolled" now carries `method`. Not added: enrolment requested (`enrol_apply` has no events).
- `local_hikmahaccess` 2026120901.

## 2026-12-09 — Shorter sign-up: profile at first enrolment, Refund Policy at checkout

Owner's decision 2026-12-09, from the student UX audit (section O; none of 6 self-signups got past the profile form).

### Changed

- **Profile questions at first enrolment, not first sign-in.** The seven Hikmah fields (gender, date of birth, mobile,
  profession, organization, qualification, institute) are no longer "required" in Moodle's sense
  (`040-profile.php`, existing fields updated too), so Moodle stops blocking every page. New
  `local_hikmahaccess\profilegate` and page `/local/hikmahaccess/completeprofile.php` (one form, only the fields still
  missing, all required, then back to the enrolment page). The `after_config` hook sends a signed-in non-admin student
  with missing answers there from `/enrol/index.php` and the payment page; the theme's one-click free enrolment
  (`theme/hikmah/course.php`) checks too. The blank-date-of-birth guard covers the new page. "Profile completed"
  analytics now also needs the Hikmah fields.
- **Refund Policy only for paid courses.** `130-privacy.php`: the current Refund Policy version is edited in place
  (no new version, so nobody is asked again) to audience "guests", the only way to keep it off the consent page and
  out of `policyagreed` (an "optional" policy must still be answered). Terms and Privacy stay compulsory.
  `paygw_hikmahtransfer`: the payment form has "I agree to the Refund Policy" (link `/refund-policy`), asked only
  while the current version is not accepted; the tick is stored with `\tool_policy\api::accept_policies` after a
  successful submit. Trade-off: the policy tool's own agreements screens skip guest-audience versions; the rows are in
  `tool_policy_acceptances`, exported by the Privacy API, and each acceptance fires a logged event.
- **Welcome tour 7 -> 3 steps** (welcome; Find a course, now pointing at the real Courses menu link
  `.../theme/hikmah/catalog.php`; account menu and help). Re-imported once because the file changed.
- **Email confirmation goes to the dashboard.** The `after_config` hook gives `login/confirm.php` a `redirect` (the page
  the person was heading to when they signed up, else `/my/`), so the "registration confirmed" page and button are skipped.

### Found

- Consent page for self-signups (audit item 3): sign-up acceptances are recorded correctly (hidden `policyagreed` plus
  `create_acceptances_user_created`; Google sign-ups since 2026-12-04). Publishing new revisions on 2026-11-27 made
  those older acceptances stale and set `policyagreed = 0` for everyone, so the audit saw 0 of 6 on the current versions.

### Tests

- PHPUnit: `local_hikmahaccess\profilegate_test` (missing fields, redirect decision for student, complete, admin, guest;
  confirmation redirect), `paygw_hikmahtransfer\refundpolicy_test`. Plugin versions bumped (local_hikmahaccess 0.3.0,
  paygw_hikmahtransfer 0.1.1, theme_hikmah 0.1.1). Not run against the live site; no deploy.

## 2026-12-09 — Demo accounts locked unless unlocked for a demo

### Security

- New `scripts/server/demo-accounts.sh` (`unlock [hours]`, `lock`, `status`). The 12 `demo.*` accounts on the live
  site, which shared one password and include site-wide staff roles, are suspended by default. `unlock` gives each
  its own random password in `~/demo-logins.txt` (mode 600, never printed) and a crontab `autolock` job locks
  them again after the chosen time; `lock` suspends them, ends their sessions, sets unknown passwords and deletes
  the file. Owner's decision, recorded in PRD section 15.
- Run on the live site 2026-12-09: all 12 locked; unlock (12 logins, file 600, crontab line added) and relock
  tested. The old shared demo password no longer works.

## 2026-12-08 — Caddy reloaded before the container switch

### Fixed

- `scripts/upgrade.sh` reloads the Caddyfile before it switches containers, not after. In the first live deploy
  with the new Caddyfile (7680c88), nginx was recreated while Caddy still ran the old config, and visitors got
  28 s of 502s. Rehearsed with the old Caddyfile loaded and nginx rebuilt: before 3 × 502, after 318/318 OK.
  An invalid Caddyfile now stops the deploy before anything else changes.

## 2026-12-08 — Test before the switch, rehearse upgrades, watch after (zero-downtime plan, step 2)

### Added

- `scripts/render-check.sh <container>`: renders the key pages inside a PHP container over FastCGI, as nginx
  would ask for them; fails on a 5xx, a wrong status or Moodle error markup.
- `scripts/upgrade.sh`: a deploy without a database upgrade first runs the render check in a container visitors
  can't reach; a deploy with one first rehearses `upgrade.php` and settings on a copy of the database (scratch
  moodledata, Redis database 1, no email), checks that key record counts did not drop, and prints how long it
  took. A failure refuses the deploy and puts the image tags back on the live release.
- `scripts/post-deploy-watch.sh`: 10 minutes after a deploy, counts PHP fatal errors and nginx 5xx answers,
  renders the key pages in the live PHP container every minute, and ends with `WATCH-OK` or `WATCH-ALERT`. `deploy-live.sh` runs it on the server and waits for it (`--no-watch`
  to skip waiting).
- `config/config.php`: `REDIS_DB` (Redis database for sessions, default 0) and `HIKMAH_NOEMAIL=1` (no email),
  used by the rehearsal. `scripts/configure.sh` can target another container (`HIKMAH_CONFIGURE_CONTAINER`).
- `config/settings/015-cache.php`: with `HIKMAH_REHEARSAL=1` the Redis cache store gets its own key prefix, so
  a rehearsal never touches the live application cache.

## 2026-12-08 — Deploy rehearsal fixes (zero-downtime plan, step 1)

### Fixed

- `scripts/upgrade.sh`: a deploy that finds maintenance mode still on (an earlier deploy stopped inside its window)
  now finishes through the maintenance path and turns it off; before, it took the no-maintenance path, left the page
  up, failed its smoke test and would have rolled back to code older than the database.
- Automatic rollback first checks that the previous release's images match the database, and refuses otherwise.
- `upgrade.sh` and `tag-release.sh` read `MOODLE_IMAGE` / `NGINX_IMAGE` correctly when the env file has a comment
  after the value (as `.env.example` does).
- `scripts/smoke-test.sh` reported a failed connection as `000000`; now `000`.
- `.gitignore`: `DEPLOYED_COMMIT` and `RELEASE_IMAGES` (written on the server).

### Added

- `scripts/dev/hammer.sh <url> [seconds]`: requests three pages every 0.2 s during a deploy and reports OK, 503
  ("being updated" page), failed and slow requests. Exit 1 if any failed.

### Tested

- Rehearsed on a prod-like local stack (server compose files on https://localhost), installed at the live release
  and deployed forward: upgrade path 0 failed requests (503 page during the window); deploy again after a stopped
  window finished it; no-upgrade deploy 166/166 OK with no maintenance; forced smoke failure rolled back by itself
  (389/389 OK); rollback onto an older-than-database release refused. Details in the runbook's step 1.

## 2026-12-08 — Deploys without maintenance mode (zero-downtime plan, step 1)

### Changed

- `scripts/upgrade.sh` asks the new code whether the database needs an upgrade (`version_state`):
  - none: no maintenance mode. Database-only backup, the new PHP container starts beside the old one and the old
    one stops gracefully, nginx/cron/adhoc are refreshed, settings, smoke test. On failure it goes back to the
    previous release's images by itself (`RELEASE_IMAGES`) and the deploy fails.
  - pending: the "being updated" page goes up from the old code before the new code starts, cron and adhoc stop,
    backup, new containers, `upgrade.php`, settings, maintenance off, smoke test. A failure inside the window leaves
    the page up and prints the three ways on (fix forward, restore, open anyway).
  - older code than the database: refused before anything changes.
  - `--classic` keeps the old steps; `deploy-live.sh --classic` uses them (with the full backup first).
- `scripts/backup.sh --deploy`: database only, checked with `pg_restore --list`, in `backups/<env>/deploy/` (newest
  10 kept, never pushing out the nightly sets). `scripts/restore.sh` accepts such a set (moodledata stays) and now
  stops adhoc too, whose open connection made `dropdb` fail.
- Caddy retries nginx for up to 30 s during a restart and shows `docker/caddy/errors/down.html` as a 503 with
  `Retry-After` instead of a 502/504 (Cloudflare would show its own page for those). Moodle's maintenance mode
  shows the same page.
- nginx: `fastcgi_connect_timeout 1s`, so during a PHP container swap a vanished address fails fast and the other
  container takes the request. moodle: `stop_grace_period: 30s`.
- PHP-FPM: `process_control_timeout = 25s`. Without it, the graceful reload (SIGUSR2) every deploy sends, and a
  graceful stop, cut running requests with a 502 (an 8 s request: 502 before, 200 after).
- `deploy-live.sh` refuses a release that adds or moves class files without a `version.php` bump (they would be
  "not found" during the switch); bump the version or use `--classic`.

### Tested

- On the server, in throwaway Compose projects at 10 requests/s: PHP container swap 0 failed requests in two rounds
  (6–7 of ~230 took 1 s longer; without the 1 s connect timeout 2 timed out); nginx restart behind Caddy 0 failed;
  PHP down shows the branded page as 503; Caddyfile validated with `caddy:2`; `exec`/`kill` find a lone `moodle-2`;
  an 8 s request survives SIGUSR2 and `docker stop` only with `process_control_timeout`.
- From a temp copy on the server: `backup.sh --deploy` (2.7 MB dump, checksums OK) and `version_state` ("none" on
  the current images). Not run end to end yet: the next deploy (Moodle 5.3.2 + this infra change) takes the
  maintenance path and needs `--infra`.

## 2026-12-08 — Deploy safety rails (zero-downtime plan, step 0)

### Added

- `scripts/deploy-live.sh` refuses before changing anything when: SSH to the server fails; CI is not green (secrets
  scan on the commit, plugin checks on the last plugin change; running checks are waited for); the release changes
  `compose/` or `docker/caddy/` (needs `--infra`); another deploy holds `~/deploy.lock`; or the server pre-checks fail.
  New options `--dry-run`, `--skip-ci "<reason>"` (reason goes into the release tag), `--infra`, `--force`.
- `scripts/predeploy-check.sh`: runs on the server against the unpacked release before it replaces the live files:
  `docker compose config` with `.env.prod`, at least 10 GB free disk, and no live class now, within the hour, or
  ended under 15 minutes ago. Keys missing from `.env.prod` compared with `.env.example` are listed as a warning.
- `scripts/tag-release.sh`: keeps each release's images as `hikmah-moodle:<commit>` / `hikmah-nginx:<commit>` (the
  last three successful releases; a failed deploy's tags are removed) for a code-only rollback without a rebuild, and
  trims the Docker build cache to 8 GB (it was 34.7 GB; the first build after that is slower).
- `docs/runbooks/contabo.md`: the new checks and options, code-only rollback, and the VNC console when SSH fails.

### Tested

- Against the live server (nothing changed on the site): `--dry-run` passes for main and for the release
  `live-2026-12-07-fd136fb` (older releases get the checks too, since they travel with `deploy-live.sh`); a held lock
  refuses a second deploy; a commit with no CI run fails the gate at once; the class query finds the scheduled
  classes when its window is widened. The live images got their first release tags (`fd136fb`) and the list file
  `RELEASE_IMAGES`; pruning was tested with a stub `docker`. Not tested yet: a full deploy (with the next batch), and
  that the background job keeps holding the lock (check from a second shell during that deploy).

## 2026-12-08 — Moodle 5.3.2

### Changed

- versions.lock: Moodle v5.3.1 → v5.3.2 (released 2026-12-07; commit 07e0b772dd71). The release has security fixes;
  Moodle publishes the MSA details about a week after release. No PHP or PostgreSQL requirement changes.
- Checked against the 5.3.2 upgrade notes (UPGRADING.md):
  - theme_boost removed the `$drawer-anchor-*` / `$drawer-both-*` SCSS variables, and `$input-btn-focus-color` is no
    longer a Sass colour (MDL-90206, MDL-89920). theme_hikmah uses none of them, so it still compiles. Course-page
    drawers now keep a gap from the screen edge. theme_hikmah only sets `.main-inner` max-width and phone padding,
    but the course page with drawers open still needs a visual check on staging.
  - `core_course/completion_manual` template changed (MDL-90539): theme_hikmah does not override it.
  - Cookie-authenticated REST API writes now need the X-Moodle-Sesskey header (MDL-90728): no Hikmah plugin calls
    the r.php REST API.
  - Router fixes (MDL-90681, MDL-90643, MDL-90645): r.php no longer returns 500 errors for parallel requests just
    after a cache purge.
- The third-party plugin pins are unchanged. Their "tested on 5.3.1" notes stay until they are tested again on staging.

## 2026-12-07 — Plan for deploys without downtime

### Added

- `docs/runbooks/zero-downtime-deploy.md`: the approved plan for deploys that keep the site up and catch broken code
  before users see it (version check with `upgrade.php --is-pending`, tests against the new containers before the
  switch, practice upgrade on a database copy, deploy lock, CI gate, per-commit images). Plan only: no script changes.

## 2026-12-07 — factor_hikmahemail Behat test runs for real

### Fixed

- The "Resend code" Behat feature now turns two-step sign-in on (Moodle's config step keeps one row per setting
  name, so the settings are in separate tables), signs in with "I log in as", and runs without JavaScript (the code
  field submits itself at 6 digits, which broke the JavaScript run). Passed in CI: 2 scenarios, 26 steps. These
  commits were pushed to PR #110 after it was merged.

## 2026-12-07 — Emails come from "Hikmah Online"

### Changed

- Site emails showed the sender as "Do not reply to this email (via Hikmah)", Moodle's default no-reply name. The
  sign-in code email passed SPF, DKIM and DMARC (Gmail headers checked) but still landed in spam, and that sender
  name is a common spam signal. 135-strings.php now overrides core noreplyname: the From line reads
  "Hikmah Online (via Hikmah)". Address, Reply-To and teacher-sent emails ("Name (via Hikmah)") are unchanged.

## 2026-12-05 — Home featured box tidy-up

### Changed

- The home featured box no longer lists Length and Access (the left column already shows the length), and its
  "Starts" row reads "Starting from" (featured::box_facts(); the course page box is unchanged). The "See full course
  details" link under Enroll now is removed (string home2_spot_details removed); the left chip reads "Live".
- Localized session dates keep their spaces: "Mon Dec 14", not "MonDec 14" (localtime.js; also the course page).
- Course page: the teacher card matches the home box (photo or initials, name, credentials; role when there are no
  credentials) through the shared featured::teacher_card(). The Schedule section is removed (owner); the Class time
  fact in the side box stays. Removed strings detail_schedule, detail_session, detail_session_date,
  detail_session_time, detail_timezone; rooms_test updated.
- Facts carry their string key. New string home2_fact_startingfrom; theme version 2026120501. New test
  featured_test::test_box_facts.

## 2026-12-05 — Home featured box shows course details; class times in the visitor's time zone

### Changed

- The home page featured-course box no longer shows the per-country "Class time" table. It lists the same facts as the
  course page box (Mode, Language, Starts, Length, Access) plus "Class time". Both pages build the list from one
  function, course_detail::facts().
- Class dates and times (home sessions and class-time fact, course page schedule) now show in the visitor's own time
  zone through the new theme_hikmah/localtime AMD module. The server still writes Pakistan time as the fallback.
- The course page "Class times" country table is removed. Removed strings: detail_classtimes, detail_country,
  detail_time, home2_spot_times. Theme version 2026120500.
- Follow-up: featured::class_times(), parse_zones() and the classzones setting are no longer used by any page and
  can be removed later.
- Tests: rooms_test updated; PHPUnit not run (no local Moodle stack).

## 2026-12-05 — Two-step sign-in: "Resend code" and a hardened emailed code

### Added

- New plugin factor_hikmahemail (plugins/admin/tool/mfa/factor/hikmahemail) replaces core factor_email as the
  emailed-code step of two-step sign-in. The code page has a "Resend code" button (POST with sesskey to resend.php).
  A new code makes the old one stop working. Waits between codes rise so the button cannot be used to flood a
  mailbox: 60 s, 60 s, 2 min, 5 min, then at most 5 codes in 30 minutes, with the time left shown on the page.
  The limit is per account, so signing in again does not reset it; passing two-step sign-in does.
- Events: sign-in code emailed (first send or resend), wrong code entered, factor locked after too many wrong codes.
  None carry the code or the email address.

### Changed

- Emailed codes last 10 minutes (core: 30) and work once (core: reusable until expiry); stored as a keyed hash and
  compared in constant time. The email holds only the code, how long it lasts and a "change your password" link;
  core's links carrying the code in the URL, and the IP address and browser details, are gone.
- Wrong codes count towards tool_mfa's lockout (10, now set explicitly in 020-security.php).
- 020-security.php: factor_email off, factor_hikmahemail on, factor order hikmahemail,totp,grace,role.
  Deploy order matters: upgrade.sh installs the plugin before configure.sh names it in the factor order.

### Fixed (follow-up)

- factor_hikmahemail passes the Moodle code checker and PHPDoc checker (multi-line call layout, blank lines after
  class braces, lang string order, a docblock example read as an @example tag). No behaviour change. PHPUnit had
  passed on PR #109 (18 tests).

## 2026-12-04 — Newsletter export: dates keep their leading zero

### Fixed

- The "Since" column of the newsletter CSV (Site administration > Newsletter > Download) read 2026-12-1 instead of
  2026-12-01: Moodle's userdate() drops the leading zero of the day unless told not to. Now passes fixday = false.

## 2026-12-04 — Security: transfer payments only for course fees

### Fixed

- paygw_hikmahtransfer accepted any payment area for a course fee (pay.php?component=enrol_fee&paymentarea=bogus&itemid=2).
  Each made-up area opened another draft request for the same course, so a learner could hold several open
  requests for one course and fill the table with drafts. request::item_exists() now accepts only enrol_fee,
  payment area "fee", on an enrol instance of type fee; pay.php sends anything else to the status page with
  "no longer available". New PHPUnit test test_item_exists_only_for_course_fees. Found while testing as a learner on dev.

## 2026-12-04 — Security: enrol_apply approvals need a sesskey

### Fixed

- enrol_apply's manage page (enrol/apply/manage.php) confirmed, deferred or cancelled applications from any POST
  without a sesskey, so a page on another site could make a signed-in manager or teacher approve an application
  (cross-site request forgery). New patches/enrol_apply/0003-manage-sesskey.patch: the page calls
  require_sesskey() before it acts, and its form sends the sesskey. Found while testing the approval journey on dev.
  Tested on dev: a POST without sesskey now gets "A required parameter (sesskey) was missing" and the application
  stays pending; the page's own form (sesskey included) still approves.

## 2026-12-04 — Dev: email reaches Mailpit again

- compose.dev.yml now also clears SMTP_SECURE, SMTP_USER and SMTP_PASSWORD for moodle and cron. With the real
  provider's SMTP_SECURE=tls in .env.dev, every email on the laptop failed ("SMTP connect() failed") because Mailpit
  has no TLS. Dev only; staging and prod are unchanged.

## 2026-12-04 — CI and supply chain hardening

- Every GitHub Action is pinned to a commit SHA (the commit its current major tag points to, noted as # vN), so a
  moved tag cannot change what runs. Majors are unchanged.
- ci.yml and secrets.yml run with a read-only token (permissions: contents: read); checkout keeps no credentials
  in ci.yml, secrets.yml, build.yml and bbb-loadtest.yml (amd-build.yml still pushes, so it keeps them).
- CI checks the third-party plugins at the commits pinned in versions.lock (mod_attendance, enrol_apply,
  tool_certificate), the same code the image ships, instead of their latest default branch.
- scripts/dev/build-amd.sh checks the Node download against nodejs.org's SHASUMS256.txt before unpacking it.
- Left for the owner (GitHub settings): a tag ruleset for v* (build.yml publishes images on tags), secret scanning
  and push protection.

## 2026-12-04 — Container hardening and no admin password on a command line

- Every container (compose.base, Mailpit on dev, Caddy on servers) runs with no-new-privileges and without the
  NET_RAW, MKNOD, SYS_CHROOT, AUDIT_WRITE and SETFCAP capabilities.
- scripts/install.sh installs with a random one-time administrator password and then sets the real one from
  standard input, so it never appears in `ps` on the host or in the container.
- Not changed, with reasons: PHP-FPM keeps clear_env = no (config.php reads its settings from the environment;
  phpinfo is for site administrators only); images stay on tags rather than digests (pinning needs an update
  process such as Renovate, so security fixes are not missed) — both left for an owner decision.
- Checked on dev: all containers healthy with NoNewPrivs=1; sign-in, courses, cron, ClamAV (EICAR refused), a
  database query and backup.sh work; the stdin password step sets the administrator password and sign-in works.

## 2026-12-04 — Redis password

- New REDIS_PASSWORD (env file; generated by init-env.sh and new-env.sh for new environments). When set, Redis asks
  every client for it; Moodle's sessions (session_redis_auth) and the Redis cache store use it. Empty keeps the old
  behaviour, so existing servers keep working until the line is added (contabo.md says how).
- The moodle and cron containers write the password into moodledata/muc/config.php before they start
  (docker/moodle/muc-redis-password.php), because Moodle reads that file before any setting script runs; this also
  covers restoring a backup made with another password. 015-cache.php keeps the store in step as well.
- Health check, upgrade.sh and restore.sh (new redis_cli helper in lib.sh) pass the password to redis-cli.
- Checked on dev: without a password everything works as before; with one, redis-cli and a raw client from the PHP
  container get NOAUTH, sign-in, course pages, sessions and caches in Redis, configure.sh (twice, no changes) and
  cron work; removing it again switches everything back.

## 2026-12-04 — Containers on separate networks; PHP-FPM and real-IP trust narrowed

- compose.base.yml: four networks instead of one. edge (Caddy, Nginx), web (Nginx, PHP-FPM), data (PHP-FPM, cron,
  PostgreSQL, Redis; Mailpit on dev) and scan (PHP-FPM, cron, ClamAV). Nginx and ClamAV can no longer reach the
  database or Redis, and ClamAV, which parses uploaded files, reaches only PHP.
- PHP-FPM accepts FastCGI only from Nginx's fixed address (10.203.17.20) and itself (listen.allowed_clients), so no
  other container can run PHP; the unused /fpm-status page is removed (/fpm-ping stays for the health check).
- Nginx takes the visitor's address from X-Forwarded-For only from Caddy's fixed address (10.203.17.2) instead of all
  of 172.16.0.0/12.
- The first `up -d` after this recreates every container; the old hikmah_default network is left unused
  (`docker network rm hikmah_default` once, optional). If 10.203.17.0/27 clashes with a network on the host, change
  the two subnets and the three fixed addresses together.
- Checked on dev (before → after): Nginx → PostgreSQL/Redis open → closed; ClamAV → PostgreSQL/Redis/Nginx closed;
  FastCGI ping from cron answered → refused; FPM status page present → gone; a forged X-Forwarded-For was not used
  either way. Sign-in, course page, cron, ClamAV (clean file accepted, EICAR refused) and mail to Mailpit work.

## 2026-12-04 — Off-host backups: encryption

- New scripts/server/set-backup-crypt.sh (run once on the server): wraps the backup bucket in an rclone crypt remote
  (backupcrypt:, under <remote>/encrypted), tests an encrypted upload, sets BACKUP_REMOTE=backupcrypt: and
  BACKUP_REQUIRE_ENCRYPTION=1, and prints the two passphrases once for the password manager.
- backup.sh warns on every run while BACKUP_REMOTE is not a crypt remote; with BACKUP_REQUIRE_ENCRYPTION=1 it refuses
  to copy to a plain remote (the local set is still made). backup-restore.md and contabo.md (step 8.6) explain it.
- Checked with a stub rclone: plain remote warns and copies; plain remote with the setting refuses (exit 1); crypt
  remote copies without a warning. set-backup-crypt.sh was not run (no rclone or R2 on the laptop).

## 2026-12-04 — Live server address no longer in the repository

- scripts/deploy-live.sh, scripts/dev/hk.py and scripts/dev/email-preview.sh read the server from HIKMAH_DEPLOY_HOST
  or from that line in the git-ignored file .env.deploy, and stop with a clear message when it is missing. The
  address was removed from the scripts, monitoring.md and an old changelog line; .env.example and contabo.md say how
  to set it. Git history still holds the old address; scripts/server/cloudflare-only.sh keeps the origin closed to
  anyone but Cloudflare.
- Server: Contabo, <server address>, Ubuntu 24.04.5, 4 vCPU / 7.8 GB / 96 GB, x86_64.

## 2026-12-04 — Teacher "Users" list: active enrolments and separate groups only

- A teacher's learner list (Users page, my_learners report) shows only enrolments active now: not suspended, not
  before their start or after their end date, in an enabled enrolment method. A learner with an old suspended
  enrolment and an active one is still listed, once.
- In a course in separate groups mode, a teacher without "access all groups" (non-editing teacher) sees only learners
  who share one of their groups, and nobody when they are in no group, as on the course's Participants page. Editing
  teachers and managers still see everyone.
- New userlist::group_limits(); PHPUnit tests for suspended, expired, future, disabled-method and double enrolments
  and for separate groups (both fail on the old code).
- Checked on dev: suspending or expiring demo.student4's only Tajweed enrolment removes the row for demo.teacher;
  restoring it brings it back.

## 2026-12-04 — Google sign-up: policy agreement kept on the server, not in a cookie

- Ticking the agreement box and choosing Continue with Google used to set a browser cookie (hk_agreed) that anyone
  could forge and that counted for the next Google sign-up in that browser for ten minutes, even another person's.
  The button now goes through local/hikmahaccess/agree.php (sesskey checked), which remembers the agreement in the
  visitor's own Moodle session for ten minutes and forwards only to /auth/oauth2/login.php.
- local_hikmahaccess\observer::user_created reads the session flag, uses it for one OAuth account only and ignores
  it after ten minutes; the hk_agreed cookie is ignored.
- PHPUnit: a forged cookie does not count; one account per tick; an expired tick does not count; a manual account
  is never accepted on its behalf.
- Checked on dev: agree.php without sesskey is refused; an external, protocol-relative or other local "next" goes
  back to sign-up; the OAuth login URL is forwarded. Not checked end to end: Google sign-in is not set up on dev.

## 2026-12-04 — Attendance links: only editing teachers add register sessions

- Linking a live class to a register (local/hikmahattendance/link.php) now checks mod_attendance's own rights in the
  attendance activity: adding a new session needs mod/attendance:manageattendances (editing teacher, manager),
  using an existing session needs mod/attendance:takeattendances. Editing or removing a link needs the second.
- The chosen session must belong to an attendance activity in the same course, and the live class must be one of
  the course's (defence in depth: the form already offers only those).
- A non-editing teacher with nothing left to link sees a short message to ask an editing teacher, not an empty form.
- local_hikmahattendance 2026120400 (new string link_notargets); new manager::can_link() with a PHPUnit test.
- Checked on dev: demo.assistant (teacher) sees only existing sessions; a forged "new session" or another course's
  session is refused and nothing is created; a normal save works; demo.teacher still gets "New session"; a student
  is refused.

## 2026-12-04 — CSV exports: no spreadsheet formulas from user text

- The attendance reconciliation CSV and the newsletter CSV put an apostrophe before any text cell that starts with
  = + - @, a tab or a carriage return, so a learner name, email or reason like "=HYPERLINK(...)" opens as plain
  text in Excel, LibreOffice or Google Sheets instead of running as a formula. Numbers are unchanged.
- New classes local_hikmahattendance\local\csv and local_hikmahaccess\csv, with PHPUnit tests.
## 2026-12-04 — Newsletter: confirm with a button (double opt-in)

- The confirmation link in the newsletter email now opens a page with a "Confirm subscription" button, like the
  unsubscribe link. Email scanners that open every link no longer confirm sign-ups by themselves; only a POST with
  the session key does.
- local_hikmahaccess 2026120400 (new strings news_confirm, news_confirm_question).
- Checked on dev: opening the link, a GET with confirm=1, and a POST with a wrong sesskey leave the address
  unconfirmed; pressing the button confirms it; an unknown token shows "no longer valid" after the press.

## 2026-12-04 — Theme: stealth items, old course names, inline scripts

- The public course outline no longer lists activities that are "available but not shown on course page"
  (stealth); editors still see them so they can manage them.
- An old course name (/course/<old-slug>) redirects to the new one only for people who may see the course; for a
  hidden course everyone else gets the normal "not found" page, so the new name is not revealed.
- PostHog analytics and the blank-dates script now encode their values with JSON_HEX_TAG, _AMP, _APOS and _QUOT,
  so "</script>", quotes or "&" in a value cannot break out of the inline script.
- New PHPUnit test: a stealth item is hidden from visitors and students and shown to editing teachers.
## 2026-12-03 — Live class contrast

### Fixed

- Live class stylesheet, contrast (BBB 4.0.1, dark mode via Dark Reader): primary and primary-button background stay #0a6a9c (white text 5.91:1); focus outline is #1597d5 (5.3:1 on ink), link stays #0a6a9c in light mode and `--darkreader-text--color-link: #8fd0ee !important` covers dark mode (name follows Dark Reader pattern, not checked live); `--darkreader-text--color-primary: #8fd0ee !important` fixes the outlined "No" dialog button (2.26:1 to 7.89:1). `--color-gray` and `--color-heading` unchanged (shared with the light user list). Other `--darkreader-*` variables not tested.

## 2026-12-03 — Decision: keep enrol_apply for launch, with a Behat journey test

- Owner decision: keep the third-party enrol_apply (emeneo, pinned at 867e248) for launch even though it is
  unmaintained (moodle.org lists support only to 4.1). Build our own approval enrolment plugin
  enrol_hikmahapprove after the pilot. enrol_gapply (maintained) only lists Moodle up to 5.1.
- Recorded in versions.lock and the PRD open-decisions table.
- New Behat feature plugins/local/hikmahsetup/tests/behat/enrol_apply.feature: learner applies, stays out of the
  course, a manager confirms, learner gets access. The local_hikmahsetup CI job now installs enrol_apply.
- enrol_apply raised a Moodle 5.3 debugging notice (no setType() for customtext2 in its edit form), which failed
  the Behat run. Fixed with patches/enrol_apply/0001-settype-customtext2.patch, applied after download by the new
  scripts/apply-patches.sh (called from fetch-moodle.sh and the CI job; idempotent, fails if it does not apply).
  The Dockerfile source stage now installs git and copies patches/.
- Second enrol_apply patch, 0002-remove-dropped-profile-fields.patch: the manager notification mail body read
  profile fields Moodle has removed (url, icq, skype, aim, yahoo, msn), a PHP warning on 5.3 that broke
  "Enrol me" in Behat. No other removed fields or APIs found in enrol_apply.

## 2026-12-04 — Transfer payments: current price, no self-approval, closed courses refused

- paygw_hikmahtransfer: a draft, or a request sent back for resubmission, is re-priced to the current fee (plus
  surcharge) when the learner opens the pay page, and the amount due is fixed again at the moment the receipt is
  sent, so an early draft cannot lock in an older, lower price (security review L1).
- Approval is refused when the fee has moved to another currency since the receipt was sent ("error:currencychanged").
  A price change in the same currency is shown to the reviewer ("The fee is now …") next to the amount due.
- Nobody can approve, reject or send back their own payment request ("error:ownrequest"); the review page hides the
  decision buttons on one's own request (L2).
- A paid enrolment that is switched off, outside its enrolment dates, or in a hidden course takes no new receipts
  (pay.php and request::submit(), "error:unavailable"); approving is refused while the method is switched off
  ("error:unavailable_review") (L3).
- paygw_hikmahtransfer 2026120400. New PHPUnit tests: re-pricing, currency change, own request (3 decisions),
  unavailable enrolment. 25/25 pass on dev; phpcs clean.

## 2026-12-03 — Payment receipts: daily limit, reviewer digest on, repeated transaction IDs flagged

- paygw_hikmahtransfer: a learner can send at most 5 receipts in 24 hours (request::DAILY_SUBMISSIONS, counted
  from the history); the next one is refused with "error:dailylimit", so one account cannot flood the review queue.
- The review page shows "Also used on other requests" with links when the same transaction ID (ignoring case and
  spaces) appears on another submitted request (request::same_txnid()).
- Reviewer digest (one summary a day instead of a message per receipt) is on: default 1 in settings.php and set
  by 070-enrol.php (owner, 2026-12-03). The review queue still shows everything live.
- paygw_hikmahtransfer 2026120300. New PHPUnit tests: daily limit, repeated transaction ID.
- Checked on dev: configure turns the digest on; a shared transaction ID is flagged on the review page.

## 2026-12-03 — Newsletter sign-up: bot trap, hourly cap, cleanup

- Footer newsletter form has a hidden "website" field (off-screen, tabindex -1, aria-hidden). Only bots fill it;
  news_subscribe.php then answers as if it worked and stores and sends nothing.
- news::subscribe() sends at most 50 confirmation emails an hour for the whole site (news::HOURLY_LIMIT); over the
  limit it answers the same way and stores nothing, so bots cannot use the form to mail in bulk.
- New daily task purge_news deletes sign-ups not confirmed within 7 days (news::UNCONFIRMED_DAYS).
- local_hikmahaccess 2026120300, theme_hikmah 2026120300. New PHPUnit tests: hourly limit, purge.
- Checked on dev: a post with the hidden field filled stores nothing, a normal sign-up is stored; the footer
  looks as before.

## 2026-12-03 — reCAPTCHA required on public sites, and on password reset

- 030-auth.php stops configure.sh on staging and prod when RECAPTCHA_SITE_KEY or RECAPTCHA_SECRET_KEY is empty,
  instead of quietly turning the bot check off. Dev may still run without keys.
- With keys set, the password-reset form also has the "I'm not a robot" check (enableforgotpasswordrecaptcha),
  as sign-up and Contact us already do. Sign-in stays without one (owner decision 2026-12-03); enableloginrecaptcha
  is set to 0 explicitly.
- Checked on dev: no changes on a second run; SITE_ENV=staging without keys stops with a clear message; with keys
  both checks switch on.

## 2026-12-03 — Nginx limits against bots on public forms and pages

- Newsletter sign-up and Contact us (POST to local/hikmahaccess/news_subscribe.php, theme/hikmah/contact.php,
  user/contactsitesupport.php): at most 5 a minute per visitor together (zone hkspam, burst 5), so bots cannot
  use them to send mail in bulk.
- Catalog, course pages and certificate check (theme/hikmah/catalog.php and verify.php,
  local/hikmahurls/course.php): 2 a second per visitor with bursts of 60 (zone hkpublic); normal browsing and a
  class on one network are not affected, bulk crawling is slowed. Both limits also match a path after ".php".
- Checked on dev: 12 quick newsletter posts gave 429 from the 7th; 90 quick /courses requests gave 66 pages then
  429; the home page and GET /contact are not limited.

## 2026-12-02 — Two-step sign-in: emailed code by default, authenticator app as the alternative

- 020-security.php: `factor_email` on (weight 100) and `factor_order` = `email,totp,grace,role`. Staff now get a
  sign-in code by email first; "Try another way to verify" offers the authenticator app. Learners are unchanged
  (role factor). A lost authenticator no longer locks an administrator out. Trade-off: mailbox + password is
  enough to sign in, so staff mailboxes need their own 2FA.

## 2026-12-02 — Theme: keyboard access to the phone menu drawer

- theme_hikmah: opening the phone menu (side-panel button) by keyboard left focus on the button, so Tab went to the
  page behind and core closed the drawer. On the first open the drawer is still invisible when core calls
  `focus()` on its close button (300 ms), so the call is lost. `motion.js` now retries the move into the drawer,
  keeps Tab/Shift+Tab inside an open drawer below 768 px, closes it on Escape (core returns focus to the button)
  and keeps the button's `aria-expanded` in step. Verified the cause on the live site; the fix is not yet tested
  in a browser.

## 2026-12-02 — Theme: phone fixes for preference pages and the menu button

- theme_hikmah: the notification and message preference tables scroll inside their panel (`#region-main`) so the
  page itself no longer scrolls sideways at 390 px.
- The top "Preferences" heading Moodle adds under the banner on `/user/preferences.php` is hidden (the banner
  already carries the title). Selector is unverified against a running page.
- The phone menu button now has `aria-controls` and an initial `aria-expanded="false"`. Focus moving into the
  drawer, Tab cycling and Escape are core Boost `theme_boost/drawer` behaviour, which the theme does not change.

## 2026-12-02 — Shorter notification list and hidden emails for learners

- 110-messaging.php: technical providers nobody here needs (inbound message, event monitoring, analytics and
  insights, badge creator, registration, site block) are set to "disallowed" for every output, so learners'
  notification preferences show a shorter list. Providers admins, data protection staff and teachers need (errors,
  updates, backup, privacy requests, scheduled reports and similar) stay on; if an earlier run disabled them,
  the script resets them to Moodle's default.
- 040-profile.php: new accounts start with the email hidden (`defaultpreference_maildisplay` = 0), and a one-off
  hides it for existing learners on the old default (2). Staff and "allow everyone" choices are left alone.
## 2026-12-02 — Payments: stale resubmit request no longer errors

- paygw_hikmahtransfer: when the enrol instance of an old rejected/resubmit/draft request was deleted, the status
  page and list show "This course payment is no longer available" with no Resubmit button, and `pay.php` redirects
  to My payments with a notice instead of a missing-record error (`request::item_exists()`).
## 2026-12-02 — Sign-up focus, forced profile setup and Message preferences

- Sign-up (`local_hikmahaccess` signup.js): after a failed submit focus goes to the first invalid field on the page
  (First name), not Password.
- "Complete your details" (theme_hikmah, version bump): the banner now says setup is required before using the
  site, and Cancel is hidden while required profile questions are open (it only reloaded the form).
- Preferences: "Message preferences" is removed while site messaging is off (`messaging` = 0 in 010-site.php), in
  `local_hikmahaccess\preferences::trim()`; before it opened an empty page.
- Not run: PHPUnit and the browser check (no PHP or Moodle here). Selectors follow the markup captured from the live page.

## 2026-12-01 — Payment receipts: store exactly the checked file, serve only images and PDFs

- paygw_hikmahtransfer: `receipt::validate_draft()` now returns the checked file (id, content hash, type found
  from the content, name with that type's extension) and the new `receipt::store_validated()` stores that file
  under that name and type, refusing it ("error:receiptchanged") if the content is no longer what was scanned.
  Before, the draft area was read a second time when saving, after the type check and virus scan.
- Receipts are served only when they are JPG, PNG or PDF with a matching extension (`receipt::is_servable()` in
  `paygw_hikmahtransfer_pluginfile`); the review page embeds a receipt as a PDF only when it is one.
- New PHPUnit tests: a draft renamed or replaced after the check, and which stored files may be served.

## 2026-12-01 — Sign-in hardening in Nginx

- `/login/token.php` (and the clean link `/login/token`) answers 403. It is the app's password sign-in and does
  not ask for the two-step code; the app signs in through the website (tool_mobile typeoflogin=3), so it is not
  needed. Site administrators could get a token with a password alone.
- `/login/<script>.php/<anything>` answers 404, and the sign-in limit (20 a minute per visitor) also matches a
  path after ".php". Such links reached the sign-in, sign-up and password-reset scripts without counting toward
  the limit. The limit no longer lists token.php.
- Checked on dev: 45 quick requests each; `/login/index.php/x` 404, `/login/token.php` and `/login/token` 403,
  plain `POST /login/index.php` still 429 after the burst.

## 2026-12-01 — Course form preview reads the summary safely

- theme_hikmah courseform.js: the catalog-card preview on the course form turned the stored summary into text by
  setting innerHTML on an element of the page, which runs image event handlers in the summary for whoever opens
  the form. It now parses the summary in a separate DOMParser document, which runs nothing; the preview text is
  unchanged. amd/build rebuilt with scripts/dev/build-amd.sh.
- Checked in a browser on dev: an `<img onerror>` summary fires with the old code and not with the new one.

## 2026-12-01 — Editable FAQ and home page topic links

- Theme settings, new tab "FAQ": "Questions" (one block per question: "Q: question" then answer lines, blocks separated
  by a blank line) and "Show on home page" (0 to 8, default 5). The FAQ page reads the list; the home page shows its
  first N questions instead of the home2_faq strings. Defaults are today's eight questions, written by 120-theme.php
  only when the setting was never saved. Empty or invalid input falls back to the faq_q/faq_a strings.
- Theme settings, Home page tab: "Topic links" (Topic name|Category id or Topic name|URL, one per line). A topic
  listed there links to the catalog filtered to that category or to the URL; other topics keep the full catalog.
- Bad lines are refused on save with their line numbers. New PHPUnit tests faq_test and topic_links_test.
- theme_hikmah version 2026120204. Runbook docs/runbooks/site-content.md explains where staff edit both.

## 2026-12-01 — Guided course setup checklist

- New plugin local_hikmahsetup: /local/hikmahsetup/index.php?id=<course> shows what a course still needs, worked
  out live, with a button to the Moodle page for each: teacher added, price and enrolment (fee with cost and payment
  account, or self/approval for a free course), live classes (visible BigBlueButton with times), short description
  and catalog details (shortdesc, mode, language), certificate rules (optional), course image, and visible (a
  Publish button: sesskey + moodle/course:visibility, course_change_visibility, clears a hikmahaccess schedule).
  Progress "n of 7 done". For people with moodle/course:update; "Setup checklist" in the course's More menu.
- After a course is made on the course form ("Save and display" or "Save and return"), its creator's first visit to
  the course opens the checklist (core_course after_form_submission sets a one-shot user preference;
  before_course_viewed, priority 500 so it runs before theme_hikmah's section landing, uses it up). Courses made by
  scripts, web services, restores and generators never set it. Privacy API: user_preference_provider.
- Wired into the Dockerfile, compose.dev.yml and the CI matrix. New PHPUnit tests checklist_test and landing_test.

## 2026-12-01 — Theme settings page (home page and footer)

- New admin page Site administration > Appearance > Themes > Hikmah (theme_hikmah settings.php, Boost-style tabs):
  - Home page: "Featured course" (any visible course, or Automatic = the open course starting soonest, as before;
    a chosen course shows only while it is open for enrolment) and "Class time zones" (one Label|Timezone per line,
    default Pakistan, Saudi Arabia, UAE, USA Eastern). Abbreviation and GMT offset now come from the zone itself
    (EST/EDT follow summer time; half hours show as GMT+5:30). Zones with only a numeric abbreviation show the
    offset alone, so Saudi Arabia and UAE now read "GMT+3" and "GMT+4" instead of "AST · GMT+3" and "GST · GMT+4".
  - Footer: "Footer links" (a line without | starts a column heading, then Label|URL lines; default = the current
    Learn / About / Help columns), "WhatsApp number", "Instagram page", "Facebook page" (empty hides the link
    everywhere: footer icons, home page FAQ link and the Contact us cards).
  - Bad zone names and bad link lines are refused on save; a bad value stored by hand is skipped on the page.
- The featured course card's topic chip shows the course's category name (was always "Sharia & Ethics").
- 120-theme.php writes the defaults only when a setting was never set (new helper hk_default()), so deploys keep
  staff changes; a second run prints 0 changes. Nothing caches the featured card or footer, so no cache purge is
  needed after saving. embedclassroom stays env-driven (HIKMAH_EMBED_CLASSROOM) and is not on the page.
- Footer labels are now plain text from the setting (multi-language tags work) instead of language strings; unused
  strings removed. New PHPUnit test settings_test. theme_hikmah 2026120203.

## 2026-12-01 — Home page teachers managed in Moodle

- The home and About page teacher arc now comes from the cohort "Featured teachers" (idnumber
  hikmah-featured-teachers, new config/settings/045-teachers.php): profile picture (else initials), full name, and
  two new locked, optional "Hikmah profile" fields from 040-profile.php: "Credentials" (hkcredentials, public, up to
  200 characters, split into two lines at the first " · " or a line break) and "Home page order" (hkteacherorder,
  staff-only; empty sorts last, then by name). Card size, lift and place on wider screens follow the position
  (home2::arc(): first teachers in the middle, big; outwards and lower), passed as --hk2-order instead of the fixed
  nth-child rules.
- While the cohort is empty the built-in list (home2::TEACHERS, lang strings, moodledata photos) is shown exactly as
  before. 045 fills empty Credentials / Home page order for khizer.khalid only, and adds people to the cohort only
  if every built-in teacher has a known account (today it does not), so the page does not change on deploy. Staff:
  docs/runbooks/site-content.md.
- The featured course card's credentials line prefers the teacher's Credentials profile field, falling back to the
  course's "credentials" field. New PHPUnit test teachers_test.

## 2026-12-01 — Course page: locked items and editable days

- Course detail page syllabus: activities with access restrictions (e.g. the certificate) show a lock and
  "Unlocks when you meet the course requirements". Enrolled learners see the lock only while the item is still
  closed to them, with the same reason core shows them; course editors see Moodle's full restriction text.
  Items stay listed for visitors.
- Course editors get per-day "Edit day" (moodle/course:update; core editsection.php, returns to the course page),
  "Add activity" (moodle/course:manageactivities; turns editing on via core editmode.php and opens the day) and
  one "Open course in edit mode" link. With moodle/course:sectionvisibility they can also hide or
  show a day; hidden days stay listed for editors with a "Hidden from students" badge and are not shown to anyone
  else. "Add a day" (moodle/course:update) appends a section named "Day N" and opens its edit form. The actions
  post to theme/hikmah/section_action.php (sesskey, capability checks) and use core's course format actions.
- Course index: editors also see the lock on classes that contain restricted items.
- Code check: no theme SCSS, JS or template hides core's edit-mode controls on the course page (rename, add
  activity, move, hide/show, add section); the navbar override keeps the edit switch, and the hk-learner body
  class (which hides some clutter) is only added for people without moodle/grade:viewall. New PHPUnit test
  syllabus_test. New strings, class, SCSS partial and page: relies on the theme_hikmah version bump to
  2026120200 in the companion PR (or a cache purge).

## 2026-12-01 — Certificate template keeps staff edits

- 100-certificates.php lays out the standard certificate's elements only while the template has none (new
  template, or all elements removed). A template with elements is left as edited in Site administration >
  Certificates > Manage certificate templates, even when HIKMAH_CERT_LAYOUT changes; the script prints a note.
- To rebuild from code on purpose: `HIKMAH_CERT_REBUILD=1 scripts/configure.sh` (configure.sh passes the variable
  into the container). Documented in docs/runbooks/upgrade.md. Fonts, template creation/rename, verify capability
  and certificate rules sync are unchanged.

## 2026-12-01 — Course form: step bar, step links and card preview fixes

- The step bar sticks just under the top of the scrolling page (it counted the navbar twice and covered fields
  mid-screen), on the paper colour at 96%. Step links land below the bar (scroll padding on #page, scroll margin
  on the steps). On phones the bar no longer sticks. The desktop card preview sticks below the bar.
- The "Preview card" overlay (below 1200px) has a close button, and closes with Escape or a click outside;
  focus returns to the button that opened it.
- The live card preview uses the short description (30 words, as on the real cards) and falls back to the
  summary shortened to 170 characters.
- The Advanced settings step lists the sections it holds. theme_hikmah 2026120200 (new strings).

## 2026-12-01 — Timetable shown to visitors

- The course page Schedule tables (and the home page card's sessions and times) were empty for visitors and
  students not yet enrolled: featured::rooms() kept only live classes the viewer could open (uservisible). It now
  keeps every visible class. rooms_test checks it as guest and as nobody.

## 2026-12-01 — Course field: short description (hero and cards)

- New course custom field "shortdesc" (060-courses.php, text, 250 chars): shown in the course page hero, on catalog
  cards and on the home page featured card, cut to at most 30 words (catalog::SHORTDESC_WORDS) with an ellipsis.
  Empty = the course summary shortened to 170 characters, as before. The course form's live card preview still
  uses the summary. New PHPUnit test shortdesc_test. The Islamic Ruling course script sets it.

## 2026-12-01 — Course page: schedule as tables

- The course detail page shows the live classes as a table (session, date, time in Pakistan) and a second table
  with the class time in Pakistan, Saudi Arabia, UAE and USA Eastern, built from the course's BigBlueButton
  activities. Courses without scheduled live classes keep the "Schedule" text field.
- Timetables (home page card and course page) now show the class start, not the room opening 5 minutes earlier
  (bbbext_hikmah stores openingtime = start - earlyopen). New PHPUnit test rooms_test. theme_hikmah 2026120100
  (new strings).

## 2026-12-01 — Course script keeps the early room opening

- Re-running scripts/courses/islamic-ruling.php reset each live class's opening time to the class start, undoing
  bbbext_hikmah's "rooms open 5 minutes early" (it stores openingtime = start - earlyopen), so the class read as
  starting at 8:05 and the attendance sessions moved. The script now compares and stores start - earlyopen.
  Live course 17 was put back by hand (rooms open 7:55, attendance 8:00-9:30 PM); a dry run of the fixed script
  changes nothing.

## 2026-12-01 — Course field: teacher credentials

- New course custom field "credentials" (060-courses.php, text, 200 chars): one line shown under the teacher's name on
  the home page's featured course card (theme_hikmah featured/catalog already read it). The Islamic Ruling course
  script sets it for Maulana Khizer Khalid. That teacher's Moodle account (khizer.khalid) got the home page teacher
  photo as its profile picture on the live site, so the card shows the photo instead of initials.

## 2026-12-01 — Certificate layout: whole-number positions

- The 2026-12-01 deploy stopped at 100-certificates.php: tool_certificate stores font size and positions as whole
  numbers (PARAM_INT) and rejected the decimal values from the new layout. The script now rounds fontsize, posx, posy
  and width (at most 0.5 mm / 0.5 pt off the design); layout version 2026-12-01.1. Already applied on the live site
  by hand; the deploy after this merge records it.

## 2026-11-30 — Standard certificate template

- 100-certificates.php builds one template, "Hikmah Online — Standard certificate" (constant HIKMAH_CERT_TEMPLATE; the old "Hikmah certificate of completion" is renamed in place), from the approved seal design (config/assets/certificate-seal.html). Static art is rendered to config/assets/certificate-bg.png by scripts/dev/make_certificate_bg.py; the site host under the QR is text from $CFG->wwwroot (hikmahonline.com), never part of the image.
- Fonts: Jost 500 and Inter 400/600 (SIL OFL, static TTFs in config/assets/fonts/) are converted to TCPDF fonts in $CFG->dataroot/fonts by configure (the standard TCPDF fonts are copied there first, as Moodle requires). Existing files are left alone.
- New element plugin certificateelement_hikmah (plugins/admin/tool/certificate/element/hikmah) prints learner name (FreeSans for Arabic/Urdu), course category, course name with the last two words on a yellow box, the sub-line, the issue date ("3 December 2026") and the site host. Sub-line: optional course custom field "certsubline" (short text; create it per course when needed), else "Live sessions with {course contact} · {dates}", else a generic line.
- QR is tool_certificate's own code element: it encodes <wwwroot>/admin/tool/certificate/index.php?code=<certificate code>, 29 mm inside the white frame.
- Layout is rebuilt only when HIKMAH_CERT_LAYOUT changes. Not run on a Moodle site yet (no PHP locally); letter-spacing from the HTML is not reproduced by TCPDF.

## 2026-11-30 — Course script: The World Behind an Islamic Ruling

- New idempotent CLI script scripts/courses/islamic-ruling.php creates or updates the course (live, 7-9 Dec 2026,
  8:00-9:30 PM PKT, PKR 1,500 by transfer via enrol_fee, enrolment closes at the start of day 3): Day 1-3 sections, each with
  a scheduled live class (attendance session and autowrite via ensure_for_room), a TODO study-material page, a feedback form
  and certificate on day 3, rules synced by local_hikmahcompletion. Needs the certificate template
  "Hikmah Online — Standard certificate". Not run yet (no PHP/Moodle available when written); use --dry-run first.

## 2026-11-30 — Home page featured course is now automatic

- The announcement bar and spotlight on the home page were hard-coded to one course and linked to /courses. They now
  show a real course (theme_hikmah\local\featured): the soonest upcoming course open for enrolment, else the most
  recently created open one. Title, summary, start date, price/Free and teachers come from the course; "Enroll now"
  goes to the enrol action and "See full course details" to the course page. No open course: both blocks are hidden.
  Optional pin: set theme_hikmah config featuredcourseid (CLI cfg.php). PHPUnit: tests/featured_test.php.

## 2026-11-30 — Google sign-up no longer asks for the policies twice

- Diagnosis (live DB): email sign-ups already get tool_policy acceptances (3 rows); Google (oauth2) sign-ups got none, so
  the policy page appeared right after sign-up. Email users are only asked again when a policy revision is published.
- The sign-up page's Continue with Google now needs the agreement box ticked and remembers it (10-minute cookie);
  local_hikmahaccess records the compulsory acceptances when that oauth2 account is created. Needs upgrade.php (events).

## 2026-11-30 — Profile: Organization and Institute added, all fields required

- Owner decision: all Hikmah profile fields stay required; new required text fields Organization (hkorganization, after
  Profession) and Institute (hkinstitute, after Highest qualification), not on the sign-up form. configure.sh re-run
  creates them and reorders existing fields; existing users are asked for the two fields at next login. The all-users
  list can show both as columns.

## 2026-11-30 — Live class load test on GitHub Actions (free)

- New manual workflow "BBB load test" (.github/workflows/bbb-loadtest.yml, code in tests/loadtest/bbb/): headless
  Chromium bots with fake camera/mic join one BigBlueButton meeting, ramping 10 → 20 → 30 → 40 (4 free runners x 10
  bots, 5-minute steps, about 27 min). One teacher bot with mic + webcam, four with mic, the rest listen-only.
- Uses its own meeting (hikmah-loadtest-<run id>): no recording, no callbacks, no Moodle link, so attendance never
  sees it; ended automatically. Needs repository secrets BBB_URL and BBB_SECRET. Logs never show join links.
- Report in the run summary: participants/voice/video per step from getMeetingInfo, join times, audio, packet loss,
  RTT, runner load. Checked: API checksum accepted by BiggerBlueButton (getMeetingInfo on an unknown id). Not yet
  run for real: the client selectors and userdata params are unconfirmed until the first run.

## 2026-11-28 — "Complete your details" as one clean form

- user/edit.php is one white card with one column: labels above the boxes, standard 1rem text, no section headings or
  collapsed parts. Not asked there: Additional names, Optional, email visibility, description; the picture block is
  hidden while Moodle only shows "add a picture after saving". Order: name and contact, Hikmah questions, picture.
- Update profile / Cancel sit under the fields instead of in Moodle's floating bar (and wrap on phones).
- Site-wide: the required mark is small and right after the label; the "* Required" note under forms is gone.
  CSS only (no version change). Checked in the browser at desktop and 375 px by injecting the same styles.

## 2026-11-28 — Live classes: preload the classroom app; meeting limit found

- Measured from Pakistan: the BigBlueButton classroom app on BiggerBlueButton is one 9.4 MB file sent without
  compression through their host in Germany; it took 214 s on a laptop that gets about 500 KB/s from Cloudflare
  (0.8 s from our Singapore server). Meeting start took 11.7 s, the join redirects about 3.3 s; our server's API
  calls about 0.2 s.
- New hourly task theme_hikmah	askbbb_bundle reads the app's current address from the classroom page
  (theme_hikmah | bbbbundle). Pages then add <link rel="prefetch"> for people with a live class in the next 24 hours,
  so browsers download it in the background and keep it for a year. PHPUnit bbb_bundle_test.php.
- "Sometimes not opening": the plan's concurrent-meeting limit was full (one class plus its 4 breakout rooms = 5
  meetings, all empty). Those were ended on 2026-11-28 with the owner's OK. theme_hikmah version 2026112802.

## 2026-11-28 — Welcome tour on first sign-in

- Owner's choice: Moodle user tours (PostHog has no step-by-step tours). config/settings/150-tours.php imports
  tours/welcome.json: 7 steps on the dashboard (welcome, progress, your courses, upcoming live classes, find a
  course, account menu, help), shown once to each person with the Hikmah theme. Missing targets show as plain
  pop-ups. Changing the JSON re-imports it (hash in theme_hikmah | welcometourhash) and shows it once more.
## 2026-11-28 — PostHog key events and person details

- local_hikmahaccessnalytics queues named events for the person they are about: signed up, profile completed
  (once), course viewed, enrolled, payment submitted, payment approved, live class joined, certificate issued, with
  the course id and name. Own actions wait in the session; actions by others (a reviewer, cron) wait in a user
  preference. theme_hikmah prints them into the next page inside window.hkAnalytics, so they reach PostHog only after
  Accept in the cookie banner; without consent they are dropped.
- posthog.identify now also sends role (student / teacher / staff / admin), country and number of courses. Never
  name, email or phone.
- Privacy API: the two new user preferences and PostHog as an external location. PHPUnit analytics_test.php.
  local_hikmahaccess version 2026112801.
## 2026-11-28 — Date of birth fix, profession and qualification, branded details page

- Date of birth could not be picked on a new account: Moodle's date selector (lib/form/yui dateselector,
  set_date_from_selects) rebuilds the date on every change and, with a part still empty, writes "not a number" back
  into day and month. theme_hikmah blankdates now holds that change back until all three parts are picked (capture
  listener); Moodle's own correction (31 February -> 3 March) still runs. Reproduced and checked in the browser.
- Two required profile fields, asked after the first sign-in: Profession (hkprofession) and Highest qualification
  (hkqualification), free text. Existing accounts are asked at their next sign-in. 040-profile.php now also keeps
  the field order. Both are columns on the Users page.
- Privacy Policy 1.2 lists them (everyone accepts the new version at their next sign-in).
- The details page (user/edit.php) has the Hikmah banner ("Complete your details" for new accounts, "Edit profile"
  otherwise) and its sections as white rounded cards. theme_hikmah version 2026112801.

## 2026-11-28 — Git helper script

- scripts/dev/hk.py (Python 3.12): branch, pr, checks (counts plus only the error lines of failed jobs), status
  (open PRs, live commit, deploy running), merged, deploy (refuses while another deploy runs). Short output, so
  Claude sessions spend fewer tokens on routine git and CI steps.
## 2026-11-28 — Newsletter list from the footer

- The footer box "Get new courses and session alerts" now works: it posts to local/hikmahaccess/news_subscribe.php,
  which stores the address (table local_hikmahaccess_news) and emails a confirmation link (double opt-in; no new
  email within 24 h, at most 3 sign-ups per browser session). Confirming adds the address to the list; every
  address has an unsubscribe link (a button on the page, so email scanners cannot unsubscribe anyone).
- Site administration > Users > Newsletter list (capability local/hikmahaccess:managenews, managers): confirmed
  addresses plus accounts that ticked the news box at sign-up, with a CSV download that includes each address's
  unsubscribe link for the mailing tool.
- Privacy API: list rows are matched to accounts by email for export and delete. PHPUnit news_test.php.
- local_hikmahaccess version 2026112800 (new table).
## 2026-11-28 — Cookie banner: analytics only after Accept

- PostHog no longer loads for everyone. Its snippet now only defines window.hkAnalytics(); it runs when the cookie
  hk_consent=all is set, which happens when a visitor presses Accept in the new cookie banner
  (theme_hikmah/cookiebanner, printed on every page while POSTHOG_KEY is set). "Essential only" keeps it off and
  stops it if it was on. The choice is kept for a year; "Cookie settings" in the footer opens the banner again.
- Moodle's guest bar ("If you continue browsing this website, you agree to our policies") is replaced by an empty
  theme override of tool_policy/guestconsent: the banner, the footer policy links and the sign-up checkbox cover it.
- theme_hikmah version 2026112800.

## 2026-11-28 — Broken-link check of the public site

- Crawled 150 public pages and tested all 177 links on them: every page and link works. The only dead link was the
  footer's "Support our work" (href="#"); removed with its string at the owner's request until a donation page
  exists. The Google button needs a browser session, so a script sees it as 404; it works in a browser once the
  Google redirect address is fixed.
## 2026-11-28 — PostHog analytics (US cloud)

- theme_hikmah prints the PostHog snippet on every page while POSTHOG_KEY is set (config/settings/140-analytics.php
  stores it as theme_hikmah | posthogkey; empty = off). Page views, clicks and session recordings with every input
  masked; signed-in people identified only as "u<user id>", never by name or email.
- Privacy Policy revision 1.1 in the same release: usage data and recordings, PostHog analytics cookies (US), kept
  up to 1 year (recordings about 1 month). Everyone accepts the new version at their next sign-in.

## 2026-11-28 — Live classes open 5 minutes early, no waiting for the teacher

- Owner's request: every enrolled learner can join a live class from 5 minutes before its start, and nobody waits
  for the teacher to start it.
- Moodle lets nobody in before an activity's opening time (core, unchanged), so bbbext_hikmah now stores the opening
  time 5 minutes before the class start the teacher enters (mod_instance_helper), and the activity form shows the
  class start again (mod_form_addons). Hikmah's course page, dashboard and the attendance window add the 5 minutes
  back (setting bbbext_hikmah | earlyopen = 300, helper bbbext_hikmah\local\schedule). Moodle's calendar entry keeps
  the class start. The upgrade to bbbext_hikmah 2026112800 moved every existing class's opening time back once.
- 080-bbb.php: wait for moderator off by default, hidden from the activity form, and turned off on every existing
  class.
- Not changed: Moodle's own activity header and the "Opens" date in some core lists show the room's opening time
  (5 minutes before the start).

## 2026-11-27 — Sign-up form in the usual order

- Owner's request: first and last name side by side, email, password with a live checklist (10+ characters, upper
  case, lower case, a number) and a Weak / Fair / Strong bar, confirm password (checked on submit), "I'm not a
  robot" with no heading, the agreement checkbox, the optional news opt-in, Create account, then "or" and Continue
  with Google below the button (moved there by signup.js; above it without JavaScript).
- No username or "Email (again)" boxes: on submit, after_config fills email2 from the email and the username from
  it (lower case, allowed characters only, "-2" etc. when taken; hook_callbacks::signup_username, tested).
  People sign in with their email address (authloginviaemail).
- Checkbox rows have no id in Moodle's markup, so their styles now match `.fitem:has(> .checkbox)`; the old
  `#fitem_id_hkagree` rule never applied.
- local_hikmahaccess version 2026112702, theme_hikmah 2026112703.

## 2026-11-27 — About us and Contact us pages

- New public pages /about (about.php) and /contact (contact.php), built from the home page v2 blocks and the
  owner's canvas designs. Where the canvas and the live site differ, the live site wins: the site's own header and
  footer, no breadcrumbs.
- About: hero with the rosette, four values, our story beside a "Hikmah, noun" card, mission and vision, the
  teachers row from the home page (co-founders labelled as on the home page), ways to learn, Qur'an 2:269, and a
  call to action.
- Contact: WhatsApp, email (info@hikmahonline.com), Instagram and Facebook cards, Moodle's own "Contact site
  support" form (reCAPTCHA for visitors, sent to supportemail) and five quick answers. 110-messaging.php sets
  supportavailability = 2 so visitors can use the form.
- Footer: "About us" and "Contact us" now open these pages (Contact used to open WhatsApp).
- Teachers: Khizer Khalid and Shahzaib Aijaz show "LUMS · Aalimiyyah Graduate" (home page too); a credential still
  in [brackets] is no longer shown.
- Clean links /about and /contact (rewriter, Nginx, smoke test). Theme version 2026112702.
## 2026-11-27 — Privacy Policy, Terms of Use and Refund Policy live

- The owner approved the texts. They are in config/settings/policies/*.html, and 130-privacy.php publishes them as
  revision 1.0 of "Privacy Policy" (new version of the old draft privacy notice), "Terms of Use" (new version of the
  old draft terms) and "Refund Policy" (new). All three are compulsory, so every user accepts them again at their
  next sign-in. To change a text later: edit the file and raise its revision in 130-privacy.php.
- Defaults filled in for the doc's open items: owner Hikmah Institute; contact hikmahonline1@gmail.com (the site's
  support email); under-18s need a parent or guardian's permission; Pakistani law with no city named; activity logs
  kept 2 years (logstore_standard loglifetime 730, set here); recordings "a limited time"; learning records kept as
  long as the account exists.
- Branded public pages /privacy-policy, /terms-of-use and /refund-policy (theme_hikmah privacy.php, terms.php,
  refund.php, local/policypage.php, policy.mustache, .hk-policy styles), showing the current tool_policy version.
  The site footer, the sign-in page and the sign-up checkbox link to them by these three names ("I agree to the
  Terms of Use, Privacy Policy and Refund Policy"). Clean URL aliases in local_hikmahurls and nginx.
- theme_hikmah and local_hikmahaccess version 2026112701.

## 2026-11-27 — Marketing opt-in on sign-up

- The sign-up form has a second, optional checkbox under "I agree to the Terms of Use and Privacy Policy":
  "Send me news about new courses and offers by email". It is unticked by default and saved to the profile field
  hkconsentcomms, which learners can change in their profile. That field is renamed to the same words
  (040-profile.php now also syncs field names). local_hikmahaccess version 2026112700.
- The terms checkbox and its record were already in place: each new account gets a versioned acceptance of every
  compulsory policy (Site administration > Users > Privacy and policies > User agreements, with download).

## 2026-11-27 — Home page v2 footer on every page

- The site footer is now the v2 footer (templates/footer_site.mustache, class local/footer.php, renderer
  hk_footer()) on every page, the login page included; the live-class page stays without one. Home v2 no longer
  carries its own copy.
- Owner's edits: logo and mission on the left, Learn / About / Help on the right; "Institute" renamed "About";
  "Become a teacher" removed; the "Preview only" newsletter note removed; newsletter text "Get new courses and
  session alerts in your inbox."; rights line ends "Powered by Ottom Solutions"; WhatsApp, Instagram and Facebook
  as icons on the right of that line (inline SVG, labelled, open in a new tab). Theme version 2026112700.

## 2026-11-27 — Clean links: no ".php", courses by name

- New plugin local_hikmahurls ($CFG->urlrewriteclass) prints every Moodle link without ".php":
  /mod/quiz/view?id=9, /my/, /login/. Courses go by name: /course/<name> for the course itself and
  /courses/<name> for its catalog page, made from the course title (table local_hikmahurls_slug, kept up to date
  by course observers). A renamed course keeps its old name, which sends a permanent redirect to the new one.
  The theme pages get short names: /courses (catalog), /faq, /verify, /classroom.
- Nginx maps clean links back to the scripts (location @hkclean). Every ".php" link still works, so old links,
  emails and certificate QR codes are unaffected. Links that other systems call keep ".php": Google sign-in
  callback, BigBlueButton, the Moodle App, web services, AJAX, file and theme asset links.
- Kill switch: CLEAN_URLS=0 in the env file (then recreate the moodle container) prints ".php" links again.
- Links that core JavaScript or templates build as plain text still show ".php" and keep working.
## 2026-11-27 — Home page v2 is the public home page again; previous home kept as an admin draft

- At the owner's request, re-applies "Home page v2 is now the public home page" (undoing the rollback): / shows v2
  for everyone, with the WhatsApp, Instagram and Facebook links, the guide video card leading home, and no app link;
  teacher photos are public again; /theme/hikmah/home2.php stays as an admin preview.
- The previous home page is kept at /theme/hikmah/home1.php for site administrators only (templates/home1.mustache,
  same markup, home::export()). Theme version 2026112605.

## 2026-11-26 — Cloudflare ECH turned off

- The owner's laptop and phone got ERR_CONNECTION_RESET on hikmahonline.com while curl and the in-app browser worked:
  their provider resets Cloudflare's Encrypted Client Hello (outer name cloudflare-ech.com), which browsers use when
  secure DNS or Private DNS is on. ECH turned off for the zone through the API (Free plans have no switch); the HTTPS
  DNS record no longer carries `ech=`, and both devices load the site. Runbook: contabo.md section 11, step 2.

## 2026-11-26 — Home page v2 draft: latest canvas changes

- Announcement bar stays on one line (the course name shortens on phones).
- Hero: no curve at the bottom; the eyebrow stays on one line on phones; on tablet portrait and phones the rosette sits
  behind the text, half off the right edge, without the Arabic word (like the current home page).
- Featured course: yellow "New course" chip with a blue dot, "Foundations of Fiqh" above a larger title with
  "Islamic Ruling" highlighted (new string home2_spot_title_mark).
- Topic carousel: the arrow buttons move from beside the heading to quiet frosted circles on the carousel's edges.
- Teachers: Khizer Khalid, Faaiz Hassan, Shahzaib Aijaz, Jawwad Mehmood, then the others; on wider screens Khizer and
  Shahzaib are the two large cards in the middle. Theme version 2026112604.

## 2026-11-26 — Rolled back: the previous home page is the public home page again

- Undoes "Home page v2 is now the public home page" (PR #26) at the owner's request, without restoring the database:
  / shows the previous home page again, v2 is back to the admin-only draft at /theme/hikmah/home2.php, teacher photos
  are admin-only again, and v2's links are back to their earlier placeholders. Theme version 2026112603 (newer, so
  no downgrade).

## 2026-11-26 — Home page v2 is now the public home page

- The front page (/) shows the v2 design for everyone; the old home markup is removed from layout_frontpage.mustache.
  /theme/hikmah/home2.php stays as an admin preview.
- Teacher photos are served publicly by home2_photo.php (still kept in moodledata, not in the repository).
- Links: WhatsApp +92 331 2755374 (FAQ line, footer Contact us and Connect), Instagram and Facebook
  (online.hikmah). YouTube and the mobile app link removed. The guide video card leads to the home page until the
  video is ready. About us, Become a teacher, Support our work and the newsletter box stay as placeholders.
- Theme version 2026112601.

## 2026-11-26 — Home page v2: motion and hero light, matching the current home page

- The hero gets the same soft blue and yellow light behind the rosette; the eyebrow, title, text and buttons rise in
  turn; the rosette is now inline so its tiles assemble one by one and the ring turns slowly, leaning toward the pointer
  like the home page hero; "حكمة" pops in. New template home2_rosette.mustache.
- Section headings, promises, spotlight, enroll card, topics, steps, teachers row, ways, video, FAQs, verse and closing
  banner reveal on scroll through the existing motion module (off under reduced motion).
- Featured course card: lit cover, and on hover it lifts, the cover grows and the rosette turns, like the course cards. Class
  times table has no box or column lines, only soft lines between rows.
- Topic, course and teacher rows glide in one smooth eased motion and land on a card edge; they move every 2.5s
  (courses 2.8s) instead of 3–4s.
- Footer: Hikmah Online logo and the paper rosette in the top corner, as in the site footer.
- Verse band: Arabic in white Noto Naskh with the home page sizes; Moodle's grey blockquote colour and left bar removed.
- Theme version 2026112600.

## 2026-11-25 — Home page v2 draft rebuilt from the design canvas (admins only)

- /theme/hikmah/home2.php now follows the "Hikmah Online homepage v2" Claude Design canvas: announcement bar, hero with the
  logo rosette, promises strip, featured course (fixed copy), live course grid, topic carousel with photos and arrows,
  how it works, teachers with photos, ways to learn, "where to start" guide video, five platform FAQs, verse band,
  closing banner and its own footer with newsletter box (not connected). Still needs moodle/site:config.
- Responsive for widescreen, desktop, tablet and phone (portrait and landscape): fewer courses and a swiping course
  row on phones, compact topic cards, two teachers at a time, promises hidden on phones, notch-safe side margins.
- New: templates/home2_arrow.mustache, amd/src/home2.js (row scrolling; pauses on hover/touch, off for reduced
  motion), pix/home2/ (rosette traced from the logo, topic photos from Unsplash, teacher photos served from moodledata/hikmah-media/teachers by the admin-only home2_photo.php, kept out of the
  public repo). Rewritten home2 strings. Theme version 2026112501.

## 2026-11-25 — Branded email templates

- New email layout (theme_hikmah templates/core/email_html.mustache): ink header with logo, white card, yellow pill
  buttons with inline styles, "Seek knowledge with wisdom" footer. New wording for sign-up, password reset/change,
  staff-created accounts, new sign-in alerts, assignment feedback, certificates and enrol_apply notices
  (config/settings/email-strings.php, installed by 135-strings.php).
- Payment emails (paygw_hikmahtransfer notifier) now show a status badge, an order-style payment summary table with
  total, the reviewer's reason, and a course card. Amounts read "PKR 5,000".
- scripts/dev/email-preview.sh mails a sample of every email from the checkout without changing the site. Owner
  approved the second preview round.


## 2026-11-25 — Email sending through Amazon SES

- Moodle now sends mail (sign-up confirmations, password resets, payment and enrolment notices) through Amazon SES
  in Mumbai from no-reply@hikmahonline.com. Domain verified with Easy DKIM (three CNAMEs in Cloudflare, DNS only);
  SMTP login set with ~/set-smtp.sh on the server (now asks for the server, so it works for SES or Brevo). Steps:
  docs/runbooks/contabo.md section 12.
- Tested: a test email reached a Gmail inbox with SPF, DKIM and DMARC PASS. Not tested yet: a real sign-up
  confirmation and a password reset.

## 2026-11-25 — Router check and HTTP/3

- config.php sets `$CFG->routerconfigured = true` (Nginx already sends unknown paths to /r.php), so the
  Environment page Router check stops reporting an error. Found in an error sweep: no PHP, cron or task errors;
  all 5xx in the last day were during deploys.
- Cloudflare HTTP/3 (QUIC) switched off by the owner: some networks broke it (ERR_QUIC_PROTOCOL_ERROR when
  changing pages). Keep it off (docs/runbooks/contabo.md section 11).


## 2026-11-25 — Only Cloudflare reaches the web ports

- scripts/server/cloudflare-only.sh: ports 80/443 accept only Cloudflare's ranges, so the site can't be reached by
  its IP around Cloudflare. IPv4 in Docker's DOCKER-USER chain (Docker's published ports bypass ufw) with a boot
  service; IPv6 in ufw; SSH untouched; `--off` undoes it. Applied on the live server.
- Tested: login via Cloudflare 200; direct IPv4 and IPv6 to the server time out (200 before); ACME path still reaches
  Caddy; boot service re-run gives no duplicate rules; smoke test passed. Not tested: a full reboot.
- Security check the same day: gitleaks full-history run (141 commits) and a pattern search of all commits found no
  secrets; sensitive paths (.env, .git, config, backups, scripts) not served; TLS 1.0/1.1 refused; security headers
  and Secure/HttpOnly cookies present. Moodle's CLI security report crashed (Class "curl" not found) — use the
  browser report (Site administration → Reports → Security checks).

## 2026-11-25 — Moved to https://hikmahonline.com behind Cloudflare

- The site moved from the temporary online.hikmahinstitute.org.pk to hikmahonline.com (owner's Namecheap domain; DNS
  moved from Hostinger to Cloudflare free). The domain's old Hostinger courses site is replaced (its files at Hostinger
  are untouched); no mailboxes were in use, mail records kept as DNS only. The old Moodle address is switched off.
- Cloudflare: proxied, Full (strict), Always Use HTTPS, www → root redirect (301), cache rule for Moodle's theme/JS
  URLs. Caddy keeps its own Let's Encrypt certificate (HTTP-01 reaches Caddy through the proxy).
- Server: `.env.prod` MOODLE_WWWROOT/SITE_HOST changed (backup copy `~/env.prod.bak-20261125`), backup
  20261125-105821 taken first, `tool_replace` rewrote old links in the database, caches purged. reCAPTCHA v2 on
  sign-up turned on with keys for the new domain (030-auth). Steps: docs/runbooks/contabo.md section 11.
- Verified: login page 200 through Cloudflare with "Log in to Hikmah Online" and the Google button, www 301, old host
  no longer answers, smoke test passed (twice), CSS and JS cached by Cloudflare (MISS then HIT), reCAPTCHA on the
  sign-up page. Owner confirmed password and Google sign-in on the new address. Some providers' DNS still showed the
  old Hostinger site for a while after the nameserver change (Chrome secure DNS or mobile data showed the new site).

## 2026-11-25 — Off-host backups follow the same retention

- scripts/backup.sh now applies the 7 daily / 4 weekly / 6 monthly rule to the R2 copy too; before, R2 kept every set
  forever. Remote pruning runs only when the listing succeeds and contains the new set. Tested with the real R2 set
  list and 8 months of simulated nightly sets (keeps 16). Server: Docker build cache cleared on 2026-11-24 (disk 76% → 16%).

## 2026-11-24 — Home page v2 draft: visual fixes

- Quote cards and the verse band no longer show Moodle's grey blockquote bar; the free taster band drops the corner
  pattern that sat behind its small print. Draft page only; SCSS and template, no version bump.

## 2026-11-24 — Home page v2 draft (admins only)

- theme_hikmah: new draft page /theme/hikmah/home2.php built from the "Homepage Copy" doc: announcement bar, hero,
  four promises, topic tiles, featured course spotlight (or a row of cards once there is more than one course), how it
  works, teachers, learning formats, sample student quotes (marked as samples), free taster, FAQ, verse and closing call
  to action. Courses and teachers come from the live catalog. Reuses the home page blocks; new styles in
  scss/hikmah/_home2.scss. Needs moodle/site:config, so only site admins can open it. The front page is unchanged.
- Not in the draft: the four-column footer and newsletter from the doc (the site footer is shared by every page).

## 2026-11-24 — One enrollment per learner per course

- Payment: a learner who already has the course (any enrollment method) is not offered the pay page, cannot
  submit a transfer, and a reviewer cannot approve one (the approval is refused with a message, so they reject
  it instead). This was how demo.student1 got enrolled twice in Foundations of Tajweed (manual, then fee).
- Staff enrolling someone by hand who already has active access another way: the new manual enrollment is
  removed at once (local_hikmahaccess observer). Cohort sync is left alone.
- Users page (teacher view): a learner enrolled two ways shows once, with the first enrollment.
- PHPUnit: request_test (enrolled learner cannot submit; approval refused) and new enrolment_test.
## 2026-11-24 — JavaScript builds on GitHub

- New workflow amd-build.yml: when a branch changes a plugin's amd/src, GitHub rebuilds amd/build with
  Moodle 5.3's grunt, commits it to the branch and starts CI (without Behat) and the secrets scan on that
  commit. ci.yml gains a "Run Behat too" input for manual runs (default on); no check was relaxed.
- scripts/dev/build-amd.sh rebuilds amd/build locally with a portable Node 22 and Moodle's grunt, no Docker.
- Payment Behat: the test payment account has an IBAN so the pay page opens. Payment events use the course
  context; test user names fixed in local_hikmahaccess userlist_test.
- Payment: "a teacher is refused the review queue" moved from Behat (which fails any step that lands on an
  error page) to PHPUnit (test_teacher_denied_review_queue). The other Behat journeys are unchanged.

## 2026-11-24 — graphify code map for Claude sessions

- Claude Code tooling: the graphify skill (project-scoped, .claude/skills/graphify) and its hooks (.claude/settings.json) so the
  main chat, forks and subagents query a local knowledge graph before searching files. graphify-out/ is built locally with
  `graphify update .` and git-ignored; .graphifyignore keeps .env files, backups, Moodle source and session worktrees out.
  No effect on the site or the server.

## 2026-11-23 — Attendance tables renamed

- Course form on phones: the step bar shows step numbers only (the current one highlighted) and a
  smaller "Preview card" button, so all four steps fit without swiping.
- Server: kernel 6.8.0-151 (TCP fix CVE-2026-98432) and ClamAV 1.5.5 (10 scanner CVEs) applied after a CVE
  review of every component; everything else was already on its fixed version. An @reboot job now starts all
  containers after a reboot (the moodle container stayed down once); documented in runbooks/contabo.md.
- local_hikmahattendance tables renamed from local_hikmahatt_* to local_hikmahattendance_* (link, decision,
  audit, course) so they carry the plugin name, as Moodle requires. The upgrade step renames them in place
  and keeps every row; take a backup before deploying.

## 2026-11-23 — Plugin checks pass

- All Hikmah plugins pass moodle-plugin-ci on Moodle 5.3 again: code style, PHPDoc, valid template HTML
  (account details, history times and the statistics blocks), stylelint on the theme SCSS, rebuilt payment
  JavaScript, a PHPUnit warning and the payment Behat setup (the transfer gateway is enabled first).

## 2026-11-20 — Live classes standard; attendance marked by the platform

- Course form ("Add a new course" / course settings): four steps (Basics, Catalog details, Certificate rules,
  Advanced settings) with a step bar, labels above fields, a save bar that stays on screen and a live
  preview of the catalog card (theme_hikmah/courseform). The two certificate fields moved to their own
  custom-field category "Certificate rules" (060-courses.php; values kept). Presentation only: the same
  fields are saved.

- Course visibility: the course form now offers Hidden (only staff), Public, or Scheduled (hidden until a
  chosen date and time, then public by itself, checked every 5 minutes; local_hikmahaccess, table
  local_hikmahaccess_publish). Scheduled courses show "Scheduled: <time>" on the course management page.
- Version control: each change on its own branch, merged into main through a pull request the owner
  approves, then deployed. A pre-push hook (.githooks/pre-push) refuses pushes straight to main.

- "Users" tab (local_hikmahaccess): administrators, managers and support see every user (view only: Moodle's own
  user list without its edit actions, plus the phone number); teachers see the students of the courses they
  teach (name, email, phone, course, enrolled on, last access). Download for administrators and managers only;
  finance reviewers and learners get no tab. Replaces support's "People" tab. Each view is logged.
- Users page: filters match the columns on screen; administrators and managers get a "Columns" button to show
  any detail (gender, date of birth, guardian, city, country, sign-in method, roles, number of courses, joined,
  first and last access, last IP...), remembered per person. Support keeps name, email, phone and last access.
- Users page: the table scrolls inside a screen-high box, so its sideways scrollbar is always in view; the header
  row stays put and cells stay on one line.
- "Download table data as" rows (every downloadable table): label, format list and Download button centred on one line.
- Users page: a Courses column shows each person's courses as tags (on by default, support included); the Courses filter
  matches a course name.
- Releases: every successful deploy is tagged live-<date>-<commit> on GitHub with the backup taken before it;
  scripts/deploy-live.sh <tag> goes back to an earlier release (docs/runbooks/contabo.md).
- Smoke test: the "cron last run" check waits up to 3 minutes for cron after a long deploy instead of failing.
- Deploys reload PHP-FPM after the upgrade: production PHP kept the old class list, so new code (the Users
  page) answered "class not found" until a reload.
- CI trimmed (GitHub Actions free minutes ran out, 2026-11-23): plugin checks run only when plugins/ or
  versions.lock change, a newer push cancels the older run, Behat runs weekly and on demand, jobs time out
  after 40 min; the secrets scan moved to secrets.yml (every push). local_hikmahcompletion added to the matrix.

- Off-site backups go to Cloudflare R2 instead of Backblaze B2 (owner, 2026-11-23): `~/set-r2.sh` on the
  server writes the rclone remote and BACKUP_REMOTE; runbook contabo.md section 8.

- Monitoring (security review fix 9): the cron container pings HEALTHCHECK_CRON_URL after each successful
  cron run and backup.sh pings HEALTHCHECK_BACKUP_URL when it finishes (both optional; empty = off).
  Uptime, server and alert setup (HetrixTools, Healthchecks.io; alerts to Discord and email) in docs/runbooks/monitoring.md.

- Sign-up page: "Continue with Google" button above the form (and an "or sign up with email" divider),
  shown once Google sign-in has its keys (030-auth.php reads GOOGLE_OAUTH_CLIENT_ID/SECRET).
- Moodle app: signs in through the website (embedded browser), so two-step sign-in applies there too;
  managers, finance reviewers and support get no app access (createmobiletoken prohibited), since the
  app's password endpoint skips two-step sign-in.
- Two-step sign-in (tool_mfa) for site administrators, managers, finance reviewers and support: an
  authenticator-app code, 7 days' grace to set it up; teachers and learners unaffected. Email codes off
  (no outgoing email yet). Failed sign-in alerts (10 in a row) go to the main administrator. Sign-up
  reCAPTCHA comes on by itself once RECAPTCHA_SITE_KEY / RECAPTCHA_SECRET_KEY are set.
- Plugins updated (security review): mod_attendance 2026111201 (group access and self-marking checks),
  tool_certificate and mod_coursecertificate 5.0.12 (now declare Moodle 5.3 support; revoke fix).
- Security review fixes: the admin password goes only to the one-time install command, no longer into the
  running containers; Nginx passes the real visitor address on (Moodle logged every visitor as Caddy's
  172.18.0.9) and limits sign-in, sign-up, password-reset and app-token posts to 20 a minute per visitor
  (bursts of 30; 429 after); Content-Security-Policy (object-src none, base-uri and frame-ancestors self,
  upgrade-insecure-requests) and Permissions-Policy (unused device features off) headers.
- Spelling: "enroll" everywhere people read it (Enroll, Enrollment, Unenroll), in Hikmah's own wording and,
  through the en_local language pack (135-strings.php), in Moodle's and its plugins' wording (338 strings).
  Code names and addresses (enrol_fee, /enrol/) are unchanged.
- Course list (left drawer): a lock beside a class that has locked items; a held live class reads
  "Class recording" there too. Attendance page: "Not marked yet" instead of "?" (and "–" for its points).
  Date of birth left empty is now refused by the server as well (local_hikmahaccess). Live class: the main
  buttons are Hikmah blue, no longer near-black on the dark meeting background.
- Course list: on short pages it now ends where the footer starts, so its last classes stay reachable
  (the footer used to cover them).
- Security: Nginx no longer serves Moodle's source, test and package files (/behat/, db/install.xml,
  upgrade.txt, environment.xml and the like; Moodle's "public paths" check). "Open to search engines"
  off: it only let crawlers in as guest, and guest access is off.
- Forms: date of birth and a payment's "date paid" start empty ("Day / Month / Year", required) instead of
  showing today's date; no default country (was Pakistan), so the profile form asks for it.
- Google sign-in no longer asks for an email confirmation (Google has verified the address); a Google
  account joins an existing account with the same email (owner's decision, 030-auth.php).

- Theme: a held class is titled "Class recording" on the course page (not while editing); Moodle's
  "Opens / Closes" under a scheduled live class becomes "Starts: Sat 21 Nov, 6:00 PM · Duration:
  1 hour" ("Started" once held). Student dashboard: attendance % per course and an Attendance tile
  (mod_attendance's own numbers, marked classes only).
- local_hikmahattendance 0.2.0: a live class with an opening and closing time gets its register
  session (an existing one at that time is reused), the link, and automatic marking for its course
  (observer on course module created/updated; `manager::ensure_for_room`; moving a class not yet held
  moves its session). With autowrite on and no BBB report 2 hours after class, learners who joined
  are marked Present and the rest Absent; a report arriving later replaces those marks. `link.php`
  uses the shared `manager::create_session`. Tests: join-log fallback and room set-up.
- `090-attendance.php` runs the same set-up for existing scheduled live classes.
- Demo Tajweed course: rooms close at class end (one hour) instead of 30 minutes after.
- Decision change (owner, 2026-11-20): autowrite no longer ships off for scheduled classes; PRD
  ATT-05, open decisions and CLAUDE.md updated.
- Instructor view: dashboard for people who only teach shows Courses, Students, Classes this week
  and Class attendance, and "Your courses" with students and attendance per course (no learner
  progress rings). Attendance review page explains automatic marking when autowrite is on, names
  each live class by its class section, and uses 12-hour times throughout.
- Demo Tajweed course: class time no longer repeated in the section summaries; the emptied general
  "Live classroom" removed.
- Instructor UI pass: teachers were tagged `hk-learner` (they lack `moodle/course:update` by design),
  so the learner check now uses `moodle/grade:viewall`. Activity-header dates wrap instead of running
  off the page. Footer text kept clear of the "?" button. Recordings table hides the repeated name
  and description columns for everyone. Teacher menus trimmed (050-roles): filters, content bank,
  permissions, LTI tools, AI usage, course reset, attendance status set, temporary users and import.
  "Attendance reconciliation" renamed "Live class attendance"; dashboard tile "Classes needing
  attention".
- Held live class page headed "Class recording" (as on the course page); recording dates reordered to
  "Wednesday 18 November 2026"; forum discussion list shows topic, replies and actions only on phones.
- Staff dashboards: managers and support (no enrolments) see site numbers, the site's courses and its
  upcoming live classes; finance reviewers see payment numbers only. Grading and attendance tiles open
  the course with the work. Payment queue, attendance pages, course management and the progress
  report no longer widen the page on phones (shrinkable grid column, wrapping action bars and selects,
  hidden table labels kept inside the table's scroll box).
- Finance reviewer pass: on narrow screens the receipt sits above the decision buttons; payment dates
  read "19 November 2026, 8:28 PM"; "Payment reviews" is highlighted in the menu on its pages; "My
  courses" is hidden for finance reviewers with no courses. (A typo in that last change broke pages for
  finance reviewers for about 3 minutes; fixed in 2d874b8.)
- Support pass: support may view student and teacher roles (050-roles), so participants pages show
  roles instead of "No roles"; the course Grades tab is hidden from staff who are not on the course and
  cannot see grades (it led to "Cannot view grades."); "My courses" hidden for staff with no courses
  who cannot create one; new "People" menu item opens the site participant list, headed "People",
  without the site-level Roles and Groups columns.
- 060-courses removes Moodle's empty install-time "Category 1" once real categories exist (owner's
  decision); course requests default to the first remaining category. Skipped if it holds anything.
- Sign-up is one short form (owner's review): local_hikmahaccess skips the policy tool's reading and
  consent pages (after_config hook sets its pre-signup flag on /login/signup.php) and adds one required
  "I agree to the Terms of Use and Privacy Policy" checkbox with links; the policy tool still records a
  versioned acceptance of each compulsory policy when the account is created. City, country and the
  Hikmah profile fields are off the form (040-profile: signup = 0); the required ones are asked after
  the first sign-in. Password rules sit under the password box. Required fields are marked "*"
  (theme icon system maps core:req to fa-asterisk). Sign-in/up pages no longer overflow on phones and
  have more room around the form. The live class page shows "Starts … · Duration …" too.
- Course pages in the owner's reference style: the course home opens on the learner's current class
  (next or ongoing live class, else first class with something left to complete) on Moodle's own
  section page, with the class list (course index) on the left; edit mode keeps the full page. Each
  item says what it is and how long ("Quiz • 20 min", "Assignment • Due Sat 21 Nov"); each class page
  has a summary line ("1 live class · 2 readings · 1 quiz"). "General" reads "Course info"
  (135-strings). The footer spans the window over the class list instead of being cut by it.
- New plugin local_hikmahcompletion: certificate rules per course. Certificates were being issued to
  anyone who opened them (no restriction, no completion rules). Each course now sets a minimum course
  grade and a minimum attendance (course fields certgrade/certattendance, or the course's "Certificate
  rules" page for teachers; defaults 50% and 75% in 100-certificates); item weights stay in Gradebook
  setup. rules::sync() sets the register's pass grade and completion, the course completion criteria
  (every tracked activity + course grade) and the certificate's restriction; it re-runs when activities
  or course settings change, and once for every course from 100-certificates. scripts/dev/
  revoke-unearned.php revokes unearned certificates of demo accounts only. PHPUnit written, not run.
  The certificate shows to learners as locked with every requirement listed (a hidden failing
  condition had hidden it entirely).
- Course items: the type label is left out when the name already says it ("Your certificate", "Quiz 1:
  …") and for live classes (their Starts/Duration line says it). Once a learner has submitted an
  assignment, finished a quiz attempt or completed an item, its "Due / Closes" line is removed and the
  label reads "Submitted" or "Attempted".
- Header loads at once: the top menu is server-rendered (theme override of core/primarymoremenu without
  Moodle 5.3's React PrimaryNav, which replaced the menu only after its scripts loaded and measured;
  core/moremenu still handles "More"). Logos shrunk from 900x434 (19 KB) to 360x174 (4 KB / 3.5 KB);
  the header logo is preloaded with high priority and the footer logo is no longer lazy-loaded.
- Profile, grades, My payments and preferences open with the dashboard's banner (eyebrow, title, lead
  and numbers: courses/completed/certificates; graded courses/average; waiting/needs action/approved);
  Moodle's repeated page heading is hidden there and the content sits in the dashboard's white panels.
- Follow-up: the logo resize was reverted (GD's palette conversion dropped the transparency, and the
  header logo showed on a black box for about 4 minutes); the originals stay, with preload and high
  priority. The grades banner read the course id as the user id (showed 0 courses); fixed. The
  repeated avatar heading is hidden (Bootstrap's d-flex is !important). Until core/moremenu has moved
  overflowing items into "More", the menu's second line is clipped (hk-pending) instead of wrapping.
  050-roles: no block editing on one's own profile (moodle/user:manageownblocks prevented), so learners
  no longer get "Edit mode" and "Reset page to default" there.
- Top menu look (owner's choice): exactly Moodle 5.3's own menu look (design-system nav pills through
  its --mds-* variables: Noto Sans 0.875rem, grey selected pill with a 4px blue dot, no underline or
  click box) on the fast server-rendered menu, centred on the bar like the logo and avatar, text 15px.
  Profile, grades, payments and preferences highlight
  Dashboard instead of Home.
- Catalogue cards: the start date reads "Starts 1 Nov" or "Started 1 Nov" (year added when it is not
  this year) instead of "1/11/26". Month names use US English (135-strings: langconfig locale en_US),
  so September is "Sep", not Australian "Sept", across the site.

## 2026-11-19 — One live class per class

- Theme: under every scheduled live class (opening and closing time) the course page shows
  Upcoming + "Join class", Live now + "Join now", or Held + "Watch recording" (in-portal player),
  "Recording is being prepared" or "No recording". Dashboard sessions link to their own room.
- Demo Tajweed course (`scripts/dev/tajweed-liveclasses.php`, run on live): a "Live class" at the top
  of each class section; recordings, attendance links and evidence moved from the general room,
  which is hidden; upcoming classes' materials restricted per activity so their room stays visible.

## 2026-11-19 — Demo course "Foundations of Tajweed" built out

- `scripts/dev/tajweed-course.php` (+ `tajweed-content.php`, `tajweed-gradebook.php`): eight live
  classes on Saturdays and Sundays from 1 November 2026 (five held, three to come, notes released the
  day before each class), lesson notes with Arabic examples, PDF slides, handbook, book, glossary,
  links, handouts, poll, survey, three quizzes, three assignments, four announcements and Q&A.
  Built as the instructor and assistant (attendance taken, work graded with feedback, questions
  answered) and as each student (submissions, quiz attempts, progress). Gradebook weighted as the
  handbook says. Run on the live site on 2026-11-19; `--dry-run` rolls everything back.
- Theme: activity dates wrap on narrow screens; inline Arabic slightly larger; only column headings
  in small capitals (grade report item names are readable).

## 2026-11-19 — Student side: no repeated titles or clutter

- Theme: `theme_hikmah_page_init` adds body class `hk-learner` on course pages for people who
  cannot edit the course. Breadcrumb's current-page item hidden (it repeats the title); live class
  room heading hidden; students' recordings table without the Name/Description columns, durations
  in minutes, paging only with more than one page; attendance period filters hidden for students;
  "Verify certificate" only in the top menu for visitors who are not signed in (footer for all).
- `120-theme.php`: Timeline, Recently accessed items and Calendar removed from dashboards (they
  repeat "Coming up" and "Continue learning"). `010-site.php`: competencies off.
  `090-attendance.php`: attendance default view "All".

## 2026-11-19 — Recordings table; session locks after deploys

- Theme: mod_bigbluebuttonbn's YUI recordings table is fitted to the page (YUI fixes it at its
  load-time width), restyled, and shows "No recordings yet." when empty; Moodle's standard wide
  tables scroll inside themselves on phones.
- Deploy restarts cut off in-flight requests, leaving Redis session locks that blocked those users
  with a 500 for up to two hours. `upgrade.sh` now clears them after the restart and
  `session_redis_lock_expire` is 360 s.

## 2026-11-19 — Account pages per role

- `050-roles.php`: personal access tokens (`moodle/api:createtoken`) prevented for every role but
  the super administrator; the Moodle app's own sign-in permission (`createmobiletoken`) unchanged.
- `120-theme.php`: user menu no longer lists Preferences twice (Moodle adds it itself).
- `local_hikmahaccess`: Preferences page hides Preferred language and Editor preferences for
  everyone but the administrator, and Content bank preferences for people without content-bank
  access. PHPUnit `preferences_test` added (not yet run: no PHPUnit setup on the live server).
- `role-audit.php`: two new rows (tokens: admin only; app sign-in: everyone).

## 2026-11-19 — English interface only; lighter fonts; MathJax off

- `010-site.php`: language menu off, Urdu and Arabic language packs uninstalled, users/courses
  on those languages moved to English; MathJax filter disabled (it loaded from a CDN).
- Theme: RTL page-layout partial removed. Arabic/Urdu fonts kept for course text (they download
  only when a page contains Arabic script). New 5.8 KB "Hikmah Brand Arabic" font for the logo
  word in the footer and hero, so pages no longer load the 124 KB Kufi font for four letters.
- PRD section on accessibility updated with the owner's decision.

## 2026-11-19 — Student pages: UI/UX fixes

- Phones: 16px side margin, padding inside the white content card, drawer buttons parked in the
  bottom corners (Boost's hide-on-scroll never fires because Hikmah scrolls the window), footer
  reaches the bottom of short pages. Course pages drop the outer white card.
- Dashboard: "Coming up" shows register sessions as "Live class" linked to the classroom; core
  "Course overview" removed from dashboards (`120-theme.php`), still on My courses.
- New `135-strings.php` (en_local language pack): "Live class" instead of "BigBlueButton",
  "Your teacher hasn't started the class yet.", plain attendance wording. Theme icon for live
  classes. Demo generator writes real descriptions instead of "Test …".
- Deploys keep browsers' cached script bundle unless JavaScript changed (`HIKMAH_PURGE_JS`).
- Not changed: the "?" for upcoming sessions on the attendance page is hard-coded in mod_attendance.

## 2026-11-19 — Role access tightened

- `050-roles.php`: managers get the payments report and lose "log in as"; dashboard "Edit mode"
  only for the super administrator; the classmates switch `HIKMAH_STUDENT_PEERS` (default off)
  prevents students' `moodle/course:viewparticipants` and `moodle/user:viewdetails`, and restores
  the student role's defaults when turned on.
- New `local_hikmahaccess`: keeps every student's "who can message me" preference at "my contacts
  only" while the switch is off (observer on role assignment + hourly sync), which blocks
  student-to-student messages but not student↔teacher (teachers hold `moodle/site:messageanyuser`
  in their courses). PHPUnit `peers_test` covers off/on/sync/staff.
- Theme: "Payment reviews" in the top menu for users who can review payments (finance, managers,
  administrator), via Moodle's `primary_extend` hook.
- `scripts/server/role-audit.php`: read-only PASS/FAIL check of the agreed access table and the
  three messaging rules, run on the live site after the deploy.
- Laptop dev site deleted on 2026-11-19 to free disk space; work continues on the live site.

## 2026-11-18 — Enrolment page: one simple flow, and approval courses work again

- **Bug:** applying for an approval course always said "Enrolment is disabled or inactive". The
  demo script created the enrol_apply instance without `customint6` (accept new applications);
  fixed in `seed.php` and on both sites. The plugin's own default is on, so instances staff add
  through Moodle were not affected.
- **Bug:** the Hikmah course page never showed "Application sent": enrol_apply stores a new
  application as status 1 (suspended), the page only checked 2 (wait list). Now checks both.
- **Flow:** the theme now renders Moodle's enrolment page (`core_course_renderer::enrolment_options`
  override; core untouched). When it has nothing the Hikmah course page does not already offer
  (free, paid, or any course opened by someone not enrolled) it sends people to the course page.
  Approval courses get a short "Apply to join this course" page: a compact course card with a
  link to the full details, three plain steps, an optional note box and a "Send application"
  button (the plugin labelled it "Enrol me"). After applying, the student lands on the course
  page with "Your application has been sent" and an "Application sent" button.
- Verified on the laptop site: a full application as a demo student (saved, redirected, button
  state), page alignment at 390px and 1440px, no sideways scrolling.
- Note: the messages say staff will email the student; email is not set up on the live site yet.

## 2026-11-18 — Payment page redesign; full-width pages and footer

- **Width (site-wide):** Moodle capped standard pages, and their footer, at 830px. Set
  `$course-content-maxwidth: 1120px` (matches Hikmah's own pages; Boost derives drawer positions
  from it) and made the Hikmah footer span the window (it was capped and rounded like a card).
  Checked on the payment page, dashboard, course enrolment page and payments list.
- **Payment page:** one heading (was "Pay by transfer" twice), the course name and a shorter
  intro; account details as rows with the label above an aligned value and the copy button on the
  right; the receipt form stacked with required marks next to labels, the date on one line, the
  file picker without folder/view/path controls, and no duplicate size/type lines (the hint says
  it). "Paid by" is hidden when only one method exists. Removed the step-2 sentence that repeated
  its title; the live note is now just the NTN (the reference instruction already appears once).
- **Phones:** the payment panels no longer push the page wider than the screen (390px check:
  page width 390); Moodle's footer pop-up contents, shown inline on phones, are styled into the
  footer and lose the links the Hikmah footer already has.
- **Dashboard:** "Course overview" and "Timeline" now line up with the welcome banner.
- Verified on the laptop site with headless Chrome at 1440px and 390px; payment PHPUnit tests
  pass (10); the single-method form hides the choice and validates.

## 2026-11-18 — Bank transfer details live; Nginx survives Moodle restarts

- Live site: transfer details set in `.env.prod` (account title, bank, account number, plus the
  NTN in the payment-page note) and applied; the payment gateway is now enabled with the bank
  method. JazzCash, Easypaisa and Raast are still empty, so only bank transfer is offered.
- `HIKMAH_TRANSFER_NOTE` was read by `070-enrol.php` but never passed to the containers; it is now
  in `compose.base.yml` and documented in `.env.example`.
- Incident (about 2 minutes, live site): recreating only the moodle container left Nginx sending
  requests to its old address, so every page returned 502 until Nginx was restarted. Nginx now
  resolves the PHP-FPM host through Docker's DNS on each request (`resolver 127.0.0.11`,
  `fastcgi_pass $hk_fpm`). Verified on the laptop by recreating only moodle (site stayed 200),
  then deployed to the live site; smoke test passed.

## 2026-11-18 — Live classes on the live site

- BiggerBlueButton (`hikmahonline1`) connected on https://online.hikmahinstitute.org.pk:
  `BBB_SERVER_URL` / `BBB_SHARED_SECRET` copied from the laptop site into `.env.prod` on the server
  (never through Git or chat), applied by `configure.sh`; the server accepted the secret.
- The owner switched off BiggerBlueButton's "BlueTune" app/browser join screen. Verified: joins go
  straight to the class page, which sends no frame-blocking headers.
- Branding verified: BiggerBlueButton applies `bbbext_hikmah`'s stylesheet (class buttons render
  in Hikmah blue `#0a6a9c`).
- The owner tested a real class (teacher and student) in the in-portal classroom page: it stays
  inside Hikmah with microphone and camera working.
- Fixed (classroom page): microphone and camera were refused inside the class because the frame's
  `allow` list only covered the frame's starting address (this site); it now names the
  BigBlueButton server's origin as well. The owner confirmed audio and video work.
- Fixed (classroom page): ending a meeting showed "The class could not be opened here". The page
  now notices the class opening by checking every second (the class page can take long to fire
  `load`), and any return to this site after that shows "You have left the class". Tested on the
  laptop site headlessly and confirmed by the owner on the live site.
- Fixed: `seed.php` passed `participants` to the test-data generator, which ignores it, so demo
  classes had no moderator and could never start. It is now set after creation; the four demo
  classes on the live site were corrected the same way.

## 2026-11-18 — Live on Contabo: https://online.hikmahinstitute.org.pk

First production install, following `docs/runbooks/contabo.md` (runbook corrected as it ran).

- Server: Contabo, 157.173.114.25, Ubuntu 24.04.5, 4 vCPU / 7.8 GB / 96 GB, x86_64.
- `bootstrap.sh` fixes found on the real server: Contabo puts the key on `ubuntu` and gives root a
  "log in as ubuntu" redirect, so keys are now copied from the sudo user and stripped of forced
  commands; the no-password rule moved to `01-hikmah.conf` because Contabo's `50-cloud-init.conf`
  (read first, first value wins) turned password logins back on. Verified: password logins refused.
- Code copied from the laptop (tracked files only); images built on the server
  (`IMAGE_PULL_POLICY=never`); `SITE_ENV=prod`.
- `install.sh` passed, including the smoke test over HTTPS; Let's Encrypt certificate issued
  (valid to 16 Feb 2027); HTTP redirects to HTTPS; all containers healthy; `configure.sh` second
  run 0 changes; 2.2 GB memory in use.
- First backup taken (5 MB) and nightly backup scheduled at 02:15 UTC. Backups stay on the server
  until `BACKUP_REMOTE` (Backblaze B2) is set.

Still to do: off-site backups, SMTP sender, BBB server URL and secret, real bank/wallet details,
approved privacy notice and terms.

## 2026-11-17 — Hosting on Contabo

Decision: the site is hosted on a Contabo Cloud VPS 20 (6 vCPU, 12 GB, 100 GB NVMe, Ubuntu 24.04,
Singapore). This replaces the guide's 160 GB disk minimum for the pilot; recordings live with the
BBB provider, so 100 GB is ample.

### Added

- `scripts/server/bootstrap.sh`: one-time preparation of a fresh Ubuntu 24.04 server (security
  updates and automatic security updates, `hikmah` user, firewall for SSH/HTTP/HTTPS only,
  fail2ban, Docker from Docker's repository with log rotation, 4 GB swap, rclone; password SSH
  logins switched off only once a key is in place).
- `scripts/server/new-env.sh`: creates `.env.staging` / `.env.prod` on the server with generated
  database password, administrator password and upgrade key; never overwrites.
- `docs/runbooks/contabo.md`: from purchase to live HTTPS site with nightly off-site backups.
- `IMAGE_PULL_POLICY` (compose.server.yml, .env.example): `never` lets the images be built on the
  server instead of pulled from GitHub's registry.

### Verified

- Both scripts pass `bash -n`; `new-env.sh` tested in a scratch folder (fills address and email,
  generates secrets, refuses to overwrite, rejects `https://` in the host).

### Not verified

- Nothing has run on a real Contabo server yet; `bootstrap.sh` has not been executed anywhere.
- `.github/workflows/build.yml` (registry images) has never run.

## 2026-11-14 — Smooth scrolling and login page polish

### Changed

- **Smooth scrolling.** The pulsing red "Live" dot on course cards animated a box-shadow, which
  repainted the whole card on every frame for as long as the page was open. It is now a separate
  ring that only scales and fades (GPU-composited) and pauses when off screen. Rosette animations
  pause off screen; the quote rosette breathes as one piece instead of tile by tile. The top bar
  and catalog search bar no longer blur what scrolls behind them (a live blur is repainted on
  every scroll frame). Scroll reveals move less (16 px instead of 28 px) and drop their GPU layer
  once shown.
- **Login page.** The rosette is smaller, set back and faded, with dark shading behind the logo
  and the message so neither is covered. Moodle's footer links (data retention summary, mobile
  app) now sit in the card's link row instead of an unstyled list under the page; the duplicate
  "Policies" link is hidden (same page as "Privacy and terms").

### Measured (headless Chrome, CPU slowed 4×, real mouse-wheel input)

- CPU busy time on an idle page, per 3.3 s: catalog 1,415 → 169 ms, course detail 1,017 → 51 ms,
  home about 17 ms once settled.
- Home page while scrolling: 40 → 55 frames per second, dropped frames 24 → 4.
- Not measurable headless: the cost of the removed blur, which falls on the graphics chip.
  Check on a real laptop and phone.

## 2026-11-14 — Speed and UI review

### Faster

- **Developer debugging is now opt-in on dev** (`MOODLE_DEBUG=developer`). It made Moodle rescan
  every plugin folder on each request: about 180 ms for every script, font and image, and a page
  makes around a hundred of them. Scripts, fonts and images now take under 10 ms each, and pages
  about 0.08–0.18 s on the server instead of 0.3–0.5 s.
- PHP: `opcache.revalidate_freq` 0 → 2, longer realpath cache, more spare PHP-FPM workers.
- Nginx: `open_file_cache`, `gzip_vary`, `gzip_proxied any`, no re-compressing of woff2.
- Scroll reveals no longer wait for Moodle's script bundle: a small inline script in the page head
  shows content as it scrolls into view. Before, sections stayed blank until all scripts had loaded.

### UI fixes

- Page titles no longer read "… | Hikmah | Hikmah" (Moodle already adds the site name).
- Course detail pages highlight "Courses" in the top menu instead of "Home".
- Dashboard: progress rings show "0%" instead of "0"; on phones the decorative tiles no longer sit
  on top of the date and greeting.

### Fixed in this pass

- A static-file Nginx rule I added stole Moodle's font and image addresses, so fonts and icons
  failed to load; removed before finishing.

### Verified on the laptop

- Timings above (curl, 4–5 runs each); page review at 1366 px and 375 px: no sideways scrolling,
  no broken images; `check-pages.sh`, `smoke-test.sh`, `configure.sh` second run 0 changes.

### Not done

- The stylesheet is 1.4 MB (245 KB compressed), mostly Moodle core's Font Awesome, Noto Sans JP and
  VideoJS font rules. Trimming it means overriding core styles; left as is.
- Moodle's policy-acceptance page (shown at sign-up) and the cookie/policy banner still use plain
  Moodle styling; the policies themselves are drafts.
- Real-device testing, RTL, accessibility audit, load test.

## 2026-11-13 — Hikmah look inside the live class (bbbext_hikmah)

Approved by the owner in chat; a fourth Hikmah plugin, not in the original PRD or build guide.

### Added

- **`bbbext_hikmah`** (`plugins/mod/bigbluebuttonbn/extension/hikmah`), a BigBlueButton extension
  subplugin using Moodle's `action_url_addons` extension point (no core or BBB module change). It
  only adds parameters to the calls Moodle already sends to the BBB server:
  - join: Hikmah colours (`userdata-bbb_custom_style_url` on HTTPS sites, inline
    `userdata-bbb_custom_style` on HTTP sites such as the laptop), `userdata-bbb_client_title`,
    and `userdata-bbb_display_branding_area` on HTTPS;
  - create: `logo` and `darklogo` from the theme, on HTTPS sites only.
- Stylesheet `client/classroom.css`: sets the web client's colour variables only, no generated
  class names. Setting `bbbext_hikmah | brandclient` from `HIKMAH_BBB_BRANDING` (default 1) in
  `config/settings/080-bbb.php`. Wired into the image, dev mounts, CI matrix and README.

### Fixed

- Classroom page: the "can this class be joined" check read a cached meeting status and could turn
  people away from a running class. It now asks the BBB server, and lets the join decide if the
  server cannot be reached.

### Found

- **Why learners still left the portal:** the BBB host in use (BiggerBlueButton) puts its own
  "Join meeting" screen in front of every class; its "Join from browser" button opens a new
  window. Only the account owner can switch it off (BiggerBlueButton settings, "mobile" section).
  Until then the class cannot load inside the frame.
- The BBB server URL and secret on this laptop were entered in the admin screen, not in `.env.dev`
  (both are empty there), so a rebuilt site would fall back to Moodle's free tier. Add them to
  `.env.dev` to make it repeatable.

### Verified on the laptop

- PHPUnit `branding_test` (4 tests, 24 assertions) passes; plugin installs through the upgrade;
  `configure.sh` second run 0 changes; `scripts/dev/check-pages.sh` passes.
- A real join link from the dev site carries `userdata-bbb_client_title` and a 601-character
  inline `userdata-bbb_custom_style`.

### Not verified

- Whether BiggerBlueButton honours the colours, title and logo: the class could not be opened in
  the frame while the provider's join screen is on. The colour variable names come from the
  BigBlueButton web client and were not checked against this provider's version.
- The HTTPS path (stylesheet address and logo), moodle-plugin-ci, Behat.

## 2026-11-13 — In-portal classroom (live classes and recordings stay inside Hikmah)

Approved by the owner in chat; not in the original PRD or build guide (see PRD section 15).

### Added

- **Classroom page** `theme/hikmah/classroom.php` with its own `classroom` layout: a slim Hikmah
  bar (class, course, Open in a new tab, Full screen, Leave) and the BigBlueButton room in a frame
  that fills the window. The frame loads the BBB activity's own `bbb_view.php` join or play
  address, so access checks, the Join log and the recording-played event are unchanged, and
  attendance reconciliation is unaffected. The BBB server stays on its own host.
- **Link rerouting** (`theme_hikmah/classroom` AMD module): on BBB activity pages, "Join session"
  and recording playback open the classroom page instead of a new window. Ctrl/middle-click keeps
  the standard new-window behaviour. No core or BBB module file is changed.
- **States:** joining, live, left the class (rejoin or back to course), opened in another tab,
  could not open (retry or new tab). A leave-page prompt guards a running class against a stray
  Back or reload.
- **Setting** `theme_hikmah | embedclassroom` from `HIKMAH_EMBED_CLASSROOM` (default 1) in
  `config/settings/120-theme.php`; set 0 to return to the standard new-window join.

### Fixed

- `theme_hikmah\hook_callbacks::is_active()` used `isset()` on the page's magic `theme` property,
  which is always false, so the motion script and the staging banner were not being added to any
  page. Now reads the property directly.
- Demo seed: live classrooms had an empty participant list with "wait for moderator" on, so no one
  could start a class. Teachers and assistant teachers are now moderators (existing demo rows
  updated on this laptop).

### Verified on the laptop

- Teacher clicks "Join session": no new window; the classroom page opens and the BBB host's page
  renders inside the frame (desktop and 375 px wide).
- Student opening the classroom before a moderator has joined is sent back to the activity page
  with a notice.
- Left-the-class, another-tab and rejoin states; `configure.sh` twice (second run 0 changes);
  `scripts/dev/check-pages.sh` passes.
- The BBB host in `.env.dev` sends no `X-Frame-Options` or `frame-ancestors` header on its client
  page, and its cookies are `SameSite=None; Secure`.

### Not verified

- A full class with audio, camera and screen share inside the frame: browsers only allow these in
  a framed page on HTTPS, so this needs staging. The BBB host also shows its own "Join meeting"
  choice screen first, which was not clicked through (it accepts that provider's terms).
- A student joining a running class, recording playback in the frame (no recordings on dev),
  Safari and browsers that block third-party cookies, phones, RTL, moodle-plugin-ci, Behat.

## 2026-11-13 — First full build on the laptop (dev)

Built in one pass at the owner's request, covering the laptop parts of M1, M3, M4, M5 and M7.
M2 (Oracle staging), M6 (pilot) and M8 (production readiness) need real servers and people and
are not started.

### Added

- **Stack (M1):** Debian `php:8.4-fpm-bookworm` image with Moodle `v5.3.1`, Nginx with the
  `/public` docroot and Router, PostgreSQL 17, Redis (sessions and application cache), ClamAV,
  cron container, Mailpit; Compose overlays for dev and server (Caddy TLS); resumable source
  download; `install.sh`, `configure.sh`, `upgrade.sh`, `backup.sh`, `restore.sh`, `smoke-test.sh`.
- **Settings as code (M3):** `config/settings/010`–`130` plus `015-cache.php`; roles exported to
  `config/roles/`.
- **paygw_hikmahtransfer (M4):** transfer instructions and reference, receipt upload with type,
  size and antivirus checks, state machine with history and events, reviewer queue, idempotent
  approval through the Payment API, private receipts with download logging, notifications,
  privacy provider, retention and digest tasks, PHPUnit tests, Behat feature.
- **local_hikmahattendance (M5):** versioned payload parser with fixtures, interval arithmetic,
  preview decisions, exceptions queue, overrides with reason, apply through mod_attendance that
  never overwrites a manual mark, per-course autowrite (off), audit table and events, CSV report,
  privacy provider, PHPUnit tests.
- **theme_hikmah (M3 pilot step and M7):** Hikmah colours, mark, bundled Latin/Arabic/Urdu fonts,
  home page, catalog with search and filters, course detail with the right enrol action, FAQ,
  public certificate verification, login layout, dashboard summary, staging banner, motion that
  respects reduced-motion.
- Runbooks (staging, go-live, backup-restore, upgrade), CI and multi-arch build workflows.
- Dev-only demo data (`scripts/dev/seed.sh`) and a per-role page checker
  (`scripts/dev/check-pages.sh`).

### Verified on the laptop

- `configure.sh` run twice: second run reports 0 changes in every file.
- PHPUnit: payments 10 tests, attendance arithmetic and parser 18, attendance engine 11; all pass.
- `check-pages.sh`: every page for anonymous, learner, instructor, finance reviewer and manager
  loads without errors; staff pages refuse learners; no course access before payment approval;
  a receipt opens for the reviewer (200) and not for another learner (404) or a visitor (303).
- In the browser: sign-in, dashboard, pay page, and one payment approved from the review queue
  (learner enrolled once, one payment row). Attendance applied twice through the page: 4 marks
  the first time, none the second.
- `smoke-test.sh` passes, including cron within five minutes.
- Restore drill: `backup.sh --maintenance` then `restore.sh` over the dev site; smoke test and
  page checks pass afterwards and row counts match.

### Not verified

- moodle-plugin-ci (phpcs, phpdoc, mustache lint, grunt) has not been run; only PHP lint and
  PHPUnit were. Expect style findings on the first CI run.
- The Behat feature for payments is written but has not been run. No Behat features exist yet
  for attendance or the catalog.
- No real BigBlueButton class: attendance was exercised with fixture and simulated callback data.
  The BBB free tier still needs an administrator to accept its data processing agreement.
- Google sign-in (no OAuth credentials), real email delivery (Mailpit only; demo addresses are
  invalid on purpose), the Moodle App, RTL and accessibility walkthroughs, phone-width layout,
  load test, security scan.
- ClamAV flagged the EICAR test file when called directly; the refusal message through the
  receipt form itself was not exercised.
- The certificate PDF layout was created by script but not opened and checked by eye; Urdu and
  Arabic names on certificates are untested.
- Staging and go-live runbooks have never been executed.

### Decisions and deviations to review

- **Third-party plugins on 5.3:** `tool_certificate` and `mod_coursecertificate` declare support
  up to 5.2 and `enrol_apply` is from 2023. All three install and their pages load on 5.3.1 in
  dev; none has an upstream 5.3 release yet (PRD 14.2 requires one before production).
- **"Adhoc task on callback event" (guide section 7):** Moodle's BBB module fires no event when
  the analytics callback arrives, so processing relies on the five-minute scheduled task only.
- **User mapping:** the callback's `ext_user_id` is already the Moodle user id, so mapping uses
  it directly and treats BBB time without a Moodle join log as conflicting (Pending review).
- **Unique open request:** XMLDB has no partial indexes, so an `openkey` column with a unique
  index enforces one open request per item and learner.
- **Public home and catalog:** `forcelogin` is off so visitors can browse; course content always
  needs a login and guest access is off.
- **Policies:** the privacy notice and terms created by `130-privacy.php` are marked drafts and
  must be replaced with approved wording.
- **Required profile fields apply to the administrator too:** the first administrator login asks
  for gender, date of birth and phone once.
- **Instructor limits:** `050-roles.php` prevents teachers from changing course settings,
  enrolment, roles and completion overrides. Confirm this matches how Hikmah wants to work.
- **Home page quote:** Qur'an 2:269 with an English rendering, in `lang/en/theme_hikmah.php`
  (`quote_*`); remove or change it there.
- ENR-06 (discounts, refunds), CRS-06 waitlist and CERT-05 bilingual templates are P1 and not built.
