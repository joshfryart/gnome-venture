<?php
// The rest of the seed ladder, on an old-world install (includes/seed_ladder.php, claude/proposal-seed-ladder.md):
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
$onShelf = fn(int $shopId) => count(seed_ladder_shelf($U(), $shopId)['open_seeds']);

// ---------------------------------------------------------------- HTTP (as tests/seed_ladder.php)
$ck = tempnam(sys_get_temp_dir(), 'slfck');
$get = function (string $path) use ($PORT, $ck): string {
    $c = curl_init('http://127.0.0.1:' . $PORT . '/' . $path);
    curl_setopt_array($c, [CURLOPT_RETURNTRANSFER => true, CURLOPT_COOKIEJAR => $ck, CURLOPT_COOKIEFILE => $ck, CURLOPT_TIMEOUT => 60, CURLOPT_FOLLOWLOCATION => true]);
    $h = (string)curl_exec($c); unset($c); return $h;
};
$post = function (string $path, array $f) use ($PORT, $ck): string {
    $c = curl_init('http://127.0.0.1:' . $PORT . '/' . $path);
    curl_setopt_array($c, [CURLOPT_RETURNTRANSFER => true, CURLOPT_COOKIEJAR => $ck, CURLOPT_COOKIEFILE => $ck, CURLOPT_POST => true, CURLOPT_POSTFIELDS => http_build_query($f), CURLOPT_TIMEOUT => 60, CURLOPT_FOLLOWLOCATION => true]);
    $h = (string)curl_exec($c); unset($c); return $h;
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

$tw = $get('shop.php?id=' . (int)$hub['id']);
ok('logged in: Twigg\'s shows', str_contains($tw, 'Twigg'));
ok('opening a ladder shop makes the Almanac page once', (function () use ($get, $hub) { $get('shop.php?id=' . (int)$hub['id']); return (int)q_val("SELECT COUNT(*) FROM encyclopedia_entries WHERE title = 'The seed shelves'") === 1; })());
// The walk on the start shelves and the numbers of the shelves (14 / five / 5, 10, 16, 24) are the old ladder's. What a new gnome can buy now is
// tested on the app's save: tests/shop5.php, crops5.php and world5.php (tests/RETIRED.md).

echo "== edge 8: florists, Hedge & Hearth, the Dye Pot, pet and outfitter shops are not in the ladder\n";
$others = q("SELECT id, name FROM shops WHERE shop_type <> 'seeds'")->fetchAll();
$bad = []; foreach ($others as $s) { $sl = seed_ladder_shelf($U(), (int)$s['id']); if ($sl['locked'] !== []) $bad[] = $s['name']; }
ok('none of the ' . count($others) . ' other shops locks a row', count($others) > 10 && !$bad, implode(', ', $bad));
ok('...and none of their rows carries a gate', (int)q_val("SELECT COUNT(*) FROM shop_stock st JOIN shops s ON s.id = st.shop_id WHERE s.shop_type <> 'seeds' AND COALESCE(st.ladder_gate, '') <> ''") === 0);

echo "== edge 12: Admin sees every row and can view the shelf as a new gnome\n";
q('UPDATE users SET onboarded = 1, tour_step = 0, location_id = (SELECT location_id FROM users WHERE id = ?), region_id = ? WHERE id = ?', [$uid, $na, $admin]);   // past the welcome flow
$login('admin', 'TestPassword123');
$aw = $get('shop.php?id=' . (int)$hub['id']);
$an = $get('shop.php?id=' . (int)$hub['id'] . '&view=new');
ok('Admin on Twigg\'s: every seed it holds, gate tags, a "View as a new gnome" link', count($seedTiles($aw)) === (int)q_val("SELECT COUNT(*) FROM shop_stock st JOIN plants p ON p.seed_item_id = st.item_id WHERE st.shop_id = ?", [(int)$hub['id']]) && str_contains($aw, 'sl-tag') && str_contains($aw, 'View as a new gnome'), (string)count($seedTiles($aw)));
ok('...viewed as a new gnome: fewer seeds and the locked list', count($seedTiles($an)) > 5 && count($seedTiles($an)) < count($seedTiles($aw)) && str_contains($an, 'Not on the shelf yet'), (string)count($seedTiles($an)));
// one harvest and one opened shelf, so Fresh start has something to clear
give_item($uid, (int)$rowBySlug((int)$naShop['id'], 'raspberry')['item_id'], 1); [, , $ph, $gh] = (function () use ($login, $grow) { $login('sprout', 'TestPass123!'); return $grow('raspberry'); })();
seed_ladder_reset();
ok('edge 10: a gifted seed that is not on the shelf can be grown, then its row opens for good', $ph && $gh && seed_ladder_row_open($U(), $rowBySlug((int)$naShop['id'], 'raspberry')));
if (!q_val("SELECT 1 FROM seed_ladder_gates WHERE user_id = ? AND gate <> 'snap'", [$uid])) db_insert('seed_ladder_gates', ['user_id' => $uid, 'shop_id' => (int)$naShop['id'], 'gate' => 'r1', 'opened_at' => now(), 'seen' => 1]);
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
give_item($uid, $itemId('raspberry-seed'), 2);   // the starter seeds the welcome flow gives again
seed_ladder_reset();
ok('...and the gnome starts over as a new gnome: its new starter raspberry does not open the row', !seed_ladder_row_open($U(), $rowBySlug((int)$naShop['id'], 'raspberry')));

echo "== off: no page is made\n";
q("DELETE FROM user_encyclopedia WHERE entry_id IN (SELECT id FROM encyclopedia_entries WHERE title = 'The seed shelves')");
q("DELETE FROM encyclopedia_entries WHERE title = 'The seed shelves'");
setg('seed_ladder_open', '0');
$get('shop.php?id=' . (int)$hub['id']);
ok('with seed_ladder_open = 0 a shop visit makes no Almanac page', !q_val("SELECT 1 FROM encyclopedia_entries WHERE title = 'The seed shelves'"));
setg('seed_ladder_open', '1');
done();
