<?php
declare(strict_types=1);
/**
 * Lasting marks: the second half of the info flags (class F, family A5): 37 flags that put something real on the route menu, the satchel,
 * the World map, friends, the garden, the kitchen and tea pages, the passport and the Red Rock Songlines
 * (claude/perk-plans/s6b-flags-routes-world-other.md; mechanism: stop_mark_flags.php, MARK_FLAG_FX + MARK_FLAG_FX_B).
 *
 * MARK_FLAG_FX_B: perk key => [slot, renderer]. A slot may name several pages ('a|b'). Renderers (mkf_*) return optional tag/line/text strings,
 * [] when their data is missing, read through the mkf_cache() and never write. The few things that have no history in the game (roads walked,
 * the day of a visit, chat lines heard, pests) are kept in four small logs, written only while lasting marks are on, for every gnome.
 * Slots: route (a route's card), fasttravel (a World fast-travel row), satchel_item / satchel_top, world_map, delve_menu, friend_panel,
 * friend_grid, friend_talk, garden_tile, recipe_item, craft_top, tea_row, tea_journal, passport_region, passport_stamp, own (built where it is drawn).
 */

require_once __DIR__ . '/stop_mark_flags.php';

const MARK_FLAG_FX_B = [
    'a_long_way_in_both_directions' => ['route', 'mkf_place_level'],
    'canoes_counted_home' => ['route', 'mkf_walk_land'],
    'counts_the_shadows' => ['route', 'mkf_arrive_daypart'],
    'five_roads_worth_of_gossip' => ['route', 'mkf_gossip_weather'],
    'harbour_masters_log' => ['route', 'mkf_last_walked'],
    'poled_every_channel' => ['route', 'mkf_never_walked'],
    'return_ticket' => ['route', 'mkf_back_cost'],
    'sized_up_the_condor' => ['route', 'mkf_lair_boss'],
    'the_waterfall_carries_a_tune' => ['route', 'mkf_wonder_new_today'],
    'three_roads_and_a_long_way' => ['route', 'mkf_happening_there'],
    'lizard_on_the_bollard' => ['fasttravel', 'mkf_energy_left'],
    'counted_goatbells' => ['satchel_item', 'mkf_gather_lands'],
    'grafters_label' => ['satchel_item', 'mkf_seed_got'],
    'reads_the_weave' => ['satchel_item', 'mkf_crop_origin'],
    'shell_weight_scales' => ['satchel_item', 'mkf_shop_sells'],
    'steam_room_recipes' => ['satchel_item', 'mkf_recipe_count'],
    'tinkers_squint' => ['satchel_item', 'mkf_tool_worn'],
    'old_herbalists_almanac' => ['satchel_item', 'mkf_seed_here'],
    'nose_for_masala' => ['satchel_item|satchel_top', 'mkf_masala'],
    'answered_beacon' => ['world_map', 'mkf_beacon_bars'],
    'counted_from_the_top' => ['world_map', 'mkf_zone_unfound'],
    'star_counters_chart' => ['world_map', 'mkf_stop_last_days'],
    'steppe_beacon_chain' => ['world_map', 'mkf_beacon_chain'],
    'thar_she_blows' => ['world_map', 'mkf_wind_up'],
    'cartographers_corrections' => ['own', ''],
    'songline_hummed_back' => ['delve_menu', 'mkf_songline_kinds'],
    'one_question_each' => ['friend_panel|friend_grid', 'mkf_last_chat'],
    'a_vow_against_repeating_yourself' => ['own', ''],
    'guinea_fowl_alarm' => ['garden_tile', 'mkf_pest_lately'],
    'night_scented_bed' => ['garden_tile', 'mkf_weeds_soon'],
    'sundial_on_the_quay' => ['garden_tile', 'mkf_water_lasts'],
    'first_flush' => ['tea_row', 'mkf_tea_vs_cup'],
    'mill_clock_regular' => ['craft_top', 'mkf_next_pot'],
    'rice_paper_labels' => ['recipe_item', 'mkf_never_cooked'],
    'the_best_view_in_the_hollow' => ['tea_journal', 'mkf_tea_ready_to_try'],
    'drinks_through_its_feet' => ['passport_region', 'mkf_region_page'],
    'guest_book_in_the_bark' => ['passport_stamp', 'mkf_first_stamp'],
];

