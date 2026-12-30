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
    $h = (string)curl_exec($c); unset($c); return $h;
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

echo "== 2. registry: every flag has a slot and a renderer; the kept ones are in the catalogue\n";
$miss = [];
$KEEP = array_values(array_filter($ALL, fn($k) => isset($cat[$k])));
foreach ($ALL as $k) {
    $row = MARK_FLAG_FX_B[$k];
    if (($cat[$k]['class'] ?? 'F') !== 'F' || (!in_array($row[0], ['own'], true) && !function_exists($row[1])) || isset(MARK_FLAG_FX[$k])) $miss[] = $k;
}
sort($KEEP);
ok('9 flags of the five regions', $KEEP === ['answered_beacon', 'cartographers_corrections', 'counted_from_the_top', 'counts_the_shadows', 'five_roads_worth_of_gossip', 'reads_the_weave', 'sized_up_the_condor', 'the_waterfall_carries_a_tune', 'three_roads_and_a_long_way'] && !$miss, json_encode([$miss, $KEEP]));
ok('MARK_FLAG_PAGES: world.php has the route menu, town.php the passport', in_array('route_menu', MARK_FLAG_PAGES['world.php'], true) && in_array('passport', MARK_FLAG_PAGES['town.php'], true) && in_array('kitchen_recipes_tea', MARK_FLAG_PAGES['inventory.php'], true));

echo "== 3. lasting marks off: nothing, no rows\n";
$reset(); foreach ($KEEP as $k) $latch($k);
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

echo "== 4. travel_quote is what travel_to charges\n";
$reset();
$other = (int)q_val('SELECT id FROM regions WHERE id <> ? ORDER BY id LIMIT 1 OFFSET 2', [(int)q_val('SELECT region_id FROM locations WHERE id = ?', [$start])]);
q('DELETE FROM region_visits WHERE user_id = ? AND region_id = ?', [$uid, $other]);
record_region_visit($uid, $other);
$moveTo($start);
q('UPDATE users SET home_village_id = NULL WHERE id = ?', [$uid]);
$uu = $u();
$qt = travel_quote($uu, $other);
ok('the quote has an energy and a cost', $qt['energy'] >= 0 && $qt['cost'] >= 0 && isset($qt['mkFt']));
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

echo "== 6. arrive() logs the road; a turn back does not\n";
$reset(); $latch('cartographers_corrections');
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
q("DELETE FROM expeditions WHERE user_id = ?", [$uid]);
$moveTo($start);

