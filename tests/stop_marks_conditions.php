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

echo "== scope words no kept perk uses alone (festival, act tag, act kind, job slot): the rule itself\n";
$fits = fn(array $scope, array $ctx) => mark_scope_fits(['key' => 'test', 'loc_id' => 1, 'region' => 'NA', 'family' => 'F15', 'class' => 'P', 'scope' => $scope], ['at' => 1] + $ctx);
ok('fest: on a festival day only', $fits(['fest' => ['1']], ['fest' => ['1']]) && !$fits(['fest' => ['1']], ['fest' => []]) && !$fits(['fest' => ['1']], []));
ok('tag: any of its tags, no other', $fits(['tag' => ['fish', 'gather']], ['tag' => ['fish']]) && $fits(['tag' => ['fish', 'gather']], ['tag' => ['gather']]) && !$fits(['tag' => ['fish', 'gather']], ['tag' => ['play']]));
ok('kind + tag: both must hold', $fits(['kind' => ['check'], 'tag' => ['craft']], ['kind' => 'check', 'tag' => ['craft']]) && !$fits(['kind' => ['check'], 'tag' => ['craft']], ['kind' => 'craft', 'tag' => ['craft']])
    && !$fits(['kind' => ['check'], 'tag' => ['craft']], ['kind' => 'check', 'tag' => ['fix']]));
ok('slot: the signature act only', $fits(['slot' => ['signature']], ['kind' => 'pick', 'slot' => ['signature']]) && !$fits(['slot' => ['signature']], ['kind' => 'check', 'slot' => ['special']]) && !$fits(['slot' => ['signature']], ['kind' => 'check']));

echo "== F22 rest energy: weather, season, day part\n";
$restCase = function (string $k, array $ctxAdd, int $want, string $what) use ($with, $at, $uid, $cat): void {
    $with([$k]);
    $got = mark_fx($uid, 'restenergy', $at($k) + ['type' => $cat[$k]['type'], 'kind' => 'rest', 'group' => ['energy']] + $ctxAdd);
    ok("$k $what -> $want", $got === $want, "got $got");
};
foreach (['cloud' => 1, 'fog' => 1, 'storm' => 1, 'rain' => 1, 'sun' => 0] as $we => $w) $restCase('tree_frogs_at_bath_time', ['we' => $we], $w, "we=$we");
$restCase('restrung_hammocks', ['se' => 'spring'], 1, 'se=spring');
$restCase('restrung_hammocks', ['se' => 'autumn'], 0, 'se=autumn');
$restCase('split_birch_for_the_stove', ['se' => 'winter'], 1, 'se=winter');
$restCase('split_birch_for_the_stove', ['se' => 'summer'], 0, 'se=summer');
$restCase('recut_stone_tubs', ['dp' => 'dawn'], 1, 'dp=dawn');
$restCase('recut_stone_tubs', ['dp' => 'day'], 1, 'dp=day');
$restCase('recut_stone_tubs', ['dp' => 'dusk'], 0, 'dp=dusk');

echo "== F22 stacking (world + place, cap 2)\n";
$with(['tree_frogs_at_bath_time', 'scrubbed_pools']);
$c = $at('tree_frogs_at_bath_time') + ['type' => 'spring', 'kind' => 'rest', 'group' => ['energy']];
$wet = mark_fx($uid, 'restenergy', $c + ['we' => 'rain']);
$sun = mark_fx($uid, 'restenergy', $c + ['we' => 'sun']);
ok('world pool perk + tree frogs in rain: 2 (cap)', $wet === 2, "got $wet");
ok('world pool perk alone in sun: 1', $sun === 1, "got $sun");
$with(['tree_frogs_at_bath_time', 'recut_stone_tubs']);
$two = mark_fx($uid, 'restenergy', $c + ['we' => 'rain']);
ok('tree frogs + stone tubs (another stop) at Lianacombe in rain: 1', $two === 1, "got $two");

