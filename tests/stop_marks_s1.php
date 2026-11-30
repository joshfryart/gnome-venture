<?php
// Lasting marks, plan s1 (claude/perk-plans/s1-numbers-and-partials.md): since 2.9.89 (claude/perk-rounding-decision.md) a number perk that fires
// gives at least 1 unit, on awards and shown numbers alike, and the old rounding carry is ignored; the partial perks do what their text says: F03 acts at stops, F09 rest vs trail rest vs eating, F11 coast walks that end at a
// stop, F14 chats, F20 the road to a lair, A1 after free walks. Run by stop_marks_s1.sh on a walk.sh install: php tests/stop_marks_s1.php GAME
$_SERVER['SCRIPT_NAME'] = '/index.php';
require $argv[1] . '/includes/bootstrap.php';
require_once APP_ROOT . '/includes/stops.php';
require_once APP_ROOT . '/includes/adventure.php';
require_once APP_ROOT . '/includes/health.php';
require_once APP_ROOT . '/includes/gathering.php';
require_once APP_ROOT . '/includes/player_perks.php';
$fails = 0;
function ok(string $what, bool $cond, string $extra = ''): void { global $fails; echo ($cond ? 'ok   ' : 'FAIL ') . $what . ($cond ? '' : "  ($extra)") . "\n"; if (!$cond) $fails++; }
function setg(string $k, string $v): void { set_setting($k, $v); setting('__reload__'); }
$uid = (int)q_val("SELECT id FROM users WHERE username = 'sprout'");
ok('player sprout exists', $uid > 0);
$u = fn() => q_one('SELECT * FROM users WHERE id = ?', [$uid]);
$GLOBALS['CURRENT_USER'] = $u();   // the gnome's own clock reads the current user
$cat = mark_catalogue();
$fake = 900000;
$latch = function (string $key) use ($uid, $cat, &$fake): void {
    $p = $cat[$key] ?? null;
    if (!$p) { ok("catalogue has $key", false); return; }
    db_insert('stop_marks', ['user_id' => $uid, 'location_id' => $p['loc_id'] ?: ++$fake, 'bar' => $p['bar'], 'perk_key' => $key, 'filled_on' => gclock_my_date(), 'latched_at' => now(), 'kept' => 0]);
    mark_held($uid, true);
};
$reset = function () use ($uid): void {
    foreach (['stop_marks', 'stop_mark_use', 'player_perks'] as $t) q("DELETE FROM $t WHERE user_id = ?", [$uid]);
    q("DELETE FROM stop_prog WHERE user_id = ? AND location_id = 0 AND k LIKE 'carry:%'", [$uid]);
    mark_held($uid, true);
    player_perks_active($uid, true);
};
$carryRows = fn() => (int)q_val("SELECT COUNT(*) FROM stop_prog WHERE user_id = ? AND location_id = 0 AND k LIKE 'carry:%'", [$uid]);
$loc = fn(string $name) => (int)q_val('SELECT id FROM locations WHERE name = ?', [$name]);
$naTown = (int)q_val("SELECT id FROM locations WHERE slug = 'market-na'");
q("DELETE FROM expeditions WHERE user_id = ? AND status = 'active'", [$uid]);
q('UPDATE users SET location_id = ?, coins = 100000, energy = 50 WHERE id = ?', [$naTown, $uid]);
setg('stop_marks_open', '0');
$reset();

echo "== 1. rounding: a 5% XP mark on a 2 XP award gives +1 every time (at least 1)\n";
$xpRun = function () use ($uid): array {
    $d = [];
    for ($i = 0; $i < 50; $i++) { $b = (int)q_val('SELECT xp FROM users WHERE id = ?', [$uid]); add_xp($uid, 2, 'test'); $d[] = (int)q_val('SELECT xp FROM users WHERE id = ?', [$uid]) - $b; }
    return $d;
};
$reset(); $latch('up_with_the_lark');
setg('stop_marks_open', '0'); $off = $xpRun();
ok('off: no carry row is written', $carryRows() === 0);
setg('stop_marks_open', '1'); $on = $xpRun();
$diff = array_map(fn($a, $b) => $a - $b, $on, $off);
ok('on: +1 XP on each of 50 awards of 2 (' . array_sum($diff) . ')', array_sum($diff) === 50 && min($diff) === 1, json_encode($diff));
ok('on: no carry row is written', $carryRows() === 0);
q("INSERT INTO stop_prog (user_id, location_id, k, n, data, updated_at) VALUES (?, 0, 'carry:F03', 99, NULL, ?)", [$uid, now()]);   // a carry left by 2.9.84-2.9.88
$b = (int)q_val('SELECT xp FROM users WHERE id = ?', [$uid]); add_xp($uid, 2, 'test'); $d = (int)q_val('SELECT xp FROM users WHERE id = ?', [$uid]) - $b;
ok("an old carry row is ignored: +1 on a 2 XP award, the row is left as it was ($d)", $d === $off[0] + 1
    && (int)q_val("SELECT n FROM stop_prog WHERE user_id = ? AND location_id = 0 AND k = 'carry:F03'", [$uid]) === 99);
