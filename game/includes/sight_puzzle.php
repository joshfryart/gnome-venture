<?php
declare(strict_types=1);

/**
 * 2.9.89 Sights v2 slice 9 (claude/proposal-sights-rework.md, "Puzzle board"): the one-move puzzle of the pick Sights.
 * The 47 pick Sights (check pick:N, not the free picks where every label pays its own reward) show a small 3x3 board of puzzle-combat pieces with ONE gap and a hand of
 * N pieces (2 or 3), one per choice of the Sight's story ("Leaf boat", "Bark boat", "Petal boat"). The player plays one move: a piece into the gap. The piece whose knobs
 * fit is the lucky one (the row in full, the "Lucky" line); another piece is a miss (half a share and the miss line, the Sight rests: the Sights v2 rule for every miss).
 *  - the boards: data/sight_puzzles.txt (tools/gen_sight_puzzles.py; every row proven with the fight board's own pfb_check(): the board is legal, the winning piece fits
 *    and links, no decoy fits as it is or flipped). Pieces carry the v1 authored edges (pfb_author_edges), so they look and fit exactly as in a fight.
 *  - which board and where the winning piece lies are fixed per gnome, Sight, stretch, try and game day: the winning piece sits at trail_sight_pick_right(), so the
 *    puzzle and the old buttons agree, and a reload shows the same board. The server checks the move again with pfb_check() (never the client's word).
 *  - the form posts do=sight with pick=<hand index> and pzk=<the board's key>: a key that is not today's board (a new game day, or a second try of a 2-use Sight, or a
 *    double submit) is refused before anything is spent, and the new board is shown.
 *  - setting sights_puzzle_open (default 1, the kill switch); needs Sights v2 and puzzle combat (pfight_on) for the gnome; guests get the plain buttons.
 * Drawn by assets/sight-puzzle.js with the fight's piece renderer (assets/pfparts47.js, window.PFParts); with no script the hand is a plain list of buttons.
 */
require_once __DIR__ . '/pfboard.php';

const SIGHT_PUZZLE_W = 3, SIGHT_PUZZLE_H = 3;

/** Is the one-move puzzle on for this gnome? */
function sight_puzzle_on(?array $u): bool
{
    if (!$u || setting('sights_puzzle_open') !== '1' || !function_exists('sights_v2_on') || !sights_v2_on() || is_guest($u)) return false;
    require_once __DIR__ . '/pfight_game.php';
    return pfight_on($u);
}

/** Does this Sight row show as a puzzle: a pick of 2 or 3 with a wrong answer (not a free pick)? Pure. */
function sight_puzzle_row(array $row): bool
{
    $p = trail_sight_pick_info($row);
    return $p !== null && $p[0] >= 2 && $p[0] <= 3 && !trail_sight_free_pick($row);
}

/** A piece code "type/knob family/column family" as a board tile with its authored edges. null = not a piece. Pure. */
function sight_puzzle_tile(string $code): ?array
{
    $p = explode('/', trim($code));
    if (count($p) !== 3 || !isset(PF_HOLE[$p[0]]) || !in_array($p[1], ['body', 'mind', 'craft'], true) || !in_array($p[2], ['body', 'mind', 'craft'], true)) return null;
    $t = ['k' => 'sz', 't' => $p[0], 'r' => $p[1], 'v' => 1, 'code' => trim($code)];
    $t['ed'] = pfb_author_edges($t, $p[2]);
    return $t;
}

