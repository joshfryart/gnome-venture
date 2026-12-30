<?php
declare(strict_types=1);
/**
 * Rest stops, v1.0.0 wave 1: "Every stop is somewhere."
 *
 * Every road village is a STOP TYPE (market hamlet, mill, inn, shrine, jetty, herb croft, workshop, orchard, ferry, watchtower,
 * hot spring, campfire). The type is worked out from the village's landscape (stable, never changes) unless the admin sets
 * locations.stop_type. Each type has a pool of ACTIVITIES (stop_acts: ~50 mini-choices with stat checks, trades, rests, tales and
 * tiny games). 2.8.64: each activity once a game day at each stop (stop_done_today; 2.8.60 removed the old per-visit slots, daily caps and "tired" halving, and they stay gone).
 * Time matters: an activity can need a part of the day, a season or the weather (the Hollow clock, hollow_clock.php).
 * Everything is data (includes/data/stops.txt, stop_acts.txt, stop_tiers.txt, stop_sets.txt, stop_chat.txt), copied into tables on
 * upgrade_100_stops() and editable in Admin. Villagers, errands and friendship: stop_folk.php. Stamps: stop_pass.php. Adopt: stop_adopt.php.
 */

require_once __DIR__ . '/garden_logic.php';   // UserError, spend_energy
require_once __DIR__ . '/hollow_clock.php';
require_once __DIR__ . '/events.php';   // apply_event_effect (energy, buffs)

require_once __DIR__ . '/folk_names.php';   // the rework: no two folk of a region with one first name
require_once __DIR__ . '/stop_living.php';
require_once __DIR__ . '/stop_marks.php';   // lasting marks, behind stop_marks_open
require_once __DIR__ . '/stop_mark_hooks.php';
require_once __DIR__ . '/stop_jobs.php';   // stop jobs: the fixed menu and the repair job of a village or haven, behind stop_jobs_on

const STOP_DP_WORDS = ['dawn' => 'at dawn', 'day' => 'by day', 'dusk' => 'at dusk', 'night' => 'at night'];
const STOP_WEATHER_WORDS = ['sun' => 'sunny', 'cloud' => 'cloudy', 'rain' => 'rainy', 'storm' => 'stormy', 'frost' => 'frosty', 'heat' => 'hot', 'wind' => 'windy', 'fog' => 'foggy', 'snow' => 'snowy'];

// ---------------------------------------------------------------- schema

function stops100_schema(string $PK, string $ID, string $END): array
{
    $t = [];
    $t[] = "CREATE TABLE IF NOT EXISTS stop_types (
        id $PK,
        slug VARCHAR(20) NOT NULL UNIQUE,
        icon VARCHAR(12) NOT NULL DEFAULT '🪧',
        name VARCHAR(60) NOT NULL,
        hue INT NOT NULL DEFAULT 100,
        landscapes VARCHAR(190) NOT NULL DEFAULT 'any',
        roles VARCHAR(190) NOT NULL DEFAULT '',
        ambience TEXT NULL,
        intro TEXT NULL,
        active INT NOT NULL DEFAULT 1
    )$END";
    $t[] = "CREATE TABLE IF NOT EXISTS stop_acts (
        id $PK,
        slug VARCHAR(40) NOT NULL UNIQUE,
        name VARCHAR(80) NOT NULL,
        icon VARCHAR(12) NOT NULL DEFAULT '✨',
        types VARCHAR(190) NOT NULL DEFAULT 'any',
        cond VARCHAR(190) NOT NULL DEFAULT '-',
        tier INT NOT NULL DEFAULT 0,
        kind VARCHAR(12) NOT NULL DEFAULT 'check',
        energy INT NOT NULL DEFAULT 0,
        spec TEXT NULL,
        win TEXT NULL,
        lose TEXT NULL,
        blurb TEXT NULL,
        line_win TEXT NULL,
        line_lose TEXT NULL,
        active INT NOT NULL DEFAULT 1
    )$END";
    // v2.0.78: progress that lasts between visits: a tended chore (per stop) or a collection (location_id 0 = the whole region)
    $t[] = "CREATE TABLE IF NOT EXISTS stop_prog (
        user_id $ID NOT NULL,
        location_id $ID NOT NULL,
        k VARCHAR(60) NOT NULL,
        n INT NOT NULL DEFAULT 0,
        data TEXT NULL,
        updated_at DATETIME NOT NULL,
        PRIMARY KEY (user_id, location_id, k)
    )$END";
    $t[] = "CREATE TABLE IF NOT EXISTS stop_log (
        id $PK,
        user_id $ID NOT NULL,
        location_id $ID NOT NULL,
        visit_key VARCHAR(25) NOT NULL,
        day VARCHAR(10) NOT NULL,
        act VARCHAR(40) NOT NULL,
        kind VARCHAR(12) NOT NULL DEFAULT 'check',
        note VARCHAR(190) NULL,
        at DATETIME NOT NULL,
        UNIQUE (user_id, location_id, visit_key, act)
    )$END";
    $t[] = "CREATE TABLE IF NOT EXISTS stop_folk (
        id $PK,
        location_id $ID NOT NULL,
        slot INT NOT NULL DEFAULT 1,
        name VARCHAR(60) NOT NULL,
        species VARCHAR(40) NOT NULL DEFAULT 'Hedgehog',
        personality VARCHAR(20) NOT NULL DEFAULT 'Cheerful',
        role VARCHAR(40) NOT NULL DEFAULT '',
        bio TEXT NULL,
        active INT NOT NULL DEFAULT 1,
        UNIQUE (location_id, slot)
    )$END";
    $t[] = "CREATE TABLE IF NOT EXISTS stop_friend (
        user_id $ID NOT NULL,
        folk_id $ID NOT NULL,
        points INT NOT NULL DEFAULT 0,
        talks INT NOT NULL DEFAULT 0,
        last_talk VARCHAR(10) NULL,
        gifts INT NOT NULL DEFAULT 0,
        PRIMARY KEY (user_id, folk_id)
    )$END";
    $t[] = "CREATE TABLE IF NOT EXISTS stop_errands (
        id $PK,
        user_id $ID NOT NULL,
        folk_id $ID NOT NULL,
        kind VARCHAR(10) NOT NULL,
        item_id $ID NULL,
        qty INT NOT NULL DEFAULT 0,
        target_folk_id $ID NULL,
        coins INT NOT NULL DEFAULT 0,
        xp INT NOT NULL DEFAULT 0,
        status VARCHAR(10) NOT NULL DEFAULT 'active',
        offered_day VARCHAR(10) NOT NULL,
        expires_day VARCHAR(10) NOT NULL,
        done_at DATETIME NULL,
        created_at DATETIME NOT NULL,
        UNIQUE (user_id, folk_id, offered_day)
    )$END";
    $t[] = "CREATE TABLE IF NOT EXISTS stop_stamps (
        user_id $ID NOT NULL,
        location_id $ID NOT NULL,
        first_at DATETIME NOT NULL,
        visits INT NOT NULL DEFAULT 1,
        PRIMARY KEY (user_id, location_id)
    )$END";
    $t[] = "CREATE TABLE IF NOT EXISTS stop_sets (
        id $PK,
        scope VARCHAR(10) NOT NULL DEFAULT 'total',
        target VARCHAR(20) NOT NULL DEFAULT '',
        need INT NOT NULL DEFAULT 0,
        reward VARCHAR(190) NOT NULL DEFAULT '',
        title VARCHAR(60) NULL,
        label VARCHAR(120) NOT NULL DEFAULT '',
        active INT NOT NULL DEFAULT 1
    )$END";
    $t[] = "CREATE TABLE IF NOT EXISTS stop_set_claims (
        user_id $ID NOT NULL,
        set_id $ID NOT NULL,
        at DATETIME NOT NULL,
        PRIMARY KEY (user_id, set_id)
    )$END";
    $t[] = "CREATE TABLE IF NOT EXISTS stop_tiers (
        id $PK,
        tier INT NOT NULL UNIQUE,
        name VARCHAR(60) NOT NULL,
        icon VARCHAR(12) NOT NULL DEFAULT '🪑',
        needs VARCHAR(190) NOT NULL DEFAULT '',
        gives TEXT NULL,
        plaque VARCHAR(190) NULL
    )$END";
    $t[] = "CREATE TABLE IF NOT EXISTS stop_tier_themes (
        id $PK,
        stop_type VARCHAR(20) NOT NULL,
        tier INT NOT NULL,
        name VARCHAR(60) NOT NULL,
        icon VARCHAR(12) NOT NULL DEFAULT '🪑',
        needs VARCHAR(190) NOT NULL DEFAULT '',
        gives TEXT NULL,
        plaque VARCHAR(190) NULL,
        UNIQUE (stop_type, tier)
    )$END";
    $t[] = "CREATE TABLE IF NOT EXISTS stop_adoptions (
        id $PK,
        location_id $ID NOT NULL UNIQUE,
        user_id $ID NULL,
        founder_id $ID NULL,
        tier INT NOT NULL DEFAULT 0,
        pool TEXT NULL,
        adopted_at DATETIME NOT NULL,
        perk_day VARCHAR(10) NULL
    )$END";
    // lasting marks (stop_marks.php): a bar that reached 100, for good; perk_key is the perk earned then (data/stop_perks.txt)
    $t[] = "CREATE TABLE IF NOT EXISTS stop_marks (
        user_id $ID NOT NULL,
        location_id $ID NOT NULL,
        bar VARCHAR(8) NOT NULL,
        perk_key VARCHAR(40) NOT NULL DEFAULT '',
        filled_on VARCHAR(10) NOT NULL,
        latched_at DATETIME NOT NULL,
        kept INT NOT NULL DEFAULT 0,
        PRIMARY KEY (user_id, location_id, bar)
    )$END";
    // lasting marks: a daily charge taken (one row per perk per game day; perk_key 'a4' = the A4 coins given that day)
    $t[] = "CREATE TABLE IF NOT EXISTS stop_mark_use (
        user_id $ID NOT NULL,
        day VARCHAR(10) NOT NULL,
        perk_key VARCHAR(40) NOT NULL,
        used INT NOT NULL DEFAULT 1,
        PRIMARY KEY (user_id, day, perk_key)
    )$END";
    // lasting marks: what a gnome paid the last time it bought each item (No Bargain Without Tea; stop_mark_flags.php), written only while marks are on
    $t[] = "CREATE TABLE IF NOT EXISTS mark_last_buy (
        user_id $ID NOT NULL,
        item_id $ID NOT NULL,
        total INT NOT NULL DEFAULT 0,
        qty INT NOT NULL DEFAULT 1,
        day VARCHAR(10) NOT NULL,
        PRIMARY KEY (user_id, item_id)
    )$END";
    // lasting marks s6b: four small logs the info flags read (stop_mark_flags_b.php); written only while marks are on
    require_once __DIR__ . '/stop_mark_flags_b.php';
    foreach (mkf_b_schema($ID, $END) as $sql) $t[] = $sql;
    // 2.8.100 town states (town_states.php): the best state a gnome reached for a region's town (0 Run low, 1 Mending, 2 Thriving), written only when it rises
    $t[] = "CREATE TABLE IF NOT EXISTS town_state_best (
        user_id $ID NOT NULL,
        region_id $ID NOT NULL,
        state INT NOT NULL DEFAULT 0,
        r_best INT NOT NULL DEFAULT 0,
        updated_at DATETIME NOT NULL,
        PRIMARY KEY (user_id, region_id)
    )$END";
    // 2.8.100 the back room: what a gnome took from behind the counter of a town shop row on one of its own game days
    $t[] = "CREATE TABLE IF NOT EXISTS town_backroom (
        user_id $ID NOT NULL,
        stock_id $ID NOT NULL,
        day VARCHAR(10) NOT NULL,
        n INT NOT NULL DEFAULT 0,
        PRIMARY KEY (user_id, stock_id, day)
    )$END";
    $i = [
        'CREATE INDEX idx_stoplog_day ON stop_log (user_id, day)',
        'CREATE INDEX idx_stopfriend_folk ON stop_friend (folk_id)',
        'CREATE INDEX idx_stoperr_user ON stop_errands (user_id, status)',
        'CREATE INDEX idx_stopadopt_user ON stop_adoptions (user_id)',
        'CREATE INDEX idx_stoperr_target ON stop_errands (target_folk_id)',
        'CREATE INDEX idx_stopmarks_perk ON stop_marks (user_id, perk_key)',
        'CREATE UNIQUE INDEX uq_stopsets ON stop_sets (scope, target, need)',   // v1.0.0: the import is check-then-insert; this stops a double run duplicating the sets
    ];
    $c = [['locations', 'stop_type', 'VARCHAR(20) NULL'], ['stop_friend', 'last_gift', 'VARCHAR(10) NULL'], ['stop_acts', 'region', 'VARCHAR(80) NULL'], ['stop_adoptions', 'upkeep_month', 'VARCHAR(7) NULL'], ['stop_adoptions', 'upkeep_pool', 'TEXT NULL'], ['shop_stock', 'min_town_state', 'INT NOT NULL DEFAULT 0']];   // 2.8.100: the far shelf (town_states.php): a row shown only from this town state up (0 = always)   // v2.0.78: region = comma list of region codes the activity belongs to (blank = anywhere)   // v2.0.77: last_gift = one gift a day per villager   // v1.0.0: admin-set stop type (blank = worked out from the landscape)
    return [$t, $i, $c];
}