// ---------------------------------------------------------------- the four small logs

function mkf_b_schema(string $ID, string $END): array
{
    return [
        "CREATE TABLE IF NOT EXISTS mark_road_log (
        user_id $ID NOT NULL,
        route_id $ID NOT NULL,
        day VARCHAR(10) NOT NULL,
        walks INT NOT NULL DEFAULT 1,
        PRIMARY KEY (user_id, route_id)
    )$END",
        "CREATE TABLE IF NOT EXISTS mark_stop_days (
        user_id $ID NOT NULL,
        location_id $ID NOT NULL,
        first_day VARCHAR(10) NULL,
        last_day VARCHAR(10) NOT NULL,
        PRIMARY KEY (user_id, location_id)
    )$END",
        "CREATE TABLE IF NOT EXISTS mark_heard (
        user_id $ID NOT NULL,
        pers VARCHAR(40) NOT NULL,
        line INT NOT NULL,
        PRIMARY KEY (user_id, pers, line)
    )$END",
        "CREATE TABLE IF NOT EXISTS mark_pest_log (
        tile_id $ID NOT NULL,
        plot_id $ID NOT NULL,
        day VARCHAR(10) NOT NULL,
        PRIMARY KEY (tile_id, day)
    )$END",
    ];
}

/** The four tables on an install that upgraded before they existed. Once per request, never inside a transaction (MySQL DDL ends one). */
function mkf_b_tables(): bool
{
    static $ok = null;
    if ($ok !== null) return $ok;
    try {
        q('SELECT 1 FROM mark_road_log LIMIT 1'); q('SELECT 1 FROM mark_stop_days LIMIT 1'); q('SELECT 1 FROM mark_heard LIMIT 1'); q('SELECT 1 FROM mark_pest_log LIMIT 1');
        return $ok = true;
    } catch (Throwable $e) { /* make them */ }
    $sqlite = db()->getAttribute(PDO::ATTR_DRIVER_NAME) === 'sqlite';
    foreach (mkf_b_schema($sqlite ? 'INTEGER' : 'INT UNSIGNED', $sqlite ? '' : ' ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci') as $sql) {
        try { db()->exec($sql); } catch (Throwable $e) { error_log('mkf_b_tables: ' . $e->getMessage()); return $ok = false; }
    }
    return $ok = true;
}

/** A walk ended at its far end (arrive()): remember the road and the game day. Not a turn-back. */
function mark_road_note(int $uid, int $routeId): void
{
    if (!mark_hooks_on() || $uid < 1 || $routeId < 1) return;
    try {
        if (!mkf_b_tables()) return;
        $day = gclock_my_date();
        $n = q('UPDATE mark_road_log SET day = ?, walks = walks + 1 WHERE user_id = ? AND route_id = ?', [$day, $uid, $routeId])->rowCount();
        if ($n < 1) {
            try { q('INSERT INTO mark_road_log (user_id, route_id, day, walks) VALUES (?, ?, ?, 1)', [$uid, $routeId, $day]); } catch (PDOException $e) { /* a second request got there first */ }
        }
        $c = &mkf_cache();
        unset($c['walked'][$uid]);
    } catch (Throwable $e) {
        error_log('mark_road_note: ' . $e->getMessage());
    }
}

/** A stop was stamped or visited again: the game day of the first and the last visit. New row on the first stamp; an old stamp gets a row with no first day. */
function mark_stop_day_note(int $uid, int $locId, bool $new): void
{
    if (!mark_hooks_on() || $uid < 1 || $locId < 1) return;
    try {
        if (!mkf_b_tables()) return;
        $day = gclock_my_date();
        $row = q_one('SELECT first_day, last_day FROM mark_stop_days WHERE user_id = ? AND location_id = ?', [$uid, $locId]);
        if (!$row) {
            try { q('INSERT INTO mark_stop_days (user_id, location_id, first_day, last_day) VALUES (?, ?, ?, ?)', [$uid, $locId, $new ? $day : null, $day]); } catch (PDOException $e) { /* raced */ }
        } elseif ((string)$row['last_day'] !== $day) {
            q('UPDATE mark_stop_days SET last_day = ? WHERE user_id = ? AND location_id = ?', [$day, $uid, $locId]);
        }
        $c = &mkf_cache();
        unset($c['stopdays'][$uid]);
    } catch (Throwable $e) {
        error_log('mark_stop_day_note: ' . $e->getMessage());
    }
}

