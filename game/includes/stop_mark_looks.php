<?php
declare(strict_types=1);
/**
 * Lasting marks, A6 "looks" (perk plan s7): the 78 looks perks draw a small picture or shape on their page, behind stop_marks_open.
 * Data: includes/data/mark_looks.php (host, condition tokens, box, picture or shape). A picture is the file assets/img/perks/<key>.png
 * (+ -2x, + -<variant>) when it exists, else the reused game picture of the row, else nothing (the header chip says "picture coming").
 * Everything here returns '' / [] with lasting marks off or nothing held, without a query. A look never breaks a page (errors are logged).
 * Looks are decoration: aria-hidden, CSS motion only (assets/marklooks.css, off under prefers-reduced-motion).
 */

function mark_looks_reg(): array
{
    static $r = null;
    return $r ??= require __DIR__ . '/data/mark_looks.php';
}

/** The looks perks the gnome holds (catalogue order, each key once); [] with lasting marks off or $uid < 1, with no query. */
function mark_looks_held(int $uid): array
{
    if ($uid < 1 || !mark_hooks_on()) return [];
    require_once __DIR__ . '/stops.php';
    $reg = mark_looks_reg();
    $held = [];
    foreach (mark_held($uid) as $p) if ($p['family'] === 'A6' && isset($reg[$p['key']])) $held[$p['key']] = $p;
    $out = [];
    foreach (mark_catalogue() as $k => $p) if (isset($held[$k])) $out[$k] = $p;
    return $out;
}

/** The facts the looks conditions read. $x (host facts: weather, land, planted ...) overrides. Only call when something is held. */
function mark_look_env(int $uid, string $host, array $x = []): array
{
    require_once __DIR__ . '/festival.php';
    require_once __DIR__ . '/hollow_clock.php';
    $date = gclock_my_date();
    $prev = date('Y-m-d', strtotime($date . ' UTC') - 86400);
    $here = $uid > 0 ? mark_ctx_here($uid) : [];
    $region = (string)($x['region'] ?? ($here['region'] ?? ''));
    $weatherRegion = $region !== '' ? $region : null;
    $hour = gclock_my_hour();
    $env = [
        'uid' => $uid, 'host' => $host, 'date' => $date, 'prev' => $prev,
        'we' => $x['we'] ?? gclock_my_weather($weatherRegion),
        'we_prev' => $x['we_prev'] ?? hollow_weather($weatherRegion, $prev),
        'dp' => hollow_daypart($hour), 'hour' => $hour, 'se' => hollow_season($date),
        'fest' => festival_active() !== null,
        'land' => (string)($here['land'] ?? ''), 'region' => $region,
    ];
    return $x + $env;
}

/** A fact of $env (a closure is asked once). */
function mark_look_fact(array &$env, string $k)
{
    $v = $env[$k] ?? false;
    if ($v instanceof Closure) $v = $env[$k] = $v();
    return $v;
}

/** PURE: does every `when` token of the row hold in $env? (tokens: we= we!= after_rain dp= dp!= hour=a-b morning se= fest odds=N land= region= type= delve= built= and the flags planted flower ripe watered torch0 full3 coastwalk cook_busy) */
function mark_look_fits(array $row, array $env): bool
{
    $rainy = ['rain', 'storm'];
    foreach ($row['when'] ?? [] as $t) {
        if (!preg_match('/^([a-z0-9_]+)(!=|=)?(.*)$/', $t, $m)) return false;
        [$k, $op, $v] = [$m[1], $m[2], $m[3]];
        $list = $v === '' ? [] : explode(',', $v);
        switch ($k) {
            case 'we': case 'dp': case 'se': case 'land': case 'region': case 'type':
                $has = in_array((string)($env[$k] ?? ''), $list, true);
                if ($op === '!=' ? $has : !$has) return false;
                break;
            case 'after_rain':
                if (!in_array((string)($env['we'] ?? ''), $rainy, true) && !in_array((string)($env['we_prev'] ?? ''), $rainy, true)) return false;
                break;
            case 'hour':
                [$a, $b] = array_map('intval', explode('-', $v) + [1 => '0']);
                $h = (int)($env['hour'] ?? 0);
                if ($h < $a || $h > $b) return false;
                break;
            case 'morning':
                $h = (int)($env['hour'] ?? 0);
                if ($h < (int)(hollow_daypart_hours()[0]) || $h > 11) return false;
                break;
            case 'fest':
                if (empty($env['fest'])) return false;
                break;
            case 'odds':
                if (crc32(($row['key'] ?? '') . '|' . ($env['uid'] ?? 0) . '|' . ($env['date'] ?? '')) % max(1, (int)$v) !== 0) return false;
                break;
            case 'built':
                if (!isset(($env['built'] ?? [])[$v])) return false;
                break;
            case 'delve':
                if ((string)($env['delve'] ?? '') !== $v) return false;
                break;
            case 'planted': case 'flower': case 'ripe': case 'watered': case 'torch0': case 'full3': case 'coastwalk': case 'cook_busy':
                if (!mark_look_fact($env, $k)) return false;
                break;
            default:
                return false;
        }
    }
    return true;
}

