<?php
// 2.9.90 rebuild the area, repair crates (claude/plan-rebuild-final.md sections 5, 7, 10): includes/repair_needs.php.
// Parser; hold at 33 / 66 / 99; bank with no cap; pay-in at least 1; lazy grandfather incl. 90+; free crates and the veteran start; home village
// tier 1; no gate at a haven or market town; double submit; a stale second request (CAS fails, items once); partial crate rolls back; pick mismatch;
// hand-in at 21:50 and while busy; a gift does not move the gate; decay under a paid gate; switch off pays the bank; every {a} {b} of 5.3 grows in a
// zone of its region; the card rows (crate row, aria text, next line, missing tool, one id). Run by repair_needs.sh: php tests/repair_needs.php GAME
$_SERVER['SCRIPT_NAME'] = '/here.php';
require $argv[1] . '/includes/bootstrap.php';
foreach (['adventure', 'stops', 'local', 'stop_marks', 'stop_folk', 'stop_art'] as $f) require_once APP_ROOT . '/includes/' . $f . '.php';
$fails = 0;
function ok(string $what, bool $cond, string $extra = ''): void { global $fails; echo ($cond ? 'ok   ' : 'FAIL ') . $what . ($cond ? '' : "  ($extra)") . "\n"; if (!$cond) $fails++; }
function setg(string $k, string $v): void { set_setting($k, $v); setting('__reload__'); }
$_SESSION = [];
// stop jobs (claude/plan-stop-jobs.md): the crate holds and the bank only exist at a village with stop_jobs_on 0 (with it on, a village's crate is the bring of
// its repair job: tests/stop_jobs.php). This suite keeps the cover of the hold / bank machinery, so it runs with the switch off.
foreach (['stop_marks_open' => '1', 'stop_art_states_open' => '1', 'repair_items_on' => '1', 'repair_free_gates' => '4', 'mark_decay' => '0', 'game_clock_on' => '1', 'stop_jobs_on' => '0'] as $k => $v) setg($k, $v);
ok('rb_load(repair_needs)', rb_load('repair_needs') && function_exists('repair_gate_filter'));
$uid = (int)q_val("SELECT id FROM users WHERE username = 'sprout'");
$U = fn() => q_one('SELECT * FROM users WHERE id = ?', [$uid]);
$GLOBALS['CURRENT_USER'] = $U();
$home0 = (int)$U()['home_village_id'];
$vil = function (string $code, int $skip = 0) use ($home0): array {
    $r = q("SELECT l.* FROM locations l JOIN regions g ON g.id = l.region_id WHERE g.code = ? AND l.kind = 'village' AND l.id <> ? ORDER BY l.id", [$code, $home0])->fetchAll();
    return $r[$skip];
};
$item = fn(string $slug) => (int)q_val('SELECT id FROM items WHERE slug = ?', [$slug]);
$qty = fn(string $slug) => (int)q_val('SELECT qty FROM user_items WHERE user_id = ? AND item_id = ?', [$uid, $item($slug)]);
$setq = function (string $slug, int $n) use ($uid, $item): void {
    q('DELETE FROM user_items WHERE user_id = ? AND item_id = ?', [$uid, $item($slug)]);
    if ($n > 0) give_item($uid, $item($slug), $n);
};
$bar = fn(array $l) => mark_bar_get($uid, (int)$l['id'], 'repairs');
$setbar = function (array $l, int $n, int $daysAgo = 0) use ($uid): void {
    $d = gclock_my_date();
    if ($daysAgo > 0) $d = date('Y-m-d', strtotime($d . ' -' . $daysAgo . ' days'));
    stop_prog_set($uid, (int)$l['id'], 'meter:repairs', $n, ['d' => $d, 'mk' => 1]);
};
$gate = fn(array $l) => repair_prog_n($uid, (int)$l['id'], 'gate:repairs');
$bank = fn(array $l) => repair_bank($uid, (int)$l['id']);
$reset = function () use ($uid): void {
    foreach (['stop_marks', 'stop_prog', 'stop_log'] as $t) q("DELETE FROM $t WHERE user_id = ?", [$uid]);
    $r = &repair_req(); $r = ['lines' => [], 'held' => []];
    mark_held($uid, true);
    stop_art_reset();
};
$fresh = function (array $l) use ($uid): void { mark_latched($uid, (int)$l['id'], true); stop_art_reset(); };
$noFree = fn() => repair_prog_insert($uid, 0, 'gatefree', 99, ['old' => 0]) || q('UPDATE stop_prog SET n = 99 WHERE user_id = ? AND location_id = 0 AND k = ?', [$uid, 'gatefree']);
$lines = fn(array $l) => repair_gate_lines($uid, $l);
$add = function (array $l, int $pts) use ($uid, $fresh): int { $fresh($l); return mark_bar_add($uid, $l, 'repairs', $pts)[0]; };

