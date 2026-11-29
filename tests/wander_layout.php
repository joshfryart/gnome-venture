<?php
// php tests/wander_layout.php GAMEDIR SESSION_ID : for tests/wander_layout.js. The "sprout" gnome (level 57, energy 200) wanders 5 steps out from Cloverholt
// with nothing in front of it, and the place it just found is offered (explore_found in that browser session), as in the owner's screenshot.
$_SERVER['SCRIPT_NAME'] = '/adventure.php';
session_save_path('/tmp'); session_name('garden_sess'); session_id($argv[2]); session_start();
require $argv[1] . '/includes/bootstrap.php';
require_once $argv[1] . '/includes/adventure.php';
$home = (int)q_val("SELECT l.id FROM locations l WHERE l.kind = 'village' AND EXISTS (SELECT 1 FROM routes r WHERE r.kind = 'road' AND (r.a_id = l.id OR r.b_id = l.id))
    AND EXISTS (SELECT 1 FROM routes s WHERE s.kind = 'side' AND s.a_id = l.id) ORDER BY l.name = 'Cloverholt' DESC, l.id LIMIT 1");
$u = q_one("SELECT * FROM users WHERE username = 'sprout'");
q("UPDATE users SET level = 57, energy = 200, location_id = ?, tour_step = 0 WHERE id = ?", [$home, $u['id']]);
q("UPDATE expeditions SET status = 'done' WHERE user_id = ? AND status = 'active'", [$u['id']]);
$u = q_one("SELECT * FROM users WHERE username = 'sprout'");
[$ok, $msg] = explore_start($u);
if (!$ok) { echo "FAIL could not wander off: $msg\n"; exit(1); }
$exp = active_expedition((int)$u['id']);
$exp['depth'] = 5; $exp['step'] = 5; $exp['level'] = 4; $exp['trail'] = json_encode([1, 2, 3, 4, 5]); $exp['encounter'] = null;
$found = explore_discover($u, $exp);   // a hidden place of this stop (sets explore_found); once all are known, offer the first side path's place
if ($found) exp_log($exp, $found);
else $_SESSION['explore_found'] = (int)q_val("SELECT b_id FROM routes WHERE kind = 'side' AND a_id = ? ORDER BY id LIMIT 1", [$home]);
save_exp($exp);
$name = (string)q_val('SELECT name FROM locations WHERE id = ?', [(int)$_SESSION['explore_found']]);
session_write_close();
echo "found " . $name . "\n";
