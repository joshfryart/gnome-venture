<?php
declare(strict_types=1);

/**
 * 2.7.00 ROAD KINDS: a few Trail routes are not plain roads (list: data/road_kinds.txt, one line per route: id|kind|tier).
 *   ferry      pay 20 Petals a crossing, at the start of the walk
 *   tunnel     a lantern of at least the route's tier is needed to start the walk
 *   pass       a staff of at least the route's tier is needed to start the walk
 *   toll       at section 1: pay 10 Petals (safer: random fights at half the chance; faster: 5 game minutes a section instead of 10) or take the old road
 *   overgrown  +10 game minutes a section; an axe (any tier) in the satchel = no slowdown
 *   flooded    +10 game minutes a section; Flood Boots in the satchel halve it (+5)
 *   hazard     2.7.06 (Josh): loose scree, thorns or a washed-out stretch: +10 game minutes a section; a walking staff (any tier) in the satchel halves it (+5)
 * Everything here is a plain function: no state of its own except the toll choice, kept in the Trail scene ('toll' 1 paid, 0 refused, missing = not asked yet).
 */

require_once __DIR__ . '/stop_mark_hooks.php';

const RK_FERRY_PETALS = 20;
const RK_TOLL_PETALS = 10;
const RK_SLOW_MIN = 10;          // game minutes added per section on an overgrown or a flooded road
const RK_BOOTS_MIN = 5;          // the same with Flood Boots
const RK_TOLL_MIN = 5;           // game minutes a section on a toll road once the toll is paid (10 on the old road)
const RK_TOLL_ENC = 0.5;         // the share of the random-fight chance left on a paid toll road
const RK_KINDS = ['ferry', 'tunnel', 'pass', 'toll', 'overgrown', 'flooded', 'hazard'];
const RK_ICON = ['ferry' => '⛴️', 'tunnel' => '🔦', 'pass' => '⛰️', 'toll' => '🪙', 'overgrown' => '🌿', 'flooded' => '💧', 'hazard' => '⚠️'];   // 2.7.01: the emoji of the map token (rk_label's), when its drawn marker trail/mark/<kind>.png is missing
const RK_ITEMS = [   // slug => [name, category, rarity, price, description] (Flood Boots are a wearable now)
    'toll-receipt' => ['Toll Receipt', 'other', 4, 1, 'A stamped scrap that says you paid the toll. It has a very small drawing of a bridge on it.'],
];

/** [route id => ['kind' => string, 'tier' => int]] from data/road_kinds.txt. */
function rk_all(): array
{
    static $c = null;
    if ($c !== null) return $c;
    $c = [];
    foreach (@file(__DIR__ . '/data/road_kinds.txt', FILE_IGNORE_NEW_LINES) ?: [] as $l) {
        $l = trim($l);
        if ($l === '' || $l[0] === '#') continue;
        $p = explode('|', $l);
        if (count($p) >= 2 && ctype_digit($p[0]) && in_array($p[1], RK_KINDS, true)) $c[(int)$p[0]] = ['kind' => $p[1], 'tier' => (int)($p[2] ?? 0)];
    }
    return $c;
}

/** The kind of a route (['kind', 'tier']) or null for a plain road, or one the gnome (the signed-in one by default) has mended for good. */
function rk_of(int $routeId, ?int $uid = null): ?array
{
    $k = rk_all()[$routeId] ?? null;
    return $k && rk_mended($uid ?? (int)($GLOBALS['CURRENT_USER']['id'] ?? 0), $routeId, $k['kind']) ? null : $k;
}

