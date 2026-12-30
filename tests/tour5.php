<?php
// The first 30 minutes of the rework (includes/tour5.php): the basket, the fixed weather, every step in order, the ways it helps a stuck gnome, the skip.
// Usage: php tests/tour5.php
require __DIR__ . '/rw_app.php';
$uid = rw_app();
$_SESSION = [];
$_SERVER['SCRIPT_NAME'] = '/tour.php';   // on any other page the next picture comes by a redirect
require_once APP_ROOT . '/includes/tour.php';
tour5_load();
$at = fn(): string => tour5_at($uid);
$u = fn(): array => q_one('SELECT * FROM users WHERE id = ?', [$uid]);
$step = fn(): int => (int)$u()['tour_step'];
$settle = function () use ($uid, $at, $step): string { tour5_settle($uid, $step()); return $at(); };
$go = fn(string $k) => q('UPDATE users SET location_id = (SELECT id FROM locations WHERE slug = ?) WHERE id = ?', [$k, $uid]);

echo "== a new gnome\n";
$have = q('SELECT i.slug, v.qty FROM user_items v JOIN items i ON i.id = v.item_id WHERE v.user_id = ? AND v.qty > 0', [$uid])->fetchAll(PDO::FETCH_KEY_PAIR);
$want = ['radish-seed' => 6, 'lettuce-seed' => 3, 'carrot-seed' => 3, 'pea-seed' => 3];
foreach ($want as $k => $n) ok("$n $k", (int)($have[$k] ?? 0) === $n, json_encode($have));
ok('one snack, and it can be eaten', (int)($have[ONBOARD_SNACK] ?? 0) === 1 && (int)q_val('SELECT edible FROM items WHERE slug = ?', [ONBOARD_SNACK]) === 1);
ok('nine kinds of thing in all: seeds, compost, snack, trowel, can, knife', count($have) === 9, json_encode($have));
q('UPDATE users SET tour_step = 1 WHERE id = ?', [$uid]);
ok('starts at the first step', $at() === 'door', $at());

echo "== the words\n";
$bad = [];
foreach (TOUR5 as $k => $s) {
    if ($s[0] === 'do') { if (count(preg_split('/\s+/', $s[1])) > 16) $bad[] = "$k is long"; foreach ($s[4] as $t) if (is_array($t) && count(preg_split('/\s+/', $t[1])) > 16) $bad[] = "$k: $t[1]"; if (json_decode(tour5_targets($k), true) === null) $bad[] = "$k targets"; }   // 16 words: Josh's own harvest line is that long and fits two rows at 740x360 and 412x915
    else { $sc = tour5_scene($uid, $k); if (!is_file(APP_ROOT . '/' . $sc['pic'])) $bad[] = "$k has no picture"; if ($sc['who'] && !is_file(APP_ROOT . '/' . $sc['who'][0])) $bad[] = "$k has no face"; $s[1] = implode(' ', $sc['say']); }
    if (preg_match('/\b(quest|hero|chosen|destiny|curse|doom|saving|fourteen)\b|—|!!/iu', $s[1])) $bad[] = "$k: banned word";
}
ok('short lines, faces, pictures, no banned words', !$bad, implode('; ', $bad));

echo "== the weather of the first days\n";
$w = []; for ($d = 0; $d < 3; $d++) $w[] = hollow_weather(null, gmdate('Y-m-d', strtotime((setting('season_epoch') ?: '2026-01-05') . ' UTC') + 86400 * $d));
ok('sun, sun, rain', $w === ['sun', 'sun', 'rain'], implode(',', $w));

