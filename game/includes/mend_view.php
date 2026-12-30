<?php
declare(strict_types=1);

/*
 * Mending on the screen (the rules are in mend.php). Here shows the place on the left and a card on the right; its button opens the mend sheet
 * (assets/mend.css, assets/mend.js), which posts to here.php and gets back the picture before, the picture after and what opened.
 *
 * A step of mend_state() may carry two more keys, for kinds of steps made elsewhere: 'note' = a line above its needs,
 * 'go' => [address, label] = where the thing is done, instead of the main button.
 */

require_once __DIR__ . '/mend.php';

const MEND_WORD = ['clear' => 'Clear', 'build' => 'Build', 'stock' => 'Stock', 'home' => 'Home'];
const MEND_VERB = ['clear' => 'Clear the rubble', 'build' => 'Build it up', 'stock' => 'Fill the larder', 'home' => 'Bring them home'];
const MEND_CHANGED = ['clear' => 'The way in is clear', 'build' => 'It stands again', 'stock' => 'The larder is full'];
const MEND_BEAT_WORD = [25 => 'the town wakes up', 50 => 'half mended', 70 => 'the Great Repair', 75 => 'market day is back', 100 => 'all of it mended'];
/** The first look at a region: what the gnome sees, and what its lead says. */
const MEND_ARRIVE = [
    'NWE' => ['Hedges, bog, and a wet sort of quiet. The fog is thick, and every lamp you can see is out.', '“Mind the third step, there isn’t one. Come in, you’re only damp. Now, who sent you, was it my cousin?”'],
    'CA' => ['Cornfields, cactus, and two volcanoes puffing at each other. Somebody is counting out loud in an empty plaza.', '“Four hundred and six. And one of you. That makes four hundred and seven. See? Better already, and I’m glad you came!”'],
    'CB' => ['Bright water, as far as you can see. On every island somebody is waving at you, with both arms.', '“Mind the spray, it gets in the sandwiches. There used to be boats side by side, right across the water. We’d love that back.”'],
    'SA' => ['The land climbs from grass to trees, then stairs, then cloud. From two valleys away, somebody shouts good morning.', '“Shout back! It’s only manners. The high road slid away, but the voices still get through.”'],
];
/** Where the doors are in a place's own picture (480 x 270): [behaviour => box]. The havens and the five Great Repairs have a picture each. */
const MEND_OWN_SPOTS = [
    'the-sugar-shack' => ['fire' => [146, 36, 350, 222], 'shop' => [356, 200, 420, 250]],
    'thatchtop-tearoom' => ['fire' => [66, 66, 370, 216], 'shop' => [376, 200, 456, 262]],
    'market-of-a-thousand-chilies' => ['shop' => [116, 100, 368, 216], 'fire' => [374, 70, 474, 216]],
    'driftwood-tavern' => ['fire' => [266, 64, 436, 210], 'shop' => [136, 156, 240, 252]],
    'gaucho-gnome-ranch' => ['shop' => [34, 80, 226, 190], 'fire' => [118, 194, 208, 264]],
    'lighthouse-of-the-lost-lantern' => ['investigate' => [150, 40, 330, 230]],
    'the-standing-stones' => ['investigate' => [176, 78, 304, 210]],
    'the-stepped-seed-temple' => ['investigate' => [66, 14, 416, 216]],
    'sunken-gnome-galleon' => ['investigate' => [108, 32, 374, 250]],
    'the-sky-city-ruins' => ['investigate' => [106, 60, 376, 236]],
];

// ======================= The picture =======================

/** The place's own picture (havens, Great Repairs), or ''. */
function mend_own_pic(array $loc): string
{
    $s = slugify((string)($loc['name'] ?? ''));
    if (!isset(MEND_OWN_SPOTS[$s])) return '';
    $f = 'assets/img/wonders/' . (isset(MEND_OWN_SPOTS[$s]['investigate']) ? 'wonder' : 'haven') . '-' . $s . '.png';
    return is_file(APP_ROOT . '/' . $f) ? $f : '';
}

/** The layout of a place with its own picture: its doors where that picture has them, none of the template's moving bits. */
function mend_own_layout(array $loc, array $L): array
{
    $L['spots'] = [];
    foreach (MEND_OWN_SPOTS[slugify((string)$loc['name'])] as $k => [$x0, $y0, $x1, $y1]) $L['spots'][] = ['k' => $k, 'x' => intdiv($x0 + $x1, 2), 'y' => intdiv($y0 + $y1, 2), 'box' => [$x0, $y0, $x1, $y1]];
    return array_diff_key($L, ['anim' => 1, 'dress' => 1, 'pills' => 1, 'compass_clear' => 1]);
}

/** How far a place is: ['look' => ruin|work|fixed, 'keys' => finished steps, 'n' => how many (0-4)]. */
function mend_look(int $uid, array $loc, array $p): array
{
    if ($p['kind'] === 'great') $n = mend_state($uid, (int)$loc['id'])['done'];
    else $keys = mend_done($uid, $loc, $p);
    $n ??= count($keys);
    return ['look' => $n === 0 ? 'ruin' : ($n === 1 || ($p['kind'] === 'great' && $n < 4) ? 'work' : 'fixed'), 'keys' => $keys ?? [], 'n' => $n];
}

/** ['src' => file, 'cls' => classes, 'dress' => rows for hub_dress_svg(), 'box' => the house: x0, y0, x1, y1] of a mend place as it is now. */
function mend_scene(int $uid, array $loc, array $p): array
{
    require_once __DIR__ . '/here_view.php';
    require_once __DIR__ . '/stop_art.php';
    $l = mend_look($uid, $loc, $p);
    $home = in_array('home', $l['keys'], true);
    $own = mend_own_pic($loc);
    if ($p['kind'] !== 'village' && $own !== '') {
        $box = array_values(MEND_OWN_SPOTS[slugify((string)$loc['name'])])[0];
        if ($l['n'] >= $p['steps'] && is_file(APP_ROOT . '/' . ($new = str_replace('.png', '-fixed.png', $own)))) $own = $new;   // the galleon, afloat again
        return ['src' => $own, 'cls' => 'mp-own mp-' . $p['kind'] . ' mp-n' . ($p['kind'] === 'great' ? $l['n'] : $l['n'] * 2) . ' here-' . $p['code'], 'dress' => $l['n'] >= $p['steps'] ? mend_lights($box, false) : [], 'box' => $box];
    }
    $kind = here_kind($loc);
    [$key, $L] = here_layout_find(here_layouts_all(), $kind, (string)($loc['landscape'] ?? ''), (string)$loc['slug'], here_layout_ctx($loc, $kind)) ?: ['generic', []];
    $file = stop_art_scene($key, $l['look']);
    $box = [20, 60, 170, 180];
    foreach ($L['spots'] ?? [] as $s) if (($s['k'] ?? '') === 'do' && isset($s['box'])) { $box = array_map('intval', array_values($s['box'])); break; }
    $dress = [];
    if (in_array('stock', $l['keys'], true)) $dress = mend_crates($box, (string)($loc['landscape'] ?? ''));
    if ($home) $dress = array_merge($dress, mend_lights($box, true));
    return ['src' => 'assets/img/scenes/' . $file, 'cls' => 'sart-' . $l['look'] . ($l['look'] !== 'fixed' && !stop_art_is_twin($file, $l['look']) ? ' mp-filter' : '') . ($home ? ' mp-home' : '') . ' here-' . $p['code'], 'dress' => $dress, 'box' => $box];
}

/** Crates and sacks along the foot of the house. */
function mend_crates(array $box, string $landscape): array
{
    $f = stop_art_dress_file('stocked', $landscape);
    if ($f === '') return [];
    [$w, $h] = @getimagesize(APP_ROOT . '/' . $f) ?: [31, 15];
    $out = [];
    foreach ([$box[0] + 4, (int)(($box[0] + $box[2] - $w) / 2), $box[2] - $w] as $i => $x) $out[] = ['k' => 'mend-crate-' . $i, 'src' => url($f), 'x' => max(4, $x), 'y' => min(262, $box[3] + ($i === 1 ? 6 : 0)) - $h, 'w' => $w, 'h' => $h];
    return $out;
}

/** Light: a glow at the windows and, for a village, a string of flags and lamps across the street. */
function mend_lights(array $box, bool $street): array
{
    [$x0, $y0, $x1, $y1] = $box;
    $cx = intdiv($x0 + $x1, 2); $cy = (int)($y0 + ($y1 - $y0) * .62);
    $gid = 'mglow' . dechex(random_int(0, 0xffffff));   // several pictures share a page
    $s = '<g class="mlit"><ellipse class="mglow" cx="' . $cx . '" cy="' . $cy . '" rx="' . (int)(($x1 - $x0) * .72) . '" ry="' . (int)(($y1 - $y0) * .62) . '" fill="url(#' . $gid . ')"/><ellipse class="mglow" cx="' . $cx . '" cy="' . min(262, $y1 + 8) . '" rx="' . (int)(($x1 - $x0) * .8) . '" ry="22" fill="url(#' . $gid . ')"/>';
    if ($street) {
        $col = ['#d9482b', '#f2c14e', '#3f8f6b', '#e8a317', '#4e7fb0', '#f2e4c0'];
        $cord = $flags = $lamps = '';
        for ($i = 0; $i <= 32; $i++) {   // two swags of 206 px between the street's posts
            $t = ($i % 16) / 16; $x = 34 + $i * 412 / 32; $y = 30 + 88 * $t * (1 - $t);
            $cord .= ($i ? ' L' : 'M') . round($x, 1) . ' ' . round($y, 1);
            if ($i % 4 === 2) $lamps .= '<circle class="mbulb-g" cx="' . round($x) . '" cy="' . round($y + 7) . '" r="16" fill="url(#' . $gid . ')"/><rect class="mbulb b' . ($i % 3) . '" x="' . (round($x) - 3) . '" y="' . round($y + 2) . '" width="6" height="8"/>';
            elseif ($i % 4) $flags .= '<path d="M' . (round($x) - 5) . ' ' . round($y) . ' h10 l-5 11 z" fill="' . $col[$i % 6] . '"/>';
        }
        $s .= '<path class="mcord" d="' . $cord . '"/><g class="mflags">' . $flags . '</g>' . $lamps;
    }
    return [['k' => 'mend-light', 'svg' => '<defs><radialGradient id="' . $gid . '"><stop offset="0" stop-color="#ffd87a" stop-opacity=".95"/><stop offset=".5" stop-color="#ffb347" stop-opacity=".5"/><stop offset="1" stop-color="#ff9a2e" stop-opacity="0"/></radialGradient></defs>' . $s . '</g>']];
}

