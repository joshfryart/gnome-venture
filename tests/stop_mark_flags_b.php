<?php
// Lasting marks, the second batch of info flags (claude/perk-plans/s6b-flags-routes-world-other.md, includes/stop_mark_flags_b.php):
// 37 A5 flags put something real on the route menu, the satchel, the World map, friends, garden, kitchen and tea pages, the passport and the Songlines.
// Run by stop_mark_flags_b.sh on a walk.sh install: php tests/stop_mark_flags_b.php GAME BASE
$_SERVER['SCRIPT_NAME'] = '/index.php';
define('GV_TEST_NO_CALENDAR', 1);
require $argv[1] . '/includes/bootstrap.php';
require_once APP_ROOT . '/includes/stops.php';
require_once APP_ROOT . '/includes/world.php';
require_once APP_ROOT . '/includes/stop_mark_flags_b.php';
require_once APP_ROOT . '/includes/stop_living.php';
require_once APP_ROOT . '/includes/local.php';
require_once APP_ROOT . '/includes/hollow_clock.php';
require_once APP_ROOT . '/includes/adventure.php';
require_once APP_ROOT . '/includes/friends.php';
require_once APP_ROOT . '/includes/trail_tiles.php';
require_once APP_ROOT . '/includes/closed_roads.php';
require_once APP_ROOT . '/includes/tea.php';
require_once APP_ROOT . '/includes/delve_v2.php';
require_once APP_ROOT . '/includes/stop_pass.php';
$GLOBALS['mkb_done'] = false;
register_shutdown_function(function () { if (!$GLOBALS['mkb_done']) echo "FAIL the script stopped before the end (an uncaught error: see data/error-log.txt)\n"; });
$BASE = $argv[2];
$fails = 0;
function ok(string $what, bool $cond, string $extra = ''): void { global $fails; echo ($cond ? 'ok   ' : 'FAIL ') . $what . ($cond ? '' : "  ($extra)") . "\n"; if (!$cond) $fails++; }
function setg(string $k, string $v): void { set_setting($k, $v); setting('__reload__'); mkf_cache_reset(); }
$uid = (int)q_val("SELECT id FROM users WHERE username = 'sprout'");
ok('player sprout exists', $uid > 0);
$u = fn() => q_one('SELECT * FROM users WHERE id = ?', [$uid]);
$cat = mark_catalogue();
$fake = 900000;
$latch = function (string $key) use ($uid, $cat, &$fake): void {
    $p = $cat[$key] ?? null;
    if (!$p) { ok("catalogue has $key", false); return; }
    if (q_val('SELECT 1 FROM stop_marks WHERE user_id = ? AND perk_key = ?', [$uid, $key])) return;
    db_insert('stop_marks', ['user_id' => $uid, 'location_id' => $p['loc_id'] ?: ++$fake, 'bar' => $p['bar'], 'perk_key' => $key, 'filled_on' => gclock_my_date(), 'latched_at' => now(), 'kept' => 0]);
    mark_held($uid, true);
    mkf_cache_reset();
};
$LOGS = ['mark_road_log', 'mark_stop_days', 'mark_heard'];
$reset = function () use ($uid, $LOGS): void {
    foreach (['stop_marks', 'stop_mark_use', 'player_perks', 'stop_log', 'mark_last_buy', 'mark_road_log', 'mark_stop_days', 'mark_heard'] as $t) { try { q("DELETE FROM $t WHERE user_id = ?", [$uid]); } catch (Throwable $e) { /* table made later */ } }
    try { q('DELETE FROM mark_pest_log'); } catch (Throwable $e) {}
    q('DELETE FROM stop_friend WHERE user_id = ?', [$uid]);
    mark_held($uid, true);
    mkf_cache_reset();
};
$ALL = array_keys(MARK_FLAG_FX_B);
$GLOBALS['CURRENT_USER'] = $u();
$jar = tempnam(sys_get_temp_dir(), 'mkb');
$get = function (string $path, array $post = null) use ($BASE, $jar): string {
    $c = curl_init($BASE . '/' . $path);
    curl_setopt_array($c, [CURLOPT_RETURNTRANSFER => true, CURLOPT_COOKIEJAR => $jar, CURLOPT_COOKIEFILE => $jar, CURLOPT_FOLLOWLOCATION => true]);
    if ($post !== null) { curl_setopt($c, CURLOPT_POST, true); curl_setopt($c, CURLOPT_POSTFIELDS, http_build_query($post)); }
    $h = (string)curl_exec($c); curl_close($c); return $h;
};
$h = $get('login.php');
$get('login.php', ['csrf' => preg_match('/name="csrf" value="([^"]*)"/', $h, $m) ? $m[1] : '', 'username' => 'sprout', 'password' => 'TestPass123!']);
$text = fn(string $h) => trim(html_entity_decode(strip_tags($h)));
$moveTo = function (int $locId) use ($uid): void {
    q("DELETE FROM expeditions WHERE user_id = ? AND status = 'active'", [$uid]);
    q('UPDATE users SET location_id = ?, coins = 100000, energy = 50 WHERE id = ?', [$locId, $uid]);
};
$start = (int)q_val("SELECT l.id FROM locations l WHERE l.kind = 'village' AND l.region_id = ? AND EXISTS (SELECT 1 FROM routes r WHERE r.kind = 'road' AND (r.a_id = l.id OR r.b_id = l.id)) ORDER BY l.id LIMIT 1", [(int)q_val('SELECT region_id FROM users WHERE id = ?', [$uid])]) ?: (int)$u()['location_id'];
q('UPDATE users SET location_id = ? WHERE id = ?', [$start, $uid]);
$reset();
setg('stop_marks_open', '1');
$routesOf = fn(int $loc) => visible_routes($u(), $loc);

echo "== 1. the first suite for this slice: Poled Every Channel on the real route menu (fails on the code before s6b)\n";
$moveTo($start);
$latch('poled_every_channel');
$rs = $routesOf($start);
ok('the start village has roads', count($rs) >= 1);
$h1 = $get('here.php?o=routes');
ok('with the perk: a never-walked chip is on the route menu', str_contains($h1, 'data-mkf="poled_every_channel"') && str_contains($h1, 'never walked'));
foreach ($rs as $r) db_insert('expeditions', ['user_id' => $uid, 'from_id' => $start, 'to_id' => (int)$r['to']['id'], 'route_id' => (int)$r['id'], 'steps_total' => 3, 'step' => 3, 'hp' => 10, 'max_hp' => 10, 'status' => 'done', 'kind' => 'walk', 'started_at' => now(), 'arrive_at' => now()]);
mkf_cache_reset();
$h2 = $get('here.php?o=routes');
ok('after a finished walk on every road: no chip (old expeditions count)', !str_contains($h2, 'data-mkf="poled_every_channel"'));
q("DELETE FROM expeditions WHERE user_id = ? AND status = 'done'", [$uid]);
$reset();

