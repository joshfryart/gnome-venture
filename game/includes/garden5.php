<?php
declare(strict_types=1);

/*
 * Garden "Mend the ground": the rules behind garden_api.php (rework_on + garden5_on).
 * Every player action gives the same reply array, g5_reply(): ok, msgs, tiles, objs, seeds, energy, petals, glevel, harvest, undo, plots, charm, replant, flags (village slug => name).
 * The older forms of garden.php reach the same rules through the g5_ branches in garden_logic.php, garden_fx.php, yard.php, gardens.php and pal_crew.php.
 *
 * One garden (a plots row) is 1 to 4 plots of 6 x 6 cells side by side. A bed is a plot_tiles row; x, y are its cell and equal yx, yy.
 * Older columns that mean something new here:
 *   plot_tiles.method = 'rubble'  not cleared yet (tilled 0)      .fertility  soil 0-100, a heart per 20 (soil_life mirrors it)
 *             .owed_days          nights this crop has grown       .checkpoint 1 = planted off season (one more sleep)
 *             .moisture           1 = rained on while growing      .soil_quality  plant id of the bed's last crop (rotation)
 *             .neglect_hours      game day of the last compost + 1
 *   garden_visitors: one row a morning of kind 'friend' (.scraps = who, 0 nobody, .traded = its find is given) and 'gold' (.scraps = the glowing bed's row id, .traded = picked)
 *   plots.width = 6 x plots, .bed_adds = rubble clears done, .yard_xw = how many of them were paid
 */

const G5_CELLS = 6;
const G5_BEDS = 12;             // beds in one plot
const G5_NEW_SOIL = 80;         // 4 hearts
const G5_HEAL = 15;
const G5_XP = [1 => 15, 2 => 34, 3 => 55, 4 => 76, 5 => 100, 6 => 125];
const G5_REGROW_XP = 60;        // percent
const G5_LIFE = 30;             // game days a perennial lives
const G5_PEST_PCT = 8;
const G5_PEST_LEVEL = 3;        // garden level
const G5_PEST_MAX = 3;
const G5_CLEAR_ENERGY = 2;      // a pair of rubble beds
const G5_CLEAR_COST = [60, 1, 1.25];   // Petals, planks, times this for each pair paid before
/** What a clear brings to Twigg's shelf: clear number => seeds. */
const G5_CLEAR_OPENS = [1 => ['dill-seed', 'thyme-seed'], 2 => ['pumpkin-seed'], 3 => ['cabbage-seed']];
/** Lamp => the plot it opens, in order; the other two lamps give free clears. */
const G5_PLOT_LAMPS = ['NA' => 2, 'NWE' => 3, 'CB' => 4];
const G5_CLEAR_LAMPS = ['CA' => 2, 'SA' => 2];
const G5_LAMP_NAMES = ['NA' => 'Maplewold', 'NWE' => 'Mistmoor', 'CB' => 'Sunsprinkle'];
const G5_SEED_LAMP = 'CA';       // its lamp: crops you know by heart always give their seed back
const G5_GOLD_MIN = 3;          // ripe beds on a morning for one of them to glow
const G5_GOLD = 3;              // crops more, picked by hand
const G5_FRIEND_PCT = 12;       // a flower of charm
/** Who may lean on the fence: slug => [name, picture, line]. The place in this list + 1 is what the day's row keeps. */
const G5_FENCE = [
    'biddy'      => ['Biddy', 'assets/img/animals/hen.png', 'Biddy is at the fence, looking for scraps.'],
    'clementine' => ['Clementine', 'assets/img/animals/goat.png', 'Clementine leans over the fence, hoping for something to chew.'],
    'percy'      => ['Percy', 'assets/img/animals/pigeon.png', 'Percy sits on the fence with an empty post bag.'],
];
/** What is the gnome's own from the start or from a lamp: free, movable, never put away. ref => [name, icon, width, height, picture, what a tap says]. */
const G5_FIXED = [
    'hovel' => ['Your hovel', '🏠', 2, 2, 'gyard/hovel-l1.png', ''],
    'barrow' => ['Burdock’s barrow', '🛒', 1, 1, 'ph/wheelbarrow.png', 'Burdock’s barrow. He says he will come back for it.'],
    'lamp-na' => ['Maplewold lamp', '🏮', 1, 1, 'gyard/lamp-na-l1.png', 'The Maplewold lamp, in small. You lit the big one.'],
    'lamp-nwe' => ['Mistmoor lamp', '🏮', 1, 1, 'gyard/lamp-nwe-l1.png', 'The Mistmoor lamp, in small. It likes fog.'],
    'lamp-ca' => ['Maizehollow lamp', '🏮', 1, 1, 'gyard/lamp-ca-l1.png', 'The Maizehollow lamp, in small. Still warm.'],
    'lamp-cb' => ['Sunsprinkle lamp', '🏮', 1, 1, 'gyard/lamp-cb-l1.png', 'The Sunsprinkle lamp, in small. It smells of salt.'],
    'lamp-sa' => ['Rainroot lamp', '🏮', 1, 1, 'gyard/lamp-sa-l1.png', 'The Rainroot lamp, in small. Moths approve.'],
];
/** What the folk of the region set down beside their lamp in the garden: decor slug. The gnome's to move or put away, like any other. */
const G5_LAMP_TUBS = ['NA' => 'flower-pot', 'NWE' => 'birdbath', 'CA' => 'rock-garden', 'CB' => 'rose-arch', 'SA' => 'toadstool-ring'];
/** Where a lamp post would like to stand: region code => cells, the first free one wins. */
const G5_LAMP_SPOTS = ['NA' => [[2, 1], [2, 0]], 'NWE' => [[17, 2], [12, 2]], 'CA' => [[11, 2], [11, 5]], 'CB' => [[18, 2], [23, 2]], 'SA' => [[6, 2], [6, 5]]];
/** What stands round the beds of a new garden, by hand or by foot: [decor slug, x, y, shape]. All of it is the gnome's to move or put away. */
const G5_HOME = [['stepping-stones', 0, 2, null], ['stepping-stones', 1, 2, null], ['stepping-stones', 2, 2, null],
    ['picket-fence', 0, 5, 'straight'], ['garden-gate', 1, 5, null], ['picket-fence', 2, 5, 'straight'], ['picket-fence', 3, 5, 'straight']];
const G5_WELL = ['Well', '🪣', 1, 300, 'Mended, it keeps every bed wet for 2 sleeps.'];
/** Sleeps that do not follow from grow_minutes, and families that do not follow from the kind: used for crops that data/crops5.txt does not name. */
const G5_SLEEPS = ['kale' => 1, 'taro' => 1, 'coconut' => 3, 'kangkong' => 1, 'leek' => 1, 'lime' => 2];
const G5_ROOTS = ['radish', 'carrot', 'beet', 'potato', 'sweet-potato', 'onion', 'garlic', 'leek', 'taro', 'yam', 'daikon', 'ginger', 'turmeric', 'kava', 'turnip', 'parsnip', 'cassava'];
const G5_LEAVES = ['lettuce', 'spinach', 'cabbage', 'kale', 'broccoli', 'cauliflower', 'brussels-sprouts', 'bok-choy', 'napa-cabbage', 'kangkong', 'sorrel', 'rhubarb', 'warrigal-greens', 'bamboo-shoot', 'tea'];
const G5_SISTERS = ['corn' => 'corn', 'black-bean' => 'bean', 'green-bean' => 'bean', 'fava-bean' => 'bean', 'mung-bean' => 'bean', 'pumpkin' => 'squash'];
const G5_TRAITS = ['NA' => 'Windfall', 'NWE' => 'Rain-fed', 'CA' => 'Patchwork', 'CB' => 'Tide row', 'SA' => 'Terrace'];
const G5_SIDES = [[0, -1], [1, 0], [0, 1], [-1, 0]];
const G5_ROUND = [[0, -1], [1, 0], [0, 1], [-1, 0], [1, -1], [1, 1], [-1, 1], [-1, -1]];

/** Are the new garden rules on? */
function g5_on(): bool
{
    return rw_on() && setting('garden5_on') === '1';
}

/** The code these rules lean on (a module file may not load it itself). */
function g5_boot(): void
{
    require_once __DIR__ . '/garden_logic.php';
    foreach (['gardens', 'garden_fx', 'pal_crew', 'rewards', 'tour'] as $f) if (is_file(__DIR__ . '/' . $f . '.php')) require_once __DIR__ . '/' . $f . '.php';
}

/** An empty reply with every key, so a page can read it whatever happened. */
function g5_reply(bool $ok, string $msg = ''): array
{
    return ['ok' => $ok, 'msgs' => $msg === '' ? [] : [['t' => $ok ? 'ok' : 'err', 'text' => $msg]], 'tiles' => [], 'objs' => [], 'seeds' => [], 'energy' => [0, 0], 'petals' => 0,
        'glevel' => [1, 0, 0], 'harvest' => null, 'undo' => false, 'plots' => ['open' => 1, 'next' => null], 'charm' => ['flowers' => 0, 'friend' => null, 'list' => []], 'replant' => null, 'flags' => [], 'wants' => [], 'cellar' => null];
}

// ======================= What a garden holds =======================

/**
 * One garden, read once a request; g5_forget() after a write.
 * beds "x-y" => plot_tiles row, crops id => plants row, objs id => yard_objects row, at "x-y" => [object ids], lv building => level, home residents by building.
 */
function g5_garden(int $plotId): array
{
    $memo = &g5_memo();
    if (isset($memo[$plotId])) return $memo[$plotId];
    $g = ['id' => $plotId, 'plot' => q_one('SELECT * FROM plots WHERE id = ?', [$plotId]) ?: [], 'beds' => [], 'crops' => [], 'objs' => [], 'at' => [], 'lv' => [], 'home' => []];
    foreach (q('SELECT * FROM plot_tiles WHERE plot_id = ? ORDER BY y, x', [$plotId])->fetchAll() as $t) $g['beds'][$t['x'] . '-' . $t['y']] = $t;
    foreach (q('SELECT DISTINCT p.* FROM plants p JOIN plot_tiles t ON t.plant_id = p.id OR t.soil_quality = p.id WHERE t.plot_id = ?', [$plotId])->fetchAll() as $p) $g['crops'][(int)$p['id']] = $p;
    foreach (yard_objects($plotId) as $o) {
        if ((int)$o['x'] < 0) continue;
        $g['objs'][(int)$o['id']] = $o;
        for ($j = 0; $j < (int)$o['h']; $j++) for ($i = 0; $i < (int)$o['w']; $i++) $g['at'][((int)$o['x'] + $i) . '-' . ((int)$o['y'] + $j)][] = (int)$o['id'];
    }
    foreach (q('SELECT building, level FROM garden_buildings WHERE plot_id = ?', [$plotId])->fetchAll() as $r) $g['lv'][(string)$r['building']] = max(1, (int)$r['level']);
    foreach (q('SELECT building, COUNT(*) AS n FROM garden_critters WHERE plot_id = ? GROUP BY building', [$plotId])->fetchAll() as $r) $g['home'][(string)$r['building']] = (int)$r['n'];
    return $memo[$plotId] = $g;
}

function &g5_memo(): array
{
    static $memo = [];
    return $memo;
}

/** Something in a garden changed: read it again next time. */
function g5_forget(): void
{
    $memo = &g5_memo();
    $memo = [];
}

/** A plants row by id. */
function g5_plant(int $id): ?array
{
    static $memo = [];
    return $memo[$id] ??= q_one('SELECT * FROM plants WHERE id = ?', [$id]) ?: null;
}

/** The plants row a seed or sapling grows into, null if it is neither. */
function g5_seed_plant(int $itemId): ?array
{
    if ($p = q_one('SELECT * FROM plants WHERE seed_item_id = ?', [$itemId])) return $p;
    $it = q_one("SELECT effects FROM items WHERE id = ? AND category = 'sapling'", [$itemId]);
    return $it ? g5_plant((int)((json_decode((string)$it['effects'], true) ?: [])['sapling'] ?? 0)) : null;
}

/** ['home' => 'ALL' or a region code, 'sleeps' => int, 'family' => leaf|root|fruit|healer] of a plant; worked out for one that data/crops5.txt does not name. */
function g5_crop(array $p): array
{
    static $memo = [];
    $id = (int)$p['id'];
    if (isset($memo[$id])) return $memo[$id];
    if ($c = crop5((string)$p['slug'])) return $memo[$id] = $c;
    $slug = (string)$p['slug'];
    $home = 'ALL';
    if (!(int)$p['common'] && $p['kind'] !== 'flower') {
        $codes = q('SELECT r.code FROM plant_regions pr JOIN regions r ON r.id = pr.region_id WHERE pr.plant_id = ?', [$id])->fetchAll(PDO::FETCH_COLUMN);
        $home = array_values(array_intersect(R5, $codes))[0] ?? 'ALL';
    }
    $m = (int)$p['grow_minutes'];
    $sleeps = G5_SLEEPS[$slug] ?? ($m <= 20 ? 1 : ($m <= 45 ? 2 : ($m <= 90 ? 3 : ($m <= 180 ? 4 : 6))));
    if (in_array($p['kind'], ['legume', 'cover'], true)) $fam = 'healer';
    elseif (in_array($slug, G5_ROOTS, true)) $fam = 'root';
    elseif (in_array($slug, G5_LEAVES, true) || in_array($p['kind'], ['herb', 'flower'], true)) $fam = 'leaf';
    else $fam = 'fruit';
    return $memo[$id] = ['home' => $home, 'opens' => 'start', 'order' => 0, 'sleeps' => $sleeps, 'family' => $fam];
}

/** Soil 0-100 as 1 to 5 hearts. */
function g5_hearts(array $t): int
{
    return max(1, min(5, (int)ceil((int)$t['fertility'] / 20)));
}

function g5_plot_of(int $x): int
{
    return intdiv($x, G5_CELLS);
}

/** The cells round a cell that lie in the same plot, as "x-y" => [dx, dy]. */
function g5_round_cells(int $x, int $y, array $dirs = G5_SIDES): array
{
    $out = [];
    foreach ($dirs as [$dx, $dy]) {
        $nx = $x + $dx; $ny = $y + $dy;
        if ($nx >= 0 && $ny >= 0 && $ny < G5_CELLS && g5_plot_of($nx) === g5_plot_of($x)) $out[$nx . '-' . $ny] = [$dx, $dy];
    }
    return $out;
}

/** Crops growing beside a cell: "x-y" => plants row. */
function g5_near_crops(array $g, int $x, int $y, array $dirs = G5_SIDES): array
{
    $out = [];
    foreach (g5_round_cells($x, $y, $dirs) as $k => $_) {
        $id = (int)($g['beds'][$k]['plant_id'] ?? 0);
        if ($id && ($p = $g['crops'][$id] ?? g5_plant($id))) $out[$k] = $p;
    }
    return $out;
}

/** Things standing beside a cell (not at its corners). */
function g5_near_objs(array $g, int $x, int $y): array
{
    $out = [];
    foreach (g5_round_cells($x, $y) as $k => $_) foreach ($g['at'][$k] ?? [] as $id) $out[$id] = $g['objs'][$id];
    return $out;
}

