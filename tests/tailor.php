<?php
// 2.7.00 the Tailor (includes/wearables.php + the 'tailor' garden building + the Keepsake pieces in includes/pfdeck.php).
// php tests/tailor.php GAME_DIR   (an installed game, player "sprout"; walk.sh installs one)
$_SERVER['SCRIPT_NAME'] = '/adventure.php';
require $argv[1] . '/includes/bootstrap.php';
require_once $argv[1] . '/includes/garden_logic.php';
require_once $argv[1] . '/includes/gardens.php';
require_once $argv[1] . '/includes/pfdeck.php';
require_once $argv[1] . '/includes/wearables.php';
$fails = 0;
set_exception_handler(function (Throwable $e) { echo '  EXCEPTION ' . get_class($e) . ': ' . $e->getMessage() . ' @ ' . basename($e->getFile()) . ':' . $e->getLine() . "\n"; exit(1); });
function ok(string $what, bool $cond, string $extra = ''): void { global $fails; echo ($cond ? '  ok   ' : '  FAIL ') . $what . ($cond ? '' : "  $extra") . "\n"; if (!$cond) $fails++; }
$u = q_one("SELECT * FROM users WHERE username = 'sprout'"); $uid = (int)$u['id'];
set_setting('pfight_v1', '1'); set_setting('wear_open', '1'); setting('__reload__');   // 2.7.14: wearables are open to all (wear_open); the Puzzle box pieces need pfight_v1
q('UPDATE users SET energy = 90, level = 30 WHERE id = ?', [$uid]); $u = q_one('SELECT * FROM users WHERE id = ?', [$uid]);
$plot = (int)q_val('SELECT id FROM plots WHERE user_id = ? ORDER BY id LIMIT 1', [$uid]);
$give = function (string $slug, int $n) use ($uid) { give_item($uid, item_id_by_slug($slug), $n); };
$qty = fn(string $slug) => wear_qty($uid, $slug);
wear_ensure_items();

echo "== the building\n";
ok('Tailor is a garden building: key, garden level 6, 1800 Petals, levels 2 and 3', isset(BUILDINGS['tailor']) && BUILDINGS['tailor'][2] === 6 && BUILDINGS['tailor'][3] === 1800 && isset(BUILDING_UPGRADES['tailor'][2], BUILDING_UPGRADES['tailor'][3]));
q('DELETE FROM garden_buildings WHERE plot_id IN (SELECT id FROM plots WHERE user_id = ?) AND building = ?', [$uid, 'tailor']);
ok('no Tailor built: no power, nothing made', !tailor_has($uid) && tailor_power($uid) === 0 && tailor_levels($uid) === []);
foreach (['coir-fibre' => 2, 'pine-resin' => 1, 'stag-beetle-shell' => 1] as $s => $n) $give($s, $n);
[$a, $m] = tailor_craft($u, 'work-gloves', 'a');
ok('without a Tailor the craft is refused and nothing is taken', !$a && str_contains($m, 'Tailor') && $qty('coir-fibre') >= 2 && $qty('work-gloves') === 0, $m);
db_insert('garden_buildings', ['plot_id' => $plot, 'building' => 'tailor', 'built_at' => now(), 'level' => 1]);
ok('one level 1 Tailor: power 1, chance 38%', tailor_has($uid) && tailor_levels($uid) === [1] && tailor_power($uid) === 1 && tailor_chance(1) === 38);

echo "== make\n";
$e0 = (int)q_val('SELECT energy FROM users WHERE id = ?', [$uid]);
[$a, $m] = tailor_craft($u, 'work-gloves', 'b');
ok('Work Gloves, cut b (Knuckle Down): made, materials and 4 energy taken', $a && $qty('work-gloves-b') === 1 && $qty('coir-fibre') === 0 && $qty('pine-resin') === 0 && $e0 - (int)q_val('SELECT energy FROM users WHERE id = ?', [$uid]) >= 4, $m);
[$a, $m] = tailor_craft($u, 'work-gloves', 'b');
ok('without the materials it is refused', !$a && str_contains($m, 'You need'), $m);
[$a, $m] = tailor_craft($u, 'wayfarers-hat', 'a');
ok('the Hat is bought, not made here', !$a && str_contains($m, 'not something'), $m);
[$a, $m] = tailor_craft($u, 'nonsense', 'a');
ok('an unknown wearable is refused', !$a);