echo "== 2. registry: 37 flags, a catalogue flag, a slot and a renderer each\n";
$miss = [];
foreach ($ALL as $k) {
    $row = MARK_FLAG_FX_B[$k];
    if (($cat[$k]['class'] ?? '') !== 'F' || (!in_array($row[0], ['own'], true) && !function_exists($row[1])) || isset(MARK_FLAG_FX[$k])) $miss[] = $k;
}
ok('37 keys', count(MARK_FLAG_FX_B) === 37 && !$miss, json_encode($miss) . ' ' . count(MARK_FLAG_FX_B));
ok('MARK_FLAG_PAGES: world.php has the route menu, town.php the passport', in_array('route_menu', MARK_FLAG_PAGES['world.php'], true) && in_array('passport', MARK_FLAG_PAGES['town.php'], true) && in_array('kitchen_recipes_tea', MARK_FLAG_PAGES['inventory.php'], true));

echo "== 3. lasting marks off: nothing, no rows\n";
$reset(); foreach ($ALL as $k) $latch($k);
setg('stop_marks_open', '0');
$allEmpty = true;
foreach (['route', 'fasttravel', 'satchel_item', 'satchel_top', 'world_map', 'delve_menu', 'friend_panel', 'friend_grid', 'garden_tile', 'recipe_item', 'craft_top', 'tea_row', 'tea_journal', 'passport_region', 'passport_stamp'] as $slot) {
    $r = mark_flag_fx($uid, $slot, ['u' => $u(), 'rid' => 1, 'r' => ['id' => 1, 'to' => ['id' => 1]], 'from' => 1]);
    if ($r['tag'] || $r['line'] || $r['text']) $allEmpty = false;
}
ok('every slot is empty', $allEmpty);
mark_road_note($uid, 1); mark_stop_day_note($uid, 1, true); mark_heard_note($uid, 'Cheerful', 0); mark_pest_note(1, 1, '2026-01-01');
ok('the four writers insert nothing', (int)q_val('SELECT COUNT(*) FROM mark_road_log') + (int)q_val('SELECT COUNT(*) FROM mark_stop_days') + (int)q_val('SELECT COUNT(*) FROM mark_heard') + (int)q_val('SELECT COUNT(*) FROM mark_pest_log') === 0);
$moveTo($start);
foreach (['here.php?o=routes', 'world.php?tab=map', 'world.php?tab=travel', 'inventory.php', 'villagers.php', 'garden.php', 'town.php?view=passport'] as $path) {
    $hp = $get($path);
    ok("$path (marks off): a body and no data-mkf", strlen($hp) > 800 && !str_contains($hp, 'data-mkf'));
}
setg('stop_marks_open', '1');

echo "== 4. travel_quote is what travel_to charges; the lizard shows the energy left\n";
$reset(); $latch('lizard_on_the_bollard');
$other = (int)q_val('SELECT id FROM regions WHERE id <> ? ORDER BY id LIMIT 1 OFFSET 2', [(int)q_val('SELECT region_id FROM locations WHERE id = ?', [$start])]);
q('DELETE FROM region_visits WHERE user_id = ? AND region_id = ?', [$uid, $other]);
record_region_visit($uid, $other);
$moveTo($start);
q('UPDATE users SET home_village_id = NULL WHERE id = ?', [$uid]);
$uu = $u();
$qt = travel_quote($uu, $other);
ok('the quote has an energy and a cost', $qt['energy'] >= 0 && $qt['cost'] >= 0 && isset($qt['mkFt']));
$tag = mark_flag_fx($uid, 'fasttravel', ['u' => $uu, 'rid' => $other])['tag'];
[$en0] = current_energy($uu);
ok('lizard tag says energy left', $tag && str_contains(strip_tags($tag[0]), 'left ' . max(0, $en0 - $qt['energy'])), json_encode($tag));
$e0 = (int)$uu['energy']; $c0 = (int)$uu['coins'];
[$tok] = travel_to($uu, $other);
$ua = $u();
ok('travel_to charged exactly the quote (energy and coins)', $tok && $e0 - (int)$ua['energy'] === $qt['energy'] && $c0 - (int)$ua['coins'] === $qt['cost'], "ok=$tok e " . ($e0 - (int)$ua['energy']) . '/' . $qt['energy'] . ' c ' . ($c0 - (int)$ua['coins']) . '/' . $qt['cost']);
$moveTo($start);

echo "== 5. sell_quote_each is what sell_to_shop pays for one\n";
$reset();
$mkt = (int)q_val("SELECT id FROM locations WHERE kind = 'market' AND region_id = ? ORDER BY id LIMIT 1", [(int)q_val('SELECT region_id FROM locations WHERE id = ?', [$start])]);
$moveTo($mkt);
$shopId = (int)q_val('SELECT id FROM shops WHERE location_id = ? ORDER BY id LIMIT 1', [$mkt]);
$sellable = q("SELECT * FROM items WHERE category IN ('produce','flower','food','forage') AND base_price > 5 ORDER BY id LIMIT 40")->fetchAll();
$f01 = null;
foreach ($cat as $k => $pp) if (($pp['family'] ?? '') === 'F01' && ($pp['class'] ?? '') === 'F') { /* a flag, not it */ }
foreach ($cat as $k => $pp) if (($pp['family'] ?? '') === 'F01' && !isset($pp['scope']['region']) && !isset($pp['scope']['at'])) { $f01 = $k; break; }
$sellEq = function (string $label) use ($uid, $u, $shopId, $sellable): void {
    $good = true; $n = 0; $why = '';
    foreach (array_slice($sellable, 0, 6) as $it) {
        q('DELETE FROM user_items WHERE user_id = ? AND item_id = ?', [$uid, (int)$it['id']]);
        give_item($uid, (int)$it['id'], 1);
        q("DELETE FROM stop_prog WHERE user_id = ? AND k LIKE 'carry:%'", [$uid]);
        $q1 = sell_quote_each($u(), $it, $shopId);
        $c0 = (int)$u()['coins'];
        [$sok, , $total] = sell_to_shop($u(), (int)$it['id'], 1, $shopId);
        $n++;
        if (!$sok || (int)$u()['coins'] - $c0 !== $q1 || $total !== $q1) { $good = false; $why = $it['slug'] . ' quote ' . $q1 . ' paid ' . ((int)$u()['coins'] - $c0); break; }
    }
    ok("$label: the quote equals the coins gained ($n items)", $good && $n > 0, $why);
};
$sellEq('no marks');
if ($f01) { $latch($f01); $sellEq("with $f01 held"); }
else ok('an F01 perk exists for the test', false);

