<?php
declare(strict_types=1);
/** The Making chapter: every recipe by workbench. One you have not found shows what it needs all the same. */

const MBK_BENCH = ['cooking' => 'Kitchen', 'pantry' => 'Pantry', 'tools' => 'Tools', 'garden' => 'For the garden', 'potions' => 'Potions', 'building' => 'Building', 'decor' => 'For the yard'];

function mbk_make(array $u, array $a): array
{
    if ($a['e'] !== '' && isset(mbk_recipes()[$a['e']])) return mbk_recipe($u, $a['e']);
    if (isset(MBK_BENCH[$a['s']])) return mbk_bench($u, $a['s'], max(1, (int)$a['p']));
    $uid = (int)$u['id'];
    $known = mbk_known_recipes($uid);
    $cards = [];
    foreach (MBK_BENCH as $k => $name) {
        $list = mbk_bench_list($k);
        $cards[] = ['href' => mbk_url('make', ['s' => $k]), 'art' => '<i class="mbk-ico" aria-hidden="true">' . CRAFT_CATEGORIES[$k][1] . '</i>', 'name' => $name, 'count' => count(array_intersect_key($known, array_flip($list))) . ' of ' . count($list)];
    }
    $can = array_slice(array_values(array_filter(array_keys(mbk_recipes()), fn($s): bool => mbk_can_make($uid, (string)$s))), 0, 6);
    $r = $can ? mbk_head('You could make now') . mbk_tiles(mbk_recipe_tiles($uid, $can))
        : mbk_head('Nothing to hand') . '<p class="mbk-p">Pick something, find something, bring it back. The pot will be here.</p>';
    $r .= '<h3 class="mbk-sub">Nearly</h3>' . mbk_tiles(mbk_recipe_tiles($uid, array_slice(array_diff(mbk_nearest($uid, 12), $can), 0, 6)))
        . ($can ? mbk_btn(url('inventory.php?tab=craft'), 'To the workbench', 'main') : mbk_btn(url('inventory.php'), 'Look in the satchel', 'q'));
    return ['l' => mbk_head('Making', count($known) . ' of ' . count(mbk_recipes())) . mbk_cards($cards), 'r' => $r, 'next' => mbk_url('make', ['s' => 'cooking'])];
}

function mbk_recipes(): array
{
    static $r = null;
    require_once __DIR__ . '/crafting.php';
    return $r ??= q("SELECT r.slug, r.*, i.slug AS out_slug FROM recipes r JOIN items i ON i.id = r.output_item_id WHERE r.slug IS NOT NULL ORDER BY r.name")->fetchAll(PDO::FETCH_UNIQUE);
}

function mbk_bench_list(string $k): array
{
    return array_keys(array_filter(mbk_recipes(), fn(array $r): bool => $r['category'] === $k));
}

function mbk_known_recipes(int $uid): array
{
    static $k = null;
    return $k ??= array_intersect_key(array_fill_keys(q('SELECT r.slug FROM user_recipes ur JOIN recipes r ON r.id = ur.recipe_id WHERE ur.user_id = ?', [$uid])->fetchAll(PDO::FETCH_COLUMN), true) + mbk_have($uid, 'recipe'), mbk_recipes());
}

/** Needs of a recipe against the satchel: [[slug, wanted, had], ...]. */
function mbk_recipe_needs(int $uid, string $slug): array
{
    static $bag = null;
    $bag ??= q('SELECT i.slug, ui.qty FROM user_items ui JOIN items i ON i.id = ui.item_id WHERE ui.user_id = ?', [$uid])->fetchAll(PDO::FETCH_KEY_PAIR);
    $out = [];
    foreach (json_decode((string)mbk_recipes()[$slug]['ingredients'], true) ?: [] as $i => $n) $out[] = [(string)$i, (int)$n, mbk_item((string)$i) ? (int)($bag[$i] ?? 0) : (int)(part_stock($uid, (string)$i, (int)$n)['have'] ?? 0)];
    return $out;
}

/** The recipes that miss the least. */
function mbk_nearest(int $uid, int $n): array
{
    $miss = [];
    foreach (array_keys(mbk_recipes()) as $s) $miss[$s] = array_sum(array_map(fn(array $r): int => max(0, $r[1] - $r[2]), mbk_recipe_needs($uid, (string)$s)));
    asort($miss);
    $names = [];   // two recipes can make one thing: show the nearer
    foreach (array_keys($miss) as $s) $names[mbk_recipes()[$s]['name'] ?? $s] ??= $s;
    return array_slice(array_values($names), 0, $n);
}

function mbk_can_make(int $uid, string $slug): bool
{
    foreach (mbk_recipe_needs($uid, $slug) as [, $n, $have]) if ($have < $n) return false;
    return isset(mbk_known_recipes($uid)[$slug]);
}

