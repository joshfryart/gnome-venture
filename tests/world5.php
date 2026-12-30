<?php
// The world cut to five regions (includes/world5.php): what is left, its levels, the ruin flags, the lamp doors, and that a version change cannot bring the closed regions back.
//   gvtest <checkout> world5.php
declare(strict_types=1);
require __DIR__ . '/rw_app.php';
$uid = rw_app();
foreach (['trail_art', 'adventure', 'roads', 'seals', 'world_v2', 'quest_data', 'repair_needs', 'landmarks', 'region_layout', 'closed_roads'] as $f) require_once APP_ROOT . "/includes/$f.php";
$n = fn(string $sql, array $a = []): int => (int)q_val($sql, $a);
$col = fn(string $sql, array $a = []): array => q($sql, $a)->fetchAll(PDO::FETCH_COLUMN);
$rid = array_column(q('SELECT code, id FROM regions')->fetchAll(), 'id', 'code');
$loc = fn(string $slug): array => q_one('SELECT * FROM locations WHERE slug = ?', [$slug]) ?: [];

/** The state of the cut: run on the fresh save and again after a forced upgrade. */
function check_world(string $when, callable $n, callable $col): void
{
    echo "== $when\n";
    $codes = $col('SELECT code FROM regions ORDER BY sort_order');
    ok('exactly the five regions, in play order', $codes === R5, implode(',', $codes));
    ok('5 towns, 53 villages, 22 zones', $n("SELECT COUNT(*) FROM locations WHERE kind = 'market'") === 5 && $n("SELECT COUNT(*) FROM locations WHERE kind = 'village'") === 53 && $n('SELECT COUNT(*) FROM zones') === 22,
        $n("SELECT COUNT(*) FROM locations WHERE kind = 'village'") . ' villages, ' . $n('SELECT COUNT(*) FROM zones') . ' zones');
    ok('the hub stays', $n("SELECT COUNT(*) FROM locations WHERE region_id IS NULL") === 3);

    $bad = [];
    foreach (q('SELECT r.id, a.name AS a, b.name AS b FROM routes r LEFT JOIN locations a ON a.id = r.a_id LEFT JOIN locations b ON b.id = r.b_id')->fetchAll() as $r) {
        $m = trail_authored_all()[(string)$r['id']] ?? null;
        if (!$m || array_diff([$m['from'], $m['to']], [$r['a'], $r['b']])) $bad[] = $r['id'];
    }
    ok('99 routes, every one with its own drawn map', $n('SELECT COUNT(*) FROM routes') === 99 && !$bad, $n('SELECT COUNT(*) FROM routes') . ' routes; no map: ' . implode(',', $bad));
    $lost = $col('SELECT name FROM locations l WHERE region_id IS NOT NULL AND NOT EXISTS (SELECT 1 FROM routes r WHERE r.a_id = l.id OR r.b_id = l.id)');
    ok('no place without a path', !$lost, implode(',', $lost));

    // on foot from Poppyburrow, doors open: everywhere
    $next = [];
    foreach (q('SELECT a_id, b_id FROM routes')->fetchAll() as $r) { $next[$r['a_id']][] = $r['b_id']; $next[$r['b_id']][] = $r['a_id']; }
    $seen = []; $todo = [$n("SELECT id FROM locations WHERE slug = 'v-na-1-1'")];
    while ($todo) { $i = array_pop($todo); if (isset($seen[$i])) continue; $seen[$i] = true; $todo = array_merge($todo, $next[$i] ?? []); }
    ok('every place can be walked to', count($seen) === $n('SELECT COUNT(*) FROM locations WHERE region_id IS NOT NULL'));

    $stops = [];
    foreach (q('SELECT * FROM roads')->fetchAll() as $rd) {
        $ids = json_decode($rd['nodes'], true);
        $ok = count($ids) >= 2 && (int)$rd['a_town'] === $ids[0] && (int)$rd['b_town'] === end($ids);
        for ($i = 1; $i < count($ids); $i++) $ok = $ok && $n("SELECT COUNT(*) FROM routes WHERE kind = 'road' AND road_id = ? AND ((a_id = ? AND b_id = ?) OR (a_id = ? AND b_id = ?))", [$rd['id'], $ids[$i - 1], $ids[$i], $ids[$i], $ids[$i - 1]]) === 1;
        if (!$ok) $stops[] = $rd['name'];
    }
    ok('11 roads, each with a leg between all its stops', $n('SELECT COUNT(*) FROM roads') === 11 && !$stops, implode(',', $stops));
    ok('no road leg without a road', !$n('SELECT COUNT(*) FROM routes WHERE road_id IS NOT NULL AND road_id NOT IN (SELECT id FROM roads)'));

    // no row points at something that is gone
    $dangling = [];
    foreach ([['routes', 'a_id', 'locations'], ['routes', 'b_id', 'locations'], ['landmarks', 'location_id', 'locations'], ['landmarks', 'region_id', 'regions'], ['landmarks', 'zone_id', 'zones'],
        ['locations', 'region_id', 'regions'], ['locations', 'zone_id', 'zones'], ['zones', 'region_id', 'regions'], ['shops', 'location_id', 'locations'], ['shop_stock', 'shop_id', 'shops'],
        ['npc_schedules', 'location_id', 'locations'], ['npc_schedules', 'shop_id', 'shops'], ['npc_schedules', 'spot_id', 'town_spots'], ['npc_schedules', 'npc_id', 'npcs'], ['stop_folk', 'location_id', 'locations'],
        ['town_actions', 'spot_id', 'town_spots'], ['quest_tasks', 'chapter_id', 'quest_chapters'], ['quest_chapters', 'region_id', 'regions'], ['plant_regions', 'region_id', 'regions']] as [$t, $c, $of]) {
        if ($k = $n("SELECT COUNT(*) FROM $t WHERE $c IS NOT NULL AND $c <> 0 AND $c NOT IN (SELECT id FROM $of)")) $dangling[] = "$t.$c $k";
    }
    if ($k = $n('SELECT COUNT(*) FROM npcs WHERE active = 1 AND home_location_id NOT IN (SELECT id FROM locations)')) $dangling[] = "npcs.home $k";
    if ($k = $n('SELECT COUNT(*) FROM npcs WHERE active = 1 AND fav_spot_id NOT IN (SELECT id FROM town_spots)')) $dangling[] = "npcs.fav_spot $k";
    ok('no row points at a place that is gone', !$dangling, implode('; ', $dangling));

    $closed = world5_closed();
    ok('nine regions are closed', count($closed) === 9);
    $named = [];
    foreach ([['regions', 'gnomish_name'], ['roads', 'name'], ['locations', 'region'], ['town_spots', 'region'], ['town_lore', 'region'], ['shops', 'name'], ['shops', 'description'], ['stop_sets', 'label'], ['almanac_milestones', 'name'], ['quest_chapters', 'title']] as [$t, $c]) {
        foreach ($closed as $name) if ($n("SELECT COUNT(*) FROM $t WHERE $c LIKE ?", ["%$name%"])) $named[] = "$t: $name";
    }
    foreach ($closed as $name) if ($n("SELECT COUNT(*) FROM encyclopedia_entries WHERE chapter IN ('Villages', 'Landmarks', 'Regions', 'Towns') AND (category = ? OR title LIKE ? OR body LIKE ?)", [$name, "%$name%", "%[b]In:[/b] $name%"])) $named[] = "almanac: $name";
    ok('no closed name in places, roads, towns, shops, prizes or their pages', !$named, implode('; ', $named));
    ok('no old chapter, no medal of a closed region', !$n('SELECT COUNT(*) FROM quest_chapters WHERE engine = 0')
        && (setting('almanac5_v') ? !$n("SELECT COUNT(*) FROM almanac_milestones WHERE unlock_key LIKE 'region:%:%'") : $n("SELECT COUNT(*) FROM almanac_milestones WHERE unlock_key LIKE 'region:%:%'") === 15));   // the Mending Book, once opened, has goals in their place
    ok('no pet shop, and nobody in one', !$n("SELECT COUNT(*) FROM shops WHERE shop_type = 'pets'") && !$n("SELECT COUNT(*) FROM npcs WHERE active = 1 AND slug IN ('coral-pennyfeather', 'abuela-quilla')"));
    ok('the travellers and the leads are about', $n("SELECT COUNT(*) FROM npcs WHERE active = 1 AND slug IN " . world5_in(array_merge(array_values(R5_LEAD), ['tobias-trundle', 'lyra-fiddlewing', 'old-twigg']))) === 8);

    // levels
    $floors = array_map('intval', array_column(q('SELECT code, min_level FROM regions')->fetchAll(), 'min_level', 'code'));
    ok('region floors 1, 21, 41, 61, 81', $floors == R5_FLOOR, json_encode($floors));
    $lairs = [];
    foreach (R5_BOSS as $code => $slug) {
        $l = q_one("SELECT m.location_id, r.level, r.min_level, r.max_level FROM landmarks m JOIN regions g ON g.id = m.region_id JOIN routes r ON r.b_id = m.location_id WHERE m.kind = 'lair' AND g.code = ?", [$code]);
        $lairs[$code] = [$n('SELECT level FROM creatures WHERE slug = ?', [$slug]), location_min_level((int)$l['location_id']), (int)$l['min_level'], (int)$l['max_level']];
    }
    ok('lairs, guardians and their paths at 20, 40, 60, 80, 100', $lairs === ['NA' => [20, 20, 18, 22], 'NWE' => [40, 40, 38, 42], 'CA' => [60, 60, 58, 62], 'CB' => [80, 80, 78, 82], 'SA' => [100, 100, 98, 102]], json_encode($lairs));
    $off = [];
    foreach (q('SELECT l.id, l.slug, g.code, z.zone_num FROM locations l JOIN regions g ON g.id = l.region_id JOIN zones z ON z.id = l.zone_id WHERE l.kind = ?', ['village'])->fetchAll() as $v) {
        if (location_min_level((int)$v['id']) !== rw_zone_band($v['code'], (int)$v['zone_num'])[0]) $off[] = $v['slug'];
    }
    ok('every village starts at the bottom of its zone', !$off, implode(',', $off));
    ok('no path outside 1-102 or upside down', !$n('SELECT COUNT(*) FROM routes WHERE min_level < 1 OR max_level > ? OR max_level < min_level', [world_route_cap()]));

    $flags = fn(array $names) => array_map('intval', $col('SELECT ruined FROM landmarks WHERE name IN ' . world5_in(array_values($names))));
    ok('the 5 Great Repairs lie in ruins, the 5 mend havens do not', $flags(R5_GREAT) === [1, 1, 1, 1, 1] && $flags(array_column(R5_MEND, 1)) === [0, 0, 0, 0, 0]);
    ok('the flags of the job are set', setting('world5_done') . setting('world5_ruins') . setting('ruins_assigned') . setting('repair_min_level') . '-' . setting('world5_swept') === '1111-' . APP_VERSION);
}
check_world('a fresh save', $n, $col);

