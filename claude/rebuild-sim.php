<?php
declare(strict_types=1);
/**
 * Rebuild the area: read-only simulation (claude/plan-rebuild-final.md section 11, task 4). No game code is loaded or changed: this opens an
 * installed game's SQLite file READ ONLY and reads the data files (repair_needs.txt, region_locals.txt). Expected values, no randomness.
 * Usage: php claude/rebuild-sim.php GAME_DIR > claude/rebuild-sim.txt      (GAME_DIR = a walk.sh install: game/ with data/game.sqlite)
 *
 * Model (est = an assumption, said in the output):
 *  - Game day 06:00-22:00 = 960 min. Energy a day = max energy at the gnome's level (10 + 5 x (level - 1)); a night's sleep fills it.
 *  - A stop visit (Repairs first, the times of section 3): the answer act mend_board (2 energy, 45 min, 12 x 150% + 2 variety = 20 points while
 *    Repairs < 60, then a 2-energy check: 12 + 2 = 14) and a second Repairs act (1 energy, 30 min, 50% of 9 + 2 = 6). Walking to the next stop:
 *    2 trail sections, 20 min, 4 energy (est). = 95 min, 7 energy, 26 (or 20) points. Old times (no crates, before 2.9.90): 15 min an act = 50 min.
 *  - Crate goods are gathered at the stops of the area: one try = 10 min, 1 energy; the find is picked by the GATHER_RARITY weights (common 60,
 *    uncommon 30, rare 15) among the finds of that landscape for that tool at the tool tier of the gnome's level (Worn 3, Sturdy 12, Fine 28);
 *    2.5 items a find (sleep-days). Best landscape of the area's zones. Plank: 1 log each (2 logs give 2) + 7.5 min, 1 energy (craft 15 per craft).
 *    Built = planks. Meal: 40 min, 2 energy each (est: cook + garden, not simulated).
 *  - The gnome plays greedy on Rebuild %: each choice is the visit or crate with the best Rebuild gain per minute. Free crates: 4 in the Maplewold
 *    (tier 1 rows), none in later areas (used up). The home village (Maplewold) uses the tier 1 row and floors at 500.
 *  - Level: the area's entry level (regions.min_level). A zone is reached from its world v2 floor (band floor + 3 a zone). A gate whose finds need a
 *    better tool, or grow only in a later zone, waits for that level (said in the table).
 */

$GAME = rtrim($argv[1] ?? '', '/');
if ($GAME === '' || !is_file($GAME . '/data/game.sqlite')) { fwrite(STDERR, "usage: php claude/rebuild-sim.php GAME_DIR (an installed game)\n"); exit(2); }
$db = new PDO('sqlite:' . $GAME . '/data/game.sqlite', null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC, PDO::SQLITE_ATTR_OPEN_FLAGS => PDO::SQLITE_OPEN_READONLY]);
$Q = function (string $sql, array $a = []) use ($db): array { $s = $db->prepare($sql); $s->execute($a); return $s->fetchAll(); };
$V = function (string $sql, array $a = []) use ($Q) { $r = $Q($sql, $a); return $r ? reset($r[0]) : null; };
$D = $GAME . '/includes/data/';

const DAY = 960;
const TIER_OF = ['NA' => 1, 'CA' => 2, 'NWE' => 2, 'CB' => 3, 'SA' => 3, 'SE' => 3, 'EE' => 3, 'MENA' => 4, 'CSA' => 4, 'WCA' => 4, 'ESA' => 4, 'EA' => 5, 'SEA' => 5, 'OC' => 5];
const RARITY = ['common' => [1, 60], 'uncommon' => [2, 30], 'rare' => [3, 15]];
const TOOL_LEVEL = [1 => 3, 2 => 12, 3 => 28];
const LOGS = ['pine-log', 'birch-log', 'driftwood', 'palm-trunk'];
const MEAL_MIN = 40;
const NA_ZONES = [1 => 1, 2 => 4, 3 => 7, 4 => 11, 5 => 8, 6 => 12];   // WORLD_V2_NA_ZONES floors (world_v2.php)
const V2_FLOOR = ['NA' => 1, 'CA' => 15, 'NWE' => 15, 'CB' => 25, 'SA' => 25, 'SE' => 25, 'EE' => 25, 'MENA' => 35, 'CSA' => 35, 'WCA' => 35, 'ESA' => 35, 'EA' => 45, 'SEA' => 45, 'OC' => 45];

