<?php
// 2.8.101 Stop art states (claude/proposal-stop-states.md slices 1, 4, 5, 6; includes/stop_art.php): per gnome, every village (and haven) stop is
// Ruined, Being worked on or Fixed (Unknown before the first visit), read from the Repairs bar and the stamps, never stored. The home village and a
// stop the gnome knows well (local / pillar) floor at 'work'; a latch is for good; towns are not part of it (town_states.php). Havens: their own
// landmark ruin (ruined + repair stages). Layers: stocked / merry (half layers at 50), lamp (tier >= 1). Pictures: state twin, else the fixed one
// (CSS filter). The catalogue type is written into locations.stop_type once (owner's decision 1); off-road villages get the stop scenes (decision 2).
// Small markers: trail strip / route menu, region map badge, Almanac before and after. Wren: flash lines, the area count and cover note.
// Setting off (stop_art_states_open = 0) = the stop pages exactly as before (golden hashes recorded from the 2.8.100 code).
// Usage: php tests/stop_art_states.php GAME_DIR [PORT]   (a walk.sh install: player "sprout"; with PORT a server for GAME_DIR answers on it)
$_SERVER['SCRIPT_NAME'] = '/index.php';
$GAME = $argv[1];
$PORT = (int)($argv[2] ?? 0);
require $GAME . '/includes/bootstrap.php';
require_once APP_ROOT . '/includes/adventure.php';
require_once APP_ROOT . '/includes/world.php';
require_once APP_ROOT . '/includes/stops.php';
require_once APP_ROOT . '/includes/stop_marks.php';
require_once APP_ROOT . '/includes/stop_pass.php';
require_once APP_ROOT . '/includes/roads.php';
require_once APP_ROOT . '/includes/maps.php';
require_once APP_ROOT . '/includes/here_view.php';
require_once APP_ROOT . '/includes/almanac_notes.php';
$fails = 0;
function ok(string $what, bool $cond, string $extra = ''): void { global $fails; echo ($cond ? 'ok   ' : 'FAIL ') . $what . ($cond ? '' : "  ($extra)") . "\n"; if (!$cond) $fails++; }
function setg(string $k, string $v): void { set_setting($k, $v); setting('__reload__'); }
function done(): void { global $fails; echo $fails ? "$fails FAILED\n" : "ok\n"; exit($fails ? 1 : 0); }

$uid = (int)q_val("SELECT id FROM users WHERE username = 'sprout'");
$admin = (int)q_val("SELECT id FROM users WHERE username = 'admin'");
ok('player sprout exists', $uid > 0 && $admin > 0);
$na = (int)q_val("SELECT id FROM regions WHERE code = 'NA'");
$L = fn(string $name) => q_one('SELECT * FROM locations WHERE name = ?', [$name]);
$home = (int)q_val('SELECT home_village_id FROM users WHERE id = ?', [$uid]);
$pop = $L('Poppyburrow'); $clo = $L('Cloverholt'); $aco = $L('Acornby');
$town = q_one("SELECT * FROM locations WHERE region_id = ? AND kind = 'market' ORDER BY id LIMIT 1", [$na]);
$hav = q_one("SELECT l.*, m.id AS lm_id FROM landmarks m JOIN locations l ON l.id = m.location_id WHERE m.kind = 'haven' AND m.ruined = 1 ORDER BY m.id LIMIT 1");
ok('the places: home Honeybrook, Poppyburrow and Cloverholt on the road, Acornby off it, a ruined haven', $home === (int)$L('Honeybrook')['id'] && $pop && $clo && $aco && !on_road((int)$aco['id']) && $hav);
$U = fn() => q_one('SELECT * FROM users WHERE id = ?', [$uid]);
$clean = function () use ($uid, $admin, $hav) {
    foreach (['stop_marks', 'stop_stamps', 'stop_mark_use'] as $t) q("DELETE FROM $t WHERE user_id IN (?, ?)", [$uid, $admin]);
    q("DELETE FROM stop_prog WHERE user_id IN (?, ?) AND k LIKE 'meter:%'", [$uid, $admin]);
    q('DELETE FROM stop_adoptions WHERE user_id IN (?, ?)', [$uid, $admin]);
    q('DELETE FROM landmark_repairs WHERE user_id IN (?, ?)', [$uid, $admin]);
    q('DELETE FROM landmark_rebuilds WHERE user_id IN (?, ?)', [$uid, $admin]);
    q('DELETE FROM stop_log WHERE user_id IN (?, ?)', [$uid, $admin]);
    if (function_exists('stop_art_reset')) stop_art_reset();
};
$stamp = fn(int $lid, int $who = 0) => db_insert('stop_stamps', ['user_id' => $who ?: $uid, 'location_id' => $lid, 'first_at' => now(), 'visits' => 1]);
$latch = function (int $lid, string $bar = 'repairs', int $who = 0) use ($uid) { db_insert('stop_marks', ['user_id' => $who ?: $uid, 'location_id' => $lid, 'bar' => $bar, 'perk_key' => '', 'filled_on' => gclock_my_date(), 'latched_at' => now(), 'kept' => 0]); mark_latched($who ?: $uid, $lid, true); };
$meter = fn(int $lid, int $n, string $bar = 'repairs', int $who = 0) => stop_prog_set($who ?: $uid, $lid, 'meter:' . $bar, $n, ['d' => gclock_my_date(), 'mk' => 1]);
$fresh = function () use ($uid, $admin, $pop, $clo, $aco, $home) { if (function_exists('stop_art_reset')) stop_art_reset(); foreach ([$uid, $admin] as $w) foreach ([(int)$pop['id'], (int)$clo['id'], (int)$aco['id'], $home] as $l) mark_latched($w, $l, true); };

