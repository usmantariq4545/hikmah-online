# Runbook: zero-downtime deploys (plan)

Status: steps 0, 1 and 2 built (2026-12-08; see `docs/runbooks/contabo.md` section 9).
Each rollout step lands as its own pull request and goes live only in a batch the owner calls.

## Context
On 2026-12-05 two deploys took the site down:
- A compose network change made nginx take Caddy's IP.
- A theme TypeError returned 500. Rollback was impossible because the same deploy installed a plugin.

Today's flow is: backup (full pg_dump + moodledata tar) → build `:local` images over the old ones → `upgrade.sh` (`dc up -d` recreates all → maintenance → upgrade.php → configure → smoke test, which runs only after users are already on the new code).

Existing bugs this plan fixes:
- New code goes live before maintenance is on.
- Maintenance runs on every deploy.
- Images are overwritten, so there is no instant rollback.
- moodle is killed with SIGTERM, which gives 502s.
- Deploy backups push the nightly sets out of retention.
- There is no deploy lock.
- There is no CI gate.

## Core rule
`upgrade.php --is-pending` runs in a throwaway container from the new image against the live DB:
- **0 (nothing pending), a no-bump deploy:** no maintenance. Test the new code, then switch. A test failure means nothing went live.
- **2 (upgrade pending), a bump deploy:** rehearse on a DB copy, then a short maintenance window.
- **Anything else, including a downgrade:** abort before anything is touched.

## What gets built (kept items)

### Safety rails (laptop and server)
1. **CI gate:**
   - `secrets.yml` must be green on the deploy commit.
   - `ci.yml` must be green on the last commit that touched `plugins/` or `versions.lock`; it is path-filtered, so most commits have no run of their own.
   - `--skip-ci "<reason>"` overrides the gate and records the reason in the release tag.
2. **Deploy lock:** `flock` on the server. A second deploy refuses to start.
3. **SSH check first:**
   - Find out why port 22 timed out on 2026-12-07.
   - Test the Contabo VNC console as a fallback.
   - A deploy refuses to start if a test SSH command fails.
4. **Pre-checks before building:**
   - `.env.prod` has every key that `.env.example` lists.
   - `docker compose config -q` passes.
   - `/` has at least 10 GB free.
   - No BBB class is running now or starting within 60 min (override: `--force`).
5. **Infra changes are separate:** a diff in `compose/` or `docker/caddy/` needs `--infra`. The deploy then prints `dc up --dry-run`, runs `caddy validate`, and runs in a planned window. App deploys never recreate caddy, postgres, redis or clamav.
6. **`--classic` and `--dry-run`:**
   - `--classic` keeps today's flow as a fallback until three clean deploys with the new flow.
   - `--dry-run` prints the path it would take (bump or no-bump, infra or not) and changes nothing.

### Deploy flow
7. **Per-commit images:**
   - Images are tagged `hikmah-moodle:<commit>` and `hikmah-nginx:<commit>`.
   - The last 3 are kept; older ones are pruned after a successful deploy.
   - Builds run under `nice`/`ionice`.
8. **DB-only deploy dump:**
   - An online `pg_dump -Fc` (for bump deploys, taken after maintenance is on), checked with `pg_restore --list`.
   - Dumps go to `backups/prod/deploy/` and the last 10 are kept, separate from the nightly sets.
   - `restore.sh` accepts a DB-only set.
9. **Pre-switch test:**
   - `smoke-test.sh` gets a target parameter and a parameter for the service it checks cron in.
   - It tests the new containers directly, before the switch (Host and X-Forwarded-Proto headers): home, login, catalog, a course page, the Router, the CSS.
   - Any 5xx or Moodle error markup fails the test.
   - Logged-in pages are rendered through a PHP CLI script as a test user, not with a password login.
10. **No-bump switch:**
    - `dc up -d --no-deps moodle nginx cron adhoc`.
    - moodle gets `stop_signal: SIGQUIT` and `stop_grace_period: 30s`.
    - Caddy gets `lb_try_duration 30s`.
    - Then `configure.sh` (stops at the first failing settings file) and a cache purge only if needed.
    - If the test fails after the switch, the script re-points to the previous image tag.
11. **Bump deploy:**
    - **Rehearsal on a DB copy:** scratch Postgres DB from the fresh dump, its own Redis DB index (new `REDIS_DB` env), empty moodledata, mail off, no cron. Run upgrade.php and configure.sh, then the render test.
    - **Counts on the copy:** users, enrolments, certificates and templates, attendance sessions and marks, payment requests, before and after. Any drop aborts. The rehearsal also times the upgrade.
    - **If it passes, the real window:**
      - Maintenance turns on from the old container, and the branded page is a 503 with `Retry-After`.
      - Stop cron and adhoc, then take the dump.
      - Switch to the new images, run upgrade.php and configure.
      - Smoke-test, start cron and adhoc again, turn maintenance off.
    - **On failure:** maintenance stays on, and the owner chooses fix-forward or restoring the dump (nothing is lost).
