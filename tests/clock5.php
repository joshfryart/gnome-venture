<?php
// The rework's clock (design.md section 13): sleep, naps, food, energy costs, the tired cap, 02:00, mornings, market day, boosts, and no energy from anywhere else.
// Usage: php tests/clock5.php
require __DIR__ . '/rw_app.php';

$GLOBALS['slept'] = [];
/** Any module may hang on the end of a night: this stands in for one. */
if (!function_exists('rwh_slept__crop_art')) { function rwh_slept__crop_art(array $res, int $uid): array { $GLOBALS['slept'][] = [$res['game_day'], $uid]; return $res; } }

$uid = rw_app();
foreach (['landmarks', 'games', 'events', 'market100', 'trail_camps', 'pal_jobs', 'gnome', 'health', 'world', 'homestead'] as $f) if (is_file(APP_ROOT . "/includes/$f.php")) require_once APP_ROOT . "/includes/$f.php";
$set = function (array $v) use ($uid): array {
    q('UPDATE users SET ' . implode(' = ?, ', array_keys($v)) . ' = ? WHERE id = ?', [...array_values($v), $uid]);
    return rw_app_user();
};
$en = fn(): int => (int)q_val('SELECT energy FROM users WHERE id = ?', [$uid]);
$tick = fn(): int => gclock_user_tick($uid);
$max = max_energy(rw_app_user());
$rough = gclock_rough_pct(rw_app_user());   // 50, or 100 once the "sleep anywhere" level is reached

echo "== ten sleeps in a minute\n";
$shop = (int)q_val('SELECT MIN(id) FROM shops'); shop_restock($shop);
$real = time(); $days = $weeks = $marks = $stock = $market = [];
for ($i = 0; $i < 15; $i++) {
    $days[] = game_day(); $weeks[] = job_period_key('weekly'); $marks[] = landmark_day();
    if (market_day_on()) $market[] = (int)rw_app_user()['game_day'];
    shop_restock($shop); $stock[] = q_val('SELECT last_restock FROM shops WHERE id = ?', [$shop]);
    game_sleep($uid); rw_app_user();
}
ok('it took under a minute', time() - $real < 60);
ok('daily keys: a new one every sleep', count(array_unique($days)) === 15 && count(array_unique($marks)) === 15);
ok('weekly key: three weeks in 15 days', count(array_unique($weeks)) === 3, implode(' ', array_unique($weeks)));
ok('shops restock every morning', count(array_unique($stock)) === 15);
ok('market day is every 7th day (game_day counts from 0)', count($market) === 2 && $market[1] - $market[0] === 7 && $market[0] % 7 === 6 && market_days_until() === (mk_market_dow() - mk_weekday(mk_date()) + 7) % 7, implode(' ', $market));
ok('the slept hook ran for each', count($GLOBALS['slept']) === 15 && $GLOBALS['slept'][0][1] === $uid, (string)count($GLOBALS['slept']));

echo "== a phone clock that was changed\n";
q("UPDATE shops SET last_restock = '2031-01-01 06:00:00' WHERE id = ?", [$shop]);
q('UPDATE shop_stock SET current_stock = 0, restock_chance = 100 WHERE shop_id = ?', [$shop]);
shop_restock($shop);
ok('a restock stamped years ahead still restocks', (int)q_val('SELECT MIN(current_stock) FROM shop_stock WHERE shop_id = ?', [$shop]) > 0);
q('UPDATE shop_stock SET current_stock = 0 WHERE shop_id = ?', [$shop]); shop_restock($shop);
ok('...once a morning', (int)q_val('SELECT MAX(current_stock) FROM shop_stock WHERE shop_id = ?', [$shop]) === 0);
$end = time() + 366 * 86400;   // a job with one hour left, on a clock that then goes back a year
$job = db_insert('ppal_jobs', ['user_id' => $uid, 'pal_uid' => 'x', 'kind' => 'trip', 'started_at' => gmdate('Y-m-d H:i:s', $end - 7200), 'ends_at' => gmdate('Y-m-d H:i:s', $end)]);
$set(['pal_real_at' => $end - 3600]);
gclock_freeze_pals_real($uid);
$left = strtotime(q_val("SELECT ends_at FROM ppal_jobs WHERE user_id = ? AND pal_uid = 'x'", [$uid]) . ' UTC') - time();
ok('a pal job keeps its hour', abs($left - 3600) <= 2, (string)$left);
q("DELETE FROM ppal_jobs WHERE pal_uid = 'x'");

