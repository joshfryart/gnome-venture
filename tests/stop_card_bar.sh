#!/bin/bash
# 2.9.81 the stop-state card (includes/stop_art.php stop_art_card_html, assets/hubscene.js gvSartBars / gvSartTake): a real browser (Playwright) at a
# village, Repairs set low, does a Do here activity that feeds Repairs (posted in place, no page swap) and sees the card's bar fill grow through the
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
// helper: "list" = villages (not home) and the acts on offer there that feed Repairs first: "lid slug slug ..."; "go LID" = put sprout there with Repairs 20,
// a clean day log and a stamp; "set LID N" = Repairs N there
$_SERVER['SCRIPT_NAME'] = '/index.php';
require $argv[1] . '/includes/bootstrap.php';
foreach (['adventure', 'stops', 'local', 'stop_marks'] as $f) require_once APP_ROOT . '/includes/' . $f . '.php';
$uid = (int)q_val("SELECT id FROM users WHERE username = 'sprout'");
$go = function (array $l) use ($uid) { q('UPDATE users SET location_id = ?, region_id = ?, energy = 40, tour_step = 0, guest = 0 WHERE id = ?', [(int)$l['id'], (int)$l['region_id'], $uid]); };
$cmd = $argv[2] ?? '';
if ($cmd === 'set') { stop_prog_set($uid, (int)$argv[3], 'meter:repairs', (int)$argv[4], ['d' => gclock_my_date(), 'mk' => 1]); echo "ok\n"; exit; }
if ($cmd === 'go') {
    $l = q_one('SELECT * FROM locations WHERE id = ?', [(int)$argv[3]]); $go($l);
    q('DELETE FROM stop_log WHERE user_id = ? AND location_id = ?', [$uid, (int)$l['id']]);
    q('DELETE FROM stop_marks WHERE user_id = ? AND location_id = ?', [$uid, (int)$l['id']]);
    if (!q_val('SELECT 1 FROM stop_stamps WHERE user_id = ? AND location_id = ?', [$uid, (int)$l['id']])) db_insert('stop_stamps', ['user_id' => $uid, 'location_id' => (int)$l['id'], 'first_at' => now(), 'visits' => 1]);
    stop_prog_set($uid, (int)$l['id'], 'meter:repairs', 20, ['d' => gclock_my_date(), 'mk' => 1]);
    if (rb_load('repair_needs')) {   // 2.9.90 repair crates: no free crate left and the crate's items in the satchel, so the card shows the Hand in row
        q("DELETE FROM stop_prog WHERE user_id = ? AND (k LIKE 'gate%' OR (location_id = 0 AND k = 'gatefree'))", [$uid]);
        db_insert('stop_prog', ['user_id' => $uid, 'location_id' => 0, 'k' => 'gatefree', 'n' => 99, 'data' => '{"old":0}', 'updated_at' => now()]);
        $pl = repair_plan($uid, $l);
        foreach ((array)($pl['gates'][repair_next_gate($pl, repair_gate_paid($uid, $l))] ?? []) as [$t, $n]) if (in_array($t, ['a', 'b'], true)) give_item($uid, (int)q_val('SELECT id FROM items WHERE slug = ?', [repair_locals($pl['code'])[$t]]), $n);
    }
    echo "ok\n"; exit;
}
// stop jobs (claude/plan-stop-jobs.md): this suite is about an act that feeds Repairs and the crate row on the card, which a village only has with stop_jobs_on 0
// (the job's own card and its in-place bar are covered by stop_jobs.sh)
foreach (['stop_marks_open' => '1', 'stop_art_states_open' => '1', 'nav_dock' => '1', 'stop_jobs_on' => '0'] as $k => $v) set_setting($k, $v);
q("UPDATE expeditions SET status = 'done' WHERE user_id = ? AND status = 'active'", [$uid]);
$home = (int)q_val('SELECT home_village_id FROM users WHERE id = ?', [$uid]);
foreach (q("SELECT * FROM locations WHERE kind = 'village' AND id <> ? ORDER BY id", [$home])->fetchAll() as $l) {
    if (!stop_is_place($l)) continue;
    $go($l);
    $slugs = [];
    foreach (stop_pool($l, null, $uid)['offer'] as $a) if (mark_act_bars($a, stop_type_of($l))[0] === 'repairs' && !in_array((string)$a['kind'], ['buy', 'snack'], true)) $slugs[] = (string)$a['slug'];
    if ($slugs) echo $l['id'], ' ', implode(' ', $slugs), "\n";
}
PHP
H() { php -d session.save_path=/tmp $TD/h.php "$GAME" "$@"; }
C=$TD/ck; csrf() { grep -o 'name="csrf" value="[^"]*"' "$1" | head -1 | sed 's/.*value="\([^"]*\)".*/\1/'; }
curl -s -c $C -b $C "$BASE/login.php" > $TD/p.html; curl -s -c $C -b $C -X POST "$BASE/login.php" --data-urlencode "csrf=$(csrf $TD/p.html)" -d username=sprout -d 'password=TestPass123!' -o /dev/null
LID=""; SLUG=""
while read -r lid slugs; do   # the first village whose Here picture shows a Do here card that feeds Repairs
  H go "$lid" >/dev/null; curl -s -c $C -b $C "$BASE/here.php" > $TD/p.html
  ON=$(perl -0ne 'while (/<dialog[^>]*id="(hubpop-s-do[^"]*)".*?<\/dialog>/sg) { my $d = $&; print "$1 $_\n" for ($d =~ /class="doblock" data-slug="([^"]+)"/g); }' $TD/p.html)   # Do here cards behind a spot on the picture
  for sl in $slugs; do echo "$ON" | grep -q " $sl\$" && { LID=$lid; SLUG=$sl; break; }; done
  [ -n "$LID" ] && break
done < <(H list)
echo "village and act: $LID $SLUG"
[ -n "$LID" ] || { echo "FAIL no village with a Do here card that feeds Repairs"; exit 1; }
H go "$LID" >/dev/null
if ! node -e "require('playwright')" 2>/dev/null; then echo "note: Playwright not installed, browser part skipped"; echo ok; exit 0; fi
OUT=$(BASE=$BASE GAME=$GAME HELPER=$TD/h.php LID=$LID SLUG=$SLUG SHOTS=${SHOTS:-} node "$HERE/stop_card_bar.js" 2>&1); RC=$?
echo "$OUT"
grep -E 'PHP (Warning|Notice|Fatal|Deprecated)' $TD/php.log && { echo "FAIL PHP warnings in the server log"; exit 1; }
echo "$OUT" | grep -q '^BAR OK' || { echo "FAIL stop_card_bar browser check"; exit 1; }
echo ok
