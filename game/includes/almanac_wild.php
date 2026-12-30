<?php
declare(strict_types=1);
/** The Creatures chapter: the 88 with a picture of their own and the five guardians, by region. Met = half coloured, calmed = in full. */

function mbk_wild(array $u, array $a): array
{
    if (isset(pfd_roster()[$a['e']])) return mbk_creature($u, $a['e']);
    if (in_array($a['r'] ?: $a['s'], R5, true)) return mbk_wild_region($u, $a['r'] ?: $a['s']);
    $uid = (int)$u['id'];
    $met = almanac5_met($uid);
    $cards = [];
    foreach (R5 as $code) {
        $list = mbk_wild_list($code);
        $cards[] = ['href' => mbk_url('wild', ['r' => $code]), 'art' => mbk_medal($code), 'name' => mbk_region_name($code), 'count' => count(array_filter($list, fn(string $s): bool => ($met[$s] ?? 0) === 2)) . ' of ' . count($list) . ' calmed'];
    }
    $n = almanac5_calmed($uid);
    $goal = $n < 10 ? 10 : ($n < 25 ? 25 : 50);
    $r = mbk_head('They are only rattled') . '<p class="mbk-p">None of them got over the Shrug. Calm one and it goes home. Some of them write.</p>'
        . mbk_bar($n, $goal, $n . ' of ' . $goal . ' kinds calmed');
    $last = array_slice(array_keys($met), -6);
    $r .= $last ? '<h3 class="mbk-sub">You have met</h3>' . mbk_tiles(mbk_wild_tiles($uid, $last)) : mbk_photo(mbk_img('assets/img/scenes/banner-forest.png', 480, 120), 'Somewhere in there', 'wide');
    return ['l' => mbk_head('Creatures', count($met) . ' of ' . count(pfd_roster()) . ' met') . mbk_cards($cards), 'r' => $r, 'next' => mbk_url('wild', ['r' => R5[0]])];
}

/** Slugs of a region by level, its guardian last. */
function mbk_wild_list(string $code): array
{
    $list = array_filter(pfd_roster(), fn(array $r): bool => $r['region'] === $code && $r['slug'] !== R5_BOSS[$code]);
    uasort($list, fn(array $a, array $b): int => $a['level'] <=> $b['level']);
    return array_merge(array_keys($list), [R5_BOSS[$code]]);
}

function mbk_creature_row(string $slug): array
{
    static $c = null;
    $c ??= q('SELECT slug, c.* FROM creatures c')->fetchAll(PDO::FETCH_UNIQUE);
    return ['slug' => $slug] + ($c[$slug] ?? ['name' => $slug, 'size' => 'small', 'level' => 1, 'description' => '', 'landscapes' => 'any', 'id' => 0]);
}

function mbk_creature_art(string $slug, int $size): string
{
    $rel = pfcx_image(['slug' => $slug, 'family' => pfcx_creatures()[$slug]['family'] ?? '']);
    return mbk_img($rel, $size, $size);
}

function mbk_wild_tiles(int $uid, array $slugs): array
{
    $met = almanac5_met($uid);
    $say = [', not met yet', ', met', ', calmed'];
    return array_map(fn(string $s): array => ['href' => mbk_url('wild', ['e' => $s]), 'art' => mbk_creature_art($s, 44), 'name' => (string)mbk_creature_row($s)['name'], 'st' => $st = $met[$s] ?? 0, 'label' => $say[$st]], $slugs);
}

function mbk_wild_region(array $u, string $code): array
{
    $uid = (int)$u['id'];
    $list = mbk_wild_list($code);
    $boss = array_pop($list);
    $met = almanac5_met($uid);
    $c = mbk_creature_row($boss);
    $st = $met[$boss] ?? 0;
    $n = count(array_filter(array_merge($list, [$boss]), fn(string $s): bool => ($met[$s] ?? 0) === 2));
    $lair = q_one("SELECT slug, name FROM locations WHERE region_id = ? AND kind = 'lair' LIMIT 1", [almanac5_region_id($code)]);
    $traits = [];
    foreach ($list as $s) if (($t = pfd_roster()[$s]['trait']) !== '' && isset(PFB_ABIL[$t])) $traits[PFB_ABIL[$t][4]] = PFB_ABIL[$t][5];
    $r = mbk_head('The guardian', 'Level ' . $c['level']) . '<a class="mbk-boss' . ($st ? '' : ' off') . '" href="' . e(mbk_url('wild', ['e' => $boss])) . '">' . mbk_creature_art($boss, 96) . '<span><b>' . e((string)$c['name']) . '</b>' . e($lair ? 'In ' . $lair['name'] . '. Knock.' : '') . '</span></a>';
    $r .= $traits ? '<h3 class="mbk-sub">Tricks they have here</h3>' . mbk_facts(array_map(fn(string $k, string $v): array => [$k, e($v)], array_slice(array_keys($traits), 0, 2), array_slice(array_values($traits), 0, 2)))
        : '<p class="mbk-p">Nothing here has any tricks. It is a good place to learn.</p>';
    $i = (int)array_search($code, R5, true);
    return ['l' => mbk_head(mbk_region_name($code), $n . ' of ' . (count($list) + 1) . ' calmed') . mbk_tiles(mbk_wild_tiles($uid, $list)), 'r' => $r,
        'prev' => $i ? mbk_url('wild', ['r' => R5[$i - 1]]) : mbk_url('wild'), 'next' => isset(R5[$i + 1]) ? mbk_url('wild', ['r' => R5[$i + 1]]) : '', 'up' => mbk_url('wild')];
}

