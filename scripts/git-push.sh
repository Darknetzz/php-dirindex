#!/usr/bin/env bash
# Wrapper around git push: after a successful push on dev, publish the rolling
# dev GitHub prerelease locally (no GitHub Actions).
#
# Installed as the local `git pushdev` alias by scripts/install-hooks.sh
# (git ignores aliases named after built-in commands such as push).
# Bypass: plain git push …  or  SKIP_DEV_RELEASE=1 git pushdev …

set -euo pipefail

ROOT="$(cd "$(dirname "$0")/.." && pwd)"
cd "$ROOT"

DEFAULT_BRANCH="dev"

git push "$@"
status=$?

if [[ $status -ne 0 ]]; then
    exit $status
fi

if [[ -n "${SKIP_DEV_RELEASE:-}" ]]; then
    exit 0
fi

for arg in "$@"; do
    case "$arg" in
        --dry-run|-n)
            exit 0
            ;;
    esac
done

if [[ "$(git branch --show-current 2>/dev/null)" != "$DEFAULT_BRANCH" ]]; then
    exit 0
fi

echo "==> Publishing rolling dev release (scripts/dev-release.sh)"
if ! "$ROOT/scripts/dev-release.sh"; then
    echo "Warning: dev release publish failed (git push succeeded)." >&2
fi
