#!/usr/bin/env bash
# Stop jobs v2 (claude/plan-stop-jobs-v2.md):
#  1. tests/stop_jobs_v2.php: Do here is three jobs + Rest + the inn, no services / signature / tier acts, the nap rule, Larder, Cheer, templates, old worlds, Journey acts
#  2. HTTP: the Larder hand-over and the nap through town.php (do=local): four posts at once from two sessions take the goods once and nap once; the stop page shows the three cards
# Usage: stop_jobs_v2.sh GAME PORT ROUTER (a walk.sh install with the DEFAULT settings: ci_suites.sh lists it in HOLLOW_ON_SUITES; player "sprout")
GAME=$1; PORT=${2:-8897}; ROUTER=${3:-$(dirname "$0")/router.php}
HERE=$(cd "$(dirname "$0")" && pwd)
FAILS=0
ck() { if [ "$2" = "$3" ]; then echo "ok   $1"; else echo "FAIL $1 (got '$2', want '$3')"; FAILS=$((FAILS+1)); fi; }
OUT=$(php -d error_reporting=-1 -d display_errors=1 -d session.save_path=/tmp "$HERE/stop_jobs_v2.php" "$GAME" 2>&1)
echo "$OUT"
[ "$(echo "$OUT" | tail -1)" = ok ] || FAILS=$((FAILS+1))
echo "$OUT" | grep -qE "^(PHP )?(Warning|Notice|Deprecated|Fatal error)" && { echo "FAIL stop_jobs_v2.php printed PHP warnings"; FAILS=$((FAILS+1)); }

BASE=http://127.0.0.1:$PORT; TD=$(mktemp -d); LOG=$TD/php.log
PHP_CLI_SERVER_WORKERS=4 php -d session.save_path=/tmp -S 127.0.0.1:$PORT -t "$GAME" "$ROUTER" >$LOG 2>&1 & PID=$!
trap "kill $PID 2>/dev/null; rm -rf \"$TD\"" EXIT
for _ in $(seq 1 50); do curl -s -o /dev/null "$BASE/login.php" && break; sleep 0.2; done
cat > $TD/h.php <<'PHP'
<?php
// "setup" = sprout at the first CB village (not home), energy 10, nothing napped, the goods of Larder stage 1 in the Satchel, fresh job rows. "state" = "larder:brought goods-left naps energy"
$_SERVER['SCRIPT_NAME'] = '/index.php';
require $argv[1] . '/includes/bootstrap.php';
foreach (['adventure', 'stops', 'stop_marks', 'repair_needs'] as $f) require_once APP_ROOT . '/includes/' . $f . '.php';
$uid = (int)q_val("SELECT id FROM users WHERE username = 'sprout'");
$home = (int)q_val('SELECT home_village_id FROM users WHERE id = ?', [$uid]);
$l = q_one("SELECT l.* FROM locations l JOIN regions g ON g.id = l.region_id WHERE g.code = 'CB' AND l.kind = 'village' AND l.id <> ? ORDER BY l.id LIMIT 1", [$home]);
$lid = (int)$l['id'];
$def = stop_job2_def($l, 'larder');
if (($argv[2] ?? '') === 'setup') {
    foreach (['stop_marks_open' => '1', 'stop_jobs_on' => '1', 'game_clock_on' => '1', 'event_chance' => '100000', 'nap_max_per_day' => '2'] as $k => $v) set_setting($k, $v);
    q("UPDATE expeditions SET status = 'done' WHERE user_id = ? AND status = 'active'", [$uid]);
    q('UPDATE users SET location_id = ?, region_id = ?, energy = 2, tour_step = 0, guest = 0, game_minute = 600, carry_minutes = 0, nap_day = NULL, nap_count = 0 WHERE id = ?', [$lid, (int)$l['region_id'], $uid]);
    foreach (['stop_prog', 'stop_marks', 'stop_log'] as $t) q("DELETE FROM $t WHERE user_id = ?", [$uid]);
    if (!q_val('SELECT 1 FROM stop_stamps WHERE user_id = ? AND location_id = ?', [$uid, $lid])) db_insert('stop_stamps', ['user_id' => $uid, 'location_id' => $lid, 'first_at' => now(), 'visits' => 1]);
    foreach ($def['stages'][0]['items'] as [$s, $q]) { q('DELETE FROM user_items WHERE user_id = ? AND item_id = ?', [$uid, item_id_by_slug($s)]); give_item($uid, item_id_by_slug($s), $q); }
    echo "ok\n"; exit;
}
$left = 0;
foreach ($def['stages'][0]['items'] as [$s, $q]) $left += (int)q_val('SELECT qty FROM user_items WHERE user_id = ? AND item_id = ?', [$uid, item_id_by_slug($s)]);
$u = q_one('SELECT * FROM users WHERE id = ?', [$uid]);
echo implode(' ', [stop_job2_raw($uid, $lid, 'larder')['brought'], $left, gclock_naps_today($u), (int)$u['energy']]), "\n";
PHP
H() { php -d session.save_path=/tmp $TD/h.php "$GAME" "$@"; }
J=$TD/jar; J2=$TD/jar2
tok() { grep -o 'name="csrf" value="[^"]*"' "$1" | head -1 | sed 's/.*value="\([^"]*\)".*/\1/'; }
login() { curl -s -c $1 -b $1 "$BASE/login.php" -o $TD/l.html; curl -s -c $1 -b $1 -X POST "$BASE/login.php" --data-urlencode "csrf=$(tok $TD/l.html)" -d username=sprout --data-urlencode 'password=TestPass123!' -o /dev/null; }
login $J; login $J2

