#!/bin/bash
# A fresh app save on a real server, as the Android app runs it (its own php.ini, prepend and router), for browser suites.
#   . tests/app_serve.sh RUNDIR PORT      sets APP_PID; the page is http://127.0.0.1:PORT/app-enter with the cookie gvapp=abc123 (tests/gv_browser.mjs does that)
_R=$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd); _D=$1; _P=$2
mkdir -p "$_D"/{app/game,app/server,save/data,save/uploads,cache/sessions,cache/tmp,cache/opcache}; _D=$(cd "$_D" && pwd)
tar -C "$_R/game" --exclude=./data --exclude=./uploads --exclude=./config.php --exclude=./assets/img -cf - . | tar -C "$_D/app/game" -xf -
cp -a "$_R/android/server/." "$_D/app/server/"
_I=$_R/game/assets/img; [ -f "$_I/ph/tomato.png" ] || _I=$(dirname "$_R")/game/assets/img   # the second is gvtest's
ln -s "$_I" "$_D/app/game/assets/img"
ln -s "$_D/save/data" "$_D/app/game/data"; ln -s "$_D/save/uploads" "$_D/app/game/uploads"; ln -s "$_D/save/config.php" "$_D/app/game/config.php"
sed "s#@DIR@#$_D#; s#@CACHE@#$_D/cache#" "$_R/android/server/php.ini" >"$_D/php.ini"
php -c "$_D/php.ini" "$_D/app/server/first_run.php" "$_D/app/game" || echo "FAIL first_run.php"
export GV_TOKEN=abc123 GV_TIMES="$_D/save/times.txt"
PHP_CLI_SERVER_WORKERS=2 php -c "$_D/php.ini" -S "127.0.0.1:$_P" -t "$_D/app/game" "$_D/app/server/router.php" >"$_D/srv.log" 2>&1 & APP_PID=$!
for _ in $(seq 50); do curl -s -o /dev/null "http://127.0.0.1:$_P/" && break; sleep 0.1; done
