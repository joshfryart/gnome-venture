<?php
// The bot run: builds the run's template world from the repo's game/ (a copy; the repo's game/ is never run), starts one process per world,
// at most --jobs at a time, and waits. Results go to tools/bots/out/<run>/, the worlds themselves live in the scratch folder.
//   php tools/bots/run.php --run NAME --worlds 15 --bots-per-world 20 --days 1000 --jobs 4      the full run (resumes if NAME exists)
//   php tools/bots/run.php --run NAME --pilot                                                    30 bots (one per role x profile), 30 days, 3 worlds of 10
//   php tools/bots/run.php status --run NAME                                                     progress per world
// Options: --checkpoint N (days between checkpoints, default 100)  --action-log (every request of every bot, big)  --fresh (throw away NAME first)
//          --source head|worktree (default head: the copy is taken from the committed tree with git archive, so files somebody is editing right now are not run)
//          --stop-after N (stop every world after day N, at a checkpoint; for testing resume)  --scratch DIR  --seed-base N (default 1000)  --only w01,w02 (run just these worlds)
require __DIR__ . '/lib/roles.php';

// opcache must hold the whole game plus the trail map cache of each world process; if it fills up every request recompiles everything (10 times slower)
const GVB_PHP_FLAGS = ['-d', 'opcache.enable_cli=1', '-d', 'opcache.memory_consumption=768', '-d', 'opcache.interned_strings_buffer=64', '-d', 'opcache.max_accelerated_files=20000', '-d', 'opcache.file_update_protection=0', '-d', 'memory_limit=1G'];
$a = array_slice($argv, 1); $cmd = 'run'; $o = [];
for ($i = 0; $i < count($a); $i++) {
    if ($a[$i] === 'status') { $cmd = 'status'; continue; }
    if (!str_starts_with($a[$i], '--')) { fwrite(STDERR, "unknown argument {$a[$i]}\n"); exit(2); }
    $k = substr($a[$i], 2);
    if (in_array($k, ['pilot', 'action-log', 'fresh'], true)) $o[$k] = true; else $o[$k] = $a[++$i] ?? '';
}
$run = preg_replace('~[^A-Za-z0-9_.-]~', '', (string)($o['run'] ?? '')); if ($run === '') { fwrite(STDERR, "--run NAME is required\n"); exit(2); }
$repo = dirname(__DIR__, 2);
$out = __DIR__ . '/out/' . $run;
$scratch = rtrim((string)($o['scratch'] ?? (getenv('GVB_SCRATCH') ?: '/tmp/claude-0/s/163056535226/scratchpad/bots')), '/') . '/' . $run;
if (str_starts_with($scratch, $repo . '/game')) { fwrite(STDERR, "the scratch folder must not be inside game/\n"); exit(2); }

if ($cmd === 'status') {
    $meta = json_decode((string)@file_get_contents($out . '/meta.json'), true);
    if (!$meta) { echo "no run called $run in $out\n"; exit(1); }
    echo "run $run: {$meta['bots']} bots in {$meta['worlds']} worlds, {$meta['days']} days each, commit " . substr($meta['git_commit'], 0, 10) . ($meta['git_dirty_game_files'] ? ' (+ ' . count($meta['git_dirty_game_files']) . ' uncommitted game files)' : '') . "\n";
    $tb = 0; $tw = 0.0; $left = 0; $maxLeft = 0.0;
    foreach ($meta['world_list'] as $w) {
        $p = json_decode((string)@file_get_contents($out . '/' . $w . '/progress.json'), true);
        if (!$p) { echo "  $w  waiting\n"; $left += $meta['days'] * $meta['bots_per_world']; continue; }
        $alive = $p['state'] === 'running' && function_exists('posix_kill') ? (posix_kill((int)$p['pid'], 0) ? '' : ' (process gone: start the run again to resume)') : '';
        $rate = $p['wall_s'] > 0 ? $p['bot_days'] / $p['wall_s'] * 60 : 0; $todo = ($p['days'] - $p['day']) * ($p['bots'] - $p['dead']);
        printf("  %s  %-8s day %4d / %d  bot-days %6d  wall %7.0f s  %6.1f bot-days/min  requests %d  stopped bots %d  checkpoint day %s%s\n", $w, $p['state'], $p['day'], $p['days'], $p['bot_days'], $p['wall_s'], $rate, $p['requests'], $p['dead'], $p['checkpoint_day'] ?? '-', $alive);
        if (!empty($p['stop_reason'])) echo '      ' . $p['stop_reason'] . "\n";
        $tb += $p['bot_days']; $tw += $p['wall_s']; if ($p['state'] !== 'done') { $left += $todo; if ($rate > 0) $maxLeft = max($maxLeft, $todo / $rate); }
    }
    $sz = 0; foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($out, FilesystemIterator::SKIP_DOTS)) as $f) $sz += $f->getSize();
    printf("  total: %d bot-days done, %d to go, output %.1f MB%s\n", $tb, $left, $sz / 1048576, $tw > 0 && $tb > 0 ? sprintf(', %.2f s of one process per bot-day', $tw / $tb) : '');
    exit(0);
}

