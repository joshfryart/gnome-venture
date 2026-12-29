#!/bin/bash
# Moves a made-up account from a MySQL copy of the website into the app's save, and compares before and after.
# Needs MySQL on 127.0.0.1:3307 (database gv, root, no password), like tests/mwalk43.sh. Usage: port_check.sh <repo folder>
# OLD=<game folder of an earlier version> plays the website on that one. KEEP_SQL=<file> keeps the made-up backup of the played site.
set -euo pipefail
R=$(realpath "$1"); T="$R/android/test"; S="$R/android/server"; W=$(mktemp -d); export TMPDIR="$W"; PORT=${PORT:-8795}; DONE=finished; [ -z "${OLD:-}" ] || DONE=upgraded
B=http://127.0.0.1:$PORT
echo "== a website on MySQL, played a little"
mkdir "$W/site" "$W/save"; cp -r "${OLD:-$R/game}" "$W/site/game"; rm -rf "$W/site/game/data" "$W/site/game/config.php"; mkdir "$W/site/game/data"
bash "$R/tests/mwalk43.sh" "$W/site/game" $PORT "$R/tests/router.php" > "$W/walk.out"; grep -q '^installed' "$W/walk.out"; if grep -E '^\s*FAIL|Fatal' "$W/walk.out"; then exit 1; fi
php -r '(new PDO("mysql:host=127.0.0.1;port=3307;dbname=gv", "root", ""))->exec("UPDATE users SET role = \"admin\" WHERE username = \"sprout\"");'   # the owner's own account runs the site
port() {   # $1 = name of this round
  local n=$1 g="$W/save/$1/game"
  echo "== $n: download the backup through the site's own admin page"
  php -d session.save_path="$W" -S 127.0.0.1:$PORT -t "$W/site/game" "$R/tests/router.php" >"$W/site.log" 2>&1 & local pid=$!
  for _ in $(seq 50); do curl -s -o /dev/null $B/login.php && break; sleep 0.2; done
  rm -f "$W/ck"
  tok() { grep -o 'name="csrf" value="[^"]*"' "$W/p.html" | head -1 | sed 's/.*value="\([^"]*\)".*/\1/'; }
  curl -s -c "$W/ck" -b "$W/ck" $B/login.php -o "$W/p.html"
  curl -s -c "$W/ck" -b "$W/ck" $B/login.php -d csrf="$(tok)" -d username=sprout --data-urlencode 'password=TestPass123!' -o /dev/null
  curl -s -c "$W/ck" -b "$W/ck" $B/admin/tools.php -o "$W/p.html"
  curl -s -c "$W/ck" -b "$W/ck" $B/admin/tools.php -d csrf="$(tok)" -d do=dump -o "$W/$n.sql"
  kill $pid; wait $pid 2>/dev/null || true
  head -1 "$W/$n.sql"; ls -la "$W/$n.sql" | awk '{print $5, "bytes"}'
  echo "== $n: into a new save"
  mkdir -p "$W/save/$n"; cp -r "$R/game" "$g"
  cat > "$W/save/pre.php" <<<"<?php require '$S/prepend.php';"
  local P=(php -d auto_prepend_file="$W/save/pre.php" -d disable_functions=imagecreatefrompng -d error_log="$W/save/$n/php-log.txt" -d log_errors=1)
  "${P[@]}" "$S/first_run.php" "$g"
  "${P[@]}" "$S/import_live.php" tables "$g"
  "${P[@]}" "$S/import_live.php" list "$g" "$W/$n.sql" | tee "$W/$n.list"; echo
  local id; id=$(python3 -c 'import json,sys; print([u["id"] for u in json.load(open(sys.argv[1]))["users"] if u["username"]=="sprout"][0])' "$W/$n.list")
  time "${P[@]}" "$S/import_live.php" load "$g" "$W/$n.sql" "$id" | tee "$W/$n.load" | cut -c1-600
  php "$T/port_compare.php" "$W/site/game" "$g/data/game.sqlite" loaded
  "${P[@]}" "$S/import_live.php" finish "$g" | cut -c1-600
  php "$T/port_compare.php" "$W/site/game" "$g/data/game.sqlite" "$DONE"
  if [ -s "$W/save/$n/php-log.txt" ] || [ -s "$g/data/error-log.txt" ]; then echo "PHP ERRORS"; cat "$W/save/$n/php-log.txt" "$g/data/error-log.txt" 2>/dev/null | head; exit 1; fi
}
port played
echo "== played: open pages with the moved save"
GV_TOKEN=abc GV_TIMES="$W/times" php -d auto_prepend_file="$W/save/pre.php" -d disable_functions=imagecreatefrompng -d session.save_path="$W" -d log_errors=1 -d error_log="$W/save/played/php-log.txt" \
  -S 127.0.0.1:$PORT -t "$W/save/played/game" "$S/router.php" >"$W/app.log" 2>&1 & A=$!
trap 'kill $A 2>/dev/null || true' EXIT; sleep 1
printf '127.0.0.1\tFALSE\t/\tFALSE\t0\tgvapp\tabc\n' > "$W/ck2"
[ "$(curl -sL -c "$W/ck2" -b "$W/ck2" -o "$W/p.html" -w '%{url_effective}' $B/app-enter)" = "$B/gnome.php" ] || { echo "FAIL not signed in as the moved player"; exit 1; }
for p in garden.php inventory.php gnome.php profile.php journey.php town.php world.php adventure.php trek.php jobs.php market.php shop.php kitchen.php crafting.php book.php puzzles.php puzzlepals.php catfish.php pals.php account.php letters.php community.php gotm.php fair.php passport.php admin/index.php admin/tools.php; do
  c=$(curl -sL -c "$W/ck2" -b "$W/ck2" -o "$W/p.html" -w '%{http_code}' $B/$p); [ "$c" = 200 ] || { echo "FAIL $p: $c"; exit 1; }
done
kill $A; echo "27 pages open"
if [ -s "$W/save/played/php-log.txt" ]; then echo "PHP ERRORS"; head "$W/save/played/php-log.txt"; exit 1; fi
echo "== every table filled"
php "$T/port_seed.php" "$W/site/game"
port filled
if [ -n "${KEEP_SQL:-}" ]; then cp "$W/played.sql" "$KEEP_SQL"; fi
echo "PORT CHECK PASSED"
