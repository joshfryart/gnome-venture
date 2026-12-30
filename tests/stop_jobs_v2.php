<?php
// Stop jobs v2 (claude/plan-stop-jobs-v2.md; 3.0.05): includes/stop_jobs2.php and its hooks in stop_jobs.php, local.php, here_view.php.
// Do here = three jobs (Repairs, Larder, Cheer) + Rest + the inn; the services, the signature act and the tier acts are gone from every job place;
// Rest once a game day counts as a nap (nap_max_per_day); a bed at an inn stop; Larder 3 stages fill the bar; Cheer find / hand / deliver;
// the template for a stop with no written row (and the written rows); the old-world step; an act a Journey step asks for by name is still on offer.
// Run by stop_jobs_v2.sh: php tests/stop_jobs_v2.php GAME   (a walk.sh install with the default settings)
$_SERVER['SCRIPT_NAME'] = '/here.php';
define('GV_TEST_NO_CALENDAR', true);
define('GV_TEST_MARK_ROLL', true);
define('GV_TEST_JOB_ROLL', true);
require $argv[1] . '/includes/bootstrap.php';
foreach (['adventure', 'stops', 'local', 'stop_marks', 'stop_folk', 'stop_art', 'repair_needs', 'rebuild', 'here_view'] as $f) require_once APP_ROOT . '/includes/' . $f . '.php';
$fails = 0;
function ok(string $what, bool $cond, string $extra = ''): void { global $fails; echo ($cond ? 'ok   ' : 'FAIL ') . $what . ($cond ? '' : "  ($extra)") . "\n"; if (!$cond) $fails++; }
function setg(string $k, string $v): void { set_setting($k, $v); setting('__reload__'); }
$_SESSION = [];
foreach (['stop_marks_open' => '1', 'stop_jobs_on' => '1', 'stop_art_states_open' => '1', 'repair_items_on' => '1', 'repair_free_gates' => '0', 'mark_decay' => '0', 'game_clock_on' => '1',
    'maplewold_side_quests_open' => '0', 'nap_max_per_day' => '2', 'stop_inn_petals' => '30'] as $k => $v) setg($k, $v);
