#!/usr/bin/env bash
# Stop jobs (claude/plan-stop-jobs.md):
#  1. tests/stop_jobs.php: the rules of includes/stop_jobs.php (the 166 stops and their fixed pool, bring, work, the latch, bars, havens, old worlds, switch off)
#  2. HTTP: the bring through game/crate.php and through town.php (do=local, kind=_job_bring), a work session through town.php (kind=_job_work);
#     posts at once from two sessions take the items once, pay once, charge once and never skip a stage
# Usage: stop_jobs.sh GAME PORT ROUTER (a walk.sh install with the DEFAULT settings: ci_suites.sh lists it in HOLLOW_ON_SUITES; player "sprout")
GAME=$1; PORT=${2:-8897}; ROUTER=${3:-$(dirname "$0")/router.php}
HERE=$(cd "$(dirname "$0")" && pwd)
FAILS=0
ck() { if [ "$2" = "$3" ]; then echo "ok   $1"; else echo "FAIL $1 (got '$2', want '$3')"; FAILS=$((FAILS+1)); fi; }
OUT=$(php -d error_reporting=-1 -d display_errors=1 -d session.save_path=/tmp "$HERE/stop_jobs.php" "$GAME" 2>&1)
echo "$OUT"
[ "$(echo "$OUT" | tail -1)" = ok ] || FAILS=$((FAILS+1))
echo "$OUT" | grep -qE "^(PHP )?(Warning|Notice|Deprecated|Fatal error)" && { echo "FAIL stop_jobs.php printed PHP warnings"; FAILS=$((FAILS+1)); }

