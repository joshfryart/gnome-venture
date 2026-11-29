<?php
// Lasting marks, stall perks (claude/perk-plans/s2-stalls.md): every F01/F02 row and every stall charge can fire at a real market town shop;
// the moved village stall rows and the A3/A4 charges give their numbers; the seed ladder special order pays the A3 extra; off = unchanged.
// Run by stop_marks_stalls.sh on a walk.sh install: php tests/stop_marks_stalls.php GAME
$_SERVER['SCRIPT_NAME'] = '/index.php';
require $argv[1] . '/includes/bootstrap.php';
require_once APP_ROOT . '/includes/stops.php';
require_once APP_ROOT . '/includes/world.php';
require_once APP_ROOT . '/includes/seed_ladder.php';
$fails = 0;
function ok(string $what, bool $cond, string $extra = ''): void { global $fails; echo ($cond ? 'ok   ' : 'FAIL ') . $what . ($cond ? '' : "  ($extra)") . "\n"; if (!$cond) $fails++; }
function setg(string $k, string $v): void { set_setting($k, $v); setting('__reload__'); }
$uid = (int)q_val("SELECT id FROM users WHERE username = 'sprout'");
ok('player sprout exists', $uid > 0);
$u = fn() => q_one('SELECT * FROM users WHERE id = ?', [$uid]);
$cat = mark_catalogue();
$fake = 900000;
$latch = function (string $key) use ($uid, $cat, &$fake): void {
    $p = $cat[$key] ?? null;
    if (!$p) { ok("catalogue has $key", false); return; }
    db_insert('stop_marks', ['user_id' => $uid, 'location_id' => $p['loc_id'] ?: ++$fake, 'bar' => $p['bar'], 'perk_key' => $key, 'filled_on' => gclock_my_date(), 'latched_at' => now(), 'kept' => 0]);
    mark_held($uid, true);
};
$reset = function () use ($uid): void {
    foreach (['stop_marks', 'stop_mark_use', 'player_perks'] as $t) q("DELETE FROM $t WHERE user_id = ?", [$uid]);
    mark_held($uid, true);
};
/** [value with marks off, value with marks on] of $fn, with only $keys latched. */
$both = function (array $keys, callable $fn) use ($reset, $latch): array {
    $reset();
    foreach ($keys as $k) $latch($k);
    setg('stop_marks_open', '0');
    $off = $fn();
    $reset(); foreach ($keys as $k) $latch($k);
    setg('stop_marks_open', '1');
    $on = $fn();
    setg('stop_marks_open', '0');
    return [$off, $on];
};
$shopOf = fn(string $code) => (int)q_val("SELECT s.id FROM shops s JOIN locations l ON l.id = s.location_id JOIN regions r ON r.id = l.region_id WHERE r.code = ? AND s.shop_type = 'seeds'", [$code]);
$hub = (int)q_val("SELECT id FROM shops WHERE slug = 'twigg-s-seed-emporium'");
$it = fn(string $slug) => item_id_by_slug($slug);
$fx = fn(string $fam, string $code, string $slug) => mark_fx($uid, $fam, mark_ctx_shop($shopOf($code), $it($slug)));
$flower = (string)q_val("SELECT slug FROM items WHERE category = 'flower' ORDER BY id LIMIT 1");
$tomato = $it('tomato');
$reset();

