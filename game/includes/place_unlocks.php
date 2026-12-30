<?php
declare(strict_types=1);

/*
 * What mending opens. One runner answers every mend step: it stores what opened and gives the rows of the result box.
 *
 *   rwh_mend_step__place_unlocks   after a step: crops, services, paths, recipes, perks, powers => rows [kind, ref, line]
 *   rwh_mend_opens__place_unlocks  before a step: "This opens: ..."
 *   place_open($uid, $kind, $ref)  is it open? (shops, the workshop, roads, screens)
 *   lamp_power($uid, $code)        does the gnome have the power of that region's lamp?
 *   place_travel_list(), place_travel_to(), travel_is_free()   the inn's cart, the Standing Stones, free fast travel
 *
 * Data: data/place_unlocks.txt (services, havens, perks, regions, counters), the G rows of data/seed_ladder.txt (crops), the side routes (paths).
 * Nothing here has its own list of what is done: every answer comes from the mend steps, so it can always be worked out again.
 * Only definitions here.
 */

/** Steps a place needs before its service is open. */
const PLACE_SERVICE_AT = 2;
/** Region % at which a town's extras come back. */
const PLACE_TOWN_AT = ['backroom' => 50, 'market' => 75];
const PLACE_SEEDS = 6;
/** Tier => the village whose workshop lets Twigg sell it. */
const PLACE_TOOL_TIERS = [2 => 'v-na-2-1', 3 => 'v-ca-2-1', 4 => 'v-sa-2-2'];
/** What a mill has to grind => the region whose mill does it (any region's mill does what is grown everywhere). */
const PLACE_GRAINS = ['wheat' => 'NA', 'flour' => 'NA', 'oats' => 'NA', 'buckwheat' => 'NA', 'triticale' => 'NWE', 'tritordeum' => 'NWE', 'rye' => 'NWE', 'barley' => 'NWE', 'corn' => 'CA', 'amaranth' => 'CA', 'quinoa' => 'SA'];
/** The towns by the sea. */
const PLACE_COAST_TOWNS = ['NA', 'NWE', 'CB'];

// ======================= Data =======================

/** data/place_unlocks.txt: ['rows' => ["place|step" => [[kind, ref, line, before], ...]], 'counters' => ["service:code" => [name, keepers, stock, text]]]. */
function place_unlock_data(): array
{
    static $d = null;
    if ($d !== null) return $d;
    $d = ['rows' => [], 'counters' => []];
    foreach (crops5_lines('place_unlocks.txt') as $r) {
        if (str_starts_with($r[0], 'counter:')) $d['counters'][substr($r[0], 8)] = array_slice($r, 1);
        else $d['rows'][$r[0] . '|' . $r[1]][] = array_pad(array_slice($r, 2), 4, '');
    }
    return $d;
}

/** The service a village's Build opens, '' for any other place. */
function place_service(string $slug, string $code): string
{
    return (string)(array_search($slug, R5_SERVICE[$code] ?? [], true) ?: '');
}

/** Rows of a step at a place: its own, else those of its service. */
function place_step_rows(array $loc, string $code, string $step): array
{
    $rows = place_unlock_data()['rows'];
    return $rows[$loc['slug'] . '|' . $step] ?? $rows['service:' . place_service((string)$loc['slug'], $code) . '|' . $step] ?? [];
}

/** Rows of an event of a region: those of every region, then its own. A row for the same kind and ref replaces the general one. */
function place_event_rows(string $code, string $event): array
{
    $out = [];
    foreach (['*', $code] as $who) foreach (place_unlock_data()['rows'][$who . ':' . $event . '|-'] ?? [] as $r) $out[$r[0] . '|' . $r[1]] = $r;
    return array_values($out);
}

function place_text(string $line, array $loc, string $code): string
{
    if (!str_contains($line, '{')) return $line;
    $next = R5[array_search($code, R5, true) + 1] ?? $code;
    return strtr($line, ['{place}' => (string)$loc['name'], '{region}' => mend_region_name($code), '{next}' => mend_region_name($next), '{great}' => R5_GREAT[$code],
        '{town}' => preg_replace('/^The /', 'the ', (string)q_val('SELECT name FROM locations WHERE slug = ?', ['market-' . strtolower($code)]))]);
}

