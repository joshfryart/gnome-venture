<?php
// One world: a private copy of the game with its own SQLite file, N bots, D game days. Started by run.php (one process per world).
//   php tools/bots/world.php SPEC.json            run (or resume from the last checkpoint) the world the spec describes
//   php tools/bots/world.php --template DIR [SRC] build the run's template: copy of game/ (rewritten, see lib/prep.php), installed
// The spec: {world, dir (scratch), out (results), template, days, checkpoint, action_log, stop_after, bots:[{n, role, profile, seed}]}
// This process never loads the game and never opens the database: every request runs in a forked child (lib/pump.php, lib/browser.php).
require __DIR__ . '/lib/roles.php';

if (($argv[1] ?? '') === '--template') {
    $tdir = $argv[2]; $repo = $argv[3] ?? dirname(__DIR__, 2);
    $counts = gvb_make_copy($repo . '/game', $tdir . '/game', dirname($tdir) . '/_assets');
    gvb_pf_extract($repo, $tdir . '/gvb_pf_bots.php');
    $gvb_gen = (function () use ($tdir, $counts) {
        $r = yield from gvb_install($tdir . '/game');
        file_put_contents($tdir . '/template.json', json_encode(['rewrites' => $counts, 'install_errors' => $r['errors']]));
    })();
    require __DIR__ . '/lib/pump.php';
    exit(0);
}

$spec = json_decode((string)file_get_contents($argv[1]), true) ?: exit("bad spec\n");
$W = $spec['dir']; $OUT = $spec['out']; $root = $W . '/game';
$GLOBALS['gvb_timing'] = [];   // request kind => [count, seconds, max]
$GLOBALS['gvb_progress'] = ['world' => $spec['world'], 'state' => 'starting', 'days' => $spec['days'], 'bots' => count($spec['bots']), 'day' => 0, 'bot_days' => 0, 'requests' => 0, 'wall_s' => 0, 'dead' => 0, 'pid' => getmypid(), 'started' => date('c')];
function gvb_progress(string $out, array $set = []): void
{
    $GLOBALS['gvb_progress'] = $set + $GLOBALS['gvb_progress']; $GLOBALS['gvb_progress']['updated'] = date('c');
    file_put_contents($out . '/progress.json.tmp', json_encode($GLOBALS['gvb_progress'])); rename($out . '/progress.json.tmp', $out . '/progress.json');
}
function gvb_write_timing(string $out, int $world): void
{
    $t = $GLOBALS['gvb_timing']; uasort($t, fn($a, $b) => $b[1] <=> $a[1]);
    $h = fopen($out . '/timing.csv', 'w'); fwrite($h, "world,request,count,total_s,mean_ms,max_ms\n");
    foreach ($t as $k => [$n, $s, $mx]) fwrite($h, GvbRec::csv([$world, $k, $n, round($s, 2), round($s * 1000 / max(1, $n), 1), round($mx * 1000, 1)]));
    fclose($h);
}
if (!is_dir($OUT)) mkdir($OUT, 0777, true);
$gvb_parent = getmypid();
register_shutdown_function(function () use ($OUT, $gvb_parent) { if (getmypid() === $gvb_parent && in_array($GLOBALS['gvb_progress']['state'] ?? '', ['running', 'starting'], true)) gvb_progress($OUT, ['state' => 'failed']); });

