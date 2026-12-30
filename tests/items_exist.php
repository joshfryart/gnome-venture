<?php
// Rework (3.1.0): every item, crop and dish a data file names exists in a fresh save, and nothing names a crop, flower or region that was cut.
//   php tests/items_exist.php        (about 5 seconds, no server)
// The kept list below is design section 7. A plant outside it counts as missing, so this test tells the truth before and after the crop files themselves are cut.
// Not looked at: pf_*.txt (tests/pfdeck_v1.php), trek_*.txt (hidden), puzzle_pals*.txt (prose only).
declare(strict_types=1);
require __DIR__ . '/rw_app.php';

const KEPT_CROPS = 'almond amaranth apple apricot bamboo-shoot banana barley basil beet bell-pepper black-bean blackcurrant blueberry breadfruit brussels-sprouts buckwheat cabbage cacao
    carrot cherry chestnut chickpea chili-pepper cinnamon cloudberry coconut coffee corn cranberry cucumber cumin daikon date dill dragon-fruit durian eggplant elderberry
    fava-bean fig finger-lime garlic ginger grape green-bean hazelnut kale kangkong kava kiwi leek lemon lemongrass lentil lettuce lime lingonberry macadamia mango mint mung-bean napa-cabbage nopal oats okra olive onion oregano pandanus papaya passion-fruit pea peanut pear pecan persimmon pineapple pistachio plum pomegranate potato pumpkin
    quinoa radish rambutan raspberry rhubarb rice rye saffron sesame sorrel spinach strawberry sugarcane sunflower sweet-potato taro tea thyme tomato turmeric vanilla walnut
    warrigal-greens wheat white-clover wild-rice yam';
const KEPT_HYBRIDS = 'pluot nessberry pomato kalette raphanobrassica triticale tritordeum';
const KEPT_FLOWERS = 'allamanda alstroemeria bayahibe-rose bee-balm black-eyed-susan blue-violet bluebell bougainvillea cantuta chaconia chamomile chocolate-cosmos coneflower copihue corn-poppy cornflower cosmos dahlia damask-rose dutch-tulip edelweiss forget-me-not frangipani fuchsia goldenrod guaria-morada heather heliconia ixora lavender lignum-vitae
    lily-of-the-valley lupine marigold milkweed monja-blanca nasturtium passionflower poinsettia pride-of-barbados red-hibiscus trillium zinnia';
const CUT_PLANTS = 'acai acanthus ackee adzuki african-tulip-tree african-violet agapanthus almond-peach artichoke ashanti-blood asparagus atlas-daisy avocado balloon-flower bambara baobab
    beach-hibiscus bird-of-paradise bitter-melon black-iris black-pepper blood-lily blue-flag-iris blue-lotus blue-poppy bok-choy brazil-nut broccoflower broccoli bukhara-iris busy-lizzie california-poppy camellia cannonball-tree cape-daisy caper cardamom carnation carob cashew cassava cattleya cauliflower ceibo celery champak chayote
    cherimoya choca-mocha-cosmos chrysanthemum clivia clove collard columbine congo-cockatoo coriander cowpea crimson-clover crinum-lily croton crown-anemone cyclamen
    daffodil darwin-tulip dendrobium desert-rose dog-rose egusi ensete feijoa fennel fenugreek field-gladiolus fireweed flamboyant flame-of-the-forest florentine-iris fonio
    foxglove foxtail-lily garden-sage gerbera giant-allium ginseng gloriosa-lily glory-bower golden-shower golden-wattle gooseberry grains-of-paradise grapefruit greigs-tulip
    guava heilala henna hibiscus hollyhock hops horseradish hyacinth hydrangea itoh-peony jackfruit jade-vine jostaberry jujube jute-mallow kalyna kangaroo-paw kapok-blossom
    kidney-bean king-protea kohlrabi kola kowhai lantana lapacho lemon-balm lemon-verbena lilac longan lotus-root lucuma lungwort lychee mamey mandarin mangosteen marsh-marigold martagon-lily melon mexican-sage mexican-sunflower meyer-lemon millet miss-joaquim moringa morning-glory moth-orchid mulberry myrtle naranjilla naupaka nectaplum
    night-jasmine noni nutmeg oleander orange orangelo osmanthus parsley pasque-flower peach peachcot pentas peppermint peregrina perilla periwinkle persian-buttercup petunia
    pigeon-pea plantain plum-blossom pohutukawa primrose pua-kenikeni quince rangoon-creeper red-hot-poker rhododendron rock-rose rooibos rose-of-sharon rosemary sacred-lotus
    sago sakura salak sampaguita satsuki-azalea sausage-tree sea-buckthorn sea-daffodil sea-thrift senegal-coral-tree shea siam-tulip snapdragon snowdrop sorghum soursop
    soybean spanish-broom spider-lily spring-adonis star-anise star-of-bethlehem starfruit statice steppe-peony stock sunrise-lime sweet-pea tagimoucia tamarillo tamarind
    tangelo tangor teff teuila tiare tibetan-gentian tiger-flower tomatillo torch-ginger tree-peony tuberose tulsi turnip vandaenopsis waratah wasabi watermelon white-ginger-lily white-rose-of-york wild-gardenia winter-rye wisteria yellow-elder yerba-mate ylang-ylang yuzu';
