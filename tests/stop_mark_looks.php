<?php
// Lasting marks, A6 looks (claude/perk-plans/s7-looks-flags-and-art.md): the 78 looks perks draw something on their page.
// Registry, conditions, picture drop-in (assets/img/perks/<key>.png), hosts (yard, room, avatar, map, delve, stop, satchel, passport), chip, off = nothing.
// Run by stop_mark_looks.sh on a walk.sh install: php tests/stop_mark_looks.php GAME
$_SERVER['SCRIPT_NAME'] = '/index.php';
define('GV_TEST_NO_CALENDAR', 1);
require $argv[1] . '/includes/bootstrap.php';
require_once APP_ROOT . '/includes/stops.php';
require_once APP_ROOT . '/includes/gyard.php';
require_once APP_ROOT . '/includes/tilemap.php';
$fails = 0;
function ok(string $what, bool $cond, string $extra = ''): void { global $fails; echo ($cond ? 'ok   ' : 'FAIL ') . $what . ($cond ? '' : "  ($extra)") . "\n"; if (!$cond) $fails++; }
function setg(string $k, string $v): void { set_setting($k, $v); setting('__reload__'); }
$uid = (int)q_val("SELECT id FROM users WHERE username = 'sprout'");
ok('player sprout exists', $uid > 0);
$u = fn() => q_one('SELECT * FROM users WHERE id = ?', [$uid]);
$GLOBALS['CURRENT_USER'] = $u();
$cat = mark_catalogue();
$fake = 900000;
$latch = function (string $key) use ($uid, $cat, &$fake): void {
    $p = $cat[$key] ?? null;
    if (!$p) { ok("catalogue has $key", false); return; }
    db_insert('stop_marks', ['user_id' => $uid, 'location_id' => $p['loc_id'] ?: ++$fake, 'bar' => $p['bar'], 'perk_key' => $key, 'filled_on' => gclock_my_date(), 'latched_at' => now(), 'kept' => 0]);
    mark_held($uid, true);
};
$reset = function () use ($uid): void {
    q('DELETE FROM stop_marks WHERE user_id = ?', [$uid]);
    mark_held($uid, true);
};
$reset();
setg('stop_marks_open', '1');
$plot = q_one('SELECT * FROM plots WHERE user_id = ? ORDER BY id LIMIT 1', [$uid]);
ok('sprout has a garden', (bool)$plot);
$built = [];
foreach (q('SELECT * FROM garden_buildings WHERE plot_id = ?', [$plot['id']])->fetchAll() as $b) $built[$b['building']] = $b;
$yard = fn() => gyard_html($u(), $plot, $built, '', ['html' => '', 'hint' => '']);

echo "== W5.1 the poppies show in the yard (fails before the looks exist)\n";
$yard0 = $yard();
$latch('poppies_on_the_sill');
$yard1 = $yard();
ok('the yard shows data-mkl poppies_on_the_sill', str_contains($yard1, 'data-mkl="poppies_on_the_sill"'), 'no mkl in the yard');
ok('the poppies are their drawn picture (perks/poppies_on_the_sill.png), else the reused flowers/poppy.png', str_contains($yard1, 'perks/poppies_on_the_sill') || str_contains($yard1, 'flowers/poppy.png'));
ok('the look is aria-hidden and the stylesheet is linked', str_contains($yard1, 'aria-hidden="true"') && str_contains($yard1, 'assets/marklooks.css'));
ok('no inline style attribute in the looks (CSP)', !preg_match('/<g class="mkl"[^>]*style=/', $yard1) && !str_contains(substr($yard1, (int)strpos($yard1, 'mkl-yard')), ' style='));
require_once APP_ROOT . '/includes/stop_mark_looks.php';

