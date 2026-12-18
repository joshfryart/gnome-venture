# v2.0.61: Puzzles smoke test: locked for players, open when puzzles_open=1, every picture and its still exist, page wires the JS.
GAME=$1; PORT=$2; ROUTER=$3; BASE=http://127.0.0.1:$PORT
S=$(mktemp -d)   # 3.0.08: own scratch folder, so two runs at once do not share files
php -d session.save_path=/tmp -S 127.0.0.1:$PORT -t $GAME $ROUTER >$S/pz-php.log 2>&1 & PID=$!; sleep 1
trap "kill $PID 2>/dev/null; rm -rf \"$S\"" EXIT
csrf() { grep -o 'name="csrf" value="[^"]*"' "$1" | head -1 | sed 's/.*value="\([^"]*\)".*/\1/'; }
dbx() { php -r '$p=new PDO("sqlite:'$GAME'/data/game.sqlite"); $p->exec($argv[1]);' "$1"; }
login() { rm -f $1; curl -s -c $1 -b $1 $BASE/login.php > $S/pz.html; curl -s -c $1 -b $1 -X POST $BASE/login.php --data-urlencode "csrf=$(csrf $S/pz.html)" -d username=$2 --data-urlencode "password=$3" -o /dev/null; }
ok() { if [ "$2" = "$3" ]; then echo "ok   $1"; else echo "FAIL $1 (got '$2', want '$3')"; fi; }
login $S/pz-p 'sprout' 'TestPass123!'
dbx "INSERT OR REPLACE INTO settings (name,value) VALUES ('puzzles_open','0')"; dbx "INSERT OR REPLACE INTO settings (name,value) VALUES ('jigsaw_open','0')"   # 3.0.01: On by default now, so "off" is stored (Jigsaw off keeps this suite's world to GIFsaw's 7 pictures)
ok "locked: player is redirected" "$(curl -s -b $S/pz-p -o /dev/null -w '%{http_code}' $BASE/gifsaw.php)" 302
curl -s -b $S/pz-p $BASE/games.php > $S/pz.html; ok "locked: no Puzzles tile" "$(grep -c 'puzzles.php' $S/pz.html)" 0
dbx "INSERT OR REPLACE INTO settings (name,value) VALUES ('puzzles_open','1')"
curl -s -b $S/pz-p $BASE/gifsaw.php > $S/pz.html
# v2.0.69: logged-out front page demo
curl -s $BASE/index.php > $S/pz-f.html
ok "front: demo on (3 pictures, puzzles.js, play table)" "$(grep -c 'id="pz-data"' $S/pz-f.html)$(grep -c 'assets/puzzles.js' $S/pz-f.html)$(grep -c 'id="game"' $S/pz-f.html)$(grep -o '"gif"' $S/pz-f.html | wc -l | tr -d ' ')" 1113
ok "front: offers sign-up on the win card" "$(grep -c 'Join the Hollow' $S/pz-f.html)" 1
dbx "INSERT OR REPLACE INTO settings (name,value) VALUES ('puzzles_front','0')"
ok "front: switched off = no demo" "$(curl -s $BASE/index.php | grep -c 'id="pz-data"')" 0
dbx "DELETE FROM settings WHERE name='puzzles_front'"
ok "open: page loads for a player" "$(grep -c 'id="pz-data"' $S/pz.html)" 1
ok "open: puzzles.js wired" "$(grep -c 'assets/puzzles.js' $S/pz.html)" 1
# v2.0.69: hub + redirects
ok "hub: player redirect when closed handled above; hub loads" "$(curl -s -b $S/pz-p -o /dev/null -w '%{http_code}' $BASE/puzzles.php)" 200
curl -s -b $S/pz-p $BASE/puzzles.php > $S/pz.html
ok "hub: puzzlehub.js wired, puzzles.js not" "$(grep -c 'assets/puzzlehub.js' $S/pz.html)$(grep -c 'assets/puzzles.js' $S/pz.html)" 10
ok "hub: links GIFsaw + 3 coming soon" "$(grep -c 'href="[^"]*gifsaw.php"' $S/pz.html)$(grep -c 'Coming soon' $S/pz.html)" 13
ok "old ?t link redirects to gifsaw" "$(curl -s -b $S/pz-p -o /dev/null -w '%{http_code} %{redirect_url}' "$BASE/puzzles.php?t=5&seed=9&x=1" | sed 's#http://[^/]*##')" "302 /gifsaw.php?t=5&seed=9"
curl -s -b $S/pz-p $BASE/gifsaw.php > $S/pz.html
ok "open: Motion button" "$(grep -c 'id="anim"' $S/pz.html)" 1
N=0; for f in $(php -r '$j=preg_match("#id=\"pz-data\">(.*?)</script>#s", file_get_contents($argv[1]), $m) ? json_decode($m[1], true) : []; foreach ($j as $p) echo basename(strtok($p["gif"], "?")), " ", basename(strtok($p["still"], "?")), "\n";' "$S/pz.html" | tr ' ' '\n'); do
  N=$((N+1)); [ -s "$GAME/assets/img/puzzles/$f" ] || echo "FAIL missing picture file: $f"
done
ok "pictures listed (7 gifs + 7 stills)" "$N" 14
# v2.0.68: the cast. Every cast picture exists (a -dark twin is optional), and the page shows the host and the hint/scatter faces
for c in jeff-point jeff-key jeff-sleep jeff-oops jeff-gnomehat jeff-water jeff-snail jeff-trophy jeff-point-dark jeff-key-dark jeff-sleep-dark jeff-oops-dark jeff-gnomehat-dark jeff-water-dark jeff-snail-dark jeff-trophy-dark jeff-host tile-puzzles puzzles-banner jeff-cheer win-scene jeff-think ffej-scatter wizard-hint empty-box tourney-banner trophy-gold badge-silver badge-bronze badge-entered wizard-hourglass ffej-caught; do
  [ -s "$GAME/assets/img/puzzles/cast/$c.png" ] || echo "FAIL missing cast art: cast/$c.png"
done
ok "Jeff hosts the library" "$(grep -c 'Jeff:</b>' $S/pz.html)" 1
ok "pictures come from puzzle_pics" "$(php -r '$p=new PDO("sqlite:'$GAME'/data/game.sqlite"); echo $p->query("SELECT COUNT(*) FROM puzzle_pics WHERE source=\"builtin\" AND active=1 AND slug NOT LIKE \"jig-%\"")->fetchColumn();')" 7
dbx "UPDATE puzzle_pics SET active=0 WHERE slug='pig'"
curl -s -b $S/pz-p $BASE/gifsaw.php > $S/pz.html
ok "a switched-off picture leaves the library" "$(grep -c 'pig.gif' $S/pz.html)" 0
dbx "UPDATE puzzle_pics SET active=1 WHERE slug='pig'"
ok "seeded scramble (mulberry32, ?seed=)" "$(grep -c 'function mulberry32' $GAME/assets/puzzles.js)$(grep -c 'seed=(' $GAME/assets/puzzles.js)" 11
ok "no Math.random left in the layout" "$(grep -cE 'rnd\(a,b\)\{ return a\+Math.random|Math.random\(\)<\.5|Math.random\(\)\*\(i\+1\)' $GAME/assets/puzzles.js)" 0
dbx "INSERT OR REPLACE INTO settings (name,value) VALUES ('puzzles_open','0')"
echo "== php log"; grep -iE 'fatal|warning|notice|deprecated' $S/pz-php.log || echo "(none)"
