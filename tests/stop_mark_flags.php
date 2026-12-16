<?php
// Lasting marks, info flags that put something real on a page (claude/perk-plans/s6a-flags-shops-stop-today.md, includes/stop_mark_flags.php):
// 22 A5 flags (shops 4, stop page 9, Today page 9) each show their thing with the perk held, nothing without it, nothing with lasting marks off.
// Run by stop_mark_flags.sh on a walk.sh install: php tests/stop_mark_flags.php GAME BASE
$_SERVER['SCRIPT_NAME'] = '/index.php';
define('GV_TEST_NO_CALENDAR', 1);
require $argv[1] . '/includes/bootstrap.php';
require_once APP_ROOT . '/includes/stops.php';
require_once APP_ROOT . '/includes/world.php';
require_once APP_ROOT . '/includes/stop_mark_flags.php';
require_once APP_ROOT . '/includes/stop_living.php';
require_once APP_ROOT . '/includes/local.php';
require_once APP_ROOT . '/includes/hollow_clock.php';
$BASE = $argv[2];
$fails = 0;
function ok(string $what, bool $cond, string $extra = ''): void { global $fails; echo ($cond ? 'ok   ' : 'FAIL ') . $what . ($cond ? '' : "  ($extra)") . "\n"; if (!$cond) $fails++; }
function setg(string $k, string $v): void { set_setting($k, $v); setting('__reload__'); mkf_cache_reset(); }
setg('repair_items_on', '0');   // 2.9.90 core pin (plan-rebuild-final.md 10): no repair crates, so this suite keeps testing the bars as before
$uid = (int)q_val("SELECT id FROM users WHERE username = 'sprout'");
ok('player sprout exists', $uid > 0);
$u = fn() => q_one('SELECT * FROM users WHERE id = ?', [$uid]);
$cat = mark_catalogue();
$fake = 900000;
$latch = function (string $key) use ($uid, $cat, &$fake): void {
    $p = $cat[$key] ?? null;
    if (!$p) { ok("catalogue has $key", false); return; }
    db_insert('stop_marks', ['user_id' => $uid, 'location_id' => $p['loc_id'] ?: ++$fake, 'bar' => $p['bar'], 'perk_key' => $key, 'filled_on' => gclock_my_date(), 'latched_at' => now(), 'kept' => 0]);
    mark_held($uid, true);
    mkf_cache_reset();
};
$reset = function () use ($uid): void {
    foreach (['stop_marks', 'stop_mark_use', 'player_perks', 'stop_log', 'mark_last_buy'] as $t) { try { q("DELETE FROM $t WHERE user_id = ?", [$uid]); } catch (Throwable $e) { /* table made later */ } }
    q('DELETE FROM stop_friend WHERE user_id = ?', [$uid]);
    mark_held($uid, true);
    mkf_cache_reset();
};
$KEYS = ['knows_every_alley', 'no_bargain_without_tea', 'stallholders_wink', 'steel_pans_on_the_quay', 'a_story_from_the_spider', 'measured_twice', 'news_from_three_roads', 'reads_the_leaves',
    'rehung_echo_bell', 'seen_through_clear_glass', 'sees_itself_in_obsidian', 'the_hollow_tells_you_twice', 'the_parrot_repeats_it', 'an_opinion_on_every_fish', 'brass_on_the_bandstand',
    'conch_telegraph', 'lantern_set_on_the_river', 'reads_the_tide_table', 'smells_rain_coming', 'smudge_pot', 'town_criers_second_wind', 'wave_watchers_almanac'];
$GLOBALS['CURRENT_USER'] = $u();
$jar = tempnam(sys_get_temp_dir(), 'mkf');
$get = function (string $path, array $post = null) use ($BASE, $jar): string {
    $c = curl_init($BASE . '/' . $path);
    curl_setopt_array($c, [CURLOPT_RETURNTRANSFER => true, CURLOPT_COOKIEJAR => $jar, CURLOPT_COOKIEFILE => $jar, CURLOPT_FOLLOWLOCATION => true]);
    if ($post !== null) { curl_setopt($c, CURLOPT_POST, true); curl_setopt($c, CURLOPT_POSTFIELDS, http_build_query($post)); }
    $h = (string)curl_exec($c); unset($c); return $h;
};
$h = $get('login.php');
$get('login.php', ['csrf' => preg_match('/name="csrf" value="([^"]*)"/', $h, $m) ? $m[1] : '', 'username' => 'sprout', 'password' => 'TestPass123!']);
/** the visible text of each <span class="mkf" data-mkf="KEY"> on a page (the emoji become little pictures, so only the words and numbers are left) */
$spanText = function (string $h, string $key): array {
    preg_match_all('~<span class="mkf" data-mkf="' . preg_quote($key, '~') . '"[^>]*>(.*?)</span>(?=</p>|<|\s|$)~s', $h, $m);
    return array_map(fn($x) => trim(html_entity_decode(strip_tags($x))), $m[1]);
};
$moveTo = function (int $locId) use ($uid): void {
    q("DELETE FROM expeditions WHERE user_id = ? AND status = 'active'", [$uid]);
    q('UPDATE users SET location_id = ?, coins = 100000, energy = 50 WHERE id = ?', [$locId, $uid]);
};
$cb = fn(string $code) => (int)q_val("SELECT l.id FROM locations l JOIN regions r ON r.id = l.region_id WHERE r.code = ? AND l.kind = 'market'", [$code]);
$reset();
setg('stop_marks_open', '1');