BASE=http://127.0.0.1:$PORT; TD=$(mktemp -d); LOG=$TD/php.log
PHP_CLI_SERVER_WORKERS=4 php -d session.save_path=/tmp -S 127.0.0.1:$PORT -t "$GAME" "$ROUTER" >$LOG 2>&1 & PID=$!
trap "kill $PID 2>/dev/null; rm -rf \"$TD\"" EXIT
for _ in $(seq 1 50); do curl -s -o /dev/null "$BASE/login.php" && break; sleep 0.2; done
cat > $TD/h.php <<'PHP'
<?php
// "setup [brought]" = sprout at the first CB village (tier 3, not home), a fresh job (stage 0), no free crates, 4 Driftwood; with "brought" the
//   materials are in and 3 of 4 units are done (the next session finishes stage 1). Prints the location id.
// "state" = "stage brought units driftwood xp energy bar job_bring-rows job_work-rows"; "away" = sprout at the home village
$_SERVER['SCRIPT_NAME'] = '/index.php';
require $argv[1] . '/includes/bootstrap.php';
foreach (['adventure', 'stops', 'stop_marks', 'repair_needs'] as $f) require_once APP_ROOT . '/includes/' . $f . '.php';
$uid = (int)q_val("SELECT id FROM users WHERE username = 'sprout'");
$home = (int)q_val('SELECT home_village_id FROM users WHERE id = ?', [$uid]);
$l = q_one("SELECT l.* FROM locations l JOIN regions g ON g.id = l.region_id WHERE g.code = 'CB' AND l.kind = 'village' AND l.id <> ? ORDER BY l.id LIMIT 1", [$home]);
$lid = (int)$l['id'];
$dw = (int)q_val("SELECT id FROM items WHERE slug = 'driftwood'");
$cmd = $argv[2] ?? '';
if ($cmd === 'setup') {
    foreach (['stop_marks_open' => '1', 'stop_jobs_on' => '1', 'stop_art_states_open' => '1', 'repair_items_on' => '1', 'game_clock_on' => '1', 'event_chance' => '100000'] as $k => $v) set_setting($k, $v);
    q("UPDATE expeditions SET status = 'done' WHERE user_id = ? AND status = 'active'", [$uid]);
    q('UPDATE users SET location_id = ?, region_id = ?, energy = 30, tour_step = 0, guest = 0, game_minute = 600, carry_minutes = 0 WHERE id = ?', [$lid, (int)$l['region_id'], $uid]);
    foreach (['stop_prog', 'stop_marks', 'stop_log'] as $t) q("DELETE FROM $t WHERE user_id = ?", [$uid]);
    if (!q_val('SELECT 1 FROM stop_stamps WHERE user_id = ? AND location_id = ?', [$uid, $lid])) db_insert('stop_stamps', ['user_id' => $uid, 'location_id' => $lid, 'first_at' => now(), 'visits' => 1]);
    db_insert('stop_prog', ['user_id' => $uid, 'location_id' => 0, 'k' => 'gatefree', 'n' => 99, 'data' => '{"old":0}', 'updated_at' => now()]);
    stop_prog_set($uid, $lid, 'job:v', 1);
    if (($argv[3] ?? '') === 'brought') { stop_prog_set($uid, $lid, 'job:brought', 1); stop_prog_set($uid, $lid, 'job:units', 3); stop_prog_set($uid, $lid, 'meter:repairs', 24, ['d' => gclock_my_date(), 'mk' => 1]); }
    q('DELETE FROM user_items WHERE user_id = ? AND item_id = ?', [$uid, $dw]);
    give_item($uid, $dw, 4);
    echo $lid, "\n"; exit;
}
if ($cmd === 'state') {
    $n = fn(string $k) => (int)q_val('SELECT n FROM stop_prog WHERE user_id = ? AND location_id = ? AND k = ?', [$uid, $lid, $k]);
    $rows = fn(string $act) => (int)q_val('SELECT COUNT(*) FROM stop_log WHERE user_id = ? AND location_id = ? AND act = ?', [$uid, $lid, $act]);
    echo implode(' ', [$n('job:stage'), $n('job:brought'), $n('job:units'), (int)q_val('SELECT qty FROM user_items WHERE user_id = ? AND item_id = ?', [$uid, $dw]),
        (int)q_val('SELECT xp FROM users WHERE id = ?', [$uid]), (int)q_val('SELECT energy FROM users WHERE id = ?', [$uid]), $n('meter:repairs'), $rows('job_bring'), $rows('job_work')]), "\n"; exit;
}
if ($cmd === 'oldworld') {   // an old world: sprout at an NA village (tier 1, not home) with Repairs held at 99, gate 100 unpaid, one of Wren's free crates left, no job rows yet. Prints the location id.
    foreach (['stop_marks_open' => '1', 'stop_jobs_on' => '1', 'stop_art_states_open' => '1', 'repair_items_on' => '1', 'repair_free_gates' => '4', 'game_clock_on' => '1', 'event_chance' => '100000'] as $k => $v) set_setting($k, $v);
    $o = q_one("SELECT l.* FROM locations l JOIN regions g ON g.id = l.region_id WHERE g.code = 'NA' AND l.kind = 'village' AND l.id <> ? ORDER BY l.id LIMIT 1", [$home]);
    $oid = (int)$o['id'];
    q("UPDATE expeditions SET status = 'done' WHERE user_id = ? AND status = 'active'", [$uid]);
    q('UPDATE users SET location_id = ?, region_id = ?, energy = 30, tour_step = 0, guest = 0, game_minute = 600, carry_minutes = 0 WHERE id = ?', [$oid, (int)$o['region_id'], $uid]);
    foreach (['stop_prog', 'stop_marks', 'stop_log'] as $t) q("DELETE FROM $t WHERE user_id = ?", [$uid]);
    db_insert('stop_prog', ['user_id' => $uid, 'location_id' => 0, 'k' => 'gatefree', 'n' => 3, 'data' => '{"old":0}', 'updated_at' => now()]);
    stop_prog_set($uid, $oid, 'meter:repairs', 99, ['d' => gclock_my_date(), 'mk' => 1]);
    stop_prog_set($uid, $oid, 'gate:repairs', 0);
    echo $oid, "\n"; exit;
}
if ($cmd === 'oldstate') {   // "latched(0/1) job:stage gatefree" of the old-world village
    $oid = (int)$argv[3];
    echo (int)(bool)q_val("SELECT 1 FROM stop_marks WHERE user_id = ? AND location_id = ? AND bar = 'repairs'", [$uid, $oid]), ' ', (int)q_val("SELECT n FROM stop_prog WHERE user_id = ? AND location_id = ? AND k = 'job:stage'", [$uid, $oid]), ' ',
        (int)q_val("SELECT n FROM stop_prog WHERE user_id = ? AND location_id = 0 AND k = 'gatefree'", [$uid]), "\n"; exit;
}
if ($cmd === 'away') { q('UPDATE users SET location_id = ? WHERE id = ?', [$home, $uid]); echo "ok\n"; exit; }
PHP
H() { php -d session.save_path=/tmp $TD/h.php "$GAME" "$@"; }
J=$TD/jar; J2=$TD/jar2
tok() { grep -o 'name="csrf" value="[^"]*"' "$1" | head -1 | sed 's/.*value="\([^"]*\)".*/\1/'; }
login() { curl -s -c $1 -b $1 "$BASE/login.php" -o $TD/l.html; curl -s -c $1 -b $1 -X POST "$BASE/login.php" --data-urlencode "csrf=$(tok $TD/l.html)" -d username=sprout --data-urlencode 'password=TestPass123!' -o /dev/null; }
login $J; login $J2   # two sessions, so requests at once are not queued on one session lock
flashes() { grep -oE '(class="flash (ok|err)"[^>]*>|<li class="ml (ok|err) new">|<span class="mlpeek">)[^<]*(<img[^>]*>[^<]*)*' "$1" | sed 's/<[^>]*>//g'; }
page() { curl -s -b $1 -c $1 "$BASE/here.php" -o $2 -w '%{http_code}'; }