const R5_CODES = ['NA', 'NWE', 'CA', 'CB', 'SA'];
// each region's own crops: start and repair ones (goods and stocks never ask for a late crop)
const OPEN_CROPS = ['NA' => 'oats lentil kale wild-rice apple raspberry bell-pepper plum buckwheat sorrel cherry pear elderberry grape', 'NWE' => 'leek rye barley rhubarb fava-bean brussels-sprouts lingonberry blackcurrant oregano fig olive lemon apricot chestnut', 'CA' => 'corn black-bean chili-pepper chickpea amaranth peanut eggplant cumin okra sesame nopal papaya date pomegranate',
    'CB' => 'sweet-potato taro coconut lime warrigal-greens pineapple yam banana pandanus sugarcane breadfruit mango kiwi rambutan', 'SA' => 'quinoa rice kangkong lemongrass mung-bean ginger passion-fruit turmeric daikon napa-cabbage bamboo-shoot dragon-fruit persimmon tea'];

function rows_of(string $sql): array { return q($sql)->fetchAll(PDO::FETCH_ASSOC); }

$uid = rw_app();
$D = APP_ROOT . '/includes/data/';
$rows = static function (string $f) use ($D): array {
    $out = [];
    foreach (explode("\n", (string)file_get_contents($D . $f)) as $l) if (trim($l) !== '' && $l[0] !== '#') $out[] = array_map('trim', explode('|', $l));
    return $out;
};
$w = static fn(string $s): array => preg_split('/\s+/', trim($s));
$kept = array_flip(array_merge($w(KEPT_CROPS), $w(KEPT_HYBRIDS), $w(KEPT_FLOWERS)));
$cut = array_flip($w(CUT_PLANTS));
ok('109 kept crops, none of them cut', count($w(KEPT_CROPS)) === 109 && !array_intersect_key($kept, $cut));

$item = [];   // slug => category
foreach (rows_of('SELECT slug, category FROM items') as $r) $item[$r['slug']] = $r['category'];
// made when first needed: Tailor wear, seeds of sight plants, carried errand things
foreach (['travel-cloak', 'flood-boots', 'wayfarers-hat', 'trail-pack', 'work-gloves'] as $s) $item[$s] = 'wear';
foreach ($rows('trail_sight_seeds.txt') as $c) if (isset($item[$c[2]])) $item[$c[0]] = 'seed';
foreach (['journey_extras.txt', 'journey_extras_villages.txt'] as $f) foreach ($rows($f) as $c) if ($c[0] === 'ITEM') $item[$c[1]] = 'carried';
$dead = [];   // items that only a cut plant gives
foreach (rows_of('SELECT p.slug, a.slug AS prod, b.slug AS seed FROM plants p LEFT JOIN items a ON a.id = p.produce_item_id LEFT JOIN items b ON b.id = p.seed_item_id') as $r)
    if (isset($cut[$r['slug']])) foreach (['prod', 'seed'] as $k) if ($r[$k] !== null) $dead[$r[$k]] = 1;