echo "== parser (data/repair_needs.txt, own format)\n";
$tmp = tempnam(sys_get_temp_dir(), 'rn');
file_put_contents($tmp, "# c\nT|1|100|a:3\nT|0|34|a:1\nT|2|50|a:1\nX|2|34|a:1\nT|2|34|zz:3,a:2,a:1\nR|oc|67|built:2\nT|3|34|a:0\nT|3|67|meal:x\nR|O-C|34|a:1\n\n");
$d = repair_needs_data($tmp); @unlink($tmp);
ok('good rows kept, a token twice adds up, region code upper case', $d['T'] === [1 => [100 => [['a', 3]]], 2 => [34 => [['a', 3]]]] && $d['R'] === ['OC' => [67 => [['built', 2]]]], json_encode($d));
$D = repair_needs_data();
ok('tier 1: gate 100 only; tier 2: 34, 100; tiers 3-5: 34, 67, 100', array_keys($D['T'][1]) === [100] && array_keys($D['T'][2]) === [34, 100] && array_keys($D['T'][3]) === [34, 67, 100] && array_keys($D['T'][5]) === [34, 67, 100]);
ok('rows as section 5.2 (T|5|100, R|OC|100)', $D['T'][5][100] === [['built', 4], ['rare', 1], ['fine', 2], ['meal', 2]] && $D['R']['OC'][100] === [['built', 5], ['rare', 2], ['fine', 3], ['meal', 3]]);
ok('parse drops unknown tokens and bad numbers', repair_needs_parse('a:2,zz:1,b:0,fine:x,meal:1') === [['a', 2], ['meal', 1]]);

echo "== section 5.3: the locals of every region grow there, planks from local logs\n";
$want = ['NA' => ['birch-log', 'pine-resin', 1], 'CA' => ['red-ochre', 'laterite-clay', 2], 'NWE' => ['sphagnum', 'cottongrass', 2], 'CB' => ['driftwood', 'coir-fibre', 3],
    'SA' => ['palm-trunk', 'fiddleheads', 3], 'SE' => ['flint', 'sea-salt', 3], 'EE' => ['birch-log', 'river-clay', 3], 'MENA' => ['red-ochre', 'desert-sage', 4],
    'CSA' => ['slate-shard', 'pine-resin', 4], 'WCA' => ['laterite-clay', 'palm-trunk', 4], 'ESA' => ['flint', 'red-ochre', 4], 'EA' => ['pine-log', 'river-clay', 5],
    'SEA' => ['coir-fibre', 'palm-trunk', 5], 'OC' => ['coir-fibre', 'spiral-shell', 5]];
$grows = function (string $code, string $slug): bool {
    $g = q_one('SELECT g.landscapes FROM gatherables g JOIN items i ON i.id = g.item_id WHERE i.slug = ? AND g.active = 1', [$slug]);
    if (!$g) return false;
    $lands = array_map('trim', explode(',', (string)$g['landscapes']));
    foreach (q('SELECT z.landscape FROM zones z JOIN regions r ON r.id = z.region_id WHERE r.code = ?', [$code])->fetchAll(PDO::FETCH_COLUMN) as $z) if ($g['landscapes'] === 'any' || in_array($z, $lands, true)) return true;
    return false;
};
foreach ($want as $code => [$a, $b, $t]) {
    ok("$code: tier $t, {a} $a, {b} $b (region_locals.txt)", repair_region_tier($code) === $t && repair_locals($code) === ['a' => $a, 'b' => $b], json_encode(repair_locals($code)));
    ok("$code: $a and $b grow in a zone of the region", $grows($code, $a) && $grows($code, $b), ($grows($code, $a) ? '' : $a) . ' ' . ($grows($code, $b) ? '' : $b));
    ok("$code: a plank log grows there", (bool)array_filter(['pine-log', 'birch-log', 'driftwood', 'palm-trunk'], fn($s) => $grows($code, $s)));
}
ok('EA {b} is river-clay (slate-shard does not grow there)', repair_locals('EA')['b'] === 'river-clay' && !$grows('EA', 'slate-shard'));

