<?php
// The reworked garden (includes/garden5.php): setup, tending, sleep, soil, water, links, traits, rubble, placing, undo, pests, charm, visitors, the golden one, replanting, village flags, old forms, switch off.
//   gvtest <checkout> garden5.php
declare(strict_types=1);
require __DIR__ . '/rw_app.php';
$uid = rw_app(true, function (string $game): void {   // lamps are lit by the test: $GLOBALS['lamps']
    $f = $game . '/includes/mend.php';
    $s = (string)file_get_contents($f);
    file_put_contents($f, preg_replace('/(function mend_lamp_lit\([^)]*\)[^{]*\{)/', '$1 if (isset($GLOBALS["lamps"])) return in_array($code, $GLOBALS["lamps"], true);', $s, 1, $n));
    if ($n !== 1) { echo "FAIL no mend_lamp_lit to steer\n"; exit(1); }
    foreach (['garden_critters' => 'function biddy_here(', 'animals120' => 'function neighbour120_here('] as $f => $fn) {   // until these two ask the garden who is at the fence
        $s = (string)file_get_contents($p = $game . '/includes/' . $f . '.php');
        if (!str_contains($s, 'g5_friend_is(')) file_put_contents($p, preg_replace('/' . preg_quote($fn, '/') . '[^{]*\{/', '$0 if (g5_on()) return g5_friend_is((int)$plot["id"], ' . ($f === 'animals120' ? '$kind' : '"biddy"') . ');', $s, 1));
    }
});
require_once APP_ROOT . '/includes/gardens.php';
g5_boot();
$GLOBALS['lamps'] = [];
$pid = active_plot_id($uid);
sw('pests_on', '0');
q("UPDATE users SET energy = 200, coins = 20000 WHERE id = ?", [$uid]);

/** Change a setting now (setting() remembers them for the request). */
function sw(string $k, string $v): void { set_setting($k, $v); setting('__reload__'); g5_forget(); }
function row(string $k): array { global $pid; [$x, $y] = explode('-', $k); return q_one('SELECT * FROM plot_tiles WHERE plot_id = ? AND x = ? AND y = ?', [$pid, $x, $y]) ?: []; }
function pid(string $slug): int { return (int)q_val('SELECT id FROM plants WHERE slug = ?', [$slug]); }
function iid(string $slug): int { return (int)q_val('SELECT id FROM items WHERE slug = ?', [$slug]); }
function seed(string $slug): int { return (int)q_val('SELECT seed_item_id FROM plants WHERE slug = ?', [$slug]); }
/** Put a crop on a bed (null = nothing), other columns as given. */
function put(string $k, ?string $slug, array $more = []): void
{
    global $pid;
    [$x, $y] = explode('-', $k);
    $set = $more + ['plant_id' => $slug ? pid($slug) : null, 'planted_at' => $slug ? gclock_maint_now($pid) : null, 'tilled' => 1, 'method' => 'till', 'fertility' => 20, 'soil_life' => 20, 'soil_quality' => 0, 'harvests' => 0,
        'owed_days' => 0, 'growth_seconds' => 0, 'checkpoint' => 0, 'moisture' => 0, 'pest' => null, 'water_day' => null, 'grow_day' => gclock_plot_day($pid)];
    q('UPDATE plot_tiles SET ' . implode(' = ?, ', array_keys($set)) . ' = ? WHERE plot_id = ? AND x = ? AND y = ?', [...array_values($set), $pid, $x, $y]);
    g5_forget();
}
function ripe(string $k): void { put2($k, ['owed_days' => 99]); }
function put2(string $k, array $set): void { q('UPDATE plot_tiles SET ' . implode(' = ?, ', array_keys($set)) . ' = ? WHERE id = ?', [...array_values($set), row($k)['id']]); g5_forget(); }
function clean(): void { global $pid; foreach (g5_garden($pid)['beds'] as $k => $_) put($k, null); q("DELETE FROM garden_objects WHERE plot_id = ?", [$pid]); q('DELETE FROM garden_buildings WHERE plot_id = ?', [$pid]); g5_forget(); }
function why(string $k): array { return array_column(g5_yield(row($k)), 1, 0); }
function said(array $r): string { return implode(' | ', array_column($r['msgs'], 'text')); }
function tile(array $r, string $k): ?array { foreach ($r['tiles'] as $t) if ($t['x'] . '-' . $t['y'] === $k) return $t; return null; }
/** The next morning, for the beds: the clock moves a day, then the hook a sleep calls. */
function night(): void { global $uid; q('UPDATE users SET game_day = game_day + 1 WHERE id = ?', [$uid]); g5_forget(); rwh_slept__garden5([], $uid); }
$six = ['0-3', '1-3', '2-3', '0-4', '1-4', '2-4'];

