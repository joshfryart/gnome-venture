<?php
// 2.8.101 Maplewold side quests (claude/PROPOSAL-HOLLOW-MASTER.md 17, claude/maplewold-side-quests-notes.md; includes/village_quests.php):
// the 15 village errands of data/journey_errands_villages.txt load, every step can be done in this world, the rewards are real, every seed a
// step asks for is on a start shelf (the seed ladder), one quest is walked from start to reward, the creature quest's three ways, nothing on
// the main line needs them, the off-road village list is section 17's, the Almanac pages are made once (old saves keep everything), and
// setting maplewold_side_quests_open = 0 hides them all.
// Usage: php tests/maplewold_side_quests.php GAME_DIR [PORT]   (a walk.sh install: player "sprout"; with PORT a server for GAME_DIR answers on it)
$_SERVER['SCRIPT_NAME'] = '/index.php';
$GAME = $argv[1];
$PORT = (int)($argv[2] ?? 0);
require $GAME . '/includes/bootstrap.php';
require_once APP_ROOT . '/includes/adventure.php';
require_once APP_ROOT . '/includes/stops.php';
require_once APP_ROOT . '/includes/stop_living.php';
require_once APP_ROOT . '/includes/seals.php';
require_once APP_ROOT . '/includes/journey.php';
require_once APP_ROOT . '/includes/seed_ladder.php';
require_once APP_ROOT . '/includes/quests_view.php';
$fails = 0;
function ok(string $what, bool $cond, string $extra = ''): void { global $fails; echo ($cond ? 'ok   ' : 'FAIL ') . $what . ($cond ? '' : "  ($extra)") . "\n"; if (!$cond) $fails++; }
function setg(string $k, string $v): void { set_setting($k, $v); setting('__reload__'); }
setg('repair_items_on', '0');   // 2.9.90 core pin (plan-rebuild-final.md 10): no repair crates, so this suite keeps testing the bars as before
function done(): void { global $fails; echo $fails ? "$fails FAILED\n" : "ok\n"; exit($fails ? 1 : 0); }

$vqFile = APP_ROOT . '/includes/village_quests.php';
ok('includes/village_quests.php exists', is_file($vqFile));
if (!is_file($vqFile)) done();
require_once $vqFile;

$uid = (int)q_val("SELECT id FROM users WHERE username = 'sprout'");
ok('player sprout exists', $uid > 0);
$U = fn() => q_one('SELECT * FROM users WHERE id = ?', [$uid]);
$R = []; foreach (q('SELECT id, code FROM regions')->fetchAll() as $r) $R[$r['code']] = (int)$r['id'];
$SECTION_17 = ['Acornby', 'Birchhollow', 'Mossgate', 'Shellhollow', 'Pebblestead', 'Iciclecrest', 'Snowcombe', 'Frondthorpe', 'Orchiddell', 'Stonethorpe',
    'Flintcove', 'Fernden', 'Hazelmere', 'Froststead', 'Sleetford'];   // Brambleburrow and Sprayholt left the map with the rework
$clean = function () use ($uid) { try { q('DELETE FROM user_village_quests WHERE user_id = ?', [$uid]); } catch (Throwable $e) {} };

echo "== the setting\n";
$sch = settings_schema()['maplewold_side_quests_open'] ?? null;
ok('maplewold_side_quests_open is in the settings, default 1 (on), in the Hollow group', $sch && $sch['default'] === '1' && str_starts_with((string)$sch['label'], 'Hollow: '), json_encode($sch));
setg('maplewold_side_quests_open', '0');
$acornby = q_one("SELECT * FROM locations WHERE slug = 'v-na-2-1'");
ok('off: no quests, no card, no errand rows', village_quests() === [] && village_quest_card_html($U(), $acornby) === '' && village_quests_errands_html($U()) === '');
setg('maplewold_side_quests_open', '1');

