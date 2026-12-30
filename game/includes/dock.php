<?php
declare(strict_types=1);
/**
 * Nav dock (plan: claude/plan-nav-dock.md; mockup: nav_dock_mockups.html).
 * The landscape bottom dock that will replace the header, status strip, bottom bar and menu sheet. Everything is additive:
 * the setting nav_dock defaults to '1' (on for everyone since 2.8.23); '0' turns it off, 'admin' shows it to admins only (preview).
 * The dock draws the four menus with their tiles (the same groups, badges and unlock rules as the menu sheet: nav_groups() in layout.php), the status
 * plate with its popover, and two action pieces. Actions are plain links and strips of links; pieces that work a form or bulk button click the page's own control (see dock_remote()).
 * The dock appears in landscape (CSS media query in assets/dock.css), on phones, tablets and desktops; portrait keeps today's chrome. On a wide screen it also folds in the right rail (pots, boosts, tasks) and the message list moves under the top of the page, as on a phone.
 * CSP: no inline styles. All positions are set by assets/dock.js through the style object; the data is a JSON data block, which browsers never run.
 */

/** Admin setting, merged into settings_schema(). */
function dock_settings(): array
{
    return [
        'nav_dock' => ['label' => 'Nav dock: the bottom dock (menus, status plate, two page actions) in landscape and on portrait phones. It is on for everyone (1, the default since 2.8.23). Set 0 to turn it off for everyone (today’s header, bottom bar and menu), or admin to show it to admins only. Anyone can add ?dock=off to an address to fall back to the old layout on their own device (?dock=on undoes it). Portrait tablets (600 px wide or more) keep today’s chrome, and so does a portrait phone whose player switched the portrait dock off in Account.', 'type' => 'text', 'default' => '1'],
    ];
}

/** Is the dock drawn for this viewer? (logged in, past onboarding, and the setting says so) */
function dock_on(?array $u = null): bool
{
    static $memo = null;
    $cu = current_user();
    $u = $u ?? $cu;
    $mine = $cu !== null && $u !== null && (int)$cu['id'] === (int)$u['id'];   // the viewer themselves (the preview switch and the per-request memo apply to them only)
    if ($mine && $memo !== null) return $memo;
    $r = false;
    if ($u && (int)($u['onboarded'] ?? 1) === 1) {
        $s = trim((string)setting('nav_dock'));
        $admin = ($u['role'] ?? '') === 'admin';
        if ($s === '1') $r = true;
        elseif ($s === 'admin' && $admin) $r = true;
        if ($r && $mine) {   // v2.8.23: anyone can fall back to the old layout (?dock=off, a cookie; ?dock=on undoes it). Admins in preview mode use the same switch.
            $q = (string)($_GET['dock'] ?? '');
            if (($q === 'off' || $q === 'on') && !headers_sent()) {
                setcookie('gv_dock', $q, ['expires' => time() + 86400 * 60, 'path' => '/', 'samesite' => 'Lax', 'httponly' => true]);
                $_COOKIE['gv_dock'] = $q;
            }
            if (($_COOKIE['gv_dock'] ?? '') === 'off') $r = false;
        }
    }
    if ($mine) $memo = $r;
    return $r;
}

/**
 * 3.0.03 (Josh): the portrait phone dock can be switched off by the player (Account, "Phone dock in portrait"). users.dock_port: 1 = on (the default, also for a
 * row without the column), 0 = off: a portrait phone then shows the pre-3.0.01 chrome (header, status strip, bottom bar, menu) exactly as a portrait tablet does.
 * Landscape keeps the dock either way. layout.php adds the body class dock-noport and loads dock.css only outside a portrait phone; dock.js checks the class. The dock markup then carries `hidden` (dock.css's landscape rule overrides it; on a portrait phone dock.css is not loaded).
 */
function dock_port_on(?array $u): bool
{
    return (int)($u['dock_port'] ?? 1) !== 0;
}

/** Add users.dock_port to a world that has not got it (boot step dock_port_3003; account.php asks again before it saves). Never inside a transaction. */
function dock_port_column(): bool
{
    static $ok = null;
    if ($ok !== null) return $ok;
    try { q('SELECT dock_port FROM users LIMIT 1'); set_setting('dock_port_3003', '1'); return $ok = true; } catch (Throwable $e) {}
    if (db()->inTransaction()) return $ok = false;
    try {
        db()->exec('ALTER TABLE users ADD COLUMN dock_port INT NOT NULL DEFAULT 1');
        set_setting('dock_port_3003', '1');
        return $ok = true;
    } catch (Throwable $e) {
        error_log('dock_port_column: ' . $e->getMessage());
        return $ok = false;
    }
}

/**
 * One action piece. $icon is a dock icon name (see DOCK_ICONS / iconBase near line 544) or an emoji. A piece is a link ($href), a strip of links ($menu: list of dock_action()s),
 * or inert ($why set = greyed, with that short reason). $badge is a count or '!'.
 */
function dock_action(string $label, string $icon, string $href = '', array $menu = [], string $why = '', string $badge = '', string $mlabel = '', array $remote = [], array $cands = []): array
{
    $icon = DOCK_EMOJI_ICON[$icon] ?? $icon;
    return ['label' => $label, 'icon' => $icon, 'href' => $href, 'menu' => $menu, 'why' => $why, 'badge' => $badge, 'mlabel' => $mlabel, 'remote' => $remote, 'cands' => $cands];
}

/**
 * A piece that works the page's own control. The dock never posts anything itself: it clicks a button the page already has (so the page's CSRF token,
 * confirm dialog and in-place update all apply, and nothing new has to exist on the server). $remote is one of:
 *   ['doForm' => 'water_all', 'count' => ['.gardenstat', 'data-thirsty']]  the first form on the page whose hidden `do` is that value; the count (optional) is a data attribute
 *   ['sel' => 'css selector']                                              any element on the page
 *   ['firstOn' => true] beside doForm: the first such form whose button is enabled (an offer you can take, an order you can fill), not simply the first
 *   ['post' => ['url' => .., 'do' => ..]] beside sel: with the button absent, post that do (csrf from the dock) to the url in place
 *   ['select' => 'garden']                                                 the garden's "select squares" panel (a Pick strip and a Then strip while it is on)
 *   ['selectInfo' => 'garden']                                             a piece that shows how many squares are picked while that panel is on
 * The script (assets/dock.js) looks the control up each time the dock is drawn: a missing or disabled control greys the piece ("none"). A piece with $cands takes the
 * first of its candidates whose control exists, so one piece can be Give up or Re-roll depending on the page's state.
 */
function dock_remote(string $label, string $icon, array $remote, array $extra = []): array
{
    return dock_action($label, $icon, '', [], '', '', '', $remote) + $extra;
}

/** Dock icon names that have a drawn icon (assets/img/nav/dock-<name>.png, from art-nav-dock/). */
const DOCK_ICONS = ['you', 'hobby', 'out', 'tog', 'hovel', 'almanac', 'satchel', 'crafting', 'tailor', 'start', 'account', 'garden', 'games', 'pals', 'box', 'world', 'here',
    'villagers', 'gourmand', 'treks', 'trading', 'together', 'tasks', 'friends', 'festival',
    'water', 'harvest', 'till', 'select', 'quick', 'rest', 'heal', 'globe', 'explore', 'tag', 'trail', 'sights', 'fight', 'run', 'buy', 'sell', 'save', 'rotate', 'back', 'tend', 'wander', 'dohere', 'sneak', 'hunt', 'creature', 'craft', 'jar', 'sleep', 'nap', 'wave', 'sit', 'snack', 'game', 'bunting', 'basket', 'offer', 'journey', 'handin', 'finish', 'crate', 'messages', 'undo', 'size', 'shape', 'away', 'tools', 'cookagain'];

/** Emoji used as an action icon to the drawn icon that replaces it (assets/img/nav/dock-<name>.png). */
const DOCK_EMOJI_ICON = ['💧' => 'water', '🧺' => 'harvest', '⛏️' => 'till', '☑️' => 'select', '⚡' => 'quick', '＋' => 'quick', '🛏️' => 'rest', '💚' => 'heal', '🌍' => 'globe', '🧭' => 'explore', '🏷️' => 'tag', '🥾' => 'trail', '🔎' => 'sights', '⚔️' => 'fight', '🏃' => 'run', '🛒' => 'buy', '💰' => 'sell', '💾' => 'save', '↻' => 'rotate', '↩' => 'back', '↩️' => 'back', '🌻' => 'tend', '🌿' => 'wander', '🎈' => 'dohere', '🤫' => 'sneak', '🏹' => 'hunt', '🔍' => 'creature', '🍳' => 'craft', '🫙' => 'jar', '🌙' => 'sleep', '💤' => 'nap', '👋' => 'wave', '🪑' => 'sit', '🍎' => 'snack', '✊' => 'game', '🎪' => 'bunting', '🤝' => 'offer', '✋' => 'handin', '🏁' => 'finish', '📦' => 'crate', '💬' => 'messages', '↶' => 'undo', '⚖️' => 'size', '◧' => 'shape', '🪴' => 'tools'];

/** The menu entry slug (NAV_ICONS) to the dock icon name. */
const DOCK_SLUG_ICON = ['shops' => 'buy', 'almanac' => 'almanac', 'satchel' => 'satchel', 'crafting' => 'crafting', 'hovel' => 'hovel', 'tailor' => 'tailor', 'start' => 'start', 'account' => 'account',
    'garden' => 'garden', 'games' => 'games', 'puzzlepals' => 'pals', 'puzzlebox' => 'box', 'world' => 'world', 'town' => 'here', 'villagers' => 'villagers', 'gourmand' => 'gourmand',
    'treks' => 'treks', 'trading' => 'trading', 'together' => 'together', 'tasks' => 'tasks', 'friends' => 'friends', 'festival' => 'festival', 'today' => 'hovel', 'journey' => 'journey', 'admin' => 'start'];

