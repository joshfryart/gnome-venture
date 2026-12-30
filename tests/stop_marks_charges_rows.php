<?php
// Lasting marks, every daily-charge row (class D, families A1-A4; the audit gap "no generic per-row test for the daily charges"). For EVERY D row:
//  1. reachable: its trigger has a game site (TRIG_SITE_KEYS), every scope key is one that site passes, a stop it names exists (and lies in its region),
//     an item in brackets is a real item, and the effect text says what the code pays (A1 1 energy less / none, A2 the site's own, A3 the item,
//     1 energy, N health or one extra, A4 the row's size in coins);
//  2. it fires with the context its scope names, exactly once per game day (used up: a second event that day gets nothing, a stop_mark_use row is
//     written; the next game day it fires again), and gives what its effect says (A3 gifts measured in the satchel, energy and health; A4 coins);
//  3. each scope key turned off in turn (another stop, another end of the walk, another region, land, items, group, delve, act kind, no rest
//     there first) and it does not fire; with lasting marks off nothing fires and nothing is written.
// A row that fails and needs a design decision is listed in KNOWN_OPEN (reported "open"); a listed row that passes is a failure (remove it).
// 3.0.01 stop jobs (plan-stop-jobs.md 8g): the rows are tested as they read by default, stop_jobs_on 1 (data/stop_perks_jobs.txt laid over the
// perks whose trigger the fixed menu took away), and the rows that file changes are tested once more as they were, with stop_jobs_on 0.
// Run by stop_marks_charges_rows.sh on a walk.sh install: php tests/stop_marks_charges_rows.php GAME
$_SERVER['SCRIPT_NAME'] = '/index.php';
require $argv[1] . '/includes/bootstrap.php';
require_once APP_ROOT . '/includes/stops.php';
require_once APP_ROOT . '/includes/health.php';
require_once APP_ROOT . '/includes/events.php';
$fails = 0;
function ok(string $what, bool $cond, string $extra = ''): void { global $fails; echo ($cond ? 'ok   ' : 'FAIL ') . $what . ($cond ? '' : "  ($extra)") . "\n"; if (!$cond) $fails++; }
function setg(string $k, string $v): void { set_setting($k, $v); setting('__reload__'); }
$finished = false;
register_shutdown_function(function () { if (!$GLOBALS['finished']) echo "FAIL the test stopped early (see game/data/error-log.txt)\n"; });

/** trigger => the $ctx keys its game site passes (the one call each in stop_mark_charges.php / the sites named), we / dp / se always fall back to the clock. */
const TRIG_SITE_KEYS = [
    'first_visit_to_the_stop' => ['at', 'region', 'land'],                                  // stop_pass.php stop_stamp (mark_ctx_loc)
    'first_act_of_a_kind_at_the_stop' => ['at', 'region', 'land', 'kind', 'type', 'group', 'tag', 'fest', 'slot'],   // stops.php stop_do (mark_ctx_act; slot at a job place), stop_jobs.php stop_job_work (slot=job)
    'first_rest_act_at_the_stop' => ['at', 'region', 'land', 'kind', 'type', 'group', 'tag', 'fest'],
    'lost_contest_replay' => ['at', 'region', 'land', 'kind', 'type', 'group', 'tag', 'fest'],
    'failed_stop_check_re_roll' => ['at', 'region', 'land', 'kind', 'type', 'group', 'tag', 'fest'],
    'craft_ingredients_back' => ['at', 'region', 'land', 'kind', 'type', 'group', 'tag', 'fest'],   // stops.php craft (mark_craft_back)
    'first_sale_at_the_stops_stall' => ['at', 'region', 'land', 'items', 'group'],          // world.php sell_to_shop (mark_ctx_shop)
    'first_buy_at_the_stops_stall' => ['at', 'region', 'land', 'items', 'group'],           // world.php buy (mark_buy_charges)
    'first_food_bought_in_a_shop' => ['at', 'region', 'land', 'items', 'group'],
    'first_gift_to_the_stops_folk' => ['at', 'region', 'land'],                             // stop_folk.php gift (mark_ctx_loc)
    'first_dish_eaten_cooked_at_the_stop' => ['at', 'region', 'land'],                      // gnome.php eat (mark_ctx_here)
    'first_dish_cooked' => ['at', 'region', 'land', 'items', 'group'],                      // crafting.php (mark_ctx_here + mark_ctx_item)
    'first_tea_brewed' => ['at', 'region', 'land'],                                         // tea.php (mark_ctx_here)
    'fast_travel' => ['at', 'region', 'land'],                                              // world.php travel_to (mark_ctx_here)
    'first_walk_from_to_the_stop' => ['from', 'at', 'to', 'region', 'land', 'route', 'tokind'],   // adventure.php start_expedition (mark_ctx_walk)
    'first_find_on_a_walk' => ['from', 'at', 'to', 'region', 'land', 'route', 'tokind'],    // mark_walk_find_gift (mark_ctx_walk)
    'coin_on_a_road_walk' => ['from', 'at', 'to', 'region', 'land', 'route', 'tokind'],     // mark_walk_coin (mark_ctx_walk + walk_id)
    'first_harvest_of_a_named_crop' => ['items', 'group'],                                  // garden_logic.php harvest (mark_ctx_crop)
    'weeding' => [], 'watering' => [], 'planting' => [],                                    // garden_logic.php (no place: the gnome's own garden)
    'staff_wear' => ['at', 'region', 'land'], 'rod_wear' => ['at', 'region', 'land'], 'rock_pick_wear' => ['at', 'region', 'land'], 'bug_net_wear' => ['at', 'region', 'land'],   // mark_tool_wear_skipped (mark_ctx_here)
    'failed_check_at_a_wonder' => ['kind', 'region'],                                       // landmarks.php / adventure.php (stat, region)
    'torch_step_in_a_named_delve' => ['delve', 'region'],                                   // delve_v2.php dv2 torch
    'an_empty_walk_find' => ['region', 'land'],                                             // trail_tiles.php
];
/** Rows that fail and wait for an owner decision: key => why. Remove a key when it is decided and fixed. */
const KNOWN_OPEN = [
];

