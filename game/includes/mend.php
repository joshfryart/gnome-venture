<?php
declare(strict_types=1);

/*
 * Mend a place: Clear, Build, Stock, Bring them home; the Great Repair and its lamp.
 *
 * One record = named keys; a list of rows = plain rows in the order given:
 *   needs   [[slug, qty, have, where], ...]       slug is an item, or one of built, fine, rare, meal (mend_need_name() says it in words)
 *   unlocks [[kind, ref, line], ...]              kind: crop, shop, road, travel, piece, pal, folk, recipe, bed, page, perk, power, way
 *
 * Nothing is stored twice; every older reader sees the same thing:
 *   Clear   stop_prog job:stage 1 or more (the Repairs bar reads 34, so the picture shows scaffolds)
 *   Build   the Repairs bar is latched (stop_marks)        Stock   Larder latched        Bring home   Cheer latched
 *   Great   landmark_repairs (stage, prog = blocks worked); the jar = stop_prog mend:jar at the place; the lamp = landmark_rebuilds
 *   kinds   stop_prog mend:kind:clear and mend:kind:home (won or lost), mend:try (a fight or puzzle under way), mend:letter:<n> at place 0
 *   blocks  stop_prog mend:blocks at place 0, data day = the game day they count for
 *   beats   stop_prog rb:<25|50|75|100> on the region's town (area_rebuild.php)
 *
 * After a step is stored, rw_hook('mend_step', $unlocks, $uid, $loc, $key) runs, once for each key: clear, build, stock, home; then mended (all steps of the
 * place are done), beat:25 ... beat:100; for a Great Repair stage:1 ... stage:4 and lamp. $loc is the row of the place that was mended.
 * Other hooks: mend_opens([lines], $uid, $loc, $key) = the "this will open" list; mend_script(true, $uid, $loc) = a scripted Bring home may finish now
 * (answer a line of text to say what is still to be done first).
 */

const MEND_KEYS = ['clear', 'build', 'stock', 'home'];
const MEND_BAR = ['build' => 'repairs', 'stock' => 'larder', 'home' => 'cheer'];
const MEND_MINUTES = 120;              // game minutes of a work block
const MEND_MISS = [1, 1, 2, 2, 3];     // more energy when the check goes wrong, by region
const MEND_BEATS = [25, 50, 75, 100];
const MEND_GREAT_AT = 70;              // Mended % that starts the Great Repair
const MEND_SEARCH = [1, 30];           // energy, game minutes of looking for the thing somebody misses
/** Build needs of the first two villages (needs, Petals); the rest follow the region. */
const MEND_BUILD_FIXED = ['v-na-1-1' => [[], 0], 'v-na-1-2' => [[['birch-log', 3]], 80]];
/** A Stock when data/stock_needs.txt has no good row for it. */
const MEND_STOCK_PLAIN = ['NA' => [['radish', 4]], 'NWE' => [['leek', 6]], 'CA' => [['corn', 6]], 'CB' => [['taro', 8]], 'SA' => [['quinoa', 8]]];
const MEND_WAYS_PLAIN = [['grit', 'Put your back into it'], ['sense', 'Look before you lift'], ['charm', 'Ask around for a hand']];
/** How a village is cleared, and the regions' own rules (mend_twist): how the energy of a step changes on a wet day, what a Clear washes up. */
const MEND_CLEAR_KINDS = [2 => 'calm', 4 => 'barrel', 5 => 'calm'];   // by the village's place in its region; the others are a plain check
const MEND_WET = ['rain', 'storm', 'fog'];
const MEND_TWISTS = [
    'NWE' => ['wet' => ['build' => 1, 'clear' => -1], 'line' => 'Wet days: a roof takes 1 more energy, and rubble slides away for 1 less.'],
    'CA' => ['barter' => true, 'line' => 'Barter: any crop of the same family will do for the shelves.'],
    'CB' => ['salvage' => 2, 'line' => 'Salvage: the tide leaves 2 of the materials you need under the rubble.'],
    'SA' => ['pairs' => true, 'line' => 'Rope pairs: mend one village, and its partner pays half the Petals to build.'],
];
const MEND_WON = 1; const MEND_LOST = 2;   // stop_prog mend:kind:<clear|home>: the fight or puzzle of a step is won, or lost and the plain way is offered
const MEND_SERVICE_LINE = ['shelf' => 'a seed shelf here', 'mill' => 'the mill', 'inn' => 'the inn, with its hearth', 'workshop' => 'the workshop', 'road' => 'a safer road', 'tailor' => 'the tailor'];

/** Is mending the way places are repaired? */
function mend_on(): bool
{
    return rw_on() && setting('mend_on') === '1';
}

/** The files the engine works with. */
function mend_load(): void
{
    foreach (['stops', 'stop_jobs', 'stop_folk', 'friends', 'gnome', 'repair_needs', 'rebuild', 'rewards', 'health', 'garden_logic', 'trade', 'levels', 'crops5', 'area_rebuild', 'town_states', 'stop_art'] as $f) require_once __DIR__ . '/' . $f . '.php';
}

// ======================= Places =======================

/** A row of locations => ['code', 'kind' => village|haven|great, 'steps' => 4|2|4, 'order' => 1..6 (0 for a haven or Great Repair)], or null for a place that is not mended. */
function mend_place(array $loc): ?array
{
    $slug = (string)($loc['slug'] ?? ''); $name = (string)($loc['name'] ?? '');
    foreach (R5_MEND as $code => [$villages, $haven]) {
        $i = array_search($slug, $villages, true);
        if ($i !== false) return ['code' => $code, 'kind' => 'village', 'steps' => 4, 'order' => $i + 1];
        if ($name === $haven) return ['code' => $code, 'kind' => 'haven', 'steps' => 2, 'order' => 0];
        if ($name === R5_GREAT[$code]) return ['code' => $code, 'kind' => 'great', 'steps' => 4, 'order' => 0];
    }
    return null;
}

/** mend_place() of a village or haven while mending is on, else null: what the older files ask. */
function mend_stop(array $loc): ?array
{
    $p = mend_on() ? mend_place($loc) : null;
    return $p && $p['kind'] !== 'great' ? $p : null;
}

/** A village of the five regions that has no steps of its own: its picture follows the region. Its region code, or ''. */
function mend_hamlet(array $loc): string
{
    if (!mend_on() || ($loc['kind'] ?? '') !== 'village' || mend_place($loc)) return '';
    return mend_code((int)($loc['region_id'] ?? 0));
}

/** The code of one of the five regions by id, '' for any other. */
function mend_code(int $regionId): string
{
    static $c = null;
    $c ??= q("SELECT id, code FROM regions WHERE code IN ('" . implode("','", R5) . "')")->fetchAll(PDO::FETCH_KEY_PAIR);
    return (string)($c[$regionId] ?? '');
}

/** @return array<int,array> the seven mend places of a region, villages in order, then the haven: id => locations row. */
function mend_places_of(string $code): array
{
    static $c = [];
    if (isset($c[$code])) return $c[$code];
    if (!isset(R5_MEND[$code])) return [];
    [$villages, $haven] = R5_MEND[$code];
    $out = [];
    foreach ($villages as $s) if ($l = q_one('SELECT * FROM locations WHERE slug = ?', [$s])) $out[(int)$l['id']] = $l;
    if ($l = q_one("SELECT * FROM locations WHERE name = ? AND kind = 'haven'", [$haven])) $out[(int)$l['id']] = $l;
    return $c[$code] = $out;
}

/** The Great Repair's landmark of a region (with the slug of its location as loc_slug), or null. */
function mend_great_lm(string $code): ?array
{
    return isset(R5_GREAT[$code]) ? (q_one('SELECT m.*, l.slug AS loc_slug FROM landmarks m JOIN locations l ON l.id = m.location_id WHERE m.name = ?', [R5_GREAT[$code]]) ?: null) : null;
}

/** The region's name inside a sentence: "the Maplewold". */
function mend_region_name(string $code): string
{
    return (string)preg_replace('/^The /', 'the ', (string)q_val('SELECT gnomish_name FROM regions WHERE code = ?', [$code]));
}

// ======================= What is done =======================

/** @return array<int,string[]> the finished steps of places: id => [key, ...] (a place with none has no row). */
function mend_done_map(int $uid, array $ids): array
{
    if (!$ids || $uid < 1) return [];
    $in = implode(',', array_map('intval', $ids));
    $out = [];
    foreach (q("SELECT location_id FROM stop_prog WHERE user_id = ? AND k = 'job:stage' AND n > 0 AND location_id IN ($in)", [$uid])->fetchAll(PDO::FETCH_COLUMN) as $id) $out[(int)$id]['clear'] = true;
    foreach (q("SELECT location_id, bar FROM stop_marks WHERE user_id = ? AND location_id IN ($in)", [$uid])->fetchAll() as $r) {
        $key = array_search((string)$r['bar'], MEND_BAR, true);
        if ($key === 'build') $out[(int)$r['location_id']]['clear'] = true;
        if ($key !== false) $out[(int)$r['location_id']][$key] = true;
    }
    return array_map(fn(array $d): array => array_values(array_filter(MEND_KEYS, fn(string $k): bool => isset($d[$k]))), $out);
}

/** The finished steps of one village or haven, never more than it has. */
function mend_done(int $uid, array $loc, array $p): array
{
    return array_slice(mend_done_map($uid, [(int)$loc['id']])[(int)$loc['id']] ?? [], 0, $p['steps']);
}

/** Steps done in a region, 0-26. */
function mend_region_steps(int $uid, string $code): int
{
    $places = mend_places_of($code);
    $n = 0;
    foreach (mend_done_map($uid, array_keys($places)) as $id => $keys) $n += min(count($keys), mend_place($places[$id])['steps']);
    return $n;
}

/** Mended % of a region, 0-100: the one number shown everywhere. */
function mend_region_pct(int $uid, string $code): int
{
    return (int)round(100 * mend_region_steps($uid, $code) / 26);
}

/** ruin, work or fixed: how the town and the hamlets of a region look. */
function mend_region_look(int $uid, string $code): string
{
    $pct = mend_region_pct($uid, $code);
    return $pct < 25 ? 'ruin' : ($pct < 75 ? 'work' : 'fixed');
}

/** May the Great Repair of the region start (70%)? */
function mend_great_open(int $uid, string $code): bool
{
    return mend_region_pct($uid, $code) >= MEND_GREAT_AT;
}

/** Start the Great Repair, or give the one that is open: a landmark_repairs row, [] when it may not start (or is done). */
function mend_great_start(array $u, string $code): array
{
    $uid = (int)($u['id'] ?? 0);
    if (!mend_on() || $uid < 1 || !($lm = mend_great_lm($code)) || mend_lamp_lit($uid, $code)) return [];
    $row = fn(): array => q_one('SELECT * FROM landmark_repairs WHERE user_id = ? AND landmark_id = ? AND done_at IS NULL AND dropped_at IS NULL', [$uid, (int)$lm['id']]) ?: [];
    if (($r = $row()) || !mend_great_open($uid, $code)) return $r;
    mend_load();
    repair_start($u, (int)$lm['id']);
    return $row();
}