/** The rework's four menus: the dock's key => [name, drawn icon]. */
const DOCK_RAIL_MENUS = ['you' => ['You', 'you'], 'hobby' => ['Garden', 'hobby'], 'out' => ['Explore', 'out'], 'tog' => ['Together', 'together']];

/** Short names of the ways to rest (gclock_rest_options), so they fit a tile. */
const DOCK_REST_NAMES = ['inn_pay' => 'Inn', 'inn_chores' => 'Chores', 'bench' => 'Bench', 'bench_nap' => 'Nap', 'villager' => 'Friend', 'camp_sleep' => 'Camp', 'camp_nap' => 'Nap'];

/** Are the rework's menus and, on a sideways phone, the left rail in use? */
function dock_rail_on(): bool
{
    return rw_on() && setting('rail_on') === '1';
}

/** Body class for the rail: '' | ' rail-on' | ' rail-on rail-slim' (a minigame: a slim post with Back and Menu). */
function dock_rail_class(string $page): string
{
    return dock_rail_on() ? ' rail-on' . (dock_play($page) ? ' rail-slim' : '') : '';
}

/** The menus after the rework's hook, keyed by menu name. A name the hook left alone keeps working. */
function dock_nav(array $groups, array $u): array
{
    if (!rw_on()) return $groups;
    $groups = rw_hook('nav', $groups, $u);
    if (isset($groups['Explore']) || !rw_solo()) return $groups;
    $by = [];   // no answer from the app's own menu module: the full set, every tile open
    foreach ($groups as $tiles) foreach ($tiles as $t) { $t[2] = ['crafting' => 'Workshop', 'puzzlepals' => 'Pals'][$t[4] ?? ''] ?? $t[2]; $by[(string)($t[4] ?? '')] = $t; }
    $pick = fn(string ...$slugs): array => array_values(array_filter(array_map(fn(string $s): ?array => $by[$s] ?? null, $slugs)));
    return [
        'You' => array_merge([['gnome.php', '🛏️', 'Hovel', '', 'hovel']], $pick('satchel', 'crafting', 'almanac'), [['account.php', '⚙️', 'Settings', '', 'account']]),
        'Garden' => $pick('garden', 'puzzlepals', 'games'),
        'Explore' => array_merge($pick('world', 'town', 'villagers'), [['world.php?tab=markets', '🛒', 'Shops', '', 'shops']], $pick('festival')),
        'Together' => array_merge([['book.php?ch=Journey', '📜', 'Story', '', 'journey']], $pick('tasks', 'puzzlebox')),
    ];
}

/** Which tile of the rail's menus is this page? The tile's own query must match; the one that asks for most wins. Returns the tile's file or ''. */
function dock_rail_tile(array $groups, string $page): string
{
    $page = ['folk.php' => 'villagers.php', 'paljobs.php' => 'puzzlepals.php', 'hovel.php' => 'gnome.php', 'adventure.php' => 'here.php', 'town.php' => 'here.php', 'shop.php' => 'world.php'][$page] ?? $page;
    $get = $_GET;
    if (basename((string)($_SERVER['SCRIPT_NAME'] ?? '')) === 'shop.php') $get['tab'] = 'markets';
    if (dock_play($page) || in_array($page, ['puzzles.php', 'rainbarrel.php', 'gnomebeds.php', 'fair.php', 'show.php', 'games.php'], true)) $page = 'treehouse.php';
    $best = ''; $score = -1;
    foreach ($groups as $tiles) foreach ($tiles as $t) {
        [$path, $qs] = explode('?', (string)$t[0], 2) + [1 => ''];
        if ($path === 'games.php') $path = 'treehouse.php';
        parse_str($qs, $want);
        if ($path !== $page || array_diff_assoc($want, array_filter($get, 'is_string'))) continue;
        if (count($want) > $score) { $best = (string)$t[0]; $score = count($want); }
    }
    return $best;
}

/** The tile of the menu that lights for this page (same rules as the menu sheet). */
function dock_current_tile(string $page): string
{
    $cur = $page . (isset($_GET['tab']) && $_GET['tab'] === 'craft' ? '?tab=craft' : '');
    if ($page === 'folk.php') $cur = 'villagers.php';
    if (in_array($page, ['catfish.php', 'puzzles.php', 'jigsaw.php', 'gifsaw.php', 'rainbarrel.php', 'gnomebeds.php', 'fair.php', 'show.php', 'gotm.php'], true)) $cur = 'games.php';
    if ($page === 'paljobs.php') $cur = 'puzzlepals.php';
    if ($page === 'adventure.php' && gnav_on()) $cur = 'here.php';   // the walk is the Here page
    return $cur;
}

/** Harvest-ready crops in the gnome's active plot: the same rule as the menu's Garden badge in nav_groups() (cover crops never count), but asked fresh, not from the 60 s cache. */
function dock_garden_ready(array $u): int
{
    try {
        require_once __DIR__ . '/garden_logic.php';
        return garden_ready_count((int)($u['active_plot_id'] ?? 0));
    } catch (Throwable $e) { return 0; }
}

/**
 * The four menus with their tiles: [['k' => 'you', 'name' => 'You', 'tiles' => [['href', 'label', 'icon', 'badge', 'on', 'why'], ...]], ...], plus which menu is current.
 * On the road (an active expedition) the game refuses World, Treks and the places: those tiles are greyed with "on the road" and Here becomes Trail.
 */
function dock_menus(array $u, string $page): array
{
    [$groups] = nav_groups($u, $page);
    $groups = dock_nav($groups, $u);
    $five = isset($groups['Explore']);   // the rework's four menus: complete as they are
    require_once __DIR__ . '/home_slim.php';
    $slim = home_slim_on();
    $road = false;
    try { require_once __DIR__ . '/adventure.php'; $road = active_expedition((int)$u['id']) !== null; } catch (Throwable $e) { $road = false; }
    $cur = $five ? dock_rail_tile($groups, $page) : dock_current_tile($page);
    $garden = dock_garden_ready($u);
    $keys = ['You' => 'you', 'Hobbies' => 'hobby', 'Out & about' => 'out', 'Together' => 'tog'];
    if ($five) $keys = array_combine(array_column(DOCK_RAIL_MENUS, 0), array_keys(DOCK_RAIL_MENUS));
    $mk = function (string $file, string $label, string $slug, string $badge) use ($cur, $road, $garden, $five): array {
        $why = '';
        $icon = DOCK_SLUG_ICON[$slug] ?? '';
        if ($road) {
            if (!$five && (in_array($file, ['trek.php'], true) || str_starts_with($file, 'world.php'))) $why = 'on the road';   // the rework: a tap leads to the walk, which offers to turn back (road_bounce())
            if (in_array($file, ['here.php', 'town.php'], true)) { $file = 'adventure.php'; $label = 'Trail'; $icon = 'treks'; }
        }
        if ($slug === 'games') $badge = '';   // game tiles carry no count in the dock (the classic menu sheet keeps its badge: it shares nav_groups())
        if ($slug === 'garden') $badge = $garden > 0 ? (string)$garden : '';   // fresh harvest-ready count, so it follows a harvest
        $b = $badge === '!' ? '!' : (preg_match('/^(\d+)/', $badge, $m) ? $m[1] : ($badge !== '' ? '•' : ''));
        return ['href' => url($file), 'label' => $label, 'icon' => $icon, 'badge' => $b, 'slug' => $slug, 'on' => $cur === $file || ($road && $file === 'adventure.php' && in_array($cur, ['here.php', 'adventure.php'], true)), 'why' => $why];
    };
    $menus = [];
    foreach ($keys as $name => $k) {
        $tiles = [];
        if ($k === 'you' && !$five) $tiles[] = $mk('gnome.php', $slim ? 'Hovel' : 'Home', $slim ? 'hovel' : 'today', '');   // the one home entry (the menu sheet puts it in its header row)
        foreach (($groups[$name] ?? []) as $t) $tiles[] = $mk((string)$t[0], (string)$t[2], (string)($t[4] ?? ''), (string)($t[3] ?? ''));
        if ($k === 'out' && !$five) { $at = 0; foreach ($tiles as $i => $t) if ($t['label'] === 'Villagers') $at = $i + 1; array_splice($tiles, $at, 0, [$mk('world.php?tab=markets', 'Shops', 'shops', '')]); }   // the shops list (the world page's Shops tab)
        if ($k === 'you' && !$five) $tiles[] = $mk('account.php', 'Account', 'account', '');   // Account sits last under You (the menu sheet has it under the groups)
        if ($five && !$tiles) continue;   // nothing in it yet (the first morning)
        $menus[] = ['k' => $k, 'name' => $name, 'icon' => $five ? DOCK_RAIL_MENUS[$k][1] : $k, 'tiles' => $tiles] + ($five && $k === 'tog' ? ['href' => url('mending.php')] : ($five && count($tiles) === 1 && $tiles[0]['why'] === '' ? ['href' => $tiles[0]['href']] : []));   // a menu of one thing is that thing   // Mend opens its page (mending.php), which has these tiles at its foot
    }
    $here = '';
    foreach ($menus as $m) foreach ($m['tiles'] as $t) if (!empty($t['on'])) $here = $m['k'];
    if ($five && $page === 'mending.php') $here = 'tog';
    if ($here === '') $here = ['garden' => 'hobby', 'world' => 'out', 'kitchen' => 'you', 'book' => 'you', 'market' => 'tog', 'community' => 'tog'][page_area($page)] ?? '';
    return [$menus, $here];
}

/**
 * v2.8.55: the dock's time of day (the stone arch's lighting and its lantern): 'day', 'gold' (golden hour) or 'night'.
 * Rule, by the minute of the game day (the player's own game clock, users.game_minute; 360 = 06:00 wake, 1320 = 22:00 tired, it may pass 1440):
 *   06:00 to 16:59 = day; 17:00 to 19:59 = golden hour; 20:00 onward (tired and past midnight included) and before 06:00 = night.
 * With the game clock off (the old server-time play) the same bands use the real local hour of the Hollow (game_timezone, America/Halifax).
 */