// ======================= Is it open? =======================

/** Steps done at a village or haven. */
function place_steps(int $uid, string $slug): int
{
    $loc = q_one('SELECT * FROM locations WHERE slug = ?', [$slug]);
    $p = $loc ? mend_place($loc) : null;
    return $p ? count(mend_done($uid, $loc, $p)) : 0;
}

/** Where a service of a region is: a village slug, or the haven's. */
function place_service_slug(string $service, string $code): string
{
    if ($service !== 'haven') return R5_SERVICE[$code][$service] ?? '';
    return (string)q_val("SELECT slug FROM locations WHERE kind = 'haven' AND name = ?", [R5_MEND[$code][1] ?? '']);
}

/**
 * Is something that mending opens open for this gnome? True for anything mending has no say in.
 *   shelf mill inn workshop road tailor haven   ref = region code, or the slug of the place
 *   tools      ref = a tier (1-4) or the slug of a tool
 *   shop       ref = shops.slug       seed    ref = a plant's slug       recipe   ref = recipes.slug (a mill grinds the grain)
 *   backroom market                   ref = region code                  travel   ref = the slug of a village (fast travel straight to it)
 */
function place_open(int $uid, string $kind, string $ref): bool
{
    if (!mend_on() || $uid < 1) return true;
    if (isset(PLACE_TOWN_AT[$kind])) return !isset(R5_FLOOR[$ref]) || mend_region_pct($uid, $ref) >= PLACE_TOWN_AT[$kind];
    if ($kind === 'haven' || isset(R5_SERVICE['NA'][$kind])) {
        $slug = isset(R5_FLOOR[$ref]) ? place_service_slug($kind, $ref) : $ref;
        return $slug !== '' && place_steps($uid, $slug) >= PLACE_SERVICE_AT;
    }
    return match ($kind) {
        'tools' => (ctype_digit($ref) ? (int)$ref : place_tool_tier($ref)) <= place_tools_max($uid),
        'shop' => place_shop_open($uid, $ref),
        'seed' => crop5_open($uid, $ref),
        'recipe' => place_recipe_open($uid, $ref),
        'travel' => lamp_power($uid, 'NWE') && place_steps($uid, $ref) >= 4,
        default => true,
    };
}

/** The tier of a tool by its slug, 0 for anything else. */
function place_tool_tier(string $slug): int
{
    static $t = null;
    if ($t === null) {
        require_once __DIR__ . '/tools.php';
        $t = [];
        foreach (TOOL_ITEMS as [, $tier, $name]) $t[tool_slug($name)] = (int)$tier;
    }
    return $t[$slug] ?? 0;
}

/** The best tool tier Twigg sells this gnome. */
function place_tools_max(int $uid): int
{
    $max = 1;
    foreach (PLACE_TOOL_TIERS as $tier => $slug) if (place_steps($uid, $slug) >= PLACE_SERVICE_AT) $max = $tier;
    return $max;
}

/** What puts a tool of this tier on the shelf. */
function place_tool_line(int $tier): string
{
    $l = q_one('SELECT name, region FROM locations WHERE slug = ?', [PLACE_TOOL_TIERS[$tier] ?? '']);
    return $l ? 'Build the workshop at ' . $l['name'] : '';
}

/** The mill a recipe waits for: a region code, '' when it needs none. */
function place_recipe_mill(string $slug): string
{
    $need = array_keys(json_decode((string)q_val('SELECT ingredients FROM recipes WHERE slug = ?', [$slug]), true) ?: []);
    $codes = array_intersect_key(PLACE_GRAINS, array_flip($need));
    usort($codes, fn(string $a, string $b): int => rw_tier($b) <=> rw_tier($a));
    return $codes[0] ?? '';
}