echo "== 1. every flag of the slice has a registry row and a renderer\n";
$miss = [];
foreach (array_merge($KEYS, ['known_at_the_stalls']) as $k) {
    $row = MARK_FLAG_FX[$k] ?? null;
    if (!$row || ($cat[$k]['class'] ?? '') !== 'F' || ($row[0] !== 'own' && !function_exists($row[1]))) $miss[] = $k;
}
ok('23 keys: a catalogue flag, a slot and a renderer function each', !$miss && count(MARK_FLAG_FX) === 23, json_encode($miss));
ok('stop_mark_flag is an exact key: a family name unlocks nothing', (function () use ($latch, $uid, $reset) { $reset(); $latch('measured_twice'); return stop_mark_flag($uid, 'measured_twice') && !stop_mark_flag($uid, 'A5') && !stop_mark_flag($uid, 'info') && !stop_mark_flag($uid, 'smudge_pot'); })());

echo "== 2. lasting marks off: nothing, on any page\n";
$reset(); foreach ($KEYS as $k) $latch($k);
setg('stop_marks_open', '0');
$allEmpty = true;
foreach (['shop_item', 'stop_check', 'stop_act', 'stop_page', 'stop_board', 'today'] as $slot) {
    $r = mark_flag_fx($uid, $slot, ['u' => $u(), 'fc' => hollow_forecast('NA', 3), 'stat' => 'grit', 'dc' => 12, 'mod' => 0, 'item_id' => 1, 'owned' => 3]);
    if ($r['tag'] || $r['line'] || $r['text']) $allEmpty = false;
}
ok('every slot is empty', $allEmpty);
ok('no stop_mark_flag', !stop_mark_flag($uid, 'measured_twice'));
$shopNa = (int)q_val("SELECT s.id FROM shops s WHERE s.location_id = ? AND s.open = 1 AND s.shop_type = 'seeds' ORDER BY s.id LIMIT 1", [$cb('NA')]);
$moveTo($cb('NA'));
foreach (['shop.php?id=' . $shopNa => 'shop', 'gnome.php?tab=today' => 'Today', 'town.php' => 'town', 'here.php' => 'here'] as $path => $name) {
    $hp = $get($path);
    ok("$name page (marks off): has a body and no data-mkf", strlen($hp) > 800 && !str_contains($hp, 'data-mkf'));
}
setg('stop_marks_open', '1');

echo "== 3. the shop page: Knows Every Alley\n";
$reset();
$items = q('SELECT st.id, st.item_id FROM shop_stock st WHERE st.shop_id = ? ORDER BY st.id', [$shopNa])->fetchAll();
$iid = (int)$items[0]['item_id'];
q('UPDATE shop_stock SET current_stock = 5 WHERE shop_id = ?', [$shopNa]);
q('DELETE FROM user_items WHERE user_id = ? AND item_id = ?', [$uid, $iid]);
give_item($uid, $iid, 3);
$h0 = $get('shop.php?id=' . $shopNa);
ok('without the perk: no flag marks on the shelf', strlen($h0) > 800 && !str_contains($h0, 'data-mkf'));
$latch('knows_every_alley');
$h1 = $get('shop.php?id=' . $shopNa);
ok('with it: the carry count tag and line are on the page', str_contains($h1, 'data-mkf="knows_every_alley"') && $spanText($h1, 'knows_every_alley') !== [] && in_array('3', $spanText($h1, 'knows_every_alley'), true) && str_contains($h1, 'You carry 3.'));
ok('only the shop slot of that perk (no other flag on the page)', preg_match_all('/data-mkf="([a-z_]+)"/', $h1, $mm) && array_unique($mm[1]) === ['knows_every_alley']);
ok('an item the gnome has none of shows 0', in_array('0', $spanText($h1, 'knows_every_alley'), true));

echo "== 4. usual price numbers\n";
ok('132 in 100-140 = +10%', mkf_usual_pct(132, 100, 140, 0) === 10);
ok('114 = -5%', mkf_usual_pct(114, 100, 140, 0) === -5);
ok('121 = 1% (reads as the usual price)', mkf_usual_pct(121, 100, 140, 0) === 1);
ok('no range = null', mkf_usual_pct(5, 0, 0, 0) === null);
ok('markup 10 moves the usual price: 132 = 0%', mkf_usual_pct(132, 100, 140, 10) === 0);

