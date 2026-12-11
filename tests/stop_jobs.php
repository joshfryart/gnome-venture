<?php
// Stop jobs (claude/plan-stop-jobs.md): includes/stop_jobs.php and its hooks in stops.php, stop_marks.php, repair_needs.php, rebuild.php, trail_sights_v2.php.
// All 166 stops (menu row, job row, the fixed pool); market towns and the hub untouched; bring (needs, all or nothing, empty need, free crates);
// work (once a game day, closing time, energy, units on a win and a miss, stage and bar after each step); the latch at stage 3 with its perk;
// acts and Sights no longer feed Repairs, the Larder / Cheer multiplier; the round bonus; an open and a ruined haven; the old-world cases of
// section 7; switch off = as before; double submit. Run by stop_jobs.sh: php tests/stop_jobs.php GAME   (a walk.sh install with the default settings)
$_SERVER['SCRIPT_NAME'] = '/here.php';
define('GV_TEST_NO_CALENDAR', true);   // a calendar day would double the bar points
define('GV_TEST_MARK_ROLL', true);     // $GLOBALS['gv_test_mark_roll'] decides a chance mark that is held (section 8g)
define('GV_TEST_JOB_ROLL', true);      // $GLOBALS['gv_test_job_roll'] decides a work session's roll
require $argv[1] . '/includes/bootstrap.php';
foreach (['adventure', 'stops', 'local', 'stop_marks', 'stop_folk', 'stop_art', 'repair_needs', 'rebuild', 'trail_sights'] as $f) require_once APP_ROOT . '/includes/' . $f . '.php';
$fails = 0;
function ok(string $what, bool $cond, string $extra = ''): void { global $fails; echo ($cond ? 'ok   ' : 'FAIL ') . $what . ($cond ? '' : "  ($extra)") . "\n"; if (!$cond) $fails++; }
function setg(string $k, string $v): void { set_setting($k, $v); setting('__reload__'); }
$_SESSION = [];
foreach (['stop_marks_open' => '1', 'stop_jobs_on' => '1', 'stop_job_bar_pct' => '125', 'stop_art_states_open' => '1', 'repair_items_on' => '1', 'repair_free_gates' => '4', 'mark_decay' => '0',
    'mark_round' => '5', 'game_clock_on' => '1', 'maplewold_side_quests_open' => '0'] as $k => $v) setg($k, $v);
if (setting('stop_art_types_done') !== '1') stop_art_types_sync();   // what the next page load does with these settings on: each village takes its catalogue stop type
stop_types(true); stop_acts(true);
ok('includes/stop_jobs.php is loaded with stops.php', function_exists('stop_job_state') && function_exists('stop_job_bring') && function_exists('stop_job_work') && stop_jobs_on());
$uid = (int)q_val("SELECT id FROM users WHERE username = 'sprout'");
$U = function () use ($uid): array { $u = q_one('SELECT * FROM users WHERE id = ?', [$uid]); $GLOBALS['CURRENT_USER'] = $u; return $u; };
$home0 = (int)$U()['home_village_id'];
q("DELETE FROM expeditions WHERE user_id = ? AND status = 'active'", [$uid]);
$L = fn(string $slug): array => q_one('SELECT * FROM locations WHERE slug = ?', [$slug]);
$vil = function (string $code, int $skip = 0) use ($home0): array {
    return q("SELECT l.* FROM locations l JOIN regions g ON g.id = l.region_id WHERE g.code = ? AND l.kind = 'village' AND l.id <> ? ORDER BY l.id", [$code, $home0])->fetchAll()[$skip];
};
$item = fn(string $slug) => (int)q_val('SELECT id FROM items WHERE slug = ?', [$slug]);
$qty = fn(string $slug) => (int)q_val('SELECT qty FROM user_items WHERE user_id = ? AND item_id = ?', [$uid, $item($slug)]);
$setq = function (string $slug, int $n) use ($uid, $item): void {
    q('DELETE FROM user_items WHERE user_id = ? AND item_id = ?', [$uid, $item($slug)]);
    if ($n > 0) give_item($uid, $item($slug), $n);
};
$prog = fn(array $l, string $k): ?int => repair_prog_n($uid, (int)$l['id'], $k);
$setp = function (array $l, string $k, int $n, array $d = []) use ($uid): void { stop_prog_set($uid, (int)$l['id'], $k, $n, $d); };
$setbar = function (array $l, int $n, string $bar = 'repairs') use ($uid): void { stop_prog_set($uid, (int)$l['id'], 'meter:' . $bar, $n, ['d' => gclock_my_date(), 'mk' => 1]); };
$bar = function (array $l, string $b = 'repairs') use ($uid): int { mark_latched($uid, (int)$l['id'], true); return mark_bar_get($uid, (int)$l['id'], $b); };
$latched = fn(array $l, string $b = 'repairs'): bool => isset(mark_latched($uid, (int)$l['id'], true)[$b]);
$job = fn(array $l): array => [(int)$prog($l, 'job:stage'), (int)$prog($l, 'job:brought'), (int)$prog($l, 'job:units')];
$reset = function () use ($uid, $U): void {
    $had = q('SELECT DISTINCT location_id FROM stop_marks WHERE user_id = ?', [$uid])->fetchAll(PDO::FETCH_COLUMN);
    foreach (['stop_marks', 'stop_prog', 'stop_log', 'landmark_rebuilds', 'stop_friend'] as $t) q("DELETE FROM $t WHERE user_id = ?", [$uid]);
    foreach ($had as $lid) mark_latched($uid, (int)$lid, true);   // the per-request latch cache must not remember a deleted row
    $r = &repair_req(); $r = ['lines' => [], 'held' => []];
    mark_held($uid, true);
    stop_art_reset();
    q('UPDATE users SET energy = 30, game_minute = 600, carry_minutes = 0 WHERE id = ?', [$uid]);
    $U();
};
$noFree = function () use ($uid): void { if (!repair_prog_insert($uid, 0, 'gatefree', 99, ['old' => 0])) q('UPDATE stop_prog SET n = 99 WHERE user_id = ? AND location_id = 0 AND k = ?', [$uid, 'gatefree']); };
$nextDay = function () use ($uid, $U): void { q('UPDATE users SET game_day = game_day + 1, game_minute = 600, energy = 30, carry_minutes = 0 WHERE id = ?', [$uid]); $U(); };
$roll = function (?bool $win): void { if ($win === null) unset($GLOBALS['gv_test_job_roll']); else $GLOBALS['gv_test_job_roll'] = $win; };
$logAct = function (array $l, array $a) use ($uid): void {
    db_insert('stop_log', ['user_id' => $uid, 'location_id' => (int)$l['id'], 'visit_key' => 't' . substr(md5((string)$a['slug'] . microtime()), 0, 12), 'day' => gclock_my_date(), 'act' => (string)$a['slug'], 'kind' => (string)$a['kind'], 'note' => '', 'at' => now()]);
};
$slugs = fn(array $rows): array => array_map('strval', array_column($rows, 'slug'));
$stamp = function (array $l) use ($uid): void { if (!q_val('SELECT 1 FROM stop_stamps WHERE user_id = ? AND location_id = ?', [$uid, (int)$l['id']])) db_insert('stop_stamps', ['user_id' => $uid, 'location_id' => (int)$l['id'], 'first_at' => now(), 'visits' => 1]); };
$mender = fn(array $l): int => (int)q_val('SELECT id FROM stop_folk WHERE location_id = ? AND active = 1 ORDER BY slot LIMIT 1', [(int)$l['id']]);
$friend = fn(array $l): int => (int)q_val('SELECT points FROM stop_friend WHERE user_id = ? AND folk_id = ?', [$uid, $mender($l)]);
$RETIRED = ['lore', 'gossip', 'collect', 'tend', 'craft', 'thread'];
$ANSWER = ['mend_board', 'tidy_yard', 'fill_shelf', 'hang_lanterns', 'host_table'];
$ALLOWED = array_merge(STOP_JOB_ACT_KINDS, STOP_JOB_SERVICE_KINDS);

echo "== the 166 stops: menu row, job row, the fixed pool\n";
$stops = json_decode((string)file_get_contents(__DIR__ . '/../claude/stop-jobs-stops.json'), true) ?: [];
$menu = stop_menu(); $jobs = stop_jobs_data(); $sgAll = stop_sig_slugs(); $acts = stop_acts();
ok('data: 166 menu rows, 166 job rows, 130 sg_ acts, all in stop_acts', count($menu) === 166 && count($jobs) === 166 && count($sgAll) === 130 && !array_diff(array_keys($sgAll), array_keys($acts)), count($menu) . ' / ' . count($jobs) . ' / ' . count($sgAll) . ' / missing ' . count(array_diff(array_keys($sgAll), array_keys($acts))));
$n = 0; $bad = []; $sigUse = []; $jrn = []; $cnt = ['special_now' => 0, 'special_later' => 0, 'ruined' => 0, 'haven' => 0];
foreach ($stops as $code => $list) foreach ($list as $s) {
    $n++;
    $w = (string)$s['slug'];
    $l = $L($w);
    if (!$l) { $bad[] = "$w: no such location"; continue; }
    if (!isset($menu[$w]) || !isset($jobs[$w])) { $bad[] = "$w: no menu or job row"; continue; }
    if (!stop_job_place($l)) { $bad[] = "$w: not a job place"; continue; }
    if (stop_type_of($l) !== $s['type'] || stop_region_code($l) !== $code) $bad[] = "$w: type/region " . stop_type_of($l) . '/' . stop_region_code($l);
    $sigUse[$menu[$w]['sig']] = ($sigUse[$menu[$w]['sig']] ?? 0) + 1;
    $pool = stop_pool($l, null, $uid);
    if (array_keys($pool) !== ['offer', 'later', 'tiers', 'happening']) $bad[] = "$w: pool shape";
    $offer = array_column($pool['offer'], null, 'slug');
    $sig = $offer[$menu[$w]['sig']] ?? null;
    if (!$sig) { $bad[] = "$w: signature {$menu[$w]['sig']} not in offer"; continue; }
    if (!in_array($sig['kind'], STOP_JOB_ACT_KINDS, true) || ($sig['job_slot'] ?? '') !== 'signature') $bad[] = "$w: signature kind {$sig['kind']}";
    foreach ($offer as $sl => $a) {
        if (!in_array($a['kind'], $ALLOWED, true)) $bad[] = "$w: kind {$a['kind']} in offer ($sl)";
        if (in_array($a['kind'], $RETIRED, true) || in_array($sl, $ANSWER, true)) $bad[] = "$w: retired act $sl in offer";
        if (isset($sgAll[$sl]) && $sl !== $menu[$w]['sig'] && $sl !== $menu[$w]['special']) $bad[] = "$w: sg_ act $sl of another stop";
        if (($a['job_slot'] ?? '') === 'journey') { $jrn[$sl][] = $w; continue; }   // review: an act an open Journey step asks for by name (stop_job_journey_acts; its own block is near the end of this file)
        if (in_array($a['kind'], STOP_JOB_ACT_KINDS, true) && $sl !== $menu[$w]['sig'] && $sl !== $menu[$w]['special']) $bad[] = "$w: a second act $sl in offer";
    }
    foreach ($pool['later'] as $a) if ($a['slug'] !== $menu[$w]['special']) $bad[] = "$w: later holds {$a['slug']}";
    if ($menu[$w]['special'] !== '') {
        $in = isset($offer[$menu[$w]['special']]); $lt = in_array($menu[$w]['special'], $slugs($pool['later']), true);
        if (!($in xor $lt)) $bad[] = "$w: special {$menu[$w]['special']} must be in offer or in later";
        elseif ($in !== stop_cond_ok((string)$acts[$menu[$w]['special']]['cond'], stop_now($l))) $bad[] = "$w: special on offer at the wrong time";
        $cnt[$in ? 'special_now' : 'special_later']++;
    }
    $st = stop_job_state($U(), $l);
    if (!$st || $st['thing'] !== $jobs[$w]['thing']) { $bad[] = "$w: no job state"; continue; }
    if ($l['kind'] === 'haven') $cnt['haven']++;
    if ($st['landmark']) { $cnt['ruined']++; if ((int)$s['ruined'] !== 1) $bad[] = "$w: landmark state at an open haven"; continue; }
    if ((int)$s['ruined'] === 1) $bad[] = "$w: a ruined haven without the landmark state";
    if ($st['task'] === '' || count($st['approaches']) < 2 || count($st['approaches']) > 3 || $st['units_need'] !== STOP_JOB_TIERS[$st['tier']][0] * 2) $bad[] = "$w: job state task / approaches / units";
}
ok("all $n stops: a job place, the signature on offer, only allowed kinds, no retired act, the special now or later, a job state", $n === 166 && !$bad, implode(' | ', array_slice($bad, 0, 6)));
ok('the only other acts on offer are those an open Journey step asks for by name (r_na_owl_hoot, at Maplewold towers and shrines)', !array_diff(array_keys($jrn), stop_job_journey_acts($uid)) && array_keys($jrn) <= ['r_na_owl_hoot']
    && !array_filter($jrn['r_na_owl_hoot'] ?? [], fn($sl) => !str_contains($sl, '-na-')) && count($jrn['r_na_owl_hoot'] ?? []) <= 4, json_encode($jrn));
ok('each signature is used by exactly one stop', count($sigUse) === 166 && max($sigUse ?: [0]) === 1);
ok('18 havens, 6 of them ruined (the landmark state)', $cnt['haven'] === 18 && $cnt['ruined'] === 6, json_encode($cnt));
echo "     specials on offer now: {$cnt['special_now']}, at another time: {$cnt['special_later']}\n";
$reset();

