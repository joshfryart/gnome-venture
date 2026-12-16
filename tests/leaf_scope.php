<?php
// 2.9.89 Known at the Stalls on ALL stalls (owner decision): the "New to you" leaf is on exactly the never-owned goods of Market Day (wanted goods and
// the townsfolk stalls), the festival stalls, the Curio Cabinet, a stop's stall (town.php shelf and the here.php Stall front row) and a haven's pantry
// (world.php panel and the here.php Haven shop card); never on owned goods; none without the perk; none with lasting marks off, and then the
// "ever owned" table is not even read (no extra query). The perk's scope is page=shops,stalls and the new pages show its chip in the strip.
// Run by leaf_scope.sh on a walk.sh install: php leaf_scope.php GAME BASE
$_SERVER['SCRIPT_NAME'] = '/index.php';
require $argv[1] . '/includes/bootstrap.php';
require_once APP_ROOT . '/includes/stops.php';
require_once APP_ROOT . '/includes/items_ever.php';
require_once APP_ROOT . '/includes/local.php';
require_once APP_ROOT . '/includes/landmarks.php';
require_once APP_ROOT . '/includes/sinks.php';
require_once APP_ROOT . '/includes/here_view.php';
require_once APP_ROOT . '/includes/town.php';
require_once APP_ROOT . '/includes/festival.php';
require_once APP_ROOT . '/includes/crafting.php';   // item_food_line() for the stall tiles
$finished = false;
register_shutdown_function(function () { if (!$GLOBALS['finished']) echo "FAIL the test stopped early (see game/data/error-log.txt)\n"; });
$BASE = $argv[2];
$fails = 0;
function ok(string $what, bool $cond, string $extra = ''): void { global $fails; echo ($cond ? 'ok   ' : 'FAIL ') . $what . ($cond ? '' : "  ($extra)") . "\n"; if (!$cond) $fails++; }
function setg(string $k, string $v): void { set_setting($k, $v); setting('__reload__'); }
$uid = (int)q_val("SELECT id FROM users WHERE username = 'sprout'");
ok('player sprout exists', $uid > 0);
$cat = mark_catalogue();
$p = $cat['known_at_the_stalls'];
ok('the perk\'s scope is page=shops,stalls', ($p['scope']['page'] ?? []) === ['shops', 'stalls'], json_encode($p['scope']));
ok('its text says every stall', str_contains($p['effect'], 'every stall'), $p['effect']);
foreach (['marketday.php', 'festival.php', 'town.php', 'here.php', 'world.php'] as $s) ok("MARK_FLAG_PAGES: $s shows the stalls page", in_array('stalls', MARK_FLAG_PAGES[$s] ?? [], true));
$latch = function () use ($uid, $p): void {
    q("DELETE FROM stop_marks WHERE user_id = ? AND perk_key = 'known_at_the_stalls'", [$uid]);
    db_insert('stop_marks', ['user_id' => $uid, 'location_id' => $p['loc_id'], 'bar' => $p['bar'], 'perk_key' => 'known_at_the_stalls', 'filled_on' => gclock_my_date(), 'latched_at' => now(), 'kept' => 0]);
    mark_held($uid, true);
};
$unlatch = function () use ($uid): void { q("DELETE FROM stop_marks WHERE user_id = ? AND perk_key = 'known_at_the_stalls'", [$uid]); mark_held($uid, true); };
$user = fn() => q_one('SELECT * FROM users WHERE id = ?', [$uid]);
$GLOBALS['CURRENT_USER'] = $user();
q("DELETE FROM expeditions WHERE user_id = ? AND status = 'active'", [$uid]);
$home = (int)$user()['location_id'];
q('UPDATE users SET coins = 100000, energy = 50, tour_step = 0 WHERE id = ?', [$uid]);
items_ever_table();
$ever = function () use ($uid): array { items_ever_reset(); return items_ever_ids($uid); };
/** forget that the gnome ever owned $iid (so the leaf can show) */
$forget = function (int $iid) use ($uid): void { q('DELETE FROM user_items WHERE user_id = ? AND item_id = ?', [$uid, $iid]); q('DELETE FROM user_items_ever WHERE user_id = ? AND item_id = ?', [$uid, $iid]); items_ever_reset(); };