$uid = (int)q_val("SELECT id FROM users WHERE username = 'sprout'");
ok('player sprout exists', $uid > 0);
$u = fn() => q_one('SELECT * FROM users WHERE id = ?', [$uid]);
$GLOBALS['CURRENT_USER'] = $u();
$catOn = mark_catalogue(true); $catOff = mark_catalogue(false);
$cat = $catOn;
$rows = array_filter($cat, fn($p) => $p['class'] === 'D');
$rowsOff = array_filter(array_intersect_key($catOff, mark_catalogue_jobs()), fn($p) => $p['class'] === 'D');   // the same perks as stop_perks.txt has them (stop_jobs_on 0)
ok('stop jobs: ' . count($rowsOff) . ' of the daily charges read differently while stop_jobs_on is 1; they are tested both ways', array_keys($rowsOff) === ['driftwood_fence_mended'] && setting('stop_jobs_on') === '1', implode(',', array_keys($rowsOff)));
$PASS = '';
ok('31 daily-charge rows (class D, families A1-A4)', count($rows) === 31, (string)count($rows));
ok('...all of them A1-A4', !array_filter($rows, fn($p) => !in_array($p['family'], ['A1', 'A2', 'A3', 'A4'], true)));
$fake = 900000;
$latchCat = $cat;   // the catalogue of the pass being run (the loop below reuses the name $cat for an item category)
$latch = function (string $key) use ($uid, &$latchCat, &$fake): void {
    $p = $latchCat[$key];
    db_insert('stop_marks', ['user_id' => $uid, 'location_id' => $p['loc_id'] ?: ++$fake, 'bar' => $p['bar'], 'perk_key' => $key, 'filled_on' => gclock_my_date(), 'latched_at' => now(), 'kept' => 0]);
    mark_held($uid, true);
};
$reset = function () use ($uid): void {
    foreach (['stop_marks', 'stop_mark_use'] as $t) q("DELETE FROM $t WHERE user_id = ?", [$uid]);
    q("DELETE FROM stop_log WHERE user_id = ? AND visit_key = 'chrows'", [$uid]);
    mark_held($uid, true);
};
$sleep = function () use ($uid): void { q('UPDATE users SET game_day = game_day + 1 WHERE id = ?', [$uid]); };
$qty = fn(int $iid) => (int)q_val('SELECT COALESCE(SUM(qty), 0) FROM user_items WHERE user_id = ? AND item_id = ?', [$uid, $iid]);
$used = fn(string $key) => (int)q_val('SELECT COUNT(*) FROM stop_mark_use WHERE user_id = ? AND perk_key = ?', [$uid, $key]);
$R = []; foreach (q('SELECT id, code FROM regions')->fetchAll() as $r) $R[$r['code']] = (int)$r['id'];
q("DELETE FROM expeditions WHERE user_id = ? AND status = 'active'", [$uid]);
$naTown = (int)q_val("SELECT id FROM locations WHERE slug = 'market-na'");
q('UPDATE users SET location_id = ?, coins = 1000, energy = 50, hp = NULL, hp_at = NULL WHERE id = ?', [$naTown, $uid]);
setg('stop_marks_open', '1');
setg('hp_persist', '1');
$reset();
$d0 = gclock_my_date(); $sleep(); $d1 = gclock_my_date();
ok("a sleep starts a new game day ($d0 -> $d1)", $d0 !== $d1);

