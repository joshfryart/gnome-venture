<?php
// 2.9.89 delve redo, the parts left out: delve moods (glowcaps, rails, the prowler), delve-only loot, authored floors for all 14 delves.
// php tests/delve_moods.php GAME_DIR   (an installed game, player "sprout"; walk.sh installs one; ci_suites.sh stores delve_v2 = 0, this test switches it on)
$game = $argv[1];
$_SERVER['SCRIPT_NAME'] = '/adventure.php';
require $game . '/includes/bootstrap.php';
require_once $game . '/includes/adventure.php';
require_once $game . '/includes/landmarks.php';
require_once $game . '/includes/items.php';
$fails = 0;
set_exception_handler(function (Throwable $e) { echo '  EXCEPTION ' . get_class($e) . ': ' . $e->getMessage() . ' @ ' . basename($e->getFile()) . ':' . $e->getLine() . "\n"; exit(1); });
function ok(string $what, bool $cond, string $extra = ''): void { global $fails; echo ($cond ? '  ok   ' : '  FAIL ') . $what . ($cond ? '' : "  $extra") . "\n"; if (!$cond) $fails++; }
$cfg = function (array $kv): void { foreach ($kv as $k => $v) { q('DELETE FROM settings WHERE name = ?', [$k]); if ($v !== null) q('INSERT INTO settings (name, value) VALUES (?, ?)', [$k, (string)$v]); } setting('__reload__'); };
$u = q_one("SELECT * FROM users WHERE username = 'sprout'"); $uid = (int)$u['id'];
$GLOBALS['CURRENT_USER'] = $u;

echo "== authored floors: all 14 delves\n";
$all = dv_floors();
$txt = (string)file_get_contents($game . '/includes/data/delve_floors.txt');
$lint = dv_floors_from_text($txt);
ok('the floors file lints clean', !$lint['problems'], json_encode(array_slice($lint['problems'], 0, 3)));
$slugs = array_keys(DV_HAZARD);
$short = [];
foreach ($slugs as $s) {
    $p = dv_pool($s, null, null, $all);
    $boss = dv_pool($s, null, 'boss', $all);
    $sig = array_filter($p, fn($f) => $f['sig']);
    $kinds = [];
    foreach ($p as $f) foreach ($f['for'] as $k) $kinds[$k] = true;
    if (count($p) < 8 || count($boss) < 1 || !$sig || count(dv_pool($s, 'small', null, $all)) < 4 || array_diff(DV_FOR, array_keys($kinds))) $short[] = $s . ' ' . count($p);
}
ok('every delve has 8+ floors: 4 small, a signature floor, a guardian floor, every node kind', !$short && count($slugs) === 14, implode('; ', $short));
$titles = array_map(fn($f) => $f['slug'] . '|' . $f['title'], $all);
ok('floor titles are unique within a delve and every floor has one', count(array_unique($titles)) === count($titles) && !array_filter($all, fn($f) => $f['title'] === ''));
$shapes = [];
foreach ($all as $k => $f) $shapes[implode('/', array_map(fn($r) => preg_replace('/[0-9KDWTCBMFG=Rr,]/', '.', $r), $f['rows']))][] = $k;
ok('no two floors share a layout', !array_filter($shapes, fn($v) => count($v) > 1), json_encode(array_values(array_filter($shapes, fn($v) => count($v) > 1))));
$moodFloors = [];
foreach ($slugs as $s) { $m = dv_mood($s); if (!isset(DV_MOOD_CHARS[$m])) continue; foreach (dv_pool($s, null, null, $all) as $f) if (strpbrk(implode('', $f['rows']), DV_MOOD_CHARS[$m]) !== false) $moodFloors[$s] = ($moodFloors[$s] ?? 0) + 1; }
$missing = array_filter($slugs, fn($s) => isset(DV_MOOD_CHARS[dv_mood($s)]) && ($moodFloors[$s] ?? 0) < 2);
ok('every grotto, mine and prowler delve shows its mood on 2+ authored floors', !$missing, implode(', ', $missing));
ok('every delve has a mood and a mood line', !array_diff($slugs, array_keys(DV_MOOD)) && !array_diff($slugs, array_keys(DV_MOOD_LINE)) && !array_diff(array_unique(array_values(DV_MOOD)), array_keys(DV_MOOD_INFO)));

