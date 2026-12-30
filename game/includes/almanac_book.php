<?php
declare(strict_types=1);
/**
 * The Mending Book: the Almanac of the rework (section 10). One open book on the whole page: a strip of bookmarks, two pages, corners to turn them.
 * Only the open spread is built and only its pictures are sent. A chapter answers with a spread:
 *   ['l' => html, 'r' => html, 'prev' => url, 'next' => url, 'up' => url of the list it belongs to, 'go' => [url, words] a link at the foot of the right page] (all but l and r may be missing)
 * Chapters: almanac_mend.php, almanac_grow.php, almanac_wild.php (Creatures), almanac_folk.php, almanac_make.php, almanac_howto5.php, almanac_story.php; goals: almanac_goals.php.
 * Look: assets/book5.css (.mbk). Moves: assets/book5.js (swipe and arrow keys; the book works without it).
 */
require_once __DIR__ . '/almanac.php';
require_once __DIR__ . '/items.php';
foreach (['mend', 'grow', 'wild', 'folk', 'make', 'howto5', 'story'] as $f) require_once __DIR__ . '/almanac_' . $f . '.php';

/** b => [bookmark, short name for a narrow strip, picture letter]. */
const MBK_TABS = [
    'mend' => ['Mending', 'Mend', '🏮'], 'grow' => ['Growing', 'Grow', '🌱'], 'wild' => ['Creatures', 'Wild', '🐾'], 'folk' => ['Folk', 'Folk', '🫖'],
    'make' => ['Making', 'Make', '🍲'], 'how' => ['How to play', 'Help', '🔎'], 'story' => ['Story', 'Story', '🖋️'], 'goals' => ['Goals', 'Goals', '🏅'],
];
const MBK_PER = 18;   // tiles on a page: 6 x 3

/** Address of a spread. $a: s section, r region, e entry, pl place, p spread number. */
function mbk_url(string $b, array $a = []): string
{
    return url('book.php?' . http_build_query(['b' => $b] + array_filter($a, fn($v): bool => $v !== null && $v !== '' && $v !== 0)));
}

/** The old addresses (book.php?ch=<Chapter>&open=<entry id>) as [b, args]. */
function mbk_old_address(string $ch): array
{
    $key = ($id = (int)($_GET['open'] ?? 0)) ? (string)q_val('SELECT unlock_key FROM encyclopedia_entries WHERE id = ?', [$id]) : '';
    [$type, $slug] = explode(':', $key, 2) + [1 => ''];
    $byType = ['plant' => 'grow', 'gather' => 'grow', 'creature' => 'wild', 'recipe' => 'make'];
    if ($slug !== '' && isset($byType[$type])) return [$byType[$type], ['e' => $slug]];
    if ($slug !== '' && in_array($type, ['village', 'landmark'], true)) return ['mend', ['pl' => $slug]];
    if ($type === 'region') return ['mend', ['s' => 'region', 'r' => strtoupper($slug)]];
    return [match ($ch) {
        'Plants', 'Flowers', 'Gathering' => 'grow',
        'Creatures', 'Pals' => 'wild',
        'Folk' => 'folk',
        'Recipes' => 'make',
        'General', 'Guides', 'Callings', 'Treks' => 'how',
        'Glossary' => 'how',
        'Journey' => 'story',
        'Milestones' => 'goals',
        default => 'mend',
    }, $ch === 'Glossary' ? ['s' => 'words'] : ($ch === 'Folk' && isset($_GET['n']) ? ['n' => (int)$_GET['n']] : [])];
}

/** The page: which spread is asked for, then the book. */
function mbk_page(array $u): void
{
    almanac5_boot();
    foreach (check_milestones((int)$u['id']) as $m) flash($m);   // a mend, a lamp or a new region since the last harvest or fight; opens the pages of regions too
    $ch = (string)($_GET['ch'] ?? '');
    if ($ch === 'Journey') { mbk_story_live($u); return; }   // the running chapter keeps its own page
    [$b, $a] = $ch !== '' ? mbk_old_address($ch) : [(string)($_GET['b'] ?? 'mend'), $_GET];
    if (!isset(MBK_TABS[$b])) $b = 'mend';
    $a = array_map('strval', array_filter($a, 'is_scalar')) + ['s' => '', 'r' => '', 'e' => '', 'pl' => '', 'p' => '1', 'n' => ''];
    $sp = ('mbk_' . $b)($u, $a);
    page_header('The Mending Book');
    mbk_frame($b, $sp + ['prev' => '', 'next' => '', 'up' => '', 'go' => null]);
    page_footer();
}

function mbk_strip(string $b): string
{
    $h = '<nav class="mbk-strip" aria-label="Chapters">';
    foreach (MBK_TABS as $k => [$name, $short]) {
        $h .= '<a class="mbk-rib mbk-rib-' . $k . ($k === $b ? ' on' : '') . '" href="' . e(mbk_url($k)) . '"' . ($k === $b ? ' aria-current="page"' : '') . '><span class="lg">' . e($name) . '</span><span class="sm" aria-hidden="true">' . e($short) . '</span></a>';
    }
    return $h . '</nav>';
}