if (setting('stop_art_types_done') !== '1') stop_art_types_sync();
stop_types(true); stop_acts(true);
ok('stop_jobs2.php is loaded', function_exists('stop_job2_state') && function_exists('stop_job2_rest') && function_exists('stop_job2_inn') && stop_jobs_on());
$uid = (int)q_val("SELECT id FROM users WHERE username = 'sprout'");
$U = function () use ($uid): array { $u = q_one('SELECT * FROM users WHERE id = ?', [$uid]); $GLOBALS['CURRENT_USER'] = $u; return $u; };
$home0 = (int)$U()['home_village_id'];
q("DELETE FROM expeditions WHERE user_id = ? AND status = 'active'", [$uid]);
$L = fn(string $slug): array => q_one('SELECT * FROM locations WHERE slug = ?', [$slug]);
$item = fn(string $slug) => (int)q_val('SELECT id FROM items WHERE slug = ?', [$slug]);
$qty = fn(string $slug) => (int)q_val('SELECT qty FROM user_items WHERE user_id = ? AND item_id = ?', [$uid, $item($slug)]);
$setq = function (string $slug, int $n) use ($uid, $item): void { q('DELETE FROM user_items WHERE user_id = ? AND item_id = ?', [$uid, $item($slug)]); if ($n > 0) give_item($uid, $item($slug), $n); };
$bar = function (array $l, string $b) use ($uid): int { mark_latched($uid, (int)$l['id'], true); return mark_bar_get($uid, (int)$l['id'], $b); };
$latched = fn(array $l, string $b): bool => isset(mark_latched($uid, (int)$l['id'], true)[$b]);
$raw = fn(array $l, string $b): array => stop_job2_raw($uid, (int)$l['id'], $b);
$reset = function () use ($uid, $U): void {
    $had = q('SELECT DISTINCT location_id FROM stop_marks WHERE user_id = ?', [$uid])->fetchAll(PDO::FETCH_COLUMN);
    foreach (['stop_marks', 'stop_prog', 'stop_log', 'landmark_rebuilds', 'stop_friend'] as $t) q("DELETE FROM $t WHERE user_id = ?", [$uid]);
    foreach ($had as $lid) mark_latched($uid, (int)$lid, true);
    $r = &repair_req(); $r = ['lines' => [], 'held' => []];
    mark_held($uid, true);
    stop_art_reset();
    q('UPDATE users SET energy = 30, game_minute = 600, carry_minutes = 0, coins = 500 WHERE id = ?', [$uid]);
    $U();
};
$nextDay = function () use ($uid, $U): void { q('UPDATE users SET game_day = game_day + 1, game_minute = 600, energy = 30, carry_minutes = 0 WHERE id = ?', [$uid]); $U(); };
$roll = function (?bool $win): void { if ($win === null) unset($GLOBALS['gv_test_job_roll']); else $GLOBALS['gv_test_job_roll'] = $win; };
$at = function (array $l) use ($uid, $U): void {
    q('UPDATE users SET location_id = ?, region_id = ? WHERE id = ?', [(int)$l['id'], (int)$l['region_id'], $uid]);
    if (!q_val('SELECT 1 FROM stop_stamps WHERE user_id = ? AND location_id = ?', [$uid, (int)$l['id']])) db_insert('stop_stamps', ['user_id' => $uid, 'location_id' => (int)$l['id'], 'first_at' => now(), 'visits' => 1]);
    $U();
};
$do = fn(array $l, string $kind, array $in = []) => local_do($U(), $l, $kind, $in);
$slugs = fn(array $rows): array => array_map('strval', array_column($rows, 'slug'));
$cb = q_one("SELECT l.* FROM locations l JOIN regions g ON g.id = l.region_id WHERE g.code = 'CB' AND l.kind = 'village' AND l.id <> ? ORDER BY l.id LIMIT 1", [$home0]);
$cb2 = q("SELECT l.* FROM locations l JOIN regions g ON g.id = l.region_id WHERE g.code = 'CB' AND l.kind = 'village' AND l.id <> ? ORDER BY l.id LIMIT 2", [$home0])->fetchAll()[1];
$inn = null;
foreach (stop_menu() as $slug => $m) { $l = $L($slug); if ($l && stop_job_place($l) && stop_type_of($l) === 'inn') { $inn = $l; break; } }
$reset();

echo "== Do here: three jobs, the nap, the inn; the services, the signature and the tier acts are gone\n";
$at($cb);
$jobs = local_jobs($U(), $cb);
ok('a job place shows Repairs, Larder, Cheer and Rest (no inn at a ferry)', array_column($jobs, 'job') === ['repairs', 'larder', 'cheer', '_rest'] && stop_type_of($cb) === 'ferry', json_encode(array_column($jobs, 'job')));
$offer = here_do_offer($U(), $cb);
ok('here_do_offer: the three jobs first, then Rest', array_column($offer, 'name') === ['Repair job', 'Stock the larder', 'Help a local', 'Rest'], json_encode(array_column($offer, 'name')));
$panel = local_panel($U(), $cb);
ok('the stop page: the three cards, Rest, the one paragraph; no For sale, no Services', str_contains($panel, 'Stock the larder') && str_contains($panel, 'Help a local') && str_contains($panel, 'Repair job') && str_contains($panel, 'Take a nap')
    && str_contains($panel, 'jobguide') && !str_contains($panel, 'For sale') && !str_contains($panel, 'jobserv') && !str_contains($panel, ' style='), '');
