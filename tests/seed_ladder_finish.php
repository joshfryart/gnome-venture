<?php
// 2.8.101 The seed ladder, finished (includes/seed_ladder.php, claude/proposal-seed-ladder.md):
//   the setting is on by default (a fresh install counts every gnome as new to the ladder), the Almanac page "The seed shelves",
//   an end-to-end walk (a brand-new gnome does First Week days 1 and 4 and the chapter 1 steps buying ONLY from the start shelves),
//   and the edge cases of the proposal that tests/seed_ladder.php does not cover (3, 4, 5, 6, 7, 8, 10, 12, 14, 15, 16).
// Usage: php tests/seed_ladder_finish.php GAME_DIR PORT   (a walk.sh install, player "sprout", a server for GAME_DIR on PORT)
$_SERVER['SCRIPT_NAME'] = '/index.php';
$GAME = $argv[1];
$PORT = (int)($argv[2] ?? 0);
require $GAME . '/includes/bootstrap.php';
require_once APP_ROOT . '/includes/adventure.php';
require_once APP_ROOT . '/includes/world.php';
require_once APP_ROOT . '/includes/town_states.php';
require_once APP_ROOT . '/includes/contests.php';
require_once APP_ROOT . '/includes/journey.php';
require_once APP_ROOT . '/includes/journey_v2.php';
require_once APP_ROOT . '/includes/first_week.php';
require_once APP_ROOT . '/includes/crafting.php';
$fails = 0;
function ok(string $what, bool $cond, string $extra = ''): void { global $fails; echo ($cond ? 'ok   ' : 'FAIL ') . $what . ($cond ? '' : "  ($extra)") . "\n"; if (!$cond) $fails++; }
function setg(string $k, string $v): void { set_setting($k, $v); setting('__reload__'); }
function done(): void { global $fails; echo $fails ? "$fails FAILED\n" : "ok\n"; exit($fails ? 1 : 0); }

$uid = (int)q_val("SELECT id FROM users WHERE username = 'sprout'");
$admin = (int)q_val("SELECT id FROM users WHERE username = 'admin'");
ok('player sprout exists', $uid > 0 && $PORT > 0);
$U = fn() => q_one('SELECT * FROM users WHERE id = ?', [$uid]);
$na = (int)q_val("SELECT id FROM regions WHERE code = 'NA'");
$town = q_one("SELECT * FROM locations WHERE region_id = ? AND kind = 'market' ORDER BY id LIMIT 1", [$na]);
$hub = q_one("SELECT s.* FROM shops s JOIN locations l ON l.id = s.location_id WHERE l.kind = 'hub' AND s.shop_type = 'seeds'");
$naShop = q_one("SELECT * FROM shops WHERE location_id = ? AND shop_type = 'seeds'", [(int)$town['id']]);
$shopOf = fn(string $code) => q_one("SELECT s.*, r.id AS rid, l.id AS loc_id FROM shops s JOIN locations l ON l.id = s.location_id JOIN regions r ON r.id = l.region_id WHERE s.shop_type = 'seeds' AND l.kind = 'market' AND r.code = ?", [$code]);
$rowBySlug = fn(int $shopId, string $plant) => q_one('SELECT st.* FROM shop_stock st JOIN plants p ON p.seed_item_id = st.item_id WHERE st.shop_id = ? AND p.slug = ?', [$shopId, $plant]);
$itemId = fn(string $slug) => (int)q_val('SELECT id FROM items WHERE slug = ?', [$slug]);
$plantId = fn(string $slug) => (int)q_val('SELECT id FROM plants WHERE slug = ?', [$slug]);
$have = fn(string $slug) => (int)q_val('SELECT qty FROM user_items WHERE user_id = ? AND item_id = (SELECT id FROM items WHERE slug = ?)', [$uid, $slug]);
$START14 = ['radish', 'lettuce', 'carrot', 'tomato', 'onion', 'potato', 'pea', 'mint', 'basil', 'dill', 'strawberry', 'sunflower', 'white-clover', 'pumpkin'];
$FIVE_NA = ['oats', 'lentil', 'wild-rice', 'apple', 'goldenrod'];