// ---------------------------------------------------------------- HTTP helpers
$ck = tempnam(sys_get_temp_dir(), 'sack');
$get = function (string $path) use ($PORT, $ck): string {
    $c = curl_init('http://127.0.0.1:' . $PORT . '/' . $path);
    curl_setopt_array($c, [CURLOPT_RETURNTRANSFER => true, CURLOPT_COOKIEJAR => $ck, CURLOPT_COOKIEFILE => $ck, CURLOPT_TIMEOUT => 60]);
    $h = (string)curl_exec($c); curl_close($c); return $h;
};
$post = function (string $path, array $f) use ($PORT, $ck): string {
    $c = curl_init('http://127.0.0.1:' . $PORT . '/' . $path);
    curl_setopt_array($c, [CURLOPT_RETURNTRANSFER => true, CURLOPT_COOKIEJAR => $ck, CURLOPT_COOKIEFILE => $ck, CURLOPT_POST => true, CURLOPT_POSTFIELDS => http_build_query($f), CURLOPT_TIMEOUT => 60]);
    $h = (string)curl_exec($c); curl_close($c); return $h;
};
$norm = fn(string $h) => trim(preg_replace('/\s+/', ' ', preg_replace('/\d+/', '', preg_replace('/name="(csrf|_n)" value="[^"]*"/', '', $h))));
$between = function (string $h, string $a, array $bs): string { $i = strpos($h, $a); if ($i === false) return ''; $j = false; foreach ($bs as $b) { $j = strpos($h, $b, $i); if ($j !== false) break; } return substr($h, $i, ($j === false ? strlen($h) : $j) - $i); };
/** The stop page head: the place header up to the stop panel (no weather chips). */
$stopFrag = fn(string $h) => $norm(preg_replace('~<p class="ph-chips">.*?</p>~s', '', $between($h, '<header class="ph', ['<section class="st"'])));
/** The Here picture: the scene wrapper, the back picture, and whatever sits between the svg's end and the legend. */
$hereFrag = fn(string $h) => preg_match('~<div class="hubscene[^"]*" data-hub="[^"]*">~', $h, $a) && preg_match('~<image class="pix back" href="[^"]*"~', $h, $b) ? $norm($a[0] . $b[0]) : '';
$goTo = fn(array $loc) => q('UPDATE users SET location_id = ?, region_id = ?, game_day = 10, game_minute = 600, guest = 0 WHERE id = ?', [(int)$loc['id'], (int)$loc['region_id'], $uid]);
q("DELETE FROM expeditions WHERE user_id = ? AND status = 'active'", [$uid]);