function mbk_recipe_tiles(int $uid, array $slugs): array
{
    $known = mbk_known_recipes($uid);
    return array_map(fn($s): array => ['href' => mbk_url('make', ['e' => (string)$s]), 'art' => mbk_item_art((string)mbk_recipes()[$s]['out_slug']), 'name' => (string)mbk_recipes()[$s]['name'], 'st' => isset($known[$s]) ? 2 : 0], $slugs);
}

function mbk_bench(array $u, string $k, int $p): array
{
    $uid = (int)$u['id'];
    $list = mbk_bench_list($k);
    $spreads = max(1, (int)ceil(count($list) / (2 * MBK_PER)));
    $p = min($p, $spreads);
    $at = fn(int $i): array => array_slice($list, (($p - 1) * 2 + $i) * MBK_PER, MBK_PER);
    $keys = array_keys(MBK_BENCH);
    [$pk, $nk] = mbk_around($keys, $k);
    $have = count(array_intersect_key(mbk_known_recipes($uid), array_flip($list)));
    return ['l' => mbk_head(MBK_BENCH[$k], $have . ' of ' . count($list)) . mbk_tiles(mbk_recipe_tiles($uid, $at(0))),
        'r' => $at(1) ? mbk_head($spreads > 1 ? 'Page ' . $p . ' of ' . $spreads : 'And also') . mbk_tiles(mbk_recipe_tiles($uid, $at(1)))
            : mbk_head('Room for more') . '<p class="mbk-p">' . e(preg_replace('/ No building needed\.$/', '', (string)preg_split('/(?<=\.)\s/', CRAFT_CATEGORIES[$k][3])[0])) . '</p>' . mbk_btn(url('inventory.php?tab=craft&c=' . $k), 'To the workbench', 'main'),
        'prev' => $p > 1 ? mbk_url('make', ['s' => $k, 'p' => $p - 1]) : mbk_url('make', ['s' => $pk]), 'next' => $p < $spreads ? mbk_url('make', ['s' => $k, 'p' => $p + 1]) : ($nk !== '' ? mbk_url('make', ['s' => $nk]) : ''), 'up' => mbk_url('make')];
}

function mbk_recipe(array $u, string $slug): array
{
    $uid = (int)$u['id'];
    $r = mbk_recipes()[$slug];
    $it = mbk_item((string)$r['out_slug']);
    $known = isset(mbk_known_recipes($uid)[$slug]);
    mbk_read($uid, 'recipe:' . $slug);
    $k = (string)$r['category'];
    [$prev, $next, $i] = mbk_around(mbk_bench_list($k), $slug);
    $building = CRAFT_CATEGORIES[$k][2] ?? null;
    $has = $building === null || !empty(craft_stations($uid)[$k]);
    $needs = '';
    foreach (mbk_recipe_needs($uid, $slug) as [$s, $n, $have]) {
        $name = mbk_item($s)['name'] ?? part_ingredient_label($s) ?? $s;
        $needs .= '<li class="' . ($have >= $n ? 'ok' : '') . '">' . (mbk_item($s) ? mbk_item_art($s, 'sm') : '') . '<span>' . e((string)$name) . '</span><b>' . min($have, $n) . '/' . $n . '</b></li>';
    }
    $can = mbk_can_make($uid, $slug);
    return ['l' => mbk_head((string)$r['name']) . '<div class="mbk-plate' . ($known ? '' : ' off') . '">' . mbk_item_art((string)$r['out_slug'], 'lg') . '</div><p class="mbk-p cap">' . e(mbk_first_sentence((string)($it['description'] ?? ''))) . '</p>',
        'r' => mbk_head($known ? 'It needs' : 'Not made yet. It needs', (int)$r['output_qty'] > 1 ? 'makes ' . $r['output_qty'] : '') . '<ul class="mbk-need tall">' . $needs . '</ul>' . mbk_facts([
            ['Made in', e(MBK_BENCH[$k]) . ($has ? '' : ' (not built yet)')],
            ['Sells for', $it && (int)($it['sellable'] ?? 1) ? e(money(sell_price($it, $u))) : ''],
            ['Used in', mbk_used_in((string)$r['out_slug'], 3)],
        ]) . mbk_btn(url('inventory.php?tab=craft&c=' . $k), $can ? 'Make it' : 'To the workbench', $can ? 'main' : 'q'),
        'prev' => $prev !== '' ? mbk_url('make', ['e' => $prev]) : '', 'next' => $next !== '' ? mbk_url('make', ['e' => $next]) : '', 'up' => mbk_url('make', ['s' => $k, 'p' => intdiv($i, 2 * MBK_PER) + 1])];
}
