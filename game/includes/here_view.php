<?php
declare(strict_types=1);
/**
 * Graphical navigation, Phase 2a/2b: the Here page (here.php). A picture of where the gnome stands: every way out is a path in the
 * picture, every villager present is a sprite, every thing to do is a hotspot. Read-only: hotspots are links, and each card holds the
 * POST form of an EXISTING action (adventure.php do=start, landmark.php, ...). No game rule is copied here.
 * Flag: setting gnav_on (admin preview works while it is off). Art is optional: no PNG = drawn backdrop, no sprite file = placeholder/emoji.
 */
require_once __DIR__ . '/hub_scene.php';
require_once __DIR__ . '/stop_mark_flags.php';   // lasting marks: the stop flags on a Do here card
require_once __DIR__ . '/adventure.php';
require_once __DIR__ . '/destination.php';
require_once __DIR__ . '/roads.php';
require_once __DIR__ . '/closed_roads.php';   // 2.9.8: closed_tag_html()
require_once __DIR__ . '/landmarks.php';
require_once __DIR__ . '/rebuild.php';
require_once __DIR__ . '/journey.php';
require_once __DIR__ . '/maps.php';
require_once __DIR__ . '/npc_life.php';
require_once __DIR__ . '/items.php';
require_once __DIR__ . '/place_ui.php';   // go_level_chip
require_once __DIR__ . '/residential.php';   // npcs_homed_at
require_once __DIR__ . '/mend_view.php';   // the card, the sheet and a mended place's picture

/**
 * Energy to step onto a path from a place. THE one place that works this out: the Here exit chips show it, and for the timer walk it is
 * what start_expedition charges today (route_energy; free with fireflies). A walking staff frees a walk only by chance (staff_free rolls
 * a die), so a PREVIEW (the default) shows the full price and never rolls; the code that really charges passes $roll = true.
 * With gnav_tiles on (tile walks, phase 2d) only the first step costs, gnav_enter_energy, and the same reductions apply.
 */
function route_enter_cost(array $u, array $route, bool $roll = false): int
{
    $road = ($route['kind'] ?? 'road') === 'road';
    if (setting('gnav_tiles') === '1') {
        if ($road && calling_perk($u, 'free_walks') > 0) return 0;
        if ((int)($u['ev_quickwalk'] ?? 0) > 0 || ($roll && staff_free((int)$u['id']))) return 0;
        return rw_on() ? game_action_energy('walk', game_here_code((int)$u['id'])) : max(0, (int)setting('gnav_enter_energy'));
    }
    $c = route_energy($u, $route);
    if ($c > 0 && ((int)($u['ev_quickwalk'] ?? 0) > 0 || ($roll && staff_free((int)$u['id'])))) return 0;
    return $c;
}

/** Which picture template family a place uses: town, village, stop, haven, wonder, delve, lair or '' (generic). */
function here_kind(array $node): string
{
    $k = loc_real_kind($node);
    if (in_array($k, ['market', 'hub'], true)) return 'town';
    if ($k === 'village') return on_road((int)$node['id']) || (setting('stop_art_states_open') === '1' && (function (): bool { require_once __DIR__ . '/stop_art.php'; return stop_art_on(); })()) ? 'stop' : 'village';   // 2.8.101 stop art states (owner's decision 2): off-road villages get the kind + landscape scenes too (gate view: no painted paths, so one path is fine)
    return in_array($k, ['haven', 'wonder', 'delve', 'lair'], true) ? $k : '';
}

/** A short name for a place the way this gnome knows it. */
function here_place_name(int $uid, array $loc): string
{
    return dest_name($uid, $loc);
}

/** The compass bearing of a place from another, from the world map positions; a stable guess when a position is missing. */
function here_route_bearing(int $fromId, int $toId): float
{
    $pos = map_positions();
    if (isset($pos[$fromId], $pos[$toId]) && ($pos[$fromId][0] !== $pos[$toId][0] || $pos[$fromId][1] !== $pos[$toId][1])) {
        return here_bearing(['x' => $pos[$fromId][0], 'y' => $pos[$fromId][1]], ['x' => $pos[$toId][0], 'y' => $pos[$toId][1]]);
    }
    return (float)(crc32($fromId . '>' . $toId) % 360);
}

/** A small POST form for an existing action. $fields: name => value. */
function here_form(string $action, array $fields, string $label, string $cls = 'btn', bool $disabled = false): string
{
    $h = '<form method="post" action="' . e(url($action)) . '">' . csrf_field();
    foreach ($fields as $k => $v) $h .= '<input type="hidden" name="' . e((string)$k) . '" value="' . e((string)$v) . '">';
    return $h . '<button class="' . e($cls) . '"' . ($disabled ? ' disabled' : '') . '>' . $label . '</button></form>';
}

/**
 * The exits: one hotspot per path out of this place, on the nearest free compass anchor of the template.
 * Same filter as the World page (visible_routes: a side path to an unknown place is hidden; no bearing leak).
 * Returns [hotspots, more] (more = routes that did not fit the anchors).
 */
function here_exits(array $u, array $node, array $L, string $back): array
{
    $nid = (int)$node['id'];
    $routes = visible_routes($u, $nid);
    $byId = [];
    $br = [];
    foreach ($routes as $r) {
        $byId[(int)$r['id']] = $r;
        $br[] = ['id' => (int)$r['id'], 'bearing' => here_route_bearing($nid, (int)$r['to']['id'])];
    }
    [$assign, $more] = here_assign_exits(here_layout_anchors($L), $br);
    // the route being followed (GPS): its first leg gets the ring
    $goalRoute = here_goal_route($u);
    $out = [];
    foreach ($assign as $rid => $anchor) {
        $pos = here_exit_pos($L, $anchor);
        if (!$pos) continue;
        $i = here_route_info($u, $byId[$rid], $goalRoute, $back);
        $out[] = ['id' => 'e' . $rid, 'x' => $pos['x'], 'y' => $pos['y'], 'label' => $i['label'], 'chip' => $i['chip'], 'cls' => $i['cls'], 'emoji' => $i['emoji'],
                  'href' => url($back . '?o=e' . $rid), 'card' => $i['card']];
    }
    // routes that did not fit the template's anchors: one link to the World page, which lists every way
    $moreHot = $more ? ['href' => url('world.php'), 'label' => '+' . count($more) . ' more ways (World page)'] : [];
    return [$out, $moreHot];
}

/**
 * Everything the picture shows for ONE route out of a place: the destination's name, the label, the cost chip, the lock / ruin / shift state and
 * the card body with the "Set off" form. Used by the exit hotspots (here_exits) and by the compass Routes list (here_routes_card).
 * Returns ['name','label','chip','cls','emoji','card','goal','road','cost','steps'].
 */
function here_route_info(array $u, array $r, int $goalRoute, string $back): array
{
    $uid = (int)$u['id'];
    $rid = (int)$r['id'];
    $to = $r['to'];
    $name = here_place_name($uid, $to);
    $isRoad = ($r['kind'] ?? 'road') === 'road';
    $cost = route_enter_cost($u, $r);
    [$dMin, $dMax] = route_danger($u, $r);
    $shift = ts($u['community_shift_until'] ?? null) > time();
    $lvl = (int)$u['level'];
    $cls = '';
    $goal = $rid === $goalRoute;
    $label = ($goal ? 'Continue to ' : ($isRoad ? 'To ' : 'Side path: ')) . $name;
    $chip = '⚡' . $cost . ' · ' . (int)$r['steps'] . ' steps · Lv ' . $dMin . ($dMax > $dMin ? '-' . $dMax : '');
    $lock = ($to['slug'] ?? '') !== '' ? journey_lock($uid, 'place', (string)$to['slug']) : null;
    $lm = in_array($to['kind'], ['wonder', 'lair', 'haven', 'delve'], true) ? landmark_at((int)$to['id']) : null;
    $ruin = $lm && landmark_in_ruins($lm, $uid);
    $gate = (string)($r['gate'] ?? '');   // 2.9.7: a closed door (visible_routes' refusal words); 2.9.9: whatever seals_open says (road_closed() decides)
    $closed = $r['closed'] ?? null;   // 2.9.8: any closed road (a door, a Seal crossing, a tunnel or a pass without the tool): greyed, "Closed" and why
    $slim = rw_on() && $back === '';   // the Routes list of the rework: its row has the name and the numbers already
    $body = $slim ? '' : '<p><b>' . e($name) . '</b> · ' . ($isRoad ? '🛣️ Trail' : '🌿 side path') . '</p><p class="muted">' . e($chip) . ' ' . go_level_chip($lvl, $dMin, $dMax) . '</p>';
    if ($lock) {
        $cls = 'locked';
        $body .= journey_lock_note($lock, $name);
    } elseif ($shift) {
        $body .= '<p class="box notice">🧑‍🌾 You’re on a tending shift at the community garden. Finish it before you set off.</p>';
    } else {
        // 2.9.89 (g3#21): a destination in ruins can be walked to (start_expedition allows it: the repair is taken on there), so Set off stays
        // enabled with the Ruined pill; only a truly closed road greys it
        $cls = trim(($goal ? 'goal' : '') . ($closed ? ' closed' : '') . ($ruin ? ' ruin' : ''));
        if ($goal && !$slim) $body .= '<p>🧭 This is the next leg of your route.</p>';
        if ($ruin && !$slim) $body .= '<p class="ruinline">' . ruined_pill_html() . ' ' . e($name) . ' is in ruins: walk there to take on the repair.</p>';
        if ($closed) $body .= $slim ? $closed['html'] : '<div class="box notice gatenote closednote">' . closed_tag_html($closed) . $closed['html'] . '</div>';   // still tappable: Set off says the same words
        if (!$slim || !$closed) $body .= here_form('adventure.php', ['do' => 'start', 'route_id' => $rid], ($closed ? 'Closed · ' : '') . '▶ Set off' . ($cost ? ' · ⚡' . $cost : ' · free'), $closed ? 'btn isclosed' : 'btn');
    }
    $fx = mark_flag_fx($uid, 'route', ['u' => $u, 'r' => $r, 'from' => (int)$r['a_id'] === (int)$to['id'] ? (int)$r['b_id'] : (int)$r['a_id'], 'surface' => 'here', 'cost' => $cost]);   // lasting marks s6b: the route-menu flags
    if ($fx['tag']) $body .= '<p class="muted mkf-route">' . implode(' · ', $fx['tag']) . '</p>';
    if ($closed) { $chip = 'Closed · ' . $closed['short']; $label = 'Closed: ' . $label; }   // the picture's exit and its chip (the card above keeps the cost line)
    return ['gate' => $gate, 'closed' => $closed, 'rid' => $rid, 'to_id' => (int)$to['id'], 'name' => $name, 'label' => $label, 'chip' => $chip, 'cls' => $cls, 'emoji' => $isRoad ? '🛣️' : '🌿', 'card' => $body, 'goal' => $goal, 'road' => $isRoad, 'cost' => $cost, 'steps' => (int)$r['steps'],
            'locked' => $lock !== null || $shift, 'ruin' => $ruin, 'danger' => ' ' . go_level_chip($lvl, $dMin, $dMax)];
}

/** The id of the route the GPS is following (its first leg), or 0. */
function here_goal_route(array $u): int
{
    if ($ds = dest_status($u)) {
        $plan = dest_plan($u, (int)$ds[0]['id']);
        return (int)($plan['path'][0]['id'] ?? 0);
    }
    return 0;
}

/**
 * A small graphical map for the Routes card: the region's own picture, cropped to where you stand and the places the ways out lead to, with the
 * roads between them and a tappable pin per route (hubscene.js opens that route's row; the pin and the row stay in step). Places you have not
 * visited are "?". Returns '' when the region has no layout or none of the destinations has a slot there (then the rows are all there is).
 */