/** The looks of a host that fit now: rows of held keys, each with 'key' and 'name'. [] with nothing held. */
function mark_looks_on(int $uid, string $host, array $env): array
{
    $held = mark_looks_held($uid);
    if (!$held) return [];
    $out = [];
    foreach (mark_looks_reg() as $key => $row) {
        if ($row['host'] !== $host || !isset($held[$key])) continue;
        $row = $row + ['key' => $key, 'name' => (string)$held[$key]['name']];
        try { if (mark_look_fits($row, $env)) $out[] = $row; } catch (Throwable $e) { error_log('mark look ' . $key . ': ' . $e->getMessage()); }
    }
    return $out;
}

/** The picture of a look: perks/<key>[-<variant>][-2x].png, else the reused game picture; url('assets/img/...') or ''. */
function mark_look_src(string $key, string $reuse = '', string $variant = ''): string
{
    if (!preg_match('/^[a-z0-9_]+$/', $key) || ($variant !== '' && !preg_match('/^[a-z0-9_-]+$/', $variant))) return '';
    static $cache = [];
    $dir = (string)($GLOBALS['gv_perk_img_dir'] ?? '');
    $ck = $dir . '|' . $key . '|' . $reuse . '|' . $variant;
    if (isset($cache[$ck])) return $cache[$ck];
    $fs = $dir !== '' ? $dir : APP_ROOT . '/assets/img/perks';
    $bases = $variant !== '' ? [$key . '-' . $variant, $key] : [$key];
    foreach ($bases as $n) if (is_file($fs . '/' . $n . '.png')) return $cache[$ck] = url('assets/img/perks/' . $n . (is_file($fs . '/' . $n . '-2x.png') ? '-2x' : '') . '.png');   // 2.9.90: the 1x is the switch; its -2x (drawn at the box size) when there
    if ($reuse !== '' && preg_match('~^[a-z0-9/_-]+\.png$~', $reuse) && is_file(APP_ROOT . '/assets/img/' . $reuse)) return $cache[$ck] = url('assets/img/' . $reuse);
    return $cache[$ck] = '';
}

/** Is there anything to see for this perk now (a shape, or a picture that exists)? */
function mark_look_drawable(string $key): bool
{
    $row = mark_looks_reg()[$key] ?? null;
    if (!$row) return true;
    if ($row['prim'] !== 'img') return true;
    if ($row['host'] === 'stop' || ($row['variant'] ?? '') === 'season') {   // 2.9.90: drawn per scene / per season only (star_tile_floor-<scene>.png, egg-<season>.png): any one counts
        $dir = (string)($GLOBALS['gv_perk_img_dir'] ?? '') ?: APP_ROOT . '/assets/img/perks';
        if (glob($dir . '/' . $key . '-*.png')) return true;
    }
    return mark_look_src($key, (string)($row['reuse'] ?? '')) !== '';
}

/** The stylesheet link, the first time a look renders in a request. */
function mark_looks_css(): string
{
    static $done = false;
    if ($done) return '';
    $done = true;
    return '<link rel="stylesheet" href="' . e(url('assets/marklooks.css?v=' . APP_VERSION)) . '">';
}

/** One <image> of a picture look at x,y (copies spread by the row). */
function mark_look_images(array $row, string $src, array $env, float $ox = 0, float $oy = 0): string
{
    [$x, $y, $w, $h] = $row['box'];
    $n = max(1, (int)($row['n'] ?? 1));
    $s = (int)($row['size'] ?? 0);
    $cls = 'mkl-i' . (!empty($row['fx']) && ($row['spread'] ?? '') !== 'orbit' ? ' mkl-fx-' . $row['fx'] : '') . (!empty($row['variant']) && ($row['variant'] === 'season') ? ' se-' . ($env['se'] ?? '') : '');
    $h2 = '';
    for ($i = 0; $i < $n; $i++) {
        $px = $x + $ox; $py = $y + $oy; $pw = $s ?: $w; $ph = $s ?: $h;
        switch ($row['spread'] ?? '') {
            case 'ellipse': $a = 2 * M_PI * $i / $n; $px = $x + $w / 2 + cos($a) * ($w / 2 - $pw / 2) - $pw / 2 + $ox; $py = $y + $h / 2 + sin($a) * ($h / 2 - $ph / 2) - $ph / 2 + $oy; break;
            case 'line': $px = $x + $i * ($w - $pw) / max(1, $n - 1) + $ox; $py = $y + ($i % 2 ? 2 : 0) + $oy; break;
            case 'diag': $px = $x + $i * ($w + 6) + $ox; $py = $y + $i * ($h + 6) + $oy; break;
            case 'orbit': $a = 2 * M_PI * $i / $n; $px = $ox + cos($a) * 40 - $pw / 2; $py = $oy + sin($a) * 40 - $ph / 2; break;
        }
        $h2 .= '<image class="' . $cls . '" href="' . e(mark_look_href($src)) . '" x="' . round($px, 1) . '" y="' . round($py, 1) . '" width="' . $pw . '" height="' . $ph . '" image-rendering="pixelated" preserveAspectRatio="xMidYMid meet"/>';
    }
    return $h2;
}

