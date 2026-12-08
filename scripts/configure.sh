#!/usr/bin/env bash
# Applies config/settings/*.php in order. Every script is idempotent: run this twice and the
# second run reports "0 change(s)" for every file.
set -euo pipefail
. "$(dirname "${BASH_SOURCE[0]}")/lib.sh"

# HIKMAH_CERT_REBUILD=1 scripts/configure.sh replaces the certificate template's elements with the layout in
# 100-certificates.php (otherwise edits made in the template editor are kept).
envargs=()
[ -n "${HIKMAH_CERT_REBUILD:-}" ] && envargs=(-e "HIKMAH_CERT_REBUILD=$HIKMAH_CERT_REBUILD")

# HIKMAH_CONFIGURE_CONTAINER=<container> applies the settings inside that container instead of the moodle service
# (scripts/upgrade.sh: the upgrade rehearsal on a copy of the site).
in_moodle() {
    if [ -n "${HIKMAH_CONFIGURE_CONTAINER:-}" ]; then
        docker exec -i -u www-data -w /var/www/moodle ${envargs[@]+"${envargs[@]}"} "$HIKMAH_CONFIGURE_CONTAINER" "$@"
    else
        dc exec -T -u www-data -w /var/www/moodle ${envargs[@]+"${envargs[@]}"} moodle "$@"
    fi
}

failed=0
for file in "$ROOT_DIR"/config/settings/[0-9][0-9][0-9]-*.php; do
    name="$(basename "$file")"
    if ! in_moodle php "/opt/hikmah/settings/$name"; then
        echo "FAILED: $name" >&2
        failed=1
    fi
done

# Purging the JavaScript cache makes every browser download Moodle's whole script bundle again
# (about 750 KB), so deploy-live.sh passes HIKMAH_PURGE_JS=0 when no JavaScript changed.
purgejs=true
[ "${HIKMAH_PURGE_JS:-1}" = "0" ] && purgejs=false
in_moodle php -r "define('CLI_SCRIPT', true); require '/var/www/moodle/config.php';
    purge_caches(['muc' => true, 'courses' => true, 'theme' => true, 'lang' => true, 'js' => $purgejs,
        'template' => true, 'filter' => true, 'other' => true]);" >/dev/null
echo "Caches purged (JavaScript: $purgejs)."
exit "$failed"
