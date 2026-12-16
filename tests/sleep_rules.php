<?php
// 3.0.01 sleep rules (Josh, 2026-12-11; claude/proposal-sleep-rules.md): shrinking naps and a short night gives less (includes/game_clock.php, trail_camps.php).
// php tests/sleep_rules.php GAME_DIR   (an installed game, player "sprout"; tests/sleep_rules.sh runs it, then the pages)
$_SERVER['SCRIPT_NAME'] = '/adventure.php';
require $argv[1] . '/includes/bootstrap.php';
foreach (['adventure', 'trail_tiles', 'road_kinds', 'trail_camps', 'health', 'gnome', 'friends', 'tour', 'almanac_pages'] as $f) require_once $argv[1] . '/includes/' . $f . '.php';
$fails = 0;
set_exception_handler(function (Throwable $e) { echo '  EXCEPTION ' . get_class($e) . ': ' . $e->getMessage() . ' @ ' . basename($e->getFile()) . ':' . $e->getLine() . "\n"; exit(1); });
function ok(string $what, bool $cond, string $extra = ''): void { global $fails; echo ($cond ? '  ok   ' : '  FAIL ') . $what . ($cond ? '' : "  $extra") . "\n"; if (!$cond) $fails++; }
function cfg(array $kv): void { foreach ($kv as $k => $v) { if ($v === null) q('DELETE FROM settings WHERE name = ?', [$k]); else set_setting($k, (string)$v); } setting('__reload__'); }   // null = no stored row (the default applies)
function urow(int $id): array { return q('SELECT * FROM users WHERE id = ?', [$id])->fetch(); }
function setu(int $uid, array $kv): void { foreach ($kv as $k => $v) q("UPDATE users SET $k = ? WHERE id = ?", [$v, $uid]); }
function opts(int $uid): array { $m = []; foreach (gclock_rest_options(urow($uid)) as $o) $m[$o['key']] = $o; return $m; }

$uid = (int)q_val("SELECT id FROM users WHERE username = 'sprout'");
cfg(['game_clock_on' => '1', 'hp_persist' => '1', 'nap_minutes' => null, 'nap_energy_pct' => null, 'nap_shrink' => null, 'sleep_full_hours' => null, 'bench_sleep_energy_pct' => null, 'inn_fee_petals' => null, 'inn_chore_minutes' => null, 'nap_max_per_day' => null]);
q("UPDATE expeditions SET status = 'done' WHERE user_id = ?", [$uid]);
$lvl0 = (int)urow($uid)['level'];
setu($uid, ['level' => 40]);   // a grown gnome: a big energy bar, so 83%, 50%, 16% and 15% are all different numbers
$home = (int)urow($uid)['home_village_id'];
$away = (int)q_val("SELECT id FROM locations WHERE kind = 'village' AND id <> ? ORDER BY id LIMIT 1", [$home]);
$max = max_energy(urow($uid));
$hpMax = hp_max(urow($uid));
/** the gnome at home on a fresh game day, with this energy and 1 health */
$fresh = function (int $day, int $minute = 600, int $energy = 0) use ($uid, $home) {
    q("UPDATE expeditions SET status = 'done' WHERE user_id = ?", [$uid]);
    setu($uid, ['location_id' => $home ?: null, 'game_day' => $day, 'game_minute' => $minute, 'energy' => $energy, 'carry_minutes' => 0, 'camp_naps' => 0, 'hp' => 1, 'hp_at' => null, 'tour_step' => 0, 'tour_ask' => 0]);
};
$hp = fn(): int => hp_get(urow($uid))[0];

echo "== the settings and the columns\n";
$sc = settings_schema();
ok('nap_shrink is a setting, default "100,50,25"', ($sc['nap_shrink']['default'] ?? null) === '100,50,25' && setting('nap_shrink') === '100,50,25');
ok('sleep_full_hours is a setting, default 6', ($sc['sleep_full_hours']['default'] ?? null) === '6' && setting('sleep_full_hours') === '6');
ok('nap_energy_pct is still 40 and nap_minutes 120', setting('nap_energy_pct') === '40' && setting('nap_minutes') === '120');
$u = urow($uid);
ok('users.nap_day and users.nap_count exist', array_key_exists('nap_day', $u) && array_key_exists('nap_count', $u));
ok('the steps: 100, 50, 25', gclock_nap_steps() === [100, 50, 25]);
ok('the columns step ran on this world (marker nap_cols_3001)', setting('nap_cols_3001') === '1');
// an old world whose version is not bumped: no columns yet
$sqlite = db()->getAttribute(PDO::ATTR_DRIVER_NAME) === 'sqlite' && version_compare((string)db()->query('SELECT sqlite_version()')->fetchColumn(), '3.35.0', '>=');
ok('(this database can drop a column, so the old world can be played back)', $sqlite);
if ($sqlite) {
    db()->exec('ALTER TABLE users DROP COLUMN nap_day'); db()->exec('ALTER TABLE users DROP COLUMN nap_count');
    ok('(old world: the columns are gone)', !array_key_exists('nap_day', urow($uid)) && !array_key_exists('nap_count', urow($uid)));
    cfg(['nap_cols_3001' => null]);
    gclock_nap_columns(); setting('__reload__');
    $u = urow($uid);
    ok('old world: the step adds both columns (no nap counted) and sets its marker', array_key_exists('nap_day', $u) && $u['nap_day'] === null && (int)$u['nap_count'] === 0 && setting('nap_cols_3001') === '1');
    cfg(['nap_cols_3001' => null]);
    gclock_nap_columns(); setting('__reload__');
    ok('run again with the columns there: nothing breaks', setting('nap_cols_3001') === '1' && array_key_exists('nap_count', urow($uid)));
}
ok('max energy is big enough to tell the shares apart', $max >= 100 && count(array_unique([(int)floor($max * 0.4), (int)floor($max * 0.2), (int)floor($max * 0.1)])) === 3, (string)$max);

