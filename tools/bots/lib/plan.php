<?php
// Planned play (round 3): the Seal plan (Expedition Standing in the two tier-2 areas, whose Seals open the Warden doors to tier 3),
// the journey hand-ins, the calling mentor, the village quests, and the tools a plan needs (axe, pick from Mossbottom's shop).
// Everything is done through the game's own pages; what the plan knows comes from gvb_eval_plan (read only).
require_once __DIR__ . '/acts.php';

const GVB_PLAN_ROLES = ['explorer' => 75, 'mender' => 75, 'townsfolk' => 65, 'generalist' => 55];   // share of turns (percent) given to the plan; the rest is the role's own play, inside the area
const GVB_PLAN_AREAS = [2, 5];        // Maizehollow (CA) and Mistmoor (NWE): the two Seals every tier-3 door asks for (GATE_NEEDS in game/includes/seals.php)
const GVB_TIER3_AREAS = [3, 4, 6, 7]; // CB, SA, SE, EE
const GVB_PLAN_LEVEL = 12;
const GVB_HUB_TOOL_SHOP = 15;         // Twigg's Seed Emporium in Mossbottom: the only shelf with a hatchet and a rock pick; Mossbottom's shops can be used from anywhere
/** A building material: [tool, landscapes where its raw thing is found, raw slugs => how many make one]. */
const GVB_RAW = [
    'timber-plank' => ['axe', ['forest', 'grassland', 'mountain', 'tundra'], ['pine-log' => 2, 'birch-log' => 2, 'oak-log' => 1, 'driftwood' => 2, 'palm-trunk' => 2]],
    'building-stone' => ['pick', ['grassland', 'mountain', 'desert'], ['flint' => 3]],
    'flint' => ['pick', ['grassland', 'mountain', 'desert'], []],
    'rope' => ['forage', ['wetland', 'tundra'], ['cottongrass' => 2, 'cattail-root' => 2, 'coir-fibre' => 2]],
    // the local materials a stop's upgrade asks for in the two areas (game/includes/data/region_locals.txt, gatherables.txt)
    'red-ochre' => ['pick', ['mountain', 'desert'], []],
    'laterite-clay' => ['pick', ['rainforest'], []],
    'sphagnum' => ['forage', ['wetland', 'tundra'], []],
    'cottongrass' => ['forage', ['tundra', 'wetland'], []],
    'pine-log' => ['axe', ['forest', 'mountain'], []],   // a landmark repair stage can ask for logs as they are
];
const GVB_PLAN_KEEP = ['timber-plank', 'building-stone', 'rope', 'flint', 'pine-log', 'birch-log', 'oak-log', 'driftwood', 'palm-trunk', 'cottongrass', 'cattail-root', 'coir-fibre', 'slate-shard', 'river-clay', 'red-ochre', 'laterite-clay', 'sphagnum'];   // never sold by a planning bot

/** Read the plan's picture of the world (cached for a few game hours and per place). */
function gvb_plan_read(GvbBot $b, bool $force = false): Generator
{
    $here = (int)($b->st['location_id'] ?? 0); $p = $b->mem['plan'] ?? null;
    if (!$force && $p && $p['at'] === $here && $p['tick'] + 240 > $b->tick() && $p['tick'] <= $b->tick() && empty($b->mem['plan_dirty'])) return $p;
    $r = yield from $b->evalReq('gvb_eval_plan', ['areas' => GVB_PLAN_AREAS, 'ruin_areas' => GVB_TIER3_AREAS]);
    if (!is_array($r) || !isset($r['areas'])) return null;
    $r['at'] = $here; $r['tick'] = $b->tick(); $b->mem['plan'] = $r; $b->mem['plan_dirty'] = 0;
    foreach ($r['seals'] ?? [] as $rid) { $code = $rid; $b->rec?->first($b, 'seal_' . $rid, 'Standing ' . ($r['areas'][$rid]['best'] ?? '?')); }
    return $r;
}

