<?php
declare(strict_types=1);
/** The Mending chapter of the Mending Book: the five regions on their thread, a region's places as stamps, a place before and after. */

require_once __DIR__ . '/landmarks.php';
require_once __DIR__ . '/stops.php';

const MBK_STEP = ['clear' => 'Clear', 'build' => 'Build', 'stock' => 'Stock', 'home' => 'Bring home'];

function mbk_mend(array $u, array $a): array
{
    $code = in_array($a['r'], R5, true) ? $a['r'] : mbk_here_code($u);
    if ($a['pl'] !== '') {
        $loc = q_one('SELECT * FROM locations WHERE slug = ?', [$a['pl']]);
        if ($loc) return mbk_place($u, $loc);
    }
    if ($a['s'] === 'region') return mbk_region($u, $code, max(1, (int)$a['p']));
    return ['l' => mbk_thread($u, $code), 'r' => mbk_region_now($u, $code), 'go' => [mbk_url('mend', ['s' => 'region', 'r' => $code]), 'All its places']];
}

/** Left page: the five regions, each in a ring that fills, on the Waythread from lamp to lamp. */
function mbk_thread(array $u, string $sel): string
{
    $uid = (int)$u['id'];
    $xy = [[52, 58], [152, 40], [252, 66], [218, 164], [98, 166]];
    $lines = ['M52 58 C85 20 118 24 152 40', 'M152 40 C190 34 226 40 252 66', 'M252 66 C286 102 262 142 218 164', 'M218 164 C178 196 138 150 98 166'];
    $svg = '';
    foreach ($lines as $i => $d) $svg .= '<path class="' . (mend_lamp_lit($uid, R5[$i]) ? 'lit' : 'dark') . '" d="' . $d . '"/>';
    $h = '<div class="mbk-map"><svg viewBox="0 0 304 212" aria-hidden="true">' . $svg . '</svg>';
    foreach (R5 as $i => $code) {
        $pct = mend_region_pct($uid, $code); $lit = mend_lamp_lit($uid, $code); $open = mend_region_open($uid, $code);
        $h .= '<a class="mbk-reg p' . $i . ($code === $sel ? ' on' : '') . ($open ? '' : ' shut') . ($lit ? ' lit' : '') . '" href="' . e(mbk_url('mend', ['r' => $code])) . '" aria-label="' . e(mbk_region_name($code) . ', mended ' . $pct . '%') . '"' . ($code === $sel ? ' aria-current="true"' : '') . '>'
            . '<span class="ring">' . mbk_medal($code, 60) . '<svg viewBox="0 0 36 36" aria-hidden="true"><circle cx="18" cy="18" r="16.4"/><circle class="v" cx="18" cy="18" r="16.4" pathLength="100" stroke-dasharray="' . $pct . ' 100"/></svg></span>'
            . '<b>' . e(preg_replace('/^The /', '', mbk_region_name($code))) . '</b><small>' . ($open ? $pct . '%' : 'dark') . '</small></a>';
    }
    return mbk_head('The Hollow, mending') . $h . '</div>';
}

/** Right page: the chosen region now: its picture as coloured in as it is mended, its places, the next repair. */
function mbk_region_now(array $u, string $code): string
{
    $uid = (int)$u['id'];
    $pct = mend_region_pct($uid, $code);
    $h = mbk_head(mbk_region_name($code), 'Mended ' . $pct . '%') . mbk_region_picture($code, $pct);
    if (!mend_region_open($uid, $code)) return $h . '<p class="mbk-p">' . e(mend_dark_line($code)) . '</p>';
    $h .= '<div class="mbk-pips">';
    $done = mend_done_map($uid, array_keys($places = mend_places_of($code)));
    foreach ($places as $id => $l) {
        $n = min(count($done[$id] ?? []), $of = mend_place($l)['steps']);
        $h .= '<a href="' . e(mbk_url('mend', ['pl' => $l['slug']])) . '" class="' . ($n >= $of ? 'done' : ($n ? 'work' : 'ruin')) . '" aria-label="' . e($l['name'] . ', ' . $n . ' of ' . $of . ' steps') . '">' . mbk_place_stamp($l) . mbk_dots($n, $of) . '</a>';
    }
    return $h . '</div>' . mbk_next_repair($u, $code, $places);
}

