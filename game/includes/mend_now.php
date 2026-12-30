<?php
declare(strict_types=1);

/*
 * The page behind the rail's Mend button (mending.php, assets/mend5.css): what is being mended, where, and what is still missing.
 * It only reads: its buttons lead to the mend sheet (here.php?mend=1) or to the way there (world.php?go=ID).
 */

require_once __DIR__ . '/mend_view.php';

/** Places with work left in the open regions, the gnome's own region first; in a region those begun come first. [['loc', 'p', 'm'], ...] */
function mend_now_places(array $u): array
{
    $uid = (int)$u['id'];
    $here = mend_code((int)(player_node($u)['region_id'] ?? 0));
    $out = [];
    foreach (array_unique(array_filter(array_merge([$here], R5))) as $code) {
        if (!mend_region_open($uid, $code)) continue;
        $rows = [];
        foreach (mend_places_of($code) as $loc) {
            $p = mend_place($loc); $m = mend_view_state($uid, $loc, $p);
            if (!$m['finished']) $rows[] = ['loc' => $loc, 'p' => $p, 'm' => $m];
        }
        usort($rows, fn(array $a, array $b): int => (int)($b['m']['done'] > 0) <=> (int)($a['m']['done'] > 0));
        $out = array_merge($out, $rows);
    }
    return $out;
}

/** The next thing at a place in a few words: "Clear the rubble", "Fetch Plum in Poppyburrow", "Ready to build". */
function mend_now_word(array $m, array $loc): string
{
    if (!$m['next']) return $m['why'];
    if (isset($m['next']['stage'])) return (string)$m['next']['title'];
    $w = [];
    foreach ($m['steps'] as $k => $s) {
        if ($k === 'home') $w[] = $s['to'] ? 'fetch ' . explode(' ', mend_home($loc)['name'])[0] . ' from ' . $s['to'][2] : ($s['needs'] && !$s['ready'] ? 'look for what ' . explode(' ', mend_home($loc)['name'])[0] . ' misses' : 'bring ' . explode(' ', mend_home($loc)['name'])[0] . ' home');
        else $w[] = $k === 'clear' ? 'clear the rubble' : ($s['ready'] ? ($k === 'build' ? 'ready to build' : 'ready to stock') : ($k === 'build' ? 'gather for the build' : 'fill the larder'));
    }
    return ucfirst(implode(', or ', $w));
}

/** What is still missing at a place, as small chips: the thing and how many. */
function mend_now_missing(array $u, array $m): string
{
    require_once __DIR__ . '/items.php';
    $h = '';
    foreach ($m['steps'] as $s) {
        if (($s['kind']['kind'] ?? '') === 'game' && ($s['kind']['state'] ?? 0) === 0) continue;   // a game or a thing: the sheet tells
        foreach ($s['needs'] as [$slug, $n, $have]) {
            if ($have >= $n) continue;
            $it = q_one('SELECT * FROM items WHERE slug = ?', [$slug]);
            $h .= '<span class="mwant" title="' . e($it ? (string)$it['name'] : ucfirst(mend_need_name($slug))) . '">' . ($it ? item_icon($it, 'sm') : '<i>' . (['meal' => '🍲', 'supper' => '🍲', 'built' => '🧱', 'deco' => '🪴'][$slug] ?? '✨') . '</i>')
                . '<span class="vh">' . e($it ? (string)$it['name'] : mend_need_name($slug)) . '</span><b>' . $have . '/' . $n . '</b></span>';
        }
        if (!isset($s['stage']) && $s['petals'] > (int)$u['coins']) $h .= '<span class="mwant"><i>🌸</i><b>' . number_format((int)$u['coins']) . '/' . number_format($s['petals']) . '</b></span>';
    }
    return $h === '' ? '' : '<span class="mwants">' . $h . '</span>';
}

/** The pips of a place: four, or two for a haven. */
function mend_now_pips(array $m): string
{
    $h = '';
    for ($i = 0; $i < $m['of']; $i++) $h .= mend_lantern($i < $m['done'] ? 'on' : 'off');
    return '<span class="mpips" role="img" aria-label="' . $m['done'] . ' of ' . $m['of'] . ' steps">' . $h . '</span>';
}

