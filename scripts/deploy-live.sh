#!/usr/bin/env bash
# Deploy the pushed commit to the live server (commit first, then deploy).
#   scripts/deploy-live.sh                        deploy the pushed main
#   scripts/deploy-live.sh live-2026-11-23-ab12cd3  go back to an earlier release (see docs/runbooks/contabo.md)
# Options (before the release name):
#   --dry-run              run every check (SSH, CI, server pre-checks) and stop; nothing changes
#   --skip-ci "<reason>"   deploy although CI is not green; the reason goes into the release tag
#   --infra                allow changes to compose/ or docker/caddy/ (they can recreate networks or Caddy)
#   --force                deploy although a live class is running or due within the hour
#   --no-watch             do not wait for the 10-minute watch after the deploy (it still runs on the server)
#   --classic              the old server steps: full backup, recreate everything, maintenance on every deploy
# Each successful deploy is tagged live-<date>-<commit> on GitHub, naming the backup taken just before it.
# Refuses uncommitted or unpushed work, ships exactly that commit (git archive), then on the server: pre-checks
# (scripts/predeploy-check.sh), rebuild images, then scripts/upgrade.sh: no maintenance mode unless the database
# needs an upgrade, a database backup at the right moment, smoke test, and going back to the previous release's
# images by itself if a deploy without upgrade fails.
# The work runs on the server under nohup and holds ~/deploy.lock, so a dropped connection cannot stop it halfway
# and a second deploy cannot start beside it. The server records the commit it runs in ~/hikmah-online/DEPLOYED_COMMIT
# and keeps the last three releases' images under their commit (scripts/tag-release.sh).
# Plan: docs/runbooks/zero-downtime-deploy.md.
set -euo pipefail
cd "$(dirname "${BASH_SOURCE[0]}")/.."

DRYRUN=0 SKIPCI="" INFRA=0 FORCE=0 CLASSIC=0 WATCH=1
while [ $# -gt 0 ]; do
    case "$1" in
        --dry-run) DRYRUN=1 ;;
        --skip-ci) SKIPCI="${2:?--skip-ci needs a reason}"; shift ;;
        --infra) INFRA=1 ;;
        --force) FORCE=1 ;;
        --classic) CLASSIC=1 ;;
        --no-watch) WATCH=0 ;;
        -*) echo "Unknown option $1" >&2; exit 1 ;;
        *) break ;;
    esac
    shift
done

# The live server (user@host or an SSH config alias) is not kept in the repository: set HIKMAH_DEPLOY_HOST, or put
# HIKMAH_DEPLOY_HOST=... in the git-ignored file .env.deploy (see .env.example).
if [ -z "${HIKMAH_DEPLOY_HOST:-}" ] && [ -f .env.deploy ]; then
    HIKMAH_DEPLOY_HOST="$(sed -n 's/^HIKMAH_DEPLOY_HOST=//p' .env.deploy | tail -1)"
fi
HOST="${HIKMAH_DEPLOY_HOST:?Set HIKMAH_DEPLOY_HOST or add it to .env.deploy (git-ignored), e.g. HIKMAH_DEPLOY_HOST=hikmah@<server>}"
# Keep-alive: on a flaky connection a dropped SSH session fails within a minute (and the wait loop
# below retries) instead of hanging forever.
SSHOPTS="-o BatchMode=yes -o ConnectTimeout=20 -o ServerAliveInterval=15 -o ServerAliveCountMax=4"
SSH="ssh $SSHOPTS"
# Any clone that deploys also gets the guard against pushing straight to main (.githooks/pre-push).
[ "$(git config --get core.hooksPath)" = .githooks ] || git config core.hooksPath .githooks

[ -z "$(git status --porcelain)" ] || { echo "Uncommitted changes: commit and push first." >&2; exit 1; }
git fetch -q origin
REF="${1:-HEAD}"
if [ "$REF" = HEAD ]; then
    [ "$(git rev-parse HEAD)" = "$(git rev-parse origin/main)" ] || { echo "This commit is not on GitHub (origin/main): push first." >&2; exit 1; }
else
    git fetch -q origin --tags
    git merge-base --is-ancestor "$REF" origin/main || { echo "$REF is not an earlier commit of origin/main." >&2; exit 1; }
fi
COMMIT="$(git rev-parse --short "$REF^{commit}")"
FULL="$(git rev-parse "$REF^{commit}")"

# Without SSH nothing can be rolled back either, so stop before anything else. Fallback way in: Contabo's VNC
# console (docs/runbooks/contabo.md section 10).
$SSH "$HOST" true 2>/dev/null || { echo "Cannot reach $HOST over SSH: not deploying. Check this machine's network, or use the Contabo VNC console." >&2; exit 1; }

