<?php
// Can everything be reached? A new gnome mends all five regions, always choosing among the steps whose needs can be had with what is open at that moment.
// Usage: php tests/reach.php      plays it four times: the first possible step, the last, and two shuffled orders.
//   A place counts as reached only by roads and by side paths that are shown on the map: no wandering, no luck, no harvest-count fallback.
declare(strict_types=1);
if (!isset($argv[1])) {
    $bad = 0;
    foreach (['first', 'last', '7', '23'] as $how) {
        echo "######## order: $how\n";
        passthru(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(__FILE__) . ' ' . $how, $rc);
        $bad += $rc ? 1 : 0;
    }
    echo $bad ? "FAIL $bad of 4 runs\n" : "all 4 runs passed\n";
    exit($bad ? 1 : 0);
}
require __DIR__ . '/rw_app.php';
$uid = rw_app();
mend_load();
foreach (['roads', 'tools', 'road_kinds', 'closed_roads', 'world', 'wearables', 'adventure'] as $f) require_once APP_ROOT . "/includes/$f.php";
wear_ensure_items();   // as any page does: the outfitters exist
$how = $argv[1];
if (ctype_digit($how)) mt_srand((int)$how);

// ======================= What can be had now =======================

/** Give the gnome the best walking tools Twigg sells now, as a player would buy them. */
function best_tools(int $uid): void
{
    foreach (TOOL_ITEMS as [$type, $tier, $name]) {
        $id = item_id_by_slug(tool_slug($name));
        if (!in_array($type, ['lantern', 'staff'], true) || !q_val('SELECT 1 FROM shop_stock st JOIN shops s ON s.id = st.shop_id WHERE s.open = 1 AND st.item_id = ?', [$id])) continue;
        if (seed_ladder_buy_block(rw_app_user($uid), ['item_id' => $id, 'shop_id' => 0]) === '' && !q_val('SELECT 1 FROM user_items WHERE user_id = ? AND item_id = ? AND qty > 0', [$uid, $id])) give_item($uid, $id, 1);
    }
}

/** @return array<int,array> every place the gnome can walk to from home by roads and shown paths: id => locations row. */
function reached(int $uid): array
{
    static $routes = null, $locs = null;
    $routes ??= q('SELECT * FROM routes')->fetchAll();
    $locs ??= array_column(q('SELECT * FROM locations')->fetchAll(), null, 'id');
    closed_roads_flush();
    $u = rw_app_user($uid);
    $seen = [(int)$u['location_id'] => $locs[(int)$u['location_id']]];
    for ($todo = array_keys($seen); $todo;) {
        $at = array_pop($todo);
        foreach ($routes as $r) {
            if ((int)$r['a_id'] !== $at && (int)$r['b_id'] !== $at) continue;
            $to = (int)$r['a_id'] === $at ? (int)$r['b_id'] : (int)$r['a_id'];
            if (isset($seen[$to]) || !isset($locs[$to]) || road_closed($u, $r, $at)) continue;
            if ($r['kind'] === 'side' && !on_road($to) && !place_known($uid, $locs[$to])) continue;
            $seen[$to] = $locs[$to];
            $todo[] = $to;
        }
    }
    return $seen;
}

/** Is the item on the shelf of an open shop, and sold to this gnome? */
function on_shelf(int $uid, int $item): bool
{
    return q_val('SELECT 1 FROM shop_stock st JOIN shops s ON s.id = st.shop_id WHERE s.open = 1 AND st.item_id = ?', [$item]) && seed_ladder_buy_block(rw_app_user($uid), ['item_id' => $item, 'shop_id' => 0]) === '';
}

/** Can the gnome hold a tool of this type and tier (or better) now: from the start basket or a shop? '' = no tool needed. */
function has_tool(int $uid, string $type, int $tier): bool
{
    if ($type === '') return true;
    foreach (TOOL_ITEMS as [$t, $n, $name]) {
        if ($t !== $type || $n < $tier || !place_open($uid, 'tools', (string)$n)) continue;
        $id = item_id_by_slug(tool_slug($name));
        if (on_shelf($uid, $id) || q_val('SELECT 1 FROM user_items WHERE user_id = ? AND item_id = ? AND qty > 0', [$uid, $id])) return true;
    }
    return false;
}

