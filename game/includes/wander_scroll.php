<?php
declare(strict_types=1);
/**
 * 2.9.81: the wander scroll. "Off the path near <village>" is drawn as a real scroll of parchment between two rollers: the steps out from the road
 * are inked on it as the gnome walks, the rest is still rolled up. It replaced the ring map (the hoop) on adventure.php.
 *
 * The world is underground: a cave roof along the top (roots, stalactites, crystals, ice or coral, per region), glowing lichen, underground lakes.
 * Every region (14) has its own dressing: a class rg-<code> on the scroll sets the parchment, ink, roller wood and caps (assets/wander-scroll.css);
 * WANDER_REGIONS below picks its ground (a real trail ground picture), glyphs (trail/obj), landmarks, creatures ('here be ...', mini/) and lake.
 *
 * Everything works without JavaScript: the forms are ordinary POST forms and the page is drawn in its end state. assets/wander-scroll.js only
 * animates the move that was just made (data-move, data-from, data-found, set from $_SESSION['wander_move'] by adventure.php), with CSS transforms.
 * The page has a strict CSP (no style attributes): every position is a class. Cells (steps) are .wc-N (--c), the depth is .wd-N (--d) on the scroll.
 */

require_once __DIR__ . '/explore.php';

/** Cells and depths that have a class in wander-scroll.css (.wc-0 … .wc-64, .wd-0 … .wd-64). Deeper than that is drawn at 64 (only the picture). */
const WANDER_CELLS = 64;

/**
 * Per region: ground = trail/ground/<route>-<section>-r.png (drawn with its tree row cut off and mirrored to tile), glyphs and landmarks = trail/obj,
 * creatures = [mini/mini-<slug>.png, what the map calls them], lake = the underground lake along the bottom (coast, island and wetland regions),
 * roof = the cave roof's shape (roots, stal, ice, crystal, coral) and colour, cap = the roller caps' shape, bamboo = striped rollers.
 */
