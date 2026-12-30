<?php
// Rework (3.1.0): the economy. Nothing can be bought and sold again, or bought, made and sold, at a profit; seeds, jars, orders, stalls, jobs, hybrids, old tools and the inn hearth.
//   php tests/economy5.php        (about 5 seconds, no server)
declare(strict_types=1);
require __DIR__ . '/rw_app.php';

$uid = rw_app();
foreach (['world', 'items', 'crafting', 'craft_mastery', 'jobs', 'flowers', 'pantry', 'tools', 'parts', 'breeding110', 'trade3004', 'town_social', 'gardens'] as $f) require_once APP_ROOT . "/includes/$f.php";
$id = static fn(string $slug): int => (int)q_val('SELECT id FROM items WHERE slug = ?', [$slug]);
$set = static function (string $k, string $v): void { set_setting($k, $v); setting('__reload__'); };
$u = rw_app_user();
ok('a new gnome has 100 Petals', (int)$u['coins'] === 100, (string)$u['coins']);

// ---- seeds and produce
$bad = [];
$n = 0;
foreach (crops5_all() as $slug => $c) {
    $p = q_one('SELECT s.base_price seed, i.base_price crop FROM plants p JOIN items s ON s.id = p.seed_item_id LEFT JOIN items i ON i.id = p.produce_item_id WHERE p.slug = ?', [$slug]);
    if (!$p || $p['crop'] === null) continue;   // white clover feeds the soil and gives no crop
    $n++;
    if ([(int)$p['crop'], (int)$p['seed']] !== crop5_prices($c) || 3 * (int)$p['crop'] <= (int)$p['seed'] || (int)$p['seed'] !== (int)round(1.2 * (int)$p['crop'])) $bad[] = $slug;
}
ok("seed and produce rule for all $n crops", $n === 108 && !$bad, implode(',', $bad));
$low = [];
foreach (crops5_all() as $slug => $c) if (($i = q_one('SELECT i.* FROM plants p JOIN items i ON i.id = p.produce_item_id WHERE p.slug = ?', [$slug])) && 3 * sell_price($i, $u) <= (int)q_val('SELECT s.base_price FROM plants p JOIN items s ON s.id = p.seed_item_id WHERE p.slug = ?', [$slug])) $low[] = $slug;
ok('three crops sold pay for more than one seed, at this week\'s prices', !$low, implode(',', $low));

// ---- the loops of the audit: buy and sell again; buy, make and sell. Own sums here, not the game's cap functions
$items = q("SELECT * FROM items WHERE category IN ('produce','flower','food','part','forage')")->fetchAll();
$recipes = q('SELECT * FROM recipes')->fetchAll();
$loops = static function (array $u, bool $full) use ($items, $recipes): array {
    $buy = [];   // the cheapest shelf (all discounts on) or stall (its lowest wobble), by slug
    foreach (q('SELECT id, slug FROM items')->fetchAll() as $i) {
        $ps = [];
        foreach (q('SELECT shop_id, MIN(price_min) p FROM shop_stock WHERE item_id = ? AND price_min > 0 GROUP BY shop_id', [$i['id']])->fetchAll() as $s) $ps[] = shop_price($u, (int)$s['p'], (int)$s['shop_id'], (int)$i['id']);
        if ($g = market_stall_goods()[$i['id']] ?? null) $ps[] = market_stall_price($g, 90);
        if ($ps) $buy[(string)$i['slug']] = min($ps);
    }
    $of = [];
    foreach ($recipes as $r) $of[(int)$r['output_item_id']][] = $r;
    $slug = q('SELECT id, slug FROM items')->fetchAll(PDO::FETCH_KEY_PAIR);
    for ($round = 0; $round < 3; $round++) foreach ($recipes as $r) {   // made things can be ingredients too
        $c = 0;
        foreach (json_decode((string)$r['ingredients'], true) as $s => $q) {
            $k = part_key((string)$s);
            $cs = array_filter(array_map(fn($x) => $buy[$x] ?? null, $k ? array_column(part_family_items($k[1], $k[0] === 'rare'), 'slug') : [$s]));
            if (!$cs) continue 2;
            $c += min($cs) * ($full ? max(1, (int)ceil($q * 0.75)) : $q);
        }
        $c /= $r['output_qty'] * ($full ? 1.15 : 1);
        $o = (string)$slug[(int)$r['output_item_id']];
        $made[$o] = min($made[$o] ?? INF, $c);
        $buy[$o] = min($buy[$o] ?? INF, $c);
    }
    $win = [];
    foreach ($items as $i) {
        if (!isset($buy[$i['slug']])) continue;
        $sell = sell_price_with_bonus($i, $u, $full ? 100 : 0, 1);
        if ($sell > max(1, $buy[$i['slug']])) $win[] = (isset($made[$i['slug']]) ? 'make ' : 'buy ') . $i['slug'] . ' ' . round($buy[$i['slug']], 1) . '>' . $sell;
    }
    return [count($buy), count($made ?? []), $win];
};
foreach ([['a new gnome, prices as they are', 0, 60, false], ['full mastery, prices at the top', 0, 80, true], ['full mastery, Charm 40, a 20% sale and every bonus, prices at the top', 40, 80, true]] as [$who, $charm, $pct, $full]) {
    if ($pct === 80) { $set('price_min_pct', '80'); $set('price_max_pct', '80'); }
    [$nb, $nm, $win] = $loops(($charm ? ['stat_charm' => $charm, 'ev_sale_until' => gmdate('Y-m-d H:i:s', time() + 3600)] : []) + $u, $full);
    ok("$who: 0 profits on $nb goods that can be bought or made ($nm made)", $nb > 200 && $nm > 100 && !$win, implode('; ', array_slice($win, 0, 8)));
}
$over = [];
foreach ($items as $i) if (sell_price_with_bonus($i, ['stat_charm' => 40] + $u, 100, 1) > (int)round((sell_price($i, null)) * 1.25) + 1) $over[] = $i['slug'];
ok('all bonuses together stop at +25%', !$over, implode(',', array_slice($over, 0, 8)));
$set('price_min_pct', '45');

