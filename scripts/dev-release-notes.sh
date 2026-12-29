#!/usr/bin/env bash
# Generate release notes for the rolling dev GitHub release.
#
# Usage:
#   scripts/dev-release-notes.sh > dev-release-notes.md
#
# Uses GITHUB_SHA when set; otherwise uses git HEAD. Reads version/build ref from index.php.

set -euo pipefail

ROOT="$(cd "$(dirname "$0")/.." && pwd)"
INDEX="$ROOT/index.php"
CHANGELOG="$ROOT/CHANGELOG.md"

VERSION="$(grep -m1 '^\$dirindexVersion' "$INDEX" | sed -n "s/.*= '\([^']*\)'.*/\1/p")"
BUILD_REF="$(grep -m1 '^\$dirindexBuildRef' "$INDEX" | sed -n "s/.*= '\([^']*\)'.*/\1/p")"
SHA="${GITHUB_SHA:-$(git -C "$ROOT" rev-parse HEAD 2>/dev/null || echo unknown)}"
SHORT_SHA="${SHA:0:7}"
REF="${BUILD_REF:-$SHORT_SHA}"
DATE="$(date -u +%Y-%m-%d)"

# Read by the update check, so stable installs are not offered the code they already have.
SAME_AS=""
if [[ "$(git -C "$ROOT" rev-parse -q --verify "refs/tags/v${VERSION}^{commit}" 2>/dev/null)" == "$SHA" ]]; then
    SAME_AS=$'\n'"**Same as:** v${VERSION}"
fi

cat <<EOF
Rolling development build from the \`dev\` branch.

**Build:** ${REF}
**Version:** ${VERSION}
**Commit:** ${SHA}
**Date:** ${DATE}${SAME_AS}

Install via **About → Channel: Dev → Check for updates**, or download \`index.php\` / \`index.min.php\` below.

EOF

if [[ -f "$CHANGELOG" ]]; then
    echo '### Unreleased changes'
    echo
    awk '
        /^## \[Unreleased\]/ { in_unreleased = 1; next }
        in_unreleased && /^## \[/ { exit }
        in_unreleased { print }
    ' "$CHANGELOG"
fi
