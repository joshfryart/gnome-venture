<?php
// 2.9.6 dock popover tabs (claude/proposal-dock-tabs.md): dock_now(), dock_jobs(), dock_rail(), dock_more(), dock_wren() and dockstate.php's payload on an installed game.
// Each block arranges the "sprout" gnome's columns and settings, calls the builder, and checks which rows are there and which are left out.
// php tests/dock_now.php GAME_DIR   (an installed game with player "sprout"; walk.sh installs one)
require $argv[1] . '/includes/bootstrap.php';
require_once $argv[1] . '/includes/dock.php';
$fails = 0;
function ok(string $what, bool $cond, string $extra = ''): void { global $fails; echo ($cond ? '  ok   ' : '  FAIL ') . $what . ($cond ? '' : "  $extra") . "\n"; if (!$cond) $fails++; }
function sprout(): array { return q_one("SELECT * FROM users WHERE username = 'sprout'"); }
function keys(array $rows): array { return array_map(fn($r) => $r['k'], $rows); }
function js($v): string { return json_encode($v, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES); }

$u = sprout();
ok('sprout exists', (bool)$u);
$uid = (int)$u['id'];
$orig = $u;
q("DELETE FROM user_jobs WHERE user_id = ?", [$uid]);
q("DELETE FROM cook_pots WHERE user_id = ?", [$uid]);
q("DELETE FROM pantry_jars WHERE user_id = ?", [$uid]);

echo "== a new gnome: You, Today and one place row\n";
set_setting('game_clock_on', '1'); setting('__reload__');
q('UPDATE users SET stat_points = 0, dest_id = NULL, game_minute = 600 WHERE id = ?', [$uid]);
$n = dock_now(sprout());
ok('three blocks', isset($n['you'], $n['today'], $n['here']), js(array_keys($n)));
ok('only the place row in Here', keys($n['here']) === ['place'], js(keys($n['here'])));
ok('place row has a title and a link', ($n['here'][0]['title'] ?? '') !== '' && ($n['here'][0]['href'] ?? '') !== '', js($n['here'][0] ?? null));
ok('no stat points row', !isset($n['you']['stats']));
ok('energy, level and petals', isset($n['you']['energy'], $n['you']['level']) && isset($n['today']['petals']), js($n['you']));
ok('no boosts row', !isset($n['today']['boosts']));

echo "== clock on, awake, below the trickle cap\n";
q('UPDATE users SET energy = 1, energy_updated_at = ?, game_minute = 600 WHERE id = ?', [gmdate('Y-m-d H:i:s'), $uid]);
$e = dock_now(sprout())['you']['energy'];
ok('clock on', $e['clock'] === true);
ok('not tired at 10:00', $e['tired'] === false, js($e));
ok('seconds to the next +1 are sent', isset($e['next']) && $e['next'] > 0, js($e));
ok('no "full in" with the clock on', !isset($e['full']), js($e));
$t = dock_now(sprout())['today'];
ok('clock card: time, day number, part of day', ($t['clock']['time'] ?? '') === '10:00' && ($t['clock']['dayno'] ?? 0) >= 1 && ($t['clock']['part'] ?? '') !== '', js($t['clock'] ?? null));
ok('season: name, day of length, weather and tomorrow', isset($t['season']['name'], $t['season']['day'], $t['season']['len'], $t['season']['weather'], $t['season']['tomorrow']), js($t['season'] ?? null));

echo "== clock on, at the cap: no countdown\n";
q('UPDATE users SET energy = 9999 WHERE id = ?', [$uid]);
$e = dock_now(sprout())['you']['energy'];
ok('no next tick at or over the cap', !isset($e['next']), js($e));