/** '' when an item can be had now, else what is in the way. $w = ['uid', 'lands' => [landscape => true]]. */
function had(string $slug, array $w, array $chain = []): string
{
    if (isset($chain[$slug])) return "$slug needs itself";
    $chain[$slug] = true;
    $id = item_id_by_slug($slug);
    if (!$id) return "no item $slug";
    $why = [];
    foreach (q('SELECT slug, seed_item_id FROM plants WHERE produce_item_id = ?', [$id])->fetchAll() as $plant) {   // any season: off season a crop only takes a sleep more
        if (opened($w['uid'], $plant['slug']) && on_shelf($w['uid'], (int)$plant['seed_item_id'])) return '';
        $why[] = $plant['slug'] . (opened($w['uid'], $plant['slug']) ? ' has no seed in a shop' : ' is closed');
    }
    foreach (q('SELECT landscapes, rarity, tool, cond FROM gatherables WHERE item_id = ? AND active = 1', [$id])->fetchAll() as $g) {
        $tier = ['common' => 1, 'uncommon' => 2, 'rare' => 3][$g['rarity']];
        $land = array_map('trim', explode(',', $g['landscapes']));
        if (str_starts_with((string)$g['cond'], '!')) { $why[] = "$slug is only there when {$g['cond']}"; continue; }
        if (has_tool($w['uid'], (string)$g['tool'], $tier) && ($land === ['any'] || array_intersect_key(array_flip($land), $w['lands']))) return '';
        $why[] = "$slug asks tool tier $tier and " . implode('/', $land);
    }
    $row = ['item_id' => $id, 'shop_id' => 0];
    if (q_val("SELECT 1 FROM shop_stock st JOIN shops s ON s.id = st.shop_id JOIN items i ON i.id = st.item_id WHERE s.open = 1 AND st.item_id = ? AND i.category <> 'seed'", [$id])
        && seed_ladder_row_open(rw_app_user($w['uid']), $row)) return '';
    foreach (q('SELECT slug, ingredients, category FROM recipes WHERE output_item_id = ?', [$id])->fetchAll() as $r) {
        if ($r['category'] === 'cooking' && !array_filter(R5, fn($c) => place_open($w['uid'], 'inn', $c))) { $why[] = $r['slug'] . ' waits for a hearth'; continue; }
        if (!place_open($w['uid'], 'recipe', $r['slug'])) { $why[] = $r['slug'] . ' waits for a mill'; continue; }
        $miss = array_filter(array_map(fn($s) => part_key((string)$s) ? '' : had((string)$s, $w, $chain), array_keys(json_decode($r['ingredients'], true))));
        if (!$miss) return '';
        $why[] = $r['slug'] . ': ' . implode(', ', $miss);
    }
    return $why ? implode('; ', $why) : "nothing gives $slug";
}

/** Opened by arriving or mending (not by the count of harvests). */
function opened(int $uid, string $plant): bool
{
    $c = plant5($plant);
    if (!$c) return false;
    return $c['opens'] === 'start' ? crop5_open($uid, $plant) : isset(seed_ladder_items($uid)[seed_ladder_plants()['slug'][$plant] ?? 0]);
}

/** The same for a need of a step: a token stands for any item of its kind. */
function need(string $slug, string $code, array $w): string
{
    $any = match ($slug) {
        'built' => ['building-stone', 'plank', 'rope'],
        'fine', 'rare' => q('SELECT i.slug FROM gatherables g JOIN items i ON i.id = g.item_id WHERE g.active = 1 AND g.rarity ' . ($slug === 'rare' ? "= 'rare'" : "<> 'common'"))->fetchAll(PDO::FETCH_COLUMN),
        'meal' => q("SELECT i.slug FROM recipes r JOIN items i ON i.id = r.output_item_id WHERE r.category = 'cooking' AND r.tier = 'meal'")->fetchAll(PDO::FETCH_COLUMN),
        'deco' => q("SELECT slug FROM items WHERE category = 'decor'")->fetchAll(PDO::FETCH_COLUMN),
        'a', 'b' => [repair_locals($code)[$slug]],
        default => [$slug],
    };
    $why = '';
    foreach ($any as $s) if (($why = had($s, $w)) === '') return '';
    return "$slug: $why";
}