/** Is a broken road mended? The Build of a region's road village does all of that region, and the crossings into it. Tunnels and passes ask for a tool for ever. */
function rk_mended(int $uid, int $routeId, string $kind): bool
{
    if ($uid < 1 || rk_tool($kind) !== '' || !rw_on() || !rw_fn('place_open')) return false;
    static $ends = null;
    $ends ??= q('SELECT r.id, a.region_id AS a, b.region_id AS b FROM routes r JOIN locations a ON a.id = r.a_id JOIN locations b ON b.id = r.b_id WHERE r.id IN (' . implode(',', array_keys(rk_all())) . ')')->fetchAll(PDO::FETCH_UNIQUE);
    foreach (array_unique($ends[$routeId] ?? []) as $rid) if (($code = mend_code((int)$rid)) !== '' && place_open($uid, 'road', $code)) return true;
    return false;
}

/** 2.7.01: does the kind's map marker stand on this stretch (0 = the first one walked)? Ferry, tunnel, pass and toll are met where the walk starts; overgrown and flooded slow every stretch. */
function rk_on_stretch(string $kind, int $sec): bool { return in_array($kind, ['overgrown', 'flooded', 'hazard'], true) || ($sec === 0 && in_array($kind, RK_KINDS, true)); }

/** Tool type the kind asks for. */
function rk_tool(string $kind): string { return $kind === 'tunnel' ? 'lantern' : ($kind === 'pass' ? 'staff' : ''); }

/** A short label for the route cards and the Trail strip, or ''. */
function rk_label(?array $k): string
{
    if (!$k) return '';
    return match ($k['kind']) {
        'ferry' => '⛴️ Ferry · ' . RK_FERRY_PETALS . ' Petals',
        'tunnel' => '🔦 Tunnel · lantern tier ' . $k['tier'],
        'pass' => '⛰️ Pass · staff tier ' . $k['tier'],
        'toll' => '🪙 Toll road · ' . RK_TOLL_PETALS . ' Petals',
        'overgrown' => '🌿 Overgrown · slow',
        'flooded' => '💧 Flooded · slow',
        'hazard' => '⚠️ Hazard · slow',
        default => '',
    };
}

/** The tool tiers the roads of a kind ask for, from data/road_kinds.txt, as words for the Almanac page: "tier 2 for some tunnels, tier 3 for others". */
function rk_tiers_text(string $kind, string $plural): string
{
    $t = [];
    foreach (rk_all() as $k) if ($k['kind'] === $kind && $k['tier'] > 0) $t[$k['tier']] = true;
    ksort($t);
    $t = array_keys($t);
    if (count($t) === 2) return 'tier ' . $t[0] . ' for some ' . $plural . ', tier ' . $t[1] . ' for others';
    return $t ? 'tier ' . $t[0] . (count($t) > 1 ? ' to ' . end($t) . ', depending on the road' : '') : 'the tier on the road card';
}

/** One line that says what the kind does (the Almanac page and the walk card). Tunnel and pass: $tier is the road's own tier; 0 = every road of the kind (the Almanac page). */
function rk_text(string $kind, int $tier = 0): string
{
    return match ($kind) {
        'ferry' => 'A ferry crosses the water on this road. It costs ' . RK_FERRY_PETALS . ' Petals each time you set out.',
        'tunnel' => 'A dark tunnel runs through this road. ' . ($tier > 0 ? 'You need a lantern of tier ' . $tier . ' or better to set out.' : 'You need a good enough lantern to set out: ' . rk_tiers_text('tunnel', 'tunnels') . '.'),
        'pass' => 'A mountain pass climbs along this road. ' . ($tier > 0 ? 'You need a staff of tier ' . $tier . ' or better to set out.' : 'You need a good enough staff to set out: ' . rk_tiers_text('pass', 'passes') . '.'),
        'toll' => 'A toll road. Pay ' . RK_TOLL_PETALS . ' Petals at the first stretch and the road is safer (half the surprise fights) and quicker (' . RK_TOLL_MIN . ' game minutes a stretch instead of ' . gclock_time_cost_or('travel', 10) . '). Or take the old road.',
        'overgrown' => 'The road is overgrown: each stretch takes ' . RK_SLOW_MIN . ' game minutes longer. An axe in your satchel clears the way.',
        'flooded' => 'The road is flooded: each stretch takes ' . RK_SLOW_MIN . ' game minutes longer, or ' . RK_BOOTS_MIN . ' with Flood Boots in your satchel.',
        'hazard' => 'A hazardous stretch (scree, thorns, a washed-out bank): each stretch takes ' . RK_SLOW_MIN . ' game minutes longer, or ' . RK_BOOTS_MIN . ' with a walking staff in your satchel.',
        default => '',
    };
}

