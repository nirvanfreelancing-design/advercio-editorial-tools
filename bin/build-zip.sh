#!/usr/bin/env bash
# Build the installable plugin ZIP: dist/advercio-editorial-tools.zip
# containing a single top-level "advercio-editorial-tools/" folder with
# runtime dependencies only (no dev tools, tests or CI files).
set -euo pipefail

ROOT="$(cd "$(dirname "$0")/.." && pwd)"
SLUG="advercio-editorial-tools"
BUILD="$ROOT/build"
DIST="$ROOT/dist"

rm -rf "$BUILD" "$DIST"
mkdir -p "$BUILD/$SLUG" "$DIST"

# Export tracked files, honouring export-ignore rules in .gitattributes.
# Falls back to a copy of the working tree when not run inside git.
if git -C "$ROOT" rev-parse --is-inside-work-tree >/dev/null 2>&1 && git -C "$ROOT" rev-parse HEAD >/dev/null 2>&1; then
	git -C "$ROOT" archive --format=tar HEAD | tar -x -C "$BUILD/$SLUG"
else
	echo "Not a git checkout with commits; refusing to guess which files to ship." >&2
	exit 1
fi

# Runtime dependencies only.
cp "$ROOT/composer.json" "$ROOT/composer.lock" "$BUILD/$SLUG/"
composer install --working-dir="$BUILD/$SLUG" --no-dev --no-interaction --no-progress --prefer-dist --optimize-autoloader --classmap-authoritative
rm -f "$BUILD/$SLUG/composer.json" "$BUILD/$SLUG/composer.lock"

# Safety: never ship credentials or development files.
for forbidden in .env auth.json tests phpunit.xml.dist phpcs.xml.dist phpstan.neon.dist .github bin; do
	if [ -e "$BUILD/$SLUG/$forbidden" ]; then
		echo "Refusing to package: $forbidden is present in the build." >&2
		exit 1
	fi
done

(cd "$BUILD" && zip -rq "$DIST/$SLUG.zip" "$SLUG")
echo "Built $DIST/$SLUG.zip"
unzip -l "$DIST/$SLUG.zip" | tail -1