const WANDER_REGIONS = [
    'NA'   => ['ground' => '314-2', 'glyphs' => ['x-maple-0', 'x-bigshroom-1', 'x-glowrock-2', 'boulder-moss-0'], 'lm' => ['lm-coast-the-shell-heap', 'lm-coast-the-stranded-rowboat'], 'cr' => [['shore-crab', 'shore crabs'], ['echo-bat', 'echo bats']], 'lake' => 'the Mirrorlake shingle', 'roof' => ['roots', '#3a2414'], 'cap' => 'brass'],
    'CA'   => ['ground' => '324-2', 'glyphs' => ['x-bigshroom-6', 'x-tree-2-moss', 'x-reeds-2', 'x-glowrock-1'], 'lm' => ['lm-rainforest-the-orchid-tree'], 'cr' => [['jade-jaguar', 'jade jaguars'], ['poison-dart-frog', 'dart frogs']], 'lake' => '', 'roof' => ['roots', '#24341a'], 'cap' => 'stone'],
    'CB'   => ['ground' => '243-2', 'glyphs' => ['x-palm-1', 'x-palm-4', 'x-driftwood-2', 'x-glowrock-4'], 'lm' => ['lm-island-the-tide-cave', 'lm-island-the-reef-shallows'], 'cr' => [['coconut-crab-titan', 'coconut crabs'], ['reef-turtle', 'reef turtles']], 'lake' => 'the Sunken Lagoon', 'roof' => ['coral', '#e0785e'], 'cap' => 'coral', 'bamboo' => true],
    'SA'   => ['ground' => '250-2', 'glyphs' => ['x-crag-1', 'x-cairn-0', 'x-tree-3-moss'], 'lm' => ['lm-mountain-the-rope-bridge'], 'cr' => [['emerald-python', 'emerald pythons'], ['giant-anteater', 'anteaters']], 'lake' => '', 'roof' => ['stal', '#4a4038'], 'cap' => 'stone'],
    'NWE'  => ['ground' => '358-1', 'glyphs' => ['x-icicle-2', 'boulder-snow-1', 'x-darkpine-2'], 'lm' => ['lm-tundra-the-frozen-stream'], 'cr' => [['will-o-wisp', 'will-o-wisps'], ['tawny-owl', 'tawny owls']], 'lake' => '', 'roof' => ['ice', '#b8dcf0'], 'cap' => 'ice'],
    'SE'   => ['ground' => '258-1', 'glyphs' => ['x-sandrock-2', 'x-driftwood-4', 'x-starstone-1'], 'lm' => ['lm-coast-the-tide-pool-steps'], 'cr' => [['sea-otter-bandit', 'otter bandits'], ['cliff-ram', 'cliff rams']], 'lake' => 'the Olive Deep', 'roof' => ['stal', '#d8ccb0'], 'cap' => 'bone'],
    'EE'   => ['ground' => '263-2', 'glyphs' => ['x-birch-2', 'x-haybale-1', 'x-bramble-3'], 'lm' => ['lm-grassland-the-shepherd-s-wall'], 'cr' => [['frost-hare', 'frost hares'], ['wolverine', 'wolverines']], 'lake' => '', 'roof' => ['roots', '#5a4a3a'], 'cap' => 'stone'],
    'MENA' => ['ground' => '402-2', 'glyphs' => ['x-drydune-2', 'x-sandrock-1', 'x-dunetuft-3', 'x-tent-2'], 'lm' => ['lm-desert-the-red-rock-arch', 'lm-desert-the-mirage-pool'], 'cr' => [['dune-scorpion', 'dune scorpions'], ['dust-sidewinder', 'sidewinders']], 'lake' => 'the Salt Sea shore', 'roof' => ['crystal', '#f4efe0'], 'cap' => 'brass'],
    'WCA'  => ['ground' => '413-2', 'glyphs' => ['x-tree-4-moss', 'x-tree-1-moss', 'x-bigshroom-1', 'x-reeds-4'], 'lm' => ['lm-rainforest-the-fallen-giant', 'lm-rainforest-the-vine-bridge'], 'cr' => [['mischief-monkey', 'mischief monkeys'], ['orb-spider', 'orb spiders']], 'lake' => '', 'roof' => ['roots', '#2a4a1a'], 'cap' => 'root'],
    'ESA'  => ['ground' => '283-1', 'glyphs' => ['x-drybush-2', 'x-dryreeds-1', 'x-sandrock-4'], 'lm' => ['lm-grassland-the-wind-combed-meadow'], 'cr' => [['savanna-hyena', 'hyenas'], ['honey-badger-brute', 'honey badgers']], 'lake' => '', 'roof' => ['stal', '#8a5a2a'], 'cap' => 'bone'],
    'CSA'  => ['ground' => '436-2', 'glyphs' => ['x-crag-3', 'x-cairn-5', 'x-glowrock-6', 'x-darkpine-4'], 'lm' => ['lm-mountain-the-cairn-pass', 'lm-mountain-the-goat-ledge'], 'cr' => [['thunder-yak', 'thunder yaks'], ['cloud-leopard', 'cloud leopards']], 'lake' => '', 'roof' => ['crystal', '#9a6ad0'], 'cap' => 'crystal'],
    'EA'   => ['ground' => '444-2', 'glyphs' => ['x-tree-2-gold', 'x-bigshroom-6', 'x-lamp-3'], 'lm' => ['lm-forest-the-lantern-branch'], 'cr' => [['paper-wasp', 'paper wasps'], ['crystal-weaver', 'crystal weavers']], 'lake' => '', 'roof' => ['roots', '#d08aa0'], 'cap' => 'brass'],
    'SEA'  => ['ground' => '295-2', 'glyphs' => ['x-reeds-1', 'x-tree-5-moss', 'x-lamp-1'], 'lm' => ['lm-wetland-the-stilt-house'], 'cr' => [['delta-gharial', 'gharials'], ['spice-monitor', 'monitor lizards']], 'lake' => 'the Monsoon Mere', 'roof' => ['roots', '#2a4a2a'], 'cap' => 'root'],
    'OC'   => ['ground' => '471-1', 'glyphs' => ['x-starstone-5', 'x-sandrock-6', 'x-driftwood-1', 'x-glowrock-3'], 'lm' => ['lm-island-the-reef-shallows', 'lm-island-the-lagoon-edge'], 'cr' => [['outback-dingo', 'dingoes'], ['reef-eel-lord', 'reef eels']], 'lake' => 'the Reef Lake', 'roof' => ['coral', '#f0806a'], 'cap' => 'coral'],
];

/** The region code of a road stop ('NA' when it has none, or one the scroll has no dressing for). */
function wander_region_code(array $from): string
{
    $code = (string)q_val('SELECT code FROM regions WHERE id = ?', [(int)($from['region_id'] ?? 0)]);
    return isset(WANDER_REGIONS[$code]) ? $code : 'NA';
}

/** A small deterministic random sequence (the prototype's LCG), so a region's cave roof looks the same on every page. */
function wander_rnd(int $seed): callable
{
    $s = $seed & 0x7fffffff;
    return function () use (&$s): float { $s = ($s * 1103515245 + 12345) & 0x7fffffff; return $s / 0x7fffffff; };
}