// ---- a new garden
$r = g5_state($uid);
$count = array_count_values(array_column($r['tiles'], 'state'));
ok('a new garden: 6 ready beds, 6 under rubble', ($count['ready'] ?? 0) === 6 && ($count['rubble'] ?? 0) === 6, json_encode($count));
ok('one plot of 6 x 6, the next needs the Maplewold lamp', $r['plots'] === ['open' => 1, 'next' => ['needs' => 'Light the Maplewold lamp'], 'clear' => ['free' => true, 'petals' => 0, 'planks' => 0]], json_encode($r['plots']));
ok('every key of the contract is there', !array_diff(['ok', 'msgs', 'tiles', 'objs', 'seeds', 'energy', 'petals', 'glevel', 'harvest', 'undo', 'plots', 'charm', 'replant', 'flags'], array_keys($r)));
ok('new soil has 4 hearts', $r['tiles'][0]['hearts'] === 4);
$refs = array_count_values(array_column($r['objs'], 'ref'));
ok('the hovel, the barrow, a path of 3 and a fence of 4 with its gate stand there', ($refs['hovel'] ?? 0) === 1 && ($refs['barrow'] ?? 0) === 1 && ($refs['stepping-stones'] ?? 0) === 3 && ($refs['picket-fence'] ?? 0) === 3 && ($refs['garden-gate'] ?? 0) === 1, json_encode($refs));
ok('they give the first flower of charm', $r['charm']['flowers'] === 1);
$fixed = array_values(array_filter($r['objs'], fn($o) => $o['ref'] === 'hovel'))[0]['id'];
ok('the hovel moves, and is never put away', !g5_away($uid, (string)$fixed)['ok'] && g5_move($uid, (string)$fixed, 3, 0)['ok'] && g5_undo($uid)['ok']);
ok('nothing is paid for it', (int)q_val('SELECT coins FROM users WHERE id = ?', [$uid]) === 20000 && !has_building($pid, 'hovel'));
ok('yard_size() is 6 x 6', yard_size(q_one('SELECT * FROM plots WHERE id = ?', [$pid])) === [6, 6]);

// ---- plant, water, sleep, round
give_item($uid, seed('radish'), 20);
$e = (int)q_val('SELECT energy FROM users WHERE id = ?', [$uid]);
$have = (int)q_val('SELECT qty FROM user_items WHERE user_id = ? AND item_id = ?', [$uid, seed('radish')]);
$r = g5_tend($uid, 'plant', $six, seed('radish'));
ok('six radishes go in', $r['ok'] && count(array_filter($r['tiles'], fn($t) => $t['crop'] === 'radish')) === 6, said($r));
ok('for no energy and 6 seeds', $e === (int)q_val('SELECT energy FROM users WHERE id = ?', [$uid]) && $r['seeds'][seed('radish')] === $have - 6);
ok('a seed goes into a wet bed', !array_filter($r['tiles'], fn($t) => $t['state'] === 'dry'));
ok('nothing can be planted under rubble', !g5_tend($uid, 'plant', ['4-3'], seed('radish'))['ok']);
g5_tend($uid, 'water', []);
ok('a second watering finds nothing dry', !g5_tend($uid, 'water', [])['ok']);
night();
$r = g5_round($uid);
ok('and offers the same again, with its price in hearts', ($r['replant'] ?? null) === ['same' => ['hearts' => 5]]   /* 6 x 15 soil, 20 a heart */, json_encode($r['replant']));
ok('the Morning round harvests all six', $r['ok'] && count($r['harvest'] ?? []) === 6, said($r));
$base = intdiv((int)q_val('SELECT yield_min + yield_max FROM plants WHERE slug = ?', ['radish']), 2);
ok('each with its reasons', ($r['harvest'][0]['why'] ?? []) === [['base', $base], ['soil', 1]] && $r['harvest'][0]['n'] === $base + 1, json_encode($r['harvest'][0] ?? null));
ok('the beds stay ready', tile($r, '0-3')['state'] === 'ready' && (int)row('0-3')['fertility'] === 75, json_encode(tile($r, '0-3')));
ok('nothing to do: the round says so', !g5_round($uid)['ok']);
put('0-3', 'radish', ['fertility' => 60, 'soil_quality' => pid('radish')]); ripe('0-3'); g5_tend($uid, 'harvest', ['0-3']);
ok('same family again costs 15 soil', (int)row('0-3')['fertility'] === 45, (string)row('0-3')['fertility']);
put('0-3', 'pea', ['fertility' => 60]); ripe('0-3'); g5_tend($uid, 'harvest', ['0-3']);
ok('peas heal it by 15', (int)row('0-3')['fertility'] === 75, (string)row('0-3')['fertility']);
put('0-3', 'radish', ['fertility' => 100]); ripe('0-3');
$had = (int)q_val('SELECT qty FROM user_items WHERE user_id = ? AND item_id = ?', [$uid, seed('radish')]);
ok('5 hearts give +2', (why('0-3')['soil'] ?? 0) === 2);
g5_tend($uid, 'harvest', ['0-3']);
ok('and two seeds back', (int)q_val('SELECT qty FROM user_items WHERE user_id = ? AND item_id = ?', [$uid, seed('radish')]) === $had + 2);
$r = g5_round($uid, 'same');
ok('replant = same after the round fills the empty beds with what stood there', $r['ok'] && tile($r, '0-3')['crop'] === 'radish' && $r['replant'] === null, said($r));
put('0-3', 'radish'); ripe('0-3');
$r = g5_round($uid, 'same');
ok('round with replant = same plants it again', $r['ok'] && tile($r, '0-3')['crop'] === 'radish', said($r));

// ---- a real sleep
clean();
put('0-3', 'radish');
put('1-3', 'radish', ['water_day' => gclock_plot_day($pid)]);
$day = gclock_plot_day($pid);
rwh_slept__garden5([], $uid);
ok('the sleep hook leaves today alone', row('1-3')['owed_days'] == 0);
night();
ok('a watered bed grows overnight', (int)row('1-3')['owed_days'] === 1);
ok('a dry one waits and does not die', (int)row('0-3')['owed_days'] === (int)g5_rains($pid, $day) && row('0-3')['plant_id']);

