#!/usr/bin/env bash
# Switch the site to newly built images (docs/runbooks/zero-downtime-deploy.md, step 1). It takes its own database
# backup at the right moment (scripts/backup.sh --deploy). Asks the NEW code whether the database needs an upgrade:
#   none      first render the key pages in a new PHP container nobody visits yet (scripts/render-check.sh); a
#             failure stops here with nothing changed. Then no maintenance: start the new PHP container beside the
#             old one, stop the old one gracefully, refresh nginx/cron/adhoc, apply settings, smoke test; if anything
#             fails, go back to the previous release's images
#   pending   first rehearse the upgrade on a copy of the site (database copy, empty moodledata, its own Redis database,
#             no email): upgrade.php, settings, render check, and no drop in key record counts; a failure stops here
#             with nothing changed, and the time it took says how long the window will be. Then the maintenance
#             window: page on (from the old code), stop cron/adhoc, backup, new containers, upgrade.php, settings,
#             maintenance off, smoke test; on failure maintenance stays on (see the message)
#   downgrade the new code is older than the database: refuse, nothing changed
#   scripts/upgrade.sh            version-aware (above)
#   scripts/upgrade.sh --classic  the old way: recreate everything, maintenance, upgrade.php, settings, smoke test
set -Eeuo pipefail
# Git Bash on the laptop would rewrite /var/... paths given to docker (no effect on Linux).
export MSYS_NO_PATHCONV=1
. "$(dirname "${BASH_SOURCE[0]}")/lib.sh"

MOODLE_IMG="$(env_value MOODLE_IMAGE | sed "s/[[:space:]]*#.*//; s/[[:space:]]*$//" || true)"; MOODLE_IMG="${MOODLE_IMG:-hikmah-moodle:local}"
NGINX_IMG="$(env_value NGINX_IMAGE | sed "s/[[:space:]]*#.*//; s/[[:space:]]*$//" || true)"; NGINX_IMG="${NGINX_IMG:-hikmah-nginx:local}"
DOWNPAGE="$ROOT_DIR/docker/caddy/errors/down.html"
# Background workers: cron everywhere, adhoc on staging/prod only (compose.server.yml).
WORKERS="$(dc config --services | grep -xE 'cron|adhoc' | paste -sd ' ')"

# Requests cut off by a restart leave their session locks behind; clear them so nobody's session hangs
# ("Cannot obtain session lock").
clear_session_locks() {
    dc exec -T redis sh -c '[ -z "$REDIS_PASSWORD" ] || export REDISCLI_AUTH="$REDIS_PASSWORD"
        redis-cli --scan --pattern "hikmah_*_sess_*.lock" | xargs -r redis-cli del' >/dev/null
}

# The Caddyfile is mounted, not built in: reload it so changes take effect (no downtime; an invalid file is refused
# and the running configuration stays).
reload_caddy() {
    if dc ps --services --status running | grep -qx caddy; then
        say "Reloading Caddy"
        dc exec -T caddy caddy reload --config /etc/caddy/Caddyfile --adapter caddyfile
    fi
}

classic() {
    say "Recreating containers with the current images (classic)"
    dc up -d
    wait_healthy moodle
    clear_session_locks
    reload_caddy
    say "Maintenance mode on"
    moodle_cli maintenance.php --enable
    trap 'moodle_cli maintenance.php --disable || true' EXIT
    say "Upgrading database"
    moodle_cli upgrade.php --non-interactive
    say "Applying settings"
    "$SCRIPTS_DIR/configure.sh"
    # PHP-FPM caches compiled files without re-checking them (production opcache), and it read Moodle's class
    # list before the upgrade rewrote it: new classes would stay "not found". A graceful reload drops no requests.
    say "Reloading PHP-FPM"
    dc kill -s SIGUSR2 moodle >/dev/null
    say "Maintenance mode off"
    moodle_cli maintenance.php --disable
    trap - EXIT
    "$SCRIPTS_DIR/smoke-test.sh"
}