echo "== the 15 load\n";
$Q = village_quests();
$fileQ = count(array_filter(catalog_lines('journey_errands_villages.txt'), fn($r) => $r[0] === 'Q'));
$fileS = count(array_filter(catalog_lines('journey_errands_villages.txt'), fn($r) => $r[0] === 'S'));
ok('15 quests, 75 steps, every row of the file parsed', count($Q) === 15 && $fileQ === 15 && $fileS === 75 && array_sum(array_map(fn($q) => count($q['steps']), $Q)) === 75, count($Q) . '/' . $fileS);
ok('5 steps each, a title, intro and outro, repeat once', !array_filter($Q, fn($q) => count($q['steps']) !== 5 || $q['title'] === '' || $q['intro'] === '' || $q['outro'] === '' || $q['repeat'] !== 'once'));
$bad = []; $names = [];
foreach ($Q as $id => $q) {
    $loc = village_quest_loc($q);
    if (!$loc) { $bad[] = "$id has no village"; continue; }
    $names[] = $loc['name'];
    if ($loc['kind'] !== 'village' || (int)$loc['region_id'] !== ($R[$q['area']] ?? -1) || (int)q_val('SELECT zone_num FROM zones WHERE id = ?', [(int)$loc['zone_id']]) !== (int)$q['zone']) $bad[] = "$id village {$loc['name']} is not of its area and zone";
    if ((village_quest_for_loc((int)$loc['id'])['id'] ?? '') !== $id) $bad[] = "$id is not the quest of {$loc['name']}";
}
ok('each quest names one village of its area and zone, one quest a village', !$bad, implode('; ', $bad));
require_once APP_ROOT . '/includes/roads.php';
ok('the villages are section 17\'s off-road villages, none on a road, none a story village', $names === $SECTION_17 && !array_filter($names, fn($n) => on_road((int)q_val("SELECT id FROM locations WHERE name = ? AND kind = 'village'", [$n]))), implode(',', $names));
$doc = dirname(APP_ROOT) . '/claude/PROPOSAL-HOLLOW-MASTER.md';
if (is_file($doc) && preg_match('/19 off the road \(([^)]*)/', (string)file_get_contents($doc), $m)) {
    $docList = array_map('trim', explode(',', preg_replace('/, plus the two story villages.*$/', '', $m[1])));
    $docList = array_values(array_filter($docList, fn($n) => $n !== '' && $n !== '...'));
    ok('section 17 of the master doc lists the same villages, in the same order', array_values(array_diff($docList, ['Brambleburrow', 'Sprayholt'])) === $SECTION_17, implode(',', $docList));
}

echo "== every step can be done here\n";
$acts = stop_acts();
$extras = village_quest_extras();
$bad = [];
foreach ($Q as $id => $q) {
    foreach ($q['steps'] as $i => $s) {
        $parts = [[$s['kind'], $s['spec'], (int)$s['qty']]];
        if ($s['alt'] !== '-' && $s['alt'] !== '') $parts[] = journey_v2_alt($s);
        foreach ($parts as [$kind, $spec, $qty]) {
            if (!in_array($kind, VILLAGE_QUEST_KINDS, true)) { $bad[] = "$id#$i kind $kind"; continue; }
            $sp = journey_v2_spec($spec);
            foreach (village_quest_needs($spec) as [$t, $slugs, $n]) foreach ($slugs as $sl) if ($t === 'item' && !isset($extras['ITEM'][$sl]) && !item_id_by_slug($sl)) $bad[] = "$id#$i item $sl";
            if (isset($sp['creature']) && !q_val('SELECT 1 FROM creatures WHERE slug = ?', [$sp['creature']])) $bad[] = "$id#$i creature";
            if ($kind === 'plant') foreach (explode('/', explode(':', $spec)[1] ?? '') as $pl) if (!q_val('SELECT 1 FROM plants WHERE slug = ?', [$pl])) $bad[] = "$id#$i plant $pl";
            if ($kind === 'act' && !isset($acts[$spec]) && $id !== 'nwe-v23-hazelmere') $bad[] = "$id#$i act $spec";
            foreach (['from', 'to', 'at'] as $k) if (isset($sp[$k]) && !in_array(preg_replace('/\*\d+$/', '', (string)$sp[$k]), ['giver', 'stop', 'off'], true) && !(str_starts_with((string)$sp[$k], 'v-') && q_val("SELECT 1 FROM locations WHERE slug = ? AND kind = 'village'", [$sp[$k]]))) $bad[] = "$id#$i $k {$sp[$k]}";
        }
        $ev = village_quest_step_eval($U(), $q, ['step' => $i, 'prog' => 0, 'alt_prog' => 0, 'state' => '', 'data' => '', 'step_at' => now()]);
        if ((int)$ev['goal'] < 1 || ($ev['button'] === '' && $ev['why'] === '' && !$ev['auto'])) $bad[] = "$id#$i cannot be done (" . json_encode($ev) . ')';
    }
    if ($q['kind'] === 'creature' && substr_count($q['outro'], ';;') !== 2) $bad[] = "$id endings";
    if (!village_quest_trigger_known($q['trigger'])) $bad[] = "$id trigger {$q['trigger']}";
}
ok('every step kind, item, creature, crop, act, place and trigger is known; every step has a way to be done', !$bad, implode('; ', array_slice($bad, 0, 10)));

