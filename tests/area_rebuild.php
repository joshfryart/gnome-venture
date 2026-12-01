<?php
// 2.9.90 Rebuild the area (claude/plan-rebuild-final.md section 6, task 5): includes/area_rebuild.php and its places on screen.
// B formula at 0 / 33 / 34 / 99 / latched; the home floor; the best never drops; the first read is silent (old saves); each milestone pays once,
// also when another request got there first; the rewards and letters; town states, R and Standing unchanged; the Warden fold row; the banner,
// Wren's count, the map notes figure and the dock Now line; switch off / marks off = nothing.
// Usage: php tests/area_rebuild.php GAME_DIR [PORT]   (a walk.sh install: player "sprout"; with PORT a server for GAME_DIR answers on it)
$_SERVER['SCRIPT_NAME'] = '/index.php';
$GAME = $argv[1];
$PORT = (int)($argv[2] ?? 0);
require $GAME . '/includes/bootstrap.php';
require_once APP_ROOT . '/includes/stops.php';
require_once APP_ROOT . '/includes/stop_marks.php';
require_once APP_ROOT . '/includes/seals.php';
require_once APP_ROOT . '/includes/town_states.php';
$fails = 0;
function ok(string $what, bool $cond, string $extra = ''): void { global $fails; echo ($cond ? 'ok   ' : 'FAIL ') . $what . ($cond ? '' : "  ($extra)") . "\n"; if (!$cond) $fails++; }
function setg(string $k, string $v): void { set_setting($k, $v); setting('__reload__'); }
function done(): void { global $fails; echo $fails ? "$fails FAILED\n" : "ok\n"; exit($fails ? 1 : 0); }

$uid = (int)q_val("SELECT id FROM users WHERE username = 'sprout'");
ok('player sprout exists', $uid > 0);
$U = fn() => q_one('SELECT * FROM users WHERE id = ?', [$uid]);
$GLOBALS['CURRENT_USER'] = $U();
setg('stop_marks_open', '1'); setg('town_states_open', '1'); setg('stop_art_states_open', '1'); setg('area_rebuild_on', '1'); setg('repair_items_on', '0'); setg('npc_clockwork', '0');
ok('area_rebuild.php loads through rb_load', rb_load('area_rebuild') && function_exists('area_rb_after') && function_exists('area_rb_row_html') && function_exists('area_rb_tenths'));
if (!function_exists('area_rb_after')) done();
$na = (int)q_val("SELECT id FROM regions WHERE code = 'NA'");
$town = q_one("SELECT * FROM locations WHERE region_id = ? AND kind = 'market' ORDER BY id LIMIT 1", [$na]);
$tid = (int)$town['id'];
$home = (int)q_val('SELECT home_village_id FROM users WHERE id = ?', [$uid]);
$vill = array_map('intval', q("SELECT id FROM locations WHERE region_id = ? AND kind = 'village' ORDER BY id", [$na])->fetchAll(PDO::FETCH_COLUMN));
$N = count($vill);
$others = array_values(array_diff($vill, [$home]));
ok('home village is in the Maplewold, ' . $N . ' villages', in_array($home, $vill, true) && $N >= 8, (string)$N);
q('UPDATE users SET location_id = ?, location = ?, region_id = ?, game_day = 10, game_minute = 600, guest = 0 WHERE id = ?', [$tid, 'The Maplewold', $na, $uid]);
q("DELETE FROM expeditions WHERE user_id = ? AND status = 'active'", [$uid]);
$fresh = function () use ($uid, $vill, $tid) { foreach (array_merge($vill, [$tid]) as $l) mark_latched($uid, $l, true); town_states_reset(); area_rb_reset(); };
$clean = function () use ($uid, $fresh) {
    foreach (['stop_marks', 'region_seals', 'stop_mark_use', 'notices'] as $t) q("DELETE FROM $t WHERE user_id = ?", [$uid]);
    q('DELETE FROM stop_prog WHERE user_id = ?', [$uid]);
    foreach (['town_state_best', 'user_sight_titles'] as $t) { try { q("DELETE FROM $t WHERE user_id = ?", [$uid]); } catch (Throwable $e) {} }
    $fresh();
};
$latch = fn(int $lid) => db_insert('stop_marks', ['user_id' => $uid, 'location_id' => $lid, 'bar' => 'repairs', 'perk_key' => '', 'filled_on' => gclock_my_date(), 'latched_at' => now(), 'kept' => 0]);
$meter = fn(int $lid, int $n) => stop_prog_set($uid, $lid, 'meter:repairs', $n, ['d' => gclock_my_date(), 'mk' => 1]);
$rows = fn() => array_column(q("SELECT k, n FROM stop_prog WHERE user_id = ? AND location_id = ? AND k LIKE 'rb:%' ORDER BY k", [$uid, $tid])->fetchAll(), 'n', 'k');
$notes = fn() => q('SELECT text FROM notices WHERE user_id = ? ORDER BY id', [$uid])->fetchAll(PDO::FETCH_COLUMN);
$coins = fn() => (int)q_val('SELECT coins FROM users WHERE id = ?', [$uid]);
$xp = fn() => (int)q_val('SELECT xp FROM users WHERE id = ?', [$uid]);
$qty = fn(string $slug) => (int)q_val('SELECT ui.qty FROM user_items ui JOIN items i ON i.id = ui.item_id WHERE ui.user_id = ? AND i.slug = ?', [$uid, $slug]);
$loc = fn(int $lid) => q_one('SELECT * FROM locations WHERE id = ?', [$lid]);
/** Latch villages (not the home) until B now is at least $t tenths. */
$raise = function (int $t) use ($uid, $na, $others, $latch, $fresh) {
    foreach ($others as $v) { if (area_rb_raw($uid, $na) >= $t) return; if (!isset(mark_latched($uid, $v)['repairs'])) $latch($v); $fresh(); }
};

