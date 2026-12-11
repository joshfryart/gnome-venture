<?php
// Read-only helpers run inside a request child after the game's bootstrap ("eval" requests). They only SELECT or call the game's own read functions:
// what a player would read off the page. Nothing here writes.

/** The static map, read once per world: places and the roads between them. */
function gvb_eval_map(array $req): array
{
    $locs = []; foreach (q('SELECT id, name, kind, region_id, stop_type, open_minute, close_minute FROM locations')->fetchAll() as $l) $locs[(int)$l['id']] = ['n' => (string)$l['name'], 'k' => (string)$l['kind'], 'r' => (int)$l['region_id'], 't' => (string)($l['stop_type'] ?? '')];
    $routes = []; foreach (q('SELECT id, a_id, b_id, steps, minutes, level, min_level, max_level, kind FROM routes')->fetchAll() as $r) $routes[(int)$r['id']] = [(int)$r['a_id'], (int)$r['b_id'], (int)$r['steps'], (int)$r['level'], (string)$r['kind'], (int)$r['minutes']];
    $regions = []; foreach (q('SELECT * FROM regions')->fetchAll() as $r) $regions[(int)$r['id']] = ['code' => (string)($r['code'] ?? ''), 'level' => (int)($r['level'] ?? $r['min_level'] ?? 0)];
    $shops = []; foreach (q('SELECT id, location_id, shop_type, name FROM shops WHERE open = 1')->fetchAll() as $s) $shops[(int)$s['id']] = [(int)$s['location_id'], (string)$s['shop_type'], (string)$s['name']];
    return ['locs' => $locs, 'routes' => $routes, 'regions' => $regions, 'shops' => $shops];
}

/** The garden as its page shows it: each bed square, and the seeds in the satchel. */
function gvb_eval_garden(array $req): array
{
    $u = current_user(); if (!$u) return [];
    require_once APP_ROOT . '/includes/garden_logic.php';
    $uid = (int)$u['id'];
    [$plot, $tiles, $plants] = load_plot($uid);
    $out = ['tiles' => [], 'seeds' => [], 'ready' => 0, 'thirsty' => 0, 'weedy' => 0, 'empty' => 0, 'untilled' => 0, 'growing' => 0];
    foreach ($tiles as $row) foreach ($row as $t) {
        $p = $t['plant_id'] ? ($plants[(int)$t['plant_id']] ?? null) : null;
        $i = $p ? tile_info($t, $p) : null;
        $st = $p ? (!empty($i['ready']) ? 'ready' : 'growing') : ((int)$t['tilled'] || ($t['method'] ?? '') === 'notill' ? 'empty' : 'untilled');
        $out[$st === 'ready' ? 'ready' : ($st === 'growing' ? 'growing' : $st)]++;
        if ($p && !empty($i['thirsty'])) $out['thirsty']++;
        if ((int)$t['weeds'] >= 5) $out['weedy']++;
        $out['tiles'][] = [(int)$t['x'], (int)$t['y'], $st, $p && !empty($i['thirsty']) ? 1 : 0];
    }
    foreach (q("SELECT i.id, i.slug, ui.qty FROM user_items ui JOIN items i ON i.id = ui.item_id WHERE ui.user_id = ? AND ui.qty > 0 AND i.category = 'seed' ORDER BY i.id", [$uid])->fetchAll() as $r) $out['seeds'][] = [(int)$r['id'], (int)$r['qty'], (string)$r['slug']];
    return $out;
}

/** The satchel by category, with counts (what the Satchel page lists). */
function gvb_eval_satchel(array $req): array
{
    $u = current_user(); if (!$u) return [];
    $out = [];
    foreach (q('SELECT i.id, i.slug, i.category, i.edible, i.base_price, ui.qty FROM user_items ui JOIN items i ON i.id = ui.item_id WHERE ui.user_id = ? AND ui.qty > 0 ORDER BY i.id', [(int)$u['id']])->fetchAll() as $r) $out[(string)$r['category']][] = [(int)$r['id'], (int)$r['qty'], (string)$r['slug'], (int)$r['edible'], (int)$r['base_price']];
    return $out;
}

/** Recipes the gnome knows and can make right now (the same stock and energy test the crafting page uses). */
function gvb_eval_craftable(array $req): array
{
    $u = current_user(); if (!$u) return [];
    require_once APP_ROOT . '/includes/garden_logic.php'; require_once APP_ROOT . '/includes/crafting.php';
    $uid = (int)$u['id']; $out = ['can' => [], 'known' => 0, 'pots' => 0, 'jars' => 0];
    foreach (q('SELECT r.* FROM recipes r JOIN user_recipes ur ON ur.recipe_id = r.id WHERE ur.user_id = ? ORDER BY r.id', [$uid])->fetchAll() as $r) {
        $out['known']++;
        try {
            $e = craft_energy_cost($u, (string)$r['category'], (int)$r['energy'], (string)($r['tier'] ?: ''), (string)($r['slug'] ?? ''));
            $fit = craft_fit(craft_stock($uid, (string)$r['ingredients'], (int)$r['id']), $e, (int)$u['energy']);
        } catch (Throwable $x) { $fit = 0; $e = 0; }
        if ($fit >= 1) $out['can'][] = [(int)$r['id'], (string)$r['category'], (string)($r['slug'] ?? ''), $e, $fit];
    }
    try { $out['pots'] = (int)q_val('SELECT COUNT(*) FROM cook_pots WHERE user_id = ?', [$uid]); } catch (Throwable $x) {}
    try { $out['jars'] = (int)q_val('SELECT COUNT(*) FROM pantry_jars WHERE user_id = ?', [$uid]); } catch (Throwable $x) {}
    return $out;
}
function gvb_eval_checkpoint(array $req): array { try { db()->exec('PRAGMA wal_checkpoint(TRUNCATE)'); return ['ok' => 1]; } catch (Throwable $e) { return ['ok' => 0, 'err' => $e->getMessage()]; } }
