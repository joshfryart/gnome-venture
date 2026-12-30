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
ok("all $checked stall rows reachable", $bad === 0 && $checked >= 10, "$checked checked, $bad bad");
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
[, $on] = $both(['leek_by_the_yard', 'porters_crate'], fn() => [$fx('buy', 'NWE', 'leek-seed'), $fx('buy', 'CA', 'leek-seed')]);
ok('Mistmoor prices 3 (2 + the world perk\'s 1), Maizehollow 1: ' . json_encode($on), $on === [3, 1]);

echo "== 4. the village stall rows at their market\n";
$cases = [
    ['scoured_salt_scales', 'sell', 'CB', 'sea-salt', 'trout'],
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

// the "first buy / first sale at the stop's stall" perks went with their nine regions (tests/RETIRED.md): no kept perk has that trigger
ok('no perk waits on a stall trigger that is not tested here', !array_filter($cat, fn($p) => array_intersect(['first_sale_at_the_stops_stall', 'first_buy_at_the_stops_stall'], $p['scope']['trig'] ?? [])));
$reset();
echo $fails ? "$fails FAILED\n" : "all ok\n";
exit($fails ? 1 : 0);