// ---- jars
$bad = [];
$days = [];
$set('price_drift_on', '0');   // the plain 60% for both sides
$flat = static fn(string $s): int => sell_price(q_one('SELECT * FROM items WHERE slug = ?', [$s]));
foreach ($recipes as $r) {
    if ($r['category'] !== 'pantry') continue;
    $days[(int)round($r['cook_minutes'] / 1440)] = true;
    $in = 0;
    foreach (json_decode((string)$r['ingredients'], true) as $s => $q) $in += $q * $flat((string)$s);
    $out = (int)$r['output_qty'] * $flat((string)$r['slug']);
    if ($out > 1.5 * $in + (int)$r['output_qty']) $bad[] = $r['slug'] . ' ' . round($out / max(1, $in), 2);   // a jar's price is a whole number: one Petal of rounding each
}
ksort($days);
ok('no jar takes over 7 days', max(array_keys($days)) === 7, implode(',', array_keys($days)));
ok('jars add x1.5 at most', !$bad, implode(', ', array_slice($bad, 0, 8)));
$plot = (int)q_val('SELECT id FROM plots WHERE user_id = ?', [$uid]);
db_insert('garden_buildings', ['plot_id' => $plot, 'building' => 'kitchen', 'level' => 1, 'pantry' => 1, 'built_at' => now(), 'last_collect' => now()]);
$r = q_one("SELECT * FROM recipes WHERE slug = 'cranberry-cordial'");
$raw = 0;
foreach (json_decode((string)$r['ingredients'], true) as $s => $q) { give_item($uid, $id($s), $q); $raw += $q * sell_price(q_one('SELECT * FROM items WHERE slug = ?', [$s]), $u); }
$ok = pantry_start(rw_app_user(), $r, 1);
q('UPDATE users SET game_day = game_day + 7 WHERE id = ?', [$uid]);
pantry_collect_all(rw_app_user());
$have = (int)q_val('SELECT qty FROM user_items WHERE user_id = ? AND item_id = ?', [$uid, $r['output_item_id']]);
$sold = sell_to_shop(rw_app_user(), (int)$r['output_item_id'], max(1, $have), 1);
ok('a cordial, from the crop to the shop: 7 sleeps, under 1.5 times the crops', $ok[0] && $have > 0 && $sold[0] && $sold[2] <= 1.5 * $raw && $sold[2] > $raw, $ok[1] . " raw $raw jars $have sold " . ($sold[2] ?? 0));
$set('price_drift_on', '1');
ok('cordials keep their own room', pantry_kind($r) === 'cordial');
q("DELETE FROM garden_buildings WHERE plot_id = ? AND building = 'kitchen'", [$plot]);