/** Does a placement bonus (YARD_BONUSES key) of something in the same plot reach this cell? A home counts once somebody lives there. */
function g5_reached(array $g, int $x, int $y, string $bonus): bool
{
    foreach ($g['objs'] as $o) {
        if (($o['bonus'] ?? '') !== $bonus || g5_plot_of((int)$o['x']) !== g5_plot_of($x)) continue;
        $far = YARD_BONUSES[$bonus][2] + ($bonus === 'hive' ? ($g['lv']['beehive'] ?? 1) - 1 : 0);
        if (yard_reach($x, $y, $o) > $far) continue;
        if (in_array($bonus, ['lodge', 'pond', 'bush'], true) && ($g['home'][(string)$o['ref']] ?? 0) < 1) continue;
        return true;
    }
    return false;
}

/** The level of a building that stands in the same plot as this cell (0 = none there). */
function g5_plot_building(array $g, int $x, string $key): int
{
    foreach ($g['objs'] as $o) if ($o['kind'] === 'building' && $o['ref'] === $key && g5_plot_of((int)$o['x']) === g5_plot_of($x)) return $g['lv'][$key] ?? 1;
    return 0;
}

// ======================= Links and yield =======================

/** Good neighbours, for the page: "helper|helped" => what it gives. A helper with '*' helps every crop that takes 3 sleeps or more. */
function g5_pairs(): array
{
    g5_boot();
    $out = [];
    foreach (companion_defs() as $slug => $d) foreach ($d['helps'] as $h) {
        [$to, $fx] = explode(':', $h . ':');
        $out[$slug . '|' . $to] = $fx === 'sleep' ? '-1 sleep' : '+1 crop';
    }
    return $out;
}

/** What crop $by gives crop $to when they stand side by side: '+1 crop', '-1 sleep', 'no pests' or ''. */
function g5_pair_fx(array $by, array $to): string
{
    $d = companion_defs()[(string)$by['slug']] ?? null;
    if ($d && in_array($to['slug'], $d['helps'], true)) return '+1 crop';
    if ($d && in_array($to['slug'] . ':sleep', $d['helps'], true)) return '-1 sleep';
    if ($by['slug'] === 'white-clover' && $to['slug'] !== 'white-clover' && g5_crop($to)['sleeps'] >= 3) return '-1 sleep';
    return $d && $d['pests'] ? 'no pests' : '';
}

/** Links a plant would have on this cell of a garden (a plots row): [['to' => "x-y", 'fx' => text], ...]. At most 2 of them give a crop or a sleep. */
function g5_links(array $plot, int $x, int $y, int $plantId): array
{
    g5_boot();
    $p = g5_plant($plantId);
    if (!$p) return [];
    return g5_links_in(g5_garden((int)$plot['id']), $x, $y, $p);
}

/** g5_links() in a garden as it is, or as it would be. */
function g5_links_in(array $g, int $x, int $y, array $p): array
{
    $out = [];
    $counted = 0;
    foreach (g5_near_crops($g, $x, $y, g5_reached($g, $x, $y, 'hive') ? G5_ROUND : G5_SIDES) as $k => $by) {
        $fx = g5_pair_fx($by, $p);
        if ($fx === '' || ($fx !== 'no pests' && ++$counted > 2)) continue;
        $out[] = ['to' => $k, 'fx' => $fx];
    }
    return $out;
}

/** The links of a bed row that grows something. */
function g5_bed_links(array $t): array
{
    return empty($t['plant_id']) ? [] : g5_links(['id' => $t['plot_id']], (int)$t['x'], (int)$t['y'], (int)$t['plant_id']);
}

/** Corn, a bean and a pumpkin that touch, one way or another: does this bed belong to such a patch? */
function g5_three_sisters(array $g, array $t, string $slug): bool
{
    if (!isset(G5_SISTERS[$slug])) return false;
    $seen = [$t['x'] . '-' . $t['y'] => G5_SISTERS[$slug]];
    $todo = [[(int)$t['x'], (int)$t['y']]];
    while ($todo) {
        [$x, $y] = array_pop($todo);
        foreach (g5_near_crops($g, $x, $y) as $k => $p) {
            if (isset($seen[$k]) || !isset(G5_SISTERS[$p['slug']])) continue;
            $seen[$k] = G5_SISTERS[$p['slug']];
            $todo[] = array_map('intval', explode('-', $k));
        }
    }
    return count(array_unique($seen)) === 3;
}

/** Does the garden trait of the crop's home region give its +1 here? */
function g5_trait(array $g, array $t, array $p): bool
{
    $x = (int)$t['x']; $y = (int)$t['y'];
    $beside = function (callable $is) use ($g, $x, $y): bool {
        foreach (g5_near_objs($g, $x, $y) as $o) if ($is($o)) return true;
        return false;
    };
    switch (g5_crop($p)['home']) {
        case 'NA':
            return $beside(fn($o) => $o['type'] === 'tree') || array_filter(g5_near_crops($g, $x, $y), fn($n) => in_array($n['kind'], ['tree', 'nut'], true));
        case 'NWE':
            return (int)$t['moisture'] === 1 || $beside(fn($o) => $o['ref'] === 'rain_barrel' || str_contains((string)$o['look'], 'pond'));
        case 'CA':
            $fam = array_unique(array_map(fn($n) => g5_crop($n)['family'], g5_near_crops($g, $x, $y)));
            return count(array_diff($fam, [g5_crop($p)['family']])) >= 2;
        case 'CB':
            return g5_in_row($g, $x, $y, (int)$p['id'], 1, 0) || g5_in_row($g, $x, $y, (int)$p['id'], 0, 1);
        case 'SA':
            return $beside(fn($o) => in_array($o['type'], ['path', 'fence'], true));
    }
    return false;
}

/** Three or more of one crop in an unbroken line through this cell, inside the plot. */
function g5_in_row(array $g, int $x, int $y, int $plantId, int $dx, int $dy): bool
{
    $n = 1;
    foreach ([1, -1] as $way) {
        for ($i = 1; $i < G5_CELLS; $i++) {
            $cx = $x + $dx * $i * $way; $cy = $y + $dy * $i * $way;
            if ($cx < 0 || g5_plot_of($cx) !== g5_plot_of($x) || (int)($g['beds'][$cx . '-' . $cy]['plant_id'] ?? 0) !== $plantId) break;
            $n++;
        }
    }
    return $n >= 3;
}

/** What a bed (a plot_tiles row) gives and why: [[reason, n], ...]. Preview and harvest both use it: there is no other luck in it. A cover crop gives none. $hand = picked by hand, which is what the golden one waits for. */
function g5_yield(array $tile, bool $hand = true): array
{
    g5_boot();
    $p = empty($tile['plant_id']) ? null : g5_plant((int)$tile['plant_id']);
    if (!$p || !$p['produce_item_id']) return [];
    $g = g5_garden((int)$tile['plot_id']);
    $base = max(1, intdiv((int)$p['yield_min'] + max((int)$p['yield_min'], (int)$p['yield_max']), 2));
    $why = [['base', $base]];
    $less = (int)$p['perennial'] ? min($base - 1, (int)($tile['harvests'] ?? 0)) : 0;
    if ($less > 0) $why[] = ['picked before', -$less];
    $h = g5_hearts($tile);
    if ($h >= 3) $why[] = ['soil', $h === 5 ? 2 : 1];
    foreach (g5_bed_links($tile) as $l) if ($l['fx'] === '+1 crop') $why[] = [mb_strtolower((string)g5_plant((int)$g['beds'][$l['to']]['plant_id'])['name']) . ' next door', 1];
    if (g5_three_sisters($g, $tile, (string)$p['slug'])) $why[] = ['Three Sisters', 2];
    if (g5_trait($g, $tile, $p)) $why[] = [G5_TRAITS[g5_crop($p)['home']], 1];
    if ($p['kind'] === 'flower') {
        if (g5_reached($g, (int)$tile['x'], (int)$tile['y'], 'bush')) $why[] = ['butterflies', 1];
        $u = q_one('SELECT * FROM users WHERE id = ?', [(int)$tile['user_id']]) ?: [];
        if (($n = (int)calling_perk($u, 'flower_extra')) > 0) $why[] = ['your calling', $n];
    }
    if ($hand && g5_is_gold($tile)) $why[] = ['the golden one', G5_GOLD];
    return $why;
}

// ======================= Growing =======================

/** How many game days one watering lasts on this cell. */
function g5_wet_days(array $g, int $x, int $y): int
{
    $barrel = g5_plot_building($g, $x, 'rain_barrel');
    $well = (bool)array_filter($g['objs'], fn($o) => $o['ref'] === 'well');
    return ($barrel ? 2 + $barrel : ($well ? 2 : 1)) + (g5_reached($g, $x, $y, 'shade') ? 1 : 0);
}

/** Is it a rainy day over the garden? */
function g5_rains(int $plotId, int $day): bool
{
    return in_array(garden_weather_on($plotId, hollow_date_add(hollow_season_epoch(), $day)), ['rain', 'storm'], true);
}

/** Is the bed wet on this game day: watered not long ago, or rain now? */
function g5_wet(array $g, array $t, int $day): bool
{
    $w = ($t['water_day'] ?? null) === null || $t['water_day'] === '' ? null : (int)$t['water_day'];
    return ($w !== null && $w <= $day && $day < $w + g5_wet_days($g, (int)$t['x'], (int)$t['y'])) || g5_rains((int)$t['plot_id'], $day);
}

/** Sleeps a crop takes from planting (or from its last harvest) on this bed. */
function g5_sleeps(array $g, array $t, array $p): int
{
    $s = g5_crop($p)['sleeps'];
    $all = $s;
    if ((int)$p['perennial'] && (int)($t['harvests'] ?? 0) > 0) $all = $s >= 6 ? 4 : 3;
    $n = $all + ((int)$t['checkpoint'] === 1 ? 1 : 0);
    foreach (g5_bed_links($t) as $l) if ($l['fx'] === '-1 sleep') $n--;
    if ($s >= 4 && g5_plot_building($g, (int)$t['x'], 'greenhouse') >= 2) $n--;
    return max(1, $n);
}

/** Nights a crop has grown: counted, or read from growth_seconds where something else set that (a sapling, the root cellar, the welcome tour). */
function g5_nights(array $t, array $p, int $total): int
{
    return max((int)($t['owed_days'] ?? 0), (int)floor($total * (int)$t['growth_seconds'] / max(1, (int)$p['grow_minutes'] * 60)));
}

/** A bed's growth up to the morning of $today, in memory: each night after a wet day without pests counts; a dry crop waits. */
function g5_grow(array $t, ?array $p, ?int $today = null): array
{
    if (empty($t['plant_id']) || !$p) return $t;
    g5_boot();
    $today ??= gclock_plot_day((int)$t['plot_id']);
    $from = ($t['grow_day'] ?? null) === null || $t['grow_day'] === '' ? $today : (int)$t['grow_day'];
    if ($from >= $today) return $t;   // settled already (the garden crew may be a morning ahead)
    $g = g5_garden((int)$t['plot_id']);
    $total = g5_sleeps($g, $t, $p);
    $n = g5_nights($t, $p, $total);
    for ($d = max($from, $today - 60); $d < $today && $n < $total; $d++) {
        if (g5_rains((int)$t['plot_id'], $d)) $t['moisture'] = 1;
        if (empty($t['pest']) && g5_wet($g, $t, $d)) $n++;
    }
    $need = max(1, (int)$p['grow_minutes'] * 60);
    $t['owed_days'] = $n;
    $t['growth_seconds'] = $n >= $total ? $need : intdiv($need * $n, $total);
    $t['grow_day'] = $today;
    return $t;
}

/** The answer of tile_info() under these rules; 'left' = sleeps to go. */
function g5_info(array $t, array $p): array
{
    g5_boot();
    $g = g5_garden((int)$t['plot_id']);
    $total = g5_sleeps($g, $t, $p);
    $n = g5_nights($t, $p, $total);
    $ready = $n >= $total;
    $day = gclock_plot_day((int)$t['plot_id']);
    $wet = g5_wet($g, $t, $day);
    $stages = max(2, (int)$p['stages']);
    return ['ready' => $ready, 'progress' => min(1, $n / $total), 'stage' => $ready ? $stages : min($stages - 1, 1 + (int)floor($n / $total * ($stages - 1))),
        'thirsty' => !$ready && !$wet, 'wet_left' => $wet && !$ready ? 86400 : 0, 'rain' => !$ready && g5_rains((int)$t['plot_id'], $day),
        'time_left' => $ready ? 0 : ($total - $n) * 86400, 'left' => max(0, $total - $n)];
}

/** Game days a perennial lives on this bed. */
function g5_life(array $t): int
{
    return G5_LIFE + (g5_plot_building(g5_garden((int)$t['plot_id']), (int)$t['x'], 'greenhouse') >= 3 ? 10 : 0);
}

/** Is a bed kept free of pests: by a neighbour, an animal home, birds or a hedge? */
function g5_guarded(array $g, array $t): bool
{
    $x = (int)$t['x']; $y = (int)$t['y'];
    foreach (g5_near_crops($g, $x, $y, g5_reached($g, $x, $y, 'hive') ? G5_ROUND : G5_SIDES) as $p) if (!empty(companion_defs()[(string)$p['slug']]['pests'])) return true;
    foreach (['lodge', 'pond', 'birds', 'hedge'] as $b) if (g5_reached($g, $x, $y, $b)) return true;
    return false;
}

/** Bring every bed to the morning of $day (default: the gnome's own) and let the pests of that morning come. Once a morning; cheap after that. */
function g5_morning(int $plotId, ?int $day = null): void
{
    g5_boot();
    $day ??= gclock_plot_day($plotId);
    $g = g5_garden($plotId);
    $date = hollow_date_add(hollow_season_epoch(), $day);
    $may = setting('pests_on') !== '0' && (int)($g['plot']['garden_level'] ?? 1) >= G5_PEST_LEVEL;
    $pests = count(array_filter($g['beds'], fn($t) => !empty($t['pest'])));
    $kinds = array_keys(pest_defs());
    foreach ($g['beds'] as $old) {
        $p = $old['plant_id'] ? $g['crops'][(int)$old['plant_id']] : null;
        if (!$p) continue;
        $t = g5_grow($old, $p, $day);
        if ((string)($t['pest_check'] ?? '') < $date) {
            $t['pest_check'] = $date;
            if ($may && $kinds && empty($t['pest']) && $pests < G5_PEST_MAX && $p['kind'] !== 'cover' && !g5_info($t, $p)['ready']
                && hollow_unit('g5pest|' . $t['id'] . '|' . $day) * 100 < G5_PEST_PCT && !g5_guarded($g, $t)) {
                $t['pest'] = $kinds[(int)floor(hollow_unit('g5kind|' . $t['id'] . '|' . $day) * count($kinds))];
                $t['pest_at'] = now();
                $pests++;
            }
        }
        if ($t == $old) continue;
        q('UPDATE plot_tiles SET growth_seconds = ?, owed_days = ?, grow_day = ?, moisture = ?, pest = ?, pest_at = ?, pest_check = ? WHERE id = ? AND plant_id = ? AND (grow_day IS NULL OR grow_day <= ?)',
            [$t['growth_seconds'], $t['owed_days'], $t['grow_day'], $t['moisture'], $t['pest'] ?: null, $t['pest_at'], $t['pest_check'], $t['id'], $t['plant_id'], $t['grow_day']]);
    }
    g5_forget();
    g5_dawn($plotId, $day);
}

