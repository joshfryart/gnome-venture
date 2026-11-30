<?php
declare(strict_types=1);

/**
 * 2.9.7 Map gates: every Seal door that is CLOSED for this gnome is drawn as a small red gate on the maps (world map, region maps,
 * the Go tab's region map and the Routes card's little map on the Here page). Seal crossings only while seals_open is on; the v2 doors
 * (Granitegate, the Owl, Ferry Landing) while world_v2_open is on, whatever seals_open says (2.9.9: they refuse with the Seals off too). Nothing here decides a door: the words come from the game's own refusals (seal_warden_message() for a
 * road crossing, world_v2_door_refusal() then the crossing for the Granitegate, Owl and Ferry Landing paths, the same order
 * start_expedition() checks them), so a gate shows exactly where a walk would be refused, and goes once the door opens.
 * Guests and grandfathered crossings come out open because road_gate_open() says so.
 */

require_once __DIR__ . '/seals.php';
require_once __DIR__ . '/world_v2.php';
require_once __DIR__ . '/roads.php';   // place_known()
require_once __DIR__ . '/closed_roads.php';   // 2.9.8: a gate is a closed mark (closed_mark()): its words, its one-line reason, a tool badge on a tunnel or a pass

/** Gates show at all: the Seals are on and there is a gnome. */
function map_gates_on(array $u): bool
{
    return seals_on() && (int)($u['id'] ?? 0) > 0;
}

/** The closed mark for walking from region $from into region $to (null = open). Cached per request (the Standing sums are not cheap). */
function map_gate_crossing(int $uid, int $from, int $to): ?array
{
    if ($from < 1 || $to < 1 || $from === $to) return null;
    $c = &$GLOBALS['gv_map_gates'];
    $k = "$uid:$from>$to";
    if (!isset($c[$k])) { $p = seal_warden_message_parts($uid, $from, $to); $c[$k] = $p ? closed_mark('seal', seal_warden_join($p), $p['short'], seal_warden_html($p)) : []; }
    return $c[$k] ?: null;
}

/** Either way across a road leg: the mark of the closed direction (null when both are open). */
function map_gate_leg(int $uid, int $ra, int $rb): ?array
{
    return map_gate_crossing($uid, $ra, $rb) ?? map_gate_crossing($uid, $rb, $ra);
}

/** Forget the cached words (tests: a Seal was just granted in the same request). */
function map_gates_flush(): void
{
    $GLOBALS['gv_map_gates'] = [];
    closed_roads_flush();
}

/** region id of each location id (cached per request) */
function map_gate_region_of(int $locId): int
{
    $c = &$GLOBALS['gv_map_gate_reg'];
    if (!isset($c[$locId])) $c[$locId] = (int)q_val('SELECT region_id FROM locations WHERE id = ?', [$locId]);
    return $c[$locId];
}

/**
 * The door on the paths out of a WORLD_V2_DOORS place, for this gnome: the closed mark (road_closed(), the refusal start_expedition() would
 * give) of the first closed path out of the region (null when every one is open, or the place is no door).
 */
function map_gate_door(int $uid, array $place): ?array
{
    if (!world_v2_on() || !isset(WORLD_V2_DOORS[(string)($place['name'] ?? '')])) return null;
    $from = closed_loc((int)$place['id']);
    if (!$from) return null;
    foreach (q('SELECT * FROM routes WHERE a_id = ? OR b_id = ? ORDER BY id', [(int)$from['id'], (int)$from['id']])->fetchAll() as $rt) {
        $to = closed_loc((int)$rt['a_id'] === (int)$from['id'] ? (int)$rt['b_id'] : (int)$rt['a_id']);
        if (!$to || (int)$to['region_id'] === (int)$from['region_id']) continue;
        if ($c = road_closed(['id' => $uid], $rt, (int)$from['id'])) return $c;
    }
    return null;
}

/** "Closed: needs the Maizehollow and Mistmoor Seals" (the label); the door's own sentence when it is not a Warden tier door. */
function map_gate_short(string|array $why): string
{
    if (is_array($why)) return (string)$why['label'];
    if (preg_match('/door: (needs [^.]+)\./u', $why, $m)) return 'Closed: ' . $m[1];
    $s = trim((string)preg_replace('/^🛡️\s*The Warden:\s*/u', '', $why));
    return 'Closed: ' . rtrim($s, '. ');
}