function place_recipe_open(int $uid, string $slug): bool
{
    $code = place_recipe_mill($slug);
    return $code === '' || place_open($uid, 'mill', $code);
}

/** Does the gnome have the power of the lamp of this region? */
function lamp_power(int $uid, string $code): bool
{
    return mend_on() && mend_lamp_lit($uid, $code);
}

// ======================= A step is done =======================

/** Every place a mend step answers to. First in the chain, so its rows head the result. */
function rwh_mend_step__place_unlocks(array $unlocks, int $uid, array $loc, string $key): array
{
    $p = mend_place($loc);
    if (!$p) return $unlocks;
    $code = $p['code'];
    $rows = match (true) {
        str_starts_with($key, 'stage:') => [],
        $key === 'lamp', str_starts_with($key, 'beat:') => array_merge(place_give_crops($uid, place_gate_crops($code . ':' . ($key === 'lamp' ? 'great' : $key))), place_event_rows($code, $key)),
        default => array_merge(place_step_rows($loc, $code, $key), place_step_crops($uid, $code, $key), $key === 'clear' ? place_show_ways($uid, $loc) : []),
    };
    if ($key === 'build') place_shops_sync($uid);
    if (mend_great_open($uid, $code)) $rows = array_merge($rows, place_show_great($uid, $code));
    foreach ($rows as $r) if ($r = place_apply($uid, $loc, $code, $r)) $unlocks[] = $r;
    return $unlocks;
}

/** Store what a row opens and make its line. Null when there is nothing to tell. */
function place_apply(int $uid, array $loc, string $code, array $row): ?array
{
    [$kind, $ref, $line] = $row;
    if ($kind === 'perk') {
        $pk = mark_catalogue()[$ref] ?? null;
        if (!$pk || !mark_mend_perk($uid, (int)$loc['id'], $ref)) return null;
        $line = $pk['name'] . ': ' . lcfirst($pk['effect']) . '.';
    } elseif ($kind === 'recipe') {
        place_teach($uid, $ref);
    } elseif ($kind === 'page' && $ref === 'title') {
        require_once __DIR__ . '/trail_sight_extras.php';
        trail_sight_give_title($uid, 'Mender of ' . mend_region_name($code));
    }
    return [$kind, $ref, place_text($line, $loc, $code)];
}

/** Write a recipe in the gnome's book. */
function place_teach(int $uid, string $slug): void
{
    $id = (int)q_val('SELECT id FROM recipes WHERE slug = ?', [$slug]);
    if ($id && !q_val('SELECT 1 FROM user_recipes WHERE user_id = ? AND recipe_id = ?', [$uid, $id])) db_insert('user_recipes', ['user_id' => $uid, 'recipe_id' => $id, 'learned_at' => now()]);
}

// ----------------------- Crops

/** The crops and flowers that wait for exactly this ("NWE:beat:25"), crops first. */
function place_gate_crops(string $gate): array
{
    require_once __DIR__ . '/seed_ladder.php';
    return array_keys(array_filter(crops5_all() + crops5_flowers(), fn(array $c, string $s): bool => crop5_gate($s)[0] === $gate, ARRAY_FILTER_USE_BOTH));
}

/** A Stock opens the next repair crop of the region, a Clear in the Maplewold the next everyday one, whichever village it is. */
function place_step_crops(int $uid, string $code, string $key): array
{
    $next = place_next_crop($uid, $code, $key);
    return $next === '' ? [] : place_give_crops($uid, [$next], $key === 'stock');
}

/** That crop, '' when there is none. */
function place_next_crop(int $uid, string $code, string $key): string
{
    if ($key !== 'stock' && $key !== 'clear') return '';
    foreach (range(1, 6) as $n) {
        foreach (place_gate_crops("$code:$key:$n") as $slug) if (!isset(seed_ladder_items($uid)[seed_ladder_plants()['slug'][$slug] ?? 0])) return $slug;
    }
    return '';
}

