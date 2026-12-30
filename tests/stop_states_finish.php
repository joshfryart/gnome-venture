<?php
// 2.9.89 Stop states, the parts not built in 2.8.101 (claude/proposal-stop-states.md; includes/stop_art.php):
//  (1) Wren's last page: the whole map of an area, every stop (village, haven) in its state, found or not, with the state badges, on the old map and on
//      the Map v2 sheet; a fold on Wren's area page, open by itself once every stop is mended.
//  (2) The Hearth layer (2.2): the gnome's own Hearth stop of the area (best adopted or founded stop), or a stop raised to tier 2 (shared): a ridge banner
//      on the Here picture (markup until drawn), a flag on the stop page header, a chip on the stop card; Wren's handcart once the area's Seal is held.
//  (3) Wren's letters by event (the notices): arriving in an area, the area first Mending, first Thriving. Once per gnome per area per event; a first look
//      only records the state (no back letters); a jump to Thriving sends one letter. Marks or stop states off: nothing.
// Usage: php tests/stop_states_finish.php GAME_DIR [PORT]   (a walk.sh install: player "sprout"; with PORT a server for GAME_DIR answers on it)
$_SERVER['SCRIPT_NAME'] = '/index.php';
$GAME = $argv[1];
$PORT = (int)($argv[2] ?? 0);
require $GAME . '/includes/bootstrap.php';
require_once APP_ROOT . '/includes/adventure.php';
require_once APP_ROOT . '/includes/world.php';
require_once APP_ROOT . '/includes/stops.php';
require_once APP_ROOT . '/includes/stop_marks.php';
require_once APP_ROOT . '/includes/stop_art.php';
require_once APP_ROOT . '/includes/town_states.php';
require_once APP_ROOT . '/includes/roads.php';
require_once APP_ROOT . '/includes/maps.php';
require_once APP_ROOT . '/includes/map_v2.php';
require_once APP_ROOT . '/includes/here_view.php';
require_once APP_ROOT . '/includes/journey.php';
require_once APP_ROOT . '/includes/world_v2.php';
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
$pop = $L('Poppyburrow'); $clo = $L('Cloverholt');
$town = town_of_region($na);
ok('the places: Poppyburrow, Cloverholt, the Maplewold town', $pop && $clo && $town && (int)$pop['region_id'] === $na);
$U = fn() => q_one('SELECT * FROM users WHERE id = ?', [$uid]);
$fresh = function () { stop_art_reset(); town_states_reset(); };
$clean = function () use ($uid, $admin, $fresh) {
    foreach (['stop_marks', 'stop_stamps', 'stop_mark_use', 'stop_log', 'notices', 'region_seals', 'town_state_best', 'landmark_repairs', 'landmark_rebuilds'] as $t) q("DELETE FROM $t WHERE user_id IN (?, ?)", [$uid, $admin]);
    q("DELETE FROM stop_prog WHERE user_id IN (?, ?) AND (k LIKE 'meter:%' OR k LIKE 'wren:%')", [$uid, $admin]);
    q('DELETE FROM stop_adoptions WHERE user_id IN (?, ?) OR founder_id IN (?, ?)', [$uid, $admin, $uid, $admin]);
    $fresh();
};
$stamp = fn(int $lid, int $who = 0) => db_insert('stop_stamps', ['user_id' => $who ?: $uid, 'location_id' => $lid, 'first_at' => now(), 'visits' => 1]);
$latch = function (int $lid, string $bar = 'repairs', int $who = 0) use ($uid) { db_insert('stop_marks', ['user_id' => $who ?: $uid, 'location_id' => $lid, 'bar' => $bar, 'perk_key' => '', 'filled_on' => gclock_my_date(), 'latched_at' => now(), 'kept' => 0]); mark_latched($who ?: $uid, $lid, true); };
$meter = fn(int $lid, int $n, string $bar = 'repairs', int $who = 0) => stop_prog_set($who ?: $uid, $lid, 'meter:' . $bar, $n, ['d' => gclock_my_date(), 'mk' => 1]);
$relatch = function () use ($uid, $admin) { stop_art_reset(); town_states_reset(); foreach (q('SELECT id FROM locations')->fetchAll(PDO::FETCH_COLUMN) as $l) { mark_latched($uid, (int)$l, true); mark_latched($admin, (int)$l, true); } };
$adopt = fn(int $lid, int $who, int $tier) => db_insert('stop_adoptions', ['location_id' => $lid, 'user_id' => $who, 'founder_id' => $who, 'tier' => $tier, 'adopted_at' => now()]);
$naVillages = array_map('intval', q("SELECT id FROM locations WHERE region_id = ? AND kind = 'village' ORDER BY id", [$na])->fetchAll(PDO::FETCH_COLUMN));
$notes = fn() => q('SELECT text FROM notices WHERE user_id = ? ORDER BY id', [$uid])->fetchAll(PDO::FETCH_COLUMN);
$lastNote = function () use ($notes) { $n = $notes(); return (string)end($n); };