// ---- compost
clean();
give_item($uid, iid('plain-compost'), 5);
$r = g5_tend($uid, 'compost', ['0-3'], iid('plain-compost'));
ok('compost gives 20 soil', $r['ok'] && (int)row('0-3')['fertility'] === 40, said($r));
ok('once a sleep', !g5_tend($uid, 'compost', ['0-3'], iid('plain-compost'))['ok']);
night();
ok('and again tomorrow', g5_tend($uid, 'compost', ['0-3'], 0)['ok']);

// ---- links
clean();
$pair = null;
foreach (g5_pairs() as $k => $fx) { [$a, $b] = explode('|', $k); if ($fx === '+1 crop' && pid($a) && pid($b) && $a !== $b && !in_array($b, array_keys(G5_SISTERS), true)) { $pair = [$a, $b]; break; } }
put('0-3', $pair[1]); put('1-3', $pair[0]);
$name = mb_strtolower((string)q_val('SELECT name FROM plants WHERE slug = ?', [$pair[0]]));
ok("good neighbours give +1 ({$pair[0]} by {$pair[1]})", (why('0-3')[$name . ' next door'] ?? 0) === 1, json_encode(why('0-3')));
put('1-4', $pair[0]); put('1-3', null);
ok('not at a corner', !isset(why('0-3')[$name . ' next door']));
clean(); put('0-3', 'corn'); put('1-3', 'black-bean'); put('1-4', 'pumpkin');
ok('Three Sisters give each +2', (why('0-3')['Three Sisters'] ?? 0) === 2 && (why('1-4')['Three Sisters'] ?? 0) === 2, json_encode(why('0-3')));
put('1-4', null);
ok('not with one missing', !isset(why('0-3')['Three Sisters']));

// ---- the five traits
$trait = fn(string $k, string $t): bool => (why($k)[$t] ?? 0) === 1;
$home = fn(string $slug): string => g5_crop(g5_plant(pid($slug)))['home'];
$tree = q_one("SELECT id, slug FROM items WHERE category = 'decor' AND effects LIKE '%\"tree\"%' ORDER BY id LIMIT 1");
$path = q_one("SELECT id, slug FROM items WHERE category = 'decor' AND effects LIKE '%\"path\"%' AND effects NOT LIKE '%\"tree\"%' ORDER BY id LIMIT 1");
$light = q_one("SELECT id, slug FROM items WHERE category = 'decor' AND effects LIKE '%\"light\"%' ORDER BY id LIMIT 1");
ok('the shop has a tree, a path and a light', $tree && $path && $light);
clean(); put('0-3', 'oats');
ok('Windfall: not alone', $home('oats') === 'NA' && !$trait('0-3', 'Windfall'), $home('oats'));
$t = decor_def(q_one('SELECT * FROM items WHERE id = ?', [$tree['id']]));
g5_insert_obj($pid, 'decor', null, (int)$tree['id'], 0, 3 - $t['h'], $t['w'], $t['h'], 0, null);
ok('Windfall: +1 beside a tree', $trait('0-3', 'Windfall'), json_encode(why('0-3')));
clean(); put('0-3', 'leek');
ok('Rain-fed: not dry', $home('leek') === 'NWE' && !$trait('0-3', 'Rain-fed'), $home('leek'));
put2('0-3', ['moisture' => 1]);
ok('Rain-fed: +1 once it rained on it', $trait('0-3', 'Rain-fed'));
clean(); put('0-3', 'leek'); g5_insert_obj($pid, 'building', 'rain_barrel', null, 0, 2, 1, 1, 0, null);
ok('Rain-fed: +1 beside a rain barrel', $trait('0-3', 'Rain-fed'));
clean(); put('0-3', 'corn'); put('1-3', 'radish');
ok('Patchwork: not with one other family', $home('corn') === 'CA' && !$trait('0-3', 'Patchwork'), $home('corn'));
put('0-4', 'lettuce');
ok('Patchwork: +1 between two other families', $trait('0-3', 'Patchwork'), json_encode(why('0-3')));
$cb = 'taro';
clean(); put('0-3', $cb); put('1-3', $cb);
ok("Tide row: not two ($cb)", $home($cb) === 'CB' && !$trait('0-3', 'Tide row'));
put('2-3', $cb);
ok('Tide row: +1 for three in a line', $trait('0-3', 'Tide row') && $trait('1-3', 'Tide row'));
clean(); put('0-3', 'quinoa');
ok('Terrace: not alone', $home('quinoa') === 'SA' && !$trait('0-3', 'Terrace'), $home('quinoa'));
g5_insert_obj($pid, 'decor', null, (int)$path['id'], 0, 2, 1, 1, 0, null);
ok('Terrace: +1 beside a path', $trait('0-3', 'Terrace'));

// ---- plants that stay
clean();
put('0-3', 'raspberry', ['fertility' => 60]); ripe('0-3');
$r = g5_tend($uid, 'harvest', ['0-3']);
ok('a raspberry stays after its harvest', $r['ok'] && row('0-3')['plant_id'] && tile($r, '0-3')['sleeps'] === 3, json_encode(tile($r, '0-3')));
put2('0-3', ['planted_at' => date('Y-m-d H:i:s', gclock_plot_now($pid) - 31 * 86400)]); ripe('0-3');
ok('and gives its last after 30 days', g5_tend($uid, 'harvest', ['0-3'])['ok'] && !row('0-3')['plant_id'] && (int)row('0-3')['tilled'] === 1);
ok('a crop can be dug up', !g5_tend($uid, 'dig', [])['ok']);