$pilot = !empty($o['pilot']);
$worlds = (int)($o['worlds'] ?? ($pilot ? 3 : 15)); $per = (int)($o['bots-per-world'] ?? ($pilot ? 10 : 20)); $days = (int)($o['days'] ?? ($pilot ? 30 : 1000));
$jobs = max(1, (int)($o['jobs'] ?? 4)); $every = (int)($o['checkpoint'] ?? ($pilot ? 10 : 100)); $seedBase = (int)($o['seed-base'] ?? 1000);
if (!empty($o['fresh'])) { gvb_sh('rm -rf ' . escapeshellarg($out) . ' ' . escapeshellarg($scratch)); }
@mkdir($out, 0777, true); @mkdir($scratch, 0777, true);

// the bots: seed index x role x profile, in that order, cut into worlds (so every world holds a mix of roles and profiles)
$cells = []; foreach (array_keys(GVB_ROLES) as $role) foreach (GVB_PROFILES as $prof) $cells[] = [$role, $prof];
if (!empty($o['roles'])) {   // --roles a,b,c: only these roles, one bot per role for each profile in turn (strict for all, then lax, then uncaring)
    $rs = array_values(array_filter(explode(',', (string)$o['roles']), fn($r) => isset(GVB_ROLES[$r]))); if (!$rs) { fwrite(STDERR, "--roles: no known role\n"); exit(2); }
    $cells = []; foreach (GVB_PROFILES as $prof) foreach ($rs as $role) $cells[] = [$role, $prof];
}
$minFree = (int)($o['min-free-mb'] ?? 1500);
$all = []; $total = $worlds * $per;
for ($i = 0; $i < $total; $i++) { $cell = $i % count($cells); $si = intdiv($i, count($cells)); $all[] = ['n' => $i, 'role' => $cells[$cell][0], 'profile' => $cells[$cell][1], 'seed' => $seedBase * ($si + 1) + $cell]; }

