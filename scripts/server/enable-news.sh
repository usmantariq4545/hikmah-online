#!/usr/bin/env bash
# Switches the email tool (listmonk) on: generates its passwords into the env file, builds and starts it, and connects
# Moodle. No real email can leave until NEWS_SMTP_* is filled in. docs/runbooks/email-tool.md has the steps around it.
#   scripts/server/enable-news.sh                                                       (dev)
#   HIKMAH_ENV=prod scripts/server/enable-news.sh news.example.org "Hikmah Online <hello@news.example.org>" reply@example.org
# Running it again keeps the passwords and applies changed settings. PHP restarts for a few seconds.
set -euo pipefail
. "$(dirname "${BASH_SOURCE[0]}")/../lib.sh"

ENVFILE="$ROOT_DIR/.env.$HIKMAH_ENV"
[ -f "$ENVFILE" ] || { echo "$ENVFILE is missing." >&2; exit 1; }

rand() { openssl rand -base64 96 | tr -dc 'A-Za-z0-9' | head -c 32; }
# put NAME VALUE: replaces the line or adds it. Single quotes keep $ and # as they are.
put() {
    local tmp; tmp="$(mktemp "$ENVFILE.XXXXXX")"
    grep -vE "^$1=" "$ENVFILE" > "$tmp" || true
    printf '%s=%s\n' "$1" "$2" >> "$tmp"
    chmod 600 "$tmp"; mv "$tmp" "$ENVFILE"
}
plain() { env_value "$1" | sed -E "s/[[:space:]]+#.*$//; s/^'(.*)'$/\1/"; }

HOST="${1:-$(plain NEWS_HOST || true)}"
FROM="${2:-$(plain NEWS_FROM || true)}"
REPLY="${3:-$(plain NEWS_REPLY_TO || true)}"
if [ "$HIKMAH_ENV" = dev ]; then
    FROM="${FROM:-Hikmah Online <news@example.test>}"
elif [ -z "$HOST" ] || [ -z "$FROM" ] || [ -z "$REPLY" ]; then
    echo "Usage: $0 <address, e.g. news.example.org> <\"Name <sender>\"> <inbox for replies>" >&2
    exit 1
fi

put NEWS_HOST "$HOST"
put NEWS_FROM "'$FROM'"
put NEWS_REPLY_TO "$REPLY"
for key in NEWS_DB_PASSWORD NEWS_API_TOKEN NEWS_ADMIN_PASSWORD; do
    [ -n "$(plain "$key" || true)" ] || put "$key" "$(rand)"
done
if [ "$HIKMAH_ENV" != dev ] && [ -z "$(plain NEWS_GATE_HASH || true)" ]; then
    GATE="$(rand | head -c 16)"
    put NEWS_GATE_USER hikmah
    put NEWS_GATE_HASH "'$(printf '%s\n' "$GATE" | docker run --rm -i caddy:2 caddy hash-password)'"
fi
put NEWS_ENABLED 1

if [ "$(plain IMAGE_PULL_POLICY || true)" = always ] && [ -n "$(plain NEWS_IMAGE || true)" ]; then
    dc pull listmonk
else
    dc build listmonk
fi
"$SCRIPTS_DIR/news-setup.sh"

say "Connecting Moodle"
WORKERS="$(dc config --services | grep -xE 'cron|adhoc|caddy' | paste -sd ' ')"
# shellcheck disable=SC2086
dc up -d --no-deps moodle $WORKERS
wait_healthy moodle
dc exec -T -u www-data -w /var/www/moodle moodle php /opt/hikmah/settings/160-news.php

echo
echo "The email tool is on: $([ "$HIKMAH_ENV" = dev ] && echo "http://localhost:$(plain NEWS_PORT || echo 9100)" || echo "https://$HOST")"
if [ -n "${GATE:-}" ]; then
    echo "First password question (write it down, it is not stored): user hikmah, password $GATE"
fi
echo "Login page: user hikmahadmin, password NEWS_ADMIN_PASSWORD in .env.$HIKMAH_ENV"
[ -n "$(plain NEWS_SMTP_HOST || true)" ] || [ "$HIKMAH_ENV" = dev ] || echo "NEWS_SMTP_HOST is empty: no email can leave yet."