/** A road [a, b]: one end $loc (any neighbour) / of region $code with an end of land $land; null when none. */
$roadAt = fn(int $loc) => ($r = q_one('SELECT a_id, b_id FROM routes WHERE a_id = ? OR b_id = ? ORDER BY id LIMIT 1', [$loc, $loc])) ? ((int)$r['a_id'] === $loc ? [$loc, (int)$r['b_id']] : [$loc, (int)$r['a_id']]) : null;
$roadIn = function (string $code, array $lands, bool $without = false) use ($R): ?array {
    foreach (q('SELECT r.a_id, r.b_id, a.landscape AS la, b.landscape AS lb FROM routes r JOIN locations a ON a.id = r.a_id JOIN locations b ON b.id = r.b_id WHERE a.region_id = ? AND b.region_id = ? ORDER BY r.id', [$R[$code] ?? 0, $R[$code] ?? 0])->fetchAll() as $r) {
        $has = !$lands || in_array($r['la'], $lands, true) || in_array($r['lb'], $lands, true);
        if ($has !== $without) return [(int)$r['a_id'], (int)$r['b_id']];
    }
    return null;
};
/** two places far from $loc (for "another stop", "a walk that does not touch it") */
$elsewhere = fn(int $loc) => ($r = q_one('SELECT a_id, b_id FROM routes WHERE a_id <> ? AND b_id <> ? AND a_id NOT IN (SELECT b_id FROM routes WHERE a_id = ?) AND b_id NOT IN (SELECT a_id FROM routes WHERE b_id = ?) ORDER BY id LIMIT 1', [$loc, $loc, $loc, $loc])) ? [(int)$r['a_id'], (int)$r['b_id']] : [0, 0];

/** The acts a stop can offer (any tier, any condition): [[kind, slug, energy], ...] (stop_pool's own filter: the stop type or any, the act's region). */
function acts_at(int $locId): array
{
    static $c = [];
    if (isset($c[$locId])) return $c[$locId];
    $loc = q_one('SELECT * FROM locations WHERE id = ?', [$locId]);
    if (!$loc) return $c[$locId] = [];
    [$type, $region] = [stop_type_of($loc), stop_region_code($loc)];
    $out = [];
    foreach (stop_acts() as $a) {
        $ts = array_map('trim', explode(',', (string)$a['types']));
        if (!in_array($type, $ts, true) && !in_array('any', $ts, true)) continue;
        $rg = array_filter(array_map('trim', explode(',', (string)($a['region'] ?? ''))));
        if ($rg && !in_array($region, $rg, true)) continue;
        $out[] = [(string)$a['kind'], (string)$a['slug'], (int)$a['energy']];
    }
    return $c[$locId] = $out;
}
/** Does one of the acts fit the charge's act words ([] = any act)? */
function acts_fit(array $acts, array $words, bool $energy = false): bool
{
    foreach ($acts as [$kind, $slug, $en]) {
        if ($energy && $en < 1) continue;
        if (!$words || in_array($kind, $words, true) || array_intersect(array_intersect($words, MARK_SLUG_WORDS), explode('_', $slug))) return true;
    }
    return false;
}
const SHOP_TRIGS = ['first_sale_at_the_stops_stall', 'first_buy_at_the_stops_stall', 'first_food_bought_in_a_shop'];
const ACT_TRIGS = ['first_act_of_a_kind_at_the_stop' => '', 'first_rest_act_at_the_stop' => 'rest', 'lost_contest_replay' => 'contest', 'failed_stop_check_re_roll' => 'check', 'craft_ingredients_back' => 'craft'];