/** Put crops on the shelf for good; with $seeds a crop (not a flower) brings a first packet. One row for each crop, one for the flowers. */
function place_give_crops(int $uid, array $slugs, bool $seeds = true): array
{
    $rows = $flowers = [];
    foreach ($slugs as $slug) {
        $id = seed_ladder_plants()['slug'][$slug] ?? 0;
        if (!$id || isset(seed_ladder_items($uid)[$id])) continue;
        seed_ladder_item_latch($uid, $id, 'mend');
        $name = seed_ladder_plants()['item'][$id]['name'];
        if (plant5($slug)['family'] === 'flower') { $flowers[$slug] = $name; continue; }
        if ($seeds) give_item($uid, $id, PLACE_SEEDS);
        $rows[] = ['crop', $slug, $name . ' seed is on Twigg’s shelf' . ($seeds ? ', and ' . PLACE_SEEDS . ' are in your satchel.' : '.')];
    }
    if ($flowers) $rows[] = ['crop', (string)array_key_first($flowers), 'New flowers on the shelf: ' . implode(', ', $flowers) . '.'];
    return $rows;
}

// ----------------------- Paths

/** @return array<int,array> villages and havens to mend that a side path from here leads to, off the road: id => locations row. */
function place_ways(array $loc): array
{
    require_once __DIR__ . '/roads.php';
    $out = [];
    foreach (q("SELECT CASE WHEN a_id = ? THEN b_id ELSE a_id END FROM routes WHERE kind = 'side' AND (a_id = ? OR b_id = ?) ORDER BY id", array_fill(0, 3, (int)$loc['id']))->fetchAll(PDO::FETCH_COLUMN) as $id) {
        $l = q_one('SELECT * FROM locations WHERE id = ?', [$id]);
        $p = $l ? mend_place($l) : null;
        if ($p && $p['kind'] !== 'great' && (int)$l['region_id'] === (int)$loc['region_id'] && !on_road((int)$id)) $out[(int)$id] = $l;
    }
    return $out;
}

/** The ones the gnome does not know yet go on the map. */
function place_show_ways(int $uid, array $loc): array
{
    $rows = [];
    foreach (place_ways($loc) as $l) {
        if (place_known($uid, $l)) continue;
        place_show($uid, $l);
        $rows[] = ['way', (string)$l['slug'], 'The path to ' . $l['name'] . ' is clear. It is on your map.'];
    }
    return $rows;
}

function place_show(int $uid, array $loc): void
{
    unlock_entries($uid, ($loc['kind'] === 'village' ? 'village:' : 'landmark:') . $loc['slug']);
}

/** The Great Repair of a region goes on the map once it may start. */
function place_show_great(int $uid, string $code): array
{
    require_once __DIR__ . '/roads.php';
    $l = q_one('SELECT * FROM locations WHERE id = ?', [(int)(mend_great_lm($code)['location_id'] ?? 0)]);
    if (!$l || place_known($uid, $l)) return [];
    place_show($uid, $l);
    return [['way', (string)$l['slug'], 'Now on your map: ' . $l['name'] . '. It is time.']];
}

// ----------------------- Arrival

/** First steps in a region: its guide, and word of the seeds it starts with. The rows; record_region_visit() shows them. */
function place_arrival(int $uid, int $regionId): array
{
    $code = mend_code($regionId);
    if (!mend_on() || $code === '') return [];
    $guide = 'region:' . strtolower($code);
    if (!q_val('SELECT 1 FROM user_guides WHERE user_id = ? AND guide_key = ?', [$uid, $guide])) db_insert('user_guides', ['user_id' => $uid, 'guide_key' => $guide, 'read_at' => now()]);
    unlock_entries($uid, $guide);
    $names = array_map(fn(string $s): string => seed_ladder_plants()['item'][seed_ladder_plants()['slug'][$s]]['name'], place_gate_crops($code . ':arrive'));
    return [['crop', crops5_list($code, 'start')[0], 'New at the seed counters: ' . implode(', ', $names) . '.'],
        ['page', $guide, 'The gardening guide of ' . mend_region_name($code) . ' is in your Almanac.']];
}

