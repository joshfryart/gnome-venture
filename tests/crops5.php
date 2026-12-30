<?php
// The crops of the five regions on a fresh app save: counts, sleeps, families, prices, shelves, what opens a seed.   gvtest <checkout> crops5.php
declare(strict_types=1);
require __DIR__ . '/rw_app.php';
$uid = rw_app();
require_once APP_ROOT . '/includes/seed_ladder.php';

echo "== counts\n";
$n = q("SELECT CASE WHEN h.id IS NOT NULL THEN 'hybrid' WHEN p.kind = 'flower' THEN 'flower' ELSE 'crop' END AS k, COUNT(*) FROM plants p LEFT JOIN hybrids h ON h.plant_id = p.id GROUP BY k")->fetchAll(PDO::FETCH_KEY_PAIR);
ok('109 crops, 43 flowers, 7 hybrids', $n == ['crop' => 109, 'flower' => 43, 'hybrid' => 7], json_encode($n));
ok('lanternroot and vandaenopsis are gone', !q_val("SELECT 1 FROM plants WHERE slug IN ('lanternroot', 'vandaenopsis')"));
$per = [];
foreach (crops5_all() as $c) $per[$c['home']] = ($per[$c['home']] ?? 0) + 1;
ok('crops per home', $per == ['ALL' => 22, 'NA' => 17, 'NWE' => 17, 'CA' => 19, 'CB' => 17, 'SA' => 17], json_encode($per));
ok('everyday crops = home ALL', !array_diff(COMMON_CROPS, crops5_list('ALL')) && count(COMMON_CROPS) === 22);
$tier = ['start' => 'staple', 'repair' => 'uncommon', 'late' => 'treasure'];
$bad = [];
$links = [];
foreach (q('SELECT p.slug, r.code, pr.tier FROM plant_regions pr JOIN plants p ON p.id = pr.plant_id JOIN regions r ON r.id = pr.region_id')->fetchAll() as $r) $links[$r['slug']][] = $r['code'] . ':' . $r['tier'];
foreach (crops5_all() as $s => $c) if (($links[$s] ?? []) !== ($c['home'] === 'ALL' ? [] : [$c['home'] . ':' . $tier[$c['opens']]])) $bad[] = $s;
foreach (crops5_flowers() as $s => $c) if (($links[$s] ?? []) !== [$c['home'] . ':flower']) $bad[] = $s;
ok('every plant grows in its home region only', !$bad, implode(' ', $bad));

echo "== growing\n";
$bad = [];
foreach (q('SELECT * FROM plants')->fetchAll() as $p) {
    $c = plant5((string)$p['slug']);
    if (!isset(CROP5_XP[(int)$p['sleeps']]) || (string)$p['family'] === '' || gclock_grow_sleeps($p) !== (int)$p['sleeps'] || ($c && [$c['sleeps'], $c['family']] !== [(int)$p['sleeps'], $p['family']])) $bad[] = $p['slug'];
    if ((int)$p['perennial'] && crop5_regrow($p) !== gclock_grow_sleeps(['grow_minutes' => $p['regrow_minutes']] + $p)) $bad[] = $p['slug'] . ' regrow';
}
ok('sleeps, family and regrowth of every plant; the old clock counts the same', !$bad, implode(' ', $bad));
$bad = array_filter(crops5_all(), fn($c) => !in_array($c['family'], ['leaf', 'root', 'fruit', 'healer'], true));
ok('four families', !$bad && count(array_unique(array_column(crops5_all(), 'family'))) === 4);
foreach (R5 as $code) {
    $quick = array_filter(crops5_list($code, 'start'), fn($s) => crop5($s)['sleeps'] === 1);
    ok("$code: 5 start crops, two or more ready after 1 sleep", count(crops5_list($code, 'start')) === 5 && count($quick) >= 2, implode(' ', $quick));
}
ok('rye, barley, lentil and kale grow in winter', (int)q_val("SELECT COUNT(*) FROM plants WHERE slug IN ('rye', 'barley', 'lentil', 'kale') AND seasons LIKE '%winter%'") === 4);

