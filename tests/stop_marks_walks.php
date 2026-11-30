<?php
// Lasting marks, plan s3 (claude/perk-plans/s3-walk-time.md): F05 walk time cuts the GAME minutes of a tile walk (start_expedition, toll answer),
// the planner shows them, "both ways" scopes name both stops by slug, the first find of a walk gives the salt, pebble_in_the_boot rolls once per
// finished walk (seeded by the walk id). Run by stop_marks_walks.sh on a walk.sh install: php tests/stop_marks_walks.php GAME
$_SERVER['SCRIPT_NAME'] = '/index.php';
require $argv[1] . '/includes/bootstrap.php';
require_once APP_ROOT . '/includes/stops.php';
require_once APP_ROOT . '/includes/adventure.php';
require_once APP_ROOT . '/includes/road_kinds.php';
require_once APP_ROOT . '/includes/trail_tiles.php';
require_once APP_ROOT . '/includes/destination.php';
$fails = 0;
function ok(string $what, bool $cond, string $extra = ''): void { global $fails; echo ($cond ? 'ok   ' : 'FAIL ') . $what . ($cond ? '' : "  ($extra)") . "\n"; if (!$cond) $fails++; }
function setg(string $k, string $v): void { set_setting($k, $v); setting('__reload__'); }
$uid = (int)q_val("SELECT id FROM users WHERE username = 'sprout'");
ok('player sprout exists', $uid > 0);
$u = fn() => q_one('SELECT * FROM users WHERE id = ?', [$uid]);
$GLOBALS['CURRENT_USER'] = $u();
$sleep = function () use ($uid): void { q('UPDATE users SET game_day = game_day + 1 WHERE id = ?', [$uid]); };
$cat = mark_catalogue();
$fake = 900000;
$latch = function (string $key) use ($uid, $cat, &$fake): void {
    $p = $cat[$key] ?? null;
    if (!$p) { ok("catalogue has $key", false); return; }
    db_insert('stop_marks', ['user_id' => $uid, 'location_id' => $p['loc_id'] ?: ++$fake, 'bar' => $p['bar'], 'perk_key' => $key, 'filled_on' => gclock_my_date(), 'latched_at' => now(), 'kept' => 0]);
    mark_held($uid, true);
};
$reset = function () use ($uid): void {
    foreach (['stop_marks', 'stop_mark_use'] as $t) q("DELETE FROM $t WHERE user_id = ?", [$uid]);
    q("DELETE FROM stop_prog WHERE user_id = ? AND location_id = 0 AND k LIKE 'carry:%'", [$uid]);
    mark_held($uid, true);
};
$qty = fn(string $slug) => (int)q_val('SELECT COALESCE(SUM(ui.qty), 0) FROM user_items ui JOIN items i ON i.id = ui.item_id WHERE ui.user_id = ? AND i.slug = ?', [$uid, $slug]);
$byName = fn(string $n) => (int)q_val('SELECT id FROM locations WHERE name = ?', [$n]);
$naTown = (int)q_val("SELECT id FROM locations WHERE slug = 'market-na'");
$minute = fn() => (int)q_val('SELECT game_minute FROM users WHERE id = ?', [$uid]);
setg('stop_marks_open', '1'); setg('game_clock_on', '1'); setg('gnav_on', '1'); setg('gnav_tiles', '1'); setg('time_travel', '100');
ok('tile walks and the game clock are on', trail_on() && gclock_on());
/** A plain road (no road kind) from $from: its row, or null. */
$plain = function (int $from, ?int $secs = null) use ($naTown): ?array {
    foreach (q("SELECT * FROM routes WHERE kind = 'road' AND (a_id = ? OR b_id = ?) ORDER BY id", [$from, $from])->fetchAll() as $r) {
        if (rk_of((int)$r['id']) === null && ($secs === null || trail_sections($r) === $secs)) return $r;
    }
    return null;
};
/** Start a walk from $from along $route with fresh state: game minutes spent (null = refused). */
$walk = function (int $from, array $route, int $startMin = 600) use ($uid, $u): ?int {
    q("DELETE FROM expeditions WHERE user_id = ?", [$uid]);
    q('UPDATE users SET location_id = ?, energy = 50, game_minute = ?, carry_minutes = 0 WHERE id = ?', [$from, $startMin, $uid]);
    unset($GLOBALS['gclock_ledger']);
    $GLOBALS['CURRENT_USER'] = $u();
    [$ok] = start_expedition($u(), (int)$route['id']);
    return $ok ? (int)q_val('SELECT game_minute FROM users WHERE id = ?', [$uid]) - $startMin : null;
};
$route = $plain($naTown, 3);
ok('a plain 3-section road from the Maplewold Market', $route !== null);
if ($route) {
$secs = trail_sections($route);
$to = (int)$route['a_id'] === $naTown ? (int)$route['b_id'] : (int)$route['a_id'];
$ids = ['from' => $naTown, 'to' => $to, 'route' => (int)$route['id']];

echo "== 1. a walk costs game minutes; Border Lamp (1%) takes 3 off a 300-minute walk\n";
$reset(); $latch('border_lamp');
setg('stop_marks_open', '0');
ok('marks off: 300', $walk($naTown, $route) === 300);
setg('stop_marks_open', '1'); mark_held($uid, true);
$on = $walk($naTown, $route);
ok('marks on, Border Lamp: 297', $on === 297, (string)$on);

echo "== 2. the cap: all 23 F05 perks never cut more than 10%\n";
$reset();
foreach ($cat as $k => $p) if ($p['family'] === 'F05') $latch($k);
$pct = walk_mark_pct($u(), $naTown, $to, (int)$route['id']);
$spent = $walk($naTown, $route);
ok("every F05 perk latched: $pct% at most 10, spent matches", $pct <= 10 && $spent === 300 - mark_more(300, $pct), "$pct $spent");

echo "== 3. floor and no-ops\n";
$reset(); $latch('border_lamp');
setg('time_travel', '1');
ok('time_travel 1: 3 minutes stay 3', $walk($naTown, $route) === $secs);
setg('time_travel', '0');
ok('time_travel 0: 0', $walk($naTown, $route) === 0);
setg('time_travel', '100'); setg('game_clock_on', '0');
ok('game clock off: 0 spent', $walk($naTown, $route) === 0);
setg('game_clock_on', '1');

echo "== 4. a slow road: the extra minutes are cut too\n";
$slow = null;
foreach (q('SELECT r.* FROM routes r WHERE r.a_id = ? OR r.b_id = ? ORDER BY r.id', [$naTown, $naTown])->fetchAll() as $r) {
    $k = rk_of((int)$r['id'])['kind'] ?? '';
    if (in_array($k, ['overgrown', 'flooded', 'hazard'], true)) { $slow = $r; break; }
}
if ($slow) {
    $reset(); $latch('border_lamp');
    $base = (100 + rk_start_costs($u(), $slow)[0]) * trail_sections($slow);
    $sp = $walk($naTown, $slow);
    ok('slow road: spent is the base less 1%, at least 1 minute', $sp !== null && $sp === max(trail_sections($slow), $base - mark_more($base, 1)) && $sp >= trail_sections($slow), "$sp $base");
} else echo "   (no slow road from the Maplewold Market in this world: skipped)\n";

echo "== 5. toll answers\n";
$reset(); $latch('border_lamp');
q('UPDATE users SET coins = 1000, game_minute = 600 WHERE id = ?', [$uid]); unset($GLOBALS['gclock_ledger']);
rk_toll_apply($u(), false, 3, $ids);
ok('old road: 297', $minute() === 897, (string)($minute() - 600));
$reset(); $latch('border_lamp');
q('UPDATE users SET coins = 1000, game_minute = 600 WHERE id = ?', [$uid]); unset($GLOBALS['gclock_ledger']);
rk_toll_apply($u(), true, 3, $ids);
ok('paid: 15 less at least 1 minute = 14 (2.9.89: no carry)', $minute() === 614, (string)($minute() - 600));
q('UPDATE users SET coins = 1000, game_minute = 600 WHERE id = ?', [$uid]); unset($GLOBALS['gclock_ledger']);
$reset(); $latch('border_lamp');
for ($i = 0; $i < 7; $i++) { unset($GLOBALS['gclock_ledger']); rk_toll_apply($u(), true, 3, $ids); }
ok('7 paid tolls: 7 x 14 = 98 (at least 1 minute less each)', $minute() - 600 === 98, (string)($minute() - 600));
setg('stop_marks_open', '0');
q('UPDATE users SET game_minute = 600 WHERE id = ?', [$uid]); unset($GLOBALS['gclock_ledger']);
rk_toll_apply($u(), false, 3, $ids);
ok('marks off: the old road 300', $minute() === 900);
q('UPDATE users SET game_minute = 600 WHERE id = ?', [$uid]); unset($GLOBALS['gclock_ledger']);
rk_toll_apply($u(), true, 3, $ids);
ok('marks off: paid 15', $minute() === 615);
setg('stop_marks_open', '1');

echo "== 6. the planner shows what the walk will charge\n";
$reset(); $latch('border_lamp');
q('UPDATE users SET location_id = ?, game_minute = 600 WHERE id = ?', [$naTown, $uid]); $GLOBALS['CURRENT_USER'] = $u();
$plan = dest_plan($u(), $to);
ok('dest_plan: the leg shows 297 game minutes', $plan && ($plan['stops'][0]['game_minutes'] ?? null) === 297 && count($plan['stops']) === 1, json_encode($plan['stops'][0]['game_minutes'] ?? null));
$panel = dest_panel($u(), $to);
ok('dest_panel shows nice_time(297 min)', str_contains($panel, nice_time(297 * 60)));
ok('...and the next walk spends 297', $walk($naTown, $route) === 297);
setg('stop_marks_open', '0');
$plan0 = dest_plan($u(), $to);
ok('marks off: the planner has no game minutes', ($plan0['stops'][0]['game_minutes'] ?? null) === null);
setg('stop_marks_open', '1');

echo "== 7. late in the day\n";
$reset(); $latch('border_lamp');
ok('game minute 1310: still 297', $walk($naTown, $route, 1310) === 297);
}