/** A zone's level floor: world v2 (the Maplewold's own table; elsewhere the band floor + 3 a zone), never under the area's level. */
function zone_floor(string $code, int $z, int $entry): int
{
    if ($code === 'NA') return max($entry, NA_ZONES[$z] ?? 1);
    return max($entry, (V2_FLOOR[$code] ?? $entry) + 3 * (max(1, min(4, $z)) - 1));
}

// ---------------------------------------------------------------- data
$needs = ['T' => [], 'R' => []];
foreach (file($D . 'repair_needs.txt', FILE_IGNORE_NEW_LINES) as $l) {
    $x = array_map('trim', explode('|', $l));
    if (count($x) < 4 || !in_array($x[0], ['T', 'R'], true)) continue;
    $n = [];
    foreach (explode(',', $x[3]) as $p) { [$t, $q] = explode(':', $p); $n[$t] = (int)$q; }
    $needs[$x[0]][$x[0] === 'T' ? (int)$x[1] : $x[1]][(int)$x[2]] = $n;
}
$locals = [];
foreach (file($D . 'region_locals.txt', FILE_IGNORE_NEW_LINES) as $l) { $x = array_map('trim', explode('|', $l)); if (count($x) >= 3 && $x[0] !== '' && $x[0][0] !== '#') $locals[$x[0]] = [$x[1], $x[2]]; }
$gath = [];
foreach ($Q('SELECT i.slug, i.name, i.base_price, g.landscapes, g.tool, g.rarity FROM gatherables g JOIN items i ON i.id = g.item_id WHERE g.active = 1') as $g) $gath[$g['slug']] = $g;
$price = fn(string $slug) => (int)($V('SELECT base_price FROM items WHERE slug = ?', [$slug]) ?? 0);
$mealPrice = (int)($V("SELECT MIN(i.base_price) FROM recipes r JOIN items i ON i.id = r.output_item_id WHERE r.category = 'cooking' AND r.tier IN ('meal', 'feast') AND i.base_price > 0") ?? 30);
$mealKinds = (int)($V("SELECT COUNT(*) FROM recipes WHERE category = 'cooking' AND tier IN ('meal', 'feast')") ?? 0);
$home = (int)($V("SELECT home_village_id FROM users WHERE username = 'sprout'") ?? 0);

$regions = [];
foreach ($Q('SELECT id, code, gnomish_name FROM regions ORDER BY id') as $r) {
    if (!isset(TIER_OF[$r['code']])) continue;
    $vil = $Q("SELECT l.id, l.landscape, z.zone_num FROM locations l LEFT JOIN zones z ON z.id = l.zone_id WHERE l.region_id = ? AND l.kind = 'village' ORDER BY l.id", [$r['id']]);
    $zones = $Q('SELECT zone_num, landscape, difficulty FROM zones WHERE region_id = ? ORDER BY zone_num', [$r['id']]);
    $entry = max(1, (int)$V('SELECT min_level FROM regions WHERE id = ?', [$r['id']]));   // the area's recommended level (progression.php)
    $lv = [];   // each zone's level floor (world v2 bands, world_v2_zone_levels: copied, not loaded)
    foreach ($zones as $z) $lv[(int)$z['zone_num']] = zone_floor($r['code'], (int)$z['zone_num'], $entry);
    $regions[$r['code']] = ['name' => $r['gnomish_name'], 'vil' => $vil, 'zones' => $zones, 'zlv' => $lv, 'entry' => $entry];
}