/** url('x') -> x (the helpers hand back the url() result already). */
function mark_look_href(string $src): string
{
    return $src;
}

/** The SVG shape of a code-drawn look, in host units. */
function mark_look_shape(array $row, array $env): string
{
    [$x, $y, $w, $h] = $row['box'];
    $fx = !empty($row['fx']) ? ' mkl-fx-' . $row['fx'] : '';
    switch ($row['prim']) {
        case 'shadow':
            return '<ellipse class="mkl-shadow" cx="' . ($x + $w / 2) . '" cy="' . ($y + $h / 2) . '" rx="8" ry="4" fill="#1d2b3a" opacity=".35"/>';
        case 'milkyway':
            $d = '';
            for ($i = 0; $i < 40; $i++) {   // fixed spread along a diagonal band (no randomness)
                $t = ($i * 37 % 40) / 40;
                $d .= '<circle cx="' . round($t * 480, 1) . '" cy="' . round(8 + $t * 60 + (($i * 13 % 9) - 4) * 3, 1) . '" r="1" fill="#fff" opacity=".7"/>';
            }
            return $d;
        case 'kite':
            return '<g class="mkl-kite' . $fx . '"><path d="M' . ($x + 13) . ' ' . $y . ' l7 9 -7 9 -7 -9z" fill="#d0453a"/><path d="M' . ($x + 13) . ' ' . ($y + 18) . ' q-6 12 0 22 q6 8 0 12" stroke="#5a3a2a" fill="none" stroke-width="1"/>'
                . '<circle cx="' . ($x + 11) . '" cy="' . ($y + 28) . '" r="2" fill="#d0453a"/><circle cx="' . ($x + 15) . '" cy="' . ($y + 38) . '" r="2" fill="#d0453a"/><circle cx="' . ($x + 11) . '" cy="' . ($y + 46) . '" r="2" fill="#d0453a"/><circle cx="' . ($x + 14) . '" cy="' . ($y + 51) . '" r="2" fill="#d0453a"/></g>';
        case 'flags':
            $cols = ['#2f6fd0', '#f2f2f2', '#d0453a', '#3a9a4a', '#f2c230'];
            $s = '<g class="mkl-flags' . $fx . '"><line x1="10" y1="124" x2="118" y2="132" stroke="#5a3a2a" stroke-width="1"/>';
            foreach ($cols as $i => $c) $s .= '<rect x="' . (14 + $i * 21) . '" y="' . (125 + $i * 1.6) . '" width="9" height="11" fill="' . $c . '"/>';
            return $s . '</g>';
        case 'petals':
            $s = '';
            for ($i = 0; $i < 8; $i++) $s .= '<ellipse class="mkl-petal" cx="' . (60 + $i * 52) . '" cy="' . (20 + ($i * 31 % 90)) . '" rx="3" ry="2" fill="#f6b6c8"/>';
            return $s;
        case 'aurora':
            return '<rect class="mkl-aurora' . $fx . '" x="0" y="0" width="480" height="80" fill="url(#mkl-aur)"/><defs><linearGradient id="mkl-aur" x1="0" y1="0" x2="1" y2="0"><stop offset="0" stop-color="#3fd68a"/><stop offset="1" stop-color="#8a5ad6"/></linearGradient></defs>';
        case 'cross':
            $s = '';
            foreach ([[410, 20], [410, 44], [398, 32], [422, 30], [415, 38]] as [$cx, $cy]) $s .= '<circle cx="' . $cx . '" cy="' . $cy . '" r="1.6" fill="#fff"/>';
            return $s;
        case 'pinwheel':
            $fast = in_array($env['we'] ?? '', ['wind', 'storm'], true) ? ' fast' : '';
            $cx = $x + 10; $cy = $y + 10;
            $cols = ['#d0453a', '#f2c230', '#2f6fd0', '#3a9a4a'];
            $s = '<g class="mkl-pin' . $fast . '"><circle cx="' . $cx . '" cy="' . $cy . '" r="9" fill="none"/>';
            foreach ($cols as $i => $c) { $a = $i * M_PI / 2; $s .= '<path d="M' . $cx . ' ' . $cy . ' L' . round($cx + cos($a) * 9, 1) . ' ' . round($cy + sin($a) * 9, 1) . ' L' . round($cx + cos($a + 0.8) * 9, 1) . ' ' . round($cy + sin($a + 0.8) * 9, 1) . ' z" fill="' . $c . '"/>'; }
            return $s . '</g>';
        case 'bead':
            $glow = ($env['dp'] ?? '') === 'dusk' ? ' glow' : '';
            return '<g class="mkl-bead' . $glow . '"><line x1="452" y1="120" x2="452" y2="140" stroke="#5a3a2a" stroke-width="1"/><circle cx="452" cy="140" r="3.5" fill="#e39a2b"/></g>';
        case 'tint':
            return '<rect class="mkl-bluedoor" x="' . $x . '" y="' . $y . '" width="' . $w . '" height="' . $h . '" fill="#3f7fd6" opacity=".55"/>';
        case 'wake':
            [$gx, $gy, $dx, $dy] = [(float)($env['gx'] ?? 0), (float)($env['gy'] ?? 0), (float)($env['dx'] ?? 0), (float)($env['dy'] ?? 1)];   // (dx,dy) = the way the gnome last stepped; the wake trails back from it
            $ex = $gx - $dx * 60; $ey = $gy - $dy * 60;
            return '<g class="mkl-wake" opacity=".6" stroke="#fff" stroke-width="2" stroke-linecap="round"><line x1="' . round($gx - $dy * 4, 1) . '" y1="' . round($gy + $dx * 4, 1) . '" x2="' . round($ex - $dy * 10, 1) . '" y2="' . round($ey + $dx * 10, 1) . '"/><line x1="' . round($gx + $dy * 4, 1) . '" y1="' . round($gy - $dx * 4, 1) . '" x2="' . round($ex + $dy * 10, 1) . '" y2="' . round($ey - $dx * 10, 1) . '"/></g>';
        case 'shimmer':
            return '<rect class="mkl-shimmer" x="' . ((float)($env['W'] ?? 0) - 70) . '" y="0" width="70" height="' . (float)($env['H'] ?? 0) . '" fill="#ffe9a8" opacity=".25"/>';
        case 'prints':
            $pts = $env['prints'] ?? [];
            $n = count($pts);
            $s = '<g class="mkl-prints">';
            foreach ($pts as $i => [$px, $py]) {
                $op = round(0.15 + 0.45 * ($n > 1 ? $i / ($n - 1) : 1), 2);
                $s .= '<ellipse cx="' . ($px - 5) . '" cy="' . ($py + 3) . '" rx="3" ry="2" fill="#6b4a2a" opacity="' . $op . '"/><ellipse cx="' . ($px + 5) . '" cy="' . ($py - 3) . '" rx="3" ry="2" fill="#6b4a2a" opacity="' . $op . '"/>';
            }
            return $s . '</g>';
        case 'fireflies':
            $gx = (float)($env['gx'] ?? 0); $gy = (float)($env['gy'] ?? 0);
            $s = '';
            foreach ([[-18, -10], [14, -16], [-6, 18]] as $i => [$ox, $oy]) $s .= '<circle class="mkl-fly" cx="' . ($gx + $ox) . '" cy="' . ($gy + $oy) . '" r="2.5" fill="#f6f08a"/>';
            return $s;
        case 'mere':
            $W = (float)($env['W'] ?? 100); $H = (float)($env['H'] ?? 100); $src = (string)($env['src'] ?? '');
            $top = round($H * 0.78, 1);
            $img = $src !== '' ? '<g clip-path="url(#mkl-mere-c)"><image href="' . e($src) . '" x="0" y="0" width="' . $W . '" height="' . $H . '" preserveAspectRatio="none" transform="matrix(1 0 0 -1 0 ' . ($H * 2) . ')" opacity=".3"/></g>' : '';
            return '<defs><clipPath id="mkl-mere-c"><rect x="0" y="' . $top . '" width="' . $W . '" height="' . ($H - $top) . '"/></clipPath></defs>' . $img . '<rect class="mkl-mere" x="0" y="' . $top . '" width="' . $W . '" height="' . round($H - $top, 1) . '" fill="#3f7fd6" opacity=".18"/>';
        case 'lamps':
            $W = (float)($env['W'] ?? 100); $H = (float)($env['H'] ?? 100);
            $s = '<path d="M0 ' . round($H * .06, 1) . ' Q' . round($W / 2, 1) . ' ' . round($H * .16, 1) . ' ' . $W . ' ' . round($H * .06, 1) . '" fill="none" stroke="#5a3a2a" stroke-width="1"/>';
            for ($i = 0; $i < 9; $i++) {
                $t = ($i + 0.5) / 9;
                $cx = round($t * $W, 1); $cy = round($H * 0.06 + 4 * $t * (1 - $t) * $H * 0.05, 1);
                $s .= '<circle class="mkl-lampglow" cx="' . $cx . '" cy="' . $cy . '" r="3" fill="#ffd56a"/>';
            }
            return $s;
    }
    return '';
}

