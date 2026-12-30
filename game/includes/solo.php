<?php
declare(strict_types=1);

/*
 * One player, no internet: pages and links that need other players (or an account on a website) are out of the way.
 *   solo_gate()            require_login() calls it on every page: a hidden page leads back to a page that helps
 *   rwh_boot__solo         the same for the few pages that need no login (guide, rules, privacy, news)
 *   solo_hide($key)        is this page ('race.php', a link) or feature ('hired_help') hidden? For links, cards and menu items
 *   solo_clean($html)      the net under the pages: a link to a hidden page or to the internet that is still drawn somewhere is taken out
 *   rwh_nav__solo          the four menus; tiles come one at a time as the gnome gets on
 */

/** Hidden page => where it leads instead. Pages with a condition are in solo_target(). */
const SOLO_PAGES = [
    // other gnomes
    'pals.php' => 'gnome.php', 'profile.php' => 'gnome.php', 'visit.php' => 'gnome.php', 'community.php' => 'jobs.php', 'hollow.php' => 'jobs.php', 'tend.php' => 'jobs.php',
    'market.php' => 'world.php?tab=markets', 'sights_shared.php' => 'here.php',
    // contests and games that need voters, betters or the whole Hollow
    'gotm.php' => 'treehouse.php', 'carve.php' => 'treehouse.php', 'race.php' => 'treehouse.php', 'marrow.php' => 'treehouse.php',
    'fair.php' => 'show.php',   // one show, every seventh day
    // closed parts of the game
    'trek.php' => 'world.php', 'gourmand.php' => 'world.php', 'firstweek.php' => 'gnome.php', 'back.php' => 'gnome.php', 'passport.php' => 'book.php',
    // the website around the game
    'feedback.php' => 'gnome.php', 'report.php' => 'gnome.php', 'modtools.php' => 'gnome.php', 'guide.php' => 'book.php', 'page.php' => 'account.php', 'unsub.php' => 'account.php',
    'verify.php' => 'account.php', 'reset.php' => 'account.php', 'mainlogin.php' => 'gnome.php', 'logout.php' => 'gnome.php', 'sso_issue.php' => 'gnome.php', 'sitemap.php' => 'gnome.php',
];

/** Hidden pages that do not ask for a login: the boot hook sends them on. */
const SOLO_PUBLIC_PAGES = ['guide.php', 'page.php', 'unsub.php', 'verify.php', 'reset.php', 'mainlogin.php', 'hollow.php', 'sso_issue.php', 'sitemap.php', 'index.php'];

/** Features without a page of their own that the app does not show: solo_hide('hired_help'). */
const SOLO_FEATURES = ['friends', 'together', 'market', 'stall', 'gifts', 'community_board', 'community_garden', 'jar', 'about', 'profile', 'visit', 'gotm', 'carving', 'feedback', 'report', 'news', 'website',
    'account_login', 'tournaments', 'pet_shops', 'player_mentors', 'hired_help', 'extra_gardens', 'adoption', 'standing', 'crates', 'family_panels', 'first_week', 'passport', 'welcome_back', 'favours', 'monthly_jobs'];

/** The four menus: the dock's own key => the name in the app. rwh_nav__solo() answers with these names. */
const SOLO_MENUS = ['you' => 'You', 'hobby' => 'Garden', 'out' => 'Explore', 'tog' => 'Together'];

/** Every tile: slug => [menu, page, emoji, label]. The slug is the one of NAV_ICONS and DOCK_SLUG_ICON. */
const SOLO_TILES = [
    'hovel' => ['You', 'gnome.php', '🛏️', 'Hovel'], 'satchel' => ['You', 'inventory.php', '🎒', 'Satchel'], 'crafting' => ['You', 'workshop.php', '🔨', 'Workshop'],
    'almanac' => ['You', 'book.php', '📖', 'Almanac'], 'account' => ['You', 'account.php', '⚙️', 'Settings'],
    'garden' => ['Garden', 'garden.php', '🏡', 'Garden'], 'puzzlepals' => ['Garden', 'puzzlepals.php', '🧩', 'Pals'], 'games' => ['Garden', 'treehouse.php', '🎲', 'Games'],
    'world' => ['Explore', 'world.php', '🌍', 'World'], 'town' => ['Explore', 'here.php', '📍', 'Here'], 'villagers' => ['Explore', 'villagers.php', '👥', 'Villagers'],
    'shops' => ['Explore', 'world.php?tab=markets', '🛒', 'Shops'],
    'journey' => ['Together', 'book.php?ch=Journey', '📜', 'Story'], 'tasks' => ['Together', 'jobs.php', '📋', 'Tasks'], 'puzzlebox' => ['Together', 'puzzlebox.php', '🧩', 'Puzzle box'],
    'admin' => ['Together', 'keeper.php', '🗝️', 'Admin'],
];