// ======================= Before a step =======================

/** The lines of "This opens". The other modules add theirs. */
function rwh_mend_opens__place_unlocks(array $lines, int $uid, array $loc, string $key): array
{
    $p = mend_place($loc);
    if (!$p) return $lines;
    if ($key === 'build') {
        return array_map(fn(array $r): string => place_text($r[3], $loc, $p['code']), place_step_rows($loc, $p['code'], 'build')) ?: $lines;
    }
    if ($key === 'stage:4') {
        $power = array_filter(place_event_rows($p['code'], 'lamp'), fn(array $r): bool => in_array($r[0], ['road', 'power'], true));
        return array_values(array_map(function (array $r) use ($loc, $p): string {   // half a sentence each, they stand after "Opens"
            $t = place_text($r[2], $loc, $p['code']);
            return $r[0] === 'road' ? (preg_match('/The road to (.+) is open/', $t, $m) ? 'the road to ' . $m[1] : 'every road') : lcfirst(rtrim($t, '.'));
        }, $power));
    }
    $next = place_next_crop($uid, $p['code'], $key);
    $name = $next === '' ? '' : strtolower(seed_ladder_plants()['item'][seed_ladder_plants()['slug'][$next]]['name']);
    if ($key === 'stock') return $name === '' ? [] : [$name . ' to grow, with ' . PLACE_SEEDS . ' seeds'];
    if ($key !== 'clear') return $lines;
    if ($name !== '') $lines[] = $name . ' seed at Twigg’s';
    foreach (place_ways($loc) as $l) if (!place_known($uid, $l)) $lines[] = 'the path to ' . $l['name'];
    return $lines;
}

// ======================= Counters in the villages =======================

/** The slug of a counter's shop: the tailor is the region's outfitter, moved to its village. */
function place_shop_slug(string $service, string $code): string
{
    return strtolower($code) . ($service === 'tailor' ? '-outfitters' : '-' . $service);
}

/** [service, code] of one of these shops, null for any other. */
function place_shop_of(string $slug): ?array
{
    foreach (R5 as $code) foreach (['shelf', 'mill', 'haven', 'tailor'] as $s) if ($slug === place_shop_slug($s, $code)) return [$s, $code];
    return null;
}

function place_shop_open(int $uid, string $slug): bool
{
    $of = place_shop_of($slug);
    return !$of || place_open($uid, $of[0], $of[1]);
}

/** Make every counter match what is built: open where it is, closed where it is not. Safe to repeat. */
function place_shops_sync(int $uid): void
{
    foreach (R5 as $code) foreach (['shelf', 'mill', 'haven', 'tailor'] as $s) {
        $slug = place_shop_slug($s, $code);
        $open = place_open($uid, $s, $code);
        if ($open) place_shop_make($s, $code, $slug);
        q('UPDATE shops SET open = ? WHERE slug = ?', [(int)$open, $slug]);
        if ($s !== 'tailor') foreach (explode(',', place_unlock_data()['counters'][$s . ':' . $code][1]) as $npc) q('UPDATE npcs SET active = ? WHERE slug = ?', [(int)$open, $npc]);
    }
}

function place_shop_make(string $service, string $code, string $slug): void
{
    $loc = (int)q_val('SELECT id FROM locations WHERE slug = ?', [place_service_slug($service, $code)]);
    if (!$loc) return;
    if ($service === 'tailor') { place_tailor_move($slug, $loc); return; }
    if (q_val('SELECT 1 FROM shops WHERE slug = ?', [$slug])) return;
    [$name, $keepers, $stock, $text] = place_unlock_data()['counters'][$service . ':' . $code];
    $shop = db_insert('shops', ['name' => $name, 'slug' => $slug, 'location_id' => $loc, 'shop_type' => $service === 'shelf' ? 'seeds' : 'food', 'restock_minutes' => 60, 'description' => $text]);
    place_shop_stock($shop, $stock, $code);
    foreach (explode(',', $keepers) as $keeper) if ($npc = (int)q_val('SELECT id FROM npcs WHERE slug = ?', [$keeper])) place_keeper($npc, $loc, $shop, $name);
}