echo "== B, per village (section 6.1)\n";
ok('w: bar 0 = 0, 33 = 485, 34 = 500, 99 = 900, latched = 1000', area_rb_weight(0, false, false) === 0 && area_rb_weight(33, false, false) === 485 && area_rb_weight(34, false, false) === 500 && area_rb_weight(99, false, false) === 900 && area_rb_weight(40, true, false) === 1000);
ok('w: the home village at least 500 (10 = 500, 99 = 900)', area_rb_weight(10, false, true) === 500 && area_rb_weight(0, false, true) === 500 && area_rb_weight(99, false, true) === 900);
ok('w: integer only (bar 50 = 598)', area_rb_weight(50, false, false) === 500 + intdiv(400 * 16, 65));
$clean();
ok('new gnome: B = the home floor / N', area_rb_raw($uid, $na) === intdiv(500, $N), (string)area_rb_raw($uid, $na));
$meter($others[0], 33); $meter($others[1], 34); $meter($others[2], 99); $latch($others[3]); $fresh();
$want = intdiv(500 + 485 + 500 + 900 + 1000, $N);
ok("bars 33 / 34 / 99 / latched + home: B = $want", area_rb_raw($uid, $na) === $want, (string)area_rb_raw($uid, $na));
ok('shown with one decimal', area_rb_pct(463) === '46.3%' && area_rb_pct(0) === '0.0%' && area_rb_pct(1000) === '100%' && area_rb_pct(150) === '15.0%');
ok('bar class in 5% steps: rbw45 at 46.3%, rbw0, rbw100', area_rb_wclass(463) === 'rbw45' && area_rb_wclass(49) === 'rbw0' && area_rb_wclass(1000) === 'rbw100');
ok('never under the stepped town figure (10 x R)', area_rb_tenths($uid, $na) >= 10 * town_region_repair($uid, $na));
$best = area_rb_tenths($uid, $na);
ok('best stored on the town row (rb:best)', (int)($rows()['rb:best'] ?? -1) === $best, json_encode($rows()));
$meter($others[2], 40); $fresh();   // mark_decay or a reset lowers a bar
ok('a bar goes down: B now lower, the best shown stays', area_rb_raw($uid, $na) < $best && area_rb_tenths($uid, $na) === $best && (int)$rows()['rb:best'] === $best);

echo "== old saves: the first read is silent\n";
$clean();
$raise(520);
$b = area_rb_raw($uid, $na);
$c0 = $coins(); $x0 = $xp();
$t = area_rb_tenths($uid, $na);
$r = $rows();
ok("first read at B $b: rb:init and a silent rb:15 / rb:34 / rb:50, nothing over", isset($r['rb:init']) && ($r['rb:15'] ?? null) === 0 && ($r['rb:34'] ?? null) === 0 && ($r['rb:50'] ?? null) === 0 && !isset($r['rb:75']) && !isset($r['rb:100']), json_encode($r));
ok('...no reward, no letter', $coins() === $c0 && $xp() === $x0 && $notes() === [] && $qty('birch-log') === 0);
ok('...and mark_after\'s hook pays nothing either', area_rb_after($U(), $loc($others[0])) === [] && $coins() === $c0 && $notes() === []);
$clean();
foreach ($vill as $v) $latch($v); $fresh();
ok('a gnome from before at 100%: silent rb:100, no title', area_rb_tenths($uid, $na) === 1000 && ($rows()['rb:100'] ?? null) === 0 && area_rb_after($U(), $loc($others[0])) === [] && $notes() === []);

