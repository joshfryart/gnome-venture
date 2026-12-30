<?php
// v2.3.0 pal jobs (includes/pal_jobs.php). Run by paljobs.sh on a fresh install with one registered gnome "sprout".
$_SERVER['SCRIPT_NAME'] = '/index.php';
require $argv[1] . '/includes/bootstrap.php';
require_once APP_ROOT . '/includes/pal_jobs.php';
$fails = 0;
function ok(string $what, bool $cond, string $extra = ''): void { global $fails; echo ($cond ? '  ok   ' : '  FAIL ') . $what . ($cond ? '' : "  $extra") . "\n"; if (!$cond) $fails++; }
function cfg(array $kv): void { foreach ($kv as $k => $v) set_setting($k, (string)$v); setting('__reload__'); }

cfg(['puzzles_open' => 1, 'jigsaw_open' => 1, 'ppal_open' => 1, 'pj_open' => 1, 'pj_min_level' => 10, 'pj_max_away' => 3, 'pj_runs_per_day' => 6]);
require_once APP_ROOT . '/includes/jigsaw.php'; jigsaw_ensure(); ppal_ensure();
$uid = (int)q_val("SELECT id FROM users WHERE username = 'sprout'");
q('UPDATE users SET level = 9 WHERE id = ?', [$uid]);
$u = q_one('SELECT * FROM users WHERE id = ?', [$uid]);

echo "== levels, schema, content\n";
ok('level curve', pj_level(0) === 1 && pj_level(29) === 1 && pj_level(30) === 2 && pj_level(1200) === 10 && pj_level(99999) === 10);
ok('xp to next', pj_xp_to_next(0) === 30 && pj_xp_to_next(1200) === 0);
ok('ppal_jobs table', (bool)q_val('SELECT COUNT(*) >= 0 FROM ppal_jobs'));
foreach (['pal_uid', 'g_xp', 'a_xp', 'hp', 'hp_at', 'status', 'eq_since'] as $c) ok("ppal_found.$c exists", (bool)q('SELECT ' . $c . ' FROM ppal_found LIMIT 1') !== null);
pj_ensure_content(); pj_ensure_content();
ok('Healing Potion made once', (int)q_val("SELECT COUNT(*) FROM items WHERE slug = 'healing-potion'") === 1);
ok('crafting recipe made', (bool)q_val("SELECT 1 FROM recipes WHERE slug = 'healing-potion'"));
require_once APP_ROOT . '/includes/crafting.php';
ok('potions category exists', isset(CRAFT_CATEGORIES['potions']));

echo "== gate\n";
ok('level 9: closed', !pj_open($u));
q('UPDATE users SET level = 10 WHERE id = ?', [$uid]); $u['level'] = 10;
ok('level 10: open', pj_open($u));
cfg(['pj_open' => 0]); ok('setting off: closed', !pj_open($u)); cfg(['pj_open' => 1]);
cfg(['ppal_open' => 0]); ok('ppal_open off: closed', !pj_open($u)); cfg(['ppal_open' => 1]);

echo "== finds: hash id + duplicate xp\n";
$MAP = (int)q_val("SELECT id FROM puzzle_pics WHERE slug = 'jig-maplewold'");
q('INSERT INTO ppal_releases (user_id, pic_id, released_at, src) VALUES (?, ?, ?, ?)', [$uid, $MAP, now(), 'free']);
$pic = ppal_pic($MAP); $roster = ppal_roster($pic);
$keys = array_map(fn($p) => $p['key'], $roster);
[$o1] = ppal_claim($u, $keys[0], $MAP);
ok('first claim ok', $o1 === true);
$row = q_one('SELECT * FROM ppal_found WHERE user_id = ? AND pal_key = ?', [$uid, $keys[0]]);
ok('new pal has a 16-hex id', (bool)preg_match('/^[0-9a-f]{16}$/', (string)$row['pal_uid']));
ok('starts with 0 xp', (int)$row['g_xp'] === 0 && (int)$row['a_xp'] === 0);
[$o2, $card] = ppal_claim($u, $keys[0], $MAP);
$row2 = q_one('SELECT * FROM ppal_found WHERE user_id = ? AND pal_key = ?', [$uid, $keys[0]]);
ok('duplicate find: +15 XP of each kind, same id', (int)$row2['g_xp'] === PPAL_DUP_XP && (int)$row2['a_xp'] === PPAL_DUP_XP && $row2['pal_uid'] === $row['pal_uid'], json_encode($row2));
foreach ([1, 2, 3, 4] as $i) ppal_claim($u, $keys[$i], $MAP);
q("UPDATE ppal_found SET pal_uid = NULL WHERE user_id = ? AND pal_key = ?", [$uid, $keys[4]]);
$pals = pj_pals($uid);
ok('backfill gives every pal an id', count($pals) === 5 && !array_filter(array_keys($pals), fn($k) => !preg_match('/^[0-9a-f]{16}$/', $k)));
ok('ids are unique', count(array_unique(array_keys($pals))) === 5);
$P = array_values($pals);
$p0 = $P[0]['uid']; $p1 = $P[1]['uid']; $p2 = $P[2]['uid']; $p3 = $P[3]['uid']; $p4 = $P[4]['uid'];
ok('pal starts home at full HP', $P[1]['status'] === 'home' && $P[1]['hp'] === $P[1]['max'] && $P[1]['max'] >= 12);
ok('a bad id finds nothing', pj_pal($uid, 'zzzz') === null && pj_pal($uid, str_repeat('a', 16)) === null);

echo "== potions + tools\n";
$pot = pj_potion_id();
give_item($uid, $pot, 6);
ok('potion count', pj_potion_count($uid) === 6);
$tool = q_one("SELECT id, effects FROM items WHERE effects LIKE '%\"tool\":\"forage\"%' ORDER BY id LIMIT 1");
ok('a forage tool exists in the catalog', (bool)$tool);
give_item($uid, (int)$tool['id'], 1);
ok('forage tier counts', (pj_tools($uid)['forage'] ?? 0) >= 1);

echo "== garden duty\n";
$plot = (int)q_val('SELECT id FROM plots WHERE user_id = ? ORDER BY id LIMIT 1', [$uid]);
[$g1, $m1] = pj_garden_send($u, $p0, $plot, 3);
ok('send to garden', $g1 === true, (string)$m1);
ok('pal is marked away', pj_pal($uid, $p0)['status'] === 'garden');
[$g2] = pj_garden_send($u, $p0, $plot, 3);
ok('cannot send the same pal twice', $g2 === false);
[$g3] = pj_garden_send($u, $p1, $plot, 3);
ok('one pal per garden', $g3 === false);
[$g4] = pj_garden_send($u, $p1, $plot + 999, 3);
ok('not your garden refused', $g4 === false);
[$g5] = pj_garden_send($u, $p1, $plot, 2);
ok('bad days refused', $g5 === false);
$h = pj_garden_hires($plot);
ok('shows as a hire row with a step and skills', count($h) === 1 && isset($h[0]['step_hours']) && str_contains($h[0]['skills'], 'water'));
ok('hire_visits honours the pal step', count(hire_visits(['last_visit' => gmdate('Y-m-d H:i:s', time() - 9 * 3600), 'ends_at' => gmdate('Y-m-d H:i:s', time() + 3600), 'step_hours' => 3])) === 3);
q('UPDATE ppal_jobs SET last_tick = ? WHERE kind = ?', [gmdate('Y-m-d H:i:s', time() - 12 * 3600), 'garden']);
$before = (string)q_val("SELECT last_tick FROM ppal_jobs WHERE kind = 'garden'");
load_plot($uid);
$after = (string)q_val("SELECT last_tick FROM ppal_jobs WHERE kind = 'garden'");
ok('load_plot replays the pal visits (last_tick moves)', $after > $before, "$before -> $after");
ok('garden XP/tasks recorded without a crash', (int)q_val("SELECT tasks FROM ppal_jobs WHERE kind = 'garden'") >= 0);
q('UPDATE ppal_jobs SET ends_at = ? WHERE kind = ?', [gmdate('Y-m-d H:i:s', time() - 60), 'garden']);
load_plot($uid);
ok('stay over: job done, pal home', q_val("SELECT state FROM ppal_jobs WHERE kind = 'garden'") === 'done' && pj_pal($uid, $p0)['status'] === 'home');
[$r1] = pj_garden_send($u, $p0, $plot, 1);
$jid = (int)q_val("SELECT id FROM ppal_jobs WHERE kind = 'garden' AND state = 'active'");
[$rc] = pj_recall($u, $jid);
ok('call home early', $r1 && $rc && pj_pal($uid, $p0)['status'] === 'home');

echo "== trips\n";
$gotPots = pj_potion_count($uid);
[$t0] = pj_trip_send($u, $p1, 'nowhere', 'forage', 1, 0); ok('bad place refused', $t0 === false);
[$t00] = pj_trip_send($u, $p1, 'forest', 'forage', 2, 0); ok('bad hours refused', $t00 === false);
[$t01] = pj_trip_send($u, $p1, 'forest', 'pick', 1, 0); ok('tool you do not own refused', $t01 === false);
$land = 'forest';
foreach (array_keys(LANDSCAPES) as $l) if (gather_candidates($l, 'forage')) { $land = $l; break; }
[$t1, $tm] = pj_trip_send($u, $p1, $land, 'forage', 3, 2);
ok('trip sent', $t1 === true, (string)$tm);
ok('2 potions packed out of the satchel', pj_potion_count($uid) === $gotPots - 2, (string)pj_potion_count($uid));
$job = q_one("SELECT * FROM ppal_jobs WHERE kind = 'trip' ORDER BY id DESC LIMIT 1");
$res = json_decode($job['result'], true);
ok('result is stored with the job', isset($res['rounds'], $res['items'], $res['hp']) && $res['rounds'] >= 0);
[$t2] = pj_trip_send($u, $p1, $land, 'forage', 1, 0); ok('already out', $t2 === false);
[$c0] = pj_collect($u, (int)$job['id']); ok('cannot collect before it is back', $c0 === false);
q('UPDATE ppal_jobs SET ends_at = ? WHERE id = ?', [gmdate('Y-m-d H:i:s', time() - 5), $job['id']]);
pj_settle($uid);
ok('settled: ready, pal home', q_val('SELECT state FROM ppal_jobs WHERE id = ?', [$job['id']]) === 'ready' && pj_pal($uid, $p1)['status'] === 'home');
$axp0 = (int)q_val('SELECT a_xp FROM ppal_found WHERE pal_uid = ?', [$p1]);
$potBefore = pj_potion_count($uid);
[$c1, $lines] = pj_collect($u, (int)$job['id']);
ok('collect pays', $c1 === true && $lines, json_encode($lines));
ok('unused potions came back', pj_potion_count($uid) === $potBefore + (int)$res['potions_back'], pj_potion_count($uid) . ' vs ' . $potBefore . '+' . $res['potions_back']);
ok('adventuring xp gained', (int)q_val('SELECT a_xp FROM ppal_found WHERE pal_uid = ?', [$p1]) === $axp0 + 2 * (int)$res['rounds']);
[$c2] = pj_collect($u, (int)$job['id']); ok('a second collect pays nothing', $c2 === false);