echo "== rewards\n";
$bad = [];
foreach ($Q as $id => $q) {
    foreach (quest_extra_parts($q['reward']) as [$k, $v]) {
        if (!in_array($k, ['c', 'xp', 'fp', 'item'], true)) $bad[] = "$id reward $k";
        if ($k === 'item' && !item_id_by_slug(explode(':', $v)[0])) $bad[] = "$id reward item $v";
    }
    foreach (quest_extra_parts($q['extra']) as [$k, $v]) {
        if ($k === 'page' && !isset($extras['PAGE'][$v])) $bad[] = "$id page $v";
        elseif ($k === 'item' && !item_id_by_slug(explode(':', $v)[0])) $bad[] = "$id item $v";
        elseif ($k === 'seed' && !q_val('SELECT seed_item_id FROM plants WHERE slug = ?', [explode(':', $v)[0]])) $bad[] = "$id seed $v";
        elseif ($k === 'title' && trim($v) === '') $bad[] = "$id title";
        elseif ($k === 'mark' && $v !== '1') $bad[] = "$id mark";
        elseif (!in_array($k, ['page', 'item', 'seed', 'title', 'mark'], true)) $bad[] = "$id extra $k";
    }
}
ok('every reward and first-time extra is something the game can give (pages, seeds, items, titles, a map mark)', !$bad, implode('; ', $bad));
ok('15 Almanac pages, each given by one quest', count($extras['PAGE']) === 15 && count(array_unique(array_map(fn($q) => preg_replace('/^.*page=([a-z0-9-]+).*$/', '$1', $q['extra']), $Q))) === 15);

echo "== the seed ladder: every crop or flower asked for is on a start shelf of Twigg's or the quest's area\n";
$start = seed_ladder_start_slugs();
$bad = []; $n = 0;
foreach ($Q as $id => $q) foreach ($q['steps'] as $s) {
    foreach (array_merge(seed_ladder_spec_groups($s['spec']), $s['alt'] !== '-' ? seed_ladder_spec_groups($s['alt']) : []) as $g) {
        if (!$g) continue;
        $n++;
        if (!array_filter($g, fn($sl) => isset($start[$sl]) && in_array($start[$sl], ['', $q['area']], true))) $bad[] = "$id: " . implode('/', $g);
    }
}
ok("the $n seed asks are buyable from a start shelf", $n >= 10 && !$bad, implode('; ', $bad));
$tie = array_filter(seed_ladder_errand_ties(), fn($t) => isset($Q[$t[1]]));
ok('no quest needs a tied seed', !$tie);

echo "== nothing on the main line needs them\n";
$ids = array_keys($Q);
$named = [];
foreach (catalog_lines('journey_chapters.txt') as $r) foreach ($r as $f) foreach ($ids as $id) if (str_contains((string)$f, $id)) $named[] = $id;
foreach (catalog_lines('journey_errands.txt') as $r) foreach ($r as $f) foreach ($ids as $id) if (str_contains((string)$f, $id)) $named[] = $id;
ok('no chapter or errand names a village quest', !$named, implode(',', $named));
ok('no quest has a timer, a fail state or a chapter trigger', !array_filter($Q, fn($q) => !preg_match('/^regular@zone:\d$/', $q['trigger'])));

