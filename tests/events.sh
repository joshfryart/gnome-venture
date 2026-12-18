#!/bin/bash
# 3.0.08 (Josh, 2026-12-18): the random page-view events are gone. Many page views never show an event box, nothing is counted, event.php only redirects.
GAME=$1; PORT=$2; ROUTER=$3; BASE=http://127.0.0.1:$PORT
TD="${TMPDIR:-/tmp}"
php -d session.save_path=/tmp -S 127.0.0.1:$PORT -t $GAME $ROUTER >$TD/ev-php.log 2>&1 & PID=$!; sleep 1
trap "kill $PID 2>/dev/null" EXIT
csrf() { grep -o 'name="csrf" value="[^"]*"' "$1" | head -1 | sed 's/.*value="\([^"]*\)".*/\1/'; }
db() { php -r '$p=new PDO("sqlite:'$GAME'/data/game.sqlite"); foreach($p->query($argv[1])->fetchAll(PDO::FETCH_NUM) as $r) echo implode(" | ",$r),"\n";' "$1"; }
dbx() { php -r '$p=new PDO("sqlite:'$GAME'/data/game.sqlite"); $p->exec($argv[1]);' "$1"; }
C=$TD/ev-ck; rm -f $C; curl -s -c $C -b $C $BASE/login.php > $TD/e.html; curl -s -c $C -b $C -X POST $BASE/login.php --data-urlencode "csrf=$(csrf $TD/e.html)" -d username=sprout -d 'password=TestPass123!' -o /dev/null
# the old settings at their most eager: they must do nothing now
dbx "INSERT OR IGNORE INTO settings (name,value) VALUES ('event_chance','2'),('event_cooldown_minutes','0'),('event_daily_max','100')"
dbx "UPDATE settings SET value='2' WHERE name='event_chance'"; dbx "UPDATE settings SET value='0' WHERE name='event_cooldown_minutes'"; dbx "UPDATE settings SET value='100' WHERE name='event_daily_max'"
echo "== 60 page views"; n=0; for i in $(seq 30); do for p in garden.php world.php; do curl -s -b $C -c $C $BASE/$p | grep -q 'class="eventbox' && n=$((n+1)); done; done
echo "event boxes: $n (expect 0)"; [ "$n" = 0 ] || echo "FAIL an event box showed on a page view"
c=$(db "SELECT event_count FROM users WHERE username='sprout'"); echo "counted: $c"; [ "$c" = 0 ] || echo "FAIL event_count moved"
echo "== event.php only redirects"; curl -s -b $C -c $C $BASE/world.php > $TD/e.html
r=$(curl -s -b $C -c $C -X POST $BASE/event.php --data-urlencode "csrf=$(csrf $TD/e.html)" -d token=abc -d choice=go -o /dev/null -w '%{http_code}'); echo "POST event.php -> $r"; [ "$r" = 302 ] || echo "FAIL event.php did not redirect"
echo "== admin: no Random events menu, settings or test button"; A=$TD/ev-a; rm -f $A; curl -s -c $A -b $A $BASE/login.php > $TD/e.html; curl -s -c $A -b $A -X POST $BASE/login.php --data-urlencode "csrf=$(csrf $TD/e.html)" -d username=admin -d password=TestPassword123 -o /dev/null
m=$(curl -s -b $A $BASE/admin/settings.php | grep -c 'event_chance\|event_cooldown_minutes\|event_daily_max'); echo "settings rows: $m"; [ "$m" = 0 ] || echo "FAIL event settings still in Admin > Settings"
t=$(curl -s -b $A $BASE/admin/tools.php | grep -c 'test_event\|r=random_events'); echo "tools: $t"; [ "$t" = 0 ] || echo "FAIL the test-an-event button is still there"
k=$(curl -s -b $A "$BASE/admin/crud.php?r=random_events" -o /dev/null -w '%{http_code}'); echo "crud random_events -> $k"; [ "$k" = 200 ] && curl -s -b $A "$BASE/admin/crud.php?r=random_events" | grep -q 'Random events' && echo "FAIL Random events still editable"
echo "== php errors"; grep -iE 'fatal|warning|notice|deprecated' $TD/ev-php.log && echo "FAIL php errors" || echo "(none)"