echo "== 8. both ways: the two stops by slug\n";
$tide = $byName('Tidecombe'); $pop = $byName('Poppywell'); $shell = $byName('Shellnook'); $turtle = $byName('Turtleburrow');
if ($tide && $pop && isset($cat['tarred_flat_bottom'])) {
    $reset(); $latch('tarred_flat_bottom');
    $other = (int)q_val("SELECT id FROM locations WHERE kind = 'village' AND id NOT IN (?, ?) AND region_id = (SELECT region_id FROM locations WHERE id = ?) LIMIT 1", [$tide, $pop, $tide]);
    $pc = fn(int $a, int $b) => mark_pct($uid, 'walk', mark_ctx_walk($a, $b));
    ok('tarred_flat_bottom: Poppywell -> Tidecombe 3', $pc($pop, $tide) === 3, (string)$pc($pop, $tide));
    ok('tarred_flat_bottom: Tidecombe -> Poppywell 3', $pc($tide, $pop) === 3);
    ok('tarred_flat_bottom: Poppywell -> another place 0', $pc($pop, $other) === 0);
} else echo "   (Tidecombe / Poppywell not in this world: skipped)\n";
if ($shell && $turtle && isset($cat['outrigger_lashed_tight'])) {
    $reset(); $latch('outrigger_lashed_tight');
    $mt = (int)q_val("SELECT id FROM locations WHERE kind = 'market' AND region_id = (SELECT region_id FROM locations WHERE id = ?) LIMIT 1", [$shell]) ?: (int)q_val("SELECT id FROM locations WHERE kind = 'village' AND id NOT IN (?, ?) AND region_id = (SELECT region_id FROM locations WHERE id = ?) LIMIT 1", [$shell, $turtle, $shell]);
    $pw = fn(int $a, int $b, string $we) => mark_pct($uid, 'walk', mark_ctx_walk($a, $b) + ['we' => $we]);
    ok('outrigger_lashed_tight in wind: Turtleburrow -> Shellnook 3', $pw($turtle, $shell, 'wind') === 3);
    ok('...Shellnook -> Turtleburrow 3 in a storm', $pw($shell, $turtle, 'storm') === 3);
    ok('...Shellnook -> a third place 0', $pw($shell, $mt, 'wind') === 0);
    ok('...in sun 0', $pw($shell, $turtle, 'sun') === 0);
} else echo "   (Shellnook / Turtleburrow not in this world: skipped)\n";

