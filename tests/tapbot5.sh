#!/bin/bash
# The first 30 minutes played by taps on a fresh app save (tapbot5.mjs), phone held sideways. Usage: tapbot5.sh [GAME PORT ROUTER]   (only the port is used; TAPBOT_SIZE=412x915 for upright)
PORT=${2:-8831}; HERE=$(cd "$(dirname "$0")" && pwd); T=$(mktemp -d); trap 'kill $APP_PID 2>/dev/null; rm -rf "$T"' EXIT
. "$HERE/app_serve.sh" "$T/run" "$PORT"
for i in 1 2 3 4 5 6 7 8; do GV_PW="$HERE/gv_browser.mjs" node "$HERE/tapbot5.mjs" "$PORT" "${TAPBOT_SIZE:-844x390}"; RC=$?; [ $RC = 2 ] || break; done   # 2 = out of time: go on from the same save
[ $RC = 0 ] && echo "ok   the tour is over" || { echo "FAIL the bot did not reach the end of the tour (exit $RC)"; exit 1; }
[ -s "$T/run/save/data/error-log.txt" ] && { head -5 "$T/run/save/data/error-log.txt" | sed 's/^/FAIL game log: /'; exit 1; }
echo "ok   the game's error log is empty"
