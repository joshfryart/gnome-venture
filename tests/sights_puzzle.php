<?php
// 2.9.89 Sights v2 slice 9 (claude/proposal-sights-rework.md "Puzzle board"; game/includes/sight_puzzle.php): the one-move puzzle of the pick Sights.
// The data file is proven with the fight board's own move rule (pfb_check), the generator writes the same file again, the server checks the move (a winning move pays
// in full, another pays half and the Sight rests, a stale or replayed board is refused before anything is spent), the board is stable across reloads, the setting and
// Sights v2 switch it off, guests get the buttons, and a puzzle use counts like any Sight (stamp, first visit, the area's Sights, the Almanac page).
// php tests/sights_puzzle.php GAME_DIR   (an installed game, player "sprout"; walk.sh installs one). Model: tests/sights_v2.php.
// php tests/sights_puzzle.php GAME_DIR setup   (for tests/sights_puzzle.js: only arranges the walk beside a ready puzzle Sight and prints {"slug", "right", "labels"} as JSON)
$_SERVER['SCRIPT_NAME'] = '/adventure.php';
require $argv[1] . '/includes/bootstrap.php';
require_once $argv[1] . '/includes/adventure.php';
require_once $argv[1] . '/includes/trail_tiles.php';
require_once $argv[1] . '/includes/trail_sights.php';
$fails = 0;
if (session_status() !== PHP_SESSION_ACTIVE) @session_start();
set_setting('npc_clockwork', '0');
$GLOBALS['gv_sights_nocache'] = true;
set_exception_handler(function (Throwable $e) { echo '  EXCEPTION ' . get_class($e) . ': ' . $e->getMessage() . ' @ ' . basename($e->getFile()) . ':' . $e->getLine() . "\n"; echo "FAILED\n"; exit(1); });
function t(string $what, callable $f): void { try { $r = $f(); ok($what, $r === true, is_string($r) ? $r : json_encode($r)); } catch (Throwable $e) { ok($what, false, get_class($e) . ': ' . $e->getMessage() . ' @ ' . basename($e->getFile()) . ':' . $e->getLine()); } }
function ok(string $what, bool $cond, string $extra = ''): void { global $fails; echo ($cond ? '  ok   ' : '  FAIL ') . $what . ($cond ? '' : "  $extra") . "\n"; if (!$cond) $fails++; }
$set = function (string $k, string $v) { set_setting($k, $v); setting('__reload__'); };
$SETUP = ($argv[2] ?? '') === 'setup';
trail_sights_ensure_tables(); q('DELETE FROM trail_sight_rows WHERE slug = ?', ['grassland-the-clover-patch']); $GLOBALS['gv_sights_reload'] = true;   // a test row left by an earlier run (the browser part's setup)
if (!$SETUP) {

echo "== the setting\n";
t('sights_puzzle_open defaults to 1 (On), a kill switch whose label says what Off does', fn() => (settings_schema()['sights_puzzle_open']['default'] ?? '') === '1' && str_contains(settings_schema()['sights_puzzle_open']['label'] ?? '', 'Off = the plain choice buttons') ? true : json_encode(settings_schema()['sights_puzzle_open'] ?? null));

echo "== the layouts: proven with the fight board's own move rule\n";
$file = $argv[1] . '/includes/data/sight_puzzles.txt';
$rows = array_values(array_filter(array_map('trim', file($file)), fn($l) => $l !== '' && $l[0] !== '#'));
$Ls = sight_puzzle_layouts();
ok('every data row parses (' . count($rows) . ' rows)', count($Ls) === count($rows) && count($rows) > 0, count($Ls) . ' of ' . count($rows));
ok('at least 30 distinct layouts', count(array_unique(array_map(fn($r) => implode('|', array_slice(explode('|', $r), 1)), $rows))) >= 30 && count(array_unique(array_column($Ls, 'id'))) === count($Ls));
$bad = []; foreach ($Ls as $L) if (($why = sight_puzzle_prove($L)) !== '') $bad[] = $L['id'] . ': ' . $why;
ok('every layout: a legal board, the winning piece fits the gap and links, no decoy fits (as it is or flipped)', !$bad, implode('; ', array_slice($bad, 0, 5)));
$cnt = 0; foreach ($Ls as $L) { $s = sight_puzzle_state($L); $n = 0; foreach (array_merge([$L['win']], $L['dec']) as $t) foreach ([false, true] as $fl) { $tt = $t; if ($fl) $tt['flip'] = true; if (pfb_check($s, $tt, $L['gap'][0], $L['gap'][1]) !== null) $n++; } if ($n === 1) $cnt++; }
ok('exactly one winning move in each hand (pfb_check over every piece, both ways up)', $cnt === count($Ls), "$cnt of " . count($Ls));
t('the prover catches a broken layout (the winner swapped for a decoy, a board piece turned over)', function () use ($Ls) {
    $L = $Ls[0]; $a = $L; $a['win'] = $L['dec'][0];
    $b = $L; $k = array_key_first($b['cells']); $b['cells'][$k]['flip'] = true; $b['cells'][$k]['ed'] = pfb_edges($b['cells'][$k]); unset($b['cells'][$k]['flip']);
    return sight_puzzle_prove($a) !== '' && sight_puzzle_prove($b) !== '' ? true : [sight_puzzle_prove($a), sight_puzzle_prove($b)];
});
t('gaps all over the board (centre, edges and corners)', function () use ($Ls) { $g = array_unique(array_map(fn($L) => implode(',', $L['gap']), $Ls)); return count($g) >= 8 ? true : implode(' ', $g); });
t('a malformed row is skipped, not half read', fn() => sight_puzzle_parse('x|1,1|a b c ; d e f ; g h i|hurt/body/body|hurt/mind/body|hurt/craft/body') === null && sight_puzzle_parse('x|1,1|hurt/body/body|hurt/body/body|hurt/mind/body|hurt/craft/body') === null);
$py = trim((string)shell_exec('command -v python3 2>/dev/null'));
if ($py !== '') {
    $tmp = tempnam(sys_get_temp_dir(), 'sgz');
    $gen = dirname($argv[1]) . '/tools/gen_sight_puzzles.py';
    if (!is_file($gen)) $gen = __DIR__ . '/../tools/gen_sight_puzzles.py';
    exec('python3 ' . escapeshellarg($gen) . ' ' . count($rows) . ' ' . escapeshellarg($tmp) . ' 2>&1', $o, $rc);
    ok('tools/gen_sight_puzzles.py proves its boards with pfb_check and writes this same file again', $rc === 0 && is_file($tmp) && file_get_contents($tmp) === file_get_contents($file), $rc . ' ' . implode(' ', $o));
    @unlink($tmp);
} else echo "  skip the generator (no python3)\n";

echo "== which Sights carry it\n";
$all = trail_sights_all();
$pz = array_keys(array_filter($all, 'sight_puzzle_row'));
ok('the 47 pick Sights with a lucky answer are puzzles (2 or 3 pieces)', count($pz) === 47, (string)count($pz));
ok('a Sight without a pick (a stat check, none) is not', !sight_puzzle_row($all['grassland-the-clover-patch']) && !sight_puzzle_row($all['mountain-the-rope-bridge']));
t('a free pick (every label pays its own reward) keeps its buttons', fn() => !sight_puzzle_row(['check' => 'pick:3:A;B;C', 'rewards' => 'choose=c=5;c=6;c=7']) && sight_puzzle_row(['check' => 'pick:3:A;B;C', 'rewards' => 'c=5']));

}   // !$SETUP
if (!$SETUP) echo "== the walk\n";
$all ??= trail_sights_all();
$base = $all['grassland-the-clover-patch'];
$u = q_one("SELECT * FROM users WHERE username = 'sprout'");
$uid = (int)$u['id'];
$row = fn() => q_one('SELECT * FROM users WHERE id = ?', [$uid]);
$set('sights_v2_open', '1'); $set('sights_puzzle_open', '1'); $set('pfight_open', '1');
set_setting('gnav_on', '1'); set_setting('gnav_tiles', '1'); set_setting('game_clock_on', '1'); set_setting('weather_force', 'sun'); setting('__reload__');
q("UPDATE expeditions SET status = 'done' WHERE user_id = ?", [$uid]);
q("UPDATE routes SET kind = 'road', steps = 5 WHERE id = 240");
$r240 = q_one('SELECT * FROM routes WHERE id = 240');
q("UPDATE users SET location_id = ?, level = 30, energy = 90, coins = 500, ev_quickwalk = 0, game_day = 10, game_minute = 720 WHERE id = ?", [$r240['a_id'], $uid]);
q('DELETE FROM trail_sight_uses WHERE user_id = ?', [$uid]); q('DELETE FROM trail_pickups WHERE user_id = ?', [$uid]);
$GLOBALS['CURRENT_USER'] = $row();   // the game day of the puzzle is this gnome's (gclock_my_date)
[$sok] = start_expedition($row(), 240); $exp = active_expedition($uid);
if (!$SETUP) ok('the walk starts', $sok && $exp);
$sc = trail_scene($exp);
$lm = array_values(array_filter($sc['map']['art']['objs'], fn($o) => $o[2] === 'lm-grassland-the-clover-patch'));
$spot = null; foreach ([[-1, 0], [1, 0], [0, -1], [0, 1], [0, 0]] as [$dx, $dy]) if (in_array(tm_tile($sc['map'], $lm[0][0] + $dx, $lm[0][1] + $dy), ['.', ',', 'S'], true)) { $spot = [$lm[0][0] + $dx, $lm[0][1] + $dy]; break; }
trail_sights_ensure_tables();
$put = function (array $chg) use ($base) {
    $r = $chg + $base; q('DELETE FROM trail_sight_rows WHERE slug = ?', [$base['slug']]);
    db_insert('trail_sight_rows', ['slug' => $base['slug'], 'verb' => $r['verb'], 'icon' => $r['icon'], 'energy' => $r['energy'], 'cd' => $r['cd'], 'uses' => $r['uses'], 'cond' => $r['when'], 'chk' => $r['check'], 'rewards' => $r['rewards'], 'win' => $r['win'], 'lose' => $r['lose'], 'tool' => $r['tool'], 'fail_en' => $r['fail_en'], 'active' => 1]);
    q('DELETE FROM trail_sight_uses'); $GLOBALS['gv_sights_reload'] = true; trail_sights_all();
};
$s0 = trail_scene($exp); $s0['x'] = $spot[0]; $s0['y'] = $spot[1]; trail_save($s0); $exp = active_expedition($uid);
$use = function (array $opt = []) use (&$exp, $row, $base, $uid) { [$a, $m] = trail_sight_do($row(), $exp, $base['slug'], $opt); save_exp($exp); $exp = active_expedition($uid); return [$a, $m]; };
$sightRow = fn() => trail_sights_all()[$base['slug']];
$puzzle = fn() => sight_puzzle_for($row(), trail_scene($exp), $sightRow());
$card = function () use (&$exp, $row, $base) { $s = trail_scene($exp); $mk = array_values(array_filter(trail_sights_marks($row(), $s), fn($m) => $m['slug'] === $base['slug'])); return sights_v2_cards_html($row(), $s, $mk, $exp); };
$std = ['when' => '-', 'energy' => 1, 'cd' => 55, 'tool' => '-', 'fail_en' => 0, 'verb' => 'Pick', 'win' => 'WINLINE', 'lose' => 'LOSELINE'];
$put(['check' => 'pick:3:Leaf boat;Bark boat;Petal boat', 'uses' => 9, 'rewards' => 'c=20,xp=10,tally=sz-boats'] + $std);
if ($SETUP) { $p = $puzzle(); echo json_encode(['slug' => $base['slug'], 'right' => $p['right'], 'labels' => $p['labels'], 'key' => $p['key']]), "\n"; exit(0); }

