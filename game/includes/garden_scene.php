<?php
declare(strict_types=1);

/*
 * The garden as one full-screen scene (rework_on + garden5_on): turf, beds, buildings and decor in plots of 6 x 6 cells, two plots to a view.
 * garden.php prints g5_page(); assets/garden5.js then talks to garden_api.php and patches the beds it changed. g5_bed_html() has a twin in garden5.js
 * (bedHtml): change both. Anything that moves or appears (buildings, decor, cleared ground) is redrawn by the server: garden.php?part=scene.
 * No inline styles (CSP): cells are placed by the classes cx/cy/cw/ch of assets/garden5.css.
 */

const G5_SIDE = 6;
const G5_LAMPS = [2 => 'Maplewold', 3 => 'Mistmoor', 4 => 'Sunsprinkle'];   // the lamp that opens each plot
/** Footprints on the scene: building => [width, height]. */
const G5_FOOT = ['kitchen' => [3, 2], 'greenhouse' => [2, 2], 'tool_shed' => [2, 1], 'tailor' => [2, 1], 'root_cellar' => [2, 1], 'frog_pond' => [2, 1], 'tortoise_run' => [2, 1], 'quail_coop' => [2, 1]];
/** What grows on a closed plot: [picture, x, y, size class]. */
const G5_WILD = [
    ['x-tree-3-moss', 1, 0, 'big'], ['x-tree-0-leaf', 5, 0, 'big'], ['x-bramble-1', 3, 0, ''], ['x-bramble-5', 0, 1, ''], ['x-boulder-1-1', 2, 1, ''], ['x-birch-3', 4, 1, 'big'],
    ['x-sticks-2', 5, 2, ''], ['x-bramble-6', 1, 2, ''], ['x-bramble-2', 0, 3, ''], ['x-tree-6-leaf', 5, 3, 'big'], ['x-boulder-4-1', 4, 3, ''], ['x-bramble-4', 1, 4, ''],
    ['x-berry-3', 4, 4, ''], ['x-bramble-0', 0, 5, ''], ['x-tree-0-moss', 1, 5, 'big'], ['x-berry-5', 2, 5, ''], ['x-boulder-0-1', 3, 5, ''], ['x-bramble-7', 5, 5, ''],
];

const G5_DECOR_LEVEL = 2;   // garden level from which Hedge & Hearth delivers
/** What the reach ring of a held piece says, by YARD_BONUSES key: [cells it reaches, words]. The barrel serves its whole plot. */
const G5_REACH = ['hive' => [2, 'Good neighbours count at the corners too'], 'barrel' => [6, 'Beds stay wet for 3 sleeps'], 'shade' => [1, 'Beds stay wet a sleep longer'], 'hedge' => [1, 'Keeps pests off'],
    'birds' => [2, 'Birds keep pests off'], 'path' => [1, 'Rainroot crops give 1 more'], 'lodge' => [2, 'Keeps pests off, with a ladybird in it'], 'pond' => [3, 'Keeps pests off, with a frog in it'], 'bush' => [2, 'Flowers give 1 more, with a butterfly in it']];

function g5_img(string $rel, string $cls = ''): string
{
    return '<img' . ($cls !== '' ? ' class="' . $cls . '"' : '') . ' src="' . e(url('assets/img/' . $rel)) . '" alt="" draggable="false">';
}

/** A fixed "random" number 0..$n-1 for a cell, so the ground looks the same on every visit. */
function g5_dice(string $salt, int $x, int $y, int $n): int
{
    return (crc32($salt . $x . ',' . $y) >> 8) % $n;
}

// ======================= What the page knows =======================

/** What the script needs to know about a crop, by plant slug: name and pictures for stages 1-3 and ripe ('own' = the picture is the crop itself). */
function g5_crop_info(array $p): array
{
    $slug = (string)$p['slug'];
    $art = [];
    for ($n = 1; $n <= 4; $n++) $art[] = url(crop_art($slug, $n) ?: 'assets/img/ph/stage-vegetable-' . $n . '.png');
    $own = ph_path($slug);
    $tree = in_array((string)$p['kind'], ['tree', 'nut', 'cover'], true);
    return ['name' => (string)$p['name'], 'many' => g5_many((string)$p['name']), 'art' => $art, 'own' => $own !== '' ? url($own) : $art[3], 'tree' => $tree ? 1 : 0, 'stays' => (int)$p['perennial'] && $p['kind'] !== 'cover' ? 1 : 0];
}

