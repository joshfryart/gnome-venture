<?php
// 2.9.89 Map labels: arranges tests/map_labels.js. php tests/map_labels.php GAME CODE
// Player sprout: every place of region CODE found (its encyclopedia entries), standing at the stop of that region with the most places off the road,
// no walk, no destination, the Map v2 features on (map_v2, world_v2, seals). Prints "region_id stop_id" for the browser part.
$GAME = rtrim($argv[1] ?? '', '/');
$code = strtoupper((string)($argv[2] ?? 'NA'));
$_SERVER['SCRIPT_NAME'] = '/index.php';
require $GAME . '/includes/bootstrap.php';
require_once APP_ROOT . '/includes/maps.php';
require_once APP_ROOT . '/includes/map_v2.php';
require_once APP_ROOT . '/includes/region_layout.php';
foreach (['map_v2_open' => '1', 'world_v2_open' => '1', 'seals_open' => '1'] as $k => $v) set_setting($k, $v);
setting('__reload__');
if (setting('world_v2_done') !== '1') { require_once APP_ROOT . '/includes/world_v2.php'; world_v2_boot(); setting('__reload__'); }   // installed with the Hollow features off: World v2's one-time changes first
map_v2_flush();
$uid = (int)q_val("SELECT id FROM users WHERE username = 'sprout'");
$rid = (int)q_val('SELECT id FROM regions WHERE code = ?', [$code]);
if (!$uid || !$rid) { echo "no player or region\n"; exit(1); }
$now = date('Y-m-d H:i:s');
foreach (q("SELECT id, kind, slug FROM locations WHERE region_id = ? AND kind NOT IN ('market', 'hub')", [$rid])->fetchAll() as $l) {
    $key = ($l['kind'] === 'village' ? 'village:' : 'landmark:') . $l['slug'];
    foreach (q('SELECT id FROM encyclopedia_entries WHERE unlock_key = ?', [$key])->fetchAll(PDO::FETCH_COLUMN) as $eid)
        if (!q_val('SELECT 1 FROM user_encyclopedia WHERE user_id = ? AND entry_id = ?', [$uid, (int)$eid])) q('INSERT INTO user_encyclopedia (user_id, entry_id, unlocked_at) VALUES (?, ?, ?)', [$uid, (int)$eid, $now]);
}
$L = region_layout($code);
$count = [];
foreach ($L['slots'] as $id => $s) if ($s['type'] === 'off' && !empty($s['near']) && (int)q_val('SELECT region_id FROM locations WHERE id = ?', [(int)$s['near']]) === $rid) $count[(int)$s['near']] = ($count[(int)$s['near']] ?? 0) + 1;
arsort($count);
$stop = (int)array_key_first($count);
q("DELETE FROM expeditions WHERE user_id = ? AND status = 'active'", [$uid]);
q('UPDATE users SET location_id = ?, dest_id = NULL, guest = 0 WHERE id = ?', [$stop, $uid]);
if (!q_val('SELECT 1 FROM region_visits WHERE user_id = ? AND region_id = ?', [$uid, $rid])) q('INSERT INTO region_visits (user_id, region_id, first_at) VALUES (?, ?, ?)', [$uid, $rid, $now]);
echo $rid . ' ' . $stop . "\n";