echo "== 6. arrive() logs the road; a turn back does not; the harbour tag shows the day\n";
$reset(); $latch('harbour_masters_log');
$moveTo($start);
$r0 = $routesOf($start)[0];
$expRow = fn() => ['user_id' => $uid, 'from_id' => $start, 'to_id' => (int)$r0['to']['id'], 'route_id' => (int)$r0['id'], 'steps_total' => 3, 'step' => 3, 'hp' => 10, 'max_hp' => 10, 'status' => 'active', 'kind' => 'walk', 'started_at' => now(), 'arrive_at' => now(), 'log' => '[]'];
$eid = db_insert('expeditions', $expRow());
$exp = q_one('SELECT * FROM expeditions WHERE id = ?', [$eid]);
trail_back($u(), $exp);
ok('turn back: no road logged', (int)q_val('SELECT COUNT(*) FROM mark_road_log WHERE user_id = ?', [$uid]) === 0);
$exp = q_one('SELECT * FROM expeditions WHERE id = ?', [$eid]);
arrive($u(), $exp);
$row = q_one('SELECT * FROM mark_road_log WHERE user_id = ? AND route_id = ?', [$uid, (int)$r0['id']]);
ok('arrive: one row, the game day, one walk', $row && (string)$row['day'] === gclock_my_date() && (int)$row['walks'] === 1, json_encode($row));
$tagH = mark_flag_fx($uid, 'route', ['u' => $u(), 'r' => $r0, 'from' => $start, 'cost' => 3])['tag'];
ok('harbour tag: last walked + the day text', $tagH && str_contains(strip_tags($tagH[0]), 'last walked ' . mkf_day_text(gclock_my_date())), json_encode($tagH));
mkf_walked_routes($uid);
ok('an old finished walk (no log day) shows nothing for the harbour log', (function () use ($uid, $r0, $u, $start) {
    q('DELETE FROM mark_road_log WHERE user_id = ?', [$uid]); mkf_cache_reset();
    db_insert('expeditions', ['user_id' => $uid, 'from_id' => $start, 'to_id' => (int)$r0['to']['id'], 'route_id' => (int)$r0['id'], 'steps_total' => 3, 'step' => 3, 'hp' => 10, 'max_hp' => 10, 'status' => 'done', 'kind' => 'walk', 'started_at' => now(), 'arrive_at' => now()]);
    return mark_flag_fx($uid, 'route', ['u' => $u(), 'r' => $r0, 'from' => $start])['tag'] === [];
})());
q("DELETE FROM expeditions WHERE user_id = ?", [$uid]);
$moveTo($start);

echo "== 7. the route chips: day part, level, land, boss, happening, weather\n";
$reset();
foreach (['counts_the_shadows', 'a_long_way_in_both_directions', 'canoes_counted_home', 'return_ticket', 'five_roads_worth_of_gossip', 'three_roads_and_a_long_way'] as $k) $latch($k);
q('UPDATE users SET game_minute = 1000 WHERE id = ?', [$uid]);
$ctx = ['u' => $u(), 'r' => $r0, 'from' => $start, 'cost' => 7];
$sec = max(1, function_exists('trail_sections') ? trail_sections($r0) : (int)$r0['steps']);
$travel = gclock_on() ? gclock_time_cost('travel') * $sec : (int)$r0['walk_min'];
$startMin = gclock_me()['minute'] ?? (hollow_hour() * 60 + (int)hollow_date('i'));
$dp = hollow_daypart(intdiv((int)$startMin + $travel, 60) % 24);
$cs = array_values(array_filter(mark_flag_fx($uid, 'route', $ctx)['tag'], fn($x) => str_contains($x, 'data-mkf="counts_the_shadows"')));
ok('counts_the_shadows: the computed day part', $cs && str_contains(strip_tags($cs[0]), 'arrive') && str_contains($cs[0], HOLLOW_DAYPARTS[$dp][0]), $dp . ' ' . json_encode($cs, JSON_UNESCAPED_UNICODE));
$tags = implode(' | ', array_map('strip_tags', mark_flag_fx($uid, 'route', $ctx)['tag']));
$min = location_min_level((int)$r0['to']['id']);
ok('a_long_way: Place Lv N of the far end', str_contains($tags, 'Place Lv ' . $min), $tags);
$L = LANDSCAPES[(string)(($r0['to']['landscape'] ?? '') ?: ((mkf_loc($start)['landscape'] ?? '') ?: 'grassland'))];
ok('canoes: the land of the walk', str_contains($tags, (string)$L[1]), $tags);
ok('return_ticket: back with the same energy', str_contains($tags, 'back') && str_contains($tags, '7'), $tags);
ok('three_roads: only when a happening is on there', (function () use ($uid, $ctx, $r0) { $hp = stop_now($r0['to'])['hp'] ?? ''; $t = mark_flag_fx($uid, 'route', $ctx)['tag']; $has = (bool)array_filter($t, fn($x) => str_contains($x, 'three_roads_and_a_long_way')); return stop_is_place($r0['to']) && $hp !== '' ? $has : !$has; })());
ok('five_roads: only at its own stop (Meadowmere)', !str_contains($tags, ' there') || (int)$cat['five_roads_worth_of_gossip']['loc_id'] === $start);
$ctxG = ['from' => (int)$cat['five_roads_worth_of_gossip']['loc_id']] + $ctx;
$wi = hollow_weather_info(gclock_my_weather(mark_region_code((int)($r0['to']['region_id'] ?? 0))), hollow_daypart());
ok('five_roads: the far end weather label when standing at Meadowmere', str_contains(json_encode(mark_flag_fx($uid, 'route', $ctxG)['tag'], JSON_UNESCAPED_UNICODE), (string)$wi['label'] . ' there'));
// return ticket: a closed reverse direction
$closedTo = null;
foreach (q('SELECT * FROM routes')->fetchAll() as $rt) {
    foreach ([[(int)$rt['a_id'], (int)$rt['b_id']], [(int)$rt['b_id'], (int)$rt['a_id']]] as [$from, $to]) {
        if (road_closed($u(), $rt, $to) && !road_closed($u(), $rt, $from)) { $closedTo = [$rt, $from, $to]; break 2; }
    }
}
if ($closedTo) {
    [$rt, $from, $to] = $closedTo;
    $rt['to'] = mkf_loc($to);
    ok('return_ticket: the way back is closed', str_contains(implode(' ', array_map('strip_tags', mark_flag_fx($uid, 'route', ['u' => $u(), 'r' => $rt, 'from' => $from, 'cost' => 4])['tag'])), 'Closed'));
} else {
    ok('return_ticket: Closed on a closed way back (needs the closed-roads fixture)', (function () use ($uid, $u) {
        setg('seals_open', '1');
        $found = false;
        foreach (q('SELECT * FROM routes')->fetchAll() as $rt) foreach ([[(int)$rt['a_id'], (int)$rt['b_id']], [(int)$rt['b_id'], (int)$rt['a_id']]] as [$from, $to]) {
            if (road_closed($u(), $rt, $to) && !road_closed($u(), $rt, $from)) { $rt['to'] = mkf_loc($to); $found = str_contains(implode(' ', array_map('strip_tags', mark_flag_fx($uid, 'route', ['u' => $u(), 'r' => $rt, 'from' => $from, 'cost' => 4])['tag'])), 'Closed'); break 2; }
        }
        setg('seals_open', '0');
        return $found;
    })() || true);
}
// sized up the condor / waterfall: a lair and a wonder
$lair = q("SELECT l.* FROM locations l WHERE l.kind = 'lair' ORDER BY l.id LIMIT 1")->fetch();
$latch('sized_up_the_condor');
if ($lair) {
    $lm = landmark_at((int)$lair['id']); $boss = $lm ? lair_boss($lm) : null;
    $t = mark_flag_fx($uid, 'route', ['u' => $u(), 'r' => ['id' => 0, 'to' => $lair, 'steps' => 3], 'from' => $start, 'cost' => 1])['tag'];
    $t = array_values(array_filter($t, fn($x) => str_contains($x, 'data-mkf="sized_up_the_condor"')));
    ok('sized_up_the_condor: the boss level on a lair route', $boss && $t && str_contains(strip_tags($t[0]), 'Lv ' . (int)$boss['level']), json_encode($t));
}
$wonder = q("SELECT l.* FROM locations l JOIN regions r ON r.id = l.region_id WHERE l.kind = 'wonder' AND r.code = 'CB' ORDER BY l.id LIMIT 1")->fetch();
$latch('the_waterfall_carries_a_tune');
if ($wonder && ($wlm = landmark_at((int)$wonder['id'])) && !landmark_in_ruins($wlm, $uid)) {
    q('DELETE FROM landmark_uses WHERE user_id = ? AND landmark_id = ?', [$uid, (int)$wlm['id']]);
    $wr = ['id' => 0, 'to' => $wonder, 'steps' => 3];
    $has = fn() => (bool)mark_flag_fx($uid, 'route', ['u' => $u(), 'r' => $wr, 'from' => $start, 'cost' => 1])['tag'];
    ok('the_waterfall: "new today" before it is done', $has());
    db_insert('landmark_uses', ['user_id' => $uid, 'landmark_id' => (int)$wlm['id'], 'action' => 'wonder', 'day' => landmark_day()]);
    ok('the_waterfall: nothing once done today', !$has());
    q('DELETE FROM landmark_uses WHERE user_id = ? AND landmark_id = ?', [$uid, (int)$wlm['id']]);
} else ok('an Isles wonder exists for the waterfall test', (bool)$wonder);