function here_routes_map(array $u, array $node, array $infos): string
{
    require_once __DIR__ . '/region_layout.php';
    require_once __DIR__ . '/scene.php';
    $rid = (int)q_val('SELECT region_id FROM locations WHERE id = ?', [(int)$node['id']]);
    $code = (string)q_val('SELECT code FROM regions WHERE id = ?', [$rid]);
    if ($code === '' || !isset(REGION_MAP[$code])) return '';
    $L = region_layout($code);
    if (!$L || empty($L['slots'][(int)$node['id']])) return '';
    $S = $L['slots'];
    $here = $S[(int)$node['id']];
    $pins = [];
    foreach ($infos as $i) if (isset($S[$i['to_id']])) $pins[] = ['i' => $i, 's' => $S[$i['to_id']]];
    if (!$pins) return '';
    $x0 = $x1 = (float)$here['x']; $y0 = $y1 = (float)$here['y'];
    foreach ($pins as $p) { $x0 = min($x0, (float)$p['s']['x']); $x1 = max($x1, (float)$p['s']['x']); $y0 = min($y0, (float)$p['s']['y']); $y1 = max($y1, (float)$p['s']['y']); }
    $W = (int)$L['w']; $H = (int)$L['h'];
    $w = max(150.0, ($x1 - $x0) + 90); $h = max($w * 9 / 16, ($y1 - $y0) + 70); $w = max($w, $h * 16 / 9);   // 16:9, room for the labels
    $cx = ($x0 + $x1) / 2; $cy = ($y0 + $y1) / 2;
    $vx = max(0.0, min($W - $w, $cx - $w / 2)); $vy = max(0.0, min($H - $h, $cy - $h / 2));
    if ($w > $W) { $w = (float)$W; $vx = 0.0; } if ($h > $H) { $h = (float)$H; $vy = 0.0; }
    require_once __DIR__ . '/map_v2.php';
    $art = map_art_path($code);   // 2.8.93: the lit floor picture when this region is on Map v2 (region_layout follows the same gate)
    $svg = '<svg class="rmap" viewBox="' . round($vx) . ' ' . round($vy) . ' ' . round($w) . ' ' . round($h) . '" role="group" aria-label="Map of the ways out of ' . e((string)$node['name']) . '">';
    $svg .= $art !== '' ? '<image class="mapart" href="' . e(url($art)) . '" x="0" y="0" width="' . $W . '" height="' . $H . '" preserveAspectRatio="none" image-rendering="pixelated"/>' : '<rect x="0" y="0" width="' . $W . '" height="' . $H . '" fill="#cfe6e0"/>';
    foreach ($L['roads'] as $rd) {   // the roads in view
        $list = $rd['nodes'];
        for ($k = 1; $k < count($list); $k++) {
            $a = $S[$list[$k - 1]] ?? null; $b = $S[$list[$k]] ?? null;
            if (!$a || !$b) continue;
            $d = 'M' . (int)$a['x'] . ' ' . (int)$a['y'] . ' L' . (int)$b['x'] . ' ' . (int)$b['y'];
            $svg .= '<path d="' . $d . '" stroke="#2a1a10" stroke-width="7" stroke-linecap="round" fill="none"/><path d="' . $d . '" stroke="#f3e6cf" stroke-width="3" stroke-dasharray="6 5" stroke-linecap="round" fill="none"/>';
        }
    }
    $r = max(8.0, $w / 17);   // a pin is about 38 px wide on a phone
    $pin = function (float $x, float $y, string $inner, string $cls) use ($r): string {
        return '<circle class="rp ' . $cls . '" cx="' . round($x) . '" cy="' . round($y) . '" r="' . round($r) . '"/><text class="rg" x="' . round($x) . '" y="' . round($y + $r * 0.38) . '" text-anchor="middle" font-size="' . round($r * 1.15) . '">' . $inner . '</text>';
    };
    // 2.9.10 route review: the labels piled on each other, on other pins and off the edge. Now every pin is drawn first, then each label (a long
    // name shortened, the full one stays in the pin's aria-label) goes below, above, right or left of its pin, wherever it covers no pin, no label
    // and stays inside the view; the gate goes first, on a free corner of its pin. "You are here" is the hat's own title (the hat says it).
    $fs = $r * 0.75;
    $boxes = [[(float)$here['x'] - $r, (float)$here['y'] - $r, (float)$here['x'] + $r, (float)$here['y'] + $r]];   // what is already on the map
    foreach ($pins as $p) $boxes[] = [(float)$p['s']['x'] - $r, (float)$p['s']['y'] - $r, (float)$p['s']['x'] + $r, (float)$p['s']['y'] + $r];
    $hit = function (array $b) use (&$boxes): float {
        $a = 0.0;
        foreach ($boxes as $o) $a += max(0.0, min($b[2], $o[2]) - max($b[0], $o[0])) * max(0.0, min($b[3], $o[3]) - max($b[1], $o[1]));
        return $a;
    };
    $place = function (float $x, float $y, string $name) use ($r, $fs, $vx, $vy, $w, $h, $hit, &$boxes): string {
        if (mb_strlen($name) > 16) $name = rtrim(mb_substr($name, 0, 15)) . '…';
        $tw = mb_strlen($name) * $fs * 0.62 + $fs * 0.4; $th = $fs * 1.15;
        $best = null;
        foreach ([[0, $r * 1.15, 'middle'], [0, -$r * 1.15 - $th, 'middle'], [$r * 1.15, -$th / 2, 'start'], [-$r * 1.15, -$th / 2, 'end']] as $k => [$dx, $dy, $anc]) {
            $l = $anc === 'middle' ? $x - $tw / 2 : ($anc === 'start' ? $x + $dx : $x + $dx - $tw);
            $l = max($vx + 2, min($vx + $w - 2 - $tw, $l));   // inside the view
            $t = max($vy + 1, min($vy + $h - 1 - $th, $y + $dy));
            $b = [$l, $t, $l + $tw, $t + $th];
            $cost = $hit($b) + ($k * 0.01);
            if ($best === null || $cost < $best[0]) $best = [$cost, $b];
            if ($cost < 1) break;
        }
        $b = $best[1];
        $boxes[] = $b;
        return '<text class="rn" x="' . round(($b[0] + $b[2]) / 2) . '" y="' . round($b[3] - $th * 0.22) . '" text-anchor="middle" font-size="' . round($fs) . '">' . e($name) . '</text>';
    };
    $labels = '';
    foreach ($pins as $k => $p) {
        $unk = $p['i']['name'] === '???' || $p['i']['name'] === '';
        $svg .= '<a class="rmpin' . ($k === 0 ? ' sel' : '') . '" href="' . e(url('here.php?o=routes#hroute-' . (int)$p['i']['rid'])) . '" data-route="' . (int)$p['i']['rid'] . '" aria-label="' . e($unk ? 'An unvisited place' : $p['i']['name']) . '">'
            . $pin((float)$p['s']['x'], (float)$p['s']['y'], $unk ? '?' : e($p['i']['emoji'] ?? '📍'), $unk ? 'q' : '') . '</a>';
    }
    $svg .= '<g class="rmyou"><title>You are here</title>' . $pin((float)$here['x'], (float)$here['y'], '🎩', 'you') . '</g>';
    require_once __DIR__ . '/map_gates.php';
    $gates = '';
    foreach ($pins as $p) if (!empty($p['i']['closed'])) {   // 2.9.7: a closed Seal door on this way out (2.9.8: any closed road, a tool badge on a tunnel or a pass)
        $px = (float)$p['s']['x']; $py = (float)$p['s']['y']; $g = $r * 0.65; $best = null;
        foreach ([[1, -1], [-1, -1], [1, 1], [-1, 1]] as [$sx, $sy]) {
            $gx = max($vx + $g, min($vx + $w - $g, $px + $sx * $r * 1.05)); $gy = max($vy + $g, min($vy + $h - $g, $py + $sy * $r * 0.95));
            $c = $hit([$gx - $g, $gy - $g, $gx + $g, $gy + $g]) - ($r * $r);   // its own pin is always under a corner
            if ($best === null || $c < $best[0]) $best = [$c, $gx, $gy];
        }
        $boxes[] = [$best[1] - $g, $best[2] - $g, $best[1] + $g, $best[2] + $g];
        $gates .= map_gate_svg($best[1], $best[2], $p['i']['closed'], $r * 1.3, 0, 0, 'h' . (int)$p['i']['rid'], $r * 1.1);
    }
    foreach ($pins as $p) if (!($p['i']['name'] === '???' || $p['i']['name'] === '')) $labels .= $place((float)$p['s']['x'], (float)$p['s']['y'], (string)$p['i']['name']);
    $svg .= '<g class="rmlabels">' . $labels . '</g>' . $gates . '</svg>';
    return '<div class="rmapbox">' . $svg . '</div>';
}

/**
 * The compass card of a picture with no exits drawn on it (gate view): EVERY route out of this place, nearest first (the GPS leg on top), each
 * named by its destination with its cost, and a one-tap "Set off" form (a locked or ruined destination says why instead). Same data and same
 * forms as the exit hotspots, so the cost and the rules cannot differ between the two.
 */
function here_routes_card(array $u, array $node, string $back): string
{
    $nid = (int)$node['id'];
    $routes = visible_routes($u, $nid);
    if (!$routes) return '<p class="muted">No ways out of here yet.</p>';
    $goalRoute = here_goal_route($u);
    $rows = [];
    foreach ($routes as $r) {
        $i = here_route_info($u, $r, $goalRoute, rw_on() ? '' : $back);
        $rows[] = [$i['goal'] ? 0 : 1, (int)$r['steps'], $i];
    }
    usort($rows, fn($a, $b) => [$a[0], $a[1]] <=> [$b[0], $b[1]]);
    $map = here_routes_map($u, $node, array_map(fn($r) => $r[2], $rows));
    if (rw_on()) return here_routes_rows($map, array_column($rows, 2), here_routes_next($u));
    $h = $map . '<p class="muted">Tap a place on the map, or a row. One tap travels.</p><ul class="trows">';
    $first = true;
    foreach ($rows as [, , $i]) {
        $h .= '<li class="trow' . ($i['closed'] ? ' closed' : '') . '"><details id="hroute-' . (int)$i['rid'] . '" class="hroute' . ($i['cls'] !== '' ? ' ' . e($i['cls']) : '') . '"' . ($first ? ' open' : '') . '><summary><b>' . e($i['name']) . '</b> '
            . ($i['closed'] ? closed_tag_html($i['closed']) : (!empty($i['ruin']) ? ruined_pill_html() . ' ' : '') . '<span class="muted">' . e($i['chip']) . '</span>') . '</summary>' . $i['card'] . '</details></li>';   // 2.9.8: a closed way out says so in its row
        $first = false;
    }
    return $h . '</ul>';
}

/** The road out of here that leads to the next place to mend (0 = none, or the tour points at its own). */
function here_routes_next(array $u): int
{
    $here = q_one('SELECT * FROM locations WHERE id = ?', [(int)$u['location_id']]);
    if (!$here || (int)($u['tour_step'] ?? 0) || !($code = mend_code((int)$here['region_id']))) return 0;
    require_once __DIR__ . '/mend_view.php';
    $next = mend_next_place($u, $code);
    return $next ? (int)(dest_path((int)$u['id'], (int)$here['id'], (int)$next['id'])[0]['id'] ?? 0) : 0;
}

/** The Routes list of the rework: the little map, and beside it a row for each way out. The next leg, or else the first open way, has its button out. */
function here_routes_rows(string $map, array $ways, int $first = 0): string
{
    if ($first) usort($ways, fn(array $a, array $b): int => ((int)$b['rid'] === $first) <=> ((int)$a['rid'] === $first));
    $open = array_search(false, array_map(fn(array $i): bool => $i['closed'] || $i['locked'], $ways), true);
    $h = '<div class="r5ways">' . $map . '<ul class="trows">';
    foreach ($ways as $k => $i) {
        $h .= '<li class="trow' . ($i['closed'] ? ' closed' : '') . '"><details id="hroute-' . (int)$i['rid'] . '" class="hroute"' . ($k === (int)$open ? ' open' : '') . '><summary><b>' . ($i['goal'] ? '🧭 ' : '') . e($i['name'] === '???' ? 'Not been there yet' : $i['name']) . '</b><small>'
            . ($i['closed'] ? closed_tag_html($i['closed']) : e($i['steps'] . ' steps') . $i['danger'] . ($i['ruin'] ? ' · in ruins' : '')) . '</small></summary>' . $i['card'] . '</details></li>';
    }
    return $h . '</ul></div>';
}

/**
 * 2.8.99c: the calling mentors live in Mossbottom (the Mentors' Hall), so only the hub's picture has a Mentor button; a region town has none
 * (was 2.6.34-2.8.98: each region town's own mentor). Kept for any caller: the hall as ['spot' => id, 'name' => hall name] for the hub node, else null.
 */
function here_mentor_of(array $node): ?array
{
    if (($node['kind'] ?? '') !== 'hub') return null;
    require_once __DIR__ . '/calling_quests.php';
    $hall = calling_mentor_hall();
    return $hall ? ['spot' => (int)$hall['id'], 'name' => (string)$hall['name']] : null;
}

