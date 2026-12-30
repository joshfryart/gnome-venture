<?php
// Everything a gnome of the five regions can meet, hold, build or wear has a drawn picture (PNG): no emoji, no empty frame, no red placeholder.
//   gvtest <checkout> lint5_art.php        (tests/sources5.php looks at the items that can be had, tests/goods5.php at their texts)
declare(strict_types=1);
require __DIR__ . '/rw_app.php';
$uid = rw_app();
foreach (['items', 'layout', 'yard', 'friends', 'garden_critters', 'crop_art', 'flower_art', 'stop_folk', 'stop_art', 'folk5_view', 'landmarks', 'pfdeck', 'trail_sights', 'trail_art'] as $f) require_once APP_ROOT . "/includes/$f.php";
rw_load_modules();
/** Is it a picture file, and a png? Takes a path, a url or an <img>. */
$png = function (string $s): bool {
    if (preg_match('/src="([^"]+)"/', $s, $m)) $s = html_entity_decode($m[1]);
    $s = ltrim((string)preg_replace('/\?.*$/', '', $s), '/');
    return str_ends_with($s, '.png') && is_file(APP_ROOT . '/' . $s) && filesize(APP_ROOT . '/' . $s) > 90;
};
$rows = fn(string $sql): array => q($sql)->fetchAll(PDO::FETCH_ASSOC);
$check = function (string $what, array $list, callable $pic) use ($png): void {
    $no = [];
    foreach ($list as $k => $x) if (!$png((string)$pic($x))) $no[] = is_array($x) ? ($x['slug'] ?? $x['name'] ?? $k) : $x;
    ok(count($list) . ' ' . $what, $list && !$no, count($no) . ' without: ' . implode(' ', array_slice($no, 0, 30)));
};

echo "== the garden\n";
$beds = [];
foreach ($rows('SELECT slug FROM plants') as $p) for ($s = 1; $s <= 4; $s++) $beds[] = $p['slug'] . ' ' . $s;
$check('crop stages', $beds, fn(string $x) => str_contains($f = crop_art(explode(' ', $x)[0], (int)explode(' ', $x)[1]), '/grow-') ? $f : '');   // not the picture of its kind
$same = [];   // the ripe picture is the crop's own
foreach ($rows('SELECT slug FROM plants') as $p) $same[md5_file(APP_ROOT . '/' . ltrim((string)preg_replace('/\?.*$/', '', crop_art($p['slug'], 4)), '/'))][] = $p['slug'];
$same = array_filter($same, fn($l) => count($l) > 1);
ok('no two crops look the same when ripe', !$same, json_encode(array_values($same)));
$check('region garden signs', R5, fn(string $c) => crop_trait_art($c));
$b = [];
foreach (BUILDINGS as $k => $_) for ($l = 1; $l <= 3; $l++) $b[] = "$k $l";
$check('building levels', $b, fn(string $x) => building_image(explode(' ', $x)[0], (int)explode(' ', $x)[1], true));
$check('garden animals', $rows('SELECT slug FROM critter_kinds WHERE active = 1'), fn(array $c) => critter_img($c['slug']));
$check('decor pieces', $rows("SELECT slug, image FROM items WHERE category = 'decor'"), fn(array $i) => str_replace('{shape}', 'straight', yard_decor_image($i['slug'], (string)$i['image'])));

echo "== things\n";
$used = [];   // named by a live creature, a gatherable, a shop or a recipe; flowers are drawn from their own parts (flower_art.php)
foreach (['SELECT i.* FROM creature_drops d JOIN creatures c ON c.id = d.creature_id JOIN items i ON i.id = d.item_id WHERE c.active = 1', 'SELECT i.* FROM gatherables g JOIN items i ON i.id = g.item_id WHERE g.active = 1',
    'SELECT i.* FROM shop_stock s JOIN items i ON i.id = s.item_id', 'SELECT i.* FROM recipes r JOIN items i ON i.id = r.output_item_id', "SELECT * FROM items WHERE category NOT IN ('part', 'misc', 'other', 'flower')"] as $sql) foreach ($rows($sql) as $i) $used[$i['slug']] = $i;
foreach ($rows('SELECT ingredients FROM recipes') as $r) foreach (array_keys(json_decode((string)$r['ingredients'], true) ?: []) as $s) if ($i = q_one('SELECT * FROM items WHERE slug = ?', [$s])) $used[$s] = $i;
$drawn = array_filter($used, fn($i) => item_pic($i) === '' && flower_icon($i, 'md', '') !== '');
$check('things', array_diff_key($used, $drawn), fn(array $i) => item_pic($i));
ok(count($drawn) . ' cut and dried flowers are drawn by code', !array_filter($drawn, fn($i) => !preg_match('/^(cut|dried)-/', $i['slug'])), implode(' ', array_keys($drawn)));

echo "== folk and creatures\n";
$check('creatures', $rows('SELECT slug FROM creatures WHERE active = 1'), fn(array $c) => creature_image($c['slug'], true));
$check('people', $rows('SELECT * FROM npcs WHERE active = 1'), fn(array $n) => npc_portrait($n));
$check('people in the folk panel', $rows('SELECT * FROM npcs WHERE active = 1'), fn(array $n) => folk5_npc_img($n));
trail_sights_ensure_newfolk();   // the few made for a Sight
$folk = $rows('SELECT * FROM stop_folk WHERE active = 1');
// Four are of a kind nobody has painted (beaver, hermit crab, scarecrow, crab): the game shows them without a face. Named here so a fifth fails, and so does one that gets its picture.
$waiting = array_filter($folk, fn(array $f) => in_array($f['name'], ['Beaver Foreman', 'Mrs Whorl', 'Sir Barnaby', 'Pinchwell'], true));
ok('four villagers still wait for a face and a figure', count($waiting) === 4 && !array_filter($waiting, fn(array $f) => stop_folk_art($f, 'portrait') . stop_folk_art($f, 'sprite') !== ''));
$folk = array_diff_key($folk, $waiting);
$check('villagers, face', $folk, fn(array $f) => stop_folk_art($f, 'portrait'));
$check('villagers, figure', $folk, fn(array $f) => stop_folk_art($f, 'sprite'));
echo "== the Sights\n";
$at = []; $maps = trail_authored_all();
foreach ($rows('SELECT id FROM routes') as $r) foreach ($maps[$r['id']]['sections'] ?? [] as $x) foreach ($x['objs'] as $o) if (str_starts_with((string)$o[2], 'lm-')) $at[(string)$o[2]] = (string)$o[2];
$check('landmarks on live roads', $at, fn(string $k) => 'assets/img/trail/obj/' . $k . '.png');
rw_app_end();
