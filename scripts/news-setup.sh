#!/usr/bin/env bash
# Email tool (listmonk): creates its database in our PostgreSQL, installs or upgrades its tables, sets up the roles and
# Moodle's connection, and starts it. Safe to run again: nothing is changed or restarted when all is in place.
#   scripts/news-setup.sh              everything
#   scripts/news-setup.sh --database   only the database and its login (scripts/restore.sh)
set -euo pipefail
. "$(dirname "${BASH_SOURCE[0]}")/lib.sh"

news_enabled || { echo "NEWS_ENABLED is not 1 in .env.$HIKMAH_ENV: the email tool is off." >&2; exit 1; }
DBPASS="$(env_value NEWS_DB_PASSWORD)"
TOKEN="$(env_value NEWS_API_TOKEN)"
ADMINPASS="$(env_value NEWS_ADMIN_PASSWORD)"
for value in "$DBPASS" "$TOKEN" "$ADMINPASS"; do
    [[ "$value" =~ ^[A-Za-z0-9]{16,}$ ]] || {
        echo "NEWS_DB_PASSWORD, NEWS_API_TOKEN and NEWS_ADMIN_PASSWORD need 16 or more letters and digits." >&2
        echo "scripts/server/enable-news.sh generates them." >&2
        exit 1
    }
done

# SQL goes in through standard input, so no password shows in a process list.
sql() { dc exec -T postgres sh -c "psql -qtA -v ON_ERROR_STOP=1 -U \"\$POSTGRES_USER\" -d ${1:-postgres}"; }

dc up -d --no-recreate postgres
wait_healthy postgres

say "Email tool: database"
sql <<SQL
SELECT 'CREATE ROLE listmonk LOGIN' WHERE NOT EXISTS (SELECT 1 FROM pg_roles WHERE rolname = 'listmonk') \gexec
ALTER ROLE listmonk PASSWORD '$DBPASS';
SELECT 'CREATE DATABASE listmonk OWNER listmonk' WHERE NOT EXISTS (SELECT 1 FROM pg_database WHERE datname = 'listmonk') \gexec
REVOKE ALL ON DATABASE listmonk FROM PUBLIC;
SQL
[ "${1:-}" = "--database" ] && exit 0

# Stopping it while it sends makes the people next in line miss the email (docs/runbooks/email-tool.md).
if [ "$(echo "SELECT to_regclass('public.campaigns') IS NOT NULL" | sql listmonk)" = t ] \
        && [ "$(echo "SELECT count(*) FROM campaigns WHERE status = 'running'" | sql listmonk)" != 0 ]; then
    echo "A campaign is being sent right now. Pause it in the email tool or wait until it is done, then run this again." >&2
    exit 1
fi

FRESH="$(echo "SELECT to_regclass('public.settings') IS NULL" | sql listmonk)"
say "Email tool: tables"
export LISTMONK_ADMIN_USER=hikmahadmin LISTMONK_ADMIN_PASSWORD="$ADMINPASS"
dc run --rm -T --no-deps -e LISTMONK_ADMIN_USER -e LISTMONK_ADMIN_PASSWORD listmonk --install --idempotent --yes 2>&1 | grep -iE 'error|fatal' && exit 1
dc run --rm -T --no-deps listmonk --upgrade --yes 2>&1 | grep -iE 'error|fatal' && exit 1
unset LISTMONK_ADMIN_USER LISTMONK_ADMIN_PASSWORD

if [ "$FRESH" = "t" ]; then
    # listmonk comes with example people, lists, templates and a campaign.
    sql listmonk <<'SQL'
DELETE FROM campaigns; DELETE FROM subscribers; DELETE FROM lists; DELETE FROM templates;
SQL
fi

say "Email tool: roles and Moodle's connection"
# Writer: writes and tests. Approver: also starts and stops sending. Moodle's connection: everything it needs, not sending.
HASH="$(printf '%s' "$TOKEN" | sha256sum | cut -d' ' -f1)"
CHANGED="$(sql listmonk <<SQL
CREATE TEMP TABLE want (name text, permissions text[]);
INSERT INTO want VALUES
 ('Hikmah Online connection', '{lists:get_all,lists:manage_all,subscribers:get,subscribers:get_all,subscribers:manage,campaigns:get,campaigns:get_all,campaigns:manage,campaigns:manage_all,templates:get,templates:manage,settings:get,settings:manage}'),
 ('Writer', '{lists:get_all,campaigns:get,campaigns:get_all,campaigns:get_analytics,campaigns:manage,campaigns:manage_all,media:get,media:manage,templates:get}'),
 ('Approver', '{lists:get_all,subscribers:get,subscribers:get_all,campaigns:get,campaigns:get_all,campaigns:get_analytics,campaigns:manage,campaigns:manage_all,campaigns:send,bounces:get,media:get,media:manage,templates:get}');
INSERT INTO roles (type, name, permissions) SELECT 'user', name, permissions FROM want
    WHERE name NOT IN (SELECT name FROM roles WHERE type = 'user' AND name IS NOT NULL);
UPDATE roles r SET permissions = w.permissions FROM want w
    WHERE r.type = 'user' AND r.name = w.name AND r.permissions <> w.permissions;
INSERT INTO users (username, password_login, password, email, name, type, user_role_id, status)
    SELECT 'hikmah-online', false, '$HASH', 'hikmah-online@api', 'Hikmah Online connection', 'api', id, 'enabled'
      FROM roles WHERE type = 'user' AND name = 'Hikmah Online connection'
    ON CONFLICT (username) DO UPDATE SET password = excluded.password, status = 'enabled'
        WHERE users.password <> excluded.password OR users.status <> 'enabled'
    RETURNING 'changed';
SQL
)"

say "Email tool: start"
dc up -d --no-deps listmonk
# It reads its API logins only when it starts.
[ -z "$CHANGED" ] || dc restart listmonk
for _ in $(seq 1 30); do
    if dc exec -T postgres bash -c 'exec 3<>/dev/tcp/listmonk/9000 && printf "GET /health HTTP/1.0\r\n\r\n" >&3 && grep -q "200 OK" <&3' 2>/dev/null; then
        echo "The email tool is running."
        exit 0
    fi
    sleep 1
done
echo "The email tool does not answer. See: scripts/dc.sh logs listmonk" >&2
exit 1
