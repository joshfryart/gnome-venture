<?php
declare(strict_types=1);

/*
 * The shop as one screen: shelves down the left, at most 12 goods on the shelf you look at, a buy or sell card on tap. shop.php draws it with rw_on().
 *   shop5_leads_to($shop)       a shop that is no more (florist, kitchen, dyes) => the shop that has its things
 *   shop5_post(...)             saplings and dye pots; null = shop.php's own buying and selling
 *   shop5_shut($u, $itemId)     why this thing is not for sale yet ('' = it is); buying asks it too
 *   shop5_html($u, $shop, ...)  the page
 * The goods are shop_tile()s, so tapping, amounts and the basket are the ones of assets/site.js. Its shelf buttons show and hide tiles by data-cat.
 */
require_once __DIR__ . '/shop_tiles.php';

const SHOP5_PAGE = 12;

/** Tool tier => the region whose workshop makes it again. Tier 1 is always there. */
const SHOP5_WORKSHOPS = [2 => 'NA', 3 => 'CA', 4 => 'SA'];
const SHOP5_FAMILIES = ['leaf' => 'leaf', 'root' => 'roots', 'fruit' => 'fruit', 'healer' => 'healers', 'flower' => 'flowers'];
const SHOP5_SELL = ['produce' => ['🥕', 'Crops'], 'flower' => ['🌸', 'Flowers'], 'food' => ['🍲', 'Food'], 'forage' => ['🍄', 'Finds'], 'part' => ['🦴', 'Parts'],
    'tool' => ['🧰', 'Tools'], 'packet' => ['📦', 'Packets'], 'arrangement' => ['💐', 'Bunches']];
const SHOP5_GOODS = ['produce' => ['🥕', 'Crops'], 'flower' => ['🌸', 'Cut flowers'], 'food' => ['🍲', 'Food']] + SHOP5_SELL;

// ======================= What is for sale =======================

/** Twigg's id. */
function shop5_twigg(): int
{
    static $id = null;
    return $id ??= (int)q_val("SELECT id FROM shops WHERE slug = 'twigg-s-seed-emporium'");
}

/** The shop that took over the counter of one that is gone, 0 when it is still there. */
function shop5_leads_to(array $shop): int
{
    $twigg = q_one("SELECT id, location_id FROM shops WHERE slug = 'twigg-s-seed-emporium'");
    if (!$twigg) return 0;
    if ((string)$shop['shop_type'] === 'pets') return (int)$twigg['id'];
    if ((int)$shop['location_id'] !== (int)$twigg['location_id']) return 0;   // the counters of the villages stay
    return match ((string)$shop['shop_type']) {
        'florist', 'food' => (int)$twigg['id'],
        'dyes' => (int)q_val('SELECT id FROM shops WHERE slug = ?', [CURIO_SHOP]),
        default => 0,
    };
}

/** Does a mended workshop make tools of this tier? (tier 1 needs none) */
function shop5_tool_open(int $uid, int $tier): bool
{
    return $tier < 2 || !rw_fn('place_open') || place_open($uid, 'tools', (string)$tier);
}

/** Tier of a tool item, 0 for anything else. */
function shop5_tier_of(array $item): int
{
    return (string)$item['category'] === 'tool' ? max(1, (int)((json_decode((string)$item['effects'], true) ?: [])['tier'] ?? 1)) : 0;
}

/** "Build the workshop of Acornby": what brings back the tools of a tier. */
function shop5_tier_line(int $tier): string
{
    $slug = R5_SERVICE[SHOP5_WORKSHOPS[$tier]]['workshop'];
    return 'Build the workshop of ' . (string)q_val('SELECT name FROM locations WHERE slug = ?', [$slug]);
}

/** Why this item is not on a shelf yet, '' when it is. */
function shop5_shut(array $u, int $itemId): string
{
    $i = q_one('SELECT category, effects FROM items WHERE id = ?', [$itemId]);
    if (!$i) return '';
    if ($i['category'] === 'guide') return 'Guides are not sold. You get one when you reach a region.';
    $tier = shop5_tier_of($i);
    return !shop5_tool_open((int)$u['id'], $tier) ? 'Nobody makes those yet. ' . shop5_tier_line($tier) . ' first.' : '';
}

