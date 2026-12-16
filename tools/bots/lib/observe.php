<?php
// Read-only helpers run inside a request child after the game's bootstrap ("eval" requests). They only SELECT or call the game's own read functions:
// what a player would read off the page. Nothing here writes.

/** The static map, read once per world: places and the roads between them. */
function gvb_eval_map(array $req): array
{
    $locs = []; foreach (q('SELECT id, name, kind, region_id, stop_type, open_minute, close_minute, landscape FROM locations')->fetchAll() as $l) $locs[(int)$l['id']] = ['n' => (string)$l['name'], 'k' => (string)$l['kind'], 'r' => (int)$l['region_id'], 't' => (string)($l['stop_type'] ?? ''), 'ls' => (string)($l['landscape'] ?? '')];
    $routes = []; foreach (q('SELECT id, a_id, b_id, steps, minutes, level, min_level, max_level, kind FROM routes')->fetchAll() as $r) $routes[(int)$r['id']] = [(int)$r['a_id'], (int)$r['b_id'], (int)$r['steps'], (int)$r['level'], (string)$r['kind'], (int)$r['minutes']];
    $regions = []; foreach (q('SELECT * FROM regions')->fetchAll() as $r) $regions[(int)$r['id']] = ['code' => (string)($r['code'] ?? ''), 'level' => (int)($r['level'] ?? $r['min_level'] ?? 0)];
    $shops = []; foreach (q('SELECT id, location_id, shop_type, name FROM shops WHERE open = 1')->fetchAll() as $s) $shops[(int)$s['id']] = [(int)$s['location_id'], (string)$s['shop_type'], (string)$s['name']];
    $lms = []; try { foreach (q('SELECT id, location_id, kind, region_id FROM landmarks WHERE location_id IS NOT NULL ORDER BY id')->fetchAll() as $m) $lms[(int)$m['location_id']][] = [(int)$m['id'], (string)$m['kind']]; } catch (Throwable $e) {}
    $tpl = []; try { foreach (q('SELECT id, kind FROM job_templates ORDER BY id')->fetchAll() as $t) $tpl[(int)$t['id']] = (string)$t['kind']; } catch (Throwable $e) {}
    return ['locs' => $locs, 'routes' => $routes, 'regions' => $regions, 'shops' => $shops, 'lms' => $lms, 'tpl' => $tpl];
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
    // soil care and the buildings (what the garden page's other tabs show): squares that could take a soil improver or mulch, what is in the satchel for them, the compost heap, the Kitchen and its Pantry
    $out['soil'] = []; $out['mulch'] = []; $out['scraps'] = 0; $out['bld'] = []; $out['feedable'] = []; $out['mulchable'] = []; $out['pairs'] = []; $out['hybrids'] = 0;
    try {
        foreach (q("SELECT i.id, i.slug, i.category, ui.qty FROM user_items ui JOIN items i ON i.id = ui.item_id WHERE ui.user_id = ? AND ui.qty > 0 AND (i.category IN ('soil', 'mulch') OR i.slug = 'food-scrap') ORDER BY i.id", [$uid])->fetchAll() as $r) {
            if ($r['slug'] === 'food-scrap') $out['scraps'] = (int)$r['qty']; elseif ($r['slug'] !== 'earthworm') $out[(string)$r['category']][] = [(int)$r['id'], (int)$r['qty'], (string)$r['slug']];
        }
        $cap = (int)setting('amend_max_fertility');
        foreach ($tiles as $row) foreach ($row as $t) if ((int)$t['tilled']) {
            if ((int)($t['feed_hours'] ?? 0) <= 0 && (int)($t['fertility'] ?? 0) < $cap) $out['feedable'][] = [(int)$t['x'], (int)$t['y'], (int)($t['fertility'] ?? 0)];
            if ((int)($t['mulch'] ?? 0) < 24) $out['mulchable'][] = [(int)$t['x'], (int)$t['y']];
        }
        usort($out['feedable'], fn($a, $b) => $a[2] <=> $b[2] ?: $a[0] <=> $b[0] ?: $a[1] <=> $b[1]);
        foreach (q('SELECT building, level, pantry FROM garden_buildings WHERE plot_id = ? ORDER BY building', [(int)$plot['id']])->fetchAll() as $r) $out['bld'][(string)$r['building']] = [(int)$r['level'], (int)($r['pantry'] ?? 0)];
        $out['pantry_cost'] = (int)setting('pantry_cost');
        $gl = (int)($plot['garden_level'] ?? 0); $out['gl'] = $gl; $out['buildable'] = [];
        foreach (BUILDINGS as $k => $d) if (!isset($out['bld'][$k]) && $gl >= (int)$d[2] && $k !== 'tailor') $out['buildable'][] = [$k, (int)$d[3]];
        // breeding: hybrids whose two parents' seeds are both in the satchel (the page hints "these two could cross" for mastered pairs)
        if (setting('hybrid_on') === '1' && (int)$u['level'] >= (int)setting('hybrid_min_level')) {
            $seedOf = []; foreach ($out['seeds'] as [$sid, $q]) $seedOf[$sid] = $q;
            foreach (q('SELECT h.id, pa.seed_item_id AS sa, pb.seed_item_id AS sb, h.parent_a_plant_id AS a, h.parent_b_plant_id AS b FROM hybrids h JOIN plants pa ON pa.id = h.parent_a_plant_id JOIN plants pb ON pb.id = h.parent_b_plant_id WHERE h.enabled = 1 ORDER BY h.id')->fetchAll() as $h) {
                if (isset($seedOf[(int)$h['sa']], $seedOf[(int)$h['sb']])) $out['pairs'][] = [(int)$h['sa'], (int)$h['sb'], breeding110_mastered($uid, (int)$h['a']) && breeding110_mastered($uid, (int)$h['b']) ? 1 : 0];
                else $out['want'][] = isset($seedOf[(int)$h['sa']]) ? (int)$h['sb'] : (int)$h['sa'];
            }
            usort($out['pairs'], fn($x, $y) => $y[2] <=> $x[2] ?: $x[0] <=> $y[0]);
            $out['want'] = array_slice(array_values(array_unique($out['want'] ?? [])), 0, 12);
            $out['hybrids'] = (int)q_val('SELECT COALESCE(SUM(count), 0) FROM user_hybrids WHERE user_id = ?', [$uid]);
        }
    } catch (Throwable $e) { $out['soil_err'] = $e->getMessage(); }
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
        if ($fit >= 1) $out['can'][] = [(int)$r['id'], (string)$r['category'], (string)($r['slug'] ?? ''), $e, $fit, (string)q_val('SELECT slug FROM items WHERE id = ?', [(int)$r['output_item_id']]), (string)($r['tier'] ?? '')];
    }
    try { $out['pots'] = (int)q_val('SELECT COUNT(*) FROM cook_pots WHERE user_id = ?', [$uid]); } catch (Throwable $x) {}
    try { $out['jars'] = (int)q_val('SELECT COUNT(*) FROM pantry_jars WHERE user_id = ?', [$uid]); } catch (Throwable $x) {}
    return $out;
}
/** What a gnome holds that its pages list (marks from stops and their uses, adopted stops, repairs, hybrids, pals, quests, callings): read with SELECTs only, for holdings.csv. */
function gvb_eval_holdings(array $req): array
{
    $u = current_user(); if (!$u) return [];
    $uid = (int)$u['id']; $o = [];
    $one = function (string $sql, array $p = []) { try { return q_val($sql, $p); } catch (Throwable $e) { return null; } };
    $list = function (string $sql, array $p = []) { try { return implode(' ', array_map(fn($r) => implode(':', $r), q($sql, $p)->fetchAll(PDO::FETCH_NUM))); } catch (Throwable $e) { return 'n/a'; } };
    $o['marks'] = $list('SELECT perk_key, bar, location_id FROM stop_marks WHERE user_id = ? ORDER BY perk_key, location_id', [$uid]);
    $o['mark_uses'] = $list('SELECT perk_key, SUM(used) FROM stop_mark_use WHERE user_id = ? GROUP BY perk_key ORDER BY perk_key', [$uid]);
    $o['old_perks'] = $list('SELECT * FROM player_perks WHERE user_id = ?', [$uid]);
    $o['adopted'] = $list('SELECT location_id, tier FROM stop_adoptions WHERE user_id = ? ORDER BY location_id', [$uid]);
    $o['founder_of_stops'] = (int)$one('SELECT COUNT(*) FROM stop_adoptions WHERE founder_id = ?', [$uid]);
    $o['stops_mended'] = (int)$one("SELECT COUNT(*) FROM stop_prog WHERE user_id = ? AND k = 'job:stage' AND n >= 3", [$uid]);
    $o['meters_full'] = (int)$one("SELECT COUNT(*) FROM stop_prog WHERE user_id = ? AND k LIKE 'meter:%' AND n >= 100", [$uid]);
    $o['repairs'] = $list('SELECT landmark_id, stage, prog, CASE WHEN done_at IS NULL THEN 0 ELSE 1 END FROM landmark_repairs WHERE user_id = ? ORDER BY landmark_id', [$uid]);
    $o['founder_of_landmarks'] = (int)$one('SELECT COUNT(*) FROM landmarks WHERE restored_by = ?', [$uid]);
    $o['landmark_runs'] = $list('SELECT kind, outcome, COUNT(*) FROM landmark_runs WHERE user_id = ? GROUP BY kind, outcome ORDER BY kind, outcome', [$uid]);
    $o['hybrids'] = $list('SELECT hybrid_id, count FROM user_hybrids WHERE user_id = ? ORDER BY hybrid_id', [$uid]);
    $o['pals'] = (int)$one('SELECT COUNT(*) FROM ppal_found WHERE user_id = ?', [$uid]);
    $o['pal_jobs'] = $list('SELECT state, COUNT(*) FROM ppal_jobs WHERE user_id = ? GROUP BY state ORDER BY state', [$uid]);
    $o['journey'] = $list('SELECT chapter_id, stage, CASE WHEN done_at IS NULL THEN 0 ELSE 1 END FROM user_quests WHERE user_id = ? ORDER BY chapter_id', [$uid]);
    $o['calling_chapters'] = $list('SELECT chapter_id, CASE WHEN done_at IS NULL THEN 0 ELSE 1 END FROM user_calling_chapters WHERE user_id = ? ORDER BY chapter_id', [$uid]);
    $o['village_quests'] = $list('SELECT quest, step, state FROM user_village_quests WHERE user_id = ? ORDER BY quest', [$uid]);
    $o['jigsaw_done'] = (int)$one("SELECT COUNT(*) FROM puzzle_runs WHERE user_id = ? AND game = 'jigsaw' AND status = 'done'", [$uid]);
    $o['garden_buildings'] = $list('SELECT gb.building, gb.level FROM garden_buildings gb JOIN plots p ON p.id = gb.plot_id WHERE p.user_id = ? ORDER BY gb.building', [$uid]);
    $o['recipes'] = (int)$one('SELECT COUNT(*) FROM user_recipes WHERE user_id = ?', [$uid]);
    $o['milestones'] = (int)$one('SELECT COUNT(*) FROM user_milestones WHERE user_id = ?', [$uid]);
    $o['standing'] = $list('SELECT r.code, ROUND(SUM(b.pts100) / 100.0, 1) FROM region_standing_best b JOIN regions r ON r.id = b.region_id WHERE b.user_id = ? GROUP BY r.id ORDER BY r.id', [$uid]);   // Expedition Standing per area, best reached (a Seal needs seal_threshold, 78 by default)
    $o['standing_rows'] = $list("SELECT r.code || '.' || b.row_key, ROUND(b.pts100 / 100.0, 1) FROM region_standing_best b JOIN regions r ON r.id = b.region_id WHERE b.user_id = ? AND r.code IN ('CA', 'NWE') AND b.pts100 > 0 ORDER BY r.id, b.row_key", [$uid]);   // the rows of the two Seals the tier-3 doors ask for
    $o['seals'] = $list('SELECT r.code FROM region_seals s JOIN regions r ON r.id = s.region_id WHERE s.user_id = ? ORDER BY r.id', [$uid]);
    return $o;
}
/** A shop as its two tabs list it for this gnome: the shelf (stock row, item, today's price, how many left, kind) and what of the satchel the shop buys (item, how many, today's price each, base price, kind). */
function gvb_eval_shop(array $req): array
{
    $u = current_user(); if (!$u) return [];
    require_once APP_ROOT . '/includes/world.php';
    $sid = (int)($req['shop'] ?? 0); $uid = (int)$u['id'];
    $sh = q_one('SELECT * FROM shops WHERE id = ?', [$sid]);
    if (!$sh || !(int)$sh['open'] || !shop_reachable($u, $sh)) return ['open' => 0];   // where the gnome stands, or one of Mossbottom's shops (the game lets those be used from anywhere)
    $out = ['open' => 1, 'stock' => [], 'sell' => []];
    $tx = false; try { if (!db()->inTransaction()) { db()->beginTransaction(); $tx = true; } } catch (Throwable $e) {}   // the price functions are the game's own; whatever they might note down is rolled back: this helper only reads
    register_shutdown_function(function () use ($tx) { try { if ($tx && db()->inTransaction()) db()->rollBack(); } catch (Throwable $e) {} });
    foreach (q('SELECT st.id, st.item_id, st.current_stock, st.current_price, i.category, i.slug FROM shop_stock st JOIN items i ON i.id = st.item_id WHERE st.shop_id = ? AND st.current_stock > 0 ORDER BY st.id', [$sid])->fetchAll() as $r) {
        try { $p = shop_price($u, (int)$r['current_price'], $sid, (int)$r['item_id']); } catch (Throwable $e) { $p = (int)$r['current_price']; }
        $out['stock'][] = [(int)$r['id'], (int)$r['item_id'], $p, (int)$r['current_stock'], (string)$r['category'], (string)$r['slug']];
    }
    foreach (q("SELECT i.*, ui.qty AS have FROM user_items ui JOIN items i ON i.id = ui.item_id WHERE ui.user_id = ? AND ui.qty > 0 AND i.category IN ('produce','flower','food','part','forage') ORDER BY i.id", [$uid])->fetchAll() as $it) {
        try { $each = sell_price($it, $u); } catch (Throwable $e) { $each = 0; }
        $out['sell'][] = [(int)$it['id'], (int)$it['have'], (int)$each, (int)$it['base_price'], (string)$it['category'], (string)$it['slug']];
    }
    try { if ($tx && db()->inTransaction()) db()->rollBack(); } catch (Throwable $e) {}
    return $out;
}
/** The townsfolk orders this gnome can fill from where it stands (its own town's board when it is in a market town or the hub, and Mossbottom's from anywhere), as the
 *  boards show them: not yet filled, of a kind a trader can bring (crops, preserves, dishes, dried flowers). Each: [town, hub, npc, kind, item, qty, have, enough, coins,
 *  days left, cut flower (dried orders: the cut flower that dries into it), cut flowers held]. Also the drying rack (bundles hanging, ready, racks, stems a rack) and what is drying,
 *  and the reachable shelves that stock an order's goods: [shop, stock row, item, price, left]. Read only. */
