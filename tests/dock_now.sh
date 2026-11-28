#!/bin/bash
# Dock popover tabs (2.9.6): dock_now(), dock_jobs(), dock_rail(), dock_more(), dock_wren() and the dock JSON. tests/dock_now.php on an installed copy (ci_suites.sh installs it with walk.sh first).
# Usage: tests/dock_now.sh GAME_DIR
HERE=$(cd "$(dirname "$0")" && pwd)
OUT=$(php -d error_reporting=-1 -d display_errors=1 -d session.save_path=/tmp "$HERE/dock_now.php" "$1" 2>&1); RC=$?
echo "$OUT"
LAST=$(echo "$OUT" | tail -1)
case "$LAST" in ok) ;; *FAILED) ;; *) echo "FAIL dock_now did not finish (last line: $LAST)"; exit 1;; esac
echo "$OUT" | grep -qE "^(PHP )?(Warning|Notice|Deprecated|Fatal error)" && { echo "FAIL dock_now printed PHP warnings"; exit 1; }
exit $RC
