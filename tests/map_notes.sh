#!/bin/bash
# 2.9.89 Map notes (includes/map_notes.php, world.php, mapv2.js): the World-map flags of lasting marks laid out for reading. tests/map_notes.php: the
# data and the HTML (the per-stop table in a closed Notes fold, the strip and toggles, the Map v2 gate); tests/map_notes.js: a real Chromium at 915x412,
# 1280x800 and 430x900 (toggles, chips, the card, the fold, remembered choice, no storage, screenshots). Usage: tests/map_notes.sh [GAME_COPY_DIR] [PORT] [ROUTER]
HERE=$(cd "$(dirname "$0")" && pwd); ROOT=$(cd "$HERE/.." && pwd)
GAME=${1:-}; PORT=${2:-8897}; ROUTER=${3:-$HERE/router.php}
if [ -z "$GAME" ]; then T=$(mktemp -d); cp -r "$ROOT/game" "$T/game"; rm -rf "$T/game/data" "$T/game/config.php"; mkdir -p "$T/game/data"; GAME=$T/game; bash "$HERE/walk.sh" "$GAME" $((PORT+5)) "$ROUTER" >/dev/null 2>&1; fi
FAILS=0
if command -v node >/dev/null; then node --check "$GAME/assets/mapv2.js" && echo "ok   node --check mapv2.js" || { echo "FAIL node --check mapv2.js"; FAILS=$((FAILS+1)); }; fi
OUT=$(php -d error_reporting=-1 -d display_errors=1 -d session.save_path=/tmp "$HERE/map_notes.php" "$GAME" NA 2>&1)
echo "$OUT" | grep -v -E "^[0-9]+ [0-9]+$"
echo "$OUT" | grep -qE "^[0-9]+ [0-9]+$" && ! echo "$OUT" | grep -qE "^FAIL|PHP (Warning|Notice|Fatal|Deprecated)" || FAILS=$((FAILS+1))
BASE=http://127.0.0.1:$PORT; LOG=$(mktemp)
php -d session.save_path=/tmp -S 127.0.0.1:$PORT -t "$GAME" "$ROUTER" >$LOG 2>&1 & PID=$!
for _ in $(seq 1 50); do curl -s -o /dev/null "$BASE/login.php" && break; sleep 0.2; done
trap "kill \$PID 2>/dev/null; [ -n \"\$T\" ] && rm -rf \"\$T\"" EXIT
if [ -d /opt/node-tools/node_modules/playwright ] || node -e "require('playwright')" 2>/dev/null; then
  NODE_PATH=${NODE_PATH:-/opt/node-tools/node_modules} node "$HERE/map_notes.js" "$BASE" "$GAME" 2>&1 | tee $LOG.out | cut -c1-300
  F2=$(grep -c '^FAIL' $LOG.out); [ "$(grep -c '^map_notes: done' $LOG.out)" = 1 ] || F2=$((F2+1)); FAILS=$((FAILS+F2))
else echo "skip browser part (no playwright)"; fi
grep -hE 'PHP (Warning|Notice|Fatal|Deprecated)' $LOG | head -5 | sed 's/^/FAIL php log: /'
[ "$FAILS" -eq 0 ] && echo "map_notes ok" || echo "$FAILS FAILED"
[ "$FAILS" -eq 0 ]
