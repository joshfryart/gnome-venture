<?php
// The mend engine (includes/mend.php) from a fresh save: the four steps, blocks, costs, order, region %, beats, Great Repair, lamp, and what the older files show.
// Usage: php tests/mend.php      runs itself twice, with every landmarks.ruined forced to 0 and to 1; both must reach the lamp.
declare(strict_types=1);
if (!isset($argv[1])) {
    $bad = 0;
    foreach (['0', '1'] as $ruined) {
        echo "######## every ruined flag = $ruined\n";
        passthru(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(__FILE__) . ' ' . $ruined, $rc);
        $bad += $rc ? 1 : 0;
    }
    echo $bad ? "FAIL $bad of 2 runs\n" : "both runs passed\n";
    exit($bad ? 1 : 0);
}
require __DIR__ . '/rw_app.php';
const GV_TEST_JOB_ROLL = 1;
/** A later module: hears every mend step. */
function rwh_mend_step__tour(array $v, int $uid, array $loc, string $key): array { $GLOBALS['heard'][] = $loc['slug'] . ':' . $key; $v[] = ['shop', 'x', 'heard ' . $key]; return $v; }

// GV_TEST_DATA=<folder>: read mend_home, mend_finds and stock_needs from there (to try rows that are not merged yet).
$uid = rw_app(true, function (string $game): void { foreach (glob((string)getenv("GV_TEST_DATA") . "/*.txt") ?: [] as $f) if (getenv("GV_TEST_DATA")) copy($f, "$game/includes/data/" . basename($f)); });
mend_load();
q('UPDATE landmarks SET ruined = ?', [(int)$argv[1]]);
$heard = [];
$loc = fn(string $slug): array => q_one('SELECT * FROM locations WHERE slug = ?', [$slug]);
$byName = fn(string $name): array => q_one('SELECT * FROM locations WHERE name = ?', [$name]);
$stand = fn(array $l) => q('UPDATE users SET location_id = ? WHERE id = ?', [$l['id'], $uid]);
$morning = fn() => q('UPDATE users SET game_day = game_day + 1, game_minute = 360, energy = 31 WHERE id = ?', [$uid]);
$give = function (array $needs) use ($uid): void {
    foreach ($needs as [$slug, $n]) {
        $real = ['built' => 'building-stone', 'fine' => 'pine-resin', 'rare' => 'morel', 'deco' => (string)q_val("SELECT slug FROM items WHERE category = 'decor' LIMIT 1"),
            'meal' => (string)q_val("SELECT i.slug FROM items i JOIN recipes r ON r.output_item_id = i.id WHERE i.category = 'food' AND r.category = 'cooking' AND r.tier = 'meal' LIMIT 1")][$slug] ?? $slug;
        give_item($uid, item_id_by_slug($real), $n);
    }
};
$do = function (array $l, string $act, int $opt = 0) use ($uid): array { return mend_do(rw_app_user($uid), (int)$l['id'], $act, $opt); };
$coins = fn(): int => (int)q_val('SELECT coins FROM users WHERE id = ?', [$uid]);
$say = fn(array $r): string => implode(' / ', $r['msgs']);

echo "== before anything\n";
$pop = $loc('v-na-1-1');
$s = mend_state($uid, (int)$pop['id']);
ok('0 of 4, next is Clear, a block of 2 energy, 3 approaches', $s['done'] === 0 && $s['of'] === 4 && $s['next']['key'] === 'clear' && $s['next']['block'] && $s['next']['energy'] === 2 && count($s['next']['ways']) === 3 && $s['open'] === ['clear'], json_encode($s));
ok('home shows as a ruin', stop_art_state($uid, $pop) === 'ruin' && town_state($uid, (int)$pop['region_id']) === 'ruin');
ok('Build and Stock wait for the Clear', !$do($pop, 'bring', 2)['ok'] && !$do($pop, 'bring', 3)['ok']);
ok('blocks: 3 left', mend_blocks_left($uid) === 3);
$hay = $loc('v-nwe-1-1');
ok('the next region is dark', mend_state($uid, (int)$hay['id'])['open'] === [] && !mend_region_open($uid, 'NWE') && mend_region_open($uid, 'NA'));