echo "== the lint knows the moods\n";
$floor = function (string $slug, array $rows, string $tier = 'small', array $for = ['fight']): array {
    $f = ['key' => $slug . '/x', 'slug' => $slug, 'name' => 'x', 'tier' => $tier, 'rule' => 'A test.', 'sig' => false, 'for' => $for, 'title' => 'X', 'rows' => $rows];
    $f['map'] = tm_parse($rows);
    return dv_floor_lint($f);
};
$has = fn(array $b, string $n) => (bool)array_filter($b, fn($x) => strpos($x, $n) !== false);
$base = ['#########', '#S......#', '#.......#', '#.......#', '#.......#', '#.......#', '#.......#', '#......E#', '#########'];
$with = function (array $rows, int $y, string $row) { $rows[$y] = $row; return $rows; };
ok('a plain floor is fine', $floor('jaguar-root-caves', $base) === []);
ok('glowcaps in a grotto delve are fine', $floor('jaguar-root-caves', $with($base, 4, '#..G....#')) === []);
ok('glowcaps outside a grotto delve are caught', $has($floor('beaverdam-tunnels', $with($base, 4, '#..G....#')), 'glowcaps'));
ok('rails outside a mine delve are caught', $has($floor('firefly-caves', $with($base, 4, '#.====..#')), 'rails'));
ok('a prowler beat in a prowler delve is fine', $floor('mangrove-root-maze', $with($base, 5, '#..Rrrr.#')) === []);
ok('a prowler outside a prowler delve is caught', $has($floor('salt-mine-galleries', $with($base, 5, '#..Rrrr.#')), 'prowler'));
ok('r tiles without an R are caught', $has($floor('mangrove-root-maze', $with($base, 5, '#..rrrr.#')), 'without an R'));
ok('R in the middle of a line is caught', $has($floor('mangrove-root-maze', $with($base, 5, '#..rRrr.#')), 'end of its beat'));
ok('a forked beat is caught', $has($floor('mangrove-root-maze', $with($with($base, 5, '#..Rrrr.#'), 6, '#....r..#')), 'forks'));
ok('a beat next to the way in is caught', $has($floor('mangrove-root-maze', $with($base, 2, '#.Rrr...#')), 'too close'));
ok('a beat of 2 tiles is caught', $has($floor('mangrove-root-maze', $with($base, 5, '#..Rr...#')), 'shorter'));

echo "== mood rules (pure)\n";
$m = tm_parse(['#######', '#S.===#', '#.....#', '#.....#', '#..G..#', '#.W...#', '#######']);
ok('rail to rail costs no torch, onto a rail from the ground costs 1', dv_step_cost_at($m, 3, 1, 4, 1) === 0 && dv_step_cost_at($m, 2, 1, 3, 1) === 1);
ok('a step next to a glowcap costs no torch, two away costs 1, hazard still 2', dv_step_cost_at($m, 1, 3, 2, 3) === 0 && dv_step_cost_at($m, 1, 1, 1, 2) === 1 && dv_step_cost_at($m, 1, 5, 2, 5) === DV_HAZARD_COST);
ok('moods off: every plain step costs 1', dv_step_cost_at($m, 3, 1, 4, 1, false) === 1 && dv_step_cost_at($m, 1, 3, 2, 3, false) === 1);
$line = dv_roamer_chain(tm_parse(['#######', '#S....#', '#.....#', '#.....#', '#.Rrr.#', '#######']));
ok('a line beat walks there and back', !isset($line['bad']) && !$line['loop'] && array_map(fn($k) => dv_roamer_at($line, $k)[0], range(0, 5)) === [2, 3, 4, 3, 2, 3], json_encode($line));
$loop = dv_roamer_chain(tm_parse(['#######', '#S....#', '#.....#', '#..Rr.#', '#..rr.#', '#######']));
ok('a loop beat goes round and round', !isset($loop['bad']) && $loop['loop'] && dv_roamer_at($loop, 4) === dv_roamer_at($loop, 0) && dv_roamer_at($loop, 1) !== dv_roamer_at($loop, 0), json_encode($loop));

