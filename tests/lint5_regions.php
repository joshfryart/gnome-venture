<?php
// Nothing the player can meet belongs to one of the nine closed regions: no row, no text, no condition, in the save and in the data files the game reads as it runs.
//   gvtest <checkout> lint5_regions.php        (tests/world5.php looks at places, roads and levels, tests/items_exist.php at crops and dishes)
declare(strict_types=1);
require __DIR__ . '/rw_app.php';
$uid = rw_app();
require_once APP_ROOT . '/includes/almanac.php';
require_once APP_ROOT . '/includes/adventure.php';
rw_load_modules();
require_once APP_ROOT . '/includes/trail_sights.php';
trail_sights_ensure_almanac(); trail_sights_ensure_pages();   // book.php makes these pages on its first visit
almanac5_boot();   // drops the pages of what is gone: the Almanac does it when it is first opened
$D = APP_ROOT . '/includes/data/';
$rows = static fn(string $f): array => array_map(static fn($l) => array_map('trim', explode('|', $l)), array_filter(file($D . $f, FILE_IGNORE_NEW_LINES), static fn($l) => trim($l) !== '' && $l[0] !== '#'));

// ---- what "closed" looks like: codes, place slugs, names of regions, zones and landmarks
$closed = $names = [];
foreach ($rows('regions.txt') as $c) if (!in_array($c[0], R5, true)) { $closed[] = $c[0]; $names[] = $c[1]; }
foreach (['landmarks.txt', 'zones.txt'] as $f) foreach ($rows($f) as $c) if (in_array($c[0], $closed, true)) $names[] = $c[3];
$kept = implode("\n", array_merge(...array_map(static fn($t) => q("SELECT name FROM $t")->fetchAll(PDO::FETCH_COLUMN), ['locations', 'zones', 'landmarks'])));
$names = array_filter(array_map(static fn($n) => (string)preg_replace('/^The /', '', $n), $names), static fn($n) => !str_contains($kept, $n));   // a name that lives on in a kept place is fine
ok('9 closed regions, and their places are known by name', count($closed) === 9 && count($names) > 60, count($closed) . ' / ' . count($names));
$low = strtolower(implode('|', $closed));
$name = '~(' . implode('|', array_map(static fn($n) => preg_quote($n, '~'), $names)) . ')~';
$slug = '~(?<![a-z])(?:v|lm)-(?:' . $low . ')-\d|(?<![a-z])(?:region|lore|guide)[:-](?:' . $low . ')(?![a-z])~';
$cond = '~(?<![a-z])(?:region|reg)[=:][A-Z/]*(?<![A-Z])(?:' . implode('|', $closed) . ')(?![A-Z])~';

echo "== the save\n";
$bad = [];
foreach (q("SELECT name FROM sqlite_master WHERE type = 'table'")->fetchAll(PDO::FETCH_COLUMN) as $t) {
    if (preg_match('/^(sqlite_|trek|settings$|creature_drops$)/', $t)) continue;   // treks are closed; drops are looked at below, with their creature
    foreach (q("SELECT * FROM `$t`")->fetchAll(PDO::FETCH_ASSOC) as $r) {
        if ((string)($r['active'] ?? '1') === '0') continue;   // asleep: nobody meets it
        foreach ($r as $k => $v) foreach ([$name, $slug, $cond] as $re)
            if (is_string($v) && preg_match($re, $v, $m)) $bad[] = "$t " . ($r['slug'] ?? $r['name'] ?? $r['title'] ?? $r['id'] ?? '?') . ".$k: $m[0]";
    }
}
ok('no live row names a closed region, zone or landmark', !$bad, implode('; ', array_slice($bad, 0, 12)));
$bad = [];
foreach (q('SELECT c.slug, d.reg, d.special FROM creature_drops d JOIN creatures c ON c.id = d.creature_id WHERE c.active = 1')->fetchAll() as $r) {
    if ((string)$r['reg'] !== '' && !array_intersect(explode('/', (string)$r['reg']), R5)) $bad[] = $r['slug'] . ' only in ' . $r['reg'];
    if ($r['special'] === 'guide') $bad[] = $r['slug'] . ' drops a guide (a gift on arrival; a second one is only worth its 6,000 Petals)';
}
ok('live creatures: every drop can fall in the five regions, no guide among them', !$bad, implode('; ', $bad));
$roster = pfd_roster();
$live = q('SELECT slug FROM creatures WHERE active = 1')->fetchAll(PDO::FETCH_COLUMN);
ok('live creatures = the roster, each at home in a kept region', !array_diff($live, array_keys($roster)) && !array_filter($live, static fn($s) => !in_array($roster[$s]['region'], R5, true)), implode(' ', array_diff($live, array_keys($roster))));

