<?php
// The folk of the rework: how they are doing by mend step, the crowd, hearts, who came home, the pals of mended places, two pals along, "Folk need", the Long Table.
// Usage: php tests/folk5.php
declare(strict_types=1);
require __DIR__ . '/rw_app.php';
$uid = rw_app();
mend_load();
foreach (['folk5_view', 'puzzle_pals', 'jigsaw'] as $f) require_once APP_ROOT . "/includes/$f.php";
$loc = fn(string $s): array => q_one('SELECT * FROM locations WHERE slug = ?', [$s]);
$u = fn(): array => rw_app_user($uid);
/** The next step of a place, stored the way the engine does, then its hooks. */
$step = function (string $slug) use ($uid, $loc): array {
    $l = $loc($slug); $lid = (int)$l['id'];
    $key = array_values(array_diff(MEND_KEYS, mend_done($uid, $l, mend_place($l))))[0];
    if ($key === 'clear') db_insert('stop_prog', ['user_id' => $uid, 'location_id' => $lid, 'k' => 'job:stage', 'n' => 1, 'data' => null, 'updated_at' => now()]);
    else db_insert('stop_marks', ['user_id' => $uid, 'location_id' => $lid, 'bar' => MEND_BAR[$key], 'filled_on' => gclock_my_date(), 'latched_at' => now()]);
    return rw_hook('mend_step', [], $uid, $l, $key);
};
$has = fn(array $rows, string $kind, string $start): bool => (bool)array_filter($rows, fn(array $r): bool => $r[0] === $kind && str_starts_with((string)$r[1], $start));

echo "== Poppyburrow, step by step\n";
$pop = $loc('v-na-1-1');
$mender = stop_folk_of($pop)[0];
$before = stop_chat_line($u(), $pop, $mender);
ok('one villager in a ruin, sheltering', count(stop_folk_of($pop)) === 1 && folk_state($mender, $uid) === 0);
ok('the mender is there every day of a fortnight', (function () use ($uid, $pop): bool { for ($d = 1; $d <= 14; $d++) { q('UPDATE users SET game_day = game_day + 1 WHERE id = ?', [$uid]); rw_app_user($uid); if (count(stop_folk_of($pop, true)) !== 1) return false; } return true; })());
$hearts = fn(array $f): int => friend_hearts(stop_friend_points($uid, (int)$f['id']), STOP_FRIEND_HEARTS);
$want = [1 => 1, 2 => 2, 3 => 3, 4 => 4];
foreach ($want as $n => $state) {
    $r = $step('v-na-1-1');
    ok("step $n: state $state, $n hearts, " . ($n < 4 ? 'one villager' : 'all of them'), folk_state($mender, $uid) === $state && $hearts($mender) === $n && ($n < 4 ? count(stop_folk_of($pop)) === 1 : count(stop_folk_of($pop)) >= 3) && $has($r, 'folk', 'heart:s'), json_encode($r, JSON_UNESCAPED_UNICODE));
    if ($n === 1) ok('after the Clear: the line from before', stop_chat_line($u(), $pop, $mender) === '“' . mend_home($pop)['before'] . '”');
}
$home = array_values(array_filter(stop_folk_of($pop), fn(array $f): bool => (int)$f['slot'] === FOLK_HOME_SLOT))[0] ?? null;
ok('Bracken lives there again, with the face the story gave', $home && $home['name'] === 'Bracken' && str_ends_with(stop_folk_art($home, 'portrait'), 'folk-hare-1.png'), json_encode($home));
stop_folk_of($pop); stop_folk_of($pop);
ok('and only once', (int)q_val('SELECT COUNT(*) FROM stop_folk WHERE location_id = ? AND slot = ?', [$pop['id'], FOLK_HOME_SLOT]) === 1);
ok('no chair is taken twice: 1 of 36', long_table_count($uid) === 1 && $has($r, 'folk', 'chair:1') && count(long_table($uid)) === 36);
$lines = [];
for ($d = 0; $d < 12; $d++) { q('UPDATE users SET game_day = game_day + 1 WHERE id = ?', [$uid]); $lines[stop_chat_line($u(), $pop, $mender)] = 1; }
ok('new lines once mended', !isset($lines[$before]) && count($lines) >= 3 && isset($lines['“' . mend_home($pop)['after'] . '”']), implode(' / ', array_keys($lines)));
q('UPDATE users SET location_id = ? WHERE id = ?', [$pop['id'], $uid]);
q('UPDATE stop_friend SET last_talk = NULL WHERE user_id = ?', [$uid]);
$r = folk5_post($u(), ['who' => 's' . $home['id'], 'do' => 'chat']);
$r2 = folk5_post($u(), ['who' => 's' . $home['id'], 'do' => 'chat']);
ok('talk: words, friendship, once a day', $r[0] && $r[2] !== '' && stop_friend_points($uid, (int)$home['id']) > 0 && str_contains($r2[1], 'lready'), json_encode([$r, $r2], JSON_UNESCAPED_UNICODE));
$far = stop_folk_of($loc('v-na-1-3'))[0];
ok('not from another village', !folk5_post($u(), ['who' => 's' . $far['id'], 'do' => 'chat'])[0]);