echo "== W5.2 registry\n";
$reg = mark_looks_reg();
$a6 = array_keys(array_filter($cat, fn($p) => $p['family'] === 'A6'));
sort($a6);
$rk = array_keys($reg);
sort($rk);
ok('78 rows, one per A6 key', count($reg) === 78 && $a6 === $rk, count($reg) . ' rows, ' . count($a6) . ' perks');
$hosts = ['yard' => [480, 270], 'room' => [480, 270], 'avatar' => [64, 80], 'perks' => [0, 0], 'today' => [0, 0], 'map' => [0, 0], 'delve' => [0, 0], 'stop' => [0, 0], 'satchel' => [0, 0], 'passport' => [0, 0], 'kitchen' => [900, 600]];
$bad = [];
foreach ($reg as $k => $r) {
    if (!isset($hosts[$r['host']])) $bad[] = "$k host";
    if (!empty($r['reuse']) && !is_file(APP_ROOT . '/assets/img/' . $r['reuse'])) $bad[] = "$k reuse";
    [$cw, $ch] = $hosts[$r['host']] ?? [0, 0];
    if ($cw > 0) { [$x, $y, $w, $h] = $r['box']; if ($x < 0 || $y < 0 || $x + $w > $cw || $y + $h > $ch) $bad[] = "$k box"; }
    foreach ($r['when'] as $t) if (!preg_match('/^(we|we!|dp|dp!|se|land|region|type|delve|built|hour|odds)=?[A-Za-z0-9,_-]*$|^(after_rain|morning|fest|planted|flower|ripe|watered|torch0|full3|coastwalk|cook_busy)$/', str_replace('!=', '!=', $t))) $bad[] = "$k token $t";
    $row = $r + ['key' => $k];
    try { mark_look_fits($row, ['we' => 'sun', 'we_prev' => 'sun', 'dp' => 'day', 'hour' => 12, 'se' => 'spring', 'land' => 'forest', 'region' => 'NA', 'date' => '2026-01-01', 'uid' => 1, 'planted' => false, 'flower' => false, 'ripe' => false, 'watered' => false, 'torch0' => false, 'full3' => false, 'coastwalk' => false, 'cook_busy' => false]); } catch (Throwable $e) { $bad[] = "$k parse"; }
}
ok('hosts known, reuse files exist, boxes inside their canvas, tokens parse: ' . implode(', ', $bad), !$bad);

echo "== W5.3 marks off: nothing renders\n";
$reset();
foreach (array_keys($reg) as $k) $latch($k);
$yardAll = $yard();
setg('stop_marks_open', '0');
$yardOff = $yard();
$offOk = mark_looks_held($uid) === [] && mark_looks_on($uid, 'yard', []) === [] && mark_looks_html($uid, 'today', ['we' => 'sun']) === '' && mark_looks_svg($uid, 'yard', []) === '';
ok('off: nothing held, every host renders nothing', $offOk);
ok('off: the yard has no looks and equals the unlatched yard', !str_contains($yardOff, 'mkl') && $yardOff === $yard0, 'differs');
ok('off: flags strip empty', mark_flags_html($uid, 'garden.php') === '');
ok('off: avatar and today pieces are plain', !str_contains(gnome_avatar_pals($u(), 80, true), 'mkl') && mark_looks_today($u()) === ['cls' => '', 'in' => '', 'drum' => '', 'cedar' => ''] && mark_looks_satchel($u()) === '');
setg('stop_marks_open', '1');
ok('on again: the yard shows looks', str_contains($yard(), 'data-mkl='));
$reset();

