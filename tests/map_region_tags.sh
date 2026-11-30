#!/usr/bin/env bash
# 2.9.89 Map tab region tags: tests/map_region_tags.php on a walk.sh-installed copy (player sprout), then the Map tab page as sprout (a chip on the page, no PHP warning).
# Usage: map_region_tags.sh GAME PORT ROUTER
GAME=$1; PORT=$2; ROUTER=$3
HERE=$(cd "$(dirname "$0")" && pwd)
TD=$(mktemp -d); trap 'kill $PID 2>/dev/null; rm -rf "$TD"' EXIT
OUT=$(php -d error_reporting=-1 -d display_errors=1 -d session.save_path=/tmp "$HERE/map_region_tags.php" "$GAME" 2>&1); RC=$?
echo "$OUT"
case "$(echo "$OUT" | tail -1)" in ok) ;; *FAILED) ;; *) echo "FAIL map_region_tags.php did not finish";; esac
[ $RC -eq 0 ] || echo "FAIL map_region_tags.php exited $RC"
echo "$OUT" | grep -qE "^(PHP )?(Warning|Notice|Deprecated|Fatal error)" && echo "FAIL map_region_tags.php printed PHP warnings"
setg() { php -r '$_SERVER["SCRIPT_NAME"]="/index.php"; require $argv[1]."/includes/bootstrap.php"; set_setting($argv[2], $argv[3]);' "$GAME" "$1" "$2"; }
setg map_v2_open 1; setg world_v2_open 1
php -d session.save_path=/tmp -S 127.0.0.1:$PORT -t "$GAME" "$ROUTER" >"$TD/php.log" 2>&1 & PID=$!
for _ in $(seq 1 50); do curl -s -o /dev/null "http://127.0.0.1:$PORT/login.php" && break; sleep 0.2; done
C=$TD/ck
curl -s -c $C -b $C "http://127.0.0.1:$PORT/login.php" -o $TD/l.html
T=$(grep -o 'name="csrf" value="[^"]*"' $TD/l.html | head -1 | sed 's/.*value="\([^"]*\)".*/\1/')
curl -s -c $C -b $C -X POST "http://127.0.0.1:$PORT/login.php" --data-urlencode "csrf=$T" -d username=sprout --data-urlencode 'password=TestPass123!' -o /dev/null
NA=$(php -r '$p=new PDO("sqlite:'"$GAME"'/data/game.sqlite"); echo $p->query("SELECT id FROM regions WHERE code = '"'NA'"'")->fetchColumn();')
CODE=$(curl -s -c $C -b $C "http://127.0.0.1:$PORT/world.php?tab=map&r=$NA" -o $TD/p.html -w '%{http_code}')
if [ "$CODE" = 200 ] && grep -q 'class="tag rtag"' $TD/p.html && ! grep -qE 'Warning:|Notice:|Fatal error|Deprecated:' $TD/p.html; then echo "ok   the Maplewold Map tab: region chips on the rows across the border, no PHP warning"
else echo "FAIL Map tab: code $CODE, chips $(grep -c 'class="tag rtag"' $TD/p.html)"; fi
if grep -hE 'PHP (Warning|Notice|Fatal|Deprecated)' $TD/php.log | grep -q .; then echo "FAIL PHP warnings in the server log"; grep -hE 'PHP (Warning|Notice|Fatal|Deprecated)' $TD/php.log | head -5; fi
setg map_v2_open 0; setg world_v2_open 0