function dock_tod_band(int $minute): string
{
    $m = $minute % 1440;
    if ($minute >= 1440 || $m < 360 || $m >= 1200) return 'night';
    return $m >= 1020 ? 'gold' : 'day';
}

function dock_tod(array $u): string
{
    try {
        if (gclock_on()) return dock_tod_band((int)gclock_state($u)['minute']);
        require_once __DIR__ . '/hollow_clock.php';
        return dock_tod_band(60 * (int)hollow_date('G'));
    } catch (Throwable $e) {
        return 'day';
    }
}

/** The status plate's numbers (2.9.6: the popover's rows moved to dock_now() and dock_rail()). */
function dock_status(array $u): array
{
    try { $fresh = q_one('SELECT * FROM users WHERE id = ?', [(int)$u['id']]); if ($fresh) $u = $fresh; } catch (Throwable $e) {}   // v2.8.43: the plate shows the numbers as they are NOW (an action earlier in this request moved the clock, coins and energy after $u was loaded)
    $plate = ['energy' => [0, 1], 'level' => (int)$u['level'], 'xp' => 0, 'time' => '', 'day' => 0, 'coins' => (int)$u['coins']];
    try {
        [$e, $emax] = current_energy($u);
        $plate['energy'] = [(int)$e, (int)$emax];
        $lo = xp_for_level((int)$u['level']);
        $hi = xp_for_level((int)$u['level'] + 1);
        $plate['xp'] = gnome_at_top($u) ? 100 : (int)round(100 * max(0, min(1, ((int)$u['xp'] - $lo) / max(1, $hi - $lo))));   // 3.0.02: the top level shows a full bar
        if (gclock_on()) {
            $gs = gclock_state($u);
            $plate['time'] = sprintf('%02d:%02d', intdiv($gs['minute'], 60) % 24, $gs['minute'] % 60);
            $plate['day'] = (int)$gs['day'];
            $plate['dayno'] = gclock_day_no($gs);
        }
        require_once __DIR__ . '/health.php';
        if (hp_on()) { [$hp, $hpm] = hp_display($u); $plate['hp'] = [(int)$hp, (int)$hpm]; }
    } catch (Throwable $e) {
        error_log('dock_status: ' . $e->getMessage());   // the plate is never worth a broken page
    }
    return ['plate' => $plate, 'tod' => dock_tod($u)];
}

/**
 * 2.9.6: the popover's Now tab (claude/proposal-dock-tabs.md, section 2). Numbers, not sentences: assets/dock.js writes the words.
 * ['you' => [...], 'today' => [...], 'here' => [rows]]; a here row is ['k', 'icon', 'title', 'sub', 'href', 'hot', 'pill'?, 'tone'?].
 * Each piece is looked up on its own: one that throws is left out (and logged), the rest still show. A piece with nothing to show is not sent.
 */
function dock_now(array $u): array
{
    try { $fresh = q_one('SELECT * FROM users WHERE id = ?', [(int)$u['id']]); if ($fresh) $u = $fresh; } catch (Throwable $e) {}
    $uid = (int)$u['id'];
    $you = []; $today = []; $here = [];
    $clock = gclock_on();
    $part = function (string $what, callable $f) { try { $f(); } catch (Throwable $e) { error_log('dock_now ' . $what . ': ' . $e->getMessage()); } };
    $part('energy', function () use ($u, $clock, &$you) {
        [$e, $max] = current_energy($u);
        $en = ['n' => (int)$e, 'max' => (int)$max, 'clock' => $clock];
        $next = energy_next_secs($u);
        if ($clock) {
            $en['tired'] = gclock_state($u)['tired'];
            if ($en['tired']) $en['rest'] = url('hovel.php?t=sleep');   // the card becomes a row to the bed
            if ($next !== null) $en['next'] = $next;   // below the trickle cap: "+1 in 2:10"
        } elseif ($next !== null && $e < $max) {
            [$amt, $per] = energy_tick();
            $en['next'] = $next;
            $en['full'] = $next + (int)max(0, (int)ceil(($max - $e) / max(1, $amt)) - 1) * $per;   // the next tick, then one tick a period until full
            $en['amt'] = $amt; $en['per'] = $per;
        }
        $you['energy'] = $en;
    });
    $part('health', function () use ($u, &$you) {
        require_once __DIR__ . '/health.php';
        if (hp_on()) { [$hp, $hpm] = hp_display($u); $you['hp'] = [(int)$hp, (int)$hpm]; }
    });
    $part('level', function () use ($u, &$you) {
        $lv = (int)$u['level']; $xp = (int)$u['xp'];
        $lo = xp_for_level($lv); $hi = xp_for_level($lv + 1);
        $you['level'] = gnome_at_top($u) ? ['n' => $lv, 'pct' => 100, 'to' => 0, 'top' => true]   // 3.0.02: the top level (max_level): no next level
            : ['n' => $lv, 'pct' => (int)floor(100 * max(0, min(1, ($xp - $lo) / max(1, $hi - $lo)))), 'to' => max(0, $hi - $xp)];
    });
    if ((int)($u['stat_points'] ?? 0) > 0) $you['stats'] = ['n' => (int)$u['stat_points'], 'href' => url('gnome.php?tab=stats')];
    $part('today', function () use ($u, $clock, &$today) {
        require_once __DIR__ . '/hollow_clock.php';
        $gs = $clock ? gclock_state($u) : null;
        if ($gs) $today['clock'] = ['time' => sprintf('%02d:%02d', intdiv($gs['minute'], 60) % 24, $gs['minute'] % 60), 'dayno' => gclock_day_no($gs), 'tired' => $gs['tired'], 'tiredAt' => sprintf('%02d:%02d', intdiv(GAME_TIRED_MINUTE, 60), GAME_TIRED_MINUTE % 60)];
        $region = hollow_user_region($u);
        $hn = hollow_now($region, null, $gs);
        if ($gs) $today['clock']['part'] = $hn['daypart_label'];
        $tw = hollow_weather_info(hollow_weather($region, hollow_date_add($hn['date'], 1)), 'day');
        $today['season'] = ['icon' => $hn['season_emoji'], 'name' => $hn['season_label'], 'day' => (int)$hn['season_day'], 'len' => (int)$hn['season_length'],
            'wicon' => $hn['weather_emoji'], 'weather' => $hn['weather_label'], 'tomorrow' => $tw['emoji'], 'href' => url('town.php?view=stop&tab=seasons#seasons')];
    });
    $today['petals'] = (int)$u['coins'];
    $part('boosts', function () use ($u, &$today) {   // owner's answer 3: one row on Now only while a boost is about to end
        $fx = active_effects($u);
        $soon = null;
        foreach ($fx as $f) if (!isset($f[4]) && (int)$f[3] < 600 && ($soon === null || (int)$f[3] < (int)$soon[3])) $soon = $f;
        if ($soon) $today['boosts'] = ['n' => count($fx), 'name' => (string)$soon[1], 'left' => (int)$soon[3]];
    });
    $exp = null;
    $part('place', function () use ($u, $uid, &$here, &$exp) {
        require_once __DIR__ . '/adventure.php';
        $exp = active_expedition($uid);
        if ($exp) {   // on the road: the trail, no state pill
            $to = q_one('SELECT name FROM locations WHERE id = ?', [(int)$exp['to_id']]);
            $here[] = ['k' => 'place', 'icon' => '🥾', 'title' => ($exp['kind'] ?? 'walk') === 'explore' ? 'Off the path' : 'Walking to ' . (string)($to['name'] ?? 'the next stop'), 'sub' => 'Step ' . min((int)$exp['step'] + 1, max(1, (int)$exp['steps_total'])) . ' of ' . max(1, (int)$exp['steps_total']), 'href' => url('adventure.php'), 'hot' => false];
            return;
        }
        $loc = player_node($u);
        $row = ['k' => 'place', 'icon' => '📍', 'title' => (string)$loc['name'], 'sub' => '', 'href' => url(gnav_on() ? 'here.php' : 'town.php'), 'hot' => false];
        $kind = (string)($loc['kind'] ?? ''); $bits = [];
        if ($kind === 'market') {
            require_once __DIR__ . '/town_states.php';
            if (town_states_on() && (int)($loc['region_id'] ?? 0) > 0 && ($st = town_state_at($uid, $loc)) !== '') { $row['pill'] = town_state_names()[$st] ?? ''; $row['tone'] = $st; }
        } elseif ($kind === 'village' || $kind === 'haven') {
            require_once __DIR__ . '/stop_art.php';
            if (stop_art_on()) {
                $st = stop_art_state_here($uid, $loc);
                $row['pill'] = stop_art_steps()[$st][1] ?? ''; $row['tone'] = $st;
                if ($kind === 'village' && !isset(mark_latched($uid, (int)$loc['id'])['repairs']) && ($rp = mark_bar_get($uid, (int)$loc['id'], 'repairs')) > 0) { if (!rw_on()) $bits[] = 'Repairs ' . $rp; }   // no "0": a row part with nothing to show is left out
            }
        }
        if (empty($row['pill'])) unset($row['pill'], $row['tone']);
        if ((int)($loc['region_id'] ?? 0) > 0) {
            require_once __DIR__ . '/trail_sights.php'; require_once __DIR__ . '/trail_sights_v2.php';
            if (sights_v2_on()) { [$have, $tot] = sights_v2_area_count($uid, (int)$loc['region_id']); if ($tot > 0 && $have > 0) $bits[] = 'Sights ' . $have . '/' . $tot; }
            if (setting('area_rebuild_on') === '1' && rb_fn('area_rebuild', 'area_rb_figure') && ($rbf = area_rb_figure($uid, (int)$loc['region_id'])) !== '') $bits[] = (rw_on() ? 'Region mended ' : 'Rebuilt ') . $rbf;   // 2.9.90 rebuild the area: one figure on the Now tab (never on the plate)
        }
        $row['sub'] = implode(' · ', $bits);
        $here[] = $row;
    });
    $part('trip', function () use ($u, $uid, &$here, &$exp) {
        require_once __DIR__ . '/destination.php';
        if (!function_exists('dest_status') || !($ds = dest_status($u))) return;
        $here[] = ['k' => 'trip', 'icon' => '🏁', 'title' => 'Trip: ' . dest_name($uid, $ds[0]), 'sub' => (int)$ds[1] . ' stop' . ((int)$ds[1] === 1 ? '' : 's') . ' left', 'href' => url($exp ? 'adventure.php' : 'world.php#gopanel'), 'hot' => false];
    });
    $part('ready', function () use ($u, $uid, &$here) {
        require_once __DIR__ . '/crafting.php';
        require_once __DIR__ . '/pantry.php';
        $pots = cook_pots_on() ? cook_ready_count($uid) : 0;
        $jars = pantry_ready_count($uid);
        $crops = dock_garden_ready($u);
        $bits = [];
        if ($pots > 0) $bits[] = $pots . ' pot' . ($pots === 1 ? '' : 's');
        if ($jars > 0) $bits[] = $jars . ' jar' . ($jars === 1 ? '' : 's');
        if ($crops > 0) $bits[] = $crops . ' crop' . ($crops === 1 ? '' : 's');
        if (!$bits) return;
        $href = $pots > 0 ? craft_url('cooking') : ($jars > 0 ? craft_url('pantry') : url('garden.php'));
        $here[] = ['k' => 'ready', 'icon' => '🧺', 'title' => 'Ready to collect', 'sub' => implode(' · ', $bits), 'href' => $href, 'hot' => true];
    });
    $part('task', function () use ($u, &$here) {
        $jobs = dock_jobs($u);
        if (!$jobs) return;
        $j = $jobs[0];   // ready to hand in first, then the closest to done
        $here[] = ['k' => 'task', 'icon' => $j['ready'] ? '✋' : '📋', 'title' => $j['title'], 'sub' => $j['ready'] ? 'Done · hand in' : 'Task · ' . $j['d'] . ' of ' . $j['m'], 'href' => $j['href'], 'hot' => $j['ready']];
    });
    return ['you' => $you, 'today' => $today, 'here' => $here];
}