echo "== shrinking naps: 40%, 20%, 10%, 10% of max energy; the time stays 2 game hours\n";
setu($uid, ['nap_day' => null, 'nap_count' => 0]);
$fresh(10);
ok('no nap yet today: the next nap gives 40%', gclock_naps_today(urow($uid)) === 0 && gclock_nap_pct(urow($uid)) === 40);
$want = [40, 20, 10, 10];
foreach ($want as $i => $pct) {
    setu($uid, ['energy' => 0, 'hp' => 1, 'hp_at' => null]);
    $b = urow($uid); $h0 = $hp();
    $r = game_nap($uid); $a = urow($uid);
    $n = $i + 1;
    ok("nap $n: +$pct% of max energy (" . (int)floor($max * $pct / 100) . " of $max)", $r !== null && (int)$a['energy'] === (int)floor($max * $pct / 100), json_encode([$a['energy'], $r]));
    ok("nap $n: takes 120 game minutes, same day", (int)$a['game_minute'] - (int)$b['game_minute'] === 120 && (int)$a['game_day'] === 10);
    ok("nap $n: heals $pct% of max health (+" . (int)ceil($hpMax * $pct / 100) . " of $hpMax)", $hp() - $h0 === (int)ceil($hpMax * $pct / 100), ($hp() - $h0) . '');
    ok("nap $n: the count is $n for day 10", (int)$a['nap_day'] === 10 && (int)$a['nap_count'] === $n && gclock_naps_today($a) === $n);
    ok("nap $n: the result says what it gave and what comes next", $r['pct'] === $pct && $r['nap'] === $n && $r['gain'] === (int)floor($max * $pct / 100) && $r['next_pct'] === ($want[$i + 1] ?? 10), json_encode($r));
}
setu($uid, ['energy' => $max - 1]);
$r = game_nap($uid);
ok('a nap never goes over the maximum, and says the energy it really gave', (int)urow($uid)['energy'] === $max && $r['gain'] === 1, json_encode($r));

echo "== a sleep starts the count again\n";
$r = game_sleep($uid); $a = urow($uid);
ok('after the sleep: a new day, no nap today, the next nap gives 40% again', $r !== null && (int)$a['game_day'] === 11 && gclock_naps_today($a) === 0 && gclock_nap_pct($a) === 40);
setu($uid, ['energy' => 0]);
game_nap($uid); $a = urow($uid);
ok('the first nap of the new day gives 40%', (int)$a['energy'] === (int)floor($max * 0.4) && (int)$a['nap_day'] === 11 && (int)$a['nap_count'] === 1, (string)$a['energy']);

