<?php
// The rework core (includes/rework.php) and its contracts: first_run.php settings and order, module loading, the hook chain, every stub, the one clock, assets.
// Usage: php tests/rework_core.php
require __DIR__ . '/rw_app.php';

// two modules answering one hook, the later one defined first
function rwh_t_order__tour(array $v, int $n): array { $v[] = 'tour' . $n; return $v; }
function rwh_t_order__levels(array $v, int $n): array { $v[] = 'levels' . $n; return $v; }
function rwh_t_order__nobody(array $v, int $n): array { $v[] = 'nobody'; return $v; }

echo "== modules load from the install context, without a word\n";
$inc = dirname(__DIR__) . '/game/includes';
$code = 'error_reporting(-1); ini_set("display_errors", "1"); define("APP_ROOT", ' . var_export(dirname($inc), true) . '); define("APP_VERSION", "0"); $i = ' . var_export($inc, true) . ';'
    . 'require "$i/db.php"; require "$i/functions.php"; rw_load_modules(); foreach (RW_MODULES as $m) if (!in_array(realpath("$i/$m.php"), get_included_files(), true)) echo "not loaded: $m ";';
exec(escapeshellarg(PHP_BINARY) . ' -r ' . escapeshellarg($code) . ' 2>&1', $o, $rc);
ok('all of RW_MODULES', $rc === 0 && $o === [], implode(' ', $o));

$uid = rw_app();
$u = rw_app_user();
echo "== first_run.php\n";
ok('says nothing but its last line', $rw_first_run === "set up, player $uid", $rw_first_run);
ok('config.php is there, no .new left', is_file(APP_ROOT . '/config.php') && !is_file(APP_ROOT . '/config.php.new'));
$bad = [];
foreach (rw_app_settings() as $k => $v) if (setting($k) !== (string)$v) $bad[] = "$k = " . setting($k);
ok('every app setting has its value (' . count(rw_app_settings()) . ')', !$bad, implode(', ', $bad));
$sch = settings_schema(); $miss = array_keys(array_diff_key(rw_app_settings(), $sch));
ok('...and is a known setting', array_diff($miss, ['ruins_assigned']) === [], implode(', ', $miss));
$app = rework_settings_schema();
ok('the website default is off', $app['rework_on']['default'] === '0' && $app['solo_app']['default'] === '0');
ok('world v2 and creatures v2 ran before the player', setting('world_v2_done') === '1' && setting('creatures_v2_done') === '1');
ok('100 Petals, 31 energy', (int)$u['coins'] === 100 && (int)$u['energy'] === 31 && max_energy($u) === 31, $u['coins'] . ' / ' . $u['energy'] . ' / ' . max_energy($u));
$have = q('SELECT i.slug, v.qty FROM user_items v JOIN items i ON i.id = v.item_id WHERE v.user_id = ?', [$uid])->fetchAll(PDO::FETCH_KEY_PAIR);
$short = []; foreach (explode(',', setting('starter_items')) as $p) { [$s, $n] = explode(':', $p); if (($have[$s] ?? 0) < (int)$n) $short[] = $p; }
ok('the whole basket is in the satchel', !$short, implode(', ', $short));