/**
 * The red gate marker, drawn round (x, y). $size = its width in map units (the .ms group keeps it a steady size on screen as the map zooms);
 * $dx/$dy = an offset inside the scaled group (beside a place marker). Two posts and two bars, red with a dark and a light outline so it
 * reads on dark art and light maps; a 44 px tap target; a focus ring. Tap, Enter or focus shows the Warden's words (site.js / mapv2.js).
 */
function map_gate_svg(float $x, float $y, string|array $why, float $size = 26, float $dx = 0, float $dy = 0, string $id = '', float $hit = 0): string
{
    $k = round($size / 26, 3);
    $short = map_gate_short($why);
    $badge = is_array($why) ? (string)($why['badge'] ?? '') : '';
    $words = is_array($why) ? (string)$why['why'] : $why;
    $hitR = $hit > 0 ? $hit : max(22.0, $size * 0.85);
    return '<g class="mk mgate' . ($badge !== '' ? ' mgate-' . e($badge) : '') . '" transform="translate(' . round($x, 1) . ' ' . round($y, 1) . ')" tabindex="0" role="button" aria-label="' . e($short) . '" data-gate="' . e($words) . '"'
        . ($id !== '' ? ' data-gid="' . e($id) . '"' : '') . '>'
        . '<g class="ms"><g transform="translate(' . round($dx, 1) . ' ' . round($dy, 1) . ')"><title>' . e($short) . '</title>'
        . '<circle class="hit" r="' . round($hitR, 1) . '" fill="#ffffff" fill-opacity="0"/>'
        . '<circle class="gfoc" r="' . round($size * 0.62, 1) . '" fill="none" stroke="#ffe38a" stroke-width="2.5"/>'
        . '<g transform="scale(' . $k . ')">' . map_gate_shape($badge) . '</g></g></g></g>';
}

/** The gate drawing in a 30-unit box round (0, 0): two posts and two bars, red with a dark and a light outline; a tunnel or a pass adds a small lantern or staff badge. */
function map_gate_shape(string $badge = ''): string
{
    $shape = 'M-11-12h5v24h-5z M6-12h5v24h-5z M-6-7h12v4h-12z M-6 2h12v4h-12z';
    $h = '<path d="' . $shape . '" fill="none" stroke="#14110a" stroke-width="5" stroke-linejoin="round"/><path d="' . $shape . '" fill="#c0392b" stroke="#fff7e6" stroke-width="1.8" stroke-linejoin="round"/>';
    if ($badge === 'lantern') $h .= '<g class="gbadge" transform="translate(8.5 -8.5)"><circle r="6.2" fill="#fff7e6" stroke="#14110a" stroke-width="1.6"/>'
        . '<path d="M-1.6-2.4a1.6 1.6 0 0 1 3.2 0" fill="none" stroke="#14110a" stroke-width="1.1"/><rect x="-2.4" y="-2.4" width="4.8" height="5.2" rx="0.8" fill="#f0b429" stroke="#14110a" stroke-width="1.1"/><path d="M-3 3.4h6" stroke="#14110a" stroke-width="1.3"/></g>';
    elseif ($badge === 'staff') $h .= '<g class="gbadge" transform="translate(8.5 -8.5)"><circle r="6.2" fill="#fff7e6" stroke="#14110a" stroke-width="1.6"/>'
        . '<path d="M-2.6 4.2L1.4-2.2" stroke="#7a4a1c" stroke-width="1.9" stroke-linecap="round"/><path d="M1.4-2.2a1.7 1.7 0 1 1 2.2-1.6" fill="none" stroke="#7a4a1c" stroke-width="1.6" stroke-linecap="round"/></g>';
    return $h;
}

/** The icon alone (a sheet row, a list row's Closed tag, the legend). $badge: '' | lantern | staff. */
function map_gate_icon(string $badge = ''): string
{
    return '<svg class="mv2-ico mgate-ico" viewBox="-15 -15 30 30" aria-hidden="true">' . map_gate_shape($badge) . '</svg>';
}

