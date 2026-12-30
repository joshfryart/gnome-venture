#!/usr/bin/env bash
# Lasting marks, stall perks (claude/perk-plans/s2-stalls.md): the F01/F02 region rows, the village stall rows moved to the region market,
# the A3/A4 stall charges, and the seed ladder special order. Usage: stop_marks_stalls.sh GAME PORT ROUTER (a walk.sh install, HOLLOW_OFF)
GAME=$1
HERE=$(cd "$(dirname "$0")" && pwd)
OUT=$(php -d session.save_path=/tmp $HERE/stop_marks_stalls.php $GAME 2>&1); RC=$?
echo "$OUT"
# the game's own error handler swallows the exit code of a crash, so the last line counts
echo "$OUT" | tail -1 | grep -qE '^all ok$|FAILED$' || { echo "FAIL the suite did not reach its end"; exit 1; }
exit $RC
