#!/usr/bin/env bash
#
# Todium build workflow, step 3: the NetherNet extension.
#
# Builds ext-rtc (Amber-PM, MIT) with its locked libdatachannel backend, using Amber's own build script
# unmodified, against the PHP binary from build-php.sh. Because both link the same OpenSSL 3.5.5, the
# process ends up with one libssl/libcrypto. The extension and its backend are then placed inside the
# PHP bundle with an RPATH relative to the bundle.
#
# The ini is left exactly as pmmp ships it. The extension_dir compiled into the PHP binary is the build
# machine's (that is true of the official pmmp binaries too — their opcache line only works where they
# were built), and an ini extension_dir is either absolute (breaks once the bundle moves) or relative
# (PHP resolves it against the process CWD, so it depends on where the server is started from). The
# launcher (start.sh) points the binary at the extension directory sitting next to it instead.
#
# Usage: build-rtc.sh <tools-bin-dir> <build-dir> <php-bundle-dir>
#   tools-bin-dir: the PATH directory from build-tools.sh (needs ninja and cmake)
#   build-dir: the same build dir as build-php.sh
#   php-bundle-dir: the bin/php7 directory produced by build-php.sh
set -euo pipefail

TOOLS_BIN="${1:?usage: build-rtc.sh <tools-bin-dir> <build-dir> <php-bundle-dir>}"
BUILD_DIR="${2:?usage: build-rtc.sh <tools-bin-dir> <build-dir> <php-bundle-dir>}"
BUNDLE="${3:?usage: build-rtc.sh <tools-bin-dir> <build-dir> <php-bundle-dir>}"
TOOLS_BIN="$(cd "$TOOLS_BIN" && pwd -P)"
BUILD_DIR="$(cd "$BUILD_DIR" && pwd -P)"
BUNDLE="$(cd "$BUNDLE" && pwd -P)"

export PATH="$TOOLS_BIN:$PATH"
export LC_ALL=C

log() { echo "[todium-build:rtc] $*"; }

RTC_COMMIT=e2257cbde3037566394e7450380c7fedba66b12c #the ext-rtc revision this workflow was validated with
rtc="$BUILD_DIR/ext-rtc"
if [ ! -d "$rtc" ]; then
	log "cloning Amber-PM/ext-rtc at $RTC_COMMIT"
	git clone --quiet https://github.com/Amber-PM/ext-rtc "$rtc"
fi
git -C "$rtc" checkout --quiet --detach "$RTC_COMMIT"
git -C "$rtc" diff --quiet && git -C "$rtc" diff --cached --quiet

php="$BUNDLE/bin/php"
php_config="$BUNDLE/bin/php-config"
phpize="$BUNDLE/bin/phpize"
for f in "$php" "$php_config" "$phpize"; do
	[ -x "$f" ] || { echo "missing $f (run build-php.sh first)" >&2; exit 1; }
done

# Amber's build script requires exactly the OpenSSL 3.5.5 development library, and the PHP bundle carries
# it (build-php.sh pinned it); PKG_CONFIG_PATH makes it visible to pkg-config.
export PKG_CONFIG_PATH="$BUNDLE/lib/pkgconfig${PKG_CONFIG_PATH:+:$PKG_CONFIG_PATH}"
openssl_version="$(pkg-config --modversion openssl)"
[ "$openssl_version" = "3.5.5" ] || {
	echo "the PHP bundle carries OpenSSL $openssl_version, but the ext-rtc build requires 3.5.5" >&2
	exit 1
}

build_dir="$rtc/.build/todium"
if [ ! -f "$build_dir/extension/modules/rtc.so" ]; then
	log "compiling the extension and its libdatachannel backend (the log is in $BUILD_DIR/rtc-build.log)"
	(
		cd "$rtc"
		bash ./scripts/build-linux.sh \
			--php "$php" \
			--php-config "$php_config" \
			--phpize "$phpize" \
			--build-dir "$build_dir" \
	) > "$BUILD_DIR/rtc-build.log" 2>&1 || {
		echo "the ext-rtc build failed; the last lines of the log:" >&2
		tail -30 "$BUILD_DIR/rtc-build.log" >&2 || true
		exit 1
	}
fi

module="$build_dir/extension/modules/rtc.so"
prefix="$build_dir/install"

log "placing the extension inside the PHP bundle"
ext_dir="$("$php" -n -r 'echo ini_get("extension_dir");')"
case "$ext_dir" in
	/*) ;; #an absolute default survives a moving bundle; use it as-is
	*) ext_dir="$BUNDLE/$ext_dir" ;;
esac
mkdir -p "$ext_dir" "$BUNDLE/lib"

# the backend goes to the bundle lib dir; rtc.so finds it (and libssl, libcrypto, libstdc++) via a
# relative RPATH, exactly like the Amber-PM binaries lay it out
cp -P "$prefix"/lib/libdatachannel.so* "$BUNDLE/lib/"
cp "$module" "$ext_dir/rtc.so"
patchelf --set-rpath '$ORIGIN/../../../' "$ext_dir/rtc.so"
# Amber's licenses, lock file and patches for the backend, kept with the binary (license compliance)
mkdir -p "$BUNDLE/share"
cp -R "$prefix/share/rtc" "$BUNDLE/share/rtc"

# libstdc++ normally lives on every system that can run the compiler that built this, but shipping it
# makes the bundle self-contained; the RPATH above already prefers the bundle copy
stdc="$(gcc -print-file-name=libstdc++.so.6)"
case "$stdc" in
	/*) cp "$stdc" "$BUNDLE/lib/libstdc++.so.6" ;;
esac

log "verifying the assembled bundle"
"$php" -n -d extension_dir="$ext_dir" -d extension=rtc.so --ri rtc > /dev/null
resolved="$(ldd "$ext_dir/rtc.so" | awk '$1 == "libdatachannel.so.0.24" {print $3}')"
[ -n "$resolved" ] && [ "$(realpath "$resolved")" = "$(realpath "$BUNDLE/lib/libdatachannel.so.0.24")" ] \
	|| { echo "rtc.so does not load the bundle's libdatachannel" >&2; exit 1; }

log "rtc ready in $ext_dir"