/** The gnome's active tasks for the dock: ready to hand in first, then by the share done. Each ['title', 'd', 'm', 'period', 'reward', 'ready', 'href']. */
function dock_jobs(array $u): array
{
    $uid = (int)$u['id'];
    require_once __DIR__ . '/jobs.php';
    $out = [];
    foreach (q("SELECT * FROM user_jobs WHERE user_id = ? AND status = 'active' ORDER BY id", [$uid])->fetchAll() as $j) {
        $multi = (int)$j['stages'] > 1;
        $d = $multi ? (int)$j['stages_paid'] : (int)$j['progress'];
        $m = max(1, $multi ? (int)$j['stages'] : (int)$j['qty']);
        $ready = false;
        try {
            $k = (string)$j['kind'];
            if ($k === 'deliver_part' || ((str_starts_with($k, 'deliver') || $k === 'p_deliver') && !empty($j['target_item_id']))) $ready = job_deliver_stock($uid, $j)['have'] >= max(1, (int)$j['qty'] - (int)$j['progress']);
        } catch (Throwable $e) { $ready = false; }
        $out[] = ['title' => (string)$j['title'], 'd' => min($d, $m), 'm' => $m, 'period' => (string)$j['period'], 'reward' => (int)$j['reward_coins'], 'ready' => $ready, 'href' => url('jobs.php')];
    }
    usort($out, fn($a, $b) => [(int)$b['ready'], $b['d'] / $b['m']] <=> [(int)$a['ready'], $a['d'] / $a['m']]);
    return $out;
}

/**
 * The Now tab's last row, asked for only when the popover opens (dockstate.php?pop=1): it is not cheap (a chapter's tasks are evaluated).
 * While Wren's First Week runs its card stands in for the Journey step (owner's answer 7). Null when there is nothing to show.
 */
function dock_wren(array $u): ?array
{
    $uid = (int)$u['id'];
    try {
        require_once __DIR__ . '/first_week.php';
        if (first_week_on() && ($fw = first_week_state($uid, true)) && !$fw['complete']) {
            $c = first_week_today_card($uid);
            if (!$c) return null;   // today's card is claimed: nothing until the next one unlocks
            $done = count(array_filter($c['tasks'], fn($t) => !empty($t[4])));
            return ['k' => 'wren', 'icon' => '🐦', 'title' => 'First Week, day ' . (int)$c['day'] . ': ' . $c['title'], 'sub' => $c['done'] ? 'Done · claim it' : $done . ' of ' . count($c['tasks']) . ' done', 'href' => url('firstweek.php'), 'hot' => (bool)$c['done']];
        }
        require_once __DIR__ . '/journey.php';
        $ch = journey_current($u);
        if (!$ch) return null;
        $hint = journey_next_hint($u, $ch, journey_status($u, $ch));
        if (!$hint) return null;
        $text = trim((string)$hint[0]); $sub = 'Journey';
        if (preg_match('/\((\d+ of \d+) so far\)/', $text, $m)) { $sub .= ' · ' . $m[1] . ' so far'; $text = trim(str_replace($m[0], '', $text)); }
        $text = preg_replace('/\s+\./', '.', $text);
        $first = preg_split('/(?<=[.!?])\s/', $text, 2)[0];
        return ['k' => 'wren', 'icon' => '🧭', 'title' => 'Wren: ' . rtrim($first, '.'), 'sub' => $sub, 'href' => url((string)$hint[1]), 'hot' => false];
    } catch (Throwable $e) {
        error_log('dock_wren: ' . $e->getMessage());
        return null;
    }
}

/** What the right rail showed (ready pots, boosts, tasks), for the popover's second tab: the dock folds the rail in, so wide screens lose nothing. */
function dock_rail(array $u): array
{
    $uid = (int)$u['id'];
    $pots = $boosts = $tasks = [];
    $cook = $fx = $jobs = [];
    $count = 0;
    try {
        require_once __DIR__ . '/crafting.php';
        require_once __DIR__ . '/pantry.php';
        $kitchen = craft_url('cooking');
        if (cook_pots_on()) {
            $at = [];
            foreach (q('SELECT id, started_at, ready_at FROM cook_pots WHERE user_id = ? AND collected_at IS NULL', [$uid])->fetchAll() as $r) $at[(int)$r['id']] = max(0, (int)strtotime($r['ready_at'] . ' UTC') - (int)strtotime($r['started_at'] . ' UTC'));
            foreach (cook_pots_list($uid) as $p) {
                if (!empty($p['pal'])) $pots[] = [(string)$p['name'], '🧩 ' . $p['pal'] . ' tending', ''];
                elseif ($p['left'] <= 0) $pots[] = [(string)$p['name'], 'Ready, collect', $kitchen];
                else $pots[] = [(string)$p['name'], effect_time((int)$p['left']), ''];
                if (!empty($p['idle'])) continue;   // a pal between two cooks: nothing on the stove
                $ready = empty($p['pal']) && (int)$p['left'] <= 0;
                if ($ready) $count++;
                $cook[] = ['k' => 'pot', 'name' => (string)$p['name'], 'ready' => $ready, 'left' => (int)$p['left'], 'total' => max((int)$p['left'], $at[(int)$p['id']] ?? 0), 'pal' => (string)($p['pal'] ?? ''), 'href' => $kitchen];
            }
        }
        foreach (pantry_jars_list($uid) as $j) {
            $ready = (int)$j['left'] <= 0;
            if ($ready) $count++;
            $cook[] = ['k' => 'jar', 'name' => (string)$j['name'] . ((int)$j['qty'] > 1 ? ' ×' . (int)$j['qty'] : ''), 'ready' => $ready, 'left' => (int)$j['left'], 'total' => max((int)$j['left'], pantry_seconds($j)), 'pal' => '', 'href' => craft_url('pantry')];
        }
        usort($cook, fn($a, $b) => [(int)$b['ready'], $a['pal'] !== '' ? 1 : 0] <=> [(int)$a['ready'], $b['pal'] !== '' ? 1 : 0]);   // ready first, then cooking, then pal-tended
        foreach (active_effects($u) as $f) {
            [$ic, $nm, $what] = $f;
            $boosts[] = [$ic . ' ' . ($nm === 'Meal' ? $what : $nm), effect_left($f), ''];
            $sleep = isset($f[4]);
            $fx[] = ['icon' => (string)$ic, 'name' => (string)$nm, 'what' => (string)$what, 'left' => $sleep ? null : (int)$f[3]];
        }
        foreach (dock_jobs($u) as $j) {
            $tasks[] = [$j['title'], $j['d'] . '/' . $j['m'], $j['href']];
            if ($j['ready']) $count++;
            $jobs[] = $j;
        }
    } catch (Throwable $e) {
        error_log('dock_rail: ' . $e->getMessage());
    }
    return ['pots' => $pots, 'boosts' => $boosts, 'tasks' => $tasks, 'cook' => $cook, 'fx' => $fx, 'jobs' => $jobs, 'count' => $count, 'kitchen' => craft_url('cooking'), 'tasksUrl' => url('jobs.php')];
}

/** The popover's third tab: what the old menu sheet kept at its foot (feedback, rules, privacy, the site's own pages, staff tools) plus Log out. */
function dock_more(array $u, string $page): array
{
    if (rw_solo()) return [['📱 App and backup', '/app-menu'], ['⚙️ Settings', url('account.php')], ['📖 Almanac', url('book.php')]];   // the app: no website links, no log out. /app-menu is the app's own menu (MainActivity)
    $links = [['💬 Send feedback', url('feedback.php?from=' . urlencode($page))], ['📜 Rules', url('page.php?p=rules')], ['🔒 Privacy', url('page.php?p=privacy')]];
    try {
        foreach (q('SELECT slug, title FROM pages WHERE published = 1 AND show_in_nav = 1 ORDER BY title')->fetchAll() as $p) {
            if (in_array($p['slug'], ['rules', 'privacy'], true)) continue;
            $links[] = ['📄 ' . $p['title'], url('page.php?p=' . urlencode((string)$p['slug']))];
        }
    } catch (Throwable $e) {
        error_log('dock_more: ' . $e->getMessage());
    }
    if (in_array($u['role'] ?? '', ['admin', 'mod'], true)) $links[] = ['🛡️ Moderation', url('modtools.php'), 1];   // [2] = 1: the Staff column (2.9.6)
    if (($u['role'] ?? '') === 'admin') $links[] = ['🛠️ Admin panel', url('admin/index.php'), 1];
    return $links;
}