// --- a logged-in browser (curl)
$jar = tempnam(sys_get_temp_dir(), 'lfs');
$get = function (string $path) use ($BASE, $jar): string {
    $c = curl_init($BASE . '/' . $path);
    curl_setopt_array($c, [CURLOPT_RETURNTRANSFER => true, CURLOPT_COOKIEJAR => $jar, CURLOPT_COOKIEFILE => $jar, CURLOPT_FOLLOWLOCATION => true]);
    $h = (string)curl_exec($c); unset($c); return $h;
};
$h = $get('login.php');
$c = curl_init($BASE . '/login.php');
curl_setopt_array($c, [CURLOPT_RETURNTRANSFER => true, CURLOPT_COOKIEJAR => $jar, CURLOPT_COOKIEFILE => $jar, CURLOPT_FOLLOWLOCATION => true, CURLOPT_POST => true,
    CURLOPT_POSTFIELDS => http_build_query(['csrf' => preg_match('/name="csrf" value="([^"]*)"/', $h, $m) ? $m[1] : '', 'username' => 'sprout', 'password' => 'TestPass123!'])]);
curl_exec($c); unset($c);   // the handle writes the cookie jar when it is freed
/** [data-id => has leaf] for the item tiles in $h (optionally only inside the part after $from and before $to) */
$tiles = function (string $h, string $from = '', string $to = ''): array {
    if ($from !== '') $h = (string)strstr($h, $from) ?: '';
    if ($to !== '' && ($i = strpos($h, $to)) !== false) $h = substr($h, 0, $i);
    $out = [];
    foreach (array_slice(explode('<div class="btile stile itmcell', $h), 1) as $part) {
        if (!preg_match('/data-id="(\d+)"/', $part, $m)) continue;
        $out[(int)$m[1]] = str_contains(substr($part, 0, (int)strpos($part, '<dialog')), 'itm__new');
    }
    return $out;
};
/** every tile: leaf exactly when never owned ($itemOf maps a tile id to its item id) */
$exact = function (string $name, array $t, ?callable $itemOf = null) use ($ever): void {
    $E = $ever();
    $bad = [];
    foreach ($t as $id => $leaf) { $iid = $itemOf ? (int)$itemOf($id) : $id; if ($leaf !== !isset($E[$iid])) $bad[] = "$id:item$iid:" . ($leaf ? 'leaf' : 'none'); }
    ok("$name: a leaf on exactly the never-owned goods (" . count(array_filter($t)) . ' of ' . count($t) . ')', $t && !$bad, implode(' ', $bad) ?: 'no tiles');
};
$noLeaf = fn(string $h) => !str_contains($h, 'New to you') && !str_contains($h, 'ico-new-leaf');
setg('stop_marks_open', '1');

