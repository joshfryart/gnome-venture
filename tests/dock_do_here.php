<?php
// 2.9.89: the dock's "Do here" strip on the Here page lists EVERY doable thing at the place that its picture does not show (includes/here_view.php
// here_extra_list / here_extra_do, assets/dock.js hereDo). Before 2.9.89 the server sent only three of them (and left out the ones done today), so the rest
// appeared only after a reload.
//   php tests/dock_do_here.php GAME_DIR            the PHP checks: for every rest stop and every town, each doable kind is on the picture or among the hidden cards
//   php tests/dock_do_here.php GAME_DIR arrange    for tests/dock_do_here.js: stand "sprout" at a rest stop with one "Do" front and many activities (prints "ready <stop id> <extras>")
// An installed game with player "sprout" (walk.sh installs one).
$_SERVER['SCRIPT_NAME'] = '/here.php';
require $argv[1] . '/includes/bootstrap.php';
require_once $argv[1] . '/includes/here_view.php';
require_once $argv[1] . '/includes/stops.php';
require_once $argv[1] . '/includes/local.php';
require_once $argv[1] . '/includes/dock.php';
require_once $argv[1] . '/includes/crafting.php';   // the haven pictures' panel (landmark_panel) draws shop tiles
require_once $argv[1] . '/includes/landmarks.php';
$mode = $argv[2] ?? '';
$fails = 0;
function ok(string $what, bool $cond, string $extra = ''): void { global $fails; echo ($cond ? '  ok   ' : '  FAIL ') . $what . ($cond ? '' : "  $extra") . "\n"; if (!$cond) $fails++; }
function js($v): string { return json_encode($v, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES); }

/** The picture of a place: [kind, layout, spots] (null when it has no picture). */
function pic(array $u, array $n): ?array
{
    $kind = here_kind($n);
    $f = here_layout_find(here_layouts_all(), $kind, (string)($n['landscape'] ?? ''), (string)$n['slug'], here_layout_ctx($n, $kind));
    if (!$f) return null;
    return [$kind, $f[1], here_spots($u, $n, $f[1], 'here.php', $kind)];
}
/** Arrange: sprout (level 57, energy 200, no tour) at a rest stop on a road whose picture has one "Do" front, with many activities today (stop_extra 8), none done. */
function arrange(): array
{
    set_setting('nav_dock', '1'); set_setting('gnav_on', '1'); set_setting('stop_extra', '8'); setting('__reload__');
    $u = q_one("SELECT * FROM users WHERE username = 'sprout'");
    q('UPDATE users SET level = 57, energy = 200, tour_step = 0 WHERE id = ?', [$u['id']]);
    q("UPDATE expeditions SET status = 'done' WHERE user_id = ? AND status = 'active'", [$u['id']]);
    $u = q_one('SELECT * FROM users WHERE id = ?', [$u['id']]);
    $GLOBALS['CURRENT_USER'] = $u;
    $best = null;
    foreach (q("SELECT * FROM locations WHERE kind = 'village' ORDER BY region_id, sort_order, id")->fetchAll() as $n) {
        if (here_kind($n) !== 'stop') continue;
        $p = pic($u, $n); if (!$p) continue;
        $do = count(array_filter($p[1]['spots'] ?? [], fn($s) => ($s['as'] ?? $s['k']) === 'do'));
        $shops = count(array_filter($p[1]['spots'] ?? [], fn($s) => ($s['as'] ?? $s['k']) === 'shops'));
        if ($do !== 1 || $shops) continue;
        $cnt = count(stop_pool($n, null, (int)$u['id'])['offer']);
        if (!$best || $cnt > $best[1]) $best = [$n, $cnt];
        if ($cnt >= 10) break;
    }
    if (!$best) { echo "FAIL no rest stop with one Do front\n"; exit(1); }
    $n = $best[0];
    q('UPDATE users SET location_id = ?, home_village_id = ?, arrived_at = ? WHERE id = ?', [$n['id'], $n['id'], date('Y-m-d H:i:s'), $u['id']]);
    q('DELETE FROM stop_log WHERE user_id = ?', [$u['id']]);
    $u = q_one('SELECT * FROM users WHERE id = ?', [$u['id']]);
    $GLOBALS['CURRENT_USER'] = $u;
    return [$u, $n];
}