ok('Do here: the guide is one short paragraph', strlen(STOP_JOB_GUIDE) < 330 && substr_count(STOP_JOB_GUIDE, "\n") === 0);
$bad = []; $n = 0; $kinds = [];
foreach (stop_menu() as $w => $m) {
    $l = $L($w); if (!$l || !stop_job_place($l)) { $bad[] = "$w: not a job place"; continue; }
    $n++;
    $pool = stop_pool($l, null, $uid);
    foreach ($pool['offer'] as $a) {
        $kinds[$a['kind']] = 1;
        if ((string)$a['slug'] !== $m['special'] && ($a['job_slot'] ?? '') !== 'journey') $bad[] = "$w: offers {$a['slug']}";
        if (in_array($a['kind'], STOP_JOB_SERVICE_KINDS, true)) $bad[] = "$w: service {$a['slug']}";
        if ((string)$a['slug'] === $m['sig']) $bad[] = "$w: signature on offer";
    }
    foreach ($pool['later'] as $a) if ((string)$a['slug'] !== $m['special']) $bad[] = "$w: later {$a['slug']}";
    if ($pool['tiers']) $bad[] = "$w: tier acts listed";
    $names = array_column(here_do_offer($U(), $l), 'name');
    if (array_slice($names, 0, 3) !== ['Repair job', 'Stock the larder', 'Help a local'] && !($names[0] === 'Stock the larder' && stop_job_ruin($l) === null && false)) {
        if (!(stop_job_ruin($l) && array_slice($names, 0, 2) === ['Stock the larder', 'Help a local'])) $bad[] = "$w: names " . implode(',', array_slice($names, 0, 3));
    }
}
ok("all $n job places: only the special (and a Journey / quest act) on offer, no service, no signature, no tier act, three jobs in Do here", $n === 61 && !$bad, implode(' | ', array_slice($bad, 0, 5)));

echo "== Rest: a nap once a game day per stop; it counts toward the nap limit\n";
$reset(); $at($cb);
q('UPDATE users SET energy = 2, nap_day = NULL, nap_count = 0 WHERE id = ?', [$uid]);
$st = stop_job2_rest_state($U(), $cb);
ok('the Rest card is on offer to a tired gnome', $st['svc_key'] === 'work' && $st['why_not'] === null, json_encode($st));
$e0 = (int)$U()['energy']; $min0 = (int)$U()['game_minute'];
$r = $do($cb, '_rest');
ok('Rest: a nap (energy up, 2 game hours on), counted as nap 1', $r[0] && (int)$U()['energy'] > $e0 && (int)$U()['game_minute'] === $min0 + 120 && gclock_naps_today($U()) === 1, json_encode($r));
$r = $do($cb, '_rest');
ok('Rest again at the same stop the same day: refused ("rested here today")', !$r[0] && str_contains($r[1], 'rested here today') && gclock_naps_today($U()) === 1, json_encode($r));
$at($cb2); q('UPDATE users SET energy = 2 WHERE id = ?', [$uid]);
$r = $do($cb2, '_rest');
ok('Rest at another stop: nap 2 (the second of the day)', $r[0] && gclock_naps_today($U()) === 2, json_encode($r));
$at($L('v-na-1-3')); q('UPDATE users SET energy = 2 WHERE id = ?', [$uid]);
$r = $do($L('v-na-1-3'), '_rest');
ok('a third nap the same game day anywhere: refused by nap_max_per_day', !$r[0] && str_contains($r[1], 'napped twice') && gclock_naps_today($U()) === 2, json_encode($r));
$nextDay(); $at($cb); q('UPDATE users SET energy = ? WHERE id = ?', [max_energy($U()), $uid]);
$r = $do($cb, '_rest');
ok('a rested gnome is refused ("already rested") and nothing is logged', !$r[0] && str_contains($r[1], 'already rested') && !stop_job_worked_today($uid, (int)$cb['id'], 'stop_rest'), json_encode($r));
q('UPDATE users SET energy = 2 WHERE id = ?', [$uid]);
$r = $do($cb, '_rest');
ok('the next game day: Rest works again', $r[0] && gclock_naps_today($U()) === 1, json_encode($r));

echo "== the inn: a full sleep where the stop is an inn\n";
ok('there is an inn job place', $inn !== null);
if ($inn) {
    $reset(); $at($inn);
    $names = array_column(here_do_offer($U(), $inn), 'name');
    ok('an inn stop: Sleep at the inn is in Do here, after Rest', in_array('Sleep at the inn', $names, true) && array_search('Rest', $names, true) < array_search('Sleep at the inn', $names, true), json_encode($names));
    $c0 = (int)$U()['coins']; $d0 = (int)$U()['game_day'];
    $r = $do($inn, '_inn');
    ok('Sleep at the inn: 30 Petals, a new game day, energy full', $r[0] && (int)$U()['coins'] === $c0 - 30 && (int)$U()['game_day'] === $d0 + 1 && (int)$U()['energy'] >= max_energy($U()) - 1, json_encode($r) . ' ' . $U()['energy']);
    q('UPDATE users SET coins = 10 WHERE id = ?', [$uid]);
    $d1 = (int)$U()['game_day'];
    $r = $do($inn, '_inn');
    ok('without the Petals: refused, no night passes', !$r[0] && (int)$U()['game_day'] === $d1 && (int)$U()['coins'] === 10, json_encode($r));
    $reset();
}
$at($cb);
$d0 = (int)$U()['game_day'];
$r = $do($cb, '_inn');
ok('a stop that is not an inn: no bed, no card', !$r[0] && (int)$U()['game_day'] === $d0 && stop_job2_inn_state($U(), $cb) === null);