// ---------------------------------------------------------------- HTTP (as tests/seed_ladder.php)
$ck = tempnam(sys_get_temp_dir(), 'slfck');
$get = function (string $path) use ($PORT, $ck): string {
    $c = curl_init('http://127.0.0.1:' . $PORT . '/' . $path);
    curl_setopt_array($c, [CURLOPT_RETURNTRANSFER => true, CURLOPT_COOKIEJAR => $ck, CURLOPT_COOKIEFILE => $ck, CURLOPT_TIMEOUT => 60, CURLOPT_FOLLOWLOCATION => true]);
    $h = (string)curl_exec($c); curl_close($c); return $h;
};
$post = function (string $path, array $f) use ($PORT, $ck): string {
    $c = curl_init('http://127.0.0.1:' . $PORT . '/' . $path);
    curl_setopt_array($c, [CURLOPT_RETURNTRANSFER => true, CURLOPT_COOKIEJAR => $ck, CURLOPT_COOKIEFILE => $ck, CURLOPT_POST => true, CURLOPT_POSTFIELDS => http_build_query($f), CURLOPT_TIMEOUT => 60, CURLOPT_FOLLOWLOCATION => true]);
    $h = (string)curl_exec($c); curl_close($c); return $h;
};
$csrf = function (string $h): string { preg_match('/name="csrf" value="([^"]*)"/', $h, $m); return $m[1] ?? ''; };
$login = function (string $user, string $pass) use ($get, $post, $csrf, $ck) { @unlink($ck); $lp = $get('login.php'); $post('login.php', ['csrf' => $csrf($lp), 'username' => $user, 'password' => $pass]); };
/** Seed tiles on a shop page: [stock id => plant slug]. */
$seedTiles = function (string $h): array {
    preg_match_all('/<div class="btile stile[^"]*" data-cat="seed" data-id="(\d+)"/', $h, $m);
    $o = []; foreach ($m[1] as $sid) $o[(int)$sid] = (string)q_val('SELECT p.slug FROM shop_stock st JOIN plants p ON p.seed_item_id = st.item_id WHERE st.id = ?', [(int)$sid]);
    return $o;
};
$bought = [];   // every seed the walk buys: [slug => shop id]
/** Buy over HTTP like a player: the shop page, then its buy form. Returns true when the seeds arrived. */
$buy = function (int $shopId, string $slug, int $n) use ($get, $post, $csrf, $rowBySlug, $have, &$bought): bool {
    $r = $rowBySlug($shopId, $slug);
    if (!$r) return false;
    q('UPDATE shop_stock SET current_stock = MAX(current_stock, ?) WHERE id = ?', [$n + 2, (int)$r['id']]);   // a busy shared shelf is not what this walk tests
    $h0 = $have($slug . '-seed');
    $page = $get('shop.php?id=' . $shopId);
    $post('shop.php?id=' . $shopId, ['csrf' => $csrf($page), 'do' => 'buy', 'qty' => [(int)$r['id'] => $n]]);
    $okB = $have($slug . '-seed') === $h0 + $n;
    if ($okB) $bought[$slug] = $shopId;
    return $okB;
};
$tile = 0;   // the next free square of the 4x4 home garden
/** Till, plant, water, grow and harvest one seed over HTTP (garden.php). Returns the square used. */
$grow = function (string $slug, bool $harvest = true) use ($get, $post, $csrf, $uid, $itemId, &$tile): array {
    $x = $tile % 4; $y = intdiv($tile, 4); $tile++;
    q('UPDATE plot_tiles SET fertility = MAX(fertility, 45) WHERE user_id = ? AND x = ? AND y = ?', [$uid, $x, $y]);   // soil care is not the ladder's business
    q('UPDATE users SET energy = 200 WHERE id = ?', [$uid]);
    $g = $get("garden.php?sel=$x-$y");
    $g = $post('garden.php', ['csrf' => $csrf($g), 'do' => 'till', 'x' => $x, 'y' => $y]);
    $g = $post('garden.php', ['csrf' => $csrf($g), 'do' => 'plant', 'x' => $x, 'y' => $y, 'item_id' => $itemId($slug . '-seed')]);
    $planted = (int)q_val('SELECT p.id FROM plot_tiles t JOIN plants p ON p.id = t.plant_id WHERE t.user_id = ? AND t.x = ? AND t.y = ? AND p.slug = ?', [$uid, $x, $y, $slug]) > 0;
    if (!$harvest) return [$x, $y, $planted, false];
    $g = $post('garden.php', ['csrf' => $csrf($g), 'do' => 'water', 'x' => $x, 'y' => $y]);
    q('UPDATE plot_tiles SET growth_seconds = 999999 WHERE user_id = ? AND x = ? AND y = ?', [$uid, $x, $y]);
    $g = $get("garden.php?sel=$x-$y");
    $post('garden.php', ['csrf' => $csrf($g), 'do' => 'harvest', 'x' => $x, 'y' => $y]);
    $got = (bool)q_val('SELECT 1 FROM user_plant_knowledge k JOIN plants p ON p.id = k.plant_id WHERE k.user_id = ? AND p.slug = ? AND k.knowledge > 0', [$uid, $slug]);
    return [$x, $y, $planted, $got];
};