$b = (int)q_val('SELECT xp FROM users WHERE id = ?', [$uid]); add_xp($uid, 0, 'test'); $d = (int)q_val('SELECT xp FROM users WHERE id = ?', [$uid]) - $b;
ok("an award of 0 stays 0 ($d)", $d === 0);
setg('stop_marks_open', '0');

echo "== 2. mark_more_kept is mark_more now (no carry)\n";
$reset(); $latch('up_with_the_lark'); $latch('dry_woodpile');
setg('stop_marks_open', '1');
ok('xp 50 at 1%: 1 (at least 1)', mark_more_kept($uid, 'xp', 50, 1) === 1);
ok('heal 50 at 2%: 1', mark_more_kept($uid, 'heal', 50, 2) === 1);
ok('xp 50 at 1% again: 1', mark_more_kept($uid, 'xp', 50, 1) === 1);
ok('xp 0 at 5%: 0', mark_more_kept($uid, 'xp', 0, 5) === 0);
ok('no carry rows', $carryRows() === 0);
ok('two perks of 1% and 2% stack to 3% first: 1 on 10, not 2', mark_more(10, 1 + 2) === 1);
setg('stop_marks_open', '0');
ok('off: mark_more_kept is 0 and writes nothing', mark_more_kept($uid, 'xp', 500, 5) === 0);

echo "== 3. shown numbers: at least 1 less when it fires (a 1% discount on 5 coins saves 1), never under 1 coin\n";
[$off, $on, $off1, $on1] = (function () use ($reset, $latch, $u) {
    $reset(); $latch('porters_crate');
    setg('stop_marks_open', '0'); $off = shop_price($u(), 5, 0); $off1 = shop_price($u(), 1, 0);
    setg('stop_marks_open', '1'); $on = shop_price($u(), 5, 0); $on1 = shop_price($u(), 1, 0);
    setg('stop_marks_open', '0'); return [$off, $on, $off1, $on1];
})();
ok("shop price 5: $off -> $on", $off === 5 && $on === 4, "$off $on");
ok("shop price 1: $off1 -> $on1 (never under 1 coin)", $off1 === 1 && $on1 === 1, "$off1 $on1");

echo "== 4. F03: acts at stops only\n";
$k = 'fiddle_in_the_corner';   // Mistmoor's forest and coast zones (its own stop, Larkden, is grassland)
$forestVillages = array_column(q("SELECT l.id FROM locations l JOIN regions r ON r.id = l.region_id WHERE r.code = 'NWE' AND l.kind = 'village' AND l.landscape = 'forest' ORDER BY l.id LIMIT 2")->fetchAll(), 'id');
$v = (int)$forestVillages[0];
$other = (int)$forestVillages[1];
$xpAt = function (?array $act) use ($uid): int {
    mark_act_ctx(null, true);
    if ($act !== null) mark_act_ctx($act);
    $b = (int)q_val('SELECT xp FROM users WHERE id = ?', [$uid]); add_xp($uid, 100, 'test');
    mark_act_ctx(null, true);
    return (int)q_val('SELECT xp FROM users WHERE id = ?', [$uid]) - $b;
};
$reset(); $latch($k);
q('UPDATE users SET location_id = ? WHERE id = ?', [$v, $uid]);
setg('stop_marks_open', '0'); $base = $xpAt(null);
setg('stop_marks_open', '1');
ok('during an act at the stop: +2', $xpAt(mark_ctx_loc($v) + ['kind' => 'check']) - $base === 2);
ok('outside an act: +0', $xpAt(null) - $base === 0);
ok('an act at another stop: +0', $xpAt(mark_ctx_loc($other) + ['kind' => 'check']) - $base === 0);
setg('stop_marks_open', '0');
q('UPDATE users SET location_id = ? WHERE id = ?', [$naTown, $uid]);

echo "== 5. F09 windbreak_of_stacked_slate: trail rests on mountain walks from Stoneden at night\n";
$reset(); $latch('windbreak_of_stacked_slate'); setg('stop_marks_open', '1');
$st = (int)$cat['windbreak_of_stacked_slate']['loc_id'];
$trail = fn(string $dp) => mark_fx($uid, 'heal', mark_ctx_walk($st, $naTown) + ['group' => 'trail', 'heal' => 'trail', 'dp' => $dp]);
ok('a trail rest from Stoneden at night: 3', $trail('night') === 3);
ok('at dawn: 0', $trail('dawn') === 0);
ok('a rest act at Stoneden at night: 0', mark_fx($uid, 'heal', mark_ctx_loc($st) + ['kind' => 'rest', 'heal' => 'rest', 'dp' => 'night']) === 0);
setg('stop_marks_open', '0');