echo "== market towns and the hub never take the new path\n";
$market = q_one("SELECT * FROM locations WHERE kind = 'market' ORDER BY id LIMIT 1");
$hub = q_one("SELECT * FROM locations WHERE kind = 'hub' ORDER BY id LIMIT 1");
$allMarkets = q("SELECT * FROM locations WHERE kind = 'market' ORDER BY id")->fetchAll();
ok('no market town and no hub is a job place', !array_filter($allMarkets, fn($m) => stop_job_place($m)) && $hub && !stop_job_place($hub) && stop_job_state($U(), $market) === null);
$now = stop_now($market);
$on = stop_pool($market, $now, $uid);
setg('stop_jobs_on', '0');
$off = stop_pool($market, $now, $uid);
setg('stop_jobs_on', '1');
ok('the pool at a market town is the same with the switch on and off', $slugs($on['offer']) === $slugs($off['offer']) && $slugs($on['later']) === $slugs($off['later']) && $slugs($on['tiers']) === $slugs($off['tiers']) && count($on['offer']) > 0);
$sgIn = [];
foreach ($allMarkets as $m) { $p = stop_pool($m, null, $uid); foreach (array_merge($p['offer'], $p['later'], $p['tiers']) as $a) if (isset($sgAll[(string)$a['slug']])) $sgIn[] = $m['slug'] . ':' . $a['slug']; }
ok('no sg_ act at any market town (offer, later, tiers)', !$sgIn, implode(' ', array_slice($sgIn, 0, 5)));
ok('a market town still offers the old kinds (not only the four)', (bool)array_diff(array_column($on['offer'], 'kind'), $ALLOWED) || count($on['offer']) >= 4, implode(',', array_column($on['offer'], 'kind')));
ok('local_do at a market town: no job', local_do($U(), $market, '_job_work', ['opt' => 0])[0] === false && local_do($U(), $market, '_job_bring', [])[0] === false);
$setbar($market, 30);
ok('a market town: Repairs still moves from mark_bar_add', mark_bar_add($uid, $market, 'repairs', 10)[0] === 40);
$reset();

echo "== the tier table\n";
ok('STOP_JOB_TIERS as the plan', STOP_JOB_TIERS === [1 => [1, 60, 1], 2 => [2, 60, 1], 3 => [2, 90, 2], 4 => [3, 90, 2], 5 => [3, 120, 2]]);
$cb = $vil('CB'); $na = $vil('NA'); $ca = $vil('CA'); $mena = $vil('MENA'); $oc = $vil('OC');
foreach ([[$na, 1], [$ca, 2], [$cb, 3], [$mena, 4], [$oc, 5]] as [$l, $t]) {
    $reset(); $noFree();
    $st = stop_job_state($U(), $l);
    ok("tier $t ({$l['slug']}): sessions, minutes, energy, units", $st['tier'] === $t && $st['minutes'] === STOP_JOB_TIERS[$t][1] && $st['energy'] === STOP_JOB_TIERS[$t][2] && $st['units_need'] === STOP_JOB_TIERS[$t][0] * 2 && $st['sessions_left'] === STOP_JOB_TIERS[$t][0], json_encode([$st['tier'], $st['minutes'], $st['energy'], $st['units_need'], $st['sessions_left']]));
}
$reset(); $noFree();
q('UPDATE users SET home_village_id = ? WHERE id = ?', [(int)$oc['id'], $uid]);
ok('the home village is tier 1 in any region', stop_job_state($U(), $oc)['tier'] === 1 && stop_job_state($U(), $oc)['units_need'] === 2);
q('UPDATE users SET home_village_id = ? WHERE id = ?', [$home0, $uid]);
ok('the bar formula: base + floor(33 x units / need), under the next gate, 100 after stage 3', stop_job_bar(0, 0, 4) === 0 && stop_job_bar(0, 2, 4) === 16 && stop_job_bar(0, 3, 4) === 24 && stop_job_bar(0, 4, 4) === 33 && stop_job_bar(1, 0, 4) === 34 && stop_job_bar(1, 3, 6) === 50 && stop_job_bar(2, 6, 6) === 99 && stop_job_bar(3, 0, 6) === 100);

echo "== bring: the needs, all or nothing\n";
$reset(); $noFree(); $stamp($cb); $setq('driftwood', 0);
$st = stop_job_state($U(), $cb);
ok('CB village, stage 1: needs 4 Driftwood, have 0, cannot bring', $st['stage'] === 0 && !$st['done'] && !$st['landmark'] && !$st['brought'] && count($st['needs']) === 1 && $st['needs'][0]['label'] === 'Driftwood' && $st['needs'][0]['need'] === 4 && $st['needs'][0]['have'] === 0 && !$st['can_bring'], json_encode($st['needs']));
ok('work is refused before the bring', $st['why_not'] === STOP_JOB_BRING_FIRST_MSG && stop_job_work($U(), $cb, 0) === [false, STOP_JOB_BRING_FIRST_MSG]);
ok('the first read ran the old-world step once (job:v 1), state 0 / 0 / 0', $prog($cb, 'job:v') === 1 && $job($cb) === [0, 0, 0]);
[$okB, $msg] = stop_job_bring($U(), $cb);
ok('bring with nothing: refused, says what is missing', !$okB && str_contains($msg, '4 Driftwood'), $msg);
$setq('driftwood', 3);
$xp0 = (int)$U()['xp'];
[$okB, $msg] = stop_job_bring($U(), $cb);
ok('bring with 3 of 4: refused, nothing taken, no XP', !$okB && $qty('driftwood') === 3 && (int)$U()['xp'] === $xp0 && $job($cb)[1] === 0, $msg);
$setq('driftwood', 6);
$st = stop_job_state($U(), $cb);
ok('with 6: have 4 of 4 shown, can bring', $st['can_bring'] && $st['needs'][0]['have'] === 4 && str_contains($st['take'], '4 Driftwood'), json_encode($st['needs']));
$e0 = (int)$U()['energy']; $m0 = (int)$U()['game_minute']; $f0 = $friend($cb);
[$okB, $msg] = local_do($U(), $cb, '_job_bring', []);
ok('bring (through local_do): ok, 4 taken, 2 left', $okB && $qty('driftwood') === 2 && $job($cb) === [0, 1, 0], $msg);
ok('bring: +30 XP (10 x tier 3), 0 energy, 0 minutes', (int)$U()['xp'] - $xp0 === 30 && (int)$U()['energy'] === $e0 && (int)$U()['game_minute'] === $m0 && str_contains($msg, '+30 XP'), $msg);
ok('bring: +2 friendship with the mender', $mender($cb) > 0 && $friend($cb) - $f0 === 2, (string)$friend($cb));
ok('bring is logged as a job step', (int)q_val("SELECT COUNT(*) FROM stop_log WHERE user_id = ? AND location_id = ? AND act = 'job_bring' AND kind = 'job'", [$uid, (int)$cb['id']]) === 1 && stop_job_step_today($uid, (int)$cb['id']));
ok('bring does not move the bar', $bar($cb) === 0);
[$okD, $msgD] = stop_job_bring($U(), $cb);
ok('double submit of bring: "Already handed over.", nothing taken, no XP', !$okD && $msgD === 'Already handed over.' && $qty('driftwood') === 2 && (int)$U()['xp'] - $xp0 === 30);
$st = stop_job_state($U(), $cb);
ok('after the bring: brought, no needs, work is open', $st['brought'] && $st['needs'] === [] && !$st['can_bring'] && $st['why_not'] === null && !$st['worked_today'], json_encode($st['why_not']));

echo "== work: energy, minutes, units on a win and a miss, the bar after each step\n";
$c0 = (int)$U()['coins']; $x0 = (int)$U()['xp']; $f0 = $friend($cb);
ok('no approach picked: refused', stop_job_work($U(), $cb, 9) === [false, 'Pick how to go about it.'] && (int)$U()['energy'] === 30);
$roll(true);
[$okW, $msg] = local_do($U(), $cb, '_job_work', ['opt' => '0']);
$u1 = $U();
ok('day 1, a win: 2 units, bar 16', $okW && $job($cb) === [0, 1, 2] && $bar($cb) === 16, $msg . ' ' . json_encode($job($cb)) . ' ' . $bar($cb));
ok('a session costs 2 energy and 90 minutes (tier 3)', (int)$u1['energy'] === 28 && (int)$u1['game_minute'] === 690, $u1['energy'] . ' ' . $u1['game_minute']);
ok('a win pays coins and XP, +1 friendship with the mender', (int)$u1['coins'] > $c0 && (int)$u1['xp'] > $x0 && $friend($cb) - $f0 === 1, $msg);
ok('work is logged: act job_work, kind job', (int)q_val("SELECT COUNT(*) FROM stop_log WHERE user_id = ? AND location_id = ? AND act = 'job_work' AND kind = 'job' AND note LIKE '% ok'", [$uid, (int)$cb['id']]) === 1);
[$okD, $msgD] = stop_job_work($U(), $cb, 0);
$u2 = $U();
ok('the same game day again: refused, nothing charged, no units', !$okD && $msgD === STOP_JOB_WORKED_MSG && (int)$u2['energy'] === 28 && (int)$u2['game_minute'] === 690 && (int)$u2['coins'] === (int)$u1['coins'] && $job($cb) === [0, 1, 2]);
$st = stop_job_state($U(), $cb);
ok('state: worked today, 1 session left', $st['worked_today'] && $st['why_not'] === STOP_JOB_WORKED_MSG && $st['units'] === 2 && $st['sessions_left'] === 1 && $st['bar'] === 16);
$nextDay(); $roll(false);
$c1 = (int)$U()['coins']; $x1 = (int)$U()['xp']; $f1 = $friend($cb);
[$okW, $msg] = stop_job_work($U(), $cb, 1);
ok('day 2, a miss: 1 unit (3 of 4), bar 24', $okW && $job($cb) === [0, 1, 3] && $bar($cb) === 24, $msg);
ok('a miss pays XP only: no coins, no friendship', (int)$U()['coins'] === $c1 && (int)$U()['xp'] > $x1 && $friend($cb) === $f1, $msg);
ok('a miss still costs the energy and the minutes', (int)$U()['energy'] === 28 && (int)$U()['game_minute'] === 690);
$nextDay(); $roll(true);
[$okW, $msg] = stop_job_work($U(), $cb, 0);
ok('day 3, a win: stage 1 done (stage 1, brought 0, units 0), bar 34', $okW && $job($cb) === [1, 0, 0] && $bar($cb) === 34, $msg . ' ' . json_encode($job($cb)));
ok('stage 1 done: the stage line and the scaffolding line', str_contains($msg, 'Stage 1 of 3 is done') && str_contains($msg, 'scaffolding is up'), $msg);
ok('the picture is "work" from 34', stop_art_state($uid, $cb) === 'work', stop_art_state($uid, $cb));
$st = stop_job_state($U(), $cb);
ok('stage 2: needs 2 building materials and 2 Coir Fibre, work waits for the bring', $st['stage'] === 1 && count($st['needs']) === 2 && $st['why_not'] === STOP_JOB_BRING_FIRST_MSG && array_sum(array_column($st['needs'], 'need')) === 4, json_encode($st['needs']));

echo "== work: closing time, energy, a long job carried over\n";
$reset(); $noFree(); $setp($cb, 'job:v', 1); $setp($cb, 'job:stage', 0); $setp($cb, 'job:brought', 1); $setp($cb, 'job:units', 0);
$roll(true);
q('UPDATE users SET game_minute = 1260 WHERE id = ?', [$uid]);   // 21:00: a 90 minute session would run past 22:00
$st = stop_job_state($U(), $cb);
[$okW, $msg] = stop_job_work($U(), $cb, 0);
ok('21:00, 90 minutes: refused (closes at 22:00), nothing charged', !$okW && str_contains($msg, 'closes at 22:00') && $st['why_not'] === $msg && (int)$U()['energy'] === 30 && (int)$U()['game_minute'] === 1260 && $job($cb) === [0, 1, 0], $msg);
q('UPDATE users SET game_minute = 1330 WHERE id = ?', [$uid]);
[$okW, $msg] = stop_job_work($U(), $cb, 0);
ok('after closing: refused', !$okW && str_contains($msg, 'Closed for the day'), $msg);
q('UPDATE users SET game_minute = 300 WHERE id = ?', [$uid]);
[$okW, $msg] = stop_job_work($U(), $cb, 0);
ok('before opening: refused', !$okW && str_contains($msg, 'opens at 06:00'), $msg);
q('UPDATE users SET game_minute = 1230 WHERE id = ?', [$uid]);   // 20:30 + 90 = 22:00 exactly
[$okW, $msg] = stop_job_work($U(), $cb, 0);
ok('20:30, ending at 22:00 sharp: allowed', $okW && (int)$U()['game_minute'] === 1320, $msg);
$nextDay();
q('UPDATE users SET energy = 1 WHERE id = ?', [$uid]);
$st = stop_job_state($U(), $cb);
[$okW, $msg] = stop_job_work($U(), $cb, 0);
ok('1 energy for a 2 energy session: refused, nothing charged, not logged', !$okW && $msg === 'You need 2 energy for that.' && $st['why_not'] === $msg && (int)$U()['energy'] === 1 && (int)$U()['game_minute'] === 600 && !stop_job_worked_today($uid, (int)$cb['id']), $msg);
q('UPDATE users SET energy = 30, carry_minutes = 120 WHERE id = ?', [$uid]);
[$okW, $msg] = stop_job_work($U(), $cb, 0);
ok('busy with a long job: refused', !$okW && str_contains($msg, 'still busy'), $msg);
q('UPDATE users SET carry_minutes = 0 WHERE id = ?', [$uid]);
setg('game_clock_on', '0');
$m0 = (int)$U()['game_minute'];
[$okW, $msg] = stop_job_work($U(), $cb, 0);
ok('game clock off: a session costs its energy and no minutes', $okW && (int)$U()['energy'] === 28 && (int)$U()['game_minute'] === $m0, $msg);
setg('game_clock_on', '1');