// ---------------------------------------------------------------- gathering
/** Expected [minutes, energy] for one unit of a find in an area at a tool tier; null = cannot. $zmax: only zones the gnome can reach. */
function unit_cost(array $gath, array $reg, string $slug, int $tier, int $level): ?array
{
    $g = $gath[$slug] ?? null;
    if (!$g || RARITY[$g['rarity']][0] > $tier) return null;
    $best = null;
    foreach ($reg['zones'] as $z) {
        if (($reg['zlv'][(int)$z['zone_num']] ?? 999) > $level) continue;
        $land = $z['landscape'];
        $lands = fn($x) => $x['landscapes'] === 'any' || in_array($land, array_map('trim', explode(',', $x['landscapes'])), true);
        if (!$lands($g)) continue;
        $tot = 0;
        foreach ($gath as $o) if ($o['tool'] === $g['tool'] && $lands($o) && RARITY[$o['rarity']][0] <= $tier) $tot += RARITY[$o['rarity']][1];
        $p = RARITY[$g['rarity']][1] / max(1, $tot);
        $tries = 1 / ($p * 2.5);
        $c = [10 * $tries, $tries];
        if ($best === null || $c[0] < $best[0]) $best = $c;
    }
    return $best;
}
function tool_tier_at(int $level): int { return $level >= 28 ? 3 : ($level >= 12 ? 2 : ($level >= 3 ? 1 : 0)); }

/** [minutes, energy, petals, blocked-until-level] of one crate (token => qty) in an area for a gnome of $level. */
function crate_cost(array $gath, array $reg, array $loc2, array $crate, int $level, callable $price, int $mealPrice): array
{
    $min = $en = $pet = 0; $need = 0;
    $cheapest = function (array $rar) use ($gath, $reg, $level): array {   // [min, en, price, level needed] of the cheapest-in-time find of these rarities
        $best = null;
        $lvs = array_unique(array_merge([$level], array_values($reg['zlv']), [3, 12, 28, 45])); sort($lvs);
        foreach ($lvs as $lv) {
            if ($lv < $level) continue;
            $tier = tool_tier_at(max($level, $lv));
            foreach ($gath as $s => $g) {
                if (!in_array($g['rarity'], $rar, true)) continue;
                $c = unit_cost($gath, $reg, $s, $tier, max($level, $lv));
                if ($c && ($best === null || $c[0] < $best[0])) $best = [$c[0], $c[1], (int)$g['base_price'], max($level, $lv)];
            }
            if ($best) return $best;
        }
        return [INF, INF, 0, 99];
    };
    foreach ($crate as $tok => $q) {
        if ($tok === 'a' || $tok === 'b') {
            $slug = $loc2[$tok === 'a' ? 0 : 1];
            $u = null; $lvNeed = $level;
            foreach (array_unique(array_merge([$level], array_values($reg['zlv']), [3, 12, 28, 45])) as $lv) { if ($lv < $level) continue; $u = unit_cost($gath, $reg, $slug, tool_tier_at(max($level, $lv)), max($level, $lv)); if ($u) { $lvNeed = max($level, $lv); break; } }
            if (!$u) return [INF, INF, 0, 99];
            $min += $q * $u[0]; $en += $q * $u[1]; $pet += $q * (int)$gath[$slug]['base_price']; $need = max($need, $lvNeed);
        } elseif ($tok === 'built') {
            $b = null;
            foreach (LOGS as $s) { $u = unit_cost($gath, $reg, $s, max(1, tool_tier_at($level)), max($level, 3)); if ($u && ($b === null || $u[0] < $b[0])) $b = $u; }
            if (!$b) foreach (LOGS as $s) { $u = unit_cost($gath, $reg, $s, max(1, tool_tier_at($level)), 99); if ($u && ($b === null || $u[0] < $b[0])) $b = $u; }
            if (!$b) return [INF, INF, 0, 99];
            $min += $q * ($b[0] + 7.5); $en += $q * ($b[1] + 1); $pet += $q * $price('timber-plank');
        } elseif ($tok === 'fine' || $tok === 'rare') {
            $c = $cheapest($tok === 'fine' ? ['uncommon', 'rare'] : ['rare']);
            $min += $q * $c[0]; $en += $q * $c[1]; $pet += $q * $c[2]; $need = max($need, $c[3]);
        } elseif ($tok === 'meal') {
            $min += $q * MEAL_MIN; $en += $q * 2; $pet += $q * $mealPrice;
        }
    }
    return [$min, $en, $pet, $need];
}

