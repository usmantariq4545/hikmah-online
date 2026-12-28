#!/usr/bin/env bash
# Restore a backup set made by scripts/backup.sh into the current environment.
#   scripts/restore.sh backups/dev/20261113-120000
# This REPLACES the database and moodledata of the target environment. It asks for confirmation
# unless RESTORE_CONFIRM=yes is set.
set -euo pipefail
. "$(dirname "${BASH_SOURCE[0]}")/lib.sh"

SRC="${1:?Usage: scripts/restore.sh <backup directory>}"
[ -d "$SRC" ] || SRC="$ROOT_DIR/$SRC"
[ -f "$SRC/database.dump" ] || { echo "Not a backup set: $SRC" >&2; exit 1; }
# A deploy backup (backups/<env>/deploy/..., scripts/backup.sh --deploy) holds the database only; moodledata stays.
DBONLY=0
[ -f "$SRC/moodledata.tgz" ] || DBONLY=1

say "Verifying checksums"
( cd "$SRC" && sha256sum -c SHA256SUMS )

if [ "${RESTORE_CONFIRM:-}" != "yes" ]; then
    what="database and moodledata"; [ "$DBONLY" = 0 ] || what="database (moodledata is kept)"
    printf 'This replaces the %s %s with %s. Type "restore" to continue: ' "$HIKMAH_ENV" "$what" "$SRC"
    read -r answer
    [ "$answer" = "restore" ] || { echo "Cancelled."; exit 1; }
fi

say "Starting database and stopping web and cron"
dc up -d postgres redis
wait_healthy postgres
dc stop nginx moodle cron >/dev/null 2>&1 || true
# adhoc (staging/prod only) too: its open database connection would make dropdb fail.
dc stop adhoc >/dev/null 2>&1 || true

say "Restoring database"
dc exec -T postgres sh -c 'dropdb -U "$POSTGRES_USER" --if-exists "$POSTGRES_DB" && createdb -U "$POSTGRES_USER" -O "$POSTGRES_USER" "$POSTGRES_DB"'
dc exec -T postgres sh -c 'pg_restore -U "$POSTGRES_USER" -d "$POSTGRES_DB" --no-owner --role="$POSTGRES_USER"' < "$SRC/database.dump"

if [ "$DBONLY" = 0 ]; then
say "Restoring moodledata"
dc run --rm --no-deps -T -u root --entrypoint sh moodle -c '
    find /var/moodledata -mindepth 1 -maxdepth 1 -exec rm -rf {} + &&
    tar -xzf - -C /var/moodledata &&
    mkdir -p /var/moodledata/muc &&
    chown -R www-data:www-data /var/moodledata' < "$SRC/moodledata.tgz"
if [ -s "$SRC/muc-config.php" ]; then
    dc run --rm --no-deps -T -u root --entrypoint sh moodle -c \
        'cat > /var/moodledata/muc/config.php && chown www-data:www-data /var/moodledata/muc/config.php' < "$SRC/muc-config.php"
fi
fi

NEWS=0
if news_enabled && [ -f "$SRC/listmonk.dump" ]; then
    NEWS=1
    say "Restoring the email tool"
    dc stop listmonk >/dev/null 2>&1 || true
    "$SCRIPTS_DIR/news-setup.sh" --database
    dc exec -T postgres sh -c 'dropdb -U "$POSTGRES_USER" --force listmonk && createdb -U "$POSTGRES_USER" -O listmonk listmonk'
    dc exec -T postgres sh -c 'pg_restore -U "$POSTGRES_USER" -d listmonk --no-owner --role=listmonk' < "$SRC/listmonk.dump"
    # Campaigns that were running or waiting when the backup was made must not go out again by themselves, and the mail
    # server in the backup may be another site's (160-news.php sets this site's).
    dc exec -T postgres sh -c 'psql -q -v ON_ERROR_STOP=1 -U "$POSTGRES_USER" -d listmonk' <<'SQL'
UPDATE campaigns SET status = 'paused' WHERE status IN ('running', 'scheduled');
UPDATE settings SET value = jsonb_build_array(jsonb_set(value->0, '{host}', '"not-set-up.invalid"')) WHERE key = 'smtp';
SQL
    dc run --rm -T --no-deps --entrypoint sh listmonk -c \
        'find uploads -mindepth 1 -delete && tar -xzf - -C uploads' < "$SRC/listmonk-uploads.tgz"
elif news_enabled; then
    echo "This backup has no email tool data: that part stays as it is now." >&2
fi

say "Starting services"
redis_cli FLUSHALL >/dev/null
dc up -d
wait_healthy moodle

say "Purging caches"
moodle_cli purge_caches.php
# A backup taken with --maintenance carries maintenance mode inside it; switch it off again.
moodle_cli maintenance.php --disable

if [ "$NEWS" = 1 ]; then
    "$SCRIPTS_DIR/news-setup.sh"
    moodle_exec php /opt/hikmah/settings/160-news.php
    echo "Email tool: campaigns that were running or scheduled are paused. Check each one before starting it again."
fi

"$SCRIPTS_DIR/smoke-test.sh"
echo "Restore complete."
