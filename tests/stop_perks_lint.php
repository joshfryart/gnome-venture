<?php
// Catalogue linter over every row of includes/data/stop_perks.txt (540 rows): the perks the text names must be reachable.
// Per row: a place; scope keys the code knows; values in their vocabulary (weather, day part, season, region, land, stop type, act kind, tag,
// items, delve); keys the row's family call sites really pass (FAMILY_KEYS); D trig names that appear in the source; flag pages; (bracket)
// slugs that are items; hook=todo rows only on the shrinking TODO_PENDING list. Run by stop_perks_lint.sh: php tests/stop_perks_lint.php GAME
// Stop jobs (plan-stop-jobs.md 8g): the same rules over the catalogue as it reads while stop_jobs_on is 1 (the rows of data/stop_perks_jobs.txt laid
// over it), and the overlay file itself: 4 columns, a key of stop_perks.txt, a known family, plain text (no em dash).
$_SERVER['SCRIPT_NAME'] = '/index.php';
require $argv[1] . '/includes/bootstrap.php';
require_once APP_ROOT . '/includes/stops.php';
require_once APP_ROOT . '/includes/delve_v2.php';
$cat = mark_catalogue(false);   // the bare file, whatever the switches of this install say
$bad = 0;
function bad(string $key, string $why): void { global $bad; echo "BAD $key: $why\n"; $bad++; }

// Vocabulary, read live.
$vocab = [
    'we' => array_keys(HOLLOW_WEATHER), 'dp' => array_keys(HOLLOW_DAYPARTS), 'se' => array_keys(HOLLOW_SEASONS),
    'region' => array_column(q('SELECT code FROM regions')->fetchAll(), 'code'),
    'land' => array_values(array_filter(array_column(q('SELECT DISTINCT landscape FROM locations')->fetchAll(), 'landscape'), fn($v) => (string)$v !== '')),
    'type' => array_keys(stop_types()),
    'kind' => array_merge(array_column(q('SELECT DISTINCT kind FROM stop_acts')->fetchAll(), 'kind'), ['chat', 'gift']),
    'tag' => array_merge(array_keys(STOP_TAG_WORDS), MARK_ACT_EXTRA_TAGS),
    'fest' => ['1'],
    'slot' => MARK_SLOTS,
    'items' => array_merge(array_column(q('SELECT slug FROM items')->fetchAll(), 'slug'), array_column(q('SELECT slug FROM plants')->fetchAll(), 'slug')),
    'delve' => [],
];
foreach (q("SELECT name FROM locations WHERE kind IN ('delve', 'lair', 'wonder')")->fetchAll() as $r) { $s = dv2_slug($r); $vocab['delve'][] = $s; $vocab['delve'][] = str_replace('-', '_', $s); }
$pages = [];
foreach (MARK_FLAG_PAGES as $v) foreach ($v as $pg) $pages[$pg] = true;
$itemSlugs = array_flip(array_column(q('SELECT slug FROM items')->fetchAll(), 'slug'));

// What each family's call sites pass (perk-audit.md site table). A slice that adds a key to a site adds it here.
$L = ['at', 'region', 'land']; $W = ['from', 'to', 'route']; $I = ['items', 'group']; $ACT = ['kind', 'type', 'group', 'tag', 'fest', 'slot'];   // slot: mark_ctx_act at a job place (stop jobs)
$FAMILY_KEYS = [
    'F01' => [...$L, ...$I], 'F02' => [...$L, ...$I], 'F03' => [...$L, 'act'], 'F04' => $I, 'F05' => [...$L, ...$W, 'tokind'],
    'F06' => [...$L, ...$I], 'F07' => [...$L, ...$I], 'F08' => [...$L, ...$I], 'F09' => [...$L, ...$W, ...$ACT, 'heal', 'tokind'],
    'F10' => $I, 'F11' => [...$L, ...$W], 'F12' => $I, 'F13' => $I, 'F14' => [...$L, ...$I, 'kind'], 'F15' => [...$L, ...$ACT],
    'F16' => [...$L, ...$W, ...$ACT], 'F17' => $I, 'F18' => $L, 'F19' => [...$L, ...$W, 'tokind'], 'F20' => [...$L, ...$W, 'tokind'],
    'F21' => ['delve', 'region'], 'F22' => [...$L, ...$ACT], 'F23' => $L,
];
// s4 builds these; this list may only shrink.
$TODO_PENDING = [];   // s4 built all six

