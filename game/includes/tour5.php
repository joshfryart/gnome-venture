<?php
declare(strict_types=1);

/*
 * The first 30 minutes (rework, design section 11). Loaded by tour.php; only used while rw_on().
 *   users.tour_step points into TOUR5 (1 = first; 0 = no tour). Two kinds of step:
 *     'scene'  a full picture with one line and one button, drawn by game/tour.php
 *     'do'     something the gnome does on a normal page. A one-line plank (tour5_strip) says what and glows where to tap. Done when tour5_done() says so:
 *              the state of the game is asked, not the button that was pressed, so any way of doing it counts and nothing can stick.
 *   What a step needs to remember: stop_prog_get/set($uid, 0, 'tour:base').
 */
/** key => [kind, words (12 at most), page, link, [what to ring, most specific first: selector or [selector, its own words, only while fewer than this many are chosen]]]. Scenes only have the kind; their words are in tour5_scene(). */
const TOUR5_MEND = ['#mendsheet[open] .ms-foot .mbtn', '#mendopen', '.jobp-btn', '#hubpop-s-do .btn'];
const TOUR5_STOCK = [['#mendsheet[open] [data-mtab=stock]:not([aria-selected=true])', 'Radishes first. Tap Stock.'], ...TOUR5_MEND];
const TOUR5_WATER = [['.tool[data-tool=water]:not(.on)', 'Dry as biscuits. Tap "Water".'], '.tool[data-tool=water]'];
const TOUR5_SLEEP = [['main button[name=do][value=home_sleep]', 'Press Sleep.'], ['main button[name=do][value=camp_sleep], main button[name=do][value=villager], main button[name=do][value=bench]', 'Not your own bed. It’ll do for a night.'], ['main button[name=do][value=inn_chores], main button[name=do][value=inn_pay]', 'Not your own bed. It’ll do for a night.'], ['#dockroot [aria-label=Sleep]', 'Now Sleep.'], '#dockroot button[aria-label=Rest]:not([disabled])'];
const TOUR5_ANY = ['.seeds:not(:has(.seed.on)) .seed', 'any of these seeds will do'];
const TOUR5_PACKED = ['#pfv-go', 'Your pieces are packed. Off you go.'];   // the page before a fight
const TOUR5_WALK = 'Pick things up as you go, or just walk on.';
const TOUR5_ON = ['.trailwalkon, form:has([value=trail_next], [value=trail_arrive]) .btn', TOUR5_WALK];
const TOUR5 = [
    'door'     => ['scene'],
    'clear'    => ['do', 'First, clear the rubble. Any way you like.', 'here.php', 'here.php?mend=1&o=s-do', TOUR5_MEND],
    'larder'   => ['scene'],
    'plant'    => ['do', 'Drag along the six beds. One seed drops in each.',  'garden.php', 'garden.php', [['.seeds .seed[aria-label^="Radish"]', 'Pick the radish. It’s quick.'], TOUR5_ANY, ['.tool[data-tool=plant]:not(.on)', 'Six radish seeds, six empty beds. Tap Plant.'], '.bed.is-ready']],
    'water'    => ['do', 'Tap Water twice and it does the lot.', 'garden.php', 'garden.php', TOUR5_WATER],
    'sleep'    => ['do', 'Radishes grow while you sleep. So do most things.', 'gnome.php', 'gnome.php?tab=today', TOUR5_SLEEP],
    'harvest'  => ['do', 'Radishes. The first anybody has grown here in years! You\'ve got a green thumb for sure.', 'garden.php', 'garden.php', ['.round', '.tool[data-tool=harvest]', '.bed.is-ripe']],
    'build'    => ['do', 'Now the roof. Wren’s jar of savings pays for this one.', 'here.php', 'here.php?mend=1&o=s-do', TOUR5_MEND],
    'stock'    => ['do', 'Four radishes for Moss’s larder. Keep the rest. You’ve earned a crunch.', 'here.php', 'here.php?mend=1&o=s-do', TOUR5_STOCK],
    'bracken'  => ['scene'],
    'find'     => ['scene'],
    'choice'   => ['scene'],
    'snail'    => ['scene'],
    'fight'    => ['do', 'It’s frightened, not wicked. Place a piece where the light is.', 'adventure.php', 'adventure.php', [TOUR5_PACKED]],
    'after'    => ['scene'],
    'hatchet'  => ['scene'],
    'home'     => ['scene'],
    'chair'    => ['scene'],
    'sell'     => ['do', 'This is Twigg’s shop. Twigg buys radishes. Tap yours.', 'shop.php', 'shop.php?id={twigg}&tab=sell', [['.stile[data-name="Radish"] .isheet[open] .sgo', 'Sell the lot, or keep a few to crunch.'], '.stile[data-name="Radish"] [data-sheet]', '.sellcrops .btn']],
    'pea'      => ['do', 'We’ll need soup later. It starts with pea seeds. Tap them.', 'shop.php', 'shop.php?id={twigg}', [['.stile[data-name="Pea Seeds"] .isheet[open] .qbtn[data-q="1"]', 'Three of them.', 3], ['.stile[data-name="Pea Seeds"] .isheet[open] .sgo', 'That’s three. Buy.'], '.stile[data-name="Pea Seeds"] [data-sheet]']],
    'onion'    => ['do', 'You have peas. Soup needs one onion.', 'shop.php', 'shop.php?id={twigg}', [['.stile[data-name="Onion Seeds"] .isheet[open] .sgo', 'One will do. Buy.'], '.stile[data-name="Onion Seeds"] [data-sheet]']],
    'rubble'   => ['do', 'Your neighbour Burdock brought a spade. Tap some rubble.', 'garden.php', 'garden.php', [['[data-act=clear]', 'Two at a time. Clear them.'], '.bed.is-rubble']],
    'plant2'   => ['do', 'Plant the peas and the onion. Then anything you like.', 'garden.php', 'garden.php', [['.seeds .seed[aria-label^="Pea"]', 'Peas first. Three of them.'], ['.seeds .seed[aria-label^="Onion"]', 'Now the onion.'], TOUR5_ANY, ['.tool[data-tool=plant]:not(.on)', 'Peas and an onion. Tap Plant.'], '.bed.is-ready']],
    'water2'   => ['do', 'Tap it again. In they go.', 'garden.php', 'garden.php', TOUR5_WATER],
    'sleep2'   => ['do', 'That’s a whole day’s mending. Bed.', 'gnome.php', 'gnome.php?tab=today', TOUR5_SLEEP],
    'harvest2' => ['do', 'Rain waters for you today. Pick the peas and the onion.', 'garden.php', 'garden.php', ['.round', '.tool[data-tool=harvest]', '.bed.is-ripe']],
    'dark'     => ['scene'],
    'market'   => ['do', 'Follow the road to the Market.', 'here.php', 'here.php', [TOUR5_ON, '[id^=hubpop-routes] .hroute[open] form:has([name=route_id][value="{market}"]) .btn', '[id^=hubpop-routes] a.rmpin[data-route="{market}"]', ['.mbtn--road', 'The Market is on the way. Off you go.'], '#hs-routes']],
    'clover'   => ['scene'],
    'honey'    => ['do', 'On to Honeybrook. It’s the one with no lights.', 'here.php', 'here.php', [TOUR5_ON, '[id^=hubpop-routes] .hroute[open] form:has([name=route_id][value="{honey}"]) .btn', '[id^=hubpop-routes] a.rmpin[data-route="{honey}"]', '.mbtn--road', '#hs-routes']],
    'clear2'   => ['do', 'Somebody is sitting on the rubble. Go and have a word.', 'here.php', 'here.php?mend=1&o=s-do', [TOUR5_PACKED, ...TOUR5_MEND]],
    'birch'    => ['scene'],
    'build2'   => ['do', 'Birch grows off any road. These three are for Honeybrook.', 'here.php', 'here.php?mend=1&o=s-do', TOUR5_MEND],
    'lit'      => ['scene'],
    'cook'     => ['scene'],
    'eat'      => ['scene'],
    'page'     => ['scene'],
];

