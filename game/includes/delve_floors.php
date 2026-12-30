<?php
declare(strict_types=1);

/**
 * v2.3.1 Delve floors (the delve redo, claude/plan-delves.md). Pure functions, no database: parse includes/data/delve_floors.txt, lint a floor, pick a pool.
 * Floor file format: a block starts with "@slug/name" (slug = the delve's landmark slug), then header lines "tier: small|standard|large", "rule: one line",
 * "sig: yes|no" (a signature floor of its delve), "for: fight,treasure,mystery,puzzle,boss" (optional, which route nodes may use it; default = the first four),
 * "title: Shown name" (optional), then the ASCII rows. Lines starting with # followed by a space are comments (a row never has a space).
 * Row characters: # wall, . floor, "," rough floor, S way in, E way down, 1-9 a find (pickup), K key, D locked door, W hazard (costs extra torch),
 * T trap, C chest, B guardian, M shrine, F foe.
 * 2.9.89 delve moods (plan step 5; only in a delve of that mood, see DV_MOOD): G glowcaps (grotto: they light the ground around them, steps there burn
 * no torch), = rails (mine: a step from rail to rail rides the cart, no torch), R the prowler's lair-side start and r its patrol (lair-adjacent: a
 * roaming creature walks the line one tile for each of your steps; next to it, it catches you).
 */

require_once __DIR__ . '/tilemap.php';

const DV_TIERS = ['small' => 9, 'standard' => 13, 'large' => 15];
const DV_TORCH = ['small' => 30, 'standard' => 45, 'large' => 50];   // torch fuel (steps) a floor starts with; at 0 the light shrinks, nothing fails. Tuned by claude/delve-torch-sim.php (was 40/55/70: never ran out)
const DV_TORCH_SLACK = 1.3;                                          // a floor must be clearable within fuel x this (lint)
const DV_HAZARD_COST = 2;                                            // a hazard tile costs this many torch steps
const DV_FOR = ['fight', 'treasure', 'mystery', 'puzzle', 'boss'];
const DV_MAX_FINDS = 6;                                              // fewer than 7 finds a floor (the 7 dots are the progress bar)
const DV_ROWCHARS = '#.,SE123456789KDWTCBMFG=Rr';
/** What the hazard tile W is in each delve: [icon, name, ground tint]. Icons are emoji placeholders until Joshua draws them. */
const DV_HAZARD = [
    'beaverdam-tunnels' => ['💧', 'Shallow water', '#3f6f8c'], 'jaguar-root-caves' => ['🌧️', 'Drip pool', '#46705e'],
    'mangrove-root-maze' => ['🌱', 'Tidal mud', '#5b5a3a'], 'salt-mine-galleries' => ['🧂', 'Brine puddle', '#a8a493'],
    'firefly-caves' => ['🫧', 'Spring pool', '#4f8aa3'], 'anaconda-hollows' => ['🌿', 'Reedy creek', '#4c7a52'],
    'sea-cave-smugglers-run' => ['🐚', 'Rock pool', '#4f7f86'], 'pirate-gull-grottoes' => ['🌊', 'Seawater', '#2f6680'],
    'rose-red-canyon-city' => ['🏺', 'Cistern water', '#3c6a7a'], 'the-canopy-bridges' => ['🪵', 'Rotten planks', '#6b4a2b'],
    'fynbos-fire-trails' => ['🔥', 'Embers', '#8a3b1e'], 'snowleopard-ledges' => ['🧊', 'Ice patch', '#9cc7d9'],
    'the-long-wall-walk' => ['🪨', 'Loose stones', '#7a6f62'], 'the-red-rock-songlines' => ['🏜️', 'Soft sand', '#c29a5b'],
    'hollow-peak' => ['💧', 'Meltwater', '#5f8ba3'],
];
const DV_HAZARD_ANY = ['💧', 'Water', '#3f6f8c'];
/**
 * What a hazard tile does to you, on top of its torch step cost: [kind, amount a tile, log line]. kind 'hp' = health lost a tile (never below 1:
 * terrain never knocks you out), 'torch' = extra torch lost a tile. The amount grows by 1 every 8 danger levels (dv_hazard_fx).
 */