echo "== 9. salt_crusted_catch: with the first find of a walk from Salthollow\n";
$salt = $byName('Salthollow');
if ($salt && isset($cat['salt_crusted_catch'])) {
    $reset(); $latch('salt_crusted_catch');
    $W = 'first_walk_from_to_the_stop';
    ok('nothing at the start of the walk', mark_charges_ready($uid, $W, mark_ctx_walk($salt, $naTown)) === []);
    q("DELETE FROM expeditions WHERE user_id = ?", [$uid]);
    $r = q_one('SELECT * FROM routes WHERE a_id = ? OR b_id = ? LIMIT 1', [$salt, $salt]);
    $ne = (int)$r['a_id'] === $salt ? (int)$r['b_id'] : (int)$r['a_id'];
    $eid = db_insert('expeditions', ['user_id' => $uid, 'kind' => 'walk', 'level' => 1, 'from_id' => $salt, 'to_id' => $ne, 'route_id' => (int)$r['id'], 'steps_total' => 3, 'step' => 0, 'hp' => 10, 'max_hp' => 10, 'log' => '[]', 'started_at' => now(), 'arrive_at' => now(), 'status' => 'active']);
    $scene = ['land' => 'mountain', 'level' => 1, 'region_id' => 0];
    $s0 = $qty('sea-salt'); $txt = '';
    for ($i = 0; $i < 6; $i++) $txt .= give_find($u(), $scene);
    ok('the first finds of the walk: +1 sea salt, once', $qty('sea-salt') === $s0 + 1, (string)($qty('sea-salt') - $s0));
    ok('...and a line says so', substr_count($txt, '🏅') === 1);
    $sleep();
    q('UPDATE expeditions SET from_id = ?, to_id = ? WHERE id = ?', [$ne, $salt, $eid]);
    $s1 = $qty('sea-salt');
    for ($i = 0; $i < 6; $i++) give_find($u(), $scene);
    ok('a walk TO Salthollow: no salt', $qty('sea-salt') === $s1);
    q("DELETE FROM expeditions WHERE user_id = ?", [$uid]);
} else echo "   (Salthollow not in this world: skipped)\n";