/** A look that is a picture or a code shape inside an SVG host: '' when it has nothing to show. */
function mark_look_one_svg(array $row, array $env): string
{
    $key = $row['key'];
    try {
        $inner = '';
        if ($row['host'] === 'stop' && $row['prim'] === 'img') { $row['box'] = [0, 0, (float)($env['W'] ?? 100), (float)($env['H'] ?? 100)]; $row['variant'] = (string)($env['scene'] ?? ''); }   // the floor overlay: the whole scene, one picture per scene
        if ($row['prim'] === 'img') {
            $var = (string)($row['variant'] ?? '');
            if ($var === 'season') $var = (string)($env['se'] ?? '');   // 2.9.90: the painted egg's -spring / -summer / -autumn / -winter file (was looked up as "-season")
            $src = mark_look_src($key, (string)($row['reuse'] ?? ''), $var);
            if ($src === '') return '';
            if (($row['variant'] ?? '') === 'season' && $var !== '' && str_contains($src, '/' . $key . '-' . $var)) unset($row['variant']);   // 2.9.90: the drawn season egg is its own colours (no hue-rotate)
            $ox = $oy = 0;
            if ($row['host'] === 'map') { $ox = (float)($env['gx'] ?? 0); $oy = (float)($env['gy'] ?? 0); }
            if ($row['host'] === 'map' && ($row['spread'] ?? '') !== 'diag') { $ox = 0; $oy = 0; }
            if (($row['spread'] ?? '') === 'diag') { $ox = (float)($env['gx'] ?? 0) - 20; $oy = (float)($env['gy'] ?? 0) - 20; }
            // map corner boxes: negative numbers count from the right / bottom edge
            if ($row['host'] === 'map' && ($row['spread'] ?? '') === '') {
                $row['box'][0] = $row['box'][0] < 0 ? (float)($env['W'] ?? 0) + $row['box'][0] : $row['box'][0];
                $row['box'][1] = $row['box'][1] < 0 ? (float)($env['H'] ?? 0) + $row['box'][1] : $row['box'][1];
            }
            $inner = mark_look_images($row, $src, $env, $ox, $oy);
            if (($row['spread'] ?? '') === 'orbit') $inner = '<g transform="translate(' . round((float)($env['gx'] ?? 0), 1) . ' ' . round((float)($env['gy'] ?? 0), 1) . ')"><g class="mkl-orbit">' . $inner . '</g></g>';   // the gulls circle the gnome
            if (!empty($row['glow'])) $inner = '<circle class="mkl-lampglow" cx="' . ($row['box'][0] + $row['box'][2] / 2) . '" cy="' . ($row['box'][1] + $row['box'][3] / 2) . '" r="' . (int)$row['glow'] . '"/>' . $inner;
            if (($row['spread'] ?? '') === 'line') $inner = '<polyline points="' . $row['box'][0] . ',' . ($row['box'][1] + 2) . ' ' . ($row['box'][0] + $row['box'][2]) . ',' . ($row['box'][1] + 2) . '" fill="none" stroke="#e8e2d0" stroke-width="1"/>' . $inner;
            if (!empty($row['extra']) && ($s2 = mark_look_src($key . '_b', $row['extra'][0])) !== '') $inner .= '<image class="mkl-i mkl-fx-' . ($row['fx'] ?? 'rise') . '" href="' . e($s2) . '" x="' . $row['extra'][1] . '" y="' . $row['extra'][2] . '" width="' . $row['extra'][3] . '" height="' . $row['extra'][4] . '" image-rendering="pixelated"/>';
        } elseif ($row['prim'] === 'tint') {
            $src = mark_look_src($key);
            $inner = $src !== '' ? mark_look_images(['prim' => 'img'] + $row, $src, $env) : mark_look_shape($row, $env);
        } else {
            $inner = mark_look_shape($row, $env);
        }
        return $inner === '' ? '' : '<g class="mkl" data-mkl="' . e($key) . '">' . $inner . '</g>';
    } catch (Throwable $e) {
        error_log('mark look ' . $key . ': ' . $e->getMessage());
        return '';
    }
}