echo "== the regions\n";
foreach (R5 as $c) {
    [$v, $haven] = R5_MEND[$c];
    $rid = (int)q_val('SELECT id FROM regions WHERE code = ?', [$c]);
    $in = implode(',', array_fill(0, 6, '?'));
    ok("$c: 6 villages, haven, Great Repair, boss, lead are in the world",
        (int)q_val("SELECT COUNT(*) FROM locations WHERE kind = 'village' AND region_id = ? AND slug IN ($in)", [$rid, ...$v]) === 6
        && (int)q_val("SELECT COUNT(*) FROM landmarks WHERE kind = 'haven' AND region_id = ? AND name = ?", [$rid, $haven]) === 1
        && (int)q_val('SELECT COUNT(*) FROM landmarks WHERE region_id = ? AND name = ?', [$rid, R5_GREAT[$c]]) === 1
        && (int)q_val('SELECT COUNT(*) FROM creatures WHERE slug = ?', [R5_BOSS[$c]]) === 1 && (int)q_val('SELECT COUNT(*) FROM npcs WHERE slug = ?', [R5_LEAD[$c]]) === 1);
    $s = R5_SERVICE[$c]; $a = array_values($s); $b = $v; sort($a); sort($b);
    ok("$c: each village has one service", $a === $b && array_keys($s) === ['shelf', 'mill', 'inn', 'workshop', 'road', 'tailor']);
}
ok('tiers and floors', array_map('rw_tier', R5) === [1, 2, 3, 4, 5] && R5_FLOOR['SA'] === 81);
ok('zone bands', rw_zone_band('NA', 1) === [1, 4] && rw_zone_band('NA', 5) === [11, 14] && rw_zone_band('NA', 4) === [16, 20] && rw_zone_band('CB', 3) === [71, 75] && rw_zone_band('SA', 4) === [96, 100]);
$lv = fn(string $slug): int => rw_place_level((int)q_val('SELECT id FROM locations WHERE slug = ?', [$slug]));
ok('place levels: Honeybrook 3, owl lair 20, condor lair 100, Beaverdam delve 13', [$lv('v-na-1-2'), $lv('lm-na-4-lair-den-of-the-great-white-owl'), $lv('lm-sa-2-lair-condor-s-crag'), $lv('lm-na-2-delve-beaverdam-tunnels')] === [3, 20, 100, 13]);
$was = setting('world5_done');
set_setting('world5_done', '0'); setting('__reload__');
ok('every code is kept before the prune', rw_code_kept('OC'));
set_setting('world5_done', '1'); setting('__reload__');
ok('...and only the five and the hub after it', !rw_code_kept('OC') && rw_code_kept('SA') && rw_code_kept('') && rw_code_kept(null));
set_setting('world5_done', $was); setting('__reload__');

echo "== hooks\n";
ok('two modules answer, in RW_MODULES order', rw_hook('t_order', ['start'], 7) === ['start', 'levels7', 'tour7']);
ok('nobody answers: the value comes back', rw_hook('t_none', 'x', 1, 2) === 'x');
ok('rw_fn', rw_fn('mend_state') && rw_fn('pfb_view') && !rw_fn('no_such_function'));

echo "== every contract can be called\n";
$loc = q_one("SELECT * FROM locations WHERE slug = 'v-na-1-2'"); $lid = (int)$loc['id'];
$keys = fn(array $a, string $k): bool => array_diff(explode(' ', $k), array_keys($a)) === [];
ok('mend_place', $keys((array)mend_place($loc), 'code kind steps order') && mend_place($loc)['order'] === 2 && mend_place(['slug' => 'v-na-2-2', 'name' => 'Birchhollow']) === null);
ok('mend_state', $keys($st = mend_state($uid, $lid), 'done of next open finished') && $st['of'] === 4 && $keys($st['next'], 'key needs petals energy block opens'));
ok('three work blocks a day', mend_blocks_left($uid) === 3);
ok('mend_do', $keys(mend_do($u, $lid, 'work', 99), 'ok msgs step xp unlocks door'));
ok('mend_region_pct, great, lamp, twist', mend_region_pct($uid, 'SA') === 0 && !mend_great_open($uid, 'SA') && !mend_lamp_lit($uid, 'SA') && is_array(mend_twist('NA')) && is_array(mend_great_start($u, 'SA')));
ok('only the Maplewold is open', array_map(fn($c) => mend_region_open($uid, $c), R5) === [true, false, false, false, false]);
$sum = 0; for ($k = 1; $k < 100; $k++) $sum += xp_step($k);
ok('xp_step: level 100 is 1,113,750 XP', $sum === 1113750, (string)$sum);
ok('share_xp, gates', share_xp(0.08, 1) === 6 && share_xp(0.0, 9) === 0 && is_bool(level_has($u, 'naps')) && level_count($u, 'larder') >= 0 && is_array(level_unlocks_between(1, 5)));
$g5 = 'ok msgs tiles objs seeds energy petals glevel harvest undo plots charm replant';
$plot = q_one('SELECT * FROM plots WHERE user_id = ?', [$uid]); $tile = q_one('SELECT * FROM plot_tiles WHERE plot_id = ?', [$plot['id']]);
foreach (['g5_state' => [$uid], 'g5_tend' => [$uid, 'water', ['0-0'], 0], 'g5_round' => [$uid, '0'], 'g5_place' => [$uid, 'decor', '0', 0, 0], 'g5_move' => [$uid, '0-0', 1, 1],
    'g5_away' => [$uid, '0'], 'g5_clear' => [$uid, []], 'g5_undo' => [$uid]] as $fn => $a) ok($fn, $keys($fn(...$a), $g5));
