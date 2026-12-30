<?php
declare(strict_types=1);

/*
 * The Folk page of the rework (villagers.php): who lives where, how they are doing, what they need, and the Long Table.
 *   folk5_people()  the people of a region, as the cards show them     folk5_panel()  one of them, with what they say, what they need and one main button
 *   folk_needs()    "Folk need": orders and errands of a region, one list; folk_need_html() draws it (the Tasks page may call it too)
 *   long_table()    36 chairs: 30 villages, 5 leads, you               folk5_post()   talk, present, errand, order; same rules as everywhere else
 * Nothing is stored here. A person's key: s<stop_folk id>, n<npcs id>, a<locations id> (away: the one a village waits for).
 */

require_once __DIR__ . '/stop_folk.php';
require_once __DIR__ . '/friends.php';
require_once __DIR__ . '/npc_life.php';
require_once __DIR__ . '/adventure.php';
require_once __DIR__ . '/world.php';
require_once __DIR__ . '/repair_leads.php';
require_once __DIR__ . '/market100.php';
require_once __DIR__ . '/town_social.php';

const FOLK5_TABS = ['MB' => 'Mossbottom', 'NA' => 'Maplewold', 'NWE' => 'Mistmoor', 'CA' => 'Maizehollow', 'CB' => 'Sunsprinkle', 'SA' => 'Rainroot'];
/** Words Wren writes when that many chairs are taken. */
const LONG_TABLE_WREN = [
    0 => 'A table with thirty-six chairs, on the square, over the crack. Marigold wipes it down every evening. There’s just one bowl out so far.',
    5 => '“Five! Marigold has got out the big ladle. I hadn’t known there was a big ladle. I think Marigold was saving it for a full table.”',
    15 => '“Fifteen, and somebody has asked for the salt from the far end. It took four people to pass it. I’ve been waiting years to see that.”',
    25 => '“Twenty-five. Everybody is talking at once and I can’t write it all down. I shut my notebook. I just want to sit and listen.”',
    35 => '“One left. No, that one’s taken. Go and wash your hands.”',
    36 => '“Thirty-six. Nobody has said anything for a while. It’s the good kind of quiet. Pass the potatoes.”',
];
const LONG_TABLE_LEAD = [
    'NA' => '“I’ll sit by the door, so I can watch the weather.”', 'NWE' => '“I’ll just perch. I’m not stopping.” That was three hours ago.', 'CA' => '“Thirty-six chairs. I came early to count them.”',
    'CB' => '“Who laid these forks like this? No, leave them. I’ll put them right.”', 'SA' => '“I shall take the head of the table! It’s round at this end? Then I shall take the round end!”',
];

// ======================= The people =======================

/** The region row of a code: ['id', 'gnomish_name']; Mossbottom has none. */
function folk5_region(string $code): array
{
    static $c = [];
    return $c[$code] ??= (q_one('SELECT id, code, gnomish_name FROM regions WHERE code = ?', [$code]) ?: ['id' => 0, 'code' => $code, 'gnomish_name' => HUB_REGION]);
}

/** The town of a tab by name, as orders and can_reach() know it. */
function folk5_town(string $code): string
{
    return $code === 'MB' ? HUB_REGION : (string)folk5_region($code)['gnomish_name'];
}

/** A card: ['key', 'name', 'img' => src, 'state' => 0-4 or -1 away, 'hearts' => 0-5, 'place', 'loc' => id, 'row', 'home' => mend_home() for away]. */
function folk5_card(string $key, string $name, string $img, int $state, int $hearts, string $place, int $loc, array $row): array
{
    return ['key' => $key, 'name' => $name, 'img' => $img, 'state' => $state, 'hearts' => $hearts, 'place' => $place, 'loc' => $loc, 'row' => $row];
}

/** The name on a card: the first, or all of it when the first alone is no name. */
function folk5_short(string $name): string
{
    $first = explode(' ', $name)[0];
    return in_array($first, ['Captain', 'Old', 'Lantern', 'Mister', 'Mrs', 'Aunt', 'Uncle', 'Granny', 'Mother', 'Miller', 'Grandpa', 'The', 'Sir', 'Mr', 'Auntie', 'Keeper', 'Beaver', 'Gaffer', 'Early'], true) ? $name : $first;
}

function folk5_npc_img(array $n): string
{
    require_once __DIR__ . '/items.php';
    $img = trim((string)($n['image'] ?? ''));
    if ($img !== '' && !str_contains($img, '..') && is_file(APP_ROOT . '/' . $img)) return url($img);
    $p = ph_path('npc-' . (string)$n['slug']);
    return $p === '' ? '' : url($p);
}

function folk5_folk_card(int $uid, array $f, array $loc): array
{
    $art = stop_folk_art($f, 'portrait');
    if ($art === '' && !str_contains($sp = strtolower(str_replace(' ', '-', trim((string)$f['species']))), '.') && is_file(APP_ROOT . '/assets/img/npc25/' . $sp . '-front.png')) $art = 'assets/img/npc25/' . $sp . '-front.png';   // the beaver, two crabs and the scarecrow have a walk strip and no portrait (folk5.css shows its first frame)
    return folk5_card('s' . (int)$f['id'], (string)$f['name'], $art === '' ? '' : url($art), folk_state($f, $uid), friend_hearts(stop_friend_points($uid, (int)$f['id']), STOP_FRIEND_HEARTS), (string)$loc['name'], (int)$loc['id'], $f);
}

