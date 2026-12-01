#!/usr/bin/env bash
# 2.9.90 rebuild the area, core hooks (claude/plan-rebuild-final.md sections 2, 4, 10):
#  1. tests/rebuild_hooks.php: settings, rb_load, the hooks in stops.php / stop_marks.php / flash() (no-op without the other tasks' files, each switch 0, marks off)
#  2. HTTP: pages render with Lasting marks on and off, no PHP warnings; layout.php links actfx.css / crate.css / rebuild.css / actfx.js only when the file is there and its switch is on
# Usage: rebuild_hooks.sh GAME PORT ROUTER (a walk.sh install: player "sprout", HOLLOW_OFF)
GAME=$1; PORT=${2:-8893}; ROUTER=${3:-$(dirname "$0")/router.php}
HERE=$(cd "$(dirname "$0")" && pwd)
FAILS=0
ck() { if [ "$2" = "$3" ]; then echo "ok   $1"; else echo "FAIL $1 (got '$2', want '$3')"; FAILS=$((FAILS+1)); fi; }
OUT=$(php -d error_reporting=-1 -d display_errors=1 -d session.save_path=/tmp "$HERE/rebuild_hooks.php" "$GAME" 2>&1)
echo "$OUT"
[ "$(echo "$OUT" | tail -1)" = ok ] || FAILS=$((FAILS+1))
echo "$OUT" | grep -qE "^(PHP )?(Warning|Notice|Deprecated|Fatal error)" && { echo "FAIL rebuild_hooks.php printed PHP warnings"; FAILS=$((FAILS+1)); }

BASE=http://127.0.0.1:$PORT; TD=$(mktemp -d); LOG=$TD/php.log
php -d session.save_path=/tmp -S 127.0.0.1:$PORT -t "$GAME" "$ROUTER" >$LOG 2>&1 & PID=$!
MADE=""
trap "kill \$PID 2>/dev/null; for f in \$MADE; do rm -f \"\$f\"; done; rm -rf \"$TD\"" EXIT
for _ in $(seq 1 50); do curl -s -o /dev/null "$BASE/login.php" && break; sleep 0.2; done
J=$TD/jar
tok() { grep -o 'name="csrf" value="[^"]*"' "$1" | head -1 | sed 's/.*value="\([^"]*\)".*/\1/'; }
curl -s -c $J -b $J "$BASE/login.php" -o $TD/l.html
curl -s -c $J -b $J -X POST "$BASE/login.php" --data-urlencode "csrf=$(tok $TD/l.html)" -d username=sprout --data-urlencode 'password=TestPass123!' -o /dev/null
setg() { php -r '$_SERVER["SCRIPT_NAME"] = "/index.php"; require $argv[1] . "/includes/bootstrap.php"; set_setting($argv[2], $argv[3]);' "$GAME" "$1" "$2"; }
page() { curl -s -b $J -c $J "$BASE/$1" -o $TD/p.html -w '%{http_code}'; }
present() { for f in actfx.css actfx.js crate.css rebuild.css; do [ -e "$GAME/assets/$f" ] && echo "assets/$f"; done | sort -u | tr '\n' ' ' | sed 's/ $//'; }   # a build task's real file (2.9.90 task 4: crate.css)
links() { grep -o 'assets/\(actfx\|crate\|rebuild\)\.\(css\|js\)' $TD/p.html | sort -u | tr '\n' ' ' | sed 's/ $//'; }
echo "== HTTP"
for m in 0 1; do
  setg stop_marks_open $m
  for p in garden.php here.php town.php; do ck "marks $m: $p renders" "$(page $p)" 200; done
  WANT=""; [ "$m" = 1 ] && WANT=$(for f in actfx.css actfx.js crate.css rebuild.css; do [ -e "$GAME/assets/$f" ] && echo "assets/$f"; done | sort | tr '\n' ' ' | sed 's/ $//')   # 2.9.90: the build tasks' files already there (task 3 ships actfx)
  ck "marks $m: only the rebuild assets whose files are there ('$WANT')" "$(links)" "$WANT"
done
# stand-in asset files, only where the real ones are absent (this is the suite's own copy of game/)
for f in actfx.css crate.css rebuild.css actfx.js; do [ -e "$GAME/assets/$f" ] || { echo "/* rebuild_hooks stand-in */" > "$GAME/assets/$f"; MADE="$MADE $GAME/assets/$f"; }; done
setg stop_marks_open 1
page garden.php >/dev/null
ck 'files there, switches on: three stylesheets and the script' "$(links)" "assets/actfx.css assets/actfx.js assets/crate.css assets/rebuild.css"
setg act_fx_on 0; page garden.php >/dev/null
ck 'act_fx_on 0: no actfx.css, no script' "$(links)" "assets/crate.css assets/rebuild.css"
setg act_fx_on 1; setg repair_items_on 0; setg area_rebuild_on 0; page garden.php >/dev/null
ck 'repair_items_on 0, area_rebuild_on 0: only actfx' "$(links)" "assets/actfx.css assets/actfx.js"
setg repair_items_on 1; setg area_rebuild_on 1; setg stop_marks_open 0; page garden.php >/dev/null
ck 'marks off: none' "$(links)" ""
curl -s "$BASE/login.php" -o $TD/p.html
ck 'signed out: none' "$(links)" ""
for f in $MADE; do rm -f "$f"; done; MADE=""
if grep -qE 'PHP (Warning|Notice|Deprecated|Fatal)' $LOG; then grep -E 'PHP (Warning|Notice|Deprecated|Fatal)' $LOG | head -5 | sed 's/^/FAIL php log: /'; FAILS=$((FAILS+1)); fi
[ "$FAILS" -eq 0 ] && echo "rebuild_hooks ok" || echo "$FAILS FAILED"
[ "$FAILS" -eq 0 ]
