<?php
// The ten roles and three sleep profiles (claude/proposal-bot-run.md sections 3 and 4): what a bot tries each turn.
require_once __DIR__ . '/acts.php';
require_once __DIR__ . '/plan.php';

const GVB_ROLES = [   // role => [activity => weight]
    'generalist' => ['garden' => 3, 'garden_more' => 1, 'stop' => 3, 'stopjob' => 2, 'folk' => 2, 'town' => 2, 'shop' => 2, 'craft' => 2, 'satchel' => 1, 'jobs' => 2, 'self' => 1, 'wander' => 2, 'travel' => 3, 'place' => 2, 'pals' => 1, 'games' => 1, 'social' => 1, 'almanac' => 1, 'events' => 1, 'trek' => 1, 'market' => 1, 'workshop' => 1, 'deck' => 1, 'jigsaw' => 1, 'catfish' => 1, 'paljobs' => 1],
    'gardener' => ['garden' => 9, 'garden_more' => 4, 'shop' => 2, 'stop' => 1, 'craft' => 1, 'jobs' => 2, 'events' => 1, 'travel' => 1, 'self' => 1, 'satchel' => 1, 'wander' => 1],
    'cook' => ['craft' => 9, 'garden' => 4, 'shop' => 2, 'satchel' => 2, 'workshop' => 2, 'stop' => 1, 'travel' => 1, 'self' => 1, 'jobs' => 2, 'garden_more' => 3, 'wander' => 2],
    'explorer' => ['travel' => 9, 'stop' => 2, 'wander' => 4, 'place' => 3, 'almanac' => 1, 'self' => 1, 'shop' => 1, 'trek' => 1, 'satchel' => 1, 'jobs' => 1],
    'fighter' => ['travel' => 4, 'wander' => 6, 'place' => 4, 'deck' => 1, 'self' => 2, 'satchel' => 2, 'shop' => 1, 'stop' => 1, 'craft' => 1, 'trek' => 1, 'jobs' => 1],
    'mender' => ['stopjob' => 9, 'stop' => 3, 'travel' => 4, 'place' => 4, 'wander' => 3, 'shop' => 1, 'craft' => 2, 'garden' => 1, 'folk' => 1, 'jobs' => 1],
    'trader' => ['shop' => 6, 'town' => 4, 'jobs' => 4, 'travel' => 4, 'market' => 3, 'self' => 2, 'garden' => 2, 'stop' => 1, 'craft' => 1, 'wander' => 1],
    'palkeeper' => ['travel' => 2, 'pals' => 5, 'paljobs' => 5, 'jigsaw' => 5, 'catfish' => 3, 'games' => 3, 'garden' => 3, 'garden_more' => 2, 'craft' => 1, 'stop' => 1, 'shop' => 1, 'self' => 1, 'jobs' => 1],
    'townsfolk' => ['folk' => 7, 'stop' => 3, 'town' => 3, 'jobs' => 3, 'travel' => 3, 'social' => 2, 'garden' => 1, 'stopjob' => 1, 'self' => 1],
    'homebody' => ['paljobs' => 2, 'garden' => 5, 'stop' => 3, 'folk' => 2, 'craft' => 2, 'jobs' => 1, 'self' => 1, 'games' => 1, 'satchel' => 1, 'garden_more' => 2, 'stopjob' => 1, 'travel' => 1, 'shop' => 1, 'jigsaw' => 1, 'catfish' => 1],
];
// Levelling first, then the speciality: below its gate level a role plays mostly what gives XP (harvests, stop acts, jobs, the wilds), with a third of its own weights.
const GVB_GATES = ['palkeeper' => 10, 'gardener' => 10, 'generalist' => 10, 'fighter' => 8, 'explorer' => 8, 'cook' => 5, 'mender' => 5, 'trader' => 5, 'townsfolk' => 5, 'homebody' => 5];
const GVB_LEVELLING = ['garden' => 6, 'stop' => 4, 'jobs' => 3, 'wander' => 4, 'travel' => 2, 'stopjob' => 2, 'shop' => 1, 'self' => 1, 'craft' => 1];
const GVB_PROFILES = ['strict', 'lax', 'uncaring'];
/** Rough game minutes an activity takes (for the strict profile's "nothing that would end after 22:30") and whether it needs energy. */
const GVB_ACT_INFO = ['garden' => [20, 1], 'garden_more' => [10, 0], 'stop' => [60, 1], 'stopjob' => [120, 1], 'folk' => [20, 0], 'town' => [20, 0], 'shop' => [0, 0], 'craft' => [30, 0], 'satchel' => [0, 0], 'jobs' => [0, 0], 'self' => [0, 0],
    'wander' => [120, 2], 'travel' => [150, 1], 'place' => [120, 1], 'pals' => [0, 0], 'games' => [0, 0], 'social' => [0, 0], 'almanac' => [0, 0], 'events' => [0, 0], 'trek' => [60, 1], 'market' => [0, 0], 'workshop' => [10, 0], 'deck' => [0, 0], 'jigsaw' => [0, 0], 'catfish' => [0, 0], 'paljobs' => [0, 0]];