/** Is the region's lamp lit? */
function mend_lamp_lit(int $uid, string $code): bool
{
    return $uid > 0 && isset(R5_GREAT[$code])
        && (bool)q_val('SELECT 1 FROM landmark_rebuilds b JOIN landmarks m ON m.id = b.landmark_id WHERE b.user_id = ? AND m.name = ? LIMIT 1', [$uid, R5_GREAT[$code]]);
}

/** May the gnome go to the region? The first always, the next when the lamp before it is lit. */
function mend_region_open(int $uid, string $code): bool
{
    $i = array_search($code, R5, true);
    if ($i === false) return false;
    return $i === 0 || mend_lamp_lit($uid, R5[$i - 1]);
}

/** The town of a region. */
function mend_town(string $code): ?array
{
    return q_one("SELECT l.* FROM locations l JOIN regions r ON r.id = l.region_id WHERE r.code = ? AND l.kind = 'market' ORDER BY l.id LIMIT 1", [$code]) ?: null;
}

/** The region whose road is open and where the gnome has never been, or ''. */
function mend_new_region(int $uid): string
{
    foreach (R5 as $code) if (mend_region_open($uid, $code) && !q_val('SELECT 1 FROM region_visits v JOIN regions r ON r.id = v.region_id WHERE v.user_id = ? AND r.code = ?', [$uid, $code])) return $code;
    return '';
}

/** Work blocks left this game day. */
function mend_blocks_left(int $uid): int
{
    require_once __DIR__ . '/stops.php';
    [$n, $d] = stop_prog_get($uid, 0, 'mend:blocks');
    $today = (int)q_val('SELECT game_day FROM users WHERE id = ?', [$uid]);
    return max(0, (int)setting('mend_blocks_day') - ((int)($d['day'] ?? 0) === $today ? $n : 0));
}

/** What mending does differently in this region, with 'line' for the sheet; [] = plain rules. */
function mend_twist(string $code): array
{
    return MEND_TWISTS[$code] ?? [];
}

/** Energy of a work block. $key = clear, build, or '' for a Great Repair (no weather in it). */
function mend_energy(string $code, string $key = ''): int
{
    $by = mend_twist($code)['wet'][$key] ?? 0;
    return max(1, (int)rw_by_region('mend_energy', $code) + ($by && in_array(gclock_my_weather($code), MEND_WET, true) ? $by : 0));
}

/** The other village of a rope pair (1 and 2, 3 and 4, 5 and 6), null where there are none. */
function mend_pair(array $p): ?array
{
    if (empty(mend_twist($p['code'])['pairs']) || $p['order'] < 1) return null;
    return array_values(mend_places_of($p['code']))[($p['order'] - 1) ^ 1] ?? null;
}

/** Is the other village of the rope pair mended? */
function mend_pair_done(int $uid, array $p): bool
{
    $l = mend_pair($p);
    return $l && count(mend_done($uid, $l, mend_place($l))) >= 4;
}

/** What the region's rule does to this step right now, as short lines. */
function mend_notes(int $uid, array $p, string $key): array
{
    $t = mend_twist($p['code']); $out = [];
    if (isset($t['wet'][$key]) && in_array($w = gclock_my_weather($p['code']), MEND_WET, true)) $out[] = ($w === 'fog' ? 'Fog' : 'Rain') . ' today: ' . abs($t['wet'][$key]) . ($t['wet'][$key] > 0 ? ' more' : ' less') . ' energy.';
    if ($key === 'stock' && !empty($t['barter'])) $out[] = $t['line'];
    if ($key === 'clear' && !empty($t['salvage'])) $out[] = $t['line'];
    if ($key === 'build' && ($pair = mend_pair($p))) $out[] = mend_pair_done($uid, $p) ? $pair['name'] . ' is mended and the ropes are up, so this costs half the Petals.' : 'Mend ' . $pair['name'] . ' first and this costs half the Petals.';
    return $out;
}

// ======================= What a step asks =======================

/** Petals of a Build at a place of level $L. */
function mend_cost(int $L): int
{
    return (int)round((int)round((50 + 10 * $L + $L * $L / 2) / 10) * 10 * (int)setting('mend_cost_mul') / 100);
}

/** Petals the jar of a Great Repair stage holds when it is full. */
function mend_jar_price(string $code): int
{
    return mend_cost((R5_FLOOR[$code] ?? 1) + 15);
}

/** Petals in the jar now. */
function mend_jar(int $uid, int $locId): int
{
    return stop_prog_get($uid, $locId, 'mend:jar')[0];
}

/** "slug:qty, slug:qty" => [[slug, qty], ...] of the items that exist. */
function mend_items(string $s): array
{
    $out = [];
    foreach (explode(',', $s) as $part) {
        [$slug, $n] = array_pad(array_map('trim', explode(':', $part, 2)), 2, '1');
        if ($slug !== '' && item_id_by_slug($slug)) $out[] = [$slug, max(1, (int)$n)];
    }
    return $out;
}

/** Rows of a data file by their first field(s): "a|b|c" with $keys 2 => ['a|b' => [a, b, c]]. A missing file has none. */
function mend_rows(string $file, int $keys = 1): array
{
    static $c = [];
    if (isset($c[$file])) return $c[$file];
    $c[$file] = [];
    require_once __DIR__ . '/folk_names.php';
    foreach (folk_new_lines(@file(__DIR__ . '/data/' . $file, FILE_IGNORE_NEW_LINES) ?: []) as $l) {
        if (trim($l) === '' || $l[0] === '#') continue;
        $f = array_map('trim', explode('|', $l));
        $c[$file][implode('|', array_slice($f, 0, $keys))] = $f;
    }
    return $c[$file];
}

/** [[token or slug, qty], ...] and Petals of a Build. */
function mend_build_needs(int $uid, array $loc, array $p): array
{
    [$needs, $petals] = MEND_BUILD_FIXED[(string)$loc['slug']] ?? [null, 0];
    if ($needs !== null) return [$needs, (int)round($petals * (int)setting('mend_cost_mul') / 100)];
    $d = repair_needs_data();
    return [$d['R'][$p['code']][100] ?? $d['T'][rw_tier($p['code'])][100] ?? [], (int)(mend_cost(rw_place_level((int)$loc['id'])) / (mend_pair_done($uid, $p) ? 2 : 1))];
}

/** What a Stock asks: the row for "this is the n-th Stock of the region", so any order of villages works. */
function mend_stock_needs(int $uid, array $loc, array $p): array
{
    if ((string)$loc['slug'] === R5_MEND['NA'][0][0]) return MEND_STOCK_PLAIN['NA'];   // the first 30 minutes are written round these four radishes
    $n = 1 + (int)count(array_filter(mend_done_map($uid, array_keys(mend_places_of($p['code']))), fn(array $k): bool => in_array('stock', $k, true)));
    $row = mend_rows('stock_needs.txt', 2)[$p['code'] . '|' . min(6, $n)] ?? null;
    return mend_items((string)($row[2] ?? '')) ?: MEND_STOCK_PLAIN[$p['code']];
}

/**
 * Who a village waits for (data/mend_home.txt, else the Cheer job's text): ['kind', 'find' => [[slug, qty], ...], 'to' => the locations row where they are
 * (null = here), 'name', 'art' => folk portrait, 'who', 'where', 'door' => first words, 'before', 'after' => the mender's line].
 */
function mend_home(array $loc): array
{
    static $c = [];
    $slug = (string)$loc['slug'];
    if (isset($c[$slug])) return $c[$slug];
    mend_load();
    $def = stop_job2_def($loc, 'cheer');
    $folk = stop_job2_folk($loc, $def);
    $r = array_pad(mend_rows('mend_home.txt')[$slug] ?? [], 10, '');
    $row = $r[0] !== '';
    [$find, $to] = array_pad(array_map('trim', explode('>', $r[2], 2)), 2, '');
    $kind = $row && $r[1] !== '' ? $r[1] : 'search';
    if ($slug === R5_MEND['NA'][0][0]) [$find, $to, $kind] = ['scripted', '', 'scripted'];
    $items = $find === 'scripted' || $kind === 'walk' ? [] : ($row && $find !== '=' ? mend_items($find) : ($def['stages'][0]['items'] ?? []));
    $target = $row || $find === 'scripted' ? $to : (string)($def['stages'][2]['target'] ?? '');
    $there = $target === '' || $target === $slug ? null : (q_one('SELECT * FROM locations WHERE slug = ?', [$target]) ?: null);
    if ($there && (int)$there['region_id'] !== (int)$loc['region_id']) $there = null;   // never behind a dark lamp
    return $c[$slug] = ['kind' => $find === 'scripted' ? 'scripted' : $kind, 'find' => $items, 'to' => $there, 'name' => $r[3] !== '' ? $r[3] : (string)($folk['name'] ?? 'A neighbour'), 'art' => $r[4],
        'who' => $r[5], 'where' => $r[6], 'door' => trim($r[7], '"“” ') !== '' ? $r[7] : stop_say((string)$def['done'], $loc, $folk), 'before' => $r[8], 'after' => $r[9]];
}

/** Things a begun place of this region still lacks: item slug => the place's name. */
function mend_wanted(int $uid, string $code): array
{
    if (!in_array($code, R5, true) || !mend_region_open($uid, $code)) return [];
    mend_load();
    $out = [];
    foreach (mend_places_of($code) as $loc) {
        $p = mend_place($loc); $open = mend_open_keys(mend_done($uid, $loc, $p), $p);
        $needs = [];
        if (in_array('build', $open, true) && !stop_job_raw($uid, (int)$loc['id'])['brought']) $needs = mend_build_needs($uid, $loc, $p)[0];
        if (in_array('stock', $open, true)) $needs = mend_stock_needs($uid, $loc, $p);
        foreach ($needs ? mend_pick($uid, $needs, $code)['rows'] : [] as [$slug, $n, $have]) if ($have < $n) $out[$slug] ??= (string)$loc['name'];
    }
    require_once __DIR__ . '/mend_view.php';
    if (mend_great_open($uid, $code) && !mend_lamp_lit($uid, $code) && ($l = q_one('SELECT * FROM locations WHERE slug = ?', [mend_great_lm($code)['loc_slug'] ?? ''])))
        foreach (mend_view_state($uid, $l, mend_place($l))['next']['needs'] ?? [] as [$slug, $n, $have]) if ($have < $n) $out[$slug] ??= mend_the((string)$l['name']);
    foreach ($out as $slug => $for) foreach (mend_way_to($uid, (string)$slug)['lack'] ?? [] as $in) $out[$in] ??= $for;   // a thing that is made: what it is made of
    return $out;
}

/**
 * The nearest walk that finds a thing of these lands: [location id, name] of where it leads, or null. A trail has the land of the place it leads to
 * (exp_scene() in includes/adventure.php), a town that of the place it starts from. Closed roads do not count.
 */
function mend_trail_to(int $uid, array $lands): ?array
{
    static $c = [];
    $key = implode(',', $lands);
    if (array_key_exists($key, $c)) return $c[$key];
    require_once __DIR__ . '/destination.php';
    $u = q_one('SELECT * FROM users WHERE id = ?', [$uid]);
    $place = fn(int $id): array => q_one('SELECT id, name, landscape, region_id FROM locations WHERE id = ?', [$id]) ?: ['id' => $id, 'name' => '', 'landscape' => '', 'region_id' => 0];
    $from = $place((int)$u['location_id']); $seen = [(int)$from['id'] => 1]; $queue = [$from];
    while ($at = array_shift($queue)) {
        foreach (dest_edges($uid, (int)$at['id']) as $to => $route) {
            if (isset($seen[$to]) || road_closed($u, $route, (int)$at['id'])) continue;
            $l = $place((int)$to);
            if ((int)$l['region_id'] !== (int)$from['region_id']) continue;
            $seen[$to] = 1;
            if ($lands === ['any'] || in_array((string)($l['landscape'] ?: $at['landscape']), $lands, true)) return $c[$key] = [(int)$to, (string)$l['name']];
            $queue[] = $l;
        }
    }
    return $c[$key] = null;
}