# What the new image's code says about the live database: none | pending | downgrade | error. Runs in a throwaway
# container of the cron service (no fixed addresses), so the live containers are not touched. Optional argument: another
# image to ask instead (a value in the shell wins over the env file).
version_state() {
    local out rc
    set +e
    out="$(MOODLE_IMAGE="${1:-$MOODLE_IMG}" dc run --rm --no-deps -T -u www-data -w /var/www/moodle --entrypoint php cron -r '
        define("CLI_SCRIPT", true);
        require "/var/www/moodle/config.php";
        require_once($CFG->libdir . "/adminlib.php");
        $version = null;
        require($CFG->dirroot . "/version.php");
        if ($version < $CFG->version) { echo "core $CFG->version -> $version\n"; exit(3); }
        foreach (core_plugin_manager::instance()->get_plugins() as $plugins) {
            foreach ($plugins as $p) {
                if ($p->get_status() === core_plugin_manager::PLUGIN_STATUS_DOWNGRADE) { echo "$p->component\n"; exit(3); }
            }
        }
        exit(moodle_needs_upgrading() ? 2 : 0);' 2>/dev/null)"
    rc=$?
    set -e
    case "$rc" in
        0) echo none ;;
        2) echo pending ;;
        3) echo "downgrade: $(echo "$out" | paste -sd ' ')" ;;
        *) echo "error (exit $rc): $(echo "$out" | tail -3 | paste -sd ' ')" ;;
    esac
}

# A PHP-FPM container from the new image that visitors never reach: "compose run" does not give it the service name
# nginx sends requests to. Extra arguments go to "compose run" (environment, volumes). Sets CANDIDATE.
CANDIDATE=""
start_candidate() {
    local tries=0
    CANDIDATE="hikmah-candidate-$$"
    dc run -d --no-deps --name "$CANDIDATE" "$@" moodle fpm >/dev/null || return 1
    until docker exec "$CANDIDATE" sh -c 'SCRIPT_NAME=/fpm-ping SCRIPT_FILENAME=/fpm-ping REQUEST_METHOD=GET \
            cgi-fcgi -bind -connect 127.0.0.1:9000 | grep -q pong' 2>/dev/null; do
        tries=$((tries + 1))
        [ "$tries" -le 60 ] || { echo "The test container did not start:" >&2; docker logs --tail 20 "$CANDIDATE" >&2; return 1; }
        sleep 2
    done
}

REHEARSAL_DB=""
REHEARSAL_VOL=""
REHEARSAL_REDIS=0
cleanup_rehearsal() {
    [ -z "$CANDIDATE" ] || docker rm -f "$CANDIDATE" >/dev/null 2>&1 || true
    CANDIDATE=""
    if [ -n "$REHEARSAL_DB" ]; then
        dc exec -T postgres sh -c "dropdb -U \"\$POSTGRES_USER\" --if-exists $REHEARSAL_DB" >/dev/null 2>&1 || true
        REHEARSAL_DB=""
    fi
    if [ "$REHEARSAL_REDIS" = 1 ]; then
        # The copy's sessions (Redis database 1) and application cache keys (prefix ..._rehearsal_muc_).
        redis_cli -n 1 FLUSHDB >/dev/null 2>&1 || true
        dc exec -T redis sh -c '[ -z "$REDIS_PASSWORD" ] || export REDISCLI_AUTH="$REDIS_PASSWORD"
            redis-cli --scan --pattern "*_rehearsal_muc_*" | xargs -r redis-cli del' >/dev/null 2>&1 || true
        REHEARSAL_REDIS=0
    fi
    if [ -n "$REHEARSAL_VOL" ]; then
        docker volume rm "$REHEARSAL_VOL-data" "$REHEARSAL_VOL-cache" >/dev/null 2>&1 || true
        REHEARSAL_VOL=""
    fi
}
trap cleanup_rehearsal EXIT

# Render the key pages with the new code against the live database before any visitor gets it.
pretest() {
    say "Testing the new code before visitors see it"
    local rc=0
    # Its own local cache (compiled templates, theme files), so nothing it renders reaches the live one.
    REHEARSAL_VOL="hikmah-pretest-$$"
    docker volume create "$REHEARSAL_VOL-cache" >/dev/null \
        && start_candidate -v "$REHEARSAL_VOL-cache:/var/localcache" \
        && "$SCRIPTS_DIR/render-check.sh" "$CANDIDATE" || rc=1
    cleanup_rehearsal
    return "$rc"
}