// ---- crafting mastery, arrangements
ok('mastery takes 25% of the materials at most', craft_mastery_cut_pct(3) === 25 && craft_mastery_qty(8, 3) === 6);
ok('no florists', !q_val("SELECT 1 FROM shops WHERE shop_type = 'florist'") && !q_val("SELECT 1 FROM encyclopedia_entries WHERE title = 'The florists'"));
$fl = q("SELECT i.* FROM plants p JOIN items i ON i.id = p.produce_item_id WHERE p.kind = 'flower' ORDER BY i.id LIMIT 5")->fetchAll();
$stems = 0;
foreach ($fl as $f) { give_item($uid, (int)$f['id'], 1); $stems += (int)$f['base_price']; }
[$ok, $msg, $arr] = arrange_make(rw_app_user(), (string)array_key_first(VESSELS), array_combine(array_slice(VESSELS[array_key_first(VESSELS)][2], 0, 5), array_column($fl, 'id')));
$ai = $arr ? q_one('SELECT * FROM items WHERE id = ?', [$arr]) : null;
ok('an arrangement is worth 0.9 to 1.2 times its stems', $ok && $ai['base_price'] >= floor(0.9 * $stems) && $ai['base_price'] <= ceil(1.2 * $stems), $msg . " $stems");
if ($ai) {
    market_volume_add(market_vol_key($ai), 80);
    ok('selling arrangements lowers the price of every other one', market_price_parts(['id' => $arr + 1] + $ai)['vol'] >= 10);
}

// ---- old tools
give_item($uid, $id('garden-hoe'), 1);
$old = sell_to_shop(rw_app_user(), $id('worn-trowel'), 1, 1);
$best = sell_to_shop(rw_app_user(), $id('garden-hoe'), 1, 1);
ok('an old tool sells for a quarter of its price, the best one stays', $old[0] && $old[2] === intdiv((int)q_val("SELECT base_price FROM items WHERE slug = 'worn-trowel'"), 4) && !$best[0], $old[1] . ' ' . $best[1]);

// ---- orders and stalls
$check = static function (string $when) use ($uid): void {
    $bad = []; $n = 0; $kinds = [];
    $board = q("SELECT n.* FROM npcs n JOIN town_spots t ON t.id = n.fav_spot_id WHERE n.active = 1 AND n.traveller IS NULL")->fetchAll();
    foreach ($board as $npc) {
        if (!$o = npc_order($npc)) continue;
        $n++; $kinds[$o['kind']] = true;
        if ($o['kind'] === 'arrangement') continue;
        $iid = $o['item_id'];
        if ($iid > 0 && !goods_open($uid, $o['kind'] === 'dried' ? (int)(dried_cut_item(q_one('SELECT * FROM items WHERE id = ?', [$iid]))['id'] ?? 0) : $iid)) $bad[] = $o['item_name'];
        if ($iid > 0 && $o['coins'] !== (int)round(1.5 * $o['qty'] * (int)q_val('SELECT base_price FROM items WHERE id = ?', [$iid]))) $bad[] = $o['item_name'] . ' pays ' . $o['coins'];
    }
    ok("$when: $n orders (" . implode(', ', array_keys($kinds)) . ') ask for open goods and pay base x1.5', $n > 5 && !$bad, implode('; ', $bad));
    $bad = []; $n = 0;
    foreach (q('SELECT DISTINCT region FROM town_spots')->fetchAll(PDO::FETCH_COLUMN) as $town) foreach (market_stalls((string)$town) as $s) foreach ($s['goods'] as $g) {
        $n++;
        if (!goods_open($uid, (int)$g['item']['id']) || $g['item']['category'] === 'seed') $bad[] = $g['item']['slug'];
    }
    ok("$when: $n stall goods, all from open regions, no seeds", $n > 10 && !$bad, implode(',', $bad));
};
$check('day 1');
ok('goods of a closed region are closed', !goods_open($uid, $id('coffee')) && !goods_open($uid, $id('blueberry-jam')) && goods_open($uid, $id('radish')));
ok('no dish is ordered before there is a hearth', orders_open_goods($uid, orders_cycle()['cycle'])['meal'] === []);

