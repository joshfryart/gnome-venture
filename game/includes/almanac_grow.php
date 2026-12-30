<?php
declare(strict_types=1);
/** The Growing chapter: the kept crops and flowers by home, the hybrids, and what grows wild. A locked page shows an outline and what opens it. */

const MBK_FAMILY = ['leaf' => 'Leaf', 'root' => 'Root', 'fruit' => 'Fruit', 'healer' => 'Healer', 'flower' => 'Flower'];

function mbk_grow(array $u, array $a): array
{
    if ($a['e'] !== '' && mbk_grow_home($a['e']) !== '') return mbk_grow_entry($u, $a['e']);
    if ($a['s'] === 'wild') return mbk_grow_wild($u, max(1, (int)$a['p']));
    if ($a['s'] === 'mix') return mbk_grow_page($u, 'mix');
    if (in_array($a['s'], array_merge(['ALL'], R5), true)) return mbk_grow_page($u, $a['s']);
    return mbk_grow_index($u);
}

/** Parts of the chapter in order: key => name. */
function mbk_grow_parts(): array
{
    return ['ALL' => 'Home crops'] + array_combine(R5, array_map('mbk_region_name', R5)) + ['mix' => 'Crosses', 'wild' => 'Wild finds'];
}

/** The slugs of one part. */
function mbk_grow_list(string $part): array
{
    if ($part === 'wild') return array_keys(mbk_finds());
    if ($part === 'mix') return array_values(array_diff(array_keys(mbk_plants()), array_keys(crops5_all()), array_keys(crops5_flowers())));
    return array_merge(crops5_list($part), crops5_list($part, 'flower'));
}

/** The part an entry belongs to, '' when it is no page of this chapter. */
function mbk_grow_home(string $slug): string
{
    if ($c = plant5($slug)) return $c['home'];
    return isset(mbk_plants()[$slug]) ? 'mix' : (isset(mbk_finds()[$slug]) ? 'wild' : '');
}

function mbk_plants(): array
{
    static $p = null;
    return $p ??= q('SELECT slug, p.* FROM plants p')->fetchAll(PDO::FETCH_UNIQUE);
}

