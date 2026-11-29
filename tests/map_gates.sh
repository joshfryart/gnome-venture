#!/usr/bin/env bash
# 2.9.7 Map gates (includes/map_gates.php): tests/map_gates.php, then the World page as player sprout with seals_open 1 and 0, the scripts and the CSS.
# Runs on a walk.sh-installed copy (ci_suites.sh installs it with the Hollow features off). Usage: map_gates.sh GAME PORT ROUTER
GAME=$1; PORT=$2; ROUTER=$3
HERE=$(cd "$(dirname "$0")" && pwd)
TD=$(mktemp -d); trap 'kill $PID 2>/dev/null; rm -rf "$TD"' EXIT
OUT=$(php -d error_reporting=-1 -d display_errors=1 -d session.save_path=/tmp "$HERE/map_gates.php" "$GAME" 2>&1); RC=$?
echo "$OUT"
case "$(echo "$OUT" | tail -1)" in ok) ;; *FAILED) ;; *) echo "FAIL map_gates.php did not finish";; esac
[ $RC -eq 0 ] || echo "FAIL map_gates.php exited $RC"
echo "$OUT" | grep -qE "^(PHP )?(Warning|Notice|Deprecated|Fatal error)" && echo "FAIL map_gates.php printed PHP warnings"

echo "== the World page (world.php?tab=map) as player sprout"
setg() { php -r '$_SERVER["SCRIPT_NAME"]="/index.php"; require $argv[1]."/includes/bootstrap.php"; set_setting($argv[2], $argv[3]);' "$GAME" "$1" "$2"; }
php -d session.save_path=/tmp -S 127.0.0.1:$PORT -t "$GAME" "$ROUTER" >"$TD/php.log" 2>&1 & PID=$!
for _ in $(seq 1 50); do curl -s -o /dev/null "http://127.0.0.1:$PORT/login.php" && break; sleep 0.2; done
C=$TD/ck
curl -s -c $C -b $C "http://127.0.0.1:$PORT/login.php" -o $TD/l.html
T=$(grep -o 'name="csrf" value="[^"]*"' $TD/l.html | head -1 | sed 's/.*value="\([^"]*\)".*/\1/')
curl -s -c $C -b $C -X POST "http://127.0.0.1:$PORT/login.php" --data-urlencode "csrf=$T" -d username=sprout --data-urlencode 'password=TestPass123!' -o /dev/null
NA=$(php -r '$p=new PDO("sqlite:'"$GAME"'/data/game.sqlite"); echo $p->query("SELECT id FROM regions WHERE code = '"'NA'"'")->fetchColumn();')
page() { curl -s -c $C -b $C "http://127.0.0.1:$PORT/world.php?tab=map&r=$NA" -o $TD/p.html -w '%{http_code}'; }
setg seals_open 1; setg world_v2_open 1; setg map_v2_open 1
CODE=$(page)
N=$(grep -o 'class="mk mgate"' $TD/p.html | wc -l)
if [ "$CODE" = 200 ] && [ "$N" -ge 1 ] && grep -q 'aria-label="Closed: ' $TD/p.html && grep -q 'mv2-gategrp' $TD/p.html && ! grep -qE 'Warning:|Notice:|Fatal error|Deprecated:' $TD/p.html; then echo "ok   seals on: 200, $N gates (world and region map) with their labels, no PHP warning"
else echo "FAIL seals on: code $CODE, gates $N"; grep -oE '(Warning|Notice|Fatal error|Deprecated):[^<]{0,200}' $TD/p.html | head -3; fi
if grep -q '<script>' $TD/p.html || grep -qE 'class="mk mgate"[^>]* style=' $TD/p.html; then echo "FAIL inline script or style on the page"; else echo "ok   no inline script or style (CSP)"; fi
setg seals_open 0
CODE=$(page)
if [ "$CODE" = 200 ] && ! grep -q 'mgate' $TD/p.html; then echo "ok   seals off: no gates"; else echo "FAIL seals off: code $CODE, gates $(grep -c 'mgate' $TD/p.html)"; fi
if grep -hE 'PHP (Warning|Notice|Fatal|Deprecated)' $TD/php.log | grep -q .; then echo "FAIL PHP warnings in the server log"; grep -hE 'PHP (Warning|Notice|Fatal|Deprecated)' $TD/php.log | head -5; fi

echo "== the scripts and the CSS"
if command -v node >/dev/null; then
  node --check "$GAME/assets/site.js" && node --check "$GAME/assets/mapv2.js" && echo "ok   node --check site.js mapv2.js" || echo "FAIL node --check"
else echo "ok   (node not on the path: scripts not checked)"; fi
grep -q "closest('.mgate')" "$GAME/assets/mapv2.js" && grep -q 'function gvGatePop' "$GAME/assets/site.js" && echo "ok   the gate handlers are there" || echo "FAIL gate handlers missing"
bash "$HERE/css_lint.sh" "$GAME" | sed 's/^/  /'
