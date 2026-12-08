#!/usr/bin/env bash
# Checks on the server before a deploy changes anything (docs/runbooks/zero-downtime-deploy.md, step 0).
# deploy-live.sh runs it from the unpacked new release (~/incoming), whose .env.<env> links to the live one.
#   HIKMAH_ENV=prod scripts/predeploy-check.sh            refuse on any problem
#   HIKMAH_FORCE=1 HIKMAH_ENV=prod scripts/predeploy-check.sh   a live class only warns
# Exit 0 = safe to deploy; 1 = refused (the reasons are printed).
set -uo pipefail
. "$(dirname "${BASH_SOURCE[0]}")/lib.sh"

fail=0
ok()   { printf '  ok    %s\n' "$*"; }
bad()  { printf '  FAIL  %s\n' "$*"; fail=1; }
warn() { printf '  warn  %s\n' "$*"; }

echo "Pre-deploy checks ($HIKMAH_ENV)"

# 1. The new compose files and the live env file fit together: a variable marked required (:?) that the env file
#    lacks, or a broken YAML file, stops here instead of after the old containers are gone.
if out="$(dc config -q 2>&1)"; then
    ok "compose files and .env.$HIKMAH_ENV"
else
    bad "compose config: $out"
fi

# Keys .env.example lists that the live env file lacks. Most have defaults, so this warns; dev-only keys are skipped.
missing="$(grep -oE '^[A-Z][A-Z0-9_]*=' "$ROOT_DIR/.env.example" | tr -d = | grep -vxE 'HTTP_PORT|MAILPIT_PORT' \
    | while read -r key; do grep -qE "^$key=" "$ROOT_DIR/.env.$HIKMAH_ENV" || printf '%s ' "$key"; done)"
[ -z "$missing" ] && ok "every key in .env.example is set" || warn "not in .env.$HIKMAH_ENV (defaults apply): $missing"

# 2. Disk: an image build needs room; the build cache alone has reached 35 GB.
free_gb="$(df -BG --output=avail / | tail -1 | tr -dc 0-9)"
if [ "${free_gb:-0}" -ge 10 ]; then
    ok "disk: ${free_gb} GB free"
else
    bad "disk: only ${free_gb} GB free (need 10). Try: docker builder prune -f --keep-storage 8gb"
fi

# 3. Live classes: the deploy turns maintenance mode on, which breaks the class pages and can lose the attendance
#    report BBB sends just after a class. Busy = a scheduled room open now, within the next hour, or closed in the
#    last 15 minutes.
classes="$(dc exec -T postgres sh -c 'psql -v ON_ERROR_STOP=1 -U "$POSTGRES_USER" -d "$POSTGRES_DB" -tA' 2>&1 <<'SQL'
SELECT c.shortname || ': ' || b.name || ' ('
       || to_char(to_timestamp(b.openingtime) AT TIME ZONE 'Asia/Karachi', 'DD Mon HH24:MI') || ' PKT)'
  FROM mdl_bigbluebuttonbn b
  JOIN mdl_course c ON c.id = b.course
 WHERE b.openingtime > 0 AND b.closingtime > 0
   AND b.openingtime < extract(epoch FROM now()) + 3600
   AND b.closingtime > extract(epoch FROM now()) - 900;
SQL
)"
status=$?
if [ "$status" -ne 0 ]; then
    bad "live-class check could not read the database: $classes"
elif [ -z "$classes" ]; then
    ok "no live class now or in the next hour"
elif [ "${HIKMAH_FORCE:-0}" = 1 ]; then
    warn "live class running or due (deploying anyway, --force): $(echo "$classes" | paste -sd ';')"
else
    bad "live class running or due within an hour: $(echo "$classes" | paste -sd ';'). Deploy later, or use --force."
fi

if [ "$fail" = 0 ]; then
    echo "Pre-deploy checks passed."
else
    echo "Pre-deploy checks FAILED: nothing was changed."
fi
exit "$fail"
