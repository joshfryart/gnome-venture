<?php
// 2.9.89: foggy weather fogs the Trail by default (setting trail_fog_weather, default 1; includes/trail_sights_4.php). End to end on one walk:
// the default is on, the gnome's own sleep-days weather (no weather_force) decides, each newly entered stretch is in fog, finds show only next to
// the gnome, the strip and the legend say why, the way on is never hidden and the walk can always be finished, off = clear.
// php tests/trail_fog_weather.php GAME_DIR   (an installed game, player "sprout"; walk.sh installs one).
$_SERVER['SCRIPT_NAME'] = '/adventure.php';
require $argv[1] . '/includes/bootstrap.php';
set_setting('sights_v2_open', '0'); setting('__reload__');
require_once $argv[1] . '/includes/adventure.php';
require_once $argv[1] . '/includes/trail_tiles.php';
require_once $argv[1] . '/includes/trail_sights.php';
$fails = 0;
set_exception_handler(function (Throwable $e) { echo '  EXCEPTION ' . get_class($e) . ': ' . $e->getMessage() . ' @ ' . basename($e->getFile()) . ':' . $e->getLine() . "\n"; exit(1); });
function ok(string $what, bool $cond, string $extra = ''): void { global $fails; echo ($cond ? '  ok   ' : '  FAIL ') . $what . ($cond ? '' : "  $extra") . "\n"; if (!$cond) $fails++; }
$u = q_one("SELECT * FROM users WHERE username = 'sprout'");
$uid = (int)$u['id'];
$row = fn() => q_one('SELECT * FROM users WHERE id = ?', [$uid]);
$GLOBALS['CURRENT_USER'] = $row();
$logOf = fn(array $exp) => implode(' | ', (array)json_decode((string)$exp['log'], true));
q("DELETE FROM settings WHERE name IN ('trail_fog_weather', 'weather_force')"); setting('__reload__');   // the defaults, as a fresh install
set_setting('npc_clockwork', '0'); set_setting('sights_walk_cap', '0'); set_setting('gnav_on', '1'); set_setting('gnav_tiles', '1'); set_setting('game_clock_on', '1'); setting('__reload__');

echo "== the default\n";
ok('trail_fog_weather defaults to 1 and is on', (settings_schema()['trail_fog_weather']['default'] ?? '') === '1' && setting('trail_fog_weather') === '1');

echo "== the gnome's own weather (sleep-days clock, nothing forced)\n";
$r = q_one('SELECT * FROM routes WHERE id = 240');
$from = q_one('SELECT * FROM locations WHERE id = ?', [(int)$r['a_id']]);
$fogDay = $sunDay = 0;
for ($d = 1; $d <= 600 && (!$fogDay || !$sunDay); $d++) {
    q('UPDATE users SET game_day = ? WHERE id = ?', [$d, $uid]); $GLOBALS['CURRENT_USER'] = $row();
    $we = (string)stop_now($from)['we'];
    if ($we === 'fog' && !$fogDay) $fogDay = $d;
    if ($we === 'sun' && !$sunDay) $sunDay = $d;
}
ok('a foggy game day and a sunny one exist for this region (days ' . $fogDay . ', ' . $sunDay . ')', $fogDay > 0 && $sunDay > 0);
$begin = function (int $day) use ($uid, $row) {
    q("UPDATE expeditions SET status = 'done' WHERE user_id = ?", [$uid]);
    q("UPDATE routes SET kind = 'road', steps = 5 WHERE id = 240");
    $r = q_one('SELECT * FROM routes WHERE id = 240');
    q("UPDATE users SET location_id = ?, level = 30, energy = 90, hp = 999, coins = 500, ev_quickwalk = 0, game_day = ?, game_minute = 360 WHERE id = ?", [$r['a_id'], $day, $uid]);
    q('DELETE FROM trail_sight_uses WHERE user_id = ?', [$uid]); q('DELETE FROM trail_pickups WHERE user_id = ?', [$uid]);
    $GLOBALS['CURRENT_USER'] = $row();
    [$sok] = start_expedition($row(), 240);
    return [$sok, active_expedition($uid)];
};
[$sok, $exp] = $begin($sunDay); $sc = trail_scene($exp);
ok('a sunny day: the Trail is clear, no fog chip', $sok && !sights4_fog_on($sc['st']) && !sights4_weather_fog($exp) && !str_contains(trail_strip_html($row(), $exp, $sc), 'tfog'));
[$sok, $exp] = $begin($fogDay); $sc = trail_scene($exp);
ok('a foggy day: the first stretch is in fog, the log says so', $sok && sights4_weather_fog($exp) && sights4_fog_on($sc['st']) && str_contains($logOf($exp), 'Fog lies on the Trail today'), json_encode($sc['st']['fog'] ?? null));
$strip = trail_strip_html($row(), $exp, $sc);
ok('the Trail strip says why: Foggy weather', str_contains($strip, 'class="tkind tfog"') && str_contains($strip, 'Foggy weather') && str_contains($strip, 'the way on is not hidden'), $strip);
$html = trail_view_html($row(), $exp, $sc, false);
ok('the legend explains the fog', str_contains($html, 'Fog: finds show when you are next to them'));