echo "== generated floors get their delve's mood\n";
$cfg(['delve_v2' => '1', 'dv_moods' => null, 'dv_enc_chance' => '0']);
$gm = fn(string $slug, string $kind = 'fight', string $tier = 'standard', string $seed = 'moodtest') => dv2_floor_map(['k' => 'g', 'gs' => $seed, 'ti' => $tier, 'kd' => $kind, 'sl' => $slug]);
$cnt = fn(array $map, string $ch) => count(dv_find_all($map, $ch));
$okG = $okR = $okP = 0; $badP = [];
for ($i = 0; $i < 20; $i++) {
    if ($cnt($gm('jaguar-root-caves', 'fight', 'standard', "g$i"), 'G') === 4) $okG++;
    if ($cnt($gm('snowleopard-ledges', 'fight', 'standard', "r$i"), '=') >= 4) $okR++;
    $pm = $gm('the-canopy-bridges', 'mystery', 'standard', "p$i");
    $ch = dv_roamer_chain($pm);
    if ($ch && !isset($ch['bad'])) $okP++; else $badP[] = json_encode($ch);
    $f = ['key' => 'the-canopy-bridges/g', 'slug' => 'the-canopy-bridges', 'name' => 'g', 'tier' => 'standard', 'rule' => 'x', 'sig' => false, 'for' => ['mystery'], 'title' => '', 'rows' => $pm['t'], 'map' => $pm];
    if ($ch && ($b = array_filter(dv_floor_lint($f), fn($x) => strpos($x, 'prowler') !== false))) $badP[] = implode(';', $b);
}
ok('grotto: 4 glowcaps on a generated standard floor (20 seeds)', $okG === 20, "$okG");
ok('mine: rails on a generated floor (most seeds)', $okR >= 15, "$okR");
ok('roamer: a valid beat away from the way in (most seeds)', $okP >= 15 && !array_filter($badP, fn($x) => strpos($x, 'prowler') !== false), "$okP " . implode(' ', array_slice($badP, 0, 2)));
ok('no prowler on the guardian floor', dv_roamer_chain($gm('the-canopy-bridges', 'boss', 'standard', 'b1')) === null);
ok('the same seed dresses the same', $gm('jaguar-root-caves') === $gm('jaguar-root-caves'));
ok('the objects of a generated floor are kept', $cnt($gm('jaguar-root-caves', 'fight'), 'E') === 1 && $cnt($gm('jaguar-root-caves', 'fight'), 'F') === 2);
$cfg(['dv_moods' => '0']);
ok('moods off: generated floors are not dressed', $cnt($gm('jaguar-root-caves'), 'G') === 0);
$cfg(['dv_moods' => null]);

echo "== playing the moods on authored floors (the real dv2_walk)\n";
$lmOf = fn(string $name) => q_one("SELECT * FROM landmarks WHERE kind = 'delve' AND name = ?", [$name]);
$exp = fn() => q_one('SELECT * FROM expeditions WHERE user_id = ? ORDER BY id DESC LIMIT 1', [$uid]);
$start = function (string $name) use ($uid, $lmOf, $exp): ?array {
    $lm = $lmOf($name);
    if (!$lm) return null;
    q("UPDATE expeditions SET status = 'done' WHERE user_id = ? AND status = 'active'", [$uid]);
    q('DELETE FROM walk_scene WHERE user_id = ?', [$uid]);
    q('DELETE FROM landmark_uses WHERE user_id = ?', [$uid]);
    q('UPDATE users SET location_id = ?, energy = 500, level = 30, stat_grit = 26, stat_hardiness = 26, stat_nimble = 22, tour_step = 0, onboarded = 1 WHERE id = ?', [(int)$lm['location_id'], $uid]);
    try { q('UPDATE users SET hp = NULL WHERE id = ?', [$uid]); } catch (Throwable $e) {}
    $u = q_one('SELECT * FROM users WHERE id = ?', [$uid]); $GLOBALS['CURRENT_USER'] = $u;
    [$ok, $msg] = delve_start($u, (int)$lm['id']);
    if (!$ok) { echo "  (could not start $name: $msg)\n"; return null; }
    return $exp();
};
$put = function (array $e, string $key, int $torch = 30): array {
    $sc = dv2_scene($e);
    $f = dv_floors()[$key];
    $sc['st']['f'] = ['k' => $key, 'ti' => $f['tier'], 'kd' => $f['for'][0], 'n' => '0.0', 't' => $torch, 'got' => [], 'key' => 0];
    $sc['map'] = $f['map'];
    [$sc['x'], $sc['y']] = $sc['map']['entry'];
    $sc['seen'] = str_repeat('f', (int)ceil($sc['map']['w'] * $sc['map']['h'] / 4));
    return $sc;
};
$uu = fn() => q_one('SELECT * FROM users WHERE id = ?', [$uid]);

