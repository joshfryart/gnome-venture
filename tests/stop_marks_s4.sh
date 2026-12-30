#!/usr/bin/env bash
# Lasting marks, plan s4 (includes/stop_mark_charges.php, crafting.php, delve_v2.php, trail_tiles.php, adventure.php): the six todo perks, region-wide
# charges, walk start / end, the cold plunge, mend acts, kept gifts, pebble on arrival (tests/stop_marks_s4.php). Usage: stop_marks_s4.sh GAME PORT ROUTER (a walk.sh install)
GAME=$1
HERE=$(cd "$(dirname "$0")" && pwd)
OUT=$(php -d session.save_path=/tmp $HERE/stop_marks_s4.php $GAME 2>&1); RC=$?
echo "$OUT"
# the game's own error handler swallows the exit code of a crash, so the last line counts
echo "$OUT" | tail -1 | grep -qE '^all ok$|FAILED$' || { echo "FAIL the suite did not reach its end"; exit 1; }
exit $RC
