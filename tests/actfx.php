<?php
// 2.9.90 rebuild the area, act animations, the server half (claude/plan-rebuild-final.md sections 4, 8, 10): includes/act_fx.php (act_fx_note,
// act_fx_take, act_fx_reply), the fx key of the in-place replies (here_fx_reply / spot_fx_reply), the "too late" reason of the Do here tiles and the 📦 tile.
// Asserts: the payload per kind and result; act_fx_on 0 (and Lasting marks off) = no key; take empties; notes merge (latch, ms, crate).
// Run by actfx.sh on a walk.sh install: php tests/actfx.php GAME
$_SERVER['SCRIPT_NAME'] = '/here.php';
require $argv[1] . '/includes/bootstrap.php';
require_once APP_ROOT . '/includes/stops.php';
require_once APP_ROOT . '/includes/local.php';
require_once APP_ROOT . '/includes/here_view.php';
require_once APP_ROOT . '/includes/spot_card.php';
$fails = 0;
function ok(string $what, bool $cond, string $extra = ''): void { global $fails; echo ($cond ? 'ok   ' : 'FAIL ') . $what . ($cond ? '' : "  ($extra)") . "\n"; if (!$cond) $fails++; }
function setg(string $k, string $v): void { set_setting($k, $v); setting('__reload__'); }
function js($v): string { return json_encode($v, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES); }
$_SESSION = [];
if (($argv[2] ?? '') === 'arrange') {   // for tests/actfx.js: sprout (level 57, lots of energy, no tour) at a rest stop whose picture has a Do front, nothing done today, effects on
    // 3.0.05 stop jobs v2: the stop is a job place (its Do front is the repair job's card) with the repair job and Stock the larder ready to work (materials in)
    require_once APP_ROOT . '/includes/stop_jobs.php';
    require_once APP_ROOT . '/includes/stop_jobs2.php';
    foreach (['nav_dock' => '1', 'gnav_on' => '1', 'stop_extra' => '8', 'stop_marks_open' => '1', 'act_fx_on' => '1'] as $k => $v) set_setting($k, $v);
    setting('__reload__');
    $u = q_one("SELECT * FROM users WHERE username = 'sprout'");
    q('UPDATE users SET level = 57, energy = 200, coins = 100000, tour_step = 0, game_minute = 600 WHERE id = ?', [$u['id']]);
    q("UPDATE expeditions SET status = 'done' WHERE user_id = ? AND status = 'active'", [$u['id']]);
    $GLOBALS['CURRENT_USER'] = $u = q_one('SELECT * FROM users WHERE id = ?', [$u['id']]);
    foreach (q("SELECT * FROM locations WHERE kind = 'village' ORDER BY region_id, sort_order, id")->fetchAll() as $n) {
        if (here_kind($n) !== 'stop') continue;
        $f = here_layout_find(here_layouts_all(), 'stop', (string)($n['landscape'] ?? ''), (string)$n['slug'], here_layout_ctx($n, 'stop'));
        if (!$f || !array_filter($f[1]['spots'] ?? [], fn($s) => ($s['as'] ?? $s['k']) === 'do')) continue;
        if (!stop_job_place($n) || stop_job_ruin($n)) continue;
        q('UPDATE users SET location_id = ?, home_village_id = ?, arrived_at = ? WHERE id = ?', [$n['id'], $n['id'], date('Y-m-d H:i:s'), $u['id']]);
        q('DELETE FROM stop_log WHERE user_id = ?', [$u['id']]);
        q('DELETE FROM stop_prog WHERE user_id = ? AND location_id = ?', [$u['id'], $n['id']]); q('DELETE FROM stop_marks WHERE user_id = ? AND location_id = ?', [$u['id'], $n['id']]);
        foreach (['job:v' => 1, 'job:stage' => 0, 'job:brought' => 1, 'job:units' => 0, 'jl:v' => 1, 'jl:stage' => 0, 'jl:brought' => 1, 'jl:units' => 0] as $k => $v) stop_prog_set((int)$u['id'], (int)$n['id'], $k, $v);
        echo 'ready ' . (int)$n['id'] . "\n";
        exit(0);
    }
    echo "FAIL no job place with a Do front\n";
    exit(1);
}
$uid = (int)q_val("SELECT id FROM users WHERE username = 'sprout'");
ok('player sprout exists', $uid > 0);
$u = fn() => q_one('SELECT * FROM users WHERE id = ?', [$uid]);
$GLOBALS['CURRENT_USER'] = $u();
setg('stop_marks_open', '1'); setg('act_fx_on', '1');

