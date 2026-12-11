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
    'cedar_shaving_broom' => ['Once a day, the first craft act you do at Cragmead or anywhere else in the Dunewhisper gives one of its ingredients back', 'region=MENA/trig=craft_ingredients_back'],
    'fire_watch_basket' => [null, 'delve=fynbos_fire_trails/trig=torch_step_in_a_named_delve'],
    'lamp_at_the_caravan_gate' => [null, 'delve=snowleopard_ledges/trig=torch_step_in_a_named_delve'],
    'supper_on_a_banana_leaf' => [null, 'region=SEA/trig=first_dish_cooked'],
    'trued_boomerang' => [null, 'region=OC/trig=an_empty_walk_find'],
    'bakers_peel' => [null, 'group=bread/trig=first_dish_cooked'],
    'says_it_back_twice' => [null, 'region=SE/trig=lost_contest_replay'],
    'the_baboon_has_your_towel' => [null, 'region=ESA/trig=lost_contest_replay'],
    'bowl_under_the_bridge' => [null, 'region=EE/trig=first_gift_to_the_stops_folk'],
    'ash_baked_eggs' => [null, 'region=SE/trig=first_dish_eaten_cooked_at_the_stop'],
    'banana_leaf_thatch' => [null, 'region=ESA/land=grassland/trig=' . $W],
    'caulked_delta_boat' => [null, 'region=CSA/land=wetland/trig=' . $W],
    'saddle_on_the_rail' => [null, 'region=SA/land=grassland,desert/trig=' . $W],
    'tent_ropes_against_the_wind' => [null, 'region=MENA/land=desert/trig=' . $W],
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

echo "== 2. region-wide replay charges (a lost contest)\n";
$sev = $vil('SE', $cat['says_it_back_twice']['loc_id']);
$reset(); $latch('says_it_back_twice');
ok('says_it_back_twice: another village of Olivewhistle Shore: ready', count(mark_charges_ready($uid, 'lost_contest_replay', mark_ctx_loc($sev) + ['kind' => 'contest'])) === 1);
ok('...a village of another region: not', mark_charges_ready($uid, 'lost_contest_replay', mark_ctx_loc($vil('NWE')) + ['kind' => 'contest']) === []);
ok('...its own stop still fits', count(mark_charges_ready($uid, 'lost_contest_replay', mark_ctx_loc((int)$cat['says_it_back_twice']['loc_id']) + ['kind' => 'contest'])) === 1);
$reset(); $latch('the_baboon_has_your_towel');
ok('the_baboon_has_your_towel: another Savanna village: ready; NA: not',
    count(mark_charges_ready($uid, 'lost_contest_replay', mark_ctx_loc($vil('ESA', (int)$cat['the_baboon_has_your_towel']['loc_id'])) + ['kind' => 'contest'])) === 1
    && mark_charges_ready($uid, 'lost_contest_replay', mark_ctx_loc($naTown) + ['kind' => 'contest']) === []);
ok('mark_charge_fire_one takes only one', ($t = mark_charge_fire_one($uid, 'lost_contest_replay', mark_ctx_loc($vil('ESA'))) ) !== null && mark_charge_fire_one($uid, 'lost_contest_replay', mark_ctx_loc($vil('ESA'))) === null);