if ($PORT > 0) {
    echo "== setting off: the stop pages are exactly as in 2.8.100 (golden hashes)\n";
    $clean();
    setg('stop_marks_open', '1');
    setg('stop_art_states_open', '0');
    $lp = $get('login.php');
    preg_match('/name="csrf" value="([^"]*)"/', $lp, $m);
    $post('login.php', ['csrf' => $m[1] ?? '', 'username' => 'sprout', 'password' => 'TestPass123!']);
    $goTo($pop);
    $h0 = $get('here.php'); $t0 = $get('town.php');
    $goTo($aco);
    $a0 = $get('here.php');
    ok('logged in: the stop page shows', str_contains($t0, 'Poppyburrow'), substr(strip_tags($t0), 0, 200));
    $G = ['here' => sha1($hereFrag($h0)), 'stop' => sha1($stopFrag($t0)), 'offroad' => sha1($hereFrag($a0))];
    $GOLD = ['here' => '7683ab3551097507710be9602d86a68e656f05fc', 'stop' => '46029641d1d689f337bb5efd6d396d685fe634dd', 'offroad' => '3479cfe389312b6cb4678ecb3786dfa369772e20'];   // recorded from the 2.8.100 code
    foreach ($G as $k => $v) ok("golden $k with stop_art_states_open = 0", $v === $GOLD[$k], "got $v; if the page changed on purpose, record the new hash here");
    ok('off: no state banner, caption or badge', !str_contains($t0, 'stb-kick">Stop state') && !str_contains($h0, 'sart-cap') && !str_contains($t0, 'sart-'));
    if (getenv('SA_GOLD_DUMP')) { echo "--- here\n" . $hereFrag($h0) . "\n--- stop\n" . $stopFrag($t0) . "\n--- off\n" . $hereFrag($a0) . "\n"; }
}

$have = is_file(APP_ROOT . '/includes/stop_art.php');
ok('includes/stop_art.php is there', $have);
if (!$have) done();
require_once APP_ROOT . '/includes/stop_art.php';

echo "== the setting\n";
$sch = settings_schema()['stop_art_states_open'] ?? null;
ok('stop_art_states_open is in the settings list, default 1 (on)', $sch && (string)$sch['default'] === '1');
ok('its label says what it does and that it needs Lasting marks', $sch && str_contains((string)$sch['label'], 'Lasting marks') && str_starts_with((string)$sch['label'], 'Stop pictures:'));
$clean();
setg('stop_marks_open', '1'); setg('stop_art_states_open', '0'); $fresh();
ok('off: every stop is fixed', stop_art_state($uid, $pop) === 'fixed' && stop_art_state($uid, $aco) === 'fixed' && !stop_art_on());
setg('stop_marks_open', '0'); setg('stop_art_states_open', '1'); $fresh();
ok('on without lasting marks: still fixed (needs stop_marks_open)', stop_art_state($uid, $pop) === 'fixed' && !stop_art_on());
setg('stop_marks_open', '1'); $fresh();
ok('both on: stop art states are on', stop_art_on());

echo "== the state (proposal section 2)\n";
$clean();
ok('unvisited: unknown', stop_art_state($uid, $pop) === 'unknown');
$stamp((int)$pop['id']); $fresh();
ok('visited, Repairs 0: ruin', stop_art_state($uid, $pop) === 'ruin');
$meter((int)$pop['id'], 33); $fresh();
ok('Repairs 33: ruin', stop_art_state($uid, $pop) === 'ruin');
$meter((int)$pop['id'], 34); $fresh();
ok('Repairs 34: work', stop_art_state($uid, $pop) === 'work');
$meter((int)$pop['id'], 99); $fresh();
ok('Repairs 99: work', stop_art_state($uid, $pop) === 'work');
$latch((int)$pop['id']); $fresh();
ok('Repairs latched: fixed', stop_art_state($uid, $pop) === 'fixed');
q('UPDATE users SET game_day = game_day + 30 WHERE id = ?', [$uid]); $fresh();
ok('...still fixed after 30 sleeps', stop_art_state($uid, $pop) === 'fixed');
q('UPDATE users SET game_day = 10 WHERE id = ?', [$uid]);
ok('the home village at Repairs 0 (stamped or not): work', stop_art_state($uid, $L('Honeybrook')) === 'work');
ok('a market town: fixed at any bar', stop_art_state($uid, $town) === 'fixed');
$meter((int)$town['id'], 10);
ok('...also with Repairs 10', stop_art_state($uid, $town) === 'fixed');
$stamp((int)$clo['id']); $fresh();
ok('Cloverholt visited, Repairs 0: ruin', stop_art_state($uid, $clo) === 'ruin');
db_insert('stop_adoptions', ['location_id' => (int)$clo['id'], 'user_id' => $uid, 'founder_id' => $uid, 'tier' => 1, 'adopted_at' => now()]); $fresh();
ok('a stop the gnome knows well (pillar: adopted) floors at work, never stored', stop_art_state($uid, $clo) === 'work' && mark_bar_get($uid, (int)$clo['id'], 'repairs') === 0);
q('DELETE FROM stop_adoptions WHERE location_id = ?', [(int)$clo['id']]);
for ($i = 0; $i < 20; $i++) db_insert('stop_log', ['user_id' => $uid, 'location_id' => (int)$clo['id'], 'visit_key' => 'sa-test-' . $i, 'act' => 'rest', 'kind' => 'rest', 'day' => '2026-01-' . sprintf('%02d', 1 + $i % 28), 'at' => now()]);
$fresh();
ok('...and as a local (20 acts here): work', stop_fam_level($uid, (int)$clo['id']) === 'local' && stop_art_state($uid, $clo) === 'work');
$stamp((int)$pop['id'], $admin); $fresh();
ok('a second gnome sees their own state at the same stop (ruin, sprout: fixed)', stop_art_state($admin, $pop) === 'ruin' && stop_art_state($uid, $pop) === 'fixed');