// ---------------------------------------------------------------- Rebuild % (section 6.1) and the greedy player
function w(int $bar, bool $latched, bool $homeV): int
{
    $x = $latched ? 1000 : ($bar >= 34 ? 500 + intdiv(400 * ($bar - 34), 65) : intdiv(500 * $bar, 34));
    return $homeV ? max(500, $x) : $x;
}

/** Days to B 15 / 50 / 100 (in days, fractional by minutes) for one area. $crates false = no gates; $old = old act times. */
function simulate(string $code, array $reg, array $plans, array $costs, int $level, bool $crates, bool $old, int $home, int $free): array
{
    $E = 10 + 5 * ($level - 1);
    $visitMin = $old ? 15 + 15 + 20 : 45 + 30 + 20;
    $N = count($reg['vil']);
    $st = [];
    foreach ($reg['vil'] as $v) $st[(int)$v['id']] = ['bar' => 0, 'paid' => 0, 'bank' => 0, 'lat' => false, 'prog' => 0.0, 'home' => (int)$v['id'] === $home];
    $B = function () use (&$st, $N): int { $s = 0; foreach ($st as $x) $s += w($x['bar'], $x['lat'], $x['home']); return intdiv($s, max(1, $N)); };
    $next = function (int $id) use (&$st, $plans): int { foreach (array_keys($plans[$id]) as $g) if ($g > $st[$id]['paid']) return $g; return 0; };
    $hit = [150 => null, 500 => null, 1000 => null];
    $goodsMin = 0.0; $acts = 0; $crN = 0;
    for ($day = 0; $day < 2000 && $hit[1000] === null; $day++) {
        $m = DAY; $e = $E;
        while (true) {
            $best = null;
            foreach ($st as $id => $x) {
                if ($x['lat']) continue;
                $g = $crates ? $next($id) : 0;
                $cap = $g > 0 ? $g - 1 : 100;
                if ($g > 0 && $x['bar'] >= $cap) {   // held: the crate
                    if ($free > 0 && $g === 100 && isset($plans[$id][100]['a']) && count($plans[$id]) === 1) { $st[$id]['paid'] = 100; $free--; continue 2; }
                    [$cm, $ce] = $costs[$id][$g];
                    if (!is_finite($cm)) continue;
                    $left = $cm - $x['prog'];
                    $nb = $x['bar'] + max(1, $x['bank']);
                    $g2 = 0; foreach (array_keys($plans[$id]) as $gg) if ($gg > $g) { $g2 = $gg; break; }
                    $nb = min($g2 > 0 ? $g2 - 1 : 100, $nb);
                    $gain = w($nb, $nb >= 100, $x['home']) - w($x['bar'], false, $x['home']);
                    $rate = $gain / max(1, $left);
                    if ($best === null || $rate > $best[0]) $best = [$rate, 'crate', $id, $left, $ce * $left / max(1, $cm), $nb];
                } else {
                    $pts = ($x['bar'] < 60 ? 20 : 14) + 6;
                    if ($old) $pts = ($x['bar'] < 60 ? 20 : 14) + 6;
                    $nb = min($cap, $x['bar'] + $pts);
                    $gain = w($nb, $nb >= 100, $x['home']) - w($x['bar'], false, $x['home']);
                    $rate = ($gain + 0.01) / $visitMin;
                    if ($best === null || $rate > $best[0]) $best = [$rate, 'visit', $id, $visitMin, 7, $nb, $x['bar'] + $pts - $nb];
                }
            }
            if ($best === null) break;
            [, $kind, $id, $cost, $en] = $best;
            if ($kind === 'visit') {
                if ($m < $cost || $e < $en) break;
                $m -= $cost; $e -= $en; $acts++;
                $st[$id]['bar'] = $best[5]; $st[$id]['bank'] += $best[6];
            } else {
                $use = min($m, $cost); $useE = $en * $use / max(1, $cost);
                if ($use <= 0 || $e < $useE) break;
                $m -= $use; $e -= $useE; $goodsMin += $use;
                $st[$id]['prog'] += $use;
                if ($use < $cost) break;   // the rest of the crate tomorrow
                $g = $next($id);
                $st[$id]['paid'] = $g; $st[$id]['prog'] = 0.0; $crN++;
                $st[$id]['bar'] = $best[5]; $st[$id]['bank'] = 0;
            }
            if ($st[$id]['bar'] >= 100) { $st[$id]['bar'] = 100; $st[$id]['lat'] = true; }
            $b = $B();
            foreach ($hit as $k => $h) if ($h === null && $b >= $k) $hit[$k] = $day + (DAY - $m) / DAY;
        }
    }
    return ['hit' => $hit, 'goods_h' => $goodsMin / 60, 'visits' => $acts, 'crates' => $crN, 'E' => $E];
}