$gvb_gen = (function () use ($spec, $W, $OUT, $root) {
    $ck = $W . '/ckpt'; $every = max(1, (int)$spec['checkpoint']); $days = (int)$spec['days'];
    $rec = new GvbRec($OUT, (int)$spec['world']); $rec->actionLog = !empty($spec['action_log']);
    $bots = []; $start = 0; $wall0 = 0.0; $reqs0 = 0;
    if (is_file($ck . '/state.ser')) {   // resume: the database, the sessions and every counter go back to the checkpoint
        $s = unserialize((string)file_get_contents($ck . '/state.ser'));
        gvb_sh('rm -rf ' . escapeshellarg($W . '/sessions') . ' && cp -a ' . escapeshellarg($ck . '/sessions') . ' ' . escapeshellarg($W . '/sessions'));
        foreach (glob($root . '/data/game.sqlite*') ?: [] as $f) unlink($f);
        if (is_file($ck . '/game.sqlite.gz')) gvb_sh('gzip -dc ' . escapeshellarg($ck . '/game.sqlite.gz') . ' > ' . escapeshellarg($root . '/data/game.sqlite')); else copy($ck . '/game.sqlite', $root . '/data/game.sqlite');
        $rec->open(false); $rec->truncateTo($s['sizes']);
        foreach (glob($OUT . '/actions-*.log') ?: [] as $p) if (!isset($s['sizes'][basename($p)])) unlink($p);
        [$rec->firsts, $rec->refusals, $rec->errsig, $rec->coverage, $rec->sys] = $s['rec'] + [4 => []];
        foreach ($spec['bots'] as $bs) {
            $o = $s['bots'][$bs['n']]; $b = new GvbBot($o['join'], $bs['role'], $bs['profile'], (int)$bs['seed'], $root);
            foreach (['st', 'mem', 'reqn', 'rng', 'sid', 'csrf', 'dead', 'deadWhy'] as $k) $b->$k = $o[$k];
            $b->rec = $rec; $bots[$b->n] = $b;
        }
        $start = (int)$s['next_day']; $wall0 = (float)$s['wall']; $reqs0 = (int)$s['requests']; $GLOBALS['gvb_timing'] = $s['timing']; $joins = array_map(fn($x) => $x['join'], $s['bots']);   // keyed by bot number (array_column would renumber from 0 and lose the joins of every world but the first at the next checkpoint)
        gvb_progress($OUT, ['state' => 'running', 'resumed_from_day' => $start]);
    } else {
        if (is_dir($W)) gvb_sh('rm -rf ' . escapeshellarg($W));
        mkdir($W, 0777, true);
        gvb_sh('cp -a ' . escapeshellarg($spec['template'] . '/game') . ' ' . escapeshellarg($root) . ' && cp ' . escapeshellarg($spec['template'] . '/gvb_pf_bots.php') . ' ' . escapeshellarg($W . '/gvb_pf_bots.php'));
        $rec->open(true);
        foreach (glob($OUT . '/actions-*.log') ?: [] as $p) unlink($p);
        $joins = [];
        foreach ($spec['bots'] as $i => $bs) {
            $j = yield from gvb_join($root, (int)$bs['n'], 'bot' . $bs['n'], GVB_EPOCH + 60 + $i);
            $joins[$bs['n']] = $j;
            $b = new GvbBot($j, $bs['role'], $bs['profile'], (int)$bs['seed'], $root); $b->rec = $rec; $bots[$b->n] = $b;
        }
        gvb_progress($OUT, ['state' => 'running']);
    }
    $t0 = microtime(true);
    $first = reset($bots);
    $mapReq = ['root' => $root, 'page' => 'index.php', 'get' => [], 'post' => null, 'now' => GVB_EPOCH + 3600, 'seed' => 7, 'sid' => $first->sid, 'uid' => $first->uid, 'eval' => 'gvb_eval_map'];
    $map = GvbMap::from((yield $mapReq)['eval'] ?? []);   // the world map (places, roads, shops): read at the start and again after every checkpoint, so a resumed run sees what a straight run sees
    $save = function (int $next) use (&$bots, $rec, $ck, $W, $root, $joins, $t0, $wall0, $reqs0, $first) {
        $r = yield ['root' => $root, 'page' => 'index.php', 'get' => [], 'post' => null, 'now' => GVB_EPOCH + 3600, 'seed' => 8, 'sid' => $first->sid, 'uid' => $first->uid, 'eval' => 'gvb_eval_checkpoint'];
        $tmp = $ck . '.tmp'; gvb_sh('rm -rf ' . escapeshellarg($tmp)); mkdir($tmp, 0777, true);
        // the checkpoint's copy of the database is kept gzipped (about a fifth of the size; GVB_CKPT_GZ=0 keeps it plain). The WAL was folded into the file by the eval just above.
        if (getenv('GVB_CKPT_GZ') === '0' || (is_file($root . '/data/game.sqlite-wal') && filesize($root . '/data/game.sqlite-wal') > 0)) {
            copy($root . '/data/game.sqlite', $tmp . '/game.sqlite');
            if (is_file($root . '/data/game.sqlite-wal') && filesize($root . '/data/game.sqlite-wal') > 0) copy($root . '/data/game.sqlite-wal', $tmp . '/game.sqlite-wal');
        } else gvb_sh('gzip -1 -c ' . escapeshellarg($root . '/data/game.sqlite') . ' > ' . escapeshellarg($tmp . '/game.sqlite.gz'));
        gvb_sh('cp -a ' . escapeshellarg($W . '/sessions') . ' ' . escapeshellarg($tmp . '/sessions'));
        $bs = []; foreach ($bots as $n => $b) $bs[$n] = ['join' => $joins[$n], 'st' => $b->st, 'mem' => $b->mem, 'reqn' => $b->reqn, 'rng' => $b->rng, 'sid' => $b->sid, 'csrf' => $b->csrf, 'dead' => $b->dead, 'deadWhy' => $b->deadWhy];
        file_put_contents($tmp . '/state.ser', serialize(['next_day' => $next, 'bots' => $bs, 'rec' => [$rec->firsts, $rec->refusals, $rec->errsig, $rec->coverage, $rec->sys], 'sizes' => $rec->sizes(),
            'wall' => $wall0 + microtime(true) - $t0, 'requests' => $GLOBALS['gvb_progress']['requests'], 'timing' => $GLOBALS['gvb_timing']]));
        gvb_sh('rm -rf ' . escapeshellarg($ck) . ' && mv ' . escapeshellarg($tmp) . ' ' . escapeshellarg($ck));
    };
    $GLOBALS['gvb_progress']['requests'] = $reqs0;
    for ($day = $start; $day < $days; $day++) {
        foreach ($bots as $b) {
            if ($b->dead) continue;
            try { yield from gvb_play_day($b, $map, $day); }
            catch (Throwable $e) { $b->dead = true; $b->deadWhy = 'harness fault: ' . $e->getMessage() . ' @' . basename($e->getFile()) . ':' . $e->getLine(); }
            if (!$b->dead && (($day + 1) % 10 === 0 || $day + 1 === $days)) { try { $h = yield from $b->evalReq('gvb_eval_holdings'); if (is_array($h)) $rec->holdings($b, $day, $h); } catch (Throwable $e) {} }   // what the gnome holds (marks, repairs, pals, quests...): every 10 days
            $rec->endDay($b, $day);
            if ($day + 1 === $days && ($day + 1) % 30 !== 0) $rec->flushSystems($b, $day);
            if ($b->dead) { $rec->stuck($b, 'BOT STOPPED', $b->deadWhy); fwrite(STDERR, "world {$spec['world']} bot {$b->n} stopped on day $day: {$b->deadWhy}\n"); }
            $GLOBALS['gvb_progress']['bot_days']++;
        }
        $dead = count(array_filter($bots, fn($b) => $b->dead));
        gvb_progress($OUT, ['day' => $day + 1, 'wall_s' => round($wall0 + microtime(true) - $t0, 1), 'dead' => $dead]);
        $stop = !empty($spec['stop_after']) && $day + 1 >= (int)$spec['stop_after'];
        // disk: under the floor (1.5 GB free on the scratch disk by default) the world writes a checkpoint and stops; starting the run again resumes it
        $free = @disk_free_space($W); $floor = (float)($spec['min_free_mb'] ?? 1500) * 1048576; $lowDisk = false;
        if ($free !== false && $free < $floor && $day + 1 < $days) { $lowDisk = true; $stop = true; }
        if (($day + 1) % $every === 0 || $day + 1 === $days || $stop) {
            yield from $save($day + 1);
            $rec->writeAggregates($bots); gvb_write_timing($OUT, (int)$spec['world']);
            gvb_progress($OUT, ['checkpoint_day' => $day + 1]);
            if (!$stop && $day + 1 < $days) $map = GvbMap::from((yield $mapReq)['eval'] ?? []);
        }
        if ($lowDisk) { $msg = sprintf('STOPPED FOR DISK SPACE after day %d: %.0f MB free on the scratch disk (floor %.0f MB). A checkpoint was written; free some space and start the run again with the same command to resume.', $day + 1, $free / 1048576, $floor / 1048576); fwrite(STDERR, $msg . "\n"); gvb_progress($OUT, ['state' => 'stopped', 'stop_reason' => $msg]); return; }
        if ($stop && $day + 1 < $days) { gvb_progress($OUT, ['state' => 'stopped']); return; }
        if ($dead === count($bots)) break;
    }
    $rec->writeAggregates($bots); gvb_write_timing($OUT, (int)$spec['world']);
    $gzMin = (int)(getenv('GVB_GZIP_MIN') ?: 4 * 1048576);   // a finished 1000-day world: days.csv.gz and refusals.csv.gz (a quarter and a fourteenth of the size)
    foreach (['days.csv', 'refusals.csv'] as $gf) if (filesize($OUT . '/' . $gf) > $gzMin) gvb_sh('gzip -9 -f ' . escapeshellarg($OUT . '/' . $gf));
    $oc = function_exists('opcache_get_status') ? @opcache_get_status(false) : null;
    if ($oc) gvb_progress($OUT, ['opcache' => ['used_mb' => round($oc['memory_usage']['used_memory'] / 1048576), 'free_mb' => round($oc['memory_usage']['free_memory'] / 1048576), 'full' => $oc['cache_full'], 'scripts' => $oc['opcache_statistics']['num_cached_scripts']]]);
    gvb_progress($OUT, ['state' => 'done', 'wall_s' => round($wall0 + microtime(true) - $t0, 1), 'db_bytes' => filesize($root . '/data/game.sqlite')]);
})();

