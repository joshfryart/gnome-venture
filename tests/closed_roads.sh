#!/usr/bin/env bash
# 2.9.8 Closed roads (includes/closed_roads.php): tests/closed_roads.php, then the pages as player sprout standing at the last Maizehollow stop
# before the Sunsprinkle Isles (a closed Seal crossing): the Go tab, the Here page's Routes card, the GPS panel; seals_open 1 and 0.
# Runs on a walk.sh-installed copy (ci_suites.sh installs it with the Hollow features off). Usage: closed_roads.sh GAME PORT ROUTER
GAME=$1; PORT=$2; ROUTER=$3
HERE=$(cd "$(dirname "$0")" && pwd)
TD=$(mktemp -d); trap 'kill $PID 2>/dev/null; rm -rf "$TD"' EXIT
OUT=$(php -d error_reporting=-1 -d display_errors=1 -d session.save_path=/tmp "$HERE/closed_roads.php" "$GAME" 2>&1); RC=$?
echo "$OUT"
case "$(echo "$OUT" | tail -1)" in ok) ;; *FAILED) ;; *) echo "FAIL closed_roads.php did not finish";; esac
[ $RC -eq 0 ] || echo "FAIL closed_roads.php exited $RC"
echo "$OUT" | grep -qE "^(PHP )?(Warning|Notice|Deprecated|Fatal error)" && echo "FAIL closed_roads.php printed PHP warnings"