/** The picture alone, as big as its box. */
function mend_pic_svg(int $uid, array $loc, array $p, string $cls = ''): string
{
    $s = mend_scene($uid, $loc, $p);
    $mid = ($s['box'][0] + $s['box'][2]) / 2;
    $side = $mid < 190 ? 'xMin' : 'xMid';   // a narrow box keeps the house, not the middle of the road
    return '<svg class="mpic ' . e(trim($s['cls'] . ' ' . $cls)) . '" viewBox="0 0 480 270" preserveAspectRatio="' . $side . 'YMid slice" aria-hidden="true"><image class="pix back" href="' . e(url($s['src'])) . '" width="480" height="270" image-rendering="pixelated"/>' . hub_dress_svg($s['dress']) . '</svg>';
}

/** Where the change is, in % of the picture: [x, y]. */
function mend_focus(int $uid, array $loc, array $p, string $key): array
{
    $b = mend_scene($uid, $loc, $p)['box'];
    $y = ['clear' => .5, 'build' => .4, 'stock' => .98, 'home' => .8, 'lamp' => .25][$key] ?? .5;
    return [round(($b[0] + $b[2]) / 9.6, 1), round(($b[1] + ($b[3] - $b[1]) * $y) / 2.7, 1)];
}

// ======================= Small parts =======================

/** One lantern: on, now or off. */
function mend_lantern(string $state): string
{
    return '<svg class="mlan is-' . $state . '" viewBox="0 0 24 30" width="24" height="30" aria-hidden="true"><circle class="ml-glow" cx="12" cy="17" r="12"/><path class="ml-iron" d="M9 3h6v2h2v2h3v3H4V7h3V5h2zM5 24h14v3H5zM5 10h2v14H5zM17 10h2v14h-2z"/><path class="ml-glass" d="M7 10h10v14H7z"/><path class="ml-fire" d="M11 13h2v2h1v2h1v4h-1v1h-4v-1H9v-4h1v-2h1z"/></svg>';
}

/** The steps as lanterns with a word under each. */
function mend_lanterns(array $m, array $p): string
{
    $done = $p['kind'] === 'great' ? $m['done'] : null;
    $words = $p['kind'] === 'great' ? [1 => '1', 2 => '2', 3 => '3', 4 => '4'] : array_slice(MEND_WORD, 0, $p['steps']);
    $h = '';
    foreach ($words as $k => $w) {
        $open = in_array($k, $m['open'], true) || ($done !== null && !$m['finished'] && $m['open'] && $k === $done + 1);
        $on = $done !== null ? $k <= $done : ($m['finished'] || (!$open && in_array($k, $m['keys'] ?? [], true)));
        $h .= '<li class="' . ($on ? 'on' : ($open ? 'now' : 'off')) . '">' . mend_lantern($on ? 'on' : ($open ? 'now' : 'off')) . '<span>' . e($w) . '</span></li>';
    }
    $say = $m['finished'] ? 'All ' . $m['of'] . ' steps done' : 'Step ' . ($m['done'] + 1) . ' of ' . $m['of'];
    return '<div class="mlans"><ol aria-label="' . e($say) . '">' . $h . '</ol><b class="mstep">' . e($say) . '</b></div>';
}

/** mend_state() with the finished steps by name. */
function mend_view_state(int $uid, array $loc, array $p): array
{
    return mend_state($uid, (int)$loc['id']) + ['keys' => $p['kind'] === 'great' ? [] : mend_done($uid, $loc, $p)];
}

/** The region's ring: how much of it is mended. */
function mend_ring(int $pct, string $cls = ''): string
{
    return '<svg class="mring ' . $cls . '" viewBox="0 0 48 48" role="img" aria-label="' . $pct . '% mended"><circle class="mr-bg" cx="24" cy="24" r="19"/><circle class="mr-fg" cx="24" cy="24" r="19" pathLength="100" stroke-dasharray="' . $pct . ' 100" transform="rotate(-90 24 24)"/><text x="24" y="28.5" text-anchor="middle">' . $pct . '%</text></svg>';
}

/** The ring, the region's name and what comes next. */
function mend_ring_row(int $uid, string $code): string
{
    $pct = mend_region_pct($uid, $code);
    $next = '';
    foreach (MEND_BEAT_WORD as $at => $w) if ($pct < $at) { $next = 'At ' . $at . '%: ' . $w; break; }
    if (mend_lamp_lit($uid, $code)) $next = $pct >= 100 ? 'All mended. The lamp is lit' : 'The lamp is lit';
    return '<div class="mregion">' . mend_ring($pct) . '<p><b>' . e(ucfirst(mend_region_name($code))) . '</b><span>' . e($next) . '</span></p></div>';
}

/** ['name', 'img' => html, 'line'] of the one who speaks for the place. */
function mend_speaker(int $uid, array $loc, array $p, array $m): array
{
    require_once __DIR__ . '/repair_leads.php';
    require_once __DIR__ . '/friends.php';
    $folk = $p['kind'] === 'village' ? (stop_folk_of($loc)[0] ?? null) : null;
    if ($folk) {
        $art = stop_folk_art($folk, 'portrait');
        $img = $art !== '' ? '<img class="pix" src="' . e(url($art)) . '" alt="" width="80" height="100">' : '<span class="mface-e">' . npc_icon((string)$folk['species']) . '</span>';
        return ['name' => (string)$folk['name'], 'img' => $img, 'line' => mend_line($uid, $loc, $folk, $m)];
    }
    $npc = q_one('SELECT * FROM npcs WHERE slug = ?', [R5_LEAD[$p['code']]]);
    $text = $p['kind'] !== 'great' ? '' : (string)($m['next']['text'] ?? ($m['finished'] ? 'The lamp is lit, and it’s staying lit. Go on, have a look at it.' : ''));
    if ($text === '') {
        $beat = $m['finished'] ? 4 : ($m['done'] > 0 ? 3 : 1);
        $text = str_replace(['{need}', '{place}'], ['a pair of hands', (string)$loc['name']], lead_beat_text($p['code'], $p['kind'] === 'great' ? R5_LEAD[$p['code']] : '*', 'haven', $beat));
    }
    return ['name' => (string)($npc['name'] ?? ''), 'img' => $npc ? npc_portrait($npc) : '', 'line' => $text];
}

/** "2 Birch Logs", "1 Kale", "3 Meadowsweet": only a thing that can be counted gets its s. */
function mend_count_name(int $n, string $name): string
{
    return $n . ' ' . $name . ($n > 1 && preg_match('/(Log|Nodule|Plank|Stone|Branch|Shell|Egg|Feather|Acorn|Seed|Rope|Brick|Cone|Nail|Tile|Pumpkin|Beetroot|Carrot|Onion)$/i', $name, $m) ? (strcasecmp($m[1], 'Branch') === 0 ? 'es' : 's') : '');
}

/** What the mender says now: their own lines before and after, and one about the work while it is going on. */
function mend_line(int $uid, array $loc, array $folk, array $m): string
{
    $h = mend_home($loc);
    if (in_array('home', $m['keys'], true)) return $h['after'];
    if ($m['open'] === ['clear'] || !$m['open']) return $h['before'];
    $build = $m['steps']['build'] ?? null;
    $state = $build ? ($build['ready'] ? 'paid' : 'held') : 'done';
    $rows = array_values(array_filter(lead_stop_lines(), fn(array $r): bool => $r[0] === $state && in_array($r[1], ['any', (string)$folk['personality']], true)));
    if (!$rows) return $h['before'];
    $lack = array_map(fn(array $n): string => mend_count_name($n[1] - $n[2], mend_need_name($n[0])), array_filter($build['needs'] ?? [], fn(array $n): bool => $n[2] < $n[1]));
    return strtr(ucfirst($rows[crc32($loc['slug'] . '|' . $m['done']) % count($rows)][2]), ['{place}' => (string)$loc['name'], '{item}' => $lack ? implode(' and ', $lack) : 'the Petals', '{folk}' => (string)$folk['name']]);
}

function mend_say_html(array $who): string
{
    return $who['line'] === '' ? '' : '<div class="msay"><span class="mface">' . $who['img'] . '</span><p><b>' . e($who['name']) . '</b>' . e($who['line']) . '</p></div>';
}

/** A picture for a thing that opens: [kind, ref, line]. */
function mend_unlock_pic(string $kind, string $ref): string
{
    require_once __DIR__ . '/items.php';
    $slug = str_contains($ref, ':') ? (string)substr($ref, strrpos($ref, ':') + 1) : $ref;
    if ($kind === 'crop' && ($i = q_one('SELECT i.* FROM plants p JOIN items i ON i.id = p.produce_item_id WHERE p.slug = ? OR i.slug = ? LIMIT 1', [$slug, $slug]))) return item_icon($i, 'md');
    if ($kind === 'pal') {
        require_once __DIR__ . '/puzzle_pals.php';
        if (($a = ppal_art_url($slug)) !== '') return '<img class="pix" src="' . e($a) . '" alt="" width="40" height="40">';
    }
    if ($slug !== '' && ($i = q_one('SELECT * FROM items WHERE slug = ?', [$slug]))) return item_icon($i, 'md');
    $ico = ['crop' => 'ico-leaf', 'shop' => 'ico-coin', 'road' => 'ico-boot', 'travel' => 'ico-compass', 'way' => 'ico-map-pin', 'page' => 'ico-scroll'][$kind] ?? '';
    if ($ico !== '' && is_file(APP_ROOT . '/assets/img/ico/' . $ico . '.png')) return '<img class="pix" src="' . e(url('assets/img/ico/' . $ico . '.png')) . '" alt="" width="32" height="32">';
    return '<span class="mu-e">' . (['shop' => '🏪', 'road' => '🛣️', 'travel' => '🧭', 'piece' => '🧩', 'pal' => '🐾', 'folk' => '🙂', 'recipe' => '🍲', 'bed' => '🛏️', 'page' => '📜', 'perk' => '✨', 'power' => '🏮', 'way' => '🪧', 'seed' => '🌱'][$kind] ?? '✨') . '</span>';
}