echo "== an empty need is handed in by itself; Wren's free crates\n";
$reset(); $noFree(); $setq('birch-log', 0);
$st = stop_job_state($U(), $na);
ok('NA village (tier 1), stage 1 needs nothing: brought at once, work open', $st['brought'] && $st['needs'] === [] && $st['why_not'] === null && $job($na) === [0, 1, 0]);
ok('an automatic bring gives no XP and is not a job step', !stop_job_step_today($uid, (int)$na['id']));
$roll(true);
[$okW, $msg] = stop_job_work($U(), $na, 0);
ok('tier 1: one winning session finishes the stage (60 minutes, 1 energy), bar 34', $okW && (int)$U()['energy'] === 29 && (int)$U()['game_minute'] === 660 && $job($na)[0] === 1 && $bar($na) === 34, $msg);
ok('stage 2 at tier 1 needs nothing either', stop_job_state($U(), $na)['brought'] && $job($na) === [1, 1, 0]);
$nextDay(); $roll(false);
stop_job_work($U(), $na, 0);
ok('tier 1, a miss: 1 of 2 units, bar 34 + 16 = 50', $job($na) === [1, 1, 1] && $bar($na) === 50, json_encode($job($na)) . ' ' . $bar($na));
$nextDay();
stop_job_work($U(), $na, 0);
ok('a second miss finishes stage 2: bar 67', $job($na) === [2, 0, 0] && $bar($na) === 67);
$st = stop_job_state($U(), $na);
ok('stage 3 at tier 1, no free crate left: needs 3 Birch Log', !$st['brought'] && $st['needs'][0]['label'] === 'Birch Log' && $st['needs'][0]['need'] === 3 && !$st['can_bring'], json_encode($st['needs']));
q('UPDATE stop_prog SET n = 3 WHERE user_id = ? AND location_id = 0 AND k = ?', [$uid, 'gatefree']);   // one of the 4 free crates left
$st = stop_job_state($U(), $na);
ok('a free crate left: Wren pays the tier 1 bring (brought, gatefree 4, nothing taken, a note)', $st['brought'] && $prog(['id' => 0], 'gatefree') === 4 && $qty('birch-log') === 0 && count($st['notes']) === 1 && str_contains($st['notes'][0], 'Wren left the materials'), json_encode($st['notes']));
$reset();
q('UPDATE stop_prog SET n = 0 WHERE user_id = ? AND location_id = 0 AND k = ?', [$uid, 'gatefree']);
repair_prog_insert($uid, 0, 'gatefree', 0, ['old' => 0]);
stop_job_state($U(), $cb);
ok('a free crate never pays a tier 3 bring', $job($cb)[1] === 0 && $prog(['id' => 0], 'gatefree') === 0);

echo "== stage 3 done: the latch, through the path a full bar takes\n";
$reset(); $noFree(); $stamp($cb);
$setbar($cb, 20, 'larder'); $setbar($cb, 30, 'cheer');
$setp($cb, 'job:v', 1); $setp($cb, 'job:stage', 2); $setp($cb, 'job:brought', 1); $setp($cb, 'job:units', 3); $setbar($cb, 91);
$perk = mark_perk_for((int)$cb['id'], 'repairs');
$roll(false);
[$okW, $msg] = stop_job_work($U(), $cb, 0);
ok('the last unit (a miss counts): stage 3, the bar is latched', $okW && $job($cb)[0] === 3 && $latched($cb) && $bar($cb) === 100, $msg);
$row = q_one("SELECT * FROM stop_marks WHERE user_id = ? AND location_id = ? AND bar = 'repairs'", [$uid, (int)$cb['id']]);
ok('a stop_marks row with the stop\'s Repairs perk', $perk && $row && $row['perk_key'] === $perk['key'], json_encode($row));
ok('the perk is held (mark_held)', in_array($perk['key'], array_column(mark_held($uid, true), 'key'), true));
ok('message: the done line, "for good" with the perk, the mended line', str_contains($msg, stop_say(stop_jobs_data()[$cb['slug']]['done'], $cb, null)) && str_contains($msg, 'for good') && str_contains($msg, $perk['name']) && str_contains($msg, 'is mended'), $msg);
ok('the picture is "fixed"', (function () use ($uid, $cb) { stop_art_reset(); return stop_art_state($uid, $cb); })() === 'fixed');
$st = stop_job_state($U(), $cb);
ok('state: done, stage 3, bar 100, the done line', $st['done'] && $st['stage'] === 3 && $st['bar'] === 100 && $st['done_line'] !== '' && !str_contains($st['done_line'], '{place}') && $st['why_not'] === 'This job is finished.');
$nextDay();
ok('a finished job: no more work, no more bring', stop_job_work($U(), $cb, 0) === [false, 'This job is finished.'] && stop_job_bring($U(), $cb) === [false, 'This job is finished.']);
ok('Larder and Cheer were not touched by the latch', $bar($cb, 'larder') === 20 && $bar($cb, 'cheer') === 30);
ok('exactly one latch row', (int)q_val("SELECT COUNT(*) FROM stop_marks WHERE user_id = ? AND location_id = ?", [$uid, (int)$cb['id']]) === 1);

echo "== no act and no Sight feeds Repairs at a job place; Larder and Cheer count 125%\n";
$reset(); $noFree(); $stamp($cb);
$type = stop_type_of($cb);
$repAct = null; $twoBar = null;
foreach ($acts as $a) { [$f, $s] = mark_act_bars($a, $type); if ($f === 'repairs' && $s === '' && !$repAct) $repAct = $a; if ($f === 'repairs' && $s !== '' && $s !== 'repairs' && !$twoBar) $twoBar = $a; if ($repAct && $twoBar) break; }
ok('an act whose first bar is Repairs exists for the type', (bool)$repAct);
$lean = MARK_TYPE_LEAN[$type] !== 'repairs' ? MARK_TYPE_LEAN[$type] : 'cheer';
ok("a Repairs act feeds the type's lean (or Cheer) here: $lean", mark_act_bars_at($repAct, $cb, $type) === [$lean, ''], json_encode(mark_act_bars_at($repAct, $cb, $type)));
if ($twoBar) ok('a Repairs first bar with a second bar: the second bar alone', mark_act_bars_at($twoBar, $cb, $type) === [mark_act_bars($twoBar, $type)[1], '']);
$secRep = null;
foreach ($acts as $a) { [$f, $s] = mark_act_bars($a, $type); if ($s === 'repairs' && $f !== 'repairs') { $secRep = $a; break; } }
if ($secRep) ok('a Repairs second bar is dropped', mark_act_bars_at($secRep, $cb, $type) === [mark_act_bars($secRep, $type)[0], '']);
$pts = mark_points($uid, $cb, $repAct, '', false);
ok('mark_points gives no Repairs points', !isset($pts['repairs']) && isset($pts[$lean]), json_encode($pts));
setg('stop_job_bar_pct', '100'); $p100 = mark_points($uid, $cb, $repAct, '', false);
ok('stop_job_bar_pct defaults to 125 (owner, 2026-12-11)', settings_schema()['stop_job_bar_pct']['default'] === '125');
q("DELETE FROM settings WHERE name = 'stop_job_bar_pct'"); setting('__reload__'); $pDef = mark_points($uid, $cb, $repAct, '', false);
setg('stop_job_bar_pct', '125'); $p125 = mark_points($uid, $cb, $repAct, '', false);
ok('Larder / Cheer points x 125% (stop_job_bar_pct), the same with no stored value', $p100[$lean] >= 4 && $p125[$lean] === intdiv($p100[$lean] * 125, 100) && $p125[$lean] > $p100[$lean] && $pDef === $p125, json_encode([$p100, $p125, $pDef]));
$r = mark_bar_add($uid, $cb, 'repairs', 10);
ok('mark_bar_add of Repairs from anything but the job does nothing here', $r === [0, null] && $bar($cb) === 0, json_encode($r) . ' ' . $bar($cb));
ok('market town, same act: Repairs as before (no change there)', mark_act_bars_at($repAct, $market, $type) === ['repairs', ''] );
unlock_entries($uid, 'village:' . $cb['slug']);
$line = sights_v2_bar_feed($U(), $cb, 'repairs', false);
ok('a Trail Sight that fed Repairs feeds the lean here (+3)', $bar($cb) === 0 && $bar($cb, $lean) === 3 && str_contains($line, STOP_METERS[$lean][1] . ' +3'), $line);
ok('the crate holds and bank do not apply: no gate state, no crate row, the filter passes', repair_gate_state($uid, $cb) === [] && repair_gate_row_html($uid, $cb) === '' && repair_gate_filter($uid, $cb, 30, 10) === 10 && !repair_gate_place($cb) && $prog($cb, 'gatebank:repairs') === null);
// a real act: the stop's signature through stop_do
$reset(); $noFree();
$sigSlug = stop_menu()[$cb['slug']]['sig'];
[$okA, $msgA] = stop_do($U(), $cb, $sigSlug, ['opt' => '0', 'pick' => '1', 'power' => '1', 'move' => '0']);
ok("the signature ($sigSlug) can be done; it moves Larder or Cheer, never Repairs", $okA && $bar($cb) === 0 && $bar($cb, 'larder') + $bar($cb, 'cheer') > 0 && !str_contains($msgA, 'Repairs'), $msgA);
ok('an act not on the menu is refused by stop_do', stop_do($U(), $cb, (string)$repAct['slug'], ['opt' => '0'])[0] === false || isset(array_column(stop_pool($cb, null, $uid)['offer'], null, 'slug')[$repAct['slug']]));
$other = null; foreach ($sgAll as $sl => $_) if ($sl !== $sigSlug && $sl !== stop_menu()[$cb['slug']]['special']) { $other = $sl; break; }
ok('another stop\'s sg_ act is refused here', stop_do($U(), $cb, (string)$other, ['opt' => '0', 'pick' => '1', 'power' => '1', 'move' => '0'])[0] === false);

echo "== the round bonus: Larder + Cheer + a job step in one game day, +5 to the lower of Larder and Cheer\n";
$actL = $actC = null;
foreach ($acts as $a) {
    if ((int)$a['tier'] > 0) continue;
    $b = mark_act_bars_at($a, $cb, $type);
    if ($b === ['larder', ''] && !$actL) $actL = $a;
    if ($b === ['cheer', ''] && !$actC && $a['kind'] !== ($actL['kind'] ?? '')) $actC = $a;
    if ($actL && $actC) break;
}
ok('test acts: one Larder only, one Cheer only', $actL && $actC);
$reset(); $noFree();
$logAct($cb, $actL);
setg('mark_round', '0'); $c0 = mark_points($uid, $cb, $actC, '', false); setg('mark_round', '5');
$c5 = mark_points($uid, $cb, $actC, '', false);
ok('Larder then Cheer, no job step yet: no bonus', $c5 === $c0 && array_keys($c5) === ['cheer'], json_encode([$c0, $c5]));
stop_job_log($U(), (int)$cb['id'], 'job_bring', 'test');
$c5 = mark_points($uid, $cb, $actC, '', false);
ok('job step, Larder, then Cheer: +5 to the lower bar (Larder at 0)', array_sum($c5) === array_sum($c0) + 5 && ($c5['larder'] ?? 0) === 5, json_encode($c5));
$setbar($cb, 60, 'larder');
$c5 = mark_points($uid, $cb, $actC, '', false);
ok('the lower bar is Cheer when Larder is ahead', $c5 === ['cheer' => $c0['cheer'] + 5], json_encode($c5));
$logAct($cb, $actC);
$third = ['slug' => 'zz_test_third', 'kind' => 'pick', 'energy' => 0];   // an act made in Admin: no bar row, so the type's lean
setg('mark_round', '0'); $t0 = mark_points($uid, $cb, $third, '', false); setg('mark_round', '5');
ok('both fed before (a third act the same day): no second bonus, and never Repairs', mark_points($uid, $cb, $third, '', false) === $t0 && !isset($t0['repairs']), json_encode($t0));
ok('a job step in the log is not an act (it feeds no bar, it is not a prior act)', stop_job_round_bonus($uid, $cb) === '');
// the job step last: Larder and Cheer fed, then the bring
$reset(); $noFree(); $setq('driftwood', 4);
$logAct($cb, $actL); $logAct($cb, $actC); $setbar($cb, 10, 'larder'); $setbar($cb, 40, 'cheer');
[$okB, $msg] = stop_job_bring($U(), $cb);
ok('Larder, Cheer, then the bring: the bring gives the +5 (to Larder, the lower)', $okB && $bar($cb, 'larder') === 15 && $bar($cb, 'cheer') === 40 && str_contains($msg, 'a full round today'), $msg);
$roll(true);
[$okW, $msg] = stop_job_work($U(), $cb, 0);
ok('a second job step the same day: no second bonus', $okW && $bar($cb, 'larder') === 15 && $bar($cb, 'cheer') === 40 && !str_contains($msg, 'a full round'), $msg);
$reset(); $noFree(); $setq('driftwood', 4);
$logAct($cb, $actL);
[$okB, $msg] = stop_job_bring($U(), $cb);
ok('only Larder fed: a job step gives no bonus', $okB && !str_contains($msg, 'a full round') && $bar($cb, 'larder') === 0 && $bar($cb, 'cheer') === 0, $msg);
$reset(); $noFree();
db_insert('stop_marks', ['user_id' => $uid, 'location_id' => (int)$cb['id'], 'bar' => 'repairs', 'perk_key' => '', 'filled_on' => gclock_my_date(), 'latched_at' => now(), 'kept' => 0]);
mark_latched($uid, (int)$cb['id'], true);
$logAct($cb, $actL);
$c5 = mark_points($uid, $cb, $actC, '', false);
ok('a finished job: Larder + Cheer is the round (there is no step left to do)', array_sum($c5) === array_sum($c0) + 5, json_encode($c5));