ok('g5_yield, g5_links', is_array(g5_yield($tile)) && is_array(g5_links($plot, 0, 0, 1)));
ok('crop5, crop5_open, crop5_unlock_line', (crop5('radish') === null || is_array(crop5('radish'))) && crop5_open($uid, 'radish') && is_string(crop5_unlock_line('fig')));
world5_ruins_fix();
ok('solo, place_unlocks', !solo_hide('nothing-of-this-name') && is_array(rw_hook('nav', ['a' => []], $u)) && is_array(rw_hook('mend_step', [], $uid, $loc, 'clear')) && !lamp_power($uid, 'NA') && is_bool(place_open($uid, 'shelf', 'v-na-1-1')));
$npc = q_one("SELECT * FROM npcs WHERE slug = 'clover-puddlejump'");
ok('folk_state, morning_card, crop_art', in_array(folk_state($npc), [0, 1, 2, 3, 4], true) && is_string(morning_card($uid)) && is_string(crop_art('radish', 2)) && crop_art('no-such-crop', 2) === '');
if (is_dir(APP_ROOT . '/assets/img/ph')) ok('crop_art finds a picture', is_file(APP_ROOT . '/' . crop_art('radish', 2)), crop_art('radish', 2));

echo "== one clock\n";
ok('game day 1 is spring day 1', rw_game_date('Y-m-d') === hollow_season_epoch() && hollow_date('Y-m-d') === hollow_season_epoch() && hollow_season() === 'spring' && hollow_season_day() === 1);
ok('6 in the morning', hollow_hour() === 6 && hollow_date('H:i') === '06:00');
q('UPDATE users SET game_minute = 1500 WHERE id = ?', [$uid]);
ok('past midnight the date stays until the gnome sleeps', hollow_date('Y-m-d H:i') === hollow_season_epoch() . ' 01:00');
$key = job_period_key('daily'); $week = job_period_key('weekly');
game_sleep($uid);
ok('a sleep in the same request counts at once', job_period_key('daily') === hollow_date_add($key, 1));
for ($i = 0; $i < 5; $i++) game_sleep($uid);
ok('six sleeps: still the first week', job_period_key('weekly') === $week);
game_sleep($uid);
ok('seven sleeps: another week', job_period_key('weekly') !== $week && hollow_season_day() === 8);
ok('a date asked for with a timestamp is the real one', hollow_date('Y', 86400 * 366) === '1971');
$me = $GLOBALS['CURRENT_USER']; $GLOBALS['CURRENT_USER'] = null;
ok('no gnome: null, and the real clock', rw_game_date('Y-m-d') === null && hollow_date('Y-m-d') === hollow_date('Y-m-d', time()));
$GLOBALS['CURRENT_USER'] = $me;

echo "== settings and assets\n";
ok('numbers by region', rw_by_region('mend_energy', 'SA') === 9.0 && rw_by_region('price_t', 'NWE') === 1.6 && rw_by_region('price_t', 'ALL') === 1.0);
file_put_contents(APP_ROOT . '/assets/mend.css', '/* t */'); file_put_contents(APP_ROOT . '/assets/mend.js', '/* t */');
$h = rw_assets_html('here.php');
ok('css and js of a page, only what exists', substr_count($h, 'mend.css') === 1 && substr_count($h, 'mend.js') === 1 && !str_contains(rw_assets_html('garden.php'), 'mend.') && !str_contains($h, 'style='), $h);
rw_app_end();
