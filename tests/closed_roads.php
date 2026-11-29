<?php
// 2.9.8 Closed roads (includes/closed_roads.php): every road the game refuses for an access reason (a Seal crossing, the Owl and Granitegate
// doors, a tunnel or a pass without the tool) carries "Closed" and a one-line reason in every list (route list, Routes card, plain list, world
// map card data, the GPS plan and Fast travel), with the walk's own words; an open road carries none; the mark goes once the door opens or the
// tool is in the satchel; with seals_open 0 there is no Seal or door mark (tunnels and passes still refuse, so they stay marked).
// Run by closed_roads.sh on a walk.sh install (installed with the Hollow features off): php tests/closed_roads.php GAME
$GAME = rtrim($argv[1] ?? '', '/');
$_SERVER['SCRIPT_NAME'] = '/index.php';
require $GAME . '/includes/bootstrap.php';
require_once APP_ROOT . '/includes/maps.php';
require_once APP_ROOT . '/includes/map_gates.php';
require_once APP_ROOT . '/includes/here_view.php';
require_once APP_ROOT . '/includes/closed_roads.php';
require_once APP_ROOT . '/includes/tools.php';
$fails = 0;
function ok(string $what, bool $cond, string $extra = ''): void { global $fails; echo ($cond ? 'ok   ' : 'FAIL ') . $what . ($cond ? '' : "  ($extra)") . "\n"; if (!$cond) $fails++; }
function setg(string $k, string $v): void { set_setting($k, $v); setting('__reload__'); map_v2_flush(); map_gates_flush(); }
function ntags(string $html): int { return substr_count($html, 'class="closedtag"'); }

$R = []; foreach (q('SELECT id, code FROM regions')->fetchAll() as $r) $R[$r['code']] = (int)$r['id'];
$naTown = (int)q_val("SELECT id FROM locations WHERE region_id = ? AND kind = 'market' ORDER BY id LIMIT 1", [$R['NA']]);
$uid = (int)q_val("SELECT id FROM users WHERE username = 'closedprobe'");
if (!$uid) {
    q("INSERT INTO users (username, email, password_hash, gnome_name, onboarded, level, region_id, location_id, coins, energy, created_at) VALUES ('closedprobe', 'closedprobe@b.local', 'x', 'Probe', 1, 1, ?, ?, 1000, 50, '2020-01-01 00:00:00')", [$R['NA'], $naTown]);
    $uid = (int)q_val("SELECT id FROM users WHERE username = 'closedprobe'");
}
$u = fn() => q_one('SELECT * FROM users WHERE id = ?', [$uid]);
$at = function (int $loc) use ($uid) { q('UPDATE users SET location_id = ? WHERE id = ?', [$loc, $uid]); map_gates_flush(); };
$loc = fn(string $name) => q_one('SELECT * FROM locations WHERE name = ? ORDER BY id LIMIT 1', [$name]) ?: [];
$toolItems = [];   // tool type => item ids that are that tool (by tier)
foreach (q('SELECT id, effects FROM items WHERE effects LIKE ?', ['%"tool":%'])->fetchAll() as $it) { $f = json_decode((string)$it['effects'], true) ?: []; if (in_array($f['tool'] ?? '', ['lantern', 'staff'], true)) $toolItems[$f['tool']][(int)($f['tier'] ?? $f['power'] ?? 1)] = (int)$it['id']; }
$reset = function () use ($uid, $R, $naTown) {
    foreach (['region_seals', 'landmark_clears', 'plots', 'user_items', 'user_encyclopedia'] as $t) q("DELETE FROM $t WHERE user_id = ?", [$uid]);
    q('DELETE FROM region_visits WHERE user_id = ? AND region_id <> ?', [$uid, $R['NA']]);
    q("DELETE FROM expeditions WHERE user_id = ?", [$uid]);
    q('UPDATE users SET guest = 0, location_id = ?, dest_id = NULL, coins = 1000, energy = 50 WHERE id = ?', [$naTown, $uid]);
    map_gates_flush();
};
$reset();