echo "== 01:59, 02:00, 06:01\n";
$d = (int)$set(['game_minute' => 1559, 'energy' => 1])['game_day']; $t = $tick();
ok('01:59: still up', !gclock_night_end(rw_app_user()) && $tick() === $t);
game_sleep($uid); $u = rw_app_user();
ok('a sleep at 01:59 gives the whole bar at 06:00', (int)$u['game_day'] === $d + 1 && (int)$u['game_minute'] === 360 && $en() === $max, $en() . '/' . $max);
$set(['game_minute' => 1560, 'energy' => 1]);
ok('02:00: asleep where they stand', gclock_crew_mornings(rw_app_user()));
$u = rw_app_user();
ok("...06:00 of the next day, $rough% energy", (int)$u['game_day'] === $d + 2 && (int)$u['game_minute'] === 360 && abs($en() - $max * $rough / 100) <= 1, $en() . '/' . $max);
$set(['game_minute' => 1801, 'energy' => $max]); $t = $tick();
game_sleep($uid, 50); $u = rw_app_user();
ok('06:01 after a night up: the clock does not go back', $tick() >= $t && (int)$u['game_day'] === $d + 3, $tick() . ' < ' . $t);
ok('...and a rough night never takes energy away', $en() === $max);
$set(['game_minute' => 1600]);
$ex = db_insert('expeditions', ['user_id' => $uid, 'from_id' => 1, 'to_id' => 2, 'route_id' => 1, 'steps_total' => 3, 'hp' => 10, 'max_hp' => 10, 'encounter' => '{"slug":"x"}', 'started_at' => now(), 'arrive_at' => now()]);
ok('a creature in the way keeps them awake', !gclock_night_end(rw_app_user()));
$o = gclock_rest_options(rw_app_user());
ok('...and shuts the camp', array_column($o, 'key') === ['camp_sleep', 'camp_nap'] && !$o[0]['ok'] && !$o[1]['ok']);
q('UPDATE expeditions SET encounter = NULL WHERE user_id = ?', [$uid]);
$o = gclock_rest_options(rw_app_user());
ok('on the road: a free camp', $o[0]['ok'] && $o[0]['pct'] === $rough, json_encode($o[0]));
$t = $tick(); [$rok] = gclock_rest($uid, 'camp_sleep');
ok('...without any gear', $rok && $tick() > $t);
q('DELETE FROM expeditions WHERE user_id = ?', [$uid]);

echo "== tired\n";
$pct = fn(int $m): int => game_surcharge_pct($set(['game_minute' => $m]));
$late = game_tired_from(['game_minute' => 1320, 'id' => $uid]) === 1440;
ok('22:00 +10%, never over 40%', $pct(1319) === 0 && ($late || $pct(1320) === 10) && $pct(1500) <= 40 && $pct(1559) <= 40 && $pct(1700) === 40, $pct(1320) . ' ' . $pct(1559) . ' ' . $pct(1700));

echo "== naps\n";
$set(['game_minute' => 360, 'energy' => 0, 'nap_count' => 0]); game_sleep($uid); $set(['energy' => 0]);
$p1 = gclock_nap_pct(rw_app_user()); game_nap($uid); $e1 = $en(); rw_app_user(); $p2 = gclock_nap_pct(rw_app_user()); game_nap($uid); $e2 = $en() - $e1; rw_app_user();
ok("two naps: $p1% and $p2%", in_array($p1, [40, 50], true) && in_array($p2, [20, 40, 50], true) && abs($e1 - $max * $p1 / 100) <= 1 && abs($e2 - $max * $p2 / 100) <= 1, "$e1 $e2");
$set(['energy' => 0]);
ok('a third nap is refused', gclock_nap_full(rw_app_user()) && !gclock_rest($uid, 'home_nap')[0] && $en() === 0);
game_sleep($uid);
ok('...until they sleep', !gclock_nap_full(rw_app_user()));

