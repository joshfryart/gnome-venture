#!/bin/bash
# The garden under a finger at four phone sizes (garden5_ui.mjs) on a fresh app save. Usage: garden5_ui.sh [GAME PORT ROUTER]   (only the port is used; G5_SIZES="844x390" for one size)
PORT=${2:-8821}; HERE=$(cd "$(dirname "$0")" && pwd); T=$(mktemp -d); trap 'kill $APP_PID 2>/dev/null; rm -rf "$T"' EXIT
. "$HERE/app_serve.sh" "$T/run" "$PORT"
GV_BROWSER="$HERE/gv_browser.mjs" node "$HERE/garden5_ui.mjs" "$PORT" "$T/run" ${G5_SIZES:-} || { echo "FAIL garden5_ui.mjs"; exit 1; }
[ -s "$T/run/save/data/error-log.txt" ] && { head -5 "$T/run/save/data/error-log.txt" | sed 's/^/FAIL game log: /'; exit 1; }
echo "ok   the game's error log is empty"