const DV_HAZARD_FX = [
    'beaverdam-tunnels' => ['torch', 2, '💧 Cold water soaks your boots and spits at your torch.'],
    'jaguar-root-caves' => ['torch', 2, '🌧️ Drips hiss on your torch as you splash through.'],
    'mangrove-root-maze' => ['torch', 3, '🌱 The tidal mud sucks at your feet. Slow going.'],
    'salt-mine-galleries' => ['hp', 1, '🧂 The brine stings every scratch you have.'],
    'firefly-caves' => ['torch', 2, '🫧 Spring spray hisses on your torch.'],
    'anaconda-hollows' => ['torch', 2, '🌿 You wade the reedy creek, torch held high.'],
    'sea-cave-smugglers-run' => ['hp', 1, '🐚 Sharp shells nip your toes in the rock pool.'],
    'pirate-gull-grottoes' => ['torch', 3, '🌊 A wave slaps over your torch.'],
    'rose-red-canyon-city' => ['torch', 2, '🏺 You wade the old cistern; the damp gets at your torch.'],
    'the-canopy-bridges' => ['hp', 2, '🪵 A rotten plank gives way. You catch yourself, scraped.'],
    'fynbos-fire-trails' => ['hp', 2, '🔥 The embers singe you.'],
    'snowleopard-ledges' => ['hp', 1, '🧊 You slip on the ice and land hard.'],
    'the-long-wall-walk' => ['hp', 1, '🪨 Loose stones roll under you. You stumble.'],
    'the-red-rock-songlines' => ['torch', 3, '🏜️ Soft sand drags at every step.'],
    'hollow-peak' => ['torch', 2, '💧 Meltwater drips down the shaft and spits at your torch.'],
];
const DV_HAZARD_FX_ANY = ['torch', 2, '💧 Water splashes at your torch.'];

/**
 * 2.9.89 delve moods (plan step 5): one floor rule per delve. grotto = glowcaps (G), mine = rails (=), roamer = a prowler from the lair next door (R + r;
 * the four delves in the same zone as their region's lair), flooded = the water hazard is the rule (W, DV_HAZARD_FX), plain = only the hazard.
 */
const DV_MOOD = [
    'beaverdam-tunnels' => 'flooded', 'jaguar-root-caves' => 'grotto', 'mangrove-root-maze' => 'roamer', 'anaconda-hollows' => 'flooded',
    'sea-cave-smugglers-run' => 'flooded', 'pirate-gull-grottoes' => 'grotto', 'salt-mine-galleries' => 'mine', 'rose-red-canyon-city' => 'roamer',
    'the-canopy-bridges' => 'roamer', 'fynbos-fire-trails' => 'plain', 'snowleopard-ledges' => 'mine', 'the-long-wall-walk' => 'roamer',
    'firefly-caves' => 'grotto', 'the-red-rock-songlines' => 'plain',
    'hollow-peak' => 'mine',   // World v2's fifteenth delve (its floors are the salt mine's plans, mirrored)
];
/** What a mood is: [icon, chip name, the rule in one line]. */
const DV_MOOD_INFO = [
    'grotto' => ['🍄', 'Glowcaps', 'Glowcaps light the ground around them: steps next to a glowcap burn no torch.'],
    'mine' => ['🛤️', 'Rails', 'Old cart rails: a step from rail to rail rides the cart and burns no torch.'],
    'roamer' => ['🐾', 'Prowler', 'A prowler from the lair next door is walking about. Get next to it and it catches you; slip past for a bonus.'],
    'flooded' => ['💧', 'Flooded', 'Water lies everywhere down here: wading costs extra.'],
    'plain' => ['⛰️', 'Rough going', 'Only the ground itself fights you here.'],
];
/** One line of mood text per delve (the log when you go in, the chip's title). */
const DV_MOOD_LINE = [
    'beaverdam-tunnels' => 'The beavers flooded half their tunnels. Cold water at every turn.',
    'jaguar-root-caves' => 'Glowcaps sprout on the jungle roots and light the way for free.',
    'mangrove-root-maze' => 'Something from the Hurricane Crab’s lair scuttles the root paths. Keep out of its reach.',
    'anaconda-hollows' => 'The creek runs through every hollow. Wading is slow.',
    'sea-cave-smugglers-run' => 'The tide is in. Rock pools fill the smugglers’ caves.',
    'pirate-gull-grottoes' => 'Glowcaps cling to the grotto walls where the gulls do not reach.',
    'salt-mine-galleries' => 'The miners left their rails. Ride the carts along them.',
    'rose-red-canyon-city' => 'A scarab from the tomb next door rolls along the carved streets.',
    'the-canopy-bridges' => 'A silver spider from the hollow tree walks the bridges. Do not get caught.',
    'fynbos-fire-trails' => 'Embers still glow under the shrubs. Mind your feet.',
    'snowleopard-ledges' => 'Old ore-cart rails run along the ledges. Ride them.',
    'the-long-wall-walk' => 'A jade dragonfly from the oasis patrols the wall.',
    'firefly-caves' => 'Glowcaps grow among the fireflies. Their light is free.',
    'the-red-rock-songlines' => 'Soft sand drifts over the old song paths.',
    'hollow-peak' => 'The long-gone miners left their rails all the way down.',
];
/** Which mood characters a delve's floors may use. */
const DV_MOOD_CHARS = ['grotto' => 'G', 'mine' => '=', 'roamer' => 'Rr'];