echo "== the setting is on by default\n";
$sch = settings_schema();
ok('seed_ladder_open defaults to 1 (On) in the settings list', (string)($sch['seed_ladder_open']['default'] ?? '') === '1', (string)($sch['seed_ladder_open']['default'] ?? ''));
ok('...and this install has it on without anyone switching it', setting('seed_ladder_open') === '1');
$since = setting('seed_ladder_since');
ok('a fresh install marks the ladder as there from the start (seed_ladder_since <= the first player\'s sign-up)', $since !== '' && $since <= (string)$U()['created_at'], "since '$since', sprout made " . $U()['created_at']);
if (!is_file(APP_ROOT . '/includes/seed_ladder.php')) done();
require_once APP_ROOT . '/includes/seed_ladder.php';

// a brand-new gnome: sprout as walk.sh made it, its seeds taken away so every seed it plants is bought; nothing about the ladder is forced
q("DELETE FROM user_items WHERE user_id = ? AND item_id IN (SELECT id FROM items WHERE category = 'seed')", [$uid]);
q('DELETE FROM user_plant_knowledge WHERE user_id = ?', [$uid]);
q('UPDATE plot_tiles SET plant_id = NULL, planted_at = NULL WHERE user_id = ?', [$uid]);
foreach (['seed_ladder_items', 'seed_ladder_orders', 'first_week_ticks', 'first_week_claims', 'cook_pots', 'user_quests', 'user_quest_steps'] as $t) { try { q("DELETE FROM $t WHERE user_id = ?", [$uid]); } catch (Throwable $e) {} }
q("DELETE FROM seed_ladder_gates WHERE user_id = ? AND gate <> 'snap'", [$uid]);
setg('first_week_on', '1'); setg('npc_clockwork', '0'); setg('journey_v2_open', '0');
q('UPDATE users SET coins = 100000, energy = 200, tour_step = 0, game_day = 10, game_minute = 600, location_id = home_village_id WHERE id = ?', [$uid]);
first_week_start($uid, true);
q('UPDATE users SET fw_start = ? WHERE id = ?', [hollow_date_add(hollow_date('Y-m-d'), -3), $uid]);   // day 4 is open
q('UPDATE shops SET last_restock = ? WHERE id IN (?, ?)', [now(), (int)$hub['id'], (int)$naShop['id']]);   // no restock during the test
q('UPDATE shop_stock SET current_stock = 5 WHERE shop_id IN (?, ?)', [(int)$hub['id'], (int)$naShop['id']]);   // every row in stock: sold out is not locked (edge 9, tests/seed_ladder.php)
seed_ladder_reset();
$login('sprout', 'TestPass123!');

echo "== the Almanac page \"The seed shelves\"\n";
$tw = $get('shop.php?id=' . (int)$hub['id']);
ok('logged in: Twigg\'s shows', str_contains($tw, 'Twigg'));
$page = q_one("SELECT * FROM encyclopedia_entries WHERE chapter = 'General' AND title = 'The seed shelves'");
ok('opening a ladder shop makes the page: chapter General, with the other Places pages (beside Mossbottom Market)', $page && $page['category'] === 'Places'
    && $page['category'] === (string)q_val("SELECT category FROM encyclopedia_entries WHERE chapter = 'General' AND title = 'Mossbottom Market'"));