/** 2.8.99c: the Mentors' Hall card: one row per calling mentor (portrait, calling, the gnome's own marked), each to their page, and the hall page. */
function here_mentors_card(array $u): string
{
    require_once __DIR__ . '/calling_quests.php';
    require_once __DIR__ . '/friends.php';
    $hall = calling_mentor_hall();
    $h = '<p class="muted">🎓 All six calling mentors keep a corner of ' . e(CALLING_MENTOR_HALL[2]) . ', reachable from anywhere. Talk, take on a chapter, hand in and finish here.</p><ul class="trows mentorrows">';
    foreach (CALLING_MENTORS as $calling => $m) {
        $npc = calling_mentor($calling);
        if (!$npc) continue;
        $mine = ($u['calling'] ?? '') === $calling;
        $h .= '<li class="trow' . ($mine ? ' mine' : '') . '"><a class="mentorrow" href="' . e(url('mentor.php?m=' . $m[1])) . '">' . npc_portrait($npc, 'small')
            . '<span><b>' . e($m[7] . ' ' . $m[0]) . '</b><br><small class="muted">' . e((CALLINGS[$calling][0] ?? $calling) . ' mentor · ' . $m[8]) . '</small>'
            . ($mine ? ' <span class="chip good">Your mentor</span>' : '') . '</span></a></li>';
    }
    $h .= '</ul>';
    if ($hall) $h .= '<p><a class="btn alt" href="' . e(url('town.php?hub=1&spot=' . (int)$hall['id'])) . '">' . e(CALLING_MENTOR_HALL[1] . ' Open ' . CALLING_MENTOR_HALL[2]) . ' ›</a></p>';
    return $h;
}

/** A round "Mentors" button in the picture page's nav, opening the Mentors' Hall card (no-script: the hall's page). Only on Mossbottom's picture. */
function here_mentor_nav(array $node, ?array $u = null): array
{
    $m = here_mentor_of($node);
    if (!$m) return [];
    $b = ['id' => 'mentors', 'label' => 'Mentors', 'title' => CALLING_MENTOR_HALL[2], 'icon' => 'ico-scroll.png', 'href' => url('town.php?hub=1&spot=' . $m['spot'])];
    if ($u) $b['card'] = here_mentors_card($u);
    return [$b];
}

/** Town spots of the node's region, by kind (green, teahouse, board, library). */
function here_town_spots(array $node): array
{
    $out = [];
    $n = 0;
    foreach (q('SELECT * FROM town_spots WHERE region = ? AND active = 1 ORDER BY id', [(string)$node['region']])->fetchAll() as $s) {
        $out[(string)$s['kind']] ??= $s;
        if ((string)$s['kind'] === 'special') $out['special' . (++$n)] = $s;   // the region's own places, in order: layout spots 'special1', 'special2' (an 'as' of those)
    }
    return $out;
}

/** v2.5.28: a shop as a compact row (art, name, who is at the counter); the whole row links to the shop. */
function here_shop_row(array $s, array $u): string
{
    require_once __DIR__ . '/place_ui.php';
    $staff = staff_on_duty((int)$s['id']);
    $reach = shop_reachable($u, $s);
    $in = '<span class="shart">' . felt_art_img(town_shop_art((string)($s['shop_type'] ?? ''))) . '</span><b>' . e((string)$s['name']) . '</b><i>' . ($staff ? 'open' : 'closed') . '</i>';
    return $reach ? '<a class="shrow" href="' . e(url('shop.php?id=' . (int)$s['id'])) . '">' . $in . '</a>'
        : '<a class="shrow" href="' . e(url('world.php?go=' . (int)$s['loc_id'] . '#gopanel')) . '">' . $in . '</a>';
}

/** One shop's own popover: the shop itself (counter, Buy / Sell, volunteer) loads in place; assets/hubscene.js reads the page's main and posts its forms in place. */
function here_shop_card(array $s, array $u): string
{
    require_once __DIR__ . '/place_ui.php';
    $href = shop_reachable($u, $s) ? url('shop.php?id=' . (int)$s['id']) : url('world.php?go=' . (int)$s['loc_id'] . '#gopanel');
    return '<div class="vlazy shpage" data-page="' . e(url('shop.php?id=' . (int)$s['id'])) . '" data-csrf="' . e(csrf_token()) . '"><p class="muted">Loading…</p></div>'
        . '<p class="vmore"><a href="' . e($href) . '">Open full page ›</a></p>';
}

/** One shop as a front [name, icon, card, done, link]. The rework's shop is a screen of its own, so its door leads straight in. */
function here_shop_front(array $s, array $u): array
{
    return [(string)$s['name'], '🏪', rw_on() ? '' : here_shop_card($s, $u), false, url('shop.php?id=' . (int)$s['id'])];
}

/** The shop fronts of a town picture: each front is one of the town's shops by name, the last is the Mossbottom stall (the hub shops, open from anywhere).
 *  More shops than fronts: the last town front lists the rest. One front: everything in one list. Returns [[label, emoji, card html], ...] by front. */
function here_shop_fronts(array $u, array $node, int $fronts): array
{
    if ($fronts < 1) return [];
    require_once __DIR__ . '/world.php';
    require_once __DIR__ . '/wearables.php';
    $list = fn(string $region): array => array_values(array_filter(q('SELECT s.*, l.name AS loc_name, l.id AS loc_id FROM shops s JOIN locations l ON l.id = s.location_id WHERE l.region = ? AND s.open = 1 ORDER BY s.name', [$region])->fetchAll(), fn($sh) => !wear_shop_hidden($sh, $u) && !shop_gone($sh)));   // the regional outfitter shows only where the wearables are switched on
    $isHub = (string)$node['region'] === HUB_REGION;
    $town = $list((string)$node['region']);
    $hub = $isHub ? [] : $list(HUB_REGION);
    $rows = fn(array $l) => '<div class="vlazy shpage" data-list="1" data-csrf="' . e(csrf_token()) . '"><div class="shrows">' . implode('', array_map(fn($s) => here_shop_row($s, $u), $l)) . '</div></div>';
    $hubCard = fn() => '<p class="muted">Open from anywhere</p>' . $rows($hub);
    if (!$hub && !$town) return array_fill(0, $fronts, ['Shops', '🏪', '<p class="muted">No shops here yet.</p>']);
    $out = [];
    if ($fronts === 1) return [['Shops', '🏪', $rows(array_merge($town, $hub))]];
    $slots = $hub ? $fronts - 1 : $fronts;   // fronts for the town's own shops
    foreach ($town as $i => $s) {
        if ($i >= $slots) break;
        if ($i === $slots - 1 && count($town) > $slots) { $rest = array_slice($town, $i); $out[$i] = ['More shops', '🏪', $rows($rest)]; break; }
        $out[$i] = here_shop_front($s, $u);
    }
    if ($hub) $out[$fronts - 1] = ['Mossbottom Shops', '🍄', $hubCard()];
    return $out;
}

/** v2.5.40: the Homes popover: who lives here, a face each (a villager standing in the line opens their card, else their page), and the way to the street of doors. */
function here_homes_card(array $homed, int $locId): string
{
    require_once __DIR__ . '/spot_card.php';
    $h = '<p>' . count($homed) . ' ' . (count($homed) === 1 ? 'home' : 'homes') . ' here. Tap a neighbour.</p><div class="sfaces" aria-label="Who lives here">' . implode('', array_map('spot_face', $homed)) . '</div>';
    return $h . '<p class="vmore"><a href="' . e(url('residential.php?loc=' . $locId)) . '">Walk the street of doors ›</a></p>';
}

/** v2.5.35: the "Do here" fronts of a rest stop, each named for one thing to do there (Fish the pond, Light the lamps...). The stop's own pool picks them: what the
 *  weather, season or hour allows right now comes first (so they change with events), then the day's core and rotating picks. One popover per activity,
 *  its own buttons post to town.php (do=local) and come back to this picture. Returns [[label, emoji, card html], ...] by front; fewer acts than fronts leaves the rest out. */
function here_do_fronts(array $u, array $node, string $back, int $fronts, bool $skipStall = false): array
{
    if ($fronts < 1 || !stop_is_place($node)) return $fronts > 0 ? array_fill(0, $fronts, ['Do here', '🎯', '<p><a class="btn" href="' . e(url('town.php')) . '">Open this place ›</a></p>']) : [];
    require_once __DIR__ . '/local.php';
    $visit = stop_visit_key($u);
    $done = stop_done_today((int)$u['id'], (int)$node['id']);   // 2.8.64: each activity once a game day here
    $out = [];
    if (here_mend_open($u, $node)) { $out[] = ['Mend', '🔨', '', false, url('here.php?mend=1')]; $fronts--; }   // the first front is the mend sheet
    foreach (array_slice(here_services($u, $node), 0, max(0, $fronts)) as $s) { $out[] = $s; $fronts--; }
    $offer = here_do_offer($u, $node, $skipStall);   // v2.5.49: the stalls have their own front (here_stall_fronts); stop jobs: the repair job first
    foreach (array_slice($offer, 0, max(0, $fronts)) as $a) {
        if ((string)$a['kind'] === '_job') {   // stop jobs: the repair job's card (bring, work), posted in place like an activity
            $out[] = [(string)$a['name'], (string)$a['icon'], '<div class="doblock jobblock" data-slug="' . e((string)$a['slug']) . '" data-post="' . e(url('town.php')) . '">' . local_any_block($u, $node, $a['job'], $back) . '</div>', local_job_key($a['job']) === 'worked'];
            continue;
        }
        $isDone = in_array((string)$a['slug'], $done, true);
        $out[] = [(string)$a['name'], (string)$a['icon'], '<div class="doblock" data-slug="' . e((string)$a['slug']) . '" data-post="' . e(url('town.php')) . '">' . here_do_block($u, $node, $back, $a, $isDone) . '</div>', $isDone];   // 2.8.64: [3] = done today (the spot is drawn dim, chip "Done")
    }
    return $out;
}

/** The counters in a village or haven that mending opened: shops rows with loc_name and loc_id. */
function here_village_shops(array $u, array $node): array
{
    if (!mend_on() || !mend_place($node)) return [];
    require_once __DIR__ . '/wearables.php';
    return array_values(array_filter(q('SELECT s.*, l.name AS loc_name, l.id AS loc_id FROM shops s JOIN locations l ON l.id = s.location_id WHERE s.location_id = ? AND s.open = 1 ORDER BY s.id', [(int)$node['id']])->fetchAll(),
        fn(array $s): bool => place_shop_of((string)$s['slug']) !== null && !wear_shop_hidden($s, $u)));
}

/** What a Build opened here, as fronts [name, icon, card]: the shelf, the mill, the tailor, the inn's cart. */
function here_services(array $u, array $node): array
{
    if (!mend_on() || !($p = mend_place($node))) return [];
    $out = [];
    foreach ($p['kind'] === 'village' ? here_village_shops($u, $node) : [] as $s) $out[] = here_shop_front($s, $u);   // a haven's counter has its own spot
    foreach (place_travel_list($u) as $t) if ($t['by'] === 'inn') {
        $out[] = ['Cart to town', '🐎', '<p>The cart outside goes to ' . e((string)$t['loc']['name']) . ', and the driver will not hear of money.</p>' . here_form('world.php', ['do' => 'quick', 'loc' => (int)$t['loc']['id']], 'Climb on · free', 'btn')];
    }
    return $out;
}

/** The ones the picture has no door for stand first in the line under it. */
function here_service_chips(array $u, array $node, array $spots): array
{
    $out = [];
    foreach (here_services($u, $node) as $i => $s) {
        [$name, $icon, $card] = $s;
        if (!in_array($name, array_column($spots, 'label'), true)) $out[] = ['id' => 'svc' . $i, 'x' => 0, 'y' => 0, 'name' => $name, 'href' => $s[4] ?? url('here.php?o=svc' . $i), 'src' => '', 'w' => 64, 'h' => 80, 'emoji' => $icon, 'card' => $card, 'cls' => 'svc'];
    }
    return $out;
}

/** Is there a step to do at this place's mend sheet? */
function here_mend_open(array $u, array $node): bool
{
    return mend_on() && mend_place($node) !== null && mend_state((int)$u['id'], (int)$node['id'])['open'] !== [];
}

/**
 * Stop jobs (claude/plan-stop-jobs.md section 8): the things to do at a rest stop in the order the picture's "Do" fronts and the dock's strip show them.
 * Away from a job place (a market town, the hub, stop_jobs_on 0) this is the stop's offer as it is. At a job place (3.0.05): the three jobs (rows of kind
 * '_job' that carry the state in 'job'; a finished job is left out), a thing to hand over here, the special and any act a quest step asks for, then Rest and the inn.
 */
