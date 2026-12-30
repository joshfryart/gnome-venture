<?php
// The goods of the rework: what seams between shops, benches, garden and book promise. Fresh app save, no browser.
// Run: php tests/goods5.php
declare(strict_types=1);
require __DIR__ . '/rw_app.php';
$uid = rw_app();
foreach (['almanac', 'crafting', 'market100', 'morning', 'shop5', 'goods5', 'pal_crew', 'shelves', 'arrange_view'] as $f) require_once APP_ROOT . '/includes/' . $f . '.php';
rw_load_modules();
$at = function (string $slug) use ($uid): array { q('UPDATE users SET location_id = (SELECT id FROM locations WHERE slug = ?) WHERE id = ?', [$slug, $uid]); return rw_app_user($uid); };
$item = fn(string $slug): array => q_one('SELECT * FROM items WHERE slug = ?', [$slug]) ?: [];

echo "== texts\n";
$old = '/nitrogen|potassium|phosphorus|fertility|soil life|moisture|no-till|game hours|curb appeal|yard designer|grow weeds/i';
foreach (['items' => 'description', 'plants' => 'description'] as $t => $col) {
    $bad = array_filter(q("SELECT slug, $col FROM $t")->fetchAll(PDO::FETCH_KEY_PAIR), fn($d): bool => (bool)preg_match($old, (string)$d));
    ok("no $t text speaks of the old garden", !$bad, implode(',', array_keys($bad)));
}
$bad = array_filter(q("SELECT unlock_key, body FROM encyclopedia_entries WHERE chapter NOT IN ('General', 'Callings', 'Treks')")->fetchAll(PDO::FETCH_KEY_PAIR), fn($d): bool => (bool)preg_match($old, (string)$d));
ok('no book page does', !$bad, implode(',', array_keys($bad)));
$guides = array_filter(q("SELECT slug FROM items WHERE category = 'guide'")->fetchAll(PDO::FETCH_COLUMN), fn($s): bool => !in_array(strtoupper(substr((string)$s, 6)), R5, true));
ok('no guide of a closed region', !$guides, implode(',', $guides));
ok('no florists tab', !isset(arrange_tabs()['florists']));
ok('no crop is unstudied', !plant_unstudied(rw_app_user($uid), q_one("SELECT * FROM plants WHERE slug = 'quinoa'") ?: q_one('SELECT * FROM plants LIMIT 1')));

echo "== the shelf\n";
ok('broadfork is not dearer than a good tool', (int)$item('broadfork')['base_price'] <= 60);
$dead = q("SELECT i.slug FROM shop_stock ss JOIN items i ON i.id = ss.item_id WHERE i.slug IN ('cardboard-sheet')")->fetchAll(PDO::FETCH_COLUMN);
ok('nothing for no-till beds on sale', !$dead);
give_item($uid, (int)$item('tin-watering-can')['id'], 1); give_item($uid, (int)$item('copper-watering-can')['id'], 1);
ok('a shop takes the worse can', sell_tool_ok($uid, $item('tin-watering-can'), 1));
ok('but not the best one', !sell_tool_ok($uid, $item('copper-watering-can'), 1));

echo "== planting is free\n";
$plot = q_one('SELECT * FROM plots WHERE user_id = ?', [$uid]);
$seed = q_one("SELECT ui.item_id FROM user_items ui JOIN items i ON i.id = ui.item_id WHERE ui.user_id = ? AND i.category = 'seed' AND ui.qty > 1", [$uid]);
$bed = q('SELECT x, y FROM plot_tiles WHERE plot_id = ? AND plant_id IS NULL ORDER BY y, x', [$plot['id']])->fetchAll();
q('UPDATE users SET energy = 0 WHERE id = ?', [$uid]); rw_app_user($uid);
$said = '';
foreach ($bed as $b) { try { $said = g5_do_plant($uid, (int)$plot['id'], [[$b['x'] . '-' . $b['y'], (int)$seed['item_id']]])[0][1]; break; } catch (UserError $e) { $said = $e->getMessage(); } }
ok('a seed goes in with no energy left', str_starts_with($said, 'Planted'), $said);

echo "== benches in mended places\n";
$at('v-na-1-1');
ok('no kitchen, no hearth: no cooking', craft_stations($uid)['cooking'] === 0);
$inn = place_service_slug('inn', 'NA'); $mill = place_service_slug('mill', 'NA');
$grain = array_values(array_filter(q('SELECT slug FROM recipes')->fetchAll(PDO::FETCH_COLUMN), fn($s): bool => place_recipe_mill((string)$s) === 'NA'));
ok('some recipes wait for the first mill', (bool)$grain);
ok('and say where it is', str_contains(recipe_shut_text($uid, $grain[0] ?? ''), (string)q_val('SELECT name FROM locations WHERE slug = ?', [$mill])), recipe_shut_text($uid, $grain[0] ?? ''));
mend_debug_set($uid, 'NA', 99, true); mend_debug_set($uid, 'NWE', 99, true);
ok('a mended mill opens them', recipe_shut_text($uid, $grain[0] ?? '') === '');
$at($inn);
ok('a mended inn has a hearth', craft_stations($uid)['cooking'] !== 0 && kitchen_level($uid) >= 1);
$ws = place_service_slug('workshop', 'NWE'); $at($ws);
ok('a mended workshop needs no shed', craft_stations($uid)['tools'] !== 0);
$up = json_decode((string)q_val("SELECT ingredients FROM recipes WHERE slug = 'garden-hoe'"), true);
$less = workshop_need($uid, $up);
ok('an upgrade takes less there, the old tool aside', array_sum($less) < array_sum($up) && $less['worn-trowel'] === $up['worn-trowel'], json_encode([$up, $less]));
$at('v-na-1-1');
ok('but not elsewhere', workshop_need($uid, $up) === $up);

echo "== weather picked with the last lamp\n";
mend_debug_set($uid, 'SA', 99, true);
$u = rw_app_user($uid);
[$ok, $msg] = morning_pick_post($u, 'rain');
ok('the clouds listen', $ok, $msg);
setting('__reload__');   // the next page
$d = (string)(json_decode((string)setting('morning_pick'), true)['date'] ?? '');
ok('that date has rain, for the garden too', hollow_weather(null, $d) === 'rain', $d . ' ' . hollow_weather(null, $d));

echo "== goals pay no Petals, crop medals aside\n";
$pay = array_filter(almanac5_goals(), fn($g): bool => $g['kind'] !== 'crops' && array_sum(array_column($g['steps'], 1)) > 0);
ok('none', !$pay, implode(',', array_keys($pay)));
$gone = array_filter(array_merge(...array_values(array_map(fn($g) => array_column($g['steps'], 2), almanac5_goals()))), fn($s): bool => $s !== null && !item_id_by_slug((string)$s));
ok('every present exists', !$gone, implode(',', $gone));
$c = almanac_counts($uid)[1];
ok('the book counts only the roster of creatures', (int)q_val("SELECT COUNT(*) FROM encyclopedia_entries WHERE chapter = 'Creatures'") === count(pfd_roster()), (string)$c);
rw_app_end();