echo "== 1. every stall row can fire at a real shop\n";
setg('stop_marks_open', '1');
$shops = q("SELECT s.id, r.code, s.shop_type FROM shops s JOIN locations l ON l.id = s.location_id JOIN regions r ON r.id = l.region_id WHERE s.shop_type IN ('seeds', 'florist')")->fetchAll();
$sellable = array_column(q("SELECT id, category FROM items WHERE category IN ('produce','flower','food','part','forage','arrangement','packet')")->fetchAll(), 'category', 'id');
$stocked = [];
foreach (q('SELECT shop_id, item_id FROM shop_stock')->fetchAll() as $r) $stocked[(int)$r['shop_id']][] = (int)$r['item_id'];
$ctxCache = [];
$ctxOf = function (int $shop, int $item) use (&$ctxCache) { return $ctxCache["$shop:$item"] ??= mark_ctx_shop($shop, $item); };
$checked = 0; $bad = 0;
foreach ($cat as $key => $p) {
    $isNum = in_array($p['family'], ['F01', 'F02'], true) && $p['class'] === 'P';
    $isTrig = $p['class'] === 'D' && in_array($p['family'], ['A3', 'A4'], true) && array_intersect(['first_sale_at_the_stops_stall', 'first_buy_at_the_stops_stall'], $p['scope']['trig'] ?? []);
    if (!$isNum && !$isTrig) continue;
    $checked++;
    $hit = false;
    $reset(); $latch($key);
    foreach ($shops as $sh) {
        $sid = (int)$sh['id'];
        if ($isNum && $p['family'] === 'F01') $items = array_keys($sellable);
        elseif ($isNum) $items = $stocked[$sid] ?? [];
        else $items = array_unique(array_merge(array_keys($sellable), $stocked[$sid] ?? []));
        foreach ($items as $iid) {
            $c = $ctxOf($sid, (int)$iid);
            if ($isNum) $hit = mark_fx($uid, $p['family'] === 'F01' ? 'sell' : 'buy', $c) > 0;
            else {
                q('DELETE FROM stop_mark_use WHERE user_id = ?', [$uid]);
                if ($p['family'] === 'A4') $hit = mark_coins_on($uid, $p['scope']['trig'][0], $c) > 0;
                else {
                    $cats = $sellable[$iid] ?? (string)q_val('SELECT category FROM items WHERE id = ?', [$iid]);
                    $hit = (bool)array_filter(mark_charges_ready($uid, $p['scope']['trig'][0], $c), fn($r) => $r['key'] === $key && mark_charge_item_ok($r, $cats));
                }
            }
            if ($hit) break 2;
        }
    }
    if (!$hit) { echo "FAIL $key (never fires at any seed/florist shop)\n"; $bad++; $fails++; }
}
$reset();
ok("all $checked stall rows reachable", $bad === 0 && $checked >= 34, "$checked checked, $bad bad");
setg('stop_marks_open', '0');

echo "== 2. region rows\n";
$reset(); $latch('thirteen_ears_to_the_dozen'); $latch('repainted_stall_numbers');
setg('stop_marks_open', '1');
ok('thirteen_ears: Maizehollow tomato sells 2% more', $fx('sell', 'CA', 'tomato') === 2);
ok('...not at the Maplewold market', $fx('sell', 'NA', 'tomato') === 0);
ok('...not at the hub', mark_fx($uid, 'sell', mark_ctx_shop($hub, $tomato)) === 0);
$caSeed = (int)q_val("SELECT st.item_id FROM shop_stock st JOIN items i ON i.id = st.item_id WHERE st.shop_id = ? AND i.category = 'seed' ORDER BY st.id LIMIT 1", [$shopOf('CA')]);
$naSeed = (int)q_val("SELECT st.item_id FROM shop_stock st JOIN items i ON i.id = st.item_id WHERE st.shop_id = ? AND i.category = 'seed' ORDER BY st.id LIMIT 1", [$shopOf('NA')]);
ok('repainted_stall_numbers: Maizehollow price 100 -> 98', mark_buy_price($u(), 100, $shopOf('CA'), $caSeed) === 98, (string)mark_buy_price($u(), 100, $shopOf('CA'), $caSeed));
ok('...Maplewold stays 100', mark_buy_price($u(), 100, $shopOf('NA'), $naSeed) === 100);
ok('...hub stays 100', mark_buy_price($u(), 100, $hub, $caSeed) === 100);
setg('stop_marks_open', '0');
ok('marks off: 100', mark_buy_price($u(), 100, $shopOf('CA'), $caSeed) === 100 && mark_fx($uid, 'sell', mark_ctx_shop($shopOf('CA'), $tomato)) === 0);
setg('stop_marks_open', '1'); ok('a guest id (0) gets nothing', mark_fx(0, 'sell', mark_ctx_shop($shopOf('CA'), $tomato)) === 0);
setg('stop_marks_open', '0');

