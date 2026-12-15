#!/bin/bash
# 3.0.02 (Josh): the top gnome level (max_level, 101): XP stops there, scaling stops there, old worlds come down, "Top level" on the bars.
# tests/level_cap.php on an installed copy (ci_suites.sh installs it with walk.sh first).
# Usage: tests/level_cap.sh GAME_DIR
HERE=$(cd "$(dirname "$0")" && pwd)
OUT=$(php -d error_reporting=-1 -d display_errors=1 -d session.save_path=/tmp "$HERE/level_cap.php" "$1" 2>&1); RC=$?
echo "$OUT"
LAST=$(echo "$OUT" | tail -1)
case "$LAST" in ok) ;; *FAILED) ;; *) echo "FAIL level_cap did not finish (last line: $LAST)"; exit 1;; esac
echo "$OUT" | grep -qE "^(PHP )?(Warning|Notice|Deprecated|Fatal error)" && { echo "FAIL level_cap printed PHP warnings"; exit 1; }
exit $RC