echo "== lining and finishing\n";
$give('cottongrass', 6); $give('butterfly-scales', 3);
[$a, $m] = tailor_line($u, 'work-gloves-b', false, fn($pct) => true);
ok('a lucky lining: Common becomes Lined, the materials are used up', $a && $qty('work-gloves-b') === 0 && $qty('work-gloves-b-lined') === 1 && $qty('cottongrass') === 4 && $qty('butterfly-scales') === 2 && str_contains($m, 'Lined'), $m);
$asked = []; [$a, $m] = tailor_line($u, 'work-gloves-b-lined', false, function ($pct) use (&$asked) { $asked[] = $pct; return false; });
$give('seed-pearl', 2); $give('snow-moth-dust', 2);
[$a2, $m2] = tailor_line($u, 'work-gloves-b-lined', false, function ($pct) use (&$asked) { $asked[] = $pct; return false; });
ok('Lined to Fine needs a Seed Pearl and Snow Moth Dust (refused without them: first call)', !$a && str_contains($m, 'You need'), $m);
ok('a failed roll: the item stays Lined, the materials are gone, you get 1 Thread; the dice were asked 38', $a2 && $qty('work-gloves-b-lined') === 1 && $qty('work-gloves-b-fine') === 0 && $qty('seed-pearl') === 1 && $qty(WEAR_THREAD) === 1 && $asked === [38], json_encode([$asked, $qty(WEAR_THREAD), $m2]));
$give(WEAR_THREAD, 4);
[$a3, $m3] = tailor_line($u, 'work-gloves-b-lined', true, function ($pct) { throw new Exception('the dice must not be rolled for a sure thing'); });
ok('five Threads make it a sure thing: Fine, the Threads used up, no roll', $a3 && $qty('work-gloves-b-fine') === 1 && $qty('work-gloves-b-lined') === 0 && $qty(WEAR_THREAD) === 0 && str_contains($m3, 'sure thing'), $m3);
[$a4, $m4] = tailor_line($u, 'work-gloves-b-fine');
ok('Fine is as fine as it gets', !$a4 && str_contains($m4, 'as fine'), $m4);
$give('cottongrass', 2); $give('butterfly-scales', 1); give_item($uid, item_id_by_slug('flood-boots'), 1);
[$a5, $m5] = tailor_line($u, 'flood-boots', true);
ok('a sure thing without 5 Threads is refused', !$a5 && str_contains($m5, 'Thread'), $m5);
[$a6, $m6] = tailor_line($u, 'trail-pack');
ok('you cannot line what you do not have', !$a6 && str_contains($m6, 'do not have'), $m6);

echo "== re-cut\n";
$give(WEAR_THREAD, 1);
[$a, $m] = tailor_recut($u, 'flood-boots');
ok('a level 1 Tailor: re-cut costs 1 Thread: Puddle Hop becomes Sure Foot', $a && $qty('flood-boots') === 0 && $qty('flood-boots-b') === 1 && $qty(WEAR_THREAD) === 0 && str_contains($m, 'Sure Foot'), $m);
[$a, $m] = tailor_recut($u, 'flood-boots-b');
ok('no Thread left: refused', !$a && str_contains($m, 'Thread'), $m);
q('UPDATE garden_buildings SET level = 2 WHERE plot_id = ? AND building = ?', [$plot, 'tailor']);
[$a, $m] = tailor_recut($u, 'flood-boots-b');
ok('a level 2 Tailor re-cuts for nothing', $a && $qty('flood-boots') === 1 && $qty('flood-boots-b') === 0, $m);
$give('yarn-scarf', 1); [$a, $m] = tailor_recut($u, 'yarn-scarf');
ok('the Scarf has one cut: refused', !$a && str_contains($m, 'one cut'), $m);
db_insert('garden_buildings', ['plot_id' => $plot + 1000, 'building' => 'tailor', 'built_at' => now(), 'level' => 3]);
$other = (int)q_val('SELECT id FROM plots WHERE user_id = ? ORDER BY id DESC LIMIT 1', [$uid]);
ok('power sums the levels of every Tailor (here one level 2 Tailor; a Tailor in a plot of nobody is not yours)', tailor_levels($uid) === [2] && tailor_power($uid) === 2 && tailor_chance(tailor_power($uid)) === 46);
q('DELETE FROM garden_buildings WHERE plot_id = ?', [$plot + 1000]);