echo "== havens: an open haven has a job like a village; a ruined haven's rebuild is its job\n";
$open = $ruin = $ruin2 = null;
foreach ($stops as $code => $list) foreach ($list as $s) if ($s['kind'] === 'haven') {
    if ((int)$s['ruined'] === 0 && !$open && repair_region_tier($code) >= 2) $open = $L($s['slug']);
    if ((int)$s['ruined'] === 1) { if (!$ruin) $ruin = $L($s['slug']); elseif (!$ruin2) $ruin2 = $L($s['slug']); }
}
$reset(); $noFree();
$plan = repair_plan($uid, $open);
$st = stop_job_state($U(), $open);
ok("open haven {$open['slug']}: a job with its region's tier row", $st && !$st['landmark'] && $st['tier'] === repair_region_tier(stop_region_code($open)) && $st['task'] !== '' && count($st['approaches']) >= 2 && $st['units_need'] === STOP_JOB_TIERS[$st['tier']][0] * 2);
$firstNeed = $plan['gates'][34] ?? [];
if ($firstNeed) {
    $loc2 = repair_locals($plan['code']);
    ok('open haven: stage 1 needs the region\'s {a}', !$st['brought'] && $st['needs'][0]['label'] === repair_item_name($loc2['a']) && $st['needs'][0]['need'] === $firstNeed[0][1], json_encode($st['needs']));
    $setq($loc2['a'], $firstNeed[0][1]);
    [$okB, $msg] = stop_job_bring($U(), $open);
    ok('open haven: bring takes the items', $okB && $qty($loc2['a']) === 0 && $job($open)[1] === 1, $msg);
}
$roll(true);
[$okW, $msg] = stop_job_work($U(), $open, 0);
ok('open haven: a work session moves its Repairs bar', $okW && $job($open)[2] === 2 && $bar($open) === stop_job_bar(0, 2, $st['units_need']) && $bar($open) > 0, $msg . ' ' . $bar($open));
ok('open haven: no act feeds Repairs', mark_bar_add($uid, $open, 'repairs', 10)[0] === $bar($open));
$pool = stop_pool($open, null, $uid);
ok('open haven: Rest / Buy services are still on offer', (bool)array_intersect(array_column($pool['offer'], 'kind'), STOP_JOB_SERVICE_KINDS), implode(',', array_column($pool['offer'], 'kind')));
$reset(); $noFree();
$lm = q_one("SELECT * FROM landmarks WHERE location_id = ? AND kind = 'haven'", [(int)$ruin['id']]);
$st = stop_job_state($U(), $ruin);
ok("ruined haven {$ruin['slug']}: landmark state, not done, the thing as a label", $st && $st['landmark'] && !$st['done'] && $st['thing'] === stop_jobs_data()[$ruin['slug']]['thing'] && $st['needs'] === [] && $st['approaches'] === [] && $st['why_not'] === 'The rebuild is the job here.' && !empty($lm['ruined']) && landmark_in_ruins($lm, $uid));
ok('ruined haven: no bring and no work of its own', stop_job_bring($U(), $ruin) === [false, 'The rebuild is the job here.'] && stop_job_work($U(), $ruin, 0) === [false, 'The rebuild is the job here.'] && $prog($ruin, 'job:v') === null);
ok('ruined haven: no act feeds Repairs', mark_bar_add($uid, $ruin, 'repairs', 10)[0] === 0);
$msg = rebuild_restore($U(), (int)$lm['id']);
ok('finishing the landmark rebuild latches the Repairs bar (and says so)', $latched($ruin) && str_contains($msg, 'for good') && str_contains($msg, 'safe again'), $msg);
$rp = mark_perk_for((int)$ruin['id'], 'repairs');
ok('the haven\'s Repairs perk is held', !$rp || in_array($rp['key'], array_column(mark_held($uid, true), 'key'), true));
$st = stop_job_state($U(), $ruin);
ok('ruined haven after the rebuild: landmark, done, bar 100', $st['landmark'] && $st['done'] && $st['bar'] === 100 && $st['stage'] === 3);
ok('a second rebuild_restore adds nothing', str_contains(rebuild_restore($U(), (int)$lm['id']), 'already safe') && (int)q_val("SELECT COUNT(*) FROM stop_marks WHERE user_id = ? AND location_id = ?", [$uid, (int)$ruin['id']]) === 1);
// rebuilt before this shipped: the latch comes when the state is read
$lm2 = q_one("SELECT * FROM landmarks WHERE location_id = ? AND kind = 'haven'", [(int)$ruin2['id']]);
db_insert('landmark_rebuilds', ['landmark_id' => (int)$lm2['id'], 'user_id' => $uid, 'done_at' => now()]);
ok('a ruined haven rebuilt earlier: not latched until read', !$latched($ruin2));
$st = stop_job_state($U(), $ruin2);
ok('... the state read latches it', $st['landmark'] && $st['done'] && $latched($ruin2));
setg('stop_jobs_on', '0');
$reset();
$lm3 = $lm2;
rebuild_restore($U(), (int)$lm3['id']);
ok('switch off: a rebuild does not touch the Repairs bar', !$latched($ruin2));
setg('stop_jobs_on', '1');

echo "== old worlds (plan section 7): the first read, once per gnome and stop\n";
$old = function (array $l, ?int $barV, ?int $gate, int $bank = 0) use ($reset, $noFree, $setbar, $setp, $uid): void {
    $reset(); $noFree();
    if ($barV !== null) $setbar($l, $barV);
    if ($gate !== null) $setp($l, 'gate:repairs', $gate);
    if ($bank > 0) $setp($l, 'gatebank:repairs', $bank);
    mark_latched($uid, (int)$l['id'], true);
};
// CB is tier 3: 4 units a stage
$old($cb, null, null);
db_insert('stop_marks', ['user_id' => $uid, 'location_id' => (int)$cb['id'], 'bar' => 'repairs', 'perk_key' => (string)($perk['key'] ?? ''), 'filled_on' => gclock_my_date(), 'latched_at' => now(), 'kept' => 3]);
mark_latched($uid, (int)$cb['id'], true);
$st = stop_job_state($U(), $cb);
ok('Repairs latched: the job is done', $st['done'] && $st['stage'] === 3 && $job($cb)[0] === 3 && $prog($cb, 'job:v') === 1 && (int)q_val("SELECT kept FROM stop_marks WHERE user_id = ? AND location_id = ?", [$uid, (int)$cb['id']]) === 3);
$old($cb, 50, 34);
$st = stop_job_state($U(), $cb);
ok('gate 34 paid, bar 50: stage 1, not brought, 2 of 4 units ((50 - 34) / 33 x 4), bar stays 50', $job($cb) === [1, 0, 2] && $st['stage'] === 1 && !$st['brought'] && $st['units'] === 2 && $bar($cb) === 50 && $st['bar'] === 50, json_encode($job($cb)));
$old($cb, 33, 0, 20);
$st = stop_job_state($U(), $cb);
ok('held at 33 with 20 banked: stage 0, units full (capped at 4), waiting for the bring', $job($cb) === [0, 0, 4] && $st['why_not'] === STOP_JOB_BRING_FIRST_MSG && $st['sessions_left'] === 0 && $bar($cb) === 33, json_encode($job($cb)));
$setq('driftwood', 4);
[$okB, $msg] = stop_job_bring($U(), $cb);
ok('... the stage completes as soon as the bring is done (stage 1, bar 34)', $okB && $job($cb) === [1, 0, 0] && $bar($cb) === 34 && str_contains($msg, 'Stage 1 of 3 is done'), $msg);
$old($cb, 10, 0, 16);
stop_job_state($U(), $cb);
ok('bar 10 and 16 banked: units from both (1 + 2)', $job($cb) === [0, 0, 3], json_encode($job($cb)));
$old($cb, 70, 67);
stop_job_state($U(), $cb);
ok('gate 67 paid, bar 70: stage 2, 0 units, bar stays 70', $job($cb) === [2, 0, 0] && $bar($cb) === 70, json_encode($job($cb)));
$old($cb, 92, 100);
$st = stop_job_state($U(), $cb);
ok('the last crate handed in, bar 92, not latched: stage 2, brought, 3 units', $job($cb) === [2, 1, 3] && $st['brought'] && $st['why_not'] === null && $bar($cb) === 92, json_encode($job($cb)));
$roll(false);
[$okW, $msg] = stop_job_work($U(), $cb, 0);
ok('... one more unit latches it', $okW && $latched($cb), $msg);
// never had gates: a haven, and a village whose gates were off
$old($open, 50, null);
$st = stop_job_state($U(), $open);
$need = $st['units_need'];
ok('a haven (never gated), bar 50: stage 1, units from the remainder, bar stays 50', $job($open)[0] === 1 && $job($open)[2] === (int)round(16 / 33 * $need) && $bar($open) === 50, json_encode($job($open)));
$old($open, 20, null);
stop_job_state($U(), $open);
ok('a haven, bar 20: stage 0, units from the bar', $job($open)[0] === 0 && $job($open)[2] === (int)round(20 / 33 * $need) && $bar($open) === 20, json_encode($job($open)));
$old($open, 80, null);
stop_job_state($U(), $open);
ok('a haven, bar 80: stage 2', $job($open)[0] === 2 && $job($open)[2] === (int)round(13 / 33 * $need) && $bar($open) === 80, json_encode($job($open)));
$old($na, 80, 0);
stop_job_state($U(), $na);
ok('tier 1 village (its only gate is 100), bar 80: stage 2 by the bar, 1 of 2 units, the bar not lowered', $job($na)[0] === 2 && $job($na)[2] === 1 && $bar($na) >= 80, json_encode($job($na)) . ' ' . $bar($na));
$old($na, 40, null);
stop_job_state($U(), $na);
ok('bar 40 at tier 1: stage 1, 0 units, the bar stays 40 (nothing is taken)', $job($na)[0] === 1 && $job($na)[2] === 0 && $bar($na) === 40, json_encode($job($na)) . ' ' . $bar($na));
$roll(false);
stop_job_work($U(), $na, 0);
ok('... and work never lowers it: 1 of 2 units would be 50', $bar($na) === 50, (string)$bar($na));
// nothing is taken away
$old($cb, 50, 34);
$setbar($cb, 77, 'larder'); $setbar($cb, 12, 'cheer');
db_insert('stop_marks', ['user_id' => $uid, 'location_id' => (int)$oc['id'], 'bar' => 'larder', 'perk_key' => 'zz_test', 'filled_on' => gclock_my_date(), 'latched_at' => now(), 'kept' => 0]);
stop_job_state($U(), $cb); stop_job_state($U(), $oc);
ok('Larder, Cheer and other latches stay as they were', $bar($cb, 'larder') === 77 && $bar($cb, 'cheer') === 12 && $latched($oc, 'larder') && !$latched($oc) && $prog($cb, 'gate:repairs') === 34);
$setbar($cb, 60);
stop_job_state($U(), $cb);
ok('the step runs once: a later read does not convert again', $job($cb) === [1, 0, 2]);