/** The name of a need: an item, or "building materials (stone, plank or rope)". */
function mend_need_name(string $slug): string
{
    if ($slug === 'supper') return 'home-cooked supper (any snack or meal)';
    return in_array($slug, ['built', 'fine', 'rare', 'meal'], true) ? (string)preg_replace('/^\d+ /', '', repair_token_text($slug, 2, 'NA')) : repair_item_name($slug);
}

/** Where a need comes from, in a few words. */
function mend_where(string $slug): string
{
    static $c = [];
    if (isset($c[$slug])) return $c[$slug];
    $plain = ['built' => 'craft it (Building)', 'fine' => 'an uncommon find of the trail', 'rare' => 'a rare find of the trail', 'meal' => 'cook it at a hearth', 'supper' => 'cook it at a hearth'][$slug] ?? '';
    if ($plain !== '') return $c[$slug] = $plain;
    $id = item_id_by_slug($slug);
    if (q_val('SELECT 1 FROM plants WHERE produce_item_id = ? LIMIT 1', [$id])) return $c[$slug] = 'grow it';
    if ($g = q_one('SELECT tool, landscapes, rarity FROM gatherables WHERE item_id = ? AND active = 1', [$id])) {
        $tool = ['forage' => 'foraging knife', 'pick' => 'pick', 'net' => 'net', 'bucket' => 'bucket', 'axe' => 'hatchet', 'rod' => 'fishing rod'][(string)$g['tool']] ?? '';
        $land = array_slice(array_map('trim', explode(',', str_replace('_', ' ', (string)$g['landscapes']))), 0, $tool === '' ? 2 : 1);
        return $c[$slug] = ($land === ['any'] ? 'any trail' : implode(' or ', $land) . ' trails') . ($tool !== '' ? ', ' . $tool : '');
    }
    if (q_val('SELECT 1 FROM recipes WHERE output_item_id = ? LIMIT 1', [$id])) return $c[$slug] = 'craft it';
    return $c[$slug] = 'look in the shops';
}

/** [[token or slug, qty], ...] against the satchel: ['rows' => need rows, 'take' => [item id => [name, n]], 'short' => ["2 Birch Log", ...]]. */
function mend_pick(int $uid, array $needs, string $code): array
{
    if (($needs[0][0] ?? '') === 'supper') return mend_pick_any('supper', $needs[0][1], mend_suppers($uid), mend_where('supper'));
    $tokens = array_values(array_filter($needs, fn(array $n): bool => in_array($n[0], ['a', 'b', 'built', 'fine', 'rare', 'meal'], true)));
    $pick = $tokens ? repair_crate_pick($uid, $tokens, $code) : ['rows' => [], 'take' => []];
    $got = array_column($pick['rows'], 2, 0);
    $out = ['rows' => [], 'take' => $pick['take'], 'short' => []];
    $locals = repair_locals($code);
    foreach ($needs as [$t, $qty]) {
        if (isset($got[$t])) { $have = (int)$got[$t]; $slug = $locals[$t] ?? $t; }
        else {
            $slug = $t; $id = item_id_by_slug($t);
            $have = (int)q_val('SELECT qty FROM user_items WHERE user_id = ? AND item_id = ?', [$uid, $id]);
            $out['take'][$id] = [repair_item_name($t), $qty];
        }
        $out['rows'][] = [$slug, $qty, $have, mend_where($slug)];
        if ($have < $qty) $out['short'][] = ($qty - $have) . ' ' . mend_need_name($slug);
    }
    return $out;
}

/** $qty of a need out of several things that all count: $have = [[item id, name, qty], ...], the first is taken first. The shape of mend_pick(). */
function mend_pick_any(string $slug, int $qty, array $have, string $where): array
{
    $sum = array_sum(array_column($have, 2)); $left = $qty; $take = [];
    foreach ($have as [$id, $name, $n]) if (($t = min($left, $n)) > 0) { $take[$id] = [$name, $t]; $left -= $t; }
    return ['rows' => [[$slug, $qty, $sum, $where]], 'take' => $take, 'short' => $left > 0 ? [$left . ' ' . mend_need_name($slug)] : []];
}

