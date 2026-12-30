<?php
declare(strict_types=1);

/*
 * Levels 1-100: the XP curve, XP as a share of a level, what each level opens, and how the level-up card says it.
 *
 * LEVEL_UNLOCKS is the one table. level_has() and level_count() are the only gate tests: ask for a key, never for a number.
 *   level_has($u, 'pal_jobs')         has the gnome reached the (first) level with this key?
 *   3 + level_count($u, 'larder')     keys that come back (one more slot each time): how many of them so far
 *   level_lock_line('pal_jobs')       "Opens at level 17." for a locked button
 * Mending opens crops, shops, roads and buildings; levels open what the gnome can do. Rows zone:, delve:, lair: and region: are advice, they lock nothing.
 */

/**
 * level => [[key, text], ...]. Every level from 2 to 100 has a row (tests/levels5.php).
 * Counting keys, with what a gnome has before the first one: belt 2 tools, larder 3 slots, keepsake 1 slot, deck 12 pieces (+2 each), crew 3 pals, pal_jobs_more 3 pals out,
 * stat_cap 30 (+5 each), hybrid_chance x1 (then x1.5, x2), polish_offer 1 a day, energy_food +0% (+10% each), rank_token 0.
 */
const LEVEL_UNLOCKS = [
    // ---- The Maplewold
    2 => [['stat_point', 'Your first stat point: put it where you like']],
    3 => [['folk_need', 'Folk start asking you for things: see Tasks']],
    4 => [['knack:hum', 'New knack piece: Hum']],
    5 => [['calling1', 'You can choose a calling']],
    6 => [['zone:NA:2', 'The woods around Acornby suit you now'], ['thornburst', 'Fights: thorny weather joins the sky']],
    7 => [['knack:pluck', 'New knack piece: Pluck']],
    8 => [['belt', 'Your fight belt holds 3 tools']],
    9 => [['knack:pestring', 'New knack piece: Pest Ring']],
    10 => [['pals2', 'Two pals can walk along with you']],
    11 => [['zone:NA:3', 'Pebblestead and the Fens suit you now']],
    12 => [['delve:NA', 'You could manage a delve in the Maplewold'], ['knack:scarecrow', 'New knack piece: Scarecrow Flap']],
    13 => [['hybrids', 'Crop breeding: neighbours can make hybrids']],
    14 => [['knack:roll', 'New knack piece: Roll']],
    15 => [['larder', 'A 4th Larder slot in your Puzzle box']],
    16 => [['zone:NA:4', 'The cold north by Iciclecrest suits you now']],
    17 => [['pal_jobs', 'Your pals can go out on jobs']],
    18 => [['knack2:brace', 'Brace grows to rank II']],
    19 => [['title:19', 'Title “Roof Mender” and a maple leaf for your hat']],
    20 => [['lair:NA', 'The Great White Owl is a fair match for you now']],
    // ---- Mistmoor
    21 => [['region:NWE', 'Folk in Mistmoor are about your level']],
    22 => [['knack:trip', 'New knack piece: Trip']],
    23 => [['knack:sandbag', 'New knack piece: Sandbag']],
    24 => [['larder', 'A 5th Larder slot in your Puzzle box']],
    25 => [['belt', 'Your fight belt holds 4 tools']],
    26 => [['zone:NWE:2', 'The hills of Hollowknoll suit you now']],
    27 => [['knack:offer', 'New knack piece: Offer']],
    28 => [['knack:thornhide', 'New knack piece: Thorn Hide']],
    29 => [['deck', 'Your puzzle deck holds 14 pieces']],
    30 => [['crew', 'A 4th pal can join your garden crew']],
    31 => [['zone:NWE:3', 'Spraywell and its cliffs suit you now']],
    32 => [['delve:NWE', 'You could manage the delve in Mistmoor'], ['knack:billhook', 'New knack piece: Billhook']],
    33 => [['knack:bond', 'New knack piece: Bond']],
    34 => [['knack:sting', 'New knack piece: Sting']],
    35 => [['keepsake', 'A 2nd Keepsake slot in your Puzzle box']],
    36 => [['zone:NWE:4', 'The far moor by Froststead suits you now']],
    37 => [['calling2', 'Your calling: the Journeyman chapter opens']],
    38 => [['knack2:jab', 'Jab grows to rank II']],
    39 => [['title:39', 'Title “Stone Setter” and a heron feather for your hat']],
    40 => [['lair:NWE', 'The Frost Toad is a fair match for you now']],
    // ---- Maizehollow
    41 => [['region:CA', 'Folk in Maizehollow are about your level']],
    42 => [['knack:smash', 'New knack piece: Smash']],
    43 => [['calling2_perk2', 'Your calling: a second Journeyman perk']],
    44 => [['keepsake', 'A 3rd Keepsake slot in your Puzzle box']],
    45 => [['belt', 'Your fight belt holds 5 tools']],
    46 => [['zone:CA:2', 'The green hills of Jadedell suit you now']],
    47 => [['knack:antivenom', 'New knack piece: Antivenom']],
    48 => [['knack:bash', 'New knack piece: Shield Bash']],
    49 => [['deck', 'Your puzzle deck holds 16 pieces']],
    50 => [['crew', 'A 5th pal can join your garden crew']],
    51 => [['zone:CA:3', 'Dry Saffroncrest suits you now']],
    52 => [['delve:CA', 'You could manage the delve in Maizehollow'], ['knack:mending', 'New knack piece: Mending']],
    53 => [['calling3', 'Your calling: the Master chapter opens']],
    54 => [['keepsake', 'A 4th Keepsake slot in your Puzzle box']],
    55 => [['knack:honeypot', 'New knack piece: Honey Pot']],
    56 => [['zone:CA:4', 'The high country of Stonethorpe suits you now']],
    57 => [['title:57', 'Title “Granary Keeper” and a marigold for your hat']],
    58 => [['knack2:pierce', 'Pierce grows to rank II']],
    59 => [['energy_food', 'Food gives you 10% more energy']],
    60 => [['lair:CA', 'Smokecap Caldera is a fair match for you now']],
    // ---- The Sunsprinkle Isles
    61 => [['region:CB', 'Folk on the Sunsprinkle Isles are about your level']],
    62 => [['rank_token', 'A rank-up token for one of your pieces']],
    63 => [['calling3_perk2', 'Your calling: a second Master perk']],
    64 => [['larder', 'A 6th Larder slot in your Puzzle box']],
    65 => [['pal_jobs_more', 'A 4th pal can be out on a job']],
    66 => [['zone:CB:2', 'The shores of Sandpipergate suit you now']],
    67 => [['nap_better', 'Your first nap of the day gives 50% energy']],
    68 => [['stat_cap', 'Stats can go up to 35']],
    69 => [['rare_drops', 'Wild creatures drop rare things']],
    70 => [['hybrid_chance', 'Hybrids turn up half as often again']],
    71 => [['zone:CB:3', 'The vines of Lianacombe suit you now']],
    72 => [['delve:CB', 'You could manage the delve in the Isles'], ['rank_token', 'A second rank-up token']],
    73 => [['walk_fast', 'You walk faster everywhere']],
    74 => [['polish_offer', 'Two piece upgrades to pick from each day']],
    75 => [['knack:taunt', 'New knack piece: Taunt']],
    76 => [['zone:CB:4', 'The outer isles by Heronholt suit you now']],
    77 => [['title:77', 'Title “Boat Raiser” and a shell for your hat']],
    78 => [['knack2:soothe', 'Soothe grows to rank II']],
    79 => [['energy_food', 'Food gives you 20% more energy']],
    80 => [['lair:CB', 'The Hurricane Crab is a fair match for you now']],
    // ---- The Rainroot Reaches
    81 => [['region:SA', 'Folk in the Rainroot Reaches are about your level']],
    82 => [['rank_token', 'A third rank-up token']],
    83 => [['calling3_perk3', 'Your calling: its last Master perk']],
    84 => [['keepsake', 'A 5th Keepsake slot in your Puzzle box']],
    85 => [['pal_jobs_more', 'A 5th pal can be out on a job']],
    86 => [['zone:SA:2', 'Flintburrow and Highcove suit you now']],
    87 => [['nap_full', 'Your second nap is as good as the first']],
    88 => [['stat_cap', 'Stats can go up to 40']],
    89 => [['gold_drops', 'Wild creatures drop golden things']],
    90 => [['hybrid_chance', 'Hybrids turn up twice as often']],
    91 => [['zone:SA:3', 'The deep green of Figknoll suits you now']],
    92 => [['delve:SA', 'You could manage the delve in the Reaches'], ['rank_token', 'A fourth rank-up token']],
    93 => [['travel_free', 'Fast travel costs you nothing']],
    94 => [['polish_offer', 'Three piece upgrades to pick from each day']],
    95 => [['knack:lull', 'New knack piece: Lull']],
    96 => [['zone:SA:4', 'The last road, past Duneford, suits you now']],
    97 => [['title:97', 'Title “Road Finder” and a condor plume for your hat']],
    98 => [['knack2:all', 'Every starter piece grows to rank II']],
    99 => [['sleep_anywhere', 'You sleep as well under a hedge as in a bed']],
    100 => [['title:100', 'Title “Lamplighter” and a crown for your hat'], ['lair:SA', 'The Grand Condor is a fair match for you now'], ['finale', 'A chair is kept for you at the Long Table in Mossbottom']],
];