echo "== the file and the core contract\n";
ok('includes/act_fx.php loads (rb_load)', rb_load('act_fx') && function_exists('act_fx_note') && function_exists('act_fx_take') && function_exists('act_fx_reply'));
ok('rb_fx_ready with the switch on and Lasting marks on', rb_fx_ready());
ok('nothing noted: take = null', act_fx_take() === null);

echo "== payload per kind and result (stop_fx_payload of core -> act_fx_note -> act_fx_take)\n";
$kinds = ['check', 'craft', 'tend', 'contest', 'pick', 'power', 'collect', 'lore', 'rest', 'buy', 'snack', 'swap', 'seedswap', 'gossip', 'thread'];
$notes = ['str ok' => 'win', 'str miss' => 'miss', 'miss' => 'miss', 'near' => 'near', 'draw' => 'near', 'done' => 'done', 'seen Owl' => 'miss', '' => 'win'];
$bad = [];
foreach ($kinds as $k) foreach ($notes as $n => $r) {
    act_fx_note(stop_fx_payload($k, 'x_' . $k, (string)$n, '🔨'));
    $t = act_fx_take();
    if ($t !== ['k' => $k, 'r' => $r, 'i' => '🔨', 'latch' => '', 'ms' => 0, 'crate' => 0]) $bad[] = "$k/$n " . js($t);
}
ok('every stop act kind x result gives {k, r, i} and the empty rest (' . count($kinds) * count($notes) . ' cases)', !$bad, implode('; ', array_slice($bad, 0, 3)));
foreach (STOP_FX_SLUGS as $s) { act_fx_note(stop_fx_payload('check', $s, '', '🔨')); $t = act_fx_take(); ok("named act $s: k = its slug", ($t['k'] ?? '') === $s, js($t)); }
$acts = stop_acts();
$miss = array_filter($acts, fn($a) => !in_array((string)$a['kind'], $kinds, true));
ok('every act of the catalogue is a kind the engine knows (' . count($acts) . ' acts)', !$miss, js(array_slice(array_column($miss, 'kind', 'slug'), 0, 5)));
foreach ([['town', 'win', '🍰'], ['town', 'miss', '🍰'], ['read', 'win', '📖'], ['quiz', 'win', '❓'], ['quiz', 'miss', '❓'], ['crate', 'done', '🪵']] as [$k, $r, $i]) {
    act_fx_note(['k' => $k, 'r' => $r, 'i' => $i]); $t = act_fx_take();
    ok("town square / crate: $k $r", ($t['k'] ?? '') === $k && ($t['r'] ?? '') === $r && ($t['i'] ?? '') === $i, js($t));
}

echo "== take empties; notes merge\n";
act_fx_note(['k' => 'lore', 'r' => 'win', 'i' => '📖']);
ok('take gives it', (act_fx_take()['k'] ?? '') === 'lore');
ok('a second take = null (emptied)', act_fx_take() === null);
act_fx_note(['latch' => 'repairs']); act_fx_note(['k' => 'check', 'r' => 'win', 'i' => '🔨']); act_fx_note(['ms' => 15]); act_fx_note(['ms' => 34]); act_fx_note(['latch' => 'cheer']); act_fx_note(['crate' => 1]); act_fx_note(['ms' => 15]);
$t = act_fx_take();
ok('latch (the first), act, the highest ms, crate: one payload', $t === ['k' => 'check', 'r' => 'win', 'i' => '🔨', 'latch' => 'repairs', 'ms' => 34, 'crate' => 1], js($t));
act_fx_note(['k' => 'check', 'r' => 'win', 'i' => '🔨']); act_fx_note(['k' => 'gossip', 'r' => 'win', 'i' => '💬']);
ok('a later act replaces k / r / i', (act_fx_take()['k'] ?? '') === 'gossip');
act_fx_note(['k' => 'Bad Slug!', 'r' => 'maybe', 'i' => '"><b>', 'latch' => 'roof', 'ms' => 33, 'crate' => 0]);
ok('bad values are dropped (nothing to play = nothing kept)', act_fx_take() === null);
act_fx_note(['k' => 'tend', 'r' => 'odd', 'i' => '🌿🌿🌿🌿🌿🌿🌿🌿🌿🌿']); $t = act_fx_take();
ok('a bad r is empty, an icon is at most 8 characters', ($t['r'] ?? 'x') === '' && mb_strlen($t['i']) === 8, js($t));
act_fx_note([]); act_fx_note(['k' => '']);
ok('an empty note keeps nothing', act_fx_take() === null);

