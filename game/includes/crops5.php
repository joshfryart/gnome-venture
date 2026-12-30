<?php
declare(strict_types=1);

/*
 * The 109 crops, 43 flowers and 7 hybrids of the five regions.
 * Data: data/crops5.txt (home, opens, order, sleeps, family), data/flowers.txt (its order = the order they open), data/seed_ladder.txt (G rows: what opens each).
 *
 *   crop5($slug)                 one of the 109 crops, null for anything else
 *   plant5($slug)                the same for a crop or a flower (family 'flower')
 *   crops5_list($home, $opens)   slugs in the order they open; crops5_list('NA', 'flower') = its flowers
 *   crop5_open($uid, $slug)      may this gnome buy and plant it? crop5_unlock_line($slug) = what opens it
 *   crop5_regrow($p), CROP5_XP   what the garden needs to know of a plant row; plants.sleeps and plants.family are filled too
 */

/** XP of a harvest by sleeps; a regrowth gives CROP5_REGROW_XP percent of it. */
const CROP5_XP = [1 => 15, 2 => 34, 3 => 55, 4 => 76, 6 => 125];
const CROP5_REGROW_XP = 60;

/** Game days a tree, bush or perennial flower lives. */
const CROP5_LIFE_DAYS = 30;

/** grow_minutes that stand for the sleeps in the older code; with the setting below gclock_grow_sleeps() gives the same sleeps back. */
const CROP5_MINUTES = [1 => 15, 2 => 40, 3 => 90, 4 => 180, 6 => 360];
const CROP5_SLEEPS_BY_TIER = '1,2,3,4,6,6';

/** Sleeps of a flower by its tier (1-6). */
const CROP5_FLOWER_SLEEPS = [1 => 1, 1, 1, 2, 3, 4];

/** What a sleep of growing is worth: common, region, late. */
const CROP5_K = ['common' => 1.0, 'region' => 1.6, 'late' => 2.6];

/** The garden rule every crop of a region keeps, in any garden: [name, what it does]. */
const CROP5_TRAITS = [
    'NA'  => ['Windfall', '+1 beside any tree'],
    'NWE' => ['Rain-fed', '+1 if it was rained on once, or beside a pond or rain barrel'],
    'CA'  => ['Patchwork', '+1 when crops of 2 other families touch it'],
    'CB'  => ['Tide row', '+1 each for 3 of the same in a line'],
    'SA'  => ['Terrace', '+1 beside a path, wall or fence'],
];

// ======================= Data =======================

/** Data rows of a file in data/, comments and blank lines left out. */
function crops5_lines(string $file): array
{
    $out = [];
    foreach (@file(__DIR__ . '/data/' . $file, FILE_IGNORE_NEW_LINES) ?: [] as $l) {
        if ($l !== '' && $l[0] !== '#' && str_contains($l, '|')) $out[] = array_map('trim', explode('|', $l));
    }
    return $out;
}

/** slug => row of the 109 crops, in file order. */
function crops5_all(): array
{
    static $c = null;
    if ($c !== null) return $c;
    $c = [];
    foreach (crops5_lines('crops5.txt') as [$slug, $home, $opens, $order, $sleeps, $family]) {
        $c[$slug] = ['home' => $home, 'opens' => $opens, 'order' => (int)$order, 'sleeps' => (int)$sleeps, 'family' => $family];
    }
    return $c;
}

/** slug => row of the 43 flowers; the first two of a region are there on arrival ('start'), the others come with its repairs. */
function crops5_flowers(): array
{
    static $f = null;
    if ($f !== null) return $f;
    $f = $n = [];
    foreach (crops5_lines('flowers.txt') as $r) {
        $order = $n[$r[2]] = ($n[$r[2]] ?? 0) + 1;
        $f[$r[0]] = ['home' => $r[2], 'opens' => $order <= 2 ? 'start' : 'repair', 'order' => $order,
            'sleeps' => CROP5_FLOWER_SLEEPS[max(1, min(6, (int)$r[3]))], 'family' => 'flower'];
    }
    return $f;
}

/** ['home' => ALL|code, 'opens' => start|repair|late, 'order' => int, 'sleeps' => int, 'family' => leaf|root|fruit|healer] of a crop, null if it is not one of them. $slug = the plant slug (= its produce slug). */
function crop5(string $slug): ?array
{
    return crops5_all()[$slug] ?? null;
}

/** The same for a crop or a flower (family 'flower'; $slug without "cut-"). */
function plant5(string $slug): ?array
{
    return crop5($slug) ?? crops5_flowers()[$slug] ?? null;
}

