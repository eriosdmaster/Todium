
#!/usr/bin/env bash
#
# Todium build workflow
# PHP 8.4.27 ZTS + NetherNet (ext-rtc) + Todium.phar
#
# Usage:
#   build-all.sh [build-dir] [threads]

set -Eeuo pipefail

here="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd -P)"
ROOT="$(cd "$here/../.." && pwd -P)"

BUILD_DIR="${1:-$here/.build}"
threads="${2:-$(nproc 2>/dev/null || echo 2)}"

if ! [[ "$threads" =~ ^[0-9]+$ ]] || [ "$threads" -lt 1 ]; then
    echo "[todium-build] ERROR: invalid thread count: $threads" >&2
    exit 1
fi

[ "$threads" -gt 4 ] && threads=4

mkdir -p "$BUILD_DIR"
BUILD_DIR="$(cd "$BUILD_DIR" && pwd -P)"

log() {
    echo "[todium-build] $*"
}

fail() {
    echo "[todium-build] ERROR: $*" >&2
    exit 1
}

start="$(date +%s)"

trap 'status=$?; echo "[todium-build] FAILED at line $LINENO (exit $status)" >&2; exit "$status"' ERR

log "build dir: $BUILD_DIR ($(date))"
log "repository: $ROOT"
log "threads: $threads"

# Step 1: Build tools
log "preparing build tools"

tools_bin="$(bash "$here/build-tools.sh")"

[ -d "$tools_bin" ] || fail "build-tools.sh did not report its bin directory: $tools_bin"

tools_bin="$(cd "$tools_bin" && pwd -P)"

log "tools: $tools_bin"

# Step 2: Build PHP
log "building PHP"

bash "$here/build-php.sh" \
    "$tools_bin" \
    "$BUILD_DIR" \
    "$threads"

scripts="$BUILD_DIR/php-build-scripts"
BUNDLE="$scripts/bin/php7"

[ -d "$BUNDLE" ] || fail "PHP bundle not found: $BUNDLE"
[ -x "$BUNDLE/bin/php" ] || fail "PHP executable not found"

log "PHP bundle ready"

"$BUNDLE/bin/php" -v

# Step 3: Build NetherNet
log "building NetherNet extension"

bash "$here/build-rtc.sh" \
    "$tools_bin" \
    "$BUILD_DIR" \
    "$BUNDLE"

log "NetherNet build completed"

# Step 4: Prepare start.sh permissions
log "checking server startup script"

if [ -f "$ROOT/start.sh" ]; then
    chmod +x "$ROOT/start.sh"
    log "start.sh executable permission enabled"
else
    fail "start.sh not found in repository root: $ROOT"
fi

# Step 5: Build PHAR
log "building Todium.phar"

bash "$here/build-phar.sh" \
    "$BUNDLE" \
    "$BUILD_DIR"

[ -s "$BUILD_DIR/Todium.phar" ] || fail "Todium.phar was not generated"

log "PHAR generated successfully"

# Step 6: Package PHP bundle
log "packaging PHP bundle"

(
    cd "$scripts"

    tar -czf "$BUILD_DIR/todium-php-linux-x86_64.tar.gz" \
        bin/php7
)

[ -s "$BUILD_DIR/todium-php-linux-x86_64.tar.gz" ] \
    || fail "PHP bundle archive was not generated"

# Step 7: Verify PHP and extensions
log "verifying PHP extensions"

for ext_dir in "$BUNDLE"/lib/php/extensions/*; do
    [ -d "$ext_dir" ] || continue

    rtc_flags=()

    if [ -f "$ext_dir/rtc.so" ]; then
        rtc_flags=(-d extension=rtc.so)
    fi

    "$BUNDLE/bin/php" \
        -n \
        -d extension_dir="$ext_dir" \
        "${rtc_flags[@]}" \
        -m || fail "PHP extension verification failed"
done

# Step 8: Verify PHAR archive
log "verifying PHAR archive"

"$BUNDLE/bin/php" -r '
$phar = $argv[1];

if (!is_file($phar)) {
    fwrite(STDERR, "PHAR file missing\n");
    exit(1);
}

try {
    $archive = new Phar($phar);
    echo "PHAR archive valid\n";
    echo "Files: ", count($archive), "\n";
} catch (Throwable $e) {
    fwrite(STDERR, $e->getMessage() . "\n");
    exit(1);
}
' "$BUILD_DIR/Todium.phar"

# Step 9: Checksums
log "generating checksums"

sha256sum \
    "$BUILD_DIR/Todium.phar" \
    "$BUILD_DIR/todium-php-linux-x86_64.tar.gz"

# Step 10: Summary
elapsed=$(( ($(date +%s) - start) / 60 ))

log "========================================"
log "TODIUM BUILD COMPLETED"
log "========================================"
log "PHP: $("$BUNDLE/bin/php" -r 'echo PHP_VERSION;')"
log "PHAR: $BUILD_DIR/Todium.phar"
log "PHP bundle: $BUILD_DIR/todium-php-linux-x86_64.tar.gz"
log "Elapsed: $elapsed minutes"
