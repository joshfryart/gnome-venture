<?php
declare(strict_types=1);
/**
 * Graphical navigation, Phase 1b-2: ONE scene engine for every picture page (Here, Residential, Door, Crafting, Treehouse, Pal Yard).
 * A picture page is a backdrop + hotspots + sprites + a popover. Only the content of each popover differs.
 *
 *   hub_scene('here-village-forest', $hotspots, $sprites, ['layout' => $L, 'alt' => 'The village green', 'open' => 'x'])  ->  HTML
 *
 * Rules (plan 2a): inline SVG, positions are SVG attributes (no style=, no inline script, CSP safe); the canvas size comes from the
 * layout ('w', 'h'), never from here. Every hotspot is a real <a href>: with no JS it follows its href (callers use ?o=<id>, and
 * pass 'open' => id to show that card). With assets/hubscene.js a tap opens the card as a <dialog>. Actions never happen from the
 * picture: a card holds the POST form with its CSRF field. Art is optional: no PNG = a drawn sky and ground. Every scene has a text twin.
 *
 * Hotspot: ['id', 'x', 'y', 'label', 'href', 'mark' => '!' (badge: something to do), 'icon' => img path|'' , 'emoji', 'cls' => 'goal'|'locked'|'ruin'|'', 'r' => 26, 'chip' => text, 'card' => html|'']
 * Sprite:  ['id', 'x' (feet), 'y' (feet), 'w', 'h' (natural px), 'src' => img path|'', 'emoji', 'name', 'href' => ''|link, 'card' => html|'', 'mark' => emoji]
 * Options: layout (array, required), alt, open (hotspot/sprite id), twin (bool, default true), more (['label' =>, 'href' =>] "+N more" chip),
 *          debug (bool, admin only: numbered dots on every slot), art (kind of picture file: default 'here'), title (heading for the twin)
 *          noleg (bool: no chip legend, the page has its own text list), chrome (bool: the no-circles look, see hub_hotspot_box), dress (milestone/trophy layers [['k','x','y','w','h','src']]); the layout's optional 'anim' list is drawn by itself (see here_layers_present), nav (['routes' => [...], 'world' => [...]]: compass + globe cards)
 */
require_once __DIR__ . '/here_layout.php';
require_once __DIR__ . '/scene.php';

/** Safe DOM id fragment. */
function hub_id(string $s): string
{
    return preg_replace('/[^A-Za-z0-9_-]/', '', $s) ?: 'x';
}

/** One hotspot as an SVG link. 44 px tap target at 412 px wide = r >= 26 units on a 480 canvas (r is scaled for other widths). */
function hub_hotspot(array $h, array $L): string
{
    $id = hub_id((string)$h['id']);
    $x = (int)$h['x']; $y = (int)$h['y'];
    $r = (int)($h['r'] ?? max(26, (int)round((int)$L['w'] * 26 / 480)));
    $cls = 'hs' . (($h['cls'] ?? '') !== '' ? ' ' . preg_replace('/[^a-z0-9 _-]/i', '', (string)$h['cls']) : '');
    $icon = (string)($h['icon'] ?? '');
    $s = (int)round($r * 0.62);
    $label = (string)($h['label'] ?? '');
    $chip = (string)($h['chip'] ?? '');
    $a = '<a class="' . $cls . '" id="hs-' . $id . '" href="' . e((string)$h['href']) . '" aria-label="' . e($label . ($chip !== '' ? ', ' . $chip : '')) . '"'
        . (($h['card'] ?? '') !== '' ? ' data-pop="hubpop-' . $id . '" aria-haspopup="dialog"' : '') . (!empty($h['hl']) ? ' data-hl="' . e((string)$h['hl']) . '"' : '') . '>'
        . '<title>' . e($label) . '</title>'
        . '<circle class="hit" cx="' . $x . '" cy="' . $y . '" r="' . $r . '"/>'
        . '<circle class="ring" cx="' . $x . '" cy="' . $y . '" r="' . ($r - 6) . '"/>';
    if ($icon !== '') $a .= '<image class="pix" href="' . e($icon) . '" x="' . ($x - $s) . '" y="' . ($y - $s) . '" width="' . ($s * 2) . '" height="' . ($s * 2) . '" image-rendering="pixelated"/>';
    else $a .= '<text class="emo" x="' . $x . '" y="' . ($y + (int)round($s * 0.45)) . '" text-anchor="middle" font-size="' . (int)round($s * 1.3) . '" aria-hidden="true">' . e((string)($h['emoji'] ?? '📍')) . '</text>';
    if (($h['mark'] ?? '') !== '') {   // a "!" badge: something to do here (top right of the spot)
        $bx = $x + $r - 10; $by = $y - $r + 10;
        if (is_array($h['box'] ?? null) && count($h['box']) === 4) { $bx = min((int)$L['w'] - 13, (int)$h['box'][2] - 4); $by = max(13, (int)$h['box'][1] + 4); }   // 2.6.41: a spot with a painted box wears its badge on the box's top right corner, off the thing itself
        $a .= '<g class="bang" aria-hidden="true"><circle cx="' . $bx . '" cy="' . $by . '" r="11"/><text x="' . $bx . '" y="' . ($by + 5) . '" text-anchor="middle" font-size="15">' . e((string)$h['mark']) . '</text></g>';
    }
    return $a . '</a>';
}

