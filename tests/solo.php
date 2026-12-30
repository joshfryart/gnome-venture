<?php
// The app without other players: hidden pages lead back, menus open step by step, and no link of the game ends on a hidden page or on the internet.
declare(strict_types=1);
// SOLO_RAW=1 php tests/solo.php: without the net (solo_clean), so the crawl names every page that still draws a dead link. SOLO_LIST=1: also the pages it saw.
require __DIR__ . '/rw_app.php';
$uid = rw_app(true, !getenv('SOLO_RAW') ? null : function (string $game): void {
    $f = $game . '/includes/solo.php';
    file_put_contents($f, str_replace("ob_start('solo_clean_buffer');", '', (string)file_get_contents($f)));
});
rw_load_modules();
require_once APP_ROOT . '/includes/layout.php';
require_once APP_ROOT . '/includes/home_slim.php';
require_once APP_ROOT . '/includes/hub_pages.php';
require_once APP_ROOT . '/includes/welcome_back.php';
require_once APP_ROOT . '/includes/festival.php';
require_once APP_ROOT . '/includes/today_social.php';
$_SERVER['HTTP_HOST'] = '127.0.0.1';

// The five regions have no pet shop left. One is put in here, so the rule that would shut it stays tested.
ok('no pet shop in the world of the app', !q_val("SELECT 1 FROM shops WHERE slug LIKE '%-pet-shop'"));
$petShop = db_insert('shops', ['name' => 'Test Pets', 'slug' => 'test-pet-shop', 'location_id' => (int)q_val("SELECT id FROM locations WHERE slug = 'v-na-1-1'")]);

// ---- where hidden pages lead: never to another hidden page
$bad = [];
foreach (SOLO_PAGES as $p => $to) {
    if (!is_file(APP_ROOT . '/' . $p)) $bad[] = "$p is not a page";
    if (solo_hide($to) || !is_file(APP_ROOT . '/' . strtok($to, '?'))) $bad[] = "$p leads to $to";
}
ok('every hidden page leads to an open page', !$bad, implode(', ', $bad));
ok('the job list is open, its player board and monthly jobs are not', solo_target('jobs.php', ['t' => 'journey']) === null && solo_target('jobs.php', ['p' => 'post']) === 'jobs.php' && solo_target('jobs.php', ['p' => 'monthly']) !== null);
ok('Cat Fish is open, its pet shops are not', solo_target('catfish.php') === null && solo_pet_shops() !== [] && solo_target('shop.php', ['id' => (string)solo_pet_shops()[0]]) !== null && solo_target('shop.php', ['id' => '999999']) === null);
ok('strange queries do no harm', solo_target('jobs.php', ['p' => ['post']]) === null && solo_target('jigsaw.php', ['t' => ['1']]) === null);
ok('solo_hide knows pages, addresses and features', solo_hide('race.php') && solo_hide('/jobs.php?t=jobs&p=post') && solo_hide('gifts') && !solo_hide('games.php') && !solo_hide('garden.php') && !solo_hide('catfish.php'));

// ---- the net
$h = solo_clean('<p><a href="/profile.php?id=2">Moss</a> · <a class="btn" href="/market.php">Sell</a> · <a href="garden.php">Garden</a> · <a class="x" href="https://example.org/a">out</a> · <a href="#top">up</a></p>');
ok('links to hidden pages and outside are taken out, names stay', $h === '<p>Moss ·  · <a href="garden.php">Garden</a> ·  · <a href="#top">up</a></p>', $h);