/** Every crop and seed the page may have to draw: ['crops' => [slug => info], 'seeds' => [itemId => info]]. */
function g5_catalogue(array $st): array
{
    $grown = array_filter(array_unique([...array_column($st['tiles'], 'crop'), ...array_column($st['cellar']['in'] ?? [], 'crop')]));
    $season = hollow_season();
    $crops = $seeds = [];
    foreach (q('SELECT p.*, i.base_price AS seed_price FROM plants p LEFT JOIN items i ON i.id = p.seed_item_id')->fetchAll() as $p) {
        $slug = (string)$p['slug'];
        $sid = (int)$p['seed_item_id'];
        $c5 = crop5($slug);
        $have = isset($st['seeds'][$sid]);
        if (!$have && $c5 === null && !in_array($slug, $grown, true)) continue;
        $crops[$slug] = g5_crop_info($p);
        if ($sid < 1) continue;
        $min = (int)$p['grow_minutes'];
        $in = trim((string)$p['seasons']) === '' || in_array($season, array_map('trim', explode(',', (string)$p['seasons'])), true);
        $seeds[$sid] = ['crop' => $slug, 'sleeps' => ($c5['sleeps'] ?? ($min <= 20 ? 1 : ($min <= 45 ? 2 : ($min <= 90 ? 3 : ($min <= 180 ? 4 : 6))))) + ($in ? 0 : 1),
            'in' => $in ? 1 : 0, 'fam' => g5_crop($p)['family'], 'home' => (string)($c5['home'] ?? '')];
    }
    return ['crops' => $crops, 'seeds' => $seeds];
}

/** Which crops like to stand side by side: "helper|helped" => what it gives. */
function g5_pair_list(): array
{
    if (rw_fn('g5_pairs')) return g5_pairs();
    require_once __DIR__ . '/garden_world.php';
    $out = [];
    foreach (garden_data_rows('companions.txt') as $r)
        foreach (array_filter(array_map('trim', explode(',', (string)($r[2] ?? '')))) as $b) $out[trim((string)$r[0]) . '|' . $b] = '+1 crop';
    return $out;
}

/** Compost in the satchel: [[id, name, qty, picture], ...]. */
function g5_composts(int $uid): array
{
    $out = [];
    foreach (q("SELECT i.id, i.name, i.slug, ui.qty FROM user_items ui JOIN items i ON i.id = ui.item_id WHERE ui.user_id = ? AND ui.qty > 0 AND i.category = 'soil' ORDER BY i.base_price", [$uid])->fetchAll() as $r)
        $out[] = ['id' => (int)$r['id'], 'name' => (string)$r['name'], 'qty' => (int)$r['qty'], 'img' => url(ph_path((string)$r['slug']) ?: 'assets/img/ph/plain-compost.png')];
    return $out;
}

/** Every piece of decor there is, by item slug: how it looks, how big it is, what it does, how many the gnome holds and whether Hedge & Hearth sells it. */
function g5_decor_list(int $uid): array
{
    $sold = array_fill_keys(q("SELECT DISTINCT k.item_id FROM shop_stock k JOIN shops s ON s.id = k.shop_id WHERE s.shop_type = 'decor'")->fetchAll(PDO::FETCH_COLUMN), 1);
    $own = decor_owned($uid);
    $out = [];
    foreach (q("SELECT id, name, slug, image, effects, base_price FROM items WHERE category = 'decor' ORDER BY base_price, name")->fetchAll() as $it) {
        if (!$def = decor_def($it)) continue;
        $slug = (string)$it['slug'];
        $fam = yard_family(['kind' => 'decor', 'bw' => $def['w'], 'bh' => $def['h'], 'look' => $slug, 'type' => $def['type']]);
        $img = $fam === 'pave' ? pave_image($slug, 0) : str_replace('{shape}', $fam === 'gate' ? 'gate' : 'straight', yard_decor_image($slug, (string)$it['image']));
        $out[$slug] = ['id' => (int)$it['id'], 'name' => (string)$it['name'], 'type' => $def['type'], 'w' => $def['w'], 'h' => $def['h'], 'fam' => $fam, 'bonus' => $def['bonus'], 'img' => url($img ?: 'assets/img/ph/stage-herb-3.png'),
            'price' => (int)$it['base_price'], 'sold' => isset($sold[$it['id']]) ? 1 : 0, 'own' => (int)($own[(int)$it['id']]['qty'] ?? 0)];
    }
    return $out;
}