/** Where the mending steps are. Anywhere else the plank leads back (the 'lost' scene). */
const TOUR5_PLACE = ['clear' => 'v-na-1-1', 'build' => 'v-na-1-1', 'stock' => 'v-na-1-1', 'clear2' => 'v-na-1-2', 'build2' => 'v-na-1-2'];
/** Steps that need some energy: a gnome with less than this gets a sandwich first (the 'tired' scene). */
const TOUR5_WORK = ['clear', 'build', 'market', 'honey', 'clear2', 'build2'];
const TOUR5_TIRED = 3;
const TOUR5_HEAVY = ['clear', 'build', 'clear2', 'build2'];
const TOUR5_SANDWICH = 15;
/** What the garden gives away on which steps (energy, and watering in the rain). */
const TOUR5_FREE = ['plant' => ['plant', 'plant2'], 'water' => ['water', 'water2'], 'clear' => ['rubble']];
/** Until this step the page stays quiet: no letters, stamps, milestones or new-page notes. */
const TOUR5_QUIET_TO = 'sleep2';
const TOUR5_SNAIL = 'garden-snail';
const TOUR5_GIFT = 150;
const TOUR5_RUBBLE = 6;   // rubble beds of a new garden
const TOUR5_ROOF = 80;   // what Honeybrook's Build costs
const TOUR5_SOUP = ['pea' => 3, 'onion' => 1];

/** The rework's tour instead of the old one? */
function tour5_on(): bool
{
    return rw_on();
}

/** What the tour asks about; loaded when a gnome is on it. */
function tour5_load(): void
{
    foreach (['stops', 'mend', 'adventure', 'garden5'] as $f) if (is_file(__DIR__ . '/' . $f . '.php')) require_once __DIR__ . '/' . $f . '.php';
}

function tour5_keys(): array
{
    static $k = null;
    return $k ??= array_keys(TOUR5);
}

/** The key of a step number, '' when there is none. */
function tour5_key(int $step): string
{
    return tour5_keys()[$step - 1] ?? '';
}

function tour5_no(string $key): int
{
    return (int)array_search($key, tour5_keys(), true) + 1;
}

/** The key this gnome is at, '' = no tour. */
function tour5_at(int $uid): string
{
    return tour5_key((int)q_val('SELECT tour_step FROM users WHERE id = ?', [$uid]));
}

/** Is the tour running and at or before this step? */
function tour5_before(int $uid, string $key): bool
{
    $n = (int)q_val('SELECT tour_step FROM users WHERE id = ?', [$uid]);
    return $n > 0 && $n <= tour5_no($key);
}

function tour5_loc(string $slug): array
{
    static $m = [];
    return $m[$slug] ??= q_one('SELECT * FROM locations WHERE slug = ?', [$slug]) ?? [];
}

function tour5_qty(int $uid, string $slug): int
{
    return (int)q_val('SELECT ui.qty FROM user_items ui JOIN items i ON i.id = ui.item_id WHERE ui.user_id = ? AND i.slug = ?', [$uid, $slug]);
}

/** ['ready' => n, 'dry' => n, 'planted' => n, 'ripe' => n, 'rubble' => n, 'pest' => n] of the garden, and '=pea' => beds with peas. */
function tour5_beds(int $uid): array
{
    tour5_load();
    $n = array_fill_keys(['ready', 'dry', 'planted', 'ripe', 'rubble', 'pest'], 0);
    if (!function_exists('g5_state')) return $n;
    foreach (g5_state($uid)['tiles'] ?? [] as $t) {
        $n[$t['state']] = ($n[$t['state']] ?? 0) + 1;
        if ($t['crop'] !== null) $n['=' . $t['crop']] = ($n['=' . $t['crop']] ?? 0) + 1;
    }
    return $n;
}

/** What was true when this step began. */
function tour5_base(int $uid): array
{
    tour5_load();
    return stop_prog_get($uid, 0, 'tour:base')[1] ?: [];
}