echo "== the card\n";
$h = $card();
ok('the card shows the puzzle: a 3x3 board (8 pieces and one gap), a hand of 3 moves on the normal Sight form (do=sight, pick, pzk)', str_contains($h, 'class="inline sgv2do sgpick spz"') && substr_count($h, 'class="spz-p"') === 8 && substr_count($h, 'class="spz-gap"') === 1 && substr_count($h, 'name="pick"') === 3 && str_contains($h, 'name="pzk"') && str_contains($h, 'value="sight"'), strip_tags($h));
ok('the story ties in: each piece carries one of the Sight\'s own choices', str_contains($h, 'Leaf boat') && str_contains($h, 'Bark boat') && str_contains($h, 'Petal boat'));
ok('the board is described for screen readers (what the gap needs) and every move says its sides', (bool)preg_match('/role="img" aria-label="A small puzzle board, 3 by 3, with one gap\. [^"]*(knob|hole)/', $h) && substr_count($h, 'the piece with left a ') === 3);
ok('the piece renderer, the script and the stylesheet come with it (no inline styles)', str_contains($h, 'assets/pfparts47.js') && str_contains($h, 'assets/sight-puzzle.js') && str_contains($h, 'assets/sight-puzzle.css') && !str_contains($h, 'style="'));
$p1 = $puzzle(); $p2 = $puzzle();
ok('the same board on a reload (seed: gnome, Sight, stretch, try, game day)', $p1 && $p1['key'] === $p2['key'] && $p1['layout']['id'] === $p2['layout']['id'] && $p1['right'] === $p2['right']);
ok('the winning piece lies where the old pick says the right answer is (the card and the old buttons agree)', $p1['right'] === trail_sight_pick_right($row(), trail_scene($exp), $sightRow()));
ok('exactly one piece of the hand fits the gap (pfb_check), and it is the one at the right place', count(array_filter(array_keys($p1['hand']), fn($i) => sight_puzzle_check($p1, $i))) === 1 && sight_puzzle_check($p1, $p1['right']));
t('different gnomes and Sights get different boards (a spread over the file)', function () use ($row, $exp, $sightRow) { $ids = []; $u0 = $row(); foreach (range(1, 40) as $k) { $u1 = $u0; $u1['id'] = 1000 + $k; $pz = sight_puzzle_for($u1, trail_scene($exp), $sightRow()); $ids[$pz['layout']['id']] = 1; } return count($ids) >= 12 ? true : count($ids) . ' layouts for 40 gnomes'; });