/** A form of the sheet. */
function mend_form(int $lid, string $act, string $inner, int $opt = 0, string $cls = ''): string
{
    return '<form method="post" action="' . e(url('here.php')) . '" class="msform ' . $cls . '">' . csrf_field() . '<input type="hidden" name="mend_act" value="' . $act . '"><input type="hidden" name="lid" value="' . $lid . '">'
        . ($opt ? '<input type="hidden" name="opt" value="' . $opt . '">' : '') . $inner . '</form>';
}

/** Where a creature (its row) walks in a region: ["Acornby way", the place's id], or ["forest roads", 0]. */
function mend_creature_way(int $uid, array $c, string $code): array
{
    $lands = array_map('trim', explode(',', (string)$c['landscapes']));
    $at = [];
    foreach (q("SELECT l.* FROM locations l JOIN regions g ON g.id = l.region_id WHERE g.code = ? AND l.kind IN ('village', 'haven')", [$code])->fetchAll() as $l) {
        $d = (int)$c['level'] - rw_place_level((int)$l['id']);   // pick_creature_region(): at the most 6 below the road and 2 above it, and the nearer the more often
        if ($d < -6 || $d > 2 || (!in_array('any', $lands, true) && !in_array((string)$l['landscape'], $lands, true))) continue;
        $at[] = [place_known($uid, $l) ? 0 : 1, abs($d), (string)$l['name'], (int)$l['id']];
    }
    sort($at);
    return $at ? [$at[0][2] . ' way', $at[0][3]] : [($lands[0] === 'any' ? 'any road' : str_replace('_', ' ', $lands[0]) . ' roads'), 0];
}

/**
 * Who drops this thing and where they walk: "Beaver Foreman, Acornby way"; '' when no creature of an open region does. Of several the one nearest
 * to the gnome's own level; the place is one of its region whose roads suit it, a place already known first.
 */
function mend_drop_line(int $uid, string $slug): string
{
    static $c = [];
    if (isset($c[$slug])) return $c[$slug];
    $id = item_id_by_slug($slug);
    if (!$id) return $c[$slug] = '';
    require_once __DIR__ . '/pfdeck.php';
    $lv = (int)q_val('SELECT level FROM users WHERE id = ?', [$uid]);
    $best = null;
    foreach (q("SELECT c.name, c.slug, c.level, c.landscapes FROM creature_drops d JOIN creatures c ON c.id = d.creature_id WHERE d.item_id = ? AND c.active = 1 AND c.size <> 'boss' ORDER BY c.level", [$id])->fetchAll() as $r) {
        $code = (string)(pfd_roster()[$r['slug']]['region'] ?? '');
        if (!in_array($code, R5, true) || !mend_region_open($uid, $code)) continue;
        if (!$best || abs((int)$r['level'] - $lv) < abs((int)$best['level'] - $lv)) $best = $r + ['code' => $code];
    }
    if (!$best) return $c[$slug] = '';
    return $c[$slug] = $best['name'] . ', ' . mend_creature_way($uid, $best, $best['code'])[0];
}

/**
 * How this gnome gets a thing that is grown or gathered: ['line' => "On the walk to Acornby, with a hatchet", 'go' => [page, button]], or null for all else.
 * A seed or a tool that is missing comes first.
 */
function mend_way_to(int $uid, string $slug): ?array
{
    static $c = [];
    if (array_key_exists($slug, $c)) return $c[$slug];
    require_once __DIR__ . '/tools.php';
    require_once __DIR__ . '/gathering.php';
    $id = item_id_by_slug($slug);
    $twigg = fn(string $what, string $want = ''): array => ['shop.php?id=' . (int)q_val("SELECT id FROM shops WHERE slug = 'twigg-s-seed-emporium'") . ($want !== '' ? '&want=' . $want : ''), $what];
    if ($p = q_one('SELECT id, slug, seed_item_id FROM plants WHERE produce_item_id = ? LIMIT 1', [$id])) {
        $beds = (int)q_val('SELECT COUNT(*) FROM plot_tiles t JOIN plots g ON g.id = t.plot_id WHERE g.user_id = ? AND t.plant_id = ?', [$uid, $p['id']]);
        $seeds = (int)q_val('SELECT qty FROM user_items WHERE user_id = ? AND item_id = ?', [$uid, $p['seed_item_id']]);
        $garden = ['garden.php', 'To the garden'];
        if ($beds) return $c[$slug] = ['line' => 'Growing in ' . $beds . ($beds === 1 ? ' bed' : ' beds'), 'go' => $garden];
        if ($seeds) return $c[$slug] = ['line' => 'Grow it. You have ' . $seeds . ($seeds === 1 ? ' seed' : ' seeds'), 'go' => $garden];
        require_once __DIR__ . '/crops5.php';
        $plant = (string)$p['slug'];
        if (!crop5_open($uid, $plant)) return $c[$slug] = ['line' => 'No seed yet. ' . crop5_unlock_line($plant), 'go' => ['mending.php', 'See what to mend']];
        $st = q_one("SELECT t.shop_id, t.current_price, i.slug FROM shop_stock t JOIN shops s ON s.id = t.shop_id JOIN items i ON i.id = t.item_id WHERE s.slug = 'twigg-s-seed-emporium' AND t.item_id = ?", [$p['seed_item_id']]);
        if (!$st) return $c[$slug] = ['line' => 'No shop has the seed. It turns up on the road', 'go' => $garden];
        require_once __DIR__ . '/world.php';
        $n = (int)(plant5($plant)['sleeps'] ?? 0);
        $say = array_filter([$st['current_price'] > 0 ? shop_price(q_one('SELECT * FROM users WHERE id = ?', [$uid]), (int)$st['current_price'], (int)$st['shop_id'], (int)$p['seed_item_id']) . ' Petals' : '', $n ? $n . ($n === 1 ? ' sleep' : ' sleeps') . ' to grow' : '']);
        return $c[$slug] = ['line' => 'Seed at Twigg’s' . ($say ? ': ' . implode(', ', $say) : ''), 'go' => $twigg('To Twigg’s for seeds', (string)$st['slug']), 'buy' => true];
    }
    if (!$g = q_one('SELECT tool, landscapes, rarity FROM gatherables WHERE item_id = ? AND active = 1', [$id])) {
        $c[$slug] = null;
        $best = 999;   // of the ways to make it, the one with least to fetch, what is found on a walk near here first
        foreach (q("SELECT * FROM recipes WHERE output_item_id = ? AND category <> 'cooking'", [$id])->fetchAll() as $r) {
            $cost = 0; $t = $lack = []; $go = null;
            foreach ((array)json_decode((string)$r['ingredients'], true) as $in => $n) {
                $t[] = mend_count_name((int)$n, repair_item_name((string)$in));
                $miss = (int)$n - (int)q_val('SELECT qty FROM user_items WHERE user_id = ? AND item_id = ?', [$uid, item_id_by_slug((string)$in)]);
                if ($miss < 1) continue;
                $way = mend_way_to($uid, (string)$in);
                $cost += $miss * (str_starts_with((string)($way['line'] ?? ''), 'On the walk') ? 1 : 3);
                $lack[] = (string)$in; $go ??= $way;
            }
            if (!$t || $cost >= $best) continue;
            $best = $cost;
            $c[$slug] = ['line' => ((int)$r['output_qty'] > 1 ? 'Make ' . (int)$r['output_qty'] . ' from ' : 'Make it from ') . implode(' and ', $t) . ($go ? '. ' . $go['line'] : ''), 'lack' => $lack,
                'go' => $go['go'] ?? ['workshop.php?o=' . rawurlencode((string)$r['category']), 'To the workshop']];
        }
        if (!$c[$slug] && q_val("SELECT 1 FROM shop_stock st JOIN shops s ON s.id = st.shop_id WHERE s.slug = 'twigg-s-seed-emporium' AND st.item_id = ?", [$id])) $c[$slug] = ['line' => 'Twigg sells it', 'go' => $twigg('To Twigg’s', $slug)];
        return $c[$slug];
    }
    $need = GATHER_RARITY[$g['rarity']][0] ?? 1;
    $name = (string)(array_values(array_filter(TOOL_ITEMS, fn(array $i): bool => $i[0] === $g['tool'] && $i[1] === $need))[0][2] ?? 'better tool');
    if (tool_tier($uid, (string)$g['tool']) < $need) return $c[$slug] = ['line' => 'Needs ' . an($name) . ' from Twigg', 'go' => $twigg('To Twigg’s for ' . an($name), (string)q_val('SELECT slug FROM items WHERE name = ?', [$name]))];
    $to = mend_trail_to($uid, array_map('trim', explode(',', (string)$g['landscapes'])));
    return $c[$slug] = $to ? ['line' => 'On the walk to ' . mend_the($to[1]), 'go' => ['world.php?go=' . $to[0], 'Set off to ' . mend_the($to[1])]] : null;
}

