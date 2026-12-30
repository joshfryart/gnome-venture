#!/usr/bin/env bash
# Lasting marks, plan s1 (number families and partials): the rounding carry, the act / heal / kind / tokind scopes, gathering on a walk,
# the A1 walk charge after free walks (tests/stop_marks_s1.php). Usage: stop_marks_s1.sh GAME PORT ROUTER (a walk.sh install)
GAME=$1
HERE=$(cd "$(dirname "$0")" && pwd)
OUT=$(php -d session.save_path=/tmp $HERE/stop_marks_s1.php $GAME 2>&1); RC=$?
echo "$OUT"
# the game's own error handler swallows the exit code of a crash, so the last line counts
echo "$OUT" | tail -1 | grep -qE '^all ok$|FAILED$' || { echo "FAIL the suite did not reach its end"; exit 1; }
exit $RC
