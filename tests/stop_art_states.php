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
setg('repair_items_on', '0');   // 2.9.90 core pin (plan-rebuild-final.md 10): no repair crates, so this suite keeps testing the bars as before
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
    $h = (string)curl_exec($c); unset($c); return $h;
};
$post = function (string $path, array $f) use ($PORT, $ck): string {
    $c = curl_init('http://127.0.0.1:' . $PORT . '/' . $path);
    curl_setopt_array($c, [CURLOPT_RETURNTRANSFER => true, CURLOPT_COOKIEJAR => $ck, CURLOPT_COOKIEFILE => $ck, CURLOPT_POST => true, CURLOPT_POSTFIELDS => http_build_query($f), CURLOPT_TIMEOUT => 60]);
    $h = (string)curl_exec($c); unset($c); return $h;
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
setg('stop_jobs_on', '0'); $fresh();
ok('a haven never ruined: fixed (stop_jobs_on 0: as before)', stop_art_state($uid, $intact) === 'fixed');
setg('stop_jobs_on', '1'); $fresh();
if (stop_job_place($intact)) {   // 3.0.01 owner decision (plan-stop-jobs.md 8g): an open haven with a repair job goes by the job, like a village (the full cover is tests/stop_jobs.php)
    ok('a haven never ruined, with a repair job: ruin until stage 1 of the job is done', stop_art_job_haven($intact) && stop_art_state($uid, $intact) === 'ruin');
    stop_prog_set($uid, (int)$intact['id'], 'meter:repairs', STOP_ART_WORK_AT, ['d' => gclock_my_date(), 'mk' => 1, 'job' => 1]); $fresh();
    ok('...stage 1 done (Repairs 34): work', stop_art_state($uid, $intact) === 'work');
    db_insert('stop_marks', ['user_id' => $uid, 'location_id' => (int)$intact['id'], 'bar' => 'repairs', 'perk_key' => '', 'filled_on' => gclock_my_date(), 'latched_at' => now(), 'kept' => 0]); mark_latched($uid, (int)$intact['id'], true); $fresh();
    ok('...the job done (latched): fixed', stop_art_state($uid, $intact) === 'fixed');
    q('DELETE FROM stop_marks WHERE user_id = ? AND location_id = ?', [$uid, (int)$intact['id']]); q("DELETE FROM stop_prog WHERE user_id = ? AND location_id = ? AND k = 'meter:repairs'", [$uid, (int)$intact['id']]); mark_latched($uid, (int)$intact['id'], true); $fresh();
} else ok('a haven never ruined and no job place in this world: fixed', !stop_art_job_haven($intact) && stop_art_state($uid, $intact) === 'fixed');
ok('a ruined haven is never taken for an open one', !stop_art_job_haven($hav));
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

echo "== 2.9.81 the progress card (stop_art_card_html: a bar that loads as you work)\n";
$attr = fn(string $h, string $a) => preg_match('/' . preg_quote($a, '/') . '="([^"]*)"/', $h, $m) ? $m[1] : null;
$clean(); $stamp((int)$pop['id']); $meter((int)$pop['id'], 12); $meter((int)$pop['id'], 40, 'larder'); $fresh();
$c = stop_art_caption_html($uid, $pop, stop_art_layers($uid, $pop));
ok('ruin: one card, the state word with its icon and "Repairs 12 of 100"', substr_count($c, 'class="sart-cap sartcard sart-cap-ruin"') === 1 && str_contains($c, '🏚️ Ruined') && str_contains($c, 'Repairs 12 of 100'), strip_tags($c));
ok('...data-sart-lid / now / max / state for the page script and tests', $attr($c, 'data-sart-lid') === (string)$pop['id'] && $attr($c, 'data-sart-now') === '12' && $attr($c, 'data-sart-max') === '100' && $attr($c, 'data-sart-state') === 'ruin');
ok('...a real progressbar 0-100 with a text value', str_contains($c, 'role="progressbar" aria-label="Repairs" aria-valuemin="0" aria-valuemax="100" aria-valuenow="12" aria-valuetext="Repairs 12 of 100: Ruined"'), $c);
ok('...the fill (no-script width 10%), the tick at 34 and the marks "work" and "fixed"', str_contains($c, 'class="sartc-fill sartw10" data-sfill="' . $pop['id'] . ':main" data-v="12" data-m="100"') && str_contains($c, 'class="sartc-tick"') && str_contains($c, '>work<') && str_contains($c, '>fixed<'), $c);
ok('...Larder 40/100 and Cheer 0/100 as mini bars', str_contains($c, '40/100') && str_contains($c, '0/100') && str_contains($c, 'aria-valuetext="Larder 40 of 100"') && str_contains($c, 'aria-valuetext="Cheer 0 of 100"'), strip_tags($c));
ok('...one next-step line (stop jobs: only the job moves Repairs here): "Finish stage 1 of the repair job to get the scaffolding up (22 to go)."', str_contains($c, '<p class="sartc-next">Finish stage 1 of the repair job to get the scaffolding up (22 to go).</p>'), strip_tags($c));
setg('stop_jobs_on', '0'); $fresh();
$c0 = stop_art_caption_html($uid, $pop, stop_art_layers($uid, $pop));
ok('...stop_jobs_on 0: "Raise Repairs to 34 to get the scaffolding up (22 to go)." and no job line', str_contains($c0, '<p class="sartc-next">Raise Repairs to 34 to get the scaffolding up (22 to go).</p>') && !str_contains($c0, 'sartc-job'), strip_tags($c0));
setg('stop_jobs_on', '1'); $fresh();
ok('...no inline style (the CSP has no inline styles)', !str_contains($c, 'style='));
$meter((int)$pop['id'], 46); $fresh();
q("DELETE FROM stop_prog WHERE user_id = ? AND location_id = ? AND k LIKE 'job:%'", [$uid, (int)$pop['id']]);   // the bar was set by hand: the job reads its stage from it again
$c = stop_art_caption_html($uid, $pop);
ok('work: "🔨 Being worked on", "Repairs 46 of 100", the amber class, now 46', str_contains($c, 'sart-cap-work') && str_contains($c, '🔨 Being worked on') && str_contains($c, 'Repairs 46 of 100') && $attr($c, 'data-sart-now') === '46' && str_contains($c, 'sartw45'), strip_tags($c));
ok('...next (stop jobs): "Finish the repair job to mend it for good (54 to go)." and the job line is on stage 2 of 3', str_contains($c, 'Finish the repair job to mend it for good (54 to go).') && str_contains($c, 'stage 2 of 3'), strip_tags($c));
setg('stop_jobs_on', '0'); $fresh();
ok('...stop_jobs_on 0, next: "Fill Repairs to 100 to mend it for good (54 to go)."', str_contains($c0 = stop_art_caption_html($uid, $pop), 'Fill Repairs to 100 to mend it for good (54 to go).'), strip_tags($c0));
setg('stop_jobs_on', '1'); $fresh();
$fresh();
ok('home village under 34: "Being worked on" with its real Repairs (the floor), the same bar', str_contains($hc = stop_art_caption_html($uid, q_one('SELECT * FROM locations WHERE id = ?', [$home])), 'sart-cap-work') && $attr($hc, 'data-sart-now') === '0' && str_contains($hc, 'Repairs 0 of 100'), strip_tags($hc));
$latch((int)$pop['id']); $fresh();
$c = stop_art_caption_html($uid, $pop);
ok('fixed: "🌟 Fixed", Repairs 100 of 100, a full bar', str_contains($c, 'sart-cap-fixed') && str_contains($c, '🌟 Fixed') && str_contains($c, 'Repairs 100 of 100') && $attr($c, 'data-sart-now') === '100' && str_contains($c, 'sartw100'), strip_tags($c));
ok('...next: the Larder step', str_contains($c, 'Fill Larder for crates and sacks by the door (60 to go).'), strip_tags($c));
$latch((int)$pop['id'], 'larder'); $fresh();
$c = stop_art_caption_html($uid, $pop, stop_art_layers($uid, $pop));
ok('...Larder latched: "full · stocked" and "Larder full: the shelves are stocked"', str_contains($c, 'full · stocked') && str_contains($c, 'Larder full: the shelves are stocked.') && str_contains($c, 'sartc-chip is-full'), strip_tags($c));
$latch((int)$pop['id'], 'cheer'); $fresh();
ok('...all three: "Mended, stocked and merry for good."', str_contains(stop_art_caption_html($uid, $pop), 'Mended, stocked and merry for good.'));
$clean(); $stamp((int)$hav['id']); $fresh();
$c = stop_art_caption_html($uid, $hav);
ok('haven, no repair: Ruined, "Stage 0 of 4", the stage bar (max 4, tick at the first stage)', str_contains($c, 'sart-cap-ruin') && str_contains($c, 'Stage 0 of 4') && $attr($c, 'data-sart-max') === '4' && str_contains($c, 'aria-label="Repair stages"') && str_contains($c, 'sartc-tick sartc-tick-h'), strip_tags($c));
ok('...next: "Take on the repair here to start mending it."', str_contains($c, 'Take on the repair here to start mending it.'), strip_tags($c));
db_insert('landmark_repairs', ['user_id' => $uid, 'landmark_id' => (int)$hav['lm_id'], 'stage' => 1, 'started_at' => now()]); $fresh();
$c = stop_art_caption_html($uid, $hav);
ok('haven, one stage done: Being worked on, "Stage 1 of 4", now 1, "(3 to go)"', str_contains($c, 'sart-cap-work') && str_contains($c, 'Stage 1 of 4') && $attr($c, 'data-sart-now') === '1' && str_contains($c, 'Finish the repair stages to make it safe (3 to go).'), strip_tags($c));
db_insert('landmark_rebuilds', ['user_id' => $uid, 'landmark_id' => (int)$hav['lm_id'], 'done_at' => now()]); $fresh();
ok('haven rebuilt: Fixed, "Stage 4 of 4"', str_contains($c = stop_art_caption_html($uid, $hav), 'sart-cap-fixed') && str_contains($c, 'Stage 4 of 4'), strip_tags($c));
ok('a town: no card (towns keep their own strip)', stop_art_caption_html($uid, $town) === '' && stop_art_card_html($uid, $town) === '');
setg('stop_art_states_open', '0'); $fresh();
ok('off: no card', stop_art_caption_html($uid, $pop) === '' && stop_art_card_html($uid, $hav) === '');
setg('stop_art_states_open', '1'); $fresh();
$clean(); $fresh();

echo "== the moment of change: flash lines from mark_after()\n";
setg('stop_jobs_on', '0');   // stop jobs: acts that fill Repairs at a village are the path with the switch off; the job's own lines are the next block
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
setg('stop_jobs_on', '1');

echo "== the moment of change with stop jobs on: the stages of the repair job\n";
require_once APP_ROOT . '/includes/stop_jobs.php';
require_once APP_ROOT . '/includes/local.php';
$jclean = function () use ($uid) { q("DELETE FROM stop_prog WHERE user_id = ? AND k LIKE 'job:%'", [$uid]); q('DELETE FROM stop_log WHERE user_id = ?', [$uid]); };
$cid = (int)$clo['id'];
$uWas = $U();
// the job at a stage, its materials handed over, one work unit short of the stage's end; the bar where the job puts it
$jobAt = function (int $stage) use ($uid, $clo, $cid, $meter, $fresh, $jclean): void {
    $jclean();
    $need = stop_job_plan($uid, $clo)['units_need'];
    foreach (['job:v' => 1, 'job:stage' => $stage, 'job:brought' => 1, 'job:units' => $need - 1] as $k => $n) stop_prog_set($uid, $cid, $k, $n);
    $meter($cid, stop_job_bar($stage, $need - 1, $need)); $fresh(); mark_latched($uid, $cid, true);
    q('UPDATE users SET energy = 30, game_minute = 600, carry_minutes = 0 WHERE id = ?', [$uid]);
};
$clean(); $stamp($cid);
ok('Cloverholt is a job place', stop_job_place($clo));
$jobAt(0);
$lines = mark_after($U(), $clo, $act, '', false);
ok('an act feeds no Repairs at a job place: no scaffolding line, the bar stays under 34', !preg_grep('/scaffolding|Wren pastes/', $lines) && mark_bar_get($uid, $cid, 'repairs') < 34, json_encode($lines));
$c = stop_art_caption_html($uid, $clo);
ok('the card has the job line where the crate row was, and the next step is stage 1 of the job', str_contains($c, 'class="sartc-crate sartc-job" id="crate"') && str_contains($c, 'data-job="work"') && str_contains($c, 'Finish stage 1 of the repair job to get the scaffolding up'), strip_tags($c));
[$okW, $msgW] = stop_job_work($U(), $clo, 0);
ok('stage 1 done (Repairs 34): "The scaffolding is up at Cloverholt. Wren has started a fresh drawing."', $okW && mark_bar_get($uid, $cid, 'repairs') === 34 && str_contains((string)$msgW, '🔨 The scaffolding is up at Cloverholt. Wren has started a fresh drawing.'), (string)$msgW);
$fresh();
ok('...the picture is Being worked on, the next step is to finish the job', stop_art_state($uid, $clo) === 'work' && str_contains(stop_art_caption_html($uid, $clo), 'Finish the repair job to mend it for good'));
$jobAt(1);
[$okW, $msgW] = stop_job_work($U(), $clo, 0);
ok('stage 2 done (Repairs 67): no picture line, nothing changes to look at', $okW && mark_bar_get($uid, $cid, 'repairs') === 67 && !preg_match('/scaffolding|Wren pastes/', (string)$msgW), (string)$msgW);
$jobAt(2);
[$okW, $msgW] = stop_job_work($U(), $clo, 0);
ok('stage 3 done, the latch: "Cloverholt is mended. Wren pastes the old drawing beside the new one."', $okW && isset(mark_latched($uid, $cid, true)['repairs']) && str_contains((string)$msgW, '🌟 Cloverholt is mended. Wren pastes the old drawing beside the new one.'), (string)$msgW);
$fresh();
ok('...the picture is Fixed and the job line says it is done (no button)', stop_art_state($uid, $clo) === 'fixed' && str_contains($c = stop_art_caption_html($uid, $clo), 'data-job="done"') && !str_contains($c, 'data-jobopen'), strip_tags($c));
setg('stop_art_states_open', '0'); $clean(); $stamp($cid); $jobAt(0);
[$okW, $msgW] = stop_job_work($U(), $clo, 0);
ok('stop_art_states_open 0: the stage is done, no Wren lines', $okW && mark_bar_get($uid, $cid, 'repairs') === 34 && !preg_match('/scaffolding|Wren pastes/', (string)$msgW), (string)$msgW);
setg('stop_art_states_open', '1');
$jclean(); $clean(); $fresh(); mark_latched($uid, $cid, true);
q('UPDATE users SET energy = ?, game_minute = ?, carry_minutes = ?, game_day = ? WHERE id = ?', [(int)$uWas['energy'], (int)$uWas['game_minute'], (int)$uWas['carry_minutes'], (int)$uWas['game_day'], $uid]);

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
ok("...with Wren's cover note", str_contains($c, 'That’s how they got like this.'));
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
    $h = $get('here.php');
    ok('Here at Repairs 60: the card says so (data-sart-now 60, under the villagers in .hubside)', str_contains($h, 'data-sart-now="60"') && (bool)preg_match('~class="hubside"[^>]*>.*?class="sart-cap sartcard sart-cap-work"~s', $h), substr(strip_tags($between($h, 'sartcard', ['</div>'])), 0, 200));
    $js = json_decode($get('dockstate.php?sart=1'), true);
    ok('dockstate.php?sart=1: the fresh card for the dock refresh after a background post', is_array($js) && str_contains((string)($js['sart'] ?? ''), 'data-sart-now="60"'), substr(json_encode($js), 0, 200));
    ok('dockstate.php without sart=1: no card (no cost)', is_array($js2 = json_decode($get('dockstate.php'), true)) && !isset($js2['sart']));
    $goTo($aco);
    $a = $get('here.php');
    ok('off-road Acornby: a kind + landscape stop scene', (bool)preg_match('/data-hub="stop-[a-z]+-forest/', $a), $hereFrag($a));
    ok('no PHP warnings on the pages', !preg_match('/(Warning|Notice|Deprecated|Fatal error)<\/b>:/', $h . $t . $a));
    $goTo(q_one('SELECT * FROM locations WHERE id = ?', [$home]));
}
echo "== 2.9.90 repair crates (repair_items_on 1, repair_needs.php): Maplewold is tier 1 (gate 100 only), the latch waits for the crate\n";
if (rb_load('repair_needs') && $act) {
    $gclean = function () use ($uid) { q("DELETE FROM stop_prog WHERE user_id = ? AND (k LIKE 'gate%' OR k = 'gatelesson')", [$uid]); $r = &repair_req(); $r = ['lines' => [], 'held' => []]; };
    $clean(); $gclean(); setg('stop_marks_open', '1'); setg('stop_art_states_open', '1'); setg('repair_items_on', '1'); setg('repair_free_gates', '4');
    setg('stop_jobs_on', '0');   // stop jobs: crate holds, Wren's crate at gate 100 and the crate row are the machinery of the switch off (at a job place the job's bring replaces them: tests/stop_jobs.php)
    $stamp((int)$clo['id']); $meter((int)$clo['id'], 30); $fresh();
    $lines = mark_after($U(), $clo, $act, '', false);
    ok('gates on: crossing 34 in a tier 1 area is not held (the scaffolding line as before)', in_array('🔨 The scaffolding is up at Cloverholt. Wren has started a fresh drawing.', $lines, true), json_encode($lines));
    $meter((int)$clo['id'], 99); $fresh(); q('DELETE FROM stop_log WHERE user_id = ?', [$uid]);
    $lines = mark_after($U(), $clo, $act, '', false);
    ok('gates on, a free crate left: Wren pays gate 100, the latch and her line', in_array('🌟 Cloverholt is mended. Wren pastes the old drawing beside the new one.', $lines, true) && in_array('Wren left a crate here. Next stop, bring your own: 3 Birch Log.', $lines, true), json_encode($lines));
    $clean(); $gclean(); db_insert('stop_prog', ['user_id' => $uid, 'location_id' => 0, 'k' => 'gatefree', 'n' => 99, 'data' => '{"old":0}', 'updated_at' => now()]);
    $stamp((int)$clo['id']); $meter((int)$clo['id'], 50); $fresh(); repair_gate_paid($uid, $clo); $meter((int)$clo['id'], 99); $fresh();   // first read under 90
    $lines = mark_after($U(), $clo, $act, '', false); $fresh();
    ok('no free crates left: held at 99, no latch, the held line', !isset(mark_latched($uid, (int)$clo['id'], true)['repairs']) && mark_bar_get($uid, (int)$clo['id'], 'repairs') === 99
        && !preg_grep('/is mended/', $lines) && (bool)preg_grep('/^Hand in the crate \(3 Birch Log\)\. \d+ banked\.$/', $lines), json_encode($lines));
    $c = stop_art_caption_html($uid, $clo);
    ok('the card gains the crate row (id="crate") and says why the bar holds', str_contains($c, 'class="sartc-crate" id="crate"') && str_contains($c, 'crate of 3 Birch Log')
        && str_contains($c, 'aria-valuetext="99 of 100, held until the crate is handed in"') && str_contains($c, 'Held at 99. The crate: 3 Birch Log.'), strip_tags($c));
    setg('repair_items_on', '0'); $fresh();
    ok('switch back off: no crate row (the pin)', !str_contains(stop_art_caption_html($uid, $clo), 'sartc-crate'));
    $clean(); $gclean();
    setg('stop_jobs_on', '1');
} else echo "skip (repair_needs.php not there)\n";
$clean();
setg('stop_marks_open', '0');
done();