/** The needs, each with what is in the satchel and where to get it: where it grows, and who drops it. */
function mend_needs_html(array $needs, int $uid = 0): string
{
    require_once __DIR__ . '/items.php';
    $h = '';
    foreach ($needs as [$slug, $n, $have, $where]) {
        $it = q_one('SELECT * FROM items WHERE slug = ?', [$slug]);
        $ok = $have >= $n;
        if (!$ok && $uid && $it && ($way = mend_way_to($uid, (string)$slug))) $where = $way['line'] . (str_contains($where, ', or any') ? ', or any crop of its family' : '');
        $h .= '<li class="' . ($ok ? 'ok' : 'short') . '"><span class="mn-i">' . ($it ? item_icon($it, 'md') : '<span class="mu-e">' . (['meal' => '🍲', 'built' => '🧱', 'deco' => '🪴'][$slug] ?? '✨') . '</span>') . '</span>'
            . '<span class="mn-t"><b>' . e($it ? (string)$it['name'] : ucfirst(mend_need_name($slug))) . '</b><small>' . ($ok ? 'In your satchel' : e(ucfirst($where)) . ($uid && $it && ($by = mend_drop_line($uid, $slug)) !== '' ? '<br>Or ' . e($by) : '')) . '</small></span>'
            . '<b class="mn-n">' . ($ok ? '✔ ' : '') . min($have, 999) . '/' . $n . '</b></li>';
    }
    return $h === '' ? '' : '<ul class="mneeds">' . $h . '</ul>';
}

// ======================= The sheet =======================

/** The sheet's inside: the picture on the left, everything to do on the right. */
function mend_sheet_html(array $u, array $loc): string
{
    $p = mend_place($loc);
    if (!$p) return '';
    $uid = (int)$u['id'];
    $m = mend_view_state($uid, $loc, $p);
    $h = '<div class="ms-pic">' . mend_pic_svg($uid, $loc, $p) . '<div class="ms-plank"><b>' . e((string)$loc['name']) . '</b></div></div>'
        . '<div class="ms-panel"><header class="ms-head">' . mend_lanterns($m, $p) . '<button type="button" class="ms-x" data-mend-close aria-label="Close">✕</button></header>';
    $say = mend_say_html(mend_speaker($uid, $loc, $p, $m));
    if (!$m['steps']) return $h . '<div class="ms-step"><div class="ms-body">' . $say . '<p class="mnote">' . e($m['finished'] ? $loc['name'] . ' is mended, for good.' : $m['why']) . '</p>' . mend_ring_row($uid, $p['code']) . '</div>'
        . '<div class="ms-foot"><a class="mbtn mbtn--road" href="' . e(url('mending.php')) . '"><span>What else needs mending</span></a></div></div></div>';
    $many = count($m['steps']) > 1;
    $sel = $many ? (string)$m['next']['key'] : '';
    if ($many && isset($m['steps']['home']) && (int)$u['location_id'] !== (int)$loc['id']) $sel = 'home';   // seen from where somebody waits
    if ($many) {
        $h .= '<div class="ms-tabs" role="tablist">';
        foreach ($m['steps'] as $k => $s) $h .= '<button type="button" role="tab" class="ms-tab" data-mtab="' . $k . '" aria-selected="' . ($k === $sel ? 'true' : 'false') . '">' . e($k === 'home' ? $s['title'] : MEND_VERB[$k]) . '</button>';
        $h .= '</div>';
    }
    foreach ($m['steps'] as $k => $s) {
        [$body, $foot] = isset($s['stage']) ? mend_sheet_great($u, $loc, $s) : ($k === 'home' ? mend_sheet_home($u, $loc, $s) : ($k === 'stock' ? mend_sheet_stock($u, $loc, $s) : mend_sheet_work($u, $loc, $p, $s)));
        $opens = mend_opens_html($s['opens']);
        $h .= '<section class="ms-step" data-mstep="' . $k . '"' . ($many && $k !== $sel ? ' hidden' : '') . '><div class="ms-body">' . ($k === 'home' || isset($s['stage']) ? '' : $say) . $body . $opens . '</div><div class="ms-foot">' . $foot . '</div></section>';
    }
    return $h . '</div>';
}

const MEND_TIRED = 'That is all the heavy work a gnome can do in one day. Well done.';
/** What a step opens: things in a row, or (a lamp) whole sentences. */
function mend_opens_html(array $opens): string
{
    if (!$opens) return '';
    return '<p class="mopens"><b>' . (str_ends_with($opens[0], '.') ? 'Then' : 'Opens') . '</b> ' . e(str_replace('., ', '. ', implode(', ', $opens))) . '</p>';
}

/** The main button and, under it, why not (when it is closed). */
function mend_btn(string $label, string $cost, string $why = ''): string
{
    if ($why === MEND_TIRED) return '<p class="ms-why">' . e($label) . ': tomorrow. ' . e($why) . '</p><a class="mbtn mbtn--road" href="' . e(url('gnome.php?tab=today')) . '"><span>Call it a day</span></a>';
    return ($why !== '' ? '<p class="ms-why">' . e($why) . '</p>' : '') . '<button class="mbtn" data-mend-go' . ($why !== '' ? ' disabled' : '') . '><span>' . e($label) . '</span>' . ($cost !== '' ? '<small>' . $cost . '</small>' : '') . '</button>';
}

/** [cost text, why it can not be done now] of a work block. */
function mend_block_cost(array $u, int $energy): array
{
    $cost = game_energy_cost($u, $energy); $left = mend_blocks_left((int)$u['id']);
    $why = $left < 1 ? MEND_TIRED : ((int)$u['energy'] < $cost ? 'This takes ⚡' . $cost . ' and you have ⚡' . (int)$u['energy'] . '. Eat something, or sleep.' : '');
    return ['⚡' . $cost . ' · 🕐' . (MEND_MINUTES / 60) . ' h', $why];
}

/** No more heavy work today, or too tired for it: why, and the way to a bed. '' while the gnome can work. */
function mend_bed_btn(array $u, int $energy): string
{
    [, $why] = mend_block_cost($u, $energy);
    return $why === '' ? '' : '<p class="ms-why">' . e($why) . '</p><a class="mbtn" href="' . e(url('gnome.php?thing=bed#hp-bed')) . '"><span>Find a bed</span></a>';
}

/** A place's name inside a sentence: "the Lighthouse", for the two Great Repairs with a long name and no "The". */
function mend_the(string $name): string
{
    return ['Lighthouse of the Lost Lantern' => 'the Lighthouse', 'Sunken Gnome Galleon' => 'the Sunken Galleon'][$name] ?? (string)preg_replace('/^The /', 'the ', $name);
}

/** The way to a place, from anywhere: its card on the map. */
function mend_walk_btn(int $lid, string $name): string
{
    require_once __DIR__ . '/destination.php';
    if (($u = current_user()) && ($l = q_one('SELECT * FROM locations WHERE id = ?', [$lid])) && ($go = mend_go_btn($u, $l)) !== '') return $go;   // one tap and off
    return '<a class="mbtn mbtn--road" href="' . e(url('world.php?go=' . $lid)) . '"><span>Walk to ' . e(mend_the($name)) . '</span></a>';
}

/** A crop that is missing, with no seed of it in the satchel and none in the ground: [link, words] to Twigg's shelf with it, ringed. */
function mend_seed_btn(int $uid, string $slug): ?array
{
    $way = mend_way_to($uid, $slug);
    return empty($way['buy']) ? null : [url($way['go'][0]), $way['go'][1]];
}

/** A find of the wild that is missing: [link, words] to the Gather page, which is set to seek it; it is found here, or the page says where. A tool that is missing comes first. */
function mend_seek_btn(int $uid, string $slug): ?array
{
    require_once __DIR__ . '/seek.php';
    $g = seek_catalog($uid)[$slug] ?? null;
    if (!$g) return null;
    if (!seek_tool_check($uid, $g)[0]) return [url('world.php?tab=gather&seek=' . $slug), 'See what it takes'];
    $land = (string)(player_node(q_one('SELECT * FROM users WHERE id = ?', [$uid]))['landscape'] ?? '') ?: 'grassland';
    $here = in_array('any', $g['lands'], true) || in_array($land, $g['lands'], true);
    return [url('world.php?tab=gather&seek=' . $slug), $here ? 'Gather ' . lcfirst((string)$g['name']) . ' here' : 'See where it grows'];
}

/** The Gather page while something is sought that is found right here: what for, how many, and the one button that goes on. $g = a seek_catalog() row. */
function mend_seek_row(array $u, array $node, array $g): string
{
    $uid = (int)$u['id'];
    $have = (int)q_val('SELECT qty FROM user_items WHERE user_id = ? AND item_id = ?', [$uid, (int)$g['item_id']]);
    $need = 0;
    foreach (mend_state($uid, (int)$node['id'])['steps'] as $s) foreach ($s['needs'] as $n) if ($n[0] === $g['slug']) $need = max($need, (int)$n[1]);
    $img = gather_item_img(gather_art_path((int)$g['item_id'], (string)$g['slug']), 40, 'aimg aimg-md');
    $say = '<b>' . e((string)$g['name']) . ($need ? ' ' . min($have, $need) . '/' . $need : '') . '</b> ' . ($need && $have >= $need ? 'That is all ' . e((string)$node['name']) . ' asked for.' : ($need ? 'For ' . e((string)$node['name']) . '. It is found right here.' : 'It is found right here. You have ' . $have . '.'));
    if ($need && $have >= $need) $btn = '<a class="btn" href="' . e(url('here.php?mend=1')) . '">Back to mending</a>';
    elseif (!seek_tool_check($uid, $g)[0]) $btn = '<span class="muted">' . e(seek_tool_check($uid, $g)[1]) . '</span>';
    else $btn = '<button class="btn" type="submit" form="gx-gather-form" name="tool" value="' . e((string)$g['tool']) . '">Look for it <small>⚡' . game_action_energy('gather', game_here_code($uid), tool_tier($uid, (string)$g['tool'])) . '</small></button>';
    return '<div class="seekrow">' . $img . '<p>' . $say . '</p>' . $btn . '<a class="seekx" href="' . e(url('world.php?tab=gather&seek=off')) . '" aria-label="Stop looking for it">✖</a></div>';
}