echo "== walk the whole Trail in fog\n";
$secs = (int)$sc['st']['S']; $stuck = ''; $hidTot = 0;
for ($s = 0; $s < $secs; $s++) {
    $sc = trail_scene($exp);
    ok('stretch ' . ($s + 1) . ' is in fog', sights4_fog_on($sc['st']), json_encode($sc['st']['fog'] ?? null));
    $view = sights4_fog_view($sc);
    $hidden = array_filter($sc['st']['tokens'], fn($t) => $t[2] === 'F' && (int)$t[3] === 0 && max(abs($t[0] - $sc['x']), abs($t[1] - $sc['y'])) > 1);
    $shown = array_filter($view['st']['tokens'], fn($t) => $t[2] === 'F' && (int)$t[3] === 0 && max(abs($t[0] - $sc['x']), abs($t[1] - $sc['y'])) > 1);
    $other = fn(array $tk) => count(array_filter($tk, fn($t) => $t[2] !== 'F'));
    $hidTot += count($hidden);
    ok('stretch ' . ($s + 1) . ': finds away from the gnome are hidden (' . count($hidden) . '), fights and the rest are not', !$shown && $other($view['st']['tokens']) === $other($sc['st']['tokens']));
    ok('stretch ' . ($s + 1) . ': the way on is on the map and can be reached', isset($sc['map']['spots']['9']) && (bool)tm_path($sc['map'], $sc['x'], $sc['y'], (int)$sc['map']['spots']['9'][0], (int)$sc['map']['spots']['9'][1], fn() => true));
    $tries = [];
    for ($i = 0; $i < 12 && (trail_scene($exp)['st']['phase'] ?? '') === 'section'; $i++) {
        q('UPDATE expeditions SET encounter = NULL WHERE id = ?', [$exp['id']]); $exp = active_expedition($uid);
        [$wok, $wm] = trail_walk_on($row(), $exp); save_exp($exp); $exp = active_expedition($uid);
        $tries[] = ($wok ? 'ok' : $wm) . '@' . trail_scene($exp)['x'] . ',' . trail_scene($exp)['y'];
        if (!$wok) { $scd = trail_scene($exp); $stuck = implode(' / ', $tries) . ' map:' . "\n" . implode("\n", $scd['map']['t']) . ' tokens ' . json_encode($scd['st']['tokens']); }
    }
    q('UPDATE expeditions SET encounter = NULL WHERE id = ?', [$exp['id']]); $exp = active_expedition($uid);
    ok('stretch ' . ($s + 1) . ': walked to the way on (a hidden find in the only way is walked onto, never a dead end)', (trail_scene($exp)['st']['phase'] ?? '') === 'confirm', $stuck);
    if ($s + 1 < $secs) { [$nok, $nm] = trail_next($row(), $exp); save_exp($exp); $exp = active_expedition($uid); ok('on to stretch ' . ($s + 2), $nok, (string)$nm); }
}
ok('finds were hidden by the fog on this walk (' . $hidTot . ')', $hidTot >= 1);
ok('every stretch walked is in fog', (trail_scene($exp)['st']['fog'] ?? []) === range(0, $secs - 1), json_encode(trail_scene($exp)['st']['fog'] ?? null));

echo "== off\n";
set_setting('trail_fog_weather', '0'); setting('__reload__');
[$sok, $exp] = $begin($fogDay); $sc = trail_scene($exp);
ok('setting 0: a foggy day leaves the Trail clear', $sok && !sights4_fog_on($sc['st']) && !str_contains(trail_strip_html($row(), $exp, $sc), 'tfog'));
q("UPDATE expeditions SET status = 'done' WHERE user_id = ?", [$uid]);
q("DELETE FROM settings WHERE name = 'trail_fog_weather'");
echo $fails ? "$fails FAILED\n" : "ok\n";
exit($fails ? 1 : 0);
