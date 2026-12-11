<?php
// One game request = one forked child that includes the page file with faked superglobals (the same entry point the web server uses), so the game's
// per-request caches never outlive a request. The parent (the bot logic) never loads the game and never opens the database.
require_once __DIR__ . '/shim.php';

/** Fork for $req. Returns [pid, socket]; in the child pid is 0 and the socket is the write end. */
function gvb_fork(): array
{
    $pair = stream_socket_pair(STREAM_PF_UNIX, STREAM_SOCK_STREAM, 0);
    $pid = pcntl_fork();
    if ($pid < 0) throw new RuntimeException('fork failed');
    if ($pid === 0) { fclose($pair[0]); return [0, $pair[1]]; }
    fclose($pair[1]);
    return [$pid, $pair[0]];
}

/** Parent: read the child's result. A child that died without a report gives ['crash' => ...]. */
function gvb_collect(int $pid, $sock, array $req): array
{
    $buf = stream_get_contents($sock); fclose($sock);
    pcntl_waitpid($pid, $status);
    $res = $buf !== '' && $buf !== false ? @unserialize($buf) : false;
    if (!is_array($res)) $res = ['crash' => 'no report from child (exit ' . (pcntl_wifexited($status) ? pcntl_wexitstatus($status) : 'signal ' . pcntl_wtermsig($status)) . ')', 'errors' => [['type' => 'crash', 'msg' => 'child died without a report: ' . substr((string)$buf, 0, 300), 'file' => (string)($req['page'] ?? ''), 'line' => 0]], 'flash' => [], 'forms' => [], 'status' => 0, 'state' => null];
    return $res;
}

/** Child: set the request up and return the file to include (the caller includes it at the top level, like the web server would). */
function gvb_child_setup(array $req, $sock): string
{
    $root = $req['root']; $page = $req['page'];
    $GLOBALS['GVB_REQ'] = $req; $GLOBALS['GVB_SOCK'] = $sock; $GLOBALS['GVB_ERRORS'] = []; $GLOBALS['GVB_HEADERS'] = []; $GLOBALS['GVB_STATUS'] = 200;
    $GLOBALS['GVB_NOW'] = (int)$req['now']; $GLOBALS['GVB_USEC'] = 0;
    mt_srand((int)$req['seed']);
    $post = $req['post'] ?? null; $get = $req['get'] ?? [];
    $qs = http_build_query($get);
    $_GET = $get; $_POST = []; if ($post) parse_str(http_build_query($post), $_POST);   // names like qty[12] become arrays, as PHP does for a real form post
    $_COOKIE = []; $_FILES = []; $_REQUEST = $_GET + $_POST;
    $_SERVER = [
        'REQUEST_METHOD' => $post === null ? 'GET' : 'POST', 'SCRIPT_NAME' => '/' . $page, 'PHP_SELF' => '/' . $page, 'SCRIPT_FILENAME' => $root . '/' . $page,
        'REQUEST_URI' => '/' . $page . ($qs !== '' ? '?' . $qs : ''), 'QUERY_STRING' => $qs, 'HTTP_HOST' => 'bots.local', 'SERVER_NAME' => 'bots.local', 'SERVER_PORT' => '80',
        'REMOTE_ADDR' => $req['ip'] ?? '10.9.0.1', 'HTTP_ACCEPT' => empty($req['ajax']) ? 'text/html,application/xhtml+xml' : 'application/json', 'HTTP_USER_AGENT' => 'gvbot',
        'REQUEST_TIME' => (int)$req['now'], 'REQUEST_TIME_FLOAT' => (float)$req['now'], 'DOCUMENT_ROOT' => $root, 'SERVER_PROTOCOL' => 'HTTP/1.1', 'argv' => [], 'argc' => 0,
    ];
    if (!empty($req['ajax'])) $_SERVER['HTTP_X_REQUESTED_WITH'] = is_string($req['ajax']) ? $req['ajax'] : 'fetch';
    if (!empty($req['referer'])) $_SERVER['HTTP_REFERER'] = 'http://bots.local/' . $req['referer'];
    if (isset($req['body'])) $GLOBALS['GVB_BODY'] = $req['body'];
    chdir(dirname($root . '/' . $page));
    $sdir = dirname($root) . '/sessions'; if (!is_dir($sdir)) @mkdir($sdir, 0777, true);
    ini_set('session.save_path', $sdir); ini_set('session.gc_probability', '0'); ini_set('session.use_cookies', '0'); ini_set('session.cache_limiter', '');
    $sid = (string)($req['sid'] ?? 'anon');
    if (!is_file($sdir . '/sess_' . $sid)) touch($sdir . '/sess_' . $sid);
    session_id($sid);
    ini_set('error_log', dirname($root) . '/php-error.log');
    $GLOBALS['GVB_LOGPOS'] = [];
    foreach ([$root . '/data/error-log.txt', dirname($root) . '/php-error.log'] as $lf) { clearstatcache(true, $lf); $GLOBALS['GVB_LOGPOS'][$lf] = is_file($lf) ? filesize($lf) : 0; }
    error_reporting(E_ALL);
    set_error_handler(function (int $no, string $msg, string $file, int $line) use ($root): bool {
        if (!(error_reporting() & $no)) return true;   // @-silenced
        if (count($GLOBALS['GVB_ERRORS']) < 20) $GLOBALS['GVB_ERRORS'][] = ['type' => 'E' . $no, 'msg' => $msg, 'file' => str_replace($root . '/', '', $file), 'line' => $line];
        return true;
    });
    register_shutdown_function('gvb_child_report');
    ob_start();
    return $root . '/' . $page;
}