// ---------------------------------------------------------------- data

/** Lines of a stops data file: pipe-separated, # comments. */
function stops_file_rows(string $file): array
{
    $out = [];
    $path = __DIR__ . '/data/' . $file;
    if (!is_file($path)) return $out;
    foreach (folk_new_lines(file($path, FILE_IGNORE_NEW_LINES)) as $line) {
        $line = trim($line);
        if ($line === '' || $line[0] === '#') continue;
        $out[] = array_map('trim', explode('|', $line));
    }
    return $out;
}

/** Copy the data files into the tables (adds what is missing; never overwrites an admin's edit). Returns rows added. */
function stops_import_data(): int
{
    $n = 0;
    foreach (stops_file_rows('stops.txt') as $r) {
        if (count($r) < 8 || q_val('SELECT 1 FROM stop_types WHERE slug = ?', [$r[0]])) continue;
        db_insert('stop_types', ['slug' => $r[0], 'icon' => $r[1], 'name' => $r[2], 'hue' => (int)$r[3], 'landscapes' => $r[4], 'roles' => $r[5], 'ambience' => $r[6], 'intro' => $r[7]]);
        $n++;
    }
    foreach (stops_file_rows('stop_acts.txt') as $r) {
        if (count($r) < 12 || q_val('SELECT 1 FROM stop_acts WHERE slug = ?', [$r[0]])) continue;
        db_insert('stop_acts', ['slug' => $r[0], 'name' => $r[1], 'icon' => $r[2], 'types' => $r[3], 'cond' => $r[4], 'tier' => (int)$r[5], 'kind' => $r[6], 'energy' => (int)$r[7],
            'spec' => $r[8], 'win' => $r[9], 'lose' => $r[10], 'blurb' => $r[11], 'line_win' => $r[12] ?? '', 'line_lose' => $r[13] ?? '']);
        $n++;
    }
    foreach (stops_file_rows('stop_tiers.txt') as $r) {
        if (count($r) < 6 || q_val('SELECT 1 FROM stop_tiers WHERE tier = ?', [(int)$r[0]])) continue;
        db_insert('stop_tiers', ['tier' => (int)$r[0], 'name' => $r[1], 'icon' => $r[2], 'needs' => $r[3], 'gives' => $r[4], 'plaque' => $r[5]]);
        $n++;
    }
    $n += stops_import_themes();
    $n += stops_import_regional();
    foreach (stops_file_rows('stop_sets.txt') as $r) {
        if (count($r) < 6 || q_val('SELECT 1 FROM stop_sets WHERE scope = ? AND target = ? AND need = ?', [$r[0], $r[1], (int)$r[2]])) continue;
        try { db_insert('stop_sets', ['scope' => $r[0], 'target' => $r[1], 'need' => (int)$r[2], 'reward' => $r[3], 'title' => $r[4] !== '' ? $r[4] : null, 'label' => $r[5]]); $n++; }
        catch (PDOException $e) { /* made by another request */ }
    }
    // one set per region: every road stop of the region
    foreach (q('SELECT code, gnomish_name FROM regions ORDER BY id')->fetchAll() as $rg) {
        if (q_val("SELECT 1 FROM stop_sets WHERE scope = 'region' AND target = ?", [$rg['code']])) continue;
        try { db_insert('stop_sets', ['scope' => 'region', 'target' => $rg['code'], 'need' => 0, 'reward' => 'c=250,xp=40,item=rope:2', 'title' => 'Rambler of ' . $rg['gnomish_name'], 'label' => 'Every rest stop in ' . $rg['gnomish_name']]); $n++; }
        catch (PDOException $e) { /* made by another request */ }
    }
    return $n;
}

/**
 * v2.0.77: the themed upgrades (stop_tier_themes.txt + the tt_ activities in stop_acts.txt). Adds what is missing, then (once) switches
 * off the plain bench / stall / well / table. Runs on fresh installs (stops_import_data) and once on upgrade (boot step stop_themes).
 */
function stops_import_themes(): int
{
    $n = 0;
    foreach (stops_file_rows('stop_acts.txt') as $r) {
        if (!str_starts_with($r[0], 'tt_') || count($r) < 12 || q_val('SELECT 1 FROM stop_acts WHERE slug = ?', [$r[0]])) continue;
        db_insert('stop_acts', ['slug' => $r[0], 'name' => $r[1], 'icon' => $r[2], 'types' => $r[3], 'cond' => $r[4], 'tier' => (int)$r[5], 'kind' => $r[6], 'energy' => (int)$r[7],
            'spec' => $r[8], 'win' => $r[9], 'lose' => $r[10], 'blurb' => $r[11], 'line_win' => $r[12] ?? '', 'line_lose' => $r[13] ?? '']);
        $n++;
    }
    foreach (stops_file_rows('stop_tier_themes.txt') as $r) {   // v2.0.77 themed upgrades per kind of stop
        if (count($r) < 7 || q_val('SELECT 1 FROM stop_tier_themes WHERE stop_type = ? AND tier = ?', [$r[0], (int)$r[1]])) continue;
        try { db_insert('stop_tier_themes', ['stop_type' => $r[0], 'tier' => (int)$r[1], 'name' => $r[2], 'icon' => $r[3], 'needs' => $r[4], 'gives' => $r[5], 'plaque' => $r[6]]); $n++; }
        catch (PDOException $e) { /* made by another request */ }
    }
    if (setting('stop_themes_v1') !== '1') {   // v2.0.77: the plain bench / stall / well / table give way to the themed ones (once; an admin can switch them back on)
        q("UPDATE stop_acts SET active = 0 WHERE slug IN ('bench_rest', 'trader_stall', 'wishing_well', 'long_table')");
        q("DELETE FROM settings WHERE name = 'stop_themes_v1'");
        db_insert('settings', ['name' => 'stop_themes_v1', 'value' => '1']);
        stop_acts(true);
    }
    stop_acts(true);
    return $n;
}

/**
 * v2.0.78: the regional activities (stop_acts_regional.txt) and the content waves (stop_acts_waves.txt): same columns as stop_acts.txt plus a region code list (blank = any region). Adds what is missing.
 * Stop jobs: also the signature and special acts of data/stop_acts_sig.txt (slugs sg_...). They are rows like any other, but stop_pool() offers one only where data/stop_menu.txt names it.
 */
function stops_import_regional(): int
{
    $n = 0;
    foreach (array_merge(stops_file_rows('stop_acts_regional.txt'), stops_file_rows('stop_acts_waves.txt'), stops_file_rows('stop_acts_living.txt'), stops_file_rows('stop_acts_sig.txt')) as $r) {
        if (count($r) < 12 || q_val('SELECT 1 FROM stop_acts WHERE slug = ?', [$r[0]])) continue;
        try {
            db_insert('stop_acts', ['slug' => $r[0], 'name' => $r[1], 'icon' => $r[2], 'types' => $r[3], 'cond' => $r[4], 'tier' => (int)$r[5], 'kind' => $r[6], 'energy' => (int)$r[7],
                'spec' => $r[8], 'win' => $r[9], 'lose' => $r[10], 'blurb' => $r[11], 'line_win' => $r[12] ?? '', 'line_lose' => $r[13] ?? '', 'region' => ($r[14] ?? '') !== '' ? $r[14] : null]);
            $n++;
        } catch (PDOException $e) { /* made by another request */ }
    }
    stop_acts(true);
    return $n;
}

/** The nine regional contests whose blurb listed the moves the wrong way round (slug => [old blurb, new blurb]); stop_do() plays each move as beating the one before it. */
const STOP_CONTEST_BLURB_FIX = [
    'r_ca_top_spinning' => ['The children of the plaza wind their wooden tops with string and fling them at a chalk ring. A long spin outlasts a hop, a hop leaps a bump, and a bump knocks over a long spin.',
        'The children of the plaza wind their wooden tops with string and fling them at a chalk ring. A hop lands on a long spin, a bump tips over a hop, and a long spin outlasts a bump.'],
    'r_ca_hawk_lizard' => ['A hand game from the Cactusbristle Barrens. The hawk catches the lizard, the lizard hides under the cactus, and the cactus pricks the hawk.',
        'A hand game from the Cactusbristle Barrens. The lizard slips away from the hawk, the cactus pricks the lizard, and the hawk perches on the cactus.'],
    'r_sa_ombu_hands' => ['The ranch hands play this one on the bench under the lone ombú tree, on three. The ombú shelters you from the wind, the wind flattens the thistle, and the thistle creeps in under the ombú.',
        'The ranch hands play this one on the bench under the lone ombú tree, on three. The wind shakes the ombú, the thistle rides the wind, and the ombú shades out the thistle.'],
    'r_sa_ant_leaf_rain' => ['A hand game the forest children play under the dripping canopy. The ant carries off the leaf, the leaf shelters from the raindrop, and the raindrop washes away the ant.',
        'A hand game the forest children play under the dripping canopy. The leaf falls on the ant, the raindrop knocks down the leaf, and the ant drinks up the raindrop.'],
    'r_nwe_downs_kites' => ['When the wind comes over the downs, everyone with a kite climbs the tower hill. A loop tangles a dive, a dive cuts under a soar, and a soar rises over a loop.',
        'When the wind comes over the downs, everyone with a kite climbs the tower hill. A dive cuts through a loop, a soar rises over a dive, and a loop tangles a soar.'],
    'r_csa_kite_duel' => ['The kite-flyers challenge you from the windy ridge. A dive beats a climb, a climb beats a swerve, and a swerve beats a dive. Strings only tangle sometimes.',
        'The kite-flyers challenge you from the windy ridge. A climb beats a dive, a swerve beats a climb, and a dive beats a swerve. Strings only tangle sometimes.'],
    'r_csa_apricot_stones' => ['While they wait, travellers play with dried apricot stones from the mountain orchards. A flick beats a spin, a spin beats a scatter, and a scatter beats a flick.',
        'While they wait, travellers play with dried apricot stones from the mountain orchards. A spin beats a flick, a scatter beats a spin, and a flick beats a scatter.'],
    'r_ea_knucklebones' => ['Caravan folk toss little carved knucklebones on a blanket, and the way they land makes a camel, a horse or a sheep. A camel outlasts a horse, a horse outruns a sheep, and a sheep out-stubborns a camel.',
        'Caravan folk toss little carved knucklebones on a blanket, and the way they land makes a camel, a horse or a sheep. A horse outruns a camel, a sheep out-stubborns a horse, and a camel outlasts a sheep.'],
    'r_oc_cowrie_knucklebones' => ['Played on the verandah steps with five smooth cowrie shells. A toss beats a scoop, a scoop beats a catch, and a catch beats a toss. The grandmothers are terrifyingly good.',
        'Played on the verandah steps with five smooth cowrie shells. A scoop beats a toss, a catch beats a scoop, and a toss beats a catch. The grandmothers are terrifyingly good.'],
];