/** Set down one piece of decor on each of the cells: one stroke of the finger, one step back for Undo. $buy: Hedge & Hearth sends what the satchel lacks. */
function g5_set_many(int $uid, string $slug, array $sq, int $rot, string $shape, bool $buy): array
{
    return g5_run($uid, function (int $plotId) use ($uid, $slug, $sq, $rot, $shape, $buy): array {
        $d = g5_decor_list($uid)[$slug] ?? null;
        if (!$d || !$sq) throw new UserError('That is not something to put in a garden.');
        $lack = max(0, count($sq) - $d['own']);
        return db_tx(function () use ($uid, $plotId, $slug, $sq, $rot, $shape, $buy, $d, $lack): array {
            if ($lack) {
                if (!$buy || !$d['sold'] || (int)q_val('SELECT garden_level FROM plots WHERE id = ?', [$plotId]) < G5_DECOR_LEVEL) throw new UserError('You have no ' . $d['name'] . ' left.');
                if (!take_petals($uid, $lack * $d['price'], 'decor')) throw new UserError('That takes ' . money($lack * $d['price']) . '.');
                give_item($uid, $d['id'], $lack);
            }
            foreach ($sq as $k) {
                [$x, $y] = array_map('intval', explode('-', $k));
                g5_do_decor($uid, $plotId, $slug, $x, $y, $rot, $shape);
            }
            return [];
        });
    }, true);
}

/** The garden crew for the page: null until it is open. */
function g5_crew_info(array $u, int $plotId): ?array
{
    require_once __DIR__ . '/pal_crew.php';
    if (!pcrew_open($u)) return null;
    $uid = (int)$u['id'];
    $slots = pcrew_slots($plotId);
    $all = pj_pals($uid);
    $face = fn(array $p): string => ppal_art_url((string)$p['key']) ?: url('assets/img/puzzles/pals/_placeholder.png');
    $pals = $roles = [];
    foreach ($all as $id => $p) if ($p['status'] === 'home') $pals[] = ['uid' => $id, 'name' => $p['name'], 'img' => $face($p), 'rest' => pcrew_is_resting($uid, $id, (int)$u['game_day']) ? 1 : 0, 'party' => $p['active'] ? 1 : 0];
    foreach (pcrew_roles() as $k => [, $label, $what]) {
        $s = $slots[$k] ?? null;
        $p = $s ? ($all[$s['pal_uid']] ?? null) : null;
        $roles[] = ['role' => $k, 'label' => $label, 'what' => $what, 'pal' => $s ? ['name' => $p['name'] ?? 'Your pal', 'img' => $p ? $face($p) : url('assets/img/puzzles/pals/_placeholder.png'), 'tired' => pcrew_tired($s) ? 1 : 0] : null];
    }
    $max = pcrew_max($u);
    return ['roles' => $roles, 'pals' => $pals, 'n' => count($slots), 'max' => $max, 'more' => $max < count($roles) && rw_fn('level_lock_line') ? level_lock_line('crew', $max - PCREW_START + 1) : ''];
}

/** What placing something changes besides the ground: the shelves of the Build drawer, the crew, the cards of the buildings. */
function g5_build_info(array $u, array $plot, array $st): array
{
    $built = [];
    foreach (q('SELECT * FROM garden_buildings WHERE plot_id = ?', [$plot['id']])->fetchAll() as $b) $built[$b['building']] = $b;
    return ['shop' => g5_shop_rows($u, $plot, $built, $st['objs']), 'decor' => g5_decor_list((int)$u['id']), 'crew' => g5_crew_info($u, (int)$plot['id']), 'html' => g5_cards_html($u, $plot, $built)];
}

/** Villages by slug, for the little flags on wanted crops. */
function g5_place_names(): array
{
    $slugs = array_merge(...array_map(fn($r) => $r[0], array_values(R5_MEND)));
    return q('SELECT slug, name FROM locations WHERE slug IN (' . implode(',', array_fill(0, count($slugs), '?')) . ')', $slugs)->fetchAll(PDO::FETCH_KEY_PAIR);
}

// ======================= The visitor =======================

/** Picture of the one who came to the fence. */
function g5_friend_img(string $slug): string
{
    $pic = ['biddy' => 'hen', 'clementine' => 'goat', 'percy' => 'pigeon'][$slug] ?? '';
    return $pic !== '' ? url('assets/img/animals/' . $pic . '.png') : url(creature_image($slug, true) ?: 'assets/img/ico/ico-paw.png');
}