echo "== W5.4 mark_look_fits\n";
$f = fn(array $when, array $env, string $key = 'x') => mark_look_fits(['key' => $key, 'when' => $when], $env);
$base = ['we' => 'sun', 'we_prev' => 'sun', 'dp' => 'day', 'hour' => 12, 'se' => 'summer', 'fest' => false, 'land' => 'coast', 'region' => 'CSA', 'type' => 'spring', 'uid' => 5, 'date' => '2026-03-01'];
ok('always: [] fits', $f([], $base));
ok('rainy: rain and storm, not sun', $f(['we=rain,storm'], ['we' => 'rain'] + $base) && $f(['we=rain,storm'], ['we' => 'storm'] + $base) && !$f(['we=rain,storm'], $base));
ok('windy: wind and storm', $f(['we=wind,storm'], ['we' => 'wind'] + $base) && !$f(['we=wind,storm'], ['we' => 'rain'] + $base));
ok('after rain: rain today or the day before; both sun = no', $f(['after_rain'], ['we_prev' => 'rain'] + $base) && $f(['after_rain'], ['we' => 'storm'] + $base) && !$f(['after_rain'], $base));
ok('dusk, not night', $f(['dp=dusk'], ['dp' => 'dusk'] + $base) && !$f(['dp=dusk'], $base) && $f(['dp!=night'], $base) && !$f(['dp!=night'], ['dp' => 'night'] + $base));
ok('clear night = sun and night', $f(['we=sun', 'dp=night'], ['dp' => 'night'] + $base) && !$f(['we=sun', 'dp=night'], ['dp' => 'night', 'we' => 'rain'] + $base) && !$f(['we=sun', 'dp=night'], $base));
ok('hour 11-13 edges: 10 no, 11 yes, 13 yes, 14 no', !$f(['hour=11-13'], ['hour' => 10] + $base) && $f(['hour=11-13'], ['hour' => 11] + $base) && $f(['hour=11-13'], ['hour' => 13] + $base) && !$f(['hour=11-13'], ['hour' => 14] + $base));
$dawnH = hollow_daypart_hours()[0];
ok('morning: from the dawn hour to 11', $f(['morning'], ['hour' => $dawnH] + $base) && $f(['morning'], ['hour' => 11] + $base) && !$f(['morning'], ['hour' => 12] + $base) && !$f(['morning'], ['hour' => max(0, $dawnH - 1)] + $base));
ok('season', $f(['se=spring,summer'], $base) && !$f(['se=spring'], $base) && $f(['se=spring'], ['se' => 'spring'] + $base));
ok('fest', !$f(['fest'], $base) && $f(['fest'], ['fest' => true] + $base));
$yes = $no = '';
for ($d = 1; $d <= 30 && ($yes === '' || $no === ''); $d++) {
    $dt = sprintf('2026-04-%02d', $d);
    if ($f(['odds=3'], ['date' => $dt] + $base, 'monkey_has_the_soap')) $yes = $yes ?: $dt; else $no = $no ?: $dt;
}
ok('odds=3: some days yes, some no, and the same day always answers the same', $yes !== '' && $no !== '' && $f(['odds=3'], ['date' => $yes] + $base, 'monkey_has_the_soap') && !$f(['odds=3'], ['date' => $no] + $base, 'monkey_has_the_soap') && crc32("monkey_has_the_soap|5|$yes") % 3 === 0);
ok('land, region and stop type', $f(['land=coast'], $base) && !$f(['land=desert'], $base) && $f(['region=CSA'], $base) && !$f(['region=SA'], $base) && $f(['type=spring'], $base) && !$f(['type=market'], $base));
ok('no wind: we!=wind,storm', $f(['we!=wind,storm'], $base) && !$f(['we!=wind,storm'], ['we' => 'wind'] + $base) && !$f(['we!=wind,storm'], ['we' => 'storm'] + $base));
ok('host facts: lazy closures and built=', !$f(['planted'], $base) && $f(['planted'], ['planted' => fn() => true] + $base) && $f(['built=rain_barrel'], ['built' => ['rain_barrel' => 1]] + $base) && !$f(['built=rain_barrel'], ['built' => []] + $base) && $f(['delve=firefly-caves'], ['delve' => 'firefly-caves'] + $base));
ok('an unknown token never fits', !$f(['nonsense'], $base));

