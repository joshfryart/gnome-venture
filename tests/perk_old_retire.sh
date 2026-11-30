#!/bin/bash
# 2.9.89 The old 7-day perks retired by default: hidden, no effect, settled once: tests/perk_old_retire.php on an installed copy (ci_suites.sh installs it with walk.sh first).
# Usage: tests/perk_old_retire.sh GAME_DIR
HERE=$(cd "$(dirname "$0")" && pwd)
OUT=$(php -d error_reporting=-1 -d display_errors=1 -d session.save_path=/tmp "$HERE/perk_old_retire.php" "$1" 2>&1); RC=$?
echo "$OUT"
LAST=$(echo "$OUT" | tail -1)
case "$LAST" in ok) ;; *FAILED) ;; *) echo "FAIL perk_old_retire did not finish (last line: $LAST)"; exit 1;; esac
echo "$OUT" | grep -qE "^(PHP )?(Warning|Notice|Deprecated|Fatal error)" && { echo "FAIL perk_old_retire printed PHP warnings"; exit 1; }
exit $RC