/** The visitor on the grass: a free cell of the first plot, near the fence. */
function g5_friend_html(array $st): string
{
    if (!$f = $st['charm']['friend'] ?? null) return '';
    $used = [];
    foreach ($st['tiles'] as $t) $used[$t['x'] . '-' . $t['y']] = 1;
    foreach ($st['objs'] as $o) for ($i = 0; $i < $o['w']; $i++) for ($j = 0; $j < $o['h']; $j++) $used[($o['x'] + $i) . '-' . ($o['y'] + $j)] = 1;
    foreach ([5, 1, 2, 0, 3, 4] as $y) for ($x = 5; $x >= 0; $x--) if (!isset($used["$x-$y"]))
        return '<button type="button" class="friend cx' . $x . ' cy' . $y . '" data-friend aria-label="' . e($f['name']) . ' has come to visit"><img src="' . e(g5_friend_img((string)$f['slug'])) . '" alt="" draggable="false">' . (empty($f['done']) ? '<i class="bang">!</i>' : '') . '</button>';
    return '';
}

// ======================= Drawing =======================

/** One bed: soil, crop and marks. Twin: bedHtml() in garden5.js. */
function g5_bed_html(array $t, array $crops, int $mask): string
{
    $s = (string)$t['state'];
    $c = $t['crop'] !== null ? ($crops[$t['crop']] ?? null) : null;
    $in = '';
    if ($s === 'rubble') {
        $in = g5_img('ph/tile-rubble-' . (1 + g5_dice('r', (int)$t['x'], (int)$t['y'], 4)) . '.png', 'junk');
    } elseif ($c) {
        if ($s === 'ripe') $in = '<img class="crop s4 ripe" src="' . e($c['art'][3]) . '" alt="" draggable="false"><i class="glint"></i>';
        else $in = '<img class="crop s' . max(1, min(3, (int)$t['stage'])) . '" src="' . e($c['art'][max(1, min(3, (int)$t['stage'])) - 1]) . '" alt="" draggable="false">';
    }
    if ($s === 'dry') $in .= '<i class="mark dry"></i>';
    if ($s === 'pest') $in .= '<i class="mark pest"></i>';
    if (!empty($t['gold'])) $in .= '<i class="goldglow"></i>';
    if (!empty($t['flag'])) $in .= '<i class="flag f' . array_sum(array_map('ord', str_split((string)$t['flag']))) % 5 . '"></i>';
    $label = ['rubble' => 'Rubble', 'ready' => 'Empty bed', 'planted' => 'growing, ' . (int)$t['sleeps'] . ' to go', 'dry' => 'dry', 'ripe' => 'ripe', 'pest' => 'pests'][$s] ?? $s;
    return '<button type="button" class="bed is-' . e($s) . ' h' . (int)$t['hearts'] . ' cx' . ((int)$t['x'] % G5_SIDE) . ' cy' . (int)$t['y'] . '" data-sq="' . (int)$t['x'] . '-' . (int)$t['y'] . '" aria-label="' . e(($c ? $c['name'] . ', ' : '') . $label) . '">'
        . '<span class="earth">' . g5_img('cover/dirt-' . $mask . '.png') . '</span><span class="soil"></span>' . $in . '</button>';
}

/** Which of the eight neighbours are in the set too: the number in the names of the blended ground pictures (the rule of yard_covers). */
function g5_mask(array $set, int $x, int $y): int
{
    $has = fn(int $dx, int $dy): bool => isset($set[($x + $dx) . '-' . ($y + $dy)]);
    $m = 0;
    foreach ([1 => [0, -1], 2 => [1, 0], 4 => [0, 1], 8 => [-1, 0]] as $bit => [$dx, $dy]) if ($has($dx, $dy)) $m |= $bit;
    foreach ([[16, 1, 2, 1, -1], [32, 4, 2, 1, 1], [64, 4, 8, -1, 1], [128, 1, 8, -1, -1]] as [$bit, $a, $b, $dx, $dy]) if (($m & $a) && ($m & $b) && $has($dx, $dy)) $m |= $bit;
    return $m;
}

/** Grass tufts, clover and flowers under everything of an open plot. */
function g5_meadow_html(int $n): string
{
    $patch = [];
    foreach ([[0, 0], [1, 0], [0, 5], [5, 5], [4, 5], [5, 4], [5, 0]] as [$x, $y]) if (g5_dice('m' . $n, $x, $y, 3) > 0) $patch["$x-$y"] = true;
    $h = '';
    for ($y = 0; $y < G5_SIDE; $y++) for ($x = 0; $x < G5_SIDE; $x++) {
        $pos = ' cx' . $x . ' cy' . $y;
        if (isset($patch["$x-$y"])) $h .= g5_img('cover/' . ($y > 2 ? 'flowers' : 'clover') . '-' . g5_mask($patch, $x, $y) . '.png', 'gr' . $pos);
        elseif (g5_dice('t' . $n, $x, $y, 10) < 6) $h .= g5_img('cover/lawn-' . (1 + g5_dice('l', $x, $y, 6)) . '.png', 'gr' . $pos);
    }
    return $h;
}