$body = (string)($page['body'] ?? '');
ok('...it explains the ladder in plain words: 14 at Twigg\'s, five in each town, grow once and keep it, never closes, the bottom drawer, the special order',
    str_contains($body, '14 seeds') && str_contains($body, 'five') && str_contains($body, 'One harvest') && str_contains($body, 'never closes')
    && str_contains($body, 'bottom drawer') && str_contains($body, '10 a day') && str_contains($body, 'Special order') && str_contains($body, '3 seeds at twice the top price'), $body);
ok('...with the real numbers of the four shelves (5, 10, 16, 24 crops; 2 staples, 6 plants, 3 flowers, 12 plants)', str_contains($body, '5, 10, 16 and 24') && str_contains($body, '2 of its staples') && str_contains($body, '6 of its plants') && str_contains($body, '3 of its flowers') && str_contains($body, '12 of its plants'), $body);
ok('...no jargon (gate codes)', !preg_match('/\b[mr][1-4]\b/', $body));
ok('...and the gnome has it unlocked', $page && (bool)q_val('SELECT 1 FROM user_encyclopedia WHERE user_id = ? AND entry_id = ?', [$uid, (int)$page['id']]));
ok('...made once (a second visit adds no copy)', (function () use ($get, $hub) { $get('shop.php?id=' . (int)$hub['id']); return (int)q_val("SELECT COUNT(*) FROM encyclopedia_entries WHERE title = 'The seed shelves'") === 1; })());
$bk = $get('book.php?ch=General');
ok('the Almanac lists it in the General chapter', str_contains($bk, 'The seed shelves'));

echo "== end to end: a brand-new gnome, First Week days 1 and 4 and chapter 1, buying only from the start shelves\n";
$twSeeds = $seedTiles($tw);
$show = show_crop();
$expHub = $START14; if (!in_array($show, $expHub, true) && $rowBySlug((int)$hub['id'], $show)) $expHub[] = $show;
sort($expHub); $gotHub = array_values($twSeeds); sort($gotHub);
ok('Twigg\'s page: exactly the start 14 (+ this week\'s show crop "' . $show . '")', $gotHub === $expHub, implode(',', $gotHub));
ok('...the seeds a new gnome holds from sign-up opened nothing (it is new, not an old gnome)', (int)q_val("SELECT COUNT(*) FROM seed_ladder_items WHERE user_id = ?", [$uid]) === 0
    && !seed_ladder_row_open($U(), $rowBySlug((int)$naShop['id'], 'kidney-bean')));
ok('day 1: radish bought at Twigg\'s', $buy((int)$hub['id'], 'radish', 1));
[, , $pl, $got] = $grow('radish');
ok('...planted, watered and harvested', $pl && $got);
ok('...First Week "Harvest a crop" is done', first_week_check($uid, 'harvest'));
ok('day 4: 2 mint bought at Twigg\'s (mint tea: the one-crop dish)', $buy((int)$hub['id'], 'mint', 2));
[, , $pl1, $got1] = $grow('mint'); [, , $pl2, $got2] = $grow('mint');
ok('...both planted and harvested', $pl1 && $pl2 && $got1 && $got2);
ok('...at least 2 mint in the satchel', $have('mint') >= 2, (string)$have('mint'));
if (!craft_stations($uid)['cooking']) db_insert('garden_buildings', ['plot_id' => (int)q_val('SELECT id FROM plots WHERE user_id = ? ORDER BY id LIMIT 1', [$uid]), 'building' => 'kitchen', 'built_at' => now(), 'level' => 1]);   // the Kitchen is not a seed
$cp = $get('inventory.php?tab=craft&c=cooking');
$post('crafting.php', ['csrf' => $csrf($cp), 'recipe_id' => (int)q_val("SELECT id FROM recipes WHERE slug = 'mint-tea'"), 'qty' => 1]);
ok('...Mint Tea cooked over the Cooking page: First Week "Cook something" is done', first_week_check($uid, 'cook'));
foreach (['read', 'town'] as $k) { try { q('INSERT INTO first_week_ticks (user_id, task) VALUES (?, ?)', [$uid, $k]); } catch (Throwable $e) {} }   // the two goals that need no seed
$fw = first_week_state($uid);
ok('First Week day 1 and day 4 cards are complete', $fw && $fw['cards'][1]['done'] && $fw['cards'][4]['done'], json_encode([$fw['cards'][1]['tasks'] ?? null, $fw['cards'][4]['tasks'] ?? null]));