echo "== Larder: three stages (bring, then work) fill the bar\n";
$reset(); $at($cb);
$def = stop_job2_def($cb, 'larder');
$fbL = stop_job2_fallback_larder($cb);
ok('every stop has a written larder row now; the template (used when a row is missing or bad) still gives 3 stages of real local goods', $def['source'] === 'file' && count($def['stages']) === 3 && count($fbL['stages']) === 3 && $fbL['stages'][0]['items'] !== [] && !array_filter(array_merge(...array_column($fbL['stages'], 'items')), fn($it) => !item_id_by_slug($it[0])), $def['source']);
$s = stop_job2_state($U(), $cb, 'larder');
$jp = stop_job_plan($uid, $cb);
ok('the card: stage 1 of 3, the goods to bring, no work yet', $s['stage'] === 0 && !$s['brought'] && local_job_key($s) === 'bring' && count($s['needs']) >= 1 && !$s['can_bring'] && count($s['approaches']) >= 2);
$r = $do($cb, '_job_bring', ['job' => 'larder']);
ok('bring without the goods: refused', !$r[0] && str_contains($r[1], 'still need'), json_encode($r));
$r = $do($cb, '_job_work', ['job' => 'larder', 'opt' => 0]);
ok('work before bring: refused', !$r[0] && $r[1] === STOP_JOB_BRING_FIRST_MSG, json_encode($r));
$roll(true);
$bars = [];
for ($stage = 0; $stage < 3; $stage++) {
    foreach ($def['stages'][$stage]['items'] as [$slug, $q]) $setq($slug, $q);
    $r = $do($cb, '_job_bring', ['job' => 'larder']);
    $took = true; foreach ($def['stages'][$stage]['items'] as [$slug, $q]) if ($qty($slug) !== 0) $took = false;
    ok("stage " . ($stage + 1) . ': the goods are handed over (taken from the Satchel)', $r[0] && $took && $raw($cb, 'larder')['brought'] === 1, json_encode($r));
    $r2 = $do($cb, '_job_bring', ['job' => 'larder']);
    ok('  a second hand-over is refused', !$r2[0]);
    for ($d = 0; $d < $jp['sessions']; $d++) {
        $r = $do($cb, '_job_work', ['job' => 'larder', 'opt' => 0]);
        if (!$r[0]) break;
        if ($d === 0 && $jp['sessions'] > 1) { $again = $do($cb, '_job_work', ['job' => 'larder', 'opt' => 0]); ok('  one work day per game day for this job', !$again[0] && $again[1] === STOP_JOB_WORKED_MSG, json_encode($again)); }
        $nextDay();
    }
    $bars[] = $bar($cb, 'larder');
    ok('  stage ' . ($stage + 1) . ' work done', $r[0] ?? false, json_encode($r));
}
ok('the Larder bar went 34, 67, then latched at 100 with its perk', $bars[0] === 34 && $bars[1] === 67 && $latched($cb, 'larder') && $bars[2] === 100, json_encode($bars));
$s = stop_job2_state($U(), $cb, 'larder');
ok('the card says done', $s['done'] && local_job_key($s) === 'done' && $s['done_line'] !== '');
ok('the other bars did not move (Repairs 0, Cheer 0)', $bar($cb, 'repairs') === 0 && $bar($cb, 'cheer') === 0);