echo "== 7. the route chips: day part, level, land, boss, happening, weather\n";
$reset();
foreach (['counts_the_shadows', 'five_roads_worth_of_gossip', 'three_roads_and_a_long_way'] as $k) $latch($k);
q('UPDATE users SET game_minute = 1000 WHERE id = ?', [$uid]);
$ctx = ['u' => $u(), 'r' => $r0, 'from' => $start, 'cost' => 7];
$sec = max(1, function_exists('trail_sections') ? trail_sections($r0) : (int)$r0['steps']);
$travel = gclock_on() ? gclock_time_cost('travel') * $sec : (int)$r0['walk_min'];
$startMin = gclock_me()['minute'] ?? (hollow_hour() * 60 + (int)hollow_date('i'));
$dp = hollow_daypart(intdiv((int)$startMin + $travel, 60) % 24);
$cs = array_values(array_filter(mark_flag_fx($uid, 'route', $ctx)['tag'], fn($x) => str_contains($x, 'data-mkf="counts_the_shadows"')));
ok('counts_the_shadows: the computed day part', $cs && str_contains(strip_tags($cs[0]), 'arrive') && str_contains($cs[0], HOLLOW_DAYPARTS[$dp][0]), $dp . ' ' . json_encode($cs, JSON_UNESCAPED_UNICODE));
$tags = implode(' | ', array_map('strip_tags', mark_flag_fx($uid, 'route', $ctx)['tag']));
ok('three_roads: only when a happening is on there', (function () use ($uid, $ctx, $r0) { $hp = stop_now($r0['to'])['hp'] ?? ''; $t = mark_flag_fx($uid, 'route', $ctx)['tag']; $has = (bool)array_filter($t, fn($x) => str_contains($x, 'three_roads_and_a_long_way')); return stop_is_place($r0['to']) && $hp !== '' ? $has : !$has; })());
ok('five_roads: only at its own stop (Meadowmere)', !str_contains($tags, ' there') || (int)$cat['five_roads_worth_of_gossip']['loc_id'] === $start);
$ctxG = ['from' => (int)$cat['five_roads_worth_of_gossip']['loc_id']] + $ctx;
$wi = hollow_weather_info(gclock_my_weather(mark_region_code((int)($r0['to']['region_id'] ?? 0))), hollow_daypart());
ok('five_roads: the far end weather label when standing at Meadowmere', str_contains(json_encode(mark_flag_fx($uid, 'route', $ctxG)['tag'], JSON_UNESCAPED_UNICODE), (string)$wi['label'] . ' there'));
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
$reset(); $latch('reads_the_weave');
$IL = item_lookups();
$moveTo($start);
$node = player_node($u());
$seed = q("SELECT i.* FROM items i JOIN plants p ON p.seed_item_id = i.id JOIN plant_regions pr ON pr.plant_id = p.id WHERE i.category = 'seed' ORDER BY i.id LIMIT 1")->fetch();
give_item($uid, (int)$seed['id'], 2);
$si = q('SELECT i.*, ui.qty, ui.wear, ui.got_at FROM user_items ui JOIN items i ON i.id = ui.item_id WHERE ui.user_id = ? AND i.id = ?', [$uid, (int)$seed['id']])->fetch();
$fxs = mark_flag_fx($uid, 'satchel_item', ['u' => $u(), 'item' => $si, 'IL' => $IL, 'node' => $node, 'wear' => 0]);
ok('reads_the_weave: a seed names the region of its crop', (bool)array_filter($fxs['text'], fn($t) => str_contains($t, '🌍')), json_encode($fxs['text']));
$tl = q("SELECT * FROM items WHERE category = 'tool' ORDER BY id LIMIT 1")->fetch();
ok('reads_the_weave: a tool names none', !array_filter(mark_flag_fx($uid, 'satchel_item', ['u' => $u(), 'item' => $tl, 'IL' => $IL, 'node' => $node, 'wear' => 0])['text'], fn($t) => str_contains($t, '🌍')));
$hi = $get('inventory.php');
$nm = trim(str_replace('🌍', '', array_values(array_filter($fxs['text'], fn($t) => str_contains($t, '🌍')))[0] ?? ''));
$reset(); $hi0 = $get('inventory.php'); $latch('reads_the_weave');
ok("the satchel page: more tiles name a region with the perk than without ($nm)", $nm !== '' && substr_count($hi, e($nm)) > substr_count($hi0, e($nm)), substr_count($hi, e($nm)) . ' / ' . substr_count($hi0, e($nm)));

echo "== 9. the World map notes\n";
$reset();
foreach (['answered_beacon', 'counted_from_the_top'] as $k) $latch($k);
$nwe = (int)q_val("SELECT id FROM regions WHERE code = 'NWE'");
$na = (int)q_val("SELECT id FROM regions WHERE code = 'NA'");
$bea = mark_flag_fx($uid, 'world_map', ['u' => $u(), 'rid' => $nwe])['line'];
$names = array_map(fn($l) => (string)$l['name'], mkf_region_stops('NWE'));
ok('answered_beacon: a line with every stop of the region', $bea && $names && !array_diff($names, array_map(fn($n) => $n, array_filter($names, fn($n) => str_contains(implode('', $bea), htmlspecialchars($n, ENT_QUOTES))))), json_encode($names));
$naLines = implode('', mark_flag_fx($uid, 'world_map', ['u' => $u(), 'rid' => $na])['line']);
ok('counted_from_the_top: only on the Maplewold, per zone', str_contains($naLines, 'not found') || str_contains($naLines, 'all found'));
ok('counted_from_the_top: not on another region', !str_contains(implode('', mark_flag_fx($uid, 'world_map', ['u' => $u(), 'rid' => $nwe])['line']), 'data-mkf="counted_from_the_top"'));
// stop days (the row a visit writes)
$stopLoc = mkf_region_stops('NWE')[0] ?? null;
ok('stop_stamp twice the same day: one row, first = last', (function () use ($uid, $stopLoc) {
    q('DELETE FROM mark_stop_days WHERE user_id = ?', [$uid]); q('DELETE FROM stop_stamps WHERE user_id = ? AND location_id = ?', [$uid, (int)$stopLoc['id']]);
    $_SESSION = []; q('UPDATE users SET location_id = ? WHERE id = ?', [(int)$stopLoc['id'], $uid]);
    stop_stamp($uid, $stopLoc); stop_stamp($uid, $stopLoc);
    $rows = q('SELECT * FROM mark_stop_days WHERE user_id = ? AND location_id = ?', [$uid, (int)$stopLoc['id']])->fetchAll();
    return count($rows) === 1 && $rows[0]['first_day'] === $rows[0]['last_day'] && $rows[0]['last_day'] === gclock_my_date();
})());
mkf_cache_reset();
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

// 10-14 (friends' last chat, garden beds, recipes and tea, passport stamps, Songlines) tested flags of the nine closed regions only: tests/RETIRED.md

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
