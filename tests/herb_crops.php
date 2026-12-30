<?php
// The six tea crops of 2.8 are cut (the rework's crop list): none in the data, none in a new world, and the boot steps do not bring them back.
// php tests/herb_crops.php GAME_DIR   (an installed game, player "sprout"; walk.sh installs one; ci_suites.sh does that first).
$_SERVER['SCRIPT_NAME'] = '/index.php';
require $argv[1] . '/includes/bootstrap.php';
require_once APP_ROOT . '/includes/catalog.php';
require_once APP_ROOT . '/includes/tea.php';
require_once APP_ROOT . '/includes/garden_world.php';
$fails = 0;
set_exception_handler(function (Throwable $e) { echo '  EXCEPTION ' . get_class($e) . ': ' . $e->getMessage() . ' @ ' . basename($e->getFile()) . ':' . $e->getLine() . "\n"; exit(1); });
function ok(string $what, bool $cond, string $extra = ''): void { global $fails; echo ($cond ? '  ok   ' : '  FAIL ') . $what . ($cond ? '' : "  $extra") . "\n"; if (!$cond) $fails++; }
$gone = ['lemon-balm', 'peppermint', 'lemon-verbena', 'garden-sage', 'tulsi', 'star-anise'];

echo "== the six tea crops were cut with the rework's crop list\n";
ok('TEA_CROPS is empty', TEA_CROPS === []);
ok('no row of crops.txt names one', !array_intersect($gone, array_column(catalog_lines('crops.txt'), 0)));
ok('no crop slug is used twice in crops.txt', count(array_unique(array_column(catalog_lines('crops.txt'), 0))) === count(catalog_lines('crops.txt')));
ok('a new world has no plant, seed or produce of them', !array_filter($gone, fn($s) => q_val('SELECT 1 FROM plants WHERE slug = ?', [$s]) || item_id_by_slug($s . '-seed')));
$n = [(int)q_val('SELECT COUNT(*) FROM plants'), (int)q_val('SELECT COUNT(*) FROM items'), (int)q_val('SELECT COUNT(*) FROM shop_stock')];
ok('the boot step adds nothing', tea_crops_ensure() === 0 && $n === [(int)q_val('SELECT COUNT(*) FROM plants'), (int)q_val('SELECT COUNT(*) FROM items'), (int)q_val('SELECT COUNT(*) FROM shop_stock')]);

echo "== a version change runs the boot steps cleanly\n";
$boot = fn() => trim((string)shell_exec(escapeshellarg(PHP_BINARY) . ' -d display_errors=1 -r ' . escapeshellarg('$_SERVER["SCRIPT_NAME"]="/index.php"; require ' . var_export($argv[1] . '/includes/bootstrap.php', true) . '; echo "booted";') . ' 2>&1'));
set_setting('db_version', '2.7.0'); q("DELETE FROM settings WHERE name = 'boot_retry_after'"); setting('__reload__');
$out = $boot(); setting('__reload__');
ok('an older db_version: the boot chain ran clean', $out === 'booted', $out);
ok('... db_version moved to ' . APP_VERSION, q_val("SELECT value FROM settings WHERE name = 'db_version'") === APP_VERSION);
ok('... and none of the six came back', !array_filter($gone, fn($s) => q_val('SELECT 1 FROM plants WHERE slug = ?', [$s])));

echo $fails ? "$fails FAILED\n" : "ok\n";
exit($fails ? 1 : 0);
