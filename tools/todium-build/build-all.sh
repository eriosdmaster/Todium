#!/usr/bin/env bash
#
# Todium build workflow: compiles the PHP binary (with the NetherNet extension) and the Todium phar.
#
#     build-tools.sh   bison, libtool, ninja, patchelf, re2c — only where they are missing
#     build-php.sh     PHP 8.4.27 ZTS via pmmp's build scripts, OpenSSL pinned to 3.5.5
#     build-rtc.sh     ext-rtc + libdatachannel, placed inside the PHP bundle
#     build-phar.sh    Todium.phar, built and smoke-tested with that binary
#
# Usage: build-all.sh [build-dir] [threads]
#   build-dir: working directory (default: a todium-build/ subdirectory); needs a few GB of disk
#   threads:   parallel jobs for the compilers (default: the number of CPUs, capped at 4)
#
# The results land in <build-dir>:
#   Todium.phar                     the server phar
#   todium-php-linux-x86_64.tar.gz  the PHP binary bundle (bin/php7 with lib, extensions, ini, rtc)
set -euo pipefail

here="$(cd "$(dirname "$0")" && pwd -P)"
BUILD_DIR="${1:-$here/.build}"
threads="${2:-$(nproc 2>/dev/null || echo 2)}"
[ "$threads" -gt 4 ] && threads=4
mkdir -p "$BUILD_DIR"
BUILD_DIR="$(cd "$BUILD_DIR" && pwd -P)"

log() { echo "[todium-build] $*"; }
start="$(date +%s)"

log "build dir: $BUILD_DIR ($(date))"

# step 1: the tools this machine is missing (skipped wherever the system provides them)
tools_bin="$("$here/build-tools.sh")"
[ -d "$tools_bin" ] || { echo "build-tools.sh did not report its bin directory: $tools_bin" >&2; exit 1; }
log "tools: $tools_bin"

# step 2: the PHP binary
"$here/build-php.sh" "$tools_bin" "$BUILD_DIR" "$threads"
scripts="$BUILD_DIR/php-build-scripts"
BUNDLE="$scripts/bin/php7"

# step 3: the NetherNet extension
"$here/build-rtc.sh" "$tools_bin" "$BUILD_DIR" "$BUNDLE"

# step 4: the phar
"$here/build-phar.sh" "$BUNDLE" "$BUILD_DIR"

# package the binary bundle the way PocketMine distributes PHP: the tar carries bin/php7, so
# unpacking it next to the phar and start.sh gives the release layout start.sh expects
log "packaging the PHP bundle"
(
	cd "$BUNDLE/../.." #php-build-scripts/
	tar -czf "$BUILD_DIR/todium-php-linux-x86_64.tar.gz" bin/php7
)

log "summary"
sha256sum "$BUILD_DIR/Todium.phar" "$BUILD_DIR/todium-php-linux-x86_64.tar.gz"
for ext_dir in "$BUNDLE"/lib/php/extensions/*; do
	rtc_flags=()
	[ -f "$ext_dir/rtc.so" ] && rtc_flags=(-d extension=rtc.so)
	"$BUNDLE/bin/php" -n -d extension_dir="$ext_dir" "${rtc_flags[@]}" -m | tr '\n' ' ' || true
done
echo
log "done in $(( ($(date +%s) - start) / 60 )) minutes: $BUILD_DIR/Todium.phar, $BUILD_DIR/todium-php-linux-x86_64.tar.gz"
