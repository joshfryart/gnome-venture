<?php
// 2.9.90 rebuild the area, times (claude/plan-rebuild-final.md sections 2, 3, 10): stop act minutes by kind, town acts and journey stages take
// game time, inn chores 180. Run by act_times.sh on a walk.sh install (player "sprout", Hollow features stored off): php tests/act_times.php GAME
$_SERVER['SCRIPT_NAME'] = '/index.php';
require $argv[1] . '/includes/bootstrap.php';
require_once APP_ROOT . '/includes/stops.php';
require_once APP_ROOT . '/includes/local.php';
require_once APP_ROOT . '/includes/town.php';
require_once APP_ROOT . '/includes/journey_v2.php';
require_once APP_ROOT . '/includes/settings_transfer.php';
$fails = 0;
function ok(string $what, bool $cond, string $extra = ''): void { global $fails; echo ($cond ? 'ok   ' : 'FAIL ') . $what . ($cond ? '' : "  ($extra)") . "\n"; if (!$cond) $fails++; }
function setg(string $k, string $v): void { set_setting($k, $v); setting('__reload__'); }
$_SESSION = [];
$uid = (int)q_val("SELECT id FROM users WHERE username = 'sprout'");
ok('player sprout exists', $uid > 0);
$u = fn() => q_one('SELECT * FROM users WHERE id = ?', [$uid]);
$GLOBALS['CURRENT_USER'] = $u();
setg('game_clock_on', '1');
setg('stop_marks_open', '1');
foreach (['stop_daypart_force' => 'day', 'weather_force' => 'sun', 'season_force' => 'spring'] as $k => $v) setg($k, $v);   // the same offer at 10:00 and 21:16

echo "== settings (section 2): int only, registered in Admin, travel in export / import\n";
$sch = settings_schema();
ok('act_time_by_kind: select 0 / 1, default 1', ($sch['act_time_by_kind']['type'] ?? '') === 'select' && $sch['act_time_by_kind']['default'] === '1' && array_keys($sch['act_time_by_kind']['options']) === [0, 1]);
$pct = ['act_pct_buy' => 0, 'act_pct_quick' => 67, 'act_pct_round' => 133, 'act_pct_sit' => 200, 'act_pct_work_e0' => 100, 'act_pct_work_e1' => 200, 'act_pct_work_e2' => 300, 'act_pct_work_e3' => 400];
foreach ($pct as $k => $d) ok("$k: int 0-800, default $d", ($sch[$k]['type'] ?? '') === 'int' && $sch[$k]['default'] === (string)$d && $sch[$k]['min'] === 0 && $sch[$k]['max'] === 800);
$tm = ['time_town_lo' => 10, 'time_town_mid' => 20, 'time_town_hi' => 40, 'time_town_read' => 10, 'time_journey_stage' => 30];
foreach ($tm as $k => $d) ok("$k: int 0-1440, default $d", ($sch[$k]['type'] ?? '') === 'int' && $sch[$k]['default'] === (string)$d && $sch[$k]['min'] === 0 && $sch[$k]['max'] === 1440);
ok('inn_chore_minutes: int 0-960, default 180', ($sch['inn_chore_minutes']['type'] ?? '') === 'int' && $sch['inn_chore_minutes']['default'] === '180' && $sch['inn_chore_minutes']['max'] === 960);
foreach (array_merge(['act_time_by_kind', 'inn_chore_minutes'], array_keys($pct), array_keys($tm)) as $k) ok("$k travels", settings_transfer_excluded($k, $sch[$k]) === '');
ok('settings: validate refuses 801 and 1.5', !settings_validate_value($sch['act_pct_sit'], '801')[0] && !settings_validate_value($sch['act_pct_sit'], '1.5')[0] && settings_validate_value($sch['act_pct_sit'], '800')[0]);