/** Has this gnome heard this chat line (index) of this personality before? */
function mark_heard_has(int $uid, string $pers, int $idx): bool
{
    if (!mark_hooks_on() || $uid < 1) return false;
    try {
        return mkf_b_tables() && (bool)q_val('SELECT 1 FROM mark_heard WHERE user_id = ? AND pers = ? AND line = ?', [$uid, $pers, $idx]);
    } catch (Throwable $e) {
        return false;
    }
}

function mark_heard_note(int $uid, string $pers, int $idx): void
{
    if (!mark_hooks_on() || $uid < 1) return;
    try {
        if (!mkf_b_tables() || mark_heard_has($uid, $pers, $idx)) return;
        q('INSERT INTO mark_heard (user_id, pers, line) VALUES (?, ?, ?)', [$uid, substr($pers, 0, 40), $idx]);
    } catch (Throwable $e) {
        error_log('mark_heard_note: ' . $e->getMessage());
    }
}

/** A pest landed on a bed (garden_fx): remember the bed and the plot's game day. */
function mark_pest_note(int $tileId, int $plotId, string $day): void
{
    if (!mark_hooks_on() || $tileId < 1 || $day === '') return;
    try {
        if (!mkf_b_tables()) return;
        if (!q_val('SELECT 1 FROM mark_pest_log WHERE tile_id = ? AND day = ?', [$tileId, $day])) q('INSERT INTO mark_pest_log (tile_id, plot_id, day) VALUES (?, ?, ?)', [$tileId, $plotId, $day]);
    } catch (Throwable $e) {
        error_log('mark_pest_note: ' . $e->getMessage());
    }
}

// ---------------------------------------------------------------- shared helpers

/** A 'Y-m-d' as the game day the gnome reads: "Day N" with the game clock, else the date. */
function mkf_day_text(string $ymd): string
{
    $n = hollow_day_number($ymd);
    if (gclock_on()) return 'Day ' . gclock_day_no(['day' => max(0, $n - hollow_day_number(hollow_season_epoch()))]);
    return gmdate('j M', $n * 86400);
}

/** How many game days ago a 'Y-m-d' was (0 = today). */
function mkf_days_ago(string $ymd): int
{
    return max(0, hollow_day_number(gclock_my_date()) - hollow_day_number($ymd));
}

/** route id => the game day it was last walked to the end ('' = walked before the log began), from expeditions and mark_road_log. */
function mkf_walked_routes(int $uid): array
{
    $c = &mkf_cache();
    if (!isset($c['walked'][$uid])) {
        $c['walked'][$uid] = [];
        try {
            foreach (q("SELECT DISTINCT route_id FROM expeditions WHERE user_id = ? AND kind = 'walk' AND status = 'done' AND route_id > 0", [$uid])->fetchAll(PDO::FETCH_COLUMN) as $rid) $c['walked'][$uid][(int)$rid] = '';
            if (mkf_b_tables()) foreach (q('SELECT route_id, day FROM mark_road_log WHERE user_id = ?', [$uid])->fetchAll() as $r) $c['walked'][$uid][(int)$r['route_id']] = (string)$r['day'];
        } catch (Throwable $e) { /* no history */ }
    }
    return $c['walked'][$uid];
}

/** location id => ['first' => day|null, 'last' => day] from mark_stop_days. */
function mkf_stop_days(int $uid): array
{
    $c = &mkf_cache();
    if (!isset($c['stopdays'][$uid])) {
        $c['stopdays'][$uid] = [];
        try {
            if (mkf_b_tables()) foreach (q('SELECT location_id, first_day, last_day FROM mark_stop_days WHERE user_id = ?', [$uid])->fetchAll() as $r) $c['stopdays'][$uid][(int)$r['location_id']] = ['first' => $r['first_day'] !== null ? (string)$r['first_day'] : null, 'last' => (string)$r['last_day']];
        } catch (Throwable $e) { /* no history */ }
    }
    return $c['stopdays'][$uid];
}

