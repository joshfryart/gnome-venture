<?php
// Makes a new save on the phone, once: runs the game's own installer with SQLite, then adds the one player.
// Usage: php first_run.php <game folder>
declare(strict_types=1);
$root = $argv[1];
chdir($root);
if (is_file($root . '/config.php')) { echo "already set up\n"; exit(0); }
@unlink($root . '/data/game.sqlite'); @unlink($root . '/data/game.sqlite-wal'); @unlink($root . '/data/game.sqlite-shm');   // a first start that was cut off

$pass = bin2hex(random_bytes(24));   // nobody needs it: the app signs the player in
$_SERVER['REQUEST_METHOD'] = 'POST'; $_SERVER['HTTP_HOST'] = '127.0.0.1'; $_SERVER['REMOTE_ADDR'] = '127.0.0.1';
$_SERVER['SCRIPT_NAME'] = $_SERVER['PHP_SELF'] = $_SERVER['REQUEST_URI'] = '/install.php';
session_name('garden_sess');
session_id(bin2hex(random_bytes(16)));
ini_set('session.use_strict_mode', '0');
session_start();
putenv('GV_INSTALL_SETTINGS=rework_on=1');   // rw_on() is already true while the installer fills the world
$_SESSION['csrf'] = $csrf = bin2hex(random_bytes(32));
$_POST = ['csrf' => $csrf, 'driver' => 'sqlite', 'site_name' => 'Gnome Venture', 'base_url' => '',
    'admin_user' => 'keeper', 'admin_email' => 'keeper@app.invalid', 'admin_pass' => $pass, 'admin_pass2' => $pass];
ob_start();
(static function () use ($root): void { require $root . '/install.php'; })();
$html = (string)ob_get_clean();
if (!is_file($root . '/config.php')) {
    fwrite(STDERR, "SETUP FAILED\n" . trim(strip_tags($html)) . "\n");
    exit(1);
}
// The app takes config.php as "there is a save": keep it away until the world and the player are complete, so a start that is cut off here begins again.
$config = (string)realpath($root . '/config.php');
rename($config, $config . '.new');
$fail = static function (string $why): never { fwrite(STDERR, "SETUP FAILED\n" . $why . "\n"); exit(1); };
set_exception_handler(static fn(Throwable $e) => $fail($e->getMessage() . ' in ' . $e->getFile() . ':' . $e->getLine()));

$_SESSION = [];
foreach (['inventory', 'game_clock', 'upgrade100', 'social', 'market100', 'progression', 'rewards', 'world_v2', 'creatures_v2', 'mentors120'] as $f) require_once $root . '/includes/' . $f . '.php';
rw_load_modules();

// The order counts. 1: the app's settings. 2-4: all fourteen regions as on the website, then cut to five. 5: the creatures of the five. 6-7: the player, last.
foreach (rw_app_settings() as $k => $v) set_setting($k, (string)$v);
set_setting('gclock_started', hollow_season_epoch() . ' 00:00:00');   // the game clock runs from day 1: a later version must not move the gnome to "today"
setting('__reload__');
world_v2_boot();
creatures_v2_boot();
foreach (['world_v2_done', 'creatures_v2_done'] as $k) if (setting($k) !== '1') $fail($k . ' is not set');   // both give up quietly when they cannot work
world5_prune();
if (setting('world5_done') !== '1') $fail('world5_done is not set');
rw_hook('roster', null);
require_once $root . '/includes/almanac.php';
almanac5_boot();   // the Mending Book's goals and pages, before anyone earns or reads one
setting('__reload__');

$uid = db_insert('users', [   // the same row register.php makes
    'username' => 'player', 'email' => 'player@app.invalid', 'password_hash' => password_hash(bin2hex(random_bytes(24)), PASSWORD_DEFAULT),
    'role' => 'player', 'coins' => (int)setting('starting_coins'), 'energy' => (int)setting('max_energy'),
    'created_at' => now(), 'onboarded' => 0, 'agreed_at' => now(), 'email_nudges' => 0,
]);
set_setting('registration_open', '0');
set_setting('app_player_id', (string)$uid);
rename($config . '.new', $config);
echo "set up, player $uid\n";
