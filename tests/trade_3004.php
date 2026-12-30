<?php
// 3.0.04 Trading: far orders (goods only another area sells), trader rank (+10/+20/+30% on sell prices), far buy-back (+25%), and the cap.
// Usage: php tests/trade_3004.php GAME_DIR   (a walk.sh install: player "sprout")
$_SERVER['SCRIPT_NAME'] = '/shop.php';
require $argv[1] . '/includes/bootstrap.php';
require_once APP_ROOT . '/includes/world.php';
$fails = 0;
function ok(string $what, bool $cond, string $extra = ''): void { global $fails; echo ($cond ? '  ok   ' : '  FAIL ') . $what . ($cond ? '' : "  $extra") . "\n"; if (!$cond) $fails++; }
$uid = (int)q_val("SELECT id FROM users WHERE username = 'sprout'");
$U = fn() => q_one('SELECT * FROM users WHERE id = ?', [$uid]);
$set = function (string $k, string $v) { set_setting($k, $v); setting('__reload__'); };

echo "== data\n";
// $F: a crop only the Sunsprinkle Isles sell (before the rework: a cut flower of Blossomreach, now closed)
$F = q_one("SELECT i.* FROM items i WHERE i.category = 'produce' AND i.id IN (SELECT st.item_id FROM shop_stock st JOIN shops s ON s.id = st.shop_id JOIN locations l ON l.id = s.location_id WHERE l.region = 'The Sunsprinkle Isles') AND i.id NOT IN (SELECT st.item_id FROM shop_stock st JOIN shops s ON s.id = st.shop_id JOIN locations l ON l.id = s.location_id WHERE l.region <> 'The Sunsprinkle Isles') ORDER BY i.id LIMIT 1");
ok('a crop only the Sunsprinkle Isles sell', (bool)$F);
$S = (int)q_val("SELECT s.id FROM shops s JOIN locations l ON l.id = s.location_id WHERE l.region = 'Maizehollow' LIMIT 1");   // another area's shop
$B = (int)q_val("SELECT s.id FROM shops s JOIN locations l ON l.id = s.location_id WHERE l.region = 'The Sunsprinkle Isles' LIMIT 1");   // its home shop
$H = (int)q_val("SELECT s.id FROM shops s JOIN locations l ON l.id = s.location_id WHERE l.region = 'Mossbottom' LIMIT 1");
ok('shops found', $S > 0 && $B > 0 && $H > 0);
ok('settings exist', setting('trade_far_buyback_pct') === '25' && setting('trade_rank_step_pct') === '10' && setting('trade_far_pay_pct') === '160');
ok('it is far from Maizehollow and Mossbottom, not from The Sunsprinkle Isles', trade_is_far((int)$F['id'], 'Maizehollow') && trade_is_far((int)$F['id'], 'Mossbottom') && !trade_is_far((int)$F['id'], 'The Sunsprinkle Isles'));
$hubItem = (int)q_val("SELECT st.item_id FROM shop_stock st WHERE st.shop_id = $H LIMIT 1");
ok('a Mossbottom good is never far', !trade_is_far($hubItem, 'Maizehollow'));