echo "== hovel, bench and camp naps share the count\n";
$fresh(20);
[$k1, $m1] = gclock_rest($uid, 'home_nap'); $e1 = (int)urow($uid)['energy'];
ok('nap 1 in the hovel: +40%', $k1 && $e1 === (int)floor($max * 0.4), $m1);
ok('...and its message names the energy and the next nap', $m1 === 'You nap a while and feel a little better (+' . (int)floor($max * 0.4) . ' energy). Each nap gives less until you sleep: the next one gives 20%.', $m1);
setu($uid, ['location_id' => $away, 'energy' => 0]);
[$k2, $m2] = gclock_rest($uid, 'bench_nap');
ok('nap 2 on a bench in another village: +20%', $k2 && (int)urow($uid)['energy'] === (int)floor($max * 0.2), $m2);
ok('...its message says it was the last nap today (no "next one gives 10%")', $m2 === 'You nap a while and feel a little better (+' . (int)floor($max * 0.2) . ' energy). That was your last nap today: sleep tonight.', $m2);
$gear = gclock_gear_item_id();
q("INSERT INTO expeditions (user_id, from_id, to_id, route_id, steps_total, step, hp, max_hp, status, started_at, arrive_at) VALUES (?, ?, ?, 1, 4, 1, 10, 10, 'active', ?, ?)", [$uid, $home, $away, now(), now()]);
give_item($uid, $gear, 1);
setu($uid, ['energy' => 0, 'camp_naps' => 0]);
$b3 = urow($uid); $g3 = (int)q_val('SELECT qty FROM user_items WHERE user_id = ? AND item_id = ?', [$uid, $gear]);
[$k3, $m3] = gclock_rest($uid, 'camp_nap');
$a3 = urow($uid);
ok('3.0.04 nap 3 with camping gear on the road is refused with the plain words', !$k3 && $m3 === 'You have napped twice today. Time for a proper sleep tonight.', $m3);
ok('...energy, clock and count unchanged, the gear not taken', (int)$a3['energy'] === (int)$b3['energy'] && (int)$a3['game_minute'] === (int)$b3['game_minute'] && (int)$a3['nap_count'] === 2 && (int)$a3['camp_naps'] === (int)$b3['camp_naps'] && (int)q_val('SELECT qty FROM user_items WHERE user_id = ? AND item_id = ?', [$uid, $gear]) === $g3, json_encode([$a3['energy'], $a3['game_minute'], $a3['nap_count']]));
q("UPDATE expeditions SET status = 'done' WHERE user_id = ?", [$uid]);
q('DELETE FROM user_items WHERE user_id = ? AND item_id = ?', [$uid, $gear]);
// the camp spot of a Trail walk (trail_camp)
set_setting('gnav_on', '1'); set_setting('gnav_tiles', '1'); setting('__reload__');
$all = tc_all();
$plain = (int)q_val('SELECT id FROM routes WHERE id NOT IN (' . implode(',', array_keys(rk_all())) . ") AND kind = 'road' ORDER BY id LIMIT 1");
$camp = $all[$plain];
$walk = function (int $day, int $minute, int $energy) use ($uid, $plain, $camp) {
    q("UPDATE expeditions SET status = 'done' WHERE user_id = ?", [$uid]);
    $r = q_one('SELECT * FROM routes WHERE id = ?', [$plain]);
    q('UPDATE users SET location_id = ?, level = 40, energy = ?, coins = 500, ev_quickwalk = 0, game_day = ?, game_minute = ?, carry_minutes = 0 WHERE id = ?', [$r['a_id'], $energy, $day, $minute, $uid]);
    $u = q_one('SELECT * FROM users WHERE id = ?', [$uid]);
    $to = q_one('SELECT * FROM locations WHERE id = ?', [$r['b_id']]);
    if ($to && !place_known($uid, $to)) unlock_entries($uid, ($to['kind'] === 'village' ? 'village:' : 'landmark:') . $to['slug']);
    start_expedition($u, $plain);
    q('UPDATE users SET game_day = ?, game_minute = ?, energy = ? WHERE id = ?', [$day, $minute, $energy, $uid]);   // setting out took time and energy: the test wants this exact bedtime
    $exp = active_expedition($uid); $exp['encounter'] = null;
    $sc = trail_scene($exp); $sc['st']['sec'] = $camp['sec']; trail_save($sc);
    $sc = trail_scene($exp); $sc['x'] = $camp['x']; $sc['y'] = $camp['y']; trail_save($sc);
    return [q_one('SELECT * FROM users WHERE id = ?', [$uid]), $exp];
};
[$u, $exp] = $walk(30, 600, 20);
$max40 = max_energy($u);
$card = tc_card_html($u, $exp, trail_scene($exp));
ok('the camp card, first nap of the day: "Nap (2 hours, +40% energy)" and "Sleep (a full night)", no warning line', str_contains($card, '<option value="nap">Nap (2 hours, +40% energy)</option>') && str_contains($card, '<option value="sleep">Sleep (a full night)</option>') && !str_contains($card, 'campnote'), $card);
setu($uid, ['energy' => 0]); $u = urow($uid);
[$a1, $t1] = trail_camp($u, $exp, 'nap'); $e1 = (int)urow($uid)['energy'];
ok('camp spot nap 1: +40%', $a1 && $e1 === (int)floor($max40 * 0.4), $t1 . ' ' . $e1);
ok('...the message is true', $t1 === '🏕️ You nap at the camp and feel a little better (+' . $e1 . ' energy). Each nap gives less until you sleep: the next one gives 20%.', $t1);
setu($uid, ['energy' => 0]); $u = urow($uid);
$card = tc_card_html($u, $exp, trail_scene($exp));
ok('the camp card before nap 2: "+20% energy" and the line "Nap 2 today"', str_contains($card, 'Nap (2 hours, +20% energy)') && str_contains($card, '💤 Nap 2 today: each nap gives less until you sleep.'), $card);
[$a2] = trail_camp($u, $exp, 'nap');
ok('camp spot nap 2: +20%', $a2 && (int)urow($uid)['energy'] === (int)floor($max40 * 0.2), (string)urow($uid)['energy']);
// leave the walk, nap at home on the same game day: it is nap 3
q("UPDATE expeditions SET status = 'done' WHERE user_id = ?", [$uid]);
setu($uid, ['location_id' => $home ?: null, 'energy' => 0]);
$b3 = urow($uid);
[$a3, $m3] = gclock_rest($uid, 'home_nap');
ok('3.0.04 then a nap at home the same day is nap 3: refused, nothing changes', !$a3 && $m3 === 'You have napped twice today. Time for a proper sleep tonight.' && (int)urow($uid)['energy'] === (int)$b3['energy'] && (int)urow($uid)['game_minute'] === (int)$b3['game_minute'] && (int)urow($uid)['nap_count'] === 2, $m3);
// 3.0.04: the camp spot is refused too (the walk is not on it any more, so walk again on a day that already has two naps)
[$u, $exp] = $walk(35, 600, 20);
setu($uid, ['energy' => 0, 'nap_day' => 35, 'nap_count' => 2]); $u = urow($uid);
$card = tc_card_html($u, $exp, trail_scene($exp));
ok('the camp card after two naps: the nap option is disabled and the reason is shown', str_contains($card, '<option value="nap" disabled>') && str_contains($card, 'You have napped twice today. Time for a proper sleep tonight.'), $card);
[$a4, $t4] = trail_camp($u, $exp, 'nap'); $z4 = urow($uid);
ok('camp spot nap 3 is refused: plain message, energy, clock and count unchanged', !$a4 && $t4 === 'You have napped twice today. Time for a proper sleep tonight.' && (int)$z4['energy'] === 0 && (int)$z4['game_minute'] === 600 && (int)$z4['nap_count'] === 2, $t4);
$u = urow($uid); $u['game_day'] = 36;
ok('the next game day: naps are allowed again', !gclock_nap_full($u) && gclock_naps_today($u) === 0);
// a camp spot sleep at 03:00
[$u, $exp] = $walk(31, 1620, 20);
setu($uid, ['energy' => 0]); $u = urow($uid);
$card = tc_card_html($u, $exp, trail_scene($exp));
ok('the camp card at 03:00 says the short night before the tap', str_contains($card, '🌙 Short night: you will wake at 06:00 with about 50% of a full rest.') && str_contains($card, '<option value="sleep">Sleep (a short night, about 50% of a full rest)</option>'), $card);
[$s1, $st] = trail_camp($u, $exp, 'sleep'); $a = urow($uid);
ok('camp spot sleep at 03:00: next day 06:00, 50% energy', $s1 && (int)$a['game_day'] === 32 && (int)$a['game_minute'] === 360 && (int)$a['energy'] === (int)floor($max40 * 0.5), json_encode([$a['energy'], $max40]));
ok('...and the message does not say "energy full"', $st === '🏕️ A short night at the camp. A new day, with about 50% of a full rest.', $st);
[$u, $exp] = $walk(33, 1980, 20);
$card = tc_card_html($u, $exp, trail_scene($exp));
ok('the camp card at 09:00 after a night up: no night left', str_contains($card, '🌙 No night left: you will wake at 06:00 on the next day with no energy or health back.') && str_contains($card, 'Sleep (no night left, no energy back)'), $card);
[$u, $exp] = $walk(34, 600, 5);
[$s2, $st2] = trail_camp($u, $exp, 'sleep');
ok('camp spot sleep by day: the full night and the old message', $s2 && (int)urow($uid)['energy'] === $max40 && $st2 === '🏕️ You sleep at the camp under the stars. A new day: energy full.', $st2);
q("UPDATE expeditions SET status = 'done' WHERE user_id = ?", [$uid]);

