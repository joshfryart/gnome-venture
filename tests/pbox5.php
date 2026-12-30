<?php
// The Puzzle box page of the five regions: Polish, tokens, Jeff's Piece Stall, new pieces, and the page's state and posts.   php tests/pbox5.php
declare(strict_types=1);
require __DIR__ . '/rw_app.php';
$uid = rw_app();
require_once APP_ROOT . '/includes/pbox5.php'; require_once APP_ROOT . '/includes/mend.php';
rw_hook('boot', null);
$set = fn(string $col, $v) => q("UPDATE users SET $col = ? WHERE id = ?", [$v, $uid]);
$me = fn(): array => rw_app_user($uid);
$piece = fn(string $k): ?array => pfd_owned($me(), $k);
$offer = fn(): int => (int)(pfight_offers($uid)[0]['id'] ?? 0);
$play = function (string $k) use ($me): int { foreach (pfv_entries($me(), pfd_build(pfd_sources($me()))['pieces']) as $p) if ($p['key'] === $k) return (int)$p['v']; return 0; };
$tile = function (string $k) use ($me, $uid): array { $u = $me(); foreach (pfight_apply_mods(pfd_start_fight($u, pfight_calc($u)[0], [], true), pfight_mods($uid)) as $t) if ($t['k'] === $k) return $t; return []; };

echo "== the stall\n";
$set('coins', 100);
ok('level 1 costs 120; 100 Petals are not enough', stall_price($me()) === 120 && !stall_buy($me())[0] && (int)$me()['coins'] === 100 && !pfight_offers($uid));
$set('coins', 1000);
ok('it sells one', stall_buy($me())[0] && count(pfight_offers($uid)) === 1 && (int)$me()['coins'] === 880);
ok('one a game day', stall_buy($me()) === [false, 'One a day. Come back tomorrow.'] && (int)$me()['coins'] === 880 && count(pfight_offers($uid)) === 1);
$set('game_day', (int)$me()['game_day'] + 1); $me();
ok('and one the next day', stall_buy($me())[0] && count(pfight_offers($uid)) === 2 && (int)q_val("SELECT COUNT(*) FROM pf_grants WHERE user_id = ? AND piece_key LIKE 'stall:%'", [$uid]) === 1);
ok('a crate gives one once, and three can wait', pfd_polish_give($uid, 'find:v-na-2-1') && !pfd_polish_give($uid, 'find:v-na-2-1') && !pfd_polish_give($uid, 'find:v-nwe-3-1') && count(pfight_offers($uid)) === 3);
$set('game_day', (int)$me()['game_day'] + 1); $me();
ok('with three waiting the stall keeps your Petals', !stall_buy($me())[0] && (int)$me()['coins'] === 760);

echo "== cuts\n";
$c = pfd_polish_cuts($piece('swing'), $offer(), 1);
ok('three cuts, Finer cut first, the same each time', count($c) === 3 && $c[0] === 'cut' && $c === pfd_polish_cuts($piece('swing'), $offer(), 1), json_encode($c));
$err = [];
foreach (pfd_all_pieces() as $k => $p) for ($i = 1; $i < 9; $i++) foreach (pfd_polish_cuts(['k' => $k, 'gear' => false, 'rank' => 1] + $p, $i, $i % 3) as $m) if ($m !== 'cut' && (!isset(PFD_FINISH[$m]) || !pfight_mod_fits($m, $p['t']))) $err[] = "$k $m";
ok('no cut that does nothing on the board is offered', !$err && !array_intersect(['swift', 'steady', 'lucky'], array_keys(PFD_FINISH)), implode(' ', $err));
$v = $play('swing');
ok('a cut that is not on offer is refused and nothing is used', pfd_polish_apply($me(), $offer(), 'swing', 'hardy') !== null && pfd_polish_apply($me(), $offer(), 't:till', 'cut') !== null && pfd_polish_apply($me(), $offer(), 'roll', 'cut') !== null && count(pfight_offers($uid)) === 3);
ok('Finer cut: rank II, both Swings, a third stronger', pfd_polish_apply($me(), $offer(), 'swing', 'cut') === null && $piece('swing')['rank'] === 2 && $piece('swing#2')['rank'] === 2 && $play('swing') > $v && $tile('swing')['rank'] === 2 && count(pfight_offers($uid)) === 2, $v . ' ' . $play('swing'));
$c = pfd_polish_cuts($piece('swing'), $offer(), 1);
ok('at rank II only finishes are left', !in_array('cut', $c, true) && count($c) === 3);
ok('a finish goes on beside the finer cut and into the fight', pfd_polish_apply($me(), $offer(), 'swing', $c[0]) === null && $tile('swing')['m'] === $c[0] && $piece('swing')['rank'] === 2);
ok('the same finish is not offered again', !in_array($c[0], pfd_polish_cuts($piece('swing'), $offer(), 1, $c[0]), true));