echo "== Market Day: the wanted goods and the townsfolk stalls\n";
setg('market_on', '1');
setg('market_day', (string)mk_weekday(mk_date()));
ok('market day is on today', market_day_on());
$town = town_for($user(), false);
$stalls = market_stalls($town);
$stallItems = [];
foreach ($stalls as $s) foreach ($s['goods'] as $g) $stallItems[(int)$g['item']['id']] = true;
ok("$town has stalls today (" . count($stalls) . ')', count($stalls) > 0);
$sIds = array_keys($stallItems);
$forget($sIds[0]);                                      // one never owned
if (count($sIds) > 1) give_item($uid, $sIds[1], 1);     // one owned
$latch();
$hm = $get('marketday.php');
ok('the page renders with the strip chip Known at the Stalls', str_contains($hm, 'Market day in') && str_contains($hm, 'Known at the Stalls'), substr(strip_tags($hm), 0, 200));
$tw = $tiles($hm, 'class="box marketwanted"', '<h2 class="shopintro">');
$ts = $tiles($hm, 'class="mkstalls"');
if ($tw) $exact('Market Day wanted goods', $tw); else echo "   (nothing wanted this week)\n";
$exact('Market Day stalls', $ts);
ok('a never-owned stall good has its leaf', !empty($ts[$sIds[0]]));
if (count($sIds) > 1) ok('an owned stall good has none', isset($ts[$sIds[1]]) && !$ts[$sIds[1]]);
ok('the sheet of a leafed good says so', str_contains($hm, 'You have never owned one.'));
$unlatch();
$hm0 = $get('marketday.php');
ok('without the perk: no leaf, no chip', $noLeaf($hm0) && !str_contains($hm0, 'Known at the Stalls'));
$strip = fn(string $h) => preg_replace(['~^.*?<main~s', '~</main>.*$~s', '~<span class="itm__new".*?</span></span>~s', '~<p class="help snewleaf">.*?</p>~s', '~<p class="mk-flags help">.*?</p>~s', '~name="_n" value="[^"]*"~', '~nonce="[^"]*"~', '~nonce-[A-Za-z0-9+/=]+~'], '', $h);
ok('without its leaves (and the strip) the perk page is the page without the perk', $strip($hm) === $strip($hm0),
    (function ($a, $b) { $i = strspn($a ^ $b, "\0"); return substr($a, max(0, $i - 40), 120) . ' <> ' . substr($b, max(0, $i - 40), 120); })($strip($hm), $strip($hm0)));

echo "== festival stalls\n";
setg('festivals_on', '1');
$d = gclock_my_date();
setg('fest_opening_day_start', gmdate('Y-m-d', strtotime("$d UTC") - 86400));
setg('fest_opening_day_end', gmdate('Y-m-d', strtotime("$d UTC") + 86400));
festival_ensure_items();
$fIds = [];
foreach (festival_defs()['opening_day']['stalls'] as $s) foreach ($s['sells'] as $g) $fIds[] = item_id_by_slug($g[0]);
$forget($fIds[0]);
give_item($uid, $fIds[1], 1);
$latch();
$hf = $get('festival.php');
$tf = $tiles($hf, '<div class="stalls">');
ok('the festival is on, its stalls show (' . count($tf) . ' goods)', count($tf) >= 3, substr(strip_tags($hf), 0, 200));
$exact('festival stalls', $tf);
ok('a never-owned festival good has its leaf, an owned one none', !empty($tf[$fIds[0]]) && isset($tf[$fIds[1]]) && !$tf[$fIds[1]]);
ok('festival.php shows the chip', str_contains($hf, 'Known at the Stalls'));
$unlatch();
ok('without the perk: no leaf', $noLeaf($get('festival.php')));
setg('fest_opening_day_start', ''); setg('fest_opening_day_end', '');

echo "== the Curio Cabinet (shop.php)\n";
$curio = (int)q_val('SELECT id FROM shops WHERE slug = ?', [CURIO_SHOP]);
$cIds = array_map(fn($r) => (int)$r['item']['id'], curio_stock($uid));
ok("the cabinet has curios (shop $curio)", $curio > 0 && count($cIds) > 1);
$forget($cIds[0]);
give_item($uid, $cIds[1], 1);
$latch();
$hc = $get('shop.php?id=' . $curio);
$tc = $tiles($hc, 'id="curios"', '</section>');
$exact('Curio Cabinet', $tc);
ok('never owned: leaf; owned: none', !empty($tc[$cIds[0]]) && isset($tc[$cIds[1]]) && !$tc[$cIds[1]]);
$unlatch();
ok('without the perk: no leaf', $noLeaf($get('shop.php?id=' . $curio)));