// ---------------------------------------------------------------- run
$out = [];
$o = function (string $s = '') use (&$out) { $out[] = $s; };
$o('# Rebuild the area: simulation (claude/rebuild-sim.php, read only)');
$o('Data: ' . basename($GAME) . ' install, repair_needs.txt, region_locals.txt, gatherables. Expected values, no dice. Model and assumptions: the header of claude/rebuild-sim.php.');
$o('Times: section 3 (2-energy act 45 min, 1-energy 30, walk 20 between stops). Old = 15 min an act, no crates. Days = game days of one focused gnome on that area.');
$o('');
$rows = []; $summary = [];
foreach (TIER_OF as $code => $tier) {
    $reg = $regions[$code] ?? null;
    if (!$reg || !$reg['vil']) continue;
    $loc2 = $locals[$code] ?? ['building-stone', 'rope'];
    $plans = []; $costs = []; $pet = 0; $petStop = 0; $blocked = 0; $gm = 0.0;
    $level = $reg['entry'];
    foreach ($reg['vil'] as $v) {
        $id = (int)$v['id'];
        $isHome = $id === $home;
        $t = $isHome ? 1 : $tier;
        $p = $needs['T'][$t] ?? [];
        if (!$isHome && isset($needs['R'][$code])) foreach ($needs['R'][$code] as $g => $n) $p[$g] = $n;
        if ($isHome) $p = [100 => ['a' => 3]];
        ksort($p);
        $plans[$id] = $p;
        foreach ($p as $g => $crate) {
            $c = crate_cost($GLOBALS['gath'], $reg, $loc2, $crate, $level, $price, $mealPrice);
            $costs[$id][$g] = $c;
            $pet += $c[2]; $gm += is_finite($c[0]) ? $c[0] : 0;
            $blocked = max($blocked, $c[3]);
            if (!$isHome) $petStop = max($petStop, 0);
        }
    }
    $perStop = 0; foreach ($needs['T'][$tier] ?? [] as $g => $crate) if (!isset($needs['R'][$code][$g])) $perStop += crate_cost($gath, $reg, $loc2, $crate, $level, $price, $mealPrice)[2];
    foreach ($needs['R'][$code] ?? [] as $g => $crate) $perStop += crate_cost($gath, $reg, $loc2, $crate, $level, $price, $mealPrice)[2];
    $simLv = max($level, $blocked);
    if ($simLv !== $level) foreach ($plans as $id => $p) foreach ($p as $g => $crate) $costs[$id][$g] = crate_cost($gath, $reg, $loc2, $crate, $simLv, $price, $mealPrice);
    $free = $code === 'NA' ? 4 : 0;
    $a = simulate($code, $reg, $plans, $costs, $simLv, true, false, $home, $free);
    $b = simulate($code, $reg, $plans, $costs, $simLv, false, false, $home, 0);
    $c = simulate($code, $reg, $plans, $costs, $simLv, false, true, $home, 0);
    $f = fn($x) => $x === null ? 'n/a' : number_format($x, 1);
    $rows[] = sprintf('| %s %s | %d | %d | L%d%s | %s / %s / %s | %s / %s / %s | %s / %s / %s | %d | %d | %.1f h |', $code, $reg['name'], $tier, count($reg['vil']), $level,
        $simLv !== $level ? ' (L' . $simLv . ' for tools)' : '', $f($a['hit'][150]), $f($a['hit'][500]), $f($a['hit'][1000]), $f($b['hit'][150]), $f($b['hit'][500]), $f($b['hit'][1000]),
        $f($c['hit'][150]), $f($c['hit'][500]), $f($c['hit'][1000]), $perStop, $pet, $a['goods_h']);
    $summary[$code] = [$tier, $a['hit'][1000], $b['hit'][1000], $pet, $perStop, $a['goods_h']];
}
$o('## 1. Game days to Rebuild 15% / 50% / 100% per area, and goods');
$o('| Area | Tier | Villages | Entry level | Crates, new times | No crates, new times | No crates, old times | Petals of goods per stop | Petals of goods, area | Hours gathering crates |');
$o('|---|---|---|---|---|---|---|---|---|---|');
foreach ($rows as $r) $o($r);
$o('- Per stop = one non-home village of the tier (all its gates). Area = every village (Maplewold home village: 3 Birch Log). Prices: item base_price (what the goods sell for).');
$o('- "L28 for tools": a gate asks a find that needs a better tool than the entry level has; the area is simulated at that level.');
$o('');
$by = [];
foreach ($summary as $code => [$t, $d1, $d0, $p]) $by[$t][] = [$d1, $d0, $p];
$o('## 2. Per tier (mean of its areas)');
$o('| Tier | Days to 100%, crates | Days to 100%, no crates | Crate delay | Petals of goods per area |');
$o('|---|---|---|---|---|');
foreach ($by as $t => $xs) {
    $m = fn(int $i) => array_sum(array_column($xs, $i)) / count($xs);
    $o(sprintf('| %d | %.1f | %.1f | +%.0f%% | %d |', $t, $m(0), $m(1), 100 * ($m(0) / max(0.1, $m(1)) - 1), $m(2)));
}
$o('');