echo "== 6. F09 quiet_as_low_tide: rest acts at Turtleburrow at dawn\n";
$reset(); $latch('quiet_as_low_tide'); setg('stop_marks_open', '1');
$tb = (int)$cat['quiet_as_low_tide']['loc_id'];
ok('a rest act at dawn: 3', mark_fx($uid, 'heal', mark_ctx_loc($tb) + ['kind' => 'rest', 'heal' => 'rest', 'dp' => 'dawn']) === 3);
ok('a trail rest from it at dawn: 0', mark_fx($uid, 'heal', mark_ctx_walk($tb, $naTown) + ['group' => 'trail', 'heal' => 'trail', 'dp' => 'dawn']) === 0);
ok('eating there at dawn: 0', mark_fx($uid, 'heal', mark_ctx_loc($tb) + ['heal' => 'eat', 'dp' => 'dawn']) === 0);
setg('stop_marks_open', '0');

echo "== 7. F09 region rest row (trimmed_wicks): rest act and trail rest, not eating\n";
$reset(); $latch('trimmed_wicks'); setg('stop_marks_open', '1');
$lk = $v;   // a forest village of the region
$nwe = $other;
ok('rest act: 2', mark_fx($uid, 'heal', mark_ctx_loc($lk) + ['kind' => 'rest', 'heal' => 'rest']) === 2);
ok('trail rest from it: 2', $nwe > 0 && mark_fx($uid, 'heal', mark_ctx_walk($lk, $nwe) + ['group' => 'trail', 'heal' => 'trail']) === 2);
ok('eating: 0', mark_fx($uid, 'heal', mark_ctx_loc($lk) + ['heal' => 'eat']) === 0);
setg('stop_marks_open', '0');

echo "== 8. F11 shrimp_paste_jar: gathering on a coast walk that ends at Sandpiperglen\n";
$reset(); $latch('shrimp_paste_jar');
$sp = (int)$cat['shrimp_paste_jar']['loc_id'];
$route = q_one("SELECT * FROM routes WHERE kind = 'road' AND (a_id = ? OR b_id = ?) LIMIT 1", [$sp, $sp]);
$from = (int)$route['a_id'] === $sp ? (int)$route['b_id'] : (int)$route['a_id'];
$walk = function (int $to) use ($uid, $from, $route): int {
    return db_insert('expeditions', ['user_id' => $uid, 'from_id' => $from, 'to_id' => $to, 'route_id' => $route['id'], 'steps_total' => 3, 'step' => 1, 'hp' => 10, 'max_hp' => 10,
        'log' => '[]', 'status' => 'active', 'started_at' => now(), 'arrive_at' => now()]);
};
q('UPDATE users SET location_id = ? WHERE id = ?', [$from, $uid]);
setg('stop_marks_open', '1');
$gather = fn() => mark_fx($uid, 'gather', mark_ctx_gather($uid, 'coast'));
ok('no walk: 0', $gather() === 0);
$ex = $walk($sp);
ok('a walk ending at Sandpiperglen: 3', $gather() === 3);
q('DELETE FROM expeditions WHERE id = ?', [$ex]);
ok('after the walk: 0', $gather() === 0);
$ex = $walk($naTown);
ok('a walk ending elsewhere: 0', $gather() === 0);
q('DELETE FROM expeditions WHERE id = ?', [$ex]);
setg('stop_marks_open', '0');
q('UPDATE users SET location_id = ? WHERE id = ?', [$naTown, $uid]);

echo "== 9. F14 dice_on_a_saddle_blanket: chats at night, not gifts\n";
$reset(); $latch('dice_on_a_saddle_blanket'); setg('stop_marks_open', '1');
$pp = (int)$cat['dice_on_a_saddle_blanket']['loc_id'];
ok('a chat at night: 3', mark_fx($uid, 'friend', mark_ctx_loc($pp) + ['dp' => 'night', 'kind' => 'chat']) === 3);
ok('a gift at night: 0', mark_fx($uid, 'friend', mark_ctx_loc($pp) + ['dp' => 'night', 'kind' => 'gift']) === 0);
ok('a chat by day: 0', mark_fx($uid, 'friend', mark_ctx_loc($pp) + ['dp' => 'day', 'kind' => 'chat']) === 0);
setg('stop_marks_open', '0');

