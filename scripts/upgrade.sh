#!/usr/bin/env bash
# Switch the site to newly built images (docs/runbooks/zero-downtime-deploy.md, step 1). It takes its own database
# backup at the right moment (scripts/backup.sh --deploy). Asks the NEW code whether the database needs an upgrade:
#   none      no maintenance: start the new PHP container beside the old one, stop the old one gracefully, refresh
#             nginx/cron/adhoc, apply settings, smoke test; if anything fails, go back to the previous release's images
#   pending   maintenance window: maintenance page on (from the old code), stop cron/adhoc, backup, new containers,
#             upgrade.php, settings, maintenance off, smoke test; on failure maintenance stays on (see the message)
#   downgrade the new code is older than the database: refuse, nothing changed
#   scripts/upgrade.sh            version-aware (above)
#   scripts/upgrade.sh --classic  the old way: recreate everything, maintenance, upgrade.php, settings, smoke test
set -Eeuo pipefail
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
    "$SCRIPTS_DIR/backup.sh" --deploy
    if ! { swap_moodle && refresh_others; }; then
        echo "Switching containers failed." >&2
        rollback || true
        return 1
    fi
    # No clearing of session locks here: the old container stopped gracefully, and the new one holds live locks.
    reload_caddy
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
    reload_caddy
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

say "Asking the new code whether the database needs an upgrade"
state="$(version_state)"
echo "Database state: $state"
# Maintenance still on means an earlier deploy stopped inside its window (the database may already be upgraded):
# finish through the upgrade path, which turns it off at the end. The no-maintenance path would leave it on.
if [ "$state" = none ] && moodle_exec test -f /var/moodledata/climaintenance.html; then
    echo "Maintenance mode is still on from an earlier deploy: finishing through the maintenance path."
    state=pending
fi
case "$state" in
    none) no_upgrade ;;
    pending) with_upgrade ;;
    downgrade*) echo "Refusing: the new code is older than the database ($state). Nothing was changed." >&2; exit 1 ;;
    *) echo "Refusing: could not read the database state ($state). Nothing was changed." >&2; exit 1 ;;
esac