/** What the game would refuse, asked of the rules themselves (not road_closed()): the kind, or '' (open). */
$expect = function (array $route, int $fromId) use ($uid, $u): string {
    $from = q_one('SELECT * FROM locations WHERE id = ?', [$fromId]);
    $to = q_one('SELECT * FROM locations WHERE id = ?', [(int)$route['a_id'] === $fromId ? (int)$route['b_id'] : (int)$route['a_id']]);
    if (seals_on()) {
        if (($route['kind'] ?? '') === 'side' && world_v2_signposted_from(['to' => $to] + $route, $fromId) && world_v2_door_refusal($uid, $from, $to) !== '') return 'door';
        if ((int)$from['region_id'] !== (int)$to['region_id'] && !road_gate_open($uid, (int)$from['region_id'], (int)$to['region_id'])) return 'seal';
    }
    $k = rk_of((int)$route['id']);
    if ($k && in_array($k['kind'], ['tunnel', 'pass'], true) && tool_tier($uid, rk_tool($k['kind'])) < $k['tier']) return 'tool';
    return '';
};
/** Every place, every visible way out: [closed count, open count, mismatches]. Also: the plain list (here_text_list) has one Closed tag per closed way. */
$sweep = function () use ($u, $expect): array {
    $n = [0, 0, []];
    $user = $u();
    foreach (q("SELECT * FROM locations ORDER BY id")->fetchAll() as $l) {
        $routes = visible_routes($user, (int)$l['id']);
        $closed = 0;
        foreach ($routes as $r) {
            $want = $expect($r, (int)$l['id']);
            $got = $r['closed'] ? ($r['closed']['kind'] === 'tool' ? 'tool' : ($r['closed']['kind'] === 'seal' ? 'seal' : 'door')) : '';
            if ($want !== $got && count($n[2]) < 5) $n[2][] = $l['name'] . ' -> ' . $r['to']['name'] . " want '$want' got '$got'";
            if ($got !== '') { $closed++; $n[0]++; } else $n[1]++;
            if ($r['closed'] && (!str_starts_with($r['closed']['label'], 'Closed: ') || trim($r['closed']['short']) === '' || $r['closed']['why'] === '')) $n[2][] = 'empty words on ' . $l['name'] . ' -> ' . $r['to']['name'];
        }
        if ($routes && ntags(here_text_list($user, $l)) !== $closed && count($n[2]) < 8) $n[2][] = 'plain list of ' . $l['name'] . ': ' . ntags(here_text_list($user, $l)) . " tags for $closed closed";
    }
    return $n;
};

echo "== seals_open 0, World v2 on: the doors are not marked; tunnels and passes still are\n";
setg('seals_open', '0'); setg('world_v2_open', '1'); world_v2_boot(); setting('__reload__'); setg('map_v2_open', '1');
ok('World v2 booted', setting('world_v2_done') === '1');
q("INSERT INTO user_encyclopedia (user_id, entry_id, unlocked_at) SELECT ?, id, ? FROM encyclopedia_entries WHERE unlock_key LIKE 'village:%' OR unlock_key LIKE 'landmark:%'", [$uid, now()]);   // every place found: every side path shows
map_gates_flush();
[$c0, $o0, $bad0] = $sweep();
ok("every way out of every place agrees with the rules ($c0 closed, $o0 open)", !$bad0, implode('; ', $bad0));
$kinds = [];
foreach (q('SELECT * FROM locations')->fetchAll() as $l) foreach (visible_routes($u(), (int)$l['id']) as $r) if ($r['closed']) $kinds[$r['closed']['kind']] = true;
ok('seals off: only tunnels and passes are marked (no Seal, Owl or Granitegate mark)', array_keys($kinds) === ['tool'], json_encode(array_keys($kinds)));
ok('seals off: no Seal gate on the world map', map_world_gates($u()) === []);

echo "== seals_open 1: a fresh gnome who has found every place\n";
setg('seals_open', '1');
[$c1, $o1, $bad1] = $sweep();
ok("every way out of every place agrees with the rules ($c1 closed, $o1 open)", !$bad1, implode('; ', $bad1));
$kinds = [];
foreach (q('SELECT * FROM locations')->fetchAll() as $l) foreach (visible_routes($u(), (int)$l['id']) as $r) if ($r['closed']) $kinds[$r['closed']['kind']] = true;
ksort($kinds);
ok('Seal crossings, the Owl and Granitegate doors and tools are all marked', array_keys($kinds) === ['owl', 'seal', 'sealdoor', 'tool'], json_encode(array_keys($kinds)));