/** The sprite picture. A sprite sheet ('frames' > 1, frames side by side) shows its FIRST frame only (clipped), never the whole strip. */
function hub_sprite_img(array $s, int $x, int $y, int $w, int $h): string
{
    $n = (int)($s['frames'] ?? 1);
    if ($n > 1 && (int)($s['fw'] ?? 0) > 0 && (int)($s['fh'] ?? 0) > 0) {
        return '<svg class="pix" x="' . $x . '" y="' . $y . '" width="' . $w . '" height="' . $h . '" viewBox="0 0 ' . (int)$s['fw'] . ' ' . (int)$s['fh'] . '" preserveAspectRatio="xMidYMid meet" overflow="hidden">'
            . '<image href="' . e((string)$s['src']) . '" x="0" y="0" width="' . ((int)$s['fw'] * $n) . '" height="' . (int)$s['fh'] . '" image-rendering="pixelated"/></svg>';
    }
    return '<image class="pix" href="' . e((string)$s['src']) . '" x="' . $x . '" y="' . $y . '" width="' . $w . '" height="' . $h . '" image-rendering="pixelated"/>';
}

/** One sprite (feet at x,y), sized by perspective, with a soft shadow. */
function hub_sprite(array $s, array $L): string
{
    $p = here_persp($L, (int)$s['y']);
    $sc = $p['scale'];
    $w = (int)round(max(8, (int)($s['w'] ?? 48)) * $sc);
    $h = (int)round(max(8, (int)($s['h'] ?? 64)) * $sc);
    $x = (int)$s['x']; $y = (int)$s['y'];
    $id = hub_id((string)$s['id']);
    $href = (string)($s['href'] ?? '');
    $name = (string)($s['name'] ?? '');
    $g = '<ellipse class="shadow" cx="' . $x . '" cy="' . $y . '" rx="' . (int)round($w * 0.4) . '" ry="' . max(2, (int)round($w * 0.1)) . '"/>';
    if ((string)($s['src'] ?? '') !== '') {
        $g .= hub_sprite_img($s, $x - intdiv($w, 2), $y - $h, $w, $h);
    } else {
        $r = max(10, intdiv($w, 2));
        $g .= '<circle class="fb" cx="' . $x . '" cy="' . ($y - $r) . '" r="' . $r . '"/><text class="emo" x="' . $x . '" y="' . ($y - $r + (int)round($r * 0.45)) . '" text-anchor="middle" font-size="' . (int)round($r * 1.3) . '" aria-hidden="true">' . e((string)($s['emoji'] ?? '🙂')) . '</text>';
    }
    if (!empty($s['quest'])) $g .= '<text class="mark" x="' . ($x - intdiv($w, 3)) . '" y="' . ($y - $h + 8) . '" font-size="12" aria-hidden="true">❗</text>';
    if (($s['mark'] ?? '') !== '') $g .= '<text class="mark" x="' . ($x + intdiv($w, 3)) . '" y="' . ($y - $h + 8) . '" font-size="12" aria-hidden="true">' . e((string)$s['mark']) . '</text>';
    $hit = '<rect class="hit" x="' . ($x - max(22, intdiv($w, 2))) . '" y="' . ($y - max(44, $h)) . '" width="' . (2 * max(22, intdiv($w, 2))) . '" height="' . max(44, $h) . '"/>';
    $cls = 'hsp' . (($s['cls'] ?? '') !== '' ? ' ' . e((string)$s['cls']) : '');
    if ($href === '') return '<g class="' . $cls . '" data-z="' . $p['z'] . '">' . $g . '</g>';
    return '<a class="' . $cls . '" id="sp-' . $id . '" href="' . e($href) . '" aria-label="' . e($name) . '"' . (($s['card'] ?? '') !== '' ? ' data-pop="hubpop-' . $id . '" aria-haspopup="dialog"' : '') . '><title>' . e($name) . '</title>' . $hit . $g . '</a>';
}

/**
 * CHROME MODE (opts 'chrome' => true; the treehouse and the yard use it): no circles anywhere, hit areas from the layout.
 * A hotspot is the painted thing itself: an invisible <rect> over its 'box' [x0,y0,x1,y1] (else 56 x 56 around x,y), a centred tag, gold corner
 * brackets when tapped / focused / lit. A missing image draws nothing extra. A locked room gets closed shutters.
 */
