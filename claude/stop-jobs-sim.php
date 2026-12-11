<?php
// Stop jobs simulation (claude/plan-stop-jobs.md, proposal section 3 step 5): how long does a repair job take, and how full are Larder and Cheer by then?
//
// Plays the gnome "sprout" through one village per region tier (1 to 5). The gnome has the level the region recommends and that level's stat points
// spread evenly over the seven stats. One visit per game day, arriving at 10:00 with full energy. On a visit the gnome:
//   new system (stop_jobs_on 1): hands over the stage's materials when they are due (the sim puts exactly the missing items in the satchel and counts
//       them), does one work session with the approach that has the best chance, plays the signature act, uses one service;
//   old system (stop_jobs_on 0): does the first 3 acts on offer and hands in a crate when Repairs is held (items counted the same way),
//       for the SAME number of visits the job took in that trial.
// Rolls are the game's own (random), so each village is played TRIALS times and the table shows averages. Short stat boosts an act pays ("+1 Charm for
// 30 minutes") are cleared at each new game day: they run on real time and would otherwise pile up in a run that plays 12 days in a second.
//
// NEVER run this on the repo's game/ folder: it rewrites the gnome and settings. Use an installed temp copy:
//   T=$(mktemp -d); cp -r game "$T/game"; rm -rf "$T/game/data" "$T/game/config.php"; mkdir "$T/game/data"
//   WALK_SETTINGS="" TMPDIR="$T" bash tests/walk.sh "$T/game" 10990 tests/router.php | grep '^installed'
//   php claude/stop-jobs-sim.php "$T/game" [TRIALS=30]
$_SERVER['SCRIPT_NAME'] = '/here.php';
define('GV_TEST_NO_CALENDAR', true);   // no calendar day (it would double bar points on some real dates)
if (empty($argv[1]) || !is_file($argv[1] . '/includes/bootstrap.php')) { fwrite(STDERR, "usage: php stop-jobs-sim.php INSTALLED_GAME_COPY [TRIALS]\n"); exit(2); }
if (realpath($argv[1]) === realpath(__DIR__ . '/../game')) { fwrite(STDERR, "refusing to run on the repo's game/ folder\n"); exit(2); }
require $argv[1] . '/includes/bootstrap.php';
foreach (['adventure', 'stops', 'local', 'stop_marks', 'stop_folk', 'stop_art', 'repair_needs', 'rebuild', 'gnome', 'progression'] as $f) require_once APP_ROOT . '/includes/' . $f . '.php';
$TRIALS = max(1, (int)($argv[2] ?? 30));
$_SESSION = [];
function setg(string $k, string $v): void { set_setting($k, $v); setting('__reload__'); }
if (!function_exists('stop_job_state')) { fwrite(STDERR, "includes/stop_jobs.php is not loaded\n"); exit(2); }
setg('maplewold_side_quests_open', '0');   // no village-quest act pushed to the front of the menu
if (setting('stop_art_types_done') !== '1' && function_exists('stop_art_types_sync')) stop_art_types_sync();
stop_types(true); stop_acts(true);

$uid = (int)q_val("SELECT id FROM users WHERE username = 'sprout'");
if ($uid < 1) { fwrite(STDERR, "no gnome 'sprout' (install the copy with tests/walk.sh)\n"); exit(2); }
$U = function () use ($uid): array { $u = q_one('SELECT * FROM users WHERE id = ?', [$uid]); $GLOBALS['CURRENT_USER'] = $u; return $u; };
$home = (int)$U()['home_village_id'];
q("DELETE FROM expeditions WHERE user_id = ? AND status = 'active'", [$uid]);
// the gnome's own stats as created, kept in the copy's data/ so a second run does not start from the stats the first run left behind
$baseFile = APP_ROOT . '/data/stop-jobs-sim-base.json';
$base = is_file($baseFile) ? (array)json_decode((string)file_get_contents($baseFile), true) : [];
if (count($base) !== count(GNOME_STATS)) { $base = []; foreach (array_keys(GNOME_STATS) as $s) $base[$s] = (int)($U()['stat_' . $s] ?? 10); file_put_contents($baseFile, json_encode($base)); }
$item = fn(string $slug): int => (int)q_val('SELECT id FROM items WHERE slug = ?', [$slug]);

