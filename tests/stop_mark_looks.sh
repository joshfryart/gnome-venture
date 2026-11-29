#!/usr/bin/env bash
# Lasting marks, A6 looks flags (includes/stop_mark_looks.php, data/mark_looks.php, assets/marklooks.css): the registry, the conditions, the
# picture drop-in, every host, off = nothing (tests/stop_mark_looks.php). Usage: stop_mark_looks.sh GAME PORT ROUTER (a walk.sh install)
# The script ends with "all ok": a run that died half way (the game's handler swallows the exit code) counts as failed.
GAME=$1
HERE=$(cd "$(dirname "$0")" && pwd)
OUT=$(php -d session.save_path=/tmp $HERE/stop_mark_looks.php $GAME 2>&1); RC=$?
echo "$OUT"
echo "$OUT" | grep -q '^all ok' || { echo "FAIL the suite did not reach its end"; exit 1; }
exit $RC