echo "== nap_shrink: other steps, and off = every nap the same (as before 3.0.01)\n";
cfg(['nap_max_per_day' => '0']);   // 3.0.04: these tests count four naps a day; 0 = no limit
foreach (['' => 'empty', '100' => '"100"'] as $val => $name) {
    cfg(['nap_shrink' => (string)$val]);
    $fresh($val === '' ? 38 : 39);
    $got = [];
    for ($i = 0; $i < 4; $i++) { setu($uid, ['energy' => 0, 'hp' => 1, 'hp_at' => null]); $h0 = $hp(); game_nap($uid); $got[] = [(int)urow($uid)['energy'], $hp() - $h0]; }
    ok("nap_shrink $name: four naps give 40% each, energy and health", $got === array_fill(0, 4, [(int)floor($max * 0.4), (int)ceil($hpMax * 0.4)]), json_encode($got));
    ok("nap_shrink $name: the time is still 4 x 120 minutes and the naps are still counted", (int)urow($uid)['game_minute'] === 600 + 480 && (int)urow($uid)['nap_count'] === 4);
    ok("nap_shrink $name: no shrinking words on the button or in the message", opts($uid)['home_nap']['note'] === '' && str_contains(opts($uid)['home_nap']['label'], '+40% energy') && gclock_rest($uid, 'home_nap')[1] === 'You nap a while and feel a little better (+' . (int)floor($max * 0.4) . ' energy).');
}
cfg(['nap_shrink' => '100, 75,0']);
$fresh(41);
$got = [];
for ($i = 0; $i < 4; $i++) { setu($uid, ['energy' => 0]); game_nap($uid); $got[] = (int)urow($uid)['energy']; }
ok('nap_shrink "100, 75,0": 40%, 30%, 0%, 0% (the last value repeats)', $got === [(int)floor($max * 0.4), (int)floor($max * 0.3), 0, 0], json_encode($got));
cfg(['nap_shrink' => null, 'nap_energy_pct' => '50']);
$fresh(42);
$got = [];
for ($i = 0; $i < 3; $i++) { setu($uid, ['energy' => 0]); game_nap($uid); $got[] = (int)urow($uid)['energy']; }
ok('nap_energy_pct 50 with the default steps: 50%, 25%, 13% (12.5 rounds to 13)', $got === [(int)floor($max * 0.5), (int)floor($max * 0.25), (int)floor($max * 13 / 100)], json_encode($got));
cfg(['nap_energy_pct' => null, 'nap_max_per_day' => null]);