function hub_hotspot_box(array $h, array $L): string
{
    $id = hub_id((string)$h['id']);
    [$x0, $y0, $x1, $y1] = here_hit_box($h, $L);
    $W = (int)$L['w'];
    $cx = intdiv($x0 + $x1, 2);
    $cls = 'hs hsb' . (($h['cls'] ?? '') !== '' ? ' ' . preg_replace('/[^a-z0-9 _-]/i', '', (string)$h['cls']) : '');
    $label = (string)($h['label'] ?? '');
    $chip = (string)($h['chip'] ?? '');
    $inert = !empty($h['inert']);   // a front with nothing behind it (Shop Street "To let"): no keyboard stop, hidden from screen readers
    $a = '<a class="' . $cls . '" id="hs-' . $id . '" href="' . e((string)$h['href']) . '"' . ($inert ? ' tabindex="-1" aria-hidden="true"' : ' aria-label="' . e($label . ($chip !== '' ? ', ' . $chip : '')) . '"')
        . (($h['card'] ?? '') !== '' ? ' data-pop="hubpop-' . $id . '" aria-haspopup="dialog"' : '') . (!empty($h['hl']) ? ' data-hl="' . e((string)$h['hl']) . '"' : '') . '>'
        . ($inert ? '' : '<title>' . e($label) . '</title>')
        . '<rect class="hit" x="' . $x0 . '" y="' . $y0 . '" width="' . ($x1 - $x0) . '" height="' . ($y1 - $y0) . '"/>';
    $icon = (string)($h['icon'] ?? '');
    if ($icon !== '') $a .= '<image class="pix" href="' . e($icon) . '" x="' . $x0 . '" y="' . $y0 . '" width="' . ($x1 - $x0) . '" height="' . ($y1 - $y0) . '" preserveAspectRatio="xMidYMid meet" image-rendering="pixelated"/>';
    if (str_contains((string)($h['cls'] ?? ''), 'locked')) {   // closed shutters: two plain panels over the room
        $m = intdiv($x1 - $x0, 2);
        $a .= '<rect class="shutter" x="' . $x0 . '" y="' . $y0 . '" width="' . $m . '" height="' . ($y1 - $y0) . '"/><rect class="shutter" x="' . ($x0 + $m) . '" y="' . $y0 . '" width="' . ($x1 - $x0 - $m) . '" height="' . ($y1 - $y0) . '"/>';
    }
    $k = 8; $i = 1;   // gold corner brackets
    $a .= '<path class="brk" d="M' . ($x0 + $i) . ' ' . ($y0 + $k) . 'V' . ($y0 + $i) . 'H' . ($x0 + $k) . 'M' . ($x1 - $k) . ' ' . ($y0 + $i) . 'H' . ($x1 - $i) . 'V' . ($y0 + $k)
        . 'M' . ($x1 - $i) . ' ' . ($y1 - $k) . 'V' . ($y1 - $i) . 'H' . ($x1 - $k) . 'M' . ($x0 + $k) . ' ' . ($y1 - $i) . 'H' . ($x0 + $i) . 'V' . ($y1 - $k) . '"/>';
    if (!empty($h['pill'])) {   // a named pill (label in the picture): 11-unit text on a dark plate, positions resolved by hub_pill_layout()
        [$pcx, $pcy, $pw, $ptext] = $h['pill'];
        if (!empty($h['street'])) {   // v2.7.01 Shop Street: the full name, a state square at the right end, the pill is part of the same link; a dashed leader to the door for the local group
            $st = $h['street'];
            $px = $pcx - intdiv($pw, 2);
            if (!empty($st['lead'])) $a .= '<line class="lead" x1="' . $st['lead'][0] . '" y1="' . $st['lead'][1] . '" x2="' . $st['lead'][2] . '" y2="' . $st['lead'][3] . '" stroke-dasharray="2 2"/>';
            $a .= '<g class="pill lbl"><rect x="' . $px . '" y="' . ($pcy - 6) . '" width="' . $pw . '" height="13" rx="6"/><text x="' . ($px + 7) . '" y="' . ($pcy + 3) . '" font-size="8.5">' . e($ptext) . '</text>'
                . (($st['state'] ?? '') !== '' ? '<rect class="stt stt-' . e((string)$st['state']) . '" x="' . ($px + $pw - 13) . '" y="' . ($pcy - 3) . '" width="7" height="7"/>' : '') . '</g>';
            return $a . '</a>';
        }
        $a .= '<g class="pill"><rect x="' . ($pcx - intdiv($pw, 2)) . '" y="' . ($pcy - 8) . '" width="' . $pw . '" height="16" rx="8"/><text x="' . $pcx . '" y="' . ($pcy + 4) . '" text-anchor="middle" font-size="11">' . e($ptext) . '</text></g>';
        return $a . '</a>';
    }
    $half = (int)ceil(mb_strlen($label) * 2.6) + 4;   // keep the tag inside the picture
    $tx = max($half, min($W - $half, $cx));
    $a .= '<text class="tag" x="' . $tx . '" y="' . ($y1 - 4) . '" text-anchor="middle" font-size="9">' . e($label) . '</text>';
    return $a . '</a>';
}

/** Perspective for chrome sprites: 0.55 (feet near the horizon / top) to 0.95 (feet at the bottom). */
function hub_persp_chrome(array $L, int $y): array
{
    $h = (int)($L['h'] ?? 270);
    $hz = (int)($L['horizon'] ?? 0);
    $t = max(0.0, min(1.0, ($y - $hz) / max(1, $h - $hz)));
    return ['scale' => round(0.55 + 0.40 * $t, 3), 'z' => $y];
}

/**
 * A sprite in chrome mode: feet at x,y. Picture = 'src' (a file), else 'crop' => [url, fullW, fullH, sx, sy, sw, sh] (a piece of the pal's own picture),
 * else a plain silhouette when 'sil' is set, else NOTHING. 'away' => text draws an empty dashed perch with that tag; 'new' => a one-off sparkle.
 */