/** After a sleep: the beds move on (first in line, before the Morning card counts what is ripe). */
function rwh_slept__garden5(mixed $result, int $uid = 0): mixed
{
    if (!g5_on() || $uid < 1) return $result;
    g5_boot();
    gclock_plot_clock(0, true);
    if ($plotId = active_plot_id($uid)) g5_morning($plotId);
    return $result;
}

// ======================= A new garden, its plots, its rubble =======================

/** Has this garden the shape of plots of 6 x 6? */
function g5_is_set(array $plot): bool
{
    return (int)$plot['height'] === G5_CELLS && (int)$plot['width'] >= G5_CELLS && (int)$plot['width'] % G5_CELLS === 0;
}

/** A garden made by create_garden() becomes plot 1: six ready beds and six under rubble. Whatever already grows keeps growing. Safe to call twice. */
function rwh_garden_create__garden5(mixed $plotId, int $uid = 0): mixed
{
    $id = (int)$plotId;
    $plot = $id && g5_on() ? q_one('SELECT * FROM plots WHERE id = ?', [$id]) : null;
    if (!$plot || g5_is_set($plot)) return $plotId;
    g5_boot();
    db_tx(function () use ($id, $plot): void {
        $old = q('SELECT id FROM plot_tiles WHERE plot_id = ? ORDER BY CASE WHEN plant_id IS NULL THEN 1 ELSE 0 END, y, x', [$id])->fetchAll(PDO::FETCH_COLUMN);
        q('UPDATE plot_tiles SET x = x + 1000 WHERE plot_id = ?', [$id]);   // out of the way: a cell may hold one bed only
        foreach (g5_bed_cells(0, 3) as $i => [$x, $y, $ready]) g5_lay_bed($id, (int)$plot['user_id'], $x, $y, $ready, (int)($old[$i] ?? 0));
        q('DELETE FROM plot_tiles WHERE plot_id = ? AND x >= 1000', [$id]);
        q('UPDATE plots SET width = ?, height = ?, bed_adds = 0, yard_xw = 0, yard_xh = 0 WHERE id = ?', [G5_CELLS, G5_CELLS, $id]);
        q('UPDATE garden_objects SET x = -1, y = -1 WHERE plot_id = ?', [$id]);
        g5_lay_home($id);
        g5_decor_words();
    });
    g5_forget();
    return $plotId;
}

/** The hovel, a bit of path, a fence with a gate and Burdock's barrow: somebody lives here. Whatever finds its cell taken stays away. */
function g5_lay_home(int $plotId): void
{
    foreach (['hovel' => [0, 0], 'barrow' => [5, 5]] as $ref => [$x, $y]) g5_lay_fixed($plotId, $ref, [[$x, $y]]);
    foreach (G5_HOME as [$slug, $x, $y, $shape]) {
        $item = (int)item_id_by_slug($slug);
        g5_forget();
        if ($item && g5_fits(g5_garden($plotId), $x, $y, 1, 1, DECOR[$slug][2])) g5_insert_obj($plotId, 'decor', null, $item, $x, $y, 1, 1, 0, $shape);
    }
}

/** One of G5_FIXED on the first of these cells that is free, else anywhere. */
function g5_lay_fixed(int $plotId, string $ref, array $cells): void
{
    g5_forget();
    $g = g5_garden($plotId);
    [$w, $h] = g5_footprint($ref);
    $at = null;
    foreach ($cells as [$x, $y]) if (!$at && g5_fits($g, $x, $y, $w, $h, 'building')) $at = [$x, $y];
    if ($at ??= g5_free_spot($g, $w, $h)) g5_insert_obj($plotId, 'building', $ref, null, $at[0], $at[1], $w, $h, 0, null);
}

/** A lamp post in the garden for every lamp that burns. */
function g5_lamp_posts(int $plotId, int $uid): void
{
    $have = null;
    foreach (G5_LAMP_SPOTS as $code => $cells) {
        if (!mend_lamp_lit($uid, $code)) continue;
        $have ??= q("SELECT ref FROM garden_objects WHERE plot_id = ? AND kind = 'building'", [$plotId])->fetchAll(PDO::FETCH_COLUMN);
        if (in_array($ref = 'lamp-' . strtolower($code), $have, true)) continue;
        g5_lay_fixed($plotId, $ref, $cells);
        g5_lamp_tubs($plotId, $ref, G5_LAMP_TUBS[$code]);
    }
}

/** Flowers or a birdbath left and right of a new lamp post, where the grass is free. */
function g5_lamp_tubs(int $plotId, string $ref, string $slug): void
{
    $at = q_one("SELECT x, y FROM garden_objects WHERE plot_id = ? AND kind = 'building' AND ref = ? AND x >= 0", [$plotId, $ref]);
    $item = (int)item_id_by_slug($slug);
    if (!$at || !$item) return;
    foreach ([-1, 1] as $side) {
        g5_forget();
        $x = (int)$at['x'] + $side;
        if (g5_fits(g5_garden($plotId), $x, (int)$at['y'], 1, 1, DECOR[$slug][2])) g5_insert_obj($plotId, 'decor', null, $item, $x, (int)$at['y'], 1, 1, 0, null);
    }
}

/** The 12 bed cells of plot $n (0-3): two rows, the first $ready columns are ready: [[x, y, ready], ...], ready ones first. */
function g5_bed_cells(int $n, int $ready): array
{
    $out = [];
    foreach ([true, false] as $r) for ($y = 3; $y <= 4; $y++) for ($x = 0; $x < G5_CELLS; $x++) if (($x < $ready) === $r) $out[] = [$n * G5_CELLS + $x, $y, $r];
    return $out;
}

/** Lay one bed: an old row moved here, or a new one. */
function g5_lay_bed(int $plotId, int $uid, int $x, int $y, bool $ready, int $rowId = 0): void
{
    $row = ['x' => $x, 'y' => $y, 'yx' => $x, 'yy' => $y, 'tilled' => $ready ? 1 : 0, 'method' => $ready ? 'till' : 'rubble', 'fertility' => G5_NEW_SOIL, 'soil_life' => G5_NEW_SOIL,
        'moisture' => 0, 'checkpoint' => 0, 'neglect_hours' => 0, 'soil_quality' => 0];
    if (!$rowId) { db_insert('plot_tiles', $row + ['plot_id' => $plotId, 'user_id' => $uid]); return; }
    q('UPDATE plot_tiles SET ' . implode(' = ?, ', array_keys($row)) . ' = ? WHERE id = ?', [...array_values($row), $rowId]);
}

/** Decor cards in the satchel, and the recipe pages that quote them, say what the piece does under these rules. */
function g5_decor_words(): void
{
    $words = ['Place it in your yard with the yard designer.' => 'Put it in your garden with Build.'];
    foreach (G5_BONUS_WORDS as $k => $new) $words[YARD_BONUSES[$k][3]] = $new;
    foreach ($words as $old => $new) {
        q("UPDATE items SET description = REPLACE(description, ?, ?) WHERE category = 'decor'", [$old, $new]);
        q("UPDATE encyclopedia_entries SET body = REPLACE(body, ?, ?) WHERE unlock_key LIKE 'recipe:%'", [$old, $new]);
    }
}

/** Once after every new version: the goods of the garden say what they do now. */
function rwh_boot__garden5(mixed $v): mixed
{
    if (setting('goods5_v') === APP_VERSION || setting('world5_done') !== '1') return $v;
    require_once __DIR__ . '/goods5.php';
    goods5_finish();
    g5_boot();
    g5_decor_words();
    set_setting('goods5_v', APP_VERSION);
    setting('__reload__');
    return $v;
}

/** Make a garden fit these rules and open the plots its lamps have earned. Returns the good news, if any. */
function g5_ready(int $plotId, int $uid): array
{
    g5_boot();
    $plot = q_one('SELECT * FROM plots WHERE id = ?', [$plotId]);
    if (!$plot) return [];
    if (!g5_is_set($plot)) {
        rw_hook('garden_create', $plotId, $uid);
        $plot = q_one('SELECT * FROM plots WHERE id = ?', [$plotId]);
        if (!g5_is_set($plot)) return [];
    }
    $news = [];
    foreach (G5_PLOT_LAMPS as $code => $n) {
        if (!mend_lamp_lit($uid, $code)) break;
        if ((int)$plot['width'] >= $n * G5_CELLS) continue;
        $won = db_tx(function () use ($plotId, $uid, $n): bool {
            if (q('UPDATE plots SET width = ? WHERE id = ? AND width = ?', [$n * G5_CELLS, $plotId, ($n - 1) * G5_CELLS])->rowCount() !== 1) return false;
            foreach (g5_bed_cells($n - 1, 2) as [$x, $y, $ready]) g5_lay_bed($plotId, $uid, $x, $y, $ready);
            return true;
        });
        $plot['width'] = $n * G5_CELLS;
        if ($won) $news[] = 'The ' . G5_LAMP_NAMES[$code] . '’s lamp is lit, and it shines on a new plot. There is room for something nice.';
    }
    g5_stand_up($plotId);
    g5_lamp_posts($plotId, $uid);
    if ($news) g5_forget();
    return $news;
}

/** Buildings without a place (built by an older form, or mended elsewhere) get the first free spot. */
function g5_stand_up(int $plotId): void
{
    $have = q("SELECT ref, x, id FROM garden_objects WHERE plot_id = ? AND kind = 'building'", [$plotId])->fetchAll();
    $placed = array_column(array_filter($have, fn($o) => (int)$o['x'] >= 0), 'ref');
    $built = q('SELECT building FROM garden_buildings WHERE plot_id = ?', [$plotId])->fetchAll(PDO::FETCH_COLUMN);
    foreach (array_diff($built, $placed) as $key) {
        [$w, $h] = g5_footprint((string)$key);
        g5_forget();
        if (!$at = g5_free_spot(g5_garden($plotId), $w, $h)) continue;
        foreach ($have as $o) if ($o['ref'] === $key) q('DELETE FROM garden_objects WHERE id = ?', [$o['id']]);
        g5_insert_obj($plotId, 'building', (string)$key, null, $at[0], $at[1], $w, $h, 0, null);
    }
}

/** Free clears still to come: the first pair, and 2 for the Maizehollow and Rainroot lamps each. */
function g5_free_clears(array $plot, int $uid): int
{
    $n = 1;
    foreach (G5_CLEAR_LAMPS as $code => $more) if (mend_lamp_lit($uid, $code)) $n += $more;
    return max(0, $n - ((int)$plot['bed_adds'] - (int)$plot['yard_xw']));
}

/** What the next pair costs: [Petals, planks]. */
function g5_clear_cost(array $plot, int $uid): array
{
    if (g5_free_clears($plot, $uid) > 0) return [0, 0];
    $m = G5_CLEAR_COST[2] ** (int)$plot['yard_xw'];
    return [(int)round(G5_CLEAR_COST[0] * $m), (int)round(G5_CLEAR_COST[1] * $m)];
}

/** Clear a pair of rubble beds. One tapped bed takes the nearest other with it. Returns lines [t, text]. */
function g5_do_clear(int $uid, int $plotId, array $sq): array
{
    $g = g5_garden($plotId);
    $rubble = array_filter($g['beds'], fn($t) => $t['method'] === 'rubble');
    if (!$rubble) throw new UserError('Every bed here is clear.');
    $pick = array_slice(array_values(array_unique($sq)), 0, 2);
    foreach ($pick as $k) if (!isset($rubble[$k])) throw new UserError('There is no rubble there.');
    $first = $rubble[$pick[0] ?? array_key_first($rubble)];
    $rest = array_diff_key($rubble, [$first['x'] . '-' . $first['y'] => 1]);
    uasort($rest, fn($a, $b) => abs($a['x'] - $first['x']) + abs($a['y'] - $first['y']) <=> abs($b['x'] - $first['x']) + abs($b['y'] - $first['y']));
    $second = isset($pick[1]) ? $rubble[$pick[1]] : (reset($rest) ?: null);
    $ids = array_values(array_unique(array_filter([(int)$first['id'], (int)($second['id'] ?? 0)])));
    [$petals, $planks] = g5_clear_cost($g['plot'], $uid);
    $free = $petals === 0;
    $energy = max(0, G5_CLEAR_ENERGY - min(2, $g['lv']['tool_shed'] ?? 0));
    if (tour_action_is_free($uid, 'clear')) $energy = 0;
    $n = (int)$g['plot']['bed_adds'] + 1;
    db_tx(function () use ($uid, $plotId, $ids, $petals, $planks, $free, $energy, $n): void {
        if (q('UPDATE plots SET bed_adds = ?, yard_xw = yard_xw + ? WHERE id = ? AND bed_adds = ?', [$n, $free ? 0 : 1, $plotId, $n - 1])->rowCount() !== 1) throw new UserError('That was just cleared.');
        if ($petals && !take_petals($uid, $petals, 'garden')) throw new UserError('Clearing two beds takes ' . money($petals) . ' and ' . $planks . ' Timber Plank' . ($planks === 1 ? '' : 's') . '.');
        if ($planks && !give_item($uid, (int)item_id_by_slug('timber-plank'), -$planks)) throw new UserError('You need ' . $planks . ' Timber Plank' . ($planks === 1 ? '' : 's') . ' for that.');
        if ($energy && !spend_energy($uid, $energy)) throw new UserError('You’re too tired to lift stones. Eat or sleep first.');
        foreach ($ids as $id) q("UPDATE plot_tiles SET tilled = 1, method = 'till' WHERE id = ? AND method = 'rubble'", [$id]);
    });
    $out = [['ok', ($free ? 'Burdock lends a hand. ' : '') . (count($ids) === 2 ? 'Two beds are' : 'A bed is') . ' clear and ready to plant.']];
    if ($line = g5_open_seeds($uid, G5_CLEAR_OPENS[$n] ?? [])) $out[] = ['new', $line];
    tour_event($uid, 'clear');
    return $out;
}

/** Seeds that turn up under the rubble: from now on Twigg sells them. */
function g5_open_seeds(int $uid, array $slugs): string
{
    require_once __DIR__ . '/seed_ladder.php';
    $names = [];
    foreach ($slugs as $s) {
        if (!$it = q_one('SELECT id, name FROM items WHERE slug = ?', [$s])) continue;
        seed_ladder_item_latch($uid, (int)$it['id'], 'clear');
        $names[] = $it['name'];
    }
    return $names ? 'Under the stones: ' . implode(' and ', $names) . ', still good. Twigg sells them now.' : '';
}

// ======================= Tending =======================