/** The page's two actions: dock_page_spec() or the defaults, Back and Hovel. */
function dock_actions(array $u, string $page): array
{
    $spec = dock_page_spec($page);
    $slim = false;
    try { require_once __DIR__ . '/home_slim.php'; $slim = home_slim_on(); } catch (Throwable $e) {}
    $def = ['L' => dock_action('Back', '↩'), 'R' => dock_action($slim ? 'Hovel' : 'Home', 'hovel', url('gnome.php'))];
    $out = [];
    foreach (['L', 'R'] as $s) $out[$s] = array_key_exists($s, $spec) ? $spec[$s] : $def[$s];   // null = an empty slot
    $out['watch'] = !empty($spec['watch']);   // the script redraws the dock when this page's own buttons change (select mode, disabled buttons)
    if (!empty($spec['pin'])) { $out['pin'] = (string)$spec['pin']; $out['pinKey'] = (string)($spec['pinKey'] ?? ''); }   // 2.9.82: this side's strip stays open (the Trail); pinKey = the walk, so a fold lasts only for that walk
    if (isset($spec['stance'])) $out['stance'] = (string)$spec['stance'];
    return $out;
}

/** The creature in the current fight (for the dock's Creature popover), or null. Read-only. */
function dock_foe(int $uid): ?array
{
    try {
        if (!function_exists('active_expedition')) return null;
        $exp = active_expedition($uid);
        $enc = $exp && !empty($exp['encounter']) ? (is_array($exp['encounter']) ? $exp['encounter'] : json_decode((string)$exp['encounter'], true)) : null;
        if (!is_array($enc) || ($enc['type'] ?? '') !== 'creature') return null;
        $c = encounter_creature($enc);
        if (!$c) return null;
        $hp = isset($enc['hp']) ? (int)$enc['hp'] : (int)$c['hp'];
        $max = isset($enc['max']) ? (int)$enc['max'] : (int)$c['hp'];
        $pf = false; $qs = false; $u = null;
        try {
            require_once __DIR__ . '/pfight_game.php'; require_once __DIR__ . '/quick_slot.php';
            $u = q_one('SELECT * FROM users WHERE id = ?', [$uid]);
            $pf = $u ? pfight_on($u) : false;
            $qk = $u ? quick_get($u) : null;
            if ($qk && $u) foreach (fight_snacks($u) as $sn) if ($sn['id'] === (int)$qk['id']) $qs = true;
        } catch (Throwable $e) {}
        $out = ['pf' => $pf, 'snack' => $qs, 'name' => (string)$c['name'], 'level' => (int)$c['level'], 'hp' => max(0, $hp), 'max' => max(1, $max), 'size' => (string)$c['size'], 'text' => (string)$c['description'], 'img' => '', 'book' => ''];
        try {   // 2.9.6: the Creature tab's picture, its Almanac page (only when the Almanac has one for it) and the gnome's own health and energy. Never its drops.
            $slug = (string)($c['slug'] ?? '');
            if ($slug !== '' && ($rel = creature_image($slug, true)) !== '') $out['img'] = url($rel);
            if ($slug !== '' && ($en = q_one('SELECT id, chapter FROM encyclopedia_entries WHERE unlock_key = ?', ['creature:' . $slug]))) $out['book'] = url('book.php?ch=' . urlencode((string)$en['chapter']) . '&open=' . (int)$en['id'] . '#e' . (int)$en['id']);
            require_once __DIR__ . '/health.php';
            if (hp_on() && (int)$exp['max_hp'] > 0) $out['you'] = [max(0, (int)$exp['hp']), (int)$exp['max_hp']];
            if ($u) $out['energy'] = (int)current_energy($u)[0];
        } catch (Throwable $e) { error_log('dock_foe: ' . $e->getMessage()); }
        return $out;
    } catch (Throwable $e) { return null; }
}

/** Play mode: the mini-games get a thin rail instead of the full dock (the full dock opens from its menu button). Returns the rail's label and back link, or null. */
function dock_play(string $page, ?array $foe = null): ?array
{
    if ($page === 'adventure.php' && $foe && !empty($foe['pf'])) return ['name' => 'Fight', 'back' => '', 'backLabel' => ''];   // a puzzle fight takes the whole screen: the thin rail, not the dock
    $games = ['memory.php' => 'Memory', 'race.php' => 'Race', 'spit.php' => 'Spit', 'mushroom.php' => 'Mushroom', 'pest.php' => 'Pest', 'marrow.php' => 'Marrow', 'worms.php' => 'Worms', 'catfish.php' => 'Catfish'];
    $puz = ['jigsaw.php' => 'Jigsaw', 'gifsaw.php' => rw_on() ? 'Moving jigsaw' : 'GIFsaw'];
    if (isset($games[$page])) return ['name' => $games[$page], 'back' => url('games.php'), 'backLabel' => 'Games'];
    if (isset($puz[$page])) return ['name' => $puz[$page], 'back' => url('puzzles.php'), 'backLabel' => 'Puzzles'];
    return null;
}

/** Specs for pages' two actions, without what the app hides. */
function dock_page_spec(string $page): array
{
    $spec = dock_page_spec_all($page);
    if (!rw_solo()) return $spec;
    $hidden = fn(?array $a): bool => ($a['href'] ?? '') !== '' && solo_hide((string)$a['href']);
    foreach (['L', 'R'] as $k) {
        if (empty($spec[$k])) continue;
        if ($hidden($spec[$k])) { unset($spec[$k]); continue; }
        if (!empty($spec[$k]['menu'])) $spec[$k]['menu'] = array_values(array_filter($spec[$k]['menu'], fn($a) => !$hidden($a)));
    }
    return $spec;
}

