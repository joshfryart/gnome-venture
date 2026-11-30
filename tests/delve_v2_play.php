<?php
// 2.9.89 delve redo on by default: helpers for tests/delve_v2_play.js (the browser playthrough) and in-process checks.
//   php tests/delve_v2_play.php GAME CMD [ARG]
//   setup LMID      sprout stands at the delve's entrance, rested, no walk running, today's run not used; delve_v2 at its default (on)
//   state           JSON: the delve (status, depth, stages, hp, location, scene kind) and the v2 scene (floor, torch, x, y)
//   tap             what to tap next (menu ids | quick | "x,y kind" | stuck | none), as tests/delve2.php tap (the whole floor lit first)
//   win             the fight or trap in front of the gnome ends in the gnome's favour (the encounter is cleared; a creature fight: won)
//   ko              the creature in front of the gnome knocks it out (adventure.php knock_out, the real code)
//   check           in-process checks: the default, an old-style delve running at the flip finishes under the old rules, death, leave, energy
$game = $argv[1]; $cmd = $argv[2] ?? 'state';
$_SERVER['SCRIPT_NAME'] = '/adventure.php';
require $game . '/includes/bootstrap.php';
require_once $game . '/includes/adventure.php';
require_once $game . '/includes/landmarks.php';
$u = q_one("SELECT * FROM users WHERE username = 'sprout'"); $uid = (int)$u['id'];
$GLOBALS['CURRENT_USER'] = $u;
$exp = fn() => q_one('SELECT * FROM expeditions WHERE user_id = ? ORDER BY id DESC LIMIT 1', [$uid]);
$fails = 0;
function ok(string $what, bool $cond, string $extra = ''): void { global $fails; echo ($cond ? '  ok   ' : '  FAIL ') . $what . ($cond ? '' : "  $extra") . "\n"; if (!$cond) $fails++; }
$setup = function (int $lmId) use ($uid) {
    $lm = q_one('SELECT * FROM landmarks WHERE id = ?', [$lmId]);
    q("UPDATE expeditions SET status = 'done' WHERE user_id = ? AND status = 'active'", [$uid]);
    q('DELETE FROM walk_scene WHERE user_id = ?', [$uid]);
    q('DELETE FROM landmark_uses WHERE user_id = ?', [$uid]);
    q("DELETE FROM settings WHERE name = 'delve_v2'"); setting('__reload__');
    q('UPDATE users SET location_id = ?, energy = 500, level = 30, stat_grit = 26, stat_hardiness = 26, stat_nimble = 22, tour_step = 0, onboarded = 1 WHERE id = ?', [(int)$lm['location_id'], $uid]);
    try { q('UPDATE users SET hp = NULL WHERE id = ?', [$uid]); } catch (Throwable $e) {}
};
if ($cmd === 'lm') { echo (int)(q_val("SELECT id FROM landmarks WHERE kind = 'delve' AND name = 'Beaverdam Tunnels'") ?: q_val("SELECT id FROM landmarks WHERE kind = 'delve' ORDER BY id LIMIT 1")) . "\n"; exit(0); }
if ($cmd === 'setup') { $setup((int)$argv[3]); echo "ready\n"; exit(0); }
if ($cmd === 'state') {
    $e = $exp(); $sc = $e ? dv2_scene($e) : null;
    echo json_encode(['status' => $e['status'] ?? null, 'id' => (int)($e['id'] ?? 0), 'kind' => $e['kind'] ?? null, 'depth' => (int)($e['depth'] ?? 0), 'steps' => (int)($e['steps_total'] ?? 0), 'hp' => (int)($e['hp'] ?? 0), 'enc' => $e['encounter'] ? json_decode((string)$e['encounter'], true)['type'] : null,
        'loc' => (int)q_val('SELECT location_id FROM users WHERE id = ?', [$uid]), 'from' => (int)($e['from_id'] ?? 0), 'v2' => (bool)$sc, 'floor' => $sc && $sc['map'] ? 1 : 0, 'q' => $sc['st']['q'] ?? null,
        'torch' => $sc && $sc['map'] ? (int)$sc['st']['f']['t'] : null, 'x' => $sc['x'] ?? null, 'y' => $sc['y'] ?? null, 'at' => $sc['st']['at'] ?? null, 'scenes' => (int)q_val('SELECT COUNT(*) FROM walk_scene WHERE user_id = ?', [$uid]),
        'log' => array_slice((array)json_decode((string)($e['log'] ?? '[]'), true), -6)], JSON_UNESCAPED_UNICODE) . "\n";
    exit(0);
}
if ($cmd === 'tap') {
    $e = $exp(); if (!$e || $e['status'] !== 'active') { echo "none\n"; exit(0); }
    passthru('php ' . escapeshellarg(__DIR__ . '/delve2.php') . ' light ' . escapeshellarg($game) . ' ' . (int)$e['id']);
    passthru('php ' . escapeshellarg(__DIR__ . '/delve2.php') . ' tap ' . escapeshellarg($game) . ' ' . (int)$e['id']);
    exit(0);
}
if ($cmd === 'fight') {   // a creature of the delve jumps out (the real dv2_fight), so a knock-out can be tried
    $e = $exp(); $sc = $e ? dv2_scene($e) : null;
    if (!$sc || $e['encounter']) { echo "no\n"; exit(0); }
    dv2_fight($u, $e, dv2_level($sc, $e), '👣 Something was waiting in the dark: '); save_exp($e); echo "fight\n"; exit(0);
}
if ($cmd === 'win' || $cmd === 'ko') {
    $e = $exp(); if (!$e || !$e['encounter']) { echo "no fight\n"; exit(0); }
    $enc = json_decode((string)$e['encounter'], true);
    if ($cmd === 'ko' && $enc['type'] === 'creature') { knock_out($u, $e, encounter_creature($enc)); save_exp($e); echo "ko\n"; exit(0); }
    $e['encounter'] = null; exp_log($e, '✅ (test) The way is clear.'); save_exp($e); echo "won\n"; exit(0);
}
if ($cmd === 'check') {
    $lmId = (int)(q_val("SELECT id FROM landmarks WHERE kind = 'delve' AND name = 'Beaverdam Tunnels'") ?: ($argv[3] ?? 4));
    $lm = landmark_at((int)q_val('SELECT location_id FROM landmarks WHERE id = ?', [$lmId]));
    echo "== the default\n";
    $setup($lmId);
    ok('delve_v2 defaults to 1 and the redo is on', (dm_settings()['delve_v2']['default'] ?? '') === '1' && dv_on());
    echo "== an old-style delve running at the flip finishes under the old rules\n";
    set_setting('delve_v2', '0'); setting('__reload__');
    $u = q_one('SELECT * FROM users WHERE id = ?', [$uid]); $GLOBALS['CURRENT_USER'] = $u;   // standing at the entrance now
    [$sok] = delve_start($u, $lmId); $e = $exp();
    ok('started the old way (5 rooms, no v2 scene)', $sok && (int)$e['steps_total'] === DELVE_ROOMS && !dv2_scene($e));
    q("DELETE FROM settings WHERE name = 'delve_v2'"); setting('__reload__');   // the flip: the new default
    $e = $exp();
    ok('after the flip it is still an old delve (not stranded, not turned into a route)', dv_on() && $e['status'] === 'active' && !dv2_scene($e) && (int)$e['steps_total'] === DELVE_ROOMS);
    for ($i = 0; $i < 40 && $e['status'] === 'active'; $i++) {
        if ($e['encounter']) { $e['encounter'] = null; save_exp($e); }
        elseif ((int)$e['depth'] >= DELVE_ROOMS) { delve_chest($u, $e); save_exp($e); }
        else { delve_next($u, $e); save_exp($e); }
        $e = $exp();
    }
    ok('it plays its five rooms and the chest to the end', $e['status'] === 'done' && (int)$e['depth'] === DELVE_ROOMS && str_contains((string)$e['log'], 'Delve cleared'), $e['status'] . ' ' . $e['depth']);
    ok('its scene row is gone', !q_val('SELECT COUNT(*) FROM walk_scene WHERE exp_id = ?', [(int)$e['id']]));
    echo "== a new delve after the flip is a v2 one\n";
    $setup($lmId); $en0 = (int)q_val('SELECT energy FROM users WHERE id = ?', [$uid]);
    [$sok] = delve_start($q = q_one('SELECT * FROM users WHERE id = ?', [$uid]), $lmId); $e = $exp(); $sc = dv2_scene($e);
    ok('the route menu, 3 or 4 stages, 1 energy to go in', $sok && $sc && !$sc['map'] && in_array((int)$e['steps_total'], [3, 4], true) && $en0 - (int)q_val('SELECT energy FROM users WHERE id = ?', [$uid]) === 1);
    $choices = dv_route_choices($sc['route'], null);
    [$pok] = dv2_pick($q, $e, $sc, $choices[0]); save_exp($e); $e = $exp(); $sc = dv2_scene($e);
    if ($sc && !$sc['map']) { [$qok] = dv2_quick($q, $e, $sc); save_exp($e); $e = $exp(); $sc = dv2_scene($e); $choices = dv_route_choices($sc['route'], $sc['st']['at']); dv2_pick($q, $e, $sc, $choices[0]); save_exp($e); $e = $exp(); $sc = dv2_scene($e); }
    ok('a floor is open', $pok && $sc && $sc['map']);
    $before = [$sc['x'], $sc['y'], $sc['st']['f']['t'], $sc['st']['f']['n']];
    echo "== leaving the page mid-delve and coming back\n";
    $e2 = $exp(); $sc2 = dv2_scene($e2);
    ok('the delve is still active with the same floor, place and torch', $e2['status'] === 'active' && [$sc2['x'], $sc2['y'], $sc2['st']['f']['t'], $sc2['st']['f']['n']] === $before);
    ok('walking the energy: no energy per floor (only the torch)', (int)q_val('SELECT energy FROM users WHERE id = ?', [$uid]) === $en0 - 1);
    echo "== knocked out on a floor\n";
    $c = q_one("SELECT * FROM creatures WHERE active = 1 ORDER BY level LIMIT 1");
    $e['encounter'] = json_encode(['type' => 'creature', 'id' => (int)$c['id'], 'lv' => 0, 'sp' => 100, 'hpp' => 100, 'hp' => (int)$c['hp'], 'max' => (int)$c['hp'], 'bark' => 0, 'poison' => 0, 'used' => false]); save_exp($e); $e = $exp();
    q('UPDATE users SET location_id = 1 WHERE id = ?', [$uid]);   // anywhere: knock_out sends the gnome to the walk's start
    knock_out($q, $e, $c); save_exp($e); $e = $exp();
    ok('the delve ends (ko), the gnome wakes at the delve entrance, hurt but alive', $e['status'] === 'ko' && (int)q_val('SELECT location_id FROM users WHERE id = ?', [$uid]) === (int)$lm['location_id'] && (int)$e['hp'] >= 1);
    ok('the scene is gone and the run is recorded as knocked out', !q_val('SELECT COUNT(*) FROM walk_scene WHERE user_id = ?', [$uid]) && q_val('SELECT outcome FROM landmark_runs WHERE exp_id = ?', [(int)$e['id']]) !== null, (string)q_val('SELECT outcome FROM landmark_runs WHERE exp_id = ?', [(int)$e['id']]));
    ok('the run is used for today (a delve needs a day to settle)', !delve_start(q_one('SELECT * FROM users WHERE id = ?', [$uid]), $lmId)[0]);
    echo "== pal skills on a floor (plan step 5): Lantern Lark +1 light, Grotto Glim spots traps\n";
    $setup($lmId);
    $light0 = dv2_light($uid, 10);
    foreach (['ppal_open' => '1', 'ppal_party' => '1', 'puzzles_open' => '1', 'jigsaw_open' => '1'] as $k => $v) set_setting($k, $v);
    setting('__reload__');
    q('DELETE FROM ppal_found WHERE user_id = ?', [$uid]);
    require_once $game . '/includes/puzzle_pals.php'; ppal_ensure();   // the pictures (and their pals) are made on first use
    foreach ([['dw-lantern-lark', 'jig-dunewhisper'], ['cs-grotto-glim', 'jig-coralscatter']] as [$pk, $pic]) {
        $pid = (int)q_val('SELECT id FROM puzzle_pics WHERE slug = ?', [$pic]);
        if ($pid) db_insert('ppal_found', ['user_id' => $uid, 'pal_key' => $pk, 'pic_id' => $pid, 'found_at' => now(), 'active' => 1, 'status' => 'home']);
    }
    require_once $game . '/includes/puzzle_pals.php'; ppal_equipped($uid, true);
    $q = q_one('SELECT * FROM users WHERE id = ?', [$uid]);
    $eq = array_map(fn($e) => $e['pal']['key'], ppal_equipped($q));
    if (count($eq) === 2) {
        ok('the Lark adds 1 to the light (torch lit and torch out)', dv2_light($uid, 10) === $light0 + 1 && dv2_light($uid, 0) === 2, dv2_light($uid, 10) . ' vs ' . $light0);
        $sc = ['map' => tm_parse(['#########', '#S......#', '#.......#', '#...T...#', '#......E#', '#########']), 'st' => ['f' => ['got' => []]], 'x' => 1, 'y' => 1];
        $sc['seen'] = tm_seen_new($sc['map']['w'], $sc['map']['h']);
        dv2_glim($sc, $uid);
        ok('the Glim spots a trap 3 tiles away in the dark, not the way down', tm_seen_get($sc['seen'], $sc['map']['w'], $sc['map']['h'], 4, 3) && !tm_seen_get($sc['seen'], $sc['map']['w'], $sc['map']['h'], 7, 4));
        [$sok] = delve_start($q, $lmId); $e = $exp();
        ok('the party strip names the floor skills', str_contains(dv2_party_html($q, $e, dv2_scene($e)), '+1 light') && str_contains(dv2_party_html($q, $e, dv2_scene($e)), 'spots traps'));
    } elseif (!q_val("SELECT COUNT(*) FROM puzzle_pics WHERE slug IN ('jig-dunewhisper', 'jig-coralscatter')")) echo "  skip pal skills: this world has no Dunewhisper / Coralscatter picture (World v2 off); tests/delve2.sh runs this check on a default install\n";
    else ok('two pals taken along for the check', false, json_encode($eq));
    q('DELETE FROM ppal_found WHERE user_id = ?', [$uid]); q("DELETE FROM settings WHERE name IN ('ppal_open', 'ppal_party', 'puzzles_open', 'jigsaw_open')"); setting('__reload__');
    echo "== a v2 delve running when the owner switches the redo off again finishes as v2\n";
    $setup($lmId); [$sok] = delve_start(q_one('SELECT * FROM users WHERE id = ?', [$uid]), $lmId); set_setting('delve_v2', '0'); setting('__reload__');
    ok('still a v2 delve', (bool)dv2_scene($exp()));
    q("UPDATE expeditions SET status = 'done' WHERE user_id = ? AND status = 'active'", [$uid]); q("DELETE FROM settings WHERE name = 'delve_v2'"); q('DELETE FROM landmark_uses WHERE user_id = ?', [$uid]); q('DELETE FROM walk_scene WHERE user_id = ?', [$uid]);
    echo $fails ? "$fails FAILED\n" : "ok\n";
    exit($fails ? 1 : 0);
}
echo "unknown command\n"; exit(2);
