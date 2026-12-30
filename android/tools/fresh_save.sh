#!/bin/bash
# Makes the save a new player starts with, on this computer, the way the app does it on the phone. pack_game.py reads the roads from it.
# Usage: fresh_save.sh <repo folder> <out.sqlite> [php]     (php needs pdo_sqlite, gd and mbstring)
set -euo pipefail
R=$(realpath "$1"); OUT=$2; PHP=${3:-php}; D=$(mktemp -d); trap 'rm -rf "$D"' EXIT
mkdir -p "$D"/{app/game/assets,save/data,save/uploads,cache/{sessions,tmp,opcache}}
tar -C "$R/game" --exclude=./data --exclude=./uploads --exclude=./config.php --exclude=./assets/img -cf - . | tar -C "$D/app/game" -xf -
ln -s "$R/game/assets/img" "$D/app/game/assets/img"
ln -s "$D/save/data" "$D/app/game/data"; ln -s "$D/save/uploads" "$D/app/game/uploads"; ln -s "$D/save/config.php" "$D/app/game/config.php"
cp -r "$R/android/server" "$D/app/server"
sed "s#@DIR@#$D#; s#@CACHE@#$D/cache#" "$R/android/server/php.ini" > "$D/php.ini"
"$PHP" -c "$D/php.ini" "$D/app/server/first_run.php" "$D/app/game" || { cat "$D/save/php-log.txt" 2>/dev/null; exit 1; }
# the first pages a player opens still add places (world_v2_boot), so open the save until its roads stay the same
roads() { "$PHP" -r '$d = new PDO("sqlite:" . $argv[1]); echo $d->query("SELECT COUNT(*) || \" roads, ids up to \" || MAX(id) FROM routes")->fetchColumn();' "$D/save/data/game.sqlite"; }
was=
for _ in 1 2 3 4 5; do
  "$PHP" -c "$D/php.ini" "$D/app/server/save_tool.php" open "$D/app/game" || exit 1
  now=$(roads); echo "$now"; [ "$now" = "$was" ] && break; was=$now
done
[ "$now" = "$was" ] || { echo "the roads never settle"; exit 1; }
cp "$D/save/data/game.sqlite" "$OUT"