echo "== Pals\n";
$found = fn(): array => array_keys(ppal_found_map($uid));
ok('none at the start', $found() === [] && ppal_equipped($u()) === []);
ok('Honeybrook says what it will bring', in_array('a puzzle pal', rw_hook('mend_opens', [], $uid, $loc('v-na-1-2'), 'home'), true));
for ($i = 0; $i < 4; $i++) $r = $step('v-na-1-2');
ok('the first pal at Honeybrook\'s Bring home, walking along', $found() === ['mw-acorn-nip'] && array_column(array_column(ppal_equipped($u()), 'pal'), 'key') === ['mw-acorn-nip'] && $has($r, 'pal', 'mw-acorn-nip'), json_encode($r, JSON_UNESCAPED_UNICODE));
ok('given once', rwh_mend_step__puzzle_pals([], $uid, $loc('v-na-1-2'), 'home') === [] && count($found()) === 1);
q('UPDATE users SET ppal_spawn_day = NULL WHERE id = ?', [$uid]);
ppal_spawn_refresh($u());
ok('the rest of its picture still waits for the jigsaw', (int)q_val('SELECT COUNT(*) FROM ppal_spawns WHERE user_id = ?', [$uid]) === 0);
$pic = ppal_pic_of('mw-acorn-nip');
$s = ppal_on_solve($uid, (int)$pic['id'], 'advanced', 'free');
ok('and comes with it', ($s['released'] ?? 0) === count(ppal_roster($pic)) && isset(ppal_releases($uid, false)[(int)$pic['id']]) && ppal_on_solve($uid, (int)$pic['id'], 'advanced', 'free') === [], json_encode($s));
$bad = [];
foreach (PPAL_GIFTS + PPAL_LAMP_GIFTS as $at => $key) if (!($p = ppal_pic_of($key)) || ppal_art_file($key) === '' || ppal_is_placeholder(ppal_art_file($key))) $bad[] = $key;
ok('every present is a pal of a kept picture, with art', !$bad, implode(', ', $bad));
ok('column 6 of each region, and no village twice', !array_diff(array_map(fn(array $m): string => $m[0][5], array_values(R5_MEND)), array_keys(PPAL_GIFTS)) && count(array_unique(PPAL_GIFTS + PPAL_LAMP_GIFTS)) === 12);
$r = rwh_mend_step__puzzle_pals([['pal', 'x', 'other']], $uid, $loc('v-na-4-1'), 'home');
ok('level 1: a second pal stays home', count($found()) === 2 && count(ppal_equipped($u())) === 1 && ppal_party_max($u()) === 1 && count($r) === 1);
q('UPDATE users SET level = 10 WHERE id = ?', [$uid]);
ppal_party_reset();
ok('level 10: two along', ppal_party_max($u()) === 2 && ppal_set_active($u(), 'mw-bark-badger', true)[0] && count(ppal_equipped($u())) === 2);