echo "== W5.5 picture drop-in\n";
$dir = sys_get_temp_dir() . '/mklperks' . getmypid();
@mkdir($dir);
$GLOBALS['gv_perk_img_dir'] = $dir;
$png = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNkYPhfDwAChwGA60e6kgAAAABJRU5ErkJggg==');
$reset(); $latch('hammock_between_two_limes');
ok('no picture yet: src is empty and not drawable', mark_look_src('hammock_between_two_limes') === '' && !mark_look_drawable('hammock_between_two_limes'));
$chip = mark_flags_html($uid, 'garden.php');
ok('the chip says picture coming (mk-soon)', str_contains($chip, 'mk-soon') && str_contains($chip, 'picture coming'));
file_put_contents($dir . '/hammock_between_two_limes.png', $png);

// the lookup cache is per key and dir: use a fresh dir for the next states
$dir2 = $dir . 'b'; @mkdir($dir2); $GLOBALS['gv_perk_img_dir'] = $dir2;
file_put_contents($dir2 . '/hammock_between_two_limes.png', $png);
$s1 = mark_look_src('hammock_between_two_limes');
ok('a PNG in the folder gives a src', str_contains($s1, 'perks/hammock_between_two_limes.png'), $s1);
ok('and the chip no longer says picture coming', !str_contains(mark_flags_html($uid, 'garden.php'), 'mk-soon'));
$dir3 = $dir . 'c'; @mkdir($dir3); $GLOBALS['gv_perk_img_dir'] = $dir3;
file_put_contents($dir3 . '/hammock_between_two_limes.png', $png); file_put_contents($dir3 . '/hammock_between_two_limes-2x.png', $png);
ok('the 2x file wins when both exist', str_contains(mark_look_src('hammock_between_two_limes'), 'hammock_between_two_limes-2x.png'));
ok('a bad key gives nothing', mark_look_src('a/../b') === '' && mark_look_src('A b') === '');
ok('a reused picture is the fallback and a perks file overrides it', str_contains(mark_look_src('poppies_on_the_sill', 'flowers/poppy.png'), 'flowers/poppy.png') && !str_contains(mark_look_src('poppies_on_the_sill', 'flowers/poppy.png'), 'perks/'));
$dir4 = $dir . 'd'; @mkdir($dir4); $GLOBALS['gv_perk_img_dir'] = $dir4;
file_put_contents($dir4 . '/poppies_on_the_sill.png', $png);
ok('the perks file overrides the reuse picture', str_contains(mark_look_src('poppies_on_the_sill', 'flowers/poppy.png'), 'perks/poppies_on_the_sill.png'));
unset($GLOBALS['gv_perk_img_dir']);

echo "== W5.6 hovel room\n";
$reset(); $latch('re_papered_lanterns'); $latch('egg_on_the_windowsill');
$envN = mark_look_env($uid, 'room', ['dp' => 'night', 'se' => 'autumn']);
$envD = mark_look_env($uid, 'room', ['dp' => 'day', 'se' => 'autumn']);
$svgN = mark_looks_svg($uid, 'room', $envN);
$svgD = mark_looks_svg($uid, 'room', $envD);
ok('night: lanterns and egg', str_contains($svgN, 'data-mkl="re_papered_lanterns"') && str_contains($svgN, 'data-mkl="egg_on_the_windowsill"'));
ok('day: only the egg', !str_contains($svgD, 're_papered_lanterns') && str_contains($svgD, 'egg_on_the_windowsill'));
ok('the egg is its drawn autumn picture, else wears the season class', str_contains($svgD, 'egg_on_the_windowsill-autumn') ? !str_contains($svgD, 'se-autumn') : str_contains($svgD, 'se-autumn'));
require_once APP_ROOT . '/includes/home_slim.php';
$room = hovel_room_svg($u(), [], 'full', ['things' => []]);
ok('hovel_room_svg carries the egg (wiring proof)', str_contains($room, 'data-mkl="egg_on_the_windowsill"'));
$reset(); $latch('amber_bead_on_a_string'); $latch('blue_door_fresh_paint');
$sv = mark_looks_svg($uid, 'room', mark_look_env($uid, 'room', ['dp' => 'dusk']));
ok('amber bead glows at dusk, the blue door is its picture (else a tint)', str_contains($sv, 'mkl-bead glow') && (str_contains($sv, 'perks/blue_door_fresh_paint') || str_contains($sv, 'mkl-bluedoor')));