function folk5_npc_card(int $uid, array $n, string $town, int $loc): array
{
    return folk5_card('n' . (int)$n['id'], (string)$n['name'], folk5_npc_img($n), folk_state($n, $uid), friend_hearts((int)friendship($uid, (int)$n['id'])['points']), $town, $loc, $n);
}

/** The people of a tab: the lead, then each village's own (who looks after it, who came home or is still away, the neighbours), then the town. */
function folk5_people(array $u, string $code): array
{
    $uid = (int)$u['id'];
    $out = [];
    if ($code === 'MB') {
        foreach (q("SELECT n.* FROM npcs n LEFT JOIN locations l ON l.id = n.home_location_id WHERE n.active = 1 AND (l.id IS NULL OR l.region_id IS NULL) ORDER BY n.traveller IS NOT NULL, n.id")->fetchAll() as $n) $out[] = folk5_npc_card($uid, $n, HUB_REGION, (int)$n['home_location_id']);
        return $out;
    }
    $rid = (int)folk5_region($code)['id'];
    $town = q_one("SELECT * FROM locations WHERE region_id = ? AND kind = 'market' LIMIT 1", [$rid]);
    $npcs = q('SELECT n.* FROM npcs n JOIN locations l ON l.id = n.home_location_id WHERE n.active = 1 AND n.traveller IS NULL AND l.region_id = ? ORDER BY n.slug = ? DESC, n.id', [$rid, R5_LEAD[$code]])->fetchAll();
    $cards = array_map(fn(array $n): array => folk5_npc_card($uid, $n, FOLK5_TABS[$code], (int)($town['id'] ?? 0)), $npcs);
    if ($cards) $out[] = array_shift($cards);
    foreach (mend_places_of($code) as $id => $loc) {
        if ($loc['kind'] !== 'village') continue;
        $folk = stop_folk_of($loc);
        if (!$folk) continue;
        $out[] = folk5_folk_card($uid, $folk[0], $loc);
        $home = array_values(array_filter($folk, fn(array $f): bool => (int)$f['slot'] === FOLK_HOME_SLOT));
        if ($home) $out[] = folk5_folk_card($uid, $home[0], $loc);
        elseif (($h = mend_home($loc))['art'] !== '') {
            $rel = 'assets/img/folk/portrait/' . $h['art'] . '.png';
            $out[] = folk5_card('a' . $id, $h['name'], is_file(APP_ROOT . '/' . $rel) ? url($rel) : '', -1, 0, (string)$loc['name'], (int)$id, $h);
        }
        foreach (array_slice($folk, 1) as $f) if ((int)$f['slot'] !== FOLK_HOME_SLOT) $out[] = folk5_folk_card($uid, $f, $loc);
    }
    return array_merge($out, $cards);
}

/** The tab a person is on: 'n12' => 'MB'. '' = nobody. */
function folk5_tab_of(string $key): string
{
    $id = (int)substr($key, 1);
    $rid = match ($key[0] ?? '') {
        'n' => q_one('SELECT l.region_id AS r FROM npcs n LEFT JOIN locations l ON l.id = n.home_location_id WHERE n.id = ? AND n.active = 1', [$id]),
        's' => q_one('SELECT l.region_id AS r FROM stop_folk f JOIN locations l ON l.id = f.location_id WHERE f.id = ?', [$id]),
        'a' => q_one('SELECT region_id AS r FROM locations WHERE id = ?', [$id]),
        default => null,
    };
    return $rid ? (mend_code((int)$rid['r']) ?: 'MB') : '';
}

// ======================= What they need =======================

/** One need: [picture HTML, name, qty, have, where]. */
function folk5_need(int $uid, string $slug, int $qty, int $have, string $where): array
{
    require_once __DIR__ . '/items.php';
    mend_load();
    $id = $slug === '' ? 0 : item_id_by_slug($slug);
    $it = $id ? q_one('SELECT * FROM items WHERE id = ?', [$id]) : null;
    return [$it ? item_icon($it, 'md') : '<img src="' . e(url('assets/img/ico/ico-basket.png')) . '" width="32" height="32" alt="">', ucfirst((string)($it['name'] ?? ($slug === '' ? '' : mend_need_name($slug)))), $qty, $have, $where];
}

/**
 * "Folk need": the orders of a town and the errands of its villages, one list. Each: ['key' => who, 'name', 'img', 'place', 'needs' => [folk5_need, ...], 'say', 'pay', 'days' => left or 0,
 * 'ready' => can be done now, 'here' => the gnome is there, 'do' => order|errand|deliver, 'id' => errand id, 'label', 'loc'].
 */