/** From this level every tile is there, whatever the gnome skipped. */
const SOLO_ALL_LEVEL = 6;

// ======================= Hidden pages =======================

/** Where this address leads in the app, or null when the page is open. $page = the file name, $get = its query. */
function solo_target(string $page, array $get = []): ?string
{
    if (isset(SOLO_PAGES[$page])) return SOLO_PAGES[$page];
    $has = fn(string $k, string ...$v): bool => is_string($get[$k] ?? null) && in_array($get[$k], $v, true);
    return match ($page) {
        'jobs.php' => $has('p', 'post') || $has('t', 'post') ? 'jobs.php' : ($has('p', 'monthly') || $has('t', 'monthly') ? 'jobs.php?t=jobs&p=weekly' : null),
        'index.php' => isset($get['news']) ? 'gnome.php' : null,
        'games.php' => 'treehouse.php',   // the picture is the one games room
        'jigsaw.php', 'gifsaw.php' => (int)(is_scalar($get['t'] ?? null) ? $get['t'] : 0) > 0 ? $page : null,   // tournaments
        'shop.php' => in_array((int)(is_scalar($get['id'] ?? null) ? $get['id'] : 0), solo_pet_shops(), true) ? 'world.php?tab=markets' : null,
        default => null,
    };
}

/** Ids of the Cat Fish pet shops (closed in the app; the cat itself stays). */
function solo_pet_shops(): array
{
    static $ids = null;
    if ($ids !== null) return $ids;
    return $ids = array_map('intval', q("SELECT id FROM shops WHERE slug LIKE '%-pet-shop'")->fetchAll(PDO::FETCH_COLUMN));   // petshop_slug()
}

/** Send a hidden page on. */
function solo_leave(string $page): void
{
    if ($to = solo_target($page, $_GET)) redirect($to);
}

/** Called by require_login() on every page while solo_app is 1: redirect() away from a hidden page. */
function solo_gate(): void
{
    static $on = false;
    if (!empty($GLOBALS['CURRENT_USER']['away_from'])) {   // days without the app: the welcome-back page that cleared this is gone, and while it is set the tour stays silent
        q('UPDATE users SET away_from = NULL WHERE id = ?', [(int)$GLOBALS['CURRENT_USER']['id']]);
        $GLOBALS['CURRENT_USER']['away_from'] = null;
    }
    solo_leave(basename((string)($_SERVER['SCRIPT_NAME'] ?? '')));
    if ($on || PHP_SAPI === 'cli') return;
    $on = true;
    ob_start('solo_clean_buffer');
}

/** Pages that ask for no login. */
function rwh_boot__solo(mixed $v): mixed
{
    $page = basename((string)($_SERVER['SCRIPT_NAME'] ?? ''));
    if (PHP_SAPI !== 'cli' && rw_solo() && in_array($page, SOLO_PUBLIC_PAGES, true)) solo_leave($page);
    return $v;
}

/** Almanac words that are not true for one gnome without a wall clock. */
const SOLO_ALMANAC = [
    'Pantry' => ['a small, long buff (12 to 24 hours)', 'a small buff that lasts until you sleep'],
    'saplings' => ['to sell or give to other players', 'to sell or give away'],
];

/** On a fresh save: the notice boards of the towns lose their link to the community garden. */
function rwh_roster__solo(mixed $v): mixed
{
    if (!rw_solo()) return $v;
    q("DELETE FROM town_actions WHERE kind = 'link' AND link LIKE 'community.php%'");
    foreach (SOLO_ALMANAC as $title => [$old, $new]) q('UPDATE encyclopedia_entries SET body = REPLACE(body, ?, ?) WHERE title = ? OR body LIKE ?', [$old, $new, $title, '%' . $old . '%']);
    return $v;
}