q('UPDATE users SET location_id = ? WHERE id = ?', [(int)$town['id'], $uid]);   // the gnome walks to the Maplewold town (the road is not the ladder's business)
$mf = $get('shop.php?id=' . (int)$naShop['id']);
$mfSeeds = array_values($seedTiles($mf)); sort($mfSeeds); $f = $FIVE_NA; sort($f);
ok('Maple & Furrow page: exactly Wren\'s five', $mfSeeds === $f, implode(',', $mfSeeds));
ok('chapter 1 "grow 2 staples": oats and lentil bought at Maple & Furrow', $buy((int)$naShop['id'], 'oats', 1) && $buy((int)$naShop['id'], 'lentil', 1));
q('UPDATE users SET location_id = home_village_id WHERE id = ?', [$uid]);
[, , $po, $go] = $grow('oats'); [, , $pe, $ge] = $grow('lentil');
ok('...both planted at home and harvested', $po && $pe && $go && $ge);
$status = function (string $slug) use ($U) { foreach (journey_chapters() as $c) if ($c['slug'] === $slug) return journey_status($U(), $c); return null; };
$grown = fn(?array $st) => $st ? array_values(array_filter($st['tasks'], fn($t) => $t[0]['kind'] === 'grow')) : [];
$old = $grown($status('maplewold-sugar-shack'));
ok('old chapter 1 (The Sugar Shack): its grow step is done', count($old) === 1 && $old[0][3], json_encode($old));
setg('journey_v2_open', '1'); journey_v2_seed();
$v2 = $grown($status('maplewold-m1-first-lamp'));
ok('Journey v2 chapter 1 (M1 The First Lamp): its grow step is done', count($v2) === 1 && $v2[0][3], json_encode(array_map(fn($t) => [$t[0]['label'], $t[1], $t[2], $t[3]], $v2)));
setg('journey_v2_open', '0');
$seedSteps = [];
foreach (catalog_lines('journey_chapters.txt') as $r) if (array_shift($r) === 'T' && $r[0] === 'maplewold-m1-first-lamp') foreach (seed_ladder_spec_groups((string)$r[2]) as $g) $seedSteps[] = $g;
$startSet = array_merge($START14, $FIVE_NA);
ok('every seed group an M1 step names has a seed on a start shelf', !array_filter($seedSteps, fn($g) => !array_intersect($g, $startSet)), json_encode($seedSteps));
ok('the walk bought only start-shelf seeds: ' . implode(', ', array_keys($bought)), $bought && !array_diff(array_keys($bought), $startSet));
ok('...never needed a special order', (int)q_val('SELECT COUNT(*) FROM seed_ladder_orders WHERE user_id = ?', [$uid]) === 0);
ok('...and no seed was ever refused (every buy above went through)', count($bought) === 4);

echo "== edge 3: a gnome who skips an area\n";
seed_ladder_reset();
ok('the Maplewold work opened the Maplewold\'s first shelf (2 staples)', seed_ladder_gate_open($uid, (int)$naShop['id'], 'r1'));
$ca = $shopOf('CA');
ok('...Maizehollow, never visited, stays at its five', count(seed_ladder_shelf($U(), (int)$ca['id'])['open_seeds']) === 5);
ok('...and Twigg\'s is not held back by it (14 + nothing gated yet at 4 crops)', count(seed_ladder_shelf($U(), (int)$hub['id'])['open_seeds']) === count($expHub));

echo "== edge 4 and 5: fast travel into a far area at level 1\n";
$oc = $shopOf('OC');
q('UPDATE users SET level = 1, location_id = ?, region_id = ? WHERE id = ?', [(int)$oc['loc_id'], (int)$oc['rid'], $uid]);
seed_ladder_reset();
$ocOpen = array_map(fn($r) => $r['plant_slug'], seed_ladder_shelf($U(), (int)$oc['id'])['open_seeds']); sort($ocOpen);
ok('a level 1 gnome standing in Coralscatter\'s town sees its five at once', $ocOpen === ['coconut', 'pandanus', 'taro', 'tiare', 'warrigal-greens'], implode(',', $ocOpen));
$taro = $rowBySlug((int)$oc['id'], 'taro');
q('UPDATE shop_stock SET current_stock = 5 WHERE id = ?', [(int)$taro['id']]);
[$okT, $mT] = buy_from_shop($U(), (int)$taro['id'], 1);
ok('...and can buy one (no level gate from the ladder)', $okT, $mT);
q('UPDATE users SET location_id = home_village_id, region_id = ? WHERE id = ?', [$na, $uid]);

