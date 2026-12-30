<?php
// Backup and restore of the app's save. The app zips and unzips; this script handles the database.
// Usage: php save_tool.php snapshot <game folder> <new file>   a complete copy of the running save's database
//        php save_tool.php check    <game folder> <file>       is this a sound save that this app can open?
//        php save_tool.php open     <game folder>              runs the game's own upgrade steps on the save in place
// Prints one line of JSON.
declare(strict_types=1);
set_time_limit(0);

function out(array $a): void { echo json_encode($a, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE), "\n"; }

function who(PDO $db, string $root): array
{
    $app = preg_match("/define\('APP_VERSION', '([0-9.]+)'\)/", (string)file_get_contents($root . '/includes/bootstrap.php'), $m) ? $m[1] : '0';
    $s = $db->query("SELECT name, value FROM settings WHERE name IN ('db_version', 'app_player_id')")->fetchAll(PDO::FETCH_KEY_PAIR);
    $u = $db->query('SELECT * FROM users WHERE ' . (isset($s['app_player_id']) ? 'id = ' . (int)$s['app_player_id'] : "username = 'player'"))->fetch(PDO::FETCH_ASSOC);
    if (!$u) throw new RuntimeException('There is no player in that save.');
    return ['ok' => true, 'version' => (string)($s['db_version'] ?? '0'), 'app' => $app, 'name' => (string)(($u['gnome_name'] ?? '') ?: $u['username']), 'level' => (int)$u['level'], 'coins' => (int)$u['coins']];
}

[, $what, $gvRoot, $gvFile] = $argv + ['', '', '', ''];
try {
    if ($what === 'open') {
        chdir($gvRoot);
        $_SERVER['REQUEST_METHOD'] = 'GET'; $_SERVER['HTTP_HOST'] = '127.0.0.1'; $_SERVER['REMOTE_ADDR'] = '127.0.0.1'; $_SERVER['SCRIPT_NAME'] = $_SERVER['PHP_SELF'] = $_SERVER['REQUEST_URI'] = '/index.php';
        ob_start();
        require $gvRoot . '/includes/bootstrap.php';
        ob_end_clean();
        if (setting('db_version') !== APP_VERSION) throw new RuntimeException('The upgrade to ' . APP_VERSION . ' did not finish (' . setting('boot_failed_steps') . ').');
        $r = who(db(), $gvRoot);
        db()->exec('PRAGMA wal_checkpoint(TRUNCATE)');
        out($r);
        exit(0);
    }
    $src = $what === 'snapshot' ? $gvRoot . '/data/game.sqlite' : $gvFile;
    if (!is_file($src) || file_get_contents($src, false, null, 0, 15) !== 'SQLite format 3') throw new RuntimeException('That is not a save of the game.');
    $db = new PDO('sqlite:' . $src, null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_TIMEOUT => 30]);
    if ($what === 'snapshot') {
        @unlink($gvFile);
        $db->exec('VACUUM INTO ' . $db->quote($gvFile));   // one tidy file, also while the game runs
        $db = new PDO('sqlite:' . $gvFile, null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
    }
    if ($db->query('PRAGMA integrity_check')->fetchColumn() !== 'ok') throw new RuntimeException('That save is damaged.');
    if ($db->query("SELECT COUNT(*) FROM sqlite_master WHERE type IN ('trigger', 'view')")->fetchColumn()) throw new RuntimeException('That save holds things the game never makes.');
    if (is_file($gvRoot . '/includes/world5.php') && $db->query("SELECT value FROM settings WHERE name = 'world5_done'")->fetchColumn() !== '1') throw new RuntimeException('That garden is from the Gnome Venture app. This app has a world of its own.');
    $r = who($db, $gvRoot);
    if (version_compare($r['version'], $r['app'], '>')) throw new RuntimeException('That save is from version ' . $r['version'] . ', newer than this app (' . $r['app'] . '). Update the app first.');
    out($r);
} catch (Throwable $e) {
    while (ob_get_level()) ob_end_clean();
    out(['ok' => false, 'error' => $e instanceof PDOException ? 'That save could not be read.' : $e->getMessage()]);
    exit(1);
}