/** Title levels: level => [title, hat trim]. The newest one is worn (level_gifts); the trim is drawn on the gnome's hat (level_trim_svg). */
const LEVEL_TITLES = [19 => ['Roof Mender', 'leaf'], 39 => ['Stone Setter', 'feather'], 57 => ['Granary Keeper', 'marigold'], 77 => ['Boat Raiser', 'shell'],
    97 => ['Road Finder', 'plume'], 100 => ['Lamplighter', 'crown']];

/**
 * Calling perks that come later than their tier: calling => [perk => [key of LEVEL_UNLOCKS, value from then on, what it does]].
 * Until then calling_perk() gives the value of the tier before. Rows with the same key say it in the first one that has words.
 */
const CALLING_STEPS = [
    'rootwarden' => ['hp_bonus' => ['calling2_perk2', 10, '+10 health and +2 armour'], 'def_bonus' => ['calling2_perk2', 2, ''],
        's_grade_growth' => ['calling3_perk2', 15, 'your best beds grow 15% faster'], 'bark_heal' => ['calling3_perk3', 1, 'Bark Skin heals you too']],
    'bloomcaller' => ['flower_sell_pct' => ['calling2_perk2', 25, 'cut flowers sell for 25% more'],
        'flower_liked_gift' => ['calling3_perk2', 1, 'everybody likes a flower from you'], 'flower_extra' => ['calling3_perk3', 2, 'flowers yield +2']],
    'thornblade' => ['hp_bonus' => ['calling2_perk2', 10, '+10 health and +1 damage'], 'dmg_bonus' => ['calling2_perk2', 1, ''],
        'full_heal' => ['calling3_perk2', 1, 'full health after a won fight'], 'drop_double' => ['calling3_perk3', 1, 'creatures drop double']],
    'seedkeeper' => ['seed_pairs' => ['calling2_perk2', 1, 'saved seeds come in pairs'],
        'unstudied_half' => ['calling3_perk2', 1, 'plants you do not know yet slow you half as much'], 'knowledge_pct' => ['calling3_perk3', 100, 'you learn plants twice as fast']],
    'wayfinder' => ['gather_free_pct' => ['calling2_perk2', 25, '1 gather in 4 costs no energy'],
        'travel_seed_pct' => ['calling3_perk2', 100, 'a seed in your pocket after every fast travel'],
        'fast_travel_discount' => ['calling3_perk3', 100, 'fast travel is free'], 'fast_travel_energy_minus' => ['calling3_perk3', 99, '']],
    'brewroot' => ['extra_dish_pct' => ['calling2_perk2', 40, '2 pots in 5 give an extra dish'],
        'meal_energy_pct' => ['calling3_perk2', 20, 'your cooking gives 20% more energy'], 'two_buffs' => ['calling3_perk3', 1, 'two meals can help you at once']],
];

