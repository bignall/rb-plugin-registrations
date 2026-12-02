#!/usr/bin/env bash
# Build an installable zip: the plugin file and src/, nothing for development.
# Usage: bin/build-zip.sh [output-dir]   (default: dist/)
set -euo pipefail

ROOT="$(cd "$(dirname "$0")/.." && pwd)"
SLUG="rb-plugin-registrations"
OUT="${1:-$ROOT/dist}"; mkdir -p "$OUT"; OUT="$(cd "$OUT" && pwd)"
VERSION="$(sed -n 's/^ \* Version: *//p' "$ROOT/$SLUG.php" | tr -d '[:space:]')"
WORK="$(mktemp -d)"; trap 'rm -rf "$WORK"' EXIT
DEST="$WORK/$SLUG"

mkdir -p "$DEST"
cp -r "$ROOT"/{$SLUG.php,README.md,src} "$DEST/"

rm -f "$OUT/$SLUG-$VERSION.zip"
(cd "$WORK" && zip -qrX "$OUT/$SLUG-$VERSION.zip" "$SLUG")
echo "$OUT/$SLUG-$VERSION.zip"