function folk_needs(array $u, string $code): array
{
    $uid = (int)$u['id'];
    $out = [];
    if (rw_fn('level_has') && !level_has($u, 'folk_need') || $code !== 'MB' && !mend_region_open($uid, $code)) return $out;
    $town = folk5_town($code);
    $at = (int)player_node($u)['id'];
    foreach (setting('orders_on') === '1' ? orders_board($town) : [] as ['npc' => $n, 'o' => $o]) {
        if (order_done($uid, (int)$n['id'], $o['cycle'])) continue;
        $c = order_check($uid, $o);
        $slug = $o['item_id'] > 0 ? (string)q_val('SELECT slug FROM items WHERE id = ?', [$o['item_id']]) : '';
        $need = folk5_need($uid, $slug, (int)$o['qty'], (int)$c['have'], $slug !== '' ? mend_where($slug) : '');
        if ($slug === '') $need[1] = $o['item_name'];
        if ($o['bar'] !== '') $need[4] = trim($o['bar'] . ($need[4] !== '' ? ', ' . $need[4] : ''));
        $out[] = ['key' => 'n' . (int)$n['id'], 'name' => $n['name'], 'img' => folk5_npc_img($n), 'place' => FOLK5_TABS[$code], 'needs' => [$need], 'say' => trim((string)$o['text'], '“”'), 'pay' => (int)$o['coins'], 'days' => (int)$o['days_left'],
            'ready' => $c['enough'], 'here' => can_reach($u, $town), 'do' => 'order', 'id' => 0, 'label' => 'Hand it over', 'loc' => $code === 'MB' ? 0 : (int)q_val("SELECT id FROM locations WHERE region_id = ? AND kind = 'market' LIMIT 1", [(int)folk5_region($code)['id']])];
    }
    if ($code === 'MB') return $out;
    $carry = stop_errands_active($uid);
    foreach (mend_places_of($code) as $id => $loc) {
        if ($loc['kind'] !== 'village' || folk_place_state($uid, $loc) < 2) continue;   // somebody with no walls yet needs walls: that is the mend
        foreach (stop_folk_of($loc) as $f) if ($e = folk5_errand($u, $loc, $f, $at, $carry)) { $out[] = $e; break; }
    }
    usort($out, fn(array $a, array $b): int => [$b['ready'] && $b['here'], $b['ready']] <=> [$a['ready'] && $a['here'], $a['ready']]);
    return $out;
}

/** The errand of one villager as a folk_needs() row: what they ask for today, or what you carry for or from them. Null = nothing. */
function folk5_errand(array $u, array $loc, array $f, int $at, ?array $carry = null): ?array
{
    $uid = (int)$u['id'];
    $fid = (int)$f['id'];
    $art = stop_folk_art($f, 'portrait');
    $row = ['key' => 's' . $fid, 'name' => $f['name'], 'img' => $art === '' ? '' : url($art), 'place' => $loc['name'], 'needs' => [], 'say' => '', 'pay' => 0, 'days' => 0, 'ready' => false, 'here' => $at === (int)$loc['id'], 'do' => 'errand', 'id' => 0, 'label' => '', 'loc' => (int)$loc['id']];
    foreach ($carry ?? stop_errands_active($uid) as $e) {
        if ((int)$e['target_folk_id'] === $fid) return ['say' => 'Is that for me? From ' . $e['giver'] . '?', 'pay' => (int)$e['coins'], 'ready' => true, 'do' => 'deliver', 'id' => (int)$e['id'], 'label' => 'Hand it over', 'days' => max(0, hollow_day_number((string)$e['expires_day']) - hollow_day_number(gclock_my_date()) + 1)] + $row;
        if ((int)$e['folk_id'] === $fid) return null;
    }
    $o = stop_errand_offer($u, $loc, $f);
    if (!$o || isset($o['taken'])) return null;
    if ($o['kind'] === 'fetch') {
        $have = (int)q_val('SELECT qty FROM user_items WHERE user_id = ? AND item_id = ?', [$uid, (int)$o['item']['id']]);
        $slug = (string)($o['item']['slug'] ?? q_val('SELECT slug FROM items WHERE id = ?', [(int)$o['item']['id']]));
        return ['needs' => [folk5_need($uid, $slug, (int)$o['qty'], $have, mend_where($slug))], 'say' => 'If you had some ' . strtolower((string)$o['item']['name']) . ' over, it would not go to waste here.', 'pay' => (int)$o['coins'], 'ready' => $have >= $o['qty'], 'label' => 'Hand it over'] + $row;
    }
    return ['say' => ($o['kind'] === 'escort' ? 'Would you take ' : 'Could you carry ') . $o['thing'] . ' to ' . $o['target']['name'] . ' in ' . $o['target_place'] . '?', 'pay' => (int)$o['coins'], 'ready' => true, 'label' => 'I’ll take it'] + $row;
}

/** What the next step of a village's mend asks, for the one who looks after it: ['title', needs]. Null when the place is whole. */
function folk5_mend_need(int $uid, array $loc): ?array
{
    if (!mend_stop($loc)) return null;
    $s = mend_state($uid, (int)$loc['id'])['next'];
    if (!$s) return null;
    $needs = array_map(fn(array $n): array => folk5_need($uid, (string)$n[0], (int)$n[1], (int)$n[2], (string)$n[3]), $s['needs']);
    $title = ['clear' => 'A hand with the rubble', 'build' => 'Walls, and a roof on them', 'stock' => 'Something on the shelves', 'home' => mend_home($loc)['name'] . ' back at the table'][$s['key']];
    return [$title, $needs, $s];
}