echo "== W5.7 avatar\n";
$dirA = $dir . 'e'; @mkdir($dirA); file_put_contents($dirA . '/knitted_while_you_waited.png', $png);
$GLOBALS['gv_perk_img_dir'] = $dirA;
$reset(); $latch('knitted_while_you_waited');
setg('weather_force', 'snow');
$withL = gnome_avatar_pals($u(), 80, true);
$noL = gnome_avatar_pals($u(), 80, false);
ok('snow + picture: the mittens layer is in the portrait', str_contains($withL, 'data-mkl="knitted_while_you_waited"'));
ok('without the looks flag it is not', !str_contains($noL, 'knitted_while_you_waited'));
ok('the Today portrait gets it too', str_contains(gnome_avatar_pals($u(), 64, 'today'), 'knitted_while_you_waited'));
setg('weather_force', 'sun');
ok('in sun it is not', !str_contains(gnome_avatar_pals($u(), 80, true), 'knitted_while_you_waited'));
setg('weather_force', '');
unset($GLOBALS['gv_perk_img_dir']);

echo "== W5.8 map and delve\n";
$reset(); $latch('longtail_wake'); $latch('gull_proof_hat'); $latch('salt_on_the_rim');
$mx = ['gx' => 100, 'gy' => 100, 'W' => 378, 'H' => 378, 'dx' => 0.0, 'dy' => 1.0];
$mc = mark_looks_svg($uid, 'map', mark_look_env($uid, 'map', ['land' => 'coast'] + $mx));
ok('coast: wake and two gulls', str_contains($mc, 'data-mkl="longtail_wake"') && str_contains($mc, 'data-mkl="gull_proof_hat"') && substr_count($mc, 'ico-bird.png') + substr_count($mc, 'perks/gull_proof_hat') === 2 && str_contains($mc, 'mkl-orbit'));
ok('forest: nothing', mark_looks_svg($uid, 'map', mark_look_env($uid, 'map', ['land' => 'forest'] + $mx)) === '');
ok('the salt rim is a class of the map wrapper', array_values(mark_looks_classes($uid, 'map', ['land' => 'coast'])) === ['mkl-salt']);
$reset(); $latch('glow_moss_in_the_pocket'); $latch('glow_in_the_gully'); $latch('followed_home_by_fireflies');
$map = ['w' => 3, 'h' => 3, 't' => ['###', '#S#', '###']];
$render = fn(string $glow) => tm_render_svg($map, 'forest', ['px' => 1, 'py' => 1, 'seen' => '', 'x0' => 0, 'y0' => 0, 'cols' => 3, 'rows' => 3] + ($glow !== '' ? ['glow' => $glow] : []));
ok('tm_render_svg uses a glow colour when given', str_contains($render('#7be07b'), '#7be07b') && !str_contains($render(''), '#7be07b'));
$ocLoc = (int)q_val("SELECT l.id FROM locations l JOIN regions r ON r.id = l.region_id WHERE r.code = 'OC' LIMIT 1");
$naLoc = (int)q_val("SELECT l.id FROM locations l JOIN regions r ON r.id = l.region_id WHERE r.code = 'NA' LIMIT 1");
$win = ['x0' => 0, 'y0' => 0];
if ($ocLoc > 0) {
    $d1 = mark_looks_delve($u(), ['kind' => 'delve', 'from_id' => $ocLoc, 'level' => 1], 5, 'some-delve', $win, 1, 1);
    ok('Coralscatter (OC) with a torch: the blue-green glow', $d1['glow'] === '#3fd6c0', $d1['glow']);
    $d2 = mark_looks_delve($u(), ['kind' => 'delve', 'from_id' => $ocLoc, 'level' => 1], 0, 'some-delve', $win, 1, 1);
    ok('torch out + OC: the moss wins', $d2['glow'] === '#7be07b', $d2['glow']);
} else ok('an OC place exists', false);
$d3 = mark_looks_delve($u(), ['kind' => 'delve', 'from_id' => $naLoc, 'level' => 1], 5, 'firefly-caves', $win, 1, 1);
ok('Firefly Caves: three fireflies, no glow colour in NA', $d3['glow'] === '' && substr_count($d3['svg'], 'mkl-fly') === 3, json_encode($d3));
$d4 = mark_looks_delve($u(), ['kind' => 'delve', 'from_id' => $naLoc, 'level' => 1], 5, 'other-cave', $win, 1, 1);
ok('another delve: nothing', $d4['glow'] === '' && $d4['svg'] === '');