echo "== the rules that go with it\n";
$tiers = fn(callable $f) => array_map($f, R5) === [1, 2, 3, 4, 5];
ok('tiers in play order: regions, repair crates', $tiers('region_tier_of') && $tiers('repair_region_tier'));
ok('stop lines by band', stop_band_lines('SA') !== ['A' => [], 'C' => [], 'P' => []] && stop_band_lines('SA') !== stop_band_lines('CA'));
ok('the home village is a gentle start', gentle_start_village((int)$loc('v-na-1-1')['id']) && gentle_start_village((int)$loc('v-na-1-2')['id']));
$c = q_one("SELECT r.* FROM routes r JOIN landmarks m ON m.location_id = r.b_id WHERE m.kind = 'delve' AND m.region_id = ?", [$rid['NWE']]);
ok('a delve is at floor + 12', (int)landmark_at((int)$c['b_id'])['level'] === 33);

echo "== doors: lamps, not Seals\n";
$open = fn(callable $f) => array_values(array_filter(R5, $f));
$lampStub = !mend_region_open($uid, 'NWE');   // a fresh gnome has lit nothing
ok('no lamp is lit', $lampStub);
foreach (['0', '1'] as $s) {
    set_setting('seals_open', $s); setting('__reload__');
    ok("seals_open $s: only the Maplewold is open", $open(fn($k) => region_gate_open($uid, (int)$rid[$k])) === ['NA'] && $open(fn($k) => seal_region_gate_open($uid, (int)$rid[$k])) === ['NA']
        && $open(fn($k) => road_gate_open($uid, (int)$rid['NA'], (int)$rid[$k])) === ['NA'] && $open(fn($k) => can_fast_travel(rw_app_user(), (int)$rid[$k])) === ['NA']);
}
set_setting('seals_open', '0'); setting('__reload__');
ok('the way back is never shut', road_gate_open($uid, (int)$rid['SA'], (int)$rid['NA']) && road_gate_open($uid, (int)$rid['NWE'], (int)$rid['NWE']));
ok('the hub is always open', region_gate_open($uid, 0));
foreach (R5 as $k) if ($k !== 'NA') record_region_visit($uid, (int)$rid[$k]);
ok('having been there opens nothing', accessible_regions($uid) === [(int)$rid['NA']], implode(',', accessible_regions($uid)));
q('DELETE FROM region_visits WHERE user_id = ? AND region_id <> ?', [$uid, $rid['NA']]);
ok('nothing is suggested behind a dark road', next_region_suggestion(rw_app_user()) === null);
$doors = [];
foreach (['v-na-6-1' => 'v-ca-4-1', 'lm-na-4-lair-den-of-the-great-white-owl' => 'v-nwe-4-1', 'lm-na-3-haven-ferry-landing' => 'market-cb'] as $from => $to) {
    $doors[] = world_v2_door_short($uid, $loc($from), $loc($to))[1];
    ok("$from: the way back in is open", world_v2_door_refusal($uid, $loc($to), $loc($from)) === '');
}
ok('the three side doors name their lamp', $doors === ['Needs the Mistmoor lamp', 'Needs the Maplewold lamp', 'Needs the Maizehollow lamp'], json_encode($doors));
$words = seal_warden_message($uid, (int)$rid['NA'], (int)$rid['NWE']);
echo "     $words\n";
ok('a closed door says which lamp, where and how far', str_contains($words, 'Maplewold lamp') && str_contains($words, 'Lighthouse of the Lost Lantern') && str_contains($words, '0% mended') && !preg_match('/Seal|Warden|level/', $words));