/** The big card: the place the gnome stands in, or, when there is nothing to mend there, the next one. */
function mend_now_first(array $u, array $r, bool $here): string
{
    ['loc' => $loc, 'p' => $p, 'm' => $m] = $r;
    $uid = (int)$u['id'];
    [$href, $label, $cls] = $here ? ['here.php?mend=1', $m['open'] ? (isset($m['next']['stage']) ? $m['next']['title'] : (count($m['open']) > 1 && !$m['next']['ready'] ? 'See what it needs' : ($m['next']['key'] === 'home' ? $m['next']['title'] : MEND_VERB[$m['next']['key']]))) : 'Have a look', '']
        : ['world.php?go=' . (int)$loc['id'], 'Walk to ' . mend_the((string)$loc['name']), ' mbtn--road'];
    if (active_expedition($uid)) [$href, $label, $cls] = ['adventure.php', 'Back to the walk', ' mbtn--road'];
    return '<section class="mnow-here">' . '<div class="mnow-pic">' . mend_pic_svg($uid, $loc, $p) . '<div class="ms-plank"><small>' . ($here ? 'You are here' : 'Next') . '</small><b>' . e((string)$loc['name']) . '</b></div></div>'
        . '<div class="mnow-do">' . mend_lanterns($m, $p) . '<p>' . e(mend_now_word($m, $loc)) . mend_now_missing($u, $m) . '</p><a class="mbtn' . $cls . '" href="' . e(url($href)) . '"><span>' . e($label) . '</span></a></div></section>';
}

function mend_now_row(array $u, array $r): string
{
    ['loc' => $loc, 'p' => $p, 'm' => $m] = $r;
    require_once __DIR__ . '/destination.php';
    $plan = dest_plan($u, (int)$loc['id']);
    $shut = $plan && $plan['closed_at'] !== null ? (string)($plan['stops'][$plan['closed_at']]['closed']['short'] ?? '') : '';   // "Needs a Sturdy lantern"
    return '<li><a class="mnow-row' . (!$m['done'] ? ' is-dark' : ($m['next'] && $m['next']['ready'] && !$m['next']['to'] ? ' is-ready' : '')) . '" href="' . e(url('world.php?go=' . (int)$loc['id'])) . '"><span class="mnow-th">' . mend_pic_svg((int)$u['id'], $loc, $p) . '</span>'
        . '<span class="mnow-t"><b>' . e((string)$loc['name']) . '</b><small' . ($shut !== '' ? ' class="shut"' : '') . '>' . e($shut !== '' ? 'The road: ' . lcfirst($shut) : mend_now_word($m, $loc)) . '</small></span><span class="mnow-n">' . mend_now_pips($m) . mend_now_missing($u, $m) . '</span></a></li>';
}

/** A lamp has opened a road and nobody has walked it yet: that comes before the odds and ends. */
function mend_now_road(int $uid): string
{
    $code = mend_new_region($uid);
    $t = $code !== '' ? mend_town($code) : null;
    if (!$t) return '';
    return '<li><a class="mnow-row is-ready" href="' . e(url('world.php?go=' . (int)$t['id'])) . '"><span class="mnow-th"><img src="' . e(url('assets/img/scenes/banner-' . $code . '.png')) . '" alt=""></span>'
        . '<span class="mnow-t"><b>' . e(ucfirst(mend_region_name($code))) . '</b><small>The road is open. Go and see</small></span></a></li>';
}

/** The places of a region that stand again, as small pictures. */
function mend_now_whole(array $u, string $code): string
{
    $h = '';
    foreach (mend_places_of($code) as $loc) {
        $p = mend_place($loc);
        if (!mend_view_state((int)$u['id'], $loc, $p)['finished']) continue;
        $h .= '<a href="' . e(url('world.php?go=' . (int)$loc['id'])) . '">' . mend_pic_svg((int)$u['id'], $loc, $p) . '<b>' . e((string)$loc['name']) . '</b></a>';
    }
    return $h === '' ? '' : '<li class="mnow-whole" role="group" aria-label="Standing again">' . $h . '</li>';
}

