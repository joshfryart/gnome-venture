<?php
// The folk of the places to mend: no first name twice in a region, none like a lead, somebody of Mossbottom or of the region's market; and the data files know them by the new names.   php tests/lint5_names.php
declare(strict_types=1);
require __DIR__ . '/rw_app.php';
$uid = rw_app();
require_once APP_ROOT . '/includes/stop_folk.php'; require_once APP_ROOT . '/includes/trail_sight_extras.php'; rw_fn('mend_on');
/** An errand (Which Nettle?) is about two villagers of this name; the lead Nettle lives three regions on. */
const NAMES_KEPT = ['Nettle Cobblefield'];
$first = fn(string $n): string => explode(' ', $n)[0];
$npcs = q("SELECT n.name, n.slug, g.code FROM npcs n LEFT JOIN locations l ON l.id = n.home_location_id LEFT JOIN regions g ON g.id = l.region_id WHERE n.active = 1")->fetchAll();
$cast = array_filter($npcs, fn($n) => in_array($n['slug'], R5_LEAD, true) || !in_array((string)$n['code'], R5, true));
$titles = ['Old', 'Captain', 'Lantern'];
$bad = $seen = []; $places = 0; $all = [];
foreach (R5 as $code) {
    $taken = array_fill_keys(array_map(fn($n) => $first((string)$n['name']), [...$cast, ...array_filter($npcs, fn($n) => $n['code'] === $code)]), 'the cast');
    $mine = [];
    foreach (mend_places_of($code) as $l) {
        $places++; stop_folk_ensure($l);
        $folk = q('SELECT name FROM stop_folk WHERE location_id = ? ORDER BY slot', [(int)$l['id']])->fetchAll(PDO::FETCH_COLUMN);
        $home = mend_home($l)['name'] ?? ''; if ($home !== '' && !in_array($home, $folk, true)) $folk[] = $home;
        foreach ($folk as $n) {
            $f = $first((string)$n); $all[] = $n;
            if (in_array($f, $titles, true) || in_array($n, NAMES_KEPT, true)) continue;
            if (isset($mine[$f]) || isset($taken[$f])) $bad[] = "$code: $n of {$l['name']}, like " . ($mine[$f] ?? $taken[$f]);
            $mine[$f] = $n . ' of ' . $l['name'];
        }
    }
}
ok("$places places, " . count($all) . ' folk: nobody shares a first name', $places === 35 && !$bad, count($bad) . ":\n     " . implode("\n     ", $bad));

$slot = [];
foreach (FOLK_NEW as $slug => $slots) foreach ($slots as $s => [$old, $new]) if (q_val('SELECT f.name FROM stop_folk f JOIN locations l ON l.id = f.location_id WHERE l.slug = ? AND f.slot = ?', [$slug, $s]) !== $new) $slot[] = "$slug $s $new";
ok('every row of FOLK_NEW met its villager', !$slot, implode('; ', $slot));
$old = array_merge(...array_map(fn($x) => array_column($x, 0), array_values(FOLK_NEW))); $left = [];
foreach (glob(APP_ROOT . '/includes/data/{trail_sight_*,stop_*,journey_*,mend_*}.txt', GLOB_BRACE) as $f)
    foreach (folk_new_lines(file($f, FILE_IGNORE_NEW_LINES)) as $i => $l) if ($l !== '' && $l[0] !== '#') foreach ($old as $o) if (!in_array($o, FOLK_NEW_SHARED, true) && str_contains($l, $o)) $left[] = basename($f) . ':' . ($i + 1) . " $o";
ok('no data line still says a drawn name', !$left, implode('; ', array_slice($left, 0, 6)));
$lost = []; $new = implode("\n", trail_sight_data_lines('newfolk'));
foreach (['folk', 'quests'] as $k) foreach (trail_sight_data_lines($k) as $l) if (preg_match_all('/([A-Z][a-z]+ [A-Z][a-z]+)@(v-[a-z]+-\d-\d)/', $l, $m, PREG_SET_ORDER)) foreach ($m as [$w, $n, $slug]) {
    if (str_contains($new, $n)) continue;   // brought by a Sight, not by the village
    $loc = q_one('SELECT * FROM locations WHERE slug = ?', [$slug]); if (!$loc) continue; stop_folk_ensure($loc);
    if (!q_val('SELECT 1 FROM stop_folk WHERE location_id = ? AND name = ?', [(int)$loc['id'], $n])) $lost[$w] = 1;
}
ok('everybody a Sight or errand asks for lives where it says', !$lost, implode(', ', array_keys($lost)));
$t = q("SELECT title, body FROM encyclopedia_entries WHERE " . implode(' OR ', array_fill(0, count($old), 'body LIKE ?')), array_map(fn($o) => "%$o%", $old))->fetchAll(PDO::FETCH_COLUMN);
ok('nor does the Almanac', !$t, implode('; ', $t));
$t = q("SELECT slug FROM items WHERE " . implode(' OR ', array_fill(0, count($old), 'description LIKE ?')), array_map(fn($o) => "%$o%", $old))->fetchAll(PDO::FETCH_COLUMN);
ok('nor does a thing in the satchel', !$t, implode('; ', $t));
rw_app_end();
