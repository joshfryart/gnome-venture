<?php
// Rework (3.1.0): the pace. A regular player, day by day: when each lamp is lit, when level 100 comes, and what part of the income mending takes.
//   php tests/pace5.php        (about 3 seconds, no server; replaces balance_sim.php)
// rw_tune.txt was set with it (design 4: steps 8,15,12,15, Great Repair 30, T 3.4 and 4.5 for the last two): with those numbers the lamps of Mistmoor and Maizehollow came at 34 and 54, and Rainroot took 33 days.
// It is a MODEL, not a playthrough: levels, costs, prices, shares, energy and the mending rules are read from the game (and so from data/rw_tune.txt);
// what the player does in a day is the list P below, guessed by hand. Take the days as +-15%. The "what if" table at the end shows how much each guess matters.
declare(strict_types=1);
require __DIR__ . '/rw_app.php';

const P = [
    'fights'  => 3,      // creatures calmed or beaten a day (1 on the first two days)
    'beds'    => .85,    // part of the ready beds in use
    'spend'   => .55,    // part of every Petal earned that goes in the mending purse; the rest is for seeds, food, tools, looks. So 55% is the most mending can take
    'jobs'    => .8,     // part of the daily and weekly jobs that get done
    'orders'  => .8,     // market orders a day
    'nap'     => .3,     // energy from naps and food, part of the bar
    'supper'  => .5,     // evenings with a cooked supper: 10% of the bar the next morning
    'ahead'   => 3,      // a place this many levels above the gnome waits
    'places'  => 2,      // places worked on in one day
    'late'    => .1,     // part of the beds with the 6-sleep trees that stay
    'trait'   => .4,     // beds that have their region's trait (+1 crop)
    'soil'    => .6,     // beds with 3 hearts or more (+1 crop)
    'links'   => .3,     // crops from good neighbours, per bed and picking
    'salvage' => true, 'pairs' => true, 'gold' => true,
];
const LEGS = [1, 1, 2, 2, 3];      // road legs between two places, by region
const DAYS = 260;

$uid = rw_app();
foreach (['mend', 'levels', 'crops5', 'garden5', 'jobs', 'progression', 'pantry', 'market100', 'gnome', 'almanac_goals'] as $f) require_once APP_ROOT . "/includes/$f.php";
mend_load();
// Try other numbers without editing rw_tune.txt:  PACE_SET='price_t=1,2,3,4,5;share_great=35' php tests/pace5.php
foreach (array_filter(explode(';', (string)getenv('PACE_SET'))) as $kv) { [$k, $v] = explode('=', $kv, 2); set_setting(trim($k), trim($v)); }
setting('__reload__');

