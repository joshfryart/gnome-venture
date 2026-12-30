<?php
declare(strict_types=1);

require_once __DIR__ . '/combat_math.php';   // v2.0.5: d(), attack_roll, damage, scale_creature, foe_hits ... shared with trek_fight.php
require_once __DIR__ . '/garden_logic.php';
require_once __DIR__ . '/adventure_data.php';
require_once __DIR__ . '/gathering.php';
require_once __DIR__ . '/catalog.php';   // guide_item_slug() for guide drops and delve chests
require_once __DIR__ . '/explore.php';
require_once __DIR__ . '/landmarks.php';
require_once __DIR__ . '/road_life.php';   // v1.9.3: anti-repeat memory, cond tags, ambient lines

/**
 * Adventuring: walking routes between villages. Each route has a few steps; each step is a
 * creature, a problem or a find. Losing a fight never costs items: you wake up where you started.
 * All rolls happen on the server.
 */

const CALLING_ABILITIES = [
    '' => ['Gnome Pluck', 'A determined swing: +3 to hit and +3 damage.'],
    'rootwarden' => ['Bark Skin', 'Your skin hardens like bark: damage you take is halved for 3 rounds.'],
    'bloomcaller' => ['Befriend', 'Charm the creature into leaving peacefully (Charm check). Half XP, no drops, but no fighting.'],
    'thornblade' => ['Thorn Flurry', 'Strike twice in one turn.'],
    'seedkeeper' => ['Spore Burst', 'A cloud of spores that always hits: 2d6 + Lore damage.'],
    'wayfinder' => ['Aimed Shot', 'A careful sling shot: roll twice, keep the best, +2 damage.'],
    'brewroot' => ['Bitter Brew', 'Throw a vial: 1d6 now, and 2 poison damage every round after.'],
];

function luck_mod(array $u): int
{
    return stat_mod(eff_stat($u, 'luck'));
}

/** v0.7.75: how much of its XP and Petals an area still gives this gnome (100 = all of it). Items are never scaled. */
function outlevel_percent(array $u, int $areaLevel): int
{
    if (rw_on()) $areaLevel = min(gnome_max_level(), intdiv(max(1, $areaLevel) + 19, 20) * 20);   // the five regions: 20 levels each, so nothing is outgrown before the top of its region
    $gap = (int)$u['level'] - $areaLevel - (int)setting('outlevel_grace');
    if ($gap <= 0) return 100;
    return max((int)setting('outlevel_min_percent'), 100 - $gap * (int)setting('outlevel_step_percent'));
}

/** v0.7.75: a reward number scaled by an outlevel percent (never below 1 if it was above 0). */
function outlevel_scale(int $n, int $pct): int
{
    return $pct >= 100 || $n <= 0 ? $n : max(1, (int)round($n * $pct / 100));
}

/** v0.7.75: the note added to a log line when an area has been outgrown. */
function outlevel_note(int $pct): string
{
    return $pct >= 100 ? '' : ' (you’ve outgrown these parts: ' . $pct . '%)';
}

/** v0.7.75: scale the XP and Petals numbers in an effect string, e.g. "xp:5+coins:10-20+item:x:1". Other parts are left alone. */
function outlevel_fx(string $fx, int $pct): string
{
    $parts = [];
    foreach (explode('+', $fx) as $part) {
        [$k, $v] = array_pad(explode(':', $part, 2), 2, '');
        if ($k === 'xp' && preg_match('/^\d+$/', $v)) {
            $part = 'xp:' . outlevel_scale((int)$v, $pct);
        } elseif ($k === 'coins' && preg_match('/^\d+(-\d+)?$/', $v)) {
            $part = 'coins:' . implode('-', array_map(fn($n) => outlevel_scale((int)$n, $pct), explode('-', $v)));
        }
        $parts[] = $part;
    }
    return implode('+', $parts);
}

/** The gnome's fighting numbers, from stats, level and calling. $pals = true only for road, lair and delve fights (Puzzle Pals road perk); Treks never pass it. */
function gnome_combat(array $u, bool $pals = false): array
{
    $lvl = (int)$u['level'];
    $sk = [];   // v2.0.92: the pals' combat skills (ppal_skills); empty unless pals come along, so a gnome without pals fights exactly as before
    $pal = 0;   // v2.0.88: the Puzzle Pals road perk: +N Grit, Nimble and Hardiness modifiers in road, lair and delve fights (Treks and contests use other code)
    if ($pals && setting('ppal_party') === '1') { require_once __DIR__ . '/puzzle_pals.php'; if ((int)$u['level'] >= PPAL_PARTY_LEVEL) { $pal = ppal_perks($u)['road']; $sk = ppal_skills($u); } }
    $tonic = !empty($sk['tonic']) && active_buff($u) ? (int)$sk['tonic'] : 0;   // v2.3.8 Boon tonic: a meal or potion boost is on, so Grit and Nimble count more
    $grit = eff_mod($u, 'grit') + $pal + $tonic;
    $nim = eff_mod($u, 'nimble') + $pal + $tonic;
    return [   // v0.9.1: calling numbers now come from the tier table (calling_perk)
        'max_hp' => max(10, (rw_on() ? 30 : 20) + 3 * $lvl + 5 * (eff_mod($u, 'hardiness') + $pal) + calling_perk($u, 'hp_bonus') + ($sk['bulwark'] ?? 0)),
        'ac' => 10 + $nim + intdiv($lvl, 4) + calling_perk($u, 'def_bonus') + ($sk['foot'] ?? 0),
        'atk' => 2 + intdiv($lvl, 2) + max($grit, $nim + calling_perk($u, 'atk_nimble')) + calling_perk($u, 'atk_bonus'),
        'dmg_die' => 8,
        'dmg_bonus' => max(0, $grit) + intdiv($lvl, 4) + calling_perk($u, 'dmg_bonus') + ($sk['edge'] ?? 0),
        'crit_from' => calling_perk($u, 'crit_from', 20),
        'luck_crit' => luck_percent($u) + ($sk['petal'] ?? 0),   // % chance any hit becomes a crit (2 Luck = 0.05% by default)
    ] + ($sk ? ['pal' => $sk] : []);
}

function player_node(array $u): array
{
    $loc = $u['location_id'] ? q_one('SELECT * FROM locations WHERE id = ?', [$u['location_id']]) : null;
    if ($loc) return $loc;
    // First visit: start at your home village (or the hub if you have no home yet)
    $loc = $u['home_village_id'] ? q_one('SELECT * FROM locations WHERE id = ?', [$u['home_village_id']]) : null;
    if (!$loc && !empty($u['region_id'])) {
        $loc = q_one("SELECT * FROM locations WHERE region_id = ? AND kind = 'village' ORDER BY sort_order LIMIT 1", [$u['region_id']]);
    }
    $loc ??= q_one("SELECT * FROM locations WHERE kind = 'hub' LIMIT 1") ?? q_one('SELECT * FROM locations ORDER BY id LIMIT 1');
    q('UPDATE users SET location_id = ?, location = ? WHERE id = ?', [$loc['id'], $loc['region'], $u['id']]);
    return $loc;
}

/** Routes from a place, with the place at the other end. */
function routes_from(int $locId): array
{
    $out = [];
    foreach (q('SELECT * FROM routes WHERE a_id = ? OR b_id = ?', [$locId, $locId])->fetchAll() as $r) {
        $other = (int)$r['a_id'] === $locId ? (int)$r['b_id'] : (int)$r['a_id'];
        $r['to'] = q_one('SELECT l.*, reg.gnomish_name AS region_name FROM locations l LEFT JOIN regions reg ON reg.id = l.region_id WHERE l.id = ?', [$other]);
        $out[] = $r;
    }
    usort($out, fn($a, $b) => $a['level'] <=> $b['level']);
    return $out;
}

function active_expedition(int $uid): ?array
{
    return q_one("SELECT * FROM expeditions WHERE user_id = ? AND status = 'active' ORDER BY id DESC LIMIT 1", [$uid]);
}

/** A page that has to wait for the end of a walk: go to the walk, which then says so with a button to turn back (road_bounce_html()). */
function road_bounce(): never
{
    if (rw_on()) $_SESSION['road_bounce'] = 1;
    else flash('You’re still on the road.', 'err');
    redirect('adventure.php');
}

/** That one line on the walk page, once; '' when nobody was sent here. */
function road_bounce_html(int $uid, ?array $exp): string
{
    if (empty($_SESSION['road_bounce'])) return '';
    unset($_SESSION['road_bounce']);
    if (!$exp || !empty($exp['encounter'])) return '';
    require_once __DIR__ . '/destination.php';
    $wild = ($exp['kind'] ?? '') === 'explore';
    $to = $wild ? null : q_one('SELECT * FROM locations WHERE id = ?', [(int)$exp['to_id']]);
    $name = $to ? dest_name($uid, $to) : '';
    return '<form method="post" class="roadback" role="status">' . csrf_field() . '<input type="hidden" name="do" value="' . ($wild ? 'return' : 'trail_back') . '"><p>'
        . ($wild ? 'You are off the path.' : 'You are on the road' . ($name !== '' && $name !== '???' ? ' to <b>' . e($name) . '</b>' : '') . '.') . '</p><button class="btn alt">' . ($wild ? 'To the road' : 'Turn back') . '</button></form>';
}

/** Safe bases: markets, the hub, and any village where this gnome owns a garden. */
function is_safe_base(array $u, int $locId): bool
{
    static $cache = [];
    $key = $u['id'] . ':' . $locId;
    if (!isset($cache[$key])) {
        $kind = q_val('SELECT kind FROM locations WHERE id = ?', [$locId]);
        $cache[$key] = in_array($kind, ['market', 'hub', 'haven'], true)   // havens are safe stops (v0.7.26)
            || (bool)q_val('SELECT 1 FROM plots WHERE user_id = ? AND village_id = ?', [$u['id'], $locId]);
    }
    return $cache[$key];
}

/** v0.9.7: is this gnome's easy-roads switch on (users.easy_roads)? */
function easy_roads_on(array $u): bool
{
    return (int)($u['easy_roads'] ?? 0) === 1;
}

/** v0.9.7: the top level an easy road lets near-home encounters reach: easy_roads_gap below the gnome, never under 1. */
function easy_road_cap(array $u): int
{
    return max(1, gnome_level_cap((int)$u['level']) - (int)setting('easy_roads_gap'));
}

/** v0.9.7: is this place near home for the gnome: a safe base (town, hub, haven, a village with their garden) or their home village? */
function near_home(array $u, int $locId): bool
{
    return is_safe_base($u, $locId) || ((int)($u['home_village_id'] ?? 0) !== 0 && (int)$u['home_village_id'] === $locId);
}

/**
 * Danger for this gnome on this path:
 * - paths touching a place near home (a town, a haven, a village with their garden, their home) match the gnome's level, never
 *   below the region's own level (v0.9.7: they used to follow the region's level, so a level 28 gnome met level 1-2 creatures
 *   next to home). With easy roads on they stay at most easy_roads_gap levels below the gnome, and never meet bosses.
 * - other roads and gentle side paths keep the level of the region they lead into (until road_fixed_below)
 * - everything further out (and any path marked "fixed") uses its set level range
 * Returns [min, max, scaled].
 */
function route_danger(array $u, array $route): array
{
    if (rw_on()) return route_band($u, $route);
    // v0.7.43: never easier than the recommended level of the region the path is in (the far end, for roads between regions)
    $floor = max(location_min_level((int)$route['a_id']), location_min_level((int)$route['b_id']));
    $u['level'] = gnome_level_cap((int)$u['level']);   // 3.0.02: danger that follows the gnome stops at the top level
    if (!(int)$route['fixed'] && (near_home($u, (int)$route['a_id']) || near_home($u, (int)$route['b_id']))) {   // v0.9.7
        $lvl = max(1, (int)$u['level'], $floor);
        if (easy_roads_on($u)) $lvl = min($lvl, easy_road_cap($u));
        return [$lvl, $lvl, true];
    }
    // v0.7.57 (Joshua): roads and gentle paths in regions below the road_fixed_below level stay at the region's own level,
    // so places you've outgrown stay easy to get around; only wandering off the road climbs with you. Higher regions match your level.
    $gentle = $floor < (int)setting('road_fixed_below') ? max(1, $floor) : max(1, (int)$u['level'], $floor);
    if (($route['kind'] ?? '') === 'road' || (($route['kind'] ?? '') === 'side' && !(int)$route['fixed'])) {   // v0.7.24: roads (and gentle side paths)
        return [$gentle, $gentle, true];
    }
    // v0.7.85: fixed-route levels are stored as absolute values (roads.php), so use them as they are; never above 40 (world v2: 57, a band-top lair's path)
    $cap = world_route_cap();
    $min = min($cap, max(1, (int)$route['min_level']));
    return [$min, min($cap, max($min, (int)$route['max_level'])), false];
}

/** The five regions: every path has the level band of its zone, wherever the gnome lives. Easy roads still hold a path near home a few levels below the gnome. */
const RW_ROUTE_CAP = 102;
function route_band(array $u, array $route): array
{
    $min = min(RW_ROUTE_CAP, max(1, (int)$route['min_level']));
    $max = min(RW_ROUTE_CAP, max($min, (int)$route['max_level']));
    $floor = max(location_min_level((int)$route['a_id']), location_min_level((int)$route['b_id']));
    if ($max < $floor) $min = $max = min(RW_ROUTE_CAP, $floor);   // a path nobody gave a band (1-1)
    if (!easy_roads_on($u) || (int)$route['fixed'] || !(near_home($u, (int)$route['a_id']) || near_home($u, (int)$route['b_id']))) return [$min, $max, false];
    $cap = easy_road_cap($u);
    return [min($min, $cap), min($max, $cap), true];
}

/**
 * v0.9.7: the walking time of a path for this gnome, in minutes, and whether it is a quick walk: a path whose top level is
 * low_road_gap or more levels below the gnome takes low_road_time_pct % of its time. [minutes, quick]
 */
