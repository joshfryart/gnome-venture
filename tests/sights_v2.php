<?php
// 2.8.99 Sights v2 (game/includes/trail_sights_v2.php, claude/proposal-sights-rework.md slices 1 and 2): the setting, the new card, a tap on the picture, the no-fail rule,
// the result card, the rest in sleeps. Setting off = the old Sights (a miss pays nothing and a slip costs energy).
// 2.8.101: the setting defaults to On; slices 4 (stamps, trail_sight_seen, "Sights of <area> N of M"), 5 (errands, Journey step kind sight, Standing Folk errands),
// 6 (the bar feed, "Also:"), 7 (Standing pages, Lasting marks on Sights), 8 (the garden Sight), 10 (wording, news, the grey leaf on the map). The old-behaviour checks set it to 0.
// php tests/sights_v2.php GAME_DIR   (an installed game, player "sprout"; walk.sh installs one). Model: tests/trail_sights_284.php.
$_SERVER['SCRIPT_NAME'] = '/adventure.php';
require $argv[1] . '/includes/bootstrap.php';
require_once $argv[1] . '/includes/adventure.php';
require_once $argv[1] . '/includes/trail_tiles.php';
require_once $argv[1] . '/includes/trail_sights.php';
require_once $argv[1] . '/includes/tools.php';
require_once $argv[1] . '/includes/gathering.php';
$fails = 0;
if (session_status() !== PHP_SESSION_ACTIVE) @session_start();
set_setting('npc_clockwork', '0'); set_setting('sights_walk_cap', '6');
$GLOBALS['gv_sights_nocache'] = true;
set_exception_handler(function (Throwable $e) { echo '  EXCEPTION ' . get_class($e) . ': ' . $e->getMessage() . ' @ ' . basename($e->getFile()) . ':' . $e->getLine() . "\n"; echo "FAILED\n"; exit(1); });
function t(string $what, callable $f): void { try { $r = $f(); ok($what, $r === true, is_string($r) ? $r : json_encode($r)); } catch (Throwable $e) { ok($what, false, get_class($e) . ': ' . $e->getMessage() . ' @ ' . basename($e->getFile()) . ':' . $e->getLine()); } }
function ok(string $what, bool $cond, string $extra = ''): void { global $fails; echo ($cond ? '  ok   ' : '  FAIL ') . $what . ($cond ? '' : "  $extra") . "\n"; if (!$cond) $fails++; }
$all = trail_sights_all(); $base = $all['grassland-the-clover-patch'];
$u = q_one("SELECT * FROM users WHERE username = 'sprout'");
$uid = (int)$u['id'];
$row = fn() => q_one('SELECT * FROM users WHERE id = ?', [$uid]);
$v2 = function (bool $on) { set_setting('sights_v2_open', $on ? '1' : '0'); setting('__reload__'); };

echo "== the setting\n";
t('sights_v2_open defaults to 1 (On, 2.8.101), with a plain label that still says what Off does', fn() => (settings_schema()['sights_v2_open']['default'] ?? '') === '1' && str_contains(settings_schema()['sights_v2_open']['label'] ?? '', 'Off = Sights as before') ? true : (settings_schema()['sights_v2_open']['default'] ?? '?'));

echo "== the walk\n";
set_setting('gnav_on', '1'); set_setting('gnav_tiles', '1'); set_setting('game_clock_on', '1'); set_setting('weather_force', 'sun'); set_setting('stop_daypart_force', 'day'); setting('__reload__');   // the time of day is forced as the weather is: at the Hollow's dusk the "waiting for dusk" Sight below was open and the check failed (CI, 2026-12-05 23:30 UTC)
q("UPDATE expeditions SET status = 'done' WHERE user_id = ?", [$uid]);
q("UPDATE routes SET kind = 'road', steps = 5 WHERE id = 240");
$r240 = q_one('SELECT * FROM routes WHERE id = 240');
q("UPDATE users SET location_id = ?, level = 30, energy = 90, coins = 500, ev_quickwalk = 0, game_day = 10, game_minute = 720, stat_grit = 1, stat_nimble = 1, stat_sense = 1 WHERE id = ?", [$r240['a_id'], $uid]);
q('DELETE FROM trail_sight_uses WHERE user_id = ?', [$uid]); q('DELETE FROM trail_pickups WHERE user_id = ?', [$uid]);
[$sok] = start_expedition($row(), 240); $exp = active_expedition($uid);
ok('the walk starts', $sok && $exp);
$sc = trail_scene($exp);
$lm = array_values(array_filter($sc['map']['art']['objs'], fn($o) => $o[2] === 'lm-grassland-the-clover-patch'));
$spot = null; foreach ([[-1, 0], [1, 0], [0, -1], [0, 1], [0, 0]] as [$dx, $dy]) if (in_array(tm_tile($sc['map'], $lm[0][0] + $dx, $lm[0][1] + $dy), ['.', ',', 'S'], true)) { $spot = [$lm[0][0] + $dx, $lm[0][1] + $dy]; break; }
$start = [(int)$sc['x'], (int)$sc['y']];
trail_sights_ensure_tables();
$put = function (array $chg) use ($base) {
    $r = $chg + $base; q('DELETE FROM trail_sight_rows WHERE slug = ?', [$base['slug']]);
    db_insert('trail_sight_rows', ['slug' => $base['slug'], 'verb' => $r['verb'], 'icon' => $r['icon'], 'energy' => $r['energy'], 'cd' => $r['cd'], 'uses' => $r['uses'], 'cond' => $r['when'], 'chk' => $r['check'], 'rewards' => $r['rewards'], 'win' => $r['win'], 'lose' => $r['lose'], 'tool' => $r['tool'], 'fail_en' => $r['fail_en'], 'active' => 1]);
    q('DELETE FROM trail_sight_uses'); $GLOBALS['gv_sights_reload'] = true; trail_sights_all();
};
$place = function (array $xy) use (&$exp, $uid) { $s = trail_scene($exp); $s['x'] = $xy[0]; $s['y'] = $xy[1]; trail_save($s); $exp = active_expedition($uid); };
$place($spot);
$use = function (array $opt = []) use (&$exp, $row, $base, $uid) { [$a, $m] = trail_sight_do($row(), $exp, $base['slug'], $opt); save_exp($exp); $exp = active_expedition($uid); return [$a, $m]; };
$lastLog = function () use (&$exp) { $l = (array)json_decode((string)$exp['log'], true); return (string)end($l); };
$card = function () use (&$exp, $row, $base) { $s = trail_scene($exp); $mk = array_values(array_filter(trail_sights_marks($row(), $s), fn($m) => $m['slug'] === $base['slug'])); return sights_v2_cards_html($row(), $s, $mk, $exp); };
$std = ['when' => '-', 'energy' => 1, 'uses' => 1, 'cd' => 55, 'tool' => '-', 'fail_en' => 0, 'verb' => 'Pick'];