function here_do_offer(array $u, array $node, bool $skipStall = false): array
{
    require_once __DIR__ . '/local.php';
    $offer = stop_pool($node, null, (int)$u['id'])['offer'];
    if ($skipStall) $offer = array_values(array_filter($offer, fn($a) => !in_array((string)$a['kind'], ['buy', 'snack'], true)));
    $jobs = local_jobs($u, $node);
    if (mend_stop($node)) $jobs = array_values(array_filter($jobs, fn(array $js): bool => isset($js['svc']) && $js['svc'] !== 'deliver'));   // the mend sheet has the steps
    if (!$jobs) return $offer;
    $row = fn(array $js) => ['slug' => isset($js['svc']) ? (string)$js['job'] : '_job_' . $js['job'], 'kind' => '_job', 'name' => (string)$js['name'], 'icon' => (string)$js['icon'], 'energy' => (int)($js['energy'] ?? 0), 'job' => $js];
    $out = [];
    foreach ($jobs as $js) if (!isset($js['svc']) && !$js['done']) $out[] = $row($js);   // the three jobs (a finished one is left out)
    foreach ($jobs as $js) if (isset($js['svc']) && $js['svc'] === 'deliver') $out[] = $row($js);   // a thing carried here for a Cheer job begun elsewhere
    foreach ($offer as $a) $out[] = $a;   // the special when its time is on; a village-quest or Journey act a step asks for by name
    foreach ($jobs as $js) if (isset($js['svc']) && $js['svc'] !== 'deliver') $out[] = $row($js);   // Rest (once a game day), Sleep at the inn
    return $out;
}

/** v2.5.67: the inside of one "Do here" activity card (what it is, and its buttons or "Done"). $msg = the result of the try just made, shown at the top, so a popover that
 *  was posted in place (assets/hubscene.js, town.php card=do) tells the player what happened. */
function here_do_block(array $u, array $node, string $back, array $a, bool $isDone, string $msg = '', bool $ok = true): string
{
    $folk = stop_folk_of($node)[0] ?? null;
    $blurb = stop_say((string)$a['blurb'], $node, $folk);
    $hp = !empty($a['hap']) ? (stop_happenings()[(string)(stop_now($node)['hp'] ?? '')] ?? null) : null;   // v2.5.72: an act that goes with today's happening says so
    return here_result_html($msg, $ok)
        . ($hp ? '<p class="st-hap"><b>' . e($hp['icon'] . ' ' . $hp['name']) . '</b> · ' . e(str_replace('{place}', (string)$node['name'], $hp['headline'])) . '</p>' : '')
        . (!empty($a['now']) ? '<p><b>Right now</b> · ' . e(hollow_weather_info(stop_now($node)['we'], stop_now($node)['dp'])['label']) . '</p>' : '')
        . ($blurb !== '' ? '<p class="st-blurb">' . e($blurb) . '</p>' : '')
        . ($isDone ? '<p class="muted dodone">✔ Done today. Come back tomorrow!</p>'
            : (($mkFx = mark_flag_fx((int)$u['id'], 'stop_act', ['u' => $u, 'loc' => $node, 'a' => $a])) && $mkFx['tag'] ? '<p class="help mkf-tags">' . implode(' ', $mkFx['tag']) . '</p>' : '') . implode('', $mkFx['line'] ?? [])   // lasting marks: the act flags
            . '<div class="doacts">' . str_replace('<input type="hidden" name="do" value="local">', '<input type="hidden" name="back" value="' . e($back) . '"><input type="hidden" name="do" value="local">', local_act_buttons($u, $node, $a, false)) . '</div>');
}

/** The result line of an action done in a popover. */
function here_result_html(string $msg, bool $ok): string
{
    return $msg === '' ? '' : '<p class="vmsg ' . ($ok ? 'ok' : 'err') . ' doresult" role="status">' . e($msg) . '</p>';
}

/** The inside of one stall row (its name and Buy button or "Done"), with the result of the try just made on top. */
function here_stall_row_html(array $u, array $node, string $back, array $a, bool $isDone, string $msg = '', bool $ok = true): string
{
    require_once __DIR__ . '/items_ever.php';
    $leaf = '';
    if (known_stalls_on((int)$u['id'])) {   // 2.9.89 Known at the Stalls: the leaf when what this stall sells was never owned (no query without the perk)
        $iid = (string)$a['kind'] === 'snack' ? (int)(stop_snack($node)[0]['id'] ?? 0) : item_id_by_slug(explode(':', (string)$a['spec'])[0]);
        $leaf = known_stalls_row_leaf((int)$u['id'], (int)$iid);
    }
    return '<p><b>' . e((string)$a['icon']) . ' ' . e((string)$a['name']) . '</b>' . $leaf . '</p>' . here_result_html($msg, $ok)
        . ($isDone ? '<p class="muted dodone">✔ Done today. Come back tomorrow!</p>'
            : '<div class="doacts">' . str_replace('<input type="hidden" name="do" value="local">', '<input type="hidden" name="back" value="' . e($back) . '"><input type="hidden" name="do" value="local">', local_act_buttons($u, $node, $a, false)) . '</div>');
}

/** v2.5.67: answer an in-place post from a Do here / Stall popover (town.php, card=do): the activity's block comes back with the result at the top. Exits. */
function here_do_reply(array $u, string $slug, string $msg, bool $ok, string $back = 'here.php'): void
{
    require_once __DIR__ . '/local.php';
    $u = q_one('SELECT * FROM users WHERE id = ?', [(int)$u['id']]) ?: $u;
    $node = player_node($u);
    $jobKey = (string)($_POST['job'] ?? 'repairs');
    $jobAll = in_array($slug, ['_job_bring', '_job_work', '_job_search', '_job_deliver', '_rest', '_inn'], true) ? local_jobs($u, $node) : [];
    $job = null;
    foreach ($jobAll as $js) if ((string)$js['job'] === ($slug === '_job_deliver' ? '_deliver' : ($slug === '_rest' || $slug === '_inn' ? $slug : $jobKey)) && ($slug !== '_job_deliver' || (int)$js['src'] === (int)($_POST['src'] ?? 0))) { $job = $js; break; }
    if ($jobAll && $slug === '_job_deliver' && !$job) $job = ['svc' => 'deliver', 'job' => '_deliver', 'name' => 'Deliver', 'icon' => '📦', 'svc_key' => 'worked', 'why_not' => 'Handed over.', 'done' => true, 'src' => 0, 'line' => '', 'energy' => 0, 'stage' => 0, 'landmark' => false];   // nothing left to hand over: the card says so
    if ($job) {   // stop jobs: a step of the repair job comes back as the job's card, with the bars and the header
        header('Content-Type: application/json; charset=utf-8');
        [$hdrE, $hdrMax] = current_energy($u);
        $toasts = take_toasts();
        $fx = here_fx_reply($toasts);
        echo json_encode(['ok' => $ok, 'msg' => $msg, 'html' => local_any_block($u, $node, $job, ($_POST['back'] ?? '') === 'here.php' ? 'here.php' : '', $msg, $ok), 'toasts' => $toasts, 'perks' => stop_perk_body($u, $node),
            'bars' => stop_meters_html((int)$u['id'], (int)$node['id']), 'job' => ['state' => local_job_key($job), 'stage' => local_job_stage_text($job)],
            'sart' => (function () use ($u): string { if (setting('stop_art_states_open') !== '1') return ''; require_once __DIR__ . '/stop_art.php'; return stop_art_card_here($u); })(),
            'hdr' => ['energy' => (int)$hdrE, 'max' => (int)$hdrMax, 'title' => energy_line($u), 'next' => energy_next_text($u), 'coins' => (int)$u['coins'], 'coins_label' => money((int)$u['coins']), 'coins_text' => number_format((int)$u['coins'])]] + $fx, JSON_UNESCAPED_SLASHES);
        exit;
    }
    $a = null;
    if (stop_is_place($node)) foreach (stop_pool($node, null, (int)$u['id'])['offer'] as $x) if ((string)$x['slug'] === $slug) { $a = $x; break; }
    if (!$a && $ok && stop_is_place($node) && isset(stop_acts()[$slug])) $a = stop_acts()[$slug];   // 2.9.89: what it did moved the stop's list on (a meter it answered is met): the card still shows the result and "Done today", not an error
    header('Content-Type: application/json; charset=utf-8');
    if (!$a) { echo json_encode(['ok' => false, 'msg' => $msg !== '' ? $msg : 'That is not here any more.', 'html' => ''], JSON_UNESCAPED_SLASHES); exit; }
    $done = stop_done_today((int)$u['id'], (int)$node['id']);   // 2.8.64: each activity once a game day here
    $isDone = in_array($slug, $done, true);
    $html = in_array((string)$a['kind'], ['buy', 'snack'], true) ? here_stall_row_html($u, $node, $back, $a, $isDone, $msg, $ok) : here_do_block($u, $node, $back, $a, $isDone, $msg, $ok);
    [$hdrE, $hdrMax] = current_energy($u);   // the header pills follow the result (assets/hubscene.js)
    require_once __DIR__ . '/stops.php';
    $toasts = take_toasts();
    $fx = here_fx_reply($toasts);   // 2.9.90: the act effect (assets/actfx.js), once
    echo json_encode(['ok' => $ok, 'msg' => $msg, 'html' => $html, 'toasts' => $toasts, 'perks' => stop_perk_body($u, $node), 'sart' => (function () use ($u): string { if (setting('stop_art_states_open') !== '1') return ''; require_once __DIR__ . '/stop_art.php'; return stop_art_card_here($u); })(), 'hdr' => ['energy' => (int)$hdrE, 'max' => (int)$hdrMax, 'title' => energy_line($u), 'next' => energy_next_text($u), 'coins' => (int)$u['coins'], 'coins_label' => money((int)$u['coins']), 'coins_text' => number_format((int)$u['coins'])]] + $fx, JSON_UNESCAPED_SLASHES);
    exit;
}

/**
 * 2.9.90 rebuild the area (claude/plan-rebuild-final.md 4, 8): the fx key of an in-place JSON reply (here_do_reply, spot_card_reply): ['fx' => payload]
 * or [] (act_fx_on 0, Lasting marks off, includes/act_fx.php missing, nothing done). The toasts lose an fx a flash of this request put on them.
 * @param list<array> $toasts take_toasts()
 */
function here_fx_reply(array &$toasts): array
{
    if (!function_exists('rb_fx_ready') || !rb_fx_ready() || !function_exists('act_fx_reply')) {
        foreach ($toasts as &$t) unset($t['fx']);
        unset($t);
        return [];
    }
    $fx = act_fx_reply($toasts);
    return $fx ? ['fx' => $fx] : [];
}

/**
 * 2.9.90: why a stop act cannot start now because it would run past the stop's closing time (plan section 3): "Too late today (needs 45 min before
 * 22:00)." The minutes are the act's own (stop_time_key, gclock_stop_key of game_clock.php when that is there). '' = it can start (or the stop is
 * shut anyway: the card says so), the game clock is off, or the act takes no time.
 */
function here_too_late(array $u, array $node, array $a): string
{
    if (!function_exists('gclock_on') || !gclock_on() || !function_exists('stop_time_key')) return '';
    $min = gclock_time_cost(stop_time_key($a));
    if ($min <= 0) return '';
    $why = gclock_closed_reason($u, $node, $min);
    if ($why === null || !str_starts_with($why, 'Too late')) return '';
    $close = gclock_place_hours($node)[1];
    return 'Too late today (needs ' . $min . ' min before ' . sprintf('%02d:%02d', intdiv($close, 60) % 24, $close % 60) . ').';
}

/**
 * 2.9.90 repair crates (plan 7.1): the stop's Repairs bar is held at a gate (repair_gate_state of repair_needs.php says held): the Do here strip
 * shows a 📦 tile first, which goes to the crate row (#crate) of the stop card. False when the gates task's file is missing or its switch is off.
 */
function here_crate_held(array $u, array $node): bool
{
    if (($node['kind'] ?? '') !== 'village' || setting('stop_marks_open') !== '1' || setting('repair_items_on') !== '1' || !function_exists('rb_fn') || !rb_fn('repair_needs', 'repair_gate_state')) return false;
    if (function_exists('repair_gates_on') && !repair_gates_on()) return false;
    try { $st = (array)repair_gate_state((int)$u['id'], $node); } catch (Throwable $e) { return false; }
    return !empty($st[2]);
}

/** v2.5.49: the stall fronts of a rest stop (a layout spot that behaves as 'shops'; the market stop pictures' stall). The stop's own stalls are its buy / snack activities
 *  (the "For sale" shelf of the stop page); each is one named row with its Buy button, which posts to town.php (do=local) and comes back to this picture. A stop with no
 *  stall today returns []: here_spots then gives those spots back to "Do here". Returns [[label, emoji, card html], ...] by front. */