/** The SVG looks of a host (yard, room, map, kitchen, delve, stop), in host units. '' for none. */
function mark_looks_svg(int $uid, string $host, array $env): string
{
    $h = '';
    foreach (mark_looks_on($uid, $host, $env) as $row) $h .= mark_look_one_svg($row, $env);
    return $h;
}

/** The stylesheet link to put in HTML BEFORE an <svg> that holds $looks (a link inside an svg does nothing); '' when $looks is empty. */
function mark_looks_css_for(string $looks): string
{
    return $looks === '' ? '' : mark_looks_css();
}

/** One HTML look (<img> for a picture, <i> for a CSS shape); '' when its picture does not exist. */
function mark_look_html_one(array $row): string
{
    $key = $row['key'];
    try {
        $cls = 'mkl mkl-k-' . $key . (!empty($row['fx']) ? ' mkl-fx-' . $row['fx'] : '');
        if ($row['prim'] === 'img') {
            $src = mark_look_src($key, (string)($row['reuse'] ?? ''), (string)($row['variant'] ?? ''));
            if ($src === '') return '';
            return '<img class="' . $cls . '" src="' . e($src) . '" alt="" aria-hidden="true" width="' . (int)$row['box'][2] . '" height="' . (int)$row['box'][3] . '">';
        }
        return '<i class="' . $cls . '" aria-hidden="true">' . e((string)($row['text'] ?? '')) . '</i>';
    } catch (Throwable $e) {
        error_log('mark look ' . $key . ': ' . $e->getMessage());
        return '';
    }
}