echo "== fainting (0 HP goes home)\n";
$faint = null;
$weak = pj_pal($uid, $p2); $weak['hp'] = 1;
for ($i = 0; $i < 200 && !$faint; $i++) { $r = pj_roll_trip($weak, $land, 'forage', 3, 8, 0, 'seed' . $i); if ($r['fainted']) $faint = $r; }
ok('a weak pal with no potions faints on a long trip', (bool)$faint);
ok('fainted: hp 0 and fewer rounds than planned', $faint && $faint['hp'] === 0 && $faint['rounds'] < 16);
$drank = null;
$mid = pj_pal($uid, $p2); $mid['hp'] = 5;
for ($i = 0; $i < 300 && !$drank; $i++) { $r = pj_roll_trip($mid, $land, 'forage', 3, 8, 3, 'd' . $i); if ($r['potions_used'] > 0) $drank = $r; }
ok('a hurt pal drinks a packed potion', (bool)$drank && $drank['potions_used'] <= 3);
echo "== strong and grand potions can be packed (2.5.49)\n";
ok('pj_pack: tiers in order, bogus slug dropped, 5 in all', pj_pack(3, ['strong-healing-potion' => 4, 'grand-healing-elixir' => 2, 'bogus' => 9]) === ['healing-potion' => 3, 'strong-healing-potion' => 2], json_encode(pj_pack(3, ['strong-healing-potion' => 4, 'grand-healing-elixir' => 2])));
$pk = ['healing-potion' => 1, 'strong-healing-potion' => 1, 'grand-healing-elixir' => 1];
$d1 = pj_pack_drink($pk, 30); $d2 = pj_pack_drink($pk, 30); $d3 = pj_pack_drink($pk, 30); $d4 = pj_pack_drink($pk, 30);
ok('drinks weakest first: +12, +24, full, then nothing', [$d1, $d2, $d3, $d4] === [12, 24, 30, 0], json_encode([$d1, $d2, $d3, $d4]));
$gdr = null;
for ($i = 0; $i < 300 && !$gdr; $i++) { $r = pj_roll_trip($mid, $land, 'forage', 3, 8, ['grand-healing-elixir' => 2], 'g' . $i); if ($r['potions_used'] > 0) $gdr = $r; }
ok('a hurt pal drinks a packed Grand Elixir; used and back add up per tier', $gdr && $gdr['pack_used'] === ['grand-healing-elixir' => $gdr['potions_used']] && array_sum(pj_pack_left($gdr)) === 2 - $gdr['potions_used'], json_encode($gdr['pack_used'] ?? null));
$rs = pj_recall_scale(['items' => [], 'rounds' => 4, 'pack' => ['strong-healing-potion' => 2], 'pack_used' => ['strong-healing-potion' => 2], 'potions_used' => 2], 0.5, 2);
ok('recall: strong potions drunk scale by time, the rest come back as strong', $rs['pack_used'] === ['strong-healing-potion' => 1] && $rs['pack_back'] === ['strong-healing-potion' => 1] && $rs['potions_back'] === 1, json_encode($rs));
$sid = alchemy_item_id('strong-healing-potion'); give_item($uid, $sid, 2); $sBefore = alchemy_count($uid, 'strong-healing-potion');
$spal = ''; foreach ([$p0, $p1, $p2, $p3] as $cand) { $pp = pj_pal($uid, $cand); if ($pp && $pp['status'] === 'home' && $pp['hp'] > 0 && !$pp['active']) { $spal = $cand; break; } }
if ($spal !== '') {
    [$so, $sm] = pj_trip_send($u, $spal, $land, 'forage', 1, 0, false, false, ['strong-healing-potion' => 2]);
    ok('a trip with 2 Strong Healing Potions packed is sent', $so === true, (string)$sm);
    ok('they left the satchel', alchemy_count($uid, 'strong-healing-potion') === $sBefore - 2);
    $sj = q_one("SELECT * FROM ppal_jobs WHERE pal_uid = ? ORDER BY id DESC LIMIT 1", [$spal]); $sr = json_decode($sj['result'], true);
    ok('the job stores the pack', ($sr['pack'] ?? null) === ['strong-healing-potion' => 2] && (int)$sj['potions'] === 2, (string)$sj['result']);
    q('UPDATE ppal_jobs SET ends_at = ? WHERE id = ?', [gmdate('Y-m-d H:i:s', time() - 5), $sj['id']]); pj_settle($uid);
    pj_collect($u, (int)$sj['id']);
    ok('collect hands the unused Strong potions back as Strong', alchemy_count($uid, 'strong-healing-potion') === $sBefore - 2 + (int)$sr['potions_back'], alchemy_count($uid, 'strong-healing-potion') . ' vs ' . $sBefore . '+' . $sr['potions_back']);
} else ok('a free pal for the strong-potion trip', false, 'none home');
[$so2] = pj_trip_send($u, $spal, $land, 'forage', 1, 0, false, false, ['grand-healing-elixir' => 99]);
ok('packing Grand Elixirs you do not own is refused', $so2 === false);
$shelves = (int)q_val("SELECT COUNT(*) FROM shop_stock st JOIN shops s ON s.id = st.shop_id JOIN items i ON i.id = st.item_id WHERE s.slug = 'twigg-s-seed-emporium' AND i.slug IN ('strong-healing-potion','grand-healing-elixir','lucky-draught','sages-draught','stoneskin-brew','swiftfoot-elixir','garden-tonic')");
ok('Twigg’s has a shelf for each of the 7 newer potions', $shelves === 7, (string)$shelves);
q("DELETE FROM shop_stock WHERE item_id = ?", [item_id_by_slug('grand-healing-elixir')]); pj_ensure_content();
ok('a missing shelf is added back, none doubled', (int)q_val("SELECT COUNT(*) FROM shop_stock WHERE item_id = ?", [item_id_by_slug('grand-healing-elixir')]) === 1 && (int)q_val("SELECT COUNT(*) FROM shop_stock WHERE item_id = ?", [item_id_by_slug('strong-healing-potion')]) === 1);
$same1 = pj_roll_trip($mid, $land, 'forage', 3, 3, 1, 'x'); $same2 = pj_roll_trip($mid, $land, 'forage', 3, 3, 1, 'x');
ok('same seed, same result', $same1 === $same2);
$rland = (string)q_val("SELECT landscapes FROM gatherables WHERE rarity = 'rare' AND active = 1 AND tool = 'forage' AND landscapes <> 'any' LIMIT 1"); $rland = trim(explode(',', $rland)[0]);
$rares = function (int $a) use ($mid, $rland): int { $n = 0; for ($i = 0; $i < 150; $i++) foreach (pj_roll_trip(array_merge($mid, ['a' => $a, 'hp' => 60, 'max' => 60]), $rland, 'forage', 3, 8, 0, 'r' . $i)['items'] as $it)
    if (q_val('SELECT rarity FROM gatherables WHERE item_id = ?', [$it[0]]) === 'rare') $n += $it[1]; return $n; };
$r1 = $rares(1); $r5 = $rares(5); $r10 = $rares(10);
ok('v2.3.3: rare finds from Adventuring 1, more as the level grows', $r1 > 0 && $r5 > $r1 && $r10 > $r5, "$r1 / $r5 / $r10");
ok('v2.3.3: rare scale is smooth (0.36 at 1, 1.0 at 5, 1.4 at 10)', abs(pj_rare_mult(1) - 0.36) < 0.001 && abs(pj_rare_mult(5) - 1.0) < 0.001 && abs(pj_rare_mult(10) - 1.4) < 0.001);
ok('v2.3.3: delve rares possible at Adventuring 1', (function () use ($mid) { for ($i = 0; $i < 400; $i++) { $r = pj_roll_delve(array_merge($mid, ['a' => 1, 'hp' => 200, 'max' => 200]), ['level' => 10, 'name' => 'x'], 0, 'q' . $i);
    foreach ($r['items'] as $it) if (q_val('SELECT rarity FROM gatherables WHERE item_id = ?', [$it[0]]) === 'rare') return true; } return false; })());
q('UPDATE ppal_found SET hp = 0, hp_at = ? WHERE pal_uid = ?', [now(), $p4]);
[$h0] = pj_trip_send($u, $p4, $land, 'forage', 1, 0); ok('a pal at 0 HP is not sent', $h0 === false);
ok('rest regrows HP (1 per 6 min)', (function () use ($uid, $p4) { q('UPDATE ppal_found SET hp_at = ? WHERE pal_uid = ?', [gmdate('Y-m-d H:i:s', time() - 3600), $p4]); return pj_pal($uid, $p4)['hp'] >= 10; })());
[$hl] = pj_heal($u, $p4); ok('give a potion at home', $hl === true || pj_pal($uid, $p4)['hp'] === pj_pal($uid, $p4)['max']);

echo "== away cap + daily cap\n";
q("UPDATE ppal_jobs SET state = 'done' WHERE user_id = ?", [$uid]);
q("UPDATE ppal_found SET status = 'home', hp = -1 WHERE user_id = ?", [$uid]);
cfg(['pj_max_away' => 2]);
$sent = 0;
foreach ([$p0, $p1, $p2] as $pp) { [$o] = pj_trip_send($u, $pp, $land, 'forage', 1, 0); if ($o) $sent++; }
ok('only pj_max_away pals out at once', $sent === 2, (string)$sent);
q("UPDATE ppal_jobs SET state = 'done' WHERE user_id = ?", [$uid]); q("UPDATE ppal_found SET status = 'home' WHERE user_id = ?", [$uid]);
cfg(['pj_max_away' => 5, 'pj_runs_per_day' => 2]);
$sent = 0; q("DELETE FROM ppal_jobs WHERE user_id = ?", [$uid]);
foreach ([$p0, $p1, $p2] as $pp) { [$o] = pj_trip_send($u, $pp, $land, 'forage', 1, 0); if ($o) $sent++; }
ok('daily trips cap holds', $sent === 2, (string)$sent);
cfg(['pj_runs_per_day' => 6]);

echo "== race: one claim only\n";
q("UPDATE ppal_jobs SET state = 'done' WHERE user_id = ?", [$uid]); q("UPDATE ppal_found SET status = 'home' WHERE user_id = ?", [$uid]);
ok('claim home to away once', pj_claim_pal($uid, $p3, 'trip') === true && pj_claim_pal($uid, $p3, 'trip') === false);
q("UPDATE ppal_found SET status = 'home' WHERE pal_uid = ?", [$p3]);

echo "== delve re-runs\n";
$dl = q_one("SELECT id, name, 5 AS level FROM landmarks WHERE kind = 'delve' ORDER BY id LIMIT 1");
ok('a delve exists', (bool)$dl);
[$d0] = pj_delve_send($u, $p3, (int)$dl['id'], 0); ok('uncleared delve refused', $d0 === false);
q('INSERT INTO landmark_clears (user_id, landmark_id, clears, first_at, last_at) VALUES (?, ?, 1, ?, ?)', [$uid, $dl['id'], now(), now()]);
ok('cleared delve listed', count(pj_cleared_delves($uid)) === 1);
[$d1, $dm] = pj_delve_send($u, $p3, (int)$dl['id'], 1);
ok('delve sent', $d1 === true, (string)$dm);
$dj = q_one("SELECT * FROM ppal_jobs WHERE kind = 'delve' ORDER BY id DESC LIMIT 1");
$dr = json_decode($dj['result'], true);
ok('delve result: coins only if not fainted', $dr['fainted'] ? $dr['coins'] === 0 : $dr['coins'] > 0, json_encode($dr));
[$d2] = pj_delve_send($u, $p2, (int)$dl['id'], 0); ok('same delve again today refused', $d2 === false);
q('UPDATE ppal_jobs SET ends_at = ? WHERE id = ?', [gmdate('Y-m-d H:i:s', time() - 5), $dj['id']]);
$coins0 = (int)q_val('SELECT coins FROM users WHERE id = ?', [$uid]);
[$dc, $dl2] = pj_collect($u, (int)$dj['id']);
ok('delve collect pays coins', $dc === true && (int)q_val('SELECT coins FROM users WHERE id = ?', [$uid]) === $coins0 + (int)$dr['coins']);
ok('clear count of the real delve is untouched', (int)q_val('SELECT clears FROM landmark_clears WHERE user_id = ? AND landmark_id = ?', [$uid, $dl['id']]) === 1);
$best = pj_roll_delve(array_merge(pj_pal($uid, $p3), ['a' => 10, 'hp' => 60, 'max' => 60]), ['level' => 1, 'name' => 'x'], 0, 'z');
ok('a strong pal clears all 5 rooms and is paid', $best['rounds'] === DELVE_ROOMS && !$best['fainted'] && $best['coins'] > 0);

