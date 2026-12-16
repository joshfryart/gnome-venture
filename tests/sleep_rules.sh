#!/usr/bin/env bash
# 3.0.01 sleep rules (shrinking naps, a short night gives less; claude/proposal-sleep-rules.md):
#  1. tests/sleep_rules.php: the rules, the settings, the words on the rest options, the camp card, the tour step, the Almanac pages
#  2. HTTP: the Hovel page, the slim Home banner and the bed's card say what a sleep and a nap give before the tap; the flash after is true;
#     two nap posts at the same moment never give more than the count says
# Usage: sleep_rules.sh GAME PORT ROUTER   (a copy walk.sh has installed: player "sprout"; tests/ci_suites.sh does that)
GAME=$1; PORT=${2:-8898}; ROUTER=${3:-$(dirname "$0")/router.php}
HERE=$(cd "$(dirname "$0")" && pwd)
FAILS=0
OUT=$(php -d error_reporting=-1 -d display_errors=1 -d session.save_path=/tmp "$HERE/sleep_rules.php" "$GAME" 2>&1)
echo "$OUT"
[ "$(echo "$OUT" | tail -1)" = ok ] || { echo "FAIL sleep_rules.php did not end with ok"; FAILS=$((FAILS+1)); }
echo "$OUT" | grep -qE "^(PHP )?(Warning|Notice|Deprecated|Fatal error)" && { echo "FAIL sleep_rules.php printed PHP warnings"; FAILS=$((FAILS+1)); }

BASE=http://127.0.0.1:$PORT; TD=$(mktemp -d); LOG=$TD/php.log
PHP_CLI_SERVER_WORKERS=4 php -d session.save_path=/tmp -d display_errors=1 -S 127.0.0.1:$PORT -t "$GAME" "$ROUTER" >$LOG 2>&1 & PID=$!
trap "kill $PID 2>/dev/null; rm -rf \"$TD\"" EXIT
for _ in $(seq 1 50); do curl -s -o /dev/null "$BASE/login.php" && break; sleep 0.2; done
C=$TD/c; H=$TD/h
csrf() { grep -o 'name="csrf" value="[^"]*"' "$1" | head -1 | sed 's/.*value="\([^"]*\)".*/\1/'; }
get() { curl -s -L -c $C -b $C "$BASE/$1" -o $H -w '%{http_code}'; }
# post PAGE NEXT args...: the post (not followed), then NEXT is loaded into $H (the flash shows there)
post() { local page=$1 next=$2; shift 2; curl -s -c $C -b $C -X POST "$BASE/$page" --data-urlencode "csrf=$(csrf $H)" "$@" -o /dev/null; get "$next"; }
dbx() { php -r '$p=new PDO("sqlite:'$GAME'/data/game.sqlite"); $p->exec("PRAGMA busy_timeout=5000"); $p->exec($argv[1]);' "$1"; }
dbv() { php -r '$p=new PDO("sqlite:'$GAME'/data/game.sqlite"); echo implode("|", $p->query($argv[1])->fetch(PDO::FETCH_NUM));' "$1"; }
chk() { if [ "$2" = "$3" ]; then echo "  ok   $1"; else echo "  FAIL $1 (got '$2', want '$3')"; FAILS=$((FAILS+1)); fi; }
has() { if grep -q -- "$2" $H; then echo "  ok   $1"; else echo "  FAIL $1 (no '$2')"; FAILS=$((FAILS+1)); fi; }
hasnt() { if grep -q -- "$2" $H; then echo "  FAIL $1 (found '$2')"; FAILS=$((FAILS+1)); else echo "  ok   $1"; fi; }
noerr() { if grep -qiE 'fatal error|warning:|notice:|deprecated:' $H; then echo "  FAIL $1 has a PHP error"; FAILS=$((FAILS+1)); fi; }
# sprout at home on a fresh game day: at(day, minute, energy)
at() { dbx "UPDATE expeditions SET status = 'done' WHERE user_id = (SELECT id FROM users WHERE username = 'sprout')"; dbx "UPDATE users SET location_id = home_village_id, game_day = $1, game_minute = $2, energy = $3, carry_minutes = 0, tour_step = 0, tour_ask = 0 WHERE username = 'sprout'"; }
MAX=$(php -r '$_SERVER["SCRIPT_NAME"]="/index.php"; require $argv[1]."/includes/bootstrap.php"; echo max_energy(q_one("SELECT * FROM users WHERE username = ?", ["sprout"]));' "$GAME")
pct() { echo $(( MAX * $1 / 100 )); }
dbx "INSERT OR REPLACE INTO settings (name, value) VALUES ('game_clock_on', '1')"
get login.php >/dev/null; post login.php gnome.php -d username=sprout -d 'password=TestPass123!' >/dev/null