echo "== 5. Steel Pans on the Quay: the Isles only\n";
$reset(); $latch('steel_pans_on_the_quay');
$shopCb = (int)q_val("SELECT s.id FROM shops s JOIN locations l ON l.id = s.location_id JOIN regions r ON r.id = l.region_id WHERE r.code = 'CB' AND s.open = 1 AND s.shop_type = 'seeds' ORDER BY s.id LIMIT 1");
q('UPDATE shop_stock SET current_stock = 5 WHERE shop_id IN (?, ?)', [$shopCb, $shopNa]);
$hcb = $get('shop.php?id=' . $shopCb);
$hna = $get('shop.php?id=' . $shopNa);
ok('an Isles shop: a steel_pans tag with usual / over / under', (bool)array_filter($spanText($hcb, 'steel_pans_on_the_quay'), fn($t) => preg_match('/^(usual price|[+−]\d+% (over|under) usual)$/u', $t) === 1), json_encode($spanText($hcb, 'steel_pans_on_the_quay')));
ok('a Maplewold shop: none', !str_contains($hna, 'data-mkf="steel_pans_on_the_quay"'));
$st = q_one('SELECT * FROM shop_stock WHERE shop_id = ? ORDER BY id LIMIT 1', [$shopCb]);
$shopRow = q_one('SELECT * FROM shops WHERE id = ?', [$shopCb]);
$r = mark_flag_fx($uid, 'shop_item', ['u' => $u(), 'shop' => $shopRow, 'stock' => ['current_stock' => 0] + $st, 'item_id' => (int)$st['item_id']]);
ok('a back-room-only row (nothing on the shelf): skipped', !$r['tag']);

echo "== 6. No Bargain Without Tea: the last price paid\n";
$reset(); $latch('no_bargain_without_tea');
$tag = fn() => implode(' ', mark_flag_fx($uid, 'shop_item', ['u' => $u(), 'item_id' => $iid, 'owned' => 0])['tag']);
ok('no buy yet: nothing', $tag() === '');
mark_last_buy_note($uid, $iid, 36, 3);
ok('36 for 3: "last 12 each"', str_contains($tag(), 'last 12 each'), $tag());
mark_last_buy_note($uid, $iid, 50, 5);
ok('a second buy replaces it: "last 10 each"', str_contains($tag(), 'last 10 each') && !str_contains($tag(), '12'), $tag());
ok('the sheet line says total, quantity, each', str_contains(implode('', mark_flag_fx($uid, 'shop_item', ['u' => $u(), 'item_id' => $iid, 'owned' => 0])['line']), 'Last time you paid 50 for 5 (10 each)'));
setg('stop_marks_open', '0');
q('DELETE FROM mark_last_buy WHERE user_id = ?', [$uid]);
mark_last_buy_note($uid, $iid, 40, 4);
ok('marks off: the note writes no row', (int)q_val('SELECT COUNT(*) FROM mark_last_buy WHERE user_id = ?', [$uid]) === 0);
setg('stop_marks_open', '1');
$moveTo($cb('NA'));
$stk = q_one('SELECT * FROM shop_stock WHERE shop_id = ? AND current_stock >= 2 ORDER BY id LIMIT 1', [$shopNa]);
$bought = buy_from_shop($u(), (int)$stk['id'], 2);
ok('a real shop buy leaves the note (' . $bought[1] . ')', !$bought[0] || (int)q_val('SELECT qty FROM mark_last_buy WHERE user_id = ? AND item_id = ?', [$uid, (int)$stk['item_id']]) === 2);
$reset(); setg('stop_marks_open', '0');
buy_from_shop($u(), (int)$stk['id'], 1);
ok('marks off: a real buy writes nothing', (int)q_val('SELECT COUNT(*) FROM mark_last_buy WHERE user_id = ?', [$uid]) === 0);
setg('stop_marks_open', '1');