$cb = $vil('CB'); $na = $vil('NA'); $oc = $vil('OC');
$haven = q_one("SELECT * FROM locations WHERE kind = 'haven' ORDER BY id LIMIT 1");
$market = q_one("SELECT * FROM locations WHERE kind = 'market' ORDER BY id LIMIT 1");
if (!q_val('SELECT 1 FROM stop_stamps WHERE user_id = ? AND location_id = ?', [$uid, (int)$cb['id']])) db_insert('stop_stamps', ['user_id' => $uid, 'location_id' => (int)$cb['id'], 'first_at' => now(), 'visits' => 1]);
q("DELETE FROM expeditions WHERE user_id = ? AND status = 'active'", [$uid]);
q('UPDATE users SET location_id = ?, energy = 30, game_minute = 600, carry_minutes = 0 WHERE id = ?', [(int)$cb['id'], $uid]);

echo "== plans\n";
$p = repair_plan($uid, $cb);
ok('CB village: tier 3, gates 34 / 67 / 100, a:4 at 34', $p['tier'] === 3 && array_keys($p['gates']) === [34, 67, 100] && $p['gates'][34] === [['a', 4]] && !$p['t1']);
ok('NA village: tier 1 row, gate 100 only', repair_plan($uid, $na)['t1'] && array_keys(repair_plan($uid, $na)['gates']) === [100]);
ok('OC village: the R rows (a:8 at 34)', repair_plan($uid, $oc)['gates'][34] === [['a', 8]]);
q('UPDATE users SET home_village_id = ? WHERE id = ?', [(int)$cb['id'], $uid]);
$hp = repair_plan($uid, $cb);
ok('home village in any region: tier 1 row with that region\'s {a} (CB: 3 Driftwood at 100)', $hp['tier'] === 1 && $hp['home'] && array_keys($hp['gates']) === [100] && repair_needs_text($hp['gates'][100], 'CB') === '3 Driftwood', json_encode($hp));
q('UPDATE users SET home_village_id = ? WHERE id = ?', [$home0, $uid]);
ok('needs text', repair_needs_text($p['gates'][100], 'CB') === '2 building materials (stone, plank or rope), 1 uncommon or rare find');

echo "== no gate at a haven or market town; Larder and Cheer never gated\n";
$reset();
ok('haven: filter passes the points, no row', repair_gate_filter($uid, $haven, 30, 10) === 10 && repair_gate_row_html($uid, $haven) === '' && repair_gate_state($uid, $haven) === []);
ok('market town: filter passes the points, no row', repair_gate_filter($uid, $market, 30, 10) === 10 && repair_gate_row_html($uid, $market) === '');
$reset(); $setbar($cb, 30);
stop_prog_set($uid, (int)$cb['id'], 'meter:larder', 30, ['d' => gclock_my_date(), 'mk' => 1]);
ok('Larder 30 + 10 = 40 (no gate)', mark_bar_add($uid, $cb, 'larder', 10)[0] === 40);

