<?php
// The Maplewold from a fresh save to its first lamp by what the buttons really do: php tests/maplewold5.php
// The gnome walks by the map's own plan, sleeps when the day's work is done, wins its fights and solves its barrel. Goods and Petals are given; no step is.
declare(strict_types=1);
require __DIR__ . '/rw_app.php';
$uid = rw_app();
mend_load();
foreach (['roads', 'closed_roads', 'destination', 'here_view', 'mend_view', 'mend_now', 'journey_story', 'adventure', 'pfight_game'] as $f) require_once APP_ROOT . "/includes/$f.php";
$me = fn(): array => rw_app_user($uid);
$locs = mend_places_of('NA');
$lh = q_one('SELECT * FROM locations WHERE name = ?', [R5_GREAT['NA']]);
$give = function (string $slug, int $n) use ($uid): void {
    $real = ['built' => 'building-stone', 'fine' => 'pine-resin', 'rare' => 'morel', 'deco' => (string)q_val("SELECT slug FROM items WHERE category = 'decor' LIMIT 1")][$slug] ?? $slug;
    if (in_array($slug, ['meal', 'supper'], true)) $real = (string)q_val("SELECT i.slug FROM items i JOIN recipes r ON r.output_item_id = i.id WHERE i.category = 'food' AND r.category = 'cooking' AND r.tier = 'meal' LIMIT 1");
    give_item($uid, item_id_by_slug($real), $n);
};
$bad = ['road' => [], 'line' => [], 'sheet' => [], 'moment' => [], 'story' => [], 'refused' => []];
$walks = 0; $days = 0; $gave = 0; $log = [];
/** The map's plan as a page of its own would make it (roads are remembered for one request): [closed mark or null] , or null when there is no way. */
file_put_contents($plan1 = APP_ROOT . '/data/plan1.php', '<?php error_reporting(0); session_save_path(sys_get_temp_dir()); session_start(); $_SERVER["SCRIPT_NAME"] = "/index.php"; $_SERVER["REMOTE_ADDR"] = "127.0.0.1";
    require ' . var_export(APP_ROOT . '/includes/bootstrap.php', true) . '; while (ob_get_level()) ob_end_clean(); rw_load_modules(); foreach (["roads", "closed_roads", "destination"] as $f) require_once APP_ROOT . "/includes/$f.php";
    $u = $GLOBALS["CURRENT_USER"] = q_one("SELECT * FROM users WHERE id = ?", [(int)$argv[1]]); $p = dest_plan($u, (int)$argv[2]); session_destroy();
    echo "\nPLAN", json_encode($p && $p["stops"] ? [$p["closed_at"] === null ? null : $p["stops"][$p["closed_at"]]["closed"]] : null);');
$plan = function (int $to) use ($uid, $plan1): ?array {
    $o = (string)shell_exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg($plan1) . " $uid $to 2>/dev/null");
    if (!str_contains($o, 'PLAN')) { ok('the plan page runs', false, substr($o, 0, 300)); exit(1); }
    return json_decode(explode('PLAN', $o)[1], true);
};
/** Walk there as the map would: every road of the plan has to be open. */
$walk = function (array $to) use ($uid, $me, $plan, &$bad, &$walks): void {
    $u = $me();
    if ((int)$u['location_id'] === (int)$to['id']) return;
    $way = $plan((int)$to['id']);
    if (!$way || $way[0]) $bad['road'][] = player_node($u)['name'] . ' > ' . $to['name'] . ': ' . ($way ? $way[0]['short'] : 'no way');
    q('UPDATE users SET location = ?, location_id = ? WHERE id = ?', [$to['region'], $to['id'], $uid]); $walks++;
    if ($to['kind'] === 'village') unlock_entries($uid, 'village:' . $to['slug']);
};
/** Is the way there shut for want of a tool? Once Acornby is built Twigg sells it: then it is bought. */
$shut = function (array $to) use ($uid, $me, $plan, &$gave, &$tools): bool {
    $way = (int)$me()['location_id'] === (int)$to['id'] ? null : $plan((int)$to['id']);
    if (!$way || ($way[0]['kind'] ?? '') !== 'tool') return !$way && (int)$me()['location_id'] !== (int)$to['id'];   // no way yet: not on the map
    $a = q_one("SELECT * FROM locations WHERE slug = 'v-na-2-1'");
    if (!in_array('build', mend_done($uid, $a, mend_place($a)), true)) return true;
    $id = (int)q_val("SELECT i.id FROM items i JOIN shop_stock k ON k.item_id = i.id JOIN shops s ON s.id = k.shop_id WHERE i.slug = 'miner-s-lantern' AND s.slug = 'twigg-s-seed-emporium'");
    if (!$id) return true;
    give_item($uid, $id, 1); $gave += 360; $tools++; closed_roads_flush();
    return false;
};
$tools = 0;
$sleep = function () use ($uid, &$days): void { q('UPDATE users SET game_day = game_day + 1, game_minute = 360, energy = 60 WHERE id = ?', [$uid]); $days++; closed_roads_flush(); };
/** The fight or barrel of a step, won; then the page after it settles the step. */
$win = function () use ($uid, $me): ?array {
    if ($exp = active_expedition($uid)) {
        $c = encounter_creature(json_decode((string)$exp['encounter'], true));
        win_fight($me(), $exp, $c, false); $exp['encounter'] = null; save_exp($exp);
    } else db_insert('puzzle_runs', ['user_id' => $uid, 'game' => 'barrel', 'status' => 'done'] + mw_run_row());
    return mend_try_settle($uid);
};
function mw_run_row(): array
{
    $row = [];
    foreach (q('PRAGMA table_info(puzzle_runs)')->fetchAll() as $c) if ((int)$c['notnull'] && $c['dflt_value'] === null && !(int)$c['pk'] && !in_array($c['name'], ['user_id', 'game', 'status'], true)) $row[$c['name']] = str_contains($c['name'], '_at') ? now() : (preg_match('/INT/i', $c['type']) ? 1 : '{}');
    return $row;
}
$plainText = fn(string $h): string => trim((string)preg_replace('/\s+/', ' ', html_entity_decode(strip_tags((string)preg_replace('/<svg.*?<\/svg>/s', ' ', $h)), ENT_QUOTES)));
/** The sheet and the page of a place as they are now: nothing empty, no tag left over, one main button. */
$look = function (array $l) use ($uid, $me, $plainText, &$bad): void {
    $h = mend_sheet_html($me(), $l); $t = $plainText($h); $at = $l['name'] . ' ' . count(mend_done($uid, $l, mend_place($l)));
    if (preg_match('/[{}]|undefined|Array|look in the shops/', $t, $x)) $bad['sheet'][] = "$at: $x[0]";
    foreach (explode('<section', $h) as $i => $sec) if ($i && !str_contains($sec, 'class="mbtn')) $bad['sheet'][] = "$at: no button";
    if (!str_contains($h, 'class="mbtn')) $bad['sheet'][] = "$at: nothing to press";
};
/** What a finished step says: its door, find and unlocks are all in the moment. */
$moment = function (array $l, array $r) use ($uid, $me, $plainText, &$bad): void {
    $p = mend_place($l); $at = $l['name'] . ' ' . $r['step'];
    $j = mend_change($me(), $l, $p, $r, '<svg></svg>', 0);
    $t = $plainText($j['html'] . ' ' . $j['door']);
    if ($r['step'] === 'home' && ($r['door'] !== mend_home($l)['door'] || !str_contains($t, (string)$r['door']))) $bad['moment'][] = "$at: no words at the door";
    if ($r['step'] === 'clear' && $p['kind'] === 'village' && (!$r['find'] || !str_contains($t, (string)$r['find']['line']))) $bad['moment'][] = "$at: no find";
    foreach ($r['unlocks'] as $x) if (trim((string)$x[2]) === '' || !str_contains($t, trim((string)preg_replace('/\s+/', ' ', (string)$x[2])))) $bad['moment'][] = "$at: unlock " . json_encode($x);
    if ($r['xp'] < 1 || preg_match('/[{}]|undefined/', $t . $j['title'])) $bad['moment'][] = "$at: " . $t;
    if (preg_match('/hollow fork|—|!!/iu', $t)) $bad['moment'][] = "$at: words: $t";
};
/** The Story page now: it opens, has one big button, and its ticks are the truth. */
$story = function (string $when) use ($uid, $me, $plainText, &$bad): void {
    $_GET = ['ch' => 'Journey'];
    ob_start(); journey_story($me()); $h = (string)ob_get_clean();
    if (substr_count($h, 'b5 go') !== 1) $bad['story'][] = "$when: " . substr_count($h, 'b5 go') . ' big buttons';
    $ch = journey_current($me());
    if (!$ch) return;
    $prog = [mend_region_pct($uid, 'NA'), count(array_filter(mend_places_of('NA'), fn($l) => in_array('build', mend_done($uid, $l, mend_place($l)), true))), mend_lamp_lit($uid, 'NA')];
    foreach (journey_v2_status($me(), $ch)['tasks'] as [$t, , , $done]) {
        if ($t['kind'] !== 'mend') continue;
        $sp = journey_v2_spec((string)$t['spec']);
        $is = isset($sp['pct']) ? $prog[0] >= (int)$sp['pct'] : (isset($sp['built']) ? $prog[1] >= (int)$sp['built'] : (isset($sp['great']) ? $prog[2] : null));
        if ($is !== null && $is !== (bool)$done) $bad['story'][] = "$when: " . $t['label'] . ' says ' . json_encode($done);
    }
};