echo "== edge 6: treasure seeds are not in the ladder\n";
$treasure = q("SELECT p.id, p.slug, p.seed_item_id FROM plants p JOIN plant_regions pr ON pr.plant_id = p.id WHERE pr.tier = 'treasure' ORDER BY p.id")->fetchAll();
$inShop = (int)q_val("SELECT COUNT(*) FROM shop_stock st JOIN shops s ON s.id = st.shop_id WHERE s.shop_type = 'seeds' AND st.item_id IN (SELECT p.seed_item_id FROM plants p JOIN plant_regions pr ON pr.plant_id = p.id WHERE pr.tier = 'treasure')");
ok('no seed shop sells a treasure seed (' . count($treasure) . ' treasure plants)', count($treasure) > 0 && $inShop === 0);
give_item($uid, (int)$treasure[0]['seed_item_id'], 1);
seed_ladder_reset(); seed_ladder_shelf($U(), (int)$hub['id']);
ok('a treasure seed given to the gnome latches nothing (there is no row for it)', !q_val('SELECT 1 FROM seed_ladder_items WHERE user_id = ? AND item_id = ?', [$uid, (int)$treasure[0]['seed_item_id']]));
give_item($uid, (int)$treasure[0]['seed_item_id'], -1);

echo "== edge 7: home cooking from the start shelf alone\n";
$prod = q("SELECT pi.slug FROM plants p JOIN items pi ON pi.id = p.produce_item_id WHERE p.slug IN ('" . implode("','", $START14) . "')")->fetchAll(PDO::FETCH_COLUMN);
$dishes = [];
foreach (q("SELECT slug, ingredients FROM recipes WHERE category = 'cooking'")->fetchAll() as $r) { $ing = json_decode((string)$r['ingredients'], true) ?: []; if ($ing && !array_diff(array_keys($ing), $prod)) $dishes[] = $r['slug']; }
ok('at least 5 dishes cook from the start 14 alone, mint tea among them (' . implode(', ', $dishes) . ')', count($dishes) >= 5 && in_array('mint-tea', $dishes, true));
$named = [];
foreach (catalog_lines('journey_chapters.txt') as $r) if (array_shift($r) === 'T' && preg_match('/(^|,)\s*(dish|recipe):/', (string)$r[2])) $named[] = $r[0] . ' ' . $r[2];
ok('no chapter step asks for a named dish (steps ask for "a home-cooked meal")', $named === [], implode('; ', $named));

echo "== edge 8: florists, Hedge & Hearth, the Dye Pot, pet and outfitter shops are not in the ladder\n";
$others = q("SELECT id, name FROM shops WHERE shop_type <> 'seeds'")->fetchAll();
$bad = []; foreach ($others as $s) { $sl = seed_ladder_shelf($U(), (int)$s['id']); if ($sl['locked'] !== []) $bad[] = $s['name']; }
ok('none of the ' . count($others) . ' other shops locks a row', count($others) > 10 && !$bad, implode(', ', $bad));
ok('...and none of their rows carries a gate', (int)q_val("SELECT COUNT(*) FROM shop_stock st JOIN shops s ON s.id = st.shop_id WHERE s.shop_type <> 'seeds' AND COALESCE(st.ladder_gate, '') <> ''") === 0);

echo "== edge 10: a friend gifts a locked seed\n";
$hops = $rowBySlug((int)$naShop['id'], 'hops');
ok('hops is not on the shelf', !seed_ladder_row_open($U(), $hops));
give_item($uid, (int)$hops['item_id'], 1);
[, , $ph, $gh] = $grow('hops');
ok('the gifted seed can be planted and harvested', $ph && $gh);
seed_ladder_reset();
ok('...then its row opens for good (grown)', seed_ladder_row_open($U(), $hops) && q_val('SELECT how FROM seed_ladder_items WHERE user_id = ? AND item_id = ?', [$uid, (int)$hops['item_id']]) === 'grown');

