#!/usr/bin/env bash
# 2.9.90 rebuild the area, repair crates (claude/plan-rebuild-final.md sections 5, 7, 10):
#  1. tests/repair_needs.php: the rules of includes/repair_needs.php (gates, bank, grandfather, free crates, hand-in, card rows)
#  2. HTTP: the crate form on the Here page posts to game/crate.php (CSRF, flash, back to here.php#crate); the back button / a resend says
#     "Already handed in." and takes nothing; two posts at once pay the gate and take the items once; no token = 400; GET = redirect
# Usage: repair_needs.sh GAME PORT ROUTER (a walk.sh install: player "sprout")
GAME=$1; PORT=${2:-8897}; ROUTER=${3:-$(dirname "$0")/router.php}
HERE=$(cd "$(dirname "$0")" && pwd)
FAILS=0
ck() { if [ "$2" = "$3" ]; then echo "ok   $1"; else echo "FAIL $1 (got '$2', want '$3')"; FAILS=$((FAILS+1)); fi; }
OUT=$(php -d error_reporting=-1 -d display_errors=1 -d session.save_path=/tmp "$HERE/repair_needs.php" "$GAME" 2>&1)
echo "$OUT"
[ "$(echo "$OUT" | tail -1)" = ok ] || FAILS=$((FAILS+1))
echo "$OUT" | grep -qE "^(PHP )?(Warning|Notice|Deprecated|Fatal error)" && { echo "FAIL repair_needs.php printed PHP warnings"; FAILS=$((FAILS+1)); }

