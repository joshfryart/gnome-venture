<?php
// 2.9.90 art wiring (claude/art-wiring-contract.md): helpers for tests/art_wiring.js and the in-process checks.
//   php tests/art_wiring.php GAME CMD
//   arrange   sprout set up: Lasting marks, act effects, area rebuild and the delve redo on; six looks perks + one reuse perk held; the area's
//             Rebuild milestones held; the 15 delve-only items made. Prints "ready <region code>".
//   render    writes GAME/__artprobe.html: the hosts that need a walk / delve / stop state (delve floors and chips, dvl items, town banner, stop dress
//             and header flag, perk map + stop overlays, the actfx script with its manifest), rendered by the real functions with the files as they are now
//   drop      writes a tiny placeholder PNG (and its -2x where the contract has one) for every file of the contract and the sample perks
//   clean     removes them again
//   list      the dropped files, one per line (game-relative)
//   uid       sprout's user id
//   check     in-process checks (art_drop, the -2x glob, the fx area key, item_icon of a dvl item); ends with "ok"
$game = $argv[1]; $cmd = $argv[2] ?? 'check';
$_SERVER['SCRIPT_NAME'] = '/index.php';
define('GV_TEST_NO_CALENDAR', 1);
require $game . '/includes/bootstrap.php';
require_once $game . '/includes/items.php';
$fails = 0;
function ok(string $what, bool $cond, string $extra = ''): void { global $fails; echo ($cond ? '  ok   ' : '  FAIL ') . $what . ($cond ? '' : "  $extra") . "\n"; if (!$cond) $fails++; }
$u = q_one("SELECT * FROM users WHERE username = 'sprout'"); $uid = (int)$u['id'];
$GLOBALS['CURRENT_USER'] = $u;

const AW_PERKS = ['hammock_between_two_limes' => 'yard', 'whittled_snow_leopard' => 'room', 'woven_basket_lid' => 'room', 'flower_behind_the_ear' => 'avatar',
    'hush_under_the_cedars' => 'today', 'hornbill_overhead' => 'map', 'star_tile_floor' => 'stop'];
const AW_SCENE = 'aw-spring';   // the stop scene key the probe uses (star_tile_floor-<scene>.png)
const AW_ICO = ['olive-badge' => 16, 'spider-web' => 16, 'never-done' => 10, 'tea-price' => 16, 'reed-sprig' => 16, 'guinea-fowl' => 12, 'night-flower' => 12, 'sundial' => 12, 'songline-dot' => 8];
const AW_AREAS = ['na', 'ca', 'nwe', 'cb', 'se', 'sa', 'ee', 'mena', 'csa', 'wca', 'esa', 'ea', 'sea', 'oc'];