echo "== W5.9 stop page\n";
$reset();
$cloverLoc = (int)$cat['oatcake_for_the_road']['loc_id'];
$node = q_one('SELECT * FROM locations WHERE id = ?', [$cloverLoc]);
$latch('piazza_lamps');
$css = '';
$cb = mark_looks_stop_cb($u(), $node, 'x', $css, ['dp' => 'night']);
ok('the stop callback exists with the perk held', $cb instanceof Closure);
ok('full3 false: no lamps', $cb && !str_contains($cb(800, 450, ''), 'mkl-lampglow'));
foreach ($cat as $p) if ($p['loc_id'] === $cloverLoc) db_insert('stop_marks', ['user_id' => $uid, 'location_id' => $cloverLoc, 'bar' => $p['bar'], 'perk_key' => '', 'filled_on' => gclock_my_date(), 'latched_at' => now(), 'kept' => 0]);
mark_latched($uid, $cloverLoc, true);
$dbg = $cb ? $cb(800, 450, '') : '';
ok('full3 fact holds with three bars: ' . count(mark_latched($uid, $cloverLoc)) . ' latched', count(mark_latched($uid, $cloverLoc)) === 3);
ok('three bars latched here, night: nine lamps', $cb && substr_count($cb(800, 450, ''), 'mkl-lampglow') === 9);
$cbDay = mark_looks_stop_cb($u(), $node, 'x', $css, ['dp' => 'day']);
ok('daytime: no lamps', $cbDay && !str_contains($cbDay(800, 450, ''), 'mkl-lampglow'));
$reset(); $latch('garland_round_the_plaque');
$csaLoc = (int)q_val("SELECT l.id FROM locations l JOIN regions r ON r.id = l.region_id WHERE r.code = 'CSA' AND l.kind = 'village' LIMIT 1");
foreach ([$csaLoc => true, $cloverLoc => false] as $lid => $want) {
    if ($lid < 1) { ok('a place in that region exists', false); continue; }
    db_insert('stop_marks', ['user_id' => $uid, 'location_id' => $lid, 'bar' => 'cheer', 'perk_key' => '', 'filled_on' => gclock_my_date(), 'latched_at' => now(), 'kept' => 0]);
    mark_latched($uid, $lid, true);
    ok('garland class only in a CSA stop: ' . ($want ? 'CSA' : 'not CSA'), str_contains(mark_bars_html($uid, $lid), 'mkl-garland') === $want);
}
q('DELETE FROM stop_marks WHERE user_id = ?', [$uid]);
foreach ([$csaLoc, $cloverLoc] as $l) mark_latched($uid, $l, true);