// ---- rubble
clean();
foreach (['3-3', '4-3', '5-3', '3-4', '4-4', '5-4'] as $k) put2($k, ['tilled' => 0, 'method' => 'rubble']);
q("UPDATE user_items SET qty = 0 WHERE user_id = ? AND item_id = ?", [$uid, iid('timber-plank')]);
$petals = fn(): int => (int)q_val('SELECT coins FROM users WHERE id = ?', [$uid]);
$c = $petals();
$r = g5_clear($uid, ['3-3', '4-3']);
ok('the first pair is free', $r['ok'] && $petals() === $c && row('3-3')['tilled'] && row('4-3')['tilled'], said($r));
ok('dill and thyme turn up', (int)q_val("SELECT COUNT(*) FROM seed_ladder_items WHERE user_id = ? AND item_id IN (?, ?)", [$uid, iid('dill-seed'), iid('thyme-seed')]) === 2 && count($r['msgs']) === 2, said($r));
ok('the second needs a plank', !g5_clear($uid, ['5-3'])['ok'] && $petals() === $c && !row('5-3')['tilled']);
give_item($uid, iid('timber-plank'), 5);
$r = g5_clear($uid, ['5-3']);
ok('the second costs 60 Petals and 1 plank; one tap takes its neighbour too', $r['ok'] && $petals() === $c - 60 && (int)q_val('SELECT qty FROM user_items WHERE user_id = ? AND item_id = ?', [$uid, iid('timber-plank')]) === 4 && row('5-4')['tilled'], said($r));
$r = g5_place($uid, 'bed', '', 3, 4);
ok('the third 75', $r['ok'] && $petals() === $c - 135, (string)($c - $petals()));
ok('and then all is clear', !g5_clear($uid, [])['ok']);

// ---- placing
clean();
q('UPDATE plots SET garden_level = 10 WHERE id = ?', [$pid]);
q('DELETE FROM yard_history WHERE plot_id = ?', [$pid]); g5_forget();
$c = $petals();
$r = g5_place($uid, 'building', 'kitchen', 0, 0);
$k = $r['objs'][0] ?? [];
ok('a kitchen goes up, 3 x 2, paid on confirm', $r['ok'] && [$k['ref'] ?? '', $k['w'] ?? 0, $k['h'] ?? 0] === ['kitchen', 3, 2] && $petals() === $c - BUILDINGS['kitchen'][3] && has_building($pid, 'kitchen') && $r['undo'], said($r));
ok('not two, not on a bed', !g5_place($uid, 'building', 'kitchen', 3, 0)['ok'] && !g5_place($uid, 'building', 'rain_barrel', 0, 3)['ok'] && !g5_place($uid, 'building', 'rain_barrel', 1, 1)['ok']);
$r = g5_move($uid, (string)$k['id'], 3, 0, 90);
ok('it moves and turns', $r['ok'] && [$r['objs'][0]['x'], $r['objs'][0]['w'], $r['objs'][0]['h'], $r['objs'][0]['rot']] === [3, 2, 3, 90], said($r));
$r = g5_undo($uid);
ok('undo moves it back', $r['ok'] && [$r['objs'][0]['x'], $r['objs'][0]['w']] === [0, 3], said($r));
$r = g5_undo($uid);
ok('undo again takes it down and pays back', $r['ok'] && !$r['objs'] && $petals() === $c && !has_building($pid, 'kitchen') && !$r['undo'], said($r));
ok('then nothing is left to undo', !g5_undo($uid)['ok']);
$r = g5_place($uid, 'building', 'well', 5, 0);
ok('the well costs 300 and keeps beds wet 2 days', $r['ok'] && $petals() === $c - 300 && g5_wet_days(g5_garden($pid), 0, 3) === 2, said($r));
g5_place($uid, 'building', 'rain_barrel', 4, 0);
ok('a rain barrel 3', g5_wet_days(g5_garden($pid), 0, 3) === 3);
ok('buildings stay', !g5_away($uid, (string)array_key_first(g5_garden($pid)['objs']))['ok']);
give_item($uid, (int)$path['id'], 2); give_item($uid, (int)$light['id'], 1);
$r = g5_place($uid, 'path', (string)$path['slug'], 0, 0);
ok('a path piece is laid', $r['ok'] && $r['objs'][0]['kind'] === 'path', said($r));
$r = g5_place($uid, 'decor', (string)$light['id'], 0, 0);
ok('a light may stand on it', $r['ok'] && $r['objs'][0]['ref'] === $light['slug'], said($r));
$r = g5_away($uid, (string)($r['objs'][0]['id'] ?? 0));
ok('and goes back in the satchel', $r['ok'] && (int)q_val('SELECT qty FROM user_items WHERE user_id = ? AND item_id = ?', [$uid, $light['id']]) === 1);
g5_undo($uid);
ok('undo sets it down again', (int)q_val('SELECT COUNT(*) FROM garden_objects WHERE plot_id = ? AND item_id = ?', [$pid, $light['id']]) === 1);
put('0-3', 'radish', ['owed_days' => 1]);
$r = g5_move($uid, '0-3', 0, 5);
ok('a growing bed moves', $r['ok'] && tile($r, '0-5')['crop'] === 'radish' && !row('0-3'), said($r));
$r = g5_move($uid, '0-5', 1, 3);
ok('onto another bed: they change places', $r['ok'] && row('1-3')['plant_id'] && row('0-5') && !row('0-5')['plant_id']);
g5_undo($uid); g5_undo($uid);
ok('two undos bring it home', (int)(row('0-3')['plant_id'] ?? 0) === pid('radish') && !row('0-5'));