echo "== mark_ctx_act: the stop's own clock and tags\n";
$liana = q_one('SELECT * FROM locations WHERE id = ?', [$cat['tree_frogs_at_bath_time']['loc_id']]);
$with(['tree_frogs_at_bath_time']);
$soak = $acts['soak'] ?? null;
ok('soak act exists', is_array($soak));
if ($soak) {
    setg('weather_force', 'rain');
    $x = mark_ctx_act($liana, $soak, 5);
    ok('ctx we = rain and the rest perk gives 1', ($x['we'] ?? '') === 'rain' && mark_fx($uid, 'restenergy', $x) === 1, json_encode($x));
    setg('weather_force', 'sun');
    $x = mark_ctx_act($liana, $soak, 5);
    ok('ctx we = sun and the rest perk gives 0', ($x['we'] ?? '') === 'sun' && mark_fx($uid, 'restenergy', $x) === 0, json_encode($x));
    setg('weather_force', '');
    setg('stop_daypart_force', 'dawn');
    $x = mark_ctx_act($liana, $soak, 5);
    ok('ctx dp follows stop_daypart_force', ($x['dp'] ?? '') === 'dawn', json_encode($x));
    setg('stop_daypart_force', '');
    setg('stop_marks_open', '0');
    ok('marks off: ctx is empty', mark_ctx_act($liana, $soak, 5) === []);
    setg('stop_marks_open', '1');
}

echo "== act tags\n";
$tg = fn(string $s) => isset($acts[$s]) ? mark_act_tags($acts[$s]) : null;
ok('w3_landing_net is fish', in_array('fish', $tg('w3_landing_net') ?? [], true), json_encode($tg('w3_landing_net')));
$ga = array_key_first(array_filter($acts, fn($a) => in_array('gather', mark_act_tags($a), true)));
ok('an act of the five regions is gather (' . $ga . ')', $ga !== null);
ok('cast_a_line is fish', in_array('fish', $tg('cast_a_line') ?? [], true), json_encode($tg('cast_a_line')));
ok('ringtoss is neither', ($t = $tg('ringtoss')) !== null && !array_intersect(['fish', 'gather'], $t), json_encode($t));

echo "== festival ctx is date-proof\n";
$festLoc = q_one('SELECT * FROM locations WHERE id = ?', [$cat['tree_frogs_at_bath_time']['loc_id']]);
$kettle = $acts['kettle'] ?? ['kind' => 'rest', 'name' => 'Kettle', 'win' => '', 'lose' => ''];
$expect = stop_cal_event($festLoc, gclock_my_date()) !== null;
ok('ctx fest matches the calendar', (mark_ctx_act($festLoc, $kettle, 0)['fest'] === ['1']) === $expect);
ok('stop_fest_today matches the calendar', stop_fest_today($festLoc) === $expect);

echo "== F21 torch: named delves\n";
$fuel = function (string $name, array $keys) use ($with, $uid): array {
    $lm = q_one("SELECT * FROM locations WHERE kind IN ('delve', 'lair', 'wonder') AND name = ?", [$name]);
    if (!$lm) return [null, null];
    $with($keys);
    setg('stop_marks_open', '0'); $off = dv2_fuel($uid, 'small', $lm);
    setg('stop_marks_open', '1'); $on = dv2_fuel($uid, 'small', $lm);
    return [$off, $on];
};
$all = ['storm_lantern_rehung'];
foreach (["Sea-cave Smugglers' Run"] as $n) {
    [$off, $on] = $fuel($n, $all);
    ok("$n: +1 torch step", $off !== null && $on - $off === 1, json_encode([$off, $on]));
}
$other = (string)q_val("SELECT name FROM locations WHERE kind IN ('delve', 'lair', 'wonder') AND name <> \"Sea-cave Smugglers' Run\" ORDER BY id LIMIT 1");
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