/** What the plan is short of, in pieces: material slug => how many more it needs for the stop it is building and the next stage of each chapter of the area. */
function gvb_plan_short(array $p, array $A, int $extraLit): array
{
    $need = [];
    foreach ($A['mine'][2] ?? [] as [$k, $q]) if ($k !== 'coins') $need[$k] = ($need[$k] ?? 0) + $q;
    if (!$A['mine'] && $extraLit > 0) { $need['building-stone'] = ($need['building-stone'] ?? 0) + 4; $need['timber-plank'] = ($need['timber-plank'] ?? 0) + 4; }   // the next Bench & lantern post
    foreach ($A['stages'] as [$ch, $needs, $ready]) foreach ($needs as [$ty, $slug, $q]) if ($ty === 'item') $need[$slug] = ($need[$slug] ?? 0) + $q;
    $short = [];
    foreach ($need as $slug => $q) { $left = $q - (int)($p['inv'][$slug] ?? 0); if ($left > 0) $short[$slug] = $left; }
    return $short;
}
/** How many pieces of a material the raw things in the satchel would make. */
function gvb_plan_raw_fit(array $inv, string $slug): int
{
    $n = 0; foreach (GVB_RAW[$slug][2] ?? [] as $raw => $per) $n += intdiv((int)($inv[$raw] ?? 0), $per);
    return $n;
}
/** The first road of the shortest allowed way to a place the test accepts (0 = none, or already there). */
function gvb_plan_route(GvbBot $b, GvbMap $map, callable $test): int
{
    $here = (int)($b->st['location_id'] ?? 0); $lv = $b->level(); $cap = $lv + 2;
    $allow = function ($id, $l, $rid) use ($b, $map, $cap) {
        if (($b->mem['unknown'][$rid] ?? -99) > $b->dayIndex() - 5) return false;
        if (($map->routes[$rid][4] ?? '') === 'side' && empty($b->mem['known'][$id])) return false;
        return $map->routes[$rid][3] <= $cap;
    };
    $p = $map->path($here, $test, $lv, $allow);
    return $p ? (int)$p[0][0] : 0;
}
/** Buy named things from a Mossbottom shop (reachable from anywhere). Returns the slugs bought. */
function gvb_hub_buy(GvbBot $b, int $sid, array $slugs): Generator
{
    yield from $b->get('shop.php?id=' . $sid);
    $s = yield from $b->evalReq('gvb_eval_shop', ['shop' => $sid]);
    $got = [];
    if (!is_array($s) || empty($s['open'])) return $got;
    foreach ($s['stock'] ?? [] as $row) {
        [$stock, $iid, $price, $left, $cat, $slug] = $row + [5 => ''];
        if (!in_array($slug, $slugs, true) || $left < 1 || $price > $b->coins()) continue;
        $res = yield from $b->post('shop.php?id=' . $sid, ['do' => 'buy', 'qty' => [$stock => '1']], 'shop:buy:hub_tool');
        if ($res['ok']) $got[] = $slug;
    }
    return $got;
}
/** The tools a plan needs: a hatchet for logs, a rock pick for flint. */
function gvb_plan_tools(GvbBot $b, array $want): Generator
{
    $day = $b->dayIndex();
    if (!$want || ($b->mem['hub_no'] ?? -9) === $day || $b->coins() < 150) return false;
    $slugs = []; if (in_array('axe', $want, true)) $slugs[] = 'hatchet'; if (in_array('pick', $want, true)) $slugs[] = 'rock-pick';
    $got = yield from gvb_hub_buy($b, GVB_HUB_TOOL_SHOP, $slugs);
    foreach ($got as $g) $b->rec?->first($b, $g === 'hatchet' ? 'axe_bought' : 'pick_bought', 'Mossbottom, from ' . ($b->st['loc_name'] ?? ''));
    if (in_array('hatchet', $got, true)) $b->mem['axe'] = 1;
    if (!$got) $b->mem['hub_no'] = $day;
    $b->mem['plan_dirty'] = 1;
    return (bool)$got;
}
/** Make building materials from what the satchel holds (the Building table needs no workshop). The crafting page teaches a recipe once every ingredient has been seen. */
function gvb_plan_craft(GvbBot $b, array $short, array $inv): Generator
{
    $wants = array_keys(array_filter($short, fn($n, $slug) => isset(GVB_RAW[$slug]) && GVB_RAW[$slug][2] && gvb_plan_raw_fit($inv, $slug) > 0, ARRAY_FILTER_USE_BOTH));
    $mark = $b->dayIndex() . ':' . (int)($b->st['items'] ?? 0);   // nothing could be made with this satchel today: not asked again until it changes
    if (!$wants || ($b->mem['pcraft_no'] ?? '') === $mark) return false;
    $did = false;
    for ($pass = 0; $pass < 2 && !$did; $pass++) {
        $c = yield from $b->evalReq('gvb_eval_craftable');
        $can = array_values(array_filter($c['can'] ?? [], fn($x) => in_array($x[5] ?? '', $wants, true)));
        if (!$can) { if ($pass === 0) { yield from $b->get('inventory.php?tab=craft&c=building'); continue; } break; }   // the page learns the recipe
        foreach ($can as [$rid, $cat, $rslug, $e, $fit, $out]) {
            $n = min($fit, (int)$short[$out], 5);
            $r = yield from $b->post('crafting.php?c=' . $cat, ['recipe_id' => (string)$rid, 'qty' => (string)max(1, $n)], 'craft:building');
            if ($r['ok']) { $did = true; $b->rec?->first($b, 'made_' . $out, $rslug); $b->rec?->first($b, 'first_craft', $out); }
        }
    }
    if (!$did) $b->mem['pcraft_no'] = $mark;
    $b->mem['plan_dirty'] = 1;
    return $did;
}

