#!/usr/bin/env bash
#
# Todium build workflow, step 2: the PHP binary.
#
# Compiles PHP 8.4.27 (ZTS, x86_64) with the extension set PocketMine-MP needs, using pmmp's own
# php-build-scripts — the same machinery behind the official PocketMine-MP PHP binaries. Two inputs are
# pinned against the upstream script, both for Todium's NetherNet support:
#
#   1. PHP 8.4.16 -> 8.4.27: the version the ext-rtc build targets, and it carries the 2026-10-21
#      PHP security fixes;
#   2. OpenSSL 3.6.0 -> 3.5.5: the version the ext-rtc (libdatachannel) build is locked to, so the
#      PHP binary and the WebRTC stack end up sharing one libssl/libcrypto instead of two.
#
# Everything is compiled inside $BUILD_DIR; nothing is installed system-wide. The result is the standard
# PocketMine PHP layout: $SCRIPTS_DIR/bin/php7/{bin,lib}.
#
# Usage: build-php.sh <tools-bin-dir> <build-dir> [threads]
#   tools-bin-dir: the PATH directory from build-tools.sh (or any dir with the tools on it)
#   build-dir: where the sources and the result live; needs a few GB of disk
set -euo pipefail

here="$(cd "$(dirname "$0")" && pwd -P)"

TOOLS_BIN="${1:?usage: build-php.sh <tools-bin-dir> <build-dir> [threads]}"
BUILD_DIR="${2:?usage: build-php.sh <tools-bin-dir> <build-dir> [threads]}"
THREADS="${3:-2}"
TOOLS_BIN="$(cd "$TOOLS_BIN" && pwd -P)"
mkdir -p "$BUILD_DIR"
BUILD_DIR="$(cd "$BUILD_DIR" && pwd -P)"

export PATH="$TOOLS_BIN:$PATH"
export LC_ALL=C
# libraries whose configure scripts use libtool macros (curl, at least) need to find them through
# aclocal when libtool lives in a prefix instead of the system
export ACLOCAL_PATH="$(dirname "$TOOLS_BIN")/share/aclocal${ACLOCAL_PATH:+:$ACLOCAL_PATH}"

log() { echo "[todium-build:php] $*"; }

# the exact php-build-scripts revision this workflow was validated with
BUILD_SCRIPTS_COMMIT=3296ff36d9957b97733d71d2774fd6747d04c994

scripts="$BUILD_DIR/php-build-scripts"
if [ ! -d "$scripts" ]; then
	log "cloning pmmp/php-build-scripts at $BUILD_SCRIPTS_COMMIT"
	git clone --quiet https://github.com/pmmp/php-build-scripts "$scripts"
fi
git -C "$scripts" checkout --quiet --detach "$BUILD_SCRIPTS_COMMIT"

# The two pinned deviations from upstream, applied as explicit, checkable edits.
php_pin_old='s/"8\.4\.16"/"8.4.27"/'
ssl_pin_old='s/^OPENSSL_VERSION="3\.6\.0"$/OPENSSL_VERSION="3.5.5"/'
if grep -q '"8\.4\.16"' "$scripts/compile.sh"; then
	log "pinning PHP to 8.4.27 (2026-10-21 security release, the ext-rtc target)"
	sed -i "$php_pin_old" "$scripts/compile.sh"
fi
if grep -q 'OPENSSL_VERSION="3\.6\.0"' "$scripts/compile.sh"; then
	log "pinning OpenSSL to 3.5.5 (the version the ext-rtc build is locked to)"
	sed -i "$ssl_pin_old" "$scripts/compile.sh"
fi
grep -q '"8\.4\.27"' "$scripts/compile.sh" || { echo "PHP version pin did not apply" >&2; exit 1; }
grep -q 'OPENSSL_VERSION="3\.5\.5"' "$scripts/compile.sh" || { echo "OpenSSL pin did not apply" >&2; exit 1; }

BUNDLE="$scripts/bin/php7"
# -n keeps the build tree and the installed headers: the ext-rtc build (build-rtc.sh) compiles against
# them with the bundle's own phpize
if [ ! -x "$BUNDLE/bin/php" ] || [ ! -f "$BUNDLE/include/php/main/php.h" ]; then
	log "compiling (this takes a while; the full log is in $BUILD_DIR/php-install.log)"
	(
		cd "$scripts"
		./compile.sh -t linux64 -j "$THREADS" -P5 -z 8.4 -n \
			-l "$BUILD_DIR/php-libs" \
			-c "$BUILD_DIR/download-cache" \
			> "$BUILD_DIR/php-install.log" 2>&1
	) || {
		echo "the PHP build failed; the last lines of the log:" >&2
		tail -30 "$BUILD_DIR/php-install.log" >&2 || true
		exit 1
	}
fi

# pmmp's compile.sh bakes the build machine's timezone into the ini; it may not even be a valid zone
# identifier (a machine set to HKT bakes "HKT"), which makes every startup warn. UTC is deterministic
# wherever the bundle is built. This runs on every invocation, so an already-built bundle gets it too.
sed -i 's/^date\.timezone=.*/date.timezone=UTC/' "$BUNDLE/bin/php.ini"
grep -q '^date\.timezone=UTC$' "$BUNDLE/bin/php.ini" \
	|| { echo "could not normalize date.timezone in the bundle ini" >&2; exit 1; }

# a build is only a build if it runs and has what Todium needs
php="$BUNDLE/bin/php"
log "verifying the binary"
"$php" -n -r 'exit(PHP_VERSION === "8.4.27" && PHP_ZTS && PHP_INT_SIZE === 8 && !PHP_DEBUG ? 0 : 1);' \
	|| { echo "the binary is not PHP 8.4.27 ZTS x64" >&2; exit 1; }
"$php" -n -r '
$required = ["ctype", "curl", "date", "encoding", "gmp", "hash", "igbinary", "json", "leveldb", "mbstring",
	"openssl", "pcntl", "phar", "pmmpthread", "reflection", "simplexml", "sockets", "spl", "yaml", "zip", "zlib",
	"chunkutils2", "crypto", "morton"];
$missing = [];
foreach($required as $ext){ if(!extension_loaded($ext)){ $missing[] = $ext; } }
if($missing !== []){ fwrite(STDERR, "missing extensions: " . implode(", ", $missing) . "\n"); exit(1); }
' || exit 1
"$php" -n -v | head -1

log "PHP bundle ready: $BUNDLE"
