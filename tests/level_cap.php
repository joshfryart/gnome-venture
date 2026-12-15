<?php
// 3.0.02 (Josh): the top gnome level (setting max_level, default 101). XP stops at what the top level needs, no level past it,
// level-based danger and action XP stop growing there, the boot step brings an old world's gnomes down, the bars show "Top level".
// php tests/level_cap.php GAME_DIR   (an installed game with player "sprout"; walk.sh installs one; ci_suites.sh runs tests/level_cap.sh)
$GAME = $argv[1];
require $GAME . '/includes/bootstrap.php';
require_once $GAME . '/includes/dock.php';
require_once $GAME . '/includes/explore.php';
require_once $GAME . '/includes/adventure.php';
$fails = 0;
function ok(string $what, bool $cond, string $extra = ''): void { global $fails; echo ($cond ? '  ok   ' : '  FAIL ') . $what . ($cond ? '' : "  $extra") . "\n"; if (!$cond) $fails++; }
function urow(int $id): array { return q_one('SELECT * FROM users WHERE id = ?', [$id]); }
function setu(int $id, array $kv): void { foreach ($kv as $k => $v) q("UPDATE users SET $k = ? WHERE id = ?", [$v, $id]); }

$uid = (int)q_val("SELECT id FROM users WHERE username = 'sprout'");
ok('sprout exists', $uid > 0);
$orig = urow($uid);

echo "== the setting\n";
ok('max_level defaults to 101', gnome_max_level() === 101, (string)gnome_max_level());
ok('the XP cap is what level 101 needs', gnome_xp_cap() === xp_for_level(101), gnome_xp_cap() . ' vs ' . xp_for_level(101));
ok('the cap is a sane number (under 10 million)', gnome_xp_cap() > xp_for_level(100) && gnome_xp_cap() < 10000000, (string)gnome_xp_cap());
ok('a fresh world has the boot marker for 101', setting('level_cap_v') === '101', setting('level_cap_v'));

echo "== XP gain at level 100 stops at 101\n";
$cap = gnome_xp_cap();
setu($uid, ['level' => 100, 'xp' => xp_for_level(100), 'stat_points' => 0]);
$got = add_xp($uid, 10 * $cap, 'level_cap_test');
$u = urow($uid);
ok('a huge award at 100 levels to 101 only', $got === 101 && (int)$u['level'] === 101, var_export($got, true) . ' / level ' . $u['level']);
ok('XP stops at the level-101 amount', (int)$u['xp'] === $cap, $u['xp'] . ' vs ' . $cap);
ok('one level of stat points, not hundreds', (int)$u['stat_points'] === (int)setting('stat_points_per_level'), (string)$u['stat_points']);

echo "== a gnome at 101 gaining XP stays 101\n";
$_SESSION = [];
$got = add_xp($uid, 5000, 'level_cap_test');
$u = urow($uid);
ok('no level-up returned at the top', $got === null, var_export($got, true));
ok('still level 101', (int)$u['level'] === 101, (string)$u['level']);
ok('XP still the level-101 amount', (int)$u['xp'] === $cap, (string)$u['xp']);
ok('no level-up animation queued', empty($_SESSION['lvlup']));
[$paid, $lv] = add_action_xp($uid, 40, 'level_cap_test');
ok('action XP at the top: no level, XP unchanged', $lv === null && (int)urow($uid)['level'] === 101 && (int)urow($uid)['xp'] === $cap);
setu($uid, ['level' => 101, 'xp' => $cap - 10]);
add_xp($uid, 3, 'level_cap_test');
ok('XP below the cap still counts at 101', (int)urow($uid)['xp'] === $cap - 7, (string)urow($uid)['xp']);
add_xp($uid, 50, 'level_cap_test');
ok('and stops at the cap', (int)urow($uid)['xp'] === $cap, (string)urow($uid)['xp']);
setu($uid, ['level' => 5, 'xp' => xp_for_level(5)]);
$got = add_xp($uid, xp_for_level(6) - xp_for_level(5), 'level_cap_test');
ok('below the cap levelling is unchanged (5 -> 6)', $got === 6 && (int)urow($uid)['xp'] === xp_for_level(6), var_export($got, true));