echo "== section 3, row by row (time_stop 15)\n";
$rows = [   // [act, key, minutes]
    [['kind' => 'buy', 'energy' => 0], 'act_buy', 0], [['kind' => 'snack', 'energy' => 0], 'act_buy', 0], [['kind' => 'swap', 'energy' => 0], 'act_buy', 0], [['kind' => 'seedswap', 'energy' => 0], 'act_buy', 0],
    [['kind' => 'gossip', 'energy' => 0], 'act_quick', 10], [['kind' => 'pick', 'energy' => 0], 'act_quick', 10], [['kind' => 'power', 'energy' => 1], 'act_quick', 10], [['kind' => 'collect', 'energy' => 0], 'act_quick', 10],
    [['kind' => 'contest', 'energy' => 1], 'act_round', 20], [['kind' => 'thread', 'energy' => 1], 'act_round', 20],
    [['kind' => 'lore', 'energy' => 0], 'act_sit', 30], [['kind' => 'rest', 'energy' => 0], 'act_sit', 30],
    [['kind' => 'check', 'energy' => 0], 'act_work_e0', 15], [['kind' => 'craft', 'energy' => 0], 'act_work_e0', 15], [['kind' => 'tend', 'energy' => 0], 'act_work_e0', 15],
    [['kind' => 'check', 'energy' => 1], 'act_work_e1', 30], [['kind' => 'craft', 'energy' => 1], 'act_work_e1', 30], [['kind' => 'tend', 'energy' => 1], 'act_work_e1', 30],
    [['kind' => 'check', 'energy' => 2], 'act_work_e2', 45], [['kind' => 'craft', 'energy' => 2], 'act_work_e2', 45],
    [['kind' => 'check', 'energy' => 3], 'act_work_e3', 60], [['kind' => 'check', 'energy' => 7], 'act_work_e3', 60],
];
foreach ($rows as [$a, $key, $min]) ok("{$a['kind']} e{$a['energy']}: $key, $min min", gclock_stop_key($a) === $key && gclock_time_cost($key) === $min, gclock_stop_key($a) . ' ' . gclock_time_cost(gclock_stop_key($a)));
$acts = stop_acts();
foreach (['mend_board', 'tidy_yard', 'fill_shelf', 'hang_lanterns', 'chores', 'porter'] as $s)
    ok("$s (2 energy): act_work_e2, 45 min", isset($acts[$s]) && gclock_stop_key($acts[$s]) === 'act_work_e2' && gclock_time_cost(gclock_stop_key($acts[$s])) === 45);
$keys = array_unique(array_map('gclock_stop_key', $acts));
ok('every data act gets one of the 8 keys (' . count($acts) . ' acts)', !array_diff($keys, array_map(fn($g) => 'act_' . $g, array_keys(GCLOCK_ACT_PCT))), implode(',', $keys));
foreach ([[['kind' => 'green', 'energy' => 0], 'town_lo', 10], [['kind' => 'green', 'energy' => 1], 'town_mid', 20], [['kind' => 'green', 'energy' => 4], 'town_mid', 20],
          [['kind' => 'green', 'energy' => 5], 'town_hi', 40], [['kind' => 'green', 'energy' => 8], 'town_hi', 40], [['kind' => 'read', 'energy' => 3], 'town_read', 10], [['kind' => 'quiz', 'energy' => 0], 'town_read', 10]] as [$a, $key, $min])
    ok("town {$a['kind']} e{$a['energy']}: $key, $min min", gclock_town_key($a) === $key && gclock_time_cost($key) === $min);
ok('journey stage: 30 min', gclock_time_cost('journey_stage') === 30);
ok('the old keys are unchanged (stop 15, craft 15, gather 10, travel 10, repair 480, lair 120)', gclock_time_cost('stop') === 15 && gclock_time_cost('craft') === 15 && gclock_time_cost('gather') === 10 && gclock_time_cost('travel') === 10 && gclock_time_cost('repair') === 480 && gclock_time_cost('lair') === 120);

echo "== time_stop 30 doubles every stop act row; an act_pct setting moves its row\n";
setg('time_stop', '30');
foreach ($rows as [$a, $key, $min]) ok("time_stop 30: $key " . (2 * $min) . ' min', gclock_time_cost($key) === 2 * $min, (string)gclock_time_cost($key));
setg('time_stop', '');
setg('act_pct_work_e2', '400');
ok('act_pct_work_e2 400: 60 min', gclock_time_cost('act_work_e2') === 60);
setg('act_pct_work_e2', '1000');
ok('act_pct over 800 is held at 800 (120 min)', gclock_time_cost('act_work_e2') === 120);
setg('act_pct_work_e2', '');
setg('act_pct_quick', '50');
ok('rounding to the nearest 5: 50% of 15 = 7.5 -> 10 (half up), 30% -> 5', gclock_time_cost('act_quick') === 10 && (setg('act_pct_quick', '30') ?? true) && gclock_time_cost('act_quick') === 5);
setg('act_pct_quick', '');

