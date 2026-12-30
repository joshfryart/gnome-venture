<?php
// Lasting marks, plan s4 (claude/perk-plans/s4-charges-and-todo.md): the six todo perks are built, region-wide charges fit the whole region,
// walk charges honour start / end / either end, the cold plunge needs a rest at the Sauna, "mend" acts, charges that cannot land are kept,
// pebble_in_the_boot pays on arrival. Run by stop_marks_s4.sh on a walk.sh install: php tests/stop_marks_s4.php GAME
$_SERVER['SCRIPT_NAME'] = '/index.php';
require $argv[1] . '/includes/bootstrap.php';
require_once APP_ROOT . '/includes/stops.php';
require_once APP_ROOT . '/includes/stop_folk.php';
require_once APP_ROOT . '/includes/stop_pass.php';
require_once APP_ROOT . '/includes/adventure.php';
require_once APP_ROOT . '/includes/landmarks.php';
require_once APP_ROOT . '/includes/crafting.php';
require_once APP_ROOT . '/includes/delve_v2.php';
require_once APP_ROOT . '/includes/trail_tiles.php';
require_once APP_ROOT . '/includes/health.php';
$fails = 0;
function ok(string $what, bool $cond, string $extra = ''): void { global $fails; echo ($cond ? 'ok   ' : 'FAIL ') . $what . ($cond ? '' : "  ($extra)") . "\n"; if (!$cond) $fails++; }
function setg(string $k, string $v): void { set_setting($k, $v); setting('__reload__'); }
$uid = (int)q_val("SELECT id FROM users WHERE username = 'sprout'");
ok('player sprout exists', $uid > 0);
$u = fn() => q_one('SELECT * FROM users WHERE id = ?', [$uid]);
$GLOBALS['CURRENT_USER'] = $u();
$sleep = function () use ($uid): void { q('UPDATE users SET game_day = game_day + 1 WHERE id = ?', [$uid]); };
$cat = mark_catalogue();
$fake = 900000;
$latch = function (string $key) use ($uid, $cat, &$fake): void {
    $p = $cat[$key] ?? null;
    if (!$p) { ok("catalogue has $key", false); return; }
    db_insert('stop_marks', ['user_id' => $uid, 'location_id' => $p['loc_id'] ?: ++$fake, 'bar' => $p['bar'], 'perk_key' => $key, 'filled_on' => gclock_my_date(), 'latched_at' => now(), 'kept' => 0]);
    mark_held($uid, true);
};
$reset = function () use ($uid): void {
    foreach (['stop_marks', 'stop_mark_use'] as $t) q("DELETE FROM $t WHERE user_id = ?", [$uid]);
    q("DELETE FROM stop_log WHERE user_id = ? AND visit_key LIKE 's4%'", [$uid]);
    mark_held($uid, true);
};
$qty = fn(string $slug) => (int)q_val('SELECT COALESCE(SUM(ui.qty), 0) FROM user_items ui JOIN items i ON i.id = ui.item_id WHERE ui.user_id = ? AND i.slug = ?', [$uid, $slug]);
$useRow = fn(string $key) => (bool)q_val('SELECT 1 FROM stop_mark_use WHERE user_id = ? AND perk_key = ?', [$uid, $key]);
$useRows = fn() => (int)q_val('SELECT COUNT(*) FROM stop_mark_use WHERE user_id = ?', [$uid]);
$loc = fn(int $id) => q_one('SELECT * FROM locations WHERE id = ?', [$id]);
$byName = fn(string $n) => (int)q_val('SELECT id FROM locations WHERE name = ?', [$n]);
$R = []; foreach (q('SELECT id, code FROM regions')->fetchAll() as $r) $R[$r['code']] = (int)$r['id'];
$naTown = (int)q_val("SELECT id FROM locations WHERE slug = 'market-na'");
/** First village of a region that is not $not. */
$vil = fn(string $code, int $not = 0) => (int)q_val("SELECT id FROM locations WHERE kind = 'village' AND region_id = ? AND id <> ? ORDER BY id LIMIT 1", [$R[$code], $not]);
/** A road row with an end in $code, one end of land $land (or any), neither end $avoid: [from id, to id], or null. */
$road = function (string $code, string $land = '', int $avoid = 0, bool $without = false) use ($R): ?array {
    foreach (q("SELECT r.a_id, r.b_id, a.landscape AS la, b.landscape AS lb FROM routes r JOIN locations a ON a.id = r.a_id JOIN locations b ON b.id = r.b_id
                WHERE a.region_id = ? AND r.a_id <> ? AND r.b_id <> ? ORDER BY r.id", [$R[$code], $avoid, $avoid])->fetchAll() as $r) {
        $has = $land === '' || in_array($r['la'], explode(',', $land), true) || in_array($r['lb'], explode(',', $land), true);
        if ($has !== $without) return [(int)$r['a_id'], (int)$r['b_id']];
    }
    return null;
};
$W = 'first_walk_from_to_the_stop';
$walkReady = fn(int $from, int $to) => array_column(mark_charges_ready($uid, $W, mark_ctx_walk($from, $to)), 'key');
q("DELETE FROM expeditions WHERE user_id = ? AND status = 'active'", [$uid]);
q('UPDATE users SET location_id = ?, coins = 100000, energy = 50, hp = NULL, hp_at = NULL WHERE id = ?', [$naTown, $uid]);
setg('stop_marks_open', '1');
setg('hp_persist', '1');
$reset();

echo "== 1. catalogue: no todo hook left, the rows say what the code does\n";
ok('no perk has hook todo', !array_filter($cat, fn($p) => $p['hook'] === 'todo'));
$want = [
    'bakers_peel' => [null, 'group=bread/trig=first_dish_cooked'],
    'saddle_on_the_rail' => [null, 'region=SA/land=grassland,desert/trig=' . $W],
    'the_cold_plunge' => [null, 'after=rest_here/trig=' . $W],
    'stile_over_the_hedge' => [null, 'to=here/trig=' . $W],
    'flatbread_for_the_pocket' => [null, 'from=here/trig=' . $W],
    'watchers_trail_mix' => [null, 'from=here/trig=' . $W],
];
$bad = [];
foreach ($want as $k => [$fx, $sc]) {
    $p = $cat[$k] ?? null;
    $have = $p ? implode('/', array_map(fn($kk, $v) => $kk . '=' . implode(',', $v), array_keys($p['scope']), $p['scope'])) : '?';
    if (!$p || $have !== $sc || ($fx !== null && $p['effect'] !== $fx)) $bad[] = $k . ' => ' . $have;
}
ok('the scope and effect cells are the plan\'s', !$bad, implode('; ', $bad));
ok('no catalogue effect still says fails / stop fire / rye / finds nothing', !preg_grep('/that fails|stop fire|with rye|finds nothing/', array_map(fn($k) => $cat[$k]['effect'], array_keys($want))));

// 2-4 (lost contest replay, a gift not used up, a health gift) and 9, 10, 12, 14 below had only perks of the closed regions: tests/RETIRED.md

echo "== 5. walks: region roads by land, start / end / either end\n";
$reset();
foreach ([['saddle_on_the_rail', 'SA', 'grassland,desert', 0]] as [$k, $code, $land, $avoid]) {
    $reset(); $latch($k);
    $rd = $road($code, $land, (int)$avoid);
    ok("$k: a $code road with its land ($land), not touching its own stop: ready", $rd && $walkReady($rd[0], $rd[1]) === [$k], json_encode($rd));
    $na = $road('NA', explode(',', $land)[0]);
    ok("$k: an NA road with that land: not", !$na || $walkReady($na[0], $na[1]) === []);
    $no = $road($code, $land, 0, true);
    if ($no) ok("$k: a $code road with no such land at either end: not", $walkReady($no[0], $no[1]) === [], json_encode($no)); else echo "   ($k: every $code road has $land: skipped)\n";
}
$hazel = (int)$cat['stile_over_the_hedge']['loc_id'];
$reset(); $latch('stile_over_the_hedge');
ok('stile_over_the_hedge: Hazelmere -> elsewhere: not; elsewhere -> Hazelmere: ready', $walkReady($hazel, $naTown) === [] && $walkReady($naTown, $hazel) === ['stile_over_the_hedge']);
$barley = (int)$cat['flatbread_for_the_pocket']['loc_id'];
$reset(); $latch('flatbread_for_the_pocket');
ok('flatbread_for_the_pocket: to Barleyglen: not; from Barleyglen: ready', $walkReady($naTown, $barley) === [] && $walkReady($barley, $naTown) === ['flatbread_for_the_pocket']);
$fm0 = $qty('mesquite-flatbread');
mark_charges_fire($uid, $W, mark_ctx_walk($barley, $naTown));
ok('...and the flatbread is given (+1 mesquite-flatbread)', $qty('mesquite-flatbread') === $fm0 + 1);
$flint = (int)$cat['watchers_trail_mix']['loc_id'];
$reset(); $latch('watchers_trail_mix');
ok('watchers_trail_mix: ending at Flintburrow: not; starting there: ready', $walkReady($naTown, $flint) === [] && $walkReady($flint, $naTown) === ['watchers_trail_mix']);

echo "== 6. the cold plunge: your first walk after a rest act at the Sauna\n";
$sauna = (int)$cat['the_cold_plunge']['loc_id'];
$reset(); $latch('the_cold_plunge');
ok('a walk between two NA places: not ready', $walkReady($naTown, $vil('NA')) === []);
db_insert('stop_log', ['user_id' => $uid, 'location_id' => $sauna, 'visit_key' => 's4', 'day' => gclock_my_date(), 'act' => 'soak', 'kind' => 'rest', 'note' => '', 'at' => now()]);
ok('after a rest at the Sauna today: any walk fits', $walkReady($naTown, $vil('NA')) === ['the_cold_plunge']);
$rd = mark_charges_ready($uid, $W, mark_ctx_walk($naTown, $vil('NA')));
mark_charges_take($uid, $rd);
ok('taken: gone for today', $walkReady($naTown, $vil('NA')) === []);
$sleep();
ok('after a sleep, yesterday\'s rest does not count', $walkReady($naTown, $vil('NA')) === []);

echo "== 7. act words: \"mend\" matches the mend_board act, not any check (stop_jobs_on 0)\n";
setg('stop_jobs_on', '0'); mark_held($uid, true);   // 3.0.01 stop jobs: with the switch on this perk fires on its stop's signature act instead (data/stop_perks_jobs.txt, tests/stop_jobs.php); the act words are the path with the switch off
$tnb = (int)$cat['driftwood_fence_mended']['loc_id'];
$reset(); $latch('driftwood_fence_mended');
ok('a check act mend_board: 1 energy less', mark_act_charges($uid, mark_ctx_loc($tnb) + ['kind' => 'check', 'slug' => 'mend_board'], 2)[0] === 1);
$reset(); $latch('driftwood_fence_mended');
ok('a check act other_thing: full cost, charge kept', mark_act_charges($uid, mark_ctx_loc($tnb) + ['kind' => 'check', 'slug' => 'other_thing'], 2)[0] === 2 && mark_daily_available($uid, 'driftwood_fence_mended'));
ok('a tend act still counts (kind word)', mark_act_charges($uid, mark_ctx_loc($tnb) + ['kind' => 'tend', 'slug' => 'water_beds'], 2)[0] === 1);
$reset(); $latch('driftwood_fence_mended');
ok('the word "tend_x" is a slug, not a kind: a check act tend_x does not count', mark_act_charges($uid, mark_ctx_loc($tnb) + ['kind' => 'check', 'slug' => 'tend_x'], 2)[0] === 2);
setg('stop_jobs_on', '1'); mark_held($uid, true);
$reset(); $latch('driftwood_fence_mended');
ok('stop_jobs_on 1 (the default): the same perk no longer goes by act words: mend_board and a tend act cost their full energy, the charge is kept', mark_act_charges($uid, mark_ctx_loc($tnb) + ['kind' => 'check', 'slug' => 'mend_board'], 2)[0] === 2 && mark_act_charges($uid, mark_ctx_loc($tnb) + ['kind' => 'tend', 'slug' => 'water_beds'], 2)[0] === 2 && mark_daily_available($uid, 'driftwood_fence_mended'));

echo "== 8. cooking: bakers_peel\n";
$reset(); $latch('bakers_peel');
$loaf = q_one("SELECT * FROM recipes WHERE slug = 'windmill-loaf'");
$stock = craft_stock($uid, (string)$loaf['ingredients'], (int)$loaf['id']);
$peelHere = (int)$cat['bakers_peel']['loc_id'];
q('UPDATE users SET location_id = ? WHERE id = ?', [$naTown, $uid]);
[$ex, $ln] = cook_mark_charges($uid, $loaf, $stock);
ok('windmill-loaf (bread): one extra, one line', $ex === 1 && count($ln) === 1, json_encode([$ex, $ln]));
ok('again today: nothing', cook_mark_charges($uid, $loaf, $stock) === [0, []]);
$sleep();
$nb = null;
foreach (q("SELECT r.* FROM recipes r ORDER BY r.id")->fetchAll() as $r) { $g = mark_ctx_item((int)$r['output_item_id'])['group'] ?? []; if (!in_array('bread', $g, true)) { $nb = $r; break; } }
ok('a recipe that is not bread: nothing, the charge stays', $nb && cook_mark_charges($uid, $nb, craft_stock($uid, (string)$nb['ingredients'], (int)$nb['id'])) === [0, []] && mark_daily_available($uid, 'bakers_peel'));
echo "   integration: cook_start with the loaf, on a new day\n";
$reset(); $latch('bakers_peel');
$sleep();
q('UPDATE users SET location_id = ?, energy = 50 WHERE id = ?', [$naTown, $uid]);
if (!q_val('SELECT 1 FROM user_recipes WHERE user_id = ? AND recipe_id = ?', [$uid, (int)$loaf['id']])) db_insert('user_recipes', ['user_id' => $uid, 'recipe_id' => (int)$loaf['id'], 'learned_at' => now(), 'made' => 0]);
$flour = item_id_by_slug('flour');
q('DELETE FROM cook_pots WHERE user_id = ?', [$uid]);
give_item($uid, $flour, 12);
$pots = q_val('SELECT COUNT(*) FROM cook_pots WHERE user_id = ?', [$uid]);
[$okC, $msgC, $infoC] = cook_start($u(), $loaf, 1, 1, true);
$dishes = (int)q_val('SELECT dishes FROM cook_pots WHERE user_id = ? ORDER BY id DESC LIMIT 1', [$uid]);
ok('cook_start makes output_qty + 1 dishes (' . $dishes . ')', $okC && $dishes === (int)$loaf['output_qty'] + 1 && str_contains($msgC, 'One extra'), $msgC . ' ' . $dishes);
$sleep(); $reset();
setg('stop_marks_open', '0');
q('DELETE FROM cook_pots WHERE user_id = ?', [$uid]);
[$okC, $msgC] = cook_start($u(), $loaf, 1, 1, true);
ok('marks off: output_qty dishes, no use row', $okC && (int)q_val('SELECT dishes FROM cook_pots WHERE user_id = ? ORDER BY id DESC LIMIT 1', [$uid]) === (int)$loaf['output_qty'] && $useRows() === 0);
setg('stop_marks_open', '1');
q('DELETE FROM cook_pots WHERE user_id = ?', [$uid]);

echo "== 11. head_in_the_clouds: a failed Lore problem in a delve of the Rainroot Reaches is rolled again\n";
$reset(); $latch('head_in_the_clouds');
$prob = q_one("SELECT * FROM problems WHERE options LIKE '%\"lore\"%' ORDER BY id LIMIT 1");
$opts = json_decode($prob['options'], true);
$loreI = null; $gritI = null;
foreach ($opts as $i => $o) { if ($o['stat'] === 'lore' && $loreI === null) $loreI = $i; if ($o['stat'] === 'grit' && $gritI === null) $gritI = $i; }
$mkDelve = function (int $lmLoc, ?int $optI = null) use ($uid, $prob): array {
    q('DELETE FROM expeditions WHERE user_id = ?', [$uid]);
    $id = db_insert('expeditions', ['user_id' => $uid, 'from_id' => $lmLoc, 'to_id' => $lmLoc, 'route_id' => 0, 'kind' => 'delve', 'depth' => 0, 'steps_total' => 3, 'step' => 1, 'hp' => 10, 'max_hp' => 10,
        'level' => 1, 'encounter' => json_encode(['type' => 'problem', 'id' => (int)$prob['id'], 'dc_bonus' => 100]), 'log' => json_encode(['x']), 'started_at' => now(), 'arrive_at' => now()]);
    return q_one('SELECT * FROM expeditions WHERE id = ?', [$id]);
};
$ana = (int)q_val("SELECT location_id FROM landmarks WHERE name = 'Anaconda Hollows'");
$exp = $mkDelve($ana);
solve_problem($u(), $exp, (int)$loreI);
ok('a Lore option in Anaconda Hollows: "rolled again" and the use row', str_contains((string)$exp['log'], 'rolled again') && $useRow('head_in_the_clouds'));
$sleep();
$exp = $mkDelve($ana);
solve_problem($u(), $exp, (int)$gritI);
ok('a Grit option on a new day: no re-roll, no use row, charge kept', !str_contains((string)$exp['log'], 'rolled again') && mark_daily_available($uid, 'head_in_the_clouds'));
$naLm = q_one("SELECT location_id FROM landmarks WHERE kind = 'delve' AND region_id = ? ORDER BY id LIMIT 1", [$R['NA']]);
if ($naLm) {
    $exp = $mkDelve((int)$naLm['location_id']);
    solve_problem($u(), $exp, (int)$loreI);
    ok('a Lore option in a delve of another region: no re-roll', !str_contains((string)$exp['log'], 'rolled again') && mark_daily_available($uid, 'head_in_the_clouds'));
}
q('DELETE FROM expeditions WHERE user_id = ?', [$uid]);

echo "== 13. pebble_in_the_boot: rolled once when a walk arrives, never on a find\n";
$reset(); $latch('pebble_in_the_boot');
$peb = (int)$cat['pebble_in_the_boot']['loc_id'];
$scene = ['land' => 'grassland', 'level' => 1, 'region_id' => $R['NA']];
$a4rows = fn() => (int)q_val("SELECT COALESCE(SUM(used), 0) FROM stop_mark_use WHERE user_id = ? AND perk_key = 'a4'", [$uid]);
for ($i = 0; $i < 200; $i++) give_find($u(), $scene);
ok('200 give_find calls: no coin from the perk', $a4rows() === 0, (string)$a4rows());
$walkExp = ['kind' => 'walk', 'to_id' => $naTown];
$c0 = (int)q_val('SELECT coins FROM users WHERE id = ?', [$uid]);
for ($i = 0; $i < 400; $i++) mark_walk_coin($uid, $walkExp);
$paid = $a4rows();
ok("400 arrivals: 1..10 coins in all ($paid, the day's ceiling is 10)", $paid >= 1 && $paid <= 10);
$reset(); $latch('pebble_in_the_boot');
for ($i = 0; $i < 400; $i++) mark_walk_coin($uid, ['kind' => 'delve', 'to_id' => $naTown]);
ok('a delve exp: no coin', $a4rows() === 0);

echo "== 15. an A3 gift that cannot land is kept\n";
$reset(); $latch('flatbread_for_the_pocket');
$fb = item_id_by_slug('mesquite-flatbread');
$maxS = (int)q_val('SELECT max_stack FROM items WHERE id = ?', [$fb]);
q('DELETE FROM user_items WHERE user_id = ? AND item_id = ?', [$uid, $fb]);
q('UPDATE items SET max_stack = 2 WHERE id = ?', [$fb]);
give_item($uid, $fb, 2);
ok('an item at its stack limit: the gift is kept (charge not used)', mark_charges_fire($uid, $W, mark_ctx_walk($barley, $naTown)) === [] && mark_daily_available($uid, 'flatbread_for_the_pocket'));
q('UPDATE items SET max_stack = ? WHERE id = ?', [$maxS, $fb]);

echo "== 16. marks off: nothing fires, no use row\n";
$reset();
foreach (['stile_over_the_hedge', 'the_cold_plunge', 'bakers_peel', 'driftwood_fence_mended', 'pebble_in_the_boot'] as $k) $latch($k);
setg('stop_marks_open', '0');
ok('replay, walk, cook, torch, act: nothing',
    mark_charges_ready($uid, 'lost_contest_replay', mark_ctx_loc($naTown)) === [] && mark_charge_fire_one($uid, 'lost_contest_replay', []) === null
    && cook_mark_charges($uid, $loaf, $stock) === [0, []] && dv2_mark_free_step($uid, q_one("SELECT * FROM landmarks WHERE kind = 'delve' ORDER BY id LIMIT 1"), 10) === 0 && mark_walk_coin($uid, $walkExp) === ''
    && mark_craft_back($uid, ['kind' => 'craft'], [['chickpea', 3]]) === '' && mark_act_charges($uid, [], 2) === [2, []]);
ok('no stop_mark_use row was written', $useRows() === 0);
setg('stop_marks_open', '1');

$reset();
setg('stop_marks_open', '0');
q('DELETE FROM expeditions WHERE user_id = ?', [$uid]);
q('UPDATE users SET location_id = ?, hp = NULL, hp_at = NULL WHERE id = ?', [$naTown, $uid]);
echo $fails ? "$fails FAILED\n" : "all ok\n";
exit($fails ? 1 : 0);