# Key record counts of a database, "name=count" per line. Optional plugins' tables are counted only if they exist.
record_counts() {
    local db="$1" sql opt
    opt="$(dc exec -T postgres sh -c "psql -U \"\$POSTGRES_USER\" -d $db -tA" <<'SQL'
SELECT tablename FROM pg_tables WHERE schemaname = 'public' AND tablename IN ('mdl_tool_certificate_issues',
    'mdl_tool_certificate_templates', 'mdl_attendance_sessions', 'mdl_attendance_log', 'mdl_paygw_hikmahtransfer_req',
    'mdl_quiz_attempts', 'mdl_bigbluebuttonbn') ORDER BY 1;
SQL
)" || return 1
    sql="SELECT 'users', count(*) FROM mdl_user WHERE deleted = 0
        UNION ALL SELECT 'courses', count(*) FROM mdl_course
        UNION ALL SELECT 'activities', count(*) FROM mdl_course_modules
        UNION ALL SELECT 'enrolments', count(*) FROM mdl_user_enrolments
        UNION ALL SELECT 'grades', count(*) FROM mdl_grade_grades
        UNION ALL SELECT 'files', count(*) FROM mdl_files"
    for t in $opt; do sql="$sql UNION ALL SELECT '${t#mdl_}', count(*) FROM $t"; done
    printf '%s;\n' "$sql" | dc exec -T postgres sh -c "psql -v ON_ERROR_STOP=1 -U \"\$POSTGRES_USER\" -d $db -tA -F=" 
}

# Run the upgrade on a copy of the site first: same images, a copy of the database, empty moodledata, Redis database 1,
# no email. Nothing it does reaches the live site.
rehearse_upgrade() {
    local dbname before after t0 secs fewer=""
    say "Rehearsing the upgrade on a copy of the site"
    dbname="$(env_value DB_NAME | sed 's/[[:space:]]*#.*//; s/[[:space:]]*$//' || true)"
    REHEARSAL_DB="${dbname:-moodle}_rehearsal"
    REHEARSAL_VOL="hikmah-rehearsal-$$"
    dc exec -T postgres sh -c "dropdb -U \"\$POSTGRES_USER\" --if-exists $REHEARSAL_DB \
        && createdb -U \"\$POSTGRES_USER\" -O \"\$POSTGRES_USER\" $REHEARSAL_DB" || return 1
    dc exec -T postgres sh -c 'pg_dump -U "$POSTGRES_USER" -d "$POSTGRES_DB" -Fc' \
        | dc exec -T postgres sh -c "pg_restore -U \"\$POSTGRES_USER\" -d $REHEARSAL_DB --no-owner --role=\"\$POSTGRES_USER\"" \
        || { echo "Copying the database failed." >&2; return 1; }
    before="$(record_counts "$REHEARSAL_DB")" || return 1
    docker volume create "$REHEARSAL_VOL-data" >/dev/null && docker volume create "$REHEARSAL_VOL-cache" >/dev/null || return 1
    REHEARSAL_REDIS=1
    start_candidate -e DB_NAME="$REHEARSAL_DB" -e REDIS_DB=1 -e HIKMAH_NOEMAIL=1 -e HIKMAH_REHEARSAL=1 \
        -v "$REHEARSAL_VOL-data:/var/moodledata" -v "$REHEARSAL_VOL-cache:/var/localcache" || return 1
    t0=$SECONDS
    docker exec -u www-data -w /var/www/moodle "$CANDIDATE" php admin/cli/upgrade.php --non-interactive \
        || { echo "upgrade.php failed on the copy." >&2; return 1; }
    HIKMAH_CONFIGURE_CONTAINER="$CANDIDATE" "$SCRIPTS_DIR/configure.sh" \
        || { echo "Settings failed on the copy." >&2; return 1; }
    docker kill -s SIGUSR2 "$CANDIDATE" >/dev/null && sleep 2
    secs=$((SECONDS - t0))
    "$SCRIPTS_DIR/render-check.sh" "$CANDIDATE" || return 1
    after="$(record_counts "$REHEARSAL_DB")" || return 1
    while IFS== read -r name count; do
        [ -n "$name" ] || continue
        now="$(printf '%s\n' "$after" | sed -n "s/^$name=//p")"
        if [ -z "$now" ] || [ "$now" -lt "$count" ]; then fewer="$fewer $name: $count -> ${now:-gone};"; fi
    done <<< "$before"
    echo "Record counts before -> after: $(printf '%s\n' "$after" | paste -sd ' ')"
    if [ -n "$fewer" ]; then
        echo "The upgrade REMOVED records on the copy:$fewer" >&2
        return 1
    fi
    echo "Rehearsal passed: upgrade and settings took $secs s on the copy (the maintenance window will be about that long)."
    cleanup_rehearsal
}

container_health() { docker inspect -f '{{if .State.Health}}{{.State.Health.Status}}{{else}}{{.State.Status}}{{end}}' "$1" 2>/dev/null; }