/** Something is missing: the button that goes and gets it ($needs = rows of a step), with what the step itself costs above it. */
function mend_get_btn(int $uid, array $needs, string $why): string
{
    require_once __DIR__ . '/here_schema.php';
    $go = null;
    foreach ($needs as [$slug, $n, $have, $where]) {
        if ($have >= $n) continue;
        $way = match (true) {
            !str_starts_with($where, 'lying about') && ($b = mend_seek_btn($uid, (string)$slug)) !== null && str_starts_with($b[1], 'Gather ') => $b,
            !str_starts_with($where, 'lying about') && ($b = mend_way_to($uid, (string)$slug)) !== null => [url($b['go'][0]), $b['go'][1]],
            str_starts_with($where, 'grow') => [url('garden.php'), 'To the garden'],
            str_starts_with($where, 'cook') => [craft_url('cooking'), 'To the kitchen'],
            str_starts_with($where, 'craft') => [url('workshop.php'), 'To the workshop'],
            str_starts_with($where, 'look in') => [url('world.php?tab=markets'), 'To the shops'],
            default => mend_seek_btn($uid, (string)$slug) ?? [url('here.php?o=routes'), 'Set off to find it'],
        };
        $go ??= $way;
        if (str_starts_with($way[1], 'Gather ')) { $go = $way; break; }   // what grows at their feet comes first
    }
    $go ??= ['here.php?o=routes', 'Go and look for it'];
    return ($why !== '' ? '<p class="ms-why">' . $why . '</p>' : '') . '<a class="mbtn mbtn--road" href="' . e($go[0]) . '"' . (str_contains($go[0], 'o=routes') ? ' data-mend-routes' : '') . '><span>' . e($go[1]) . '</span></a>';
}

/** What is special about this step: who or what is in the way, and the region's rule. */
function mend_kind_note(array $s): string
{
    $l = array_values(array_filter(array_merge([(string)$s['line'], (string)($s['note'] ?? '')], $s['notes'])));
    return $l ? '<p class="mnote mkind">' . e(implode(' ', $l)) . '</p>' : '';
}

/** Ways to go about it, side by side; a single one is a plain row. $sure = nothing can go wrong, $first = the first one is no throw. */
function mend_ways_html(array $ways, int $best, bool $sure = false, bool $first = false): string
{
    if (count($ways) === 1 && $first) return '';   // the button says it
    $h = '';
    foreach ($ways as $i => [$stat, $label, $pct, $extra]) {
        $st = GNOME_STATS[$stat] ?? [$stat, '🎲'];
        $plain = $sure || ($first && $i === 0);
        $h .= '<label class="mway"><input type="radio" class="vh" name="opt" value="' . $i . '"' . ($i === $best ? ' checked' : '') . '><span class="mway-i" aria-hidden="true">' . e((string)$st[1]) . '</span><span class="mway-t"><b>' . e($label) . '</b></span>'
            . ($plain ? ($first && $i === 0 ? '<small>No luck needed</small>' : '') : '<small>' . e((string)$st[0]) . ' <b class="mway-p">' . $pct . '%</b></small>') . ($extra !== '' ? '<small class="mway-x">' . e($extra) . '</small>' : '') . '</label>';
    }
    return '<div class="mways' . (count($ways) === 1 ? ' is-one' : (count($ways) === 4 ? ' is-four' : '')) . '" role="radiogroup" aria-label="How will you go about it?">' . $h . '</div>';
}

/** Clear and Build: what goes in, and three ways to go about it. */
function mend_sheet_work(array $u, array $loc, array $p, array $s): array
{
    $sure = $s['key'] === 'clear' && !q_val("SELECT 1 FROM stop_prog WHERE user_id = ? AND k = 'job:stage' AND n > 0 LIMIT 1", [(int)$u['id']]);   // the very first can not go wrong
    [$cost, $why] = mend_block_cost($u, $s['energy']);
    if ($s['petals'] > 0) $cost .= ' · ' . money($s['petals']);
    if (!$s['ready']) $why = (int)$u['coins'] < $s['petals'] && !array_filter($s['needs'], fn(array $n): bool => $n[2] < $n[1]) ? 'It costs ' . money($s['petals']) . '. You have ' . money((int)$u['coins']) . '.' : 'Some of it is still missing.';
    $best = 0;
    foreach ($s['ways'] as $i => $w) if ($w[2] > $s['ways'][$best][2]) $best = $i;
    $kind = $s['kind']['kind']; $state = $s['kind']['state'];
    $first = in_array($kind, ['calm', 'barrel'], true) && $state !== MEND_LOST;   // the first way is a fight, a puzzle, or the way they left open: no throw
    $body = '<h3 class="ms-t">' . e(stop_say($s['title'], $loc, null)) . '</h3>' . ($s['key'] === 'build' && !$s['needs'] && !$s['petals'] ? '<p class="mnote">Everything is here already. Wren paid.</p>' : '') . mend_kind_note($s) . mend_needs_html($s['needs'], (int)$u['id']) . ($s['ready'] ? mend_ways_html($s['ways'], $best, $sure, $first) : '');
    $form = 'mf-' . $s['key'];
    $short = (bool)array_filter($s['needs'], fn(array $n): bool => $n[2] < $n[1]);
    if ((int)$u['location_id'] !== (int)$loc['id']) return [$body, mend_walk_btn((int)$loc['id'], (string)$loc['name'])];
    $go = $kind === 'calm' && $state === 0 ? 'Face the ' . $s['kind']['foe']['name'] : MEND_VERB[$s['key']];
    if ($short) return [$body, mend_get_btn((int)$u['id'], $s['needs'], 'Then: ' . $cost)];
    if (($bed = mend_bed_btn($u, $s['energy'])) !== '' && $s['ready']) return ['<h3 class="ms-t">' . e(stop_say($s['title'], $loc, null)) . '</h3>' . mend_needs_html($s['needs'], (int)$u['id']), $bed];
    if (!$sure && !$first) $cost .= ' · ⚡' . MEND_MISS[rw_tier($p['code']) - 1] . ' more if it goes wrong';
    if (($left = mend_blocks_left((int)$u['id'])) < 3) $cost .= ' · ' . $left . ' left today';
    return [str_replace('name="opt"', 'name="opt" form="' . $form . '"', $body), str_replace('<form ', '<form id="' . $form . '" ', mend_form((int)$loc['id'], 'work', mend_btn($go, $cost, $why)))];
}

function mend_sheet_stock(array $u, array $loc, array $s): array
{
    $here = (int)$u['location_id'] === (int)$loc['id'];
    if (!$here) return [mend_kind_note($s) . mend_needs_html($s['needs'], (int)$u['id']), mend_walk_btn((int)$loc['id'], (string)$loc['name'])];
    if (!$s['ready']) return [mend_kind_note($s) . mend_needs_html($s['needs'], (int)$u['id']), mend_get_btn((int)$u['id'], $s['needs'], '')];
    return [mend_kind_note($s) . mend_needs_html($s['needs'], (int)$u['id']), mend_form((int)$loc['id'], 'bring', mend_btn('Hand it over', ''), 3)];
}

/** Bring them home: who, where they are, what they would like. */
function mend_sheet_home(array $u, array $loc, array $s): array
{
    $h = mend_home($loc); $lid = (int)$loc['id'];
    $at = $s['to'][0] ?? $lid; $there = (int)$u['location_id'] === $at;
    $first = explode(' ', $h['name'])[0];
    $body = '<div class="mlost' . ($there ? ' is-here' : '') . '"><span class="mface">' . mend_folk_pic($h['art'], $h['name']) . '</span><p><b>' . e($h['name']) . '</b>' . e(ucfirst(trim($h['who']))) . ($h['where'] !== '' ? '. ' . e(ucfirst($h['where'])) : '') . '.</p></div>'
        . mend_kind_note($s) . ($s['ways'] && !$s['ready'] ? '' : mend_needs_html($s['needs']));   // what they miss is at their own place, no creature has it; a game says it in its note
    if (isset($s['go'])) return [$body, '<a class="mbtn" href="' . e(url($s['go'][0])) . '"><span>' . e($s['go'][1]) . '</span></a>'];
    if ($s['needs'] && !$s['ready']) {
        if ((int)$u['location_id'] !== $lid) return [$body, ($there ? '<p class="ms-why">Not without that. ' . e($s['ways'] ? 'Play for it, or look about, in ' : 'It may still lie about in ') . e((string)$loc['name']) . '.</p>' : '') . mend_walk_btn($lid, (string)$loc['name'])];
        $tired = (int)$u['energy'] < game_energy_cost($u, MEND_SEARCH[0]);
        $look = fn(string $label, string $cls): string => mend_form($lid, 'search', str_replace('class="mbtn"', 'class="mbtn' . $cls . '"', mend_btn($label, '⚡' . game_energy_cost($u, MEND_SEARCH[0]) . ' · 🕐' . MEND_SEARCH[1] . ' min', $tired ? 'Too tired to look. Eat something, or sleep.' : '')));
        if ($s['ways']) {   // the place's own game, or the plain way round it
            $best = 0;
            foreach ($s['ways'] as $i => $w) if ($w[2] > $s['ways'][$best][2]) $best = $i;
            return [$body . str_replace('name="opt"', 'name="opt" form="mf-game"', mend_ways_html($s['ways'], $best)),
                '<div class="ms-two">' . str_replace('<form ', '<form id="mf-game" ', mend_form($lid, 'game', mend_btn('Play for ' . $first, '1 go a day'))) . $look('Look about', ' is-plain') . '</div>'];
        }
        if ($s['kind']['kind'] === 'supper') return [$body, '<div class="ms-two"><a class="mbtn" href="' . e(craft_url('cooking')) . '"><span>Cook something</span></a>' . $look('Look for leftovers', ' is-plain') . '</div>'];
        return [$body, $look('Look for it here', '')];
    }
    if (!$there) return [$body, mend_walk_btn($at, (string)($s['to'][2] ?? $loc['name']))];
    if ($s['kind']['kind'] === 'calm' && $s['kind']['state'] === 0) return [$body, mend_form($lid, 'bring', mend_btn('Face the ' . $s['kind']['foe']['name'], ''), 4)];
    return [$body, mend_form($lid, 'bring', mend_btn('Take ' . $first . ' home', ''), 4)];
}

