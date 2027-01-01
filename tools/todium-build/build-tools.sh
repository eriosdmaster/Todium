#!/usr/bin/env bash
#
# Todium build workflow, step 1: the missing build tools.
#
# The PHP build (pmmp/php-build-scripts) needs bison, re2c and libtool; the NetherNet extension build
# (Amber-PM/ext-rtc) needs ninja and this workflow needs patchelf to place the extension in the binary
# bundle. This script builds all of them into tools/todium-build/.tools so nothing has to be installed
# system-wide (this sandbox has no root), and prints the tools bin directory on success.
#
# On a machine where the tools already exist (a CI runner with apt, for example), skip this script:
# the other steps only need the tools on PATH.
set -euo pipefail

here="$(cd "$(dirname "$0")" && pwd -P)"
tools="$here/.tools"
src="$here/.sources"
mkdir -p "$tools/bin" "$src"

# logs go to stderr: build-all.sh captures this script's stdout to get the tools bin directory
log() { echo "[todium-build:tools] $*" >&2; }
need() { command -v "$1" >/dev/null 2>&1 || { echo "missing prerequisite: $1" >&2; exit 1; } }
need curl; need gcc; need make

# Every archive is pinned to the SHA-256 it had when this workflow was written; the build is only
# reproducible when the inputs are. ftp.gnu.org is unreachable from some networks, so the GNU tarballs
# name several mirrors in order.
fetch() { # fetch <sha256> <name> <url> [more urls...]
	local sha="$1" name="$2"
	shift 2
	local archive="$src/$name" url
	if [ ! -f "$archive" ]; then
		for url in "$@"; do
			log "downloading $name"
			curl --fail --location --retry 1 --connect-timeout 20 --silent --show-error --output "$archive" "$url" && break
			rm -f "$archive"
		done
	fi
	[ -f "$archive" ] || { echo "could not download $name" >&2; exit 1; }
	echo "$sha  $archive" | sha256sum --check --status || {
		rm -f "$archive"
		echo "SHA-256 mismatch for $name" >&2
		exit 1
	}
}

# ---------------------------------------------------------------------------
# bison (the PHP build regenerates its parser with it)
# ---------------------------------------------------------------------------
BISON_VERSION=3.8.2
BISON_SHA256=06c9e13bdf7eb24d4ceb6b59205a4f67c2c7e7213119644430fe82fbd14a0abb
if ! command -v bison >/dev/null 2>&1 && [ ! -x "$tools/bin/bison" ]; then
	fetch "$BISON_SHA256" "bison-$BISON_VERSION.tar.gz" \
		"https://mirror.csclub.uwaterloo.ca/gnu/bison/bison-$BISON_VERSION.tar.gz" \
		"https://ftpmirror.gnu.org/bison/bison-$BISON_VERSION.tar.gz"
	log "building bison $BISON_VERSION"
	tar -xzf "$src/bison-$BISON_VERSION.tar.gz" -C "$src"
	(
		cd "$src/bison-$BISON_VERSION"
		./configure --prefix="$tools" --quiet > /dev/null
		make -j2 > /dev/null 2>&1
		make install > /dev/null
	)
fi

# ---------------------------------------------------------------------------
# GNU libtool (phpize-based extension builds need libtool and libtoolize)
# ---------------------------------------------------------------------------
LIBTOOL_VERSION=2.5.4
LIBTOOL_SHA256=da8ebb2ce4dcf46b90098daf962cffa68f4b4f62ea60f798d0ef12929ede6adf
if ! command -v libtoolize >/dev/null 2>&1 && [ ! -x "$tools/bin/libtoolize" ]; then
	fetch "$LIBTOOL_SHA256" "libtool-$LIBTOOL_VERSION.tar.gz" \
		"https://mirror.csclub.uwaterloo.ca/gnu/libtool/libtool-$LIBTOOL_VERSION.tar.gz" \
		"https://ftpmirror.gnu.org/libtool/libtool-$LIBTOOL_VERSION.tar.gz"
	log "building libtool $LIBTOOL_VERSION"
	tar -xzf "$src/libtool-$LIBTOOL_VERSION.tar.gz" -C "$src"
	(
		cd "$src/libtool-$LIBTOOL_VERSION"
		./configure --prefix="$tools" --quiet > /dev/null
		make -j2 > /dev/null 2>&1
		make install > /dev/null
	)
