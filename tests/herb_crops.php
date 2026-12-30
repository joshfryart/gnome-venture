<?php
// The six tea crops of 2.7 (lemon balm, peppermint, lemon verbena, garden sage, tulsi, star anise) are cut with the rework: nothing may name them, and no
// boot step may bring them back. Also pins the true trigger of the boot steps (the version bump).
// php tests/herb_crops.php GAME_DIR   (an installed game, player "sprout"; walk.sh installs one; ci_suites.sh does that first).
$_SERVER['SCRIPT_NAME'] = '/index.php';
require $argv[1] . '/includes/bootstrap.php';
require_once APP_ROOT . '/includes/catalog.php';
require_once APP_ROOT . '/includes/tea.php';
require_once APP_ROOT . '/includes/garden_world.php';
$fails = 0;
set_exception_handler(function (Throwable $e) { echo '  EXCEPTION ' . get_class($e) . ': ' . $e->getMessage() . ' @ ' . basename($e->getFile()) . ':' . $e->getLine() . "\n"; exit(1); });
function ok(string $what, bool $cond, string $extra = ''): void { global $fails; echo ($cond ? '  ok   ' : '  FAIL ') . $what . ($cond ? '' : "  $extra") . "\n"; if (!$cond) $fails++; }
$C = ['lemon-balm', 'peppermint', 'lemon-verbena', 'garden-sage', 'tulsi', 'star-anise'];   // what TEA_CROPS held before the cut to five regions
$gone = fn(string $s): bool => !q_val('SELECT 1 FROM plants WHERE slug = ?', [$s]) && !item_id_by_slug($s) && !item_id_by_slug($s . '-seed') && !q_val('SELECT 1 FROM encyclopedia_entries WHERE unlock_key = ?', ['plant:' . $s]);

echo "== data: the six are cut, everywhere\n";
ok('TEA_CROPS is empty', TEA_CROPS === []);
$bad = [];
foreach (['crops.txt', 'crop_seasons.txt'] as $f) foreach (array_column(catalog_lines($f), 0) as $s) if (in_array($s, $C, true)) $bad[] = "$s: $f";
foreach (catalog_lines('region_crops.txt') as $r) foreach (explode(',', (string)($r[2] ?? '')) as $s) if (in_array(trim($s), $C, true)) $bad[] = "$s: region_crops.txt $r[0]";
foreach ($C as $s) if (in_array($s, COMMON_CROPS, true)) $bad[] = "$s: COMMON_CROPS";
ok('no crops.txt, crop_seasons.txt, region_crops.txt or COMMON_CROPS row names one', !$bad, implode('; ', $bad));
ok('no crop slug is used twice in crops.txt', count(array_unique(array_column(catalog_lines('crops.txt'), 0))) === count(catalog_lines('crops.txt')));
$bad = array_values(array_filter($C, $gone)) === $C ? [] : array_values(array_filter($C, fn($s) => !$gone($s)));
ok('a new world has no plant, item, seed or Almanac page of them', !$bad, implode(', ', $bad));
$ING = tea_ingredients();
ok('the tea kettle asks for none of them', !array_intersect($C, array_keys($ING)), implode(', ', array_intersect($C, array_keys($ING))));
$bad = []; foreach ($ING as $k => $x) foreach ($x['items'] ?? [] as [$is]) if (!item_id_by_slug((string)preg_replace('/^dried-/', '', (string)$is))) $bad[] = "$k: $is";
ok('every tea ingredient the kettle knows (' . count($ING) . ') is an item of this world (a dried flower counts by its flower: its own item is made when it dries)', $ING && !$bad, implode('; ', array_slice($bad, 0, 8)));
$count = fn() => array_map(fn($t) => (int)q_val("SELECT COUNT(*) FROM $t"), ['plants', 'items', 'shops', 'locations', 'encyclopedia_entries', 'shop_stock']);
$before = $count();
ok('tea_crops_ensure has nothing to add and adds nothing', tea_crops_ensure() === 0 && $count() === $before);

echo "== the trigger: a version change runs the boot steps; nothing else does\n";
$boot = fn() => trim((string)shell_exec(escapeshellarg(PHP_BINARY) . ' -d display_errors=1 -r ' . escapeshellarg('$_SERVER["SCRIPT_NAME"]="/index.php"; require ' . var_export($argv[1] . '/includes/bootstrap.php', true) . '; echo "booted";') . ' 2>&1'));
// the marker is what one boot step puts back (rope_stock_ensure): rope on the shelf of Twigg's
$rope = fn(): int => (int)q_val("SELECT COUNT(*) FROM shop_stock st JOIN items i ON i.id = st.item_id JOIN shops s ON s.id = st.shop_id WHERE i.slug = 'rope' AND s.slug = 'twigg-s-seed-emporium'");
set_setting('db_version', APP_VERSION); q("DELETE FROM settings WHERE name = 'boot_retry_after'");
$r0 = $rope(); q("DELETE FROM shop_stock WHERE item_id = (SELECT id FROM items WHERE slug = 'rope')");
ok('same version: a page load runs no boot step', $r0 === 1 && $boot() === 'booted' && $rope() === 0, "rope rows before: $r0");
set_setting('db_version', '2.7.0'); setting('__reload__');
$out = $boot();
setting('__reload__');
ok('an older db_version: the boot chain ran clean (' . $out . ')', $out === 'booted', $out);
ok('... it ran the steps (rope is back on the shelf)', $rope() === 1);
$back = array_values(array_filter($C, fn($s) => !$gone($s)));
ok('... and brought none of the six back', !$back, implode(', ', $back));
ok('... and db_version moved to ' . APP_VERSION, q_val("SELECT value FROM settings WHERE name = 'db_version'") === APP_VERSION);

echo $fails ? "$fails FAILED\n" : "ok\n";
exit($fails ? 1 : 0);