/** Plain links and strips of links, or pieces that click the page's own control. */
function dock_page_spec_all(string $page): array
{
    $u = fn(string $f) => url($f);
    switch ($page) {
        case 'games.php':
        case 'treehouse.php':
            if (($_GET['tab'] ?? '') === 'contests') {
                return ['L' => dock_action('Games', '🎲', $u('games.php')), 'R' => dock_action('Enter', '🏅', '', [
                    dock_action('Show', '🏅', $u('show.php')), dock_action('Garden', '🌼', $u('gotm.php')), dock_action('Fair', '🌽', $u('fair.php')), dock_action('Carve', '🎃', $u('carve.php')),
                ], '', '', 'Contests')];
            }
            return ['L' => dock_action('Contests', '🏆', $u('games.php?tab=contests')), 'R' => dock_action('Play', '🎲', '', [
                dock_action('Memory', '🃏', $u('memory.php')), dock_action('Race', '🐌', $u('race.php')), dock_action('Spit', '🍉', $u('spit.php')),
                dock_action('Mushroom', '🍄', $u('mushroom.php')), dock_action('Pest', '🪰', $u('pest.php')), dock_action('Marrow', '⚖️', $u('marrow.php')), dock_action('Worms', '🪱', $u('worms.php')),
            ], '', '', 'Play a game')];
        case 'puzzles.php':
            require_once __DIR__ . '/puzzle_pals.php';   // ppal_open(): the Pals entry greys out ("soon") like the hub tile when the book is closed or the viewer is a guest
            $palsOn = ppal_open() && !is_guest();
            require_once __DIR__ . '/puzzle_games.php';   // puzzle_game_open(): a closed game greys its tile ("coming soon") instead of bouncing the player back here
            require_once __DIR__ . '/jigsaw.php';   // jigsaw_open(): Jigsaw has its own switch (jigsaw_open); closed, its tile greys too
            $jigOn = jigsaw_open();
            return ['L' => dock_action('Games', '↩', $u('games.php')), 'R' => dock_action('Play', '🧩', '', [
                dock_action('Jigsaw', '🧩', $jigOn ? $u('jigsaw.php') : '', [], $jigOn ? '' : 'soon'), dock_action(rw_on() ? 'Moving' : 'GIFsaw', '🎞️', $u('gifsaw.php')), dock_action('Pals', '🐾', $palsOn ? $u('puzzlepals.php') : '', [], $palsOn ? '' : 'soon'),
                dock_action('Barrel', '🛢️', puzzle_game_open('barrel') ? $u('rainbarrel.php') : '', [], puzzle_game_open('barrel') ? '' : 'soon'),
                dock_action('Beds', '🛏️', puzzle_game_open('beds') ? $u('gnomebeds.php') : '', [], puzzle_game_open('beds') ? '' : 'soon'),
            ], '', '', 'Puzzles')];
        case 'fair.php':
            return ['L' => dock_action('Contests', '↩', $u('games.php?tab=contests')), 'R' => dock_action('Games', '🎲', $u('games.php'))];
        case 'show.php':
            return ['L' => dock_action('Contests', '↩', $u('games.php?tab=contests')), 'R' => dock_action('Arrange', 'crafting', $u('inventory.php?tab=arrange'))];   // you enter an arrangement you made in the Satchel
        case 'gotm.php':
            // Enter works the page's own form (greyed once entered or closed); Vote stays off the dock: each vote form is for one garden
            return ['watch' => true, 'L' => dock_action('Contests', '↩', $u('games.php?tab=contests')), 'R' => dock_action('Enter', '🏅', '', [], '', '', '', [], [dock_remote('Enter', '🏅', ['doForm' => 'enter'])])];
        case 'carve.php':
            return ['watch' => true, 'L' => dock_action('Contests', '↩', $u('games.php?tab=contests')), 'R' => dock_remote('Carve', 'craft', ['doForm' => 'carve'])];
        case 'feedback.php':
            return ['watch' => true, 'L' => dock_action('Replies', '📮', $u('community.php?t=msgs')), 'R' => dock_remote('Send', 'messages', ['sel' => 'main form.box.form button'])];
        case 'tend.php':
            // Tending is a Task job: Tasks is the parent; right is the page's three bulk buttons (greyed when the page shows none)
            return ['watch' => true, 'L' => dock_action('Tasks', 'tasks', $u('jobs.php')), 'R' => dock_action('Tend', '🌻', '', [
                dock_remote('Water all', '💧', ['doForm' => 'water_all']), dock_remote('Weed all', '🌿', ['doForm' => 'weed_all']), dock_remote('Harvest all', '🧺', ['doForm' => 'harvest_all'])], '', '', 'Tend this garden')];
        case 'tailor.php':
            return ['L' => dock_action('Satchel', '🎒', $u('inventory.php'))];   // wearables live in the Satchel; no single safe main action, so R stays Home
        case 'mentor.php':
            require_once __DIR__ . '/calling_quests.php';   // 2.8.99c: back to the Mentors' Hall in Mossbottom (was World)
            return ['watch' => true, 'L' => dock_action('Hall', 'journey', $u(calling_hall_url())), 'R' => dock_remote('Talk', '💬', ['doForm' => 'talk'])];
        case 'profile.php':
            return ['L' => dock_action('Villagers', 'villagers', $u('villagers.php')), 'R' => dock_remote('Visit', 'garden', ['sel' => 'main a[href*="visit.php"]'])];
        case 'report.php':
            return ['watch' => true, 'R' => dock_remote('Send', '💬', ['sel' => 'main form.form button'])];   // L stays Back (the page posts back to the referring page)
        case 'customise.php':
            return ['watch' => true, 'L' => null, 'R' => dock_remote('Done', '🌱', ['sel' => '.gnomemaker button.btn'])];
        case 'puzzlepals.php':
            return ['L' => dock_action('Puzzles', '↩', $u('puzzles.php')), 'R' => dock_action('Jobs', 'tasks', $u('paljobs.php'))];
        case 'pals.php':
            // the Find tab: the right piece puts the cursor in the name box (the dock's own "focus" key; a phone opens its keyboard). Other tabs keep the default.
            if (($_GET['tab'] ?? '') === 'find') return ['watch' => true, 'R' => dock_remote('Find', '🔎', ['focus' => 'main form input[name="name"]'])];
            return [];
        case 'trek.php':
            // L the map tab; R one tap = one action: Fight (the round button) in a fight, else Go to the next objective tile (never an arbitrary tile). 'once' greys it until the page swaps.
            return ['watch' => true, 'L' => dock_action('Map', 'treks', $u('trek.php?t=map')), 'R' => dock_action('Go', 'trail', '', [], '', '', '', [], [
                dock_remote('Fight', '⚔️', ['sel' => 'button.trekgo[name="do"][value="round"]', 'once' => 1]),
                dock_remote('Go', '🥾', ['sel' => 'form.trekmapform button.obj:not([disabled])', 'once' => 1])])];
        case 'puzzlebox.php':
            return ['watch' => true, 'L' => dock_action('Back', '↩'), 'R' => dock_remote('Pack', 'box', ['doForm' => 'save'])];
        case 'gifsaw.php':
            return ['watch' => true, 'L' => dock_action('Puzzles', '↩', $u('puzzles.php')), 'R' => dock_remote('Start', 'quick', ['sel' => '#tstart'])];
        case 'worms.php':
            return ['watch' => true, 'L' => dock_action('Games', '↩', $u('games.php')), 'R' => dock_remote('Dig', 'till', ['doForm' => 'start'])];
        case 'letters.php':
            return ['watch' => true, 'L' => dock_action('Games', '↩', $u('games.php')), 'R' => dock_remote('Look', 'sights', ['doForm' => 'look'])];   // the postmark hint halves the prize: not on the dock
        case 'workshop.php':
            return ['L' => dock_action('Back', '↩'), 'R' => dock_action('List', 'crafting', $u('inventory.php?tab=craft'))];
        case 'residential.php':
            return ['L' => dock_action('Square', '↩', $u('here.php')), 'R' => dock_action('Villagers', 'villagers', $u('villagers.php'))];
        case 'door.php':
            return ['L' => dock_action('Street', '↩', $u('residential.php?page=' . max(1, (int)($_GET['page'] ?? 1)))), 'R' => dock_action('Here', 'here', $u('here.php'))];
        case 'back.php':
            return ['L' => dock_action('Home', 'hovel', $u('gnome.php')), 'R' => dock_action('Garden', 'garden', $u('garden.php'))];
        case 'festival.php':
            return ['watch' => true, 'L' => dock_action('Jar', 'together', $u('community.php?t=jar')), 'R' => dock_action('Flag', 'festival', '', [], '', '', '', [], [dock_remote('Flag', 'festival', ['doForm' => 'flag']), dock_remote('Bunting', '🎪', ['doForm' => 'bunting'])])];
        case 'palyard.php':
            return ['L' => dock_action('Pals', 'pals', $u('puzzlepals.php')), 'R' => dock_action('Jobs', 'tasks', $u('paljobs.php'))];
        case 'race.php':
            return ['watch' => true, 'L' => dock_action('Games', 'games', $u('games.php')), 'R' => dock_remote('Bet', '✊', ['sel' => '.raceform .racego'])];
        case 'gnomebeds.php':
            return ['watch' => true, 'L' => dock_action('Puzzles', 'box', $u('puzzles.php')), 'R' => dock_remote('Play', 'start', ['sel' => '#rbdaily'])];
        case 'rainbarrel.php':
            return ['watch' => true, 'L' => dock_action('Puzzles', 'box', $u('puzzles.php')), 'R' => dock_remote('Play', 'water', ['sel' => '#rbdaily'])];
        case 'firstweek.php':
            return ['watch' => true, 'R' => dock_remote('Reward', '📦', ['sel' => 'main form button.btn.gold'])];
        case 'unsub.php':
            return ['R' => dock_action('Account', 'account', $u('account.php'))];
        case 'garden.php':
            $t = (string)($_GET['t'] ?? '');
            if ($t !== '' && $t !== 'beds') return ['L' => dock_action('Beds', '🏡', $u('garden.php')), 'R' => dock_action('Hovel', 'hovel', $u('gnome.php'))];
            if (setting('garden5_on') === '1' && rw_on() && is_file(__DIR__ . '/../assets/garden5.js')) return ['L' => dock_action('Hovel', 'hovel', $u('gnome.php')), 'R' => dock_action('Here', 'here', $u('here.php'))];   // the new garden works on the beds themselves
            // Beds tab: Select works the page's own "select squares" panel; the right piece is a strip of the page's own bulk buttons (the single-bed Tools piece needs a new in-page tool mode: phase 2b)
            return ['watch' => true,
                'L' => dock_action('Select', 'select', '', [
                    dock_remote('Select', '☑️', ['select' => 'garden']),
                    dock_remote('Water', '💧', ['tool' => 'water']), dock_remote('Harvest', '🧺', ['tool' => 'harvest']), dock_remote('Till', '⛏️', ['tool' => 'till']),
                ], '', '', 'Select and tools', ['select' => 'garden', 'menu' => 1]),
                'R' => dock_action('All', '🧺', '', [
                    dock_remote('Water all', '💧', ['doForm' => 'water_all', 'count' => ['.gardenstat', 'data-thirsty']]),
                    dock_remote('Weed all', '🌿', ['doForm' => 'weed_all', 'count' => ['.gardenstat', 'data-weedy']]),
                    dock_remote('Harvest all', '🧺', ['doForm' => 'harvest_all', 'count' => ['.gardenstat', 'data-ready']]),
                    dock_remote('Pick pests', '✂️', ['doForm' => 'pick_all']),
                    dock_remote('Collect', '📥', ['doForm' => 'collect_all']),
                ], '', '', 'All beds', ['selectInfo' => 'garden', 'hideNone' => 1])];
        case 'inventory.php':
            // Satchel, Items tab: the Quick slot (assign: open an item, tap Confirm; use: tap; clear: the x or a hold). Other tabs: left Items, right Hovel.
            $t = (string)($_GET['tab'] ?? '');
            if ($t === 'craft') {   // Crafting is a tab of the Satchel: right works the page's own collect and cook-again forms (the first one present)
                return ['watch' => true, 'L' => dock_action('Items', '🎒', $u('inventory.php')), 'R' => dock_action('Craft', '🍳', '', [
                    dock_remote('Collect all', '🧺', ['doForm' => 'collect_all']), dock_remote('Jars', '🫙', ['doForm' => 'jar_collect_all']), dock_remote('Cook again', '🍳', ['doForm' => 'cook_again'])], '', '', 'Kitchen')];
            }
            if ($t !== '' && $t !== 'items') return ['L' => dock_action('Items', '🎒', $u('inventory.php')), 'R' => dock_action('Hovel', 'hovel', $u('gnome.php'))];
            return ['watch' => true, 'L' => dock_remote('Quick', '⚡', ['quick' => 'slot']), 'R' => dock_action('Arrange', '🗂️', $u('inventory.php?tab=arrange'))];
        case 'gnome.php':
        case 'hovel.php':
            // Left: Heal (a strip of the potions and snacks the page's health box offers). Right: Rest (a strip of the sleeps and naps the bed offers). Both click the page's own buttons.
            $u0 = current_user() ?? ['id' => 0]; $L = dock_action('Back', '↩'); $R = dock_action('Hovel', 'hovel', $u('gnome.php'));
            try {
                require_once __DIR__ . '/game_clock.php';
                $uid = (int)$u0['id'];
                if ($page === 'gnome.php' && gclock_on() && !home_slim_menu()) $R = dock_action('Hovel', 'hovel', $u('hovel.php'));   // classic home: the Rest buttons are on hovel.php, so the piece is the way there (slim home has them on this page; clock off: hovel.php bounces back)
                elseif (gclock_on()) {
                    $rest = [];
                    $ropts = gclock_rest_options($u0);
                    $nNap = count(array_filter($ropts, fn($o) => $o['kind'] === 'nap')); $one = $nNap === 1 && count($ropts) - $nNap === 1;   // one sleep and one nap: short names
                    require_once __DIR__ . '/home_slim.php';
                    foreach ($ropts as $o) {
                        if (!$rest && ($wet = home_slim_wet_sleep($u0, $o))) $rest[] = dock_remote($wet[1], '💧', ['sel' => 'main button[name="do"][value="' . $wet[0] . '"]', 'href' => $u('gnome.php'), 'post' => ['url' => $u('hovel.php?t=sleep'), 'do' => $wet[0]]]);   // rework: dry beds first
                        $nm = $one ? ($o['kind'] === 'nap' ? 'Nap' : 'Sleep') : (rw_on() ? DOCK_REST_NAMES[$o['key']] ?? null : null) ?? preg_replace('/ \(.*$/', '', (string)$o['label']);
                        if ($o['kind'] === 'nap') $nm .= ' +' . (int)($o['pct'] ?? 0) . '%';   // 3.0.01 shrinking naps: the piece says what the next nap gives
                        elseif (rw_on()) $nm .= (int)$o['pct'] < 100 ? ' +' . (int)$o['pct'] . '%' : '';
                        elseif (($o['note'] ?? '') !== '') $nm .= (int)$o['pct'] > 0 ? ' (short night, ' . (int)$o['pct'] . '%)' : ' (no night left, no energy)';   // 3.0.01 short night: said on the piece, before the tap
                        $rest[] = dock_remote($nm, $o['kind'] === 'nap' ? '💤' : '🌙', ['sel' => 'main button[name="do"][value="' . $o['key'] . '"]', 'href' => $u($page === 'gnome.php' ? 'gnome.php' : 'hovel.php?t=sleep')] + (!empty($o['ok']) ? ['post' => ['url' => $u('hovel.php?t=sleep'), 'do' => $o['key']]] : []));   // button absent (classic gnome.php): post the key in place, hovel.php accepts any rest key
                    }
                    if ($rest) $R = dock_action('Rest', '🛏️', '', $rest, '', '', 'Rest');
                }
                if (!function_exists('active_expedition') || !active_expedition($uid)) {
                    require_once __DIR__ . '/adventure.php'; require_once __DIR__ . '/alchemy.php';
                    $heal = [];
                    foreach (alchemy_heals($uid) as $hv) $heal[] = dock_remote((string)$hv['name'], '🧪', ['sel' => 'main form:has(input[name="what"][value="potion"]):has(input[name="item"][value="' . (int)$hv['id'] . '"]) button']);
                    foreach (fight_snacks($u0) as $sn) $heal[] = dock_remote((string)$sn['name'], '🍎', ['sel' => 'main form:has(input[name="what"][value="snack"]):has(input[name="item"][value="' . (int)$sn['id'] . '"]) button']);
                    if ($heal) $L = dock_action('Heal', '💚', '', $heal, '', '', 'Heal');
                }
            } catch (Throwable $e) {}
            return ['watch' => true, 'L' => $L, 'R' => $R];
        case 'adventure.php':
            // On the road: left = the Quick item (use only; set it in the Satchel). Right = the Trail strip (the page's own footer buttons) or, in a fight, Run away.
            $uA = current_user() ?? ['id' => 0];
            $exA = function_exists('active_expedition') ? active_expedition((int)$uA['id']) : null;
            $enc = $exA && !empty($exA['encounter']);
            $wander = $exA && ($exA['kind'] ?? '') === 'explore' && !$enc;
            if ($wander) {   // off the path: Visit the place just found (greyed when there is none), the moves, Gather (opens the wander scroll's Gather box, 2.9.81) and the way back to the road
                return ['watch' => true, 'L' => dock_remote('Quick', '＋', ['quick' => 'use']), 'R' => dock_action('Wander', '🌿', '', [
                    dock_remote('Found place', '🚶', ['doForm' => 'visit']),   // 2.9.81: the Visit button for a place wandering just found
                    dock_remote('Go deeper', '🌿', ['doForm' => 'deeper']), dock_remote(rw_on() ? 'Explore on' : 'Keep exploring', '🔁', ['doForm' => 'roam']), dock_remote('Step back', '↩️', ['doForm' => 'back']),
                    dock_remote('Gather', '🧺', ['sel' => '.ws-rail [data-pop="hubpop-wgather"]']), dock_remote('To the road', '🛣️', ['doForm' => 'return']),
                ], '', '', 'Wander')];
            }
            $foe = $enc && (string)((json_decode((string)$exA['encounter'], true) ?: [])['type'] ?? '') === 'creature';
            $R = $foe
                ? dock_action('Fight', '⚔️', '', [dock_remote('Creature', '🔍', ['foe' => 1]), dock_remote('Run away', '🏃', ['sel' => '.pf-runf button, form:has(input[name="do"][value="flee"]) button'])], '', '', 'In a fight')
                : dock_action('Trail', '🥾', '', [
                    dock_remote('Sights', '🔎', ['sel' => '.trailfoot .trailsights']),
                    dock_remote('Gather', '🧺', ['sel' => '.trailfoot [data-pop="hubpop-tgather"]']),
                    dock_remote('Wander', '🌿', ['sel' => '.trailfoot [data-pop="hubpop-twander"]']),
                    dock_remote('Way on', '🚶', ['sel' => '.trailfoot form:has(input[value="trail_walkon"]) button']),   // 2.9.0: the Walk to the way on button is hidden in short landscape, so the menu carries it; 3.0.02: the page leaves the button out when the way on cannot be reached (trail_walkon_html), so this tile shows n/a then
                    dock_remote('Sneak', '🤫', ['sel' => '.trailfoot form:has(input[name="mode"][value="sneak"]) button'], ['press' => 1, 'onLabel' => 'Sneaking']),   // 2.9.82: a stance: the page button's aria-pressed lights the tile (ON tag, label, aria-pressed)
                    dock_remote('Hunt', '🏹', ['sel' => '.trailfoot form:has(input[name="mode"][value="hunt"]) button'], ['press' => 1, 'onLabel' => 'Hunting']),
                    dock_remote('Turn back', '↩️', ['sel' => '.trailfoot form:has(input[value="trail_back"]) button']),
                ], '', '', 'On the Trail');
            if (rw_on() && $exA && !$foe) {   // the rework: gold = walk on, one tap (the page's own big button: on to the bend, the next stretch, or into the place); the rest is the Trail panel
                $way = fn(string $label, string $do): array => dock_remote($label, '🚶', ['sel' => '.tr5-main form:has(input[value="' . $do . '"]) button']);
                return ['watch' => true, 'L' => $enc ? dock_remote('Quick', '＋', ['quick' => 'use']) : array_replace($R, ['menu' => array_values(array_filter($R['menu'], fn(array $t): bool => $t['label'] !== 'Way on'))]),
                    'R' => dock_action('Walk on', '🚶', '', [], '', '', '', [], [$way('Walk on', 'trail_walkon'), $way('Walk on', 'trail_next'), $way('Walk in', 'trail_arrive')])];
            }
            $scA = null;
            if (!$enc && $exA) try { $scA = function_exists('trail_scene') ? trail_scene($exA) : null; } catch (Throwable $e) { $scA = null; }
            if (!$scA) return ['watch' => true, 'L' => dock_remote('Quick', '＋', ['quick' => 'use']), 'R' => $R];
            // 2.9.82: on a Trail tile walk the right strip is always open (dock.js pins it; a tap on Trail folds it for this walk). stance = the current way of walking.
            return ['watch' => true, 'L' => dock_remote('Quick', '＋', ['quick' => 'use']), 'R' => $R, 'pin' => 'R', 'pinKey' => (string)$exA['id'], 'stance' => (string)($scA['st']['stance'] ?? '')];
        case 'town.php':
            // Do here: everything the page offers to do (2.9.89, assets/dock.js townDo): a rest stop's activity cards (done today greyed), a town place's own buttons
            // (eat, read, the librarian's question...), and the small social actions (wave, sit, snack, rock-paper-scissors, festival) when the page has them. A long list pages.
            return ['watch' => true, 'L' => dock_action('Do here', '🎈', '', [
                    dock_remote('Wave', '👋', ['doForm' => 'wave']), dock_remote('Sit', '🪑', ['doForm' => 'bench']), dock_remote('Snack', '🍎', ['doForm' => 'snack']),
                    dock_remote('Game', '✊', ['doForm' => 'rps']), dock_remote('Festival', '🎪', ['doForm' => 'festival']),
                ], '', '', 'Do here', ['townDo' => 1]), 'R' => dock_action('World', '🌍', $u('world.php'))];
        case 'here.php':
            // Do here: every doable thing at this place that its picture has no spot for (2.9.89: all of them, done today greyed; it was the first three), each opening its card in place
            return ['watch' => true, 'L' => dock_remote('Do here', '🎈', ['hereDo' => 3], ['mlabel' => 'Do here']), 'R' => dock_remote(rw_on() ? 'Travel' : 'Menu', '🧭', ['hereMenu' => 1], ['mlabel' => rw_on() ? 'Travel' : 'Menu'])];
        case 'world.php':
            return ['watch' => true, 'L' => dock_action('Here', 'here', $u('here.php')), 'R' => dock_action('Explore', '🧭', '', [], '', '', '', [], [dock_remote('Explore', '🧭', ['doForm' => 'explore'])])];
        case 'market.php':
            $tm = (string)($_GET['t'] ?? 'buy');
            if ($tm !== 'stall' && $tm !== 'trades') return ['L' => dock_action('Satchel', '🎒', $u('inventory.php')), 'R' => dock_action('My stall', 'tag', $u('market.php?t=stall'))];   // the list and offer forms exist only on those two tabs
            return ['watch' => true, 'L' => dock_action('Satchel', '🎒', $u('inventory.php')), 'R' => dock_action('List', '🏷️', '', [], '', '', '', [], [dock_remote('List', '🏷️', ['sel' => 'main details.mkadd > summary']), dock_remote('Offer', '🤝', ['doForm' => 'offer'])])];
        case 'marketday.php':
            return ['watch' => true, 'L' => dock_action('Back', '↩'), 'R' => dock_remote('Basket', '🧺', ['doForm' => 'basket'])];
        case 'community.php':
            $tc = (string)($_GET['t'] ?? '');
            if ($tc === 'garden' || $tc === '') return ['watch' => true, 'L' => dock_remote('Select', '☑️', ['select' => 'tend']), 'R' => dock_action('Tend', '🌻', '', [
                dock_remote('Tend', '🌻', ['doForm' => 'tend']), dock_remote('Take bed', '🛏️', ['doForm' => 'take_bed']), dock_remote('Take store', '📦', ['doForm' => 'take_store'])], '', '', 'Community garden', ['selectInfo' => 'tend'])];
            return ['L' => dock_action('Garden', '🌻', $u('community.php?t=garden')), 'R' => dock_action('Messages', '💬', $u('community.php?t=msgs'))];
        case 'yard.php':
            // The yard editor: left Save, right an Edit strip of the editor's own buttons (they are disabled until a piece is picked; the dock greys with them).
            $y = fn(string $act) => ['sel' => 'main button[data-act="' . $act . '"]'];
            return ['watch' => true, 'L' => dock_remote('Save', '💾', $y('save')), 'R' => dock_action('Edit', '🪴', '', [
                dock_remote('Rotate', '↻', $y('rotate')), dock_remote('Shape', '◧', $y('shape')), dock_remote('Size', '⚖️', $y('size')),
                dock_remote('Put away', '📦', $y('away')), dock_remote('Undo', '↶', $y('undo'))], '', '', 'Edit the picked piece')];
        case 'paljobs.php':
            // Pal jobs already send several pals at once (the job forms' ticked pals); the dock adds the bulk collect.
            return ['watch' => true, 'L' => dock_action('Pals', 'pals', $u('puzzlepals.php')), 'R' => dock_remote('Collect all', '🧺', ['doForm' => 'collect_all'])];
        case 'shop.php':
            // Left: the basket's own button (Buy all / Sell all), greyed until something is picked (the basket form is hidden while empty). Right: the Buy | Sell switch, a link to the other tab.
            $sid = (int)($_GET['id'] ?? 0);
            if ($sid <= 0) return [];
            $sell = ($_GET['tab'] ?? '') === 'sell';
            return ['watch' => true,
                'L' => dock_remote($sell ? 'Sell all' : 'Buy all', '🧺', ['sel' => '.basket:not([hidden]) .bgo']),
                'R' => dock_action($sell ? 'Buy' : 'Sell', $sell ? '🛒' : '💰', $u('shop.php?id=' . $sid . ($sell ? '' : '&tab=sell')))];
        case 'jobs.php':
            require_once __DIR__ . '/jobs.php';   // JOB_PERIODS
            $T = (string)($_GET['t'] ?? '');
            $p = (string)($_GET['p'] ?? 'daily');
            if (isset(JOB_PERIODS[$T]) || $T === 'post') { $p = $T; $T = 'jobs'; }
            if ($T === 'requests') {
                return ['watch' => true, 'L' => dock_action('Tasks', 'tasks', $u('jobs.php')), 'R' => dock_action('Deliver', '📜', '', [], '', '', '', [], [
                    dock_remote('Deliver', '📜', ['doForm' => 'order', 'firstOn' => true]), dock_remote('Favour', '🤝', ['doForm' => 'favour'])])];
            }
            if ($T === 'journey') return ['watch' => true, 'L' => dock_action('Tasks', 'tasks', $u('jobs.php')), 'R' => dock_action('Journey', '🧭', '', [], '', '', '', [], [
                dock_remote('Hand in', '✋', ['doForm' => 'hand_in']), dock_remote('Finish', '🏁', ['doForm' => 'finish']), dock_remote('Crate', '📦', ['doForm' => 'crate'])])];
            if ($p === 'post') return ['watch' => true, 'L' => dock_action('Tasks', 'tasks', $u('jobs.php')), 'R' => dock_action('Take', '📋', '', [], '', '', '', [], [dock_remote('Take', '📋', ['doForm' => 'take_player', 'firstOn' => true])])];
            return ['watch' => true,
                'L' => dock_action('Re-roll', '🎲', '', [], '', '', '', [], [dock_remote('Give up', '🏳️', ['doForm' => 'abandon']), dock_remote('Re-roll', '🎲', ['doForm' => 'reroll'])]),
                'R' => dock_action('Take', '📋', '', [], '', '', '', [], [dock_remote('Hand in', '✋', ['doForm' => 'deliver']), dock_remote('Build', '🧱', ['doForm' => 'build']), dock_remote('Take', '📋', ['doForm' => 'take', 'firstOn' => true])])];
    }
    return [];
}