/** Gather what a plan is short of: here when the land is right, else walk to the nearest known place with such land. */
function gvb_plan_gather(GvbBot $b, GvbMap $map, array $p, array $short, int $t0): Generator
{
    $here = (int)($b->st['location_id'] ?? 0); $day = $b->dayIndex(); $inv = $p['inv']; $ls = (string)($map->locs[$here]['ls'] ?? '');
    $gather = [];   // tool => landscapes
    foreach ($short as $slug => $n) {
        if (!isset(GVB_RAW[$slug])) continue;
        [$tool, $lands, $raws] = GVB_RAW[$slug];
        if ($raws && gvb_plan_raw_fit($inv, $slug) >= $n) continue;
        if ($tool !== 'forage' && empty($p['tools'][$tool])) continue;
        $gather[$tool] = array_values(array_unique(array_merge($gather[$tool] ?? [], $lands)));
    }
    if ($gather && ($b->mem['pg_no'][0] ?? -9) !== $day) {
        foreach ($gather as $tool => $lands) {
            if (!in_array($ls, $lands, true) || ($b->mem['pg_bad'][$here . ':' . $tool] ?? -99) > $day - 3) continue;
            $n = max(2, min(10, $b->energy() - 3));
            $items0 = (int)($b->st['items'] ?? 0);
            $did = yield from gvb_a_wander($b, 1, $n, $tool);
            $b->mem['plan_dirty'] = 1;
            if ((int)($b->st['items'] ?? 0) > $items0) unset($b->mem['pg_try'][$here . ':' . $tool]);
            elseif (($b->mem['pg_try'][$here . ':' . $tool] = (int)($b->mem['pg_try'][$here . ':' . $tool] ?? 0) + 1) >= 2) { $b->mem['pg_bad'][$here . ':' . $tool] = $day; unset($b->mem['pg_try'][$here . ':' . $tool]); }   // nothing came of it here, twice: leave the place for three days
            if ($did || $b->tick() !== $t0) { $b->rec?->count($b, 'pg'); return true; }
        }
        $tools = $gather;
        $rt = gvb_plan_route($b, $map, function ($id, $l) use ($tools, $b, $day) { foreach ($tools as $tool => $lands) if (in_array($l['ls'] ?? '', $lands, true) && ($b->mem['pg_bad'][$id . ':' . $tool] ?? -99) <= $day - 3 && !in_array($l['k'] ?? '', ['lair', 'delve'], true)) return true; return false; });
        if ($rt) { $o = yield from gvb_act_walk($b, $rt, []); if ($o !== 'refused') return true; }
        else $b->mem['pg_no'] = [$day];
    }
    return false;
}

/** After both Seals (mender): the ruined havens, wonders and delves of the tier-3 areas. Find one (wandering in the area), take on its repair at the place, bring what each stage asks for, work the clearing days. */
function gvb_plan_ruin(GvbBot $b, GvbMap $map, array $p): Generator
{
    $ruins = $p['ruins'] ?? []; if (!$ruins) return false;
    $here = (int)($b->st['location_id'] ?? 0); $day = $b->dayIndex(); $t0 = $b->tick(); $inv = $p['inv'];
    foreach ($ruins as $x) if ($x[3]) $b->mem['known'][$x[1]] = 1;
    if (!in_array($map->locs[$here]['k'] ?? '', ['village', 'market', 'hub'], true)) $b->mem['known'][$here] = 1;
    $mine = array_values(array_filter($ruins, fn($x) => $x[4]));
    $areas = array_values(array_unique(array_map(fn($x) => $x[2], $ruins)));
    $hereR = (int)($map->locs[$here]['r'] ?? 0);
    if ($mine) $b->mem['ruin_area'] = $mine[0][2]; elseif (in_array($hereR, $areas, true)) $b->mem['ruin_area'] = $hereR;
    $b->mem['area'] = (int)($b->mem['ruin_area'] ?? 0);   // the role's own wandering stays in that area: that is how its places are found
    // what the open stage of my repairs asks for; which button fits each ruin today
    $short = []; $meal = 0; $go = 0; $press = [];   // place => button
    foreach ($ruins as $x) {
        $tries = (int)($b->mem['ruin_at'][$x[1] . ':' . $day] ?? 0);
        if (!$x[4]) { if (count($mine) < 2 && $tries < 1) $press[$x[1]] = 'repair_start'; continue; }
        $ready = true; $days = false;
        foreach ($x[6] as [$ty, $slug, $q, $have]) {
            if ($ty === 'days') { $days = true; continue; }
            if ($have >= $q) continue;
            $ready = false;
            if ($ty === 'item') $short[$slug] = ($short[$slug] ?? 0) + $q - $have;
            if ($ty === 'meal') $meal += $q - $have;
        }
        if ($days ? $tries < 1 : ($ready && $tries < 2)) { $press[$x[1]] = $days ? 'repair_work' : 'repair_hand'; if (!$go) $go = $x[1]; }
    }
    // at a ruin: its repair buttons are on the World page only (here.php says "Make it safe first on the World page")
    if (isset($press[$here])) {
        $b->mem['ruin_at'] = [$here . ':' . $day => (int)($b->mem['ruin_at'][$here . ':' . $day] ?? 0) + 1];
        $r = yield from $b->get('world.php');
        $did = false; $do = $press[$here];
        foreach (gvb_forms($r, 'landmark.php', ['do' => $do]) as $f) {
            $res = yield from gvb_submit_filled($b, $f, gvb_btns($f)[0] ?? null, 'place:' . $do);
            if ($res['ok']) { $did = true; $b->rec?->first($b, 'landmark_' . $do, (string)($b->st['loc_name'] ?? '')); }
            break;
        }
        $b->mem['plan_dirty'] = 1;
        if ($did || $b->tick() !== $t0) return true;
    }
    $wantTools = [];
    foreach ($short as $slug => $n) { $tool = GVB_RAW[$slug][0] ?? ''; if (($tool === 'axe' || $tool === 'pick') && empty($p['tools'][$tool])) $wantTools[$tool] = $tool; }
    if ($wantTools && (yield from gvb_plan_tools($b, array_values($wantTools)))) return true;
    if (yield from gvb_plan_craft($b, $short, $inv)) return true;
    $b->mem['plan_meals'] = $meal > 0 ? array_fill_keys($p['meal_ids'] ?? [], 1) : [];
    if ($meal > 0 && ($b->mem['pcook'][0] ?? -1) !== $day * 10 + 2 && (empty($b->mem['want_kitchen']) || isset($b->mem['gb']['bld']['kitchen']))) {
        $n = (($b->mem['pcook'][0] ?? -1) === $day * 10 + 1) ? 2 : 1; $b->mem['pcook'] = [$day * 10 + $n];
        $did = yield from gvb_plan_cook($b, $meal);
        $b->mem['plan_dirty'] = 1;
        if ($did) return true;
    }
    if ($b->energy() < 3) return false;
    if (($b->st['hp_max'] ?? 0) > 0 && (int)$b->st['hp'] * 2 < (int)$b->st['hp_max']) return false;
    if ($short && (yield from gvb_plan_gather($b, $map, $p, $short, $t0))) return true;
    // walk: to my repair when its stage can be handed in or worked; else to a ruin already found and not taken on; else to the nearest tier-3 area with ruins
    $no = $b->mem['plan_no'] ?? [];
    $target = $go && $go !== $here ? $go : 0;
    if (!$target && count($mine) < 2) foreach ($ruins as $x) if ($x[3] && !$x[4] && $x[1] !== $here && ($no[$x[1]] ?? -99) < $day - 3) { $target = $x[1]; break; }
    if ($target) {
        $rt = gvb_plan_route($b, $map, fn($id, $l) => $id === $target);
        if (!$rt) { $b->mem['plan_no'][$target] = $day; return false; }
        $o = yield from gvb_act_walk($b, $rt, ['gather' => 0]);
        return $o !== 'refused';
    }
    if (!in_array($hereR, $areas, true) && empty($b->mem['ruin_area'])) {
        $rt = gvb_plan_route($b, $map, fn($id, $l) => in_array((int)($l['r'] ?? 0), $areas, true));
        if ($rt) { $o = yield from gvb_act_walk($b, $rt, ['gather' => 0]); return $o !== 'refused'; }
    }
    return false;
}