echo "== the server checks the move\n";
q('UPDATE users SET energy = 50, coins = 500 WHERE id = ?', [$uid]); $_SESSION['sight_v2_res'] = null;
$pz = $puzzle();
[$a] = $use(['pick' => $pz['right'], 'pzk' => $pz['key']]); $full = (int)$row()['coins'] - 500;
$res = $_SESSION['sight_v2_res'] ?? [];
ok('a winning move pays the row in full, the lucky line says it fits', $a && $full > 0 && str_contains((string)($res['lucky'] ?? ''), 'it fits') && ($res['puzzle'] ?? '') === 'won' && (int)$row()['energy'] === 49, json_encode([$a, $full, $res]));
ok('... the win line is said', str_contains((string)($res['text'] ?? ''), 'WINLINE'));
ok('a replay of the same board is refused, nothing spent (the try moved on: a new board)', ($r = $use(['pick' => $pz['right'], 'pzk' => $pz['key']])) && !$r[0] && str_contains($r[1], 'board has changed') && (int)$row()['energy'] === 49 && (int)$row()['coins'] - 500 === $full, json_encode($r));
$pz2 = $puzzle();
ok('... and the card now shows the new board', $pz2['key'] !== $pz['key'] && str_contains($card(), 'value="' . $pz2['key'] . '"'));
q('UPDATE users SET coins = 500 WHERE id = ?', [$uid]); $_SESSION['sight_v2_res'] = null;
$wrong = ($pz2['right'] + 1) % 3;
[$a] = $use(['pick' => $wrong, 'pzk' => $pz2['key']]); $half = (int)$row()['coins'] - 500;
$res = $_SESSION['sight_v2_res'] ?? [];
ok('a wrong piece pays half (never 0, no slip), says the miss line and which piece fit', $a && $half > 0 && abs($half * 2 - $full) <= 1 && str_contains((string)($res['lucky'] ?? ''), 'half a share') && str_contains((string)($res['hint'] ?? ''), '"' . $pz2['labels'][$pz2['right']] . '" was the piece that fit') && str_contains((string)($res['text'] ?? ''), 'LOSELINE'), json_encode([$half, $full, $res]));
t('the client cannot claim a win: a pick out of range or a made-up key', function () use ($use, $puzzle) { $p = $puzzle(); $r1 = $use(['pick' => 7, 'pzk' => $p['key']]); $r2 = $use(['pick' => $p['right'], 'pzk' => 'nope']); return !$r1[0] && !$r2[0] ? true : [$r1, $r2]; });

