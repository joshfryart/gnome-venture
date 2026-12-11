<?php
// 2.9.90 rebuild the area, core (claude/plan-rebuild-final.md sections 2, 4, 10): the settings, rb_load, and the hooks in stops.php,
// stop_marks.php and flash(). They do nothing with the build tasks' files absent, with each switch 0 and with stop_marks_open 0; with
// stand-in collaborators (only defined when the real files are absent) they call the section 4 contract at the right places; flash carries fx once.
// Run by rebuild_hooks.sh on a walk.sh install: php tests/rebuild_hooks.php GAME
$_SERVER['SCRIPT_NAME'] = '/index.php';
require $argv[1] . '/includes/bootstrap.php';
require_once APP_ROOT . '/includes/stops.php';
require_once APP_ROOT . '/includes/local.php';
$fails = 0;
function ok(string $what, bool $cond, string $extra = ''): void { global $fails; echo ($cond ? 'ok   ' : 'FAIL ') . $what . ($cond ? '' : "  ($extra)") . "\n"; if (!$cond) $fails++; }
function setg(string $k, string $v): void { set_setting($k, $v); setting('__reload__'); }
$_SESSION = [];
$uid = (int)q_val("SELECT id FROM users WHERE username = 'sprout'");
ok('player sprout exists', $uid > 0);
$u = fn() => q_one('SELECT * FROM users WHERE id = ?', [$uid]);
$GLOBALS['CURRENT_USER'] = $u();
$SW = ['act_fx_on', 'repair_items_on', 'area_rebuild_on', 'repair_leads_on'];
$FILES = ['act_fx', 'repair_needs', 'area_rebuild', 'repair_leads'];
$absent = array_filter($FILES, fn($f) => !is_file(APP_ROOT . '/includes/' . $f . '.php'));
$allAbsent = count($absent) === count($FILES);
$sw = function (string $v) use ($SW): void { foreach ($SW as $k) setg($k, $v); };
$reset = function () use ($uid): void {
    foreach (['stop_marks', 'stop_mark_use', 'stop_prog', 'stop_log'] as $t) { try { q("DELETE FROM $t WHERE user_id = ?", [$uid]); } catch (Throwable $e) { /* table made later */ } }
    mark_latched($uid, (int)($GLOBALS['rblid'] ?? 0), true); mark_held($uid, true);
};

echo "== settings (section 2): int-only, registered, defaults\n";
$schema = settings_schema();
foreach ($SW as $k) ok("$k: select 0 / 1, default 1", ($schema[$k]['type'] ?? '') === 'select' && $schema[$k]['default'] === '1' && array_keys($schema[$k]['options']) === [0, 1]);
ok('repair_free_gates: int 0-20, default 4', ($schema['repair_free_gates']['type'] ?? '') === 'int' && $schema['repair_free_gates']['default'] === '4' && $schema['repair_free_gates']['min'] === 0 && $schema['repair_free_gates']['max'] === 20);
foreach (array_merge($SW, ['repair_free_gates']) as $k) ok("$k carries no key / token / pass / _at / _done / last_ (it travels)", !preg_match('/key|token|pass|_at$|_done|last_/', $k));

echo "== the loader (section 4)\n";
ok('rb_load: a missing file is false, no error', rb_load('no_such_rb_file_x') === false);
ok('rb_load: no path tricks', rb_load('../config') === false && rb_load('') === false && rb_load('A/b') === false);
ok('rb_load: an existing file loads (stop_art)', rb_load('stop_art') === true && function_exists('stop_art_on'));
ok('rb_fn: missing file + missing function = false', rb_fn('no_such_rb_file_x', 'no_such_fn_x') === false);
ok('rb_fn: a function already there = true', rb_fn('no_such_rb_file_x', 'stop_do') === true);
foreach (['rb_load', 'rb_fn', 'rb_fx_ready', 'rb_fx_note', 'flash_fx_attr', 'stop_time_key', 'stop_fx_payload', 'mark_gates_ready', 'mark_area_ready', 'mark_gate_filter'] as $fn) ok("core function $fn", function_exists($fn));