echo "== switch off: as before\n";
$reset(); $noFree(); $stamp($cb);
setg('stop_jobs_on', '0');
ok('off: no job place, no state', !stop_jobs_on() && !stop_job_place($cb) && !mark_job_place($cb) && stop_job_state($U(), $cb) === null && $prog($cb, 'job:v') === null);
ok('off: local_do refuses the job kinds, nothing changes', local_do($U(), $cb, '_job_bring', [])[0] === false && local_do($U(), $cb, '_job_work', ['opt' => 0])[0] === false && (int)$U()['energy'] === 30 && (int)q_val('SELECT COUNT(*) FROM stop_log WHERE user_id = ?', [$uid]) === 0);
$pOff = stop_pool($cb, null, $uid);
$sgOff = array_filter(array_merge($pOff['offer'], $pOff['later'], $pOff['tiers']), fn($a) => isset($sgAll[(string)$a['slug']]));
ok('off: the old pool (core + daily rotation, other kinds), with no sg_ act', !$sgOff && count($pOff['offer']) >= (int)setting('stop_core') + 1 && !isset($pOff['offer'][0]['job_slot']), count($pOff['offer']) . ' on offer');
$sgAny = [];
foreach (q("SELECT * FROM locations WHERE kind IN ('village', 'haven') ORDER BY id")->fetchAll() as $l) { if (!stop_is_place($l)) continue; $p = stop_pool($l, null, $uid); foreach (array_merge($p['offer'], $p['later'], $p['tiers']) as $a) if (isset($sgAll[(string)$a['slug']])) $sgAny[] = $l['slug'] . ':' . $a['slug']; }
ok('off: no sg_ act at any village or haven', !$sgAny, implode(' ', array_slice($sgAny, 0, 5)));
ok('off: a Repairs act feeds Repairs, points are not multiplied', mark_act_bars_at($repAct, $cb, $type) === ['repairs', ''] && isset(mark_points($uid, $cb, $repAct, '', false)['repairs']) && mark_points($uid, $cb, $repAct, '', false)['repairs'] === $p100[$lean], json_encode(mark_points($uid, $cb, $repAct, '', false)));
$setbar($cb, 30);
ok('off: the crate holds (30 + 10 = 33, 7 banked) and the crate row are back', mark_bar_add($uid, $cb, 'repairs', 10)[0] === 33 && repair_bank($uid, (int)$cb['id']) === 7 && repair_gate_place($cb) && repair_gate_state($uid, $cb) !== [] && repair_gate_row_html($uid, $cb) !== '');
$setq('driftwood', 4);
[$okH, $msg] = repair_crate_hand_in($U(), $cb, 34, repair_crate_pick($uid, repair_plan($uid, $cb)['gates'][34], 'CB')['pick']);
ok('off: the crate hand-in is the old one (gate 34, the bank paid in: 33 + 7)', $okH && $prog($cb, 'gate:repairs') === 34 && $bar($cb) === 40 && str_contains($msg, 'You hand in the crate'), $msg);
unlock_entries($uid, 'village:' . $cb['slug']);
sights_v2_bar_feed($U(), $cb, 'repairs', false);
ok('off: a Sight feeds Repairs (+3)', $bar($cb) === 43, (string)$bar($cb));
setg('stop_jobs_on', '1');
$st = stop_job_state($U(), $cb);
ok('on again: the job picks the stop up where it stands (stage 1, units from 43)', $st['stage'] === 1 && $job($cb) === [1, 0, (int)round(9 / 33 * 4)] && $bar($cb) === 43, json_encode($job($cb)));
$reset(); $noFree(); $setq('driftwood', 4);
[$okH, $msg] = repair_crate_hand_in($U(), $cb, 34, 'x');
ok('on: repair_crate_hand_in at a job place is the bring', $okH && $job($cb) === [0, 1, 0] && $qty('driftwood') === 0 && str_contains($msg, 'hand over the materials'), $msg);
setg('stop_marks_open', '0');
ok('Lasting marks off: no job place either', !stop_job_place($cb) && stop_job_state($U(), $cb) === null);
setg('stop_marks_open', '1');

echo "== double submit: one request after the other finds the step done\n";
$reset(); $noFree(); $setq('driftwood', 8);
$x0 = (int)$U()['xp'];
$r1 = stop_job_bring($U(), $cb); $r2 = stop_job_bring($U(), $cb);
ok('bring twice: taken once, XP once, the second is refused', $r1[0] && !$r2[0] && $qty('driftwood') === 4 && (int)$U()['xp'] - $x0 === 30 && $job($cb) === [0, 1, 0]);
$roll(true);
$c0 = (int)$U()['coins'];
$r1 = stop_job_work($U(), $cb, 0); $c1 = (int)$U()['coins']; $r2 = stop_job_work($U(), $cb, 0);
ok('work twice: paid once, charged once, 2 units, one log row', $r1[0] && !$r2[0] && (int)$U()['coins'] === $c1 && $c1 > $c0 && (int)$U()['energy'] === 28 && $job($cb) === [0, 1, 2]
    && (int)q_val("SELECT COUNT(*) FROM stop_log WHERE user_id = ? AND location_id = ? AND act = 'job_work'", [$uid, (int)$cb['id']]) === 1);
$nextDay();
$r1 = stop_job_work($U(), $cb, 0); $r2 = stop_job_work($U(), $cb, 0); $r3 = stop_job_bring($U(), $cb);
ok('the stage-finishing work twice: one stage, not two; the next bring is refused without items for it', $r1[0] && !$r2[0] && !$r3[0] && $job($cb) === [1, 0, 0] && $bar($cb) === 34 && $qty('driftwood') === 4, json_encode($job($cb)) . ' ' . $r3[1]);
ok('no transaction left open', !db()->inTransaction());

echo "== the nine regional contests whose blurb listed the moves the wrong way round (stop_contest_blurbs_fix)\n";
ok('nine blurbs to fix, each an act on a stop menu', count(STOP_CONTEST_BLURB_FIX) === 9 && !array_diff(array_keys(STOP_CONTEST_BLURB_FIX), array_merge(array_column(stop_menu(), 'sig'), array_column(stop_menu(), 'special'))));
$blurb = fn(string $slug): string => (string)q_val('SELECT blurb FROM stop_acts WHERE slug = ?', [$slug]);
$badNew = [];
foreach (STOP_CONTEST_BLURB_FIX as $slug => [$was, $now]) if ($blurb($slug) !== $now || $was === $now) $badNew[] = $slug;
ok('a new world holds the corrected blurbs (the data file)', !$badNew, implode(', ', $badNew));
ok('...and the fix changes nothing there', stop_contest_blurbs_fix() === 0);
// A blurb that names its moves as "X beats Y" (the exact move names) must say it the way stop_do() plays it: a move beats the one before it.
$wrong = [];
foreach (STOP_CONTEST_BLURB_FIX as $slug => [, $now]) {
    $moves = array_map('trim', explode('/', (string)(stop_spec_params((string)stop_acts()[$slug]['spec'])['moves'] ?? '')));
    foreach ($moves as $i => $m) foreach ($moves as $j => $o) {
        if ($i !== $j && preg_match('/\b(a |an |the )?' . preg_quote($m, '/') . ' beats (a |an |the )?' . preg_quote($o, '/') . '\b/i', $now) && ($i - $j + 3) % 3 !== 1) $wrong[] = "$slug: $m beats $o";
    }
}
ok('where a corrected blurb says "X beats Y" with the move names, X is the move after Y', !$wrong, implode('; ', $wrong));
// an old world: the old blurbs are back, one of them edited by an admin
foreach (STOP_CONTEST_BLURB_FIX as $slug => [$was]) q('UPDATE stop_acts SET blurb = ? WHERE slug = ?', [$was, $slug]);
q('UPDATE stop_acts SET blurb = ? WHERE slug = ?', ['An admin wrote this one.', 'r_ca_hawk_lizard']);
ok('an old world: eight rows still at the old text are corrected', stop_contest_blurbs_fix() === 8 && $blurb('r_oc_cowrie_knucklebones') === STOP_CONTEST_BLURB_FIX['r_oc_cowrie_knucklebones'][1] && stop_acts()['r_ea_knucklebones']['blurb'] === STOP_CONTEST_BLURB_FIX['r_ea_knucklebones'][1]);
ok('...the admin-edited row is left alone', $blurb('r_ca_hawk_lizard') === 'An admin wrote this one.');
ok('...a second run changes nothing', stop_contest_blurbs_fix() === 0);
q('UPDATE stop_acts SET blurb = ? WHERE slug = ?', [STOP_CONTEST_BLURB_FIX['r_ca_hawk_lizard'][1], 'r_ca_hawk_lizard']); stop_acts(true);
ok('bootstrap runs it once per world (marker stop_contest_blurbs_v)', setting('stop_contest_blurbs_v') === '1');

echo "== review: no job step while a walk is on (local_do, as game/crate.php)\n";
$reset(); $noFree(); $setq('driftwood', 4);
q('UPDATE users SET location_id = ? WHERE id = ?', [(int)$cb['id'], $uid]); $U();
$rt = q_one('SELECT * FROM routes WHERE a_id = ? OR b_id = ? ORDER BY id LIMIT 1', [(int)$cb['id'], (int)$cb['id']]);
$exId = db_insert('expeditions', ['user_id' => $uid, 'from_id' => (int)$cb['id'], 'to_id' => (int)((int)$rt['a_id'] === (int)$cb['id'] ? $rt['b_id'] : $rt['a_id']), 'route_id' => (int)$rt['id'], 'steps_total' => 5, 'step' => 1, 'hp' => 10, 'max_hp' => 10,
    'status' => 'active', 'started_at' => now(), 'arrive_at' => date('Y-m-d H:i:s', time() + 3600)]);
ok('a walk is on', (bool)active_expedition($uid));
$r = local_do($U(), $cb, '_job_bring', []);
ok('on a walk: the hand-over is refused ("Finish your trip first.") and takes nothing', !$r[0] && $r[1] === 'Finish your trip first.' && $qty('driftwood') === 4 && $job($cb)[1] === 0, json_encode($r));
$setp($cb, 'job:v', 1); $setp($cb, 'job:brought', 1);
$roll(true);
$r = local_do($U(), $cb, '_job_work', ['opt' => 0]);
ok('on a walk: a work session is refused, no energy, no minutes, no units, no log row', !$r[0] && $r[1] === 'Finish your trip first.' && (int)$U()['energy'] === 30 && (int)$U()['game_minute'] === 600 && $job($cb) === [0, 1, 0]
    && !q_val("SELECT 1 FROM stop_log WHERE user_id = ? AND location_id = ? AND kind = 'job'", [$uid, (int)$cb['id']]), json_encode($r));
q("DELETE FROM expeditions WHERE user_id = ? AND status = 'active'", [$uid]);
$r = local_do($U(), $cb, '_job_work', ['opt' => 0]);
ok('the walk over: the same post goes through', $r[0] && $job($cb) === [0, 1, 2], json_encode($r));
$roll(null);

echo "== review: mark_decay does not lower the bar the repair job wrote\n";
$reset(); $noFree(); $setq('driftwood', 4);
stop_job_bring($U(), $cb); $roll(true); stop_job_work($U(), $cb, 0); $roll(null);
$setbar($cb, 20, 'larder');
ok('one good session at tier 3: Repairs 16, Larder set to 20', $bar($cb) === 16 && $bar($cb, 'larder') === 20);
setg('mark_decay', '2');
q('UPDATE users SET game_day = game_day + 5, game_minute = 600 WHERE id = ?', [$uid]); $U();
ok('mark_decay 2, five game days on: Repairs still 16 (the job state says 16 too); Larder fell to 10', $bar($cb) === 16 && stop_job_state($U(), $cb)['bar'] === 16 && $bar($cb, 'larder') === 10, $bar($cb) . ' / ' . $bar($cb, 'larder'));
$old($cb, 50, 34);
stop_job_state($U(), $cb);
q('UPDATE users SET game_day = game_day + 5 WHERE id = ?', [$uid]); $U();
ok('an old-world bar taken over by the job (50) does not decay either', $bar($cb) === 50, (string)$bar($cb));
setg('stop_jobs_on', '0');
ok('stop_jobs_on 0: the same bar decays as before (50 - 2 x 5 = 40)', $bar($cb) === 40, (string)$bar($cb));
setg('stop_jobs_on', '1'); setg('mark_decay', '0');

echo "== review: an old world, a village at 90 or more whose gates were never read keeps Wren's last crate\n";
$old($cb, 95, null);
$st = stop_job_state($U(), $cb);
ok('bar 95, no gate row, crates on: stage 2, the materials count as handed over (the old first read paid gate 100), 3 of 4 units from the bar', $st['stage'] === 2 && $st['brought'] && $job($cb)[1] === 1 && $bar($cb) === 95, json_encode($job($cb)));
$old($cb, 80, null);
$st = stop_job_state($U(), $cb);
ok('bar 80, no gate row: stage 2, the bring is still to do', $st['stage'] === 2 && !$st['brought'], json_encode($job($cb)));
setg('repair_items_on', '0');
$old($cb, 95, null);
$st = stop_job_state($U(), $cb);
ok('bar 95, no gate row, crates were off (no gift in the old world): the bring is still to do', $st['stage'] === 2 && !$st['brought'], json_encode($job($cb)));
setg('repair_items_on', '1');

echo "== review: an act a Journey step asks for by name stays on offer while the step is open\n";
require_once APP_ROOT . '/includes/journey_v2.php';
$owlCh = q_one("SELECT * FROM quest_chapters WHERE slug = 'maplewold-m7-the-lighting'");
$owlTask = $owlCh ? q_one("SELECT * FROM quest_tasks WHERE chapter_id = ? AND alt LIKE 'act:r_na_owl_hoot%'", [(int)$owlCh['id']]) : null;
ok('Wren\'s Journey is on and The Lighting has the step "act:r_na_owl_hoot:3"', journey_v2_on() && $owlTask !== null);
$owlAt = function () use ($uid): array {
    $w = [];
    foreach (q("SELECT * FROM locations WHERE kind IN ('village', 'haven', 'market')")->fetchAll() as $l) {
        if (!stop_is_place($l)) continue;
        $p = stop_pool($l, null, $uid);
        foreach (array_merge($p['offer'], $p['later']) as $a) if ((string)$a['slug'] === 'r_na_owl_hoot') $w[] = (string)$l['slug'];
    }
    return $w;
};
if ($owlTask) {
    $reset();
    q('DELETE FROM user_quests WHERE user_id = ? AND chapter_id = ?', [$uid, (int)$owlCh['id']]);
    ok('the chapter not started: the act is on no job place', $owlAt() === [] && stop_job_journey_acts($uid) === [], implode(',', $owlAt()));
    db_insert('user_quests', ['user_id' => $uid, 'chapter_id' => (int)$owlCh['id'], 'stage' => 0, 'started_at' => now()]);
    $w = $owlAt();
    ok('the step open: the act is on offer at Maplewold towers and shrines (Mossgate among them), and nowhere else', stop_job_journey_acts($uid) === ['r_na_owl_hoot'] && in_array('v-na-2-3', $w, true)
        && !array_filter($w, fn($sl) => !in_array(stop_type_of($L($sl)), ['tower', 'shrine'], true) || stop_region_code($L($sl)) !== 'NA'), implode(',', $w));
    $moss = $L('v-na-2-3');
    q('UPDATE users SET location_id = ? WHERE id = ?', [(int)$moss['id'], $uid]); $stamp($moss);
    $r = stop_do($U(), $moss, 'r_na_owl_hoot', ['opt' => 0]);
    ok('it can be done there, feeds no Repairs, and the step counts the day (1 of 3)', $r[0] && $bar($moss) === 0 && journey_v2_eval($U(), $owlCh, null, 'act', 'r_na_owl_hoot', 3, 0, false) === [1, 3], json_encode($r));
    ok('the signature of the stop is still on offer beside it', in_array(stop_menu()['v-na-2-3']['sig'], $slugs(stop_pool($moss, null, $uid)['offer']), true));
    q('DELETE FROM user_quests WHERE user_id = ? AND chapter_id = ?', [$uid, (int)$owlCh['id']]);
    q('UPDATE users SET location_id = ? WHERE id = ?', [$home0, $uid]);
}