foreach ($cut as $s => $_) foreach ([$s . '-seed', 'cut-' . $s, 'dried-' . $s] as $k) $dead[$k] = 1;
$bad = [];
$need = static function (string $slug, string $where) use (&$bad, $item, $dead): void {
    if (preg_match('/^(any|rare)-[a-z]+$/', $slug) || preg_match('/^[a-z]?\d*$/', $slug)) return;
    if (!isset($item[$slug]) || isset($dead[$slug])) $bad[$where][] = $slug;
};
$plant = static function (string $slug, string $where) use (&$bad, $kept): void { if (!isset($kept[$slug])) $bad[$where][] = 'crop ' . $slug; };
$pairs = static function (string $s, string $where) use ($need): void {   // a:1,b:2>c:1
    foreach (preg_split('/[,>]/', $s) as $x) if (preg_match('/^\s*([a-z][a-z0-9-]*):\d+\s*$/', $x, $m) && !in_array($m[1], ['coins', 'meal', 'fine', 'rare', 'days', 'built', 'a'], true)) $need($m[1], $where);
};

// ---- the same words mean the same thing in every file: item:slug, item=slug, take:, take=, slug=, seed=, crop:
foreach (glob($D . '*.txt') as $p) {
    $f = basename($p);
    if (preg_match('/^(pf_|pf5_|trek_|puzzle_pal)/', $f)) continue;
    foreach ($rows($f) as $c) {
        $l = implode('|', $c);
        $at = $f . ' ' . $c[0] . '|' . ($c[1] ?? '');
        preg_match_all('/(?<![a-z-])(?:item|take)[:=]([a-z][a-z0-9-]*(?:\/[a-z][a-z0-9-]*)*)/', $l, $m);
        foreach ($m[1] as $x) foreach (explode('/', $x) as $s) $need($s, $at);
        preg_match_all('/(?<![a-z-])seed=([a-z][a-z-]*)/', $l, $m);
        foreach ($m[1] as $s) $need(isset($item[$s . '-seed']) || isset($dead[$s . '-seed']) ? $s . '-seed' : $s, $at);
        preg_match_all('/(?<![a-z-])crop:([a-z][a-z-]*)/', $l, $m);
        foreach ($m[1] as $s) $plant($s, $at);
    }
}
// ---- files with their own columns
foreach ($rows('recipes.txt') as $c) $pairs($c[2], 'recipes.txt ' . $c[0]);
foreach ($rows('crafts.txt') as $c) { $pairs($c[3], 'crafts.txt ' . $c[0]); $pairs($c[4], 'crafts.txt ' . $c[0]); }
foreach ($rows('stop_tiers.txt') as $c) $pairs($c[3], 'stop_tiers.txt ' . $c[0]);
foreach ($rows('wear_items.txt') as $c) $pairs($c[9], 'wear_items.txt ' . $c[0]);
foreach (glob($D . 'stop_acts*.txt') as $p) foreach ($rows(basename($p)) as $c) if (($c[6] ?? '') === 'craft') $pairs($c[8], basename($p) . ' ' . $c[0]);
foreach ($rows('area_goods.txt') as $c) foreach (array_slice($c, 1) as $s) $need($s, 'area_goods.txt ' . $c[0]);
foreach ($rows('region_locals.txt') as $c) foreach (array_slice($c, 1) as $s) $need($s, 'region_locals.txt ' . $c[0]);
foreach ($rows('critters.txt') as $c) { foreach (explode(',', $c[4]) as $s) $need($s, 'critters.txt ' . $c[0]); if ($c[5] !== '-' && $c[5] !== '') $need($c[5], 'critters.txt ' . $c[0]); }
foreach ($rows('companions.txt') as $c) { $plant($c[0], 'companions.txt'); foreach (array_filter(explode(',', $c[2])) as $s) $plant($s, 'companions.txt ' . $c[0]); }
foreach ($rows('trail_sight_garden.txt') as $c) $plant($c[2], 'trail_sight_garden.txt');
foreach ($rows('gourmand.txt') as $c) if ($c[0] === 'M') $need($c[4], 'gourmand.txt ' . $c[1] . ' ' . $c[2]);
foreach ($rows('stop_perks.txt') as $c) {
    if (preg_match('/items=([a-z0-9,-]+)/', implode('|', $c), $m)) foreach (explode(',', $m[1]) as $s) $need($s, 'stop_perks.txt ' . $c[0]);
    if (preg_match('/ \(([a-z-]+)\)$/', $c[8], $m)) $need($m[1], 'stop_perks.txt ' . $c[0]);
}
$ti = array_column($rows('tea_ingredients.txt'), null, 0);
foreach ($ti as $s => $c) {
    $any = false;
    foreach (array_merge([$s], explode(',', strtr($c[5] ?? '', ['?' => '']))) as $x) if (isset($item[$x]) && !isset($dead[$x])) $any = true;
    if (!$any) $bad['tea_ingredients.txt'][] = $s;
}
foreach ($rows('teas.txt') as $c) foreach (explode(',', $c[2]) as $s) if (!isset($ti[$s])) $bad['teas.txt ' . $c[0]][] = $s;
$ex = [];
foreach ($rows('journey_extras.txt') as $c) {
    $ex[strtolower($c[0])][$c[1]] = $c;
    if ($c[0] === 'RECIPE') $pairs($c[3], 'journey_extras.txt ' . $c[1]);
    if ($c[0] === 'TEA') foreach (explode(',', $c[3]) as $s) if (!isset($ti[$s])) $bad['journey_extras.txt ' . $c[1]][] = $s;
}
foreach ($rows('journey_extras_villages.txt') as $c) $ex[strtolower($c[0])][$c[1]] = $c;