echo "== hold at 33 / 66 / 99, the bank, the hand-in, pay-in at least 1\n";
$reset(); $noFree(); $setbar($cb, 30);
ok('first read with the bar at 30: gate row 0', repair_gate_paid($uid, $cb) === 0);
ok('30 + 10: held at 33, 7 banked', $add($cb, 10) === 33 && $bank($cb) === 7);
ok('line: "Held: hand in the crate (4 Driftwood). 7 banked."', $lines($cb) === ['Held: hand in the crate (4 Driftwood). 7 banked.'], json_encode($lines($cb)));
ok('+4 more: still 33, 11 banked', $add($cb, 4) === 33 && $bank($cb) === 11);
ok('line: "Hand in the crate (4 Driftwood). 11 banked."', $lines($cb) === ['Hand in the crate (4 Driftwood). 11 banked.']);
ok('state: [0, 34, held, 11, needs]', ($s = repair_gate_state($uid, $cb)) && array_slice($s, 0, 4) === [0, 34, 1, 11] && $s[4][0]['text'] === '4 Driftwood' && $s[4][0]['have'] === 0 && $s[4][0]['name'] === 'Driftwood', json_encode($s));
$setq('driftwood', 4);
$pk = repair_crate_pick($uid, $p['gates'][34], 'CB');
$xp0 = (int)$U()['xp'];
[$okH, $msg] = repair_crate_hand_in($U(), $cb, 34, $pk['pick']);
$fresh($cb);
ok('hand-in: ok, items taken, gate 34, bank paid in (33 + 11 = 44)', $okH && $qty('driftwood') === 0 && $gate($cb) === 34 && $bar($cb) === 44 && $bank($cb) === 0, "$msg / " . $bar($cb));
ok('hand-in: +30 XP (10 x tier 3)', (int)$U()['xp'] - $xp0 >= 30 && str_contains($msg, '+30 XP'), $msg);
ok('hand-in message names the items', str_contains($msg, '4 Driftwood') && str_contains($msg, 'Repairs +11 (44), +30 XP.'), $msg);
[$okD, $msgD] = repair_crate_hand_in($U(), $cb, 34, $pk['pick']);
ok('double submit: "Already handed in.", nothing taken', !$okD && $msgD === 'Already handed in.' && $gate($cb) === 34);
$setbar($cb, 60);
ok('60 + 10: held at 66, 4 banked', $add($cb, 10) === 66 && $bank($cb) === 4);
$lines($cb);
$setq('timber-plank', 2); $setq('coir-fibre', 2);
[$okH] = repair_crate_hand_in($U(), $cb, 67, repair_crate_pick($uid, $p['gates'][67], 'CB')['pick']); $fresh($cb);
ok('gate 67: built 2 + b 2, bar 70', $okH && $bar($cb) === 70 && $qty('timber-plank') === 0 && $qty('coir-fibre') === 0 && $gate($cb) === 67);
$setbar($cb, 95);
ok('95 + 10: held at 99, 6 banked', $add($cb, 10) === 99 && $bank($cb) === 6);
$lines($cb);
$fine = (string)q_val("SELECT i.slug FROM gatherables g JOIN items i ON i.id = g.item_id WHERE g.rarity = 'uncommon' ORDER BY i.base_price LIMIT 1");
$setq('timber-plank', 1); $setq('rope', 2); $setq($fine, 1);
$pk = repair_crate_pick($uid, $p['gates'][100], 'CB');
ok('built: the kind held most first (2 Rope, not the plank)', isset($pk['take'][$item('rope')]) && !isset($pk['take'][$item('timber-plank')]) && $pk['take'][$item('rope')][1] === 2, json_encode($pk['take']));
[$okH, $msg] = repair_crate_hand_in($U(), $cb, 100, $pk['pick']); $fresh($cb);
ok('gate 100: latched (99 + 6), no row after', $okH && $bar($cb) === 100 && isset(mark_latched($uid, (int)$cb['id'])['repairs']) && repair_gate_row_html($uid, $cb) === '' && str_contains($msg, 'for good'), $msg);
$setq('timber-plank', 0);

$reset(); $noFree(); $setbar($cb, 20);
$fresh($cb);
ok('bank has no cap: a 52 point act at 20 gives 13, banks 39', repair_gate_filter($uid, $cb, 20, 52) === 13 && $bank($cb) === 39);
$setbar($cb, 33); $lines($cb);
$setq('driftwood', 4);
[$okH] = repair_crate_hand_in($U(), $cb, 34, repair_crate_pick($uid, $p['gates'][34], 'CB')['pick']); $fresh($cb);
ok('pay-in stops at the next gate: 33 + 39 = 66 held, 6 banked', $okH && $bar($cb) === 66 && $bank($cb) === 6, $bar($cb) . ' ' . $bank($cb));
$reset(); $noFree(); $setbar($cb, 33); repair_gate_paid($uid, $cb); $setq('driftwood', 4);
[$okH] = repair_crate_hand_in($U(), $cb, 34, repair_crate_pick($uid, $p['gates'][34], 'CB')['pick']); $fresh($cb);
ok('pay-in at least 1: 33 with no bank becomes 34 (the picture changes)', $okH && $bar($cb) === 34 && stop_art_state_here($uid, $cb) === 'work', $bar($cb) . ' ' . stop_art_state_here($uid, $cb));

