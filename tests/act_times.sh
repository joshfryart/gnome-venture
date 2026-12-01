#!/usr/bin/env bash
# 2.9.90 rebuild the area, times (claude/plan-rebuild-final.md sections 2, 3, 10): stop act minutes by kind, town acts and journey stages take
# game time, inn chores 180; switch act_time_by_kind 0 (or Lasting marks off) = as before.
# Usage: act_times.sh GAME PORT ROUTER (a walk.sh install: player "sprout")
GAME=$1
HERE=$(cd "$(dirname "$0")" && pwd)
OUT=$(php -d error_reporting=-1 -d display_errors=1 -d session.save_path=/tmp "$HERE/act_times.php" "$GAME" 2>&1)
echo "$OUT"
FAILS=0
[ "$(echo "$OUT" | tail -1)" = ok ] || FAILS=1
echo "$OUT" | grep -qE "^(PHP )?(Warning|Notice|Deprecated|Fatal error)" && { echo "FAIL act_times.php printed PHP warnings"; FAILS=1; }
[ "$FAILS" -eq 0 ] && echo "act_times ok" || echo "1 FAILED"
[ "$FAILS" -eq 0 ]