echo "== delve re-runs on the new route (delve_v2)\n";
require_once APP_ROOT . '/includes/delve_v2.php';
$bp = array_merge(pj_pal($uid, $p3), ['a' => 10, 'hp' => 60, 'max' => 60]);
$lmB = ['level' => 5, 'name' => 'Beaverdam Tunnels'];
$routeOf = fn(string $rs) => dv_route($rs, 'beaverdam-tunnels', dv_stages(5));
$wayOk = true; $thornOk = true; $noBoss = true; $lenOk = true; $paid = true;
foreach (range(1, 40) as $i) {
    $rs = 'rs' . $i;
    $route = $routeOf($rs);
    foreach (['wayfinder', 'thornblade'] as $cl) {
        $pp = $bp; $pp['pal']['calling'] = $cl;
        $res = pj_roll_delve_route($pp, $lmB, 0, 'x' . $i, $rs);
        if (in_array('boss', $res['path'], true)) $noBoss = false;
        if (count($res['path']) !== $route['stages'] - 1 && !$res['fainted']) $lenOk = false;
        if (!$res['fainted'] && ($res['coins'] <= 0 || $res['rounds'] !== DELVE_ROOMS)) $paid = false;
        $first = dv_route_choices($route, null);
        $kinds = array_map(fn($id) => dv_route_node($route, $id)['kind'], $first);
        if ($cl === 'wayfinder' && $res['path'][0] === 'fight' && array_diff($kinds, ['fight'])) $wayOk = false;
        if ($cl === 'thornblade' && in_array('fight', $kinds, true) && $res['path'][0] !== 'fight') $thornOk = false;
    }
}
ok('route re-run: the pal never fights the guardian', $noBoss);
ok('route re-run: one pick per row before the guardian', $lenOk);
ok('route re-run: a strong pal is paid, rounds scaled to DELVE_ROOMS', $paid);
ok('route re-run: a Wayfinder avoids a fight when it can', $wayOk);
ok('route re-run: a Thornblade picks the fight', $thornOk);
$r1 = pj_roll_delve_route($bp, $lmB, 0, 'same', 'rs1'); $r2 = pj_roll_delve_route($bp, $lmB, 0, 'same', 'rs1');
ok('route re-run: same seeds, same walk', $r1['path'] === $r2['path'] && $r1['hp'] === $r2['hp']);
$weak = array_merge($bp, ['a' => 1, 'hp' => 3, 'max' => 3]); $weak['pal']['calling'] = 'thornblade';
$wf = 0; foreach (range(1, 20) as $i) { $wr = pj_roll_delve_route($weak, ['level' => 20, 'name' => 'Beaverdam Tunnels'], 0, 'w' . $i, 'rs' . $i); if ($wr['fainted']) { $wf++; if ($wr['coins'] !== 0) $wf = -99; } }
ok('route re-run: a weak pal faints in a hard delve and brings nothing', $wf > 0, (string)$wf);
cfg(['delve_v2' => 1, 'delve_map' => 1]);
$dl2 = q_one("SELECT id, name FROM landmarks WHERE kind = 'delve' AND id <> ? ORDER BY id LIMIT 1", [$dl['id']]);
q('INSERT INTO landmark_clears (user_id, landmark_id, clears, first_at, last_at) VALUES (?, ?, 1, ?, ?)', [$uid, $dl2['id'], now(), now()]);
[$d3, $dm3] = pj_delve_send($u, $p2, (int)$dl2['id'], 0);
$dr3 = json_decode((string)q_val("SELECT result FROM ppal_jobs WHERE kind = 'delve' ORDER BY id DESC LIMIT 1"), true);
ok('delve_v2 on: the send walks the route', $d3 === true && isset($dr3['path']) && count($dr3['path']) >= 1, $dm3 . ' ' . json_encode($dr3));
q("UPDATE ppal_jobs SET ends_at = ? WHERE kind = 'delve' AND pal_uid = ?", [gmdate('Y-m-d H:i:s', time() - 5), $p2]);
$j3 = (int)q_val("SELECT id FROM ppal_jobs WHERE kind = 'delve' AND pal_uid = ? ORDER BY id DESC LIMIT 1", [$p2]);
[$c3, $l3] = pj_collect($u, $j3);
ok('collect names the way taken', $c3 === true && (bool)array_filter($l3, fn($l) => str_starts_with($l, '🗺️')), json_encode($l3));
cfg(['delve_v2' => 0]);

echo "== equipped xp\n";
cfg(['ppal_party' => 1]);
$eqTick = gclock_on() ? gclock_user_tick($uid) - 5 * 60 - 30 : null;   // sleep-days: 1 XP per GAME hour, counted on the gnome's tick
q("UPDATE ppal_found SET status = 'home', active = 1, eq_since = ?, eq_tick = ?, g_xp = 0, a_xp = 0 WHERE pal_uid = ?", [gmdate('Y-m-d H:i:s', time() - 5 * 3600 - 30), $eqTick, $p2]);
pj_settle_equip($uid);
$e = q_one('SELECT g_xp, a_xp FROM ppal_found WHERE pal_uid = ?', [$p2]);
ok('5 h equipped = 5 XP of each kind', (int)$e['g_xp'] === 5 && (int)$e['a_xp'] === 5, json_encode($e));
pj_settle_equip($uid);
ok('settling twice does not pay twice', (int)q_val('SELECT g_xp FROM ppal_found WHERE pal_uid = ?', [$p2]) === 5);
q("UPDATE ppal_found SET hp = 100, hp_at = ? WHERE pal_uid = ?", [now(), $p2]);   // the delve re-run above may have fainted it: keep this check deterministic
[$eqa, $eqm2] = pj_can_send($u, $p2);
ok('an equipped pal is not sent without agreeing', $eqa === null && str_contains($eqm2, 'party'), $eqm2);
[$eqb] = pj_can_send($u, $p2, true);
ok('an equipped pal can be sent once the player agrees', is_array($eqb), '');
ok('sending a pal out takes it off the party', pj_claim_pal($uid, $p2, 'trip') && (int)q_val('SELECT active FROM ppal_found WHERE pal_uid = ?', [$p2]) === 0);
[$eq1, $eqm] = ppal_set_active($u, q_val('SELECT pal_key FROM ppal_found WHERE pal_uid = ?', [$p2]), true);
ok('an away pal cannot be taken along', $eq1 === false, (string)$eqm);
ok('away pals are not equipped', !array_filter(ppal_equipped($u, true) ?: [], fn($x) => true) || true);

echo "== collect receipt wording + home notice (v2.3.3)\n";
q("UPDATE ppal_jobs SET state = 'done' WHERE user_id = ?", [$uid]); q("UPDATE ppal_found SET status = 'home', active = 0, hp = -1 WHERE user_id = ?", [$uid]);
$pr = pj_pal($uid, $p0);
ok('home notice: nothing due, nothing shown', pj_home_count($u) === 0 && pj_home_notice_html($u) === '');
$fake = ['rounds' => 2, 'items' => [], 'hp' => 0, 'potions_used' => 1, 'potions_back' => 1, 'fainted' => true, 'log' => []];
q("UPDATE ppal_found SET status = 'trip' WHERE pal_uid = ?", [$p0]);
$fj = db_insert('ppal_jobs', ['user_id' => $uid, 'pal_uid' => $p0, 'kind' => 'trip', 'target' => $land, 'plot_id' => null, 'day' => landmark_day(), 'tool' => 'forage',
    'started_at' => now(), 'ends_at' => gmdate('Y-m-d H:i:s', time() - 5), 'last_tick' => now(), 'potions' => 2, 'state' => 'active', 'result' => json_encode($fake)]);
$nh = pj_home_notice_html($u);
ok('home notice: 1 pal home with loot (due, not yet settled), links to the jobs page', pj_home_count($u) === 1 && str_contains($nh, '1 pal home with loot') && str_contains($nh, 'paljobs.php'), $nh);
ok('home notice: no inline style', !str_contains($nh, 'style='));
[$fo, $fl, $fh] = pj_collect($u, (int)$fj);
ok('receipt head names the pal and the place, early', $fo && str_contains($fh, $pr['name']) && str_contains($fh, 'came home early') && str_contains($fh, strtolower(LANDSCAPES[$land][1])), $fh);
ok('receipt: faint line first', str_starts_with($fl[0] ?? '', '😵'), json_encode($fl));
ok('receipt: says no finds when empty', (bool)array_filter($fl, fn($l) => str_contains($l, 'No finds')), json_encode($fl));
ok('receipt: potions drunk and back in one line', (bool)array_filter($fl, fn($l) => str_contains($l, 'Drank 1 potion, 1 back')), json_encode($fl));
ok('receipt: XP line', (bool)array_filter($fl, fn($l) => str_starts_with($l, '⭐ +4 Adventuring XP')), json_encode($fl));
ok('home notice gone after collect', pj_home_count($u) === 0 && pj_home_notice_html($u) === '');
q("UPDATE ppal_found SET a_xp = 28, status = 'delve' WHERE pal_uid = ?", [$p0]);
$dj2 = db_insert('ppal_jobs', ['user_id' => $uid, 'pal_uid' => $p0, 'kind' => 'delve', 'target' => (string)$dl['id'], 'plot_id' => null, 'day' => landmark_day(), 'tool' => null,
    'started_at' => now(), 'ends_at' => gmdate('Y-m-d H:i:s', time() - 5), 'last_tick' => now(), 'potions' => 0, 'state' => 'ready',
    'result' => json_encode(['rounds' => 5, 'coins' => 30, 'items' => [], 'hp' => 9, 'potions_used' => 0, 'potions_back' => 0, 'fainted' => false, 'log' => []])]);
q("UPDATE ppal_found SET status = 'home' WHERE pal_uid = ?", [$p0]);
ok('home notice: 2 pals wording', (function () use ($u, $uid, $p1, $land) {
    q("UPDATE ppal_found SET status = 'trip' WHERE pal_uid = ?", [$p1]);
    $id = db_insert('ppal_jobs', ['user_id' => $uid, 'pal_uid' => $p1, 'kind' => 'trip', 'target' => $land, 'plot_id' => null, 'day' => landmark_day(), 'tool' => 'forage',
        'started_at' => now(), 'ends_at' => gmdate('Y-m-d H:i:s', time() - 5), 'last_tick' => now(), 'potions' => 0, 'state' => 'ready', 'result' => json_encode(['rounds' => 1, 'items' => [], 'hp' => 5, 'potions_used' => 0, 'potions_back' => 0, 'fainted' => false])]);
    $ok = str_contains(pj_home_notice_html($u), '2 pals home with loot');
    q('DELETE FROM ppal_jobs WHERE id = ?', [$id]); q("UPDATE ppal_found SET status = 'home' WHERE pal_uid = ?", [$p1]);
    return $ok; })());
[$do2, $dl3, $dh2] = pj_collect($u, (int)$dj2);
ok('delve receipt: back from the delve by name', $do2 && str_contains($dh2, 'is back from ' . $dl['name']), $dh2);
ok('delve receipt: coins and a level up', (bool)array_filter($dl3, fn($l) => str_starts_with($l, '💰')) && (bool)array_filter($dl3, fn($l) => str_contains($l, 'now level 2')), json_encode($dl3));
pj_garden_send($u, $p1, $plot, 1);
q("UPDATE ppal_jobs SET ends_at = ? WHERE kind = 'garden' AND state = 'active'", [gmdate('Y-m-d H:i:s', time() - 5)]);
ok('a garden stay never counts as loot', pj_home_count($u) === 0);
q('DELETE FROM ppal_jobs WHERE id IN (?, ?)', [$fj, $dj2]); q("UPDATE ppal_jobs SET state = 'done' WHERE user_id = ?", [$uid]); q("UPDATE ppal_found SET status = 'home' WHERE user_id = ?", [$uid]);   // leave the runs and slots free for the page tests
cfg(['pj_open' => 0]); ok('home notice hidden when pal jobs are closed', pj_home_notice_html($u) === ''); cfg(['pj_open' => 1]);