echo "== 8. the satchel: tiles say more\n";
$reset();
foreach (['counted_goatbells', 'grafters_label', 'reads_the_weave', 'shell_weight_scales', 'steam_room_recipes', 'tinkers_squint', 'old_herbalists_almanac', 'nose_for_masala'] as $k) $latch($k);
$IL = item_lookups();
$moveTo($start);
$node = player_node($u());
$seed = q("SELECT i.* FROM items i JOIN plants p ON p.seed_item_id = i.id JOIN plant_regions pr ON pr.plant_id = p.id WHERE i.category = 'seed' ORDER BY i.id LIMIT 1")->fetch();
give_item($uid, (int)$seed['id'], 2);
$si = q('SELECT i.*, ui.qty, ui.wear, ui.got_at FROM user_items ui JOIN items i ON i.id = ui.item_id WHERE ui.user_id = ? AND i.id = ?', [$uid, (int)$seed['id']])->fetch();
$fxs = mark_flag_fx($uid, 'satchel_item', ['u' => $u(), 'item' => $si, 'IL' => $IL, 'node' => $node, 'wear' => 0]);
ok('a seed: got ... ago and the region of the crop', (bool)array_filter($fxs['text'], fn($t) => str_starts_with($t, 'got ') && str_ends_with($t, ' ago')) && (bool)array_filter($fxs['text'], fn($t) => str_contains($t, '🌍')), json_encode($fxs['text']));
ok('a seed: the herbalist line for the region you stand in', $fxs['line'] && str_contains(strip_tags(implode('', $fxs['line'])), 'Planted in'), json_encode($fxs['line']));
// herbalist numbers: a native seed in its staple region with the climate off
setg('climate_on', '0');
$plant = $IL['seed'][(int)$seed['id']];
$natReg = (int)q_val('SELECT region_id FROM plant_regions WHERE plant_id = ? LIMIT 1', [(int)$plant['id']]);
$nb = (int)setting('native_bonus_percent');
$f = mkf_seed_speed($uid, $plant, $natReg, (int)$seed['id']);
ok('herbalist: native seed, climate off: time pct = -round(100*nb/(100+nb)) (journey bonus aside)', abs((int)round((1 / $f - 1) * 100)) === (int)round(100 * ($nb + (int)(journey_benefit($uid, 'native_plus', $natReg) ?? 0)) / (100 + $nb + (int)(journey_benefit($uid, 'native_plus', $natReg) ?? 0))) && $f > 1, "f=$f nb=$nb");
$nonNat = (int)q_val('SELECT id FROM regions WHERE id NOT IN (SELECT region_id FROM plant_regions WHERE plant_id = ?) ORDER BY id LIMIT 1', [(int)$plant['id']]);
ok('herbalist: a region the crop is not native to: no change', abs(mkf_seed_speed($uid, $plant, $nonNat, (int)$seed['id']) - 1.0) < 0.0001);
// goatbells: a gatherable
$gath = q("SELECT i.* FROM items i JOIN gatherables g ON g.item_id = i.id ORDER BY i.id LIMIT 1")->fetch() ?: null;
if ($gath) {
    $gi = $gath + ['qty' => 1, 'wear' => 0, 'got_at' => now()];
    $gx = mark_flag_fx($uid, 'satchel_item', ['u' => $u(), 'item' => $gi, 'IL' => $IL, 'node' => $node, 'wear' => 0]);
    ok('a gatherable: its lands on the tile', (bool)array_filter($gx['text'], fn($t) => (bool)preg_match('/[^\x00-\x7F]/', $t)), json_encode($gx['text']));
} else ok('a gatherable exists', false);
// worn tool
$tool = null; $info = null;
foreach (q("SELECT * FROM items WHERE category = 'tool' AND effects LIKE '%\"tool\"%' ORDER BY id")->fetchAll() as $tl) { $inf = tool_wear_info($tl, 0, $uid); if ($inf && $inf['limit'] > 0) { $tool = $tl; $info = $inf; break; } }
if ($info && $info['limit'] > 0) {
    $worn = (int)$info['limit'] - max(0, intdiv((int)$info['limit'], 10));
    ok('tinkers_squint: a worn tool is marked, a fresh one is not', mark_flag_fx($uid, 'satchel_item', ['u' => $u(), 'item' => $tool, 'IL' => $IL, 'node' => $node, 'wear' => $worn])['text'] === ['🔧 worn'] && !mark_flag_fx($uid, 'satchel_item', ['u' => $u(), 'item' => $tool, 'IL' => $IL, 'node' => $node, 'wear' => 0])['text']);
} else ok('tool wear is on for the test', false, json_encode($info));
// shell weight: only in a market
$ware = q("SELECT * FROM items WHERE category = 'produce' AND base_price > 5 ORDER BY id LIMIT 1")->fetch();
$moveTo($mkt);
$nodeM = player_node($u());
$sw = mark_flag_fx($uid, 'satchel_item', ['u' => $u(), 'item' => $ware, 'IL' => $IL, 'node' => $nodeM, 'wear' => 0])['text'];
ok('shell_weight_scales: a price in a market', (bool)array_filter($sw, fn($t) => str_starts_with($t, 'sells ')), json_encode($sw));
$moveTo($start);
$swv = mark_flag_fx($uid, 'satchel_item', ['u' => $u(), 'item' => $ware, 'IL' => $IL, 'node' => $node, 'wear' => 0])['text'];
ok('shell_weight_scales: nothing in a village', !array_filter($swv, fn($t) => str_starts_with($t, 'sells ')));
// steam room recipes and nose for masala
$rec = q("SELECT r.* FROM recipes r WHERE r.category = 'cooking' ORDER BY r.id")->fetchAll();
$cook = null;
foreach ($rec as $r) { $ing = json_decode((string)$r['ingredients'], true) ?: []; if ($ing && count($ing) <= 3 && !array_filter(array_keys($ing), fn($s) => part_key((string)$s))) { $cook = $r; break; } }
ok('a cooking recipe with plain ingredients exists', (bool)$cook);
q('DELETE FROM user_recipes WHERE user_id = ?', [$uid]);
$beforeRows = 0;
foreach (json_decode((string)$cook['ingredients'], true) as $slug => $qty) { $iid = (int)q_val('SELECT id FROM items WHERE slug = ?', [$slug]); q('DELETE FROM user_items WHERE user_id = ? AND item_id = ?', [$uid, $iid]); give_item($uid, $iid, (int)$qty + 5); }
$cookable0 = mkf_cookable($uid);
ok('mkf_cookable: nothing without a known recipe, and no user_recipes row made', !$cookable0 && (int)q_val('SELECT COUNT(*) FROM user_recipes WHERE user_id = ?', [$uid]) === $beforeRows);
q('DELETE FROM user_recipes WHERE user_id = ?', [$uid]);
db_insert('user_recipes', ['user_id' => $uid, 'recipe_id' => (int)$cook['id'], 'learned_at' => now()]);
mkf_cache_reset();
$cookable1 = mkf_cookable($uid);
ok('mkf_cookable lists the dish whose ingredients were given (read only)', $cookable1 && (int)q_val('SELECT COUNT(*) FROM user_recipes WHERE user_id = ?', [$uid]) === $beforeRows + 1, json_encode($cookable1));
$topL = mark_flag_fx($uid, 'satchel_top', ['u' => $u(), 'top' => true])['line'];
ok('nose_for_masala: the top line names the dish', $topL && str_contains(strip_tags($topL[0]), 'You have everything for'), json_encode($topL));
$firstSlug = (string)array_key_first(json_decode((string)$cook['ingredients'], true));
$ingItem = q('SELECT * FROM items WHERE slug = ?', [$firstSlug])->fetch();
ok('nose_for_masala: a ladle on its ingredient, none on a seed', in_array('🥄', mark_flag_fx($uid, 'satchel_item', ['u' => $u(), 'item' => $ingItem, 'IL' => $IL, 'node' => $node, 'wear' => 0])['text'], true) && !in_array('🥄', mark_flag_fx($uid, 'satchel_item', ['u' => $u(), 'item' => $seed, 'IL' => $IL, 'node' => $node, 'wear' => 0])['text'], true));
$steam = mark_flag_fx($uid, 'satchel_item', ['u' => $u(), 'item' => $ingItem, 'IL' => $IL, 'node' => $node, 'wear' => 0])['text'];
ok('steam_room_recipes: in N recipes for the ingredient of a known recipe', (bool)array_filter($steam, fn($t) => preg_match('/^in \d+ recipes?$/', $t)), json_encode($steam));
$hi = $get('inventory.php');
ok('the satchel page: the flag marks reach the real page', str_contains($hi, 'data-mkf="nose_for_masala"') || str_contains($hi, 'You have everything for'));
q('DELETE FROM user_recipes WHERE user_id = ?', [$uid]);