echo "== Larder: the written rows\n";
$reset(); $at($L('v-na-1-3'));
$nv = $L('v-na-1-3'); $d2 = stop_job2_def($nv, 'larder');
ok('v-na-1-3 and v-ca-1-1 have written rows (larder and cheer)', $d2['source'] === 'file' && stop_job2_def($nv, 'cheer')['source'] === 'file' && stop_job2_def($L('v-ca-1-1'), 'larder')['source'] === 'file' && stop_job2_def($L('v-ca-1-1'), 'cheer')['source'] === 'file');
$s = stop_job2_state($U(), $nv, 'larder');
ok('the written stage 1 asks for 3 Wild Strawberries and 2 Meadowsweet', array_column($s['needs'], 'need', 'token') === ['wild-strawberries' => 3, 'meadowsweet' => 2] && $s['task'] === 'Sort the berries for the drying racks', json_encode($s['needs']));

echo "== Cheer: find, lend a hand, deliver\n";
$reset(); $at($cb);
$cd = stop_job2_def($cb, 'cheer');
$cs = stop_job2_state($U(), $cb, 'cheer');
$target = stop_job2_target($cb, $cd);
$fbC = stop_job2_fallback_cheer($cb); $fbT = stop_job2_target($cb, $fbC);
ok('the cheer template (used when a row is missing or bad): a villager of the stop, find, hand, deliver to a neighbouring job place', stop_job2_folk($cb, $fbC) && array_column($fbC['stages'], 'kind') === ['find', 'hand', 'deliver'] && $fbT && stop_job_place($fbT) && (int)$fbT['id'] !== (int)$cb['id'], json_encode([$fbC['folk'] ?? null, $fbT['slug'] ?? null]));
ok('this stop\'s written cheer job: a villager of the stop, a find, a hand, a neighbouring job place to carry it to', $cd['source'] === 'file' && $cs['folk'] !== '' && $cs['story'] !== '' && $cs['stage_kind'] === 'find' && $target && stop_job_place($target) && (int)$target['id'] !== (int)$cb['id'] && $cs['search'] !== null, json_encode([$cs['folk'], $cs['stage_kind'], $target['slug'] ?? null]));
$findItem = $cd['stages'][0]['items'][0][0];
$setq($findItem, 0);
$r = $do($cb, '_job_bring', ['job' => 'cheer']);
ok('hand over what was not found: refused', !$r[0] && $cs['can_bring'] === false, json_encode($r));
$roll(false);
$r = $do($cb, '_job_search', ['opt' => 0]);
ok('a search that finds nothing: spent energy, no item, counted as a miss', $r[0] && $qty($findItem) === 0 && $raw($cb, 'cheer')['miss'] === 1 && str_contains($r[1], 'nothing'), json_encode($r));
$r = $do($cb, '_job_search', ['opt' => 0]);
ok('one search a game day', !$r[0] && $qty($findItem) === 0, json_encode($r));
$nextDay();
$r = $do($cb, '_job_search', ['opt' => 0]);
ok('after a miss the next search always finds it (even on a bad roll)', $r[0] && $qty($findItem) === $cd['stages'][0]['items'][0][1] && $raw($cb, 'cheer')['miss'] === 0, json_encode($r));
$r = $do($cb, '_job_bring', ['job' => 'cheer']);
$rw = $raw($cb, 'cheer');
ok('find handed to the villager: stage 2, the bar at 34, the item gone', $r[0] && $rw['stage'] === 1 && $bar($cb, 'cheer') === 34 && $qty($findItem) === 0, json_encode($r));
$roll(true);
$cs = stop_job2_state($U(), $cb, 'cheer');
ok('stage 2 is a work card (hand)', local_job_key($cs) === 'work' && $cs['stage_kind'] === 'work', local_job_key($cs));
for ($d = 0; $d < $jp['sessions']; $d++) { $nextDay(); $r = $do($cb, '_job_work', ['job' => 'cheer', 'opt' => 0]); if (!$r[0]) break; }
$rw = $raw($cb, 'cheer');
$cs = stop_job2_state($U(), $cb, 'cheer');
ok('the hand work done: stage 3 (carry), the bar at 67, the thing is to go to the neighbour', $r[0] && $rw['stage'] === 2 && $rw['to'] === (int)$target['id'] && $bar($cb, 'cheer') === 67 && local_job_key($cs) === 'carry' && $cs['carry']['slug'] === $target['slug'], json_encode([$r, $rw]));
$r = $do($cb, '_job_deliver', ['src' => (int)$cb['id']]);
ok('it cannot be handed over at the stop it was taken from', !$r[0] && !$latched($cb, 'cheer'), json_encode($r));
ok('no card at the source stop to deliver; the card is at the neighbour', !array_filter(local_jobs($U(), $cb), fn($j) => ($j['svc'] ?? '') === 'deliver'));
$at($target);
$cards = array_values(array_filter(local_jobs($U(), $target), fn($j) => ($j['svc'] ?? '') === 'deliver'));
ok('the neighbour shows a "Deliver" card in Do here, before the special and Rest', count($cards) === 1 && $cards[0]['src'] === (int)$cb['id'] && array_search('_deliver', array_column(here_do_offer($U(), $target), 'job') ?: [], true) === false);
$names = array_column(here_do_offer($U(), $target), 'name');
ok('  its row is in here_do_offer', (bool)array_filter($names, fn($n) => str_starts_with($n, 'Deliver for ')), json_encode($names));
$r = $do($target, '_job_deliver', ['src' => (int)$cb['id']]);
ok('delivered: Cheer latched at the first stop, stage 3 done, the card is gone', $r[0] && $latched($cb, 'cheer') && $raw($cb, 'cheer')['stage'] === 3 && !array_filter(local_jobs($U(), $target), fn($j) => ($j['svc'] ?? '') === 'deliver'), json_encode($r));
$r = $do($target, '_job_deliver', ['src' => (int)$cb['id']]);
ok('a second hand-over is refused', !$r[0]);