function hub_sprite_chrome(array $s, array $L): string
{
    $p = hub_persp_chrome($L, (int)$s['y']);
    $sc = $p['scale'];
    $w = (int)round(max(8, (int)($s['w'] ?? 48)) * $sc);
    $h = (int)round(max(8, (int)($s['h'] ?? 64)) * $sc);
    $x = (int)$s['x']; $y = (int)$s['y'];
    $id = hub_id((string)$s['id']);
    $href = (string)($s['href'] ?? '');
    $name = (string)($s['name'] ?? '');
    $g = '<ellipse class="shadow" cx="' . $x . '" cy="' . $y . '" rx="' . (int)round($w * 0.4) . '" ry="' . max(2, (int)round($w * 0.1)) . '"/>';
    $away = (string)($s['away'] ?? '');
    if ($away !== '') {
        $g = '<rect class="perch" x="' . ($x - intdiv($w, 2)) . '" y="' . ($y - $h) . '" width="' . $w . '" height="' . $h . '"/>'
            . '<text class="awaytag" x="' . $x . '" y="' . ($y - intdiv($h, 2) + 3) . '" text-anchor="middle" font-size="7">' . e($away) . '</text>';
    } elseif ((string)($s['src'] ?? '') !== '') {
        $g .= hub_sprite_img($s, $x - intdiv($w, 2), $y - $h, $w, $h);
    } elseif (is_array($s['crop'] ?? null)) {
        [$cu, $fw, $fh, $sx, $sy, $sw, $sh] = $s['crop'];
        $g .= '<svg class="crop" x="' . ($x - intdiv($w, 2)) . '" y="' . ($y - $h) . '" width="' . $w . '" height="' . $h . '" viewBox="' . (int)$sx . ' ' . (int)$sy . ' ' . (int)$sw . ' ' . (int)$sh . '" preserveAspectRatio="xMidYMid slice" overflow="hidden">'
            . '<image href="' . e((string)$cu) . '" x="0" y="0" width="' . (int)$fw . '" height="' . (int)$fh . '"/></svg>';
    } elseif (!empty($s['sil'])) {
        $g .= '<rect class="sil" x="' . ($x - intdiv($w, 2)) . '" y="' . ($y - $h) . '" width="' . $w . '" height="' . $h . '"/>';
    }
    if (isset($s['bar'])) {   // a pal at work: a thin progress bar under its feet (never a ring: no circles)
        $bw = max(16, $w); $fillw = (int)round($bw * max(0, min(100, (int)$s['bar'])) / 100);
        $g .= '<g class="pjring"><rect class="back" x="' . ($x - intdiv($bw, 2)) . '" y="' . ($y + 3) . '" width="' . $bw . '" height="3"/><rect class="fill" x="' . ($x - intdiv($bw, 2)) . '" y="' . ($y + 3) . '" width="' . $fillw . '" height="3"/></g>';
    }
    if (!empty($s['collect'])) $g .= '<text class="collect" x="' . $x . '" y="' . ($y - $h - 3) . '" text-anchor="middle" font-size="8">' . e((string)$s['collect']) . '</text>';
    if (!empty($s['new'])) {   // arrival: three little four-point stars, once (reduced-motion safe in CSS)
        foreach ([[-0.35, 0.0], [0.3, 0.25], [0.0, -0.1]] as [$fx, $fy]) {
            $sx = $x + (int)round($w * $fx); $sy = $y - $h + (int)round($h * (0.2 + $fy));
            $g .= '<path class="spark" d="M' . $sx . ' ' . ($sy - 4) . 'L' . ($sx + 1) . ' ' . ($sy - 1) . 'L' . ($sx + 4) . ' ' . $sy . 'L' . ($sx + 1) . ' ' . ($sy + 1) . 'L' . $sx . ' ' . ($sy + 4) . 'L' . ($sx - 1) . ' ' . ($sy + 1) . 'L' . ($sx - 4) . ' ' . $sy . 'L' . ($sx - 1) . ' ' . ($sy - 1) . 'Z"/>';
        }
    }
    if (!empty($s['quest'])) $g .= '<text class="mark" x="' . ($x - intdiv($w, 3)) . '" y="' . ($y - $h + 8) . '" font-size="10" aria-hidden="true">❗</text>';
    if (($s['mark'] ?? '') !== '') $g .= '<text class="mark" x="' . ($x + intdiv($w, 3)) . '" y="' . ($y - $h + 8) . '" font-size="10" aria-hidden="true">' . e((string)$s['mark']) . '</text>';
    $hw = max(22, intdiv($w, 2));
    $hit = '<rect class="hit" x="' . ($x - $hw) . '" y="' . ($y - max(44, $h)) . '" width="' . (2 * $hw) . '" height="' . max(44, $h) . '"/>';
    if ($href === '') return '<g class="hsp" data-z="' . $p['z'] . '">' . $g . '</g>';
    return '<a class="hsp" id="sp-' . $id . '" href="' . e($href) . '" aria-label="' . e($name) . '"' . (($s['card'] ?? '') !== '' ? ' data-pop="hubpop-' . $id . '" aria-haspopup="dialog"' : '') . '><title>' . e($name) . '</title>' . $hit . $g . '</a>';
}

/** Text width in "characters" for pill sizing: an emoji (outside the BMP) counts as 2. */
function hub_text_units(string $t): int
{
    $n = 0;
    foreach (preg_split('//u', $t, -1, PREG_SPLIT_NO_EMPTY) ?: [] as $c) $n += mb_ord($c) > 0xFFFF ? 2 : 1;
    return $n;
}

/** The short name on a pill: drop a leading "The ", cap at $max characters (emoji count 2) with an ellipsis. */
function hub_pill_text(string $label, int $max = 22): string
{
    $t = preg_replace('/^The\s+/u', '', trim($label));
    if (hub_text_units($t) <= $max) return $t;
    $out = '';
    foreach (preg_split('//u', $t, -1, PREG_SPLIT_NO_EMPTY) ?: [] as $c) {
        if (hub_text_units($out . $c) > $max - 1) break;
        $out .= $c;
    }
    return rtrim($out) . '…';
}

/** Pill positions: centred a third down each box, inside the picture, moved down/up until no two pills overlap. Sets $h['pill'] = [cx, cy, width]. */
function hub_pill_layout(array $hotspots, array $L): array
{
    $W = (int)$L['w']; $H = (int)$L['h'];
    $placed = [];
    foreach ($hotspots as $k => $h) {
        if (!empty($h['nopill'])) continue;   // a plain tag instead (Shop Street 'To let' shutters)
        [$x0, $y0, $x1, $y1] = here_hit_box($h, $L);
        $max = rw_on() ? 24 : max(6, min(22, (int)floor(($x1 - $x0 - 14) / 6.3)));   // the pill stays about the box's width; the rework: every name in full, moved where it would touch another
        $text = hub_pill_text((string)($h['label'] ?? ''), $max);
        $w = (int)ceil(hub_text_units($text) * 6.3) + 14;
        $cx = max(intdiv($w, 2) + 3, min($W - intdiv($w, 2) - 3, intdiv($x0 + $x1, 2)));
        $cy = min($H - 12, max(12, $y0 + intdiv($y1 - $y0, 3)));
        $dir = [20, -40, 60, -80, 100, -120, 140, -160];
        for ($try = 0; $try <= count($dir); $try++) {
            $hit = false;
            foreach ($placed as [$px, $py, $pw]) if (abs($px - $cx) < intdiv($pw + $w, 2) + 3 && abs($py - $cy) < 19) { $hit = true; break; }
            if (!$hit || $try === count($dir)) break;
            $cy = max(12, min($H - 12, $cy + $dir[$try]));
        }
        $placed[] = [$cx, $cy, $w];
        $hotspots[$k]['pill'] = [$cx, $cy, $w, $text];
    }
    return $hotspots;
}