// 2.9.90 rebuild the area (plan sections 7.1, 8): 'fx' = Lasting marks and act animations on, and, when includes/repair_needs.php is absent, a stand-in
// that says the stop's repair gate holds (the 📦 tile); prints "fx ready <stub 0|1>". 'fxoff' = the stand-in removed, the switches back to 0.
const DDH_STUB = '/includes/repair_needs.php';
if ($mode === 'fx' || $mode === 'fxoff') {
    $f = $argv[1] . DDH_STUB;
    $mine = is_file($f) && str_contains((string)file_get_contents($f), 'dock_do_here stand-in');
    if ($mode === 'fxoff') {
        if ($mine) unlink($f);
        set_setting('stop_marks_open', '0'); set_setting('act_fx_on', '0');
        echo "fx off\n"; exit(0);
    }
    set_setting('stop_marks_open', '1'); set_setting('act_fx_on', '1'); set_setting('repair_items_on', '1'); setting('__reload__');
    $u = q_one("SELECT * FROM users WHERE username = 'sprout'");
    q('DELETE FROM stop_log WHERE user_id = ?', [$u['id']]);
    q('UPDATE users SET energy = 200, game_minute = 600 WHERE id = ?', [$u['id']]);
    // 3.0.05 stop jobs v2: Do here is three jobs now (no plain act to tap), so the strip's "Stock the larder" card is the thing done: its stage-1 goods are in the Satchel
    $at = q_one('SELECT * FROM locations WHERE id = ?', [(int)$u['location_id']]);
    if ($at && function_exists('stop_job_place') && stop_job_place($at)) {
        foreach (stop_job2_def($at, 'larder')['stages'][0]['items'] as [$gs, $gq]) { q('DELETE FROM user_items WHERE user_id = ? AND item_id = ?', [$u['id'], item_id_by_slug($gs)]); give_item((int)$u['id'], item_id_by_slug($gs), $gq); }
        foreach (['jl', 'jc'] as $pfx) q('DELETE FROM stop_prog WHERE user_id = ? AND location_id = ? AND k LIKE ?', [$u['id'], $at['id'], $pfx . ':%']);
        foreach (['larder', 'cheer'] as $bar) { q('DELETE FROM stop_prog WHERE user_id = ? AND location_id = ? AND k = ?', [$u['id'], $at['id'], 'meter:' . $bar]); q('DELETE FROM stop_marks WHERE user_id = ? AND location_id = ? AND bar = ?', [$u['id'], $at['id'], $bar]); }   // the strip's earlier activities moved the bars: a job with no rows starts from its bar, so start from nothing (stage 1 = the goods given above)
        mark_latched((int)$u['id'], (int)$at['id'], true);
    }
    if (!is_file($f)) {
        file_put_contents($f, "<?php\ndeclare(strict_types=1);\n// dock_do_here stand-in for the repair crates file (plan section 4 signatures): the gate of every village holds.\n"
            . "function repair_gates_on(): bool { return stop_marks_on() && setting('repair_items_on') === '1'; }\n"
            . "function repair_gate_state(int \$uid, array \$loc): array { return [0, 34, 1, 0, []]; }\n"
            . "function repair_gate_filter(int \$uid, array \$loc, int \$cur, int \$pts): int { return \$pts; }\n"
            . "function repair_gate_lines(int \$uid, array \$loc): array { return []; }\n"
            . "function repair_gate_row_html(int \$uid, array \$loc): string { return '<div id=\"crate\">📦 crate (stand-in)</div>'; }\n");
        $mine = true;
    }
    echo 'fx ready ' . ($mine ? 1 : 0) . "\n";
    exit(0);
}

if ($mode === 'arrange') {
    [$u, $n] = arrange();
    $p = pic($u, $n);
    echo 'ready ' . (int)$n['id'] . ' ' . count(here_extra_list($u, $n, $p[2], $p[0], $p[1])) . "\n";
    exit(0);
}

echo "== a rest stop with one Do front and many activities: all of them are on the picture or in the Do here cards\n";
[$u, $n] = arrange();
[$kind, $L, $spots] = pic($u, $n);
$offer = stop_pool($n, null, (int)$u['id'])['offer'];
$x = here_extra_list($u, $n, $spots, $kind, $L);
$fronts = array_values(array_filter($spots, fn($s) => preg_match('/^s-do(-\d+)?$/', (string)$s['id'])));
ok('the stop offers more than four activities today (arrange)', count($offer) > 4, (string)count($offer));
ok('the picture has one Do front', count($fronts) === 1, js(array_column($spots, 'id')));
ok('every activity not on the picture is a hidden card (not capped at three)', count($x) === count($offer) - 1, js([count($x), count($offer)]));
ok('the cards are the acts after the front, none twice', array_column(array_column($x, 'a'), 'slug') === array_column(array_slice($offer, 1), 'slug') && count(array_unique(array_column(array_column($x, 'a'), 'slug'))) === count($x), js(array_column(array_column($x, 'a'), 'slug')));
$html = here_view($u, $n);
ok('the page has one dialog[data-xname] per card', substr_count($html, 'data-xname=') === count($x), js([substr_count($html, 'data-xname='), count($x)]));
ok('each card carries its icon and its energy cost', substr_count($html, 'data-xicon=') === count($x) && preg_match('/data-energy="\d+"/', $html) === 1, '');
$a2 = $x[1]['a'];
q('INSERT INTO stop_log (user_id, location_id, visit_key, day, act, kind, at) VALUES (?, ?, ?, ?, ?, ?, ?)', [$u['id'], $n['id'], stop_visit_key($u), gclock_my_date(), (string)$a2['slug'], (string)$a2['kind'], date('Y-m-d H:i:s')]);
$x2 = here_extra_list($u, $n, $spots, $kind, $L);
ok('an activity done today stays in the list (greyed), it does not drop out', count($x2) === count($x) && in_array((string)$a2['slug'], array_column(array_column($x2, 'a'), 'slug'), true), js(count($x2)));
$last = end($x2);
ok('done today goes last and says so', $last['done'] === true && (string)$last['a']['slug'] === (string)$a2['slug'], js([$last['a']['slug'], $last['done']]));
$html2 = here_view($u, $n);
ok('its card is marked data-done and shows "Done today"', (bool)preg_match('/<dialog[^>]*data-xname="[^"]*"[^>]*data-done="1"[^>]*>.*?Done today/s', $html2), '');
q('DELETE FROM stop_log WHERE user_id = ?', [$u['id']]);
$dock = dock_actions($u, 'here.php');
ok('the dock\'s left piece is Do here (hereDo)', ($dock['L']['label'] ?? '') === 'Do here' && !empty($dock['L']['remote']['hereDo']), js($dock['L']['label'] ?? null));