echo "== Cheer: a written row (find 2 Nettle, deliver to Honeybrook)\n";
$reset(); $at($nv);
$nd = stop_job2_def($nv, 'cheer'); $ns = stop_job2_state($U(), $nv, 'cheer');
ok('the written row: Basil Teaspoon, nettle:2, target v-na-1-2', $ns['folk'] === 'Basil Teaspoon' && $nd['stages'][0]['items'] === [['nettle', 2]] && stop_job2_target($nv, $nd)['slug'] === 'v-na-1-2', $ns['folk']);
$roll(true); $setq('nettle', 0);
$r = $do($nv, '_job_search', ['opt' => 0]);
ok('a winning search puts 2 Nettle in the Satchel', $r[0] && $qty('nettle') === 2, json_encode($r));

echo "== the template works for every stop (no written row needed)\n";
$bad = []; $files = 0; $targets = 0;
foreach (stop_menu() as $w => $m) {
    $l = $L($w);
    foreach (['larder', 'cheer'] as $b) {
        $d = stop_job2_def($l, $b);
        if ($d['source'] === 'file') $files++;
        if (count($d['stages']) !== 3) { $bad[] = "$w $b: stages"; continue; }
        foreach ($d['stages'] as $i => $st) {
            if (count($st['aps'] ?? [1, 2]) < 2 || count($st['aps'] ?? [1, 2]) > 3) $bad[] = "$w $b $i: approaches";
            foreach ($st['items'] ?? [] as [$slug, $q]) if (!item_id_by_slug($slug) || $q < 1) $bad[] = "$w $b $i: item $slug";
            foreach ($st['aps'] ?? [] as [$stat]) if (!isset(GNOME_STATS[$stat])) $bad[] = "$w $b: stat $stat";
        }
        if ($b === 'larder' && $d['stages'][1]['items'] === []) $bad[] = "$w: empty larder stage";
        if ($b === 'cheer') { if (!stop_job2_folk($l, $d)) $bad[] = "$w: no villager"; if (stop_job2_target($l, $d)) $targets++; }
    }
}
ok('61 stops: three stages, real items, 2-3 approaches, a villager', !$bad && $files === 122, implode(' | ', array_slice($bad, 0, 5)) . " files=$files");
ok('almost every stop has a neighbour to carry to (a stop with none ends the job with the help)', $targets >= 59, (string)$targets);