// ---- menus
$nav = function (): array {
    unset($_SESSION['nav_badges'], $_SESSION['solo_tiles']);
    $u = rw_app_user();
    return array_map(fn($t) => array_column($t, 2), rwh_nav__solo(nav_groups($u, 'gnome.php')[0], $u));
};
$n = $nav();
ok('a new gnome has six tiles in four menus', $n === ['You' => ['Hovel', 'Satchel', 'Settings'], 'Garden' => ['Garden'], 'Explore' => ['Here'], 'Together' => ['Story']], json_encode($n));
q('UPDATE users SET game_day = 3 WHERE id = ?', [$uid]);
$n = $nav();
ok('after the second sleep: World, Shops, Almanac, Tasks', in_array('World', $n['Explore'], true) && in_array('Shops', $n['Explore'], true) && in_array('Almanac', $n['You'], true) && in_array('Tasks', $n['Together'], true) && !in_array('Workshop', $n['You'], true));
q('UPDATE user_recipes SET made = 1 WHERE user_id = ?', [$uid]);
if (!q_val('SELECT 1 FROM user_recipes WHERE user_id = ? AND made > 0', [$uid])) db_insert('user_recipes', ['user_id' => $uid, 'recipe_id' => (int)q_val('SELECT MIN(id) FROM recipes'), 'made' => 1, 'learned_at' => now()]);
ok('the first dish opens the Workshop', in_array('Workshop', $nav()['You'], true));
ok('no fight yet: no Puzzle box', !in_array('Puzzle box', $nav()['Together'], true));
unlock_entries($uid, (string)q_val("SELECT unlock_key FROM encyclopedia_entries WHERE unlock_key LIKE 'creature:%' LIMIT 1"));
ok('the first creature opens the Puzzle box', in_array('Puzzle box', $nav()['Together'], true));
q('UPDATE users SET level = ? WHERE id = ?', [SOLO_ALL_LEVEL, $uid]);
$n = $nav();
ok('level ' . SOLO_ALL_LEVEL . ': all 15 tiles', count(array_merge(...array_values($n))) === 15, json_encode($n));
$files = array_column(SOLO_TILES, 1);
ok('no tile is a hidden page', !array_filter($files, 'solo_hide'));

// ---- page parts
ok('the treehouse has no race and no weighing', !array_intersect(['race', 'marrow'], array_merge(...array_column(treehouse_rooms(), 2))));
$tree = treehouse_view(rw_app_user());
ok('the treehouse has the Cat Fish nook', str_contains($tree, 'catfish.php'));
ok('no contest that needs votes', !str_contains($tree, 'gotm.php') && !str_contains($tree, 'carve.php') && str_contains($tree, 'show.php'));
$days = [];
for ($d = 3; $d < 43; $d++) { q('UPDATE users SET game_day = ? WHERE id = ?', [$d, $uid]); $dc = daily_card(rw_app_user()); if ($dc && solo_hide((string)$dc['link'])) $days[] = $dc['key']; }
ok('40 daily cards, none to a hidden page', !$days, implode(',', $days));
ok('no news row, no jar line', home_slim_news_html($uid) === '' && today_social_html(rw_app_user(), 'line') === '');

// ---- crawl over a real server, from the tiles
$probe = stream_socket_server('tcp://127.0.0.1:0'); $port = (int)substr(strrchr(stream_socket_get_name($probe, false), ':'), 1); fclose($probe);   // any free port
$root = dirname(APP_ROOT);
@mkdir($root . '/server'); copy(dirname(__DIR__) . '/android/server/router.php', $root . '/server/router.php');
// ---- one show every seventh day, judged against the townsfolk
require_once APP_ROOT . '/includes/contests.php';
require_once APP_ROOT . '/includes/letters.php';
require_once APP_ROOT . '/includes/morning.php';
require_once APP_ROOT . '/includes/flowers.php';
$rows = contests_hub_rows(rw_app_user());
ok('the contest hall holds the Village Show alone', count($rows) === 1 && $rows[0][5] === 'show.php', json_encode($rows));
ok('the Fair leads to the show', solo_target('fair.php') === 'show.php' && solo_hide('fair.php'));
q('UPDATE users SET game_day = 0, game_minute = 400 WHERE id = ?', [$uid]); rw_app_user();   // first day of a week
set_setting('show_pick', '');
$crops = $shut = $moved = $twice = []; $last = '';
for ($w = 0; $w < 6; $w++) {
    $c = show_crop();
    if (!crop5_open($uid, $c)) $shut[] = $c;
    if ($c === $last) $twice[] = $c;
    $last = $crops[] = $c;
    for ($i = 0; $i < 7; $i++) { if (show_crop() !== $c) $moved[] = "$w/$i"; game_sleep($uid); rw_app_user(); }
}
ok('the crop of the week is one the gnome can grow', !$shut, implode(' ', $shut));
ok('it stays for seven sleeps and is never the same twice running', !$moved && !$twice, implode(' ', [...$moved, ...$twice]));
$week = job_period_key('weekly'); $crop = show_crop();
$size = fn(float $s) => [q('DELETE FROM show_entries WHERE user_id = ?', [$uid]), db_insert('show_entries', ['week' => $GLOBALS['week'], 'user_id' => $uid, 'crop' => $GLOBALS['crop'], 'size' => $s, 'entered_at' => now()])];
$pay = show_prizes_solo($uid);
$folk = array_column(show_folk($uid, $week, $crop), 'size'); rsort($folk);
$size($folk[0] + 1);
$was = rw_app_user();
for ($i = 0; $i < 6; $i++) game_sleep($uid);
ok('six sleeps: not judged yet', q_val('SELECT placed FROM show_entries WHERE user_id = ?', [$uid]) === null && rw_app_user()['coins'] === $was['coins']);
game_sleep($uid); $now = rw_app_user();
ok('the seventh sleep judges it, with no page opened: first, prize and ribbon', (int)q_val('SELECT placed FROM show_entries WHERE user_id = ?', [$uid]) === 1 && (int)$now['coins'] === (int)$was['coins'] + $pay[1] && (int)$now['ribbons'] === (int)$was['ribbons'] + 1, $was['coins'] . ' to ' . $now['coins']);
ok('the Morning card says so', str_contains(solo_morning_rows($now), 'came first') && str_contains(morning_card($uid), 'came first'));
settle_shows(); settle_arrangements();
ok('paid once', rw_app_user()['coins'] === $now['coins']);
$week = job_period_key('weekly'); $crop = show_crop();
$folk = array_column(show_folk($uid, $week, $crop), 'size');
$size(0.1); $was = rw_app_user();
for ($i = 0; $i < 7; $i++) game_sleep($uid);
$now = rw_app_user();
ok('the smallest one loses to every townsfolk and still gets a little', (int)q_val('SELECT placed FROM show_entries WHERE user_id = ?', [$uid]) === count($folk) + 1 && (int)$now['coins'] === (int)$was['coins'] + $pay[min(4, count($folk) + 1)] && count($folk) >= 3);

