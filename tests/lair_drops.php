<?php
// 2.7.06: a lair guardian copies its template's drops, but not the ones gated to another region, and its own level replaces the template's level gate.
// php tests/lair_drops.php GAME_DIR   (an installed game; tests/lair_drops.sh)
$_SERVER['SCRIPT_NAME'] = '/adventure.php';
require $argv[1] . '/includes/bootstrap.php';
require_once $argv[1] . '/includes/landmarks.php';
$fails = 0;
function ok(string $what, bool $cond, $x = ''): void { global $fails; echo ($cond ? '  ok   ' : '  FAIL ') . $what . ($cond ? '' : '  ' . json_encode($x)) . "\n"; if (!$cond) $fails++; }
$na = (int)q_val("SELECT id FROM regions WHERE code = 'NA'"); $ids = q('SELECT id FROM items ORDER BY id LIMIT 3')->fetchAll(PDO::FETCH_COLUMN);
ok('setup: region NA and three items exist', $na > 0 && count($ids) === 3, [$na, $ids]);
$loc = db_insert('locations', ['name' => 'Zz Test Lair', 'slug' => 'zz-test-lair', 'landscape' => 'zzland', 'region_id' => $na]);
db_insert('landmarks', ['region_id' => $na, 'location_id' => $loc, 'kind' => 'lair', 'name' => 'Lair of the Zz Test', 'description' => 'test']);
$tpl = db_insert('creatures', ['slug' => 'zz-tpl', 'name' => 'Zz Template', 'size' => 'boss', 'landscapes' => 'zzland', 'level' => 20, 'hp' => 50, 'attack' => 5, 'defense' => 12, 'dmg_die' => 10, 'dmg_bonus' => 1, 'xp' => 100, 'description' => 'x', 'active' => 1]);
db_insert('creature_drops', ['creature_id' => $tpl, 'item_id' => $ids[0], 'chance' => 50, 'reg' => 'NA']);
db_insert('creature_drops', ['creature_id' => $tpl, 'item_id' => $ids[1], 'chance' => 50, 'reg' => 'EE']);
db_insert('creature_drops', ['creature_id' => $tpl, 'item_id' => $ids[2], 'chance' => 50, 'lvmin' => 30]);
ensure_lair_bosses();
$gid = (int)q_val("SELECT id FROM creatures WHERE slug = 'boss-zz-test-lair'");
ok('the lair got its guardian', $gid > 0);
$d = q('SELECT * FROM creature_drops WHERE creature_id = ?', [$gid])->fetchAll(); $by = array_column($d, null, 'item_id');
ok('a drop gated to the lair\'s own region is kept (with its gate)', isset($by[$ids[0]]) && $by[$ids[0]]['reg'] === 'NA', $d);
ok('a drop gated to another region is not copied', !isset($by[$ids[1]]), $d);
ok('the template\'s level gate is dropped (the guardian has its own level)', isset($by[$ids[2]]) && $by[$ids[2]]['lvmin'] === null, $d);
foreach ([$gid, $tpl] as $cid) { q('DELETE FROM creature_drops WHERE creature_id = ?', [$cid]); q('DELETE FROM creatures WHERE id = ?', [$cid]); }
q('DELETE FROM encyclopedia_entries WHERE unlock_key = ?', ['creature:boss-zz-test-lair']); q('DELETE FROM landmarks WHERE location_id = ?', [$loc]); q('DELETE FROM locations WHERE id = ?', [$loc]);
// 3.0.04 (claude/proposal-lair-drops.md): six keepers have their own tables (data/landmarks.txt 7th column); Smokecap's keeper is the Smokecap Salamander.
require_once $argv[1] . '/includes/adventure_data.php';
$SIX = [
    'Smokecap Caldera' => 'Newt Tail:60,Red Ochre:40,Slate Shard:25,Desert Gem:3',
    "Condor's Crag" => 'Storm Feather:60,Slate Shard:40,Red Ochre:25,Sky Talon:3',
    'Forge of the Cinder Wyrm' => 'Wyrm Scale:60,Red Ochre:40,Slate Shard:25,Wyrm Fang:3',
    'Lair of the Grey Wolf King' => 'Fox Fang:60,Frost Crystal:40,Reindeer Lichen:25,Elder Pelt:8',
    'Lair of the Hurricane Crab' => 'Titan Claw:60,Pearl:40,Sea Glass:25',
    'Barrow of the Frost Toad' => 'Croak Sac:70,Cottongrass:40,Frost Crystal:22,Reindeer Lichen:14,Aurora Ribbon:3',
];
$slugOf = fn(string $lair) => 'boss-' . (string)q_val("SELECT l.slug FROM landmarks lm JOIN locations l ON l.id = lm.location_id WHERE lm.kind = 'lair' AND lm.name = ?", [$lair]);
$dropsOf = function (string $lair) use ($slugOf): string {
    $o = [];
    foreach (q('SELECT d.chance, i.name FROM creature_drops d JOIN items i ON i.id = d.item_id WHERE d.creature_id = (SELECT id FROM creatures WHERE slug = ?) ORDER BY d.id', [$slugOf($lair)])->fetchAll() as $r) $o[] = $r['name'] . ':' . $r['chance'];
    return implode(',', $o);
};
foreach ($SIX as $lair => $want) ok("$lair: the keeper drops $want", $dropsOf($lair) === $want, $dropsOf($lair));
$sm = $slugOf('Smokecap Caldera');
ok('Smokecap keeper is the Smokecap Salamander (creature, page title, lair page)',
   q_val('SELECT name FROM creatures WHERE slug = ?', [$sm]) === 'Smokecap Salamander'
   && q_val('SELECT title FROM encyclopedia_entries WHERE unlock_key = ?', ['creature:' . $sm]) === 'Smokecap Salamander'
   && str_contains((string)q_val('SELECT body FROM encyclopedia_entries WHERE unlock_key = ?', ['landmark:' . substr($sm, 5)]), '[b]Keeper:[/b] Smokecap Salamander,'));
