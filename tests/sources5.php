<?php
// Rework (3.1.0): everything a dish, a tea, a craft, a Tailor piece or a repair asks for can be had in the five regions, and everything kept has a picture.
//   php tests/sources5.php        (about 5 seconds, no server)
// "Can be had" = grown (a kept crop, flower or hybrid), found (a gatherable, a landscape find), dropped by a creature of the roster, sold in a shop, left by a garden animal,
// given by a stop's act, or made from things that can be had. Order and level are not looked at: tests/reach.php does that.
declare(strict_types=1);
require __DIR__ . '/rw_app.php';

$uid = rw_app();
$D = APP_ROOT . '/includes/data/';
$rows = static function (string $f) use ($D): array {
    $out = [];
    foreach (explode("\n", (string)file_get_contents($D . $f)) as $l) if (trim($l) !== '' && $l[0] !== '#') $out[] = array_map('trim', explode('|', $l));
    return $out;
};
$all = static fn(string $sql): array => q($sql)->fetchAll(PDO::FETCH_ASSOC);
$slugOf = array_column($all('SELECT id, slug FROM items'), 'slug', 'id');
$catOf = array_column($all('SELECT slug, category FROM items'), 'category', 'slug');

// ---- where things come from
$have = [];   // slug => how
$add = static function (?string $s, string $how) use (&$have): void { if ($s !== null && $s !== '') $have[$s] ??= $how; };
foreach ($all('SELECT slug, seed_item_id, produce_item_id, sapling_item_id FROM plants') as $p) foreach (['seed_item_id', 'produce_item_id', 'sapling_item_id'] as $k) $add($slugOf[(int)$p[$k]] ?? null, 'grown');
foreach ($all('SELECT item_id FROM gatherables WHERE active = 1') as $r) $add($slugOf[(int)$r['item_id']] ?? null, 'gathered');
foreach ($all('SELECT d.item_id FROM creature_drops d JOIN creatures c ON c.id = d.creature_id WHERE c.active = 1') as $r) $add($slugOf[(int)$r['item_id']] ?? null, 'dropped');
foreach ($all('SELECT item_id FROM shop_stock') as $r) $add($slugOf[(int)$r['item_id']] ?? null, 'sold');
foreach ($rows('critters.txt') as $c) $add($c[5], 'garden animal');
foreach (['hen-egg', 'hen-feather', 'goat-milk', 'goat-hair'] as $s) $add($s, 'visitor');          // Biddy and Clementine at the fence
$add('food-scrap', 'eating raw food');
require_once APP_ROOT . '/includes/adventure_data.php';
foreach ($all("SELECT slug, name FROM items WHERE category IN ('misc', 'forage', 'part')") as $r) {        // landscape finds (adventure_data.php), by name
    static $finds = null;
    if ($finds === null) { $finds = []; if (defined('LANDSCAPE_FINDS')) foreach (LANDSCAPE_FINDS as $l) foreach ($l as $x) $finds[strtolower($x[0])] = 1; }
    if (isset($finds[strtolower($r['name'])])) $add($r['slug'], 'found');
}
foreach (array_merge(glob($D . 'stop_acts*.txt'), glob($D . 'trail_sights*.txt')) as $p)                   // what an act of a stop or a Sight can give
    if (preg_match_all('/(?<![a-z-])item[=:]([a-z][a-z0-9-]*)/', implode("\n", array_map(static fn($c) => implode('|', $c), $rows(basename($p)))), $m)) foreach ($m[1] as $s) $add($s, 'stop act or Sight');
foreach (array_keys($have) as $s) if (str_starts_with($s, 'cut-')) $add('dried-' . substr($s, 4), 'dried');