echo "== 3.0.04 never-sleep loop: at most 2 naps a game day (setting nap_max_per_day)\n";
ok('nap_max_per_day is a setting, default 2', (setting('nap_max_per_day') === '2' || setting('nap_max_per_day') === '') && gclock_nap_limit() === 2 && (settings_schema()['nap_max_per_day']['default'] ?? null) === '2');
$fresh(50, 600, 0);
[$n1] = gclock_rest($uid, 'home_nap'); setu($uid, ['energy' => 0]);
[$n2] = gclock_rest($uid, 'home_nap'); setu($uid, ['energy' => 0]);
ok('two naps in one game day are fine', $n1 && $n2 && (int)urow($uid)['nap_count'] === 2);
$b = urow($uid);
[$n3, $m3] = gclock_rest($uid, 'home_nap'); $a = urow($uid);
ok('the third is refused with the plain words', !$n3 && $m3 === 'You have napped twice today. Time for a proper sleep tonight.', $m3);
ok('...energy, clock, day, count and health unchanged', (int)$a['energy'] === (int)$b['energy'] && (int)$a['game_minute'] === (int)$b['game_minute'] && (int)$a['game_day'] === 50 && (int)$a['nap_count'] === 2 && $a['hp'] === $b['hp']);
[$n4, $m4] = gclock_rest($uid, 'bench_nap');
ok('a bench nap is refused too (not offered at home, so the plain refusal)', !$n4);
ok('...and the options list says it, nap button off with the reason', opts($uid)['home_nap']['ok'] === false && opts($uid)['home_nap']['why'] === $m3 && opts($uid)['home_sleep']['ok'] === true);
$s1 = urow($uid); $s1['energy'] = 0;
[$sk] = gclock_rest($uid, 'home_sleep'); $a = urow($uid);
ok('a proper sleep still works and starts the next game day', $sk && (int)$a['game_day'] === 51 && gclock_naps_today($a) === 0 && !gclock_nap_full($a));
setu($uid, ['energy' => 0]);
[$n5] = gclock_rest($uid, 'home_nap');
ok('next game day: a nap is allowed again', $n5 && (int)urow($uid)['nap_count'] === 1 && (int)urow($uid)['nap_day'] === 51);
setu($uid, ['nap_day' => 49, 'nap_count' => 2]);
ok('a count left over from an earlier game day does not block', !gclock_nap_full(urow($uid)) && gclock_naps_today(urow($uid)) === 0);
cfg(['nap_max_per_day' => '1']); $fresh(52, 600, 0);
[$o1] = gclock_rest($uid, 'home_nap'); setu($uid, ['energy' => 0]); [$o2, $om2] = gclock_rest($uid, 'home_nap');
ok('setting 1: the second nap is refused ("once")', $o1 && !$o2 && $om2 === 'You have napped once today. Time for a proper sleep tonight.', $om2);
cfg(['nap_max_per_day' => '0']); $fresh(53, 600, 0);
$many = 0; for ($i = 0; $i < 4; $i++) { setu($uid, ['energy' => 0]); $many += gclock_rest($uid, 'home_nap')[0] ? 1 : 0; }
ok('setting 0: no limit (four naps)', $many === 4 && !gclock_nap_full(urow($uid)));
cfg(['nap_max_per_day' => null]);

echo "== short night: the share of a full rest by bedtime\n";
$times = ['22:30' => [1350, 100], '00:00' => [1440, 100], '01:00' => [1500, 83], '03:00' => [1620, 50], '05:00' => [1740, 16], '06:00' => [1800, 0], '09:00' => [1980, 0]];
$day = 50;
foreach ($times as $clock => [$minute, $pct]) {
    ok("bed at $clock: the share is $pct%", gclock_sleep_share($minute) === $pct && gclock_sleep_pct($minute) === $pct, (string)gclock_sleep_share($minute));
    $fresh($day, $minute, 0);
    $h0 = $hp();
    $r = game_sleep($uid); $a = urow($uid);
    ok("bed at $clock: wakes at 06:00 of the next game day", $r !== null && (int)$a['game_day'] === $day + 1 && (int)$a['game_minute'] === 360 && $r['game_day'] === $day + 1 && $r['game_minute'] === 360, json_encode($r));
    ok("bed at $clock: energy 0 -> " . (int)floor($max * $pct / 100) . " of $max", (int)$a['energy'] === (int)floor($max * $pct / 100) && $r['share'] === $pct && $r['pct'] === $pct, (string)$a['energy']);
    $wantHp = $pct >= 100 ? $hpMax - 1 : ($pct > 0 ? (int)ceil($hpMax * $pct / 100) : 0);
    ok("bed at $clock: health +" . $wantHp . " of $hpMax", $hp() - $h0 === min($hpMax - 1, $wantHp), (string)($hp() - $h0));
    $day += 2;
}
ok('the minutes between: 00:01 is 99%, 05:59 is 0%, 06:00 in the morning of a day (minute 360) is a whole day ahead of the next 06:00 = 100%', gclock_sleep_share(1441) === 99 && gclock_sleep_share(1799) === 0 && gclock_sleep_share(360) === 100 && gclock_sleep_share(1320) === 100);

echo "== a short night never lowers energy\n";
foreach ([[1620, 50], [1800, 0], [1980, 0]] as [$minute, $pct]) {
    $keep = (int)floor($max * 0.8);
    $fresh($day, $minute, $keep);
    game_sleep($uid); $a = urow($uid);
    ok("bed at minute $minute ($pct%) with 80% energy: energy stays 80%, the day still moves on", (int)$a['energy'] === $keep && (int)$a['game_day'] === $day + 1 && (int)$a['game_minute'] === 360, (string)$a['energy']);
    $day += 2;
}
$fresh($day, 1980, 3); setu($uid, ['hp' => 2]);
game_sleep($uid);
ok('bed at 09:00: energy and health unchanged (3 energy, 2 health)', (int)urow($uid)['energy'] === 3 && $hp() === 2, urow($uid)['energy'] . '/' . $hp());
$day += 2;