/** The cave roof for a region: one SVG symbol, two cells wide (320 x 48 units), repeated along the strip. */
function wander_roof_symbol(string $code): string
{
    [$kind, $fc] = WANDER_REGIONS[$code]['roof'];
    $r = wander_rnd(ord($code[0]) * 7 + 3 + strlen($code));
    $w = 320;
    $p = 'M0 0 H' . $w . ' V12';
    for ($x = $w; $x >= 0; $x -= 12) $p .= ' L' . $x . ' ' . (8 + (int)round($r() * 9));
    $p .= ' Z';
    $s = '<path d="' . $p . '" fill="#2a1e16"/><path d="' . $p . '" fill="none" stroke="#f0e6c8" stroke-opacity=".12" stroke-width="1"/>';
    $f = fn(float $v): string => (string)round($v, 1);
    for ($x = 4.0; $x < $w - 8; $x += 9 + $r() * 22) {
        $L = 14 + $r() * ($kind === 'roots' ? 26 : 22);
        $wd = 7 + $r() * 12;
        if ($kind === 'stal' || $kind === 'ice') {
            $s .= '<path d="M' . $f($x) . ' 6 L' . $f($x + $wd) . ' 6 L' . $f($x + $wd * .55) . ' ' . $f(6 + $L) . ' Z" fill="' . $fc . '" fill-opacity="' . ($kind === 'ice' ? '.85' : '.95') . '"/>'
                . '<path d="M' . $f($x + $wd * .3) . ' 7 L' . $f($x + $wd * .5) . ' ' . $f(4 + $L * .8) . '" stroke="' . ($kind === 'ice' ? '#fff' : '#fff0d2') . '" stroke-opacity="' . ($kind === 'ice' ? '1' : '.35') . '" stroke-width="1"/>';
        } elseif ($kind === 'crystal') {
            $q = $wd * .5;
            $s .= '<path d="M' . $f($x) . ' 6 L' . $f($x + $wd) . ' 6 L' . $f($x + $wd) . ' ' . $f(6 + $L * .6) . ' L' . $f($x + $q) . ' ' . $f(6 + $L) . ' L' . $f($x) . ' ' . $f(6 + $L * .6) . ' Z" fill="' . $fc . '" fill-opacity=".9" stroke="#281428" stroke-opacity=".5" stroke-width="1"/>'
                . '<path d="M' . $f($x + $q) . ' 7 V' . $f(4 + $L) . '" stroke="#fff" stroke-opacity=".7" stroke-width="1"/>';
        } elseif ($kind === 'roots') {
            $bx = $x + ($r() - .5) * 8;
            $s .= '<path d="M' . $f($x) . ' 6 C ' . $f($x + 4) . ' ' . $f(6 + $L * .4) . ', ' . $f($bx - 4) . ' ' . $f(6 + $L * .6) . ', ' . $f($bx) . ' ' . $f(6 + $L) . '" stroke="' . $fc . '" stroke-width="' . $f(1.5 + $r() * 2) . '" fill="none" stroke-linecap="round"/>';
            if ($r() < .4) $s .= '<path d="M' . $f(($x + $bx) / 2) . ' ' . $f(6 + $L * .5) . ' l' . $f(4 + $r() * 4) . ' ' . $f(3 + $r() * 5) . '" stroke="' . $fc . '" stroke-width="1.2" fill="none"/>';
        } else {   // coral
            $bx = $x + ($r() - .5) * 6;
            $m = ($x + $bx) / 2;
            $s .= '<path d="M' . $f($x) . ' 6 L' . $f($bx) . ' ' . $f(6 + $L) . ' M' . $f($m) . ' ' . $f(6 + $L * .45) . ' l' . $f(-5 - $r() * 3) . ' ' . $f(5 + $r() * 4) . ' M' . $f($m) . ' ' . $f(6 + $L * .6) . ' l' . $f(5 + $r() * 3) . ' ' . $f(4 + $r() * 4) . '" stroke="' . $fc . '" stroke-width="2.4" stroke-linecap="round" fill="none"/><circle cx="' . $f($bx) . '" cy="' . $f(6 + $L) . '" r="2.4" fill="' . $fc . '"/>';
        }
    }
    return '<symbol id="wsroof" viewBox="0 0 320 48">' . $s . '</symbol>';
}

/** The walked trail: two SVG symbols (odd and even step), one cell wide (160 x 60 units): a dotted line that zigzags, with footprints. */
function wander_trail_symbols(): string
{
    $o = '';
    foreach ([1 => -14, 0 => 12] as $odd => $dy) {
        $pts = [[0, 30], [80, 30 + $dy], [160, 30]];
        $s = '<polyline points="' . implode(' ', array_map(fn($p) => $p[0] . ',' . $p[1], $pts)) . '" fill="none" stroke="currentColor" stroke-width="1.5" stroke-dasharray="3 4" opacity=".55"/>';
        for ($i = 0; $i < 2; $i++) {
            [$x1, $y1] = $pts[$i];
            [$x2, $y2] = $pts[$i + 1];
            $len = hypot($x2 - $x1, $y2 - $y1);
            $n = (int)floor($len / 12);
            $a = round(rad2deg(atan2($y2 - $y1, $x2 - $x1)));
            for ($j = 1; $j < $n; $j++) {
                $t = $j / $n;
                $sg = $j % 2 ? 1 : -1;
                $cx = round($x1 + ($x2 - $x1) * $t - ($y2 - $y1) / $len * 3.5 * $sg, 1);
                $cy = round($y1 + ($y2 - $y1) * $t + ($x2 - $x1) / $len * 3.5 * $sg, 1);
                $s .= '<ellipse cx="' . $cx . '" cy="' . $cy . '" rx="3" ry="1.7" fill="currentColor" opacity=".8" transform="rotate(' . $a . ' ' . $cx . ' ' . $cy . ')"/>';
            }
        }
        $o .= '<symbol id="wstr' . $odd . '" viewBox="0 0 160 60">' . $s . '</symbol>';
    }
    return $o;
}

