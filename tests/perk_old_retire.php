<?php
// 2.9.89: the old 7-day perks are retired by default (setting perk_old_retired, default 1, with lasting marks on; includes/player_perks.php).
// On: the old perks give nothing (mark_vs_old never takes the old one), their rows are not shown (Perks popover, header effects); each gnome with an old
// perk still running is settled exactly once (10 Petals per day left, rows end yesterday, one notice); off = unchanged.
// php tests/perk_old_retire.php GAME_DIR   (an installed game, player "sprout"; walk.sh installs one).
$_SERVER['SCRIPT_NAME'] = '/gnome.php';
require $argv[1] . '/includes/bootstrap.php';
require_once $argv[1] . '/includes/gnome.php';
require_once $argv[1] . '/includes/stops.php';
require_once $argv[1] . '/includes/stop_living.php';
require_once $argv[1] . '/includes/player_perks.php';
require_once $argv[1] . '/includes/stop_mark_hooks.php';
require_once $argv[1] . '/includes/trade.php';
$fails = 0;
set_exception_handler(function (Throwable $e) { echo '  EXCEPTION ' . get_class($e) . ': ' . $e->getMessage() . ' @ ' . basename($e->getFile()) . ':' . $e->getLine() . "\n"; exit(1); });
function ok(string $what, bool $cond, string $extra = ''): void { global $fails; echo ($cond ? '  ok   ' : '  FAIL ') . $what . ($cond ? '' : "  $extra") . "\n"; if (!$cond) $fails++; }
$u = q_one("SELECT * FROM users WHERE username = 'sprout'");
$uid = (int)$u['id'];
$row = fn() => q_one('SELECT * FROM users WHERE id = ?', [$uid]);
$GLOBALS['CURRENT_USER'] = $row();
$other = (int)q_val("SELECT id FROM users WHERE username <> 'sprout' ORDER BY id LIMIT 1");
$coins = fn(int $id) => (int)q_val('SELECT coins FROM users WHERE id = ?', [$id]);
$notes = fn(int $id) => (int)q_val("SELECT COUNT(*) FROM notices WHERE user_id = ? AND text LIKE 'Your old 7-day perks have been retired%'", [$id]);
$loc = (int)q_val("SELECT id FROM locations WHERE kind = 'village' ORDER BY id LIMIT 1");
$today = player_perks_today_of($uid);
$day = fn(int $n) => gmdate('Y-m-d', strtotime($today . ' 12:00:00 UTC ' . ($n >= 0 ? '+' : '') . $n . ' days'));
$setup = function () use ($uid, $other, $loc, $day) {
    q('DELETE FROM player_perks WHERE user_id IN (?, ?)', [$uid, $other]);
    q("DELETE FROM notices WHERE user_id IN (?, ?)", [$uid, $other]);
    db_insert('player_perks', ['user_id' => $uid, 'perk_key' => 'bright_mood', 'meter' => 'cheer', 'until' => $day(2), 'from_location_id' => $loc]);   // 3 days left
    db_insert('player_perks', ['user_id' => $uid, 'perk_key' => 'silver_tongue', 'meter' => 'cheer', 'until' => $day(0), 'from_location_id' => $loc]);   // 1 day left
    db_insert('player_perks', ['user_id' => $uid, 'perk_key' => 'light_feet', 'meter' => 'repairs', 'until' => $day(-3), 'from_location_id' => $loc]);   // ran out
    if ($other) db_insert('player_perks', ['user_id' => $other, 'perk_key' => 'light_feet', 'meter' => 'repairs', 'until' => gmdate('Y-m-d', strtotime(player_perks_today_of($other) . ' 12:00:00 UTC -1 day')), 'from_location_id' => $loc]);   // only an old, ended one (by that gnome's own game day)
};

echo "== the default\n";
q("DELETE FROM settings WHERE name IN ('perk_old_retired', 'stop_marks_open')"); setting('__reload__');
ok('perk_old_retired defaults to 1 and lasting marks are on: retired', (settings_schema()['perk_old_retired']['default'] ?? '') === '1' && player_perks_retired());

