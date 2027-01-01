
#!/usr/bin/env bash
#
# Todium build workflow, step 4: the phar.
#
# Builds Todium.phar with the freshly compiled PHP binary.
# Uses production dependencies and verifies the release layout,
# including NetherNet startup.
#
# Usage:
#   build-phar.sh <php-bundle-dir> <build-dir> [source-dir]

set -Eeuo pipefail

BUNDLE="${1:?usage: build-phar.sh <php-bundle-dir> <build-dir> [source-dir]}"
BUILD_DIR="${2:?usage: build-phar.sh <php-bundle-dir> <build-dir> [source-dir]}"
SOURCE="${3:-"$(cd "$(dirname "${BASH_SOURCE[0]}")/../.." && pwd -P)"}"

BUNDLE="$(cd "$BUNDLE" && pwd -P)"

mkdir -p "$BUILD_DIR"
BUILD_DIR="$(cd "$BUILD_DIR" && pwd -P)"
SOURCE="$(cd "$SOURCE" && pwd -P)"

php="$BUNDLE/bin/php"

[ -x "$php" ] || {
    echo "missing $php (run build-php.sh first)" >&2
    exit 1
}

log() {
    echo "[todium-build:phar] $*"
}

fail() {
    echo "[todium-build:phar] ERROR: $*" >&2
    exit 1
}

# 1. Composer
composer="$BUILD_DIR/composer.phar"

if [ ! -s "$composer" ]; then
    log "downloading Composer"

    curl --fail --location --silent --show-error \
        --output "$composer" \
        https://getcomposer.org/composer-stable.phar
fi

# 2. Stage source tree
stage="$BUILD_DIR/phar-stage"

rm -rf "$stage"
mkdir -p "$stage"

log "staging the source tree"

git -C "$SOURCE" archive --format=tar HEAD | tar -x -C "$stage"

[ -f "$stage/build/server-phar.php" ] || fail \
    "the staged tree has no build/server-phar.php"

[ -f "$stage/start.sh" ] || fail \
    "the staged tree has no start.sh"

# 3. Fix staged launcher permission
chmod +x "$stage/start.sh"

log "start.sh permission fixed"

# 4. Production dependencies
log "installing production dependencies"

"$php" -n -dphar.readonly=0 "$composer" install \
    --no-dev \
    --classmap-authoritative \
    --ignore-platform-reqs \
    --working-dir="$stage" \
    --quiet

# 5. Build PHAR
log "building the phar"

git_hash="$(git -C "$SOURCE" rev-parse --short=10 HEAD)"

if [ -n "$(git -C "$SOURCE" status --porcelain)" ]; then
    git_hash="$git_hash-dirty"
fi

(
    cd "$stage"

    "$php" -n -dphar.readonly=0 \
        build/server-phar.php \
        --git="$git_hash"
) > "$BUILD_DIR/phar-build.log" 2>&1 || {
    echo "the phar build failed; the last lines of the log:" >&2
    tail -30 "$BUILD_DIR/phar-build.log" >&2 || true
    exit 1
}

[ -s "$stage/Todium.phar" ] || fail \
    "build/server-phar.php did not generate Todium.phar"

mv "$stage/Todium.phar" "$BUILD_DIR/Todium.phar"

log "PHAR generated successfully"

# 6. Prepare release smoke test
log "preparing release smoke test"

launcher="$BUILD_DIR/phar-smoke-launcher"
data="$BUILD_DIR/phar-smoke"

rm -rf "$launcher" "$data"

mkdir -p "$launcher" "$data/plugins"

cp "$BUILD_DIR/Todium.phar" "$launcher/"
cp "$stage/start.sh" "$launcher/start.sh"

# Ensure the copied launcher is executable
chmod +x "$launcher/start.sh"

# Include the complete PHP bundle
mkdir -p "$launcher/bin"

cp -a "$BUNDLE" "$launcher/bin/"

# 7. Smoke test configuration
printf 'server-port=19132\nmotd=Todium phar smoke test\n' \
    > "$data/server.properties"

sed \
    's/^  enable-dev-builds: false$/  enable-dev-builds: true/' \
    "$stage/resources/pocketmine.yml" \
    > "$data/pocketmine.yml"

# 8. Boot PHAR through Bash
log "verifying the phar boots"

(
    cd "$launcher"

    printf 'stop\n' | timeout 120 bash ./start.sh \
        --no-wizard \
        --no-log-file \
        --data="$data" \
        --plugins="$data/plugins" \
        > "$BUILD_DIR/phar-smoke.log" 2>&1
) || {
    echo "the phar did not run; the last lines of the log:" >&2
    tail -30 "$BUILD_DIR/phar-smoke.log" >&2 || true
    exit 1
}

# 9. Verify NetherNet
log "checking NetherNet startup"

if ! grep -q "NetherNet signaling running on" \
    "$BUILD_DIR/phar-smoke.log"; then

    echo "the booted phar did not start the NetherNet transport" >&2
    tail -30 "$BUILD_DIR/phar-smoke.log" >&2 || true
    exit 1
fi

# 10. Verify server startup
if ! grep -q "Done" "$BUILD_DIR/phar-smoke.log"; then
    echo "the phar never finished starting" >&2
    tail -30 "$BUILD_DIR/phar-smoke.log" >&2 || true
    exit 1
fi

log "PHAR boot test passed"
log "NetherNet startup test passed"

# 11. Cleanup
rm -rf "$data" "$launcher"

# 12. Checksums
log "generating PHAR checksum"

sha256sum "$BUILD_DIR/Todium.phar"

log "Todium.phar ready in $BUILD_DIR"