echo "== pictures\n";
$type = fn(string $slug): string => (string)q_val('SELECT stop_type FROM locations WHERE slug = ?', [$slug]);
ok('the villages of WORLD5_TYPES are drawn as what they open', !array_filter(WORLD5_TYPES, fn($t, $slug) => $type($slug) !== $t, ARRAY_FILTER_USE_BOTH));
ok('every mill is a mill, no shelf is drawn as an inn', !array_filter(R5_SERVICE, fn($s) => $type($s['mill']) !== 'mill' || $type($s['shelf']) === 'inn'));

require_once APP_ROOT . '/includes/stop_pass.php';
$sets = q("SELECT * FROM stop_sets WHERE scope = 'region'")->fetchAll();
ok('"every rest stop" of a region means every village', count($sets) === 5 && !array_filter($sets, fn($s) => stop_set_progress($uid, $s)[1] !== $n("SELECT COUNT(*) FROM locations l JOIN regions g ON g.id = l.region_id WHERE l.kind = 'village' AND g.code = '" . $s['target'] . "'") || (int)$s['need'] < 9));

echo "== nothing comes back\n";
$sum = fn() => md5(json_encode(array_map(fn($t) => q("SELECT * FROM $t ORDER BY id")->fetchAll(), ['regions', 'locations', 'zones', 'routes', 'roads', 'landmarks', 'shops', 'npcs', 'quest_chapters', 'encyclopedia_entries', 'creatures'])));
$was = $sum();
world5_prune(); world5_transaction(false);
ok('the cut again changes nothing', $sum() === $was);
q('UPDATE landmarks SET ruined = 1 - ruined'); set_setting('world5_ruins', '0'); setting('__reload__');
rw_hook('boot', null);
ok('wrong ruin flags are put right on the next page', $n('SELECT COUNT(*) FROM landmarks WHERE ruined = 1 AND name IN ' . world5_in(array_values(R5_GREAT))) === 5 && $n('SELECT COUNT(*) FROM landmarks WHERE ruined = 1 AND name IN ' . world5_in(array_column(R5_MEND, 1))) === 0);

// a newer version: the whole upgrade chain of bootstrap.php in a process of its own, then its boot hook
set_setting('db_version', '3.0.00'); set_setting('world5_swept', '3.0.00');
@unlink(APP_ROOT . '/data/upgrade.lock');   // this process may hold it
$php = '$_SERVER["SCRIPT_NAME"] = "/index.php"; $_SERVER["REMOTE_ADDR"] = "127.0.0.1"; session_save_path(sys_get_temp_dir()); require ' . var_export(APP_ROOT . '/includes/bootstrap.php', true) . ';';
exec(escapeshellarg(PHP_BINARY) . ' -d display_errors=1 -r ' . escapeshellarg($php) . ' 2>&1', $out, $rc);
setting('__reload__');
ok('the upgrade ran', $rc === 0 && setting('db_version') === APP_VERSION && setting('boot_failed_steps') === '', $rc . ' ' . setting('db_version') . ' ' . setting('boot_failed_steps') . ' ' . substr(implode("\n", $out), 0, 400));
check_world('after a version change', $n, $col);
ok('the pictures too', $type('v-na-1-1') === 'herb' && $type('v-na-1-2') === 'inn');
rw_app_end();