// ---- lamps
$GLOBALS['lamps'] = ['NWE'];
ok('plots open in order', g5_state($uid)['plots']['open'] === 1);
$GLOBALS['lamps'] = ['NA', 'NWE', 'CA'];
$r = g5_state($uid);
$new = array_count_values(array_column(array_filter($r['tiles'], fn($t) => $t['x'] >= 6 && $t['x'] < 12), 'state'));
ok('two lamps open two plots, 4 ready and 8 under rubble each', $r['plots']['open'] === 3 && $new === ['ready' => 4, 'rubble' => 8] && count($r['msgs']) === 2, json_encode([$r['plots'], $new]));
ok('the news comes once', !g5_state($uid)['msgs']);
$c = $petals();
g5_clear($uid, []); g5_clear($uid, []);
ok('the Maizehollow lamp gives 2 free clears', $petals() === $c);
g5_clear($uid, []);
ok('and no more', $petals() < $c);
ok('nothing stands across two plots', !g5_place($uid, 'building', 'greenhouse', 11, 0)['ok']);

// ---- pests
clean();
sw('pests_on', '1');
$n = 0;
foreach (array_keys(g5_garden($pid)['beds']) as $k) put($k, 'pumpkin');
for ($i = 0; $i < 12; $i++) { night(); $n = max($n, (int)q_val('SELECT COUNT(*) FROM plot_tiles WHERE plot_id = ? AND pest IS NOT NULL', [$pid])); }
ok('pests come, never more than 3', $n >= 1 && $n <= 3, (string)$n);
put('0-3', 'pumpkin', ['pest' => 'aphids']);
$bad = row('0-3');
$k = $bad['x'] . '-' . $bad['y'];
put2($k, ['water_day' => gclock_plot_day($pid)]);
$was = (int)row($k)['owed_days'];
ok('state says pest', tile(g5_state($uid), $k)['state'] === 'pest');
night();
ok('the crop pauses', (int)row($k)['owed_days'] === $was);
ok('picking is free', g5_tend($uid, 'pick', [])['ok'] && !(int)q_val('SELECT COUNT(*) FROM plot_tiles WHERE plot_id = ? AND pest IS NOT NULL', [$pid]));
sw('pests_on', '0');

// ---- charm
$burn = $GLOBALS['lamps']; $GLOBALS['lamps'] = [];   // a lamp post is a light
clean();
$decor = fn(string $type, int $n): array => array_slice(array_values(array_filter(q("SELECT * FROM items WHERE category = 'decor' ORDER BY id")->fetchAll(), fn($i) => ($d = decor_def($i)) && $d['type'] === $type && $d['w'] * $d['h'] === 1)), 0, $n);
$set = function (array $it, int $x, int $y) use ($pid): void { g5_insert_obj($pid, 'decor', null, (int)$it['id'], $x, $y, 1, 1, 0, null); };
$fl = fn(): int => g5_state($uid)['charm']['flowers'];
$blooms = q("SELECT slug FROM plants WHERE kind = 'flower' AND seed_item_id IS NOT NULL ORDER BY id LIMIT 3")->fetchAll(PDO::FETCH_COLUMN);
ok('a bare garden has no charm and tells how to get it', $fl() === 0 && count(g5_state($uid)['charm']['list']) === 5);
foreach ($decor('ornament', 4) as $i => $it) $set($it, $i, 0);
$set($decor('ornament', 1)[0], 4, 0);
ok('four kinds of decoration, one twice: still 0', $fl() === 0);
$set($decor('seat', 1)[0], 5, 0);
ok('five kinds: 1', $fl() === 1, json_encode(g5_charm($pid)));
for ($i = 0; $i < 3; $i++) $set($path, $i, 1);
$set($path, 4, 1);
ok('a path with a gap does not count', $fl() === 1);
$set($path, 3, 1);
ok('4 cells of path that touch: 2', $fl() === 2);
put('0-3', $blooms[0]); put('1-3', $blooms[1]); put('2-3', $blooms[1]);
ok('two kinds of flower: still 2', $fl() === 2);
put('2-3', $blooms[2]);
ok('three kinds: 3', $fl() === 3);
g5_insert_obj($pid, 'building', 'well', null, 5, 1, 1, 1, 0, null);
ok('the well: 4', $fl() === 4);
$set($light, 0, 2);
ok('a light: 5', $fl() === 5, json_encode(g5_charm($pid)));

q("DELETE FROM garden_objects WHERE plot_id = ? AND item_id = ?", [$pid, $light['id']]); g5_forget();
ok('without it: 4 again', $fl() === 4);
$GLOBALS['lamps'] = $burn;
$r = g5_state($uid);
$posts = array_values(array_filter($r['objs'], fn($o) => str_starts_with($o['ref'], 'lamp-')));
ok('each lit lamp puts one post in the garden, and it is a light', count($posts) === count($burn) && $r['charm']['flowers'] === 5, json_encode(array_column($r['objs'], 'ref')));
ok('none comes twice', count(array_filter(g5_state($uid)['objs'], fn($o) => str_starts_with($o['ref'], 'lamp-'))) === count($burn));
ok('a post moves, and is never put away', !g5_away($uid, (string)$posts[0]['id'])['ok'] && g5_move($uid, (string)$posts[0]['id'], 4, 5)['ok']);

