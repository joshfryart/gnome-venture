<?php
declare(strict_types=1);
/**
 * v0.7.98: destinations. Tap a stop on a road board, a place on the map or a Seek result, and the game works out the way along
 * the roads and offers the FIRST walk only. The goal is remembered (users.dest_id) and each time the gnome arrives somewhere a
 * "Continue to X →" button offers the next leg. Nothing is walked automatically: every leg is a tap and a normal walk.
 */
require_once __DIR__ . '/adventure.php';
require_once __DIR__ . '/roads.php';
require_once __DIR__ . '/road_kinds.php';
require_once __DIR__ . '/closed_roads.php';   // 2.9.8: a leg through a closed door says so

/** The routes from a place the gnome may walk: roads, plus side paths to places on a road or ones they've found. [to id => route] */
function dest_edges(int $uid, int $locId): array
{
    static $cache = [];
    if (isset($cache[$locId])) return $cache[$locId];
    $out = [];
    foreach (q('SELECT * FROM routes WHERE a_id = ? OR b_id = ?', [$locId, $locId])->fetchAll() as $r) {
        $to = (int)$r['a_id'] === $locId ? (int)$r['b_id'] : (int)$r['a_id'];
        if (($r['kind'] ?? 'road') === 'side' && !on_road($to)) {
            $l = q_one('SELECT * FROM locations WHERE id = ?', [$to]);
            if (!$l || !place_known($uid, $l)) continue;
        }
require_once __DIR__ . '/items.php';   // v1.5.2: ph_img (placeholders)
        $out[$to] = $r;
    }
    return $cache[$locId] = $out;
}

/** The fewest-stops way from $from to $to: a list of routes in order ([] when already there, null when there's no way). */
function dest_path(int $uid, int $from, int $to): ?array
{
    if ($from === $to) return [];
    $prev = [$from => null];
    $queue = [$from];
    while ($queue) {
        $at = array_shift($queue);
        foreach (dest_edges($uid, $at) as $next => $route) {
            if (array_key_exists($next, $prev)) continue;   // (the start is null, so isset() would revisit it forever)
            $prev[$next] = [$at, $route];
            if ($next === $to) {
                $path = [];
                for ($n = $to; $prev[$n] !== null; $n = $prev[$n][0]) array_unshift($path, $prev[$n][1]);
                return $path;
            }
            $queue[] = $next;
        }
        if (count($prev) > 2000) break;   // the world is far smaller than this
    }
    return null;
}

/** A place's name as this gnome knows it ("???" until visited, towns always). */
function dest_name(int $uid, array $loc): string
{
    if (rw_on()) {   // folk talk about the places to mend, and the town page lists them: they have names from the start
        require_once __DIR__ . '/mend.php';
        if (($p = mend_place($loc)) && mend_region_open($uid, $p['code'])) return (string)$loc['name'];
    }
    return in_array($loc['kind'], ['market', 'hub'], true) || place_known($uid, $loc) ? (string)$loc['name'] : '???';
}

/**
 * v1.2.2: the real kind of a stop. Delves (and wonders, lairs) are all locations.kind 'wonder'/'lair' in the locations table;
 * the true kind is landmarks.kind. One query for the whole landmarks table, kept for the request.
 */
function loc_real_kind(array $loc): string
{
    static $byLoc = null;
    $k = (string)($loc['kind'] ?? '');
    if (!in_array($k, ['wonder', 'lair', 'haven', 'delve'], true)) return $k;
    if ($byLoc === null) {
        $byLoc = [];
        foreach (q('SELECT location_id, kind FROM landmarks WHERE location_id IS NOT NULL')->fetchAll() as $r) $byLoc[(int)$r['location_id']] = (string)$r['kind'];
    }
    return $byLoc[(int)($loc['id'] ?? 0)] ?? $k;
}

/** A small icon for a kind of stop. */
function dest_icon(array $loc): string
{
    // v1.2.2: wonder/lair/delve icons (same as the maps), delve resolved through landmarks
    $k = loc_real_kind($loc);
    if (in_array($k, ['haven', 'wonder', 'delve', 'lair'], true) && ($pi = ph_img('lm-' . $k, 20)) !== '') return $pi;   // v1.5.2: landmark placeholder
    return ['hub' => '🏛️', 'market' => '🏪', 'village' => '🏘️', 'haven' => '⛺', 'ruin' => '🏚️', 'wonder' => '✨', 'lair' => '🐉', 'delve' => '🕳️'][loc_real_kind($loc)] ?? '📍';
}

