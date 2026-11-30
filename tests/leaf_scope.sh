#!/usr/bin/env bash
# 2.9.89 Known at the Stalls on ALL stalls: the PHP checks over real pages (tests/leaf_scope.php: Market Day, festival stalls, the Curio Cabinet, a stop's
# stall, a haven's pantry; none without the perk or with lasting marks off), then a real Chromium at 1280x800, 915x412 and 430x900 (tests/leaf_scope.js:
# 24 px on desktop, 16 px on phones, clear of price / count / buttons; skipped without Playwright).
# Usage: leaf_scope.sh GAME PORT ROUTER (a walk.sh install: player "sprout"). SHOTS=dir keeps the screenshots there.
GAME=$1; PORT=${2:-8890}; ROUTER=${3:-$(dirname "$0")/router.php}
HERE=$(cd "$(dirname "$0")" && pwd)
LOG=$(mktemp)
php -d session.save_path=/tmp -S 127.0.0.1:$PORT -t "$GAME" "$ROUTER" >$LOG 2>&1 & PID=$!
trap "kill \$PID 2>/dev/null" EXIT
for _ in $(seq 1 50); do curl -s -o /dev/null "http://127.0.0.1:$PORT/login.php" && break; sleep 0.2; done
php -d session.save_path=/tmp "$HERE/leaf_scope.php" "$GAME" "http://127.0.0.1:$PORT"; RC=$?
if [ -d /opt/node-tools/node_modules/playwright ] || node -e "require('playwright')" 2>/dev/null; then
  NODE_PATH=${NODE_PATH:-/opt/node-tools/node_modules} SHOTS=${SHOTS:-$(dirname "$LOG")} node "$HERE/leaf_scope.js" "http://127.0.0.1:$PORT" "$GAME" 2>&1 | tee $LOG.out | cut -c1-300
  grep -q '^leaf_scope: done' $LOG.out && ! grep -q '^FAIL' $LOG.out || RC=1
else echo "skip the browser part (no playwright)"; fi
grep -E "PHP (Warning|Fatal|Notice|Deprecated)" $LOG | head -5
[ $RC -eq 0 ] && echo "leaf_scope ok" || echo "1 FAILED"
exit $RC