// ---- the world, from the game
$user = rw_app_user();
$W = [];
$plans = file_get_contents(APP_ROOT . '/includes/data/build_plans.txt');
foreach (R5 as $r => $code) {
    $lv = $hv = [];
    foreach (mend_places_of($code) as $id => $l) if ($l['kind'] === 'haven') $hv = [rw_place_level($id)]; else $lv[] = rw_place_level($id);
    $lm = mend_great_lm($code);
    preg_match_all('/^P\|(?:The )?' . preg_quote(preg_replace('/^The /', '', R5_GREAT[$code]), '/') . '\|(\d)\|[^|]*\|[^|]*\|([^|]*)\|/m', $plans, $m, PREG_SET_ORDER);
    $days = [0, 0, 0, 0];
    foreach ($m as [, $st, $need]) if (preg_match('/days:(\d+)/', $need, $d)) $days[$st - 1] = (int)$d[1];
    $W[$r] = ['code' => $code, 'lv' => $lv, 'haven' => $hv[0], 'great' => rw_place_level((int)$lm['location_id']), 'jar' => mend_jar_price($code), 'days' => $days,
        'price' => rw_by_region('price_t', $code), 'energy' => mend_energy($code), 'tier' => rw_tier($code)];
}
$ch = [];
foreach (file(APP_ROOT . '/includes/data/journey_chapters.txt') as $l) if (str_starts_with($l, 'C|')) { $c = explode('|', $l); $ch[$c[2]][] = [(int)$c[10], (int)$c[9]]; }
$listed = ['daily' => [], 'weekly' => []];
foreach (file(APP_ROOT . '/includes/data/jobs.txt') as $l) { $c = explode('|', $l); if (isset($listed[$c[0]])) $listed[$c[0]][] = (int)$c[7]; }
$listed = array_map(fn($a) => array_sum($a) / count($a), $listed);
$crop = [];   // average sell price and XP of a crop, by what opens it and how long it grows: common, then per region
$sellPct = 0; $n = 0;
foreach (crops5_all() as $slug => $c) {
    $i = q_one('SELECT i.* FROM plants p JOIN items i ON i.id = p.produce_item_id WHERE p.slug = ?', [$slug]);
    if (!$i) continue;
    $sellPct += sell_price($i, $user) / $i['base_price']; $n++;
    $crop[$c['home']][$c['sleeps'] >= 6 ? 'late' : ($c['sleeps'] === 1 ? 'short' : 'mid')][] = crop5_prices($c)[0] / $c['sleeps'] * ($c['sleeps'] >= 4 ? 1.35 : 1);   // 4 sleeps and up give 3, not 2
}
$sellPct = $sellPct / $n - .06;   // a gardener sells a lot of one crop: about half of the most that heavy selling takes off
$avg = static fn(array $a): float => array_sum($a) / count($a);

ok('the model reads five regions of six villages', count($W) === 5 && !array_filter($W, fn($w) => count($w['lv']) !== 6 || $w['jar'] < 1 || array_sum($w['days']) < 2), json_encode($W));
ok('and three chapters a region', count($ch['NA']) === 4 && count($ch['SA']) === 3, json_encode($ch));