$ck = tempnam(sys_get_temp_dir(), 'ssf');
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
$goTo = fn(array $loc) => q('UPDATE users SET location_id = ?, region_id = ?, game_day = 10, game_minute = 600, guest = 0 WHERE id = ?', [(int)$loc['id'], (int)$loc['region_id'], $uid]);
q("DELETE FROM expeditions WHERE user_id = ? AND status = 'active'", [$uid]);

setg('stop_marks_open', '1'); setg('stop_art_states_open', '1'); setg('town_states_open', '1'); setg('seals_open', '1');
if (setting('stop_art_types_done') !== '1') stop_art_types_sync();
$pop = $L('Poppyburrow'); $clo = $L('Cloverholt');

echo "== (2) the Hearth layer\n";
$clean(); $stamp((int)$pop['id']); $stamp((int)$clo['id']); $relatch();
ok('no adoption: no Hearth layer, no chip, no header flag', !in_array('hearth', stop_art_layers($uid, $pop), true) && !str_contains(stop_art_card_html($uid, $pop, stop_art_layers($uid, $pop)), 'sartc-hearth') && stop_art_hearth_header_html($uid, $pop) === '');
$adopt((int)$pop['id'], $uid, 0); $fresh();
ok('the gnome looks after Poppyburrow: it is their Hearth stop of the area', stop_art_hearth_lid($uid, $na) === (int)$pop['id']);
$lay = stop_art_layers($uid, $pop);
ok('...the Hearth layer appears (personal)', in_array('hearth', $lay, true) && !in_array('hearthcart', $lay, true), json_encode($lay));
ok('...not for another gnome (tier 0: not a raised stop)', !in_array('hearth', stop_art_layers($admin, $pop), true));
ok('...not at another stop of the area', !in_array('hearth', stop_art_layers($uid, $clo), true));
$card = stop_art_card_html($uid, $pop, $lay);
ok('...the card chip "your Hearth" with the banner', str_contains($card, 'sartc-chip sartc-hearth') && str_contains($card, 'your Hearth') && str_contains($card, 'sart-hflag-chip') && !str_contains($card, 'style='), strip_tags($card));
ok('...the stop page header flag (the drawn banner of its landscape)', str_contains(stop_art_hearth_header_html($uid, $pop), 'sart-hflag') && str_contains(stop_art_hearth_header_html($uid, $pop), 'here-stop-dress-banner-'), stop_art_hearth_header_html($uid, $pop));
$fakeL = ['w' => 480, 'spots' => [['k' => 'do', 'box' => [100, 60, 220, 140]]]];
$dress = stop_art_dress($fakeL, $lay, 'grassland');
ok('...the Here picture: the drawn banner of the landscape (here-stop-dress-banner-grassland_*.png) centred on the ridge of the do box', count($dress) === 1 && $dress[0]['k'] === 'sart-hearth' && str_contains((string)$dress[0]['src'], 'here-stop-dress-banner-grassland_') && $dress[0]['x'] === 100 + intdiv(120 - $dress[0]['w'], 2) && $dress[0]['y'] === 60 - $dress[0]['h'] + 3, json_encode($dress));
ok('...hub_dress_svg draws it as a picture', str_contains(hub_dress_svg($dress), 'data-dress="sart-hearth"') && str_contains(hub_dress_svg($dress), 'here-stop-dress-banner-grassland_'));
$dress = stop_art_dress($fakeL, $lay, 'nowhere');
ok('...a landscape with no drawn banner: the shape in markup at the top middle of the do box', count($dress) === 1 && $dress[0]['k'] === 'sart-hearth-shape' && str_contains($dress[0]['svg'], 'translate(160 62)') && str_contains($dress[0]['svg'], 'sart-hearth-flag') && !str_contains($dress[0]['svg'], 'sart-hearthcart'), json_encode($dress));
ok('...hub_dress_svg draws the shape', str_contains(hub_dress_svg($dress), 'sart-hearth-flag'));
ok('...no Hearth layer, no Hearth dress', stop_art_dress($fakeL, ['lamp'], 'grassland') === [] || !preg_grep('/hearth/', array_column(stop_art_dress($fakeL, ['lamp'], 'grassland'), 'k')));
$adopt((int)$clo['id'], $uid, 1); $fresh();
ok('a higher tier stop becomes the Hearth (best stop)', stop_art_hearth_lid($uid, $na) === (int)$clo['id'] && in_array('hearth', stop_art_layers($uid, $clo), true) && !in_array('hearth', stop_art_layers($uid, $pop), true));
q('DELETE FROM stop_adoptions WHERE location_id = ?', [(int)$clo['id']]); $adopt((int)$clo['id'], $admin, 2); $fresh();
ok('a stop raised to tier 2 by someone else: a Hearth for every gnome (shared), chip "a Hearth"', in_array('hearth', stop_art_layers($uid, $clo), true) && str_contains(stop_art_card_html($uid, $clo, stop_art_layers($uid, $clo)), 'a Hearth'));
db_insert('region_seals', ['user_id' => $uid, 'region_id' => $na, 'earned_at' => now()]); $fresh();
$lay = stop_art_layers($uid, $pop);
ok("the area's Seal held: Wren's handcart joins the Hearth", in_array('hearthcart', $lay, true) && str_contains(stop_art_card_html($uid, $pop, $lay), "Wren's handcart"));
$dress = stop_art_dress($fakeL, $lay, 'coast');
$deskOk = count($dress) === 2 || (count($dress) === 3 && $dress[2]['k'] === 'sart-hearthdesk' && str_contains((string)$dress[2]['src'], 'here-stop-dress-desk-coast_') && $dress[2]['x'] === max(0, $dress[1]['x'] - $dress[2]['w'] - 2) && $dress[2]['y'] === 140 - $dress[2]['h']);   // 2.9.90: Wren's desk beside the cart once drawn (art-wiring-contract 6)
ok('...the drawn handcart at the foot of the building, door side (and Wren\'s desk beside it when drawn)', $deskOk && $dress[1]['k'] === 'sart-hearthcart' && str_contains((string)$dress[1]['src'], 'here-stop-dress-handcart-coast_') && $dress[1]['x'] === 220 - $dress[1]['w'] - 4 && $dress[1]['y'] === 140 - $dress[1]['h'], json_encode($dress));
$dress = stop_art_dress($fakeL, $lay, 'nowhere');
ok('...no drawn cart: the shape, inside the picture', count($dress) === 1 && str_contains($dress[0]['svg'], 'sart-hearthcart') && str_contains($dress[0]['svg'], 'translate(206 140)'), json_encode($dress));
setg('stop_art_states_open', '0'); $fresh();
ok('stop states off: no layers, no flag, no card', stop_art_layers($uid, $pop) === [] && stop_art_hearth_header_html($uid, $pop) === '' && stop_art_card_html($uid, $pop) === '');
setg('stop_art_states_open', '1'); setg('stop_marks_open', '0'); $fresh();
ok('lasting marks off: nothing', stop_art_layers($uid, $pop) === [] && stop_art_hearth_header_html($uid, $pop) === '');
setg('stop_marks_open', '1'); $fresh();

