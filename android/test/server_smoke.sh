#!/bin/bash
# Runs the packed game with a PHP on this computer, the way the app does: unpack, first start, server, sign-in, token.
# Usage: server_smoke.sh <game.zip> [php]
set -euo pipefail
ZIP=$(realpath "$1"); PHP=${2:-php}; SRV=$(cd "$(dirname "$0")/../server" && pwd); PORT=${PORT:-8791}
D=$(mktemp -d); mkdir -p "$D"/{app,save/data,save/uploads,cache/{sessions,tmp,opcache}}
unzip -q "$ZIP" -d "$D/app"
ln -s "$D/save/data" "$D/app/game/data"; ln -s "$D/save/uploads" "$D/app/game/uploads"; ln -s "$D/save/config.php" "$D/app/game/config.php"
sed "s#@DIR@#$D#; s#@CACHE@#$D/cache#" "$SRV/php.ini" > "$D/php.ini"
time "$PHP" -c "$D/php.ini" "$D/app/server/first_run.php" "$D/app/game"
export GV_TOKEN=abc123 GV_TIMES="$D/save/times.txt"
"$PHP" -c "$D/php.ini" -S 127.0.0.1:$PORT -t "$D/app/game" "$D/app/server/router.php" >"$D/srv.log" 2>&1 & S=$!
trap 'kill $S' EXIT; sleep 1
B=http://127.0.0.1:$PORT; fail=0
want() { [ "$2" = "$3" ] && echo "ok   $1" || { echo "FAIL $1: got $2, want $3"; fail=1; }; }
code() { curl -s -o /dev/null -w '%{http_code}' "$@"; }
want "no token" "$(code $B/index.php)" 403
want "wrong token" "$(code -b gvapp=nope $B/index.php)" 403
for p in config.php install.php data/game.sqlite includes/db.php; do want "blocked $p" "$(code -b gvapp=abc123 $B/$p)" 403; done
printf '127.0.0.1\tFALSE\t/\tFALSE\t0\tgvapp\tabc123\n' > "$D/ck"
want "enter goes to the welcome flow" "$(curl -sL -c "$D/ck" -b "$D/ck" -o "$D/p.html" -w '%{http_code} %{url_effective}' $B/app-enter)" "200 $B/welcome.php"
want "login page signs in again" "$(curl -sL -c "$D/ck" -b "$D/ck" -o /dev/null -w '%{url_effective}' $B/login.php)" "$B/welcome.php"
cat > "$D/gd.php" <<'P'
<?php foreach (['gnome25/front-hat', 'trail/ground/247-1-r'] as $f) echo imagesx(imagecreatefrompng("$argv[1]/assets/img/$f.png")), ';';
P
want "png reader reads the packed art" "$("$PHP" -c "$D/php.ini" "$D/gd.php" "$D/app/game")" "512;960;"
want "no PHP errors" "$(cat "$D/save/php-log.txt" "$D/save/data/error-log.txt" 2>/dev/null | wc -l)" 0
cat "$D/save/php-log.txt" "$D/save/data/error-log.txt" 2>/dev/null | head -20 || true
echo "folder $D"; if [ -n "${KEEP:-}" ]; then echo "$fail" > "$D/result"; echo "serving on $B"; wait $S; fi; exit $fail