echo "== tokens and offers by level\n";
ok('no token before level 62', pfd_tokens_left($me()) === 0 && str_contains((string)pfd_token_use($me(), 'jab'), 'level 62'));
$set('level', 72);
ok('two at 72: Jab (rank II by then) goes to III and IV, then they are gone', pfd_tokens_left($me()) === 2 && $piece('jab')['rank'] === 2 && pfd_token_use($me(), 'jab') === null && $piece('jab')['rank'] === 3 && pfd_token_use($me(), 'jab') === null && $piece('jab')['rank'] === 4 && pfd_token_use($me(), 'rest') !== null && pfd_tokens_left($me()) === 0);
$set('level', 1);
ok('puzzles a day: 1, then 2 at 74, 3 at 94', array_map(fn($l) => pfd_offer_cap(['level' => $l]), [1, 73, 74, 94]) === [1, 1, 2, 3]);

echo "== pieces from the world\n";
$loc = q_one("SELECT * FROM locations WHERE slug = 'v-na-1-1'"); $GLOBALS['gv_test_job_roll'] = 0;
foreach (['work', 'work'] as $a) $r = mend_do($me(), (int)$loc['id'], $a, 1);
ok('no piece for the building work', $r['ok'] && !$piece('stat-sidestep'), implode(' / ', $r['msgs']));
$h = mend_home($loc); if ($h['to'] ?? null) $set('location_id', $h['to']['id']);
foreach ([$h['find'][0] ?? null] as $f) if (is_string($f) && ($id = item_id_by_slug($f))) give_item($uid, $id, 5);
$r = mend_do($me(), (int)$loc['id'], 'bring', 4);
ok('Bring home gives the village piece', $r['ok'] && $r['step'] === 'home' && $piece('stat-sidestep') !== null, implode(' / ', $r['msgs']));
ok('it is new until it was looked at', pfd_fresh_count($uid) === 1 && pb5_post($me(), 'pb_look', ['keys' => ['stat-sidestep', 'nonsense']])[0] && pfd_fresh_count($uid) === 0);
$thorn = array_keys(array_filter(pfd_roster(), fn($x) => pfd_trophy_kind($x) === 'plant')); $got = [];
foreach ($thorn as $s) foreach (rwh_fight_won__pfdeck([], $uid, ['slug' => $s], true)['pieces'] as $x) $got[] = $x[1];
ok('the small Thorn family can give all three of its trophies', $got === ['y:plant:1', 'y:plant:3', 'y:plant:6'] && str_contains(pfd_where('y:plant:6'), 'Calm ' . count($thorn) . ' different'), json_encode($got));

echo "== the page\n";
$s = pb5_state($me()); $err = [];
foreach ($s['P'] as $k => $p) if ($p['w'] === '' || $p['tx'] === '' || count($p['e']) !== 4) $err[] = $k;
ok('every piece says what it does and where it comes from', count($s['P']) >= 138 && !$err, implode(' ', $err));
$txt = implode("\n", array_map(fn($p) => implode(' ', [$p['n'], $p['w'], $p['bl'], $p['tx'], $p['tt'], $p['p'][2] ?? '']), $s['P'])) . json_encode([PB5_SRC, PFD_FINISH], JSON_UNESCAPED_UNICODE);
ok('no word the game does not use', !preg_match('/destiny|chosen|curse|doom|\bhero|saviour|\bquest|\x{2014}|!!/iu', $txt, $m), $m[0] ?? '');
ok('it can be sent', json_encode($s) !== false && strlen(json_encode($s)) < 90000, (string)strlen((string)json_encode($s)));
ok('posts answer', pb5_post($me(), 'pfd_toggle', ['key' => 'rest', 'on' => '0'])[0] && !pb5_post($me(), 'pfd_toggle', ['key' => 'nope'])[0] && !pb5_post($me(), 'pb_nonsense', [])[0]);
// A full box with a tool waiting on the belt: taking a piece out lets the tool in, and a piece can still go in its place.
$b = pb5_state($me()); $spare = array_keys(array_filter($b['P'], fn($p) => $p['own'] && empty($p['on']) && !in_array($p['g'], ['tool', 'pal'], true) && empty($p['why'])));
while (pb5_state($me())['c']['kit'] < $b['max'] && $spare) pb5_post($me(), 'pfd_toggle', ['key' => array_shift($spare), 'on' => '1']);
$out = array_keys(array_filter(pb5_state($me())['P'], fn($p) => !empty($p['on']) && !in_array($p['g'], ['tool', 'pal'], true)));
$n = pb5_state($me())['c']; $r = $spare ? pfd_swap($me(), $out[2], $spare[0]) : 'no spare piece'; $a = pb5_state($me());
ok('full box and a tool on the belt: one tap swaps', $n['kit'] === $b['max'] && $r === null && !empty($a['P'][$spare[0]]['on']) && empty($a['P'][$out[2]]['on']), json_encode([$n, $r]));
ok('taken out by hand, the same holds', pfd_toggle($me(), $out[3], false) === null && pfd_toggle($me(), $out[2], true) === null && pfd_toggle($me(), $out[3], true) !== null);
$set('level', 5); $set('calling', 'thornblade');
$k = array_keys(array_filter(pb5_state($me())['P'], fn($p) => $p['g'] === 'call'));
ok('only the gifts of the own calling are listed', $k === ['thorn', 'barb'], implode(' ', $k));
rw_app_end();