echo "== the place's share times the night's share (bench 30%)\n";
ok('bench by day 30%, at 01:00 25%, at 03:00 15%, at 05:00 5%, at 06:00 0%', gclock_sleep_pct(600, 30) === 30 && gclock_sleep_pct(1500, 30) === 25 && gclock_sleep_pct(1620, 30) === 15 && gclock_sleep_pct(1740, 30) === 5 && gclock_sleep_pct(1800, 30) === 0, json_encode([gclock_sleep_pct(1500, 30), gclock_sleep_pct(1740, 30)]));
$fresh($day, 1620, 0); setu($uid, ['location_id' => $away, 'coins' => 500]);
$o = opts($uid);
ok('in a town at 03:00: the bench says 15% and the short night', $o['bench']['cost'] === 'free, only 15% energy back' && $o['bench']['note'] === 'Short night on a bench: you will wake at 06:00 with about 15% of a full rest.' && $o['bench']['pct'] === 15, json_encode($o['bench']));
ok('...the inn room says 50% before you pay', $o['inn_pay']['note'] === 'Short night: you will wake at 06:00 with about 50% of a full rest.' && $o['inn_pay']['pct'] === 50, json_encode($o['inn_pay']));
ok('...the inn chores take 3 hours first, so no night is left, and it says so', $o['inn_chores']['note'] === 'No night left: you will wake at 06:00 on the next day with no energy or health back.' && $o['inn_chores']['pct'] === 0, json_encode($o['inn_chores']));
ok('...the effect line under the bench shows the real energy', str_contains(gclock_option_effect(urow($uid), $o['bench']), 'energy 0 → ' . (int)floor($max * 0.15) . ' '), gclock_option_effect(urow($uid), $o['bench']));
[$k, $m] = gclock_rest($uid, 'bench'); $a = urow($uid);
ok('bench at 03:00: next day, 15% energy', $k && (int)$a['game_day'] === $day + 1 && (int)$a['energy'] === (int)floor($max * 0.15), (string)$a['energy']);
ok('...and a true message', $m === 'A short night on the bench. A new day, with about 15% of a full rest.', $m);
$day += 2;
$fresh($day, 1620, 0); setu($uid, ['location_id' => $away, 'coins' => 500]);
$fee = gclock_inn_fee($uid);
[$k, $m] = gclock_rest($uid, 'inn_pay'); $a = urow($uid);
ok('a paid inn bed at 03:00: the fee is taken, 50% energy, no refund', $k && (int)$a['coins'] === 500 - $fee && (int)$a['energy'] === (int)floor($max * 0.5), json_encode([$a['coins'], $a['energy']]));
ok('...and a true message', $m === 'A short night in a proper bed. A new day, with about 50% of a full rest.', $m);
$day += 2;
$fresh($day, 1320, 0); setu($uid, ['location_id' => $away]);   // 22:00 + 3 h of chores = bed at 01:00
ok('inn chores at 22:00: the option says 83% (bed at 01:00)', opts($uid)['inn_chores']['pct'] === 83 && opts($uid)['inn_chores']['note'] === 'Short night: you will wake at 06:00 with about 83% of a full rest.');
[$k, $m] = gclock_rest($uid, 'inn_chores'); $a = urow($uid);
ok('...and the sleep gives 83%', $k && (int)$a['energy'] === (int)floor($max * 0.83) && $m === 'A short night after the chores. A new day, with about 83% of a full rest.', $a['energy'] . ' ' . $m);
$day += 2;
$fresh($day, 600, 0); setu($uid, ['location_id' => $away, 'coins' => 500]);
$o = opts($uid);
ok('by day nothing changes: no notes, bench 30%, the old messages', $o['bench']['cost'] === 'free, only 30% energy back' && !array_filter(array_column($o, 'note')) && $o['inn_pay']['pct'] === 100 && $o['bench']['pct'] === 30, json_encode(array_column($o, 'note')));
[$k, $m] = gclock_rest($uid, 'bench');
ok('bench by day: 30% and "A stiff night on the bench. A new day, a little rested."', (int)urow($uid)['energy'] === (int)floor($max * 0.3) && $m === 'A stiff night on the bench. A new day, a little rested.', $m);
$day += 2;

echo "== work carried over still starts the morning\n";
$fresh($day, 1620, 0); setu($uid, ['carry_minutes' => 90]);
$r = game_sleep($uid); $a = urow($uid);
ok('bed at 03:00 with 90 minutes of carried work: wakes at 07:30, carry cleared, 50% energy', (int)$a['game_minute'] === 450 && (int)$a['carry_minutes'] === 0 && (int)$a['game_day'] === $day + 1 && (int)$a['energy'] === (int)floor($max * 0.5) && $r['game_minute'] === 450, json_encode($r));
$day += 2;
$fresh($day, 600, 0); setu($uid, ['carry_minutes' => 60]);
game_sleep($uid); $a = urow($uid);
ok('bed by day with 60 minutes carried: 07:00, full energy', (int)$a['game_minute'] === 420 && (int)$a['energy'] === $max);
$day += 2;