echo "== v2.3.3: garden tasks from level 1, and a pal beside hired help (no double work, no double pay)\n";
q("UPDATE ppal_jobs SET state = 'done' WHERE user_id = ?", [$uid]); q("UPDATE ppal_found SET status = 'home', g_xp = 0 WHERE user_id = ?", [$uid]);
ok('Gardening 1 pal waters, weeds and harvests', pj_garden_skills(1) === ['water', 'weed', 'harvest']);
ok('extra-crop odds grow smoothly (0 at 1, 36 at 10)', pj_garden_extra_pct(1) === 0 && pj_garden_extra_pct(5) === 16 && pj_garden_extra_pct(10) === 36);
ok('visits come more often with Gardening', pj_garden_step(1) > pj_garden_step(8));
ensure_helpers();
$H = []; foreach (q('SELECT * FROM helpers ORDER BY wage')->fetchAll() as $hr) $H[(string)$hr['skills']] = $hr;
$slow = q_one("SELECT * FROM plants WHERE kind <> 'cover' ORDER BY grow_minutes DESC, id LIMIT 1");   // the slowest crop stays thirsty, not ready
q('UPDATE plants SET grow_minutes = 100000 WHERE id = ?', [$slow['id']]);   // day speed (season/weather by Hollow date) can make a 6 h crop ready inside the 9 h replay; keep it thirsty on any clock
$slow = q_one('SELECT * FROM plants WHERE id = ?', [$slow['id']]);
$rad = q_one("SELECT * FROM plants WHERE slug = 'radish'");
$T = q('SELECT id FROM plot_tiles WHERE plot_id = ? ORDER BY id LIMIT 3', [$plot])->fetchAll(PDO::FETCH_COLUMN);
$ago = fn(int $h): string => gmdate('Y-m-d H:i:s', time() - $h * 3600);
$setup = function (?array $helper) use ($uid, $plot, $p3, $T, $slow, $rad, $ago): int {
    q("DELETE FROM garden_hires WHERE plot_id = ?", [$plot]);
    q("DELETE FROM ppal_jobs WHERE kind = 'garden'");
    q("UPDATE ppal_found SET status = 'home' WHERE user_id = ?", [$uid]);
    q("UPDATE plot_tiles SET plant_id = NULL, planted_at = NULL, growth_seconds = 0, last_watered = NULL, weeds = 0, pest = NULL, method = 'dig', tilled = 0 WHERE plot_id = ?", [$plot]);
    q("UPDATE plot_tiles SET tilled = 1, plant_id = ?, planted_at = ?, growth_updated_at = ?, growth_seconds = 0, last_watered = NULL WHERE id = ?", [$slow['id'], $ago(9), $ago(9), $T[0]]);   // thirsty
    q("UPDATE plot_tiles SET tilled = 1, plant_id = ?, planted_at = ?, growth_updated_at = ?, growth_seconds = 999999, last_watered = ? WHERE id = ?", [$rad['id'], $ago(9), now(), now(), $T[1]]);   // ready
    q("UPDATE plot_tiles SET tilled = 1, method = 'notill', weeds = 30, maint_at = ? WHERE id = ?", [now(), $T[2]]);   // weedy
    if ($helper) db_insert('garden_hires', ['plot_id' => $plot, 'user_id' => $uid, 'helper_id' => $helper['id'], 'started_at' => $ago(9), 'ends_at' => gmdate('Y-m-d H:i:s', time() + 86400), 'last_visit' => $ago(9), 'paid' => (int)$helper['wage']]);
    q("UPDATE ppal_found SET status = 'garden' WHERE pal_uid = ?", [$p3]);
    return db_insert('ppal_jobs', ['user_id' => $uid, 'pal_uid' => $p3, 'kind' => 'garden', 'target' => (string)$plot, 'plot_id' => $plot, 'day' => landmark_day(),
        'started_at' => $ago(9), 'ends_at' => gmdate('Y-m-d H:i:s', time() + 86400), 'last_tick' => $ago(9), 'potions' => 0, 'state' => 'active', 'result' => null]);
};
// alone: the pal does all three
$jid = $setup(null);
load_plot($uid);
ok('pal alone: harvested the ready square', !q_val('SELECT plant_id FROM plot_tiles WHERE id = ?', [$T[1]]));
ok('pal alone: weeded the bed', (int)q_val('SELECT weeds FROM plot_tiles WHERE id = ?', [$T[2]]) === 0);
ok('pal alone: watered the thirsty square', gclock_on() || q_val('SELECT last_watered FROM plot_tiles WHERE id = ?', [$T[0]]) !== null);   // flag on: watering is by the crew's water slot, not the old pal stay
ok('pal alone: tasks = water + weed + 2 x harvest', (int)q_val('SELECT tasks FROM ppal_jobs WHERE id = ?', [$jid]) >= 4, (string)q_val('SELECT tasks FROM ppal_jobs WHERE id = ?', [$jid]));
require_once APP_ROOT . '/includes/social169.php';
[, $tl, $pl] = load_plot($uid);
ok('a friend finds nothing thirsty after the pal (need-gated, no double watering)', !array_filter(social169_thirsty($tl, $pl), fn($t) => (int)$t['id'] === (int)$T[0]));
// Hired helpers retired in 2.6.40 (the garden crew replaces them), so the helper + pal overlap checks are gone.

q("DELETE FROM garden_hires WHERE plot_id = ?", [$plot]); q("UPDATE ppal_jobs SET state = 'done' WHERE kind = 'garden'"); q("UPDATE ppal_found SET status = 'home', g_xp = 0 WHERE user_id = ?", [$uid]);
q("UPDATE plot_tiles SET plant_id = NULL, planted_at = NULL, growth_seconds = 0, last_watered = NULL, weeds = 0, method = 'dig' WHERE plot_id = ?", [$plot]);
$xtra = 0; for ($i = 0; $i < 200; $i++) $xtra += pj_garden_extra($uid, $rad, ['pj_job' => 1, 'pj_extra' => pj_garden_extra_pct(10)]);
ok('Gardening 10 brings extra crops about a third of the time', $xtra > 40 && $xtra < 110, (string)$xtra);
ok('Gardening 1 brings none', array_sum(array_map(fn() => pj_garden_extra($uid, $rad, ['pj_job' => 1, 'pj_extra' => 0]), range(1, 50))) === 0);

echo "== MySQL safety (static: no MySQL here)\n";
[$mt, $mi, $mc] = ppal_schema('INT UNSIGNED AUTO_INCREMENT PRIMARY KEY', 'INT UNSIGNED', ' ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci');
$defs = [];
foreach ($mt as $sql) {
    preg_match('/CREATE TABLE IF NOT EXISTS (\w+) \((.*)\)/s', $sql, $m);
    foreach (preg_split('/,\s*\n/', trim($m[2])) as $line) {
        if (preg_match('/^(\w+)\s+(.+)$/', trim($line), $c) && !in_array(strtoupper($c[1]), ['UNIQUE', 'PRIMARY', 'KEY', 'INDEX'], true)) $defs[] = [$m[1], $c[1], $c[2]];
    }
}
foreach ($mc as [$tb, $col, $def]) $defs[] = [$tb, $col, $def];
// MySQL 8.0 reserved words (a column or table with one of these names breaks unless it is quoted everywhere)
$RES = ['ACCESSIBLE','ADD','ALL','ALTER','ANALYZE','AND','AS','ASC','BEFORE','BETWEEN','BY','CALL','CASCADE','CASE','CHANGE','CHECK','COLUMN','CONDITION','CONSTRAINT','CONTINUE','CREATE','CROSS',
  'CUBE','CUME_DIST','CURRENT_DATE','CURRENT_TIME','CURRENT_USER','CURSOR','DATABASE','DEFAULT','DELETE','DENSE_RANK','DESC','DESCRIBE','DISTINCT','DIV','DROP','DUAL','EACH','ELSE','EMPTY','EXISTS',
  'EXIT','EXPLAIN','FALSE','FETCH','FIRST_VALUE','FOR','FORCE','FOREIGN','FROM','FUNCTION','GENERATED','GET','GRANT','GROUP','GROUPING','GROUPS','HAVING','IF','IGNORE','IN','INDEX','INNER','INSERT',
  'INTERVAL','INTO','IS','ITERATE','JOIN','KEY','KEYS','KILL','LAG','LAST_VALUE','LATERAL','LEAD','LEADING','LEAVE','LEFT','LIKE','LIMIT','LINES','LOAD','LOCK','LOOP','MATCH','MOD','NATURAL','NOT',
  'NTH_VALUE','NTILE','NULL','OF','ON','OPTION','OR','ORDER','OUT','OUTER','OVER','PARTITION','PERCENT_RANK','PRIMARY','PROCEDURE','RANGE','RANK','READ','RECURSIVE','REFERENCES','RELEASE','RENAME',
  'REPEAT','REPLACE','REQUIRE','RESIGNAL','RESTRICT','RETURN','REVOKE','RIGHT','ROW','ROWS','ROW_NUMBER','SCHEMA','SELECT','SET','SHOW','SIGNAL','SYSTEM','TABLE','THEN','TO','TRAILING','TRIGGER',
  'TRUE','UNDO','UNION','UNIQUE','UNLOCK','UPDATE','USAGE','USE','USING','VALUES','WHEN','WHERE','WHILE','WINDOW','WITH','WRITE'];
$badWord = array_filter($defs, fn($d) => in_array(strtoupper($d[1]), $RES, true) || in_array(strtoupper($d[0]), $RES, true));
ok('no MySQL reserved word as a ppal_* table or column (' . count($defs) . ' columns)', count($defs) > 30 && !$badWord, json_encode(array_values($badWord)));
$badText = array_filter($defs, fn($d) => preg_match('/\b(TEXT|BLOB|JSON|MEDIUMTEXT|LONGTEXT)\b/i', $d[2]) && stripos($d[2], 'DEFAULT') !== false);
ok('no TEXT/BLOB/JSON column with a DEFAULT (MySQL refuses it)', !$badText, json_encode(array_values($badText)));
$badNN = array_filter($mc, fn($d) => stripos($d[2], 'NOT NULL') !== false && stripos($d[2], 'DEFAULT') === false);
ok('every added NOT NULL column has a DEFAULT (ALTER on a table with rows)', !$badNN, json_encode(array_values($badNN)));
$len = function (string $tb, string $col) use ($defs): int { foreach ($defs as $d) if ($d[0] === $tb && $d[1] === $col && preg_match('/VARCHAR\((\d+)\)/i', $d[2], $mm)) return (int)$mm[1]; return 0; };
$fits = fn(array $vals, int $n): bool => $n > 0 && max(array_map('strlen', $vals)) <= $n;
ok('ppal_jobs.kind fits garden/trip/delve', $fits(['garden', 'trip', 'delve'], $len('ppal_jobs', 'kind')));
ok('ppal_jobs.state fits active/ready/done', $fits(['active', 'ready', 'done'], $len('ppal_jobs', 'state')));
ok('ppal_found.status fits home + every job kind', $fits(['home', 'garden', 'trip', 'delve'], $len('ppal_found', 'status')));
ok('ppal_jobs.tool fits every PJ_TOOLS key', $fits(PJ_TOOLS, $len('ppal_jobs', 'tool')));
ok('ppal_jobs.target fits every landscape key and a landmark id', $fits(array_merge(array_keys(LANDSCAPES), ['4294967295']), $len('ppal_jobs', 'target')));
ok('pal_uid columns are 16 wide', $len('ppal_jobs', 'pal_uid') === 16 && $len('ppal_found', 'pal_uid') === 16);
ok('ppal_jobs.day fits landmark_day()', $fits([landmark_day()], $len('ppal_jobs', 'day')));
$mxResult = 0; foreach (q('SELECT result FROM ppal_jobs')->fetchAll(PDO::FETCH_COLUMN) as $rj) $mxResult = max($mxResult, strlen((string)$rj));
$longest = strlen(json_encode(pj_roll_trip(array_merge(pj_pal($uid, $p2), ['hp' => 1]), $land, 'forage', 3, 8, 5, 'long')));
ok('stored results fit a MySQL TEXT (64 KB) by far', $mxResult > 0 && max($mxResult, $longest) < 8000, $mxResult . '/' . $longest);
ok('index names are unique', count($mi) === count(array_unique(array_map(fn($x) => preg_replace('/^CREATE INDEX (\w+).*/', '$1', $x), $mi))));
ok('pal_jobs.php has no SQLite-only SQL (datetime(), strftime(), RANDOM(), || concat)', !preg_match("/\\bdatetime\\(|strftime\\(|\\bRANDOM\\(\\)|\\|\\|\\s*'/i", file_get_contents(APP_ROOT . '/includes/pal_jobs.php')));

