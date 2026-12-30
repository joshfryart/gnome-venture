#!/usr/bin/env bash
# Map gates (includes/map_gates.php) on a fresh app save, and the scripts that open a gate's card. Usage: map_gates.sh GAME [PORT ROUTER]
GAME=$1; HERE=$(cd "$(dirname "$0")" && pwd)
php "$HERE/map_gates.php" || echo "FAIL map_gates.php exited non-zero"
node --check "$GAME/assets/site.js" && node --check "$GAME/assets/mapv2.js" && echo "ok   node --check site.js mapv2.js" || echo "FAIL node --check"
grep -q "closest('.mgate')" "$GAME/assets/mapv2.js" && grep -q 'function gvGatePop' "$GAME/assets/site.js" && echo "ok   the gate handlers are there" || echo "FAIL gate handlers missing"
