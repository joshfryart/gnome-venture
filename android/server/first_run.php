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
require_once $root . '/includes/mentors120.php';
$uid = db_insert('users', [   // the same row register.php makes
    'username' => 'player', 'email' => 'player@app.invalid', 'password_hash' => password_hash(bin2hex(random_bytes(24)), PASSWORD_DEFAULT),
    'role' => 'player', 'coins' => (int)setting('starting_coins'), 'energy' => (int)setting('max_energy'),
    'created_at' => now(), 'onboarded' => 0, 'agreed_at' => now(), 'email_nudges' => 0,
]);
set_setting('registration_open', '0');
set_setting('app_player_id', (string)$uid);
echo "set up, player $uid\n";