echo "== act_fx_on 0 / Lasting marks off = no key\n";
act_fx_note(['k' => 'lore', 'r' => 'win', 'i' => '📖']);
setg('act_fx_on', '0');
ok('act_fx_on 0: take = null (also for a note made before)', act_fx_take() === null);
act_fx_note(['k' => 'lore', 'r' => 'win', 'i' => '📖']);
setg('act_fx_on', '1');
ok('act_fx_on 0: a note is not kept', act_fx_take() === null);
setg('stop_marks_open', '0');
act_fx_note(['k' => 'lore', 'r' => 'win', 'i' => '📖']);
ok('Lasting marks off: nothing kept, rb_fx_ready false', act_fx_take() === null && !rb_fx_ready());
setg('stop_marks_open', '1');

echo "== the JSON replies: here_fx_reply / spot_fx_reply\n";
$toasts = [['type' => 'ok', 'msg' => 'a', 'fx' => ['k' => 'check', 'r' => 'miss', 'i' => '🔨', 'latch' => 'repairs']], ['type' => 'ok', 'msg' => 'b']];
act_fx_note(['ms' => 50]);
$r = here_fx_reply($toasts);
ok('the fx a flash put on a toast and the pending one: one fx key', ($r['fx']['k'] ?? '') === 'check' && $r['fx']['latch'] === 'repairs' && $r['fx']['ms'] === 50 && $r['fx']['r'] === 'miss', js($r));
ok('the toasts lose their fx', !array_filter($toasts, fn($t) => isset($t['fx'])), js($toasts));
ok('nothing pending, no toast fx: no key', here_fx_reply($toasts) === []);
$toasts = [['type' => 'ok', 'msg' => 'a', 'fx' => ['k' => 'check']]];
setg('act_fx_on', '0');
act_fx_note(['k' => 'lore']);
ok('act_fx_on 0: no key, toasts cleaned', here_fx_reply($toasts) === [] && !isset($toasts[0]['fx']));
setg('act_fx_on', '1');
act_fx_note(['k' => 'town', 'r' => 'win', 'i' => '🍰']); $toasts = [];
ok('spot_fx_reply (town square card) gives the same key', (spot_fx_reply($toasts)['fx']['k'] ?? '') === 'town');