echo "== area goods: 5 per area, only that area's shops\n";
$areas = q("SELECT DISTINCT region FROM locations WHERE kind = 'market' ORDER BY region")->fetchAll(PDO::FETCH_COLUMN);
$areas = array_values(array_intersect($areas, ['The Maplewold', 'Mistmoor', 'Maizehollow', 'The Sunsprinkle Isles', 'The Rainroot Reaches']));   // a walk.sh world still lists the closed ones
ok('the five areas have a market', count($areas) === 5, (string)count($areas));
$homes = trade_homes(true);
$all = [];
foreach ($areas as $a) {
    $mine = [];
    foreach ($homes as $iid => $h) {
        if (isset($h['hub']) || count($h) !== 1 || !isset($h[$a])) continue;
        if (!q_val("SELECT 1 FROM items WHERE id = ? AND category IN ('produce','food','part','forage')", [$iid])) continue;   // goods; seeds, guides and cut flowers (The Sunsprinkle Isles florist) come on top
        $mine[] = $iid;
    }
    $all = array_merge($all, $mine);
    ok("$a: 5 area-only goods (" . count($mine) . ')', count($mine) === 5);
    $poolIds = array_column(trade_far_pool('Mossbottom'), 'id');
    ok("$a: its goods are far orders from other towns, none for its own", !array_diff($mine, $poolIds) && !array_intersect($mine, array_column(trade_far_pool($a), 'id')));
}
ok('no area-only good is sold in Mossbottom', !array_filter($all, fn($i) => isset($homes[$i]['hub'])));
ok('25 area-only goods in all', count($all) === 25, (string)count($all));
ok('area-only goods cost at least 2x base on the shelf (dear on purpose: buying does not replace growing)', $all && !array_filter($all, fn($i) => (int)q_val('SELECT MIN(price_min) FROM shop_stock WHERE item_id = ?', [$i]) < 2 * (int)q_val('SELECT base_price FROM items WHERE id = ?', [$i])));
$before = (int)q_val('SELECT COUNT(*) FROM shop_stock');
ok('the boot step data is idempotent (adds nothing twice)', trade_area_goods_ensure() === 0 && (int)q_val('SELECT COUNT(*) FROM shop_stock') === $before);
$gone = (int)$all[0]; q('DELETE FROM shop_stock WHERE item_id = ?', [$gone]); $gs = (int)q_val("SELECT id FROM shops WHERE slug = 'na-seed-market'");
q('INSERT INTO shop_stock (shop_id, item_id, price_min, price_max, max_stock, restock_chance, current_stock, current_price) VALUES (?, ?, 5, 5, 1, 1, 1, 5)', [$gs, $gone]);
ok('an item an admin put on a shelf is left alone', trade_area_goods_ensure() === 0 && (int)q_val('SELECT price_min FROM shop_stock WHERE item_id = ?', [$gone]) === 5);
q('DELETE FROM shop_stock WHERE item_id = ?', [$gone]); ok('a missing shelf row is put back', trade_area_goods_ensure() === 1);

echo "== 3 far buy-back\n";
q('UPDATE users SET calling = NULL, level = 3 WHERE id = ?', [$uid]);
$plain = sell_price($F, $U());
$local = sell_price_with_bonus($F, $U(), 0, $B);
$far = sell_price_with_bonus($F, $U(), 0, $S);
$hub = sell_price_with_bonus($F, $U(), 0, $H);
ok("local = normal sell price ($plain / $local)", $local === $plain);
ok("far shop pays more ($far > $local)", $far > $local);
ok('far is about +25% (not above)', $far <= (int)round($plain * 1.25) + 1, "$far vs $plain");
ok("Mossbottom's shop counts as far too ($hub)", $hub === $far);
ok('no shop given (market buyers): no far bonus', sell_price_with_bonus($F, $U(), 0, 0) === $plain);
$set('trade_3004_open', '0');
ok('switch off: back to the old price', sell_price_with_bonus($F, $U(), 0, $S) === $plain);
$set('trade_3004_open', '1');
// end to end: the coins really paid
give_item($uid, (int)$F['id'], 2);
$c0 = (int)q_val('SELECT coins FROM users WHERE id = ?', [$uid]);
sell_to_shop($U(), (int)$F['id'], 1, $S); $c1 = (int)q_val('SELECT coins FROM users WHERE id = ?', [$uid]);
sell_to_shop($U(), (int)$F['id'], 1, $B); $c2 = (int)q_val('SELECT coins FROM users WHERE id = ?', [$uid]);
ok('sell_to_shop pays the far price, then the local one (' . ($c1 - $c0) . ' > ' . ($c2 - $c1) . ')', ($c1 - $c0) > ($c2 - $c1) && ($c1 - $c0) === $far, ($c1 - $c0) . '/' . ($c2 - $c1) . " want $far");

echo "== 2 trader rank\n";
q("DELETE FROM npc_orders WHERE user_id = ? AND kind = 'far'", [$uid]);
$mk = function (int $n) use ($uid) { q("DELETE FROM npc_orders WHERE user_id = ? AND kind = 'far'", [$uid]); for ($k = 1; $k <= $n; $k++) q("INSERT INTO npc_orders (user_id, npc_id, cycle, kind, quality, coins, done_at) VALUES (?, ?, ?, 'far', 0, 100, datetime('now'))", [$uid, 9000 + $k, 1]); return trade_rank_pct($uid, true); };
ok('0 far orders: +0', $mk(0) === 0);
ok('1 far order: +0', $mk(1) === 0);
ok('2 far orders: +10', $mk(2) === 10);
ok('6 far orders: +20', $mk(6) === 20);
ok('12 far orders: +30', $mk(12) === 30);
$p0 = (function () use ($mk, $F, $U, $B) { $mk(0); return sell_price_with_bonus($F, $U(), 0, $B); })();
$mk(2); $p1 = sell_price_with_bonus($F, $U(), 0, $B);
$mk(12); $p3 = sell_price_with_bonus($F, $U(), 0, $B);
ok("rank raises a local sell price ($p0 < $p1 < $p3)", $p0 < $p1 && $p1 < $p3);
// a crop no shop sells: raised, but never above its base price
$R = q_one("SELECT i.* FROM items i WHERE i.category = 'produce' AND i.id NOT IN (SELECT item_id FROM shop_stock) AND i.base_price > 20 ORDER BY i.id LIMIT 1");
$mk(0); $r0 = sell_price_with_bonus($R, $U(), 0, $B); $mk(12); $r3 = sell_price_with_bonus($R, $U(), 0, $B);
ok("a crop gets the rank bonus ($r0 -> $r3) ...", $r3 > $r0);
ok('... and stays within its base price ' . $R['base_price'], $r3 <= max($r0, (int)$R['base_price']));