/** World map: [road id => closed mark] for every road with a closed Seal crossing (either way along it). */
function map_world_gates(array $u): array
{
    if (!map_gates_on($u)) return [];
    $uid = (int)$u['id'];
    $out = [];
    foreach (q('SELECT id, nodes FROM roads ORDER BY id')->fetchAll() as $rd) {
        $nodes = array_map('intval', json_decode((string)$rd['nodes'], true) ?: []);
        for ($i = 1; $i < count($nodes); $i++) {
            $ra = map_gate_region_of($nodes[$i - 1]); $rb = map_gate_region_of($nodes[$i]);
            if ($ra === $rb || !$ra || !$rb) continue;
            if ($why = map_gate_leg($uid, $ra, $rb)) { $out[(int)$rd['id']] = $why; break; }
        }
    }
    return $out;
}

/**
 * 2.9.89: the tunnels and passes this gnome lacks the lantern or staff for, for the world maps (the same closed mark as the region maps'
 * lantern / staff gates: road_closed(), kind tool): [['id' => 't' . route id, 'route', 'on' => the end on a road (else the first end),
 * 'off' => the other end, 'region' => region id, 'c' => closed mark]]. Only to a place found (as on the region maps: an unfound one stays "?").
 */
function map_tool_gates(array $u): array
{
    $uid = (int)($u['id'] ?? 0);
    if ($uid < 1) return [];
    require_once __DIR__ . '/road_kinds.php';
    $onRoad = [];
    foreach (q("SELECT a_id, b_id FROM routes WHERE kind = 'road'")->fetchAll() as $rt) $onRoad[(int)$rt['a_id']] = $onRoad[(int)$rt['b_id']] = true;
    $out = [];
    foreach (rk_all() as $rid => $k) {
        if ($k['kind'] !== 'tunnel' && $k['kind'] !== 'pass') continue;
        $rt = q_one('SELECT * FROM routes WHERE id = ?', [(int)$rid]);
        if (!$rt) continue;
        [$a, $b] = [(int)$rt['a_id'], (int)$rt['b_id']];
        if (!isset($onRoad[$a]) && isset($onRoad[$b])) [$a, $b] = [$b, $a];
        $la = closed_loc($a); $lb = closed_loc($b);
        if (!$la || !$lb || !place_known($uid, $lb)) continue;
        if (!($c = road_closed($u, $rt, $a)) || $c['kind'] !== 'tool') continue;
        $out[] = ['id' => 't' . (int)$rid, 'route' => (int)$rid, 'on' => $a, 'off' => $b, 'region' => (int)$la['region_id'], 'c' => $c];
    }
    return $out;
}

/**
 * 2.9.89: a free spot $d units from (x, y) for a gate beside a marker: the one of eight directions farthest from the boxes ([[x0, y0, x1, y1]]),
 * the preferred direction ($ux, $uy: towards the place it leads to) winning ties. [x, y].
 */
function map_gate_spot(float $x, float $y, float $d, array $boxes, float $ux = 0, float $uy = -1): array
{
    $best = null;
    $dirs = [[$ux, $uy], [1, -1], [-1, -1], [1, 1], [-1, 1], [0, -1.3], [1.3, 0], [-1.3, 0], [0, 1.3]];
    foreach ([1.0, 1.8, 2.6] as $ring => $m) foreach ($dirs as $k => [$dx, $dy]) {   // further out only when nothing near is clear (a stop inside a name plate)
        $l = hypot($dx, $dy) ?: 1.0;
        $px = $x + $dx / $l * $d * $m; $py = $y + $dy / $l * $d * $m;
        $clear = 99.0;
        foreach ($boxes as [$x0, $y0, $x1, $y1]) $clear = min($clear, hypot(max($x0 - $px, 0, $px - $x1), max($y0 - $py, 0, $py - $y1)));
        $score = min($clear, 14.0) - $k * 0.05 - $ring * 4;
        if ($best === null || $score > $best[0]) $best = [$score, [$px, $py]];
    }
    return $best[1];
}

/**
 * A region map (layout $L of region_layout()): the closed gates, as [['id', 'x', 'y', 'why', 'at' => slot id or 0, 'kind' => road|door]].
 * A road: at the middle of the leg where it crosses into the other region (the edge of the area along the road). A door: beside its place
 * ($drawn = the slot ids drawn on this map; a door on a place the map hides is not shown).
 */
