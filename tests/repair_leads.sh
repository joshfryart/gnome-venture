#!/usr/bin/env bash
# 2.9.90 rebuild the area, repair leads (claude/plan-rebuild-final.md sections 9, 10):
#  1. tests/repair_leads.php: data files, every lead a real npcs / stop_folk row of its area, fallbacks, the mender's line by bar state, beats once, switch off
#  2. HTTP: the mender says the lead line in a chat (stopfolk.php), the Journey shows "Ask <villager>" for a chapter with no townsfolk giver; switch off = as before
#  3. a real browser: the line fits the villager card at 915 x 412, 1280 x 800 and 390 x 844 (SHOT_DIR=dir keeps the screenshots)
# Usage: repair_leads.sh GAME PORT ROUTER (a walk.sh install: player "sprout", HOLLOW_OFF)
GAME=$1; PORT=${2:-8894}; ROUTER=${3:-$(dirname "$0")/router.php}
HERE=$(cd "$(dirname "$0")" && pwd)
FAILS=0
ck() { if [ "$2" = "$3" ]; then echo "ok   $1"; else echo "FAIL $1 (got '$2', want '$3')"; FAILS=$((FAILS+1)); fi; }
OUT=$(php -d error_reporting=-1 -d display_errors=1 -d session.save_path=/tmp "$HERE/repair_leads.php" "$GAME" 2>&1)
echo "$OUT"
[ "$(echo "$OUT" | tail -1)" = ok ] || FAILS=$((FAILS+1))
echo "$OUT" | grep -qE "^(PHP )?(Warning|Notice|Deprecated|Fatal error)" && { echo "FAIL repair_leads.php printed PHP warnings"; FAILS=$((FAILS+1)); }

BASE=http://127.0.0.1:$PORT; TD=$(mktemp -d); LOG=$TD/php.log
php -d session.save_path=/tmp -S 127.0.0.1:$PORT -t "$GAME" "$ROUTER" >$LOG 2>&1 & PID=$!
trap "kill \$PID 2>/dev/null; rm -rf \"$TD\"" EXIT
for _ in $(seq 1 50); do curl -s -o /dev/null "$BASE/login.php" && break; sleep 0.2; done
J=$TD/jar
tok() { grep -o 'name="csrf" value="[^"]*"' "$1" | head -1 | sed 's/.*value="\([^"]*\)".*/\1/'; }
curl -s -c $J -b $J "$BASE/login.php" -o $TD/l.html
curl -s -c $J -b $J -X POST "$BASE/login.php" --data-urlencode "csrf=$(tok $TD/l.html)" -d username=sprout --data-urlencode 'password=TestPass123!' -o /dev/null
gphp() { php -r '$_SERVER["SCRIPT_NAME"] = "/index.php"; require $argv[1] . "/includes/bootstrap.php"; $GLOBALS["CURRENT_USER"] = q_one("SELECT * FROM users WHERE username = ?", ["sprout"]); rb_load("repair_leads"); '"$1" "$GAME"; }
setg() { gphp "set_setting('$1', '$2');"; }
page() { curl -s -b $J -c $J "$BASE/$1" -o $TD/p.html -w '%{http_code}'; }
setg stop_marks_open 1; setg repair_leads_on 1; setg journey_v2_open 1; setg npc_away_pct 0
# a road village whose mender talks about the bar today; Repairs at 10 (low); the gnome stands there
read -r VIL FID <<<"$(gphp '$uid = (int)$GLOBALS["CURRENT_USER"]["id"];
  foreach (q("SELECT l.* FROM locations l WHERE l.kind = '"'village'"' AND EXISTS (SELECT 1 FROM routes r WHERE (r.a_id = l.id OR r.b_id = l.id) AND r.kind = '"'road'"') ORDER BY l.id")->fetchAll() as $l) {
    $m = lead_mender($l); if ($m && lead_stop_today($uid, $m["id"])) { echo $l["id"], " ", $m["id"]; break; } }')"
