#!/bin/bash
# 2.9.81: the wander scroll. tests/wander_scroll.php (places left, the found list on the expedition, the markup of all 14 regions, forms without
# JavaScript, the ring map gone, world v2 on and off), then tests/wander_scroll.js (a real Chromium: layout at four sizes, the Go deeper animation,
# reduced motion, the tag after a find; tests/wander_scroll_setup.php starts the wander).
# Usage: tests/wander_scroll.sh [GAME_COPY_DIR] [PORT] [ROUTER]   (ci_suites.sh installs the copy first: player "sprout")
HERE=$(cd "$(dirname "$0")" && pwd); ROOT=$(cd "$HERE/.." && pwd)
GAME=${1:-}; PORT=${2:-8883}; ROUTER=${3:-$HERE/router.php}
if [ -z "$GAME" ]; then T=$(mktemp -d); cp -r "$ROOT/game" "$T/game"; rm -rf "$T/game/data" "$T/game/config.php"; mkdir -p "$T/game/data"; GAME=$T/game; bash "$HERE/walk.sh" "$GAME" $((PORT+5)) "$ROUTER" >/dev/null 2>&1; fi
BASE=http://127.0.0.1:$PORT; LOG=$(mktemp)
php -d session.save_path=/tmp "$HERE/wander_scroll.php" "$GAME" 2>&1 | tee $LOG.php | cut -c1-300
FAILS=$(grep -c '^FAIL' $LOG.php); grep -q '^wander_scroll: all ok' $LOG.php || FAILS=$((FAILS+1))
php -d session.save_path=/tmp -S 127.0.0.1:$PORT -t "$GAME" "$ROUTER" >$LOG 2>&1 & PID=$!; sleep 1
trap "kill \$PID 2>/dev/null; [ -n \"\$T\" ] && rm -rf \"\$T\"" EXIT
if [ -d /opt/node-tools/node_modules/playwright ] || node -e "require('playwright')" 2>/dev/null; then
  NODE_PATH=${NODE_PATH:-/opt/node-tools/node_modules} node "$HERE/wander_scroll.js" "$BASE" "$GAME" 2>&1 | tee $LOG.out | cut -c1-300
  FAILS=$((FAILS + $(grep -c '^FAIL' $LOG.out))); [ "$(grep -c '^wander_scroll: done' $LOG.out)" = 1 ] || FAILS=$((FAILS+1))
else echo "skip the browser part (no playwright)"; fi
[ "$FAILS" -eq 0 ] && echo "wander_scroll ok" || echo "$FAILS FAILED"
[ "$FAILS" -eq 0 ]