/** game-relative path => [w, h, with 2x] of every file the contract names (and the sample perks). */
function aw_files(): array
{
    require_once APP_ROOT . '/includes/delve_loot.php';
    $f = [];
    foreach (['hammer', 'crate', 'scaffold', 'lanterns', 'stamp-mended', 'stamp-stocked', 'stamp-merry', 'ribbon', 'ring', 'wheel', 'bell', 'cart'] as $n) $f['assets/img/actfx/' . $n . '.png'] = [32, 32, true];
    foreach (AW_AREAS as $a) $f['assets/img/actfx/keep-' . $a . '.png'] = [32, 32, true];
    $f['assets/img/actfx/banner-scaffold.png'] = [32, 16, true];
    $f['assets/img/actfx/banner-bunting.png'] = [32, 16, true];
    $f['assets/img/actfx/banner-cart.png'] = [16, 16, true];
    foreach (['glowcap', 'rail-h', 'rail-v', 'rail-ne', 'rail-nw', 'rail-se', 'rail-sw', 'prowler-track'] as $n) $f['assets/img/delve/' . $n . '.png'] = [42, 42, true];
    foreach (['mangrove-root-maze', 'rose-red-canyon-city', 'the-canopy-bridges', 'the-long-wall-walk'] as $d) $f['assets/img/delve/prowler-' . $d . '.png'] = [32, 32, true];
    foreach (['grotto', 'mine', 'roamer', 'flooded', 'plain'] as $m) $f['assets/img/delve/mood-' . $m . '.png'] = [16, 16, true];
    foreach (DV_LOOT as [$slug]) $f['assets/img/items/' . $slug . '.png'] = [64, 64, false];
    $f['assets/img/scenes/here-stop-dress-desk-coast_driftwood.png'] = [20, 14, false];
    foreach (AW_ICO as $n => $px) $f['assets/img/ico/ico-' . $n . '.png'] = [$px, $px, true];
    $f['assets/img/scenes/here-stop-dress-banner-coast_driftwood-2x.png'] = [24, 26, false];
    foreach (AW_PERKS as $k => $host) {
        $row = mark_looks_reg()[$k];
        $f['assets/img/perks/' . $k . ($k === 'star_tile_floor' ? '-' . AW_SCENE : '') . '.png'] = [max(8, (int)$row['box'][2]), max(8, (int)$row['box'][3]), false];
    }
    return $f;
}

function aw_png(string $path, int $w, int $h): void
{
    $im = imagecreatetruecolor($w, $h);
    imagesavealpha($im, true);
    imagefill($im, 0, 0, imagecolorallocatealpha($im, 0, 0, 0, 127));
    imagefilledrectangle($im, 1, 1, max(1, $w - 2), max(1, $h - 2), imagecolorallocate($im, 230, 40, 200));
    @mkdir(dirname($path), 0777, true);
    imagepng($im, $path);
    unset($im);   // GdImage frees itself (PHP 8.0+); imagedestroy() is deprecated in 8.5
}

require_once APP_ROOT . '/includes/stops.php';
require_once APP_ROOT . '/includes/stop_mark_looks.php';

if ($cmd === 'uid') { echo $uid . "\n"; exit(0); }
if ($cmd === 'drop' || $cmd === 'clean' || $cmd === 'list') {
    $n = 0;
    foreach (aw_files() as $rel => [$w, $h, $two]) {
        $paths = [$rel => [$w, $h]] + ($two ? [substr($rel, 0, -4) . '-2x.png' => [2 * $w, 2 * $h]] : []);
        foreach ($paths as $p => [$pw, $ph]) {
            if ($cmd === 'list') { echo $p . "\n"; continue; }
            if ($cmd === 'drop') aw_png(APP_ROOT . '/' . $p, $pw, $ph); else @unlink(APP_ROOT . '/' . $p);
            $n++;
        }
        if (!$two && $cmd !== 'list') @unlink(APP_ROOT . '/' . substr($rel, 0, -4) . '-2x.png');   // a real -2x of a 1x-only probe file (the shipped perk art) would stand in for the placeholder
    }
    if ($cmd !== 'list') echo ($cmd === 'drop' ? 'dropped ' : 'cleaned ') . $n . "\n";
    exit(0);
}

