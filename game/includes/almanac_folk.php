<?php
declare(strict_types=1);
/** The Folk chapter: for each region the six neighbours who come home (left) and the folk of its town (right); Mossbottom has its own spreads. */

function mbk_folk(array $u, array $a): array
{
    if ($a['n'] !== '' || $a['e'] !== '') {
        $n = $a['n'] !== '' ? q_one('SELECT * FROM npcs WHERE id = ? AND active = 1', [(int)$a['n']]) : q_one('SELECT * FROM npcs WHERE slug = ? AND active = 1', [$a['e']]);
        if ($n) return mbk_folk_entry($u, $n);
    }
    $parts = array_merge(R5, ['HUB']);
    $part = in_array($a['s'], $parts, true) ? $a['s'] : mbk_here_code($u);
    [$prev, $next] = mbk_around($parts, $part);
    $sp = $part === 'HUB' ? mbk_folk_hub($u, max(1, (int)$a['p'])) : mbk_folk_region($u, $part);
    return $sp + ['prev' => $prev !== '' ? mbk_url('folk', ['s' => $prev]) : '', 'next' => $next !== '' ? mbk_url('folk', ['s' => $next]) : ''];
}

/** npcs grouped by where they are at home: region code or HUB => rows. */
function mbk_folk_all(): array
{
    static $g = null;
    if ($g !== null) return $g;
    $g = array_fill_keys(array_merge(R5, ['HUB']), []);
    $byName = array_flip(q('SELECT code, gnomish_name FROM regions')->fetchAll(PDO::FETCH_KEY_PAIR));
    foreach (q('SELECT n.*, s.region AS spot_region FROM npcs n LEFT JOIN town_spots s ON s.id = n.fav_spot_id WHERE n.active = 1 ORDER BY n.name')->fetchAll() as $n) {
        $code = $byName[(string)$n['spot_region']] ?? 'HUB';
        $g[isset($g[$code]) ? $code : 'HUB'][] = $n;
    }
    return $g;
}