echo "== milestones pay once\n";
$clean();
area_rb_tenths($uid, $na);   // the first look (a new gnome): only the home floor
ok('first look: nothing passed', array_keys($rows()) === ['rb:best', 'rb:init'], json_encode($rows()));
$raise(150);
$c0 = $coins();
$L = area_rb_after($U(), $loc($others[0]));
ok('First cart at 15%: a result line, +50 Petals (tier 1), Wren\'s letter', count($L) === 1 && str_starts_with($L[0], '🛒 First cart') && $coins() === $c0 + 50 && count($notes()) === 1 && str_contains($notes()[0], 'first cart') && ($rows()['rb:15'] ?? null) === 1, json_encode([$L, $notes()]));
ok('...once: the next act pays nothing', area_rb_after($U(), $loc($others[0])) === [] && $coins() === $c0 + 50 && count($notes()) === 1);
$raise(340);
db_insert('stop_prog', ['user_id' => $uid, 'location_id' => $tid, 'k' => 'rb:34', 'n' => 1, 'data' => null, 'updated_at' => now()]);   // another request's insert won
ok('Scaffolds up already taken by another request: no items, no letter here', area_rb_after($U(), $loc($others[0])) === [] && $qty('birch-log') === 0 && count($notes()) === 1);
q("DELETE FROM stop_prog WHERE user_id = ? AND location_id = ? AND k = 'rb:34'", [$uid, $tid]);
$L = area_rb_after($U(), $loc($others[0]));
ok('Scaffolds up: 3 of the area\'s {a} (birch-log), a letter', count($L) === 1 && str_contains($L[0], 'Scaffolds up') && $qty('birch-log') === 3 && count($notes()) === 2 && str_contains((string)($notes()[1] ?? ''), 'Scaffolds'), json_encode([$L, $notes()]));
$raise(500); $c0 = $coins(); $x0 = $xp();
$L = area_rb_after($U(), $loc($others[0]));
ok('Half mended: +100 Petals, +40 XP (tier 1), a letter', count($L) === 1 && str_contains($L[0], 'Half mended') && $coins() === $c0 + 100 && $xp() >= $x0 + 40 && count($notes()) === 3, json_encode([$L, $coins() - $c0, $xp() - $x0]));
$raise(750);
$L = area_rb_after($U(), $loc($others[0]));
ok('Market day back: 3 of the area\'s {b} (pine-resin), a letter; no NPC moves', count($L) === 1 && str_contains($L[0], 'Market day') && $qty('pine-resin') === 3 && count($notes()) === 4, json_encode($L));
$raise(1000); $latch($home); $fresh();
$L = area_rb_after($U(), $loc($others[0]));
$title = (bool)q_val('SELECT 1 FROM user_sight_titles WHERE user_id = ? AND title = ?', [$uid, 'Rebuilder of The Maplewold']);
ok('Rebuilt: the title "Rebuilder of The Maplewold" and a letter', count($L) === 1 && str_contains($L[0], 'Rebuilder of The Maplewold') && $title && count($notes()) === 5, json_encode($L));
ok('every milestone paid once (n = 1)', array_intersect_key($rows(), array_flip(['rb:15', 'rb:34', 'rb:50', 'rb:75', 'rb:100'])) == ['rb:15' => 1, 'rb:34' => 1, 'rb:50' => 1, 'rb:75' => 1, 'rb:100' => 1], json_encode($rows()));
$ban = town_banner_html($uid, $na, (string)$town['name']);
ok('banner: the plaque with the gnome\'s name and the game day', str_contains($ban, 'rb-plaque') && str_contains($ban, 'Rebuilt by ' . e(gnome_name($U()))) && str_contains($ban, 'game day'), $ban);
$clean(); area_rb_tenths($uid, $na); $raise(560);
$c0 = $coins();
$L = area_rb_after($U(), $loc($others[0]));
ok('a jump past three milestones pays all three, in order', count($L) === 3 && str_starts_with($L[0], '🛒') && str_contains($L[2], 'Half mended') && $coins() === $c0 + 150 && count($notes()) === 3, json_encode($L));