echo "== review: every stop type has a service in a world that already held its stop_acts rows (rope_yard, chowder_pot)\n";
$noServ = function (): int {
    $n = 0;
    foreach (q("SELECT * FROM locations WHERE kind IN ('village', 'haven')")->fetchAll() as $l) if (stop_job_place($l) && !array_filter(stop_pool($l, null, 0)['offer'], fn($a) => ($a['job_slot'] ?? '') === 'service')) $n++;
    return $n;
};
ok('a new world: every job place has a service on offer', $noServ() === 0, (string)$noServ());
q("DELETE FROM stop_acts WHERE slug IN ('rope_yard', 'chowder_pot')"); stop_acts(true);
ok('a world from before stop jobs (no rope_yard, no chowder_pot): its workshops and jetties have none', $noServ() > 0);
ok('stop_job_services_import adds the two rows', function_exists('stop_job_services_import') && stop_job_services_import() === 2 && isset(stop_acts()['rope_yard'], stop_acts()['chowder_pot']));
ok('...and every job place has a service again', $noServ() === 0, (string)$noServ());
ok('...a second run adds nothing', stop_job_services_import() === 0);
ok('bootstrap runs it once per world (marker stop_jobs_serv_v)', setting('stop_jobs_serv_v') === '1');


echo "== 8g owner decisions: perks rewired to the fixed menu (data/stop_perks_jobs.txt)\n";
foreach (['stop_mark_charges', 'stop_mark_flags', 'here_layout'] as $f) require_once APP_ROOT . '/includes/' . $f . '.php';
$PERKS8G = ['driftwood_fence_mended', 'paddle_beat_song', 'rain_gutter_reeds', 'new_rope_on_the_well', 'melon_in_the_quench_trough', 'coals_under_the_sand',
    'says_it_back_twice', 'the_baboon_has_your_towel', 'a_story_from_the_spider', 'cedar_shaving_broom'];
$catOn = mark_catalogue(true); $catOff = mark_catalogue(false);
$PERKS8G_MORE = ['samovar_never_cold', 'one_very_small_brush', 'roof_cloth_stretched_tight'];   // not on the review's list: found by the check below, same rule
$PERKS8G = array_merge($PERKS8G, $PERKS8G_MORE);
ok('the overlay file has exactly the 10 perks of the review and the 3 the check found, each a key of stop_perks.txt', array_keys(mark_catalogue_jobs()) == $PERKS8G && !array_diff($PERKS8G, array_keys($catOff)), implode(',', array_keys(mark_catalogue_jobs())));
ok('switch on: mark_catalogue() carries the overlay; nothing but effect, family and scope of those 13 rows differs', mark_catalogue() === $catOn
    && !array_filter($catOn, fn($p) => !in_array($p['key'], $PERKS8G, true) && $p !== $catOff[$p['key']])
    && !array_filter($PERKS8G, fn($k) => array_diff_key($catOn[$k], ['effect' => 1, 'family' => 1, 'scope' => 1]) != array_diff_key($catOff[$k], ['effect' => 1, 'family' => 1, 'scope' => 1]) || $catOn[$k]['effect'] === $catOff[$k]['effect']));
$fileRows = [];
foreach (stops_file_rows('stop_perks.txt') as $r) if (count($r) >= 14) $fileRows[$r[0]] = $r;
ok('switch off: every one of the 13 reads and is scoped exactly as stop_perks.txt has it', !array_filter($PERKS8G, fn($k) => $catOff[$k]['effect'] !== $fileRows[$k][8] || $catOff[$k]['family'] !== $fileRows[$k][9] || $catOff[$k]['scope'] !== mark_scope_parse($fileRows[$k][11])));
ok('the new texts: no em dash, no slot or trigger word shown, at most 160 characters', !array_filter($PERKS8G, fn($k) => preg_match('/—|–|slot|signature|trig/u', $catOn[$k]['effect']) || mb_strlen($catOn[$k]['effect']) > 160));
$latchPerk = function (string $key) use ($uid): array {
    $p = mark_catalogue()[$key];
    q('DELETE FROM stop_marks WHERE user_id = ? AND location_id = ? AND bar = ?', [$uid, (int)$p['loc_id'], $p['bar']]);
    db_insert('stop_marks', ['user_id' => $uid, 'location_id' => (int)$p['loc_id'], 'bar' => $p['bar'], 'perk_key' => $key, 'filled_on' => gclock_my_date(), 'latched_at' => now(), 'kept' => 0]);
    mark_latched($uid, (int)$p['loc_id'], true); mark_held($uid, true);
    return q_one('SELECT * FROM locations WHERE id = ?', [(int)$p['loc_id']]);
};
$goTo = function (array $l, int $energy = 3) use ($uid, $U, $stamp): void { q('UPDATE users SET location_id = ?, region_id = ?, energy = ?, game_minute = 600, carry_minutes = 0 WHERE id = ?', [(int)$l['id'], (int)$l['region_id'], $energy, $uid]); $stamp($l); $U(); };
$en = fn(): int => (int)q_val('SELECT energy FROM users WHERE id = ?', [$uid]);
$sigOf = fn(array $l): array => stop_acts()[stop_menu()[$l['slug']]['sig']];
$sigIn = fn(array $a): array => ['opt' => 0, 'pick' => 1, 'move' => 0, 'power' => 1];
$used = fn(string $key): bool => !mark_daily_available($uid, $key);
$doneToday = fn(array $l, string $slug): bool => in_array($slug, stop_done_today($uid, (int)$l['id']), true);
$servOf = function (array $l) use ($uid): ?array { foreach (stop_pool($l, null, $uid)['offer'] as $a) if (($a['job_slot'] ?? '') === 'service' && (int)$a['energy'] === 0 && in_array($a['kind'], ['rest'], true) && !str_contains((string)$a['spec'], 'cost=')) return $a; return null; };
ok('a gnome of this test can hold more than 8 energy (the +1 energy gifts need room)', max_energy($U()) > 8, (string)max_energy($U()));

// the four "1 energy less" perks: nothing on the fixed menu of their stop costs energy once the perk is held, so the charge gives 1 energy on the signature act (Fenmead: or on a work day)
foreach (['driftwood_fence_mended', 'rain_gutter_reeds', 'new_rope_on_the_well'] as $key) {   // Repairs perks: held only once the job is finished, so the signature alone
    $reset(); $noFree();
    $l = $latchPerk($key); $goTo($l); $sig = $sigOf($l);
    ok("$key: the stop is a job place, its signature is on offer, the perk is an A3 on slot=signature", stop_job_place($l) && in_array($sig['slug'], $slugs(stop_pool($l, null, $uid)['offer']), true) && mark_catalogue()[$key]['family'] === 'A3' && mark_catalogue()[$key]['scope']['slot'] === ['signature']);
    $ctxSig = mark_ctx_act($l, $sig, (int)$sig['energy']) + ['slug' => $sig['slug']];
    ok("$key: the signature act carries slot=signature and the charge is ready for it", ($ctxSig['slot'] ?? null) === ['signature'] && array_column(mark_charges_ready($uid, 'first_act_of_a_kind_at_the_stop', $ctxSig), 'key') === [$key]);
    foreach (stop_pool($l, null, $uid)['offer'] as $a) if (($a['job_slot'] ?? '') !== 'signature') {
        if (mark_charges_ready($uid, 'first_act_of_a_kind_at_the_stop', mark_ctx_act($l, $a, (int)$a['energy']) + ['slug' => $a['slug']])) ok("$key: NOT ready for {$a['slug']} ({$a['job_slot']})", false);
    }
    $e0 = $en();
    [$okD, $msg] = stop_do($U(), $l, $sig['slug'], $sigIn($sig));
    ok("$key: doing the signature ({$sig['slug']}, {$sig['kind']}, {$sig['energy']} energy) gives 1 energy, once", $okD && $en() === $e0 - (int)$sig['energy'] + 1 && str_contains($msg, '+1 energy') && str_contains($msg, mark_catalogue()[$key]['name']) && $used($key), $msg . ' e ' . $e0 . '>' . $en());
    $nextDay(); $goTo($l, max_energy($U()));
    [$okD, $msg] = stop_do($U(), $l, $sig['slug'], $sigIn($sig));
    ok("$key: with energy full the gift waits (the charge is kept for later)", $okD && !str_contains($msg, '+1 energy') && !$used($key), $msg);
}
foreach (['paddle_beat_song' => ['Fenmead', 'Paddle-Beat Song'], 'samovar_never_cold' => ['Thistleburrow', 'Samovar Never Cold']] as $key => [$pname, $perkName]) {   // Cheer perks: the signature or a work day
$reset(); $noFree();
$l = $latchPerk($key); $goTo($l, 6); $sig = $sigOf($l);
ok("$key: slot=signature,job at $pname", mark_catalogue()[$key]['scope']['slot'] === ['signature', 'job'] && $l['name'] === $pname && mark_catalogue()[$key]['name'] === $perkName && mark_catalogue()[$key]['family'] === 'A3');
$setp($l, 'job:v', 1); $setp($l, 'job:stage', 0); $setp($l, 'job:brought', 1); $setp($l, 'job:units', 0);
$jp = stop_job_plan($uid, $l); $roll(true); $e0 = $en();
[$okW, $msg] = stop_job_work($U(), $l, 0);
ok("$key: a work session of the repair job gives 1 energy (the session still costs its energy)", $okW && $en() === $e0 - $jp['energy'] + 1 && str_contains($msg, '+1 energy') && str_contains($msg, $perkName) && $used($key), $msg . ' e ' . $e0 . '>' . $en());
$e0 = $en();
[$okD, $msg] = stop_do($U(), $l, $sig['slug'], $sigIn($sig));
ok("$key: the signature later the same day gives nothing more (once a day)", $okD && $en() === $e0 - (int)$sig['energy'] && !str_contains($msg, '+1 energy'), $msg);
$nextDay(); $goTo($l, 6); $e0 = $en();
[$okD, $msg] = stop_do($U(), $l, $sig['slug'], $sigIn($sig));
ok("$key: next day the signature act comes first and gives the 1 energy", $okD && $en() === $e0 - (int)$sig['energy'] + 1 && str_contains($msg, '+1 energy') && $used($key), $msg);
$e0 = $en(); $roll(true);
[$okW, $msg] = stop_job_work($U(), $l, 0);
ok("$key: ...and the work session after it gives nothing more", $okW && $en() === $e0 - $jp['energy'] && !str_contains($msg, '+1 energy'), $msg);
}

// the two gifts
foreach (['melon_in_the_quench_trough' => 'watermelon', 'coals_under_the_sand' => 'taro'] as $key => $gift) {
    $reset(); $noFree(); $setq($gift, 0);
    $l = $latchPerk($key); $goTo($l, 10); $sig = $sigOf($l);
    ok("$key: slot=signature,job, the gift is the item $gift", mark_catalogue()[$key]['scope']['slot'] === ['signature', 'job'] && $item($gift) > 0 && str_contains(mark_catalogue()[$key]['effect'], "($gift)"));
    [$okD, $msg] = stop_do($U(), $l, $sig['slug'], $sigIn($sig));
    ok("$key: the signature act ({$sig['slug']}, {$sig['kind']}) gives one $gift", $okD && $qty($gift) === 1 && $used($key) && str_contains($msg, mark_catalogue()[$key]['name']), $msg);
    $setp($l, 'job:v', 1); $setp($l, 'job:stage', 0); $setp($l, 'job:brought', 1); $setp($l, 'job:units', 0); $roll(false);
    [$okW, $msg] = stop_job_work($U(), $l, 0);
    ok("$key: a work session the same day gives no second $gift", $okW && $qty($gift) === 1, $msg);
    $nextDay(); $goTo($l, 10); $roll(false);
    [$okW, $msg] = stop_job_work($U(), $l, 0);
    ok("$key: next day a work session of the repair job gives one $gift (a miss counts too)", $okW && $qty($gift) === 2 && $used($key) && str_contains($msg, mark_catalogue()[$key]['name']), $msg);
    [$okD, $msg] = stop_do($U(), $l, $sig['slug'], $sigIn($sig));
    ok("$key: ...and the signature after it none", $okD && $qty($gift) === 2, $msg);
    $setq($gift, 0);
}
$roll(null);
// a work session takes only the charges that name slot=job: a first-act perk without a slot keeps to stop acts (plan 8c)
$reset(); $noFree();
$anyAct = mark_catalogue()['dry_kindling_under_cover'];   // "the first check act you do at Fernden costs 1 less energy": no slot
$l = q_one('SELECT * FROM locations WHERE id = ?', [(int)$anyAct['loc_id']]);
db_insert('stop_marks', ['user_id' => $uid, 'location_id' => (int)$l['id'], 'bar' => 'larder', 'perk_key' => $anyAct['key'], 'filled_on' => gclock_my_date(), 'latched_at' => now(), 'kept' => 0]);   // held (under the Larder row, so the job is still open)
mark_latched($uid, (int)$l['id'], true); mark_held($uid, true); $goTo($l, 10);
$setp($l, 'job:v', 1); $setp($l, 'job:stage', 0); $setp($l, 'job:brought', 1); $setp($l, 'job:units', 0);
$jp = stop_job_plan($uid, $l); $e0 = $en();
[$okW, $msg] = stop_job_work($U(), $l, 0);
ok('a first-act charge without slot=job (dry_kindling_under_cover) is not taken by a work session, and the session costs its full energy', stop_job_place($l) && !isset($anyAct['scope']['slot']) && in_array($anyAct['key'], array_column(mark_held($uid), 'key'), true) && $okW && !$used($anyAct['key']) && $en() === $e0 - $jp['energy'] && !str_contains($msg, $anyAct['name']), $msg);