echo "== Hearts of the townsfolk\n";
$clover = q_one("SELECT * FROM npcs WHERE slug = 'clover-puddlejump'");
$h = fn(): int => friend_hearts((int)friendship($uid, (int)$clover['id'])['points']);
$h0 = $h();
rw_hook('mend_step', [], $uid, $pop, 'beat:25');
ok('25% of the Maplewold: a heart from Clover', $h() === $h0 + 1);
ok('discounts at 2, 3 and 5 hearts', array_map(fn(int $p): int => friend_level($p)['discount'], FRIEND_HEARTS) === [0, 5, 8, 8, 12]);
$r = rw_hook('mend_step', [], $uid, q_one('SELECT * FROM locations WHERE name = ?', [R5_GREAT['NA']]), 'lamp');
ok('the lamp: five hearts, and the landmark\'s own pal', $h() === 5 && in_array('pl-wlig-6', $found(), true), json_encode($r, JSON_UNESCAPED_UNICODE));

echo "== Hamlets, the page, Folk need\n";
$hamlet = null;
foreach (q("SELECT * FROM locations WHERE kind = 'village' AND region_id = ?", [$pop['region_id']])->fetchAll() as $l) if (mend_hamlet($l) !== '' && stop_folk_ensure($l) >= 3) { $hamlet = $l; break; }
if ($hamlet) {
    $n = fn(): int => count(stop_folk_of($hamlet));
    $a = [mend_region_look($uid, 'NA'), $n()];
    mend_debug_set($uid, 'NA', 26, true);
    ok('a hamlet fills with its region', $a[0] !== 'fixed' && $a[1] <= 2 && $n() > $a[1] && lead_stop_state($uid, $hamlet)[0] === 'done', json_encode([$a, $n()]));
} else mend_debug_set($uid, 'NA', 26, true);
ok('six homes and a lit lamp: 7 chairs', long_table_count($uid) === 7);
ok('the last supper seats everyone', count(array_filter(long_table($uid, true), fn(array $c): bool => $c['taken'])) === 36);
q('UPDATE users SET level = 2 WHERE id = ?', [$uid]);
ok('nobody asks before level 3', folk_needs($u(), 'NA') === []);
q('UPDATE users SET level = 5 WHERE id = ?', [$uid]);
$all = 0;
for ($d = 0; $d < 6; $d++) { q('UPDATE users SET game_day = game_day + 1 WHERE id = ?', [$uid]); $all += count(folk_needs($u(), 'NA')); }
ok('then they do', $all >= 6, (string)$all);
foreach (['MB', 'NA', 'NWE', 'table'] as $t) foreach (['', 'need'] as $v) { $html = folk5_page($u(), ['tab' => $t, 'view' => $v]); ok("page $t $v", strlen($html) > 900 && !str_contains($html, ' style=')); }
foreach (['MB', 'NA'] as $t) { $n = 0; foreach (folk5_people($u(), $t) as $c) { $n++; if (strlen(folk5_panel($u(), $t, $c)) < 300 || $c['img'] === '') { $n = -999; echo $c['name'], "\n"; } } ok("every card of $t has a face and a panel", $n > 10, (string)$n); }
ok('the lit lamp opens Mistmoor: its folk shelter, its people are away', (function () use ($u): bool { $s = array_column(folk5_people($u(), 'NWE'), 'state'); return in_array(-1, $s, true) && in_array(0, $s, true) && !in_array(4, $s, true); })());
ok('the table on Mossbottom\'s Here page only', str_contains(rw_hook('here_extra', '', $u(), $loc('mossbottom-market')), '7 of 36') && !str_contains(rw_hook('here_extra', '', $u(), $pop), 'chairs'));
ok('a haven line of its own region', lead_beat_text('NA', 'x', 'haven', 1) !== lead_beat_text('ZZ', 'x', 'haven', 1));
rw_app_end();