function gclock_time_cost_or(string $key, int $fallback): int { return gclock_time_cost($key); }

/** Does the gnome carry the item (by slug)? */
function rk_has_item(int $uid, string $slug): bool
{
    $id = item_id_by_slug($slug);
    return $id > 0 && (int)q_val('SELECT qty FROM user_items WHERE user_id = ? AND item_id = ?', [$uid, $id]) > 0;
}

/**
 * Before a walk on this route starts: null = fine, or the reason it cannot start (nothing was spent). Tunnel and pass need the tool; a ferry needs the Petals.
 * Pure of side effects.
 */
function rk_start_check(array $u, array $route): ?string
{
    $k = rk_of((int)$route['id'], (int)$u['id']);
    if (!$k) return null;
    if ($t = rk_tool_refusal($u, $route)) return $t['why'];
    if ($k['kind'] === 'ferry' && (int)($u['coins'] ?? 0) < RK_FERRY_PETALS) return 'The ferry costs ' . RK_FERRY_PETALS . ' Petals and you do not have them.';
    return null;
}

/**
 * 2.9.8: a tunnel or a pass the gnome lacks the tool for (the closed-road mark and rk_start_check() share it):
 * ['why' => the refusal, 'short' => 'Needs a Sturdy lantern', 'tool' => lantern|staff, 'tier' => n], or null.
 */
function rk_tool_refusal(array $u, array $route): ?array
{
    $k = rk_of((int)($route['id'] ?? 0), (int)($u['id'] ?? 0));
    if (!$k || ($k['kind'] !== 'tunnel' && $k['kind'] !== 'pass')) return null;
    $type = rk_tool($k['kind']);
    if (!function_exists('tool_tier')) require_once __DIR__ . '/tools.php';
    if (tool_tier((int)$u['id'], $type) >= $k['tier']) return null;
    if (rw_on()) {   // by its name in the shop, and what makes it be sold there
        require_once __DIR__ . '/shop5.php';
        $name = (string)(array_values(array_filter(TOOL_ITEMS, fn(array $i): bool => $i[0] === $type && $i[1] === $k['tier']))[0][2] ?? 'better ' . $type);
        $shut = shop5_shut($u, item_id_by_slug(tool_slug($name)));
        return ['why' => ($k['kind'] === 'tunnel' ? 'A dark tunnel' : 'A steep mountain pass') . '. You need ' . an($name) . '. ' . ($shut !== '' ? $shut : 'Twigg sells it.'),
            'short' => 'Needs ' . an($name), 'tool' => $type, 'tier' => $k['tier']];
    }
    $names = [1 => 'Worn', 2 => 'Sturdy', 3 => 'Fine', 4 => 'Masterwork'];
    return ['why' => ($k['kind'] === 'tunnel' ? 'A dark tunnel: bring a lantern' : 'A steep mountain pass: bring a walking staff') . ' of tier ' . $k['tier'] . ' (' . ($names[$k['tier']] ?? '') . ') or better.',
        'short' => 'Needs ' . an(($names[$k['tier']] ?? 'better') . ' ' . ($type === 'lantern' ? 'lantern' : 'walking staff')), 'tool' => $type, 'tier' => $k['tier']];
}

/**
 * Game minutes to add per section on this road (overgrown, flooded), and the Petals the ferry takes. [extraMinutesPerSection, petals, note].
 * Does not spend anything.
 */