echo "== a stop's stall (town.php shelf, here.php Stall front row)\n";
// 3.0.05 stop jobs v2: a village or haven job place offers no stall any more (its Do here is the three jobs, no services, no adopter tier acts).
// The stalls left at a stop are the buy acts of a stop that is not a job place: a market stop built to tier 2 (adopted by admin here) has its tier 2 stall.
require_once APP_ROOT . '/includes/stop_jobs.php';
$admin = (int)q_val("SELECT id FROM users WHERE username = 'admin'");
$adopted = 0;
$stop = null; $act = null;
foreach (q('SELECT * FROM locations ORDER BY id')->fetchAll() as $l) {
    if (!stop_is_place($l) || stop_job_place($l)) continue;
    if (!q_val('SELECT 1 FROM stop_adoptions WHERE location_id = ?', [(int)$l['id']])) {
        db_insert('stop_adoptions', ['location_id' => (int)$l['id'], 'user_id' => $admin, 'founder_id' => $admin, 'tier' => 2, 'pool' => '{}', 'adopted_at' => now()]);
        $adopted = (int)$l['id'];
    }
    foreach (stop_pool($l, null, $uid)['offer'] as $a) if ((string)$a['kind'] === 'buy') { $stop = $l; $act = $a; break 2; }
    if ($adopted === (int)$l['id']) { q('DELETE FROM stop_adoptions WHERE location_id = ?', [$adopted]); $adopted = 0; }
}
ok('a stop (not a job place) with a buy stall (' . ($stop['slug'] ?? '-') . ': ' . ($act['slug'] ?? '-') . ')', (bool)$act);
$sItem = item_id_by_slug(explode(':', (string)$act['spec'])[0]);
q('UPDATE users SET location_id = ? WHERE id = ?', [(int)$stop['id'], $uid]);
q('DELETE FROM stop_log WHERE user_id = ? AND location_id = ?', [$uid, (int)$stop['id']]);
$GLOBALS['CURRENT_USER'] = $user();
$forget($sItem);
$latch();
$stPage = ($stop['kind'] ?? '') === 'market' ? 'town.php?view=reststop' : 'town.php';   // a market town's own rest stop is its reststop view
$ht = $get($stPage);
$tt = $tiles($ht);
ok("{$stop['name']}: the stall's tile ({$act['name']}) has the leaf", !empty($tt[(int)$act['id']]), json_encode($tt) . ' ' . substr(strip_tags($ht), 0, 200));
ok($stPage . ' shows the chip', str_contains($ht, 'Known at the Stalls'));
$row = here_stall_row_html($user(), $stop, 'here.php', $act, false);
ok('the here.php Stall front row has the leaf after its name', str_contains($row, '</b> <span class="sl-newleaf" role="img" title="New to you"'), substr($row, 0, 200));
give_item($uid, $sItem, 1);
items_ever_reset();
$tt2 = $tiles($get($stPage));
ok('owned once: no leaf on the tile', isset($tt2[(int)$act['id']]) && !$tt2[(int)$act['id']]);
ok('...nor on the row', !str_contains(here_stall_row_html($user(), $stop, 'here.php', $act, false), 'sl-newleaf'));
$forget($sItem);
$unlatch();
ok('without the perk: no leaf on ' . $stPage, $noLeaf($get($stPage)));
ok('...nor on the row', !str_contains(here_stall_row_html($user(), $stop, 'here.php', $act, false), 'New to you'));