echo "== stale second request, partial crate, pick mismatch, 21:50, busy\n";
$reset(); $noFree(); $setbar($cb, 33); repair_gate_paid($uid, $cb); $setq('driftwood', 8);
$take = repair_crate_pick($uid, $p['gates'][34], 'CB')['take'];
ok('first request pays the gate', repair_crate_take($uid, (int)$cb['id'], 0, 34, $take)[0] && $qty('driftwood') === 4);
ok('a second request that read the old gate: CAS fails, "Already handed in.", items once', repair_crate_take($uid, (int)$cb['id'], 0, 34, $take) === [false, 'Already handed in.'] && $qty('driftwood') === 4 && $gate($cb) === 34);
$reset(); $noFree(); $setbar($cb, 33); repair_gate_paid($uid, $cb); $setq('driftwood', 4); $setq('rope', 1);
$r = repair_crate_take($uid, (int)$cb['id'], 0, 34, [$item('driftwood') => ['Driftwood', 4], $item('rope') => ['Rope', 3]]);
ok('partial crate: all or nothing ("Crate is short: 2 Rope.", gate and items unchanged)', $r === [false, 'Crate is short: 2 Rope.'] && $gate($cb) === 0 && $qty('driftwood') === 4 && $qty('rope') === 1, json_encode($r));
$setq('driftwood', 3);
ok('short crate by the button: "Crate is short: 1 Driftwood."', repair_crate_hand_in($U(), $cb, 34, repair_crate_pick($uid, $p['gates'][34], 'CB')['pick'])[1] === 'Crate is short: 1 Driftwood.');
$setq('driftwood', 6);
$reset(); $noFree(); $setbar($cb, 66); repair_gate_paid($uid, $cb); $setq('timber-plank', 2); $setq('rope', 0); $setq('coir-fibre', 2);
$pk = repair_crate_pick($uid, $p['gates'][67], 'CB');   // the card drawn: 2 Timber Plank, 2 Coir Fibre
$setq('rope', 5);   // then the satchel changed in another tab: rope is now the kind held most
ok('satchel changed since the card: nothing taken', repair_crate_hand_in($U(), $cb, 67, $pk['pick']) === [false, 'Your satchel changed. Check the list again.'] && $qty('timber-plank') === 2 && $qty('rope') === 5 && $gate($cb) === 34);
$setq('rope', 0); $setq('timber-plank', 0); $setq('coir-fibre', 0);
$reset(); $noFree(); $setbar($cb, 33); repair_gate_paid($uid, $cb); $setq('driftwood', 6);
q('UPDATE users SET game_minute = 1310, carry_minutes = 300, energy = 0 WHERE id = ?', [$uid]);
$u0 = $U();
[$okH, $msg] = repair_crate_hand_in($U(), $cb, 34, repair_crate_pick($uid, $p['gates'][34], 'CB')['pick']);
$u1 = $U();
ok('21:50, busy with a long job, 0 energy: allowed, 0 minutes, 0 energy', $okH && (int)$u1['game_minute'] === 1310 && (int)$u1['energy'] === 0 && (int)$u1['carry_minutes'] === 300 && $gate($cb) === 34, $msg);
q('UPDATE users SET game_minute = 600, carry_minutes = 0, energy = 30 WHERE id = ?', [$uid]);
ok('the wrong gate: refused', repair_crate_hand_in($U(), $cb, 100, 'x')[0] === false);

echo "== the mender: +2 friendship; a gift never moves the gate\n";
$reset(); $noFree(); $setbar($cb, 33); repair_gate_paid($uid, $cb); $setq('driftwood', 4);
$mender = q_one('SELECT * FROM stop_folk WHERE location_id = ? AND active = 1 ORDER BY slot LIMIT 1', [(int)$cb['id']]) ?: (stop_folk_ensure($cb) ? q_one('SELECT * FROM stop_folk WHERE location_id = ? AND active = 1 ORDER BY slot LIMIT 1', [(int)$cb['id']]) : null);
q('DELETE FROM stop_friend WHERE user_id = ?', [$uid]);
$seed = (int)q_val("SELECT id FROM items WHERE tradable = 1 AND category = 'seed' ORDER BY id LIMIT 1");
give_item($uid, $seed, 3);
[$gOk, $gMsg] = stop_gift($U(), $cb, (int)$mender['id'], $seed); $fresh($cb);
ok('a gift to the mender: the gate and the bar do not move', $gOk && $gate($cb) === 0 && $bar($cb) === 33, $gMsg);
$f0 = stop_friend_points($uid, (int)$mender['id']);
repair_crate_hand_in($U(), $cb, 34, repair_crate_pick($uid, $p['gates'][34], 'CB')['pick']);
ok('the hand-in: +2 friendship with the mender', stop_friend_points($uid, (int)$mender['id']) - $f0 === 2);
q('UPDATE stop_folk SET active = 0 WHERE location_id = ?', [(int)$cb['id']]);
$reset(); $noFree(); $setbar($cb, 33); repair_gate_paid($uid, $cb); $setq('driftwood', 4);
ok('no active villager: the hand-in still works', repair_crate_hand_in($U(), $cb, 34, repair_crate_pick($uid, $p['gates'][34], 'CB')['pick'])[0]);
q('UPDATE stop_folk SET active = 1 WHERE location_id = ?', [(int)$cb['id']]);