echo "== 10. pebble_in_the_boot: once per finished walk, seeded by the walk id\n";
$reset(); $latch('pebble_in_the_boot');
$ids2 = [];
for ($i = 1; $i <= 400 && count($ids2) < 2; $i++) {
    $hit = hollow_unit('roadcoin|' . $uid . '|' . $i . '|pebble_in_the_boot') < 0.05;
    if ($hit && !isset($ids2['hit'])) $ids2['hit'] = $i;
    if (!$hit && !isset($ids2['miss'])) $ids2['miss'] = $i;
}
$exp = fn(int $id) => ['id' => $id, 'kind' => 'walk', 'from_id' => $naTown, 'to_id' => $naTown, 'route_id' => 0];
$c0 = (int)q_val('SELECT coins FROM users WHERE id = ?', [$uid]);
ok('a missing id: no coin', mark_walk_coin($uid, $exp($ids2['miss'])) === '');
$ln = mark_walk_coin($uid, $exp($ids2['hit']));
ok('a hitting id: a line and +1 coin', $ln !== '' && (int)q_val('SELECT coins FROM users WHERE id = ?', [$uid]) === $c0 + 1, $ln);
$reset(); $latch('pebble_in_the_boot');
$a = []; for ($i = 0; $i < 50; $i++) $a[] = hollow_unit('roadcoin|' . $uid . '|' . $ids2['hit'] . '|pebble_in_the_boot') < 0.05;
ok('the same walk id always gives the same roll', count(array_unique($a)) === 1);
setg('stop_marks_open', '0');
ok('marks off: nothing', mark_walk_coin($uid, $exp($ids2['hit'])) === '');
setg('stop_marks_open', '1');

echo "== 11. every F05 perk fits at least one walk of the world\n";
$walks = [];
foreach (q('SELECT id, a_id, b_id FROM routes')->fetchAll() as $r) { $walks[] = [(int)$r['a_id'], (int)$r['b_id'], (int)$r['id']]; $walks[] = [(int)$r['b_id'], (int)$r['a_id'], (int)$r['id']]; }
$bad = [];
foreach ($cat as $k => $p) {
    if ($p['family'] !== 'F05') continue;
    $extra = [];
    foreach (['we', 'dp', 'se'] as $kk) if (!empty($p['scope'][$kk])) $extra[$kk] = $p['scope'][$kk][0];
    $fit = false;
    foreach ($walks as [$a, $b, $rid]) { if (mark_scope_fits($p, mark_ctx_walk($a, $b, $rid) + $extra)) { $fit = true; break; } }
    if (!$fit) $bad[] = $k;
}
ok('no F05 perk is unreachable', $bad === [], implode(', ', $bad));

setg('stop_marks_open', '0');
echo $fails ? "$fails FAILED\n" : "all ok\n";
exit($fails ? 1 : 0);