echo "== W5.10 the passport and kitchen chips\n";
$reset(); $latch('jade_in_the_ink');
$_GET['view'] = 'passport';
ok('town.php?view=passport shows Jade in the Ink', str_contains(mark_flags_html($uid, 'town.php'), 'Jade in the Ink'));
unset($_GET['view']);
ok('passport.php (a redirect page) is also mapped', str_contains(mark_flags_html($uid, 'passport.php'), 'Jade in the Ink'));
$reset(); $latch('steam_on_cold_mornings');
$_GET['tab'] = 'craft';
ok('inventory.php?tab=craft shows the steam chip', str_contains(mark_flags_html($uid, 'inventory.php'), 'Steam on Cold Mornings'));
unset($_GET['tab']);
$reset(); $latch('jade_in_the_ink'); $latch('sandpipers_in_the_margins');
require_once APP_ROOT . '/includes/stop_pass.php';
$pass = stop_passport_html($u());
ok('the passport carries the sandpiper class', str_contains($pass, 'mkl-sandpiper'));
$tile = stop_stamp_tile(['name' => 'X', 'type' => 'inn'], ['first_at' => '2026-01-01'], '', 'mkl-jade');
ok('a stamp tile takes the jade class', str_contains($tile, 'st-stamp has mkl-jade'));

echo "== W5.11 satchel wax, order and dedupe\n";
$reset();
$latch('wax_print_awnings');
$band0 = mark_looks_satchel($u());
$wcaN = count(array_filter(mark_held($uid), fn($p) => $p['region'] === 'WCA'));
ok('wax band class matches the WCA count mod 6', str_contains($band0, 'mkl-wax-' . ($wcaN % 6)), $band0);
$reset();
$wcaKeys = array_keys(array_filter($cat, fn($p) => $p['region'] === 'WCA' && $p['family'] !== 'A6'));
$latch('wax_print_awnings');
$wcaA6 = array_filter($cat, fn($p) => $p['region'] === 'WCA' && $p['key'] !== 'wax_print_awnings');
$one = array_key_first($wcaA6);
$latch($one);
ok('one more WCA mark: the wax pattern changes (mkl-wax-' . ((count(array_filter(mark_held($uid), fn($p) => $p['region'] === 'WCA'))) % 6) . ')', str_contains(mark_looks_satchel($u()), 'mkl-wax-' . (count(array_filter(mark_held($uid), fn($p) => $p['region'] === 'WCA')) % 6)) && $wcaN % 6 !== (count(array_filter(mark_held($uid), fn($p) => $p['region'] === 'WCA')) % 6));
$reset();
$latch('poppies_on_the_sill'); $latch('raked_hatchling_run');
$svg2 = mark_looks_svg($uid, 'yard', mark_look_env($uid, 'yard'));
$order = array_keys($cat);
ok('two keys on one host: both, in catalogue order', preg_match_all('/data-mkl="([a-z_]+)"/', $svg2, $mm) && $mm[1] === (array_values(array_filter($order, fn($k) => in_array($k, ['poppies_on_the_sill', 'raked_hatchling_run'], true)))), json_encode($mm[1] ?? []));
db_insert('stop_marks', ['user_id' => $uid, 'location_id' => ++$fake, 'bar' => 'cheer', 'perk_key' => 'poppies_on_the_sill', 'filled_on' => gclock_my_date(), 'latched_at' => now(), 'kept' => 0]);
mark_held($uid, true);
ok('latched twice: shown once', substr_count(mark_looks_svg($uid, 'yard', mark_look_env($uid, 'yard')), 'data-mkl="poppies_on_the_sill"') === 1);
ok('mark_looks_css is emitted once per request', mark_looks_css() === '');
$reset();
setg('stop_marks_open', '0');
foreach (glob(sys_get_temp_dir() . '/mklperks' . getmypid() . '*') as $d) { array_map('unlink', glob($d . '/*')); @rmdir($d); }
echo $fails ? "\n$fails FAILED\n" : "\nall ok\n";
exit($fails ? 1 : 0);