/** Parse one data row. ['id', 'gap' => [x, y], 'cells' => ['x,y' => tile], 'win' => tile, 'dec' => [tile, tile]] or null when it is malformed. Pure. */
function sight_puzzle_parse(string $line): ?array
{
    $f = array_map('trim', explode('|', $line));
    if (count($f) !== 6 || !preg_match('/^(\d),(\d)$/', $f[1], $g)) return null;
    $rows = array_map('trim', explode(';', $f[2]));
    if (count($rows) !== SIGHT_PUZZLE_H) return null;
    $cells = []; $gap = null;
    foreach ($rows as $y => $r) {
        $cs = preg_split('/\s+/', $r);
        if (count($cs) !== SIGHT_PUZZLE_W) return null;
        foreach ($cs as $x => $c) {
            if ($c === '_') { $gap = [$x, $y]; continue; }
            $t = sight_puzzle_tile($c); if (!$t) return null;
            $cells[$x . ',' . $y] = $t;
        }
    }
    if ($gap !== [(int)$g[1], (int)$g[2]] || count($cells) !== SIGHT_PUZZLE_W * SIGHT_PUZZLE_H - 1) return null;
    $win = sight_puzzle_tile($f[3]); $d1 = sight_puzzle_tile($f[4]); $d2 = sight_puzzle_tile($f[5]);
    if (!$win || !$d1 || !$d2) return null;
    return ['id' => $f[0], 'gap' => $gap, 'cells' => $cells, 'win' => $win, 'dec' => [$d1, $d2]];
}

/** Every layout of data/sight_puzzles.txt (test override: $GLOBALS['gv_sight_puzzles_file']), in file order. */
function sight_puzzle_layouts(): array
{
    static $c = [];
    $file = (string)($GLOBALS['gv_sight_puzzles_file'] ?? (__DIR__ . '/data/sight_puzzles.txt'));
    if (isset($c[$file])) return $c[$file];
    $out = [];
    foreach (is_file($file) ? (file($file, FILE_IGNORE_NEW_LINES) ?: []) : [] as $l) { $l = trim($l); if ($l === '' || $l[0] === '#') continue; if ($p = sight_puzzle_parse($l)) $out[] = $p; }
    return $c[$file] = $out;
}

/** The fight board state of a layout (3x3, its eight pieces, no ground). Pure. */
function sight_puzzle_state(array $L): array
{
    $s = ['w' => SIGHT_PUZZLE_W, 'h' => SIGHT_PUZZLE_H, 'pcs' => [], 'cell' => [], 'ter' => []]; $id = 0;
    foreach ($L['cells'] as $xy => $t) { [$x, $y] = array_map('intval', explode(',', $xy)); $s['pcs'][$id] = ['id' => $id, 'tile' => $t, 'by' => 'me', 'x' => $x, 'y' => $y]; $s['cell'][$xy] = $id; $id++; }
    return $s;
}

/** Does this piece fit the gap and link (the fight board's own move rule, pfb_check)? A flipped piece (top and bottom swapped) is tried as it comes. Pure. */
function sight_puzzle_fits(array $L, array $tile): bool
{
    return pfb_has_link(pfb_check(sight_puzzle_state($L), $tile, $L['gap'][0], $L['gap'][1]));
}

/** Prove a layout: '' = sound; else why not. The board is legal (each piece fits back where it stands), the winning piece fits and links, no decoy fits as it is or flipped. Pure. */
function sight_puzzle_prove(array $L): string
{
    $s = sight_puzzle_state($L);
    foreach ($s['pcs'] as $id => $pc) { $t = $s; unset($t['pcs'][$id], $t['cell'][$pc['x'] . ',' . $pc['y']]); if (pfb_check($t, $pc['tile'], $pc['x'], $pc['y']) === null) return 'the piece at ' . $pc['x'] . ',' . $pc['y'] . ' does not fit the board'; }
    if (!sight_puzzle_fits($L, $L['win'])) return 'the winning piece does not fit the gap';
    foreach ($L['dec'] as $i => $d) { $fl = $d; $fl['flip'] = true; if (pfb_check($s, $d, $L['gap'][0], $L['gap'][1]) !== null || pfb_check($s, $fl, $L['gap'][0], $L['gap'][1]) !== null) return 'decoy ' . ($i + 1) . ' fits'; }
    return '';
}