echo "== havens (their own landmark ruin)\n";
$stamp((int)$hav['id']); $fresh();
ok('a ruined haven, no repair: ruin', stop_art_state($uid, $hav) === 'ruin');
db_insert('landmark_repairs', ['user_id' => $uid, 'landmark_id' => (int)$hav['lm_id'], 'stage' => 1, 'started_at' => now()]); $fresh();
ok('one stage done: work', stop_art_state($uid, $hav) === 'work');
db_insert('landmark_rebuilds', ['user_id' => $uid, 'landmark_id' => (int)$hav['lm_id'], 'done_at' => now()]); $fresh();
ok('rebuilt by this gnome: fixed', stop_art_state($uid, $hav) === 'fixed');
$intact = q_one("SELECT l.* FROM landmarks m JOIN locations l ON l.id = m.location_id WHERE m.kind = 'haven' AND m.ruined = 0 ORDER BY m.id LIMIT 1");
$stamp((int)$intact['id']); $fresh();
ok('a haven never ruined: fixed', stop_art_state($uid, $intact) === 'fixed');
$lmRow = q_one('SELECT * FROM landmarks WHERE id = ?', [(int)$hav['lm_id']]);
q('DELETE FROM landmark_rebuilds WHERE user_id = ?', [$uid]); $fresh();
ok('a haven under repair: the live picture with the work class (no work picture drawn)', str_contains(landmark_scene($lmRow, false, 'work'), 'lmscene-work'));

echo "== layers\n";
$clean(); $stamp((int)$pop['id']); $fresh();
ok('no bars: no layers', stop_art_layers($uid, $pop) === []);
$latch((int)$pop['id'], 'larder'); $fresh();
ok('Larder latched: stocked', in_array('stocked', stop_art_layers($uid, $pop), true));
$meter((int)$pop['id'], 50, 'cheer'); $fresh();
ok('Cheer 50: merry1 (half layer)', in_array('merry1', stop_art_layers($uid, $pop), true) && !in_array('merry', stop_art_layers($uid, $pop), true));
$latch((int)$pop['id'], 'cheer'); $fresh();
ok('Cheer latched: merry', in_array('merry', stop_art_layers($uid, $pop), true));
db_insert('stop_adoptions', ['location_id' => (int)$pop['id'], 'user_id' => $admin, 'founder_id' => $admin, 'tier' => 1, 'adopted_at' => now()]); $fresh();
ok('tier 1 (shared): lamp, for every gnome', in_array('lamp', stop_art_layers($uid, $pop), true) && in_array('lamp', stop_art_layers($admin, $pop), true));
q('DELETE FROM stop_adoptions WHERE location_id = ?', [(int)$pop['id']]);