/** Forms of a page as a player sees them: [['a' => action, 'f' => [name => value] (hidden + defaults), 'b' => [[name, value, label, disabled]], 'in' => [name => [type, min, max]], 'sel' => [name => [values]]]]. */
function gvb_parse_forms(string $html, string $page): array
{
    $forms = [];
    if (!preg_match_all('~<form\b([^>]*)>(.*?)</form>~is', $html, $mm, PREG_SET_ORDER)) return [];
    $attr = function (string $tag, string $name): ?string { return preg_match('~\b' . $name . '\s*=\s*(?:"([^"]*)"|\'([^\']*)\'|([^\s>]+))~i', $tag, $m) ? html_entity_decode($m[1] !== '' ? $m[1] : ($m[2] ?? '') . ($m[3] ?? ''), ENT_QUOTES | ENT_HTML5) : null; };
    foreach ($mm as $m) {
        if (strtolower((string)$attr($m[1], 'method')) !== 'post') continue;
        $act = (string)($attr($m[1], 'action') ?? '');
        $act = preg_replace('~^https?://[^/]+~', '', $act); $act = ltrim((string)preg_replace('~#.*$~', '', $act), '/');
        if ($act === '') $act = $page;
        $f = []; $b = []; $in = []; $sel = [];
        if (preg_match_all('~<input\b([^>]*)>~is', $m[2], $im)) foreach ($im[1] as $t) {
            $n = $attr($t, 'name'); if ($n === null) continue;
            $ty = strtolower((string)($attr($t, 'type') ?? 'text')); $v = (string)($attr($t, 'value') ?? '');
            $dis = (bool)preg_match('~\bdisabled\b~i', $t);
            if ($ty === 'hidden') { if (!$dis) $f[$n] = $v; }
            elseif ($ty === 'submit') $b[] = [$n, $v, $v, $dis];
            elseif ($ty === 'radio' || $ty === 'checkbox') { if (!$dis) { $sel[$n][] = $v; if (preg_match('~\bchecked\b~i', $t)) $f[$n] = $v; } }
            elseif (!$dis) { $in[$n] = [$ty, $attr($t, 'min'), $attr($t, 'max')]; if ($v !== '') $f[$n] = $v; }
        }
        if (preg_match_all('~<select\b([^>]*)>(.*?)</select>~is', $m[2], $sm, PREG_SET_ORDER)) foreach ($sm as $s) {
            $n = $attr($s[1], 'name'); if ($n === null) continue;
            if (preg_match_all('~<option\b([^>]*)>([^<]*)~is', $s[2], $om, PREG_SET_ORDER)) foreach ($om as $o) {
                if (preg_match('~\bdisabled\b~i', $o[1])) continue;
                $v = $attr($o[1], 'value') ?? trim($o[2]); $sel[$n][] = $v;
                if (preg_match('~\bselected\b~i', $o[1]) || !isset($f[$n])) { if (preg_match('~\bselected\b~i', $o[1]) || !array_key_exists($n, $f)) $f[$n] = $v; }
            }
        }
        if (preg_match_all('~<textarea\b([^>]*)>~is', $m[2], $tm)) foreach ($tm[1] as $t) { $n = $attr($t, 'name'); if ($n !== null) $in[$n] = ['textarea', null, null]; }
        if (preg_match_all('~<button\b([^>]*)>(.*?)</button>~is', $m[2], $bm, PREG_SET_ORDER)) foreach ($bm as $bt) {
            $ty = strtolower((string)($attr($bt[1], 'type') ?? 'submit')); if ($ty !== 'submit') continue;
            $lbl = substr(trim(preg_replace('~\s+~', ' ', html_entity_decode(strip_tags($bt[2]), ENT_QUOTES | ENT_HTML5))), 0, 60);
            if ($lbl === '') $lbl = substr((string)($attr($bt[1], 'aria-label') ?? ''), 0, 60);   // a picture button (a map square) says what it is in its aria-label
            $b[] = [$attr($bt[1], 'name'), (string)($attr($bt[1], 'value') ?? ''), $lbl, (bool)preg_match('~\bdisabled\b~i', $bt[1])];
        }
        $forms[] = ['a' => $act, 'f' => $f, 'b' => $b, 'in' => $in, 'sel' => $sel];
    }
    return $forms;
}