// the two replays: a miss at the stop's own signature act can be played again
foreach (['says_it_back_twice' => 'Echonook', 'the_baboon_has_your_towel' => 'Pinecombe'] as $key => $name) {
    $reset(); $noFree();
    $l = $latchPerk($key); $sig = $sigOf($l);
    ok("$key: $name, trig lost_contest_replay and lost_signature_replay", $l['name'] === $name && mark_catalogue()[$key]['scope']['trig'] === ['lost_contest_replay', 'lost_signature_replay']);
    $specWas = (string)$sig['spec'];
    if ($sig['kind'] === 'check') { q('UPDATE stop_acts SET spec = ? WHERE slug = ?', [preg_replace('/:\d+:/', ':40:', $specWas), $sig['slug']]); stop_acts(true); }   // test only: a check that all but always misses
    $missMsg = null; $winLeft = false;
    for ($d = 0; $d < 40 && $missMsg === null; $d++) {
        $goTo($l, 10);
        [$okD, $msg] = stop_do($U(), $l, $sig['slug'], $sigIn($sig));
        if ($okD && $doneToday($l, $sig['slug'])) { if ($used($key)) $winLeft = true; $nextDay(); continue; }   // a win: the act stays done for the day, the charge is kept
        if ($okD) $missMsg = $msg;   // done, and not in today's list: the replay took the log row away
    }
    ok("$key: a win at the signature keeps the charge", !$winLeft);
    ok("$key: a miss at the signature ({$sig['slug']}, {$sig['kind']}): it can be played again today, the charge is used", $missMsg !== null && str_contains($missMsg, 'You can play it again today') && !$doneToday($l, $sig['slug']) && $used($key), (string)$missMsg);
    $miss2 = null;
    for ($t = 0; $t < 40 && $miss2 === null && !$doneToday($l, $sig['slug']); $t++) {   // the replay itself; a second miss the same day is final
        [$okD, $msg] = stop_do($U(), $l, $sig['slug'], $sigIn($sig));
        $miss2 = $msg;
    }
    ok("$key: the replay is played once: after it the act is done for the day, with no second replay", $miss2 !== null && $doneToday($l, $sig['slug']) && !str_contains($miss2, 'You can play it again today'), (string)$miss2);
    if ($sig['kind'] === 'check') { q('UPDATE stop_acts SET spec = ? WHERE slug = ?', [$specWas, $sig['slug']]); stop_acts(true); }
    // another stop of the region: its signature miss gives no replay (the perk's own stop only); a lost contest there still does (as before)
    $other = null;
    foreach (q("SELECT * FROM locations WHERE region_id = ? AND kind = 'village' AND id <> ? ORDER BY id", [(int)$l['region_id'], (int)$l['id']])->fetchAll() as $o) if (stop_job_place($o) && $sigOf($o)['kind'] !== 'contest') { $other = $o; break; }
    $nextDay();
    $oSig = $sigOf($other);
    ok("$key: a signature miss at another stop of the region ({$other['name']}) gives no replay", !mark_signature_replay($uid, mark_ctx_act($other, $oSig, 0) + ['slug' => $oSig['slug']]) && !$used($key));
    ok("$key: a lost contest anywhere in the region is still replayed", count(mark_charges_ready($uid, 'lost_contest_replay', mark_ctx_loc((int)$other['id']) + ['kind' => 'contest'])) === 1);
}

// the web of A Story From the Spider
$reset(); $noFree();
$l = $latchPerk('a_story_from_the_spider'); $goTo($l, 10); mkf_cache_reset();
$rows = array_column(stop_pool($l, null, $uid)['offer'], null, 'slug'); $sig = $sigOf($l);
$fx = mark_flag_fx($uid, 'stop_act', ['u' => $U(), 'loc' => $l, 'a' => $rows[$sig['slug']]]);
ok('a_story_from_the_spider: at Cloverbottom the stop\'s own act wears the web until it is tried', $l['name'] === 'Cloverbottom' && count($fx['tag']) === 1 && str_contains($fx['tag'][0], 'not tried yet'), json_encode($fx));
$webElse = array_filter($rows, fn($a) => ($a['job_slot'] ?? '') !== 'signature' && $a['kind'] !== 'lore' && mark_flag_fx($uid, 'stop_act', ['u' => $U(), 'loc' => $l, 'a' => $a])['tag']);
ok('a_story_from_the_spider: no web on the services or the special', !$webElse, implode(',', array_keys($webElse)));
[$okD] = stop_do($U(), $l, $sig['slug'], $sigIn($sig)); mkf_cache_reset();
ok('a_story_from_the_spider: tried once, the web is gone', $okD && !mark_flag_fx($uid, 'stop_act', ['u' => $U(), 'loc' => $l, 'a' => $rows[$sig['slug']]])['tag']);
$loreAct = null; foreach (stop_acts() as $a) if ($a['kind'] === 'lore') { $loreAct = $a; break; }
ok('a_story_from_the_spider: a lore act not heard yet still wears it (market towns)', $loreAct && str_contains(implode('', mark_flag_fx($uid, 'stop_act', ['u' => $U(), 'loc' => $market, 'a' => $loreAct])['tag']), 'not heard yet'));

// Cedar-Shaving Broom: not rewired (an ingredient back needs a craft act); its text now says where the craft acts are
$reset();
$l = $latchPerk('cedar_shaving_broom');
$menaTown = q_one("SELECT l.* FROM locations l JOIN regions g ON g.id = l.region_id WHERE g.code = 'MENA' AND l.kind = 'market' ORDER BY l.id LIMIT 1");
$menaCraft = array_filter(stop_acts(), fn($a) => $a['kind'] === 'craft' && (int)$a['tier'] === 0 && in_array(stop_type_of($menaTown), array_map('trim', explode(',', (string)$a['types'])), true) && (trim((string)($a['region'] ?? '')) === '' || in_array('MENA', array_map('trim', explode(',', (string)$a['region'])), true)));
ok('cedar_shaving_broom: same trigger as before; the text names ' . $menaTown['name'] . ', which has craft acts', mark_catalogue()['cedar_shaving_broom']['scope'] === $catOff['cedar_shaving_broom']['scope'] && str_contains(mark_catalogue()['cedar_shaving_broom']['effect'], 'at the ' . preg_replace('/^The /', '', $menaTown['name'])) && !stop_job_place($menaTown) && count($menaCraft) > 0, (string)count($menaCraft));
ok('cedar_shaving_broom: ready for a craft act at the market town', count(mark_charges_ready($uid, 'craft_ingredients_back', mark_ctx_act($menaTown, reset($menaCraft), 0))) === 1);

// the two "kinder" perks whose stop has no check: a pick's wrong guess comes right, a contest's lost throw is thrown again
foreach (['one_very_small_brush' => 'pick', 'roof_cloth_stretched_tight' => 'contest'] as $key => $kindWant) {
    $reset(); $noFree();
    $l = $latchPerk($key); $sig = $sigOf($l); $goTo($l, 10);
    $ctxSig = mark_ctx_act($l, $sig, (int)$sig['energy']) + ['slug' => $sig['slug']];
    $serv = null; foreach (stop_pool($l, null, $uid)['offer'] as $a) if (($a['job_slot'] ?? '') === 'service') { $serv = $a; break; }
    ok("$key: an F16 place perk on slot=signature; the stop's signature is a $kindWant; it counts 3 there and nothing on a service or without a slot", mark_catalogue()[$key]['family'] === 'F16' && mark_catalogue()[$key]['scope']['slot'] === ['signature'] && $sig['kind'] === $kindWant
        && mark_slot_pct($uid, 'check', $ctxSig) === 3 && $serv && mark_slot_pct($uid, 'check', mark_ctx_act($l, $serv, 0)) === 0 && mark_slot_pct($uid, 'check', array_diff_key($ctxSig, ['slot' => 1])) === 0 && mark_fx($uid, 'check', array_diff_key($ctxSig, ['slot' => 1])) === 0, json_encode($ctxSig));
    $plays = $kindWant === 'pick' ? 14 : 400;   // a contest: a lost throw thrown again can lose again (1 in 9 against 1 in 3), so count over many plays
    $lost = fn(string $m): bool => $kindWant === 'pick' ? str_contains($m, ' It was number ') : !str_contains($m, setting('currency_name'));   // a wrong pick names the right number; only a lost contest pays no coins (win and draw do)
    ok("$key: a lost {$kindWant} pays no coins, a win or a draw does (how this test tells them apart)", !preg_match('/(^|,)\s*c=/', (string)$sig['lose']) && (bool)preg_match('/(^|,)\s*c=/', (string)$sig['win']));
    $GLOBALS['gv_test_mark_roll'] = true;   // the 3% comes up every time
    $missWith = 0;
    for ($d = 0; $d < $plays; $d++) { [$okD, $m] = stop_do($U(), $l, $sig['slug'], $sigIn($sig)); if (!$okD) { $missWith = 999; break; } if ($lost($m)) $missWith++; $nextDay(); $goTo($l, 10); }
    $GLOBALS['gv_test_mark_roll'] = false;   // the 3% never comes up
    $missNo = 0;
    for ($d = 0; $d < $plays; $d++) { [$okD, $m] = stop_do($U(), $l, $sig['slug'], $sigIn($sig)); if (!$okD) { $missNo = -999; break; } if ($lost($m)) $missNo++; $nextDay(); $goTo($l, 10); }
    unset($GLOBALS['gv_test_mark_roll']);
    if ($kindWant === 'pick') ok("$key: when the mark's chance comes up a wrong guess comes right (0 misses in $plays), when it does not the pick can miss ($missNo)", $missWith === 0 && $missNo > 0, "$missWith / $missNo");
    else ok("$key: when the mark's chance comes up a lost throw is thrown again: far fewer losses in $plays plays ($missWith against $missNo)", $missWith <= 80 && $missNo > 80, "$missWith / $missNo");
}