/** A turn of the Seal plan. Returns true when it did something (or the clock moved). */
function gvb_plan_turn(GvbBot $b, GvbMap $map): Generator
{
    $pct = GVB_PLAN_ROLES[$b->role] ?? 0;
    if (!$pct || $b->onRoad() || $b->level() < GVB_PLAN_LEVEL) return false;
    $p = yield from gvb_plan_read($b);
    if (!$p) return false;
    $rid = 0; foreach (GVB_PLAN_AREAS as $a) if (empty($p['areas'][$a]['seal'])) { $rid = $a; break; }
    $b->mem['area'] = $rid ?: ($b->role === 'mender' ? (int)($b->mem['ruin_area'] ?? 0) : 0);
    if (!$rid) {
        $b->rec?->first($b, 'seals_for_tier3', 'day ' . $b->dayIndex());
        if ($b->role !== 'mender' || $b->rnd(100) >= $pct) return false;
        return yield from gvb_plan_ruin($b, $map, $p);
    }
    if ($b->rnd(100) >= $pct) return false;
    $A = $p['areas'][$rid];
    if (!$A['mine']) foreach ($p['areas'] as $a => $o) if ($a !== $rid && $o['mine']) { $A['mine'] = $o['mine']; $A['mine_other'] = 1; }   // a stop it still holds in the other area: finish its lamp and hand it back first
    $here = (int)($b->st['location_id'] ?? 0); $day = $b->dayIndex(); $home = (int)($b->st['home_village_id'] ?? 0);
    $t0 = $b->tick(); $inv = $p['inv'];
    $b->mem['plan_seeds'] = $A['seeds'];
    foreach ($map->locs as $id => $l) if (($l['r'] ?? 0) === $rid && !in_array($id, $A['unknown'], true)) $b->mem['known'][$id] = 1;   // places of the area the game already shows on this gnome's map: their side paths are open
    foreach ($p['known_home'] ?? [] as $id) $b->mem['known'][$id] = 1;
    foreach (GVB_PLAN_AREAS as $a) foreach ($map->locs as $id => $l) if (($l['r'] ?? 0) === $a && !in_array($id, $p['areas'][$a]['unknown'] ?? [], true)) $b->mem['known'][$id] = 1;
    // the area's lamps: how many road villages must be lit, how many are, which one is mine
    $road = array_values(array_filter($A['stops'], fn($s) => $s[1]));
    $litNeed = max(1, (int)round(0.6 * count($road))); $lit = count(array_filter($road, fn($s) => $s[2] >= 1));
    $extraLit = max(0, $litNeed - $lit);
    $moreLater = 0; foreach (GVB_PLAN_AREAS as $a) if ($a !== $rid && empty($p['areas'][$a]['seal'])) { $r2 = array_filter($p['areas'][$a]['stops'], fn($s) => $s[1]); $moreLater += max(0, (int)round(0.6 * count($r2)) - count(array_filter($r2, fn($s) => $s[2] >= 1))); }
    $short = gvb_plan_short($p, $A, $extraLit);

    if (getenv('GVB_TEST_GOAL') === 'delve' && $b->energy() >= 3) {   // test switch only (never set in a real run): straight to the area's delve and lair, to force the day-45 situation
        foreach (['delve', 'lair'] as $k) foreach ($A[$k] as $id) {
            if (($b->mem['plan_no'][$id] ?? -99) >= $day) continue;
            if ($id === $here) { $b->mem['plan_no'][$id] = $day; yield from gvb_a_place($b, [$k]); return true; }
            $rt = gvb_plan_route($b, $map, fn($x, $l) => $x === $id);
            if ($rt) { $o = yield from gvb_act_walk($b, $rt, []); if ($o !== 'refused') return true; }
        }
    }
    // 1. Wren's chapters: a step with a button here (deliver, escort); a stage whose things are all in the satchel (handed in from anywhere)
    foreach ($p['btn'] as [$tid, $ch, $kind]) {
        if (($b->mem['btn_no'][$tid] ?? -9) === $day) continue;
        $r = yield from $b->post('journey.php', ['do' => 'step', 't' => (string)$tid, 'ch' => (string)$ch], 'journey:step_' . $kind);
        $b->mem['plan_dirty'] = 1;
        if ($r['ok']) { $b->rec?->first($b, 'journey_step_' . $kind); return true; }
        $b->mem['btn_no'] = [$tid => $day];
    }
    foreach ($A['stages'] as [$ch, $needs, $ready]) {
        if (!$ready || ($b->mem['stage_no'][$ch] ?? -9) === $day) continue;
        $r = yield from $b->post('journey.php', ['do' => 'hand_in', 'ch' => (string)$ch], 'journey:hand_in');
        $b->mem['plan_dirty'] = 1;
        if ($r['ok']) { $b->rec?->first($b, 'journey_stage', 'chapter ' . $ch); $b->rec?->first($b, 'journey_stage_area' . $rid, 'chapter ' . $ch); return true; }
        $b->mem['stage_no'] = [$ch => $day];
    }
    // the chapter rows start when Wren's page is opened after reaching the area
    if ($A['visited'] && ($b->mem['jview'] ?? -9) < $day - 2) {
        $b->mem['jview'] = $day;
        foreach ($A['chap'] as [$ch, $row, $done]) if (!$done) yield from $b->get('book.php?ch=Journey&j=' . $ch);
        $b->mem['plan_dirty'] = 1; return true;
    }
    // 2. tools
    $wantTools = [];
    foreach ($short as $slug => $n) { $tool = GVB_RAW[$slug][0] ?? ''; if (($tool === 'axe' || $tool === 'pick') && empty($p['tools'][$tool])) $wantTools[$tool] = $tool; }
    if ($wantTools && (yield from gvb_plan_tools($b, array_values($wantTools)))) return true;
    // 3. my stop: hand in what it needs; once its lamp is lit, hand it back to the road when more lamps are wanted (its tier stays, and I stay its founder)
    if ($A['mine'] && $A['mine'][0] === $here) {
        if ($A['mine'][1] >= 2 && ($extraLit > 0 || $moreLater > 0 || !empty($A['mine_other']))) {
            $r = yield from $b->post('town.php', ['do' => 'local', 'kind' => '_release'], 'stop:adopt_release');
            $b->mem['plan_dirty'] = 1;
            if ($r['ok']) { $b->rec?->first($b, 'stop_handed_back', (string)($b->st['loc_name'] ?? '')); return true; }
        }
        foreach ($A['mine'][2] as [$k, $q]) {
            $have = $k === 'coins' ? max(0, $b->coins() - 100) : (int)($inv[$k] ?? 0);
            if ($k === 'meal') $have = (int)($p['meals'] ?? 0);
            if ($have < 1 || ($b->mem['give_no'] ?? '') === $here . ':' . $k . ':' . $day) continue;
            $r = yield from $b->post('town.php', ['do' => 'local', 'kind' => '_give', 'need' => $k, 'qty' => (string)min($q, $have)], 'stop:adopt_give');
            $b->mem['plan_dirty'] = 1;
            if ($r['ok']) { if (str_contains((string)$r['msg'], 'now has')) { $b->rec?->first($b, 'stop_tier_' . $A['mine'][1], ($b->st['loc_name'] ?? '') . ' (area ' . $rid . ')'); $b->rec?->count($b, 'lit'); } return true; }
            $b->mem['give_no'] = $here . ':' . $k . ':' . $day;
        }
    }
    // 4. make planks, stone and rope from what was gathered
    if (yield from gvb_plan_craft($b, $short, $inv)) return true;
    // meals a stage of Wren's or the stop asks for: cook (any dish the kitchen can make), at most twice a day
    $mealNeed = 0;
    foreach ($A['stages'] as [$ch, $needs, $ready]) foreach ($needs as [$ty, $slug, $q]) if ($ty === 'meal') $mealNeed += $q;
    foreach ($A['mine'][2] ?? [] as [$k, $q]) if ($k === 'meal') $mealNeed += $q;
    $b->mem['plan_meals'] = $mealNeed > 0 ? array_fill_keys($p['meal_ids'] ?? [], 1) : [];   // the meals in the satchel are kept while a stage asks for one
    if ($mealNeed > (int)($p['meals'] ?? 0) && ($b->mem['pcook'][0] ?? -1) !== $day * 10 + 2 && (empty($b->mem['want_kitchen']) || isset($b->mem['gb']['bld']['kitchen']))) {
        $n = (($b->mem['pcook'][0] ?? -1) === $day * 10 + 1) ? 2 : 1; $b->mem['pcook'] = [$day * 10 + $n];
        $did = yield from gvb_plan_cook($b, $mealNeed - (int)($p['meals'] ?? 0));
        $b->mem['plan_dirty'] = 1;
        if ($did) { $b->rec?->count($b, 'pcook'); return true; }
    }
    // 5. adopt the road village the bot stands in (it needs the stop's stamp and a free slot)
    $hereStop = null; foreach ($road as $s) if ($s[0] === $here) $hereStop = $s;
    $free = ($p['slots'][0] ?? 1) > ($p['slots'][1] ?? 0);
    if ($hereStop && $free && $extraLit > 0 && !$A['mine'] && $hereStop[2] < 1 && !$hereStop[6] && $hereStop[7] && $b->coins() >= 600 && ($b->mem['adopt_no'][$here] ?? -9) < $day - 2) {
        $r = yield from $b->post('town.php', ['do' => 'local', 'kind' => '_adopt'], 'stop:adopt');
        $b->mem['plan_dirty'] = 1;
        if ($r['ok']) { $b->rec?->first($b, 'stop_adopted', ($b->st['loc_name'] ?? '') . ' (area ' . $rid . ')'); return true; }
        $b->mem['adopt_no'][$here] = $day;
    }
    // 6. become a Regular here (three things done at the stop)
    if ($hereStop && $hereStop[3] < 3 && $b->energy() >= 1 && ($b->mem['reg_no'][$here] ?? -9) !== $day) {
        $did = yield from gvb_a_stop($b, false, 3);
        $b->mem['plan_dirty'] = 1; $b->mem['reg_no'] = [$here => $day];
        if ($did || $b->tick() !== $t0) return true;
    }
    if ($b->energy() < 3) return false;
    $hurt = ($b->st['hp_max'] ?? 0) > 0 && (int)$b->st['hp'] * 2 < (int)$b->st['hp_max'];
    if ($hurt) return false;
    // 7. gather what the plan is short of: here when the land is right, else walk to the nearest such place
    if (yield from gvb_plan_gather($b, $map, $p, $short, $t0)) return true;
    // 8. walk to where the plan has something to do
    $target = 0; $why = '';
    $ready = $A['mine'] && !array_filter($A['mine'][2], fn($x) => $x[0] !== 'coins' && $x[0] !== 'meal' && (int)($inv[$x[0]] ?? 0) < $x[1]);
    $no = $b->mem['plan_no'] ?? [];
    $ok = fn(int $id) => $id !== $here && ($no[$id] ?? -99) < $day - 3;
    if ($A['mine'] && ($ready || $A['mine'][1] >= 2 && ($extraLit > 0 || !empty($A['mine_other']))) && $ok($A['mine'][0])) { $target = $A['mine'][0]; $why = 'build'; }
    if (!$target && $free && $extraLit > 0 && !$A['mine'] && $b->coins() >= 600) foreach ($road as $s) if ($s[2] < 1 && !$s[6] && $ok($s[0])) { $target = $s[0]; $why = 'adopt'; break; }
    if (!$target && !empty($b->mem['carry_to'])) {   // 3.0.05: a Cheer thing in the Satchel waits at the stop it is carried to: go there (a week at most)
        [$cn, $cd] = $b->mem['carry_to'];
        if ($cd < $day - 7) unset($b->mem['carry_to']);
        else foreach ($map->locs as $id => $l) if (($l['n'] ?? '') === $cn && $ok((int)$id)) { $target = (int)$id; $why = 'deliver'; break; }
    }
    if (!$target) foreach ($road as $s) if ($s[3] < 3 && $ok($s[0])) { $target = $s[0]; $why = 'regular'; break; }
    if (!$target) foreach (['delve', 'lair'] as $k) foreach ($A[$k] as $id) if ($id === $here) {
        if (($no[$id] ?? -99) < $day - 3) { $b->mem['plan_no'][$id] = $day; $did = yield from gvb_a_place($b, [$k]); $b->mem['plan_dirty'] = 1; if ($did || $b->tick() !== $t0) return true; }
    } elseif ($ok($id) && !$target) { $target = $id; $why = $k; }
    if (!$target) foreach ($A['unknown'] as $id) if ($ok($id)) { $target = $id; $why = 'place'; break; }
    // the garden rows: the area's crops and flowers are grown at home; a trip home every week or so while seeds wait in the satchel or beds wait for the harvest
    if ($here === $home && $home && ($b->mem['phome'] ?? -9) !== $day) { $b->mem['phome'] = $day; $did = yield from gvb_a_garden($b); if ($did) return true; }
    if ($here === $home && $home && !empty($b->mem['want_kitchen']) && ($b->mem['pkit'] ?? -9) !== $day) {   // a Kitchen for the meals a stage asks for
        $b->mem['pkit'] = $day; $gb = $b->mem['gb'] ?? [];
        if (isset($gb['bld']['kitchen'])) unset($b->mem['want_kitchen']);
        else foreach ($gb['buildable'] ?? [] as [$k, $cost]) if ($k === 'kitchen' && $cost <= $b->coins() - 30) {
            $r = yield from $b->post('garden.php', ['do' => 'build', 'building' => 'kitchen'], 'build:kitchen');
            if ($r['ok']) { $b->rec?->first($b, 'built_kitchen'); $b->mem['gb']['bld']['kitchen'] = [1, 0]; unset($b->mem['want_kitchen'], $b->mem['no_cat'], $b->mem['pcook']); return true; }
        }
    }
    if (!$target && $home && $here !== $home && (($b->mem['phome'] ?? -9) < $day - 6 && $A['seeds'] && (($A['rows']['grown'] ?? 0) < 5 || ($A['rows']['flower'] ?? 0) < 4) || !empty($b->mem['want_kitchen']) && ($b->mem['pkit'] ?? -9) < $day - 4)) { $target = $home; $why = 'garden'; }
    // the Folk rows (errands, threads, a townsfolk friend) and the seeds come from being at the area's villages and its market town: the villagers here, the square, the stop's acts
    $inArea = (int)($map->locs[$here]['r'] ?? 0) === $rid; $kind = (string)($b->st['loc_kind'] ?? '');
    if (!$target && $inArea && ($b->mem['pfolk'][0] ?? '') !== $here . ':' . $day) {
        $b->mem['pfolk'] = [$here . ':' . $day];
        if ($kind === 'village' && (($A['rows']['errands'] ?? 0) < 5 || ($A['rows']['threads'] ?? 0) < 5)) { $d1 = yield from gvb_a_folk($b); $d2 = $b->energy() >= 1 ? yield from gvb_a_stop($b, false, 2) : false; $b->mem['plan_dirty'] = 1; if ($d1 || $d2 || $b->tick() !== $t0) return true; }
        if ($kind === 'market') { $d1 = ($A['rows']['friend'] ?? 0) < 5 ? yield from gvb_a_town($b) : false; $d2 = $A['seeds'] ? yield from gvb_a_shop($b, $map, 'both') : false; if ($d1 || $d2 || $b->tick() !== $t0) return true; }
    }
    if (!$target && ($b->mem['pmkt'] ?? -9) < $day - 3 && (($A['rows']['friend'] ?? 0) < 5 || $A['seeds'])) {   // the market town every few days
        foreach ($map->locs as $id => $l) if (($l['r'] ?? 0) === $rid && ($l['k'] ?? '') === 'market') { if ($id === $here) $b->mem['pmkt'] = $day; else { $target = (int)$id; $why = 'market'; } break; }
    }
    if (!$target) return false;
    if ($why === 'market') $b->mem['pmkt'] = $day;
    $rt = gvb_plan_route($b, $map, fn($id, $l) => $id === $target);
    if (!$rt) { $b->mem['plan_no'][$target] = $day; if (count($b->mem['plan_no']) > 30) $b->mem['plan_no'] = array_slice($b->mem['plan_no'], -15, null, true); return false; }
    $b->rec?->count($b, 'pw');
    $o = yield from gvb_act_walk($b, $rt, ['gather' => 0]);
    return $o !== 'refused';
}