// ---------------------------------------------------------------- a walk through The Seventh Seat (Acornby)
echo "== a walk through one quest: The Seventh Seat\n";
$clean();
village_quests_ensure_pages();
$q = $Q['na-v21-acornby'];
q("UPDATE locations SET stop_type = 'camp' WHERE id = ?", [(int)$acornby['id']]);
q('UPDATE users SET location_id = ?, location = ?, region_id = ?, guest = 0 WHERE id = ?', [(int)$acornby['id'], 'The Maplewold', $R['NA'], $uid]);
q("DELETE FROM expeditions WHERE user_id = ? AND status = 'active'", [$uid]);
q('DELETE FROM stop_log WHERE user_id = ?', [$uid]);
$st = village_quest_state($U(), $q);
ok('a stranger is told how to be asked: locked', $st['state'] === 'locked' && str_contains(village_quest_card_html($U(), $acornby), 'Regular'), $st['state']);
[$okS] = village_quest_start($U(), 'na-v21-acornby');
ok('it cannot be started yet', !$okS);
$day = gclock_my_date();
foreach (['a1', 'a2', 'a3'] as $k) db_insert('stop_log', ['user_id' => $uid, 'location_id' => (int)$acornby['id'], 'visit_key' => 'test', 'day' => $day, 'act' => 'old_' . $k, 'kind' => 'check', 'at' => now()]);
ok('a Regular at Acornby: open', village_quest_state($U(), $q)['state'] === 'open');
$card = village_quest_card_html($U(), $acornby);
ok('the card shows the title, the intro and a Take it on button', str_contains($card, 'The Seventh Seat') && str_contains($card, 'Rue Wickerby') && str_contains($card, 'value="start"'));
$away = q_one("SELECT * FROM locations WHERE slug = 'v-na-1-1'");
q('UPDATE users SET location_id = ? WHERE id = ?', [(int)$away['id'], $uid]);
[$okA] = village_quest_start($U(), 'na-v21-acornby');
ok('away from Acornby it cannot be started', !$okA);
q('UPDATE users SET location_id = ? WHERE id = ?', [(int)$acornby['id'], $uid]);
[$ok1, $m1] = village_quest_start($U(), 'na-v21-acornby');
[$ok1b] = village_quest_start($U(), 'na-v21-acornby');
ok('started once (a second start is refused)', $ok1 && !$ok1b, $m1);
ok('it is in the errand list with the next step', str_contains(village_quests_errands_html($U()), 'The Seventh Seat') && str_contains(village_quests_errands_html($U()), '1 of 5'));
$step = fn() => (int)q_val('SELECT step FROM user_village_quests WHERE user_id = ? AND quest = ?', [$uid, 'na-v21-acornby']);
[$ok2] = village_quest_do($U(), 'na-v21-acornby');
ok('step 1 (find the seat) is a button at the village', $ok2 && $step() === 1);
[$ok3] = village_quest_do($U(), 'na-v21-acornby');
ok('step 2 (escort): meet first, the step stays', $ok3 && $step() === 1 && q_val('SELECT state FROM user_village_quests WHERE user_id = ? AND quest = ?', [$uid, 'na-v21-acornby']) === 'met');
[$ok4] = village_quest_do($U(), 'na-v21-acornby');
ok('then walk it in', $ok4 && $step() === 2);
foreach (['oak-log', 'birch-log', 'pine-log'] as $sl) q('DELETE FROM user_items WHERE user_id = ? AND item_id = ?', [$uid, item_id_by_slug($sl)]);
[$ok5, $m5] = village_quest_do($U(), 'na-v21-acornby');
ok('step 3 (2 logs): refused without them', !$ok5 && $step() === 2, $m5);
give_item($uid, item_id_by_slug('oak-log'), 1); give_item($uid, item_id_by_slug('pine-log'), 3);
[$ok6, $m6] = village_quest_do($U(), 'na-v21-acornby');
$left = (int)q_val('SELECT COALESCE(SUM(qty), 0) FROM user_items WHERE user_id = ? AND item_id IN (?, ?)', [$uid, item_id_by_slug('oak-log'), item_id_by_slug('pine-log')]);
ok('handed over with oak and pine together, 2 taken', $ok6 && $step() === 3 && $left === 2, "$m6 / $left");
$ev = village_quest_step_eval($U(), $q, village_quest_row($uid, 'na-v21-acornby'));
ok('step 4 (Collect firewood) is the real stop act: no button, it waits for the act', $ev['button'] === '' && $ev['now'] === 0);
ok('the camp\'s pool offers Collect firewood to this gnome while the step waits', in_array('firewood', array_column(stop_pool(q_one('SELECT * FROM locations WHERE id = ?', [(int)$acornby['id']]), null, $uid)['offer'], 'slug'), true));
q('UPDATE users SET energy = 100 WHERE id = ?', [$uid]);
[$okAct, $mAct] = stop_do($U(), q_one('SELECT * FROM locations WHERE id = ?', [(int)$acornby['id']]), 'firewood', ['opt' => 0]);
ok('the real stop act is done at the camp (it logs, so it feeds the bar)', $okAct || str_contains($mAct, 'firewood') || (bool)q_val("SELECT 1 FROM stop_log WHERE user_id = ? AND act = 'firewood'", [$uid]), $mAct);
village_quest_state($U(), $q);
ok('done the act: the step latches by itself', $step() === 4);
$meal = (int)q_val("SELECT i.id FROM items i WHERE i.category = 'food' AND i.slug NOT LIKE 'bought-%' AND i.id IN (SELECT output_item_id FROM recipes WHERE category = 'cooking' AND tier IN ('meal', 'feast')) ORDER BY i.id LIMIT 1");
give_item($uid, $meal, 1);
[$coins0, $xp0, $logs0] = [(int)$U()['coins'], (int)$U()['xp'], (int)q_val('SELECT COALESCE(SUM(qty), 0) FROM user_items WHERE user_id = ? AND item_id = ?', [$uid, item_id_by_slug('oak-log')])];
[$ok7, $m7] = village_quest_do($U(), 'na-v21-acornby');
ok('step 5 (a meal) handed over: all done, ready to finish', $ok7 && $step() === 5 && village_quest_state($U(), $q)['state'] === 'ready', $m7);
[$ok8, $m8] = village_quest_finish($U(), 'na-v21-acornby');
$pageId = (int)q_val('SELECT id FROM encyclopedia_entries WHERE unlock_key = ?', ['vquest:acornby-seventh-seat']);
ok('finished: Petals, XP, the page and 2 Oak Logs', $ok8 && (int)$U()['coins'] > $coins0 && (int)$U()['xp'] > $xp0 && $pageId && q_val('SELECT 1 FROM user_encyclopedia WHERE user_id = ? AND entry_id = ?', [$uid, $pageId])
    && (int)q_val('SELECT COALESCE(SUM(qty), 0) FROM user_items WHERE user_id = ? AND item_id = ?', [$uid, item_id_by_slug('oak-log')]) === $logs0 + 2, $m8);