// ---- the hearth of a mended inn
$inn = (int)q_val('SELECT id FROM locations WHERE slug = ?', [R5_SERVICE['NA']['inn']]);
$soup = q_one("SELECT * FROM recipes WHERE slug = 'green-pea-soup'");
give_item($uid, $id('pea'), 6); give_item($uid, $id('onion'), 2);
craft_recipes($uid, 'cooking');
$u = rw_app_user();
q('UPDATE users SET location_id = ?, energy = 20 WHERE id = ?', [$inn, $uid]);
$no = craft($u, (int)$soup['id'], 1);
ok('no Kitchen, the inn still broken: no cooking, and the line names the hearth', !$no[0] && str_contains($no[1], 'Honeybrook'), $no[1]);
for ($s = 1; $s <= 26 && !inn_hearths($uid); $s++) mend_debug_set($uid, 'NA', $s);
q('UPDATE users SET location_id = ?, energy = 20 WHERE id = ?', [$inn, $uid]);
$u = rw_app_user();
ok('mended: one pot room of a level 1 Kitchen', inn_hearths($uid) === [$inn] && kitchen_level($uid) === 1 && craft_stations($uid)['cooking'] === -1 && cook_pot_limit($u) === 3);
$yes = craft($u, (int)$soup['id'], 1);
$got = cook_collect_all($u);
ok('Green Pea Soup cooks at the hearth, ready at once the first time', $yes[0] && $got[0] && (int)q_val('SELECT qty FROM user_items WHERE user_id = ? AND item_id = ?', [$uid, $soup['output_item_id']]) === 1, $yes[1] . ' ' . $got[1]);
$u = rw_app_user();
$two = craft($u, (int)$soup['id'], 1);
ok('the second one takes its time', $two[0] && !cook_collect_all($u)[0], $two[1]);
q('UPDATE users SET location_id = home_village_id WHERE id = ?', [$uid]);
ok('away from the hearth there is no Kitchen', !inn_hearth($uid) && craft_stations($uid)['cooking'] === 0 && cook_pot_limit(rw_app_user()) === 0);
q('UPDATE users SET game_day = game_day + 14 WHERE id = ?', [$uid]);
rw_app_user();
ok('with a hearth, the next round may ask for meals', orders_open_goods($uid, orders_cycle()['cycle'])['meal'] !== []);
$check('later');

// ---- jobs
$u = rw_app_user();
$L = (int)$u['level'];
$d = job_offers($u, 'daily'); $w = job_offers($u, 'weekly');
ok('daily jobs pay 10% of a level, weekly 50%', $d && $w && job_xp_paid($d[0]) === share_xp(.10, $L) && job_xp_paid($w[0]) === share_xp(.50, $L));
ok('no monthly jobs', job_offers($u, 'monthly') === [] && !take_job($u, 'monthly', 1)[0] && !str_contains((string)q_val("SELECT body FROM encyclopedia_entries WHERE title = 'The Job Board'"), 'Monthly'));
$closed = [];
for ($k = 0; $k < 40; $k++) if (($x = resolve_job_reward('@treasure-seed:1', "t$k")[0]) && !crop5_open($uid, (string)q_val('SELECT slug FROM plants WHERE seed_item_id = ?', [$x]))) $closed[] = $x;
ok('a seed as a reward can always be planted', !$closed);
$take = take_job($u, 'daily', (int)$d[0]['template_id'], (string)$d[0]['target']);
$xp0 = (int)q_val('SELECT xp FROM users WHERE id = ?', [$uid]);
q("UPDATE user_jobs SET progress = qty WHERE user_id = ? AND period = 'daily'", [$uid]);
job_pay($uid, q_one("SELECT * FROM user_jobs WHERE user_id = ? AND period = 'daily' ORDER BY id DESC LIMIT 1", [$uid]));
ok('a finished daily job pays its share', $take[0] && (int)q_val('SELECT xp FROM users WHERE id = ?', [$uid]) - $xp0 === share_xp(.10, $L), $take[1]);

