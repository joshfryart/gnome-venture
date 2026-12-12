#!/bin/bash
# 2.9.89: the dock's status sheet in portrait: a tap on the header's pill row opens the landscape popover's tabs as a bottom sheet (assets/dock-sheet.js).
# tests/dock_sheet_portrait.js drives a real Chromium on portrait tablets (768x1024, 600x960; 3.0.01: portrait phones get the dock itself, tests/dock_portrait.sh), checks landscape is unchanged, and arranges a fight with
# tests/dock_trail_strip.php for the Creature tab. SHOTS=dir saves screenshots (light and dark).
# Usage: tests/dock_sheet_portrait.sh [GAME_COPY_DIR] [PORT] [ROUTER]   (ci_suites.sh installs the copy first: player "sprout")
HERE=$(cd "$(dirname "$0")" && pwd); ROOT=$(cd "$HERE/.." && pwd)
GAME=${1:-}; PORT=${2:-8884}; ROUTER=${3:-$HERE/router.php}
if [ -z "$GAME" ]; then T=$(mktemp -d); cp -r "$ROOT/game" "$T/game"; rm -rf "$T/game/data" "$T/game/config.php"; mkdir -p "$T/game/data"; GAME=$T/game; bash "$HERE/walk.sh" "$GAME" $((PORT+5)) "$ROUTER" >/dev/null 2>&1; fi
FAILS=0
BASE=http://127.0.0.1:$PORT; LOG=$(mktemp)
php -d session.save_path=/tmp -S 127.0.0.1:$PORT -t "$GAME" "$ROUTER" >$LOG 2>&1 & PID=$!; sleep 1
trap "kill \$PID 2>/dev/null; rm -f \$LOG \$LOG.out; [ -n \"\$T\" ] && rm -rf \"\$T\"" EXIT
if [ -d /opt/node-tools/node_modules/playwright ] || node -e "require('playwright')" 2>/dev/null; then
  NODE_PATH=${NODE_PATH:-/opt/node-tools/node_modules} node "$HERE/dock_sheet_portrait.js" "$BASE" "$GAME" ${SHOTS:-} 2>&1 | tee $LOG.out | cut -c1-300
  F2=$(grep -c '^FAIL' $LOG.out); [ "$(grep -c '^dock_sheet_portrait: done' $LOG.out)" = 1 ] || F2=$((F2+1)); FAILS=$((FAILS+F2))
else echo "skip browser part (no playwright)"; fi
# (no check of the server log: the fight arranged by tests/dock_trail_strip.php leaves an encounter without hp/max, so adventure.php fight_prep() warns; known, see dock_trail_strip)
[ "$FAILS" -eq 0 ] && echo "dock_sheet_portrait ok" || echo "$FAILS FAILED"
[ "$FAILS" -eq 0 ]