/** The HTML looks of a host (today, satchel). */
function mark_looks_html(int $uid, string $host, array $env): string
{
    $h = '';
    foreach (mark_looks_on($uid, $host, $env) as $row) $h .= mark_look_html_one($row);
    return $h === '' ? '' : mark_looks_css() . $h;
}

/** The Today header's looks in their places: ['cls' => extra classes of the box, 'in' => inside it, 'drum' => after the hollow chip, 'cedar' => after the name], all '' for none. */
function mark_looks_today(array $u): array
{
    $out = ['cls' => '', 'in' => '', 'drum' => '', 'cedar' => ''];
    $uid = (int)($u['id'] ?? 0);
    if (!mark_looks_held($uid)) return $out;
    try {
        foreach (mark_looks_on($uid, 'today', mark_look_env($uid, 'today')) as $row) {
            $k = $row['key'];
            if ($k === 'the_amber_hour') { $out['cls'] .= ' mkl-amber'; continue; }
            $h = mark_look_html_one($row);
            if ($h === '') continue;
            if ($k === 'rhythm_in_the_feet') $out['drum'] .= $h;
            elseif ($k === 'hush_under_the_cedars') $out['cedar'] .= $h;
            else $out['in'] .= $h;
        }
        if ($out['cls'] !== '' || $out['in'] !== '' || $out['drum'] !== '' || $out['cedar'] !== '') $out['in'] = mark_looks_css() . $out['in'];
    } catch (Throwable $e) {
        error_log('mark looks today: ' . $e->getMessage());
        return ['cls' => '', 'in' => '', 'drum' => '', 'cedar' => ''];
    }
    return $out;
}

/** The image-backed looks of the garden as a thin strip of small pictures (the Beds tab: reachable when the Yard picture is off). */
function mark_looks_strip_html(int $uid, array $env): string
{
    $h = '';
    foreach (mark_looks_on($uid, 'yard', $env) as $row) {
        if ($row['prim'] !== 'img') continue;
        $src = mark_look_src($row['key'], (string)($row['reuse'] ?? ''), (string)($row['variant'] ?? ''));
        if ($src === '') continue;
        $h .= '<img class="mkl-strip-i" src="' . e($src) . '" alt="" aria-hidden="true" title="' . e($row['name']) . '" width="32" height="32">';
    }
    return $h === '' ? '' : mark_looks_css() . '<div class="mkl-strip" aria-hidden="true">' . $h . '</div>';
}

/** [css link, svg looks] of one host for a gnome; ['', ''] when nothing is held or fits. $x = host facts for mark_look_env. */
function mark_looks_host(int $uid, string $host, array $x = []): array
{
    if (!mark_looks_held($uid)) return ['', ''];
    try {
        $svg = mark_looks_svg($uid, $host, mark_look_env($uid, $host, $x));
    } catch (Throwable $e) {
        error_log('mark looks ' . $host . ': ' . $e->getMessage());
        return ['', ''];
    }
    return [mark_looks_css_for($svg), $svg];
}

/** Avatar looks (picture layers over the front gnome): $svg with the layers added before its closing tag. $only = keys allowed (the Today portrait shows just the mittens). */
function mark_looks_avatar(array $u, string $svg, array $only = []): string
{
    $uid = (int)($u['id'] ?? 0);
    if (!mark_looks_held($uid) || ($p = strrpos($svg, '</svg>')) === false) return $svg;
    try {
        $x = [];
        if (setting('weather_regions') === '1' && $uid !== (int)(current_user()['id'] ?? 0) && function_exists('hollow_user_region')) {
            $x['we'] = hollow_weather(hollow_user_region($u));   // another gnome's profile: the weather where they are
        }
        $env = mark_look_env($uid, 'avatar', $x);
        $big = str_contains($svg, 'viewBox="0 0 64 80"');
        [$w, $h] = $big ? [64, 80] : [80, 100];
        $layers = '';
        foreach (mark_looks_on($uid, 'avatar', $env) as $row) {
            if ($only && !in_array($row['key'], $only, true)) continue;
            $src = mark_look_src($row['key'], (string)($row['reuse'] ?? ''));
            if ($src === '') continue;
            $layers .= '<image class="mkl mkl-av" data-mkl="' . e($row['key']) . '" href="' . e($src) . '" x="0" y="0" width="' . $w . '" height="' . $h . '" image-rendering="pixelated" aria-hidden="true"/>';
        }
        if ($layers === '') return $svg;
        return substr($svg, 0, $p) . $layers . substr($svg, $p);
    } catch (Throwable $e) {
        error_log('mark looks avatar: ' . $e->getMessage());
        return $svg;
    }
}