12. **Error page:** Caddy `handle_errors` turns 502/504 into a branded 503 with auto-refresh. Cloudflare passes 503 through but would replace a 502 with its own page.
13. **After deploy:** 10 minutes after the switch, count PHP fatal errors and nginx 5xx, then report or alert. No automatic rollback at this stage.

## Left out on purpose (cons outweigh pros now)
- **Blue/green slots:** they change the networks, the cause of the 12-05 outage, and need double RAM. Items 10 and 12 should make the gap about 1–3 s. Revisit only if the measured gap is still visible.
- **Smoke-user password login:** MFA would need an exemption and a stored password. The CLI render covers the same pages.
- **Pinning base images by digest:** app deploys never recreate those services (item 5), and pinning would delay security updates.
- **Off-host copy of each deploy dump:** the nightly backup already goes off-host, and a deploy dump is for a rollback minutes later on the same server. Encrypting the R2 remote stays a separate existing task.
- **Incremental nightly backup:** it runs at 02:15 UTC, so its speed doesn't affect users.
- **Pausing monitoring, cache-purge report, forced night-slot rule, mobile-app notice:** formalities. The rehearsal already prints the upgrade time.
- **Automatic rollback after the 30-minute watch:** rolling back while learners are on the site risks flapping between versions. A person decides.
- **Moving image builds to GitHub Actions:** the server has no GitHub access, and `nice` covers most of the load.

## Rollout order (one PR per step, tested on a prod-like dev stack first)
- **Test bed:** `scripts/dev/prodlike.sh` runs base + server compose on the laptop with `SITE_HOST=localhost` and Caddy `local_certs`.
- **Pass condition:** `scripts/dev/hammer.sh` hits 3 pages every 0.2 s during a deploy, and **0** of them fail.

0. **Step 0 (built 2026-12-08):** SSH check + VNC fallback documented; items 1–5 and 7, plus `--dry-run`.
   - SSH: the 2026-12-07 timeout was the laptop's network (github.com failed at the same time); SSH worked next day.
   - Deferred: `--classic` moves to step 1 (until then there is only one flow). `nice` on the build was dropped:
     the build runs inside the Docker daemon, so it would not lower anything.
   - Server numbers (2026-12-08): 4 vCPU, 7.8 GB RAM, 51 GB disk free, database dump 3.6 MB, moodledata 27 MB,
     Docker build cache 34.7 GB (now trimmed to 8 GB after each deploy). `upgrade.php --is-pending` exists.
   - Tests: a red commit is refused; two deploys at once → the second refuses; a missing env key is refused; `--dry-run` changes nothing.
1. **Step 1 (built 2026-12-08):** items 8, 10, 12, plus the version check, maintenance before new code, cron/adhoc
   stopped around the upgrade, automatic rollback to the previous images, and `--classic`.
   - The new PHP container starts beside the old one (`--scale moodle=2 --no-recreate`), the old one then stops
     with SIGQUIT. nginx gets `fastcgi_connect_timeout 1s` so a vanished address fails fast and the other is used.
   - Tested on the server in throwaway Compose projects at 10 requests/s: PHP swap 0 failed in two rounds (6–7
     of ~230 requests took 1 s longer); nginx restart behind Caddy 0 failed (one request 3 s); PHP down → the
     branded page as 503 + `Retry-After`; nginx unreachable → Caddy retries 30 s, then the same page.
   - Not yet run end to end: the first real deploy is a version bump (Moodle 5.3.2) and an infra change (compose,
     Caddyfile), so it takes the maintenance path with `--infra`; the no-maintenance path first runs after that.
     `configure.sh` already names each failing settings file and carries on, so it was left as it is.
   - **Rehearsed 2026-12-08** on a prod-like local stack (server compose files, Caddy on https://localhost, project
     `hikmahrehearsal`), installed at the live release fd136fb (Moodle 5.3.1) and deployed forward with
     `scripts/dev/hammer.sh` running (3 pages every 0.2 s):

     | Rehearsal | Result | Visitors saw |
     | --- | --- | --- |
     | Upgrade path (5.3.1 → 5.3.2) | Window ran; stopped at a settings file (staging needs reCAPTCHA keys, rehearsal env only) | 87 OK, 117 × 503 page, 0 failed |
     | Deploy again after that stop | Maintenance still on → finished through the upgrade path, maintenance off, smoke OK (54 s) | 76 OK, 84 × 503 page, 0 failed |
     | No upgrade | New PHP container beside the old one, old one stopped, smoke OK (64 s) | 166 OK, 0 × 503, 0 failed |
     | Forced smoke failure | Rolled back to the previous images by itself | 389 OK, 0 failed |
     | Rollback to 5.3.1 code on the 5.3.2 database | Refused ("core 2026100502 → 2026100501"), site stayed up | — |

     The two gaps it found are fixed: a deploy after a stopped window took the no-maintenance path and left the
     maintenance page up (then would have rolled back to older code), and rollback did not check that the previous
     images match the database.
   - Found while testing: PHP-FPM cut running requests on every graceful reload/stop (`process_control_timeout`
     was 0); now 25 s. After `configure.sh` the no-upgrade path reloads PHP-FPM, as the classic path did.
     Releases that add class files must bump `version.php` (enforced by `deploy-live.sh`); baking Moodle's class
     list into the image (`alternative_component_cache`) would lift that, but is not built.
   - Test: hammer = 0 during a no-bump deploy.