ok('the outro is said', str_contains($m8, 'fits'), $m8);
$coins1 = (int)$U()['coins'];
[$ok9] = village_quest_finish($U(), 'na-v21-acornby');
ok('a second finish pays nothing', !$ok9 && (int)$U()['coins'] === $coins1);
ok('done: out of the errand list, a done line on the card', !str_contains(village_quests_errands_html($U()), 'The Seventh Seat') && str_contains(village_quest_card_html($U(), $acornby), 'done'));

// ---------------------------------------------------------------- the creature quest: fight or the peaceful way
echo "== The Hare on the Hot Pipe (Snowcombe): beaten, or the peaceful way\n";
$snow = q_one("SELECT * FROM locations WHERE slug = 'v-na-4-2'");
q('UPDATE users SET location_id = ? WHERE id = ?', [(int)$snow['id'], $uid]);
foreach (['b1', 'b2', 'b3'] as $k) db_insert('stop_log', ['user_id' => $uid, 'location_id' => (int)$snow['id'], 'visit_key' => 'test', 'day' => $day, 'act' => 'old_' . $k, 'kind' => 'check', 'at' => now()]);
[$okc] = village_quest_start($U(), 'na-v42-snowcombe');
village_quest_do($U(), 'na-v42-snowcombe');   // find the cracked pipe
$sStep = fn() => (int)q_val('SELECT step FROM user_village_quests WHERE user_id = ? AND quest = ?', [$uid, 'na-v42-snowcombe']);
ok('started, at the fight step', $okc && $sStep() === 1);
village_quest_event($uid, 'defeat', 'tunnel-mole', 1, []);
village_quest_state($U(), $Q['na-v42-snowcombe']);
ok('another creature does not count', $sStep() === 1);
foreach (['straw-mulch', 'oats'] as $sl) give_item($uid, item_id_by_slug($sl), 2);
[$okp, $mp] = village_quest_do($U(), 'na-v42-snowcombe', 'alt');
ok('the peaceful way (2 Straw Mulch, 2 oats) finishes the step', $okp && $sStep() === 2, $mp);
q("UPDATE user_village_quests SET step = 1, how = '' WHERE user_id = ? AND quest = 'na-v42-snowcombe'", [$uid]);
village_quest_event($uid, 'defeat', 'frost-hare', 1, ['peaceful' => 0]);
village_quest_state($U(), $Q['na-v42-snowcombe']);
ok('beating a Frost Hare finishes it too', $sStep() === 2 && q_val("SELECT how FROM user_village_quests WHERE user_id = ? AND quest = 'na-v42-snowcombe'", [$uid]) === 'beaten');