echo "== prices\n";
$bad = [];
$itm = fn(string $slug) => q_one('SELECT * FROM items WHERE slug = ?', [$slug]);
$L = item_lookups();
foreach (crops5_all() + crops5_flowers() as $s => $c) {
    $seed = $itm($s . '-seed');
    $made = $itm(($c['family'] === 'flower' ? 'cut-' : '') . $s);
    if ($s === 'white-clover') continue;   // dug in, no produce
    if (!$made) { $bad[] = "$s: no produce"; continue; }
    if ((int)$seed['base_price'] !== (int)round(1.2 * (int)$made['base_price']) || 3 * flat_sell_value($made, $L) <= (int)$seed['base_price']) $bad[] = "$s: {$made['base_price']} / {$seed['base_price']}";
    foreach (q('SELECT price_min, price_max FROM shop_stock WHERE item_id = ?', [$seed['id']])->fetchAll() as $r) if ([(int)$r['price_min'], (int)$r['price_max']] !== [(int)$seed['base_price'], (int)$seed['base_price']]) $bad[] = "$s: shelf";
}
ok('seed = 1.2 x produce, on every shelf, and 3 sold (at the shop\'s flat share) beat 1 seed', !$bad, implode('; ', $bad));
ok('radish 7 and 8', (int)$itm('radish')['base_price'] === 7 && (int)$itm('radish-seed')['base_price'] === 8);
ok('Twigg\'s has all 152 seeds', (int)q_val("SELECT COUNT(*) FROM shop_stock st JOIN shops s ON s.id = st.shop_id JOIN plants p ON p.seed_item_id = st.item_id WHERE s.slug = 'twigg-s-seed-emporium'") === 152);

echo "== what opens a seed\n";
$bad = [];
foreach (crops5_all() + crops5_flowers() as $s => $c) if (($c['home'] === 'ALL' && $c['opens'] === 'start') !== (crop5_unlock_line($s) === '')) $bad[] = $s;
ok('every other seed says what opens it', !$bad, implode(' ', $bad));
foreach (['raspberry', 'sorrel', 'beet', 'dill', 'plum', 'fig', 'leek', 'olive', 'cacao', 'saffron', 'trillium', 'bee-balm'] as $s) echo '     ' . $s . ': ' . crop5_unlock_line($s) . "\n";
ok('a new gnome: radish and oats, not raspberry or beet', crop5_open($uid, 'radish') && crop5_open($uid, 'oats') && !crop5_open($uid, 'raspberry') && !crop5_open($uid, 'beet'));
ok('no crop of a closed region', !crop5_open($uid, 'leek') && !crop5_open($uid, 'cloudberry'));
seed_ladder_item_latch($uid, (int)$itm('raspberry-seed')['id'], 'stock');
ok('a repair opens raspberry', crop5_open($uid, 'raspberry') && !crop5_open($uid, 'bell-pepper'));
foreach (q('SELECT id FROM plants WHERE common = 1 ORDER BY id LIMIT 20')->fetchAll(PDO::FETCH_COLUMN) as $pid) db_insert('user_plant_knowledge', ['user_id' => $uid, 'plant_id' => $pid, 'knowledge' => 10]);
seed_ladder_reset();
ok('20 different harvests open bell pepper, not plum', crop5_open($uid, 'bell-pepper') && !crop5_open($uid, 'plum'));

echo "== again\n";
$sum = fn() => md5(json_encode([q('SELECT * FROM plants ORDER BY id')->fetchAll(), q('SELECT st.shop_id, st.item_id, st.price_min, st.ladder_gate FROM shop_stock st JOIN plants p ON p.seed_item_id = st.item_id ORDER BY st.id')->fetchAll()]));
$was = $sum();
crops5_finish();
import_catalog();
ok('finishing and importing again change no plant and no seed row', $sum() === $was);
ok('no plant without its picture', !array_filter(q('SELECT i.slug FROM plants p JOIN items i ON i.id = p.produce_item_id WHERE p.kind <> \'flower\'')->fetchAll(PDO::FETCH_COLUMN), fn($s) => !is_file(APP_ROOT . '/assets/img/ph/' . $s . '.png')));
rw_app_end();