echo "== (1) Wren's last page: the whole map\n";
$clean(); $stamp((int)$pop['id']); $meter((int)$pop['id'], 50); $stamp((int)$clo['id']); $latch((int)$clo['id']); $relatch();
setg('map_v2_open', '0');
$rows = stop_art_whole_rows($uid, $na);
$want = (int)q_val("SELECT COUNT(*) FROM locations WHERE region_id = ? AND kind IN ('village', 'haven')", [$na]);
ok('every village and haven of the area is a row', count($rows) === $want && $want > 0, count($rows) . " / $want");
$byId = []; foreach ($rows as $r) $byId[(int)$r['loc']['id']] = $r['state'];
ok('...each in its own state: Cloverholt fixed, Poppyburrow under repair, home under repair', ($byId[(int)$clo['id']] ?? '') === 'fixed' && ($byId[(int)$pop['id']] ?? '') === 'work' && ($byId[$home] ?? '') === 'work', json_encode($byId));
$allMatch = true; foreach ($rows as $r) if ($r['state'] !== stop_art_state($uid, $r['loc'])) $allMatch = false;
ok('...the same states as stop_art_state', $allMatch);
$h = stop_art_whole_map_html($U(), $na);
$listed = preg_match_all('/<li class="sart-wl sart-wl-([a-z]+)" data-lid="(\d+)" data-state="([a-z]+)"/', $h, $m, PREG_SET_ORDER);
$okList = $listed === $want; foreach ($m as $mm) if (($byId[(int)$mm[2]] ?? '') !== $mm[3] || $mm[1] !== $mm[3]) $okList = false;
ok('the page lists every stop with the right state', $okList, "$listed listed");
$unk = []; foreach ($rows as $r) if (!$r['known']) $unk[] = (string)$r['loc']['name'];
ok('...unfound stops are not named (only "A village" / "A haven"), listed after the found ones', $unk !== [] && !array_filter($unk, fn($nm) => str_contains($h, '>' . e($nm) . '<')) && preg_match_all('~<span class="sart-wl-n">A (village|haven)</span>~', $h) === count($unk) && !$rows[0]['known'] === false, json_encode($unk));
ok('...not all mended: closed fold, the honest line', str_contains($h, 'class="sart-whole"') && !str_contains($h, ' open>') && str_contains($h, 'as it stands for you'));
$badges = preg_match_all('/class="sart-b sart-b-(fixed|work|ruin|unknown)"/', $h, $bm);
ok('the old map: every stop carries a state badge, found or not', str_contains($h, 'class="regionmap') && $badges >= $want, "$badges badges, $want stops");
ok('...the badges are the state pictures', str_contains($h, 'assets/img/map/state-fixed.png') && str_contains($h, 'assets/img/map/state-work.png'));
ok('...the key counts them', (bool)preg_match('/Fixed 1</', $h) && str_contains($h, 'sart-whole-key'));
$plain = region_map_svg($U(), $na);
ok('the normal region map is unchanged: unfound places still hidden', substr_count($plain, 'sart-b ') < $badges);
foreach ($naVillages as $v) { if (!q_val('SELECT 1 FROM stop_marks WHERE user_id = ? AND location_id = ? AND bar = ?', [$uid, $v, 'repairs'])) $latch($v); }
$relatch();
foreach (q("SELECT l.id, m.id AS mid FROM landmarks m JOIN locations l ON l.id = m.location_id WHERE l.region_id = ? AND m.kind = 'haven' AND m.ruined = 1", [$na])->fetchAll() as $hv) db_insert('landmark_rebuilds', ['user_id' => $uid, 'landmark_id' => (int)$hv['mid'], 'done_at' => now()]);
$fresh();
ok('every village mended: stop_art_whole_done', stop_art_whole_done($uid, $na));
$h = stop_art_whole_map_html($U(), $na);
ok('...the fold opens by itself and says so', str_contains($h, 'sart-whole is-done') && str_contains($h, ' open>') && str_contains($h, 'all mended') && str_contains($h, 'her last page for it is done'));
setg('stop_art_states_open', '0');
ok('stop states off: no whole map', stop_art_whole_map_html($U(), $na) === '');
setg('stop_art_states_open', '1'); $fresh();