function folk5_need_rows(array $needs): string
{
    $h = '';
    foreach ($needs as [$pic, $name, $qty, $have, $where]) $h .= '<li class="' . ($have >= $qty ? 'ok' : '') . '"><span class="ni">' . $pic . '</span><span class="nt"><b>' . e($name) . '</b>' . ($where !== '' ? '<small>' . e($where) . '</small>' : '') . '</span><b class="nq">' . min($have, 9999) . '/' . $qty . '</b></li>';
    return $h === '' ? '' : '<ul class="fneeds">' . $h . '</ul>';
}

// ======================= One person =======================

function folk5_link(array $q): string
{
    return e(url('villagers.php?' . http_build_query($q)));
}

function folk5_go(int $locId, string $name): string
{
    $rid = (int)q_val('SELECT region_id FROM locations WHERE id = ?', [$locId]);
    return '<a class="f5btn" href="' . e(url($rid ? 'world.php?tab=map&r=' . $rid . '&at=' . $locId . '#regionmap' : 'here.php?hub=1')) . '">Go to ' . e($name) . '</a>';
}

function folk5_form(string $tab, string $who, string $do, string $label, array $more = [], bool $main = true, bool $off = false): string
{
    $h = '<form method="post" action="' . e(url('villagers.php')) . '" data-f5>' . csrf_field();
    foreach (['do' => $do, 'who' => $who, 'tab' => $tab] + $more as $k => $v) $h .= '<input type="hidden" name="' . e((string)$k) . '" value="' . e((string)$v) . '">';
    return $h . '<button class="f5btn' . ($main ? '' : ' alt') . '"' . ($off ? ' disabled' : '') . '>' . e($label) . '</button></form>';
}

function folk5_face(array $c, string $cls = ''): string
{
    $st = $c['state'] < 0 ? 'away' : (string)$c['state'];
    return '<span class="fface fst-' . $st . ' ' . $cls . '">' . ($c['img'] !== '' ? '<img src="' . e($c['img']) . '" width="80" height="100" alt="" loading="lazy">' : '<i class="noface"></i>') . '</span>';
}