/**
 * v2.7.01 Shop Street labels: every name in full (no truncation unless nothing else fits), staggered into label rows per group
 * (local: below the buildings, two more rows over the building feet only when those are full, with a dashed leader to the door; hub front row; hub upper row). Greedy, left to right, first row without an
 * overlap (3 unit gap) that also avoids the compass corner and the stand points. Sets $h['pill'] = [cx, cy, w, text] and $h['street'] = [state, lead].
 * A pill is 13 units high, 5.6 units per character + 30 padding (the state square sits inside its right end).
 */
function hub_street_pill_layout(array $hotspots, array $L): array
{
    $W = (int)$L['w']; $H = (int)$L['h'];
    $obst = [];   // [x0, y0, x1, y1]
    if (!empty($L['compass_clear'])) $obst[] = array_map('intval', $L['compass_clear']);
    foreach ($L['stand'] ?? [] as $sp) $obst[] = [(int)$sp['x'] - 14, (int)$sp['y'] - 14, (int)$sp['x'] + 14, (int)$sp['y'] + 14];
    $groups = [
        'local' => ['rows' => [262, 278, 293, 247, 232], 'ids' => ['loc-1', 'loc-2', 'loc-3', 'loc-4', 'loc-more']],
        'front' => ['rows' => [150, 164, 178], 'ids' => ['hub-seeds', 'hub-food', 'hub-florist', 'hub-decor']],
        'upper' => ['rows' => [44, 58, 72], 'ids' => ['hub-dyes', 'hub-pets', 'hub-more']],
    ];
    $placed = [];   // [x0, y0, x1, y1]
    $free = function (int $x0, int $y0, int $x1, int $y1) use (&$placed, $obst, $W, $H): bool {
        if ($x0 < 2 || $x1 > $W - 2 || $y0 < 1 || $y1 > $H - 1) return false;
        foreach ($obst as $o) if ($x0 < $o[2] && $x1 > $o[0] && $y0 < $o[3] && $y1 > $o[1]) return false;
        foreach ($placed as $p) if ($x0 < $p[2] + 3 && $x1 + 3 > $p[0] && $y0 < $p[3] && $y1 > $p[1]) return false;   // 3 unit gap sideways; rows are 14 apart, so only a real overlap counts vertically
        return true;
    };
    $byId = [];
    foreach ($hotspots as $k => $h) $byId[(string)($h['id'] ?? '')] = $k;
    foreach ($groups as $gname => $g) {
        $rows = $g['rows'];
        foreach ($g['ids'] as $id) {
            if (!isset($byId[$id])) continue;
            $k = $byId[$id]; $h = $hotspots[$k];
            if (!empty($h['nopill'])) continue;
            [$x0, $y0, $x1, $y1] = here_hit_box($h, $L);
            $text = trim((string)($h['label'] ?? ''));
            $w = (int)ceil(hub_text_units($text) * 5.6) + 30;
            $bcx = intdiv($x0 + $x1, 2);
            $cx0 = max(intdiv($w, 2) + 2, min($W - intdiv($w, 2) - 2, $bcx));
            $at = null;
            foreach ($rows as $cy) { if ($free($cx0 - intdiv($w, 2), $cy - 6, $cx0 - intdiv($w, 2) + $w, $cy + 7)) { $at = [$cx0, $cy]; break; } }
            for ($d = 6; $at === null && $d <= 240; $d += 6) {   // slide sideways along a row before ever shortening the name
                foreach ($rows as $cy) foreach ([-$d, $d] as $dx) {
                    $cx = $cx0 + $dx;
                    if ($free($cx - intdiv($w, 2), $cy - 6, $cx - intdiv($w, 2) + $w, $cy + 7)) { $at = [$cx, $cy]; break 3; }
                }
            }
            if ($at === null) {   // last resort: shorten with an ellipsis on the last row
                $cy = $rows[2] ?? end($rows);
                $t = $text;
                $cx = max(intdiv($w, 2) + 2, min($W - intdiv($w, 2) - 2, $bcx));   // start from the shop's own spot, not the last slide try
                while (mb_strlen($t) > 6) {
                    $t = rtrim(mb_substr($t, 0, mb_strlen($t) - 2)) . '…';
                    $w = (int)ceil(hub_text_units($t) * 5.6) + 30;
                    $cx = max(intdiv($w, 2) + 2, min($W - intdiv($w, 2) - 2, $bcx));
                    if ($free($cx - intdiv($w, 2), $cy - 6, $cx - intdiv($w, 2) + $w, $cy + 7)) break;
                }
                $text = $t; $at = [$cx ?? $cx0, $cy];
            }
            [$cx, $cy] = $at;
            $placed[] = [$cx - intdiv($w, 2), $cy - 6, $cx - intdiv($w, 2) + $w, $cy + 7];
            $lead = null;
            if ($gname === 'local' && $cy - 6 > $y1 + 2) {   // dashed leader from the door (box bottom) to the pill
                $lx = max($cx - intdiv($w, 2) + 4, min($cx + intdiv($w, 2) - 4, $bcx));
                $lead = [$bcx, $y1, $lx, $cy - 6];
            }
            $hotspots[$k]['pill'] = [$cx, $cy, $w, $text];
            $hotspots[$k]['street'] = ['state' => (string)($h['state'] ?? ''), 'lead' => $lead];
        }
    }
    return $hotspots;
}