fi

# ---------------------------------------------------------------------------
# ninja (the ext-rtc backend build runs cmake with the Ninja generator)
# ---------------------------------------------------------------------------
NINJA_VERSION=1.12.1
NINJA_SHA256=821bdff48a3f683bc4bb3b6f0b5fe7b2d647cf65d52aeb63328c91a6c6df285a
if ! command -v ninja >/dev/null 2>&1 && [ ! -x "$tools/bin/ninja" ]; then
	fetch "$NINJA_SHA256" "ninja-$NINJA_VERSION.tar.gz" \
		"https://github.com/ninja-build/ninja/archive/refs/tags/v$NINJA_VERSION.tar.gz"
	log "building ninja $NINJA_VERSION"
	tar -xzf "$src/ninja-$NINJA_VERSION.tar.gz" -C "$src"
	(
		cd "$src/ninja-$NINJA_VERSION"
		./configure.py --bootstrap > /dev/null
		cp ninja "$tools/bin/ninja"
	)
fi

# ---------------------------------------------------------------------------
# patchelf (rewrites the RPATH of rtc.so so the binary bundle carries its own libraries)
# ---------------------------------------------------------------------------
PATCHELF_VERSION=0.18.0
PATCHELF_SHA256=64de10e4c6b8b8379db7e87f58030f336ea747c0515f381132e810dbf84a86e7
if ! command -v patchelf >/dev/null 2>&1 && [ ! -x "$tools/bin/patchelf" ]; then
	fetch "$PATCHELF_SHA256" "patchelf-$PATCHELF_VERSION.tar.gz" \
		"https://github.com/NixOS/patchelf/releases/download/$PATCHELF_VERSION/patchelf-$PATCHELF_VERSION.tar.gz"
	log "building patchelf $PATCHELF_VERSION"
	tar -xzf "$src/patchelf-$PATCHELF_VERSION.tar.gz" -C "$src"
	(
		cd "$src/patchelf-$PATCHELF_VERSION"
		./configure --prefix="$tools" --quiet > /dev/null
		make -j2 > /dev/null 2>&1
		make install > /dev/null
	)
fi

# ---------------------------------------------------------------------------
# re2c — this one is NOT built here: Amber-PM pins the exact re2c package the ext-rtc build was
# validated with, and ships the pin in the ext-rtc repository. Their script downloads and verifies it,
# so run it once; the .tools/bin directory takes the result.
# ---------------------------------------------------------------------------
RTC_PINNED_COMMIT=e2257cbde3037566394e7450380c7fedba66b12c
rtc="$src/ext-rtc"
if [ ! -d "$rtc" ]; then
	log "cloning Amber-PM/ext-rtc at $RTC_PINNED_COMMIT (also used by build-rtc.sh)"
	git clone --quiet https://github.com/Amber-PM/ext-rtc "$rtc"
fi
git -C "$rtc" checkout --quiet --detach "$RTC_PINNED_COMMIT"
if [ ! -x "$tools/bin/re2c" ]; then
	log "preparing the locked re2c via Amber's script"
	bash "$rtc/scripts/prepare-re2c-linux.sh" > /dev/null
	re2c_bin="$(find "$rtc/.build/re2c/root/usr/bin" -name re2c -type f | head -1)"
	cp "$re2c_bin" "$tools/bin/re2c"
fi

# every later step of the workflow needs these on PATH — from the system or from here
for tool in bison re2c libtool libtoolize ninja patchelf; do
	command -v "$tool" >/dev/null 2>&1 || [ -x "$tools/bin/$tool" ] \
		|| { echo "tool $tool is neither on the system nor was it produced" >&2; exit 1; }
done

log "tools ready in $tools/bin"
echo "$tools/bin"
