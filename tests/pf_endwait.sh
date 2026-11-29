#!/bin/bash
# 2.9.81 (owner: "Puzzle combat end screen will show before its done animating the end moves and won't let you move on until its done."):
# the turn that ends a puzzle fight (a charm win, a defeat) is replayed in full BEFORE the result card shows, the card's button works the moment it shows,
# and a tap on the fight during that replay skips it. Desktop, landscape phone and tall phone; 1x and 2x. See tests/pf_endwait.js.
# Usage: tests/pf_endwait.sh [GAME_COPY_DIR] [PORT] [ROUTER]   (default: copies game/ to a temp dir; SRC=dir uses another game tree; ENDWAIT_VIEWS=1280x800 runs one size)
HERE=$(cd "$(dirname "$0")" && pwd); ROOT=$(cd "$HERE/.." && pwd)
GAME=${1:-}; PORT=${2:-8869}; ROUTER=${3:-$HERE/router.php}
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
# the CSS hold itself: the fitted fight's card rule must not beat it (the cause of the owner's report)
FAILS=0
grep -q '#pfight.pfv-endwait #pfv-res, .pfv-endwait #pfv-res { display: none !important; }' "$GAME/assets/pfv1.css" && echo "ok   the result card's hold (pfv-endwait) wins over the fitted fight's card rule" || { echo "FAIL the result card's hold (pfv-endwait) is not !important in assets/pfv1.css"; FAILS=1; }
if [ -d /opt/node-tools/node_modules/playwright ] || node -e "require('playwright')" 2>/dev/null; then
  NODE_PATH=${NODE_PATH:-/opt/node-tools/node_modules} node "$HERE/pf_endwait.js" "$BASE" "$GAME" "$HERE" 2>&1 | tee $H.out | cut -c1-400
  FAILS=$((FAILS + $(grep -c '^FAIL' $H.out))); [ "$(grep -c '^endwait: done' $H.out)" = 1 ] || FAILS=$((FAILS+1))
else echo "skip (no playwright)"; fi
[ "$FAILS" -eq 0 ] && echo "pf_endwait ok" || echo "$FAILS FAILED"
[ "$FAILS" -eq 0 ]