function route_walk_minutes(array $u, array $route): array
{
    $mins = (int)$route['minutes'];
    if ($mins > 0 && !empty($u['id'])) {   // 2.6.33: Spring in Step perk; F05 lasting marks, the larger of the two
        [$sp, $mk] = mark_vs_old((int)$u['id'], 'walk', mark_ctx_route($u, $route), 'spring_step', 'perk_spring_step');
        if ($sp > 0) $mins = max(1, (int)round($mins * (100 - $sp) / 100));
        $mins = mark_less($mins, $mk, 1);
    }
    $pct = (int)setting('low_road_time_pct');
    if ($mins <= 0 || $pct >= 100) return [$mins, false];
    [, $hi] = route_danger($u, $route);
    if ($hi > (int)$u['level'] - max(1, (int)setting('low_road_gap'))) return [$mins, false];
    return [max(0, (int)round($mins * $pct / 100)), true];
}

function route_energy(array $u, array $route): int
{
    if (($route['kind'] ?? 'road') === 'road' && calling_perk($u, 'free_walks') > 0) return 0;   // v0.9.1: Master Wayfinders walk roads for free (the old halving is gone)
    $cost = rw_on() && !empty($u['id']) ? game_action_energy('walk', game_here_code((int)$u['id'])) : max(1, intdiv((int)$route['steps'], 3));   // v0.7.23 scale: 1 for a short walk, 2 for a long one
    if (($route['kind'] ?? 'road') === 'road' && !empty($u['id'])) {   // 2.6.33: Light Feet perk
        require_once __DIR__ . '/player_perks.php';
        $cost = max(0, $cost - player_perk_pct((int)$u['id'], 'light_feet', 'perk_light_feet'));
    }
    return $cost;
}

function start_expedition(array $u, int $routeId): array
{
    if (active_expedition((int)$u['id'])) return [false, 'You’re already on the road.'];
    require_once __DIR__ . '/trek_data.php';
    if (trek_inside((int)$u['id'])) return [false, 'You’re on a trek. Leave the trek first.'];   // v1.8.0
    if (ts($u['community_shift_until'] ?? null) > time()) return [false, 'You’re on a tending shift at the community garden. Finish or end it first.'];
    $here = player_node($u);
    $route = q_one('SELECT * FROM routes WHERE id = ? AND (a_id = ? OR b_id = ?)', [$routeId, $here['id'], $here['id']]);
    if (!$route) return [false, 'That path doesn’t start here.'];
    $to = (int)$route['a_id'] === (int)$here['id'] ? (int)$route['b_id'] : (int)$route['a_id'];
    if (($route['kind'] ?? 'road') === 'side') {   // v0.7.24: side paths only lead to places you've found
        require_once __DIR__ . '/roads.php';
        $dest = q_one('SELECT * FROM locations WHERE id = ?', [$to]);
        $sign = $dest && world_v2_signposted_from(['to' => $dest] + $route, (int)$here['id']);   // world v2: a signposted path out of the region, behind its own door
        if (!$dest || (!on_road($to) && !place_known((int)$u['id'], $dest) && !$sign)) return [false, 'You don’t know the way there yet. Explore off the road to find it.'];
        if ($sign && ($door = world_v2_door_refusal((int)$u['id'], $here, $dest)) !== '') return [false, $door];
    }
    if (rw_on() || setting('seals_open') === '1') {   // 2.8.85: a Seal door on the border (the way back is never closed: seals.php)
        $toRegion = (int)q_val('SELECT region_id FROM locations WHERE id = ?', [$to]);
        if ($toRegion && (int)($here['region_id'] ?? 0) && $toRegion !== (int)$here['region_id']) {
            require_once __DIR__ . '/seals.php';
            if (($warden = seal_warden_message((int)$u['id'], (int)$here['region_id'], $toRegion)) !== '') return [false, $warden];
        }
    }
    require_once __DIR__ . '/road_kinds.php';   // 2.7.00: ferry, tunnel, pass, toll, overgrown, flooded roads
    if (($rkWhy = rk_start_check($u, $route)) !== null) return [false, $rkWhy];
    require_once __DIR__ . '/trail_tiles.php';   // graphical navigation 2d
    $trail = trail_on();   // tile walk: one energy to step on, the rest of the Trail is free; a timer walk is unchanged
    $cost = $trail ? trail_base_cost($u, $route) : route_energy($u, $route);
    $mkWalk = mark_charges_ready((int)$u['id'], 'first_walk_from_to_the_stop', mark_ctx_walk((int)$here['id'], $to, (int)$route['id']));   // A1/A3 lasting marks: taken once the walk starts
    $staffWear = null;
    $roadFree = $cost === 0;   // v0.9.1: a Master Wayfinder's road walk is already free
    if ($cost > 0 && staff_free((int)$u['id'])) {   // v0.7.30: the walking staff carries you (v0.7.86: and wears a little); v0.9.1: a free walk doesn't touch the staff
        $cost = 0;
        $staffWear = calling_perk($u, 'staff_no_wear') > 0 ? null : tool_use((int)$u['id'], 'staff');   // v0.9.1: Master Wayfinder's staff never wears
    }
    $quick = q('UPDATE users SET ev_quickwalk = 0 WHERE id = ? AND ev_quickwalk = 1', [$u['id']])->rowCount() === 1;   // fireflies (v0.7.31): an instant walk, free roads too (v0.9.1 review)
    if ($quick) $cost = 0;
    $preMk = $cost;
    $cost = mark_charge_energy($mkWalk, $cost);   // A1 after Wayfinder, staff and fireflies: a walk already free keeps its charge
    if ($cost > 0 && !spend_energy((int)$u['id'], $cost)) return [false, "You need $cost energy for this walk. Rest or eat something first."];
    [$rkMin, $rkPetals, $rkNote] = rk_start_costs($u, $route);   // 2.7.00 road kinds: a ferry takes Petals, an overgrown or flooded road takes longer, a toll road settles its time at the first stretch
    if ($rkPetals > 0 && !take_petals((int)$u['id'], $rkPetals, 'ferry')) {
        if ($cost > 0) q('UPDATE users SET energy = energy + ? WHERE id = ?', [$cost, $u['id']]);   // somebody spent the Petals meanwhile: give the energy back
        return [false, 'The ferry costs ' . $rkPetals . ' Petals and you do not have them.'];
    }
    if (rk_of((int)$route['id'])) { require_once __DIR__ . '/almanac_pages.php'; almanac_unlock_2700((int)$u['id'], 'roadkinds'); }   // 2.7.00: the Special roads page
    $rkSecs = function_exists('trail_sections') ? max(1, (int)trail_sections($route)) : max(1, (int)$route['steps']);
    $rkDefer = $trail && (rk_of((int)$route['id'])['kind'] ?? '') === 'toll';   // a toll road on the tile map is charged when the toll is answered (rk_toll_apply)
    $mkSaved = 0;
    $mkWalkIds = ['from' => (int)$here['id'], 'to' => $to, 'route' => (int)$route['id']];
    $mkPct = walk_mark_pct($u, (int)$here['id'], $to, (int)$route['id']);   // F05 lasting marks: % less game time for this walk (0 with marks off)
    if (!$rkDefer) {
        if ($mkPct > 0) $mkSaved = walk_charge_minutes($u, $mkWalkIds, $rkSecs, gclock_time_cost('travel') + max(0, (int)$rkMin));
        else {
            gclock_charge((int)$u['id'], 'travel', $rkSecs);   // sleep-days: game time per trail section
            if ($rkMin > 0) rk_charge_travel((int)$u['id'], $rkSecs, $rkMin);
        }
    }
    $gc = gnome_combat($u, true);
    $gc['max_hp'] += mark_fx((int)$u['id'], 'hp', mark_ctx_walk((int)$here['id'], $to, (int)$route['id']));   // F20 lasting marks: on this road
    [$min, $max, $scaled] = route_danger($u, $route);
    [$mins, $quickWalk] = route_walk_minutes($u, $route);   // v0.9.7: a road far below you is a quick walk
    if (setting('climate_on') === '1') {   // v0.8.9: some climates make walks into the region slower
        require_once __DIR__ . '/climate.php';
        $walk = climate_fx((int)q_val('SELECT region_id FROM locations WHERE id = ?', [$to]))['walk'] ?? 0;
        if ($walk) $mins = max(0, (int)round($mins * (1 + $walk / 100)));
    }
    $newExp = db_insert('expeditions', [
        'level' => random_int($min, $max), 'scaled' => $scaled ? 1 : 0,
        'user_id' => $u['id'], 'from_id' => $here['id'], 'to_id' => $to, 'route_id' => $route['id'],
        'steps_total' => $route['steps'], 'step' => 0, 'hp' => hp_start($u, (int)$gc['max_hp']), 'max_hp' => $gc['max_hp'],
        'log' => json_encode(['🍄 You step onto the mycelium thread at ' . $here['name'] . '.' . ($quickWalk ? ' 💨 A quick walk: you know this road well.' : '')]),
        'started_at' => now(), 'arrive_at' => gmdate('Y-m-d H:i:s', time() + ($quick || rw_one_clock() ? 0 : $mins * 60)),
    ]);
    // v2.3.94: two walks started in the same instant (two tabs): keep the first, drop this one and give the energy back
    if ((int)q_val("SELECT COUNT(*) FROM expeditions WHERE user_id = ? AND status = 'active'", [$u['id']]) > 1
        && (int)q_val("SELECT MIN(id) FROM expeditions WHERE user_id = ? AND status = 'active'", [$u['id']]) !== $newExp) {
        q('DELETE FROM expeditions WHERE id = ?', [$newExp]);
        if ($cost > 0) q('UPDATE users SET energy = energy + ? WHERE id = ?', [$cost, $u['id']]);
        if ($rkPetals > 0) q('UPDATE users SET coins = coins + ? WHERE id = ?', [$rkPetals, $u['id']]);   // 2.7.00: the ferry fare back too
        return [false, 'You’re already on the road.'];
    }
    $rkScene = $trail && trail_scene_make((int)$u['id'], $newExp, $route, (int)$route['b_id'] === (int)$here['id'] && (int)$route['a_id'] !== (int)$here['id']);
    if ($rkScene) q('UPDATE expeditions SET steps_total = ?, arrive_at = ? WHERE id = ?', [trail_sections($route), now(), $newExp]);   // 2d: sections instead of steps and minutes
    if ($rkDefer && !$rkScene) { if ($mkPct > 0) $mkSaved = walk_charge_minutes($u, $mkWalkIds, $rkSecs, gclock_time_cost('travel')); else gclock_charge((int)$u['id'], 'travel', $rkSecs); }   // no tile map to ask the toll on: the plain road's time
    $mkTaken = mark_charges_take((int)$u['id'], $mkWalk);
    $mkLess = count(array_filter($mkTaken, fn($p) => $p['family'] === 'A1'));
    $mkNote = implode('', array_map(fn($l) => ' 🏅 ' . $l . '.', array_merge($mkLess ? [$mkLess . ' energy less' . (rw_on() ? '' : ' (a lasting mark)')] : [], mark_charge_lines($mkTaken))));
    if ($mkSaved > 0) $mkNote .= ' 🏅 ' . $mkSaved . (rw_on() ? ' minutes quicker.' : ' game min quicker (a lasting mark).');
    return [true, '🍄 You step onto the mycelium. ' . ($quickWalk && !$quick ? '💨 Quick walk. ' : '') . ($cost ? '(−' . $cost . ' energy)' : ($roadFree ? '🧭 A Wayfinder knows the road: no energy used.' : ($preMk > 0 ? '' : '🦯 Your staff makes light work of it: no energy used.')))
        . ($staffWear ? ' ' . $staffWear : '') . ($rkNote !== '' ? ' ' . $rkNote : '') . $mkNote];
}

/** v1.9.0: how many log lines to keep: the usual 25, or 160 while a fight is on (the whole fight, for "Show all"). */
function exp_log_cap(array $exp): int
{
    return !empty($exp['encounter']) ? 160 : 25;
}

function exp_log(array &$exp, string $line): void
{
    $log = json_decode((string)$exp['log'], true) ?: [];
    $log[] = $line;
    $exp['log'] = json_encode(array_slice($log, -exp_log_cap($exp)));
}

function save_exp(array $exp): void
{
    if (!empty($GLOBALS['gv_hp_full'])) $exp['hp'] = (int)$exp['max_hp'];   // v2.3.5: a level up in this request healed the gnome fully
    q('UPDATE expeditions SET step = ?, hp = ?, encounter = ?, log = ?, status = ?, depth = ?, level = ?, steps_total = ?, trail = ?, chain = ? WHERE id = ?',
        [$exp['step'], $exp['hp'], $exp['encounter'], $exp['log'], $exp['status'], (int)($exp['depth'] ?? 0), (int)$exp['level'], (int)$exp['steps_total'], $exp['trail'] ?? null, ($exp['chain'] ?? '') !== '' ? $exp['chain'] : null, $exp['id']]);
    if (($exp['found'] ?? null) !== null && function_exists('explore_found_col') && explore_found_col()) q('UPDATE expeditions SET found = ? WHERE id = ?', [$exp['found'], $exp['id']]);   // 2.9.81: the places found on a wander, with their steps (the wander scroll's flags)
    if (($exp['status'] ?? 'active') !== 'active' && in_array($exp['kind'] ?? 'walk', ['delve', 'lair'], true)) { landmark_run_record($exp); dm_scene_drop((int)$exp['id']); }   // v2.0.6: the map goes when the delve ends
    if (hp_on() && in_array($exp['kind'] ?? 'walk', ['walk', 'explore', 'delve', 'lair'], true)) hp_store((int)$exp['user_id'], max(1, (int)$exp['hp']), (int)$exp['max_hp'], ($exp['status'] ?? 'active') !== 'active');   // v2.3.5: the health goes home with the gnome
}

/** v0.9.7: on an easy road (a walk next to home with the switch on) the walk's level is the most any creature may have; else 0. */
function exp_easy_cap(array $u, array $exp): int
{
    if (!easy_roads_on($u) || ($exp['kind'] ?? 'walk') !== 'walk' || empty($exp['scaled'])) return 0;
    $route = q_one('SELECT a_id, b_id, fixed FROM routes WHERE id = ?', [(int)($exp['route_id'] ?? 0)]);
    if (!$route || (int)$route['fixed'] || !(near_home($u, (int)$route['a_id']) || near_home($u, (int)$route['b_id']))) return 0;
    return max(1, (int)$exp['level']);
}