/** A plot nobody has cleared yet: weeds, trees, brambles and a sign that says how it opens. */
function g5_wild_html(int $n, bool $next): string
{
    $set = [];
    for ($y = 0; $y < G5_SIDE; $y++) for ($x = 0; $x < G5_SIDE; $x++) if (g5_dice('w' . $n, $x, $y, 9) > 0) $set["$x-$y"] = true;
    $h = '';
    foreach ($set as $k => $_) { [$x, $y] = array_map('intval', explode('-', $k)); $h .= g5_img('cover/weeds-' . g5_mask($set, $x, $y) . '.png', 'gr cx' . $x . ' cy' . $y); }
    foreach (G5_WILD as [$img, $x, $y, $size]) $h .= g5_img('trail/obj/' . $img . '.png', 'wildthing ' . $size . ' cx' . ($n % 2 ? 5 - $x : $x) . ' cy' . $y);
    $lamp = G5_LAMPS[$n] ?? '';
    return $h . '<button type="button" class="wildsign" data-wild="' . $n . '"><b>Overgrown</b><span>' . ($next ? 'Light the ' . e($lamp) . ' lamp and there is room for something nice.' : 'One garden at a time. The ' . e($lamp) . ' lamp comes first.') . '</span></button>';
}

/** Picture of a building under assets/img. */
function g5_house_img(string $ref, int $lvl = 1): string
{
    if (isset(G5_FIXED[$ref])) return G5_FIXED[$ref][4];
    return $ref === 'well' ? 'ph/wishing-well.png' : 'gyard/' . $ref . '-l' . max(1, min(3, $lvl)) . '.png';
}

/** One building or piece of decor. $row = its yard_objects() row, $join = its yard_join_info(). */
function g5_obj_html(array $o, ?array $row, ?array $join, array $pets = []): string
{
    $kind = (string)$o['kind'];
    $ref = (string)$o['ref'];
    $pos = ' cx' . ((int)$o['x'] % G5_SIDE) . ' cy' . (int)$o['y'] . ' cw' . (int)$o['w'] . ' ch' . (int)$o['h'] . (!$join && (int)$o['rot'] === 180 ? ' flip' : '');   // facing the other way
    if ($kind === 'building') {
        $name = $ref === 'well' ? G5_WELL[0] : (G5_FIXED[$ref][0] ?? BUILDINGS[$ref][0] ?? $ref);
        $ready = !empty($o['ready']);
        return '<button type="button" class="obj building b-' . e($ref) . ($ready ? ' ready' : '') . $pos . '" data-id="' . (int)$o['id'] . '" data-ref="' . e($ref) . '" aria-label="' . e($name . ($ready ? ', ready' : '')) . '">'
            . g5_img(g5_house_img($ref, (int)$o['lvl'])) . implode('', array_map(fn($kind, $i) => is_file(APP_ROOT . '/assets/img/animals/' . $kind . '.png') ? g5_img('animals/' . $kind . '.png', 'pet p' . $i) : '', $pets, array_keys($pets)))
            . ($ready ? '<i class="bang">!</i>' : '') . '</button>';
    }
    $cls = $row ? ' d-' . e((string)$row['look']) . ' t-' . e((string)$row['type']) : '';
    if ($row && $join) { [$in, $more] = yard_join_inner($row, $join); $cls .= $more . (($join['fam'] ?? '') === 'pave' ? ' flat' : ''); }
    else $in = g5_img(preg_replace('~^assets/img/~', '', $row ? str_replace('{shape}', 'straight', (string)$row['image']) : ph_path($ref)));
    return '<span class="obj decor' . $cls . $pos . '" data-id="' . (int)$o['id'] . '" data-ref="' . e($ref) . '" title="' . e((string)($row['name'] ?? $ref)) . '">' . $in . '</span>';
}

/** The gnome who does the work: a front and a side strip of 8 frames (1-2 standing, 3-8 walking). The script walks it to the beds. */
function g5_gnome_html(array $u): string
{
    require_once __DIR__ . '/gnome25.php';
    $front = gnome25_url($u);
    $side = gnome25_url($u, 'side');
    if ($front === '' || $side === '') return '';
    return '<div class="gnomo" aria-hidden="true" hidden><img class="front" src="' . e($front) . '" alt=""><img class="side" src="' . e($side) . '" alt=""></div>';
}