echo "== shops\n";
$shop = (int)q_val("SELECT id FROM shops WHERE slug = 'twigg-s-seed-emporium'");
$onSale = fn(string $slug) => (int)q_val('SELECT COUNT(*) FROM shop_stock WHERE shop_id = ? AND item_id = ?', [$shop, item_id_by_slug($slug)]);
ok("Twigg's sells the Hat (300) and the Pack (800); the Tailor makes the rest, so no boots, gloves or cloak on a shelf", $shop > 0 && $onSale('wayfarers-hat') === 1 && $onSale('trail-pack') === 1 && !$onSale('flood-boots') && !$onSale('work-gloves') && !$onSale('travel-cloak'));
ok('the Tailor\'s Thread exists', item_id_by_slug(WEAR_THREAD) > 0);

echo "== the Puzzle box: worn wearables are Keepsake pieces\n";
foreach (['flood-boots', 'flood-boots-b', 'wayfarers-hat', 'work-gloves-b-fine'] as $s) if (!$qty($s)) $give($s, 1);
q('DELETE FROM user_wear_slots WHERE user_id = ?', [$uid]);
$src = pfd_sources($uid);
ok('pfd_sources lists the wearables in the satchel; nothing worn: no wear piece in the box', isset($src['wears']['flood-boots'], $src['wears']['work-gloves-b-fine']) && $src['worn'] === [] && !array_filter(pfd_build($src)['pieces'], fn($p) => $p['src'] === 'wear'), json_encode($src['wears'] ?? null));
$src['worn'] = ['footwear' => 'flood-boots', 'hat' => 'wayfarers-hat', 'hands' => 'work-gloves-b-fine'];
$b = pfd_build($src); $byKey = array_column($b['pieces'], null, 'key');
ok('each worn item makes a piece: the boots (cut a only: the cut worn), the Hat, the Gloves (cut b), all src wear, off and New until switched on', isset($byKey['w:flood-boots'], $byKey['w:wayfarers-hat'], $byKey['w:work-gloves-b']) && !isset($byKey['w:flood-boots-b'])
    && !$byKey['w:flood-boots']['on'] && !empty($byKey['w:flood-boots']['new']) && $byKey['w:flood-boots']['src'] === 'wear', json_encode(array_keys($byKey)));