/** Someone who had no work comes to live here and minds the counter. */
function place_keeper(int $npc, int $loc, int $shop, string $name): void
{
    db_update('npcs', ['home_location_id' => $loc, 'bio' => 'Keeps the counter at ' . $name . '.'], 'id = ?', [$npc]);
    q('DELETE FROM npc_schedules WHERE npc_id = ?', [$npc]);
    foreach ([['working', $shop, 6, 22], ['resting', null, 22, 6]] as [$what, $at, $from, $to]) {
        db_insert('npc_schedules', ['npc_id' => $npc, 'location_id' => $loc, 'shop_id' => $at, 'activity' => $what, 'start_hour' => $from, 'end_hour' => $to]);
    }
}

/** "seeds" = the everyday ones and the region's, at the card price; else items at twice their worth. */
function place_shop_stock(int $shop, string $stock, string $code): void
{
    require_once __DIR__ . '/seed_ladder.php';
    $want = $stock === 'seeds'
        ? array_map(fn(string $s): int => seed_ladder_plants()['slug'][$s] ?? 0, array_keys(array_filter(crops5_all() + crops5_flowers(), fn(array $c): bool => in_array($c['home'], ['ALL', $code], true))))
        : array_map('item_id_by_slug', explode(',', $stock));
    foreach (array_filter($want) as $id) {
        $price = (int)q_val('SELECT base_price FROM items WHERE id = ?', [$id]) * ($stock === 'seeds' ? 1 : 2);
        db_insert('shop_stock', ['shop_id' => $shop, 'item_id' => $id, 'price_min' => $price, 'price_max' => $price, 'current_price' => $price, 'max_stock' => 20, 'current_stock' => 20, 'restock_chance' => 100]);
    }
}

/** The region's outfitter and its people live in the tailor's village. */
function place_tailor_move(string $slug, int $loc): void
{
    require_once __DIR__ . '/wearables.php';
    wear_ensure_items();
    $shop = (int)q_val('SELECT id FROM shops WHERE slug = ?', [$slug]);
    if (!$shop || (int)q_val('SELECT location_id FROM shops WHERE id = ?', [$shop]) === $loc) return;
    q('UPDATE shops SET location_id = ? WHERE id = ?', [$loc, $shop]);
    foreach (q('SELECT DISTINCT npc_id FROM npc_schedules WHERE shop_id = ?', [$shop])->fetchAll(PDO::FETCH_COLUMN) as $npc) {
        q('UPDATE npcs SET home_location_id = ? WHERE id = ?', [$loc, $npc]);
        q('UPDATE npc_schedules SET location_id = ? WHERE npc_id = ?', [$loc, $npc]);
    }
}

/** On every page, one small question: a new version or a new shop means the counters are set right again. */
function rwh_boot__place_unlocks(mixed $v): mixed
{
    $uid = (int)setting('app_player_id');
    if (!mend_on() || $uid < 1) return $v;
    $now = APP_VERSION . ':' . q_val('SELECT COUNT(*) FROM shops');
    if (setting('place_shops_v') === $now) return $v;
    place_shops_sync($uid);
    set_setting('place_shops_v', APP_VERSION . ':' . q_val('SELECT COUNT(*) FROM shops'));
    setting('__reload__');
    return $v;
}

// ======================= Travel =======================

/** Fast travel that costs nothing: level 93, or the galleon's wind (a rainy day, or from one coast town to another). */
function travel_is_free(array $u, int $regionId): bool
{
    if (!mend_on()) return false;
    if (level_has($u, 'travel_free')) return true;
    if (!lamp_power((int)$u['id'], 'CB')) return false;
    $here = (int)q_val('SELECT region_id FROM locations WHERE id = ?', [(int)($u['location_id'] ?? 0)]);
    if (in_array(gclock_my_weather(q_val('SELECT gnomish_name FROM regions WHERE id = ?', [$here]) ?: null), ['rain', 'storm'], true)) return true;
    return in_array(mend_code($here), PLACE_COAST_TOWNS, true) && in_array(mend_code($regionId), PLACE_COAST_TOWNS, true);
}

