#!/bin/bash
# 3.0.03 (Josh): the player can switch the portrait phone dock off (Account, "Phone dock in portrait"). tests/dock_portrait_off.js drives a real Chromium: default on = the dock
# in portrait; switched off = the old header, status strip, bottom bar and no dock (as a portrait tablet), the page clears nothing for a dock; landscape keeps the dock;
# switched on again = the dock is back. Also checks the DB column and the Account control.
# Usage: tests/dock_portrait_off.sh [GAME_COPY_DIR] [PORT] [ROUTER]   (ci_suites.sh installs the copy first: player "sprout")
HERE=$(cd "$(dirname "$0")" && pwd); ROOT=$(cd "$HERE/.." && pwd)
GAME=${1:-}; PORT=${2:-8886}; ROUTER=${3:-$HERE/router.php}
if [ -z "$GAME" ]; then T=$(mktemp -d); cp -r "$ROOT/game" "$T/game"; rm -rf "$T/game/data" "$T/game/config.php"; mkdir -p "$T/game/data"; GAME=$T/game; bash "$HERE/walk.sh" "$GAME" $((PORT+5)) "$ROUTER" >/dev/null 2>&1; fi
FAILS=0
BASE=http://127.0.0.1:$PORT; LOG=$(mktemp)
php -d session.save_path=/tmp -S 127.0.0.1:$PORT -t "$GAME" "$ROUTER" >$LOG 2>&1 & PID=$!; sleep 1
trap "kill \$PID 2>/dev/null; rm -f \$LOG \$LOG.out; [ -n \"\$T\" ] && rm -rf \"\$T\"" EXIT
if [ -d /opt/node-tools/node_modules/playwright ] || node -e "require('playwright')" 2>/dev/null; then
  NODE_PATH=${NODE_PATH:-/opt/node-tools/node_modules} node "$HERE/dock_portrait_off.js" "$BASE" ${SHOTS:-} 2>&1 | tee $LOG.out | cut -c1-300
  F2=$(grep -c '^FAIL' $LOG.out); [ "$(grep -c '^dock_portrait_off: done' $LOG.out)" = 1 ] || F2=$((F2+1)); FAILS=$((FAILS+F2))
else echo "skip browser part (no playwright)"; fi
if grep -qE 'PHP (Warning|Notice|Fatal)' $LOG; then echo "FAIL php warnings in the server log"; grep -E 'PHP (Warning|Notice|Fatal)' $LOG | head -5; FAILS=$((FAILS+1)); fi
[ "$FAILS" -eq 0 ] && echo "dock_portrait_off ok" || echo "$FAILS FAILED"
[ "$FAILS" -eq 0 ]