echo "== 7. Stallholder's Wink: a small olive on goods native to the region\n";
$reset(); $latch('stallholders_wink');
$ca = (int)q_val("SELECT id FROM regions WHERE code = 'CA'");
$na = (int)q_val("SELECT id FROM regions WHERE code = 'NA'");
$caSeed = (int)q_val('SELECT p.seed_item_id FROM plant_regions pr JOIN plants p ON p.id = pr.plant_id WHERE pr.region_id = ? AND p.seed_item_id NOT IN (SELECT p2.seed_item_id FROM plant_regions pr2 JOIN plants p2 ON p2.id = pr2.plant_id WHERE pr2.region_id = ?) ORDER BY p.id LIMIT 1', [$ca, $na]);
$naSeed = (int)q_val('SELECT p.seed_item_id FROM plant_regions pr JOIN plants p ON p.id = pr.plant_id WHERE pr.region_id = ? AND p.seed_item_id NOT IN (SELECT p2.seed_item_id FROM plant_regions pr2 JOIN plants p2 ON p2.id = pr2.plant_id WHERE pr2.region_id = ?) ORDER BY p.id LIMIT 1', [$na, $ca]);
ok('a CA-only seed and a NA-only seed exist', $caSeed > 0 && $naSeed > 0);
$olive = fn(int $item, string $region) => mark_flag_fx($uid, 'shop_item', ['u' => $u(), 'item_id' => $item, 'region' => $region]);
ok('at a CA village: the CA seed has the olive, the NA-only seed has not', $olive($caSeed, 'CA')['tag'] !== [] && $olive($naSeed, 'CA')['tag'] === []);
ok('the olive has a text for readers and the region name', str_contains($olive($caSeed, 'CA')['tag'][0], 'aria-label="Native here"') && str_contains(implode('', $olive($caSeed, 'CA')['line']), 'Native to '));
$hubLoc = (int)q_val("SELECT id FROM locations WHERE kind = 'hub'");
$moveTo($hubLoc);
ok('at the hub (no region): none', mkf_here_region($u()) === '' && $olive($caSeed, mkf_here_region($u()))['tag'] === []);
$moveTo((int)q_val("SELECT l.id FROM locations l JOIN regions r ON r.id = l.region_id WHERE r.code = 'CA' AND l.kind = 'village' ORDER BY l.id LIMIT 1"));
ok('standing in a CA village: region CA', mkf_here_region($u()) === 'CA');

echo "== 8. stop checks: the number to roll and the bonus\n";
$reset(); $latch('measured_twice'); $latch('rehung_echo_bell');
$m = eff_mod($u(), 'grit');
$chk = fn(int $dc) => mark_flag_fx($uid, 'stop_check', ['u' => $u(), 'stat' => 'grit', 'dc' => $dc, 'mod' => $m])['text'];
$t12 = $chk(12);
$need = 12 - $m;
ok('dc 12: the number to roll (needs ' . $need . '+, or any roll)', (bool)array_filter($t12, fn($t) => $need <= 1 ? $t === 'any roll does it' : $t === 'needs ' . $need . '+ on the die'), json_encode($t12));
ok('dc 30: out of reach (modifier ' . $m . ')', (bool)array_filter($chk(30), fn($t) => str_contains($t, 'out of reach')) || $m >= 10);
ok('dc 0: no roll number', !array_filter(mark_flag_fx($uid, 'stop_check', ['u' => $u(), 'stat' => 'grit', 'dc' => 0, 'mod' => $m])['text'], fn($t) => str_contains($t, 'die') || str_contains($t, 'roll') || str_contains($t, 'reach')));
ok('the bonus with its sign', (bool)array_filter($t12, fn($t) => $t === 'your Grit ' . ($m < 0 ? '−' . abs($m) : '+' . $m)), json_encode($t12));
// stop jobs: a village has a fixed menu (one signature act), so not every village offers a check. The first village from the 21st on whose menu has one.
$chkAct = null; $village = 0; $vloc = null;
foreach (q("SELECT * FROM locations WHERE kind = 'village' ORDER BY id LIMIT 200 OFFSET 20")->fetchAll() as $cand) {
    $pool = stop_pool($cand, null, $uid);
    foreach ($pool['offer'] as $a) if ($a['kind'] === 'check' && preg_match('/:\s*[1-9]\d*\s*:/', (string)$a['spec'])) { $chkAct = $a; break; }
    if ($chkAct) { $vloc = $cand; $village = (int)$cand['id']; break; }
}
ok('a village offers a check (' . ($vloc['slug'] ?? '-') . ': ' . ($chkAct['slug'] ?? '-') . ')', $chkAct !== null);
ok('...and it is a job place, so this is the fixed menu of stop jobs', $vloc !== null && stop_job_place($vloc));
$moveTo($village);
$hv = $get('town.php');
ok('the page: a check shows "on the die" (or any roll) and "your <Stat>"', preg_match('/(needs \d+\+ on the die|any roll does it|out of reach)/', $hv) === 1 && preg_match('/your (Grit|Nimble|Hardiness|Lore|Charm|Luck|Wits|Heart)[a-z]* [+−]\d+/i', $hv) === 1, substr(strip_tags($hv), 0, 200));
$reset();
$hv0 = $get('town.php');
ok('without the perks: neither', !str_contains($hv0, 'on the die') && !preg_match('/your (Grit|Nimble) [+−]\d/', $hv0));

