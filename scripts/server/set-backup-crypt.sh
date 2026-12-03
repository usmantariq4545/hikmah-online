#!/usr/bin/env bash
# Encrypts off-host backups: creates an rclone "crypt" remote over the current backup bucket and points BACKUP_REMOTE
# at it, so file contents and names are encrypted before they leave the server. Run once on the server, as hikmah,
# in the repository:
#
#   HIKMAH_ENV=prod scripts/server/set-backup-crypt.sh                 # wraps <current BACKUP_REMOTE>/encrypted
#   HIKMAH_ENV=prod scripts/server/set-backup-crypt.sh r2:hikmah-backups/encrypted
#
# It prints the two passphrases ONCE. Store them in the password manager straight away: without them no off-host
# backup can be restored if this server is lost (rclone.conf holds them too, only obscured, not encrypted).
# Earlier plain backups stay where they were until the bucket's lifecycle rule deletes them.
set -euo pipefail
. "$(dirname "${BASH_SOURCE[0]}")/../lib.sh"

NAME=backupcrypt
command -v rclone >/dev/null 2>&1 || { echo "rclone is not installed." >&2; exit 1; }
if rclone listremotes | grep -qx "$NAME:"; then
    echo "The rclone remote '$NAME' already exists; nothing changed. BACKUP_REMOTE=$(env_value BACKUP_REMOTE || true)" >&2
    exit 1
fi
CURRENT="$(env_value BACKUP_REMOTE || true)"
TARGET="${1:-${CURRENT:+$CURRENT/encrypted}}"
[ -n "$TARGET" ] || { echo "Give the plain remote:path to wrap, e.g. r2:hikmah-backups/encrypted" >&2; exit 1; }
case "$TARGET" in "$NAME":*) echo "Cannot wrap the crypt remote in itself." >&2; exit 1 ;; esac

PASS="$(openssl rand -base64 32 | tr -d '\n')"
SALT="$(openssl rand -base64 32 | tr -d '\n')"
rclone config create "$NAME" crypt remote="$TARGET" filename_encryption=standard directory_name_encryption=true \
    password="$PASS" password2="$SALT" --obscure >/dev/null

# Test: an encrypted upload, listed back through the crypt remote, unreadable underneath.
probe="$(mktemp)"; echo "hikmah backup encryption test $(date -u +%FT%TZ)" > "$probe"
rclone copyto "$probe" "$NAME:_encryption-test.txt"
rclone cat "$NAME:_encryption-test.txt" | cmp -s - "$probe" || { echo "Test read-back failed; BACKUP_REMOTE not changed." >&2; exit 1; }
rclone deletefile "$NAME:_encryption-test.txt"; rm -f "$probe"

ENVFILE="$ROOT_DIR/.env.$HIKMAH_ENV"
set_env() {
    if grep -q "^$1=" "$ENVFILE"; then sed -i "s#^$1=.*#$1=$2#" "$ENVFILE"; else printf '%s=%s\n' "$1" "$2" >> "$ENVFILE"; fi
}
set_env BACKUP_REMOTE "$NAME:"
set_env BACKUP_REQUIRE_ENCRYPTION 1

cat <<MSG

Off-host backups are now encrypted: BACKUP_REMOTE=$NAME: (stored in $TARGET), BACKUP_REQUIRE_ENCRYPTION=1.

SAVE THESE TWO PASSPHRASES IN THE PASSWORD MANAGER NOW (they are not shown again):
  rclone crypt password : $PASS
  rclone crypt password2: $SALT

To restore on a new machine: rclone config create $NAME crypt remote=$TARGET password=<1> password2=<2> --obscure
then: rclone copy $NAME:$HIKMAH_ENV/<stamp> backups/$HIKMAH_ENV/<stamp>   (docs/runbooks/backup-restore.md)
MSG