/** The right-hand side: one person. $say: what they just said (after a talk). */
function folk5_panel(array $u, string $code, array $c, string $say = '', bool $gift = false): string
{
    $uid = (int)$u['id'];
    $row = $c['row'];
    $kind = $c['key'][0];
    $loc = $c['loc'] ? folk_state_loc($c['loc']) : null;
    $head = '<div class="fwho">' . folk5_face($c, 'big') . '<div><h2>' . e($c['name']) . '</h2>';
    if ($kind === 'a') {
        return '<div class="fpanel" data-who="' . e($c['key']) . '">' . $head . '<p class="frole">' . e(ucfirst((string)$row['who'])) . '</p><p class="fstate">Not home yet</p></div></div>'
            . '<p class="fnote">Last seen ' . e((string)$row['where']) . '.</p>'
            . '<div class="facts">' . folk5_go($c['loc'], $c['place']) . '</div></div>';
    }
    $folk = $kind === 's';
    $today = gclock_my_date();
    $f = $folk ? (q_one('SELECT * FROM stop_friend WHERE user_id = ? AND folk_id = ?', [$uid, (int)$row['id']]) ?: ['last_talk' => null, 'last_gift' => null]) : friendship($uid, (int)$row['id']);
    $at = (int)player_node($u)['id'];
    $away = $folk ? stop_folk_away($row) : gclock_npc_away('n' . (int)$row['id']);
    $here = !$away && ($folk ? $at === $c['loc'] : npc_here($u, (int)$row['id']));
    $role = $folk ? ((int)$row['slot'] === FOLK_HOME_SLOT ? ucfirst((string)mend_home($loc)['who']) : (string)$row['role']) : (isset(array_flip(R5_LEAD)[$row['slug']]) ? 'Looks after ' . mend_region_name($code) : (string)$row['species']);
    [$word, $means] = FOLK_STATES[$c['state']];
    $off = $folk ? 0 : friend_level((int)$f['points'])['discount'];
    $h = '<div class="fpanel" data-who="' . e($c['key']) . '">' . $head . '<p class="frole">' . e($role . ($folk ? ', ' . $c['place'] : '')) . '</p>'
        . '<p class="fstate fst-' . $c['state'] . '" title="' . e($means) . '"><b>' . e($word) . '</b></p>' . hearts_html($c['hearts']) . ($off ? '<span class="foff">' . $off . '% off</span>' : '') . '</div></div>';
    if ($gift && $here && $f['last_gift'] !== $today) return $h . folk5_gifts($u, $code, $c, $f) . '</div>';
    if ($say === '') $say = $away ? '' : folk5_line($u, $row, $loc, $folk, $c['state']);
    if ($say !== '') $h .= '<blockquote class="fsay">' . e(trim($say, '“”')) . '</blockquote>';
    $need = $folk ? folk5_errand($u, $loc, $row, $at) : (array_values(array_filter(folk_needs($u, $code), fn(array $n): bool => $n['key'] === $c['key']))[0] ?? null);
    if ($folk && rw_fn('level_has') && !level_has($u, 'folk_need')) $need = null;
    $main = '';
    $first = $folk ? stop_folk_of($loc)[0] ?? null : null;
    if ($first && (int)$first['id'] === (int)$row['id'] && ($m = folk5_mend_need($uid, $loc))) {   // the mend comes before anything else they could ask for
        $h .= '<h3>Needs: ' . e($m[0]) . '</h3>' . folk5_need_rows($m[1]);
        $need = null;
        if ($at === $c['loc']) $main = '<a class="f5btn" href="' . e(url('here.php')) . '">Help out</a>';
    } elseif (!$folk && isset(R5_LEAD[$code]) && $row['slug'] === R5_LEAD[$code] && ($t = lead_region_need($uid, $code)) !== '') {
        $h .= '<h3>Next for ' . e(mend_region_name($code)) . '</h3><p class="fnote">' . e($t) . '</p>';
    }
    if ($need) {
        $h .= '<h3>Needs' . ($need['days'] ? ' <small>' . $need['days'] . ($need['days'] === 1 ? ' day' : ' days') . ' left</small>' : '') . '<span class="fpay">' . e(number_format($need['pay'])) . ' ' . e((string)setting('currency_name')) . '</span></h3>'
            . ($need['needs'] ? folk5_need_rows($need['needs']) : '<p class="fnote">“' . e($need['say']) . '”</p>');
        if ($need['ready'] && $here) $main = folk5_form($code, $c['key'], $need['do'], $need['label'], $need['id'] ? ['errand' => $need['id']] : []);
    }
    if (!$folk && !$need && ($likes = known_tastes($f, $row))) $h .= '<h3>Likes</h3><p class="fnote">' . implode('<br>', array_map(e(...), $likes)) . '</p>';
    $acts = '';
    if ($here) {
        $talked = $f['last_talk'] === $today;
        if ($main !== '') $acts .= $main;
        if (!$talked || $main === '') $acts .= folk5_form($code, $c['key'], 'chat', $talked ? 'Talked today' : 'Talk', [], $main === '', $talked);
        if ($f['last_gift'] !== $today) $acts .= '<a class="f5btn alt" data-f5 href="' . folk5_link(['tab' => $code, 'who' => $c['key'], 'gift' => 1]) . '">Give a present</a>';
        else $acts .= '<span class="fdone">Present given today</span>';
    } elseif ($away) $acts = '<p class="fnote">Visiting family today. Back after you sleep.</p>';
    elseif ($folk || !can_reach($u, folk5_town($code))) $acts = folk5_go($c['loc'], $folk ? $c['place'] : 'town');
    else $acts = '<p class="fnote">Now ' . e((string)npc_now($row)['what']) . '. Try again later in the day.</p>';
    return $h . '<div class="facts">' . $acts . '</div></div>';
}

/** What somebody says when you look their way. Costs nothing and gives nothing; the same words all day. */
function folk5_line(array $u, array $row, ?array $loc, bool $folk, int $state): string
{
    if ($folk) return stop_chat_line($u, $loc, $row);
    $l = folk_line((int)$u['id'], $row, $state);
    $pool = TALK_LINES[(string)$row['personality']] ?? TALK_LINES['Cheerful'];
    return $l !== '' ? $l : $pool[crc32($row['slug'] . gclock_my_date()) % count($pool)];
}

/** What is in the satchel, as presents: the known favourites first. */
function folk5_gifts(array $u, string $code, array $c, array $f): string
{
    require_once __DIR__ . '/items.php';
    $rows = stop_giftable((int)$u['id']);
    $mark = [];
    if ($c['key'][0] === 'n') {
        $known = json_decode((string)($f['known'] ?? '[]'), true) ?: [];
        $t = npc_tastes($c['row']);
        foreach ($rows as $r) $mark[(int)$r['id']] = (int)$r['id'] === $t['loved'] && in_array('loved', $known, true) ? 2 : (in_array('like:' . $r['category'], $known, true) ? 1 : (in_array('dislike:' . $r['category'], $known, true) ? -1 : 0));
    } else foreach ($rows as $r) $mark[(int)$r['id']] = in_array($r['category'], ['food', 'flower', 'produce', 'arrangement'], true) ? 1 : 0;
    usort($rows, fn(array $a, array $b): int => $mark[(int)$b['id']] <=> $mark[(int)$a['id']] ?: strcmp($a['name'], $b['name']));
    $h = '';
    foreach (array_slice($rows, 0, 60) as $r) $h .= '<button name="item_id" value="' . (int)$r['id'] . '" class="fgift m' . $mark[(int)$r['id']] . '" aria-label="' . e($r['name'] . ', you have ' . $r['qty'] . ['', ', they like these', ', their favourite'][max(0, $mark[(int)$r['id']])]) . '" title="' . e($r['name']) . '">' . item_icon($r, 'md') . '<b>' . (int)$r['qty'] . '</b></button>';
    return '<h3 class="fback">Which one?<a class="f5btn alt" data-f5 href="' . folk5_link(['tab' => $code, 'who' => $c['key']]) . '">Back</a></h3>' . ($h === '' ? '<p class="fnote">There is nothing in your satchel to give.</p>' : '<form method="post" action="' . e(url('villagers.php')) . '" data-f5 class="fgifts">' . csrf_field()
        . '<input type="hidden" name="do" value="present"><input type="hidden" name="who" value="' . e($c['key']) . '"><input type="hidden" name="tab" value="' . e($code) . '">' . $h . '</form>');
}