echo "== lazy grandfather (5.4)\n";
$reset(); $noFree();
db_insert('stop_marks', ['user_id' => $uid, 'location_id' => (int)$cb['id'], 'bar' => 'repairs', 'perk_key' => '', 'filled_on' => gclock_my_date(), 'latched_at' => now(), 'kept' => 0]); $fresh($cb);
ok('latched: gate row 100', repair_gate_paid($uid, $cb) === 100);
foreach ([[95, 100, true], [90, 100, true], [89, 67, false], [70, 67, false], [50, 34, false], [34, 34, false], [33, 0, false]] as [$b, $g, $note]) {
    $reset(); $noFree(); $setbar($cb, $b); $fresh($cb);
    $paid = repair_gate_paid($uid, $cb);
    $l = $lines($cb);
    ok("bar $b: gate $g" . ($note ? ', one notice "Wren left the last crate at ' . $cb['name'] . '."' : ', no notice'), $paid === $g && ($note ? $l === ['Wren left the last crate at ' . $cb['name'] . '.'] : $l === []), "$paid " . json_encode($l));
}
$reset(); $noFree(); $setbar($na, 50); $fresh($na);
ok('tier 1 at 50: gate 0 (its only gate is 100)', repair_gate_paid($uid, $na) === 0);
$reset(); $noFree(); $setbar($cb, 95); repair_gate_paid($uid, $cb); repair_gate_paid($uid, $cb);
ok('the notice once (a second read says nothing)', count(array_filter($lines($cb))) === 1 && $lines($cb) === []);

echo "== free crates (repair_free_gates 4) and old saves\n";
$reset();
$nas = q("SELECT l.* FROM locations l JOIN regions g ON g.id = l.region_id WHERE g.code = 'NA' AND l.kind = 'village' AND l.id <> ? ORDER BY l.id LIMIT 5", [$home0])->fetchAll();
ok('a new gnome: gatefree starts at 0', repair_free_used($uid) === 0);
foreach ($nas as $l) { $setbar($l, 50); repair_gate_paid($uid, $l); }   // first read below 90 (else the grandfather rule pays the last gate)
foreach (array_slice($nas, 0, 4) as $i => $l) {
    $setbar($l, 95); $fresh($l);
    $v = $add($l, 10);
    $ln = $lines($l);
    ok('free crate ' . ($i + 1) . ' at ' . $l['name'] . ': Wren pays gate 100, the bar goes on (latched)', $v === 100 && $gate($l) === 100 && $ln === ['Wren left a crate here. Next stop, bring your own: 3 Birch Log.'], $v . ' ' . json_encode($ln));
}
ok('gatefree is 4', repair_free_used($uid) === 4);
$l5 = $nas[4]; $setbar($l5, 95); $fresh($l5);
ok('the 5th tier 1 stop: held at 99 (bring your own)', $add($l5, 10) === 99 && $bank($l5) === 6);
ok('no veteran notice for a new gnome', $lines($l5) === ['Held: hand in the crate (3 Birch Log). 6 banked.'], json_encode($lines($l5)));
ok('the row for a free gate says Wren will leave it', ($reset() || true) && ($setbar($nas[0], 50) || true) && str_contains(repair_gate_row_html($uid, $nas[0]), 'Wren will leave this crate (3 Birch Log) when Repairs reaches 99.'));
$reset();
$others = q("SELECT id FROM locations WHERE kind = 'village' AND id NOT IN (?, ?) ORDER BY id DESC LIMIT 4", [(int)$na['id'], (int)$cb['id']])->fetchAll(PDO::FETCH_COLUMN);
foreach ($others as $oid) db_insert('stop_marks', ['user_id' => $uid, 'location_id' => (int)$oid, 'bar' => 'repairs', 'perk_key' => '', 'filled_on' => gclock_my_date(), 'latched_at' => now(), 'kept' => 0]);
ok('a veteran with 4 latches: gatefree starts at 4, no free crates', repair_free_used($uid) === 4 && !repair_gate_free($uid, repair_plan($uid, $na)));
$setbar($na, 50); repair_gate_paid($uid, $na); $setbar($na, 95); $fresh($na);
ok('veteran: held at 99 at a tier 1 stop', $add($na, 10) === 99);
$vl = $lines($na);
ok('veteran lesson once: "Repairs now need a crate of materials at set points. Your finished stops are untouched."', in_array('Repairs now need a crate of materials at set points. Your finished stops are untouched.', $vl, true), json_encode($vl));
$add($na, 3);
ok('...not twice', !in_array('Repairs now need a crate of materials at set points. Your finished stops are untouched.', $lines($na), true));
$reset();
db_insert('stop_marks', ['user_id' => $uid, 'location_id' => (int)$others[0], 'bar' => 'repairs', 'perk_key' => '', 'filled_on' => gclock_my_date(), 'latched_at' => now(), 'kept' => 0]);
ok('one old latch: 3 free crates left', repair_free_used($uid) === 1 && repair_gate_free($uid, repair_plan($uid, $na)));

