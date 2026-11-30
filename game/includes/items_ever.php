<?php
declare(strict_types=1);
/**
 * 2.9.82: "has this gnome ever owned this item?" and the leaf badge of the stop perk Known at the Stalls (Maplewold Market, Cheer, A5 flag,
 * scope page=shops,stalls, MARK_FLAG_PAGES): "Shop shelves and every stall put a small leaf on anything you have never owned".
 * 2.9.89 (owner: the leaf shows on ALL stalls): shops (shop.php Buy shelves, the Curio Cabinet, the seed ladder's locked list), other gnomes'
 * market listings (market.php), Market Day (marketday.php: wanted goods and the townsfolk stalls), festival stalls (festival.php), a stop's
 * stall (town.php shelf, here.php Stall front rows) and a haven's pantry (world.php / here.php). Not: the pet shop, the gnome's own listings.
 *
 * Source of truth: user_items_ever (user_id, item_id), one row the first time a stack of the item arrives (give_item() adds it on the
 * insert branch, the same spot that opens the Almanac page "item:<slug>"). user_items alone cannot say it: a stack row is deleted at 0,
 * and only 12 items have an "item:" Almanac page. For a gnome from before this table, the first read fills it once (row item_id 0 =
 * filled) from what the game kept: the satchel now (any user_items row), "item:" Almanac pages, tasted foods, tracked harvest quality,
 * seed-ladder seeds grown / held / planted, crops harvested (the plant's seed, crop and sapling), market-day buys, stall listings and gifts
 * sent or received. A gnome who had something before 2.9.82 and none of these kept a trace (bought, used up, never tasted) sees a leaf on it
 * until they own one again. Seeds and their crops are separate items (owning Tomato Seeds does not mark the Tomato), as in the shop.
 */

function items_ever_schema(string $ID, string $END): array
{
    return ["CREATE TABLE IF NOT EXISTS user_items_ever (
        user_id $ID NOT NULL,
        item_id $ID NOT NULL,
        PRIMARY KEY (user_id, item_id)
    )$END"];
}

/** The table on an install that upgraded before it existed. Once per request, never inside give_item (MySQL DDL ends a transaction). */
function items_ever_table(): void
{
    static $done = false;
    if ($done) return;
    $done = true;
    try { q('SELECT 1 FROM user_items_ever LIMIT 1'); return; } catch (Throwable $e) { /* make it */ }
    $sqlite = db()->getAttribute(PDO::ATTR_DRIVER_NAME) === 'sqlite';
    foreach (items_ever_schema($sqlite ? 'INTEGER' : 'INT UNSIGNED', $sqlite ? '' : ' ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci') as $sql) {
        try { db()->exec($sql); } catch (Throwable $e) { error_log('user_items_ever: ' . $e->getMessage()); }
    }
}

function items_ever_ins(): string
{
    return db()->getAttribute(PDO::ATTR_DRIVER_NAME) === 'sqlite' ? 'INSERT OR IGNORE' : 'INSERT IGNORE';
}

/** give_item(): a new stack arrived. Quiet when the table is not there yet (the satchel row still counts, items_ever_ids reads it). */
function item_ever_note(int $uid, int $itemId): void
{
    if ($uid < 1 || $itemId < 1) return;
    try { q(items_ever_ins() . ' INTO user_items_ever (user_id, item_id) VALUES (?, ?)', [$uid, $itemId]); } catch (Throwable $e) { /* before the upgrade */ }
    $c = &items_ever_cache();
    if (isset($c[$uid])) $c[$uid][$itemId] = true;
}

function &items_ever_cache(): array
{
    static $c = [];
    return $c;
}

function items_ever_reset(): void
{
    $c = &items_ever_cache();
    $c = [];
}

/** [item id => true] for every item this gnome has ever owned: one query per request (plus the one-time fill for an older gnome). */
function items_ever_ids(int $uid): array
{
    $c = &items_ever_cache();
    if (isset($c[$uid])) return $c[$uid];
    items_ever_table();
    $ids = [];
    try {
        $rows = q('SELECT item_id FROM user_items_ever WHERE user_id = ? UNION SELECT item_id FROM user_items WHERE user_id = ?', [$uid, $uid])->fetchAll(PDO::FETCH_COLUMN);
        if (!in_array(0, array_map('intval', $rows), true)) { items_ever_backfill($uid); $rows = q('SELECT item_id FROM user_items_ever WHERE user_id = ? UNION SELECT item_id FROM user_items WHERE user_id = ?', [$uid, $uid])->fetchAll(PDO::FETCH_COLUMN); }
    } catch (Throwable $e) {
        $rows = q('SELECT item_id FROM user_items WHERE user_id = ?', [$uid])->fetchAll(PDO::FETCH_COLUMN);
    }
    foreach ($rows as $id) if ((int)$id > 0) $ids[(int)$id] = true;
    return $c[$uid] = $ids;
}