/** "here be" hatching and sketches on the paper still to come: the blank parchment's sketched outlines (one symbol, 640 units wide). */
function wander_sketch_symbol(): string
{
    $r = wander_rnd(11);
    $s = '';
    for ($i = 0; $i < 6; $i++) {
        $s .= '<ellipse cx="' . (int)($r() * 640) . '" cy="' . (int)(100 * (.25 + $r() * .55)) . '" rx="' . (int)(30 + $r() * 70) . '" ry="' . (int)(12 + $r() * 20) . '" fill="none" stroke="currentColor" stroke-width="1.2" stroke-dasharray="4 4"/>';
    }
    $edge = '';
    $x = 6;
    $rr = wander_rnd(7);
    for ($y = 0; $y <= 100; $y += 8) { $nx = 6 + (((int)($rr() * 5)) - 2) * 2; $edge .= $x . ',' . $y . ' ' . $nx . ',' . $y . ' '; $x = $nx; }
    return '<symbol id="wssk" viewBox="0 0 640 100" preserveAspectRatio="none">' . $s . '</symbol>'
        . '<symbol id="wsedge" viewBox="0 0 12 100" preserveAspectRatio="none"><polyline points="' . trim($edge) . '" fill="none" stroke="currentColor" stroke-width="2" vector-effect="non-scaling-stroke"/></symbol>';
}

/** <img> of a game picture under assets/img, '' when the file is missing (nothing broken is drawn). */
function wander_img(string $rel, string $cls, string $alt = '', int $w = 0, int $h = 0): string
{
    $p = art_path('assets/img/' . $rel);
    if ($p === '') return '';
    return '<img class="' . e($cls) . '" src="' . e(url($p)) . '" alt="' . e($alt) . '"' . ($w ? ' width="' . $w . '"' : '') . ($h ? ' height="' . $h . '"' : '') . ' decoding="async">';
}

/** A place name in two lines when it is long (the flags on the map). */
function wander_wrap2(string $n): string
{
    if (mb_strlen($n) < 15) return e($n);
    $w = explode(' ', $n);
    $a = '';
    $i = 0;
    while ($i < count($w) && mb_strlen($a . $w[$i]) < mb_strlen($n) / 2 + 2) $a .= ($a !== '' ? ' ' : '') . $w[$i++];
    return e($a) . '<br>' . e(implode(' ', array_slice($w, $i)));
}

/** The wax seals: one per place near the stop, found ones first (red seal with the place's picture), then a dotted '?' for each still hidden (never a name or kind). */
function wander_slots_html(array $rows, int $total, int $newId = 0): string
{
    $o = '<span class="ws-slots" role="img" aria-label="' . count($rows) . ' of ' . $total . ' places found">';
    foreach ($rows as $r) {
        $pic = $r['picture'] !== '' ? '<img class="ws-sp" src="' . e(url($r['picture'])) . '" alt="" decoding="async">' : wander_img('ico/ico-home.png', 'ws-sp ws-home pix');
        $o .= '<i class="ws-slot f' . ((int)$r['id'] === $newId ? ' new' : '') . '" title="' . e($r['name']) . '">' . $pic . '</i>';
    }
    for ($i = count($rows); $i < $total; $i++) $o .= '<i class="ws-slot q" title="Not found yet">?</i>';
    return $o . '</span>';
}

/** The parchment tag hung from the right roller: "Off the road near <village>: N of M places left to find", the seals, and a line. */
function wander_tag_html(string $spot, int $found, int $total, array $rows, int $newId = 0): string
{
    $left = $total - $found;
    if ($total > 0 && $left <= 0) {
        $line = '<span class="ws-allf">All ' . $total . ' places near ' . e($spot) . ' found ' . wander_img('ico/ico-check.png', 'ws-tick pix') . '</span>';
        $kp = 'Every hidden place here is on your map.';
    } elseif ($total === 0) {
        $line = 'No hidden places near here.';
        $kp = 'Wander on: the wilds still hold finds.';
    } else {
        $num = $newId ? '<span class="ws-flip go"><b class="o">' . ($left + 1) . '</b><b class="nn">' . $left . '</b></span>' : '<span class="ws-flip"><b class="nn">' . $left . '</b></span>';
        $line = '<b class="ws-left" data-left="' . $left . '">' . $num . '</b> of ' . $total . ' place' . ($total === 1 ? '' : 's') . ' left to find';
        $kp = 'Keep exploring: places can hide in any step.';
    }
    return '<i class="ws-cord" aria-hidden="true"></i><div class="ws-tag" data-found="' . $found . '" data-total="' . $total . '"><i class="ws-eyelet" aria-hidden="true"></i>' . (rw_on() ? '<h2 class="ws-spot">Hidden near here</h2>' : '<div class="ws-ey">Off the road near</div><h2 class="ws-spot">' . e($spot) . '</h2>')
        . '<div class="ws-ln">' . $line . '</div>' . ($total > 0 ? wander_slots_html($rows, $total, $newId) : '') . '<div class="ws-kp">' . $kp . '</div></div>';
}

