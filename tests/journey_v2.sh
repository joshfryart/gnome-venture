#!/usr/bin/env bash
# 2026-11-28 Wren's Journey v2 (includes/journey_v2.php, data/journey_chapters.txt) on a walk.sh-installed copy (player sprout). Usage: journey_v2.sh GAME PORT ROUTER
GAME=$1
HERE=$(cd "$(dirname "$0")" && pwd)
php -d session.save_path=/tmp $HERE/journey_v2.php $GAME

# 3.0.01 (bot run, FOUND_BUGS 17): a "raise|lit:NN" task called on_road() without roads.php loaded, so handing in the chapter was a fatal error on journey.php.
# journey_v2.php above loads roads.php itself, so check in a process that loads only what journey.php loads.
out=$(php -d session.save_path=/tmp -d display_errors=stderr -r '$_SERVER["SCRIPT_NAME"]="/journey.php"; require $argv[1]."/includes/bootstrap.php"; require_once APP_ROOT."/includes/journey.php"; require_once APP_ROOT."/includes/journey_v2.php";
  $u = q_one("SELECT * FROM users WHERE username = ?", ["sprout"]); $rid = (int)q_val("SELECT id FROM regions WHERE code = ?", ["NA"]);
  $r = journey_v2_eval($u, ["region_id" => $rid], null, "raise", "lit:60", 1, 0, false); echo is_array($r) ? "ok" : "bad";' "$GAME" 2>&1)
if [ "$out" = "ok" ]; then echo "ok   a lit task is checked with only journey.php's own files loaded (no on_road() fatal)"; else echo "FAIL a lit task is checked with only journey.php's own files loaded: $out"; exit 1; fi