/** The banner in grey, coloured in from the left as far as the region is mended. */
function mbk_region_picture(string $code, int $pct): string
{
    $src = e(url('assets/img/scenes/banner-' . $code . '.png'));
    $w = (int)round(4.8 * $pct);
    return '<svg class="mbk-ban" viewBox="0 0 480 120" preserveAspectRatio="xMidYMid slice" role="img" aria-label="' . $pct . '% in colour"><clipPath id="mbkc"><rect width="' . $w . '" height="120"/></clipPath>'
        . '<image class="old" href="' . $src . '" width="480" height="120"/><image href="' . $src . '" width="480" height="120" clip-path="url(#mbkc)"/>' . ($w > 0 && $w < 480 ? '<path class="edge" d="M' . $w . ' 0V120"/>' : '') . '</svg>';
}

function mbk_dots(int $n, int $of): string
{
    return '<i class="mbk-dots" aria-hidden="true">' . str_repeat('<u class="on"></u>', $n) . str_repeat('<u></u>', max(0, $of - $n)) . '</i>';
}

function mbk_place_stamp(array $loc): string
{
    $t = mbk_place_type($loc);
    foreach (["assets/img/stops/$t.png", 'assets/img/stops/market.png'] as $rel) if (($p = art_path($rel)) !== '') return mbk_img($p, 44, 44);
    return '';
}

function mbk_place_type(array $loc): string
{
    return stop_type_of($loc);
}

/** The nearest useful repair: where the gnome stands, else the first place with work, then the Great Repair. */
function mbk_next_repair(array $u, string $code, array $places): string
{
    $uid = (int)$u['id'];
    $ids = array_keys($places);
    if (isset($places[(int)$u['location_id']])) array_unshift($ids, (int)$u['location_id']);
    foreach (array_unique($ids) as $id) if (($st = mend_state($uid, $id))['next']) return mbk_repair_box($u, $places[$id], $st);
    $lm = mend_great_lm($code);
    $loc = $lm ? q_one('SELECT * FROM locations WHERE id = ?', [$lm['location_id']]) : null;
    if (!$loc) return '';
    $st = mend_state($uid, (int)$loc['id']);
    return $st['next'] ? mbk_repair_box($u, $loc, $st) : ($st['finished'] ? mbk_lamp_box($code) : '<p class="mbk-p">' . e($st['why']) . '</p>');
}

/** A lit region: what its lamp gives for good (data/place_unlocks.txt). */
function mbk_lamp_box(string $code): string
{
    $say = array_column(array_filter(place_event_rows($code, 'lamp'), fn(array $r): bool => $r[0] === 'power'), 2);
    return '<div class="mbk-fix lamp"><i aria-hidden="true">🏮</i><h3>The lamp is lit</h3>' . ($say ? '<p>' . e($say[0]) . '</p>' : '') . '<p class="ttl">Everybody is home. Somebody has already complained about the noise.</p></div>';
}

function mbk_repair_box(array $u, array $loc, array $st, bool $named = true): string
{
    $s = $st['next'];
    $here = (int)$u['location_id'] === (int)$loc['id'];
    $needs = mbk_needs($s['needs']) . ($s['petals'] > 0 ? '<p class="mbk-coin">' . e(money($s['petals'])) . '</p>' : '');
    if ($needs === '') $needs = '<p class="mbk-coin">' . e($s['key'] === 'home' ? 'Somebody is waiting to be fetched' : $s['energy'] . ' energy, and your own two hands') . '</p>';
    return '<div class="mbk-fix' . ($named ? ' mbk-side' : '') . '"><h3>' . ($named ? e($loc['name']) . ' <small>' : '<small>') . e(isset($s['stage']) ? 'Stage ' . $s['stage'] . ' of 4' : MBK_STEP[$s['key']]) . '</small></h3>'
        . '<p class="ttl">' . e($s['title']) . '</p>' . $needs
        . ($s['opens'] ? '<p class="opens"><b>Opens</b> ' . e(implode(', ', array_slice($s['opens'], 0, 2))) . '</p>' : '')
        . mbk_btn(url($here ? 'here.php' : 'world.php?go=' . (int)$loc['id']), $here ? 'Mend it now' : 'Go there', 'main') . '</div>';
}