/** Cook a Meal or a Feast (what Wren's stages and the stops count as a meal; a snack does not count): take finished pots off the fire, open the cooking page once so the game notes the recipes this gnome can know, then cook. */
function gvb_plan_cook(GvbBot $b, int $need): Generator
{
    $did = false; $day = $b->dayIndex();
    for ($pass = 0; $pass < 2; $pass++) {
        $c = yield from $b->evalReq('gvb_eval_craftable');
        if (!is_array($c)) return false;
        if ($pass === 0 && ($c['pots'] ?? 0) > 0 && ($b->mem['pots_no'] ?? -1) !== $day) { $r = yield from $b->post('crafting.php?c=cooking', ['do' => 'collect_all'], 'cook:collect_all'); if ($r['ok']) return true; $b->mem['pots_no'] = $day; }
        $can = array_values(array_filter($c['can'] ?? [], fn($x) => $x[1] === 'cooking' && in_array($x[6] ?? '', ['meal', 'feast'], true)));
        if (!$can) { if ($pass === 0) { yield from $b->get('inventory.php?tab=craft&c=cooking'); continue; } break; }
        usort($can, fn($x, $y) => [$x[3], $x[0]] <=> [$y[3], $y[0]]);   // the dish that costs least energy
        [$rid, $cat, $rslug, $e, $fit] = $can[0];
        $r = yield from $b->post('crafting.php?c=cooking', ['recipe_id' => (string)$rid, 'qty' => (string)max(1, min($fit, $need, 3))], 'cook:make');
        if ($r['ok']) { $did = true; $b->rec?->first($b, 'plan_meal_cooked', $rslug); }
        elseif (stripos((string)$r['msg'], 'Kitchen') !== false) $b->mem['want_kitchen'] = $day;   // no Kitchen yet: the plan builds one on its next visit home
        break;
    }
    return $did;
}
/** Once a bot-day: the calling mentor (take the open chapter, hand in, finish), and Wren's letter page (it latches finished steps). Any role. */
function gvb_plan_daily(GvbBot $b): Generator
{
    $day = $b->dayIndex();
    if (($b->mem['pdaily'] ?? -1) === $day || $b->onRoad()) return false;
    $b->mem['pdaily'] = $day; $did = false;
    if (!empty($b->st['calling']) && $b->level() >= 5) {
        $r = yield from $b->get('mentor.php');
        $n = 0;   // the mentor's own forms (not through the general form picker: it never presses a button called "start")
        foreach (['finish', 'hand_in', 'start'] as $do) foreach (gvb_forms($r, 'mentor.php', ['do' => $do]) as $f) {
            if ($n++ >= 2) break 2;
            $res = yield from $b->submit($f, gvb_btns($f)[0] ?? null, 'calling:' . $do);
            if ($res['ok']) { $did = true; $b->rec?->first($b, 'calling_' . $do, (string)$b->st['calling']); $b->rec?->count($b, 'cq'); }
            break;   // one form of a kind a day (the page repeats the same button)
        }
    }
    return $did;
}
/** A village's long errand (Maplewold side quests): the card on the village's page offers "take it on", the step's button, or "finish". */
function gvb_plan_sidequest(GvbBot $b, array $forms): Generator
{
    $day = $b->dayIndex(); $here = (int)($b->st['location_id'] ?? 0);
    foreach ($forms as $f) {
        if (strtok($f['a'], '?') !== 'sidequest.php') continue;
        $do = (string)($f['f']['do'] ?? ''); $which = (string)($f['f']['which'] ?? '');
        if (($b->mem['sq_no'][$here . $do . $which] ?? -9) === $day) continue;
        $res = yield from $b->submit($f, gvb_btns($f)[0] ?? null, 'sidequest:' . $do . ($which !== '' ? '_alt' : ''));
        unset($b->mem['herec']);
        if ($res['ok']) { $b->rec?->first($b, 'village_quest_' . $do, (string)($f['f']['quest'] ?? '')); $b->rec?->count($b, 'vq'); return true; }
        $b->mem['sq_no'] = [$here . $do . $which => $day];
    }
    return false;
}