/** All plots, two to a page. */
function g5_world_html(array $st, array $crops, int $plotId): string
{
    $open = max(1, (int)$st['plots']['open']);
    $shown = $open < 2 ? 2 : 4;
    $bedSet = array_fill_keys(array_map(fn($t) => $t['x'] . '-' . $t['y'], $st['tiles']), true);
    $rows = [];
    foreach (yard_objects($plotId) as $r) $rows[(int)$r['id']] = $r;
    $joins = yard_join_info($rows, []);
    $pets = [];   // who lives where, three at most outside at a time
    foreach (q('SELECT building, kind FROM garden_critters WHERE plot_id = ? ORDER BY id', [$plotId])->fetchAll() as $c) if (count($pets[$c['building']] ?? []) < 3) $pets[(string)$c['building']][] = (string)$c['kind'];
    $h = '';
    for ($n = 1; $n <= $shown; $n++) {
        $x0 = ($n - 1) * G5_SIDE;
        $in = '';
        if ($n > $open) $in = g5_wild_html($n, $n === $open + 1);
        else {
            $in = g5_meadow_html($n);
            $mine = fn($a) => intdiv((int)$a['x'], G5_SIDE) === $n - 1 && (int)$a['x'] >= 0;
            $things = [];   // drawn from the back row to the front, so tall things stand in front of what is behind them
            foreach (array_filter($st['tiles'], $mine) as $t) $things[] = [(int)$t['y'] * 10 + 1, g5_bed_html($t, $crops, g5_mask($bedSet, (int)$t['x'], (int)$t['y']))];
            foreach (array_filter($st['objs'], $mine) as $o) {
                $j = $joins[(int)$o['id']] ?? null;
                $things[] = [($j['fam'] ?? '') === 'pave' ? 0 : ((int)$o['y'] + (int)$o['h'] - 1) * 10 + 2, g5_obj_html($o, $rows[(int)$o['id']] ?? null, $j, $o['kind'] === 'building' ? $pets[$o['ref']] ?? [] : [])];
            }
            usort($things, fn($a, $b) => $a[0] <=> $b[0]);
            $in .= implode('', array_column($things, 1)) . ($n === 1 ? g5_friend_html($st) : '');
        }
        $h .= ($n % 2 ? '<div class="g5page">' : '') . '<div class="g5plot' . ($n > $open ? ' wild' : '') . '" data-plot="' . $n . '">' . $in . '</div>' . ($n % 2 ? '' : '</div>');
    }
    return $h;
}

/** The cards of the buildings that stand here (gyard.php), opened by a tap on the building. */
function g5_cards_html(array $u, array $plot, array $built): string
{
    $h = '';
    foreach ($built as $key => $_) if (isset(BUILDINGS[$key])) $h .= gyard_card_html($u, $plot, $built, (string)$key);
    return str_replace('<form method="post"', '<form method="post" data-noajax="1"', $h);   // these reload the scene: the script here is not the page swapper's
}

/** The "this spot" drawer: name, season, weather, soil, and which crops help each other. */
function g5_spot_html(array $u, array $plot, array $st): string
{
    $season = HOLLOW_SEASONS[hollow_season()] ?? ['', '', '', ''];
    $wx = HOLLOW_WEATHER[garden_weather_on((int)$plot['id'])] ?? ['', '', '', ''];
    $names = q('SELECT slug, name FROM plants')->fetchAll(PDO::FETCH_KEY_PAIR);
    $pairs = '';
    $kept = crop5('radish') !== null;   // then the list holds only crops of the five regions
    foreach (g5_pair_list() as $k => $fx) {
        [$a, $b] = explode('|', $k . '|');
        if (!isset($names[$a]) || !isset($names[$b]) || ($kept && (crop5($a) === null || crop5($b) === null))) continue;
        $pairs .= '<li>' . g5_img(preg_replace('~^assets/img/~', '', ph_path($a) ?: (ph_path($a . '-seed') ?: 'assets/img/ph/stage-herb-3.png'))) . '<span><b>' . e($names[$a]) . '</b> by ' . e(mb_strtolower($names[$b])) . '</span><em>' . e(is_array($fx) ? (string)($fx['fx'] ?? '') : (string)$fx) . '</em></li>';
    }
    $hearts = fn(int $n) => '<span class="hearts">' . str_repeat('<i class="on"></i>', $n) . str_repeat('<i></i>', 5 - $n) . '</span>';
    return '<section class="drawer" id="g5-spot" hidden aria-label="About this garden"><header><b>' . eu((string)$plot['garden_name']) . '</b><button type="button" class="x" data-close aria-label="Close">×</button></header><div class="dbody">'
        . '<div class="row glevel"></div>'
        . '<p class="row"><span>' . $season[0] . ' <b>' . e($season[1]) . '.</b> ' . e($season[3]) . '</span></p><p class="row"><span>' . $wx[0] . ' <b>' . e($wx[1]) . '.</b> ' . e((string)($wx[3] ?? '')) . '</span></p>'
        . '<h3>Charm</h3><ul class="charmlist"></ul><p class="note">Each flower may bring a visitor to the fence in the morning.</p>'
        . '<h3>Soil</h3><ul class="soilkey"><li>' . $hearts(2) . ' tired: nothing extra</li><li>' . $hearts(4) . ' good: +1 crop</li><li>' . $hearts(5) . ' rich: +2 crops</li></ul>'
        . '<p class="note">The same family twice tires a bed. Beans, peas and clover heal it. Compost feeds it.</p>'
        . ((int)setting('hybrid_on') && (int)$u['level'] >= breeding110_min_level() ? '<h3>New crops</h3><p class="note">Two crops you know well, side by side, may cross and leave you a seed of something new. The Almanac keeps the hints.</p>' : '')
        . ($pairs !== '' ? '<h3>Good neighbours</h3><ul class="pairs">' . $pairs . '</ul>' : '')
        . '<h3>Name</h3><form method="post" action="' . e(url('garden.php')) . '" data-noajax="1" class="g5name">' . csrf_field() . '<input type="hidden" name="do" value="rename"><input name="name" maxlength="40" value="' . e((string)$plot['garden_name']) . '" aria-label="Garden name"><button class="gbtn">Save</button></form>'
        . '</div></section>';
}