/** A region opened up. Spread 1: its eight stamps and what it is like. Spread 2: everything else on its map. */
function mbk_region(array $u, string $code, int $p): array
{
    $uid = (int)$u['id'];
    $slug = strtolower($code);
    mbk_read($uid, 'region:' . $slug);
    $url = fn(int $n): string => mbk_url('mend', ['s' => 'region', 'r' => $code, 'p' => $n]);
    $i = (int)array_search($code, R5, true);
    if ($p > 1) {
        [$l, $r] = mbk_region_rest($u, $code);
        return ['l' => $l, 'r' => $r, 'prev' => $url(1), 'next' => isset(R5[$i + 1]) ? mbk_url('mend', ['s' => 'region', 'r' => R5[$i + 1]]) : '', 'up' => mbk_url('mend', ['r' => $code])];
    }
    $places = mend_places_of($code);
    $done = mend_done_map($uid, array_keys($places));
    $tiles = [];
    foreach ($places as $id => $l) {
        $n = min(count($done[$id] ?? []), $of = mend_place($l)['steps']);
        $tiles[] = mbk_stamp($l['slug'], $l['name'], mbk_place_photo($u, $l, $n, $of), $n, $of);
    }
    if ($lm = mend_great_lm($code)) {
        $n = mend_state($uid, (int)$lm['location_id'])['done'];
        $tiles[] = mbk_stamp((string)$lm['loc_slug'], (string)$lm['name'], landmark_scene($lm, $n < 4), $n, 4);
    }
    $known = isset(mbk_have($uid, 'region')[$slug]);
    $body = $known ? explode("\n\n", (string)q_val('SELECT body FROM encyclopedia_entries WHERE unlock_key = ? LIMIT 1', ['region:' . $slug])) : [];
    $facts = [];
    if (($t = crop5_trait_line($code)) !== '') $facts[] = ['Crops', e($t)];
    [$z1] = rw_zone_band($code, 1);
    $facts[] = ['Levels', $z1 . ' to ' . ($z1 + 19)];
    $facts[] = ['Sights', mbk_sights($uid, $code)];
    return ['l' => mbk_head('Places to mend', 'Mended ' . mend_region_pct($uid, $code) . '%') . '<div class="mbk-stamps">' . implode('', $tiles) . '</div>',
        'r' => mbk_head(mbk_region_name($code)) . mbk_region_picture($code, 100) . '<p class="mbk-p">' . e($known ? $body[0] : 'This page fills in when you get there. ' . (mend_region_open($uid, $code) ? 'The road is open.' : mend_dark_line($code))) . '</p>' . mbk_facts($facts),
        'prev' => $i > 0 ? mbk_url('mend', ['s' => 'region', 'r' => R5[$i - 1], 'p' => 2]) : '', 'next' => $url(2), 'up' => mbk_url('mend', ['r' => $code])];
}

function mbk_stamp(string $slug, string $name, string $img, int $n, int $of): string
{
    return '<a class="mbk-stamp ' . ($n >= $of ? 'done' : ($n ? 'work' : 'ruin')) . '" href="' . e(mbk_url('mend', ['pl' => $slug])) . '" aria-label="' . e($name . ', ' . $n . ' of ' . $of . ' steps') . '"><span>' . $img . '</span><b>' . mbk_name($name) . '</b>' . mbk_dots($n, $of) . '</a>';
}

/** The picture of a mend place at $n of $of steps. */
function mbk_place_photo(array $u, array $loc, int $n, int $of): string
{
    if ((string)$loc['kind'] === 'haven' && ($lm = q_one('SELECT * FROM landmarks WHERE location_id = ?', [$loc['id']])) && ($h = landmark_scene($lm, $n < 1, $n < $of ? 'work' : '')) !== '') return $h;
    $file = stop_art_file(mbk_place_type($loc), $n < 1 ? 'ruin' : ($n < min(2, $of) || $n < $of && $of > 2 && $n < 3 ? 'work' : 'fixed'));
    return $file === '' ? '' : mbk_img('assets/img/scenes/' . $file, 480, 270, (string)$loc['name']);
}