echo "== nothing taken back: decay under a paid gate; switch off pays the bank\n";
$reset(); $noFree(); $setbar($cb, 40); repair_gate_paid($uid, $cb);
ok('bar 40: gate 34 paid', $gate($cb) === 34);
setg('mark_decay', '1'); $setbar($cb, 40, 10); $fresh($cb);
ok('decay 10 days: bar 30, gate 34 stays paid', $bar($cb) === 30 && repair_gate_paid($uid, $cb) === 34);
ok('30 + 10 = 40 (no hold at 33 under a paid gate)', $add($cb, 10) === 40);
setg('mark_decay', '0');
$reset(); $noFree(); $setbar($cb, 30); $add($cb, 14); $lines($cb);
ok('held at 33 with 11 banked', $bar($cb) === 33 && $bank($cb) === 11);
setg('repair_items_on', '0');
ok('switch off: no gate state, no row', repair_gate_state($uid, $cb) === [] && repair_gate_row_html($uid, $cb) === '' && !repair_gates_on());
ok('switch off: the next add pays the whole bank in (33 + 1 + 11 = 45)', $add($cb, 1) === 45 && $bank($cb) === 0);
setg('repair_items_on', '1');
$reset(); $noFree(); $setbar($cb, 30); $add($cb, 9); $lines($cb);
setg('repair_items_on', '0'); $fresh($cb);
$card = stop_art_card_html($uid, $cb);
ok('switch off: a card read pays the bank in (33 + 6 = 39), no crate row', $bar($cb) === 39 && $bank($cb) === 0 && !str_contains($card, 'class="crate'), $bar($cb) . ' ' . $bank($cb));
setg('repair_items_on', '1');
$reset(); $noFree(); $setbar($cb, 33); repair_gate_paid($uid, $cb); repair_bank_add($uid, (int)$cb['id'], 5);
q("UPDATE stop_prog SET n = 34 WHERE user_id = ? AND location_id = ? AND k = 'gate:repairs'", [$uid, (int)$cb['id']]);   // a bank left with its gate paid
$fresh($cb);
ok('a bank left with its gate paid: the row render pays it in (33 + 5 = 38)', repair_gate_row_html($uid, $cb) !== '' && $bar($cb) === 38 && $bank($cb) === 0);
$reset(); $noFree(); $setbar($cb, 33); repair_gate_paid($uid, $cb); repair_bank_add($uid, (int)$cb['id'], 5);
q("UPDATE stop_prog SET n = 34 WHERE user_id = ? AND location_id = ? AND k = 'gate:repairs'", [$uid, (int)$cb['id']]); $fresh($cb);
ok('...and so does the next add (33 + 2 + 5 = 40)', $add($cb, 2) === 40 && $bank($cb) === 0);