echo "== switch off (or Lasting marks off): every stop act costs time_stop, town acts and stages free\n";
foreach ([['act_time_by_kind', '0'], ['stop_marks_open', '0']] as [$k, $v]) {
    setg($k, $v);
    ok("$k $v: every key 'stop', 15 min", !array_filter($rows, fn($r) => gclock_stop_key($r[0]) !== 'stop') && !array_filter($acts, fn($a) => gclock_stop_key($a) !== 'stop') && gclock_time_cost('stop') === 15);
    ok("$k $v: town acts have no key", gclock_town_key(['kind' => 'green', 'energy' => 5]) === null && gclock_town_key(['kind' => 'read', 'energy' => 0]) === null);
    q('UPDATE users SET game_minute = 600, carry_minutes = 0 WHERE id = ?', [$uid]);
    journey_v2_stage_charge($uid);
    ok("$k $v: a journey stage takes no time", (int)$u()['game_minute'] === 600);
    setg($k, '1');
}
q('UPDATE users SET game_minute = 600 WHERE id = ?', [$uid]);
journey_v2_stage_charge($uid);
ok('switch on: a journey stage hand-in takes 30 min', (int)$u()['game_minute'] === 630);
q('UPDATE users SET game_minute = 1330, carry_minutes = 120 WHERE id = ?', [$uid]);
journey_v2_stage_charge($uid);
ok('it never blocks (after 22:00, busy): still charged, no error', (int)$u()['game_minute'] === 1360);
q('UPDATE users SET game_minute = 600, carry_minutes = 0 WHERE id = ?', [$uid]);

echo "== labels (local.php): the act's own minutes\n";
$e2 = $acts['mend_board'];
$anyLoc = q_one("SELECT * FROM locations WHERE kind = 'village' ORDER BY id LIMIT 1");
$meta = implode(' | ', local_act_meta($u(), $anyLoc, $e2, null));
ok('mend_board meta shows 45 min', str_contains($meta, '🕐45 min'), $meta);
$lore = array_values(array_filter($acts, fn($a) => $a['kind'] === 'lore'))[0];
ok('a lore act shows 30 min', str_contains(implode(' | ', local_act_meta($u(), $anyLoc, $lore, null)), '🕐30 min'));
setg('act_time_by_kind', '0');
ok('switch off: mend_board shows 15 min, as before', str_contains(implode(' | ', local_act_meta($u(), $anyLoc, $e2, null)), '🕐15 min'));
setg('act_time_by_kind', '1');

