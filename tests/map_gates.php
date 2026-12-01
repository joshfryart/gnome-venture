<?php
// 2.9.7 Map gates (includes/map_gates.php): a closed Seal door is a red gate on the world map (old and Map v2), the region maps (old and Map v2,
// with the Granitegate, Owl and Ferry Landing doors) and the Routes card's little map. Gates follow the game's own refusals: one on exactly
// the closed crossings, gone once the Seal is granted or the Owl beaten, no crossing gate with seals_open 0 (2.9.9: the v2 doors that still
// refuse keep theirs), none for a guest or a grandfathered crossing.
// Run by map_gates.sh on a walk.sh install (installed with the Hollow features off): php tests/map_gates.php GAME
$GAME = rtrim($argv[1] ?? '', '/');
$_SERVER['SCRIPT_NAME'] = '/index.php';
require $GAME . '/includes/bootstrap.php';
require_once APP_ROOT . '/includes/maps.php';
require_once APP_ROOT . '/includes/map_gates.php';
require_once APP_ROOT . '/includes/here_view.php';
$fails = 0;
function ok(string $what, bool $cond, string $extra = ''): void { global $fails; echo ($cond ? 'ok   ' : 'FAIL ') . $what . ($cond ? '' : "  ($extra)") . "\n"; if (!$cond) $fails++; }
function setg(string $k, string $v): void { set_setting($k, $v); setting('__reload__'); map_v2_flush(); map_gates_flush(); }
function ngates(string $html): int { return substr_count($html, 'class="mk mgate"'); }

// Arrange: the probe gnome, level 1 at the Maplewold's market, home the Maplewold, nothing found, no Seals, no visits elsewhere
$R = []; foreach (q('SELECT id, code FROM regions')->fetchAll() as $r) $R[$r['code']] = (int)$r['id'];
$naTown = (int)q_val("SELECT id FROM locations WHERE region_id = ? AND kind = 'market' ORDER BY id LIMIT 1", [$R['NA']]);
$uid = (int)q_val("SELECT id FROM users WHERE username = 'gateprobe'");
if (!$uid) {
    q("INSERT INTO users (username, email, password_hash, gnome_name, onboarded, level, region_id, location_id, created_at) VALUES ('gateprobe', 'gateprobe@b.local', 'x', 'Probe', 1, 1, ?, ?, '2020-01-01 00:00:00')", [$R['NA'], $naTown]);
    $uid = (int)q_val("SELECT id FROM users WHERE username = 'gateprobe'");
}
$u = fn() => q_one('SELECT * FROM users WHERE id = ?', [$uid]);
$reset = function () use ($uid, $R) {
    foreach (['region_seals', 'landmark_clears', 'plots'] as $t) q("DELETE FROM $t WHERE user_id = ?", [$uid]);
    q('DELETE FROM region_visits WHERE user_id = ? AND region_id <> ?', [$uid, $R['NA']]);
    q('UPDATE users SET guest = 0 WHERE id = ?', [$uid]);
    map_gates_flush();
};
$reset();
$loc = fn(string $name) => q_one('SELECT * FROM locations WHERE name = ? ORDER BY id LIMIT 1', [$name]) ?: [];
/** the roads with a closed crossing by the real door (road_gate_open), either way along a leg */
$expectRoads = function () use ($uid): array {
    $out = [];
    foreach (q('SELECT id, nodes FROM roads ORDER BY id')->fetchAll() as $rd) {
        $n = array_map('intval', json_decode((string)$rd['nodes'], true) ?: []);
        for ($i = 1; $i < count($n); $i++) {
            $a = (int)q_val('SELECT region_id FROM locations WHERE id = ?', [$n[$i - 1]]); $b = (int)q_val('SELECT region_id FROM locations WHERE id = ?', [$n[$i]]);
            if ($a !== $b && (!road_gate_open($uid, $a, $b) || !road_gate_open($uid, $b, $a))) { $out[] = (int)$rd['id']; break; }
        }
    }
    return $out;
};
$roadId = fn(string $a, string $b) => (int)q_val('SELECT id FROM roads WHERE name = ?', [q_val('SELECT gnomish_name FROM regions WHERE code = ?', [$a]) . ' – ' . q_val('SELECT gnomish_name FROM regions WHERE code = ?', [$b])]);