/**
 * An existing world keeps its stop_acts rows, so the corrected blurbs of data/stop_acts_regional.txt (a new world reads the file) are written
 * here: only onto a row that still holds the old blurb exactly, so an admin edit is kept. Returns the rows changed. Once per world (bootstrap.php,
 * marker stop_contest_blurbs_v).
 */
function stop_contest_blurbs_fix(): int
{
    $n = 0;
    foreach (STOP_CONTEST_BLURB_FIX as $slug => [$was, $now]) $n += q('UPDATE stop_acts SET blurb = ? WHERE slug = ? AND blurb = ?', [$now, $slug, $was])->rowCount();
    stop_acts(true);
    return $n;
}

/** @return array<string, array> stop types by slug (active only) */
function stop_types(bool $reload = false): array
{
    static $cache = null;
    if ($cache === null || $reload) {
        $cache = [];
        foreach (q('SELECT * FROM stop_types WHERE active = 1 ORDER BY id')->fetchAll() as $r) $cache[$r['slug']] = $r;
    }
    return $cache;
}

/** @return array<string, array> activities by slug (active only) */
function stop_acts(bool $reload = false): array
{
    static $cache = null;
    if ($cache === null || $reload) {
        $cache = [];
        foreach (q('SELECT * FROM stop_acts WHERE active = 1 ORDER BY id')->fetchAll() as $r) $cache[$r['slug']] = $r;
    }
    return $cache;
}

function stop_region_code(array $loc): string
{
    static $codes = [];
    $rid = (int)($loc['region_id'] ?? 0);
    if (!$rid) return '';
    return $codes[$rid] ??= (string)q_val('SELECT code FROM regions WHERE id = ?', [$rid]);
}

// ---------------------------------------------------------------- stop types

/** Work out a village's type from its landscape and name: stable. $avoid = types already used by its neighbours (tried last). */
function stop_derive_type(array $loc, array $avoid = [], array $counts = []): string
{
    $types = stop_types();
    if (!$types) return 'camp';
    $land = (string)($loc['landscape'] ?? '');
    $fit = [];
    foreach ($types as $slug => $t) {
        $ls = array_map('trim', explode(',', (string)$t['landscapes']));
        $w = in_array($land, $ls, true) || in_array('any', $ls, true) ? 3 : 0;
        if ($w > 0) $fit[$slug] = $w;
    }
    if (!$fit) $fit = array_fill_keys(array_keys($types), 1);
    // weighted order from the name: highest hash-weighted score first
    $score = [];
    foreach ($fit as $slug => $w) $score[$slug] = ((crc32('stop|' . ($loc['slug'] ?? $loc['name'] ?? '') . '|' . $slug) % 1000) + 1) * $w / (1 + 0.5 * ($counts[$slug] ?? 0));
    arsort($score);
    foreach (array_keys($score) as $slug) if (!in_array($slug, $avoid, true)) return $slug;
    return (string)array_key_first($score);
}

/** The type of a stop: the admin's choice, or the stored/derived one. */
function stop_type_of(array $loc): string
{
    $types = stop_types();
    $t = (string)($loc['stop_type'] ?? '');
    if ($t !== '' && isset($types[$t])) return $t;
    if (($loc['kind'] ?? 'village') !== 'village' && stop_marks_on() && ($t = mark_place_type($loc)) !== '') return $t;   // a market town or haven as a stop
    return stop_derive_type($loc);
}

/** Header art for a stop type: scenes/stop-<type>.png, or the market hamlet's picture when that type has no file (e.g. a type added in Admin). '' if neither exists. */
function stop_art_file(string $type, string $state = 'fixed'): string
{
    $dir = __DIR__ . '/../assets/img/scenes/';
    if (in_array($state, ['ruin', 'work'], true) && preg_match('/^[a-z0-9_-]+$/', $type) && is_file($dir . 'stop-' . $type . '-' . $state . '.png')) return 'stop-' . $type . '-' . $state . '.png';   // 2.8.101 stop art states: the drawn twin, else the fixed file below
    if (preg_match('/^[a-z0-9_-]+$/', $type) && is_file($dir . 'stop-' . $type . '.png')) return 'stop-' . $type . '.png';
    return is_file($dir . 'stop-market.png') ? 'stop-market.png' : '';
}

/** v2.0.67: picture names for the Do-tab felt cards (assets/img/acts/act-<name>.png): one per activity kind, a few activities get a closer one. */
const STOP_ACT_ART_KIND = ['rest' => 'rest', 'check' => 'hand', 'pick' => 'shells', 'power' => 'ringtoss', 'lore' => 'story', 'gossip' => 'chat',
    'seedswap' => 'seeds', 'swap' => 'swap', 'buy' => 'basket', 'snack' => 'basket',
    'craft' => 'craft', 'collect' => 'collect', 'tend' => 'tend', 'contest' => 'contest'];   // v2.0.78: PLACEHOLDER pictures until drawn (claude/todo-art-variety.md)
const STOP_ACT_ART_SLUG = ['firewood' => 'fire', 'signal_fire' => 'fire', 'cast_a_line' => 'rod', 'night_fishing' => 'rod', 'ice_hole' => 'rod', 'oar_ferry' => 'rod',
    'pick_herbs' => 'forage', 'mushroom_rain' => 'forage', 'moss_tend' => 'forage', 'blossom_walk' => 'forage', 'saw_planks' => 'axe', 'dress_stone' => 'pick',
    'chores' => 'basket', 'porter' => 'basket', 'drying_day' => 'basket', 'shake_tree' => 'basket', 'notice_riddle' => 'chat', 'toll_talk' => 'chat', 'haggle' => 'chat',
    'rainy_stories' => 'story', 'wishing_well' => 'bucket', 'make_wish' => 'bucket', 'skim_stones' => 'ringtoss'];

/** Card art for a stop activity: the activity's own picture, else its kind's, else the generic signpost. Returns a path from the web root ('' only if even the fallback is gone). */
function stop_act_art(string $kind, string $slug = ''): string
{
    $dir = __DIR__ . '/../assets/img/acts/';
    foreach ([preg_match('/^[a-z0-9_]+$/', $slug) ? $slug : '', STOP_ACT_ART_SLUG[$slug] ?? '', STOP_ACT_ART_KIND[$kind] ?? '', 'any'] as $n) {   // v2.0.78: an activity's own picture is act-<slug>.png, drop it in and it is used
        if ($n !== '' && is_file($dir . 'act-' . $n . '.png')) return 'assets/img/acts/act-' . $n . '.png';
    }
    return '';
}

/** v2.0.82: the popover's animation strip for an activity: act-<name>-anim.png along the same fallback chain as stop_act_art(). '' unless the file exists. */
function stop_act_anim(string $kind, string $slug = ''): string
{
    $dir = __DIR__ . '/../assets/img/acts/';
    foreach ([preg_match('/^[a-z0-9_]+$/', $slug) ? $slug : '', STOP_ACT_ART_SLUG[$slug] ?? '', STOP_ACT_ART_KIND[$kind] ?? '', 'any'] as $n) {
        if ($n !== '' && is_file($dir . 'act-' . $n . '-anim.png')) return 'assets/img/acts/act-' . $n . '-anim.png';
    }
    return '';
}

/** Fill locations.stop_type for every village that has none, so that neighbours in a zone differ where they can. Returns how many. */
function stop_assign_all(): int
{
    $n = 0;
    $used = [];
    $counts = [];
    $road = array_fill_keys(array_map('intval', q("SELECT a_id FROM routes WHERE kind = 'road' UNION SELECT b_id FROM routes WHERE kind = 'road'")->fetchAll(PDO::FETCH_COLUMN)), true);
    $rows = q("SELECT * FROM locations WHERE kind = 'village' ORDER BY zone_id, sort_order, id")->fetchAll();
    usort($rows, fn($a, $b) => (isset($road[(int)$b['id']]) ? 1 : 0) <=> (isset($road[(int)$a['id']]) ? 1 : 0));   // road stops first: they are the ones that get balanced (stable sort keeps the order)
    foreach ($rows as $v) {
        $z = (int)$v['zone_id'];
        if (!empty($v['stop_type']) && isset(stop_types()[$v['stop_type']])) { $used[$z][] = $v['stop_type']; $counts[$v['stop_type']] = ($counts[$v['stop_type']] ?? 0) + 1; continue; }
        $t = stop_derive_type($v, $used[$z] ?? [], $counts);
        $used[$z][] = $t;
        $counts[$t] = ($counts[$t] ?? 0) + 1;
        q('UPDATE locations SET stop_type = ? WHERE id = ?', [$t, $v['id']]);
        $n++;
    }
    return $n;
}

// ---------------------------------------------------------------- time

/** A calendar day (a festival) at this stop on the gnome's game day (the day that doubles bar gains). */
function stop_fest_today(array $loc, ?array $now = null): bool
{
    $now ??= stop_now($loc);
    return !empty(stop_happenings()[(string)($now['hp'] ?? '')]['cal']);
}

/** What the Hollow is like at this stop right now: ['dp' => , 'se' => , 'we' => ]. setting stop_daypart_force is for testing. */
function stop_now(array $loc): array
{
    $rc = stop_region_code($loc);
    $force = setting('stop_daypart_force');
    $dp = isset(HOLLOW_DAYPARTS[$force]) ? $force : hollow_daypart();
    $now = ['dp' => $dp, 'se' => hollow_season(), 'we' => gclock_my_weather($rc !== '' ? $rc : null)];
    $now['hp'] = (string)(stop_happening($loc, $now)['id'] ?? '');   // v2.5.72: what is going on here today
    return $now;
}