echo "== a real stop act: stop_do notes it, flash carries it once, the JSON path takes it\n";
setg('stop_jobs_on', '0');   // stop jobs: tales and gossip are off the village menu, so the plain act is tried on the old pool (switch off); the job place follows below
$vloc = null; $act = null;
q('UPDATE users SET game_minute = 600 WHERE id = ?', [$uid]);   // the stop's list can follow the hour: read it at the hour the acts are done
foreach (q("SELECT * FROM locations WHERE kind = 'village' ORDER BY id")->fetchAll() as $cand) {
    $c = array_values(array_filter(stop_pool($cand, null, $uid)['offer'], fn($a) => in_array($a['kind'], ['gossip', 'lore'], true) && (int)$a['energy'] <= 1));
    if ($c) { $vloc = $cand; $act = $c[0]; break; }
}
ok('a village with a tale or gossip', $vloc !== null);
$go = function () use ($uid, &$vloc): void {   // by reference: the job place section below moves the gnome to its own stop
    q("DELETE FROM expeditions WHERE user_id = ? AND status = 'active'", [$uid]);
    q('DELETE FROM stop_log WHERE user_id = ?', [$uid]);
    q('UPDATE users SET location_id = ?, coins = 100000, energy = 50, game_minute = 600 WHERE id = ?', [(int)$vloc['id'], $uid]);
};
$go(); $_SESSION = [];
[$done, $msg] = stop_do($u(), $vloc, (string)$act['slug'], []);
ok('stop_do goes through', $done, $msg);
$n0 = count($_SESSION['flash'] ?? []);
flash($msg);
$f = $_SESSION['flash'][$n0]['fx'] ?? null;
ok('the flash carries {k, r, i} of the act, the full payload', ($f['k'] ?? '') === (string)$act['kind'] && ($f['i'] ?? '') === (string)$act['icon'] && array_keys($f) === ['k', 'r', 'i', 'latch', 'ms', 'crate'], js($f));
ok('data-fx on the flash element', str_contains(flash_fx_attr($_SESSION['flash'][$n0]), 'data-fx="'));
flash('next'); ok('once: the next flash has none', !isset($_SESSION['flash'][$n0 + 1]['fx']));
$go(); $_SESSION = [];
stop_do($u(), $vloc, (string)$act['slug'], []);
$toasts = take_toasts(); $r = here_fx_reply($toasts);
ok('JSON path (no flash): the reply has fx with the act kind', ($r['fx']['k'] ?? '') === (string)$act['kind'], js($r));
setg('stop_jobs_on', '1');

