#!/bin/bash
# 2.9.89 delve redo, the parts left out: delve moods (glowcaps, rails, the prowler), delve-only loot, authored floors for all 14 delves.
# tests/delve_moods.php on an installed copy (ci_suites.sh installs it with walk.sh first; it switches delve_v2 on itself), then the floor lint.
# Usage: tests/delve_moods.sh GAME_DIR
HERE=$(cd "$(dirname "$0")" && pwd)
OUT=$(php -d error_reporting=-1 -d display_errors=1 -d session.save_path=/tmp "$HERE/delve_moods.php" "$1" 2>&1); RC=$?
echo "$OUT"
LAST=$(echo "$OUT" | tail -1)
case "$LAST" in ok) ;; *FAILED) ;; *) echo "FAIL delve_moods did not finish (last line: $LAST)"; exit 1;; esac
echo "$OUT" | grep -qE "^(PHP )?(Warning|Notice|Deprecated|Fatal error)" && { echo "FAIL delve_moods printed PHP warnings"; exit 1; }
L=$(php "$HERE/../tools/lint_delve_floors.php" "$1/includes/data/delve_floors.txt" 2>&1) || { echo "$L" | grep FAIL; echo "FAIL the floor lint"; exit 1; }
echo "  ok   floor lint: $(echo "$L" | tail -1)"
exit $RC