/** A folk portrait by its file name, or a face. */
function mend_folk_pic(string $art, string $name): string
{
    $f = 'assets/img/folk/portrait/' . preg_replace('/[^a-z0-9-]/', '', $art) . '.png';
    return $art !== '' && is_file(APP_ROOT . '/' . $f) ? '<img class="pix" src="' . e(url($f)) . '" alt="' . e($name) . '" width="80" height="100">' : '<span class="mface-e">🙂</span>';
}

/** A stage of the Great Repair: its goods or its work, and the jar. */
function mend_sheet_great(array $u, array $loc, array $s): array
{
    $lid = (int)$loc['id'];
    [$in, $price] = $s['jar']; [$did, $of] = $s['blocks'];
    $left = $price - $in; $can = min($left, (int)$u['coins']);
    $body = '<h3 class="ms-t">' . e($s['title']) . '</h3><div class="mgreat"><div class="mg-goods">' . mend_needs_html($s['needs'], (int)$u['id']);
    if ($of) {
        $body .= '<ul class="mblocks" aria-label="' . $did . ' of ' . $of . ' work blocks done">';
        for ($i = 0; $i < $of; $i++) $body .= '<li class="' . ($i < $did ? 'on' : '') . '">🔨</li>';
        $body .= '</ul><p class="mnote">' . ($did >= $of ? 'The heavy work is done.' : $did . ' of ' . $of . ' goes of heavy work done.') . '</p>';
    }
    $body .= '</div><div class="mjar">' . mend_jar_svg($price > 0 ? $in / $price : 1) . '<p><b>' . number_format($in) . '</b> of ' . number_format($price) . '</p>';
    if ($left > 0) {
        $amounts = array_values(array_unique(array_filter([min($can, max(10, (int)(round($price / 80) * 10))), min($can, max(20, (int)(round($price / 20) * 10))), $can])));
        $btn = '';
        foreach ($amounts as $n) $btn .= '<button name="opt" value="' . $n . '">' . ($n === $left ? 'Fill it' : '+' . number_format($n)) . '</button>';
        $body .= $btn !== '' ? mend_form($lid, 'jar', $btn, 0, 'mjar-f') : '<small>No Petals to spare</small>';
    } else $body .= '<small>The jar is full</small>';
    $body .= '</div></div>';
    if ($of && $did < $of) {
        if (($bed = mend_bed_btn($u, $s['energy'])) !== '') return [$body, $bed];
        return [$body, mend_form($lid, 'work', mend_btn('Put in a go', mend_block_cost($u, $s['energy'])[0] . ' · ' . mend_blocks_left((int)$u['id']) . ' left today'))];
    }
    $jar = $can < 1 ? '<p class="ms-why">Now the jar: ' . money($left) . ' to go.</p><a class="mbtn mbtn--road" href="' . e(url('world.php?tab=markets')) . '"><span>Sell something</span></a>'
        : mend_form($lid, 'jar', mend_btn($can === $left ? 'Fill the jar' : 'Put in ' . number_format($put = min($can, max(20, (int)(round($price / 20) * 10)))), $can === $left ? money($left) : money($left) . ' to go'), $can === $left ? $left : $put);
    if ($of) return [$body, $jar];
    $short = (bool)array_filter($s['needs'], fn(array $n): bool => $n[2] < $n[1]);
    if ($short) return [$body, mend_get_btn((int)$u['id'], $s['needs'], '')];
    if ($left > 0) return [$body, $jar];
    return [$body, mend_form($lid, 'bring', mend_btn($s['stage'] === 4 ? 'Light the lamp' : 'Hand it over', ''))];
}

/** The jar, filled to a part of 0-1. */
function mend_jar_svg(float $part): string
{
    $h = (int)round(34 * max(0, min(1, $part)));
    return '<svg class="mjar-s" viewBox="0 0 48 56" width="60" height="70" aria-hidden="true"><path class="mj-lid" d="M12 2h24v7H12z"/><path class="mj-glass" d="M10 11h28v3h4v36h-4v4H10v-4H6V14h4z"/><rect class="mj-fill" x="8" y="' . (51 - $h) . '" width="32" height="' . $h . '"/>'
        . ($h > 6 ? '<path class="mj-petal" d="M13 ' . (56 - $h) . 'h4v3h-4zM24 ' . (54 - $h) . 'h4v3h-4zM32 ' . (57 - $h) . 'h4v3h-4z"/>' : '') . '<path class="mj-shine" d="M11 17h3v26h-3z"/></svg>';
}

/** The sheet as a dialog for the place the gnome is at. $open = show it at once. */
function mend_sheet_dialog(array $u, array $loc, bool $open): string
{
    return '<dialog class="mendsheet" id="mendsheet" aria-label="Mending" data-lid="' . (int)$loc['id'] . '"' . ($open ? ' data-auto open' : '') . ((int)$u['location_id'] !== (int)$loc['id'] ? ' data-away' : '') . '>' . mend_sheet_html($u, $loc) . '</dialog>';
}

// ======================= The card on Here =======================

/** The card beside the picture, for any kind of place. */
function mend_here_card(array $u, array $node, array $spots = []): string
{
    $uid = (int)$u['id'];
    $p = mend_place($node);
    $code = $p['code'] ?? mend_code((int)($node['region_id'] ?? 0));
    require_once __DIR__ . '/journey_view.php';
    $story = journey_here_html($u, $node, 'here.php');   // say hello, hand over a dish
    if (($node['kind'] ?? '') === 'hub') return mend_card_wrap((string)$node['name'], 'The road starts here', mend_lamps_html($uid), mend_routes_btn($uid, array_values(array_filter(R5, fn(string $c): bool => mend_region_open($uid, $c) && !mend_lamp_lit($uid, $c)))[0] ?? R5[0]), $story);
    if ($code === '') return mend_card_wrap((string)$node['name'], '', '', '');
    $guests = $story . mend_guests_html($uid, $node, $code);
    if ($p) return mend_card_place($u, $node, $p, $guests);
    $ring = mend_ring_row($uid, $code);
    if (($node['kind'] ?? '') === 'market') return mend_card_wrap((string)$node['name'], ucfirst(mend_region_name($code)), mend_ring_row($uid, $code) . mend_places_html($uid, $code), mend_routes_btn($uid, $code), $guests);
    $lines = ['village' => 'A small place. It gets better as the region is mended.', 'delve' => 'It goes deep underground. Nobody knows how far.', 'lair' => 'Somebody large lives here, and they are in a very bad mood.', 'wonder' => 'Stop here and have a proper look.', 'haven' => 'A warm fire, a bench and a pantry for you.'];
    $k = loc_real_kind($node);
    $foot = mend_routes_btn($uid, $code);
    foreach ($spots as $s) if (in_array(rtrim(substr((string)$s['id'], 2), '-0123456789'), ['mouth', 'investigate', 'fire'], true) && ($s['card'] ?? '') !== '') {
        $foot = '<a class="mbtn" href="' . e((string)$s['href']) . '" data-pop="hubpop-' . e((string)$s['id']) . '"><span>' . (['delve' => 'Go down', 'lair' => 'Knock', 'wonder' => 'Take a look', 'haven' => 'Sit by the fire'][$k] ?? 'Go in') . '</span></a>';
        break;
    }
    return mend_card_wrap((string)$node['name'], ucfirst(mend_region_name($code)), '<p class="mnote">' . e($lines[$k] ?? '') . '</p>' . $ring . mend_places_html($uid, $code), $foot, $guests);
}

function mend_card_wrap(string $name, string $sub, string $body, string $foot, string $guests = ''): string
{
    return '<section class="mcard" aria-label="' . e($name) . '"><header class="mc-head"><b>' . e($name) . '</b>' . ($sub !== '' ? '<span>' . e($sub) . '</span>' : '') . '</header><div class="mc-body">' . $body . '</div>' . ($foot . $guests !== '' ? '<div class="mc-foot">' . $guests . $foot . '</div>' : '') . '</section>';
}

/** The card of a village, a haven or a Great Repair. */
function mend_card_place(array $u, array $node, array $p, string $guests): string
{
    $uid = (int)$u['id'];
    $m = mend_view_state($uid, $node, $p);
    $word = $m['finished'] ? 'Mended' : ($m['done'] > 0 ? 'Mending' : 'Ruined');
    $body = mend_lanterns($m, $p) . mend_say_html(mend_speaker($uid, $node, $p, $m));
    if (!$m['open'] && $m['why'] !== '') $body .= '<p class="mnote">' . e($m['why']) . '</p>';
    if ($m['next']) $body .= mend_opens_html($m['next']['opens']);
    if ($p['kind'] !== 'great' || !$m['open']) $body .= mend_ring_row($uid, $p['code']);
    if (!$m['open']) {
        $own = $m['finished'] && $p['kind'] !== 'village' && !($p['kind'] === 'great' && mend_onward($uid, $p['code'])) ? ($p['kind'] === 'haven' ? ['fire', 'Sit by the fire'] : ['investigate', 'Take a look']) : null;
        $foot = $own ? '<a class="mbtn" href="' . e(url('here.php?o=s-' . $own[0])) . '" data-pop="hubpop-s-' . $own[0] . '"><span>' . $own[1] . '</span></a>' : mend_routes_btn($uid, $p['code']);
        return mend_card_wrap((string)$node['name'], $word, $body, $foot, $guests);
    }
    $n = $m['next'];
    $verb = isset($n['stage']) ? $n['title'] : ($n['key'] === 'home' ? $n['title'] : MEND_VERB[$n['key']]);
    if (count($m['open']) > 1 && !$n['ready']) $verb = 'Keep mending here';
    $late = $n['block'] && $n['ready'] && mend_blocks_left($uid) < 1;   // no strength left for it today
    return mend_card_wrap((string)$node['name'], $word, $body, '<a class="mbtn" id="mendopen" href="' . e(url('here.php?mend=1')) . '"><span>' . e($verb) . '</span>' . ($late ? '<small>tomorrow, after a sleep</small>' : '') . '</a>' . mend_heading_btn($u), $guests);
}