const GVB_HOME_ROLES = ['gardener', 'cook', 'palkeeper', 'homebody'];   // these go home to sleep
const GVB_PAGES = [   // the page lists of the "use what the page offers" activities
    'pals' => ['puzzlepals.php', 'catfish.php', 'paljobs.php', 'puzzles.php', 'jigsaw.php', 'palyard.php', 'gifsaw.php'],
    'games' => ['worms.php', 'memory.php', 'mushroom.php', 'pest.php', 'spit.php', 'race.php', 'marrow.php', 'letters.php', 'treehouse.php', 'games.php'],
    'social' => ['community.php', 'pals.php', 'gotm.php', 'mentor.php', 'visit.php', 'profile.php', 'villagers.php', 'folk.php', 'sidequest.php', 'guest.php'],
    'almanac' => ['book.php', 'book.php?ch=Journey', 'town.php?view=passport', 'seasons.php', 'guide.php', 'daily.php', 'firstweek.php', 'journey.php', 'passport.php'],
    'events' => ['event.php', 'festival.php', 'fair.php', 'show.php', 'gotm.php', 'carve.php', 'gourmand.php', 'marketday.php'],
    'market' => ['market.php', 'marketday.php', 'world.php?tab=markets', 'town.php?view=orders', 'town.php?view=shops'],
    'trek' => ['trek.php'],
    'workshop' => ['workshop.php', 'tailor.php', 'inventory.php?tab=craft&c=tools', 'inventory.php?tab=arrange', 'inventory.php?tab=wear', 'kitchen.php', 'crate.php', 'customise.php'],
    'deck' => ['puzzlebox.php'],
];

/** Surcharge fraction for acting now (10% per started hour past 22:00). */
function gvb_surcharge(GvbBot $b): float { $m = $b->minute(); return $m >= 1320 ? (intdiv($m - 1320, 60) + 1) * 0.1 : 0.0; }
function gvb_emax(GvbBot $b): int { if (isset($b->st['emax'])) return (int)$b->st['emax']; return $b->mem['emax'] = max((int)($b->mem['emax'] ?? 10), $b->energy()); }
/** Energy the bot expects from its next nap, from what its naps gave so far (the n-th nap of a game day; nothing assumed beyond a first guess of 40% of full). */
function gvb_nap_guess(GvbBot $b): float
{
    if (!gvb_nap_ok($b)) return 0.0;
    $gd = (int)($b->st['game_day'] ?? 0); $i = min(5, (($b->mem['naps'][0] ?? -1) === $gd) ? (int)$b->mem['naps'][1] : 0);
    $g = $b->mem['nap_g'] ?? [];
    for ($k = $i; $k >= 0; $k--) if (isset($g[$k])) return (float)$g[$k] * $b->emax();
    return 0.4 * $b->emax();
}
/** Energy the bot expects to wake with after a sleep begun now, from what sleeps at this hour (or the nearest earlier hour it has tried) gave. */
function gvb_sleep_guess(GvbBot $b): float
{
    $h = min(40, intdiv($b->minute(), 60)); $g = $b->mem['sleep_g'] ?? [];
    for ($k = $h; $k >= 6; $k--) if (isset($g[$k])) return (float)$g[$k] * $b->emax();
    return (float)$b->emax();
}