// ---------------------------------------------------------------- route menu (slot route; ctx: u, r = a visible_routes row, from, surface, cost)

/** A locations row (cached): the far end of a route is r['to'], the near end is looked up. */
function mkf_loc(int $id): ?array
{
    $c = &mkf_cache();
    if (!array_key_exists($id, $c['loc'] ?? [])) $c['loc'][$id] = $id > 0 ? q_one('SELECT * FROM locations WHERE id = ?', [$id]) : null;
    return $c['loc'][$id];
}

function mkf_to(array $ctx): ?array
{
    $to = $ctx['r']['to'] ?? null;
    return is_array($to) && !empty($to['id']) ? $to : null;
}

function mkf_place_level(int $uid, array $p, array $ctx): array
{
    $to = mkf_to($ctx);
    if (!$to) return [];
    $min = location_min_level((int)$to['id']);
    $lvl = (int)($ctx['u']['level'] ?? 1);
    return ['tag' => '📍 Place Lv ' . $min . ($min <= $lvl ? '' : ($min <= $lvl + 4 ? ' · a bit high' : ' · too high'))];
}

/** The one land a walk uses (exp_scene): the far end's, else the near end's, else grassland. */
function mkf_walk_land(int $uid, array $p, array $ctx): array
{
    $to = mkf_to($ctx);
    if (!$to) return [];
    $from = mkf_loc((int)($ctx['from'] ?? 0));
    $land = (string)(($to['landscape'] ?? '') ?: (($from['landscape'] ?? '') ?: 'grassland'));
    $L = LANDSCAPES[$land] ?? null;
    return $L ? ['tag' => $L[0] . ' ' . e((string)$L[1])] : [];
}

function mkf_arrive_daypart(int $uid, array $p, array $ctx): array
{
    $r = $ctx['r'] ?? null;
    if (!$r) return [];
    $travel = gclock_on() ? gclock_time_cost('travel') * max(1, function_exists('trail_sections') ? trail_sections($r) : (int)($r['steps'] ?? 1)) : (int)($r['walk_min'] ?? 0);
    $start = gclock_me()['minute'] ?? (hollow_hour() * 60 + (int)hollow_date('i'));
    $dp = hollow_daypart(intdiv((int)$start + $travel, 60) % 24);
    $words = ['dawn' => 'at dawn', 'day' => 'by day', 'dusk' => 'at dusk', 'night' => 'at night'];
    return ['tag' => HOLLOW_DAYPARTS[$dp][0] . ' arrive ' . ($words[$dp] ?? strtolower(HOLLOW_DAYPARTS[$dp][1]))];
}

function mkf_gossip_weather(int $uid, array $p, array $ctx): array
{
    $to = mkf_to($ctx);
    if (!$to || (int)$p['loc_id'] < 1 || (int)($ctx['from'] ?? 0) !== (int)$p['loc_id']) return [];
    $code = mark_region_code((int)($to['region_id'] ?? 0));
    if ($code === '') return [];
    $wi = hollow_weather_info(gclock_my_weather($code), hollow_daypart());
    return ['tag' => $wi['emoji'] . ' ' . e((string)$wi['label']) . ' there'];
}

function mkf_last_walked(int $uid, array $p, array $ctx): array
{
    $day = mkf_walked_routes($uid)[(int)($ctx['r']['id'] ?? 0)] ?? '';
    return $day === '' ? [] : ['tag' => '⚓ last walked ' . e(mkf_day_text($day))];
}

function mkf_never_walked(int $uid, array $p, array $ctx): array
{
    $rid = (int)($ctx['r']['id'] ?? 0);
    if ($rid < 1 || array_key_exists($rid, mkf_walked_routes($uid))) return [];
    return ['tag' => '🌾 never walked'];   // ART BACKLOG A1: a small reed sprig
}

function mkf_back_cost(int $uid, array $p, array $ctx): array
{
    $to = mkf_to($ctx);
    $r = $ctx['r'] ?? null;
    if (!$to || !$r) return [];
    require_once __DIR__ . '/closed_roads.php';
    $shut = road_closed($ctx['u'], $r, (int)$to['id']);
    if ($shut) return ['tag' => '↩️ back: Closed (' . e((string)$shut['short']) . ')'];
    return ['tag' => '↩️ back ⚡' . (int)($ctx['cost'] ?? 0)];
}