/** "On to Cloverholt": sets off to a place in one tap; the walk stops at every place on the way. '' = no way there, or the first road is shut. */
function mend_go_btn(array $u, array $loc): string
{
    $plan = active_expedition((int)$u['id']) ? null : dest_plan($u, (int)$loc['id']);
    if (!$plan || !$plan['stops'] || $plan['closed_at'] === 0) return '';
    $first = $plan['stops'][0];
    return '<form method="post" action="' . e(url('adventure.php')) . '">' . csrf_field() . '<input type="hidden" name="do" value="start"><input type="hidden" name="dest" value="' . (int)$loc['id'] . '"><input type="hidden" name="dest_auto" value="1">'
        . '<button class="mbtn mbtn--road"><span>On to ' . e(($to = dest_name((int)$u['id'], $loc)) === '???' ? 'the next place' : $to) . '</span><small>' . (count($plan['stops']) > 1 && ($by = dest_name((int)$u['id'], $first['loc'])) !== '???' ? 'via ' . e($by) . ' · ' : '') . '⚡' . (int)$first['energy'] . '</small></button></form>';
}

/** The road to where the gnome is heading already, '' = nowhere. */
function mend_heading_btn(array $u): string
{
    require_once __DIR__ . '/destination.php';
    $ds = dest_status($u);
    return $ds ? mend_go_btn($u, $ds[0]) : '';
}

/** The town of the next region, while this one's lamp is lit and nothing is mended there yet; null otherwise. */
function mend_onward(int $uid, string $code): ?array
{
    $to = R5[(int)array_search($code, R5, true) + 1] ?? null;
    if (!$to || !mend_lamp_lit($uid, $code) || !mend_region_open($uid, $to) || mend_region_steps($uid, $to) > 0) return null;
    return q_one("SELECT l.* FROM locations l JOIN regions r ON r.id = l.region_id WHERE r.code = ? AND l.kind = 'market' ORDER BY l.id LIMIT 1", [$to]) ?: null;
}

/** Where to go from here: the trip's own end, else the open Great Repair, else the next place that wants mending. null when all is done. */
function mend_next_place(array $u, string $code): ?array
{
    require_once __DIR__ . '/destination.php';
    $uid = (int)$u['id'];
    $next = dest_status($u)[0] ?? null;
    if (!$next && mend_great_open($uid, $code) && !mend_lamp_lit($uid, $code)) $next = q_one('SELECT * FROM locations WHERE slug = ?', [mend_great_lm($code)['loc_slug'] ?? '']);
    if ($next || ($next = mend_onward($uid, $code))) return $next;
    $best = 9;   // heavy work first (Clear and Build), then a larder or a walk home, and a shut road last
    foreach (mend_places_of($code) as $l) {
        if ((int)$l['id'] === (int)$u['location_id'] || count($done = mend_done($uid, $l, $p = mend_place($l))) >= $p['steps']) continue;
        $rank = (in_array('build', $done, true) ? 1 : 0) + ((dest_plan($u, (int)$l['id'])['closed_at'] ?? null) !== null ? 2 : 0);
        if ($rank < $best) [$best, $next] = [$rank, $l];
    }
    return $next ?: null;
}

/** "On to Honeybrook": where the gnome is headed, or else the next place to mend, one tap and off. No straight way there: a neighbour opens the ways out, a place further off its way on the map. */
function mend_routes_btn(int $uid, string $code): string
{
    $u = q_one('SELECT * FROM users WHERE id = ?', [$uid]);
    if (($on = mend_heading_btn($u)) !== '') return $on;
    $next = mend_next_place($u, $code);
    if ($next && ($on = mend_go_btn($u, $next)) !== '') return $on;
    $far = $next && !(int)($u['tour_step'] ?? 0) && (int)$next['id'] !== (int)$u['location_id'] && !isset(dest_edges($uid, (int)$u['location_id'])[(int)$next['id']]);
    return '<a class="mbtn mbtn--road" href="' . e(url($far ? 'world.php?go=' . (int)$next['id'] : 'here.php?o=routes')) . '"' . ($far ? '' : ' data-pop="hubpop-routes"') . '><span>' . e($next ? 'On to ' . mend_the((string)$next['name']) : 'Set off') . '</span></a>';
}

/** Who stands under the picture ($sprites), and with them, in a village: the one who mends it, once home the one who was missing, and your hovel's door. */
function mend_folk_sprites(array $u, array $loc, array $sprites): array
{
    $add = function (string $id, string $name, string $href, string $src, string $emoji) use (&$sprites): void {
        if (in_array($name, array_column($sprites, 'name'), true)) return;   // stands here already
        $sprites[] = ['id' => $id, 'x' => 0, 'y' => 0, 'name' => $name, 'href' => url($href), 'src' => $src !== '' && is_file(APP_ROOT . '/' . $src) ? url($src) : '', 'w' => 64, 'h' => 96, 'fw' => 64, 'fh' => 96, 'frames' => 4, 'emoji' => $emoji];
    };
    $p = mend_place($loc);
    $f = $p && $p['kind'] === 'village' ? (stop_folk_of($loc)[0] ?? null) : null;
    if ($f) {
        $add('mender', (string)$f['name'], 'town.php?t=folk', stop_folk_art($f, 'sprite'), '🙂');
        $h = mend_home($loc);
        if (in_array('home', mend_done((int)$u['id'], $loc, $p), true)) $add('home', $h['name'], 'town.php?t=folk', $h['art'] !== '' ? 'assets/img/folk/sprite/' . $h['art'] . '.png' : '', '🙂');
    }
    if ((int)($u['home_village_id'] ?? 0) === (int)$loc['id']) $add('hovel', 'Hovel', 'hovel.php', '', '🏠');
    return $sprites;
}

/** Somebody who waits here to be walked home. */
function mend_guests_html(int $uid, array $node, string $code): string
{
    $h = '';
    foreach (mend_places_of($code) as $id => $l) {
        if (($p = mend_place($l))['kind'] !== 'village' || $id === (int)$node['id'] || !in_array('home', mend_open_keys(mend_done($uid, $l, $p), $p), true)) continue;
        $w = mend_home($l);
        if ((int)($w['to']['id'] ?? 0) !== (int)$node['id']) continue;
        $h .= '<a class="mguest" href="' . e(url('here.php?mend=1&at=' . $id)) . '"><span class="mface">' . mend_folk_pic($w['art'], $w['name']) . '</span><span><b>' . e($w['name']) . '</b>waits to go home to ' . e((string)$l['name']) . '</span></a>';
    }
    return $h;
}

/** The region's places with a lamp for each step, for the town's card. */
function mend_places_html(int $uid, string $code): string
{
    $h = '';
    foreach (mend_places_of($code) as $l) {
        $p = mend_place($l); $n = count(mend_done($uid, $l, $p)); $dots = '';
        for ($i = 0; $i < $p['steps']; $i++) $dots .= '<i class="' . ($i < $n ? 'on' : '') . '"></i>';
        $h .= '<li class="' . ($n >= $p['steps'] ? 'ok' : '') . '"><b>' . e((string)$l['name']) . '</b><span class="mdots" role="img" aria-label="' . $n . ' of ' . $p['steps'] . ' steps">' . $dots . '</span></li>';
    }
    $lit = mend_lamp_lit($uid, $code);
    return '<ul class="mplaces">' . $h . '<li class="mp-great' . ($lit ? ' ok' : '') . '"><b>' . e(R5_GREAT[$code]) . '</b>' . mend_lantern($lit ? 'on' : (mend_great_open($uid, $code) ? 'now' : 'off')) . '</li></ul>';
}

/** Mossbottom: the five lamps. */
function mend_lamps_html(int $uid): string
{
    $h = '';
    foreach (R5 as $code) $h .= '<li>' . mend_lantern(mend_lamp_lit($uid, $code) ? 'on' : (mend_region_open($uid, $code) ? 'now' : 'off')) . '<b>' . e(ucfirst(mend_region_name($code))) . '</b><span>' . (mend_lamp_lit($uid, $code) ? 'lit' : (mend_region_open($uid, $code) ? mend_region_pct($uid, $code) . '%' : 'dark')) . '</span></li>';
    return '<ul class="mlamps">' . $h . '</ul>';
}

// ======================= A press =======================