/** The mood of a delve ('plain' when it has none). */
function dv_mood(string $slug): string
{
    return DV_MOOD[$slug] ?? 'plain';
}

/** Is (x,y) lit by a glowcap (a G on it or on one of its 8 neighbours)? */
function dv_glow_lit(array $map, int $x, int $y): bool
{
    for ($dy = -1; $dy <= 1; $dy++) for ($dx = -1; $dx <= 1; $dx++) if (tm_tile($map, $x + $dx, $y + $dy) === 'G') return true;
    return false;
}

/** Torch cost of the step (fx,fy) -> (tx,ty) with the mood rules: hazard 2, rail to rail 0, glowcap-lit 0, else 1. $moods false = the plain rule. */
function dv_step_cost_at(array $map, int $fx, int $fy, int $tx, int $ty, bool $moods = true): int
{
    $t = tm_tile($map, $tx, $ty);
    if (!$moods || $t === 'W') return dv_step_cost($t);
    if ($t === '=' && tm_tile($map, $fx, $fy) === '=') return 0;
    return dv_glow_lit($map, $tx, $ty) ? 0 : 1;
}

/**
 * The prowler's beat: R and the r tiles, in walking order from R. Returns null when the floor has no R, ['bad' => why] when the beat is broken,
 * else ['p' => [[x, y], ...], 'loop' => bool]. A line is walked there and back, a loop (its last tile next to R) round and round.
 */
function dv_roamer_chain(array $map): ?array
{
    $cells = [];
    $start = null;
    foreach ($map['t'] as $y => $row) {
        for ($x = 0, $n = strlen($row); $x < $n; $x++) {
            if ($row[$x] === 'R') { if ($start !== null) return ['bad' => 'more than one R']; $start = [$x, $y]; }
            if ($row[$x] === 'R' || $row[$x] === 'r') $cells[$x . ',' . $y] = [$x, $y];
        }
    }
    if ($start === null) return $cells ? ['bad' => 'r tiles without an R'] : null;
    $nb = function (array $c) use ($cells): array {
        $o = [];
        foreach ([[1, 0], [-1, 0], [0, 1], [0, -1]] as [$dx, $dy]) if (isset($cells[($c[0] + $dx) . ',' . ($c[1] + $dy)])) $o[] = [$c[0] + $dx, $c[1] + $dy];
        return $o;
    };
    foreach ($cells as $c) if (count($nb($c)) > 2) return ['bad' => 'the beat forks at ' . $c[0] . ',' . $c[1]];
    $order = [$start];
    $in = [$start[0] . ',' . $start[1] => true];
    for ($cur = $start; ;) {
        $next = null;
        foreach ($nb($cur) as $c) if (!isset($in[$c[0] . ',' . $c[1]])) { $next = $c; break; }
        if ($next === null) break;
        $order[] = $next;
        $in[$next[0] . ',' . $next[1]] = true;
        $cur = $next;
    }
    if (count($order) !== count($cells)) return ['bad' => count($nb($start)) === 2 ? 'R must be at an end of its beat' : 'the beat is not one line from R'];
    if (count($order) < 3) return ['bad' => 'the beat is shorter than 3 tiles'];
    $last = end($order);
    $loop = count($order) >= 4 && abs($last[0] - $start[0]) + abs($last[1] - $start[1]) === 1;
    if (count($nb($start)) === 2 && !$loop) return ['bad' => 'R must be at an end of its beat'];
    return ['p' => $order, 'loop' => $loop];
}