2. **Step 2 (built 2026-12-08):** items 9, 11, 13 (pre-switch test, rehearsal, bump window, post-deploy check).
   - **Pre-switch test** (`scripts/render-check.sh`): a PHP container from the new image, started with
     `compose run` so nginx never sends visitors to it, renders home, login, catalog, FAQ, About us, certificate
     check, theme CSS, a course page and the dashboard (expects the login redirect) over FastCGI with the headers
     nginx would send. A 5xx, a wrong status or Moodle error markup refuses the deploy. Logged-in pages are not
     rendered (no test user on the live site); the smoke test after the switch covers the rest.
   - **Rehearsal on a copy** (bump deploys): the live database is copied to `<DB_NAME>_rehearsal` in the same
     Postgres, and a candidate container runs `upgrade.php` and `configure.sh` against it with empty scratch
     moodledata, Redis database 1 for sessions (`REDIS_DB`), its own application-cache keys
     (`HIKMAH_REHEARSAL=1` → prefix `…_rehearsal_muc_`, set by `015-cache.php`) and no email (`HIKMAH_NOEMAIL`),
     then the render check. The pre-switch candidate gets a scratch local cache. Record
     counts (users, courses, activities, enrolments, grades, files, attendance, BBB, payment requests, quiz
     attempts, certificates and templates) must not drop. It prints how long the upgrade took, which is about
     the maintenance window. The copy, container and volumes are removed afterwards, pass or fail. Skipped when a
     stopped window is being finished (the live database may already be upgraded).
   - **A refused deploy** (render check, rehearsal, downgrade) puts the image tags back on the live release's
     images (`DEPLOYED_COMMIT`), so a later container restart cannot start the refused build.
   - **Watch** (`scripts/post-deploy-watch.sh`): runs on the server for 10 minutes after `DEPLOY-OK`, outside the
     deploy lock. It counts PHP fatal errors (moodle, cron, adhoc) and nginx 5xx answers since the switch, and
     runs the render check against the live PHP container every minute: an error thrown after Moodle has loaded
     (the 12-05 TypeError kind) comes back as Moodle's error page with a 404 and, with debugging off, is not
     logged at all, so only the page check sees it. `WATCH-ALERT` on any fatal error, any failed page check, or
     5 or more 5xx; it never rolls back. `deploy-live.sh` waits for it (at most 20 min) unless `--no-watch`, and
     exits 2 on an alert.
   - **Rehearsed 2026-12-08** on the `hikmahrehearsal` stack with `scripts/dev/hammer.sh` running:

     | Rehearsal | Result | Visitors saw |
     | --- | --- | --- |
     | No upgrade | Render check passed in the candidate, switch, smoke OK | 220 OK, 0 failed |
     | TypeError in `catalog.php` | Render check: catalog 500 → refused; live container unchanged, tags put back | — |
     | Version bump with an upgrade step that throws | Caught on the copy (`upgrade.php failed`); live theme version unchanged; copy, container, volumes removed | 0 failed (with the next row) |
     | Clean version bump | Rehearsal passed (27 s, counts unchanged), then the window, smoke OK | 612 OK, 94 × 503 page, 0 failed |
     | Watch, 1 min | `WATCH-OK 0 PHP fatal errors, 0 5xx answers` | — |
     | Another clean bump, Redis sampled every 2 s | Up to 19 keys under `…_rehearsal_muc_` and sessions in database 1 during the rehearsal; both 0 afterwards; live keys untouched | — |
     | Watch, 1 min, TypeError after `config.php` in the live container | Moodle answered 404 and logged nothing; the page check caught it → `WATCH-ALERT` | — |

     Downgrade refusal was tested in step 1; it now also puts the tags back.
   - **First live run, 2026-12-08** (7680c88, Moodle 5.3.2, `--infra`): rehearsal on the copy 126 s, counts
     unchanged; window, smoke test and `WATCH-OK` (all zeros). From the laptop: 1,317 OK, 185 × 503 page, 21 × 502
     in one 28 s burst. The 502s came from Caddy reloading its new config only after nginx was recreated; it now
     reloads first. The one-time build-cache trim (34.7 GB → 8 GB) took 22 minutes after the switch.


## Files
`scripts/deploy-live.sh`, `scripts/upgrade.sh`, `scripts/backup.sh`, `scripts/restore.sh`, `scripts/smoke-test.sh`, `scripts/lib.sh`, `scripts/configure.sh`, `compose/compose.base.yml`, `compose/compose.server.yml`, `docker/caddy/Caddyfile` (+ error page), `config/config.php` (REDIS_DB); new: `scripts/dev/prodlike.sh`, `scripts/dev/hammer.sh`, `docs/runbooks/zero-downtime-deploy.md`; update `docs/runbooks/contabo.md` §9–10 and `docs/CHANGELOG.md`.