// ---- who comes to the fence
$came = []; $twice = 0; $last = '';
for ($i = 0; $i < 30; $i++) { night(); $f = g5_state($uid)['charm']['friend']; if ($f) { $came[] = $f['slug']; $twice += (int)($f['slug'] === $last); $last = $f['slug']; } }
ok('5 flowers: friends come within 30 mornings, not on every one', count($came) >= 8 && count($came) < 29, count($came) . ': ' . implode(' ', $came));
ok('all three of the fence, never one twice running', !array_diff(array_keys(G5_FENCE), $came) && !$twice, implode(' ', $came));
/** Put somebody at the fence now. */
$at = function (int $n) use ($pid): void { q("UPDATE garden_visitors SET scraps = ?, traded = 0 WHERE plot_id = ? AND kind = 'friend' AND day = ?", [$n, $pid, g5_date(gclock_plot_day($pid))]); g5_forget(); };
$at(1);
$f = g5_state($uid)['charm']['friend'];
ok('Biddy says what she wants', $f['slug'] === 'biddy' && $f['want']['kind'] === 'scraps' && !$f['done'] && is_file(APP_ROOT . '/' . $f['img']), json_encode($f));
q("DELETE FROM user_items WHERE user_id = ? AND item_id = ?", [$uid, iid('food-scrap')]);
ok('without scraps there is no egg', !g5_meet($uid)['ok']);
give_item($uid, iid('food-scrap'), 40);
$r = g5_meet($uid);
ok('scraps for eggs', $r['ok'] && (int)q_val('SELECT qty FROM user_items WHERE user_id = ? AND item_id = ?', [$uid, iid('hen-egg')]) > 0 && $r['charm']['friend']['done'], said($r));
ok('once a morning', !g5_meet($uid)['ok']);
$at(2);
ok('Clementine trades too', ($r = g5_meet($uid))['ok'] && (int)q_val('SELECT qty FROM user_items WHERE user_id = ? AND item_id = ?', [$uid, iid('goat-milk')]) > 0, said($r));
$at(3);
$open = g5_percy_seeds($uid);
ok('Percy asks which seeds, and knows only crops that are open', !g5_meet($uid)['ok'] && $open && !array_filter($open, fn($p) => !crop5_open($uid, $p['slug'])), json_encode(array_column($open, 'slug')));
give_item($uid, seed('radish'), 3);
ok('and brings one', ($r = g5_meet($uid, seed('radish')))['ok'], said($r));
$snail = q_one("SELECT * FROM creatures WHERE slug = 'garden-snail'");
$at(1000 + (int)$snail['id']);
$f = g5_state($uid)['charm']['friend'];
ok('a calmed creature comes by', $f['slug'] === 'garden-snail' && $f['kind'] === 'calm' && $f['img'] !== '', json_encode($f));
$sum = fn(): int => (int)q_val('SELECT SUM(ui.qty) FROM user_items ui JOIN gatherables g ON g.item_id = ui.item_id WHERE ui.user_id = ?', [$uid]);
$had = $sum();
$r = g5_meet($uid);
ok('and leaves one find, once', $r['ok'] && $sum() === $had + 1 && g5_meet($uid)['ok'] && $sum() === $had + 1 && $r['charm']['friend']['done'], said($r));
$at(1000 + (int)$snail['id']);
$r = g5_round($uid);
ok('the Morning round takes the find along', $sum() === $had + 2 && str_contains(said($r), 'Garden Snail left'), said($r));
$at(0);
ok('nobody there: the garden says so', !g5_meet($uid)['ok']);
q("INSERT INTO pf_grants (user_id, piece_key, src) VALUES (?, 'calm:garden-snail', 'fight')", [$uid]);
$seen = false;
for ($d = 0; $d < 40 && !$seen; $d++) $seen = g5_who_comes($uid, $pid, $d) === 1000 + (int)$snail['id'];
ok('only once you have calmed it', $seen);

// ---- the golden one
clean();
$goldKey = function () use ($uid): array { return array_values(array_map(fn($t) => $t['x'] . '-' . $t['y'], array_filter(g5_state($uid)['tiles'], fn($t) => $t['gold']))); };
foreach (['0-3', '1-3'] as $k) { put($k, 'pea'); ripe($k); }
night();
ok('two ripe beds: none glows', !$goldKey());
foreach ($six as $k) { put($k, 'pea'); ripe($k); }
ok('and none starts to later in the day', !$goldKey());
night();
$gk = $goldKey();
ok('three or more: one glows', count($gk) === 1, json_encode($gk));
$gk = $gk[0] ?? '0-3';
$n = array_sum(array_column(g5_yield(row($gk), false), 1));
ok('the preview shows what it gives by hand', (why($gk)['the golden one'] ?? 0) === 3);
$other = $gk === '0-3' ? '1-3' : '0-3';
g5_tend($uid, 'harvest', [$other]);
ok('picking another leaves it alone', $goldKey() === [$gk]);
$r = g5_tend($uid, 'harvest', [$gk]);
ok('by hand: 3 more', $r['harvest'][0]['n'] === $n + 3 && in_array(['the golden one', 3], $r['harvest'][0]['why'], true) && !$goldKey(), json_encode($r['harvest']));
foreach ($six as $k) { put($k, 'pea'); ripe($k); }
night();
ok('the next morning has its own', count($goldKey()) === 1 && g5_morning_news($uid)['gold'] !== '' && g5_morning_news($uid)['ripe'] === 6);
$r = g5_round($uid);
ok('the round takes it like any other and says so', count($r['harvest']) === 6 && count(array_unique(array_column($r['harvest'], 'n'))) === 1 && str_contains(said($r), 'golden one'), said($r));