// ======================= Hidden links =======================

/** Is this page ('race.php', 'jobs.php?p=post', a whole url() address), card or feature hidden in the app? */
function solo_hide(string $key): bool
{
    if (!rw_solo()) return false;
    if (!str_contains($key, '.php')) return in_array($key, SOLO_FEATURES, true);
    parse_str((string)parse_url($key, PHP_URL_QUERY), $get);
    $page = basename((string)parse_url($key, PHP_URL_PATH));
    return $page !== 'games.php' && solo_target($page, $get) !== null;   // games.php only moved: links to it are fine
}

/** Does this address leave the game? */
function solo_outside(string $href): bool
{
    if (!preg_match('~^(?:https?:)?//([^/?#]+)~i', $href, $m)) return false;
    return strcasecmp($m[1], (string)($_SERVER['HTTP_HOST'] ?? '')) !== 0;
}

/** Take links to hidden pages and to the internet out of a page. A name or a word in a sentence stays as plain text; a button goes. */
function solo_clean(string $html): string
{
    $out = preg_replace_callback('~<a\b[^>]*?\shref="([^"#][^"]*)"[^>]*>(.*?)</a>~s', function (array $m): string {
        $href = html_entity_decode($m[1], ENT_QUOTES);
        if (!solo_outside($href) && !solo_hide($href)) return $m[0];
        $tag = substr($m[0], 0, (int)strpos($m[0], '>'));
        return preg_match('~\sclass="~', $tag) || str_contains($m[2], '→') ? '' : $m[2];
    }, $html);
    return $out ?? $html;   // null = the page is too much for the pattern: leave it as it is
}

function solo_clean_buffer(string $html): string
{
    return str_contains(substr($html, 0, 200), '<') ? solo_clean($html) : $html;   // pages and page parts, not JSON or pictures
}

// ======================= Menus =======================

/** Which tiles this gnome has: slug => true. A tile that is there once stays (every rule only ever goes from no to yes). */
function solo_tiles_open(array $u): array
{
    $uid = (int)$u['id'];
    $open = ($_SESSION['solo_tiles']['uid'] ?? 0) === $uid ? $_SESSION['solo_tiles']['open'] : ['hovel' => true, 'satchel' => true, 'account' => true, 'garden' => true, 'town' => true, 'journey' => true];
    if (count($open) < count(SOLO_TILES) - 1) {
        $all = (int)($u['level'] ?? 1) >= SOLO_ALL_LEVEL;
        $memo = [];
        foreach (array_keys(SOLO_TILES) as $slug) {
            if (isset($open[$slug]) || $slug === 'admin') continue;   // Admin asks admin_app() each time
            $rule = SOLO_RULES[$slug];
            if ($all || ($memo[$rule] ??= solo_rule($u, $rule))) $open[$slug] = true;
        }
        $_SESSION['solo_tiles'] = ['uid' => $uid, 'open' => $open];
    }
    return $open;
}

/** Tile => what has to have happened (design section 12). */
const SOLO_RULES = ['shops' => 'built', 'world' => 'days', 'almanac' => 'days', 'tasks' => 'days', 'villagers' => 'mended', 'crafting' => 'cooked', 'puzzlebox' => 'fought', 'puzzlepals' => 'pal', 'games' => 'pal'];

function solo_rule(array $u, string $rule): bool
{
    $uid = (int)$u['id'];
    try {
        return match ($rule) {
            'built' => solo_mended($uid, 2) || solo_rule($u, 'days'),
            'days' => (int)($u['game_day'] ?? 0) >= 2,   // the second sleep of the script (the first day is 0)
            'mended' => solo_mended($uid, 4),
            'cooked' => (bool)q_val('SELECT 1 FROM user_recipes WHERE user_id = ? AND made > 0 LIMIT 1', [$uid]),
            'fought' => (bool)q_val("SELECT 1 FROM user_encyclopedia ue JOIN encyclopedia_entries e ON e.id = ue.entry_id WHERE ue.user_id = ? AND e.unlock_key LIKE 'creature:%' LIMIT 1", [$uid]),
            'pal' => solo_has_pal($uid),
        };
    } catch (Throwable $e) {
        error_log('solo_rule ' . $rule . ': ' . $e->getMessage());
        return true;   // a tile too many is better than a page nobody can reach
    }
}