BASE=http://127.0.0.1:$PORT; TD=$(mktemp -d); LOG=$TD/php.log
PHP_CLI_SERVER_WORKERS=4 php -d session.save_path=/tmp -S 127.0.0.1:$PORT -t "$GAME" "$ROUTER" >$LOG 2>&1 & PID=$!
trap "kill $PID 2>/dev/null; rm -rf \"$TD\"" EXIT
for _ in $(seq 1 50); do curl -s -o /dev/null "$BASE/login.php" && break; sleep 0.2; done
cat > $TD/h.php <<'PHP'
<?php
// "setup" = sprout at the first CB village (not home), Repairs 33 held at gate 34, 4 Driftwood, no other crate items; prints the location id.
// "state LID" = "gate driftwood xp bar"; "away" = sprout at another village
$_SERVER['SCRIPT_NAME'] = '/index.php';
require $argv[1] . '/includes/bootstrap.php';
foreach (['adventure', 'stops', 'stop_marks'] as $f) require_once APP_ROOT . '/includes/' . $f . '.php';
$uid = (int)q_val("SELECT id FROM users WHERE username = 'sprout'");
$home = (int)q_val('SELECT home_village_id FROM users WHERE id = ?', [$uid]);
$l = q_one("SELECT l.* FROM locations l JOIN regions g ON g.id = l.region_id WHERE g.code = 'CB' AND l.kind = 'village' AND l.id <> ? ORDER BY l.id LIMIT 1", [$home]);
$dw = (int)q_val("SELECT id FROM items WHERE slug = 'driftwood'");
$cmd = $argv[2] ?? '';
if ($cmd === 'setup') {
    foreach (['stop_marks_open' => '1', 'stop_art_states_open' => '1', 'repair_items_on' => '1', 'nav_dock' => '1', 'stop_jobs_on' => '0', 'event_chance' => '100000'] as $k => $v) set_setting($k, $v);   // event_chance: no random events (1 page view in 150 by default; one paid +2 / +5 XP between the hand-in and the resend check on CI)
      // stop_jobs_on 0: the crate row and hold of a village (stop jobs: stop_jobs.sh posts crate.php as a bring)
    q("UPDATE expeditions SET status = 'done' WHERE user_id = ? AND status = 'active'", [$uid]);
    q('UPDATE users SET location_id = ?, region_id = ?, energy = 30, tour_step = 0, guest = 0, game_minute = 600, carry_minutes = 0 WHERE id = ?', [(int)$l['id'], (int)$l['region_id'], $uid]);
    foreach (['stop_prog', 'stop_marks', 'stop_log'] as $t) q("DELETE FROM $t WHERE user_id = ?", [$uid]);
    if (!q_val('SELECT 1 FROM stop_stamps WHERE user_id = ? AND location_id = ?', [$uid, (int)$l['id']])) db_insert('stop_stamps', ['user_id' => $uid, 'location_id' => (int)$l['id'], 'first_at' => now(), 'visits' => 1]);
    db_insert('stop_prog', ['user_id' => $uid, 'location_id' => 0, 'k' => 'gatefree', 'n' => 99, 'data' => '{"old":0}', 'updated_at' => now()]);
    stop_prog_set($uid, (int)$l['id'], 'meter:repairs', 33, ['d' => gclock_my_date(), 'mk' => 1]);
    db_insert('stop_prog', ['user_id' => $uid, 'location_id' => (int)$l['id'], 'k' => 'gate:repairs', 'n' => 0, 'data' => null, 'updated_at' => now()]);
    q('DELETE FROM user_items WHERE user_id = ? AND item_id = ?', [$uid, $dw]);
    give_item($uid, $dw, 4);
    echo $l['id'], "\n"; exit;
}
if ($cmd === 'state') {
    echo (int)q_val("SELECT n FROM stop_prog WHERE user_id = ? AND location_id = ? AND k = 'gate:repairs'", [$uid, (int)$l['id']]), ' ',
        (int)q_val('SELECT qty FROM user_items WHERE user_id = ? AND item_id = ?', [$uid, $dw]), ' ', (int)q_val('SELECT xp FROM users WHERE id = ?', [$uid]), ' ',
        (int)q_val("SELECT n FROM stop_prog WHERE user_id = ? AND location_id = ? AND k = 'meter:repairs'", [$uid, (int)$l['id']]), "\n"; exit;
}
if ($cmd === 'away') { q('UPDATE users SET location_id = ? WHERE id = ?', [$home, $uid]); echo "ok\n"; exit; }
PHP
H() { php -d session.save_path=/tmp $TD/h.php "$GAME" "$@"; }
J=$TD/jar
tok() { grep -o 'name="csrf" value="[^"]*"' "$1" | head -1 | sed 's/.*value="\([^"]*\)".*/\1/'; }
curl -s -c $J -b $J "$BASE/login.php" -o $TD/l.html
curl -s -c $J -b $J -X POST "$BASE/login.php" --data-urlencode "csrf=$(tok $TD/l.html)" -d username=sprout --data-urlencode 'password=TestPass123!' -o /dev/null
# the crate form's fields from the page just fetched: "loc gate pick csrf"
form() { perl -0ne 'if (/<form method="post" action="[^"]*crate\.php" class="crate-form">(.*?)<\/form>/s) { my $f = $1; my %v; $v{$1} = $2 while $f =~ /name="(\w+)" value="([^"]*)"/g; print "$v{loc} $v{gate} $v{pick} $v{csrf}\n"; }' "$1"; }
post() { curl -s -b $J -c $J -X POST "$BASE/crate.php" -H 'Accept: text/html' -d loc=$1 -d gate=$2 -d pick=$3 --data-urlencode "csrf=$4" -d back=here.php ${5:+-d _n=$5} -o /dev/null -w '%{http_code} %{redirect_url}'; }
flashes() { grep -oE '(class="flash (ok|err)"[^>]*>|<li class="ml (ok|err) new">|<span class="mlpeek">)[^<]*(<img[^>]*>[^<]*)*' "$1" | sed 's/<[^>]*>//g'; }   # the flash line, or the message log (icons are images)