echo "== 9. a dot on acts never done, a web on lore not heard\n";
$reset(); $latch('seen_through_clear_glass'); $latch('a_story_from_the_spider');
$lore = null;
foreach (stop_acts() as $a) if ($a['kind'] === 'lore') { $lore = $a; break; }
$other = null;
foreach (stop_acts() as $a) if ($a['kind'] !== 'lore' && $a['kind'] !== 'buy') { $other = $a; break; }
$fxA = fn(array $a) => mark_flag_fx($uid, 'stop_act', ['u' => $u(), 'loc' => $vloc, 'a' => $a]);
$both = implode('', $fxA($lore)['tag']);
ok('a lore act never done: the dot and the web', str_contains($both, 'mkf-dot') && str_contains($both, 'Never done') && (str_contains($both, '🕸️ not heard yet') || (bool)preg_match('~ico-spider-web\.png[^>]*> not heard yet~', $both)), $both);   // 2.9.90: the drawn web icon once ico/ico-spider-web.png is there, else the emoji
ok('a non-lore act never done: the dot only', ($t = implode('', $fxA($other)['tag'])) !== '' && str_contains($t, 'mkf-dot') && !str_contains($t, '🕸️') && !str_contains($t, 'ico-spider-web'), $t);
db_insert('stop_log', ['user_id' => $uid, 'location_id' => $village, 'visit_key' => 'k1', 'day' => '2000-01-01', 'act' => $lore['slug'], 'kind' => 'lore', 'note' => '', 'at' => now()]);
mkf_cache_reset();
ok('after one go at the lore act (anywhere): neither', $fxA($lore)['tag'] === []);
ok('the other act is still new', $fxA($other)['tag'] !== []);

echo "== 10. points preview = what the act awards; the best act for the lowest bar\n";
$reset(); $latch('sees_itself_in_obsidian'); $latch('reads_the_leaves');
setg('stop_jobs_on', '0');   // stop jobs: tales and gossip are off the village menu and no act feeds Repairs there, so this block keeps its cover of the old pool with the switch off; 10b below is the job place
// a village that offers a plain act (a tale or gossip: no dice, no cost) so the real award can be compared with the preview
$pvLoc = null;
foreach (q("SELECT * FROM locations WHERE kind = 'village' ORDER BY id")->fetchAll() as $cand) {
    $pp = stop_pool($cand, null, $uid);
    if (array_filter($pp['offer'], fn($a) => in_array($a['kind'], ['gossip', 'lore'], true) && (int)$a['energy'] <= 1)) { $pvLoc = $cand; $pool = $pp; break; }
}
ok('a village with a tale or gossip to try', $pvLoc !== null);
$vloc = $pvLoc; $village = (int)$pvLoc['id'];
$moveTo($village);
setg('stop_marks_open', '1');
$cands = array_values(array_filter($pool['offer'], fn($a) => in_array($a['kind'], ['gossip', 'lore'], true) && (int)$a['energy'] <= 1));
ok('a plain act to try (' . ($cands[0]['slug'] ?? '-') . ')', (bool)$cands);
$a0 = $cands[0];
$prev = mkf_points_of($uid, $vloc, $a0);
$lowBar = null; $lowV = 101;
foreach (array_keys(MARK_BARS) as $b) if (mark_bar_get($uid, $village, $b) < $lowV) { $lowV = mark_bar_get($uid, $village, $b); $lowBar = $b; }
$want = mark_points($uid, $vloc, $a0, '', false);
ok('the preview is mark_points of the act (assuming it goes well): ' . json_encode($prev), $prev == $want && array_sum($prev) > 0);
$tagO = implode('', mark_flag_fx($uid, 'stop_act', ['u' => $u(), 'loc' => $vloc, 'a' => $a0, 'offer' => $pool['offer']])['tag']);
foreach ($prev as $bar => $n) ok("the tag names +$n " . STOP_METERS[$bar][1], str_contains($tagO, '+' . $n . ' ') && str_contains($tagO, STOP_METERS[$bar][1]), $tagO);
$before = [];
foreach (array_keys(MARK_BARS) as $b) $before[$b] = mark_bar_get($uid, $village, $b);
[$done, $msg] = stop_do($u(), $vloc, (string)$a0['slug'], []);
ok('the act goes through (' . $msg . ')', $done);
foreach (array_keys(MARK_BARS) as $b) $after[$b] = mark_bar_get($uid, $village, $b);
$gain = [];
foreach (array_keys(MARK_BARS) as $b) if ($after[$b] - $before[$b] !== 0) $gain[$b] = $after[$b] - $before[$b];
ok('the bars rose by exactly the preview', $gain == $prev, json_encode([$gain, $prev]));
$reset(); $latch('reads_the_leaves'); $latch('sees_itself_in_obsidian');
mkf_cache_reset();
$best = mkf_best_slug($uid, $vloc, $pool['offer']);
$maxN = 0; $maxSlug = '';
foreach ($pool['offer'] as $a) { if (in_array($a['kind'], ['buy', 'snack'], true)) continue; $n = mark_points($uid, $vloc, $a, '', false)[$best[1] ?: 'repairs'] ?? 0; if ($n > $maxN) { $maxN = $n; $maxSlug = (string)$a['slug']; } }
ok('reads the leaves: the lowest bar is repairs (the first of a tie) and the best act is the one with the most points (' . $maxSlug . ')', $best[1] === 'repairs' && $best[0] === $maxSlug, json_encode($best));
$tagged = array_values(array_filter($pool['offer'], fn($a) => implode('', mark_flag_fx($uid, 'stop_act', ['u' => $u(), 'loc' => $vloc, 'a' => $a, 'offer' => $pool['offer']])['tag']) !== '' && str_contains(implode('', mark_flag_fx($uid, 'stop_act', ['u' => $u(), 'loc' => $vloc, 'a' => $a, 'offer' => $pool['offer']])['tag']), 'best for')));
ok('exactly one act is marked "best for Repairs"', count($tagged) === 1 && $tagged[0]['slug'] === $maxSlug);
q('DELETE FROM stop_marks WHERE user_id = ? AND bar <> ?', [$uid, 'cheer']);
foreach (['repairs', 'larder'] as $b) db_insert('stop_marks', ['user_id' => $uid, 'location_id' => $village, 'bar' => $b, 'perk_key' => '', 'filled_on' => gclock_my_date(), 'latched_at' => now(), 'kept' => 0]);
mark_held($uid, true); mark_latched($uid, $village, true); mkf_cache_reset();
ok('latched bars are left out: the preview names no latched bar', !array_intersect_key(mkf_points_of($uid, $vloc, $a0), ['repairs' => 1, 'larder' => 1]));
$reset();
setg('stop_jobs_on', '1');