echo "== sleep_full_hours: 0 = every sleep is a full rest (as before 3.0.01); other values\n";
cfg(['sleep_full_hours' => '0']);
foreach ([1350, 1500, 1620, 1800, 1980] as $minute) {
    $fresh($day, $minute, 0);
    $r = game_sleep($uid); $a = urow($uid);
    ok("setting 0, bed at minute $minute: full energy, full health, next day 06:00", (int)$a['energy'] === $max && $hp() === $hpMax && (int)$a['game_day'] === $day + 1 && (int)$a['game_minute'] === 360 && $r['share'] === 100);
    $day += 2;
}
$fresh($day, 1980, 0);
ok('setting 0: no note on any button, and the old message', opts($uid)['home_sleep']['note'] === '' && gclock_sleep_note(1980) === '' && gclock_rest($uid, 'home_sleep')[1] === 'You sleep soundly. A new day: energy full.');
$day += 2;
cfg(['sleep_full_hours' => '8']);
ok('setting 8: bed at 22:00 is 100%, 00:00 is 75%, 02:00 is 50%', gclock_sleep_share(1320) === 100 && gclock_sleep_share(1440) === 75 && gclock_sleep_share(1560) === 50);
cfg(['sleep_full_hours' => null]);

echo "== the words on the rest buttons at home\n";
$fresh($day, 600, 0);
$o = opts($uid);
ok('by day: "Sleep in your hovel", no note; "Nap in your hovel (2 h, +40% energy)", no note', $o['home_sleep']['label'] === 'Sleep in your hovel' && $o['home_sleep']['note'] === '' && $o['home_nap']['label'] === 'Nap in your hovel (2 h, +40% energy)' && $o['home_nap']['note'] === '' && $o['home_nap']['pct'] === 40, json_encode($o));
ok('...the nap effect line: energy 0 -> 40%', str_contains(gclock_option_effect(urow($uid), $o['home_nap']), 'energy 0 → ' . (int)floor($max * 0.4) . ' (+' . (int)floor($max * 0.4) . ')'), gclock_option_effect(urow($uid), $o['home_nap']));
game_nap($uid); setu($uid, ['energy' => 0]);
$o = opts($uid);
ok('after one nap: "(2 h, +20% energy)" and "Nap 2 today: each nap gives less until you sleep."', $o['home_nap']['label'] === 'Nap in your hovel (2 h, +20% energy)' && $o['home_nap']['note'] === 'Nap 2 today: each nap gives less until you sleep.' && $o['home_nap']['pct'] === 20, json_encode($o['home_nap']));
ok('...the nap effect line: energy 0 -> 20%', str_contains(gclock_option_effect(urow($uid), $o['home_nap']), 'energy 0 → ' . (int)floor($max * 0.2) . ' (+' . (int)floor($max * 0.2) . ')'), gclock_option_effect(urow($uid), $o['home_nap']));
game_nap($uid); setu($uid, ['energy' => 0]);
$o = opts($uid);
ok('3.0.04 after two naps: the nap button is off, with the reason (and no shrinking note)', $o['home_nap']['ok'] === false && $o['home_nap']['why'] === 'You have napped twice today. Time for a proper sleep tonight.' && $o['home_nap']['note'] === '' && $o['home_sleep']['ok'] === true, json_encode($o['home_nap']));
$day += 2;
foreach (['01:00' => [1500, 'Short night: you will wake at 06:00 with about 83% of a full rest.', 83], '03:00' => [1620, 'Short night: you will wake at 06:00 with about 50% of a full rest.', 50], '05:00' => [1740, 'Short night: you will wake at 06:00 with about 16% of a full rest.', 16],
    '06:00' => [1800, 'No night left: you will wake at 06:00 on the next day with no energy or health back.', 0], '09:00' => [1980, 'No night left: you will wake at 06:00 on the next day with no energy or health back.', 0]] as $clock => [$minute, $note, $pct]) {
    $fresh($day, $minute, 0);
    $o = opts($uid);
    ok("home sleep at $clock says: $note", $o['home_sleep']['note'] === $note && $o['home_sleep']['pct'] === $pct && $o['home_sleep']['ok'] === true, json_encode($o['home_sleep']));
    ok("...its effect line: energy 0 -> " . (int)floor($max * $pct / 100), str_contains(gclock_option_effect(urow($uid), $o['home_sleep']), 'energy 0 → ' . (int)floor($max * $pct / 100) . ' (+'), gclock_option_effect(urow($uid), $o['home_sleep']));
    [$k, $m] = gclock_rest($uid, 'home_sleep');
    $wantMsg = $pct > 0 ? 'A short night in bed. A new day, with about ' . $pct . '% of a full rest.' : 'You lay down in bed with no night left. A new day, but no energy or health back.';
    ok("...and afterwards: $wantMsg", $k && $m === $wantMsg && !str_contains($m, 'energy full'), $m);
    $day += 2;
}
foreach ([1350, 1440] as $minute) {
    $fresh($day, $minute, 0);
    [$k, $m] = gclock_rest($uid, 'home_sleep');
    ok("home sleep at minute $minute: no note before, 'You sleep soundly. A new day: energy full.' after, and it is true", $k && $m === 'You sleep soundly. A new day: energy full.' && (int)urow($uid)['energy'] === $max, $m);
    $day += 2;
}
foreach (array_merge(array_column(gclock_rest_options(urow($uid)), 'note'), [gclock_sleep_note(1620), gclock_sleep_note(1900), gclock_sleep_note(1620, 30), gclock_nap_ladder_text(), gclock_sleep_text(['share' => 50, 'pct' => 50], 'x', 'in bed'), gclock_nap_text(['gain' => 3, 'pct' => 40, 'next_pct' => 20], 'You nap')]) as $t) if (str_contains($t, '—') || str_contains($t, '–')) { ok('no long dashes in the new texts', false, $t); }
ok('the nap rule in words (guide)', gclock_nap_ladder_text() === '40% of your energy bar for the first nap of a day, then 20%. At most 2 naps a day. A sleep starts the count again', gclock_nap_ladder_text());