ck 'a road village whose mender talks today' "$([ -n "$FID" ] && echo 1)" 1
gphp "\$uid = (int)\$GLOBALS['CURRENT_USER']['id']; stop_prog_set(\$uid, $VIL, 'meter:repairs', 10, ['d' => gclock_my_date(), 'mk' => 1]);
  q('UPDATE users SET location_id = ?, energy = 40, tour_step = 0 WHERE id = ?', [$VIL, \$uid]); q(\"UPDATE expeditions SET status = 'done' WHERE user_id = ?\", [\$uid]); q('UPDATE stop_friend SET last_talk = NULL WHERE user_id = ?', [\$uid]);"
WANT=$(gphp "\$f = q_one('SELECT * FROM stop_folk WHERE id = ?', [$FID]); echo trim(lead_stop_line((int)\$GLOBALS['CURRENT_USER']['id'], q_one('SELECT * FROM locations WHERE id = ?', [$VIL]), \$f), '“”');")
ck 'the lead line is a low line of data/repair_lines.txt' "$([ -n "$WANT" ] && grep -E '^low\|' "$GAME/includes/data/repair_lines.txt" | grep -qF "|$WANT" && echo 1)" 1
echo "== HTTP"
TOK=$(page 'town.php?t=folk' >/dev/null; grep -o 'id="folkov"[^>]*data-csrf="[^"]*"' $TD/p.html | sed 's/.*data-csrf="\([^"]*\)".*/\1/')
chat() { curl -s -b $J -c $J -H 'X-Requested-With: fetch' -X POST "$BASE/stopfolk.php" --data-urlencode "csrf=$TOK" -d do=chat -d folk=$FID; }
R=$(chat)
ck 'chat with the mender: the lead line' "$(echo "$R" | grep -qF "$(echo "$WANT" | cut -c1-30)" && echo 1)" 1
gphp 'q("UPDATE stop_friend SET last_talk = NULL WHERE user_id = ?", [(int)$GLOBALS["CURRENT_USER"]["id"]]);'
setg repair_leads_on 0
R=$(chat)
ck 'switch off: the usual chat line' "$(echo "$R" | grep -q '"ok":true' && ! echo "$R" | grep -qF "$(echo "$WANT" | cut -c1-30)" && echo 1)" 1
setg repair_leads_on 1
M3=$(gphp "echo (int)q_val('SELECT id FROM quest_chapters WHERE slug = ?', ['maplewold-3-lost-lantern']);")
gphp "try { db_insert('region_visits', ['user_id' => (int)\$GLOBALS['CURRENT_USER']['id'], 'region_id' => (int)q_val(\"SELECT id FROM regions WHERE code = 'NA'\"), 'first_at' => now()]); } catch (Throwable \$e) {}"
# every chapter has a townsfolk giver now; a villager only leads a chapter that names nobody
gphp "q('UPDATE quest_chapters SET npc_slug = NULL WHERE id = ?', [$M3]);"
gphp "try { db_insert('user_quests', ['user_id' => (int)\$GLOBALS['CURRENT_USER']['id'], 'chapter_id' => $M3, 'started_at' => now()]); } catch (Throwable \$e) {}"
ck 'Journey M3 renders' "$(page "book.php?ch=Journey&j=$M3")" 200
ck 'Journey M3: Ask <villager>' "$(grep -c 'class="help jlead"' $TD/p.html)" 1
setg repair_leads_on 0
ck 'switch off: Journey M3 renders' "$(page "book.php?ch=Journey&j=$M3")" 200
ck 'switch off: no lead line' "$(grep -c 'jlead' $TD/p.html)" 0
setg repair_leads_on 1
for p in town.php here.php garden.php; do ck "$p renders" "$(page $p)" 200; done

echo "== browser: the line fits the card"
if node -e "require('playwright')" 2>/dev/null; then
  for v in 915x412 1280x800 390x844; do
    gphp 'q("UPDATE stop_friend SET last_talk = NULL WHERE user_id = ?", [(int)$GLOBALS["CURRENT_USER"]["id"]]);'
    S=""; [ -n "${SHOT_DIR:-}" ] && S="$SHOT_DIR/leads-$v.png"
    R=$(cd "$HERE" && BASE=$BASE FID=$FID VIEW=$v WANT="$(echo "$WANT" | cut -c1-30)" SHOT=$S node "$HERE/repair_leads.js" 2>&1)
    echo "   $R"
    ck "browser $v: lead line shown and fits" "$(echo "$R" | grep -q '^LEADS OK' && echo 1)" 1
  done
else echo "note: Playwright not installed, browser part skipped"; fi
if grep -qE 'PHP (Warning|Notice|Deprecated|Fatal)' $LOG; then grep -E 'PHP (Warning|Notice|Deprecated|Fatal)' $LOG | head -5 | sed 's/^/FAIL php log: /'; FAILS=$((FAILS+1)); fi
[ "$FAILS" -eq 0 ] && echo "repair_leads ok" || echo "$FAILS FAILED"
[ "$FAILS" -eq 0 ]
