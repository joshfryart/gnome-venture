#!/bin/bash
# Gather, Journal and the road's boxes under a finger at three phone sizes (offpath5_ui.mjs) on a fresh app save. Usage: offpath5_ui.sh [GAME PORT ROUTER]   (only the port is used)
PORT=${2:-8841}; HERE=$(cd "$(dirname "$0")" && pwd); T=$(mktemp -d); trap 'kill $APP_PID 2>/dev/null; rm -rf "$T"' EXIT
. "$HERE/app_serve.sh" "$T/run" "$PORT"
GV_BROWSER="$HERE/gv_browser.mjs" node "$HERE/offpath5_ui.mjs" "$PORT" "$T/run" ${O5_SIZES:-} || { echo "FAIL offpath5_ui.mjs"; exit 1; }
[ -s "$T/run/save/data/error-log.txt" ] && { head -5 "$T/run/save/data/error-log.txt" | sed 's/^/FAIL game log: /'; exit 1; }
echo "ok   the game's error log is empty"
