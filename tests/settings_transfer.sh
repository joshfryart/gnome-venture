#!/bin/bash
# 2.9.89: Admin > Settings, Export / import settings (includes/settings_transfer.php).
#  1. tests/settings_transfer.php: export / preview / apply / undo / only admins, at PHP level
#  2. HTTP (curl): admin only, CSRF on every POST, the download, oversize and non-JSON uploads refused
#  3. tests/settings_transfer.js: the fold in a real Chromium (export, preview, apply, undo) at 915x412, 430x900 and 1280x800
# Usage: tests/settings_transfer.sh GAME PORT ROUTER   (ci_suites.sh installs the copy with walk.sh first: admin "admin", player "sprout")
# SHOTS=dir keeps the screenshots there.
HERE=$(cd "$(dirname "$0")" && pwd)
GAME=$1; PORT=${2:-8890}; ROUTER=${3:-$HERE/router.php}
FAILS=0
ck() { if [ "$2" = "$3" ]; then echo "ok   $1"; else echo "FAIL $1 (got '$2', want '$3')"; FAILS=$((FAILS+1)); fi; }
OUT=$(php -d error_reporting=-1 -d display_errors=1 -d session.save_path=/tmp "$HERE/settings_transfer.php" "$GAME" 2>&1)
echo "$OUT"
[ "$(echo "$OUT" | tail -1)" = ok ] || FAILS=$((FAILS+1))
echo "$OUT" | grep -qE "^(PHP )?(Warning|Notice|Deprecated|Fatal error)" && { echo "FAIL settings_transfer.php printed PHP warnings"; FAILS=$((FAILS+1)); }