/**
 * v0.9.3: the whole route from where the gnome stands to $toId, stop by stop.
 * Returns ['path' => routes, 'stops' => [[loc, route, steps, energy, lo, hi, minutes]...]] or null when there's no way.
 */
function dest_plan(array $u, int $toId): ?array
{
    $uid = (int)$u['id'];
    $here = player_node($u);
    $path = dest_path($uid, (int)$here['id'], $toId);
    if ($path === null) return null;
    $at = (int)$here['id'];
    $stops = [];
    foreach ($path as $r) {
        $to = (int)$r['a_id'] === $at ? (int)$r['b_id'] : (int)$r['a_id'];
        $loc = q_one('SELECT * FROM locations WHERE id = ?', [$to]);
        if (!$loc) return null;
        [$lo, $hi] = route_danger($u, $r);
        [$mins, $quick] = route_walk_minutes($u, $r);   // v0.9.7: a road far below you is a quick walk
        $stops[] = ['loc' => $loc, 'route' => $r, 'steps' => (int)$r['steps'], 'energy' => route_energy($u, $r), 'lo' => $lo, 'hi' => $hi, 'minutes' => $mins, 'quick' => $quick, 'game_minutes' => walk_game_minutes_shown($u, $r, $at),
            'closed' => road_closed($u, $r, $at)];   // 2.9.8: the planner walks every road; a closed one is marked (the walk there would be refused with these words)
        $at = $to;
    }
    $shut = null;
    foreach ($stops as $i => $st) if ($st['closed']) { $shut = $i; break; }
    return ['path' => $path, 'stops' => $stops, 'closed_at' => $shut];   // closed_at: the index of the first closed leg, or null
}

/** Location ids along the remembered route, starting with where the gnome is (for the map to highlight). [] when not heading anywhere. */
function dest_route_ids(array $u): array
{
    $id = (int)($u['dest_id'] ?? 0);
    if (!$id) return [];
    $here = player_node($u);
    $ids = [(int)$here['id']];
    $path = dest_path((int)$u['id'], (int)$here['id'], $id);
    if (!$path) return $ids;
    $at = (int)$here['id'];
    foreach ($path as $r) {
        $at = (int)$r['a_id'] === $at ? (int)$r['b_id'] : (int)$r['a_id'];
        $ids[] = $at;
    }
    return $ids;
}

/** v2.5.63: the GPS always stops at every stop, so there is nothing to choose any more: just say so. */
function dest_opts_html(array $u): string
{
    if (rw_on()) return '<span class="destopt">⏸️ You stop at every place on the way. Set off to go on.</span>';
    return '<span class="destopt">⏸️ ' . (rw_on() ? 'The guide line stops at every place' : 'The GPS stops at every stop') . '. Tap Set off to go on.</span>';
}

/**
 * The 🧭 route plan for heading to $toId: every stop in order with steps, energy and danger, totals, and Set off / Forget.
 * $continue = it's the remembered destination. Empty if the place doesn't exist.
 */
/** 2.7.45: fast travel lands at the region's market: offer it only when the walk from there to the destination is shorter than the walk from here (Clovercove is 3 legs from the Maplewold but 19 from Blossomreach Market). $n = the stops of the walk from here. */
function dest_fast_helps(int $uid, int $regionId, int $toId, int $n): bool
{
    $mid = (int)q_val("SELECT id FROM locations WHERE region_id = ? AND kind = 'market' ORDER BY id LIMIT 1", [$regionId]);
    if (!$mid) return true;
    $p = dest_path($uid, $mid, $toId);
    return $p !== null && count($p) < $n;
}