echo "== off: the old Sights, unchanged\n";
$v2(false);
$put(['check' => 'sense:40', 'rewards' => 'c=20', 'fail_en' => 2, 'win' => 'WINLINE', 'lose' => 'LOSELINE'] + $std);
q('UPDATE users SET energy = 50, coins = 500 WHERE id = ?', [$uid]);
[$a] = $use();
ok('off: a missed check pays nothing and the slip costs 2 energy', $a && (int)$row()['coins'] === 500 && (int)$row()['energy'] === 47 && str_contains($lastLog(), 'LOSELINE'), 'coins ' . $row()['coins'] . ' energy ' . $row()['energy'] . ' ' . $lastLog());
$s = trail_scene($exp); $html = trail_sights_cards_html($row(), $s, trail_sights_marks($row(), $s), $exp);
ok('off: the old card (no v2 card, the old cost line)', !str_contains($html, 'sgv2') && str_contains($html, 'sgdo'), substr(strip_tags($html), 0, 200));
ok('off: no picture taps on the map', !str_contains(trail_view_html($row(), $exp, trail_scene($exp), false, false), 'name="gosg"'));
$put(['check' => '-', 'tool' => 'bucket:3', 'rewards' => 'c=20'] + $std);
ok('off: sights_v2_on() is false', sights_v2_on() === false);
ok('off: the toast is never left out', !sights_v2_quiet_toast('9:4:123', true) && !sights_v2_quiet_toast('9:4:123', false));
ok('off: a tool Sight without the tool is refused', !$use()[0]);