/** Where the prowler stands after $k of your steps. */
function dv_roamer_at(array $chain, int $k): array
{
    $p = $chain['p'];
    $n = count($p);
    if ($n < 2) return $p[0];
    if ($chain['loop']) return $p[$k % $n];
    $period = 2 * ($n - 1);
    $i = $k % $period;
    return $p[$i < $n ? $i : $period - $i];
}

/** Parse floor text. Returns ['floors' => [key => floor], 'errors' => [strings]]. A floor is not linted here (see dv_floor_lint). */
function dv_floor_parse(string $text): array
{
    $floors = [];
    $errors = [];
    $cur = null;
    $flush = function () use (&$cur, &$floors, &$errors) {
        if ($cur === null) return;
        $key = $cur['key'];
        if (isset($floors[$key])) { $errors[] = $key . ': duplicate name'; $cur = null; return; }
        $cur['map'] = tm_parse($cur['rows']);
        $floors[$key] = $cur;
        $cur = null;
    };
    foreach (preg_split('/\r\n|\n|\r/', $text) as $line) {
        $line = rtrim($line);
        if ($line === '' || ($line[0] === '#' && ($line === '#' || $line[1] === ' '))) continue;
        if ($line[0] === '@') {
            $flush();
            $key = trim(substr($line, 1));
            if (!preg_match('~^([a-z0-9-]+)/([a-z0-9_-]+)$~', $key, $m)) { $errors[] = 'bad floor header ' . $line; continue; }
            $cur = ['key' => $key, 'slug' => $m[1], 'name' => $m[2], 'tier' => '', 'rule' => '', 'sig' => false, 'for' => ['fight', 'treasure', 'mystery', 'puzzle'], 'title' => '', 'rows' => []];
            continue;
        }
        if ($cur === null) { $errors[] = 'text outside a floor: ' . $line; continue; }
        if (preg_match('/^(tier|rule|sig|for|title):\s*(.*)$/', $line, $m)) {
            $v = trim($m[2]);
            if ($m[1] === 'sig') $cur['sig'] = in_array(strtolower($v), ['yes', '1', 'true'], true);
            elseif ($m[1] === 'for') $cur['for'] = array_values(array_filter(array_map('trim', explode(',', $v)), fn($x) => $x !== ''));
            else $cur[$m[1]] = $v;
            continue;
        }
        $cur['rows'][] = $line;
    }
    $flush();
    return ['floors' => $floors, 'errors' => $errors];
}

/** Every [x, y] holding a character, from a parsed map. */
function dv_find_all(array $map, string $ch): array
{
    $out = [];
    foreach ($map['t'] as $y => $row) {
        for ($x = 0, $n = strlen($row); $x < $n; $x++) if ($row[$x] === $ch) $out[] = [$x, $y];
    }
    return $out;
}

/** Digits 1-9 as finds: [[x, y], ...]. */
function dv_finds(array $map): array
{
    $out = [];
    foreach ($map['t'] as $y => $row) {
        for ($x = 0, $n = strlen($row); $x < $n; $x++) if ($row[$x] >= '1' && $row[$x] <= '9') $out[] = [$x, $y];
    }
    return $out;
}

/** The hazard of a delve: [icon, name, tint]. */
function dv_hazard(string $slug): array
{
    return DV_HAZARD[$slug] ?? DV_HAZARD_ANY;
}

/** The effect of a delve's hazard at a danger level: ['kind' => 'hp'|'torch', 'n' => amount a tile, 'line' => log line]. */
function dv_hazard_fx(string $slug, int $level = 1): array
{
    [$kind, $n, $line] = DV_HAZARD_FX[$slug] ?? DV_HAZARD_FX_ANY;
    return ['kind' => $kind, 'n' => $n + intdiv(max(0, $level - 1), 8), 'line' => $line];
}

/** Torch cost of stepping onto a tile. */
function dv_step_cost(string $tile): int
{
    return $tile === 'W' ? DV_HAZARD_COST : 1;
}

/** Cheapest torch cost from (sx,sy) to every reachable tile (Dijkstra, tiny weights). $doorOpen false = D is a wall. Returns [y * w + x => cost]. */
function dv_costs(array $map, int $sx, int $sy, bool $doorOpen): array
{
    $w = $map['w'];
    $gate = fn(int $x, int $y, string $t) => $doorOpen || $t !== 'D';
    $dist = [$sy * $w + $sx => 0];
    $todo = [$sy * $w + $sx => 0];
    while ($todo) {
        asort($todo);
        $cur = array_key_first($todo);
        unset($todo[$cur]);
        $cx = $cur % $w;
        $cy = intdiv($cur, $w);
        foreach ([[1, 0], [-1, 0], [0, 1], [0, -1]] as [$dx, $dy]) {
            $nx = $cx + $dx;
            $ny = $cy + $dy;
            if (!tm_walkable($map, $nx, $ny, $gate)) continue;
            $k = $ny * $w + $nx;
            $c = $dist[$cur] + dv_step_cost_at($map, $cx, $cy, $nx, $ny);
            if (!isset($dist[$k]) || $c < $dist[$k]) { $dist[$k] = $c; $todo[$k] = $c; }
        }
    }
    return $dist;
}