echo "== a haven's pantry (world.php panel, here.php Haven shop card)\n";
$hav = null; $lm = null;
foreach (q("SELECT * FROM locations WHERE kind = 'haven' ORDER BY id")->fetchAll() as $l) {   // a haven open to this gnome (not journey-locked, not in ruins)
    q('UPDATE users SET location_id = ? WHERE id = ?', [(int)$l['id'], $uid]);
    $GLOBALS['CURRENT_USER'] = $user();
    if (($x = landmark_at((int)$l['id'])) && $x['kind'] === 'haven' && str_contains(landmark_panel($user(), $l), 'Today’s pantry')) { $hav = $l; $lm = $x; break; }
}
ok('a haven with its pantry open', (bool)$hav);
$pIds = array_map(fn($x) => (int)$x[0]['id'], haven_pantry($lm, $uid));
ok("{$lm['name']}: a pantry (" . count($pIds) . ' goods)', count($pIds) >= 2);
$forget($pIds[0]);
give_item($uid, $pIds[1], 1);
$latch();
$panel = landmark_panel($user(), $hav);
$tp = $tiles($panel, 'Today’s pantry');
if (!$tp) echo "   (the panel shows no pantry here: " . substr(strip_tags($panel), 0, 120) . ")\n";
else { $exact('haven pantry tiles (landmark_panel, world.php)', $tp); ok('never owned: leaf; owned: none', !empty($tp[$pIds[0]]) && isset($tp[$pIds[1]]) && !$tp[$pIds[1]]); }
$hw = $get('world.php');
if (str_contains($hw, 'Today’s pantry')) ok('world.php: the pantry shows leaves', str_contains($hw, 'itm__new'));
$card = here_haven_shop_card($user(), $lm, 'here.php');
$rows = array_slice(explode('<li class="stallrow">', $card), 1);
ok('the here.php Haven shop card: a leaf on the never-owned row, none on the owned', count($rows) === count($pIds) && str_contains($rows[0], 'sl-newleaf') && !str_contains($rows[1], 'sl-newleaf'), substr($card, 0, 300));
$unlatch();
ok('without the perk: no leaf in the card or the panel', !str_contains(here_haven_shop_card($user(), $lm, 'here.php'), 'New to you') && !str_contains(landmark_panel($user(), $hav), 'New to you'));

echo "== not on the pet shop\n";
$latch();
$pets = (int)q_val("SELECT id FROM shops WHERE shop_type = 'pets' ORDER BY id LIMIT 1");
if ($pets) ok('the pet shop: no leaf', $noLeaf($get('shop.php?id=' . $pets)));
else echo "   (no pet shop on this install)\n";

echo "== lasting marks off: no leaf anywhere and the ever-owned table is not read\n";
setg('stop_marks_open', '0');
$GLOBALS['CURRENT_USER'] = $user();
items_ever_reset();
$out = here_stall_row_html($user(), $stop, 'here.php', $act, false) . here_haven_shop_card($user(), $lm, 'here.php') . landmark_panel($user(), $hav)
    . local_buy_tile($user(), $stop, $act, false, false) . sink_shop_panel($user(), q_one('SELECT * FROM shops WHERE id = ?', [$curio]), true);
ok('the stall renderers give no leaf', strlen($out) > 500 && $noLeaf($out));
ok('...and never read user_items_ever (no extra query)', !isset(items_ever_cache()[$uid]));
foreach (['marketday.php', 'town.php', 'shop.php?id=' . $curio] as $pg) ok("$pg: no leaf, no strip", ($hp = $get($pg)) !== '' && $noLeaf($hp) && !str_contains($hp, 'mk-flags'));
echo "== perk not held, marks on: the same, no read either\n";
setg('stop_marks_open', '1');
$unlatch();
items_ever_reset();
$out = here_stall_row_html($user(), $stop, 'here.php', $act, false) . here_haven_shop_card($user(), $lm, 'here.php') . local_buy_tile($user(), $stop, $act, false, false);
ok('no leaf, no read', $noLeaf($out) && !isset(items_ever_cache()[$uid]));
echo "== with the perk: one read for a whole render (cached)\n";
$latch();
items_ever_reset();
$n0 = (int)q_val('SELECT COUNT(*) FROM user_items_ever WHERE user_id = ?', [$uid]);
$a = local_buy_tile($user(), $stop, $act, false, false) . here_haven_shop_card($user(), $lm, 'here.php');
ok('the cache holds the set after the render', isset(items_ever_cache()[$uid]) && count(items_ever_cache()[$uid]) > 0 && $n0 > 0);

// tidy
$unlatch();
if ($adopted) q('DELETE FROM stop_adoptions WHERE location_id = ?', [$adopted]);
setg('stop_marks_open', '0');
q('UPDATE users SET location_id = ? WHERE id = ?', [$home, $uid]);
@unlink($jar);
$finished = true;
echo $fails ? "$fails FAILED\n" : "all ok\n";
exit($fails ? 1 : 0);