echo "== seals_open 0: no gates anywhere\n";
setg('seals_open', '0'); setg('world_v2_open', '0'); setg('map_v2_open', '0');
ok('the install has the Hollow features stored 0', setting('seals_open') === '0' && setting('world_v2_open') === '0');
ok('no world gates (World v1)', map_world_gates($u()) === [] && ngates(world_map_svg($u())) === 0);
ok('no gates on the Maplewold region map (World v1)', ngates(region_map_svg($u(), $R['NA'])) === 0);

echo "== World v2 and Map v2 on\n";
setg('world_v2_open', '1'); world_v2_boot(); setting('__reload__');
ok('World v2 booted', setting('world_v2_done') === '1');
setg('map_v2_open', '1');
ok('Map v2 is drawing the world and the Maplewold', map_v2_world_on() && map_v2_region_on('NA'));
ok('seals off: still no gates on the delve-down world map', ngates(world_map_svg($u())) === 0);
$g0 = map2_model($u(), $R['NA'], 0, 0, 0)['gates'] ?? [];
ok('seals off: the Maplewold lit floor map has no Seal crossing gate; only the doors that refuse a walk (2.9.9)', !array_filter($g0, fn($g) => $g['kind'] === 'road') && ngates(region_map_block($u(), $R['NA'])) === count($g0), json_encode(array_column($g0, 'kind')));

echo "== seals_open 1: a fresh gnome\n";
setg('seals_open', '1');
$want = $expectRoads();
$got = array_keys(map_world_gates($u()));
sort($want); sort($got);
ok('world gates are exactly the roads road_gate_open() closes', $got === $want, json_encode([$got, $want]));
ok('12 closed crossings for a fresh Maplewold gnome (the tier 3-5 doors and Clovercove)', count($got) === 12, (string)count($got));
foreach ([['CA', 'CB'], ['CA', 'SA'], ['NWE', 'SE'], ['NWE', 'EE'], ['NA', 'Clovercove']] as [$a, $b]) {
    $id = $b === 'Clovercove' ? (int)q_val("SELECT id FROM roads WHERE name LIKE '% – Clovercove'") : $roadId($a, $b);
    ok("a gate on the road $a - $b", isset(map_world_gates($u())[$id]));
}
foreach ([['NA', 'CA'], ['NA', 'NWE'], ['CB', 'SA'], ['MENA', 'CSA'], ['EA', 'SEA']] as [$a, $b]) ok("no gate on the open road $a - $b (tier 2, or the same tier)", !isset(map_world_gates($u())[$roadId($a, $b)]));
$w = world_map_svg($u());
ok('the delve-down world map draws one gate per closed road', ngates($w) === 12, (string)ngates($w));
ok('the gate is labelled for a screen reader: "Closed: needs the Maizehollow and Mistmoor Seals"', str_contains($w, 'aria-label="Closed: needs the Maizehollow and Mistmoor Seals"'));
ok('...and carries the Warden\'s words (2.9.8: the three short lines)', (bool)preg_match('/data-gate="🛡️ The Warden: This door needs the Maizehollow and Mistmoor Seals\. You hold 0 of 2\. Nearest: [A-Za-z]+ \d+% of \d+%\. Earn a Seal by/u', $w));
ok('...a keyboard can reach it (tabindex, role button)', str_contains($w, 'class="mk mgate" transform="translate(') && str_contains($w, 'tabindex="0" role="button"'));
ok('the Clovercove road says all 14 Seals', str_contains($w, 'aria-label="Closed: needs all 14 Seals"'));
setg('map_v2_open', '0');
ok('the old pixel-art world map draws the same 12 gates', ngates(world_map_svg($u())) === 12);
setg('map_v2_open', '1');

