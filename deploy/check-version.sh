#!/usr/bin/env bash
#
# Raumteiler – only release versions that have a number: the tag must match the VERSION file
# and the changelog needs an entry for it. Prints that entry (used for the GitHub release).
#
# Usage: deploy/check-version.sh <tag>      e.g. deploy/check-version.sh v1.3.0
set -euo pipefail

cd "$(dirname "$0")/.."
TAG="${1:?Tag missing}"
VERSION="$(tr -d '[:space:]' < VERSION)"

if [ "$TAG" != "v$VERSION" ]; then
    echo "Tag '$TAG' does not match VERSION ($VERSION). Expected: v$VERSION" >&2
    exit 1
fi

NOTES="$(awk -v heading="## $VERSION" '$0 == heading { found = 1; next } /^## / { found = 0 } found' CHANGELOG.md)"
if [ -z "$(echo "$NOTES" | tr -d '[:space:]')" ]; then
    echo "CHANGELOG.md has no entry for $VERSION" >&2
    exit 1
fi

# Shown to admins before an update, in German
if ! grep -qx "## $VERSION" NEWS.md; then
    echo "NEWS.md has no entry for $VERSION" >&2
    exit 1
fi

echo "$NOTES"
