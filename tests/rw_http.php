<?php
// The game over HTTP on the save of rw_app.php: $req($path, $post, $headers) = [status, location, body]. No redirect is followed; $csrf holds the last page's token, $jar the cookies.
// After every request: PHP messages and lines in the error log, a 5xx, less than none of anything, a level over 100 and two walks at once land in $bad.
// Before the require: $uid = rw_app(); optional $list = true prints every request.
declare(strict_types=1);
$list ??= false;
$root = dirname(APP_ROOT);
@mkdir($root . '/server'); copy(dirname(__DIR__) . '/android/server/router.php', $root . '/server/router.php');
$probe = stream_socket_server('tcp://127.0.0.1:0'); $port = (int)substr(strrchr(stream_socket_get_name($probe, false), ':'), 1); fclose($probe);
$srv = proc_open([PHP_BINARY, '-d', 'display_errors=1', '-d', 'error_reporting=-1', '-S', '127.0.0.1:' . $port, '-t', APP_ROOT, $root . '/server/router.php'],
    [1 => ['file', '/dev/null', 'w'], 2 => ['file', $root . '/srv.log', 'w']], $pipes, APP_ROOT, ['GV_TOKEN' => 'abc123'] + getenv());
register_shutdown_function(static fn() => proc_terminate($srv));
$jar = ['gvapp' => 'abc123'];
$logs = [$root . '/srv.log' => 0, APP_ROOT . '/data/error-log.txt' => 0];
$bad = []; $csrf = '';

/** One request, no redirect followed: [status, location, body]. New lines in the logs go to $bad. */
$req = function (string $path, ?array $post = null, array $head = []) use ($port, &$jar, &$logs, &$bad, &$csrf, $list, $uid): array {
    $h = ['Cookie: ' . implode('; ', array_map(fn($k, $v) => "$k=$v", array_keys($jar), $jar)), 'Accept: application/xhtml+xml', ...$head];   // not text/html: the guard against a double tap would hide the second press
    if ($post !== null) $h[] = 'Content-Type: application/x-www-form-urlencoded';
    $what = $path . ($post === null ? '' : ' <- ' . urldecode(http_build_query(array_diff_key($post, ['csrf' => 1, '_n' => 1]))));
    $body = @file_get_contents("http://127.0.0.1:$port$path", false, stream_context_create(['http' => ['method' => $post === null ? 'GET' : 'POST', 'content' => $post === null ? '' : http_build_query($post), 'header' => $h, 'follow_location' => 0, 'ignore_errors' => true, 'timeout' => 30]]));
    $st = 0; $loc = '';
    foreach ($http_response_header ?? [] as $l) {
        if (preg_match('~^HTTP/\S+ (\d+)~', $l, $m)) $st = (int)$m[1];
        if (stripos($l, 'Location:') === 0) $loc = trim(substr($l, 9));
        if (preg_match('~^Set-Cookie: ([^=]+)=([^;]*)~i', $l, $m)) $jar[$m[1]] = $m[2];
    }
    if (preg_match('~name="csrf" value="([^"]+)"~', (string)$body, $m)) $csrf = $m[1];
    if ($list) echo "     $st $what" . ($loc ? " > $loc" : '') . "\n";
    if ($st >= 500 || $st === 0) $bad[] = "$what: $st";
    clearstatcache();
    foreach ($logs as $f => $at) if (is_file($f) && filesize($f) > $at) {
        $new = substr((string)file_get_contents($f), $at); $logs[$f] = (int)filesize($f);
        if (preg_match('~PHP (Warning|Notice|Deprecated|Fatal|Parse|Recoverable|User)[^\n]*~', $new, $m)) $bad[] = "$what: " . substr($m[0], 0, 260);
        elseif (str_ends_with($f, 'error-log.txt')) $bad[] = "$what: LOG " . trim(substr($new, 0, 300));
    }
    $u = q_one('SELECT coins, energy, hp, level, xp, location_id FROM users WHERE id = ?', [$uid]);
    foreach (['coins', 'energy', 'hp', 'xp'] as $k) if ($u[$k] !== null && (int)$u[$k] < 0) { $bad[] = "$what: $k is " . $u[$k]; q("UPDATE users SET $k = 1 WHERE id = ?", [$uid]); }
    if ((int)$u['level'] > 100) $bad[] = "$what: level " . $u['level'];
    if ($n = q_val('SELECT item_id FROM user_items WHERE user_id = ? AND qty < 0 LIMIT 1', [$uid])) { $bad[] = "$what: less than none of item $n"; q('DELETE FROM user_items WHERE qty < 0'); }
    if ((int)q_val("SELECT COUNT(*) FROM expeditions WHERE user_id = ? AND status = 'active'", [$uid]) > 1) $bad[] = "$what: two walks at once";
    return [$st, $loc, (string)$body];
};
for ($i = 0; $i < 50 && !@fsockopen('127.0.0.1', $port); $i++) usleep(100000);
$req('/app-enter');