/** here.php, a post of the sheet: does it and answers with JSON (or, without script, a flash and the page). */
function mend_post(array $u): never
{
    $uid = (int)$u['id'];
    $loc = q_one('SELECT * FROM locations WHERE id = ?', [(int)($_POST['lid'] ?? 0)]);
    $p = $loc ? mend_place($loc) : null;
    if (!$p) { flash('There is nothing to mend here.', 'err'); redirect('here.php'); }
    $from = mend_pic_svg($uid, $loc, $p);
    $pct = mend_region_pct($uid, $p['code']);
    $r = mend_do($u, (int)$loc['id'], (string)($_POST['mend_act'] ?? ''), max(0, (int)($_POST['opt'] ?? 0)));
    if (($_SERVER['HTTP_X_REQUESTED_WITH'] ?? '') !== 'fetch') {
        foreach ($r['msgs'] as $x) flash($x, $r['ok'] ? 'ok' : 'err');
        redirect(($r['go'] ?? '') !== '' ? $r['go'] : 'here.php' . ($r['step'] === '' ? '?mend=1' : ''));
    }
    if (($r['go'] ?? '') !== '') { header('Content-Type: application/json; charset=utf-8'); echo json_encode(['ok' => true, 'step' => '', 'go' => url($r['go'])], JSON_THROW_ON_ERROR); exit; }   // a fight or a puzzle first
    $u = q_one('SELECT * FROM users WHERE id = ?', [$uid]);
    $out = ['ok' => $r['ok'], 'msg' => implode(' ', $r['msgs']), 'step' => $r['step']];
    $out += $r['step'] === '' ? ['html' => mend_sheet_html($u, $loc)] : mend_change($u, $loc, $p, $r, $from, $pct);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode($out, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
    exit;
}

/** The moment of a step that a fight or a puzzle finished elsewhere, for the next Here page (assets/mend.js plays it), or ''. */
function mend_moment_html(array $u): string
{
    if (fetched_from_away()) return '';   // nobody sees this answer
    $lid = (int)array_key_first($_SESSION['mend_result'] ?? []);
    if (!$lid || ($_SESSION['mend_result'][$lid]['step'] ?? '') === '' || !isset($_SESSION['mend_result'][$lid]['was'])) { unset($_SESSION['mend_result']); return ''; }   // a lost one: its flash says it
    $r = mend_result_take($lid);
    $loc = q_one('SELECT * FROM locations WHERE id = ?', [$lid]);
    $p = $loc ? mend_place($loc) : null;
    if (!$p) return '';
    return '<script type="application/json" id="mendmoment">' . json_encode(mend_change($u, $loc, $p, $r, $r['was'][0], $r['was'][1]), JSON_HEX_TAG | JSON_HEX_AMP | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR) . '</script>';
}

/** What the change moment needs: both pictures, the first words at the door, and the list of what it brought. */
function mend_change(array $u, array $loc, array $p, array $r, string $from, int $pct): array
{
    $uid = (int)$u['id'];
    $m = mend_view_state($uid, $loc, $p);
    $great = $p['kind'] === 'great'; $lamp = $great && $m['finished'];
    $h = $p['kind'] === 'village' ? mend_home($loc) : ['name' => '', 'art' => ''];
    $title = $lamp ? 'The lamp of ' . mend_region_name($p['code']) . ' is lit' : ($great ? 'Stage ' . $m['done'] . ' of 4 is done' : ($m['finished'] ? $loc['name'] . ' is mended' : ($r['step'] === 'home' ? explode(' ', $h['name'])[0] . ' is home' : MEND_CHANGED[$r['step']])));
    $rows = '';
    $find = $r['step'] === 'clear' && !$great ? (mend_rows('mend_finds.txt')[(string)$loc['slug']] ?? null) : null;
    $lines = [];
    foreach ($r['msgs'] as $x) {
        if ($find && str_starts_with($x, '🔎')) {
            $it = q_one('SELECT * FROM items WHERE slug = ?', [explode(':', $find[1] . ':')[1]]);
            $rows .= '<li class="mr-find"><span class="mu-i">' . ($it ? item_icon($it, 'md') : '🔎') . '</span><p><b>Under the rubble</b>' . e($find[2]) . '</p></li>';
        } elseif (!preg_match('/^(🌟|💛|🎁|🧺|📦)/u', $x)) $lines[] = trim((string)preg_replace(['/\p{Extended_Pictographic}\x{FE0F}?\s*/u', '/\s*\+[\d,]+ XP\.?/u'], '', $x));   // the XP has its own line
    }
    if ($great) $lines = array_values(array_filter($lines, fn(string $x): bool => !$lamp && !str_ends_with($x, ': done!') && !str_starts_with($x, 'In the jar')));   // the title says it
    if ($great && !$lamp && isset($m['next']['title'])) $lines[] = 'Next: ' . $m['next']['title'] . '.';
    $wren = false;   // the chapter ends with the lamp: Wren's page is the way on
    if ($lamp) {
        $lines = [];   // the title says it
        $first = fn(array $x): int => (int)!in_array($x[0], ['road', 'power', 'way'], true);   // the road and the power before seeds and pieces
        usort($r['unlocks'], fn(array $a, array $b): int => $first($a) <=> $first($b));
        require_once __DIR__ . '/journey.php';
        $wren = ($ch = journey_current($u)) && journey_status($u, $ch)['complete'];
    }
    foreach ($r['unlocks'] as [$kind, $ref, $line]) $rows .= '<li><span class="mu-i">' . mend_unlock_pic((string)$kind, (string)$ref) . '</span><p>' . e((string)$line) . '</p></li>';
    $now = mend_region_pct($uid, $p['code']);
    $more = (bool)array_filter($m['steps'], fn(array $s): bool => $s['ready'] && $s['to'] === null) && (int)$u['location_id'] === (int)$loc['id'];
    return ['from' => $from, 'to' => mend_pic_svg($uid, $loc, $p), 'focus' => mend_focus($uid, $loc, $p, $lamp ? 'lamp' : $r['step']), 'title' => $title, 'big' => $lamp || $m['finished'], 'lamp' => $lamp,
        'door' => (string)($r['door'] ?? '') === '' ? '' : '<span class="mface">' . mend_folk_pic($h['art'], $h['name']) . '</span><blockquote>' . e($r['door']) . '</blockquote><cite>' . e($h['name']) . '</cite>',
        'html' => '<div>' . mend_lanterns($m, $p) . '</div><h2>' . e($title) . '</h2>' . ($lines ? '<p class="mr-lines">' . e(implode(' ', $lines)) . '</p>' : '') . ($rows !== '' ? '<ul class="mr-list">' . $rows . '</ul>' : '')
            . '<div class="mr-region">' . mend_ring($now, 'is-grow') . '<p><b>+' . number_format($r['xp']) . ' XP</b><span>' . e(ucfirst(mend_region_name($p['code']))) . ' ' . $now . '% mended</span></p></div>',
        'ring' => [$pct, $now], 'go' => url($wren ? 'book.php?ch=Journey' : ($more ? 'here.php?mend=1' : 'here.php')), 'go_t' => $wren ? 'See what Wren wrote' : ($more ? 'Keep going' : 'Look around')];
}

/** The first look at a region (not the first one): its picture, its lead and a word from them, over the page. Once each; '' after that. */
function mend_arrival_html(array $u, array $node): string
{
    $code = mend_code((int)($node['region_id'] ?? 0)); $uid = (int)$u['id'];
    require_once __DIR__ . '/stops.php';
    if (!in_array($code, array_slice(R5, 1), true) || fetched_from_away() || isset($_SESSION['mend_result']) || mend_region_steps($uid, $code) > 0 || stop_prog_get($uid, 0, 'seen:' . $code)[0]) return '';
    stop_prog_set($uid, 0, 'seen:' . $code, 1);
    require_once __DIR__ . '/friends.php';
    $npc = q_one('SELECT * FROM npcs WHERE slug = ?', [R5_LEAD[$code]]);
    [$look, $say] = MEND_ARRIVE[$code];
    return '<div class="t5 t5-region" id="t5"><img class="t5-pic" src="' . e(url('assets/img/scenes/here-town-' . strtolower($code) . (mend_lamp_lit($uid, $code) ? '' : '-ruin') . '.png')) . '" alt=""><i class="t5-shade" aria-hidden="true"></i>'
        . '<h2 class="t5-name">' . e(ucfirst(mend_region_name($code))) . '</h2><div class="t5-low">' . ($npc ? '<figure class="t5-who">' . npc_portrait($npc) . '<figcaption>' . e((string)strtok((string)$npc['name'], ' ')) . '</figcaption></figure>' : '')
        . '<div class="t5-say"><p>' . e($look) . '</p><p>' . e($say) . '</p></div><div class="t5-btns"><a class="t5-btn" href="' . e(url('here.php')) . '">Look around</a></div></div></div>';
}

// ======================= The page =======================

/** The Here page of a place in the five regions, or of Mossbottom: the picture and who stands there, the card, the sheet. */
function mend_here_page(array $u, array $node, bool $debug, string $open): string
{
    require_once __DIR__ . '/explore.php';
    $uid = (int)$u['id'];
    $pic = here_view($u, $node, $debug, $open);
    $notes = wander_step_once('road') . trail_resume_html($u) . explore_comeback_html($node);
    if (mark_hooks_on() && stop_is_place($node)) $notes .= implode('', mark_flag_fx($uid, 'stop_page', ['u' => $u, 'loc' => $node])['line']);
    if (setting('maplewold_side_quests_open') === '1') { require_once __DIR__ . '/village_quests.php'; $notes .= village_quest_card_html($u, $node, 'here.php'); }
    $kind = here_kind($node);
    $L = (here_layout_find(here_layouts_all(), $kind, (string)($node['landscape'] ?? ''), (string)$node['slug'], here_layout_ctx($node, $kind)) ?: ['', []])[1];
    if (mend_own_pic($node) !== '') $L = mend_own_layout($node, $L);
    $h = '<div class="herepage heremend"><h1 class="vh">' . e((string)$node['name']) . '</h1><div class="hm-left">' . $pic . '<div class="hm-more">' . rw_hook('here_extra', '', $u, $node) . $notes . '</div>' . gnav_tools_html($u, 'here.php', false) . '</div>'
        . mend_here_card($u, $node, here_spots($u, $node, $L, 'here.php', $kind)) . '</div>';
    $at = !empty($_GET['mend']) ? (int)($_GET['at'] ?? $node['id']) : (int)$node['id'];
    $loc = $at === (int)$node['id'] ? $node : q_one('SELECT * FROM locations WHERE id = ?', [$at]);
    return $h . ($loc && mend_place($loc) ? mend_sheet_dialog($u, $loc, !empty($_GET['mend'])) : '') . (empty($_GET) ? mend_arrival_html($u, $node) : '');
}
