<?php
declare(strict_types=1);

/*
 * The rework core: one switch, the five regions, module loading, hooks, app settings, the one clock, page assets.
 * Loaded at the top of functions.php, so install.php, first_run.php and tests have it without bootstrap.php.
 *
 *   rw_on() / rw_solo()            the master switch (rework_on) / the one-player app (solo_app)
 *   rw_hook($name, $value, ...)    filter chain: every rwh_<name>__<module>($value, ...) in RW_MODULES order
 *   rw_fn($fn)                     loads the modules, then says if a function of another slice is there to call
 *   rw_game_date($fmt)             the signed-in gnome's own game date, null without one
 *   rw_place_level($locId)         the level of a place (mend costs, XP shares)
 *
 * This file defines things only: nothing runs when it is loaded, and nothing here needs a database until it is called.
 */

// ======================= The five regions =======================

const R5 = ['NA', 'NWE', 'CA', 'CB', 'SA'];
const R5_FLOOR = ['NA' => 1, 'NWE' => 21, 'CA' => 41, 'CB' => 61, 'SA' => 81];

/** npc slug of the lead of each region. */
const R5_LEAD = ['NA' => 'clover-puddlejump', 'NWE' => 'willow-rootstock', 'CA' => 'hazel-dewberry', 'CB' => 'nettle-thornwhistle', 'SA' => 'rowan-burrowman'];

/** The Great Repair: landmarks.name. */
const R5_GREAT = ['NA' => 'Lighthouse of the Lost Lantern', 'NWE' => 'The Standing Stones', 'CA' => 'The Stepped Seed Temple', 'CB' => 'Sunken Gnome Galleon', 'SA' => 'The Sky City Ruins'];

/** The lair guardian: creatures.slug ('boss-' + the slug of the lair's location). */
const R5_BOSS = [
    'NA' => 'boss-lm-na-4-lair-den-of-the-great-white-owl', 'NWE' => 'boss-lm-nwe-4-lair-barrow-of-the-frost-toad', 'CA' => 'boss-lm-ca-4-lair-smokecap-caldera',
    'CB' => 'boss-lm-cb-4-lair-lair-of-the-hurricane-crab', 'SA' => 'boss-lm-sa-2-lair-condor-s-crag',
];

/** Mend places: code => [[6 village slugs in column order], haven name]. Use: [$villages, $haven] = R5_MEND[$code]. */
const R5_MEND = [
    'NA'  => [['v-na-1-1', 'v-na-1-2', 'v-na-1-3', 'v-na-2-1', 'v-na-3-2', 'v-na-4-1'], 'The Sugar Shack'],
    'NWE' => [['v-nwe-1-1', 'v-nwe-1-2', 'v-nwe-1-3', 'v-nwe-2-1', 'v-nwe-3-1', 'v-nwe-4-1'], 'Thatchtop Tearoom'],
    'CA'  => [['v-ca-1-1', 'v-ca-1-2', 'v-ca-1-3', 'v-ca-2-1', 'v-ca-3-1', 'v-ca-4-1'], 'Market of a Thousand Chilies'],
    'CB'  => [['v-cb-1-1', 'v-cb-1-2', 'v-cb-1-3', 'v-cb-2-1', 'v-cb-3-1', 'v-cb-4-1'], 'Driftwood Tavern'],
    'SA'  => [['v-sa-1-1', 'v-sa-1-2', 'v-sa-2-1', 'v-sa-2-2', 'v-sa-3-1', 'v-sa-4-2'], 'Gaucho Gnome Ranch'],
];

/** What the Build step of a village opens: code => [service => village slug]. */
const R5_SERVICE = [
    'NA'  => ['shelf' => 'v-na-1-1', 'mill' => 'v-na-1-3', 'inn' => 'v-na-1-2', 'workshop' => 'v-na-2-1', 'road' => 'v-na-3-2', 'tailor' => 'v-na-4-1'],
    'NWE' => ['shelf' => 'v-nwe-1-1', 'mill' => 'v-nwe-1-2', 'inn' => 'v-nwe-1-3', 'workshop' => 'v-nwe-2-1', 'road' => 'v-nwe-3-1', 'tailor' => 'v-nwe-4-1'],
    'CA'  => ['shelf' => 'v-ca-1-1', 'mill' => 'v-ca-1-2', 'inn' => 'v-ca-1-3', 'workshop' => 'v-ca-2-1', 'road' => 'v-ca-3-1', 'tailor' => 'v-ca-4-1'],
    'CB'  => ['shelf' => 'v-cb-1-1', 'mill' => 'v-cb-4-1', 'inn' => 'v-cb-1-3', 'workshop' => 'v-cb-2-1', 'road' => 'v-cb-3-1', 'tailor' => 'v-cb-1-2'],
    'SA'  => ['shelf' => 'v-sa-1-1', 'mill' => 'v-sa-1-2', 'inn' => 'v-sa-2-1', 'workshop' => 'v-sa-2-2', 'road' => 'v-sa-3-1', 'tailor' => 'v-sa-4-2'],
];