/** Landscape and difficulty of the current walk (the destination sets the scene). */
function exp_scene(array $exp): array
{
    if (in_array($exp['kind'] ?? 'walk', ['delve', 'lair'], true)) {   // v0.7.26: inside a landmark
        $at = q_one('SELECT * FROM locations WHERE id = ?', [$exp['from_id']]);
        return ['land' => (string)($at['landscape'] ?: 'forest'), 'level' => (int)$exp['level'], 'scaled' => false, 'region_id' => $at['region_id'],
            'region' => $at['region'], 'to' => $at, 'from' => $at];
    }
    if (($exp['kind'] ?? 'walk') === 'explore') {   // v0.7.25: off the path
        require_once __DIR__ . '/explore.php';
        $from = q_one('SELECT * FROM locations WHERE id = ?', [$exp['from_id']]);
        return ['land' => explore_land($exp), 'level' => (int)$exp['level'], 'scaled' => false, 'region_id' => $from['region_id'],
            'region' => $from['region'], 'to' => $from, 'from' => $from];
    }
    $to = q_one('SELECT * FROM locations WHERE id = ?', [$exp['to_id']]);
    $from = q_one('SELECT * FROM locations WHERE id = ?', [$exp['from_id']]);
    $route = q_one('SELECT * FROM routes WHERE id = ?', [$exp['route_id']]);
    $land = $to['landscape'] ?: ($from['landscape'] ?: 'grassland');
    $regionId = $to['region_id'] ?: $from['region_id'];
    $level = (int)($exp['level'] ?? 0) ?: (int)$route['level'];
    return ['land' => $land, 'level' => $level, 'scaled' => !empty($exp['scaled']), 'region_id' => $regionId,
        'region' => $to['region'], 'to' => $to, 'from' => $from];
}

/** The creature in an encounter, grown to its level if it was scaled up (v0.7.64; eased strength v0.7.74). */
function encounter_creature(array $enc): ?array
{
    $c = q_one('SELECT * FROM creatures WHERE id = ?', [(int)($enc['id'] ?? 0)]);
    if ($c && !empty($enc['lv'])) $c = scale_creature($c, (int)$enc['lv'], (int)($enc['sp'] ?? 100), (int)($enc['hpp'] ?? 100));
    return $c;
}

/** 2.7.01: the creature a puzzle-combat learner meets (pf_learner_creature: the fixed first fight, then nothing above the gnome's level); anyone else keeps the pick. */
function learner_creature(array $u, ?array $c, string $land, int $level, string $region = ''): ?array
{
    if (!$c) return $c;
    if (rw_on() && $c['size'] === 'boss' && (int)$c['level'] > (int)$u['level']) $c = pick_creature($land, $level, false, false, 0, $region) ?? $c;   // a roaming boss is never above your level
    require_once __DIR__ . '/pfight_game.php';
    return pf_learner_creature($u, $c, $land, $level, $region);
}

/** 2.7.01: the region code (NA, CA, NWE ...) of a scene, '' when it has none: what pick_creature filters the variants by. */
function scene_region_code(array $scene): string
{
    static $codes = [];
    $rid = (int)($scene['region_id'] ?? 0);
    if (!$rid) return '';
    return $codes[$rid] ??= (string)q_val('SELECT code FROM regions WHERE id = ?', [$rid]);
}

/** v0.7.74: $full = full strength (wild country); otherwise the strong ordinary ones are eased by the settings. */
function pick_creature(string $land, int $level, bool $allowBoss = true, bool $full = false, int $cap = 0, string $region = '', ?array $rows = null): ?array
{   // v0.9.7: $cap > 0 = easy road: nothing above that level, no bosses
    // 2.7.01: $region = the region code of the walk ('' = none given: every creature fits, as before). A creature of data/pf_creatures.txt turns up only in its `regions` ('*' = everywhere; a creature the file does not list fits everywhere).
    // If the region leaves no creature at all for the landscape and level, the pick is made again without it (a variant never empties a road).
    if ($cap > 0) { $allowBoss = false; $level = min($level, $cap); }
    $all = $rows ?? road_rows('creatures');   // v1.9.3: read once per request ($rows: the tests hand in their own)
    if ($region !== '') {
        require_once __DIR__ . '/pfdeck.php';
        $inRegion = array_values(array_filter($all, fn($c) => pfd_creature_in_region((string)$c['slug'], $region)));
        if (pfd_rw()) return pick_creature_region($inRegion ?: $all, $land, $level, $allowBoss, $cap);
        if (count($inRegion) < count($all)) {
            if ($pick = pick_creature_from($inRegion, $land, $level, $allowBoss, $full, $cap, true)) return $pick;
            $rolled = $allowBoss && (bool)array_filter($inRegion, fn($c) => $c['size'] === 'boss' && ($c['landscapes'] === 'any' || in_array($land, array_map('trim', explode(',', $c['landscapes'])), true)) && (int)$c['level'] <= $level + 8);   // 2.7.06: the 6% boss roll was made in the region pass already: no second roll in the fallback
            return pick_creature_from($all, $land, $level, $allowBoss, $full, $cap, false, $rolled);
        }
    }
    return pick_creature_from($all, $land, $level, $allowBoss, $full, $cap);
}

/**
 * The five regions: a creature of the region 3 levels under to 1 over the place, that lives on this land. If there is none: 6 under to 2 over, then the rest of the region at the first band,
 * then the strongest of the region below it, grown to the level. A boss (6 in 100) is never above the place. $all = the region's creatures.
 */
function pick_creature_region(array $all, string $land, int $level, bool $allowBoss, int $cap): ?array
{
    $here = fn(array $c): bool => $c['landscapes'] === 'any' || in_array($land, array_map('trim', explode(',', $c['landscapes'])), true);
    $band = fn(array $rows, int $lo, int $hi): array => array_values(array_filter($rows, fn($c) => (int)$c['level'] >= $lo && (int)$c['level'] <= ($cap > 0 ? min($cap, $hi) : $hi)));
    $ord = array_values(array_filter($all, fn($c) => $c['size'] !== 'boss')); $local = array_values(array_filter($ord, $here));
    $bosses = $allowBoss ? $band(array_values(array_filter($all, fn($c) => $c['size'] === 'boss' && $here($c))), 1, $level) : [];
    if ($bosses && random_int(1, 100) <= 6 && ($b = road_pick($bosses, 'cr', 'slug'))) return (int)$b['level'] < $level ? scale_creature($b, $level) : $b;
    foreach ([[$local, 3, 1], [$local, 6, 2], [$ord, 3, 1]] as [$rows, $down, $up]) {
        if ($pick = road_pick($band($rows, $level - $down, $level + $up), 'cr', 'slug')) return $pick;
    }
    $below = $band($local, 1, $level) ?: $band($ord, 1, $level) ?: $ord;
    if (!$below) return null;
    usort($below, fn($a, $b) => abs((int)$a['level'] - $level) <=> abs((int)$b['level'] - $level));
    return (int)$below[0]['level'] < $level ? scale_creature($below[0], $level) : $below[0];
}

/** The five regions: may the gnome walk away from this creature before the fight? Only from a boss met on the road (any other creature lets you run). */
function fight_can_back_away(array $exp, array $enc): bool
{
    if (!rw_on() || ($enc['type'] ?? '') !== 'creature' || !empty($enc['pf']) || in_array($exp['kind'] ?? 'walk', ['lair', 'delve'], true)) return false;
    return (encounter_creature($enc)['size'] ?? '') === 'boss';
}

/** Back away from a roaming boss: it costs nothing and the walk goes on. False when it is too late or not that kind of creature. */
function fight_back_away(array &$exp): bool
{
    $enc = json_decode((string)($exp['encounter'] ?? ''), true);
    if (!is_array($enc) || !fight_can_back_away($exp, $enc)) return false;
    exp_log($exp, '👣 You step back, one foot at a time. The ' . encounter_creature($enc)['name'] . ' watches you go.');
    $exp['encounter'] = null;
    return true;
}

// ----------------------------------------------------------------- the five regions: small fry

/** This many levels under the gnome a creature is small fry: one tap shoos it. */
const SHOO_GAP = 5;

/** May the gnome shoo this creature instead of fighting it? Only on a road or off the path, before the fight, never a boss, never the one a mend is about. */
function fight_can_shoo(array $u, array $exp, array $enc): bool
{
    if (!rw_on() || ($enc['type'] ?? '') !== 'creature' || !empty($enc['pf']) || !empty($enc['pfgo']) || !empty($enc['stand']) || !in_array($exp['kind'] ?? 'walk', ['walk', 'explore'], true)) return false;
    $c = encounter_creature($enc);
    if (!$c || $c['size'] === 'boss' || (int)$c['level'] > (int)$u['level'] - SHOO_GAP) return false;
    require_once __DIR__ . '/stops.php';
    [$lid, $d] = stop_prog_get((int)$u['id'], 0, 'mend:try');
    return !$lid || (int)($d['exp'] ?? 0) !== (int)$exp['id'];
}

/** Has this gnome never calmed this species? (Only creatures that count for the trophies: that list remembers them.) */
function creature_first_calm(int $uid, array $c): bool
{
    if (!rw_on()) return false;
    require_once __DIR__ . '/pfdeck.php';
    return pfd_trophy_kind($c) !== '' && !isset(pfd_grants($uid)['calm:' . $c['slug']]);
}

/** Shoo: the creature drops what it carries and runs. No XP, no Petals, nothing for trophies, jobs or lists. */
function fight_shoo(array $u, array &$exp): bool
{
    $enc = json_decode((string)($exp['encounter'] ?? ''), true);
    if (!is_array($enc) || !fight_can_shoo($u, $exp, $enc)) return false;
    $c = encounter_creature($enc);
    exp_log($exp, '👋 “Shoo!” The ' . $c['name'] . ' is off through the grass.');
    $ps = ppal_boons_on() ? ppal_skills($u) : [];
    creature_loot($u, $exp, $c, false, (int)($ps['spoils'] ?? 0));
    unlock_entries((int)$u['id'], 'creature:' . $c['slug']);
    $exp['encounter'] = null;
    return true;
}

/** The gnome wants the fight after all: the card is done with, the fight opens as usual. */
function fight_stand(array $u, array &$exp): bool
{
    $enc = json_decode((string)($exp['encounter'] ?? ''), true);
    if (!is_array($enc) || !fight_can_shoo($u, $exp, $enc)) return false;
    $enc['stand'] = 1; $exp['encounter'] = json_encode($enc);
    return true;
}

/** The card for small fry: who it is, and two answers. $choice = the page's answer row (act_choice). */
function fight_shoo_html(array $u, array $enc, callable $choice): string
{
    require_once __DIR__ . '/items.php';
    $c = encounter_creature($enc); $n = (string)$c['name']; $img = creature_image((string)$c['slug'], true);
    return '<div class="shoocard"><span class="shoo-pic">' . ($img !== '' ? art_img($img, 'lg', $n) : '<span class="bigfoe">' . creature_icon($n, (string)$c['size']) . '</span>') . '</span>'
        . '<div><h3>' . (preg_match('/^[AEIOU]/i', $n) ? 'An ' : 'A ') . e($n) . ' in the way</h3><p>Level ' . (int)$c['level'] . '. It looks up at you. You must seem very tall to it.</p></div></div>'
        . '<div class="choicelist">' . $choice('shoo', '👋', 'Shoo', 'It drops what it carries. No XP.', '', 'primary')
        . $choice('stand', '🧩', 'Fight', creature_first_calm((int)$u['id'], $c) ? 'First one you calm: twice the XP' : 'The puzzle table, for XP and Petals') . '</div>';
}

/** pick_creature on a given list of creature rows (the region has already been applied). $strict: null when no creature of the list is in the level band (the caller then picks from the whole list). */
function pick_creature_from(array $all, string $land, int $level, bool $allowBoss, bool $full, int $cap, bool $strict = false, bool $bossRolled = false): ?array
{
    $fits = fn($c) => $c['landscapes'] === 'any' || in_array($land, array_map('trim', explode(',', $c['landscapes'])), true);
    $hi = $cap > 0 ? $cap : $level + 2;
    // v1.4.0: the band is "level-6 .. level+2" among this landscape's ordinary creatures. If it is empty, the strongest ones up to
    // level+2 are grown to fit (never something far below; the old code used the landscape's top level and fell back to level-1 bugs)
    $bosses = array_values(array_filter($all, fn($c) => $fits($c) && $c['size'] === 'boss' && (int)$c['level'] <= $level + 8));
    if ($allowBoss && !$bossRolled && $bosses && random_int(1, 100) <= 6) {
        $b = road_pick($bosses, 'cr', 'slug');   // v1.9.3: not the same boss again and again; weather/time tags lean the pick
        if ($b) return (int)$b['level'] < $level ? scale_creature($b, $level) : $b;   // v0.7.64: bosses roam a little below their level too
    }
    $ord = array_values(array_filter($all, fn($c) => $fits($c) && $c['size'] !== 'boss' && (int)$c['level'] <= $hi));
    $pool = array_values(array_filter($ord, fn($c) => (int)$c['level'] >= $level - 6));
    if ($pool && ($pick = road_pick($pool, 'cr', 'slug'))) return $pick;
    if ($strict) return null;
    if (!$ord) {   // nothing this weak on this landscape: take the weakest there is
        $any = array_values(array_filter($all, fn($c) => $fits($c) && $c['size'] !== 'boss'));
        if (!$any) return null;
        usort($any, fn($x, $y) => (int)$x['level'] <=> (int)$y['level']);
        return $any[0];
    }
    $best = max(array_map(fn($c) => (int)$c['level'], $ord));
    $strong = array_values(array_filter($ord, fn($c) => (int)$c['level'] >= $best - 4));
    // v0.7.74: eased growth (settings), unless this is wild country
    return scale_creature(road_pick($strong, 'cr', 'slug') ?? $strong[0], max(1, $level - random_int(0, 2)),
        $full ? 100 : (int)setting('creature_scale_percent'), $full ? 100 : (int)setting('creature_scaled_hp_percent'));
}

