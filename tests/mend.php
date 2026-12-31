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
$has = fn(string $slug): int => mend_have($uid, $slug)[2];
$kind = fn(array $l, string $key): array => mend_kind($uid, $l, mend_place($l), $key);
/** Play the fight of a mend to its end the way the fight page does: won (win_fight), fled, or knocked out. Then the next page settles it. */
$fight = function (string $end) use ($uid): ?array {
    $exp = active_expedition($uid); $u = rw_app_user($uid);
    $c = encounter_creature(json_decode((string)$exp['encounter'], true));
    if ($end === 'win') { win_fight($u, $exp, $c, false); $exp['encounter'] = null; }
    elseif ($end === 'ko') knock_out($u, $exp, $c);
    else $exp['encounter'] = null;
    save_exp($exp);
    return mend_try_settle($uid);
};

echo "== before anything\n";
$pop = $loc('v-na-1-1');
$s = mend_state($uid, (int)$pop['id']);
$tune = static fn(string $k, int $i): float => preg_match('/^' . $k . '\|(.+)$/m', (string)file_get_contents(APP_ROOT . '/includes/data/rw_tune.txt'), $m) ? (float)explode(',', $m[1])[$i] / 100 : -1.0;   // the XP shares as W3-6 tuned them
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
ok('Clear', $r['ok'] && $r['step'] === 'clear' && $r['xp'] === share_xp($tune('share_steps', 0), rw_place_level((int)$pop['id'])) && !str_contains($say($r), 'hard way'), $say($r));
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
ok('one perk comes by itself at Mended', count(mark_held($uid)) === 1);