/** A rough walk to take everything: nearest-next over finds, key, door and chest, then the guardian (boss floors) and the exit. */
function dv_tour_cost(array $map): int
{
    $stops = [];
    foreach (dv_finds($map) as $p) $stops[] = $p;
    foreach (['K', 'D', 'M', 'C'] as $ch) foreach (dv_find_all($map, $ch) as $p) $stops[] = $p;
    $boss = dv_find_all($map, 'B');
    $end = dv_find_all($map, 'E');
    [$x, $y] = $map['entry'];
    $total = 0;
    $door = dv_find_all($map, 'D');
    $open = !$door;   // the door counts as open once the key is picked up
    while ($stops) {
        $d = dv_costs($map, $x, $y, $open);
        $best = null;
        foreach ($stops as $i => [$sx, $sy]) {
            $k = $sy * $map['w'] + $sx;
            if (!isset($d[$k])) continue;
            if ($best === null || $d[$k] < $best[1]) $best = [$i, $d[$k]];
        }
        if ($best === null) { if (!$open) { $open = true; continue; } break; }
        [$x, $y] = $stops[$best[0]];
        $total += $best[1];
        if ($map['t'][$y][$x] === 'K') $open = true;
        array_splice($stops, $best[0], 1);
    }
    $d = dv_costs($map, $x, $y, true);
    foreach (array_merge($boss, $end) as [$tx, $ty]) { $k = $ty * $map['w'] + $tx; $total += $d[$k] ?? 0; [$x, $y] = [$tx, $ty]; $d = dv_costs($map, $x, $y, true); }
    return $total;
}