echo "== Poppyburrow: four steps in one game day\n";
$day = (int)q_val('SELECT game_day FROM users WHERE id = ?', [$uid]);
$c0 = $coins();
$GLOBALS['gv_test_job_roll'] = 0;   // the first Clear ever cannot miss
$r = $do($pop, 'work', 1);
ok('Clear', $r['ok'] && $r['step'] === 'clear' && $r['xp'] === share_xp(0.08, rw_place_level((int)$pop['id'])) && !str_contains($say($r), 'hard way'), $say($r));
unset($GLOBALS['gv_test_job_roll']);
$row = mend_rows('mend_finds.txt')['v-na-1-1'] ?? null;
if ($row) ok('what was under the rubble is in the satchel', (bool)q_val('SELECT qty FROM user_items WHERE user_id = ? AND item_id = ?', [$uid, item_id_by_slug(explode(':', $row[1])[1])]) && str_contains($say($r), $row[2]), $say($r));
ok('it took 2 energy, 2 hours and a block', (int)q_val('SELECT energy FROM users WHERE id = ?', [$uid]) === 29 && mend_blocks_left($uid) === 2 && (int)q_val('SELECT game_minute FROM users WHERE id = ?', [$uid]) === 480,
    json_encode(q_one('SELECT energy, game_minute FROM users WHERE id = ?', [$uid])));
stop_art_reset();
ok('scaffolds up', stop_art_state($uid, $pop) === 'work');
$s = mend_state($uid, (int)$pop['id']);
ok('Build is next, free', $s['done'] === 1 && $s['next']['key'] === 'build' && $s['next']['needs'] === [] && $s['next']['petals'] === 0 && $s['next']['ready'], json_encode($s['next']));
$r = $do($pop, 'work');
ok('Build', $r['ok'] && $r['step'] === 'build' && isset(mark_latched($uid, (int)$pop['id'])['repairs']), $say($r));
stop_art_reset();
ok('the picture is mended', stop_art_state($uid, $pop) === 'fixed');
$s = mend_state($uid, (int)$pop['id']);
ok('Stock and Bring home are both open', $s['open'] === ['stock', 'home']);
ok('Stock asks 4 radishes, with where', $s['steps']['stock']['needs'][0][0] === 'radish' && $s['steps']['stock']['needs'][0][1] === 4 && $s['steps']['stock']['needs'][0][3] === 'grow it' && !$s['steps']['stock']['ready'], json_encode($s['steps']['stock']['needs']));
$r = $do($pop, 'bring', 3);
ok('not without radishes', !$r['ok'] && str_contains($say($r), '4 Radish'), $say($r));
$give([['radish', 5]]);
ok('the old card can hand over a step that needs nothing', stop_job2_state(rw_app_user($uid), $pop, 'cheer')['can_bring'] === true);
$r = $do($pop, 'bring', 4);
ok('Bring home first (either order)', $r['ok'] && $r['step'] === 'home' && $r['door'] !== null, $say($r));
$r = $do($pop, 'bring');
ok('Stock', $r['ok'] && $r['step'] === 'stock' && (int)q_val('SELECT qty FROM user_items WHERE user_id = ? AND item_id = ?', [$uid, item_id_by_slug('radish')]) === 1, $say($r));
$s = mend_state($uid, (int)$pop['id']);
ok('4 of 4, the same day, no Petals in or out', $s['finished'] && $s['next'] === null && $coins() === $c0 && (int)q_val('SELECT game_day FROM users WHERE id = ?', [$uid]) === $day);
ok('Mended % is 15', mend_region_pct($uid, 'NA') === 15 && area_rb_figure($uid, (int)$pop['region_id']) === '15%', (string)mend_region_pct($uid, 'NA'));
ok('nothing more to do', !$do($pop, 'work')['ok'] && !$do($pop, 'bring')['ok']);
ok('the hook heard it all, and its rows came back', $heard === ['v-na-1-1:clear', 'v-na-1-1:build', 'v-na-1-1:home', 'v-na-1-1:stock', 'v-na-1-1:mended'] && end($r['unlocks'])[2] === 'heard mended', json_encode($heard));
ok('no perk by itself, one when it is given', mark_held($uid) === [] && (($pk = mark_perk_for((int)$pop['id'], 'larder')) === null || (mark_mend_perk($uid, (int)$pop['id'], $pk['key']) && count(mark_held($uid)) === 1)));

