<?php
// 2.9.89 Map notes (includes/map_notes.php, world.php, mapv2.js): the World-map flags of lasting marks laid out for reading.
// php tests/map_notes.php GAME [CODE]: the PHP checks, then arranges player sprout for tests/map_notes.js and prints "region_id stop_id".
// Arranged: Map v2, World v2, Seals and lasting marks on; every place of region CODE found, standing at its busiest stop; the five World-map flags
// held; three stops of the region with bars (Repairs 14, Larder 20, Cheer 10 / Repairs 35 / a full Cheer), the rest at 0.
$GAME = rtrim($argv[1] ?? '', '/');
$code = strtoupper((string)($argv[2] ?? 'NA'));
$_SERVER['SCRIPT_NAME'] = '/index.php';
define('GV_TEST_NO_CALENDAR', 1);
require $GAME . '/includes/bootstrap.php';
require_once APP_ROOT . '/includes/maps.php';
require_once APP_ROOT . '/includes/map_v2.php';
require_once APP_ROOT . '/includes/stops.php';
require_once APP_ROOT . '/includes/map_notes.php';
$fails = 0;
function ok(string $what, bool $cond, string $extra = ''): void { global $fails; echo ($cond ? 'ok   ' : 'FAIL ') . $what . ($cond ? '' : "  ($extra)") . "\n"; if (!$cond) $fails++; }
function setg(string $k, string $v): void { set_setting($k, $v); setting('__reload__'); mkf_cache_reset(); map_v2_flush(); }
$uid = (int)q_val("SELECT id FROM users WHERE username = 'sprout'");
$rid = (int)q_val('SELECT id FROM regions WHERE code = ?', [$code]);
if (!$uid || !$rid) { echo "FAIL no player or region\n"; exit(1); }
$u = fn() => q_one('SELECT * FROM users WHERE id = ?', [$uid]);
$GLOBALS['CURRENT_USER'] = $u();
foreach (['map_v2_open' => '1', 'world_v2_open' => '1', 'seals_open' => '1', 'stop_marks_open' => '1'] as $k => $v) set_setting($k, $v);
setting('__reload__');
if (setting('world_v2_done') !== '1') { require_once APP_ROOT . '/includes/world_v2.php'; world_v2_boot(); setting('__reload__'); }
map_v2_flush();
$now = date('Y-m-d H:i:s');

// the player: every place of the region found, standing at the stop with the most places off the road (as tests/map_labels.php)
foreach (q("SELECT id, kind, slug FROM locations WHERE region_id = ? AND kind NOT IN ('market', 'hub')", [$rid])->fetchAll() as $l) {
    $key = ($l['kind'] === 'village' ? 'village:' : 'landmark:') . $l['slug'];
    foreach (q('SELECT id FROM encyclopedia_entries WHERE unlock_key = ?', [$key])->fetchAll(PDO::FETCH_COLUMN) as $eid)
        if (!q_val('SELECT 1 FROM user_encyclopedia WHERE user_id = ? AND entry_id = ?', [$uid, (int)$eid])) q('INSERT INTO user_encyclopedia (user_id, entry_id, unlocked_at) VALUES (?, ?, ?)', [$uid, (int)$eid, $now]);
}
require_once APP_ROOT . '/includes/region_layout.php';
$L = region_layout($code);
$count = [];
foreach ($L['slots'] as $id => $s) if ($s['type'] === 'off' && !empty($s['near']) && (int)q_val('SELECT region_id FROM locations WHERE id = ?', [(int)$s['near']]) === $rid) $count[(int)$s['near']] = ($count[(int)$s['near']] ?? 0) + 1;
arsort($count);
$stop = (int)array_key_first($count);
q("DELETE FROM expeditions WHERE user_id = ? AND status = 'active'", [$uid]);
q('UPDATE users SET location_id = ?, dest_id = NULL, guest = 0, tour_step = 0, tour_ask = 0 WHERE id = ?', [$stop, $uid]);
if (!q_val('SELECT 1 FROM region_visits WHERE user_id = ? AND region_id = ?', [$uid, $rid])) q('INSERT INTO region_visits (user_id, region_id, first_at) VALUES (?, ?, ?)', [$uid, $rid, $now]);
$GLOBALS['CURRENT_USER'] = $u();

