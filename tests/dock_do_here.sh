#!/bin/bash
# 2.9.89: the dock's Do here strip on the Here page lists every doable thing the picture has no spot for (paged, 44 px tiles) and follows each activity without a reload.
# tests/dock_do_here.php checks the server side (every doable thing at every stop and town is on the picture or a hidden card), tests/dock_do_here.js drives a real Chromium on landscape phones and a desktop.
# Usage: tests/dock_do_here.sh [GAME_COPY_DIR] [PORT] [ROUTER]   (ci_suites.sh installs the copy first: player "sprout")
HERE=$(cd "$(dirname "$0")" && pwd); ROOT=$(cd "$HERE/.." && pwd)
GAME=${1:-}; PORT=${2:-8893}; ROUTER=${3:-$HERE/router.php}
if [ -z "$GAME" ]; then T=$(mktemp -d); cp -r "$ROOT/game" "$T/game"; rm -rf "$T/game/data" "$T/game/config.php"; mkdir -p "$T/game/data"; GAME=$T/game; bash "$HERE/walk.sh" "$GAME" $((PORT+5)) "$ROUTER" >/dev/null 2>&1; fi
FAILS=0
OUT=$(php -d error_reporting=-1 -d display_errors=1 -d session.save_path=/tmp "$HERE/dock_do_here.php" "$GAME" 2>&1)
echo "$OUT"
[ "$(echo "$OUT" | tail -1)" = ok ] || FAILS=$((FAILS+1))
echo "$OUT" | grep -qE "^(PHP )?(Warning|Notice|Deprecated|Fatal error)" && { echo "FAIL dock_do_here.php printed PHP warnings"; FAILS=$((FAILS+1)); }
BASE=http://127.0.0.1:$PORT; LOG=$(mktemp)
php -d session.save_path=/tmp -S 127.0.0.1:$PORT -t "$GAME" "$ROUTER" >$LOG 2>&1 & PID=$!; sleep 1
trap "kill \$PID 2>/dev/null; [ -n \"\$T\" ] && rm -rf \"\$T\"" EXIT
if [ -d /opt/node-tools/node_modules/playwright ] || node -e "require('playwright')" 2>/dev/null; then
  NODE_PATH=${NODE_PATH:-/opt/node-tools/node_modules} node "$HERE/dock_do_here.js" "$BASE" "$GAME" "${DOCK_DO_HERE_SHOTS:-}" 2>&1 | tee $LOG.out | cut -c1-300
  F2=$(grep -c '^FAIL' $LOG.out); [ "$(grep -c '^dock_do_here: done' $LOG.out)" = 1 ] || F2=$((F2+1)); FAILS=$((FAILS+F2))
else echo "skip browser part (no playwright)"; fi
[ "$FAILS" -eq 0 ] && echo "dock_do_here ok" || echo "$FAILS FAILED"
[ "$FAILS" -eq 0 ]