/** Do one step without its goods, as mend_debug_set() does; the hooks run. */
function do_step(int $uid, array $loc, string $key): array
{
    $p = mend_place($loc);
    $u = rw_app_user($uid);
    return mend_after($uid, $loc, $p, db_tx(fn(): array => mend_finish($u, $loc, $p, $key, mend_result())));
}

echo "== before anything\n";
$closed = array_filter([['shelf', 'NA'], ['mill', 'NA'], ['inn', 'v-na-1-2'], ['road', 'NA'], ['tools', '2'], ['tools', 'miner-s-lantern'], ['backroom', 'NA'], ['shop', 'na-shelf'], ['recipe', 'berry-tart'], ['seed', 'beet'], ['travel', 'v-na-1-1']], fn($k) => place_open($uid, ...$k));
ok('closed: shelf, mill, inn, roads, better tools, back room, grain, beet', !$closed, json_encode(array_values($closed)));
$open = array_filter([['tools', '1'], ['tools', 'tin-lantern'], ['shop', 'twigg-s-seed-emporium'], ['recipe', 'green-pea-soup'], ['seed', 'pea'], ['anything', 'else']], fn($k) => !place_open($uid, ...$k));
ok('open: tier 1, Twigg, pea soup, peas', !$open, json_encode(array_values($open)));
$row = q_one("SELECT st.* FROM shop_stock st JOIN items i ON i.id = st.item_id WHERE i.slug = 'miner-s-lantern'");
[$ok, $msg] = buy_from_shop(rw_app_user($uid), (int)$row['id'], 1);
ok('a tier 2 tool is refused with what brings it', !$ok && str_contains($msg, 'Build the workshop at Acornby'), $msg);
ok('no outfitter is open before its tailor', place_shops_sync($uid) === null && !q_val("SELECT 1 FROM shops WHERE shop_type = 'outfitter' AND open = 1"));

// ======================= The five regions =======================