/** Unbuilt buildings for the Build drawer, the well first. $objs = the things that stand in the garden. */
function g5_shop_rows(array $u, array $plot, array $built, array $objs): array
{
    $out = [];
    if (!in_array('well', array_column($objs, 'ref'), true)) {
        [$name, , $need, $cost, $what] = G5_WELL;
        $out[] = ['ref' => 'well', 'name' => $name, 'cost' => $cost, 'need' => $need, 'xp' => garden_xp_for_level($need), 'what' => $what, 'img' => url('assets/img/' . g5_house_img('well')), 'w' => 1, 'h' => 1];
    }
    foreach (BUILDINGS as $key => [$name, , $need, $cost, $desc]) {
        if (isset($built[$key]) || !gyard_listed($u, $plot, $built, $key)) continue;
        $out[] = ['ref' => $key, 'name' => $name, 'cost' => (int)$cost, 'need' => (int)$need, 'xp' => garden_xp_for_level((int)$need), 'what' => building_words($key) ?: $desc, 'img' => url('assets/img/' . g5_house_img($key)), 'w' => G5_FOOT[$key][0] ?? 1, 'h' => G5_FOOT[$key][1] ?? 1];
    }
    return $out;
}

/** Garden XP of an average harvest here: the crops this gnome has grown, else a radish. */
function g5_pick_xp(int $uid): int
{
    return max(1, (int)round((float)q_val('SELECT AVG(p.xp_per_harvest) FROM user_plant_knowledge k JOIN plants p ON p.id = k.plant_id WHERE k.user_id = ? AND k.knowledge > 0', [$uid]) ?: (float)q_val("SELECT xp_per_harvest FROM plants WHERE slug = 'radish'")));
}

/** What each garden level opens: level => names, for "this spot". */
function g5_gates(): array
{
    $out = [G5_DECOR_LEVEL => ['decor by post']];
    foreach (BUILDINGS as $b) if ((int)$b[2] > 1) $out[(int)$b[2]][] = $b[0];
    return $out;
}