/** What the sleep profile says right now: 'sleep', 'nap' or '' (carry on). */
function gvb_sleep_call(GvbBot $b): string
{
    $m = $b->minute(); $e = $b->energy(); $max = gvb_emax($b);
    if ($b->profile === 'strict') return $m >= 1290 ? 'sleep' : '';   // in bed between 21:30 and 22:30
    if ($b->profile === 'lax') {
        $d = $b->dayIndex();
        if (($b->mem['lax_day'] ?? -1) !== $d) { $b->mem['lax_day'] = $d; $b->mem['lax_bed'] = 1440 + $b->rnd(121); }   // tonight's bedtime, 00:00 to 02:00
        if ($m >= $b->mem['lax_bed']) return 'sleep';
        if ($m >= 1320 && $e <= 0) return ($m + 120 <= 1560 && gvb_nap_guess($b) >= 1) ? 'nap' : 'sleep';   // out of energy late: a nap keeps it up till after midnight (when a nap still gives something)
        return '';
    }
    // uncaring: expected energy to spend per hour by carrying on, napping, or sleeping now (what naps and sleeps give is what they gave before)
    $s = gvb_surcharge($b);
    $keep = ($e > 0 ? min($e, 3) : 0.2) / (1 + $s);
    $nap = 0.5 * min(gvb_nap_guess($b), $max - $e) / 2;
    $wake = (int)($b->mem['wake'] ?? 360);
    $untilWake = max(0.25, (1440 + $wake - $m) / 60);   // so far every sleep has woken at the same minute of the next game day
    $sleep = 0.5 * max(0.0, gvb_sleep_guess($b) - $e) / $untilWake;
    if ($e <= 0 && $nap <= 0.05 && $m >= 1080) return 'sleep';   // nothing left and naps give nothing more today
    if ($sleep > $keep && $sleep >= $nap) return 'sleep';
    if ($nap > $keep) return 'nap';
    return '';
}