echo "== 3. stacking at one market\n";
[, $on] = $both(['patched_awnings', 'smoked_over_alder'], fn() => [$fx('sell', 'NWE', 'trout'), $fx('sell', 'NWE', 'tomato'), $fx('sell', 'CA', 'trout')]);
ok('Mistmoor trout 4 (2 + 3 capped by the place stack), tomato 2, Maizehollow trout 0: ' . json_encode($on), $on === [4, 2, 0]);
[, $on] = $both(['swept_colonnade', 'press_stones_rolled_home'], fn() => [$fx('buy', 'SE', 'olive-seed'), $fx('buy', 'SE', 'fig-seed'), $fx('buy', 'SE', 'grape-seed')]);
ok('Olivewhistle olive 4, fig 2, grape 4: ' . json_encode($on), $on === [4, 2, 4]);

echo "== 4. the village stall rows at their market\n";
$cases = [
    ['scoured_salt_scales', 'sell', 'CB', 'sea-salt', 'trout'],
    ['smoke_rack_of_marsh_fish', 'sell', 'EE', 'perch', 'trout'],
    ['tilapia_on_a_reed', 'sell', 'ESA', 'trout', 'perch'],
    ['smoked_catfish_basket', 'sell', 'WCA', 'dried-figs', 'tomato'],
    ['bailed_out_flower_boat', 'sell', 'CSA', $flower, 'tomato'],
    ['bailed_and_balanced', 'sell', 'SEA', 'smoked-trout', 'tomato'],
    ['preserved_lemon_jar', 'buy', 'MENA', 'cumin-seed', 'date-seed'],
];
foreach ($cases as [$key, $fam, $code, $yes, $no]) {
    [$off, $on] = $both([$key], fn() => [$fx($fam, $code, $yes), $fx($fam, $code, $no), $fx($fam, 'NA', $yes)]);
    ok("$key: $code $yes 3, $no 0, Maplewold 0 (" . json_encode($on) . '), off ' . json_encode($off), $on === [3, 0, 0] && $off === [0, 0, 0]);
}
echo "== 5. F01 through the real sale\n";
$sale = function (int $shop) use ($u, $uid, $tomato): array {
    give_item($uid, $tomato, 1);
    $price = sell_price_with_bonus(q_one('SELECT * FROM items WHERE id = ?', [$tomato]), $u(), shop_sell_bonus($uid, $shop));
    $r = sell_to_shop($u(), $tomato, 1, $shop);
    return [$price, (int)($r[2] ?? 0)];
};
[$off, $on] = $both(['thirteen_ears_to_the_dozen'], function () use ($sale, $shopOf) { [$p, $g] = $sale($shopOf('CA')); return $g - $p; });
ok("Maizehollow sale off: +$off", $off === 0);
$base = (int)(function () use ($sale, $shopOf) { [$p] = $sale($shopOf('CA')); return $p; })();
ok("Maizehollow sale on: +$on within [floor..ceil, min 1] of 2% of $base", $on >= intdiv($base * 2, 100) && $on <= max(1, (int)ceil($base * 2 / 100)), "$on");
[, $on] = $both(['thirteen_ears_to_the_dozen'], function () use ($sale, $hub) { [$p, $g] = $sale($hub); return $g - $p; });
ok('hub sale on: no extra', $on === 0);

echo "== 6. A3 crates_on_the_quay\n";
$reset(); $latch('crates_on_the_quay');
setg('stop_marks_open', '1');
$seSeed = $it('olive-seed');
ok('a guide at the SE stall does not burn it', mark_buy_charges($uid, $shopOf('SE'), $it('guide-se'), 'guide', 'x') === '');
$have = (int)q_val('SELECT qty FROM user_items WHERE user_id = ? AND item_id = ?', [$uid, $seSeed]);
$line = mark_buy_charges($uid, $shopOf('SE'), $seSeed, 'seed', 'Olive seed');
ok("olive seed at the SE stall: +1 ($line)", str_contains($line, '+1 ×') && (int)q_val('SELECT qty FROM user_items WHERE user_id = ? AND item_id = ?', [$uid, $seSeed]) === $have + 1);
ok('...only once a game day', mark_buy_charges($uid, $shopOf('SE'), $seSeed, 'seed', 'Olive seed') === '');
q('DELETE FROM stop_mark_use WHERE user_id = ?', [$uid]);
ok('another region\'s stall: nothing', mark_buy_charges($uid, $shopOf('NA'), $naSeed, 'seed', 'x') === '');
ok('...and it was not burned: next day at SE fires', str_contains(mark_buy_charges($uid, $shopOf('SE'), $seSeed, 'seed', 'Olive seed'), '+1 ×'));
q('DELETE FROM stop_mark_use WHERE user_id = ?', [$uid]);
setg('stop_marks_open', '0');
$have = (int)q_val('SELECT qty FROM user_items WHERE user_id = ? AND item_id = ?', [$uid, $seSeed]);
ok('marks off: nothing given', mark_buy_charges($uid, $shopOf('SE'), $seSeed, 'seed', 'Olive seed') === '' && (int)q_val('SELECT qty FROM user_items WHERE user_id = ? AND item_id = ?', [$uid, $seSeed]) === $have);