/** The Pantry path (cook, gardener, homebody, generalist): the Kitchen's Pantry asks for Petals and 4 Timber Planks. Planks are made at the Building table
 *  from logs, logs are cut with an axe, and the only axes on a shelf are in Mossbottom (Twigg's Seed Emporium), which can be used from anywhere.
 *  So: buy the hatchet, cut logs where the land has trees (the home villages are grassland: birch), make the planks; the garden turn then adds the Pantry. */
function gvb_pantry_plan(GvbBot $b, GvbMap $map): Generator
{
    if (empty($b->mem['want_slugs']['timber-plank']) || $b->onRoad()) return false;
    $day = $b->dayIndex(); $n = (($b->mem['pp'][0] ?? -1) === $day) ? (int)$b->mem['pp'][1] : 0;
    if ($n >= 4) return false;
    $b->mem['pp'] = [$day, $n + 1];
    $p = yield from $b->evalReq('gvb_eval_plan', ['areas' => []]);
    if (!is_array($p) || !isset($p['inv'])) return false;
    $short = 4 - (int)($p['inv']['timber-plank'] ?? 0);
    if ($short <= 0) return false;
    if (empty($p['tools']['axe'])) return yield from gvb_plan_tools($b, ['axe']);
    if (yield from gvb_plan_craft($b, ['timber-plank' => $short], $p['inv'])) return true;
    if ($b->energy() < 4 || gvb_plan_raw_fit($p['inv'], 'timber-plank') >= $short) return false;
    $here = (int)($b->st['location_id'] ?? 0); $lands = GVB_RAW['timber-plank'][1];
    if (in_array($map->locs[$here]['ls'] ?? '', $lands, true) && ($b->mem['pg_bad'][$here . ':axe'] ?? -99) <= $day - 3) {
        $items0 = (int)($b->st['items'] ?? 0); $t0 = $b->tick();
        $did = yield from gvb_a_wander($b, 1, max(2, min(8, $b->energy() - 3)), 'axe');
        if ((int)($b->st['items'] ?? 0) <= $items0) $b->mem['pg_bad'][$here . ':axe'] = $day;
        return $did || $b->tick() !== $t0;
    }
    $rt = gvb_plan_route($b, $map, fn($id, $l) => in_array($l['ls'] ?? '', $lands, true) && !in_array($l['k'] ?? '', ['lair', 'delve'], true) && ($b->mem['pg_bad'][$id . ':axe'] ?? -99) <= $day - 3);
    if (!$rt) return false;
    $o = yield from gvb_act_walk($b, $rt, []);
    return $o !== 'refused';
}