function dest_panel(array $u, int $toId, bool $continue = false): string
{
    $uid = (int)$u['id'];
    $to = q_one('SELECT l.*, rg.gnomish_name AS region_name FROM locations l LEFT JOIN regions rg ON rg.id = l.region_id WHERE l.id = ?', [$toId]);
    if (!$to) return '';
    $here = player_node($u);
    $name = dest_name($uid, $to);
    $fromName = e(dest_name($uid, $here));
    // v2.0.84: slimmer card: one title row (kicker, name, where from, forget), one line of facts, the stop list and the walking options folded, one Set off button
    $head = '<div class="dphead"><div class="dpwho"><span class="dpkick">🧭 ' . ($continue ? 'Heading to' : 'Head to') . '</span> <b class="dptitle">' . e($name) . '</b>'
        . '<span class="dpsub">' . ($to['region_name'] ? e((string)$to['region_name']) . ' · ' : '') . 'from ' . $fromName . '</span></div>';
    $forget = '<form method="post" action="' . e(url('adventure.php')) . '" class="inline dpforget">' . csrf_field() . '<input type="hidden" name="do" value="dest_forget"><input type="hidden" name="back" value="world.php"><button class="dpx" title="Forget this route" aria-label="Forget this route">✕</button></form>';
    if ((int)$here['id'] === $toId) return '<div class="box destpanel" id="gopanel">' . $head . '</div><p>🎩 You’re here!</p></div>';
    $busy = active_expedition($uid) !== null;
    $plan = dest_plan($u, $toId);
    if ($plan === null) return '<div class="box destpanel" id="gopanel">' . $head . '</div><p class="muted">You don’t know a way there from here yet. Explore off the road to find new paths.</p></div>';
    $stops = $plan['stops'];
    $n = count($stops);
    $steps = $energy = $mins = $quickN = 0;
    foreach ($stops as $s) { $steps += $s['steps']; $energy += $s['energy']; $mins += $s['minutes']; $quickN += $s['quick'] ? 1 : 0; }
    $gm = array_map(fn($s) => $s['game_minutes'] ?? null, $stops);
    if ($stops && !in_array(null, $gm, true)) $mins = array_sum($gm);   // lasting marks, tile walk, game clock: the game minutes the walk will charge
    $h = '<div class="box destpanel" id="gopanel">' . $head . $forget . '</div>';
    $h .= '<p class="dppills"><span class="dppill">' . $steps . ' steps</span><span class="dppill">⚡' . $energy . '</span>'
        . '<span class="dppill">⏱ ' . ($mins > 0 ? nice_time($mins * 60) : 'no time') . '</span>' . ($quickN ? '<span class="dppill">💨 ' . $quickN . ' quick walk' . ($quickN === 1 ? '' : 's') . '</span>' : '')
        . (place_known($uid, $to) && route_dest_ruined($uid, $to) ? ' ' . ruined_pill_html() : '') . '</p>';   // 2.9.89: in ruins, and Set off stays (the walk is allowed)
    $passed = [];
    if ((int)($u['dest_id'] ?? 0) === $toId) $passed = array_values(array_filter(dest_trail($u), fn($id) => $id !== (int)$here['id']));   // v0.9.5: stops already passed on this journey
    if ($n > 1 || $passed) {   // a single hop has nothing to list
        $h .= '<details class="dpplan"><summary>🛣️ ' . $n . ' stop' . ($n === 1 ? '' : 's') . ' on the way</summary><ol class="routeplan dptrack">';
        if (count($passed) > 6) { $h .= '<li class="rp done"><span class="rpmark">✅</span><span class="rpname"><small class="muted">+ ' . (count($passed) - 6) . ' earlier</small></span></li>'; $passed = array_slice($passed, -6); }
        foreach ($passed as $pid) {
            if ($pl = q_one('SELECT * FROM locations WHERE id = ?', [$pid])) {
                $h .= '<li class="rp done"><span class="rpmark">✅</span><span class="rpname">' . dest_icon($pl) . ' ' . e(dest_name($uid, $pl)) . '<small>passed</small></span></li>';
            }
        }
        $h .= '<li class="rp here"><span class="rpmark">🎩</span><span class="rpname">' . e(dest_name($uid, $here)) . '<small>you are here</small></span></li>';
        foreach ($stops as $i => $s) {
            $last = $i === $n - 1;
            $h .= '<li class="rpleg' . ($s['closed'] ? ' closed' : '') . '">' . ($s['closed'] ? closed_tag_html($s['closed']) . ' · ' : '') . $s['steps'] . ' steps · ⚡' . $s['energy'] . ($s['quick'] ? ' · 💨 quick walk' : '') . '</li>';
            $h .= '<li class="rp ' . ($last ? 'dest' : ($i === 0 ? 'next' : 'ahead')) . '"><span class="rpmark">' . ($last ? '🏁' : dest_icon($s['loc'])) . '</span><span class="rpname">' . e(dest_name($uid, $s['loc']))
                . '<small>' . ($last ? 'destination' : ($i === 0 ? 'next stop' : '')) . '</small></span><span class="rplv">Lv ' . $s['lo'] . ($s['hi'] > $s['lo'] ? '–' . $s['hi'] : '') . '</span></li>';
        }
        $h .= '</ol></details>';
    } else {   // one hop: the level badge is the only thing the list would have added
        $h .= '<p class="dpone"><span class="rplv">Lv ' . $stops[0]['lo'] . ($stops[0]['hi'] > $stops[0]['lo'] ? '–' . $stops[0]['hi'] : '') . '</span></p>';
    }
    // Another region you can fast travel to: say so (the gnome chooses)
    $rid = (int)($to['region_id'] ?? 0);
    $fast = '';
    if ($rid && $rid !== (int)($here['region_id'] ?? 0) && $n > 1 && can_fast_travel($u, $rid) && dest_fast_helps($uid, $rid, $toId, $n)) {
        require_once __DIR__ . '/seek.php';
        $fast = '<p class="dpfast"><a class="btn alt" href="' . e(url('world.php?tab=travel#fasttravel')) . '">🧭 Fast travel to ' . e((string)$to['region_name']) . ' · ' . money(seek_travel_cost($u, $rid)) . '</a></p>';
    }
    $shut = $plan['closed_at'];   // 2.9.8: the way runs through a closed road: say so plainly, with the words the walk would be refused with
    if ($shut !== null) {
        $sc = $stops[$shut]['closed'];
        $legFrom = $shut === 0 ? $here : $stops[$shut - 1]['loc'];
        $h .= '<div class="box notice gatenote closednote dpclosed">' . closed_tag_html($sc) . '<p class="dpclosedwhere">'
            . ($shut === 0 ? 'The first road, to ' . e(dest_name($uid, $stops[0]['loc'])) . ', is closed.'
                : 'The way is closed between ' . e(dest_name($uid, $legFrom)) . ' and ' . e(dest_name($uid, $stops[$shut]['loc'])) . ' (leg ' . ($shut + 1) . ' of ' . $n . '). ' . (rw_on() ? 'You can follow it' : 'The GPS can take you') . ' as far as ' . e(dest_name($uid, $legFrom)) . '.')
            . '</p>' . $sc['html'] . '</div>';
    }
    if ($busy) return $h . $fast . '<p class="muted">Finish the walk you’re on first.</p></div>';
    $first = $plan['path'][0];
    $h .= '<form method="post" action="' . e(url('adventure.php')) . '" class="destgo">' . csrf_field()
        . '<input type="hidden" name="do" value="start"><input type="hidden" name="dest" value="' . $toId . '">'
        . '<p class="dpopts">' . dest_opts_html($u) . '</p>' . $fast
        . '<div class="dpgobar"><button class="btn dpset' . ($shut === 0 ? ' isclosed" aria-disabled="true' : '') . '">' . ($shut === 0 ? 'Closed · ' : '') . '▶ Set off · ' . (int)$first['steps'] . ' steps to ' . e(dest_name($uid, $stops[0]['loc'])) . '</button></div></form>';
    return $h . '</div>';
}

