<?php
// Sum coverage.csv, timing.csv and the headline numbers over the worlds of a run.   php tools/bots/coverage_counts.php RUN [--all]
$dir = __DIR__ . '/out/' . ($argv[1] ?? 'pilot'); $all = in_array('--all', $argv, true);
$cov = []; $tim = []; $days = 0; $req = 0; $wall = 0.0; $err = []; $stuck = []; $ref = 0;
foreach (glob($dir . '/w*/coverage.csv') as $f) { $h = fopen($f, 'r'); fgetcsv($h); while ($r = fgetcsv($h)) { $cov[$r[1]][0] = ($cov[$r[1]][0] ?? 0) + (int)$r[2]; $cov[$r[1]][1] = ($cov[$r[1]][1] ?? 0) + (int)$r[3]; } }
foreach (glob($dir . '/w*/timing.csv') as $f) { $h = fopen($f, 'r'); fgetcsv($h); while ($r = fgetcsv($h)) { $tim[$r[1]][0] = ($tim[$r[1]][0] ?? 0) + (int)$r[2]; $tim[$r[1]][1] = ($tim[$r[1]][1] ?? 0) + (float)$r[3]; } }
foreach (glob($dir . '/w*/progress.json') as $f) { $p = json_decode(file_get_contents($f), true); $days += $p['bot_days']; $req += $p['requests']; $wall += $p['wall_s']; }
foreach (glob($dir . '/w*/errors_summary.csv') as $f) { $h = fopen($f, 'r'); fgetcsv($h); while ($r = fgetcsv($h)) { $k = $r[2] . ' ' . $r[3] . ':' . $r[4] . ' ' . $r[5]; $err[$k] = ($err[$k] ?? 0) + (int)$r[1]; } }
foreach (glob($dir . '/w*/stuck.csv') as $f) { $h = fopen($f, 'r'); fgetcsv($h); while ($r = fgetcsv($h)) { $stuck[$r[6]] = ($stuck[$r[6]] ?? 0) + 1; } }
foreach (glob($dir . '/w*/refusals.csv') as $f) { $h = fopen($f, 'r'); fgetcsv($h); while ($r = fgetcsv($h)) $ref += (int)$r[8]; }
printf("bot-days %d, requests %d (%.0f per bot-day), process seconds %.0f (%.2f s per bot-day, %.1f ms per request)\n", $days, $req, $req / max(1, $days), $wall, $wall / max(1, $days), $wall * 1000 / max(1, $req));
$grp = []; foreach ($cov as $k => [$ok, $no]) { $g = strtok($k, ':'); $grp[$g][0] = ($grp[$g][0] ?? 0) + ($ok ?? 0); $grp[$g][1] = ($grp[$g][1] ?? 0) + ($no ?? 0); }
ksort($grp); echo "\nactions by group (ok / refused):\n"; foreach ($grp as $g => [$ok, $no]) printf("  %-14s %7d / %d\n", $g, $ok, $no);
ksort($cov); echo "\nactions by key (ok / refused):\n"; foreach ($cov as $k => $c) printf("  %-44s %7d / %d\n", $k, $c[0] ?? 0, $c[1] ?? 0);
uasort($tim, fn($a, $b) => $b[1] <=> $a[1]); echo "\nslowest request kinds (count, total s, mean ms):\n"; foreach (array_slice($tim, 0, $all ? 999 : 15, true) as $k => [$n, $s]) printf("  %-44s %7d %8.1f %7.1f\n", $k, $n, $s, $s * 1000 / max(1, $n));
arsort($err); echo "\nerrors (" . array_sum($err) . "):\n"; foreach ($err as $k => $n) printf("  %6d  %s\n", $n, substr($k, 0, 200));
echo "\nstuck rows:\n"; foreach ($stuck as $k => $n) printf("  %6d  %s\n", $n, $k);
echo "\nrefusals: $ref\n";