echo "== a miss rests the Sight (as every miss)\n";
$put(['check' => 'pick:3:Leaf boat;Bark boat;Petal boat', 'uses' => 1, 'rewards' => 'c=20,xp=10,tally=sz-boats'] + $std);
$pz = $puzzle(); q('UPDATE users SET coins = 500, energy = 50 WHERE id = ?', [$uid]);
[$a] = $use(['pick' => ($pz['right'] + 2) % 3, 'pzk' => $pz['key']]);
ok('one use: the miss pays half', $a && (int)$row()['coins'] - 500 === $half, (string)((int)$row()['coins'] - 500));
$h = $card();
ok('... and the Sight rests: the card has no board and no move, it says the sleeps', str_contains($h, 'Resting. Back in') && !str_contains($h, 'spz') && !str_contains($h, '<button'), strip_tags($h));
ok('... a second tap (a double submit) is refused and spends nothing', ($r = $use(['pick' => $pz['right'], 'pzk' => $pz['key']])) && !$r[0] && (int)$row()['energy'] === 49, json_encode($r));

echo "== a stale board after a sleep\n";
$put(['check' => 'pick:3:Leaf boat;Bark boat;Petal boat', 'uses' => 1, 'rewards' => 'c=20,xp=10'] + $std);
$pz = $puzzle();
q('UPDATE users SET game_day = game_day + 1 WHERE id = ?', [$uid]); $GLOBALS['CURRENT_USER'] = $row();
$pzN = $puzzle();
ok('a new game day: a new board key', $pzN['key'] !== $pz['key']);
q('UPDATE users SET coins = 500, energy = 50 WHERE id = ?', [$uid]);
ok('the old page\'s move is refused before anything is spent', ($r = $use(['pick' => $pz['right'], 'pzk' => $pz['key']])) && !$r[0] && (int)$row()['energy'] === 50 && (int)$row()['coins'] === 500, json_encode($r));
ok('... today\'s board plays', ($r = $use(['pick' => $pzN['right'], 'pzk' => $pzN['key']])) && $r[0] && (int)$row()['coins'] - 500 === $full, json_encode($r));

