<?php
// Fills every table that knows about players with made-up rows: some of the player "sprout", some of a stranger, some shared by both.
// Usage: port_seed.php <installed MySQL copy of the game>. Only for tests, never a real site.
declare(strict_types=1);
chdir($argv[1]); $_SERVER['HTTP_HOST'] = 'x'; $_SERVER['REQUEST_METHOD'] = 'GET';
require 'includes/bootstrap.php';
if (($CONFIG['db']['host'] ?? '') !== '127.0.0.1' || ($CONFIG['db']['name'] ?? '') !== 'gv') exit("not the test database\n");
foreach (['catfish' => 'catfish_ensure', 'pfcodex' => 'pfcx_ensure', 'pfintro' => 'pfi_ensure', 'pfight_game' => 'pbox_ensure'] as $f => $fn) { require_once "includes/$f.php"; $fn(); }
pfcx_parts_ensure(); pmod_ensure();
$me = (int)q_val("SELECT id FROM users WHERE username = 'sprout'");
q("UPDATE users SET role = 'admin', deleted_at = NULL WHERE id = ?", [$me]);
$other = [];
foreach (['moss' => 0, 'fern' => 0, 'visitor1' => 1] as $n => $guest) $other[] = db_insert('users', ['username' => $n, 'email' => "$n@b.local", 'password_hash' => 'secret-hash-' . $n, 'gnome_name' => "Private $n", 'guest' => $guest, 'created_at' => now(), 'last_seen' => now()]);
[$o1, $o2] = $other;
$n = 500000;
$val = function (array $c, int $k) use (&$n) {
    $t = strtolower($c['COLUMN_TYPE']); $len = (int)($c['CHARACTER_MAXIMUM_LENGTH'] ?? 0); $name = $c['COLUMN_NAME'];
    if ($name === 'status') return 'closed' === substr('closed', 0, $len) ? 'closed' : substr('done', 0, $len);
    if (in_array($name, ['give_items', 'want_items'], true)) return '{"1":2}';
    if (str_contains($t, 'int')) return str_contains($t, 'tinyint') ? $k % 100 : ++$n;
    if (preg_match('/decimal|float|double/', $t)) return $k + 0.5;
    if ($t === 'datetime' || $t === 'timestamp') return '2026-0' . (1 + $k % 9) . '-03 04:05:06';
    if ($t === 'date') return '2026-01-0' . (1 + $k % 9);
    $s = ++$n . " it's \"q\" \\ back\\n; (a), 'b'),\n('x\r\n🌱é\t--%";
    return mb_substr($s, 0, max(1, min($len ?: 200, 200)));
};
$pl = ['plots' => []];
$rows = 0;
$plotOf = [$me => (int)q_val('SELECT id FROM plots WHERE user_id = ?', [$me])];
$ref = '/^(user_id|from_id|to_id|poster_id|taker_id|mentor_id|newcomer_id|helper_id|seller_id|friend_id|blocker_id|blocked_id|to_user|planted_by|restored_by|founder_id|author_id|created_by|closed_by|reporter_id|handled_by)$/';
$tables = q("SELECT TABLE_NAME FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() ORDER BY TABLE_NAME = 'plots' DESC, TABLE_NAME IN ('plot_tiles', 'trek_runs', 'feedback') DESC, TABLE_NAME")->fetchAll(PDO::FETCH_COLUMN);
$child = ['garden_pal_memory' => ['tile_id', 'plot_tiles'], 'trek_flags' => ['run_id', 'trek_runs'], 'trek_pack' => ['run_id', 'trek_runs'], 'trek_party' => ['run_id', 'trek_runs'], 'trek_recruits' => ['run_id', 'trek_runs'], 'feedback_replies' => ['feedback_id', 'feedback']];
$made = [];
foreach ($tables as $t) {
    if (in_array($t, ['users', 'landmarks', 'news', 'community_beds', 'settings'], true)) continue;
    $cols = q('SELECT * FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? ORDER BY ORDINAL_POSITION', [$t])->fetchAll();
    $names = array_column($cols, 'COLUMN_NAME');
    $pc = array_values(array_filter($names, fn($c) => preg_match($ref, $c) && !(($t === 'expeditions' && $c !== 'user_id') || ($t === 'garden_hires' && $c === 'helper_id'))));
    if ($t === 'town_meets') $pc = ['a_id', 'b_id'];
    if (in_array($t, ['routes', 'roads'], true)) continue;
    if (!$pc && !in_array('plot_id', $names, true) && !isset($child[$t])) continue;
    // who: mine, a stranger's, and for two-sided tables both ways round
    foreach (count($pc) > 1 ? [[$me, $o1], [$o1, $me], [$o1, $o2], [$me, $o2]] : [[$me], [$me], [$o1], [$o2]] as $k => $who) {
        $r = [];
        foreach ($cols as $c) {
            if (str_contains($c['EXTRA'], 'auto_increment')) continue;
            $r[$c['COLUMN_NAME']] = $val($c, $k);
        }
        foreach ($pc as $i => $c) $r[$c] = $who[$i] ?? null;
        if ($t !== 'plots' && isset($r['plot_id'])) $r['plot_id'] = $made['plots'][$who[0]][$k % 2] ?? $made['plots'][$who[0]][0];
        if (isset($child[$t])) $r[$child[$t][0]] = $made[$child[$t][1]][$k < 2 ? $me : $o1][$k % 2] ?? 0;
        if ($t === 'trade_offers' || $t === 'player_jobs') { $r['status'] = 'open'; if ($t === 'player_jobs') { $r['escrow'] = 1000 + $k; $r['user_job_id'] = null; } else $r['give_coins'] = 70 + $k; }
        try { $id = db_insert($t, $r); $rows++; $made[$t][$who[0]][] = $id; }
        catch (PDOException $e) { echo "  $t: ", substr($e->getMessage(), 0, 160), "\n"; }
    }
}
q('UPDATE landmarks SET restored_by = ?, restored_at = ? ORDER BY id LIMIT 1', [$o1, now()]);
q('UPDATE community_beds SET planted_by = ? ORDER BY id LIMIT 3', [$o1]);
q('UPDATE community_beds SET planted_by = ? ORDER BY id DESC LIMIT 1', [$me]);
set_setting('sso_secret', str_repeat('s3cret', 8)); set_setting('mail_from', 'site@b.local');
echo "$rows made-up rows, player $me\n";