# CI gate. The secrets scan runs on every push; the plugin checks (ci.yml) only when plugins/, versions.lock or
# ci.yml change, so those are checked on the last main commit that touched them. A run still going is waited for.
ci_wait() {  # workflow file, commit, label
    local state tries=0
    while :; do
        state="$(gh run list --workflow "$1" --commit "$2" --limit 1 --json status,conclusion \
            -q '.[0] // empty | "\(.status) \(.conclusion)"' 2>/dev/null)" || state="gh-failed"
        case "$state" in
            "completed success") echo "  ok    $3"; return 0 ;;
            completed*) echo "  FAIL  $3: ${state#completed }" >&2; return 1 ;;
            gh-failed|"") echo "  FAIL  $3: no run found, or GitHub unreachable" >&2; return 1 ;;
        esac
        tries=$((tries + 1))
        [ "$tries" -le 40 ] || { echo "  FAIL  $3: still running after 20 minutes" >&2; return 1; }
        [ "$tries" = 1 ] && echo "  wait  $3 is still running..."
        sleep 30
    done
}
if [ -n "$SKIPCI" ]; then
    echo "CI gate skipped: $SKIPCI"
else
    echo "CI gate"
    command -v gh >/dev/null || { echo "The GitHub CLI (gh) is needed for the CI gate, or use --skip-ci \"<reason>\"." >&2; exit 1; }
    ci_ok=1
    ci_wait secrets.yml "$FULL" "secrets scan on $COMMIT" || ci_ok=0
    PLUGINREF="$(git log -1 --first-parent --format=%H "$FULL" -- plugins versions.lock .github/workflows/ci.yml)"
    if [ -n "$PLUGINREF" ]; then
        ci_wait ci.yml "$PLUGINREF" "plugin checks on ${PLUGINREF:0:7} (last plugin change)" || ci_ok=0
    fi
    [ "$ci_ok" = 1 ] || { echo "CI is not green: not deploying. Fix it, or use --skip-ci \"<reason>\"." >&2; exit 1; }
fi

PREV="$($SSH "$HOST" 'cat hikmah-online/DEPLOYED_COMMIT 2>/dev/null' || true)"
KNOWNPREV=0
if [ -n "$PREV" ] && git cat-file -e "$PREV^{commit}" 2>/dev/null; then KNOWNPREV=1; fi

# Infrastructure changes (networks, Caddy) took the site down on 2026-12-05: they need --infra and a planned window.
if [ "$KNOWNPREV" = 1 ] && ! git diff --quiet "$PREV" "$FULL" -- compose/ docker/caddy/; then
    echo "This release changes infrastructure files since the live $PREV:"
    git diff --stat "$PREV" "$FULL" -- compose/ docker/caddy/
    if [ "$INFRA" = 1 ]; then
        echo "Allowed by --infra: deploy in a quiet hour and watch the site."
    else
        echo "Not deploying: re-run with --infra in a planned window (docs/runbooks/zero-downtime-deploy.md)." >&2
        exit 1
    fi
fi

# Without a version bump the deploy switches without maintenance and the new PHP container starts on Moodle's cached
# class list until the settings step rebuilds it: added or moved class files would be "not found" meanwhile. The
# project rule already says to bump the plugin version for new files; enforce it.
if [ "$KNOWNPREV" = 1 ] && [ "$CLASSIC" = 0 ]; then
    newclasses="$(git diff --name-only --diff-filter=ADR "$PREV" "$FULL" -- '*/classes/*')"
    if [ -n "$newclasses" ] && git diff --quiet "$PREV" "$FULL" -- '*version.php' versions.lock; then
        echo "New or moved class files but no version.php bump since $PREV:" >&2
        echo "$newclasses" | sed 's/^/  /' >&2
        echo "Not deploying: bump that plugin's version.php (project rule for new files), or deploy with --classic." >&2
        exit 1
    fi
fi

# Keep browsers' cached script bundle unless JavaScript (or Moodle itself) changed since the last deploy.
PURGEJS=1
if [ "$KNOWNPREV" = 1 ] && git diff --quiet "$PREV" "$FULL" -- '*/amd/*' docker/ versions.lock; then
    PURGEJS=0
fi

# Server steps: version-aware by default (step 1 of the plan); --classic keeps the old way as a fallback.
if [ "$CLASSIC" = 1 ]; then
    STEPS="scripts/backup.sh && scripts/dc.sh build moodle nginx && scripts/tag-release.sh $COMMIT && scripts/upgrade.sh --classic"
else
    STEPS="scripts/dc.sh build moodle nginx && scripts/tag-release.sh $COMMIT && scripts/upgrade.sh"
fi

# A deploy already running holds the lock: say so before touching its files.
$SSH "$HOST" 'flock -n deploy.lock true' || { echo "Another deploy is running on the server (~/deploy.log): not deploying." >&2; exit 1; }