function map_region_gates(array $u, array $L, ?array $drawn = null): array
{
    $uid = (int)($u['id'] ?? 0);
    if ($uid < 1) return [];
    $S = $L['slots'] ?? [];
    $out = [];
    // 2.9.8: a tunnel or a pass the gnome lacks the tool for: a gate with a lantern or staff badge halfway along its trail (whatever seals_open says;
    // only to a place found: an unfound one stays "?")
    foreach ($L['trails'] ?? [] as $t) {
        $fid = (int)$t['from']; $tid = (int)$t['to'];
        if (!isset($S[$fid], $S[$tid]) || ($drawn !== null && (!isset($drawn[$tid]) || !isset($drawn[$fid])))) continue;
        $rt = q_one('SELECT * FROM routes WHERE (a_id = ? AND b_id = ?) OR (a_id = ? AND b_id = ?) ORDER BY id LIMIT 1', [$fid, $tid, $tid, $fid]);
        if (!$rt || !rk_of((int)$rt['id']) || !place_known($uid, $S[$tid]['loc'])) continue;
        if (!($c = road_closed($u, $rt, $fid)) || $c['kind'] !== 'tool') continue;
        [$A, $B] = [[(float)$S[$fid]['x'], (float)$S[$fid]['y']], [(float)$S[$tid]['x'], (float)$S[$tid]['y']]];
        $q = isset($t['root']['c'], $t['pts']) ? [$t['pts'][0], $t['root']['c'], $t['pts'][1]] : null;   // Map v2 draws the trail as a curve
        [$x, $y] = $q ? [0.25 * $q[0][0] + 0.5 * $q[1][0] + 0.25 * $q[2][0], 0.25 * $q[0][1] + 0.5 * $q[1][1] + 0.25 * $q[2][1]] : [($A[0] + $B[0]) / 2, ($A[1] + $B[1]) / 2];
        $out[] = ['id' => 't' . (int)$rt['id'], 'x' => $x, 'y' => $y, 'why' => $c['why'], 'c' => $c, 'at' => 0, 'kind' => 'tool'];
    }
    // a Seal crossing only while seals_open is on (the walk checks it only then); 2.9.9: the v2 doors below whatever it says (they refuse with the Seals off too)
    if (map_gates_on($u)) foreach ($L['roads'] ?? [] as $rd) {
        $nodes = $rd['nodes'];
        for ($i = 1; $i < count($nodes); $i++) {
            $a = $S[$nodes[$i - 1]] ?? null; $b = $S[$nodes[$i]] ?? null;
            if (!$a || !$b) continue;
            $ra = map_gate_region_of((int)$nodes[$i - 1]); $rb = map_gate_region_of((int)$nodes[$i]);
            if ($ra === $rb || !$ra || !$rb) continue;
            if ($c = map_gate_leg($uid, $ra, $rb)) {
                $out[] = ['id' => 'r' . (int)$rd['id'], 'x' => ((float)$a['x'] + (float)$b['x']) / 2, 'y' => ((float)$a['y'] + (float)$b['y']) / 2, 'why' => $c['why'], 'c' => $c, 'at' => 0, 'kind' => 'road'];
            }
            break;   // one crossing a road
        }
    }
    if (world_v2_on()) foreach ($S as $id => $s) {
        if (($s['type'] ?? '') !== 'off' || !isset(WORLD_V2_DOORS[(string)($s['loc']['name'] ?? '')])) continue;
        if ($drawn !== null && !isset($drawn[$id])) continue;
        if (!place_known($uid, $s['loc'])) continue;   // 2.9.9: a door on a place not found yet stays hidden (its words name the place), on every map
        if ($c = map_gate_door($uid, $s['loc'])) $out[] = ['id' => 'd' . (int)$id, 'x' => (float)$s['x'], 'y' => (float)$s['y'], 'why' => $c['why'], 'c' => $c, 'at' => (int)$id, 'kind' => 'door',
            'off' => map_gate_door_offset($L, (int)$id, 16.0, array_map(fn($g) => [$g['x'] + ($g['off'][0] ?? 0), $g['y'] + ($g['off'][1] ?? 0)], $out))];
    }
    return $out;
}