echo "== 10. F20 wolf_watch_rail: the road to the lair only\n";
$reset(); $latch('wolf_watch_rail'); setg('stop_marks_open', '1');
$tg = (int)$cat['wolf_watch_rail']['loc_id'];
$lair = $loc('Lair of the Grey Wolf King');
$vill = (int)q_val("SELECT CASE WHEN r.a_id = ? THEN r.b_id ELSE r.a_id END FROM routes r JOIN locations l ON l.id = (CASE WHEN r.a_id = ? THEN r.b_id ELSE r.a_id END) WHERE r.kind = 'road' AND (r.a_id = ? OR r.b_id = ?) AND l.kind = 'village' LIMIT 1", [$tg, $tg, $tg, $tg]);
ok('Tussockgate to the lair: 1', $lair > 0 && mark_fx($uid, 'hp', mark_ctx_walk($tg, $lair)) === 1);
ok('Tussockgate to its road village: 0', $vill > 0 && mark_fx($uid, 'hp', mark_ctx_walk($tg, $vill)) === 0);
ok('the lair back to Tussockgate: 0', mark_fx($uid, 'hp', mark_ctx_walk($lair, $tg)) === 0);
setg('stop_marks_open', '0');

echo "== 11. A1: the first walk from the stop is not spent on a walk that is already free\n";
$a1 = ''; $road = null;
foreach ($cat as $key => $p) if ($p['family'] === 'A1' && in_array('first_walk_from_to_the_stop', $p['scope']['trig'] ?? [], true) && empty($p['scope']['region']) && empty($p['scope']['land']) && !isset($p['scope']['to']) && $p['loc_id'] > 0
    && ($road = q_one("SELECT * FROM routes WHERE kind = 'road' AND (a_id = ? OR b_id = ?) AND steps < 6 ORDER BY steps LIMIT 1", [$p['loc_id'], $p['loc_id']]))) { $a1 = $key; break; }
ok('an A1 first-walk perk with a short road from its stop exists', $a1 !== '' && (bool)$road);
$stop = (int)($cat[$a1]['loc_id'] ?? 0);
foreach (q('SELECT ui.item_id FROM user_items ui JOIN items i ON i.id = ui.item_id WHERE ui.user_id = ? AND i.effects LIKE ?', [$uid, '%"tool":"staff"%'])->fetchAll(PDO::FETCH_COLUMN) as $iid) q('DELETE FROM user_items WHERE user_id = ? AND item_id = ?', [$uid, $iid]);
tool_cache_reset();
setg('gnav_enter_energy', '1');
$reset(); $latch($a1); setg('stop_marks_open', '1');
$used = fn() => (int)q_val('SELECT COUNT(*) FROM stop_mark_use WHERE user_id = ? AND perk_key = ?', [$uid, $a1]);
$start = function (int $quick) use ($uid, $stop, $road): array {
    q("DELETE FROM expeditions WHERE user_id = ? AND status = 'active'", [$uid]);
    q('UPDATE users SET location_id = ?, energy = 50, ev_quickwalk = ? WHERE id = ?', [$stop, $quick, $uid]);
    return start_expedition(q_one('SELECT * FROM users WHERE id = ?', [$uid]), (int)$road['id']);
};
[$okw, $msg] = $start(1);
$en = (int)q_val('SELECT energy FROM users WHERE id = ?', [$uid]);
ok("a fireflies walk (already free): 50 energy, the charge is kept ($en)", $okw && $en === 50 && $used() === 0 && !str_contains($msg, 'energy less'), $msg);
[$okw, $msg] = $start(0);
$en = (int)q_val('SELECT energy FROM users WHERE id = ?', [$uid]);
ok("a walk that costs 1: 50 energy, the charge is spent ($en)", $okw && $en === 50 && $used() === 1 && str_contains($msg, 'energy less') && !str_contains($msg, 'staff'), $msg);
q("DELETE FROM expeditions WHERE user_id = ? AND status = 'active'", [$uid]);
setg('stop_marks_open', '0');
q('UPDATE users SET location_id = ?, ev_quickwalk = 0 WHERE id = ?', [$naTown, $uid]);

echo "== 12. marks off: nothing moves and no carry is written\n";
$reset();
q("DELETE FROM stop_prog WHERE user_id = ? AND location_id = 0 AND k LIKE 'carry:%'", [$uid]);
ok('off: mark_more_kept 0', mark_more_kept($uid, 'xp', 1000, 5) === 0 && mark_more_kept($uid, 'heal', 1000, 5) === 0);
ok('off: no carry rows', $carryRows() === 0);

$reset();
q('UPDATE users SET location_id = ? WHERE id = ?', [$naTown, $uid]);
echo $fails ? "$fails FAILED\n" : "all ok\n";
exit($fails ? 1 : 0);