/** v1.9.3: a problem that fits the land, the time and the weather ("!" conds are hard: no fog puzzle in sunshine), not one of the last few. */
function pick_problem(string $land): ?array
{
    $pool = array_values(array_filter(road_rows('problems'),
        fn($p) => $p['landscapes'] === 'any' || in_array($land, array_map('trim', explode(',', $p['landscapes'])), true)));
    return $pool ? road_pick($pool, 'pr', 'slug') : null;
}

function give_local_seed(array $u, array $scene): ?string
{
    if (empty($scene['region_id'])) return null;
    $seeds = q('SELECT i.id, i.name FROM plant_regions pr JOIN plants p ON p.id = pr.plant_id JOIN items i ON i.id = p.seed_item_id
                WHERE pr.region_id = ?', [$scene['region_id']])->fetchAll();
    if (!$seeds) return null;
    $s = $seeds[array_rand($seeds)];
    give_item((int)$u['id'], (int)$s['id'], 1);
    $GLOBALS['gv_last_seed_id'] = (int)$s['id'];   // so the fight's end scene can draw the packet
    return '🌱 You find some ' . $s['name'] . ' and tuck them into your satchel.';
}

/**
 * 2.7.06 (Josh): an item or Petals found while wandering or walking shows as a popup too (the event box), not only a log line. Several finds in one action share one popup.
 * Returns $line unchanged, so it wraps a give_find() call: exp_log($exp, find_popup(give_find(...))).
 */
function find_popup(string $line): string
{
    if (session_status() === PHP_SESSION_ACTIVE && $line !== '' && !str_starts_with($line, '👀')) {
        $b = $_SESSION['event_box'] ?? null;
        if ($b && !empty($b['finds'])) { $b['lines'][] = $line; $_SESSION['event_box'] = $b; }
        elseif (!$b) $_SESSION['event_box'] = ['icon' => '✨', 'title' => 'You found something!', 'text' => '', 'lines' => [$line], 'finds' => 1];
    }
    return $line;
}

/** A small reward: Petals, a landscape find, or a seed of a local crop. */
function give_find(array $u, array $scene): string
{
    $uid = (int)$u['id'];
    $rich = 0;
    if (setting('climate_on') === '1' && !empty($scene['region_id'])) {   // v0.8.9: rich-find climates
        require_once __DIR__ . '/climate.php';
        $rich = max(0, climate_fx((int)$scene['region_id'])['finds'] ?? 0);
    }
    // Gathering comes first: what the landscape offers, if the gnome carries the right tool.
    $hint = mark_walk_find_gift($uid);   // A3 lasting marks: the first find of a walk from a stop (salt_crusted_catch)
    if (random_int(1, 100) <= 60 && ($g = gather_on_walk($u, (string)$scene['land']))) {
        if (!str_starts_with($g, '👀')) return $hint . $g;
        $hint .= $g . ' ';
    }
    $r = random_int(1, 100);
    if ($r <= 35 && ($msg = give_local_seed($u, $scene))) {
        return $hint . $msg;
    }
    if ($r <= 70) {
        $finds = LANDSCAPE_FINDS[$scene['land']] ?? [];
        if ($finds) {
            [$name] = road_pick($finds, 'fd', 0) ?? $finds[0];   // v1.9.3: not the same find three times running
            $iid = item_id_by_slug(slugify($name));
            if ($iid) {
                $two = $rich && random_int(1, 100) <= $rich;
                give_item($uid, $iid, $two ? 2 : 1);
                return $hint . '✨ You find ' . ($two ? '2 × ' : '') . $name . '.';
            }
        }
    }
    $coins = outlevel_scale((int)round((random_int(5, 15) + 2 * $scene['level']) * (1 + $rich / 100)), outlevel_percent($u, (int)$scene['level']));   // v0.7.75: outgrown areas pay fewer Petals
    q('UPDATE users SET coins = coins + ? WHERE id = ?', [$coins, $uid]);
    return $hint . '🪙 You find ' . $coins . ' ' . setting('currency_name') . ' glinting in the dirt.';
}

/** v2.0.79: the order a riddle's answers are shown in (a list of option numbers, shuffled once when the card is drawn). */
function road_shuffled_order(int $n): array
{
    $o = range(0, max(0, $n - 1));
    shuffle($o);
    return $o;
}

/** Move to the next step and set up what happens there. */
function next_step(array $u, array &$exp): void
{
    $scene = exp_scene($exp);
    $exp['step'] = (int)$exp['step'] + 1;
    // v1.9.3: one ambient line a space, before whatever happens (the page shows the same line above the button; same seed)
    if ($line = road_line($scene, ['seed' => road_line_seed($exp, (int)$exp['step'])])) exp_log($exp, '🍃 ' . $line);
    // v2.0.79: a chain leaves its next card for this space (before anything else); the card order of a riddle is shuffled once and kept
    if (($ch = road_chain_event($exp)) && ($exp['kind'] ?? 'walk') === 'walk') {
        $exp['chain'] = null;
        $exp['encounter'] = json_encode(['type' => 'choice', 'ev' => $ch['id']] + ($ch['kind'] === 'riddle' ? ['ord' => road_shuffled_order(count($ch['opts']))] : []));
        exp_log($exp, $ch['icon'] . ' ' . $ch['text']);
        return;
    }
    $exp['chain'] = null;
    $roll = random_int(1, 100);
    $cap = exp_easy_cap($u, $exp);   // v0.9.7
    $rb = road_roll_bands();   // v2.0.16: the split is a setting (defaults 40 / 22 / 14 / 24)
    $rr = $roll * $rb['total'];
    if ($rr <= $rb['creature'] * 100 && ($c = learner_creature($u, pick_creature($scene['land'], $scene['level'], !$scene['scaled'], false, $cap, scene_region_code($scene)), $scene['land'], (int)$scene['level'], scene_region_code($scene)))) {   // 2.7.01: a learner's creature
        $exp['encounter'] = json_encode(['type' => 'creature', 'id' => (int)$c['id'], 'lv' => !empty($c['_scaled']) ? (int)$c['level'] : 0, 'sp' => (int)($c['_pct'] ?? 100), 'hpp' => (int)($c['_hpp'] ?? 100),
            'hp' => (int)$c['hp'], 'max' => (int)$c['hp'], 'bark' => 0, 'poison' => 0, 'used' => false]);
        exp_log($exp, '⚔️ ' . (preg_match('/^[AEIOU]/i', $c['name']) ? 'An ' : 'A ') . $c['name'] . (rw_on() ? ' is in the way, and rattled.' : ' blocks your way!'));
    } elseif ($rr <= $rb['problem'] * 100 && ($p = pick_problem($scene['land']))) {   // v1.9.4: problems 30 -> 22 ...
        $exp['encounter'] = json_encode(['type' => 'problem', 'id' => (int)$p['id']]);
        exp_log($exp, '❓ ' . $p['text']);
    } elseif ($rr > $rb['problem'] * 100 && $rr <= $rb['choice'] * 100 && ($ev = road_event_pick($scene, 'road'))) {   // ... and a little choice card takes 14 (finds 30 -> 24): no new reward layer
        $exp['encounter'] = json_encode(['type' => 'choice', 'ev' => $ev['id']] + ($ev['kind'] === 'riddle' ? ['ord' => road_shuffled_order(count($ev['opts']))] : []));
        exp_log($exp, $ev['icon'] . ' ' . $ev['text']);
    } elseif ($rr > $rb['choice'] * 100 && ($exp['kind'] ?? 'walk') === 'walk' && ($mt = road_meet_pick($scene, road_state()['ts'])) && random_int(1, 100) <= ROAD_MEET_PCT) {
        road_meet_start($u, $exp, $mt);   // v1.9.4: somebody on the road (a chat card; the only pay is the usual once-a-day chat)
    } else {
        $exp['encounter'] = null;
        exp_log($exp, find_popup(give_find($u, $scene)));
        rest_heal($exp);   // v1.3.0
    }
}

// ----------------------------------------------------------------- Combat

/**
 * Is the outcome already certain? Auto-resolve is only offered then.
 * Creatures never auto-hit, and nobody auto-misses, so these are exact:
 *  - certain win: the creature can't hit you even on its best roll
 *  - certain loss: it hits you on its worst roll, and even your best possible damage every turn
 *    can't finish it before its weakest hits finish you
 */
function fight_certainty(array $u, array $exp, array $c, array $enc): ?string
{
    $gc = gnome_combat($u, true);
    if ((int)$c['attack'] + 20 < $gc['ac']) return 'win';
    // You hit even on a 1, and your weakest hits finish it before its strongest hits could finish you
    if ($gc['atk'] + 1 >= (int)$c['defense']) {
        $minHit = max(1, 1 + $gc['dmg_bonus']);
        $yourRounds = (int)ceil(max(1, (int)$enc['hp']) / $minHit);
        $maxCreature = (int)$c['dmg_die'] + (int)$c['dmg_bonus'];
        if (($yourRounds - 1) * $maxCreature < (int)$exp['hp']) return 'win';
    }
    if ((int)$c['attack'] + 1 >= $gc['ac']) {
        $bestHit = $gc['dmg_die'] * 2 + $gc['dmg_bonus'] + 3;            // a crit, with the biggest bonus available
        $playerRounds = (int)ceil($enc['hp'] / max(1, $bestHit));
        $minCreature = max(1, 1 + (int)$c['dmg_bonus']);
        if (!empty($enc['bark'])) $minCreature = max(1, intdiv($minCreature, 2));
        $creatureRounds = (int)ceil((int)$exp['hp'] / $minCreature);
        if ($creatureRounds < $playerRounds) return 'lose';
    }
    return null;
}

/** v1.4.0: snacks one may eat in this fight: the setting, plus one for Brewroot. */
function snack_limit(array $u): int
{
    $n = max(0, (int)setting('fight_snacks_per_fight'));
    return $n > 0 && ($u['calling'] ?? '') === 'brewroot' ? $n + 1 : $n;
}

/** v1.4.0: how many snacks are left to eat in this fight. */
function snacks_left(array $u, array $enc): int
{
    return max(0, snack_limit($u) - (int)($enc['snacks'] ?? 0));
}

/**
 * v1.4.0: the snack dishes this gnome carries that can be eaten mid-fight: made at a kitchen (a cooking recipe of tier snack), not
 * shop-bought, and giving energy. Raw crops, meals, feasts and preserves never count. Each row has qty and heal (energy x multiplier).
 */
function fight_snacks(array $u): array
{
    $mult = max(0, (int)setting('fight_snack_heal_mult'));
    if ($mult <= 0) return [];
    $rows = q("SELECT i.id, i.name, i.effects, ui.qty FROM user_items ui JOIN items i ON i.id = ui.item_id
               WHERE ui.user_id = ? AND ui.qty > 0 AND i.edible = 1 AND i.slug NOT LIKE 'bought-%'
                 AND EXISTS (SELECT 1 FROM recipes r WHERE r.output_item_id = i.id AND r.category = 'cooking' AND r.tier = 'snack')
               ORDER BY i.name", [$u['id']])->fetchAll();
    $out = [];
    foreach ($rows as $r) {
        $fx = json_decode((string)$r['effects'], true) ?: [];
        $energy = dish_energy((int)($fx['energy'] ?? 0));
        if ($energy <= 0) continue;
        $out[] = ['id' => (int)$r['id'], 'name' => $r['name'], 'qty' => (int)$r['qty'], 'heal' => $energy * $mult];
    }
    return $out;
}

/** v1.4.0: [snack row, ''] if the gnome may eat this item now, else [null, why]. */
function snack_check(array $u, array $exp, array $enc, int $itemId): array
{
    if (snacks_left($u, $enc) <= 0) return [null, 'You’ve already had ' . (snack_limit($u) === 1 ? 'your snack' : 'all your snacks') . ' this fight.'];
    if ((int)$exp['hp'] >= (int)$exp['max_hp']) return [null, 'You’re not hurt. Save the snack.'];
    foreach (fight_snacks($u) as $s) if ($s['id'] === $itemId) return [$s, ''];
    return [null, 'That isn’t a snack you can eat right now.'];
}

/** v1.4.0: the Snack picker for the fight card or walk bar; '' when there is nothing to offer. $form builds a POST form around the fields. */
function fight_snack_picker(array $u, array $exp, array $enc, callable $form): string
{
    if (snacks_left($u, $enc) <= 0) return '';
    $list = fight_snacks($u);
    if (!$list) return '';
    $opts = '';
    foreach ($list as $s) $opts .= '<option value="' . $s['id'] . '">+' . $s['heal'] . '❤️ ' . e($s['name']) . ' ×' . $s['qty'] . '</option>';
    return $form('snack', '🎒 Snack', '<select name="item" class="snackpick" aria-label="Snack to eat">' . $opts . '</select>');
}

/** Player acts, then the creature (if still standing). Returns true if the fight is over. */
/**
 * Fight events (fight scene, claude/fight-wiring-proposal.md): combat_turn records what happened as data, at the place each die is rolled, for assets/fightscene.js to play.
 * It changes nothing about the fight (tests/fight_events.php proves that). fight_ev($e) records; fight_ev() hands back everything so far and clears it.
 * Event shapes (me = the gnome, foe = the creature): {from,to,move:'attack'|'pluck',dmg,miss,crit} a blow; {from,move:'hurt',dmg} damage with no attacker (poison, a pal);
 * {from,move:'heal',heal} / {from,move:'snack',heal}; {from,move:'guard'|'flee'|'stumble'|'charm'|'dazed'|'note'}; {end:'win'|'peace'|'ko'|'flee'} closes a fight.
 */
function fight_ev(?array $e = null): array
{
    static $buf = [];
    if ($e === null) { $o = $buf; $buf = []; return $o; }
    if (isset($e['__merge'])) { if ($buf) $buf[count($buf) - 1] = $e['__merge'] + $buf[count($buf) - 1]; return []; }   // add fields (the reward) to the last event (the end marker)
    $buf[] = $e;
    return [];
}

/** fight_scene: sets enc['hat'] (the gnome's hat is on the ground, tap it for do=hat) the first time health drops under 25%; true when it was just set. Off = nothing changes. */
function fight_hat_check(array $exp, array &$enc): bool
{
    if (!function_exists('fight_scene_on') || !fight_scene_on() || !empty($enc['hat']) || !empty($enc['hatd'])) return false;
    $hp = (int)$exp['hp'];
    if ($hp <= 0 || $hp * 4 >= (int)$exp['max_hp']) return false;
    $enc['hat'] = 1;
    return true;
}

/** fight_scene: tap the fallen hat: heal up to 5 once, no turn cost. Returns false when there is no hat to pick up. */
function fight_hat_pick(array $u, array &$exp): bool
{
    $enc = $exp['encounter'] ? json_decode((string)$exp['encounter'], true) : null;
    if (!$enc || ($enc['type'] ?? '') !== 'creature' || empty($enc['hat']) || (int)$exp['hp'] <= 0) return false;
    $h = max(0, min(5, (int)$exp['max_hp'] - (int)$exp['hp']));
    $exp['hp'] = (int)$exp['hp'] + $h;
    $enc['hat'] = 0; $enc['hatd'] = 1;
    $exp['encounter'] = json_encode($enc);
    exp_log($exp, '🎩 You pop your hat back on' . ($h > 0 ? ': +' . $h . ' health.' : '.'));
    fight_ev(['from' => 'me', 'move' => 'fixhat', 'heal' => $h]);
    return true;
}

/** Both sides' health before an action, as the fight card shows it. */
function fight_ev_start(array $exp, array $enc): array
{
    $c = encounter_creature($enc);
    if ($c) fight_prep($enc, $c);
    return ['me' => ['hp' => max(0, (int)$exp['hp']), 'max' => (int)$exp['max_hp']], 'foe' => ['hp' => max(0, (int)($enc['hp'] ?? 0)), 'max' => (int)($enc['max'] ?? 0), 'slug' => (string)($c['slug'] ?? ''), 'name' => (string)($c['name'] ?? '')]];
}

/** Keep this action's events for the next page render (session, like the Fight on replay: no schema change). Call after the action with the same $exp. */
function fight_ev_save(array $start, array $exp): void
{
    $ev = fight_ev();
    if (!$ev) return;
    $encN = $exp['encounter'] ? json_decode((string)$exp['encounter'], true) : null;
    $_SESSION['fight_ev'] = ['exp' => (int)$exp['id'], 't' => time(), 'start' => $start, 'ev' => $ev,
        'end' => ['me' => ['hp' => max(0, (int)$exp['hp']), 'max' => (int)$exp['max_hp']], 'foe' => ['hp' => $encN ? max(0, (int)($encN['hp'] ?? 0)) : 0]]];
}

/**
 * The events of the last action for this expedition (once, if fresh and it belongs to what is on the page now), or null.
 * With a fight on: the record must end exactly where the fight stands now (both healths) and not be a finished fight. With no fight on: only a finished one (the end scene).
 * Anything else is an old record that must never play on a new fight.
 */
function fight_ev_take(int $expId, ?array $encNow = null, ?array $expNow = null): ?array
{
    $r = $_SESSION['fight_ev'] ?? null;
    if (!is_array($r) || (int)($r['exp'] ?? 0) !== $expId) return null;
    unset($_SESSION['fight_ev']);
    if (time() - (int)($r['t'] ?? 0) > 30 || empty($r['ev'])) return null;
    $last = end($r['ev']); $finished = is_array($last) && isset($last['end']);
    if ($encNow !== null) {
        $raw = $expNow && $expNow['encounter'] ? (json_decode((string)$expNow['encounter'], true) ?: []) : [];   // the stored fight (the page's copy may have been eased by fight_prep)
        if ($finished || !$expNow || (int)$r['end']['me']['hp'] !== max(0, (int)$expNow['hp']) || (int)$r['end']['foe']['hp'] !== max(0, (int)($raw['hp'] ?? 0))) return null;
        if ((string)($r['start']['foe']['slug'] ?? '') !== '' && (string)$r['start']['foe']['slug'] !== (string)(encounter_creature($encNow)['slug'] ?? '')) return null;
    } elseif (!$finished) return null;
    return $r;
}

/** fight_scene: which Puzzle Pal on the stage (pal0..pal2, same order as fight_scene_pals) uses the skill of pal key $key; -1 when that pal is not drawn there. */
function fight_pal_slot(array $u, string $key): int
{
    if (!empty($u['guest']) || setting('ppal_party') !== '1' || !function_exists('ppal_equipped')) return -1;
    $i = 0;
    foreach (ppal_equipped($u) as $e) {
        if (ppal_art_url((string)$e['pal']['key']) === '' || $i >= 3) continue;
        if ((string)$e['pal']['key'] === $key) return $i;
        $i++;
    }
    return -1;
}

/**
 * fight_scene: the events of a pal skill ($slot = fight_pal_slot, -1 = not on the stage). The pal does the moving: it hops at the foe ($strike = damage), or does a little cheer and then $effect plays (what lands on the gnome or the foe,
 * with no gnome pose when $palEffect is given). A pal that is not drawn on the stage falls back to $effect as it was (the gnome guards, cheers, and so on).
 */
function fight_pal_events(int $slot, array $effect, ?array $palEffect = null, ?int $strike = null): void
{
    if ($slot < 0) { foreach ($effect as $e) fight_ev($e); return; }
    $from = 'pal' . $slot;
    if ($strike !== null) { fight_ev(['from' => $from, 'to' => 'foe', 'move' => 'hop', 'dmg' => $strike, 'miss' => false, 'kind' => 'pal']); return; }
    fight_ev(['from' => $from, 'move' => 'cheer', 'kind' => 'pal']);
    foreach ($palEffect ?? $effect as $e) fight_ev($e);
}

function combat_turn(array $u, array &$exp, string $action, int $itemId = 0): bool
{
    $enc = json_decode((string)$exp['encounter'], true);
    $c = encounter_creature($enc);
    fight_prep($enc, $c);   // v1.3.0: late-game creature health easing
    $gc = gnome_combat($u, true);
    $calling = $u['calling'] ?? '';

    // v1.4.0: a snack that can't be eaten costs nothing (no poison tick, no creature turn)
    $snack = null;
    if ($action === 'snack') {
        [$snack, $why] = snack_check($u, $exp, $enc, $itemId);
        if (!$snack) { exp_log($exp, '🎒 ' . $why); return false; }
    }

    // v2.3.8: a rare pal's active skill (Boons): once per fight, uses the turn; refused (nothing spent) when it is not along or already used
    $palAct = null;
    if (str_starts_with($action, 'palskill:')) {
        require_once __DIR__ . '/puzzle_pals.php';
        $want = substr($action, 9);
        foreach (ppal_actives($u) as $a) if ($a['key'] === $want) $palAct = $a;
        if (!$palAct) { exp_log($exp, '✨ That pal is not with you.'); return false; }
        if (in_array($want, (array)($enc['pa'] ?? []), true)) {
            exp_log($exp, '✨ ' . $palAct['pal'] . ' has already helped this fight.');
            $exp['encounter'] = json_encode($enc);
            return false;
        }
        $enc['pa'] = array_merge((array)($enc['pa'] ?? []), [$want]);
        $action = 'palskill';
    }

    $palSk = $gc['pal'] ?? [];   // v2.0.92: pal skills (mend, running, sip, ward); no dice
    $kin = (int)($palSk['kindle'] ?? 0);   // v2.3.8 Boon kindle: the calling ability one step stronger
    if (!empty($palSk['mend']) && (int)$exp['hp'] < (int)$exp['max_hp']) {
        $mend = min((int)$palSk['mend'], (int)$exp['max_hp'] - (int)$exp['hp']);
        $exp['hp'] = (int)$exp['hp'] + $mend;
        exp_log($exp, '🌱 Your pal mends you: +' . $mend . ' health.');
        fight_ev(['from' => 'me', 'move' => 'heal', 'heal' => (int)$mend]);
    }

    // Poison ticks first
    if ($enc['poison'] > 0) {
        $enc['hp'] -= 2;
        exp_log($exp, '🧪 Poison stings the ' . $c['name'] . ' for 2.');
        fight_ev(['from' => 'foe', 'move' => 'hurt', 'dmg' => 2, 'kind' => 'poison']);
    }

    $peaceful = false;
    if ($enc['hp'] > 0) {
        switch ($action) {
            case 'flee':
                if (!empty($enc['pn']) || flee_roll(eff_mod($u, 'nimble') + (int)($palSk['foot'] ?? 0) + (int)($palSk['slip'] ?? 0), (int)$c['level'])) {   // pn: Snare   // v1.3.0: level/3 (was /2)
                    exp_log($exp, '🏃 You slip away from the ' . $c['name'] . '.');
                    fight_ev(['from' => 'me', 'move' => 'flee']); fight_ev(['end' => 'flee']);
                    $exp['encounter'] = null;
                    if (($exp['kind'] ?? 'walk') === 'delve' && (int)$exp['depth'] >= ((int)($exp['steps_total'] ?? 0) ?: DELVE_ROOMS)) {   // running from the chest's guardian ends the delve: the chest is only for a win (as a lair getaway)
                        $exp['status'] = 'done';
                        exp_log($exp, '🪜 You climb back out. The chest stays guarded.');
                    }
                    return true;
                }
                exp_log($exp, '🏃 You try to run, but the ' . $c['name'] . ' cuts you off!');
                fight_ev(['from' => 'me', 'move' => 'stumble']);
                break;
            case 'snack':   // v1.4.0: eat one home-cooked snack; heals, uses the turn
                if (!give_item((int)$u['id'], (int)$snack['id'], -1)) {   // inside the caller's transaction and lock
                    exp_log($exp, '🎒 You reach for it, but it’s gone.');
                    $exp['encounter'] = json_encode($enc);
                    return false;
                }
                $heal = min((int)$exp['max_hp'] - (int)$exp['hp'], (!empty($palSk['sip']) ? (int)round((int)$snack['heal'] * (100 + (int)$palSk['sip']) / 100) : (int)$snack['heal']) + (int)($palSk['feast'] ?? 0));
                $exp['hp'] = (int)$exp['hp'] + $heal;
                $enc['snacks'] = (int)($enc['snacks'] ?? 0) + 1;
                exp_log($exp, '🎒 You gulp down the ' . $snack['name'] . ': +' . $heal . ' health.');
                fight_ev(['from' => 'me', 'move' => 'snack', 'heal' => (int)$heal]);
                break;
            case 'palskill':
                switch ($palAct['active']) {
                    case 'strike':
                        $enc['hp'] -= $palAct['value'];
                        exp_log($exp, '✨ ' . $palAct['pal'] . ' strikes the ' . $c['name'] . ' for ' . $palAct['value'] . '.');
                        fight_pal_events(fight_pal_slot($u, (string)$palAct['key']), [['from' => 'foe', 'move' => 'hurt', 'dmg' => (int)$palAct['value'], 'kind' => 'pal']], null, (int)$palAct['value']);
                        break;
                    case 'shield':
                        $enc['ps'] = 2; $enc['psv'] = (int)$palAct['value'];
                        exp_log($exp, '✨ ' . $palAct['pal'] . ' shields you: the next 2 hits are ' . $palAct['value'] . ' lighter.');
                        fight_pal_events(fight_pal_slot($u, (string)$palAct['key']), [['from' => 'me', 'move' => 'guard']], [['from' => 'me', 'move' => 'note', 'kind' => 'shield', 'text' => 'shielded']]);   // the pal acts; no pal on the stage: the gnome guards as before
                        break;
                    case 'snare':
                        $enc['pn'] = 1;
                        exp_log($exp, '✨ ' . $palAct['pal'] . ' snares the way out: your next run will work.');
                        fight_pal_events(fight_pal_slot($u, (string)$palAct['key']), [['from' => 'me', 'move' => 'note', 'kind' => 'snare']]);
                        break;
                    case 'sap':
                        $enc['hp'] -= $palAct['value'];
                        $enc['poison'] = 1;
                        exp_log($exp, '✨ ' . $palAct['pal'] . ' saps the ' . $c['name'] . ' for ' . $palAct['value'] . ' and leaves it poisoned.');
                        fight_pal_events(fight_pal_slot($u, (string)$palAct['key']), [['from' => 'foe', 'move' => 'hurt', 'dmg' => (int)$palAct['value'], 'kind' => 'pal']], null, (int)$palAct['value']);
                        break;
                    case 'daze':
                        $enc['pd'] = 1;
                        exp_log($exp, '✨ ' . $palAct['pal'] . ' dazes the ' . $c['name'] . '.');
                        fight_pal_events(fight_pal_slot($u, (string)$palAct['key']), [['from' => 'foe', 'move' => 'note', 'kind' => 'daze']]);
                        break;
                    case 'rouse':
                        $enc['used'] = false;
                        exp_log($exp, '✨ ' . $palAct['pal'] . ' rouses you: your ability is ready again.');
                        fight_pal_events(fight_pal_slot($u, (string)$palAct['key']), [['from' => 'me', 'move' => 'note', 'kind' => 'rouse']]);
                        break;
                    case 'gust':
                        $enc['pgu'] = 3; $enc['pgv'] = (int)$palAct['value'];
                        exp_log($exp, '✨ ' . $palAct['pal'] . ' whips up a gust: the ' . $c['name'] . ' will miss more.');
                        fight_pal_events(fight_pal_slot($u, (string)$palAct['key']), [['from' => 'foe', 'move' => 'note', 'kind' => 'gust']]);
                        break;
                    case 'patch':
                        $heal = min($palAct['value'], (int)$exp['max_hp'] - (int)$exp['hp']);
                        $exp['hp'] = (int)$exp['hp'] + $heal;
                        exp_log($exp, '✨ ' . $palAct['pal'] . ' patches you up: +' . $heal . ' health.');
                        fight_pal_events(fight_pal_slot($u, (string)$palAct['key']), [['from' => 'me', 'move' => 'heal', 'heal' => (int)$heal]], [['from' => 'me', 'move' => 'mend', 'heal' => (int)$heal]]);   // the pal cheers; the gnome only gets the health back
                        break;
                }
                break;
            case 'ability':
                if ($enc['used']) {
                    exp_log($exp, 'You’ve already used your ability this fight.');
                    $exp['encounter'] = json_encode($enc);
                    return false;
                }
                $enc['used'] = true;
                [$name] = CALLING_ABILITIES[$calling] ?? CALLING_ABILITIES[''];
                switch ($calling) {
                    case 'rootwarden':
                        $enc['bark'] = 3 + $kin;
                        if (calling_perk($u, 'bark_heal') > 0) {   // v0.9.1: Master Rootwardens heal 1d6 too
                            $heal = d(6);
                            $exp['hp'] = min((int)$exp['max_hp'], (int)$exp['hp'] + $heal);
                            exp_log($exp, '🌳 The bark knits your wounds: +' . $heal . ' health.');
                            fight_ev(['from' => 'me', 'move' => 'heal', 'heal' => (int)$heal]);
                        }
                        exp_log($exp, '🌳 Bark Skin! Damage halved for ' . (3 + $kin) . ' rounds.');
                        fight_ev(['from' => 'me', 'move' => 'guard']);
                        break;
                    case 'bloomcaller':
                        $r = d(20) + eff_mod($u, 'charm') + 2 * $kin;
                        if ($r >= 10 + intdiv((int)$c['level'], 2)) {
                            $peaceful = true;
                            $enc['hp'] = 0;
                            exp_log($exp, '🌸 You charm the ' . $c['name'] . '. It wanders off peacefully.');
                            fight_ev(['from' => 'me', 'move' => 'charm', 'ok' => true]);
                        } else {
                            exp_log($exp, '🌸 The ' . $c['name'] . ' isn’t in the mood to be charmed.');
                            fight_ev(['from' => 'me', 'move' => 'charm', 'ok' => false]);
                        }
                        break;
                    case 'thornblade':
                        for ($i = 0; $i < 2; $i++) {
                            [, $tot, $crit] = attack_roll($gc, 0);
                            if ($tot >= (int)$c['defense']) {
                                $dmg = damage($gc, $crit, $kin);
                                $enc['hp'] -= $dmg;
                                exp_log($exp, '🗡️ Thorn Flurry hits for ' . $dmg . ($crit ? ' (critical!)' : '') . '.');
                                fight_ev(['from' => 'me', 'to' => 'foe', 'move' => 'pluck', 'dmg' => (int)$dmg, 'miss' => false, 'crit' => (bool)$crit, 'ability' => 'thornblade']);
                            } else {
                                exp_log($exp, '🗡️ Thorn Flurry misses.');
                                fight_ev(['from' => 'me', 'to' => 'foe', 'move' => 'pluck', 'miss' => true, 'ability' => 'thornblade']);
                            }
                        }
                        break;
                    case 'seedkeeper':
                        $dmg = max(1, d(6) + d(6) + eff_mod($u, 'lore') + 2 * $kin);
                        $enc['hp'] -= $dmg;
                        exp_log($exp, '🍄 Spore Burst engulfs the ' . $c['name'] . ' for ' . $dmg . '.');
                        fight_ev(['from' => 'me', 'to' => 'foe', 'move' => 'pluck', 'dmg' => (int)$dmg, 'miss' => false, 'crit' => false, 'ability' => 'seedkeeper']);
                        break;
                    case 'wayfinder':
                        [, $tot, $crit] = attack_roll($gc, 0, true);
                        if ($tot >= (int)$c['defense']) {
                            $dmg = damage($gc, $crit, 2 + 2 * $kin);
                            $enc['hp'] -= $dmg;
                            exp_log($exp, '🎯 Aimed Shot hits for ' . $dmg . ($crit ? ' (critical!)' : '') . '.');
                            fight_ev(['from' => 'me', 'to' => 'foe', 'move' => 'pluck', 'dmg' => (int)$dmg, 'miss' => false, 'crit' => (bool)$crit, 'ability' => 'wayfinder']);
                        } else {
                            exp_log($exp, '🎯 Aimed Shot just misses.');
                            fight_ev(['from' => 'me', 'to' => 'foe', 'move' => 'pluck', 'miss' => true, 'ability' => 'wayfinder']);
                        }
                        break;
                    case 'brewroot':
                        $dmg = d(6) + 2 * $kin;
                        $enc['hp'] -= $dmg;
                        $enc['poison'] = 1;
                        exp_log($exp, '🧪 Bitter Brew splashes for ' . $dmg . ' and keeps burning.');
                        fight_ev(['from' => 'me', 'to' => 'foe', 'move' => 'pluck', 'dmg' => (int)$dmg, 'miss' => false, 'crit' => false, 'ability' => 'brewroot']);
                        break;
                    default:
                        [, $tot, $crit] = attack_roll($gc, 3);
                        if ($tot >= (int)$c['defense']) {
                            $dmg = damage($gc, $crit, 3);
                            $enc['hp'] -= $dmg;
                            exp_log($exp, '💪 Gnome Pluck! You hit for ' . $dmg . '.');
                            fight_ev(['from' => 'me', 'to' => 'foe', 'move' => 'pluck', 'dmg' => (int)$dmg, 'miss' => false, 'crit' => (bool)$crit, 'ability' => 'pluck']);
                        } else {
                            exp_log($exp, '💪 Gnome Pluck... misses.');
                            fight_ev(['from' => 'me', 'to' => 'foe', 'move' => 'pluck', 'miss' => true, 'ability' => 'pluck']);
                        }
                }
                break;
            default: // attack
                [$raw, $tot, $crit] = attack_roll($gc, empty($enc['rd']) ? (int)($palSk['first'] ?? 0) : 0);   // v2.3.8: Boon first = to-hit on round 1 only
                if ($tot >= (int)$c['defense']) {
                    $dmg = damage($gc, $crit);
                    $enc['hp'] -= $dmg;
                    exp_log($exp, '⚔️ You hit the ' . $c['name'] . ' for ' . $dmg . ($crit ? ' (critical!)' : '') . '.');
                    fight_ev(['from' => 'me', 'to' => 'foe', 'move' => 'attack', 'dmg' => (int)$dmg, 'miss' => false, 'crit' => (bool)$crit]);
                } else {
                    exp_log($exp, '⚔️ You miss (rolled ' . $raw . ').');
                    fight_ev(['from' => 'me', 'to' => 'foe', 'move' => 'attack', 'miss' => true]);
                }
        }
    }

    // Creature defeated?
    if ($enc['hp'] <= 0) {
        fight_ev(['end' => $peaceful ? 'peace' : 'win']);
        win_fight($u, $exp, $c, $peaceful);
        return true;
    }

    // Creature's turn
    $dazed = !empty($enc['pd']) && ($c['size'] ?? '') !== 'boss';   // v2.3.8 Daze: a creature loses its turn; a boss only has its next hit halved
    $bossDaze = !empty($enc['pd']) && !$dazed;
    if (!empty($enc['pd'])) $enc['pd'] = 0;
    $gust = (int)($enc['pgu'] ?? 0) > 0 ? (int)($enc['pgv'] ?? 2) : 0;   // Gust: -2 to hit for 3 rounds (-4 from two pals)
    if ($gust) $enc['pgu'] = (int)$enc['pgu'] - 1;
    if ($dazed) {
        exp_log($exp, '💫 The ' . $c['name'] . ' is dazed and loses its turn.');
        fight_ev(['from' => 'foe', 'move' => 'dazed']);
    } elseif (foe_hits((int)$c['attack'] - $gust, $gc['ac'])) {
        $dmg = foe_damage((int)$c['dmg_die'], (int)$c['dmg_bonus']);
        if ($enc['bark'] > 0) $dmg = max(1, intdiv($dmg, 2));
        if ($bossDaze) $dmg = max(1, intdiv($dmg, 2));
        if (!empty($palSk['guard']) && (int)($enc['pg'] ?? 0) < (int)$palSk['guard']) {   // v2.3.8 Boon guard: the first N hits of a fight are halved
            $dmg = max(1, intdiv($dmg, 2));
            $enc['pg'] = (int)($enc['pg'] ?? 0) + 1;
        }
        if ((int)($enc['ps'] ?? 0) > 0) {   // v2.3.8 shield active: the next 2 hits
            $dmg = max(1, $dmg - (int)($enc['psv'] ?? 3));
            $enc['ps'] = (int)$enc['ps'] - 1;
        }
        if (!empty($palSk['ward'])) $dmg = max(1, $dmg - (int)$palSk['ward']);
        $exp['hp'] = (int)$exp['hp'] - $dmg;
        exp_log($exp, '💥 The ' . $c['name'] . ' hits you for ' . $dmg . '.');
        $hatPop = fight_hat_check($exp, $enc);   // fight_scene: the hat flies off once, when a hit takes you under a quarter of your health
        fight_ev(['from' => 'foe', 'to' => 'me', 'dmg' => (int)$dmg, 'miss' => false] + ($hatPop ? ['pop' => true] : []));
    } else {
        exp_log($exp, '🛡️ The ' . $c['name'] . ' misses you.');
        fight_ev(['from' => 'foe', 'to' => 'me', 'miss' => true]);
    }
    if ($enc['bark'] > 0) $enc['bark']--;
    $enc['rd'] = (int)($enc['rd'] ?? 0) + 1;
    if (!empty($palSk['rally']) && empty($enc['pr']) && (int)$exp['hp'] > 0 && (int)$exp['hp'] * 10 <= (int)$exp['max_hp'] * 3) {   // v2.3.8 Boon rally: once a fight at 30% health or less
        $enc['pr'] = 1;
        $rh = min((int)$palSk['rally'], (int)$exp['max_hp'] - (int)$exp['hp']);
        $exp['hp'] = (int)$exp['hp'] + $rh;
        exp_log($exp, '🌱 Your pal rallies you: +' . $rh . ' health.');
        fight_ev(['from' => 'me', 'move' => 'heal', 'heal' => (int)$rh]);
    }
    $exp['encounter'] = json_encode($enc);

    if ((int)$exp['hp'] <= 0) {
        fight_ev(['end' => 'ko']);
        knock_out($u, $exp, $c);
        return true;
    }
    return false;
}

/** 2.7.01: may this drop row roll here? Gates: `reg` (region codes joined by /), `lvmin`, `lvmax` (the creature's fight level). A row with no gate columns is open. */
function creature_drop_open(array $dr, string $region, int $level): bool
{
    $reg = (string)($dr['reg'] ?? '');
    if ($reg !== '' && !in_array($region, explode('/', $reg), true)) return false;
    if (isset($dr['lvmin']) && $dr['lvmin'] !== '' && $level < (int)$dr['lvmin']) return false;
    if (isset($dr['lvmax']) && $dr['lvmax'] !== '' && $level > (int)$dr['lvmax']) return false;
    return true;
}

/** The five regions: what golden drops can be (gold_drop). */
const GOLD_DROPS = ['golden-talon', 'jade-eye', 'desert-gem', 'toad-jewel', 'pearl', 'marsh-pearl', 'sky-talon'];
const RARE_DROP_MAX = 4;    // a drop of this chance or less is a rare one
const RARE_DROP_PLUS = 6;   // from the level of 'rare_drops' it comes this much more often
const GOLD_DROP_PCT = 4;    // from the level of 'gold_drops' a won fight gives one of GOLD_DROPS this often

/** The chance of one drop row for this gnome, before luck. */
function creature_drop_chance(array $u, array $dr): int
{
    return (int)$dr['chance'] + (rw_fn('level_has') && (int)$dr['chance'] <= RARE_DROP_MAX && level_has($u, 'rare_drops') ? RARE_DROP_PLUS : 0);
}

/** From level 89 a won fight sometimes gives a golden thing: its item id, or 0. */
function gold_drop(array $u): int
{
    if (!rw_fn('level_has') || !level_has($u, 'gold_drops') || random_int(1, 100) > GOLD_DROP_PCT) return 0;
    return (int)item_id_by_slug(GOLD_DROPS[array_rand(GOLD_DROPS)]);
}

/** 2.7.01: [min, max] Petals a win over this creature gives (data/pf_creatures.txt; [0, 0] for a creature the file does not list). */
function creature_petal_range(array $c): array
{
    if (rw_on()) {   // 10 + 3 a level, by size, give or take a sixth; a boss pays double
        $n = (10 + 3 * max(1, (int)$c['level'])) * (['small' => 0.7, 'large' => 1.4, 'boss' => 2.0][(string)$c['size']] ?? 1.0);
        return [(int)round($n * 5 / 6), (int)round($n * 7 / 6)];
    }
    require_once __DIR__ . '/pfdeck.php';
    $r = pfd_creature_rows()[(string)($c['slug'] ?? '')] ?? null;
    return $r ? [(int)$r['petals'][0], (int)$r['petals'][1]] : [0, 0];
}

/** 2.7.01: the XP of a win before outgrown-area scaling: the creature's xp times the row's exp multiplier (1.0 for a creature the file does not list). */
function creature_win_xp(array $c): int
{
    if (rw_on()) return creature_xp((string)$c['size'], (int)$c['level']);
    require_once __DIR__ . '/pfdeck.php';
    $r = pfd_creature_rows()[(string)($c['slug'] ?? '')] ?? null;
    return $r ? (int)round((int)$c['xp'] * (float)$r['expm']) : (int)$c['xp'];
}

/** The creature's own drops, rolled and given: [[name, qty, img], ...]. $calmed: only the special ones (seed, Gardening Guide); the gift comes on top. $spoils = percent points from pals. */
function creature_loot(array $u, array &$exp, array $c, bool $calmed, int $spoils = 0): array
{
    $uid = (int)$u['id']; $loot = [];
    $scene = exp_scene($exp);
    $luckBonus = max(0, luck_mod($u)) * 2;
    $dropReg = scene_region_code($scene);   // 2.7.01: @reg and @lv gates are checked before the roll
    foreach (q('SELECT * FROM creature_drops WHERE creature_id = ?', [$c['id']])->fetchAll() as $dr) {
        if (!creature_drop_open($dr, $dropReg, (int)$c['level'])) continue;
        if ($calmed && !in_array($dr['special'], ['seed', 'guide'], true)) continue;
        if (random_int(1, 100) > min(100, creature_drop_chance($u, $dr) + $luckBonus + $spoils)) continue;
        if ($dr['special'] === 'seed') {
            unset($GLOBALS['gv_last_seed_id']);
            $sLog = give_local_seed($u, $scene);
            exp_log($exp, $sLog ?? give_find($u, $scene));
            $sid = (int)($GLOBALS['gv_last_seed_id'] ?? 0);   // the local seed that was found: its packet picture (a plain find has none)
            $loot[] = ['name' => 'a seed', 'qty' => 1, 'img' => $sid ? (string)(item_art_map()['id'][$sid] ?? '') : ''];
        } elseif ($dr['special'] === 'guide') {
            $rCode = $scene['region_id'] ? (string)q_val('SELECT code FROM regions WHERE id = ?', [$scene['region_id']]) : '';
            $gid = $rCode ? item_id_by_slug(guide_item_slug($rCode)) : 0;
            if ($gid) {
                give_item($uid, $gid, 1);
                exp_log($exp, '📗 The ' . $c['name'] . ' was guarding a Gardening Guide!');
                $loot[] = ['name' => 'Gardening Guide', 'qty' => 1, 'img' => (string)(item_art_map()['id'][$gid] ?? '')];
            }
        } elseif ($dr['item_id']) {
            $qty = calling_perk($u, 'drop_double') > 0 ? 2 : 1;   // v0.9.1: Master Thornblades get double drops
            give_item($uid, (int)$dr['item_id'], $qty);
            exp_log($exp, '🎁 Loot: ' . ($qty > 1 ? $qty . ' × ' : '') . q_val('SELECT name FROM items WHERE id = ?', [$dr['item_id']]));
            $loot[] = ['name' => (string)q_val('SELECT name FROM items WHERE id = ?', [$dr['item_id']]), 'qty' => (int)$qty, 'img' => (string)(item_art_map()['id'][(int)$dr['item_id']] ?? '')];
        }
    }
    return $loot;
}

function win_fight(array $u, array &$exp, array $c, bool $peaceful, bool $full = false, array $stolen = []): void   // $full (puzzle combat Charm): full XP and a gift instead of drops
{
    $exp['_won'] = true;   // this request won a fight (not saved): the lair check in adventure.php reads it instead of counting on the log
    $uid = (int)$u['id'];
    $ps = ppal_boons_on() ? ppal_skills($u) : [];   // v2.3.8: Boons spoils (drop chance) and lesson (Fighting XP); [] with no pals along
    $cxp = creature_win_xp($c);   // 2.7.01: x the exp multiplier of the creature's row
    $xp = $peaceful && !$full ? intdiv($cxp, 2) : $cxp;
    if ($full && $peaceful) $xp = intdiv($xp * 125, 100);   // 2.7.08 (Josh: buff Charm): a puzzle Charm win pays 25% more XP and Petals
    $pct = outlevel_percent($u, max((int)($exp['level'] ?? 0), (int)$c['level']));   // v0.7.75: outgrown areas give less XP (drops unchanged); judged by the area, not a weaker creature in it
    $xp = outlevel_scale($xp, $pct);
    [$pMin, $pMax] = creature_petal_range($c);   // 2.7.01: Petals from the row: half when befriended (not a puzzle Charm), cut in an outgrown area like XP
    $petals = $pMax > 0 ? random_int($pMin, $pMax) : 0;
    if ($full && $peaceful) $petals = intdiv($petals * 125 + 99, 100);
    if ($petals > 0) { if ($peaceful && !$full) $petals = max(1, intdiv($petals, 2)); give_petals($uid, outlevel_scale($petals, $pct), 'creature'); $petals = outlevel_scale($petals, $pct); }
    if (rw_on()) $xp = max($xp, fight_xp_floor((int)$c['level'], (int)$u['level'], $peaceful));   // a fair fight is always worth a real bit of the level
    $first = $full && $peaceful && creature_first_calm($uid, $c);
    if ($first) $xp *= 2;
    if (!empty($ps['lesson'])) $xp = intdiv($xp * (100 + (int)$ps['lesson']), 100);
    if (rw_on()) $lvl = add_xp($uid, $xp, 'Fighting');   // creature XP grows with the creature's level already
    else [$xp, $lvl] = add_action_xp($uid, $xp, 'Fighting', (int)$u['level']);   // v0.9.7: action XP grows with the gnome's level (after the outgrown-area cut)
    require_once __DIR__ . '/jobs.php';
    $fx = ['size' => (string)($c['size'] ?? 'small'), 'peaceful' => $peaceful ? 1 : 0];
    job_event($uid, 'defeat', (string)$c['slug'], 1, $fx);   // v0.9.4 N9: creature slug + size (defeat counts befriended too; peaceful=0 for fights only)
    if ($peaceful) calling_event($uid, 'befriend', (string)$c['slug'], 1, $fx);
    exp_log($exp, ($peaceful ? '🌸' : '🏆') . ' The ' . $c['name'] . ' is ' . ($peaceful ? 'befriended' : 'defeated') . '! +' . $xp . ' XP' . ($petals > 0 ? ', +' . $petals . ' Petals' : '') . outlevel_note($pct));
    if ($first) exp_log($exp, '🌸 The first ' . $c['name'] . ' you ever calmed: twice the XP.');
    if ($lvl) exp_log($exp, rw_on() ? level_up_line($u, (int)$u['level'], $lvl) : '🎉 Gnome level ' . $lvl . '! New stat points to spend.');
    if (unlock_entries($uid, 'creature:' . $c['slug'])) {
        exp_log($exp, '📖 New Almanac page: ' . $c['name'] . '!');
    }
    $loot = $stolen;   // for the end scene: what dropped (name, qty, picture), starting with anything lifted with Pluck
    if (!$peaceful || $full) $loot = array_merge($loot, creature_loot($u, $exp, $c, $peaceful, (int)($ps['spoils'] ?? 0)));   // 2.6.63: a puzzle Charm ($full) also rolls the species' special drops (seed, Gardening Guide), which the gift alone skipped; ordinary drops stay for a win
    if (!$peaceful && $pct >= 100 && ($gid = gold_drop($u))) {
        $gname = (string)q_val('SELECT name FROM items WHERE id = ?', [$gid]);
        give_item($uid, $gid, 1);
        exp_log($exp, '🎁 Something golden falls: ' . $gname);
        $loot[] = ['name' => $gname, 'qty' => 1, 'img' => (string)(item_art_map()['id'][$gid] ?? '')];
    }
    if ($peaceful && $full) {   // puzzle combat Charm: the species' gift (pfight_data.php PF_GIFT; a Bloomcaller gets the rarer one), else its likeliest drop
        require_once __DIR__ . '/pfight_data.php';
        $g = PF_GIFT[(string)$c['slug']] ?? null;
        $gid = $g ? item_id_by_slug(slugify((string)$g[($u['calling'] ?? '') === 'bloomcaller' ? 1 : 0])) : 0;
        if (!$gid) $gid = (int)q_val('SELECT cd.item_id FROM creature_drops cd WHERE cd.creature_id = ? AND cd.item_id IS NOT NULL AND cd.reg IS NULL AND cd.lvmin IS NULL AND cd.lvmax IS NULL ORDER BY cd.chance DESC, cd.id LIMIT 1', [$c['id']]);
        if ($gid) {
            $gname = (string)q_val('SELECT name FROM items WHERE id = ?', [$gid]);
            give_item($uid, $gid, 1);
            exp_log($exp, '🎁 The ' . $c['name'] . ' leaves you a gift: ' . $gname);
            $loot[] = ['name' => $gname, 'qty' => 1, 'img' => (string)(item_art_map()['id'][$gid] ?? '')];
        }
    }
    foreach (check_milestones($uid) as $m) exp_log($exp, $m);
    if (calling_perk($u, 'full_heal') > 0 && (int)$exp['hp'] < (int)$exp['max_hp']) {   // v0.9.1: Master Thornblades heal fully after a win
        $exp['hp'] = (int)$exp['max_hp'];
        exp_log($exp, '🗡️ You shake it off: full health.');
    }
    if (rw_on()) win_fight_after($exp, $c, $peaceful, ['xp' => (int)$xp, 'petals' => $petals, 'drops' => $loot, 'level' => (int)$lvl, 'first' => $first]);
    fight_ev(['__merge' => ['xp' => (int)$xp, 'lvl' => $lvl ? (int)$lvl : 0, 'loot' => $loot]]);   // the end scene shows these
    $exp['encounter'] = null;
}

/**
 * The end of a won fight in the five regions: a quarter of the health comes back, the other modules hear of it (hook fight_won), and what was won
 * is kept for the result card: fight_result_take(). $won = [xp, petals, drops: [{name, qty, img}], level: the new level or 0].
 */
function win_fight_after(array &$exp, array $c, bool $calmed, array $won): void
{
    $max = (int)$exp['max_hp'];
    $heal = min($max - (int)$exp['hp'], (int)ceil($max / 4));
    if ($heal > 0) {
        $exp['hp'] = (int)$exp['hp'] + $heal;
        exp_log($exp, '🌿 You catch your breath: +' . $heal . ' health.');
    }
    $more = rw_hook('fight_won', [], (int)$exp['user_id'], $c, $calmed);
    $_SESSION['fight_result'] = $won + ['exp' => (int)($exp['id'] ?? 0), 'end' => $calmed ? 'calmed' : 'off', 'slug' => (string)$c['slug'], 'name' => (string)$c['name'],
        'lv' => (int)$c['level'], 'size' => (string)$c['size'], 'heal' => max(0, $heal), 'more' => $more];
}

/** What the last won fight of this walk gave (win_fight_after), once; null when there is none. */
function fight_result_take(int $expId): ?array
{
    $r = $_SESSION['fight_result'] ?? null;
    if (!is_array($r) || (int)$r['exp'] !== $expId) return null;
    unset($_SESSION['fight_result']);
    return $r;
}

function knock_out(array $u, array &$exp, array $c): void
{
    $from = q_one('SELECT * FROM locations WHERE id = ?', [$exp['from_id']]);
    exp_log($exp, '💫 The ' . $c['name'] . ' knocks you flat. You wake up back in ' . $from['name'] . ', a bit sore but with all your things.');
    $exp['status'] = 'ko';
    $exp['encounter'] = null;
    if (hp_on()) $exp['hp'] = max(1, (int)ceil((int)$exp['max_hp'] * hp_pct('hp_ko_percent', 50) / 100));   // v2.3.5: you wake up hurt
    q('UPDATE users SET location_id = ?, location = ?, arrived_at = ?, energy = CASE WHEN energy > 2 THEN energy - 2 ELSE 0 END WHERE id = ?',
        [$from['id'], $from['region'], now(), $u['id']]);
    unlock_entries((int)$u['id'], 'creature:' . $c['slug']);   // you still saw it
}

/** Fight to the end automatically. Only allowed when the outcome is certain. */
function auto_resolve(array $u, array &$exp): void
{
    for ($i = 0; $i < 200; $i++) {
        if (combat_turn($u, $exp, 'attack')) return;
    }
}

// ----------------------------------------------------------------- v1.3.0: odds, fight on, rest

/** v1.3.0: the percent of its health a creature of this level and size has in a fight (100 for the early game). */
function creature_hp_percent(array $c): int
{
    $lvl = (int)($c['level'] ?? 1);
    $from = (int)setting('creature_hp_ramp_from');
    $to = max($from + 1, (int)setting('creature_hp_ramp_to'));
    if ($lvl <= $from) return 100;
    $late = 100;
    foreach (explode(',', (string)setting('creature_hp_late_percent')) as $kv) {
        [$k, $v] = array_pad(explode(':', trim($kv), 2), 2, '');
        if (trim($k) === (string)($c['size'] ?? '') && is_numeric($v)) $late = max(10, min(100, (int)$v));
    }
    return max(10, (int)round(100 - (100 - $late) * min(1, ($lvl - $from) / ($to - $from))));
}

/** v1.3.0: once per fight, ease the creature's health (stored in the encounter, no schema change). Safe to call again; the views call it on a copy. */
function fight_prep(array &$enc, array $c): void
{
    if (isset($enc['hs'])) return;
    $pct = creature_hp_percent($c);
    $enc['hs'] = $pct;
    if ($pct >= 100) return;
    $enc['max'] = combat_pct((int)$enc['max'], $pct);
    $enc['hp'] = (int)$enc['hp'] > 0 ? min($enc['max'], combat_pct((int)$enc['hp'], $pct)) : 0;
}

/** v1.3.0: how many of the d20 rolls reach $need with a +$bonus (never auto-hit or auto-miss), as a 0-20 count. */
function rolls_reaching(int $need, int $bonus): int
{
    return max(0, min(20, 21 - ($need - $bonus)));
}

/** v1.3.0: the numbers behind the fight card's odds line. One place, used by the page and the walk bar. */
function fight_odds(array $u, array $exp, array $enc): array
{
    $c = encounter_creature($enc);
    fight_prep($enc, $c);
    $gc = gnome_combat($u, true);
    $need = max(1, (int)$c['defense'] - $gc['atk']);
    $hitN = max(0, min(20, 21 - $need));
    $hit = $hitN / 20;
    $critN = max(0, min(20, 21 - max($gc['crit_from'], $need)));   // a natural crit roll that also hits
    $critP = $critN / 20 + ((float)$gc['luck_crit'] / 100) * ($hit - $critN / 20);
    $half = ($gc['dmg_die'] + 1) / 2;
    $avg = $half + $gc['dmg_bonus'] + ($hit > 0 ? $critP / $hit * $half : 0);   // average damage of a hit, crit chance included
    $dpr = $hit * $avg;
    $lo = max(1, 1 + (int)$c['dmg_bonus']);
    $hi = max(1, (int)$c['dmg_die'] + (int)$c['dmg_bonus']);
    if (!empty($enc['bark'])) { $lo = max(1, intdiv($lo, 2)); $hi = max(1, intdiv($hi, 2)); }
    $foe = rolls_reaching($gc['ac'], (int)$c['attack']) / 20;
    $rounds = $dpr > 0 ? (int)ceil(max(1, (int)$enc['hp']) / $dpr) : 99;
    return ['hit' => (int)round($hit * 100), 'foe_hit' => (int)round($foe * 100), 'lo' => $lo, 'hi' => $hi, 'rounds' => min(99, $rounds),
        'text' => 'You hit ' . (int)round($hit * 100) . '% · It hits you ' . (int)round($foe * 100) . '% for ' . ($lo === $hi ? $lo : $lo . '–' . $hi) . ' · about ' . min(99, $rounds) . ' round' . ($rounds === 1 ? '' : 's')];
}

/** v1.3.0: the last few rounds of the current fight, oldest first (a round ends with the creature's turn).
 *  v1.9.0: $rounds = 0 gives the whole current fight (back to the line that started it). */
function fight_recent_rounds(array $exp, int $rounds = 3): array
{
    $log = json_decode((string)$exp['log'], true) ?: [];
    $out = [];
    $ends = 0;
    for ($i = count($log) - 1; $i >= 0 && ($rounds === 0 || count($out) < 8); $i--) {
        $line = (string)$log[$i];
        if (preg_match('/^(🏆|🌸|🏃|💫|❓|🎉|📖|🎁)|blocks your way/u', $line)) break;
        if ($rounds > 0 && preg_match('/^(💥|🛡️) /u', $line)) {
            if ($ends >= $rounds) break;
            $ends++;
        }
        array_unshift($out, $line);
    }
    return $out;
}

/** v1.3.0: the odds line and the last three rounds, as one block for both fight views.
 *  v1.9.0: $showAll adds a "Show all (N)" fold with the whole fight so far in a scrollable box (the walk bar keeps it short). */
function fight_card_extra(array $u, array $exp, array $enc, int $nRounds = 3, bool $showAll = false): string
{
    $o = fight_odds($u, $exp, $enc);
    $html = '<p class="fodds" title="Your chance to hit, its chance to hit you and its damage, and roughly how long the fight lasts.">' . e($o['text']) . '</p>';
    $rounds = fight_recent_rounds($exp, $nRounds);
    if ($rounds) $html .= '<ul class="frounds" aria-label="Last rounds">' . implode('', array_map(fn($l) => '<li>' . e($l) . '</li>', $rounds)) . '</ul>';
    if ($showAll) {
        $all = fight_recent_rounds($exp, 0);
        if (count($all) > count($rounds)) {
            $html .= '<details class="trekall fightall"><summary>Show all (' . count($all) . ')</summary><div class="tkall" tabindex="0" role="log" aria-label="Whole fight log"><ul class="frounds">'
                . implode('', array_map(fn($l) => '<li>' . e($l) . '</li>', $all)) . '</ul></div></details>';
        }
    }
    return $html;
}

/** v1.3.0: Fight on is offered while the gnome is at half health or better. */
function can_fight_on(array $exp): bool
{
    return (int)$exp['hp'] * 2 >= (int)$exp['max_hp'];
}

/** v1.3.0: keep attacking (never the ability) until the fight ends, health drops under half, or 30 rounds. Caller holds the transaction.
 *  v1.4.0: also notes every round (log lines, foe and gnome health after) for assets/fighton.js to replay; the server stays the only judge. */
function fight_on(array $u, array &$exp): void
{
    if (!can_fight_on($exp)) { exp_log($exp, '😮‍💨 You’re too hurt to fight on blindly. Choose each move.'); return; }
    $enc0 = json_decode((string)$exp['encounter'], true) ?: [];
    $c = encounter_creature($enc0);
    fight_prep($enc0, $c);
    $foe = max(0, (int)($enc0['hp'] ?? 0));
    $rep = ['exp' => (int)$exp['id'], 't' => time(), 'foe' => (string)($c['name'] ?? 'Creature'), 'lv' => (int)($c['level'] ?? 1),
            'ico' => creature_icon((string)($c['name'] ?? ''), (string)($c['size'] ?? 'small')), 'me' => gnome_name($u),
            'fmax' => max(1, (int)($enc0['max'] ?? $foe)), 'f0' => $foe, 'mmax' => max(1, (int)$exp['max_hp']), 'm0' => max(0, (int)$exp['hp']),
            'end' => false, 'rounds' => []];
    $orig = json_decode((string)$exp['log'], true) ?: [];
    $all = $orig;
    $stopLine = null;
    for ($i = 0; $i < 30; $i++) {
        $exp['log'] = '[]';   // v1.4.0: only this round's lines land here; merged back below
        $over = combat_turn($u, $exp, 'attack');
        $new = json_decode((string)$exp['log'], true) ?: [];
        $all = array_merge($all, $new);
        $mine = max(0, (int)$exp['hp']);
        $encNow = $exp['encounter'] ? json_decode((string)$exp['encounter'], true) : null;
        $foe = $encNow ? max(0, (int)($encNow['hp'] ?? 0)) : ($mine > 0 ? 0 : $foe);
        $lines = array_values(array_filter($new, fn($l) => preg_match('/^(⚔️|💥|🛡️|🧪|🗡️)/u', (string)$l)));
        $rep['rounds'][] = ['l' => $lines, 'f' => $foe, 'm' => $mine, 'c' => (bool)preg_grep('/critical/u', $lines)];
        if ($over) { $rep['end'] = true; break; }
        if (!can_fight_on($exp)) {
            $all[] = '⏩ You stop fighting on: you’re under half health (' . $mine . '/' . (int)$exp['max_hp'] . ').';
            break;
        }
    }
    if (!$over) {
        if ($i >= 30) $all[] = '⏩ You pause after 30 rounds to catch your breath.';
    }
    $exp['log'] = json_encode(array_slice($all, -exp_log_cap($exp)));
    if ($rep['rounds']) $_SESSION['fight_replay'] = $rep;
}

/** v1.4.0: the replay of the last Fight on for this expedition (once, if fresh), or null. */
function fight_replay_take(int $expId): ?array
{
    $r = $_SESSION['fight_replay'] ?? null;
    if (!is_array($r) || (int)($r['exp'] ?? 0) !== $expId) return null;
    unset($_SESSION['fight_replay']);
    return time() - (int)($r['t'] ?? 0) <= 30 && !empty($r['rounds']) ? $r : null;
}

/** v1.4.0: a hidden stage that assets/fighton.js plays (rounds one by one) and then removes; without JS it just stays hidden. */
function fight_replay_stage(int $expId): string
{
    $r = fight_replay_take($expId);
    if (!$r) return '';
    $side = fn(string $cls, string $ico, string $name, int $v, int $max) => '<div class="fo-side ' . $cls . '"><span class="fo-ico" aria-hidden="true">' . $ico . '</span> <b>' . e($name) . '</b><br>'
        . '<meter min="0" max="' . $max . '" low="' . (int)ceil($max / 3) . '" value="' . $v . '"></meter> <span class="fo-n">❤️ ' . $v . '/' . $max . '</span></div>';
    $data = ['f0' => $r['f0'], 'fmax' => $r['fmax'], 'm0' => $r['m0'], 'mmax' => $r['mmax'], 'rounds' => $r['rounds']];
    return '<div class="fostage' . (!empty($r['end']) ? ' fo-end' : '') . '" hidden data-replay="' . e((string)json_encode($data, JSON_UNESCAPED_UNICODE)) . '">'
        . $side('me', '🧙', (string)$r['me'], (int)$r['m0'], (int)$r['mmax'])   // you first, on the left like your gnome on the stage
        . $side('foe', (string)$r['ico'], $r['foe'] . ' (lv ' . (int)$r['lv'] . ')', (int)$r['f0'], (int)$r['fmax'])
        . '<ul class="fo-lines" aria-hidden="true"></ul><p class="fo-hint">Tap to skip</p></div>';
}

/** v1.3.0: a quiet step (a find or nothing) lets the gnome catch a breath: heal a percent of max health and note it on the step's log line. */
function rest_heal(array &$exp): void
{
    $pct = max(0, min(50, (int)setting('walk_rest_heal_percent')));
    $max = (int)$exp['max_hp'];
    if ($pct <= 0 || (int)$exp['hp'] >= $max || (int)$exp['hp'] <= 0) return;
    $n = max(1, (int)round($max * $pct / 100));
    if (mark_hooks_on()) $n = mark_heal((int)$exp['user_id'], $n, mark_ctx_walk((int)$exp['from_id'], (int)$exp['to_id'], (int)$exp['route_id']) + ['group' => 'trail', 'heal' => 'trail']);   // F09 lasting marks: resting on a trail
    $n = min($max - (int)$exp['hp'], $n);
    $exp['hp'] = (int)$exp['hp'] + $n;
    $log = json_decode((string)$exp['log'], true) ?: [];
    if ($log) {
        $log[count($log) - 1] .= ' +' . $n . ' ❤️';
        $exp['log'] = json_encode(array_slice($log, -exp_log_cap($exp)));
    }
}

/** v1.3.0: after an explore step, rest-heal if it was a step (its header line says "danger level") that ended with nothing waiting. */
function rest_after_explore(array &$exp, int $logCountBefore): void
{
    if ($exp['status'] !== 'active' || $exp['encounter']) return;
    $log = json_decode((string)$exp['log'], true) ?: [];
    if (count($log) <= $logCountBefore) return;
    foreach (array_slice($log, $logCountBefore) as $l) {
        if (str_contains((string)$l, 'danger level')) { rest_heal($exp); return; }
    }
}

// ----------------------------------------------------------------- Problems

function solve_problem(array $u, array &$exp, int $option): void
{
    $enc = json_decode((string)$exp['encounter'], true);
    $p = q_one('SELECT * FROM problems WHERE id = ?', [$enc['id']]);
    $opts = json_decode((string)$p['options'], true) ?: [];
    if (!isset($opts[$option])) return;
    $o = $opts[$option];
    $o['dc'] = (int)$o['dc'] + (int)($enc['dc_bonus'] ?? 0);   // harder further off the path (v0.7.25)
    $stat = isset(GNOME_STATS[$o['stat']]) ? $o['stat'] : 'grit';
    $roll = d(20);
    $total = $roll + eff_mod($u, $stat) + calling_perk($u, 'wonder_bonus');   // v0.9.1: Seedkeepers read puzzles better
    if ($total < (int)$o['dc'] && ($exp['kind'] ?? 'walk') === 'delve' && mark_hooks_on() && mark_charge_fire_one((int)$u['id'], 'failed_check_at_a_wonder', ['kind' => $stat, 'region' => scene_region_code(exp_scene($exp))])) {   // A2 lasting marks: a failed check in a delve is rolled again
        $total = d(20) + eff_mod($u, $stat) + calling_perk($u, 'wonder_bonus');
        exp_log($exp, '🏅 A lasting mark: rolled again, ' . $total . '.');
    }
    $name = GNOME_STATS[$stat][0];
    if ($total >= (int)$o['dc']) {
        $pct = outlevel_percent($u, (int)$exp['level']);   // v0.7.75: outgrown areas give less XP
        $xp = outlevel_scale((int)$o['dc'], $pct);
        add_xp((int)$u['id'], $xp);
        exp_log($exp, '✅ ' . $o['label'] . ': success! (' . $name . ' ' . $total . ' vs ' . $o['dc'] . ') +' . $xp . ' XP' . outlevel_note($pct));
        if (random_int(1, 100) <= 35) exp_log($exp, give_find($u, exp_scene($exp)));
    } else {
        q('UPDATE users SET energy = CASE WHEN energy > 1 THEN energy - 1 ELSE 0 END WHERE id = ?', [$u['id']]);
        exp_log($exp, '❌ ' . $o['label'] . ': not quite (' . $name . ' ' . $total . ' vs ' . $o['dc'] . '). It costs you 1 energy, but you get through in the end.');
    }
    $exp['encounter'] = null;
}

/** Finish the walk: arrive at the destination, unlock its Almanac page. */
function arrive(array $u, array &$exp): void
{
    $to = q_one('SELECT * FROM locations WHERE id = ?', [$exp['to_id']]);
    q('UPDATE users SET location_id = ?, location = ?, arrived_at = ? WHERE id = ?', [$to['id'], $to['region'], now(), $u['id']]);
    $exp['status'] = 'done';
    if (($exp['kind'] ?? 'walk') === 'walk' && (int)($exp['route_id'] ?? 0) > 0) { require_once __DIR__ . '/stop_mark_flags_b.php'; mark_road_note((int)$u['id'], (int)$exp['route_id']); }   // lasting marks s6b: the road walked to its end
    exp_log($exp, '🏡 You arrive at ' . $to['name'] . '.');
    if (($mc = mark_walk_coin((int)$u['id'], $exp)) !== '') exp_log($exp, $mc);   // A4 lasting marks: a coin on a road walk, when you arrive
    if ($amb = road_arrival_line($to)) exp_log($exp, $amb);   // v1.9.3: the stop's own ambience for this time of day
    if (unlock_entries((int)$u['id'], 'village:' . $to['slug'])) {
        exp_log($exp, '📖 New Almanac page: ' . $to['name'] . '!');
    }
    if ($to['region_id'] && record_region_visit((int)$u['id'], (int)$to['region_id'])) {   // v0.7.43: a new region reached on foot
        $rg = q_one('SELECT gnomish_name FROM regions WHERE id = ?', [$to['region_id']]);
        exp_log($exp, '🗺️ You’ve reached ' . ($rg['gnomish_name'] ?? 'a new region') . ' for the first time! You can now travel straight here from anywhere.');
        add_xp((int)$u['id'], 10 + location_min_level((int)$to['id']));
    }
    if ($to['region_id'] && setting('seals_open') === '1') {   // 2.8.85: Standing may have moved on the way (a new place, a page): award the area's Seal if it is due
        require_once __DIR__ . '/seals.php';
        if (region_seal_check((int)$u['id'], (int)$to['region_id'])) exp_log($exp, '🔏 Wren binds a new section of her Almanac: the ' . seal_area_name((int)$to['region_id']) . ' Seal is yours!');
    }
    $routeKind = (string)q_val('SELECT kind FROM routes WHERE id = ?', [$exp['route_id']]); calling_event((int)$u['id'], 'arrive', (string)$to['slug'], 1, ['kind' => (string)$to['kind']]); if ($routeKind !== '') calling_event((int)$u['id'], 'walk', $routeKind, 1, ['kind' => $routeKind]);   // v0.9.4 N1: one event per leg
    $walkXp = 2 + intdiv((int)q_val('SELECT level FROM routes WHERE id = ?', [$exp['route_id']]), 2);
    add_xp((int)$u['id'], outlevel_scale($walkXp, outlevel_percent($u, (int)($exp['level'] ?? 1))));   // v0.7.75: outgrown areas give less XP
    foreach (check_milestones((int)$u['id']) as $m) exp_log($exp, $m);
}