/** Put what a bring / crate is short of into the satchel; returns nothing. */
$stock = function (array $needs, string $code) use ($uid, $item): void {
    $pick = repair_crate_pick($uid, $needs, $code);
    $loc = repair_locals($code);
    foreach ($pick['short'] as [$tok, $n]) {
        $id = match ($tok) {
            'a', 'b' => $item($loc[$tok]),
            'built' => $item('timber-plank'),
            'fine' => (int)q_val("SELECT item_id FROM gatherables g JOIN items i ON i.id = g.item_id WHERE g.rarity = 'uncommon' AND i.slug NOT IN (?, ?) ORDER BY i.base_price, i.id LIMIT 1", [$loc['a'], $loc['b']]),
            'rare' => (int)q_val("SELECT item_id FROM gatherables g JOIN items i ON i.id = g.item_id WHERE g.rarity = 'rare' AND i.slug NOT IN (?, ?) ORDER BY i.base_price DESC, i.id LIMIT 1", [$loc['a'], $loc['b']]),
            'meal' => (int)q_val("SELECT i.id FROM items i WHERE i.category = 'food' AND i.slug NOT LIKE 'bought-%' AND i.id IN (SELECT output_item_id FROM recipes WHERE category = 'cooking' AND tier IN ('meal', 'feast')) ORDER BY i.base_price, i.id LIMIT 1"),
            default => 0,
        };
        if ($id > 0) give_item($uid, $id, $n);
    }
};
$takeCount = fn(array $needs, string $code): int => array_sum(array_map(fn($t) => (int)$t[1], repair_crate_pick($uid, $needs, $code)['take']));

$reset = function (int $level, bool $freeCrates) use ($uid, $U, $base): void {
    $had = q('SELECT DISTINCT location_id FROM stop_marks WHERE user_id = ?', [$uid])->fetchAll(PDO::FETCH_COLUMN);
    foreach (['stop_marks', 'stop_prog', 'stop_log', 'stop_friend', 'user_items'] as $t) q("DELETE FROM $t WHERE user_id = ?", [$uid]);
    foreach ($had as $lid) mark_latched($uid, (int)$lid, true);
    $r = &repair_req(); $r = ['lines' => [], 'held' => []];
    mark_held($uid, true);
    if (function_exists('stop_art_reset')) stop_art_reset();
    $pts = ($level - 1) * max(0, (int)setting('stat_points_per_level'));
    $st = $base; $names = array_keys($st);
    for ($i = 0; $i < $pts; $i++) $st[$names[$i % count($names)]]++;
    $set = 'level = ?, coins = 100000, game_minute = 600, carry_minutes = 0, buff = NULL, buff2 = NULL';
    $args = [$level];
    foreach ($st as $s => $v) { $set .= ", stat_$s = ?"; $args[] = $v; }
    q("UPDATE users SET $set WHERE id = ?", array_merge($args, [$uid]));
    if (!$freeCrates) { if (!repair_prog_insert($uid, 0, 'gatefree', 99, ['old' => 0])) q('UPDATE stop_prog SET n = 99 WHERE user_id = ? AND location_id = 0 AND k = ?', [$uid, 'gatefree']); }
    $u = $U();
    q('UPDATE users SET energy = ? WHERE id = ?', [max_energy($u), $uid]);
    $U();
};
$newDay = function (bool $first) use ($uid, $U): int {
    if (!$first) q('UPDATE users SET game_day = game_day + 1 WHERE id = ?', [$uid]);
    q('UPDATE users SET game_minute = 600, carry_minutes = 0, arrived_at = ? WHERE id = ?', [date('Y-m-d H:i:s', time() + random_int(1, 900000)), $uid]);
    foreach (['town_until', 'ev_until', 'ev2_until', 'buff_until', 'buff2_until'] as $c) { try { q("UPDATE users SET $c = NULL WHERE id = ?", [$uid]); } catch (Throwable $e) { } }   // short real-time boosts won by an act do not last to the next game day's visit
    $u = $U();
    q('UPDATE users SET energy = ? WHERE id = ?', [max_energy($u), $uid]);
    return (int)$U()['energy'];
};
$barOf = function (array $l, string $b) use ($uid): int { return isset(mark_latched($uid, (int)$l['id'], true)[$b]) ? 100 : mark_bar_get($uid, (int)$l['id'], $b); };
/** Do one act of the pool with the best-chance input. Returns ok. */
$doAct = function (array $l, array $a) use ($U): bool {
    $in = ['opt' => '0', 'pick' => '1', 'power' => '1', 'move' => '0'];
    if ((string)$a['kind'] === 'check') {
        $best = -1; $u = $U();
        foreach (explode(';', (string)$a['spec']) as $i => $o) {
            $pp = array_map('trim', explode(':', $o, 3));
            if (count($pp) !== 3 || !isset(GNOME_STATS[$pp[0]])) continue;
            $pct = (int)$pp[1] <= 0 ? 100 : max(5, min(95, (21 - ((int)$pp[1] - eff_mod($u, $pp[0]))) * 5));
            if ($pct > $best) { $best = $pct; $in['opt'] = (string)$i; }
        }
    }
    try { return (bool)stop_do($U(), $l, (string)$a['slug'], $in)[0]; } catch (UserError $e) { return false; }
};