echo "== Honeybrook: goods, Petals, blocks, a miss\n";
$hon = $loc('v-na-1-2');
$r = $do($hon, 'work');
ok('you have to be there', !$r['ok'], $say($r));
$stand($hon);
$n = mend_state($uid, (int)$hon['id'])['next'];
ok('Clear is a fight, and only that', $n['kind']['kind'] === 'calm' && count($n['ways']) === 1 && str_contains($n['ways'][0][1], $n['kind']['foe']['name']) && str_contains($n['line'], ' in the way'), json_encode($n['ways']));
$r = $do($hon, 'work');
$exp = active_expedition($uid);
ok('it starts the fight, and costs nothing yet', $r['ok'] && $r['go'] === 'adventure.php' && $r['step'] === '' && $exp && (int)json_decode($exp['encounter'], true)['id'] === (int)$n['kind']['foe']['id'] && mend_blocks_left($uid) === 1, $say($r));
ok('nothing to settle while it runs, no work meanwhile', mend_try_settle($uid) === null && !$do($hon, 'work')['ok']);
$pts = fn(): int => (int)q_val('SELECT SUM(f.points) FROM stop_friend f JOIN stop_folk s ON s.id = f.folk_id WHERE f.user_id = ? AND s.location_id = ?', [$uid, $hon['id']]);
$p0 = $pts();
$r = $fight('win');
ok('the win clears it: third block of the day', $r && $r['ok'] && $r['step'] === 'clear' && mend_blocks_left($uid) === 0 && !active_expedition($uid) && in_array('v-na-1-2:clear', $heard, true), $r ? $say($r) : 'null');
ok('...with two hearts (the step and the charm of it), half a letter, and what the fight gave', $pts() === STOP_FRIEND_HEARTS[1] && $p0 === 0 && str_contains($say($r), '+1 heart with') && $r['find']['kind'] === 'page' && !$r['find']['letter']['whole'] && str_contains($say($r), 'marry you …') && str_contains($say($r), 'From the '), $say($r));
ok('the result waits for the page, once', (mend_result_take((int)$hon['id'])['step'] ?? '') === 'clear' && mend_result_take((int)$hon['id']) === null && empty($_SESSION['flash']));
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
ok('Bring home is a walk: nothing to carry', $h['kind']['kind'] === 'walk' && $h['needs'] === [] && $h['ready'], json_encode($h));
ok('Bring home names the place they are at', $h['to'] === null || q_val('SELECT 1 FROM locations WHERE id = ? AND slug = ?', [$h['to'][0], $h['to'][1]]), json_encode($h));
$give($h['needs']);
if ($h['to']) {
    ok('not from here', !$do($hon, 'bring', 4)['ok']);
    $stand(q_one('SELECT * FROM locations WHERE id = ?', [$h['to'][0]]));
    ok('the other village shows who waits there', count(stop_job2_incoming(rw_app_user($uid), q_one('SELECT * FROM locations WHERE id = ?', [$h['to'][0]]))) === 1);
}
$r = $do($hon, 'bring', 4);
$lv = rw_place_level((int)$hon['id']);
ok('they come home: 7 steps, and the 25% beat pays its XP', $r['ok'] && $r['step'] === 'home' && $r['xp'] === share_xp($tune('share_steps', 3), $lv) + share_xp($tune('share_beats', 0), $lv) && in_array('v-na-1-2:beat:25', $heard, true), $r['xp'] . ' ' . $say($r));
ok('Petals never come out of a mend', $coins() === $b - 80);
$stand($hon);
$n = mend_state($uid, (int)$hon['id'])['next'];
$give($n['needs']);
$r = $do($hon, 'bring');
ok('8 steps = 31%, no beat twice', $r['ok'] && mend_region_pct($uid, 'NA') === 31 && $r['xp'] === share_xp($tune('share_steps', 2), $lv) && count(array_keys($heard, 'v-na-1-2:beat:25')) === 1, $r['xp'] . ' ' . $say($r));
ok('Wren wrote', (bool)q_val("SELECT 1 FROM notices WHERE user_id = ? AND text LIKE '%six people in it and one pie%'", [$uid]));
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
            foreach ($st['needs'] as $n) if (!in_array($n[0], ['built', 'fine', 'rare', 'meal', 'supper'], true) && !item_id_by_slug($n[0])) $bad[] = "$l[slug] $k $n[0]";
            if (($k === 'clear' || $k === 'build') && (count($st['ways']) < ($st['kind']['kind'] === 'calm' ? 1 : 2) || array_filter($st['ways'], fn($w) => $w[3] === '') || $st['title'] === '')) $bad[] = "$l[slug] $k ways";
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
ok('stage XP is a share of a level', $r['xp'] === share_xp($tune('share_great', 0), rw_place_level((int)$lh['id'])), (string)$r['xp']);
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
echo "== kinds\n";
$table = [];
foreach (R5 as $code) foreach (mend_places_of($code) as $l) if (mend_place($l)['kind'] === 'village') { $table[$code]['clear'][] = $kind($l, 'clear')['kind']; $table[$code]['home'][] = $kind($l, 'home')['kind']; }
ok('every column clears its own way', count(array_unique(array_map(fn($t) => implode(',', $t['clear']), $table))) === 1 && $table['NA']['clear'] === ['check', 'calm', 'check', 'barrel', 'calm', 'check'], json_encode($table['NA']));
ok('no two villages next to each other bring home the same way', !array_filter($table, fn($t) => array_filter(array_keys($t['home']), fn($i) => $i > 0 && $t['home'][$i] === $t['home'][$i - 1])), json_encode(array_column($table, 'home')));
$foes = [];
foreach (R5 as $code) foreach (mend_places_of($code) as $l) foreach (['clear', 'home'] as $key) if (($k = $kind($l, $key))['kind'] === 'calm') $foes[$k['foe']['slug']] = abs((int)$k['foe']['level'] - rw_place_level((int)$l['id'])) <= 9;
ok('the creatures belong to the place, and are not all the same', count($foes) >= 8 && !in_array(false, $foes, true), json_encode($foes));

