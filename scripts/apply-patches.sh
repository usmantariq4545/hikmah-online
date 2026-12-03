#!/bin/sh
# Applies the repo's patches for one third-party plugin to its fetched source.
# Usage: apply-patches.sh <component> <plugin dir> [patches dir]
# Patches live in patches/<component>/*.patch (paths relative to the plugin root, -p1).
# Idempotent: a patch that is already applied is skipped. Fails loudly if one does not apply.
set -eu

COMPONENT="${1:?component, e.g. enrol_apply}"
TARGET="${2:?plugin directory}"
PATCHES="$(cd "${3:-$(dirname "$0")/../patches}" && pwd)"

[ -d "$PATCHES/$COMPONENT" ] || exit 0
TARGET="$(cd "$TARGET" && pwd)"

for patch in "$PATCHES/$COMPONENT"/*.patch; do
    [ -f "$patch" ] || continue
    if (cd "$TARGET" && git apply --reverse --check "$patch") >/dev/null 2>&1; then
        echo "    patch $(basename "$patch"): already applied"
    elif (cd "$TARGET" && git apply --check "$patch"); then
        (cd "$TARGET" && git apply "$patch")
        echo "    patch $(basename "$patch"): applied to $COMPONENT"
    else
        echo "ERROR: patch $(basename "$patch") does not apply to $COMPONENT" >&2
        exit 1
    fi
done