echo "== town states, R and Standing do not move\n";
$clean(); $meter($others[0], 40); $meter($others[1], 20); $latch($others[2]); $fresh();
$st1 = [town_state($uid, $na), town_region_parts($uid, $na), region_standing($uid, $na)['total']];
setg('area_rebuild_on', '0'); $fresh();
$st0 = [town_state($uid, $na), town_region_parts($uid, $na), region_standing($uid, $na)['total']];
setg('area_rebuild_on', '1'); $fresh();
ok('town state, R parts and Standing are the same with Rebuild on and off', $st1 == $st0, json_encode([$st1, $st0]));
ok('...and R is still the stepped figure', town_region_repair($uid, $na) === (int)floor(100 * (2 + 2) / (2 * $N)));
ok('a Seal at Rebuild 0%: the Seal is held, Rebuild unchanged', (function () use ($clean, $uid, $na, $fresh) { $clean(); db_insert('region_seals', ['user_id' => $uid, 'region_id' => $na, 'earned_at' => now()]); $fresh(); return seal_held($uid, $na) && area_rb_raw($uid, $na) === intdiv(500, count(town_region_villages($na))); })());

echo "== the Warden fold\n";
$clean(); $meter($others[0], 40); $fresh();
$p = seal_warden_parts($uid, [['NA']], 1, 'Somewhere');
$fig = seal_area_name($na) . ': Rebuilt ' . area_rb_pct(area_rb_tenths($uid, $na));
ok('fold row "' . $fig . ' (does not open doors)"', in_array($fig . ' (does not open doors)', $p['rows'], true), json_encode($p['rows']));
ok('...before the Seal line, which stays last', end($p['rows']) === '(Seal at ' . seal_threshold() . '% Standing.)');
ok('the three lines carry no Rebuild number (one number: Standing)', count($p['lines']) === 3 && !preg_grep('/[Rr]ebuil/', $p['lines']), json_encode($p['lines']));
setg('area_rebuild_on', '0');
ok('switch off: no fold row', !preg_grep('/Rebuilt/', seal_warden_parts($uid, [['NA']], 1, 'Somewhere')['rows']));
setg('area_rebuild_on', '1');

echo "== where it shows\n";
$b = area_rb_tenths($uid, $na);
$row = area_rb_row_html($uid, $na);
ok('stop card row: "🧱 Maplewold ' . area_rb_pct($b) . '" and a thin bar', str_contains($row, '🧱 Maplewold <b>' . area_rb_pct($b) . '</b>') && str_contains($row, 'rbfill ' . area_rb_wclass($b)), $row);
$ban = town_banner_html($uid, $na, (string)$town['name']);
ok('town banner: the Rebuild bar under the ladder, the old text stays', str_contains($ban, '<div class="rb-ban">') && strpos($ban, 'rb-ban') > strpos($ban, 'stb-ladder') && str_contains($ban, 'stb-word') && str_contains($ban, 'Rebuilt ' . area_rb_pct($b)), $ban);
ok('...the next milestone named', str_contains($ban, 'First cart at 15%'), $ban);
ok('...no strips before 15%', !str_contains($ban, 'rb-cart') && !str_contains($ban, 'rb-scaf'));
$raise(760);
$ban = town_banner_html($uid, $na, (string)$town['name']);
ok('at 75%+: cart mark, scaffold strip and bunting strip', str_contains($ban, 'rb-cart') && str_contains($ban, 'rb-scaf') && str_contains($ban, 'rb-bunt') && !str_contains($ban, 'rb-plaque'), $ban);
$cnt = town_state_count_html($uid, $na);
ok('Wren\'s area page: the town count stays, the Rebuild line and bar follow', str_contains($cnt, 'tstate-count') && str_contains($cnt, 'rebuilt <b>' . area_rb_pct(area_rb_tenths($uid, $na)) . '</b>') && str_contains($cnt, 'rbbar'), $cnt);
ok('...the parts list: chapters (not The Crossing, not The Last Page), the Town square', str_contains($cnt, 'rb-parts') && str_contains($cnt, 'Sugar Shack') && str_contains($cnt, 'Town square') && !str_contains($cnt, 'Two Lamps') && !str_contains($cnt, 'Roll of Keepers'), $cnt);
$parts = area_rb_parts($uid, $na);
ok('parts are story only: B is the same with every part ticked or not', count($parts) >= 2 && !array_filter($parts, fn($x) => $x['done']));
foreach (['row' => $row, 'banner' => $ban, 'count' => $cnt] as $k => $h) ok("$k: classes only (no style attribute, no script)", !preg_match('~style=|<script|onclick~i', $h));
require_once APP_ROOT . '/includes/map_notes.php';
ok('map notes strip: one figure', map_notes_rb($uid, $na) === ' <span class="mvn-sum rb-sum">🧱 Rebuilt <b>' . area_rb_pct(area_rb_tenths($uid, $na)) . '</b></span>');
require_once APP_ROOT . '/includes/dock.php';
$place = array_values(array_filter(dock_now($U())['here'], fn($r) => $r['k'] === 'place'))[0] ?? [];
ok('dock Now tab: the place line carries "Rebuilt ' . area_rb_pct(area_rb_tenths($uid, $na)) . '"', str_contains((string)($place['sub'] ?? ''), 'Rebuilt ' . area_rb_pct(area_rb_tenths($uid, $na))), json_encode($place));
ok('dock plate: no Rebuild figure', !str_contains(json_encode(dock_status($U())), 'Rebuil'));

