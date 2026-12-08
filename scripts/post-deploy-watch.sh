#!/usr/bin/env bash
# Watch the site for a while after a deploy: count PHP fatal errors (moodle, cron, adhoc logs) and 5xx answers
# (nginx access log) since the deploy, render the key pages in the live PHP container every minute
# (scripts/render-check.sh: Moodle turns most errors into an error page with a 404 and, with debugging off, logs
# nothing), print a line every minute, and end with WATCH-OK or WATCH-ALERT.
# It only reports: going back to the previous release is a person's decision (docs/runbooks/contabo.md section 9, going back).
#
#   scripts/post-deploy-watch.sh [minutes]      default 10
#
# Alert on any PHP fatal error, any failed render check, or HIKMAH_WATCH_MAX_5XX (default 5) or more 5xx answers.
set -uo pipefail
# Whatever happens, end with a WATCH- line: deploy-live.sh waits for one.
done_line=""
trap '[ -n "$done_line" ] || echo "WATCH-ALERT the watch itself stopped early (see above)."' EXIT

. "$(dirname "${BASH_SOURCE[0]}")/lib.sh"

MINUTES="${1:-10}"
MAX5XX="${HIKMAH_WATCH_MAX_5XX:-5}"
SINCE="$(date -u +%Y-%m-%dT%H:%M:%SZ)"
PHP_SERVICES="$(dc config --services | grep -xE 'moodle|cron|adhoc' | paste -sd ' ')"

fatals() { dc logs --no-color --since "$SINCE" $PHP_SERVICES 2>/dev/null | grep -E 'PHP (Fatal|Parse) error|Default exception handler' ; }
errors5xx() { dc logs --no-color --since "$SINCE" nginx 2>/dev/null | grep -E '" 5[0-9]{2} ' ; }

renderfail=0 lastfail=""
echo "==> Watching the site for $MINUTES min (since $SINCE)"
for minute in $(seq 1 "$MINUTES"); do
    sleep 60
    live="$(dc ps -q moodle | head -1)"
    if ! out="$("$SCRIPTS_DIR/render-check.sh" "$live" 2>&1)"; then
        renderfail=$((renderfail + 1)); lastfail="$(printf '%s\n' "$out" | grep -E 'FAIL|error' | head -5)"
    fi
    f="$(fatals | wc -l)"; e="$(errors5xx | wc -l)"
    echo "  watch ${minute}m: PHP fatal errors $f, 5xx answers $e, failed page checks $renderfail"
done

f="$(fatals | wc -l)"; e="$(errors5xx | wc -l)"
summary="$f PHP fatal errors, $e 5xx answers, $renderfail failed page checks in $MINUTES min after the deploy"
done_line=1
if [ "$f" -gt 0 ] || [ "$e" -ge "$MAX5XX" ] || [ "$renderfail" -gt 0 ]; then
    echo "Latest PHP fatal errors:"; fatals | tail -5
    echo "Latest 5xx answers:"; errors5xx | tail -5
    [ -z "$lastfail" ] || { echo "Latest failed page check:"; printf '%s\n' "$lastfail"; }
    echo "WATCH-ALERT $summary. Check the site; to go back, see contabo.md section 9."
    exit 1
fi
echo "WATCH-OK $summary."
