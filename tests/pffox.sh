#!/bin/bash
# The Red Fox puzzle fight (large: a 5x5 board) measured on phones, with the table look and the Turn track on as they are by default: board, creature, gnome and stage
# inside the screen, no sideways scroll, with the rigged fox, with no fox rig (its still picture), with a fox or gnome sheet that answers 404 (the still picture again) and with an uploaded 1536x1024 picture. See tests/pffox.js (SHOT=dir keeps the pictures).
# Usage: tests/pffox.sh [GAME_COPY_DIR] [PORT] [ROUTER]   (default: copies game/ to a temp dir; SRC=dir uses another game tree)
HERE=$(cd "$(dirname "$0")" && pwd); ROOT=$(cd "$HERE/.." && pwd)
GAME=${1:-}; PORT=${2:-8875}; ROUTER=${3:-$HERE/router.php}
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
ck() { if [ "$2" = "$3" ]; then echo "ok   $1"; else echo "FAIL $1 (got $2, want $3)"; FAILS=$((FAILS+1)); fi; }
# the fight: a Red Fox by its slug, dealt with a fixed seed and the rules a new fight has now, the opening done (no replay runs, so every page load shows the same board)
export PBOX_RULES=new
seed() { php -d display_errors=1 "$HERE/pbox_v1_seed.php" "$GAME" "$@" 2>&1; }
seed fight large no red-fox; seed charm 7 plain
# what the fight page itself says, before any browser
page() { get adventure.php >/dev/null; php -r '$h=file_get_contents($argv[1]); $j=function($id) use($h){ return preg_match("~<script[^>]*id=\"$id\"[^>]*>(.*?)</script>~s",$h,$m)?(json_decode($m[1],true)?:[]):[]; };
  $c=$j("pft-cfg"); $d=$j("pf-data"); preg_match("~<div class=\"pfc-foe\">.*?<span class=\"pfc-av\"><img[^>]*src=\"([^\"]*)\"~s",$h,$m); preg_match("~class=\"([^\"]*)\" id=\"pfight\"~",$h,$k); $k=explode(" ",$k[1]??"");
  echo $c["slug"]??"-"," ",$d["w"]??"-","x",$d["h"]??"-"," ",in_array("pf-track",$k)?"track":"no-track"," ",preg_replace("~\\?.*~","",ltrim($m[1]??"-","/")),"\n";' $H; }
ck "the fight page: Red Fox, 5x5, table and track on by default, its placeholder picture" "$(page)" "red-fox 5x5 track assets/img/ph/creature-red-fox.png"
UP="$GAME/uploads/creatures"; mkdir -p "$UP"
# a big picture as an owner uploads one: 1536x1024, a fox-wide shape on a clear ground
php -r '$i=imagecreatetruecolor(1536,1024); imagealphablending($i,false); imagesavealpha($i,true); imagefill($i,0,0,imagecolorallocatealpha($i,0,0,0,127)); $c=imagecolorallocate($i,200,90,30);
  imagefilledellipse($i,760,560,1000,420,$c); imagefilledellipse($i,1240,380,360,320,$c); imagefilledrectangle($i,400,600,500,960,$c); imagefilledrectangle($i,1040,600,1140,960,$c); imagepng($i,$argv[1]);' "$UP/red-fox.png"
ck "with uploads/creatures/red-fox.png there: the fight page uses it" "$(page)" "red-fox 5x5 track uploads/creatures/red-fox.png"
ck "the uploaded picture is served" "$(curl -s -o $H.png -w '%{http_code} %{content_type}' $BASE/uploads/creatures/red-fox.png) $(php -r '$s=getimagesize($argv[1]); echo $s[0]."x".$s[1];' $H.png)" "200 image/png 1536x1024"
rm -f $H.png; mv "$UP/red-fox.png" "$GAME/data/red-fox-upload.png"   # pffox.js puts it back for its last cases
if [ -d /opt/node-tools/node_modules/playwright ] || node -e "require('playwright')" 2>/dev/null; then
  NODE_PATH=${NODE_PATH:-/opt/node-tools/node_modules} node "$HERE/pffox.js" "$BASE" "$GAME" "${SHOT:-}" 2>&1 | tee $H.out | cut -c1-400
  FAILS=$((FAILS + $(grep -c '^FAIL' $H.out))); [ "$(grep -c '^pffox: done' $H.out)" = 1 ] || FAILS=$((FAILS+1))
else echo "skip (no playwright)"; fi
[ "$FAILS" -eq 0 ] && echo "pffox ok" || echo "$FAILS FAILED"
[ "$FAILS" -eq 0 ]
