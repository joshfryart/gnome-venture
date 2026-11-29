#!/usr/bin/env bash
# Lasting marks, the info flags with a real effect on a page (claude/perk-plans/s6b-flags-routes-world-other.md, includes/stop_mark_flags_b.php):
# the route menu, satchel, World map, friends, garden, kitchen/tea, passport and Songlines. Needs a logged-in browser (curl) for the real pages.
# Usage: stop_mark_flags_b.sh GAME PORT ROUTER (a walk.sh install: player "sprout", HOLLOW_OFF)
GAME=$1; PORT=${2:-8891}; ROUTER=${3:-$(dirname "$0")/router.php}
HERE=$(cd "$(dirname "$0")" && pwd)
LOG=$(mktemp)
php -d session.save_path=/tmp -S 127.0.0.1:$PORT -t "$GAME" "$ROUTER" >$LOG 2>&1 & PID=$!
trap "kill \$PID 2>/dev/null" EXIT
for _ in $(seq 1 50); do curl -s -o /dev/null "http://127.0.0.1:$PORT/login.php" && break; sleep 0.2; done
php -d session.save_path=/tmp "$HERE/stop_mark_flags_b.php" "$GAME" "http://127.0.0.1:$PORT"; RC=$?
grep -E "PHP (Warning|Fatal|Notice|Deprecated)" $LOG | head -5
[ $RC -eq 0 ] && echo "stop_mark_flags_b ok" || echo "1 FAILED"
exit $RC
