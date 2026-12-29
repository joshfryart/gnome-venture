<?php
// Compares the account "sprout" in the MySQL site with the save made from its backup, row by row and column by column. Changes nothing.
// Usage: port_compare.php <site game folder> <save's sqlite file> <loaded|finished|upgraded>
// upgraded = the site ran an earlier version: the player's rows must all still be there; columns that the game's own upgrade changed are listed.
declare(strict_types=1);
$c = (require $argv[1] . '/config.php')['db'];
$o = [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC, PDO::ATTR_EMULATE_PREPARES => false];
$my = new PDO("mysql:host={$c['host']};port={$c['port']};dbname={$c['name']};charset=utf8mb4", $c['user'], $c['pass'], $o);
$li = new PDO('sqlite:' . $argv[2], null, null, $o);
$phase = $argv[3];
$me = (int)$my->query("SELECT id FROM users WHERE username = 'sprout'")->fetchColumn();
$plots = array_map('intval', $my->query("SELECT id FROM plots WHERE user_id = $me")->fetchAll(PDO::FETCH_COLUMN));
$who = ['user_id', 'from_id', 'to_id', 'poster_id', 'taker_id', 'mentor_id', 'newcomer_id', 'seller_id', 'friend_id', 'blocker_id', 'blocked_id', 'to_user', 'helper_id', 'planted_by', 'restored_by', 'founder_id', 'author_id', 'created_by', 'closed_by', 'reporter_id', 'handled_by', 'target_id'];
$noPlayer = ['expeditions' => ['from_id', 'to_id'], 'garden_hires' => ['helper_id'], 'stop_errands' => []];
$child = ['garden_pal_memory' => ['tile_id', 'plot_tiles'], 'trek_flags' => ['run_id', 'trek_runs'], 'trek_pack' => ['run_id', 'trek_runs'], 'trek_party' => ['run_id', 'trek_runs'], 'trek_recruits' => ['run_id', 'trek_runs']];
$parents = [];
foreach (['plot_tiles', 'trek_runs'] as $t) $parents[$t] = array_map('intval', $my->query("SELECT id FROM $t WHERE user_id = $me")->fetchAll(PDO::FETCH_COLUMN));
$norm = static function ($v) { if ($v === null) return null; if (is_numeric($v) && !preg_match('/^0\d/', (string)$v) && strlen((string)$v) < 16) return (string)($v + 0); return (string)$v; };
$have = $li->query("SELECT name FROM sqlite_master WHERE type='table' AND name NOT LIKE 'sqlite_%'")->fetchAll(PDO::FETCH_COLUMN);
if ($phase === 'upgraded') {
    $n = 0; $lost = 0;
    foreach (array_intersect($my->query('SHOW TABLES')->fetchAll(PDO::FETCH_COLUMN), $have) as $t) {
        $f = $my->query("SHOW COLUMNS FROM $t")->fetchAll(PDO::FETCH_COLUMN);
        $w = $t === 'users' ? 'id' : 'user_id';
        if (!in_array($w, $f, true) || !in_array('id', $f, true) || in_array($t, ['admin_log', 'login_attempts', 'password_resets', 'player_friends', 'player_blocks'], true)) continue;
        $d = [];
        foreach ($my->query("SELECT * FROM $t WHERE $w = $me")->fetchAll() as $r) {
            $n++; $x = $li->query("SELECT * FROM $t WHERE id = " . (int)$r['id'])->fetch();
            if (!$x) { $lost++; echo "FAIL $t {$r['id']} is gone\n"; continue; }
            foreach ($r as $k => $v) if ($norm($v) !== $norm($x[$k] ?? null)) $d[$k] = json_encode([$v, $x[$k] ?? null]);
        }
        if ($d) echo "$t changed: ", substr(json_encode($d), 0, 600), "\n";
    }
    echo "$n of the player's rows looked at, $lost gone\n";
    exit($lost ? 1 : 0);
}
$fail = 0; $same = 0; $mineRows = 0; $left = []; $names = [];
foreach ($my->query('SHOW TABLES')->fetchAll(PDO::FETCH_COLUMN) as $t) {
    $a = $my->query("SELECT * FROM $t")->fetchAll();
    if (!in_array($t, $have, true)) { if ($a) { echo "FAIL $t has ", count($a), " rows on the site and no table in the app\n"; $fail++; } continue; }
    $b = $li->query("SELECT * FROM $t")->fetchAll();
    $cols = $a ? array_keys($a[0]) : [];
    if ($b && $a && ($x = array_diff($cols, array_keys($b[0])))) { echo "FAIL $t: columns not in the app: ", implode(', ', $x), "\n"; $fail++; }
    $pc = $t === 'town_meets' ? ['a_id', 'b_id'] : array_values(array_diff(array_intersect($cols, $who), $noPlayer[$t] ?? []));
    $key = static fn(array $r) => json_encode(array_map($norm, array_values(array_intersect_key(array_merge(array_flip($cols), $r), array_flip($cols)))));
    $set = []; foreach ($b as $r) $set[$key($r)] = ($set[$key($r)] ?? 0) + 1;
    foreach ($a as $r) {
        $is = $t === 'users' ? (int)$r['id'] === $me : false;
        foreach ($pc as $k) if ((int)$r[$k] === $me) $is = true;
        if (isset($r['plot_id']) && in_array((int)$r['plot_id'], $plots, true)) $is = true;
        if (isset($child[$t])) $is = in_array((int)$r[$child[$t][0]], $parents[$child[$t][1]], true);
        $shared = !isset($child[$t]) && !$pc && !isset($r['plot_id']) && $t !== 'users';
        if (isset($set[$key($r)])) { $same++; if ($is) $mineRows++; if ($is) $names[$t] = 1; if (--$set[$key($r)] === 0) unset($set[$key($r)]); }
        elseif ($is || $shared) $left[$t][] = $r;
    }
    foreach (array_keys($set) as $k) $left['only in the app: ' . $t][] = array_combine($cols ?: ['row'], $cols ? json_decode($k, true) : [$k]);
    foreach ($b as $r) foreach ($pc as $k) if ((int)$r[$k] > 0 && (int)$r[$k] !== $me) {
        $g = $li->query('SELECT username FROM users WHERE id = ' . (int)$r[$k])->fetchColumn();
        if ($g !== 'gone_' . (int)$r[$k]) { echo "FAIL $t.$k in the app still names player {$r[$k]}\n"; $fail++; }
    }
}
echo "$same rows the same, $mineRows of them the player's, in ", count($names), " tables\n";
// what may differ, and why
$ok = ['admin_log', 'login_attempts', 'password_resets', 'reports', 'player_friends', 'player_blocks', 'sights_shared_reports', 'pal_gift_days', 'garden_react_notes', 'garden_waterings'];
if ($phase === 'finished') $ok = array_merge($ok, ['trade_offers', 'only in the app: trade_offers', 'player_jobs', 'only in the app: player_jobs', 'pmentor_links', 'town_rps', 'only in the app: notices', 'user_items', 'only in the app: user_items', 'user_items_ever', 'only in the app: user_items_ever', 'settings', 'only in the app: settings']);
foreach ($left as $t => $rows) {
    $why = in_array($t, $ok, true) ? 'as planned' : null;
    if ($t === 'settings' || $t === 'only in the app: settings') { $bad = array_filter($rows, fn($r) => !preg_match('/^(site_url|base_url|mail_|sso_|maintenance_mode|registration_open|guest_open|app_|trusted_proxy|vote_url|google_|bing_|boot_)/', $r['name'])); $why = $bad ? null : 'the site\'s own set-up'; $rows = $bad ?: $rows; }
    if (str_ends_with($t, 'users')) {
        $x = array_filter($rows, fn($r) => (int)$r['id'] === $me);
        if ($t === 'users') { $s = $x ? current($x) : null; $p = $li->query("SELECT * FROM users WHERE id = $me")->fetch(); $d = []; if ($s) foreach ($s as $k => $v) if ($norm($v) !== $norm($p[$k])) $d[] = $k;
            $extra = array_diff($d, ['email', 'password_hash', 'guest_ip', 'reg_ip_hash', 'verify_hash', 'verify_expires', 'email_nudges'], $phase === 'finished' ? ['coins'] : []); $why = $extra ? null : 'only ' . implode(', ', $d); }
        else { $x = array_filter($rows, fn($r) => (int)$r['id'] !== $me && !str_starts_with((string)$r['username'], 'gone_')); $why = $x ? null : 'nameless stand-ins'; }
    }
    if (!$why && in_array(preg_replace('/^only in the app: /', '', $t), ['stop_adoptions', 'landmarks', 'community_beds', 'news', 'puzzle_pics', 'puzzle_tournaments'], true)) $why = 'other players\' ids emptied';
    if ($why) echo 'ok   ', $t, ': ', count($rows), " differ ($why)\n"; else { echo "FAIL $t: ", count($rows), ' rows differ, first: ', substr(json_encode(current($rows), JSON_UNESCAPED_UNICODE), 0, 400), "\n"; $fail++; }
}
$raw = (string)file_get_contents($argv[2]);
foreach (['secret-hash', 'Private moss', 'moss@b.local', 's@b.local', 's3crets3cret', 'site@b.local'] as $x) if (str_contains($raw, $x)) { if ($phase === 'finished') { echo "FAIL the save file still holds \"$x\"\n"; $fail++; } }
echo $fail ? "$fail PROBLEMS\n" : "all good\n";
exit($fail ? 1 : 0);
