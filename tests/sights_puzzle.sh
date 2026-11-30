#!/bin/bash
# 2.9.89 Sights v2 slice 9, the one-move puzzle: tests/sights_puzzle.php (the layouts proven with pfb_check, the generator, the server's move check, pay, rest, stale boards,
# the settings, stamps) and tests/sights_puzzle.js (a real Chromium at 915x412, 430x900, 1280x800 and with no script).
# Usage: tests/sights_puzzle.sh [GAME_COPY_DIR] [PORT] [ROUTER]   (ci_suites.sh installs the copy first: player "sprout"). SHOTS=dir keeps the screenshots.
HERE=$(cd "$(dirname "$0")" && pwd); ROOT=$(cd "$HERE/.." && pwd)
GAME=${1:-}; PORT=${2:-8886}; ROUTER=${3:-$HERE/router.php}
if [ -z "$GAME" ]; then T=$(mktemp -d); cp -r "$ROOT/game" "$T/game"; rm -rf "$T/game/data" "$T/game/config.php"; mkdir -p "$T/game/data"; GAME=$T/game; bash "$HERE/walk.sh" "$GAME" $((PORT+5)) "$ROUTER" >/dev/null 2>&1; fi
RC=0
OUT=$(php -d error_reporting=-1 -d display_errors=1 -d session.save_path=/tmp "$HERE/sights_puzzle.php" "$GAME" 2>&1); R=$?
echo "$OUT"
LAST=$(echo "$OUT" | tail -1)
case "$LAST" in ok) ;; *FAILED) RC=1 ;; *) echo "FAIL sights_puzzle.php did not finish (last line: $LAST)"; RC=1;; esac
echo "$OUT" | grep -qE "^(PHP )?(Warning|Notice|Deprecated|Fatal error)" && { echo "FAIL sights_puzzle.php printed PHP warnings"; RC=1; }
[ $R -ne 0 ] && RC=1
BASE=http://127.0.0.1:$PORT; LOG=$(mktemp)
php -d session.save_path=/tmp -S 127.0.0.1:$PORT -t "$GAME" "$ROUTER" >$LOG 2>&1 & PID=$!; sleep 1
trap "kill \$PID 2>/dev/null; [ -n \"\$T\" ] && rm -rf \"\$T\"" EXIT
if [ -d /opt/node-tools/node_modules/playwright ] || node -e "require('playwright')" 2>/dev/null; then
  NODE_PATH=${NODE_PATH:-/opt/node-tools/node_modules} node "$HERE/sights_puzzle.js" "$BASE" "$GAME" "${SHOTS:-}" 2>&1 | tee $LOG.out | cut -c1-300
  FAILS=$(grep -c '^FAIL' $LOG.out); [ "$(grep -c '^sights_puzzle: done' $LOG.out)" = 1 ] || FAILS=$((FAILS+1))
  [ "$FAILS" -eq 0 ] || RC=1
else echo "skip the browser part (no playwright)"; fi
grep -E 'PHP (Warning|Notice|Deprecated|Fatal)' $LOG | head -5 | sed 's/^/FAIL php server: /'
grep -qE 'PHP (Warning|Notice|Deprecated|Fatal)' $LOG && RC=1
[ $RC -eq 0 ] && echo "sights_puzzle ok" || echo "1 FAILED"
exit $RC