echo "== on: the card (all rows)\n";
$v2(true);
$words = SIGHTS_V2_GIVE_WORDS; $badG = [];
foreach ($all as $slug => $r) { $g = sights_v2_gives($r); if (!$g || count($g) > 3 || array_diff($g, $words)) $badG[] = $slug . ':' . implode('/', $g); }
ok('all ' . count($all) . ' rows: 1 to 3 Gives words, all from the list of seven', count($all) >= 219 && !$badG, implode(' ', array_slice($badG, 0, 8)));
$s = trail_scene($exp); $mk0 = trail_sights_marks($row(), $s)[0] ?? null; $badC = [];
$locX = q_one('SELECT * FROM locations WHERE id = ?', [(int)$exp['from_id']]) ?: [];
foreach ($all as $slug => $r) {
    $h = sights_v2_card_html($row(), $s, ['x' => $mk0['x'], 'y' => $mk0['y'], 'slug' => $slug, 'row' => $r, 'left' => 1, 'why' => ''], $locX, true, $exp);
    $info = substr_count($h, 'class="sgv2l'); $txt = strip_tags($h);
    if ($info < 2 || $info > 4 || !str_contains($h, 'Gives:') || preg_match('/again soon|\d+ min\b|step \d+ of \d+|Grows back/', $txt) || substr_count($h, '<form') > 2) $badC[] = $slug . " ($info)";
}
ok('every row: a card of 2 to 4 info lines with a Gives line, no timetable words ("again soon", "10 min", "step 4 of 7")', !$badC, implode(' ', array_slice($badC, 0, 8)));
$put(['check' => '-', 'rewards' => 'xp=2,c=7,item=white-clover-seed:1@30', 'win' => 'WINLINE', 'lose' => 'LOSELINE'] + $std);
q('DELETE FROM trail_sight_first WHERE user_id = ?', [$uid]);
$h = $card();
ok('the card: name, one line, Gives in plain words, one button with verb and noun', str_contains($h, '<h4>') && str_contains($h, 'Gives:</b> seeds, Petals, know-how') && substr_count($h, '<button') === 1 && (bool)preg_match('/Pick the [a-z]/', strip_tags($h)), strip_tags($h));
ok('first visit: the Almanac line', str_contains($h, 'First visit: a new page for Wren'), strip_tags($h));
$place($start); $h = $card(); $place($spot);
ok('not beside it: the same one button walks there (gosg), no "Walk there" second button', str_contains($h, 'name="gosg" value="' . $base['slug'] . '"') && substr_count($h, '<button') === 1, strip_tags($h));
$put(['when' => 'dp=dusk', 'check' => '-', 'rewards' => 'c=7'] + $std);
$h = $card(); ok('a Sight waiting for its time: one plain line, no button', str_contains($h, 'Comes out at dusk.') && !str_contains($h, '<button'), strip_tags($h));
t('the foot button: verb and noun beside a ready Sight', function () use (&$exp, $row, $put, $std) { $put(['check' => '-', 'rewards' => 'c=7'] + $std); $s = trail_scene($exp); $f = sights_v2_foot_html($row(), $s, trail_sights_marks($row(), $s)); return str_contains($f, 'data-pop="hubpop-tsights"') && str_contains($f, 'Pick the ') && str_contains($f, 'sgs=') ? true : $f; });
t('the map: the picture tiles carry the Sight (gosg) and say its name', function () use (&$exp, $row, $base) { $h = trail_view_html($row(), $exp, trail_scene($exp), false, false); return str_contains($h, 'name="gosg" value="' . $base['slug'] . '"') && str_contains($h, ': go and look') ? true : 'no gosg'; });
t('sights_v2_walk_target: none when beside it; a standable tile when far', function () use (&$exp, $lm, $start) { $s = trail_scene($exp); $s2 = $s; $s2['x'] = $start[0]; $s2['y'] = $start[1]; $tg = sights_v2_walk_target($s2, $lm[0][0], $lm[0][1]); return sights_v2_walk_target($s, $lm[0][0], $lm[0][1]) === null && $tg && max(abs($tg[0] - $lm[0][0]), abs($tg[1] - $lm[0][1])) <= 1 ? true : json_encode($tg); });
t('a tap on the picture from afar: the gnome walks there (trail_go)', function () use (&$exp, $row, $base, $place, $start, $lm, $uid) {
    $place($start); [$a, $m] = sights_v2_go($row(), $exp, $base['slug']); save_exp($exp); $exp = active_expedition($uid); $s = trail_scene($exp);
    $near = max(abs((int)$s['x'] - $lm[0][0]), abs((int)$s['y'] - $lm[0][1])) <= 1;
    return $a && ($near || !empty($exp['encounter'])) ? true : json_encode([$a, $m, $s['x'], $s['y']]);
});
if (!empty($exp['encounter'])) { $exp['encounter'] = null; save_exp($exp); $exp = active_expedition($uid); }
$place($spot);