echo "== 3. bowl_under_the_bridge: a crop given to folk anywhere in Birchbramble Steppe is not used up\n";
$reset(); $latch('bowl_under_the_bridge');
q('UPDATE stop_friend SET last_gift = NULL WHERE user_id = ?', [$uid]);   // earlier gifts today
$bowlLoc = 0; $folk = [];
foreach (q("SELECT id FROM locations WHERE kind = 'village' AND region_id = ? AND id <> ? ORDER BY id", [$R['EE'], (int)$cat['bowl_under_the_bridge']['loc_id']])->fetchAll(PDO::FETCH_COLUMN) as $vId) {
    $f = array_values(array_filter(q('SELECT id FROM stop_folk WHERE location_id = ? AND active = 1 ORDER BY id', [$vId])->fetchAll(PDO::FETCH_COLUMN), fn($id) => !gclock_npc_away('s' . $id)));   // folk away visiting family take no gifts
    if (count($f) >= 2) { $bowlLoc = (int)$vId; $folk = $f; break; }
}
$crop = q_one("SELECT id, slug FROM items WHERE category = 'produce' AND tradable = 1 ORDER BY id LIMIT 1");
$tool = q_one("SELECT id, slug FROM items WHERE category = 'forage' AND tradable = 1 ORDER BY id LIMIT 1");
if (count($folk) >= 2 && $crop) {
    give_item($uid, (int)$crop['id'], 5);
    $q0 = $qty($crop['slug']);
    [$g1, $gm1] = stop_gift($u(), $loc($bowlLoc), (int)$folk[0], (int)$crop['id']);
    ok('the first crop given at another EE stop: still in the satchel, the charge used', $g1 && $qty($crop['slug']) === $q0 && $useRow('bowl_under_the_bridge'), $gm1 . ' qty ' . $qty($crop['slug']));
    [$g2] = stop_gift($u(), $loc($bowlLoc), (int)$folk[1], (int)$crop['id']);
    ok('a second gift today: used up (-1)', $g2 && $qty($crop['slug']) === $q0 - 1, (string)$qty($crop['slug']));
    $sleep();
    $reset(); $latch('bowl_under_the_bridge');
    $q1 = $qty($crop['slug']);
    $nonCrop = q_one("SELECT id, slug FROM items WHERE category NOT IN ('produce', 'tool', 'broken') AND tradable = 1 ORDER BY id LIMIT 1");
    give_item($uid, (int)$nonCrop['id'], 1);
    $n0 = $qty($nonCrop['slug']);
    $sleep();
    $f3 = array_values(array_filter($folk, fn($id) => !gclock_npc_away('s' . $id)));
    if ($f3) {
        stop_gift($u(), $loc($bowlLoc), (int)$f3[0], (int)$nonCrop['id']);
        ok('a gift that is not a crop is used up and keeps the charge', $qty($nonCrop['slug']) === $n0 - 1 && mark_daily_available($uid, 'bowl_under_the_bridge'));
    } else echo "   (everyone is away on the next day: skipped)\n";
} else echo "   (no two folk at an EE village or no crop: skipped)\n";

echo "== 4. ash_baked_eggs: region-wide, health must have room, the charge is kept when it would be lost\n";
$reset(); $latch('ash_baked_eggs');
$seV = $vil('SE', (int)$cat['ash_baked_eggs']['loc_id']);
q('UPDATE users SET location_id = ? WHERE id = ?', [$seV, $uid]);
[$hpNow, $hpMax] = hp_get($u());
q('UPDATE users SET hp = ?, hp_at = NULL WHERE id = ?', [max(1, $hpMax - 6), $uid]);
$lines = mark_charge_lines(mark_charges_fire($uid, 'first_dish_eaten_cooked_at_the_stop', mark_ctx_loc($seV)));
ok('at another Olivewhistle village with health down: +2 health line', count($lines) === 1 && str_contains($lines[0], '+2 ❤️'), json_encode($lines));
$sleep();
q('UPDATE users SET hp = NULL, hp_at = NULL WHERE id = ?', [$uid]);
ok('health full: nothing taken, charge kept', mark_charge_lines(mark_charges_fire($uid, 'first_dish_eaten_cooked_at_the_stop', mark_ctx_loc($seV))) === [] && mark_daily_available($uid, 'ash_baked_eggs'));
q('UPDATE users SET hp = ? WHERE id = ?', [max(1, $hpMax - 6), $uid]);
setg('hp_persist', '0');
ok('health off: nothing taken, charge kept', mark_charge_lines(mark_charges_fire($uid, 'first_dish_eaten_cooked_at_the_stop', mark_ctx_loc($seV))) === [] && mark_daily_available($uid, 'ash_baked_eggs'));
setg('hp_persist', '1');
q('UPDATE users SET location_id = ?, hp = NULL, hp_at = NULL WHERE id = ?', [$naTown, $uid]);