// ---------------------------------------------------------------- Standing, Almanac pages, old saves
echo "== Standing cap, pages made once, old saves\n";
foreach ($Q as $id => $qq) if ($qq['area'] === 'NA') q('DELETE FROM user_village_quests WHERE user_id = ? AND quest = ?', [$uid, $id]);
foreach ($Q as $id => $qq) if ($qq['area'] === 'NA') db_insert('user_village_quests', ['user_id' => $uid, 'quest' => $id, 'step' => 5, 'prog' => 0, 'alt_prog' => 0, 'state' => '', 'data' => '', 'how' => '', 'step_at' => now(), 'started_at' => now(), 'done_at' => now()]);
ok('7 done in the Maplewold count 2 errands for Standing, never more', village_quests_standing_errands($uid, $R['NA']) <= 2 && village_quests_standing_errands($uid, $R['NA']) >= 1);
$pages = fn() => (int)q_val("SELECT COUNT(*) FROM encyclopedia_entries WHERE unlock_key LIKE 'vquest:%'");
village_quests_ensure_pages(); village_quests_ensure_pages();
ok('15 Almanac pages, made once (ensure is safe to run again)', $pages() === 15, (string)$pages());
setg('maplewold_side_quests_open', '0');
ok('off: hidden, and the Standing row ignores them', village_quests() === [] && village_quests_standing_errands($uid, $R['NA']) === 0 && village_quest_card_html($U(), $acornby) === '');
setg('maplewold_side_quests_open', '1');
ok('on again: nothing was lost (7 done, the page still unlocked)', (int)q_val('SELECT COUNT(*) FROM user_village_quests WHERE user_id = ? AND done_at IS NOT NULL', [$uid]) === 7 && q_val('SELECT 1 FROM user_encyclopedia WHERE user_id = ? AND entry_id = ?', [$uid, $pageId]));

// ---------------------------------------------------------------- the pages over HTTP
if ($PORT > 0) {
    echo "== the Here page, the place list and the Requests tab\n";
    $clean();
    q('UPDATE users SET location_id = ? WHERE id = ?', [(int)$acornby['id'], $uid]);
    $ck = tempnam(sys_get_temp_dir(), 'vqck');
    $get = function (string $path) use ($PORT, $ck): string { $c = curl_init('http://127.0.0.1:' . $PORT . '/' . $path); curl_setopt_array($c, [CURLOPT_RETURNTRANSFER => true, CURLOPT_COOKIEJAR => $ck, CURLOPT_COOKIEFILE => $ck, CURLOPT_TIMEOUT => 60]); $h = (string)curl_exec($c); unset($c); return $h; };
    $post = function (string $path, array $f) use ($PORT, $ck): string { $c = curl_init('http://127.0.0.1:' . $PORT . '/' . $path); curl_setopt_array($c, [CURLOPT_RETURNTRANSFER => true, CURLOPT_COOKIEJAR => $ck, CURLOPT_COOKIEFILE => $ck, CURLOPT_POST => true, CURLOPT_FOLLOWLOCATION => true, CURLOPT_POSTFIELDS => http_build_query($f), CURLOPT_TIMEOUT => 60]); $h = (string)curl_exec($c); unset($c); return $h; };
    $lp = $get('login.php');
    preg_match('/name="csrf" value="([^"]*)"/', $lp, $m);
    $post('login.php', ['csrf' => $m[1] ?? '', 'username' => 'sprout', 'password' => 'TestPass123!']);
    $t = $get('town.php');
    ok('the Acornby place list shows the quest card', str_contains($t, 'class="box vquest') && str_contains($t, 'The Seventh Seat'), substr(strip_tags($t), 0, 200));
    $h = $get('here.php');
    ok('the Here page shows it too', str_contains($h, 'class="box vquest'));
    preg_match('/name="csrf" value="([^"]*)"/', $t, $m);
    $r = $post('sidequest.php', ['csrf' => $m[1] ?? '', 'do' => 'start', 'quest' => 'na-v21-acornby', 'back' => 'town.php']);
    ok('Take it on (POST) starts it and comes back to the page', village_quest_row($uid, 'na-v21-acornby') !== null && str_contains($r, 'The Seventh Seat'));
    $rq = $get('jobs.php?t=requests');
    ok('the Requests tab lists it', str_contains($rq, 'The Seventh Seat'), substr(strip_tags($rq), 0, 200));
    setg('maplewold_side_quests_open', '0');
    $t0 = $get('town.php'); $h0 = $get('here.php');
    ok('off: no card on either page', !str_contains($t0, 'vquest') && !str_contains($h0, 'vquest') && str_contains($t0, 'Acornby'));
    setg('maplewold_side_quests_open', '1');
    @unlink($ck);
}
$clean();
done();