/**
 * The dock markup: a plain list of links (visible only until assets/dock.js has drawn the dock, so the menu never vanishes if the script fails)
 * and the JSON the script reads (a data block, replaced by the in-place page swap so the plate and the actions stay current).
 */
/** The status sheet's bed buttons: [post address, [[key, label, cost, note], ...]]; the first sleep that can be had now and the first nap. Null while the game clock is off. */
function dock_sleep(array $u): ?array
{
    if (!gclock_on()) return null;
    $out = [];
    try {
        foreach (gclock_rest_options($u) as $o) if ($o['ok'] && !isset($out[$o['kind']])) $out[$o['kind']] = [(string)$o['key'], $o['kind'] === 'nap' ? 'Nap' : 'Sleep', (string)$o['cost'], (string)$o['note'], (string)$o['label']];
    } catch (Throwable $e) { error_log('dock sleep: ' . $e->getMessage()); }
    if (isset($out['sleep']) && in_array($out['sleep'][0], ['inn_pay', 'inn_chores'], true)) {   // a bed that costs Petals or hours: its name and price, and the free one beside it
        $chore = $out['sleep'][0] === 'inn_chores';
        $out['sleep'][1] = $chore ? 'Chores' : 'Inn';
        if ($chore) $out['sleep'][2] = gclock_setting_int('inn_chore_minutes', GCLOCK_INN_CHORE_MINUTES) / 60 . ' h';
        foreach (gclock_rest_options($u) as $o) if ($o['key'] === 'bench' && $o['ok']) $out = ['sleep' => $out['sleep'], 'bench' => ['bench', 'Bench', 'free', '', $o['label'] . ', ' . $o['cost']]] + $out;
    }
    require_once __DIR__ . '/home_slim.php';
    if (isset($out['sleep']) && ($wet = home_slim_wet_sleep($u, ['key' => $out['sleep'][0], 'kind' => 'sleep', 'ok' => true]))) $out['sleep'] = [$wet[0], $wet[1], (isset($out['bench']) ? $out['sleep'][2] . ' · ' : '') . $wet[2], $out['sleep'][3], $wet[1]];   // rework: dry beds get their water first
    return $out ? ['url' => url('hovel.php?t=sleep'), 'day' => (int)$u['game_day'], 'opts' => array_values($out)] : null;
}