/** Bed rows for a list of "x-y", in that order; [] = every bed. */
function g5_pick_beds(array $g, array $sq): array
{
    return $sq ? array_intersect_key(array_replace(array_flip(array_intersect($sq, array_keys($g['beds']))), $g['beds']), array_flip($sq)) : $g['beds'];
}

/** A growing bed's plants row, null when nothing grows there. */
function g5_bed_plant(array $g, array $t): ?array
{
    return $t['plant_id'] ? ($g['crops'][(int)$t['plant_id']] ?? g5_plant((int)$t['plant_id'])) : null;
}

/** Put a crop in an empty bed. $day = the first day it grows. False when the bed was taken meanwhile. */
function g5_sow(array $t, array $p, int $day, bool $sapling = false): bool
{
    $g = g5_garden((int)$t['plot_id']);
    $date = hollow_date_add(hollow_season_epoch(), $day);
    $wet = tour_waiting_for((int)$t['user_id'], 'plant') ? null : gclock_plot_day((int)$t['plot_id']);   // a seed goes in with a splash; the first beds of all stay dry, to learn the can on
    $off = plant_season_state($p, $date, g5_plot_building($g, (int)$t['x'], 'greenhouse') > 0) === 'off' ? 1 : 0;
    $head = $sapling ? intdiv((int)$p['grow_minutes'] * 60 * (int)setting('sapling_head_start'), 100) : 0;
    $ok = q('UPDATE plot_tiles SET plant_id = ?, planted_at = ?, growth_seconds = ?, growth_updated_at = ?, owed_days = 0, grow_day = ?, checkpoint = ?, moisture = 0, harvests = 0, nipped = 0, bonus_yield = 0,
             water_day = COALESCE(?, water_day), pest = NULL, pest_at = NULL, pest_check = ? WHERE id = ? AND plant_id IS NULL AND tilled = 1',
        [$p['id'], gclock_maint_now((int)$t['plot_id']), $head, now(), $day, $off, $wet, $date, $t['id']])->rowCount() === 1;
    if ($ok) pcrew_remember((int)$t['id'], (int)$p['id']);
    g5_forget();
    return $ok;
}

/** Plant a stroke: [["x-y", seed item id], ...]. Lines [t, text]. Plants as many as there are seeds. It costs no energy: one tap at a time and one long stroke are the same. */
function g5_do_plant(int $uid, int $plotId, array $pairs): array
{
    $g = g5_garden($plotId);
    $day = gclock_plot_day($plotId);
    $seed = $todo = $left = [];
    $why = '';
    foreach ($pairs as [$k, $item]) {
        $item = (int)$item;
        $t = $g['beds'][$k] ?? null;
        if (!$t) { $why = 'There is no bed there.'; continue; }
        if (!(int)$t['tilled']) { $why = 'That bed is still under rubble.'; continue; }
        if ($t['plant_id']) { $why = 'Something is growing there.'; continue; }
        $seed[$item] ??= g5_seed_plant($item) ?? false;
        if (!$seed[$item]) { $why = 'That isn’t something you can plant.'; continue; }
        if (!crop5_open($uid, (string)$seed[$item]['slug'])) { $why = $seed[$item]['name'] . ' is not open yet' . (($l = crop5_unlock_line((string)$seed[$item]['slug'])) !== '' ? ': ' . $l : '') . '.'; continue; }
        $left[$item] ??= (int)q_val('SELECT qty FROM user_items WHERE user_id = ? AND item_id = ?', [$uid, $item]);
        if ($left[$item] < 1) { $why = 'You have no more of that seed.'; continue; }
        $left[$item]--;
        $todo[] = [$t, $item];
    }
    if (!$todo) throw new UserError($why ?: 'Pick a bed first.');
    $done = [];
    db_tx(function () use ($uid, $todo, $seed, $day, &$done): void {
        foreach ($todo as [$t, $item]) {
            $p = $seed[$item];
            if (!give_item($uid, $item, -1) || !g5_sow($t, $p, $day, (int)$p['seed_item_id'] !== $item)) throw new UserError('Something changed there. Try again.');
            $done[(string)$p['name']] = ($done[(string)$p['name']] ?? 0) + 1;
        }
    });
    foreach ($todo as [, $item]) calling_event($uid, 'tend', 'plant', 1, ['kind' => (string)$seed[$item]['kind'], 'plant' => (string)$seed[$item]['slug']]);
    foreach (['till', 'soil', 'plant'] as $step) tour_event($uid, $step);   // nothing to till here: planting settles those steps too
    $out = [['ok', 'Planted ' . g5_list($done) . '.']];
    if ($why !== '' && count($pairs) > count($todo)) $out[] = ['err', $why];
    return $out;
}

/** Crops that are counted without an s: "3 Kale". */
const G5_MASS = '/(^Cut |s$|(Amaranth|Barley|Basil|Buckwheat|Cinnamon|Clover|Corn|Cumin|Daikon|Dill|Edelweiss|[Ff]ruit|Chamomile|Garlic|Ginger|Goldenrod|Heather|Kale|Kava|Lavender|Lemongrass|Maize|Mint|Milkweed|Okra|Oregano|Palm|Balm|Quinoa|Rhubarb|Rice|Rye|Sesame|Sorrel|Spinach|Sugarcane|Taro|Tea|Thyme|Triticale|Tritordeum|Turmeric|Vanilla|Wheat|Coffee|Cacao|Vitae|Valley|Root|Bark|Spice)$)/';

/** The name of a crop for a number of them: 1 Radish, 3 Radishes, 2 Cherries, 3 Kale. */
function g5_many(string $name, int $n = 2): string
{
    if ($n === 1 || preg_match(G5_MASS, $name)) return $name;
    if (preg_match('/[^aeiou]y$/i', $name)) return substr($name, 0, -1) . 'ies';
    return $name . (preg_match('/(ch|sh|x|z|[tg]o)$/i', $name) ? 'es' : 's');
}

/** "3 Radishes and 2 Peas"; the names as they are when $plain ("Seeds back: 3 Radish"). */
function g5_list(array $n, bool $plain = false): string
{
    $bits = array_map(fn($k, $v) => $v . ' ' . ($plain ? $k : g5_many((string)$k, (int)$v)), array_keys($n), $n);
    $last = array_pop($bits);
    return $bits ? implode(', ', $bits) . ' and ' . $last : (string)$last;
}

/** Beds that stand still tonight unless they get water. Cheap: the bed buttons ask on every page. */
function g5_dry_count(int $uid): int
{
    $plotId = g5_on() ? (int)active_plot_id($uid) : 0;
    if ($plotId < 1) return 0;
    $g = g5_garden($plotId);
    return count(array_filter($g['beds'], fn($t) => ($p = g5_bed_plant($g, $t)) && g5_info($t, $p)['thirsty']));
}

/** Water the dry beds among these ([] = all). Returns how many. */
function g5_do_water(int $uid, int $plotId, array $sq): int
{
    $g = g5_garden($plotId);
    $day = gclock_plot_day($plotId);
    $tour = tour_waiting_for($uid, 'water');   // that step can always be done, rain or not
    $n = 0;
    foreach (g5_pick_beds($g, $sq) as $t) {
        $p = g5_bed_plant($g, $t);
        if (!$p || !(g5_info($t, $p)['thirsty'] || ($tour && !g5_info($t, $p)['ready']))) continue;
        $n += q('UPDATE plot_tiles SET water_day = ?, last_watered = ? WHERE id = ? AND (water_day IS NULL OR water_day <= ?)', [$day, now(), $t['id'], $day])->rowCount();
    }
    g5_forget();
    if ($n) { job_event($uid, 'water', '', $n); tour_event($uid, 'water'); }
    return $n;
}

/** Pick the pests off these beds ([] = all). Returns [beds, extra lines]. */
function g5_do_pick(int $uid, int $plotId, array $sq): array
{
    require_once __DIR__ . '/animals140.php';
    $n = 0;
    $more = [];
    foreach (g5_pick_beds(g5_garden($plotId), $sq) as $t) {
        if (empty($t['pest']) || q('UPDATE plot_tiles SET pest = NULL, pest_at = NULL WHERE id = ? AND pest IS NOT NULL', [$t['id']])->rowCount() !== 1) continue;
        $n++;
        if ($l = trim(animals140_on_pest_pick($uid, $plotId, (string)$t['pest']))) $more[] = $l;
    }
    g5_forget();
    return [$n, $more];
}

/** Soil a compost gives. */
function g5_compost_worth(array $item): int
{
    return match ((string)$item['slug']) { 'plain-compost', 'leaf-mould' => 20, 'rich-loam' => 40, default => max(20, min(40, amendment($item)[0])) };
}

/** Feed beds: one compost each, once a sleep. Item 0 = the plainest compost you hold. Lines [t, text]. */
function g5_do_compost(int $uid, int $plotId, array $sq, int $itemId): array
{
    $day = gclock_plot_day($plotId) + 1;
    $it = $itemId ? q_one("SELECT * FROM items WHERE id = ? AND category = 'soil'", [$itemId])
        : q_one("SELECT i.* FROM user_items ui JOIN items i ON i.id = ui.item_id WHERE ui.user_id = ? AND ui.qty > 0 AND i.category = 'soil' ORDER BY i.base_price, i.id LIMIT 1", [$uid]);
    if (!$it) throw new UserError($itemId ? 'That is not a compost.' : 'You have no compost.');
    $n = 0;
    $why = 'There is no bed there.';
    foreach (g5_pick_beds(g5_garden($plotId), $sq) as $t) {
        if (!(int)$t['tilled']) { $why = 'That bed is still under rubble.'; continue; }
        if ((int)$t['neglect_hours'] >= $day) { $why = 'That bed has been fed today.'; continue; }
        if ((int)$t['fertility'] >= 100) { $why = 'That soil is as good as it gets.'; continue; }
        if (!give_item($uid, (int)$it['id'], -1)) { $why = 'You have no more ' . $it['name'] . '.'; break; }
        $f = clamp100((int)$t['fertility'] + g5_compost_worth($it));
        q('UPDATE plot_tiles SET fertility = ?, soil_life = ?, neglect_hours = ? WHERE id = ?', [$f, $f, $day, $t['id']]);
        $n++;
    }
    g5_forget();
    if (!$n) throw new UserError($why);
    tour_event($uid, 'soil');
    return [['ok', $it['name'] . ' on ' . $n . ' bed' . ($n === 1 ? '' : 's') . '. The soil is richer.']];
}

/** Take crops out without a harvest. Returns how many. */
function g5_do_dig(int $plotId, array $sq): int
{
    $n = 0;
    foreach ($sq ? g5_pick_beds(g5_garden($plotId), $sq) : [] as $t) {
        if (!$t['plant_id']) continue;
        g5_empty_bed($t);
        heap_add($plotId);
        $n++;
    }
    g5_forget();
    return $n;
}

