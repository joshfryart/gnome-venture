<?php
// "I know my way around": the first 30 minutes skipped from the welcome screen (tour5_skip in includes/tour5.php).
// Usage: php tests/tour5_skip.php
require __DIR__ . '/rw_app.php';
$uid = rw_app();
$_SESSION = [];
$_SERVER['SCRIPT_NAME'] = '/tour.php';
require_once APP_ROOT . '/includes/tour.php';
tour5_load();
$u = fn(): array => q_one('SELECT * FROM users WHERE id = ?', [$uid]);
q('UPDATE users SET tour_step = 1 WHERE id = ?', [$uid]);
tour5_skip($uid);
ok('it is day 2', (int)$u()['game_day'] === 1, (string)$u()['game_day']);
ok('Poppyburrow is mended, all four steps', count(tour5_mended($uid, 'v-na-1-1')) === 4, json_encode(tour5_mended($uid, 'v-na-1-1')));
ok('one hatchet, no tour, not on a walk', tour5_qty($uid, 'hatchet') === 1 && (int)$u()['tour_step'] === 0 && !active_expedition($uid));
ok('the seeds of the basket are still there', tour5_qty($uid, 'radish-seed') === 6);
$was = [$u()['coins'], $u()['game_day']];
tour5_skip($uid);
ok('twice gives nothing twice', $was === [$u()['coins'], $u()['game_day']] && tour5_qty($uid, 'hatchet') === 1);
rw_app_end();
