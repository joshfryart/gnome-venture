<?php
// 2.9.89 Map tab region tags (includes/map_v2.php map2_region_tag, includes/maps.php road_board): on a region's Map tab, a stop or place of a
// NEIGHBOURING region (drawn on this map across the border) carries a small chip with its region's name in the "Near" sheet and the stop list;
// this region's own places carry none, so a crowded list stays quiet. The old region panel's road boards tag a stop across the border the same way.
// Run by map_region_tags.sh on a walk.sh install: php tests/map_region_tags.php GAME
$GAME = rtrim($argv[1] ?? '', '/');
$_SERVER['SCRIPT_NAME'] = '/index.php';
require $GAME . '/includes/bootstrap.php';
require_once APP_ROOT . '/includes/maps.php';
require_once APP_ROOT . '/includes/map_v2.php';
require_once APP_ROOT . '/includes/region_layout.php';
$fails = 0;
function ok(string $what, bool $cond, string $extra = ''): void { global $fails; echo ($cond ? 'ok   ' : 'FAIL ') . $what . ($cond ? '' : "  ($extra)") . "\n"; if (!$cond) $fails++; }
$was = [];
foreach (['map_v2_open', 'world_v2_open', 'seals_open'] as $k) { $was[$k] = (string)setting($k); set_setting($k, '1'); }
setting('__reload__');
if (setting('world_v2_done') !== '1') { require_once APP_ROOT . '/includes/world_v2.php'; world_v2_boot(); setting('__reload__'); }   // an install with the Hollow features off: World v2's one-time changes (as map_gates.php does)
map_v2_flush();
$u = q_one("SELECT * FROM users WHERE username = 'sprout'");
ok('player sprout', (bool)$u);
$checked = 0; $tagged = 0;
foreach (['NA', 'NWE', 'CA', 'CB', 'SA'] as $code) {
    $rid = (int)q_val('SELECT id FROM regions WHERE code = ?', [$code]);
    $name = (string)q_val('SELECT gnomish_name FROM regions WHERE id = ?', [$rid]);
    $M = map2_model($u, $rid, 0, 0, 0);
    if (!$M) { ok("$code is on Map v2", false); continue; }
    $sheet = map2_sheet_html($M); $stops = map2_stops_html($M);
    $bad = [];
    foreach ($M['groups'] as $sid => $list) foreach (array_merge([$sid], $list) as $id) {
        $reg = (string)q_val('SELECT g.gnomish_name FROM locations l JOIN regions g ON g.id = l.region_id WHERE l.id = ?', [$id]);
        $row = preg_match('~<li class="mv2-row[^"]*" id="mv2-r-' . $id . '">(.*?)</li>~s', $sheet, $m) ? $m[1] : null;
        if ($row === null) { $bad[] = "$id no row"; continue; }
        $has = str_contains($row, 'class="tag rtag"');
        $checked++;
        if ($reg !== $name) { $tagged++; if (!$has || !str_contains($row, '>' . e($reg) . '</span>')) $bad[] = "$id ($reg) has no chip"; }
        elseif ($has) $bad[] = "$id ($reg, own region) has a chip";
    }
    ok("$code: every sheet row across the border has its region chip, no own-region row has one", !$bad, implode('; ', array_slice($bad, 0, 4)));
    $sbad = [];
    foreach ($M['groups'] as $sid => $list) {
        $reg = (string)q_val('SELECT g.gnomish_name FROM locations l JOIN regions g ON g.id = l.region_id WHERE l.id = ?', [$sid]);
        $row = preg_match('~<a class="mv2-stopl"[^>]*data-stop="' . $sid . '"[^>]*>(.*?)</a>~s', $stops, $m) ? $m[1] : '';
        if (($reg !== $name) !== str_contains($row, 'rtag')) $sbad[] = "$sid ($reg)";
    }
    ok("$code: the stop list tags only stops across the border", !$sbad, implode('; ', $sbad));
}
ok("some rows are across a border (the check is not empty): $tagged of $checked", $checked > 20 && $tagged > 0, "$tagged/$checked");
// the old region panel (Map v2 off): a road board's stops across the border
set_setting('map_v2_open', '0'); setting('__reload__'); map_v2_flush();
$na = (int)q_val("SELECT id FROM regions WHERE code = 'NA'");
$panel = region_panel($u, $na);
$foreign = (int)q_val("SELECT COUNT(*) FROM roads r JOIN locations t ON t.id = r.a_town OR t.id = r.b_town WHERE t.region_id = ? AND t.kind = 'market'", [$na]);
ok('region panel: the road boards are there', $foreign > 0 && str_contains($panel, 'class="metro'));
$own = q_one("SELECT gnomish_name FROM regions WHERE id = ?", [$na])['gnomish_name'];
preg_match_all('~<span class="mname">([^<]*)<small class="tag rtag">([^<]*)</small>~', $panel, $mm, PREG_SET_ORDER);
ok('region panel: stops across the border carry their region chip, never this region\'s name', count($mm) > 0 && !array_filter($mm, fn($x) => html_entity_decode($x[2]) === $own), (string)count($mm));
foreach ($was as $k => $v) set_setting($k, $v);
echo $fails ? "$fails FAILED\n" : "ok\n";
exit($fails ? 1 : 0);