/** Lint one parsed floor. Returns a list of problems ([] = fine). */
function dv_floor_lint(array $f): array
{
    $bad = [];
    if (!isset(DV_TIERS[$f['tier']])) return ['tier must be small, standard or large'];
    $size = DV_TIERS[$f['tier']];
    $map = $f['map'];
    if (trim($f['rule']) === '') $bad[] = 'no rule line';
    if (strlen($f['rule']) > 140) $bad[] = 'rule line over 140 characters';
    if (strpos($f['rule'], '—') !== false || strpos($f['rule'], '–') !== false) $bad[] = 'rule line has a dash (use commas or periods)';
    foreach ($f['for'] as $k) if (!in_array($k, DV_FOR, true)) $bad[] = 'unknown node kind ' . $k;
    if (!$f['for']) $bad[] = 'for: is empty';
    $boss = in_array('boss', $f['for'], true);
    if ($boss && count($f['for']) > 1) $bad[] = 'a boss floor is for boss only';
    if ($f['tier'] === 'large' && array_diff($f['for'], ['treasure', 'boss'])) $bad[] = 'large floors are for treasure and boss only';
    if ($map['w'] !== $size || $map['h'] !== $size) return array_merge($bad, ['must be ' . $size . 'x' . $size . ' for ' . $f['tier'] . ', is ' . $map['w'] . 'x' . $map['h']]);
    foreach ($map['t'] as $y => $row) {
        if (strlen($f['rows'][$y] ?? '') !== $size) { $bad[] = 'row ' . ($y + 1) . ' is not ' . $size . ' wide'; continue; }
        for ($x = 0; $x < $size; $x++) {
            $c = $row[$x];
            if (strpos(DV_ROWCHARS, $c) === false) $bad[] = 'bad character "' . $c . '" at ' . $x . ',' . $y;
            if (($x === 0 || $y === 0 || $x === $size - 1 || $y === $size - 1) && $c !== '#') $bad[] = 'edge must be wall at ' . $x . ',' . $y;
        }
    }
    if ($bad) return array_values(array_unique($bad));
    $count = fn(string $ch) => count(dv_find_all($map, $ch));
    if ($count('S') !== 1) $bad[] = 'need exactly one S';
    if ($boss) {
        if ($count('B') !== 1) $bad[] = 'a boss floor needs exactly one B';
        if ($count('C') !== 1) $bad[] = 'a boss floor needs exactly one C';
        if ($count('E') !== 0) $bad[] = 'a boss floor has no E';
    } else {
        if ($count('E') !== 1) $bad[] = 'need exactly one E';
        if ($count('B') !== 0) $bad[] = 'B is for boss floors';
    }
    if ($count('K') > 1 || $count('D') > 1) $bad[] = 'at most one key and one door';
    if (($count('K') > 0) !== ($count('D') > 0)) $bad[] = 'key and door come together';
    if ($count('M') > 1) $bad[] = 'at most one shrine';
    $moodCh = DV_MOOD_CHARS[dv_mood((string)($f['slug'] ?? ''))] ?? '';
    foreach (['G' => 'glowcaps', '=' => 'rails', 'R' => 'a prowler', 'r' => 'a prowler'] as $ch => $what) {
        if ($count($ch) && strpos($moodCh, $ch) === false) $bad[] = $what . ' (' . $ch . ') only in a delve of that mood';
    }
    if (($rc = dv_roamer_chain($map)) !== null) {
        if (isset($rc['bad'])) $bad[] = 'prowler: ' . $rc['bad'];
        elseif ($map['entry']) foreach ($rc['p'] as [$rx, $ry]) if (abs($rx - $map['entry'][0]) + abs($ry - $map['entry'][1]) <= 2) { $bad[] = 'prowler beat too close to the way in'; break; }
    }
    if (count(dv_finds($map)) > DV_MAX_FINDS) $bad[] = 'more than ' . DV_MAX_FINDS . ' finds';
    if (in_array('treasure', $f['for'], true) && $count('C') + count(dv_finds($map)) < 2) $bad[] = 'a treasure floor needs at least 2 chests or finds';
    if ($bad || !$map['entry']) return $bad ?: ['no S'];
    [$sx, $sy] = $map['entry'];
    $w = $map['w'];
    $shut = dv_costs($map, $sx, $sy, false);
    foreach (dv_find_all($map, 'K') as [$kx, $ky]) if (!isset($shut[$ky * $w + $kx])) $bad[] = 'key is behind the door (or cut off)';
    $open = dv_costs($map, $sx, $sy, true);
    for ($y = 0; $y < $size; $y++) {
        for ($x = 0; $x < $size; $x++) {
            if ($map['t'][$y][$x] !== '#' && !isset($open[$y * $w + $x])) { $bad[] = 'floor cut off at ' . $x . ',' . $y; break 2; }
        }
    }
    if ($bad) return $bad;
    $tour = dv_tour_cost($map);
    $limit = (int)floor(DV_TORCH[$f['tier']] * DV_TORCH_SLACK);
    if ($tour > $limit) $bad[] = 'takes about ' . $tour . ' torch steps, over ' . $limit;
    return $bad;
}

/** Parse + lint a text. Returns ['floors' => valid ones, 'problems' => [key => [..]]]. */
function dv_floors_from_text(string $text): array
{
    $p = dv_floor_parse($text);
    $problems = [];
    foreach ($p['errors'] as $e) $problems['(file)'][] = $e;
    $ok = [];
    foreach ($p['floors'] as $key => $f) {
        $b = dv_floor_lint($f);
        if ($b) $problems[$key] = $b; else $ok[$key] = $f;
    }
    return ['floors' => $ok, 'problems' => $problems];
}

/** The floors of includes/data/delve_floors.txt that pass the lint: key => floor. A broken floor is left out (the generator takes over). */
function dv_floors(): array
{
    static $all = null;
    if ($all !== null) return $all;
    $path = __DIR__ . '/data/delve_floors.txt';
    return $all = is_file($path) ? dv_floors_from_text((string)file_get_contents($path))['floors'] : [];
}

/** The pool of a delve, optionally one tier and one node kind: key => floor, sorted by key (stable). */
function dv_pool(string $slug, ?string $tier = null, ?string $kind = null, ?array $all = null): array
{
    $all = $all ?? dv_floors();
    $out = [];
    foreach ($all as $key => $f) {
        if ($f['slug'] !== $slug) continue;
        if ($tier !== null && $f['tier'] !== $tier) continue;
        if ($kind !== null && !in_array($kind, $f['for'], true)) continue;
        $out[$key] = $f;
    }
    ksort($out);
    return $out;
}