echo "== the Hovel page (home_slim 0)"
dbx "INSERT OR REPLACE INTO settings (name, value) VALUES ('home_slim', '0')"
at 100 600 0
chk "hovel.php?t=sleep" "$(get 'hovel.php?t=sleep')" "200"; noerr "the Hovel by day"
has "by day: the nap button says +40%" 'value="home_nap" type="submit">Nap in your hovel (2 h, +40% energy)</button>'
hasnt "...no short night line" 'hov-short'
has "...the rule under the buttons" 'Go to bed by midnight and it fills your energy; a later bedtime gives less (03:00 about half, after 06:00 nothing). Each nap in a day gives less than the one before.'
hasnt "...the old line is gone" 'Sleep jumps to 06:00, fills your energy and starts the next day.'
post hovel.php 'hovel.php?t=sleep' -d do=home_nap >/dev/null
chk "nap 1 by the page: +40%, 2 game hours, count 1" "$(dbv "SELECT energy, game_minute, nap_day, nap_count FROM users WHERE username = 'sprout'")" "$(pct 40)|720|100|1"
has "...the flash says the energy and the next nap" "You nap a while and feel a little better (+$(pct 40) energy). Each nap gives less until you sleep: the next one gives 20%."
get 'hovel.php?t=sleep' >/dev/null
has "then the nap button says +20%" 'Nap in your hovel (2 h, +20% energy)</button>'
has "...and why" '<small class="hov-short">.* Nap 2 today: each nap gives less until you sleep.</small>'
at 100 1620 0
get 'hovel.php?t=sleep' >/dev/null; noerr "the Hovel at 03:00"
has "at 03:00: the sleep button warns before the tap" '<small class="hov-short">.* Short night: you will wake at 06:00 with about 50% of a full rest.</small>'
has "...and its effect line shows the real energy" "energy 0 → $(pct 50) (+$(pct 50))"
post hovel.php 'hovel.php?t=sleep' -d do=home_sleep >/dev/null
chk "sleep at 03:00 by the page: next day, 06:00, 50% energy" "$(dbv "SELECT energy, game_day, game_minute FROM users WHERE username = 'sprout'")" "$(pct 50)|101|360"
has "...the flash is true" 'A short night in bed. A new day, with about 50% of a full rest.'
hasnt "...and does not say energy full" 'energy full'
get 'hovel.php?t=sleep' >/dev/null
has "the new day: the nap button is back at +40%" 'Nap in your hovel (2 h, +40% energy)</button>'
at 102 1980 7
get 'hovel.php?t=sleep' >/dev/null; noerr "the Hovel at 09:00 after a night up"
has "at 09:00 after a night up: no night left, said before the tap" 'No night left: you will wake at 06:00 on the next day with no energy or health back.'
has "...the button still works (not disabled)" 'name="do" value="home_sleep" type="submit">Sleep in your hovel</button>'
post hovel.php 'hovel.php?t=sleep' -d do=home_sleep >/dev/null
chk "that sleep is allowed: next day 06:00, energy unchanged" "$(dbv "SELECT energy, game_day, game_minute FROM users WHERE username = 'sprout'")" "7|103|360"
has "...the flash is true" 'You lay down in bed with no night left. A new day, but no energy or health back.'
at 104 1350 0
get 'hovel.php?t=sleep' >/dev/null
hasnt "at 22:30: no short night line" 'Short night'
post hovel.php 'hovel.php?t=sleep' -d do=home_sleep >/dev/null
chk "sleep at 22:30: full energy" "$(dbv "SELECT energy, game_day, game_minute FROM users WHERE username = 'sprout'")" "$MAX|105|360"
has "...and the old flash" 'You sleep soundly. A new day: energy full.'
chk "guide.php" "$(get guide.php)" "200"; noerr "the guide"
has "the guide tells the short night" 'Go to bed <b>by midnight</b> and it refills your energy and health. A later bedtime gives less: about 50% of a full rest at 03:00, and nothing from 06:00 on'
has "...and the shrinking naps" 'A <b>nap</b> takes 2 hours and gives back some energy and health: 40% of your energy bar for the first nap of a day, then 20%. At most 2 naps a day. A sleep starts the count again.'