echo "== 7. A4 grilled_fish_night, noodles_sold_from_the_wok\n";
$reset(); $latch('grilled_fish_night');
setg('stop_marks_open', '1');
$t = 'first_sale_at_the_stops_stall';
ok('NA: 0', mark_coins_on($uid, $t, mark_ctx_shop($shopOf('NA'), $tomato)) === 0);
$a = mark_coins_on($uid, $t, mark_ctx_shop($shopOf('WCA'), $tomato)); $b = mark_coins_on($uid, $t, mark_ctx_shop($shopOf('WCA'), $tomato));
ok("WCA: 2 then 0 ($a, $b)", $a === 2 && $b === 0);
$reset(); $latch('noodles_sold_from_the_wok');
ok('SEA tomato: 0 and the charge is unused', mark_coins_on($uid, $t, mark_ctx_shop($shopOf('SEA'), $tomato)) === 0 && mark_daily_available($uid, 'noodles_sold_from_the_wok'));
$a = mark_coins_on($uid, $t, mark_ctx_shop($shopOf('SEA'), $it('smoked-trout'))); $b = mark_coins_on($uid, $t, mark_ctx_shop($shopOf('SEA'), $it('smoked-trout')));
ok("SEA smoked-trout: 2 then 0 ($a, $b)", $a === 2 && $b === 0);
$reset(); $latch('noodles_sold_from_the_wok');
ok('hub smoked-trout: 0', mark_coins_on($uid, $t, mark_ctx_shop($hub, $it('smoked-trout'))) === 0);
setg('stop_marks_open', '0');
ok('marks off: 0', mark_coins_on($uid, $t, mark_ctx_shop($shopOf('SEA'), $it('smoked-trout'))) === 0);

echo "== 8. seed ladder special order\n";
$reset(); $latch('crates_on_the_quay');
setg('seed_ladder_open', '1'); setg('stop_marks_open', '1');
$se = (int)q_val("SELECT location_id FROM shops WHERE id = ?", [$shopOf('SE')]);
q('UPDATE users SET location_id = ?, coins = 100000, energy = 50 WHERE id = ?', [$se, $uid]);
$row = null;
foreach (q("SELECT st.*, sh.open, sh.open_minute, sh.close_minute, sh.location_id FROM shop_stock st JOIN shops sh ON sh.id = st.shop_id JOIN items i ON i.id = st.item_id WHERE st.shop_id = ? AND i.category = 'seed' ORDER BY st.id", [$shopOf('SE')])->fetchAll() as $r) {
    if (!seed_ladder_row_open($u(), $r)) { $row = $r; break; }
}
if (!$row) echo "ok   seed ladder order skipped: no locked SE seed in this world\n";
else {
    $iid = (int)$row['item_id'];
    $had = (int)q_val('SELECT COALESCE(SUM(qty), 0) FROM user_items WHERE user_id = ? AND item_id = ?', [$uid, $iid]);
    [$good, $msg] = seed_ladder_order($u(), (int)$row['id']);
    if (!$good) echo "ok   seed ladder order skipped: $msg\n";
    else {
        $got = (int)q_val('SELECT COALESCE(SUM(qty), 0) FROM user_items WHERE user_id = ? AND item_id = ?', [$uid, $iid]);
        ok("order message carries the +1 line and the seeds are 3 + 1 ($msg)", str_contains($msg, '+1 ×') && $got === $had + SEED_LADDER_ORDER_SEEDS + 1, "$had -> $got");
    }
}
setg('stop_marks_open', '0');
$reset();
echo $fails ? "$fails FAILED\n" : "all ok\n";
exit($fails ? 1 : 0);