echo "== first look\n";
foreach ($locs as $l) $look($l);
$look($lh); $story('start'); $order = [];
$now = mend_now_html($me());
ok('Mending now: the place under your feet first, then the other six and the Lighthouse', str_contains($now, 'You are here') && substr_count($now, 'mnow-row') === 6 && str_contains($now, R5_GREAT['NA']));
$gone = array_filter(['Beaver Foreman'], fn($n) => !str_contains(mend_needs_html([['birch-log', 3, 0, mend_where('birch-log')]], $uid), $n));
ok('a birch log has its forest and its beaver', !$gone, mend_needs_html([['birch-log', 3, 0, mend_where('birch-log')]], $uid));
$cards = journey_prologue_cards();
ok('how it began: 3 cards of at most 30 words', count($cards) === 3 && !array_filter($cards, fn($c) => journey_words($c[2]) > 30), json_encode(array_map(fn($c) => journey_words($c[2]), $cards)));
$long = [];
foreach (journey_chapters() as $c) foreach (['intro', 'outro'] as $k) foreach ([true, false] as $g) if (journey_words($p1 = journey_reader_pages((string)$c[$k], $g)[0]) > 60 || journey_words($p1) < 5) $long[] = $c['slug'] . " $k " . journey_words($p1);
ok('every letter opens with at most 60 words', !$long, implode(', ', $long));
$_GET = ['ch' => 'Journey', 'l' => 'p']; ob_start(); journey_story($me()); $h = (string)ob_get_clean();
ok('...and the cards lead on to the first letter', substr_count($h, '<section class="lpc') === 3 && str_contains($h, 'l=in'));