// ---- then what can be made of them, until nothing new comes
$need = static function (string $s): array {
    $o = [];
    foreach (explode(',', $s) as $x) { $k = trim(explode(':', trim($x))[0]); if ($k !== '' && $k !== '-') $o[] = $k; }
    return $o;
};
require_once APP_ROOT . '/includes/parts.php';
$fam = static function (string $s) use (&$have): bool {   // any-hide: a part of that family that something drops
    if (!preg_match('/^(any|rare)-([a-z]+)$/', $s, $m)) return false;
    foreach (part_family_items($m[2], $m[1] === 'rare') as $i) if (isset($have[is_array($i) ? $i['slug'] : (string)q_val('SELECT slug FROM items WHERE id = ?', [$i])])) return true;
    return false;
};
$ok = static function (string $s) use (&$have, $fam): bool { return isset($have[$s]) || $fam($s); };
$made = [];
foreach ($rows('recipes.txt') as $c) $made[] = [$c[0], $need($c[2]), 'dish ' . $c[0]];
foreach ($rows('crafts.txt') as $c) foreach ($need($c[3]) as $out) $made[] = [$out, $need($c[4]), 'craft ' . $c[0]];
foreach (glob($D . 'stop_acts*.txt') as $p) foreach ($rows(basename($p)) as $c) if (($c[6] ?? '') === 'craft') foreach (explode(',', $c[8]) as $x) {
    [$in, $out] = array_pad(explode('>', $c[8], 2), 2, '');
    foreach ($need($out) as $o) $made[] = [$o, $need($in), 'stop craft ' . $c[0]];
    break;
}
do {
    $new = 0;
    foreach ($made as [$out, $in]) if (!isset($have[$out]) && !array_filter($in, static fn($s) => !$ok($s))) { $have[$out] = 'made'; $new++; }
} while ($new);
echo 'note ' . count($have) . " things can be had\n";

$short = static function (array $list) use ($ok): array {
    $bad = [];
    foreach ($list as [$what, $in]) if ($miss = array_filter($in, static fn($s) => !$ok($s))) $bad[] = $what . ': ' . implode(' ', $miss);
    return array_values(array_unique($bad));
};
$b = $short(array_map(static fn($m) => [$m[2], $m[1]], $made));
ok('every dish, craft and stop craft can be made from what the five regions have', !$b, implode('; ', $b));
$ti = array_column($rows('tea_ingredients.txt'), null, 0);
$bad = [];
foreach ($rows('teas.txt') as $c) foreach (explode(',', $c[2]) as $s) {
    $any = array_filter(array_merge([$s], explode(',', strtr($ti[$s][5] ?? '', ['?' => '']))), $ok);
    if (!$any) $bad[] = $c[0] . ': ' . $s;
}
ok('every tea', !$bad, implode('; ', $bad));
$b = $short(array_map(static fn($c) => [$c[0], $need($c[9])], $rows('wear_items.txt')));
ok('every Tailor piece', !$b, implode('; ', $b));
$list = [];
foreach ($rows('stock_needs.txt') as $c) $list[] = [$c[0] . $c[1], $need($c[2])];
foreach ($rows('build_plans.txt') as $c) if (preg_match_all('/item:([a-z0-9-]+)/', $c[5], $m)) $list[] = [$c[1] . ' ' . $c[2], $m[1]];
foreach ($rows('stop_tiers.txt') as $c) $list[] = ['tier ' . $c[0], array_filter($need($c[3]), static fn($s) => isset($catOf[$s]))];
$b = $short($list);
ok('every Stock, Great Repair and stop repair', !$b, implode('; ', $b));

// ---- pictures
require_once APP_ROOT . '/includes/items.php';
require_once APP_ROOT . '/includes/flower_art.php';
if (is_file(APP_ROOT . '/assets/img/ph/tomato.png')) {   // the pictures are not in every checkout: run it through gvtest
    $bad = [];
    foreach ($all('SELECT * FROM items') as $i) if (isset($have[$i['slug']]) && $i['category'] !== 'guide' && item_pic($i) === '' && flower_icon($i) === '') $bad[] = $i['slug'];
    ok('everything that can be had has a picture, not an emoji', !$bad, count($bad) . ': ' . implode(' ', $bad));
    $bad = [];
    foreach ($all('SELECT slug FROM creatures WHERE active = 1') as $c) if (creature_image($c['slug'], true) === '') $bad[] = $c['slug'];
    ok('every creature of the roster has a picture', !$bad, implode(' ', $bad));
    $looks = flower_looks();
    $bad = array_values(array_filter(array_column($all("SELECT slug FROM plants WHERE kind = 'flower'"), 'slug'), static fn($s) => !isset($looks[$s])));
    ok('every flower has its own look', !$bad, implode(' ', $bad));
    require_once APP_ROOT . '/includes/gardens.php';
    $bad = [];
    foreach (array_keys(BUILDINGS) as $k) foreach ([1, 2, 3] as $l) if (!is_file(APP_ROOT . "/assets/img/gyard/$k-l$l.png")) $bad[] = "$k-l$l";
    ok('every building has its three pictures', !$bad, implode(' ', $bad));
} else echo "note no pictures in this checkout: not looked at\n";
rw_app_end();
