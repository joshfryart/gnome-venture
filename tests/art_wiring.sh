#!/bin/bash
# 2.9.90 art wiring (claude/art-wiring-contract.md): dropped art shows by itself, a missing file keeps the emoji / shape and is never asked for.
# tests/art_wiring.php check (in-process: art_drop, the rail tiles, the -2x glob, the fx area key), then tests/art_wiring.js in a real Chromium at
# 915 x 412 and 1280 x 800: tiny placeholder PNGs dropped at every contract path (act sprites, keepsakes, banner pieces, delve tiles / tokens / chips,
# dvl items, Wren's desk, the 2x flag, six perk hosts), shown; removed, fallbacks and no 404.
# Usage: tests/art_wiring.sh [GAME_COPY_DIR] [PORT] [ROUTER]   (ci_suites.sh installs the copy first: player "sprout"). SHOTDIR=dir keeps screenshots.
HERE=$(cd "$(dirname "$0")" && pwd); ROOT=$(cd "$HERE/.." && pwd)
GAME=${1:-}; PORT=${2:-8893}; ROUTER=${3:-$HERE/router.php}
if [ -z "$GAME" ]; then T=$(mktemp -d); cp -r "$ROOT/game" "$T/game"; rm -rf "$T/game/data" "$T/game/config.php"; mkdir -p "$T/game/data"; GAME=$T/game; bash "$HERE/walk.sh" "$GAME" $((PORT+5)) "$ROUTER" >/dev/null 2>&1; fi
FAILS=0
OUT=$(php -d error_reporting=-1 -d display_errors=1 -d session.save_path=/tmp "$HERE/art_wiring.php" "$GAME" check 2>&1)
echo "$OUT"
[ "$(echo "$OUT" | tail -1)" = ok ] || FAILS=$((FAILS+1))
echo "$OUT" | grep -qE "^(PHP )?(Warning|Notice|Deprecated|Fatal error)" && { echo "FAIL art_wiring.php printed PHP warnings"; FAILS=$((FAILS+1)); }
BASE=http://127.0.0.1:$PORT; LOG=$(mktemp)
php -d session.save_path=/tmp -S 127.0.0.1:$PORT -t "$GAME" "$ROUTER" >$LOG 2>&1 & PID=$!; sleep 1
trap "kill \$PID 2>/dev/null; php '$HERE/art_wiring.php' '$GAME' clean >/dev/null 2>&1; rm -f '$GAME/__artprobe.html'; [ -n \"\$T\" ] && rm -rf \"\$T\"" EXIT
if [ -d /opt/node-tools/node_modules/playwright ] || node -e "require('playwright')" 2>/dev/null; then
  NODE_PATH=${NODE_PATH:-/opt/node-tools/node_modules} node "$HERE/art_wiring.js" "$BASE" "$GAME" "${SHOTDIR:-}" 2>&1 | tee $LOG.out | cut -c1-400
  F2=$(grep -c '^FAIL' $LOG.out); [ "$(grep -c '^art_wiring: done' $LOG.out)" = 1 ] || F2=$((F2+1)); FAILS=$((FAILS+F2))
else echo "skip browser part (no playwright)"; fi
if grep -qE 'PHP (Warning|Notice|Deprecated|Fatal)' $LOG; then grep -E 'PHP (Warning|Notice|Deprecated|Fatal)' $LOG | head -5 | sed 's/^/FAIL php log: /'; FAILS=$((FAILS+1)); fi
[ "$FAILS" -eq 0 ] && echo "art_wiring ok" || echo "$FAILS FAILED"
[ "$FAILS" -eq 0 ]