/** Slugs of a home in the order they open. $opens = start, repair, late or flower; null = all its crops. */
function crops5_list(string $home, ?string $opens = null): array
{
    if ($opens === 'flower') return array_keys(array_filter(crops5_flowers(), fn($c) => $c['home'] === $home));
    return array_keys(array_filter(crops5_all(), fn($c) => $c['home'] === $home && ($opens === null || $c['opens'] === $opens)));
}

/** Sleeps until a perennial is ripe again (0 = picked once). $p = a plants row. */
function crop5_regrow(array $p): int
{
    if (!(int)($p['perennial'] ?? 0)) return 0;
    return (int)($p['sleeps'] ?? 0) >= 6 ? 4 : 3;
}

/** [Petals of the produce, Petals of the seed]. Three sold always pay for more than one seed. */
function crop5_prices(array $c): array
{
    $k = CROP5_K[$c['opens'] === 'late' ? 'late' : ($c['home'] === 'ALL' ? 'common' : 'region')];
    $base = (int)round((3 + 4 * $c['sleeps'] * $k) * rw_by_region('price_t', $c['home']));
    return [$base, (int)round(1.2 * $base)];
}

/** "Windfall (+1 beside any tree)", '' for a crop of home. */
function crop5_trait_line(string $home): string
{
    return isset(CROP5_TRAITS[$home]) ? vsprintf('%s (%s)', CROP5_TRAITS[$home]) : '';
}

// ======================= What opens a seed =======================

/** [place key, different harvests that open it as well (0 = none)]. ['', 0] = always open. Keys: see the head of data/seed_ladder.txt. */
function crop5_gate(string $slug): array
{
    static $g = null;
    if ($g === null) {
        $g = [];
        foreach (crops5_lines('seed_ladder.txt') as $r) if ($r[0] === 'G') $g[$r[1]] = [$r[2], (int)$r[3]];
    }
    return $g[$slug] ?? ['', 0];
}

/**
 * May this gnome buy and plant the crop (or flower) now? Start crops: once their region is open. The others: when a repair has opened them
 * (seed_ladder_item_latch() on the seed), when the gnome has grown one before, or by the harvest count of its G row.
 */
function crop5_open(int $uid, string $slug): bool
{
    $c = plant5($slug);
    [$key, $count] = crop5_gate($slug);
    if (!$c || $key === '') return true;
    require_once __DIR__ . '/seed_ladder.php';
    $seed = seed_ladder_plants()['slug'][$slug] ?? 0;
    $plant = seed_ladder_plants()['item'][$seed]['id'] ?? 0;
    $known = seed_ladder_known($uid);
    if (isset(seed_ladder_items($uid)[$seed]) || isset($known[$plant])) return true;
    if ($c['opens'] !== 'start' && ($count < 1 || count($known) < $count)) return false;
    if ($c['home'] === 'ALL') return true;
    rw_load_modules();
    return mend_region_open($uid, $c['home']);
}

/** What opens a crop that is still closed ("Stock 2 places in Mistmoor, or harvest 40 different plants"), '' when it is always open. */
function crop5_unlock_line(string $slug): string
{
    [$key, $count] = crop5_gate($slug);
    if ($key === '') return '';
    [$where, $what, $n] = explode(':', $key) + [2 => '1'];
    $place = $where === 'garden' ? '' : crops5_region_name($where);
    $many = (int)$n === 1 ? 'a place' : $n . ' places';
    $line = match ($what) {
        'arrive' => 'Reach ' . $place,
        'clear' => $where === 'garden' ? 'Clear the ' . [1 => 'first', 'second', 'third'][(int)$n] . ' rubble patch in your garden' : "Clear $many in $place",
        'stock' => "Stock $many in $place",
        'beat' => 'Mend ' . ((int)$n === 100 ? 'all' : $n . '%') . " of $place",
        'great' => "Finish the Great Repair of $place",
    };
    return $line . ($count > 0 ? ", or harvest $count different plants" : '');
}

/** "the Maplewold" as in the middle of a sentence. */
function crops5_region_name(string $code): string
{
    static $n = [];
    $n[$code] ??= (string)q_val('SELECT gnomish_name FROM regions WHERE code = ?', [$code]);
    return str_starts_with($n[$code], 'The ') ? 'the ' . substr($n[$code], 4) : $n[$code];
}

// ======================= The world's rows =======================

/** plants.sleeps and plants.family. Before any transaction: MySQL ends one with an ALTER. */
function crops5_columns(): void
{
    try { q('SELECT sleeps, family FROM plants LIMIT 1'); return; } catch (PDOException $e) { /* made below */ }
    foreach (['sleeps INT NOT NULL DEFAULT 0', 'family VARCHAR(10) NULL'] as $col) {
        try { db()->exec('ALTER TABLE plants ADD COLUMN ' . $col); } catch (PDOException $e) { /* another request made it */ }
    }
}