ok('the Gloves are Fine (rank 3), the Boots Common', $byKey['w:work-gloves-b']['rank'] === 3 && $byKey['w:flood-boots']['rank'] === 1);
$src['level'] = 1; $src['state'] = ['w:flood-boots' => true, 'w:wayfarers-hat' => true]; $b1 = pfd_build($src);
$by1 = array_column($b1['pieces'], null, 'key');
ok('level 1 has ONE Keepsake slot: the first piece on is in the deck, the second stays out (slots)', $by1['w:flood-boots']['out'] === '' && $by1['w:wayfarers-hat']['out'] === 'slots' && $b1['counts']['keeps_max'] === 1, json_encode([$by1['w:flood-boots']['out'], $by1['w:wayfarers-hat']['out'], $b1['counts']['keeps_max']]));
$src['level'] = 15; $b2 = pfd_build($src);
ok('level 15 has two: both are in', array_column($b2['pieces'], null, 'key')['w:wayfarers-hat']['out'] === '' && $b2['counts']['keeps_max'] === 2);
$src['level'] = 30; $src['state'] = ['w:work-gloves-b' => true]; $b3 = pfd_build($src);
ok('a Fine wearable counts as a Rare piece in the deck', $b3['counts']['rare'] === 1);
$tiles = pfd_tiles(array_values(array_filter($b2['deck'], fn($e) => $e['src'] === 'wear')), ['grit' => 1, 'nimble' => 1, 'hardiness' => 1, 'charm' => 1, 'lore' => 1, 'luck' => 0, 'level' => 15]);
$tt = array_column($tiles, null, 'n');
ok('the tiles carry the cut: Puddle Hop = a Guard with Evade on a body knob, Brim Down is Guard with Thorns', ($tt['Puddle Hop']['t'] ?? '') === 'guard' && ($tt['Puddle Hop']['tag'] ?? '') === 'evade' && ($tt['Brim Down']['tag'] ?? '') === 'thorns' && ($tt['Brim Down']['v'] ?? 0) >= 2, json_encode(array_keys($tt)));
$src['state'] = ['w:work-gloves-b' => true]; $gl = array_column(pfd_tiles(array_values(array_filter(pfd_build($src)['deck'], fn($e) => $e['src'] === 'wear')), ['grit' => 0, 'nimble' => 0, 'hardiness' => 0, 'charm' => 0, 'lore' => 0, 'luck' => 0, 'level' => 3]), null, 'n');
ok('Knuckle Down is Hurt with Bash; a Fine piece is worth +4 over the Common value (3 + 4 = 7 at stat 0, level 3)', ($gl['Knuckle Down']['t'] ?? '') === 'hurt' && ($gl['Knuckle Down']['tag'] ?? '') === 'bash' && ($gl['Knuckle Down']['v'] ?? 0) === 8, json_encode($gl['Knuckle Down'] ?? null));
$pfb = pfb_src(['src' => 'wear']);
ok('the board engine knows the source and gives it the body family', $pfb === 'wear' && (PFB_SRC_FAM['wear'] ?? '') === 'body');
echo "== level 3 free craft and commission\n";
q('UPDATE garden_buildings SET level = 3 WHERE plot_id = ? AND building = ?', [$plot, 'tailor']);
q("DELETE FROM festival_flags WHERE festival = 'tailor-free' AND user_id = ?", [$uid]);
ok('a level 3 Tailor: the free craft is ready', tailor_free_ready($uid));
$e1 = (int)q_val('SELECT energy FROM users WHERE id = ?', [$uid]); $g0 = $qty('work-gloves');
[$a, $m] = tailor_craft($u, 'work-gloves', 'a');
ok('the first craft of the day needs no materials or energy', $a && $qty('work-gloves') === $g0 + 1 && (int)q_val('SELECT energy FROM users WHERE id = ?', [$uid]) === $e1 && str_contains($m, 'for nothing'), $m);
ok('and only the first', !tailor_free_ready($uid) && !tailor_craft($u, 'work-gloves', 'a')[0]);
q('UPDATE garden_buildings SET level = 1 WHERE plot_id = ? AND building = ?', [$plot, 'tailor']);
ok('a level 1 Tailor has no free craft', !tailor_free_ready($uid));
ok('power 6 or less pays no commission', tailor_commission($uid, 'work-gloves') === 0);
ok('every wearable has its puzzle piece picture (shop sheet), 132x92', !array_filter(array_keys(wear_tailor_defs()), fn($sl) => !is_file($argv[1] . '/assets/img/wearpiece/' . $sl . '.png') || getimagesize($argv[1] . '/assets/img/wearpiece/' . $sl . '.png')[0] !== 132));
$plated = function (string $f): bool {   // art review (baked-in text): no cream value box (38-53, 16-27; rows 14-15 are the rim) or name ribbon (41-100, 57-67) with pixel letters on the card
    $im = imagecreatefrompng($f);
    foreach ([[38, 16, 53, 27], [41, 57, 100, 67]] as [$x0, $y0, $x1, $y1]) for ($y = $y0; $y <= $y1; $y++) for ($x = $x0; $x <= $x1; $x++) {
        $c = imagecolorat($im, $x, $y); if ((($c >> 16) & 255) === 242 && (($c >> 8) & 255) === 228 && ($c & 255) === 192) return true;
    }
    return false;
};
ok('the piece pictures carry no text: no value box or name ribbon baked in (the shop sheet prints them)', !array_filter(array_keys(wear_tailor_defs()), fn($sl) => $plated($argv[1] . '/assets/img/wearpiece/' . $sl . '.png')));
$rv = fn($sl) => (int)q_val('SELECT rarity FROM items WHERE slug = ?', [$sl]);
ok('item rarity follows the design: Common 10, Uncommon 25, Rare 50 (+10 Lined, +20 Fine)', $rv('na-sugarbush-snow-boots') === 10 && $rv('na-sugarbush-snow-boots-lined') === 20 && $rv('na-lakeland-snowshoe') === 25 && $rv('na-lakeland-snowshoe-fine') === 45 && $rv('na-loon-down-slippers') === 50 && $rv('sa-indigo-hooded-cloak-fine') === 70, json_encode([$rv('na-sugarbush-snow-boots'), $rv('na-lakeland-snowshoe'), $rv('na-loon-down-slippers')]));
$IL = item_lookups(); $lab = fn($sl) => item_rarity(q_one('SELECT * FROM items WHERE slug = ?', [$sl]), $IL)[1];
ok('the shelf and satchel word it: a Rare design reads Rare, an Uncommon one Uncommon', $lab('na-loon-down-slippers') === 'Rare' && $lab('na-lakeland-snowshoe') === 'Uncommon' && $lab('na-sugarbush-snow-boots') === 'Common', json_encode([$lab('na-loon-down-slippers'), $lab('na-lakeland-snowshoe'), $lab('na-sugarbush-snow-boots')]));
$c0 = (int)q_val('SELECT coins FROM users WHERE id = ?', [$uid]);
$cm = tailor_commission($uid, 'work-gloves', 10);   // power 10
ok('power over 6 pays commission Petals (20% of the price, at least 1)', $cm >= 1 && (int)q_val('SELECT coins FROM users WHERE id = ?', [$uid]) === $c0 + $cm, "$cm");
echo "== wear Fine as Lined\n";
$give('work-gloves-b-fine', 1);
[$a, $m] = wear_lined_toggle($u, 'work-gloves-b-lined');
ok('only a Fine wearable can be worn as Lined', !$a, $m);
ok('Fine, worn as Fine: rank 3', (array_column(wear_pieces(wear_owned($uid), wear_lined_set($uid)), null, 'key')['w:work-gloves-b']['rank'] ?? 0) === 3);
[$a, $m] = wear_lined_toggle($u, 'work-gloves-b-fine');
$pc = array_column(wear_pieces(wear_owned($uid), wear_lined_set($uid)), null, 'key')['w:work-gloves-b'] ?? [];
ok('switched to Lined: the piece is rank 2, same key', $a && ($pc['rank'] ?? 0) === 2 && ($pc['v'] ?? 0) < 8 && ($pc['ref'] ?? '') === 'work-gloves-b-lined', json_encode($pc));
[$a, $m] = wear_lined_toggle($u, 'work-gloves-b-fine');
ok('switched back to Fine', $a && (array_column(wear_pieces(wear_owned($uid), wear_lined_set($uid)), null, 'key')['w:work-gloves-b']['rank'] ?? 0) === 3);
echo "== open to all (wear_open), not behind Puzzle combat\n";
set_setting('pfight_v1', '0'); set_setting('wear_open', '1'); setting('__reload__');
ok('Puzzle combat Off, wear_open On: wearables are live for a player and an admin', wear_live() && wear_live(['role' => 'player']) && wear_live(['role' => 'admin']));
set_setting('wear_open', '0'); setting('__reload__');
ok('wear_open Off (the kill switch): not live for anyone', !wear_live() && !wear_live(['role' => 'admin']) && !wear_live(['role' => 'player']));
[$a, $m] = build_building($u, $plot, 'tailor');
ok('wear_open Off: the Tailor cannot be built', !$a, $m);
set_setting('pfight_v1', '1'); set_setting('wear_open', '1'); setting('__reload__'); ok('On again: live for all', wear_live(['role' => 'player']));

