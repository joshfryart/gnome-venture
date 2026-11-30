<?php
declare(strict_types=1);

/**
 * 2.9.8 Closed roads: one answer to "is this road closed for this gnome, and why", for every place a road is shown (the route lists, the
 * Routes card, the Go tab, the GPS, Fast travel and the maps). Nothing here decides a door: it asks the functions start_expedition() and
 * travel_to() refuse with, in the same order (a signposted World v2 path's door, then the Seal door on the crossing, then a tunnel or a
 * pass without the tool), so the mark is exactly where a walk would be refused and goes the moment the door opens.
 * 2.9.9: the Owl, Granitegate and tide doors are marked whenever world_v2_door_refusal() refuses (whatever seals_open says: with the Seals off
 * the Owl and Granitegate doors still refuse, and the tide door refuses only then); a Seal crossing is marked only while seals_open is on (the
 * walk checks it only then); a tunnel or a pass is marked always.
 * Costs (ferry Petals, energy), danger and places not found yet are not "closed". See claude/closed-roads-inventory.md.
 */

require_once __DIR__ . '/seals.php';
require_once __DIR__ . '/world_v2.php';
require_once __DIR__ . '/road_kinds.php';

/**
 * A closed mark: ['kind' => seal|owl|sealdoor|tide|tool, 'why' => the refusal, word for word (plain text), 'short' => one line ('Needs the Maplewold Seal'),
 * 'label' => 'Closed: needs the Maplewold Seal', 'html' => the refusal as HTML (the Warden's three lines and a "Show the full list" fold),
 * 'badge' => '' | lantern | staff (the small mark on the gate of a tunnel or a pass)].
 */
function closed_mark(string $kind, string $why, string $short, string $html = '', string $badge = ''): array
{
    return ['kind' => $kind, 'why' => $why, 'short' => $short, 'label' => 'Closed: ' . lcfirst($short),
        'html' => $html !== '' ? $html : '<p class="warden">' . e($why) . '</p>', 'badge' => $badge];
}

/** locations row by id (cached per request) */
function closed_loc(int $id): ?array
{
    $c = &$GLOBALS['gv_closed_loc'];
    if (!isset($c[$id])) $c[$id] = q_one('SELECT * FROM locations WHERE id = ?', [$id]) ?: [];
    return $c[$id] ?: null;
}

/** Forget the cached marks (tests: a Seal, the Owl or a tool was just given in the same request). */
function closed_roads_flush(): void
{
    $GLOBALS['gv_closed_roads'] = [];
    $GLOBALS['gv_warden_st'] = [];
    if (function_exists('tool_cache_reset')) tool_cache_reset();
}

/** Walking $route (a routes row) from place $fromId: the closed mark, or null when the walk would not be refused for a door or a tool. */
function road_closed(array $u, array $route, int $fromId): ?array
{
    $uid = (int)($u['id'] ?? 0);
    if ($uid < 1 || empty($route['id'])) return null;
    $c = &$GLOBALS['gv_closed_roads'];
    $k = $uid . ':' . (int)$route['id'] . ':' . $fromId . ':' . setting('seals_open') . setting('world_v2_open');
    if (!is_array($c) || !array_key_exists($k, $c)) $c[$k] = road_closed_find($u, $route, $fromId);
    return $c[$k];
}

function road_closed_find(array $u, array $route, int $fromId): ?array
{
    $uid = (int)$u['id'];
    $toId = (int)$route['a_id'] === $fromId ? (int)$route['b_id'] : (int)$route['a_id'];
    $from = closed_loc($fromId); $to = closed_loc($toId);
    if (!$from || !$to) return null;
    // 1. a signposted World v2 path out of its region (start_expedition: side path, world_v2_door_refusal), whatever seals_open says (2.9.9)
    if (($route['kind'] ?? 'road') === 'side' && world_v2_signposted_from(['to' => $to] + $route, $fromId) && ($why = world_v2_door_refusal($uid, $from, $to)) !== '') {
        [$kind, $short] = world_v2_door_short($uid, $from, $to);
        return closed_mark($kind, $why, $short);
    }
    if (seals_on()) {
        // 2. the Seal door on the crossing (start_expedition: seal_warden_message, only while seals_open is on)
        $fr = (int)($from['region_id'] ?? 0); $tr = (int)($to['region_id'] ?? 0);
        if ($fr && $tr && $fr !== $tr && ($p = seal_warden_message_parts($uid, $fr, $tr))) return closed_mark('seal', seal_warden_join($p), $p['short'], seal_warden_html($p));
    }
    // 3. a tunnel or a pass without the tool (start_expedition: rk_start_check)
    if ($t = rk_tool_refusal($u, $route)) return closed_mark('tool', $t['why'], $t['short'], '', $t['tool']);
    return null;
}

/** Fast travel into region $rid: the closed mark (the Warden travel_to() refuses with), or null. */
function region_closed(array $u, int $rid): ?array
{
    if (!seals_on() || (int)($u['id'] ?? 0) < 1) return null;
    if ((int)($u['region_id'] ?? 0) === $rid) return null;   // home: can_fast_travel() lets it through first
    $p = seal_region_warden_parts((int)$u['id'], $rid);
    return $p ? closed_mark('seal', seal_warden_join($p), $p['short'], seal_warden_html($p)) : null;
}

/** "⛔ Closed" with the red gate (its tool badge on a tunnel or a pass) and the one-line reason: the tag every list row uses. */
function closed_tag_html(array $c, bool $reason = true): string
{
    require_once __DIR__ . '/map_gates.php';
    return '<span class="closedtag">' . map_gate_icon($c['badge'] ?? '') . '<b>Closed</b></span>' . ($reason ? ' <span class="closedwhy">' . e($c['short']) . '</span>' : '');
}

/**
 * 2.9.89 (route review g3#21): a place in ruins is not a closed road: the walk there is allowed (to take on the repair), so its Set off stays
 * enabled and the row shows this "Ruined" state pill instead. True when $loc is a haven, wonder, lair or delve still in ruins for this gnome.
 */
function route_dest_ruined(int $uid, array $loc): bool
{
    if (!in_array((string)($loc['kind'] ?? ''), ['wonder', 'lair', 'haven', 'delve'], true) || empty($loc['id'])) return false;
    require_once __DIR__ . '/landmarks.php';
    require_once __DIR__ . '/rebuild.php';
    $lm = landmark_at((int)$loc['id']);
    return $lm !== null && landmark_in_ruins($lm, $uid);
}

/** The "🏚️ Ruined" state pill (the stop-art state tag's look). */
function ruined_pill_html(): string
{
    return '<span class="sart-tag sart-tag-ruin ruinpill">🏚️ Ruined</span>';
}

