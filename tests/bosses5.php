<?php
// The five regions: boss phases and area attacks, who is met on the road, backing away from a boss, rare and golden drops.   php tests/bosses5.php
declare(strict_types=1);
require __DIR__ . '/rw_app.php';
$uid = rw_app();
require_once APP_ROOT . '/includes/adventure.php'; require_once APP_ROOT . '/includes/pfdeck.php'; require_once APP_ROOT . '/includes/pfight_game.php';

// ---- the phases of the five guardians: tests/pf_bots.php r5check (it needs no save)
passthru(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(__DIR__ . '/pf_bots.php') . ' r5check', $rc);
ok('boss phases', $rc === 0);

// ---- who is met: every landscape of every region, at the levels of its zones
$err = []; $far = 0; $tot = 0;
foreach (R5 as $code) foreach (q('SELECT DISTINCT z.zone_num AS z, l.landscape AS land FROM locations l JOIN zones z ON z.id = l.zone_id JOIN regions g ON g.id = l.region_id WHERE g.code = ?', [$code])->fetchAll() as $r) {
    [$lo, $hi] = rw_zone_band($code, (int)$r['z']);
    foreach (range($lo, $hi) as $lv) for ($i = 0; $i < 6; $i++) {
        $c = pick_creature((string)$r['land'], $lv, true, false, 0, $code); $tot++;
        if (!$c || pfd_roster()[$c['slug']]['region'] !== $code) { $err[] = "$code {$r['land']} $lv: " . ($c['slug'] ?? 'nobody'); continue; }
        if ($c['size'] === 'boss' ? (int)$c['level'] > $lv : (int)$c['level'] > $lv + 2 || (int)$c['level'] < $lv - 6) $err[] = "$code {$r['land']} $lv: {$c['slug']} {$c['level']}";
        if ($c['size'] !== 'boss' && ((int)$c['level'] > $lv + 1 || (int)$c['level'] < $lv - 3)) $far++;
    }
}
ok("$tot picks: always the region's own, never far off", !$err, count($err) . ' ' . implode('; ', array_slice($err, 0, 6)));
ok(sprintf('%.1f%% of them outside 3 under to 1 over', 100 * $far / $tot), $far <= 0.05 * $tot);
$bad = 0; for ($i = 0; $i < 200; $i++) { $c = pick_creature('forest', 12, true, false, 8, 'NA'); if ((int)$c['level'] > 8 || $c['size'] === 'boss') $bad++; }
ok('an easy road keeps its cap', $bad === 0, (string)$bad);
$boss = q_one("SELECT * FROM creatures WHERE slug = 'great-hawk'"); $u = ['id' => $uid, 'level' => 11] + rw_app_user($uid);
ok('a boss above your level is another creature', learner_creature($u, $boss, 'forest', 12, 'NA')['size'] !== 'boss');
ok('one at your level stays', learner_creature(['level' => 12] + $u, $boss, 'forest', 12, 'NA')['slug'] === 'great-hawk');

// ---- back away
$enc = ['type' => 'creature', 'id' => (int)$boss['id'], 'hp' => 10, 'max' => 10]; $mk = fn(array $e, string $kind = 'walk') => ['id' => 0, 'kind' => $kind, 'log' => '', 'encounter' => json_encode($e)];
$x = $mk($enc); ok('you can back away from a boss on the road', fight_back_away($x) && $x['encounter'] === null);
$x = $mk($enc, 'lair'); ok('not in its lair', !fight_back_away($x) && $x['encounter'] !== null);
$x = $mk($enc + ['pf' => ['turn' => 1]]); ok('not once the fight runs', !fight_back_away($x));
$x = $mk(['id' => (int)q_val("SELECT id FROM creatures WHERE slug = 'garden-snail'")] + $enc); ok('an ordinary creature: no need', !fight_back_away($x));

// ---- drops
ok('rare drops: more of them from 69', [creature_drop_chance(['level' => 68], ['chance' => 3]), creature_drop_chance(['level' => 69], ['chance' => 3]), creature_drop_chance(['level' => 69], ['chance' => 30])] === [3, 9, 30]);
$g = ['88' => 0, '89' => 0]; foreach ($g as $lv => $_) for ($i = 0; $i < 3000; $i++) if (gold_drop(['level' => (int)$lv])) $g[$lv]++;
ok('golden drops: none at 88, about 4 in 100 from 89', $g['88'] === 0 && $g['89'] > 60 && $g['89'] < 190, json_encode($g));
ok('every golden thing exists', !array_filter(GOLD_DROPS, fn($s) => !item_id_by_slug($s)));
rw_app_end();
