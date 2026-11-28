#!/bin/bash
# v1.0.0 wave 1 (rest stops): fresh SQLite install in a temp copy, tests/stops100.php, then page renders.
# Usage: tests/stops100.sh [GAME_COPY_DIR] [PORT] [ROUTER]   (default: copies src/game to a temp dir; never writes a DB into src)
HERE=$(cd "$(dirname "$0")" && pwd)
GAME=${1:-}; PORT=${2:-9310}; ROUTER=${3:-$HERE/router.php}
if [ -z "$GAME" ]; then T=$(mktemp -d); cp -r "$HERE/../game" "$T/game"; GAME=$T/game; fi
rm -f "$GAME/config.php"; rm -rf "${GAME:?}/data"; mkdir -p "$GAME/data"
[ -f "$GAME/includes/festival.php" ] || printf '<?php\nif (!function_exists("festival_ensure_items")) { function festival_ensure_items(): void {} }\n' > "$GAME/includes/festival.php"   # another agent's half-written file: stub in the temp copy only
BASE=http://127.0.0.1:$PORT
LOG=$(mktemp)
# 2.8.101: installed with the Hollow features off (they are on by default), so this suite sees the world as before
GV_INSTALL_SETTINGS="stop_marks_open=0 seals_open=0 world_v2_open=0 journey_v2_open=0 town_states_open=0 map_v2_open=0" php -d session.save_path=/tmp -d display_errors=1 -S 127.0.0.1:$PORT -t "$GAME" "$ROUTER" >$LOG 2>&1 & PID=$!; sleep 1
trap "kill $PID 2>/dev/null" EXIT
C=$(mktemp); H=$(mktemp)
csrf() { grep -o 'name="csrf" value="[^"]*"' "$1" | head -1 | sed 's/.*value="\([^"]*\)".*/\1/'; }
get() { curl -s -c $C -b $C "$BASE/$1" -o $H -w '%{http_code}'; }
post() { local page=$1; shift; curl -s -c $C -b $C -X POST "$BASE/$page" --data-urlencode "csrf=$(csrf $H)" "$@" -o $H -w '%{http_code}'; }
db() { php -r '$p=new PDO("sqlite:'$GAME'/data/game.sqlite"); foreach($p->query($argv[1])->fetchAll(PDO::FETCH_NUM) as $r) echo implode(" | ",$r),"\n";' "$1"; }
dbx() { php -r '$p=new PDO("sqlite:'$GAME'/data/game.sqlite"); $p->exec($argv[1]);' "$1"; }
echo "== install + register + welcome"
get install.php >/dev/null
post install.php -d driver=sqlite -d "site_name=Gnome Venture" -d base_url= -d admin_user=admin -d admin_email=a@b.local -d admin_pass=TestPassword123 -d admin_pass2=TestPassword123 >/dev/null
grep -q 'All planted' $H && echo installed || { echo "INSTALL FAILED"; grep -oE "flash err[^<]*<[^<]*" $H; tail -5 $LOG; exit 1; }
rm -f $C
get register.php >/dev/null; post register.php -d username=sprout -d email=s@b.local -d password=TestPass123! -d password2=TestPass123! -d rules=1 -d age=1 >/dev/null
get welcome.php >/dev/null; post welcome.php -d do=gnome -d "gnome_name=Bramble" -d 'hat=#2e7d4f' -d 'beard=#b5651d' >/dev/null
get 'welcome.php?step=place' >/dev/null
RID=$(db "SELECT id FROM regions WHERE code='NA'")
VID=$(db "SELECT l.id FROM locations l WHERE l.region_id=$RID AND l.kind='village' AND EXISTS (SELECT 1 FROM routes r WHERE r.kind='road' AND (r.a_id=l.id OR r.b_id=l.id)) ORDER BY l.sort_order LIMIT 1 OFFSET 1")
post welcome.php -d do=place -d village_id=$VID >/dev/null
get 'welcome.php?step=garden' >/dev/null; post welcome.php -d do=finish -d 'garden_name=Test Patch' >/dev/null
echo "onboarded: $(db "SELECT onboarded FROM users WHERE username='sprout'")"
echo "== rest stops (tests/stops100.php)"
php -d display_errors=1 -d error_reporting=-1 "$HERE/stops100.php" "$GAME" 2>&1; RC=$?
echo "== pages"
dbx "UPDATE settings SET value='' WHERE name IN ('season_force','weather_force','stop_daypart_force')"
dbx "UPDATE users SET energy=50, coins=2000 WHERE username='sprout'"
VIL=$(db "SELECT l.id FROM locations l WHERE l.kind='village' AND l.stop_type='jetty' ORDER BY l.id LIMIT 1")
dbx "UPDATE users SET location_id=$VIL, arrived_at='2031-01-01 00:00:09' WHERE username='sprout'"
get town.php >/dev/null; code=$(get town.php); echo "town.php (a jetty) -> $code  cards=$(grep -o 'class="gcard docard"' $H | wc -l) sheets=$(grep -o 'class="isheet dosheet"' $H | wc -l) head=$(grep -c 'class="st-head"' $H) svg=$(grep -c '<svg class="st-ico-lg' $H)"
[ "$(grep -o 'class="gcard docard"' $H | wc -l)" -ge 1 ] || { echo "FAIL Do tab has no felt cards"; RC=1; }   # v2.0.67
grep -q 'class="st-meters"' $H || { echo "FAIL Do tab has no meters (v2.5.72)"; RC=1; }
get 'town.php?t=stop' >/dev/null; grep -q 'class="st-board"' $H || { echo "FAIL Stop tab has no notice board (v2.5.72)"; RC=1; }
grep -q 'class="st-tile' $H && { echo "FAIL Do tab still has old st-tile text tiles"; RC=1; }
grep -qE '\sstyle=' $H && { echo "FAIL Do tab has a style= attribute (CSP)"; RC=1; }
get 'town.php?t=folk' >/dev/null; echo "folk tab: folk=$(grep -o '<li class="vlcard">' $H | wc -l) errand-offers=$(grep -c 'class="st-errand"' $H) (v1.3.0: at most stop_errands_offered)"   # v1.3.0: villagers live on the Folk tab
get 'town.php?t=stop' >/dev/null; echo "stop tab: plaque=$(grep -c 'class="st-plaque"' $H)"
get town.php >/dev/null
KIND=$(grep -oE 'name="kind" value="[a-z_]+"' $H | sed -n 8p | sed 's/.*value="\(.*\)"/\1/')
echo "post an activity -> $(post town.php -d do=local -d kind=chores -d opt=0)"
get town.php >/dev/null; flashes=$(grep -oE 'class="flash (ok|err)">[^<]*' $H | head -2); echo "flash: $flashes"
get "town.php?view=passport" >/dev/null; echo "passport -> $(get "town.php?view=passport")  stamps=$(grep -c 'class="st-stamp has' $H) sets=$(grep -c 'class="st-sets"' $H)"
get town.php >/dev/null; grep -q 'class="pkchip"' $H || { echo "FAIL no perk circle after doing an act (v2.5.74)"; RC=1; }
get index.php >/dev/null; echo "today card mentions the stop: $(grep -c 'rest stop' $H)"
# 2.8.64: each activity once a game day at each stop: a done one is a greyed card saying "Done today", the Do badge counts what is left, and a second post is refused
get town.php >/dev/null
K1=$(grep -oE 'name="kind" value="[a-z0-9_]+"' $H | sed 's/.*value="\(.*\)"/\1/' | grep -v '^_' | head -1)
N0=$(grep -oE 'aria-label="[0-9]+ still to do today"' $H | grep -oE '[0-9]+' | head -1)
SID=$(db "SELECT id FROM users WHERE username='sprout'")
HD=$(php -r '$_SERVER["SCRIPT_NAME"]="/index.php"; require "'$GAME'/includes/bootstrap.php"; echo gclock_my_date();')
dbx "INSERT INTO stop_log (user_id, location_id, visit_key, day, act, kind, note, at) VALUES ($SID, $VIL, 'pg-test', '$HD', '$K1', 'check', '', datetime('now'))"
get town.php >/dev/null
N1=$(grep -oE 'aria-label="[0-9]+ still to do today"' $H | grep -oE '[0-9]+' | head -1)
DONE=$(grep -c 'Done today' $H)
echo "once a day: act=$K1 left $N0 -> $N1, done cards=$DONE"
{ [ -n "$K1" ] && [ "$DONE" -ge 1 ] && [ -n "$N0" ] && [ "$N1" = "$((N0-1))" ]; } || { echo "FAIL a done-today act is not greyed / the Do badge does not count what is left (2.8.64)"; RC=1; }
grep -q 'left today' $H || { echo "FAIL Things to do head does not say what is left today (2.8.64)"; RC=1; }
post town.php -d do=local -d kind=$K1 -d opt=0 -d pick=1 -d power=3 >/dev/null; get town.php >/dev/null
grep -q 'done that here today' $H && echo "  second go refused" || { echo "FAIL a second go at $K1 the same day is not refused (2.8.64)"; RC=1; }
dbx "UPDATE stop_log SET day='2000-01-01' WHERE user_id=$SID"
get town.php >/dev/null; N2=$(grep -oE 'aria-label="[0-9]+ still to do today"' $H | grep -oE '[0-9]+' | head -1)
[ "$N2" = "$N0" ] && echo "  next day: all $N2 back" || { echo "FAIL after the day changes the activities are not back ($N2 vs $N0) (2.8.64)"; RC=1; }
echo "== admin pages"
rm -f $C; get login.php >/dev/null; post login.php -d username=admin -d password=TestPassword123 >/dev/null
for r in stop_types stop_acts stop_folk stop_tiers stop_sets stop_adoptions locations; do echo "admin crud $r -> $(get "admin/crud.php?r=$r")  rows=$(grep -c '<tr' $H)"; done
dbx "INSERT INTO landmark_runs (user_id, landmark_id, exp_id, kind, outcome, level, depth, stages, started_at, ended_at) SELECT (SELECT id FROM users WHERE username='sprout'), id, 987654, 'delve', 'cleared', 3, 4, 5, '2026-01-01 00:00:00', '2026-01-01 00:10:00' FROM landmarks LIMIT 1"
code=$(get "admin/crud.php?r=landmark_runs"); echo "admin landmark_runs -> $code"; { [ "$code" = 200 ] && grep -q 'cleared' $H && grep -q 'sprout' $H; } || { echo "FAIL admin delve and lair runs list (v2.5.97)"; RC=1; }
echo "admin livingstops -> $(get admin/livingstops.php)  rows=$(grep -c "<tr" $H) missing=$(grep -c "missing:" $H)"; [ "$(grep -c "<tr" $H)" -ge 20 ] && [ "$(grep -c "missing:" $H)" = 0 ] || { echo "FAIL admin/livingstops.php (v2.5.72)"; RC=1; }
echo "admin buildplans -> $(get admin/buildplans.php)  rows=$(grep -c "<tr" $H)"; { [ "$(grep -c "<tr" $H)" -ge 60 ] && ! grep -q "No landmark of this name" $H && grep -q "Build plans" $H; } || { echo "FAIL admin/buildplans.php lists every plan (2.7.06)"; RC=1; }
echo "admin roadlines -> $(get admin/roadlines.php)  rows=$(grep -c "<tr" $H)"; { [ "$(grep -c "<tr" $H)" -ge 20 ] && grep -q "Road lines" $H && ! grep -qi "fatal error" $H; } || { echo "FAIL admin/roadlines.php lists the road lines (2.7.06)"; RC=1; }
get admin/settings.php >/dev/null; for k in stop_adopt_limit stop_daypart_force; do grep -q "name=\"s\[$k\]\"" $H && echo "  setting $k" || echo "  MISSING setting $k"; done
for k in stop_slots stop_daily_cap stop_daily_total stop_rest_daily; do grep -q "name=\"s\[$k\]\"" $H && { echo "FAIL retired setting $k is still in admin (2.8.60)"; RC=1; } || echo "  retired setting $k gone"; done
echo "== php log"
grep -iE 'fatal|warning|notice|deprecated' $LOG || echo "(none)"
exit $RC