function mkf_lair_boss(int $uid, array $p, array $ctx): array
{
    $to = mkf_to($ctx);
    if (!$to || ($to['kind'] ?? '') !== 'lair' || !($lm = landmark_at((int)$to['id'])) || !($b = lair_boss($lm))) return [];
    $name = place_known($uid, $to) ? e((string)($b['name'] ?? 'boss')) : 'a boss';
    return ['tag' => '🐉 ' . $name . ' Lv ' . (int)$b['level']];
}

function mkf_wonder_new_today(int $uid, array $p, array $ctx): array
{
    $to = mkf_to($ctx);
    if (!$to || ($to['kind'] ?? '') !== 'wonder' || mark_region_code((int)($to['region_id'] ?? 0)) !== 'CB' || !($lm = landmark_at((int)$to['id']))) return [];
    if (landmark_in_ruins($lm, $uid) || landmark_done_today($uid, (int)$lm['id'], 'wonder')) return [];
    return ['tag' => '✨ new today'];
}

function mkf_happening_there(int $uid, array $p, array $ctx): array
{
    $to = mkf_to($ctx);
    if (!$to || !stop_is_place($to)) return [];
    $hp = stop_now($to)['hp'] ?? '';
    $h = $hp !== '' ? (stop_happenings()[$hp] ?? null) : null;
    return $h ? ['tag' => e($h['icon'] . ' ' . $h['name']) . ' on today'] : [];
}

/** World page, a fast-travel row with its Travel button (ctx: u, rid). */
function mkf_energy_left(int $uid, array $p, array $ctx): array
{
    $u = $ctx['u'] ?? null;
    if (!$u || (int)($ctx['rid'] ?? 0) < 1) return [];
    $q = travel_quote($u, (int)$ctx['rid']);
    [$en] = current_energy($u);
    return ['tag' => '🦎 ⚡ left ' . max(0, (int)$en - (int)$q['energy'])];
}

// ---------------------------------------------------------------- satchel (slots satchel_item, satchel_top; ctx: u, item, IL, node, wear)

function mkf_gather_lands(int $uid, array $p, array $ctx): array
{
    $g = ($ctx['IL']['gather'] ?? [])[(int)($ctx['item']['id'] ?? 0)] ?? null;
    if (!$g) return [];
    $lands = array_values(array_filter(array_map('trim', explode(',', (string)$g['landscapes']))));
    if (!$lands) return [];
    $any = in_array('any', $lands, true);
    $text = $any ? '🌍 any land' : implode('', array_map(fn($k) => (LANDSCAPES[$k][0] ?? '') , $lands));
    $here = (string)($ctx['node']['landscape'] ?? '');
    return ['text' => $text, 'line' => $any || ($here !== '' && in_array($here, $lands, true)) ? '🧺 Found here, where you stand.' : ''];
}

function mkf_seed_got(int $uid, array $p, array $ctx): array
{
    $i = $ctx['item'] ?? [];
    $got = (string)($i['got_at'] ?? '');
    if (($i['category'] ?? '') !== 'seed' || $got === '' || ts($got) < 1) return [];
    return ['text' => 'got ' . nice_time(max(0, time() - ts($got))) . ' ago'];
}

function mkf_crop_origin(int $uid, array $p, array $ctx): array
{
    $i = $ctx['item'] ?? [];
    $IL = $ctx['IL'] ?? [];
    if (!in_array($i['category'] ?? '', ['seed', 'produce', 'flower'], true)) return [];
    $plant = $IL['seed'][(int)$i['id']] ?? $IL['produce'][(int)$i['id']] ?? null;
    $tiers = $plant ? ($IL['regtier'][(int)$plant['id']] ?? []) : [];
    $all = [];
    $first = '';
    foreach (['staple', 'uncommon', 'treasure', 'flower'] as $tier) {
        foreach (array_map('strval', $tiers[$tier] ?? []) as $nm) { $all[$nm] = true; if ($first === '') $first = $nm; }
    }
    return $first === '' ? [] : ['text' => '🌍 ' . $first . (count($all) > 1 ? ' +' . (count($all) - 1) : '')];
}