/** A button of the page: [ok, message, what they said]. */
function folk5_post(array $u, array $in): array
{
    $who = (string)($in['who'] ?? '');
    $id = (int)substr($who, 1);
    $do = (string)($in['do'] ?? '');
    if (($who[0] ?? '') === 'n') {
        [$ok, $msg] = match ($do) {
            'chat' => npc_talk($u, $id),
            'present' => npc_gift($u, $id, (int)($in['item_id'] ?? 0)),
            'order' => order_deliver($u, $id, folk5_town((string)($in['tab'] ?? 'MB'))),
            default => [false, 'That button does nothing.'],
        };
    } else {
        $loc = player_node($u);
        $f = q_one('SELECT * FROM stop_folk WHERE id = ? AND active = 1', [$id]);
        if (!$f || (int)$f['location_id'] !== (int)$loc['id'] || !in_array($id, array_map(fn(array $x): int => (int)$x['id'], stop_folk_of($loc)), true)) return [false, 'They’re not here.', ''];
        if (active_expedition((int)$u['id'])) return [false, 'Finish your walk first.', ''];
        [$ok, $msg] = match ($do) {
            'chat' => stop_chat($u, $loc, $id),
            'present' => stop_gift($u, $loc, $id, (int)($in['item_id'] ?? 0)),
            'errand' => stop_errand_accept($u, $loc, $id),
            'deliver' => stop_errand_deliver($u, $loc, (int)($in['errand'] ?? 0)),
            default => [false, 'That button does nothing.'],
        };
    }
    $say = $ok && preg_match('/“(.+?)”/u', $msg, $m) ? $m[1] : '';
    if ($say !== '' && $do === 'chat') {   // the words go in the bubble, the rest in the note
        $msg = (string)preg_replace('/.*“.+?”\s*/u', '', $msg, 1);
        $msg = trim($msg, ' ()') === '' ? '' : ucfirst(trim(strtr($msg, ['(' => '', ')' => ''])));
    }
    return [$ok, (string)preg_replace('/💛 \+(\d+)/u', '+$1 friendship', $msg), $say];
}

// ======================= The Long Table =======================

/** The 36 chairs, in order: ['code', 'name', 'who', 'img', 'taken', 'say']. The last is yours. $full: everybody is seated (the last supper needs five lamps, not thirty homes). */
function long_table(int $uid, bool $full = false): array
{
    $out = [];
    $full = $full || long_table_supper($uid);
    foreach (R5 as $code) {
        $places = array_filter(mend_places_of($code), fn(array $l): bool => $l['kind'] === 'village');
        $done = mend_done_map($uid, array_keys($places));
        foreach ($places as $id => $loc) {
            $h = mend_home($loc);
            $in = $full || in_array('home', $done[$id] ?? [], true);
            $rel = 'assets/img/folk/portrait/' . $h['art'] . '.png';
            $out[] = ['code' => $code, 'name' => $h['name'], 'who' => $loc['name'], 'img' => $h['art'] !== '' && is_file(APP_ROOT . '/' . $rel) ? url($rel) : '', 'taken' => $in, 'say' => $in ? $h['name'] . ', ' . $h['who'] . '. ' . $h['door'] : 'Nobody sits here yet.'];
        }
        $n = q_one('SELECT * FROM npcs WHERE slug = ?', [R5_LEAD[$code]]);
        $in = $n && ($full || mend_lamp_lit($uid, $code));
        $out[] = ['code' => $code, 'name' => (string)($n['name'] ?? ''), 'who' => 'Looks after ' . mend_region_name($code), 'img' => $n ? folk5_npc_img($n) : '', 'taken' => $in, 'say' => $in ? $n['name'] . ': ' . LONG_TABLE_LEAD[$code] : 'Nobody yet.'];
    }
    $n = count(array_filter($out, fn(array $c): bool => $c['taken']));
    if ($n >= 35) require_once __DIR__ . '/gnome25.php';
    $out[] = ['code' => 'you', 'name' => 'You', 'who' => '', 'img' => $n >= 35 && ($me = q_one('SELECT * FROM users WHERE id = ?', [$uid])) ? gnome25_url($me) : '', 'taken' => $n >= 35, 'say' => $n >= 35 ? '“Sit. That one’s yours.”' : 'Wren says this one is taken. She won’t say who by.'];
    return $out;
}

/** Has the last chapter's supper been held? Then nobody is missing from the table, whatever is still unmended. */
function long_table_supper(int $uid): bool
{
    return (bool)q_val("SELECT 1 FROM user_quests j JOIN quest_chapters c ON c.id = j.chapter_id WHERE j.user_id = ? AND c.slug = 'the-long-table' AND j.done_at IS NOT NULL", [$uid]);
}

