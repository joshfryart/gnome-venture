<?php
// Dev tool: run named steps as bot N of a world, with the action log on stderr.   php tools/bots/trace.php WORLD_DIR N [role] step...
// steps: get:PAGE  rest  nap  road[:N]  start:ROUTE  forms:PAGE  act:NAME
require __DIR__ . '/lib/roles.php';
[$dir, $n] = [$argv[1], (int)$argv[2]]; $steps = array_slice($argv, 3);
$role = 'generalist'; if ($steps && isset(GVB_ROLES[$steps[0]])) $role = array_shift($steps);
$bots = json_decode((string)file_get_contents($dir . '/bots.json'), true);
$b = new GvbBot($bots[$n], $role, getenv('PROFILE') ?: 'strict', 1000 + $n, $dir . '/game');
$rec = new GvbRec($dir . '/trace-out', 0); $rec->open(false); $rec->actionLog = true; $b->rec = $rec;
$pos = is_file($dir . '/trace-out/actions-' . $n . '.log') ? filesize($dir . '/trace-out/actions-' . $n . '.log') : 0;
$show = function () use ($dir, $n, &$pos) { $f = $dir . '/trace-out/actions-' . $n . '.log'; clearstatcache(true, $f); if (is_file($f) && filesize($f) > $pos) { fwrite(STDERR, (string)file_get_contents($f, false, null, $pos)); $pos = filesize($f); } };
$gvb_gen = (function () use ($b, $steps, $show, $dir, $n) {
    if (is_file($dir . '/trace-bot-' . $n . '.ser')) { $o = unserialize((string)file_get_contents($dir . '/trace-bot-' . $n . '.ser')); $b->mem = $o['mem']; $b->reqn = $o['reqn']; $b->sid = $o['sid']; $b->csrf = $o['csrf']; $b->rng = $o['rng']; }
    yield from $b->get('index.php');
    foreach ($steps as $s) {
        [$k, $v] = explode(':', $s, 2) + [1 => ''];
        if ($k === 'get' || $k === 'forms') { $r = yield from $b->get($v); if ($k === 'forms') foreach ($r['forms'] as $f) { if (in_array(strtok($f['a'], '?'), ['theme.php', 'logout.php', 'tour.php'], true)) continue; unset($f['f']['csrf'], $f['f']['_n']); fwrite(STDERR, '  FORM ' . $f['a'] . ' ' . json_encode($f['f'], JSON_UNESCAPED_UNICODE) . ' btn=' . json_encode(array_map(fn($x) => ($x[0] ? $x[0] . '=' . $x[1] . ':' : '') . $x[2] . ($x[3] ? ' [off]' : ''), $f['b']), JSON_UNESCAPED_UNICODE) . ($f['in'] ? ' in=' . json_encode($f['in']) : '') . ($f['sel'] ? ' sel=' . substr(json_encode($f['sel']), 0, 200) : '') . "\n"); } }
        elseif ($k === 'post') { parse_str($v, $p); $page = $p['@'] ?? 'here.php'; unset($p['@']); yield from $b->post($page, $p, 'trace:post'); }
        elseif ($k === 'rest') yield from gvb_act_rest($b);
        elseif ($k === 'nap') yield from gvb_act_rest($b, true);
        elseif ($k === 'road') { for ($i = 0; $i < max(1, (int)$v); $i++) { $ok = yield from gvb_act_road_step($b, ['sights' => 1, 'gather' => 1]); if (!$ok || !$b->onRoad()) break; } }
        elseif ($k === 'goto') { $m = GvbMap::from(yield from $b->evalReq('gvb_eval_map')); for ($i = 0; $i < 12 && !$b->onRoad(); $i++) { $p = $m->path((int)$b->st['location_id'], fn($id, $l) => $v === (string)$id || ($l['k'] ?? '') === $v, $b->level()); if (!$p) break; fwrite(STDERR, '  path ' . json_encode($p) . "\n"); $o = yield from gvb_act_walk($b, $p[0][0], []); fwrite(STDERR, "  walk => $o\n"); $show(); if ($o !== 'arrived') break; if (count($p) === 1) break; } }
        elseif ($k === 'act') { $fn = 'gvb_a_' . $v; $ok = yield from $fn($b); fwrite(STDERR, "  act $v => " . json_encode($ok) . "\n"); }
        elseif ($k === 'turn') { $m = GvbMap::from(yield from $b->evalReq('gvb_eval_map')); for ($i = 0; $i < max(1, (int)$v); $i++) yield from gvb_turn($b, $m); }
        elseif ($k === 'do') { $m = GvbMap::from(yield from $b->evalReq('gvb_eval_map')); $ok = yield from gvb_do($b, $m, $v); fwrite(STDERR, "  do $v => " . json_encode($ok) . "\n"); }
        $show();
        fwrite(STDERR, '  state ' . json_encode(array_diff_key($b->st, ['id' => 1, 'onboarded' => 1, 'tour_step' => 1])) . "\n");
    }
    file_put_contents($dir . '/trace-bot-' . $n . '.ser', serialize(['mem' => $b->mem, 'reqn' => $b->reqn, 'sid' => $b->sid, 'csrf' => $b->csrf, 'rng' => $b->rng]));
})();
require __DIR__ . '/lib/pump.php';