if ($cmd === 'arrange') {
    foreach (['stop_marks_open' => '1', 'act_fx_on' => '1', 'area_rebuild_on' => '1', 'weather_force' => 'sun'] as $k => $v) set_setting($k, $v);
    foreach (['delve_v2', 'dv_moods'] as $k) q('DELETE FROM settings WHERE name = ?', [$k]);
    setting('__reload__');
    q('UPDATE users SET level = 40, energy = 500, tour_step = 0, onboarded = 1, game_minute = 600 WHERE id = ?', [$uid]);
    q("UPDATE expeditions SET status = 'done' WHERE user_id = ? AND status = 'active'", [$uid]);
    q('DELETE FROM stop_marks WHERE user_id = ?', [$uid]);
    $cat = mark_catalogue(); $fake = 900000;
    foreach (array_keys(AW_PERKS) as $k) {
        $p = $cat[$k] ?? null;
        if (!$p) { echo "FAIL no catalogue row $k\n"; exit(1); }
        db_insert('stop_marks', ['user_id' => $uid, 'location_id' => $p['loc_id'] ?: ++$fake, 'bar' => $p['bar'], 'perk_key' => $k, 'filled_on' => gclock_my_date(), 'latched_at' => now(), 'kept' => 0]);
    }
    require_once APP_ROOT . '/includes/delve_loot.php';
    foreach (array_keys(DV_LOOT) as $d) dv_loot_item($d);
    $u = q_one('SELECT * FROM users WHERE id = ?', [$uid]);
    $rid = (int)q_val('SELECT region_id FROM locations WHERE id = ?', [(int)$u['location_id']]);
    require_once APP_ROOT . '/includes/area_rebuild.php';
    $tid = area_rb_anchor($rid);
    q("DELETE FROM stop_prog WHERE user_id = ? AND k LIKE 'rb:%'", [$uid]);
    foreach ([15, 34, 50, 75, 100] as $ms) db_insert('stop_prog', ['user_id' => $uid, 'location_id' => $tid, 'k' => 'rb:' . $ms, 'n' => 1, 'data' => json_encode(['day' => 3]), 'updated_at' => now()]);
    echo 'ready ' . strtolower((string)q_val('SELECT code FROM regions WHERE id = ?', [$rid])) . "\n";
    exit(0);
}

