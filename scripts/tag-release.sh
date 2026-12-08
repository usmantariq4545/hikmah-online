#!/usr/bin/env bash
# Keep each release's images under its commit, so the code can go back without a rebuild
# (docs/runbooks/zero-downtime-deploy.md, item 7). deploy-live.sh uploads this script and runs it on the server.
#   scripts/tag-release.sh <commit>           tag the images just built as <repo>:<commit>
#   scripts/tag-release.sh --prune <commit>   after a successful deploy: list <commit>, keep the newest three listed
#                                             releases' tags (failed deploys' tags go too), trim the build cache
# Successful releases are listed, oldest first, in RELEASE_IMAGES (server only, not in git).
set -euo pipefail
. "$(dirname "${BASH_SOURCE[0]}")/lib.sh"

MOODLE_IMG="$(env_value MOODLE_IMAGE | sed "s/[[:space:]]*#.*//; s/[[:space:]]*$//" || true)"; MOODLE_IMG="${MOODLE_IMG:-hikmah-moodle:local}"
NGINX_IMG="$(env_value NGINX_IMAGE | sed "s/[[:space:]]*#.*//; s/[[:space:]]*$//" || true)"; NGINX_IMG="${NGINX_IMG:-hikmah-nginx:local}"
LIST="$ROOT_DIR/RELEASE_IMAGES"
KEEP=3

if [ "${1:?usage: tag-release.sh <commit> | --prune <commit>}" != --prune ]; then
    for img in "$MOODLE_IMG" "$NGINX_IMG"; do
        docker tag "$img" "${img%:*}:$1"
    done
    echo "Images kept as ${MOODLE_IMG%:*}:$1 and ${NGINX_IMG%:*}:$1"
    exit 0
fi

commit="${2:?--prune needs the commit that was just deployed}"
grep -qx "$commit" "$LIST" 2>/dev/null || echo "$commit" >> "$LIST"
tail -n "$KEEP" "$LIST" > "$LIST.new" && mv "$LIST.new" "$LIST"
for img in "$MOODLE_IMG" "$NGINX_IMG"; do
    repo="${img%:*}"
    for tag in $(docker images "$repo" --format '{{.Tag}}'); do
        [ "$repo:$tag" = "$img" ] && continue
        grep -qx "$tag" "$LIST" && continue
        docker rmi "$repo:$tag" >/dev/null 2>&1 && echo "Removed $repo:$tag" || true
    done
done
docker image prune -f >/dev/null
# The build cache had grown to 35 GB; keep enough for fast rebuilds.
docker builder prune -f --reserved-space 8gb >/dev/null 2>&1 || docker builder prune -f --keep-storage 8gb >/dev/null || true
echo "Kept the images of: $(paste -sd ' ' "$LIST"); free disk: $(df -h --output=avail / | tail -1 | tr -d ' ')"
