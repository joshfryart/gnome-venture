<?php
// 2.9.82 Known at the Stalls (stop perk, Maplewold Market, Cheer, A5 flag, scope page=shops): "Shop shelves put a small leaf on anything you
// have never owned". The leaf (includes/items_ever.php: known_stalls_on / item_ever_owned / known_stalls_badge) is on exactly the shelf items the
// gnome has never owned, none on owned ones, none without the perk, none with lasting marks off; the first gain takes it off at the next render,
// even when the stack is used up again; the badge says "New to you" (title, aria-label, hidden text); the market stalls get it too, but not the
// gnome's own listings, the Sell tab or the Satchel. An older gnome's history is filled once from what the game kept (user_tasted here).
// Run by known_at_the_stalls.sh on a walk.sh install: php known_at_the_stalls.php GAME BASE
$_SERVER['SCRIPT_NAME'] = '/index.php';
require $argv[1] . '/includes/bootstrap.php';
require_once APP_ROOT . '/includes/stops.php';
require_once APP_ROOT . '/includes/items_ever.php';
require_once APP_ROOT . '/includes/world.php';
$BASE = $argv[2];
$fails = 0;
function ok(string $what, bool $cond, string $extra = ''): void { global $fails; echo ($cond ? 'ok   ' : 'FAIL ') . $what . ($cond ? '' : "  ($extra)") . "\n"; if (!$cond) $fails++; }
function setg(string $k, string $v): void { set_setting($k, $v); setting('__reload__'); }
$uid = (int)q_val("SELECT id FROM users WHERE username = 'sprout'");
ok('player sprout exists', $uid > 0);
$cat = mark_catalogue();
$latch = function () use ($uid, $cat): void {
    $p = $cat['known_at_the_stalls'];
    db_insert('stop_marks', ['user_id' => $uid, 'location_id' => $p['loc_id'], 'bar' => $p['bar'], 'perk_key' => 'known_at_the_stalls', 'filled_on' => gclock_my_date(), 'latched_at' => now(), 'kept' => 0]);
    mark_held($uid, true);
};
$unlatch = function () use ($uid): void { q('DELETE FROM stop_marks WHERE user_id = ?', [$uid]); mark_held($uid, true); };
$GLOBALS['CURRENT_USER'] = q_one('SELECT * FROM users WHERE id = ?', [$uid]);
$town = (int)q_val("SELECT id FROM locations WHERE slug = 'market-na'");
$sid = (int)q_val("SELECT s.id FROM shops s WHERE s.location_id = ? AND s.open = 1 AND s.shop_type = 'seeds' ORDER BY s.id LIMIT 1", [$town]);
ok("the Maplewold Market's seed shop (shop $sid)", $sid > 0 && $cat['known_at_the_stalls']['loc_id'] === $town);
q("DELETE FROM expeditions WHERE user_id = ? AND status = 'active'", [$uid]);
q('UPDATE users SET location_id = ?, coins = 100000, energy = 50 WHERE id = ?', [$town, $uid]);