/** Remember (or forget, with 0) where the gnome is heading. */
function dest_set(int $uid, int $locId): void
{
    if ($locId && !q_val('SELECT 1 FROM locations WHERE id = ?', [$locId])) return;
    q('UPDATE users SET dest_id = ?, dest_chain = 0, dest_legs = 0, dest_trail = NULL WHERE id = ?', [$locId ?: null, $uid]);
}

/** v0.9.5: the stops already passed on this journey (location ids, oldest first). */
function dest_trail(array $u): array
{
    return array_values(array_unique(array_filter(array_map('intval', explode(',', (string)($u['dest_trail'] ?? ''))))));
}

function dest_trail_save(int $uid, array $ids): void
{
    q('UPDATE users SET dest_trail = ? WHERE id = ?', [$ids ? implode(',', array_slice(array_values(array_unique(array_map('intval', $ids))), -40)) : null, $uid]);
}

/** Save the keep-walking / pause-at-towns choices from a posted form. */
function dest_save_opts(int $uid): void
{
    q('UPDATE users SET dest_auto = ?, dest_pause_towns = ? WHERE id = ?', [isset($_POST['dest_auto']) ? 1 : 0, isset($_POST['dest_pause']) ? 1 : 0, $uid]);
}

/** Set off: remember the goal, store the leg count and start the first leg. [ok, message] */
function dest_set_off(array $u, int $toId): array
{
    $uid = (int)$u['id'];
    if (!q_val('SELECT 1 FROM locations WHERE id = ?', [$toId])) return [false, 'That place doesn’t exist.'];
    $plan = dest_plan($u, $toId);
    if ($plan === null || !$plan['path']) return [false, 'You don’t know a way there from here.'];
    $keep = (int)($u['dest_id'] ?? 0) === $toId ? dest_trail($u) : [];   // same goal as before: keep the stops already passed
    $from = (int)player_node($u)['id'];
    [$ok, $msg] = start_expedition($u, (int)$plan['path'][0]['id']);
    if ($ok) {
        dest_set($uid, $toId);
        dest_trail_save($uid, array_merge($keep, [$from]));
        q('UPDATE users SET dest_legs = ? WHERE id = ?', [count($plan['path']), $uid]);
        dest_save_opts($uid);
    }
    return [$ok, $msg];
}