echo "== village by village\n";
$todo = $locs; $guard = 0; $order = [];
while ($todo && $guard++ < 200) {
    $moved = false;
    foreach ($todo as $id => $l) {
        $m = mend_state($uid, (int)$l['id']);
        if ($m['finished']) { unset($todo[$id]); $look($l); $moved = true; continue; }
        $s = $m['next']; $key = $s['key'];
        if ($s['block'] && mend_blocks_left($uid) < 1) continue;
        if (!$s['opens'] || implode('', $s['opens']) === '') $bad['line'][] = $l['name'] . " $key: opens nothing";
        if ($shut($l)) continue;
        if ($key === 'home' && $s['ways'] && ($s['kind']['state'] ?? 0) === 0) {   // a game: look about for what they miss instead
            $walk($l); $look($l);
            $r = mend_do($me(), (int)$l['id'], 'search');
            if (!$r['ok']) $bad['refused'][] = $l['name'] . ' search: ' . implode(' ', $r['msgs']);
            $s = mend_state($uid, (int)$l['id'])['steps']['home'];
        }
        $walk($key === 'home' && $s['to'] ? q_one('SELECT * FROM locations WHERE id = ?', [$s['to'][0]]) : $l);
        $look($l);
        foreach ($s['needs'] as [$slug, $n, $have]) if ($have < $n) $give($slug, $n - $have);
        $need = $s['petals'] - (int)$me()['coins'];
        if ($need > 0) { q('UPDATE users SET coins = coins + ? WHERE id = ?', [$need, $uid]); $gave += $need; }
        $look($l);
        $best = 0; foreach ($s['ways'] as $i => $w) if ($w[2] > $s['ways'][$best][2]) $best = $i;
        $r = mend_do($me(), (int)$l['id'], $s['block'] ? 'work' : 'bring', $s['block'] ? $best : (['stock' => 3, 'home' => 4][$key]));
        if (($r['go'] ?? '') !== '') $r = $win() ?? $r;
        if (!$r['ok'] || $r['step'] !== $key) { $bad['refused'][] = $l['name'] . " $key: " . implode(' ', $r['msgs']); break 2; }
        $moment($l, $r); $look($l); $story($l['name'] . ' ' . $key);
        mend_now_html($me());
        $order[] = $l['name'] . ' ' . $key; $moved = true;
    }
    if (!$moved) $sleep();
}
ok('all 26 steps done by their own buttons', count($order) === 26 && mend_region_pct($uid, 'NA') === 100, count($order) . ' steps, ' . mend_region_pct($uid, 'NA') . '%');
ok('no step refused', !$bad['refused'], implode(' | ', $bad['refused']));
ok('every walk had an open road', !$bad['road'], implode(' | ', array_unique($bad['road'])));
ok('every step said what it opens', !$bad['line'], implode(' | ', $bad['line']));