echo "== stop_fx_payload (fx: k, r, i)\n";
foreach ([['check', 'x', 'str ok', 'win'], ['check', 'x', 'str miss', 'miss'], ['pick', 'x', 'miss', 'miss'], ['power', 'x', 'near', 'near'], ['contest', 'x', 'draw', 'near'],
          ['tend', 'x', 'done', 'done'], ['tend', 'x', 'step 1', 'win'], ['collect', 'x', 'seen Owl', 'miss'], ['collect', 'x', 'new Owl', 'win'], ['lore', 'x', 'tale 2', 'win']] as [$k, $s, $n, $r])
    ok("$k '$n' = $r", stop_fx_payload($k, $s, $n, '🔨') === ['k' => $k, 'r' => $r, 'i' => '🔨']);
foreach (STOP_FX_SLUGS as $s) ok("$s gives its slug as k", stop_fx_payload('check', $s, '', '🔨')['k'] === $s);

echo "== stop_time_key (section 3 key, 'stop' until game_clock.php has gclock_stop_key or with its switch off)\n";
$acts = stop_acts();
if (!function_exists('gclock_stop_key')) {
    ok('no gclock_stop_key: every act keys "stop" (' . count($acts) . ' acts)', !array_filter($acts, fn($a) => stop_time_key($a) !== 'stop'));
} else {
    setg('act_time_by_kind', '0');
    ok('act_time_by_kind 0: every act keys "stop"', !array_filter($acts, fn($a) => stop_time_key($a) !== 'stop'));
    setg('act_time_by_kind', '1');
    ok('act_time_by_kind 1: keys are plain words', !array_filter($acts, fn($a) => !preg_match('/^[a-z0-9_]+$/', stop_time_key($a))));
}

echo "== flash_fx_attr\n";
ok('no fx: no attribute', flash_fx_attr(['msg' => 'x', 'type' => 'ok']) === '' && flash_fx_attr(['msg' => 'x', 'type' => 'ok', 'fx' => []]) === '');
$at = flash_fx_attr(['msg' => 'x', 'type' => 'ok', 'fx' => ['k' => 'check', 'r' => 'win', 'i' => '"><script>']]);
ok('fx: data-fx JSON, escaped', str_starts_with($at, ' data-fx="{') && !str_contains($at, '<script>') && json_decode(html_entity_decode(substr($at, 10, -1), ENT_QUOTES), true)['k'] === 'check', $at);

// A village with a plain act to do, and the gnome there.
$reset();
setg('stop_marks_open', '1');
setg('stop_jobs_on', '0');   // stop jobs: the hooks below sit on the old pool (a tale or gossip at a village, mend_board feeding Repairs, the crate gate), which runs with the switch off
$vloc = null; $act = null;
foreach (q("SELECT * FROM locations WHERE kind = 'village' ORDER BY id")->fetchAll() as $cand) {
    $c = array_values(array_filter(stop_pool($cand, null, $uid)['offer'], fn($a) => in_array($a['kind'], ['gossip', 'lore'], true) && (int)$a['energy'] <= 1));
    if ($c) { $vloc = $cand; $act = $c[0]; break; }
}
ok('a village with a tale or gossip (' . ($vloc['name'] ?? '-') . ', ' . ($act['slug'] ?? '-') . ')', $vloc !== null);
$lid = (int)$vloc['id'];
$GLOBALS['rblid'] = $lid;
$moveTo = function () use ($uid, $lid): void {
    q("DELETE FROM expeditions WHERE user_id = ? AND status = 'active'", [$uid]);
    q('UPDATE users SET location_id = ?, coins = 100000, energy = 50, game_minute = 360 WHERE id = ?', [$lid, $uid]);   // 2.9.90 times: acts take minutes by kind now, so each go starts at 06:00 (the offer follows the time of day)
};
$mend = $acts['mend_board'];
$runMend = function (int $start) use ($uid, $vloc, $lid, $u, $mend, $reset): array {   // mend_board (Repairs) with the bar at $start: [lines, bar after]
    $reset();
    stop_prog_set($uid, $lid, 'meter:repairs', $start, ['d' => gclock_my_date(), 'mk' => 1]);
    db_insert('stop_log', ['user_id' => $uid, 'location_id' => $lid, 'visit_key' => 'rb' . random_int(1, 1 << 30), 'day' => gclock_my_date(), 'act' => 'mend_board', 'kind' => 'check', 'note' => '', 'at' => now()]);
    $lines = mark_after($u(), $vloc, $mend, '', false);
    return [$lines, mark_bar_get($uid, $lid, 'repairs')];
};
$pts = mark_points($uid, $vloc, $mend, '', false)['repairs'] ?? 0;
$sw('0'); [$base, $baseBar] = $runMend(10);
$want = array_values(array_filter($base, fn($l) => str_contains($l, 'Repairs')));