echo "== the Maplewold region map: the doors\n";
$doorKeys = [];
foreach (['Granitegate', 'Den of the Great White Owl', 'Ferry Landing'] as $name) { $p = $loc($name); $doorKeys[] = ($p['kind'] === 'village' ? 'village:' : 'landmark:') . $p['slug']; }
$gNone = map2_model($u(), $R['NA'], 0, 0, 0)['gates'];
ok('2.9.9: doors on places not found yet stay hidden (their words name the place): only the Clovercove road gate', array_column($gNone, 'kind') === ['road'], json_encode(array_column($gNone, 'kind')));
foreach ($doorKeys as $k) unlock_entries($uid, $k);
map_gates_flush();
$M = map2_model($u(), $R['NA'], 0, 0, 0);
$by = []; foreach ($M['gates'] as $g) $by[$g['kind'] === 'door' ? (string)$M['L']['slots'][$g['at']]['loc']['name'] : 'road'] = $g;
ok('gates at Granitegate, the Owl\'s Den, the Ferry Landing and on the Clovercove road', isset($by['Granitegate'], $by['Den of the Great White Owl'], $by['Ferry Landing'], $by['road']) && count($M['gates']) === 4, implode(',', array_keys($by)));
ok('Granitegate: the Maplewold Seal', str_contains($by['Granitegate']['why'] ?? '', 'Maplewold Seal'));
ok('the Den: the Great White Owl', str_contains($by['Den of the Great White Owl']['why'] ?? '', 'Great White Owl'));
ok('the Ferry Landing: the tier 3 door (both tier 2 Seals)', str_contains($by['Ferry Landing']['why'] ?? '', 'This door needs the Maizehollow and Mistmoor Seals'));
$blk = region_map_block($u(), $R['NA']);
ok('the lit floor map draws the 4 gates and a sheet row for each', ngates($blk) === 4 && substr_count($blk, 'class="mv2-grp mv2-gategrp"') === 4);
ok('the label text is in the HTML', str_contains($blk, 'aria-label="Closed: opens when the Great White Owl is beaten or charmed"'));
ok('...and the Owl\'s own words (the walk\'s refusal) in its data and its sheet row', str_contains($blk, 'data-gate="The Northern Rim Pass opens once the Great White Owl has been beaten or charmed."'));
ok('2.9.8: a road gate\'s sheet row folds the Standing rows in "Show the full list"', str_contains($blk, '<details class="wardenmore"><summary>Show the full list</summary>'));
$rbOn = function_exists('stop_marks_on') && stop_marks_on() && setting('area_rebuild_on') === '1' && is_file(APP_ROOT . '/includes/area_rebuild.php');
ok('2.9.90: the sheet row\'s fold has the Rebuild row only with Lasting marks and Rebuild on (now ' . ($rbOn ? 'on' : 'off') . ')', str_contains($blk, '(does not open doors)') === $rbOn);
ok('the map key names the gate', str_contains($blk, 'closed Seal door'));
// the map agrees with the walk: visible_routes() (the Warden words a walk is refused with) from each door place
foreach (['Granitegate', 'Den of the Great White Owl', 'Ferry Landing'] as $name) {
    $p = $loc($name);
    $gate = ''; foreach (visible_routes($u(), (int)$p['id']) as $r) if ((int)$r['to']['region_id'] !== (int)$p['region_id'] && $r['gate'] !== '') $gate = $r['gate'];
    ok("$name: the gate's words are the walk's refusal", $gate !== '' && $gate === ($by[$name]['why'] ?? '-'), $gate);
}
setg('map_v2_open', '0');
foreach ($doorKeys as $k) q('DELETE FROM user_encyclopedia WHERE user_id = ? AND entry_id IN (SELECT id FROM encyclopedia_entries WHERE unlock_key = ?)', [$uid, $k]);
map_gates_flush();
$old = region_map_svg($u(), $R['NA']);
ok('the old Maplewold map: the Clovercove crossing gate (doors on places not found yet stay hidden)', ngates($old) === 1 && str_contains($old, 'Closed: needs all 14 Seals'), (string)ngates($old));
unlock_entries($uid, 'village:' . $loc('Granitegate')['slug']);
ok('...once Granitegate is found its door shows too', ngates(region_map_svg($u(), $R['NA'])) === 2);
foreach ($doorKeys as $k) unlock_entries($uid, $k);
map_gates_flush();
setg('map_v2_open', '1');