echo "== Honeybrook: goods, Petals, blocks, a miss\n";
$hon = $loc('v-na-1-2');
$r = $do($hon, 'work');
ok('you have to be there', !$r['ok'], $say($r));
$stand($hon);
$r = $do($hon, 'work');
ok('third block of the day', $r['ok'] && mend_blocks_left($uid) === 0, $say($r));
$give([['birch-log', 3]]);
$b = $coins();
$r = $do($hon, 'work');
ok('no fourth block, and nothing is taken', !$r['ok'] && $coins() === $b && (int)q_val('SELECT qty FROM user_items WHERE user_id = ? AND item_id = ?', [$uid, item_id_by_slug('birch-log')]) >= 3, $say($r));
$morning();
$n = mend_state($uid, (int)$hon['id'])['next'];
ok('Build asks 3 Birch Log and 80 Petals', $n['needs'][0][0] === 'birch-log' && $n['needs'][0][1] === 3 && $n['petals'] === 80 && $n['ready'], json_encode($n));
$r = $do($hon, 'bring');
ok('goods may go in ahead of the work', $r['ok'] && $r['step'] === '' && $coins() === $b - 80 && mend_state($uid, (int)$hon['id'])['next']['petals'] === 0, $say($r));
$GLOBALS['gv_test_job_roll'] = 0;
$r = $do($hon, 'work');
unset($GLOBALS['gv_test_job_roll']);
ok('a miss still builds it, for 1 more energy', $r['ok'] && $r['step'] === 'build' && (int)q_val('SELECT energy FROM users WHERE id = ?', [$uid]) === 28 && $coins() === $b - 80, $say($r));
$s = mend_state($uid, (int)$hon['id']);
$h = $s['steps']['home'];
ok('Bring home names the place they are at', $h['to'] === null || q_val('SELECT 1 FROM locations WHERE id = ? AND slug = ?', [$h['to'][0], $h['to'][1]]), json_encode($h));
$give($h['needs']);
if ($h['to']) {
    ok('not from here', !$do($hon, 'bring', 4)['ok']);
    $stand(q_one('SELECT * FROM locations WHERE id = ?', [$h['to'][0]]));
    ok('the other village shows who waits there', count(stop_job2_incoming(rw_app_user($uid), q_one('SELECT * FROM locations WHERE id = ?', [$h['to'][0]]))) === 1);
}
$r = $do($hon, 'bring', 4);
$lv = rw_place_level((int)$hon['id']);
ok('they come home: 7 steps, and the 25% beat pays its XP', $r['ok'] && $r['step'] === 'home' && $r['xp'] === share_xp(0.15, $lv) + share_xp(0.2, $lv) && in_array('v-na-1-2:beat:25', $heard, true), $r['xp'] . ' ' . $say($r));
ok('Petals never come out of a mend', $coins() === $b - 80);
$stand($hon);
$n = mend_state($uid, (int)$hon['id'])['next'];
$give($n['needs']);
$r = $do($hon, 'bring');
ok('8 steps = 31%, no beat twice', $r['ok'] && mend_region_pct($uid, 'NA') === 31 && $r['xp'] === share_xp(0.12, $lv) && count(array_keys($heard, 'v-na-1-2:beat:25')) === 1, $r['xp'] . ' ' . $say($r));
ok('Wren wrote', (bool)q_val("SELECT 1 FROM notices WHERE user_id = ? AND text LIKE '%first since the Big Shrug%'", [$uid]));
$ham = q_one("SELECT * FROM locations WHERE region_id = ? AND kind = 'village' AND slug NOT IN ('" . implode("','", R5_MEND['NA'][0]) . "') LIMIT 1", [$pop['region_id']]);
stop_art_reset(); q('INSERT INTO stop_stamps (user_id, location_id, first_at) SELECT ?, ?, ? WHERE NOT EXISTS (SELECT 1 FROM stop_stamps WHERE user_id = ? AND location_id = ?)', [$uid, $ham['id'], now(), $uid, $ham['id']]);
ok('a hamlet has no job and looks like its region', stop_job_state(rw_app_user($uid), $ham) === null && mend_state($uid, (int)$ham['id'])['of'] === 0 && stop_art_state($uid, $ham) === 'work' && town_state($uid, (int)$pop['region_id']) === 'work', stop_art_state($uid, $ham));