function mkf_shop_sells(int $uid, array $p, array $ctx): array
{
    $node = $ctx['node'] ?? null;
    $i = $ctx['item'] ?? [];
    if (!$node || !in_array((string)($node['kind'] ?? ''), ['market', 'hub'], true) || !in_array((string)($i['category'] ?? ''), ['produce', 'flower', 'food', 'part', 'forage', 'arrangement', 'packet'], true)) return [];
    $c = &mkf_cache();
    $nid = (int)$node['id'];
    $c['nodeshop'][$nid] ??= (int)q_val('SELECT id FROM shops WHERE location_id = ? ORDER BY id LIMIT 1', [$nid]);
    if ($c['nodeshop'][$nid] < 1) return [];
    return ['text' => 'sells ' . money_txt(sell_quote_each($ctx['u'], $i, $c['nodeshop'][$nid]))];
}

/** @return array<string,int> ingredient key (item slug or any-/rare- key) => how many known recipes use it */
function mkf_recipe_uses(int $uid): array
{
    $c = &mkf_cache();
    if (!isset($c['uses'][$uid])) {
        $c['uses'][$uid] = [];
        foreach (q('SELECT r.ingredients FROM recipes r JOIN user_recipes ur ON ur.recipe_id = r.id WHERE ur.user_id = ?', [$uid])->fetchAll(PDO::FETCH_COLUMN) as $json) {
            foreach (array_keys(json_decode((string)$json, true) ?: []) as $k) $c['uses'][$uid][(string)$k] = ($c['uses'][$uid][(string)$k] ?? 0) + 1;
        }
    }
    return $c['uses'][$uid];
}

function mkf_recipe_count(int $uid, array $p, array $ctx): array
{
    $i = $ctx['item'] ?? [];
    $uses = mkf_recipe_uses($uid);
    $n = (int)($uses[(string)($i['slug'] ?? '')] ?? 0);
    if (($fam = part_family((string)($i['slug'] ?? ''), (string)($i['category'] ?? ''))) !== null) $n += (int)($uses['any-' . $fam] ?? 0) + (part_is_rare($i) ? (int)($uses['rare-' . $fam] ?? 0) : 0);
    return $n > 0 ? ['text' => 'in ' . $n . ' recipe' . ($n === 1 ? '' : 's')] : [];
}

function mkf_tool_worn(int $uid, array $p, array $ctx): array
{
    $i = $ctx['item'] ?? [];
    $info = tool_wear_info($i, (int)($ctx['wear'] ?? 0), $uid);
    if (!$info || $info['limit'] < 1 || $info['left'] * 100 / $info['limit'] >= 25) return [];
    return ['text' => '🔧 worn'];   // ART BACKLOG A2: a small spanner badge
}

/** How much faster (+) or slower a seed of this plant grows in a garden of the region the gnome stands in, as a speed factor. Null with no region. */
function mkf_seed_speed(int $uid, array $plant, int $regionId, int $seedItemId): float
{
    $f = 1.0;
    if (!empty(mkf_native_items($regionId)[$seedItemId])) {
        require_once __DIR__ . '/journey.php';
        $f *= 1 + ((int)setting('native_bonus_percent') + (int)(journey_benefit($uid, 'native_plus', $regionId) ?? 0)) / 100;
    }
    if (setting('climate_on') === '1') {
        require_once __DIR__ . '/climate.php';
        $f *= max(0.1, 1 + (int)(climate_tile($regionId, $plant)['grow'] ?? 0) / 100);
    }
    return $f;
}