/** Undo a village, so its steps can be played: rows only a test may take away. */
$undo = function (array $l) use ($uid): void { foreach (['stop_prog', 'stop_marks', 'stop_log'] as $t) q("DELETE FROM $t WHERE user_id = ? AND location_id = ?", [$uid, $l['id']]); mark_latched($uid, (int)$l['id'], true); };
$fresh = function (array $l, array $steps = []) use ($undo, $uid, $stand, $morning): void {
    $undo($l); $stand($l); $morning();
    foreach ($steps as $s) db_tx(fn(): array => mend_finish(rw_app_user($uid), $l, mend_place($l), $s, mend_result()));
};
q('UPDATE users SET coins = 90000 WHERE id = ?', [$uid]);
$fen = $loc('v-na-3-2'); $fresh($fen);
$e0 = (int)rw_app_user($uid)['energy']; $hp0 = q_val('SELECT hp FROM users WHERE id = ?', [$uid]);
$do($fen, 'work');
$r = $fight('ko');
ok('calm: a knock-out costs no energy, no health and no block', $r['step'] === '' && (int)rw_app_user($uid)['energy'] === $e0 && q_val('SELECT hp FROM users WHERE id = ?', [$uid]) === $hp0 && mend_blocks_left($uid) === 3 && !active_expedition($uid), $say($r));
$n = mend_state($uid, (int)$fen['id'])['next'];
ok('...and the plain check is there instead', count($n['ways']) === 3 && $n['ways'][0][2] < 100, json_encode($n['ways']));
$r = $do($fen, 'work', 1);
ok('...and does it: the two halves of a letter fit', $r['step'] === 'clear' && $r['go'] === '' && $r['find']['letter']['whole'] && str_contains($say($r), 'marry you in my old hat') && mend_letters($uid)[1]['whole'], $say($r));
$rue = $loc('v-na-2-1'); $fresh($rue);
$n = mend_state($uid, (int)$rue['id'])['next'];
ok('barrel: the puzzle, or the plain check', $n['kind']['kind'] === 'barrel' && count($n['ways']) === 4 && $n['ways'][0][2] === 100, json_encode($n['ways']));
$r = $do($rue, 'work', 0);
ok('...it opens the puzzle', $r['ok'] && str_starts_with($r['go'], 'rainbarrel.php') && mend_try_settle($uid) === null && mend_blocks_left($uid) === 3);
[, $tok] = pz_barrel_start(rw_app_user($uid), 'practice', 5);
ok('...a barrel that is only started is not enough', mend_try_settle($uid) === null);
q("UPDATE puzzle_runs SET status = 'done' WHERE token = ?", [$tok]);
$offers = count(pfight_offers($uid));
$r = mend_try_settle($uid);
ok('...a solved one is: the step, a seed, and a polish', $r && $r['step'] === 'clear' && mend_blocks_left($uid) === 2 && str_contains($say($r), 'eed') && count(pfight_offers($uid)) === $offers + 1 && str_contains($say($r), 'You found a polish'), $r ? $say($r) : 'null');
$fresh($rue);
$do($rue, 'work', 0);
$r = $do($rue, 'work', 2);
ok('...skipping it is the plain check, and the puzzle is off', $r['step'] === 'clear' && $r['go'] === '' && stop_prog_get($uid, 0, 'mend:try')[0] === 0, $say($r));
set_setting('pz_barrel_open', '0'); set_setting('pfight_open', '0'); setting('__reload__');
ok('a puzzle or fight that is switched off is a plain check', $kind($rue, 'clear')['kind'] === 'check' && $kind($fen, 'home')['kind'] !== '');
set_setting('pz_barrel_open', '1'); set_setting('pfight_open', '1'); setting('__reload__');
$fresh($hon); $do($hon, 'work');
q('UPDATE users SET energy = 0 WHERE id = ?', [$uid]);
$r = $fight('win');
ok('too tired after a win: the step waits, and is sure then', !$r['ok'] && mend_state($uid, (int)$hon['id'])['next']['ways'][0][2] === 100 && $morning() && $do($hon, 'work')['step'] === 'clear', $say($r));