if ($cmd === 'render') {
    require_once APP_ROOT . '/includes/adventure.php';
    require_once APP_ROOT . '/includes/landmarks.php';
    require_once APP_ROOT . '/includes/area_rebuild.php';
    require_once APP_ROOT . '/includes/stop_art.php';
    require_once APP_ROOT . '/includes/hub_scene.php';
    require_once APP_ROOT . '/includes/delve_loot.php';
    $back = q_one('SELECT location_id FROM users WHERE id = ?', [$uid]);
    $sec = [];
    // delve floors (the real dv2_floor_html / dv2_party_html on authored floors, as tests/delve_moods.php plays them)
    $exp = fn() => q_one('SELECT * FROM expeditions WHERE user_id = ? ORDER BY id DESC LIMIT 1', [$uid]);
    foreach (['grotto' => ['Jaguar Root Caves', 'jaguar-root-caves/root_hollow'], 'mine' => ['Snowleopard Ledges', 'snowleopard-ledges/ice_ledge'],
        'roamer' => ['Mangrove Root Maze', 'mangrove-root-maze/root_tangle']] as $mood => [$name, $key]) {
        $lm = q_one("SELECT * FROM landmarks WHERE kind = 'delve' AND name = ?", [$name]);
        if (!$lm) { $sec['delve-' . $mood] = '<p>no ' . e($name) . '</p>'; continue; }
        q("UPDATE expeditions SET status = 'done' WHERE user_id = ? AND status = 'active'", [$uid]);
        q('DELETE FROM walk_scene WHERE user_id = ?', [$uid]);
        q('DELETE FROM landmark_uses WHERE user_id = ?', [$uid]);
        q('UPDATE users SET location_id = ?, energy = 500 WHERE id = ?', [(int)$lm['location_id'], $uid]);
        $uu = q_one('SELECT * FROM users WHERE id = ?', [$uid]); $GLOBALS['CURRENT_USER'] = $uu;
        [$okd, $msg] = delve_start($uu, (int)$lm['id']);
        $e = $exp();
        if (!$okd || !($sc = dv2_scene($e))) { $sec['delve-' . $mood] = '<p>could not start ' . e($name) . ': ' . e((string)$msg) . '</p>'; continue; }
        $f = dv_floors()[$key];
        $sc['st']['f'] = ['k' => $key, 'ti' => $f['tier'], 'kd' => $f['for'][0], 'n' => '0.0', 't' => 30, 'got' => [], 'key' => 0];
        $sc['map'] = $f['map'];
        [$sc['x'], $sc['y']] = $sc['map']['entry'];
        $sc['seen'] = str_repeat('f', (int)ceil($sc['map']['w'] * $sc['map']['h'] / 4));
        $sec['delve-' . $mood] = dv2_party_html($uu, $e, $sc) . dv2_floor_html($uu, $e, $sc, true);
    }
    q("UPDATE expeditions SET status = 'done' WHERE user_id = ? AND status = 'active'", [$uid]);
    q('DELETE FROM walk_scene WHERE user_id = ?', [$uid]);
    q('UPDATE users SET location_id = ? WHERE id = ?', [(int)$back['location_id'], $uid]);
    $uu = q_one('SELECT * FROM users WHERE id = ?', [$uid]); $GLOBALS['CURRENT_USER'] = $uu;
    // delve-only items (item_icon: the Satchel, the chest, the shops)
    $h = '<ul class="aw-items">';
    foreach (DV_LOOT as $d => [$slug]) { $it = dv_loot_item($d); $h .= '<li data-slug="' . e($slug) . '">' . item_icon($it, 'md') . '</li>'; }
    $sec['items'] = $h . '</ul>';
    // the town banner's Rebuild block
    $rid = (int)q_val('SELECT region_id FROM locations WHERE id = ?', [(int)$uu['location_id']]);
    $sec['banner'] = '<div class="stb">' . area_rb_banner_html($uu, $rid) . '</div>';
    // stop states: Wren's desk beside the handcart, the 2x header flag
    $L = ['w' => 480, 'h' => 270, 'spots' => [['k' => 'do', 'box' => [160, 90, 320, 200]]]];
    $sec['stop'] = '<svg class="aw-scene" viewBox="0 0 480 270" width="480" height="270">' . hub_dress_svg(stop_art_dress($L, ['hearth', 'hearthcart'], 'coast')) . '</svg>'
        . '<p class="aw-flag">' . stop_art_hearth_mark(['landscape' => 'coast'], 'sart-hflag-chip') . ' Hearth</p>';
    // perk looks on the two hosts that need a walk or a stop page
    $naLoc = (int)q_val("SELECT l.id FROM locations l JOIN regions r ON r.id = l.region_id WHERE r.code = 'SA' LIMIT 1");
    $mm = mark_looks_map($uu, ['kind' => 'delve', 'from_id' => $naLoc, 'level' => 1], 'rainforest', ['x0' => 0, 'y0' => 0], ['x' => 4, 'y' => 4], null);
    $sec['perk-map'] = $mm['css'] . '<div class="aw-box">' . $mm['svg'] . '</div>';
    $css = '';
    $node = q_one("SELECT * FROM locations WHERE kind = 'village' AND stop_type = 'spring' ORDER BY id LIMIT 1");   // a hot spring: star_tile_floor fits (type=spring)
    $cb = mark_looks_stop_cb($uu, $node, AW_SCENE, $css, ['type' => 'spring']);
    $sec['perk-stop'] = '<svg class="aw-scene" viewBox="0 0 480 270" width="480" height="270">' . ($cb ? $cb(480, 270, '') : '') . '</svg>' . $css;
    // lasting-marks info icons (s6a / s6b A5): the helper every flag uses
    $h = '<ul class="aw-ico">';
    foreach (AW_ICO as $n => $px) $h .= '<li data-n="' . e($n) . '">' . ($n === 'never-done' ? art_drop_img('assets/img/ico/ico-never-done.png', 10, 10, 'mkf-ico') ?: '•' : ico_drop($n, '★', $px)) . '</li>';
    $sec['ico'] = $h . '</ul>';
    $o = '<!doctype html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><title>art probe</title>'
        . '<link rel="stylesheet" href="' . e(url('assets/style.css')) . '"><link rel="stylesheet" href="' . e(url('assets/rebuild.css')) . '"><link rel="stylesheet" href="' . e(url('assets/actfx.css')) . '">'
        . '<script src="' . e(url('assets/actfx.js')) . '" defer' . layout_afx_art() . '></script></head><body><main class="aw">';
    foreach ($sec as $k => $v) $o .= '<section id="aw-' . e($k) . '">' . $v . '</section>';
    file_put_contents(APP_ROOT . '/__artprobe.html', $o . '</main></body></html>');
    echo "rendered\n";
    exit(0);
}

