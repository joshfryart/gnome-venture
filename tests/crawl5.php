<?php
// Rework: walk the whole app over a real server on a fresh save, at level 1 and at level 60 with three lamps lit.
// Every page in game/*.php that is not hidden, every dock tile, and links found on the way, up to 250 addresses a round.
// Fails on: a PHP warning, notice or fatal in the page, a 4xx or 5xx, an empty page, a line in the game's error log. Names of the closed regions are only listed (WARN).
// Run: php tests/crawl5.php      CRAWL_LIST=1 prints each address, CRAWL_MAX=60 for a short one.
declare(strict_types=1);
require __DIR__ . '/rw_app.php';
$uid = rw_app();
require_once APP_ROOT . '/includes/dock.php';
rw_fn('mend_on');
$max = (int)(getenv('CRAWL_MAX') ?: 250);
$closed = 'Olivewhistle|Birchbramble|Dunewhisper|Greatcanopy|Thornacre|Spicepeak|Blossomreach|Monsoon Tangle|Coralscatter';

$root = dirname(APP_ROOT);
@mkdir($root . '/server'); copy(dirname(__DIR__) . '/android/server/router.php', $root . '/server/router.php');
$probe = stream_socket_server('tcp://127.0.0.1:0'); $port = (int)substr(strrchr(stream_socket_get_name($probe, false), ':'), 1); fclose($probe);
$srv = proc_open([PHP_BINARY, '-d', 'display_errors=1', '-d', 'error_reporting=-1', '-S', '127.0.0.1:' . $port, '-t', APP_ROOT, $root . '/server/router.php'],
    [1 => ['file', '/dev/null', 'w'], 2 => ['file', $root . '/srv.log', 'w']], $pipes, APP_ROOT, ['GV_TOKEN' => 'abc123'] + getenv());
