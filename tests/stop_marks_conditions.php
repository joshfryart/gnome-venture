<?php
// Lasting marks, conditions the perk text names (s5): festival days (fest), act tags (tag), weather / season / day part (we, dp, se) at rest
// acts, named delves (F21 torch). Each block latches only the perks it names and sets the ctx the game passes (mark_ctx_act). Date-proof:
// nothing asserts a fixed festival date. Run by stop_marks_conditions.sh: php tests/stop_marks_conditions.php GAME (a walk.sh install)
$_SERVER['SCRIPT_NAME'] = '/index.php';
require $argv[1] . '/includes/bootstrap.php';
require_once APP_ROOT . '/includes/stops.php';
require_once APP_ROOT . '/includes/delve_v2.php';
require_once APP_ROOT . '/includes/player_perks.php';
$fails = 0;
function ok(string $what, bool $cond, string $extra = ''): void { global $fails; echo ($cond ? 'ok   ' : 'FAIL ') . $what . ($cond ? '' : "  ($extra)") . "\n"; if (!$cond) $fails++; }
function setg(string $k, string $v): void { set_setting($k, $v); setting('__reload__'); }
$uid = (int)q_val("SELECT id FROM users WHERE username = 'sprout'");
ok('player sprout exists', $uid > 0);
$cat = mark_catalogue();
$fake = 900000;
$latch = function (string $key) use ($uid, $cat, &$fake): void {
    $p = $cat[$key] ?? null;
    if (!$p) { ok("catalogue has $key", false); return; }
    db_insert('stop_marks', ['user_id' => $uid, 'location_id' => $p['loc_id'] ?: ++$fake, 'bar' => $p['bar'], 'perk_key' => $key, 'filled_on' => gclock_my_date(), 'latched_at' => now(), 'kept' => 0]);
    mark_held($uid, true);
};
$reset = function () use ($uid): void {
    foreach (['stop_marks', 'stop_mark_use', 'player_perks'] as $t) q("DELETE FROM $t WHERE user_id = ?", [$uid]);
    mark_held($uid, true);
    player_perks_active($uid, true);
};
$with = function (array $keys) use ($reset, $latch): void { $reset(); foreach ($keys as $k) $latch($k); };
$at = fn(string $k) => mark_ctx_loc($cat[$k]['loc_id']);
setg('stop_marks_open', '1');
$reset();
$acts = stop_acts();

echo "== F15 festival days (fest)\n";
$k = 'drum_skins_pulled_tight';
$with([$k]);
$base = $at($k) + ['group' => ['energy'], 'kind' => 'check'];
ok('no festival: 0', mark_pct($uid, 'stopcoin', $base + ['fest' => []]) === 0);
ok('festival day: 4 (2.9.89: raised from 3)', mark_pct($uid, 'stopcoin', $base + ['fest' => ['1']]) === 4);
ok('fest not passed: 0', mark_pct($uid, 'stopcoin', $base) === 0);
ok('twice gives the same number', mark_pct($uid, 'stopcoin', $base + ['fest' => ['1']]) === mark_pct($uid, 'stopcoin', $base + ['fest' => ['1']]));

echo "== F15 fishing and gathering acts (tag)\n";
$k = 'pandanus_rope_rails';
$with([$k]);
$base = $at($k) + ['group' => ['energy'], 'kind' => 'collect'];
ok('fish act: 4 (2.9.89: raised from 3)', mark_pct($uid, 'stopcoin', $base + ['tag' => ['fish']]) === 4);
ok('gather act: 4', mark_pct($uid, 'stopcoin', $base + ['tag' => ['gather']]) === 4);
ok('play act: 0', mark_pct($uid, 'stopcoin', $base + ['tag' => ['play']]) === 0);