// Villages the world generator adds later (not in a fresh install): matched by name at run time, so "no place" is expected on a bare install.
$NO_PLACE_OK = ['cleared_channels', 'rice_in_the_turn_ups', 'frog_on_the_gatepost', 'this_years_stone', 'goat_track_pickings', 'counted_from_the_top'];

// Trig names must appear quoted in the game source.
$src = '';
foreach (array_merge(glob(APP_ROOT . '/*.php') ?: [], glob(APP_ROOT . '/includes/*.php') ?: []) as $f) $src .= file_get_contents($f) . "\n";

$jobsCat = mark_catalogue(true);
$overlay = array_intersect_key($jobsCat, mark_catalogue_jobs());
foreach (stops_file_rows('stop_perks_jobs.txt') as $r) {
    $k = (string)($r[0] ?? '');
    if (count($r) !== 4) { bad($k, 'stop_perks_jobs.txt: a row needs 4 columns (key | effect | family | scope)'); continue; }
    if (!isset($cat[$k])) { bad($k, 'stop_perks_jobs.txt: no such key in stop_perks.txt'); continue; }
    if (!preg_match('/^(F\d\d|A[1-6])$/', $r[2])) bad($k, 'stop_perks_jobs.txt: family ' . $r[2]);
    if (preg_match('/—|–/u', $r[1])) bad($k, 'stop_perks_jobs.txt: a dash in the text');
    if ($r[1] === $cat[$k]['effect'] && mark_scope_parse($r[3]) === $cat[$k]['scope']) bad($k, 'stop_perks_jobs.txt: the row changes nothing');
    if (in_array($cat[$k]['class'], ['D'], true) !== (bool)preg_match('/^A[1-4]$/', $r[2])) bad($k, 'stop_perks_jobs.txt: family ' . $r[2] . ' does not suit class ' . $cat[$k]['class']);
}
if (count($overlay) !== count(mark_catalogue_jobs())) bad('stop_perks_jobs.txt', 'rows that match no perk');
foreach ($cat + array_combine(array_map(fn($k) => $k . ' (stop jobs on)', array_keys($overlay)), array_values($overlay)) as $key => $p) {
    $fam = (string)$p['family'];
    if ((int)$p['loc_id'] < 1 && !in_array($key, $NO_PLACE_OK, true)) bad($key, 'no place');
    foreach ($p['scope'] as $k => $vals) {
        if ($k === 'trig' || $k === 'page') continue;
        if ($k === 'after') { if ($vals !== ['rest_here']) bad($key, 'after= must be rest_here'); continue; }   // read by mark_charges_ready, not a scope key
        if (!in_array($k, MARK_SCOPE_KEYS, true)) { bad($key, "unknown key $k"); continue; }
        if (isset($vocab[$k])) foreach ($vals as $v) if ($v !== 'here' && !in_array($v, $vocab[$k], true)) bad($key, "$k=$v not in vocab");
        if (preg_match('/^F\d\d$/', $fam) && isset($FAMILY_KEYS[$fam])) {
            $ok = in_array($k, $FAMILY_KEYS[$fam], true) || in_array($k, ['we', 'dp', 'se'], true) || ($k === 'from' && in_array('at', $FAMILY_KEYS[$fam], true));
            if (!$ok) bad($key, "$k= never passed to $fam");
        }
    }
    if ($p['class'] === 'D' && ($p['hook'] ?? '') !== 'todo') foreach ($p['scope']['trig'] ?? [] as $t) if (!str_contains($src, "'$t'")) bad($key, "trig=$t no call site");
    if ($p['class'] === 'F') foreach ($p['scope']['page'] ?? [] as $pg) if (!isset($pages[$pg])) bad($key, "page=$pg is no flag page");
    if (preg_match_all('/\(([a-z0-9]+(?:-[a-z0-9]+)*)\)/', (string)$p['effect'], $m)) foreach ($m[1] as $s) if (!isset($itemSlugs[$s])) bad($key, "bracket ($s) no item");
    if (($p['hook'] ?? '') === 'todo' && !in_array($key, $TODO_PENDING, true)) bad($key, 'hook=todo and not on TODO_PENDING');
}
foreach ($TODO_PENDING as $key) if (($cat[$key]['hook'] ?? '') !== 'todo') bad($key, 'stale TODO_PENDING entry');
echo count($cat) . " rows, " . count($overlay) . " stop jobs rows, $bad problems\n";
exit($bad > 0 ? 1 : 0);
