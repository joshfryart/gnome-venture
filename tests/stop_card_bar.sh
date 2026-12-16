#!/bin/bash
# 2.9.81 the stop-state card (includes/stop_art.php stop_art_card_html, assets/hubscene.js gvSartBars / gvSartTake): a real browser (Playwright) at a
# village, Repairs set low, does the Repair job's work day from its Do here card (3.0.05: the only thing at a job place that feeds Repairs; posted in place, no page swap) and sees the card's bar fill grow through the
# transition; then raises Repairs on the server and asks for an in-place page swap (gvRefresh): the bar slides again. Run after walk.sh (player "sprout").
# Usage: tests/stop_card_bar.sh GAME_DIR PORT ROUTER    SHOTS=dir also saves screenshots.
HERE=$(cd "$(dirname "$0")" && pwd)
GAME=$1; PORT=${2:-9760}; ROUTER=${3:-$HERE/router.php}; BASE=http://127.0.0.1:$PORT
TD=$(mktemp -d)
php -d session.save_path=/tmp -S 127.0.0.1:$PORT -t "$GAME" "$ROUTER" >$TD/php.log 2>&1 & PID=$!
trap "kill $PID 2>/dev/null; rm -rf $TD" EXIT
for _ in $(seq 1 50); do curl -s -o /dev/null "$BASE/login.php" && break; sleep 0.2; done
cat > $TD/h.php <<'PHP'
<?php
// helper: "list" = the job-place villages (not home): "lid"; "go LID" = put sprout there with Repairs 5 (the repair job at stage 1, materials already
// handed over, no work done), a clean day log and a stamp; "set LID N" = Repairs N there
$_SERVER['SCRIPT_NAME'] = '/index.php';
require $argv[1] . '/includes/bootstrap.php';
foreach (['adventure', 'stops', 'stop_jobs', 'local', 'stop_marks'] as $f) require_once APP_ROOT . '/includes/' . $f . '.php';
$uid = (int)q_val("SELECT id FROM users WHERE username = 'sprout'");
$go = function (array $l) use ($uid) { q('UPDATE users SET location_id = ?, region_id = ?, energy = 40, tour_step = 0, guest = 0 WHERE id = ?', [(int)$l['id'], (int)$l['region_id'], $uid]); };
$cmd = $argv[2] ?? '';
if ($cmd === 'set') { stop_prog_set($uid, (int)$argv[3], 'meter:repairs', (int)$argv[4], ['d' => gclock_my_date(), 'mk' => 1]); echo "ok\n"; exit; }
if ($cmd === 'go') {
    $l = q_one('SELECT * FROM locations WHERE id = ?', [(int)$argv[3]]); $go($l);
    q('DELETE FROM stop_log WHERE user_id = ? AND location_id = ?', [$uid, (int)$l['id']]);
    q('DELETE FROM stop_marks WHERE user_id = ? AND location_id = ?', [$uid, (int)$l['id']]);
    if (!q_val('SELECT 1 FROM stop_stamps WHERE user_id = ? AND location_id = ?', [$uid, (int)$l['id']])) db_insert('stop_stamps', ['user_id' => $uid, 'location_id' => (int)$l['id'], 'first_at' => now(), 'visits' => 1]);
    // the repair job: stage 1, this stage's materials handed over, no units yet: one work day moves the bar (5 is below what any session gives)
    $lid = (int)$l['id'];
    stop_prog_set($uid, $lid, 'meter:repairs', 5, ['d' => gclock_my_date(), 'mk' => 1, 'job' => 1]);
    foreach (['stage' => 0, 'brought' => 1, 'units' => 0, 'v' => 1] as $k => $n) stop_job_put($uid, $lid, $k, $n);
    q("DELETE FROM stop_log WHERE user_id = ? AND location_id = ?", [$uid, $lid]);
    if (rb_load('repair_needs')) {   // 2.9.90 repair crates: no free crate left and the crate's items in the satchel, so the card shows the Hand in row
        q("DELETE FROM stop_prog WHERE user_id = ? AND (k LIKE 'gate%' OR (location_id = 0 AND k = 'gatefree'))", [$uid]);
        db_insert('stop_prog', ['user_id' => $uid, 'location_id' => 0, 'k' => 'gatefree', 'n' => 99, 'data' => '{"old":0}', 'updated_at' => now()]);
        $pl = repair_plan($uid, $l);
        foreach ((array)($pl['gates'][repair_next_gate($pl, repair_gate_paid($uid, $l))] ?? []) as [$t, $n]) if (in_array($t, ['a', 'b'], true)) give_item($uid, (int)q_val('SELECT id FROM items WHERE slug = ?', [repair_locals($pl['code'])[$t]]), $n);
    }
    echo "ok\n"; exit;
}
// stop jobs v2 (claude/plan-stop-jobs-v2.md): the Repair job's card is the thing at a village that feeds Repairs (the job's own rules are in stop_jobs.sh)
foreach (['stop_marks_open' => '1', 'stop_art_states_open' => '1', 'nav_dock' => '1'] as $k => $v) set_setting($k, $v);
q("UPDATE expeditions SET status = 'done' WHERE user_id = ? AND status = 'active'", [$uid]);
$home = (int)q_val('SELECT home_village_id FROM users WHERE id = ?', [$uid]);
foreach (q("SELECT * FROM locations WHERE kind = 'village' AND id <> ? ORDER BY id", [$home])->fetchAll() as $l) {
    if (!stop_is_place($l) || !stop_job_place($l)) continue;
    echo $l['id'], "\n";
}
PHP
H() { php -d session.save_path=/tmp $TD/h.php "$GAME" "$@"; }
C=$TD/ck; csrf() { grep -o 'name="csrf" value="[^"]*"' "$1" | head -1 | sed 's/.*value="\([^"]*\)".*/\1/'; }
curl -s -c $C -b $C "$BASE/login.php" > $TD/p.html; curl -s -c $C -b $C -X POST "$BASE/login.php" --data-urlencode "csrf=$(csrf $TD/p.html)" -d username=sprout -d 'password=TestPass123!' -o /dev/null
LID=""; SLUG="_job_repairs"
while read -r lid; do   # the first job-place village whose Here page has the Repair job's Do here card
  H go "$lid" >/dev/null; curl -s -c $C -b $C "$BASE/here.php" > $TD/p.html
  grep -q 'class="doblock jobblock" data-slug="_job_repairs"' $TD/p.html && { LID=$lid; break; }
done < <(H list)
echo "village and act: $LID $SLUG"
[ -n "$LID" ] || { echo "FAIL no job-place village with a Repair job card in Do here"; exit 1; }
H go "$LID" >/dev/null
if ! node -e "require('playwright')" 2>/dev/null; then echo "note: Playwright not installed, browser part skipped"; echo ok; exit 0; fi
OUT=$(BASE=$BASE GAME=$GAME HELPER=$TD/h.php LID=$LID SLUG=$SLUG SHOTS=${SHOTS:-} node "$HERE/stop_card_bar.js" 2>&1); RC=$?
echo "$OUT"
grep -E 'PHP (Warning|Notice|Fatal|Deprecated)' $TD/php.log && { echo "FAIL PHP warnings in the server log"; exit 1; }
echo "$OUT" | grep -q '^BAR OK' || { echo "FAIL stop_card_bar browser check"; exit 1; }
echo ok