// Coralscatter: rare and meal supply
$oc = $regions['OC'];
$nOC = count($oc['vil']);
$rareNeed = ($needs['R']['OC'][100]['rare'] ?? 0) * $nOC; $mealNeed = ($needs['R']['OC'][100]['meal'] ?? 0) * $nOC; $fineNeed = (($needs['R']['OC'][67]['fine'] ?? 0) + ($needs['R']['OC'][100]['fine'] ?? 0)) * $nOC;
$o('## 3. Coralscatter: rare and meal supply');
$o(sprintf('- Needed for the whole area (%d villages): %d rare finds, %d uncommon-or-rare finds, %d home-cooked meals, %d building materials, %d Coir Fibre, %d Spiral Shell.', $nOC, $rareNeed, $fineNeed, $mealNeed,
    (($needs['R']['OC'][67]['built'] ?? 0) + ($needs['R']['OC'][100]['built'] ?? 0)) * $nOC, ($needs['R']['OC'][34]['a'] ?? 0) * $nOC, ($needs['R']['OC'][67]['b'] ?? 0) * $nOC));
$lands = array_unique(array_column($oc['zones'], 'landscape'));
$rares = [];
foreach ($gath as $s => $g) {
    if ($g['rarity'] !== 'rare') continue;
    $gl = array_map('trim', explode(',', $g['landscapes']));
    if ($g['landscapes'] !== 'any' && !array_intersect($gl, $lands)) continue;
    $u = unit_cost($gath, $oc, $s, 3, 99);
    if ($u) $rares[] = sprintf('%s (%s, %s, %d Petals, %.0f min each)', $g['name'], $g['tool'], implode('/', array_intersect($gl, $lands) ?: ['any']), $g['base_price'], $u[0]);
}
usort($rares, fn($a, $b) => (int)preg_replace('/.*, (\d+) min each\)$/', '$1', $a) <=> (int)preg_replace('/.*, (\d+) min each\)$/', '$1', $b));
$o('- Rare finds that grow in the Coralscatter zones (' . implode(', ', $lands) . '), with a Fine tool (level 28; the area opens at L' . $oc['entry'] . '): ' . count($rares) . '. Fastest: ' . implode('; ', array_slice($rares, 0, 5)) . '.');
$fast = $rares ? (float)preg_replace('/.*, (\d+) min each\)$/', '$1', $rares[0]) : INF;
$o(sprintf('- %d rare finds at the fastest rate: about %.1f game hours of gathering (%.1f game days if nothing else is done). Rare finds are also bought and traded; not modelled.', $rareNeed, $rareNeed * $fast / 60, $rareNeed * $fast / DAY));
$o(sprintf('- Meals: %d meal or feast recipes in the game; cheapest meal sells for %d Petals. %d meals = about %.1f game hours at %d min each (est), %d Petals of goods.', $mealKinds, $mealPrice, $mealNeed, $mealNeed * MEAL_MIN / 60, MEAL_MIN, $mealNeed * $mealPrice));
$rank = $summary; uasort($rank, fn($x, $y) => $y[3] <=> $x[3]);
$o(sprintf('- Coralscatter goods: %d Petals for the area, %d per stop. Areas by goods: %s.', $summary['OC'][3], $summary['OC'][4], implode(', ', array_map(fn($c) => $c . ' ' . $rank[$c][3], array_keys($rank)))));
$o('');