$metaFile = $out . '/meta.json'; $meta = json_decode((string)@file_get_contents($metaFile), true);
if ($meta) {
    if ($meta['worlds'] !== $worlds || $meta['bots_per_world'] !== $per || $meta['days'] !== $days) { fwrite(STDERR, "run $run exists with other numbers ({$meta['worlds']} worlds x {$meta['bots_per_world']} bots x {$meta['days']} days). Use the same numbers to resume it, or --fresh.\n"); exit(2); }
    if (!is_dir($scratch . '/template/game')) { fwrite(STDERR, "run $run has results but its worlds are gone from $scratch: it cannot resume. Use --fresh to start over.\n"); exit(2); }
    fwrite(STDERR, "resuming run $run\n");
} else {
    $t0 = microtime(true);
    $commit = trim((string)shell_exec('cd ' . escapeshellarg($repo) . ' && git rev-parse HEAD 2>/dev/null'));
    $branch = trim((string)shell_exec('cd ' . escapeshellarg($repo) . ' && git rev-parse --abbrev-ref HEAD 2>/dev/null'));
    $dirty = array_values(array_filter(explode("\n", trim((string)shell_exec('cd ' . escapeshellarg($repo) . ' && git status --porcelain -- game 2>/dev/null')))));
    gvb_sh('rm -rf ' . escapeshellarg($scratch . '/template') . ' ' . escapeshellarg($scratch . '/_assets') . ' ' . escapeshellarg($scratch . '/_src'));
    $source = ($o['source'] ?? 'head') === 'worktree' ? 'worktree' : 'head'; $src = $repo;
    if ($source === 'head') {   // the committed tree, not the working tree
        $src = $scratch . '/_src'; mkdir($src, 0777, true);
        gvb_sh('cd ' . escapeshellarg($repo) . ' && git archive HEAD game tests/pf_bots.php tests/pfboard_tune_v1.php | tar -x -C ' . escapeshellarg($src));
        if (!is_file($src . '/game/includes/bootstrap.php')) { fwrite(STDERR, "git archive HEAD gave no game/ (use --source worktree to copy the working tree)\n"); exit(1); }
        $dirty = [];
    }
    passthru(escapeshellarg(PHP_BINARY) . ' ' . implode(' ', GVB_PHP_FLAGS) . ' ' . escapeshellarg(__DIR__ . '/world.php') . ' --template ' . escapeshellarg($scratch . '/template') . ' ' . escapeshellarg($src), $rc);
    if ($source === 'head') gvb_sh('rm -rf ' . escapeshellarg($src . '/game') . ' ' . escapeshellarg($src . '/tests'));
    $tj = json_decode((string)@file_get_contents($scratch . '/template/template.json'), true);
    if ($rc !== 0 || !$tj) { fwrite(STDERR, "building the template world failed\n"); exit(1); }
    $version = ''; if (preg_match("~APP_VERSION'\s*,\s*'([^']+)'~", (string)@file_get_contents($scratch . '/template/game/includes/bootstrap.php') . (string)@file_get_contents($scratch . '/template/game/includes/version.php'), $m)) $version = $m[1];
    $meta = ['run' => $run, 'created' => date('c'), 'git_commit' => $commit, 'git_branch' => $branch, 'source' => $source === 'head' ? 'git archive HEAD (committed tree)' : 'working tree', 'git_dirty_game_files' => $dirty, 'game_version' => $version,
        'worlds' => $worlds, 'bots_per_world' => $per, 'bots' => $total, 'days' => $days, 'checkpoint_every' => $every, 'seed_base' => $seedBase, 'pilot' => $pilot,
        'php' => PHP_VERSION, 'scratch' => $scratch, 'world_list' => array_map(fn($w) => sprintf('w%02d', $w), range(0, $worlds - 1)),
        'clock' => 'fake real clock: epoch ' . GVB_EPOCH . ' (' . gmdate('Y-m-d', GVB_EPOCH) . ' UTC); one real day per game day; each bot day is one play session starting 12:00 UTC, 1 real second per game minute',
        'source_rewrites_in_the_copy' => $tj['rewrites'], 'source_rewrites_note' => 'In the world copies only: random_int/random_bytes/time/microtime/date/gmdate/idate/strtotime/header/http_response_code are replaced by seeded or fake-clock stand-ins (tools/bots/lib/shim.php); SQLite RANDOM() by a seeded function; journal mode WAL with synchronous OFF. Nothing else in the game is changed.',
        'install_errors' => $tj['install_errors'], 'template_build_s' => round(microtime(true) - $t0, 1), 'bots_list' => $all];
    file_put_contents($metaFile, json_encode($meta, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));
    fwrite(STDERR, "template built in {$meta['template_build_s']} s from commit " . substr($commit, 0, 10) . (count($dirty) ? ' with ' . count($dirty) . ' uncommitted game files' : '') . "\n");
}