echo "== F16 craft and trade checks (stop_jobs_on 0: the rows as stop_perks.txt has them)\n";
setg('stop_jobs_on', '0');   // 3.0.01 stop jobs: with the switch on these two read differently (data/stop_perks_jobs.txt, next block); the kind + tag condition is the path with the switch off
foreach (['one_very_small_brush' => 'craft', 'roof_cloth_stretched_tight' => 'trade'] as $k => $tag) {
    $with([$k]);
    $b = $at($k) + ['group' => ['energy']];
    ok("$k: check + $tag = 3", mark_pct($uid, 'check', $b + ['kind' => 'check', 'tag' => [$tag]]) === 3);
    ok("$k: a craft act that is not a check = 0", mark_pct($uid, 'check', $b + ['kind' => 'craft', 'tag' => [$tag]]) === 0);
    ok("$k: check with another tag = 0", mark_pct($uid, 'check', $b + ['kind' => 'check', 'tag' => ['fix']]) === 0);
}
setg('stop_jobs_on', '1');
echo "== F16 on the stop's own act (stop_jobs_on 1, the default: slot=signature; the full cover is tests/stop_jobs.php)\n";
foreach (['one_very_small_brush' => 'craft', 'roof_cloth_stretched_tight' => 'trade'] as $k => $tag) {
    $with([$k]);
    $b = $at($k) + ['group' => ['energy']];
    ok("$k: the signature act = 3 (a place mark that names its slot: mark_slot_pct too)", mark_pct($uid, 'check', $b + ['kind' => 'pick', 'slot' => ['signature']]) === 3 && mark_slot_pct($uid, 'check', $b + ['kind' => 'pick', 'slot' => ['signature']]) === 3);
    ok("$k: a check + $tag without a slot = 0 now", mark_pct($uid, 'check', $b + ['kind' => 'check', 'tag' => [$tag]]) === 0 && mark_slot_pct($uid, 'check', $b + ['kind' => 'check', 'tag' => [$tag]]) === 0);
    ok("$k: the special or a service = 0", mark_pct($uid, 'check', $b + ['kind' => 'check', 'slot' => ['special']]) === 0);
}

echo "== F22 rest energy: weather, season, day part\n";
$restCase = function (string $k, array $ctxAdd, int $want, string $what) use ($with, $at, $uid, $cat): void {
    $with([$k]);
    $got = mark_fx($uid, 'restenergy', $at($k) + ['type' => $cat[$k]['type'], 'kind' => 'rest', 'group' => ['energy']] + $ctxAdd);
    ok("$k $what -> $want", $got === $want, "got $got");
};
foreach (['snow' => 1, 'frost' => 1, 'storm' => 1, 'rain' => 1, 'sun' => 0] as $we => $w) $restCase('steam_up_to_the_chin', ['we' => $we], $w, "we=$we");
$restCase('capped_bore_no_leaks', ['we' => 'cloud'], 1, 'we=cloud');
$restCase('capped_bore_no_leaks', ['we' => 'rain'], 0, 'we=rain');
$restCase('rooftop_bed_under_the_stars', ['we' => 'sun'], 1, 'we=sun');
$restCase('rooftop_bed_under_the_stars', ['we' => 'rain'], 0, 'we=rain');
$restCase('dry_bedding_in_the_wet', ['we' => 'sun'], 0, 'we=sun');
$restCase('dry_bedding_in_the_wet', ['we' => 'cloud'], 1, 'we=cloud');
$restCase('dry_bedding_in_the_wet', ['we' => 'heat'], 1, 'we=heat');
$restCase('mossy_pool_lip_scrubbed', ['se' => 'autumn'], 1, 'se=autumn');
$restCase('mossy_pool_lip_scrubbed', ['se' => 'spring'], 0, 'se=spring');
$restCase('stew_for_whoever_comes', ['dp' => 'day'], 1, 'dp=day');
$restCase('stew_for_whoever_comes', ['dp' => 'dusk'], 1, 'dp=dusk');
$restCase('stew_for_whoever_comes', ['dp' => 'dawn'], 0, 'dp=dawn');
$restCase('relined_rift_pool', ['dp' => 'dawn'], 1, 'dp=dawn');
$restCase('relined_rift_pool', ['dp' => 'day'], 0, 'dp=day');

echo "== F22 stacking (world + place, cap 2)\n";
$with(['steam_up_to_the_chin', 'scrubbed_pools']);
$c = $at('steam_up_to_the_chin') + ['type' => 'spring', 'kind' => 'rest', 'group' => ['energy']];
$snow = mark_fx($uid, 'restenergy', $c + ['we' => 'snow']);
$sun = mark_fx($uid, 'restenergy', $c + ['we' => 'sun']);
ok('world pool perk + steam perk in snow: 2 (cap)', $snow === 2, "got $snow");
ok('world pool perk alone in sun: 1', $sun === 1, "got $sun");
$with(['steam_up_to_the_chin', 'capped_bore_no_leaks']);
$two = mark_fx($uid, 'restenergy', $c + ['we' => 'snow']);
ok('steam + capped bore (other stop) at Cragholt in snow: 1', $two === 1, "got $two");