echo "== stop_do: the act's minutes, 21:16 refuses a 45 min act, energy for the key from the data row\n";
$reset = function () use ($uid): void {
    foreach (['stop_marks', 'stop_mark_use', 'stop_prog', 'stop_log'] as $t) { try { q("DELETE FROM $t WHERE user_id = ?", [$uid]); } catch (Throwable $e) { } }
    mark_held($uid, true);
};
$find = function (callable $want, ?int $only = null) use ($uid): array {
    $locs = $only ? [q_one('SELECT * FROM locations WHERE id = ?', [$only])] : q("SELECT * FROM locations WHERE kind IN ('village', 'market') ORDER BY CASE kind WHEN 'village' THEN 0 ELSE 1 END, id")->fetchAll();   // stop jobs: a village's fixed menu has no 2 energy check act; a market town keeps the old pool (same closing hour)
    foreach ($locs as $l) {
        if (!$l) continue;
        q('UPDATE users SET location_id = ? WHERE id = ?', [(int)$l['id'], $uid]);
        $GLOBALS['CURRENT_USER'] = q_one('SELECT * FROM users WHERE id = ?', [$uid]);
        foreach (stop_pool($l, null, $uid)['offer'] as $a) if ($want($a)) return [$l, $a];
    }
    return [null, null];
};
$go = function (array $l, int $minute) use ($uid, $reset): void {
    $reset();
    q("DELETE FROM expeditions WHERE user_id = ? AND status = 'active'", [$uid]);
    q('UPDATE users SET location_id = ?, coins = 100000, energy = 50, game_minute = ?, carry_minutes = 0 WHERE id = ?', [(int)$l['id'], $minute, $uid]);
    $GLOBALS['CURRENT_USER'] = q_one('SELECT * FROM users WHERE id = ?', [$uid]);
    $_SESSION = [];
};
$reset();
[$vl, $va] = $find(fn($a) => $a['kind'] === 'check' && (int)$a['energy'] === 2);
ok('a rest stop (village or market town) offering a 2 energy check act (' . ($vl['name'] ?? '-') . ', ' . ($va['slug'] ?? '-') . ')', $vl !== null);
if ($vl) {
    $go($vl, 21 * 60 + 16);
    [$okd, $msg] = stop_do($u(), $vl, (string)$va['slug'], ['opt' => '0']);
    ok('21:16: a 45 min act is refused (' . $msg . ')', !$okd && str_contains($msg, 'Too late') && (int)$u()['game_minute'] === 1276 && (int)$u()['energy'] === 50);
    $go($vl, 21 * 60 + 15);
    [$okd, $msg] = stop_do($u(), $vl, (string)$va['slug'], ['opt' => '0']);
    ok('21:15: it goes, ends at 22:00 (' . $msg . ')', $okd && (int)$u()['game_minute'] === 1320, (string)$u()['game_minute']);
    $go($vl, 600);
    [$okd, $msg] = stop_do($u(), $vl, (string)$va['slug'], ['opt' => '0']);
    ok('10:00: 45 game minutes and 2 energy', $okd && (int)$u()['game_minute'] === 645 && (int)$u()['energy'] === 48, $u()['game_minute'] . ' ' . $u()['energy']);
    setg('act_time_by_kind', '0');
    $go($vl, 21 * 60 + 16);
    [$okd, $msg] = stop_do($u(), $vl, (string)$va['slug'], ['opt' => '0']);
    ok('switch off: 21:16 is fine, 15 minutes as before (' . $msg . ')', $okd && (int)$u()['game_minute'] === 1291, (string)$u()['game_minute']);
    setg('act_time_by_kind', '1');
    q('UPDATE users SET carry_minutes = 60 WHERE id = ?', [$uid]);
}
$reset();
[$ql, $qa] = $find(fn($a) => in_array($a['kind'], ['lore', 'gossip'], true) && (int)$a['energy'] === 0);
if ($ql) {
    $go($ql, 600);
    [$okd, $msg] = stop_do($u(), $ql, (string)$qa['slug'], []);
    $want = gclock_time_cost(gclock_stop_key($qa));
    ok("a {$qa['kind']} act takes $want min ($msg)", $okd && (int)$u()['game_minute'] === 600 + $want, (string)$u()['game_minute']);
}
// A1 lasting mark Dry Kindling Under Cover (Fernden): the first check act there costs 1 energy less; its time still follows the act row's energy.
$cat = mark_catalogue();
$fern = (int)($cat['dry_kindling_under_cover']['loc_id'] ?? 0);
$reset();
[$fl, $fa] = $fern ? $find(fn($a) => $a['kind'] === 'check' && in_array((int)$a['energy'], [1, 2], true), $fern) : [null, null];
if ($fl) {
    $go($fl, 600);
    $p = $cat['dry_kindling_under_cover'];
    db_insert('stop_marks', ['user_id' => $uid, 'location_id' => $fern, 'bar' => $p['bar'], 'perk_key' => 'dry_kindling_under_cover', 'filled_on' => gclock_my_date(), 'latched_at' => now(), 'kept' => 0]);
    mark_held($uid, true);
    $en = (int)$fa['energy'];
    [$okd, $msg] = stop_do($u(), $fl, (string)$fa['slug'], ['opt' => '0']);
    $min = $en === 1 ? 30 : 45;
    ok("a mark takes 1 energy off {$fa['slug']} (e$en): energy " . ($en - 1) . ", time still $min min ($msg)", $okd && (int)$u()['energy'] === 50 - ($en - 1) && (int)$u()['game_minute'] === 600 + $min, $u()['energy'] . ' ' . $u()['game_minute']);
} else ok('Fernden has a 1-2 energy check act today (skipped: none offered in this world)', true);