/** The bed is empty and stays ready. $soil and $last are kept when given. */
function g5_empty_bed(array $t, ?int $soil = null, ?int $last = null): bool
{
    $soil ??= (int)$t['fertility'];
    return q('UPDATE plot_tiles SET plant_id = NULL, planted_at = NULL, growth_seconds = 0, owed_days = 0, checkpoint = 0, moisture = 0, harvests = 0, nipped = 0, pest = NULL, pest_at = NULL,
              fertility = ?, soil_life = ?, soil_quality = ? WHERE id = ? AND plant_id = ?', [$soil, $soil, $last ?? (int)$t['soil_quality'], $t['id'], $t['plant_id']])->rowCount() === 1;
}

/** Soil change of a harvest: a healer feeds the bed, the same family twice tires it. A plant that stays and is picked again counts as different. */
function g5_soil_change(array $t, array $p): int
{
    $fam = g5_crop($p)['family'];
    if ($fam === 'healer') return G5_HEAL;
    if ((int)$t['harvests'] > 0) return -5;
    $last = (int)$t['soil_quality'] ? g5_plant((int)$t['soil_quality']) : null;
    return $last && g5_crop($last)['family'] === $fam ? -15 : -5;
}

/**
 * Seeds that come back: 1 heart every other time, 2 to 4 hearts one, 5 hearts two. A plant that stays gives them with its first crop only.
 * $sure (the seed temple's lamp and a crop known by heart): one at least, and one more from a plant that gave its $last crop.
 */
function g5_seeds_back(array $t, array $p, bool $sure = false, bool $last = false): int
{
    if ((int)$p['perennial'] && (int)$t['harvests'] > 0) return $sure && $last ? 1 : 0;
    if ($sure && g5_hearts($t) < 2) return 1;
    $h = g5_hearts($t);
    return $h === 5 ? 2 : ($h > 1 ? 1 : (hollow_unit('g5seed|' . $t['id'] . '|' . $t['planted_at']) < 0.5 ? 1 : 0));
}

/**
 * Harvest one ripe bed. $pal = the name of the crew pal who picks it (less XP). $hand = the gnome picks this very bed. Call inside a transaction.
 * Returns ['crop' => slug, 'name' => produce name, 'n' => int, 'why' => [[reason, n]], 'xp' => int, 'seeds' => [name => n], 'news' => [line, ...]].
 */
function g5_harvest_bed(array $u, array $t, array $p, ?string $pal = null, bool $hand = false): array
{
    foreach (['breeding110', 'animals120', 'food_mastery', 'harvest_show', 'contests'] as $f) require_once __DIR__ . '/' . $f . '.php';
    $uid = (int)$u['id'];
    $plotId = (int)$t['plot_id'];
    if (!g5_info($t, $p)['ready']) throw new UserError('Not ready yet.');
    $why = g5_yield($t, $hand);
    $n = (int)array_sum(array_column($why, 1));
    $crop = g5_crop($p);
    $again = (int)$t['harvests'] > 0;
    $soil = clamp100((int)$t['fertility'] + g5_soil_change($t, $p));
    $age = intdiv(max(0, gclock_plot_now($plotId) - ts($t['planted_at'])), 86400);
    $stays = (int)$p['perennial'] && $p['kind'] !== 'cover' && $age < g5_life($t);
    if ($stays) {
        $won = q('UPDATE plot_tiles SET growth_seconds = 0, owed_days = 0, moisture = 0, checkpoint = 0, harvests = harvests + 1, pest = NULL, pest_at = NULL, fertility = ?, soil_life = ?, soil_quality = ?
                  WHERE id = ? AND plant_id = ? AND harvests = ?', [$soil, $soil, $p['id'], $t['id'], $p['id'], (int)$t['harvests']])->rowCount() === 1;
    } else $won = g5_empty_bed($t, $soil, (int)$p['id']);
    if (!$won) throw new UserError('That was just picked.');
    if (g5_is_gold($t)) g5_day_done($plotId, 'gold');
    $news = [];
    $ctx = ['kind' => (string)$p['kind'], 'plant' => (string)$p['slug']];
    if (!$stays && (int)$p['perennial'] && $p['kind'] !== 'cover') $news[] = 'The ' . $p['name'] . ' has given its last. The bed is free again.';
    $name = (string)$p['name'];
    if ($n > 0) {
        $item = (int)$p['produce_item_id'];
        $name = (string)q_val('SELECT name FROM items WHERE id = ?', [$item]);
        fair_record($u, $t, $p);
        give_item($uid, $item, $n);
        if ($pal !== null) hv_note_add('pal', $p, $item, $n, $pal);   // shown on waking; what the gnome picks shows in the garden at once
        $news[] = food_mastery_up_line($name, food_mastery_add($uid, $item, 'grown', $n));
        market_note_harvest($u, $t, $p, $n);
        job_event($uid, 'harvest', (string)$p['slug'], $n, $ctx + ['bedgrade' => -1, 'helper' => $pal !== null]);
        $news[] = (string)show_measure($uid, $t, $p, $u);
        $news[] = heap_add($plotId);
    }
    $seeds = [];
    if ($s = g5_seeds_back($t, $p, mend_lamp_lit($uid, G5_SEED_LAMP) && breeding110_mastered($uid, (int)$p['id']), !$stays)) {
        $seedItem = breeding110_seed_item($p);
        give_item($uid, $seedItem, $s);
        $seeds[(string)q_val('SELECT name FROM items WHERE id = ?', [$seedItem])] = $s;
        calling_event($uid, 'seed_saved', (string)$p['slug'], $s, ['kind' => (string)$p['kind'], 'helper' => $pal !== null]);
    }
    if (g5_learn($u, $p)) $news[] = 'You know ' . $p['name'] . ' by heart now.';
    $news = [...$news, ...breeding110_on_harvest($u, $t, $p), ...animals120_on_harvest($u, $p)];
    $xp = (int)round((G5_XP[min(6, $crop['sleeps'])] ?? 15) * ($again ? G5_REGROW_XP : 100) / 100 * ($pal !== null ? (int)setting('helper_xp_percent') : 100) / 100);
    [$xp, $lvl] = add_action_xp($uid, $xp, 'Harvesting', (int)$u['level']);
    if ($gl = add_garden_xp($plotId, (int)$p['xp_per_harvest'], mark_ctx_crop($p))) $news[] = 'Your garden is level ' . $gl . ' now.';
    if ($lvl) $news[] = 'You are level ' . $lvl . ' now!';
    $news = [...$news, ...almanac_after_harvest($uid, (int)$p['id'])];
    g5_forget();
    return ['crop' => (string)$p['slug'], 'name' => $name, 'n' => $n, 'why' => $why, 'xp' => $xp, 'seeds' => $seeds, 'news' => array_values(array_filter($news))];
}

/** What a harvest teaches; true when it was the last bit. */
function g5_learn(array $u, array $p): bool
{
    $uid = (int)$u['id'];
    $was = q_val('SELECT knowledge FROM user_plant_knowledge WHERE user_id = ? AND plant_id = ?', [$uid, $p['id']]);
    $has = is_numeric($was);
    $gain = (int)$p['knowledge_per_harvest'] * (1 + 0.08 * eff_mod($u, 'lore')) * (1 + calling_perk($u, 'knowledge_pct') / 100);
    $now = min((int)$p['knowledge_max'], (int)$was + max(1, (int)round($gain)));
    if ($has) q('UPDATE user_plant_knowledge SET knowledge = ? WHERE user_id = ? AND plant_id = ?', [$now, $uid, $p['id']]);
    else db_insert('user_plant_knowledge', ['user_id' => $uid, 'plant_id' => $p['id'], 'knowledge' => $now]);
    return (int)$was < (int)$p['knowledge_max'] && $now >= (int)$p['knowledge_max'];
}

/** Harvest the ripe beds among these ([] = all), by hand or as part of the round. Returns [harvest rows, lines [t, text], ["x-y" => plant id]]. */
function g5_do_harvest(int $uid, int $plotId, array $sq, bool $hand = true): array
{
    $rows = $news = $got = $seeds = $was = [];
    $xp = 0;
    foreach (g5_pick_beds(g5_garden($plotId), $sq) as $k => $t) {
        $p = $t['plant_id'] ? g5_plant((int)$t['plant_id']) : null;
        if (!$p || !g5_info($t, $p)['ready']) continue;
        $u = q_one('SELECT * FROM users WHERE id = ?', [$uid]);
        $r = db_tx(fn() => g5_harvest_bed($u, $t, $p, null, $hand));
        $rows[] = ['crop' => $r['crop'], 'n' => $r['n'], 'why' => $r['why'], 'xp' => $r['xp']];
        if ($r['n']) $got[$r['name']] = ($got[$r['name']] ?? 0) + $r['n'];
        foreach ($r['seeds'] as $s => $c) $seeds[$s = (string)preg_replace('/ Seeds?$/', '', $s)] = ($seeds[$s] ?? 0) + $c;
        foreach ($r['news'] as $l) $news[$l] = ['new', $l];
        $was[$k] = (int)$p['id'];
        $xp += $r['xp'];
    }
    if (!$rows) return [[], [], []];
    calling_event($uid, 'tend', 'harvest', count($rows), []);
    tour_event($uid, 'harvest');
    $line = $got ? 'You picked ' . g5_list($got) . '.' : 'You dug the clover in. The soil is glad of it.';
    return [$rows, [['ok', $line . ($seeds ? ' Seeds back: ' . g5_list($seeds, true) . '.' : '') . ' +' . $xp . ' XP'], ...array_values($news)], $was];
}

/** The seeds you hold for what stood last on the empty beds, as a planting stroke. */
function g5_same_again(int $uid, int $plotId): array
{
    $out = $left = [];
    foreach (g5_garden($plotId)['beds'] as $k => $t) {
        if ($t['plant_id'] || !(int)$t['tilled'] || !($p = g5_plant((int)$t['soil_quality'])) || !($id = garden_held_seed_for_plant($uid, $p))) continue;
        $left[$id] ??= (int)q_val('SELECT qty FROM user_items WHERE user_id = ? AND item_id = ?', [$uid, $id]);
        if ($left[$id]-- > 0) $out[] = [$k, $id];
    }
    return $out;
}

/** Soil hearts a planting stroke [["x-y", seed item id], ...] costs once it is harvested, all beds together; less than 0 = the soil gains. */
function g5_heart_cost(int $plotId, array $pairs): int
{
    $beds = g5_garden($plotId)['beds'];
    $soil = 0;
    foreach ($pairs as [$k, $item]) $soil -= g5_soil_change($beds[$k], g5_seed_plant((int)$item));
    return (int)round($soil / 20);
}

/** Good neighbours in the whole garden once this stroke is planted. */
function g5_link_count(int $plotId, array $pairs): int
{
    $g = g5_garden($plotId);
    foreach ($pairs as [$k, $item]) $g['beds'][$k]['plant_id'] = (int)g5_seed_plant((int)$item)['id'];
    $n = 0;
    foreach ($g['beds'] as $t) if ($t['plant_id']) $n += count(g5_links_in($g, (int)$t['x'], (int)$t['y'], g5_plant((int)$t['plant_id'])));
    return $n;
}

/**
 * "Turn the beds" as a planting stroke: the seeds of g5_same_again(), changed about so that no bed grows its last family again (as few as can be, when one family
 * has more than half the beds), and then so that neighbours help each other most. [] when there is nothing to turn.
 */
function g5_turn_beds(int $uid, int $plotId): array
{
    $same = g5_same_again($uid, $plotId);
    $n = count($same);
    $g = g5_garden($plotId);
    $fam = fn(array $p): string => g5_crop($p)['family'];
    $rows = [];   // [cell, family it grew last, seed item, plant of the seed]
    foreach ($same as [$k, $item]) $rows[] = [$k, $fam(g5_plant((int)$g['beds'][$k]['soil_quality'])), $item, g5_seed_plant($item)];
    usort($rows, fn($a, $b) => [$a[1], $a[2], $a[0]] <=> [$b[1], $b[2], $b[0]]);
    $most = $n ? max(array_count_values(array_column($rows, 1))) : 0;
    if ($most === $n) return [];   // one family only
    // sorted by family, every seed moves on by the size of the largest one: no bed meets its own family unless that one fills more than half
    $sown = [];
    foreach ($rows as $i => [$k, $last]) $sown[] = [$k, $last, $rows[($i + $most) % $n][2], $rows[($i + $most) % $n][3]];
    return array_map(fn($r) => [$r[0], $r[2]], g5_best_links($g, $sown, $fam));
}

/** Change seeds about while that wins a good neighbour and brings no family back to its bed. $sown = [[cell, last family, item, plant], ...]. */
function g5_best_links(array $g, array $sown, callable $fam): array
{
    foreach ($sown as [$k, , , $p]) $g['beds'][$k]['plant_id'] = (int)$p['id'];
    $near = function (array $cells) use (&$g): int {   // links given and taken around these cells
        $set = [];
        foreach ($cells as $c) {
            [$x, $y] = array_map('intval', explode('-', $c));
            $set[$c] = true;
            foreach (g5_round_cells($x, $y, G5_ROUND) as $k => $_) $set[$k] = true;
        }
        $n = 0;
        foreach ($set as $k => $_) if ($id = (int)($g['beds'][$k]['plant_id'] ?? 0)) $n += count(g5_links_in($g, (int)$g['beds'][$k]['x'], (int)$g['beds'][$k]['y'], g5_plant($id)));
        return $n;
    };
    for ($pass = 0, $won = true; $won && $pass < 3; $pass++) {
        $won = false;
        foreach ($sown as $i => $_) for ($j = $i + 1; $j < count($sown); $j++) {
            [$a, $la, , $pa] = $sown[$i];
            [$b, $lb, , $pb] = $sown[$j];
            if ($pa['id'] === $pb['id'] || (int)($fam($pb) === $la) + (int)($fam($pa) === $lb) > (int)($fam($pa) === $la) + (int)($fam($pb) === $lb)) continue;
            $was = $near([$a, $b]);
            [$g['beds'][$a]['plant_id'], $g['beds'][$b]['plant_id']] = [(int)$pb['id'], (int)$pa['id']];
            if ($near([$a, $b]) > $was) {
                [$sown[$i], $sown[$j]] = [[$a, $la, $sown[$j][2], $pb], [$b, $lb, $sown[$i][2], $pa]];
                $won = true;
            } else [$g['beds'][$a]['plant_id'], $g['beds'][$b]['plant_id']] = [(int)$pa['id'], (int)$pb['id']];
        }
    }
    return $sown;
}

/**
 * What the page may offer for the empty beds: ['same' => ['hearts' => soil hearts it will cost], 'turn' => ['links' => good neighbours more (or less) than the same again, 'hearts' => its own price]].
 * No 'turn' when one family is all there is; null when there is nothing to put back.
 */
function g5_replant_offer(int $uid, int $plotId): ?array
{
    if (!$same = g5_same_again($uid, $plotId)) return null;
    $out = ['same' => ['hearts' => max(0, g5_heart_cost($plotId, $same))]];
    if ($turn = g5_turn_beds($uid, $plotId)) $out['turn'] = ['links' => g5_link_count($plotId, $turn) - g5_link_count($plotId, $same), 'hearts' => max(0, g5_heart_cost($plotId, $turn))];
    return $out;
}

// ======================= Garden life: charm, the visitor, the golden one, village flags =======================

/** The five flowers of charm: [[key, what it asks, have, need], ...]. A flower is open when have >= need. */
function g5_charm(int $plotId): array
{
    $g = g5_garden($plotId);
    $decor = $cells = [];
    $water = isset($g['lv']['rain_barrel']) || isset($g['lv']['frog_pond']);
    $light = false;
    foreach ($g['objs'] as $o) {
        $look = (string)$o['look'];
        $line = ['path' => 'path', 'fence' => 'fence', 'hedge' => 'fence'][$o['type']] ?? '';
        if ($o['kind'] === 'decor' && !in_array($o['type'], ['path', 'fence'], true)) $decor[$look] = true;   // those count by their length
        if ($line !== '') for ($i = 0; $i < (int)$o['w']; $i++) for ($j = 0; $j < (int)$o['h']; $j++) $cells[$line][((int)$o['x'] + $i) . '-' . ((int)$o['y'] + $j)] = true;
        if ($look === 'well' || preg_match('/well$|pond$|fountain|cascade/', $look)) $water = true;
        if ($o['type'] === 'light' || $look === 'lantern-tree' || str_starts_with($look, 'lamp-')) $light = true;
    }
    $flowers = [];
    foreach ($g['beds'] as $t) if ($t['plant_id'] && ($p = g5_bed_plant($g, $t))['kind'] === 'flower') $flowers[(int)$p['id']] = true;
    return [
        ['decor', '5 different decorations', count($decor), 5],
        ['line', 'a path or a fence, 4 long', max([0, ...array_map('g5_longest', array_values($cells))]), 4],
        ['flowers', '3 kinds of flower growing', count($flowers), 3],
        ['water', 'a well, a pond or a rain barrel', (int)$water, 1],
        ['light', 'a light for the dark', (int)$light, 1],
    ];
}

/** The most of these cells (["x-y" => true, ...]) that touch side by side. */
function g5_longest(array $cells): int
{
    $best = 0;
    while ($cells) {
        $todo = [array_key_first($cells)];
        $n = 0;
        while ($todo) {
            $k = array_pop($todo);
            if (!isset($cells[$k])) continue;
            unset($cells[$k]);
            $n++;
            [$x, $y] = array_map('intval', explode('-', $k));
            foreach (G5_SIDES as [$dx, $dy]) $todo[] = ($x + $dx) . '-' . ($y + $dy);
        }
        $best = max($best, $n);
    }
    return $best;
}

/** Flowers open, 0 to 5. */
function g5_flowers(int $plotId): int
{
    return count(array_filter(g5_charm($plotId), fn($f) => $f[2] >= $f[3]));
}

function g5_date(int $day): string
{
    return hollow_date_add(hollow_season_epoch(), $day);
}

/** This morning's row of a kind ('friend' or 'gold'), [] when the morning has not been settled. */
function g5_day_row(int $plotId, string $kind): array
{
    $memo = &g5_memo();
    $day = gclock_plot_day($plotId);
    return $memo[$kind . $plotId . '|' . $day] ??= q_one('SELECT * FROM garden_visitors WHERE plot_id = ? AND kind = ? AND day = ?', [$plotId, $kind, g5_date($day)]) ?: [];
}

/** Mark this morning's row as done. False when it was already. */
function g5_day_done(int $plotId, string $kind): bool
{
    $ok = q('UPDATE garden_visitors SET traded = 1 WHERE plot_id = ? AND kind = ? AND day = ? AND traded = 0', [$plotId, $kind, g5_date(gclock_plot_day($plotId))])->rowCount() === 1;
    g5_forget();
    return $ok;
}

/** Write a morning's row; the first one stands. */
function g5_day_set(int $plotId, string $kind, string $date, int $n): void
{
    try { db_insert('garden_visitors', ['plot_id' => $plotId, 'kind' => $kind, 'day' => $date, 'scraps' => $n]); } catch (PDOException) { /* another request was first */ }
}

/** Once a morning, after the beds have grown: which bed glows, and who stands at the fence. */
function g5_dawn(int $plotId, int $day): void
{
    $date = g5_date($day);
    $have = q("SELECT kind FROM garden_visitors WHERE plot_id = ? AND day = ? AND kind IN ('gold', 'friend')", [$plotId, $date])->fetchAll(PDO::FETCH_COLUMN);
    if (count($have) >= 2) return;
    $g = g5_garden($plotId);
    if (!in_array('gold', $have, true)) {
        $ripe = array_values(array_filter($g['beds'], fn($t) => ($p = g5_bed_plant($g, $t)) && $p['produce_item_id'] && g5_info($t, $p)['ready']));
        $bed = count($ripe) >= G5_GOLD_MIN ? (int)$ripe[(int)floor(hollow_unit('g5gold|' . $plotId . '|' . $day) * count($ripe))]['id'] : 0;
        g5_day_set($plotId, 'gold', $date, $bed);
    }
    if (!in_array('friend', $have, true)) {
        $come = hollow_unit('g5friend|' . $plotId . '|' . $day) * 100 < G5_FRIEND_PCT * g5_flowers($plotId);
        g5_day_set($plotId, 'friend', $date, $come ? g5_who_comes((int)$g['plot']['user_id'], $plotId, $day) : 0);
    }
    q("DELETE FROM garden_visitors WHERE plot_id = ? AND kind = 'gold' AND day < ?", [$plotId, g5_date($day - 3)]);
    g5_forget();
}

/** The visitor of a morning as the day's row keeps it: 1-3 for G5_FENCE, 1000 + id for a creature you have calmed. Never the same one twice running if there is another. */
function g5_who_comes(int $uid, int $plotId, int $day): int
{
    if (setting('animals_on') === '0') return 0;
    $who = [];
    foreach (array_keys(G5_FENCE) as $i => $slug) if (setting($slug . '_on') !== '0' && ($slug !== 'percy' || g5_percy_seeds($uid))) $who[] = $i + 1;
    $calm = [];
    if (rw_fn('pfd_grants')) foreach (array_keys(pfd_grants($uid)) as $k) if (str_starts_with((string)$k, 'calm:')) $calm[] = substr((string)$k, 5);
    if ($calm) {
        $ids = q("SELECT id FROM creatures WHERE active = 1 AND size <> 'boss' AND slug IN (" . implode(',', array_fill(0, count($calm), '?')) . ') ORDER BY id', $calm)->fetchAll(PDO::FETCH_COLUMN);
        if ($ids) $who[] = 1000 + (int)$ids[(int)floor(hollow_unit('g5calm|' . $plotId . '|' . $day) * count($ids))];
    }
    $last = (int)q_val("SELECT scraps FROM garden_visitors WHERE plot_id = ? AND kind = 'friend' AND scraps > 0 ORDER BY day DESC LIMIT 1", [$plotId]);
    $who = array_values(array_diff($who, [$last])) ?: $who;
    return $who ? $who[(int)floor(hollow_unit('g5who|' . $plotId . '|' . $day) * count($who))] : 0;
}

/**
 * Who stands at the fence this morning, or null: ['slug', 'name', 'img' => path, 'line', 'kind' => fence | calm, 'done' => traded or thanked already,
 *  'want' => null or ['kind' => scraps | seeds, 'n' => for one trade, 'max' => most it takes]].
 */
function g5_friend(int $uid, int $plotId): ?array
{
    $row = g5_day_row($plotId, 'friend');
    $n = (int)($row['scraps'] ?? 0);
    if ($n < 1) return null;
    if ($n > 1000) {
        require_once __DIR__ . '/items.php';
        $c = q_one('SELECT slug, name FROM creatures WHERE id = ?', [$n - 1000]);
        return $c ? ['slug' => (string)$c['slug'], 'name' => (string)$c['name'], 'img' => creature_image((string)$c['slug'], true), 'line' => 'The ' . $c['name'] . ' came by to say hello.', 'kind' => 'calm',
            'done' => (int)$row['traded'] === 1, 'want' => null] : null;
    }
    $slug = array_keys(G5_FENCE)[$n - 1] ?? '';
    if ($slug === '') return null;
    [$name, $img, $line] = G5_FENCE[$slug];
    $want = match ($slug) {
        'biddy' => ['kind' => 'scraps', 'n' => max(1, (int)setting('biddy_scraps_per_egg')), 'max' => max(1, (int)setting('biddy_max_scraps'))],
        'clementine' => ['kind' => 'scraps', 'n' => max(1, (int)setting('clementine_scraps_per_milk')), 'max' => max(1, (int)setting('clementine_max_scraps'))],
        'percy' => ['kind' => 'seeds', 'n' => max(1, (int)setting('percy_seeds')), 'max' => max(1, (int)setting('percy_seeds'))],
    };
    $done = (bool)q_val('SELECT 1 FROM garden_visitors WHERE plot_id = ? AND kind = ? AND day = ? AND traded = 1', [$plotId, $slug, hollow_today()]);
    return ['slug' => $slug, 'name' => $name, 'img' => $img, 'line' => $line, 'kind' => 'fence', 'done' => $done, 'want' => $want];
}

/** Is this one of G5_FENCE here today? (biddy_here(), neighbour120_here()) */
function g5_friend_is(int $plotId, string $slug): bool
{
    return (int)(g5_day_row($plotId, 'friend')['scraps'] ?? 0) === array_search($slug, array_keys(G5_FENCE), true) + 1;
}

/** Seeds Percy can bring: open crops of the regions that you hold no seed of. Rows id, name, seed_item_id. */
function g5_percy_seeds(int $uid): array
{
    $held = array_flip(q('SELECT item_id FROM user_items WHERE user_id = ? AND qty > 0', [$uid])->fetchAll(PDO::FETCH_COLUMN));
    $out = [];
    foreach (q("SELECT id, slug, name, seed_item_id FROM plants WHERE common = 0 AND kind NOT IN ('flower', 'cover') AND seed_item_id IS NOT NULL ORDER BY id")->fetchAll() as $p)
        if (!isset($held[$p['seed_item_id']]) && ($c = crop5((string)$p['slug'])) && $c['home'] !== 'ALL' && crop5_open($uid, (string)$p['slug'])) $out[] = $p;
    return $out;
}

/** The find a calmed creature leaves, once: a common one of its own land. The line, '' when there is none (left). */
function g5_friend_find(int $uid, int $plotId): string
{
    $f = g5_friend($uid, $plotId);
    if (!$f || $f['kind'] !== 'calm' || $f['done']) return '';
    $lands = array_map('trim', explode(',', (string)q_val('SELECT landscapes FROM creatures WHERE slug = ?', [$f['slug']])));
    $finds = array_values(array_filter(q("SELECT g.item_id, g.landscapes, i.name FROM gatherables g JOIN items i ON i.id = g.item_id WHERE g.active = 1 AND g.rarity = 'common' ORDER BY g.id")->fetchAll(),
        fn($r) => in_array('any', $lands, true) || $r['landscapes'] === 'any' || array_intersect($lands, array_map('trim', explode(',', (string)$r['landscapes'])))));
    if (!$finds) return '';
    $it = $finds[(int)floor(hollow_unit('g5find|' . $plotId . '|' . gclock_plot_day($plotId)) * count($finds))];
    $won = db_tx(function () use ($uid, $plotId, $it): bool {
        if (!g5_day_done($plotId, 'friend')) return false;
        give_item($uid, (int)$it['item_id'], 1);
        return true;
    });
    return $won ? 'The ' . $f['name'] . ' left you something from its walk: ' . $it['name'] . '.' : '';
}

/** Trade with the visitor, or thank it. $give = Food Scraps (0 = as many as it takes), or the seed item for Percy. Lines [t, text]. */
function g5_do_friend(int $uid, int $plotId, int $give): array
{
    $f = g5_friend($uid, $plotId);
    if (!$f) throw new UserError('Nobody is at the fence now.');
    if ($f['kind'] === 'calm') return [['ok', g5_friend_find($uid, $plotId) ?: 'The ' . $f['name'] . ' is happy where it is.']];
    require_once __DIR__ . '/garden_critters.php';
    $u = q_one('SELECT * FROM users WHERE id = ?', [$uid]);
    if ($f['slug'] === 'percy') {
        if (!$give) throw new UserError('Percy wants ' . $f['want']['n'] . ' seeds of one kind. Pick which.');
        [$ok, $m] = percy_trade($u, $plotId, $give);
    } else {
        $give = $give ?: min($f['want']['max'], (int)q_val("SELECT ui.qty FROM user_items ui JOIN items i ON i.id = ui.item_id WHERE ui.user_id = ? AND i.slug = 'food-scrap'", [$uid]));
        [$ok, $m] = $f['slug'] === 'biddy' ? biddy_trade($u, $plotId, $give) : clementine_trade($u, $plotId, $give);
    }
    if (!$ok) throw new UserError($m);
    return [['ok', $m]];
}

/** The charm part of a reply. 'list' = g5_charm(). */
function g5_charm_row(int $uid, int $plotId): array
{
    return ['flowers' => g5_flowers($plotId), 'friend' => g5_friend($uid, $plotId), 'list' => g5_charm($plotId)];
}

/** Row id of the bed that glows, null when none does (or it is picked). */
function g5_gold_bed(int $plotId): ?int
{
    $r = g5_day_row($plotId, 'gold');
    if (!$r || !(int)$r['scraps'] || (int)$r['traded']) return null;
    foreach (g5_garden($plotId)['beds'] as $t) if ((int)$t['id'] === (int)$r['scraps'] && ($p = g5_bed_plant(g5_garden($plotId), $t)) && g5_info($t, $p)['ready']) return (int)$t['id'];
    return null;
}

/** Is this bed row the golden one? */
function g5_is_gold(array $t): bool
{
    return g5_gold_bed((int)$t['plot_id']) === (int)$t['id'];
}

/** What the villages wait for: produce item id => [slug, name] of the first one whose open Stock or Bring home asks for more of it than you hold. */
function g5_wanted(int $uid): array
{
    $memo = &g5_memo();
    if (isset($memo['wanted'])) return $memo['wanted'];
    $out = [];
    if (!mend_on()) return $memo['wanted'] = $out;
    mend_load();
    foreach (R5 as $code) {
        if (!mend_region_open($uid, $code)) break;
        $places = mend_places_of($code);
        foreach (mend_done_map($uid, array_keys($places)) as $id => $done) {
            $p = mend_place($places[$id]);
            $needs = [];
            foreach (mend_open_keys($done, $p) as $key) $needs = [...$needs, ...match ($key) { 'stock' => mend_stock_needs($uid, $places[$id], $p), 'home' => mend_home($places[$id])['find'], default => [] }];
            foreach ($needs as [$slug, $qty]) {
                $it = q_one('SELECT i.id, COALESCE(ui.qty, 0) AS qty FROM items i LEFT JOIN user_items ui ON ui.item_id = i.id AND ui.user_id = ? WHERE i.slug = ?', [$uid, $slug]);
                if ($it && (int)$it['qty'] < $qty) $out[(int)$it['id']] ??= [(string)$places[$id]['slug'], (string)$places[$id]['name']];
            }
        }
    }
    return $memo['wanted'] = $out;
}

/** The garden's news of this morning, for the Morning card: ['friend' => g5_friend() or null, 'gold' => crop name or '', 'ripe' => beds, 'flowers' => 0-5]. */
function g5_morning_news(int $uid): array
{
    g5_boot();
    $out = ['friend' => null, 'gold' => '', 'ripe' => 0, 'flowers' => 0];
    if (!g5_on() || !$plotId = active_plot_id($uid)) return $out;
    g5_morning($plotId);
    $g = g5_garden($plotId);
    $gold = g5_gold_bed($plotId);
    foreach ($g['beds'] as $t) {
        if (!($p = g5_bed_plant($g, $t)) || !g5_info($t, $p)['ready']) continue;
        $out['ripe']++;
        if ((int)$t['id'] === $gold) $out['gold'] = (string)$p['name'];
    }
    return ['friend' => g5_friend($uid, $plotId), 'flowers' => g5_flowers($plotId)] + $out;
}

// ======================= Placing =======================

/** [w, h] of a building. */
function g5_footprint(string $key, int $rot = 0): array
{
    [$w, $h] = isset(G5_FIXED[$key]) ? [G5_FIXED[$key][2], G5_FIXED[$key][3]] : ($key === 'well' ? [1, 1] : (YARD_FOOT5[$key] ?? [1, 1]));
    return $rot % 180 ? [$h, $w] : [$w, $h];
}

/** May this decor stand on a path? Lights, pots and other small ornaments may. */
function g5_is_small(string $type, int $w, int $h): bool
{
    return $w * $h === 1 && in_array($type, ['light', 'ornament'], true);
}

/** Is there room for a thing of this type at x, y? $skip = the object being moved. */
function g5_fits(array $g, int $x, int $y, int $w, int $h, string $type, int $skip = 0): bool
{
    if ($x < 0 || $y < 0 || $y + $h > G5_CELLS || $x + $w > (int)$g['plot']['width'] || g5_plot_of($x) !== g5_plot_of($x + $w - 1)) return false;
    $small = g5_is_small($type, $w, $h);
    for ($j = 0; $j < $h; $j++) for ($i = 0; $i < $w; $i++) {
        $k = ($x + $i) . '-' . ($y + $j);
        if (isset($g['beds'][$k])) return false;
        foreach ($g['at'][$k] ?? [] as $id) {
            if ($id === $skip) continue;
            $o = $g['objs'][$id];
            if (($small && $o['type'] === 'path') || ($type === 'path' && g5_is_small((string)$o['type'], (int)$o['w'], (int)$o['h']))) continue;
            return false;
        }
    }
    return true;
}

/** The first free spot of the first plot with room. The top row comes last: a tall house there stands behind the garden's name. */
function g5_free_spot(array $g, int $w, int $h, string $type = 'building'): ?array
{
    for ($n = 0; $n * G5_CELLS < (int)$g['plot']['width']; $n++) foreach ([...range(1, G5_CELLS - 1), 0] as $y) for ($x = 0; $x < G5_CELLS; $x++)
        if (g5_fits($g, $n * G5_CELLS + $x, $y, $w, $h, $type)) return [$n * G5_CELLS + $x, $y];
    return null;
}

function g5_insert_obj(int $plotId, string $kind, ?string $ref, ?int $itemId, int $x, int $y, int $w, int $h, int $rot, ?string $shape): int
{
    $id = db_insert('garden_objects', ['plot_id' => $plotId, 'kind' => $kind, 'ref' => $ref, 'item_id' => $itemId, 'x' => $x, 'y' => $y, 'w' => $w, 'h' => $h, 'rot' => $rot, 'shape' => $shape, 'placed_at' => now()]);
    g5_forget();
    return $id;
}

/** The layout before a stroke, for Undo: things and beds by row id, and the game day. */
function g5_snapshot(int $plotId): string
{
    return (string)json_encode(['g5' => gclock_plot_day($plotId),
        'o' => q('SELECT id, kind, ref, item_id, x, y, w, h, rot, shape FROM garden_objects WHERE plot_id = ? ORDER BY id', [$plotId])->fetchAll(PDO::FETCH_NUM),
        'b' => array_map(fn($r) => array_map('intval', $r), q('SELECT id, x, y FROM plot_tiles WHERE plot_id = ? ORDER BY id', [$plotId])->fetchAll(PDO::FETCH_NUM))]);
}

function g5_turn(int $rot): int
{
    return in_array($rot, [90, 180, 270], true) ? $rot : 0;
}

/** Buy a building or the well and set it down; without a spot it takes the first free one. Lines [t, text]. */
function g5_do_build(int $uid, int $plotId, string $key, ?int $x = null, ?int $y = null, int $rot = 0): array
{
    $def = $key === 'well' ? G5_WELL : (BUILDINGS[$key] ?? null);
    if (!$def) throw new UserError('Nobody knows how to build that.');
    $g = g5_garden($plotId);
    [$w, $h] = g5_footprint($key, $rot = g5_turn($rot));
    if ($x === null || $y === null) {
        if (!$at = g5_free_spot($g, $w, $h)) throw new UserError('There is no room for it. Move something first.');
        [$x, $y] = $at;
    } elseif (!g5_fits($g, $x, $y, $w, $h, 'building')) throw new UserError('It does not fit there.');
    db_tx(function () use ($uid, $plotId, $key, $def, $g, $x, $y, $w, $h, $rot): void {
        if ($key === 'well') {
            if (array_filter($g['objs'], fn($o) => $o['ref'] === 'well')) throw new UserError('The well is mended already.');
            if (!take_petals($uid, $def[3], 'garden')) throw new UserError('Mending the well takes ' . money($def[3]) . '.');
        } else {
            [$ok, $m] = build_building_paid(q_one('SELECT * FROM users WHERE id = ?', [$uid]), $plotId, $key);
            if (!$ok) throw new UserError($m);
        }
        g5_insert_obj($plotId, 'building', $key, null, $x, $y, $w, $h, $rot, null);
    });
    return [['ok', $key === 'well' ? 'The well is mended. Beds stay wet for 2 sleeps now.' : 'The ' . $def[0] . ' is up.' . (critter_is_home($key) ? ' Now welcome someone to live there.' : '')]];
}

/** Set down decor or a path from the satchel ($ref = item id or slug). */
function g5_do_decor(int $uid, int $plotId, string $ref, int $x, int $y, int $rot, string $shape): array
{
    $it = ctype_digit($ref) ? q_one('SELECT * FROM items WHERE id = ?', [(int)$ref]) : q_one('SELECT * FROM items WHERE slug = ?', [$ref]);
    $def = $it && $it['category'] === 'decor' ? decor_def($it) : null;
    if (!$def) throw new UserError('That is not something to put in a garden.');
    $rot = g5_turn($rot);
    [$w, $h] = $rot % 180 ? [$def['h'], $def['w']] : [$def['w'], $def['h']];
    if (!g5_fits(g5_garden($plotId), $x, $y, $w, $h, $def['type'])) throw new UserError('It does not fit there.');
    $shape = yard_clean_shape($shape, yard_family(['kind' => 'decor', 'bw' => $def['w'], 'bh' => $def['h'], 'look' => $it['slug'], 'type' => $def['type']]));
    db_tx(function () use ($uid, $plotId, $it, $x, $y, $w, $h, $rot, $shape): void {
        if (!give_item($uid, (int)$it['id'], -1)) throw new UserError('You have no ' . $it['name'] . ' left.');
        g5_insert_obj($plotId, 'decor', null, (int)$it['id'], $x, $y, $w, $h, $rot, $shape);
    });
    return [];
}

/** Move a bed, growing or not. Onto another cleared bed: the two change places. */
function g5_do_move_bed(int $plotId, string $k, int $x, int $y): array
{
    $g = g5_garden($plotId);
    $t = $g['beds'][$k] ?? null;
    if (!$t) throw new UserError('There is no bed there.');
    if ($t['method'] === 'rubble') throw new UserError('That one is stuck under rubble. Clear it first.');
    $other = $g['beds'][$x . '-' . $y] ?? null;
    if ($other && (int)$other['id'] === (int)$t['id']) return [];
    if ($other && $other['method'] === 'rubble') throw new UserError('There is rubble there.');
    if (!$other && !g5_fits($g, $x, $y, 1, 1, 'bed')) throw new UserError('A bed does not fit there.');
    $there = count(array_filter($g['beds'], fn($b) => g5_plot_of((int)$b['x']) === g5_plot_of($x)));
    if (!$other && g5_plot_of($x) !== g5_plot_of((int)$t['x']) && $there >= G5_BEDS) throw new UserError('That plot has all the beds it can hold.');
    $to = [(int)$t['id'] => [$x, $y]];
    if ($other) $to[(int)$other['id']] = [(int)$t['x'], (int)$t['y']];
    db_tx(fn() => g5_put_beds($to));
    return [];
}

/** Give beds new cells: row id => [x, y]. In two steps, because two beds may never share a cell, not even for a moment. */
function g5_put_beds(array $to): void
{
    foreach ($to as $id => $_) q('UPDATE plot_tiles SET x = -1000 - id WHERE id = ?', [$id]);
    foreach ($to as $id => [$x, $y]) q('UPDATE plot_tiles SET x = ?, y = ?, yx = ?, yy = ? WHERE id = ?', [$x, $y, $x, $y, $id]);
    g5_forget();
}

/** Move or turn a thing. */
function g5_do_move_obj(int $plotId, int $id, int $x, int $y, int $rot): array
{
    $g = g5_garden($plotId);
    $o = $g['objs'][$id] ?? null;
    if (!$o) throw new UserError('That is not in your garden any more.');
    $rot = g5_turn($rot);
    [$w, $h] = $rot % 180 ? [(int)$o['bh'], (int)$o['bw']] : [(int)$o['bw'], (int)$o['bh']];
    if (!g5_fits($g, $x, $y, $w, $h, (string)$o['type'], $id)) throw new UserError('It does not fit there.');
    q('UPDATE garden_objects SET x = ?, y = ?, w = ?, h = ?, rot = ? WHERE id = ? AND plot_id = ?', [$x, $y, $w, $h, $rot, $id, $plotId]);
    g5_forget();
    return [];
}

/** Put decor back in the satchel. */
function g5_do_away(int $uid, int $plotId, string $id): array
{
    if (str_contains($id, '-')) throw new UserError('Beds stay in the garden. You can move them.');
    $o = g5_garden($plotId)['objs'][(int)$id] ?? null;
    if (!$o) throw new UserError('That is not in your garden any more.');
    if ($o['kind'] === 'building') throw new UserError('That one stays. You can move it.');
    db_tx(function () use ($uid, $o): void {
        if (q('DELETE FROM garden_objects WHERE id = ?', [$o['id']])->rowCount() === 1 && $o['item_id']) give_item($uid, (int)$o['item_id'], 1);
    });
    g5_forget();
    return [['ok', $o['name'] . ' is back in your satchel.']];
}

/** Take the last placing stroke back. Something bought today comes down for its full price. */
function g5_do_undo(int $uid, int $plotId): array
{
    $h = q_one('SELECT * FROM yard_history WHERE plot_id = ? ORDER BY id DESC LIMIT 1', [$plotId]);
    $snap = $h ? json_decode((string)$h['snap'], true) : null;
    if (!is_array($snap)) throw new UserError('Nothing to undo.');
    $old = array_column($snap['o'] ?? [], null, 0);
    try {
        db_tx(function () use ($uid, $plotId, $h, $snap, $old): void {
            q('DELETE FROM yard_history WHERE id = ?', [$h['id']]);
            $cur = [];
            foreach (q('SELECT * FROM garden_objects WHERE plot_id = ?', [$plotId])->fetchAll() as $o) {
                $cur[(int)$o['id']] = true;
                if (!isset($old[(int)$o['id']])) { g5_take_down($uid, $plotId, $o, (int)($snap['g5'] ?? -1)); continue; }
                [, , , , $x, $y, $w, $hh, $rot, $shape] = $old[(int)$o['id']];
                q('UPDATE garden_objects SET x = ?, y = ?, w = ?, h = ?, rot = ?, shape = ? WHERE id = ?', [$x, $y, $w, $hh, $rot, $shape, $o['id']]);
            }
            foreach (array_diff_key($old, $cur) as [, $kind, , $item, $x, $y, $w, $hh, $rot, $shape]) {
                if ($kind !== 'decor') continue;
                if (!give_item($uid, (int)$item, -1)) throw new UserError('You no longer have that piece.');
                g5_insert_obj($plotId, 'decor', null, (int)$item, (int)$x, (int)$y, (int)$w, (int)$hh, (int)$rot, $shape);
            }
            $beds = [];
            foreach ($snap['b'] ?? [] as [$id, $x, $y]) $beds[$id] = [$x, $y];
            g5_put_beds($beds);
            if (!g5_sound(g5_garden($plotId))) throw new UserError('Too much has changed to undo that.');
        });
    } catch (UserError $e) {
        q('DELETE FROM yard_history WHERE id = ?', [$h['id']]);   // it can never be undone: do not offer it again
        throw $e;
    } finally {
        g5_forget();
    }
    return [['ok', 'Undone.']];
}

/** Part of Undo: a thing that was not there before goes back. */
function g5_take_down(int $uid, int $plotId, array $o, int $day): void
{
    if (isset(G5_FIXED[(string)$o['ref']])) return;   // a lamp lit since then stays
    if ($o['kind'] === 'building') {
        $key = (string)$o['ref'];
        $used = g5_garden($plotId)['home'][$key] ?? 0;
        if ($day !== gclock_plot_day($plotId) || $used || (int)q_val('SELECT level FROM garden_buildings WHERE plot_id = ? AND building = ?', [$plotId, $key]) > 1) throw new UserError('That one has settled in. You can still move it.');
        q('DELETE FROM garden_buildings WHERE plot_id = ? AND building = ?', [$plotId, $key]);
        give_petals($uid, $key === 'well' ? G5_WELL[3] : BUILDINGS[$key][3], 'garden undo');
    } elseif ($o['item_id']) give_item($uid, (int)$o['item_id'], 1);
    q('DELETE FROM garden_objects WHERE id = ?', [$o['id']]);
    g5_forget();
}

/** Does nothing overlap? */
function g5_sound(array $g): bool
{
    foreach ($g['objs'] as $id => $o) if (!g5_fits($g, (int)$o['x'], (int)$o['y'], (int)$o['w'], (int)$o['h'], (string)$o['type'], $id)) return false;
    return true;
}

// ======================= Replies =======================

/** A bed as the page wants it. */
function g5_bed_row(array $g, array $t): array
{
    $p = g5_bed_plant($g, $t);
    $i = $p ? g5_info($t, $p) : null;
    $state = !(int)$t['tilled'] && !$p ? 'rubble' : (!$p ? 'ready' : ($i['ready'] ? 'ripe' : (!empty($t['pest']) ? 'pest' : ($i['thirsty'] ? 'dry' : 'planted'))));
    return ['x' => (int)$t['x'], 'y' => (int)$t['y'], 'state' => $state, 'crop' => $p ? (string)$p['slug'] : null, 'stage' => !$p ? 1 : ($i['ready'] ? 4 : 1 + (int)floor($i['progress'] * 3)),
        'sleeps' => $i['left'] ?? 0, 'hearts' => g5_hearts($t), 'fam' => $p ? g5_crop($p)['family'] : ((int)$t['soil_quality'] && ($l = g5_plant((int)$t['soil_quality'])) ? g5_crop($l)['family'] : ''),
        'links' => $p ? g5_bed_links($t) : [], 'bug' => $state === 'pest' ? (string)(pest_defs()[(string)$t['pest']]['name'] ?? '') : '', 'gold' => $p && g5_is_gold($t), 'gives' => $p ? array_sum(array_column(g5_yield($t), 1)) : 0, 'flag' => $p ? (g5_wanted((int)$t['user_id'])[(int)$p['produce_item_id']][0] ?? null) : null];
}

/** Things as the page wants them. ref = building key, or the decor's item slug; kind 'path' for path pieces. */
function g5_obj_rows(array $g): array
{
    $rows = [];
    foreach (q('SELECT * FROM garden_buildings WHERE plot_id = ?', [$g['id']])->fetchAll() as $r) $rows[(string)$r['building']] = $r;
    $out = [];
    foreach ($g['objs'] as $id => $o) {
        $b = $o['kind'] === 'building';
        $ref = $b ? (string)$o['ref'] : (string)$o['look'];
        $ready = $b && (critter_is_home($ref) ? critter_ready($g['id'], $ref) > 0 : isset($rows[$ref], BUILDING_PRODUCE[$ref]) && building_ready($rows[$ref]) + heap_ready($rows[$ref]) > 0);
        $out[] = ['id' => $id, 'kind' => $b ? 'building' : ($o['type'] === 'path' ? 'path' : 'decor'), 'ref' => $ref, 'x' => (int)$o['x'], 'y' => (int)$o['y'], 'w' => (int)$o['w'], 'h' => (int)$o['h'],
            'rot' => (int)$o['rot'], 'lvl' => $b ? ($g['lv'][$ref] ?? 1) : 0, 'ready' => $ready];
    }
    return $out;
}

/** The whole picture of a garden as a reply; msgs and harvest are the caller's. */
function g5_picture(int $uid, int $plotId): array
{
    $g = g5_garden($plotId);
    $u = q_one('SELECT * FROM users WHERE id = ?', [$uid]);
    $r = g5_reply(true);
    foreach ($g['beds'] as $t) $r['tiles'][] = g5_bed_row($g, $t);
    $r['objs'] = g5_obj_rows($g);
    foreach (q("SELECT i.id, ui.qty FROM user_items ui JOIN items i ON i.id = ui.item_id WHERE ui.user_id = ? AND ui.qty > 0 AND i.category IN ('seed', 'sapling', 'soil') ORDER BY i.id", [$uid])->fetchAll() as $s) $r['seeds'][(int)$s['id']] = (int)$s['qty'];
    $r['energy'] = [(int)$u['energy'], max_energy($u)];
    $r['petals'] = (int)$u['coins'];
    $lv = (int)$g['plot']['garden_level'];
    $r['glevel'] = [$lv, (int)$g['plot']['garden_xp'], garden_xp_for_level($lv + 1)];
    $r['undo'] = yard_history_count($plotId) > 0;
    $r['charm'] = g5_charm_row($uid, $plotId);
    $r['flags'] = array_column($want = g5_wanted($uid), 1, 0);
    if ($want) foreach (q('SELECT slug, produce_item_id FROM plants WHERE produce_item_id IN (' . implode(',', array_map('intval', array_keys($want))) . ')')->fetchAll() as $p) $r['wants'][(string)$p['slug']] = $want[(int)$p['produce_item_id']][0];
    if (isset($g['lv']['root_cellar'])) $r['cellar'] = ['max' => cellar_slots($plotId), 'cost' => $g['lv']['root_cellar'] >= 3 ? 0 : (int)setting('cellar_store_cost'),
        'in' => q('SELECT c.id, p.slug AS crop FROM cellar_plants c JOIN plants p ON p.id = c.plant_id WHERE c.plot_id = ? ORDER BY c.id', [$plotId])->fetchAll()];
    $open = intdiv((int)$g['plot']['width'], G5_CELLS);
    $code = array_search($open + 1, G5_PLOT_LAMPS, true);
    $r['plots'] = ['open' => $open, 'next' => $code === false ? null : ['needs' => 'Light the ' . G5_LAMP_NAMES[$code] . ' lamp']];
    if (array_filter($r['tiles'], fn($t) => $t['state'] === 'rubble')) {
        [$petals, $planks] = g5_clear_cost($g['plot'], $uid);
        $r['plots']['clear'] = ['free' => $petals === 0, 'petals' => $petals, 'planks' => $planks];
    }
    return $r;
}

/** A refusal that still tells the gnome's true energy, Petals and seeds, so a page may take them over. */
function g5_refuse(int $uid, string $msg): array
{
    $plotId = active_plot_id($uid);
    return ($plotId ? ['tiles' => [], 'objs' => []] + array_intersect_key(g5_reply(false, $msg), ['ok' => 1, 'msgs' => 1]) + g5_picture($uid, $plotId) : g5_reply(false, $msg));
}

/** Only the rows that are new or different. */
function g5_changed(array $before, array $after, callable $key): array
{
    $was = [];
    foreach ($before as $r) $was[$key($r)] = $r;
    return array_values(array_filter($after, fn($r) => ($was[$key($r)] ?? null) != $r));
}

/**
 * Run one action and answer with what changed. $act(plot id) returns lines [t, text], or ['lines' => ..., 'harvest' => rows, 'replant' => offer]; a UserError becomes ok false.
 * $layout = true keeps the layout of before for Undo.
 */
function g5_run(int $uid, callable $act, bool $layout = false): array
{
    g5_boot();
    $plotId = active_plot_id($uid);
    if (!$plotId) return g5_reply(false, 'You have no garden yet.');
    $news = g5_ready($plotId, $uid);
    g5_morning($plotId);
    $before = g5_picture($uid, $plotId);
    $snap = $layout ? g5_snapshot($plotId) : '';
    $ok = true;
    try {
        $r = $act($plotId);
        if (!isset($r['lines'])) $r = ['lines' => $r, 'harvest' => null];
        if ($layout && g5_snapshot($plotId) !== $snap) yard_history_push($plotId, $snap);
    } catch (UserError $e) {
        $ok = false;
        $r = ['lines' => [['err', $e->getMessage()]], 'harvest' => null];
    }
    g5_forget();
    $out = g5_picture($uid, $plotId);
    $out['ok'] = $ok;
    $out['tiles'] = $news ? $out['tiles'] : g5_changed($before['tiles'], $out['tiles'], fn($t) => $t['x'] . '-' . $t['y']);
    $out['objs'] = g5_changed($before['objs'], $out['objs'], fn($o) => $o['id']);
    foreach ($news as $n) $out['msgs'][] = ['t' => 'new', 'text' => $n];
    foreach ($r['lines'] as [$t, $text]) $out['msgs'][] = ['t' => $t, 'text' => preg_replace(['/(?!\x{1F3C6})[\p{So}\x{FE0F}\x{200D}]+ (?=Your? )/u', '/(\d) × /u'], ['', '$1 '], (string)$text)];
    $out['harvest'] = $r['harvest'];
    $out['replant'] = $r['replant'] ?? null;
    return $out;
}

/** The full state. */
function g5_state(int $uid): array
{
    g5_boot();
    $plotId = active_plot_id($uid);
    if (!$plotId) return g5_reply(false, 'You have no garden yet.');
    $news = g5_ready($plotId, $uid);
    g5_morning($plotId);
    $r = g5_picture($uid, $plotId);
    foreach ($news as $n) $r['msgs'][] = ['t' => 'new', 'text' => $n];
    return $r;
}

/** $tool = plant, water, harvest, compost, pick, dig; $sq = ["x-y", ...] ([] = every bed that wants it; not for dig); $itemId = the seed or compost. */
function g5_tend(int $uid, string $tool, array $sq, int $itemId = 0): array
{
    return g5_run($uid, function (int $plotId) use ($uid, $tool, $sq, $itemId): array {
        switch ($tool) {
            case 'plant':
                $beds = $sq ?: array_keys(array_filter(g5_garden($plotId)['beds'], fn($t) => (int)$t['tilled'] && !$t['plant_id']));
                return g5_do_plant($uid, $plotId, array_map(fn($k) => [$k, $itemId], $beds));
            case 'water':
                if (!$n = g5_do_water($uid, $plotId, $sq)) throw new UserError('Nothing is dry.');
                return [['ok', 'Watered ' . $n . ' bed' . ($n === 1 ? '' : 's') . '.']];
            case 'harvest':
                [$rows, $lines] = g5_do_harvest($uid, $plotId, $sq);
                if (!$rows) throw new UserError('Nothing is ripe there yet.');
                return ['lines' => $lines, 'harvest' => $rows];
            case 'compost':
                return g5_do_compost($uid, $plotId, $sq, $itemId);
            case 'pick':
                [$n, $more] = g5_do_pick($uid, $plotId, $sq);
                if (!$n) throw new UserError('No pests there.');
                return [['ok', 'Off they go. The crop can grow again.'], ...array_map(fn($l) => ['new', $l], $more)];
            case 'dig':
                if (!g5_do_dig($plotId, $sq)) throw new UserError('Nothing grows there.');
                return [['ok', 'Dug up. The bed is ready again.']];
        }
        throw new UserError('Pick a tool first.');
    });
}

/** The Morning round: harvest, pests, water, buildings, the visitor, one summary. $replant 'same' puts the same seeds back where you hold them, 'turn' the same seeds in other beds. */
function g5_round(int $uid, string $replant = '0'): array
{
    return g5_run($uid, function (int $plotId) use ($uid, $replant): array {
        $gold = g5_gold_bed($plotId) !== null;
        [$rows, $lines] = g5_do_harvest($uid, $plotId, [], false);
        if ($gold) $lines[] = ['new', 'The golden one went into the basket with the rest. Picked by hand it gives ' . G5_GOLD . ' more.'];
        [$pests, $more] = g5_do_pick($uid, $plotId, []);
        foreach ($more as $l) $lines[] = ['new', $l];
        $again = in_array($replant, ['same', 'turn'], true);
        if ($again && ($pairs = $replant === 'turn' ? g5_turn_beds($uid, $plotId) : g5_same_again($uid, $plotId))) {
            try { $lines = [...$lines, ...g5_do_plant($uid, $plotId, $pairs)]; } catch (UserError $e) { $lines[] = ['err', $e->getMessage()]; }
        }
        $wet = g5_do_water($uid, $plotId, []);
        [$got, $what] = collect_all_buildings(q_one('SELECT * FROM users WHERE id = ?', [$uid]), $plotId);
        $did = array_filter([$pests ? 'pests off ' . $pests . ' bed' . ($pests === 1 ? '' : 's') : '', $wet ? $wet . ' bed' . ($wet === 1 ? '' : 's') . ' watered' : '']);
        if ($did) $lines[] = ['ok', ucfirst(implode(', ', $did)) . '.'];
        if ($got) $lines[] = ['ok', $what];
        if ($l = g5_friend_find($uid, $plotId)) $lines[] = ['new', $l];
        if (!$lines) throw new UserError('All is well. Nothing needs you this morning.');
        return ['lines' => $lines, 'harvest' => $rows ?: null, 'replant' => $rows && !$again ? g5_replant_offer($uid, $plotId) : null];
    });
}

/** $kind = bed (clears the rubble there), building, decor, path; $ref = building key ('well' too) or item id. */
function g5_place(int $uid, string $kind, string $ref, int $x, int $y, int $rot = 0, string $shape = ''): array
{
    if ($kind === 'bed') return g5_clear($uid, [$x . '-' . $y]);
    return g5_run($uid, fn(int $plotId): array => match ($kind) {
        'building' => g5_do_build($uid, $plotId, $ref, $x, $y, $rot),
        'decor', 'path' => g5_do_decor($uid, $plotId, $ref, $x, $y, $rot, $shape),
        default => throw new UserError('That can’t be placed.'),
    }, true);
}

/** $id = an object id, or "x-y" for a bed. */
function g5_move(int $uid, string $id, int $x, int $y, int $rot = 0): array
{
    return g5_run($uid, fn(int $plotId): array => str_contains($id, '-') ? g5_do_move_bed($plotId, $id, $x, $y) : g5_do_move_obj($plotId, (int)$id, $x, $y, $rot), true);
}

function g5_away(int $uid, string $id): array
{
    return g5_run($uid, fn(int $plotId): array => g5_do_away($uid, $plotId, $id), true);
}

/** Into the Root Cellar with the plant of a bed, or ($cellarId) out of it again into an empty one. */
function g5_cellar(int $uid, string $sq, int $cellarId = 0): array
{
    return g5_run($uid, function () use ($uid, $sq, $cellarId): array {
        [$x, $y] = array_map('intval', explode('-', $sq . '-'));
        [$ok, $msg] = $cellarId ? cellar_replant($uid, $cellarId, $x, $y) : cellar_store($uid, $x, $y);
        if (!$ok) throw new UserError($msg);
        return [['ok', preg_replace('/^\p{So}+ /u', '', $msg)]];
    });
}

/** Clear two rubble beds. */
function g5_clear(int $uid, array $sq): array
{
    return g5_run($uid, fn(int $plotId): array => g5_do_clear($uid, $plotId, $sq));
}

/** The answer holds every bed and every thing, because a changed row can't say that something is gone. */
function g5_undo(int $uid): array
{
    $r = g5_run($uid, fn(int $plotId): array => g5_do_undo($uid, $plotId));
    return $r['ok'] ? array_intersect_key(g5_state($uid), ['tiles' => 1, 'objs' => 1]) + $r : $r;
}

/** Trade with the one at the fence. $give = Food Scraps (0 = as many as it takes) or, for Percy, a seed item id. */
function g5_meet(int $uid, int $give = 0): array
{
    return g5_run($uid, fn(int $plotId): array => g5_do_friend($uid, $plotId, $give));
}

/** Give a crew job to a pal, or call the pal home ($pal = '' or '0'). */
function g5_crew(int $uid, string $role, string $pal): array
{
    return g5_run($uid, function (int $plotId) use ($uid, $role, $pal): array {
        $u = q_one('SELECT * FROM users WHERE id = ?', [$uid]);
        $has = isset(pcrew_slots($plotId)[$role]);
        if ($pal === '' || $pal === '0') [$ok, $m] = pcrew_recall($u, $plotId, $role);
        else {
            if ($has) pcrew_recall($u, $plotId, $role);
            [$ok, $m] = pcrew_assign($u, $plotId, $role, $pal, 'full', 0, true);
        }
        if (!$ok) throw new UserError($m);
        return [['ok', $m]];
    });
}

// ======================= The older forms =======================

/** garden_action() on several beds: [ok, [text, ...]]. $pairs = [["x-y", item id], ...]. */
function g5_old_action(int $uid, string $action, array $pairs): array
{
    g5_boot();
    $plotId = active_plot_id($uid);
    g5_ready($plotId, $uid);
    g5_morning($plotId);
    $sq = array_column($pairs, 0);
    $beds = $sq ? g5_pick_beds(g5_garden($plotId), $sq) : [];
    try {
        if (!$beds) throw new UserError('That square isn’t part of your plot.');
        switch ($action) {
            case 'plant': $lines = g5_do_plant($uid, $plotId, $pairs); break;
            case 'soil': $lines = g5_do_compost($uid, $plotId, $sq, (int)$pairs[0][1]); break;
            case 'water':
                if (!$n = g5_do_water($uid, $plotId, $sq)) throw new UserError('Nothing is dry there.');
                $lines = [['ok', 'Watered ' . $n . ' bed' . ($n === 1 ? '' : 's') . '.']];
                break;
            case 'harvest':
                [, $lines] = g5_do_harvest($uid, $plotId, $sq);
                if (!$lines) throw new UserError('Not ready yet.');
                break;
            case 'dig':
                if (!g5_do_dig($plotId, $sq)) throw new UserError('Nothing to dig up.');
                $lines = [['ok', 'Dug up. The bed is ready again.']];
                break;
            case 'till':
                if (array_filter($beds, fn($t) => !(int)$t['tilled'])) throw new UserError('That bed is still under rubble. Clear it first.');
                tour_event($uid, 'till');
                $lines = [['ok', 'These beds are always ready. Just plant.']];
                break;
            default: throw new UserError('Beds need none of that any more. Water them, feed them, change what grows there.');
        }
        return [true, [...array_column($lines, 1), ...tour_messages()]];
    } catch (UserError $e) {
        return [false, [$e->getMessage()]];
    }
}

/** Squares and a seed queue ([[item, how many (0 = as many as it takes)], ...]) of the older select mode, as [["x-y", item id], ...]. */
function g5_queue_pairs(array $squares, array $queue): array
{
    $uid = (int)(current_user()['id'] ?? 0);
    $stock = [];
    foreach ($queue as [$item, $n]) $stock[] = [(int)$item, (int)$n > 0 ? (int)$n : max(1, (int)q_val('SELECT qty FROM user_items WHERE user_id = ? AND item_id = ?', [$uid, (int)$item]))];
    $out = [];
    foreach ($squares as [$x, $y]) {
        while (count($stock) > 1 && $stock[0][1] < 1) array_shift($stock);
        $out[] = [(int)$x . '-' . (int)$y, $stock[0][0] ?? 0];
        if ($stock) $stock[0][1]--;
    }
    return $out;
}

/** do_harvest() for the garden crew and anyone else who picks one bed: the lines to show. */
function g5_old_harvest(array $u, array $t, array $p, ?string $helper): array
{
    g5_boot();
    $r = g5_harvest_bed($u, $t, $p, $helper);
    $lines = $r['n'] ? ['You harvest ' . $r['n'] . ' × ' . $r['name'] . '.'] : ['You dig the ' . $p['name'] . ' in. The soil is glad of it.'];
    foreach ($r['seeds'] as $name => $n) $lines[] = 'You saved ' . $n . ' × ' . $name . '.';
    $lines = [...$lines, ...$r['news'], '+' . $r['xp'] . ' XP'];
    hv_note_info($helper !== null ? 'pal' : 'self', $lines, $r['xp']);
    return $lines;
}

/** load_plot() under these rules: [plots row, tiles[y][x], plants by id]. */
function g5_load_plot(int $plotId, int $uid): array
{
    g5_boot();
    foreach (g5_ready($plotId, $uid) as $n) flash($n);
    g5_morning($plotId);
    $g = g5_garden($plotId);
    $tiles = [];
    foreach ($g['beds'] as $t) $tiles[(int)$t['y']][(int)$t['x']] = $t;
    return [$g['plot'], $tiles, $g['crops']];
}

/** After the older yard designer moved beds (it writes yx, yy only): the cell is the bed's name again. */
function g5_rename_beds(int $plotId): void
{
    $to = [];
    foreach (q('SELECT id, yx, yy FROM plot_tiles WHERE plot_id = ? AND (x <> yx OR y <> yy)', [$plotId])->fetchAll() as $t) $to[(int)$t['id']] = [(int)$t['yx'], (int)$t['yy']];
    db_tx(fn() => g5_put_beds($to));
}
