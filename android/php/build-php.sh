#!/bin/bash
# Builds the PHP command line program for Android from the official source code.
# Usage: build-php.sh <abi: arm64-v8a | x86_64> <output folder>     Needs ANDROID_NDK_HOME.
# Every download is pinned to a version and a SHA-256.
set -euo pipefail
ABI=$1; OUT=$(mkdir -p "$2" && cd "$2" && pwd)
API=28
PHP_V=8.5.14;    PHP_SHA=1aa2b57cb65747377cb76c54c21780b6fb5b1906af431f8e2812e5ab3435e17e
SQLITE_SHA=1d9c4569215c99f8e8e1c4a8aa405a89105de45bb1ce010a6bfba9dfa74049e8
PNG_SHA=d80dd2a38a37f803cb9b6ac7b14bd6e74ddc3b654780a8380bdf93523fdb4389
WEBP_SHA=e4ab7009bf0629fd11982d4c2aa83964cf244cffba7347ecd39019a9e38c4564
ONIG_SHA=2a5cfc5ae259e4e97f86b68dfffc152cdaffe94e2060b770cb827238d769fc05
case $ABI in
  arm64-v8a) T=aarch64-linux-android ;;
  x86_64)    T=x86_64-linux-android ;;
  *) echo "unknown abi $ABI"; exit 1 ;;
esac
TC=$ANDROID_NDK_HOME/toolchains/llvm/prebuilt/linux-x86_64/bin
export CC="$TC/$T$API-clang" CXX="$TC/$T$API-clang++" AR="$TC/llvm-ar" RANLIB="$TC/llvm-ranlib" STRIP="$TC/llvm-strip" NM="$TC/llvm-nm" LD="$TC/ld"
export CFLAGS="-O2 -fPIC" CXXFLAGS="-O2 -fPIC"
W=${WORK_DIR:-$(mktemp -d)}/$ABI; mkdir -p "$W"; cd "$W"
PFX=$W/prefix; mkdir -p "$PFX"
export PKG_CONFIG_LIBDIR="$PFX/lib/pkgconfig" PKG_CONFIG_PATH= CPPFLAGS="-I$PFX/include" LDFLAGS="-L$PFX/lib -Wl,-z,max-page-size=16384"
mkdir -p "$PFX/lib/pkgconfig"
J=$(nproc)

get() {   # name sha url
  [ -f "$1.tar" ] || curl -fsSL --retry 3 -o "$1.tar" "$3"
  echo "$2  $1.tar" | sha256sum -c -
  mkdir -p "$1"; tar -xf "$1.tar" -C "$1" --strip-components=1
}
# Android's own zlib is part of the system: it only lacks a pkg-config file
printf 'Name: zlib\nDescription: zlib\nVersion: 1.3.1\nLibs: -lz\nCflags:\n' > "$PFX/lib/pkgconfig/zlib.pc"

get sqlite $SQLITE_SHA https://www.sqlite.org/2026/sqlite-autoconf-3550000.tar.gz
( cd sqlite
  $CC $CFLAGS -DSQLITE_ENABLE_COLUMN_METADATA -DSQLITE_ENABLE_MATH_FUNCTIONS -DSQLITE_OMIT_LOAD_EXTENSION -DSQLITE_THREADSAFE=1 -c sqlite3.c -o sqlite3.o
  $AR rcs "$PFX/lib/libsqlite3.a" sqlite3.o; mkdir -p "$PFX/include"; cp sqlite3.h sqlite3ext.h "$PFX/include/" )
printf 'Name: sqlite3\nDescription: SQLite\nVersion: 3.55.0\nLibs: -L%s/lib -lsqlite3 -lm\nCflags: -I%s/include\n' "$PFX" "$PFX" > "$PFX/lib/pkgconfig/sqlite3.pc"

auto() { ( cd "$1"; shift; ./configure --host=$T --prefix="$PFX" --enable-static --disable-shared "$@" >configure.out 2>&1 || { tail -40 configure.out config.log; exit 1; }; make -j$J >make.out 2>&1 || { tail -60 make.out; exit 1; }; make install >/dev/null ); }
get onig $ONIG_SHA https://github.com/kkos/oniguruma/releases/download/v6.9.10/onig-6.9.10.tar.gz;  auto onig
get png $PNG_SHA https://downloads.sourceforge.net/project/libpng/libpng16/1.6.59/libpng-1.6.59.tar.xz;  auto png --disable-tools
get webp $WEBP_SHA https://storage.googleapis.com/downloads.webmproject.org/releases/webp/libwebp-1.6.0.tar.gz;  auto webp --disable-libwebpdemux --disable-png --disable-jpeg --disable-tiff --disable-gif --disable-gl --disable-sdl

get php $PHP_SHA https://www.php.net/distributions/php-$PHP_V.tar.xz
cd php
export LIBS="-lm"
./configure --host=$T --prefix=/php --disable-all --disable-cgi --disable-phpdbg --enable-cli --disable-opcache-jit --without-pcre-jit \
  --enable-pdo --with-pdo-sqlite --enable-mbstring --enable-session --enable-ctype --enable-filter --enable-tokenizer --enable-fileinfo \
  --with-zlib --enable-gd --with-webp \
  php_cv_shm_mmap_anon=yes php_cv_shm_ipc=no php_cv_shm_mmap_posix=no \
  >configure.out 2>&1 || { tail -40 configure.out; tail -80 config.log; exit 1; }
# Android lacks the raw DNS functions that configure thinks it has (dns_get_record and friends: the game has no use for them)
sed -i -E '/HAVE_(RES_N?SEARCH|RES_NDESTROY|DNS_SEARCH|DN_EXPAND|DN_SKIPNAME) /d' main/php_config.h
echo '#define getdtablesize() ((int)sysconf(_SC_OPEN_MAX))' >>main/php_config.h # not in Android's C library
make -k -j$J cli >make.out 2>&1 || { grep -E 'error:|undefined' make.out | sort -u | head -60; tail -30 make.out; exit 1; }
"$STRIP" -o "$OUT/libphp.so" sapi/cli/php
ls -l "$OUT/libphp.so"; "$TC/llvm-readelf" -d "$OUT/libphp.so" | grep NEEDED