echo "== off: unchanged\n";
set_setting('perk_old_retired', '0'); setting('__reload__');
$setup(); player_perks_active($uid, true);
ok('the old perks run (2 of 3 rows)', player_perk($uid, 'bright_mood') && player_perk($uid, 'silver_tongue') && !player_perk($uid, 'light_feet'));
ok('their rows show in the Perks card and the header effects', str_contains(player_perks_html($uid), 'Bright Mood') && count(player_perk_effects($uid)) === 2);
ok('mark_vs_old takes the old perk when it is larger', mark_vs_old($uid, 'xp', [], 'bright_mood', 'perk_bright_mood')[0] === (int)setting('perk_bright_mood') && (int)setting('perk_bright_mood') > 0);
$c0 = $coins($uid);
ok('nothing is paid while off', player_perks_retire_pay($uid) === 0 && $coins($uid) === $c0 && !q_val("SELECT 1 FROM player_perks WHERE perk_key = '_retired'"));

echo "== on\n";
set_setting('perk_old_retired', '1'); setting('__reload__'); player_perks_active($uid, true);
ok('the old perks stop', !player_perk($uid, 'bright_mood') && !player_perk($uid, 'silver_tongue') && player_perk_pct($uid, 'bright_mood', 'perk_bright_mood') === 0);
ok('mark_vs_old never takes the old one', mark_vs_old($uid, 'xp', [], 'bright_mood', 'perk_bright_mood')[0] === 0);
ok('no rows in the header effects', player_perk_effects($uid) === []);
$card = stop_perk_body($row(), q_one('SELECT * FROM locations WHERE id = ?', [$loc]));
ok('the Perks popover shows no old rows (no "Your perks (work everywhere)", no Bright Mood)', !str_contains($card, 'Your perks (work everywhere)') && !str_contains($card, 'Bright Mood'), substr(strip_tags($card), 0, 300));
$paid = player_perks_retire_pay($uid);
ok('settled: 10 Petals a day left (3 + 1 days = 40)', $paid === 40 && $coins($uid) === $c0 + 40, $paid . ' / ' . ($coins($uid) - $c0));
ok('one notice: "Your old 7-day perks have been retired: ..." naming them', $notes($uid) === 1 && str_contains((string)q_val('SELECT text FROM notices WHERE user_id = ? ORDER BY id DESC LIMIT 1', [$uid]), 'Bright Mood (3 days left), Silver Tongue (1 day left)'), (string)q_val('SELECT text FROM notices WHERE user_id = ? ORDER BY id DESC LIMIT 1', [$uid]));
ok('again: nothing (exactly once)', player_perks_retire_pay($uid) === 0 && $coins($uid) === $c0 + 40 && $notes($uid) === 1);
$ra = player_perks_retire_all();
ok('the boot step for everyone pays nobody twice; a gnome with only an ended perk gets no Petals and no notice', $ra === 0 && $coins($uid) === $c0 + 40 && (!$other || $notes($other) === 0), json_encode([$ra, $coins($uid) - $c0, $other, $notes($other)]));
set_setting('perk_old_retired', '0'); setting('__reload__'); player_perks_active($uid, true);
ok('switched off again: the paid days do not come back', !player_perk($uid, 'bright_mood') && !player_perk($uid, 'silver_tongue'));
set_setting('perk_old_retired', '1'); setting('__reload__');
ok('... and on again pays nothing more', player_perks_retire_pay($uid) === 0 && $coins($uid) === $c0 + 40);

echo "== on a page (the notice shows once)\n";
$setup(); q("DELETE FROM player_perks WHERE perk_key = '_retired'");
$GLOBALS['CURRENT_USER'] = $row(); $_SESSION = [];
ob_start(); page_header('Test'); ob_end_clean();
$fl = json_encode($_SESSION['flash'] ?? $_SESSION, JSON_UNESCAPED_UNICODE);
ok('page_header settles the gnome and flashes the notice', $coins($uid) === $c0 + 80 && str_contains($fl, 'Your old 7-day perks have been retired'), $fl);
$_SESSION = []; ob_start(); page_header('Test'); ob_end_clean();
ok('the next page: no second payment, no second notice', $coins($uid) === $c0 + 80 && !str_contains(json_encode($_SESSION, JSON_UNESCAPED_UNICODE), 'perks have been retired'));

echo "== lasting marks off: nothing retired, nothing paid\n";
$setup(); q("DELETE FROM player_perks WHERE perk_key = '_retired'"); set_setting('stop_marks_open', '0'); setting('__reload__'); player_perks_active($uid, true);
ok('the old perks run and no pay', player_perk($uid, 'bright_mood') && player_perks_retire_pay($uid) === 0);
q('DELETE FROM player_perks WHERE user_id IN (?, ?)', [$uid, $other]); q("DELETE FROM settings WHERE name IN ('perk_old_retired', 'stop_marks_open')");
echo $fails ? "$fails FAILED\n" : "ok\n";
exit($fails ? 1 : 0);
