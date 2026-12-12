<?php
// Proof that a run replays the same from its seeds, and that a killed run resumes to the same result.
//   php tools/bots/determinism.php [--bots 6] [--days 10]
// Three runs from three separately built templates of the same code: det-a and det-b straight through; det-c stopped at the half-way
// checkpoint and then resumed. Every request of every bot is logged (actions-<bot>.log); the logs and the CSV files must be byte-identical.
$o = ['bots' => 6, 'days' => 10]; for ($i = 1; $i < $argc; $i += 2) $o[ltrim($argv[$i], '-')] = (int)$argv[$i + 1];
$run = escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(__DIR__ . '/run.php'); $half = intdiv($o['days'], 2);
$args = " --worlds 1 --bots-per-world {$o['bots']} --days {$o['days']} --jobs 1 --action-log --checkpoint $half";
$cmds = ['det-a' => "$run --run det-a --fresh $args", 'det-b' => "$run --run det-b --fresh $args", 'det-c' => "$run --run det-c --fresh $args --stop-after $half && $run --run det-c $args"];
$procs = []; foreach ($cmds as $k => $c) $procs[$k] = proc_open("( $c ) > /dev/null 2>&1", [], $p);
foreach ($procs as $k => $h) { $rc = proc_close($h); if ($rc !== 0) { echo "$k failed (exit $rc)\n"; exit(1); } }
$sum = function (string $r): array { $out = []; foreach (glob(__DIR__ . "/out/$r/w00/{actions-*.log,days.csv,firsts.csv,refusals.csv,coverage.csv,errors.csv,stuck.csv,systems.csv,holdings.csv,sleeps.csv}", GLOB_BRACE) as $f) $out[basename($f)] = [md5_file($f), count(file($f))]; ksort($out); return $out; };
$a = $sum('det-a'); $bad = 0;
foreach (['det-b' => 'second run', 'det-c' => 'stopped at day ' . $half . ' and resumed'] as $r => $what) {
    $x = $sum($r); $diff = [];
    foreach ($a as $f => [$h, $n]) if (($x[$f][0] ?? '') !== $h) $diff[] = $f;
    foreach ($x as $f => $_) if (!isset($a[$f])) $diff[] = $f;
    echo "det-a against $r ($what): " . ($diff ? 'DIFFERENT in ' . implode(', ', $diff) : 'identical') . "\n"; $bad += count($diff);
}
$lines = 0; foreach ($a as $f => [$h, $n]) if (str_starts_with($f, 'actions-')) $lines += $n;
echo count($a) . " files compared per run, $lines logged requests in the action logs of det-a, {$o['bots']} bots x {$o['days']} days\n";
exit($bad ? 1 : 0);