// ---- the same again, or turn the beds
$beds = [...$six, '3-3', '4-3', '5-3', '3-4', '4-4', '5-4'];
/** Empty beds that grew these last; 9 seeds of each held. */
$grew = function (array $last) use ($beds, $uid): void {
    clean();
    foreach ($last as $i => $slug) { put($beds[$i], null, ['soil_quality' => pid($slug), 'fertility' => 60]); q('DELETE FROM user_items WHERE user_id = ? AND item_id = ?', [$uid, seed($slug)]); }
    foreach (array_unique($last) as $slug) give_item($uid, seed($slug), 12);
};
$repeats = function () use ($uid, $pid): int { $n = 0; foreach (g5_turn_beds($uid, $pid) as [$k, $item]) $n += (int)(g5_crop(g5_plant((int)row($k)['soil_quality']))['family'] === g5_crop(g5_seed_plant($item))['family']); return $n; };
$bag = fn(array $pairs): array => (function (array $v): array { sort($v); return $v; })(array_column($pairs, 1));
$grew(['radish', 'radish', 'radish', 'lettuce', 'lettuce', 'lettuce']);
ok('radish and lettuce change places', $repeats() === 0 && $bag(g5_turn_beds($uid, $pid)) === $bag(g5_same_again($uid, $pid)));
$offer = g5_replant_offer($uid, $pid);
ok('the offer: the same again costs more soil', isset($offer['turn']['links']) && $offer['same']['hearts'] === 5 && $offer['turn']['hearts'] === 2, json_encode($offer));
$fams = ['radish', 'carrot', 'beet', 'lettuce', 'spinach', 'basil', 'tomato', 'pumpkin', 'oats', 'pea', 'green-bean', 'lentil'];
$bad = 0; $most = 0;
mt_srand(7);
for ($i = 0; $i < 25; $i++) {
    $mix = [];
    for ($j = 0; $j < 12; $j++) $mix[] = $fams[mt_rand(0, 11)];
    $c = array_count_values(array_map(fn($s) => g5_crop(g5_plant(pid($s)))['family'], $mix));
    $grew($mix);
    $t0 = microtime(true);
    $bad += (int)($repeats() > max(0, 2 * max($c) - 12));
    $most = max($most, microtime(true) - $t0);
}
ok('25 mixed gardens: a family never comes back while a swap exists', $bad === 0, $bad . ' bad');
ok('and it is quick', $most < 1.0, round($most * 1000) . ' ms');
$grew(['radish', 'radish', 'carrot', 'beet']);
ok('one family only: nothing to turn', isset(($o = g5_replant_offer($uid, $pid))['same']) && !isset($o['turn']));
$grew(['corn', 'corn', 'radish', 'radish', 'black-bean', 'black-bean']);
$offer = g5_replant_offer($uid, $pid);
ok('turned beds gain good neighbours here', $offer['turn']['links'] > 0, json_encode($offer));
$r = g5_round($uid, 'turn');
$put = [];
foreach (array_slice($beds, 0, 6) as $k) $put[] = g5_plant((int)(row($k)['plant_id'] ?: 0))['slug'] ?? '';
sort($put);
ok('the round with replant = turn plants them so', $r['ok'] && $r['replant'] === null && $put === ['black-bean', 'black-bean', 'corn', 'corn', 'radish', 'radish'], said($r) . json_encode($put));
$links = 0;
foreach (g5_state($uid)['tiles'] as $t) $links += count($t['links']);
$was = g5_link_count($pid, []);
ok('good neighbours are counted as the page shows them', $links === $was, "$links $was");

// ---- village flags
clean();
[$village] = R5_MEND['NA'][0];
$vid = (int)q_val('SELECT id FROM locations WHERE slug = ?', [$village]);
q('DELETE FROM user_items WHERE user_id = ? AND item_id = ?', [$uid, iid('radish')]);
put('0-3', 'radish'); put('1-3', 'carrot');
ok('no flag while the village is a ruin', tile(g5_state($uid), '0-3')['flag'] === null);
mend_debug_set($uid, 'NA', 2);
g5_forget();
$r = g5_state($uid);
ok('its open Stock flags the radishes only', tile($r, '0-3')['flag'] === $village && tile($r, '1-3')['flag'] === null && ($r['flags'][$village] ?? '') !== '', json_encode([mend_state($uid, $vid)['open'], $r['flags']]));
give_item($uid, iid('radish'), 4); g5_forget();
ok('and the seed drawer knows it', ($r['wants']['radish'] ?? '') === $village && !isset($r['wants']['carrot']), json_encode($r['wants']));
ok('until you hold enough', tile(g5_state($uid), '0-3')['flag'] === null);

// ---- the seed temple's lamp
clean();
$GLOBALS['lamps'] = [];
$back = function (int $soil) use ($uid): int {
    $none = 0;
    for ($i = 0; $i < 12; $i++) {
        put('0-3', 'radish', ['fertility' => $soil, 'planted_at' => date('Y-m-d H:i:s', 86400 * $i)]); ripe('0-3');
        $had = (int)q_val('SELECT qty FROM user_items WHERE user_id = ? AND item_id = ?', [$uid, seed('radish')]);
        g5_tend($uid, 'harvest', ['0-3']);
        $none += (int)((int)q_val('SELECT qty FROM user_items WHERE user_id = ? AND item_id = ?', [$uid, seed('radish')]) === $had);
    }
    return $none;
};
q('UPDATE user_plant_knowledge SET knowledge = 100 WHERE user_id = ? AND plant_id = ?', [$uid, pid('radish')]);
ok('poor soil keeps some seeds', $back(10) > 0);
$GLOBALS['lamps'] = ['CA'];
ok('with the lamp a crop you know by heart always gives one', breeding110_mastered($uid, pid('radish')) && $back(10) === 0);
q('UPDATE user_plant_knowledge SET knowledge = 0 WHERE user_id = ? AND plant_id = ?', [$uid, pid('radish')]);
ok('not one you are still learning', $back(10) > 0);
ok('a plant that stays gives one more with its last crop', g5_seeds_back(['harvests' => 3], g5_plant(pid('raspberry')), true, true) === 1 && g5_seeds_back(['harvests' => 3], g5_plant(pid('raspberry')), true) === 0);
$GLOBALS['lamps'] = ['NA', 'NWE', 'CA'];