/** The garden's facts for the looks conditions: weather of the plot's region (today and the day before), and lazy tile facts. */
function mark_looks_plot_facts(array $plot, array $built): array
{
    $pid = (int)$plot['id'];
    $date = gclock_on() ? gclock_plot_date($pid) : gclock_my_date();
    $prev = date('Y-m-d', strtotime($date . ' UTC') - 86400);
    $tiles = function () use ($pid): array {
        static $c = [];
        return $c[$pid] ??= q('SELECT t.growth_seconds, t.last_watered, t.planted_at, t.growth_updated_at, t.plant_id, p.kind, p.grow_minutes FROM plot_tiles t JOIN plants p ON p.id = t.plant_id WHERE t.plot_id = ? AND t.plant_id IS NOT NULL', [$pid])->fetchAll();
    };
    return [
        'we' => garden_weather_on($pid), 'we_prev' => garden_weather_on($pid, $prev), 'built' => $built,
        'planted' => fn() => (bool)array_filter($tiles(), fn($t) => $t['kind'] !== 'cover'),
        'flower' => fn() => (bool)array_filter($tiles(), fn($t) => $t['kind'] === 'flower' && (int)$t['growth_seconds'] * 2 >= (int)$t['grow_minutes'] * 60),
        'ripe' => fn() => (bool)array_filter($tiles(), fn($t) => in_array($t['kind'], ['fruit', 'tree', 'nut'], true) && (int)$t['growth_seconds'] >= (int)$t['grow_minutes'] * 60),
        'watered' => fn() => (bool)array_filter($tiles(), fn($t) => $t['last_watered'] && ts($t['last_watered']) >= time() - 86400),
    ];
}

/** The tile-walk map's looks: ['cls' => classes for .tmwrap, 'svg' => overlay svg (in map units) or '', 'css' => link]. */
function mark_looks_map(array $u, array $exp, string $land, array $win, array $sc, ?array $walk): array
{
    $none = ['cls' => '', 'svg' => '', 'css' => ''];
    $uid = (int)($u['id'] ?? 0);
    if (!mark_looks_held($uid)) return $none;
    try {
        $C = TM_UNIT;
        require_once __DIR__ . '/adventure.php';
        $region = mark_region_code((int)(exp_scene($exp)['region_id'] ?? 0));
        $gx = ($sc['x'] - $win['x0'] + 0.5) * $C;
        $gy = ($sc['y'] - $win['y0'] + 0.5) * $C;
        [$dx, $dy] = [0.0, 1.0];
        $prints = [];
        if ($walk && count($walk['p']) > 1) {
            $p = $walk['p'];
            [$a, $b] = [$p[count($p) - 2], $p[count($p) - 1]];
            $len = sqrt(($b[0] - $a[0]) ** 2 + ($b[1] - $a[1]) ** 2);
            if ($len > 0) { $dx = ($b[0] - $a[0]) / $len; $dy = ($b[1] - $a[1]) / $len; }
            foreach ($p as $pt) $prints[] = [($pt[0] - $win['x0'] + 0.5) * $C, ($pt[1] - $win['y0'] + 0.5) * $C];
        }
        $env = mark_look_env($uid, 'map', ['land' => $land, 'region' => $region, 'W' => DM_VIEW * $C, 'H' => DM_VIEW * $C, 'gx' => $gx, 'gy' => $gy, 'dx' => $dx, 'dy' => $dy, 'prints' => $prints]);
        $cls = '';
        foreach (mark_looks_on($uid, 'map', $env) as $row) if ($row['prim'] === 'class') $cls .= ' ' . $row['cls'];
        $svg = mark_looks_svg($uid, 'map', $env);
        if ($svg === '' && $cls === '') return $none;
        return ['cls' => $cls, 'svg' => $svg === '' ? '' : '<svg class="mkl-map" viewBox="0 0 ' . (DM_VIEW * $C) . ' ' . (DM_VIEW * $C) . '" preserveAspectRatio="none" aria-hidden="true" focusable="false">' . $svg . '</svg>', 'css' => mark_looks_css()];
    } catch (Throwable $e) {
        error_log('mark looks map: ' . $e->getMessage());
        return $none;
    }
}