echo "== the Lighthouse\n";
$walk($lh); $guard = 0; $stages = [];
while (!mend_lamp_lit($uid, 'NA') && $guard++ < 60) {
    $m = mend_state($uid, (int)$lh['id']); $s = $m['next'];
    if (!$s) { $bad['refused'][] = 'Lighthouse: ' . $m['why']; break; }
    $look($lh);
    [$in, $price] = $s['jar']; [$did, $of] = $s['blocks'];
    if ($of && $did < $of) {
        if (mend_blocks_left($uid) < 1) { $sleep(); continue; }
        $r = mend_do($me(), (int)$lh['id'], 'work');
    } elseif ($in < $price) {
        q('UPDATE users SET coins = coins + ? WHERE id = ?', [$price - $in, $uid]); $gave += $price - $in;
        $r = mend_do($me(), (int)$lh['id'], 'jar', $price - $in);
    } else {
        foreach ($s['needs'] as [$slug, $n, $have]) if ($have < $n) $give($slug, $n - $have);
        $r = mend_do($me(), (int)$lh['id'], 'bring');
    }
    if (!$r['ok']) { $bad['refused'][] = 'Lighthouse stage ' . $s['stage'] . ': ' . implode(' ', $r['msgs']); break; }
    if ($r['step'] !== '') { $moment($lh, $r); $stages[] = $s['stage']; $story('stage ' . $s['stage']); }
}
ok('four stages and the lamp is lit', $stages === [1, 2, 3, 4] && mend_lamp_lit($uid, 'NA'), json_encode($stages) . ' ' . implode(' | ', $bad['refused']));
$look($lh);
ok('the road to the next region is open', mend_region_open($uid, 'NWE'));
ok('every sheet had words and a button', !$bad['sheet'], implode(' | ', array_unique($bad['sheet'])));
ok('every door line, find and unlock was on show', !$bad['moment'], implode(' | ', $bad['moment']));

echo "== the story beside it\n";
$market = q_one("SELECT * FROM locations WHERE slug = 'market-na'");
foreach (['maplewold-1-first-lamp', 'maplewold-2-halfway-home', 'maplewold-3-lost-lantern'] as $slug) {
    $c = journey_current($me());
    if (($c['slug'] ?? '') !== $slug) { $bad['story'][] = "$slug is not the open chapter: " . ($c['slug'] ?? 'none'); break; }
    foreach (journey_v2_status($me(), $c)['tasks'] as [$t, , , $done]) {
        if ($done) continue;
        if ($t['kind'] === 'plant') calling_event($uid, 'harvest', 'radish', 6);
        elseif ($t['kind'] === 'defeat') calling_event($uid, 'defeat', (string)journey_v2_spec((string)$t['spec'])['creature']);
        elseif ($t['kind'] === 'deliver') { $walk($market); $give('meal', 1); $r = journey_v2_step_act($me(), (int)$t['id']); if (!$r[0]) $bad['story'][] = $t['label'] . ': ' . $r[1]; }
        $story($slug . ' ' . $t['kind']);
    }
    $r = journey_finish($me(), (int)$c['id']);
    if (!$r[0]) $bad['story'][] = "$slug does not finish: " . $r[1];
    $story("after $slug");
}
ok('three chapters open, tick and close; the page was right at every step', !$bad['story'], implode(' | ', array_unique($bad['story'])));
$half = mend_letters($uid);
ok('the torn letter is whole and on the shelf', ($half[1]['whole'] ?? false) && in_array('half:1:2', array_column(journey_letters($me()), 0), true), json_encode($half));
ok('no ruin and no job row was written by the test, only by the steps', !q_val("SELECT 1 FROM stop_prog WHERE user_id = ? AND k = 'mend:try'", [$uid]));
ok('the one road that asks for a tool: the lantern Acornby’s Build puts on sale', $tools === 1, (string)$tools);
echo "   $walks walks, $days nights, " . number_format($gave) . " Petals had to be given\n   " . implode(', ', $order) . "\n";
rw_app_end();