echo "== stop jobs on: the jobs of a job place carry fx (Stock the larder, Help a local, the repair job)\n";
// 3.0.05 stop jobs v2: a job place offers no signature act any more (its text is the Help a local story); the three jobs are what is done there
require_once APP_ROOT . '/includes/stop_jobs.php';
require_once APP_ROOT . '/includes/stop_jobs2.php';
$vloc = null; $act = null;
foreach (q("SELECT * FROM locations WHERE kind = 'village' ORDER BY id")->fetchAll() as $cand) {
    if (!stop_job_place($cand)) continue;
    $sp = stop_acts()[stop_menu()[(string)$cand['slug']]['special']] ?? null;   // the special: still an act tile in the Do here strip (for the 'too late' reason below)
    if ($sp && gclock_time_cost(stop_time_key($sp)) > 0) { $vloc = $cand; $act = $sp; break; }
}
ok('a job place with a special that takes time (' . ($vloc['slug'] ?? '-') . ': ' . ($act['slug'] ?? '-') . ')', $vloc !== null);
$jl = (int)$vloc['id'];
$clean = function () use ($uid, $jl): void { q('DELETE FROM stop_prog WHERE user_id = ? AND location_id = ?', [$uid, $jl]); q('DELETE FROM stop_marks WHERE user_id = ? AND location_id = ?', [$uid, $jl]); mark_latched($uid, $jl, true); };
$full = fn($f, string $i) => ($f['k'] ?? '') === 'job' && in_array($f['r'] ?? '', ['win', 'miss'], true) && ($f['i'] ?? '') === $i && array_keys($f) === ['k', 'r', 'i', 'latch', 'ms', 'crate'];
// Stock the larder: stage 1, goods in, no work done; one work day (flash path)
$clean();
foreach (['v' => 1, 'stage' => 0, 'brought' => 1, 'units' => 0] as $k => $n) stop_job2_put($uid, $jl, 'larder', $k, $n);
$go(); $_SESSION = [];
[$done, $msg] = stop_job2_work($u(), $vloc, 'larder', 0);
ok('a work day on Stock the larder goes through', $done, $msg);
$n0 = count($_SESSION['flash'] ?? []);
flash($msg);
$f = $_SESSION['flash'][$n0]['fx'] ?? null;
ok('the flash carries {k: job, r: win or miss, i: 🥫}, the full payload', $full($f, '🥫'), js($f));
ok('data-fx on the flash element', str_contains(flash_fx_attr($_SESSION['flash'][$n0]), 'data-fx="'));
flash('next'); ok('once: the next flash has none', !isset($_SESSION['flash'][$n0 + 1]['fx']));
// Help a local: a search nearby (find stage), then a day of help (hand stage), on the JSON path
$clean();
foreach (['v' => 1, 'stage' => 0, 'brought' => 0, 'units' => 0, 'miss' => 0] as $k => $n) stop_job2_put($uid, $jl, 'cheer', $k, $n);
$go(); $_SESSION = [];
[$done, $msg] = stop_job2_search($u(), $vloc, 0);
ok('Help a local: a search nearby goes through', $done, $msg);
$toasts = []; $r = here_fx_reply($toasts);
ok('...and notes fx {k: job, r: win (found) or miss, i: 🔎}', $full($r['fx'] ?? null, '🔎'), js($r));
[$done2, $msg2] = stop_job2_search($u(), $vloc, 0);
$toasts = []; $r = here_fx_reply($toasts);
ok('a refused second search the same game day notes no fx', !$done2 && $r === [], js([$msg2, $r]));
foreach (['stage' => 1, 'units' => 0] as $k => $n) stop_job2_put($uid, $jl, 'cheer', $k, $n);
$go(); $_SESSION = [];
[$done, $msg] = stop_job2_work($u(), $vloc, 'cheer', 0);
ok('Help a local: a day of help goes through', $done, $msg);
$toasts = []; $r = here_fx_reply($toasts);
ok('...and notes fx {k: job, r: win or miss, i: 💛}', $full($r['fx'] ?? null, '💛'), js($r));
$clean();
// the Rest card (a nap, once a game day here): the rest effect (💤), as the old rest service had
$gc0 = setting('game_clock_on');
setg('game_clock_on', '1');
$go(); $_SESSION = [];
q('UPDATE users SET energy = 1 WHERE id = ?', [$uid]);
[$done, $msg] = stop_job2_rest($u(), $vloc);
ok('Rest: a nap goes through', $done, $msg);
$toasts = []; $r = here_fx_reply($toasts);
ok('...and notes fx {k: rest, r: win}', ($r['fx']['k'] ?? '') === 'rest' && ($r['fx']['r'] ?? '') === 'win', js($r));
[$done2, $msg2] = stop_job2_rest($u(), $vloc);
$toasts = []; $r = here_fx_reply($toasts);
ok('a refused second nap here the same game day notes no fx', !$done2 && $r === [], js([$msg2, $r]));
setg('game_clock_on', $gc0 === '' ? '0' : $gc0);
// the repair job: stage 1, materials in, no work done; one work session
$jl = (int)$vloc['id'];
q("DELETE FROM stop_prog WHERE user_id = ? AND location_id = ?", [$uid, $jl]); q('DELETE FROM stop_marks WHERE user_id = ? AND location_id = ?', [$uid, $jl]); mark_latched($uid, $jl, true);
foreach (['job:v' => 1, 'job:stage' => 0, 'job:brought' => 1, 'job:units' => 0] as $k => $n) stop_prog_set($uid, $jl, $k, $n);
$go(); $_SESSION = [];
[$done, $msg] = stop_job_work($u(), $vloc, 0);
ok('a work session on the repair job goes through', $done, $msg);
$toasts = []; $r = here_fx_reply($toasts);
ok('...and notes fx {k: job, r: win or miss, i: 🔨}', ($r['fx']['k'] ?? '') === 'job' && in_array($r['fx']['r'] ?? '', ['win', 'miss'], true) && ($r['fx']['i'] ?? '') === '🔨', js($r));
[$done2, $msg2] = stop_job_work($u(), $vloc, 0);
$toasts = []; $r = here_fx_reply($toasts);
ok('a refused second session the same game day notes no fx', !$done2 && $r === [], js([$msg2, $r]));
q("DELETE FROM stop_prog WHERE user_id = ? AND location_id = ?", [$uid, $jl]); q('DELETE FROM stop_marks WHERE user_id = ? AND location_id = ?', [$uid, $jl]); mark_latched($uid, $jl, true);