/** Move to a step (its number; past the end = the tour is over) and remember where things stand. */
function tour5_go(int $uid, int $to): void
{
    tour5_load();
    if ($to > count(TOUR5)) $to = 0;
    if (q('UPDATE users SET tour_step = ?, tour_ask = 0 WHERE id = ? AND tour_step > 0', [$to, $uid])->rowCount() !== 1) return;
    if (($GLOBALS['CURRENT_USER']['id'] ?? 0) == $uid) $GLOBALS['CURRENT_USER']['tour_step'] = $to;
    $u = q_one('SELECT game_day, coins FROM users WHERE id = ?', [$uid]);
    stop_prog_set($uid, 0, 'tour:base', $to, ['day' => (int)$u['game_day'], 'coins' => (int)$u['coins']]);
}

/** Has the gnome done what this step asks? */
function tour5_done(int $uid, string $key): bool
{
    $u = q_one('SELECT * FROM users WHERE id = ?', [$uid]);
    $b = tour5_base($uid);
    $poppy = fn(string $k): bool => in_array($k, tour5_mended($uid, 'v-na-1-1'), true);
    $honey = fn(string $k): bool => in_array($k, tour5_mended($uid, 'v-na-1-2'), true);
    $at = (string)q_val('SELECT slug FROM locations WHERE id = ?', [(int)$u['location_id']]);
    $out = active_expedition_any($uid);
    switch ($key) {
        case 'clear':  return $poppy('clear');
        case 'build':  return $poppy('build');
        case 'stock':  return $poppy('stock');
        case 'clear2': return $honey('clear');
        case 'build2': return $honey('build');
        case 'plant':
            $n = tour5_beds($uid);
            return $n['planted'] + $n['dry'] + $n['ripe'] > 0 && (tour5_qty($uid, 'radish-seed') < 1 || $n['ready'] < 1);
        case 'plant2':
            return (tour5_qty($uid, 'pea-seed') < 1 && tour5_qty($uid, 'onion-seed') < 1) || tour5_beds($uid)['ready'] < 1;
        case 'water': case 'water2':
            return tour5_beds($uid)['dry'] < 1;
        case 'sleep': case 'sleep2':
            return (int)$u['game_day'] > (int)($b['day'] ?? 0);
        case 'harvest':
            return tour5_beds($uid)['ripe'] < 1;
        case 'harvest2':
            return tour5_beds($uid)['ripe'] < 1 || (tour5_qty($uid, 'pea') >= 3 && tour5_qty($uid, 'onion') >= 1);
        case 'fight':  return (bool)stop_prog_get($uid, 0, 'tour:snail')[0];
        case 'sell':   return (int)$u['coins'] > (int)($b['coins'] ?? 0) || tour5_qty($uid, 'radish') < 1;
        case 'pea': case 'onion': return tour5_qty($uid, $key . '-seed') + tour5_qty($uid, $key) + (tour5_beds($uid)['=' . $key] ?? 0) >= TOUR5_SOUP[$key];
        case 'rubble': return tour5_beds($uid)['rubble'] < TOUR5_RUBBLE;   // one pair cleared, now or before
        case 'market': return !$out && in_array($at, ['market-na', 'v-na-1-2'], true);
        case 'honey':  return !$out && $at === 'v-na-1-2';
    }
    return false;
}

/** Green Pea Soup: its recipe row, 'item' = the slug of the dish. */
function tour5_soup(): ?array
{
    static $r = null;
    return $r ??= q_one("SELECT r.*, i.slug AS item FROM recipes r JOIN items i ON i.id = r.output_item_id WHERE i.slug = 'green-pea-soup'");
}

/** The first pot at the mended hearth: ready at once, with everything a pot gives (XP, the recipe's page). */
function tour5_cook(int $uid): void
{
    require_once __DIR__ . '/crafting.php';
    if (!$r = tour5_soup()) return;
    foreach (TOUR5_SOUP as $c => $n) give_item($uid, item_id_by_slug($c), -$n);
    if (!q_val('SELECT 1 FROM user_recipes WHERE user_id = ? AND recipe_id = ?', [$uid, (int)$r['id']])) db_insert('user_recipes', ['user_id' => $uid, 'recipe_id' => (int)$r['id'], 'learned_at' => now(), 'made' => 0]);
    $pot = db_insert('cook_pots', ['user_id' => $uid, 'recipe_id' => (int)$r['id'], 'makes' => 1, 'dishes' => 1, 'started_at' => now(), 'ready_at' => now(), 'score' => 0]);
    cook_collect_one(q_one('SELECT * FROM users WHERE id = ?', [$uid]), (int)$pot);
}

/** The steps done at a place: ['clear', 'build', ...]. */
function tour5_mended(int $uid, string $slug): array
{
    tour5_load();
    $loc = tour5_loc($slug);
    $p = $loc ? mend_place($loc) : null;
    return $p ? mend_done($uid, $loc, $p) : [];
}

function active_expedition_any(int $uid): bool
{
    return (bool)q_val("SELECT 1 FROM expeditions WHERE user_id = ? AND status = 'active' LIMIT 1", [$uid]);
}

/** Called on every page of a gnome on the tour: go past every 'do' step that is done, keep things quiet. Returns the step. */
function tour5_settle(int $uid, int $step): int
{
    if ($step > count(TOUR5)) { tour5_go($uid, count(TOUR5) + 1); return 0; }
    $from = $step;
    try {
        while (($k = tour5_key($step)) !== '' && TOUR5[$k][0] === 'do' && tour5_done($uid, $k)) tour5_go($uid, ++$step);
        if ($step !== $from || in_array($k, ['stock', 'pea', 'onion', 'build2'], true)) tour5_help($uid, $k);
    } catch (Throwable $e) { error_log('tour5: ' . $e->getMessage()); }
    unset($_SESSION['hv_note']);   // the Morning round has just shown the basket
    if ($step <= tour5_no(TOUR5_QUIET_TO)) tour5_quiet();
    tour5_road($uid, tour5_key($step));
    if ($step !== $from) $_SESSION['t5_show'] = 1;
    if (!empty($_SESSION['t5_show']) && (TOUR5[tour5_key($step)][0] ?? '') === 'scene' && !is_post() && ($_SERVER['HTTP_X_REQUESTED_WITH'] ?? '') !== 'fetch' && basename((string)($_SERVER['SCRIPT_NAME'] ?? '')) !== 'tour.php') {   // the picture comes by itself, once
        unset($_SESSION['t5_show']);
        $_SESSION['flash'] = array_values(array_filter($_SESSION['flash'] ?? [], fn($f): bool => $f['type'] === 'err'));
        redirect('tour.php');
    }
    return tour5_key($step) === '' ? 0 : $step;
}

