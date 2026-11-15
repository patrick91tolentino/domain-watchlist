#!/usr/bin/env bash
# Records the end-to-end tour and builds docs/walkthrough/ from it.
# Usage: ./scripts/walkthrough.sh [--build-only]
#   --build-only  rebuild from the last recording, without recording again
set -euo pipefail

cd "$(dirname "$0")/.."

readonly RECORDING_DIR="e2e/report/walkthrough"
readonly PUBLISHED_DIR="docs/walkthrough"
readonly SOURCE_DIRS=(app bootstrap config database routes resources tests e2e)

github_url() {
    local remote="${1%.git}"
    case "$remote" in
        git@github.com:*) remote="https://github.com/${remote#git@github.com:}" ;;
        ssh://git@github.com/*) remote="https://github.com/${remote#ssh://git@github.com/}" ;;
        # Drops any user (and token) before the host, so it never reaches the published page.
        https://*@github.com/*) remote="https://github.com/${remote#https://*@github.com/}" ;;
    esac
    echo "$remote"
}

build_only=false
case "${1:-}" in
    "") ;;
    --build-only) build_only=true ;;
    *)
        echo "usage: $0 [--build-only]" >&2
        exit 2
        ;;
esac

if [[ -n "$(git status --porcelain -- "${SOURCE_DIRS[@]}")" ]]; then
    echo "walkthrough: commit the changes under ${SOURCE_DIRS[*]} first, so the excerpts and links match a commit:" >&2
    git status --short -- "${SOURCE_DIRS[@]}" >&2
    exit 1
fi

if [[ "$build_only" == false ]]; then
    RECORD=1 ./scripts/e2e.sh
fi

out_dir="$(mktemp -d)"
trap 'rm -rf "$out_dir"' EXIT

node e2e/walkthrough/build.mjs \
    --recording "$RECORDING_DIR" \
    --out "$out_dir" \
    --commit "$(git rev-parse HEAD)" \
    --repo "$(github_url "$(git remote get-url origin)")"

rm -rf "$PUBLISHED_DIR"
mkdir -p "$PUBLISHED_DIR"
cp -R "$out_dir"/. "$PUBLISHED_DIR"/

echo "walkthrough: $PUBLISHED_DIR rebuilt. Changes:"
git status --short --untracked-files=all -- "$PUBLISHED_DIR"
