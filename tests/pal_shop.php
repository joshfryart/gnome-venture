<?php
// 3.0.06: pal shop shifts: a pal minds the NPC shop of a stop you have started mending and earns Petals (includes/pal_jobs.php, pj_shop_*).
// php tests/pal_shop.php GAME_DIR   (an installed game, player "sprout"; tests/ci_suites.sh installs it with walk.sh first)
$_SERVER['SCRIPT_NAME'] = '/adventure.php';
require $argv[1] . '/includes/bootstrap.php';
require_once $argv[1] . '/includes/pal_jobs.php';
require_once $argv[1] . '/includes/stop_marks.php';
$fails = 0;
function ok(string $what, bool $cond, string $extra = ''): void { global $fails; echo ($cond ? '  ok   ' : '  FAIL ') . $what . ($cond ? '' : "  $extra") . "\n"; if (!$cond) $fails++; }
function cfg(array $kv): void { foreach ($kv as $k => $v) set_setting($k, (string)$v); setting('__reload__'); }
function urow(int $id): array { return q('SELECT * FROM users WHERE id = ?', [$id])->fetch(); }
cfg(['puzzles_open' => 1, 'jigsaw_open' => 1, 'ppal_open' => 1, 'pj_open' => 1, 'pj_min_level' => 10, 'pj_max_away' => 5, 'pj_stations_per_day' => 4, 'pj_shop_per_day' => 2,
    'pj_shop_base' => '', 'pj_shop_mend' => '', 'pj_shop_level_pct' => '', 'pj_shop_xp_hour' => '', 'stop_marks_open' => 1, 'game_clock_on' => 0]);
require_once $argv[1] . '/includes/jigsaw.php'; jigsaw_ensure(); ppal_ensure();
$uid = (int)q_val("SELECT id FROM users WHERE username = 'sprout'");
q('UPDATE users SET level = 10 WHERE id = ?', [$uid]);
$u = urow($uid);
$MAP = (int)q_val("SELECT id FROM puzzle_pics WHERE slug = 'jig-maplewold'");
q('INSERT INTO ppal_releases (user_id, pic_id, released_at, src) VALUES (?, ?, ?, ?)', [$uid, $MAP, now(), 'free']);
$keys = array_map(fn($p) => $p['key'], ppal_roster(ppal_pic($MAP)));
foreach ([0, 1, 2, 3] as $i) ppal_claim($u, $keys[$i], $MAP);
[$p0, $p1, $p2, $p3] = array_map(fn($p) => $p['uid'], array_values(pj_pals($uid)));
q('UPDATE ppal_found SET active = 0 WHERE user_id = ?', [$uid]);
q('DELETE FROM ppal_jobs WHERE user_id = ?', [$uid]);

// two stops with a shop: every non-hub location with an open shop that is a stop place
$cands = [];
foreach (q("SELECT l.* FROM locations l WHERE l.region <> ? AND l.kind <> 'hub' AND EXISTS (SELECT 1 FROM shops s WHERE s.location_id = l.id AND s.open = 1) ORDER BY l.id", [HUB_REGION])->fetchAll() as $l) if (stop_is_place($l)) $cands[] = (int)$l['id'];
ok('there are stops with an NPC shop to test with', count($cands) >= 2, (string)count($cands));
[$A, $B] = $cands;
foreach ($cands as $c) foreach (array_keys(MARK_BARS) as $bar) q("DELETE FROM stop_prog WHERE user_id = ? AND location_id = ? AND k = ?", [$uid, $c, 'meter:' . $bar]);

echo "== gate\n";
ok('an unmended stop is not offered', !isset(pj_shop_stops($uid)[$A]));
[$ok, $msg] = pj_shop_send($u, $p0, $A, 8);
ok('an unmended stop is refused', !$ok && (int)q_val("SELECT COUNT(*) FROM ppal_jobs WHERE user_id = ?", [$uid]) === 0, $msg);
ok('a wrong length is refused', !pj_shop_send($u, $p0, $A, 5)[0]);
stop_prog_set($uid, $A, 'meter:cheer', 1, ['d' => gclock_my_date(), 'mk' => 1]);
ok('one bar above 0 opens the stop', isset(pj_shop_stops($uid)[$A]) && pj_shop_stops($uid)[$A]['sum'] === 1);
ok('Mossbottom (hub) shops are never offered', !array_filter(pj_shop_stops($uid), fn($s) => (int)q_val('SELECT COUNT(*) FROM locations WHERE id = ? AND (region = ? OR kind = ?)', [$s['lid'], HUB_REGION, 'hub'])));

echo "== pay scales with mending and level\n";
$lo = pj_shop_pay(1, 1, 8); $mid = pj_shop_pay(100, 1, 8); $hi = pj_shop_pay(300, 1, 8);
ok('more mending pays more', $lo < $mid && $mid < $hi, "$lo $mid $hi");
ok('a higher pal level pays more', pj_shop_pay(100, 10, 8) > pj_shop_pay(100, 1, 8));
ok('longer shifts pay more', pj_shop_pay(100, 1, 1) < pj_shop_pay(100, 1, 3) && pj_shop_pay(100, 1, 3) < pj_shop_pay(100, 1, 8));
ok('an 8 h shift pays 60 to 150 across the range', $lo >= 40 && pj_shop_pay(30, 1, 8) >= 55 && pj_shop_pay(300, 10, 8) <= 155, "$lo " . pj_shop_pay(30, 1, 8) . ' ' . pj_shop_pay(300, 10, 8));
cfg(['pj_shop_base' => 10]); ok('the base is a setting', pj_shop_pay(0, 1, 8) === 80); cfg(['pj_shop_base' => '']);