echo "== HTTP: the stop page"
H setup >/dev/null
curl -s -b $J -c $J "$BASE/town.php" -o $TD/t.html -w '%{http_code}' > $TD/code
ck 'town.php renders the stop' "$(cat $TD/code)" 200
for w in 'Repair job' 'Stock the larder' 'Help a local' 'Take a nap'; do ck "the stop page shows: $w" "$(grep -c "$w" $TD/t.html | sed 's/^[1-9][0-9]*$/1+/')" "1+"; done
ck 'no For sale, no Services shelf' "$(grep -c 'jobserv\|>🛒 For sale' $TD/t.html)" 0

echo "== HTTP: four posts at once from two sessions"
read -r BR LEFT NAPS EN <<<"$(H state)"
ck 'before: not brought, goods in the Satchel, no nap' "$BR $NAPS" "0 0"
C1=$(tok $TD/t.html); curl -s -b $J2 "$BASE/town.php" -o $TD/t2.html; C2=$(tok $TD/t2.html)
CP=""
curl -s -b $J -X POST "$BASE/town.php" -d do=local -d kind=_job_bring -d job=larder -d _n=1 --data-urlencode "csrf=$C1" -o /dev/null & CP="$CP $!"
curl -s -b $J2 -X POST "$BASE/town.php" -d do=local -d kind=_job_bring -d job=larder -d _n=2 --data-urlencode "csrf=$C2" -o /dev/null & CP="$CP $!"
curl -s -b $J -X POST "$BASE/town.php" -d do=local -d kind=_rest -d _n=3 --data-urlencode "csrf=$C1" -o /dev/null & CP="$CP $!"
curl -s -b $J2 -X POST "$BASE/town.php" -d do=local -d kind=_rest -d _n=4 --data-urlencode "csrf=$C2" -o /dev/null & CP="$CP $!"
wait $CP
read -r BR LEFT NAPS EN <<<"$(H state)"
ck 'brought once (goods taken once), one nap' "$BR $LEFT $NAPS" "1 0 1"
echo "== HTTP: an in-place post (card=do) comes back as the card"
H setup >/dev/null
curl -s -b $J -c $J "$BASE/town.php" -o $TD/t.html
R=$(curl -s -b $J -X POST "$BASE/town.php" -H 'X-Requested-With: fetch' -d do=local -d kind=_rest -d card=do --data-urlencode "csrf=$(tok $TD/t.html)")
ck 'JSON with the card and ok' "$(echo "$R" | php -r '$j=json_decode(stream_get_contents(STDIN),true); echo ($j["ok"]??0) && strpos($j["html"]??"","jobp--svc")!==false ? "yes":"no";')" yes
grep -qE "(Warning|Notice|Fatal error)" $LOG && { echo "FAIL php server log has warnings"; grep -E "(Warning|Notice|Fatal error)" $LOG | head -3; FAILS=$((FAILS+1)); }
[ $FAILS -eq 0 ] && echo ok || echo "$FAILS FAILED"
exit $FAILS