/** The whole page. $open = a building whose card opens at once, $build = open the Build drawer, $crew = the crew's. */
function g5_page(array $u, string $open = '', bool $build = false, bool $crew = false): void
{
    $uid = (int)$u['id'];
    $plot = q_one('SELECT * FROM plots WHERE id = ?', [active_plot_id($uid)]);
    $st = g5_state($uid);
    $cat = g5_catalogue($st);
    $world = g5_world_html($st, $cat['crops'], (int)$plot['id']);
    if (($_GET['part'] ?? '') === 'scene') { echo $world; return; }   // the script redraws the ground after a change it does not draw itself
    $more = g5_build_info($u, $plot, $st);
    if (($_GET['part'] ?? '') === 'build') { header('Content-Type: application/json; charset=utf-8'); echo json_encode($more, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE); return; }
    $cards = $more['html'];
    unset($more['html']);
    $hour = gclock_state($u)['hour'];
    $sky = $hour >= 21 || $hour < 5 ? 'night' : ($hour >= 18 ? 'dusk' : ($hour < 8 ? 'dawn' : 'day'));
    $wxKey = garden_weather_on((int)$plot['id']);
    $wx = HOLLOW_WEATHER[$wxKey] ?? ['', ''];
    $flowers = (int)($st['charm']['flowers'] ?? 0);
    $tools = [['hand', 'Hand', 'ico/ico-hand-stop.png'], ['plant', 'Plant', 'ph/radish-seed.png'], ['water', 'Water', 'ph/tin-watering-can.png'], ['harvest', 'Harvest', 'ph/gathering-basket.png'], ['care', 'Care', 'ph/plain-compost.png'], ['build', 'Build', 'ico/ico-hammer.png']];
    $data = ['state' => $st, 'crops' => $cat['crops'], 'seedinfo' => $cat['seeds'], 'pairs' => g5_pair_list(), 'compost' => g5_composts($uid), 'csrf' => csrf_token(),
        'api' => url('garden_api.php'), 'page' => url('garden.php'), 'img' => url('assets/img/'), 'shopUrl' => url('shop.php'), 'card' => $open, 'build' => $build, 'crewopen' => $crew, 'reach' => G5_REACH, 'bonus' => array_map(fn($b) => $b[2], array_filter(YARD_BUILDINGS, fn($b) => $b[2] !== '')), 'places' => g5_place_names(), 'decorlv' => G5_DECOR_LEVEL, 'decorxp' => garden_xp_for_level(G5_DECOR_LEVEL), 'pickxp' => g5_pick_xp($uid), 'gates' => $gates = g5_gates(), 'gatexp' => array_map('garden_xp_for_level', array_combine(array_keys($gates), array_keys($gates))), 'home' => url('gnome.php?tab=today'), 'fixed' => array_map(fn($f) => $f[5], G5_FIXED)] + $more;
    page_header('My Garden');
    echo '<link rel="stylesheet" href="' . e(url('assets/gyard.css?v=' . APP_VERSION)) . '">'
        . '<div class="g5 sky-' . $sky . ' wx-' . e($wxKey) . ' sn-' . e(hollow_season()) . ($hour >= 20 || $hour < 6 ? ' lit' : '') . '" id="g5" data-tool="hand"><h1 class="visually-hidden">' . eu((string)$plot['garden_name']) . '</h1>'
        . '<div class="scene"><div class="hedge top"></div><div class="hedge bottom"></div><div class="world">' . $world . '</div><div class="weather" aria-hidden="true"></div><div class="tint" aria-hidden="true"></div><div class="glows" aria-hidden="true"></div>'
        . g5_gnome_html($u) . g5_img('animals/butterfly.png', 'flutter') . '<div class="fx" aria-hidden="true"></div></div>'
        . '<button type="button" class="chip name" data-open="g5-spot"><span>' . eu((string)$plot['garden_name']) . '</span><i class="wx">' . $wx[0] . '</i><i class="charm" aria-label="Charm ' . $flowers . ' of 5">' . str_repeat('<s class="on"></s>', $flowers) . str_repeat('<s></s>', 5 - $flowers) . '</i></button>'
        . '<div class="chip status" role="status"></div>'
        . '<button type="button" class="arrow prev" aria-label="Plots on the left" hidden></button><button type="button" class="arrow next" aria-label="Plots on the right" hidden></button>'
        . '<div class="hint" hidden></div><button type="button" class="round" hidden>' . g5_img('ico/ico-sun.png') . '<span>Morning round</span></button>'
        . '<nav class="tools" aria-label="Garden tools">';
    foreach ($tools as [$k, $label, $img]) echo '<button type="button" class="tool' . ($k === 'hand' ? ' on' : '') . '" data-tool="' . $k . '" aria-pressed="' . ($k === 'hand' ? 'true' : 'false') . '">' . g5_img($img) . '<span>' . $label . '</span></button>';
    echo '</nav><section class="drawer" id="g5-plant" hidden aria-label="Seeds"></section><section class="drawer" id="g5-care" hidden aria-label="Care"></section><section class="drawer" id="g5-build" hidden aria-label="Build"></section><section class="drawer" id="g5-crew" hidden aria-label="Garden crew"></section>'
        . g5_spot_html($u, $plot, $st) . '<div class="bubble" hidden></div><div class="says" role="status" aria-live="polite"></div><div class="sheet" hidden></div></div>'
        . '<div id="g5cards">' . $cards . '</div>'
        . '<script type="application/json" id="g5data">' . json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG) . '</script>';
    page_footer();
}