function here_stall_fronts(array $u, array $node, string $back, int $fronts): array
{
    if ($fronts < 1 || !stop_is_place($node)) return [];
    require_once __DIR__ . '/local.php';
    $stalls = array_values(array_filter(stop_pool($node, null, (int)$u['id'])['offer'], fn($a) => in_array((string)$a['kind'], ['buy', 'snack'], true)));
    if (!$stalls) return [];
    $done = stop_done_today((int)$u['id'], (int)$node['id']);   // 2.8.64: each activity once a game day here
    $row = function (array $a) use ($u, $node, $back, $done): string {
        return '<div class="stallrow" data-slug="' . e((string)$a['slug']) . '" data-post="' . e(url('town.php')) . '">' . here_stall_row_html($u, $node, $back, $a, in_array((string)$a['slug'], $done, true)) . '</div>';
    };
    if ($fronts === 1 || count($stalls) === 1) return [['Stall', '🛒', implode('', array_map($row, $stalls))]];
    $out = [];
    foreach ($stalls as $i => $a) {
        if ($i >= $fronts) break;
        $out[$i] = $i === $fronts - 1 && count($stalls) > $fronts ? ['More stalls', '🛒', implode('', array_map($row, array_slice($stalls, $i)))] : [(string)$a['name'], (string)$a['icon'], $row($a)];
    }
    return $out;
}

/** v2.5.49: a haven's Haven shop popover: today's pantry (three or four things, one of each a day), each with its Buy button; landmark.php (do=buy) comes back to this picture. */
function here_haven_shop_card(array $u, array $lm, string $back): string
{
    require_once __DIR__ . '/landmarks.php';
    require_once __DIR__ . '/items_ever.php';
    $uid = (int)$u['id'];
    $rows = '';
    foreach (haven_pantry($lm, $uid) as [$it, $price]) {
        $done = landmark_done_today($uid, (int)$lm['id'], 'buy' . (int)$it['id']);
        $rows .= '<li class="stallrow"><b>' . e((string)$it['name']) . '</b>' . known_stalls_row_leaf($uid, (int)$it['id']) . ' <span class="muted">' . money($price) . '</span> '
            . ($done ? '<span class="muted">✔ bought today</span>' : here_form('landmark.php', ['do' => 'buy', 'lm' => (int)$lm['id'], 'item_id' => (int)$it['id'], 'back' => $back], 'Buy · ' . money($price), 'btn small')) . '</li>';
    }
    return '<p class="muted">🧺 Today’s pantry. One of each a day; it changes tomorrow.</p>' . ($rows !== '' ? '<ul class="stallrows">' . $rows . '</ul>' : '<p class="muted">The shelves are bare today.</p>');
}

/** v2.5.40: the verb chip for each spot behaviour, shown next to its name in the list of places. */
const HERE_VERBS = ['shops' => 'Shop', 'green' => 'Visit', 'tea' => 'Eat', 'teahouse' => 'Eat', 'board' => 'Read', 'library' => 'Read', 'special1' => 'Visit', 'special2' => 'Visit',
    'do' => 'Do', 'people' => 'Talk', 'stop' => 'Rest', 'homes' => 'Visit', 'garden' => 'Tend', 'fire' => 'Rest', 'shop' => 'Shop', 'investigate' => 'Explore', 'mouth' => 'Enter', 'wild' => 'Explore'];

/** Things to do at this place: hotspots on the template's named spots. */
function here_spots(array $u, array $node, array $L, string $back, string $kind): array
{
    $uid = (int)$u['id'];
    $want = [];   // behaviour key => the layout spots that do it. A spot's 'k' is its own id; an optional 'as' says which behaviour it has (several fronts may share one)
    foreach ($L['spots'] ?? [] as $s) $want[(string)($s['as'] ?? $s['k'])][] = $s;
    $stall = [];
    if (in_array($kind, ['village', 'stop', ''], true) && !empty($want['shops'])) {   // v2.5.49: a stop's stall is its Shops front; with no stall today its spots go back to "Do here" (in layout order)
        $stall = here_stall_fronts($u, $node, $back, count($want['shops']));
        if (!$stall) {
            $want['do'] = [];
            foreach ($L['spots'] ?? [] as $s) if (in_array((string)($s['as'] ?? $s['k']), ['do', 'shops'], true)) $want['do'][] = $s;
            unset($want['shops']);
        }
    }
    $hot = [];
    $add = function (string $k, string|array $label, string $emoji, string $href, string $card = '', string $chip = '', string $cls = '') use (&$hot, $want, $back) {
        foreach ($want[$k] ?? [] as $n => $sp) {
            if (is_array($label)) {   // v2.5.28: one entry per front, [label, emoji, card] (the town's shops); a front with no entry is left out
                if (!isset($label[$n])) continue;
                [$lab, $emo, $crd] = $label[$n];
                $go = $label[$n][4] ?? $href;
                $doneF = !empty($label[$n][3]);   // 2.8.64: a Do front done today (each activity once a game day): dim spot, chip "Done"
            } else { $lab = $label; $emo = $emoji; $crd = $card; $doneF = false; $go = $href; }
            $verb = $doneF ? 'Done' : ($chip !== '' ? $chip : (HERE_VERBS[$k] ?? ''));   // v2.5.40: the verb chip (Shop, Talk, Rest...) in the list of places
            $id = 's-' . $k . ($n > 0 ? '-' . ($n + 1) : '');   // the id follows the behaviour (stable links), a second front with the same behaviour gets -2, -3
            $h = ['id' => $id, 'x' => (int)$sp['x'], 'y' => (int)$sp['y'], 'label' => $lab, 'emoji' => $emo, 'chip' => $verb, 'cls' => trim($cls . ($doneF ? ' dim is-done' : '')),
                  'href' => $crd !== '' ? url(here_o_href($back, $id)) : $go, 'card' => $crd];
            if (isset($sp['box'])) $h['box'] = $sp['box'];
            $hot[] = $h;
        }
    };
    if ($kind === 'town') {
        $ts = here_town_spots($node);
        foreach (['green' => '🌳', 'teahouse' => '☕', 'board' => '📋', 'library' => '📚', 'special1' => '✨', 'special2' => '✨'] as $k => $emo) {
            if (isset($ts[$k])) {
                $hq = ($node['kind'] === 'hub' ? 'hub=1&' : '');
                $add($k, (string)$ts[$k]['name'], $emo, url('town.php?' . $hq . 'spot=' . (int)$ts[$k]['id']), here_lazy_card(url('town.php?' . $hq . 'spot=' . (int)$ts[$k]['id'] . '&frag=1'), url('town.php'), 'Open full page ›', ''));
            }
        }
        $add('shops', here_shop_fronts($u, $node, count($want['shops'] ?? [])), '🏪', url('town.php?view=shops'));
        // 'homes' (Residential): shown where villagers are homed
        if (npcs_homed_at((int)$node['id'])) { $hm = npcs_homed_at((int)$node['id']); $add('homes', 'Homes', '🏠', url('residential.php?loc=' . (int)$node['id']), here_homes_card($hm, (int)$node['id'])); }
    } elseif ($kind === 'village' || $kind === 'stop' || $kind === '') {   // '' = a plain place: the generic picture
        $add('do', here_do_fronts($u, $node, $back, count($want['do'] ?? []), $stall !== []), '🎯', url('town.php'));
        if ($stall) $add('shops', $stall, '🛒', url('town.php'));
        $add('people', 'Villagers', '👥', url('town.php?t=folk'));
        foreach ($hot as &$hp) if (str_starts_with((string)$hp['id'], 's-people')) $hp['hl'] = 'street';   // v2.5.39: tapping it lights up the villagers standing under the picture
        unset($hp);
        $add('stop', here_mend_card_on($node) ? 'Sign' : 'Rest stop', '🪧', url('town.php?view=passport'), here_lazy_card(url('town.php?view=passport&frag=1'), url('town.php'), '', '') . '<p class="vmore"><a href="' . e(url('town.php?view=passport')) . '">Full passport ›</a></p>');
        if (npcs_homed_at((int)$node['id'])) { $hm = npcs_homed_at((int)$node['id']); $add('homes', 'Homes', '🏠', url('residential.php?loc=' . (int)$node['id']), here_homes_card($hm, (int)$node['id'])); }
        if ((int)($u['home_village_id'] ?? 0) === (int)$node['id']) $add('garden', 'Your garden', '🌱', url('garden.php'));
    } elseif (in_array($kind, ['haven', 'wonder', 'delve', 'lair'], true)) {
        $lm = landmark_at((int)$node['id']);
        $lock = journey_lock($uid, 'place', (string)$node['slug']);
        $ruin = $lm && landmark_in_ruins($lm, $uid);
        $lmId = $lm ? (int)$lm['id'] : 0;
        $note = $lock ? journey_lock_note($lock, (string)$node['name']) : ($ruin ? '<p class="box notice">🏚️ In ruins. Make it safe first on the <a href="' . e(url('world.php')) . '">World page</a>.</p>' : '');
        $f = ['lm' => $lmId, 'back' => $back];
        if (here_mend_open($u, $node)) {   // still broken: its door is the mend sheet
            $add($kind === 'haven' ? 'fire' : 'investigate', 'Mend', '🔨', url('here.php?mend=1'), '', 'Mend');
        } elseif ($lm && $kind === 'haven') {
            $card = $note ?: landmark_panel($u, $node, $back);   // the World page panel: rest, stay and today's pantry; its buttons come back to this page
            $add('fire', (string)$node['name'], '🔥', url('world.php'), $card, '', $lock ? 'locked' : ($ruin ? 'ruin' : ''));
            $counter = $lock || $ruin ? null : (here_village_shops($u, $node)[0] ?? null);   // its own counter, once built; the pantry stays in the panel by the fire
            if ($counter) $add('shop', 'Counter', '🏪', here_shop_front($counter, $u)[4], '');
            else $add('shop', here_mend_card_on($node) ? 'Pantry' : 'Haven shop', '🧺', url('world.php'), $lock || $ruin ? ($note ?: '') : here_haven_shop_card($u, $lm, $back));   // v2.5.49: the pantry in a popover
        } elseif ($lm && $kind === 'wonder') {
            $card = $note;
            if (!$card) $card = landmark_panel($u, $node, $back);   // the same panel as the World page (picture, intro, mood, ways in with their chances); its buttons come back to this page
            $add('investigate', (string)$node['name'], '✨', url('world.php'), $card, '', $lock ? 'locked' : ($ruin ? 'ruin' : ''));
        } elseif ($lm) {   // delve or lair: the mouth
            $card = $note ?: landmark_panel($u, $node, $back);   // the World page panel (picture, danger level, go in / face it, your past runs)
            $add('mouth', (string)$node['name'], $kind === 'delve' ? '🕳️' : '🐉', url('world.php'), $card, '', $lock ? 'locked' : ($ruin ? 'ruin' : ''));
        }
    }
    // a wild trail: wander off the Trail from any place on a road (the existing Wander: adventure.php do=explore)
    if (isset($want['wild']) && can_wander_from((int)$node['id'])) {
        $card = '<p>Leave the Trail and wander the wilds. Each step costs energy; you can come back.</p>' . here_form('adventure.php', ['do' => 'explore'], '🌿 Wander off the Trail');
        $add('wild', here_mend_card_on($node) ? 'Wander' : 'Wander off the Trail', '🌿', url('world.php'), $card);
    }
    return $hot;
}