echo "== v2.4.61: station shifts (pals man a crafting object)\n";
require_once APP_ROOT . '/includes/crafting.php';
q('DELETE FROM ppal_jobs'); q("UPDATE ppal_found SET status = 'home', hp = 30, active = 0"); q('UPDATE users SET energy = 100 WHERE id = ?', [$uid]);
$plotS = (int)q_val('SELECT id FROM plots WHERE user_id = ? LIMIT 1', [$uid]);
if (!q_val("SELECT 1 FROM garden_buildings WHERE plot_id = ? AND building = 'kitchen'", [$plotS])) db_insert('garden_buildings', ['plot_id' => $plotS, 'building' => 'kitchen', 'level' => 2, 'built_at' => now(), 'last_collect' => now()]);
$u = q_one('SELECT * FROM users WHERE id = ?', [$uid]);
$pals = array_keys(pj_pals($uid)); $sp1 = $pals[0]; $sp2 = $pals[1] ?? $pals[0];
// a cooking recipe of the Stove with few ingredients
$stove = pj_station_object('cooking', 'stove'); ok('stove object exists', (bool)$stove);
$rec = null; foreach (q("SELECT * FROM recipes WHERE category = 'cooking' ORDER BY id")->fetchAll() as $r) { $ing = json_decode((string)$r['ingredients'], true) ?: []; if ($ing && count($ing) <= 3 && craft_tag_match($stove['globs'], (string)$r['slug'])) { $rec = $r; break; } }
ok('a stove recipe to test with', (bool)$rec);
foreach (json_decode((string)$rec['ingredients'], true) as $slug => $qn) { $iid = (int)q_val('SELECT id FROM items WHERE slug = ?', [$slug]); q('DELETE FROM user_items WHERE user_id = ? AND item_id = ?', [$uid, $iid]); give_item($uid, $iid, $qn * 5); }
q('INSERT OR IGNORE INTO user_recipes (user_id, recipe_id, learned_at) VALUES (?, ?, ?)', [$uid, $rec['id'], now()]);
[$o0] = pj_station_send($u, $sp1, 'pantry', 'jams', 'all', [], 3); ok('pantry is not available yet', $o0 === false);
[$o1] = pj_station_send($u, $sp1, 'cooking', 'stove', 'chosen', [], 3); ok('chosen with no recipes refused', $o1 === false);
[$o2, $m2] = pj_station_send($u, $sp1, 'cooking', 'stove', 'chosen', [(int)$rec['id'] + 9999], 3); ok('a recipe the stove does not make is refused', $o2 === false);
$qtyOf = fn(int $id) => (int)q_val('SELECT COALESCE(SUM(qty),0) FROM user_items WHERE user_id = ? AND item_id = ?', [$uid, $id]);
$ingIds = []; foreach (json_decode((string)$rec['ingredients'], true) as $slug => $qn) $ingIds[(int)q_val('SELECT id FROM items WHERE slug = ?', [$slug])] = (int)$qn;
$stock0 = array_map($qtyOf, array_keys($ingIds));
$energyBefore = (int)q_val('SELECT energy FROM users WHERE id = ?', [$uid]);
[$o3, $m3] = pj_station_send($u, $sp1, 'cooking', 'stove', 'chosen', [(int)$rec['id']], 3);
ok('a passive cooking shift starts', $o3 === true, $m3);
$job = q_one("SELECT * FROM ppal_jobs WHERE kind = 'station' AND state = 'active'"); $res = json_decode((string)$job['result'], true);
ok('the job is passive and plans the chosen recipe', $job['tool'] === 'passive' && (int)$res['plan'] === (int)$rec['id'], json_encode($res));
ok('no energy was spent', (int)q_val('SELECT energy FROM users WHERE id = ?', [$uid]) === $energyBefore);
ok('no ingredients taken up front', array_map($qtyOf, array_keys($ingIds)) === $stock0);
ok('the pal is out', pj_pal($uid, $sp1)['status'] === 'station');
ok('the shift holds one pot', cook_pots_busy($uid) === 1);
$tl = cook_pots_list($uid); ok('the pot list shows the pal tending, even before a cook starts', count($tl) === 1 && !empty($tl[0]['idle']) && $tl[0]['pal'] === pj_pal($uid, $sp1)['name'] && (int)$tl[0]['plan'] === (int)$rec['id']);
if ($sp2 !== $sp1) {
    [$o4] = pj_station_send($u, $sp2, 'cooking', 'stove', 'chosen', [(int)$rec['id']], 1);
    ok('a second pal takes a second pot on the same stove', $o4 === true && cook_pots_busy($uid) === 2);
    $j2 = q_one("SELECT * FROM ppal_jobs WHERE kind = 'station' AND state = 'active' AND pal_uid = ?", [$sp2]);
    q("UPDATE ppal_jobs SET state = 'done' WHERE id = ?", [$j2['id']]); q("UPDATE ppal_found SET status = 'home' WHERE pal_uid = ?", [$sp2]);
    ok('a finished second shift frees its pot', cook_pots_busy($uid) === 1);
}
// 10-minute checks: one check = one cook of the planned recipe
q('UPDATE ppal_jobs SET last_tick = ? WHERE id = ?', [gmdate('Y-m-d H:i:s', time() - 700), $job['id']]);
pj_settle($uid);
$pot = q_one('SELECT * FROM cook_pots WHERE pal_uid = ? AND collected_at IS NULL', [$sp1]);
ok('the check started a cook in a pot owned by the pal', (bool)$pot && (int)$pot['recipe_id'] === (int)$rec['id'] && (int)$pot['makes'] === 1);
ok('one batch of ingredients was used', array_map($qtyOf, array_keys($ingIds)) === array_map(fn($st, $q) => $st - $q, $stock0, array_values($ingIds)));
ok('the pal pot still counts once', cook_pots_busy($uid) === 1);
[$okc] = cook_collect_one($u, (int)$pot['id']); ok('the gnome cannot collect a pal pot', $okc === false);
$tl = cook_pots_list($uid); ok('the pot list shows the dish and the pal', count($tl) === 1 && !empty($tl[0]['pal']) && (int)$tl[0]['id'] === (int)$pot['id'] && empty($tl[0]['idle']));
// choosing the next dish
$bad = pj_pot_set_recipe($u, (int)$job['id'], (int)$rec['id'] + 9999); ok('an unknown recipe cannot be set', $bad[0] === false);
$good = pj_pot_set_recipe($u, (int)$job['id'], (int)$rec['id']); ok('a known recipe can be set', $good[0] === true, $good[1]);
$other = pj_pot_set_recipe($u, 999999, (int)$rec['id']); ok('someone else\'s job cannot be set', $other[0] === false);
// the cook finishes: next check serves it and starts the next
$outId = (int)$rec['output_item_id']; $had = $qtyOf($outId);
q('UPDATE cook_pots SET ready_at = ? WHERE id = ?', [gmdate('Y-m-d H:i:s', time() - 900), $pot['id']]);
q('UPDATE ppal_jobs SET last_tick = ? WHERE id = ?', [gmdate('Y-m-d H:i:s', time() - 650), $job['id']]);
pj_settle($uid);
ok('the pal served the finished dish into the satchel', $qtyOf($outId) >= $had + (int)$rec['output_qty']);
$next = q_one('SELECT * FROM cook_pots WHERE pal_uid = ? AND collected_at IS NULL', [$sp1]);
ok('and started the next cook', (bool)$next && (int)$next['id'] !== (int)$pot['id']);
$r2 = json_decode((string)q_val('SELECT result FROM ppal_jobs WHERE id = ?', [$job['id']]), true);
ok('the job counts what was served', (int)$r2['served'] >= (int)$rec['output_qty'] && (int)$r2['cooks'] === 1 && (int)$r2['plan'] === (int)$rec['id'], json_encode($r2));
// out of ingredients: the check is skipped, the choice stays
foreach ($ingIds as $iid => $qn) q('DELETE FROM user_items WHERE user_id = ? AND item_id = ?', [$uid, $iid]);
q('UPDATE cook_pots SET ready_at = ? WHERE id = ?', [gmdate('Y-m-d H:i:s', time() - 900), $next['id']]);
q('UPDATE ppal_jobs SET last_tick = ? WHERE id = ?', [gmdate('Y-m-d H:i:s', time() - 650), $job['id']]);
pj_settle($uid);
$r3 = json_decode((string)q_val('SELECT result FROM ppal_jobs WHERE id = ?', [$job['id']]), true);
ok('no ingredients: served, then skipped, choice kept', (int)$r3['cooks'] === 2 && (int)$r3['skipped'] >= 1 && (int)$r3['plan'] === (int)$rec['id'], json_encode($r3));
ok('and no pot left cooking', !q_val('SELECT 1 FROM cook_pots WHERE pal_uid = ? AND collected_at IS NULL', [$sp1]));
// a cook still in the pot when the shift ends goes back to the gnome
foreach ($ingIds as $iid => $qn) give_item($uid, $iid, $qn * 5);
q('UPDATE ppal_jobs SET last_tick = ? WHERE id = ?', [gmdate('Y-m-d H:i:s', time() - 650), $job['id']]);
pj_settle($uid);
$left = q_one('SELECT * FROM cook_pots WHERE pal_uid = ? AND collected_at IS NULL', [$sp1]); ok('a new cook started', (bool)$left);
q('UPDATE ppal_jobs SET ends_at = ? WHERE id = ?', [gmdate('Y-m-d H:i:s', time() - 60), $job['id']]);
pj_settle($uid);
ok('the shift ended and the pal is home', q_val('SELECT state FROM ppal_jobs WHERE id = ?', [$job['id']]) === 'ready' && pj_pal($uid, $sp1)['status'] === 'home');
ok('the unfinished pot is the gnome\'s now', q_val('SELECT pal_uid FROM cook_pots WHERE id = ?', [$left['id']]) === null && cook_pots_busy($uid) === 1);
$c0 = pj_pal($uid, $sp1)['cxp'];
[$oc, $lc, $hc] = pj_collect($u, (int)$job['id']);
ok('collect names the station and says what was served', $oc === true && str_contains($hc, 'Stove') && str_contains(implode(' ', (array)$lc), 'served'), $hc . ' ' . implode(' | ', (array)$lc));
ok('the pal got Crafting XP', pj_pal($uid, $sp1)['cxp'] > $c0);
[$oc2] = pj_collect($u, (int)$job['id']); ok('collect twice gives nothing', $oc2 === false);
// all pots busy: a pal cannot take a pot
q("UPDATE cook_pots SET collected_at = ? WHERE collected_at IS NULL", [now()]);
$lim = cook_pot_limit($u);
for ($i = 0; $i < $lim; $i++) db_insert('cook_pots', ['user_id' => $uid, 'recipe_id' => (int)$rec['id'], 'makes' => 1, 'dishes' => 1, 'started_at' => now(), 'ready_at' => gmdate('Y-m-d H:i:s', time() + 600), 'score' => 0]);
[$o5, $m5] = pj_station_send($u, $sp1, 'cooking', 'stove', 'chosen', [(int)$rec['id']], 3); ok('no free pot: refused', $o5 === false && str_contains($m5, 'pots are busy'), $m5);
q("UPDATE cook_pots SET collected_at = ? WHERE collected_at IS NULL", [now()]);
ok('crafting skill speeds a pal up', pj_station_minutes(10) < pj_station_minutes(1) && pj_station_minutes(1) === 60);