// ---- one player
$run = static function (array $p) use ($W, $ch, $listed, $crop, $sellPct, $avg): array {
    $L = 1; $xp = 0.0; $purse = 100.0; $rg = 0; $src = []; $lamp = []; $lvday = [1 => 0]; $petals = [];
    $S = array_fill(0, 5, array_fill(0, 6, 0)); $H = $G = $beat = $chd = $medal = $err = array_fill(0, 5, 0);
    $inc = $cost = $dry = $days = array_fill(0, 5, 0.0); $gblk = 0; $tired = 0; $ups = 0;
    $gshare = (int)setting('share_great') / 100;
    $day = 0; $done100 = 0;
    $add = static function (float $n, string $k) use (&$xp, &$L, &$src, &$lvday, &$day, &$ups): void {
        $src[$k] = ($src[$k] ?? 0) + $n;
        if ($L >= 100) return;
        $xp += $n;
        while ($L < 100 && $xp >= xp_step($L)) { $xp -= xp_step($L); $L++; $ups++; $lvday[$L] = $day; }
    };
    $pct = static function (int $r) use (&$S, &$H): float { return 100 * (array_sum($S[$r]) + $H[$r]) / 26; };
    while ($day < DAYS && ($L < 100 || $rg < 5)) {
        $day++; $r = min($rg, 4); $w = $W[$r]; $days[$r]++;
        $earn = static function (float $n, string $k) use (&$purse, &$inc, &$petals, $r, $p): void { $purse += $n * $p['spend']; $inc[$r] += $n; $petals[$k] = ($petals[$k] ?? 0) + $n; };
        $pay = static function (float $n) use (&$purse, &$cost, $r): void { $purse -= $n; $cost[$r] += $n; };

        // energy: the bar, naps, suppers, and a full bar at a level-up (about half of it was used by then)
        $bar = (int)setting('max_energy') + (int)setting('energy_per_level') * ($L - 1);
        $have = $bar * (1 + $p['nap'] + $p['supper'] * SUPPER_PCT / 100) + min(1, $ups) * $bar / 2; $ups = 0;
        $use = 0.0;

        // the garden
        $own = min(12, 6 + 2 * max(0, intdiv($day - 2, 2)));
        foreach (array_keys(G5_PLOT_LAMPS) as $c) if ($rg > array_search($c, R5, true)) $own += 11;   // a new plot, nearly cleared
        $b = $own * $p['beds']; $warm = min(1, $day / 3);
        $late = $rg > 0 ? $p['late'] : 0;
        $more = $p['soil'] + $p['links'] + $p['trait'];
        $mix = static fn(string $k): float => .5 * $avg($crop['ALL'][$k] ?? $crop['ALL']['mid']) + .5 * $avg($crop[R5[$r]][$k] ?? $crop[R5[$r]]['mid']);
        $sold = .35 * $mix('short') + .65 * $mix('mid');                                 // base Petals of one crop, per bed and sleep
        $tree = $avg($crop[R5[$r]]['late'] ?? $crop[R5[$r]]['mid']);
        $crops = $b * ((1 - $late) * $sold * (2 + $more) + $late * $tree * (13 + 7 * $more) / 5 / 3);   // a tree of 30 days: 7 pickings of 3, 2, 1, 1, ... crops
        $unit = $sold * 2;
        if ($p['gold'] && $b >= 6) $crops += G5_GOLD * $unit * .8;                        // the golden bed, most mornings
        $gxp = $b * ((1 - $late) * (.35 * G5_XP[1] + .65 * (G5_XP[2] / 2 + G5_XP[3] / 3 + G5_XP[4] / 4) / 3) + $late * G5_XP[6] * (1 + 6 * G5_REGROW_XP / 100) / 30);
        $add(action_xp_scale((int)round($gxp * $warm), $L), 'garden');
        $eaten = min(.3, 9 / max(1, $b * 1.7));                                           // for the shelves, the pot and orders
        $earn($crops * $sellPct * (1 - $eaten) * $warm, 'garden');

        // fights, jobs, orders, the pot, the road
        $blocks = (int)setting('mend_blocks_day');
        $use += 6 * LEGS[$r] + 3;                                                        // walking to two places and picking things up
        $fights = $day <= 2 ? 1 : $p['fights'];
        $room = max(0, ($have - $use - $blocks * $w['energy']) / LEGS[$r]);
        if ($room < $fights) { $tired++; $fights = max(0, floor($room)); }
        $use += $fights * LEGS[$r];
        $foe = min($L, $W[$r]['great'] + 6);
        $cx = creature_xp('medium', $foe);                                               // half of them charmed
        $add($fights * (max($cx, fight_xp_floor($foe, $L, false)) + max(1.25 * $cx, fight_xp_floor($foe, $L, true))) / 2, 'fights');
        $earn($fights * (10 + 3 * $foe) * 1.05, 'fights');
        if ($day > 3) {
            $add($p['jobs'] * (JOB_XP_SHARE['daily'] + JOB_XP_SHARE['weekly'] / 7) * xp_step($L), 'jobs');
            $earn($p['jobs'] * (job_petals((int)$listed['daily'], $L) + job_petals((int)$listed['weekly'], $L) / 7), 'jobs');
            $add($p['orders'] * .045 * xp_step($L), 'orders');
            $earn($p['orders'] * 4 * 1.5 * $unit, 'orders');
        }
        $add(action_xp_scale(10, $L) + 5 * (2 + $L / 2), 'cooking, walking');

        // mending: this region first, then what is left of the last one
        $step = static function (float $share, int $lv, string $k = 'mending') use ($add): void { $add(share_xp($share, $lv), $k); };
        $did = 0; $short = false;
        $beats = static function (int $r) use (&$beat, &$chd, &$medal, &$err, $W, $pct, $step, $add, $earn, $ch): void {
            foreach (MEND_BEATS as $j => $at) if ($beat[$r] === $j && $pct($r) >= $at) { $beat[$r]++; $step(mend_share('share_beats', $j), $W[$r]['lv'][min(5, $j + 2)]); }
            foreach ([25, 50] as $j => $at) if ($chd[$r] === $j && $pct($r) >= $at) { $chd[$r]++; $add($ch[R5[$r]][$j][0], 'story'); $earn($ch[R5[$r]][$j][1], 'story'); }
            foreach ([30, 60, 90] as $j => $at) if ($medal[$r] === $j && $pct($r) >= $at) { $medal[$r]++; $earn(array_values(ALMANAC5_MEDAL)[$j] * $W[$r]['tier'], 'almanac'); }
            foreach ([20, 40, 60] as $j => $at) if ($err[$r] === $j && $pct($r) >= $at) { $err[$r]++; $step(.12, $W[$r]['lv'][$j + 1], 'story'); $earn(mend_cost($W[$r]['lv'][$j + 1]) / 4, 'story'); }
        };
        $saving = $rg < 5 && $pct($rg) >= MEND_GREAT_AT;
        if ($saving) {
            $g = $W[$rg];
            $need = $g['days'][$G[$rg]];
            if ($gblk < 0 || $purse >= $g['jar']) {
                if ($gblk >= 0) { $pay($g['jar']); $gblk = -max(0, $need); if (!$need) $gblk = 0; }
                $k = min($blocks, -$gblk); $gblk += $k; $blocks -= $k; $use += $k * $g['energy']; $did++;
                if ($gblk === 0) {
                    $step($gshare, $g['great']); $G[$rg]++;
                    if ($G[$rg] === 4) {
                        $lamp[] = [$day, $L, (int)round($pct($rg))];
                        $add($ch[R5[$rg]][2][0], 'story');
                        $rg++; $saving = false;
                    }
                }
            } else $short = true;
        }
        $been = 0;
        foreach (array_unique([min($rg, 4), min(max(0, $rg - 1), 4)]) as $m) {
            $z = $W[$m];
            $order = array_keys(array_filter($S[$m], fn($n) => $n > 0 && $n < 4)) ?: [];
            foreach ($S[$m] as $i => $n) if ($n === 0) $order[] = $i;
            foreach ($order as $i) {
                if ($been >= $p['places']) break;
                if ($z['lv'][$i] > $L + $p['ahead']) continue;
                $was = $S[$m][$i]; $wet = $z['code'] === 'NWE' ? .4 : 0;                  // about two wet days in five
                if ($S[$m][$i] === 0 && $blocks > 0) { $S[$m][$i] = 1; $blocks--; $use += $z['energy'] - $wet; $step(mend_share('share_steps', 0), $z['lv'][$i]); }
                if ($S[$m][$i] === 1 && $blocks > 0) {
                    $c = $m === 0 && $i === 0 ? 0 : mend_cost($z['lv'][$i]);
                    if ($p['pairs'] && $z['code'] === 'SA' && $S[$m][$i ^ 1] === 4) $c /= 2;
                    if ($purse >= $c && !$saving) {
                        $pay($c); $S[$m][$i] = 2; $blocks--; $use += $z['energy'] + $wet + ($p['salvage'] && $z['code'] === 'CB' ? 2 : 4) * LEGS[$m]; $step(mend_share('share_steps', 1), $z['lv'][$i]);
                    } else $short = true;
                } elseif ($was === 2) { $S[$m][$i] = 3; $step(mend_share('share_steps', 2), $z['lv'][$i]); }          // the crops were growing since yesterday
                elseif ($was === 3) { $S[$m][$i] = 4; $use += 3 + LEGS[$m]; $step(mend_share('share_steps', 3), $z['lv'][$i]); }
                if ($S[$m][$i] !== $was) { $been++; $did++; }
            }
            if ($H[$m] < 2 && $blocks > 0 && $z['haven'] <= $L + $p['ahead'] && $been < $p['places'] + 1) {
                $c = $H[$m] === 1 ? mend_cost($z['haven']) : 0;
                if ($purse >= $c && !($saving && $c)) { $pay($c); $step(mend_share('share_haven', $H[$m]), $z['haven']); $H[$m]++; $blocks--; $use += $z['energy'] + LEGS[$m]; $did++; $been++; }
                else $short = true;
            }
            $beats($m);
        }
        if ($short && !$did) $dry[$r]++;
        if ($use > $have) $tired++;
        if (!$done100 && $rg === 5 && $pct(4) >= 99.9) $done100 = $day;
    }
    $sum = array_sum($src); $psum = array_sum($petals);
    return ['lamp' => $lamp, 'day' => $lvday, 'days' => $days, 'inc' => $inc, 'cost' => $cost, 'dry' => $dry, 'tired' => $tired, 'end' => $day,
        'share' => array_sum($cost) / array_sum($inc), 'src' => array_map(fn($v) => (int)round(100 * $v / $sum), $src), 'petals' => array_map(fn($v) => (int)round(100 * $v / $psum), $petals)];
};