/** Villagers standing in this place now. NPCs "at home" are not here (they are behind their door). Travellers on the Green count. */
function here_npcs(array $u, array $node, string $kind): array
{
    $out = [];
    if ($kind === 'town') {
        foreach (here_town_spots($node) as $spot) foreach (npcs_at_spot($spot) as $n) $out[(int)$n['id']] ??= $n;
    } else {
        // everywhere else: villagers whose plans for this hour (out and about, shopping) are in this region, from one query
        $h = gclock_my_hour();
        $d = gclock_my_dow();
        foreach (q("SELECT n.*, s.days, s.start_hour, s.end_hour FROM npc_schedules s JOIN npcs n ON n.id = s.npc_id JOIN locations l ON l.id = s.location_id
                    WHERE n.active = 1 AND s.spot_id IS NULL AND s.shop_id IS NULL AND s.activity NOT IN ('working', 'resting') AND l.region = ? AND n.traveller IS NULL", [(string)$node['region']])->fetchAll() as $r) {
            if (in_array($d, schedule_days((string)$r['days']), true) && in_array($h, schedule_hours((int)$r['start_hour'], (int)$r['end_hour']), true)) $out[(int)$r['id']] ??= $r;
        }
    }
    $list = array_values(array_filter($out, fn($n) => (int)($n['active'] ?? 1) === 1 && !empty($n['slug']) && !gclock_npc_away('n' . (int)$n['id'])));   // 2.6.28: villagers away today are not on the picture
    usort($list, fn($a, $b) => (int)$a['id'] <=> (int)$b['id']);   // 2.8.99c: no mentor-first slot any more (all six live in Mossbottom's hall now; put first they would fill its whole street)
    return $list;
}

/** A villager's sprite: new 2.5D art, else the toy mini, else the bust, else a circle and the species emoji. [src, w, h, emoji]. */
function here_sprite(array $npc): array
{
    static $size = [];
    $slug = scene_key((string)$npc['slug']);
    $emoji = npc_icon($npc['species'] ?? null);
    require_once __DIR__ . '/npc25.php';
    if (($st = npc25_for($npc, 'front'))) return ['src' => $st[0], 'w' => 64, 'h' => 80, 'emoji' => $emoji, 'frames' => 8, 'fw' => 64, 'fh' => 80];   // 2.7.01: the 2.5D strip (first frame is the idle)
    foreach (['assets/img/sprite/npc-' . $slug . '.png', 'assets/img/mini/mini-npc-' . $slug . '.png', 'assets/img/ph/npc-' . $slug . '.png'] as $rel) {
        if ($slug === '' || !is_file(APP_ROOT . '/' . $rel)) continue;
        if (!isset($size[$rel])) { $sz = @getimagesize(APP_ROOT . '/' . $rel); $size[$rel] = $sz ? [$sz[0], $sz[1]] : [64, 80]; }
        [$w, $h] = $size[$rel];
        $frames = ($h > 0 && $w >= 2 * $h * 0.6 && $w % 4 === 0 && abs(($w / 4) / $h - 2 / 3) < 0.1) ? 4 : 1;   // npc sprite sheets: 4 frames of 64 x 96 side by side; draw frame 1
        $fw = intdiv($w, $frames); $fh = $h; $w = $fw;
        if ($h > 96) { $w = (int)round($w * 96 / $h); $h = 96; }   // 96 px tall at most
        return ['src' => url($rel), 'w' => $w, 'h' => $h, 'emoji' => $emoji, 'frames' => $frames, 'fw' => $fw, 'fh' => $fh];
    }
    return ['src' => '', 'w' => 40, 'h' => 56, 'emoji' => $emoji];
}

/** A popover whose body loads in place: GET $get returns JSON {html}; forms inside it (data-vform) post to $post. Without JS the link is the way in. */
function here_lazy_card(string $get, string $post, string $linkLabel, string $linkHref): string
{
    return '<div class="vlazy" data-get="' . e($get) . '" data-url="' . e($post) . '" data-csrf="' . e(csrf_token()) . '"><p class="muted">Loading…</p></div>';
}

/** A villager's popover: an empty shell; assets/hubscene.js loads the villager panel (chat, gift picker, trade) into it when it opens and posts its forms in place. */
function here_npc_card(int $id): string
{
    return here_lazy_card(url('villagers.php?id=' . $id), url('villagers.php'), '', '')
        . '<p class="vmore"><a href="' . e(url('villagers.php?id=' . $id)) . '">Open villager page ›</a></p>';
}

/** Sprites for the villagers present, placed on the stand slots. Returns [sprites, overflow count]. */
function here_sprites(array $u, array $node, array $L, string $kind): array
{
    $npcs = here_npcs($u, $node, $kind);
    if ((string)$node['kind'] === 'village') {   // v2.5.36: a rest stop's own folk (the Folk tab) stand here too, each opens its panel (chat, gift, errand)
        require_once __DIR__ . '/local.php';
        foreach (stop_folk_of($node, true) as $f) $npcs[] = ['stop_folk' => 1, 'id' => (int)$f['id'], 'slug' => 'stopfolk-' . (int)$f['id'], 'name' => (string)$f['name'], 'species' => (string)$f['species']] ;
    }
    $stand = $L['stand'] ?? [];
    $palSlot = null;
    $pal = null;
    if ($stand && (setting('ppal_open') === '1' || is_admin()) && !is_guest($u)) {   // a waiting Puzzle Pal stands with the villagers; it keeps the first slot so a crowd never crowds it out
        require_once __DIR__ . '/puzzle_pals.php';
        $pal = ppal_map_spawns($u)[(int)$node['id']] ?? null;
        if ($pal) $palSlot = array_shift($stand);
    }
    [$pairs, $over] = here_place_npcs($stand, $npcs, intdiv(gclock_vnow(), 3600));
    $out = [];
    if ($pal && $palSlot) {
        $pk = $pal['pal'];
        $art = ppal_art_url($pk['key']);
        $out[] = ['id' => 'ppal', 'x' => (int)$palSlot['x'], 'y' => (int)$palSlot['y'], 'name' => $pk['name'] . ' (Puzzle Pal)', 'href' => url('puzzlepals.php'), 'mark' => '🧩',
                  'card' => ppal_here_html($u, (int)$node['id']), 'src' => $art, 'w' => 56, 'h' => 56, 'emoji' => '🧩'];
    }
    $mood = fn(array $n): array => rw_on() && rw_fn('folk_state') ? ['cls' => 'fst-' . folk_state($n, (int)$u['id'])] : [];   // grey until their place is on the mend
    foreach ($pairs as [$slot, $n]) {
        if (!empty($n['stop_folk'])) {
            $sp = ['src' => '', 'w' => 56, 'h' => 56, 'emoji' => npc_icon($n['species'])];
            require_once __DIR__ . '/npc25.php';
            if (($st25 = npc25_for($n, 'front'))) $sp = ['src' => $st25[0], 'w' => 64, 'h' => 80, 'fw' => 64, 'fh' => 80, 'frames' => 8, 'emoji' => $sp['emoji']];
            elseif (($art = stop_folk_art($n, 'sprite')) !== '') $sp = ['src' => url($art), 'w' => 64, 'h' => 96, 'fw' => 64, 'fh' => 96, 'frames' => 4, 'emoji' => $sp['emoji']];
            else {   // no v3 art for this species: the old small icon
                $sl = strtolower($n['species']);
                foreach (['mouse', 'bee', 'hedgehog', 'snail', 'frog', 'beetle', 'butterfly', 'cricket', 'ladybird'] as $k) if ($sp['src'] === '' && str_contains($sl, $k) && is_file(APP_ROOT . '/assets/img/ico/ico-' . $k . '.png')) $sp['src'] = url('assets/img/ico/ico-' . $k . '.png');
            }
            $out[] = ['id' => 'f' . (int)$n['id'], 'x' => (int)$slot['x'], 'y' => (int)$slot['y'], 'name' => $n['name'], 'href' => url('town.php?t=folk'), 'mark' => '', 'quest' => here_quest_ready($u, $node, $n),
                      'card' => here_lazy_card(url('stopfolk.php?folk=' . (int)$n['id']), url('stopfolk.php'), '', '')] + $sp + $mood($n);
            continue;
        }
        $sp = here_sprite($n);
        $out[] = ['id' => 'n' . (int)$n['id'], 'x' => (int)$slot['x'], 'y' => (int)$slot['y'], 'name' => (string)$n['name'], 'href' => url('villagers.php?id=' . (int)$n['id']),
                  'mark' => npc_birthday_today($n) ? '🎂' : '', 'quest' => here_quest_ready($u, $node, $n),
                  'card' => here_npc_card((int)$n['id'])] + $sp + $mood($n);
    }
    return [$out, $over];
}

/** A "!" over a villager's head: you can hand something in to them right now (a fetch errand or town favour whose goods you hold, or a parcel / escort you carry for them). Away villagers have none. */
function here_quest_ready(array $u, array $node, array $n): bool
{
    $uid = (int)$u['id'];
    $have = fn(int $item): int => (int)q_val('SELECT qty FROM user_items WHERE user_id = ? AND item_id = ?', [$uid, $item]);
    try {
        if (!empty($n['stop_folk'])) {
            require_once __DIR__ . '/stop_folk.php';
            if (gclock_npc_away('s' . (int)$n['id'])) return false;
            foreach (stop_errands_active($uid) as $e) if ((int)$e['target_folk_id'] === (int)$n['id'] && (int)$e['target_loc'] === (int)$node['id']) return true;   // a parcel or escort for them
            $folk = q_one('SELECT * FROM stop_folk WHERE id = ?', [(int)$n['id']]);   // 2.6.28: was read from npcs, so rest-stop folk never got a "!"
            $o = $folk ? stop_errand_offer($u, $node, $folk) : null;
            return $o && !isset($o['taken']) && ($o['kind'] ?? '') === 'fetch' && $have((int)$o['item']['id']) >= (int)$o['qty'];
        }
        require_once __DIR__ . '/town_social.php';
        $npc = q_one('SELECT * FROM npcs WHERE id = ?', [(int)$n['id']]);
        if (!$npc) return false;
        if (setting('orders_on') === '1') {   // the town Orders board replaced the weekly favours: a "!" means a real order on the board that you can fill now (the old favour crops no longer count)
            static $boards = [];
            $town = (string)($node['region'] ?? '');
            $boards[$town] ??= orders_board($town);
            foreach ($boards[$town] as $b) {
                if ((int)$b['npc']['id'] !== (int)$npc['id']) continue;
                return !order_done($uid, (int)$npc['id'], $b['o']['cycle']) && !empty(order_check($uid, $b['o'])['enough']);
            }
            return false;
        }
        $o = favour_offer($uid, $npc, (string)($node['region'] ?? ''));
        return $o && empty($o['done']) && $have((int)$o['item']['id']) >= (int)$o['qty'];
    } catch (Throwable $e) { return false; }
}

/** A no-script link that opens card $id on the picture page $back ('here.php', or 'here.php?hub=1' for the Mossbottom picture). */
function here_o_href(string $back, string $id): string
{
    return $back . (str_contains($back, '?') ? '&' : '?') . 'o=' . $id;
}

/** The hub location (Mossbottom Market, kind 'hub'), or null. */
function here_hub_node(): ?array
{
    return q_one("SELECT * FROM locations WHERE kind = 'hub' ORDER BY id LIMIT 1");
}

/**
 * 2.8.99b: Mossbottom's picture from anywhere (here.php?hub=1). Mossbottom is reachable from anywhere, so a gnome looks in on it without walking there:
 * the same town picture as standing in it (layout town-hub, art scenes/here-town-hub.png, the same fallbacks), its spots open the hub's own cards
 * (town.php?hub=1&spot=..., the hub shops); the gateway spot ('wild') leads back to the place the gnome is standing in, and the compass says so.
 */
function here_hub_view(array $u, bool $debug = false, string $open = ''): string
{
    $hub = here_hub_node();
    if (!$hub) return '<p class="muted">Mossbottom is not on the map yet.</p>';
    return here_view($u, $hub, $debug, $open, true);
}

/** The whole picture block for the page. $peek: the Mossbottom picture seen from anywhere (here_hub_view), not the place the gnome stands in. */
function here_view(array $u, array $node, bool $debug = false, string $open = '', bool $peek = false): string
{
    if (!$debug && !$peek && stop_is_place($node)) {   // v2.5.54: standing at a rest stop is a visit: the passport stamp comes with it (the old local page did this)
        require_once __DIR__ . '/stop_pass.php';
        foreach (stop_stamp((int)$u['id'], $node)[1] as $m) flash($m);
    }
    $kind = here_kind($node);
    $found = here_layout_find(here_layouts_all(), $kind, (string)($node['landscape'] ?? ''), (string)($node['slug'] ?? ''), here_layout_ctx($node, $kind));
    $back = $peek ? 'here.php?hub=1' : 'here.php';
    if (!$found) {   // no template at all: the list is the page
        return '<p class="muted">No picture for this place yet. Use the list below.</p>' . here_text_list($u, $node);
    }
    [$key, $L] = $found;
    if (!$peek && mend_on() && mend_own_pic($node) !== '') $L = mend_own_layout($node, $L);
    $gate = ($L['view'] ?? '') === 'gate';   // a gate-view picture: no exits painted on it; the compass opens the Routes list, the globe the World map
    if ($gate) { $exits = []; $more = []; } else [$exits, $more] = here_exits($u, $node, $L, $back);
    $spots = here_spots($u, $node, $L, $back, $kind);
    if ($peek) {   // the gateway leads back to where the gnome stands (the Wild Trail is for places on a road)
        $spots = array_values(array_filter($spots, fn($h) => !str_starts_with((string)$h['id'], 's-wild')));
        $home = player_node($u);
        foreach ($L['spots'] ?? [] as $sp) {
            if ((string)($sp['as'] ?? $sp['k']) !== 'wild') continue;
            $h = ['id' => 's-wild', 'x' => (int)$sp['x'], 'y' => (int)$sp['y'], 'label' => rw_on() ? 'Back' : 'Back to ' . $home['name'], 'emoji' => '↩️', 'chip' => 'Go', 'cls' => '', 'href' => url('here.php'), 'card' => ''];
            if (isset($sp['box'])) $h['box'] = $sp['box'];
            $spots[] = $h;
            break;
        }
    }
    [$sprites, $over] = here_sprites($u, $node, $L, $kind);
    if ($gate && ($gurl = (function () use ($u): string { require_once __DIR__ . '/gnome25.php'; return gnome25_url($u); })()) !== '') {   // you stand in the street line too, in your own colours (the 2.5D gnome rig)
        array_unshift($sprites, ['id' => 'you', 'x' => 0, 'y' => 0, 'name' => 'You', 'href' => url('gnome.php'), 'src' => $gurl, 'w' => 64, 'h' => 80, 'fw' => 64, 'fh' => 80, 'frames' => 8, 'emoji' => '🧙']);
    }
    if (!$peek && mend_on() && $gate) $sprites = array_merge(here_service_chips($u, $node, $spots), $sprites);
    if (!$peek && mend_on()) $sprites = mend_folk_sprites($u, $node, $sprites);   // and the one who mends the place, who came home, the door of the hovel
    $opts = ['layout' => $L, 'alt' => 'Where you are: ' . $node['name'], 'open' => $open, 'debug' => $debug, 'close_href' => url($back), 'title' => 'List view'];
    $canWander = !$peek && can_wander_from((int)$node['id']) && ts($u['community_shift_until'] ?? null) <= time();   // v2.6.72: Wander is a round button under the picture, like Fast travel and GPS
    if ($gate) {
        $opts['chrome'] = true; $opts['pills'] = true; $opts['navbar'] = true; $opts['street'] = true; $opts['legfold'] = true; $opts['twin'] = false; $GLOBALS['gnav_gate'] = true;
        $opts['nav'] = [
            'routes' => ['href' => url($back . '?o=routes'), 'title' => 'Routes', 'card' => here_routes_card($u, $node, $back)],
            'extra' => array_merge((function () use ($u, $node): array { require_once __DIR__ . '/stops.php'; $pk = stop_perk_nav($u, $node); return $pk ? [$pk] : []; })(), array_merge(here_mentor_nav($node, $u), [['id' => 'ft', 'label' => 'Fast travel', 'icon' => 'ico-boot.png', 'href' => url('world.php?tab=travel#fasttravel')], ['id' => 'gps', 'label' => rw_on() ? 'Guide line' : 'GPS', 'icon' => 'ico-map-pin.png', 'href' => url('world.php#gopanel')]], $canWander ? [['id' => 'wander', 'label' => 'Wander', 'title' => 'Wander off the path', 'icon' => 'ico-leaf.png', 'form' => 'wanderform']] : [])),
            'world' => ['href' => url(here_o_href($back, 'world')), 'title' => 'World map', 'card' => '<p class="muted">The whole world, region by region.</p><p><a class="btn" href="' . e(url('world.php?tab=map#regionmap')) . '">Open region map</a></p><p><a class="btn alt" href="' . e(url('world.php')) . '">Open the World page</a> <a class="btn alt" href="' . e(url('world.php?tab=markets')) . '">🏪 Shops</a> <a class="btn alt" href="' . e(url('villagers.php')) . '">Villagers</a></p>'],
        ];
        if ($peek) {   // Mossbottom from anywhere: no roads out of it, the compass leads back; no Wander here
            $home = player_node($u);
            $opts['nav']['routes'] = ['href' => url(here_o_href($back, 'routes')), 'title' => 'Routes', 'card' => '<p class="muted">🍄 Mossbottom is reachable from anywhere: you look in without walking.</p><p><a class="btn" href="' . e(url('here.php')) . '">↩️ Back to ' . e((string)$home['name']) . '</a></p>'];
            $opts['nav']['extra'] = array_merge(here_mentor_nav($node, $u), [['id' => 'ft', 'label' => 'Fast travel', 'icon' => 'ico-boot.png', 'href' => url('world.php?tab=travel#fasttravel')], ['id' => 'gps', 'label' => rw_on() ? 'Guide line' : 'GPS', 'icon' => 'ico-map-pin.png', 'href' => url('world.php#gopanel')]]);   // 2.8.99c: the Mentors button (all six calling mentors live here)
            $opts['close_href'] = url($back);
        }
    }
    if ($over > 0) $opts['more'] = ['label' => '+' . $over . ' more villagers', 'href' => url('villagers.php')];
    $tsCap = '';
    if ($kind === 'town' && !$peek && ($node['kind'] ?? '') === 'market' && setting('town_states_open') === '1') {   // 2.8.100 town states: the state twin of the scene (else the fixed one under a filter) and a caption
        require_once __DIR__ . '/town_states.php';
        if (town_states_on() && ($tsRid = (int)($node['region_id'] ?? 0)) > 0) {
            $tsSt = town_state((int)$u['id'], $tsRid);
            $file = here_layout_file($key);
            $twin = town_state_art($file, $tsSt);
            $opts['cls'] = 'tstate-' . $tsSt . ($tsSt !== 'fixed' && $twin === $file ? ' tstate-filter' : '');
            if ($twin !== $file) $opts['src'] = 'assets/img/scenes/' . $twin;
            $tsCap = '<div class="tstate-cap">' . town_chip_html((int)$u['id'], $tsRid) . town_wren_html((int)$u['id'], $tsRid) . '</div>';
        }
    }
    if (in_array($kind, ['stop', 'haven'], true) && !$peek && setting('stop_art_states_open') === '1') {   // 2.8.101 stop art states: the state twin of the scene (else the fixed one under a filter), the life layers and a caption
        require_once __DIR__ . '/stop_art.php';
        if (stop_art_on() && in_array((string)($node['kind'] ?? ''), ['village', 'haven'], true)) {
            $saSt = stop_art_state_here((int)$u['id'], $node);
            $saLayers = stop_art_layers((int)$u['id'], $node);
            $saFile = $kind === 'stop' ? stop_art_scene($key, $saSt) : here_layout_file($key);
            $opts['cls'] = trim(($opts['cls'] ?? '') . ' ' . stop_art_cls($saFile, $saSt) . ' ' . implode(' ', array_map(fn($l) => 'sart-l-' . $l, $saLayers)));
            if ($saFile !== here_layout_file($key)) $opts['src'] = 'assets/img/scenes/' . $saFile;
            if ($kind === 'stop' && ($saDress = stop_art_dress($L, $saLayers, (string)($node['landscape'] ?? ''))) !== []) $opts['dress'] = array_merge($opts['dress'] ?? [], $saDress);
            $tsCap .= stop_art_caption_html((int)$u['id'], $node, $saLayers);
        }
    }
    $mendP = !$peek && mend_on() ? mend_place($node) : null;
    if ($mendP) {   // the same picture as in the mend sheet
        $ms = mend_scene((int)$u['id'], $node, $mendP);
        $opts = ['src' => $ms['src'], 'cls' => $ms['cls'], 'dress' => $ms['dress']] + $opts;
    } elseif (!$peek && mend_on() && ($own = mend_own_pic($node)) !== '') $opts['src'] = $own;
    if (!$peek && setting('stop_art_states_open') === '1' && (int)($node['region_id'] ?? 0) > 0) { require_once __DIR__ . '/stop_art.php'; stop_art_wren_check((int)$u['id'], $node); }   // 2.9.89 Wren's letters: arriving in an area, the area Mending or Thriving (once each)
    if (!$peek) { require_once __DIR__ . '/destination.php'; $tsCap = here_mend_card_on($node) ? '' : dest_resume_html($u) . $tsCap; }   // 2.9.86: the 'Heading to ...' strip sits down with the villagers (it was a big box above the picture); the mend card has "On to ..." instead
    if ($tsCap !== '') $opts['side'] = $tsCap;
    $mkCss = '';
    if (!$peek && mark_hooks_on() && stop_is_place($node)) {   // A6 looks (lasting marks): still mere, piazza lamps, star-tile floor
        require_once __DIR__ . '/stop_mark_looks.php';
        if ($cb = mark_looks_stop_cb($u, $node, (string)$key, $mkCss)) $opts['looks'] = $cb;
    }
    $h = hub_scene($key, array_merge($exits, $spots), $sprites, $opts);
    $h = $mkCss . $h;
    if ($gate && $canWander) $h .= '<form method="post" action="' . e(url('adventure.php')) . '" id="wanderform" hidden>' . csrf_field() . '<input type="hidden" name="do" value="explore"></form>';
    if ($more) $h .= '<p><a class="btn alt" href="' . e($more['href']) . '">' . e($more['label']) . '</a></p>';
    if ((int)($u['home_village_id'] ?? 0) === (int)$node['id'] && ($peek || !here_mend_card_on($node))) $h .= '<p class="herehovel"><a class="btn alt" href="' . e(url('hovel.php')) . '">🏠 Hovel</a></p>';   // your home village: the way into your hovel
    return $h . here_extra_do($u, $node, $back, $spots, $kind, $L, $peek);   // 2.9.89: every doable thing the picture does not show
}

/** Does the Here page of this place have the card beside its picture (mend_here_card)? The five regions and Mossbottom, with the rework on. */
function here_mend_card_on(array $node): bool
{
    return mend_on() && (($node['kind'] ?? '') === 'hub' || mend_code((int)($node['region_id'] ?? 0)) !== '');
}

/**
 * 2.9.89: every doable thing at this place that its picture does not show, in the order the dock's "Do here" strip lists them (assets/dock.js, hereDo).
 * The picture has room for a few "Do" spots (and a stall front, and the town's named places); before 2.9.89 only three more acts were offered, and acts done
 * today were left out, so the rest showed up only after a reload. Now it is all of them:
 *   ['t' => 'act', 'a' => stop act row, 'done' => bool]   a rest stop's activity (stop_pool offer) that has no "Do" front on the picture; done today = listed, greyed
 *   ['t' => 'spot', 'k' => key, 's' => town_spots row]   a town's named place (a third special...) that its picture has no slot for
 *   ['t' => 'crate']   2.9.90: first, while the stop's Repairs bar is held at a repair gate (the 📦 tile goes to the card's #crate row)
 *   ['t' => 'job', 'a' => the '_job' row of here_do_offer, 'done' => worked today]   stop jobs: the repair job of a village or haven, when no "Do" front shows it
 * Pure read. $L = the picture's layout, $spots = here_spots() for it.
 */
function here_extra_list(array $u, array $node, array $spots, string $kind, array $L, bool $peek = false): array
{
    $out = [];
    if (!$peek && stop_is_place($node)) {
        require_once __DIR__ . '/local.php';
        $fronts = 0; $stall = false;
        foreach ($spots as $sp) { if (preg_match('/^s-do(-\d+)?$/', (string)$sp['id'])) $fronts++; elseif (str_starts_with((string)$sp['id'], 's-shops')) $stall = true; }
        $done = stop_done_today((int)$u['id'], (int)$node['id']);   // 2.8.64: each activity once a game day here
        if ($fronts > 0 && here_mend_open($u, $node)) $fronts--;   // the mend sheet's front is no act
        $offer = here_do_offer($u, $node, $stall);   // the stall front shows the stalls; stop jobs: the repair job first (here_do_offer)
        $todo = $later = [];
        foreach (array_slice($offer, $fronts) as $a) {
            if ((string)$a['kind'] === '_job') { if (local_job_key($a['job']) === 'worked') $later[] = ['t' => 'job', 'a' => $a, 'done' => true]; else $todo[] = ['t' => 'job', 'a' => $a, 'done' => false]; continue; }
            if (in_array((string)$a['slug'], $done, true)) $later[] = ['t' => 'act', 'a' => $a, 'done' => true];
            else $todo[] = ['t' => 'act', 'a' => $a, 'done' => false];
        }
        $out = array_merge($todo, $later);   // what can still be done first, in the stop's own order; the ones done today after them
        if (here_crate_held($u, $node)) array_unshift($out, ['t' => 'crate']);   // 2.9.90: the 📦 tile first while a repair gate holds
    }
    if ($kind === 'town') {
        $slots = [];
        foreach ($L['spots'] ?? [] as $s) $slots[(string)($s['as'] ?? $s['k'])] = true;
        foreach (here_town_spots($node) as $k => $s) {
            if ($k === 'special' || isset($slots[$k])) continue;   // 'special' = the first special again (here_town_spots), drawn as special1
            if (!in_array($k, ['green', 'teahouse', 'board', 'library'], true) && !preg_match('/^special\d+$/', (string)$k)) continue;
            $out[] = ['t' => 'spot', 'k' => (string)$k, 's' => $s];
        }
    }
    return $out;
}

/**
 * The hidden cards for here_extra_list(): one <dialog data-xname> each, with the same inside as the picture's own cards (an act's buttons post in place,
 * assets/hubscene.js; a town place loads its card when it opens). The dock's "Do here" strip lists and opens them; without the dock they are never seen.
 * data-done = done today (greyed tile "done today"), data-energy = what the act costs (greyed "no energy" when the plate shows less), data-xicon = its emoji.
 */
function here_extra_do(array $u, array $node, string $back, array $spots, string $kind = '', array $L = [], bool $peek = false): string
{
    if (!dock_on($u)) return '';
    $h = '';
    foreach (here_extra_list($u, $node, $spots, $kind, $L, $peek) as $x) {
        if ($x['t'] === 'crate') {   // 2.9.90: no card: the tile goes to the stop card's crate row
            $h .= '<a class="hxcrate" hidden href="' . e(url(($peek ? 'here.php?hub=1' : 'here.php') . '#crate')) . '" data-xname="Crate" data-xicon="📦" data-xhref="' . e(url(($peek ? 'here.php?hub=1' : 'here.php') . '#crate')) . '"></a>';
            continue;
        }
        if ($x['t'] === 'job') {   // stop jobs: the repair job's card (the same inside as on the stop page; its two forms post in place)
            $js = $x['a']['job']; $jk = local_job_key($js);
            $id = 'x-do-' . preg_replace('/[^a-z0-9_-]/', '-', strtolower((string)$x['a']['slug']));
            $inner = '<div class="doblock jobblock" data-slug="' . e((string)$x['a']['slug']) . '" data-post="' . e(url('town.php')) . '">' . local_any_block($u, $node, $js, $back) . '</div>';
            $jwhy = $jk !== 'wait' ? '' : (str_starts_with((string)$js['why_not'], 'Too late') ? 'too late' : (str_starts_with((string)$js['why_not'], 'Closed') ? 'closed' : (str_starts_with((string)$js['why_not'], 'You need') ? 'no energy' : 'not now')));
            $attrs = ' data-xicon="' . e((string)$x['a']['icon']) . '"' . ($x['done'] ? ' data-done="1"' : '') . ($jk === 'work' ? ' data-energy="' . (int)$js['energy'] . '"' : '') . ($jwhy !== '' ? ' data-why="' . e($jwhy) . '"' : '');
            $name = (string)$x['a']['name'];
        } elseif ($x['t'] === 'act') {
            $a = $x['a'];
            $id = 'x-do-' . preg_replace('/[^a-z0-9_-]/', '-', strtolower((string)$a['slug']));
            $inner = '<div class="doblock" data-slug="' . e((string)$a['slug']) . '" data-post="' . e(url('town.php')) . '">' . here_do_block($u, $node, $back, $a, $x['done']) . '</div>';
            $late = $x['done'] ? '' : here_too_late($u, $node, $a);   // 2.9.90: greyed "too late" (the act's own minutes would run past closing)
            $attrs = ' data-xicon="' . e((string)$a['icon']) . '"' . ($x['done'] ? ' data-done="1"' : '') . ((int)($a['energy'] ?? 0) > 0 ? ' data-energy="' . (int)$a['energy'] . '"' : '') . ($late !== '' ? ' data-late="' . e($late) . '"' : '');
            $name = (string)$a['name'];
        } else {
            $s = $x['s']; $hq = ($node['kind'] ?? '') === 'hub' ? 'hub=1&' : '';
            $id = 'x-sp-' . (int)$s['id'];
            $inner = here_lazy_card(url('town.php?' . $hq . 'spot=' . (int)$s['id'] . '&frag=1'), url('town.php'), 'Open full page ›', '');
            $attrs = ' data-xicon="' . e((string)($s['icon'] ?? '✨')) . '"';
            $name = (string)$s['name'];
        }
        $h .= '<dialog class="picker hubpop" id="hubpop-' . $id . '" data-xname="' . e($name) . '"' . $attrs . ' aria-labelledby="hubpop-' . $id . '-t"><div class="pickbox"><div class="pickhead"><h3 id="hubpop-' . $id . '-t">' . e($name) . '</h3>'
            . '<button type="button" class="pickx" data-pop-close aria-label="Close">✕</button></div><div class="hubcard">' . $inner . '</div></div></dialog>';
    }
    return '<div class="hxdo" data-xdo="' . e(url(($peek ? 'here.php?hub=1&' : 'here.php?') . 'xdo=1')) . '">' . $h . '</div>';   // 2.9.89: assets/hubscene.js refreshes this box in place after each activity (here_extra_fragment)
}

/**
 * 2.9.89: just the hidden "Do here" cards of the place the gnome stands in (here.php?xdo=1, asked in the background after each activity done in place):
 * an activity can change what the stop offers (a meter it answered, a thread it moved on), so the dock's strip follows without a reload. '' = no picture.
 */
function here_extra_fragment(array $u, array $node, bool $peek = false): string
{
    $kind = here_kind($node);
    $found = here_layout_find(here_layouts_all(), $kind, (string)($node['landscape'] ?? ''), (string)($node['slug'] ?? ''), here_layout_ctx($node, $kind));
    if (!$found) return '';
    $back = $peek ? 'here.php?hub=1' : 'here.php';
    $spots = here_spots($u, $node, $found[1], $back, $kind);
    return here_extra_do($u, $node, $back, $spots, $kind, $found[1], $peek);
}

/**
 * What the template lookup needs to know about a place besides its kind and landscape: the region code (a main town's picture is per region;
 * the hub is 'hub'), and for a rest stop its type and the regional building style (data/stop_looks.php). Pure reads, never fatal.
 */
function here_layout_ctx(array $node, string $kind): array
{
    $ctx = [];
    try {
        if (($node['kind'] ?? '') === 'hub') $ctx['region'] = 'hub';
        elseif ((int)($node['region_id'] ?? 0) > 0) $ctx['region'] = (string)q_val('SELECT code FROM regions WHERE id = ?', [(int)$node['region_id']]);
        if ($kind === 'stop') {
            require_once __DIR__ . '/stops.php';
            $ctx['type'] = stop_type_of($node);
            $f = __DIR__ . '/data/stop_looks.php';
            $map = is_file($f) ? (require $f) : [];
            $ctx['style'] = (string)($map[(string)($ctx['region'] ?? '')] ?? '');
        }
    } catch (Throwable $e) {}
    return $ctx;
}

/** Plain text twin for a place with no template at all. */
function here_text_list(array $u, array $node): string
{
    $h = '<ul>';
    foreach (visible_routes($u, (int)$node['id']) as $r) $h .= '<li><a href="' . e(url('world.php')) . '">' . e(here_place_name((int)$u['id'], $r['to'])) . '</a>' . ($r['closed'] ? ' ' . closed_tag_html($r['closed']) : '') . '</li>';
    return $h . '</ul>';
}

/**
 * The two quick entries on World and on Here: Fast travel and GPS. New buttons for existing rules only: Fast travel posts the
 * same `travel` form as the World page fold (can_fast_travel, seek_travel_cost), GPS shows the remembered goal with the existing
 * "forget route" (adventure.php do=dest_forget) and walking options (do=dest_opts) forms and links to Seek. Without script each
 * button is a link to the old place (World travel fold, route panel).
 */
function gnav_tools_html(array $u, string $back, bool $buttons = true): string
{
    require_once __DIR__ . '/world.php';
    require_once __DIR__ . '/seek.php';
    $uid = (int)$u['id'];
    $here = player_location($u);
    $busy = active_expedition($uid) !== null;
    $rows = '';
    foreach (rw_on() ? place_travel_list($u) : [] as $t) $rows .= '<li class="rrow"><b>' . e((string)$t['loc']['name']) . '</b> ' . here_form('world.php', ['do' => 'quick', 'loc' => (int)$t['loc']['id']], place_travel_label($t), 'btn small', $busy) . '</li>';
    foreach (all_regions() as $r) {
        $isHere = $r['gnomish_name'] === $here;
        $shut = $isHere ? null : region_closed($u, (int)$r['id']);   // 2.9.8: a Seal-locked region says so (it used to read "walk there first")
        $go = $isHere ? '<b>🎩 Here</b>' : ($shut ? closed_tag_html($shut) . here_form('world.php', ['do' => 'travel', 'region_id' => (int)$r['id']], 'Why?', 'btn small alt isclosed', $busy)
            : (!can_fast_travel($u, (int)$r['id']) ? '<span class="muted">🔒 walk there first</span>'
            : here_form('world.php', ['do' => 'travel', 'region_id' => (int)$r['id']], '🧭 Travel · ' . (($tc = seek_travel_cost($u, (int)$r['id'])) > 0 ? money($tc) : 'free'), 'btn small', $busy)));
        $rows .= '<li class="rrow' . ($isHere ? ' here' : '') . ($shut ? ' closed' : '') . '"><a href="' . e(url('world.php?tab=map&r=' . (int)$r['id'] . '#regionmap')) . '"><b>' . e((string)$r['gnomish_name']) . '</b></a> ' . $go . '</li>';
    }
    $ds = dest_status($u);
    $gps = '<p class="help">Tap a place on the map and pick “Head to” to set a goal. The route is remembered and each stop offers the next leg.</p>';
    if ($ds) {
        $pl = dest_plan($u, (int)$ds[0]['id']);
        $sc = $pl && $pl['closed_at'] !== null ? $pl['stops'][$pl['closed_at']] : null;   // 2.9.8: the GPS route runs through a closed road
        $gps = '<p>🏁 Heading to <b>' . e(dest_name($uid, $ds[0])) . '</b> · ' . (int)$ds[1] . ' stop' . ($ds[1] === 1 ? '' : 's') . ' left</p>'
            . ($sc ? '<div class="box notice gatenote closednote">' . closed_tag_html($sc['closed']) . '<p>' . ($pl['closed_at'] === 0 ? 'The next road is closed.' : 'The road into ' . e(dest_name($uid, $sc['loc'])) . ' is closed, leg ' . ($pl['closed_at'] + 1) . ' of ' . count($pl['stops']) . '.') . '</p>' . '<details class="closedmore"><summary>Why, and how it opens</summary>' . $sc['closed']['html'] . '</details>'   // 2.9.10: folded, so the popover fits a phone
                . '<p><a class="btn small alt" href="' . e(url('world.php#gopanel')) . '">See the route</a></p></div>' : '')
            . here_form('adventure.php', ['do' => 'dest_forget', 'back' => $back], '✕ Forget route', 'btn alt')
            . '<p class="routeopts">' . dest_opts_html($u) . '</p>';
    }
    $gps .= '<p><a class="btn alt" href="' . e(url('world.php?tab=gather')) . '">🎯 Seek something</a> <a class="btn alt" href="' . e(url('world.php?tab=map#regionmap')) . '">🗺️ Pick a place on the map</a></p>';
    $card = function (string $id, string $title, string $body) {
        return '<dialog class="picker hubpop" id="hubpop-' . $id . '" aria-labelledby="hubpop-' . $id . '-t"><div class="pickbox"><div class="pickhead"><h3 id="hubpop-' . $id . '-t">' . $title . '</h3>'
            . '<button type="button" class="pickx" data-pop-close aria-label="Close">✕</button></div><div class="hubcard">' . $body . '</div></div></dialog>';
    };
    return ($buttons ? '<div class="gnavtools heretools">'
        . '<a class="btn" data-pop="hubpop-ft" href="' . e(url('world.php?tab=travel#fasttravel')) . '">🧭 Fast travel</a>'
        . '<a class="btn" data-pop="hubpop-gps" href="' . e(url('world.php#gopanel')) . '">📡 GPS' . ($ds ? ' · ' . e(dest_name($uid, $ds[0])) : '') . '</a></div>' : '')
        . $card('ft', '🧭 Fast travel', '<p class="help">Hop to any region you’ve walked to. Home is free.</p><ul class="regionlist hubreg">' . $rows . '</ul>')
        . $card('gps', rw_on() ? '🧭 Guide line' : '📡 GPS', $gps)
        . (($pb = (function () use ($u): string { require_once __DIR__ . '/stops.php'; return stop_perk_body($u, player_node($u)); })()) !== '' ? $card('perks', rw_on() ? '🏅 Village gifts' : '🏅 Perks here', $pb) : '');
}