/**
 * After a walk's arrival on a remembered route: remember the stop and stop there (v2.5.63: the GPS never walks on by itself). Returns null (nothing
 * to say: not heading anywhere, or the goal was reached) or [false, message]. Call AFTER the finished walk is saved.
 */
function dest_chain_after_arrival(int $uid): ?array
{
    $u = q_one('SELECT * FROM users WHERE id = ?', [$uid]);
    if (!$u || !(int)($u['dest_id'] ?? 0)) return null;
    $destId = (int)$u['dest_id'];
    $here = player_node($u);
    if ((int)$here['id'] === $destId) { dest_set($uid, 0); return null; }
    dest_trail_save($uid, array_merge(dest_trail($u), [(int)$here['id']]));   // v0.9.5: remember we passed here
    // v2.5.63: the GPS always stops at every stop (towns, rest stops and every pass-through place); the player taps Set off to go on.
    // The old keep-walking / pause-at-towns options are gone (the columns stay in the schema, written but no longer read).
    return [false, '🧭 Stopped at ' . $here['name'] . (rw_on() ? '. Look around, then go on when you like.' : '. Look around, then tap Set off to go on.')];
}

/** For the Today page and the World page: [location, stops left] while heading somewhere, else null (and clears it on arrival). */
function dest_status(array $u): ?array
{
    $id = (int)($u['dest_id'] ?? 0);
    if (!$id) return null;
    $here = player_node($u);
    if ((int)$here['id'] === $id) {
        dest_set((int)$u['id'], 0);
        return null;
    }
    $loc = q_one('SELECT * FROM locations WHERE id = ?', [$id]);
    $path = $loc ? dest_path((int)$u['id'], (int)$here['id'], $id) : null;
    return $loc && $path !== null ? [$loc, count($path)] : null;
}

/**
 * While walking a leg of the remembered route: ['loc' => goal, 'k' => leg number, 'n' => legs, 'left' => stops left,
 * 'next' => the stop after this leg's end (or null), 'next_energy' => its leg's energy]. Null when not on the route.
 */