echo "== step by step\n";
$poppy = (int)tour5_loc('v-na-1-1')['id']; $honey = (int)tour5_loc('v-na-1-2')['id'];
$mend = function (int $loc, string $act, int $opt) use ($u): bool { return (bool)mend_do($u(), $loc, $act, $opt)['ok']; };
tour5_press($uid, 'door'); ok('the door leads to the clearing', $at() === 'clear');
ok('...which is not done by itself', $settle() === 'clear');
ok('clear', $mend($poppy, 'work', 0) && $settle() === 'larder', $at());
tour5_press($uid, 'larder'); ok('plant', $settle() === 'plant');
$tiles = fn(string $state): array => array_values(array_map(fn($t) => $t['x'] . '-' . $t['y'], array_filter(g5_state($uid)['tiles'], fn($t) => $t['state'] === $state)));
$seed = fn(string $slug, int $n): bool => (bool)g5_tend($uid, 'plant', array_slice($tiles('ready'), 0, $n), item_id_by_slug($slug))['ok'];
$water = fn() => g5_tend($uid, 'water', []);
ok('plant all six', $seed('radish-seed', 6) && $settle() === 'water', $at());
$water(); ok('water', $settle() === 'sleep', $at());
game_sleep($uid); ok('sleep, and they are ripe', $settle() === 'harvest' && count($tiles('ripe')) === 6, $at());
g5_round($uid); ok('harvest', $settle() === 'build', $at());
$go('market-na'); ok('wandered off: the plank leads back', tour5_snag($uid, 'build') === 'lost' && tour5_link('build') === 'tour.php' && str_contains(tour5_strip($step()), 'Poppyburrow'));
ok('...and there we are', tour5_unsnag($uid, 'build') !== 'tour.php' && (int)$u()['location_id'] === $poppy && tour5_snag($uid, 'build') === '');
q('UPDATE users SET energy = 1 WHERE id = ?', [$uid]); ok('worn out: a sandwich', tour5_snag($uid, 'build') === 'tired' && tour5_unsnag($uid, 'build') !== '' && (int)$u()['energy'] === TOUR5_SANDWICH);
stop_prog_set($uid, 0, 'mend:blocks', 9, ['day' => (int)$u()['game_day']]); ok('no heavy work left: to bed', str_contains(tour5_strip($step()), 'gnome.php')); stop_prog_set($uid, 0, 'mend:blocks', 0, []);
ok('build costs nothing', $mend($poppy, 'work', 0) && $settle() === 'stock', $at());
give_item($uid, item_id_by_slug('radish'), -tour5_qty($uid, 'radish'));
q("DELETE FROM user_items WHERE user_id = ? AND item_id = ?", [$uid, item_id_by_slug('radish-seed')]);
$settle(); ok('eaten every radish? Moss finds four more', tour5_qty($uid, 'radish') === 4, (string)tour5_qty($uid, 'radish'));
ok('stock', $mend($poppy, 'bring', 3) && $settle() === 'bracken', $at());
ok('nobody comes home before the wander', !$mend($poppy, 'bring', 4));
foreach (['bracken' => 'find', 'find' => 'choice'] as $a => $b) { tour5_press($uid, $a); ok("$a, then $b", $at() === $b, $at()); }
tour5_press($uid, 'choice', 'dry'); ok('the dry way has a mushroom', $at() === 'snail' && tour5_qty($uid, 'chanterelle') === 1);
tour5_press($uid, 'snail'); $exp = active_expedition($uid);
ok('the snail is on the planks', $at() === 'fight' && str_contains((string)($exp['encounter'] ?? ''), '"creature"'));
q("UPDATE expeditions SET status = 'done', encounter = NULL WHERE id = ?", [(int)$exp['id']]);
ok('lost it? It is still there', $settle() === 'fight' && tour5_press($uid, 'fight') === 'adventure.php' && !empty(active_expedition($uid)['encounter']));
rwh_fight_won__tour([], $uid, ['slug' => TOUR5_SNAIL], true); ok('calm', $settle() === 'after', $at());
tour5_press($uid, 'after'); tour5_press($uid, 'hatchet');
ok('Bracken is home and the hatchet is yours', $at() === 'home' && tour5_qty($uid, 'hatchet') === 1 && in_array('home', tour5_mended($uid, 'v-na-1-1'), true) && !active_expedition($uid), $at());
give_item($uid, item_id_by_slug('radish'), 2);
tour5_press($uid, 'home'); tour5_press($uid, 'chair'); ok('to the shop', $at() === 'sell', $at());
q('UPDATE users SET coins = coins + 4 WHERE id = ?', [$uid]); ok('sold; the peas are in the basket already', $settle() === 'onion', $at());
q('UPDATE users SET coins = 3 WHERE id = ?', [$uid]); $settle(); ok('no money for an onion? Wren has one', tour5_qty($uid, 'onion-seed') === 1 && $settle() === 'rubble', $at());
$before = count($tiles('rubble')); g5_clear($uid, array_slice($tiles('rubble'), 0, 1)); ok('two beds cleared for nothing', $before - count($tiles('rubble')) === 2 && (int)$u()['coins'] === 3 && $settle() === 'plant2', $at());
$seed('pea-seed', 3); $seed('onion-seed', 1); ok('peas and onion', $settle() === 'water2', $at());
$water(); ok('watered', $settle() === 'sleep2', $at());
game_sleep($uid); ok('slept', $settle() === 'harvest2', $at());
g5_round($uid); ok('picked', $settle() === 'dark' && tour5_qty($uid, 'pea') >= 3 && tour5_qty($uid, 'onion') >= 1, $at());
// nothing stands in the way on the tour's roads
$rid = (int)q_val('SELECT id FROM routes LIMIT 1');
$put = function (array $e) use ($uid, $rid): void { q("UPDATE expeditions SET status = 'done' WHERE user_id = ? AND status = 'active'", [$uid]);
    q("INSERT INTO expeditions (user_id, from_id, to_id, route_id, steps_total, step, hp, max_hp, encounter, log, status, started_at, arrive_at) SELECT ?, a_id, b_id, id, 3, 1, 9, 9, ?, '[\"one\",\"two\"]', 'active', '2026-01-01 00:00:00', '2026-01-01 00:00:00' FROM routes WHERE id = ?", [$uid, json_encode($e), $rid]); };