echo "== a door opens: its gate goes\n";
$owlLm = (int)q_val('SELECT id FROM landmarks WHERE location_id = ?', [(int)$loc('Den of the Great White Owl')['id']]);
db_insert('landmark_clears', ['user_id' => $uid, 'landmark_id' => $owlLm, 'clears' => 1, 'first_at' => now(), 'last_at' => now()]);
map_gates_flush();
$names = fn() => array_map(fn($g) => $g['kind'] === 'door' ? (string)map2_model($u(), $R['NA'], 0, 0, 0)['L']['slots'][$g['at']]['loc']['name'] : 'road', map2_model($u(), $R['NA'], 0, 0, 0)['gates']);
ok('the Owl beaten: no gate at the Den', !in_array('Den of the Great White Owl', $names(), true) && count($names()) === 3, implode(',', $names()));
db_insert('region_seals', ['user_id' => $uid, 'region_id' => $R['NA'], 'earned_at' => now()]);
map_gates_flush();
ok('the Maplewold Seal: no gate at Granitegate', !in_array('Granitegate', $names(), true), implode(',', $names()));
foreach (['CA', 'NWE'] as $c) db_insert('region_seals', ['user_id' => $uid, 'region_id' => $R[$c], 'earned_at' => now()]);
map_gates_flush();
ok('both tier 2 Seals: no gate at the Ferry Landing (only Clovercove left)', $names() === ['road'], implode(',', $names()));
$g2 = map_world_gates($u());
ok('...and the four tier 3 roads lose their gates on the world map', !array_intersect([$roadId('CA', 'CB'), $roadId('CA', 'SA'), $roadId('NWE', 'SE'), $roadId('NWE', 'EE')], array_keys($g2)) && count($g2) === 8, json_encode(array_keys($g2)));
$want = $expectRoads(); $got = array_keys($g2); sort($want); sort($got);
ok('...still exactly the closed crossings', $got === $want, json_encode([$got, $want]));
ok('...and the world map draws 8', ngates(world_map_svg($u())) === 8);

echo "== guests and grandfathered crossings\n";
$reset();
q('UPDATE users SET guest = 1 WHERE id = ?', [$uid]); map_gates_flush();
ok('a guest: no road gates on the world map (road_gate_open lets a guest through)', map_world_gates($u()) === [] && ngates(world_map_svg($u())) === 0);
$gm = map2_model($u(), $R['NA'], 0, 0, 0)['gates'];
ok('a guest: no road crossing gate on the region map', !array_filter($gm, fn($g) => $g['kind'] === 'road'));
q('UPDATE users SET guest = 0 WHERE id = ?', [$uid]);
db_insert('region_visits', ['user_id' => $uid, 'region_id' => $R['CB'], 'first_at' => now()]);
map_gates_flush();
$g3 = map_world_gates($u());
ok('walked to Sunsprinkle before: the CA - CB road has no gate (grandfathered)', !isset($g3[$roadId('CA', 'CB')]) && isset($g3[$roadId('CA', 'SA')]));
ok('...nor the Ferry Landing into Sunsprinkle', !in_array('Ferry Landing', $names(), true), implode(',', $names()));

echo "== the Routes card's little map (Here page)\n";
$reset();
$caV = (int)(json_decode((string)q_val('SELECT nodes FROM roads WHERE id = ?', [$roadId('CA', 'CB')]), true)[1] ?? 0);
q('UPDATE users SET location_id = ? WHERE id = ?', [$caV, $uid]);
$node = q_one('SELECT * FROM locations WHERE id = ?', [$caV]);
$card = here_routes_card($u(), $node, 'here.php');
ok('at the last Maizehollow stop: a gate on the way into Sunsprinkle, with the Warden\'s words on its card', ngates($card) === 1 && str_contains($card, 'class="box notice gatenote closednote"') && str_contains($card, 'Closed: needs the Maizehollow and Mistmoor Seals'), (string)ngates($card));
setg('seals_open', '0');
$card = here_routes_card($u(), $node, 'here.php');
ok('seals off: no gate and no Warden note', ngates($card) === 0 && !str_contains($card, 'gatenote'));
q('UPDATE users SET location_id = ? WHERE id = ?', [$naTown, $uid]);