echo "== no energy from anywhere else\n";
$set(['energy' => 3, 'hp' => 1]);
foreach (['energy:5', 'community'] as $fx) { apply_event_effect(rw_app_user(), $fx); ok("event $fx", $en() === 3, (string)$en()); }
ok('games', game_energy_cap() === 0 && game_energy($uid, true) === '' && $en() === 3);
ok('waiting at a camp', tc_wait_energy(120) === 0);
$haven = q_one("SELECT * FROM landmarks WHERE kind = 'haven' LIMIT 1");
$set(['location_id' => (int)$haven['location_id'], 'hp' => 1, 'coins' => 500]);
ok('a haven has a camp too', array_column(gclock_rest_options(rw_app_user()), 'key') === ['camp_sleep', 'camp_nap']);
[$r] = haven_act(rw_app_user(), (int)$haven['id'], 'rest');
ok('a haven fire mends health only', $r && $en() === 3 && (int)rw_app_user()['hp'] > 1, (string)$en());
$t = (int)rw_app_user()['game_day'];
[$r] = haven_act(rw_app_user(), (int)$haven['id'], 'stay'); $u = rw_app_user();
ok('a haven bed is a real night', $r && (int)$u['game_day'] === $t + 1 && $en() === $max && (int)$u['coins'] === 480);

echo "== boosts last until you sleep\n";
$set(['buff' => 'fortune:2', 'buff_until' => gclock_boost_until(30)]);
apply_event_effect(rw_app_user(), 'tbuff:fortune:3:120');
$has = array_filter(array_intersect_key(rw_app_user(), array_flip(['buff', 'ev_stat', 'town_stat'])));
ok('two boosts are on', count($has) >= 2, json_encode($has));
game_sleep($uid);
$has = array_filter(array_intersect_key(rw_app_user(), array_flip(['buff', 'buff2', 'ev_stat', 'town_stat', 'town_until', 'ev_until', 'buff_until'])));
ok('...and gone in the morning', !$has, json_encode($has));

echo "== food\n";
$u = rw_app_user(); $more = rw_fn('level_count') ? level_count($u, 'energy_food') : 0;
$want = fn(int $p): int => max(1, (int)round($max * $p * (100 + 10 * $more) / 10000));
$by = [];
foreach (q("SELECT * FROM items WHERE category = 'food' ORDER BY id")->fetchAll() as $it) { $k = gclock_food_kind($it); $by[$k] ??= $it; }
foreach (['snack' => 10, 'meal' => 25, 'feast' => 50] as $k => $p) ok("$k gives $p%", isset($by[$k]) && gclock_food_energy($u, $by[$k], 4) === $want($p), isset($by[$k]) ? (string)gclock_food_energy($u, $by[$k], 4) : 'no such food');
ok('shop-bought 5%', gclock_food_energy($u, ['slug' => 'bought-x', 'category' => 'food', 'id' => 0], 4) === $want(5));
ok('a raw crop keeps its own number', gclock_food_energy($u, ['slug' => 'radish', 'category' => 'produce', 'id' => 0], 2) === 2);
for ($i = 0; $i < 3; $i++) { ok('meal ' . ($i + 1) . ' fits', gclock_food_full(rw_app_user(), $by['meal']) === ''); gclock_food_eaten(rw_app_user(), $by['meal']); }
$u = rw_app_user();
ok('the 4th does not, a snack does', gclock_food_full($u, $by['meal']) !== '' && gclock_food_full($u, $by['feast']) !== '' && gclock_food_full($u, $by['snack']) === '');
game_sleep($uid);
ok('...until tomorrow', gclock_food_full(rw_app_user(), $by['meal']) === '');

echo "== what things cost\n";
$row = fn(string $w): array => array_map(fn($c) => game_action_energy($w, $c), R5);
ok('gather and walk by region', $row('gather') === [1, 1, 2, 2, 3] && $row('walk') === [1, 1, 2, 2, 3]);
ok('wander 1, delve 2, lair 4', $row('wander') === [1, 1, 1, 1, 1] && $row('delve') === [2, 2, 2, 2, 2] && $row('lair') === [4, 4, 4, 4, 4]);
ok('a tool one tier up takes 1 off, never under 1', game_action_energy('gather', R5[4], 6) === 2 && game_action_energy('gather', R5[2], 4) === 1 && game_action_energy('gather', R5[0], 5) === 1 && game_action_energy('gather', R5[4], 5) === 3);