if ($e = $start('Jaguar Root Caves')) {
    ok('a v2 delve started (the redo on)', (bool)dv2_scene($e));
    $sc = $put($e, 'jaguar-root-caves/root_hollow');   // S 1,1; glowcap 2,2
    [$ok] = dv2_walk($uu(), $e, $sc, 2, 1);
    ok('glowcaps: a step lit by a glowcap burns no torch', $ok && (int)$sc['st']['f']['t'] === 30, (string)$sc['st']['f']['t']);
    [$ok] = dv2_walk($uu(), $e, $sc, 2, 4);   // 2,2 G and 2,3 lit, 2,4 not
    ok('glowcaps: the unlit step costs 1', $ok && (int)$sc['st']['f']['t'] === 29, (string)$sc['st']['f']['t']);
    $sc = $put($e, 'jaguar-root-caves/root_hollow');
    $sc['seen'] = tm_seen_new($sc['map']['w'], $sc['map']['h']);
    tm_reveal($sc['seen'], $sc['map']['w'], $sc['map']['h'], 6, 5, 0);   // the glowcap at 6,5 is seen, nothing around it
    dv2_glow_reveal($sc);
    ok('glowcaps: a seen glowcap lights the 8 tiles around it', tm_seen_get($sc['seen'], 9, 9, 7, 6) && tm_seen_get($sc['seen'], 9, 9, 5, 4) && !tm_seen_get($sc['seen'], 9, 9, 3, 5));
    $sc = $put($e, 'jaguar-root-caves/root_hollow');
    $html = dv2_floor_html($uu(), $e, $sc, false);
    ok('glowcaps: drawn on the floor, named on the tile and in the legend', substr_count($html, 'class="tmmark') >= 1 && strpos($html, 'Glowcaps: no torch') !== false && strpos($html, '🍄 Glowcaps (no torch') !== false);
    ok('the party strip shows the mood chip with its rule', strpos(dv2_party_html($uu(), $e, $sc), 'dv2mood') !== false && strpos(dv2_party_html($uu(), $e, $sc), 'Glowcaps') !== false);
    $cfg(['dv_moods' => '0']);
    $sc = $put($e, 'jaguar-root-caves/root_hollow');
    dv2_walk($uu(), $e, $sc, 2, 1);
    ok('moods off: the same step costs 1 and nothing is drawn', (int)$sc['st']['f']['t'] === 29 && strpos(dv2_floor_html($uu(), $e, $sc, false), 'class="tmmark"') === false);
    $cfg(['dv_moods' => null]);
} else ok('Jaguar Root Caves exists in this world', false);

if ($e = $start('Snowleopard Ledges')) {
    $sc = $put($e, 'snowleopard-ledges/ice_ledge');   // S 1,1; rails 1..5 on row 3
    $sc['x'] = 1; $sc['y'] = 3;
    [$ok, $msg] = dv2_walk($uu(), $e, $sc, 5, 3);
    ok('rails: a ride along the rail burns no torch', $ok && (int)$sc['st']['f']['t'] === 30 && strpos($msg, 'ride the cart') !== false, $sc['st']['f']['t'] . ' ' . $msg);
    [$ok] = dv2_walk($uu(), $e, $sc, 5, 4);
    [$ok2] = dv2_walk($uu(), $e, $sc, 5, 3);
    ok('rails: off the rail and back onto it cost 1 each', $ok && $ok2 && (int)$sc['st']['f']['t'] === 28, (string)$sc['st']['f']['t']);
    $html = dv2_floor_html($uu(), $e, $sc, false);
    ok('rails: drawn and in the legend', strpos($html, '🛤️') !== false && strpos($html, 'Rails (free rail to rail)') !== false);
    $cfg(['dv_enc_steps' => 1, 'dv_enc_chance' => 100, 'dv_enc_cap' => 5]);
    $sc = $put($e, 'snowleopard-ledges/ice_ledge');
    $sc['x'] = 1; $sc['y'] = 3;
    dv2_walk($uu(), $e, $sc, 5, 3);
    ok('rails: no wandering creature jumps out during a ride', !$e['encounter'] && $sc['x'] === 5);
    $e['encounter'] = null;
    $cfg(['dv_enc_steps' => null, 'dv_enc_chance' => '0', 'dv_enc_cap' => null]);
} else ok('Snowleopard Ledges exists in this world', false);