echo "== 10b. the same two flags at a job place (stop jobs): no act feeds Repairs, so no preview names it and the best act is for Larder or Cheer\n";
$reset(); $latch('sees_itself_in_obsidian'); $latch('reads_the_leaves');
$jLoc = null; $jSig = null; $jPool = null;
foreach (q("SELECT * FROM locations WHERE kind = 'village' ORDER BY id")->fetchAll() as $cand) {
    if (!stop_job_place($cand) || (int)$cand['id'] === $village) continue;
    // 3.0.05 stop jobs v2: the signature act is no longer on offer at a job place (Do here is the three jobs), so the flags are tried on the act row itself, as the preview of a menu of one act
    $sg = stop_acts()[stop_menu()[(string)$cand['slug']]['sig']] ?? null;
    if ($sg) { $jLoc = $cand; $jSig = $sg + ['job_slot' => 'signature']; $jPool = ['offer' => [$jSig]]; break; }
}
ok('a job place with a signature act row (' . ($jLoc['slug'] ?? '-') . ': ' . ($jSig['slug'] ?? '-') . ')', $jLoc !== null);
$jid = (int)$jLoc['id'];
$moveTo($jid);
foreach (array_keys(MARK_BARS) as $b) ok("a fresh job place: $b is 0", mark_bar_get($uid, $jid, $b) === 0);
$jPrev = mkf_points_of($uid, $jLoc, $jSig);
ok('the preview of the signature is mark_points of it: ' . json_encode($jPrev), $jPrev == mark_points($uid, $jLoc, $jSig, '', false) && array_sum($jPrev) > 0);
$noRep = true;
foreach ($jPool['offer'] as $a) if (isset(mkf_points_of($uid, $jLoc, $a)['repairs'])) $noRep = false;
ok('no act on the menu previews Repairs points', $noRep);
mkf_cache_reset();
$jBest = mkf_best_slug($uid, $jLoc, $jPool['offer']);
ok('reads the leaves: all three bars at 0, Repairs is left out (only the repair job moves it) and an act is named for Larder or Cheer', $jBest[0] !== '' && in_array($jBest[1], ['larder', 'cheer'], true), json_encode($jBest));
$jMax = 0; $jMaxSlug = '';
foreach ($jPool['offer'] as $a) { if (in_array($a['kind'], ['buy', 'snack'], true)) continue; $n = mark_points($uid, $jLoc, $a, '', false)[$jBest[1]] ?? 0; if ($n > $jMax) { $jMax = $n; $jMaxSlug = (string)$a['slug']; } }
ok('...the one with the most points for that bar (' . $jMaxSlug . ')', $jBest[0] === $jMaxSlug && $jMax > 0, json_encode($jBest));
$jTagged = array_values(array_filter($jPool['offer'], fn($a) => str_contains(implode('', mark_flag_fx($uid, 'stop_act', ['u' => $u(), 'loc' => $jLoc, 'a' => $a, 'offer' => $jPool['offer']])['tag']), 'best for')));
ok('exactly one act is marked "best for", and not for Repairs', count($jTagged) === 1 && $jTagged[0]['slug'] === $jMaxSlug && !str_contains(implode('', mark_flag_fx($uid, 'stop_act', ['u' => $u(), 'loc' => $jLoc, 'a' => $jTagged[0], 'offer' => $jPool['offer']])['tag']), 'Repairs'));
$moveTo($village);
$reset();