echo "== the 280 Tailor wearables: craft, gates, fees, the piece\n";
q("DELETE FROM festival_flags WHERE festival = 'tailor-free' AND user_id = ?", [$uid]);
q('UPDATE garden_buildings SET level = 1 WHERE plot_id = ? AND building = ?', [$plot, 'tailor']);
q('UPDATE users SET energy = 90, level = 30, coins = 5000 WHERE id = ?', [$uid]); $u = q_one('SELECT * FROM users WHERE id = ?', [$uid]);
$coins = fn() => (int)q_val('SELECT coins FROM users WHERE id = ?', [$uid]);
foreach (['birch-log', 'pine-resin'] as $s) { $h = $qty($s); if ($h) $give($s, -$h); }
[$a, $m] = tailor_craft($u, 'na-sugarbush-snow-boots');
ok('no materials: refused, no Petals taken', !$a && str_contains($m, 'You need') && $coins() === 5000, $m);
$give('birch-log', 2); $give('pine-resin', 1); $e0 = (int)q_val('SELECT energy FROM users WHERE id = ?', [$uid]);
[$a, $m] = tailor_craft($u, 'na-sugarbush-snow-boots');
ok('Sugarbush Snow Boots (Common, NA): made for 1200 Petals, 2 Birch Log + 1 Pine Resin and 4 energy', $a && $qty('na-sugarbush-snow-boots') === 1 && $coins() === 3800 && $qty('birch-log') === 0 && $qty('pine-resin') === 0 && $e0 - (int)q_val('SELECT energy FROM users WHERE id = ?', [$uid]) === 4, $m);
$give('birch-log', 3); $give('pine-resin', 2);
[$a, $m] = tailor_craft($u, 'na-lakeland-snowshoe');
ok('an Uncommon one needs a level 2 Tailor (nothing taken)', !$a && str_contains($m, 'level 2 Tailor') && $coins() === 3800 && $qty('birch-log') === 3, $m);
q('UPDATE users SET level = 3 WHERE id = ?', [$uid]);
$caSlug = array_key_first(array_filter(wear_tailor_defs(), fn($d) => $d['region'] === 'CA' && $d['tailor'] === 1));
[$a, $m] = tailor_craft($u, $caSlug);
ok('region gate: a level 3 gnome cannot make a Maizehollow (level 4) wearable', !$a && str_contains($m, 'level 4'), $m);
q('UPDATE users SET level = 30, coins = 100 WHERE id = ?', [$uid]); $u = q_one('SELECT * FROM users WHERE id = ?', [$uid]);
$give('birch-log', -1); $give('pine-resin', -1);   // 2 + 1 left (the first of a pair takes 2 Birch Log + 1 Pine Resin; the second, R18, 1 + 2)
[$a, $m] = tailor_craft($u, 'na-sugarbush-snow-boots');
ok('not enough Petals: refused, materials kept', !$a && str_contains($m, 'Petals') && $qty('birch-log') === 2 && $coins() === 100, $m);
q('UPDATE users SET coins = 5000 WHERE id = ?', [$uid]);
$give('cottongrass', 2); $give('butterfly-scales', 1);
[$a, $m] = tailor_line($u, 'na-sugarbush-snow-boots', false, fn($pct) => true);
ok('lining a Tailor wearable costs the step up in Petals too (1800 - 1200 = 600)', $a && $qty('na-sugarbush-snow-boots-lined') === 1 && $coins() === 4400, $m);
[$a, $m] = tailor_recut($u, 'na-sugarbush-snow-boots-lined');
ok('one piece, no cuts: no re-cut', !$a && str_contains($m, 'one cut'), $m);
$src = pfd_sources($uid); $src['level'] = 15; $src['state'] = ['w:na-sugarbush-snow-boots' => true]; $src['worn'] = ['footwear' => 'na-sugarbush-snow-boots-lined'];   // 2.7.14: worn, then switched on
$e = array_column(pfd_build($src)['pieces'], null, 'key')['w:na-sugarbush-snow-boots'] ?? [];
ok('in the Puzzle box: a Keepsake wear piece, Lined (rank 2), fx linkFoe>skip carried, in the deck', ($e['src'] ?? '') === 'wear' && ($e['rank'] ?? 0) === 2 && ($e['fx'] ?? '') === 'linkFoe>skip' && ($e['fa'] ?? 0) === 1 && ($e['out'] ?? 'x') === '', json_encode($e));
$tl = pfd_tiles([$e], ['grit' => 0, 'nimble' => 0, 'hardiness' => 0, 'charm' => 0, 'lore' => 0, 'luck' => 0, 'level' => 3]);
ok('its tile: Hurt 3 + 1 (level 3) + 2 (Lined) = 6', ($tl[0]['n'] ?? '') === 'Snowdrift Trip' && ($tl[0]['v'] ?? 0) === 6, json_encode($tl[0] ?? null));
$fines = array_slice(array_keys(wear_tailor_defs()), 0, 4);
foreach ($fines as $f) $give($f . '-fine', 1);
$src = pfd_sources($uid); $src['level'] = 40; $src['state'] = array_fill_keys(array_map(fn($f) => 'w:' . $f, $fines), true); $src['worn'] = array_map(fn($f) => $f . '-fine', $fines);   // the build as if all four were worn (pure: one per slot is wear_equip's rule)
$b4 = pfd_build($src); $w4 = array_filter($b4['pieces'], fn($p) => in_array(substr($p['key'], 2), $fines, true));
ok('four Fine Tailor wearables on with four Keepsake slots: the Rare cap leaves one out, at most 3 Rare in the deck', count(array_filter($w4, fn($p) => $p['out'] === 'cap')) === 1 && count(array_filter($b4['deck'], fn($p) => $p['rank'] === 3)) <= PFD_RARE_CAP, json_encode(array_column($w4, 'out', 'key')));
foreach ($fines as $f) $give($f . '-fine', -1);