/**
 * Today's puzzle of a pick Sight for this gnome on this stretch: the layout (drawn per gnome, Sight, stretch, try and game day), the hand (N pieces, the winning one at
 * trail_sight_pick_right(), so a reload and the server agree), the labels, the key the form carries. null = the row is no puzzle or there are no layouts.
 */
function sight_puzzle_for(array $u, array $sc, array $row): ?array
{
    if (!sight_puzzle_row($row)) return null;
    $all = sight_puzzle_layouts();
    if (!$all) return null;
    [$n, $labels] = trail_sight_pick_info($row);
    [$left] = trail_sight_state((int)$u['id'], $sc, $row);
    $route = (int)substr((string)$sc['row']['map_key'], 6);
    $salt = $route . '|' . trail_phys_sec($route, (int)$sc['st']['sec'], $sc['st']) . '|' . max(0, $row['uses'] - $left);
    $day = function_exists('gclock_my_date') ? gclock_my_date() : date('Y-m-d');
    $L = $all[(int)floor(hollow_unit('sgz|' . (int)$u['id'] . '|' . $row['slug'] . '|' . $salt . '|' . $day) * count($all))];
    $right = trail_sight_pick_right($u, $sc, $row);
    $hand = []; $dec = $L['dec'];
    for ($i = 0; $i < $n; $i++) $hand[] = $i === $right ? $L['win'] : array_shift($dec);
    return ['layout' => $L, 'hand' => $hand, 'labels' => $labels, 'right' => $right, 'key' => substr(md5('sgzk|' . (int)$u['id'] . '|' . $row['slug'] . '|' . $salt . '|' . $day . '|' . $L['id'] . '|' . $right), 0, 12)];
}

/** Is the move "hand piece $pick into the gap" a winning one? (pfb_check on the board, not the stored answer.) */
function sight_puzzle_check(array $pz, int $pick): bool
{
    return isset($pz['hand'][$pick]) && sight_puzzle_fits($pz['layout'], $pz['hand'][$pick]);
}

/** Words for one edge, for screen readers and the no-picture list: "a body knob". Pure. */
function sight_puzzle_edge_words(array $e): string
{
    return in_array($e[0], ['knob', 'hole'], true) ? 'a ' . $e[1] . ' ' . $e[0] : 'a flat side';
}

/** What the gap needs, in words: "Left: a body knob. Above: a mind hole." (the neighbours' edges that face it). */
function sight_puzzle_gap_words(array $L): string
{
    $s = sight_puzzle_state($L); [$gx, $gy] = $L['gap']; $out = [];
    foreach (['L' => 'On its left', 'R' => 'On its right', 'T' => 'Above it', 'B' => 'Below it'] as $side => $w) {
        [$dx, $dy, $opp] = PFB_SIDE[$side];
        $n = pfb_at($s, $gx + $dx, $gy + $dy); if (!$n) continue;
        $out[] = $w . ': ' . sight_puzzle_edge_words(pfb_edges($n['tile'])[$opp]) . '.';
    }
    return implode(' ', $out);
}

/** A piece's four sides in words: "left a body hole, right a mind knob, top a craft knob, bottom a craft hole". Pure. */
function sight_puzzle_piece_words(array $t): string
{
    $e = pfb_edges($t);
    return 'left ' . sight_puzzle_edge_words($e['L']) . ', right ' . sight_puzzle_edge_words($e['R']) . ', top ' . sight_puzzle_edge_words($e['T']) . ', bottom ' . sight_puzzle_edge_words($e['B']);
}

/** The data a piece placeholder carries for assets/sight-puzzle.js: type and edges. */
function sight_puzzle_pdata(array $t): string
{
    return json_encode(['t' => $t['t'], 'e' => pfb_edges($t)], JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT);
}

