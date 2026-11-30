<?php
// 2.9.88: arrange a Trail walk for the browser session of the logged-in player "sprout" (php tests/wander_midroute.php GAME_DIR): level 30, energy 90, a tile walk on route 312.
$_SERVER['SCRIPT_NAME'] = '/adventure.php';
require $argv[1] . '/includes/bootstrap.php'; require_once $argv[1] . '/includes/adventure.php'; require_once $argv[1] . '/includes/trail_tiles.php';
$u = q_one("SELECT * FROM users WHERE username = 'sprout'");
q("UPDATE expeditions SET status = 'done' WHERE user_id = ?", [$u['id']]);
q("UPDATE routes SET kind = 'road' WHERE id = 312"); $r = q_one('SELECT * FROM routes WHERE id = 312');
q("UPDATE users SET location_id = ?, level = 30, energy = 90 WHERE id = ?", [$r['a_id'], $u['id']]);
$u = q_one('SELECT * FROM users WHERE id = ?', [$u['id']]); [$ok, $m] = start_expedition($u, 312);
echo $ok ? "walk started\n" : "no walk: $m\n";