echo "== Wren's tour: the sleep step\n";
$ss = tour_sleep_step();
$fresh($day, 600, 2); setu($uid, ['tour_step' => $ss, 'tour_ask' => 0]);
ok('a new gnome on the sleep step is up before midnight: a full rest is on offer, no warning', $ss > 0 && opts($uid)['home_sleep']['note'] === '' && opts($uid)['home_sleep']['pct'] === 100);
[$k, $m] = gclock_rest($uid, 'home_sleep'); $a = urow($uid);
ok('the sleep moves the tour on, with full energy as Wren says', $k && (int)$a['tour_step'] === $ss + 1 && (int)$a['energy'] === $max && $m === 'You sleep soundly. A new day: energy full.', $a['tour_step'] . ' ' . $m);
$day += 2;
$fresh($day, 1980, 2); setu($uid, ['tour_step' => $ss, 'tour_ask' => 0]);
[$k] = gclock_rest($uid, 'home_sleep');
ok('even a sleep after 06:00 is allowed and moves the tour on (never stuck)', $k && (int)urow($uid)['tour_step'] === $ss + 1 && (int)urow($uid)['game_day'] === $day + 1);
setu($uid, ['tour_step' => 0, 'tour_ask' => 0]);
$day += 2;

echo "== the Almanac pages (new world and an old world)\n";
ensure_almanac_pages_2644();
$pg = fn(string $t): string => (string)q_val("SELECT body FROM encyclopedia_entries WHERE chapter = 'General' AND title = ?", [$t]);
$sleepPg = $pg('Sleeping and the game day'); $restPg = $pg('Resting away from home');
ok('"Sleeping and the game day" tells the short night and the shrinking naps', str_contains($sleepPg, 'bed at 01:00 gives about 83% of a full rest, 03:00 about half, 05:00 about 16%, and from 06:00 on nothing') && str_contains($sleepPg, 'about 40% of your bar for the first and 20% for the second. Two naps a day is the most: after that, sleep.') && !str_contains($sleepPg, 'and fills your energy. Sleep as often'), $sleepPg);
ok('"Resting away from home" points to it', str_contains($restPg, 'A late bedtime gives less in every bed, paid or free'), $restPg);
// an old world: the pages hold the old sentences
$oldSleep = $sleepPg; $oldRest = $restPg;
foreach (ALMANAC_SLEEP_3001 as [$title, $old, $new]) { if ($title === 'Sleeping and the game day') $oldSleep = str_replace($new, $old, $oldSleep); else $oldRest = str_replace($new, $old, $oldRest); }
ok('(the old texts are different from the new ones)', $oldSleep !== $sleepPg && $oldRest !== $restPg && str_contains($oldSleep, 'give back some energy (about 40%).') && str_contains($oldSleep, 'moves you to the next morning and fills your energy.'));
q("UPDATE encyclopedia_entries SET body = ? WHERE chapter = 'General' AND title = 'Sleeping and the game day'", [$oldSleep]);
q("UPDATE encyclopedia_entries SET body = ? WHERE chapter = 'General' AND title = 'Resting away from home'", [$oldRest]);
ok('the boot step ran on this world (marker almanac_sleep_3001)', setting('almanac_sleep_3001') === '1');
cfg(['almanac_sleep_3001' => null]);
ensure_almanac_sleep_3001(); setting('__reload__');
ok('old world: the step puts the new sentences in, and sets its marker', $pg('Sleeping and the game day') === $sleepPg && $pg('Resting away from home') === $restPg && setting('almanac_sleep_3001') === '1');
cfg(['almanac_sleep_3001' => null]);
ensure_almanac_sleep_3001(); setting('__reload__');
ok('run again: nothing is added twice', $pg('Sleeping and the game day') === $sleepPg && $pg('Resting away from home') === $restPg);
$edited = 'The game keeper wrote this page anew. Naps are nice.';
q("UPDATE encyclopedia_entries SET body = ? WHERE chapter = 'General' AND title = 'Sleeping and the game day'", [$edited]);
cfg(['almanac_sleep_3001' => null]);
ensure_almanac_sleep_3001(); setting('__reload__');
ok('a page the game keeper rewrote is left alone', $pg('Sleeping and the game day') === $edited);
q("UPDATE encyclopedia_entries SET body = ? WHERE chapter = 'General' AND title = 'Sleeping and the game day'", [$sleepPg]);

$fresh($day, 600, 5);
setu($uid, ['nap_day' => null, 'nap_count' => 0, 'hp' => null, 'level' => $lvl0]);
echo $fails ? "$fails FAILED\n" : "ok\n";
exit($fails ? 1 : 0);
