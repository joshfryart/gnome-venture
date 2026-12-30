<?php
// The one-screen shop (includes/shop5.php): what stands on the shelves, early, half way and late. Usage: php tests/shop5.php
// SHOP5_OVERLAY=<checkout> takes place_unlocks.php and its list from another checkout (to try the gates before they are merged).
require __DIR__ . '/rw_app.php';
$uid = rw_app(true, function (string $game) {
    if ($o = getenv('SHOP5_OVERLAY')) foreach (['place_unlocks.php', 'data/place_unlocks.txt'] as $f) copy("$o/game/includes/$f", "$game/includes/$f");
});
require_once APP_ROOT . '/includes/adventure.php';
require_once APP_ROOT . '/includes/scene.php';
require_once APP_ROOT . '/includes/shop5.php';
$u = rw_app_user();
$gates = !place_open($uid, 'tools', '2');   // place_unlocks.php is the real one, not the stub
if (!$gates) echo "note: place_open() says yes to everything here, so the tool tiers are only checked for order\n";

function best_tier(int $uid): int
{
    return max(array_filter([1, 2, 3, 4], fn($t) => shop5_tool_open($uid, $t)));
}

function shelf_check(string $when, int $uid): void
{
    global $gates;
    $u = rw_app_user();
    $bad = $big = $guide = $tools = []; $n = 0;
    foreach (q('SELECT s.* FROM shops s WHERE s.open = 1')->fetchAll() as $shop) {
        if (shop5_leads_to($shop) || $shop['shop_type'] === 'pets') continue;
        [$rows, $closed] = shop5_stock($u, $shop);
        foreach ($rows as $r) {
            if ($r['plant_id'] && !crop5_open($uid, (string)$r['plant'])) $bad[] = $r['slug'];
            if ($r['category'] === 'guide') $guide[] = $r['slug'];
            if ($t = shop5_tier_of($r)) $tools[$t] = $r['slug'];
        }
        $goods = shop5_goods($u, $shop, $rows, ['open' => true, 'coins' => 500, 'owned' => [], 'action' => '/shop.php', 'region' => '']);
        $n += count($goods);
        $seen = 0;
        foreach (shop5_shelves($goods) as $k => $s) { $seen += count($s['tiles']); if (count($s['tiles']) > SHOP5_PAGE || !$s['tiles']) $big[] = $shop['slug'] . ' ' . $k; }
        if ($seen !== count($goods)) $big[] = $shop['slug'] . ' lost some';
        $html = shop5_html($u, $shop, false, true, staff_on_duty((int)$shop['id']), []);
        ok("$when: {$shop['name']} draws", str_contains($html, 'sh5-head') && substr_count($html, 'class="on"') >= 1);
    }
    $top = best_tier($uid);
    ok("$when: $n goods, no crop that is not open", !$bad, implode(', ', $bad));
    ok("$when: at most 12 on a shelf, none empty or lost", !$big, implode(', ', $big));
    ok("$when: no guides", !$guide, implode(', ', $guide));
    ok("$when: tools up to tier $top", !$tools || max(array_keys($tools)) <= $top, json_encode($tools));
}

echo "== a new gnome\n";
shelf_check('new', $uid);
if ($gates) ok('only worn tools at the start', best_tier($uid) === 1);
$sturdy = (int)q_val("SELECT id FROM items WHERE category = 'tool' AND effects LIKE '%\"tier\":2%' LIMIT 1");
if ($gates) ok('a tier 2 tool cannot be bought by its form', str_contains(shop5_shut($u, $sturdy), 'first'), shop5_shut($u, $sturdy));
$guide = (int)q_val("SELECT id FROM items WHERE category = 'guide' LIMIT 1");
if ($guide) ok('nor a guide', shop5_shut($u, $guide) !== '');
ok('the small shops lead somewhere', array_filter(array_map('shop5_leads_to', q("SELECT * FROM shops WHERE shop_type IN ('florist', 'dyes', 'pets')")->fetchAll())) !== []);
ok('Twigg and the Hedge & Hearth stay', !array_filter(array_map('shop5_leads_to', q('SELECT * FROM shops WHERE slug IN (?, ?)', ['twigg-s-seed-emporium', CURIO_SHOP])->fetchAll())));

echo "== the first workshop\n";
$ws = q_one('SELECT * FROM locations WHERE slug = ?', [R5_SERVICE['NA']['workshop']]);
$p = mend_place($ws);
mend_load();
foreach (['clear', 'build'] as $k) {
    if ($gates) ok("before its $k: tier 1", best_tier($uid) === 1);
    if (in_array($k, mend_open_keys(mend_done($uid, $ws, $p), $p), true)) mend_after($uid, $ws, $p, db_tx(fn() => mend_finish(rw_app_user(), $ws, $p, $k, mend_result())));
}
if ($gates) ok('after its Build: tier 2', best_tier($uid) === 2 && shop5_shut(rw_app_user(), $sturdy) === '', (string)best_tier($uid));
shelf_check('workshop', $uid);

echo "== everything mended\n";
foreach (R5 as $code) mend_debug_set($uid, $code, 99, true);
q('UPDATE users SET level = 60, coins = 50000 WHERE id = ?', [$uid]);
shelf_check('late', $uid);
ok('all four tiers', best_tier($uid) === 4);

echo "== selling\n";
$tw = q_one('SELECT * FROM shops WHERE id = ?', [shop5_twigg()]);
q('DELETE FROM user_items WHERE user_id = ?', [$uid]);
$ctx = ['open' => true, 'action' => '/shop.php'];
ok('an empty satchel says so', shop5_sellable(rw_app_user(), $tw, $ctx) === [] && str_contains(shop5_html(rw_app_user(), $tw, true, true, [], []), 'sh5-none'));
give_item($uid, (int)q_val("SELECT produce_item_id FROM plants WHERE slug = 'radish'"), 5);
$s = shop5_sellable(rw_app_user(), $tw, $ctx);
ok('five radishes are one square', count($s) === 1 && $s[0][7] > 0 && str_contains($s[0][5], 'data-max="5"'));
rw_app_end();