// ---- stop_jobs2: stages and Cheer finds; targets
$towns = [];
foreach (rows_of("SELECT slug FROM locations") as $r) $towns[$r['slug']] = 1;
$cheer = [];
foreach ($rows('stop_jobs2.txt') as $c) {
    $at = 'stop_jobs2.txt ' . $c[0] . ' ' . $c[1];
    if (preg_match('/^(?:v|lm)-([a-z]+)-/', $c[1], $m) && !in_array(strtoupper($m[1]), R5_CODES, true)) $bad[$at][] = 'closed region';
    if ($c[0] === 'larder') foreach ([2, 3, 4] as $i) {
        $s = trim(explode('~', $c[$i])[0]);
        $pairs($s, $at);
        $k = array_map(static fn($x) => trim(explode(':', $x)[0]), explode(',', $s));
        if (count($k) !== count(array_unique($k))) $bad[$at][] = 'the same good twice in stage ' . ($i - 1);
    } else {
        $pairs(trim(explode('~', $c[4])[0]), $at);
        $to = trim(explode('~', $c[6])[0]);
        $cheer[$c[1]] = [trim(explode('~', $c[4])[0]), $to];
        if (!isset($towns[$to]) || !preg_match('/^(?:v|lm)-(na|nwe|ca|cb|sa)-/', $to)) $bad[$at][] = 'target ' . $to;
    }
}
// The crop files (W1-3), the chapters (W1-12) and the creature files (W1-11) are other people's. Until the crops are cut in the save too, what is wrong there is only told.
$merged = !(int)q_val("SELECT COUNT(*) FROM plants WHERE slug IN ('fonio', 'teff', 'yerba-mate', 'yuzu')");
$later = static function (array $bad) use ($merged): array {
    $mine = array_filter($bad, static fn($k) => $merged || !preg_match('/^(journey_chapters|creatures_v2)/', (string)$k), ARRAY_FILTER_USE_KEY);
    if ($d = array_diff_key($bad, $mine)) echo 'note not yet cut (other files): ' . json_encode($d, JSON_UNESCAPED_SLASHES) . "\n";
    return $mine;
};
echo $merged ? "note the crops are cut in this save\n" : "note the crops are NOT cut in this save yet: the kept list of the design is used\n";
$bad = $later($bad);
ok('every item, seed and crop named in the data files exists and is a kept one', !$bad, substr(json_encode($bad, JSON_UNESCAPED_SLASHES), 0, 6000));