echo "== town acts: time by energy, busy check, tired surcharge, closing hours; switch off = free\n";
$green = null; $read = null;
foreach (town_spots(HUB_REGION) as $s) foreach (town_actions((int)$s['id']) as $a) {
    if (!$green && $a['kind'] !== 'link' && $a['kind'] !== 'read' && $a['kind'] !== 'quiz' && (int)$a['energy'] === 0 && $a['cost_item'] === '' && (int)$a['cost_coins'] === 0 && !spot_closed($s)) $green = $a;
    if (!$read && $a['kind'] === 'read') $read = $a;
}
ok('the hub has a free town act (' . ($green['slug'] ?? '-') . ') and a library read', $green && $read);
$tgo = function (int $minute, int $carry = 0) use ($uid): void {
    q("DELETE FROM expeditions WHERE user_id = ? AND status = 'active'", [$uid]);
    q('UPDATE users SET energy = 50, game_minute = ?, carry_minutes = ? WHERE id = ?', [$minute, $carry, $uid]);
    $GLOBALS['CURRENT_USER'] = q_one('SELECT * FROM users WHERE id = ?', [$uid]);
    $_SESSION = [];
};
if ($green && $read) {
    $tgo(600);
    [$okd, $msg] = town_act($u(), (int)$green['id']);
    ok("{$green['slug']} (0 energy): 10 min ($msg)", $okd && (int)$u()['game_minute'] === 610, (string)$u()['game_minute']);
    $tgo(600);
    [$okd, $msg] = town_act($u(), (int)$read['id']);
    ok("library read: 10 min ($msg)", $okd && (int)$u()['game_minute'] === 610, (string)$u()['game_minute']);
    $tgo(600, 60);
    [$okd, $msg] = town_act($u(), (int)$green['id']);
    ok("busy with a long job: refused ($msg)", !$okd && str_contains($msg, 'busy') && (int)$u()['game_minute'] === 600 && !db()->inTransaction());
    $tgo(1316);
    [$okd, $msg] = town_act($u(), (int)$green['id']);
    ok("21:56: a 10 min town act would end after 22:00, refused ($msg)", !$okd && str_contains($msg, 'Too late') && (int)$u()['game_minute'] === 1316);
    ok('the cost label shows the time', str_contains(town_cost_label($green), '🕐10 min'), town_cost_label($green));
    $paid = null;
    foreach (town_spots(HUB_REGION) as $s) foreach (town_actions((int)$s['id']) as $a) if (!$paid && !in_array($a['kind'], ['link', 'read', 'quiz'], true) && (int)$a['energy'] > 0 && $a['cost_item'] === '' && (int)$a['cost_coins'] === 0 && !spot_closed($s)) $paid = $a;
    if ($paid) {
        $e = (int)$paid['energy']; $min = $e <= 4 ? 20 : 40;
        $tgo(600);
        [$okd, $msg] = town_act($u(), (int)$paid['id']);
        $spent = 50 - (int)$u()['energy'];   // the act's own effect may give energy back; only check the time and that energy went through spend_energy
        ok("{$paid['slug']} ($e energy): $min min ($msg)", $okd && (int)$u()['game_minute'] === 600 + $min, (string)$u()['game_minute']);
        q('UPDATE users SET energy = ? WHERE id = ?', [$e, $uid]);
        q('UPDATE users SET game_minute = 1320 + 61, carry_minutes = 0 WHERE id = ?', [$uid]);
        ok("after 23:00 the tired surcharge applies to a town act: $e energy costs " . game_energy_cost($u(), $e), game_energy_cost($u(), $e) > $e);
    }
    setg('act_time_by_kind', '0');
    $tgo(600, 60);
    [$okd, $msg] = town_act($u(), (int)$green['id']);
    ok("switch off: busy is no bar and no time passes, as before ($msg)", $okd && (int)$u()['game_minute'] === 600);
    $tgo(1316);
    [$okd] = town_act($u(), (int)$green['id']);
    ok('switch off: 21:56 is fine', $okd && (int)$u()['game_minute'] === 1316);
    ok('switch off: no time on the label', !str_contains(town_cost_label($green), '🕐'));
    setg('act_time_by_kind', '1');
}

echo "== cost guide\n";
$guide = array_column(gclock_cost_guide($u()), 2, 0);
ok('the stop row lists the kinds', str_contains($guide['Rest-stop activity'] ?? '', 'a long sit 30 min'), $guide['Rest-stop activity'] ?? '');
ok('a journey stage row', ($guide['Hand in a journey stage'] ?? '') === '30 min');
setg('act_time_by_kind', '0');
$guide = array_column(gclock_cost_guide($u()), 2, 0);
ok('switch off: the stop row as before, no town or stage row', ($guide['Rest-stop activity'] ?? '') === '15 min' && !isset($guide['Hand in a journey stage']));

$reset();
q('UPDATE users SET game_minute = 360, carry_minutes = 0, energy = 20 WHERE id = ?', [$uid]);
foreach (['act_time_by_kind', 'stop_marks_open', 'stop_daypart_force', 'weather_force', 'season_force', 'time_stop', 'act_pct_quick', 'act_pct_work_e2'] as $k) q('DELETE FROM settings WHERE name = ?', [$k]);
setg('stop_marks_open', '0');
echo $fails ? "$fails FAILED\n" : "ok\n";
exit($fails ? 1 : 0);