// ---- lost letters: the game day, open regions, not on the World page
$open = open_regions($uid); $bad = $seen = []; $before = 0;
for ($i = 0; $i < 12; $i++) {
    $l = letters_info(rw_app_user());
    $code = (string)q_val('SELECT code FROM regions WHERE id = ?', [(int)$l['loc']['region_id']]);
    if (!in_array($code, $open, true) || (int)$l['loc']['id'] === $before || letters_info(rw_app_user())['loc']['id'] !== $l['loc']['id']) $bad[] = $l['loc']['name'];
    $seen[$before = (int)$l['loc']['id']] = 1;
    game_sleep($uid);
}
ok('a new letter after each sleep, always in an open region', !$bad && count($seen) > 2, implode(', ', $bad));
$u = rw_app_user(); $l = letters_info($u); $t = (int)$l['loc']['id'];
ok('elsewhere: the Morning card tells, the World page does not', letters_box($u) === '' && str_contains(morning_card($uid), 'letters.php'));
q('UPDATE users SET location_id = ? WHERE id = ?', [$t, $uid]); $u = rw_app_user();
ok('at the place: the stone is under its picture', str_contains(rw_hook('here_extra', '', $u, $l['loc']), 'Lift the stone'));
$c = (int)$u['coins']; [$won] = letters_look($u); [$again] = letters_look(rw_app_user());
$u = rw_app_user();
$note = (string)letters_info($u)['state']['letter'];
ok('one letter, paid once', $won && !$again && (int)$u['coins'] === $c + letters_petals(false, $t) && letters_petals(false, $t) === 48, (string)((int)$u['coins'] - $c));
ok('the note is plain: no long dash, no empty name', $note !== '' && !preg_match('/—|\{/u', implode('', LETTER_NOTES_SOLO) === '' ? '—' : $note) && !str_contains(implode('', LETTER_NOTES_SOLO), '—'), $note);
ok('found: no row, no stone', !str_contains(solo_morning_rows($u), 'letters.php') && letters_box($u) === '');
$far = (int)q_val("SELECT l.id FROM locations l JOIN regions r ON r.id = l.region_id WHERE r.code = ? AND l.kind = 'village' LIMIT 1", [R5[4]]);
ok('a letter far out pays by the prices there', letters_petals(false, $far) === (int)round(48 * rw_by_region('price_t', R5[4])));