echo "== on: no fail\n";
$put(['check' => '-', 'rewards' => 'c=20,xp=10', 'win' => 'WINLINE', 'lose' => 'LOSELINE'] + $std);
q('UPDATE users SET energy = 50, coins = 500 WHERE id = ?', [$uid]);
[$a] = $use(); $full = (int)$row()['coins'] - 500;
ok('no check: full pay, energy = the cost', $a && $full > 0 && (int)$row()['energy'] === 49 && str_contains($lastLog(), 'WINLINE'), "full $full");
$put(['check' => 'sense:40', 'rewards' => 'c=20,xp=10', 'fail_en' => 2, 'win' => 'WINLINE', 'lose' => 'LOSELINE // LOSELINE'] + $std);
$_SESSION['sight_v2_res'] = null; q('UPDATE users SET energy = 50, coins = 500 WHERE id = ?', [$uid]);
[$a] = $use(); $half = (int)$row()['coins'] - 500;
ok('a miss never blocks, pays half (not 0) and costs only the energy cost (no slip)', $a && $half > 0 && abs($half * 2 - $full) <= 1 && (int)$row()['energy'] === 49, "half $half full $full energy " . $row()['energy']);
ok('... the miss says the old lose line', str_contains($lastLog(), 'LOSELINE'), $lastLog());
$res = $_SESSION['sight_v2_res'] ?? [];
ok('... the result: not lucky, half a share; resting 6 sleeps (cooldown 55)', str_contains((string)($res['lucky'] ?? ''), 'half a share') && ($res['rest'] ?? '') === 'Resting now. Back in 6 sleeps.', json_encode($res));
$rh = sights_v2_result_html();
ok('the result card: story, chips, lucky line, resting line, one Lovely button', str_contains($rh, 'LOSELINE') && str_contains($rh, 'sgchip') && substr_count($rh, 'sgchip') <= 4 && str_contains($rh, 'Back in 6 sleeps.') && substr_count($rh, '>Lovely<') === 1 && str_contains($rh, 'sginline'), strip_tags($rh));
ok('... shown once', sights_v2_result_html() === '');
ok('the toast of the same log line is left out (with the card, and on a later page); another line still toasts', sights_v2_quiet_toast('9:4:123', true) && sights_v2_quiet_toast('9:4:123', false) && !sights_v2_quiet_toast('9:5:77', false));
$h = $card(); ok('a resting Sight says "Resting. Back in 6 sleeps." and has no button', str_contains($h, 'Resting. Back in 6 sleeps.') && !str_contains($h, '<button') && !str_contains($h, 'again soon'), strip_tags($h));
t('two sleeps later it says 4 sleeps', function () use ($uid, $card) { q('UPDATE trail_sight_uses SET got_tick = got_tick - 2880 WHERE user_id = ?', [$uid]); $h = $card(); return str_contains($h, 'Back in 4 sleeps.') ? true : strip_tags($h); });
for ($try = 0; $try < 8; $try++) {   // 2.8.101: an easy check (sense:1) still misses now and then (stop_check's roll); a pass is what this checks, so try again on a miss
    $put(['check' => 'sense:1', 'rewards' => 'c=20,xp=10', 'win' => 'WINLINE', 'lose' => 'LOSELINE'] + $std);
    $_SESSION['sight_v2_res'] = null; q('UPDATE users SET energy = 50, coins = 500 WHERE id = ?', [$uid]);
    [$a] = $use(); if (str_contains((string)($_SESSION['sight_v2_res']['lucky'] ?? ''), 'Lucky')) break;
}
ok('a pass: full pay and the lucky line', $a && (int)$row()['coins'] - 500 === $full && str_contains((string)($_SESSION['sight_v2_res']['lucky'] ?? ''), 'Lucky'), 'coins ' . ((int)$row()['coins'] - 500) . ' ' . json_encode($_SESSION['sight_v2_res'] ?? null, JSON_UNESCAPED_UNICODE));
$_SESSION['sight_v2_res'] = null;
$put(['check' => 'pick:3:Left;Middle;Right', 'uses' => 9, 'rewards' => 'c=20,xp=10', 'win' => 'WINLINE', 'lose' => 'LOSELINE'] + $std);
$h = $card(); ok('a pick: still three buttons', substr_count($h, 'name="pick"') === 3, strip_tags($h));
$s = trail_scene($exp); $right = trail_sight_pick_right($row(), $s, trail_sights_all()[$base['slug']]); $wrong = ($right + 1) % 3;
q('UPDATE users SET coins = 500 WHERE id = ?', [$uid]); [$a] = $use(['pick' => $wrong]);
ok('every pick pays: the other one at half', $a && (int)$row()['coins'] - 500 === $half, 'got ' . ((int)$row()['coins'] - 500));
$s = trail_scene($exp); $right = trail_sight_pick_right($row(), $s, trail_sights_all()[$base['slug']]);
q('UPDATE users SET coins = 500 WHERE id = ?', [$uid]); [$a] = $use(['pick' => $right]);
ok('the right one is the lucky one: full', $a && (int)$row()['coins'] - 500 === $full, 'got ' . ((int)$row()['coins'] - 500));
$_SESSION['sight_v2_res'] = null;
q("DELETE FROM user_items WHERE user_id = ? AND item_id IN (SELECT id FROM items WHERE effects LIKE '%\"tool\":\"bucket\"%')", [$uid]); $tc = &tool_tier_cache(); $tc = [];
$put(['check' => '-', 'tool' => 'bucket:1', 'uses' => 9, 'rewards' => 'c=20,xp=10'] + $std);
q('UPDATE users SET coins = 500 WHERE id = ?', [$uid]); [$a, $m] = $use();
ok('a tool never locks: without it, half pay and the tip line', $a && (int)$row()['coins'] - 500 === $half && ($_SESSION['sight_v2_res']['hint'] ?? '') === 'A tide bucket would get more here.', json_encode([$a, $m, (int)$row()['coins'] - 500, $_SESSION['sight_v2_res']['hint'] ?? null]));
t('sights_v2_half_tok: things at half the chance, Petals and XP left to the scale', fn() => sights_v2_half_tok('item=x:2') === 'item=x:2@50' && sights_v2_half_tok('item=x:1@30') === 'item=x:1@15' && sights_v2_half_tok('item=x:1@5', false) === 'item=x:1@2' && sights_v2_half_tok('item=x:1@5', true) === 'item=x:1@3' && sights_v2_half_tok('item=x:1@1', false) === '' && sights_v2_half_tok('c=7') === 'c=7' && sights_v2_half_tok('en=1') === '' && sights_v2_half_tok('en=4') === 'en=2' && sights_v2_half_tok('fp=1') === 'fp=1');
t('no cap of Sights per walk while v2 is on (cap 1, three uses)', function () use ($put, $std, $use) { set_setting('sights_walk_cap', '1'); setting('__reload__'); $put(['check' => '-', 'uses' => 9, 'rewards' => 'xp=1'] + $std); $r = [$use()[0], $use()[0], $use()[0]]; set_setting('sights_walk_cap', '6'); setting('__reload__'); return $r === [true, true, true] ? true : json_encode($r); });
t('a use never lowers energy by more than its cost (a missed check with fail_en 3)', function () use ($put, $std, $use, $row, $uid) { $put(['check' => 'sense:40', 'fail_en' => 3, 'energy' => 1, 'uses' => 9, 'rewards' => 'xp=1', 'lose' => 'L'] + $std); q('UPDATE users SET energy = 30 WHERE id = ?', [$uid]); $use(); return (int)$row()['energy'] === 29 ? true : 'energy ' . $row()['energy']; });