/** Child shutdown: send what happened to the parent. */
function gvb_child_report(): void
{
    static $done = false; if ($done) return; $done = true;
    $req = $GLOBALS['GVB_REQ']; $root = $req['root'];
    $html = ''; while (ob_get_level() > 0) { $html = (string)ob_get_clean() . $html; }
    $errors = $GLOBALS['GVB_ERRORS'];
    $le = error_get_last();
    if ($le && in_array($le['type'], [E_ERROR, E_PARSE, E_CORE_ERROR, E_COMPILE_ERROR], true)) $errors[] = ['type' => 'fatal', 'msg' => $le['message'], 'file' => str_replace($root . '/', '', $le['file']), 'line' => $le['line']];
    $res = ['status' => $GLOBALS['GVB_STATUS'] ?? 200, 'loc' => '', 'flash' => [], 'forms' => [], 'state' => null, 'csrf' => $_SESSION['csrf'] ?? '', 'sid' => session_status() === PHP_SESSION_ACTIVE ? session_id() : (string)($req['sid'] ?? ''), 'len' => strlen($html)];
    foreach ($GLOBALS['GVB_HEADERS'] as $h) if (stripos($h, 'Location:') === 0) $res['loc'] = ltrim(trim(substr($h, 9)), '/');
    try {
        if (function_exists('db') && isset($GLOBALS['CONFIG']) && db()->inTransaction()) { db()->rollBack(); $errors[] = ['type' => 'open_tx', 'msg' => 'request ended inside a transaction (rolled back)', 'file' => $req['page'], 'line' => 0]; }
    } catch (Throwable $e) {}
    // result messages: what the next page would show (flash queue, prize boxes), and what this page already rendered
    foreach (($_SESSION['flash'] ?? []) as $f) $res['flash'][] = [(string)($f['type'] ?? 'ok'), (string)($f['msg'] ?? '')];
    foreach (($_SESSION['prizes'] ?? []) as $p) $res['flash'][] = ['ok', trim(($p['title'] ?? '') . ' ' . ($p['big'] ?? '') . ' ' . implode(' · ', $p['lines'] ?? []))];
    if (($req['post'] ?? null) !== null || !empty($req['take']) || $res['status'] >= 300) { unset($_SESSION['flash'], $_SESSION['prizes']); }
    if ($html !== '') {
        if (preg_match_all('~class="flash (ok|err)"[^>]*>(.*?)</~s', $html, $fm, PREG_SET_ORDER)) foreach ($fm as $f) $res['flash'][] = [$f[1], trim(html_entity_decode(strip_tags($f[2]), ENT_QUOTES | ENT_HTML5))];
        if (!empty($req['forms'])) $res['forms'] = gvb_parse_forms($html, $req['page'] . (($_SERVER['QUERY_STRING'] ?? '') !== '' ? '?' . $_SERVER['QUERY_STRING'] : ''));
        if (!empty($req['html'])) $res['html'] = $html;
        if (!empty($req['json'])) { $res['json'] = json_decode($html, true); if (is_array($res['json']) && is_string($res['json']['html'] ?? null)) { $res['forms'] = gvb_parse_forms($res['json']['html'], $req['page']); if (empty($req['keepjson'])) unset($res['json']['html']); } }
        if (!empty($req['grep'])) foreach ($req['grep'] as $k => $re) { $res['grep'][$k] = preg_match_all($re, $html, $gm) ? $gm : null; }
    }
    if (!empty($req['uid']) && function_exists('q_one') && isset($GLOBALS['CONFIG'])) {
        try { $res['state'] = gvb_state((int)$req['uid']); } catch (Throwable $e) { $errors[] = ['type' => 'harness', 'msg' => 'state read: ' . $e->getMessage(), 'file' => '', 'line' => 0]; }
    }
    if (!empty($req['fight_next']) && ($res['state']['exp']['enc'] ?? '') === 'creature' && function_exists('gvb_eval_fight')) {   // the board after this move, read fresh: saves the separate look
        try { $res['fight'] = gvb_eval_fight(['bot' => $req['fight_next']]); } catch (Throwable $e) { $res['fight'] = null; }
    }
    if (isset($GLOBALS['GVB_EVAL_RESULT'])) $res['eval'] = $GLOBALS['GVB_EVAL_RESULT'];
    foreach ($GLOBALS['GVB_LOGPOS'] as $lf => $pos) {   // uncaught exceptions and error_log() lines the game wrote during this request
        clearstatcache(true, $lf);
        if (is_file($lf) && filesize($lf) > $pos) {
            $txt = trim((string)file_get_contents($lf, false, null, $pos, 4000));
            if ($txt !== '') $errors[] = ['type' => str_ends_with($lf, 'error-log.txt') ? 'game_error_log' : 'php_error_log', 'msg' => substr(preg_replace('~^\[[^\]]*\]\s*~', '', $txt), 0, 600), 'file' => $req['page'], 'line' => 0];
        }
    }
    $res['errors'] = $errors;
    if (session_status() === PHP_SESSION_ACTIVE) session_write_close();
    fwrite($GLOBALS['GVB_SOCK'], serialize($res)); fclose($GLOBALS['GVB_SOCK']);
    // Speed only: after the game's own shutdown functions (they are registered later than this one, so they run before the one added here) the
    // child ends at once instead of tearing PHP down (about 5 ms a request). Everything the request wrote is committed by then.
    if (!getenv('GVB_SLOW_EXIT') && function_exists('posix_kill')) register_shutdown_function(function (): void { posix_kill(getmypid(), SIGKILL); });
}