/** The growing numbers of a plants row. */
function crops5_growth(int $sleeps, string $family, bool $perennial, float $xp = 1.0): array
{
    return ['sleeps' => $sleeps, 'family' => $family, 'grow_minutes' => CROP5_MINUTES[$sleeps], 'timing_v' => 1, 'min_soil' => 0,
        'regrow_minutes' => $perennial ? CROP5_MINUTES[$sleeps >= 6 ? 4 : 3] : 0, 'xp_per_harvest' => (int)round(CROP5_XP[$sleeps] * $xp)];
}

/** After the world is made (and again when a version has added things): hybrids get sleeps, the trek's root goes, the shelves are filled. Safe to repeat. */
function crops5_finish(): void
{
    crops5_columns();
    if (setting('grow_days_by_tier') !== CROP5_SLEEPS_BY_TIER) set_setting('grow_days_by_tier', CROP5_SLEEPS_BY_TIER);
    foreach (q('SELECT p.id, p.perennial, a.sleeps AS sa, b.sleeps AS sb, a.family FROM hybrids h JOIN plants p ON p.id = h.plant_id
                JOIN plants a ON a.id = h.parent_a_plant_id JOIN plants b ON b.id = h.parent_b_plant_id WHERE p.sleeps = 0')->fetchAll() as $h) {
        db_update('plants', crops5_growth(max(1, (int)$h['sa'], (int)$h['sb']), (string)$h['family'], (bool)$h['perennial'], 1.25), 'id = ?', [$h['id']]);
    }
    crops5_drop_lanternroot();
    crops5_stock();
}

/** The Treks are closed, so their one crop is no crop. The seed stays as an item: the trek files name it. */
function crops5_drop_lanternroot(): void
{
    if (setting('trek_open') === '1' || !q_val("SELECT 1 FROM plants WHERE slug = 'lanternroot'")) return;
    q("DELETE FROM user_encyclopedia WHERE entry_id IN (SELECT id FROM encyclopedia_entries WHERE unlock_key = 'plant:lanternroot')");
    q("DELETE FROM encyclopedia_entries WHERE unlock_key = 'plant:lanternroot'");
    q("DELETE FROM plants WHERE slug = 'lanternroot'");
    q("DELETE FROM items WHERE slug = 'lanternroot'");
    q("UPDATE items SET category = 'misc' WHERE slug = 'lanternroot-seed'");
}

/** Every seed at its card price: all of them at Twigg's, a region's own in its town. Which ones a gnome sees is crop5_open()'s business. */
function crops5_stock(): void
{
    $shops = q("SELECT slug, id FROM shops WHERE shop_type = 'seeds'")->fetchAll(PDO::FETCH_KEY_PAIR);
    $seeds = [];
    foreach (q('SELECT p.slug, i.id, i.base_price FROM plants p JOIN items i ON i.id = p.seed_item_id')->fetchAll() as $r) $seeds[$r['slug']] = $r;
    foreach (array_merge(array_keys(crops5_all()), array_keys(crops5_flowers())) as $slug) {
        if (!isset($seeds[$slug])) continue;
        $price = (int)$seeds[$slug]['base_price'];
        $row = ['price_min' => $price, 'price_max' => $price, 'current_price' => $price, 'max_stock' => 20, 'restock_chance' => 100];
        foreach (["twigg-s-seed-emporium", strtolower(plant5($slug)['home']) . '-seed-market'] as $shop) {
            if (!isset($shops[$shop])) continue;
            $key = [(int)$shops[$shop], (int)$seeds[$slug]['id']];
            if (q_val('SELECT 1 FROM shop_stock WHERE shop_id = ? AND item_id = ?', $key)) db_update('shop_stock', $row, 'shop_id = ? AND item_id = ?', $key);
            else db_insert('shop_stock', ['shop_id' => $key[0], 'item_id' => $key[1], 'current_stock' => 20] + $row);
        }
    }
}

/** first_run.php and the safety net: right after the world is cut to five. */
function rwh_roster__crops5(mixed $v): mixed
{
    crops5_finish();
    return $v;
}

/** Once after every new version: its boot steps may have brought things back. */
function rwh_boot__crops5(mixed $v): mixed
{
    if (setting('crops5_v') !== APP_VERSION) {
        crops5_finish();
        set_setting('crops5_v', APP_VERSION);
        setting('__reload__');
    }
    return $v;
}