// --- a logged-in browser (curl), so the real pages render
$jar = tempnam(sys_get_temp_dir(), 'kas');
$get = function (string $path, array $post = null) use ($BASE, $jar): string {
    $c = curl_init($BASE . '/' . $path);
    curl_setopt_array($c, [CURLOPT_RETURNTRANSFER => true, CURLOPT_COOKIEJAR => $jar, CURLOPT_COOKIEFILE => $jar, CURLOPT_FOLLOWLOCATION => true]);
    if ($post !== null) { curl_setopt($c, CURLOPT_POST, true); curl_setopt($c, CURLOPT_POSTFIELDS, http_build_query($post)); }
    $h = (string)curl_exec($c); curl_close($c); return $h;
};
$csrf = fn(string $h) => preg_match('/name="csrf" value="([^"]*)"/', $h, $m) ? $m[1] : '';
$h = $get('login.php');
$get('login.php', ['csrf' => $csrf($h), 'username' => 'sprout', 'password' => 'TestPass123!']);
$shop = fn() => $get('shop.php?id=' . $sid);
/** [stock id => [item id, has leaf]] for every tile on a shop's Buy tab */
$tiles = function (string $h): array {
    $out = [];
    foreach (array_slice(explode('<div class="btile stile itmcell', $h), 1) as $part) {
        if (!preg_match('/data-id="(\d+)"/', $part, $m)) continue;
        $btn = substr($part, 0, (int)strpos($part, '<dialog'));
        $out[(int)$m[1]] = [(int)q_val('SELECT item_id FROM shop_stock WHERE id = ?', [(int)$m[1]]), str_contains($btn, 'itm__new')];
    }
    return $out;
};
items_ever_table();   // on an install from before 2.9.82 the first shelf render makes it; the test reads it first
$everDb = fn() => array_fill_keys(array_map('intval', q('SELECT item_id FROM user_items_ever WHERE user_id = ? UNION SELECT item_id FROM user_items WHERE user_id = ?', [$uid, $uid])->fetchAll(PDO::FETCH_COLUMN)), true);

echo "== without the perk: no leaf\n";
$unlatch(); setg('stop_marks_open', '1');
$h0 = $shop();
$t0 = $tiles($h0);
ok('the shelf renders (' . count($t0) . ' tiles)', count($t0) > 3, substr(strip_tags($h0), 0, 300));
ok('no leaf, no "New to you" anywhere', !str_contains($h0, 'itm__new') && !str_contains($h0, 'New to you') && !str_contains($h0, 'ico-new-leaf'));
// make sure one shelf item is owned and one never was
$owned1 = 0;
foreach ($t0 as [$iid]) if (isset($everDb()[$iid])) { $owned1 = $iid; break; }
if (!$owned1) { $owned1 = reset($t0)[0]; give_item($uid, $owned1, 1); }
ok('an item on the shelf is in the satchel or was owned', $owned1 > 0);

echo "== with the perk: a leaf on exactly the never-owned items\n";
$latch(); items_ever_reset();
$h1 = $shop();
$t1 = $tiles($h1);
$ever = $everDb();
$want = array_map(fn($t) => !isset($ever[$t[0]]), $t1);
$got = array_map(fn($t) => $t[1], $t1);
ok('the strip still says Known at the Stalls', str_contains($h1, 'Known at the Stalls') && str_contains($h1, 'mk-info'));
ok('the table user_items_ever exists and the older gnome was filled once (row 0)', (bool)q_val('SELECT 1 FROM user_items_ever WHERE user_id = ? AND item_id = 0', [$uid]));
ok('leaves = never-owned items (' . count(array_filter($got)) . ' of ' . count($got) . ')', $want === $got, json_encode(array_keys(array_filter($want, fn($v, $k) => $v !== $got[$k], ARRAY_FILTER_USE_BOTH))));
ok('some leaves and some without', count(array_filter($got)) > 0 && count(array_filter($got)) < count($got));
ok('an owned item has no leaf', !array_filter($t1, fn($t) => $t[0] === $owned1 && $t[1]));
ok('the badge: title, aria-label and hidden text "New to you", 16 px art, the 32 px art in a width srcset (2.9.89: 24 px on wide screens)',
    str_contains($h1, '<span class="itm__new" role="img" title="New to you" aria-label="New to you">') && str_contains($h1, '<span class="vh">New to you</span>')
    && preg_match('~ico-new-leaf\.png[^"]*" srcset="[^"]*ico-new-leaf\.png[^" ]* 16w, [^"]*ico-new-leaf-2x\.png[^" ]* 32w" sizes="\(min-width: 1024px\) 24px, 16px" width="16" height="16" alt=""~', $h1));