echo "== pictures: the state twin, else the fixed picture\n";
$scn = APP_ROOT . '/assets/img/scenes/';
ok('fixed: the fixed header', stop_art_file('mill', 'fixed') === 'stop-mill.png' && stop_art_file('mill') === 'stop-mill.png');
ok('a missing twin falls back to the fixed header without error', is_file($scn . 'stop-mill-ruin.png') || stop_art_file('mill', 'ruin') === 'stop-mill.png');
ok('an unknown type still falls back to the market picture', stop_art_file('no-such-type', 'work') === 'stop-market.png');
$made = [];
if (!is_file($scn . 'stop-mill-work.png')) { copy($scn . 'stop-mill.png', $scn . 'stop-mill-work.png'); $made[] = 'stop-mill-work.png'; }
ok('a drawn twin is used', stop_art_file('mill', 'work') === 'stop-mill-work.png');
ok('scene: here-<key>-ruin.png, else here-stop-<kind>-ruin.png, else the fixed file', stop_art_scene('stop-zz-nowhere', 'ruin') === 'here-stop-zz-nowhere.png');
if (!is_file($scn . 'here-stop-mill-ruin.png')) { copy($scn . 'here-stop-mill.png', $scn . 'here-stop-mill-ruin.png'); $made[] = 'here-stop-mill-ruin.png'; }
ok('...the kind fallback twin', in_array(stop_art_scene('stop-mill-nowhere_x', 'ruin'), ['here-stop-mill-ruin.png', 'here-stop-mill-nowhere_x-ruin.png'], true));
foreach ($made as $f) unlink($scn . $f);
ok('small picture: stops/<type>-<state>.png, else the fixed one', in_array(stop_art_small('mill', 'ruin'), ['assets/img/stops/mill-ruin.png', 'assets/img/stops/mill.png'], true) && stop_art_small('mill', 'fixed') === 'assets/img/stops/mill.png');

echo "== decision 1: the catalogue type draws the picture (locations.stop_type)\n";
$catType = '';
foreach (mark_catalogue() as $p) if ($p['loc_id'] === (int)$pop['id']) $catType = $p['type'];
q('UPDATE locations SET stop_type = ? WHERE id = ?', ['shrine', (int)$pop['id']]);
setg('stop_art_types_done', '0');
$n = stop_art_types_sync();
ok('Poppyburrow is an inn in the catalogue, and the sync writes it', $catType === 'inn' && q_val('SELECT stop_type FROM locations WHERE id = ?', [(int)$pop['id']]) === 'inn' && $n > 0, "$catType / $n");
ok('the sync is idempotent (a second run changes nothing)', stop_art_types_sync() === 0);
$pop = $L('Poppyburrow');   // its row now carries the catalogue type

echo "== decision 2: off-road villages get the kind + landscape scenes\n";
ok('on: an off-road village uses the stop pictures', here_kind($aco) === 'stop');
setg('stop_art_states_open', '0');
ok('off: as before (village)', here_kind($aco) === 'village');
setg('stop_art_states_open', '1'); $fresh();

echo "== the banner (town_state_banner_html, reused)\n";
$clean(); $stamp((int)$pop['id']); $meter((int)$pop['id'], 12); $meter((int)$pop['id'], 40, 'larder'); $fresh();
$b = stop_art_banner_html($uid, $pop);
ok('ruin: the state word, the 3-step ladder', str_contains($b, 'stb stb-ruin') && str_contains($b, 'Ruined') && str_contains($b, 'Being worked on') && str_contains($b, 'Fixed'));
ok('...the next step with the real Repairs numbers', str_contains($b, 'Repairs 12 of 34'), strip_tags($b));
ok('...what the Larder and Cheer latches add', str_contains($b, 'Larder 40 of 100') && str_contains($b, 'Cheer 0 of 100'), strip_tags($b));
$meter((int)$pop['id'], 60); $fresh();
ok('work: Repairs 60 of 100', str_contains(stop_art_banner_html($uid, $pop), 'stb-work') && str_contains(stop_art_banner_html($uid, $pop), 'Repairs 60 of 100'));
$latch((int)$pop['id']); $fresh();
ok('fixed: mended for good', str_contains(stop_art_banner_html($uid, $pop), 'stb-fixed') && str_contains(stop_art_banner_html($uid, $pop), 'Mended for good'));
ok('a town has no stop banner', stop_art_banner_html($uid, $town) === '');