// check: in-process
echo "== art_drop\n";
$t = 'assets/img/delve/aw-probe.png';
@unlink(APP_ROOT . '/' . $t);
ok('a missing file: null, no img', art_drop($t) === null && art_drop_img($t, 16, 16, 'x') === '' && art_drop_href($t) === '');
ok('outside the four folders, a -2x name or a bad name: never', art_drop('assets/img/gyard/ground.png') === null && art_drop('assets/img/delve/../x.png') === null && art_drop('assets/img/delve/X Y.png') === null);
aw_png(APP_ROOT . '/assets/img/delve/aw-probe2.png', 4, 4); aw_png(APP_ROOT . '/assets/img/delve/aw-probe2-2x.png', 8, 8);
$im = art_drop_img('assets/img/delve/aw-probe2.png', 16, 16, 'k');
ok('a file and its 2x: img with srcset, no style attribute', str_contains($im, 'aw-probe2.png') && str_contains($im, 'aw-probe2-2x.png') && str_contains($im, ' 2x"') && !str_contains($im, 'style='), $im);
ok('the svg href takes the 2x', str_contains(art_drop_href('assets/img/delve/aw-probe2.png'), 'aw-probe2-2x.png'));
ok('a -2x name is not a 1x picture', art_drop('assets/img/delve/aw-probe2-2x.png') === null);
@unlink(APP_ROOT . '/assets/img/delve/aw-probe2.png'); @unlink(APP_ROOT . '/assets/img/delve/aw-probe2-2x.png');

echo "== stop dress: a -2x banner never stands in for the 1x\n";
require_once APP_ROOT . '/includes/stop_art.php';
$tmp = APP_ROOT . '/assets/img/scenes/here-stop-dress-awtest-coast_aaa-2x.png';
aw_png($tmp, 4, 4);
ok('only a -2x file: no dress prop', stop_art_dress_file('awtest', 'coast') === '');
@unlink($tmp);

echo "== act effect: the area key\n";
require_once APP_ROOT . '/includes/act_fx.php';
set_setting('stop_marks_open', '1'); set_setting('act_fx_on', '1'); setting('__reload__');
ok('a clean payload keeps its six keys when no area is given', array_keys(act_fx_clean(['k' => 'check'])) === ['k', 'r', 'i', 'latch', 'ms', 'crate']);
ok('ms with a region code: a (lower case); a bad one is dropped', (act_fx_clean(['ms' => 100, 'a' => 'MENA'])['a'] ?? '') === 'mena' && !isset(act_fx_clean(['ms' => 100, 'a' => 'x"y'])['a']));
act_fx_take(); act_fx_note(['k' => 'check', 'r' => 'win']); act_fx_note(['ms' => 100, 'a' => 'na']);
ok('merged: the area rides along', (act_fx_take()['a'] ?? '') === 'na');

