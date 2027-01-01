#!/usr/bin/env bash
#
# Todium build workflow, step 4: the phar.
#
# Builds Todium.phar with the freshly compiled PHP binary, from a clean copy of the source tree (the
# production install has no dev dependencies and its own vendor). The phar step is exactly what
# `composer make-server` does in a release checkout: a no-dev, classmap-authoritative install, then
# build/server-phar.php — run here with the binary the phar will ship next to.
#
# Usage: build-phar.sh <php-bundle-dir> <build-dir> [source-dir]
#   php-bundle-dir: the bin/php7 directory produced by build-php.sh
#   build-dir: the same build dir as the other steps; the phar lands in it
#   source-dir: the Todium checkout to build from (default: this script's repository)
set -euo pipefail

BUNDLE="${1:?usage: build-phar.sh <php-bundle-dir> <build-dir> [source-dir]}"
BUILD_DIR="${2:?usage: build-phar.sh <php-bundle-dir> <build-dir> [source-dir]}"
SOURCE="${3:-"$(cd "$(dirname "$0")/../.." && pwd -P)"}"
BUNDLE="$(cd "$BUNDLE" && pwd -P)"
mkdir -p "$BUILD_DIR"
BUILD_DIR="$(cd "$BUILD_DIR" && pwd -P)"
SOURCE="$(cd "$SOURCE" && pwd -P)"

php="$BUNDLE/bin/php"
[ -x "$php" ] || { echo "missing $php (run build-php.sh first)" >&2; exit 1; }

log() { echo "[todium-build:phar] $*"; }

# the phar build needs Composer; download it once per build dir if it is not around
composer="$BUILD_DIR/composer.phar"
if [ ! -f "$composer" ]; then
	log "downloading Composer"
	curl --fail --location --silent --show-error --output "$composer" https://getcomposer.org/composer-stable.phar
fi

# stage a clean tree: tracked files only, so nothing local leaks into the phar
stage="$BUILD_DIR/phar-stage"
rm -rf "$stage"
mkdir -p "$stage"
log "staging the source tree"
git -C "$SOURCE" archive --format=tar HEAD | tar -x -C "$stage"

if [ ! -f "$stage/build/server-phar.php" ]; then
	echo "the staged tree has no build/server-phar.php; is the source dir a Todium checkout?" >&2
	exit 1
fi

log "installing production dependencies"
"$php" -n -dphar.readonly=0 "$composer" install \
	--no-dev --classmap-authoritative --ignore-platform-reqs \
	--working-dir="$stage" --quiet

log "building the phar"
# the staged tree has no .git (it comes from git archive), so the phar script cannot detect the hash
# itself; pass the state of the actual checkout, the same way Git::getRepositoryStatePretty computes it
git_hash="$(git -C "$SOURCE" rev-parse --short=10 HEAD)"
if [ -n "$(git -C "$SOURCE" status --porcelain)" ]; then
	git_hash="$git_hash-dirty"
fi
(
	cd "$stage"
	"$php" -n -dphar.readonly=0 build/server-phar.php --git="$git_hash"
) > "$BUILD_DIR/phar-build.log" 2>&1 || {
	echo "the phar build failed; the last lines of the log:" >&2
	tail -30 "$BUILD_DIR/phar-build.log" >&2 || true
	exit 1
}

mv "$stage/Todium.phar" "$BUILD_DIR/Todium.phar"

log "verifying the phar boots"
# assemble the release layout — the phar, the launcher and the PHP bundle side by side, exactly what
# the two workflow artifacts make on a user's machine — and boot it through the launcher, so the run
# covers the wiring that loads rtc from the bundle
launcher="$BUILD_DIR/phar-smoke-launcher"
data="$BUILD_DIR/phar-smoke"
rm -rf "$launcher" "$data"
mkdir -p "$launcher" "$data/plugins"
cp "$BUILD_DIR/Todium.phar" "$stage/start.sh" "$launcher/"
mkdir -p "$launcher/bin"
cp -a "$BUNDLE" "$launcher/bin/"
printf 'server-port=19132\nmotd=Todium phar smoke test\n' > "$data/server.properties"
# the phar of a source tree is a development build; the default pocketmine.yml refuses those
sed 's/^  enable-dev-builds: false$/  enable-dev-builds: true/' "$stage/resources/pocketmine.yml" > "$data/pocketmine.yml"
(
	cd "$launcher"
	echo stop | timeout 120 ./start.sh --no-wizard --no-log-file --data="$data" --plugins="$data/plugins" \
		> "$BUILD_DIR/phar-smoke.log" 2>&1
) || {
	echo "the phar did not run; the last lines of the log:" >&2
	tail -30 "$BUILD_DIR/phar-smoke.log" >&2 || true
	exit 1
}
grep -q "NetherNet signaling running on" "$BUILD_DIR/phar-smoke.log" \
	|| { echo "the booted phar did not start the NetherNet transport" >&2; exit 1; }
grep -q "Done" "$BUILD_DIR/phar-smoke.log" || { echo "the phar never finished starting" >&2; exit 1; }
rm -rf "$data" "$launcher"

sha256sum "$BUILD_DIR/Todium.phar"
log "Todium.phar ready in $BUILD_DIR"