/** Where the role wants to walk next: a route id from where the bot stands, or 0. */
function gvb_next_route(GvbBot $b, GvbMap $map, string $goal = ''): int
{
    $here = (int)($b->st['location_id'] ?? 0); $home = (int)($b->st['home_village_id'] ?? 0); $lv = $b->level();
    $homeRegion = (int)($map->locs[$home]['r'] ?? 0);
    $cap = $lv + ($b->role === 'fighter' ? 3 : 2);
    $allow = function ($id, $l, $rid) use ($b, $map, $homeRegion, $cap) {
        if ($b->role === 'homebody' && (int)($l['r'] ?? 0) !== $homeRegion) return false;
        if (($b->mem['unknown'][$rid] ?? -99) > $b->dayIndex() - 5) return false;   // the game said it does not know this way yet
        if (($map->routes[$rid][4] ?? '') === 'side' && empty($b->mem['known'][$id])) return false;   // a side path opens only once the place has been found (by wandering off the road)
        return $map->routes[$rid][3] <= $cap;
    };
    $seen = $b->mem['seen'] ?? [];
    if ($goal === '') $goal = match ($b->role) {
        'explorer' => $b->rnd(4) === 0 ? 'lair' : 'new', 'fighter' => $b->rnd(2) === 0 ? 'lair' : 'new', 'mender' => $b->rnd(3) === 0 ? 'ruin' : 'stale_stop', 'trader' => in_array($b->st['loc_kind'] ?? '', ['market', 'hub'], true) ? 'stale_stop' : 'market',
        'townsfolk' => 'stale_stop', 'generalist' => $b->pick(['new', 'market', 'stale_stop', 'home']), default => $here === $home ? 'market' : 'home',
    };
    $day = $b->dayIndex();
    $spots = array_values(array_filter($b->st['palspots'] ?? [], fn($id) => ($b->mem['pal_no'][$id] ?? -99) < $day - 3));   // released Puzzle Pals wait at places on the map
    if ($spots && $goal !== 'home' && (in_array($b->role, ['palkeeper'], true) || ($b->role === 'generalist' && $b->rnd(3) === 0))) $goal = 'pal';
    $area = (int)($b->mem['area'] ?? 0);   // the Seal plan keeps the bot's own wandering inside the area it is working on
    $in = fn($l) => !$area || (int)($l['r'] ?? 0) === $area;
    $test = match ($goal) {
        'pal' => fn($id, $l) => in_array($id, $spots, true),
        'home' => fn($id, $l) => $id === $home,
        'market' => fn($id, $l) => $in($l) && in_array($l['k'] ?? '', ['market', 'hub'], true),
        'lair' => fn($id, $l) => $in($l) && in_array($l['k'] ?? '', ['lair', 'wonder'], true) && ($seen[$id] ?? -99) < $day - 3,
        'ruin' => fn($id, $l) => $in($l) && in_array($l['k'] ?? '', ['haven', 'wonder'], true) && isset($map->lms[$id]) && ($seen[$id] ?? -99) < $day - 2,
        'stale_stop' => fn($id, $l) => $in($l) && in_array($l['k'] ?? '', ['village', 'haven', 'market'], true) && ($seen[$id] ?? -99) < $day - ($area ? 1 : 4),
        default => fn($id, $l) => $in($l) && !isset($seen[$id]),
    };
    if ($area && $goal === 'home' && isset(GVB_PLAN_ROLES[$b->role])) return 0;   // home trips are the plan's own (the garden rows)
    $p = $map->path($here, $test, $lv, $allow);
    if (!$p && $area && !in_array($goal, ['home', 'pal'], true)) {   // nothing of that kind left in the area: stay in it (or walk to it), to the place not seen for longest
        $hereIn = (int)($map->locs[$here]['r'] ?? 0) === $area;
        if (!$hereIn) { $p = $map->path($here, fn($id, $l) => $in($l), $lv, $allow); return $p ? $p[0][0] : 0; }
        $opts = array_values(array_filter($map->adj[$here] ?? [], fn($a) => $in($map->locs[$a[0]] ?? []) && $allow($a[0], $map->locs[$a[0]] ?? [], $a[1])));
        if ($opts) { usort($opts, fn($x, $y) => ($seen[$x[0]] ?? -99) <=> ($seen[$y[0]] ?? -99) ?: $x[1] <=> $y[1]); return $opts[0][1]; }
        return 0;
    }
    if (!$p && $goal !== 'home') { $opts = array_values(array_filter($map->adj[$here] ?? [], fn($a) => $allow($a[0], $map->locs[$a[0]] ?? [], $a[1]))); if ($opts) { usort($opts, fn($x, $y) => ($seen[$x[0]] ?? -99) <=> ($seen[$y[0]] ?? -99) ?: $x[1] <=> $y[1]); return $opts[0][1]; } }
    return $p ? $p[0][0] : 0;
}