// one process per world, $jobs at a time
$queue = []; 
foreach ($meta['world_list'] as $wi => $w) {
    $p = json_decode((string)@file_get_contents($out . '/' . $w . '/progress.json'), true);
    if ($p && $p['state'] === 'done') continue;
    if (!empty($o['only']) && !in_array($w, explode(',', (string)$o['only']), true)) continue;
    $spec = ['world' => $wi, 'dir' => $scratch . '/' . $w, 'out' => $out . '/' . $w, 'template' => $scratch . '/template', 'days' => $days, 'checkpoint' => $every, 'action_log' => !empty($o['action-log']),
        'stop_after' => (int)($o['stop-after'] ?? 0), 'min_free_mb' => $minFree, 'bots' => array_slice($meta['bots_list'], $wi * $per, $per)];
    @mkdir($out . '/' . $w, 0777, true); @mkdir($scratch, 0777, true);
    file_put_contents($scratch . '/' . $w . '.spec.json', json_encode($spec));
    $queue[] = $w;
}
$running = []; $t0 = microtime(true); $failed = 0; $diskStop = '';
while ($queue || $running) {
    $jf = (int)trim((string)@file_get_contents($out . '/jobs')); if ($jf > 0 && $jf !== $jobs) { $jobs = min(16, $jf); fwrite(STDERR, date('H:i:s') . " jobs is now $jobs (from $out/jobs)\n"); }   // change the number of worlds at a time while the run goes: echo 3 > out/<run>/jobs
    $free = @disk_free_space($scratch);
    if ($diskStop === '' && $free !== false && $free < $minFree * 1048576) { $diskStop = sprintf('%.0f MB free on the scratch disk, under the floor of %d MB', $free / 1048576, $minFree); fwrite(STDERR, date('H:i:s') . " DISK SPACE: $diskStop. No more worlds are started; the running ones stop at a checkpoint.\n"); }
    if ($diskStop !== '') $queue = [];
    while ($queue && count($running) < $jobs) {
        $w = array_shift($queue);
        $h = proc_open([PHP_BINARY, ...GVB_PHP_FLAGS, __DIR__ . '/world.php', $scratch . '/' . $w . '.spec.json'], [0 => ['file', '/dev/null', 'r'], 1 => ['file', $out . '/' . $w . '/world.log', 'a'], 2 => ['file', $out . '/' . $w . '/world.log', 'a']], $pipes);
        $running[$w] = $h; fwrite(STDERR, date('H:i:s') . " started $w\n");
    }
    sleep(2);
    foreach ($running as $w => $h) { $s = proc_get_status($h); if (!$s['running']) { proc_close($h); unset($running[$w]); $p = json_decode((string)@file_get_contents($out . '/' . $w . '/progress.json'), true); $st = $p['state'] ?? 'failed'; if (!in_array($st, ['done', 'stopped'], true)) $failed++; fwrite(STDERR, date('H:i:s') . " $w ended: $st (exit {$s['exitcode']})\n"); } }
}
$wall = round(microtime(true) - $t0, 1);
$m = json_decode((string)file_get_contents($metaFile), true); $m['sessions'][] = ['ended' => date('c'), 'wall_s' => $wall, 'jobs' => $jobs, 'failed_worlds' => $failed]; file_put_contents($metaFile, json_encode($m, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));
$stops = []; foreach ($m['world_list'] as $w) { $p = json_decode((string)@file_get_contents($out . '/' . $w . '/progress.json'), true); if (!empty($p['stop_reason']) && ($p['state'] ?? '') === 'stopped') $stops[] = $w . ': ' . $p['stop_reason']; }
if ($diskStop !== '' || $stops) { fwrite(STDERR, "run $run STOPPED FOR DISK SPACE" . ($diskStop !== '' ? " ($diskStop)" : '') . ". Results so far are in $out. Free space on the scratch disk, then give the same command again: every world resumes from its last checkpoint.\n" . implode("\n", $stops) . "\n"); exit(3); }
fwrite(STDERR, "run $run: this session took $wall s" . ($failed ? ", $failed world(s) failed (see world.log)" : '') . "\n");
exit($failed ? 1 : 0);