/**
 * Places the gnome can be at in one step, besides the region towns of the World page: the town, by the inn's cart, from a village with a mended inn;
 * and with the power of the Standing Stones every village that is mended. [['loc' => row, 'by' => inn|stones, 'cost' => Petals, 'energy' => n], ...]
 */
function place_travel_list(array $u): array
{
    if (!mend_on()) return [];
    $uid = (int)$u['id'];
    $here = q_one('SELECT * FROM locations WHERE id = ?', [(int)($u['location_id'] ?? 0)]) ?: [];
    $out = [];
    $p = $here ? mend_place($here) : null;
    if ($p && place_service((string)$here['slug'], $p['code']) === 'inn' && place_open($uid, 'inn', $p['code'])) {
        $out[] = ['loc' => q_one('SELECT * FROM locations WHERE slug = ?', ['market-' . strtolower($p['code'])]), 'by' => 'inn', 'cost' => 0, 'energy' => 0];
    }
    if (!lamp_power($uid, 'NWE')) return $out;
    require_once __DIR__ . '/world.php';
    foreach (R5 as $code) {
        if (!mend_region_open($uid, $code)) continue;
        $places = array_filter(mend_places_of($code), fn(array $l): bool => mend_place($l)['kind'] === 'village' && (int)$l['id'] !== (int)($here['id'] ?? 0));
        $done = mend_done_map($uid, array_keys($places));
        $quote = null;
        foreach ($places as $id => $l) {
            if (count($done[$id] ?? []) < 4) continue;
            $quote ??= travel_quote($u, (int)$l['region_id']);
            $out[] = ['loc' => $l, 'by' => 'stones', 'cost' => travel_is_free($u, (int)$l['region_id']) ? 0 : (int)$quote['cost'], 'energy' => (int)$quote['energy']];
        }
    }
    return $out;
}

/** The words on its button: "🐎 Cart · free", "🗿 Stones · 40 Petals". */
function place_travel_label(array $t): string
{
    return ($t['by'] === 'inn' ? '🐎 Cart' : '🗿 Stones') . ' · ' . ($t['cost'] > 0 ? money((int)$t['cost']) : 'free') . ($t['energy'] > 0 ? ' · ⚡' . (int)$t['energy'] : '');
}

/** Go to one of them. [ok, message]. */
function place_travel_to(array $u, int $locId): array
{
    require_once __DIR__ . '/world.php';
    if (($why = travel_blocked($u)) !== '') return [false, $why];
    $t = array_values(array_filter(place_travel_list($u), fn(array $t): bool => (int)$t['loc']['id'] === $locId))[0] ?? null;
    if (!$t) return [false, 'There is no quick way there yet.'];
    if (q('UPDATE users SET coins = coins - ?, energy = energy - ?, location = ?, location_id = ?, arrived_at = ? WHERE id = ? AND coins >= ? AND energy >= ?',
        [$t['cost'], $t['energy'], $t['loc']['region'], $locId, now(), (int)$u['id'], $t['cost'], $t['energy']])->rowCount() !== 1) {
        return [false, 'You need ' . money($t['cost']) . ' and ' . $t['energy'] . ' energy to travel there.'];
    }
    record_region_visit((int)$u['id'], (int)$t['loc']['region_id']);
    $paid = implode(', ', array_filter([$t['cost'] ? '−' . money($t['cost']) : '', $t['energy'] ? '−' . $t['energy'] . ' energy' : '']));
    return [true, ($t['by'] === 'inn' ? 'The cart from the inn takes you to ' : 'You step between two stones, and out at ') . preg_replace('/^The /', 'the ', $t['loc']['name']) . '.' . ($paid !== '' ? " ($paid)" : '')];
}