/** The stylesheet, the piece renderer's data and the scripts, once per page (data-rerun: the Trail page is swapped in place). */
function sight_puzzle_assets(): string
{
    static $done = false;
    if ($done) return '';
    $done = true;
    require_once __DIR__ . '/pfparts_url.php';
    $parts = pfight_parts_url();
    $h = '<link rel="stylesheet" href="' . e(url('assets/sight-puzzle.css?v=' . APP_VERSION)) . '">';
    if ($parts !== null) $h .= '<i id="pfight" class="spz-host" hidden></i><script type="application/json" id="pf-data">' . json_encode(['art' => url('assets/img/pfight/'), 'parts' => $parts, 'mods' => (object)[]], JSON_HEX_TAG | JSON_HEX_AMP) . '</script>'
        . '<script src="' . e(url('assets/pfparts47.js?v=' . APP_VERSION)) . '" data-rerun defer></script>';
    return $h . '<script src="' . e(url('assets/sight-puzzle.js?v=' . APP_VERSION)) . '" data-rerun defer></script>';
}

/**
 * The card's action for a puzzle Sight: the line, the mini board (drawn by the script) and one button per hand piece, each a legal move that posts the normal Sight form.
 * Without the script the board stays hidden and the buttons are the plain list of choices.
 */
function sight_puzzle_form_html(array $pz, array $row, string $slug, string $label, string $cost): string
{
    $L = $pz['layout']; [$gx, $gy] = $L['gap'];
    $cells = '';
    for ($y = 0; $y < SIGHT_PUZZLE_H; $y++) for ($x = 0; $x < SIGHT_PUZZLE_W; $x++) {
        if ([$x, $y] === [$gx, $gy]) { $cells .= '<span class="spz-gap" data-x="' . $x . '" data-y="' . $y . '"></span>'; continue; }
        $cells .= '<i class="spz-p" data-x="' . $x . '" data-y="' . $y . '" data-p="' . e(sight_puzzle_pdata($L['cells'][$x . ',' . $y])) . '"></i>';
    }
    $btns = '';
    foreach ($pz['hand'] as $i => $t) {
        $lb = (string)($pz['labels'][$i] ?? ('Piece ' . ($i + 1)));
        $btns .= '<button class="btn spz-move" name="pick" value="' . (int)$i . '" aria-label="' . e($lb . ': the piece with ' . sight_puzzle_piece_words($t)) . '"><i class="spz-hp" data-p="' . e(sight_puzzle_pdata($t)) . '"></i><span class="spz-lb">' . e($row['icon']) . ' ' . e($lb) . '</span></button>';
    }
    $gapWords = sight_puzzle_gap_words($L);
    return sight_puzzle_assets()
        . '<form method="post" class="inline sgv2do sgpick spz" data-spz="' . e($pz['key']) . '">' . csrf_field() . '<input type="hidden" name="do" value="sight"><input type="hidden" name="slug" value="' . e($slug) . '"><input type="hidden" name="pzk" value="' . e($pz['key']) . '">'
        . '<p class="spz-ask muted">' . e($label) . ' (' . $cost . '). <span class="spz-js">Which piece fits the gap?</span><span class="spz-nojs">Choose one:</span></p>'
        . '<div class="spz-play"><div class="spz-board" role="img" aria-label="' . e('A small puzzle board, 3 by 3, with one gap. ' . $gapWords) . '">' . $cells . '</div>'
        . '<div class="spz-hand" role="group" aria-label="Your pieces: one move">' . $btns . '</div></div>'
        . '<p class="help spz-tip">One move: the piece whose knobs fit is the lucky one. Another piece pays half, and the Sight rests.</p></form>';
}

/** The result lines of a puzzle use: [lucky line, hint]. */
function sight_puzzle_result_lines(array $pz, int $pick, bool $won): array
{
    $rl = (string)($pz['labels'][$pz['right']] ?? '');
    if ($won) return ['Lucky: it fits! You get the full share.', ''];
    return ['Not that piece: half a share.', $rl !== '' ? '"' . $rl . '" was the piece that fit.' : ''];
}