/** Zone => [first, last] level above the region floor; the Maplewold has six zones of its own (5 the Fens, 6 the Ridge). */
const RW_ZONE_BANDS = [1 => [0, 4], 2 => [5, 9], 3 => [10, 14], 4 => [15, 19]];
const RW_ZONE_BANDS_NA = [1 => [0, 3], 2 => [4, 7], 3 => [8, 11], 5 => [10, 13], 6 => [12, 15], 4 => [15, 19]];

/** The master switch of the rework. */
function rw_on(): bool
{
    return setting('rework_on') === '1';
}

/** One player on a phone, nobody else around. */
function rw_solo(): bool
{
    return setting('solo_app') === '1';
}

/** Is a region still in the world? Every region until world5_prune() has run; then the five and the hub (code ''). */
function rw_code_kept(?string $code): bool
{
    return setting('world5_done') !== '1' || (string)$code === '' || isset(R5_FLOOR[(string)$code]);
}

/** 1..5 in play order; 1 for the hub or any other place. */
function rw_tier(?string $code): int
{
    $i = array_search((string)$code, R5, true);
    return $i === false ? 1 : $i + 1;
}

/** [lowest, highest] level of a zone. An unknown zone counts as zone 1; a region outside the five uses its own min_level as the floor. */
function rw_zone_band(string $code, int $zone): array
{
    $floor = R5_FLOOR[$code] ?? max(1, (int)q_val('SELECT min_level FROM regions WHERE code = ?', [$code]));
    $bands = $code === 'NA' ? RW_ZONE_BANDS_NA : RW_ZONE_BANDS;
    [$a, $b] = $bands[$zone] ?? $bands[1];
    return [$floor + $a, $floor + $b];
}