// ---------------------------------------------------------------- 2.8.101: slices 4 to 8 and 10 (slice 9, the one-move puzzle, is not built)
$rid240 = (int)q_val('SELECT l.region_id FROM routes r JOIN locations l ON l.id = r.a_id WHERE r.id = 240');
$fresh = function () use ($uid) { foreach (['trail_sight_first', 'trail_sight_tally', 'trail_sight_uses'] as $tb) q("DELETE FROM $tb WHERE user_id = ?", [$uid]); try { q('DELETE FROM trail_sight_seen WHERE user_id = ?', [$uid]); } catch (Throwable $e) {} $_SESSION['sight_v2_res'] = null; };
$v2(true);

echo "== slice 4: stamps and the area count\n";
t('stamps: a tally with a goal reads "Wishes 3 of 10" and names its prize', function () use ($uid) {
    $r = ['rewards' => 'xp=3:1,tally=wishes,page=hundred-wishes?tn=wishes:10'] + trail_sights_all()['236-dandelions'];
    trail_sight_tally_set($uid, 'wishes', 3);
    $s = sights_v2_stamp($uid, $r);
    return $s && $s['label'] === 'Wishes' && $s['have'] === 3 && $s['goal'] === 10 && sights_v2_stamp_line($s) === 'Stamps: Wishes 3 of 10' && str_starts_with($s['prize'], 'At 10: ') ? true : json_encode($s);
});
t('a stamp past its goal shows the goal reached', function () use ($uid) { trail_sight_tally_set($uid, 'wishes', 12); $s = sights_v2_stamp($uid, ['rewards' => 'tally=wishes,page=hundred-wishes?tn=wishes:10'] + trail_sights_all()['236-dandelions']); return $s && sights_v2_stamp_line($s) === 'Stamps: Wishes 10 of 10' ? true : json_encode($s); });
t('no tally = no stamp', fn() => sights_v2_stamp($uid, ['rewards' => 'c=4'] + trail_sights_all()['236-dandelions']) === null);
t('the area list: the Maplewold has its 82 Sights; every area has some', function () { $m = sights_v2_area_slugs(1); $bad = []; foreach (q('SELECT id FROM regions')->fetchAll(PDO::FETCH_COLUMN) as $r) if (count(sights_v2_area_slugs((int)$r)) < 10) $bad[] = $r; return count($m) === 82 && isset($m['236-dandelions']) && !$bad ? true : count($m) . ' ' . implode(',', $bad); });
$fresh();
$put(['check' => '-', 'rewards' => 'xp=2,tally=wishes,page=hundred-wishes?tn=wishes:10'] + $std);
$use();
t('a use is seen in its area (trail_sight_seen) and the result card says "Sights of <area> N of M"', function () use ($uid, $rid240, $base) {
    $seen = (int)q_val('SELECT COUNT(*) FROM trail_sight_seen WHERE user_id = ? AND region_id = ? AND slug = ?', [$uid, $rid240, $base['slug']]);
    [$have, $tot] = sights_v2_area_count($uid, $rid240);
    $res = $_SESSION['sight_v2_res'] ?? []; $h = sights_v2_result_html();
    return $seen === 1 && $have === 1 && $tot > 10 && str_contains($h, 'Sights of ') && str_contains($h, '1 of ' . $tot) ? true : json_encode([$seen, $have, $tot, strip_tags($h)]);
});
t('... the tally line reads as a stamp ("Wishes 1 of 10"), not "🪨 wishes 1"', function () use ($lastLog) { $l = $lastLog(); return str_contains($l, 'Wishes 1 of 10') && !str_contains($l, '🪨 wishes 1') ? true : $l; });
t('a second use does not add a second seen row (insert only, once per area)', function () use ($uid, $rid240, $base, $use, $put, $std) { $put(['check' => '-', 'uses' => 9, 'rewards' => 'xp=2'] + $std); $use(); return (int)q_val('SELECT COUNT(*) FROM trail_sight_seen WHERE user_id = ? AND slug = ?', [$uid, $base['slug']]) === 1 ? true : 'more rows'; });
t('the card: a Sight already seen shows its stamp line instead of the page line', function () use ($uid, $put, $std, $card) { $put(['check' => '-', 'uses' => 9, 'rewards' => 'xp=2,tally=wishes,page=hundred-wishes?tn=wishes:10'] + $std); trail_sight_tally_set($uid, 'wishes', 3); $h = $card(); $n = substr_count($h, 'class="sgv2l'); return str_contains($h, 'Stamps: Wishes 3 of 10') && $n <= 4 ? true : strip_tags($h); });
t('backfill: an old gnome\'s first visits count at once (Maplewold from trail_sight_first, the rest from trail_sight_uses)', function () use ($uid, $rid240, $fresh) {
    $fresh();
    db_insert('trail_sight_first', ['user_id' => $uid, 'slug' => '236-dandelions']);
    db_insert('trail_sight_uses', ['user_id' => $uid, 'route_id' => 240, 'sec' => 0, 'slug' => 'grassland-the-clover-patch', 'n' => 1, 'got_at' => time(), 'got_tick' => null]);
    sights_v2_seen_reset();
    return sights_v2_area_count($uid, 1)[0] === 1 && sights_v2_area_count($uid, $rid240)[0] === 1 ? true : json_encode([sights_v2_area_count($uid, 1), sights_v2_area_count($uid, $rid240)]);
});
t('the Almanac chapter head: "Sights of the Maplewold 1 of 82"', function () use ($row) { $h = sights_v2_almanac_head_html($row()); return str_contains($h, 'Sights of the Maplewold') && str_contains($h, '1 of 82') ? true : strip_tags($h); });
t('book.php shows that head on the Sights chapter', fn() => str_contains((string)file_get_contents($GLOBALS['argv'][1] . '/book.php'), 'sights_v2_almanac_head_html(') ? true : 'not called');
$v2(false); $fresh();
t('off: a use writes no seen row (the tables as before)', function () use ($uid, $use, $put, $std) { $put(['check' => '-', 'rewards' => 'xp=2'] + $std); $use(); return (int)q_val('SELECT COUNT(*) FROM trail_sight_seen WHERE user_id = ?', [$uid]) === 0 ? true : 'seen rows'; });
$v2(true);