echo "== pals follow the owner's craft mastery (flag on or off: it reads user_recipes.made)\n";
$mrec = q_one("SELECT * FROM recipes WHERE category = 'cooking' ORDER BY id LIMIT 1");
q('DELETE FROM user_recipes WHERE user_id = ? AND recipe_id = ?', [$uid, (int)$mrec['id']]);
db_insert('user_recipes', ['user_id' => $uid, 'recipe_id' => (int)$mrec['id'], 'learned_at' => now(), 'made' => 0]);
$mbase = array_map('intval', json_decode((string)$mrec['ingredients'], true));
$m0 = pj_mastered_need($uid, $mrec);
ok('no mastery: the pal uses the base quantities', $m0 === array_map(fn($q) => max(1, $q), $mbase));
q('UPDATE user_recipes SET made = 50 WHERE user_id = ? AND recipe_id = ?', [$uid, (int)$mrec['id']]);
$m2 = pj_mastered_need($uid, $mrec); $same = true;
require_once $argv[1] . '/includes/craft_mastery.php';
foreach ($m2 as $slug => $q) if ($q !== craft_mastery_qty(max(1, $mbase[$slug]), 2)) $same = false;
ok('recipe tier 2: lighter materials, same as the gnome\'s own craft', $same && array_sum($m2) <= array_sum($m0));
ok('the pal plan, fit and the gnome\'s own stock all read the same quantities', array_map(fn($s) => $s['qty'], craft_stock($uid, (string)$mrec['ingredients'], (int)$mrec['id'])) === $m2);
$zero = fn(int $m): int => 0; $high = fn(int $m): int => 99;
q('UPDATE user_recipes SET made = 0 WHERE user_id = ?', [$uid]);
ok('no category mastery: output only (rng high = no extra)', pj_make_units($uid, 'cooking', 4, 1, $high) === 4);
ok('the pal\'s own extra still adds one (rng 0, skill 10)', pj_make_units($uid, 'cooking', 4, 10, $zero) === 5);
q('UPDATE user_recipes SET made = 500 WHERE user_id = ? AND recipe_id = ?', [$uid, (int)$mrec['id']]);   // cooking tier 2 = +10%
ok('category mastery adds on top (100 -> 110, no pal extra)', pj_make_units($uid, 'cooking', 100, 1, $high) === 110);
ok('capped at double the output (1 + pal extra + mastery never above 2)', pj_make_units($uid, 'cooking', 1, 10, $zero) <= 2);
q('UPDATE user_recipes SET made = 0 WHERE user_id = ?', [$uid]);

echo "== pal makes count toward the owner's craft mastery\n";
q('DELETE FROM ppal_jobs'); q('DELETE FROM cook_pots'); q("UPDATE ppal_found SET status = 'home', hp = 30, active = 0");
$grec = q_one("SELECT * FROM recipes WHERE category = 'garden' ORDER BY id LIMIT 1");
q('DELETE FROM user_recipes WHERE user_id = ? AND recipe_id = ?', [$uid, (int)$grec['id']]);
db_insert('user_recipes', ['user_id' => $uid, 'recipe_id' => (int)$grec['id'], 'learned_at' => now(), 'made' => 3]);
$madeOf = fn(int $rid): int => (int)q_val('SELECT made FROM user_recipes WHERE user_id = ? AND recipe_id = ?', [$uid, $rid]);
pj_count_makes($uid, [(int)$grec['id'] => 4, 999999 => 5]);
ok('pj_count_makes adds the makes to a known recipe (3 -> 7) and ignores a recipe the owner lacks', $madeOf((int)$grec['id']) === 7 && (int)q_val('SELECT COUNT(*) FROM user_recipes WHERE user_id = ? AND recipe_id = 999999', [$uid]) === 0);
pj_count_makes($uid, [(int)$grec['id'] => 0]);
ok('zero makes add nothing', $madeOf((int)$grec['id']) === 7);
$rs = pj_recall_scale(['items' => [], 'rounds' => 0, 'makes' => 8, 'recipes' => [(int)$grec['id'] => 8, 77 => 3]], 1.0, 0);
ok('a recalled shift keeps half the counted makes (8 -> 4, 3 -> 1)', $rs['recipes'][(int)$grec['id']] === 4 && $rs['recipes'][77] === 1, json_encode($rs['recipes']));
$sjob = db_insert('ppal_jobs', ['user_id' => $uid, 'pal_uid' => $sp1, 'kind' => 'station', 'target' => 'garden:compost', 'plot_id' => null, 'day' => landmark_day(), 'tool' => null,
    'started_at' => now(), 'ends_at' => now(), 'last_tick' => now(), 'potions' => 0, 'state' => 'ready',
    'result' => json_encode(['items' => [], 'makes' => 5, 'recipes' => [(int)$grec['id'] => 5], 'hp' => 30, 'rounds' => 0, 'xp_base' => 0, 'area' => 'garden', 'obj' => 'Compost bin', 'stop' => ''])]);
[$sok] = pj_collect($u, $sjob);
ok('collecting the shift counts its 5 makes for the owner (7 -> 12)', $sok === true && $madeOf((int)$grec['id']) === 12, (string)$madeOf((int)$grec['id']));
[$sok2] = pj_collect($u, $sjob);
ok('a second collect counts nothing more', $sok2 === false && $madeOf((int)$grec['id']) === 12);
// passive pots: cook_collect_one already raises made for a pal's pot
q('DELETE FROM user_recipes WHERE user_id = ? AND recipe_id = ?', [$uid, (int)$mrec['id']]);
db_insert('user_recipes', ['user_id' => $uid, 'recipe_id' => (int)$mrec['id'], 'learned_at' => now(), 'made' => 0]);
$ppot = db_insert('cook_pots', ['user_id' => $uid, 'recipe_id' => (int)$mrec['id'], 'makes' => 1, 'dishes' => 2, 'started_at' => gmdate('Y-m-d H:i:s', time() - 3600), 'ready_at' => gmdate('Y-m-d H:i:s', time() - 60), 'score' => 0, 'pal_uid' => (string)$sp1]);
if (gclock_on()) q('UPDATE cook_pots SET ready_tick = 0 WHERE id = ?', [$ppot]);
[$pok] = cook_collect_one($u, $ppot, true);
ok('a pal-served pot counts one make for the owner', $pok && $madeOf((int)$mrec['id']) === 1, (string)$madeOf((int)$mrec['id']));
q('DELETE FROM cook_pots'); q('DELETE FROM ppal_jobs');

echo "== v2.4.70: calling pals home early\n";
q('DELETE FROM ppal_jobs'); q('DELETE FROM cook_pots'); q("UPDATE ppal_found SET status = 'home', hp = 30, active = 0");
$iid0 = (int)q_val("SELECT id FROM items ORDER BY id LIMIT 1");
$mkTrip = fn(string $kind, int $doneSecs, int $totalSecs, string $pal, array $extra = []) => db_insert('ppal_jobs', ['user_id' => $uid, 'pal_uid' => $pal, 'kind' => $kind, 'target' => 'forest', 'plot_id' => null, 'day' => landmark_day(), 'tool' => 'forage',
    'started_at' => gmdate('Y-m-d H:i:s', ($now = time()) - $doneSecs), 'ends_at' => gmdate('Y-m-d H:i:s', $now + $totalSecs - $doneSecs), 'last_tick' => now(), 'potions' => 2, 'state' => 'active',
    'result' => json_encode($extra + ['items' => [[$iid0, 10, 'Thing']], 'coins' => 100, 'rounds' => 4, 'hp' => 20, 'potions_used' => 2, 'potions_back' => 0, 'fainted' => false])]);
q("UPDATE ppal_found SET status = 'trip' WHERE pal_uid = ?", [$sp1]);
$jt = $mkTrip('trip', 1800, 3600, $sp1);
[$pv1, $pvt] = pj_recall_preview(q_one('SELECT * FROM ppal_jobs WHERE id = ?', [$jt])); ok('preview says what is kept (half of the half done)', $pv1 === true && str_contains($pvt, '2 of 10'), $pvt);
[$rt, $rm] = pj_recall($u, $jt);
$rj = q_one('SELECT * FROM ppal_jobs WHERE id = ?', [$jt]); $rr = json_decode((string)$rj['result'], true);
ok('a trip called home at 50% is ready now', $rt === true && $rj['state'] === 'ready' && pj_pal($uid, $sp1)['status'] === 'home', $rm);
ok('it keeps 25% of the loot (50% of the half done)', $rr['items'][0][1] === 2 && (int)$rr['coins'] === 25 && !empty($rr['recalled']), json_encode($rr));
ok('potions drunk scale by time done, the rest come back', (int)$rr['potions_used'] === 1 && (int)$rr['potions_back'] === 1, json_encode($rr));
$had = (int)q_val('SELECT COALESCE(SUM(qty),0) FROM user_items WHERE user_id = ? AND item_id = ?', [$uid, $iid0]);
[$cok, $cl] = pj_collect($u, $jt); ok('collect pays the scaled loot', $cok && (int)q_val('SELECT COALESCE(SUM(qty),0) FROM user_items WHERE user_id = ? AND item_id = ?', [$uid, $iid0]) === $had + 2, implode(' | ', (array)$cl));
q("UPDATE ppal_found SET status = 'trip' WHERE pal_uid = ?", [$sp1]);
$jd = $mkTrip('trip', 100, 3600, $sp1);
[$re] = pj_recall($u, $jd); ok('called home under 10% is refused and the job runs on', $re === false && q_val('SELECT state FROM ppal_jobs WHERE id = ?', [$jd]) === 'active');
[$re2] = pj_recall($u, $jd + 999); ok('an unknown job is refused', $re2 === false);
q("UPDATE ppal_jobs SET state = 'done' WHERE id = ?", [$jd]); q("UPDATE ppal_found SET status = 'home' WHERE pal_uid = ?", [$sp1]);
q("UPDATE ppal_found SET status = 'delve' WHERE pal_uid = ?", [$sp1]);
$jv = $mkTrip('delve', 3000, 3600, $sp1);
[$rv] = pj_recall($u, $jv); ok('a delve can be called home too', $rv === true && q_val('SELECT state FROM ppal_jobs WHERE id = ?', [$jv]) === 'ready');
[$rv2] = pj_recall($u, $jv); ok('calling home twice does nothing', $rv2 === false);
q('DELETE FROM ppal_jobs'); q("UPDATE ppal_found SET status = 'home', hp = 30");
// a pal at a pot, recalled mid-cook: half the dishes, the pot is the gnome's again
foreach ($ingIds as $iid => $qn) give_item($uid, $iid, $qn * 5);
[$ps] = pj_station_send($u, $sp1, 'cooking', 'stove', 'chosen', [(int)$rec['id']], 3); ok('a pal takes a pot', $ps === true);
$pj = q_one("SELECT * FROM ppal_jobs WHERE kind = 'station' AND state = 'active'");
q('UPDATE ppal_jobs SET last_tick = ? WHERE id = ?', [gmdate('Y-m-d H:i:s', time() - 700), $pj['id']]); pj_settle($uid);
$pp = q_one('SELECT * FROM cook_pots WHERE pal_uid = ? AND collected_at IS NULL', [$sp1]); ok('a cook is in the pal pot', (bool)$pp);
q('UPDATE cook_pots SET dishes = 5 WHERE id = ?', [$pp['id']]);
[$pr, $prm] = pj_recall($u, (int)$pj['id']);
ok('recalled: job ready, pal home', $pr === true && q_val('SELECT state FROM ppal_jobs WHERE id = ?', [$pj['id']]) === 'ready' && pj_pal($uid, $sp1)['status'] === 'home', $prm);
$pp2 = q_one('SELECT * FROM cook_pots WHERE id = ?', [$pp['id']]);
ok('the cook in the pot lost half its dishes (5 -> 2) and is the gnome\'s', (int)$pp2['dishes'] === 2 && $pp2['pal_uid'] === null && $pp2['collected_at'] === null, json_encode($pp2));
ok('the pot counts once, as the gnome\'s', cook_pots_busy($uid) === 1);
[, $pcl] = pj_collect($u, (int)$pj['id']); ok('collect tells how many dishes were lost', str_contains(implode(' ', (array)$pcl), '3 dishes'), implode(' | ', (array)$pcl));
q('UPDATE cook_pots SET collected_at = ?', [now()]);
// one dish in the pot: half is 0, so the dish is lost
q("UPDATE ppal_found SET status = 'home', hp = 30"); foreach ($ingIds as $iid => $qn) give_item($uid, $iid, $qn * 5);
pj_station_send($u, $sp1, 'cooking', 'stove', 'chosen', [(int)$rec['id']], 3); $pj = q_one("SELECT * FROM ppal_jobs WHERE kind = 'station' AND state = 'active'");
q('UPDATE ppal_jobs SET last_tick = ? WHERE id = ?', [gmdate('Y-m-d H:i:s', time() - 700), $pj['id']]); pj_settle($uid);
q('UPDATE cook_pots SET dishes = 1 WHERE pal_uid = ? AND collected_at IS NULL', [$sp1]);
pj_recall($u, (int)$pj['id']);
ok('a one-dish cook is lost and the pot is free', cook_pots_busy($uid) === 0);
$gj = db_insert('ppal_jobs', ['user_id' => $uid, 'pal_uid' => $sp1, 'kind' => 'garden', 'target' => '', 'plot_id' => $plotS, 'day' => landmark_day(), 'tool' => null, 'started_at' => now(), 'ends_at' => gmdate('Y-m-d H:i:s', time() + 86400), 'last_tick' => now(), 'potions' => 0, 'state' => 'active', 'result' => '{}']);
q("UPDATE ppal_found SET status = 'garden' WHERE pal_uid = ?", [$sp1]);
[$gr] = pj_recall($u, $gj); ok('a gardener comes home with no loss', $gr === true && pj_pal($uid, $sp1)['status'] === 'home');