/** The level of a place: a lair = the top of its region, a delve = floor + 12, a town = the floor, all else the (rounded up) middle of its zone band. The hub is 1. */
function rw_place_level(int $locId): int
{
    static $memo = [];
    if (isset($memo[$locId])) return $memo[$locId];
    $r = q_one('SELECT g.code, z.zone_num, l.kind, (SELECT MIN(lm.kind) FROM landmarks lm WHERE lm.location_id = l.id) AS lm_kind
                FROM locations l JOIN regions g ON g.id = l.region_id LEFT JOIN zones z ON z.id = l.zone_id WHERE l.id = ?', [$locId]);
    if (!$r) return 1;
    $code = (string)$r['code'];
    $floor = rw_zone_band($code, 1)[0];
    $kind = (string)($r['lm_kind'] ?? $r['kind']);
    if ($kind === 'lair') $lv = $floor + 19;
    elseif ($kind === 'delve') $lv = $floor + 12;
    elseif ($r['zone_num'] === null) $lv = $floor;
    else { [$a, $b] = rw_zone_band($code, (int)$r['zone_num']); $lv = intdiv($a + $b + 1, 2); }
    return $memo[$locId] = $lv;
}

// ======================= Modules and hooks =======================

/** includes/<name>.php files that may answer hooks, in calling order. A missing file is skipped. They hold only const and function definitions. */
const RW_MODULES = ['levels', 'mend', 'crops5', 'garden5', 'solo', 'world5', 'place_unlocks', 'pfdeck', 'puzzle_pals', 'folk_state', 'morning', 'piece_stall',
    'pantry', 'crop_art', 'creatures_v2', 'onboard', 'tour'];

/** Load every module that exists, once. */
function rw_load_modules(): void
{
    static $done = false;
    if ($done) return;
    $done = true;   // first, so a module that calls a hook while loading cannot loop
    foreach (RW_MODULES as $m) if (is_file(__DIR__ . '/' . $m . '.php')) require_once __DIR__ . '/' . $m . '.php';
}

/** Filter chain: $value goes through every defined rwh_<name>__<module>($value, ...$args) in RW_MODULES order; the last answer comes back. */
function rw_hook(string $name, mixed $value, mixed ...$args): mixed
{
    rw_load_modules();
    foreach (RW_MODULES as $m) {
        $fn = 'rwh_' . $name . '__' . $m;
        if (function_exists($fn)) $value = $fn($value, ...$args);
    }
    return $value;
}

/** May I call this function of another slice? (modules loaded first; pfdeck brings pfboard and pfight along) */
function rw_fn(string $fn): bool
{
    rw_load_modules();
    return function_exists($fn);
}

// ======================= Settings =======================

/**
 * What the app runs with. first_run.php writes these over the installer's defaults (data/rw_tune.txt goes on top) before the player is made.
 * world5_done and world5_ruins are not here: world5.php sets them when its work is done.
 */
const RW_APP_SETTINGS = [
    'rework_on' => '1', 'solo_app' => '1', 'mend_on' => '1', 'mend_blocks_day' => '3', 'mend_cost_mul' => '100', 'garden5_on' => '1',
    'pf_flat' => '1', 'pfight_track' => '1', 'rail_on' => '1', 'one_clock' => '1',
    'xp_curve_base' => '50', 'xp_curve_line' => '25', 'xp_curve_square' => '3', 'max_level' => '100',
    'starting_coins' => '100', 'max_energy' => '31', 'energy_per_level' => '1', 'energy_regen_amount' => '0', 'trickle_energy_cap_pct' => '0',
    'season_epoch' => '2026-01-05',   // spring day 1 on a Monday, so week keys turn every 7th sleep
    'starter_items' => 'radish-seed:6,lettuce-seed:3,carrot-seed:3,pea-seed:3,worn-trowel:1,tin-watering-can:1,foraging-knife:1,plain-compost:2',
    'home_seed_qty' => '0', 'start_region' => 'NA', 'repair_min_level' => '1', 'ruins_assigned' => '1', 'first_week_on' => '0',
    'ppal_party' => '1', 'ppal_boons' => '1', 'pfight_statpieces' => '1', 'pz_barrel_open' => '1', 'pz_beds_open' => '1',
    'catfish_open' => '1', 'catfish_pet_shops_open' => '0', 'goals_on' => '0', 'friend_gifts_on' => '0', 'pmentor_on' => '0', 'social169_water_on' => '0',
    'nudges_on' => '0', 'sights_shared_on' => '0', 'puzzles_front' => '0', 'vote_url' => '', 'trek_open' => '0', 'gourmand_open' => '0',
    'pests_on' => '1', 'seals_open' => '0', 'road_fixed_below' => '999', 'stop_marks_open' => '1', 'fresh_hold_days' => '0', 'fresh_hold_level' => '1',
];

/** data/rw_tune.txt: [name => value]. Lines "name|value", # starts a comment. */
function rw_tune(): array
{
    static $t = null;
    if ($t !== null) return $t;
    $t = [];
    foreach (@file(__DIR__ . '/data/rw_tune.txt', FILE_IGNORE_NEW_LINES) ?: [] as $l) {
        if ($l === '' || $l[0] === '#' || !str_contains($l, '|')) continue;
        [$k, $v] = array_map('trim', explode('|', $l, 2));
        if (preg_match('/^[a-z0-9_]+$/', $k)) $t[$k] = $v;
    }
    return $t;
}

/** The app's settings with the tuning file on top. */
function rw_app_settings(): array
{
    return rw_tune() + RW_APP_SETTINGS;
}

/** One number of a setting that holds five, one per region in R5 order ("2,3,5,7,9"): rw_by_region('mend_energy', 'CA') = 5.0. */
function rw_by_region(string $name, ?string $code): float
{
    $v = array_map('trim', explode(',', setting($name)));
    return (float)($v[rw_tier($code) - 1] ?? end($v));
}

/** Settings that are new with the rework. The defaults keep the website as it was; the tuning numbers default to data/rw_tune.txt, so they count while the installer runs too. */
function rework_settings_schema(): array
{
    $t = rw_tune();
    $sw = fn(string $label): array => ['label' => 'Rework: ' . $label, 'type' => 'select', 'default' => '0', 'options' => ['0' => 'Off', '1' => 'On']];
    $int = fn(string $label, string $k, int $d, int $min, int $max): array => ['label' => 'Rework: ' . $label, 'type' => 'int', 'default' => (string)($t[$k] ?? $d), 'min' => $min, 'max' => $max];
    $txt = fn(string $label, string $k, string $d): array => ['label' => 'Rework: ' . $label, 'type' => 'text', 'default' => (string)($t[$k] ?? $d)];
    return [
        'rework_on'       => $sw('the five regions, mending and all that hangs on it (master switch; made for a fresh save)'),
        'solo_app'        => $sw('one player on a phone (hides what needs other players)'),
        'world5_done'     => $sw('the world is cut to five regions (set by the game, once)'),
        'world5_ruins'    => $sw('the ruin flags are right (set by the game, once)'),
        'mend_on'         => $sw('mending a place in four steps'),
        'garden5_on'      => $sw('the garden scene and its rules'),
        'pf_flat'         => $sw('the flat fight board'),
        'rail_on'         => $sw('the left rail on a sideways phone'),
        'one_clock'       => $sw('one clock: dates follow the gnome\'s own days (needs the one-player switch)'),
        'mend_blocks_day' => $int('work blocks a game day, over all places', 'mend_blocks_day', 3, 1, 24),
        'mend_cost_mul'   => $int('Petal cost of mending, percent', 'mend_cost_mul', 100, 0, 1000),
        'mend_energy'     => $txt('energy of one work block, by region (5 numbers)', 'mend_energy', '2,3,5,7,9'),
        'xp_curve_base'   => $int('XP curve, fixed part', 'xp_curve_base', 50, 0, 100000),
        'xp_curve_line'   => $int('XP curve, part per level', 'xp_curve_line', 25, 0, 100000),
        'xp_curve_square' => $int('XP curve, part per level squared', 'xp_curve_square', 3, 0, 1000),
        'price_t'         => $txt('produce price factor T, by region (5 numbers)', 'price_t', '1,1.6,2.4,3.4,4.5'),
        'share_steps'     => $txt('XP of Clear, Build, Stock, Bring home, in percent of a level', 'share_steps', '8,15,12,15'),
        'share_haven'     => $txt('XP of the two haven steps, in percent of a level', 'share_haven', '10,13'),
        'share_great'     => $int('XP of one Great Repair stage, in percent of a level', 'share_great', 30, 0, 1000),
        'share_fight'     => $txt('Least XP of a won fight, in percent of a level: seen off, calmed', 'share_fight', '6,10'),
        'share_fight_top' => $txt('The same at level 100', 'share_fight_top', '2,3'),
        'share_beats'     => $txt('XP of the 25, 50, 75, 100% beats, in percent of a level', 'share_beats', '20,30,40,60'),
    ];
}

// ======================= One clock =======================

/** The signed-in gnome's own game date (game day 1 = spring day 1 = season_epoch; the date turns with a sleep, not at midnight). Null without a gnome: use the real clock then. */
function rw_game_date(string $fmt): ?string
{
    static $busy = false;
    if ($busy || empty($GLOBALS['CURRENT_USER']['id']) || !function_exists('gclock_me')) return null;
    $busy = true;   // gclock_me() must never come back here through hollow_date()
    try { $s = gclock_me(); } finally { $busy = false; }
    if (!$s) return null;
    return gmdate($fmt, hollow_day_number($s['date']) * 86400 + ($s['minute'] % 1440) * 60);
}

/** hollow_date() without a timestamp follows the gnome. */
function rw_one_clock(): bool
{
    return rw_solo() && setting('one_clock') === '1';
}

// ======================= Page assets =======================

/** page => css and js files in assets/ ('*' = every page). Each is printed when it exists. */
const RW_ASSETS = [
    '*' => ['dock-side.css', 'rework-pages.css', 'paper5.css', 'tour5.css', 'polish5.css', 'puzzle5.css'],
    'garden.php' => ['garden5.css', 'garden5.js', 'garden5-build.js'],
    'adventure.php' => ['pfflat.css', 'pfflat.js', 'trail5.css'],
    'here.php' => ['mend.css', 'mend5.css', 'mend.js'],
    'mending.php' => ['mend.css', 'mend5.css'],
    'rainbarrel.php' => ['mend5.css', 'mendbarrel.js'],
    'book.php' => ['book5.css', 'journey5.css'],
    'world.php' => ['trail5.css'],
    'shop.php' => ['shop5.css'],
    'keeper.php' => ['keeper5.css'],
];

/** The link and script tags of this page (layout.php prints them last in the head, so they win over the older sheets). */
function rw_assets_html(string $page): string
{
    if (!rw_on()) return '';
    $h = '';
    foreach (array_merge(RW_ASSETS['*'], RW_ASSETS[$page] ?? []) as $f) {
        $path = dirname(__DIR__) . '/assets/' . $f;
        if (!is_file($path)) continue;
        $src = e(url('assets/' . $f . '?v=' . APP_VERSION . '-' . filemtime($path)));
        $h .= str_ends_with($f, '.js') ? '<script src="' . $src . '" defer></script>' : '<link rel="stylesheet" href="' . $src . '">';
    }
    return $h . ($h !== '' ? "\n" : '');
}