function dest_walk_info(array $u, array $exp): ?array
{
    $id = (int)($u['dest_id'] ?? 0);
    if (!$id || ($exp['kind'] ?? 'walk') !== 'walk') return null;
    $uid = (int)$u['id'];
    $loc = q_one('SELECT * FROM locations WHERE id = ?', [$id]);
    $path = $loc ? dest_path($uid, (int)$exp['from_id'], $id) : null;
    if (!$path || (int)$path[0]['id'] !== (int)$exp['route_id']) return null;
    $left = count($path);
    $n = max((int)($u['dest_legs'] ?? 0), $left);
    $info = ['loc' => $loc, 'k' => max(1, $n - $left + 1), 'n' => $n, 'left' => $left, 'next' => null, 'next_energy' => 0];
    if ($left > 1) {
        $info['next'] = q_one('SELECT * FROM locations WHERE id = ?', [(int)$path[1]['a_id'] === (int)$exp['to_id'] ? (int)$path[1]['b_id'] : (int)$path[1]['a_id']]);
        $info['next_energy'] = route_energy($u, $path[1]);
    }
    return $info;
}

/** v1.0.4: a one-line "carry on" bar for a town or rest stop page while a route is remembered and the gnome is standing still. */
function dest_resume_html(array $u): string
{
    $ds = dest_status($u);
    if (!$ds || active_expedition((int)$u['id'])) return '';
    [$loc, $left] = $ds;
    $pl = dest_plan($u, (int)$loc['id']);
    $shut = $pl ? $pl['closed_at'] : null;
    // 2.9.10: the closed mark sits in its own group (it used to stretch into a long red bar), and when the FIRST road is closed Set off is greyed
    // with "Closed" as in dest_panel() (tapping it still gets the refusal and its words)
    return '<form method="post" action="' . e(url('adventure.php')) . '" class="box destresume' . ($shut !== null ? ' hasclosed' : '') . '">' . csrf_field()
        . '<input type="hidden" name="do" value="start"><input type="hidden" name="dest" value="' . (int)$loc['id'] . '">'
        . (((int)($u['dest_auto'] ?? 1)) ? '<input type="hidden" name="dest_auto" value="1">' : '') . (((int)($u['dest_pause_towns'] ?? 0)) ? '<input type="hidden" name="dest_pause" value="1">' : '')
        . '<span class="drwhere">🏁 Heading to <b>' . e(dest_name((int)$u['id'], $loc)) . '</b> · ' . (int)$left . ' stop' . ($left === 1 ? '' : 's') . ' left</span> '
        . ($shut !== null ? '<span class="drclosed">' . closed_tag_html($pl['stops'][$shut]['closed']) . ($shut > 0 ? ' <small class="muted">further on</small>' : '') . '</span> ' : '')   // 2.9.8
        . '<span class="drgo"><button class="btn small' . ($shut === 0 ? ' isclosed" aria-disabled="true' : '') . '">' . ($shut === 0 ? 'Closed · ' : '') . '▶ Set off</button> <a class="small" href="' . e(url('world.php#gopanel')) . '">Route</a></span></form>';
}

/**
 * v2.0.65: the trip strip shown on every page while a route is remembered (walking a leg, or paused at a stop): where to, leg k of n,
 * what comes next, a progress bar. Tap it for the route card. '' when there is no route.
 */
function dest_strip_html(array $u): string
{
    $ds = dest_status($u);
    if (!$ds) return '';
    $uid = (int)$u['id'];
    [$goal, $left] = $ds;
    $exp = active_expedition($uid);
    $n = max((int)($u['dest_legs'] ?? 0), (int)$left);
    $dw = $exp ? dest_walk_info($u, $exp) : null;
    if ($exp && !$dw) return '';   // walking something else (explore, delve, a side path)
    $k = $dw ? (int)$dw['k'] : max(1, $n - (int)$left + 1);
    $done = $dw ? $k - 1 : $n - (int)$left;
    $pct = (int)round(max(0, min($n, $done)) * 100 / max(1, $n));
    $next = $dw ? ($dw['next'] ?? null) : null;
    $line = $dw ? 'Leg ' . $k . ' of ' . $n . ($next ? ' · then ' . e(dest_name($uid, $next)) : ' · last leg')
                : (int)$left . ' stop' . ((int)$left === 1 ? '' : 's') . ' left · paused';
    return '<a class="tripstrip" href="' . e(url('world.php#gopanel')) . '"><span class="tskick">🧭 ' . ($dw ? 'On the way to ' : 'Heading to ') . '<b>' . e(dest_name($uid, $goal)) . '</b></span>'
        . '<span class="tsline">' . $line . '</span>'
        . '<progress class="tsbar" max="100" value="' . $pct . '" aria-label="Trip progress"></progress></a>';
}