// ======================= The curve =======================

/** XP needed to go from level $L to $L + 1. */
function xp_step(int $L): int
{
    $L = max(1, $L);
    return (int)setting('xp_curve_base') + (int)setting('xp_curve_line') * $L + (int)setting('xp_curve_square') * $L * $L;
}

/** All XP a gnome of level $L has earned: the sum of the steps below it. */
function xp_curve_total(int $L): int
{
    $n = max(0, $L - 1);
    return (int)setting('xp_curve_base') * $n + (int)setting('xp_curve_line') * intdiv($n * ($n + 1), 2)
        + (int)setting('xp_curve_square') * intdiv($n * ($n + 1) * (2 * $n + 1), 6);
}

/** A share of one level's XP at level $L: share_xp(0.08, 12). At least 1. */
function share_xp(float $share, int $L): int
{
    return $share <= 0 ? 0 : max(1, (int)round($share * xp_step($L)));
}

/** XP for calming or seeing off a creature: (8 x level + 5) x its size. */
function creature_xp(string $size, int $level): int
{
    return (int)round((8 * max(1, $level) + 5) * (['small' => 0.7, 'large' => 1.4, 'boss' => 3.0][$size] ?? 1.0));
}

/** The least XP a won fight pays at gnome level $L, for a creature at most 5 levels under it: a share of the level (share_fight, sliding to share_fight_top at 100). 0 for smaller fry. */
function fight_xp_floor(int $foeL, int $L, bool $calmed): int
{
    if ($foeL < $L - 5) return 0;
    $at = static fn(string $k): float => (float)(explode(',', (string)setting($k))[$calmed ? 1 : 0] ?? 0);
    return share_xp(($at('share_fight') + ($at('share_fight_top') - $at('share_fight')) * min(100, $L) / 100) / 100, $L);
}

