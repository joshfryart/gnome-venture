#!/bin/bash
# 2.8.101 The seed ladder, finished: default on, the Almanac page, the end-to-end walk on the start shelves, the edge cases (tests/seed_ladder_finish.php)
# and the Admin Shop stock editor in a browser (tests/seed_ladder_admin.js). A walk.sh install (player sprout, admin admin).
# Usage: tests/seed_ladder_finish.sh GAME_DIR [PORT] [ROUTER]
HERE=$(cd "$(dirname "$0")" && pwd)
GAME=$1; PORT=${2:-9971}; ROUTER=${3:-$HERE/router.php}
LOG=$(mktemp)
php -d session.save_path=/tmp -S 127.0.0.1:$PORT -t "$GAME" "$ROUTER" >$LOG 2>&1 & PID=$!
trap "kill $PID 2>/dev/null; rm -f $LOG" EXIT
for _ in $(seq 1 50); do curl -s -o /dev/null "http://127.0.0.1:$PORT/login.php" && break; sleep 0.2; done
OUT=$(php -d error_reporting=-1 -d display_errors=1 -d session.save_path=/tmp "$HERE/seed_ladder_finish.php" "$GAME" "$PORT" 2>&1); RC=$?
echo "$OUT"
LAST=$(echo "$OUT" | tail -1)
case "$LAST" in ok) ;; *FAILED) RC=1;; *) echo "FAIL seed_ladder_finish did not finish (last line: $LAST)"; exit 1;; esac
echo "$OUT" | grep -qE "^(PHP )?(Warning|Notice|Deprecated|Fatal error)" && { echo "FAIL seed_ladder_finish printed PHP warnings"; exit 1; }
if [ "$RC" -eq 0 ]; then
  node "$HERE/seed_ladder_admin.js" "http://127.0.0.1:$PORT" "$GAME" || RC=1
fi
grep -E 'PHP (Warning|Notice|Fatal|Deprecated)' $LOG && { echo "FAIL PHP warnings in the server log"; exit 1; }
exit $RC