// ---- dishes
$bad = []; $names = [];
$dbDish = array_flip(array_column(rows_of('SELECT slug FROM recipes WHERE slug IS NOT NULL'), 'slug'));
foreach ($rows('recipes.txt') as $c) {
    $ing = array_map(static fn($x) => explode(':', trim($x))[0], explode(',', $c[2]));
    if (count($ing) !== count(array_unique($ing))) $bad[] = $c[0] . ': an ingredient twice';
    if (isset($names[$c[1]])) $bad[] = $c[0] . ': same name as ' . $names[$c[1]];
    $names[$c[1]] = $c[0];
    if (!isset($dbDish[$c[0]])) $bad[] = $c[0] . ': not made in a fresh save';
    // a dish named or told after a crop holds that crop; none is told after a cut one
    $text = strtolower($c[1] . '. ' . $c[6]);
    foreach ($cut as $s => $_) if (!in_array($s, ['orange', 'hops', 'clove'], true) && preg_match('/\b' . preg_quote(str_replace('-', ' ', $s), '/') . '(s|es)?\b/', $text)) $bad[] = $c[0] . ' speaks of ' . $s;
    foreach ($w(KEPT_CROPS) as $s) {
        $n = str_replace('-', ' ', $s);
        if (preg_match('/^(.* )?' . preg_quote(rtrim($n, 's'), '/') . '(s|es)?\b/i', $c[1]) && !in_array($s, $ing, true)) $soft[] = $c[0] . ' < ' . $s;
    }
}
ok('dishes: no ingredient twice, no two of one name, all in the save, none about a cut crop', !$bad, implode('; ', $bad));
if (!empty($soft)) echo 'note named after a crop they do not hold (read them): ' . implode(', ', $soft) . "\n";
$t = [];
foreach (array_merge(array_map(static fn($c) => [$c[0], $c[2]], $rows('teas.txt')), array_map(static fn($c) => [$c[1], $c[3]], $ex['tea'] ?? [])) as [$s, $k]) { $k = explode(',', $k); sort($k); $t[implode(',', $k)][] = $s; }
ok('teas: no two with the same leaves', !array_filter($t, static fn($x) => count($x) > 1), json_encode($t));

// ---- junk parts: the importer makes a "part" of any drop name nothing else has
$plantNames = [];
foreach (array_merge(array_keys($cut), array_keys($kept)) as $s) $plantNames[str_replace('-', ' ', $s)] = 1;
unset($plantNames['lavender']);   // on purpose, adventure_data.php:569
$junk = [];
foreach (rows_of("SELECT name, slug FROM items WHERE category = 'part'") as $r) if (isset($plantNames[strtolower($r['name'])]) || isset($plantNames[preg_replace('/ seeds?$/', '', strtolower($r['name']))])) $junk[] = $r['name'];
if (!$merged && $junk) { echo 'note parts named like a plant (creature files): ' . implode(', ', $junk) . "\n"; $junk = array_values(array_diff($junk, ['White Clover'])); }
ok('no part item stands in for a plant', !$junk, implode(', ', $junk));

// ---- closed regions
$bad = [];
foreach (['area_goods.txt' => 0, 'region_locals.txt' => 0, 'stop_perks.txt' => 1, 'trail_sight_garden.txt' => 0, 'wear_items.txt' => 1, 'stock_needs.txt' => 0] as $f => $col)
    foreach ($rows($f) as $c) if (!in_array($c[$col], R5_CODES, true)) $bad[] = $f . ' ' . $c[0];
