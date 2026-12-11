<?php
// Lasting marks, every number perk row (families F01-F23, claude/perk-plans/s1-numbers-and-partials.md W11):
//  1. the number in the effect text equals the row's size;
//  2. the row fires (mark_pct = its size) with a context built from its scope, and turns off when any one scope key is wrong;
//  3. it is reachable: every scope key is one its game site passes (MARK_SITE_KEYS), the place it names exists, and its values are real.
// A row that fails step 3 and is listed in KNOWN_OPEN is another slice's work: reported as "open", not a failure. A key listed but no longer
// 3.0.01 stop jobs (plan-stop-jobs.md 8g): rows are tested as they read by default, stop_jobs_on 1 (data/stop_perks_jobs.txt laid over them), and the
// number rows that file changes once more as they were, with stop_jobs_on 0.
// flagged is a failure too: remove it from KNOWN_OPEN in the slice that fixes it. Run by stop_marks_rows.sh: php tests/stop_marks_rows.php GAME
$_SERVER['SCRIPT_NAME'] = '/index.php';
require $argv[1] . '/includes/bootstrap.php';
require_once APP_ROOT . '/includes/stops.php';
require_once APP_ROOT . '/includes/delve_v2.php';
$fails = 0;
function ok(string $what, bool $cond, string $extra = ''): void { global $fails; echo ($cond ? 'ok   ' : 'FAIL ') . $what . ($cond ? '' : "  ($extra)") . "\n"; if (!$cond) $fails++; }
function setg(string $k, string $v): void { set_setting($k, $v); setting('__reload__'); }

/** family => the $ctx keys its game sites pass (we / dp / se always; `from` counts wherever `at` is). */
const MARK_SITE_KEYS = [
    'F01' => ['at', 'region', 'land', 'items', 'group'],               // world.php sell_to_shop (mark_ctx_shop)
    'F02' => ['at', 'region', 'land', 'items', 'group'],               // world.php shop_price (mark_buy_price)
    'F03' => ['at', 'region', 'land', 'act'],                          // gnome.php add_xp (mark_ctx_here + act)
    'F04' => ['items', 'group'],                                       // gnome.php add_garden_xp (mark_ctx_crop)
    'F05' => ['from', 'at', 'to', 'region', 'land', 'route', 'tokind'],// adventure.php route_walk_minutes (mark_ctx_walk)
    'F06' => ['at', 'region', 'land', 'items', 'group'],               // crafting.php cook_seconds
    'F07' => ['at', 'region', 'land', 'items', 'group'],               // gnome.php eat (mark_ctx_here + mark_ctx_item)
    'F08' => ['at', 'region', 'land', 'items', 'group'],               // gnome.php buff_minutes
    'F09' => ['from', 'at', 'to', 'region', 'land', 'route', 'tokind', 'kind', 'type', 'group', 'heal'],   // health.php, adventure.php rest_heal, stops.php rest act
    'F10' => ['items', 'group'],                                       // garden_logic.php harvest
    'F11' => ['at', 'region', 'land', 'from', 'to', 'route'],          // gathering.php mark_ctx_gather
    'F12' => ['items', 'group'],                                       // garden_logic.php water_seconds
    'F13' => ['items', 'group'],                                       // garden_logic.php seed back
    'F14' => ['at', 'region', 'land', 'items', 'group', 'kind'],       // stop_folk.php, friends.php (chat / gift)
    'F15' => ['at', 'region', 'land', 'kind', 'type', 'group', 'tag', 'fest'],        // stops.php stop_rewards (mkAct)
    'F16' => ['at', 'region', 'land', 'kind', 'type', 'group', 'tag', 'fest', 'slot', 'from', 'to', 'route'],   // stop checks and trail sights (slot: mark_ctx_act at a job place; mark_slot_pct)
    'F17' => ['items', 'group'],                                       // garden_fx.php pest_chances
    'F18' => ['at', 'region', 'land'],                                 // world.php travel_to
    'F19' => ['from', 'at', 'to', 'region', 'land', 'route', 'tokind'],// explore.php spot chance
    'F20' => ['from', 'at', 'to', 'region', 'land', 'route', 'tokind'],// adventure.php start_expedition max health
    'F21' => ['delve', 'region'],                                      // delve_v2.php dv2_fuel
    'F22' => ['at', 'region', 'land', 'kind', 'type', 'group', 'tag', 'fest'],        // stops.php rest act energy
    'F23' => ['at', 'region', 'land'],                                 // fast travel seed
];
/** Perk keys flagged by step 3 that another slice fixes (P3 land rows, P4 village stalls, P9 delve slugs). Remove a key when its slice fixes it. */
const KNOWN_OPEN = [
];