register_shutdown_function(static fn() => proc_terminate($srv));
$jar = ['gvapp' => 'abc123'];
/** One GET, no redirect followed: [status, location, body]. */
$get = function (string $path) use ($port, &$jar): array {
    $ck = implode('; ', array_map(fn($k, $v) => "$k=$v", array_keys($jar), $jar));
    $body = @file_get_contents("http://127.0.0.1:$port$path", false, stream_context_create(['http' => ['header' => "Cookie: $ck", 'follow_location' => 0, 'ignore_errors' => true, 'timeout' => 20]]));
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

$norm = function (string $href, string $from): ?string {
    $href = html_entity_decode($href, ENT_QUOTES);
    if ($href === '' || $href[0] === '#' || preg_match('~^[a-z]+:~i', $href)) return null;
    $href = (string)strtok($href, '#');
    if ($href === '' || $href[0] === '?') return strtok($from, '?') . $href;
    if ($href[0] !== '/') $href = '/' . $href;
    return str_ends_with((string)strtok($href, '?'), '.php') ? $href : null;
};
$NOT = ['logout.php', 'install.php', 'sitemap.php', 'config.php'];   // they leave the app or are no pages of it
$starts = function () use ($NOT, $uid): array {
    $s = [];
    foreach (glob(APP_ROOT . '/*.php') as $f) if (!in_array($b = basename($f), $NOT, true) && !solo_hide($b)) $s[] = '/' . $b;
    unset($_SESSION['nav_badges'], $_SESSION['solo_tiles']); $u = rw_app_user($uid);
    foreach (dock_nav(nav_groups($u, 'gnome.php')[0], $u) as $tiles) foreach ($tiles as $t) foreach ((array)$t as $h) if (is_string($h) && preg_match('~^/?[a-z_0-9]+\.php~', $h)) $s[] = '/' . ltrim($h, '/');
    return $s;
};
$round = function (string $name, array $queue) use ($get, $norm, $max, $closed, $NOT): void {
    $seen = $per = $bad = $warn = []; $n = 0; $quiet = '~_api\.php|dockstate|gnome_sprite|gnome_parts|show\.php|sso_|sights_shared|game_clock~'; $log = APP_ROOT . '/data/error-log.txt'; $size = is_file($log) ? (int)filesize($log) : 0; $slog = dirname(APP_ROOT) . '/srv.log'; $ssize = (int)filesize($slog);
    $starts = count(array_unique($queue));
    while ($queue && $n < $max) {
        $p = array_shift($queue); $base = (string)strtok($p, '?');
        if (isset($seen[$p]) || ($per[$base] ?? 0) >= 12 || in_array(ltrim($base, '/'), $NOT, true) || solo_hide(ltrim($p, '/'))) continue;
        $seen[$p] = 1; $per[$base] = ($per[$base] ?? 0) + 1; $n++;
        [$st, $loc, $body] = $get($p);
        if (getenv('CRAWL_LIST')) echo "     $st $p" . ($loc ? " > $loc" : '') . "\n";
        if ($st >= 500 || $st === 0 || ($st >= 400 && !preg_match($quiet, $base))) $bad[] = "$p: $st";
        clearstatcache();   // bootstrap.php shows nothing on the page: PHP's messages are in the server's own log
        if (filesize($slog) > $ssize) { if (preg_match('~PHP (Warning|Notice|Deprecated|Fatal|Parse|Recoverable|User)[^\n]*~', substr((string)file_get_contents($slog), $ssize), $m)) $bad[] = "$p: " . substr($m[0], 0, 240); $ssize = (int)filesize($slog); }
        if (preg_match('~(?:<b>)?(Warning|Notice|Deprecated|Fatal error|Parse error)(?:</b>)?: .{0,160}~', $body, $m)) $bad[] = "$p: " . strip_tags($m[0]);
        clearstatcache();
        if (is_file($log) && filesize($log) > $size) { $bad[] = "$p: LOG " . trim(substr((string)file_get_contents($log), $size, 260)); $size = (int)filesize($log); }
        if ($loc !== '') { if (($t = $norm($loc, $p)) !== null) $queue[] = $t; continue; }
        if ($st === 200 && trim($body) === '' && !preg_match($quiet, $base)) $bad[] = "$p: empty page";
        if (preg_match_all('~.{0,30}\b(?:' . $closed . ')\b.{0,20}~u', strip_tags((string)preg_replace('~<(script|style)\b.*?</\1>~s', '', $body)), $m)) $warn[] = "$p: " . trim($m[0][0]);
        preg_match_all('~<a\b[^>]*?\shref="([^"]*)"~', $body, $m);
        foreach (array_unique($m[1]) as $href) if (($t = $norm($href, $p)) !== null && !isset($seen[$t])) $queue[] = $t;
    }
    // API and picture addresses ($quiet) may say 4xx or nothing to a bare GET.
    foreach ($warn as $w) echo "WARN closed region name  $w\n";
    ok("$name: $n addresses ($starts to start from), " . count($per) . ' pages, no PHP message, no broken page', !$bad, "\n     " . implode("\n     ", array_slice($bad, 0, 25)) . (count($bad) > 25 ? "\n     and " . (count($bad) - 25) . ' more' : ''));
    ok("$name: enough was seen", $n >= min($max, 100), (string)$n);
};

$round('level 1', $starts());

// ---- level 60, three lamps lit, a purse, and one place of each kind in the open regions
foreach (['NA', 'NWE', 'CA'] as $c) mend_debug_set($uid, $c, 26, true);
q('UPDATE users SET level = 60, coins = 50000, energy = 40 WHERE id = ?', [$uid]);
ok('three lamps are lit and Sunsprinkle is open', mend_lamp_lit($uid, 'CA') && mend_region_open($uid, 'CB') && !mend_region_open($uid, 'SA'));
$round('level 60', $starts());
foreach (q("SELECT l.id, l.slug FROM locations l JOIN regions r ON r.id = l.region_id WHERE r.code IN ('NA','NWE','CA','CB') GROUP BY r.code, l.kind ORDER BY l.id")->fetchAll() as $l) {
    q('UPDATE users SET location_id = ? WHERE id = ?', [(int)$l['id'], $uid]);
    $bad = []; clearstatcache(); $at = (int)filesize($root . '/srv.log');
    foreach (['/here.php', '/town.php', '/landmark.php', '/world.php', '/gather.php', '/market.php'] as $p) {
        [$st, , $b] = $get($p);
        if ($st >= 400 || $st === 0 || preg_match('~(Warning|Notice|Deprecated|Fatal error)(?:</b>)?: .{0,160}~', $b, $m)) $bad[] = "$p $st " . strip_tags($m[0] ?? '');
    }
    if (preg_match_all('~PHP (Warning|Notice|Deprecated|Fatal|Parse)[^\n]*~', substr((string)file_get_contents($root . '/srv.log'), $at), $m)) $bad = array_merge($bad, array_slice(array_unique($m[0]), 0, 4));
    if ($bad) ok('standing at ' . $l['slug'], false, implode(' | ', $bad));
}
rw_app_end();