echo "== the card (section 5.6, 7)\n";
$reset(); $noFree(); $setbar($cb, 30); $add($cb, 9); $lines($cb); $setq('driftwood', 1); $fresh($cb);
q("DELETE FROM user_items WHERE user_id = ? AND item_id IN (SELECT id FROM items WHERE category = 'tool')", [$uid]); tool_cache_reset();
$card = stop_art_card_html($uid, $cb);
ok('the bar: aria-valuetext "33 of 100, held until the crate is handed in"', str_contains($card, 'aria-valuetext="33 of 100, held until the crate is handed in"'), $card);
ok('next line: "Held at 33. The crate: 4 Driftwood. You have 1."', str_contains($card, '<p class="sartc-next">Held at 33. The crate: 4 Driftwood. You have 1.</p>'), strip_tags($card));
ok('crate row under the bar: need, you have, banked, short, id="crate"', str_contains($card, 'id="crate"') && str_contains($card, 'crate of 4 Driftwood') && str_contains($card, 'you have 1 of 4') && str_contains($card, '6 banked') && str_contains($card, 'Short: 3 Driftwood'), strip_tags($card));
ok('missing tool: "Driftwood needs a Hatchet (Tool shop, level 3)."', str_contains($card, 'Driftwood needs a Hatchet (Tool shop, level 3).'));
ok('fold "What is this?" with the text of 5.6', str_contains($card, '<summary>What is this?</summary>') && str_contains($card, e(REPAIR_WHAT_IS)));
ok('short: no hand-in form', !str_contains($card, 'crate.php'));
$setq('driftwood', 5);
$card = stop_art_card_html($uid, $cb);
ok('enough: <details> "Hand in" with the exact items and "Give these" (POST crate.php, csrf, loc, gate, pick)', str_contains($card, '>Hand in</summary>') && str_contains($card, 'It takes: 4 Driftwood.') && str_contains($card, 'action="' . e(url('crate.php')) . '"')
    && str_contains($card, 'name="csrf"') && str_contains($card, 'name="gate" value="34"') && str_contains($card, 'name="loc" value="' . $cb['id'] . '"') && preg_match('/name="pick" value="[0-9a-f]{16}"/', $card) && str_contains($card, '>Give these</button>'), strip_tags($card));
ok('no style attribute in the card (CSP)', !preg_match('/\sstyle=/', $card));
$bars = mark_bars_html($uid, (int)$cb['id']);
ok('the Do tab bars carry the row too, without a second id="crate"', str_contains($bars, 'mk-crate') && !str_contains($bars, 'id="crate"'));
$reset(); $noFree(); $setbar($cb, 10); $fresh($cb);
$card = stop_art_card_html($uid, $cb);
ok('not held: the row is there ("At 33: crate of 4 Driftwood"), the bar text as before', str_contains($card, 'At 33: crate of 4 Driftwood') && !str_contains($card, 'held until'), strip_tags($card));
setg('repair_items_on', '0'); $fresh($cb);
ok('switch off: the card as before (no row, no held text)', !str_contains(stop_art_card_html($uid, $cb), 'crate'));
setg('repair_items_on', '1');
setg('stop_marks_open', '0');
ok('marks off: nothing (filter passes, no row, no state)', repair_gate_filter($uid, $cb, 33, 5) === 5 && repair_gate_row_html($uid, $cb) === '' && repair_gate_state($uid, $cb) === []);
setg('stop_marks_open', '1');

echo "== mark_after (the act result lines, 5.6)\n";
$reset(); $noFree(); $setbar($cb, 30); $fresh($cb);
$act = null;
foreach (stop_acts() as $a) if (mark_act_bars($a, stop_type_of($cb))[0] === 'repairs' && mark_base_points($a) >= 6) { $act = $a; break; }
db_insert('stop_log', ['user_id' => $uid, 'location_id' => (int)$cb['id'], 'visit_key' => 'rn1', 'day' => gclock_my_date(), 'act' => $act['slug'], 'kind' => $act['kind'], 'note' => '', 'at' => now()]);
$L = mark_after($U(), $cb, $act, '', false);
ok('"Repairs +3 (33)" then "Held: hand in the crate (4 Driftwood). N banked."', (bool)preg_grep('/Repairs \+3 \(33\)$/u', $L) && (bool)preg_grep('/^Held: hand in the crate \(4 Driftwood\)\. \d+ banked\.$/', $L), json_encode($L));
$L = mark_after($U(), $cb, $act, '', false);
ok('next act: "Repairs held at 33" and "Hand in the crate (4 Driftwood). N banked."', (bool)preg_grep('/Repairs held at 33$/u', $L) && (bool)preg_grep('/^Hand in the crate \(4 Driftwood\)\. \d+ banked\.$/', $L), json_encode($L));

$reset();
q('UPDATE users SET location_id = ?, home_village_id = ? WHERE id = ?', [$home0, $home0, $uid]);
foreach (['stop_marks_open', 'stop_art_states_open', 'repair_items_on', 'repair_free_gates', 'mark_decay'] as $k) q('DELETE FROM settings WHERE name = ?', [$k]);
setting('__reload__');
echo $fails ? "$fails FAILED\n" : "ok\n";
exit($fails ? 1 : 0);