echo "== the data files\n";
// Read into the save (which was looked at above) or filtered by code where they are read. Closed rows may stay in these, and in no other.
$source = ['regions.txt', 'zones.txt', 'landmarks.txt', 'towns.txt',                              // rw_code_kept() at the import
    'pf_creatures.txt', 'pf_creatures_v2.txt', 'creatures_v2.txt', 'creatures_v2_lairs.txt', 'pf_region_pieces.txt', 'pf_env.txt',   // asked for by the creature's or the place's own code
    'trail_maps.json', 'catfish_pets.php', 'almanac_3001.php', 'stop_looks.php', 'mark_looks.php', 'wonder_text.txt', 'here_layouts.json', 'puzzle_pals.txt'];              // asked for by route, by shop or by place
$bad = [];
foreach (glob($D . '*.{txt,json,php}', GLOB_BRACE) as $p) {
    $f = basename($p);
    if (in_array($f, $source, true) || preg_match('/^trek_/', $f)) continue;
    foreach (file($p) as $i => $l) {
        if ($l[0] === '#') continue;
        $first = trim(explode('|', $l)[0]);
        foreach ([$name, $slug, $cond] as $re) if (preg_match($re, $l, $m)) $bad[] = $f . ':' . ($i + 1) . ' ' . $m[0];
        if (str_ends_with($f, '.txt') && in_array($first, $closed, true)) $bad[] = $f . ':' . ($i + 1) . ' row of ' . $first;
    }
}
ok('no row of a closed region in the files read as the game runs', !$bad, implode('; ', $bad));
foreach (['region_spread.json', 'world_v2_layout.json'] as $f) {
    $j = json_decode((string)file_get_contents($D . $f), true);
    $codes = array_filter(array_keys($f === 'region_spread.json' ? $j : $j['regions']), static fn($k) => ctype_upper((string)$k));
    ok($f . ': the five regions', !array_diff(R5, $codes) && !array_diff($codes, R5), implode(' ', $codes));
}

echo "== the chapters\n";
$bad = [];
foreach ($rows('journey_chapters.txt') as $c) {
    if ($c[0] === 'C' && !in_array($c[2], R5, true)) $bad[] = $c[1] . ' in ' . $c[2];
    if ($c[0] !== 'T' || !preg_match('/^creature:([a-z0-9-]+)$/', $c[3], $m)) continue;
    $area = q_val("SELECT 1 FROM creatures WHERE slug = ? AND active = 1", [$m[1]]) ? $roster[$m[1]]['region'] : '-';
    $want = '';
    foreach ($rows('journey_chapters.txt') as $x) if ($x[0] === 'C' && $x[1] === $c[1]) $want = $x[2];
    if ($area !== $want) $bad[] = "$c[1] asks for $m[1], who lives in $area";
}
ok('every chapter is in a kept region, and its creature lives there', !$bad, implode('; ', $bad));
echo "== the Sights of the Trail\n";
require_once APP_ROOT . '/includes/trail_art.php';
require_once APP_ROOT . '/includes/stop_folk.php';
$maps = trail_authored_all(); $at = []; $bad = [];   // the Sights a gnome can walk up to: the landmarks drawn on a live road
foreach (q('SELECT id FROM routes')->fetchAll(PDO::FETCH_COLUMN) as $id) {
    if (!isset($maps[$id])) { $bad[] = $id; continue; }
    foreach ($maps[$id]['sections'] as $s) foreach ($s['objs'] as $o) if (str_starts_with((string)$o[2], 'lm-')) $at[substr((string)$o[2], 3)] = true;
}
ok('every live road has its map, ' . count($at) . ' Sights stand on them', !$bad && count($at) > 150, implode(' ', $bad));
trail_sights_ensure_newfolk();
foreach (q("SELECT * FROM locations WHERE kind = 'village'")->fetchAll() as $v) stop_folk_ensure($v);
$folk = array_flip(q('SELECT name FROM stop_folk UNION SELECT name FROM npcs')->fetchAll(PDO::FETCH_COLUMN));   // npcs: also one whose feature is switched off
$who = static fn(string $w): bool => isset($folk[trail_sight_split_who($w)[0]]);
$bad = [];
foreach (trail_sight_quests() as $x) {
    if (!$who($x['giver'])) $bad[] = "$x[slug]: no giver $x[giver]";
    foreach ($x['beats'] as $b) {
        if ($b[0][0] !== '@' && !isset($at[$b[0]])) $bad[] = "$x[slug]: no road leads to $b[0]";
        if (!str_starts_with($b[3], 'npc=')) continue;
        $n = substr($b[3], 4);
        if (!$who($n) || !array_filter(trail_sight_folk()[$b[0]] ?? [], static fn($f) => trail_sight_split_who($f['who'])[0] === trail_sight_split_who($n)[0])) $bad[] = "$x[slug]: $n is never at $b[0]";
    }
}
ok(count(trail_sight_quests()) . ' errands of the Sights can be walked to the end', !$bad, implode('; ', $bad));
$bad = [];
foreach (trail_sight_folk() as $s => $l) if (isset($at[$s])) foreach ($l as $f) if (!$who($f['who'])) $bad[$f['who']] = $s;
ok('everybody met at a Sight lives in a kept place', !$bad, json_encode($bad, JSON_UNESCAPED_UNICODE));
rw_app_end();
