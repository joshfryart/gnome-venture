<?php
declare(strict_types=1);
/**
 * Rework: cuts data/region_spread.json down to the five kept regions, once, and freezes the road skeleton the region pictures are painted on.
 *   php tools/map_v2/spread5.php FULL.sqlite     FULL.sqlite = a fresh save that still has all 14 regions (world5_prune() not run)
 * Adds to _meta: 'stops' [code => [id => [slug, type, x, y, side]]] (towns, stops, exits of kept places) and
 * 'lost' [code => [[last kept stop id, [[x, y] ...] = the painted road beyond it, edge side or '']]] (the roads into closed regions).
 */
if (PHP_SAPI !== 'cli' || !is_file($argv[1] ?? '')) { fwrite(STDERR, "usage: php tools/map_v2/spread5.php FULL.sqlite\n"); exit(2); }
$game = dirname(__DIR__, 2) . '/game';
define('APP_ROOT', $game);
define('APP_VERSION', '0');
foreach (['db', 'functions', 'pixel_art'] as $f) require_once "$game/includes/$f.php";
$GLOBALS['CONFIG'] = ['db' => ['driver' => 'sqlite', 'path' => realpath($argv[1])], 'base_url' => ''];
foreach (['world_v2', 'maps', 'region_layout', 'map_v2'] as $f) require_once "$game/includes/$f.php";
$out = "$game/includes/data/region_spread.json";
$all = json_decode((string)file_get_contents($out), true);
$codeOf = q('SELECT l.id, r.code FROM locations l LEFT JOIN regions r ON r.id = l.region_id')->fetchAll(PDO::FETCH_KEY_PAIR);
$kept = fn(int $id): bool => isset(R5_FLOOR[(string)($codeOf[$id] ?? '')]);
$new = ['_meta' => ['v' => 2, 'stops' => [], 'slugs' => [], 'lost' => []]];
foreach (R5 as $code) {
    $L = region_layout($code, false) ?? exit("no layout for $code\n");
    $S = $L['slots'];
    foreach ($S as $id => $s) if ($s['type'] !== 'off' && $kept($id)) $new['_meta']['stops'][$code][$id] = [$s['loc']['slug'], $s['type'], $s['x'], $s['y'], $s['side']];
    foreach ($L['roads'] as $rd) {
        $last = 0;
        foreach ($rd['nodes'] as $n) { if (!$kept($n)) break; $last = $n; }
        $beyond = array_slice($rd['nodes'], (int)array_search($last, $rd['nodes'], true) + 1);
        if ($beyond) $new['_meta']['lost'][$code][] = [$last, array_map(fn(int $n) => [$S[$n]['x'], $S[$n]['y']], $beyond), $S[end($beyond)]['side']];
    }
    foreach ($all[$code] as $id => $p) if ($kept((int)$id)) { $new[$code][$id] = $p; $new['_meta']['slugs'][$code][$id] = $S[$id]['loc']['slug']; }
    printf("%-4s %d stops, %d of %d places, %d lost roads\n", $code, count($new['_meta']['stops'][$code]), count($new[$code]), count($all[$code]), count($new['_meta']['lost'][$code] ?? []));
}
$json = preg_replace('/,"(?=[A-Z]{2,3}":)/', ",\n\"", (string)json_encode($new, JSON_UNESCAPED_SLASHES));   // one region per line
file_put_contents($out, $json . "\n");
echo "wrote $out\n";