echo "== slice 5: errands\n";
$sq = array_values(trail_sight_quests())[0];
q('DELETE FROM user_sight_quests WHERE user_id = ?', [$uid]);
db_insert('user_sight_quests', ['user_id' => $uid, 'quest' => $sq['slug'], 'beats' => '', 'started_at' => now(), 'done_at' => null]);
t('on: no "Sight quests" box of its own on the Journey tab', fn() => trail_sight_quests_box($row()) === '' ? true : 'box shown');
t('on: the line is in the one errand list, tagged "on the Trail", with the next step', function () use ($row, $sq) { $h = sights_v2_errands_html($row()); return str_contains($h, e($sq['title'])) && str_contains($h, 'on the Trail') ? true : strip_tags($h); });
t('the Requests tab passes the gnome to the errand list', fn() => str_contains((string)file_get_contents($GLOBALS['argv'][1] . '/includes/quests_view.php'), 'tasks_errands_box($errands, $u)') ? true : 'not wired');
$v2(false);
t('off: the Sight quests box as before', fn() => str_contains(trail_sight_quests_box($row()), 'Sight quests') ? true : 'no box');
$v2(true);
t('Journey v2 step kind sight: a slug (used ever), area:N, kind:crossing:N; earlier uses count', function () use ($row, $uid) {
    require_once $GLOBALS['argv'][1] . '/includes/journey_v2.php';
    q('DELETE FROM trail_sight_first WHERE user_id = ?', [$uid]);
    $ch = ['region_id' => 1, 'id' => 0];
    $a = journey_v2_eval($row(), $ch, null, 'sight', '236-dandelions', 1, 0, true);
    db_insert('trail_sight_first', ['user_id' => $uid, 'slug' => '236-dandelions']); db_insert('trail_sight_first', ['user_id' => $uid, 'slug' => 'grassland-the-plank-footbridge']);
    try { db_insert('trail_sight_seen', ['user_id' => $uid, 'region_id' => 1, 'slug' => '236-dandelions']); } catch (Throwable $e) {}
    $b = journey_v2_eval($row(), $ch, null, 'sight', '236-dandelions', 1, 0, true);
    $c = journey_v2_eval($row(), $ch, null, 'sight', 'area', 3, 0, true);
    $d = journey_v2_eval($row(), $ch, null, 'sight', 'kind:crossing', 2, 0, true);
    $how = journey_v2_how(['kind' => 'sight']);
    return $a === [0, 1] && $b === [1, 1] && $c === [1, 3] && $d === [1, 2] && $how[0] !== '' ? true : json_encode([$a, $b, $c, $d, $how]);
});
t('Standing, Folk errands: a finished Sight errand counts as one errand of its area, at most 2 of the 5', function () use ($uid) {
    q('DELETE FROM user_sight_quests WHERE user_id = ?', [$uid]);
    $n = 0; foreach (trail_sight_quests() as $q) if (sights_v2_quest_region($q) === 1 && $n < 3) { db_insert('user_sight_quests', ['user_id' => $uid, 'quest' => $q['slug'], 'beats' => '', 'started_at' => now(), 'done_at' => now()]); $n++; }
    $e = sights_v2_standing_errands($uid, 1);
    return $n >= 3 && $e === 2 ? true : "quests $n errands $e";
});
t('seals.php adds them to the errands row', fn() => str_contains((string)file_get_contents($GLOBALS['argv'][1] . '/includes/seals.php'), 'sights_v2_standing_errands(') ? true : 'not wired');
q('DELETE FROM user_sight_quests WHERE user_id = ?', [$uid]);