echo "== who comes home, and how\n";
$to = fn(array $l): array => mend_home($l)['to'];
$fresh($rue, ['clear', 'build']);
$s = mend_state($uid, (int)$rue['id'])['steps']['home'];
ok('calm: no goods', $s['kind']['kind'] === 'calm' && $s['needs'] === []);
$stand($to($rue));
$in = array_values(array_filter(stop_job2_incoming(rw_app_user($uid), $to($rue)), fn($x) => $x['src']['slug'] === $rue['slug']));
ok('...the card there says who is in the way', count($in) === 1 && str_contains(stop_job2_mend_card($uid, $in[0])['line'], ' in the way'));
$r = $do($rue, 'bring', 4);
ok('...it starts the fight there', $r['go'] === 'adventure.php' && active_expedition($uid) !== null, $say($r));
$r = $fight('win');
ok('...and the win brings them home', $r['step'] === 'home' && $r['door'] !== null, $say($r));
$fresh($rue, ['clear', 'build']); $stand($to($rue));
$do($rue, 'bring', 4); $fight('run');
$s = mend_state($uid, (int)$rue['id'])['steps']['home'];
ok('...lost: the plain find is asked for', $s['needs'] !== [] && $s['needs'][0][0] === mend_home($rue)['find'][0][0], json_encode($s['needs']));
$stand($rue); $r = $do($rue, 'search');
ok('...a search always finds it', $r['ok'], $say($r));
$stand($to($rue)); $r = $do($rue, 'bring', 4);
ok('...and that brings them home', $r['step'] === 'home' && $r['go'] === '', $say($r));

$clo = $loc('v-na-1-3'); $fresh($clo, ['clear', 'build']);
q("DELETE FROM user_items WHERE user_id = ? AND item_id IN (SELECT output_item_id FROM recipes WHERE category = 'cooking')", [$uid]);
q('DELETE FROM user_items WHERE user_id = ? AND item_id = ?', [$uid, item_id_by_slug(mend_home($clo)['find'][0][0])]);
$s = mend_state($uid, (int)$clo['id'])['steps']['home'];
ok('supper: anything home-cooked', $s['needs'][0][0] === 'supper' && !$s['ready'], json_encode($s['needs']));
$dish = (string)q_val("SELECT i.slug FROM items i JOIN recipes r ON r.output_item_id = i.id WHERE r.category = 'cooking' AND r.tier = 'snack' AND i.edible = 1 LIMIT 1");
$give([[$dish, 1]]); $stand($to($clo));
$r = $do($clo, 'bring', 4);
ok('...is eaten, and they walk home', $r['step'] === 'home' && $has($dish) === 0, $say($r));
$fresh($clo, ['clear', 'build']); $r = $do($clo, 'search');
$stand($to($clo)); $r = $do($clo, 'bring', 4);
ok('...with no supper the plain find does', $r['step'] === 'home', $say($r));

foreach (R5 as $code) {
    $l = array_values(mend_places_of($code))[4]; $act = $kind($l, 'home')['act'];
    foreach (array_slice(R5, 0, (int)array_search($code, R5, true)) as $c) if (!mend_lamp_lit($uid, $c)) mend_debug_set($uid, $c, 0, true);
    $fresh($l, ['clear', 'build']);
    $won = false; $card = stop_job2_state(rw_app_user($uid), $l, 'cheer');
    $sees = $card['task'] === $act['name'] && count($card['approaches']) >= 2 && !stop_do(rw_app_user($uid), $l, (string)$act['slug'], ['pick' => 1, 'power' => 1, 'opt' => 0])[0];
    for ($i = 0; $i < 60 && !$won; $i++) {
        q('UPDATE users SET game_day = game_day + 1, game_minute = 600, energy = 31 WHERE id = ?', [$uid]);
        $r = $do($l, 'game', 0);
        if (!$r['ok']) break;
        $won = $kind($l, 'home')['state'] === MEND_WON;
        if (!$won && $do($l, 'game', 0)['ok']) $sees = false;   // once a day
    }
    $said = $say($r); $stand($to($l)); $r = $do($l, 'bring', 4);
    ok("game: {$act['name']} at $l[name] is played on its card only, and won it brings them home", $sees && $won && $r['step'] === 'home' && mend_game_now() === null, json_encode([$sees, $won, $i]) . $said . $say($r));
}
$fresh($fen, ['clear', 'build']);
$do($fen, 'search'); $stand($to($fen));
ok('...without it, the plain find', $do($fen, 'bring', 4)['step'] === 'home');