function dock_html(array $u, string $page): string
{
    require_once __DIR__ . '/theme.php';
    [$menus, $here] = dock_menus($u, $page);
    $st = dock_status($u);
    $quick = null;
    try { require_once __DIR__ . '/quick_slot.php'; $quick = quick_get($u); } catch (Throwable $e) { error_log('dock quick: ' . $e->getMessage()); }
    $back = $page . (($qs = (string)($_SERVER['QUERY_STRING'] ?? '')) !== '' && preg_match('~^[A-Za-z0-9=&_.-]*$~', $qs) ? '?' . $qs : '');   // where a dock form sends the gnome back to (quick.php uses safe_back())
    $data = [
        'menus' => $menus, 'here' => $here, 'plate' => $st['plate'], 'tod' => $st['tod'], 'now' => dock_now($u),
        'actions' => dock_actions($u, $page), 'themeForm' => theme_toggle('th-dock'), 'rail' => dock_rail($u), 'more' => dock_more($u, $page),
        'logoutForm' => rw_solo() ? '' : '<form method="post" action="' . e(url('logout.php')) . '" class="inline" data-noajax="1">' . csrf_field() . '<button type="submit">Log out</button></form>', 'unread' => msg_unread((int)$u['id']) ? 1 : 0,
        'quick' => $quick, 'csrf' => csrf_token(), 'quickUrl' => url('quick.php'), 'stateUrl' => url('dockstate.php'), 'back' => $back,
        'foe' => ($foe = dock_foe((int)$u['id'])),
        'side' => dock_rail_on() ? 1 : 0, 'sleep' => dock_rail_on() ? dock_sleep($u) : null,
        'play' => dock_play($page, $foe),
        'iconBase' => url('assets/img/nav/dock-'), 'iconNames' => DOCK_ICONS, 'home' => url('gnome.php'),
    ];
    $json = json_encode($data, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
    $fb = '';
    foreach ($menus as $m) {
        $fb .= '<li><b>' . e($m['name']) . '</b><ul>';
        foreach ($m['tiles'] as $t) $fb .= '<li>' . ($t['why'] !== '' ? '<span>' . e($t['label']) . ' (' . e($t['why']) . ')</span>' : '<a href="' . e($t['href']) . '"' . (!empty($t['on']) ? ' aria-current="page"' : '') . '>' . e($t['label']) . '</a>') . '</li>';
        $fb .= '</ul></li>';
    }
    return '<nav class="dockroot" id="dockroot"' . (dock_port_on($u) ? '' : ' hidden') . ' data-tod="' . e($st['tod']) . '" aria-label="Game menu"><ul class="dockfb">' . $fb . '</ul></nav>'
        . '<div class="dockdata" hidden><script type="application/json" id="dockjson">' . $json . '</script></div>';
}