$steps = 0; $told = [];
$count = function (array $rows) use (&$told): void { foreach ($rows as [$kind, $ref, $line]) { $told[$kind][] = $ref; if ($line === '' || str_contains($line, '{')) $told['bad'][] = "$kind $ref: $line"; } };
foreach (R5 as $i => $code) {
    echo "== $code\n";
    ok('the region is open', region_gate_open($uid, seal_region_id($code)));
    $town = q_one('SELECT * FROM locations WHERE slug = ?', ['market-' . strtolower($code)]);
    ok('the town can be walked to', isset(reached($uid)[(int)$town['id']]));
    record_region_visit($uid, (int)$town['region_id']);
    ok('its guide is there, and its start crops', (bool)q_val('SELECT 1 FROM user_guides WHERE user_id = ? AND guide_key = ?', [$uid, 'region:' . strtolower($code)])
        && !array_filter(crops5_list($code, 'start'), fn($s) => !crop5_open($uid, $s)));
    $own = array_filter(q('SELECT DISTINCT landscape FROM locations WHERE region_id = ?', [seal_region_id($code)])->fetchAll(PDO::FETCH_COLUMN)); $far = [];
    foreach (mend_places_of($code) as $loc) if (mend_place($loc)['kind'] === 'village') foreach (mend_home($loc)['find'] as [$slug]) {
        $lands = array_map('trim', explode(',', (string)q_val('SELECT GROUP_CONCAT(g.landscapes) FROM gatherables g JOIN items i ON i.id = g.item_id WHERE i.slug = ? AND g.active = 1', [$slug])));
        if (!in_array('any', $lands, true) && !array_intersect($lands, $own)) $far[] = "$loc[name]: $slug";
    }
    ok('what they miss at home is found in the region itself', !$far, implode(', ', $far));
    $stuck = ''; $shown70 = null; $before = count($told['way'] ?? []);
    while (mend_region_steps($uid, $code) < 26) {
        best_tools($uid);
        $at = reached($uid);
        $w = ['uid' => $uid, 'lands' => array_flip(array_filter(array_column($at, 'landscape')))];
        $can = $why = [];
        foreach (mend_places_of($code) as $id => $loc) {
            $p = mend_place($loc);
            foreach (mend_open_keys(mend_done($uid, $loc, $p), $p) as $key) {
                $no = isset($at[$id]) ? [] : ['cannot walk there'];
                $h = $key === 'home' ? mend_home($loc) : null;
                if ($h && $h['to'] && !isset($at[(int)$h['to']['id']])) $no[] = 'cannot walk to ' . $h['to']['name'];
                $needs = match ($key) { 'build' => mend_build_needs($uid, $loc, $p)[0], 'stock' => mend_stock_needs($uid, $loc, $p), 'home' => $h['find'], default => [] };
                foreach ($needs as [$slug]) $no[] = need($slug, $code, $w);
                if ($no = array_filter($no)) $why[] = $loc['name'] . " $key: " . implode(', ', $no);
                else $can[] = [$loc, $key];
            }
        }
        if (!$can) { $stuck = implode(' | ', $why); break; }
        [$loc, $key] = $can[$how === 'first' ? 0 : ($how === 'last' ? count($can) - 1 : mt_rand(0, count($can) - 1))];
        $count(do_step($uid, $loc, $key)['unlocks']);
        $steps++;
        $great = mend_great_lm($code);
        if ($shown70 === null && mend_great_open($uid, $code)) { best_tools($uid); $shown70 = isset(reached($uid)[(int)$great['location_id']]); }
    }
    ok('all 26 steps, each with goods that can be had by then', $stuck === '', $stuck);
    ok('at 70% the Great Repair is on the map and can be walked to', $shown70 === true);
    $r = mend_great_start(rw_app_user($uid), $code); $no = [];
    foreach ($r ? repair_stages(repair_full($r + ['name' => R5_GREAT[$code]])) : [] as $n => $st) foreach ($st['needs'] as $nd) {
        if (in_array($nd[0], ['item', 'meal', 'fine', 'deco'], true) && ($x = need($nd[0] === 'item' ? $nd[1] : $nd[0], $code, $w)) !== '') $no[] = "stage $n: $x";
    }
    ok('its goods can be had too', $r && !$no, implode(' | ', $no));
    $no = [];   // ruins that are nobody's job: mended for the XP
    foreach (q('SELECT m.*, l.id AS lid FROM landmarks m JOIN locations l ON l.id = m.location_id WHERE m.ruined = 1 AND m.region_id = ?', [seal_region_id($code)])->fetchAll() as $lm) {
        if ($lm['name'] === R5_GREAT[$code]) continue;
        if (!q_val('SELECT 1 FROM routes WHERE a_id = ? OR b_id = ?', [$lm['lid'], $lm['lid']])) $no[] = "$lm[name] has no path";   // found by wandering
        foreach (repair_stages($lm) as $n => $st) foreach ($st['needs'] as $nd) if (in_array($nd[0], ['item', 'meal', 'fine', 'deco'], true) && ($x = need($nd[0] === 'item' ? $nd[1] : $nd[0], $code, $w)) !== '') $no[] = "$lm[name] $n: $x";
    }
    ok('the ruins beside it can be mended', !$no, implode(' | ', $no));
    if ($i < 4) ok('the next region is still dark', !region_gate_open($uid, seal_region_id(R5[$i + 1])));
    mend_debug_set($uid, $code, 26, true);
    ok('the lamp gives its power', lamp_power($uid, $code));
    $left = array_filter(array_merge(crops5_list($code), crops5_list($code, 'flower')), fn($s) => !opened($uid, $s));
    ok('every crop and flower of the region is on the shelf', !$left, implode(', ', $left));
    $shut = array_filter(['shelf', 'mill', 'inn', 'workshop', 'road', 'tailor', 'haven', 'backroom', 'market'], fn($k) => !place_open($uid, $k, $code));
    ok('every service is open', !$shut, implode(', ', $shut));
    $shelf = seed_ladder_shop_ctx((int)q_val('SELECT id FROM shops WHERE slug = ?', [place_shop_slug('shelf', $code)]));
    ok('its seed shelf keeps back what is still to come, as Twigg does', ($shelf['kind'] ?? '') === 'town');
    foreach (['shelf', 'mill', 'haven', 'tailor'] as $s) {
        $shop = q_one('SELECT s.*, l.slug AS at FROM shops s JOIN locations l ON l.id = s.location_id WHERE s.slug = ?', [place_shop_slug($s, $code)]);
        ok("the $s has a counter in its place, people for it, and goods", $shop && (int)$shop['open'] === 1 && $shop['at'] === place_service_slug($s, $code)
            && q_val("SELECT COUNT(*) FROM npc_schedules s JOIN npcs n ON n.id = s.npc_id WHERE s.shop_id = ? AND s.activity = 'working' AND n.active = 1 AND n.home_location_id = ?", [$shop['id'], $shop['location_id']]) > 0
            && q_val('SELECT COUNT(*) FROM shop_stock WHERE shop_id = ?', [$shop['id']]) > 0, json_encode($shop));
    }
}