/** What the effect text says the row pays: [kind, value]. kind: item (id), energy (1), health (N), extra (the site gives one more), less (A1), site (A2), coins (N); unparsed => ['?', text]. */
function charge_says(array $p): array
{
    $fx = (string)$p['effect'];
    switch ($p['family']) {
        case 'A1': return preg_match('/\b(1 less energy|costs? no energy|costs 1 less)\b/', $fx) ? ['less', 1] : ['?', $fx];
        case 'A2': return ['site', 0];
        case 'A4': return preg_match('/\b(\d+|a) coins?\b/', $fx, $m) ? ['coins', $m[1] === 'a' ? 1 : (int)$m[1]] : ['?', $fx];
    }
    if (preg_match('/\(([a-z0-9]+(?:-[a-z0-9]+)*)\)/', $fx, $m)) return ['item', item_id_by_slug($m[1]), $m[1]];
    if (preg_match('/heals (\d+) health/', $fx, $m)) return ['health', (int)$m[1]];
    if (preg_match('/\b1 (more )?energy\b/', $fx)) return ['energy', 1];
    if (preg_match('/\bone extra\b/', $fx)) return ['extra', 1];
    return ['?', $fx];
}

$flag = [];                 // key => [why...] (reachability / text)
$bad = [];                  // key => [why...] (firing)
$earn = [];                 // key => [why...] (cannot be earned; does not stop the firing checks)
$tested = 0;
$note = function (array &$to, string $key, string $why) use (&$PASS): void { $to[$key][] = $why . $PASS; };
foreach ([['1', $catOn, $rows, ''], ['0', $catOff, $rowsOff, ' [as stop_perks.txt has it, stop_jobs_on 0]']] as [$jobsOn, $latchCat, $passRows, $PASS]) {
setg('stop_jobs_on', $jobsOn); mark_held($uid, true);
foreach ($passRows as $key => $p) {
    $trig = (string)($p['scope']['trig'][0] ?? '');
    $fam = $p['family'];
    $loc = (int)$p['loc_id'];
    $scope = $p['scope'];
    unset($scope['trig']);
    $hereKeys = array_values(array_intersect(['at', 'from', 'to'], array_keys($scope)));
    $isStop = in_array($trig, MARK_TRIG_STOP, true);
    $isWalk = in_array($trig, MARK_TRIG_WALKS, true) || $trig === 'coin_on_a_road_walk';
    $says = charge_says($p);

    // ---- 1. reachable, and the text says what the code does
    if (!isset(TRIG_SITE_KEYS[$trig])) { $note($flag, $key, "trigger $trig has no game site"); continue; }
    foreach (array_keys($scope) as $k) if (!in_array($k, ['after'], true) && !in_array($k, $hereKeys, true) && !in_array($k, TRIG_SITE_KEYS[$trig], true) && !in_array($k, ['we', 'dp', 'se'], true)) $note($flag, $key, "scope key $k is not passed by the $trig site");
    $placeNeeded = ($isStop && !isset($scope['region'])) || ($isWalk && !isset($scope['region']) && !isset($scope['after']) && $trig !== 'coin_on_a_road_walk') || $hereKeys || $fam === 'A4' && $isStop && !isset($scope['region']);
    if ($placeNeeded && $loc < 1) $note($flag, $key, 'its stop is not on the map (no location id)');
    elseif ($loc < 1 && setting('world_v2_open') === '1') $note($earn, $key, "its stop ({$p['stop']}) is not on the map: no gnome can earn it (it is still fired below)");   // World v2 adds Cattailmere and Granitegate; this install may have it off
    if (isset($scope['region']) && $loc > 0 && $isStop && mark_region_code((int)q_val('SELECT region_id FROM locations WHERE id = ?', [$loc])) !== $scope['region'][0]) $note($flag, $key, 'its stop is not in its region ' . $scope['region'][0]);
    if ($says[0] === '?') $note($flag, $key, "the effect text names no payout the code knows: {$says[1]}");
    if ($says[0] === 'item' && $says[1] < 1) $note($flag, $key, "the item ({$says[2]}) does not exist");
    if ($says[0] === 'coins' && $says[1] !== max(1, (int)$p['size'])) $note($flag, $key, "text says {$says[1]} coins, size pays " . max(1, (int)$p['size']));
    // where its site can happen: an act of its kind at the stop (or in its region), a shop at the stop (or in its region, or anywhere)
    $places = $loc > 0 && !isset($scope['region']) && ($isStop || $hereKeys) ? [$loc]
        : (isset($scope['region']) ? array_map('intval', q('SELECT l.id FROM locations l JOIN regions r ON r.id = l.region_id WHERE r.code = ?', [$scope['region'][0]])->fetchAll(PDO::FETCH_COLUMN)) : null);
    if (isset(ACT_TRIGS[$trig])) {
        $w = ACT_TRIGS[$trig] !== '' ? [ACT_TRIGS[$trig]] : mark_charge_words($p, $trig);
        $acts = []; foreach ($places ?? array_map('intval', q("SELECT id FROM locations WHERE kind IN ('village', 'market', 'haven')")->fetchAll(PDO::FETCH_COLUMN)) as $l) $acts = array_merge($acts, acts_at($l));
        if (!acts_fit($acts, $w, $key === 'samovar_never_cold' || $fam === 'A1')) $note($flag, $key, 'no ' . ($w ? implode('/', $w) . ' ' : '') . 'act' . ($fam === 'A1' ? ' that costs energy' : '') . ' at ' . ($places === null ? 'any stop' : (count($places) === 1 ? 'its stop' : 'a stop of its region')));
    }
    if (in_array($trig, SHOP_TRIGS, true) && !q_val('SELECT 1 FROM shops WHERE open = 1' . ($places === null ? '' : ' AND location_id IN (' . implode(',', $places ?: [0]) . ')')))
        $note($flag, $key, 'no open shop ' . ($places === null ? 'anywhere' : (count($places) === 1 ? 'at its stop' : 'in its region')));
    if (!empty(array_filter($flag[$key] ?? [], fn($w) => $PASS === '' || str_ends_with($w, $PASS)))) continue;

    // ---- the context its scope names
    $ctx = [];
    $buySite = null;
    $off = [];             // name => ctx that breaks one scope key ([] = skip), or a callable run before the check (after=)
    $L = $loc > 0 ? mark_ctx_loc($loc) : [];
    $restLog = null;
    if ($isWalk) {
        if (isset($scope['region'])) {
            $road = $roadIn($scope['region'][0], $scope['land'] ?? []);
            if (!$road) { $note($flag, $key, 'no road in ' . $scope['region'][0] . (isset($scope['land']) ? ' with a ' . implode('/', $scope['land']) . ' end' : '')); continue; }
            $ctx = mark_ctx_walk($road[0], $road[1]);
            if (isset($scope['land'])) { $nl = $roadIn($scope['region'][0], $scope['land'], true); if ($nl) $off['land (a road of the region with no such end)'] = mark_ctx_walk($nl[0], $nl[1]); }
        } else {
            $road = $loc > 0 ? $roadAt($loc) : null;
            if (!$road) { $note($flag, $key, 'its stop has no road'); continue; }
            $ctx = in_array('to', $hereKeys, true) && !in_array('from', $hereKeys, true) ? mark_ctx_walk($road[1], $road[0]) : mark_ctx_walk($road[0], $road[1]);
            if (!isset($scope['after']) && $trig !== 'coin_on_a_road_walk') {
                [$xa, $xb] = $elsewhere($loc);
                $off['place (a walk that does not touch the stop)'] = mark_ctx_walk($xa, $xb);
                if ($hereKeys === ['from']) $off['from (a walk that ends there instead)'] = mark_ctx_walk($road[1], $road[0]);
                if ($hereKeys === ['to']) $off['to (a walk that starts there instead)'] = mark_ctx_walk($road[0], $road[1]);
            }
        }
        if (isset($scope['after'])) $restLog = $loc;
        if (isset($scope['region'])) $off['region'] = ['region' => 'XX'] + $ctx;
    } elseif (in_array($trig, ['first_buy_at_the_stops_stall', 'first_food_bought_in_a_shop'], true)) {   // the site: world.php buy -> mark_buy_charges (one extra of the thing)
        $cat = str_contains(strtolower($p['effect']), 'seed') ? 'seed' : 'food';
        $shopId = (int)q_val('SELECT id FROM shops WHERE open = 1' . (isset($scope['region']) ? ' AND location_id IN (SELECT l.id FROM locations l JOIN regions r ON r.id = l.region_id WHERE r.code = ?)' : '') . ' ORDER BY id LIMIT 1', isset($scope['region']) ? [$scope['region'][0]] : []);
        $buyItem = (int)q_val('SELECT id FROM items WHERE category = ? AND max_stack <> 1 ORDER BY id LIMIT 1', [$cat]);
        $wrongItem = (int)q_val("SELECT id FROM items WHERE category = 'decor' ORDER BY id LIMIT 1");
        $ctx = mark_ctx_shop($shopId, $buyItem);
        if (isset($scope['region'])) { $xs = (int)q_val('SELECT s.id FROM shops s JOIN locations l ON l.id = s.location_id JOIN regions r ON r.id = l.region_id WHERE r.code <> ? ORDER BY s.id LIMIT 1', [$scope['region'][0]]); $off['region (a shop of another region)'] = mark_ctx_shop($xs, $buyItem); }
        $buySite = [$shopId, $buyItem, $cat, $wrongItem];
    } elseif ($isStop) {
        $ctx = $L;
        if (!isset($scope['region'])) { [$xa] = $elsewhere($loc); $off['at (another stop)'] = mark_ctx_loc($xa) + ['at' => $xa]; }
    } else {
        $ctx = $hereKeys ? ['region' => (string)$p['region']] : [];
        if ($hereKeys) $off['here (another region: ' . implode(',', $hereKeys) . '=here means its region here)'] = ['region' => 'XX'];
    }
    foreach ($scope as $k => $vals) {
        if (in_array($k, ['after', 'at', 'from', 'to'], true)) continue;
        if (!isset($ctx[$k]) || ($k !== 'region' && !array_intersect((array)$ctx[$k], $vals))) $ctx[$k] = $k === 'region' ? $vals[0] : [$vals[0]];
        if ($k === 'region') { $off['region'] ??= ['region' => 'XX'] + $ctx; continue; }
        if (!isset($off[$k])) $off[$k] = [$k => ['__none__']];
    }
    $words = mark_charge_words($p, $trig);
    if ($words) { $ctx['kind'] = $words[0]; $off['act kind / stat (' . implode(',', $words) . ')'] = ['kind' => '__none__', 'slug' => '']; }
    foreach ($off as $n => $o) if (is_array($o) && $o) $off[$n] = $o + $ctx;   // the one key wrong, the rest as before
    if ($fam === 'A4' && $isStop && !isset($scope['region']) && !isset($off['at (another stop)'])) { [$xa] = $elsewhere($loc); $off['at (another stop)'] = mark_ctx_loc($xa) + ['at' => $xa] + $ctx; }
    if (isset($scope['after'])) $off['after (no rest there first)'] = 'norest';

    // ---- 2. + 3. fire it
    $tested++;
    if (getenv('CHROWS_V')) echo "   $key [$fam $trig] pays " . json_encode($says) . ' ctx ' . json_encode($ctx) . ' off: ' . implode(' | ', array_keys($off)) . "\n";   // CHROWS_V=1: what each row is tested with
    $reset(); $latch($key);
    q('UPDATE users SET coins = 1000, energy = 1, hp = ?, hp_at = NULL WHERE id = ?', [max(1, hp_max($u()) - 9), $uid]);
    $GLOBALS['CURRENT_USER'] = $u();
    if ($says[0] === 'item') q('DELETE FROM user_items WHERE user_id = ? AND item_id = ?', [$uid, $says[1]]);
    $rest = function () use ($uid, $restLog): void {
        if (!$restLog) return;
        q("DELETE FROM stop_log WHERE user_id = ? AND visit_key = 'chrows'", [$uid]);
        db_insert('stop_log', ['user_id' => $uid, 'location_id' => $restLog, 'visit_key' => 'chrows', 'day' => gclock_my_date(), 'act' => 'soak', 'kind' => 'rest', 'note' => '', 'at' => now()]);
    };
    $ready = fn(array $c) => array_column(mark_charges_ready($uid, $trig, $c), 'key');
    $coinsNow = fn() => (int)q_val('SELECT coins FROM users WHERE id = ?', [$uid]);
    // off: each scope key wrong, nothing fires and nothing is used
    foreach ($off as $n => $o) {
        if ($o === 'norest') { $got = $fam === 'A4' ? mark_coins_on($uid, $trig, $ctx) : count($ready($ctx)); }
        else { $rest(); $got = $fam === 'A4' ? mark_coins_on($uid, $trig, $o) : count($ready($o)); q("DELETE FROM stop_log WHERE user_id = ? AND visit_key = 'chrows'", [$uid]); }
        if ($got) $note($bad, $key, "fires with $n wrong");
    }
    if ($used($key)) $note($bad, $key, 'the off checks used it up');
    $rest();
    if ($trig === 'coin_on_a_road_walk') {   // pebble_in_the_boot: not a daily charge but a 1 in 20 roll per finished walk (seeded by the walk id), in the shared A4 day ceiling
        $hit = $miss = 0; $n = 0;
        for ($w = 1; $w <= 2000; $w++) if (hollow_unit('roadcoin|' . $uid . '|' . $w . '|' . $key) < 0.05) { $n++; if (!$hit) $hit = $w; } elseif (!$miss) $miss = $w;
        if ($n < 60 || $n > 140) $note($bad, $key, "rolls $n coins in 2000 walks (1 in 20 is about 100)");
        $c0 = $coinsNow();
        if (mark_coins_on($uid, $trig, $ctx + ['walk_id' => $miss]) !== 0) $note($bad, $key, 'a walk whose roll misses pays');
        if (mark_coins_on($uid, $trig, $ctx + ['walk_id' => $hit]) !== 1 || $coinsNow() !== $c0 + 1) $note($bad, $key, 'a walk whose roll hits does not pay exactly 1 coin');
        if (mark_coins_on($uid, $trig, $ctx + ['walk_id' => $hit]) !== 1) $note($bad, $key, 'the same walk rolls differently a second time');
        $give = 0; foreach (range(1, 20) as $i) $give += mark_coins_on($uid, $trig, $ctx + ['walk_id' => $hit]);
        if ((int)q_val("SELECT used FROM stop_mark_use WHERE user_id = ? AND perk_key = 'a4'", [$uid]) !== MARK_A4_CEILING) $note($bad, $key, 'the A4 day ceiling (' . MARK_A4_CEILING . ') does not hold');
    } elseif ($fam === 'A4') {
        if ($ready($ctx)) $note($bad, $key, 'an A4 row is taken as an A1-A3 charge');
        $c0 = $coinsNow();
        $g1 = mark_coins_on($uid, $trig, $ctx);
        if ($g1 !== $says[1] || $coinsNow() !== $c0 + $says[1]) $note($bad, $key, "pays $g1 coins (coins " . ($coinsNow() - $c0) . "), its text says {$says[1]}");
        if (mark_coins_on($uid, $trig, $ctx) !== 0) $note($bad, $key, 'pays twice in a game day');
        if ($used($key) !== 1) $note($bad, $key, 'not used up for the day');
        $sleep(); $GLOBALS['CURRENT_USER'] = $u(); $rest();
        if (mark_coins_on($uid, $trig, $ctx) !== $says[1]) $note($bad, $key, 'does not pay again the next game day');
    } else {
        $r1 = $ready($ctx);
        if ($r1 !== [$key]) { $note($bad, $key, 'does not fit the context its scope names (ready: ' . json_encode($r1) . ', ctx ' . json_encode($ctx) . ')'); continue; }
        if ($fam === 'A1') {   // the site takes 1 energy off the cost, and an A1 that would save nothing is not spent
            $rd = mark_charges_ready($uid, $trig, $ctx);
            if (mark_charge_energy($rd, 3) !== 2) $note($bad, $key, 'a cost of 3 is not 2');
            $rd = mark_charges_ready($uid, $trig, $ctx);
            mark_charge_energy($rd, 0);
            if ($rd) $note($bad, $key, 'kept on a free act (would be spent for nothing)');
        }
        $before = ['item' => $says[0] === 'item' ? $qty($says[1]) : 0, 'energy' => (int)$u()['energy'], 'hp' => hp_get($u())[0]];
        if ($buySite) {   // the shop site: the wrong kind of thing gets nothing and keeps the charge; the right one gets exactly one extra
            [$sh, $bi, $bc, $wi] = $buySite;
            if (mark_buy_charges($uid, $sh, $wi, 'decor', 'x') !== '' || $used($key)) $note($bad, $key, "a decor buy takes the charge (its text names $bc)");
            $q0 = $qty($bi);
            $ln = mark_buy_charges($uid, $sh, $bi, $bc, 'x');
            if ($qty($bi) !== $q0 + 1 || $ln === '') $note($bad, $key, "a $bc buy gets " . ($qty($bi) - $q0) . ' extra, its text says one');
            if ($used($key) !== 1) $note($bad, $key, 'not used up for the day (stop_mark_use)');
            if (mark_buy_charges($uid, $sh, $bi, $bc, 'x') !== '') $note($bad, $key, 'a second buy that day gets one extra too');
            $sleep(); $GLOBALS['CURRENT_USER'] = $u();
            if (mark_buy_charges($uid, $sh, $bi, $bc, 'x') === '') $note($bad, $key, 'no extra the next game day');
            goto marks_off;
        }
        if ($trig === 'first_gift_to_the_stops_folk' && (!mark_charge_item_ok($p, 'produce') || mark_charge_item_ok($p, 'seed'))) $note($bad, $key, 'the gift filter does not follow its text (a crop)');
        $t1 = mark_charges_fire($uid, $trig, $ctx);
        if (array_column($t1, 'key') !== [$key]) { $note($bad, $key, 'fire took ' . json_encode(array_column($t1, 'key'))); continue; }
        $line = (string)$t1[0]['line'];
        switch ($says[0]) {
            case 'item': if ($qty($says[1]) !== $before['item'] + 1 || $line === '') $note($bad, $key, "gives " . ($qty($says[1]) - $before['item']) . " × {$says[2]}, its text says 1"); break;
            case 'energy': if ((int)$u()['energy'] !== $before['energy'] + 1) $note($bad, $key, 'gives ' . ((int)$u()['energy'] - $before['energy']) . ' energy, its text says 1'); break;
            case 'health': if (hp_get($u())[0] !== $before['hp'] + $says[1]) $note($bad, $key, 'heals ' . (hp_get($u())[0] - $before['hp']) . ", its text says {$says[1]}"); break;
            default: if ($line !== '') $note($bad, $key, "the site pays ({$says[0]}) but the charge also gave: $line");
        }
        if ($used($key) !== 1) $note($bad, $key, 'not used up for the day (stop_mark_use)');
        if ($ready($ctx) || mark_charges_fire($uid, $trig, $ctx)) $note($bad, $key, 'fires twice in a game day');
        $sleep(); $GLOBALS['CURRENT_USER'] = $u(); $rest();
        if (array_column(mark_charges_fire($uid, $trig, $ctx), 'key') !== [$key]) $note($bad, $key, 'does not fire again the next game day');
    }
    // marks off: nothing fires, nothing is written
    marks_off:
    $sleep(); $GLOBALS['CURRENT_USER'] = $u(); $rest();
    setg('stop_marks_open', '0');
    $n0 = $used($key) + (int)q_val("SELECT COUNT(*) FROM stop_mark_use WHERE user_id = ? AND perk_key = 'a4'", [$uid]);
    $c0 = $coinsNow();
    $got = $fam === 'A4' ? mark_coins_on($uid, $trig, $ctx + ['walk_id' => 1]) : count(mark_charges_fire($uid, $trig, $ctx));
    if ($got || $coinsNow() !== $c0 || $used($key) + (int)q_val("SELECT COUNT(*) FROM stop_mark_use WHERE user_id = ? AND perk_key = 'a4'", [$uid]) !== $n0) $note($bad, $key, 'fires with lasting marks off');
    setg('stop_marks_open', '1');
}
}
setg('stop_jobs_on', '1'); $latchCat = $catOn; $cat = $catOn; $PASS = '';
$reset();
q('UPDATE users SET location_id = ?, coins = 100000, energy = 50, hp = NULL, hp_at = NULL WHERE id = ?', [$naTown, $uid]);
setg('stop_marks_open', '0');

$open = 0;
foreach ($rows as $key => $p) {
    $why = array_merge($flag[$key] ?? [], $bad[$key] ?? [], $earn[$key] ?? []);
    if (isset(KNOWN_OPEN[$key])) {
        if (!$why) ok("$key passes now: remove it from KNOWN_OPEN", false);
        else { $open++; echo "open $key: " . implode('; ', $why) . ' [' . KNOWN_OPEN[$key] . "]\n"; }
        continue;
    }
    if ($why) ok("$key ({$p['family']}, {$p['scope']['trig'][0]})", false, implode('; ', $why));
}
$all = count($rows) + count($rowsOff);
ok("every row fired, once a game day, paid what its text says and stayed off with each scope key wrong ($tested of $all rows fired: " . count($rows) . ' as they read with stop jobs on, ' . count($rowsOff) . ' as they were)', $tested + count(array_diff_key($flag, KNOWN_OPEN)) + $open >= $all && $tested > 28 + count($rowsOff));
echo "rows tested: $tested of $all; open (KNOWN_OPEN): $open\n";
$finished = true;
echo $fails ? "$fails FAILED\n" : "all ok\n";
exit($fails ? 1 : 0);