$o = $run(P);
echo "\nregion  days  lamp on day  level  mended  income  mending  part  dry days\n";
foreach (R5 as $r => $code) printf("%-6s  %4d  %11s  %5s  %5s%%  %6d  %7d  %3d%%  %8d\n", $code, $o['days'][$r], $o['lamp'][$r][0] ?? '-', $o['lamp'][$r][1] ?? '-', $o['lamp'][$r][2] ?? '-', $o['inc'][$r], $o['cost'][$r], 100 * $o['cost'][$r] / max(1, $o['inc'][$r]), $o['dry'][$r]);
echo 'level on day: ' . implode(', ', array_map(fn($l) => "$l: " . ($o['day'][$l] ?? '-'), [5, 10, 20, 40, 60, 80, 100])) . "\n";
echo 'XP %: ' . json_encode($o['src']) . "\nPetals %: " . json_encode($o['petals']) . "\ndays short of energy: {$o['tired']}\n\n";

// ---- the accept rule of design section 15, row W3-6
$d100 = $o['day'][100] ?? 0;
ok('level 100 comes in 90 to 115 game days', $d100 >= 90 && $d100 <= 115, (string)$d100);
ok('five lamps are lit', count($o['lamp']) === 5);
foreach ($o['lamp'] as $r => [$d, $l]) ok(R5[$r] . ': its lamp is lit within 5 levels of ' . 20 * ($r + 1), abs($l - 20 * ($r + 1)) <= 5, "level $l on day $d");
ok('mending takes 40 to 55% of the income', $o['share'] >= .40 && $o['share'] <= .55, (string)round($o['share'], 3));
ok('no region takes more than 32 days', max($o['days']) <= 32, json_encode($o['days']));
foreach (R5 as $r => $code) ok("$code: at most 1 day in 4 has no mend step for lack of Petals", $o['dry'][$r] <= $o['days'][$r] / 4, $o['dry'][$r] . ' of ' . $o['days'][$r]);

// ---- what if (information, no checks)
echo "\nwhat if                         lamps on day              level at lamp         100 on  part\n";
foreach (['as above' => [], '2 fights a day' => ['fights' => 2], '5 fights a day' => ['fights' => 5], 'half the beds in use' => ['beds' => .5], 'every bed in use' => ['beds' => 1.0], '40% of Petals for mending' => ['spend' => .4], '80% of Petals for mending' => ['spend' => .8],
    'no jobs at all' => ['jobs' => 0], 'half the beds late trees' => ['late' => .5], 'no golden bed, traits, twists' => ['gold' => false, 'trait' => 0, 'salvage' => false, 'pairs' => false]] as $name => $c) {
    $v = $run($c + P);
    printf("%-30s  %-24s  %-20s  %6s  %3d%%\n", $name, implode(' ', array_column($v['lamp'], 0)), implode(' ', array_column($v['lamp'], 1)), $v['day'][100] ?? '-', 100 * $v['share']);
}
echo "\n";
rw_app_end();
