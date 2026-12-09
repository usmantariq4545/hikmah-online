#!/usr/bin/env bash
# Demo accounts (every user whose username starts with "demo.") stay suspended on the live site and are unlocked
# only for a demo (owner's decision 2026-12-09). Run on the server, as hikmah, in the repository:
#
#   HIKMAH_ENV=prod scripts/server/demo-accounts.sh unlock [hours]   # default 3 h, then locked again by itself
#   HIKMAH_ENV=prod scripts/server/demo-accounts.sh lock             # lock now
#   HIKMAH_ENV=prod scripts/server/demo-accounts.sh status
#
# unlock gives every demo account its own new random password and writes the logins to ~/demo-logins.txt
# (readable by hikmah only; they are never printed). lock suspends the accounts, ends their sessions, sets
# passwords nobody knows and deletes that file, so old demo passwords never work again.
# unlock adds a crontab line (autolock, every 10 minutes) that locks the accounts once the time is up.
set -euo pipefail
. "$(dirname "${BASH_SOURCE[0]}")/../lib.sh"

LOGINS="$HOME/demo-logins.txt"
UNTIL="$HOME/.demo-unlocked-until"
SELF="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)/$(basename "${BASH_SOURCE[0]}")"

# Runs the PHP below in the moodle container. $1 = lock | unlock | status. Unlock prints "username password" lines.
demo_php() {
    moodle_exec php -- "$1" <<'PHP'
<?php
define('CLI_SCRIPT', true);
require '/var/www/moodle/config.php';
require_once($CFG->dirroot . '/user/lib.php');

$mode = $argv[1] ?? 'status';
$users = $DB->get_records_select('user', "deleted = 0 AND username LIKE 'demo.%'", null, 'username');
if (!$users) {
    fwrite(STDERR, "No demo.* accounts found.\n");
    exit(0);
}
foreach ($users as $u) {
    if ($mode === 'status') {
        printf("%-20s %s\n", $u->username, $u->suspended ? 'locked' : 'UNLOCKED');
        continue;
    }
    // A new random password every time, in both directions: locking makes the last one useless.
    $password = rtrim(strtr(base64_encode(random_bytes(15)), '+/', 'Kq'), '=');
    update_internal_user_password($u, $password);
    unset_user_preference('auth_forcepasswordchange', $u);
    user_update_user((object) ['id' => $u->id, 'suspended' => $mode === 'lock' ? 1 : 0], false, true);
    if ($mode === 'lock') {
        \core\session\manager::destroy_user_sessions($u->id);
    } else {
        echo "{$u->username} {$password}\n";
    }
}
if ($mode !== 'status') {
    fwrite(STDERR, count($users) . " demo accounts " . ($mode === 'lock' ? 'locked' : 'unlocked') . ".\n");
}
PHP
}

lock() {
    demo_php lock >/dev/null
    rm -f "$LOGINS" "$UNTIL"
}

case "${1:-status}" in
    unlock)
        hours="${2:-3}"
        [[ "$hours" =~ ^[0-9]+$ && "$hours" -ge 1 && "$hours" -le 24 ]] || { echo "hours: 1 to 24" >&2; exit 2; }
        umask 077
        demo_php unlock > "$LOGINS.new"
        mv "$LOGINS.new" "$LOGINS"
        date -d "+$hours hours" +%s > "$UNTIL"
        line="*/10 * * * * HIKMAH_ENV=$HIKMAH_ENV $SELF autolock >/dev/null 2>&1"
        crontab -l 2>/dev/null | grep -qF "$SELF autolock" || (crontab -l 2>/dev/null; echo "$line") | crontab -
        echo "Logins in $LOGINS (cat it yourself). Locks again at $(date -d "@$(cat "$UNTIL")")."
        ;;
    lock)
        lock
        ;;
    autolock)
        if [ -f "$UNTIL" ] && [ "$(date +%s)" -ge "$(cat "$UNTIL")" ]; then
            lock
        fi
        ;;
    status)
        demo_php status
        [ -f "$UNTIL" ] && echo "Locks again at $(date -d "@$(cat "$UNTIL")")." || true
        ;;
    *)
        echo "usage: $0 unlock [hours] | lock | status" >&2
        exit 2
        ;;
esac