echo "== 11. rest: the energy and health a rest will give\n";
$reset(); $latch('the_hollow_tells_you_twice');
$q = stop_acts()['quiet_hour'];
$maxE = max_energy($u());
q('UPDATE users SET energy = ? WHERE id = ?', [$maxE - 10, $uid]);
hp_store($uid, 1, hp_max($u()), false);
q('UPDATE users SET hp = ? WHERE id = ?', [max(1, intdiv(hp_max($u()), 2)), $uid]);
$rest = implode(' ', mark_flag_fx($uid, 'stop_act', ['u' => $u(), 'loc' => $vloc, 'a' => $q])['tag']);
ok('quiet hour: "+3 ⚡" and a heal', str_contains($rest, '+3 ⚡') && str_contains($rest, '❤️'), $rest);
$pv = hp_heal_preview($u(), 50);
$hpBefore = (int)hp_get($u())[0];
$gained = hp_heal_pct($u(), 50);
ok('hp_heal_preview = hp_heal_pct (' . $pv . ')', $pv === $gained && $pv > 0, "$pv vs $gained");
ok('a non-rest act: nothing from this perk', mark_flag_fx($uid, 'stop_act', ['u' => $u(), 'loc' => $vloc, 'a' => $a0])['tag'] === []);
q('UPDATE users SET energy = ? WHERE id = ?', [$maxE, $uid]);
ok('full on both: "already full"', str_contains(implode(' ', mark_flag_fx($uid, 'stop_act', ['u' => $u(), 'loc' => $vloc, 'a' => $q])['tag']), 'already full'));
q('UPDATE users SET hp = NULL, hp_at = NULL WHERE id = ?', [$uid]);
ok('hp_heal_preview with full health is 0', hp_heal_preview($u(), 50) === 0);

echo "== 12. the parrot repeats it, news from three roads\n";
$reset(); $latch('the_parrot_repeats_it'); $latch('news_from_three_roads');
$folk = [];
foreach (q("SELECT * FROM locations WHERE kind = 'village' ORDER BY id")->fetchAll() as $cand) {   // a village with at least two villagers about at this hour
    if (count($f = stop_folk_of($cand, true)) >= 2) { $vloc = $cand; $folk = $f; break; }
}
$moveTo((int)$vloc['id']);
ok('the village has folk (' . count($folk) . ')', count($folk) >= 2);
$line = fn() => implode('', mark_flag_fx($uid, 'stop_page', ['u' => $u(), 'loc' => $vloc])['line']);
ok('nobody chatted: all names listed', str_contains($line(), 'Not chatted with today') && str_contains($line(), e((string)$folk[0]['name'])) && str_contains($line(), e((string)$folk[1]['name'])));
q('REPLACE INTO stop_friend (user_id, folk_id, points, talks, last_talk, gifts) VALUES (?, ?, 1, 1, ?, 0)', [$uid, (int)$folk[0]['id'], gclock_my_date()]);
mkf_cache_reset();
ok('one chatted: only the others are named', !str_contains($line(), e((string)$folk[0]['name'])) && str_contains($line(), e((string)$folk[1]['name'])), $line());
foreach ($folk as $f) q('REPLACE INTO stop_friend (user_id, folk_id, points, talks, last_talk, gifts) VALUES (?, ?, 1, 1, ?, 0)', [$uid, (int)$f['id'], gclock_my_date()]);
mkf_cache_reset();
ok('all chatted: says so', str_contains($line(), 'chatted with everyone here today'));
$pageH = $get('town.php');
ok('the stop page carries the parrot line (Do tab)', str_contains($pageH, 'data-mkf="the_parrot_repeats_it"'));
$heron = q_one("SELECT * FROM locations WHERE slug = 'v-csa-1-3'");
$board = stop_board_html($u(), $heron);
ok('Heronby board: the news from three roads, with both regions', str_contains($board, 'data-mkf="news_from_three_roads"') && str_contains($board, 'The Dunewhisper') && str_contains($board, 'Birchbramble Steppe'));
ok('another stop board: none', !str_contains(stop_board_html($u(), $vloc), 'news_from_three_roads'));