/** How many chairs are taken. */
function long_table_count(int $uid): int
{
    return count(array_filter(long_table($uid), fn(array $c): bool => $c['taken']));
}

/** What stands under the table now: the last thing Wren wrote. */
function long_table_line(int $n): string
{
    $l = '';
    foreach (LONG_TABLE_WREN as $at => $t) if ($n >= $at) $l = $t;
    return $n > 0 && $n < 5 ? 'Marigold has put out ' . ($n === 1 ? 'a second bowl. There is still plenty of room.' : 'more bowls. There are still a lot of empty chairs.') : $l;
}

/** The table, 9 chairs in a row, two rows on each side. */
function long_table_html(int $uid): string
{
    $chairs = long_table($uid);
    $n = count(array_filter($chairs, fn(array $c): bool => $c['taken']));
    $h = '<section class="ltable" aria-label="The Long Table">';
    foreach (array_chunk($chairs, 9) as $i => $row) {
        if ($i === 2) $h .= '<div class="ltop"><b>The Long Table: ' . $n . ' of 36 chairs</b><p data-ltsay aria-live="polite">' . e(long_table_line($n)) . '</p></div>';
        $h .= '<div class="lrow">';
        foreach ($row as $c) $h .= '<button type="button" class="lchair' . ($c['taken'] ? ' in' : '') . ($c['code'] === 'you' ? ' you' : '') . '" data-say="' . e($c['say']) . '" aria-label="' . e($c['taken'] ? $c['name'] : ($c['code'] === 'you' ? 'The last chair' : 'An empty chair')) . '">'
            . ($c['taken'] && $c['img'] !== '' ? '<img src="' . e($c['img']) . '" width="80" height="100" alt="">' : '<i></i>') . '</button>';
        $h .= '</div>';
    }
    return $h . '</section>';
}

/** The table in short, with a way to it, for Mossbottom's Here page. */
function long_table_card(int $uid): string
{
    $chairs = long_table($uid);
    $in = array_values(array_filter($chairs, fn(array $c): bool => $c['taken'] && $c['img'] !== ''));
    $faces = '';
    foreach (array_slice(array_reverse($in), 0, 5) as $c) $faces .= '<img src="' . e($c['img']) . '" width="32" height="40" alt="">';
    for ($i = count($in); $i < 5; $i++) $faces .= '<i></i>';
    return folk5_assets() . '<a class="ltcard" href="' . e(url('villagers.php?tab=table')) . '"><span class="ltfaces">' . $faces . '</span><b>The Long Table: ' . count(array_filter($chairs, fn(array $c): bool => $c['taken'])) . ' of 36 chairs</b></a>';
}

function folk5_assets(): string
{
    static $done = false;
    if ($done) return '';
    $done = true;
    return '<link rel="stylesheet" href="' . e(url('assets/folk5.css?v=' . APP_VERSION)) . '"><script src="' . e(url('assets/folk5.js?v=' . APP_VERSION)) . '" defer></script>';
}

// ======================= The page =======================

/** The "Folk need" list of a region (empty string = nothing asked). */
function folk_need_html(array $u, string $code): string
{
    $uid = (int)$u['id'];
    if (rw_fn('level_has') && !level_has($u, 'folk_need')) return '<p class="fempty">At level 3, folk start asking you for things.</p>';
    $rows = folk_needs($u, $code);
    if (!$rows) return '<p class="fempty">Nobody needs a thing today. Ask again after a sleep.</p>';
    $h = '';
    foreach ($rows as $r) {
        $n = $r['needs'][0] ?? null;
        $h .= '<li class="fask' . ($r['ready'] ? ' ready' : '') . '"><a class="fface" data-f5 href="' . folk5_link(['tab' => $code, 'who' => $r['key']]) . '" aria-label="' . e($r['name']) . '">' . ($r['img'] !== '' ? '<img src="' . e($r['img']) . '" width="80" height="100" alt="">' : '<i class="noface"></i>') . '</a>'
            . '<span class="ft"><b>' . e($r['name']) . '</b><small>' . e($r['place'] . ($r['days'] ? ', ' . $r['days'] . ($r['days'] === 1 ? ' day' : ' days') . ' left' : '')) . '</small>' . ($n ? '' : '<small>' . e($r['say']) . '</small>') . '</span>'
            . ($n ? '<span class="fitem">' . $n[0] . '<span><b>' . e($n[1]) . '</b><small>' . e($n[4]) . '</small></span><b class="nq' . ($n[3] >= $n[2] ? ' ok' : '') . '">' . min(999, $n[3]) . '/' . $n[2] . '</b></span>' : '')
            . '<span class="fpay">' . e(number_format($r['pay'])) . '<img src="' . e(url('assets/img/ico/ico-petal.png')) . '" width="16" height="16" alt=" ' . e((string)setting('currency_name')) . '"></span>'
            . ($r['here'] && $r['ready'] ? folk5_form($code, $r['key'], $r['do'], $r['label'], ['back' => 'need'] + ($r['id'] ? ['errand' => $r['id']] : [])) : ($r['here'] ? '<span class="fdone">Not yet</span>' : folk5_go($r['loc'], $code === 'MB' ? 'town' : ($r['do'] === 'order' ? 'town' : $r['place'])))) . '</li>';
    }
    return '<ul class="fasks">' . $h . '</ul>';
}

