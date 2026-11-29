<?php
// 2.9.82: the dock's always-open Trail strip and the Sneak / Hunt stance tiles (includes/dock.php, assets/dock.js).
//   php tests/dock_trail_strip.php GAME_DIR            the PHP checks: the adventure.php dock payload on a Trail tile walk (the Trail menu, pin, stance) and in a fight (no pin)
//   php tests/dock_trail_strip.php GAME_DIR walk       for tests/dock_trail_strip.js: stand "sprout" (level 57, energy 200) on a fresh Trail walk, normal stance
//   php tests/dock_trail_strip.php GAME_DIR fight      for tests/dock_trail_strip.js: the same walk with a creature in front of the gnome
// An installed game with player "sprout" (walk.sh installs one).
$_SERVER['SCRIPT_NAME'] = '/adventure.php';
require $argv[1] . '/includes/bootstrap.php';
require_once $argv[1] . '/includes/adventure.php';
require_once $argv[1] . '/includes/trail_tiles.php';
require_once $argv[1] . '/includes/dock.php';
$mode = $argv[2] ?? '';
$fails = 0;
function ok(string $what, bool $cond, string $extra = ''): void { global $fails; echo ($cond ? '  ok   ' : '  FAIL ') . $what . ($cond ? '' : "  $extra") . "\n"; if (!$cond) $fails++; }
function js($v): string { return json_encode($v, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES); }

/** Arrange: sprout on a fresh tile walk along route 312 (made a plain road), nothing in front of it. Returns [user, expedition]. */
function walk_start(): array
{
    set_setting('gnav_on', '1'); set_setting('gnav_tiles', '1'); setting('__reload__');
    $u = q_one("SELECT * FROM users WHERE username = 'sprout'");
    q("UPDATE expeditions SET status = 'done' WHERE user_id = ? AND status = 'active'", [$u['id']]);
    q("UPDATE routes SET kind = 'road' WHERE id = 312");
    $r = q_one('SELECT * FROM routes WHERE id = 312');
    q("UPDATE users SET location_id = ?, level = 57, energy = 200, ev_quickwalk = 0, tour_step = 0 WHERE id = ?", [$r['a_id'], $u['id']]);
    $u = q_one('SELECT * FROM users WHERE id = ?', [$u['id']]);
    [$sok, $m] = start_expedition($u, 312);
    if (!$sok) { echo "FAIL could not start the walk: $m\n"; exit(1); }
    $exp = active_expedition((int)$u['id']);
    $exp['encounter'] = null; save_exp($exp);
    $sc = trail_scene($exp); $sc['st']['stance'] = ''; trail_save($sc);
    return [$u, active_expedition((int)$u['id'])];
}
function fight_start(array $u, array $exp): array
{
    $cid = (int)q_val("SELECT id FROM creatures WHERE slug = 'bramble-wolf'") ?: (int)q_val('SELECT id FROM creatures ORDER BY level, id LIMIT 1');
    $exp['encounter'] = json_encode(['type' => 'creature', 'id' => $cid]); save_exp($exp);
    return active_expedition((int)$u['id']);
}
function payload(array $u): array { $GLOBALS['CURRENT_USER'] = $u; return dock_actions($u, 'adventure.php'); }

if ($mode === 'walk' || $mode === 'fight') {
    [$u, $exp] = walk_start();
    if ($mode === 'fight') fight_start($u, $exp);
    echo "ready $mode " . (int)$exp['id'] . "\n";
    exit(0);
}

echo "== a Trail tile walk: the right action is the Trail strip, pinned open\n";
[$u, $exp] = walk_start();
$a = payload($u);
ok('right action is Trail with the On the Trail menu', ($a['R']['label'] ?? '') === 'Trail' && ($a['R']['mlabel'] ?? '') === 'On the Trail', js($a['R']['label'] ?? null));
$names = array_map(fn($t) => $t['label'], $a['R']['menu'] ?? []);
ok('the menu has Sights, Gather, Wander, Way on, Sneak, Hunt, Turn back', $names === ['Sights', 'Gather', 'Wander', 'Way on', 'Sneak', 'Hunt', 'Turn back'], js($names));
ok('the right strip is pinned open (pin R)', ($a['pin'] ?? '') === 'R', js($a['pin'] ?? null));
ok('the pin is keyed by this walk', ($a['pinKey'] ?? '') === (string)$exp['id'], js([$a['pinKey'] ?? null, $exp['id']]));
ok('stance is normal ("")', array_key_exists('stance', $a) && $a['stance'] === '', js($a['stance'] ?? null));
$by = []; foreach ($a['R']['menu'] as $t) $by[$t['label']] = $t;
ok('Sneak is a toggle tile named Sneaking when on', !empty($by['Sneak']['press']) && ($by['Sneak']['onLabel'] ?? '') === 'Sneaking', js($by['Sneak'] ?? null));
ok('Hunt is a toggle tile named Hunting when on', !empty($by['Hunt']['press']) && ($by['Hunt']['onLabel'] ?? '') === 'Hunting', js($by['Hunt'] ?? null));
ok('Sneak presses the page form mode=sneak', str_contains((string)($by['Sneak']['remote']['sel'] ?? ''), 'value="sneak"'));
ok('Turn back is not a toggle', empty($by['Turn back']['press']));

echo "== the stance in the payload follows the walk (trail_stance: a second tap turns it off)\n";
[$sok, $sm] = trail_stance($u, $exp, 'sneak');
ok('sneak on', $sok, js($sm));
ok('payload stance = sneak', (payload($u)['stance'] ?? null) === 'sneak');
[$sok, $sm] = trail_stance($u, $exp, 'hunt');
ok('payload stance = hunt (one stance at a time)', (payload($u)['stance'] ?? null) === 'hunt');
[$sok, $sm] = trail_stance($u, $exp, 'hunt');
ok('hunt tapped again: normal walk', $sok && (payload($u)['stance'] ?? null) === '', js($sm));

echo "== a fight: the Fight menu, nothing pinned\n";
$exp = fight_start($u, active_expedition((int)$u['id']));
$f = payload($u);
ok('right action is Fight', ($f['R']['label'] ?? '') === 'Fight', js($f['R']['label'] ?? null));
ok('no pin in a fight', !isset($f['pin']), js($f['pin'] ?? null));
ok('no stance in a fight', !isset($f['stance']));

echo "== no walk at all: no pin\n";
q("UPDATE expeditions SET status = 'done' WHERE user_id = ? AND status = 'active'", [$u['id']]);
$n = payload(q_one('SELECT * FROM users WHERE id = ?', [$u['id']]));
ok('no pin without a walk', !isset($n['pin']), js($n['pin'] ?? null));

echo "== other pages are not pinned\n";
foreach (['gnome.php', 'here.php', 'world.php', 'community.php'] as $pg) ok("$pg has no pin", !isset(dock_actions($u, $pg)['pin']));
echo $fails ? "$fails FAILED\n" : "ok\n";
exit($fails ? 1 : 0);