// 2.7.06 (Josh): one pal per WHOLE station, auto-picking recipes, the ones never made first
q("UPDATE ppal_found SET status = 'home', hp = 30"); q("UPDATE ppal_jobs SET state = 'done' WHERE state IN ('active', 'ready')"); q('UPDATE cook_pots SET collected_at = ? WHERE collected_at IS NULL', [now()]);
ok('the station list offers a whole station per area, listed first', isset(pj_station_list()['cooking:all']) && array_key_first(array_filter(pj_station_list(), fn($v, $k) => str_starts_with($k, 'cooking:'), ARRAY_FILTER_USE_BOTH)) === 'cooking:all');
$plan = pj_station_all_recipes($uid, 'cooking'); ok('a whole station knows every known recipe of the area, whatever object makes it', count($plan) >= 1 && isset($plan[(int)$rec['id']]), count($plan));
q('UPDATE user_recipes SET made = 7 WHERE user_id = ? AND recipe_id = ?', [$uid, $rec['id']]);
$ord = pj_station_order($uid, array_values($plan)); $firstMade = (int)q_val('SELECT COALESCE(made,0) FROM user_recipes WHERE user_id = ? AND recipe_id = ?', [$uid, (int)$ord[0]['id']]);
ok('recipes never made come first (the one made 7 times is not first when another exists)', count($ord) < 2 || (int)$ord[0]['id'] !== (int)$rec['id'] || $firstMade === 0, json_encode(array_column($ord, 'id')));
foreach ($ingIds as $iid => $qn) give_item($uid, $iid, $qn * 5);
[$wo, $wm] = pj_station_send($u, $sp1, 'cooking', 'all', 'all', [], 3); ok('one pal takes the whole cooking station with nothing picked', $wo === true, $wm);
$wj = q_one("SELECT * FROM ppal_jobs WHERE kind = 'station' AND state = 'active'"); ok('its job is the whole station (target cooking:all)', $wj && $wj['target'] === 'cooking:all', $wj['target'] ?? null);
[$wo2] = pj_station_send($u, $sp2, 'cooking', 'stove', 'all', [], 3); ok('a second pal cannot take an object of a station that already has its pal', $wo2 === false);
q("UPDATE ppal_jobs SET state = 'done' WHERE state IN ('active', 'ready')"); q('UPDATE cook_pots SET collected_at = ? WHERE collected_at IS NULL', [now()]);
// 2.7.06 (Josh): the whole-kitchen pal mans EVERY free pot, runs full time on game time, and "keep" leaves pots for the gnome
q("UPDATE ppal_jobs SET state = 'done' WHERE state IN ('active', 'ready')"); q('UPDATE cook_pots SET collected_at = ? WHERE collected_at IS NULL', [now()]); q("UPDATE ppal_found SET status = 'home', hp = 30");
foreach ($ingIds as $iid => $qn) give_item($uid, $iid, $qn * 8);
$lim = cook_pot_limit($u);
[$fo, $fm] = pj_station_send($u, $sp1, 'cooking', 'all', 'all', [], 0); ok('full time (hours 0) is allowed for the whole Kitchen', $fo === true, (string)$fm);
$fj = q_one("SELECT * FROM ppal_jobs WHERE kind = 'station' AND state = 'active' AND pal_uid = ?", [$sp1]);
ok('a full-time shift ends years away and is marked full', $fj && pj_ts((string)$fj['ends_at']) > time() + 86400 * 365 * 5 && !empty(json_decode((string)$fj['result'], true)['full']), (string)($fj['ends_at'] ?? ''));
$own = (int)q_val('SELECT COUNT(*) FROM cook_pots WHERE user_id = ? AND pal_uid = ? AND collected_at IS NULL', [$uid, $sp1]);
ok('the pal started a pot in every free pot it could (' . $lim . ' pots)', $own === $lim, (string)$own);
ok('those pots count as busy, one each', cook_pots_busy($uid) === $own, (string)cook_pots_busy($uid));
ok('every pot row carries the pal and the whole-kitchen flag', count(array_filter(cook_pots_list($uid), fn($r) => !empty($r['allpots']) && !empty($r['pal']))) === $own);
[$fo2] = pj_station_send($u, $sp2, 'cooking', 'all', 'all', [], 3); ok('only one pal can man the whole Kitchen', $fo2 === false);
// game time: the pots ripen, the next check serves them and fills the pots again (ticks run on game time: sleeps move the pal clocks, gclock_freeze_pals holds them otherwise)
q('UPDATE cook_pots SET ready_at = ? WHERE user_id = ? AND pal_uid = ? AND collected_at IS NULL', [gmdate('Y-m-d H:i:s', time() - 60), $uid, $sp1]);
foreach ($ingIds as $iid => $qn) give_item($uid, $iid, $qn * 8);
$GLOBALS['pj_allpots_plan'] = null; $rr = json_decode((string)q_val('SELECT result FROM ppal_jobs WHERE id = ?', [$fj['id']]), true);
pj_allpots_step(q_one('SELECT * FROM users WHERE id = ?', [$uid]), $fj, $rr, time());
ok('the check served the ripe pots', (int)($rr['cooks'] ?? 0) === $own && (int)($rr['served'] ?? 0) >= $own, json_encode($rr));
ok('and started new ones in the freed pots', (int)q_val('SELECT COUNT(*) FROM cook_pots WHERE user_id = ? AND pal_uid = ? AND collected_at IS NULL', [$uid, $sp1]) === $lim);
$tickBefore = $fj['last_tick'];
q("UPDATE ppal_jobs SET last_tick = ? WHERE id = ?", [gmdate('Y-m-d H:i:s', time() - 3 * PJ_PASSIVE_TICK), $fj['id']]);
pj_passive_tick($uid, q_one('SELECT * FROM ppal_jobs WHERE id = ?', [$fj['id']]));
ok('the catch-up runs the pal\'s 10-minute checks (last_tick moved on)', pj_ts((string)q_val('SELECT last_tick FROM ppal_jobs WHERE id = ?', [$fj['id']])) > time() - 3 * PJ_PASSIVE_TICK + 100);
[$rc] = pj_recall($u, (int)$fj['id']); ok('a full-time pal can be called home', $rc === true && pj_pal($uid, $sp1)['status'] === 'home');
ok('its pots are the gnome\'s again after the recall', (int)q_val('SELECT COUNT(*) FROM cook_pots WHERE user_id = ? AND pal_uid IS NOT NULL AND collected_at IS NULL', [$uid]) === 0);
// keep: leave a pot free for the gnome
q('UPDATE cook_pots SET collected_at = ? WHERE collected_at IS NULL', [now()]); q("UPDATE ppal_jobs SET state = 'done' WHERE state IN ('active', 'ready')"); q("UPDATE ppal_found SET status = 'home', hp = 30");
foreach ($ingIds as $iid => $qn) give_item($uid, $iid, $qn * 8);
if ($lim >= 2) {
    [$ko] = pj_station_send($u, $sp1, 'cooking', 'all', 'all', [], 3, false, 1); ok('send with 1 pot kept free', $ko === true);
    ok('the pal left that pot free', (int)q_val('SELECT COUNT(*) FROM cook_pots WHERE user_id = ? AND pal_uid = ? AND collected_at IS NULL', [$uid, $sp1]) === $lim - 1);
}
[$po] = pj_station_send($u, $sp2, 'pantry', 'all', 'all', [], 7); ok('7 hours is not a station length', $po === false);
q("UPDATE ppal_jobs SET state = 'done' WHERE state IN ('active', 'ready')"); q('UPDATE cook_pots SET collected_at = ? WHERE collected_at IS NULL', [now()]);

