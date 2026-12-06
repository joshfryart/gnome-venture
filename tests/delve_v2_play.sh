#!/bin/bash
# 2.9.89: the delve redo on by default, played end to end. tests/delve_v2_play.php check (in-process: the default, an old-style delve running at the flip
# finishes under the old rules, leave and come back, knocked out, the redo switched off mid-run), then tests/delve_v2_play.js in a real Chromium at
# 915x412, 1280x800 and 430x900 (screenshots in SHOTDIR, default a temp folder).
# Usage: tests/delve_v2_play.sh [GAME_COPY_DIR] [PORT] [ROUTER]   (ci_suites.sh installs the copy first: player "sprout")
HERE=$(cd "$(dirname "$0")" && pwd); ROOT=$(cd "$HERE/.." && pwd)
GAME=${1:-}; PORT=${2:-8893}; ROUTER=${3:-$HERE/router.php}
if [ -z "$GAME" ]; then T=$(mktemp -d); cp -r "$ROOT/game" "$T/game"; rm -rf "$T/game/data" "$T/game/config.php"; mkdir -p "$T/game/data"; GAME=$T/game; bash "$HERE/walk.sh" "$GAME" $((PORT+5)) "$ROUTER" >/dev/null 2>&1; fi
# no random events (1 page view in 150 by default): the event box at the top of the page pushes the delve down, so the layout checks fail and taps miss
php -r '$p = new PDO("sqlite:" . $argv[1] . "/data/game.sqlite"); $p->prepare("UPDATE settings SET value = ? WHERE name = ?")->execute(["100000", "event_chance"]); $p->prepare("INSERT OR IGNORE INTO settings (name, value) VALUES (?, ?)")->execute(["event_chance", "100000"]);' "$GAME"
SHOTS=${SHOTDIR:-$(mktemp -d)}
FAILS=0
OUT=$(php -d error_reporting=-1 -d display_errors=1 -d session.save_path=/tmp "$HERE/delve_v2_play.php" "$GAME" check 4 2>&1)
echo "$OUT"
[ "$(echo "$OUT" | tail -1)" = ok ] || FAILS=$((FAILS+1))
echo "$OUT" | grep -qE "^(PHP )?(Warning|Notice|Deprecated|Fatal error)" && { echo "FAIL delve_v2_play.php printed PHP warnings"; FAILS=$((FAILS+1)); }
BASE=http://127.0.0.1:$PORT; LOG=$(mktemp)
php -d session.save_path=/tmp -S 127.0.0.1:$PORT -t "$GAME" "$ROUTER" >$LOG 2>&1 & PID=$!; sleep 1
trap "kill \$PID 2>/dev/null; [ -n \"\$T\" ] && rm -rf \"\$T\"" EXIT
if [ -d /opt/node-tools/node_modules/playwright ] || node -e "require('playwright')" 2>/dev/null; then
  NODE_PATH=${NODE_PATH:-/opt/node-tools/node_modules} node "$HERE/delve_v2_play.js" "$BASE" "$GAME" "$SHOTS" 2>&1 | tee $LOG.out | cut -c1-400
  F2=$(grep -c '^FAIL' $LOG.out); [ "$(grep -c '^delve_v2_play: done' $LOG.out)" = 1 ] || F2=$((F2+1)); FAILS=$((FAILS+F2))
  echo "screenshots: $SHOTS"
else echo "skip browser part (no playwright)"; fi
grep -E "PHP (Fatal|Warning)" $LOG | head -5 | sed 's/^/FAIL php log: /'; grep -qE "PHP (Fatal|Warning)" $LOG && FAILS=$((FAILS+1))
[ "$FAILS" -eq 0 ] && echo "delve_v2_play ok" || echo "$FAILS FAILED"
[ "$FAILS" -eq 0 ]