echo "== the words are the walk's own (start_expedition refuses with exactly these)\n";
$cases = [];
$owl = $loc('Den of the Great White Owl'); $gg = $loc('Granitegate'); $cl = $loc('Cloverholt'); $ic = $loc('Iciclecrest');
foreach ([[$owl, 'owl'], [$gg, 'sealdoor'], [$cl, 'tool']] as [$p, $kind]) foreach (visible_routes($u(), (int)$p['id']) as $r) if ($r['closed'] && $r['closed']['kind'] === $kind && !isset($cases[$kind])) $cases[$kind] = [$p, $r];
$cross = q_one("SELECT r.*, la.region_id ra, lb.region_id rb FROM routes r JOIN locations la ON la.id = r.a_id JOIN locations lb ON lb.id = r.b_id WHERE la.region_id = ? AND lb.region_id = ?", [$R['CA'], $R['CB']])
    ?: q_one("SELECT r.*, lb.region_id ra, la.region_id rb FROM routes r JOIN locations la ON la.id = r.a_id JOIN locations lb ON lb.id = r.b_id WHERE lb.region_id = ? AND la.region_id = ?", [$R['CA'], $R['CB']]);
$caEnd = (int)((int)q_val('SELECT region_id FROM locations WHERE id = ?', [(int)$cross['a_id']]) === $R['CA'] ? $cross['a_id'] : $cross['b_id']);
foreach (visible_routes($u(), $caEnd) as $r) if ((int)$r['id'] === (int)$cross['id']) $cases['crossing'] = [q_one('SELECT * FROM locations WHERE id = ?', [$caEnd]), $r];
ok('found an Owl door, the Granitegate door, a tunnel or pass and a Seal crossing', count($cases) === 4, implode(',', array_keys($cases)));
foreach ($cases as $kind => [$p, $r]) {
    $at((int)$p['id']);
    [$okW, $msg] = start_expedition($u(), (int)$r['id']);
    ok("$kind: the walk from {$p['name']} is refused with the mark's words", !$okW && $msg === $r['closed']['why'], $msg . ' | ' . $r['closed']['why']);
    q("DELETE FROM expeditions WHERE user_id = ?", [$uid]);
}
ok('the Owl: "Closed: opens when the Great White Owl is beaten or charmed"', ($cases['owl'][1]['closed']['label'] ?? '') === 'Closed: opens when the Great White Owl is beaten or charmed');
ok('Granitegate: "Closed: needs the Maplewold Seal"', ($cases['sealdoor'][1]['closed']['label'] ?? '') === 'Closed: needs the Maplewold Seal');
ok('a tunnel or a pass: "Closed: needs a Sturdy lantern" or "...a Sturdy walking staff", with its badge', (bool)preg_match('/^Closed: needs a (Sturdy|Fine) (lantern|walking staff)$/', $cases['tool'][1]['closed']['label'] ?? '') && in_array($cases['tool'][1]['closed']['badge'] ?? '', ['lantern', 'staff'], true), json_encode($cases['tool'][1]['closed'] ?? null));
ok('the crossing: "Closed: needs the Maizehollow and Mistmoor Seals" and the Warden\'s fold', ($cases['crossing'][1]['closed']['label'] ?? '') === 'Closed: needs the Maizehollow and Mistmoor Seals' && str_contains($cases['crossing'][1]['closed']['html'] ?? '', 'Show the full list'));

echo "== the places a road is shown\n";
$at($caEnd); $node = q_one('SELECT * FROM locations WHERE id = ?', [$caEnd]);
$nClosed = count(array_filter(visible_routes($u(), $caEnd), fn($r) => $r['closed']));
$card = here_routes_card($u(), $node, 'here.php');
ok("Routes card at {$node['name']}: a Closed tag in the row and on the card of each closed way ($nClosed)", ntags($card) === 2 * $nClosed && substr_count($card, '<li class="trow closed">') === $nClosed, (string)ntags($card));
ok('...the Set off button is still there, greyed', str_contains($card, 'class="btn isclosed">Closed · ▶ Set off'));
ok('...and the little map draws the gate', substr_count($card, 'class="mk mgate') >= 1);
$w = world_map_svg($u());
ok('world map: the closed way out carries data-closed (the tap card says Closed and why)', str_contains($w, 'data-closed="Needs the Maizehollow and Mistmoor Seals"') && str_contains($w, 'data-closed-why="🛡️ The Warden: This door needs'));
$at($naTown);
$w = world_map_svg($u());
ok('world map at the Maplewold Market: no data-closed (every way out is open)', !str_contains($w, 'data-closed='));
ok('Routes card at the Maplewold Market: no Closed tag', ntags(here_routes_card($u(), q_one('SELECT * FROM locations WHERE id = ?', [$naTown]), 'here.php')) === 0);
$at((int)$cl['id']);
$card = here_routes_card($u(), $cl, 'here.php');
ok('Cloverholt: the tunnel or pass row is Closed with a badge gate on the little map', ntags($card) >= 2 && (str_contains($card, 'mgate-lantern') || str_contains($card, 'mgate-staff')));