echo "== cap\n";
$floor = shop_buy_floor((int)$F['id'], $U());
$mk(12);
$big = sell_price_with_bonus($F, $U(), 500, $S);
ok("rank 3 + far + a 500% Journey bonus: still at most the shelf price ($big <= $floor)", $floor !== null && $big <= $floor);
ok('rank 3 + far, no Journey bonus: at most the shelf price', sell_price_with_bonus($F, $U(), 0, $S) <= $floor);
ok('buy then sell can never make money', sell_price_with_bonus($F, $U(), 0, $S) <= (int)q_val('SELECT MIN(price_min) FROM shop_stock WHERE item_id = ?', [(int)$F['id']]));

echo "== 1 far orders\n";
$mk(0);
$set('trade_far_order_pct', '100');
$town = (string)q_val("SELECT region FROM town_spots WHERE region NOT IN ('The Sunsprinkle Isles') AND region <> 'Mossbottom' LIMIT 1");
$pool = trade_far_pool($town);
ok("the pool for $town holds the Sunsprinkle goods", count($pool) >= 5 && in_array((int)$F['id'], array_column($pool, 'id'), true));
$fromAreas = []; foreach ($pool as $g) foreach (explode(', ', $g['from']) as $a) $fromAreas[$a] = true;
ok('the pool for ' . $town . ' reaches goods of several areas (' . count($fromAreas) . ')', count($fromAreas) >= 4 && count($pool) >= 20, count($pool) . ' goods');
ok('the pool for The Sunsprinkle Isles has none of them', !in_array((int)$F['id'], array_column(trade_far_pool('The Sunsprinkle Isles'), 'id'), true));
require_once APP_ROOT . '/includes/town_social.php';
$board = orders_board($town);
ok('the board has orders, all for far goods at 100%', $board && count(array_filter($board, fn($b) => $b['o']['kind'] === 'far')) === count($board));
$o = $board[0]['o']; $npc = $board[0]['npc'];
$shelf = (int)q_val('SELECT MIN(price_min) FROM shop_stock WHERE item_id = ?', [(int)$o['item_id']]);
ok("pays a premium: {$o['coins']} for {$o['qty']} x {$o['item_name']} at shelf $shelf", $o['coins'] >= (int)round($shelf * $o['qty'] * 1.59) && $o['coins'] > $shelf * $o['qty']);
ok('it says where the goods come from', $o['from'] !== '' && $o['from'] !== $town && str_contains($o['text'], explode(', ', $o['from'])[0]), $o['from']);
$set('trade_far_order_pct', '0');
ok('at 0% no far orders', !array_filter(orders_board($town), fn($b) => $b['o']['kind'] === 'far'));
$set('trade_far_order_pct', '100');
// deliver it
$loc = q_one("SELECT id, region FROM locations WHERE region = ? AND kind IN ('market','village','hub','town') ORDER BY id LIMIT 1", [$town]);
q('UPDATE users SET location = ?, location_id = ? WHERE id = ?', [$town, (int)($loc['id'] ?? 0), $uid]);
give_item($uid, (int)$o['item_id'], $o['qty']);
$c0 = (int)q_val('SELECT coins FROM users WHERE id = ?', [$uid]);
ob_start(); [$dok, $dmsg] = order_deliver($U(), (int)$npc['id'], $town); ob_end_clean();
$gain = (int)q_val('SELECT coins FROM users WHERE id = ?', [$uid]) - $c0;
ok("delivered ($dmsg)", $dok);
ok("paid at least the premium ($gain)", $gain >= $o['coins'] && $gain > $shelf * $o['qty']);
ok('the order is counted for trader rank', trade_filled($uid) === 1);
echo $fails ? "$fails FAILED\n" : "ok\n";
exit($fails ? 1 : 0);
