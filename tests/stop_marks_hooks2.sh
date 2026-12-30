#!/usr/bin/env bash
# Lasting marks, hooks part 2 (includes/stop_mark_charges.php, behind stop_marks_open): place scopes, daily charges A1-A3, flags,
# off = unchanged, caps (tests/stop_marks_hooks2.php). Usage: stop_marks_hooks2.sh GAME PORT ROUTER (a walk.sh install)
GAME=$1
HERE=$(cd "$(dirname "$0")" && pwd)
OUT=$(php -d session.save_path=/tmp $HERE/stop_marks_hooks2.php $GAME 2>&1); RC=$?
echo "$OUT"
# the game's own error handler swallows the exit code of a crash, so the last line counts
echo "$OUT" | tail -1 | grep -qE '^all ok$|FAILED$' || { echo "FAIL the suite did not reach its end"; exit 1; }
exit $RC