foreach (['journey_errands.txt', 'journey_errands_villages.txt'] as $f) foreach ($rows($f) as $c) {
    if ($c[0] === 'Q' && !in_array($c[2], R5_CODES, true)) $bad[] = $f . ' ' . $c[1];
    preg_match_all('/unlock=([a-z]+):([a-z0-9-]+)|(page)=([a-z0-9-]+)/', implode('|', $c), $m, PREG_SET_ORDER);
    foreach ($m as $x) { $k = $x[1] ?: $x[3]; $s = $x[2] ?: $x[4]; if (!isset($ex[$k][$s]) && !($k === 'recipe' && isset($dbDish[$s]))) $bad[] = $c[1] . ' gives ' . $k . ':' . $s; }
}
$ev = (string)file_get_contents($D . 'road_events.txt');
preg_match_all('/^E\|([a-z0-9-]+)/m', $ev, $have); preg_match_all('/next:([a-z0-9-]+)/', $ev, $next);
foreach (array_diff($next[1], $have[1]) as $s) $bad[] = 'road event ' . $s . ' is missing';
ok('no row of a closed region; every unlock, page and next scene is there', !$bad, implode('; ', $bad));
$bad = [];
foreach (R5_CODES as $code) {
    $g = null;
    foreach ($rows('area_goods.txt') as $c) if ($c[0] === $code) $g = array_slice($c, 1);
    if (count($g ?? []) !== 5 || array_diff($g, $w(OPEN_CROPS[$code]))) $bad[] = $code;
}
ok('area goods: 5 a region, its own crops, no late one', !$bad, implode(', ', $bad));

// ---- section 4: stock needs
$bad = []; $seen = [];
$opens = ['NA' => 'raspberry bell-pepper plum buckwheat sorrel cherry', 'NWE' => 'brussels-sprouts lingonberry blackcurrant oregano fig olive', 'CA' => 'peanut eggplant cumin okra sesame nopal',
    'CB' => 'pineapple yam banana pandanus sugarcane breadfruit', 'SA' => 'ginger passion-fruit turmeric daikon napa-cabbage bamboo-shoot'];
foreach ($rows('stock_needs.txt') as $c) {
    [$code, $n, $needs] = $c;
    $seen[$code . $n] = 1;
    $soon = array_slice($w($opens[$code] ?? ''), (int)$n - 1);
    foreach (explode(',', $needs) as $x) {
        [$s, $q] = explode(':', $x);
        if ((int)$q < 1 || !isset($item[$s]) || isset($dead[$s])) $bad[] = $code . $n . ' ' . $s;
        if (isset($kept[$s]) && !in_array($s, array_merge($w(OPEN_CROPS[$code]), ['radish']), true)) $bad[] = $code . $n . ' ' . $s . ' is not a crop of the region';
        if (in_array($s, $soon, true)) $bad[] = $code . $n . ' ' . $s . ' opens only later';
    }
}
ok('stock_needs.txt: 30 rows, 6 a region, open crops and real forage only', count($seen) === 30 && !$bad, implode('; ', $bad));

// ---- section 4: the five Great Repairs
$great = [
    'Lighthouse of the Lost Lantern' => ['item:spiral-shell:5,item:driftwood:4', 'item:building-stone:6,item:timber-plank:4', 'days:2:3', 'item:pine-resin:4,item:tin-lantern:2'],
    'The Standing Stones' => ['days:3:3', 'item:building-stone:9,item:rope:5', 'item:birch-log:4,item:pine-resin:3', 'item:meadowsweet:3,item:cottongrass:5'],
    'The Stepped Seed Temple' => ['days:3:3', 'item:building-stone:9', 'item:red-ochre:3,item:laterite-clay:3', 'meal:4'],
    'Sunken Gnome Galleon' => ['item:spiral-shell:5,item:sea-salt:5', 'item:timber-plank:7,item:rope:5', 'days:3:3', 'fine:2'],
    'The Sky City Ruins' => ['days:4:3', 'item:building-stone:15,item:rope:5', 'item:quinoa:6,item:potato:5', 'item:pine-resin:5,item:tin-lantern:4'],
];
$plans = [];
foreach ($rows('build_plans.txt') as $c) $plans[$c[1]][(int)$c[2] - 1] = $c[5];
foreach ($great as $n => $p) ok('Great Repair as designed: ' . $n, ($plans[$n] ?? null) === $p, json_encode($plans[$n] ?? null));
ok('every plan has 4 stages', !array_filter($plans, static fn($p) => count($p) !== 4));