echo "== HTTP"
LID=$(H setup)
X0=$(H state | cut -d' ' -f3)
code=$(curl -s -b $J -c $J "$BASE/here.php" -o $TD/p.html -w '%{http_code}')
ck 'here.php renders' "$code" 200
ck 'the card has the crate row with id="crate"' "$(grep -c 'class="sartc-crate" id="crate"' $TD/p.html)" 1
ck 'the bar says why it holds' "$(grep -c 'aria-valuetext="33 of 100, held until the crate is handed in"' $TD/p.html)" 1
read -r FL FG FP FC <<<"$(form $TD/p.html)"
ck 'the form: this village, gate 34, a pick' "$FL $FG ${#FP}" "$LID 34 16"
ck 'crate.css is linked' "$(grep -c 'assets/crate.css' $TD/p.html)" 1
ck 'no style attribute in the page' "$(grep -c ' style=' $TD/p.html)" 0
ck 'POST: redirect back to here.php#crate' "$(post $FL $FG $FP $FC | sed 's|http://[^/]*/||')" "302 here.php#crate"
curl -s -b $J -c $J "$BASE/here.php" -o $TD/p2.html
ck 'flash: the crate is handed in' "$(flashes $TD/p2.html | grep -m1 -c 'You hand in the crate at')" 1
read -r G D X B <<<"$(H state)"
ck 'gate 34 paid, 4 Driftwood taken, +30 XP, bar 34' "$G $D $((X - X0)) $B" "34 0 30 34"
sleep 2.2   # past the double-tap window: this is a back-button resend
ck 'resend (back button): redirect' "$(post $FL $FG $FP $FC | cut -d' ' -f1)" 302
curl -s -b $J -c $J "$BASE/here.php" -o $TD/p3.html
ck 'resend: "Already handed in."' "$(flashes $TD/p3.html | grep -m1 -c 'Already handed in.')" 1
read -r G D X B <<<"$(H state)"
ck 'resend: nothing more taken or paid' "$G $D $((X - X0)) $B" "34 0 30 34"

echo "== two tabs at once"
H setup >/dev/null
X0=$(H state | cut -d' ' -f3)
curl -s -b $J -c $J "$BASE/here.php" -o $TD/p.html
read -r FL FG FP FC <<<"$(form $TD/p.html)"
J2=$TD/jar2   # a second login (its own session, so the requests are not queued on one session lock)
curl -s -c $J2 -b $J2 "$BASE/login.php" -o $TD/l2.html
curl -s -c $J2 -b $J2 -X POST "$BASE/login.php" --data-urlencode "csrf=$(tok $TD/l2.html)" -d username=sprout --data-urlencode 'password=TestPass123!' -o /dev/null
curl -s -b $J2 -c $J2 "$BASE/here.php" -o $TD/q.html
read -r GL GG GP GC <<<"$(form $TD/q.html)"
ck 'both tabs drew the same crate' "$GL $GG $GP" "$FL $FG $FP"
CP=""
for i in 1 2; do
  curl -s -b $J -X POST "$BASE/crate.php" -d loc=$FL -d gate=$FG -d pick=$FP -d _n=$i --data-urlencode "csrf=$FC" -o /dev/null & CP="$CP $!"
  curl -s -b $J2 -X POST "$BASE/crate.php" -d loc=$GL -d gate=$GG -d pick=$GP -d _n=$i --data-urlencode "csrf=$GC" -o /dev/null & CP="$CP $!"
done
wait $CP
read -r G D X B <<<"$(H state)"
ck 'four posts at once from two sessions: the gate once, the items once, XP once' "$G $D $((X - X0)) $B" "34 0 30 34"

echo "== refused"
H setup >/dev/null
curl -s -b $J -c $J "$BASE/here.php" -o $TD/p.html
read -r FL FG FP FC <<<"$(form $TD/p.html)"
ck 'no CSRF token: 400' "$(curl -s -b $J -X POST "$BASE/crate.php" -d loc=$FL -d gate=$FG -d pick=$FP -o /dev/null -w '%{http_code}')" 400
ck 'GET crate.php: redirect' "$(curl -s -b $J "$BASE/crate.php" -o /dev/null -w '%{http_code}')" 302
H away >/dev/null
post $FL $FG $FP $FC away >/dev/null   # its own _n (a freshly drawn form): the same body as the resend above, within 2 s, is the double-tap guard's
curl -s -b $J -c $J "$BASE/here.php" -o $TD/p4.html
ck 'standing elsewhere: refused' "$(flashes $TD/p4.html | grep -m1 -c 'Stand at that village')" 1
ck 'standing elsewhere: nothing taken' "$(H state | cut -d' ' -f1-2)" "0 4"
ck 'signed out: to login' "$(curl -s -X POST "$BASE/crate.php" -o /dev/null -w '%{http_code}')" 302
if grep -qE 'PHP (Warning|Notice|Deprecated|Fatal)' $LOG; then grep -E 'PHP (Warning|Notice|Deprecated|Fatal)' $LOG | head -5 | sed 's/^/FAIL php log: /'; FAILS=$((FAILS+1)); fi
[ "$FAILS" -eq 0 ] && echo "repair_needs ok" || echo "$FAILS FAILED"
[ "$FAILS" -eq 0 ]