q('UPDATE users SET game_day = 3 WHERE id = ?', [$uid]);
q("UPDATE users SET away_from = '2026-01-01 00:00:00' WHERE id = ?", [$uid]);
$srv = proc_open([PHP_BINARY, '-S', '127.0.0.1:' . $port, '-t', APP_ROOT, $root . '/server/router.php'], [1 => ['file', '/dev/null', 'w'], 2 => ['file', $root . '/srv.log', 'w']], $pipes, APP_ROOT, ['GV_TOKEN' => 'abc123'] + getenv());
register_shutdown_function(static fn() => proc_terminate($srv));
$jar = ['gvapp' => 'abc123'];
/** One request, no redirect followed: [status, location, body]. */
$get = function (string $path, ?array $post = null) use ($port, &$jar): array {
    $ck = implode('; ', array_map(fn($k, $v) => "$k=$v", array_keys($jar), $jar));
    $body = @file_get_contents("http://127.0.0.1:$port$path", false, stream_context_create(['http' => ['method' => $post === null ? 'GET' : 'POST', 'content' => http_build_query($post ?? []), 'header' => "Cookie: $ck\r\nContent-Type: application/x-www-form-urlencoded", 'follow_location' => 0, 'ignore_errors' => true, 'timeout' => 20]]));
    $st = 0; $loc = '';
    foreach ($http_response_header ?? [] as $l) {
        if (preg_match('~^HTTP/\S+ (\d+)~', $l, $m)) $st = (int)$m[1];
        if (stripos($l, 'Location:') === 0) $loc = trim(substr($l, 9));
        if (preg_match('~^Set-Cookie: ([^=]+)=([^;]*)~i', $l, $m)) $jar[$m[1]] = $m[2];
    }
    return [$st, $loc, (string)$body];
};
for ($i = 0; $i < 50 && !@fsockopen('127.0.0.1', $port); $i++) usleep(100000);
$get('/app-enter');
$wrong = [];
foreach (SOLO_PAGES as $p => $to) {
    if ($p === 'logout.php') continue;   // the app's own router answers that one
    foreach ([null, ['do' => 'x']] as $post) { [$st, $loc] = $get('/' . $p, $post); if ($st !== 302 || !str_ends_with($loc, $to)) $wrong[] = "$p $st $loc"; }
}
ok('over the web: each hidden page (GET and POST) leads to its place', !$wrong, implode(' | ', $wrong));
ok('news and pet shop addresses lead back too', str_ends_with($get('/index.php?news=all')[1], 'gnome.php') && str_ends_with($get('/shop.php?id=' . $petShop)[1], 'tab=markets'));
q('DELETE FROM shops WHERE id = ?', [$petShop]);
ok('coming back after days away does not silence the tour', q_val('SELECT away_from FROM users WHERE id = ?', [$uid]) === null);
$set = $get('/account.php')[2];
ok('Settings has no email, password or delete', str_contains($set, 'Settings') && !preg_match('~type="(password|email)"|Delete my account~', $set) && str_contains($set, 'Easy roads'));

$seen = []; $queue = array_map(fn($f) => '/' . $f, $files); $hits = []; $broken = []; $n = 0;
$norm = function (string $href, string $from): ?string {
    $href = html_entity_decode($href, ENT_QUOTES);
    if ($href === '' || $href[0] === '#' || preg_match('~^(javascript|data|mailto):~i', $href)) return null;
    $href = strtok($href, '#');
    if (solo_outside($href)) return 'OUT ' . $href;
    if ($href[0] === '?') return strtok($from, '?') . $href;
    return $href[0] === '/' ? $href : '/' . $href;
};
$per = [];
while ($queue && $n < 140) {
    $p = array_shift($queue);
    $base = strtok($p, '?');
    if (isset($seen[$p]) || ($per[$base] ?? 0) >= 9 || !str_ends_with($base, '.php')) continue;
    $seen[$p] = 1; $per[$base] = ($per[$base] ?? 0) + 1; $n++;
    [$st, $loc, $body] = $get($p);
    if ($st >= 400 || $st === 0) { $broken[] = "$p $st"; continue; }
    if ($loc !== '') { $t = $norm($loc, $p); if ($t !== null && (str_starts_with($t, 'OUT') || solo_hide($t))) $hits["$p > $t"] = 1; elseif ($t) $queue[] = $t; continue; }
    preg_match_all('~<a\b[^>]*?\shref="([^"]*)"~', $body, $m);
    foreach (array_unique($m[1]) as $href) {
        $t = $norm($href, $p);
        if ($t === null) continue;
        if (str_starts_with($t, 'OUT') || solo_hide($t)) $hits["$base > $t"] = 1; else $queue[] = $t;
    }
}
ok("crawl: $n pages from the 15 tiles, no link to a hidden page or outside", !$hits, implode(' | ', array_slice(array_keys($hits), 0, getenv('SOLO_RAW') ? null : 12)));
ok('crawl: no broken page', !$broken, implode(' | ', array_slice($broken, 0, 8)));
if (getenv('SOLO_LIST')) echo implode("\n", array_keys($seen)) . "\n";
rw_app_end();