echo "== send\n";
stop_prog_set($uid, $A, 'meter:repairs', 50, ['d' => gclock_my_date(), 'mk' => 1]);
$sumA = pj_shop_stops($uid)[$A]['sum'];
ok('the stop sum adds the bars', $sumA === 51, (string)$sumA);
$want = pj_shop_pay($sumA, (int)pj_pal($uid, $p0)['c'], 8);
[$ok, $msg] = pj_shop_send($u, $p0, $A, 8);
ok('the shift starts', $ok, $msg);
$job = q_one("SELECT * FROM ppal_jobs WHERE user_id = ? AND tool = 'shop'", [$uid]);
$r = json_decode((string)$job['result'], true);
ok('it is a station job with the pay fixed', $job['kind'] === 'station' && $job['target'] === 'shop:' . $A && (int)$r['coins'] === $want && $want > 0, json_encode($r));
ok('the text names the shop and the town', str_contains($msg, (string)$r['obj']) && str_contains($msg, (string)$r['town']), $msg);
ok('the pal is out', pj_pal($uid, $p0)['status'] === 'station');
[$ok2, $msg2] = pj_shop_send($u, $p1, $A, 3);
ok('one pal per stop', !$ok2 && str_contains($msg2, 'already working'), $msg2);
ok('the busy stop shows as busy', pj_shop_stops($uid)[$A]['busy'] === true);

echo "== caps\n";
stop_prog_set($uid, $B, 'meter:larder', 40, ['d' => gclock_my_date(), 'mk' => 1]);
[$okb, $msgb] = pj_shop_send($u, $p1, $B, 1);
ok('a second stop works at the same time', $okb, $msgb);
[$okc, $msgc] = pj_shop_send($u, $p2, $B, 1);
ok('the third shop shift of the day is refused (own cap 2)', !$okc, $msgc);
cfg(['pj_shop_per_day' => 5, 'pj_stations_per_day' => 2]);
[$okd, $msgd] = pj_shop_send($u, $p2, $B, 1);
ok('shop shifts count toward the station cap', !$okd && str_contains($msgd, 'enough shifts'), $msgd);
cfg(['pj_shop_per_day' => 2, 'pj_stations_per_day' => 4]);

echo "== recall and collect\n";
$jobB = (int)q_val("SELECT id FROM ppal_jobs WHERE user_id = ? AND target = ?", [$uid, 'shop:' . $B]);
[$rc0] = pj_recall($u, $jobB);
ok('a recall in the first minutes is refused', !$rc0);
q('UPDATE ppal_jobs SET started_at = ?, ends_at = ? WHERE id = ?', [gmdate('Y-m-d H:i:s', time() - 1800), gmdate('Y-m-d H:i:s', time() + 1800), $jobB]);
$payB = (int)json_decode((string)q_val('SELECT result FROM ppal_jobs WHERE id = ?', [$jobB]), true)['coins'];
[$rc] = pj_recall($u, $jobB);
ok('a recall halfway works', $rc);
$c0 = (int)q_val('SELECT coins FROM users WHERE id = ?', [$uid]); $xp0 = (int)q_val('SELECT c_xp FROM ppal_found WHERE user_id = ? AND pal_uid = ?', [$uid, $p1]);
[$cok] = pj_collect(urow($uid), $jobB);
$got = (int)q_val('SELECT coins FROM users WHERE id = ?', [$uid]) - $c0;
ok('a recalled shift pays a quarter of a full one (half done, half kept)', $cok && $got >= (int)floor($payB * 0.24) && $got <= (int)ceil($payB * 0.27) && $got > 0, "$got of $payB");
ok('the recalled pal is home and the stop is free', pj_pal($uid, $p1)['status'] === 'home' && !pj_shop_stops($uid)[$B]['busy']);
$xpGot = (int)q_val('SELECT c_xp FROM ppal_found WHERE user_id = ? AND pal_uid = ?', [$uid, $p1]) - $xp0;
ok('a pal earns Crafting XP for a shift', $xpGot > 0, (string)$xpGot);
$c1 = (int)q_val('SELECT coins FROM users WHERE id = ?', [$uid]);
ok('collecting twice pays once', !pj_collect(urow($uid), $jobB)[0] && (int)q_val('SELECT coins FROM users WHERE id = ?', [$uid]) === $c1);

q('UPDATE ppal_jobs SET ends_at = ? WHERE user_id = ? AND target = ?', [gmdate('Y-m-d H:i:s', time() - 5), $uid, 'shop:' . $A]);
pj_settle($uid);
$jobA = (int)q_val("SELECT id FROM ppal_jobs WHERE user_id = ? AND target = ?", [$uid, 'shop:' . $A]);
ok('a finished shift is ready', q_val('SELECT state FROM ppal_jobs WHERE id = ?', [$jobA]) === 'ready');
$c2 = (int)q_val('SELECT coins FROM users WHERE id = ?', [$uid]);
[$cokA, $lines] = pj_collect(urow($uid), $jobA);
ok('a full shift pays the whole sum, once', $cokA && (int)q_val('SELECT coins FROM users WHERE id = ?', [$uid]) - $c2 === $want, (string)((int)q_val('SELECT coins FROM users WHERE id = ?', [$uid]) - $c2));
ok('collect says what the pal earned', (bool)array_filter($lines, fn($l) => str_contains((string)$l, 'Crafting XP')));
ok('the pal is home after a collect', pj_pal($uid, $p0)['status'] === 'home');
echo $fails ? "$fails FAILED\n" : "ok\n"; exit($fails ? 1 : 0);