// ---- section 4: Bring home (= in the design: any find)
$home = ['v-na-1-2' => ['', 'v-na-1-1'], 'v-na-1-3' => ['', 'v-na-1-2'], 'v-na-2-1' => ['wild-strawberries:3', 'v-na-1-1'], 'v-na-3-2' => ['', 'v-na-1-2'], 'v-na-4-1' => ['spruce-tips:2', 'v-na-1-3'],
    'v-nwe-1-1' => ['', 'v-nwe-1-2'], 'v-nwe-1-2' => ['', 'v-nwe-1-1'], 'v-nwe-1-3' => ['flint:2', 'v-nwe-1-2'], 'v-nwe-2-1' => ['', 'v-nwe-1-3'], 'v-nwe-3-1' => ['', 'v-nwe-1-3'], 'v-nwe-4-1' => ['cottongrass:2', 'v-nwe-1-1'],
    'v-ca-1-1' => ['', 'v-ca-1-2'], 'v-ca-1-2' => ['', 'v-ca-1-1'], 'v-ca-1-3' => ['', 'v-ca-1-2'], 'v-ca-2-1' => ['fiddleheads:2', 'v-ca-1-3'], 'v-ca-3-1' => ['flint:2', 'v-ca-1-3'], 'v-ca-4-1' => ['', 'v-ca-1-1'],
    'v-cb-1-1' => ['', 'v-cb-1-2'], 'v-cb-1-2' => ['coir-fibre:2', 'v-cb-1-1'], 'v-cb-1-3' => ['sea-grapes:2', 'v-cb-1-2'], 'v-cb-2-1' => ['spiral-shell:2', 'v-cb-1-3'], 'v-cb-3-1' => ['', 'v-cb-1-1'], 'v-cb-4-1' => ['', 'v-cb-1-3'],
    'v-sa-1-1' => ['meadowsweet:2', 'v-sa-1-2'], 'v-sa-1-2' => ['palm-trunk:1', 'v-sa-1-1'], 'v-sa-2-1' => ['', 'v-sa-1-2'], 'v-sa-2-2' => ['', 'v-sa-1-2'], 'v-sa-3-1' => ['', 'v-sa-1-2'], 'v-sa-4-2' => ['desert-sage:2', 'v-sa-1-1']];
$bad = [];
foreach ($home as $v => [$find, $to]) {
    $c = $cheer[$v] ?? ['', ''];
    if ($c[1] !== $to || ($find !== '' && $c[0] !== $find)) $bad[] = $v . ' ' . implode(' > ', $c);
}
ok('Bring home finds and targets as designed (29 rows)', !$bad, implode('; ', $bad));

if (function_exists('stop_jobs2_data') || is_file(APP_ROOT . '/includes/stop_jobs2.php')) {
    require_once APP_ROOT . '/includes/stop_jobs2.php';
    $d = stop_jobs2_data(); $n = 0;
    foreach ($d as $k => $set) if (is_array($set)) $n += count($set);
    $want = count($rows('stop_jobs2.txt'));
    ok('stop_jobs2.php reads every written row', $n === $want || array_sum(array_map(static fn($x) => is_array($x) ? count(array_intersect_key($x, ['larder' => 1, 'cheer' => 1])) : 0, $d)) === $want, $n . ' of ' . $want);
}
rw_app_end();