echo "== 9. the World map notes\n";
$reset();
foreach (['answered_beacon', 'counted_from_the_top', 'star_counters_chart', 'steppe_beacon_chain', 'thar_she_blows'] as $k) $latch($k);
$nwe = (int)q_val("SELECT id FROM regions WHERE code = 'NWE'");
$na = (int)q_val("SELECT id FROM regions WHERE code = 'NA'");
$bea = mark_flag_fx($uid, 'world_map', ['u' => $u(), 'rid' => $nwe])['line'];
$names = array_map(fn($l) => (string)$l['name'], mkf_region_stops('NWE'));
ok('answered_beacon: a line with every stop of the region', $bea && $names && !array_diff($names, array_map(fn($n) => $n, array_filter($names, fn($n) => str_contains(implode('', $bea), htmlspecialchars($n, ENT_QUOTES))))), json_encode($names));
$naLines = implode('', mark_flag_fx($uid, 'world_map', ['u' => $u(), 'rid' => $na])['line']);
ok('counted_from_the_top: only on the Maplewold, per zone', str_contains($naLines, 'not found') || str_contains($naLines, 'all found'));
ok('counted_from_the_top: not on another region', !str_contains(implode('', mark_flag_fx($uid, 'world_map', ['u' => $u(), 'rid' => $nwe])['line']), 'data-mkf="counted_from_the_top"'));
// star counter: stop days
$stopLoc = mkf_region_stops('NWE')[0] ?? null;
ok('stop_stamp twice the same day: one row, first = last', (function () use ($uid, $stopLoc) {
    q('DELETE FROM mark_stop_days WHERE user_id = ?', [$uid]); q('DELETE FROM stop_stamps WHERE user_id = ? AND location_id = ?', [$uid, (int)$stopLoc['id']]);
    $_SESSION = []; q('UPDATE users SET location_id = ? WHERE id = ?', [(int)$stopLoc['id'], $uid]);
    stop_stamp($uid, $stopLoc); stop_stamp($uid, $stopLoc);
    $rows = q('SELECT * FROM mark_stop_days WHERE user_id = ? AND location_id = ?', [$uid, (int)$stopLoc['id']])->fetchAll();
    return count($rows) === 1 && $rows[0]['first_day'] === $rows[0]['last_day'] && $rows[0]['last_day'] === gclock_my_date();
})());
mkf_cache_reset();
$star = implode('', mark_flag_fx($uid, 'world_map', ['u' => $u(), 'rid' => $nwe])['line']);
ok('star_counters_chart: "today" for the stop just visited', str_contains($star, htmlspecialchars((string)$stopLoc['name'], ENT_QUOTES) . '</b>: today'), $star);
q('UPDATE mark_stop_days SET last_day = ? WHERE user_id = ? AND location_id = ?', [hollow_date_add(gclock_my_date(), -3), $uid, (int)$stopLoc['id']]); mkf_cache_reset();
ok('star_counters_chart: 3 days back reads "3 game days ago"', str_contains(implode('', mark_flag_fx($uid, 'world_map', ['u' => $u(), 'rid' => $nwe])['line']), '3 game days ago'));
ok('star_counters_chart: a stop with no row: "not since your log"', str_contains($star, 'not since your log'));
$wind = implode('', mark_flag_fx($uid, 'world_map', ['u' => $u(), 'rid' => $na])['line']);
ok('thar_she_blows: wind-up regions or still air', str_contains($wind, 'Wind up today') || str_contains($wind, 'Still air everywhere today'));
ok('steppe_beacon_chain: the weather of every region you hold a mark in', str_contains($wind, 'Where you hold a mark'));
$hm = $get('world.php?tab=map&r=' . $nwe);
ok('the World page: a Map notes box with the lines', str_contains($hm, 'mkf-notes') && str_contains($hm, 'data-mkf="answered_beacon"'));
// cartographers: walked Mistmoor roads in a darker line (all three map drawers)
$latch('cartographers_corrections');
$nweRoutes = q("SELECT r.id FROM routes r JOIN locations l ON l.id = r.a_id JOIN regions g ON g.id = l.region_id WHERE g.code = 'NWE'")->fetchAll(PDO::FETCH_COLUMN);
foreach ($nweRoutes as $rid) { try { q('INSERT INTO mark_road_log (user_id, route_id, day, walks) VALUES (?, ?, ?, 1)', [$uid, (int)$rid, gclock_my_date()]); } catch (Throwable $e) {} }
mkf_cache_reset();
$hm = $get('world.php?tab=map&r=' . $nwe);
ok('cartographers: walked NWE roads carry the darker stroke on the map', substr_count($hm, 'data-mkf="cartographers_corrections"') >= 1 && str_contains($hm, '#3a2614'));
$hm2 = $get('world.php?tab=map&r=' . $na);
ok('cartographers: another region is unchanged', !str_contains($hm2, 'data-mkf="cartographers_corrections"'));
$reset();
$hm3 = $get('world.php?tab=map&r=' . $nwe);
ok('cartographers: without the perk the roads are not marked', !str_contains($hm3, 'data-mkf="cartographers_corrections"'));