echo "== HTTP: the bring through crate.php"
LID=$(H setup)
ck 'here.php renders at a job place' "$(page $J $TD/p.html)" 200
C1=$(tok $TD/p.html)
read -r ST BR UN DW X0 EN BAR NB NW <<<"$(H state)"
ck 'before: stage 0, not brought, 4 Driftwood' "$ST $BR $DW" "0 0 4"
ck 'POST crate.php: redirect back to here.php#crate' "$(curl -s -b $J -c $J -X POST "$BASE/crate.php" -d loc=$LID -d back=here.php --data-urlencode "csrf=$C1" -o /dev/null -w '%{http_code} %{redirect_url}' | sed 's|http://[^/]*/||')" "302 here.php#crate"
page $J $TD/p2.html >/dev/null
ck 'flash: the materials are handed over' "$(flashes $TD/p2.html | grep -m1 -c 'You hand over the materials')" 1
read -r ST BR UN DW X EN BAR NB NW <<<"$(H state)"
ck 'brought, 4 Driftwood taken, +30 XP, one job_bring row' "$ST $BR $DW $((X - X0)) $NB" "0 1 0 30 1"
sleep 2.2   # past the double-tap window: a back-button resend
curl -s -b $J -c $J -X POST "$BASE/crate.php" -d loc=$LID -d back=here.php --data-urlencode "csrf=$(tok $TD/p2.html)" -o /dev/null
page $J $TD/p3.html >/dev/null
ck 'resend: "Already handed over."' "$(flashes $TD/p3.html | grep -m1 -c 'Already handed over.')" 1
read -r ST BR UN DW X EN BAR NB NW <<<"$(H state)"
ck 'resend: nothing more taken or paid' "$ST $BR $DW $((X - X0)) $NB" "0 1 0 30 1"
H away >/dev/null
H setup >/dev/null; H away >/dev/null
page $J $TD/p.html >/dev/null
curl -s -b $J -c $J -X POST "$BASE/crate.php" -d loc=$LID -d back=here.php -d _n=away --data-urlencode "csrf=$(tok $TD/p.html)" -o /dev/null
read -r ST BR UN DW X EN BAR NB NW <<<"$(H state)"
ck 'standing elsewhere: nothing taken' "$BR $DW" "0 4"
ck 'no CSRF token: 400' "$(curl -s -b $J -X POST "$BASE/crate.php" -d loc=$LID -o /dev/null -w '%{http_code}')" 400

echo "== four bring posts at once from two sessions (crate.php and town.php)"
H setup >/dev/null
X0=$(H state | cut -d' ' -f5)
page $J $TD/p.html >/dev/null; page $J2 $TD/q.html >/dev/null
C1=$(tok $TD/p.html); C2=$(tok $TD/q.html)
CP=""
curl -s -b $J -X POST "$BASE/crate.php" -d loc=$LID -d _n=1 --data-urlencode "csrf=$C1" -o /dev/null & CP="$CP $!"
curl -s -b $J2 -X POST "$BASE/crate.php" -d loc=$LID -d _n=2 --data-urlencode "csrf=$C2" -o /dev/null & CP="$CP $!"
curl -s -b $J -X POST "$BASE/town.php" -d do=local -d kind=_job_bring -d _n=3 --data-urlencode "csrf=$C1" -o /dev/null & CP="$CP $!"
curl -s -b $J2 -X POST "$BASE/town.php" -d do=local -d kind=_job_bring -d _n=4 --data-urlencode "csrf=$C2" -o /dev/null & CP="$CP $!"
wait $CP
read -r ST BR UN DW X EN BAR NB NW <<<"$(H state)"
ck 'the items once, XP once, brought once, one log row' "$ST $BR $DW $((X - X0)) $NB" "0 1 0 30 1"