# Start a PHP-FPM container from the current image beside the running one, wait until it answers, then stop the old
# one with SIGQUIT (it finishes the requests it has; nginx sends new ones to the new container, since it looks the
# name "moodle" up every 10 s and moves on to the other address when one refuses).
swap_moodle() {
    local old new tries=0
    old="$(dc ps -q moodle)"
    say "Starting the new PHP container beside the old one"
    # (Called from "if" conditions, where set -e is off: every step checks its own result.)
    dc up -d --no-deps --no-recreate --scale moodle="$(( $(echo "$old" | grep -c .) + 1 ))" moodle || return 1
    new="$(dc ps -q moodle | grep -vxF -f <(echo "$old") || true)"
    [ -n "$new" ] || { echo "No new PHP container was started." >&2; return 1; }
    until [ "$(container_health "$new")" = healthy ]; do
        tries=$((tries + 1))
        if [ "$tries" -gt 60 ]; then
            echo "The new PHP container did not become healthy; removing it, the old one keeps serving." >&2
            docker logs --tail 30 "$new" >&2 || true
            docker rm -f "$new" >/dev/null
            return 1
        fi
        sleep 2
    done
    # Let nginx's 10 s DNS cache pick up the new address before the old one goes away.
    sleep 12
    say "Stopping the old PHP container gracefully"
    for c in $old; do
        docker stop -t 30 "$c" >/dev/null && docker rm "$c" >/dev/null || return 1
    done
}

# nginx, cron and adhoc: recreated only if their image or settings changed. nginx keeps its fixed addresses, so it
# restarts in place; Caddy retries for up to 30 s meanwhile (lb_try_duration).
refresh_others() {
    # shellcheck disable=SC2086
    dc up -d --no-deps nginx && wait_healthy nginx && dc up -d --no-deps $WORKERS
}

# Back to the images of the release that was live (DEPLOYED_COMMIT; kept by scripts/tag-release.sh), the same
# gentle way.
rollback() {
    local prev
    prev="$(cat "$ROOT_DIR/DEPLOYED_COMMIT" 2>/dev/null || true)"
    if [ -z "$prev" ] || ! docker image inspect "${MOODLE_IMG%:*}:$prev" "${NGINX_IMG%:*}:$prev" >/dev/null 2>&1; then
        echo "ROLLBACK NOT POSSIBLE: no kept images of the previous release. The new code stays live; fix forward." >&2
        return 1
    fi
    # Never put code on a database it does not match (an upgrade earlier in a failed deploy, say).
    local fits
    fits="$(version_state "${MOODLE_IMG%:*}:$prev")"
    if [ "$fits" != none ]; then
        echo "ROLLBACK REFUSED: release $prev does not match the database ($fits). The new code stays live; fix forward." >&2
        return 1
    fi
    say "ROLLING BACK to the images of release $prev"
    docker tag "${MOODLE_IMG%:*}:$prev" "$MOODLE_IMG"
    docker tag "${NGINX_IMG%:*}:$prev" "$NGINX_IMG"
    swap_moodle && refresh_others || { echo "ROLLBACK FAILED: check scripts/dc.sh ps at once." >&2; return 1; }
    clear_session_locks || true
    "$SCRIPTS_DIR/smoke-test.sh" || true
    echo "Rolled back to $prev (settings applied by the new release stay). The deploy counts as failed." >&2
}

no_upgrade() {
    say "No database upgrade needed: switching without maintenance mode"
    # The new Caddyfile first (retries, "being updated" page), so it already covers the container switch; an
    # invalid one stops the deploy here, with nothing changed.
    reload_caddy
    "$SCRIPTS_DIR/backup.sh" --deploy
    if ! { swap_moodle && refresh_others; }; then
        echo "Switching containers failed." >&2
        rollback || true
        return 1
    fi
    # No clearing of session locks here: the old container stopped gracefully, and the new one holds live locks.
    say "Applying settings"
    # configure.sh purges caches and rewrites Moodle's class list; PHP-FPM keeps compiled files without re-checking
    # (production opcache), so reload it gracefully afterwards or new classes stay "not found".
    if ! { "$SCRIPTS_DIR/configure.sh" && dc kill -s SIGUSR2 moodle >/dev/null; } || ! "$SCRIPTS_DIR/smoke-test.sh"; then
        rollback || true
        return 1
    fi
}

maintenance_page() {
    moodle_cli maintenance.php --enable
    # Moodle serves this file as-is, with status 503, to every visitor while maintenance is on.
    dc exec -T -u www-data moodle sh -c 'cat > /var/moodledata/climaintenance.html' < "$DOWNPAGE"
}