if ($e = $start('Mangrove Root Maze')) {
    $sc = $put($e, 'mangrove-root-maze/root_tangle');   // S 1,1; beat R 2,5 .. r 5,5 (there and back); E 7,7
    ok('prowler: the beat is read from the floor', dv2_roamer_pos($sc) === [2, 5]);
    $html = dv2_floor_html($uu(), $e, $sc, false);
    ok('prowler: drawn as a token with its beat, named, and in the legend', strpos($html, 'The prowler: keep away') !== false && strpos($html, '🐾 Prowler') !== false && strpos($html, 'The prowler’s beat') !== false);
    ok('prowler: the floor note says it', strpos(dv2_mood_note($sc), 'Hurricane Crab') !== false);
    [$ok, $msg] = dv2_walk($uu(), $e, $sc, 3, 6);   // down the west side and across its beat: it walks east and back and meets you at 2,5
    $enc = json_decode((string)$e['encounter'], true);
    ok('prowler: walking next to it ends the walk in a fight a level above the stage', $ok && ($enc['type'] ?? '') === 'creature' && (int)$e['level'] === dv2_level($sc, $e) + 1 && [$sc['x'], $sc['y']] === [2, 5] && strpos($msg, 'prowler') !== false, json_encode([$sc['x'], $sc['y'], $enc['type'] ?? null, $msg]));
    ok('prowler: after it caught you it is gone from this floor', !empty($sc['st']['f']['rg']) && dv2_roamer_pos($sc) === null);
    $e['encounter'] = null;
    $sc = $put($e, 'mangrove-root-maze/root_tangle');
    [$ok] = dv2_walk($uu(), $e, $sc, 3, 1);   // two steps along the top, far from it
    ok('prowler: it takes one step for each of yours', $ok && (int)$sc['st']['f']['rk'] === 2 && dv2_roamer_pos($sc) === [4, 5], json_encode([$sc['st']['f']['rk'] ?? null, dv2_roamer_pos($sc)]));
    echo "== delve-only loot\n";
    $cfg(['dv_loot_pct' => '100']);
    $item = DV_LOOT['mangrove-root-maze'][0];
    $have = fn() => (int)q_val('SELECT COALESCE(SUM(ui.qty), 0) FROM user_items ui JOIN items i ON i.id = ui.item_id WHERE ui.user_id = ? AND i.slug = ?', [$uid, $item]);
    $h0 = $have();
    $sc = $put($e, 'mangrove-root-maze/root_tangle');
    [$ex, $ey] = dv_find_all($sc['map'], 'E')[0];
    dv2_touch($uu(), $e, $sc, 'E', $ex, $ey);
    ok('slipping past the prowler: a find, and the keepsake (chance 100)', $have() === $h0 + 1 && strpos((string)$e['log'], 'slipped past the prowler') !== false && strpos((string)$e['log'], 'Only found here: Mangrove Pearl') !== false);
    $sc = $put($e, 'mangrove-root-maze/root_tangle');
    $sc['st']['f']['rg'] = 1;
    dv2_touch($uu(), $e, $sc, 'E', $ex, $ey);
    ok('caught on the way: no sneak bonus', $have() === $h0 + 1);
    $it = q_one('SELECT * FROM items WHERE slug = ?', [$item]);
    ok('the keepsake is a tradable misc item with its emoji, shown as its drawn picture once there', $it && $it['category'] === 'misc' && (int)$it['tradable'] === 1 && item_emoji($it) === '🦪' && (item_icon($it) === '🦪' || str_contains(item_icon($it), 'items/dvl-mangrove-pearl.png')), json_encode($it));
    $cfg(['dv_loot_pct' => '0']);
    $sc = $put($e, 'mangrove-root-maze/root_maze');   // a signature floor with a chest
    [$cx, $cy] = dv_find_all($sc['map'], 'C')[0];
    dv2_touch($uu(), $e, $sc, 'C', $cx, $cy);
    ok('chance 0: a signature chest gives no keepsake', $have() === $h0 + 1);
    $cfg(['dv_loot_pct' => '100']);
    $sc = $put($e, 'mangrove-root-maze/root_maze');
    dv2_touch($uu(), $e, $sc, 'C', $cx, $cy);
    ok('a signature floor chest may hold it (chance 100)', $have() === $h0 + 2);
    $sc = $put($e, 'mangrove-root-maze/mud_flats');   // not a signature floor
    [$cx, $cy] = dv_find_all($sc['map'], 'C')[0];
    dv2_touch($uu(), $e, $sc, 'C', $cx, $cy);
    ok('an ordinary chest never does', $have() === $h0 + 2);
    echo "== the guardian's chest: the keepsake on the first clear\n";
    $cfg(['dv_loot_pct' => '0']);
    $lm = $lmOf('Mangrove Root Maze');
    q('DELETE FROM landmark_clears WHERE user_id = ? AND landmark_id = ?', [$uid, (int)$lm['id']]);
    $sc = $put($e, 'mangrove-root-maze/hurricane_hold');
    $sc['st']['f']['kd'] = 'boss';
    [$bx, $by] = dv_find_all($sc['map'], 'B')[0];
    $sc['st']['f']['got'][] = $bx . ',' . $by;
    $e['depth'] = (int)$e['steps_total'];
    [$cx, $cy] = dv_find_all($sc['map'], 'C')[0];
    dv2_touch($uu(), $e, $sc, 'C', $cx, $cy);
    ok('first clear: the guardian chest always holds it (even at chance 0)', $have() === $h0 + 3 && $e['status'] === 'done' && strpos((string)$e['log'], 'Only found here') !== false, $e['status'] . ' ' . $have());
    save_exp($e);
} else ok('Mangrove Root Maze exists in this world', false);