echo "== all of it\n";
ok('130 steps', $steps === 130, (string)$steps);
$left = array_filter(array_merge(array_keys(crops5_all()), array_keys(crops5_flowers())), fn($s) => !opened($uid, $s));
ok('only the crops of the garden rubble are left', array_values($left) === ['dill', 'pumpkin', 'cabbage', 'thyme'], implode(', ', $left));
ok('every line says something', empty($told['bad']), implode(' | ', $told['bad'] ?? []));
ok('each crop is told once', count($told['crop'] ?? []) === count(array_unique($told['crop'] ?? [])));
ok('perks: every row of the file is held', count($told['perk'] ?? []) === count(array_filter(array_keys(place_unlock_data()['rows']), fn($k) => str_ends_with($k, '|mended'))) && count(mark_held($uid)) === count($told['perk']), json_encode($told['perk'] ?? []));
ok('five recipes, all in the book', count($told['recipe'] ?? []) === 5 && (int)q_val('SELECT COUNT(*) FROM user_recipes ur JOIN recipes r ON r.id = ur.recipe_id WHERE ur.user_id = ? AND r.slug IN (' . implode(',', array_fill(0, 5, '?')) . ')', array_merge([$uid], $told['recipe'])) === 5, json_encode($told['recipe'] ?? []));
ok('tool tier 4', place_open($uid, 'tools', '4') && place_open($uid, 'tools', 'masterwork-barrow'));
$kinds = array_filter(array_map(fn($id) => rk_of((int)$id)['kind'] ?? '', q('SELECT id FROM routes')->fetchAll(PDO::FETCH_COLUMN)));
ok('no toll, fare or bad road is left, only tunnels and passes', !array_diff($kinds, ['tunnel', 'pass']) && count($kinds) > 5, json_encode($kinds));

echo "== travel\n";
$at = fn(string $slug) => rw_app_user(q('UPDATE users SET location_id = (SELECT id FROM locations WHERE slug = ?), location = (SELECT region FROM locations WHERE slug = ?), energy = 50, coins = 5000 WHERE id = ?', [$slug, $slug, $uid]) ? $uid : 0);
$u = $at('v-nwe-1-3');
$list = array_column(array_map(fn($t) => ['s' => $t['loc']['slug']] + $t, place_travel_list($u)), null, 's');
ok('from an inn: the cart to town for nothing, and the stones to the 29 other villages', count($list) === 30 && $list['market-nwe']['by'] === 'inn' && $list['market-nwe']['cost'] === 0 && $list['v-sa-4-2']['by'] === 'stones', (string)count($list));
[$ok, $msg] = place_travel_to($u, (int)$list['v-na-2-1']['loc']['id']);
ok('the stones take you there', $ok && q_val('SELECT l.slug FROM users u JOIN locations l ON l.id = u.location_id WHERE u.id = ?', [$uid]) === 'v-na-2-1', $msg);
$u = $at('market-na');
ok('coast town to coast town is free', travel_is_free($u, seal_region_id('CB')) && travel_is_free($u, seal_region_id('NWE')));
ok('at level 93 all of it is free, at 73 a walk is a quarter shorter', travel_is_free(['level' => 93] + $u, seal_region_id('SA')) && walk_mark_pct(['level' => 73] + $u, 1, 2, 0) - walk_mark_pct(['level' => 72] + $u, 1, 2, 0) === RK_FAST_PCT);
q("DELETE FROM landmark_rebuilds WHERE user_id = ?", [$uid]);
ok('without the lamps only the cart is left', !place_travel_to($u, (int)$list['v-na-1-3']['loc']['id'])[0] && count(place_travel_list($at('v-na-1-2'))) === 1 && !travel_is_free($u, seal_region_id('CB')));
rw_app_end();