echo "== slice 6: the bar feed\n";
t('the bar of a Sight: crossings Repairs, food and seeds Larder, the rest Cheer; data/trail_sight_bars.txt wins', function () {
    $all = trail_sights_all(); $bad = [];
    foreach ($all as $s => $r) if (!in_array(sights_v2_bar($r), ['repairs', 'larder', 'cheer'], true)) $bad[] = $s;
    return !$bad && sights_v2_bar($all['grassland-the-plank-footbridge']) === 'repairs' && sights_v2_bar(['slug' => 'x', 'rewards' => 'crop=1', 'verb' => 'Sniff']) === 'larder' && sights_v2_bar(['slug' => 'x', 'rewards' => 'xp=1', 'verb' => 'Sniff']) === 'cheer' ? true : implode(' ', array_slice($bad, 0, 5));
});
t('the nearer stop: the first half of the sections = where the walk started, the rest = where it goes', function () use (&$exp) { $s = trail_scene($exp); $a = sights_v2_bar_stop($exp, $s); $s['st']['sec'] = (int)($s['st']['S'] ?? 3) - 1; $b = sights_v2_bar_stop($exp, $s); return $a === (int)$exp['from_id'] && $b === (int)$exp['to_id'] ? true : json_encode([$a, $b]); });
set_setting('stop_marks_open', '1'); setting('__reload__');
t('with Lasting marks on: +3 to the bar of a visited stop, +1 on a miss; the "Also:" line names it', function () use ($uid, $row) {
    require_once $GLOBALS['argv'][1] . '/includes/stops.php';
    $loc = q_one("SELECT * FROM locations WHERE kind = 'village' ORDER BY id LIMIT 1");
    q("DELETE FROM stop_prog WHERE user_id = ? AND location_id = ? AND k LIKE 'meter:%'", [$uid, (int)$loc['id']]);
    unlock_entries($uid, 'village:' . $loc['slug']);   // the gnome has been there (place_known)
    $b0 = mark_bar_get($uid, (int)$loc['id'], 'cheer');
    $l1 = sights_v2_bar_feed($row(), $loc, 'cheer', false); $b1 = mark_bar_get($uid, (int)$loc['id'], 'cheer');
    $l2 = sights_v2_bar_feed($row(), $loc, 'cheer', true); $b2 = mark_bar_get($uid, (int)$loc['id'], 'cheer');
    return $b1 - $b0 === 3 && $b2 - $b1 === 1 && $l1 === $loc['name'] . ' Cheer +3' && $l2 === $loc['name'] . ' Cheer +1' ? true : json_encode([$b0, $b1, $b2, $l1, $l2]);
});
t('a stop the gnome has not visited gets nothing', function () use ($uid, $row) { $loc = q_one("SELECT * FROM locations WHERE kind = 'village' AND id NOT IN (SELECT village_id FROM plots WHERE user_id = ?) AND slug NOT IN (SELECT substr(e.unlock_key, 9) FROM user_encyclopedia ue JOIN encyclopedia_entries e ON e.id = ue.entry_id WHERE ue.user_id = ? AND e.unlock_key LIKE 'village:%') ORDER BY id DESC LIMIT 1", [$uid, $uid]); return $loc && sights_v2_bar_feed($row(), $loc, 'cheer', false) === '' ? true : 'fed'; });
set_setting('stop_marks_open', '0'); setting('__reload__');
t('with Lasting marks off: no bar is fed', function () use ($row) { $loc = q_one("SELECT * FROM locations WHERE kind = 'village' ORDER BY id LIMIT 1"); return sights_v2_bar_feed($row(), $loc, 'cheer', false) === '' ? true : 'fed'; });

echo "== slice 7: Standing pages, Lasting marks\n";
t('Standing pages: the area\'s Sight pages join the pages row with v2 on, never lower than without them', function () use ($uid, $v2) {
    require_once $GLOBALS['argv'][1] . '/includes/seals.php';
    trail_sights_ensure_almanac();
    $keys = array_map(fn($s) => 'sight:' . $s, array_keys(sights_v2_area_slugs(1)));
    q("DELETE FROM user_encyclopedia WHERE user_id = ? AND entry_id IN (SELECT id FROM encyclopedia_entries WHERE unlock_key LIKE 'sight:%')", [$uid]);
    $on0 = region_standing_live($uid, 1)['pages']; $v2(false); $off0 = region_standing_live($uid, 1)['pages']; $v2(true);
    if ($on0 != $off0) return "with no Sight pages the row moved: on $on0 off $off0 (the sim: the row never drops below the old count)";
    foreach ($keys as $k) unlock_entries($uid, $k);
    $on = region_standing_live($uid, 1)['pages'];
    $v2(false); $off = region_standing_live($uid, 1)['pages']; $v2(true);
    return $on > $off ? true : "on $on off $off";
});
t('Lasting marks on Sights: gather-extra and stop-check perks of the road (mark_pct with route / from / to)', function () use ($uid, &$exp) {
    set_setting('stop_marks_open', '1'); setting('__reload__');
    require_once $GLOBALS['argv'][1] . '/includes/stops.php';
    $cat = mark_catalogue(); $pk = null; foreach ($cat as $k => $p) if ($p['family'] === 'F16' && $p['class'] === 'W' && !$p['scope']) { $pk = $k; break; }
    $loc = q_one("SELECT * FROM locations WHERE kind = 'village' ORDER BY id LIMIT 1");
    q('DELETE FROM stop_marks WHERE user_id = ?', [$uid]);
    db_insert('stop_marks', ['user_id' => $uid, 'location_id' => (int)$loc['id'], 'bar' => 'cheer', 'perk_key' => $pk, 'filled_on' => gclock_my_date(), 'latched_at' => now(), 'kept' => 0]);
    mark_held($uid, true);
    $s = trail_scene($exp); [$chk, $gat] = sights_v2_marks($uid, $exp, $s);
    q('DELETE FROM stop_marks WHERE user_id = ?', [$uid]); mark_held($uid, true);
    set_setting('stop_marks_open', '0'); setting('__reload__');
    [$chk0] = sights_v2_marks($uid, $exp, $s);
    return $pk && $chk > 0 && $chk0 === 0 && sights_v2_mark_ctx($exp, $s)['route'] === ['240'] ? true : json_encode([$pk, $chk, $gat, $chk0, sights_v2_mark_ctx($exp, $s)]);
});

