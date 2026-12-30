<?php
// The Admin page of the app: never on a website, and every button does what it says to this gnome's save.
declare(strict_types=1);
putenv('GV_TOKEN');
require __DIR__ . '/rw_app.php';
$uid = rw_app(true);
rw_load_modules();
foreach (['layout', 'mend_now', 'health', 'game_clock', 'keeper'] as $f) require_once APP_ROOT . '/includes/' . $f . '.php';
$me = fn(): array => q_one('SELECT * FROM users WHERE id = ?', [$uid]);
$do = fn(string $what, array $in = []): array => keeper_do($me(), $what, $in);
$slugs = fn(): array => array_column(rwh_nav__solo([], $me())['Together'], 4);

ok('without the app’s own server there is no Admin', !admin_app() && !in_array('admin', $slugs(), true));
putenv('GV_TOKEN=abc');
ok('the app has Admin under Together', admin_app() && in_array('admin', $slugs(), true));
$id = (int)q_val('SELECT MIN(id) FROM items');
$had = (int)q_val('SELECT COALESCE(SUM(qty), 0) FROM user_items WHERE user_id = ? AND item_id = ?', [$uid, $id]);
ok('an item lands in the satchel', $do('item', ['id' => $id, 'n' => 10])[0] && (int)q_val('SELECT SUM(qty) FROM user_items WHERE user_id = ? AND item_id = ?', [$uid, $id]) === $had + 10);
ok('no such item, no such button', !$do('item', ['id' => 99999999])[0] && !$do('nonsense')[0] && !$do('item', ['id' => ['x']])[0]);
$c = (int)$me()['coins'];
ok('Petals', $do('coins', ['n' => 1000])[0] && (int)$me()['coins'] === $c + 1000);

$do('level', ['n' => 20]); $a = $me();
ok('up to level 20, with its stat points', (int)$a['level'] === 20 && (int)$a['xp'] === xp_for_level(20) && (int)$a['stat_points'] >= 19);
$do('level', ['n' => 5]); $b = $me();
ok('down to level 5, points kept', (int)$b['level'] === 5 && (int)$b['xp'] === xp_for_level(5) && (int)$b['stat_points'] === (int)$a['stat_points']);
$do('level', ['n' => 5000]);
ok('never past the top', (int)$me()['level'] === gnome_max_level());

$do('level', ['n' => 3]); $p = (int)$me()['stat_points'];
ok('mend to the Great Repair', $do('mend', ['code' => 'NA', 'n' => 19])[0] && mend_great_open($uid, 'NA') && !mend_lamp_lit($uid, 'NA'));
ok('mending from here pays no levels', (int)$me()['level'] === 3 && (int)$me()['stat_points'] === $p);
[$okJ, $msg] = $do('jump', ['code' => 'CA']); $u = $me();
ok('jump to the third region: there, at its level, the two before it mended', $okJ && (int)$u['level'] === R5_FLOOR['CA'] && (int)$u['location_id'] === (int)mend_town('CA')['id'] && mend_lamp_lit($uid, 'NA') && mend_lamp_lit($uid, 'NWE') && !mend_lamp_lit($uid, 'CA') && mend_region_open($uid, 'CA'), $msg);
ok('and no place of it is mended yet', mend_region_steps($uid, 'CA') === 0);
$pl = keeper_places();
ok('places to stand in: hub, and town, seven places, Great Repair and lair of every region', count($pl) >= 1 + 5 * 9, (string)count($pl));
$last = array_key_last($pl);
ok('stand there', $do('go', ['n' => $last])[0] && (int)$me()['location_id'] === $last && !$do('go', ['n' => 99999999])[0]);
$d = (int)$me()['game_day'];
ok('three days on', $do('sleep', ['n' => 3])[0] && (int)$me()['game_day'] === $d + 3);
$h = '';
foreach (array_keys(KEEPER_TABS) as $t) $h .= keeper_html($me(), $t, 'radish');
ok('every tab draws', substr_count($h, '<form') > 20 && str_contains($h, 'Radish'));
$bad = array_filter(KEEPER_PAGES, fn(array $x): bool => !is_file(APP_ROOT . '/' . strtok($x[0], '?')));
ok('the older pages it links are there', !$bad);
rw_app_end();