echo "== old worlds: the jobs continue from the bar\n";
$reset(); $at($cb);
stop_prog_set($uid, (int)$cb['id'], 'meter:larder', 50, ['d' => gclock_my_date(), 'mk' => 1]);
stop_prog_set($uid, (int)$cb['id'], 'meter:cheer', 80, ['d' => gclock_my_date(), 'mk' => 1]);
$ls = stop_job2_state($U(), $cb, 'larder'); $cs = stop_job2_state($U(), $cb, 'cheer');
ok('Larder at 50: stage 2, the share of units kept (not brought yet)', $ls['stage'] === 1 && !$ls['brought'] && $ls['units'] === (int)round(16 / 33 * $jp['units_need']) && $bar($cb, 'larder') >= 50, json_encode([$ls['stage'], $ls['units']]));
ok('Cheer at 80: stage 3 (carry), bar kept', $cs['stage'] === 2 && local_job_key($cs) === 'carry' && $bar($cb, 'cheer') === 80 && $raw($cb, 'cheer')['to'] === (int)$target['id']);
$reset(); $at($cb);
mark_bar_add($uid, $cb, 'larder', 100);
$ls = stop_job2_state($U(), $cb, 'larder');
ok('a Larder bar an act filled and latched: the job reads as done', $ls['done'] && $raw($cb, 'larder')['stage'] === 3);

echo "== the special and an act a Journey step asks for by name are still on offer\n";
require_once APP_ROOT . '/includes/journey_v2.php';
// no chapter of the new story asks for an act by name, so this check adds such a step to one (the engine still knows them)
journey_v2_seed();
$owlCh = q_one("SELECT * FROM quest_chapters WHERE slug = 'maplewold-2-halfway-home'");
if ($owlCh) db_insert('quest_tasks', ['chapter_id' => (int)$owlCh['id'], 'sort_order' => 9, 'kind' => 'friend', 'spec' => '', 'qty' => 9, 'label' => 'test: hear the owl', 'lv' => '1', 'opt' => 0, 'alt' => 'act:r_na_owl_hoot:3']);
$moss = $L('v-na-2-3');
ok('Wren\'s Journey is on and the chapter is there', $owlCh && journey_v2_on());
if ($owlCh) {
    $reset(); q('DELETE FROM user_quests WHERE user_id = ? AND chapter_id = ?', [$uid, (int)$owlCh['id']]);
    ok('the chapter not started: not offered', !in_array('r_na_owl_hoot', $slugs(stop_pool($moss, null, $uid)['offer']), true));
    db_insert('user_quests', ['user_id' => $uid, 'chapter_id' => (int)$owlCh['id'], 'stage' => 0, 'started_at' => now()]);
    $at($moss);
    $p = stop_pool($moss, null, $uid);
    ok('the step open: the act is on offer at Mossgate, beside the special when its time is on, and nothing else', in_array('r_na_owl_hoot', $slugs($p['offer']), true) && !array_diff($slugs($p['offer']), ['r_na_owl_hoot', stop_menu()['v-na-2-3']['special']]), json_encode($slugs($p['offer'])));
    $ho = array_column(here_do_offer($U(), $moss), 'name');
    ok('Do here lists the three jobs, then the act, then Rest', array_slice($ho, 0, 3) === ['Repair job', 'Stock the larder', 'Help a local'] && in_array(stop_acts()['r_na_owl_hoot']['name'], $ho, true) && end($ho) === 'Rest', json_encode($ho));
    $r = stop_do($U(), $moss, 'r_na_owl_hoot', ['opt' => 0]);
    ok('it can be done, and the step counts the day (1 of 3)', $r[0] && journey_v2_eval($U(), $owlCh, null, 'act', 'r_na_owl_hoot', 3, 0, false) === [1, 3], json_encode($r));
    q('DELETE FROM user_quests WHERE user_id = ? AND chapter_id = ?', [$uid, (int)$owlCh['id']]);
}
$reset();
q('UPDATE users SET location_id = ?, region_id = ? WHERE id = ?', [$home0, (int)q_val('SELECT region_id FROM locations WHERE id = ?', [$home0]), $uid]);

echo "== market towns and the hub are untouched\n";
$market = q_one("SELECT * FROM locations WHERE kind = 'market' ORDER BY id LIMIT 1");
ok('no job cards at a market town', local_jobs($U(), $market) === [] && stop_job2_state($U(), $market, 'larder') === null && !$do($market, '_job_bring', ['job' => 'larder'])[0] && !$do($market, '_rest')[0]);

echo $fails ? "$fails FAILED\n" : "ok\n";
exit($fails ? 1 : 0);