/** The Great Repair of a region: its jar while it is in work, what it waits for before that. */
function mend_now_great(array $u, string $code): string
{
    $lm = mend_great_lm($code); $uid = (int)$u['id'];
    $loc = $lm ? q_one('SELECT * FROM locations WHERE slug = ?', [$lm['loc_slug']]) : null;
    if (!$loc || mend_lamp_lit($uid, $code)) return '';
    $m = mend_view_state($uid, $loc, mend_place($loc));
    $pct = mend_region_pct($uid, $code);
    if (!$m['next']) return '<div class="mnow-great"><span class="mnow-lamp">' . mend_lantern('off') . '</span><span class="mnow-t"><b>' . e(R5_GREAT[$code]) . '</b><small>The Great Repair starts at ' . MEND_GREAT_AT . '% mended</small>'
        . '<span class="mnow-bar"><progress max="' . MEND_GREAT_AT . '" value="' . $pct . '"></progress><b>' . $pct . '%</b></span></span></div>';
    [$in, $of] = $m['next']['jar'];
    return '<a class="mnow-great is-on" href="' . e(url((int)$u['location_id'] === (int)$loc['id'] ? 'here.php?mend=1' : 'world.php?go=' . (int)$loc['id'])) . '">' . mend_jar_svg($of > 0 ? $in / $of : 1) . '<span class="mnow-t"><b>' . e(R5_GREAT[$code]) . '</b><small>Stage ' . $m['next']['stage'] . ' of 4: ' . e((string)$m['next']['title']) . '</small>'
        . '<span class="mnow-bar"><progress max="' . max(1, $of) . '" value="' . $in . '"></progress><b>' . number_format($in) . '/' . number_format($of) . '</b></span></span>' . mend_now_missing($u, $m) . '</a>';
}

/** Story, Tasks, Puzzle box: the menu's own tiles, as far as they are open. */
function mend_now_tiles(array $u): string
{
    require_once __DIR__ . '/dock.php';
    $h = '';
    foreach (rwh_nav__solo([], $u)['Together'] ?? [] as [$page, , $label, , $slug]) {
        $h .= '<a class="mnow-tile" href="' . e(url($page)) . '"><img class="pix" src="' . e(url($slug === 'journey' ? 'assets/img/ico/ico-book-open.png' : 'assets/img/nav/dock-' . (DOCK_SLUG_ICON[$slug] ?? 'tasks') . '.png')) . '" alt="" width="28" height="28"><b>' . e($label) . '</b></a>';
    }
    return '<nav class="mnow-foot" aria-label="More">' . $h . '</nav>';
}

function mend_now_html(array $u): string
{
    $uid = (int)$u['id'];
    $at = player_node($u);
    $rows = mend_now_places($u);
    $code = mend_code((int)($at['region_id'] ?? 0));
    if ($code === '' || !mend_region_open($uid, $code)) $code = array_values(array_filter(R5, fn(string $c): bool => mend_region_open($uid, $c) && !mend_lamp_lit($uid, $c)))[0] ?? R5[0];
    $first = array_values(array_filter($rows, fn(array $r): bool => (int)$r['loc']['id'] === (int)$at['id']))[0] ?? null;
    $here = $first !== null;
    $p = mend_place($at);
    if (!$here && $p && $p['kind'] === 'great') {   // standing at the Great Repair itself
        $m = mend_view_state($uid, $at, $p);
        if ($m['open']) { $first = ['loc' => $at, 'p' => $p, 'm' => $m]; $here = true; }
    }
    if (!$first && mend_great_open($uid, $code) && !mend_lamp_lit($uid, $code)) {
        $g = q_one('SELECT * FROM locations WHERE name = ? LIMIT 1', [R5_GREAT[$code]]);
        if ($g) $first = ['loc' => $g, 'p' => mend_place($g), 'm' => mend_view_state($uid, $g, mend_place($g))];
    }
    if (!$first && $rows && ($n = mend_next_place($u, $code))) $first = array_values(array_filter($rows, fn(array $r): bool => (int)$r['loc']['id'] === (int)$n['id']))[0] ?? null;   // the same place that "On to ..." names
    $first ??= $rows[0] ?? null;
    $rest = array_values(array_filter($rows, fn(array $r): bool => !$first || $r['loc']['id'] !== $first['loc']['id']));
    $h = '<div class="heremend mnow"><h1 class="vh">Mending now</h1>';
    $h .= $first ? mend_now_first($u, $first, $here) : '<section class="mnow-here"><p class="mnow-all">Every place you know is mended. Put your feet up.</p></section>';
    $h .= '<div class="mnow-side">' . mend_ring_row($uid, $first ? $first['p']['code'] : $code) . '<ul class="mnow-list">' . mend_now_road($uid) . implode('', array_map(fn(array $r): string => mend_now_row($u, $r), $rest)) . mend_now_whole($u, $code) . '</ul>'
        . ($first && $first['p']['kind'] === 'great' ? '' : mend_now_great($u, $code)) . mend_now_tiles($u) . '</div>';
    return $h . '</div>';
}