/** Wild finds: item slug => gatherables row. */
function mbk_finds(): array
{
    static $f = null;
    return $f ??= q("SELECT i.slug, i.name, i.id AS iid, g.* FROM gatherables g JOIN items i ON i.id = g.item_id WHERE g.active = 1
        ORDER BY CASE g.rarity WHEN 'common' THEN 0 WHEN 'uncommon' THEN 1 WHEN 'rare' THEN 2 ELSE 3 END, i.name")->fetchAll(PDO::FETCH_UNIQUE);
}

/** 2 picked before, 1 may be planted, 0 locked. */
function mbk_plant_state(int $uid, string $slug): int
{
    static $known = null;
    $known ??= array_fill_keys(q('SELECT p.slug FROM user_plant_knowledge k JOIN plants p ON p.id = k.plant_id WHERE k.user_id = ? AND k.knowledge > 0', [$uid])->fetchAll(PDO::FETCH_COLUMN), true);
    if (isset($known[$slug])) return 2;
    return plant5($slug) && crop5_open($uid, $slug) ? 1 : 0;
}

function mbk_plant_art(string $slug, string $size = 'md'): string
{
    $p = mbk_plants()[$slug] ?? null;
    $it = $p ? q_one('SELECT * FROM items WHERE id = ?', [$p['produce_item_id']]) : null;
    if ($it) return item_icon($it, $size);
    require_once __DIR__ . '/crop_art.php';
    return mbk_img(crop_art($slug, 4), 48, 48);   // clover is dug in, not picked: the plant itself
}

function mbk_plant_tiles(int $uid, array $slugs): array
{
    $say = [', locked', ', you can plant it', ', picked'];
    return array_map(fn(string $s): array => ['href' => mbk_url('grow', ['e' => $s]), 'art' => mbk_plant_art($s), 'name' => (string)mbk_plants()[$s]['name'],
        'st' => $st = mbk_plant_state($uid, $s), 'label' => $say[$st]], $slugs);
}

function mbk_grow_count(int $uid, string $part): array
{
    $list = mbk_grow_list($part);
    $have = $part === 'wild' ? mbk_have($uid, 'gather') : null;
    return [count(array_filter($list, fn(string $s): bool => $have !== null ? isset($have[$s]) : mbk_plant_state($uid, $s) === 2)), count($list)];
}

function mbk_grow_index(array $u): array
{
    $uid = (int)$u['id'];
    $cards = [];
    foreach (mbk_grow_parts() as $k => $name) {
        [$n, $of] = mbk_grow_count($uid, $k);
        $art = ['ALL' => mbk_plant_art('radish', 'lg'), 'mix' => mbk_plant_art('pluot', 'lg'), 'wild' => mbk_item_art('chanterelle', 'lg')][$k] ?? mbk_medal($k);
        $cards[] = ['href' => mbk_url('grow', ['s' => $k]), 'art' => $art, 'name' => $name, 'count' => $n . ' of ' . $of];
    }
    $code = mbk_here_code($u);
    $list = array_merge(mbk_grow_list('ALL'), mbk_grow_list($code));
    $now = array_slice(array_values(array_filter($list, fn(string $s): bool => mbk_plant_state($uid, $s) === 1)), 0, 6);
    $soon = array_slice(array_values(array_filter($list, fn(string $s): bool => mbk_plant_state($uid, $s) === 0)), 0, 3);
    $r = $now ? mbk_head('Try these next') . mbk_tiles(mbk_plant_tiles($uid, $now)) : mbk_head('What opens next');
    $rows = '';
    foreach ($soon as $s) $rows .= '<li><a href="' . e(mbk_url('grow', ['e' => $s])) . '"><span class="off">' . mbk_plant_art($s, 'sm') . '</span><span><b>' . e((string)mbk_plants()[$s]['name']) . '</b>' . e(crop5_unlock_line($s)) . '</span></a></li>';
    if ($rows !== '') $r .= ($now ? '<h3 class="mbk-sub">Opening soon</h3>' : '') . '<ul class="mbk-soon">' . $rows . '</ul>';
    return ['l' => mbk_head('Growing') . mbk_cards($cards), 'r' => $r, 'next' => mbk_url('grow', ['s' => 'ALL'])];
}

/** One part on a spread: crops left, flowers (or the rest of the crops) and the crop set right. */
function mbk_grow_page(array $u, string $part): array
{
    $uid = (int)$u['id'];
    [$n, $of] = mbk_grow_count($uid, $part);
    $crops = $part === 'mix' ? mbk_grow_list('mix') : crops5_list($part);
    $flowers = $part === 'mix' ? [] : crops5_list($part, 'flower');
    $l = mbk_head($part === 'mix' ? 'Crosses' : mbk_grow_parts()[$part], $n . ' of ' . $of) . mbk_tiles(mbk_plant_tiles($uid, array_slice($crops, 0, MBK_PER)));
    $r = '';
    $rest = array_slice($crops, MBK_PER);
    if ($rest && $flowers) $r .= mbk_head('More, and flowers') . mbk_tiles(mbk_plant_tiles($uid, array_merge($rest, $flowers)));
    elseif ($rest) $r .= mbk_head('And also') . mbk_tiles(mbk_plant_tiles($uid, $rest), 'four');
    elseif ($flowers) $r .= mbk_head('Flowers') . mbk_tiles(mbk_plant_tiles($uid, $flowers), count($flowers) > 8 ? '' : 'four');
    if (in_array($part, R5, true)) $r .= mbk_crop_set($uid, $part);
    if ($part === 'ALL') $r .= '<p class="mbk-p note">These grow anywhere, and nobody minds if you start with radishes. Everybody starts with radishes.</p>' . mbk_btn(url('garden.php'), 'To the garden', 'q');
    if ($part === 'mix') $r .= mbk_head('Growing something new') . '<p class="mbk-p">Two crops you know by heart, planted touching, sometimes have ideas of their own. Now and then the harvest holds one seed of something new. Write down who the parents were. They will want to know.</p>' . mbk_btn(url('garden.php'), 'To the garden', 'q');
    $keys = array_keys(mbk_grow_parts());
    [$prev, $next] = mbk_around($keys, $part);
    return ['l' => $l, 'r' => $r, 'prev' => mbk_url('grow', ['s' => $prev]), 'next' => mbk_url('grow', ['s' => $next]), 'up' => mbk_url('grow')];
}

/** The crop set of a region: three medals and how far along, and what its crops do. */
function mbk_crop_set(int $uid, string $code): string
{
    $h = '';
    foreach (array_keys(ALMANAC5_MEDAL) as $m) {
        [$now, $goal] = almanac5_step_progress($uid, "crops:$code:$m");
        $h .= '<li class="' . $m . ($now >= $goal ? ' done' : '') . '"><i aria-hidden="true"></i><span>' . ucfirst($m) . '</span><small>' . $now . '/' . $goal . '</small></li>';
    }
    $trait = crop5_trait_line($code);
    return '<ul class="mbk-set">' . $h . '</ul>' . ($trait !== '' ? '<p class="mbk-p note"><b>Crops from here:</b> ' . e($trait) . '</p>' : '');
}

function mbk_grow_wild(array $u, int $p): array
{
    $uid = (int)$u['id'];
    $have = mbk_have($uid, 'gather');
    $tiles = [];
    foreach (mbk_finds() as $s => $g) $tiles[] = ['href' => mbk_url('grow', ['e' => $s]), 'art' => mbk_item_art((string)$s), 'name' => (string)$g['name'], 'st' => isset($have[$s]) ? 2 : 0];
    $spreads = (int)ceil(count($tiles) / (2 * MBK_PER));
    $p = min($p, $spreads);
    $at = fn(int $i): array => array_slice($tiles, (($p - 1) * 2 + $i) * MBK_PER, MBK_PER);
    return ['l' => mbk_head('Wild finds', count(array_intersect_key($have, mbk_finds())) . ' of ' . count($tiles)) . mbk_tiles($at(0)),
        'r' => $at(1) ? mbk_head($p === 1 ? 'Look down as you walk' : 'And more') . mbk_tiles($at(1)) : mbk_head('That is all of them') . '<p class="mbk-p">Unless you know of another. The margins are wide for a reason.</p>',
        'prev' => $p > 1 ? mbk_url('grow', ['s' => 'wild', 'p' => $p - 1]) : mbk_url('grow', ['s' => 'mix']), 'next' => $p < $spreads ? mbk_url('grow', ['s' => 'wild', 'p' => $p + 1]) : '', 'up' => mbk_url('grow')];
}

/** Recipes a good goes into, as links. */
function mbk_used_in(string $slug, int $max = 4): string
{
    static $by = null;
    if ($by === null) {
        $by = [];
        foreach (q('SELECT slug, name, ingredients FROM recipes WHERE slug IS NOT NULL ORDER BY name')->fetchAll() as $r) foreach (array_keys(json_decode((string)$r['ingredients'], true) ?: []) as $i) $by[$i][] = [$r['slug'], $r['name']];
    }
    $list = $by[$slug] ?? [];
    if (!$list) return '';
    $h = implode(', ', array_map(fn(array $r): string => '<a href="' . e(mbk_url('make', ['e' => $r[0]])) . '">' . e((string)$r[1]) . '</a>', array_slice($list, 0, $max)));
    return $h . (count($list) > $max ? ' and ' . (count($list) - $max) . ' more' : '');
}

function mbk_grow_entry(array $u, string $slug): array
{
    $uid = (int)$u['id'];
    $part = mbk_grow_home($slug);
    [$prev, $next, $i] = mbk_around(mbk_grow_list($part), $slug);
    $sp = $part === 'wild' ? mbk_find_entry($u, $slug) : mbk_plant_entry($u, $slug, $part);
    return $sp + ['prev' => $prev !== '' ? mbk_url('grow', ['e' => $prev]) : '', 'next' => $next !== '' ? mbk_url('grow', ['e' => $next]) : '',
        'up' => mbk_url('grow', ['s' => $part, 'p' => $part === 'wild' ? intdiv($i, 2 * MBK_PER) + 1 : 0])];
}

function mbk_plant_entry(array $u, string $slug, string $part): array
{
    $uid = (int)$u['id'];
    $p = mbk_plants()[$slug];
    $c = plant5($slug);
    $st = mbk_plant_state($uid, $slug);
    mbk_read($uid, 'plant:' . $slug);
    require_once __DIR__ . '/crop_art.php';
    $row = '';
    for ($s = 1; $s <= 4; $s++) if (($pic = crop_art($slug, $s)) !== '') $row .= '<li>' . mbk_img($pic, 48, 48) . '</li>';
    $kind = MBK_FAMILY[$c['family'] ?? ''] ?? 'Cross';
    $l = mbk_head((string)$p['name'], $kind) . '<div class="mbk-plate' . ($st ? '' : ' off') . '">' . mbk_plant_art($slug, 'xl') . '</div>'
        . '<p class="mbk-p cap">' . e(trim((string)$p['description'])) . '</p>' . ($row !== '' ? '<ol class="mbk-grow" aria-label="From seed to harvest">' . $row . '</ol>' : '');
    $sleeps = (int)($c['sleeps'] ?? $p['sleeps'] ?? 0);
    $again = crop5_regrow($p);
    $it = q_one('SELECT * FROM items WHERE id = ?', [$p['produce_item_id']]);
    $gate = crop5_gate($slug)[0];
    $where = explode(':', $gate)[0];
    $opens = $gate === '' || $st ? '' : ('<a href="' . e(in_array($where, R5, true) ? mbk_url('mend', ['s' => 'region', 'r' => $where]) : url('garden.php')) . '">' . e(crop5_unlock_line($slug)) . '</a>');
    if ($part === 'mix') $opens = 'Grown from a cross, never sold';
    $k = (int)q_val('SELECT knowledge FROM user_plant_knowledge WHERE user_id = ? AND plant_id = ?', [$uid, $p['id']]);
    $max = max(1, (int)$p['knowledge_max']);
    $seed = (int)q_val('SELECT qty FROM user_items WHERE user_id = ? AND item_id = ?', [$uid, (int)($p['sapling_item_id'] ?: $p['seed_item_id'])]);
    $r = mbk_head($k >= $max ? 'Known by heart' : ($k > 0 ? 'Getting to know it' : ($st ? 'Not grown yet' : 'Locked for now')))
        . mbk_bar($k, $max, $k >= $max ? 'Mastered' : $k . ' of ' . $max)
        . mbk_facts([
            ['Grows in', $sleeps > 0 ? $sleeps . ' sleep' . ($sleeps === 1 ? '' : 's') . ($again ? ', then every ' . $again : '') : ''],
            ['Opens when', $opens],
            ['Home', $part === 'ALL' ? 'Every garden' : ($part === 'mix' ? '' : '<a href="' . e(mbk_url('mend', ['s' => 'region', 'r' => $part])) . '">' . e(mbk_region_name($part)) . '</a>')],
            ['Does', $part === 'ALL' || $part === 'mix' || ($c['family'] ?? '') === 'flower' ? '' : e(crop5_trait_line($part))],
            ['Sells for', $it ? e(money(sell_price($it, $u))) : ''],
            ['Used in', $it ? mbk_used_in((string)$it['slug']) : ''],
        ]) . ($st ? mbk_btn(url('garden.php'), $seed > 0 ? 'Plant it (' . $seed . ' in the satchel)' : 'To the garden', $seed > 0 ? 'main' : 'q') : '');
    return ['l' => $l, 'r' => $r];
}

function mbk_find_entry(array $u, string $slug): array
{
    require_once __DIR__ . '/tools.php';
    $uid = (int)$u['id'];
    $g = mbk_finds()[$slug];
    $it = mbk_item($slug);
    $known = isset(mbk_have($uid, 'gather')[$slug]);
    mbk_read($uid, 'gather:' . $slug);
    $lands = array_map('trim', explode(',', str_replace('_', ' ', (string)$g['landscapes'])));
    $tool = TOOL_TYPES[(string)$g['tool']] ?? null;
    $have = (int)q_val('SELECT qty FROM user_items WHERE user_id = ? AND item_id = ?', [$uid, $g['iid']]);
    $text = mbk_story_text('gather:' . $slug);
    return ['l' => mbk_head((string)$g['name'], ucfirst((string)$g['rarity'])) . '<div class="mbk-plate' . ($known ? '' : ' off') . '">' . mbk_item_art($slug, 'xl') . '</div><p class="mbk-p cap">' . e($text !== '' ? $text : (string)($it['description'] ?? '')) . '</p>',
        'r' => mbk_head($known ? 'Found' : 'Still out there') . mbk_facts([
            ['Look in', e($lands === ['any'] ? 'every kind of land' : implode(', ', $lands))],
            ['Bring', $tool ? e(strtolower($tool[0])) : ''],
            ['You have', (string)$have],
            ['Sells for', $it ? e(money(sell_price($it, $u))) : ''],
            ['Used in', mbk_used_in($slug, 6)],
        ]) . mbk_btn(url('world.php'), 'Go for a walk', 'q')];
}
