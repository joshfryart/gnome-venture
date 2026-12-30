<?php
declare(strict_types=1);
// Every village on the mending trail has a picture of its own region, whole, ruined and mending (data/stop_looks.php, tools/stop_states/regions).
// Usage: php tests/region_pictures.php
require __DIR__ . '/rw_app.php';
$uid = rw_app();
foreach (['stops', 'here_layout', 'here_view', 'stop_art', 'adventure', 'mend', 'mend_view'] as $f) require_once APP_ROOT . '/includes/' . $f . '.php';
$dir = APP_ROOT . '/assets/img/scenes/'; $all = here_layouts_all(); $looks = require APP_ROOT . '/includes/data/stop_looks.php';
$who = []; $bad = [];
foreach (R5_MEND as $code => [$slugs]) foreach ($slugs as $s) {
    $loc = q_one('SELECT * FROM locations WHERE slug = ?', [$s]);
    [$key, $L] = here_layout_find($all, 'stop', (string)$loc['landscape'], $s, here_layout_ctx($loc, 'stop')) ?: ['', []];
    foreach (['fixed', 'work', 'ruin'] as $st) {
        $f = stop_art_scene($key, $st);
        if (!is_file($dir . $f) || ($st !== 'fixed' && !stop_art_is_twin($f, $st)) || (getimagesize($dir . $f) ?: [0])[0] !== 480) $bad[] = "$s $st $f";
    }
    if (empty($L['spots'])) $bad[] = "$s has no spots";
    $who[$key][$code] = $s;
}
ok('every village has its whole, mending and ruined picture and its spots', !$bad, implode(', ', $bad));
$shared = array_filter($who, fn($r) => count($r) > 1);
ok('no picture is seen in two regions', !$shared, json_encode($shared));
$own = glob($dir . 'here-stop-*_{mistmoor,maizehollow,sunsprinkle,rainroot}.png', GLOB_BRACE);
ok('42 pictures painted for the regions', count($own) >= 42, (string)count($own));
$bad = [];
foreach ($own as $f) {
    preg_match('/here-stop-([a-z]+)-([a-z]+)_([a-z]+)\.png$/', $f, $m);
    $r = here_layout_find($all, 'stop', $m[2], 'zz', ['type' => $m[1], 'style' => $m[3]]);
    if (!$r || here_layout_file($r[0]) !== basename($f) || here_lint_layout($r[1])) $bad[] = basename($f);
    foreach (['ruin', 'work'] as $st) if (!is_file(substr($f, 0, -4) . '-' . $st . '.png')) $bad[] = basename($f) . ' ' . $st;
}
ok('each is found, with twins and a clean layout', !$bad, implode(', ', $bad));
ok('a style with no picture keeps the shared look', here_layout_find($all, 'stop', 'desert', 'zz', ['type' => 'tower', 'style' => $looks['CA']])[0] === 'stop-tower-desert_adobe');
ok('an admin layout for one place still wins', here_layout_find(['slug:zz' => ['w' => 480]] + $all, 'stop', 'grassland', 'zz', ['type' => 'inn', 'style' => $looks['CA']])[0] === 'slug:zz');
$css = (string)file_get_contents(APP_ROOT . '/assets/mend.css'); $bad = [];
foreach (R5_MEND as $code => [$slugs]) {
    $loc = q_one('SELECT * FROM locations WHERE slug = ?', [$slugs[0]]);
    if (!str_contains(' ' . mend_scene($uid, $loc, mend_place($loc))['cls'] . ' ', " here-$code ") || !str_contains($css, ".here-$code .mflags")) $bad[] = $code;
}
ok('each region has its own flags and lamps', !$bad, implode(' ', $bad));
rw_app_end();