with_upgrade() {
    say "Database upgrade needed: maintenance window"
    # The new Caddyfile first, so it covers nginx being recreated (on 2026-12-08 the old one gave 28 s of 502s);
    # an invalid one stops the deploy here, before the window opens.
    reload_caddy
    # Turned on by the OLD code before the new code starts, so nobody meets "upgrade pending" pages.
    maintenance_page
    trap 'echo "
DEPLOY STOPPED IN THE MAINTENANCE WINDOW: the site still shows the maintenance page. Read the error above, then:
  fix forward: correct it and deploy again (the window stays open meanwhile), or
  go back:     put the previous images back first, so old code meets old data at once (no rebuild):
                 P=\$(cat DEPLOYED_COMMIT); docker tag hikmah-moodle:\$P hikmah-moodle:local; docker tag hikmah-nginx:\$P hikmah-nginx:local
               then HIKMAH_ENV=$HIKMAH_ENV scripts/restore.sh <the deploy backup above> (it restarts the containers)
  open anyway: HIKMAH_ENV=$HIKMAH_ENV scripts/dc.sh exec -T -u www-data moodle php admin/cli/maintenance.php --disable" >&2' ERR
    say "Stopping the background workers ($WORKERS)"
    # shellcheck disable=SC2086
    dc stop $WORKERS >/dev/null
    # Taken after maintenance is on and the workers stopped, so restoring it loses nothing.
    "$SCRIPTS_DIR/backup.sh" --deploy
    say "Starting the new containers"
    dc up -d --no-deps moodle nginx
    wait_healthy moodle
    wait_healthy nginx
    clear_session_locks
    say "Upgrading database"
    moodle_cli upgrade.php --non-interactive
    say "Applying settings"
    "$SCRIPTS_DIR/configure.sh"
    # PHP-FPM read Moodle's class list before the upgrade rewrote it: a graceful reload drops no requests.
    dc kill -s SIGUSR2 moodle >/dev/null
    say "Maintenance mode off"
    moodle_cli maintenance.php --disable
    trap - ERR
    # shellcheck disable=SC2086
    dc up -d --no-deps $WORKERS
    "$SCRIPTS_DIR/smoke-test.sh" || {
        echo "Smoke test failed after the upgrade. The database is upgraded, so going back means restoring the deploy backup above." >&2
        return 1
    }
}

if [ "${1:-}" = --classic ]; then
    classic
    exit
fi

# A refused deploy must not leave its images under the tags compose starts from: a later restart would bring them up.
# Put the tags back on the live release's images (nothing running changes).
refuse() {
    local prev
    echo "$1" >&2
    prev="$(cat "$ROOT_DIR/DEPLOYED_COMMIT" 2>/dev/null || true)"
    if [ -n "$prev" ] && docker image inspect "${MOODLE_IMG%:*}:$prev" "${NGINX_IMG%:*}:$prev" >/dev/null 2>&1; then
        docker tag "${MOODLE_IMG%:*}:$prev" "$MOODLE_IMG" && docker tag "${NGINX_IMG%:*}:$prev" "$NGINX_IMG"             && echo "Image tags point at the live release $prev again." >&2
    else
        echo "WARNING: no kept images of the live release; $MOODLE_IMG is the refused build. Do not restart containers before the next deploy." >&2
    fi
    exit 1
}

say "Asking the new code whether the database needs an upgrade"
state="$(version_state)"
echo "Database state: $state"
# Maintenance still on means an earlier deploy stopped inside its window (the database may already be upgraded):
# finish through the upgrade path, which turns it off at the end. The no-maintenance path would leave it on.
if [ "$state" = none ] && moodle_exec test -f /var/moodledata/climaintenance.html; then
    echo "Maintenance mode is still on from an earlier deploy: finishing through the maintenance path."
    state=pending forced=1
fi
case "$state" in
    none)
        pretest || refuse "Not deploying: the new code failed its render check before any visitor saw it. Nothing was changed."
        no_upgrade ;;
    pending)
        if [ "${forced:-0}" = 0 ]; then
            rehearse_upgrade || refuse "Not deploying: the upgrade rehearsal on a copy of the site failed. The live site was not changed."
        fi
        with_upgrade ;;
    downgrade*) refuse "Refusing: the new code is older than the database ($state). Nothing was changed." ;;
    *) refuse "Refusing: could not read the database state ($state). Nothing was changed." ;;
esac
