#!/usr/bin/env bash
# Records the end-to-end tour and builds docs/walkthrough/ from it.
# Usage: ./scripts/walkthrough.sh [--build-only]
#   --build-only  rebuild from the last recording, without recording again
set -euo pipefail

cd "$(dirname "$0")/.."

readonly RECORDING_DIR="e2e/report/walkthrough"
readonly PUBLISHED_DIR="docs/walkthrough"
readonly SOURCE_DIRS=(app bootstrap config database routes resources tests e2e)

# Any user, token or port before the path is dropped, so none reaches the published page (T14).
readonly REMOTE_PATTERN='^((https|ssh)://)?([^@/]+@)?github\.com(:[0-9]+)?[:/]([A-Za-z0-9_.-]+/[A-Za-z0-9_.-]+)$'

github_url() {
    local remote="$1" matched=false
    shopt -s nocasematch
    if [[ "$remote" =~ $REMOTE_PATTERN ]]; then
        matched=true
    fi
    shopt -u nocasematch
    if [[ "$matched" == false ]]; then
        echo "walkthrough: origin isn't a GitHub remote this script can turn into https://github.com/<owner>/<repo>" >&2
        return 1
    fi
    echo "https://github.com/${BASH_REMATCH[5]%.git}"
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

repo_url="$(github_url "$(git remote get-url origin)")"

if [[ "$build_only" == false ]]; then
    # e2e.sh serves whatever public/build holds; rebuilding makes the video match HEAD, like the excerpts.
    npm run build
    RECORD=1 ./scripts/e2e.sh
fi

out_dir="$(mktemp -d)"
trap 'rm -rf "$out_dir"' EXIT

node e2e/walkthrough/build.mjs \
    --recording "$RECORDING_DIR" \
    --out "$out_dir" \
    --commit "$(git rev-parse HEAD)" \
    --repo "$repo_url"

rm -rf "$PUBLISHED_DIR"
mkdir -p "$PUBLISHED_DIR"
cp -R "$out_dir"/. "$PUBLISHED_DIR"/

echo "walkthrough: $PUBLISHED_DIR rebuilt. Changes:"
git status --short --untracked-files=all -- "$PUBLISHED_DIR"