echo "== the GPS\n";
$at($naTown);
$sun = (int)q_val("SELECT id FROM locations WHERE region_id = ? AND kind = 'market' ORDER BY id LIMIT 1", [$R['CB']]);
$plan = dest_plan($u(), $sun);
ok('a plan into the Sunsprinkle Isles runs through the closed Seal crossing: the leg is marked', $plan && $plan['closed_at'] !== null && $plan['stops'][$plan['closed_at']]['closed']['kind'] === 'seal');
$dp = dest_panel($u(), $sun);
ok('the GPS panel says so plainly: where it is closed, why, how far it can take you', str_contains($dp, 'dpclosed') && str_contains($dp, 'The way is closed between') && str_contains($dp, 'The GPS can take you as far as') && str_contains($dp, 'Needs the Maizehollow and Mistmoor Seals'));
ok('...and the closed leg in the stop list', str_contains($dp, '<li class="rpleg closed">'));
q('UPDATE users SET dest_id = ? WHERE id = ?', [$sun, $uid]);
$gn = gnav_tools_html($u(), 'here.php');
ok('the GPS popover says the route is closed further on', str_contains($gn, 'is closed, leg ') && str_contains($gn, 'Needs the Maizehollow and Mistmoor Seals'));
ok('Fast travel: the Seal-locked regions say Closed (not "walk there first")', ntags($gn) >= 4 && str_contains($gn, 'class="rrow closed"'), (string)ntags($gn));
q('UPDATE users SET dest_id = NULL WHERE id = ?', [$uid]);
ok('the Maplewold Market plan to Maizehollow (open) has no mark', ($p2 = dest_plan($u(), (int)q_val("SELECT id FROM locations WHERE region_id = ? AND kind = 'market'", [$R['CA']]))) && $p2['closed_at'] === null);

echo "== doors open: the marks go\n";
$owlLm = (int)q_val('SELECT id FROM landmarks WHERE location_id = ?', [(int)$owl['id']]);
db_insert('landmark_clears', ['user_id' => $uid, 'landmark_id' => $owlLm, 'clears' => 1, 'first_at' => now(), 'last_at' => now()]);
map_gates_flush();
ok('the Owl beaten: no mark on the way out of the Den', !array_filter(visible_routes($u(), (int)$owl['id']), fn($r) => $r['closed'] && $r['closed']['kind'] === 'owl'));
foreach ($toolItems as $type => $byTier) { krsort($byTier); give_item($uid, (int)reset($byTier), 1); }
map_gates_flush();
ok('the best lantern and staff in the satchel: no tunnel or pass mark anywhere', ($toolItems['lantern'] ?? null) && ($toolItems['staff'] ?? null) && !array_filter(array_merge(...array_map(fn($l) => visible_routes($u(), (int)$l['id']), q('SELECT * FROM locations')->fetchAll())), fn($r) => $r['closed'] && $r['closed']['kind'] === 'tool'));
foreach ($R as $c => $rid) db_insert('region_seals', ['user_id' => $uid, 'region_id' => $rid, 'earned_at' => now()]);
map_gates_flush();
[$c2, $o2, $bad2] = $sweep();
ok("all 14 Seals: nothing is closed anywhere ($c2 closed, $o2 open)", $c2 === 0 && !$bad2, implode('; ', $bad2));
ok('...the GPS plan into the Sunsprinkle Isles is clear', dest_plan($u(), $sun)['closed_at'] === null && !str_contains(dest_panel($u(), $sun), 'dpclosed'));
ok('...and Fast travel has no Closed row', ntags(gnav_tools_html($u(), 'here.php')) === 0);

echo "== seals_open 0 again: no Seal marks for a gnome with no Seals\n";
$reset();
setg('seals_open', '0');
ok('no Seal gate on the world map, no Closed row in Fast travel, no GPS mark', map_world_gates($u()) === [] && ntags(gnav_tools_html($u(), 'here.php')) === 0 && dest_plan($u(), $sun)['closed_at'] === null);

$reset();
setg('seals_open', '0'); setg('world_v2_open', '0'); setg('map_v2_open', '0');
echo $fails ? "$fails FAILED\n" : "ok\n";
exit($fails ? 1 : 0);