echo "== 2.9.89 tunnels and passes on the world maps; gates on the mycelium fallback maps\n";
require_once APP_ROOT . '/includes/maps_myc.php';
require_once APP_ROOT . '/includes/road_kinds.php';
$reset();
q('DELETE FROM user_items WHERE user_id = ?', [$uid]); q('DELETE FROM user_encyclopedia WHERE user_id = ?', [$uid]);
setg('seals_open', '1');
$tun = 0;
foreach (rk_all() as $rid => $k) if ($k['kind'] === 'tunnel' && (int)q_val('SELECT l.region_id FROM routes r JOIN locations l ON l.id = r.a_id WHERE r.id = ?', [$rid]) === $R['NA']) { $tun = (int)$rid; break; }
$tr = q_one('SELECT * FROM routes WHERE id = ?', [$tun]);
ok('a Maplewold tunnel in the road kinds', $tun > 0 && $tr);
$know = function (int $locId) use ($uid): void {
    $l = q_one('SELECT * FROM locations WHERE id = ?', [$locId]);
    $key = ($l['kind'] === 'village' ? 'village:' : 'landmark:') . $l['slug'];
    foreach (q('SELECT id FROM encyclopedia_entries WHERE unlock_key = ?', [$key])->fetchAll(PDO::FETCH_COLUMN) as $eid) q('INSERT OR IGNORE INTO user_encyclopedia (user_id, entry_id, unlocked_at) VALUES (?, ?, ?)', [$uid, (int)$eid, now()]);
};
ok('the tunnel\'s far place not found yet: no tunnel gate on the world maps (it stays "?", as on the region maps)', !array_filter(map_tool_gates($u()), fn($t) => $t['route'] === $tun));
$know((int)$tr['a_id']); $know((int)$tr['b_id']); map_gates_flush();
$tg = array_values(array_filter(map_tool_gates($u()), fn($t) => $t['route'] === $tun))[0] ?? null;
ok('found, no lantern: map_tool_gates has it, a lantern badge and the walk\'s words', $tg && $tg['c']['badge'] === 'lantern' && $tg['c']['kind'] === 'tool' && $tg['c']['why'] === (road_closed($u(), $tr, $tg['on'])['why'] ?? '-'), json_encode($tg['c'] ?? null));
$gid = 'data-gid="t' . $tun . '"';
$lab = 'aria-label="' . e($tg['c']['label'] ?? '-') . '"';
$w2 = world_map_svg($u());
ok('the delve-down world map (Map v2) draws it: the gate with its lantern badge, its label and the walk\'s words on its card', map_v2_world_on() && str_contains($w2, $gid) && str_contains($w2, 'class="mk mgate mgate-lantern"') && str_contains($w2, $lab) && str_contains($w2, 'data-gate="' . e($tg['c']['why']) . '"'));
ok('...the same as the region map\'s gate (one gate id, one badge)', str_contains(region_map_block($u(), $R['NA']), $gid));
setg('map_v2_open', '0');
$w1 = world_map_svg($u());
ok('the old pixel-art world map draws it too', str_contains($w1, $gid) && str_contains($w1, 'mgate-lantern') && str_contains($w1, $lab));
$mw = myc_world_svg($u());
ok('the mycelium world map (no map art): the tunnel gate and the closed Seal crossings', str_contains($mw, $gid) && str_contains($mw, 'data-gid="w') && str_contains($mw, 'mgate-lantern'));
$mr = myc_region_block($u(), $R['NA'], 0, true);
ok('the mycelium Maplewold map: the tunnel gate (its trail) and the Clovercove crossing gate, with their words', str_contains($mr, $gid) && str_contains($mr, 'data-gid="r') && str_contains($mr, 'Closed: needs all 14 Seals') && str_contains($mr, $lab));
ok('...the same gates the region maps draw for the places it shows', count(array_filter(map_region_gates($u(), region_layout('NA', false)), fn($g) => $g['id'] === 't' . $tun)) === 1);
setg('seals_open', '0');
ok('seals off: the mycelium maps keep the tunnel gate and lose the Seal crossings', str_contains(myc_region_block($u(), $R['NA'], 0, true), $gid) && !str_contains(myc_region_block($u(), $R['NA'], 0, true), 'Closed: needs all 14 Seals') && !str_contains(myc_world_svg($u()), 'data-gid="w'));
setg('seals_open', '1'); setg('map_v2_open', '1');
$lan = 0; foreach (q('SELECT id, effects FROM items WHERE effects LIKE ?', ['%"tool":%'])->fetchAll() as $it) { $f = json_decode((string)$it['effects'], true) ?: []; if (($f['tool'] ?? '') === 'lantern' && (int)($f['tier'] ?? $f['power'] ?? 1) >= (int)rk_of($tun)['tier']) $lan = (int)$it['id']; }
if ($lan) give_item($uid, $lan, 1);
map_gates_flush();
ok('with a good enough lantern the tunnel gate is gone from every map', $lan && !str_contains(world_map_svg($u()), $gid) && !str_contains(myc_world_svg($u()), $gid) && !str_contains(myc_region_block($u(), $R['NA'], 0, true), $gid));
q('DELETE FROM user_items WHERE user_id = ?', [$uid]); q('DELETE FROM user_encyclopedia WHERE user_id = ?', [$uid]);

$reset();
echo $fails ? "$fails FAILED\n" : "ok\n";
exit($fails ? 1 : 0);