echo "== the moment of change: flash lines from mark_after()\n";
$clean(); $stamp((int)$clo['id']); $meter((int)$clo['id'], 30); $fresh();
$act = null;
foreach (stop_acts() as $a) if (mark_act_bars($a, stop_type_of($clo))[0] === 'repairs' && mark_base_points($a) >= 4) { $act = $a; break; }
ok('an act that feeds Repairs', $act !== null);
$lines = mark_after($U(), $clo, $act, '', false);
ok('crossing 34: "The scaffolding is up at Cloverholt. Wren has started a fresh drawing."', in_array('🔨 The scaffolding is up at Cloverholt. Wren has started a fresh drawing.', $lines, true), json_encode($lines));
$meter((int)$clo['id'], 99); $fresh(); q('DELETE FROM stop_log WHERE user_id = ?', [$uid]);
$lines = mark_after($U(), $clo, $act, '', false);
ok('the latch: "Cloverholt is mended. Wren pastes the old drawing beside the new one."', in_array('🌟 Cloverholt is mended. Wren pastes the old drawing beside the new one.', $lines, true), json_encode($lines));
setg('stop_art_states_open', '0'); $clean(); $stamp((int)$clo['id']); $meter((int)$clo['id'], 30); $fresh();
$lines = mark_after($U(), $clo, $act, '', false);
ok('off: no Wren lines', !preg_grep('/scaffolding|Wren pastes/', $lines), json_encode($lines));
setg('stop_art_states_open', '1'); $fresh();

echo "== small markers\n";
$clean(); $stamp((int)$pop['id']); $fresh();
$img = route_stop_img($pop, 'st', $uid);
ok('trail strip: the real type, in its state (inn, ruin or the fixed inn with a ruin badge)', (str_contains($img, 'stops/inn-ruin.png') || str_contains($img, 'stops/inn.png')) && str_contains($img, 'sart-ruin'), $img);
ok('trail strip, unvisited: the "?" ghost', str_contains(route_stop_img($clo, 'st', $uid), 'sart-unknown'));
setg('stop_art_states_open', '0');
ok('off: as before (village = inn picture, no class)', route_stop_img($clo, 'st', $uid) === route_stop_img($clo, 'st'));
setg('stop_art_states_open', '1'); $fresh();
ok('map badge: an svg marker in the state', str_contains(stop_art_badge_svg($uid, $pop, 8), 'sart-b-ruin') && stop_art_badge_svg($uid, $town, 8) === '');
$latch((int)$pop['id']); $fresh();
$an = almanac_place_notes($U(), (string)$pop['slug']);
ok('Almanac: "as you found it" beside "as it stands" once fixed, with the day', str_contains($an, 'As you found it') && str_contains($an, 'As it stands') && str_contains($an, gclock_my_date()), strip_tags($an));

echo "== Wren's area count (behind seals_open)\n";
setg('seals_open', '1');
$c = stop_art_count_html($uid, $na);
ok('"Mended 1 of 10 · under repair 1 · still in ruins 8"', str_contains($c, 'Mended 1 of 10 · under repair 1 · still in ruins 8'), strip_tags($c));
ok("...with Wren's cover note", str_contains($c, 'Every roof you see sagging'));
setg('seals_open', '0');
ok('seals off: no count', stop_art_count_html($uid, $na) === '');

if ($PORT > 0) {
    echo "== the pages, on\n";
    $clean(); setg('stop_marks_open', '1'); setg('stop_art_states_open', '1');
    $goTo($pop);
    $h = $get('here.php'); $t = $get('town.php');
    ok('Here: the picture carries the state (twin or filter) and a caption', (bool)preg_match('/class="hubscene[^"]*sart-ruin/', $h) && str_contains($h, 'class="sart-cap'), substr(strip_tags($h), 0, 300));
    ok('stop page: the banner, Ruined, Repairs 0 of 34', str_contains($t, 'stb stb-ruin') && str_contains($t, 'Repairs 0 of 34'));
    $meter((int)$pop['id'], 60);
    $t = $get('town.php');
    ok('stop page at Repairs 60: Being worked on', str_contains($t, 'stb stb-work') && str_contains($t, 'Repairs 60 of 100'));
    $goTo($aco);
    $a = $get('here.php');
    ok('off-road Acornby: a kind + landscape stop scene', (bool)preg_match('/data-hub="stop-[a-z]+-forest/', $a), $hereFrag($a));
    ok('no PHP warnings on the pages', !preg_match('/(Warning|Notice|Deprecated|Fatal error)<\/b>:/', $h . $t . $a));
    $goTo(q_one('SELECT * FROM locations WHERE id = ?', [$home]));
}
$clean();
setg('stop_marks_open', '0');
done();