echo "== edge 15: off season never blocks a start seed\n";
setg('season_force', 'winter');
$off = ['lettuce', 'basil', 'strawberry', 'pumpkin'];
$okOff = true; $why = [];
foreach ($off as $s) { if (!$buy((int)$hub['id'], $s, 1)) { $okOff = false; $why[] = "$s not bought"; continue; } [, , $p] = $grow($s, false); if (!$p) { $okOff = false; $why[] = "$s not planted"; } }
ok('in winter, lettuce, basil, strawberry and pumpkin (none a winter crop) are bought and planted', $okOff, implode(', ', $why));
setg('season_force', '');
$allSeason = q("SELECT slug FROM plants WHERE slug IN ('" . implode("','", array_merge($START14, ['wild-rice'])) . "') AND COALESCE(seasons, '') = ''")->fetchAll(PDO::FETCH_COLUMN);
ok('6 of the start 14 and wild-rice grow in every season (' . implode(', ', $allSeason) . ')', count($allSeason) === 7 && in_array('wild-rice', $allSeason, true));

echo "== edge 12: Admin sees every row and can view the shelf as a new gnome\n";
q('UPDATE users SET onboarded = 1, tour_step = 0, location_id = (SELECT location_id FROM users WHERE id = ?), region_id = ? WHERE id = ?', [$uid, $na, $admin]);   // past the welcome flow
$login('admin', 'TestPassword123');
$aw = $get('shop.php?id=' . (int)$hub['id']);
$an = $get('shop.php?id=' . (int)$hub['id'] . '&view=new');
ok('Admin on Twigg\'s: all 36 seeds, gate tags, a "View as a new gnome" link', count($seedTiles($aw)) === 36 && str_contains($aw, 'sl-tag') && str_contains($aw, 'View as a new gnome'), (string)count($seedTiles($aw)));
ok('...viewed as a new gnome: the 14 and the locked list', count($seedTiles($an)) === 14 && str_contains($an, 'Not on the shelf yet'), (string)count($seedTiles($an)));
$login('sprout', 'TestPass123!');