/** Run one named activity. Returns true when it did something. */
function gvb_do(GvbBot $b, GvbMap $map, string $act): Generator
{
    switch ($act) {
        case 'garden': if (!$b->atHome()) return false; return yield from gvb_a_garden($b);
        case 'garden_more': return yield from gvb_a_garden_more($b);
        case 'stop': return yield from gvb_a_stop($b, false, 2);
        case 'stopjob': return yield from gvb_a_stop($b, true, 2);
        case 'folk': return yield from gvb_a_folk($b);
        case 'town': return yield from gvb_a_town($b);
        case 'shop': return yield from gvb_a_shop($b, $map, $b->role === 'trader' ? 'both' : ($b->coins() > 300 ? 'both' : 'sell'));
        case 'craft': return yield from gvb_a_craft($b, $b->role === 'cook' ? [] : ($b->role === 'gardener' ? ['garden'] : []));
        case 'satchel': return yield from gvb_a_satchel($b);
        case 'jobs': return yield from gvb_a_jobs($b, $map);
        case 'jigsaw': return yield from gvb_a_jigsaw($b);
        case 'catfish': return yield from gvb_a_catfish($b);
        case 'paljobs':   // 3.0.06: first a shop shift (the 'Work a shop' form: only towns the bot has started mending are offered), then whatever else the page offers (collect, send)
            $shop = yield from gvb_crawl($b, 'paljobs.php', 'palshop', ['keep_petals' => 50, 'n' => 1, 'only' => ['send_shop']]);
            $rest = yield from gvb_crawl($b, 'paljobs.php', 'paljobs', ['keep_petals' => 50, 'n' => 2]);
            return $shop || $rest;
        case 'self': return yield from gvb_a_self($b);
        case 'wander':   // how deep and how much gathering: deep for those after lairs and wonders (found from depth 3 and 5), shallow with more gathering for those after ingredients
            [$dp, $ga] = match ($b->role) { 'fighter' => [5 + $b->rnd(2), 0], 'explorer' => [3 + $b->rnd(3), 1], 'mender' => [3 + $b->rnd(2), 1], 'generalist' => [2 + $b->rnd(4), 1], 'cook' => [1 + $b->rnd(2), 3], 'gardener' => [1 + $b->rnd(2), 2], default => [2, 1] };
            $fd = $b->mem['fday'] ?? [-1, 0, 0]; $cap = (int)(getenv('GVB_FIGHTS_PER_DAY') ?: 0);
            if ($fd[0] === $b->dayIndex() && ($fd[2] >= 3 || ($cap > 0 && $fd[1] + $fd[2] >= $cap))) return false;   // beaten three times today: no more going off the road today (GVB_FIGHTS_PER_DAY: an optional cap, off by default)
            if ($fd[0] === $b->dayIndex() && $fd[2] >= 1) $dp = min($dp, 2);                                      // beaten once: stay near the road
            if ($b->level() < 5) $dp = min($dp, 3);
            if (($b->mem['job_focus'][0] ?? -1) === $b->dayIndex() && ($b->mem['job_focus'][2] ?? '') === 'gather') $ga += 3;
            return yield from gvb_a_wander($b, min($dp, max(1, $b->energy() - 1)), $ga);
        case 'place': return yield from gvb_a_place($b);
        case 'travel':
            $rid = gvb_next_route($b, $map);
            if (!$rid) return false;
            $want = ['sights' => in_array($b->role, ['explorer', 'generalist', 'townsfolk'], true) ? 1 : ($b->rnd(4) === 0 ? 1 : 0), 'gather' => in_array($b->role, ['cook', 'generalist', 'explorer', 'gardener'], true) ? 1 : 0];
            $o = yield from gvb_act_walk($b, $rid, $want);
            return $o !== 'refused';
        default:
            $pages = GVB_PAGES[$act] ?? null; if (!$pages) return false;
            $i = (int)($b->mem['pg'][$act] ?? 0); $b->mem['pg'][$act] = $i + 1;
            return yield from gvb_crawl($b, $pages[$i % count($pages)], $act, ['keep_petals' => 100, 'n' => 1, 'pages' => $act === 'deck' ? ['puzzlebox.php' => 1] : [], 'deny' => $act === 'deck' ? ['pfi_seen'] : []]);
    }
}