echo "== data: every place of the five regions\n";
$bad = [];
foreach (R5 as $code) {
    if (count(mend_places_of($code)) !== 7) $bad[] = "$code: places";
    foreach (mend_places_of($code) as $l) {
        $p = mend_place($l);
        foreach (array_slice(MEND_KEYS, 0, $p['steps']) as $k) {
            $st = mend_step(rw_app_user($uid), $l, $p, $k);
            foreach ($st['needs'] as $n) if (!in_array($n[0], ['built', 'fine', 'rare', 'meal'], true) && !item_id_by_slug($n[0])) $bad[] = "$l[slug] $k $n[0]";
            if (($k === 'clear' || $k === 'build') && (count($st['ways']) < 2 || $st['title'] === '')) $bad[] = "$l[slug] $k ways";
            if ($k === 'build' && $l['slug'] !== 'v-na-1-1' && ($st['petals'] < 50 || !$st['needs'])) $bad[] = "$l[slug] build $st[petals]";
        }
    }
}
ok('35 places with needs, prices and approaches', !$bad, implode(', ', $bad));
ok('Build prices', array_map('mend_cost', [3, 10, 30, 50, 70, 90]) === [80, 200, 800, 1800, 3200, 5000], implode(',', array_map('mend_cost', [3, 10, 30, 50, 70, 90])));
ok('jar prices', array_map('mend_jar_price', R5) === [340, 1060, 2180, 3700, 5620], implode(',', array_map('mend_jar_price', R5)));

echo "== the Lighthouse\n";
$lh = $byName(R5_GREAT['NA']);
$lm = mend_great_lm('NA');
$s = mend_state($uid, (int)$lh['id']);
ok('closed, with one reason', $s['next'] === null && str_contains($s['why'], '31 of 70%') && repair_can_start(rw_app_user($uid), $lm) === $s['why'], $s['why']);
ok('in ruins whatever the flag says', landmark_in_ruins($lm, $uid) && !landmark_in_ruins(q_one("SELECT * FROM landmarks WHERE name = 'The Sugar Shack'"), $uid));
mend_debug_set($uid, 'NA', 18);
ok('18 steps: not yet', mend_region_pct($uid, 'NA') === 69 && !q_val('SELECT 1 FROM landmark_repairs WHERE user_id = ?', [$uid]));
mend_debug_set($uid, 'NA', 19);
ok('19 steps open it with no other call', (bool)q_val('SELECT 1 FROM landmark_repairs WHERE user_id = ? AND landmark_id = ? AND done_at IS NULL', [$uid, (int)$lm['id']]) && mend_region_steps($uid, 'NA') === 19);
ok('starting again gives the same row', mend_great_start(rw_app_user($uid), 'NA')['id'] === mend_great_start(rw_app_user($uid), 'NA')['id'] && (int)q_val('SELECT COUNT(*) FROM landmark_repairs') === 1);
$stand($lh);
q('UPDATE users SET coins = 5000 WHERE id = ?', [$uid]);
$paid = 0; $c0 = $coins(); $jars = 0;
for ($i = 0; $i < 30 && !mend_lamp_lit($uid, 'NA'); $i++) {
    $n = mend_state($uid, (int)$lh['id'])['next'];
    if ($n['jar'][0] < $n['jar'][1]) {
        if ($n['jar'][0] === 0) { $jars++; $r = $do($lh, 'jar', 100); $ok = $r['ok'] && mend_jar($uid, (int)$lh['id']) === 100; if ($jars === 1) ok('a part payment stays in the jar', $ok, $say($r)); }
        $r = $do($lh, 'jar', 99999);
        continue;
    }
    if ($n['block']) { if (mend_blocks_left($uid) < 1) $morning(); $r = $do($lh, 'work'); }
    else {
        if ($n['stage'] === 1 && !array_filter($n['needs'], fn($x) => $x[2] >= $x[1])) ok('goods are asked for', !$do($lh, 'bring')['ok']);
        $give($n['needs']); $r = $do($lh, 'bring');
    }
    if (!$r['ok']) { ok('stage ' . $n['stage'], false, $say($r)); break; }
}
ok('four stages light the lamp', mend_lamp_lit($uid, 'NA') && mend_state($uid, (int)$lh['id'])['finished'], $say($r));
ok('it cost four jars and paid no Petals', $coins() === $c0 - 4 * 340, (string)($c0 - $coins()));
ok('stage XP is a share of a level', $r['xp'] === share_xp(0.3, rw_place_level((int)$lh['id'])), (string)$r['xp']);
ok('events', array_slice($heard, -2) === [$lh['slug'] . ':stage:4', $lh['slug'] . ':lamp'], json_encode(array_slice($heard, -3)));
ok('it is open for good, and the next region too', !landmark_in_ruins(mend_great_lm('NA'), $uid) && mend_region_open($uid, 'NWE') && mend_state($uid, (int)$hay['id'])['open'] === ['clear'] && mend_great_start(rw_app_user($uid), 'NA') === []);