/** The compass and the world globe, bottom-right (HTML buttons over the picture; the bottom-right 100 x 40 of the art stays clear). Each opens a card. */
function hub_navbuttons(array $routes, array $world): string
{
    $img = function (string $f, string $alt): string {
        return is_file(APP_ROOT . '/assets/img/ico/' . $f) ? '<img src="' . e(url('assets/img/ico/' . $f)) . '" width="28" height="28" alt="" decoding="async">' : '';
    };
    return '<div class="hubnav">'
        . '<a class="hubnavbtn" id="hs-world" href="' . e((string)$world['href']) . '" data-pop="hubpop-world" aria-haspopup="dialog" aria-label="World map">' . $img('ico-globe.png', 'World') . '</a>'
        . '<a class="hubnavbtn" id="hs-routes" href="' . e((string)$routes['href']) . '" data-pop="hubpop-routes" aria-haspopup="dialog" aria-label="Routes">' . $img('ico-compass.png', 'Routes') . '</a></div>';
}

/** The villagers in a line under the picture ("street"): each stands full size (their 2.5D sprite, first frame) with a name pill; a tap opens the villager popover. */
function hub_street(array $sprites): string
{
    $o = '';
    foreach ($sprites as $s) {
        if (($s['href'] ?? '') === '') continue;
        $id = hub_id((string)$s['id']);
        $w = (int)($s['w'] ?? 64); $h = (int)($s['h'] ?? 96);
        $fw = (int)($s['fw'] ?? $w); $fh = (int)($s['fh'] ?? $h);
        $img = ((string)($s['src'] ?? '') !== '') ? '<svg class="stp" viewBox="0 0 ' . $fw . ' ' . $fh . '" width="' . $w . '" height="' . $h . '" aria-hidden="true" overflow="hidden"><image href="' . e((string)$s['src']) . '" x="0" y="0" width="' . ($fw * max(1, (int)($s['frames'] ?? 1))) . '" height="' . $fh . '" image-rendering="pixelated"/></svg>' : '<span class="stp stemo" aria-hidden="true">' . e((string)($s['emoji'] ?? '🙂')) . '</span>';
        $o .= '<li><a class="hubst' . (!empty($s['quest']) ? ' hasq' : '') . (($s['cls'] ?? '') !== '' ? ' ' . e((string)$s['cls']) : '') . '" id="sp-' . $id . '" href="' . e((string)$s['href']) . '"' . (($s['card'] ?? '') !== '' ? ' data-pop="hubpop-' . $id . '" aria-haspopup="dialog"' : '') . '>' . (!empty($s['quest']) ? '<span class="stq" title="Has a request you can hand in" aria-label="Has a request you can hand in">!</span>' : '') . $img . '<span class="stn">' . e(hub_pill_text((string)($s['name'] ?? ''))) . ((string)($s['mark'] ?? '') !== '' ? ' ' . e((string)$s['mark']) : '') . '</span></a></li>';
    }
    return $o === '' ? '' : '<ul class="hubstreet" aria-label="People here">' . $o . '</ul>';
}

/** The compass and the globe as a bar of two wide buttons just UNDER the picture (gate view): nothing sits on the art. */
function hub_navbar(array $routes, array $world, array $extra = []): string
{
    $img = function (string $f, string $alt): string {
        return is_file(APP_ROOT . '/assets/img/ico/' . $f) ? '<img src="' . e(url('assets/img/ico/' . $f)) . '" width="28" height="28" alt="" decoding="async">' : e($alt);
    };
    $btn = fn(string $id, string $href, string $label, string $icon, string $pop) => '<li><a class="hubnavbtn round" id="hs-' . e($id) . '" href="' . e($href) . '" data-pop="hubpop-' . e($pop) . '" aria-haspopup="dialog" aria-label="' . e($label) . '">' . $img($icon, $label) . '</a><span class="hubnavcap">' . e($label) . '</span></li>';
    $o = $btn('routes', (string)$routes['href'], 'Routes', 'ico-compass.png', 'routes') . $btn('world', (string)$world['href'], 'World', 'ico-globe.png', 'world');
    foreach ($extra as $x) {
        if (!empty($x['form'])) {   // v2.6.72: a button that posts a hidden form (Wander), not a popover
            $o .= '<li><button type="submit" form="' . e((string)$x['form']) . '" class="hubnavbtn round" aria-label="' . e((string)($x['title'] ?? $x['label'])) . '" title="' . e((string)($x['title'] ?? $x['label'])) . '">' . $img((string)$x['icon'], (string)$x['label']) . '</button><span class="hubnavcap">' . e((string)$x['label']) . '</span></li>';
            continue;
        }
        $o .= $btn((string)$x['id'], (string)$x['href'], (string)$x['label'], (string)$x['icon'], (string)$x['id']);
    }
    return '<ul class="hubnavbar" aria-label="Go somewhere">' . $o . '</ul>';
}