function rk_start_costs(array $u, array $route): array
{
    $k = rk_of((int)$route['id'], (int)$u['id']);
    if (!$k) return [0, 0, ''];
    $uid = (int)$u['id'];
    if ($k['kind'] === 'ferry') return [0, RK_FERRY_PETALS, '⛴️ You pay ' . RK_FERRY_PETALS . ' Petals for the ferry.'];
    if ($k['kind'] === 'overgrown') {
        if (function_exists('tool_tier') && tool_tier($uid, 'axe') >= 1) return [0, 0, '🪓 Your axe clears the overgrown road.'];
        return [RK_SLOW_MIN, 0, '🌿 The road is overgrown: it takes longer.'];
    }
    if ($k['kind'] === 'flooded') {
        require_once __DIR__ . '/wearables.php'; wear_ensure_items();
        if (wear_has_boots($uid)) return [RK_BOOTS_MIN, 0, '👢 Your flood boots keep you drier: the flooded road is only a little slower.'];
        return [RK_SLOW_MIN, 0, '💧 The road is flooded: it takes longer.'];
    }
    if ($k['kind'] === 'hazard') {   // 2.7.06
        if (function_exists('tool_tier') && tool_tier($uid, 'staff') >= 1) return [RK_BOOTS_MIN, 0, '🦯 Your staff tests the ground: the hazardous road is only a little slower.'];
        return [RK_SLOW_MIN, 0, '⚠️ A hazardous road: it takes longer.'];
    }
    return [0, 0, ''];
}

/** A toll road whose toll has not been answered yet in this walk? ($st = the Trail scene state) */
function rk_toll_open(int $routeId, array $st): bool
{
    $k = rk_of($routeId);
    return $k && $k['kind'] === 'toll' && !isset($st['toll']);
}

/** Is the toll paid in this walk? */
function rk_toll_paid(array $st): bool { return !empty($st['toll']); }

/** The base percent of a random fight per tile on this walk (setting trail_enc_pct, halved on a paid toll road). */
function rk_enc_base(array $st): ?float
{
    if (!rk_toll_paid($st)) return null;
    return (float)setting('trail_enc_pct') * RK_TOLL_ENC;
}

/** Make the road-kind items (the Toll Receipt; the Flood Boots are a wearable: includes/wearables.php) if missing. Safe to call often. */
function rk_ensure_items(): void
{
    static $done = false;
    if ($done) return;
    $done = true;
    try {
        foreach (RK_ITEMS as $slug => [$name, $cat, $rar, $price, $desc]) {
            if (!item_id_by_slug($slug)) db_insert('items', ['name' => $name, 'slug' => $slug, 'category' => $cat, 'rarity' => $rar, 'base_price' => $price, 'description' => $desc, 'edible' => 0, 'tradable' => 0]);
        }
        require_once __DIR__ . '/wearables.php';
        wear_ensure_items();
    } catch (Throwable $e) { error_log('rk_ensure_items: ' . $e->getMessage()); }
}

/**
 * The toll answer at the first stretch, in two steps so a double tap never charges twice.
 * rk_toll_set(): checks the answer is open and affordable and writes it into $sc['st']['toll'] (1 paid, 0 refused). The caller saves the scene
 * with its compare-and-swap; only the request that wins goes on to rk_toll_apply(), which takes the Petals and charges the walk's game time
 * (a toll road's travel time is charged here, not at the start, because the price depends on the answer). [ok, message]
 */
function rk_toll_set(array $u, array &$sc, bool $pay): array
{
    if (!rk_toll_open((int)substr((string)$sc['row']['map_key'], 6), $sc['st'])) return [false, 'There is no toll to settle.'];
    if ($pay && (int)($u['coins'] ?? 0) < RK_TOLL_PETALS) return [false, 'The toll is ' . RK_TOLL_PETALS . ' Petals and you do not have them. You can take the old road instead.'];
    $sc['st']['toll'] = $pay ? 1 : 0;
    return [true, ''];
}