echo "== edge 16: a new seed or a new area after gates opened\n";
$extra = q_one("SELECT p.slug, p.seed_item_id FROM plants p WHERE p.seed_item_id NOT IN (SELECT item_id FROM shop_stock WHERE shop_id = ?) AND p.slug NOT IN (SELECT p2.slug FROM plants p2 JOIN plant_regions pr ON pr.plant_id = p2.id WHERE pr.tier = 'treasure') ORDER BY p.id LIMIT 1", [(int)$hub['id']]);
$newRow = db_insert('shop_stock', ['shop_id' => (int)$hub['id'], 'item_id' => (int)$extra['seed_item_id'], 'price_min' => 20, 'price_max' => 30, 'max_stock' => 10, 'current_stock' => 5, 'current_price' => 25, 'restock_chance' => 50]);
seed_ladder_ensure(true);
ok('a new seed row at Twigg\'s (' . $extra['slug'] . ') gets a gate from the rule (the top shelf)', q_val('SELECT ladder_gate FROM shop_stock WHERE id = ?', [$newRow]) === 'm4');
db_insert('seed_ladder_gates', ['user_id' => $uid, 'shop_id' => (int)$hub['id'], 'gate' => 'm4', 'opened_at' => now(), 'seen' => 1]);
seed_ladder_reset();
ok('...a gnome whose top shelf was already open sees it at once', seed_ladder_row_open($U(), q_one('SELECT * FROM shop_stock WHERE id = ?', [$newRow])));
q('DELETE FROM shop_stock WHERE id = ?', [$newRow]); q("DELETE FROM seed_ladder_gates WHERE user_id = ? AND gate = 'm4'", [$uid]);
$zz = db_insert('regions', ['code' => 'ZZ', 'real_name' => 'Testland', 'gnomish_name' => 'The Testlands', 'min_level' => 1]);
$zzLoc = db_insert('locations', ['name' => 'Testmarket', 'slug' => 'zz-testmarket', 'kind' => 'market', 'region_id' => $zz]);
$zzShop = db_insert('shops', ['name' => 'Test Seeds', 'slug' => 'zz-test-seeds', 'location_id' => $zzLoc, 'shop_type' => 'seeds', 'restock_minutes' => 30, 'open' => 1]);
$i = 0;
foreach (q("SELECT p.id, p.seed_item_id, pr.tier FROM plants p JOIN plant_regions pr ON pr.plant_id = p.id JOIN regions r ON r.id = pr.region_id WHERE r.code = 'CA' AND pr.tier <> 'treasure' ORDER BY p.id")->fetchAll() as $r) {
    db_insert('plant_regions', ['plant_id' => (int)$r['id'], 'region_id' => $zz, 'tier' => $r['tier']]);
    db_insert('shop_stock', ['shop_id' => $zzShop, 'item_id' => (int)$r['seed_item_id'], 'price_min' => 30 + $i, 'price_max' => 40 + $i, 'max_stock' => 10, 'current_stock' => 5, 'current_price' => 35 + $i, 'restock_chance' => 50]);
    $i++;
}
seed_ladder_ensure(true); seed_ladder_reset();
ok('a new area\'s seed shop (' . $i . ' seeds) starts at 5 for every gnome', count(seed_ladder_shelf($U(), $zzShop)['open_seeds']) === 5 && (int)q_val("SELECT COUNT(*) FROM shop_stock WHERE shop_id = ? AND ladder_gate = ''", [$zzShop]) === 5);
q('DELETE FROM shop_stock WHERE shop_id = ?', [$zzShop]); q('DELETE FROM shops WHERE id = ?', [$zzShop]); q('DELETE FROM plant_regions WHERE region_id = ?', [$zz]);
q('DELETE FROM locations WHERE id = ?', [$zzLoc]); q('DELETE FROM regions WHERE id = ?', [$zz]);

echo "== edge 14: Admin Fresh start of one gnome\n";
require_once APP_ROOT . '/includes/fresh_start.php';
ok('before: sprout has latches', (int)q_val('SELECT COUNT(*) FROM seed_ladder_items WHERE user_id = ?', [$uid]) > 0 && (int)q_val("SELECT COUNT(*) FROM seed_ladder_gates WHERE user_id = ? AND gate <> 'snap'", [$uid]) > 0);
$adminLatch = (int)q_val('SELECT COUNT(*) FROM seed_ladder_gates WHERE user_id = ?', [$admin]);
[$okF, $mF] = fresh_start_player($uid);
ok('Fresh start runs', $okF, json_encode($mF));
ok('...both latch tables and the special orders are cleared for that gnome', (int)q_val('SELECT COUNT(*) FROM seed_ladder_items WHERE user_id = ?', [$uid]) === 0
    && (int)q_val("SELECT COUNT(*) FROM seed_ladder_gates WHERE user_id = ? AND gate <> 'snap'", [$uid]) === 0 && (int)q_val('SELECT COUNT(*) FROM seed_ladder_orders WHERE user_id = ?', [$uid]) === 0);
ok('...other gnomes keep theirs', (int)q_val('SELECT COUNT(*) FROM seed_ladder_gates WHERE user_id = ?', [$admin]) === $adminLatch);
give_item($uid, $itemId('kidney-bean-seed'), 2);   // the starter seeds the welcome flow gives again
seed_ladder_reset();
ok('...and the gnome starts over as a new gnome: its new starter kidney-bean does not open the row', !seed_ladder_row_open($U(), $rowBySlug((int)$naShop['id'], 'kidney-bean')));

echo "== off: no page is made\n";
q("DELETE FROM user_encyclopedia WHERE entry_id IN (SELECT id FROM encyclopedia_entries WHERE title = 'The seed shelves')");
q("DELETE FROM encyclopedia_entries WHERE title = 'The seed shelves'");
setg('seed_ladder_open', '0');
$get('shop.php?id=' . (int)$hub['id']);
ok('with seed_ladder_open = 0 a shop visit makes no Almanac page', !q_val("SELECT 1 FROM encyclopedia_entries WHERE title = 'The seed shelves'"));
setg('seed_ladder_open', '1');
done();