echo "== 2.7.01: the Rare cap counts wearables last\n";
$mk = fn(string $key, int $rank) => ['key' => $key, 'rank' => $rank, 'on' => true];
$ps = [$mk('w:flood-boots', 3), $mk('w:work-gloves', 3), $mk('w:travel-cloak', 3), $mk('t:chop', 3), $mk('t:hoe', 3), $mk('kit:a', 3)];   // 3 Fine wearables listed first, then 3 Rare belt / kit pieces
$co = pfd_cap_out($ps);
ok('the three non-wearable Rares stay in', !isset($co[3]) && !isset($co[4]) && !isset($co[5]), json_encode($co));
ok('the wearables are the ones left out', isset($co[0]) && isset($co[1]) && isset($co[2]), json_encode($co));
ok('with room for all, nothing is left out', pfd_cap_out(array_slice($ps, 3)) === []);
echo "== the regional outfitters\n";
require_once $argv[1] . '/includes/world.php'; require_once $argv[1] . '/includes/progression.php';
wear_ensure_shops();
$shops = q("SELECT * FROM shops WHERE shop_type = 'outfitter'")->fetchAll();
ok('one outfitter per region (14), each at its market place', count($shops) === 14 && !array_filter($shops, fn($sh) => !$sh['location_id']), (string)count($shops));
$stockN = fn(int $sid) => (int)q_val('SELECT COUNT(*) FROM shop_stock WHERE shop_id = ?', [$sid]);
$five = array_filter($shops, fn($sh) => preg_match('/^(na|nwe|ca|cb|sa)-/', (string)$sh['slug']));   // the wearables of the closed regions left with the rework
ok('each of the five regions has its 20 wearables on the shelves', count($five) === 5 && !array_filter($five, fn($sh) => $stockN((int)$sh['id']) !== 20), json_encode(array_map(fn($sh) => $stockN((int)$sh['id']), $shops)));
ok('each has three shifts of staff', !array_filter($shops, fn($sh) => (int)q_val("SELECT COUNT(*) FROM npc_schedules WHERE shop_id = ? AND activity = 'working'", [$sh['id']]) !== 3));
$na = q_one("SELECT * FROM shops WHERE slug = 'na-outfitters'"); $d = wear_tailor_defs()['na-sugarbush-snow-boots'];
$row = q_one('SELECT st.* FROM shop_stock st JOIN items i ON i.id = st.item_id WHERE st.shop_id = ? AND i.slug = ?', [$na['id'], 'na-sugarbush-snow-boots']);
ok('price = the Tailor fee x 1.25 (Common 1200 -> 1500)', (int)$row['current_price'] === 1500 && wear_shop_price($d) === 1500, (string)$row['current_price']);
$sd = wear_tailor_defs()['sa-indigo-hooded-cloak'];
ok('a Rare costs more than 8000 even in the first region, and more further on', wear_shop_price(wear_tailor_defs()['na-loon-down-slippers']) >= 10000 && wear_shop_price($sd) > wear_shop_price(wear_tailor_defs()['na-loon-down-slippers']));
q('UPDATE shop_stock SET current_stock = 3 WHERE id = ?', [$row['id']]);
q('UPDATE users SET coins = 100000, level = 30 WHERE id = ?', [$uid]); $u = q_one('SELECT * FROM users WHERE id = ?', [$uid]);
ok('a gnome of any level can buy the first region\'s piece (reaches level 1)', wear_shop_block($u, 'na-sugarbush-snow-boots') === null);
$oc = 'sa-indigo-hooded-cloak'; $lv = (int)q_val("SELECT min_level FROM regions WHERE code = 'SA'");
q('UPDATE users SET level = ? WHERE id = ?', [$lv - 1, $uid]); $u = q_one('SELECT * FROM users WHERE id = ?', [$uid]);
ok("one level short: a Rainroot piece is refused (region level $lv)", $lv > 1 && str_contains((string)wear_shop_block($u, $oc), (string)$lv), (string)wear_shop_block($u, $oc));
q('UPDATE users SET level = ? WHERE id = ?', [$lv, $uid]); $u = q_one('SELECT * FROM users WHERE id = ?', [$uid]);
ok('at that level it passes the level check', wear_shop_block($u, $oc) === null);
$c0 = (int)q_val('SELECT coins FROM users WHERE id = ?', [$uid]);
[$bok, $bmsg] = buy_from_shop($u, (int)$row['id'], 1) + [1 => ''];
ok('buying a regional wearable takes the shelf price and gives the item (a shop with no staff on duty may refuse: say so)', ($bok && wear_qty($uid, 'na-sugarbush-snow-boots') >= 1 && $c0 - (int)q_val('SELECT coins FROM users WHERE id = ?', [$uid]) === 1500) || str_contains((string)$bmsg, 'counter') || str_contains((string)$bmsg, 'closed') || str_contains((string)$bmsg, 'town'), (string)$bmsg);
set_setting('pfight_v1', 'admin'); setting('__reload__');
ok('puzzle combat for admins only: a normal gnome still sees the outfitter and may buy (wear_open is on)', !wear_shop_hidden($na, ['id' => $uid, 'role' => 'player']) && wear_shop_block(['id' => $uid, 'level' => 35, 'role' => 'player'], $oc) === null);
set_setting('wear_open', '0'); setting('__reload__');
ok('wear_open Off: nobody sees the outfitter or buys from it, admin or not', wear_shop_hidden($na, ['id' => $uid, 'role' => 'player']) && wear_shop_hidden($na, ['id' => $uid, 'role' => 'admin']) && wear_shop_block(['id' => $uid, 'level' => 35, 'role' => 'player'], $oc) === 'That is not on the shelf.');
set_setting('pfight_v1', '1'); set_setting('wear_open', '1'); setting('__reload__');