echo "== slice 8: the garden Sight\n";
t('one garden Sight in each of the five regions, each a Sight of that area, each flower with a seed', function () {
    $g = sights_v2_garden_rows(); $bad = [];
    foreach ($g as $code => [$slug, $fl]) { $rid = (int)q_val('SELECT id FROM regions WHERE code = ?', [$code]); if (!$rid || !isset(sights_v2_area_slugs($rid)[$slug]) || !(int)q_val('SELECT seed_item_id FROM plants WHERE slug = ?', [$fl])) $bad[] = "$code:$slug:$fl"; }
    return count($g) === 5 && !$bad && ($g['NA'][0] ?? '') === '236-wildflowers' ? true : count($g) . ' ' . implode(' ', $bad);
});
t('the first visit in its area gives 1 seed of the native flower (give_item), once', function () use ($uid, $fresh, $put, $std, $use, $rid240, $base) {
    $code = (string)q_val('SELECT code FROM regions WHERE id = ?', [$rid240]);
    $fl = (string)q_val("SELECT p.slug FROM plant_regions pr JOIN plants p ON p.id = pr.plant_id WHERE pr.region_id = ? AND pr.tier = 'flower' ORDER BY p.id LIMIT 1", [$rid240]);
    $GLOBALS['gv_sight_garden_rows'] = [$code => [$base['slug'], $fl]];
    $sid = (int)q_val('SELECT seed_item_id FROM plants WHERE slug = ?', [$fl]); q('DELETE FROM user_items WHERE user_id = ? AND item_id = ?', [$uid, $sid]);
    $fresh(); $put(['check' => '-', 'uses' => 9, 'rewards' => 'xp=1'] + $std);
    $use(); $q1 = (int)q_val('SELECT qty FROM user_items WHERE user_id = ? AND item_id = ?', [$uid, $sid]); $res = json_encode($_SESSION['sight_v2_res']['lines'] ?? [], JSON_UNESCAPED_UNICODE);
    $use(); $q2 = (int)q_val('SELECT qty FROM user_items WHERE user_id = ? AND item_id = ?', [$uid, $sid]);
    unset($GLOBALS['gv_sight_garden_rows']);
    return $q1 === 1 && $q2 === 1 && str_contains($res, '🌱 1 × ') ? true : json_encode([$q1, $q2, $res]);
});

echo "== villagers turn up less often under v2 (decision)\n";
t('fewer villagers at the Sights with v2 on than off (the same day, all Sights)', function () use ($v2, $uid, &$exp, $row) {
    $s = trail_scene($exp); $loc = q_one('SELECT * FROM locations WHERE id = ?', [(int)$exp['from_id']]) ?: []; $now = trail_sight_now($loc + ['landscape' => 'grassland'], $s, $row());
    $cnt = function () use ($now, $uid) { $n = 0; foreach (array_keys(trail_sight_folk()) as $sl) $n += count(trail_sight_folk_here((string)$sl, $now, $uid)); return $n; };
    $on = $cnt(); $v2(false); $off = $cnt(); $v2(true);
    return SIGHTS_V2_FOLK_PCT < 100 && $on < $off ? true : "on $on off $off";
});

echo "== slice 10: wording, news, the map leaf\n";
t('the map: a resting Sight has a grey leaf with the sleeps left (no gold !)', function () use (&$exp, $row, $fresh, $put, $std, $use) {
    $fresh(); $put(['check' => '-', 'uses' => 1, 'cd' => 55, 'rewards' => 'xp=1'] + $std); $use(); $_SESSION['sight_v2_res'] = null;
    $h = trail_view_html($row(), $exp, trail_scene($exp), false, false);
    return str_contains($h, 'tmleaf') && (bool)preg_match('/tmleaf.*?>6</s', $h) ? true : 'no leaf';
});
t('... off: the faded spyglass as before, no leaf', function () use (&$exp, $row, $v2) { $v2(false); $h = trail_view_html($row(), $exp, trail_scene($exp), false, false); $v2(true); return !str_contains($h, 'tmleaf') ? true : 'leaf with v2 off'; });
t('road events are "road moments" in the Road Journal (v2 on); off as before', function () use ($v2) {
    require_once $GLOBALS['argv'][1] . '/includes/road_life.php';
    $src = (string)file_get_contents($GLOBALS['argv'][1] . '/includes/road_life.php');
    return str_contains($src, 'Sketch the road moments you meet') && str_contains($src, 'Sketch the sights you meet on the roads') ? true : 'wording missing';
});
t('the news post for 2.8.101 tells players about Sights (post_update_news)', fn() => (bool)preg_match("/'2\\.8\\.101' => \\['[^']*Sights/u", (string)file_get_contents($GLOBALS['argv'][1] . '/includes/update_news.php')) ? true : 'no post');

$fresh();
$v2(false);
q('DELETE FROM trail_sight_rows WHERE slug = ?', [$base['slug']]);
echo $fails ? "$fails FAILED\n" : "ok\n";
exit($fails ? 1 : 0);