$TIERS = [['1 (Wren pays)', 'NA', true], ['1', 'NA', false], ['2', 'CA', false], ['3', 'CB', false], ['4', 'MENA', false], ['5', 'EA', false]];
$rows = [];
foreach ($TIERS as [$label, $code, $free]) {
    setg('stop_jobs_on', '1');
    $l = null;
    foreach (q("SELECT l.* FROM locations l JOIN regions g ON g.id = l.region_id WHERE g.code = ? AND l.kind = 'village' AND l.id <> ? ORDER BY l.id", [$code, $home])->fetchAll() as $c) {
        if (stop_job_place($c)) { $l = $c; break; }
    }
    if (!$l) { fwrite(STDERR, "no job village in $code\n"); continue; }
    $level = max(1, location_min_level((int)$l['id']));
    $level = max($level, (int)q_val('SELECT min_level FROM regions WHERE code = ?', [$code]));
    $sum = array_fill_keys(['days', 'min', 'jobmin', 'en', 'joben', 'items', 'larder', 'cheer', 'wins', 'sess', 'acts', 'o_rep', 'o_lar', 'o_che', 'o_min', 'o_en', 'o_items', 'o_acts', 'o_done', 'stuck'], 0);
    $pctNote = '';
    for ($t = 0; $t < $TRIALS; $t++) {
        // ---- the new system
        setg('stop_jobs_on', '1');
        $reset($level, $free);
        $days = 0;
        while ($days < 80) {
            $e0 = $newDay($days === 0);
            $days++;
            $st = stop_job_state($U(), $l);
            if ($st === null) { fwrite(STDERR, "no job state at {$l['slug']}\n"); exit(1); }
            if (!$st['done'] && !$st['brought']) {
                $jp = stop_job_plan($uid, $l);
                $needs = $jp['needs'][$st['stage']];
                $stock($needs, (string)$jp['plan']['code']);
                $n = $takeCount($needs, (string)$jp['plan']['code']);
                if (stop_job_bring($U(), $l)[0]) $sum['items'] += $n;
                $st = stop_job_state($U(), $l);
            }
            if (!$st['done'] && $st['brought'] && $st['why_not'] === null) {
                $best = 0; foreach ($st['approaches'] as $i => $ap) if ($ap['pct'] > $st['approaches'][$best]['pct']) $best = $i;
                if ($t === 0 && $pctNote === '') $pctNote = $st['approaches'][$best]['pct'] . '%';
                $m0 = (int)$U()['game_minute']; $en0 = (int)$U()['energy'];
                [$ok, $msg] = stop_job_work($U(), $l, $best);
                if ($ok) { $sum['sess']++; $sum['jobmin'] += (int)$U()['game_minute'] - $m0; $sum['joben'] += $en0 - (int)$U()['energy']; if (str_contains($msg, 'good work')) $sum['wins']++; }
            }
            $pool = stop_pool($l, null, $uid);
            foreach ($pool['offer'] as $a) if (($a['job_slot'] ?? '') === 'signature') { if ($doAct($l, $a)) $sum['acts']++; break; }
            foreach ($pool['offer'] as $a) if (($a['job_slot'] ?? '') === 'service') { if ($doAct($l, $a)) { $sum['acts']++; break; } }
            $u = $U();
            $sum['min'] += (int)$u['game_minute'] - 600;
            $sum['en'] += $e0 - (int)$u['energy'];
            if (stop_job_state($U(), $l)['done']) break;
        }
        if (!stop_job_state($U(), $l)['done']) $sum['stuck']++;
        $sum['days'] += $days;
        $sum['larder'] += $barOf($l, 'larder');
        $sum['cheer'] += $barOf($l, 'cheer');
        // ---- the old system, the same number of visits
        setg('stop_jobs_on', '0');
        $reset($level, $free);
        for ($d = 0; $d < $days; $d++) {
            $e0 = $newDay($d === 0);
            $done = 0;
            foreach (stop_pool($l, null, $uid)['offer'] as $a) { if ($done >= 3) break; if ($doAct($l, $a)) { $done++; $sum['o_acts']++; } }
            $gs = repair_gate_state($uid, $l);
            if ($gs && $gs[2]) {   // held: hand in the crate
                $plan = repair_plan($uid, $l);
                $stock($plan['gates'][$gs[1]], (string)$plan['code']);
                $p = repair_crate_pick($uid, $plan['gates'][$gs[1]], (string)$plan['code']);
                $n = array_sum(array_map(fn($x) => (int)$x[1], $p['take']));
                if (repair_crate_hand_in($U(), $l, (int)$gs[1], (string)$p['pick'])[0]) $sum['o_items'] += $n;
            }
            $u = $U();
            $sum['o_min'] += (int)$u['game_minute'] - 600;
            $sum['o_en'] += $e0 - (int)$u['energy'];
        }
        $sum['o_rep'] += $barOf($l, 'repairs'); $sum['o_lar'] += $barOf($l, 'larder'); $sum['o_che'] += $barOf($l, 'cheer');
        if ($barOf($l, 'repairs') >= 100) $sum['o_done']++;
    }
    $rows[] = [$label, $code, $l['name'] . ' (' . stop_type_of($l) . ')', $level, $pctNote, $sum];
}
setg('stop_jobs_on', '1');