// no World-map flag: no notes at all
q('DELETE FROM stop_marks WHERE user_id = ?', [$uid]);
q("DELETE FROM stop_prog WHERE user_id = ? AND k LIKE 'meter:%'", [$uid]);
try { q('DELETE FROM mark_stop_days WHERE user_id = ?', [$uid]); } catch (Throwable $e) { /* made later */ }
mark_held($uid, true); mkf_cache_reset();
$p0 = map_notes_parts($u(), $rid);
ok('no World-map flag held: no notes box, no strip', $p0['box'] === '' && $p0['top'] === '' && map_notes_box($p0, false) === '');

// the five World-map flags
$cat = mark_catalogue();
$fake = 900000;
foreach (['answered_beacon', 'counted_from_the_top', 'star_counters_chart', 'steppe_beacon_chain', 'thar_she_blows'] as $key) {
    $p = $cat[$key] ?? null;
    if (!$p) { ok("catalogue has $key", false); continue; }
    db_insert('stop_marks', ['user_id' => $uid, 'location_id' => $p['loc_id'] ?: ++$fake, 'bar' => $p['bar'], 'perk_key' => $key, 'filled_on' => gclock_my_date(), 'latched_at' => now(), 'kept' => 0]);
}
$stops = mkf_region_stops($code);
ok('the region has stops for the notes', count($stops) >= 3, (string)count($stops));
$sids = array_map(fn($l) => (int)$l['id'], $stops);
// clear any bar a flag latch put on this region's stops, then three stops with bars
q('DELETE FROM stop_marks WHERE user_id = ? AND perk_key = \'\'', [$uid]);
foreach ($stops as $l) foreach (array_keys(STOP_METERS) as $b) if (q_val("SELECT 1 FROM stop_marks WHERE user_id = ? AND location_id = ? AND bar = ? AND perk_key <> ''", [$uid, (int)$l['id'], $b])) q('UPDATE stop_marks SET location_id = ? WHERE user_id = ? AND location_id = ? AND bar = ?', [++$fake, $uid, (int)$l['id'], $b]);
$mid = $sids[(int)floor(count($sids) / 2)];
$set = [$stop => ['repairs' => 14, 'larder' => 20, 'cheer' => 10], ($sids[0] === $stop ? $sids[1] : $sids[0]) => ['repairs' => 35]];
foreach ($set as $lid => $bars) foreach ($bars as $b => $n) stop_prog_set($uid, $lid, 'meter:' . $b, $n, ['d' => gclock_my_date(), 'mk' => 1]);
$fullAt = $mid !== $stop && !isset($set[$mid]) ? $mid : $sids[count($sids) - 1];
db_insert('stop_marks', ['user_id' => $uid, 'location_id' => $fullAt, 'bar' => 'cheer', 'perk_key' => '', 'filled_on' => gclock_my_date(), 'latched_at' => now(), 'kept' => 0]);
mark_held($uid, true); mkf_cache_reset();
foreach ($sids as $lid) mark_latched($uid, $lid, true);

// the same data as the Answered Beacon line
$rows = mkf_beacon_bar_rows($uid, $code);
$byId = []; foreach ($rows as $r) $byId[$r['id']] = $r;
ok('mkf_beacon_bar_rows: every stop of the region, in the line\'s order', array_column($rows, 'id') === $sids);
ok('mkf_beacon_bar_rows: the bars as set (14 / 20 / 10, 35, a full Cheer)', ($byId[$stop]['bars']['repairs']['n'] ?? -1) === 14 && ($byId[$stop]['bars']['larder']['n'] ?? -1) === 20 && ($byId[$stop]['bars']['cheer']['n'] ?? -1) === 10
    && !empty($byId[$fullAt]['bars']['cheer']['full']), json_encode($byId[$stop] ?? null));
$line = implode('', mark_flag_fx($uid, 'world_map', ['u' => $u(), 'rid' => $rid])['line']);
ok('the Answered Beacon line itself reads as before ("Your bars: <b>stop</b> 🔨 14 🧺 20 🎈 10", ✔ for a full bar)', str_contains($line, '🗼 Your bars: <b>') && str_contains($line, '<b>' . e((string)$byId[$stop]['name']) . '</b> 🔨 14 🧺 20 🎈 10') && str_contains($line, '🎈 ✔'), mb_substr($line, 0, 300));