// ======================= The gates =======================

/** Levels that hold $key, lowest first. */
function level_of(string $key): array
{
    static $at = null;
    if ($at === null) {
        $at = [];
        foreach (LEVEL_UNLOCKS as $lv => $rows) foreach ($rows as [$k]) $at[$k][] = $lv;
    }
    return $at[$key] ?? [];
}

/** Rows of LEVEL_UNLOCKS for the levels above $a up to $b: [level => [[key, text], ...]]. */
function level_unlocks_between(int $a, int $b): array
{
    return array_filter(LEVEL_UNLOCKS, fn(int $lv): bool => $lv > $a && $lv <= $b, ARRAY_FILTER_USE_KEY);
}

/** Has this gnome reached the level that opens $key? A key the table does not know locks nothing (tests/levels5.php finds such a key in the code). */
function level_has(array $u, string $key): bool
{
    $at = level_of($key);
    return !$at || (int)($u['level'] ?? 1) >= $at[0];
}

/** How many times the gnome's levels so far have opened $key (extra slots and the like). */
function level_count(array $u, string $key): int
{
    $lv = (int)($u['level'] ?? 1);
    return count(array_filter(level_of($key), fn(int $l): bool => $l <= $lv));
}

/** "Opens at level 17." The $n-th time the key comes, for keys that come back. '' for an unknown key. */
function level_lock_line(string $key, int $n = 1): string
{
    $lv = level_of($key)[$n - 1] ?? 0;
    return $lv ? 'Opens at level ' . $lv . '.' : '';
}

/** Highest value a stat can have for this gnome. */
function stat_cap(array $u): int
{
    return (int)setting('stat_max') + (rw_on() ? 5 * level_count($u, 'stat_cap') : 0);
}

/** calling_perk() of the rework: a perk of CALLING_STEPS counts from its own level on. $t = the gnome's tier. */
function calling_step_perk(array $u, string $key, int $t, int $default): int
{
    $c = (string)$u['calling'];
    $of = fn(int $tier): int => (int)(CALLING_TIERS[$c][$tier][$key] ?? $default);
    $step = CALLING_STEPS[$c][$key] ?? null;
    if (!$step) return $of($t);
    $tier = $step[0] === 'calling2_perk2' ? 2 : 3;
    if ($t < $tier) return $of($t);
    return level_has($u, $step[0]) ? $step[1] : $of($tier - 1);
}

/** On every page of the app: the settings that other pages read for the calling levels and the Thornburst rule follow the table. */
function rwh_boot__levels(mixed $value): mixed
{
    foreach (['calling_level' => 'calling1', 'calling_tier2_level' => 'calling2', 'calling_tier3_level' => 'calling3', 'pfight_thorn_level' => 'thornburst'] as $name => $key) {
        $lv = (string)(level_of($key)[0] ?? '');
        if ($lv === '' || setting($name) === $lv) continue;
        set_setting($name, $lv);
        setting('__reload__');
    }
    return $value;
}