/** The curious things found on its trails, as a strip. */
function mbk_sights(int $uid, string $code): string
{
    $rows = q("SELECT e.body, ue.entry_id FROM encyclopedia_entries e LEFT JOIN user_encyclopedia ue ON ue.entry_id = e.id AND ue.user_id = ? WHERE e.unlock_key LIKE 'sight:%'", [$uid])->fetchAll();
    $got = array_filter($rows, fn(array $r): bool => $r['entry_id'] !== null);
    if (!$got) return 'none yet. Walk, and look about.';
    $ic = array_map(fn(array $r): string => (string)preg_replace('/^(\X).*$/su', '$1', (string)$r['body']), array_slice($got, -6));
    return '<span class="mbk-sights">' . e(implode(' ', $ic)) . '</span> ' . count($got) . ' found on all your walks';
}

/** The rest of a region: [left page, right page]. */
function mbk_region_rest(array $u, string $code): array
{
    $uid = (int)$u['id'];
    $have = mbk_have($uid, 'village') + mbk_have($uid, 'landmark');
    $mend = array_column(mend_places_of($code), 'slug');
    $tiles = [];
    foreach (q("SELECT l.*, m.kind AS lm_kind, m.name AS lm_name FROM locations l LEFT JOIN landmarks m ON m.location_id = l.id WHERE l.region_id = ? AND l.kind IN ('village', 'haven', 'wonder', 'delve', 'lair') ORDER BY l.kind, l.sort_order", [almanac5_region_id($code)])->fetchAll() as $l) {
        if (in_array($l['slug'], $mend, true) || $l['name'] === R5_GREAT[$code]) continue;
        $art = $l['lm_kind'] ? mbk_img(ph_path('lm-' . $l['lm_kind']), 40, 40) : mbk_place_stamp($l);
        $tiles[] = ['href' => mbk_url('mend', ['pl' => $l['slug']]), 'art' => $art, 'name' => $l['name'], 'st' => isset($have[$l['slug']]) ? 2 : 0];
    }
    $found = count(array_filter($tiles, fn(array $t): bool => $t['st'] === 2));
    $town = q_one("SELECT * FROM locations WHERE region_id = ? AND kind = 'market' LIMIT 1", [almanac5_region_id($code)]);
    $lore = (string)q_val("SELECT e.body FROM encyclopedia_entries e JOIN user_encyclopedia ue ON ue.entry_id = e.id AND ue.user_id = ? WHERE e.chapter = 'Towns' AND e.unlock_key LIKE ? LIMIT 1", [$uid, '%' . strtolower($code)]);
    $look = ['ruin' => '-ruin', 'work' => '-work'][mend_region_look($uid, $code)] ?? '';
    $pic = art_path('assets/img/scenes/here-town-' . strtolower($code) . $look . '.png');
    return [mbk_head('Off the road', $found . ' of ' . count($tiles)) . mbk_tiles(array_slice($tiles, 0, MBK_PER)),
        mbk_head($town ? (string)$town['name'] : 'The town') . mbk_photo(mbk_img($pic, 480, 270), '', 'wide')
        . '<p class="mbk-p">' . e(explode("\n\n", $lore)[0] ?: 'The town’s own story goes here, once you have asked for it in the square.') . '</p>' . ($town ? mbk_btn(url('world.php?go=' . (int)$town['id']), 'Go to town', 'q') : '')];
}