/** One turn of a bot. Returns true when something was done or the clock moved. */
function gvb_turn(GvbBot $b, GvbMap $map): Generator
{
    $t0 = $b->tick();
    $here = (int)($b->st['location_id'] ?? 0);
    if (!$b->onRoad() && $here) { $b->mem['seen'][$here] = $b->dayIndex(); $b->mem['known'][$here] = 1; }
    if (!$b->onRoad() && $here && ($b->mem['at'] ?? 0) !== $here) {
        $b->mem['at'] = $here; $h = yield from gvb_here($b, true);
        if (in_array((int)($b->st['loc_region'] ?? 0), GVB_TIER3_AREAS, true)) $b->rec?->first($b, 'first_tier3_area', ($b->st['loc_name'] ?? '') . ' (area ' . $b->st['loc_region'] . ')');
        if (array_filter($h['forms'], fn($f) => strtok($f['a'], '?') === 'sidequest.php') && (yield from gvb_plan_sidequest($b, $h['forms']))) return true;   // a village's long errand: take it on, do the step that has a button here, finish
    }   // just arrived: the game sends the gnome to the place's page (it stamps the visit); the page is kept for what the bot does here next
    // on a road, in the wilds, a delve or a lair: go on with it
    if ($b->onRoad()) {
        $kind = $b->st['exp']['kind'];
        if (gvb_test_trap($b)) return true;   // test switch only: a move that "worked" and changed nothing (the day-45 circle), turn after turn
        $want = ['sights' => in_array($b->role, ['explorer', 'generalist', 'townsfolk'], true) ? 1 : 0, 'gather' => in_array($b->role, ['cook', 'generalist', 'explorer'], true) ? 1 : 0, 'depth' => $b->role === 'fighter' ? 3 : 2];
        $ok = yield from gvb_act_road_step($b, $want);
        if ($ok) { $b->mem['road_fail'] = 0; return true; }
        $b->mem['road_fail'] = ($b->mem['road_fail'] ?? 0) + 1;
        if ($b->mem['road_fail'] >= 2) {   // get off the road by any door the game has
            foreach (['trail_back', 'return', 'leave', 'explore_road', 'back'] as $do) { $r = yield from $b->post('adventure.php', ['do' => $do], 'road:escape_' . $do); if (!$b->onRoad()) { $b->mem['road_fail'] = 0; return true; } }
            if ($b->mem['road_fail'] >= 4) { $slept = yield from gvb_act_rest($b); if ($slept) return true; $b->rec?->stuck($b, 'stuck on the road', json_encode($b->st['exp'])); if ($b->mem['road_fail'] >= 8) { $b->dead = true; $b->deadWhy = 'stuck on the road: ' . json_encode($b->st['exp']); } }
        }
        return $b->tick() !== $t0;
    }
    // the sleep profile
    $call = gvb_sleep_call($b);
    if ($call !== '') {
        if ($call === 'sleep' && in_array($b->role, GVB_HOME_ROLES, true) && !$b->atHome() && $b->minute() < 1380 && $b->energy() >= 1 && empty($b->mem['home_try'][$b->dayIndex()])) {   // home-loving roles walk home first when they still can
            $b->mem['home_try'] = [$b->dayIndex() => 1];
            $rid = gvb_next_route($b, $map, 'home'); if ($rid) { yield from gvb_act_walk($b, $rid, []); return true; }
        }
        $ok = yield from gvb_act_rest($b, $call === 'nap');
        if (!$ok && $call === 'nap') $ok = yield from gvb_act_rest($b, false);
        if ($ok) { $b->mem['free'] = 0; $b->mem['cool'] = []; return true; }   // (cooldowns are clock times, and a sleep after 06:00 sets the clock back)
        $b->mem['rest_fail'] = ($b->mem['rest_fail'] ?? 0) + 1;
        if ($b->mem['rest_fail'] >= 3) { $b->rec?->stuck($b, 'cannot rest', json_encode($b->last['flash'] ?? [])); if ($b->mem['rest_fail'] >= 6) { $b->dead = true; $b->deadWhy = 'cannot rest'; } }
        return false;
    }
    $b->mem['rest_fail'] = 0;
    // home-loving roles head home in the late afternoon
    if (in_array($b->role, GVB_HOME_ROLES, true) && !$b->atHome() && $b->minute() >= 960 && $b->energy() >= 1 && ($b->mem['home_walks'][$b->dayIndex()] ?? 0) < 3) {
        $b->mem['home_walks'] = [$b->dayIndex() => ($b->mem['home_walks'][$b->dayIndex()] ?? 0) + 1];
        $rid = gvb_next_route($b, $map, 'home');
        if ($rid) { $o = yield from gvb_act_walk($b, $rid, []); if ($o !== 'refused') return true; }
    }
    // a Puzzle Pal waits right here (it was released by a finished jigsaw): pick it up, as the map's button does
    if (in_array($here, $b->st['palspots'] ?? [], true) && ($b->mem['pal_no'][$here] ?? -99) < $b->dayIndex()) {
        $r = yield from $b->post('world.php', ['do' => 'ppal_collect'], 'pals:collect');
        if ($r['ok']) { $b->rec?->first($b, 'first_pal_found'); return true; }
        $b->mem['pal_no'][$here] = $b->dayIndex();
    }
    // planned play: the calling mentor once a day; the Seal plan for the roles that have one
    if (yield from gvb_plan_daily($b)) return true;
    if (!empty($b->mem['want_slugs']['timber-plank']) && !isset(GVB_PLAN_ROLES[$b->role]) || ($b->role === 'generalist' && !empty($b->mem['want_slugs']['timber-plank']) && $b->rnd(3) === 0)) { if (yield from gvb_pantry_plan($b, $map)) return true; }   // the Pantry path: axe, logs, planks
    if (isset(GVB_PLAN_ROLES[$b->role])) { $did = yield from gvb_plan_turn($b, $map); if ($b->dead) return false; if ($did || $b->tick() !== $t0) { $b->mem['free'] = $b->tick() !== $t0 ? 0 : (int)($b->mem['free'] ?? 0) + 1; if ($b->mem['free'] < 25) return true; } }
    // choose an activity
    $w = GVB_ROLES[$b->role]; $day = $b->dayIndex(); $m = $b->minute(); $e = $b->energy();
    if ($b->level() < (GVB_GATES[$b->role] ?? 0)) { $own = $w; $w = GVB_LEVELLING; foreach ($own as $act => $wt) $w[$act] = ($w[$act] ?? 0) + intdiv($wt + 2, 3); }   // levelling path first
    if (($b->mem['job_focus'][0] ?? -1) === $day && isset($w[$b->mem['job_focus'][1]])) $w[$b->mem['job_focus'][1]] += 4;   // a job taken today leans the day toward what finishes it
    if (isset($w['place']) && !isset($map->lms[$here])) unset($w['place']);   // nothing here to go into
    $free = (int)($b->mem['free'] ?? 0);   // turns in a row that took no game time
    $hurt = ($b->st['hp_max'] ?? 0) > 0 && (int)$b->st['hp'] * 2 < (int)$b->st['hp_max'];
    $cool = $b->mem['cool'] ?? [];
    $cands = [];
    foreach ($w as $act => $wt) {
        [$mins, $needE] = GVB_ACT_INFO[$act];
        if ($needE > $e) continue;
        if ($b->profile === 'strict' && $m + $mins > 1350) continue;
        if ($free >= 12 && $mins === 0) continue;   // enough page-turning: something that takes time, or bed
        if ($hurt && in_array($act, ['travel', 'wander', 'place', 'trek'], true)) continue;
        if (isset($cool[$act]) && $cool[$act][0] === $here && $cool[$act][1] > $b->tick()) continue;
        if ($act === 'garden' && !$b->atHome()) continue;
        $cands[$act] = $wt;
    }
    if ($b->role === 'generalist' && $cands) {   // every system at least once in 30 days: the longest-untouched one first, half the time
        $touch = $b->mem['touch'] ?? []; $old = null; $oldDay = $day - 15;
        foreach ($cands as $act => $_) { $td = $touch[$act] ?? -999; if ($td < $oldDay) { $oldDay = $td; $old = $act; } }
        if ($old !== null && $b->rnd(2) === 0) $cands = [$old => 1];
    }
    for ($try = 0; $try < 3 && $cands; $try++) {
        $sum = array_sum($cands); $r = $b->rnd($sum); $pick = array_key_first($cands);
        foreach ($cands as $act => $wt) { if ($r < $wt) { $pick = $act; break; } $r -= $wt; }
        unset($cands[$pick]);
        $b->mem['touch'][$pick] = $day;
        $did = yield from gvb_do($b, $map, $pick);
        if ($b->dead) return false;
        if (in_array($pick, ['jobs', 'self', 'satchel', 'almanac'], true)) $b->mem['cool'][$pick] = [$here, $b->tick() + 150];   // the board, the mirror and the pack: looked at a few times a day, not every other turn
        if ($did || $b->tick() !== $t0) { $b->mem['free'] = $b->tick() !== $t0 ? 0 : $free + 1; return true; }
        $b->mem['cool'][$pick] = [$here, $b->tick() + 90];
    }
    // nothing to do that it can afford: a nap in the daytime, bed in the evening
    $b->mem['idle'] = ($b->mem['idle'] ?? 0) + 1;
    $nap = ($b->minute() < 1080 || ($b->profile !== 'strict' && $b->minute() < 1440)) && gvb_nap_guess($b) >= 1;
    $ok = yield from gvb_act_rest($b, $nap);
    if (!$ok) $ok = yield from gvb_act_rest($b, !$nap);
    if ($ok) { $b->mem['free'] = 0; $b->mem['cool'] = []; }
    return $ok;
}