// the dailies help a mend: a crop of the shelves, one creature, a find of the Build; asked by that village's mender
require_once APP_ROOT . '/includes/mend.php';
$job = static fn(string $kind): ?array => array_values(array_filter(job_offers(rw_app_user(), 'daily'), fn($o) => $o['kind'] === $kind))[0] ?? null;
$menders = job_askers(rw_app_user());
ok('no find is asked for without the tool for it', $job('gather_item') === null);
give_item($uid, (int)q_val("SELECT id FROM items WHERE slug = 'hatchet'"), 1);
tool_cache_reset();
$calm = $job('defeat'); $crop = $job('plant_crop'); $find = $job('gather_item');
ok('three dailies, one of them "calm one creature"', count(job_offers(rw_app_user(), 'daily')) === 3 && $calm && $calm['qty'] === 1);
ok('a crop for the shelves and a find for the Build', $crop && $crop['target'] !== '' && crop5_open($uid, $crop['target']) && $find && job_can_find($uid, $find['target']), json_encode([$crop['title'] ?? '', $find['title'] ?? '']));
// a daily ends with the day: it asks to plant what is missing, and to pick only what is ripe
$plot = (int)q_val('SELECT id FROM plots WHERE user_id = ?', [$uid]);
$crow = q_one('SELECT * FROM plants WHERE slug = ?', [$crop['target']]);
$bed = static fn(): array => q('SELECT * FROM plot_tiles WHERE plot_id = ? AND tilled = 1 AND plant_id IS NULL ORDER BY id', [$plot])->fetchAll();
q("UPDATE user_jobs SET period_key = 'old' WHERE user_id = ?", [$uid]);
[$o] = take_job(rw_app_user(), 'daily', (int)$crop['template_id'], (string)$crop['target']);
$n0 = (int)current_job($uid, 'daily')['progress'];
$pairs = array_map(fn($t) => [$t['x'] . '-' . $t['y'], (int)$crow['seed_item_id']], array_slice($bed(), 0, (int)$crop['qty']));
give_item($uid, (int)$crow['seed_item_id'], count($pairs));
g5_do_plant($uid, $plot, $pairs);
$j = current_job($uid, 'daily');
ok('the crop job is done by planting that crop today', $o && $n0 === 0 && count($pairs) === (int)$crop['qty'] && $j['status'] === 'done', json_encode([$o, $n0, $j['progress'], $crop['qty']]));
q("UPDATE user_jobs SET status = 'active', progress = 0, stages_paid = 0 WHERE id = ?", [$j['id']]);   // the same job, not looked at before bed
$night = q_one('SELECT * FROM users WHERE id = ?', [$uid]);
q('UPDATE users SET game_day = game_day + 1, game_minute = 360 WHERE id = ?', [$uid]);
rwh_slept__pantry(['game_day' => (int)$night['game_day'] + 1], $uid);
ok('planted but not looked at before bed: it still pays in the morning', q_val('SELECT status FROM user_jobs WHERE id = ?', [$j['id']]) === 'done');
q('UPDATE users SET game_day = ?, game_minute = ? WHERE id = ?', [$night['game_day'], $night['game_minute'], $uid]); gclock_plot_clock(0, true);
ok('enough of it is growing: it is not asked for again', ($job('plant_crop')['target'] ?? '') !== $crop['target']);
for ($i = 0; $i < (int)$crow['sleeps'] + 2; $i++) { q('UPDATE plot_tiles SET moisture = 100, pest = NULL WHERE plot_id = ?', [$plot]); g5_do_water($uid, $plot, []); game_sleep($uid); }
ok('beds of other days do not count as planted today', job_planted($uid, $crop['target']) === 0, (string)job_planted($uid, $crop['target']));
$g = job_garden($uid); $pick = $job('harvest_crop');
ok('ripe now: the job is to pick it, no more than the beds hold', ($g['ripe'][$crop['target']] ?? 0) >= 2 && $pick && $pick['target'] === $crop['target'] && $pick['qty'] <= $g['ripe'][$crop['target']], json_encode([$g, $pick]));
$can = true;
for ($i = 0; $i < 12; $i++) { $g = job_garden($uid); foreach (job_offers(rw_app_user(), 'daily') as $o) {
    if ($o['kind'] === 'harvest_crop' && $o['qty'] > ($g['ripe'][$o['target']] ?? 0) || $o['kind'] === 'harvest' && $o['qty'] > $g['beds'] || $o['kind'] === 'water' && $o['qty'] > $g['dry']
        || $o['kind'] === 'deliver_crop' && $o['qty'] > ($g['ripe'][$o['target']] ?? 0) + job_has($uid, $o['target'])) $can = false;
} q('UPDATE users SET game_day = game_day + 1 WHERE id = ?', [$uid]); gclock_plot_clock(0, true); g5_forget(); }
ok('no daily asks the garden for more than it can give that day', $can);
ok('a mender asks, for a village of the region', $menders && !array_filter(array_merge(job_offers(rw_app_user(), 'daily'), job_offers(rw_app_user(), 'weekly')), fn($o) => !in_array($o['npc'], $menders, true)));
give_item($uid, (int)$find['target_item_id'], (int)$find['qty']);
ok('a find already in the satchel is not asked for', ($job('gather_item')['target'] ?? '') !== $find['target']);
give_item($uid, (int)$find['target_item_id'], -(int)$find['qty']);
q("UPDATE user_jobs SET period_key = 'old' WHERE user_id = ?", [$uid]);
[$o] = take_job(rw_app_user(), 'daily', (int)$find['template_id'], (string)$find['target']);
job_event($uid, 'gather', 'no-such-thing', 5); $n0 = (int)current_job($uid, 'daily')['progress'];
job_event($uid, 'gather', (string)$find['target'], (int)$find['qty']);
ok('only that find counts, and it finishes the job', $o && $n0 === 0 && current_job($uid, 'daily')['status'] === 'done');
$pay = static function (int $lv) use ($uid): int { q('UPDATE users SET level = ? WHERE id = ?', [$lv, $uid]); return array_values(array_filter(job_offers(rw_app_user(), 'daily'), fn($o) => $o['kind'] === 'defeat'))[0]['reward_coins']; };
ok('jobs pay by level', [$pay(1), $pay(50), $pay(100)] === [job_petals(80, 1), job_petals(80, 50), job_petals(80, 100)] && $pay(100) > 8 * $pay(1), $pay(1) . ' ' . $pay(100));
foreach (R5 as $k => $code) {
    mend_debug_set($uid, $code, 26, true);
    $left = job_mend_code(rw_app_user());
    if ($k < 4 && $left !== R5[$k + 1]) ok("$code mended: the next region asks", false, $left);
}
ok('with everything mended the board still has three dailies', job_mend_code(rw_app_user()) === '' && count(job_offers(rw_app_user(), 'daily')) === 3);