echo "== a haven, and the end of a region\n";
foreach (['NWE', 'CA'] as $c) mend_debug_set($uid, $c, 0, true);
$tav = $byName('Driftwood Tavern');
$stand($tav); $morning();
q('UPDATE users SET coins = 9000 WHERE id = ?', [$uid]);
$r = $do($tav, 'work');
ok('Driftwood Tavern: Clear', $r['ok'] && $r['step'] === 'clear', $say($r));
$give(mend_state($uid, (int)$tav['id'])['next']['needs']);
$c0 = $coins();
$r = $do($tav, 'work', 1);
ok('...and Build, and it is mended', $r['ok'] && $r['step'] === 'build' && mend_state($uid, (int)$tav['id'])['finished'] && $coins() === $c0 - mend_cost(rw_place_level((int)$tav['id'])), $say($r));
$c0 = $coins();
mend_debug_set($uid, 'NA', 26);
ok('26 steps = 100%, four beats, the town is mended', mend_region_pct($uid, 'NA') === 100 && town_state($uid, (int)$pop['region_id']) === 'fixed' && count(array_filter($heard, fn($h) => str_contains($h, ':beat:') && str_contains($h, '-na-'))) === 4, json_encode(array_values(array_filter($heard, fn($h) => str_contains($h, 'beat')))));
ok('no Petals for any of it', $coins() === $c0);

echo "== the older screens and posts\n";
mend_debug_set($uid, 'CB', 19);
$gl = $byName(R5_GREAT['CB']); $stand($gl); $morning();
q('UPDATE users SET coins = 3740 WHERE id = ?', [$uid]);
$box = fn(): array => array_values(array_filter(repair_list($uid), fn($x) => (int)$x['location_id'] === (int)$gl['id']))[0];
ok('the old repair box shows the jar and no way to give up', str_contains($h = repair_box(rw_app_user($uid), $box(), 'x'), '0 of ') && !str_contains($h, 'Give up') && !repair_drop(rw_app_user($uid), (int)$box()['id'])[0]);
$n = mend_state($uid, (int)$gl['id'])['next'];
$give($n['needs']);
for ($i = 0; $i < ($n['block'] ? $n['blocks'][1] : 1); $i++) {
    if (mend_blocks_left($uid) < 1) $morning();
    $post = $n['block'] ? 'repair_work' : 'repair_hand';
    [$ok, $msg] = $post(rw_app_user($uid), (int)$box()['id']);
}
ok('...and its one button fills the jar and does the stage', $ok && mend_state($uid, (int)$gl['id'])['next']['stage'] === 2 && $coins() === 40, $msg);
$u = rw_app_user($uid);
$den = $loc('v-ca-1-1'); $stand($den); $morning(); $u = rw_app_user($uid);
$st = stop_job_state($u, $den);
ok('the old card shows the Clear', $st['task'] !== '' && count($st['approaches']) >= 2 && $st['why_not'] === null && stop_job2_state($u, $den, 'larder') === null, json_encode($st));
[$ok, $msg] = stop_job_work($u, $den, 0);
ok('the old post does it', $ok && mend_state($uid, (int)$den['id'])['done'] === 1, $msg);
ok('its state card has pips', str_contains(stop_art_card_html($uid, $den), 'Step 2 of 4') && !str_contains(stop_art_card_html($uid, $den), 'style='));
ok('town and region pieces draw', town_banner_html($uid, (int)$pop['region_id'], 'x') !== '' && str_contains(area_rb_count_html($u, (int)$pop['region_id']), '26 of 26'));
ok('stops cannot be adopted', stop_adopt_limit() === 0 && !stop_adopt($u, $pop)[0] && stop_adopt_panel($u, $pop, fn($a, $b) => '') === '');
ok('an act feeds no bar', mark_bar_add($uid, $den, 'larder', 100) === [0, null]);
rw_app_end();