BASE=http://127.0.0.1:$PORT; TD=$(mktemp -d); LOG=$TD/php.log
php -d session.save_path=/tmp -d upload_max_filesize=2M -d post_max_size=4M -S 127.0.0.1:$PORT -t "$GAME" "$ROUTER" >$LOG 2>&1 & PID=$!
trap "kill \$PID 2>/dev/null; rm -rf \"$TD\"" EXIT
for _ in $(seq 1 50); do curl -s -o /dev/null "$BASE/login.php" && break; sleep 0.2; done
tok() { grep -o 'name="csrf" value="[^"]*"' "$1" | head -1 | sed 's/.*value="\([^"]*\)".*/\1/'; }
login() { local J=$TD/$1.jar; curl -s -c $J -b $J "$BASE/login.php" -o $TD/l.html; curl -s -c $J -b $J -X POST "$BASE/login.php" --data-urlencode "csrf=$(tok $TD/l.html)" --data-urlencode "username=$1" --data-urlencode "password=$2" -o /dev/null; }
login admin TestPassword123; login sprout 'TestPass123!'
A=$TD/admin.jar; P=$TD/sprout.jar
echo "== HTTP"
ck 'a player gets 403 on the settings page' "$(curl -s -b $P -o /dev/null -w '%{http_code}' $BASE/admin/settings.php)" 403
curl -s -c $P -b $P "$BASE/garden.php" -o $TD/pg.html
ck 'a player gets 403 on export (with a valid token of their own)' "$(curl -s -b $P -X POST -H 'Accept: text/html' $BASE/admin/settings.php --data-urlencode "csrf=$(tok $TD/pg.html)" -d xfer=export -d only_changed=1 -o $TD/p.out -w '%{http_code}')" 403
ck 'a player export gets no JSON' "$(grep -c '"settings"' $TD/p.out)" 0
ck 'someone not signed in gets 403' "$(curl -s -o /dev/null -w '%{http_code}' -X POST $BASE/admin/settings.php -d xfer=export)" 403
curl -s -c $A -b $A "$BASE/admin/settings.php" -o $TD/s.html
ck 'the fold is on the page' "$(grep -c 'id="xfer"' $TD/s.html)" 1
ck 'it has the export button and the file input' "$(grep -c 'Export settings (.json)\|name="gvfile"' $TD/s.html)" 2
ck 'export without CSRF is refused' "$(curl -s -b $A -X POST $BASE/admin/settings.php -d xfer=export -o $TD/x.out -w '%{http_code}')" 400
ck 'import without CSRF is refused' "$(curl -s -b $A -X POST $BASE/admin/settings.php -F xfer=preview -F "gvfile=@$HERE/router.php;type=application/json;filename=a.json" -o /dev/null -w '%{http_code}')" 400
ck 'apply without CSRF is refused' "$(curl -s -b $A -X POST $BASE/admin/settings.php -d xfer=apply -d pv=x -o /dev/null -w '%{http_code}')" 400
ck 'undo without CSRF is refused' "$(curl -s -b $A -X POST $BASE/admin/settings.php -d xfer=undo -o /dev/null -w '%{http_code}')" 400
ck 'export with a wrong CSRF is refused' "$(curl -s -b $A -X POST $BASE/admin/settings.php -d xfer=export -d csrf=nope -o /dev/null -w '%{http_code}')" 400
T=$(tok $TD/s.html)
curl -s -b $A -X POST "$BASE/admin/settings.php" --data-urlencode "csrf=$T" -d xfer=export -d _n=1 -D $TD/h.txt -o $TD/ex.json
ck 'export: 200 with a download name gv-settings-<site>-<date>.json' "$(grep -ic "content-disposition: attachment; filename=\"gv-settings-gnome-venture-$(date -u +%F).json\"" $TD/h.txt)" 1
ck 'export: JSON content type' "$(grep -ic '^content-type: application/json' $TD/h.txt)" 1
ck 'export: valid JSON with the header and every travelling setting (box unticked)' "$(php -r '$d=json_decode(file_get_contents($argv[1]),true); echo (is_array($d) && $d["format"]==="gnome-venture-settings" && $d["only_changed"]===false && count($d["settings"])>400 && !isset($d["settings"]["site_name"]) && !isset($d["settings"]["sso_secret"])) ? "yes" : "no";' $TD/ex.json)" yes
ck 'export: logged' "$(php -r '$p=new PDO("sqlite:'$GAME'/data/game.sqlite"); echo $p->query("SELECT COUNT(*) FROM admin_log WHERE action=\"settings_export\"")->fetchColumn() > 0 ? "yes" : "no";')" yes
# oversize (300 KB) and not JSON
php -r 'echo json_encode(["format"=>"gnome-venture-settings","format_version"=>1,"settings"=>["motd"=>str_repeat("a",300000)]]);' > $TD/big.json
curl -s -c $A -b $A "$BASE/admin/settings.php" -o $TD/s.html
curl -s -c $A -b $A -X POST "$BASE/admin/settings.php" -F "csrf=$(tok $TD/s.html)" -F xfer=preview -F "gvfile=@$TD/big.json;type=application/json" -o /dev/null
curl -s -c $A -b $A "$BASE/admin/settings.php" -o $TD/s.html
ck 'an oversize file is refused' "$(grep -c 'too big (the limit is 256 KB)' $TD/s.html)" 1
ck '... and no preview' "$(grep -c 'Preview of' $TD/s.html)" 0
printf 'GIF89a not json' > $TD/pic.gif
curl -s -c $A -b $A -X POST "$BASE/admin/settings.php" -F "csrf=$(tok $TD/s.html)" -F xfer=preview -F "gvfile=@$TD/pic.gif;type=image/gif" -o /dev/null
curl -s -c $A -b $A "$BASE/admin/settings.php" -o $TD/s.html
ck 'a picture is refused' "$(grep -c 'That is not a JSON file' $TD/s.html)" 1
printf '{"format":' > $TD/broken.json
curl -s -c $A -b $A -X POST "$BASE/admin/settings.php" -F "csrf=$(tok $TD/s.html)" -F xfer=preview -F "gvfile=@$TD/broken.json;type=application/json" -o /dev/null
curl -s -c $A -b $A "$BASE/admin/settings.php" -o $TD/s.html
ck 'broken JSON is refused' "$(grep -c 'not a JSON file (or it is damaged)' $TD/s.html)" 1
# a file whose values carry markup: shown escaped
php -r 'echo json_encode(["format"=>"gnome-venture-settings","format_version"=>1,"app_version"=>"1.0.0","site_name"=>"<b>x</b>","settings"=>["motd"=>"<script>alert(1)</script>","<img src=x>"=>"1"]]);' > $TD/xss.json
curl -s -c $A -b $A -X POST "$BASE/admin/settings.php" -F "csrf=$(tok $TD/s.html)" -F xfer=preview -F "gvfile=@$TD/xss.json;type=application/json;filename=../../x(s)!.json" -o /dev/null
curl -s -c $A -b $A "$BASE/admin/settings.php?xfer=preview" -o $TD/s.html
ck 'preview shows escaped values' "$(grep -c '&lt;script&gt;alert(1)&lt;/script&gt;' $TD/s.html)" 1
ck 'no raw markup from the file' "$(grep -c '<script>alert(1)\|<img src=x>\|<b>x</b>' $TD/s.html)" 0
ck 'the file name is cleaned' "$(grep -o 'Preview of [^<]*' $TD/s.html)" 'Preview of xs.json'
curl -s -c $A -b $A -X POST "$BASE/admin/settings.php" -F "csrf=$(tok $TD/s.html)" -F xfer=cancel -o /dev/null
ck 'an unknown action is refused' "$(curl -s -b $A -X POST $BASE/admin/settings.php --data-urlencode "csrf=$(tok $TD/s.html)" -d xfer=zap -o /dev/null -w '%{http_code}')" 400
php "$HERE/settings_transfer.php" "$GAME" reset >/dev/null

if [ -d /opt/node-tools/node_modules/playwright ] || node -e "require('playwright')" 2>/dev/null; then
  NODE_PATH=${NODE_PATH:-/opt/node-tools/node_modules} node "$HERE/settings_transfer.js" "$BASE" "$GAME" "${SHOTS:-$TD}" 2>&1 | tee $TD/js.out | cut -c1-300
  F2=$(grep -c '^FAIL' $TD/js.out); [ "$(grep -c '^settings_transfer: done' $TD/js.out)" = 1 ] || F2=$((F2+1)); FAILS=$((FAILS+F2))
else echo "skip browser part (no playwright)"; fi
if grep -qE 'PHP (Warning|Notice|Deprecated|Fatal)' $LOG; then grep -E 'PHP (Warning|Notice|Deprecated|Fatal)' $LOG | head -5 | sed 's/^/FAIL php log: /'; FAILS=$((FAILS+1)); fi
[ "$FAILS" -eq 0 ] && echo "settings_transfer ok" || echo "$FAILS FAILED"
[ "$FAILS" -eq 0 ]