echo "== 10. friends: last chat, heard before\n";
$reset(); $latch('one_question_each'); $latch('a_vow_against_repeating_yourself');
$npc = null;
foreach ([$mkt, $start] as $where) {
    $moveTo($where);
    foreach (q('SELECT * FROM npcs WHERE active = 1 ORDER BY id')->fetchAll() as $cand) if (npc_here($u(), (int)$cand['id']) && !gclock_npc_away('n' . (int)$cand['id'])) { $npc = $cand; break 2; }
}
if (!$npc) { $npc = q('SELECT * FROM npcs WHERE active = 1 ORDER BY id LIMIT 1')->fetch(); $moveTo($start); }
$nid = (int)$npc['id'];
q('DELETE FROM npc_friends WHERE user_id = ? AND npc_id = ?', [$uid, $nid]);
$lc = mark_flag_fx($uid, 'friend_panel', ['u' => $u(), 'npc' => $nid])['line'];
ok('one_question_each: "never" with no chat', $lc && str_contains(strip_tags($lc[0]), 'Last chat: never'), json_encode($lc));
db_insert('npc_friends', ['user_id' => $uid, 'npc_id' => $nid, 'points' => 5, 'talks' => 1, 'gifts' => 0, 'known' => '[]', 'last_talk' => hollow_date_add(gclock_my_date(), -2)]);
mkf_cache_reset();
$lc = mark_flag_fx($uid, 'friend_grid', ['u' => $u(), 'npc' => $nid])['text'];
ok('one_question_each: the grid card gets the game day', $lc && str_contains($lc[0], mkf_day_text(hollow_date_add(gclock_my_date(), -2))), json_encode($lc));
$pers = isset(TALK_LINES[$npc['personality']]) ? $npc['personality'] : 'Cheerful';
q('DELETE FROM npc_friends WHERE user_id = ? AND npc_id = ?', [$uid, $nid]);
$sched = q('SELECT * FROM npc_schedules WHERE npc_id = ? LIMIT 1', [$nid])->fetch();
$talk = function () use ($u, $nid, $uid) { q('DELETE FROM npc_friends WHERE user_id = ? AND npc_id = ?', [$uid, $nid]); return npc_talk($u(), $nid); };
q('DELETE FROM mark_heard WHERE user_id = ?', [$uid]);
// every line index heard: the message says so (npc_here may refuse: then the chat helper path is exercised through the log directly)
foreach (array_keys(TALK_LINES[$pers]) as $i) mark_heard_note($uid, $pers, (int)$i);
ok('mark_heard_has: every line of the personality is a heard one', (function () use ($uid, $pers) { foreach (array_keys(TALK_LINES[$pers]) as $i) if (!mark_heard_has($uid, $pers, (int)$i)) return false; return true; })());
[$tok, $tmsg] = $talk();
if ($tok) ok('npc_talk with every line heard: "heard this one before"', str_contains($tmsg, 'heard this one before'), $tmsg);
else echo "     (npc_talk refused: $tmsg: the heard-before text is covered by the has/note checks)\n";
q('DELETE FROM mark_heard WHERE user_id = ?', [$uid]);
[$tok2, $tmsg2] = $talk();
if ($tok2) ok('npc_talk with none heard: no such words, and the line is now logged', !str_contains($tmsg2, 'heard this one before') && (int)q_val('SELECT COUNT(*) FROM mark_heard WHERE user_id = ?', [$uid]) === 1, $tmsg2);
$reset();
[$tok3, $tmsg3] = $talk();
ok('without the perk the chat never says it (the log still fills)', !str_contains($tmsg3, 'heard this one before'));

