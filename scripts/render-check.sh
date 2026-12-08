#!/usr/bin/env bash
# Render the key pages inside a PHP-FPM container that has no visitors yet (docs/runbooks/zero-downtime-deploy.md,
# item 9): each request goes straight to PHP-FPM inside the container (FastCGI on 127.0.0.1:9000, as the health check
# does), with the headers nginx would send. scripts/upgrade.sh runs it on the candidate before switching, and on the
# database copy after a rehearsed upgrade.
#   scripts/render-check.sh <container>
# Fails on a status other than the expected one, or on Moodle/PHP error output in the page.
set -uo pipefail
. "$(dirname "${BASH_SOURCE[0]}")/lib.sh"

# Git Bash (Windows): keep /var/www/... arguments as they are.
export MSYS_NO_PATHCONV=1 MSYS2_ARG_CONV_EXCL="*"

C="${1:?usage: render-check.sh <container>}"
WWW="$(env_value MOODLE_WWWROOT | sed 's/[[:space:]]*#.*//; s/[[:space:]]*$//')"
HOST="${WWW#*://}"; HOST="${HOST%%/*}"
PROTO="${WWW%%://*}"
PORT=443; HTTPS=on
if [ "$PROTO" = http ]; then PORT=80; HTTPS=""; fi
case "$HOST" in *:*) PORT="${HOST##*:}" ;; esac
fail=0

# A visible course for the course page (none on a fresh site: that check is skipped).
COURSE="$(docker exec -u www-data "$C" php -r '
    define("CLI_SCRIPT", true); require "/var/www/moodle/config.php";
    echo (int) $DB->get_field_sql("SELECT MIN(id) FROM {course} WHERE id <> ? AND visible = 1", [SITEID]);' 2>/dev/null)"

render() {  # label, script under public/ (optionally followed by a path, "/theme/styles.php|/hikmah/1/all"), query, status
    local label="$1" script="${2%%|*}" pathinfo="" query="$3" want="$4" out head status uri
    case "$2" in *"|"*) pathinfo="${2#*|}" ;; esac
    uri="$script$pathinfo"; [ -z "$query" ] || uri="$uri?$query"
    out="$(docker exec -u www-data \
        -e GATEWAY_INTERFACE=CGI/1.1 -e SERVER_PROTOCOL=HTTP/1.1 -e REQUEST_METHOD=GET \
        -e SCRIPT_FILENAME="/var/www/moodle/public$script" -e SCRIPT_NAME="$script" -e PATH_INFO="$pathinfo" -e DOCUMENT_ROOT=/var/www/moodle/public \
        -e REQUEST_URI="$uri" -e QUERY_STRING="$query" \
        -e HTTP_HOST="$HOST" -e SERVER_NAME="${HOST%%:*}" -e SERVER_PORT="$PORT" -e HTTPS="$HTTPS" \
        -e HTTP_X_FORWARDED_PROTO="$PROTO" -e REMOTE_ADDR=127.0.0.1 -e HTTP_USER_AGENT=hikmah-render-check \
        "$C" timeout 60 cgi-fcgi -bind -connect 127.0.0.1:9000 2>&1)"
    head="$(printf '%s\n' "$out" | sed -n '1,/^\r\{0,1\}$/p')"
    status="$(printf '%s\n' "$head" | sed -n 's/^Status: \([0-9]*\).*/\1/Ip' | head -1)"
    status="${status:-200}"
    if [ -z "$out" ]; then
        printf '  FAIL  %-28s no answer from PHP-FPM\n' "$label"; fail=1
    elif [ "$status" != "$want" ]; then
        printf '  FAIL  %-28s status %s, expected %s (%s)\n' "$label" "$status" "$want" "$uri"; fail=1
    elif printf '%s' "$out" | grep -qE 'Fatal error|Uncaught |Stack trace:|Coding error detected|class="errorbox|Exception - '; then
        printf '  FAIL  %-28s error in the page (%s): %s\n' "$label" "$uri" \
            "$(printf '%s' "$out" | grep -oE '(Fatal error|Uncaught |Coding error detected|Exception - )[^<]{0,160}' | head -1)"
        fail=1
    else
        printf '  ok    %-28s %s\n' "$label" "$status"
    fi
}

echo "Render check in $C (as $PROTO://$HOST)"
render "home page"            /index.php                   redirect=0 200
render "login page"           /login/index.php             ""         200
render "catalog"              /theme/hikmah/catalog.php    ""         200
render "FAQ"                  /theme/hikmah/faq.php        ""         200
render "About us"             /theme/hikmah/about.php      ""         200
render "certificate check"    /theme/hikmah/verify.php     ""         200
render "theme CSS"            "/theme/styles.php|/hikmah/1/all" "" 200
if [ -n "$COURSE" ] && [ "$COURSE" != 0 ]; then
    render "course page (id $COURSE)" /theme/hikmah/course.php "id=$COURSE" 200
else
    echo "  skip  course page                  no visible course"
fi
render "dashboard (needs login)" /my/index.php             ""         303

[ "$fail" = 0 ] && echo "Render check passed." || echo "Render check FAILED."
exit "$fail"