if (str_contains($h1, 'class="sl-locked"')) ok('the seed ladder\'s "Not on the shelf yet" list: leaves too', str_contains($h1, '<span class="sl-newleaf" role="img" title="New to you"'));
else echo "   (no seed ladder list on this shelf)\n";
ok('the sheet of a leafed item says so', str_contains($h1, 'You have never owned one.'));
ok('the art files exist (16x16 and 32x32)', getimagesize(APP_ROOT . '/assets/img/ico/ico-new-leaf.png')[0] === 16 && getimagesize(APP_ROOT . '/assets/img/ico/ico-new-leaf-2x.png')[0] === 32);
// the same moment without the perk: take the leaves and the strip out of the perk page and its <main> is the same (the header's message bell may change between two loads)
$unlatch(); $h1off = $shop(); $latch();
$strip = fn(string $h) => preg_replace(['~^.*?<main~s', '~</main>.*$~s','~<span class="itm__new".*?</span></span>~s', '~ <span class="sl-newleaf".*?</span></span>~s', '~<p class="help snewleaf">.*?</p>~s', '~<p class="mk-flags help">.*?</p>~s', '~<div class="flash ok sl-new">.*?</div>~s', '~name="_n" value="[^"]*"~', '~_n.u0022 value=.u0022[0-9a-f]+~', '~nonce="[^"]*"~', '~nonce-[A-Za-z0-9+/=]+~'], '', $h);
if ($strip($h1) !== $strip($h1off)) { file_put_contents(sys_get_temp_dir() . '/kas-on.html', $strip($h1)); file_put_contents(sys_get_temp_dir() . '/kas-off.html', $strip($h1off)); echo "diag: diff " . sys_get_temp_dir() . "/kas-on.html kas-off.html\n"; }
ok('without its leaves (and the strip) the perk page is the page without the perk', $strip($h1) === $strip($h1off), (function ($a, $b) { $i = strspn($a ^ $b, "\0"); return substr($a, max(0, $i - 30), 120) . " <> " . substr($b, max(0, $i - 30), 120); })($strip($h1), $strip($h1off)));

echo "== the first gain takes the leaf off, for good\n";
$newStock = 0; $newItem = 0;
foreach ($t1 as $st => [$iid, $leaf]) if ($leaf) { $newStock = $st; $newItem = $iid; break; }
$u = q_one('SELECT * FROM users WHERE id = ?', [$uid]);
[$bought, $msg] = buy_from_shop($u, $newStock, 1);
if (!$bought) { echo "   (buy refused: $msg; the gain is a gift instead)\n"; give_item($uid, $newItem, 1); }
ok('item ' . $newItem . ' is in user_items_ever', (bool)q_val('SELECT 1 FROM user_items_ever WHERE user_id = ? AND item_id = ?', [$uid, $newItem]));
$t2 = $tiles($shop());
ok('next render: no leaf on it', isset($t2[$newStock]) && !$t2[$newStock][1]);
give_item($uid, $newItem, -(int)q_val('SELECT qty FROM user_items WHERE user_id = ? AND item_id = ?', [$uid, $newItem]));
ok('used up: the stack row is gone', !q_val('SELECT 1 FROM user_items WHERE user_id = ? AND item_id = ?', [$uid, $newItem]));
$t3 = $tiles($shop());
ok('...and still no leaf (owned once is enough)', isset($t3[$newStock]) && !$t3[$newStock][1]);
ok('the others keep theirs', count(array_filter($t3, fn($t) => $t[1])) === count(array_filter($t1, fn($t) => $t[1])) - 1);

echo "== lasting marks off: no leaf (the strip goes too)\n";
setg('stop_marks_open', '0');
$hOff = $shop();
ok('no leaf, no strip', !str_contains($hOff, 'itm__new') && !str_contains($hOff, 'mk-flags'));
setg('stop_marks_open', '1');

echo "== not on non-shelf pages\n";
foreach (['shop.php?id=' . $sid . '&tab=sell' => 'the Sell tab', 'inventory.php' => 'the Satchel', 'market.php?t=stall' => 'My stall'] as $p => $name) {   // 2.9.89: a stop's stall has leaves now (tests/leaf_scope.php)
    $hp = $get($p);
    ok("$name: no leaf", strlen($hp) > 500 && !str_contains($hp, 'itm__new') && !str_contains($hp, 'New to you'));
}