echo "== (3) Wren's letters by event\n";
$clean(); $relatch();
$sent = stop_art_wren_check($uid, $pop);
ok('first time in the area: the arrival letter (the cover note)', $sent === ['arrive'] && count($notes()) === 1 && str_contains($notes()[0], 'None of these is anybody’s fault') && str_contains($notes()[0], (string)q_val('SELECT gnomish_name FROM regions WHERE id = ?', [$na])), json_encode([$sent, $notes()]));
ok('...once: a second look sends nothing', stop_art_wren_check($uid, $pop) === [] && stop_art_wren_check($uid, $clo) === [] && count($notes()) === 1);
$latch((int)$clo['id']); $fresh();
ok('the area reaches Mending (one village mended + home under repair = 15%): the Mending letter', town_state($uid, $na) === 'work' && ($s = stop_art_wren_check($uid, $pop)) === ['mending'] && str_contains($lastNote(), (string)$town['name']) && str_contains($lastNote(), 'is mending'), json_encode([$s ?? null, $notes()]));
$fresh();
ok('...once', stop_art_wren_check($uid, $pop) === [] && count($notes()) === 2);
foreach (array_slice($naVillages, 0, 5) as $v) if (!isset(mark_latched($uid, $v)['repairs'])) $latch($v);
$fresh();
ok('the area reaches Thriving: the Thriving letter', town_state($uid, $na) === 'fixed' && stop_art_wren_check($uid, $pop) === ['thriving'] && str_contains($lastNote(), 'didn’t need my lantern'), json_encode($notes()));
$fresh();
ok('...once; three letters in all', stop_art_wren_check($uid, $pop) === [] && count($notes()) === 3);
$clean(); $relatch();
stop_art_wren_check($uid, $pop);
foreach (array_slice($naVillages, 0, 6) as $v) $latch($v);
$fresh();
ok('a jump straight to Thriving: one letter, not two', stop_art_wren_check($uid, $pop) === ['thriving'] && count($notes()) === 2);
$fresh();
ok('...and Mending never comes later', stop_art_wren_check($uid, $pop) === [] && count($notes()) === 2);
$clean(); $latch((int)$clo['id']); $relatch();
ok('already Mending at the first look (a gnome from before): the arrival letter only, no back letters', stop_art_wren_check($uid, $pop) === ['arrive'] && count($notes()) === 1);
$clean(); setg('town_states_open', '0'); $relatch();
stop_art_wren_check($uid, $pop); $latch((int)$clo['id']); $fresh();
ok('town states off: the same Mending rule from the villages', stop_art_wren_check($uid, $pop) === ['mending']);
setg('town_states_open', '1');
$clean(); setg('stop_art_states_open', '0'); $relatch();
ok('stop states off: no letter', stop_art_wren_check($uid, $pop) === [] && $notes() === []);
setg('stop_art_states_open', '1'); setg('stop_marks_open', '0'); $fresh();
ok('lasting marks off: no letter', stop_art_wren_check($uid, $pop) === [] && $notes() === []);
setg('stop_marks_open', '1'); $fresh();
ok('the hub: no letter', stop_art_wren_check($uid, ['id' => 1, 'kind' => 'hub', 'region_id' => 0]) === []);
// the event itself: a Repairs act that latches a village and lifts the area to Mending (mark_after)
// stop jobs (claude/plan-stop-jobs.md): with stop_jobs_on 1 no act feeds Repairs at a village, so the three mark_after checks run with the switch off (the old
// path, still there); the same event through the repair job's last work session is checked right after them.
setg('stop_jobs_on', '0');
$clean(); $relatch(); stop_art_wren_check($uid, $pop);
$stamp((int)$clo['id']); $meter((int)$clo['id'], 99); $fresh();
$act = null;
foreach (stop_acts() as $a) if (mark_act_bars($a, stop_type_of($clo))[0] === 'repairs' && mark_base_points($a) >= 4) { $act = $a; break; }
$lines = mark_after($U(), $clo, $act, '', false);
$n = $notes();   // 2.9.90: with area_rebuild_on a Rebuild milestone letter (First cart) may follow Wren's, never come before it (plan-rebuild-final 6.2)
ok('mark_after: the latch that lifts the area sends the Mending letter at once', (count($n) === 2 || (count($n) === 3 && setting('area_rebuild_on') === '1' && str_contains($n[2], 'first cart'))) && str_contains($n[1], 'is mending'), json_encode([$lines, $n]));
if (is_file(APP_ROOT . '/includes/area_rebuild.php') && setting('area_rebuild_on') === '1') {
    // 2.9.90 rebuild the area: the Rebuild milestone letters (area_rebuild.php) come after Wren's state letters of the same act, in milestone order
    $clean(); q("DELETE FROM stop_prog WHERE user_id = ? AND k LIKE 'rb:%'", [$uid]); $relatch();
    stop_art_wren_check($uid, $pop); area_rb_reset(); area_rb_tenths($uid, $na);   // the arrival letter; the first look at Rebuild % (silent)
    $stamp((int)$clo['id']); $meter((int)$clo['id'], 99); $fresh(); area_rb_reset();
    $lines = mark_after($U(), $clo, $act, '', false);
    $n = $notes();
    $b15 = area_rb_tenths($uid, $na) >= 150;
    ok('2.9.90: letters in order: arrival, Mending, then First cart (when the act took Rebuild to 15%)', count($n) === ($b15 ? 3 : 2) && str_contains($n[1], 'is mending') && (!$b15 || str_contains($n[2], 'first cart')), json_encode([$n, area_rb_tenths($uid, $na)]));
    $last = null;
    foreach ($naVillages as $v) { if ($v === (int)$clo['id'] || isset(mark_latched($uid, $v)['repairs'])) continue; if ($last === null) { $last = $v; continue; } $latch($v); area_rb_reset(); if (area_rb_raw($uid, $na) >= 750) break; }
    $lv = q_one('SELECT * FROM locations WHERE id = ?', [$last]);
    $stamp($last); $meter($last, 99); $fresh(); area_rb_reset();
    $k0 = count($notes());
    $act2 = null;
    foreach (stop_acts() as $a) if (mark_act_bars($a, stop_type_of($lv))[0] === 'repairs' && mark_base_points($a) >= 4) { $act2 = $a; break; }
    $lines = mark_after($U(), $lv, $act2, '', false);
    $new = array_slice($notes(), $k0);
    $want = array_merge(['need my lantern'], $b15 ? [] : ['first cart'], ['Scaffolds', 'half mended', 'Market day']);
    $pos = array_map(function ($w) use ($new) { foreach ($new as $i => $t) if (str_contains($t, $w)) return $i; return -1; }, $want);
    ok('2.9.90: an act that passes 34 and 75: Thriving first, then the 34, 50 and 75 letters in order', !in_array(-1, $pos, true) && $pos === range(0, count($want) - 1) && count($new) === count($want), json_encode([$new, area_rb_tenths($uid, $na)]));
}
setg('stop_jobs_on', '1');
// stop jobs: the work session that finishes stage 3 of Cloverholt's repair job latches Repairs and sends the same Mending letter at once
ok('stop jobs: Cloverholt is a job place', function_exists('stop_job_work') && stop_job_place($clo));
if (function_exists('stop_job_work') && stop_job_place($clo)) {
    $clean(); q("DELETE FROM stop_prog WHERE user_id = ? AND k LIKE 'job:%'", [$uid]); $relatch(); stop_art_wren_check($uid, $pop);
    $stamp((int)$clo['id']);
    $need = stop_job_plan($uid, $clo)['units_need'];
    foreach (['job:stage' => 2, 'job:brought' => 1, 'job:units' => $need - 1, 'job:v' => 1] as $k => $n) stop_prog_set($uid, (int)$clo['id'], $k, $n);   // one session (a win or a miss) finishes the job
    q('UPDATE users SET location_id = ?, energy = 30, game_minute = 600, carry_minutes = 0 WHERE id = ?', [(int)$clo['id'], $uid]);
    $GLOBALS['CURRENT_USER'] = $U(); $fresh();
    [$okw, $msgw] = stop_job_work($U(), $clo, 0);
    $n = $notes();
    ok('stop jobs: the last work session latches Repairs at Cloverholt', $okw && isset(mark_latched($uid, (int)$clo['id'], true)['repairs']), $msgw);
    ok('stop jobs: that latch lifts the area and sends the Mending letter at once', (count($n) === 2 || (count($n) === 3 && setting('area_rebuild_on') === '1' && str_contains($n[2], 'first cart'))) && str_contains((string)($n[1] ?? ''), 'is mending'), json_encode([$msgw, $n]));
    q("DELETE FROM stop_prog WHERE user_id = ? AND k LIKE 'job:%'", [$uid]);
}