echo "== mark_ctx_act: the stop's own clock and tags\n";
$cragholt = q_one('SELECT * FROM locations WHERE id = ?', [$cat['steam_up_to_the_chin']['loc_id']]);
$with(['steam_up_to_the_chin']);
$soak = $acts['soak'] ?? null;
ok('soak act exists', is_array($soak));
if ($soak) {
    setg('weather_force', 'snow');
    $x = mark_ctx_act($cragholt, $soak, 5);
    ok('ctx we = snow and the rest perk gives 1', ($x['we'] ?? '') === 'snow' && mark_fx($uid, 'restenergy', $x) === 1, json_encode($x));
    setg('weather_force', 'sun');
    $x = mark_ctx_act($cragholt, $soak, 5);
    ok('ctx we = sun and the rest perk gives 0', ($x['we'] ?? '') === 'sun' && mark_fx($uid, 'restenergy', $x) === 0, json_encode($x));
    setg('weather_force', '');
    setg('stop_daypart_force', 'dawn');
    $x = mark_ctx_act($cragholt, $soak, 5);
    ok('ctx dp follows stop_daypart_force', ($x['dp'] ?? '') === 'dawn', json_encode($x));
    setg('stop_daypart_force', '');
    setg('stop_marks_open', '0');
    ok('marks off: ctx is empty', mark_ctx_act($cragholt, $soak, 5) === []);
    setg('stop_marks_open', '1');
}

echo "== act tags\n";
$tg = fn(string $s) => isset($acts[$s]) ? mark_act_tags($acts[$s]) : null;
ok('w3_landing_net is fish', in_array('fish', $tg('w3_landing_net') ?? [], true), json_encode($tg('w3_landing_net')));
ok('r_oc_reef_flat is gather', in_array('gather', $tg('r_oc_reef_flat') ?? [], true), json_encode($tg('r_oc_reef_flat')));
ok('cast_a_line is fish', in_array('fish', $tg('cast_a_line') ?? [], true), json_encode($tg('cast_a_line')));
ok('ringtoss is neither', ($t = $tg('ringtoss')) !== null && !array_intersect(['fish', 'gather'], $t), json_encode($t));

echo "== festival ctx is date-proof\n";
$drumLoc = q_one('SELECT * FROM locations WHERE id = ?', [$cat['drum_skins_pulled_tight']['loc_id']]);
$kettle = $acts['kettle'] ?? ['kind' => 'rest', 'name' => 'Kettle', 'win' => '', 'lose' => ''];
$expect = stop_cal_event($drumLoc, gclock_my_date()) !== null;
ok('ctx fest matches the calendar', (mark_ctx_act($drumLoc, $kettle, 0)['fest'] === ['1']) === $expect);
ok('stop_fest_today matches the calendar', stop_fest_today($drumLoc) === $expect);

echo "== F21 torch: named delves\n";
$fuel = function (string $name, array $keys) use ($with, $uid): array {
    $lm = q_one("SELECT * FROM locations WHERE kind IN ('delve', 'lair', 'wonder') AND name = ?", [$name]);
    if (!$lm) return [null, null];
    $with($keys);
    setg('stop_marks_open', '0'); $off = dv2_fuel($uid, 'small', $lm);
    setg('stop_marks_open', '1'); $on = dv2_fuel($uid, 'small', $lm);
    return [$off, $on];
};
$all = ['wall_walkers_lamp', 'bridge_walkers_lamp', 'storm_lantern_rehung'];
foreach (['The Long Wall Walk', 'The Canopy Bridges', "Sea-cave Smugglers' Run"] as $n) {
    [$off, $on] = $fuel($n, $all);
    ok("$n: +1 torch step", $off !== null && $on - $off === 1, json_encode([$off, $on]));
}
$other = (string)q_val("SELECT name FROM locations WHERE kind IN ('delve', 'lair', 'wonder') AND name NOT IN ('The Long Wall Walk', 'The Canopy Bridges', \"Sea-cave Smugglers' Run\") ORDER BY id LIMIT 1");
[$off, $on] = $fuel($other, $all);
ok("another delve ($other): nothing", $off !== null && $on - $off === 0, json_encode([$off, $on]));
foreach (['root_lantern_rehung' => 'mangrove_root_maze', 'reblown_lamp_glass' => 'anaconda_hollows'] as $k => $slug) {
    $n = ucwords(str_replace('_', ' ', $slug));
    [$off, $on] = $fuel($n, [$k]);
    ok("$k: +1 in $n", $off !== null && $on - $off === 1, json_encode([$off, $on]));
}

echo "== source guard\n";
ok('stop_do builds its ctx with mark_ctx_act', str_contains(file_get_contents(APP_ROOT . '/includes/stops.php'), 'mark_ctx_act($loc, $a, $energy)'));

$reset();
setg('stop_marks_open', '0');
setg('weather_force', '');
setg('season_force', '');
setg('stop_daypart_force', '');
echo $fails ? "$fails FAILED\n" : "all ok\n";
exit($fails ? 1 : 0);