$uid = (int)q_val("SELECT id FROM users WHERE username = 'sprout'");
ok('player sprout exists', $uid > 0);
$catOn = mark_catalogue(true); $catOff = mark_catalogue(false);
$cat = $catOn;
$rows = array_filter($cat, fn($p) => preg_match('/^F\d\d$/', $p['family']) === 1);
$rowsOff = array_filter(array_intersect_key($catOff, mark_catalogue_jobs()), fn($p) => preg_match('/^F\d\d$/', $p['family']) === 1);   // the same perks as stop_perks.txt has them (stop_jobs_on 0)
ok('stop jobs: 2 number rows read differently while stop_jobs_on is 1 (one_very_small_brush, roof_cloth_stretched_tight); they are tested both ways', array_keys($rowsOff) == ['one_very_small_brush', 'roof_cloth_stretched_tight'] && setting('stop_jobs_on') === '1', implode(',', array_keys($rowsOff)));
ok('311 number rows (families F01-F23)', count($rows) === 311, (string)count($rows));
$fake = 900000;
$latch = function (string $key) use ($uid, &$cat, &$fake): void {
    $p = $cat[$key];
    db_insert('stop_marks', ['user_id' => $uid, 'location_id' => $p['loc_id'] ?: ++$fake, 'bar' => $p['bar'], 'perk_key' => $key, 'filled_on' => gclock_my_date(), 'latched_at' => now(), 'kept' => 0]);
    mark_held($uid, true);
};
$reset = function () use ($uid): void { q('DELETE FROM stop_marks WHERE user_id = ?', [$uid]); mark_held($uid, true); };
$reset();
setg('stop_marks_open', '1');

// --- places
$kindsOfLocations = array_column(q('SELECT DISTINCT kind FROM locations')->fetchAll(), 'kind');
$regionLands = [];   // region code => [landscape => true]
foreach (q('SELECT r.code, l.landscape FROM locations l JOIN regions r ON r.id = l.region_id')->fetchAll() as $r) $regionLands[$r['code']][(string)$r['landscape']] = true;
$shopLands = [];     // region code => [landscape => true] of places with a shop
foreach (q('SELECT DISTINCT r.code, l.landscape FROM shops s JOIN locations l ON l.id = s.location_id JOIN regions r ON r.id = l.region_id')->fetchAll() as $r) $shopLands[$r['code']][(string)$r['landscape']] = true;
$shopAt = array_column(q('SELECT DISTINCT location_id FROM shops WHERE location_id IS NOT NULL')->fetchAll(), 'location_id', 'location_id');
$delveSlugs = [];
foreach (q("SELECT name FROM locations WHERE kind IN ('delve', 'lair', 'wonder')")->fetchAll() as $r) { $s = dv2_slug($r); $delveSlugs[$s] = $delveSlugs[str_replace('-', '_', $s)] = true; }
$domains = ['act' => ['stop'], 'heal' => ['eat', 'rest', 'trail']];