if ($e = $start('Mangrove Root Maze')) {
    $sc = $put($e, 'mangrove-root-maze/hurricane_hold');
    $sc['st']['f']['kd'] = 'boss';
    [$bx, $by] = dv_find_all($sc['map'], 'B')[0];
    $sc['st']['f']['got'][] = $bx . ',' . $by;
    $e['depth'] = (int)$e['steps_total'];
    $n0 = (int)q_val('SELECT COALESCE(SUM(ui.qty), 0) FROM user_items ui JOIN items i ON i.id = ui.item_id WHERE ui.user_id = ? AND i.slug LIKE ?', [$uid, 'dvl-%']);
    [$cx, $cy] = dv_find_all($sc['map'], 'C')[0];
    dv2_touch($uu(), $e, $sc, 'C', $cx, $cy);
    ok('a later clear at chance 0: no keepsake', $e['status'] === 'done' && (int)q_val('SELECT COALESCE(SUM(ui.qty), 0) FROM user_items ui JOIN items i ON i.id = ui.item_id WHERE ui.user_id = ? AND i.slug LIKE ?', [$uid, 'dvl-%']) === $n0);
    save_exp($e);
}
$cfg(['dv_loot_pct' => null]);
ok('every delve (and World v2’s Hollow Peak) has one keepsake with its own slug and emoji', !array_diff($slugs, array_keys(DV_LOOT)) && count(array_unique(array_column(DV_LOOT, 0))) === count(DV_LOOT) && !array_filter(DV_LOOT, fn($l) => !str_starts_with($l[0], 'dvl-') || $l[2] === ''));

echo "== the old delve (delve_v2 = 0) is untouched\n";
$cfg(['delve_v2' => '0']);
if ($e = $start('Mangrove Root Maze')) {
    ok('started the old way (5 rooms, no v2 scene)', (int)$e['steps_total'] === DELVE_ROOMS && !dv2_scene($e));
    $n0 = (int)q_val('SELECT COALESCE(SUM(ui.qty), 0) FROM user_items ui JOIN items i ON i.id = ui.item_id WHERE ui.user_id = ? AND i.slug LIKE ?', [$uid, 'dvl-%']);
    $cfg(['dv_loot_pct' => '100']);
    $q = $uu();
    for ($i = 0; $i < 40 && $e['status'] === 'active'; $i++) {
        if ($e['encounter']) { $e['encounter'] = null; save_exp($e); }
        elseif ((int)$e['depth'] >= DELVE_ROOMS) { delve_chest($q, $e); save_exp($e); }
        else { delve_next($q, $e); save_exp($e); }
        $e = $exp();
    }
    ok('it plays its five rooms and the chest to the end', $e['status'] === 'done' && str_contains((string)$e['log'], 'Delve cleared'), $e['status']);
    ok('the old chest never gives a delve-only keepsake', (int)q_val('SELECT COALESCE(SUM(ui.qty), 0) FROM user_items ui JOIN items i ON i.id = ui.item_id WHERE ui.user_id = ? AND i.slug LIKE ?', [$uid, 'dvl-%']) === $n0);
}
$cfg(['delve_v2' => '0', 'dv_loot_pct' => null, 'dv_enc_chance' => null]);
q("UPDATE expeditions SET status = 'done' WHERE user_id = ? AND status = 'active'", [$uid]); q('DELETE FROM walk_scene WHERE user_id = ?', [$uid]); q('DELETE FROM landmark_uses WHERE user_id = ?', [$uid]);
echo $fails ? "$fails FAILED\n" : "ok\n";
exit($fails ? 1 : 0);
