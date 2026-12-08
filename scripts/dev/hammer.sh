#!/usr/bin/env bash
# Load check for deploys (docs/runbooks/zero-downtime-deploy.md): requests three pages every 0.2 s until stopped
# (Ctrl+C, or kill) or for the given number of seconds, then reports what visitors would have seen.
#   scripts/dev/hammer.sh https://localhost 300          the local rehearsal stack
#   scripts/dev/hammer.sh https://hikmahonline.com 600   watch the live site from the laptop during a deploy
# 503 is counted apart: it is the "being updated" page (maintenance window, or Caddy waiting for nginx).
# Exit 1 if any request failed in another way (5xx other than 503, a timeout, a refused connection).
set -uo pipefail
BASE="${1:?usage: hammer.sh <base url> [seconds]}"
SECS="${2:-0}"
PAGES=("/login/index.php" "/?redirect=0" "/theme/hikmah/pix/favicon.svg")
ok=0 maint=0 bad=0 slow=0 n=0 start=$SECONDS

report() {
    echo "hammer: $n requests in $((SECONDS - start)) s: $ok ok, $maint showed the 503 page, $bad failed, $slow slower than 2 s"
    [ "$bad" = 0 ]
    exit
}
trap report INT TERM

while [ "$SECS" = 0 ] || [ $((SECONDS - start)) -lt "$SECS" ]; do
    page="${PAGES[$((n % 3))]}"
    r="$(curl -k -s -o /dev/null -m 30 -w '%{http_code} %{time_total}' "$BASE$page")"
    code="${r%% *}" time="${r#* }"
    n=$((n + 1))
    case "$code" in
        2??|3??) ok=$((ok + 1)) ;;
        503) maint=$((maint + 1)) ;;
        *) bad=$((bad + 1)); echo "  $(date +%T) $code $page" ;;
    esac
    case "$time" in 0.*|1.*) ;; *) slow=$((slow + 1)); echo "  $(date +%T) slow ${time}s $page ($code)" ;; esac
    sleep 0.2
done
report
