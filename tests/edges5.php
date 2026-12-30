<?php
// Awkward moments over HTTP on a fresh app save: sleeping in the middle of things, the app closed in a fight or on a walk, old pages, double sends, nothing left to spend.   php tests/edges5.php
declare(strict_types=1);
require __DIR__ . '/rw_app.php';
$uid = rw_app();
foreach (['adventure', 'garden_logic', 'home_slim', 'pantry'] as $f) if (is_file(APP_ROOT . "/includes/$f.php")) require_once APP_ROOT . "/includes/$f.php";
$list = (bool)getenv('EDGES_LIST');
require __DIR__ . '/rw_http.php';
$set = function (array $kv) use ($uid): array { foreach ($kv as $k => $v) q("UPDATE users SET $k = ? WHERE id = ?", [$v, $uid]); return rw_app_user($uid); };
$me = fn(string $k) => q_val("SELECT $k FROM users WHERE id = ?", [$uid]);
$get = function (string $p) use ($req): string { [$st, $loc, $b] = $req($p); for ($i = 0; $loc !== '' && $i < 4; $i++) [$st, $loc, $b] = $req(preg_replace('~^https?://[^/]+~', '', $loc)); return $b; };
$post = function (string $p, array $v, array $h = []) use ($req, &$csrf): array { return $req($p, ['csrf' => $csrf] + $v, $h); };
$walk = fn() => q_one("SELECT * FROM expeditions WHERE user_id = ? AND status = 'active'", [$uid]);
$lose = function () use (&$jar, $get): void { $jar = ['gvapp' => 'abc123']; $get('/app-enter'); };   // the app was closed: a new session
$home = (int)$me('location_id');
$set(['tour_step' => 99, 'energy' => 20]); $get('/gnome.php');

echo "== sleep: old pages and double sends\n";
$d = (int)$me('game_day');
$post('/hovel.php', ['do' => 'home_sleep', 'day' => $d]); $post('/hovel.php', ['do' => 'home_sleep', 'day' => $d]);
ok('the same sleep sent twice is one night', (int)$me('game_day') === $d + 1);
$post('/hovel.php', ['do' => 'wet:home_sleep', 'day' => $d]);
ok('an old page sleeps no second time', (int)$me('game_day') === $d + 1);
ok('...and says so', str_contains($get('/gnome.php'), 'That day is over already'));
[$st, $loc] = $req('/hovel.php', ['csrf' => 'old', 'do' => 'home_sleep', 'day' => $d + 1]);
ok('a page from before the app was closed: back to the game, nothing done', $st === 303 && $loc !== '' && (int)$me('game_day') === $d + 1 && str_contains($get('/gnome.php'), 'tap it once more'), "$st $loc");
[$st] = $req('/hovel.php', ['csrf' => 'old', 'do' => 'home_sleep'], ['X-Requested-With: fetch']);
ok('...a script still gets its 400', $st === 400);
$jar = ['gvapp' => 'abc123']; $b = $get('/garden.php');
ok('a lost session comes back without a word about logging in', $b !== '' && !str_contains($b, 'log in'));

echo "== water and sleep\n";
$seed = (int)q_val("SELECT seed_item_id FROM plants WHERE slug = 'potato'"); give_item($uid, $seed, 9); g5_boot();
$beds = array_values(array_filter(g5_state($uid)['tiles'], fn($t) => $t['state'] === 'ready'));
foreach ([1, 2, 3] as $_) game_sleep($uid);   // the first three days have their own weather
rw_app_user($uid); g5_forget();
$r = g5_tend($uid, 'plant', array_map(fn($t) => $t['x'] . '-' . $t['y'], $beds), $seed);
for ($i = 0; $i < 4 && !($n = g5_dry_count($uid)); $i++) { game_sleep($uid); rw_app_user($uid); g5_forget(); }   // a rainy day waters by itself
$b = $get('/gnome.php?thing=bed');
ok("$n dry beds: the bed offers to water first", $r['ok'] && $n > 0 && str_contains($b, 'Water and sleep'));
$own = fn() => (int)q_val('SELECT SUM(owed_days) FROM plot_tiles WHERE plot_id = ?', [(int)active_plot_id($uid)]);
$d = (int)$me('game_day'); $o = $own(); $post('/hovel.php', ['do' => 'wet:home_sleep', 'day' => $d]);
ok('one press waters all of them and sleeps one night', (int)$me('game_day') === $d + 1 && $own() === $o + $n, $o . ' ' . $own());

echo "== on the road\n";
$set(['energy' => 20, 'coins' => 0]); $get('/adventure.php');
$to = (int)q_val("SELECT id FROM locations WHERE slug = 'v-na-1-2'");
$post('/adventure.php', ['do' => 'start', 'dest' => $to, 'dest_auto' => 1]); $post('/adventure.php', ['do' => 'start', 'dest' => $to, 'dest_auto' => 1]);
$w = $walk(); ok('a walk started twice is one walk', (bool)$w && (int)q_val("SELECT COUNT(*) FROM expeditions WHERE user_id = ? AND status = 'active'", [$uid]) === 1);
$lose(); $b = $get('/adventure.php');
ok('closed on a walk: still on it', $walk() && $walk()['id'] === $w['id'] && !str_contains($b, 'pf-form'));
$d = (int)$me('game_day'); $post('/hovel.php', ['do' => 'home_sleep', 'day' => $d]);
ok('no bed from home while you are on the road', (int)$me('game_day') === $d);
$get('/adventure.php'); $post('/hovel.php', ['do' => 'camp_sleep', 'day' => $d]);
ok('a camp on the way: a night, and the walk goes on', (int)$me('game_day') === $d + 1 && $walk() && $walk()['id'] === $w['id']);
$set(['energy' => 0]); $b = $get('/adventure.php');
ok('no energy, no Petals: the page still offers a way on', preg_match('~name="go" value="[\d,]+" aria-label="Walk here~', $b) === 1);

