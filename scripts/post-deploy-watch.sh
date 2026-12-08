#!/usr/bin/env bash
# Watch the site for a while after a deploy: count PHP fatal errors (moodle, cron, adhoc logs) and 5xx answers
# (nginx access log) since the deploy, print a line every minute, and end with WATCH-OK or WATCH-ALERT.
# It only reports: going back to the previous release is a person's decision (see contabo.md §10).
#
#   scripts/post-deploy-watch.sh [minutes]      default 10
#
# Alert when there is any PHP fatal error, or HIKMAH_WATCH_MAX_5XX (default 5) or more 5xx answers.
set -uo pipefail
. "$(dirname "${BASH_SOURCE[0]}")/lib.sh"

MINUTES="${1:-10}"
MAX5XX="${HIKMAH_WATCH_MAX_5XX:-5}"
SINCE="$(date -u +%Y-%m-%dT%H:%M:%SZ)"
PHP_SERVICES="$(dc config --services | grep -xE 'moodle|cron|adhoc' | paste -sd ' ')"

fatals() { dc logs --no-color --since "$SINCE" $PHP_SERVICES 2>/dev/null | grep -E 'PHP (Fatal|Parse) error' ; }
errors5xx() { dc logs --no-color --since "$SINCE" nginx 2>/dev/null | grep -E '" 5[0-9]{2} ' ; }

echo "==> Watching the site for $MINUTES min (since $SINCE)"
for minute in $(seq 1 "$MINUTES"); do
    sleep 60
    f="$(fatals | wc -l)"; e="$(errors5xx | wc -l)"
    echo "  watch ${minute}m: PHP fatal errors $f, 5xx answers $e"
done

f="$(fatals | wc -l)"; e="$(errors5xx | wc -l)"
if [ "$f" -gt 0 ] || [ "$e" -ge "$MAX5XX" ]; then
    echo "Latest PHP fatal errors:"; fatals | tail -5
    echo "Latest 5xx answers:"; errors5xx | tail -5
    echo "WATCH-ALERT $f PHP fatal errors, $e 5xx answers in $MINUTES min after the deploy. Check the site; to go back, see contabo.md §10."
    exit 1
fi
echo "WATCH-OK $f PHP fatal errors, $e 5xx answers in $MINUTES min after the deploy."