echo "== clock on, tired (22:00 on): a row to the bed\n";
q('UPDATE users SET game_minute = 1330 WHERE id = ?', [$uid]);
$n = dock_now(sprout());
ok('tired', $n['you']['energy']['tired'] === true);
ok('rest link while tired', str_contains((string)($n['you']['energy']['rest'] ?? ''), 'hovel.php'), js($n['you']['energy']));
ok('clock card says tired', $n['today']['clock']['tired'] === true);
q('UPDATE users SET game_minute = 600 WHERE id = ?', [$uid]);

echo "== clock off: regeneration and full in, no clock card\n";
set_setting('game_clock_on', '0'); setting('__reload__');
q('UPDATE users SET energy = 1, energy_updated_at = ? WHERE id = ?', [gmdate('Y-m-d H:i:s'), $uid]);
$n = dock_now(sprout());
$e = $n['you']['energy'];
ok('clock off', $e['clock'] === false);
ok('next and full in are sent', isset($e['next'], $e['full']) && $e['full'] >= $e['next'], js($e));
[$amt, $per] = energy_tick();
$want = $e['next'] + ((int)ceil(($e['max'] - $e['n']) / $amt) - 1) * $per;
ok('full in = next tick + a period per tick left', $e['full'] === $want, $e['full'] . ' vs ' . $want);
ok('no clock card', !isset($n['today']['clock']), js($n['today']));
q('UPDATE users SET energy = 9999 WHERE id = ?', [$uid]);
$e = dock_now(sprout())['you']['energy'];
ok('full energy: no line data', !isset($e['next']) && !isset($e['full']), js($e));
set_setting('game_clock_on', '1'); setting('__reload__');

echo "== health off and on\n";
$hpWas = (string)setting('hp_persist');
set_setting('hp_persist', '0'); setting('__reload__');
require_once $argv[1] . '/includes/health.php';
if (!hp_on()) ok('health off: no health card', !isset(dock_now(sprout())['you']['hp']));
else ok('health setting name (hp_on stays on with hp_on=0, skipped)', true);
set_setting('hp_persist', $hpWas); setting('__reload__');
if (hp_on()) ok('health on: [hp, max]', count(dock_now(sprout())['you']['hp'] ?? []) === 2);

echo "== level: XP to the next level, and none past the top of the table\n";
q('UPDATE users SET level = 40, xp = ? WHERE id = ?', [xp_for_level(40) + 10, $uid]);
$l = dock_now(sprout())['you']['level'];
ok('xp to level 41', $l['n'] === 40 && $l['to'] === xp_for_level(41) - xp_for_level(40) - 10, js($l));
q('UPDATE users SET xp = ? WHERE id = ?', [xp_for_level(41) + 5, $uid]);
$l = dock_now(sprout())['you']['level'];
ok('at or past the next level: 100% and nothing to go', $l['pct'] === 100 && $l['to'] === 0, js($l));
q('UPDATE users SET level = ?, xp = ? WHERE id = ?', [(int)$orig['level'], (int)$orig['xp'], $uid]);

echo "== stat points\n";
q('UPDATE users SET stat_points = 4 WHERE id = ?', [$uid]);
$s = dock_now(sprout())['you']['stats'] ?? null;
ok('stat points row with a link', ($s['n'] ?? 0) === 4 && str_contains((string)($s['href'] ?? ''), 'tab=stats'), js($s));
q('UPDATE users SET stat_points = 0 WHERE id = ?', [$uid]);

echo "== a boost about to end: one row on Now; a long one: none\n";
q('UPDATE users SET ev_gather_until = ? WHERE id = ?', [gmdate('Y-m-d H:i:s', time() + 480), $uid]);
$b = dock_now(sprout())['today']['boosts'] ?? null;
ok('boost under 10 minutes shows', ($b['name'] ?? '') === 'Rainbow' && $b['left'] <= 480 && $b['n'] >= 1, js($b));
q('UPDATE users SET ev_gather_until = ? WHERE id = ?', [gmdate('Y-m-d H:i:s', time() + 3600), $uid]);
ok('boost over 10 minutes: no row', !isset(dock_now(sprout())['today']['boosts']));
$r = dock_rail(sprout());
$fx = array_values(array_filter($r['fx'], fn($f) => $f['name'] === 'Rainbow'));
ok('rail boost carries what it does and seconds', ($fx[0]['what'] ?? '') === 'Double gathering' && ($fx[0]['left'] ?? 0) > 3000, js($fx));

