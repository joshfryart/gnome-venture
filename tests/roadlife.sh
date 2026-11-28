#!/bin/bash
# v1.9.3 road life: ring, cond tags, ambient lines, data lint. Usage: tests/roadlife.sh [GAME_COPY_DIR] [PORT] [ROUTER]
# Installs a fresh copy (walk.sh) and runs tests/roadlife.php on it. Pass a COPY that has no data/ yet; it is installed here.
HERE=$(cd "$(dirname "$0")" && pwd)
GAME=${1:-}; PORT=${2:-8793}; ROUTER=${3:-$HERE/router.php}
if [ -z "$GAME" ]; then T=$(mktemp -d); cp -r "$HERE/../game" "$T/game"; GAME=$T/game; fi
# 2.8.101: installed with the Hollow features off (they are on by default), so this suite sees the world as before
WALK_SETTINGS="stop_marks_open=0 seals_open=0 world_v2_open=0 journey_v2_open=0 town_states_open=0 map_v2_open=0" bash "$HERE/walk.sh" "$GAME" "$PORT" "$ROUTER" >/dev/null 2>&1
php -d display_errors=1 -d error_reporting=-1 "$HERE/roadlife.php" "$GAME"