echo "== the slim Home (home_slim 1): banner row and the bed's card"
dbx "INSERT OR REPLACE INTO settings (name, value) VALUES ('home_slim', '1')"
at 110 600 0
chk "gnome.php" "$(get gnome.php)" "200"; noerr "Home by day"
has "by day: the Nap button says +40%" 'value="home_nap" title="Nap in your hovel (2 h, +40% energy) · free"[^>]*>.*Nap +40%</button>'
hasnt "...no short night line" 'Short night'
post hovel.php gnome.php -d do=home_nap -d back=today >/dev/null
has "after a nap: the Nap button says +20%" 'value="home_nap" title="Nap in your hovel (2 h, +20% energy) · free · Nap 2 today: each nap gives less until you sleep."[^>]*>.*Nap +20%</button>'
has "...with the line under the buttons" 'Nap 2 today: each nap gives less until you sleep.</p>'
at 110 1620 0
get gnome.php >/dev/null; noerr "Home at 03:00"
has "at 03:00: the line under Sleep" '<p class="hs-note">.*Short night: you will wake at 06:00 with about 50% of a full rest.</p>'
has "...and in the Sleep button's title" 'value="home_sleep" title="Sleep in your hovel · free · Short night: you will wake at 06:00 with about 50% of a full rest."'
get 'gnome.php?thing=bed' >/dev/null
has "the bed's card says it too" '<small>.*Short night: you will wake at 06:00 with about 50% of a full rest.</small>'
get 'gnome.php?tab=gnome' >/dev/null
has "the Gnome tab's big buttons: the line is there too" '<p class="hs-note">.*Short night: you will wake at 06:00 with about 50% of a full rest.</p>'
post hovel.php gnome.php -d do=home_sleep -d back=today >/dev/null
chk "sleep from Home at 03:00: 50% energy, next day" "$(dbv "SELECT energy, game_day, game_minute FROM users WHERE username = 'sprout'")" "$(pct 50)|111|360"
has "...the flash is true" 'A short night in bed. A new day, with about 50% of a full rest.'
dbx "UPDATE users SET nav_dock = 1 WHERE username = 'sprout'" 2>/dev/null
at 112 1620 0
dbx "UPDATE users SET nap_day = 112, nap_count = 1 WHERE username = 'sprout'"
get gnome.php >/dev/null
if grep -q 'id="dockroot"\|dock-on' $H; then
  has "the dock's Rest piece: the nap says what it gives" 'Nap +20%'
  has "...and the sleep says the short night" 'Sleep (short night, 50%)'
else echo "  (the dock is not on for this player: its Rest piece is checked in sleep_rules.php only if on)"; fi

echo "== 3.0.02: a nap with energy and health full is refused (no 2 hours, the day's 40% nap is kept)"
dbx "INSERT OR REPLACE INTO settings (name, value) VALUES ('home_slim', '0')"
at 120 600 $MAX; dbx "UPDATE users SET hp = NULL, hp_at = NULL, nap_day = 0, nap_count = 0 WHERE username = 'sprout'"
get 'hovel.php?t=sleep' >/dev/null
post hovel.php 'hovel.php?t=sleep' -d do=home_nap >/dev/null
chk "rested nap: energy, clock and nap count unchanged" "$(dbv "SELECT energy, game_minute, nap_count FROM users WHERE username = 'sprout'")" "$MAX|600|0"
has "...and the flash says why" 'You are already rested: energy and health are full.'
dbx "UPDATE users SET energy = 0 WHERE username = 'sprout'"; get 'hovel.php?t=sleep' >/dev/null
post hovel.php 'hovel.php?t=sleep' -d do=home_nap >/dev/null
chk "then a tired nap still gives the day's first 40%" "$(dbv "SELECT energy, game_minute, nap_count FROM users WHERE username = 'sprout'")" "$(pct 40)|720|1"