echo "== stamps, the area, the Almanac: it counts like any Sight\n";
$put(['check' => 'pick:3:Leaf boat;Bark boat;Petal boat', 'uses' => 9, 'rewards' => 'c=20,xp=10,tally=sz-boats'] + $std);
q('DELETE FROM trail_sight_first WHERE user_id = ? AND slug = ?', [$uid, $base['slug']]); q('DELETE FROM trail_sight_seen WHERE user_id = ? AND slug = ?', [$uid, $base['slug']]);
$t0 = (int)(trail_sight_tallies($uid)['sz-boats'] ?? 0); $_SESSION['sight_v2_res'] = null;
$pz = $puzzle(); [$a] = $use(['pick' => ($pz['right'] + 1) % 3, 'pzk' => $pz['key']]);
$res = $_SESSION['sight_v2_res'] ?? [];
ok('a puzzle use (even a miss) adds a stamp', $a && (int)(trail_sight_tallies($uid)['sz-boats'] ?? 0) === $t0 + 1, (string)(trail_sight_tallies($uid)['sz-boats'] ?? 0));
ok('... a first visit: the Almanac page and the trail_sight_first row', !empty($res['page']) && (bool)q_val('SELECT 1 FROM trail_sight_first WHERE user_id = ? AND slug = ?', [$uid, $base['slug']]));
ok('... it is seen in its area ("Sights of <area> N of M")', (bool)q_val('SELECT 1 FROM trail_sight_seen WHERE user_id = ? AND slug = ?', [$uid, $base['slug']]) && (($res['area'] ?? '') === '' || preg_match('/^Sights of .+ \d+ of \d+$/', (string)$res['area'])), json_encode($res['area'] ?? null));
ok('... the Journey step kind sight sees it', sights_v2_journey_eval($uid, 0, $base['slug'], 1) === [1, 1]);
t('the Almanac page of a puzzle Sight says it is a one-move puzzle', function () use ($pz) {
    set_setting('almanac_sights', ''); setting('__reload__'); trail_sights_ensure_almanac();
    $b = (string)q_val('SELECT body FROM encyclopedia_entries WHERE unlock_key = ?', ['sight:pondmill']);
    $o = (string)q_val('SELECT body FROM encyclopedia_entries WHERE unlock_key = ?', ['sight:mountain-the-rope-bridge']);
    return str_contains($b, 'one-move puzzle') && !str_contains($b, 'pick check') && !str_contains($o, 'one-move puzzle') ? true : [$b, $o];
});