/** npc id => friendship points of everyone met. */
function mbk_folk_met(int $uid): array
{
    static $m = null;
    return $m ??= q('SELECT n.id, COALESCE(f.points, 0) FROM npcs n LEFT JOIN npc_friends f ON f.npc_id = n.id AND f.user_id = ? LEFT JOIN user_npc_met m ON m.npc_id = n.id AND m.user_id = ?
        WHERE m.npc_id IS NOT NULL OR f.npc_id IS NOT NULL', [$uid, $uid])->fetchAll(PDO::FETCH_KEY_PAIR);
}

function mbk_folk_tiles(int $uid, array $npcs): array
{
    require_once __DIR__ . '/friends.php';
    $met = mbk_folk_met($uid);
    return array_map(fn(array $n): array => ['href' => mbk_url('folk', ['e' => $n['slug']]), 'art' => npc_portrait($n, 'mbk-face'), 'name' => (string)$n['name'],
        'st' => isset($met[$n['id']]) ? 2 : 0, 'label' => isset($met[$n['id']]) ? '' : ', not met yet'], $npcs);
}

function mbk_folk_region(array $u, string $code): array
{
    $uid = (int)$u['id'];
    $places = array_filter(mend_places_of($code), fn(array $l): bool => mend_place($l)['kind'] === 'village');
    $done = mend_done_map($uid, array_keys($places));
    $h = '';
    $home = 0;
    foreach ($places as $id => $l) {
        $f = mend_home($l);
        $in = in_array('home', $done[$id] ?? [], true);
        $home += (int)$in;
        $h .= '<a class="mbk-who' . ($in ? '' : ' off') . '" href="' . e(mbk_url('mend', ['pl' => $l['slug']])) . '">' . mbk_img(art_path('assets/img/folk/portrait/' . $f['art'] . '.png'), 48, 60)
            . '<span><b>' . e($f['name']) . '</b>' . e($in ? 'home in ' . $l['name'] : 'missed in ' . $l['name']) . '</span></a>';
    }
    $folk = mbk_folk_all()[$code];
    $met = count(array_intersect_key(mbk_folk_met($uid), array_column($folk, null, 'id')));
    return ['l' => mbk_head('Come home', $home . ' of ' . count($places)) . '<div class="mbk-whos">' . $h . '</div>',
        'r' => mbk_head('In town', $met . ' of ' . count($folk) . ' met') . mbk_tiles(mbk_folk_tiles($uid, $folk), 'faces') . '<p class="mbk-p note">' . e(mbk_region_name($code)) . ' folk like a chat, and remember what you give them.</p>'
            . mbk_btn(mbk_url('folk', ['s' => 'HUB']), 'Mossbottom folk', 'q')];
}

const MBK_FACES = 12;   // faces on a page of the Mossbottom folk: 4 x 3

function mbk_folk_hub(array $u, int $p): array
{
    $folk = mbk_folk_all()['HUB'];
    $tiles = mbk_folk_tiles((int)$u['id'], $folk);
    $met = count(array_filter($tiles, fn(array $t): bool => $t['st'] === 2));
    $spreads = max(1, (int)ceil(count($tiles) / (2 * MBK_FACES)));
    $p = min($p, $spreads);
    [$left, $right] = array_chunk(array_slice($tiles, ($p - 1) * 2 * MBK_FACES, 2 * MBK_FACES), MBK_FACES) + [[], []];
    $out = ['l' => mbk_head('Mossbottom folk', $met . ' of ' . count($folk) . ' met') . mbk_tiles($left, 'four'),
        'r' => $right ? mbk_head($spreads > 1 ? 'Page ' . $p . ' of ' . $spreads : 'And the rest of them') . mbk_tiles($right, 'four') : mbk_head('Room for more')];
    if ($p > 1) $out['prev'] = mbk_url('folk', ['s' => 'HUB', 'p' => $p - 1]);
    if ($p < $spreads) $out['next'] = mbk_url('folk', ['s' => 'HUB', 'p' => $p + 1]);
    return $out;
}

function mbk_folk_entry(array $u, array $n): array
{
    require_once __DIR__ . '/friends.php';
    $uid = (int)$u['id'];
    $met = isset(mbk_folk_met($uid)[$n['id']]);
    $part = 'HUB';
    foreach (mbk_folk_all() as $code => $rows) if (in_array($n['id'], array_column($rows, 'id'))) $part = $code;
    [$prev, $next] = mbk_around(array_column(mbk_folk_all()[$part], 'slug'), (string)$n['slug']);
    $l = mbk_head((string)$n['name'], (string)$n['species']) . '<div class="mbk-plate face' . ($met ? '' : ' off') . '">' . npc_portrait($n, 'mbk-big') . '</div>'
        . '<p class="mbk-p cap">' . e($met ? (string)$n['bio'] : 'Not met yet. Say hello when you see them.') . '</p>';
    $f = friendship($uid, (int)$n['id']);
    $pts = (int)(mbk_folk_met($uid)[$n['id']] ?? 0);
    [$lv, $goal] = [0, 1];
    foreach (FRIEND_LEVELS as $i => $fl) if ($pts >= $fl[0]) $lv = $i;
    $goal = FRIEND_LEVELS[$lv + 1][0] ?? $pts;
    $spot = q_one('SELECT name FROM town_spots WHERE id = ?', [(int)$n['fav_spot_id']]);
    $tastes = $met ? known_tastes($f, $n) : [];
    $r = mbk_head($met ? (string)FRIEND_LEVELS[$lv][1] : 'A stranger')
        . ($met ? mbk_bar($pts, max(1, $goal), $pts >= $goal ? 'Old friends' : $pts . ' of ' . $goal) : '')
        . mbk_facts([
            ['Nature', e((string)$n['personality'])],
            ['Likes to sit', $spot ? e((string)$spot['name']) : ''],
            ['Home', e($part === 'HUB' ? 'Mossbottom' : mbk_region_name($part))],
            ['Gifts', $met ? ($tastes ? implode('<br>', array_map('e', $tastes)) : 'You have not found out yet') : ''],
        ]) . ($met ? mbk_btn(url('villagers.php?id=' . (int)$n['id']), 'Visit', 'main') : mbk_btn(url('world.php'), 'Go and find them', 'q'));
    return ['l' => $l, 'r' => $r, 'prev' => $prev !== '' ? mbk_url('folk', ['e' => $prev]) : '', 'next' => $next !== '' ? mbk_url('folk', ['e' => $next]) : '', 'up' => mbk_url('folk', ['s' => $part])];
}