function mkf_seed_here(int $uid, array $p, array $ctx): array
{
    $i = $ctx['item'] ?? [];
    $plant = ($ctx['IL']['seed'] ?? [])[(int)($i['id'] ?? 0)] ?? null;
    $rid = (int)($ctx['node']['region_id'] ?? 0);
    if (($i['category'] ?? '') !== 'seed' || !$plant || $rid < 1) return [];
    $reg = null;
    foreach (mkf_regions() as [$id, $name]) if ($id === $rid) $reg = $name;
    if ($reg === null) return [];
    $f = mkf_seed_speed($uid, $plant, $rid, (int)$i['id']);
    $pct = (int)round((1 / $f - 1) * 100);
    if ($pct === 0) return ['line' => '🌿 Planted in ' . e($reg) . ': no change here.'];
    return ['line' => '🌿 Planted in ' . e($reg) . ': grows in ' . e(nice_minutes((int)round((int)$plant['grow_minutes'] / $f))) . ' (' . abs($pct) . '% ' . ($pct < 0 ? 'less' : 'more') . ' time).'];
}

/** The known cooking recipes this gnome holds every ingredient for, read only (craft_recipes' have/can logic without saving anything). */
function mkf_cookable(int $uid): array
{
    $c = &mkf_cache();
    if (isset($c['cookable'][$uid])) return $c['cookable'][$uid];
    $c['cookable'][$uid] = [];
    require_once __DIR__ . '/crafting.php';
    require_once __DIR__ . '/craft_mastery.php';
    $have = []; $fam = [];
    foreach (q('SELECT i.slug, i.category, i.rarity, ui.qty FROM user_items ui JOIN items i ON i.id = ui.item_id WHERE ui.user_id = ? AND ui.qty > 0', [$uid])->fetchAll() as $r) {
        $have[(string)$r['slug']] = (int)$r['qty'];
        if (($f = part_family((string)$r['slug'], (string)$r['category'])) !== null) {
            $fam[$f]['any'] = ($fam[$f]['any'] ?? 0) + (int)$r['qty'];
            if (part_is_rare($r)) $fam[$f]['rare'] = ($fam[$f]['rare'] ?? 0) + (int)$r['qty'];
        }
    }
    $made = [];
    foreach (q('SELECT recipe_id, made FROM user_recipes WHERE user_id = ?', [$uid])->fetchAll() as $mr) $made[(int)$mr['recipe_id']] = (int)$mr['made'];
    if (!$made) return $c['cookable'][$uid];
    $marks = craft_mastery_list('mastery_tiers', [10, 50, 200]);
    foreach (q("SELECT r.id, r.ingredients, i.name AS out_name FROM recipes r JOIN items i ON i.id = r.output_item_id WHERE r.category = 'cooking' ORDER BY i.name")->fetchAll() as $r) {
        if (!isset($made[(int)$r['id']])) continue;
        $tier = craft_mastery_tier_of($made[(int)$r['id']], $marks);
        $ings = json_decode((string)$r['ingredients'], true) ?: [];
        if (!$ings) continue;
        $can = true;
        foreach ($ings as $slug => $qty) {
            $need = craft_mastery_qty((int)$qty, $tier);
            $pk = part_key((string)$slug);
            $h = $pk ? ($fam[$pk[1]][$pk[0]] ?? 0) : ($have[(string)$slug] ?? 0);
            if ($h < $need) { $can = false; break; }
        }
        if ($can) $c['cookable'][$uid][] = ['name' => (string)$r['out_name'], 'ings' => array_map('strval', array_keys($ings))];
    }
    return $c['cookable'][$uid];
}

function mkf_masala(int $uid, array $p, array $ctx): array
{
    $dishes = mkf_cookable($uid);
    if (!$dishes) return [];
    if (!empty($ctx['top'])) {
        $names = array_map(fn($d) => e($d['name']), $dishes);
        $shown = array_slice($names, 0, 4);
        return ['line' => '🥄 You have everything for: ' . implode(', ', $shown) . (count($names) > 4 ? ' (+' . (count($names) - 4) . ')' : '') . '. <a href="' . e(url('inventory.php?tab=craft&c=cooking')) . '">Cook in Crafting</a>'];
    }
    $i = $ctx['item'] ?? [];
    $slug = (string)($i['slug'] ?? '');
    $fam = part_family($slug, (string)($i['category'] ?? ''));
    foreach ($dishes as $d) {
        if (in_array($slug, $d['ings'], true) || ($fam !== null && (in_array('any-' . $fam, $d['ings'], true) || in_array('rare-' . $fam, $d['ings'], true)))) return ['text' => '🥄'];   // ART BACKLOG A3: a small ladle badge
    }
    return [];
}