// the pump (lib/pump.php, with timing): the child includes the game page at the top level, exactly as the web server would
while ($gvb_gen->valid()) {
    $gvb_req = $gvb_gen->current();
    $gvb_t = microtime(true);
    [$gvb_pid, $gvb_sock] = gvb_fork();
    if ($gvb_pid === 0) {
        $gvb_file = gvb_child_setup($gvb_req, $gvb_sock);
        unset($gvb_gen, $gvb_pid, $gvb_req, $gvb_t, $spec);
        if (isset($GLOBALS['GVB_REQ']['eval'])) { require dirname($gvb_file) . '/includes/bootstrap.php'; $GLOBALS['GVB_EVAL_RESULT'] = ($GLOBALS['GVB_REQ']['eval'])($GLOBALS['GVB_REQ']); exit(0); }
        include $gvb_file;
        exit(0);
    }
    $gvb_res = gvb_collect($gvb_pid, $gvb_sock, $gvb_req);
    $gvb_t = microtime(true) - $gvb_t;
    $gvb_k = isset($gvb_req['eval']) ? 'eval ' . (is_string($gvb_req['eval']) ? $gvb_req['eval'] : 'fn') : ($gvb_req['post'] === null ? 'GET ' : 'POST ') . $gvb_req['page'] . ($gvb_req['post'] === null && isset($gvb_req['get']['tab']) ? '?tab=' . $gvb_req['get']['tab'] : '') . (isset($gvb_req['post']['do']) && is_string($gvb_req['post']['do']) ? ' do=' . $gvb_req['post']['do'] : '');
    $gvb_x = &$GLOBALS['gvb_timing'][$gvb_k]; $gvb_x ??= [0, 0.0, 0.0]; $gvb_x[0]++; $gvb_x[1] += $gvb_t; $gvb_x[2] = max($gvb_x[2], $gvb_t); unset($gvb_x);
    $GLOBALS['gvb_progress']['requests']++;
    $gvb_gen->send($gvb_res);
}
if (($GLOBALS['gvb_progress']['state'] ?? '') === 'running' || ($GLOBALS['gvb_progress']['state'] ?? '') === 'starting') gvb_progress($OUT, ['state' => 'failed']);
