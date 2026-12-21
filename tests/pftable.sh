#!/bin/bash
# 2.9.85: the opt-in puzzle table look for the v1 board fight (setting pfight_table; assets/pftable.js + pftable.css; claude/plan-puzzle-table.md).
# Off (the default) loads none of its files; admin / everyone; the moves posted are the same with it on; win, defeat, a lost creature turn, the piece card,
# reduced motion and quick turns with it on; desktop, landscape phones and a tall phone. See tests/pftable.js (SHOT=dir keeps the pictures).
# Usage: tests/pftable.sh [GAME_COPY_DIR] [PORT] [ROUTER]   (default: copies game/ to a temp dir; SRC=dir uses another game tree)
HERE=$(cd "$(dirname "$0")" && pwd); ROOT=$(cd "$HERE/.." && pwd)
GAME=${1:-}; PORT=${2:-8871}; ROUTER=${3:-$HERE/router.php}
if [ -z "$GAME" ]; then T=$(mktemp -d); cp -r "${SRC:-$ROOT/game}" "$T/game"; GAME=$T/game; fi
rm -f "$GAME/config.php"; rm -rf "$GAME/data"; mkdir -p "$GAME/data"
BASE=http://127.0.0.1:$PORT; LOG=$(mktemp)
php -d session.save_path=/tmp -d display_errors=1 -S 127.0.0.1:$PORT -t "$GAME" "$ROUTER" >$LOG 2>&1 & PID=$!; sleep 1
C=$(mktemp); H=$(mktemp)
trap "kill \$PID 2>/dev/null; rm -f \$C \$H \$H.out \$LOG; [ -n \"\$T\" ] && rm -rf \"\$T\"" EXIT
csrf() { grep -o 'name="csrf" value="[^"]*"' "$1" | head -1 | sed 's/.*value="\([^"]*\)".*/\1/'; }
get() { curl -s -c $C -b $C "$BASE/$1" -o $H -w '%{http_code}'; }
post() { local page=$1; shift; curl -s -c $C -b $C -X POST "$BASE/$page" --data-urlencode "csrf=$(csrf $H)" "$@" -o $H -w '%{http_code}'; }
db() { php -r '$p=new PDO("sqlite:'$GAME'/data/game.sqlite"); foreach($p->query($argv[1])->fetchAll(PDO::FETCH_NUM) as $r) echo implode(" | ",$r),"\n";' "$1"; }
get install.php >/dev/null
post install.php -d driver=sqlite -d "site_name=Gnome Venture" -d base_url= -d admin_user=admin -d admin_email=a@b.local -d admin_pass=TestPassword123 -d admin_pass2=TestPassword123 >/dev/null
grep -q 'All planted' $H || { echo "INSTALL FAILED"; tail -5 $LOG; exit 1; }
rm -f $C
get register.php >/dev/null; post register.php -d username=sprout -d email=s@b.local -d password=TestPass123! -d password2=TestPass123! -d rules=1 -d age=1 >/dev/null
get welcome.php >/dev/null; post welcome.php -d do=gnome -d "gnome_name=Bramble" -d 'hat=#2e7d4f' -d 'beard=#b5651d' >/dev/null
get 'welcome.php?step=place' >/dev/null
RID=$(db "SELECT id FROM regions WHERE code='NA'")
VID=$(db "SELECT l.id FROM locations l WHERE l.region_id=$RID AND l.kind='village' AND EXISTS (SELECT 1 FROM routes r WHERE r.kind='road' AND (r.a_id=l.id OR r.b_id=l.id)) ORDER BY l.sort_order LIMIT 1 OFFSET 1")
post welcome.php -d do=place -d village_id=$VID >/dev/null
get 'welcome.php?step=garden' >/dev/null; post welcome.php -d do=finish -d 'garden_name=Test Patch' >/dev/null
db "UPDATE users SET energy=100, tour_step=99, level=12 WHERE username='sprout'" >/dev/null
for s in pfight_open pfight_v1; do db "INSERT OR REPLACE INTO settings (name,value) VALUES ('$s','1')" >/dev/null; done
db "INSERT OR REPLACE INTO settings (name,value) VALUES ('pfight_mode','board')" >/dev/null
db "INSERT OR REPLACE INTO settings (name,value) VALUES ('pfight_intro','0')" >/dev/null   # the first-time intro card would cover the board
FAILS=0
# the setting: admins only means the admin account, not a player
ok=$(cd "$GAME" && php -r 'require "includes/bootstrap.php"; require_once "includes/pfight_game.php"; set_setting("pfight_table", "admin"); setting("__reload__"); $a = q_one("SELECT * FROM users WHERE username = ?", ["admin"]); $s = q_one("SELECT * FROM users WHERE username = ?", ["sprout"]); echo (pfight_table_on($a) ? 1 : 0) . (pfight_table_on($s) ? 1 : 0); set_setting("pfight_table", "0"); setting("__reload__"); echo (pfight_table_on($a) ? 1 : 0);' 2>&1)
[ "$ok" = "100" ] && echo "ok   pfight_table admin: on for the admin account, off for a player; 0: off" || { echo "FAIL pfight_table_on (got $ok, want 100)"; FAILS=1; }
# 3.0.09 the Turn track (pfight_track): unset = everyone, admin = admins only, 0 = off, and never without the table look
ok=$(cd "$GAME" && php -r 'require "includes/bootstrap.php"; require_once "includes/pfight_game.php"; $a = q_one("SELECT * FROM users WHERE username = ?", ["admin"]); $s = q_one("SELECT * FROM users WHERE username = ?", ["sprout"]); $o = ""; set_setting("pfight_table", "1"); foreach (["", "admin", "0"] as $v) { set_setting("pfight_track", $v); setting("__reload__"); $o .= (pfight_track_on($a) ? 1 : 0) . (pfight_track_on($s) ? 1 : 0); } set_setting("pfight_track", "1"); set_setting("pfight_table", "0"); setting("__reload__"); $o .= pfight_track_on($a) ? 1 : 0; set_setting("pfight_table", "0"); set_setting("pfight_track", ""); setting("__reload__"); echo $o;')
[ "$ok" = "1110000" ] && echo "ok   pfight_track: on for everyone by default, admin = admins only, 0 = off, off without the table look" || { echo "FAIL pfight_track_on (got $ok, want 1110000)"; FAILS=1; }
if [ -d /opt/node-tools/node_modules/playwright ] || node -e "require('playwright')" 2>/dev/null; then
  NODE_PATH=${NODE_PATH:-/opt/node-tools/node_modules} node "$HERE/pftable.js" "$BASE" "$GAME" "$HERE" "${SHOT:-}" 2>&1 | tee $H.out | cut -c1-400
  FAILS=$((FAILS + $(grep -c '^FAIL' $H.out))); [ "$(grep -c '^pftable: done' $H.out)" = 1 ] || FAILS=$((FAILS+1))
else echo "skip (no playwright)"; fi
[ "$FAILS" -eq 0 ] && echo "pftable ok" || echo "$FAILS FAILED"
[ "$FAILS" -eq 0 ]