/** One rail button as a real form (works without JavaScript). $cost: 'free', a number (energy) or '' (none). */
function wander_rail_form(string $do, string $icon, string $title, string $sub, string $cost, string $cls = '', bool $off = false, string $extra = ''): string
{
    $c = $cost === '' ? '' : ($cost === 'free' ? '<i class="ws-cost free">free</i>' : '<i class="ws-cost">' . (wander_img('ico/ico-lightning.png', 'pix', 'energy') ?: '⚡') . e($cost) . '</i>');
    return '<form method="post" action="' . e(url('adventure.php')) . '" class="ws-f ws-f-' . e($do) . '">' . csrf_field() . '<input type="hidden" name="do" value="' . e($do) . '">' . $extra
        . '<button class="ws-b ' . e($cls) . '"' . ($off ? ' disabled' : '') . '>' . (wander_img('ico/' . $icon, 'ws-ic pix') ?: '<span class="ws-ic"></span>')
        . '<span class="ws-tx"><b>' . e($title) . '</b><span class="ws-sl"><small>' . e($sub) . '</small>' . $c . '</span></span></button></form>';
}

/**
 * 2.9.81: the wander scroll for an explore expedition: the active one (the moves are its rail) or a finished one (back on the road: depth 0,
 * "Wander off" is the main action). $opt: 'mini' => true draws it small with no rail, tag or cards (beside an event card off the road),
 * 'more' => the notes HTML for the More box, 'latest' => the Latest line (plain text), 'warn' => a warning line for the slip, 'move' => the move just
 * made (['do', 'from', 'found'], adventure.php).
 */