if ($allAbsent) {
    echo "== the build tasks' files are absent: every hook is a no-op\n";
    foreach (['1', '0'] as $v) {
        $sw($v);
        [$l, $b] = $runMend(10);
        ok("switches $v: mark_after lines and the bar as before (" . implode(' / ', $l) . ')', $l === $base && $b === $baseBar);
        ok("switches $v: the Repairs line is the old '+N'", (bool)array_filter($l, fn($x) => preg_match('/Repairs \+\d+$/u', $x)), implode(' / ', $l));
        ok("switches $v: no gate, no area, no fx", !mark_gates_ready() && !mark_area_ready() && !rb_fx_ready());
        ok("switches $v: mark_gate_filter passes the points through", mark_gate_filter($uid, $vloc, 'repairs', 30, 9) === 9);
        ok("switches $v: no crate row on the bars", !str_contains(mark_bars_html($uid, $lid), 'mk-crate'));
        $reset(); $moveTo();
        $_SESSION = [];
        [$done, $msg] = stop_do($u(), $vloc, (string)$act['slug'], []);
        ok("switches $v: stop_do goes through ($msg)", $done);
        flash($msg);
        ok("switches $v: its flash carries no fx", !isset($_SESSION['flash'][0]['fx']) && count($_SESSION['flash']) === 1);
    }
    $sw('1');
} else echo "skip the absent-files part (present: " . implode(', ', array_diff($FILES, $absent)) . ")\n";