echo "== under the rubble of the Maplewold\n";
$bad = [];
foreach (mend_places_of('NA') as $l) if (mend_place($l)['kind'] === 'village') {
    $fresh($l); mend_kind_set($uid, (int)$l['id'], 'clear', MEND_LOST); q('DELETE FROM user_poffer WHERE user_id = ?', [$uid]);   // cleared before, above: its polish is given once
    $row = mend_rows('mend_finds.txt')[$l['slug']]; [$w, $slug] = explode(':', $row[1]);
    $n0 = in_array($w, ['item', 'decor'], true) ? $has($slug) : 0;
    $r = $do($l, 'work', 1);
    if ($r['step'] !== 'clear' || !str_contains($say($r), $row[2]) || $r['find']['kind'] !== $w || (in_array($w, ['item', 'decor'], true) && $has($slug) <= $n0) || ($w === 'page' && !$r['find']['letter'])) $bad[] = $l['slug'] . ' ' . $say($r);
}
ok('all six show their find and give it', !$bad, implode(' | ', $bad));
$bad = [];
foreach (R5 as $code) foreach (mend_places_of($code) as $l) if (trim(implode('', mend_find($uid, $l, mend_place($l))['lines'])) === '') $bad[] = $l['slug'];
ok('no place has nothing under it, and all six letters are whole', !$bad && count(array_filter(mend_letters($uid), fn($l) => $l['whole'])) === 6, implode(',', $bad));

echo "== traces\n";
$p = mend_place($clo);
q('DELETE FROM stop_friend WHERE user_id = ?', [$uid]);   // with five hearts already, charm leaves material
ok('grit leaves material, sense a seed, charm a heart', mend_trace($uid, $clo, $p, 'clear', 'grit')[1] === mend_material($uid, $clo, $p) && q_val("SELECT category FROM items WHERE slug = ?", [mend_trace($uid, $clo, $p, 'clear', 'sense')[1]]) === 'seed' && mend_trace($uid, $clo, $p, 'clear', 'charm')[0] === 'heart',
    json_encode([mend_trace($uid, $clo, $p, 'clear', 'grit'), mend_trace($uid, $clo, $p, 'clear', 'sense'), mend_trace($uid, $clo, $p, 'clear', 'charm')]));
foreach ([1, 0] as $roll) {
    $fresh($clo); $GLOBALS['gv_test_job_roll'] = $roll;
    $w = mend_state($uid, (int)$clo['id'])['next']['ways'][0]; $t = mend_trace($uid, $clo, $p, 'clear', $w[0]);
    $r = $do($clo, 'work', 0);
    ok($roll ? 'a win leaves what the button said' : 'a miss leaves nothing', str_contains($say($r), $t[2]) === (bool)$roll && $w[3] === $t[2], $say($r));
}
unset($GLOBALS['gv_test_job_roll']);