echo "== delve rails: which tile\n";
require_once APP_ROOT . '/includes/adventure.php';
$rails = ['rail-h', 'rail-v', 'rail-ne', 'rail-sw'];   // rail-nw / rail-se left out: a missing corner uses rail-h
foreach (['h', 'v', 'ne', 'nw', 'se', 'sw'] as $n) { @unlink(APP_ROOT . '/assets/img/delve/rail-' . $n . '.png'); @unlink(APP_ROOT . '/assets/img/delve/rail-' . $n . '-2x.png'); }
foreach ($rails as $n) aw_png(APP_ROOT . '/assets/img/delve/' . $n . '.png', 4, 4);
$m = ['w' => 5, 'h' => 5, 't' => ['.....', '.=...', '.==..', '..==.', '.....']];   // (1,1) n-s; (1,2) n+e; (2,2) w+s; (2,3) n+e... see below
$ra = function (int $x, int $y) use (&$m): string { return (string)preg_replace('/^.*\/|\.png.*$/', '', dv2_rail_art($m, $x, $y)); };
// (1,1): s only = rail-v; (1,2): n + e = rail-ne; (2,2): w + s = rail-sw; (2,3): n + e = rail-ne; (3,3): w only = rail-h
ok('rail-v, corners named by the sides the rail leaves, rail-h', $ra(1, 1) === 'rail-v' && $ra(1, 2) === 'rail-ne' && $ra(2, 2) === 'rail-sw' && $ra(3, 3) === 'rail-h',
    json_encode([$ra(1, 1), $ra(1, 2), $ra(2, 2), $ra(3, 3)]));
$m = ['w' => 3, 'h' => 3, 't' => ['...', '.==', '.=.']];   // (1,1): e + s = rail-se, not drawn
ok('a corner that is not drawn uses rail-h', $ra(1, 1) === 'rail-h', $ra(1, 1));
foreach ($rails as $n) @unlink(APP_ROOT . '/assets/img/delve/' . $n . '.png');

echo "== perk looks: the egg's season file, drawn-per-scene keys\n";
$dir = sys_get_temp_dir() . '/awperks' . getmypid(); @mkdir($dir); $GLOBALS['gv_perk_img_dir'] = $dir;
aw_png($dir . '/egg_on_the_windowsill-autumn.png', 12, 14);
q('DELETE FROM stop_marks WHERE user_id = ?', [$uid]);
$cat = mark_catalogue();
foreach (['egg_on_the_windowsill', 'star_tile_floor'] as $k) db_insert('stop_marks', ['user_id' => $uid, 'location_id' => $cat[$k]['loc_id'] ?: 900001, 'bar' => $cat[$k]['bar'], 'perk_key' => $k, 'filled_on' => gclock_my_date(), 'latched_at' => now(), 'kept' => 0]);
mark_held($uid, true);
$sv = mark_looks_svg($uid, 'room', mark_look_env($uid, 'room', ['dp' => 'day', 'se' => 'autumn']));
ok('autumn: the egg is egg_on_the_windowsill-autumn.png', str_contains($sv, 'egg_on_the_windowsill-autumn.png'), $sv);
$sv = mark_looks_svg($uid, 'room', mark_look_env($uid, 'room', ['dp' => 'day', 'se' => 'spring']));
ok('spring (not drawn): the reused ico-egg.png', str_contains($sv, 'ico/ico-egg.png') && !str_contains($sv, '-autumn'), $sv);
ok('star_tile_floor: not drawable with no scene file', !mark_look_drawable('star_tile_floor'));
aw_png($dir . '/star_tile_floor-some-scene.png', 8, 8);
ok('star_tile_floor: drawable once one scene file exists (the chip stops saying picture coming)', mark_look_drawable('star_tile_floor'));
array_map('unlink', glob($dir . '/*.png')); @rmdir($dir); unset($GLOBALS['gv_perk_img_dir']);
q('DELETE FROM stop_marks WHERE user_id = ?', [$uid]); mark_held($uid, true);

echo "== delve-only items: item_icon\n";
require_once APP_ROOT . '/includes/delve_loot.php';
$it = dv_loot_item('firefly-caves');
$p = APP_ROOT . '/assets/img/items/dvl-firefly-jar.png';
@unlink($p);
ok('no picture: the emoji', item_icon($it) === '🫙', item_icon($it));
echo ($fails ? $fails . " FAILED\n" : "ok\n");
