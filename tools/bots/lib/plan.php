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
];
const GVB_PLAN_KEEP = ['timber-plank', 'building-stone', 'rope', 'flint', 'pine-log', 'birch-log', 'oak-log', 'driftwood', 'palm-trunk', 'cottongrass', 'cattail-root', 'coir-fibre', 'slate-shard', 'river-clay'];   // never sold by a planning bot

/** Read the plan's picture of the world (cached for a few game hours and per place). */
function gvb_plan_read(GvbBot $b, bool $force = false): Generator
{
    $here = (int)($b->st['location_id'] ?? 0); $p = $b->mem['plan'] ?? null;
    if (!$force && $p && $p['at'] === $here && $p['tick'] + 240 > $b->tick() && $p['tick'] <= $b->tick() && empty($b->mem['plan_dirty'])) return $p;
    $r = yield from $b->evalReq('gvb_eval_plan', ['areas' => GVB_PLAN_AREAS]);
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

/** A turn of the Seal plan. Returns true when it did something (or the clock moved). */
function gvb_plan_turn(GvbBot $b, GvbMap $map): Generator
{
    $pct = GVB_PLAN_ROLES[$b->role] ?? 0;
    if (!$pct || $b->onRoad() || $b->level() < GVB_PLAN_LEVEL) return false;
    $p = yield from gvb_plan_read($b);
    if (!$p) return false;
    $rid = 0; foreach (GVB_PLAN_AREAS as $a) if (empty($p['areas'][$a]['seal'])) { $rid = $a; break; }
    $b->mem['area'] = $rid;
    if (!$rid) { $b->rec?->first($b, 'seals_for_tier3', 'day ' . $b->dayIndex()); return false; }
    if ($b->rnd(100) >= $pct) return false;
    $A = $p['areas'][$rid];
    if (!$A['mine']) foreach ($p['areas'] as $a => $o) if ($a !== $rid && $o['mine']) { $A['mine'] = $o['mine']; $A['mine_other'] = 1; }   // a stop it still holds in the other area: finish its lamp and hand it back first
    $here = (int)($b->st['location_id'] ?? 0); $day = $b->dayIndex(); $home = (int)($b->st['home_village_id'] ?? 0);
    $t0 = $b->tick(); $inv = $p['inv'];
    $b->mem['plan_seeds'] = $A['seeds'];
    // the area's lamps: how many road villages must be lit, how many are, which one is mine
    $road = array_values(array_filter($A['stops'], fn($s) => $s[1]));
    $litNeed = max(1, (int)round(0.6 * count($road))); $lit = count(array_filter($road, fn($s) => $s[2] >= 1));
    $extraLit = max(0, $litNeed - $lit);
    $moreLater = 0; foreach (GVB_PLAN_AREAS as $a) if ($a !== $rid && empty($p['areas'][$a]['seal'])) { $r2 = array_filter($p['areas'][$a]['stops'], fn($s) => $s[1]); $moreLater += max(0, (int)round(0.6 * count($r2)) - count(array_filter($r2, fn($s) => $s[2] >= 1))); }
    $short = gvb_plan_short($p, $A, $extraLit);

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
        foreach ($A['mine'][2] as [$k, $q]) {
            $have = $k === 'coins' ? max(0, $b->coins() - 100) : (int)($inv[$k] ?? 0);
            if ($k === 'meal') $have = (int)($p['meals'] ?? 0);
            if ($have < 1 || ($b->mem['give_no'] ?? '') === $here . ':' . $k . ':' . $day) continue;
            $r = yield from $b->post('town.php', ['do' => 'local', 'kind' => '_give', 'need' => $k, 'qty' => (string)min($q, $have)], 'stop:adopt_give');
            $b->mem['plan_dirty'] = 1;
            if ($r['ok']) { if (str_contains((string)$r['msg'], 'now has')) { $b->rec?->first($b, 'stop_tier_' . $A['mine'][1], ($b->st['loc_name'] ?? '') . ' (area ' . $rid . ')'); $b->rec?->count($b, 'lit'); } return true; }
            $b->mem['give_no'] = $here . ':' . $k . ':' . $day;
        }
        if ($A['mine'][1] >= 2 && ($extraLit > 0 || $moreLater > 0 || !empty($A['mine_other']))) {
            $r = yield from $b->post('town.php', ['do' => 'local', 'kind' => '_release'], 'stop:adopt_release');
            $b->mem['plan_dirty'] = 1;
            if ($r['ok']) { $b->rec?->first($b, 'stop_handed_back', (string)($b->st['loc_name'] ?? '')); return true; }
        }
    }
    // 4. make planks, stone and rope from what was gathered
    if (yield from gvb_plan_craft($b, $short, $inv)) return true;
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
    $ls = (string)($map->locs[$here]['ls'] ?? '');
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
            if ((int)($b->st['items'] ?? 0) <= $items0) $b->mem['pg_bad'][$here . ':' . $tool] = $day;   // nothing came of it here
            if ($did || $b->tick() !== $t0) { $b->rec?->count($b, 'pg'); return true; }
        }
        $tools = $gather;
        $rt = gvb_plan_route($b, $map, function ($id, $l) use ($tools, $b, $day) { foreach ($tools as $tool => $lands) if (in_array($l['ls'] ?? '', $lands, true) && ($b->mem['pg_bad'][$id . ':' . $tool] ?? -99) <= $day - 3 && !in_array($l['k'] ?? '', ['lair', 'delve'], true)) return true; return false; });
        if ($rt) { $o = yield from gvb_act_walk($b, $rt, []); if ($o !== 'refused') return true; }
        else $b->mem['pg_no'] = [$day];
    }
    // 8. walk to where the plan has something to do
    $target = 0; $why = '';
    $ready = $A['mine'] && !array_filter($A['mine'][2], fn($x) => $x[0] !== 'coins' && $x[0] !== 'meal' && (int)($inv[$x[0]] ?? 0) < $x[1]);
    $no = $b->mem['plan_no'] ?? [];
    $ok = fn(int $id) => $id !== $here && ($no[$id] ?? -99) < $day - 3;
    if ($A['mine'] && ($ready || $A['mine'][1] >= 2 && ($extraLit > 0 || !empty($A['mine_other']))) && $ok($A['mine'][0])) { $target = $A['mine'][0]; $why = 'build'; }
    if (!$target && $free && $extraLit > 0 && !$A['mine'] && $b->coins() >= 600) foreach ($road as $s) if ($s[2] < 1 && !$s[6] && $ok($s[0])) { $target = $s[0]; $why = 'adopt'; break; }
    if (!$target) foreach ($road as $s) if ($s[3] < 3 && $ok($s[0])) { $target = $s[0]; $why = 'regular'; break; }
    if (!$target) foreach (['delve', 'lair'] as $k) foreach ($A[$k] as $id) if ($id === $here) {
        if (($no[$id] ?? -99) < $day - 3) { $b->mem['plan_no'][$id] = $day; $did = yield from gvb_a_place($b, [$k]); $b->mem['plan_dirty'] = 1; if ($did || $b->tick() !== $t0) return true; }
    } elseif ($ok($id) && !$target) { $target = $id; $why = $k; }
    if (!$target) foreach ($A['unknown'] as $id) if ($ok($id)) { $target = $id; $why = 'place'; break; }
    // the garden rows: the area's crops and flowers are grown at home; a trip home every week or so while seeds wait in the satchel or beds wait for the harvest
    if ($here === $home && $home && ($b->mem['phome'] ?? -9) !== $day) { $b->mem['phome'] = $day; $did = yield from gvb_a_garden($b); if ($did) return true; }
    if (!$target && $home && $here !== $home && ($b->mem['phome'] ?? -9) < $day - 6 && $A['seeds'] && (($A['rows']['grown'] ?? 0) < 5 || ($A['rows']['flower'] ?? 0) < 4)) { $target = $home; $why = 'garden'; }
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

/** Once a bot-day: the calling mentor (take the open chapter, hand in, finish), and Wren's letter page (it latches finished steps). Any role. */
function gvb_plan_daily(GvbBot $b): Generator
{
    $day = $b->dayIndex();
    if (($b->mem['pdaily'] ?? -1) === $day || $b->onRoad()) return false;
    $b->mem['pdaily'] = $day; $did = false;
    if (!empty($b->st['calling']) && $b->level() >= 5) {
        $r = yield from $b->get('mentor.php');
        $c = gvb_cands($b, $r, 'calling', ['only' => ['start', 'hand_in', 'finish'], 'only_pages' => ['mentor.php']]);
        foreach (array_slice($c, 0, 2) as [$f, $bt, $key]) {
            $do = (string)($f['f']['do'] ?? ''); if ($bt[0] === 'do') $do = $bt[1];
            $res = yield from $b->submit($f, $bt, 'calling:' . $do);
            if ($res['ok']) { $did = true; $b->rec?->first($b, 'calling_' . $do, (string)$b->st['calling']); $b->rec?->count($b, 'cq'); }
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