ok('the keeper page says Can drop with the new items and none of the old', (function () use ($sm) { $b = (string)q_val('SELECT body FROM encyclopedia_entries WHERE unlock_key = ?', ['creature:' . $sm]); return str_contains($b, 'Newt Tail') && !str_contains($b, 'Snowy Plume'); })());
ok('Great White Owl keeps the owl table (no own column)', $dropsOf('Den of the Great White Owl') !== '' && !str_contains($dropsOf('Den of the Great White Owl'), 'Pearl'), $dropsOf('Den of the Great White Owl'));

// Old world: put the six keepers back as the copy rule made them, edit two, then run the boot step.
$OLD = ['Smokecap Caldera', "Condor's Crag", 'Forge of the Cinder Wyrm', 'Lair of the Grey Wolf King', 'Lair of the Hurricane Crab', 'Barrow of the Frost Toad'];
foreach ($OLD as $lair) {
    lair_set_drops((int)q_val('SELECT id FROM creatures WHERE slug = ?', [$slugOf($lair)]), implode(',', array_map(fn($k, $v) => "$k:$v", array_keys(LAIR_DROPS_OLD_3004[$lair]), LAIR_DROPS_OLD_3004[$lair])));
    creature_page_drops($slugOf($lair));
}
q('UPDATE creatures SET name = ? WHERE slug = ?', ['Guardian of Smokecap Caldera', $sm]);
q('UPDATE encyclopedia_entries SET title = ? WHERE unlock_key = ?', ['Guardian of Smokecap Caldera', 'creature:' . $sm]);
q("UPDATE encyclopedia_entries SET body = REPLACE(body, '[b]Keeper:[/b] Smokecap Salamander,', '[b]Keeper:[/b] Guardian of Smokecap Caldera,') WHERE unlock_key = ?", ['landmark:' . substr($sm, 5)]);
ok('setup: an old-world keeper page lists the old Can drop line', str_contains((string)q_val('SELECT body FROM encyclopedia_entries WHERE unlock_key = ?', ['creature:' . $sm]), 'Snowy Plume'));
$crab = (int)q_val('SELECT id FROM creatures WHERE slug = ?', [$slugOf('Lair of the Hurricane Crab')]);
q('UPDATE creature_drops SET chance = 61 WHERE creature_id = ? AND chance = 60', [$crab]);   // an admin edit: that table stays
$toad = (int)q_val('SELECT id FROM creatures WHERE slug = ?', [$slugOf('Barrow of the Frost Toad')]);
db_insert('creature_drops', ['creature_id' => $toad, 'special' => 'guide', 'chance' => 5]);   // an extra row: that table stays
$editedCrab = $dropsOf('Lair of the Hurricane Crab'); $editedToad = $dropsOf('Barrow of the Frost Toad');
lair_drops_3004();
foreach (['Smokecap Caldera', "Condor's Crag", 'Forge of the Cinder Wyrm', 'Lair of the Grey Wolf King'] as $lair) ok("boot step: $lair gets its own table", $dropsOf($lair) === $SIX[$lair], $dropsOf($lair));
ok('boot step: an edited table (Crab chance changed) is left alone', $dropsOf('Lair of the Hurricane Crab') === $editedCrab && str_contains($editedCrab, 'Turtle Scute:61'), $dropsOf('Lair of the Hurricane Crab'));
ok('boot step: a table with an extra row (Toad) is left alone', $dropsOf('Barrow of the Frost Toad') === $editedToad && str_contains($editedToad, 'Regent Plume') && (int)q_val('SELECT COUNT(*) FROM creature_drops WHERE creature_id = ?', [$toad]) === 6);
ok('boot step: Smokecap renamed (creature, page title, lair page Keeper line)', q_val('SELECT name FROM creatures WHERE slug = ?', [$sm]) === 'Smokecap Salamander'
   && q_val('SELECT title FROM encyclopedia_entries WHERE unlock_key = ?', ['creature:' . $sm]) === 'Smokecap Salamander'
   && str_contains((string)q_val('SELECT body FROM encyclopedia_entries WHERE unlock_key = ?', ['landmark:' . substr($sm, 5)]), '[b]Keeper:[/b] Smokecap Salamander,'));