// ======================= Saying it =======================

/** The words of one row for this gnome: a calling row names the gnome's own perk. */
function level_row_text(array $row, array $u): string
{
    [$key, $text] = $row;
    foreach (CALLING_STEPS[(string)($u['calling'] ?? '')] ?? [] as $step) if ($step[0] === $key && $step[2] !== '') return 'Your calling: ' . $step[2];
    if ($key === 'calling1' && !empty($u['calling'])) return 'Your calling grows with you';
    return $text;
}

/** A small picture (emoji) for a row, by the first part of its key. */
function level_row_icon(string $key): string
{
    return ['stat_point' => '🌱', 'stat_cap' => '🌱', 'folk_need' => '🧺', 'knack' => '🧩', 'knack2' => '🧩', 'deck' => '🧩', 'belt' => '🪓', 'larder' => '🥕', 'keepsake' => '🎒', 'rank_token' => '🧩',
        'polish_offer' => '🧩', 'calling1' => '🎩', 'calling2' => '🎩', 'calling3' => '🎩', 'calling2_perk2' => '🎩', 'calling3_perk2' => '🎩', 'calling3_perk3' => '🎩', 'title' => '🎩',
        'pals2' => '🐾', 'pal_jobs' => '🐾', 'pal_jobs_more' => '🐾', 'crew' => '🐾', 'hybrids' => '🌾', 'hybrid_chance' => '🌾', 'zone' => '🥾', 'region' => '🗺️', 'delve' => '🕯️', 'lair' => '🕯️',
        'thornburst' => '🌦️', 'energy_food' => '🍲', 'nap_better' => '💤', 'nap_full' => '💤', 'sleep_anywhere' => '💤', 'walk_fast' => '🥾', 'travel_free' => '🍄',
        'rare_drops' => '🎁', 'gold_drops' => '🎁', 'finale' => '🏮'][explode(':', $key)[0]] ?? '✨';
}

/** What comes after the gnome's level: the next $n rows as [level, icon, text] (My Gnome "Coming up", the level-up card). Walking advice only shows when $advice is on. */
function level_coming(array $u, int $n = 3, bool $advice = false): array
{
    $out = [];
    foreach (level_unlocks_between((int)($u['level'] ?? 1), 100) as $lv => $rows) {
        foreach ($rows as $r) {
            if (!$advice && preg_match('/^(zone|delve|lair|region):/', $r[0])) continue;
            $out[] = [$lv, level_row_icon($r[0]), level_row_text($r, $u)];
            if (count($out) >= $n) return $out;
        }
    }
    return $out;
}

/** The log line of a level-up: "Gnome level 8! Your fight belt holds 3 tools." */
function level_up_line(array $u, int $from, int $to): string
{
    $new = [];
    foreach (level_unlocks_between($from, $to) as $rows) foreach ($rows as $r) $new[] = level_row_text($r, $u);
    return '🎉 Gnome level ' . $to . '! ' . implode('. ', array_slice($new, 0, 3)) . ($new ? '.' : '');
}

/** The lower half of the level-up card (layout.php, inside .lvlup-card): what each level gives, what is new, what comes next. $lv = $_SESSION['lvlup']. */
function levelup_news_html(array $lv, array $u): string
{
    $to = (int)$lv['lvl'];
    $from = min($to - 1, (int)($lv['from'] ?? $to - 1));
    $rows = [];
    foreach (level_unlocks_between($from, $to) as $l) foreach ($l as $r) $rows[] = $r;
    $n = ($to - $from) * (int)setting('stat_points_per_level');
    $h = '<p class="lvlup-sub">+' . $n . ' stat point' . ($n === 1 ? '' : 's') . ', full health and full energy</p><ul class="lvlup-new">';
    foreach (array_slice($rows, -4) as $r) $h .= '<li><span aria-hidden="true">' . level_row_icon($r[0]) . '</span> ' . e(level_row_text($r, $u)) . '</li>';
    $h .= '</ul>';
    if ((int)($u['stat_points'] ?? 0) > 0 && !(int)($u['tour_step'] ?? 0)) $h .= '<a class="btn lvlup-go" href="' . e(url('gnome.php?tab=stats')) . '">' . ((int)$u['stat_points'] === 1 ? 'Spend it' : 'Spend them') . '</a>';
    $next = level_coming(['level' => $to] + $u, 1)[0] ?? null;
    return $h . ($next ? '<p class="lvlup-next">Next, at level ' . $next[0] . ': ' . e($next[2]) . '</p>' : '');
}