function wander_scroll_html(array $u, array $exp, array $opt = []): string
{
    $from = q_one('SELECT * FROM locations WHERE id = ?', [(int)$exp['from_id']]);
    if (!$from) return '';
    $active = ($exp['status'] ?? '') === 'active';
    $mini = !empty($opt['mini']);
    $d = $active ? max(0, (int)$exp['depth']) : 0;
    $code = wander_region_code($from);
    $R = WANDER_REGIONS[$code];
    $spot = (string)$from['name'];
    $mv = (array)($opt['move'] ?? []);
    $mvFrom = isset($mv['from']) ? max(0, (int)$mv['from']) : $d;
    $newId = (int)($mv['found'] ?? 0);
    $lo = max(0, min($d, $mvFrom) - 7);
    $hi = min(WANDER_CELLS, max($d, $mvFrom) + 5);
    $cd = min($d, WANDER_CELLS);
    [$fCount, $fTotal, $fRows] = explore_places_left($u, (int)$from['id']);
    $trip = explore_found_list($exp);
    $tiers = [];
    for ($c = 0; $c <= $hi; $c++) $tiers[$c] = $c === 0 ? ['The road', 'road'] : explore_tier($c);
    $lvl = fn(int $c): int => explore_level($u, $c, $exp);
    $wet = $R['lake'] !== '';

    // the strip: everything that scrolls with the steps (cells $lo..$hi)
    $s = '<div class="ws-ground" aria-hidden="true">';
    for ($t = max(-1, intdiv($lo * 90, 960) - 1); $t <= min(15, intdiv(($hi + 2) * 200, 960) + 1); $t++) $s .= '<i class="ws-gt gt-' . ($t < 0 ? 'm1' : $t) . (($t & 1) ? ' mir' : '') . '"></i>';   // tiles of 960 px from cell 0, every other one mirrored so they join
    $s .= '</div>';
    for ($c = max(1, $lo); $c <= $hi; $c++) {
        $t = $tiers[$c][1];
        if (in_array($t, ['hard', 'wild', 'deep'], true)) $s .= '<i class="ws-hz ' . $t . ' wc-' . $c . '"></i>';
    }
    $G = $R['glyphs'];
    $gk = count($G);
    for ($c = max(1, $lo); $c <= $hi; $c++) {
        $s .= wander_img('trail/obj/' . $G[($c * 3) % $gk] . '.png', 'ws-g t pix wc-' . $c) . wander_img('trail/obj/' . $G[($c * 3 + 1) % $gk] . '.png', 'ws-g b pix wc-' . $c);
        $li = [2 => 0, 6 => 1, 8 => 2][$c % 9] ?? null;
        if ($li !== null && isset($R['lm'][$li])) $s .= wander_img('trail/obj/' . $R['lm'][$li] . '.png', 'ws-lm pix wc-' . $c . ($wet ? ' wet' : ''));
        if ($wet && $c % 3 === 1) $s .= '<span class="ws-lk wc-' . $c . '">' . e($R['lake']) . '</span>';
    }
    for ($c = $lo; $c <= $hi; $c++) {
        $h = crc32($code . $c);
        for ($k = 0; $k < 2; $k++) $s .= '<i class="ws-lc wc-' . $c . ' v' . (($h >> (4 * $k)) % 6) . '"></i>';
        if ($c >= 1) $s .= '<svg class="ws-tr wc-' . $c . '" aria-hidden="true" preserveAspectRatio="none"><use href="#wstr' . ($c % 2) . '"/></svg>';
        if ($c % 2 === 0) $s .= '<svg class="ws-roof wc-' . $c . '" aria-hidden="true" preserveAspectRatio="none"><use href="#wsroof"/></svg>';
    }
    if ($lo === 0) $s .= '<div class="ws-village wc-0">' . wander_img('ico/ico-home.png', 'pix') . e($spot) . '</div>';
    // flags: the places found on this trip, at the step they were found (up to three on one step)
    $per = [];
    $names = [];
    foreach ($trip as $f) $names[$f['id']] = null;
    if ($names) foreach (q('SELECT * FROM locations WHERE id IN (' . implode(',', array_map('intval', array_keys($names))) . ')')->fetchAll() as $l) $names[(int)$l['id']] = $l;
    foreach ($trip as $f) {
        $l = $names[$f['id']] ?? null;
        if (!$l || $f['d'] < $lo || $f['d'] > $hi) continue;
        $n = $per[$f['d']] = ($per[$f['d']] ?? 0) + 1;
        if ($n > 3) continue;
        $pic = explore_place_picture($l);
        $s .= '<div class="ws-flag wc-' . min($f['d'], WANDER_CELLS) . ' s' . $n . ($f['d'] === $d ? ' cur' : '') . ($f['id'] === $newId ? ' new' : '') . '"><i class="ws-pole"></i>'
            . ($pic !== '' ? '<img class="ws-fth" src="' . e(url($pic)) . '" alt="" decoding="async">' : wander_img('ico/ico-home.png', 'ws-fth ws-home pix'))
            . '<i class="ws-ring"></i><i class="ws-wax"></i><span class="ws-flab">' . wander_wrap2((string)$l['name']) . '</span></div>';
    }
    // the blank parchment still rolled out ahead (its ragged ink front is where the next step will be inked)
    $s .= '<div class="ws-cover" aria-hidden="true"><svg class="ws-sk" preserveAspectRatio="none"><use href="#wssk"/></svg><i class="ws-wet"></i><svg class="ws-edge" preserveAspectRatio="none"><use href="#wsedge"/></svg></div>';
    // on the blank paper: hatching where it turns wild or deep, a 'here be' sketch of a creature of this region, and a '?'
    $hn = '';
    for ($c = $d + 1; $c <= $hi; $c++) if (in_array($tiers[$c][1], ['wild', 'deep'], true)) $hn .= '<i class="ws-hatch ' . $tiers[$c][1] . ' wc-' . $c . '"></i>';
    if ($active && $d > 0 && $d + 1 <= WANDER_CELLS) {
        $cr = $R['cr'][$d % 2];
        $hn .= '<div class="ws-here wc-' . ($d + 1) . '">' . wander_img('mini/mini-' . $cr[0] . '.png', 'pix') . 'here be<br>' . e($cr[1]) . '</div>';
    }
    if ($d + 1 <= WANDER_CELLS) $hn .= '<span class="ws-q wc-' . ($d + 1) . '">?</span>';
    $s .= '<div class="ws-hint">' . $hn . '</div>';

    // the ruler under the map: a cell per step, coloured by its tier
    $ru = '';
    for ($c = $lo; $c <= $hi; $c++) {
        [$tn, $tk] = $tiers[$c];
        $ru .= '<span class="ws-cell ' . $tk . ' wc-' . $c . ($c === $d ? ' now' : '') . ($c > $d ? ' un' : '') . '">' . ($c === 0 ? 'Road' : $c . ' · ' . e($tk === 'deep' ? 'Deep' : $tn)) . '</span>';
    }

    // the moves: little ink strokes from the gnome, ending in the rail buttons' own icons
    $mvh = '';
    if ($active && $d > 0) {
        $mvh = '<div class="ws-mv" aria-hidden="true"><i class="ws-ar fwd"></i>' . wander_img('ico/wander-deeper.png', 'ws-mi fwd pix')
            . ($d > 1 ? '<i class="ws-ar bk"></i>' . wander_img('ico/wander-back.png', 'ws-mi bk pix') : '') . wander_img('ico/wander-roam.png', 'ws-mi rm pix') . '</div>';
    }
    require_once __DIR__ . '/gnome25.php';
    $g25 = gnome25_url($u, 'front');
    $gn = '<div class="ws-gn"><span class="ws-gw">' . ($g25 !== '' ? '<img class="pix g25" src="' . e($g25) . '" alt="Your gnome" width="512" height="80">' : wander_img('wander/gnome.png', 'pix', 'Your gnome', 64, 80)) . '</span></div>';

    // left roller: what is rolled up behind (the road); right: the steps still rolled up ahead
    $rlL = $d <= 0 ? (string)q_val('SELECT gnomish_name FROM regions WHERE code = ?', [$code]) : $spot . ', ' . $d . ' step' . ($d === 1 ? '' : 's') . ' back';
    $rlR = 'steps ' . ($d + 3) . '+ rolled up';
    $roll = fn(string $side, string $lab) => '<div class="ws-roll ' . $side . '" aria-hidden="true"><div class="ws-cyl' . (!empty($R['bamboo']) ? ' bamboo' : '') . '"><i class="ws-gr"></i><i class="ws-wrap"><i class="ws-gr"></i><span>' . e($lab) . '</span></i></div><i class="ws-cap t ' . $R['cap'] . '"></i><i class="ws-cap b ' . $R['cap'] . '"></i></div>';

    // the header chip
    $land = $active ? explore_land($exp) : (string)($from['landscape'] ?: 'grassland');
    $L = LANDSCAPES[$land] ?? ['🌱', 'Wilds'];
    [$tierName, $tierKey] = explore_tier(max(1, $d));
    if ($active && $d > 0) {
        $ico = in_array($land, ['coast', 'island', 'wetland'], true) ? wander_img('ico/ico-wave.png', 'pix') : '';
        $tico = wander_img('ico/wander-tier-' . (['gentle' => 'gentle', 'medium' => 'wild', 'hard' => 'dangerous', 'wild' => 'dangerous', 'deep' => 'deep'][$tierKey] ?? 'gentle') . '.png', 'pix');
        $chip = $ico . e($L[1]) . ' · <b>' . $d . '</b> step' . ($d === 1 ? '' : 's') . ' out · ' . $tico . e($tierName) . ' · danger level ' . (int)$exp['level'];
        if (rw_on()) $chip = '<b>' . $d . '</b> step' . ($d === 1 ? '' : 's') . ' out · ' . $tico . e($tierName) . ' · level ' . (int)$exp['level'];
        $title = 'Off the path near ' . e($spot);
    } else {
        $chip = wander_img('ico/ico-signpost.png', 'pix') . ($active ? 'At the edge of the road at' : 'On the road at') . ' <b>' . e($spot) . '</b>';
        $title = $active ? 'Off the path near ' . e($spot) : 'Back on the road at ' . e($spot);
    }

    $cls = 'wscroll rg-' . strtolower($code) . ' wd-' . $cd . ($mini ? ' mini' : '') . ($active ? '' : ' wroad') . ($d >= 1 ? ' t-' . $tierKey : '');
    $data = ' data-exp="' . (int)$exp['id'] . '" data-depth="' . $d . '"';
    if (!$mini && $mv) $data .= ' data-move="' . e((string)($mv['do'] ?? '')) . '" data-from="' . $mvFrom . '"' . ($newId ? ' data-found="' . $newId . '"' : '');
    $data .= ' data-left="' . ($fTotal - $fCount) . '" data-total="' . $fTotal . '"';
    $o = '<section class="' . $cls . '" id="' . ($mini ? 'wscrollmini' : 'wscroll') . '" aria-label="Your wander map"' . $data . '>';
    $o .= '<svg class="ws-defs" aria-hidden="true" width="0" height="0" focusable="false">' . wander_roof_symbol($code) . wander_trail_symbols() . wander_sketch_symbol() . '</svg>';
    $seek = '';
    if (!$mini && $active) { require_once __DIR__ . '/seek.php'; $seek = seek_chip($u, $exp); }
    $o .= '<div class="ws-head"><h1 class="ws-ttl">' . $title . '</h1>' . (rw_on() && $active && $d === 0 ? '' : '<p class="ws-chip status">' . $chip . '</p>') . $seek . '</div>';
    $o .= '<div class="ws-scroll"><i class="ws-shadow"></i><div class="ws-sheet"><div class="ws-paper"></div><i class="ws-curl l"></i><i class="ws-curl r"></i>'
        . '<div class="ws-win"><div class="ws-map">' . ($wet ? '<div class="ws-lake"></div>' : '') . '<div class="ws-strip">' . $s . '</div><i class="ws-vig"></i>' . $gn . $mvh . '</div>'
        . '<div class="ws-rulerw"><div class="ws-ruler">' . $ru . '</div></div><i class="ws-neat"></i>'
        . ($mini ? '' : wander_tag_html($spot, $fCount, $fTotal, $fRows, $newId))
        . '</div></div>' . $roll('l', $rlL) . $roll('r', $rlR) . '</div>';
    if ($mini) return $o . '</section>';

    // the Latest slip and the gold card of the place found on this trip (Visit it now)
    $latest = trim((string)preg_replace(['/^[^\p{L}\p{N}]+/u', '/\s*\([^()]*\)\s*$/u'], '', (string)($opt['latest'] ?? '')));   // the journal line without its leading emoji and its closing (+XP …) note: the slip is small
    $o .= '<div class="ws-slip" aria-live="polite">' . wander_img('ico/ico-pushpin.png', 'pix') . '<b>Latest:</b> ' . e($latest)
        . (($opt['warn'] ?? '') !== '' ? '<span class="ws-warn">' . e((string)$opt['warn']) . '</span>' : '') . '</div>';
    $sess = (int)($_SESSION['explore_found'] ?? 0);
    if ($active && $d > 0 && !$trip && $sess && ($sl = q_one('SELECT * FROM locations WHERE id = ?', [$sess]))) { $trip = [['id' => $sess, 'd' => $d]]; $names[$sess] = $sl; }   // a find this session knows of but the expedition does not list (a wander begun before 2.9.81): its card all the same
    if ($active && $d > 0 && $trip) {
        $last = end($trip);
        $l = $names[$last['id']] ?? null;
        if ($l) {
            $pic = explore_place_picture($l);
            $kind = ['village' => 'Village', 'haven' => 'Haven', 'wonder' => 'Wonder', 'delve' => 'Delve', 'lair' => 'Lair'][$l['kind']] ?? 'Place';
            $o .= '<div class="ws-card' . ($last['id'] === $newId ? ' new' : '') . '">'
                . ($pic !== '' ? '<img class="ws-thumb" src="' . e(url($pic)) . '" alt="" decoding="async">' : wander_img('ico/ico-home.png', 'ws-thumb ws-home pix'))
                . '<span class="ws-ft"><b>' . e((string)$l['name']) . '</b><small>' . $kind . ' · step ' . $last['d'] . (count($trip) > 1 ? ' · ' . count($trip) . ' pinned this trip' : ' · on your map') . '</small></span>'
                . ($sess === (int)$l['id'] ? '<form method="post" action="' . e(url('adventure.php')) . '" class="ws-f ws-f-visit">' . csrf_field() . '<input type="hidden" name="do" value="visit"><input type="hidden" name="place" value="' . (int)$l['id'] . '">'
                    . '<button class="ws-b ws-visit" aria-label="Visit ' . e((string)$l['name']) . ' now">' . wander_img('ico/wander-visit.png', 'ws-ic pix') . '<b>Visit</b></button></form>' : '')
                . '</div>';
        }
    }

    // the rail, in map order: road, back, keep exploring, deeper; then Gather and More
    $tn = fn(int $c): string => $c <= 0 ? 'The road' : explore_tier($c)[0];
    $at = fn(int $c): string => rw_on() ? 'level ' . $lvl($c) : $tn($c) . ' · danger ' . $lvl($c);
    $o .= '<nav class="ws-rail" aria-label="Wander moves">';
    if ($active) {
        $o .= wander_rail_form('return', 'wander-return.png', rw_on() ? 'To the road' : 'Head to the road', rw_on() ? 'keep all' : 'keep everything', 'free', 'road');
        $o .= wander_rail_form('back', 'wander-back.png', 'Step back', $d <= 1 ? 'next is the road' : $at($d - 1), $d <= 1 ? '' : '1', 'back', $d <= 1);
        $o .= wander_rail_form('roam', 'wander-roam.png', 'Keep exploring', $d < 1 ? 'step off first' : $at($d), $d < 1 ? '' : '1', 'roam', $d < 1);
        $o .= wander_rail_form('deeper', 'wander-deeper.png', 'Go deeper', $at($d + 1), '1', 'primary deeper');
        $o .= $d >= 1 ? '<a class="ws-b stack gather" data-pop="hubpop-wgather" href="' . e(url('adventure.php?g=1')) . '">' . wander_img('ico/ico-basket.png', 'ws-ic pix') . '<b>' . (rw_on() ? 'Gather' : 'Gather here') . '</b></a>'
            : '<span class="ws-b stack gather" aria-disabled="true">' . wander_img('ico/ico-basket.png', 'ws-ic pix') . '<b>' . (rw_on() ? 'Gather' : 'Gather here') . '</b></span>';
    } else {
        $o .= wander_rail_form('return', 'wander-return.png', 'Head to the road', 'you’re on the road', '', 'road', true);
        $o .= wander_rail_form('back', 'wander-back.png', 'Step back', 'on the road', '', 'back', true);
        $o .= wander_rail_form('roam', 'wander-roam.png', 'Keep exploring', 'step off first', '', 'roam', true);
        $o .= wander_rail_form('explore', 'wander-deeper.png', 'Wander off', $tn(1) . ' · danger ' . explore_level($u, 1, ['from_id' => $from['id']]), '1', 'primary deeper');
        $o .= '<a class="ws-b stack gather" href="' . e(url('world.php')) . '">' . wander_img('ico/ico-compass.png', 'ws-ic pix') . '<b>Look around</b></a>';
    }
    $o .= '<a class="ws-b stack more" data-pop="hubpop-wmore" href="' . e(url('adventure.php?m=1')) . '">' . wander_img('ico/ico-book-open.png', 'ws-ic pix') . '<b>' . (rw_on() ? 'Journal' : 'More') . '</b></a>';
    $o .= '</nav>';
    return $o . '</section>';
}