TMP="$(mktemp -d)"
trap 'rm -rf "$TMP"' EXIT
git archive --format=tar.gz -o "$TMP/code.tgz" "$COMMIT"
# The checks travel with this script, not with the release: going back to an older release (which lacks them)
# still gets them. They need only dc, env_value and ROOT_DIR from lib.sh, which every release has.
cp scripts/predeploy-check.sh scripts/tag-release.sh scripts/post-deploy-watch.sh "$TMP/"
for attempt in 1 2 3 4 5; do
    scp -q $SSHOPTS "$TMP/code.tgz" "$HOST:code.tgz" && $SSH "$HOST" 'gzip -t code.tgz && mkdir -p deploy-tools' \
        && scp -q $SSHOPTS "$TMP/predeploy-check.sh" "$TMP/tag-release.sh" "$TMP/post-deploy-watch.sh" "$HOST:deploy-tools/" && break
    [ "$attempt" = 5 ] && { echo "Upload failed." >&2; exit 1; }
    sleep 10
done

# On the server: take the lock (the background job inherits it, so it holds until the deploy ends), unpack the
# release beside the live tree and check it there; only then replace the live files and start the deploy.
set +e
$SSH "$HOST" "set -e
exec 9>deploy.lock
flock -n 9 || { echo 'Another deploy is running on the server.'; exit 75; }
rm -rf incoming && mkdir incoming && tar -xzf code.tgz -C incoming && ln -s ~/hikmah-online/.env.prod incoming/.env.prod
cp deploy-tools/*.sh incoming/scripts/ && chmod +x incoming/scripts/*.sh
HIKMAH_ENV=prod HIKMAH_FORCE=$FORCE incoming/scripts/predeploy-check.sh || { rm -rf incoming; exit 76; }
rm -rf incoming
[ $DRYRUN = 0 ] || { rm -f code.tgz; exit 77; }
rm -f deploy.log
nohup sh -c 'cd hikmah-online && tar -xzf ~/code.tgz && rm ~/code.tgz \
  && cp ~/deploy-tools/*.sh scripts/ && chmod +x scripts/*.sh \
  && export HIKMAH_ENV=prod HIKMAH_PURGE_JS=$PURGEJS && $STEPS \
  && echo $COMMIT > DEPLOYED_COMMIT && { scripts/tag-release.sh --prune $COMMIT || true; } \
  && { echo DEPLOY-OK $COMMIT; nohup scripts/post-deploy-watch.sh 9>&- >> ~/deploy.log 2>&1 < /dev/null & } \
  || echo DEPLOY-FAILED $COMMIT' > deploy.log 2>&1 < /dev/null &"
rc=$?
set -e
case "$rc" in
    0) ;;
    77) echo "Dry run passed: $COMMIT would deploy (js purge: $PURGEJS). Nothing was changed."; exit 0 ;;
    *) echo "Not deployed (the server refused, exit $rc). The live site was not changed." >&2; exit 1 ;;
esac
echo "Deploying $COMMIT to $HOST (server log: ~/deploy.log)..."

until result="$($SSH "$HOST" 'grep -E "^DEPLOY-(OK|FAILED)" deploy.log' 2>/dev/null)"; do sleep 20; done
$SSH "$HOST" 'grep -E "^(  ok|  FAIL|Smoke|==>|Database state|Deploy backup|ROLL|DEPLOY STOPPED)" deploy.log | tail -24'
echo "$result"
[[ "$result" == DEPLOY-OK* ]] || exit 1

# Version marker to come back to: the release tag names the backup taken just before this deploy.
BACKUP="$($SSH "$HOST" "grep -oE 'backups/prod/(deploy/)?[0-9]{8}-[0-9]{6}' deploy.log | tail -1" || true)"
TAG="live-$(date -u +%Y-%m-%d)-$COMMIT"
if ! git rev-parse -q --verify "refs/tags/$TAG" >/dev/null; then
    MSG="Live release $COMMIT. Backup taken before it: ${BACKUP:-unknown}"
    [ -z "$SKIPCI" ] || MSG="$MSG. CI gate skipped: $SKIPCI"
    git tag -a "$TAG" "$COMMIT" -m "$MSG" && git push -q origin "$TAG"
    echo "Tagged $TAG (backup before it: ${BACKUP:-unknown})"
fi

# Ten minutes of watching for PHP fatal errors and 5xx answers. It runs on the server either way, without the lock.
if [ "$WATCH" = 1 ]; then
    echo "Watching the live site for 10 min (Ctrl-C stops waiting; the watch goes on in ~/deploy.log)..."
    deadline=$((SECONDS + 1200))
    until watch="$($SSH "$HOST" 'grep -E "^WATCH-(OK|ALERT)" deploy.log' 2>/dev/null)"; do
        [ "$SECONDS" -lt "$deadline" ] || { echo "No watch result after 20 min: check ~/deploy.log on the server." >&2; exit 2; }
        sleep 30
    done
    $SSH "$HOST" 'grep -E "^  watch |^Latest|^  FAIL" deploy.log | tail -12' || true
    echo "$watch"
    [[ "$watch" == WATCH-OK* ]] || exit 2
fi