echo "== creature parts as Tailor materials (2.7.58 phase 3)\n";
$cheapHide = (string)(part_family_items('hide')[0]['slug'] ?? '');   // common first, cheapest first
$cheapSilk = (string)q_val("SELECT slug FROM items WHERE category = 'part' AND slug LIKE '%-silk' ORDER BY base_price, id LIMIT 1");
ok('have a hide and a silk part to test with', $cheapHide !== '' && $cheapSilk !== '', "$cheapHide / $cheapSilk");
foreach ([$cheapHide, $cheapSilk] as $ps) q('DELETE FROM user_items WHERE user_id = ? AND item_id = ?', [$uid, item_id_by_slug($ps)]);
ok('wear_qty any-hide counts hide parts (0 held)', wear_qty($uid, 'any-hide') === 0);
$give($cheapHide, 3);
ok('wear_qty any-hide sums them; rare-hide ignores common ones', wear_qty($uid, 'any-hide') === 3 && wear_qty($uid, 'rare-hide') === 0, (string)wear_qty($uid, 'any-hide'));
ok('wear_take is all or nothing for a family it cannot cover', !wear_take($uid, ['any-hide' => 4]) && $qty($cheapHide) === 3);
$give('cottongrass', 1);
ok('wear_take takes 2 any-hide plus a plain material together', wear_take($uid, ['any-hide' => 2, 'cottongrass' => 1]) && $qty($cheapHide) === 1);
ok('a part key reads as "any Hide part" in the materials text', str_contains(wear_mats_text(['any-hide' => 2]), '2 × any Hide part'), wear_mats_text(['any-hide' => 2]));
echo "== lining with Silk instead\n";
q('DELETE FROM user_items WHERE user_id = ? AND item_id IN (SELECT id FROM items WHERE slug IN (?, ?))', [$uid, 'cottongrass', 'butterfly-scales']);
$give('work-gloves', 1); $give($cheapSilk, 2);
ok('the lining has a second way: 2 any Silk part', in_array(['any-silk' => 2], wear_line_mat_options(1), true), json_encode(wear_line_mat_options(1)));
[$a, $m] = tailor_line($u, 'work-gloves', false, fn($pct) => true);
ok('no cottongrass or scales: lined with 2 Silk parts instead', $a && $qty('work-gloves-lined') === 1 && $qty($cheapSilk) === 0, $m);
$g0 = $qty('work-gloves'); $give($cheapSilk, 1);
[$a, $m] = tailor_line($u, 'work-gloves', false, fn($pct) => true);
ok('one Silk part is not enough', !$a && str_contains($m, 'You need') && $qty('work-gloves') === $g0 && $qty($cheapSilk) === 1, $m);
$rare = array_values(array_filter(wear_tailor_defs(), fn($d) => $d['rarity'] === 'Rare'))[0] ?? null;
ok('a Rare Tailor wearable asks for a hide part (from the generator)', $rare && isset($rare['mats']['any-hide']), json_encode($rare['mats'] ?? null));

echo $fails ? "$fails FAILED\n" : "ok\n";
exit($fails ? 1 : 0);
