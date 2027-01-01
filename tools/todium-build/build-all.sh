
#!/usr/bin/env bash
set -Eeuo pipefail

here="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd -P)"
BUILD_DIR="${1:-$here/.build}"
threads="${2:-$(nproc 2>/dev/null || echo 2)}"

[[ "$threads" =~ ^[0-9]+$ ]] || {
    echo "Invalid thread count: $threads" >&2
    exit 1
}

(( threads > 4 )) && threads=4
(( threads < 1 )) && threads=1

mkdir -p "$BUILD_DIR"
BUILD_DIR="$(cd "$BUILD_DIR" && pwd -P)"

log() {
    echo "[todium-build] $*"
}

start="$(date +%s)"

log "build dir: $BUILD_DIR"
log "threads: $threads"

# 1. Build tools
log "preparing build tools"

tools_bin="$(bash "$here/build-tools.sh")"
tools_bin="$(cd "$tools_bin" && pwd -P)"

log "tools: $tools_bin"

# 2. PHP
scripts="$BUILD_DIR/php-build-scripts"
BUNDLE="$scripts/bin/php7"
PHP="$BUNDLE/bin/php"

if [ -x "$PHP" ] && "$PHP" -v >/dev/null 2>&1; then
    log "PHP already compiled; reusing existing binary"
    "$PHP" -v
else
    log "building PHP"

    bash "$here/build-php.sh" \
        "$tools_bin" \
        "$BUILD_DIR" \
        "$threads"
fi

[ -x "$PHP" ] || {
    echo "PHP binary missing: $PHP" >&2
    exit 1
}

# 3. NetherNet
rtc_file="$(
    find "$BUNDLE/lib/php/extensions" \
        -type f -name rtc.so -print -quit 2>/dev/null || true
)"

if [ -n "$rtc_file" ]; then
    log "NetherNet already compiled; reusing $rtc_file"
else
    log "building NetherNet"

    bash "$here/build-rtc.sh" \
        "$tools_bin" \
        "$BUILD_DIR" \
        "$BUNDLE"
fi

rtc_file="$(
    find "$BUNDLE/lib/php/extensions" \
        -type f -name rtc.so -print -quit 2>/dev/null || true
)"

[ -n "$rtc_file" ] || {
    echo "NetherNet extension rtc.so not found" >&2
    exit 1
}

log "NetherNet ready: $rtc_file"

# 4. PHAR
log "building Todium.phar"

bash "$here/build-phar.sh" "$BUNDLE" "$BUILD_DIR"

[ -s "$BUILD_DIR/Todium.phar" ] || {
    echo "Todium.phar was not generated" >&2
    exit 1
}

# 5. PHP bundle
archive="$BUILD_DIR/todium-php-linux-x86_64.tar.gz"

log "packaging PHP bundle"

(
    cd "$scripts"
    tar -czf "$archive" bin/php7
)

# 6. Verification
log "verifying PHP"

"$PHP" -v

log "verifying NetherNet"

ext_dir="$(dirname "$rtc_file")"

"$PHP" -n \
    -d extension_dir="$ext_dir" \
    -d extension=rtc.so \
    -m

log "generating checksums"

sha256sum \
    "$BUILD_DIR/Todium.phar" \
    "$archive"

elapsed=$(( ($(date +%s) - start) / 60 ))

log "======================================"
log "TODIUM BUILD COMPLETED"
log "======================================"
log "PHAR: $BUILD_DIR/Todium.phar"
log "PHP: $archive"
log "Elapsed: $elapsed minutes"