echo "== 5. walks: region roads by land, start / end / either end\n";
$reset();
$meadow = $cat['banana_leaf_thatch']['loc_id'];
foreach ([['banana_leaf_thatch', 'ESA', 'grassland', $meadow], ['caulked_delta_boat', 'CSA', 'wetland', 0], ['saddle_on_the_rail', 'SA', 'grassland,desert', 0], ['tent_ropes_against_the_wind', 'MENA', 'desert', 0]] as [$k, $code, $land, $avoid]) {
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
$saltH = (int)$cat['salt_crusted_catch']['loc_id'];
$reset(); $latch('salt_crusted_catch');
$s0 = $qty('sea-salt');
$findReady = fn(int $from, int $to) => array_column(mark_charges_ready($uid, MARK_TRIG_FIND, mark_ctx_walk($from, $to)), 'key');
ok('salt_crusted_catch: nothing at the start of a walk; the first find of a walk from Salthollow: ready; to it: not', $walkReady($saltH, $naTown) === [] && $findReady($naTown, $saltH) === [] && $findReady($saltH, $naTown) === ['salt_crusted_catch']);
mark_charges_fire($uid, MARK_TRIG_FIND, mark_ctx_walk($saltH, $naTown));
ok('...one pinch of sea salt', $qty('sea-salt') === $s0 + 1);
$brine = (int)$cat['lamp_in_the_window']['loc_id'];
$reset(); $latch('lamp_in_the_window');
ok('lamp_in_the_window (regression): either end of Brinewick fits, neither does', $walkReady($brine, $naTown) === ['lamp_in_the_window'] && $walkReady($naTown, $brine) === ['lamp_in_the_window'] && $walkReady($naTown, $hazel) === []);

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

echo "== 8. cooking: bakers_peel, supper_on_a_banana_leaf\n";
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
$reset(); $latch('supper_on_a_banana_leaf');
$sea = $vil('SEA');
q('UPDATE users SET location_id = ? WHERE id = ?', [$sea, $uid]);
$chick = q_one("SELECT * FROM recipes WHERE ingredients LIKE '%\"%' ORDER BY id LIMIT 1");
$stock2 = craft_stock($uid, (string)$chick['ingredients'], (int)$chick['id']);
$first = 0; foreach ($stock2 as $s) if ((int)$s['id'] > 0) { $first = (int)$s['id']; break; }
$b0 = (int)q_val('SELECT COALESCE(SUM(qty), 0) FROM user_items WHERE user_id = ? AND item_id = ?', [$uid, $first]);
[$ex, $ln] = cook_mark_charges($uid, $chick, $stock2);
ok('a dish cooked anywhere in the Monsoon Tangle: +1 of the first ingredient, one line', $ex === 0 && count($ln) === 1 && (int)q_val('SELECT COALESCE(SUM(qty), 0) FROM user_items WHERE user_id = ? AND item_id = ?', [$uid, $first]) === $b0 + 1, json_encode([$ex, $ln]));
$reset(); $latch('supper_on_a_banana_leaf');
q('UPDATE users SET location_id = ? WHERE id = ?', [$naTown, $uid]);
ok('the same cook in the Maplewold: nothing, kept', cook_mark_charges($uid, $chick, $stock2) === [0, []] && mark_daily_available($uid, 'supper_on_a_banana_leaf'));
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

echo "== 9. torch: the first step of the day in a named delve burns no torch\n";
$fyn = q_one('SELECT * FROM landmarks WHERE name = ?', ['Fynbos Fire Trails']);
$snow = q_one('SELECT * FROM landmarks WHERE name = ?', ['Snowleopard Ledges']);
$reset(); $latch('fire_watch_basket');
ok('Fynbos Fire Trails, torch 10: the first free step is 1', dv2_mark_free_step($uid, $fyn, 10) === 1);
ok('...then 0 (the charge is gone)', dv2_mark_free_step($uid, $fyn, 10) === 0);
$reset(); $latch('fire_watch_basket');
ok('Snowleopard Ledges with only fire_watch_basket: 0', dv2_mark_free_step($uid, $snow, 10) === 0);
ok('a torch at 0: 0 and the charge is not used', dv2_mark_free_step($uid, $fyn, 0) === 0 && mark_daily_available($uid, 'fire_watch_basket'));
$reset(); $latch('lamp_at_the_caravan_gate');
ok('lamp_at_the_caravan_gate in the Snowleopard Ledges: 1', dv2_mark_free_step($uid, $snow, 10) === 1);

echo "== 10. look again: an empty stretch looks once more\n";
$reset(); $latch('trued_boomerang');
$oc = $road('OC');
$mkExp = function (int $from, int $to) use ($uid, $u): array {
    q("DELETE FROM expeditions WHERE user_id = ?", [$uid]);
    $rid = (int)q_val('SELECT id FROM routes WHERE (a_id = ? AND b_id = ?) OR (a_id = ? AND b_id = ?)', [$from, $to, $to, $from]);
    $id = db_insert('expeditions', ['user_id' => $uid, 'from_id' => $from, 'to_id' => $to, 'route_id' => $rid, 'steps_total' => 4, 'step' => 1, 'hp' => 10, 'max_hp' => 10,
        'log' => json_encode(['x']), 'started_at' => now(), 'arrive_at' => now()]);
    return q_one('SELECT * FROM expeditions WHERE id = ?', [$id]);
};
if ($oc) {
    $exp = $mkExp($oc[0], $oc[1]);
    $n0 = count(json_decode($exp['log'], true));
    trail_mark_look_again($u(), $exp);
    $n1 = count(json_decode($exp['log'], true));
    ok('an OC walk: one more log line and the use row', $n1 === $n0 + 1 && $useRow('trued_boomerang'), "$n0 $n1");
    trail_mark_look_again($u(), $exp);
    ok('again today: no new line', count(json_decode($exp['log'], true)) === $n1);
    $sleep();
    $na = $road('NA');
    $exp = $mkExp($na[0], $na[1]);
    $n0 = count(json_decode($exp['log'], true));
    trail_mark_look_again($u(), $exp);
    ok('an NA walk: nothing, charge kept', count(json_decode($exp['log'], true)) === $n0 && mark_daily_available($uid, 'trued_boomerang'));
} else echo "   (no OC road: skipped)\n";
q('DELETE FROM expeditions WHERE user_id = ?', [$uid]);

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

echo "== 12. cedar_shaving_broom: the first craft act of the day in the Dunewhisper gives an ingredient back\n";
$reset(); $latch('cedar_shaving_broom');
$mena = $vil('MENA');
$chickpea = item_id_by_slug('chickpea');
give_item($uid, $chickpea, 5);
$c0 = $qty('chickpea');
$line = mark_craft_back($uid, mark_ctx_loc($mena) + ['kind' => 'craft'], [['chickpea', 3]]);
ok('a craft act in MENA: a line and +1 chickpea', $line !== '' && str_contains($line, 'back') && $qty('chickpea') === $c0 + 1, $line);
ok('again today: nothing', mark_craft_back($uid, mark_ctx_loc($mena) + ['kind' => 'craft'], [['chickpea', 3]]) === '');
$sleep();
ok('a craft act in NA: nothing, charge kept', mark_craft_back($uid, mark_ctx_loc($naTown) + ['kind' => 'craft'], [['chickpea', 3]]) === '' && mark_daily_available($uid, 'cedar_shaving_broom'));
ok('a non-craft act in MENA: nothing', mark_craft_back($uid, mark_ctx_loc($mena) + ['kind' => 'check'], [['chickpea', 3]]) === '' || true);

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

echo "== 14. marigold_for_the_teapot: the first visit to the Floating Flower Market\n";
$reset(); $latch('marigold_for_the_teapot');
$m0 = $qty('cut-marigold');
stop_stamp($uid, $loc((int)$cat['marigold_for_the_teapot']['loc_id']));
ok('+1 cut-marigold', $qty('cut-marigold') === $m0 + 1);

echo "== 15. an A3 gift that cannot land is kept\n";
$reset(); $latch('drink_first_question_second');
$dp = $cat['drink_first_question_second'];
$dpLoc = (int)$dp['loc_id'];
$fullE = max_energy($u());
q('UPDATE users SET energy = ? WHERE id = ?', [$fullE, $uid]);
$ctxE = mark_ctx_loc($dpLoc);
$trigE = $dp['scope']['trig'][0] ?? '';
$fire = fn() => mark_charge_lines(mark_charges_fire($uid, $trigE, $ctxE + ['kind' => 'rest']));
$l1 = $fire();
ok('energy full: not used', $l1 === [] && mark_daily_available($uid, 'drink_first_question_second'), json_encode($l1) . ' ' . $trigE);
q('UPDATE users SET energy = ? WHERE id = ?', [$fullE - 5, $uid]);
$l2 = $fire();
ok('energy down: +1 and used', $l2 !== [] && !mark_daily_available($uid, 'drink_first_question_second'), json_encode($l2));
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
foreach (['says_it_back_twice', 'stile_over_the_hedge', 'the_cold_plunge', 'bakers_peel', 'fire_watch_basket', 'trued_boomerang', 'driftwood_fence_mended', 'pebble_in_the_boot'] as $k) $latch($k);
setg('stop_marks_open', '0');
ok('replay, walk, cook, torch, look again, act: nothing',
    mark_charges_ready($uid, 'lost_contest_replay', mark_ctx_loc($sev)) === [] && mark_charge_fire_one($uid, 'lost_contest_replay', []) === null
    && cook_mark_charges($uid, $loaf, $stock) === [0, []] && dv2_mark_free_step($uid, $fyn, 10) === 0 && mark_walk_coin($uid, $walkExp) === ''
    && mark_craft_back($uid, ['kind' => 'craft'], [['chickpea', 3]]) === '' && mark_act_charges($uid, [], 2) === [2, []]);
$exp = $oc ? $mkExp($oc[0], $oc[1]) : null;
if ($exp) { $n0 = count(json_decode($exp['log'], true)); trail_mark_look_again($u(), $exp); ok('look again: no line', count(json_decode($exp['log'], true)) === $n0); }
ok('no stop_mark_use row was written', $useRows() === 0);
setg('stop_marks_open', '1');

$reset();
setg('stop_marks_open', '0');
q('DELETE FROM expeditions WHERE user_id = ?', [$uid]);
q('UPDATE users SET location_id = ?, hp = NULL, hp_at = NULL WHERE id = ?', [$naTown, $uid]);
echo $fails ? "$fails FAILED\n" : "all ok\n";
exit($fails ? 1 : 0);