// ---- pals at work: one morning of the crew
clean();
require_once APP_ROOT . '/includes/game_clock.php';
g5_place($uid, 'building', 'compost_bin', 0, 0);
ok('the crew opens with the first building', pcrew_open(rw_app_user($uid)));
ok('nobody weeds here, and an unknown pal is refused', !g5_crew($uid, 'weed', 'nobody')['ok'] && !g5_crew($uid, 'water', 'nobody')['ok']);
q('UPDATE user_items SET qty = 9 WHERE user_id = ? AND item_id = ?', [$uid, seed('radish')]);
put('0-3', 'radish'); ripe('0-3');
put('1-3', 'pumpkin', ['pest' => 'aphids']);
put('2-3', 'pumpkin');
foreach (['0-3', '1-3', '2-3'] as $k) pcrew_remember((int)row($k)['id'], (int)row($k)['plant_id']);
$roles = array_fill_keys(['water', 'pests', 'harvest', 'plant'], ['pal_uid' => 'nobody', 'done' => 0, 'seeds' => '']);
$d = gclock_plot_day($pid);
$w = pcrew_work_plot(rw_app_user($uid), q_one('SELECT * FROM plots WHERE id = ?', [$pid]), $roles, $d);
g5_forget();
ok('the pals harvest, plant the same again and pick pests', $w['harvest'] === 1 && $w['plant'] >= 1 && $w['pests'] === 1 && (int)row('0-3')['plant_id'] === pid('radish') && !(int)row('0-3')['owed_days'] && !row('1-3')['pest'], json_encode($w));
ok('and nothing is dry after them', !array_filter(g5_state($uid)['tiles'], fn($t) => $t['state'] === 'dry'), json_encode($w));

// ---- one whole sleep
clean();
put('0-3', 'radish'); put2('0-3', ['water_day' => gclock_plot_day($pid)]);
ok('game_sleep() runs with these beds', game_sleep($uid) !== null);
ok('and the radish is ripe in the morning', tile(g5_state($uid), '0-3')['state'] === 'ripe', json_encode(row('0-3')));

// ---- the older forms of garden.php
clean();
give_item($uid, seed('radish'), 5);
[$ok, $m] = garden_action($uid, 'plant', 0, 3, seed('radish'));
ok('garden_action plants', $ok && row('0-3')['plant_id'], implode(' ', $m));
[$ok, $m] = garden_batch_action($uid, 'plant', [[1, 3], [2, 3]], [[seed('radish'), 2]]);
ok('garden_batch_action plants', $ok && row('2-3')['plant_id'], implode(' ', $m));
garden_action($uid, 'water', 0, 3, 0);
foreach (['0-3', '1-3', '2-3'] as $k) ripe($k);
[$ok, $m] = garden_batch_action($uid, 'harvest', [[0, 3], [1, 3], [2, 3]], []);
ok('and harvests', $ok && !row('0-3')['plant_id'], implode(' ', $m));
[$ok] = garden_action($uid, 'till', 0, 3, 0);
ok('tilling a ready bed is harmless', $ok);
[, $tiles] = load_plot($uid);
ok('load_plot() still gives [y][x]', isset($tiles[3][0]) && count($tiles, COUNT_RECURSIVE) > 12);
[$ok, $m] = build_building(rw_app_user($uid), $pid, 'compost_bin');
ok('build_building finds a place itself', $ok && (int)q_val("SELECT x FROM garden_objects WHERE plot_id = ? AND ref = 'compost_bin'", [$pid]) >= 0, $m);
build_building(rw_app_user($uid), $pid, 'root_cellar');
put('4-3', 'apple'); put2('4-3', ['water_day' => gclock_plot_day($pid)]);
game_sleep($uid);
$was = tile(g5_state($uid), '4-3')['sleeps'];
$in = g5_cellar($uid, '4-3');
ok('a plant that stays goes into the Root Cellar', $in['ok'] && !row('4-3')['plant_id'] && array_column($in['cellar']['in'], 'crop') === ['apple'], json_encode($in['msgs']));
$back = g5_cellar($uid, '4-3', (int)($in['cellar']['in'][0]['id'] ?? 0));
$is = tile(g5_state($uid), '4-3')['sleeps'];
ok('and comes back as grown as it was', $back['ok'] && $is === $was && $back['cellar']['in'] === [], json_encode([$was, $is, $back['msgs']]));
ok('a radish does not', !(function () use ($uid) { clean(); put('0-3', 'radish'); return g5_cellar($uid, '0-3')['ok']; })());
ok('building words follow the new rules', str_contains(building_words('rain_barrel', 'now', 1), '3 sleeps') && building_words('kitchen') === BUILDING_SHORT['kitchen']);
ok('no second garden', !buy_land_deed(rw_app_user($uid), ['kind' => 'village', 'region_id' => 1])[0]);

// ---- switched off
sw('garden5_on', '0');
ok('switched off, the old rules answer', !g5_on() && isset(tile_info(row('0-3') + ['plant_id' => null], g5_plant(pid('radish')))['ready']) && building_words('rain_barrel', 'now', 1) === BUILDING_NOW['rain_barrel'][1]);
sw('garden5_on', '1');
rw_app_end();