$flagged = [];
$textBad = $fireBad = [];
foreach ([['1', $catOn, $rows, ''], ['0', $catOff, $rowsOff, ' [as stop_perks.txt has it, stop_jobs_on 0]']] as [$jobsOn, $cat, $passRows, $PASS]) {
setg('stop_jobs_on', $jobsOn); mark_held($uid, true);
foreach ($passRows as $rowKey => $p) {
    $key = $rowKey;
    $fam = $p['family'];
    $size = abs((int)$p['size']);
    // 1. text number
    $unit = MARK_FAMILIES[$fam][1];
    $n = null;
    if ($unit === '%') { if (preg_match('/(\d+)\s*%/', $p['effect'], $m)) $n = (int)$m[1]; }
    elseif (preg_match('/\+?(\d+)\s+(?:more\s+|extra\s+)?(max health|torch step|energy|more)/', $p['effect'], $m)) $n = (int)$m[1];
    if ($n !== $size) $textBad[] = "$key$PASS (text " . var_export($n, true) . " size $size)";
    // 2. fires with a context built from its scope; off with any one key wrong
    $ctx = [];
    $scope = $p['scope'];
    unset($scope['trig'], $scope['page']);
    foreach ($scope as $k => $vals) {
        $vals = array_map(fn($v) => $v === 'here' ? (string)$p['loc_id'] : (string)$v, $vals);
        if (in_array($k, ['at', 'from', 'to', 'route'], true)) $ctx[$k] = (int)$vals[0];
        elseif (in_array($k, ['region', 'we', 'dp', 'se', 'delve', 'act', 'heal', 'kind', 'type', 'tokind'], true)) $ctx[$k] = $vals[0];
        else $ctx[$k] = [$vals[0]];
        if ($k === 'from') $ctx['at'] = (int)$vals[0];
    }
    $reset(); $latch($key);
    if (mark_pct($uid, $fam, $ctx) !== $size) $fireBad[] = "$key$PASS (fires " . mark_pct($uid, $fam, $ctx) . " want $size, ctx " . json_encode($ctx) . ')';
    foreach (array_keys($scope) as $k) {
        $bad = $ctx;
        $none = in_array($k, ['at', 'from', 'to', 'route'], true) ? -1 : (is_array($ctx[$k]) ? ['__none__'] : '__none__');
        $bad[$k] = $none;
        if ($k === 'from') $bad['at'] = -1;
        if (mark_pct($uid, $fam, $bad) !== 0) $fireBad[] = "$key$PASS (still fires with $k wrong)";
    }
    // 3. reachable
    $passed = array_merge(MARK_SITE_KEYS[$fam], ['we', 'dp', 'se']);
    if (in_array('at', $passed, true) && !in_array('from', $passed, true)) $passed[] = 'from';
    $why = [];
    foreach (array_keys($scope) as $k) if (!in_array($k, $passed, true)) $why[] = "scope key $k is not passed by its site";
    $region = $scope['region'][0] ?? '';
    $lands = $scope['land'] ?? [];
    if ($lands && $region !== '') {   // a row names several zones: one of them is enough, none is unreachable
        if (!array_filter($lands, fn($l) => !empty($regionLands[$region][$l]))) $why[] = 'no ' . implode('/', $lands) . " place in $region";
        elseif (in_array($fam, ['F01', 'F02'], true) && !array_filter($lands, fn($l) => !empty($shopLands[$region][$l]))) $why[] = 'no shop of land ' . implode('/', $lands) . " in $region";
    }
    $hereKeys = array_filter(['at', 'from', 'to'], fn($k) => in_array('here', $scope[$k] ?? [], true));
    if ($hereKeys && (int)$p['loc_id'] < 1) $why[] = 'names its own stop but the stop has no location id';
    if (in_array($fam, ['F01', 'F02'], true) && $hereKeys && (int)$p['loc_id'] > 0 && !isset($shopAt[(int)$p['loc_id']])) $why[] = 'its stop has no shop';
    foreach ($scope['delve'] ?? [] as $d) if (empty($delveSlugs[$d])) $why[] = "delve $d matches no delve, lair or wonder name";
    foreach ($domains as $k => $allowed) foreach ($scope[$k] ?? [] as $v) if (!in_array($v, $allowed, true)) $why[] = "$k=$v is not a value the game passes";
    foreach ($scope['kind'] ?? [] as $v) if ($fam === 'F14' && !in_array($v, ['chat', 'gift'], true)) $why[] = "kind=$v is not chat or gift";
    foreach ($scope['tokind'] ?? [] as $v) if (!in_array($v, $kindsOfLocations, true)) $why[] = "tokind=$v is no location kind";
    if ($why) $flagged[$key . $PASS] = implode('; ', array_unique($why));
}
}
setg('stop_jobs_on', '1'); $cat = $catOn;
$reset();
setg('stop_marks_open', '0');

ok('every effect text number equals its size (' . count($textBad) . ' off)', !$textBad, implode(' | ', array_slice($textBad, 0, 5)));
ok('every row fires with a context built from its scope, and each scope key can turn it off (' . count($fireBad) . ' off)', !$fireBad, implode(' | ', array_slice($fireBad, 0, 5)));
$open = 0;
foreach ($flagged as $key => $why) {
    if (in_array($key, KNOWN_OPEN, true)) { $open++; continue; }
    ok("reachable: $key", false, $why);
}
foreach (KNOWN_OPEN as $key) if (!isset($flagged[$key])) ok("$key is no longer flagged: remove it from KNOWN_OPEN", false);
echo "open (other slice): $open row(s) listed in KNOWN_OPEN\n";
echo "reachable rows: " . (count($rows) - count($flagged)) . " of " . count($rows) . "\n";
echo $fails ? "$fails FAILED\n" : "all ok\n";
exit($fails ? 1 : 0);