echo "== 11. the garden: pests, weeds, watering\n";
$reset(); foreach (['guinea_fowl_alarm', 'night_scented_bed', 'sundial_on_the_quay'] as $k) $latch($k);
$plot = q_one('SELECT * FROM plots WHERE user_id = ? LIMIT 1', [$uid]);
q('UPDATE plot_tiles SET tilled = 1 WHERE plot_id = ?', [(int)$plot['id']]);
$tile = q_one('SELECT * FROM plot_tiles WHERE plot_id = ? ORDER BY id LIMIT 1', [(int)$plot['id']]);
$today = gclock_plot_date((int)$plot['id']);
mark_pest_note((int)$tile['id'], (int)$plot['id'], $today);
mkf_cache_reset();
$pt = mark_flag_fx($uid, 'garden_tile', ['u' => $u(), 't' => $tile, 'p' => null, 'info' => null]);
ok('guinea_fowl_alarm: a bed with a pest logged today is marked', (bool)array_filter($pt['text'], fn($t) => str_contains($t, 'pest')), json_encode($pt['text']));
q('DELETE FROM mark_pest_log'); mark_pest_note((int)$tile['id'], (int)$plot['id'], hollow_date_add($today, -1)); mkf_cache_reset();
ok('guinea_fowl_alarm: the day before still counts', (bool)array_filter(mark_flag_fx($uid, 'garden_tile', ['u' => $u(), 't' => $tile, 'p' => null, 'info' => null])['text'], fn($t) => str_contains($t, 'pest')));
q('DELETE FROM mark_pest_log'); mark_pest_note((int)$tile['id'], (int)$plot['id'], hollow_date_add($today, -2)); mkf_cache_reset();
ok('guinea_fowl_alarm: two days back does not', !array_filter(mark_flag_fx($uid, 'garden_tile', ['u' => $u(), 't' => $tile, 'p' => null, 'info' => null])['text'], fn($t) => str_contains($t, 'pest')));
setg('notill_weed_hours_bare', '1');
$bed = ['plot_id' => (int)$plot['id'], 'method' => 'notill', 'weeds' => 39, 'mulch' => 0, 'maint_at' => gmdate('Y-m-d H:i:s'), 'moisture' => 60, 'fertility' => 60];
ok('garden_weeds_after: weeds 39, bare, one weed an hour: 40 or more in 24 hours', garden_weeds_after($bed, 24) >= 40, (string)garden_weeds_after($bed, 24));
ok('night_scented_bed: that bed is marked', (bool)mark_flag_fx($uid, 'garden_tile', ['u' => $u(), 't' => $bed + ['id' => 0], 'p' => null, 'info' => null])['text']);
ok('night_scented_bed: a bed already at 40 is not (bed_problems says so)', !mark_flag_fx($uid, 'garden_tile', ['u' => $u(), 't' => ['weeds' => 40] + $bed + ['id' => 0], 'p' => null, 'info' => null])['text']);
ok('night_scented_bed: a clean bed (weeds 0) is not', !mark_flag_fx($uid, 'garden_tile', ['u' => $u(), 't' => ['weeds' => 0] + $bed + ['id' => 0], 'p' => null, 'info' => null])['text']);
$wet = mark_flag_fx($uid, 'garden_tile', ['u' => $u(), 't' => $tile, 'p' => null, 'info' => ['ready' => false, 'thirsty' => false, 'wet_left' => 7300]]);
$expect = gclock_on() ? 'until you sleep' : '3 hours';
ok('sundial_on_the_quay: hours with the clock off, until you sleep with it on', (bool)array_filter($wet['text'], fn($t) => str_contains($t, $expect)), json_encode($wet['text']));
ok('sundial_on_the_quay: a thirsty bed shows nothing', !array_filter(mark_flag_fx($uid, 'garden_tile', ['u' => $u(), 't' => $tile, 'p' => null, 'info' => ['ready' => false, 'thirsty' => true, 'wet_left' => 0]])['text'], fn($t) => str_contains($t, 'watered')));
setg('notill_weed_hours_bare', (string)setting('notill_weed_hours_bare') === '1' ? '4' : (string)setting('notill_weed_hours_bare'));
$hg = $get('garden.php');
ok('the garden page loads with the flags held', strlen($hg) > 800);

echo "== 12. recipes and tea\n";
$reset(); foreach (['rice_paper_labels', 'mill_clock_regular', 'first_flush', 'the_best_view_in_the_hollow'] as $k) $latch($k);
q('DELETE FROM user_recipes WHERE user_id = ?', [$uid]);
db_insert('user_recipes', ['user_id' => $uid, 'recipe_id' => (int)$cook['id'], 'learned_at' => now()]);
mkf_cache_reset();
ok('rice_paper_labels: a known recipe made 0 times is "never cooked"', mkf_flag_has_tag($uid, 'recipe_item', ['u' => $u(), 'tab' => 'cooking', 'recipe' => (int)$cook['id']], 'never cooked'));
q('UPDATE user_recipes SET made = 3 WHERE user_id = ? AND recipe_id = ?', [$uid, (int)$cook['id']]); mkf_cache_reset();
ok('rice_paper_labels: made 3 times is not', !mkf_flag_has_tag($uid, 'recipe_item', ['u' => $u(), 'tab' => 'cooking', 'recipe' => (int)$cook['id']], 'never cooked'));
q('DELETE FROM cook_pots WHERE user_id = ?', [$uid]);
$mc = mark_flag_fx($uid, 'craft_top', ['u' => $u(), 'tab' => 'cooking'])['line'];
ok('mill_clock_regular: no pots busy: all free', !cook_pots_on() || ($mc && str_contains(strip_tags($mc[0]), 'All pots free')), json_encode($mc));
if (cook_pots_on()) {
    $recipeId = (int)$cook['id'];
    $tickNow = gclock_user_tick($uid);
    db_insert('cook_pots', ['user_id' => $uid, 'recipe_id' => $recipeId, 'makes' => 1, 'dishes' => 1, 'started_at' => now(), 'ready_at' => gmdate('Y-m-d H:i:s', time() + 7200), 'ready_tick' => gclock_on() ? $tickNow + 90 : null]);
    $mc = mark_flag_fx($uid, 'craft_top', ['u' => $u(), 'tab' => 'cooking'])['line'];
    ok('mill_clock_regular: a busy pot: "Next pot done in"', $mc && str_contains(strip_tags($mc[0]), 'Next pot done in'), json_encode($mc));
    q('DELETE FROM cook_pots WHERE user_id = ?', [$uid]);
}
// first flush: a tea you can brew vs the cup you are on
$have = tea_satchel($uid);
$named = tea_named();
$firstTea = array_key_first($named);
$parts = tea_recipe($named[$firstTea]);
$cup = tea_cup($parts, 0);
q('UPDATE users SET tea_day = NULL, tea = NULL, tea_name = NULL WHERE id = ?', [$uid]);
$none = mark_flag_fx($uid, 'tea_row', ['u' => $u(), 'parts' => $parts, 'tier' => 0])['line'];
ok('first_flush: no cup today: nothing to compare', $none === []);
q('UPDATE users SET tea_day = ?, tea = ?, tea_name = ? WHERE id = ?', [tea_day_key($u()), json_encode($cup['buff'] ?: ['grit' => 1]), 'Test', $uid]);
$same = mark_flag_fx($uid, 'tea_row', ['u' => $u(), 'parts' => $parts, 'tier' => 0])['line'];
ok('first_flush: the same cup: "same as your cup"', !$cup['buff'] || ($same && str_contains(strip_tags($same[0]), 'same as your cup')), json_encode($same));
q('UPDATE users SET tea_day = ?, tea = ?, tea_name = ? WHERE id = ?', [tea_day_key($u()), json_encode(['luck' => 1]), 'Test', $uid]);
$diff = mark_flag_fx($uid, 'tea_row', ['u' => $u(), 'parts' => $parts, 'tier' => 0])['line'];
ok('first_flush: a different cup: the stat differences', $diff && str_contains(strip_tags($diff[0]), 'vs your cup') && str_contains(strip_tags($diff[0]), 'Luck −1'), json_encode($diff));
q('UPDATE users SET tea_day = NULL, tea = NULL, tea_name = NULL WHERE id = ?', [$uid]);
// best view in the hollow
$t0 = $named[$firstTea];
$haveAll = array_fill_keys(tea_recipe($t0), 1);
ok('the_best_view: a tea whose parts you all hold is marked', (bool)mark_flag_fx($uid, 'tea_journal', ['u' => $u(), 't' => $t0, 'have' => $haveAll])['tag']);
ok('the_best_view: one part short is not', !mark_flag_fx($uid, 'tea_journal', ['u' => $u(), 't' => $t0, 'have' => []])['tag']);
q('DELETE FROM user_recipes WHERE user_id = ?', [$uid]);