echo "== the market stalls (market.php, also scope shops)\n";
$admin = (int)q_val("SELECT id FROM users WHERE username = 'admin'");
$never = (int)q_val('SELECT id FROM items WHERE category = ? AND id NOT IN (SELECT item_id FROM user_items_ever WHERE user_id = ?) AND id NOT IN (SELECT item_id FROM user_items WHERE user_id = ?) ORDER BY id LIMIT 1', ['produce', $uid, $uid]);
db_insert('stall_listings', ['seller_id' => $admin, 'item_id' => $never, 'qty' => 2, 'sold' => 0, 'price' => 5, 'listed_at' => now()]);
db_insert('stall_listings', ['seller_id' => $admin, 'item_id' => $owned1, 'qty' => 2, 'sold' => 0, 'price' => 5, 'listed_at' => now()]);
$mine = (int)q_val('SELECT id FROM items WHERE id NOT IN (SELECT item_id FROM user_items_ever WHERE user_id = ?) AND id NOT IN (SELECT item_id FROM user_items WHERE user_id = ?) AND id <> ? ORDER BY id LIMIT 1', [$uid, $uid, $never]);
db_insert('stall_listings', ['seller_id' => $uid, 'item_id' => $mine, 'qty' => 1, 'sold' => 0, 'price' => 5, 'listed_at' => now()]);
$hm = $get('market.php?t=buy');
$mt = [];
foreach (array_slice(explode('<div class="btile stile itmcell', $hm), 1) as $part) {
    preg_match('/data-id="(\d+)"/', $part, $m);
    $mt[(int)q_val('SELECT item_id FROM stall_listings WHERE id = ?', [(int)$m[1]])] = str_contains(substr($part, 0, (int)strpos($part, '<dialog')), 'itm__new');
}
$adminOn = q_val("SELECT 1 FROM users WHERE id = ? AND " . gnome_in_play_sql('users'), [$admin]);
if ($adminOn) {
    ok('a never-owned item on a stall has the leaf', !empty($mt[$never]), json_encode($mt));
    ok('an owned item on a stall has none', isset($mt[$owned1]) && !$mt[$owned1]);
} else echo "   (the admin's stall is not in play on this install: listing checks skipped)\n";
ok("the gnome's own listing has none", empty($mt[$mine]));
q('DELETE FROM stall_listings WHERE item_id IN (?, ?, ?)', [$never, $owned1, $mine]);

echo "== the history of an older gnome: filled once from what the game kept\n";
$tasted = (int)q_val('SELECT id FROM items WHERE edible = 1 AND id NOT IN (SELECT item_id FROM user_items_ever WHERE user_id = ?) AND id NOT IN (SELECT item_id FROM user_items WHERE user_id = ?) ORDER BY id LIMIT 1', [$uid, $uid]);
items_ever_reset();
ok('before: never owned', !item_ever_owned($uid, $tasted));
db_insert('user_tasted', ['user_id' => $uid, 'item_id' => $tasted, 'tasted_at' => now()]);
q('DELETE FROM user_items_ever WHERE user_id = ?', [$uid]);   // as before 2.9.82
items_ever_reset();
ok('after the fill: a tasted food counts as owned', item_ever_owned($uid, $tasted));
ok('one query per request: the cache answers the rest', (function () use ($uid, $tasted) { $n = 0; $c = &items_ever_cache(); return isset($c[$uid][$tasted]); })());
q('DELETE FROM user_tasted WHERE user_id = ? AND item_id = ?', [$uid, $tasted]);

echo "== the perk not held: known_stalls_on false\n";
$unlatch();
ok('known_stalls_on false without the perk, true with it', !known_stalls_on($uid) && (function () use ($latch, $uid) { $latch(); return known_stalls_on($uid); })());
setg('stop_marks_open', '0');
ok('...and false with lasting marks off', !known_stalls_on($uid));
$unlatch();
@unlink($jar);
echo $fails ? "$fails FAILED\n" : "all ok\n";
exit($fails ? 1 : 0);
