<?php
declare(strict_types=1);

// 3.0.04 Trading is worth it (claude/trader-3004.md). Three things, one file:
//   1. Far orders: the townsfolk's order board (market100.php, npc_order) can ask for a good that only another area's shops sell. Pays trade_far_pay_pct of the shelf price.
//   2. Trader rank: each far order filled counts. Ranks 1 / 2 / 3 (trade_rank*_orders) give +10 / +20 / +30% on every sell price (trade_rank_step_pct per rank).
//   3. Far buy-back: a shop pays trade_far_buyback_pct (25) more for a good that only another area's shops sell.
// Cap (world.php sell_price_with_bonus): the extra from 2 and 3 never lifts a sell price above the cheapest shelf price for that gnome (the buy-back floor),
// or above the item's base price when no shop sells it. So buying in one area and selling in another can never make money; the Petals come from the orders.
// Rework: every sell bonus together stops at +25% and no sale pays over 90% of the cheapest way to buy the thing (world.php sell_price_cap); far orders pay base x1.5
// like every order and only ask for goods of open regions.
// Mossbottom (the hub market) is reachable from anywhere, so a good it stocks is never "far". Switch: setting trade_3004_open.

function trade_on(): bool
{
    return setting('trade_3004_open') !== '0';
}

function trade_settings(): array
{
    return [
        'trade_3004_open'        => ['label' => 'Trading (3.0.04): orders for goods from other areas, the trader rank bonus on sell prices, and a better buy-back for goods from other areas. Off = as before', 'type' => 'bool', 'default' => '1'],
        'trade_far_order_pct'    => ['label' => 'Trading: chance (percent) that a townsfolk order asks for a good from another area, when there is one', 'type' => 'int', 'default' => '30', 'min' => 0, 'max' => 100],
        'trade_far_pay_pct'      => ['label' => 'Trading: a far order pays this % of the cheapest shelf price of the goods', 'type' => 'int', 'default' => '160', 'min' => 100, 'max' => 1000],
        'trade_far_buyback_pct'  => ['label' => 'Trading: a shop pays this % more for a good that only another area\'s shops sell (still never above the shelf price)', 'type' => 'int', 'default' => '25', 'min' => 0, 'max' => 100],
        'trade_rank1_orders'     => ['label' => 'Trading: far orders filled for trader rank 1', 'type' => 'int', 'default' => '2', 'min' => 1, 'max' => 1000],
        'trade_rank2_orders'     => ['label' => 'Trading: far orders filled for trader rank 2', 'type' => 'int', 'default' => '6', 'min' => 1, 'max' => 1000],
        'trade_rank3_orders'     => ['label' => 'Trading: far orders filled for trader rank 3', 'type' => 'int', 'default' => '12', 'min' => 1, 'max' => 1000],
        'trade_rank_step_pct'    => ['label' => 'Trading: sell price bonus per trader rank (percent; 10 = +10 / +20 / +30)', 'type' => 'int', 'default' => '10', 'min' => 0, 'max' => 50],
    ];
}

/** item id => [region name => true] for every good a shop shelf holds; 'hub' => true when a Mossbottom shop stocks it. Cached for the request ($refresh = reread). */
function trade_homes(bool $refresh = false): array
{
    static $m = null;
    if ($m !== null && !$refresh) return $m;
    $m = [];
    foreach (q("SELECT DISTINCT st.item_id, l.region, l.kind FROM shop_stock st JOIN shops s ON s.id = st.shop_id JOIN locations l ON l.id = s.location_id")->fetchAll() as $r) {
        $hub = (string)$r['region'] === HUB_REGION || (string)$r['kind'] === 'hub';
        $m[(int)$r['item_id']][$hub ? 'hub' : (string)$r['region']] = true;
    }
    return $m;
}

/** The region (locations.region) a shop stands in, or ''. */
function trade_shop_region(int $shopId): string
{
    static $c = [];
    return $c[$shopId] ??= (string)q_val('SELECT l.region FROM shops s JOIN locations l ON l.id = s.location_id WHERE s.id = ?', [$shopId]);
}

/** True when this good is sold only in other areas' shops, not in $region's and not in Mossbottom's: it has to be fetched. $region '' = anywhere (any area-only good). */
function trade_is_far(int $itemId, string $region): bool
{
    $h = trade_homes()[$itemId] ?? null;
    if (!$h || isset($h['hub'])) return false;
    return $region === '' || !isset($h[$region]);
}

/** The percent a shop adds to what it pays for this good because it comes from another area (0 when the shop is unknown, local, or trading is off). A Mossbottom shop counts too: area-only goods are far from the hub. */
function trade_far_buyback_pct(int $itemId, int $shopId): int
{
    if ($shopId <= 0 || !trade_on() || ($pct = mk_int('trade_far_buyback_pct', 25)) < 1) return 0;
    $reg = trade_shop_region($shopId);
    return $reg !== '' && trade_is_far($itemId, $reg) ? $pct : 0;
}