/**
 * The open rows of a shop's shelf and the seeds that are still closed: [rows, closed]. 'have' = what this gnome can buy today, 'back' = how much of it
 * comes from the back room. A tool that can be made is never sold out.
 */
function shop5_stock(array $u, array $shop): array
{
    require_once __DIR__ . '/seed_ladder.php';
    require_once __DIR__ . '/town_states.php';
    require_once __DIR__ . '/pfdeck.php';
    seed_ladder_ensure();
    $uid = (int)$u['id'];
    $rid = town_states_on() ? town_shop_region($shop) : 0;
    $rows = $closed = [];
    foreach (q('SELECT st.*, i.id AS iid, i.name, i.slug, i.category, i.description, i.rarity, i.effects, i.base_price, i.edible, p.id AS plant_id, p.slug AS plant,
                p.seasons AS plant_seasons, p.sleeps, p.perennial, p.xp_per_harvest, p.produce_item_id
                FROM shop_stock st JOIN items i ON i.id = st.item_id LEFT JOIN plants p ON p.seed_item_id = i.id WHERE st.shop_id = ? ORDER BY i.name', [$shop['id']])->fetchAll() as $r) {
        if ($r['category'] === 'guide' || (!pfd_gear_open($u) && pfd_gear_slug((string)$r['slug']))) continue;
        if ($r['plant_id'] && !seed_ladder_row_open($u, $r)) { $closed[] = $r; continue; }
        if ($rid > 0 && !town_far_ok($uid, $rid, (int)($r['min_town_state'] ?? 0))) continue;
        if ($t = shop5_tier_of($r)) {
            $type = (string)((json_decode((string)$r['effects'], true) ?: [])['tool'] ?? '');
            if (!shop5_tool_open($uid, $t) || $t < tool_tier($uid, $type)) continue;   // not made yet, or worse than the one in the satchel
            if ((int)$r['current_stock'] < 1) { q('UPDATE shop_stock SET current_stock = 1 WHERE id = ? AND current_stock < 1', [$r['id']]); $r['current_stock'] = 1; }
        }
        $r['back'] = max(town_states_on() ? town_backroom_left($u, (int)$r['id']) : 0, seed_ladder_drawer_left($u, (int)$r['id']));
        $r['have'] = max(0, (int)$r['current_stock']) + $r['back'];
        $rows[] = $r;
    }
    return [$rows, $closed];
}

// ======================= Shelves =======================

/** [shelf key, icon, name, part] of a thing on sale. The part is what a shelf that is too full is split by. */
function shop5_shelf_of(array $r): array
{
    if ($r['plant_id'] && ($c = plant5((string)$r['plant']))) {
        if ($c['family'] === 'flower') return ['flowers', '🌸', 'Flowers', shop5_region($c['home'])];
        return ['seed-' . strtolower($c['home']), '🌱', $c['home'] === 'ALL' ? 'Everyday' : shop5_region($c['home']), SHOP5_FAMILIES[$c['family']] ?? ''];
    }
    $fx = json_decode((string)$r['effects'], true) ?: [];
    if ($r['category'] === 'tool') return in_array($fx['tool'] ?? '', GATHER_TOOLS, true) ? ['trail', '🎒', 'Trail kit', TOOL_TIERS[shop5_tier_of($r)]] : ['tools', '🧰', 'Tools', TOOL_TIERS[shop5_tier_of($r)]];
    if (in_array($r['category'], ['soil', 'mulch'], true) || in_array($r['slug'], ['cardboard-sheet', 'mulberry-leaf'], true)) return ['soil', '🪱', 'Soil', ''];
    if ($r['category'] === 'supply') return ['tonics', '🧪', 'Tonics', ''];
    if ($r['category'] === 'decor') {
        $type = (string)($fx['decor']['type'] ?? '');
        if (in_array($type, ['path', 'fence', 'hedge'], true)) return ['edges', '🧱', 'Fences', ''];
        return in_array($type, ['tree', 'water'], true) ? ['trees', '🌳', 'Trees', ''] : ['decor', '🏮', 'Ornaments', ''];
    }
    [$icon, $name] = SHOP5_GOODS[$r['category']] ?? ['📦', 'More'];
    return ['c-' . $r['category'], $icon, $name, ''];
}

/** "Maplewold", "Rainroot": the short name of a region for a shelf. */
function shop5_region(string $code): string
{
    return $code === 'ALL' ? 'Everyday' : explode(' ', (string)preg_replace('/^The /i', '', crops5_region_name($code)))[0];
}

/**
 * Tiles on shelves of at most 12: [key => ['icon', 'name', 'sub', 'group', 'tiles' => [html]]]. $goods = [[shelf key, icon, name, part, item name, tile html]] in shelf order.
 * A shelf with more is split between its parts, or by the alphabet.
 */
function shop5_shelves(array $goods): array
{
    $by = $out = [];
    foreach ($goods as $g) $by[$g[0]][] = $g;
    foreach ($by as $key => $list) {
        $pages = [];
        if (count($list) <= SHOP5_PAGE) $pages[] = ['', $list];
        else {
            $parts = [];
            foreach ($list as $g) $parts[$g[3]][] = $g;
            foreach ($parts as $part => $some) {
                $last = count($pages) - 1;
                if (count($some) > SHOP5_PAGE) {
                    usort($some, fn($a, $b) => strcmp($a[4], $b[4]));
                    foreach (array_chunk($some, SHOP5_PAGE) as $c) $pages[] = [mb_substr($c[0][4], 0, 3) . ' to ' . mb_substr(end($c)[4], 0, 3), $c];
                } elseif ($last >= 0 && count($pages[$last][1]) + count($some) <= SHOP5_PAGE) {
                    $pages[$last] = [trim($pages[$last][0] . ', ' . $part, ', '), array_merge($pages[$last][1], $some)];
                } else $pages[] = [(string)$part, $some];
            }
        }
        foreach ($pages as $n => [$sub, $some]) {
            $out[$key . ($n ? '-' . ($n + 1) : '')] = ['icon' => $list[0][1], 'name' => $list[0][2], 'sub' => $sub, 'group' => $key, 'tiles' => array_column($some, 5)];
        }
    }
    return $out;
}

/** The closed shelves: [lines under a shelf by its group, outlined places in the column as [name, line]]. */
function shop5_closed(array $u, array $shop, array $closed, bool $tools): array
{
    $uid = (int)$u['id'];
    $under = $side = $by = [];
    foreach ($closed as $r) if ($c = plant5((string)$r['plant'])) {
        $home = $c['home'];
        if ($home !== 'ALL' && !mend_region_open($uid, $home)) { $side[$home] = [shop5_region($home), 'Reach it first']; continue; }
        $by[$c['family'] === 'flower' ? 'flowers' : 'seed-' . strtolower($home)][] = [['repair' => 0, 'start' => 0, 'late' => 1][$c['opens']] * 100 + $c['order'], (string)$r['plant']];
    }
    foreach ($by as $key => $list) {
        sort($list);
        $under[$key] = count($list) . ' more. Next: ' . lcfirst(crop5_unlock_line($list[0][1]));
    }
    $side = array_slice(array_replace(array_intersect_key(array_flip(R5), $side), $side), 0, 1);   // only the next region
    if ($tools) foreach (SHOP5_WORKSHOPS as $tier => $code) if (!shop5_tool_open($uid, $tier)) {
        $under['tools'] = $under['trail'] = TOOL_TIERS[$tier] . ' tools: ' . lcfirst(shop5_tier_line($tier));
        break;
    }
    return [$under, $side];
}

// ======================= Tiles =======================

function shop5_tag(string $s, string $cls = '', string $title = ''): string
{
    return '<span class="tag' . ($cls !== '' ? ' ' . $cls : '') . '"' . ($title !== '' ? ' title="' . e($title) . '"' : '') . '>' . $s . '</span>';
}

/** What a seed does: [chip on the tile, tags in the card, lines in the card, the item it grows]. */
function shop5_seed_facts(array $u, array $r): array
{
    require_once __DIR__ . '/garden_fx.php';
    $c = plant5((string)$r['plant']);
    $off = plant_season_state(['seasons' => (string)$r['plant_seasons']], gclock_my_date()) === 'off';
    $n = (int)$r['sleeps'] + ($off ? 1 : 0);
    $sleeps = $n . ($n === 1 ? ' sleep' : ' sleeps');
    $crop = q_one('SELECT * FROM items WHERE id = ?', [(int)$r['produce_item_id']]);
    $tags = [shop5_tag('🌙 ' . $sleeps, $off ? 'down' : '', 'Sleeps until it is ripe'), shop5_tag('⭐ ' . (int)$r['xp_per_harvest'] . ' XP')];
    if ($crop) $tags[] = shop5_tag('💰 sells for ' . number_format(sell_price($crop, $u)) . ' each');
    if ((int)$r['perennial']) $tags[] = shop5_tag('🔄 crops again');
    $line = $off ? '<p class="help">🍂 Off season: one sleep more.</p>' : '';
    if ($c && isset(CROP5_TRAITS[$c['home']])) $line .= '<p class="help"><b>' . e(CROP5_TRAITS[$c['home']][0]) . ':</b> ' . e(CROP5_TRAITS[$c['home']][1]) . '.</p>';
    return [$sleeps, $tags, $line, $crop];
}

function shop5_buy_tile(array $u, array $shop, array $r, array $ctx): string
{
    require_once __DIR__ . '/wearables.php';
    $sid = (int)$shop['id'];
    $iid = (int)$r['iid'];
    $item = ['id' => $iid] + $r;
    $fromBack = (int)$r['current_stock'] < 1 && $r['back'] > 0;
    $price = shop_price($u, $fromBack ? town_backroom_price(town_backroom_row((int)$r['id'])) : (int)$r['current_price'], $sid, $iid);
    $backPrice = $r['back'] > 0 && !$fromBack ? shop_price($u, town_backroom_price(town_backroom_row((int)$r['id'])), $sid, $iid) : $price;
    $chip = $line = $icon = '';
    $tags = [];
    if ($r['plant_id']) {
        [$chip, $tags, $line, $crop] = shop5_seed_facts($u, $r);
        if ($crop) $icon = item_icon($crop, 'lg', '-');   // the packet says what will grow
    }
    $own = $ctx['owned'][$iid] ?? 0;
    $need = pfd_belt_level_need((string)$r['slug']);
    $why = $need > (int)$u['level'] ? 'Needs gnome level ' . $need . '.' : wear_shop_block($u, (string)$r['slug']);
    $gone = $r['have'] < 1;
    $fx = mark_flag_fx((int)$u['id'], 'shop_item', ['u' => $u, 'shop' => $shop, 'stock' => $r, 'item_id' => $iid, 'owned' => $own, 'region' => $ctx['region']]);
    $info = $line . ($own ? '<p class="help">👜 You have ' . $own . '.</p>' : '') . ($why ? '<p class="help">🔒 ' . e($why) . '</p>' : '')
        . ($gone ? '<p class="help">Sold out. New stock comes in the morning.</p>' : '') . ($backPrice !== $price ? '<p class="help">🚪 ' . (int)$r['back'] . ' of them from the back room, at ' . money($backPrice) . ' each.</p>' : '')
        . implode('', $fx['line']);
    $tile = shop_tile(['id' => (int)$r['id'], 'item' => $item, 'icon' => $icon, 'piece' => shop5_wear_piece((string)$r['slug']), 'price' => $price, 'max' => (int)$r['have'],
        'mini' => trim(shop_mini(market_buy_chip($iid)) . ' ' . $chip), 'tags' => array_merge($tags, $fx['tag']), 'info' => $info, 'dim' => $gone || $why, 'offNote' => $why ? 'Locked' : ($gone ? 'Sold out' : ''),
        'mode' => 'buy', 'action' => $ctx['action'], 'open' => $ctx['open'] && !$why, 'basket' => true, 'coins' => $ctx['open'] ? $ctx['coins'] : null]);
    return ($_GET['want'] ?? '') === (string)$r['slug'] ? str_replace('class="btile stile itmcell', 'class="btile stile itmcell is-want', $tile) : $tile;   // the thing a mending sheet sent them for
}

/** The puzzle piece a wearable gives, for its card. */
function shop5_wear_piece(string $slug): string
{
    $file = 'assets/img/wearpiece/' . preg_replace('/-(lined|fine)$/', '', $slug) . '.png';
    if (!($wp = wear_parse($slug)) || !is_file(APP_ROOT . '/' . $file)) return '';
    $c = wear_defs()[$wp[0]]['cuts'][$wp[1]];
    return '<figure class="spiece"><img src="' . e(url($file)) . '" width="132" height="92" alt="" loading="lazy"><figcaption><span class="spk">Puzzle piece it gives</span> <b class="spn">' . e($c[0])
        . '</b> <span class="spv">' . e(ucfirst($c[1])) . ' ' . (int)$c[2] . '</span></figcaption></figure>';
}

/** Young plants from seeds of the crops this gnome has mastered. */
function shop5_saplings(array $u, array $ctx): array
{
    require_once __DIR__ . '/trade.php';
    $left = saplings_left_today($u);
    $energy = (int)setting('sapling_energy');
    $out = [];
    foreach (mastered_plants((int)$u['id']) as $p) {
        $item = q_one('SELECT * FROM items WHERE id = ?', [sapling_item($p)]);
        $why = $left < 1 ? 'No more today' : ((int)$p['seeds'] < 1 ? 'No seed' : '');
        $form = $why !== '' || !$ctx['open'] ? '<p class="sown">' . ($why === 'No seed' ? 'You need 1 × ' . e((string)$p['seed_name']) . '.' : 'Twigg can raise more after you sleep.') . '</p>'
            : '<form method="post" class="confirmform" action="' . e($ctx['action']) . '">' . csrf_field() . '<input type="hidden" name="do" value="sapling"><input type="hidden" name="plant_id" value="' . (int)$p['id'] . '">'
                . '<p class="sline"><b>1 seed and ⚡' . $energy . '</b> · ' . $left . ' more today</p><button class="btn sgo">Raise it</button></form>';
        $out[] = ['saplings', '🌳', 'Saplings', '', (string)$p['name'], shop_tile(['id' => (int)$p['id'], 'item' => ['description' => 'A head start: it goes into the bed ' . (int)setting('sapling_head_start') . '% grown.'] + $item,
            'price' => 0, 'max' => 1, 'mini' => $why === '' ? '⚡' . $energy : '', 'dim' => $why !== '', 'offNote' => $why, 'info' => $form, 'action' => ''])];
    }
    return $out;
}

/** The Curio Cabinet and the dye pots of the Hedge & Hearth. */
function shop5_curios(array $u, array $ctx): array
{
    $uid = (int)$u['id'];
    $out = [];
    foreach (curio_stock($uid) as $r) {
        $sold = $r['left'] < 1;
        $appeal = '🌼+' . (int)$r['def']['appeal'];
        $out[] = ['curios', '🗝️', 'Curios', '', (string)$r['item']['name'], sink_tile(['id' => (int)$r['item']['id'], 'item' => $r['item'], 'price' => (int)$r['price'], 'action' => $ctx['action'], 'do' => 'sink_curio',
            'fields' => ['slug' => $r['item']['slug']], 'open' => $ctx['open'] && !$sold, 'dim' => $sold, 'coins' => $ctx['open'] ? $ctx['coins'] : null, 'badge' => $sold ? '✔' : '', 'badgeTitle' => 'Bought',
            'note' => $sold ? 'Bought. The cabinet changes every 7 sleeps.' : '', 'offNote' => $sold ? 'Bought' : '', 'mini' => $appeal, 'tags' => [shop5_tag($appeal . ' appeal'), shop5_tag((int)$r['def']['w'] . '×' . (int)$r['def']['h'])]])];
    }
    $own = array_fill_keys(q("SELECT ref FROM sink_owned WHERE user_id = ? AND kind = 'dye'", [$uid])->fetchAll(PDO::FETCH_COLUMN), true);
    foreach (['hat' => ['🎩', 'Hat dyes'], 'beard' => ['🧔', 'Beard dyes']] as $part => [$icon, $name]) foreach (DYES[$part] as $tier => $pots) foreach ($pots as $color => $label) {
        $have = isset($own[$part . ':' . $color]);
        $out[] = ['dye-' . $part, $icon, $name, '', $label, sink_tile(['id' => 0, 'item' => ['id' => 0, 'slug' => '', 'name' => $label, 'category' => 'other', 'description' => 'Buy the pot once and the colour is yours. Put it on in My Gnome.', 'rarity' => [1 => 1, 2 => 30, 3 => 60][$tier]],
            'price' => dye_price($tier), 'action' => $ctx['action'], 'do' => 'sink_dye', 'fields' => ['part' => $part, 'color' => $color], 'open' => $ctx['open'] && !$have, 'dim' => $have, 'coins' => $ctx['open'] ? $ctx['coins'] : null,
            'badge' => $have ? '✔' : '', 'badgeTitle' => 'Yours', 'note' => $have ? 'Yours. Put it on in My Gnome.' : '', 'offNote' => $have ? 'Yours' : '', 'icon' => dye_swatch($color, 26)])];
    }
    return $out;
}

/** Everything the satchel holds that a shop buys. */
function shop5_sellable(array $u, array $shop, array $ctx): array
{
    $in = "'" . implode("','", array_diff(array_keys(SHOP5_SELL), function_exists('sell_tool_ok') ? [] : ['tool'])) . "'";
    $bonus = shop_sell_bonus((int)$u['id'], (int)$shop['id']);
    $order = array_flip(array_keys(SHOP5_SELL));
    $out = [];
    foreach (q("SELECT i.*, ui.qty FROM user_items ui JOIN items i ON i.id = ui.item_id WHERE ui.user_id = ? AND ui.qty > 0 AND i.category IN ($in) ORDER BY i.name", [$u['id']])->fetchAll() as $i) {
        $max = (int)$i['qty'];
        if ($i['category'] === 'tool' && !sell_tool_ok((int)$u['id'], $i, $max) && (--$max < 1 || !sell_tool_ok((int)$u['id'], $i, $max))) continue;   // the best one stays
        $price = sell_price_with_bonus($i, $u, $bonus, (int)$shop['id']);
        $chip = market_chip($i);
        [$icon, $name] = SHOP5_SELL[$i['category']];
        $out[] = ['c-' . $i['category'], $icon, $name, '', (string)$i['name'], shop_tile(['id' => (int)$i['id'], 'item' => $i, 'price' => $price, 'max' => $max, 'mini' => shop_mini($chip), 'tags' => shop_mini($chip) !== '' ? [$chip] : [],
            'info' => '<p class="help">👜 You have ' . (int)$i['qty'] . '.</p>', 'badge' => (string)(int)$i['qty'], 'mode' => 'sell', 'qtyDefault' => $max, 'action' => $ctx['action'], 'open' => $ctx['open'], 'basket' => true]),
            $order[$i['category']], $i['category'] === 'produce' ? $price * (int)$i['qty'] : 0];
    }
    usort($out, fn($a, $b) => [$a[6], $a[4]] <=> [$b[6], $b[4]]);
    return $out;
}

/** Everything on the shelves, in shelf order: seeds (everyday, then the newest region first), flowers, soil, tonics, tools, the rest. */
function shop5_goods(array $u, array $shop, array $rows, array $ctx): array
{
    $rank = array_flip(['seed-all', 'seed-sa', 'seed-cb', 'seed-ca', 'seed-nwe', 'seed-na', 'flowers', 'soil', 'tools', 'trail', 'tonics', 'edges', 'trees', 'decor']);
    $fam = array_flip(array_keys(SHOP5_FAMILIES));
    $out = [];
    foreach ($rows as $r) {
        $c = $r['plant_id'] ? plant5((string)$r['plant']) : null;
        $s = shop5_shelf_of($r);
        $sort = $c ? [$c['family'] === 'flower' ? rw_tier($c['home']) : 0, $c['order']] : [shop5_tier_of($r), 0];
        $out[] = [...$s, (string)$r['name'], shop5_buy_tile($u, $shop, $r, $ctx), [$rank[$s[0]] ?? 99, ...$sort, (string)$r['name']]];
    }
    usort($out, fn($a, $b) => $a[6] <=> $b[6]);
    if ((int)$shop['id'] === shop5_twigg()) $out = array_merge($out, shop5_saplings($u, $ctx));
    if (sink_shop_kind($shop) === 'curio') $out = array_merge($out, shop5_curios($u, $ctx));
    return $out;
}

// ======================= The page =======================

/** Saplings and the dye pots. Null = not one of these. */
function shop5_post(array $u, array $shop, string $do, bool $reachable): ?array
{
    if ($do === 'sapling' && (int)$shop['id'] === shop5_twigg()) {
        if (!staff_on_duty((int)$shop['id'])) return [false, 'Nobody is at the counter right now.'];
        require_once __DIR__ . '/trade.php';
        refresh_energy($u);
        $r = raise_sapling($u, (int)($_POST['plant_id'] ?? 0));
        return $r[0] ? [true, '🌱 Up it comes: a sapling for your garden.'] : $r;
    }
    if ($do === 'sink_dye' && sink_shop_kind($shop) === 'curio') {
        $pot = q_one('SELECT * FROM shops WHERE slug = ?', [DYE_SHOP]);
        return $pot ? sink_shop_post($u, ['id' => $shop['id']] + $pot, $do, $reachable) : [false, 'No dye today.'];   // the pots stand on this counter now
    }
    return null;
}

/** The shelf asked for in the address, as it goes back into it. */
function shop5_shelf_q(): string
{
    $s = is_string($_GET['shelf'] ?? null) ? $_GET['shelf'] : '';
    return preg_match('/^[a-z0-9-]{1,24}$/', $s) ? '&shelf=' . $s : '';
}

/** Why nothing can be bought or sold now, with a way on: [line, link, button], null when the shop is open. */
function shop5_notice(array $u, array $shop, bool $reachable, array $staff): ?array
{
    if (!$reachable) {
        $town = (string)q_val('SELECT name FROM locations WHERE id = ?', [(int)$shop['location_id']]);
        return ['You are not in ' . $town . '. Look all you like.', 'world.php', 'To the map'];
    }
    if ($why = gclock_closed_reason($u, $shop)) return [$why, 'gnome.php', 'To your hovel'];
    return $staff ? null : ['Nobody is at the counter right now.', 'gnome.php', 'To your hovel'];
}

function shop5_head(array $u, array $shop, array $staff, bool $sell, string $right): string
{
    $sid = (int)$shop['id'];
    $face = '';
    if ($n = $staff[0] ?? null) {
        require_once __DIR__ . '/friends.php';
        $n = q_one('SELECT * FROM npcs WHERE id = ?', [(int)$n['id']]);
        $face = '<a class="sh5-face" href="' . e(url('villagers.php?id=' . (int)$n['id'])) . '" aria-label="Talk to ' . e((string)$n['name']) . '">' . npc_portrait($n) . '</a>';
    }
    $tab = fn(string $q, string $t, bool $on): string => '<a class="' . ($on ? 'on' : '') . '"' . ($on ? ' aria-current="page"' : '') . ' href="' . e(url('shop.php?id=' . $sid . $q)) . '">' . $t . '</a>';
    return '<header class="sh5-head">' . $face . '<h1>' . e((string)$shop['name']) . ($staff ? '<small>' . e((string)$staff[0]['name']) . '</small>' : '') . '</h1>'
        . '<nav class="sh5-tabs" aria-label="Buy or sell">' . $tab('', 'Buy', !$sell) . $tab('&tab=sell', 'Sell', $sell) . '</nav>' . $right
        . '<b class="sh5-purse mycoins" data-coins="' . (int)$u['coins'] . '" aria-label="' . (int)$u['coins'] . ' ' . e(setting('currency_name')) . '">' . number_format((int)$u['coins']) . '<i class="itm__pet" aria-hidden="true"></i></b></header>';
}

/** The whole screen. $u must be fresh (coins). */
function shop5_html(array $u, array $shop, bool $sell, bool $reachable, array $staff, array $owned): string
{
    $sid = (int)$shop['id'];
    $note = shop5_notice($u, $shop, $reachable, $staff);
    $base = 'shop.php?id=' . $sid . ($sell ? '&tab=sell' : '');
    $ctx = ['open' => !$note, 'coins' => (int)$u['coins'], 'owned' => $owned, 'action' => url($base), 'region' => ''];
    $under = $side = [];
    $right = '';
    if ($sell) {
        $goods = shop5_sellable($u, $shop, $ctx);
        $crops = array_sum(array_column($goods, 7));
        if ($crops && $ctx['open']) $right = '<form method="post" class="sh5-all" action="' . e($ctx['action']) . '" data-confirm="Sell every crop in your satchel for about ' . number_format($crops) . ' ' . e(setting('currency_name')) . '?">' . csrf_field()
            . '<input type="hidden" name="do" value="sell_crops"><button class="btn">Sell all crops</button></form>';
    } else {
        require_once __DIR__ . '/stop_mark_flags.php';
        if (mark_hooks_on()) $ctx['region'] = mkf_here_region($u);
        [$rows, $closed] = shop5_stock($u, $shop);
        $goods = shop5_goods($u, $shop, $rows, $ctx);
        [$under, $side] = shop5_closed($u, $shop, $closed, $sid === shop5_twigg());
    }
    $shelves = shop5_shelves($goods);
    $on = substr(shop5_shelf_q(), 7);
    $want = !$sell && is_scalar($_GET['want'] ?? null) ? (int)q_val('SELECT id FROM shop_stock WHERE shop_id = ? AND item_id = ?', [$sid, (int)$_GET['want']]) : 0;   // somebody sent the gnome for this one: its shelf is open and it has a ring
    if ($want > 0) foreach ($shelves as $key => &$s) foreach ($s['tiles'] as &$t) if (str_contains($t, ' data-id="' . $want . '"')) { $on = (string)$key; $t = preg_replace('/itmcell/', 'itmcell sh5-want', $t, 1); }
    unset($s, $t);
    if ($on === '' && isset($_GET['want'])) foreach ($shelves as $key => $s) if (str_contains(implode('', $s['tiles']), 'itmcell is-want')) $on = (string)$key;
    if (!isset($shelves[$on])) $on = (string)array_key_first($shelves);

    $nav = $tiles = $lines = '';
    $shut = '';
    foreach ($side as [$name, $line]) $shut .= '<p class="sh5-shut"><i aria-hidden="true">🔒</i><span>' . e($name) . '<small>' . e($line) . '</small></span></p>';
    foreach ($shelves as $key => $s) {
        if ($shut !== '' && !str_starts_with($key, 'seed-')) { $nav .= $shut; $shut = ''; }   // the next region stands with the seeds
        $cls = $key === $on ? '' : ' catoff';
        $nav .= '<button type="button" data-cat="' . e($key) . '"' . ($cls === '' ? ' class="on"' : '') . '><i aria-hidden="true">' . $s['icon'] . '</i><span>' . e($s['name']) . ($s['sub'] !== '' ? '<small>' . e($s['sub']) . '</small>' : '') . '</span></button>';
        $act = e(url($base . '&shelf=' . $key));   // back to the same shelf afterwards
        foreach ($s['tiles'] as $t) $tiles .= preg_replace('/class="btile stile itmcell([^"]*)" data-cat="[^"]*"/', 'class="btile stile itmcell$1' . $cls . '" data-cat="' . e($key) . '"', str_replace('action="' . e($ctx['action']) . '"', 'action="' . $act . '"', $t), 1);
        if (isset($under[$s['group']])) $lines .= '<p class="btile sh5-more' . $cls . '" data-cat="' . e($key) . '"><i aria-hidden="true">🔒</i> ' . e($under[$s['group']]) . '</p>';
    }
    $nav .= $shut;

    $h = '<section class="sh5' . ($sell ? ' sh5--sell' : '') . '">' . shop5_head($u, $shop, $staff, $sell, $right);
    if ($note) $h .= '<p class="sh5-note">' . e($note[0]) . ' <a class="btn small" href="' . e(url($note[1])) . '">' . e($note[2]) . '</a></p>';
    if (!$shelves) {
        return $h . '<div class="sh5-none"><p>' . ($sell ? 'Your satchel holds nothing to sell. Pick something ripe first.' : 'The shelves are bare. New stock comes every morning.') . '</p><a class="btn" href="' . e(url('garden.php')) . '">To the garden</a></div></section>';
    }
    return $h . '<div class="shopwrap sh5-room"><nav class="shopcats sh5-shelves" data-first="1" aria-label="Shelves">' . $nav . '</nav>'
        . '<div class="sh5-main"><div class="itms">' . $tiles . '</div>' . $lines . ($ctx['open'] ? shop_basket_html($sell ? 'sell' : 'buy', $ctx['action']) : '') . '</div></div></section>';
}