function mbk_frame(string $b, array $sp): void
{
    $dir = ['f' => ' mbk-fwd', 'b' => ' mbk-back'][(string)($_GET['t'] ?? '')] ?? '';
    $turn = fn(string $href, string $cls, string $t, string $label): string => $href === '' ? ''
        : '<a class="mbk-turn ' . $cls . '" href="' . e($href . '&t=' . $t) . '" aria-label="' . $label . '"><i aria-hidden="true"></i></a>';
    $src = dirname(__DIR__) . '/assets/book5.js';
    echo '<div class="mbk mbk-b-' . $b . $dir . '" lang="en"><h1 class="vh">The Mending Book: ' . e(MBK_TABS[$b][0]) . '</h1>' . mbk_strip($b)
        . '<div class="mbk-book"><section class="mbk-pg mbk-l"><div class="mbk-in">' . $sp['l'] . '</div></section>'
        . '<section class="mbk-pg mbk-r"><div class="mbk-in">' . $sp['r'] . '</div></section>'
        . ($sp['up'] !== '' ? '<a class="mbk-up" href="' . e($sp['up']) . '&t=b">Back to the list</a>' : '')
        . ($sp['go'] ? '<a class="mbk-go" href="' . e($sp['go'][0]) . '">' . e($sp['go'][1]) . '</a>' : '')
        . $turn($sp['prev'], 'mbk-prev', 'b', 'Turn back') . $turn($sp['next'], 'mbk-next', 'f', 'Turn the page')
        . '</div></div>' . (is_file($src) ? '<script src="' . e(url('assets/book5.js?v=' . APP_VERSION . '-' . filemtime($src))) . '" defer></script>' : '');
}

// ======================= Pieces of a page =======================

/** A page heading with what is found so far at its right. */
function mbk_head(string $title, string $count = ''): string
{
    return '<h2 class="mbk-h"><span>' . e($title) . '</span>' . ($count !== '' ? '<small>' . e($count) . '</small>' : '') . '</h2>';
}

/** Second halves that a long name may break before ("Rasp-berry"). */
const MBK_BREAK = 'berr|flower|wheat|weed|sweet|wrack|grass|root|leaf|wood|nut|fruit|moss|crest|combe|bottom|holt|burrow|ford|hollow|gate|stead|mere|knoll|clover|head';

/** A name for a narrow tile: the bracket dropped, long words may break with a hyphen ("Cauli-flower"). */
function mbk_name(string $name): string
{
    $name = trim((string)preg_replace('/\s*\([^)]*\)$/', '', $name));
    return (string)preg_replace_callback('/\p{L}{7,}/u', function (array $m): string {
        $w = (string)preg_replace('/(?<=\p{L}{3})(?=(?:' . MBK_BREAK . '))/u', '&shy;', $m[0], 1, $n);
        return $n ? $w : (string)preg_replace('/(?<=[aeiouy][bcdfghjklmnpqrstvwxz])(?=[bcdfghjklmnpqrstvwxz]{1,2}[aeiouy]\p{L})|(?<=\p{L}[aeiouy])(?=[bcdfghjklmnpqrstvwxz][aeiouy]\p{L})/u', '&shy;', $m[0]);
    }, e($name));
}

/** One stamp: ['href', 'art' => html, 'name', 'st' => 0 not found (outline) | 1 half | 2 found, 'mark' => '' or a short badge, 'label' => for a reader]. */
function mbk_tile(array $t): string
{
    $st = ['off', 'half', 'on'][$t['st'] ?? 2];
    return '<a class="mbk-t ' . $st . '" href="' . e($t['href']) . '" aria-label="' . e($t['name'] . ($t['label'] ?? ($st === 'off' ? ', not found yet' : ''))) . '"><span class="im">' . $t['art'] . (($t['mark'] ?? '') !== '' ? '<b>' . e($t['mark']) . '</b>' : '') . '</span><span class="tn">' . mbk_name($t['name']) . '</span></a>';
}

/** A page of 6 x 3 stamps; $cls 'big' = 4 x 2. */
function mbk_tiles(array $tiles, string $cls = ''): string
{
    return '<div class="mbk-ts ' . $cls . '">' . implode('', array_map('mbk_tile', $tiles)) . '</div>';
}

/** Facts with a small bold word before each: [[word, html], ...]. Rows with no text are left out. */
function mbk_facts(array $rows): string
{
    $h = '';
    foreach ($rows as [$k, $v]) if ($v !== '') $h .= '<div><dt>' . e($k) . '</dt><dd>' . $v . '</dd></div>';
    return '<dl class="mbk-dl">' . $h . '</dl>';
}

function mbk_btn(string $href, string $label, string $cls = ''): string
{
    return '<a class="mbk-btn ' . $cls . '" href="' . e($href) . '">' . e($label) . '</a>';
}