echo "== the four regions' own rules\n";
ok('the Maplewold is plain', mend_twist('NA') === [] && mend_notes($uid, mend_place($clo), 'build') === []);
$wet = function (bool $want) use ($uid): void { for ($i = 0; $i < 400 && in_array(gclock_my_weather('NWE'), MEND_WET, true) !== $want; $i++) q('UPDATE users SET game_day = game_day + 1, game_minute = 360, energy = 31 WHERE id = ?', [$uid]); };
$nw = $loc('v-nwe-1-3'); $base = (int)rw_by_region('mend_energy', 'NWE');
$fresh($nw); $wet(true);
$n = mend_state($uid, (int)$nw['id'])['next']; $GLOBALS['gv_test_job_roll'] = 1; $e0 = (int)rw_app_user($uid)['energy'];
$do($nw, 'work');
ok('Mistmoor, wet: a Clear takes 1 less', $n['energy'] === $base - 1 && $n['notes'] !== [] && (int)rw_app_user($uid)['energy'] === $e0 - $base + 1, json_encode([$n['energy'], $n['notes']]));
$n = mend_state($uid, (int)$nw['id'])['next']; $give($n['needs']); $e0 = (int)rw_app_user($uid)['energy'];
$do($nw, 'work');
ok('...a Build 1 more', $n['energy'] === $base + 1 && (int)rw_app_user($uid)['energy'] === $e0 - $base - 1, json_encode($n['notes']));
$wet(false);
ok('...and on a dry day both are plain', mend_energy('NWE', 'clear') === $base && mend_energy('NWE', 'build') === $base && mend_energy('NWE') === $base);
unset($GLOBALS['gv_test_job_roll']);

$ca = $loc('v-ca-1-3'); mend_debug_set($uid, 'NWE', 0, true); $fresh($ca, ['clear', 'build']);
$need = mend_stock_needs($uid, $ca, mend_place($ca)); [$slug, $qty] = $need[0];
q("DELETE FROM user_items WHERE user_id = ? AND item_id IN (SELECT produce_item_id FROM plants)", [$uid]);
$kin = mend_family($uid, $slug, array_column($need, 0));
ok('Maizehollow barters within a family', $kin !== [] && array_unique(array_map(fn($k) => crop5($k)['family'], $kin)) === [crop5($slug)['family']], json_encode([$slug, $kin]));
$give(array_slice($need, 1)); $give([[$slug, 1], [$kin[0], $qty - 2]]);
ok('...one short is still short', !$do($ca, 'bring', 3)['ok']);
$give([[$kin[0], 1]]);
$r = $do($ca, 'bring', 3);
ok('...the same number does, and takes both', $r['step'] === 'stock' && $has($slug) === 0 && $has($kin[0]) === 0, $say($r));

$cb = $loc('v-cb-1-3'); mend_debug_set($uid, 'CA', 0, true); $fresh($cb);
$m = mend_material($uid, $cb, mend_place($cb)); $h0 = $has($m); $GLOBALS['gv_test_job_roll'] = 0;
$r = $do($cb, 'work', 0);
ok('the Isles: a Clear washes up 2 of what the Build needs', $has($m) === $h0 + 2 && str_contains($say($r), 'The tide left 2') && mend_state($uid, (int)$cb['id'])['next']['needs'][0][2] >= 2, $say($r));
unset($GLOBALS['gv_test_job_roll']);

$sa = array_values(mend_places_of('SA')); mend_debug_set($uid, 'CB', 0, true);
$price = fn(array $l): int => mend_build_needs($uid, $l, mend_place($l))[1];
foreach ($sa as $l) $undo($l);
$full = $price($sa[1]);
$fresh($sa[0], ['clear', 'build', 'stock']);
$before = $price($sa[1]);
db_tx(fn(): array => mend_finish(rw_app_user($uid), $sa[0], mend_place($sa[0]), 'home', mend_result()));
$fresh($sa[1], ['clear']);
$n = mend_state($uid, (int)$sa[1]['id'])['next']; $give($n['needs']); $c0 = $coins();
$r = $do($sa[1], 'work');
ok('the Reaches: a mended village halves its partner’s Petals', $full === mend_cost(rw_place_level((int)$sa[1]['id'])) && $before === $full && $n['petals'] === intdiv($full, 2) && $r['step'] === 'build' && $coins() === $c0 - $n['petals'], $say($r));
ok('...and nobody else’s', $price($sa[2]) === mend_cost(rw_place_level((int)$sa[2]['id'])) && mend_pair(mend_place($sa[4]))['slug'] === $sa[5]['slug'] && mend_pair(mend_place($sa[6])) === null);
rw_app_end();