$f = fn(float $v, int $d = 1): string => number_format($v, $d, '.', '');
echo "Stop jobs simulation: $TRIALS trials per village, one visit per game day, averages. stop_job_bar_pct = " . setting('stop_job_bar_pct') . ", repair_free_gates = " . setting('repair_free_gates') . "\n\n";
echo "NEW SYSTEM (job step + signature act + one service per visit), until the job is finished\n";
echo "| Tier | Village | Gnome level | Best approach, stage 1 | Game days | Work sessions (won) | Minutes: job / whole visits | Energy: job / whole visits | Items handed over | Larder | Cheer |\n|---|---|---|---|---|---|---|---|---|---|---|\n";
foreach ($rows as [$label, $code, $name, $level, $pct, $s]) {
    echo "| $label | $code $name | $level | $pct | " . $f($s['days'] / $TRIALS) . ' | ' . $f($s['sess'] / $TRIALS) . ' (' . $f($s['wins'] / $TRIALS) . ') | ' . $f($s['jobmin'] / $TRIALS, 0) . ' / ' . $f($s['min'] / $TRIALS, 0)
        . ' | ' . $f($s['joben'] / $TRIALS) . ' / ' . $f($s['en'] / $TRIALS) . ' | ' . $f($s['items'] / $TRIALS) . ' | ' . $f($s['larder'] / $TRIALS, 0) . ' | ' . $f($s['cheer'] / $TRIALS, 0) . ' |' . ($s['stuck'] ? ' NOT FINISHED in 80 days: ' . $s['stuck'] . ' trials' : '') . "\n";
}
echo "\nOLD SYSTEM (stop_jobs_on 0; first 3 acts on offer per visit, crate handed in when held), after the same number of visits\n";
echo "| Tier | Village | Visits | Acts done | Minutes | Energy | Items in crates | Repairs | Larder | Cheer | Trials with Repairs mended |\n|---|---|---|---|---|---|---|---|---|---|---|\n";
foreach ($rows as [$label, $code, $name, $level, $pct, $s]) {
    echo "| $label | $code $name | " . $f($s['days'] / $TRIALS) . ' | ' . $f($s['o_acts'] / $TRIALS) . ' | ' . $f($s['o_min'] / $TRIALS, 0) . ' | ' . $f($s['o_en'] / $TRIALS) . ' | ' . $f($s['o_items'] / $TRIALS)
        . ' | ' . $f($s['o_rep'] / $TRIALS, 0) . ' | ' . $f($s['o_lar'] / $TRIALS, 0) . ' | ' . $f($s['o_che'] / $TRIALS, 0) . ' | ' . $s['o_done'] . ' of ' . $TRIALS . " |\n";
}