echo "== off\n";
setg('area_rebuild_on', '0'); $fresh();
$r0 = $rows();
$meter($others[5], 90); $fresh();
ok('switch off: no row, no banner bar, no count line, no figure, no hook', area_rb_row_html($uid, $na) === '' && !str_contains(town_banner_html($uid, $na, 'X'), 'rb-ban') && !str_contains(town_state_count_html($uid, $na), 'rbbar') && map_notes_rb($uid, $na) === '' && area_rb_after($U(), $loc($others[0])) === []);
ok('...and nothing written', $rows() == $r0, json_encode([$rows(), $r0]));
setg('area_rebuild_on', '1'); setg('stop_marks_open', '0'); $fresh();
ok('Lasting marks off: nothing', area_rb_row_html($uid, $na) === '' && area_rb_after($U(), $loc($others[0])) === [] && area_rb_figure($uid, $na) === '');
setg('stop_marks_open', '1'); $fresh();
ok('the hub: no hook, no row', area_rb_after($U(), ['id' => 1, 'kind' => 'hub', 'region_id' => 0]) === [] && area_rb_row_html($uid, 0) === '');

if ($PORT > 0) {
    echo "== pages\n";
    $ck = tempnam(sys_get_temp_dir(), 'arbck');
    $get = function (string $path) use ($PORT, $ck): string {
        $c = curl_init('http://127.0.0.1:' . $PORT . '/' . $path);
        curl_setopt_array($c, [CURLOPT_RETURNTRANSFER => true, CURLOPT_COOKIEJAR => $ck, CURLOPT_COOKIEFILE => $ck, CURLOPT_TIMEOUT => 60]);
        $h = (string)curl_exec($c); curl_close($c); return $h;
    };
    $lp = $get('login.php');
    preg_match('/name="csrf" value="([^"]*)"/', $lp, $m);
    $c = curl_init('http://127.0.0.1:' . $PORT . '/login.php');
    curl_setopt_array($c, [CURLOPT_RETURNTRANSFER => true, CURLOPT_COOKIEJAR => $ck, CURLOPT_COOKIEFILE => $ck, CURLOPT_POST => true, CURLOPT_POSTFIELDS => http_build_query(['csrf' => $m[1] ?? '', 'username' => 'sprout', 'password' => 'TestPass123!'])]);
    curl_exec($c); curl_close($c); unset($c);
    $h = $get('town.php');
    ok('town page: rebuild.css linked, the Rebuild bar in the banner', str_contains($h, 'assets/rebuild.css') && str_contains($h, 'class="rb-ban"'), substr(strip_tags($h), 0, 200));
    $h = $get('here.php');
    ok('Here page at the town: the Rebuild bar', str_contains($h, 'class="rb-ban"'));
    setg('area_rebuild_on', '0');
    $h = $get('town.php');
    ok('switch off: no stylesheet, no bar', !str_contains($h, 'assets/rebuild.css') && !str_contains($h, 'rb-ban'));
    setg('area_rebuild_on', '1');
    @unlink($ck);
}
done();
