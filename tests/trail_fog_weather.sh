#!/bin/bash
# 2.9.89 Trail fog weather on by default (end to end): tests/trail_fog_weather.php on an installed copy (ci_suites.sh installs it with walk.sh first).
# Usage: tests/trail_fog_weather.sh GAME_DIR
HERE=$(cd "$(dirname "$0")" && pwd)
OUT=$(php -d error_reporting=-1 -d display_errors=1 -d session.save_path=/tmp "$HERE/trail_fog_weather.php" "$1" 2>&1); RC=$?
echo "$OUT"
LAST=$(echo "$OUT" | tail -1)
case "$LAST" in ok) ;; *FAILED) ;; *) echo "FAIL trail_fog_weather did not finish (last line: $LAST)"; exit 1;; esac
echo "$OUT" | grep -qE "^(PHP )?(Warning|Notice|Deprecated|Fatal error)" && { echo "FAIL trail_fog_weather printed PHP warnings"; exit 1; }
exit $RC