/** A place: two pictures on the left (as found, as it stands), its steps on the right. */
function mbk_place(array $u, array $loc): array
{
    $uid = (int)$u['id'];
    $code = (string)q_val('SELECT code FROM regions WHERE id = ?', [$loc['region_id']]);
    foreach (['village:', 'landmark:'] as $k) mbk_read($uid, $k . $loc['slug']);
    $p = mend_place($loc);
    if (!$p) return mbk_place_plain($u, $loc, $code);
    $list = array_values(array_column(mend_places_of($code), 'slug'));
    if ($lm = mend_great_lm($code)) $list[] = (string)$lm['loc_slug'];
    [$prev, $next] = mbk_around($list, (string)$loc['slug']);
    $st = mend_state($uid, (int)$loc['id']);
    $great = $p['kind'] === 'great';
    $photo = fn(int $n): string => $great ? landmark_scene($lm, $n < 4, $n ? 'work' : '') : mbk_place_photo($u, $loc, $n, $p['steps']);
    $l = mbk_head((string)$loc['name']) . '<div class="mbk-two">' . mbk_photo($photo(0), 'As I found it', 'a')
        . ($st['done'] > 0 ? mbk_photo($photo($st['done']), $st['finished'] ? 'As it is now' : 'Getting there', 'b') : '<div class="mbk-gap b"><span>The other picture goes here</span></div>') . '</div>';
    $r = mbk_head($great ? 'The Great Repair' : 'The mending', $st['done'] . ' of ' . $st['of']) . '<ol class="mbk-steps">';
    $keys = $great ? ['Stage 1', 'Stage 2', 'Stage 3', 'The lamp'] : array_map(fn(string $k): string => MBK_STEP[$k], array_slice(MEND_KEYS, 0, $p['steps']));
    $done = $great ? [] : mend_done($uid, $loc, $p);
    foreach ($keys as $i => $k) $r .= '<li class="' . (($great ? $i < $st['done'] : in_array(MEND_KEYS[$i], $done, true)) ? 'done' : '') . '">' . e($k) . '</li>';
    $r .= '</ol>';
    $say = $p['kind'] === 'village' && !$st['finished'] ? mend_home($loc)['before'] : '';
    if ($say !== '') $r .= '<p class="mbk-say">' . e($say) . '</p>';
    if ($st['next']) $r .= mbk_repair_box($u, $loc, $st, false);
    elseif (!$st['finished']) $r .= '<p class="mbk-p">' . e($st['why']) . '</p>';
    elseif ($p['kind'] === 'village') $r .= mbk_neighbour_note(mend_home($loc));
    else $r .= '<p class="mbk-p">' . e($great ? 'Lit. You can see it from the next region, which is the point.' : 'Swept, stocked and warm. Sit down a while.') . '</p>';
    return ['l' => $l, 'r' => $r, 'prev' => $prev !== '' ? mbk_url('mend', ['pl' => $prev]) : '', 'next' => $next !== '' ? mbk_url('mend', ['pl' => $next]) : '', 'up' => mbk_url('mend', ['s' => 'region', 'r' => $code])];
}

/** A neighbour who came home: portrait and what they said at the door. */
function mbk_neighbour_note(array $h): string
{
    return '<div class="mbk-nb">' . mbk_img(art_path('assets/img/folk/portrait/' . $h['art'] . '.png'), 80, 100, $h['name']) . '<div><b>' . e($h['name']) . '</b><p>' . e(ucfirst($h['who'])) . '.</p><p class="say">' . e($h['door']) . '</p></div></div>';
}

/** A hamlet, wonder, delve or lair: a picture and what is told of it. */
function mbk_place_plain(array $u, array $loc, string $code): array
{
    $uid = (int)$u['id'];
    $lm = q_one('SELECT * FROM landmarks WHERE location_id = ?', [$loc['id']]);
    $type = $lm ? 'landmark' : 'village';
    $known = isset(mbk_have($uid, $type)[$loc['slug']]);
    $img = $lm ? landmark_scene($lm) : mbk_place_photo($u, $loc, 4, 4);
    $kind = ['wonder' => 'A wonder', 'delve' => 'A delve', 'lair' => 'A lair', 'haven' => 'A haven'][$lm['kind'] ?? ''] ?? 'A hamlet';
    $boss = ($lm['kind'] ?? '') === 'lair' && isset(R5_BOSS[$code]) ? '<a href="' . e(mbk_url('wild', ['e' => R5_BOSS[$code]])) . '">' . e((string)q_val('SELECT name FROM creatures WHERE slug = ?', [R5_BOSS[$code]])) . '</a>' : '';
    return ['l' => mbk_head((string)$loc['name']) . mbk_photo($img, '', $known ? 'one' : 'one unk'),
        'r' => mbk_head($kind) . '<p class="mbk-p">' . e($known ? mbk_story_text($type . ':' . $loc['slug']) : 'Not found yet. Walk there once and this page fills in.') . '</p>'
            . mbk_facts([['Region', e(mbk_region_name($code))], ['Level', (string)rw_place_level((int)$loc['id'])], ['Keeper', $boss]])
            . (mend_region_open($uid, $code) ? mbk_btn(url('world.php?go=' . (int)$loc['id']), 'Go there', 'main') : ''),
        'up' => mbk_url('mend', ['s' => 'region', 'r' => $code, 'p' => 2])];
}