function gvb_eval_orders(array $req): array
{
    $u = current_user(); if (!$u) return [];
    if (setting('orders_on') !== '1') return ['orders' => [], 'src' => [], 'rack' => [0, 0, 0, 0], 'drying' => []];
    foreach (['world.php', 'adventure.php', 'town_social.php', 'flowers.php'] as $f) require_once APP_ROOT . '/includes/' . $f;
    $uid = (int)$u['id']; $out = ['orders' => [], 'src' => [], 'rack' => [0, 0, 0, 0], 'drying' => []];
    $tx = false; try { if (!db()->inTransaction()) { db()->beginTransaction(); $tx = true; } } catch (Throwable $e) {}
    register_shutdown_function(function () use ($tx) { try { if ($tx && db()->inTransaction()) db()->rollBack(); } catch (Throwable $e) {} });
    $towns = [[HUB_REGION, true]];
    try { $node = player_node($u); if (in_array($node['kind'] ?? '', ['market', 'hub'], true) && player_location($u) !== HUB_REGION) $towns[] = [player_location($u), false]; } catch (Throwable $e) {}
    $cuts = []; try { foreach (orders_pools()['flower'] as $fl) $cuts['Dried ' . $fl['pname']] = (int)$fl['id']; } catch (Throwable $e) {}
    $want = [];
    foreach ($towns as [$town, $hub]) {
        try { $board = orders_board($town); } catch (Throwable $e) { continue; }
        foreach ($board as ['npc' => $n, 'o' => $o]) {
            if (!in_array($o['kind'], ['crop', 'preserve', 'dish', 'dried', 'far'], true) || order_done($uid, (int)$n['id'], (int)$o['cycle'])) continue;
            $c = order_check($uid, $o);
            if (!$c['enough'] && $c['note'] !== '' && $c['have'] > 0) continue;   // held but not good enough (a quality bar): nothing to bring
            $cut = $o['kind'] === 'dried' ? (int)($cuts[$o['item_name']] ?? 0) : 0;
            $cutHave = $cut ? (int)q_val('SELECT qty FROM user_items WHERE user_id = ? AND item_id = ?', [$uid, $cut]) : 0;
            $out['orders'][] = [$town, $hub ? 1 : 0, (int)$n['id'], (string)$o['kind'], (int)$o['item_id'], (int)$o['qty'], (int)$c['have'], $c['enough'] ? 1 : 0, (int)$o['coins'], (int)$o['days_left'], $cut, $cutHave];
            if (!$c['enough']) $want[$cut ?: (int)$o['item_id']] = 1;
        }
    }
    try { $out['rack'] = [dry_busy($uid), dry_ready_count($uid), (int)setting('dry_racks'), (int)setting('dry_per_rack')]; foreach (dry_list($uid) as $r) $out['drying'][(int)$r['item_id']] = ($out['drying'][(int)$r['item_id']] ?? 0) + (int)$r['qty']; } catch (Throwable $e) {}
    foreach (array_filter(explode(',', (string)($req['far'] ?? ''))) as $fid) $want[(int)$fid] = 1;   // 3.0.04: goods of far orders seen on other boards: bought when the bot stands at their shop
    unset($want[0], $want[-1]);
    if ($want) foreach (q('SELECT st.id, st.shop_id, st.item_id, st.current_price, st.current_stock, s.location_id FROM shop_stock st JOIN shops s ON s.id = st.shop_id WHERE s.open = 1 AND st.current_stock > 0 AND st.item_id IN (' . implode(',', array_map('intval', array_keys($want))) . ') ORDER BY st.id')->fetchAll() as $r) {
        try { if (!shop_reachable($u, q_one('SELECT * FROM shops WHERE id = ?', [(int)$r['shop_id']]))) continue; $p = shop_price($u, (int)$r['current_price'], (int)$r['shop_id'], (int)$r['item_id']); } catch (Throwable $e) { continue; }
        $out['src'][] = [(int)$r['shop_id'], (int)$r['id'], (int)$r['item_id'], $p, (int)$r['current_stock']];
    }
    try { if ($tx && db()->inTransaction()) db()->rollBack(); } catch (Throwable $e) {}
    return $out;
}
function gvb_eval_checkpoint(array $req): array { try { db()->exec('PRAGMA wal_checkpoint(TRUNCATE)'); return ['ok' => 1]; } catch (Throwable $e) { return ['ok' => 0, 'err' => $e->getMessage()]; } }