$enc = fn() => q_one("SELECT encounter, log FROM expeditions WHERE user_id = ? AND status = 'active'", [$uid]);
foreach (['problem', 'choice', 'meet', 'creature'] as $t) { $put(['type' => $t, 'id' => 1]); ok("no $t on the road", tour5_shy($uid) && $enc() === ['encounter' => null, 'log' => '["one"]']); }
q("UPDATE expeditions SET status = 'done', encounter = NULL WHERE user_id = ?", [$uid]);
tour5_press($uid, 'dark'); $go('market-na'); ok('the Market', $settle() === 'clover', $at());
tour5_press($uid, 'clover'); $go('v-na-1-2'); ok('Honeybrook', $settle() === 'clear2', $at());
$r = mend_do($u(), $honey, 'work', 0);
ok('a creature sits on the rubble: a fight', $r['ok'] && $r['go'] === 'adventure.php' && $settle() === 'clear2' && !empty(active_expedition($uid)['encounter']), json_encode($r));
rw_hook('fight_won', [], $uid, ['slug' => 'x'], true);
q("UPDATE expeditions SET encounter = NULL WHERE user_id = ? AND status = 'active'", [$uid]);
mend_try_settle($uid); ok('won, and the way in is clear', $settle() === 'birch', $at());
tour5_press($uid, 'birch'); ok('three birch logs', tour5_qty($uid, 'birch-log') === 3 && $at() === 'build2', $at());
q('UPDATE users SET coins = 5 WHERE id = ?', [$uid]); $_SERVER['SCRIPT_NAME'] = '/here.php'; $settle(); $_SERVER['SCRIPT_NAME'] = '/tour.php';
ok('spent it all? The jar pays for the roof', (int)$u()['coins'] === TOUR5_ROOF && MEND_BUILD_FIXED['v-na-1-2'][1] === TOUR5_ROOF, (string)$u()['coins']);
ok('the inn: 3 logs and 80 Petals', $mend($honey, 'work', 0) && (int)$u()['coins'] === 0 && tour5_qty($uid, 'birch-log') === 0 && $settle() === 'lit', $at() . ' ' . $u()['coins']);
tour5_press($uid, 'lit'); $peas = tour5_qty($uid, 'pea'); tour5_press($uid, 'cook');
ok('soup, from your own peas', tour5_qty($uid, 'green-pea-soup') === 1 && tour5_qty($uid, 'pea') === $peas - 3 && $at() === 'eat');
q('UPDATE users SET energy = 10 WHERE id = ?', [$uid]); tour5_press($uid, 'eat');
ok('eaten, and the bar goes up', tour5_qty($uid, 'green-pea-soup') === 0 && (int)$u()['energy'] > 10 && $at() === 'page', (string)$u()['energy']);
tour5_press($uid, 'page', 'mill'); ok('150 Petals and the tour is over', (int)$u()['coins'] === 150 && $step() === 0);

rw_app_end();