/** What the harness records about a gnome after each request: read-only SQL on the game's own connection. */
function gvb_state(int $uid): array
{
    $u = q_one('SELECT * FROM users WHERE id = ?', [$uid]);
    if (!$u) return [];
    $s = [];
    foreach (['id', 'coins', 'energy', 'xp', 'level', 'game_day', 'game_minute', 'region_id', 'home_village_id', 'onboarded', 'hp', 'calling', 'location_id', 'at_location_id', 'village_id', 'tour_step', 'carry_minutes', 'stat_points'] as $k) if (array_key_exists($k, $u)) $s[$k] = is_numeric($u[$k]) ? (int)$u[$k] : $u[$k];
    $s['items'] = (int)q_val('SELECT COALESCE(SUM(qty),0) FROM user_items WHERE user_id = ?', [$uid]);
    try { require_once APP_ROOT . '/includes/health.php'; if (hp_on()) { [$hp, $hpm] = hp_display($u); $s['hp'] = (int)$hp; $s['hp_max'] = (int)$hpm; } } catch (Throwable $e) {}
    $loc = !empty($u['location_id']) ? q_one('SELECT kind, name, region_id FROM locations WHERE id = ?', [(int)$u['location_id']]) : null;
    $s['loc_kind'] = (string)($loc['kind'] ?? ''); $s['loc_name'] = (string)($loc['name'] ?? ''); $s['loc_region'] = (int)($loc['region_id'] ?? 0);
    $exp = q_one("SELECT id, kind, step, steps_total, hp, max_hp, encounter, to_id, route_id, depth FROM expeditions WHERE user_id = ? AND status = 'active' ORDER BY id DESC LIMIT 1", [$uid]);
    if ($exp) {
        $enc = $exp['encounter'] ? json_decode((string)$exp['encounter'], true) : null;
        $s['exp'] = ['id' => (int)$exp['id'], 'kind' => (string)($exp['kind'] ?? 'walk'), 'step' => (int)$exp['step'], 'total' => (int)$exp['steps_total'], 'hp' => (int)$exp['hp'], 'max_hp' => (int)$exp['max_hp'], 'to' => (int)$exp['to_id'], 'route' => (int)$exp['route_id'], 'depth' => (int)$exp['depth'],
            'enc' => is_array($enc) ? (string)($enc['type'] ?? '') : '', 'pf' => is_array($enc) && !empty($enc['pf']) ? 1 : 0, 'won' => is_array($enc) && !empty($enc['won']) ? 1 : 0, 'lost' => is_array($enc) && !empty($enc['lost']) ? 1 : 0, 'enc_n' => 0];
        // how many answers the thing in front of the gnome offers (the page lists them as buttons option=0..n-1)
        try {
            $t = $s['exp']['enc'];
            if ($t === 'meet') $s['exp']['enc_n'] = 2;
            elseif ($t === 'problem') $s['exp']['enc_n'] = count(json_decode((string)q_val('SELECT options FROM problems WHERE id = ?', [(int)($enc['id'] ?? 0)]), true) ?: []);
            elseif ($t === 'choice' && (function_exists('road_event_get') || (is_file(APP_ROOT . '/includes/road_life.php') && (require_once APP_ROOT . '/includes/road_life.php')))) { $ev = road_event_get((array)$enc); $s['exp']['enc_n'] = is_array($ev) ? count($ev['opts'] ?? []) : 0; }
        } catch (Throwable $e) {}
        try { $wr = q_one('SELECT x, y, state FROM walk_scene WHERE exp_id = ? AND user_id = ?', [(int)$exp['id'], $uid]); if ($wr) $s['exp']['sc'] = crc32($wr['x'] . ',' . $wr['y'] . ',' . $wr['state']); } catch (Throwable $e) {}   // a change mark of the map scene (position, tokens): a move that changed nothing leaves it as it was
        // the trail walk's own state (what the page draws from): the stretch, whether it waits for "continue", whether a toll question is open
        if ($s['exp']['kind'] === 'walk') {
            try {
                $ws = q_one('SELECT state, map_key FROM walk_scene WHERE exp_id = ? AND user_id = ?', [(int)$exp['id'], $uid]);
                $wst = $ws ? json_decode((string)$ws['state'], true) : null;
                if (is_array($wst) && isset($wst['phase'])) {
                    $s['exp']['ph'] = (string)$wst['phase']; $s['exp']['sec'] = (int)($wst['sec'] ?? 0); $s['exp']['S'] = (int)($wst['S'] ?? 0);
                    if (is_file(APP_ROOT . '/includes/road_kinds.php')) { require_once APP_ROOT . '/includes/road_kinds.php'; if (function_exists('rk_toll_open')) $s['exp']['toll'] = rk_toll_open((int)substr((string)$ws['map_key'], 6), $wst) ? 1 : 0; }
                }
            } catch (Throwable $e) {}
        }
    } else $s['exp'] = null;
    if ($s['exp']) { try { require_once APP_ROOT . '/includes/gathering.php'; $s['tools'] = array_values(array_filter(array_keys(GATHER_TOOL_NOUN), fn($t) => tool_tier($uid, (string)$t) >= 1)); } catch (Throwable $e) {} }   // the gathering tools the gnome carries (read only)
    $s['found'] = (int)($_SESSION['explore_found'] ?? 0);                      // a place the wander just found (the page shows a "go there" button)
    $s['back'] = (int)(($_SESSION['explore_back']['place'] ?? 0));             // standing at a place reached off the path (the page shows "back to the road")
    try { if (function_exists('max_energy')) $s['emax'] = (int)max_energy($u); } catch (Throwable $e) {}
    try { $s['palspots'] = array_map('intval', q('SELECT loc_id FROM ppal_spawns WHERE user_id = ?', [(int)$u['id']])->fetchAll(PDO::FETCH_COLUMN)); } catch (Throwable $e) {}   // where released Puzzle Pals wait (read only)
    foreach (['nap_day', 'nap_count'] as $k) if (array_key_exists($k, $u)) $s[$k] = (int)$u[$k];
    foreach (['stamps' => 'SELECT COUNT(*) FROM stop_stamps WHERE user_id = ?', 'mended' => "SELECT COUNT(*) FROM stop_prog WHERE user_id = ? AND k = 'job:stage' AND n >= 3", 'pages' => 'SELECT COUNT(*) FROM user_encyclopedia WHERE user_id = ?'] as $k => $sql) {
        try { $s[$k] = (int)q_val($sql, [$uid]); } catch (Throwable $e) { $s[$k] = -1; }
    }
    return $s;
}