echo "== every rest stop and every town: each doable kind is on the picture or in the hidden cards\n";
$missStop = []; $missTown = []; $checked = ['stop' => 0, 'town' => 0];
set_setting('stop_extra', '2'); setting('__reload__');
foreach (q("SELECT * FROM locations WHERE kind IN ('village', 'market', 'hub', 'haven') ORDER BY id")->fetchAll() as $loc) {
    $p = pic($u, $loc); if (!$p) continue;
    [$k2, $L2, $sp2] = $p;
    $x3 = here_extra_list($u, $loc, $sp2, $k2, $L2);
    if (stop_is_place($loc)) {
        $checked['stop']++;
        $shown = [];
        foreach ($sp2 as $s) if (preg_match('/^s-(do|shops)/', (string)$s['id'])) $shown[] = (string)$s['id'];
        $nFront = count(array_filter($shown, fn($i) => str_starts_with($i, 's-do')));
        $stall = array_filter($shown, fn($i) => str_starts_with($i, 's-shops')) !== [];
        $pool = stop_pool($loc, null, (int)$u['id'])['offer'];
        $onPic = array_column(array_slice($stall ? array_values(array_filter($pool, fn($a) => !in_array($a['kind'], ['buy', 'snack'], true))) : $pool, 0, $nFront), 'slug');
        if ($stall) $onPic = array_merge($onPic, array_column(array_filter($pool, fn($a) => in_array($a['kind'], ['buy', 'snack'], true)), 'slug'));
        $inMenu = array_column(array_column(array_filter($x3, fn($e) => $e['t'] === 'act'), 'a'), 'slug');
        foreach ($pool as $a) if (!in_array($a['slug'], $onPic, true) && !in_array($a['slug'], $inMenu, true)) $missStop[] = $loc['name'] . ':' . $a['slug'];
        if (array_intersect($onPic, $inMenu)) $missStop[] = $loc['name'] . ': twice ' . implode(',', array_intersect($onPic, $inMenu));
    }
    if ($k2 === 'town') {
        $checked['town']++;
        $ids = array_column($sp2, 'label');
        $inMenu = array_column(array_column(array_filter($x3, fn($e) => $e['t'] === 'spot'), 's'), 'id');
        foreach (here_town_spots($loc) as $tk => $ts) {
            if (!in_array($tk, ['green', 'teahouse', 'board', 'library'], true) && !preg_match('/^special\d*$/', $tk)) continue;
            if (!in_array((string)$ts['name'], $ids, true) && !in_array($ts['id'], $inMenu)) $missTown[] = $loc['name'] . ':' . $tk;
        }
    }
}
ok('rest stops checked (' . $checked['stop'] . ')', $checked['stop'] > 50, js($checked));
ok('towns checked (' . $checked['town'] . ')', $checked['town'] >= 10, js($checked));
ok('no rest-stop activity is missing from both the picture and the cards (nor in both)', $missStop === [], js(array_slice($missStop, 0, 8)));
ok('no town place is missing from both the picture and the cards (the third special place)', $missTown === [], js(array_slice($missTown, 0, 8)));
$hub = here_hub_node();
if ($hub) {
    $p = pic($u, $hub);
    $xh = here_extra_list($u, $hub, $p[2], $p[0], $p[1], true);
    $hv = here_hub_view($u);
    ok('Mossbottom (here.php?hub=1): its places without a slot are cards too', count($xh) > 0 && substr_count($hv, 'data-xname=') === count($xh), js([substr_count($hv, 'data-xname='), count($xh)]));
}
echo $fails ? "$fails FAILED\n" : "ok\n";
exit($fails ? 1 : 0);