echo "== level-based scaling stops at 101\n";
ok('action XP scale at 150 = at 101', action_xp_scale(40, 150) === action_xp_scale(40, 101), action_xp_scale(40, 150) . ' vs ' . action_xp_scale(40, 101));
ok('action XP scale still grows below the cap (100 < 101)', action_xp_scale(40, 100) < action_xp_scale(40, 101));
$base = urow($uid);
$checked = 0; $grows = 0; $same = 0;
foreach (q('SELECT * FROM routes ORDER BY id LIMIT 400')->fetchAll() as $r) {
    $d101 = route_danger(['level' => 101] + $base, $r);
    $d150 = route_danger(['level' => 150] + $base, $r);
    $d60 = route_danger(['level' => 60] + $base, $r);
    $checked++;
    if ($d101 === $d150) $same++;
    if ($d60[1] < $d101[1]) $grows++;
}
ok('route danger at 150 = at 101 on every route checked', $checked > 0 && $same === $checked, "$same of $checked");
ok('route danger does follow the gnome below the cap on some routes (60 < 101)', $grows > 0, "$grows routes");
$loc = (int)q_val('SELECT id FROM locations ORDER BY id LIMIT 1');
$deep = max(1, (int)setting('explore_deep_from'));
$e101 = explore_level(['level' => 101] + $base, $deep + 3, ['from_id' => $loc]);
$e150 = explore_level(['level' => 150] + $base, $deep + 3, ['from_id' => $loc]);
$e60 = explore_level(['level' => 60] + $base, $deep + 3, ['from_id' => $loc]);
ok('deep-wilds creature level at 150 = at 101', $e101 === $e150, "$e150 vs $e101");
ok('deep-wilds creature level follows the gnome below the cap', $e60 < $e101, "$e60 vs $e101");

echo "== the bars at the top\n";
setu($uid, ['level' => 101, 'xp' => $cap]);
$u = urow($uid);
ok('gnome_at_top at 101', gnome_at_top($u) && !gnome_at_top(['level' => 100]));
$strip = status_strip($u);
ok('status strip says Top level', str_contains($strip, 'Top level'), substr(strip_tags($strip), 0, 200));
ok('status strip shows no XP for level 102', !str_contains($strip, number_format(xp_for_level(102))));
$now = dock_now($u);
ok('dock Now: top flag, full bar, nothing to go', !empty($now['you']['level']['top']) && $now['you']['level']['pct'] === 100 && $now['you']['level']['to'] === 0, json_encode($now['you']['level'] ?? null));
ok('dock plate: full XP bar', dock_status($u)['plate']['xp'] === 100);
setu($uid, ['level' => 100, 'xp' => xp_for_level(100)]);
$now = dock_now(urow($uid));
ok('dock Now at 100: no top flag, XP to go', empty($now['you']['level']['top']) && $now['you']['level']['to'] === xp_for_level(101) - xp_for_level(100));
ok('status strip at 100 shows the next level XP', str_contains(status_strip(urow($uid)), number_format(xp_for_level(101))));

echo "== the boot step brings an old world down\n";
setu($uid, ['level' => 150, 'xp' => xp_for_level(150), 'stat_points' => 7]);
$other = (int)q_val("SELECT id FROM users WHERE username <> 'sprout' ORDER BY id LIMIT 1");
if ($other) setu($other, ['level' => 50, 'xp' => xp_for_level(50)]);
q("DELETE FROM settings WHERE name = 'level_cap_v'");
setting('__reload__');
// a fresh process runs bootstrap.php: the boot step runs because the marker is gone
$out = shell_exec(escapeshellarg(PHP_BINARY) . ' -r ' . escapeshellarg('$_SERVER["SCRIPT_NAME"] = "/index.php"; require ' . var_export($GAME . '/includes/bootstrap.php', true) . '; echo "booted";') . ' 2>&1');
ok('bootstrap ran in a new process', str_contains((string)$out, 'booted'), (string)$out);
setting('__reload__');
$u = urow($uid);
ok('level 150 comes down to 101', (int)$u['level'] === 101, (string)$u['level']);
ok('XP comes down to the level-101 amount', (int)$u['xp'] === $cap, (string)$u['xp']);
ok('stat points already won are kept', (int)$u['stat_points'] === 7, (string)$u['stat_points']);
ok('the marker is set to 101', setting('level_cap_v') === '101', setting('level_cap_v'));
if ($other) ok('a gnome below the cap is untouched', (int)urow($other)['level'] === 50 && (int)urow($other)['xp'] === xp_for_level(50));
gnome_level_cap_boot();
$u2 = urow($uid);
ok('running it again changes nothing', (int)$u2['level'] === 101 && (int)$u2['xp'] === $cap && (!$other || (int)urow($other)['level'] === 50));

echo "== a lower max_level set later\n";
set_setting('max_level', '50'); setting('__reload__');
ok('the boot gate sees the new top level', setting('level_cap_v') !== (string)gnome_max_level());
gnome_level_cap_boot();
ok('101 comes down to 50', (int)urow($uid)['level'] === 50 && (int)urow($uid)['xp'] === xp_for_level(50));
q("DELETE FROM settings WHERE name = 'max_level'"); setting('__reload__');
gnome_level_cap_boot();
ok('back to 101 by default; the marker follows', gnome_max_level() === 101 && setting('level_cap_v') === '101');

setu($uid, ['level' => (int)$orig['level'], 'xp' => (int)$orig['xp'], 'stat_points' => (int)$orig['stat_points']]);
echo $fails ? "$fails FAILED\n" : "ok\n";
exit($fails ? 1 : 0);