echo "== 13. the Today page\n";
$reset();
foreach (['an_opinion_on_every_fish', 'brass_on_the_bandstand', 'conch_telegraph', 'lantern_set_on_the_river', 'reads_the_tide_table', 'smells_rain_coming', 'smudge_pot', 'town_criers_second_wind', 'wave_watchers_almanac'] as $k) $latch($k);
$moveTo($cb('NA'));
$tf = fn(string $key) => (function () use ($uid, $u, $key) {
    $fc = hollow_forecast(hollow_user_region($u()), 3);
    $r = MARK_FLAG_FX[$key][1]($uid, mark_held_perk($uid, $key, 'F'), ['u' => $u(), 'fc' => $fc]);
    return strip_tags((string)($r['tag'] ?? ''));
})();
foreach (['storm' => 'rough', 'wind' => 'choppy', 'rain' => 'choppy', 'sun' => 'calm'] as $w => $word) {
    setg('weather_force', $w);
    ok("weather $w: the Isles sea is $word", str_contains($tf('conch_telegraph'), 'Isles sea: ' . $word), $tf('conch_telegraph'));
}
setg('weather_force', '');
$fc = hollow_forecast(hollow_user_region($u()), 3);
ok('an opinion on every fish: the day after tomorrow', str_contains($tf('an_opinion_on_every_fish'), $fc[2]['label']) && str_contains($tf('an_opinion_on_every_fish'), $fc[2]['wlabel']));
ok('the festival line says no festival without a calendar day', str_contains($tf('brass_on_the_bandstand'), 'No Maizehollow festival today'));
$hn = hollow_now(null, null, gclock_me());
ok('lantern: the days left in the season', preg_match('/(\d+) game days? left of/', $tf('lantern_set_on_the_river'), $mm) === 1 && (int)$mm[1] === $hn['season_days_left'] || str_contains($tf('lantern_set_on_the_river'), 'Last day of'), $tf('lantern_set_on_the_river'));
$GLOBALS['gv_cw_time'] = [1, 11.0];
ok('the tide table: next low at 13:48 (game day 20000, 11:00)', str_contains($tf('reads_the_tide_table'), 'Next low tide 13:48'), $tf('reads_the_tide_table'));
ok('the moon: first quarter on that day', str_contains($tf('wave_watchers_almanac'), '🌓 First quarter') || str_contains($tf('wave_watchers_almanac'), moon_phase(20000)['name']), $tf('wave_watchers_almanac'));
$GLOBALS['gv_cw_time'] = [1, 23.9];
ok('after the last low of the day: tomorrow', str_contains($tf('reads_the_tide_table'), 'Next low tide') && str_contains($tf('reads_the_tide_table'), 'tomorrow'), $tf('reads_the_tide_table'));
unset($GLOBALS['gv_cw_time']);
// weather changes: today forced to a weather that is not tomorrow's natural weather
$nat = hollow_weather(hollow_user_region($u()), hollow_date_add(gclock_my_date(), 1));
setg('game_clock_on', '1');
$GLOBALS['CURRENT_USER'] = $u();
$force = $nat === 'frost' ? 'sun' : 'frost';
setg('weather_force', $force);
ok("smells rain: forced $force today, tomorrow is $nat: in 1 game day", str_contains($tf('smells_rain_coming'), 'Weather changes in 1 game day,') , $tf('smells_rain_coming'));
setg('weather_force', 'rain');
$pestRain = $tf('smudge_pot');
ok('rain: the smudge pot names the pests that like rain (' . $pestRain . ')', str_contains($pestRain, 'Pests likelier today:') && str_contains($pestRain, 'Slugs'), $pestRain);
setg('weather_force', 'frost');
ok('frost: no pest warning', $tf('smudge_pot') === '', $tf('smudge_pot'));
setg('weather_force', '');
setg('game_clock_on', '0');
$GLOBALS['CURRENT_USER'] = $u();
$nwe = array_map(fn($l) => $l['name'], mkf_region_stops('NWE'));
$tc = $tf('town_criers_second_wind');
ok('town crier: all ' . count($nwe) . ' Mistmoor stops with nothing done today', count($nwe) >= 12 && count(explode(', ', str_replace('Not yet today: ', '', substr($tc, strpos($tc, 'Not yet')) ))) === count($nwe), $tc);
$wb = (int)q_val("SELECT l.id FROM locations l JOIN regions r ON r.id = l.region_id WHERE r.code = 'NWE' AND l.name = 'Windbottom'");
if ($wb) {
    db_insert('stop_log', ['user_id' => $uid, 'location_id' => $wb, 'visit_key' => 'k9', 'day' => gclock_my_date(), 'act' => 'x', 'kind' => 'check', 'note' => '', 'at' => now()]);
    mkf_cache_reset();
    $tc2 = $tf('town_criers_second_wind');
    ok('after a stop at Windbottom: one fewer, and it is not named', !str_contains($tc2, 'Windbottom') && count(explode(', ', $tc2)) === count($nwe) - 1, $tc2);
} else ok('Windbottom exists in Mistmoor', false);
$hi = $get('gnome.php?tab=today');
ok('the Today page: the flags are on the header line', str_contains($hi, 'mkf-today') && str_contains($hi, 'data-mkf="wave_watchers_almanac"') && str_contains($hi, 'data-mkf="smells_rain_coming"'));
$reset();
$hi0 = $get('gnome.php?tab=today');
ok('the Today page without the perks: none', !str_contains($hi0, 'mkf-today') && !str_contains($hi0, 'data-mkf'));

echo "== 14. a flag that fails never breaks a page\n";
$reset(); $latch('wave_watchers_almanac');
$GLOBALS['gv_cw_time'] = 'broken';
$r = mark_flag_fx($uid, 'today', ['u' => $u(), 'fc' => []]);
ok('a renderer that throws is skipped', $r['tag'] === []);
unset($GLOBALS['gv_cw_time']);

$reset();
setg('stop_marks_open', '0');
setg('weather_force', '');
echo $fails ? "$fails FAILED\n" : "stop_mark_flags: done\n";
exit($fails ? 1 : 0);