// Mistmoor and Rainroot {a}
$o('## 4. Mistmoor and Rainroot: is {a} reachable at the area\'s entry level?');
foreach (['NWE', 'SA'] as $code) {
    $reg = $regions[$code];
    $a = $locals[$code][0]; $b = $locals[$code][1];
    foreach ([[$a, '{a}'], [$b, '{b}']] as [$slug, $tag]) {
        $g = $gath[$slug];
        $gl = array_map('trim', explode(',', $g['landscapes']));
        $zs = array_values(array_filter($reg['zones'], fn($z) => $g['landscapes'] === 'any' || in_array($z['landscape'], $gl, true)));
        $zl = array_map(fn($z) => 'zone ' . $z['zone_num'] . ' (' . $z['landscape'] . ', ' . $z['difficulty'] . ', from L' . ($reg['zlv'][(int)$z['zone_num']] ?? '?') . ')', $zs);
        $minLv = $zs ? min(array_map(fn($z) => $reg['zlv'][(int)$z['zone_num']] ?? 999, $zs)) : 999;
        $tl = TOOL_LEVEL[RARITY[$g['rarity']][0]];
        $u = unit_cost($gath, $reg, $slug, RARITY[$g['rarity']][0], 99);
        $verdict = $minLv <= $reg['entry'] ? 'yes, at entry' : 'not at entry: ' . ($minLv - $reg['entry']) . ' levels later (L' . $minLv . ')';
        $o(sprintf('- %s %s %s: grows in %s. Area entry L%d; tool %s level %d. Reachable: %s. %.0f min a unit there.', $reg['name'], $tag, $g['name'], $zl ? implode(', ', $zl) : 'no zone', $reg['entry'], $g['tool'], $tl, $verdict, $u ? $u[0] : -1));
    }
}
$o('');
$o('## 5. Headline');
$o(sprintf('- Maplewold (tier 1, 4 free crates): Rebuild 100%% in %.1f game days with crates, %.1f without.', $summary['NA'][1] ?? -1, $summary['NA'][2] ?? -1));
$o(sprintf('- Coralscatter (hardest): Rebuild 100%% in %.1f game days with crates, %.1f without; %d Petals of goods.', $summary['OC'][1] ?? -1, $summary['OC'][2] ?? -1, $summary['OC'][3] ?? 0));
$all1 = array_sum(array_column($summary, 1)); $all0 = array_sum(array_column($summary, 2));
$o(sprintf('- All 14 areas: %.0f game days with crates, %.0f without (+%.0f%%).', $all1, $all0, 100 * ($all1 / max(1, $all0) - 1)));
echo implode("\n", $out), "\n";