echo "== level keys\n";
if (LEVEL_UNLOCKS) {
    $known = array_column(array_merge(...array_values(LEVEL_UNLOCKS)), 0);
    ok('every key is in the level table', !array_diff(GAME_LEVEL_KEYS, $known), implode(' ', array_diff(GAME_LEVEL_KEYS, $known)));
}

echo "== where to rest\n";
$home = (int)$u['home_village_id'];
$set(['location_id' => $home]);
ok('home: the hovel', array_column(gclock_rest_options(rw_app_user()), 'key') === ['home_sleep', 'home_nap']);
$set(['location_id' => (int)q_val("SELECT id FROM locations WHERE slug = 'v-na-1-2'")]);
$o = array_column(gclock_rest_options(rw_app_user()), null, 'key');
ok('a village: inn, chores, bench, villager', isset($o['inn_pay'], $o['inn_chores'], $o['bench'], $o['bench_nap'], $o['villager']) && $o['bench']['pct'] === $rough && $o['inn_pay']['pct'] === 100);
$set(['energy' => 0]); gclock_rest($uid, 'bench');
ok("a bench gives $rough%", abs($en() - $max * $rough / 100) <= 1, $en() . '/' . $max);
ok('no shop sells camping gear', !q_val('SELECT 1 FROM shop_stock WHERE item_id = ?', [gclock_gear_item_id()]));

echo "== no real clock left in the rules\n";
require_once APP_ROOT . '/includes/npc_life.php';
$wren = q_one("SELECT * FROM npcs WHERE traveller IS NOT NULL AND traveller <> 'gourmand' AND active = 1 ORDER BY id LIMIT 1");
$stops = [];
for ($i = 0; $i < 5; $i++) { $set(['game_minute' => 400]); $a = traveller_stop($wren); $set(['game_minute' => 800]); $stops[] = $a['town']; $stops[] = traveller_stop($wren)['town']; game_sleep($uid); rw_app_user(); }
ok('a traveller moves on at noon and overnight', count(array_unique($stops)) === count(traveller_towns()) && $stops[0] !== $stops[1] && $stops[1] !== $stops[2], implode(' ', $stops));
/* A day, week or month taken from the phone ("date('Y-m-d')" with no time given) in a rule. Every file that still has one is listed here with its reason; a new one fails. */
$allowed = [
    'contests.php' => 'carving, hidden', 'place_ui.php' => 'upkeep of an adopted stop, hidden', 'stop_adopt.php' => 'the same', 'trail_sights_6.php' => 'shared sights, hidden', 'puzzles.php' => 'tournaments, hidden', 'jigsaw.php' => 'website branch', 'gifsaw.php' => 'tournaments, hidden',
    'pfight_game.php' => 'website branch', 'layout.php' => 'website footer', 'account.php' => 'mail, website', 'settings_transfer.php' => 'file name', 'updater.php' => 'file name', 'code_edit.php' => 'file name',
];
$hits = [];
foreach ([...glob(APP_ROOT . '/*.php'), ...glob(APP_ROOT . '/includes/*.php')] as $f) {
    if (isset($allowed[basename($f)])) continue;
    foreach (file($f) as $n => $line) {
        $line = preg_replace("~function_exists\\('gclock_my_date'\\) \\? gclock_my_date\\(\\) : date\\('Y-m-d'\\)~", '', $line);
        if (preg_match_all("~(?<![\\w>\$])(?:gm)?date\\('([^']*)'\\)~", $line, $m)) foreach ($m[1] as $fmt) if (!str_contains($fmt, 's') && $fmt !== 'r') $hits[] = basename($f) . ':' . ($n + 1);
    }
}
ok('no rule reads the day from the phone', !$hits, implode(' ', $hits));

echo "== long jobs run late, nothing waits for the morning\n";
ok('a block and a shift are two hours', gclock_time_cost('repair') === 120 && gclock_time_cost('shift') === 120);
$t = (int)$set(['game_minute' => 1300])['game_day'] * 1440 + 1300;
gclock_charge($uid, 'repair');
ok('21:40 + 2 h = 23:40', $tick() === $t + 120 && gclock_busy_minutes($uid) === 0);
rw_app_end();