/** A bar in ink, 0-100. */
function mbk_bar(int $now, int $goal, string $label): string
{
    return '<span class="mbk-bar"><progress max="' . max(1, $goal) . '" value="' . min($now, $goal) . '"></progress><small>' . e($label) . '</small></span>';
}

/** A picture stuck in with paper corners. $img = html. */
function mbk_photo(string $img, string $caption = '', string $cls = ''): string
{
    return '<figure class="mbk-ph ' . $cls . '">' . $img . ($caption !== '' ? '<figcaption>' . e($caption) . '</figcaption>' : '') . '</figure>';
}

function mbk_img(string $rel, int $w, int $h, string $alt = '', string $cls = ''): string
{
    return $rel === '' ? '' : '<img class="pix ' . $cls . '" src="' . e(url($rel)) . '" width="' . $w . '" height="' . $h . '" alt="' . e($alt) . '" decoding="async">';
}

/** The story part of an Almanac page (the facts after it are worked out live), '' when there is no such page. */
function mbk_story_text(string $key): string
{
    $b = (string)q_val('SELECT body FROM encyclopedia_entries WHERE unlock_key = ? ORDER BY id LIMIT 1', [$key]);
    $b = trim((string)preg_split('/\n\s*\n?\[b\]/', $b, 2)[0]);
    return trim((string)preg_replace('/^[^\p{L}\p{N}“"‘\']+/u', '', $b));   // the kind's emoji
}

/** unlock keys of one kind this gnome has: slug => true. Opening an entry marks it read. */
function mbk_have(int $uid, string $type): array
{
    static $c = [];
    return $c["$uid:$type"] ??= array_fill_keys(array_map(fn($k): string => substr((string)$k, strlen($type) + 1),
        q('SELECT e.unlock_key FROM user_encyclopedia ue JOIN encyclopedia_entries e ON e.id = ue.entry_id WHERE ue.user_id = ? AND e.unlock_key LIKE ?', [$uid, $type . ':%'])->fetchAll(PDO::FETCH_COLUMN)), true);
}

function mbk_read(int $uid, string $key): void
{
    q('UPDATE user_encyclopedia SET read_at = ? WHERE user_id = ? AND read_at IS NULL AND entry_id IN (SELECT id FROM encyclopedia_entries WHERE unlock_key = ?)', [now(), $uid, $key]);
}

/** Item rows by slug, every item once. */
function mbk_item(string $slug): ?array
{
    static $c = null;
    $c ??= q('SELECT slug, i.* FROM items i')->fetchAll(PDO::FETCH_UNIQUE);
    return isset($c[$slug]) ? ['slug' => $slug] + $c[$slug] : null;
}

function mbk_item_art(string $slug, string $size = 'md'): string
{
    return ($it = mbk_item($slug)) ? item_icon($it, $size) : '';
}

/** Needs as little chips: [[slug, wanted, had], ...]. */
function mbk_needs(array $rows): string
{
    $h = '';
    foreach ($rows as [$slug, $qty, $have]) {
        $name = mbk_item($slug)['name'] ?? mend_need_name($slug);
        $h .= '<li class="' . ($have >= $qty ? 'ok' : '') . '">' . mbk_item_art($slug, 'sm') . '<span>' . e((string)$name) . '</span><b>' . min($have, $qty) . '/' . $qty . '</b></li>';
    }
    return $h === '' ? '' : '<ul class="mbk-need">' . $h . '</ul>';
}

/** Before and after an entry in a list: [prev slug or '', next slug or '', place in the list]. */
function mbk_around(array $list, string $slug): array
{
    $i = (int)array_search($slug, $list, true);
    return [$list[$i - 1] ?? '', $list[$i + 1] ?? '', $i];
}

/** A chapter's first spread: big cards of its parts. $cards: [['href','art','name','count'], ...] */
function mbk_cards(array $cards): string
{
    $h = '';
    foreach ($cards as $c) $h .= '<a class="mbk-card" href="' . e($c['href']) . '">' . $c['art'] . '<span>' . e($c['name']) . '<small>' . e($c['count']) . '</small></span></a>';
    return '<div class="mbk-cards n' . count($cards) . '">' . $h . '</div>';
}

/** A region's round picture. */
function mbk_medal(string $code, int $size = 48): string
{
    return mbk_img('assets/img/journal/' . strtolower($code) . '.png', $size, $size);
}

/** The region the gnome is in (one of the five), the last open one when it is in Mossbottom. */
function mbk_here_code(array $u): string
{
    $code = (string)q_val('SELECT r.code FROM locations l JOIN regions r ON r.id = l.region_id WHERE l.id = ?', [(int)$u['location_id']]);
    if (in_array($code, R5, true)) return $code;
    $open = array_filter(R5, fn(string $c): bool => mend_region_open((int)$u['id'], $c));
    return $open ? end($open) : R5[0];
}

function mbk_region_name(string $code): string
{
    static $n = null;
    $n ??= q('SELECT code, gnomish_name FROM regions')->fetchAll(PDO::FETCH_KEY_PAIR);
    return (string)($n[$code] ?? '');
}