/** The picture page, whole: svg, legend, cards (dialogs) and the text twin. */
function hub_scene(string $key, array $hotspots, array $sprites, array $opts): string
{
    $L = $opts['layout'];
    $W = (int)$L['w']; $H = (int)$L['h'];
    $hz = (int)($L['horizon'] ?? 0);
    $key = scene_key(str_replace(':', '-', $key));   // 'slug:foo' templates use the file name here-slug-foo.png
    $art = (string)($opts['art'] ?? 'here');
    $path = $key !== '' ? scene_path($art, $key) : '';
    if ($path !== '' && ($opts['src'] ?? '') !== '' && is_file(APP_ROOT . '/' . $opts['src'])) $path = (string)$opts['src'];   // 2.8.100: a state twin of the same picture (town states)
    $chrome = !empty($opts['chrome']);
    if ($chrome && ($opts['pills'] ?? '') === 'street') $hotspots = hub_street_pill_layout($hotspots, $L);   // Shop Street: staggered full-name labels
    elseif ($chrome && !empty($opts['pills'])) $hotspots = hub_pill_layout($hotspots, $L);   // named pills on the picture
    $svg = '<svg class="hubsvg' . ($chrome ? ' chrome' : '') . ($chrome && $path === '' ? ' noart' : '') . '" viewBox="0 0 ' . $W . ' ' . $H . '" role="group" aria-label="' . e((string)($opts['alt'] ?? 'Picture')) . '" focusable="false">';
    if ($path !== '') {
        $svg .= '<image class="pix back" href="' . e(url($path)) . '" x="0" y="0" width="' . $W . '" height="' . $H . '" image-rendering="pixelated"/>';
    } else {   // no art yet: a drawn sky, ground and horizon (attributes only), so the page still works and the slots still line up
        $svg .= '<rect class="sky" x="0" y="0" width="' . $W . '" height="' . max(1, $hz) . '"/><rect class="ground" x="0" y="' . $hz . '" width="' . $W . '" height="' . max(1, $H - $hz) . '"/>'
            . '<line class="horizon" x1="0" y1="' . $hz . '" x2="' . $W . '" y2="' . $hz . '"/>';
    }
    $svg .= '<rect class="hub-tint" x="0" y="0" width="' . $W . '" height="' . $H . '" fill="#0b1226" opacity="0" aria-hidden="true"/>';
    $anim = '';   // animation layers (optional pictures; CSS classes only, still under prefers-reduced-motion)
    $marked = [];   // 2.6.41: hotspots with a "!" (something to do there)
    foreach ($hotspots as $h) if (($h['mark'] ?? '') !== '') $marked[(string)($h['id'] ?? '')] = true;
    foreach (here_layers_present($L, 'anim', $art, $key) as $a) {
        if (($a['for'] ?? '') !== '' && !isset($marked[(string)$a['for']])) continue;   // a layer with 'for' => a hotspot id plays only while that hotspot has its "!"
        $fx = isset(HERE_ANIM_FX[$a['fx'] ?? '']) ? (string)$a['fx'] : 'sway';
        $sp = in_array($a['speed'] ?? '', ['slow', 'fast'], true) ? ' spd-' . $a['speed'] : '';
        $anim .= '<g class="hanim fx-' . $fx . $sp . '" data-anim="' . e(hub_id((string)$a['k'])) . '" aria-hidden="true"><image class="pix" href="' . e((string)$a['src']) . '" x="' . (int)$a['x'] . '" y="' . (int)$a['y'] . '" width="' . (int)$a['w'] . '" height="' . (int)$a['h'] . '" image-rendering="pixelated"/></g>';
    }
    $items = [];
    if (empty($opts['street'])) foreach ($sprites as $s) $items[] = [(int)$s['y'], $chrome ? hub_sprite_chrome($s, $L) : hub_sprite($s, $L)];   // 'street': the villagers stand in a line under the picture instead
    usort($items, fn($a, $b) => $a[0] <=> $b[0]);   // far first, near last
    if ($chrome) {   // rooms and sites are the backdrop (boxes), dressing sits on them, creatures stand in front so they stay tappable
        foreach ($hotspots as $h) $svg .= hub_hotspot_box($h, $L);
        $svg .= $anim;
        if (is_callable($opts['looks'] ?? null)) $svg .= ($opts['looks'])($W, $H, $path);   // lasting marks A6 looks (stop page)
        $svg .= hub_dress_svg($opts['dress'] ?? []);
        foreach ($items as $it) $svg .= $it[1];
    } else {
        $svg .= $anim;
        if (is_callable($opts['looks'] ?? null)) $svg .= ($opts['looks'])($W, $H, $path);   // lasting marks A6 looks (stop page)
        $svg .= hub_dress_svg($opts['dress'] ?? []);   // 2.9.89: dressing in the circles look too (stop-state layers)
        foreach ($items as $it) $svg .= $it[1];
        foreach ($hotspots as $h) $svg .= hub_hotspot($h, $L);
    }
    if (!empty($opts['debug'])) {
        $n = 0;
        foreach (['exits' => '#d33', 'spots' => '#36c', 'stand' => '#2a2', 'houses' => '#c80'] as $k => $col) {
            foreach ($L[$k] ?? [] as $p) {
                $svg .= '<circle cx="' . (int)$p['x'] . '" cy="' . (int)$p['y'] . '" r="5" fill="' . $col . '"/><text x="' . ((int)$p['x'] + 7) . '" y="' . ((int)$p['y'] + 4) . '" font-size="9" fill="' . $col . '">' . ++$n . ($p['a'] ?? $p['k'] ?? '') . '</text>';
            }
        }
    }
    $svg .= '</svg>';

    // legend: the labels live in HTML, because SVG text is unreadable at phone size
    $leg = '';
    foreach (!empty($opts['noleg']) ? [] : $hotspots as $h) {   // 'noleg': the page draws its own text list under the picture (Shop Street)
        $id = hub_id((string)$h['id']);
        $leg .= '<li><a class="hubchip ' . e((string)($h['cls'] ?? '')) . '" href="' . e((string)$h['href']) . '" data-for="hs-' . $id . '"' . (!empty($h['hl']) ? ' data-hl="' . e((string)$h['hl']) . '"' : '') . (($h['card'] ?? '') !== '' ? ' data-pop="hubpop-' . $id . '"' : '') . '>'
            . '<span class="hubchip-t">' . e((string)($h['label'] ?? '')) . '</span>' . (($h['chip'] ?? '') !== '' ? ' <small class="hubchip-c">' . e((string)$h['chip']) . '</small>' : '') . '</a></li>';
    }
    if (!empty($opts['more']) && empty($opts['noleg'])) $leg .= '<li><a class="hubchip" href="' . e((string)$opts['more']['href']) . '"><span class="hubchip-t">' . e((string)$opts['more']['label']) . '</span></a></li>';
    $out = '<div class="hubscene' . ($chrome ? ' chrome' : '') . (($opts['cls'] ?? '') !== '' ? ' ' . e((string)$opts['cls']) : '') . '" data-hub="' . e($key) . '">' . ($chrome ? '<div class="hubstage">' . $svg . (!empty($opts['nav']) && empty($opts['navbar']) ? hub_navbuttons($opts['nav']['routes'], $opts['nav']['world']) : '') . '</div>' . (!empty($opts['nav']) && !empty($opts['navbar']) ? hub_navbar($opts['nav']['routes'], $opts['nav']['world'], $opts['nav']['extra'] ?? []) : '') . (!empty($opts['street']) ? hub_street($sprites) : '') : $svg . (!empty($opts['nav']) && !empty($opts['navbar']) ? hub_navbar($opts['nav']['routes'], $opts['nav']['world'], $opts['nav']['extra'] ?? []) : '')) . ($leg !== '' ? (!empty($opts['legfold']) ? '<details class="hubfold"><summary>' . e((string)($opts['legtitle'] ?? 'List of places')) . '</summary><ul class="hubleg' . (!empty($opts['legtidy']) ? ' tidy' : '') . '" aria-label="In this picture">' . $leg . '</ul></details>' : '<ul class="hubleg" aria-label="In this picture">' . $leg . '</ul>') : '');

    // cards: one <dialog> per hotspot/sprite with a card. 'open' shows that one (no-JS: it sits open under the picture)
    $open = (string)($opts['open'] ?? '');
    $navCards = [];
    foreach (['routes', 'world'] as $nk) if (!empty($opts['nav'][$nk]['card'])) $navCards[] = ['id' => $nk, 'label' => (string)$opts['nav'][$nk]['title'], 'card' => $opts['nav'][$nk]['card']];
    foreach ($opts['nav']['extra'] ?? [] as $x) if (!empty($x['card']) && empty($x['form'])) $navCards[] = ['id' => (string)$x['id'], 'label' => (string)($x['title'] ?? $x['label']), 'card' => $x['card']];   // 2.8.99c: a round button with its own card (Mossbottom's Mentors)
    foreach (array_merge($hotspots, $sprites, $navCards) as $h) {
        if (($h['card'] ?? '') === '') continue;
        $id = hub_id((string)$h['id']);
        $title = (string)($h['label'] ?? $h['name'] ?? '');
        $out .= '<dialog class="picker hubpop" id="hubpop-' . $id . '" aria-labelledby="hubpop-' . $id . '-t"' . ($open !== '' && hub_id($open) === $id ? ' open' : '') . '><div class="pickbox">'
            . '<div class="pickhead"><h3 id="hubpop-' . $id . '-t">' . e($title) . '</h3><a class="pickx" href="' . e((string)($opts['close_href'] ?? '?')) . '" data-pop-close aria-label="Close">✕</a></div>'
            . '<div class="hubcard">' . $h['card'] . '</div></div></dialog>';
    }

    if (($opts['twin'] ?? true) !== false) {
        $out .= '<details class="hubtwin"' . (!empty($opts['twin_open']) ? ' open' : '') . '><summary>' . e((string)($opts['title'] ?? 'List view')) . ' <small class="muted">(as a list)</small></summary><ul class="hubtwin-l">';
        foreach ($hotspots as $h) {
            $out .= '<li><a href="' . e((string)$h['href']) . '">' . e((string)($h['label'] ?? '')) . '</a>' . (($h['chip'] ?? '') !== '' ? ' <span class="muted">' . e((string)$h['chip']) . '</span>' : '') . '</li>';
        }
        foreach ($sprites as $s) {
            if (($s['href'] ?? '') !== '') $out .= '<li><a href="' . e((string)$s['href']) . '">' . e((string)($s['name'] ?? '')) . '</a> <span class="muted">is here</span></li>';
        }
        $out .= '</ul></details>';
    }
    return $out . (($opts['side'] ?? '') !== '' ? '<div class="hubside">' . $opts['side'] . '</div>' : '') . '</div>';   // 2.9.2: words about the place (town / stop state lines) inside the scene, so a wide screen puts them under the villagers
}

/** The dressing layers: a picture ('src' at x / y / w / h) or ready SVG markup built by the game ('svg', never user text: the Hearth shape of stop_art.php). */
function hub_dress_svg(array $dress): string
{
    $svg = '';
    foreach ($dress as $d) {
        $svg .= '<g class="dress" data-dress="' . e(hub_id((string)$d['k'])) . '">' . (($d['src'] ?? '') !== '' ? '<image class="pix" href="' . e((string)$d['src']) . '" x="' . (int)$d['x'] . '" y="' . (int)$d['y'] . '" width="' . (int)$d['w'] . '" height="' . (int)$d['h'] . '" image-rendering="pixelated"/>' : (string)($d['svg'] ?? '')) . '</g>';
    }
    return $svg;
}