/** Nobody gets stuck: what a step needs and the gnome has eaten, sold or lost turns up again. */
function tour5_help(int $uid, string $key): void
{
    $give = function (string $slug, int $need, string $say) use ($uid): void {
        $lack = $need - tour5_qty($uid, $slug);
        if ($lack < 1 || !($id = item_id_by_slug($slug))) return;
        give_item($uid, $id, $lack);
        flash($say);
    };
    if ($key === 'stock') {
        if (tour5_beds($uid)['ripe'] < 1) $give('radish', 4, 'Moss finds a few more radishes behind the stove. Nobody asks.');
    } elseif ($key === 'pea' || $key === 'onion') {
        $lack = 0;
        foreach (TOUR5_SOUP as $c => $n) $lack += max(0, $n - tour5_qty($uid, $c . '-seed') - tour5_qty($uid, $c)) * 10;
        if ((int)q_val('SELECT coins FROM users WHERE id = ?', [$uid]) < $lack) foreach (TOUR5_SOUP as $c => $n) $give($c . '-seed', $n, 'Wren had a twist of soup seeds in a hat. They’re yours.');
    } elseif ($key === 'cook') {
        foreach (TOUR5_SOUP as $c => $q) $give($c, $q, 'Somebody at the inn has put soup things on the table.');
    } elseif ($key === 'build2' && basename((string)($_SERVER['SCRIPT_NAME'] ?? '')) === 'here.php' && !is_post()) {
        $lack = TOUR5_ROOF - (int)q_val('SELECT coins FROM users WHERE id = ?', [$uid]);
        if ($lack < 1) return;
        q('UPDATE users SET coins = coins + ? WHERE id = ?', [$lack, $uid]);
        flash('Wren counts ' . $lack . ' Petals out of a jar. “For the roof. Not for hats.”');
    }
}

/** Letters, stamps, milestones and page notes wait: they are still in the Almanac and the message list of the game, only not on top of the first day. */
function tour5_quiet(): void
{
    unset($_SESSION['new_pages'], $_SESSION['prizes'], $_SESSION['lvlup']);
    if (empty($_SESSION['flash'])) return;
    $_SESSION['flash'] = array_values(array_filter($_SESSION['flash'], fn($f): bool => $f['type'] === 'err' || !preg_match('/letter from|stamp|passport|milestone|Almanac|badge|level \d|new page|festival|calling/iu', (string)$f['msg'])));
}

/** Is this a mending step, and the gnome in another place? */
function tour5_lost(int $uid, string $key): bool
{
    return isset(TOUR5_PLACE[$key]) && !active_expedition_any($uid) && (int)q_val('SELECT location_id FROM users WHERE id = ?', [$uid]) !== (int)(tour5_loc(TOUR5_PLACE[$key])['id'] ?? 0);
}

/** Is somebody standing in the way on this walk? */
function tour5_foe(int $uid): bool
{
    return (bool)q_val("SELECT 1 FROM expeditions WHERE user_id = ? AND status = 'active' AND encounter IS NOT NULL AND encounter <> ''", [$uid]);
}

/** Too tired for what comes next? */
function tour5_tired(int $uid, string $key): bool
{
    return in_array($key, TOUR5_WORK, true) && !active_expedition_any($uid) && (int)q_val('SELECT energy FROM users WHERE id = ?', [$uid]) < TOUR5_TIRED;
}

/** What has to be put right before this step can go on: 'lost', 'tired' or ''. */
function tour5_snag(int $uid, string $key): string
{
    return tour5_lost($uid, $key) ? 'lost' : (tour5_tired($uid, $key) ? 'tired' : '');
}

/** Put it right: a short way back to the mend, or a sandwich. Returns where to go on. */
function tour5_unsnag(int $uid, string $key): string
{
    if (tour5_tired($uid, $key)) q('UPDATE users SET energy = ? WHERE id = ? AND energy < ?', [TOUR5_SANDWICH, $uid, TOUR5_TIRED]);
    if (tour5_lost($uid, $key)) q('UPDATE users SET location_id = ?, location = ? WHERE id = ?', [(int)($to = tour5_loc(TOUR5_PLACE[$key]))['id'], $to['region'], $uid]);
    return tour5_link($key);
}

/** The link of a step, for the gnome's own world. */
function tour5_link(string $key): string
{
    if (TOUR5[$key][0] === 'scene') return 'tour.php';
    if ($key === 'fight' && !tour5_foe((int)($GLOBALS['CURRENT_USER']['id'] ?? 0))) return 'tour.php';
    $uid = (int)($GLOBALS['CURRENT_USER']['id'] ?? 0);
    if (tour5_snag($uid, $key)) return 'tour.php';
    if (isset(TOUR5_PLACE[$key]) && active_expedition_any($uid)) return 'adventure.php';
    $l = TOUR5[$key][3];
    if (str_contains($l, '{twigg}')) $l = str_replace('{twigg}', (string)(int)q_val("SELECT id FROM shops WHERE slug = 'twigg-s-seed-emporium'"), $l);
    return $l;
}