/**
 * Where a door's gate sits beside its place: the one of eight directions ($d units out) farthest from every other marker, the stop and town
 * name plates (drawn above them) and the frame edge, so it does not cover a name. [dx, dy].
 */
function map_gate_door_offset(array $L, int $id, float $d, array $gates = []): array
{
    $S = $L['slots'] ?? [];
    $me = $S[$id] ?? null;
    if (!$me) return [$d * 0.75, -$d * 0.75];
    $W = (float)($L['w'] ?? 480); $H = (float)($L['h'] ?? 270);
    $boxes = [];   // [x0, y0, x1, y1]
    foreach ($S as $sid => $s) {
        if ((int)$sid === $id) continue;
        $x = (float)$s['x']; $y = (float)$s['y'];
        $boxes[] = [$x - 10, $y - 10, $x + 10, $y + 10];
        if (in_array($s['type'] ?? '', ['town', 'stop'], true)) {   // its name plate (map2_plate above the stop)
            $w = mb_strlen((string)($s['loc']['name'] ?? '')) * 7.8 * 0.59 + 8;
            $boxes[] = [$x - $w / 2, $y - 21, $x + $w / 2, $y - 8];
        }
    }
    foreach ($gates as [$gx, $gy]) $boxes[] = [$gx - 14, $gy - 14, $gx + 14, $gy + 14];   // a gate already placed
    $segs = [];   // the roads: a gate on a road line reads as a road gate
    foreach ($L['roads'] ?? [] as $rd) for ($i = 1; $i < count($rd['nodes']); $i++) {
        $a = $S[$rd['nodes'][$i - 1]] ?? null; $b = $S[$rd['nodes'][$i]] ?? null;
        if ($a && $b) $segs[] = [(float)$a['x'], (float)$a['y'], (float)$b['x'], (float)$b['y']];
    }
    $best = null;
    foreach ([[1, -1], [-1, -1], [1, 1], [-1, 1], [0, -1.3], [1.3, 0], [-1.3, 0], [0, 1.3]] as $k => [$ux, $uy]) {
        $px = (float)$me['x'] + $ux * $d * 0.8; $py = (float)$me['y'] + $uy * $d * 0.8;
        $clear = min($px - 8, $W - 8 - $px, $py - 8, $H - 8 - $py) + 12;
        foreach ($boxes as [$x0, $y0, $x1, $y1]) $clear = min($clear, hypot(max($x0 - $px, 0, $px - $x1), max($y0 - $py, 0, $py - $y1)));
        foreach ($segs as [$ax, $ay, $bx, $by]) {
            $l2 = ($bx - $ax) ** 2 + ($by - $ay) ** 2;
            $t = $l2 > 0 ? max(0.0, min(1.0, (($px - $ax) * ($bx - $ax) + ($py - $ay) * ($by - $ay)) / $l2)) : 0.0;
            $clear = min($clear, hypot($px - $ax - $t * ($bx - $ax), $py - $ay - $t * ($by - $ay)) - 3);
        }
        $score = $clear - $k * 0.01;   // ties: the first (up and right)
        if ($best === null || $score > $best[0]) $best = [$score, [$ux * $d * 0.8, $uy * $d * 0.8]];
    }
    return $best[1];
}

/**
 * Where along a road its world-map gate sits: halfway, or a little either side of halfway when that keeps it off a region's name plate.
 * $at(t) = the road's point at t (0..1); $boxes = [[x0, y0, x1, y1]] to keep clear of. [x, y].
 */
function map_gate_road_point(callable $at, array $boxes): array
{
    $best = null;
    foreach ([0.5, 0.44, 0.56, 0.38, 0.62, 0.32, 0.68, 0.26, 0.74] as $k => $t) {
        [$x, $y] = $at($t);
        $clear = 99.0;
        foreach ($boxes as [$x0, $y0, $x1, $y1]) $clear = min($clear, hypot(max($x0 - $x, 0, $x - $x1), max($y0 - $y, 0, $y - $y1)));
        $score = min($clear, 16.0) - $k * 0.3;   // clear by 16 units is clear enough: then the nearest to halfway
        if ($best === null || $score > $best[0]) $best = [$score, [$x, $y]];
    }
    return $best[1];
}