/** What the Seal plan needs to know, as the game's own pages show it (Wren's Standing page, the Journey chapters, the stop cards, the map): read only.
 *  The game's functions used here only read; whatever they might note down is rolled back. */
function gvb_eval_plan(array $req): array
{
    $u = current_user(); if (!$u) return [];
    $uid = (int)$u['id']; $out = ['inv' => [], 'tools' => [], 'areas' => [], 'slots' => [1, 0], 'btn' => []];
    foreach (['seals.php', 'journey.php', 'journey_v2.php', 'stop_adopt.php', 'stops.php', 'stop_living.php', 'roads.php', 'gathering.php', 'rebuild.php', 'local.php'] as $f) if (is_file(APP_ROOT . '/includes/' . $f)) require_once APP_ROOT . '/includes/' . $f;
    $tx = false; try { if (!db()->inTransaction()) { db()->beginTransaction(); $tx = true; } } catch (Throwable $e) {}
    register_shutdown_function(function () use ($tx) { try { if ($tx && db()->inTransaction()) db()->rollBack(); } catch (Throwable $e) {} });
    foreach (q("SELECT i.slug, ui.qty FROM user_items ui JOIN items i ON i.id = ui.item_id WHERE ui.user_id = ? AND ui.qty > 0 AND (i.category IN ('part', 'forage', 'seed') OR i.slug LIKE '%-log' OR i.slug IN ('driftwood', 'flint'))", [$uid])->fetchAll() as $r) $out['inv'][(string)$r['slug']] = (int)$r['qty'];
    foreach (['axe', 'pick'] as $t) { try { $out['tools'][$t] = (int)tool_tier($uid, $t); } catch (Throwable $e) { $out['tools'][$t] = 0; } }
    try { [$sl, $used] = stop_adopt_slots($uid); $out['slots'] = [(int)$sl, (int)$used]; } catch (Throwable $e) {}
    try { $ms = rebuild_supply($uid, ['meal', 'meal']); $out['meals'] = array_sum(array_column($ms, 'qty')); $out['meal_ids'] = array_map('intval', array_column($ms, 'id')); } catch (Throwable $e) { $out['meals'] = 0; }
    $out['known_home'] = [];   // places of the start area this gnome has found (their side paths are open): the plan gathers there what its areas do not grow
    try { foreach (q("SELECT * FROM locations WHERE region_id = ? AND kind NOT IN ('market', 'hub') ORDER BY id", [(int)$u['region_id']])->fetchAll() as $l) if (place_known($uid, $l)) $out['known_home'][] = (int)$l['id']; } catch (Throwable $e) {}
    $chapters = []; try { $chapters = journey_chapters(); } catch (Throwable $e) {}
    foreach ((array)($req['areas'] ?? []) as $rid) {
        $rid = (int)$rid; $A = ['seal' => 0, 'rows' => [], 'best' => 0.0, 'stops' => [], 'mine' => null, 'stages' => [], 'unknown' => [], 'delve' => [], 'lair' => [], 'seeds' => [], 'visited' => 0, 'chap' => []];
        try {
            $A['seal'] = seal_held($uid, $rid) ? 1 : 0;
            foreach (region_standing_live($uid, $rid) as $k => $v) $A['rows'][$k] = round((float)$v, 2);
            $A['best'] = round((float)q_val('SELECT COALESCE(SUM(pts100), 0) FROM region_standing_best WHERE user_id = ? AND region_id = ?', [$uid, $rid]) / 100, 1);
            $A['visited'] = q_val('SELECT 1 FROM region_visits WHERE user_id = ? AND region_id = ?', [$uid, $rid]) ? 1 : 0;
            foreach (q("SELECT * FROM locations WHERE region_id = ? AND kind NOT IN ('market', 'hub') ORDER BY id", [$rid])->fetchAll() as $l) {
                $lid = (int)$l['id'];
                if (!place_known($uid, $l)) $A['unknown'][] = $lid;
                if ($l['kind'] !== 'village') continue;
                $ad = q_one('SELECT * FROM stop_adoptions WHERE location_id = ?', [$lid]);
                $A['stops'][] = [$lid, on_road($lid) ? 1 : 0, (int)($ad['tier'] ?? 0), stop_fam_count($uid, $lid), $ad && (int)$ad['user_id'] === $uid ? 1 : 0, $ad && (int)$ad['founder_id'] === $uid ? 1 : 0, $ad && $ad['user_id'] && (int)$ad['user_id'] !== $uid ? 1 : 0,
                    q_val('SELECT 1 FROM stop_stamps WHERE user_id = ? AND location_id = ?', [$uid, $lid]) ? 1 : 0];
                if ($ad && (int)$ad['user_id'] === $uid) {
                    $tiers = stop_tiers_for($l); $next = (int)$ad['tier'] + 1; $left = [];
                    if (isset($tiers[$next])) { $pool = stop_pool_of($ad); foreach (stop_tier_needs($tiers[$next]) as [$k, $q]) if ($q - (int)($pool[$k] ?? 0) > 0) $left[] = [$k, $q - (int)($pool[$k] ?? 0)]; }
                    $A['mine'] = [$lid, $next, $left];
                }
            }
            foreach (q("SELECT m.id, m.kind, m.location_id FROM landmarks m WHERE m.region_id = ? AND m.kind IN ('delve', 'lair') AND m.location_id IS NOT NULL ORDER BY m.id", [$rid])->fetchAll() as $m) {
                if (!q_val('SELECT 1 FROM landmark_clears WHERE user_id = ? AND landmark_id = ?', [$uid, (int)$m['id']])) $A[(string)$m['kind']][] = (int)$m['location_id'];
            }
            foreach (q("SELECT DISTINCT p.seed_item_id FROM plant_regions pr JOIN plants p ON p.id = pr.plant_id LEFT JOIN user_plant_knowledge k ON k.plant_id = p.id AND k.user_id = ? AND k.knowledge > 0
                        WHERE pr.region_id = ? AND pr.tier IN ('staple', 'uncommon', 'flower') AND k.plant_id IS NULL ORDER BY p.seed_item_id", [$uid, $rid])->fetchAll(PDO::FETCH_COLUMN) as $sid) $A['seeds'][] = (int)$sid;
            foreach ($chapters as $ch) {
                if ((int)$ch['region_id'] !== $rid || (int)($ch['engine'] ?? 0) !== 1) continue;
                $row = q_one('SELECT * FROM user_quests WHERE user_id = ? AND chapter_id = ?', [$uid, (int)$ch['id']]);
                $A['chap'][] = [(int)$ch['id'], $row ? 1 : 0, $row && $row['done_at'] ? 1 : 0];
                if (!$row || $row['done_at']) continue;
                $n = 0; $prog = journey_v2_progress($uid, (int)$ch['id']);
                foreach (journey_tasks((int)$ch['id']) as $t) {
                    if ($t['kind'] === 'stage') {
                        $n++;
                        if ($n === (int)$row['stage'] + 1) { $needs = []; $ready = 1; foreach (journey_need_status($u, (string)$t['spec']) as [$label, $need, $have]) { if ($have < $need) $ready = 0; } foreach (journey_needs((string)$t['spec']) as [$ty, $slug, $q]) $needs[] = [$ty, $slug, $q]; $A['stages'][] = [(int)$ch['id'], $needs, $ready]; }
                        continue;
                    }
                    $p = $prog[(int)$t['id']] ?? null;
                    if ($p && $p['done_at']) continue;
                    try { $act = journey_v2_action($u, $ch, $t, $p); if ($act && $act['button'] !== '') $out['btn'][] = [(int)$t['id'], (int)$ch['id'], (string)$t['kind']]; } catch (Throwable $e) {}
                }
            }
        } catch (Throwable $e) { $A['err'] = $e->getMessage(); }
        $out['areas'][$rid] = $A;
    }
    try { $out['seals'] = array_map('intval', q('SELECT region_id FROM region_seals WHERE user_id = ? ORDER BY region_id', [$uid])->fetchAll(PDO::FETCH_COLUMN)); } catch (Throwable $e) { $out['seals'] = []; }
    // once every Seal asked about is held: the ruins of the areas behind the doors, for the mender. [landmark, place, area, place found, my repair open, stage, [[type, slug, need, have], ...]]
    $out['ruins'] = [];
    if (!empty($req['ruin_areas']) && count($out['seals']) > 0 && !array_filter($out['areas'], fn($A) => empty($A['seal']))) {
        foreach ((array)$req['ruin_areas'] as $rid) {
            try {
                foreach (q('SELECT * FROM landmarks WHERE region_id = ? AND ruined = 1 AND location_id IS NOT NULL ORDER BY id', [(int)$rid])->fetchAll() as $m) {
                    if (!landmark_in_ruins($m, $uid)) continue;
                    $loc = q_one('SELECT * FROM locations WHERE id = ?', [(int)$m['location_id']]);
                    if (!$loc) continue;
                    $rep = q_one('SELECT * FROM landmark_repairs WHERE user_id = ? AND landmark_id = ? AND done_at IS NULL AND dropped_at IS NULL', [$uid, (int)$m['id']]);
                    $needs = []; $stage = 0;
                    if ($rep) {
                        [$stage, $def] = repair_current($rep + ['name' => $m['name']]);
                        if ($def) { $rows = rebuild_need_rows($u, $def['needs'], (int)($rep['prog'] ?? 0), $m); foreach (array_values($def['needs']) as $i => $nd) $needs[] = [(string)$nd[0], (string)$nd[1], (int)($rows[$i][1] ?? 0), (int)($rows[$i][2] ?? 0)]; }
                    }
                    $out['ruins'][] = [(int)$m['id'], (int)$m['location_id'], (int)$rid, place_known($uid, $loc) ? 1 : 0, $rep ? 1 : 0, (int)$stage, $needs];
                }
            } catch (Throwable $e) { $out['ruin_err'] = $e->getMessage(); }
        }
    }
    try { if ($tx && db()->inTransaction()) db()->rollBack(); } catch (Throwable $e) {}
    return $out;
}