/** The places to ring, for the page script. {market} and {honey} = the roads Poppyburrow to the Market, and the Market to Honeybrook. */
function tour5_targets(string $key): string
{
    $j = (string)json_encode(TOUR5[$key][4], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    if (!in_array($key, ['market', 'honey'], true)) return $j;
    $road = fn(string $a, string $b): string => (string)(int)q_val('SELECT id FROM routes WHERE (a_id = ? AND b_id = ?) OR (b_id = ? AND a_id = ?) LIMIT 1', [$x = (int)(tour5_loc($a)['id'] ?? 0), $y = (int)(tour5_loc($b)['id'] ?? 0), $x, $y]);
    return strtr($j, ['{market}' => $road('v-na-1-1', 'market-na'), '{honey}' => $road('market-na', 'v-na-1-2')]);
}

/** The first stretch to Honeybrook has a berry patch: ring Look, once, so a new gnome knows that the road has things to do. */
function tour5_berries(int $uid): array
{
    $at = q_val("SELECT step FROM expeditions WHERE user_id = ? AND status = 'active'", [$uid]);
    if ($at === false || $at === null || (int)$at > 0 || !function_exists('sights_v2_on') || q_val('SELECT 1 FROM trail_sight_uses WHERE user_id = ? LIMIT 1', [$uid])) return [];
    return [['#hubpop-tsights[open] .btn[name=gosg][value$="-berrypatch"]', 'Over there. Tap it.'], ['#hubpop-tsights[open] [id$="-berrypatch"] .sgv2do .btn', 'Go on. Nobody’s counting.'], ['body:not(:has(.tilemap.tmplay, .tilemap[data-walk]:not([data-played]))) .tr5-acts .trailsights:has(.n)', 'Berries, just off the road. Tap Look.']];
}

/** The plank at the edge of the page: Wren's face, one line, and a button when the thing is on another page. */
function tour5_strip(int $step): string
{
    $k = tour5_key($step);
    if ($k === '') return '';
    $scene = TOUR5[$k][0] === 'scene';
    $page = $GLOBALS['t5_page'] ?? basename((string)($_SERVER['SCRIPT_NAME'] ?? ''));
    $words = $scene ? '' : TOUR5[$k][1];
    [$tpage, $link] = $scene ? ['', ''] : [TOUR5[$k][2], ''];
    $aims = $scene ? '[]' : tour5_targets($k);
    $uid = (int)($GLOBALS['CURRENT_USER']['id'] ?? 0);
    $road = isset(TOUR5_PLACE[$k]) && active_expedition_any($uid) && !($k === 'clear2' && tour5_foe($uid));   // out walking in the middle of a mend
    $snag = tour5_snag($uid, $k);
    if ($k === 'honey' && $page === 'adventure.php' && ($berry = tour5_berries($uid))) $aims = (string)json_encode([...$berry, ...json_decode($aims, true)], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    if ($road) { $words = 'Finish this walk first. The work will still be there.'; $aims = (string)json_encode([TOUR5_ON, ['.ws-f-return .ws-b', 'The road is just over there. Back to it.']]); }
    if (!$snag && !$road && in_array($k, TOUR5_HEAVY, true) && mend_blocks_left($uid) < 1) {   // the heavy work of the day went into another place
        $words = 'That’s all the heavy work for today. Sleep on it.'; $aims = (string)json_encode(TOUR5_SLEEP, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        [$tpage, $link] = [TOUR5['sleep'][2], TOUR5['sleep'][3]];
    }
    if ($snag === 'tired') $words = 'You’re worn out. I’ve got a sandwich for you.';
    if ($snag === 'lost') $words = 'This isn’t ' . tour5_loc(TOUR5_PLACE[$k])['name'] . '. I know a short way back.';
    $here = !$snag && !$scene && ($page === $tpage || ($page === 'adventure.php' && ($road || in_array($k, ['market', 'honey', 'clear2'], true))));
    if ($road && $page !== 'adventure.php') $here = false;
    if (!empty($GLOBALS['t5_scene'])) return '';
    return '<div id="w5strip" class="' . ($scene ? 'w5-scene' : ($here ? 'w5-here' : 'w5-away')) . '" data-k="' . e($k) . '"' . ($step <= tour5_no(TOUR5_QUIET_TO) ? ' data-quiet="1"' : '') . ' data-src="' . e(url('tour.php?strip=' . $page)) . '" data-targets="' . e($aims) . '" role="status">'
        . '<img src="' . e(url('assets/img/welcome/wren-portrait.png')) . '" width="36" height="36" alt="Wren">'
        . ($words !== '' ? '<span class="w5-t">' . e($words) . '</span>' : '')
        . '<a class="w5-go" href="' . e(url($link ?: tour5_link($k))) . '">' . ($scene ? 'Go on' : 'Go') . '</a></div>';
}

// ======================= Scenes (game/tour.php) =======================

/**
 * The scene of a step: ['pic' => file in assets/img, 'who' => [picture, name] or null, 'say' => [line, ...], 'btn' => [[value, label], ...], 'gift' => [[emoji, text], ...], 'cls' => extra class].
 */
function tour5_scene(int $uid, string $key): array
{
    tour5_load();
    $u = q_one('SELECT * FROM users WHERE id = ?', [$uid]);
    $poppy = tour5_loc('v-na-1-1'); $honey = tour5_loc('v-na-1-2');
    $pic = fn(array $loc, string $st): string => tour5_place_pic($loc, $st);
    $moss = [tour5_folk_pic($poppy, 1), 'Moss']; $brack = ['assets/img/folk/portrait/folk-hare-1.png', 'Bracken'];
    $wren = ['assets/img/welcome/wren-portrait.png', 'Wren'];
    $path = 'assets/img/scenes/stage-grassland.png'; $pond = 'assets/img/scenes/stage-wetland.png';
    $pot = 'assets/img/craftmap/cooking.png';
    $alder = $key === 'eat' ? [tour5_folk_pic($honey, 1), (string)strtok((string)(tour5_folk($honey, 1)['name'] ?? ''), ' ')] : null;
    $s = match ($key) {
        'door' => ['pic' => $pic($poppy, 'ruin'), 'who' => $moss, 'say' => ['“Hello! I’m Moss, and this was Poppyburrow’s best house until the quake. Try not to look at the roof.”'], 'btn' => [['', 'Look at the roof']]],
        'larder' => ['pic' => $pic($poppy, 'work'), 'who' => $moss, 'say' => ['“The stove works again! There’s nothing to put on it, mind. Could you grow us some radishes?”'], 'btn' => [['', 'Plant something']], 'gift' => [['radish-seed', '6 radish seeds, in your satchel']]],
        'bracken' => ['pic' => $pic($poppy, 'fixed'), 'who' => $moss, 'say' => ['“My brother Bracken went to guard some trees until help came. He’s still there. Could you fetch him?”'], 'btn' => [['', 'Set off']]],
        'find' => ['pic' => $path, 'who' => null, 'say' => ['A birch log lies across the path, chewed at one end. It’s good wood, and roofs need wood.'], 'btn' => [['', 'Take it']], 'gift' => [['birch-log', '1 birch log']], 'at' => 1],
        'choice' => ['pic' => 'assets/img/scenes/stage-forest.png', 'who' => null, 'say' => ['The path splits round a puddle. There’s a dry way and a quick way.'], 'btn' => [['dry', 'Dry'], ['quick', 'Quick']], 'at' => 2],
        'snail' => ['pic' => $pond, 'who' => ['assets/img/ph/creature-garden-snail.png', 'Garden Snail'], 'say' => ['A snail is sitting on one of Bracken’s trees. The quake gave it a fright, and it never got over it.'], 'btn' => [['', 'Calm it']], 'at' => 3],
        'fight' => ['pic' => $pond, 'who' => ['assets/img/ph/creature-garden-snail.png', 'Garden Snail'], 'say' => ['The snail is still on the tree. It has all day. So have you.'], 'btn' => [['', 'Try again']], 'at' => 3],
        'after' => ['pic' => $pond, 'who' => ['assets/img/ph/creature-garden-snail.png', 'Garden Snail'], 'say' => ['The snail puts its horns out, one at a time, and looks at the sky as though somebody had just switched it on.'], 'btn' => [['', 'Find Bracken']]],
        'hatchet' => ['pic' => 'assets/img/scenes/stage-forest-v2.png', 'who' => $brack, 'say' => ['“Has help come? Good. My legs have gone to sleep. Have my trusty hatchet. I only ever leaned on it.”'], 'btn' => [['', 'Walk home together']], 'gift' => [['hatchet', 'Bracken’s hatchet']]],
        'home' => ['pic' => $pic($poppy, 'fixed'), 'who' => $brack, 'say' => ['“You kept my chair, good. I like sitting on it”'], 'btn' => [['', 'Let them talk']], 'cls' => 't5-quiet t5-bunting'],
        'chair' => ['pic' => $pic($poppy, 'fixed'), 'who' => $wren, 'say' => ['“Poppyburrow is mended! The Hollow’s Long Table has thirty-six chairs, one for everybody who got lost. Bracken’s is filled. Thirty-five more folk to find!”'], 'btn' => [['', 'What’s next?']], 'gift' => tour5_place_piece(), 'cls' => 't5-bunting'],
        'dark' => ['pic' => $pic($honey, 'ruin'), 'who' => $wren, 'say' => ['“Next is Honeybrook. The inn there has been dark since the quake. The road goes through the Market.”'], 'btn' => [['', 'Take the road']]],
        'clover' => ['pic' => 'assets/img/scenes/here-town-na-work.png', 'who' => [tour5_npc_pic('clover-puddlejump'), 'Clover'], 'say' => ['“You’re the one with the trowel. Hm. Thought you’d be taller. Honeybrook’s that way.”'], 'btn' => [['', 'That way']]],
        'birch' => ['pic' => 'assets/img/scenes/stage-forest-v2.png', 'who' => null, 'say' => ['A birch is leaning on Honeybrook’s fence, ready to fall. You have a hatchet, so you can help it down.'], 'btn' => [['', 'Chop it up']], 'gift' => [['birch-log', '3 birch logs']]],
        'lit' => ['pic' => $pic($honey, 'fixed'), 'who' => null, 'say' => ['The inn has a fire again! Three people have come in to warm up, and one has brought a chair.'], 'btn' => [['', 'Make soup']], 'cls' => 't5-quiet'],
        'cook' => ['pic' => $pot, 'who' => null, 'say' => ['Three peas and one onion, in a borrowed pot.'], 'btn' => [['', 'Stir it']], 'gift' => [['green-pea-soup', '1 Green Pea Soup']]],
        'eat' => (int)$u['energy'] >= max_energy($u) ? ['pic' => $pot, 'who' => $alder, 'say' => ['“It’s very green. Take it along for later. You look full already.”'], 'btn' => [['', 'Keep it for the road']], 'gift' => [['green-pea-soup', 'It’s in your satchel, for a tired day']]] : ['pic' => $pot, 'who' => $alder, 'say' => ['“It’s very green. No, sit and have some. You cooked it.”'], 'btn' => [['', 'Eat it']], 'gift' => [['⚡', (int)$u['energy'] . ' of ' . max_energy($u) . ' energy']]],
        'page' => ['pic' => $pic($poppy, 'fixed'), 'who' => $wren, 'say' => ['“That’s page one of the book I’m writing about mending the Hollow! Two more villages need you. Cloverholt wants its mill back, Acornby its workshop. Which first?”'],
            'btn' => [['mill', 'The mill'], ['workshop', 'The workshop']], 'gift' => array_merge([['🌸', TOUR5_GIFT . ' Petals, from Wren’s jar']], isset($_SESSION['t5_ate']) ? [['⚡', 'Soup: ' . $_SESSION['t5_ate']]] : []), 'pair' => [$pic($poppy, 'ruin'), $pic($poppy, 'fixed')]],
        'lost' => ['pic' => $path, 'who' => $wren, 'say' => ['“I know a short way back, through a gap in the hedge.”'], 'btn' => [['', 'Follow Wren']]],
        'tired' => ['pic' => $path, 'who' => $wren, 'say' => ['“Sit down, have a rest. It’s cheese. I made two, and I only ever eat one and a half.”'], 'btn' => [['', 'Eat the sandwich']], 'gift' => [['⚡', TOUR5_SANDWICH . ' energy']]],
        default => ['pic' => $path, 'who' => null, 'say' => [''], 'btn' => [['', 'Go on']]],
    };
    return $s + ['gift' => [], 'cls' => '', 'at' => 0, 'pair' => []];
}

/** The picture of a place in a state (ruin, work, fixed). */
function tour5_place_pic(array $loc, string $state): string
{
    require_once __DIR__ . '/here_view.php';
    require_once __DIR__ . '/stop_art.php';
    $f = here_layout_find(here_layouts_all(), 'stop', (string)($loc['landscape'] ?? ''), (string)($loc['slug'] ?? ''), here_layout_ctx($loc, 'stop'));
    $file = $f ? stop_art_scene($f[0], $state) : 'here-stop.png';
    return is_file(APP_ROOT . '/assets/img/scenes/' . $file) ? 'assets/img/scenes/' . $file : 'assets/img/scenes/here-stop.png';
}

function tour5_folk(array $loc, int $slot): ?array
{
    require_once __DIR__ . '/stop_folk.php';
    stop_folk_ensure($loc);
    return q_one('SELECT * FROM stop_folk WHERE location_id = ? AND slot = ?', [(int)$loc['id'], $slot]);
}

function tour5_folk_pic(array $loc, int $slot): string
{
    $f = tour5_folk($loc, $slot);
    return $f ? stop_folk_art($f, 'portrait') : '';
}

function tour5_npc_pic(string $slug): string
{
    $f = 'assets/img/ph/npc-' . $slug . '.png';
    return is_file(APP_ROOT . '/' . $f) ? $f : '';
}

/** The place piece of Poppyburrow on the chair card, when there is one. */
function tour5_place_piece(): array
{
    foreach (@file(__DIR__ . '/data/pf5_place_pieces.txt', FILE_IGNORE_NEW_LINES) ?: [] as $l) {
        $p = explode('|', $l);
        if (($p[1] ?? '') === 'v-na-1-1') return [['🧩', 'A new piece for your box: ' . $p[2]]];
    }
    return [];
}

/** The gnome pressed the button of the scene it is on. Returns where to go next. */
function tour5_press(int $uid, string $key, string $pick = ''): string
{
    tour5_load();
    $u = q_one('SELECT * FROM users WHERE id = ?', [$uid]);
    $give = function (string $slug, int $n) use ($uid): void { if ($id = item_id_by_slug($slug)) give_item($uid, $id, $n); };
    switch ($key) {
        case 'find': $give('birch-log', 1); break;
        case 'choice':
            if ($pick === 'dry') $give('chanterelle', 1);
            stop_prog_set($uid, 0, 'tour:way', $pick === 'dry' ? 1 : 2);
            break;
        case 'snail': case 'fight':
            tour5_snail($u);
            if ($key === 'snail') tour5_go($uid, tour5_no('fight'));
            return 'adventure.php';
        case 'clover':
            require_once __DIR__ . '/journey_v2.php';
            journey_v2_said_hello($uid, 'clover-puddlejump');   // the Story asks for it: they have just met
            break;
        case 'after': tour5_off_road($u); break;
        case 'hatchet':
            tour5_off_road($u);
            if (tour5_qty($uid, 'hatchet') < 1) $give('hatchet', 1);
            stop_prog_set($uid, 0, 'tour:snail', 1);
            if (!in_array('home', tour5_mended($uid, 'v-na-1-1'), true)) {
                $r = mend_do(q_one('SELECT * FROM users WHERE id = ?', [$uid]), (int)tour5_loc('v-na-1-1')['id'], 'bring', 4);
                if (!$r['ok']) { flash($r['msgs'][0], 'err'); return 'here.php'; }
            }
            break;
        case 'birch':
            if (($n = 3 - tour5_qty($uid, 'birch-log')) > 0) $give('birch-log', $n);
            unlock_entries($uid, 'gather:birch-log');
            break;
        case 'cook':
            tour5_help($uid, 'cook');
            tour5_cook($uid);
            break;
        case 'eat':
            require_once __DIR__ . '/gnome.php';
            $was = (int)$u['energy'];
            if ($was < max_energy($u) && ($soup = tour5_soup())) eat_item($u, (int)$soup['output_item_id'], true);
            $now = (int)q_val('SELECT energy FROM users WHERE id = ?', [$uid]);
            if ($now > $was) $_SESSION['t5_ate'] = $was . ' to ' . $now . ' energy';
            break;
        case 'page':
            unset($_SESSION['t5_ate']);
            q('UPDATE users SET coins = coins + ? WHERE id = ?', [TOUR5_GIFT, $uid]);
            require_once __DIR__ . '/destination.php';
            $slug = R5_SERVICE['NA'][$pick === 'workshop' ? 'workshop' : 'mill'] ?? '';
            if ($slug !== '' && ($l = tour5_loc($slug))) dest_set($uid, (int)$l['id']);
            tour5_go($uid, count(TOUR5) + 1);
            flash('The other one is happy to wait for you.');
            return 'here.php';
    }
    $to = tour5_no($key) + 1;
    tour5_go($uid, $to);
    $to = tour5_settle($uid, $to);
    return $to ? tour5_link(tour5_key($to)) : 'here.php';
}

/** The snail on the planks: a short wander with one small, tired creature in it. */
function tour5_snail(array $u): void
{
    $uid = (int)$u['id'];
    require_once __DIR__ . '/adventure.php';
    require_once __DIR__ . '/explore.php';
    $exp = active_expedition($uid);
    if ($exp && !empty($exp['encounter'])) return;
    $home = tour5_loc('v-na-1-1');
    if (!$exp) {
        q('UPDATE users SET location_id = ?, location = ? WHERE id = ?', [(int)$home['id'], $home['region'], $uid]);
        $gc = gnome_combat($u, true);
        db_insert('expeditions', ['user_id' => $uid, 'from_id' => (int)$home['id'], 'to_id' => (int)$home['id'], 'route_id' => 0, 'kind' => 'explore', 'depth' => 1, 'steps_total' => 0, 'step' => 0,
            'hp' => (int)$gc['max_hp'], 'max_hp' => (int)$gc['max_hp'], 'level' => 1, 'scaled' => 0, 'log' => json_encode(['You follow the path to the fallen timber.']), 'started_at' => now(), 'arrive_at' => now()]);
        $exp = active_expedition($uid);
    }
    $c = q_one('SELECT * FROM creatures WHERE slug = ?', [TOUR5_SNAIL]);
    $hp = max(6, min(12, (int)$c['hp']));
    q('UPDATE expeditions SET encounter = ? WHERE id = ?', [json_encode(['type' => 'creature', 'id' => (int)$c['id'], 'lv' => 1, 'sp' => 100, 'hpp' => 100, 'hp' => $hp, 'max' => $hp, 'bark' => 0, 'poison' => 0, 'used' => false]), (int)$exp['id']]);
}

/** Back on the road at home after the wander. */
function tour5_off_road(array $u): void
{
    require_once __DIR__ . '/adventure.php';
    if (!$exp = active_expedition((int)$u['id'])) return;
    q("UPDATE expeditions SET status = 'done', encounter = NULL WHERE id = ? AND kind = 'explore'", [(int)$exp['id']]);
    unset($_SESSION['fight_result'], $_SESSION['explore_found'], $_SESSION['wander_step']);
}

/** "I know my way around": everything up to the mended roof and Bracken is done, the hatchet is in the satchel, it is the next morning. */
function tour5_skip(int $uid): void
{
    tour5_load();
    $poppy = tour5_loc('v-na-1-1');
    $id = (int)$poppy['id'];
    $user = fn(): array => q_one('SELECT * FROM users WHERE id = ?', [$uid]);
    tour5_off_road($user());
    $done = tour5_mended($uid, 'v-na-1-1');
    $early = count($done) < 4;
    stop_prog_set($uid, 0, 'tour:snail', 1);
    if ($early) q('UPDATE users SET location_id = ?, location = ? WHERE id = ?', [$id, $poppy['region'], $uid]);
    foreach (['clear' => ['work', 0], 'build' => ['work', 0], 'stock' => ['bring', 3], 'home' => ['bring', 4]] as $k => [$act, $opt]) {
        if (in_array($k, $done, true)) continue;
        if ($k === 'stock' && ($lack = 4 - tour5_qty($uid, 'radish')) > 0) give_item($uid, item_id_by_slug('radish'), $lack);
        $r = mend_do($user(), $id, $act, $opt);
        if (!$r['ok']) error_log('tour5_skip ' . $k . ': ' . $r['msgs'][0]);
    }
    if (tour5_qty($uid, 'hatchet') < 1 && ($h = item_id_by_slug('hatchet'))) give_item($uid, $h, 1);
    tour5_go($uid, count(TOUR5) + 1);
    if ($early && (int)$user()['game_day'] < 1) game_sleep($uid);
    unset($_SESSION['new_pages'], $_SESSION['prizes'], $_SESSION['flash']);
}

// ======================= Hooks =======================

/** The wander for Bracken has to be walked first (unless it is). */
function rwh_mend_script__tour(mixed $ok, int $uid, array $loc): mixed
{
    if (!tour5_on() || (string)$loc['slug'] !== 'v-na-1-1' || stop_prog_get($uid, 0, 'tour:snail')[0]) return $ok;
    return tour5_before($uid, 'fight') ? 'Bracken is still out by the fallen timber. Go and fetch him.' : $ok;
}

/** The first snail is calm. */
function rwh_fight_won__tour(array $more, int $uid, array $creature, bool $calmed): array
{
    if (tour5_on() && tour5_at($uid) === 'fight') {
        stop_prog_set($uid, 0, 'tour:snail', 1);
        $_SESSION['t5_won'] = 1;
    }
    return $more;
}

/**
 * On the road page (called from tour5_settle, before anything is printed): no toll on the first walks, and from the fight back into the story.
 * The page that shows what the fight gave is left alone once.
 */
function tour5_road(int $uid, string $key): void
{
    if (basename((string)($_SERVER['SCRIPT_NAME'] ?? '')) !== 'adventure.php' || is_post()) return;
    if (in_array($key, ['market', 'honey'], true)) {
        if (tour5_toll($uid) | tour5_shy($uid)) redirect('adventure.php');
    } elseif (in_array($key, ['fight', 'after'], true)) {
        $won = !empty($_SESSION['t5_won']);
        unset($_SESSION['t5_won']);
        $exp = active_expedition($uid);
        if (!$won && (!$exp || empty($exp['encounter']))) redirect('tour.php');
    }
}

/** Nothing stops the gnome on the two tour roads: no fight, lock or side choice (the fight of this part sits on Honeybrook's rubble). True when something was sent away. */
function tour5_shy(int $uid): bool
{
    $exp = q_one("SELECT id, encounter, log FROM expeditions WHERE user_id = ? AND status = 'active'", [$uid]);
    if (!$exp || !is_array(json_decode((string)$exp['encounter'], true))) return false;
    $log = (array)json_decode((string)$exp['log'], true);
    array_pop($log);   // the line that told of it
    q('UPDATE expeditions SET encounter = NULL, log = ? WHERE id = ?', [json_encode(array_values($log)), (int)$exp['id']]);
    return true;
}

/** The toll keeper waves a gnome on the first errand through. */
function tour5_toll(int $uid): bool
{
    require_once __DIR__ . '/adventure.php';
    require_once __DIR__ . '/trail_tiles.php';
    require_once __DIR__ . '/road_kinds.php';
    $exp = active_expedition($uid);
    $sc = $exp ? trail_scene($exp) : null;
    if (!$sc || !rk_toll_open((int)$exp['route_id'], (array)$sc['st'])) return false;
    $sc['st']['toll'] = 1;
    if (!trail_save($sc)) return false;
    walk_charge_minutes(q_one('SELECT * FROM users WHERE id = ?', [$uid]), ['from' => (int)$exp['from_id'], 'to' => (int)$exp['to_id'], 'route' => (int)$exp['route_id']], (int)$sc['st']['S'], RK_TOLL_MIN);
    return true;
}