function item_ever_owned(int $uid, int $itemId): bool
{
    return isset(items_ever_ids($uid)[$itemId]);
}

/** Once per gnome: what the game kept from before user_items_ever (see the file comment). Each source is skipped when its table is missing. */
function items_ever_backfill(int $uid): void
{
    $ins = items_ever_ins() . ' INTO user_items_ever (user_id, item_id) ';
    $src = [
        'SELECT user_id, item_id FROM user_items WHERE user_id = ?',
        "SELECT ue.user_id, i.id FROM user_encyclopedia ue JOIN encyclopedia_entries e ON e.id = ue.entry_id JOIN items i ON e.unlock_key = " . (db()->getAttribute(PDO::ATTR_DRIVER_NAME) === 'sqlite' ? "'item:' || i.slug" : "CONCAT('item:', i.slug)") . ' WHERE ue.user_id = ?',
        'SELECT user_id, item_id FROM user_tasted WHERE user_id = ?',
        'SELECT user_id, item_id FROM item_quality WHERE user_id = ?',
        "SELECT user_id, item_id FROM seed_ladder_items WHERE user_id = ? AND how <> 'step'",
        'SELECT k.user_id, p.seed_item_id FROM user_plant_knowledge k JOIN plants p ON p.id = k.plant_id WHERE k.user_id = ? AND k.knowledge > 0',
        'SELECT k.user_id, p.produce_item_id FROM user_plant_knowledge k JOIN plants p ON p.id = k.plant_id WHERE k.user_id = ? AND k.knowledge > 0 AND p.produce_item_id IS NOT NULL',
        'SELECT DISTINCT user_id, item_id FROM market_buys WHERE user_id = ?',
        'SELECT DISTINCT seller_id, item_id FROM stall_listings WHERE seller_id = ?',
        'SELECT DISTINCT from_id, item_id FROM gifts WHERE from_id = ? AND item_id IS NOT NULL',
        'SELECT DISTINCT to_id, item_id FROM gifts WHERE to_id = ? AND item_id IS NOT NULL',
    ];
    foreach ($src as $sql) {
        try { q($ins . $sql, [$uid]); } catch (Throwable $e) { /* that feature's table is not on this install */ }
    }
    q(items_ever_ins() . ' INTO user_items_ever (user_id, item_id) VALUES (?, 0)', [$uid]);   // filled
}

/** Known at the Stalls held and working (lasting marks on: mark_hooks_on via mark_flags_on). */
function known_stalls_on(int $uid): bool
{
    if ($uid < 1 || setting('stop_marks_open') !== '1') return false;
    require_once __DIR__ . '/stop_mark_charges.php';
    foreach (['shops', 'stalls'] as $page) foreach (mark_flags_on($uid, $page) as $p) if ($p['key'] === 'known_at_the_stalls') return true;   // mark_held is cached: no query per call
    return false;
}

/** 2.9.89: the leaf after a stall row's name (' ' + badge), or '' (perk not held / marks off / owned before). For list rows, not item squares. */
function known_stalls_row_leaf(int $uid, int $itemId): string
{
    return known_stalls_leaf($uid, $itemId) ? ' ' . known_stalls_badge('sl-newleaf') : '';
}

/** Should this shelf item wear the leaf? (perk held and never owned) */
function known_stalls_leaf(int $uid, int $itemId, ?bool $on = null): bool
{
    return ($on ?? known_stalls_on($uid)) && $itemId > 0 && !item_ever_owned($uid, $itemId);
}

/** The leaf badge: a pixel leaf, 16 px on phones and 24 px on wide screens (2.9.89; style.css .itm__new), "New to you" as its title, its aria-label
 *  and hidden text. srcset by width: the 16 px art at 16 px on a 1x screen, the 32 px art for a 2x screen or the 24 px desktop size.
 *  $cls: itm__new (corner of an item square) or a list row's class. */
function known_stalls_badge(string $cls = 'itm__new'): string
{
    return '<span class="' . e($cls) . '" role="img" title="New to you" aria-label="New to you"><img src="' . e(url('assets/img/ico/ico-new-leaf.png')) . '" srcset="'
        . e(url('assets/img/ico/ico-new-leaf.png')) . ' 16w, ' . e(url('assets/img/ico/ico-new-leaf-2x.png')) . ' 32w" sizes="' . KNOWN_STALLS_SIZES . '" width="16" height="16" alt="" aria-hidden="true"><span class="vh">New to you</span></span>';
}

/** The leaf's shown size for srcset: keep in step with the @media (min-width: 1024px) rule of .itm__new in assets/style.css. */
const KNOWN_STALLS_SIZES = '(min-width: 1024px) 24px, 16px';
