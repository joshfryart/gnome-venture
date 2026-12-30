#!/usr/bin/env bash
# Lasting marks, every number perk row (F01-F23): its text number matches its size, it fires with a context built from its scope, each scope key
# can turn it off, and every scope key is one its game site really passes (tests/stop_marks_rows.php). Usage: stop_marks_rows.sh GAME PORT ROUTER (a walk.sh install)
GAME=$1
HERE=$(cd "$(dirname "$0")" && pwd)
OUT=$(php -d session.save_path=/tmp $HERE/stop_marks_rows.php $GAME 2>&1); RC=$?
echo "$OUT"
# the game's own error handler swallows the exit code of a crash, so the last line counts
echo "$OUT" | tail -1 | grep -qE '^all ok$|FAILED$' || { echo "FAIL the suite did not reach its end"; exit 1; }
exit $RC
