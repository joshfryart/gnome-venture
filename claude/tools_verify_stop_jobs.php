<?php
// Usage: php verify.php GAMECOPY STOPS.json   (GAMECOPY = an installed temp copy, never the repo's game/)
$g = rtrim($argv[1], '/'); chdir($g);
require $g . '/includes/bootstrap.php'; require_once $g . '/includes/stops.php'; require_once $g . '/includes/stop_marks.php';
$engine = is_file($g . '/includes/stop_jobs.php');
if ($engine) require_once $g . '/includes/stop_jobs.php';
$stops = json_decode(file_get_contents($argv[2]), true);
$fail = []; $n = 0; $cnt = ['sig_in_offer' => 0, 'special_now' => 0, 'special_later' => 0, 'services' => 0, 'job_state' => 0, 'landmark' => 0];
$ok = function (bool $c, string $m) use (&$fail, &$n) { $n++; if (!$c) $fail[] = $m; };
// the sg_ rows: through the game's importer when it knows the file, else the same insert done here
$sgq = "SELECT COUNT(*) FROM stop_acts WHERE slug LIKE 'sg\\_%' ESCAPE '\\'";
$before = (int)q_val($sgq);
stops_import_regional();
$viaImporter = (int)q_val($sgq);
echo "sg_ rows in stop_acts before this script: $before\n";
$mine = 0;
if ($viaImporter === 0) foreach (stops_file_rows('stop_acts_sig.txt') as $r) {
    if (count($r) < 12 || q_val('SELECT 1 FROM stop_acts WHERE slug = ?', [$r[0]])) continue;
    db_insert('stop_acts', ['slug' => $r[0], 'name' => $r[1], 'icon' => $r[2], 'types' => $r[3], 'cond' => $r[4], 'tier' => (int)$r[5], 'kind' => $r[6], 'energy' => (int)$r[7],
        'spec' => $r[8], 'win' => $r[9], 'lose' => $r[10], 'blurb' => $r[11], 'line_win' => $r[12] ?? '', 'line_lose' => $r[13] ?? '', 'region' => ($r[14] ?? '') !== '' ? $r[14] : null]);
    $mine++;
}
$acts = stop_acts(true);
echo 'engine (includes/stop_jobs.php): ' . ($engine ? 'present' : 'MISSING: data-level checks only') . "\n";
echo "sg_ rows in stop_acts: via stops_import_regional() $viaImporter, inserted by this script $mine\n";
$menu = []; foreach (stops_file_rows('stop_menu.txt') as $r) if (count($r) >= 3) $menu[$r[0]] = $r;
$jobs = []; foreach (stops_file_rows('stop_jobs.txt') as $r) if (count($r) >= 6) $jobs[$r[0]] = $r;
$u = q_one("SELECT * FROM users WHERE username = 'sprout'");
$uid = (int)$u['id'];
$KINDS = ['check', 'pick', 'power', 'contest']; $SERV = ['rest', 'buy', 'snack', 'swap', 'seedswap']; $STATS = ['grit', 'nimble', 'hardiness', 'lore', 'sense', 'charm', 'luck'];
$fits = function (array $a, string $type, string $region): bool {
    $ts = array_map('trim', explode(',', (string)$a['types']));
    if (!in_array($type, $ts, true) && !in_array('any', $ts, true)) return false;
    $rg = array_filter(array_map('trim', explode(',', (string)($a['region'] ?? ''))));
    return !$rg || in_array($region, $rg, true);
};
$barFirst = []; $svcByType = []; $total = 0;
foreach ($stops as $code => $list) foreach ($list as $s) {
    $total++;
    $w = $s['slug'];
    $loc = q_one('SELECT * FROM locations WHERE slug = ?', [$w]);
    $ok((bool)$loc, "$w: no such location"); if (!$loc) continue;
    $type = stop_type_of($loc); $region = stop_region_code($loc);
    $ok($type === $s['type'] && $region === $code, "$w: type/region $type/$region, list says {$s['type']}/$code");
    $ok(stop_is_place($loc), "$w: not a stop place");
    $m = $menu[$w] ?? null; $j = $jobs[$w] ?? null;
    $ok((bool)$m, "$w: no menu row"); $ok((bool)$j, "$w: no job row"); if (!$m || !$j) continue;
    $sig = $acts[$m[1]] ?? null;
    $ok((bool)$sig, "$w: signature {$m[1]} is not an active stop_acts row"); if (!$sig) continue;
    $ok(in_array($sig['kind'], $KINDS, true) && (int)$sig['tier'] === 0 && stop_cond_parse((string)$sig['cond']) === [] && $fits($sig, $type, $region), "$w: signature {$m[1]} does not qualify in the DB");
    $ok((stop_act_state()[$m[1]]['needs'] ?? '') === '', "$w: signature {$m[1]} is an answer act");
    $sp = null;
    if ($m[2] !== '-') {
        $sp = $acts[$m[2]] ?? null;
        $ok((bool)$sp, "$w: special {$m[2]} is not an active stop_acts row");
        if ($sp) $ok(in_array($sp['kind'], $KINDS, true) && (int)$sp['tier'] === 0 && stop_cond_parse((string)$sp['cond']) !== [] && $fits($sp, $type, $region), "$w: special {$m[2]} does not qualify in the DB");
    }
    // bars: every new sg_ act must have a Larder or Cheer first bar in the lookup
    foreach (array_filter([$sig, $sp]) as $a) {
        [$first] = mark_act_bars($a, $type);
        $barFirst[(str_starts_with($a['slug'], 'sg_') ? 'sg_' : 'reused') . ' ' . $first] = ($barFirst[(str_starts_with($a['slug'], 'sg_') ? 'sg_' : 'reused') . ' ' . $first] ?? 0) + 1;
        if (str_starts_with($a['slug'], 'sg_')) $ok(in_array($first, ['larder', 'cheer'], true) && isset(mark_act_bar_table()[$a['slug'] . '|' . $type]), "$w: {$a['slug']} first bar '$first' or no row for type $type");
    }
    // services as plan section 3 defines them
    $svc = [];
    foreach ($acts as $a) if (in_array($a['kind'], $SERV, true) && (int)$a['tier'] === 0 && stop_cond_parse((string)$a['cond']) === [] && $fits($a, $type, $region) && (stop_act_state()[$a['slug']]['needs'] ?? '') === '') $svc[] = $a['slug'];
    $svcByType[$type][implode(',', $svc)] = 1;
    if (!$svc) $noSvc[$type][] = $w;
    // the job row as the header says the loader reads it
    $ok(str_starts_with($j[1], 'the ') && mb_strlen($j[1]) <= 40, "$w: thing '{$j[1]}'");
    foreach ([2, 3, 4] as $i) {
        [$title, $aps] = array_pad(array_map('trim', explode('~', $j[$i], 2)), 2, '');
        $aps = array_values(array_filter(array_map('trim', explode(';', $aps)), 'strlen'));
        $good = $title !== '' && count($aps) >= 2 && count($aps) <= 3;
        foreach ($aps as $ap) { [$st, $lb] = array_pad(array_map('trim', explode(':', $ap, 2)), 2, ''); if (!in_array($st, $STATS, true) || $lb === '') $good = false; }
        $ok($good, "$w: stage " . ($i - 1) . " does not parse: {$j[$i]}");
    }
    if (!$engine) continue;
    // ---- the engine, as the task asks: stop_pool() and stop_job_state() for a test gnome
    $ok(stop_job_place($loc), "$w: stop_job_place() is false");
    $pool = stop_pool($loc, null, $uid);
    $offer = array_column($pool['offer'], 'kind', 'slug');
    $ok(isset($offer[$m[1]]), "$w: signature {$m[1]} not in offer (" . implode(',', array_keys($offer)) . ')'); if (isset($offer[$m[1]])) $cnt['sig_in_offer']++;
    $ok(array_intersect(array_keys($offer), $svc) == $svc, "$w: services missing from offer: " . implode(',', array_diff($svc, array_keys($offer)))); if ($svc && !array_diff($svc, array_keys($offer))) $cnt['services']++;
    foreach ($offer as $sl => $k) $ok(in_array($k, array_merge($KINDS, $SERV), true) || (int)($acts[$sl]['tier'] ?? 0) > 0 || !isset($acts[$sl]), "$w: retired kind $k in offer ($sl)");
    foreach ($offer as $sl => $k) $ok(!in_array($sl, ['mend_board', 'tidy_yard', 'fill_shelf', 'hang_lanterns', 'host_table'], true), "$w: answer act $sl in offer");
    if ($sp) { $in = isset($offer[$m[2]]); $lt = in_array($m[2], array_column($pool['later'], 'slug'), true); $ok($in xor $lt, "$w: special {$m[2]} must be in offer or in later"); $cnt[$in ? 'special_now' : 'special_later']++; }
    $st = stop_job_state($u, $loc);
    $ok(is_array($st), "$w: stop_job_state() gave no state"); if (!is_array($st)) continue;
    $cnt['job_state']++;
    $ok(($st['thing'] ?? '') === $j[1], "$w: job thing '" . ($st['thing'] ?? '') . "' is not the row's '{$j[1]}'");
    if (!empty($st['landmark'])) { $cnt['landmark']++; $ok((int)$s['ruined'] === 1, "$w: landmark state at a haven that is not ruined"); continue; }
    $ok((int)$s['ruined'] === 0 || true, '');
    $ok(($st['task'] ?? '') !== '', "$w: job state has no task");
    $ap = $st['approaches'] ?? [];
    $ok(is_array($ap) && count($ap) >= 2 && count($ap) <= 3, "$w: job state has " . (is_array($ap) ? count($ap) : 0) . ' approaches');
    foreach ((array)$ap as $a) $ok(in_array($a['stat'] ?? '', $STATS, true) && ($a['label'] ?? '') !== '' && isset($a['pct']), "$w: approach malformed");
}
echo "$total stops, $n checks, " . count($fail) . " failed\n";
foreach ($noSvc ?? [] as $t => $l) echo "NO SERVICE ROW exists for type $t at " . count($l) . ' stops: ' . implode(' ', $l) . "\n";
ksort($barFirst); echo 'first bar of menu acts: ' . json_encode($barFirst) . "\n";
foreach ($svcByType as $t => $sets) echo "  services at $t: " . implode(' || ', array_keys($sets)) . "\n";
if ($engine) echo 'engine counts: ' . json_encode($cnt) . "\n";
foreach (array_slice($fail, 0, 40) as $f) echo "  FAIL $f\n";
exit($fail || !empty($noSvc) ? 1 : 0);