echo "== a work session through town.php, then four at once"
page $J $TD/p.html >/dev/null
E0=$(H state | cut -d' ' -f6)
ck 'POST town.php do=local kind=_job_work: redirect' "$(curl -s -b $J -c $J -X POST "$BASE/town.php" -d do=local -d kind=_job_work -d opt=0 -d back=here.php --data-urlencode "csrf=$(tok $TD/p.html)" -o /dev/null -w '%{http_code}')" 302
read -r ST BR UN DW X EN BAR NB NW <<<"$(H state)"
ck 'one session: 2 energy, one job_work row' "$((E0 - EN)) $NW" "2 1"
ck 'one session: 1 or 2 units, the bar follows' "$([ "$UN $BAR" = "1 8" ] || [ "$UN $BAR" = "2 16" ] && echo yes || echo "$UN $BAR")" yes
H setup brought >/dev/null
page $J $TD/p.html >/dev/null; page $J2 $TD/q.html >/dev/null
C1=$(tok $TD/p.html); C2=$(tok $TD/q.html)
E0=$(H state | cut -d' ' -f6)
CP=""
for i in 1 2; do
  curl -s -b $J -X POST "$BASE/town.php" -d do=local -d kind=_job_work -d opt=0 -d _n=a$i --data-urlencode "csrf=$C1" -o /dev/null & CP="$CP $!"
  curl -s -b $J2 -X POST "$BASE/town.php" -d do=local -d kind=_job_work -d opt=1 -d _n=b$i --data-urlencode "csrf=$C2" -o /dev/null & CP="$CP $!"
done
wait $CP
read -r ST BR UN DW X EN BAR NB NW <<<"$(H state)"
ck 'four work posts at once: one session charged, one log row' "$((E0 - EN)) $NW" "2 1"
ck 'four work posts at once: stage 1 done once (stage 1, not brought, 0 units, bar 34), no stage skipped' "$ST $BR $UN $BAR" "1 0 0 34"
echo "== HTTP: an old world, the first page at a village held at 99 with a free crate left (plan section 7): Wren pays the bring, the kept work finishes the job"
OID=$(H oldworld)
ck 'before the page: not latched, no job rows, 3 free crates used' "$(H oldstate $OID)" "0 0 3"
ck 'town.php renders' "$(curl -s -b $J -c $J "$BASE/town.php" -o $TD/o.html -w '%{http_code}')" 200
ck 'after the page: latched, the job at stage 3, the 4th free crate used' "$(H oldstate $OID)" "1 3 4"
ck 'the job card says it is done' "$(grep -c 'id="repairjob"[^>]*data-job="done"' $TD/o.html)" 1
ck 'the page says why: the line about Wren leaving the materials, once' "$(grep -o 'Wren left the materials for [^<]*' $TD/o.html | sort -u | wc -l | tr -d ' ')" 1
ck '...and the line that Repairs is mended for good, with the perk' "$(grep -o 'jobp-note">[^<]*\(<img[^>]*>\)\?[^<]*Repairs is mended at [^<]*, for good\.' $TD/o.html | wc -l | tr -d ' ')" 1   # the 🌟 is drawn as an icon where the art is there
curl -s -b $J -c $J "$BASE/town.php" -o $TD/o2.html
ck 'the next page does not say it again' "$(grep -c 'Wren left the materials for' $TD/o2.html)" 0
if grep -qE 'PHP (Warning|Notice|Deprecated|Fatal)' $LOG; then grep -E 'PHP (Warning|Notice|Deprecated|Fatal)' $LOG | head -5 | sed 's/^/FAIL php log: /'; FAILS=$((FAILS+1)); fi
[ "$FAILS" -eq 0 ] && echo "stop_jobs ok" || echo "$FAILS FAILED"
[ "$FAILS" -eq 0 ]
