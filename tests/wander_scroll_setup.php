<?php
// php tests/wander_scroll_setup.php GAMEDIR SESSION_ID [start|find] : for tests/wander_scroll.js.
//   start: the "sprout" gnome (level 57, energy 200) forgets the places near Cloverholt, wanders 5 steps out from it and finds one (offered in that browser session).
//   find:  on that wander, one more hidden place is found (as explore_deeper does), and the page is told to play the find.
// Prints JSON: {"found": N, "total": M, "place": "<name of the place just found>", "depth": D}.
$_SERVER['SCRIPT_NAME'] = '/adventure.php';
session_save_path('/tmp'); session_name('garden_sess'); session_id($argv[2]); session_start();
require $argv[1] . '/includes/bootstrap.php';
require_once $argv[1] . '/includes/adventure.php';
require_once $argv[1] . '/includes/explore.php';
$mode = $argv[3] ?? 'start';
$home = (int)q_val("SELECT l.id FROM locations l WHERE l.kind = 'village' AND EXISTS (SELECT 1 FROM routes r WHERE r.kind = 'road' AND (r.a_id = l.id OR r.b_id = l.id))
    AND EXISTS (SELECT 1 FROM routes s WHERE s.kind = 'side' AND s.a_id = l.id) ORDER BY l.name = 'Cloverholt' DESC, l.id LIMIT 1");
$u = q_one("SELECT * FROM users WHERE username = 'sprout'");
$uid = (int)$u['id'];
if ($mode === 'start') {
    q("UPDATE users SET level = 57, energy = 200, location_id = ?, tour_step = 0 WHERE id = ?", [$home, $uid]);
    q("UPDATE expeditions SET status = 'done' WHERE user_id = ? AND status = 'active'", [$uid]);
    q("DELETE FROM user_encyclopedia WHERE user_id = ? AND entry_id IN (SELECT id FROM encyclopedia_entries WHERE unlock_key LIKE 'village:%' OR unlock_key LIKE 'landmark:%')", [$uid]);
    $u = q_one("SELECT * FROM users WHERE id = ?", [$uid]);
    [$ok, $msg] = explore_start($u);
    if (!$ok) { echo json_encode(['error' => $msg]) . "\n"; exit(1); }
    $exp = active_expedition($uid);
    $exp['depth'] = 5; $exp['step'] = 5; $exp['level'] = explore_level($u, 5, $exp); $exp['trail'] = json_encode([1, 2, 3, 4, 5]); $exp['encounter'] = null;
    unset($_SESSION['wander_move']);
} else {
    q("UPDATE users SET energy = 200 WHERE id = ?", [$uid]);
    $exp = active_expedition($uid);
    if (!$exp) { echo json_encode(['error' => 'no wander']) . "\n"; exit(1); }
}
$line = explore_discover($u, $exp);
if ($line) exp_log($exp, $line);
save_exp($exp);
if ($mode === 'find' && $line) { $fl = explore_found_list($exp); $_SESSION['wander_move'] = ['id' => (int)$exp['id'], 'do' => 'roam', 'from' => (int)$exp['depth'], 'found' => (int)end($fl)['id'], 't' => time()]; }
[$found, $total] = explore_places_left($u, $home);
$name = (string)q_val('SELECT name FROM locations WHERE id = ?', [(int)($_SESSION['explore_found'] ?? 0)]);
session_write_close();
echo json_encode(['found' => $found, 'total' => $total, 'place' => $name, 'depth' => (int)$exp['depth']]) . "\n";