// ---- supper: home cooking after 18:00 gives a tenth of the bar more in the morning, once
$sleep = static function () use ($uid): array { $r = game_sleep($uid); return isset($r['supper']) || in_array('pantry', RW_MODULES, true) ? $r : rwh_slept__pantry($r, $uid); };
$eat = static function (int $minute) use ($uid): void { q('UPDATE users SET game_minute = ?, energy = 5 WHERE id = ?', [$minute, $uid]); job_event($uid, 'eat', 'green-pea-soup', 1, ['homecooked' => true, 'tier' => 'snack']); };
$bar = static fn(): array => [(int)q_val('SELECT energy FROM users WHERE id = ?', [$uid]), max_energy(q_one('SELECT * FROM users WHERE id = ?', [$uid]))];
$eat(1000); $a = $sleep(); [$e1, $m1] = $bar();
$eat(1100); $had = pantry_supper_had($uid); $b = $sleep(); [$e2, $m2] = $bar();
$c = $sleep(); [$e3, $m3] = $bar();
ok('lunch is not supper, supper is, and it counts once', !isset($a['supper']) && $e1 === $m1 && $had && $b['supper'] === (int)round($m2 / 10) && $e2 === $m2 + $b['supper'] && !isset($c['supper']) && $e3 === $m3, "$e1/$m1 $e2/$m2 $e3/$m3");

// ---- hybrids
$h = q_one('SELECT * FROM hybrids WHERE enabled = 1 LIMIT 1');
$chance = static function (int $lv) use ($uid, $plot, $h): int { q('UPDATE users SET level = ? WHERE id = ?', [$lv, $uid]); return breeding110_chance($plot, $h); };
ok('hybrids open at level 13, 15% a harvest, more at 70 and 90', breeding110_min_level() === 13 && [$chance(13), $chance(70), $chance(90)] === [15, 23, 30] && str_contains(breeding110_page_hint(), 'level 13'));

rw_app_end();