// the parts
$P = map_notes_parts($u(), $rid);
$box = map_notes_box($P, true);
ok('the box keeps its hooks (section.mkf-notes, data-mkf="answered_beacon")', str_contains($box, 'class="box mkf-notes"') && str_contains($box, 'data-mkf="answered_beacon"'));
ok('the per-stop table is in a "Notes" fold, closed by default', (bool)preg_match('/<details class="fold mvn-fold"><summary>📜 Notes/u', $box) && !str_contains($box, 'mvn-fold" open'));
ok('the table has a header row of labels (Stop, Repairs, Larder, Cheer, Last visit)', (bool)preg_match('/<thead><tr><th scope="col">Stop<\/th>.*Repairs.*Larder.*Cheer.*Last visit.*<\/tr><\/thead>/su', $box));
ok('one row per stop, each with its id and numbers', substr_count($box, '<tr class="mvn-row') === count($sids) && str_contains($box, 'data-stop="' . $stop . '"') && str_contains($box, 'data-b="14 20 10" data-f="0 0 0"'));
$zero = $sids; $zero = array_values(array_diff($zero, [$stop, array_keys($set)[1], $fullAt]));
$zrow = $zero[0] ?? 0;
ok('a stop with nothing yet is greyed (class zero), one with bars is not', $zrow && (bool)preg_match('/<tr class="mvn-row zero" data-stop="' . $zrow . '"/', $box) && (bool)preg_match('/<tr class="mvn-row" data-stop="' . $stop . '"/', $box));
ok('the one-line notes stay outside the fold (wind, the weather where you hold a mark)', (bool)preg_match('/data-mkf="thar_she_blows".*<details/su', $box) && !preg_match('/<details.*data-mkf="thar_she_blows"/su', $box));
ok('the per-stop lines are not printed twice (no "Your bars:" or "Last visit:" lines in the box)', !str_contains($box, '🗼 Your bars:') && !str_contains($box, 'Last visit:'));
ok('the strip: "Your bars" with each bar\'s full count', str_contains($P['top'], '<b>Your bars</b>') && str_contains($P['top'], 'Cheer <b>1</b>/' . count($sids) . ' full') && str_contains($P['top'], 'Repairs <b>0</b>/'));
ok('the toggle row: Repairs, Larder, Cheer, Done, Off; Off pressed; hidden until mapv2.js shows it', substr_count($P['top'], 'class="btn small alt mvn-lay"') === 5 && str_contains($P['top'], 'data-layer="off" aria-pressed="true"') && str_contains($P['top'], 'class="mvn-tog" role="group" aria-label="Numbers on the map" hidden'));
ok('with the strip above the map, the box does not repeat it', !str_contains($box, 'mvn-strip'));
$box2 = map_notes_box($P, false);
ok('no Map v2 map: the strip is in the box, without the toggles', str_contains($box2, 'mvn-strip') && !str_contains($box2, 'mvn-tog'));

// the page
$mv2 = region_map_block($u(), $rid, 0, false, 0, 0, $P['top']);
ok('Map v2 block: the strip and toggles sit inside the widget, above the map', $mv2 !== '' && strpos($mv2, 'mvn-top') < strpos($mv2, 'mv2-vp'));
ok('Map v2 block: every stop marker carries data-sid', substr_count($mv2, ' data-sid="') >= 1 && str_contains($mv2, 'data-sid="' . $stop . '"'));
ok('Map v2 block without notes: unchanged apart from data-sid', !str_contains(region_map_block($u(), $rid), 'mvn-'));
setg('map_v2_open', '0');
ok('map_v2_open 0: no Map v2 block (the notes box takes the strip, no toggles)', region_map_block($u(), $rid, 0, false, 0, 0, $P['top']) === '');
setg('map_v2_open', '1');
setg('stop_marks_open', '0');
ok('lasting marks off: no notes', map_notes_parts($u(), $rid)['box'] === '');
setg('stop_marks_open', '1');
if ($fails) { echo "$fails FAILED\n"; exit(1); }
echo $rid . ' ' . $stop . "\n";