/** The whole page. $get: tab (a region, 'table'), who, view=need, gift. */
function folk5_page(array $u, array $get): string
{
    $uid = (int)$u['id'];
    $who = (string)($get['who'] ?? (isset($get['id']) ? 'n' . (int)$get['id'] : ''));
    $tab = (string)($get['tab'] ?? '');
    $at = player_node($u);
    if ($who !== '' && ($t = folk5_tab_of($who)) !== '') $tab = $t;
    if ($tab !== 'table' && !isset(FOLK5_TABS[$tab])) $tab = mend_code((int)($at['region_id'] ?? 0)) ?: 'MB';
    $view = $tab === 'table' ? 'table' : (($get['view'] ?? '') === 'need' ? 'need' : 'folk');
    $code = $tab === 'table' ? 'MB' : $tab;
    $open = $code === 'MB' || mend_region_open($uid, $code);
    $say = (string)($_SESSION['f5_say'] ?? '');
    [$did, $ok] = $_SESSION['f5_did'] ?? ['', true];
    unset($_SESSION['f5_say'], $_SESSION['f5_did']);
    $did = $did === '' ? '' : '<p class="fdid' . ($ok ? '' : ' err') . '" role="status">' . e($did) . '</p>';
    $h = folk5_assets() . '<div class="f5" data-f5root><nav class="f5tabs" aria-label="Regions">';
    foreach (FOLK5_TABS as $k => $name) {
        $dark = $k !== 'MB' && !mend_region_open($uid, $k);
        $h .= '<a data-f5 href="' . folk5_link(['tab' => $k] + ($view === 'need' ? ['view' => 'need'] : [])) . '" class="' . ($k === $tab ? 'on' : '') . ($dark ? ' dark' : '') . '"' . ($k === $tab ? ' aria-current="page"' : '') . '>' . ($dark ? '<img src="' . e(url('assets/img/ico/ico-lock.png')) . '" width="16" height="16" alt="Dark: ">' : '') . e($name) . '</a>';
    }
    $h .= '</nav><nav class="f5views" aria-label="Show">'
        . '<a data-f5 href="' . folk5_link(['tab' => $code]) . '" class="' . ($view === 'folk' ? 'on' : '') . '"><img src="' . e(url('assets/img/ico/ico-people.png')) . '" width="24" height="24" alt="">Folk</a>'
        . '<a data-f5 href="' . folk5_link(['tab' => $code, 'view' => 'need']) . '" class="' . ($view === 'need' ? 'on' : '') . '"><img src="' . e(url('assets/img/ico/ico-basket.png')) . '" width="24" height="24" alt="">Folk need</a>'
        . '<a data-f5 href="' . folk5_link(['tab' => 'table']) . '" class="' . ($view === 'table' ? 'on' : '') . '"><img src="' . e(url('assets/img/ico/ico-chair.png')) . '" width="24" height="24" alt="">Table</a></nav>';
    if ($view === 'table') return $h . '<div class="f5main wide">' . long_table_html($uid) . '</div></div>';
    if (!$open) return $h . '<div class="f5main wide"><p class="fempty">' . e(mend_dark_line($code)) . '</p></div></div>';
    if ($view === 'need') return $h . '<div class="f5main wide">' . $did . folk_need_html($u, $code) . '</div></div>';
    $people = folk5_people($u, $code);
    $sel = null;
    foreach ($people as $c) if ($c['key'] === $who) $sel = $c;
    if (!$sel) foreach ($people as $c) if ($c['key'][0] === 's' && $c['loc'] === (int)$at['id']) { $sel = $c; break; }   // whoever stands next to you
    $sel ??= $people[0] ?? null;
    $h .= '<div class="f5main"><ul class="fgrid">';
    foreach ($people as $c) {
        $word = $c['state'] < 0 ? 'Not home yet' : FOLK_STATES[$c['state']][0];
        $h .= '<li><a data-f5 href="' . folk5_link(['tab' => $code, 'who' => $c['key']]) . '" class="fcard' . ($sel && $sel['key'] === $c['key'] ? ' on' : '') . '" aria-label="' . e($c['name'] . ', ' . $c['place'] . '. ' . $word) . '">' . folk5_face($c)
            . '<b>' . e(folk5_short($c['name'])) . '</b><small>' . e($code === 'MB' ? $word : $c['place']) . '</small>' . ($c['hearts'] > 0 ? '<span class="fh"><img src="' . e(url('assets/img/ico/ico-heart-red.png')) . '" width="16" height="16" alt="">' . $c['hearts'] . '</span>' : '') . '</a></li>';
    }
    return $h . '</ul></div><aside class="f5side" aria-live="polite">' . $did . ($sel ? folk5_panel($u, $code, $sel, $say, !empty($get['gift'])) : '') . '</aside></div>';
}