/** "dp=night,dusk/se=winter" => ['dp' => ['night','dusk'], 'se' => ['winter']] */
function stop_cond_parse(string $cond): array
{
    $out = [];
    if (trim($cond) === '' || trim($cond) === '-') return $out;
    foreach (explode('/', $cond) as $part) {
        [$k, $v] = array_pad(explode('=', trim($part), 2), 2, '');
        if (in_array($k, ['dp', 'se', 'we', 'hp'], true) && $v !== '') $out[$k] = array_values(array_filter(array_map('trim', explode(',', $v))));
    }
    return $out;
}

function stop_cond_ok(string $cond, array $now): bool
{
    foreach (stop_cond_parse($cond) as $k => $vals) {
        if (!in_array($now[$k] ?? '', $vals, true)) return false;
    }
    return true;
}

/** "at night, in winter" for a condition. */
function stop_cond_text(string $cond): string
{
    $bits = [];
    foreach (stop_cond_parse($cond) as $k => $vals) {
        if ($k === 'dp') $bits[] = implode(' or ', array_map(fn($v) => STOP_DP_WORDS[$v] ?? $v, $vals));
        elseif ($k === 'se') $bits[] = 'in ' . implode(' or ', $vals);
        elseif ($k === 'hp') $bits[] = 'on ' . implode(' or ', array_map(fn($v) => (stop_happenings()[$v]['name'] ?? $v), $vals)) . ' days';
        else $bits[] = 'when it’s ' . implode(' or ', array_map(fn($v) => STOP_WEATHER_WORDS[$v] ?? $v, $vals));
    }
    return implode(', ', $bits);
}

// ---------------------------------------------------------------- what is going on today (v2.5.72)

/** @return array<string, array> the happenings from data/stop_happenings.txt by id: id, icon, name, headline, types, cond, tags, weight */
function stop_happenings(): array
{
    static $h = null;
    if ($h === null) {
        $h = [];
        foreach (stops_file_rows('stop_happenings.txt') as $r) {
            if (count($r) < 8) continue;
            $h[$r[0]] = ['id' => $r[0], 'icon' => $r[1], 'name' => $r[2], 'headline' => $r[3], 'types' => $r[4], 'cond' => $r[5],
                'tags' => array_values(array_filter(array_map('trim', explode(',', $r[6])))), 'weight' => max(1, (int)$r[7])];
        }
        foreach (stop_calendar() as $ev) $h[$ev['id']] = $ev;   // v2.5.72: calendar days are happenings too (marked 'cal'), picked by date and never by the daily roll
    }
    return $h;
}

/**
 * What is going on at a stop today: one happening, at that stop all of the gnome's game day (Hollow day when the clock is off), from the stop's type and the time, season and weather.
 * Deterministic from (stop, day): no table, no cron. $now = stop_now() without 'hp' (it is being made). Null = nothing special.
 */
function stop_happening(array $loc, array $now): ?array
{
    $type = stop_type_of($loc);
    $fit = [];
    if (!defined('GV_TEST_NO_CALENDAR') && ($ev = stop_cal_event($loc, gclock_my_date()))) return $ev;   // GV_TEST_NO_CALENDAR: tests define it so a calendar day does not change what they count on   // v2.5.72: a day on the calendar beats the daily roll
    foreach (stop_happenings() as $hp) {
        if (!empty($hp['cal'])) continue;
        $ts = array_map('trim', explode(',', $hp['types']));
        if (!in_array('any', $ts, true) && !in_array($type, $ts, true)) continue;
        if (!stop_cond_ok($hp['cond'], $now)) continue;
        $fit[] = $hp;
    }
    if (!$fit) return null;
    $total = array_sum(array_column($fit, 'weight'));
    $roll = crc32('hap|' . gclock_my_date() . '|' . ($loc['slug'] ?? $loc['name'] ?? '')) % $total;
    foreach ($fit as $hp) { if ($roll < $hp['weight']) return $hp; $roll -= $hp['weight']; }
    return $fit[0];
}

/** Words that tag an activity (by its name and blurb), so thousands of acts take part in a happening without being tagged by hand. */
const STOP_TAG_WORDS = [
    'trade' => ['haggle', 'swap', 'stall', 'sell', 'bargain', 'market', 'barter', 'trade', 'coin'],
    'cook' => ['bake', 'stew', 'soup', 'pie', 'bread', 'tea', 'supper', 'cook', 'kitchen', 'feast', 'jam', 'cheese', 'boil', 'roast', 'flour'],
    'play' => ['game', 'toss', 'race', 'contest', 'dance', 'song', 'sing', 'music', 'drum', 'fiddle', 'cards', 'skim', 'kite', 'puzzle', 'riddle'],
    'lore' => ['tale', 'story', 'stories', 'gossip', 'legend', 'riddle', 'tell', 'rumour', 'news', 'listen', 'poem'],
    'rest' => ['rest', 'soak', 'bath', 'bed', 'nap', 'quiet', 'sit', 'silence', 'warm', 'fire', 'hearth', 'lamp'],
    'gather' => ['pick', 'herb', 'mushroom', 'berr', 'gather', 'forage', 'find', 'collect', 'search', 'harvest', 'fruit', 'nut', 'shell'],
    'fix' => ['mend', 'fix', 'repair', 'rope', 'plank', 'saw', 'nail', 'patch', 'hammer', 'thatch', 'fence', 'roof', 'tinker'],
    'craft' => ['carve', 'weave', 'make', 'build', 'knit', 'spin', 'dye', 'paint', 'polish', 'craft', 'whittle'],
    'tend' => ['tend', 'water', 'prune', 'weed', 'sweep', 'chore', 'feed', 'groom', 'help'],
];

/** The tags of one activity row (cached by slug). */
function stop_act_tags(array $a): array
{
    static $c = [];
    $k = (string)($a['slug'] ?? '');
    if ($k !== '' && isset($c[$k])) return $c[$k];
    $text = strtolower((string)($a['name'] ?? '') . ' ' . (string)($a['blurb'] ?? ''));
    $tags = [];
    foreach (STOP_TAG_WORDS as $tag => $words) foreach ($words as $w) if (str_contains($text, $w)) { $tags[] = $tag; break; }
    return $k !== '' ? $c[$k] = $tags : $tags;
}

// ---------------------------------------------------------------- what is on offer

/**
 * v2.0.78: take $n from an ordered list, but prefer a kind not yet taken (or in $kinds): the first of each new kind in order, then fill
 * up from what is left in order. Same ordering rules as before, so nothing is skipped for good: it only avoids two of a kind in a row of picks.
 */
function stop_diverse(array $list, int $n, array $kinds): array
{
    $out = [];
    $left = array_values($list);
    while (count($out) < $n && $left) {
        $pick = null;
        foreach ($left as $i => $a) if (!in_array($a['kind'], $kinds, true)) { $pick = $i; break; }
        if ($pick === null) { $kinds = []; $pick = 0; }   // every kind is used: start over
        $a = $left[$pick];
        array_splice($left, $pick, 1);
        $out[] = $a;
        $kinds[] = $a['kind'];
    }
    return $out;
}

/**
 * The activities at a stop right now.
 * ['offer' => [act rows, in order, with ['now' => bool special]], 'later' => [act rows that need another time], 'tiers' => [act rows from upgrades still to build]]
 * Stop jobs (stop_jobs_on, claude/plan-stop-jobs.md section 3): a village or haven with a menu row gets its fixed menu instead (stop_job_pool: the special,
 * the signature, the services, adopter tier acts; no rotation, answer acts, story thread or happening acts). The sg_ acts never enter the pool below.
 */
function stop_pool(array $loc, ?array $now = null, int $uid = 0): array
{
    require_once __DIR__ . '/stop_adopt.php';
    $now ??= stop_now($loc);
    if (stop_job_place($loc)) return stop_job_pool($loc, $now, $uid);
    $type = stop_type_of($loc);
    $region = stop_region_code($loc);
    $tier = stop_tier((int)$loc['id']);
    $day = gclock_my_date();
    $plain = $special = $later = $upgrades = $lockedUp = $answer = [];
    $sigOnly = stop_sig_slugs();   // stop jobs: acts written for one stop's menu are offered only there
    foreach (stop_acts() as $slug => $a) {
        if (isset($sigOnly[(string)$slug])) continue;
        $ts = array_map('trim', explode(',', (string)$a['types']));
        $explicit = in_array($type, $ts, true);
        if (!$explicit && !in_array('any', $ts, true)) continue;
        $rg = array_filter(array_map('trim', explode(',', (string)($a['region'] ?? ''))));   // v2.0.78: a regional activity only in its region, and it counts as "of this place" (picked first)
        if ($rg) {
            if (!in_array($region, $rg, true)) continue;
            $explicit = true;
        }
        $gated = stop_cond_parse((string)$a['cond']) !== [];
        if ((int)$a['tier'] > 0) {
            if ((int)$a['tier'] <= $tier) { if (!$gated || stop_cond_ok((string)$a['cond'], $now)) $upgrades[] = $a; else $later[] = $a; }
            else $lockedUp[] = $a;
            continue;
        }
        if ($gated) {
            if (stop_cond_ok((string)$a['cond'], $now)) { $a['now'] = true; $special[] = $a; } else $later[] = $a;
            continue;
        }
        $needs = stop_act_state()[(string)$a['slug']]['needs'] ?? '';
        if ($needs !== '') {   // v2.5.72: an act that answers a meter or a standing: only for a player who meets it, and then first
            if ($uid > 0 && stop_needs_ok($needs, $uid, (int)$loc['id'])) $answer[] = $a + ['need' => true];
            continue;
        }
        $a['explicit'] = $explicit;
        $plain[] = $a;
    }
    // v2.5.72: the acts that fit today's happening come first (up to 3), taken out of the daily rotation
    $hap = stop_happenings()[(string)($now['hp'] ?? '')] ?? null;
    $hapActs = [];
    if ($hap) {
        $fitting = array_values(array_filter($plain, fn($a) => array_intersect($hap['tags'], stop_act_tags($a)) !== []));
        usort($fitting, fn($x, $y) => crc32('hapact|' . $day . '|' . $loc['slug'] . '|' . $x['slug']) <=> crc32('hapact|' . $day . '|' . $loc['slug'] . '|' . $y['slug']));
        $hapActs = array_map(fn($a) => $a + ['hap' => true], stop_diverse($fitting, 3, []));
        $taken = array_column($hapActs, 'slug');
        $plain = array_values(array_filter($plain, fn($a) => !in_array($a['slug'], $taken, true)));
    }
    // fixed core first (type-specific before "any"), then a daily rotation from the rest
    usort($plain, fn($x, $y) => [$x['explicit'] ? 0 : 1, crc32('core|' . $loc['slug'] . '|' . $x['slug'])] <=> [$y['explicit'] ? 0 : 1, crc32('core|' . $loc['slug'] . '|' . $y['slug'])]);
    $core = stop_diverse($plain, max(1, (int)setting('stop_core')), []);   // v2.0.78: different kinds of thing where there are some
    $used = array_column($core, 'slug');
    $rest = array_values(array_filter($plain, fn($a) => !in_array($a['slug'], $used, true)));
    usort($rest, fn($x, $y) => crc32('day|' . $day . '|' . $loc['slug'] . '|' . $x['slug']) <=> crc32('day|' . $day . '|' . $loc['slug'] . '|' . $y['slug']));
    $extra = stop_diverse($rest, max(0, (int)setting('stop_extra') - count($hapActs) - count($answer)), array_column($core, 'kind'));
    usort($special, fn($x, $y) => crc32('sp|' . $day . $loc['slug'] . $x['slug']) <=> crc32('sp|' . $day . $loc['slug'] . $y['slug']));
    $special = array_slice($special, 0, 3);
    usort($answer, fn($x, $y) => crc32('ans|' . $day . '|' . $loc['slug'] . '|' . $x['slug']) <=> crc32('ans|' . $day . '|' . $loc['slug'] . '|' . $y['slug']));   // a different two each day, not always the first two in the file
    $answer = array_slice($answer, 0, 2);
    $thread = $uid > 0 ? stop_thread_offer($uid, $loc) : null;
    $offer = array_merge($special, $answer, $thread ? [$thread] : [], $hapActs, $core, $extra, $upgrades);
    if ($uid > 0 && setting('maplewold_side_quests_open') === '1') {   // 2.8.101 Maplewold side quests: the act a village quest step asks for is on offer to that gnome (when its time is now)
        require_once __DIR__ . '/village_quests.php';
        if (($vqa = village_quest_pool_act($uid, $loc)) && !in_array($vqa['slug'], array_column($offer, 'slug'), true)) array_unshift($offer, $vqa);
    }
    return ['offer' => $offer, 'later' => $later, 'tiers' => $lockedUp, 'happening' => $hap];
}