/** Play until the bot's clock has passed the end of day $day (06:00 to 06:00). */
function gvb_play_day(GvbBot $b, GvbMap $map, int $day): Generator
{
    $turns = 0; $still = 0;
    $cap = (int)(getenv('GVB_REQ_CAP') ?: 5000);   // hard cap of requests per bot-day (the busiest bot-day of the pilots was 2,087): past it a "runaway" row is logged and the day ends by sleeping
    if (($b->mem['rq'][0] ?? -1) !== $day) $b->mem['rq'] = [$day, $b->reqn, 0];
    while (!$b->dead && $b->dayIndex() <= $day) {
        $t0 = $b->tick();
        if ($b->reqn - $b->mem['rq'][1] > $cap * (1 + $b->mem['rq'][2])) {
            $b->mem['rq'][2]++;
            $b->rec?->stuck($b, 'runaway', 'requests today ' . ($b->reqn - $b->mem['rq'][1]) . ', turns ' . $turns . ', on a trip: ' . json_encode($b->st['exp'] ?? null));
            for ($f = 0; $f < 2 && ($b->st['exp']['enc'] ?? '') === 'creature'; $f++) yield from gvb_act_fight($b);
            if ($b->onRoad()) foreach (['leave', 'return', 'explore_road', 'trail_back', 'back'] as $do) { yield from $b->post('adventure.php', ['do' => $do], 'road:escape_' . $do); if (!$b->onRoad()) break; }
            $ok = yield from gvb_act_rest($b);
            if (!$ok && $b->mem['rq'][2] >= 3) { $b->dead = true; $b->deadWhy = 'runaway: could not end the day by sleeping'; }
            continue;
        }
        $did = yield from gvb_turn($b, $map);
        $turns++;
        if ($b->tick() === $t0) $still++; else $still = 0;
        if ($still >= 40 || $turns >= 600) {
            if ($b->onRoad()) {   // going round in circles inside a delve, a lair or the wilds (moves that cost no game time): out by any door the game has, then rest
                $kind = (string)($b->st['exp']['kind'] ?? ''); $door = ''; $rt = (int)($b->st['exp']['route'] ?? 0);
                if ($kind === 'walk' && $rt) $b->mem['unknown'][$rt] = $day;   // a road it cannot get along (a dark passage without a lantern, a blocked way): left alone for five days
                for ($f = 0; $f < 2 && ($b->st['exp']['enc'] ?? '') === 'creature'; $f++) yield from gvb_act_fight($b);   // a creature in the way holds every door shut: deal with it first
                foreach (['leave', 'return', 'explore_road', 'trail_back', 'back'] as $do) { yield from $b->post('adventure.php', ['do' => $do], 'road:escape_' . $do); if (!$b->onRoad() || ($b->st['exp']['kind'] ?? '') !== $kind) { $door = $do; break; } }
                $b->rec?->stuck($b, $b->onRoad() ? 'could not leave a trip that would not end' : 'left a trip that would not end', 'trip ' . $kind . ', door ' . ($door ?: 'none') . ', turns ' . $turns . ', still ' . $still);
                if (!$b->onRoad()) { $still = 0; $turns = min($turns, 500); continue; }
                if ($door !== '') { $still = 0; continue; }   // out of the delve onto another kind of trip (back on the road): carry on from there
            }
            $ok = yield from gvb_act_rest($b);
            if (!$ok) { $b->rec?->stuck($b, 'day would not end', 'turns ' . $turns . ', still ' . $still); $b->dead = true; $b->deadWhy = 'day would not end (turns ' . $turns . ')'; }
            $still = 0;
        }
    }
}