if ($allAbsent) {
    echo "== stand-in collaborators (section 4 signatures): the hooks call them at the right places\n";
    $GLOBALS['rbq'] = null; $GLOBALS['rbcalls'] = []; $GLOBALS['rbcap'] = 33;
    function act_fx_note(array $fx): void { $GLOBALS['rbcalls'][] = 'note'; if (setting('act_fx_on') === '1') $GLOBALS['rbq'] = ($GLOBALS['rbq'] ?? []) + $fx; }
    function act_fx_take(): ?array { $q = $GLOBALS['rbq']; $GLOBALS['rbq'] = null; return setting('act_fx_on') === '1' ? $q : null; }
    function repair_gates_on(): bool { return stop_marks_on() && setting('repair_items_on') === '1'; }
    function repair_gate_filter(int $uid, array $loc, int $cur, int $pts): int {
        $GLOBALS['rbcalls'][] = 'filter';
        if (!repair_gates_on()) return $pts;   // the contract: switch off = no gate (a bank would be paid in here)
        if (!empty($GLOBALS['rbnest'])) mark_bar_add($uid, $loc, 'repairs', 1);   // a nested add (not allowed by the contract) must not loop
        return max(0, min($pts, $GLOBALS['rbcap'] - $cur));
    }
    function repair_gate_lines(int $uid, array $loc): array { $GLOBALS['rbcalls'][] = 'lines'; return ['Held: hand in the crate (3 Birch Log). 7 banked.']; }
    function repair_gate_row_html(int $uid, array $loc): string { $GLOBALS['rbcalls'][] = 'row'; return '<div id="crate">📦 crate</div>'; }
    function repair_gate_state(int $uid, array $loc): array { return [0, 34, 1, 0, []]; }
    function area_rb_after(array $u, array $loc): array { $GLOBALS['rbcalls'][] = 'area'; rb_fx_note(['ms' => 15]); return ['🛒 First cart (stub)']; }
    $calls = function (): array { $c = array_count_values($GLOBALS['rbcalls']); $GLOBALS['rbcalls'] = []; return $c; };

    setg('stop_marks_open', '0');
    $calls();
    ok('marks off: filter not asked, points through', mark_gate_filter($uid, $vloc, 'repairs', 30, 9) === 9 && !$calls());
    ok('marks off: nothing ready', !mark_gates_ready() && !mark_area_ready() && !rb_fx_ready());
    $_SESSION = []; rb_fx_note(['k' => 'x']); flash('marks off');
    ok('marks off: no note taken, flash plain', !isset($_SESSION['flash'][0]['fx']) && !$calls());
    setg('stop_marks_open', '1');

    $sw('1'); $calls();
    [$l, $b] = $runMend(30);
    $c = $calls();
    ok('all on: the gate holds the bar at 33', $b === 33, (string)$b);
    ok('all on: line "Repairs +3 (33)" + the gate line + the milestone line', (bool)array_filter($l, fn($x) => str_ends_with($x, 'Repairs +3 (33)')) && in_array('Held: hand in the crate (3 Birch Log). 7 banked.', $l, true) && in_array('🛒 First cart (stub)', $l, true), implode(' / ', $l));
    ok('all on: filter once, lines once, area once', ($c['filter'] ?? 0) === 1 && ($c['lines'] ?? 0) === 1 && ($c['area'] ?? 0) === 1, json_encode($c));
    $GLOBALS['rbnest'] = 1;
    [, $b] = $runMend(30); $c = $calls();
    ok('a nested mark_bar_add inside the filter skips the filter (no loop), the gate still holds', ($c['filter'] ?? 0) === 1 && $b === 33, json_encode($c) . ' ' . $b);
    $GLOBALS['rbnest'] = 0;
    [$l0] = $runMend(33); $calls();
    ok('all on: none added = "Repairs held at 33"', (bool)array_filter($l0, fn($x) => str_ends_with($x, 'Repairs held at 33')), implode(' / ', $l0));
    $GLOBALS['rbcap'] = 100;
    [$l, $b] = $runMend(10); $calls();
    ok('all on, gate open: the line is the old "+N"', (bool)array_filter($l, fn($x) => preg_match('/Repairs \+\d+$/u', $x)) && $b > 10 && $l[0] === $base[0], implode(' / ', $l));
    ok('all on: crate row under the Repairs bar', str_contains(mark_bars_html($uid, $lid), '<li class="mk-crate"><div id="crate">📦 crate</div></li>'));
    $GLOBALS['rbq'] = null;
    [$l, $b] = $runMend(99); $calls();
    ok('a latch notes fx latch = repairs', $b === 100 && (($GLOBALS['rbq']['latch'] ?? '') === 'repairs'), json_encode($GLOBALS['rbq']));
    $GLOBALS['rbq'] = null;

    echo "== stop_do and flash carry the fx once\n";
    $reset(); $moveTo(); $_SESSION = [];
    [$done, $msg] = stop_do($u(), $vloc, (string)$act['slug'], []);
    ok('stop_do goes through', $done, $msg);
    $q = $GLOBALS['rbq'];
    ok('stop_do noted k, r, i', ($q['k'] ?? '') === (string)$act['kind'] && in_array($q['r'] ?? '', ['win', 'near', 'miss', 'done'], true) && ($q['i'] ?? '') === (string)$act['icon'], json_encode($q));
    $n0 = count($_SESSION['flash'] ?? []);   // stop_do may flash a notice of its own first
    flash($msg);
    ok('the flash carries it', ($_SESSION['flash'][$n0]['fx']['k'] ?? '') === (string)$act['kind'], json_encode($_SESSION['flash'] ?? []));
    flash('Something else');
    ok('once: the next flash carries none', !isset($_SESSION['flash'][$n0 + 1]['fx']) && $GLOBALS['rbq'] === null);
    rb_fx_note(['k' => 'gossip', 'r' => 'win', 'i' => '💬']); flash('Something else');
    ok('a repeat flash keeps one line and gets the new fx', count($_SESSION['flash']) === $n0 + 2 && ($_SESSION['flash'][$n0 + 1]['fx']['k'] ?? '') === 'gossip');
    $f = take_flashes();
    ok('take_flashes hands it on', ($f[$n0]['fx']['k'] ?? '') === (string)$act['kind'] && flash_fx_attr($f[$n0]) !== '');
    $_SESSION = [];
    rb_fx_note(['k' => 'lore', 'r' => 'win', 'i' => '📖']); flash('A tale 50% true');
    [$side, $top] = msglog_render();
    ok('message log: data-fx on the new line of the side list only', substr_count($side, 'data-fx=') === 1 && !str_contains($top, 'data-fx=') && str_contains($side, 'A tale 50% true'), $side);
    [$side2] = msglog_render();
    ok('next page: the old line has no data-fx and the log keeps no fx', !str_contains($side2, 'data-fx=') && !isset($_SESSION['msglog'][0]['fx']));
    $_SESSION = [];
    rb_fx_note(['k' => 'lore', 'r' => 'win', 'i' => '📖']); flash('A tale');
    $t = take_toasts();
    ok('take_toasts (JSON replies): the toast carries the fx', ($t[0]['fx']['k'] ?? '') === 'lore', json_encode($t));
    flash('plain'); $t = take_toasts();
    ok('a toast without fx has no fx key', $t && !array_key_exists('fx', end($t)), json_encode($t));

    echo "== each switch 0\n";
    $sw('1'); setg('act_fx_on', '0'); $calls(); $_SESSION = []; $GLOBALS['rbq'] = null;
    $reset(); $moveTo();
    stop_do($u(), $vloc, (string)$act['slug'], []); flash('x');
    ok('act_fx_on 0: no note, no fx on the flash', !isset($calls()['note']) && !isset($_SESSION['flash'][0]['fx']) && $GLOBALS['rbq'] === null);
    $sw('1'); setg('repair_items_on', '0'); $GLOBALS['rbcap'] = 33; $calls();
    [$l, $b] = $runMend(30); $c = $calls();
    ok('repair_items_on 0: no hold, no gate line, the old "+N" line', $b === 30 + $pts && !in_array('Held: hand in the crate (3 Birch Log). 7 banked.', $l, true) && (bool)array_filter($l, fn($x) => str_ends_with($x, 'Repairs +' . $pts)), implode(' / ', $l) . ' ' . $b);
    ok('repair_items_on 0: the filter is still asked (it pays a bank in), lines and row are not', ($c['filter'] ?? 0) === 1 && !isset($c['lines']) && !str_contains(mark_bars_html($uid, $lid), 'mk-crate'), json_encode($c));
    $sw('1'); setg('area_rebuild_on', '0'); $calls();
    [$l] = $runMend(10); $c = $calls();
    ok('area_rebuild_on 0: area_rb_after not called', !isset($c['area']) && !in_array('🛒 First cart (stub)', $l, true));
    $sw('1'); setg('repair_leads_on', '0');
    ok('repair_leads_on 0: core has no lead call site (stop_folk.php is the leads task\'s)', setting('repair_leads_on') === '0');
    echo "== Larder and Cheer are never gated\n";
    $sw('1'); $calls();
    ok('mark_gate_filter: larder / cheer pass, not asked', mark_gate_filter($uid, $vloc, 'larder', 30, 9) === 9 && mark_gate_filter($uid, $vloc, 'cheer', 30, 9) === 9 && !$calls());
} else echo "skip the stand-in part (the real files are there; their own suites test them)\n";
$reset();
setg('stop_marks_open', '0'); foreach (array_merge($SW, ['stop_jobs_on']) as $k) q('DELETE FROM settings WHERE name = ?', [$k]); setting('__reload__');
echo $fails ? "$fails FAILED\n" : "ok\n";
exit($fails ? 1 : 0);