/** Has any village of the first region got this many mend steps? (Poppyburrow in the script; a gnome who wanders may begin elsewhere.) */
function solo_mended(int $uid, int $steps): bool
{
    foreach (R5_MEND['NA'][0] as $slug) {
        $id = (int)q_val('SELECT id FROM locations WHERE slug = ?', [$slug]);
        if ($id && (int)mend_state($uid, $id)['done'] >= $steps) return true;
    }
    return false;
}

function solo_has_pal(int $uid): bool
{
    require_once __DIR__ . '/puzzle_pals.php';
    return ppal_ensure() && (bool)q_val('SELECT 1 FROM ppal_found WHERE user_id = ? LIMIT 1', [$uid]);
}

/**
 * The dock menus of this gnome: [name => [[page, emoji, label, badge, icon slug], ...]] with the names of SOLO_MENUS, in order and COMPLETE
 * (Hovel, Shops and Settings are in it: the dock adds nothing of its own). $groups = what nav_groups() made: only its badges are used.
 */
function rwh_nav__solo(array $groups, array $u): array
{
    if (!rw_solo()) return $groups;
    $badge = [];
    foreach ($groups as $tiles) foreach ($tiles as $t) $badge[(string)($t[4] ?? '')] = (string)($t[3] ?? '');
    $open = solo_tiles_open($u);
    $out = array_fill_keys(array_values(SOLO_MENUS), []);
    foreach (SOLO_TILES as $slug => [$menu, $page, $icon, $label]) {
        if ($slug === 'admin' ? admin_app() : isset($open[$slug])) $out[$menu][] = [$page, $icon, $label, $slug === 'games' ? '' : ($badge[$slug] ?? ''), $slug];
    }
    if (isset($badge['festival']) && isset($open['world'])) {   // while one runs
        require_once __DIR__ . '/festival.php';
        if ($f = festival_active()) $out['Explore'][] = ['festival.php', (string)$f['icon'], 'Festival', '', 'festival'];
    }
    return $out;
}

// ======================= The letter and the show (once a day, once a week) =======================

/** Every morning: a show that ended is judged, whether or not anybody opened its page. */
function rwh_slept__solo(mixed $result, int $uid = 0): mixed
{
    if ($uid < 1 || !rw_solo()) return $result;
    try {
        require_once __DIR__ . '/contests.php';
        settle_shows_solo($uid);
    } catch (Throwable $e) { error_log('solo show: ' . $e->getMessage()); }   // the sleep itself never fails over a show
    return $result;
}

/** Rows of the Morning card: how last week's show went (first morning of a week), and the lost letter. */
function solo_morning_rows(array $u): string
{
    if (!rw_solo()) return '';
    $h = '';
    try {
        if (morning_weekday() === 1) {
            require_once __DIR__ . '/contests.php';
            if (($t = show_result_line((int)$u['id'])) !== '') $h .= '<a class="mc-row" href="' . e(url('show.php')) . '"><i aria-hidden="true">🏅</i><span>' . e($t) . '</span></a>';
        }
        require_once __DIR__ . '/letters.php';
        if (($t = letters_morning($u)) !== '') $h .= '<div class="mc-row"><i aria-hidden="true">📬</i><span>' . e($t) . '</span>' . morning_btn(str_contains($t, 'right here') ? ['Lift it', url('letters.php'), ['do' => 'look']] : ['Riddle', url('letters.php'), null], 'alt small') . '</div>';
    } catch (Throwable $e) { error_log('solo rows: ' . $e->getMessage()); }
    return $h;
}

/** Under the picture of a place: the stone, when today's letter is here. */
function rwh_here_extra__solo(string $html, array $u, array $node): string
{
    if (!rw_solo() || (int)($u['game_day'] ?? 1) < 3) return $html;
    require_once __DIR__ . '/letters.php';
    return $html . letters_box($u);
}
