<?php
// Every Almanac key the game hands out opens a page, every page can be opened, and everything a gnome of the five regions can grow, meet, find, make or visit has one.
//   gvtest <checkout> lint5_pages.php
declare(strict_types=1);
require __DIR__ . '/rw_app.php';
$uid = rw_app();
require_once APP_ROOT . '/includes/almanac.php';
foreach (glob(APP_ROOT . '/includes/almanac_*.php') as $f) if (!str_contains($f, '3001')) require_once $f;
rw_load_modules();
require_once APP_ROOT . '/includes/trail_sights.php';
trail_sights_ensure_almanac(); trail_sights_ensure_pages();   // book.php makes these on its first visit
almanac5_boot();
$col = static fn(string $sql): array => array_map('strval', q($sql)->fetchAll(PDO::FETCH_COLUMN));
$pages = q('SELECT unlock_key, COUNT(*) FROM encyclopedia_entries GROUP BY unlock_key')->fetchAll(PDO::FETCH_KEY_PAIR);

echo "== what there is has a page\n";
$own = [];
foreach ([
    'crops and flowers' => "SELECT 'plant:' || slug FROM plants",
    'live creatures' => "SELECT 'creature:' || slug FROM creatures WHERE active = 1",
    'things to gather' => "SELECT DISTINCT 'gather:' || i.slug FROM gatherables g JOIN items i ON i.id = g.item_id WHERE g.active = 1",
    'recipes' => "SELECT 'recipe:' || slug FROM recipes",
    'regions' => "SELECT 'region:' || lower(code) FROM regions",
    'villages' => "SELECT 'village:' || slug FROM locations WHERE kind = 'village'",
    'landmarks' => "SELECT 'landmark:' || l.slug FROM landmarks m JOIN locations l ON l.id = m.location_id",
] as $what => $sql) {
    $k = $col($sql); $own += array_flip($k);
    $no = array_filter($k, static fn($x) => !isset($pages[$x]));
    ok(count($k) . " $what", $k && !$no, implode(' ', array_slice($no, 0, 20)));
}
foreach (['hub', ...array_map('strtolower', R5)] as $c) $own['lore:' . $c] = 1;   // the town archive
foreach ($col("SELECT 'creature:' || slug FROM creatures WHERE slug LIKE 'boss-lm-%'") as $k) $own[$k] = 1;   // a lair keeper sleeps until its cave wakes it
$bad = array_filter(array_keys($pages), static fn($k) => !isset($own[$k]) && !preg_match('/^(sight|sightpage):/', (string)$k));
ok(count($pages) . ' pages, and nothing in the book that cannot be opened', !$bad, implode(' ', array_slice($bad, 0, 20)));
ok('one page a key', max($pages) === 1 || max($pages) === '1', json_encode(array_filter($pages, static fn($n) => $n > 1)));
$dull = $col("SELECT unlock_key FROM encyclopedia_entries WHERE TRIM(COALESCE(title, '')) = '' OR TRIM(COALESCE(body, '')) = ''");
ok('each has a title and a text', !$dull, implode(' ', array_slice($dull, 0, 20)));

echo "== the keys in the sight files\n";
$want = [];
$slugs = [];
foreach (glob(APP_ROOT . '/includes/data/trail_sight*.txt') as $f) {
    $live = implode("\n", array_filter(file($f, FILE_IGNORE_NEW_LINES), static fn($l) => ltrim($l) !== '' && ltrim($l)[0] !== '#'));
    if (preg_match_all('/(?<![a-z])page=([a-z0-9-]+)/', $live, $m)) foreach ($m[1] as $x) $want['sightpage:' . $x] = basename($f);
    if (preg_match_all('/(?<![a-z])unlock=([a-z0-9:-]+)/', $live, $m)) foreach ($m[1] as $x) $want[$x] = basename($f);
}
foreach (['spring', 'summer', 'autumn', 'winter'] as $s) $want[ 'sightpage:' . SIGHTS5_CHART . '-' . $s] = 'the star chart';
$no = array_filter(array_keys($want), static fn($k) => !isset($pages[$k]));
ok(count($want) . ' keys named by a sight', count($want) > 20 && !$no, implode(' ', array_map(static fn($k) => "$k ($want[$k])", $no)));
$no = array_filter(array_keys($pages), static fn($k) => str_starts_with((string)$k, 'sightpage:') && !isset($want[$k]));
ok('every extra sight page is given by a sight', !$no, implode(' ', $no));

echo "== the keys in the code\n";
// Help pages that live in How to play now (almanac_howto5.php), and families that lost their pages with the old book: opening one does nothing, on purpose.
$gone = ['start', 'pantry', 'pots', 'critter', 'pmentor', 'soil', 'item', 'wearables', 'roadkinds', 'pfight', 'seedladder', 'calling', 'vquest', 'trek', 'npc'];
$fam = array_fill_keys([...array_map(static fn($k) => explode(':', (string)$k)[0], array_keys($pages))], true);
$bad = []; $n = 0;
foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator(APP_ROOT, FilesystemIterator::SKIP_DOTS)) as $f) {
    if ($f->getExtension() !== 'php') continue;
    if (!preg_match_all('/(?<!function )unlock_entries\(((?:[^()]|\((?:[^()]|\([^()]*\))*\))*)\)/', (string)file_get_contents($f->getPathname()), $m)) continue;
    foreach ($m[1] as $arg) {
        $n++;
        preg_match_all("/'([a-z]+)(:[a-z0-9:-]*)?'/", (string)preg_replace("/\\[[^\\]]*\\]|=== '[a-z]+'|q_val\\(.*/", '', explode(',', $arg, 2)[1] ?? ''), $lit, PREG_SET_ORDER);
        foreach ($lit as $l) {
            $whole = $l[1] . ($l[2] ?? '');
            if (in_array($l[1], $gone, true)) continue;
            if (!isset($fam[$l[1]]) || (preg_match('/:./', $whole) && !str_ends_with($whole, '-') && !isset($pages[$whole]))) $bad[] = $whole . ' in ' . $f->getFilename();
        }
    }
}
ok("$n calls that open a page, each of a kind the book has", $n > 50 && !$bad, implode(', ', array_unique($bad)));
$bad = array_filter($gone, static fn($g) => isset($fam[$g]));
ok('the kinds listed here as gone are gone', !$bad, implode(' ', $bad));

echo "== the goals\n";
$bad = [];
foreach ($col('SELECT unlock_key FROM almanac_milestones WHERE active = 1') as $k) { [$now, $goal] = almanac5_step_progress($uid, $k); if ($goal < 1 || $now > $goal) $bad[] = "$k $now/$goal"; }
ok('every goal step can be counted', !$bad, implode(' ', $bad));
rw_app_end();