echo "== 3.0.04 never-sleep loop: at most 2 naps a game day (the third is refused, the next game day allows naps again)"
at 130 600 0; dbx "UPDATE users SET hp = NULL, hp_at = NULL, nap_day = NULL, nap_count = 0 WHERE username = 'sprout'"
get 'hovel.php?t=sleep' >/dev/null
post hovel.php 'hovel.php?t=sleep' -d do=home_nap >/dev/null
dbx "UPDATE users SET energy = 0 WHERE username = 'sprout'"
post hovel.php 'hovel.php?t=sleep' -d do=home_nap >/dev/null
chk "two naps in a game day: count 2, 4 game hours" "$(dbv "SELECT nap_count, game_minute FROM users WHERE username = 'sprout'")" "2|840"
dbx "UPDATE users SET energy = 0 WHERE username = 'sprout'"; get 'hovel.php?t=sleep' >/dev/null
has "the nap button is off and says why" 'value="home_nap" type="submit" disabled'
has "...the reason is on the page" 'You have napped twice today. Time for a proper sleep tonight.'
post hovel.php 'hovel.php?t=sleep' -d do=home_nap >/dev/null
chk "third nap sent anyway: energy, clock and count unchanged" "$(dbv "SELECT energy, game_minute, nap_count FROM users WHERE username = 'sprout'")" "0|840|2"
has "...the flash says it" 'You have napped twice today. Time for a proper sleep tonight.'
post hovel.php 'hovel.php?t=sleep' -d do=home_sleep >/dev/null
chk "a sleep works: next game day" "$(dbv "SELECT game_day, game_minute FROM users WHERE username = 'sprout'")" "131|360"
dbx "UPDATE users SET energy = 0 WHERE username = 'sprout'"; get 'hovel.php?t=sleep' >/dev/null
post hovel.php 'hovel.php?t=sleep' -d do=home_nap >/dev/null
chk "next game day: a nap is allowed again (count 1)" "$(dbv "SELECT nap_count, game_minute FROM users WHERE username = 'sprout'")" "1|480"

echo "== two nap posts at the same moment (two logins of the same player, so nothing queues them): the count, the clock and the energy always agree"
C2=$TD/c2; H2=$TD/h2
curl -s -c $C2 -b $C2 "$BASE/login.php" -o $H2; curl -s -c $C2 -b $C2 -X POST "$BASE/login.php" --data-urlencode "csrf=$(csrf $H2)" -d username=sprout -d 'password=TestPass123!' -o /dev/null
for ROUND in 1 2 3 4 5 6; do
  at $((120 + ROUND)) 600 0
  get gnome.php >/dev/null; TOK=$(csrf $H)
  curl -s -c $C2 -b $C2 "$BASE/gnome.php" -o $H2; TOK2=$(csrf $H2)
  curl -s -b $C -X POST "$BASE/hovel.php" --data-urlencode "csrf=$TOK" -d do=home_nap -d back=today -o /dev/null & P1=$!
  curl -s -b $C2 -X POST "$BASE/hovel.php" --data-urlencode "csrf=$TOK2" -d do=home_nap -d back=today -o /dev/null & P2=$!
  wait $P1 $P2
  GOT=$(dbv "SELECT nap_count, game_minute, energy FROM users WHERE username = 'sprout'")
  case "$GOT" in
    "1|720|$(pct 40)") echo "  ok   round $ROUND: one nap counted, one refused ($GOT)";;
    "2|840|$(( $(pct 40) + $(pct 20) ))") echo "  ok   round $ROUND: two naps one after the other, the second gave 20% ($GOT)";;
    *) echo "  FAIL round $ROUND: count, clock and energy do not agree ($GOT; want 1|720|$(pct 40) or 2|840|$(( $(pct 40) + $(pct 20) )))"; FAILS=$((FAILS+1));;
  esac
done
at 130 600 0
get gnome.php >/dev/null; TOK=$(csrf $H)
curl -s -b $C -X POST "$BASE/hovel.php" --data-urlencode "csrf=$TOK" -d do=home_nap -d back=today -o /dev/null
curl -s -b $C -X POST "$BASE/hovel.php" --data-urlencode "csrf=$TOK" -d do=home_nap -d back=today -o /dev/null
chk "the same form sent twice in a row: two naps, 40% then 20%, never 40% twice" "$(dbv "SELECT nap_count, game_minute, energy FROM users WHERE username = 'sprout'")" "2|840|$(( $(pct 40) + $(pct 20) ))"
grep -hE 'PHP (Warning|Notice|Deprecated|Fatal|Parse)' $LOG | head -5 | sed 's/^/  FAIL server log: /'
grep -qE 'PHP (Warning|Notice|Deprecated|Fatal|Parse)' $LOG && FAILS=$((FAILS+1))
[ $FAILS -eq 0 ] && echo "ok" || echo "$FAILS FAILED"
exit $FAILS