/** Home-cooked snacks and meals in the satchel, the cheapest first: [[item id, name, qty], ...]. */
function mend_suppers(int $uid): array
{
    return array_map(fn(array $r): array => [(int)$r['id'], (string)$r['name'], (int)$r['qty']], q("SELECT i.id, i.name, ui.qty FROM user_items ui JOIN items i ON i.id = ui.item_id
        WHERE ui.user_id = ? AND ui.qty > 0 AND i.edible = 1 AND i.slug NOT LIKE 'bought-%' AND EXISTS (SELECT 1 FROM recipes r WHERE r.output_item_id = i.id AND r.category = 'cooking' AND r.tier IN ('snack', 'meal'))
        ORDER BY i.base_price, i.id", [$uid])->fetchAll());
}

/** The Stock's goods against the satchel. Where they barter, open crops of the same family fill up what is short; nothing counts twice. */
function mend_pick_stock(int $uid, array $needs, string $code): array
{
    if (empty(mend_twist($code)['barter'])) return mend_pick($uid, $needs, $code);
    $out = ['rows' => [], 'take' => [], 'short' => []];
    $asked = array_column($needs, 0); $lent = [];
    foreach ($needs as [$slug, $qty]) {
        $have = [mend_have($uid, $slug)];
        foreach (mend_family($uid, $slug, $asked) as $s) $have[] = mend_have($uid, $s);
        foreach ($have as $i => [$id, , $n]) $have[$i][2] = max(0, $n - ($lent[$id] ?? 0));
        $one = mend_pick_any($slug, $qty, $have, mend_where($slug) . (count($have) > 1 ? ', or any crop of its family' : ''));
        foreach ($one['take'] as $id => [, $n]) $lent[$id] = $n + ($lent[$id] ?? 0);
        foreach ($one['take'] as $id => [$name, $n]) $out['take'][$id] = [$name, $n + ($out['take'][$id][1] ?? 0)];
        $out['rows'][] = $one['rows'][0];
        $out['short'] = array_merge($out['short'], $one['short']);
    }
    return $out;
}

/** [item id, name, how many the gnome has]. */
function mend_have(int $uid, string $slug): array
{
    $id = item_id_by_slug($slug);
    return [$id, repair_item_name($slug), (int)q_val('SELECT qty FROM user_items WHERE user_id = ? AND item_id = ?', [$uid, $id])];
}

/** Other open crops of the same family, none of those asked for by name. */
function mend_family(int $uid, string $slug, array $asked): array
{
    $c = crop5($slug);
    if (!$c) return [];
    return array_values(array_filter(array_keys(crops5_all()), fn($s): bool => crop5($s)['family'] === $c['family'] && !in_array($s, $asked, true) && item_id_by_slug($s) && crop5_open($uid, $s)));
}

// ======================= Kinds: how a step is done =======================

/** The state of a step's fight, puzzle or game: 0, MEND_WON or MEND_LOST. */
function mend_kind_state(int $uid, int $locId, string $key): int
{
    return stop_prog_get($uid, $locId, 'mend:kind:' . $key)[0];
}

function mend_kind_set(int $uid, int $locId, string $key, int $n): void
{
    stop_prog_set($uid, $locId, 'mend:kind:' . $key, $n);
}

/**
 * How this step is done here: ['kind' => check | calm | barrel (Clear), search | walk | supper | calm | game | scripted (Bring home), 'state' => 0, MEND_WON or MEND_LOST,
 * 'foe' => the creature of a calm, 'act' => the stop act of a game]. A kind whose system says no is the plain one, so nothing can lock.
 */
function mend_kind(int $uid, array $loc, array $p, string $key): array
{
    $kind = $key === 'clear' ? (MEND_CLEAR_KINDS[$p['order']] ?? 'check') : mend_home($loc)['kind'];
    $plain = ['kind' => $key === 'clear' ? 'check' : 'search', 'state' => 0, 'foe' => null, 'act' => null];
    $out = ['kind' => $kind, 'state' => mend_kind_state($uid, (int)$loc['id'], $key)] + $plain;
    if ($kind === 'calm') return ($out['foe'] = mend_foe($loc, $p, $key)) ? $out : $plain;
    if ($kind === 'barrel') return mend_barrel_on() ? $out : $plain;
    if ($kind !== 'game') return $out;
    $out['act'] = mend_game_act($loc);
    return $out['act'] ? $out : $plain;
}

/** Who sits on the rubble, or in the way home: always the same creature for one step, a small one near the place's level. Null when puzzle fights are off. */
function mend_foe(array $loc, array $p, string $key): ?array
{
    static $c = [];
    $k = $loc['slug'] . '|' . $key;
    if (array_key_exists($k, $c)) return $c[$k];
    require_once __DIR__ . '/pfight_game.php'; require_once __DIR__ . '/pfdeck.php';
    if (setting('pfight_open') !== '1') return null;
    $L = rw_place_level((int)$loc['id']);
    $all = array_values(array_filter(q("SELECT * FROM creatures WHERE active = 1 AND size IN ('small', 'medium') ORDER BY ABS(level - ?), id", [$L])->fetchAll(), fn(array $r): bool => pfd_creature_in_region((string)$r['slug'], $p['code'])));
    return $c[$k] = $all ? $all[crc32($k) % min(3, count($all))] : null;
}

function mend_barrel_on(): bool
{
    require_once __DIR__ . '/puzzle_games.php';
    return puzzle_game_open('barrel') && pzgames_ensure();
}

/** The place's own stop act (data/stop_menu.txt), or null. */
function mend_game_act(array $loc): ?array
{
    return stop_acts()[stop_menu()[(string)$loc['slug']]['sig'] ?? ''] ?? null;
}

/** While mend_do() plays the act: what stop_job_pool() has to offer. $set = the act, or false for none. */
function mend_game_now(array|false|null $set = null): ?array
{
    static $act = null;
    if ($set !== null) $act = $set ?: null;
    return $act;
}

/** Ways to play the act: [[stat, label, percent, '', what stop_do() wants to hear], ...]. Of a throw, only the half where the mark looks to be. */
function mend_game_rows(array $u, array $loc, array $act): array
{
    $sp = stop_spec_params((string)$act['spec']); $n = (int)($sp['n'] ?? 3); $rows = [];
    if ($act['kind'] === 'check') {
        foreach (explode(';', (string)$act['spec']) as $i => $o) { [$stat, $dc, $label] = array_map('trim', explode(':', $o, 3)); $rows[] = [$stat, $label, stop_job_pct($u, $stat, (int)$dc), '', ['opt' => $i]]; }
    } elseif ($act['kind'] === 'pick') {
        for ($i = 1; $i <= $n; $i++) $rows[] = ['luck', ($sp['label'] ?? 'Number') . ' ' . $i, intdiv(100, $n), '', ['pick' => $i]];
    } elseif ($act['kind'] === 'power') {
        $near = stop_peg((int)$loc['id'], (string)$act['slug'], $n) <= intdiv($n, 2);
        $half = $near ? range(1, intdiv($n, 2)) : range(intdiv($n, 2) + 1, $n);
        foreach ($half as $i) $rows[] = ['sense', 'It looks ' . ($near ? 'close by' : 'far off') . '. Try ' . $i . ' of ' . $n, intdiv(100, count($half)), '', ['power' => $i]];
    }
    return $rows;
}

/** Play the place's own game for the one who waits (once a game day, as every stop act). $opt = a row of mend_game_rows(). Its own transaction. */
function mend_game(array $u, array $loc, array $p, int $opt): array
{
    $uid = (int)$u['id'];
    $k = mend_kind($uid, $loc, $p, 'home');
    if (!in_array('home', mend_open_keys(mend_done($uid, $loc, $p), $p), true) || $k['kind'] !== 'game') throw new UserError('Nobody waits for a game here.');
    if ($k['state'] === MEND_WON) throw new UserError('You won it already. Go and fetch them.');
    mend_be_there($u, (int)$loc['id'], $loc['name']);
    $act = $k['act'];
    $row = mend_game_rows($u, $loc, $act)[$opt] ?? throw new UserError('Pick how to go about it.');
    mend_game_now($act + ['now' => true, 'job_slot' => 'mend']);
    try { [$ok, $msg] = stop_do($u, $loc, (string)$act['slug'], $row[4]); } finally { mend_game_now(false); }
    if (!$ok) throw new UserError($msg);
    $r = mend_result([$msg]);
    if (str_contains($msg, stop_say((string)$act['line_win'], $loc, null))) {   // stop_do() says how it went in words only
        mend_kind_set($uid, (int)$loc['id'], 'home', MEND_WON);
        $h = mend_home($loc);
        $r['msgs'][] = 'Word gets round. ' . ($h['to'] ? 'In ' . $h['to']['name'] . ', ' : '') . $h['name'] . ' has heard that you won. Go and fetch them.';
    } else $r['msgs'][] = 'Not this time. Try again tomorrow, or bring the thing they miss from home.';
    return $r;
}

/** What a Bring home asks right now: nothing when the walk, the fight or the game is all it takes; else a supper, or the plain find. */
function mend_home_needs(int $uid, array $loc, array $k): array
{
    $find = mend_home($loc)['find'];
    if ($k['kind'] === 'calm') return $k['state'] === MEND_LOST ? $find : [];
    if ($k['kind'] === 'game') return $k['state'] === MEND_WON ? [] : $find;
    if ($k['kind'] !== 'supper' || mend_suppers($uid)) return $k['kind'] === 'supper' ? [['supper', 1]] : $find;
    return mend_held($uid, $find) ? $find : [['supper', 1]];
}

/** Does the game still have to be won, with no plain find in the satchel to hand over instead? */
function mend_game_open(int $uid, array $loc, array $k): bool
{
    return $k['kind'] === 'game' && $k['state'] !== MEND_WON && !mend_held($uid, mend_home($loc)['find']);
}

/** Are all these goods in the satchel? */
function mend_held(int $uid, array $needs): bool
{
    return $needs && !array_filter($needs, fn(array $n): bool => mend_have($uid, $n[0])[2] < $n[1]);
}

/** The kind of a step in words for the sheet, '' for a plain one. */
function mend_kind_line(array $loc, array $k): string
{
    $foe = $k['foe']['name'] ?? '';
    $open = $k['state'] === 0;
    return match (true) {
        $k['kind'] === 'calm' && $open => 'The ' . $foe . ' is in the way. Win one fight to see them off or charm them.',
        $k['kind'] === 'calm' && $k['state'] === MEND_LOST => 'The ' . $foe . ' won that one. Don’t worry, there is a way round them.',
        $k['kind'] === 'calm' => 'The ' . $foe . ' moved on.',
        $k['kind'] === 'barrel' => 'It is flooded. Turn the gutters and let it run off, or wade in and work.',
        $k['kind'] === 'walk' => 'Nothing to bring. Just go and fetch them.',
        $k['kind'] === 'supper' => 'It is a long way home on an empty stomach. Bring something you cooked.',
        $k['kind'] === 'game' && $open => 'Win “' . $k['act']['name'] . '” once, or find ' . implode(' and ', array_map(fn(array $n): string => $n[1] . ' ' . mend_need_name($n[0]), mend_home($loc)['find'])) . ' somewhere in ' . $loc['name'] . '.',
        $k['kind'] === 'game' => 'Everybody has heard who won at ' . $loc['name'] . '.',
        default => '',
    };
}

/** The rows of a work step to choose from: [[stat, label, percent, what a win leaves you], ...]. A fight or puzzle that is still open is the first; a fight is the only one. */
function mend_way_rows(array $u, array $loc, array $p, string $key, array $k): array
{
    $uid = (int)$u['id']; $rows = [];
    $extra = fn(string $stat): string => (string)(mend_trace($uid, $loc, $p, $key, $stat)[2] ?? '');
    if ($k['kind'] === 'calm' && $k['state'] === MEND_WON) return [['charm', 'The way is clear. Get to work', 100, $extra('charm')]];
    if ($k['kind'] === 'calm' && $k['state'] === 0) return [['charm', 'Move the ' . $k['foe']['name'] . ' along (one fight)', 100, $extra('charm')]];
    if ($k['kind'] === 'barrel') $rows[] = ['sense', $k['state'] === MEND_WON ? 'The water is gone. Get to work' : 'Turn the gutters (a Rain Barrel)', 100, $extra('sense')];
    foreach (mend_ways($loc, $key)[1] as [$stat, $label]) $rows[] = [$stat, stop_say($label, $loc, null), stop_job_pct($u, $stat, 10 + rw_tier($p['code'])), $extra($stat)];
    return $rows;
}

/** What a won approach leaves: ['item', slug, '+1 Birch Log'] or ['heart', folk id, '+1 heart with Alder']; null when there is nothing. */
function mend_trace(int $uid, array $loc, array $p, string $key, string $stat): ?array
{
    if (in_array($stat, ['charm', 'nimble', 'luck'], true)) {
        $m = stop_job_mender((int)$loc['id']);
        if ($m && friend_hearts(stop_friend_points($uid, (int)$m['id']), STOP_FRIEND_HEARTS) < 5) return ['heart', (int)$m['id'], '+1 heart with ' . $m['name']];
    }
    $slug = in_array($stat, ['sense', 'lore'], true) ? mend_seed($uid, $p['code'], $loc['slug'] . '|' . $key) : '';
    $slug = $slug !== '' ? $slug : mend_material($uid, $loc, $p);
    return ['item', $slug, '+1 ' . repair_item_name($slug)];
}

/** The seed of one open crop of the region (of any region while it has none open), the same all day for one step. */
function mend_seed(int $uid, string $code, string $salt): string
{
    static $open = [];
    $open[$uid . $code] ??= array_values(array_filter(crops5_list($code), fn($s): bool => crop5_open($uid, $s))) ?: array_values(array_filter(array_keys(crops5_all()), fn($s): bool => crop5_open($uid, $s)));
    $l = $open[$uid . $code];
    if (!$l) return '';
    return (string)q_val('SELECT s.slug FROM plants p JOIN items i ON i.id = p.produce_item_id JOIN items s ON s.id = p.seed_item_id WHERE i.slug = ?', [$l[crc32($salt) % count($l)]]);
}

/** One of the things this place is built from: the first material of its Build that has a name (of "building materials", always the same one here), else the region's own. */
function mend_material(int $uid, array $loc, array $p): string
{
    $locals = repair_locals($p['code']);
    $built = REPAIR_BUILT;
    $locals['built'] = $built[crc32((string)$loc['slug']) % count($built)];
    foreach (mend_build_needs($uid, $loc, $p)[0] as [$slug]) if (isset($locals[$slug]) || item_id_by_slug($slug)) return $locals[$slug] ?? $slug;
    return $locals['a'];
}

/** Give the trace of a won approach; its line. */
function mend_leave_trace(int $uid, ?array $t): string
{
    if (!$t) return '';
    if ($t[0] === 'item') { give_item($uid, item_id_by_slug($t[1]), 1); return $t[2] . '.'; }
    if (stop_friend_heart_up($uid, $t[1]) < 1) return '';   // a whole heart, on top of the one every step gives; its present waits for the next chat
    return '💛 ' . $t[2] . '.';
}

// ----------------------- a fight or puzzle that is under way
//
// stop_prog mend:try at place 0: n = the place, data = ['key', 'kind', 'exp' (fight) or 'run' (the last puzzle before it), 'energy', 'hp', 'won'].
// The next page after it is over settles it (rwh_boot__mend): a win finishes the step there and then, a loss costs nothing and offers the plain way.

/** Start the fight of a step. The result of mend_do(), with 'go' => the page to open. Inside the transaction. */
function mend_fight(array $u, array $loc, array $p, string $key, array $k): array
{
    require_once __DIR__ . '/adventure.php';
    $uid = (int)$u['id'];
    $foe = $k['foe'];
    $gc = gnome_combat($u, true);
    $hp = hp_start($u, (int)$gc['max_hp']);
    db_insert('expeditions', ['user_id' => $uid, 'from_id' => (int)$u['location_id'], 'to_id' => (int)$u['location_id'], 'route_id' => 0, 'kind' => 'explore', 'depth' => 1, 'steps_total' => 1, 'step' => 1,
        'hp' => $hp, 'max_hp' => $gc['max_hp'], 'level' => max(1, (int)$foe['level']), 'scaled' => 0, 'log' => json_encode(['🔨 The ' . $foe['name'] . ' had only just sat down.'], JSON_UNESCAPED_UNICODE),
        'encounter' => json_encode(['type' => 'creature', 'id' => (int)$foe['id'], 'lv' => 0, 'sp' => 100, 'hpp' => 100, 'hp' => (int)$foe['hp'], 'max' => (int)$foe['hp'], 'bark' => 0, 'poison' => 0, 'used' => false]),
        'started_at' => now(), 'arrive_at' => now()]);
    $exp = (int)q_val("SELECT MAX(id) FROM expeditions WHERE user_id = ? AND status = 'active'", [$uid]);
    stop_prog_set($uid, 0, 'mend:try', (int)$loc['id'], ['key' => $key, 'kind' => 'calm', 'exp' => $exp, 'energy' => (int)$u['energy'], 'hp' => $hp, 'max' => (int)$gc['max_hp']]);
    return ['go' => 'adventure.php'] + mend_result(['The ' . $foe['name'] . ' won’t budge. Time to charm them or see them off.']);
}

/** Open the Rain Barrel for a flooded place: any barrel solved from now on counts. */
function mend_barrel(array $u, array $loc): array
{
    $uid = (int)$u['id'];
    $run = (int)q_val("SELECT MAX(id) FROM puzzle_runs WHERE user_id = ? AND game = 'barrel'", [$uid]);
    stop_prog_set($uid, 0, 'mend:try', (int)$loc['id'], ['key' => 'clear', 'kind' => 'barrel', 'run' => $run]);
    return ['go' => 'rainbarrel.php?mend=' . (int)$loc['id']] + mend_result(['Solve one Rain Barrel, any size, and the water is gone.']);
}

/** The fight of the try under way is won (win_fight_after). Adds 'mend' => a line to the result card. */
function rwh_fight_won__mend(array $value, int $uid, array $creature, bool $calmed): array
{
    if (!mend_on()) return $value;
    require_once __DIR__ . '/stops.php';
    [$lid, $d] = stop_prog_get($uid, 0, 'mend:try');
    $exp = (int)q_val("SELECT MAX(id) FROM expeditions WHERE user_id = ? AND status = 'active'", [$uid]);
    if (!$lid || ($d['exp'] ?? 0) !== $exp) return $value;
    stop_prog_set($uid, 0, 'mend:try', $lid, ['won' => 1] + $d);
    $value['mend'] = 'The way is clear. Back to ' . q_val('SELECT name FROM locations WHERE id = ?', [$lid]) . '.';
    return $value;
}

/** On every page: a fight or puzzle for a mend that is over is settled before anything is drawn. */
function rwh_boot__mend(mixed $v): mixed
{
    if (!mend_on() || PHP_SAPI === 'cli' || !q_val("SELECT 1 FROM stop_prog WHERE location_id = 0 AND k = 'mend:try' AND n > 0 LIMIT 1")) return $v;
    start_secure_session();
    $u = load_current_user();
    if (!$u) return $v;
    $GLOBALS['CURRENT_USER'] = $u;   // the game clock asks who is playing; bootstrap.php sets it again in a moment
    $r = mend_try_settle((int)$u['id']);
    if (!$r) return $v;
    $page = basename((string)($_SERVER['SCRIPT_NAME'] ?? ''));
    if (($_SERVER['REQUEST_METHOD'] ?? '') === 'GET' && in_array($page, ['adventure.php', 'rainbarrel.php'], true)) redirect('here.php');
    return $v;
}

/** Settle the try under way if it is over. The result of the step (kept for mend_result_take() and shown as a flash), or null while there is nothing to settle. */
function mend_try_settle(int $uid): ?array
{
    require_once __DIR__ . '/stops.php';
    [$lid, $d] = stop_prog_get($uid, 0, 'mend:try');
    if (!$lid || !mend_try_over($uid, $d)) return null;
    if (q("DELETE FROM stop_prog WHERE user_id = ? AND location_id = 0 AND k = 'mend:try' AND n = ?", [$uid, $lid])->rowCount() !== 1) return null;   // another page has it
    mend_load();
    if ($d['kind'] === 'calm') mend_fight_close($uid, $d);
    $won = $d['kind'] === 'barrel' || !empty($d['won']);
    mend_kind_set($uid, $lid, $d['key'], $won ? MEND_WON : MEND_LOST);
    $loot = $won && $d['kind'] === 'calm' ? mend_loot((int)$d['exp']) : '';
    require_once __DIR__ . '/mend_view.php';
    $loc = q_one('SELECT * FROM locations WHERE id = ?', [$lid]); $p = $loc ? mend_place($loc) : null;
    $was = $won && $p ? [mend_pic_svg($uid, $loc, $p), mend_region_pct($uid, $p['code'])] : null;   // how it looked, for the change moment
    if ($won) $r = mend_do(q_one('SELECT * FROM users WHERE id = ?', [$uid]), $lid, $d['key'] === 'clear' ? 'work' : 'bring', $d['key'] === 'clear' ? 0 : 4);
    else $r = mend_result([$d['key'] === 'clear' ? 'They would not budge, so you go round them. You can still do the plain work here.' : 'They would not budge. There is another way round: bring the thing your villager misses from home.']);
    if ($loot !== '') $r['msgs'][] = $loot;
    $text = mend_result_text($r);
    flash($text, $r['ok'] ? 'ok' : 'err');
    $_SESSION['mend_result'] = [$lid => $r + ['flash' => $text] + ($was ? ['was' => $was] : [])];
    return $r;
}

/** Is the fight finished, or the barrel solved? */
function mend_try_over(int $uid, array $d): bool
{
    if ($d['kind'] === 'barrel') return (bool)q_val("SELECT 1 FROM puzzle_runs WHERE user_id = ? AND game = 'barrel' AND status = 'done' AND id > ? LIMIT 1", [$uid, (int)$d['run']]);
    $e = q_one('SELECT status, encounter FROM expeditions WHERE id = ? AND user_id = ?', [(int)$d['exp'], $uid]);
    return !$e || $e['status'] !== 'active' || !$e['encounter'];
}

/** The walk of a mend fight ends where it began. A lost one costs no energy and no health. */
function mend_fight_close(int $uid, array $d): void
{
    require_once __DIR__ . '/health.php';
    q("UPDATE expeditions SET status = 'done', encounter = NULL WHERE id = ? AND user_id = ? AND status = 'active'", [(int)$d['exp'], $uid]);
    if (!empty($d['won'])) return;
    q('UPDATE users SET energy = ? WHERE id = ? AND energy < ?', [(int)$d['energy'], $uid, (int)$d['energy']]);
    if (hp_on()) hp_store($uid, (int)$d['hp'], (int)$d['max'], false);
}

/** What the fight itself gave, when its result card has not been shown. */
function mend_loot(int $exp): string
{
    require_once __DIR__ . '/adventure.php';
    $w = fight_result_take($exp);
    if (!$w) return '';
    $got = array_map(fn(array $x): string => $x['qty'] . ' ' . $x['name'], $w['drops'] ?? []);
    if (!empty($w['petals'])) array_unshift($got, money((int)$w['petals']));
    return 'From the ' . $w['name'] . ': ' . implode(', ', array_merge($got, ['+' . number_format((int)$w['xp']) . ' XP'])) . '.';
}

/** A result as one text, for a flash or an old card. */
function mend_result_text(array $r): string
{
    $msgs = array_merge($r['door'] !== null ? [$r['door']] : [], $r['msgs'], array_column($r['unlocks'], 2));
    return stop_job_text(array_merge($msgs, $r['xp'] > 0 ? ['+' . number_format($r['xp']) . ' XP'] : []));
}

/** The result of a step that a fight or puzzle finished at this place, once, in the shape of mend_do(); its flash goes with it. Null when there is none. */
function mend_result_take(int $locId): ?array
{
    $r = $_SESSION['mend_result'][$locId] ?? null;
    unset($_SESSION['mend_result']);
    if (!$r) return null;
    $_SESSION['flash'] = array_values(array_filter($_SESSION['flash'] ?? [], fn(array $f): bool => $f['msg'] !== $r['flash']));
    unset($r['flash']);
    return $r;
}

// ======================= The state =======================

/**
 * ['done' => steps done, 'of' => steps, 'next' => null or a step, 'open' => [keys that may be done now], 'finished' => bool, 'steps' => [key => step] of 'open',
 *  'why' => why nothing is open, ''].
 * A step: ['key' => clear|build|stock|home, 'needs' => rows, 'petals' => int, 'energy' => int, 'block' => bool, 'opens' => [line, ...]] and
 *   'title', 'ways' => [[stat, label, percent, what a win leaves], ...] (work steps, and a Bring home whose game is still to be won: act 'game'), 'to' => [location id, slug, name] or null (Bring home: where the needs are handed over),
 *   'kind' => mend_kind() and 'line' (Clear and Bring home), 'notes' => lines of the region's rule that count now,
 *   'ready' => goods and Petals are here. A Great Repair stage is a clear (work blocks) or a build (goods) with 'stage', 'jar' => [Petals in it, price], 'blocks' => [worked, of].
 */
function mend_state(int $uid, int $locId): array
{
    $none = ['done' => 0, 'of' => 0, 'next' => null, 'open' => [], 'finished' => false, 'steps' => [], 'why' => ''];
    $loc = mend_on() ? q_one('SELECT * FROM locations WHERE id = ?', [$locId]) : null;
    $p = $loc ? mend_place($loc) : null;
    if (!$p) return $none;
    mend_load();
    $u = q_one('SELECT * FROM users WHERE id = ?', [$uid]);
    if (!$u) return ['of' => $p['steps']] + $none;
    $great = mend_great_start($u, $p['code']);
    if ($p['kind'] === 'great') return mend_great_state($u, $loc, $p['code'], $great);
    $done = mend_done($uid, $loc, $p);
    $out = ['done' => count($done), 'of' => $p['steps'], 'finished' => count($done) >= $p['steps']] + $none;
    if (!mend_region_open($uid, $p['code'])) return ['why' => mend_dark_line($p['code'])] + $out;
    foreach (mend_open_keys($done, $p) as $key) $out['steps'][$key] = mend_step($u, $loc, $p, $key);
    $out['open'] = array_keys($out['steps']);
    $ready = array_filter($out['steps'], fn(array $s): bool => $s['ready'] && $s['to'] === null);
    $out['next'] = ($ready ?: $out['steps']) ? array_values($ready ?: $out['steps'])[0] : null;
    return $out;
}

/** Clear, then Build; after that Stock and Bring home in any order. */
function mend_open_keys(array $done, array $p): array
{
    if (!in_array('clear', $done, true)) return ['clear'];
    if (!in_array('build', $done, true)) return ['build'];
    return $p['steps'] > 2 ? array_values(array_diff(['stock', 'home'], $done)) : [];
}

/** Why a region has no steps yet. */
function mend_dark_line(string $code): string
{
    $before = R5[max(0, rw_tier($code) - 2)];
    return 'The road is still dark. Light the lamp of ' . mend_region_name($before) . ' first.';
}

/** One open step of a village or haven. */
function mend_step(array $u, array $loc, array $p, string $key): array
{
    $uid = (int)$u['id'];
    $work = $key === 'clear' || $key === 'build';
    $s = ['key' => $key, 'needs' => [], 'petals' => 0, 'energy' => $work ? mend_energy($p['code'], $key) : 0, 'block' => $work,
        'opens' => mend_opens($uid, $loc, $p, $key), 'title' => '', 'ways' => [], 'to' => null, 'ready' => true, 'kind' => ['kind' => 'check', 'state' => 0, 'foe' => null, 'act' => null], 'line' => '', 'notes' => mend_notes($uid, $p, $key)];
    if ($key === 'clear' || $key === 'home') {
        $s['kind'] = mend_kind($uid, $loc, $p, $key);
        $s['line'] = mend_kind_line($loc, $s['kind']);
    }
    if ($work) {
        $s['title'] = mend_ways($loc, $key)[0];
        $s['ways'] = mend_way_rows($u, $loc, $p, $key, $s['kind']);
    }
    if ($key === 'clear') return $s;
    if ($key === 'build') {
        if (!stop_job_raw($uid, (int)$loc['id'])['brought']) [$needs, $s['petals']] = mend_build_needs($uid, $loc, $p);
    } elseif ($key === 'stock') {
        $needs = mend_stock_needs($uid, $loc, $p);
        $s['title'] = 'Fill the larder';
    } else {
        $h = mend_home($loc);
        $needs = mend_home_needs($uid, $loc, $s['kind']);
        $s['title'] = 'Bring ' . $h['name'] . ' home';
        if (mend_game_open($uid, $loc, $s['kind'])) $s['ways'] = array_map(fn(array $r): array => array_slice($r, 0, 4), mend_game_rows($u, $loc, $s['kind']['act']));
        if ($h['to']) $s['to'] = [(int)$h['to']['id'], (string)$h['to']['slug'], (string)$h['to']['name']];
    }
    $pick = $key === 'stock' ? mend_pick_stock($uid, $needs, $p['code']) : mend_pick($uid, $needs ?? [], $p['code']);
    $s['needs'] = $pick['rows'];
    if ($key === 'home') foreach ($s['needs'] as $i => $n) if ($n[0] !== 'supper') $s['needs'][$i][3] = 'lying about somewhere in ' . $loc['name'];   // act 'search' finds it
    $s['ready'] = !$pick['short'] && (int)$u['coins'] >= $s['petals'];
    return $s;
}

/** [title, [[stat, label], ...]] of a Clear (stage 1 of data/stop_jobs.txt) or a Build (stage 3). */
function mend_ways(array $loc, string $key): array
{
    $st = stop_jobs_data()[(string)$loc['slug']]['stages'][$key === 'clear' ? 0 : 2] ?? null;
    return $st ?? [$key === 'clear' ? 'Clear the way in' : 'Put the roof back', MEND_WAYS_PLAIN];
}

/** What this step will open, as short lines. */
function mend_opens(int $uid, array $loc, array $p, string $key): array
{
    $service = array_search((string)$loc['slug'], R5_SERVICE[$p['code']], true);
    $plain = match (true) {
        $key === 'clear' => ['scaffolds, a look under the rubble'],
        $key === 'build' => [$service ? MEND_SERVICE_LINE[$service] : 'a warm haven and its shop'],
        $key === 'stock' => ['the next crop to grow, with 6 seeds'],
        default => ['a neighbour, back at their own table'],
    };
    return rw_hook('mend_opens', $plain, $uid, $loc, $key);
}

/** The state of a Great Repair ($r = its landmark_repairs row, [] while it may not start). */
function mend_great_state(array $u, array $loc, string $code, array $r): array
{
    $uid = (int)$u['id'];
    $out = ['done' => 0, 'of' => 4, 'next' => null, 'open' => [], 'finished' => false, 'steps' => [], 'why' => ''];
    if (mend_lamp_lit($uid, $code)) return ['done' => 4, 'finished' => true] + $out;
    if (!$r) return ['why' => mend_great_why($uid, $code)] + $out;
    [$stage, $def] = repair_current($r + ['name' => $loc['name']]);
    $days = mend_great_days($def);
    $jar = [mend_jar($uid, (int)$loc['id']), mend_jar_price($code)];
    $needs = $days ? [] : mend_pick_great($u, $def)['rows'];
    $key = $days ? 'clear' : 'build';
    $s = ['key' => $key, 'needs' => $needs, 'petals' => $jar[1], 'energy' => $days ? mend_energy($code) : 0, 'block' => $days > 0,
        'kind' => ['kind' => 'check', 'state' => 0, 'foe' => null, 'act' => null], 'line' => '', 'notes' => [],
        'opens' => rw_hook('mend_opens', $stage === 4 ? ['the lamp, and the road beyond it'] : [], $uid, $loc, 'stage:' . $stage), 'title' => (string)$def['name'], 'ways' => [], 'to' => null,
        'ready' => $jar[0] >= $jar[1] && !array_filter($needs, fn(array $n): bool => $n[2] < $n[1]) && (int)$r['prog'] >= $days,
        'stage' => $stage, 'text' => (string)$def['text'], 'jar' => $jar, 'blocks' => [min($days, (int)$r['prog']), $days]];
    return ['done' => $stage - 1, 'next' => $s, 'open' => [$key], 'steps' => [$key => $s]] + $out;
}

/** "Mend more of the Maplewold first: 62 of 70%." */
function mend_great_why(int $uid, string $code): string
{
    return 'Mend more of ' . mend_region_name($code) . ' first: ' . mend_region_pct($uid, $code) . ' of ' . MEND_GREAT_AT . '%.';
}

/** Work blocks of a stage, 0 for a stage of goods. */
function mend_great_days(array $def): int
{
    foreach ($def['needs'] as $n) if ($n[0] === 'days') return (int)$n[2];
    return 0;
}

/** The goods of a Great Repair stage against the satchel, in the shape of mend_pick(). Petals are the jar's business, whatever the plan says. */
function mend_pick_great(array $u, array $def): array
{
    $out = ['rows' => [], 'take' => [], 'short' => []];
    foreach ($def['needs'] as $n) {
        if (!in_array($n[0], ['item', 'meal', 'fine', 'deco'], true)) continue;
        $slug = $n[0] === 'item' ? (string)$n[1] : $n[0];
        $left = (int)$n[2]; $have = 0;
        foreach (rebuild_supply((int)$u['id'], $n) as $it) {
            $free = (int)$it['qty'] - (int)($out['take'][(int)$it['id']][1] ?? 0);
            $have += max(0, $free);
            if (($t = min($left, $free)) < 1) continue;
            $out['take'][(int)$it['id']] = [(string)$it['name'], $t + (int)($out['take'][(int)$it['id']][1] ?? 0)];
            $left -= $t;
        }
        $out['rows'][] = [$slug, (int)$n[2], $have, $slug === 'deco' ? 'any decor piece' : mend_where($slug)];
        if ($left > 0) $out['short'][] = $left . ' ' . ($slug === 'deco' ? 'decor' : mend_need_name($slug));
    }
    return $out;
}

// ======================= Doing it =======================

/**
 * $act = work    a work block: the Clear, the Build (it takes the goods and Petals too, if they are not in yet), a Great Repair stage of blocks. $opt = the approach
 *        bring   hand in goods. $opt: 0 = what can be handed in here, 2 = the Build's goods ahead of the work, 3 = Stock, 4 = Bring home (stand where they are: next['to'])
 *        jar     $opt Petals into the jar of the Great Repair (more than it lacks stays with you)
 *        game    play the place's own game for a Bring home of that kind: $opt = a row of its 'ways'
 *        search  look about for the thing a Bring home asks for
 * ['ok', 'msgs' => [text], 'step' => key of the step that is now done ('' = not yet), 'xp' => int, 'unlocks' => rows, 'door' => line|null, 'find' => null or mend_find(),
 *  'go' => '' or the page to open now: the step's fight or puzzle. Its win finishes the step by itself; mend_result_take() then has the result]
 */
function mend_do(array $u, int $locId, string $act, int $opt = 0): array
{
    $no = fn(string $why): array => ['ok' => false, 'msgs' => [$why], 'step' => '', 'xp' => 0, 'unlocks' => [], 'door' => null, 'find' => null, 'go' => ''];
    $loc = mend_on() ? q_one('SELECT * FROM locations WHERE id = ?', [$locId]) : null;
    $p = $loc ? mend_place($loc) : null;
    if (!$p) return $no('There is nothing to mend here.');
    $uid = (int)$u['id'];
    if (!mend_region_open($uid, $p['code'])) return $no(mend_dark_line($p['code']));
    mend_load();
    if ($act === 'game') {
        try { return array_diff_key(mend_game(q_one('SELECT * FROM users WHERE id = ?', [$uid]), $loc, $p, $opt), ['events' => 1]); }
        catch (UserError $e) { return $no($e->getMessage()); }
    }
    $r = null;
    [$ok, $msgs] = stop_job2_tx($uid, $locId, function () use ($uid, $loc, $p, $act, $opt, &$r): array {
        $u = q_one('SELECT * FROM users WHERE id = ?', [$uid]);
        if (q_val("SELECT 1 FROM expeditions WHERE user_id = ? AND status = 'active' LIMIT 1", [$uid])) throw new UserError('You are on the road. Arrive first.');
        $r = $p['kind'] === 'great' ? mend_great_act($u, $loc, $p['code'], $act, $opt) : mend_act($u, $loc, $p, $act, $opt);
        return $r['msgs'];
    });
    if (!$ok) return $no($msgs[0]);
    return mend_after($uid, $loc, $p, $r);
}

/** After the step is stored: the Great Repair may start now, and every module says what opens. */
function mend_after(int $uid, array $loc, array $p, array $r): array
{
    $had = (bool)q_val('SELECT 1 FROM landmark_repairs r JOIN landmarks m ON m.id = r.landmark_id WHERE r.user_id = ? AND m.name = ? LIMIT 1', [$uid, R5_GREAT[$p['code']]]);
    if (mend_great_start(q_one('SELECT * FROM users WHERE id = ?', [$uid]), $p['code']) && !$had) $r['msgs'][] = '🏮 ' . R5_GREAT[$p['code']] . ' can be mended now.';
    foreach ($r['events'] as $key) $r['unlocks'] = array_merge($r['unlocks'], rw_hook('mend_step', [], $uid, $loc, $key));
    unset($r['events']);
    return $r;
}

/** A result to fill in. */
function mend_result(array $msgs = []): array
{
    return ['ok' => true, 'msgs' => $msgs, 'step' => '', 'xp' => 0, 'unlocks' => [], 'door' => null, 'find' => null, 'go' => '', 'events' => []];
}

function mend_be_there(array $u, int $locId, string $name): void
{
    if ((int)$u['location_id'] !== $locId) throw new UserError('You need to be at ' . $name . ' for that.');
}

/** A step of a village or haven. Inside the transaction, the gnome's row locked. */
function mend_act(array $u, array $loc, array $p, string $act, int $opt): array
{
    $uid = (int)$u['id']; $lid = (int)$loc['id'];
    $open = mend_open_keys(mend_done($uid, $loc, $p), $p);
    if (!$open) throw new UserError($loc['name'] . ' is mended already.');
    if ($act === 'work') {
        if (!in_array($open[0], ['clear', 'build'], true)) throw new UserError('The building work is done here.');
        mend_be_there($u, $lid, $loc['name']);
        return mend_work($u, $loc, $p, $open[0], $opt);
    }
    if ($act === 'search') return mend_search($u, $loc, $open);
    if ($act !== 'bring') throw new UserError('Nobody here knows how to do that.');
    $key = $opt > 0 ? (MEND_KEYS[$opt - 1] ?? '') : ($open[0] === 'build' ? 'build' : mend_bring_key($u, $loc, $p, $open));
    if (!in_array($key, $open, true)) throw new UserError($open[0] === 'clear' ? 'Clear the way in first.' : ($open[0] === 'build' ? 'Build it first. Then the shelves.' : 'That is done already.'));
    if ($key === 'clear') throw new UserError('Nothing to hand in yet. This needs hands.');
    if ($key === 'home') return mend_bring_home($u, $loc, $p);
    mend_be_there($u, $lid, $loc['name']);
    if ($key === 'build') {
        if (stop_job_raw($uid, $lid)['brought']) throw new UserError('It is all here. Now it needs hands.');
        return mend_result([mend_build_pay($u, $loc, $p) ?: 'Nothing to bring for this one.']);
    }
    $took = mend_take($u, mend_pick_stock($uid, mend_stock_needs($uid, $loc, $p), $p['code']), 0);
    $def = stop_job2_def($loc, 'larder');
    return mend_finish($u, $loc, $p, 'stock', mend_result(['🧺 You hand over ' . $took . '.', stop_say((string)$def['done'], $loc, null)]));
}

/** "Hand in" without saying what: the step whose goods are here, where the gnome stands. */
function mend_bring_key(array $u, array $loc, array $p, array $open): string
{
    foreach ($open as $k) {
        if (!in_array($k, ['stock', 'home'], true)) continue;
        $s = mend_step($u, $loc, $p, $k);
        if ($s['ready'] && (int)$u['location_id'] === ($s['to'][0] ?? (int)$loc['id'])) return $k;
    }
    return $open[0];
}

/** Take goods ($pick = mend_pick()) and Petals, or refuse with what is missing. "4 Radish, 2 Meadowsweet". */
function mend_take(array $u, array $pick, int $petals): string
{
    $uid = (int)$u['id'];
    if ($pick['short']) throw new UserError('Still missing: ' . implode(', ', $pick['short']) . '.');
    if ($petals > 0 && !take_petals($uid, $petals, 'mend')) throw new UserError('That costs ' . money($petals) . '. You have ' . money((int)$u['coins']) . '.');
    foreach ($pick['take'] as $id => [$name, $n]) if (!give_item($uid, (int)$id, -$n)) throw new UserError('Still missing: ' . $n . ' ' . $name . '.');
    return implode(', ', array_map(fn(array $t): string => $t[1] . ' ' . $t[0], $pick['take']));
}

/** The Build's goods and Petals go in. The line, '' when it asks for nothing. */
function mend_build_pay(array $u, array $loc, array $p): string
{
    $uid = (int)$u['id'];
    [$needs, $petals] = mend_build_needs($uid, $loc, $p);
    $took = mend_take($u, mend_pick($uid, $needs, $p['code']), $petals);
    stop_job_put($uid, (int)$loc['id'], 'brought', 1);
    $took = implode(' and ', array_filter([$took, $petals > 0 ? money($petals) : '']));
    return $took === '' ? '' : '📦 You hand over ' . $took . '.';
}

/** May a work block start now? Refuses with the reason. The energy it takes. $key as in mend_energy(). */
function mend_block_check(array $u, string $code, string $key = ''): int
{
    $uid = (int)$u['id'];
    if (mend_blocks_left($uid) < 1) throw new UserError('That is all the heavy work a gnome can do in one day. Sleep on it.');
    if (gclock_busy_minutes($uid) > 0) throw new UserError('You are still busy with a long job. Sleep, and finish it in the morning.');
    $energy = mend_energy($code, $key);
    $cost = game_energy_cost($u, $energy);
    if ((int)$u['energy'] < $cost) throw new UserError('That takes ⚡' . $cost . ' and you have ⚡' . (int)$u['energy'] . '. Eat something, or sleep.');
    return $energy;
}

/** One work block: the day's count, energy, two hours. The users row as it is after it. */
function mend_block(array $u, string $code, string $key = ''): array
{
    $uid = (int)$u['id'];
    $energy = mend_block_check($u, $code, $key);
    if (!spend_energy($uid, $energy)) throw new UserError('You are too tired for that.');
    if (gclock_on() && !game_spend($uid, MEND_MINUTES)) throw new UserError('Something got in a muddle there. Try again.');
    [$n, $d] = stop_prog_get($uid, 0, 'mend:blocks');
    $day = (int)$u['game_day'];
    stop_prog_set($uid, 0, 'mend:blocks', (int)($d['day'] ?? 0) === $day ? $n + 1 : 1, ['day' => $day]);
    return q_one('SELECT * FROM users WHERE id = ?', [$uid]);
}

/** The Clear or the Build. A fight or puzzle that is still open is started instead. A check gone wrong costs more energy; the step is done all the same. */
function mend_work(array $u, array $loc, array $p, string $key, int $opt): array
{
    $uid = (int)$u['id']; $lid = (int)$loc['id'];
    $k = $key === 'clear' ? mend_kind($uid, $loc, $p, $key) : ['kind' => 'check', 'state' => 0, 'foe' => null, 'act' => null];
    $ways = mend_way_rows($u, $loc, $p, $key, $k);
    $opt = isset($ways[$opt]) ? $opt : 0;
    $sure = $opt === 0 && in_array($k['kind'], ['calm', 'barrel'], true) && $k['state'] !== MEND_LOST;
    if ($sure && $k['state'] !== MEND_WON) {
        mend_block_check($u, $p['code'], $key);
        return $k['kind'] === 'calm' ? mend_fight($u, $loc, $p, $key, $k) : mend_barrel($u, $loc);
    }
    $msgs = [];
    if ($key === 'build' && !stop_job_raw($uid, $lid)['brought']) $msgs[] = mend_build_pay($u, $loc, $p);
    $sure = $sure || ($key === 'clear' && !q_val("SELECT 1 FROM stop_prog WHERE user_id = ? AND k = 'job:stage' AND n > 0 LIMIT 1", [$uid]));   // the first Clear ever cannot miss
    $stat = $ways[$opt][0];
    $trace = mend_trace($uid, $loc, $p, $key, $stat);
    $u = mend_block($u, $p['code'], $key);
    q("DELETE FROM stop_prog WHERE user_id = ? AND location_id = 0 AND k = 'mend:try'", [$uid]);   // a barrel left half turned
    $win = $sure || mend_roll($u, $stat, $p);
    $title = stop_say(mend_ways($loc, $key)[0], $loc, null);
    if ($win) array_push($msgs, '🔨 ' . $title . ': it goes well.', mend_leave_trace($uid, $trace));
    else {
        $more = min((int)$u['energy'], MEND_MISS[rw_tier($p['code']) - 1]);
        if ($more > 0) mend_tire($uid, $more);
        $msgs[] = '🔨 ' . $title . ': done, the hard way.' . ($more > 0 ? ' It took ' . $more . ' more energy.' : '');
    }
    stop_job_log($u, $lid, 'job_work', $stat . ($win ? ' ok' : ' miss'));
    $find = $key === 'clear' ? mend_find($uid, $loc, $p) : null;
    if ($find) $msgs = array_merge($msgs, $find['lines'], [mend_salvage($uid, $loc, $p)]);
    elseif (isset(stop_jobs_data()[(string)$loc['slug']]) && $key === 'build') $msgs[] = stop_say((string)stop_jobs_data()[(string)$loc['slug']]['done'], $loc, null);
    if (function_exists('calling_event')) calling_event($uid, 'townact', 'stop:job_work', 1, ['stop' => (string)$loc['slug']]);
    return mend_finish($u, $loc, $p, $key, ['find' => $find] + mend_result(array_values(array_filter($msgs, 'strlen'))));
}

/** The check of a plain approach. */
function mend_roll(array $u, string $stat, array $p): bool
{
    if (defined('GV_TEST_JOB_ROLL') && isset($GLOBALS['gv_test_job_roll'])) return (bool)$GLOBALS['gv_test_job_roll'];
    return stop_check($u, $stat, 10 + rw_tier($p['code']))[0];
}

/** Energy without the late-hour surcharge (a miss costs what it says). */
function mend_tire(int $uid, int $n): void
{
    q('UPDATE users SET energy = energy - ? WHERE id = ? AND energy >= ?', [$n, $uid, $n]);
}

/**
 * What lay under the rubble (data/mend_finds.txt): ['kind' => item | decor | polish | page, 'slug', 'line', 'letter' => null or mend_letters()[n], 'lines' => what to say].
 * A place with no row of its own, or a Polish nobody can use, gives one of its own materials.
 */
function mend_find(int $uid, array $loc, array $p): array
{
    $f = mend_rows('mend_finds.txt')[(string)$loc['slug']] ?? ['', '', ''];
    [$kind, $slug, $n] = array_pad(explode(':', $f[1], 3), 3, '1');
    $out = ['kind' => $kind, 'slug' => $slug, 'line' => $f[2], 'letter' => null, 'lines' => ['🔎 Under the rubble: ' . $f[2]]];
    if ($kind === 'page' && preg_match('/^letter-(\d+)-([ab])$/', $slug, $m)) {
        $out['letter'] = mend_letter_add($uid, (int)$m[1], $m[2]);
        $out['lines'][] = ($out['letter']['whole'] ? '📜 The two halves fit: “' : '📜 It says: “') . $out['letter']['text'] . '”';
        if (!$out['letter']['whole'] && ($far = mend_letter_far($p['code'], (int)$m[1], $m[2] === 'a' ? 'b' : 'a')) !== '') $out['lines'][] = $far;
        return $out;
    }
    if ($kind === 'polish' && mend_polish($uid, (string)$loc['slug'])) { $out['lines'][] = '✨ You found a polish. Use it at the piece stall.'; return $out; }
    if (in_array($kind, ['item', 'decor'], true) && ($id = item_id_by_slug($slug))) { give_item($uid, $id, max(1, (int)$n)); return $out; }
    $slug = mend_material($uid, $loc, $p);
    give_item($uid, item_id_by_slug($slug), 1);
    if ($kind === 'polish') return ['kind' => 'item', 'slug' => $slug, 'lines' => array_merge($out['lines'], ['+1 ' . repair_item_name($slug) . '.'])] + $out;   // three polishes wait already
    return ['kind' => 'item', 'slug' => $slug, 'line' => '1 ' . repair_item_name($slug) . ', hardly dented.', 'letter' => null, 'lines' => ['🔎 Under the rubble: 1 ' . repair_item_name($slug) . ', hardly dented.']];
}

/** One free Polish: an offer beyond the day's own, once a place. */
function mend_polish(int $uid, string $slug): bool
{
    require_once __DIR__ . '/pfight_game.php';
    if (rw_fn('pfd_polish_give')) return pfd_polish_give($uid, 'find:' . $slug);
    $u = q_one('SELECT * FROM users WHERE id = ?', [$uid]);
    if (!pfight_on($u) || !pmod_ensure() || !($c = pfight_offer_choices($u, 0))) return false;
    if (!q_val('SELECT 1 FROM user_poffer WHERE user_id = ? AND ref = ?', [$uid, 'mend:' . $slug])) q('INSERT INTO user_poffer (user_id, ref, rarity, choices, created_at) VALUES (?, ?, 0, ?, ?)', [$uid, 'mend:' . $slug, json_encode($c), now()]);
    return true;
}

/** Keep a half letter (stop_prog mend:letter:<n> at place 0: 1 = the first half, 2 = the second, 3 = both). */
function mend_letter_add(int $uid, int $n, string $half): array
{
    stop_prog_set($uid, 0, 'mend:letter:' . $n, stop_prog_get($uid, 0, 'mend:letter:' . $n)[0] | ($half === 'a' ? 1 : 2));
    return mend_letters($uid)[$n];
}

/** Where the other half of a letter lies when that is not in this region: a promise that takes the whole game to keep. */
function mend_letter_far(string $code, int $n, string $half): string
{
    foreach (mend_rows('mend_finds.txt') as $slug => $f) {
        if ($f[1] !== "page:letter-$n-$half" || !($to = mend_place(q_one('SELECT * FROM locations WHERE slug = ?', [$slug]) ?: [])) || $to['code'] === $code) continue;
        return '📜 The other half of it is far ' . (rw_tier($to['code']) > rw_tier($code) ? 'south' : 'north') . '.';
    }
    return '';
}

/** The letters from before the Quake that the gnome has: number => ['a' => bool, 'b' => bool, 'whole' => bool, 'text']. One half shows its torn edge as dots. */
function mend_letters(int $uid): array
{
    require_once __DIR__ . '/stops.php';
    $half = [];
    foreach (mend_rows('mend_finds.txt') as $f) if (preg_match('/^page:letter-(\d+)-([ab])$/', $f[1], $m)) $half[(int)$m[1]][$m[2]] = $f[3] ?? '';
    $out = [];
    foreach ($half as $n => $t) {
        $has = stop_prog_get($uid, 0, 'mend:letter:' . $n)[0];
        if (!$has) continue;
        $out[$n] = ['a' => ($has & 1) > 0, 'b' => ($has & 2) > 0, 'whole' => $has === 3, 'text' => match ($has) { 1 => $t['a'] . ' …', 2 => '… ' . $t['b'], default => $t['a'] . ' ' . $t['b'] }];
    }
    ksort($out);
    return $out;
}

/** Salvage: what the tide left for the Build. The line, '' where there is none. */
function mend_salvage(int $uid, array $loc, array $p): string
{
    $n = (int)(mend_twist($p['code'])['salvage'] ?? 0);
    if ($n < 1) return '';
    $slug = mend_material($uid, $loc, $p);
    give_item($uid, item_id_by_slug($slug), $n);
    return '🌊 The tide left ' . $n . ' ' . repair_item_name($slug) . '.';
}

/** Bring them home: what they want is handed over where they are, or what blocks their path is seen off there, and they walk back. */
function mend_bring_home(array $u, array $loc, array $p): array
{
    $h = mend_home($loc);
    $at = $h['to'] ?? $loc;
    if ((int)$u['location_id'] !== (int)$at['id']) throw new UserError($h['name'] . ' is at ' . $at['name'] . '. Go and fetch them.');
    if ($h['kind'] === 'scripted' && ($why = rw_hook('mend_script', true, (int)$u['id'], $loc)) !== true) throw new UserError(is_string($why) ? $why : $h['name'] . ' is still out there.');
    $k = mend_kind((int)$u['id'], $loc, $p, 'home');
    if ($k['kind'] === 'calm' && $k['state'] === 0) return mend_fight($u, $loc, $p, 'home', $k);
    $took = mend_take($u, mend_pick((int)$u['id'], mend_home_needs((int)$u['id'], $loc, $k), $p['code']), 0);
    $r = mend_result([($took !== '' ? '🎁 You hand over ' . $took . '. ' : '') . '💛 ' . $h['name'] . ' is home at ' . $loc['name'] . '.']);
    $r['door'] = $h['door'];
    return mend_finish($u, $loc, $p, 'home', $r);
}

/** Look about the place for the thing somebody misses. It is always there, in the last place you look. */
function mend_search(array $u, array $loc, array $open): array
{
    $uid = (int)$u['id'];
    if (!in_array('home', $open, true)) throw new UserError('Nobody is missing anything yet.');
    mend_be_there($u, (int)$loc['id'], $loc['name']);
    $lack = [];
    foreach (mend_home($loc)['find'] as [$slug, $qty]) if (($n = $qty - (int)q_val('SELECT qty FROM user_items WHERE user_id = ? AND item_id = ?', [$uid, item_id_by_slug($slug)])) > 0) $lack[$slug] = $n;
    if (!$lack) throw new UserError('You have what you came for.');
    if ((int)$u['energy'] < game_energy_cost($u, MEND_SEARCH[0]) || !spend_energy($uid, MEND_SEARCH[0])) throw new UserError('You are too tired to look. Eat something, or sleep.');
    if (gclock_on() && !game_spend($uid, MEND_SEARCH[1])) throw new UserError('Something got in a muddle there. Try again.');
    foreach ($lack as $slug => $n) give_item($uid, item_id_by_slug($slug), $n);
    return mend_result(['🔎 You turn over half of ' . $loc['name'] . ' and find ' . implode(', ', array_map(fn($s, $n) => $n . ' ' . repair_item_name($s), array_keys($lack), $lack)) . '. It was in the last place you looked.']);
}

/** Store a finished step, pay its XP and the region's beats. Inside a transaction. */
function mend_finish(array $u, array $loc, array $p, string $key, array $r): array
{
    $uid = (int)$u['id']; $lid = (int)$loc['id'];
    $before = mend_region_pct($uid, $p['code']);
    if ($key === 'clear' || $key === 'build') {
        foreach (['stage' => $key === 'clear' ? 1 : 3, 'brought' => 0, 'units' => 0, 'v' => 1] as $k => $n) stop_job_put($uid, $lid, $k, $n);
    } else {
        foreach (['stage' => 3, 'to' => 0, 'v' => 1] as $k => $n) stop_job2_put($uid, $lid, MEND_BAR[$key], $k, $n);
    }
    if ($key === 'clear') stop_prog_set($uid, $lid, 'meter:repairs', STOP_ART_WORK_AT, ['d' => gclock_my_date(), 'mk' => 1, 'job' => 1]);
    else mark_mend_latch($uid, $lid, MEND_BAR[$key]);
    stop_art_reset(); town_states_reset(); area_rb_reset();
    $L = rw_place_level($lid);
    $share = $p['kind'] === 'haven' ? mend_share('share_haven', $key === 'build' ? 1 : 0) : mend_share('share_steps', (int)array_search($key, MEND_KEYS, true));
    $r['step'] = $key;
    $r['events'][] = $key;
    $r['xp'] = share_xp($share, $L);
    if (count(mend_done($uid, $loc, $p)) >= $p['steps']) { $r['events'][] = 'mended'; $r['msgs'][] = '🌟 ' . $loc['name'] . ' is mended, for good.'; }
    foreach (area_rb_beats($uid, (int)$loc['region_id'], $before, mend_region_pct($uid, $p['code'])) as $beat => $line) {
        $r['xp'] += share_xp(mend_share('share_beats', (int)array_search($beat, MEND_BEATS, true)), $L);
        $r['events'][] = 'beat:' . $beat;
        $r['msgs'][] = $line;
    }
    add_xp($uid, $r['xp'], 'Mending');
    return $r;
}

/** One number of an XP share setting ("8,15,12,15"), as a part of a level. */
function mend_share(string $setting, int $i): float
{
    return (float)(explode(',', setting($setting))[$i] ?? 0) / 100;
}

/** The Great Repair: goods, blocks and the jar. Inside the transaction, the gnome's row locked. */
function mend_great_act(array $u, array $loc, string $code, string $act, int $opt): array
{
    $uid = (int)$u['id']; $lid = (int)$loc['id'];
    if (mend_lamp_lit($uid, $code)) throw new UserError('The lamp is lit already.');
    $lm = mend_great_lm($code);
    $r = q_one('SELECT * FROM landmark_repairs WHERE user_id = ? AND landmark_id = ? AND done_at IS NULL AND dropped_at IS NULL', [$uid, (int)$lm['id']]);
    if (!$r) throw new UserError(mend_great_open($uid, $code) ? 'Look the place over first.' : mend_great_why($uid, $code));
    mend_be_there($u, $lid, $loc['name']);
    [$stage, $def] = repair_current($r + ['name' => $lm['name']]);
    $days = mend_great_days($def);
    $price = mend_jar_price($code); $jar = mend_jar($uid, $lid);
    $done = (int)$r['prog'];
    if ($act === 'jar') {
        $n = min($opt, $price - $jar, (int)$u['coins']);
        if ($n < 1) throw new UserError($jar >= $price ? 'The jar is full.' : 'Nothing went in the jar.');
        if (!take_petals($uid, $n, 'mend')) throw new UserError('You do not have that many.');
        $jar += $n;
        stop_prog_set($uid, $lid, 'mend:jar', $jar);
        $msg = '🫙 In the jar: ' . number_format($jar) . ' of ' . number_format($price) . '.';
        if (!$days || $done < $days || $jar < $price) return mend_result([$msg]);
    } elseif ($act === 'work' && $days) {
        if ($done >= $days) throw new UserError('The work is done. The jar still needs ' . money($price - $jar) . '.');
        $u = mend_block($u, $code);
        q('UPDATE landmark_repairs SET prog = ? WHERE id = ?', [++$done, (int)$r['id']]);
        $msg = '🔨 ' . $def['name'] . ': ' . $done . ' of ' . $days . ' goes done.';
        if ($done < $days || $jar < $price) return mend_result([$msg . ($done >= $days ? ' The jar still needs ' . money($price - $jar) . '.' : '')]);
    } elseif ($act === 'bring' && !$days) {
        $pick = mend_pick_great($u, $def);
        if ($pick['short']) throw new UserError('Still missing: ' . implode(', ', $pick['short']) . '.');
        if ($jar < $price) throw new UserError('The jar still needs ' . money($price - $jar) . '.');
        foreach ($pick['take'] as $id => [$name, $n]) if (!give_item($uid, (int)$id, -$n)) throw new UserError('Still missing: ' . $n . ' ' . $name . '.');
        $msg = '📦 You hand over ' . implode(', ', array_map(fn(array $t): string => $t[1] . ' ' . $t[0], $pick['take'])) . '.';
    } else {
        throw new UserError($days ? 'This stage needs hands, not goods.' : 'This stage needs goods, not hands.');
    }
    stop_prog_set($uid, $lid, 'mend:jar', 0);
    return mend_great_stage($u, $r, $lm, $stage, $def, [$msg]);
}

/** Finish one stage of a Great Repair; the fourth lights the lamp. */
function mend_great_stage(array $u, array $r, array $lm, int $stage, array $def, array $msgs): array
{
    $out = mend_result($msgs);
    [$ok, $msg] = repair_advance($u, $r + ['name' => $lm['name']], $lm, $stage, $def);
    if (!$ok) throw new UserError($msg);
    $out['msgs'][] = $msg;
    $out['step'] = mend_great_days($def) ? 'clear' : 'build';
    $out['xp'] = repair_rewards($lm)[1];
    $out['events'] = $stage === 4 ? ['stage:4', 'lamp'] : ['stage:' . $stage];
    return $out;
}

// ======================= Tests =======================

/** For tests (command line) and the app's Admin page: $steps steps of the region done (villages in order, then the haven), and the lamp lit if asked. Steps that are done already stay. */
function mend_debug_set(int $uid, string $code, int $steps, bool $lamp = false): void
{
    if (PHP_SAPI !== 'cli' && !admin_app()) return;
    mend_load();
    foreach (mend_places_of($code) as $loc) {
        $p = mend_place($loc);
        while (mend_region_steps($uid, $code) < $steps && ($open = mend_open_keys(mend_done($uid, $loc, $p), $p))) {
            $u = q_one('SELECT * FROM users WHERE id = ?', [$uid]);
            mend_after($uid, $loc, $p, db_tx(fn(): array => mend_finish($u, $loc, $p, $open[0], mend_result())));
        }
    }
    $lm = $lamp && !mend_lamp_lit($uid, $code) ? mend_great_lm($code) : null;
    if (!$lm) return;
    $loc = q_one('SELECT * FROM locations WHERE id = ?', [(int)$lm['location_id']]);
    $u = q_one('SELECT * FROM users WHERE id = ?', [$uid]);
    if (!mend_great_start($u, $code)) {   // under 70%: only the light
        rebuild_restore($u, (int)$lm['id']);
        mend_after($uid, $loc, mend_place($loc), ['events' => ['lamp']] + mend_result());
        return;
    }
    while ($r = mend_great_start($u, $code)) {
        [$stage, $def] = repair_current($r + ['name' => $lm['name']]);
        mend_after($uid, $loc, mend_place($loc), db_tx(fn(): array => mend_great_stage($u, $r, $lm, $stage, $def, [])));
    }
}
