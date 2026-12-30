<?php
// A fresh save as the Android app makes it, for the rework's PHP suites: no server, no login, about 2 seconds.
//   require __DIR__ . '/rw_app.php';
//   $uid = rw_app();          // copies game/ to a temp folder, runs android/server/first_run.php, loads bootstrap.php, welcomes the gnome (Poppyburrow, tour off)
//   ok('text', $true_or_false, 'extra');      ...      rw_app_end();
// $uid is also the signed-in gnome; rw_app_user() reads the users row again (after code changed it). rw_app(false) leaves the gnome unmade (onboarded 0).
// Before bootstrap.php is loaded the save can be changed: rw_app(true, function (string $game) { ... }).
declare(strict_types=1);
error_reporting(-1);
ini_set('display_errors', '1');
session_save_path(sys_get_temp_dir()); session_start();
register_shutdown_function(static function (): void { if (session_status() === PHP_SESSION_ACTIVE) session_destroy(); });   // now, while nothing is printed: bootstrap.php wants one
$GLOBALS['rw_fails'] = 0;

function ok(string $what, bool $cond, string $extra = ''): void
{
    echo ($cond ? 'ok   ' : 'FAIL ') . $what . ($cond || $extra === '' ? '' : "  ($extra)") . "\n";
    if (!$cond) $GLOBALS['rw_fails']++;
}

/** Copy the game to a temp folder and make a save in it. Returns the game folder; it is removed when the test ends. */
function rw_app_make(): string
{
    $repo = dirname(__DIR__);
    $dir = sys_get_temp_dir() . '/rwapp-' . getmypid() . '-' . bin2hex(random_bytes(3));
    mkdir($dir . '/game', 0777, true);
    register_shutdown_function(static fn() => exec('rm -rf ' . escapeshellarg($dir)));
    exec('tar -C ' . escapeshellarg($repo . '/game') . ' --exclude=./data --exclude=./uploads --exclude=./config.php --exclude=./assets/img -cf - . | tar -C ' . escapeshellarg($dir . '/game') . ' -xf -');
    mkdir($dir . '/game/data'); mkdir($dir . '/game/uploads');
    // pictures: this checkout's own, those beside a gvtest world, or the main checkout's when this is a git worktree without them
    $main = dirname(trim((string)shell_exec('git -C ' . escapeshellarg($repo) . ' rev-parse --path-format=absolute --git-common-dir 2>/dev/null')));
    foreach ([$repo, dirname($repo), $main] as $p) {
        if (is_file($p . '/game/assets/img/ph/tomato.png')) {   // a worktree that only holds its own new pictures does not count
            symlink($p . '/game/assets/img', $dir . '/game/assets/img'); break; }
    }
    exec(escapeshellarg(PHP_BINARY) . ' -d display_errors=1 -d error_reporting=-1 ' . escapeshellarg($repo . '/android/server/first_run.php') . ' ' . escapeshellarg($dir . '/game') . ' 2>&1', $out, $rc);
    $GLOBALS['rw_first_run'] = implode("\n", $out);
    if ($rc !== 0) { echo "FAIL first_run.php\n" . $GLOBALS['rw_first_run'] . "\n"; exit(1); }
    return $dir . '/game';
}

function rw_app(bool $welcome = true, ?callable $before = null): int
{
    $game = rw_app_make();
    if ($before) $before($game);
    $_SERVER['SCRIPT_NAME'] = '/index.php'; $_SERVER['REMOTE_ADDR'] = '127.0.0.1';
    global $CONFIG, $CURRENT_USER;   // bootstrap.php sets them as globals
    require $game . '/includes/bootstrap.php';
    while (ob_get_level()) ob_end_clean();   // the page output filter (ico_start) is not wanted here
    ini_set('display_errors', '1');
    set_exception_handler(static function (Throwable $e): never { echo 'FAIL ' . get_class($e) . ': ' . $e->getMessage() . ' in ' . $e->getFile() . ':' . $e->getLine() . "\n"; exit(1); });
    $_SESSION = [];
    $uid = (int)setting('app_player_id');
    if ($welcome) {
        require_once APP_ROOT . '/includes/onboard.php';
        $home = q_one("SELECT id, region_id FROM locations WHERE slug = 'v-na-1-1'");
        onboard_create($uid, 'Moss Tester', (string)array_key_first(HAT_COLORS), (string)array_key_first(BEARD_COLORS), (int)$home['region_id'], (int)$home['id'], 'Test Garden', 0);
    }
    rw_app_user($uid);
    return $uid;
}

/** The users row as it is now, also made the signed-in gnome. */
function rw_app_user(?int $uid = null): array
{
    return $GLOBALS['CURRENT_USER'] = q_one('SELECT * FROM users WHERE id = ?', [$uid ?? (int)$GLOBALS['CURRENT_USER']['id']]);
}

/** Last line of a suite. The game's own error log counts as a failure too. */
function rw_app_end(): never
{
    $log = @file_get_contents(APP_ROOT . '/data/error-log.txt');
    ok('the game\'s error log is empty', !$log, substr((string)$log, 0, 600));
    echo $GLOBALS['rw_fails'] ? $GLOBALS['rw_fails'] . " FAILED\n" : "all passed\n";
    exit($GLOBALS['rw_fails'] ? 1 : 0);
}