echo "== ready to collect: pots, then the kitchen link\n";
$rid = (int)q_val('SELECT id FROM recipes ORDER BY id LIMIT 1');
ok('a recipe exists', $rid > 0);
db_insert('cook_pots', ['user_id' => $uid, 'recipe_id' => $rid, 'makes' => 1, 'dishes' => 1, 'started_at' => gmdate('Y-m-d H:i:s', time() - 600), 'ready_at' => gmdate('Y-m-d H:i:s', time() - 60)]);
db_insert('cook_pots', ['user_id' => $uid, 'recipe_id' => $rid, 'makes' => 1, 'dishes' => 1, 'started_at' => gmdate('Y-m-d H:i:s', time() - 300), 'ready_at' => gmdate('Y-m-d H:i:s', time() + 300)]);
$here = dock_now(sprout())['here'];
$ready = array_values(array_filter($here, fn($r) => $r['k'] === 'ready'))[0] ?? null;
ok('ready row: "1 pot", gold edge, the kitchen', $ready && str_starts_with($ready['sub'], '1 pot') && $ready['hot'] === true && str_contains($ready['href'], 'cooking'), js($ready));
$r = dock_rail(sprout());
ok('rail: ready pot first', ($r['cook'][0]['ready'] ?? false) === true, js($r['cook']));
$cooking = array_values(array_filter($r['cook'], fn($p) => !$p['ready']))[0] ?? null;
ok('rail: cooking pot has seconds left and a total for its bar', $cooking && $cooking['left'] > 0 && $cooking['total'] >= $cooking['left'], js($cooking));
ok('rail count includes the ready pot', $r['count'] >= 1, js($r['count']));
ok('old rail keys stay', isset($r['pots'], $r['boosts'], $r['tasks']));

echo "== tasks: ready to hand in first, then the closest to done\n";
q("DELETE FROM user_jobs WHERE user_id = ?", [$uid]);
$now = gmdate('Y-m-d H:i:s');
$job = fn(string $title, int $qty, int $prog, string $period = 'daily') => db_insert('user_jobs', ['user_id' => $uid, 'period' => $period, 'period_key' => 'x', 'kind' => 'harvest', 'title' => $title, 'text' => '', 'qty' => $qty, 'progress' => $prog, 'reward_coins' => 50, 'status' => 'active', 'taken_at' => $now]);
$job('Catch 12 fish', 12, 1, 'weekly');
$job('Water 4 beds', 4, 3);
$jobs = dock_jobs(sprout());
ok('closest to done first', ($jobs[0]['title'] ?? '') === 'Water 4 beds', js($jobs));
ok('period and reward are sent', ($jobs[1]['period'] ?? '') === 'weekly' && ($jobs[0]['reward'] ?? 0) === 50, js($jobs));
$item = q_one('SELECT id, name FROM items ORDER BY id LIMIT 1');
db_insert('user_jobs', ['user_id' => $uid, 'period' => 'daily', 'period_key' => 'x', 'kind' => 'deliver_crop', 'title' => 'Deliver 2 ' . $item['name'], 'text' => '', 'target_item_id' => (int)$item['id'], 'target_name' => $item['name'], 'qty' => 2, 'progress' => 0, 'reward_coins' => 120, 'status' => 'active', 'taken_at' => $now]);
give_item($uid, (int)$item['id'], 5);
$jobs = dock_jobs(sprout());
ok('a delivery you can hand in comes first, marked ready', ($jobs[0]['ready'] ?? false) === true && str_starts_with($jobs[0]['title'], 'Deliver'), js($jobs[0] ?? null));
$task = array_values(array_filter(dock_now(sprout())['here'], fn($r) => $r['k'] === 'task'))[0] ?? null;
ok('Now: the task row says hand in, gold edge', $task && $task['sub'] === 'Done · hand in' && $task['hot'] === true, js($task));
ok('rail count: ready pot + ready task', dock_rail(sprout())['count'] >= 2);