echo "== the Do here strip: 'too late' tile reason (section 3)\n";
$t0 = setting('game_clock_on');
setg('game_clock_on', '1');
q('UPDATE users SET location_id = ?, game_minute = ? WHERE id = ?', [(int)$vloc['id'], 21 * 60 + 58, $uid]);
$min = gclock_time_cost(stop_time_key($act));
$close = gclock_place_hours($vloc)[1];
$late = here_too_late($u(), $vloc, $act);
if ($min > 0 && 21 * 60 + 58 < $close) ok("21:58: '$late'", $late === 'Too late today (needs ' . $min . ' min before ' . sprintf('%02d:%02d', intdiv($close, 60), $close % 60) . ').', "$min $close");
else ok('the act takes time and the stop is open at 21:58', false, "$min $close");
q('UPDATE users SET game_minute = 600 WHERE id = ?', [$uid]);
ok('10:00: no reason', here_too_late($u(), $vloc, $act) === '');
q('UPDATE users SET game_minute = ? WHERE id = ?', [$close + 10, $uid]);
ok('after closing: no "too late" (the card says closed)', here_too_late($u(), $vloc, $act) === '');
setg('game_clock_on', '0');
q('UPDATE users SET game_minute = ? WHERE id = ?', [21 * 60 + 58, $uid]);
ok('game clock off: never', here_too_late($u(), $vloc, $act) === '');
setg('game_clock_on', $t0 === '' ? '0' : $t0);
q('UPDATE users SET game_minute = 600 WHERE id = ?', [$uid]);

echo "== the 📦 tile (first in the strip while a repair gate holds)\n";
$kind = here_kind($vloc);
$found = here_layout_find(here_layouts_all(), $kind, (string)($vloc['landscape'] ?? ''), (string)$vloc['slug'], here_layout_ctx($vloc, $kind));
$spots = $found ? here_spots($u(), $vloc, $found[1], 'here.php', $kind) : [];
$L = $found[1] ?? [];
if (!is_file(APP_ROOT . '/includes/repair_needs.php')) {
    ok('without includes/repair_needs.php: no crate tile', !here_crate_held($u(), $vloc) && !array_filter(here_extra_list($u(), $vloc, $spots, $kind, $L), fn($x) => $x['t'] === 'crate'));
    $GLOBALS['held'] = 1;
    function repair_gates_on(): bool { return stop_marks_on() && setting('repair_items_on') === '1'; }
    function repair_gate_state(int $uid, array $loc): array { return [0, 34, $GLOBALS['held'], 0, []]; }   // stand-in (section 4 signature)
    function repair_gate_filter(int $uid, array $loc, int $cur, int $pts): int { return $pts; }
    function repair_gate_lines(int $uid, array $loc): array { return []; }
    function repair_gate_row_html(int $uid, array $loc): string { return ''; }
    $x = here_extra_list($u(), $vloc, $spots, $kind, $L);
    ok('a gate holds: the crate tile is first', ($x[0]['t'] ?? '') === 'crate', js(array_column($x, 't')));
    ok('only once', count(array_filter($x, fn($y) => $y['t'] === 'crate')) === 1);
    set_setting('nav_dock', '1'); setting('__reload__');
    $h = here_extra_do($u(), $vloc, 'here.php', $spots, $kind, $L);
    if ($h !== '') ok('the tile is a link to the card\'s crate row (#crate), 📦', (bool)preg_match('~<a class="hxcrate" hidden href="[^"]*here\.php#crate" data-xname="Crate" data-xicon="📦" data-xhref="[^"]*#crate"></a>~u', $h), substr($h, 0, 300));
    $GLOBALS['held'] = 0;
    ok('the gate paid: no crate tile', !array_filter(here_extra_list($u(), $vloc, $spots, $kind, $L), fn($y) => $y['t'] === 'crate'));
    $GLOBALS['held'] = 1; setg('repair_items_on', '0');
    ok('repair_items_on 0: no crate tile', !here_crate_held($u(), $vloc));
    setg('repair_items_on', '1'); setg('stop_marks_open', '0');
    ok('Lasting marks off: no crate tile', !here_crate_held($u(), $vloc));
    setg('stop_marks_open', '1');
} else echo "skip the stand-in (includes/repair_needs.php is there; its own suite tests the gate)\n";

q('DELETE FROM stop_log WHERE user_id = ?', [$uid]);
setg('stop_marks_open', '0');
echo $fails ? "$fails FAILED\n" : "ok\n";
exit($fails ? 1 : 0);