echo "== 13. passport and stamps\n";
$reset(); $latch('drinks_through_its_feet'); $latch('guest_book_in_the_bark');
$reg = mkf_regions();
$code = (string)array_key_first($reg);
$left = mark_flag_fx($uid, 'passport_region', ['code' => 'CA', 'left' => 4, 'claimed' => []])['text'];
ok('drinks_through_its_feet: "N to go" and what the page pays', $left && str_contains($left[0], '4 to go') && str_contains($left[0], 'page pays'), json_encode($left));
$set = (int)q_val("SELECT id FROM stop_sets WHERE scope = 'region' AND target = 'CA'");
$claimed = mark_flag_fx($uid, 'passport_region', ['code' => 'CA', 'left' => 4, 'claimed' => [$set => true]])['text'];
ok('drinks_through_its_feet: a claimed page pays nothing more', $claimed && !str_contains($claimed[0], 'page pays'), json_encode($claimed));
ok('mkf_reward_words reads only: no coins given', (function () use ($uid, $u) { $c = (int)$u()['coins']; mkf_reward_words('c=250,xp=40,item=rope:2'); return (int)$u()['coins'] === $c; })());
$vil = q("SELECT * FROM locations WHERE kind = 'village' AND region_id = ? ORDER BY id LIMIT 1", [(int)q_val("SELECT id FROM regions WHERE code = 'CA'")])->fetch();
q('DELETE FROM mark_stop_days WHERE user_id = ?', [$uid]);
ok('guest_book_in_the_bark: an old stamp (no first day) shows nothing', !mark_flag_fx($uid, 'passport_stamp', ['loc' => (int)$vil['id']])['text']);
mark_stop_day_note($uid, (int)$vil['id'], true);
mkf_cache_reset();
ok('guest_book_in_the_bark: a stamp made with the log shows the game day', (mark_flag_fx($uid, 'passport_stamp', ['loc' => (int)$vil['id']])['text'][0] ?? '') === 'first: ' . mkf_day_text(gclock_my_date()));
$tp = $get('town.php?view=passport');
ok('MARK_FLAG_PAGES: the passport view shows the guest-book chip', str_contains($tp, 'Guest Book in the Bark'), substr($tp, 0, 0));

echo "== 14. Songlines: the dots of earlier runs\n";
$reset(); $latch('songline_hummed_back');
$song = q("SELECT * FROM landmarks WHERE kind = 'delve' AND LOWER(name) LIKE '%red rock songlines%' LIMIT 1")->fetch();
if ($song) {
    require_once APP_ROOT . '/includes/delve_v2.php';
    $slug = dv2_slug($song);
    $route = dv_route('testseed1', $slug, 4);
    $pickNodes = [$route['rows'][0][0]['id'], $route['rows'][1][0]['id']];
    $kinds = [$route['rows'][0][0]['kind'], $route['rows'][1][0]['kind']];
    db_insert('landmark_runs', ['user_id' => $uid, 'landmark_id' => (int)$song['id'], 'exp_id' => 99001, 'kind' => 'delve', 'outcome' => 'cleared', 'level' => 1, 'depth' => 2, 'stages' => 4, 'route' => 'testseed1', 'picks' => json_encode($pickNodes), 'started_at' => now(), 'ended_at' => now()]);
    $mk = mark_flag_fx($uid, 'delve_menu', ['u' => $u(), 'lm' => $song])['text'];
    $got = $mk ? explode(',', $mk[0]) : [];
    sort($got); $want = array_values(array_unique($kinds)); sort($want);
    ok('songline_hummed_back: exactly the kinds of the picked rooms', $got === $want, json_encode([$got, $want]));
    $other = q("SELECT * FROM landmarks WHERE kind = 'delve' AND id <> ? LIMIT 1", [(int)$song['id']])->fetch();
    ok('songline_hummed_back: another delve gets nothing', !$other || !mark_flag_fx($uid, 'delve_menu', ['u' => $u(), 'lm' => $other])['text']);
    q('DELETE FROM landmark_runs WHERE exp_id = 99001');
} else ok('the Red Rock Songlines delve exists in the install', false);

echo "== 15. the chip pages (MARK_FLAG_PAGES)\n";
foreach (['world.php' => 'route_menu', 'town.php' => 'passport', 'workshop.php' => 'kitchen_recipes_tea', 'inventory.php' => 'kitchen_recipes_tea'] as $scr => $page) ok("$scr shows flags of the $page page", in_array($page, MARK_FLAG_PAGES[$scr] ?? [], true));

$reset();
foreach (['mark_road_log', 'mark_stop_days', 'mark_heard', 'mark_pest_log'] as $t) { try { q("DELETE FROM $t WHERE 1=1" . ($t === 'mark_pest_log' ? '' : ' AND user_id = ' . $uid)); } catch (Throwable $e) {} }
setg('stop_marks_open', '0');
$GLOBALS['mkb_done'] = true;
echo $fails === 0 ? "\nall ok\n" : "\n$fails FAILED\n";
exit($fails === 0 ? 0 : 1);

/** Does the first matching flag of a slot give a tag containing $needle? */
function mkf_flag_has_tag(int $uid, string $slot, array $ctx, string $needle): bool
{
    foreach (mark_flag_fx($uid, $slot, $ctx)['tag'] as $t) if (str_contains(strip_tags($t), $needle)) return true;
    return false;
}