if ($PORT > 0) {
    echo "== the pages\n";
    $clean(); $relatch();
    $lp = $get('login.php');
    preg_match('/name="csrf" value="([^"]*)"/', $lp, $m);
    $post('login.php', ['csrf' => $m[1] ?? '', 'username' => 'sprout', 'password' => 'TestPass123!']);
    $goTo($pop); $stamp((int)$pop['id']);
    $h = $get('here.php');
    ok('Here, no Hearth: no banner', str_contains($h, 'sartcard') && !str_contains($h, 'data-dress="sart-hearth"'), substr(strip_tags($h), 0, 200));
    $n1 = count($notes());
    $h2 = $get('here.php');
    ok('Here: the arrival letter was sent once, and shows as a 📬 line on the next page', $n1 === 1 && count($notes()) === 1 && str_contains($h2, 'A letter from Wren'), (string)$n1);
    $adopt((int)$pop['id'], $uid, 0);
    $h = $get('here.php'); $t = $get('town.php');
    ok('Here with the Hearth: the ridge banner on the picture and the chip on the card', str_contains($h, 'data-dress="sart-hearth"') && str_contains($h, 'here-stop-dress-banner-') && str_contains($h, 'your Hearth'));
    ok('stop page with the Hearth: the flag on the header picture', (bool)preg_match('~<figure class="ph-art">.*?class="pix sart-hflag sart-hflag-img".*?</figure>~s', $t));
    $ch = null; foreach (journey_chapters() as $c) if ((int)$c['region_id'] === $na) { $ch = $c; break; }
    journey_row($uid, $ch);
    $b = $get('book.php?ch=Journey&j=' . (int)$ch['id']);
    ok("Wren's area page: the whole map fold with the old map and the list", str_contains($b, 'class="sart-whole"') && str_contains($b, 'sart-whole-list') && str_contains($b, 'class="regionmap'), substr(strip_tags($b), 0, 200));
    ok('no PHP warnings on the pages', !preg_match('/(Warning|Notice|Deprecated|Fatal error)<\/b>:/', $h . $h2 . $t . $b));

    echo "== Map v2: the whole map on the lit floor map\n";
    setg('world_v2_open', '1'); world_v2_boot(); setg('map_v2_open', '1'); map_v2_flush(); $fresh();
    $h = stop_art_whole_map_html($U(), $na);
    $want = (int)q_val("SELECT COUNT(*) FROM locations WHERE region_id = ? AND kind IN ('village', 'haven')", [$na]);
    $badges = preg_match_all('/class="sart-b sart-b-(fixed|work|ruin|unknown)"/', $h);
    ok('Map v2 sheet: every stop carries a state badge', str_contains($h, 'mv2-svg') && $badges >= $want, "$badges / $want");
    ok('...and the list has every stop', preg_match_all('/class="sart-wl sart-wl-/', $h) === $want);
    $b = $get('book.php?ch=Journey&j=' . (int)$ch['id']);
    ok("...on Wren's area page", str_contains($b, 'mv2-svg') && str_contains($b, 'sart-whole'));
}
$clean();
setg('stop_marks_open', '0');
done();