/** Far orders filled so far. */
function trade_filled(int $uid): int
{
    return (int)q_val("SELECT COUNT(*) FROM npc_orders WHERE user_id = ? AND kind = 'far'", [$uid]);
}

/** Trader rank 0-3 for a number of far orders filled. */
function trade_rank_for(int $filled): int
{
    $r = 0;
    foreach ([1, 2, 3] as $k) if ($filled >= max(1, mk_int('trade_rank' . $k . '_orders', [1 => 2, 2 => 6, 3 => 12][$k]))) $r = $k;
    return $r;
}

function trade_rank(int $uid): int
{
    return trade_on() && $uid > 0 ? trade_rank_for(trade_filled($uid)) : 0;
}

/** The percent added to every sell price for this gnome's trader rank (0, 10, 20 or 30 by default). Cached per gnome for the request; $refresh after the count changed. */
function trade_rank_pct(int $uid, bool $refresh = false): int
{
    static $c = [];
    if (!trade_on() || $uid < 1) return 0;
    if ($refresh) unset($c[$uid]);
    $pct = trade_rank($uid) * max(0, mk_int('trade_rank_step_pct', 10));
    return $c[$uid] ??= rw_on() ? min(SELL_BONUS_MAX, $pct) : $pct;   // rework: all sell bonuses together stop at 25%
}

/** Far goods an order in $town (a locations.region name) may ask for: [['id','name','p' => cheapest shelf price,'from' => 'Area, Area'], ...] by item id. Cached per town for the request.
 * $open (rework, orders_open_goods()): only goods of regions the gnome may go to. */
function trade_far_pool(string $town, ?array $open = null): array
{
    static $c = [];
    if ($open !== null) return array_values(array_filter(trade_far_pool($town), fn($g) => array_intersect($g['homes'], $open['regions']) && (!isset(goods_sources()['plant'][$g['id']]) || in_array($g['id'], $open['crop'], true))));
    if (isset($c[$town])) return $c[$town];
    $out = [];
    $homes = trade_homes();
    $rows = q("SELECT i.id, i.name, MIN(st.price_min) AS p FROM shop_stock st JOIN items i ON i.id = st.item_id
               WHERE i.tradable = 1 AND i.category IN ('produce','flower','food','part','forage') AND st.price_min > 0 GROUP BY i.id ORDER BY i.id")->fetchAll();
    foreach ($rows as $r) {
        if (!trade_is_far((int)$r['id'], $town)) continue;
        $out[] = ['homes' => trade_home_codes(array_keys($homes[(int)$r['id']])), 'id' => (int)$r['id'], 'name' => (string)$r['name'], 'p' => (int)$r['p'], 'from' => implode(', ', array_keys($homes[(int)$r['id']]))];
    }
    return $c[$town] = $out;
}

/** Region codes of a list of locations.region names. */
function trade_home_codes(array $names): array
{
    static $m = null;
    $m ??= q('SELECT DISTINCT l.region, r.code FROM locations l JOIN regions r ON r.id = l.region_id')->fetchAll(PDO::FETCH_KEY_PAIR);
    return array_values(array_filter(array_map(fn($n) => $m[$n] ?? '', $names)));
}

/** The town (locations.region name) an townsperson's order board belongs to. */
function trade_npc_town(array $npc): string
{
    static $c = [];
    $sid = (int)($npc['fav_spot_id'] ?? 0);
    return $c[$sid] ??= (string)q_val('SELECT region FROM town_spots WHERE id = ?', [$sid]);
}

/**
 * Area-only goods (data/area_goods.txt): 5 goods per area that only that area's seed market sells. Adds a shelf row only when the item is on no shelf anywhere
 * (so an admin who stocked, moved or removed it keeps their choice) and the shop exists. Idempotent; returns the rows made. Fresh installs: import_catalog();
 * old worlds: boot step 'trade_area_goods' (once, setting trade_area_goods_v).
 */
function trade_area_goods_ensure(): int
{
    require_once __DIR__ . '/catalog.php';
    $n = 0;
    foreach (catalog_lines('area_goods.txt') as $row) {
        $shop = (int)q_val('SELECT id FROM shops WHERE slug = ?', [strtolower(array_shift($row)) . '-seed-market']);
        if (!$shop) continue;
        foreach ($row as $slug) {
            $it = q_one('SELECT id, base_price, rarity FROM items WHERE slug = ?', [$slug]);
            if (!$it || q_val('SELECT 1 FROM shop_stock WHERE item_id = ?', [$it['id']])) continue;
            $p = max(1, (int)$it['base_price']);
            db_insert('shop_stock', ['shop_id' => $shop, 'item_id' => $it['id'], 'price_min' => max(1, (int)ceil($p * 2.0)), 'price_max' => (int)ceil($p * 2.4),
                'max_stock' => 6, 'restock_chance' => max(20, 100 - (int)$it['rarity']), 'current_stock' => 3, 'current_price' => 2 * $p]);
            $n++;
        }
    }
    trade_homes(true);
    return $n;
}