echo "== in a fight\n";
$snail = (int)q_val("SELECT id FROM creatures WHERE slug = 'garden-snail'");
$foe = function () use ($snail, $walk): void { q('UPDATE expeditions SET encounter = ? WHERE id = ?', [json_encode(['type' => 'creature', 'id' => $snail, 'hp' => 10, 'max' => 10]), $walk()['id']]); };
$foe(); $set(['energy' => 20]); $b = $get('/adventure.php');
if (!str_contains($b, 'id="pfjson"')) {   // the deck page first
    preg_match_all('~name="do" value="(\w+)"~', $b, $m); echo '     before the fight: ' . implode(' ', array_unique($m[1])) . "\n";
    foreach (['pfd_fight', 'pfd_go', 'fight'] as $do) if (in_array($do, $m[1], true)) { $post('/adventure.php', ['do' => $do]); break; }
    $b = $get('/adventure.php');
}
$fight = fn(string $b): string => preg_match('~name="nonce" value="([^"]*)"~', $b, $m) ? $m[1] : '';
$n = $fight($b); ok('a fight is on', $n !== '' && str_contains($b, 'id="pfjson"'));
$d = (int)$me('game_day');
foreach (['home_sleep', 'camp_sleep', 'camp_nap', 'inn', 'bench', 'wet:camp_sleep'] as $do) $post('/hovel.php', ['do' => $do, 'day' => $d]);
ok('no sleep and no nap with something in front of you', (int)$me('game_day') === $d);
$set(['game_minute' => 1600]); $b = $get('/adventure.php');
ok('02:00 waits for the end of the fight', (int)$me('game_day') === $d && $fight($b) === $n);
$lose(); $b = $get('/adventure.php');
ok('closed in a fight: the same fight is still there', $fight($b) === $n, $fight($b) . ' ' . $n);
$snap = $walk()['encounter'];
$t = fn() => (int)(json_decode((string)$walk()['encounter'], true)['pf']['turn'] ?? 0); $t0 = $t();
$post('/adventure.php', ['do' => 'pfb_pass', 'nonce' => $n, 'turn' => $t0, 'moves' => '']); $a1 = $walk()['encounter'];
$post('/adventure.php', ['do' => 'pfb_pass', 'nonce' => $n, 'turn' => $t0, 'moves' => '']); $a2 = $walk()['encounter'];
if ($a1 !== $a2) { $x = json_decode($a1, true); $y = json_decode($a2, true); foreach ($x['pf'] as $k => $v) if ($v != ($y['pf'][$k] ?? null)) echo "     $k: " . substr(json_encode($v), 0, 200) . ' / ' . substr(json_encode($y['pf'][$k] ?? null), 0, 200) . "\n"; foreach ($x as $k => $v) if ($k !== 'pf' && $v != ($y[$k] ?? null)) echo "     $k\n"; }
ok('the same turn sent twice counts once', json_decode((string)$a1, true) == json_decode((string)$a2, true) && $t() === $t0 + 1, $t0 . ' ' . $t() . ' ' . strlen((string)$snap) . ' ' . strlen((string)$a1) . ' ' . strlen((string)$a2));
$post('/adventure.php', ['do' => 'deeper']); $post('/adventure.php', ['do' => 'return']);
ok('no walking past it', $walk() && $walk()['encounter'] !== null);
$b = $get('/garden.php'); ok('the other pages open meanwhile', str_contains($b, '</html>'));
$post('/adventure.php', ['do' => 'start', 'dest' => $home, 'dest_auto' => 1]);
ok('no second walk out of a fight', (int)q_val("SELECT COUNT(*) FROM expeditions WHERE user_id = ? AND status = 'active'", [$uid]) === 1);
q("UPDATE expeditions SET encounter = NULL, status = 'done' WHERE user_id = ?", [$uid]);
$b = $get('/adventure.php'); ok('02:00 comes right after', (int)$me('game_day') === $d + 1);

echo "== nothing left\n";
$set(['energy' => 0, 'coins' => 0, 'location_id' => $home, 'game_minute' => 600]); $get('/here.php');
$w0 = q_val('SELECT COUNT(*) FROM user_items WHERE user_id = ?', [$uid]);
$post('/adventure.php', ['do' => 'explore']); ok('no wander without energy', !$walk());
foreach (['clear', 'build', 'cheer', 'find', 'stock'] as $act) $post('/here.php', ['lid' => $home, 'mend_act' => $act, 'opt' => 0]);
ok('mending without energy or goods takes nothing', (int)$me('energy') === 0 && (int)$me('coins') === 0);
$b = $get('/gnome.php?thing=bed'); ok('home always has a free bed', str_contains($b, 'home_sleep'));

ok('no PHP messages, no errors, nothing below zero', !$bad, implode("\n     ", array_unique($bad)));
rw_app_end();