echo "== switched off\n";
$set('sights_puzzle_open', '0');
$h = $card();
ok('sights_puzzle_open 0: the plain three buttons, no board', substr_count($h, 'name="pick"') === 3 && !str_contains($h, 'spz') && !str_contains($h, 'pzk'), strip_tags($h));
q('UPDATE users SET coins = 500 WHERE id = ?', [$uid]);
$right = trail_sight_pick_right($row(), trail_scene($exp), $sightRow());
ok('... the old pick works as before (a stray pzk is ignored)', ($r = $use(['pick' => $right, 'pzk' => 'old'])) && $r[0] && (int)$row()['coins'] - 500 === $full, json_encode($r));
ok('... sight_puzzle_on is false', !sight_puzzle_on($row()));
$set('sights_puzzle_open', '1');
ok('on again', sight_puzzle_on($row()));
$set('sights_v2_open', '0');
ok('Sights v2 off: no puzzle Sights (sight_puzzle_on false, the old card)', !sight_puzzle_on($row()) && !str_contains(trail_sights_cards_html($row(), trail_scene($exp), trail_sights_marks($row(), trail_scene($exp)), $exp), 'spz'));
$set('sights_v2_open', '1');
$set('pfight_open', '0');
ok('puzzle combat off: no puzzle (the three buttons)', !sight_puzzle_on($row()) && !str_contains($card(), 'spz'));
$set('pfight_open', '1');
ok('a guest gets the buttons', !sight_puzzle_on(['guest' => 1] + $row()) && sight_puzzle_on($row()));
ok('no gnome: off', !sight_puzzle_on(null));

q("UPDATE expeditions SET status = 'done' WHERE user_id = ?", [$uid]);
q('DELETE FROM trail_sight_rows WHERE slug = ?', [$base['slug']]);
echo $fails ? "$fails FAILED\n" : "ok\n";
exit($fails ? 1 : 0);