/** After the scene was saved with the answer: take the Petals and the time. Returns the line to show. A toll that cannot be paid any more (the Petals were spent meanwhile) counts as the old road. */
function rk_toll_apply(array $u, bool $pay, int $sections, array $walk = []): string
{
    $uid = (int)$u['id'];
    if ($pay && take_petals($uid, RK_TOLL_PETALS, 'toll road')) {
        rk_ensure_items();
        if (($rid = item_id_by_slug('toll-receipt')) > 0) give_item($uid, $rid, 1);
        walk_charge_minutes($u, $walk, $sections, RK_TOLL_MIN);
        return '🪙 You pay ' . RK_TOLL_PETALS . ' Petals. The toll road is quicker and quieter.';
    }
    walk_charge_minutes($u, $walk, $sections, gclock_time_cost_or('travel', 10));
    return $pay ? 'You could not pay the toll after all: you take the old road.' : 'You take the old road.';
}

/** Charge $minutes of game time for each of $sections stretches (no-op with the game clock off). */
function rk_charge_travel(int $uid, int $sections, int $minPerSection): void
{
    if (!gclock_on() || $minPerSection <= 0) return;
    gclock_ledger_snap($uid);
    game_spend($uid, $minPerSection * max(1, $sections));
}

/** % less game time for every walk from the level that has it (levels.php: walk_fast). */
const RK_FAST_PCT = 25;

/** % less game time for this walk: the level's, and the F05 lasting marks (0 with marks off or when the old Spring in Step is larger, never both). */
function walk_mark_pct(array $u, int $fromId, int $toId, int $routeId): int
{
    if ((int)($u['id'] ?? 0) < 1) return 0;
    $fast = rw_on() && level_has($u, 'walk_fast') ? RK_FAST_PCT : 0;
    if (!mark_hooks_on()) return $fast;
    [, $mk] = mark_vs_old((int)$u['id'], 'walk', mark_ctx_walk($fromId, $toId, $routeId), 'spring_step', 'perk_spring_step');
    return $fast + max(0, $mk);
}

/** A walk's game minutes after $pct % less, at least 1 minute less when it fires (what the planner shows), never under 1 minute a section. */
function walk_game_minutes(int $minutes, int $sections, int $pct): int
{
    return mark_less(max(0, $minutes), $pct, max(1, $sections));
}

/** Charge $perSection game minutes for each of $sections, less this walk's F05 marks. $walk = ['from','to','route']. Returns minutes saved. */
function walk_charge_minutes(array $u, array $walk, int $sections, int $perSection): int
{
    $uid = (int)$u['id'];
    $pct = walk_mark_pct($u, (int)($walk['from'] ?? 0), (int)($walk['to'] ?? 0), (int)($walk['route'] ?? 0));
    if ($pct <= 0) { rk_charge_travel($uid, $sections, $perSection); return 0; }   // exactly the old charge
    if (!gclock_on() || $perSection <= 0) return 0;
    $base = $perSection * max(1, $sections);
    $saved = mark_more($base, $pct);   // at least 1 minute when it fires (2.9.89), never under 1 minute a section below
    $m = max(min($base, max(1, $sections)), $base - $saved);
    gclock_ledger_snap($uid);
    game_spend($uid, $m);
    return $base - $m;
}

/** Game minutes the planner shows for one leg (what start_expedition charges, old-road time on a toll road): marks, tiles and clock on; else null. */
function walk_game_minutes_shown(array $u, array $route, int $fromId): ?int
{
    if (!mark_hooks_on() || !gclock_on()) return null;
    require_once __DIR__ . '/trail_tiles.php';
    if (!trail_on()) return null;
    $to = (int)$route['a_id'] === $fromId ? (int)$route['b_id'] : (int)$route['a_id'];
    $secs = max(1, trail_sections($route));
    [$rkMin] = rk_start_costs($u, $route);
    return walk_game_minutes((gclock_time_cost('travel') + max(0, (int)$rkMin)) * $secs, $secs, walk_mark_pct($u, $fromId, $to, (int)$route['id']));
}