/**
 * 2.8.64: the activities this gnome has already done at this stop today (act slugs). Each activity can be done once a game day at each stop:
 * the day is the gnome's own game day (gclock_my_date(), the real Hollow day when the game clock is off), read from stop_log.day (indexed user_id, day).
 */
function stop_done_today(int $uid, int $locId): array
{
    if ($uid < 1 || $locId < 1) return [];
    return array_values(array_unique(array_map('strval', q('SELECT act FROM stop_log WHERE user_id = ? AND location_id = ? AND day = ?', [$uid, $locId, gclock_my_date()])->fetchAll(PDO::FETCH_COLUMN))));
}

/** 2.8.64: the refusal for a second go at the same activity on the same game day. */
const STOP_DONE_TODAY_MSG = 'You’ve done that here today. Come back tomorrow!';

/** A visit starts each time you arrive somewhere. */
function stop_visit_key(array $u): string
{
    return (string)($u['arrived_at'] ?? '') ?: 'first';
}

/** How rewards scale: the place's level. */
function stop_level(array $loc): int
{
    require_once __DIR__ . '/progression.php';
    return location_min_level((int)$loc['id']);
}

// ---------------------------------------------------------------- rewards

/** Edible crops of a stop's region: item rows. */
function stop_local_crops(array $loc): array
{
    static $cache = [];
    $rid = (int)$loc['region_id'];
    return $cache[$rid] ??= q("SELECT DISTINCT i.id, i.name, i.base_price FROM plant_regions pr JOIN plants p ON p.id = pr.plant_id JOIN items i ON i.id = p.produce_item_id
               WHERE pr.region_id = ? AND i.edible = 1 ORDER BY i.id", [$rid])->fetchAll();
}

/** A random gatherable (item row) for the stop's landscape; $tool limits it (rod = fish). */
function stop_random_find(array $loc, string $tool = ''): ?array
{
    $land = (string)$loc['landscape'];
    $rows = q("SELECT i.id, i.name, g.landscapes, g.rarity, g.tool FROM gatherables g JOIN items i ON i.id = g.item_id WHERE g.active = 1" . ($tool !== '' ? ' AND g.tool = ?' : ''), $tool !== '' ? [$tool] : [])->fetchAll();
    $fit = array_values(array_filter($rows, fn($r) => $r['landscapes'] === 'any' || in_array($land, array_map('trim', explode(',', (string)$r['landscapes'])), true)));
    if (!$fit) $fit = $rows;
    if (!$fit) return null;
    $common = array_values(array_filter($fit, fn($r) => $r['rarity'] === 'common'));
    $pool = ($common && random_int(1, 100) <= 80) ? $common : $fit;
    return $pool[random_int(0, count($pool) - 1)];
}

/** One of the hidden places near here that the gnome doesn't know yet: tells them. Returns the line. */
function stop_reveal_hidden(int $uid, array $loc): string
{
    require_once __DIR__ . '/roads.php';
    $hidden = [];
    foreach (q("SELECT * FROM locations WHERE region_id = ? AND kind IN ('village', 'haven', 'wonder', 'lair') ORDER BY id", [(int)$loc['region_id']])->fetchAll() as $h) {
        if (!on_road((int)$h['id']) && !place_known($uid, $h)) $hidden[] = $h;
    }
    $gentle = array_values(array_filter($hidden, fn($h) => $h['kind'] !== 'lair'));   // lairs only once there's nothing else to tell
    if ($gentle) $hidden = $gentle;
    if (!$hidden) return 'You already know every hidden place around here.';
    $h = $hidden[random_int(0, count($hidden) - 1)];
    $anchor = q_val("SELECT l.name FROM routes r JOIN locations l ON l.id = r.a_id WHERE r.kind = 'side' AND r.b_id = ? LIMIT 1", [$h['id']]);
    unlock_entries($uid, ($h['kind'] === 'village' ? 'village:' : 'landmark:') . $h['slug']);
    return 'You now know the way to ' . $h['name'] . ': ' . ($anchor ? 'take the side path from ' . $anchor . '.' : 'look for its side path off the road.');
}

/**
 * Hand out the rewards in $spec ("c=8:3,xp=4:1,item=rope:1@20,fp=1"). $f scales coins and XP (a near miss). Returns short lines.
 * Rolls run inside the caller's transaction.
 */
function stop_rewards(array $u, array $loc, string $spec, float $f = 1.0, string $folkSeed = ''): array
{
    $uid = (int)$u['id'];
    $lvl = stop_level($loc);
    $pct = max(0, (int)setting('stop_reward_percent')) / 100;
    $lines = [];
    foreach (array_filter(array_map('trim', explode(',', $spec))) as $tok) {
        $chance = 100;
        if (str_contains($tok, '@')) { [$tok, $c] = explode('@', $tok, 2); $chance = (int)$c; }
        if ($chance < 100 && random_int(1, 100) > $chance) continue;
        [$k, $v] = array_pad(explode('=', $tok, 2), 2, '');
        $p = explode(':', $v);
        switch ($k) {
            case 'c':
                $n = (int)round(((int)$p[0] + (int)($p[1] ?? 0) * $lvl) * $pct * $f);
                if (($act = mark_act_ctx()) && ($act['at'] ?? 0) === (int)$loc['id']) $n += mark_more($n, mark_fx($uid, 'stopcoin', $act));   // F15 lasting marks: coins from a stop act
                if ($n > 0) { q('UPDATE users SET coins = coins + ? WHERE id = ?', [$n, $uid]); $lines[] = '+' . $n . ' ' . setting('currency_name'); }
                break;
            case 'xp':
                $n = (int)round(((int)$p[0] + (int)($p[1] ?? 0) * $lvl) * $pct * $f);
                if ($n > 0) { add_xp($uid, $n, 'rest_stop'); $lines[] = '+' . $n . ' XP'; }
                break;
            case 'en':
                $n = (int)$p[0];
                if ($n > 0) { apply_event_effect(q_one('SELECT * FROM users WHERE id = ?', [$uid]), 'energy:' . $n); if (!rw_on()) $lines[] = '+' . $n . ' energy'; }   // rework: a rest stop mends health, not energy
                break;
            case 'item':
                $id = item_id_by_slug($p[0] ?? '');
                $qty = max(1, (int)($p[1] ?? 1));
                if ($id && give_item($uid, $id, $qty)) $lines[] = '+' . $qty . ' × ' . q_val('SELECT name FROM items WHERE id = ?', [$id]);
                break;
            case 'crop':
                $crops = stop_local_crops($loc);
                for ($i = 0; $crops && $i < max(1, (int)$p[0]); $i++) { $it = $crops[random_int(0, count($crops) - 1)]; give_item($uid, (int)$it['id'], 1); $lines[] = '+1 × ' . $it['name']; }
                break;
            case 'find':
            case 'fish':
                for ($i = 0; $i < max(1, (int)$p[0]); $i++) {
                    $it = stop_random_find($loc, $k === 'fish' ? 'rod' : '') ?? stop_random_find($loc);
                    if ($it) { give_item($uid, (int)$it['id'], 1); $lines[] = '+1 × ' . $it['name']; }
                }
                break;
            case 'seed':
                $seeds = q("SELECT DISTINCT p.seed_item_id FROM plant_regions pr JOIN plants p ON p.id = pr.plant_id WHERE pr.region_id = ? AND pr.tier IN ('staple', 'uncommon', 'flower')", [(int)$loc['region_id']])->fetchAll(PDO::FETCH_COLUMN);
                if ($seeds) { $sid = (int)$seeds[random_int(0, count($seeds) - 1)]; give_item($uid, $sid, 1); $lines[] = '+1 × ' . q_val('SELECT name FROM items WHERE id = ?', [$sid]); }
                break;
            case 'buff':
                $res = apply_event_effect(q_one('SELECT * FROM users WHERE id = ?', [$uid]), 'buff:' . implode(':', $p));
                foreach ($res as $r) $lines[] = $r;
                break;
            case 'buff2':   // 2.7.08 third pass A: the second lucky moment (a Sight row with buff= AND buff2= gives both)
                foreach (apply_event_effect(q_one('SELECT * FROM users WHERE id = ?', [$uid]), 'buff2:' . implode(':', $p)) as $r) $lines[] = $r;
                break;
            case 'fp':
                require_once __DIR__ . '/stop_folk.php';
                $folk = stop_pick_folk($uid, $loc, $folkSeed);
                if ($folk) { stop_friend_add($uid, (int)$folk['id'], max(1, (int)$p[0])); $lines[] = '💛 ' . $folk['name'] . ' likes you a little more'; }
                break;
            case 'reveal':
                $lines[] = stop_reveal_hidden($uid, $loc);
                break;
        }
    }
    return $lines;
}

/** Replace {folk} and {place} in a line. */
function stop_say(string $t, array $loc, ?array $folk): string
{
    return str_replace(['{folk}', '{place}'], [$folk['name'] ?? 'a villager', $loc['name']], $t);
}

/** d20 + modifier against a difficulty (0 = always works). Luck gives a second roll. Returns [success, roll, chance%]. */
function stop_check(array $u, string $stat, int $dc): array
{
    $mod = eff_mod($u, $stat);
    $chance = $dc <= 0 ? 100 : max(5, min(95, (21 - ($dc - $mod)) * 5));
    if ($dc <= 0) return [true, 20, 100, $mod];
    $roll = random_int(1, 20);
    $ok = $roll + $mod >= $dc;
    if (!$ok && luck_roll($u)) { $roll = random_int(1, 20); $ok = $roll + $mod >= $dc; }
    return [$ok, $roll, $chance, $mod];
}

function stop_chance_word(int $pct): string
{
    return $pct >= 75 ? 'easy' : ($pct >= 45 ? 'fair' : 'hard');
}

/** The ring toss peg for this visit: roughly hinted, exactly hidden. */
function stop_peg(int $locId, string $slug, int $n): int
{
    $_SESSION['stop_peg'][$locId][$slug] ??= random_int(1, $n);
    return (int)$_SESSION['stop_peg'][$locId][$slug];
}

function stop_spec_params(string $spec): array
{
    $out = [];
    foreach (explode(';', $spec) as $p) { [$k, $v] = array_pad(explode('=', trim($p), 2), 2, ''); if ($k !== '') $out[$k] = $v; }
    return $out;
}

// ---------------------------------------------------------------- progress that lasts (v2.0.78)

/** One progress row: [n, data array]. $locId 0 = region-wide (a collection). */
function stop_prog_get(int $uid, int $locId, string $k): array
{
    $r = q_one('SELECT n, data FROM stop_prog WHERE user_id = ? AND location_id = ? AND k = ?', [$uid, $locId, $k]);
    return $r ? [(int)$r['n'], json_decode((string)$r['data'], true) ?: []] : [0, []];
}

function stop_prog_set(int $uid, int $locId, string $k, int $n, array $data = []): void
{
    $json = $data ? json_encode($data, JSON_UNESCAPED_UNICODE) : null;
    if (q('UPDATE stop_prog SET n = ?, data = ?, updated_at = ? WHERE user_id = ? AND location_id = ? AND k = ?', [$n, $json, now(), $uid, $locId, $k])->rowCount() === 1) return;
    try { db_insert('stop_prog', ['user_id' => $uid, 'location_id' => $locId, 'k' => $k, 'n' => $n, 'data' => $json, 'updated_at' => now()]); }
    catch (PDOException $e) { q('UPDATE stop_prog SET n = ?, data = ?, updated_at = ? WHERE user_id = ? AND location_id = ? AND k = ?', [$n, $json, now(), $uid, $locId, $k]); }
}

/** The parts of a craft spec "a:2,b:1>out:1": [[slug, qty] inputs, [slug, qty] output]. */
function stop_craft_parts(string $spec): array
{
    [$in, $out] = array_pad(explode('>', $spec, 2), 2, '');
    $ins = [];
    foreach (array_filter(array_map('trim', explode(',', $in))) as $p) { [$sl, $q] = array_pad(explode(':', $p), 2, '1'); $ins[] = [$sl, max(1, (int)$q)]; }
    [$os, $oq] = array_pad(explode(':', trim($out)), 2, '1');
    return [$ins, [$os, max(1, (int)$oq)]];
}

/** A collection spec: [set slug, label, entries[], spots n, done rewards]. */
function stop_collect_parts(string $spec): array
{
    $p = stop_spec_params($spec);
    return [(string)($p['set'] ?? 'set'), (string)($p['label'] ?? 'finds'), array_values(array_filter(array_map('trim', explode('/', (string)($p['items'] ?? ''))))),
            max(2, min(6, (int)($p['n'] ?? 3))), (string)($p['done'] ?? '')];
}

// ---------------------------------------------------------------- doing things

/** Do one activity. $in = the posted form. Returns [ok, message]. */
function stop_do(array $u, array $loc, string $slug, array $in): array
{
    $uid = (int)$u['id'];
    if (!stop_is_place($loc)) return [false, 'There’s nothing like that here.'];
    $acts = stop_acts();
    $a = $acts[$slug] ?? null;
    if (!$a) return [false, 'There’s nothing like that here.'];
    $pool = stop_pool($loc, null, $uid);
    $offered = array_column($pool['offer'], null, 'slug');
    if (!isset($offered[$slug])) return [false, 'That isn’t on offer here right now.'];
    $timeKey = stop_time_key($a + ['slug' => $slug]);   // 2.9.90: the act's own time key (gclock_stop_key, game_clock.php); 'stop' until that is there or its switch is off
    if ($why = gclock_closed_reason($u, $loc, gclock_time_cost($timeKey))) return [false, $why];
    $visit = stop_visit_key($u);
    // 2.8.64: each activity once a game day at this stop (the same act again is refused until the gnome's next game day; a different act is fine).
    // 2.8.60's removals stay: no per-visit slots, no daily cap per stop, no rest cap and no "tired" halving. Energy, coin and item costs still apply.
    if (in_array($slug, stop_done_today($uid, (int)$loc['id']), true)) return [false, STOP_DONE_TODAY_MSG];
    $kind = (string)$a['kind'];
    $folk = null;
    require_once __DIR__ . '/stop_folk.php';
    $seed = $uid . '|' . $loc['id'] . '|' . gclock_my_date() . '|' . $slug;
    $folk = stop_pick_folk($uid, $loc, $seed);
    $energy = max(0, (int)$a['energy']);
    $day = gclock_my_date();
    $cur = setting('currency_name');
    $win = (string)$a['win'];
    $lose = (string)$a['lose'];
    $lineWin = stop_say((string)$a['line_win'], $loc, $folk);
    $lineLose = stop_say((string)$a['line_lose'], $loc, $folk);
    $icon = (string)$a['icon'];
    $note = '';
    $msg = '';
    $mkAct = mark_ctx_act($loc, $a, $energy);   // lasting marks: this act (place, kind, type, tags, festival, the stop's clock)
    if ($mkAct) $mkAct['slug'] = $slug;   // the act's own slug (a perk that names "mend" matches a word of it)
    mark_act_ctx($mkAct);
    $mkCharge = [];   // lines of the A1-A3 lasting marks taken by this act
    db()->beginTransaction();
    try {
        q('UPDATE users SET id = id WHERE id = ?', [$uid]);   // v1.0.0: one of this gnome's rest-stop actions at a time (their lock), so the once-a-day check below can't be raced
        if (in_array($slug, stop_done_today($uid, (int)$loc['id']), true)) throw new UserError(STOP_DONE_TODAY_MSG);   // 2.8.64: again under the lock (a double click)
        // The log row is the stop's visit count, its recent-visitors board and (2.8.64) the once-a-game-day record (its day column).
        // stop_log keeps its UNIQUE (user, stop, visit_key, act), so the same act on a later game day in the same visit is logged as "<visit>#2", "#3", …
        $again = (int)q_val('SELECT COUNT(*) FROM stop_log WHERE user_id = ? AND location_id = ? AND act = ? AND (visit_key = ? OR visit_key LIKE ?)',
            [$uid, (int)$loc['id'], $slug, $visit, $visit . '#%']);
        db_insert('stop_log', ['user_id' => $uid, 'location_id' => (int)$loc['id'], 'visit_key' => $again ? substr($visit, 0, 19) . '#' . ($again + 1) : $visit,
            'day' => $day, 'act' => $slug, 'kind' => $kind, 'note' => '', 'at' => now()]);
        [$energy, $mkCharge] = mark_act_charges($uid, $mkAct, $energy);   // A1-A3 lasting marks: the first act / first rest here this game day
        if (!spend_energy($uid, $energy, $timeKey)) throw new UserError('You need ' . $energy . ' energy for that.');
        $fresh = q_one('SELECT * FROM users WHERE id = ?', [$uid]);
        $lines = [];
        $spec = (string)$a['spec'];
        switch ($kind) {
            case 'check':
                $opts = [];
                foreach (explode(';', $spec) as $o) { $pp = array_map('trim', explode(':', $o, 3)); if (count($pp) === 3) $opts[] = $pp; }
                $i = (int)($in['opt'] ?? -1);
                if (!isset($opts[$i]) || !isset(GNOME_STATS[$opts[$i][0]])) throw new UserError('Pick how to go about it.');
                [$stat, $dc, $label] = [$opts[$i][0], (int)$opts[$i][1], $opts[$i][2]];
                [$ok] = stop_check($fresh, $stat, $dc);
                if (!$ok && mark_roll(mark_fx($uid, 'check', $mkAct))) $ok = true;   // F16 lasting marks: a kinder check
                if (!$ok && mark_charge_fire_one($uid, 'failed_stop_check_re_roll', $mkAct)) [$ok] = stop_check($fresh, $stat, $dc);   // A2 lasting marks: rolled again
                $lines = stop_rewards($fresh, $loc, $ok ? $win : $lose, 1.0, $seed);
                $msg = $icon . ' ' . ($ok ? ($lineWin !== '' ? $lineWin : 'It goes well.') : ($lineLose !== '' ? $lineLose : 'It doesn’t go your way.'));
                $note = $stat . ($ok ? ' ok' : ' miss');
                break;
            case 'pick':
                $p = stop_spec_params($spec);
                $n = max(2, min(6, (int)($p['n'] ?? 3)));
                $pick = (int)($in['pick'] ?? 0);
                if ($pick < 1 || $pick > $n) throw new UserError('Pick one.');
                $target = random_int(1, $n);
                $lucky = $target !== $pick && random_int(1, 1000) <= (int)round(luck_percent($fresh) * 10);   // luck: a second look
                if ($target !== $pick && !$lucky && mark_roll(mark_slot_pct($uid, 'check', $mkAct))) $lucky = true;   // stop jobs: a "kinder" mark that names this job place's signature act (data/stop_perks_jobs.txt): a wrong guess comes right after all
                $ok = $target === $pick || $lucky;
                $lines = stop_rewards($fresh, $loc, $ok ? $win : $lose, 1.0, $seed);
                $msg = $icon . ' ' . ($lucky ? 'You catch it at the last second! ' : '') . ($ok ? $lineWin : $lineLose . ' It was number ' . $target . '.');
                $note = $ok ? 'win' : 'miss';
                break;
            case 'power':
                $p = stop_spec_params($spec);
                $n = max(3, min(7, (int)($p['n'] ?? 5)));
                $power = (int)($in['power'] ?? 0);
                if ($power < 1 || $power > $n) throw new UserError('Choose how hard to throw.');
                $peg = stop_peg((int)$loc['id'], $slug, $n);
                unset($_SESSION['stop_peg'][(int)$loc['id']][$slug]);
                $off = abs($peg - $power);
                if ($off === 0) { $lines = stop_rewards($fresh, $loc, $win, 1.0, $seed); $msg = $icon . ' ' . $lineWin; $note = 'win'; }
                elseif ($off === 1) { $lines = stop_rewards($fresh, $loc, $win, 0.35, $seed); $msg = $icon . ' So close! A small prize.'; $note = 'near'; }
                else { $lines = stop_rewards($fresh, $loc, $lose, 1.0, $seed); $msg = $icon . ' ' . ($lineLose !== '' ? $lineLose : 'Not quite.') . ' It sails ' . ($power > $peg ? 'past' : 'short'); $note = 'miss'; }
                break;
            case 'lore':
                $tales = array_values(array_filter(array_map('trim', explode(';;', $spec))));
                $tale = $tales ? $tales[crc32($seed) % count($tales)] : 'A quiet hour.';
                $lines = stop_rewards($fresh, $loc, $win, 1.0, $seed);
                $msg = $icon . ' ' . stop_say($tale, $loc, $folk);
                $note = 'tale ' . (crc32($seed) % max(1, count($tales)));
                break;
            case 'craft':   // v2.0.78: make something from what you carry (no dice)
                [$ins, [$os, $oq]] = stop_craft_parts($spec);
                $oid = item_id_by_slug($os);
                if (!$ins || !$oid) throw new UserError('Nothing to make today.');
                foreach ($ins as [$is, $iq]) {
                    $iid = item_id_by_slug($is);
                    if (!$iid || !give_item($uid, $iid, -$iq)) throw new UserError('You don’t have ' . $iq . ' × ' . ((string)q_val('SELECT name FROM items WHERE slug = ?', [$is]) ?: $is) . '.');
                    $lines[] = '−' . $iq . ' × ' . q_val('SELECT name FROM items WHERE id = ?', [$iid]);
                }
                give_item($uid, $oid, $oq);
                $lines[] = '+' . $oq . ' × ' . q_val('SELECT name FROM items WHERE id = ?', [$oid]);
                if (($mkB = mark_craft_back($uid, $mkAct, $ins)) !== '') $lines[] = $mkB;   // A2 lasting marks: one ingredient back
                $lines = array_merge($lines, stop_rewards($fresh, $loc, $win, 1.0, $seed));
                $msg = $icon . ' ' . ($lineWin !== '' ? $lineWin : 'Made, and well made.');
                break;
            case 'collect':   // v2.0.78: spot the local things, one a visit; the checklist is the whole region's
                [$set, $label, $entries, $n, $doneRw] = stop_collect_parts($spec);
                $pick = (int)($in['pick'] ?? 0);
                if (!$entries) throw new UserError('Nothing to spot today.');
                if ($pick < 1 || $pick > $n) throw new UserError('Pick a spot to look at.');
                [, $data] = stop_prog_get($uid, 0, 'set:' . $set);
                $found = array_values(array_filter((array)($data['found'] ?? []), fn($x) => in_array($x, $entries, true)));
                $unseen = array_values(array_diff($entries, $found));
                $pickFrom = ($unseen && random_int(1, 100) <= 65) ? $unseen : $entries;   // a new one is likelier, but not certain
                $see = $pickFrom[random_int(0, count($pickFrom) - 1)];
                $new = !in_array($see, $found, true);
                if ($new) $found[] = $see;
                $data['found'] = $found;
                $complete = $new && count($found) >= count($entries) && empty($data['done']);
                if ($complete) $data['done'] = 1;
                stop_prog_set($uid, 0, 'set:' . $set, count($found), $data);
                $lines = stop_rewards($fresh, $loc, $new ? $win : $lose, 1.0, $seed);
                $msg = $icon . ' ' . ($new ? 'A new one: ' . $see . '! ' . ($lineWin !== '' ? $lineWin : '') : 'You spot a ' . $see . ' again. ' . ($lineLose !== '' ? $lineLose : ''))
                    . ' (' . count($found) . ' of ' . count($entries) . ' ' . $label . ')';
                if ($complete) {
                    $msg .= ' 🎉 The whole set!';
                    $lines = array_merge($lines, stop_rewards($fresh, $loc, $doneRw, 1.0, $seed . '|set'));
                }
                $note = $new ? 'new ' . $see : 'seen ' . $see;
                break;
            case 'tend':   // v2.0.78: a chore that takes a few visits; each visit is a step, the last pays
                $p = stop_spec_params($spec);
                $steps = max(2, min(6, (int)($p['steps'] ?? 3)));
                [$have] = stop_prog_get($uid, (int)$loc['id'], 'tend:' . $slug);
                $have++;
                if ($have >= $steps) {
                    stop_prog_set($uid, (int)$loc['id'], 'tend:' . $slug, 0);
                    $lines = stop_rewards($fresh, $loc, $win, 1.0, $seed);
                    $msg = $icon . ' ' . ($lineWin !== '' ? $lineWin : 'All done, and it shows.') . ' (' . $steps . ' of ' . $steps . ')';
                    $note = 'done';
                } else {
                    stop_prog_set($uid, (int)$loc['id'], 'tend:' . $slug, $have);
                    $lines = stop_rewards($fresh, $loc, $lose, 1.0, $seed);
                    $msg = $icon . ' ' . ($lineLose !== '' ? $lineLose : 'A good start.') . ' (step ' . $have . ' of ' . $steps . '; come back to finish)';
                    $note = 'step ' . $have;
                }
                break;
            case 'contest':   // v2.0.78: a friendly contest with a villager: three moves, each beats one and loses to one
                $p = stop_spec_params($spec);
                $moves = array_values(array_filter(array_map('trim', explode('/', (string)($p['moves'] ?? 'Quick/Steady/Clever')))));
                if (count($moves) !== 3) $moves = ['Quick', 'Steady', 'Clever'];
                $mine = (int)($in['move'] ?? -1);
                if ($mine < 0 || $mine > 2) throw new UserError('Pick your move.');
                $theirs = random_int(0, 2);
                $res = ($mine - $theirs + 3) % 3;   // 0 = same, 1 = you win, 2 = they win
                $lucky = $res === 2 && random_int(1, 1000) <= (int)round(luck_percent($fresh) * 10);   // luck: they hesitate and it is thrown again
                if ($res === 2 && !$lucky && mark_roll(mark_slot_pct($uid, 'check', $mkAct))) $lucky = true;   // stop jobs: a "kinder" mark that names this job place's signature act: a lost throw is thrown again
                if ($lucky) { $theirs = random_int(0, 2); $res = ($mine - $theirs + 3) % 3; }
                $who = $folk ? $folk['name'] : 'They';
                $said = $moves[$mine] . ' against ' . $who . '’s ' . $moves[$theirs] . '. ';
                if ($res === 1) { $lines = stop_rewards($fresh, $loc, $win, 1.0, $seed); $msg = $icon . ' ' . $said . ($lineWin !== '' ? $lineWin : 'You win!'); $note = 'win'; }
                elseif ($res === 0) { $lines = stop_rewards($fresh, $loc, $win, 0.35, $seed); $msg = $icon . ' ' . $said . 'A draw! A small prize for both.'; $note = 'draw'; }
                else { $lines = stop_rewards($fresh, $loc, $lose, 1.0, $seed); $msg = $icon . ' ' . $said . ($lineLose !== '' ? $lineLose : 'They win this one.'); $note = 'miss'; }
                break;
            case 'rest':
                $p = stop_spec_params($spec);
                $cost = max(0, (int)($p['cost'] ?? 0));
                [$hpNow, $hpMax] = hp_get($fresh);
                if ($energy === 0 && (int)$fresh['energy'] >= max_energy($fresh) && $hpNow >= $hpMax) throw new UserError('You’re already full of energy and health.');
                if ($cost > 0 && q('UPDATE users SET coins = coins - ? WHERE id = ? AND coins >= ?', [$cost, $uid, $cost])->rowCount() !== 1) throw new UserError('You need ' . $cost . ' ' . $cur . '.');
                if ($cost > 0) $lines[] = '−' . $cost . ' ' . $cur;
                $lines = array_merge($lines, stop_rewards($fresh, $loc, $win, 1.0, $seed));
                if (($mkEn = mark_fx($uid, 'restenergy', $mkAct)) > 0) { apply_event_effect(q_one('SELECT * FROM users WHERE id = ?', [$uid]), 'energy:' . $mkEn); $lines[] = '+' . $mkEn . ' energy (a lasting mark)'; }   // F22 lasting marks
                $healed = hp_heal_pct($fresh, mark_heal($uid, (int)($p['heal'] ?? (preg_match('/soak|room_rest|spring/', $slug) ? 100 : hp_pct('hp_rest_percent', 50))), $mkAct + ['heal' => 'rest']));   // v2.3.5: baths and soaks heal fully, other rests by half; + F09 lasting marks
                if ($healed > 0) $lines[] = '+' . $healed . ' ❤️';
                $msg = $icon . ' ' . ($lineWin !== '' ? $lineWin : 'You rest a while.');
                break;
            case 'buy':
                [$bs, $bq, $bp] = array_pad(explode(':', $spec), 3, '');
                $bid = item_id_by_slug($bs);
                $bq = max(1, (int)$bq);
                $bp = max(0, (int)$bp);
                if (!$bid) throw new UserError('Nothing to buy today.');
                if ($bp > 0 && q('UPDATE users SET coins = coins - ? WHERE id = ? AND coins >= ?', [$bp, $uid, $bp])->rowCount() !== 1) throw new UserError('You need ' . $bp . ' ' . $cur . '.');
                give_item($uid, $bid, $bq);
                $lines[] = '−' . $bp . ' ' . $cur;
                $lines[] = '+' . $bq . ' × ' . q_val('SELECT name FROM items WHERE id = ?', [$bid]);
                $lines = array_merge($lines, stop_rewards($fresh, $loc, $win, 1.0, $seed));
                $msg = $icon . ' ' . ($lineWin !== '' ? $lineWin : 'A fair price.');
                break;
            case 'swap':
                [$g, $r] = array_pad(explode('>', $spec), 2, '');
                [$gs, $gq] = array_pad(explode(':', $g), 2, '1');
                [$rs, $rq] = array_pad(explode(':', $r), 2, '1');
                $gid = item_id_by_slug($gs);
                $rid = item_id_by_slug($rs);
                if (!$gid || !$rid) throw new UserError('Nothing to swap today.');
                if (!give_item($uid, $gid, -max(1, (int)$gq))) throw new UserError('You need ' . max(1, (int)$gq) . ' × ' . q_val('SELECT name FROM items WHERE id = ?', [$gid]) . '.');
                give_item($uid, $rid, max(1, (int)$rq));
                $lines[] = '−' . max(1, (int)$gq) . ' × ' . q_val('SELECT name FROM items WHERE id = ?', [$gid]);
                $lines[] = '+' . max(1, (int)$rq) . ' × ' . q_val('SELECT name FROM items WHERE id = ?', [$rid]);
                $lines = array_merge($lines, stop_rewards($fresh, $loc, $win, 1.0, $seed));
                $msg = $icon . ' ' . ($lineWin !== '' ? $lineWin : 'A fair swap.');
                break;
            case 'snack':
                $sn = stop_snack($loc);
                if (!$sn) throw new UserError('The stall is empty today.');
                [$it, $price] = $sn;
                if (q('UPDATE users SET coins = coins - ? WHERE id = ? AND coins >= ?', [$price, $uid, $price])->rowCount() !== 1) throw new UserError('You need ' . $price . ' ' . $cur . '.');
                give_item($uid, (int)$it['id'], 2);
                $lines[] = '−' . $price . ' ' . $cur;
                $lines[] = '+2 × ' . $it['name'];
                $msg = $icon . ' Still warm!';
                break;
            case 'seedswap':
                $give = (int)($in['item_id'] ?? 0);
                $isSeed = q_val("SELECT 1 FROM items WHERE id = ? AND category = 'seed'", [$give]);
                if (!$isSeed || !give_item($uid, $give, -1)) throw new UserError('Pick one of your seeds to swap.');
                $opts = q("SELECT DISTINCT p.seed_item_id FROM plant_regions pr JOIN plants p ON p.id = pr.plant_id
                           WHERE pr.region_id = ? AND pr.tier IN ('staple', 'uncommon', 'flower') AND p.seed_item_id <> ?", [(int)$loc['region_id'], $give])->fetchAll(PDO::FETCH_COLUMN);
                if (!$opts) throw new UserError('The old gardener has nothing to swap today.');
                $get = (int)$opts[random_int(0, count($opts) - 1)];
                give_item($uid, $get, 1);
                $lines[] = '+1 × ' . q_val('SELECT name FROM items WHERE id = ?', [$get]);
                add_xp($uid, 2, 'rest_stop');
                $msg = $icon . ' “Plant it in good soil, mind.”';
                break;
            case 'thread':   // v2.5.72
                $th = (string)($offered[$slug]['thread'] ?? '');
                if ($th === '') throw new UserError('That story has ended.');
                $lines = stop_thread_do($fresh, $loc, $th);
                $msg = $offered[$slug]['icon'] . ' ' . $offered[$slug]['blurb'];
                $note = $th;
                break;
            case 'gossip':
                add_xp($uid, 3, 'rest_stop');
                $lines[] = '+3 XP';
                $msg = $icon . ' “Have you heard…?” ' . stop_reveal_hidden($uid, $loc);
                break;
            default:
                throw new UserError('That doesn’t work yet.');
        }
        db()->commit();
    } catch (UserError $e) {
        if (db()->inTransaction()) db()->rollBack();
        return [false, $e->getMessage()];
    } catch (PDOException $e) {
        if (db()->inTransaction()) db()->rollBack();
        return [false, 'Something got in a muddle there. Try again.'];   // 2.8.60: two clicks at once (the old "done that already on this visit" is gone)
    } catch (Throwable $e) {
        if (db()->inTransaction()) db()->rollBack();   // v1.0.0: never leave the transaction open
        throw $e;
    } finally {
        mark_act_ctx(null, true);
    }
    $mkCoins = mark_coins_on($uid, 'first_act_of_a_kind_at_the_stop', $mkAct) + ($kind === 'rest' ? mark_coins_on($uid, 'first_rest_act_at_the_stop', $mkAct) : 0);   // A4 lasting marks
    if ($mkCoins > 0) $lines[] = mark_coins_line($mkCoins);
    $lines = array_merge($lines, $mkCharge);
    if ($folk) {   // a little chat tag so the villager appears in the text sometimes
        $msg = trim($msg);
    }
    if ($kind !== 'thread' || stop_marks_active($uid)) $lines = array_merge($lines ?? [], stop_living_after($u, $loc, $a, $note));   // v2.5.72: the place remembers (lasting marks: a thread beat feeds its bar too)
    if (($kind === 'contest' && $note === 'miss' && mark_charge_fire_one($uid, 'lost_contest_replay', $mkAct))   // A2 lasting marks: a lost contest can be played again today
        || (preg_match('/(^|\s)miss$/', $note) && mark_signature_replay($uid, $mkAct))) {   // stop jobs: or a miss at this job place's own signature act (data/stop_perks_jobs.txt)
        q('DELETE FROM stop_log WHERE user_id = ? AND location_id = ? AND act = ? AND day = ?', [$uid, (int)$loc['id'], $slug, $day]);
        $lines[] = '🔁 You can play it again today (a lasting mark)';
    }
    calling_event($uid, 'townact', 'stop:' . $slug, 1, ['stop' => (string)$loc['slug']]);
    rb_fx_note(stop_fx_payload($kind, $slug, $note, $icon));   // 2.9.90: the act effect (act_fx.php); nothing while act_fx_on, Lasting marks or the file is off
    return [true, trim($msg . ($lines ? ' (' . implode(', ', $lines) . ')' : ''))];
}

/**
 * 2.9.90 rebuild the area: the time key of a stop act (claude/plan-rebuild-final.md section 3). gclock_stop_key() of game_clock.php when it is
 * there (it says 'stop' with its switch off); a key that is not a plain word falls back to 'stop'.
 */
function stop_time_key(array $a): string
{
    if (!function_exists('gclock_stop_key')) return 'stop';
    $k = (string)gclock_stop_key($a);
    return preg_match('/^[a-z0-9_]{1,40}$/', $k) ? $k : 'stop';
}

/** Acts whose effect is their own (section 8): k is the slug; every other act gives its kind. */
const STOP_FX_SLUGS = ['mend_board', 'tidy_yard', 'fill_shelf', 'hang_lanterns'];

/** 2.9.90: the fx payload of a done stop act (section 4): k = kind or slug, r = win | near | miss | done from the act's note, i = its icon. */
function stop_fx_payload(string $kind, string $slug, string $note, string $icon): array
{
    $r = 'win';
    if (preg_match('/(^|\s)miss$|^seen /', $note)) $r = 'miss';
    elseif (in_array($note, ['near', 'draw'], true)) $r = 'near';
    elseif ($note === 'done') $r = 'done';
    return ['k' => in_array($slug, STOP_FX_SLUGS, true) ? $slug : $kind, 'r' => $r, 'i' => $icon];
}

/** Today's food at the bake stall: an edible crop of this region. [item row, price for 2] */
function stop_snack(array $loc): ?array
{
    $rows = stop_local_crops($loc);
    if (!$rows) return null;
    $it = $rows[crc32($loc['slug'] . gclock_my_date()) % count($rows)];
    return [$it, max(4, (int)ceil((int)$it['base_price'] * 2 * 0.6))];   // two for a bit more than the price of one
}

// ---------------------------------------------------------------- upgrade

const STOPS_ALMANAC = [
    'Rest stops' => [36, "🪧 Every village on the road is a [b]rest stop[/b], and every rest stop is different: a market hamlet, an old mill, a wayfarers' inn, a moss shrine, a fishing jetty, a herb croft, a tinkers' workshop, an orchard camp, a ferry landing, a watchtower, a hot spring or a campfire clearing.\n\n[b]Stay a while.[/b] You can do up to three different things on a visit: haggle, fish, carry sacks, hear a tale, soak in a spring. Some cost a little energy; some are free; the rests are limited to a couple a day. Then walk on and come back later for more.\n\n[b]Time matters.[/b] Night fishing only works after dark, a rainy day brings the inn's stories, winter brings frost fairs and snow soaks. The 'Other times here' list shows what you are missing.\n\n[b]Villagers.[/b] Two or three named villagers live at each stop. Say hello once a day to become friends. They ask for errands: bring them something, carry a parcel to a villager at another stop, or walk a small friend to another stop.\n\n[b]Adopt a stop[/b] to look after it: hand in building materials and Petals over time and it grows a bench, a stall, a well and a hall for everyone. Your name goes on the plaque."],
    'Stamp passport' => [37, "🛂 Every rest stop gives you a [b]stamp[/b] on your first visit, drawn from the kind of stop it is. Open the [b]Passport[/b] (from any rest stop, or the Almanac's World tab) to see your stamps by region and by kind.\n\nSets pay out on their own: stamp 5, 15, 30, 60 and 100 stops; collect three of each kind; or every road stop in a region. Many sets also give you a [b]title[/b] to wear (choose it in the Almanac's Milestones tab)."],
];

/**
 * Stop jobs (claude/plan-stop-jobs.md section 8): the 'Rest stops' Almanac page while stop jobs are on. STOPS_ALMANAC keeps the page as it was (the
 * text for stop_jobs_on 0); stops_almanac_jobs_sync() swaps the stored page between the two when the switch changes. An admin's own text is kept.
 */
const STOPS_ALMANAC_JOBS = "🪧 Every village on the road is a [b]rest stop[/b], and every rest stop is different: a market hamlet, an old mill, a wayfarers' inn, a moss shrine, a fishing jetty, a herb croft, a tinkers' workshop, an orchard camp, a ferry landing, a watchtower, a hot spring or a campfire clearing.\n\n[b]Three jobs.[/b] Each village and haven has three jobs in [b]Do here[/b], one for each bar: [b]Repair[/b] (Repairs), [b]Stock the larder[/b] (Larder) and [b]Help a local[/b] (Cheer). Each has three stages. First [b]bring[/b] things from your Satchel (no energy, no time), then [b]work[/b]: pick how to go about it and put in a day of work, which costs energy and game time. A good day gets more done, and a slow day still counts. One day of work per game day for each job. Farther regions ask for more.\n\n[b]Help a local.[/b] First find what they need: hand it over, or search nearby (once a day). Then work on it. Last, carry it to a neighbouring stop and hand it over there.\n\n[b]Rest and sleep.[/b] You can [b]rest[/b] once a game day at each stop: a nap. At a wayfarers' inn you can also [b]sleep[/b] in a bed for a few Petals. Now and then a stop has a special too, in the right weather, season or hour. The 'Other times here' list shows what you are missing.\n\n[b]Bars.[/b] Finish stage 3 of a job and its bar is full for good, and its perk is yours. At a haven in ruins, the rebuild is the repair job. Market towns keep their longer list.\n\n[b]Villagers.[/b] Two or three named villagers live at each stop. Say hello once a day to become friends. They ask for errands: bring them something, carry a parcel to a villager at another stop, or walk a small friend to another stop.\n\n[b]Adopt a stop[/b] to look after it: hand in building materials and Petals over time and it grows a bench, a stall, a well and a hall for everyone. Your name goes on the plaque.";

/** Bring the stored 'Rest stops' Almanac page in line with stop_jobs_on (run at boot when the switch changed; bootstrap.php). Only one of the two known texts is ever replaced. */
function stops_almanac_jobs_sync(): void
{
    $on = stop_jobs_on();
    [$want, $other] = $on ? [STOPS_ALMANAC_JOBS, STOPS_ALMANAC['Rest stops'][1]] : [STOPS_ALMANAC['Rest stops'][1], STOPS_ALMANAC_JOBS];
    q("UPDATE encyclopedia_entries SET body = ? WHERE chapter = 'General' AND title = 'Rest stops' AND body = ?", [$want, $other]);
    if ($on) q("UPDATE encyclopedia_entries SET body = ? WHERE chapter = 'General' AND title = 'Rest stops' AND body LIKE ? AND body <> ?", [$want, '🪧 Every village on the road%[b]The repair job.[/b]%', $want]);   // 3.0.05: the first stop jobs text (services, the signature) is replaced by the three jobs text
    set_setting('stop_jobs_almanac_v', $on ? '2' : '0');
    setting('__reload__');
}

/**
 * v1.0.0 wave 1 migration: copy the data files into the tables (stop types, activities, upgrade tiers, passport sets), give every village its
 * stop type, make its villagers, and add the two Almanac pages. Idempotent; admin edits are kept.
 */
function upgrade_100_stops(): void
{
    stops_import_data();
    stop_types(true);
    stop_acts(true);
    stop_assign_all();
    foreach (q("SELECT * FROM locations WHERE kind = 'village' ORDER BY id")->fetchAll() as $v) {
        $v['stop_type'] = stop_type_of($v);
        require_once __DIR__ . '/stop_folk.php';
        stop_folk_ensure($v);
    }
    foreach (STOPS_ALMANAC as $title => [$sort, $body]) {
        if (q_val("SELECT 1 FROM encyclopedia_entries WHERE chapter = 'General' AND title = ?", [$title])) continue;
        $eid = db_insert('encyclopedia_entries', ['chapter' => 'General', 'category' => 'Getting started', 'title' => $title, 'body' => $body, 'unlock_key' => 'start', 'hint' => '', 'sort_order' => $sort]);
        foreach (q("SELECT DISTINCT ue.user_id FROM user_encyclopedia ue JOIN encyclopedia_entries e ON e.id = ue.entry_id WHERE e.unlock_key = 'start'")->fetchAll(PDO::FETCH_COLUMN) as $uid) {
            try { db_insert('user_encyclopedia', ['user_id' => $uid, 'entry_id' => $eid, 'unlocked_at' => now()]); } catch (PDOException $e) {}
        }
    }
    setting('__reload__');
}