/** The pieces of a creature seen in fights: name => look, at most $max. */
function mbk_pieces_seen(int $uid, string $slug): array
{
    $out = [];
    if (pfcx_ensure()) foreach (q("SELECT piece, pd FROM pf_codex WHERE user_id = ? AND slug = ? AND piece <> '' ORDER BY piece", [$uid, $slug])->fetchAll() as $r) $out[(string)$r['piece']] = json_decode((string)$r['pd'], true) ?: [];
    return $out;
}

function mbk_creature(array $u, string $slug): array
{
    require_once __DIR__ . '/pfdeck_view.php';
    $uid = (int)$u['id'];
    $ro = pfd_roster()[$slug];
    $c = mbk_creature_row($slug);
    $st = almanac5_met($uid)[$slug] ?? 0;
    mbk_read($uid, 'creature:' . $slug);
    $boss = $slug === R5_BOSS[$ro['region']];
    $list = mbk_wild_list($ro['region']);
    [$prev, $next] = mbk_around($list, $slug);
    $l = mbk_head((string)$c['name'], $boss ? 'Guardian' : $ro['class']) . '<div class="mbk-plate beast' . (['', ' half', ''][$st]) . ($st ? '' : ' off') . '">' . mbk_creature_art($slug, 128) . '</div>'
        . '<p class="mbk-p cap">' . e($st === 2 || $boss ? (string)$c['description'] : ($st ? 'Met, but not on speaking terms. Calm it to learn more.' : 'Not met yet. It has probably seen you.')) . '</p>'
        . ($st ? mbk_parts($uid, $slug) : '');
    $lands = str_replace(['_', ','], [' ', ', '], $ro['lands']);
    $facts = [['Level', (string)$c['level']], ['Where', $boss ? 'In its lair' : e($lands === 'any' ? 'anywhere in ' . mend_region_name($ro['region']) : $lands . ' trails, ' . mend_region_name($ro['region']))]];
    if ($st) {
        $kind = pfb_kind_of(['class' => $ro['class']], $boss ? 'boss' : (string)$c['size']);
        if (isset(PFB_KIND_TEXT[$kind])) $facts[] = [PFB_KIND_TEXT[$kind][0], e(mbk_first_sentence(PFB_KIND_TEXT[$kind][1]))];
        if ($ro['trait'] !== '' && isset(PFB_ABIL[$ro['trait']])) $facts[] = [PFB_ABIL[$ro['trait']][4], e(PFB_ABIL[$ro['trait']][5] . '.')];
    }
    if ($st === 2) $facts[] = ['Leaves', e(implode(', ', array_slice(q('SELECT i.name FROM creature_drops d JOIN items i ON i.id = d.item_id WHERE d.creature_id = ? ORDER BY d.chance DESC', [$c['id']])->fetchAll(PDO::FETCH_COLUMN), 0, 3)))];
    $seen = $st ? mbk_pieces_seen($uid, $slug) : [];
    $r = mbk_head(['Not met yet', 'Met', 'Calmed'][$st]) . mbk_facts($facts);
    if ($st) {
        $lis = '';
        foreach (array_slice($seen, 0, 4, true) as $n => $d) $lis .= pfcx_piece_li((string)$n, $d, (int)(crc32($slug) % 360));
        $r .= '<h3 class="mbk-sub">Pieces seen <small>' . count($seen) . '</small></h3>' . ($lis !== '' ? '<ul class="cx-pcs mbk-pcs" data-pico="' . e(url('assets/img/pfight/pieces/')) . '">' . $lis . '</ul>' . mbk_piece_scripts() : '<p class="mbk-p">None yet.</p>');
    } else $r .= '<p class="mbk-p">Its pieces and its habits go here once you have sat across a board from it.</p>' . mbk_btn(url('world.php'), 'Go for a walk', 'q');
    return ['l' => $l, 'r' => $r, 'prev' => $prev !== '' ? mbk_url('wild', ['e' => $prev]) : '', 'next' => $next !== '' ? mbk_url('wild', ['e' => $next]) : '', 'up' => mbk_url('wild', ['r' => $ro['region']])];
}

/** The parts it leaves behind: three for the book pay once (pfcx_donate). */
function mbk_parts(int $uid, string $slug): string
{
    if (!pfcx_drop_parts($slug)) return '';
    [$given, $done] = pfcx_parts_state($uid, $slug);
    $need = max(1, (int)setting('codex_part_need'));
    $held = $done ? 0 : pfcx_parts_held($uid, $slug);
    $h = '<div class="mbk-parts"><span>' . ($done ? 'Its parts are pressed in the book.' : 'Parts for the book: ' . $given . ' of ' . $need) . '</span>';
    if ($held) $h .= '<form method="post" action="' . e(url('puzzlebox.php')) . '">' . csrf_field() . '<input type="hidden" name="do" value="cx_donate"><input type="hidden" name="c" value="' . e($slug) . '"><button class="mbk-btn q">Give ' . min($held, $need - $given) . '</button></form>';
    return $h . '</div>';
}

function mbk_first_sentence(string $s): string
{
    return preg_match('/^.*?[.!?](?=\s|$)/su', $s, $m) ? $m[0] : $s;
}

/** The game's own piece drawing (the puzzle box uses the same two files). */
function mbk_piece_scripts(): string
{
    $h = '<link rel="stylesheet" href="' . e(url('assets/pfv1.css?v=' . APP_VERSION)) . '">';
    foreach (['pfparts47.js', 'pfcodex.js'] as $f) $h .= '<script src="' . e(url('assets/' . $f . '?v=' . APP_VERSION)) . '" defer></script>';
    return $h;
}