/** The delve floor's looks: ['glow' => torch glow colour or '', 'svg' => fireflies overlay (map units) or '', 'css' => link]. $torch = torch steps left, $slug = dv2_slug of the delve. */
function mark_looks_delve(array $u, array $exp, int $torch, string $slug, array $win, int $px, int $py): array
{
    $none = ['glow' => '', 'svg' => '', 'css' => ''];
    $uid = (int)($u['id'] ?? 0);
    if (!mark_looks_held($uid)) return $none;
    try {
        $C = TM_UNIT;
        require_once __DIR__ . '/adventure.php';
        $region = mark_region_code((int)(exp_scene($exp)['region_id'] ?? 0));
        $env = mark_look_env($uid, 'delve', ['region' => $region, 'torch0' => $torch <= 0, 'delve' => $slug, 'gx' => ($px - $win['x0'] + 0.5) * $C, 'gy' => ($py - $win['y0'] + 0.5) * $C]);
        $glow = '';
        foreach (mark_looks_on($uid, 'delve', $env) as $row) if ($row['prim'] === 'glow' && $glow === '') $glow = (string)$row['color'];   // registry order: the moss wins
        $svg = mark_looks_svg($uid, 'delve', $env);
        if ($glow === '' && $svg === '') return $none;
        return ['glow' => $glow, 'svg' => $svg === '' ? '' : '<svg class="mkl-map" viewBox="0 0 ' . (DM_VIEW * $C) . ' ' . (DM_VIEW * $C) . '" preserveAspectRatio="none" aria-hidden="true" focusable="false">' . $svg . '</svg>', 'css' => mark_looks_css()];
    } catch (Throwable $e) {
        error_log('mark looks delve: ' . $e->getMessage());
        return $none;
    }
}

/** The stop page's looks as hub_scene's 'looks' callback: fn(viewBox width, height, backdrop path) => svg. $cssOut gets the stylesheet link to put before the picture. */
function mark_looks_stop_cb(array $u, array $node, string $sceneKey, string &$cssOut, array $x = []): ?Closure
{
    $uid = (int)($u['id'] ?? 0);
    if (!mark_looks_held($uid)) return null;
    return function (int $W, int $H, string $src) use ($uid, $node, $sceneKey, &$cssOut, $x): string {
        try {
            $region = mark_region_code((int)($node['region_id'] ?? 0));
            $env = mark_look_env($uid, 'stop', ['land' => (string)($node['landscape'] ?? ''), 'region' => $region, 'type' => (string)($node['stop_type'] ?? ''), 'W' => $W, 'H' => $H, 'scene' => $sceneKey,
                'src' => $src !== '' ? url($src) : '', 'full3' => fn() => count(mark_latched($uid, (int)$node['id'])) === 3] + $x);
            $svg = mark_looks_svg($uid, 'stop', $env);
            if ($svg !== '') $cssOut = mark_looks_css();
            return $svg;
        } catch (Throwable $e) {
            error_log('mark looks stop: ' . $e->getMessage());
            return '';
        }
    };
}

/** Does a plaque / bar of a stop in this region wear the marigold garland (garland_round_the_plaque held, stop in the Spicepeak region)? */
function mark_looks_garland(int $uid, int $locId): bool
{
    if (!mark_hooks_on() || $uid < 1) return false;
    $held = mark_looks_held($uid);
    if (!isset($held['garland_round_the_plaque'])) return false;
    $l = mark_loc_row($locId);
    return $l && mark_region_code((int)$l['region_id']) === 'CSA';
}

/** The satchel's band (100% x 40px above the shelves): wax-print lining, falling gold sand, a hermit crab. '' for none. */
function mark_looks_satchel(array $u): string
{
    $uid = (int)($u['id'] ?? 0);
    if (!mark_looks_held($uid)) return '';
    try {
        $env = mark_look_env($uid, 'satchel', ['coastwalk' => function () use ($uid): bool {
            require_once __DIR__ . '/adventure.php';
            $e = q_one("SELECT * FROM expeditions WHERE user_id = ? AND status = 'done' ORDER BY id DESC LIMIT 1", [$uid]);
            return $e && (string)(exp_scene($e)['land'] ?? '') === 'coast';
        }]);
        $cls = '';
        $in = '';
        foreach (mark_looks_on($uid, 'satchel', $env) as $row) {
            $k = $row['key'];
            if ($k === 'wax_print_awnings') $cls .= ' mkl-wax-' . (count(array_filter(mark_held($uid), fn($p) => $p['region'] === 'WCA')) % 6);
            elseif ($k === 'goldsand_in_the_turn_ups') { $in .= '<span class="mkl mkl-sand" aria-hidden="true">' . str_repeat('<i></i>', 12) . '</span>'; }
            else $in .= mark_look_html_one($row);
        }
        if ($cls === '' && $in === '') return '';
        return mark_looks_css() . '<div class="mkl-band' . $cls . '" aria-hidden="true">' . $in . '</div>';
    } catch (Throwable $e) {
        error_log('mark looks satchel: ' . $e->getMessage());
        return '';
    }
}

/** The CSS-class looks of a host that fit now: key => class (the page adds the class where the look belongs). [] for none (no query with nothing held). */
function mark_looks_classes(int $uid, string $host, array $x = []): array
{
    if (!mark_looks_held($uid)) return [];
    try {
        $out = [];
        foreach (mark_looks_on($uid, $host, mark_look_env($uid, $host, $x)) as $row) if ($row['prim'] === 'class') $out[$row['key']] = (string)$row['cls'];
        return $out;
    } catch (Throwable $e) {
        error_log('mark looks classes: ' . $e->getMessage());
        return [];
    }
}