// ======================= What a level hands over =======================

/** After a level-up: the newest title is worn, unless the gnome wears one from somewhere else. */
function level_gifts(int $uid, int $from, int $to): void
{
    $new = array_filter(LEVEL_TITLES, fn(int $lv): bool => $lv > $from && $lv <= $to, ARRAY_FILTER_USE_KEY);
    if (!$new) return;
    $worn = (string)q_val('SELECT title FROM users WHERE id = ?', [$uid]);
    if ($worn === '' || in_array($worn, array_column(LEVEL_TITLES, 0), true)) q('UPDATE users SET title = ? WHERE id = ?', [end($new)[0], $uid]);
}

/** Hat trims as pixels: name => [palette, rows]. '.' is empty. */
const LEVEL_TRIMS = [
    'leaf' => [['o' => '#5a2a08', 'a' => '#f2a71f', 'b' => '#ffdf6b'], ['....o....', '...oao...', 'oo.oao.oo', 'oaooaooao', '.oabbbao.', '.oaabaao.', 'oaabbbaao', '.ooabaoo.', '...obo...', '....o....']],
    'feather' => [['o' => '#2b3440', 'a' => '#8fa9bd', 'b' => '#dfe9ef'], ['......oo.', '....oobbo', '...oabbbo', '..oabbbao', '..oabbao.', '.oabbbao.', '.oabbao..', '.oabao...', '.oaoo....', '.oo......', 'o........']],
    'marigold' => [['o' => '#6a3208', 'a' => '#f39a1e', 'b' => '#ffd257'], ['..ooooo..', '.oababao.', 'oabaaabao', 'obaobaabo', 'oaabobaao', 'obaabaabo', 'oabaaabao', '.oababao.', '..ooooo..']],
    'shell' => [['o' => '#6b3a48', 'a' => '#f0a6a0', 'b' => '#ffe3d6'], ['...ooo...', '.oobabooo', 'oabababao', 'obabababo', 'obabababo', '.obababo.', '..obabo..', '.oababao.', '..ooooo..']],
    'plume' => [['o' => '#1d1a1f', 'a' => '#8a8794', 'b' => '#f4f1ea'], ['......ooo', '....oobbo', '...obbbbo', '..obbbbao', '..obbbao.', '.oabbbo..', '.oabbao..', '.oaaao...', '.oaoo....', '.oo......', 'o........']],
    'crown' => [['o' => '#6e4708', 'a' => '#f2b52b', 'b' => '#ffe48a', 'c' => '#d4374a'], ['......ooo......', 'o....obabo....o', 'ao..oabaaao..oa', 'aaooaabaaaaooaa', 'abaaaaaaaaaaaba', 'aaacaaacaaacaaa', 'abbbbbbbbbbbbba', 'ooooooooooooooo']],
];

/** The hat trim this gnome has earned ('' = none): its name in LEVEL_TRIMS. */
function level_trim(array $u): string
{
    $lv = rw_on() ? (int)($u['level'] ?? 1) : 0;
    $trim = '';
    foreach (LEVEL_TITLES as $at => [, $t]) if ($lv >= $at) $trim = $t;
    return $trim;
}

/** The trim as svg pixels with its middle at ($cx, $cy), each pixel $px wide. */
function level_trim_svg(string $trim, float $cx, float $cy, float $px): string
{
    if (!isset(LEVEL_TRIMS[$trim])) return '';
    [$pal, $rows] = LEVEL_TRIMS[$trim];
    $x0 = $cx - strlen($rows[0]) * $px / 2;
    $y0 = $cy - count($rows) * $px / 2;
    $h = '<g data-part="trim" shape-rendering="crispEdges">';
    foreach ($rows as $y => $row) foreach (str_split($row) as $x => $c) {
        if ($c !== '.') $h .= '<rect x="' . ($x0 + $x * $px) . '" y="' . ($y0 + $y * $px) . '" width="' . $px . '" height="' . $px . '" fill="' . $pal[$c] . '"/>';
    }
    return $h . '</g>';
}