$pg = (string)q_val('SELECT body FROM encyclopedia_entries WHERE unlock_key = ?', ['creature:' . $sm]);
ok('boot step: the Can drop line is rewritten, once', str_contains($pg, 'Newt Tail') && !str_contains($pg, 'Snowy Plume') && substr_count($pg, '[b]Can drop:[/b]') === 1, $pg);
$snap = fn() => json_encode([array_map($dropsOf, array_keys($SIX)), q('SELECT name FROM creatures WHERE slug = ?', [$sm])->fetchAll(), q("SELECT title, body FROM encyclopedia_entries WHERE unlock_key LIKE 'creature:boss-%' ORDER BY id")->fetchAll()]);
$before = $snap(); lair_drops_3004(); lair_drops_3004();
ok('boot step is idempotent (second and third run change nothing)', $snap() === $before);
// the 3.0.04 edit of an old keeper that an admin has already fixed by hand: the new table is "not the copied one", so it is never touched
lair_set_drops((int)q_val('SELECT id FROM creatures WHERE slug = ?', [$slugOf('Smokecap Caldera')]), 'Pearl:50');
lair_drops_3004();
ok('boot step: an admin\'s own table stays', $dropsOf('Smokecap Caldera') === 'Pearl:50');
echo $fails ? "$fails FAILED\n" : "ok\n"; exit($fails ? 1 : 0);