echo "== 8g: every perk of a village or haven that needs a stop act can trigger with the switch on\n";
// The acts a job place can ever offer: its signature, its special, its services (stop_job_pool, any hour), and a work session of its job. A perk that
// is tied to stop acts (a first-act, first-rest, replay or craft charge; a number perk scoped by act kind, tag or festival; the web flag) must fit
// one of them at its own stop. A charge scoped to a region may instead fit a craft or contest act somewhere in that region (the market town counts).
$actCands = function (array $l) use ($uid): array {
    $out = [];
    $p = stop_pool($l, null, 0);
    foreach (array_merge($p['offer'], $p['later']) as $a) if (in_array($a['job_slot'] ?? '', ['signature', 'special', 'service'], true)) $out[] = [$a, mark_ctx_act($l, $a, (int)$a['energy']) + ['slug' => (string)$a['slug']]];
    $jw = ['slug' => 'job_work', 'kind' => 'job', 'name' => 'Repair job', 'blurb' => '', 'energy' => 1, 'win' => STOP_JOB_WIN, 'lose' => STOP_JOB_MISS];
    $out[] = [$jw, mark_ctx_act($l, $jw, 1) + ['slug' => 'job_work']];
    return $out;
};
$regionActs = function (string $code, string $kind) use ($stops): bool {   // a $kind act somewhere in the region: on a job place's menu, or in the old pool of its market town
    foreach (q("SELECT l.* FROM locations l JOIN regions g ON g.id = l.region_id WHERE g.code = ? AND l.kind IN ('village', 'haven', 'market')", [$code])->fetchAll() as $o) {
        if (!stop_is_place($o)) continue;
        if (stop_job_place($o)) { $p = stop_pool($o, null, 0); foreach (array_merge($p['offer'], $p['later']) as $a) if ($a['kind'] === $kind) return true; continue; }
        foreach (stop_acts() as $a) if ($a['kind'] === $kind && (int)$a['tier'] === 0 && !isset(stop_sig_slugs()[$a['slug']]) && in_array(stop_type_of($o), array_map('trim', explode(',', (string)$a['types'])), true)
            && (trim((string)($a['region'] ?? '')) === '' || in_array($code, array_map('trim', explode(',', (string)$a['region'])), true))) return true;
    }
    return false;
};
$perkCheck = function (array $cat) use ($actCands, $regionActs, $uid): array {
    $bad = []; $n = 0; $byRegion = [];
    $locs = [];
    foreach ($cat as $key => $p) {
        if ((int)$p['loc_id'] < 1) continue;
        $l = $locs[$p['loc_id']] ??= q_one('SELECT * FROM locations WHERE id = ?', [(int)$p['loc_id']]);
        if (!in_array($l['kind'], ['village', 'haven'], true) || !stop_job_place($l)) continue;
        $trigs = $p['scope']['trig'] ?? [];
        $timed = fn(array $ctx): array => array_intersect_key($p['scope'], ['we' => 1, 'dp' => 1, 'se' => 1]) + (isset($p['scope']['fest']) ? ['fest' => ['1']] : []) + $ctx;   // its weather, hour, season or festival day can come
        $cands = $actCands($l);
        $fit = null;
        if ($p['class'] === 'D' && in_array('first_act_of_a_kind_at_the_stop', $trigs, true)) {
            $fit = (bool)array_filter($cands, fn($c) => mark_charge_fits($p, 'first_act_of_a_kind_at_the_stop', $timed($c[1]))
                && ($c[0]['kind'] !== 'job' || ($p['family'] === 'A3' && in_array('job', $p['scope']['slot'] ?? [], true)))   // mark_job_charges
                && ($p['family'] !== 'A1' || (int)$c[0]['energy'] > 0));   // 1 energy less needs an act that costs energy
        } elseif ($p['class'] === 'D' && in_array('first_rest_act_at_the_stop', $trigs, true)) {
            $fit = (bool)array_filter($cands, fn($c) => $c[0]['kind'] === 'rest' && mark_charge_fits($p, 'first_rest_act_at_the_stop', $timed($c[1])));
        } elseif ($p['class'] === 'D' && in_array('lost_contest_replay', $trigs, true)) {
            $fit = (bool)array_filter($cands, fn($c) => ($c[0]['kind'] === 'contest' && mark_charge_fits($p, 'lost_contest_replay', $timed($c[1])))
                || (in_array('lost_signature_replay', $trigs, true) && ($c[1]['slot'] ?? []) === ['signature'] && in_array($c[0]['kind'], ['check', 'pick', 'power', 'contest'], true) && mark_charge_fits($p, 'lost_signature_replay', $timed($c[1]))));
            if (!$fit && isset($p['scope']['region']) && $regionActs((string)$p['scope']['region'][0], 'contest')) { $fit = true; $byRegion[] = $key; }
        } elseif ($p['class'] === 'D' && in_array('craft_ingredients_back', $trigs, true)) {
            $fit = (bool)array_filter($cands, fn($c) => $c[0]['kind'] === 'craft' && mark_charge_fits($p, 'craft_ingredients_back', $timed($c[1])));
            if (!$fit && isset($p['scope']['region']) && $regionActs((string)$p['scope']['region'][0], 'craft')) { $fit = true; $byRegion[] = $key; }
        } elseif (in_array($p['class'], ['W', 'P'], true) && array_intersect_key($p['scope'], ['kind' => 1, 'tag' => 1, 'fest' => 1, 'slot' => 1]) && !array_intersect($p['scope']['kind'] ?? [], ['chat', 'gift'])) {
            $fit = (bool)array_filter($cands, fn($c) => $c[0]['kind'] !== 'job' && mark_scope_fits($p, $timed($c[1]))
                && ($p['family'] !== 'F16' || $c[0]['kind'] === 'check' || (isset($p['scope']['slot']) && in_array($c[0]['kind'], ['pick', 'contest'], true))));   // a kinder check needs a check; one that names a slot also reaches a pick or a contest (mark_slot_pct)
        } elseif ($key === 'a_story_from_the_spider') {
            $fit = (bool)array_filter($cands, fn($c) => $c[0]['kind'] === 'lore' || ($c[1]['slot'] ?? []) === ['signature']) && function_exists('mkf_lore_unheard')
                && str_contains((string)file_get_contents(APP_ROOT . '/includes/stop_mark_flags.php'), "=== 'signature'");
            if ($cat[$key]['effect'] === mark_catalogue(false)[$key]['effect']) $fit = (bool)array_filter($cands, fn($c) => $c[0]['kind'] === 'lore');   // the old text speaks of lore acts only
        }
        if ($fit === null) continue;
        $n++;
        if (!$fit) $bad[] = $key;
    }
    sort($bad); sort($byRegion);
    return [$n, $bad, $byRegion];
};
$reset(); mark_held($uid, true);
[$nChk, $badOn, $viaRegion] = $perkCheck(mark_catalogue(true));
[$nChk0, $badOff] = $perkCheck(mark_catalogue(false));
ok("with the overlay: all $nChk act-bound perks of the villages and havens can trigger at their own stop (or, for a region charge, in the region)", $nChk >= 20 && $badOn === [], implode(',', $badOn));
ok('...only Cedar-Shaving Broom needs another stop of its region for that (the market town\'s craft acts)', $viaRegion === ['cedar_shaving_broom'], implode(',', $viaRegion));
$sixDead = ['coals_under_the_sand', 'driftwood_fence_mended', 'melon_in_the_quench_trough', 'new_rope_on_the_well', 'paddle_beat_song', 'rain_gutter_reeds'];
$wantOff = array_merge($sixDead, $PERKS8G_MORE, ['a_story_from_the_spider']); sort($wantOff);
ok('the check has teeth: on the bare stop_perks.txt it finds the six perks the review named, three more (samovar_never_cold, one_very_small_brush, roof_cloth_stretched_tight) and A Story From the Spider at its own stop, and no other', $nChk0 === $nChk && $badOff === $wantOff, implode(',', $badOff));
echo '     without the overlay the check fails for: ' . implode(', ', $badOff) . "\n";

echo "== 8g: switch off, the perks work as they always did\n";
setg('stop_jobs_on', '0'); mark_held($uid, true);
ok('off: mark_catalogue() is the bare file', mark_catalogue() === $catOff);
$reset();
$l = $latchPerk('driftwood_fence_mended');
$tend = mark_ctx_loc((int)$l['id']) + ['kind' => 'tend', 'slug' => 'zz_tend'];
ok('off: driftwood_fence_mended is an A1 again: a tend act costs 1 less, a check act does not', mark_catalogue()['driftwood_fence_mended']['family'] === 'A1' && mark_act_charges($uid, mark_ctx_loc((int)$l['id']) + ['kind' => 'check', 'slug' => 'other_thing'], 2)[0] === 2 && mark_act_charges($uid, $tend, 2)[0] === 1);
$reset();
$l = $latchPerk('melon_in_the_quench_trough'); $setq('watermelon', 0);
$sig = $sigOf($l);
ok('off: no act carries a slot, the signature is no trigger', !isset(mark_ctx_act($l, $sig, 0)['slot']) && mark_act_slot($l, $sig) === '' && mark_act_charges($uid, mark_ctx_act($l, $sig, 0) + ['slug' => $sig['slug']], 0)[1] === [] && $qty('watermelon') === 0);
ok('off: melon_in_the_quench_trough fires on a craft act, as before', count(mark_act_charges($uid, mark_ctx_loc((int)$l['id']) + ['kind' => 'craft', 'slug' => 'zz_craft'], 0)[1]) === 1 && $qty('watermelon') === 1);
$setq('watermelon', 0);
$reset();
$l = $latchPerk('says_it_back_twice'); $sig = $sigOf($l);
ok('off: says_it_back_twice has no signature replay; a lost contest in the region is still replayed', mark_catalogue()['says_it_back_twice']['scope']['trig'] === ['lost_contest_replay'] && !mark_signature_replay($uid, mark_ctx_act($l, $sig, 0) + ['slug' => $sig['slug'], 'slot' => ['signature']])
    && count(mark_charges_ready($uid, 'lost_contest_replay', mark_ctx_loc((int)$l['id']) + ['kind' => 'contest'])) === 1);
$reset();
$l = $latchPerk('a_story_from_the_spider'); mkf_cache_reset();
$rows = array_column(stop_pool($l, null, $uid)['offer'], null, 'slug');
ok('off: a_story_from_the_spider webs lore acts only (no pool row is marked as a signature)', !array_filter($rows, fn($a) => $a['kind'] !== 'lore' && mark_flag_fx($uid, 'stop_act', ['u' => $U(), 'loc' => $l, 'a' => $a])['tag']) && !array_filter($rows, fn($a) => isset($a['job_slot'])));
setg('stop_jobs_on', '1'); mark_held($uid, true); $reset();

echo "== 8g: an open haven's picture follows its repair job, like a village's\n";
$openH = []; foreach ($stops as $code => $list) foreach ($list as $s) if ($s['kind'] === 'haven' && (int)$s['ruined'] === 0) $openH[] = $L($s['slug']);
ok('12 open havens, each a job place whose picture follows the job; no ruined haven and no village does by this rule', count($openH) === 12 && !array_filter($openH, fn($h) => !stop_art_job_haven($h)) && !stop_art_job_haven($ruin) && !stop_art_job_haven($cb) && !stop_art_job_haven($market));
$reset(); $noFree(); $roll(true);
$artSt = function (array $l) use ($uid): string { stop_art_reset(); mark_latched($uid, (int)$l['id'], true); return stop_art_state($uid, $l); };
$card = function (array $l) use ($uid): string { stop_art_reset(); mark_latched($uid, (int)$l['id'], true); return stop_art_card_html($uid, $l); };
q('DELETE FROM stop_stamps WHERE user_id = ? AND location_id = ?', [$uid, (int)$open['id']]);
ok('not visited yet: unknown (as before)', $artSt($open) === 'unknown');
$goTo($open, 30);
$c = $card($open);
ok('visited, job not started: Ruined, with the Repairs bar of the job (0 of 100), not "Fixed"', $artSt($open) === 'ruin' && str_contains($c, 'sart-cap-ruin') && str_contains($c, 'data-sart-state="ruin"') && str_contains($c, 'Ruined') && !str_contains($c, 'Fixed') && str_contains($c, 'Repairs 0 of 100') && str_contains($c, 'aria-label="Repairs"') && str_contains($c, 'data-sart-max="100"'), strip_tags($c));
ok('...the next line speaks of the repair job, not of a rebuild', str_contains($c, 'Finish stage 1 of the repair job') && !str_contains($c, 'Take on the repair here'), strip_tags($c));
ok('...the same word on the stop page tag, the dock and the route picture', str_contains(stop_art_here_tag_html($uid, $open), 'Ruined') && stop_art_state_here($uid, $open) === 'ruin' && str_contains(stop_art_route_img(['id' => (int)$open['id'], 'kind' => 'haven'], 'x', $uid), 'sart-ruin'));
$jp = stop_job_plan($uid, $open); $said = '';
for ($d = 0; $d < 12 && $job($open)[0] < 1; $d++) {   // stage 1: bring, then work day by day
    $st = stop_job_state($U(), $open);
    if (!$st['brought']) { foreach ($jp['needs'][$st['stage']] as [$t, $q2]) { $ls = repair_locals($jp['plan']['code']); if (isset($ls[$t])) $setq($ls[$t], $q2); } [$okB, $m] = stop_job_bring($U(), $open); if (!$okB) { $said .= ' BRING: ' . $m; break; } }
    ok('...still Ruined while stage 1 is open (bar ' . $bar($open) . ')', $artSt($open) === 'ruin');
    [$okW, $m] = stop_job_work($U(), $open, 0); $said .= ' ' . $m;
    $nextDay(); $goTo($open, 30);
}
$c = $card($open);
ok('stage 1 done: Being worked on, Repairs 34 of 100, and the scaffolding line was said', $job($open)[0] === 1 && $artSt($open) === 'work' && $bar($open) === 34 && str_contains($c, 'sart-cap-work') && str_contains($c, 'Being worked on') && str_contains($c, 'Repairs 34 of 100') && !str_contains($c, 'Fixed') && str_contains($said, 'The scaffolding is up at ' . $open['name']), strip_tags($c) . ' | ' . $said);
$setp($open, 'job:stage', 2); $setp($open, 'job:brought', 1); $setp($open, 'job:units', $jp['units_need'] - 1); stop_prog_set($uid, (int)$open['id'], 'meter:repairs', 90, ['d' => gclock_my_date(), 'mk' => 1, 'job' => 1]);
ok('stage 3 under way: still Being worked on', $artSt($open) === 'work');
[$okW, $m] = stop_job_work($U(), $open, 0);
$c = $card($open);
ok('the job done: Fixed, and the mended line was said', $okW && $latched($open) && $artSt($open) === 'fixed' && str_contains($c, 'sart-cap-fixed') && str_contains($c, 'Fixed') && str_contains($m, $open['name'] . ' is mended'), $m . ' | ' . strip_tags($c));
$hfile = here_layout_file('haven');
ok('the pictures: no ruin / work twin is drawn for the haven scene, so it keeps its picture under the state filter; the small picture of its stop type has twins', !is_file(APP_ROOT . '/assets/img/scenes/' . substr($hfile, 0, -4) . '-ruin.png') && stop_art_cls($hfile, 'ruin') === 'sart-ruin sart-filter' && stop_art_cls($hfile, 'work') === 'sart-work sart-filter'
    && stop_art_is_twin(stop_art_small(stop_type_of($open), 'ruin'), 'ruin'), $hfile . ' ' . stop_art_small(stop_type_of($open), 'ruin'));
$reset(); $goTo($ruin, 30);
$c = $card($ruin);
ok('a ruined haven is untouched: its rebuild stages ("Stage 0 of 4")', $artSt($ruin) === 'ruin' && str_contains($c, 'Stage 0 of ' . count(REBUILD_STAGES)) && str_contains($c, 'aria-label="Repair stages"'), strip_tags($c));
setg('stop_jobs_on', '0'); $reset(); $stamp($open);
$c = $card($open);
ok('switch off: the open haven is Fixed with no bar, as before', !stop_art_job_haven($open) && $artSt($open) === 'fixed' && str_contains($c, 'sart-cap-fixed') && str_contains($c, 'data-sart-max="0"'), strip_tags($c));
setg('stop_jobs_on', '1'); $roll(null);
q('UPDATE users SET location_id = ?, region_id = (SELECT region_id FROM locations WHERE id = ?) WHERE id = ?', [$home0, $home0, $uid]);

$reset();
echo $fails ? "$fails FAILED\n" : "ok\n";