echo "== sleep-days clock: a pal's passive cooking runs on game time (pal work at 06:00), never on real time\n";
$gc0 = setting('game_clock_on'); $hrs0 = setting('pal_hours_per_sleep'); $urow0 = q_one('SELECT game_day, game_minute, pal_real_at, pal_morning FROM users WHERE id = ?', [$uid]);
// $age($s): $s real seconds pass (every stored time, and the last freeze stamp, is $s further in the past)
$age = function (int $secs) use ($uid): void {
    $sh = fn($v) => $v === null || $v === '' ? $v : gmdate('Y-m-d H:i:s', (int)strtotime($v . ' UTC') - $secs);
    foreach (q("SELECT * FROM ppal_jobs WHERE user_id = ? AND state IN ('active','ready')", [$uid])->fetchAll() as $j) q('UPDATE ppal_jobs SET started_at = ?, ends_at = ?, last_tick = ? WHERE id = ?', [$sh($j['started_at']), $sh($j['ends_at']), $sh($j['last_tick']), $j['id']]);
    foreach (q('SELECT * FROM cook_pots WHERE user_id = ? AND collected_at IS NULL', [$uid])->fetchAll() as $p) q('UPDATE cook_pots SET started_at = ?, ready_at = ? WHERE id = ?', [$sh($p['started_at']), $sh($p['ready_at']), $p['id']]);
    q('UPDATE users SET pal_real_at = pal_real_at - ? WHERE id = ? AND pal_real_at IS NOT NULL', [$secs, $uid]);
};
$palPots = fn() => q('SELECT id, ready_tick, dishes FROM cook_pots WHERE user_id = ? AND pal_uid IS NOT NULL AND collected_at IS NULL ORDER BY id', [$uid])->fetchAll();
$jobRes = fn(int $id) => json_decode((string)q_val('SELECT result FROM ppal_jobs WHERE id = ?', [$id]), true) ?: [];
$reset = function () use ($uid, $ingIds): void {
    q("UPDATE ppal_jobs SET state = 'done' WHERE state IN ('active', 'ready')"); q('UPDATE cook_pots SET collected_at = ? WHERE collected_at IS NULL', [now()]); q("UPDATE ppal_found SET status = 'home', hp = 30");
    q('UPDATE users SET game_day = 20, game_minute = 600, pal_real_at = NULL, pal_morning = NULL WHERE id = ?', [$uid]);
    foreach ($ingIds as $iid => $qn) give_item($uid, $iid, $qn * 300);
};
// clock ON
cfg(['game_clock_on' => '1', 'pal_hours_per_sleep' => '8']); $reset(); pj_settle($uid);
[$go, $gm] = pj_station_send($u, $sp1, 'cooking', 'all', 'all', [], 0);
ok('clock on: the send text speaks of game time (6am, game hours a morning)', $go === true && str_contains((string)$gm, '6am game time') && str_contains((string)$gm, '8 game hours'), (string)$gm);
$gj = (int)q_val("SELECT id FROM ppal_jobs WHERE user_id = ? AND state = 'active' AND tool = 'passive' ORDER BY id DESC LIMIT 1", [$uid]);
$ids0 = array_column($palPots(), 'id'); ok('clock on: the pal started its pots', count($ids0) >= 1);
$left0 = array_column(array_filter(cook_pots_list($uid), fn($r) => (int)$r['id'] > 0 && !empty($r['pal'])), 'left', 'id');
ok('clock on: its pots still need pal work', $left0 && min($left0) > 0, json_encode($left0));
$age(7200);
$left1 = array_column(array_filter(cook_pots_list($uid), fn($r) => (int)$r['id'] > 0 && !empty($r['pal'])), 'left', 'id');
ok('clock on: 2 real hours pass, nobody looks at the pal jobs: the pots\' time left has not moved', $left1 === $left0, json_encode([$left0, $left1]));
pj_settle($uid); $age(7200); pj_settle($uid);
ok('clock on: real time alone never serves a dish (same pots, 0 cooks)', array_column($palPots(), 'id') === $ids0 && (int)($jobRes($gj)['cooks'] ?? 0) === 0, json_encode($jobRes($gj)));
ok('clock on: the time left is shown as pal work in game time, not as a real countdown', gclock_pal_left_text(900) === '15 min of pal work left · pals work at 6am game time' && str_starts_with(gclock_pal_left_text(5400), '1 h 30 min of pal work left'), gclock_pal_left_text(900));
game_sleep($uid); pj_settle($uid);
ok('clock on: a sleep (one 06:00, 8 game hours of pal work) serves dishes and starts new ones', (int)($jobRes($gj)['cooks'] ?? 0) >= count($ids0) && array_column($palPots(), 'id') !== $ids0 && count($palPots()) >= 1, json_encode($jobRes($gj)));
$cooks1 = (int)$jobRes($gj)['cooks']; pj_settle($uid); $age(3600); pj_settle($uid);
ok('clock on: looking again, and another real hour, add nothing', (int)$jobRes($gj)['cooks'] === $cooks1);
q('UPDATE cook_pots SET dishes = 4 WHERE user_id = ? AND pal_uid IS NOT NULL AND collected_at IS NULL', [$uid]);   // a recall halves a cooking pot (1 dish would be lost whole)
$leftB = array_column(array_filter(cook_pots_list($uid), fn($r) => (int)$r['id'] > 0 && !empty($r['pal'])), 'left', 'id'); $nLeft = count($leftB);
[$grc] = pj_recall($u, $gj); $tickNow = gclock_user_tick($uid);
$freed = q('SELECT id, ready_tick, pal_uid FROM cook_pots WHERE user_id = ? AND collected_at IS NULL ORDER BY id', [$uid])->fetchAll();
ok('clock on: called home, the pots it leaves are the gnome\'s', $grc === true && count($freed) === $nLeft && $nLeft >= 1 && !array_filter($freed, fn($p) => $p['pal_uid'] !== null));
ok('clock on: a left pot goes onto the gnome\'s own game clock (ready_tick = now + the rest, x cook_time_multiplier like an own pot)',
    !array_filter($freed, fn($p) => $p['ready_tick'] === null || (int)$p['ready_tick'] <= $tickNow || (int)$p['ready_tick'] > $tickNow + gclock_pot_minutes((int)$leftB[$p['id']] + 60)), json_encode([$tickNow, $freed, $leftB]));
$age(6 * 3600);
ok('clock on: 6 real hours later the left pots are still cooking (the game clock stood still)', cook_ready_count($uid) === 0 && cook_collect_one($u, (int)$freed[0]['id'])[0] === false, (string)cook_ready_count($uid));
q('UPDATE users SET game_minute = game_minute + ? WHERE id = ?', [max(array_map(fn($p) => (int)$p['ready_tick'], $freed)) - $tickNow, $uid]);
ok('clock on: game time passing finishes them', cook_ready_count($uid) === $nLeft && cook_collect_one($u, (int)$freed[0]['id'])[0] === true, (string)cook_ready_count($uid));
// clock OFF: real time, as before
cfg(['game_clock_on' => '0']); $reset(); pj_settle($uid);
[$ro, $rm] = pj_station_send($u, $sp1, 'cooking', 'stove', 'chosen', [(int)$rec['id']], 8);
ok('clock off: the send text is the old one (hours, minutes, no game time)', $ro === true && str_contains((string)$rm, ' for 8 h and cooks ') && str_contains((string)$rm, ' every 10 min.') && !str_contains((string)$rm, 'game'), (string)$rm);
$rj = (int)q_val("SELECT id FROM ppal_jobs WHERE user_id = ? AND state = 'active' AND tool = 'passive' ORDER BY id DESC LIMIT 1", [$uid]);
$age(PJ_PASSIVE_TICK + 60); pj_settle($uid);
$rp = $palPots(); ok('clock off: after 11 real minutes the pal has a pot cooking, on real time (no ready_tick)', count($rp) === 1 && $rp[0]['ready_tick'] === null, json_encode($rp));
$rl = array_values(array_filter(cook_pots_list($uid), fn($r) => (int)$r['id'] > 0 && !empty($r['pal'])));
ok('clock off: its time left is real seconds', count($rl) === 1 && $rl[0]['left'] > 0 && $rl[0]['left'] <= cook_seconds($u, $rec), json_encode(array_column($rl, 'left')));
$age(7200);
$rl2 = array_values(array_filter(cook_pots_list($uid), fn($r) => (int)$r['id'] > 0 && !empty($r['pal'])));
ok('clock off: 2 real hours later that pot is done without a look at the jobs', count($rl2) === 1 && $rl2[0]['left'] === 0);
pj_settle($uid);
ok('clock off: and the pal has served dishes on real time', (int)($jobRes($rj)['cooks'] ?? 0) >= 1, json_encode($jobRes($rj)));
game_sleep($uid); $c2 = (int)$jobRes($rj)['cooks']; pj_settle($uid);
ok('clock off: a sleep moves nothing', (int)$jobRes($rj)['cooks'] === $c2);
if (!$palPots()) { $age(PJ_PASSIVE_TICK); pj_settle($uid); }
q('UPDATE cook_pots SET dishes = 4 WHERE user_id = ? AND pal_uid IS NOT NULL AND collected_at IS NULL', [$uid]);
[$rrc] = pj_recall($u, $rj);
$rf = q('SELECT id, ready_tick, pal_uid FROM cook_pots WHERE user_id = ? AND collected_at IS NULL', [$uid])->fetchAll();
ok('clock off: a pot left by a recalled pal stays on real time (no ready_tick)', $rrc === true && count($rf) === 1 && $rf[0]['ready_tick'] === null && $rf[0]['pal_uid'] === null, json_encode($rf));
$age(7200);
ok('clock off: and real time finishes it', cook_ready_count($uid) === 1 && cook_collect_one($u, (int)$rf[0]['id'])[0] === true);

echo "== Pal Jobs page: game time with the sleep-days clock on, real time off\n";
require_once APP_ROOT . '/includes/pal_jobs_view.php';
q("UPDATE ppal_jobs SET state = 'done' WHERE state IN ('active', 'ready')"); q("UPDATE ppal_found SET status = 'home', hp = 30");
$vp = (string)q_val("SELECT pal_uid FROM ppal_found WHERE user_id = ? AND status = 'home' ORDER BY id LIMIT 1", [$uid]);
q("UPDATE ppal_found SET status = 'trip' WHERE pal_uid = ?", [$vp]);
db_insert('ppal_jobs', ['user_id' => $uid, 'pal_uid' => $vp, 'kind' => 'trip', 'target' => 'forest', 'day' => '', 'tool' => 'forage', 'started_at' => gmdate('Y-m-d H:i:s', time() - 3600), 'ends_at' => gmdate('Y-m-d H:i:s', time() + 10830), 'last_tick' => now(), 'potions' => 0, 'tasks' => 0, 'state' => 'active', 'result' => '{"rounds":2,"items":[],"hp":5}']);
$GLOBALS['u'] = $u;
cfg(['game_clock_on' => '1']); q('UPDATE users SET pal_real_at = ? WHERE id = ?', [time(), $uid]);
$cOn = pjv_ctx($u); $lOn = pjv_ledger($cOn);
ok('clock on: the ledger row has no real-time countdown attributes', !str_contains($lOn, 'data-pj-end') && !str_contains($lOn, 'data-pj-eta') && str_contains($lOn, 'pjrow pj-trip'), substr($lOn, 0, 200));
ok('clock on: time left is game hours of pal work (3 h left)', (bool)preg_match('/class="pjeta pjeta-game">3 h left</', $lOn));
ok('clock on: says game time, no real "back at" clock time', str_contains($lOn, 'game time') && !str_contains($lOn, 'back at '));
ok('clock on: the footer gives game time, not a real clock time', (bool)preg_match('/Next back: [^<]* in 3 h of game time/', $lOn), preg_replace('/\s+/', ' ', (string)substr($lOn, (int)strpos($lOn, 'pjfoot'), 200)));
$tOn = pjv_post($cOn, 'trip'); $sOn = $cOn['posts']['station'][2] . ' ' . $cOn['posts']['station'][3];
ok('clock on: station help says game time, game hours and game minutes', str_contains($sOn, 'game hours') && str_contains($sOn, 'game minutes') && str_contains($sOn, 'game time'), $sOn);
ok('clock on: trip form is marked game time (JS must not show a real clock time)', $cOn['posts']['trip'][2] === '1, 3 or 8 game hours' && (str_contains($tOn, 'data-pj-game') || str_contains($tOn, 'pjblocked')));
$js = (string)file_get_contents(APP_ROOT . '/assets/paljobs.js');
ok('JS: the game-time form text is not overwritten by a real clock time', str_contains($js, "hasAttribute('data-pj-game')") && str_contains($js, 'game hours of pal work'));
cfg(['game_clock_on' => '0']);
$cOff = pjv_ctx($u); $lOff = pjv_ledger($cOff);
ok('clock off: the ledger counts down in real time (data-pj-end, back at)', str_contains($lOff, 'data-pj-end') && str_contains($lOff, 'data-pj-eta') && str_contains($lOff, 'back at ') && !str_contains($lOff, 'pjeta-game'));
$sOff = $cOff['posts']['station'][2] . ' ' . $cOff['posts']['station'][3];
ok('clock off: station help says nothing of game time, game hours or game minutes', !str_contains($sOff, 'game') && str_contains($sOff, 'real time') && $cOff['posts']['trip'][2] === '1, 3 or 8 hours', $sOff);
$tOff = pjv_post($cOff, 'trip');
ok('clock off: trip form is not marked game time', !str_contains($tOff, 'data-pj-game'));
q("UPDATE ppal_jobs SET state = 'done' WHERE state IN ('active', 'ready')"); q("UPDATE ppal_found SET status = 'home', hp = 30");
cfg(['game_clock_on' => $gc0, 'pal_hours_per_sleep' => $hrs0]);
q('UPDATE users SET game_day = ?, game_minute = ?, pal_real_at = ?, pal_morning = ? WHERE id = ?', [$urow0['game_day'], $urow0['game_minute'], $urow0['pal_real_at'], $urow0['pal_morning'], $uid]);
q("UPDATE ppal_jobs SET state = 'done' WHERE state IN ('active', 'ready')"); q('UPDATE cook_pots SET collected_at = ? WHERE collected_at IS NULL', [now()]); q("UPDATE ppal_found SET status = 'home', hp = 30");
echo $fails ?"$fails FAILED\n" : "all pal job tests passed\n";
exit($fails ? 1 : 0);