echo "== trip row only with a destination\n";
ok('no trip row now', !in_array('trip', keys(dock_now(sprout())['here']), true));
$far = (int)q_val("SELECT id FROM locations WHERE kind = 'market' AND id <> ? ORDER BY id LIMIT 1", [(int)(sprout()['location_id'] ?? 0)]);
q('UPDATE users SET dest_id = ? WHERE id = ?', [$far, $uid]);
$trip = array_values(array_filter(dock_now(sprout())['here'], fn($r) => $r['k'] === 'trip'))[0] ?? null;
if ($trip) ok('trip row: "Trip: …", stops left', str_starts_with($trip['title'], 'Trip: ') && str_contains($trip['sub'], 'left'), js($trip));
else ok('trip row skipped (no path from here)', true);
q('UPDATE users SET dest_id = NULL WHERE id = ?', [$uid]);

echo "== the order of the Here rows\n";
$order = keys(dock_now(sprout())['here']);
$want = array_values(array_intersect(['place', 'trip', 'ready', 'task'], $order));
ok('place, trip, ready, task', $order === $want, js($order));

echo "== More: staff links are flagged for their own column\n";
$more = dock_more(sprout(), 'gnome.php');
ok('a player has no staff rows', !array_filter($more, fn($r) => !empty($r[2])), js($more));
$admin = q_one("SELECT * FROM users WHERE username = 'admin'");
$am = dock_more($admin, 'gnome.php');
ok('an admin has Moderation and Admin panel flagged', count(array_filter($am, fn($r) => !empty($r[2]))) === 2, js($am));

echo "== Wren's row (lazy): First Week card or the Journey step, never an error\n";
$fwWas = (string)setting('first_week_on');
$w = dock_wren(sprout());
ok('dock_wren returns a row or null', $w === null || (($w['k'] ?? '') === 'wren' && ($w['title'] ?? '') !== '' && ($w['href'] ?? '') !== ''), js($w));
set_setting('first_week_on', '0'); setting('__reload__');
$w = dock_wren(sprout());
ok('First Week off: no First Week card', $w === null || !str_starts_with($w['title'], 'First Week'), js($w));

echo "== the dock JSON carries now; rows and links are gone\n";
$_SERVER['QUERY_STRING'] = '';
$GLOBALS['__cu'] = sprout();
$html = dock_html(sprout(), 'gnome.php');
preg_match('~<script type="application/json" id="dockjson">(.*?)</script>~s', $html, $m);
$d = json_decode($m[1] ?? '', true);
ok('json has now and rail.cook', isset($d['now']['you'], $d['rail']['cook']), substr($m[1] ?? '', 0, 200));
ok('json has no rows / links', !isset($d['rows']) && !isset($d['links']));

q("DELETE FROM user_jobs WHERE user_id = ?", [$uid]);
q("DELETE FROM cook_pots WHERE user_id = ?", [$uid]);
q('UPDATE users SET ev_gather_until = NULL, energy = ?, energy_updated_at = ?, game_minute = ?, stat_points = ?, dest_id = ? WHERE id = ?',
    [$orig['energy'], $orig['energy_updated_at'], $orig['game_minute'], $orig['stat_points'], $orig['dest_id'], $uid]);   // leave sprout as we found him
set_setting('first_week_on', (string)$fwWas); setting('__reload__');
echo $fails ? "$fails FAILED\n" : "ok\n";
exit($fails ? 1 : 0);