echo "== the pages as player sprout"
setg() { php -r '$_SERVER["SCRIPT_NAME"]="/index.php"; require $argv[1]."/includes/bootstrap.php"; set_setting($argv[2], $argv[3]);' "$GAME" "$1" "$2"; }
DB="$GAME/data/game.sqlite"
sql() { php -r '$p=new PDO("sqlite:".$argv[1]); $r=$p->query($argv[2]); echo $r ? $r->fetchColumn() : "";' "$DB" "$1"; }
php -d session.save_path=/tmp -S 127.0.0.1:$PORT -t "$GAME" "$ROUTER" >"$TD/php.log" 2>&1 & PID=$!
for _ in $(seq 1 50); do curl -s -o /dev/null "http://127.0.0.1:$PORT/login.php" && break; sleep 0.2; done
C=$TD/ck
curl -s -c $C -b $C "http://127.0.0.1:$PORT/login.php" -o $TD/l.html
T=$(grep -o 'name="csrf" value="[^"]*"' $TD/l.html | head -1 | sed 's/.*value="\([^"]*\)".*/\1/')
curl -s -c $C -b $C -X POST "http://127.0.0.1:$PORT/login.php" --data-urlencode "csrf=$T" -d username=sprout --data-urlencode 'password=TestPass123!' -o /dev/null
CAEND=$(sql "SELECT CASE WHEN la.region_id = (SELECT id FROM regions WHERE code='CA') THEN r.a_id ELSE r.b_id END FROM routes r JOIN locations la ON la.id = r.a_id JOIN locations lb ON lb.id = r.b_id WHERE (SELECT code FROM regions WHERE id = la.region_id) IN ('CA','CB') AND (SELECT code FROM regions WHERE id = lb.region_id) IN ('CA','CB') AND la.region_id <> lb.region_id LIMIT 1")
SUN=$(sql "SELECT id FROM locations WHERE kind='market' AND region_id=(SELECT id FROM regions WHERE code='CB')")
UID_=$(sql "SELECT id FROM users WHERE username='sprout'")
php -r '$p=new PDO("sqlite:".$argv[1]); $p->exec("DELETE FROM expeditions WHERE user_id=".(int)$argv[3]); $p->exec("DELETE FROM region_visits WHERE user_id=".(int)$argv[3]." AND region_id=(SELECT id FROM regions WHERE code=\"CB\")"); $p->exec("UPDATE users SET location_id=".(int)$argv[2].", dest_id=NULL, guest=0 WHERE id=".(int)$argv[3]);' "$DB" "$CAEND" "$UID_"
get() { curl -s -c $C -b $C "http://127.0.0.1:$PORT/$1" -o $TD/p.html -w '%{http_code}'; }
warn() { grep -qE 'Warning:|Notice:|Fatal error|Deprecated:' $TD/p.html; }
setg seals_open 1
CODE=$(get 'world.php?tab=go')
if [ "$CODE" = 200 ] && grep -q 'rcard--closed' $TD/p.html && grep -q 'class="closedtag"' $TD/p.html && grep -q 'Needs the Maizehollow and Mistmoor Seals' $TD/p.html && ! warn; then echo "ok   Go tab: the closed road's card is greyed with Closed and its reason"
else echo "FAIL Go tab: code $CODE, closed cards $(grep -c 'rcard--closed' $TD/p.html)"; grep -oE '(Warning|Notice|Fatal error|Deprecated):[^<]{0,200}' $TD/p.html | head -3; fi
CODE=$(get 'here.php?o=routes')
if [ "$CODE" = 200 ] && grep -q 'trow closed' $TD/p.html && grep -q 'btn isclosed' $TD/p.html && ! warn; then echo "ok   Here page Routes card: the closed row and its greyed Set off"
else echo "FAIL Here Routes card: code $CODE"; grep -oE '(Warning|Notice|Fatal error|Deprecated):[^<]{0,200}' $TD/p.html | head -3; fi
CODE=$(get "world.php?tab=go&go=$SUN")
if [ "$CODE" = 200 ] && grep -q 'dpclosed' $TD/p.html && grep -q 'The first road, to ' $TD/p.html && grep -q 'dpset isclosed' $TD/p.html && ! warn; then echo "ok   GPS panel: the first leg is closed, said plainly, Set off greyed"
else echo "FAIL GPS panel: code $CODE"; fi
T=$(grep -o 'name="csrf" value="[^"]*"' $TD/p.html | head -1 | sed 's/.*value="\([^"]*\)".*/\1/')
RID=$(sql "SELECT id FROM routes WHERE (a_id=$CAEND AND (SELECT region_id FROM locations WHERE id=b_id)=(SELECT id FROM regions WHERE code='CB')) OR (b_id=$CAEND AND (SELECT region_id FROM locations WHERE id=a_id)=(SELECT id FROM regions WHERE code='CB')) LIMIT 1")
curl -s -c $C -b $C -L "http://127.0.0.1:$PORT/adventure.php" --data-urlencode "csrf=$T" -d do=start -d route_id=$RID -o $TD/p.html
if grep -q 'This door needs the Maizehollow and Mistmoor Seals' $TD/p.html && [ "$(sql "SELECT COUNT(*) FROM expeditions WHERE user_id=$UID_ AND status='active'")" = 0 ]; then echo "ok   tapping the closed road: no walk, the Warden's lines say why"
else echo "FAIL tapping the closed road did not say why (or a walk started): route $RID"; grep -oE "class=\"[^\"]*flash[^\"]*\"[^<]{0,300}" $TD/p.html | head -3; fi
setg seals_open 0
CODE=$(get 'world.php?tab=go')
if [ "$CODE" = 200 ] && ! grep -q 'rcard--closed' $TD/p.html; then echo "ok   seals off: no closed card"; else echo "FAIL seals off: closed cards $(grep -c 'rcard--closed' $TD/p.html)"; fi
if grep -hE 'PHP (Warning|Notice|Fatal|Deprecated)' $TD/php.log | grep -q .; then echo "FAIL PHP warnings in the server log"; grep -hE 'PHP (Warning|Notice|Fatal|Deprecated)' $TD/php.log | head -5; fi
command -v node >/dev/null && { node --check "$GAME/assets/site.js" && echo "ok   node --check site.js" || echo "FAIL node --check site.js"; }
bash "$HERE/css_lint.sh" "$GAME" | sed 's/^/  /'
