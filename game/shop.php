<?php
declare(strict_types=1);
require __DIR__ . '/includes/bootstrap.php';
require_once __DIR__ . '/includes/scene.php';   // v2.0.46
require_once __DIR__ . '/includes/garden_logic.php';
require_once __DIR__ . '/includes/adventure.php';
require_once __DIR__ . '/includes/items.php';
require_once __DIR__ . '/includes/shop_tiles.php';
$u = require_login();

$shop = q_one('SELECT * FROM shops WHERE id = ? AND open = 1', [(int)($_GET['id'] ?? 0)]);
if ($shop) { require_once __DIR__ . '/includes/wearables.php'; if (wear_shop_hidden($shop, $u)) $shop = null; }   // the regional outfitter: only where the wearables are switched on
if (!$shop) {
    if (active_expedition((int)$u['id'])) {   // v0.9.1a: say why, while walking
        flash('You’re on the road; shops wait until you arrive.', 'err');
        redirect('adventure.php');
    }
    flash('That shop doesn’t exist or is closed.', 'err');
    redirect('world.php');
}
if (rw_on()) {   // one counter each for seeds and for the home: the small shops around them are gone
    require_once __DIR__ . '/includes/shop5.php';
    if ($to = shop5_leads_to($shop)) redirect('shop.php?id=' . $to);
}
$sid = (int)$shop['id'];
$tab = ($_GET['tab'] ?? '') === 'sell' ? 'sell' : 'buy';   // v0.7.61: Buy and Sell tabs, each with a basket
$shopTown = $shop['location_id'] ? q_one('SELECT id, name, region FROM locations WHERE id = ?', [$shop['location_id']]) : null;
$reachable = shop_reachable($u, $shop);
$isPets = ($shop['shop_type'] ?? '') === 'pets';   // 2.2.x: the Cat Fish pet shops (includes/catfish_pets.php)
if ($isPets) { require_once __DIR__ . '/includes/catfish.php'; $GLOBALS['gv_catfish_css'] = true; }

if (is_post()) {
    csrf_check();
    $do = (string)($_POST['do'] ?? '');
    $shelf = rw_on() ? shop5_shelf_q() : '';
    if (rw_on() && ($r5 = shop5_post($u, $shop, $do, $reachable))) {
        flash($r5[1], $r5[0] ? 'ok' : 'err');
        redirect('shop.php?id=' . $sid . $shelf);
    }
    if (str_starts_with($do, 'flo_')) {   // v0.9.9: volunteering at a florist
        require_once __DIR__ . '/includes/flowers.php';
        refresh_energy($u);
        [$ok, $msg] = florist_post($u, $shop, $do);
        flash($msg, $ok ? 'ok' : 'err');
        redirect('shop.php?id=' . $sid . '#volunteer');
    }
    if ($isPets && str_starts_with($do, 'pet_')) {   // 2.2.x: buying a room thing
        [$ok, $msg] = petshop_post($u, $shop, $do, $reachable);
        flash($msg, $ok ? 'ok' : 'err');
        redirect('shop.php?id=' . $sid);
    }
    if ($isPets) { flash('This shop does not sell that.', 'err'); redirect('shop.php?id=' . $sid); }
    if (str_starts_with($do, 'sink_')) {   // v0.9.7: the Curio Cabinet and the Dye Pot
        [$ok, $msg] = sink_shop_post($u, $shop, $do, $reachable);
        flash($msg, $ok ? 'ok' : 'err');
        redirect('shop.php?id=' . $sid . $shelf);
    }
    if ($do === 'sell_crops') {   // Sell all crops: every produce stack, through the normal per-item checks
        if (!$reachable) { flash('You need to be in ' . ($shopTown['name'] ?? 'that town') . ' to shop here.', 'err'); }
        elseif (!staff_on_duty($sid)) { flash('Nobody is at the counter right now.', 'err'); }
        else {
            $n = 0; $earned = 0; $errs = [];
            foreach (q("SELECT ui.item_id, ui.qty FROM user_items ui JOIN items i ON i.id = ui.item_id WHERE ui.user_id = ? AND ui.qty > 0 AND i.category = 'produce' ORDER BY i.name", [$u['id']])->fetchAll() as $r) {
                [$ok, $msg, $total] = sell_to_shop($u, (int)$r['item_id'], (int)$r['qty'], $sid) + [2 => 0];
                if ($ok) { $n += (int)$r['qty']; $earned += $total; } else $errs[] = $msg;
            }
            if ($n) flash('💰 You sell all your crops: ' . number_format($n) . ' items for ' . number_format($earned) . ' ' . setting('currency_name') . '.');
            elseif (!$errs) flash('You have no crops to sell.', 'err');
            foreach (array_unique($errs) as $m) flash($m, 'err');
        }
        redirect('shop.php?id=' . $sid . '&tab=sell');
    }
    if ($do === 'sl_order' && setting('seed_ladder_open') === '1') {   // 2.8.100 the seed ladder: a special order of a seed not on this gnome's shelf yet
        require_once __DIR__ . '/includes/seed_ladder.php';
        $slStock = (int)($_POST['stock'] ?? 0);
        [$ok, $msg] = (int)q_val('SELECT shop_id FROM shop_stock WHERE id = ?', [$slStock]) === $sid ? seed_ladder_order($u, $slStock) : [false, 'That isn’t sold here.'];
        flash($msg, $ok ? 'ok' : 'err');
        redirect('shop.php?id=' . $sid);
    }
    $want = [];
    foreach ((array)($_POST['qty'] ?? []) as $id => $n) {
        if ((int)$id > 0 && (int)$n > 0) $want[(int)$id] = min(999, (int)$n);
    }
    $want = array_slice($want, 0, 200, true);
    if (!$reachable) {
        flash('You need to be in ' . ($shopTown['name'] ?? 'that town') . ' to shop here.', 'err');
    } elseif (!$want) {
        flash('Your basket is empty. Tap something, then choose how many.', 'err');
    } elseif (!staff_on_duty($sid)) {
        flash('Nobody is at the counter right now.', 'err');
    } elseif ($do === 'buy') {
        $got = []; $spent = 0; $errs = [];
        foreach ($want as $stockId => $n) {
            $row = q_one('SELECT shop_id, item_id FROM shop_stock WHERE id = ?', [$stockId]);
            if ((int)($row['shop_id'] ?? 0) !== $sid) { $errs[] = 'Something in your basket isn’t sold here.'; continue; }
            if (rw_on() && ($why = shop5_shut($u, (int)$row['item_id'])) !== '') { $errs[] = $why; continue; }
            [$ok, $msg, $cost, $name] = buy_from_shop($u, $stockId, $n) + [2 => 0, 3 => ''];
            if ($ok) { $got[] = $n . ' × ' . $name; $spent += $cost; }
            else { $errs[] = $msg; if (str_contains($msg, 'afford')) break; }
        }
        if ($got) flash('🛒 You buy ' . implode(', ', $got) . ' for ' . number_format($spent) . ' ' . setting('currency_name') . '.');
        foreach (array_unique($errs) as $m) flash($m, 'err');
    } elseif ($do === 'sell') {
        $got = []; $earned = 0; $errs = [];
        foreach ($want as $itemId => $n) {
            [$ok, $msg, $total, $name] = sell_to_shop($u, $itemId, $n, $sid) + [2 => 0, 3 => ''];
            if ($ok) { $got[] = $n . ' × ' . $name; $earned += $total; }
            else $errs[] = $msg;
        }
        if ($got) flash('💰 You sell ' . implode(', ', $got) . ' for ' . number_format($earned) . ' ' . setting('currency_name') . '.');
        foreach (array_unique($errs) as $m) flash($m, 'err');
    }
    redirect('shop.php?id=' . $sid . ($tab === 'sell' || $do === 'sell' ? '&tab=sell' : '') . $shelf);
}

shop_restock($sid);
$staff = staff_on_duty($sid);
require_once __DIR__ . '/includes/folk_list.php';
npc_meet((int)$u['id'], array_column($staff, 'id'));   // v0.7.69: you've met whoever is at the counter
$known = known_plants($u);
require_once __DIR__ . '/includes/friends.php';
$friendOff = friend_discount((int)$u['id'], $sid);
$readGuides = array_fill_keys(q('SELECT guide_key FROM user_guides WHERE user_id = ?', [$u['id']])->fetchAll(PDO::FETCH_COLUMN), true);
$owned = [];
foreach (q('SELECT item_id, qty FROM user_items WHERE user_id = ? AND qty > 0', [$u['id']])->fetchAll() as $r) $owned[(int)$r['item_id']] = (int)$r['qty'];
$IL = item_lookups();
$fresh = (int)q_val('SELECT coins FROM users WHERE id = ?', [$u['id']]);
$open = $reachable && $staff;

page_header($shop['name']);
if (rw_on()) {
    echo shop5_html(['coins' => $fresh] + $u, $shop, $tab === 'sell', $reachable, $staff, $owned);
    page_footer();
    exit;
}
?>
<p class="crumbs">🌍 <a href="<?= e(url('world.php?tab=markets')) ?>">Shops</a> › <b><?= e($shop['name']) ?></b><?= $shopTown ? ' <span class="muted">in ' . e($shopTown['name']) . '</span>' : '' ?></p>
<?php if ($isPets) { echo petshop_page_html($u, $shop, $reachable); page_footer(); exit; }   // 2.2.x: banner, keeper and the five room things instead of the stock tabs
require_once __DIR__ . '/includes/place_ui.php';   // v2.0.65: the shop gets the same place header as the stops (interior art, kind, name, its line)
$shopKind = ['seeds' => 'Seed shop', 'food' => 'Kitchen', 'decor' => 'Home & curios', 'dyes' => 'Dye shop', 'florist' => 'Florist'][(string)($shop['shop_type'] ?? '')] ?? 'Shop';
$shopArt = scene_shop_key($shop); ?>
<?= place_header_html($shopArt !== '' ? 'shop-' . $shopArt . '.png' : '', 'Inside ' . $shop['name'], $shopKind . ($shopTown ? ' · ' . $shopTown['name'] : ''), (string)$shop['name'], (string)$shop['description']) ?>
<p class="status shopintro">
  <?= $staff ? '🧑‍🌾 At the counter: ' . implode(', ', array_map(fn($n) => '<a href="' . e(url('villagers.php?id=' . (int)$n['id'])) . '">' . e($n['name']) . '</a> the ' . e(strtolower($n['personality']) . ' ' . strtolower($n['species'])), $staff)) . ' <span class="muted">(tap a name to chat)</span>' : '🚪 Nobody is on shift. Come back later.' ?>
  · You have <b class="mycoins" data-coins="<?= $fresh ?>"><?= money($fresh) ?></b>
</p>
<?php if (setting('town_states_open') === '1') { require_once __DIR__ . '/includes/town_states.php'; echo town_shop_line_html($u, $shop); }   // 2.8.100 town states: line 3 (Run low / Mending / Thriving) ?>

<?php if (!$reachable): ?>
  <div class="flash err">🧭 This shop is in <b><?= e($shopTown['name'] ?? '?') ?></b> (<?= e((string)($shopTown['region'] ?? '')) ?>). You can look at the shelves, but you need to be there to buy or sell. <a href="<?= e(url('world.php')) ?>">Where to next →</a></div>
<?php endif; ?>

<?php   // v0.9.7: special panels (Curio Cabinet at the Hedge & Hearth; the Dye Pot has only its pots)
echo sink_shop_panel($u, $shop, $open);
if (sink_shop_kind($shop) === 'dye') { page_footer(); exit; }
if (($shop['shop_type'] ?? '') === 'florist') { require_once __DIR__ . '/includes/flowers.php'; echo florist_panel($u, $shop, (bool)$open); }   // v0.9.9
?>
<nav class="tabs">
  <a class="<?= $tab === 'buy' ? 'on' : '' ?>" href="<?= e(url('shop.php?id=' . $sid)) ?>">🛒 Buy</a>
  <a class="<?= $tab === 'sell' ? 'on' : '' ?>" href="<?= e(url('shop.php?id=' . $sid . '&tab=sell')) ?>">💰 Sell</a>
</nav>


<?php if ($tab === 'buy'):
    $tsOn = setting('town_states_open') === '1' && (function (): bool { require_once __DIR__ . '/includes/town_states.php'; return town_states_on(); })();   // 2.8.100 town states
    $slOn = setting('seed_ladder_open') === '1' && (function () use ($sid): bool { require_once __DIR__ . '/includes/seed_ladder.php'; require_once __DIR__ . '/includes/town_states.php'; seed_ladder_ensure(); $c = seed_ladder_shop_ctx($sid); return $c && $c['kind'] !== ''; })();   // 2.8.100 the seed ladder (Twigg's and the region seed shops)
    $stock = q('SELECT st.*, i.id AS iid, i.name, i.slug, i.category, i.description, i.rarity, i.effects, i.base_price, p.id AS plant_id, p.seasons AS plant_seasons FROM shop_stock st
                JOIN items i ON i.id = st.item_id LEFT JOIN plants p ON p.seed_item_id = i.id
                WHERE st.shop_id = ?' . ($tsOn || $slOn ? '' : ' AND st.current_stock > 0') . ' ORDER BY i.category, i.name', [$sid])->fetchAll();
    $backLeft = [];
    $slLocked = []; $slDrawer = [];
    $slAsNew = $slOn && is_admin() && ($_GET['view'] ?? '') === 'new';   // Admin: the shelf as a new gnome sees it
    if ($slOn) {   // the seed ladder: a row not on this gnome's shelf yet goes to the "Not on the shelf yet" list
        $stock = array_values(array_filter($stock, function ($r) use ($u, $slAsNew, &$slLocked) {
            if (seed_ladder_row_open($u, $r, $slAsNew)) return true;
            $slLocked[(string)$r['ladder_gate']][] = $r;
            return false;
        }));
    }
    if ($tsOn) {   // 2.8.100 town states: a bare shelf row shows while this gnome's back room holds some; a far-shelf row only from its town state
        $tsRid = town_shop_region($shop);
        $stock = array_values(array_filter($stock, function ($r) use ($u, $tsRid, &$backLeft, $slOn) {
            if ($tsRid > 0 && !town_far_ok((int)$u['id'], $tsRid, (int)($r['min_town_state'] ?? 0))) return false;
            $backLeft[(int)$r['id']] = town_backroom_left($u, (int)$r['id']);
            return (int)$r['current_stock'] > 0 || $backLeft[(int)$r['id']] > 0 || $slOn;   // the ladder decides bare rows below
        }));
    }
    if ($slOn) {   // the bottom drawer: a bare start row still sells to this gnome; any other bare row is hidden as before
        $stock = array_values(array_filter($stock, function ($r) use ($u, &$backLeft, &$slDrawer) {
            if ((int)$r['current_stock'] > 0 && empty($backLeft[(int)$r['id']])) return true;
            $d = seed_ladder_drawer_left($u, (int)$r['id']);
            if ($d > ($backLeft[(int)$r['id']] ?? 0)) { $slDrawer[(int)$r['id']] = $d; $backLeft[(int)$r['id']] = $d; }
            return (int)$r['current_stock'] > 0 || ($backLeft[(int)$r['id']] ?? 0) > 0;
        }));
        seed_ladder_almanac_unlock((int)$u['id']);   // 2.8.101: the Almanac page "The seed shelves"
        foreach (seed_ladder_new_lines($u, $sid, true) as $slNew) echo '<div class="flash ok sl-new">🌱 ' . e($slNew) . '</div>';
        echo seed_ladder_wren_html($u, $sid);
        if (is_admin()) echo '<p class="help sl-admin">🪜 Seed ladder: you see ' . ($slAsNew ? 'the shelf of a new gnome' : 'every row, with its gate') . '. <a href="' . e(url('shop.php?id=' . $sid . ($slAsNew ? '' : '&view=new'))) . '">' . ($slAsNew ? 'View as yourself' : 'View as a new gnome') . '</a></p>';
    }
    require_once __DIR__ . '/includes/pfdeck.php';
    if (!pfd_gear_open($u)) $stock = array_values(array_filter($stock, fn($r) => !pfd_gear_slug((string)$r['slug'])));   // 2.7.08: belts only for admins (or everyone once pfight_v1 is on for all)
    usort($stock, fn($a, $b) => [shop_cat_rank($a), $a['name']] <=> [shop_cat_rank($b), $b['name']]);   // v0.7.83: grouped in chip order
    $leafOn = known_stalls_on((int)$u['id']);   // 2.9.82 Known at the Stalls: a leaf on every shelf item this gnome has never owned
    require_once __DIR__ . '/includes/stop_mark_flags.php'; $mkRegion = mark_hooks_on() ? mkf_here_region($u) : '';   // the other shop flags (stop_mark_flags.php): what each held flag adds to a tile ?>
  <div class="shopwrap">
  <?= $open ? shop_basket_html('buy', url('shop.php?id=' . $sid)) : '' ?>
  <?= shop_chips($stock, 'buy') ?>
  <div class="itmwrap"><div class="itms">
  <?php foreach ($stock as $s):
      $item = ['id' => $s['iid']] + $s;
      $unknown = $s['plant_id'] && !isset($known[(int)$s['plant_id']]);
      $gkey = $s['category'] === 'guide' ? (string)((json_decode((string)$s['effects'], true) ?: [])['guide'] ?? '') : '';
      $read = $gkey !== '' && isset($readGuides[$gkey]);
      $back = $backLeft[(int)$s['id']] ?? 0;   // 2.8.100: what the back room holds for this gnome today
      $myPrice = shop_price($u, (int)$s['current_stock'] > 0 || !$back ? (int)$s['current_price'] : town_backroom_price(town_backroom_row((int)$s['id'])), $sid, (int)$s['iid']);   // v1.0.0: seasonal seeds and crops follow the season a little
      $tags = [];
      $bc = market_buy_chip((int)$s['iid']);
      $sc = $s['plant_id'] ? season_chip(['seasons' => (string)$s['plant_seasons']]) : '';   // v1.0.0: in season / off season
      if ($bc !== '' && $sc !== '') {   // v1.7.5: one tag per row: the crop season plus what it does to the price
          $arrow = str_contains($bc, '↓') ? '↓' : '↑';
          $tags[] = '<span class="tag ' . ($arrow === '↓' ? 'down' : 'up') . '" title="' . (str_contains($sc, 'chip-in') ? 'In season: grows faster and gives a little more, and shops charge a little less' : 'Off season: grows slower, and shops charge a little more') . '">'
              . (str_contains($sc, 'chip-in') ? '🌿 in season' : '🍂 off season') . ' · price ' . $arrow . '</span>';
      } elseif ($bc !== '') $tags[] = $bc;
      elseif ($sc !== '') $tags[] = $sc;
      if ($s['plant_id'] && ($xpH = (int)q_val('SELECT xp_per_harvest FROM plants WHERE id = ?', [(int)$s['plant_id']])) > 0) $tags[] = '<span class="tag" title="XP for each harvest of this crop">⭐ +' . $xpH . ' XP / harvest</span>';   // v2.3.94
      if ($read) $tags[] = '<span class="tag good">✔ read</span>';
      elseif ($gkey !== '' && !empty($owned[(int)$s['iid']])) $tags[] = '<span class="tag">in satchel</span>';
      if ($unknown) $tags[] = '<span class="tag" title="Unstudied: grows slower and gives less until you study its region">📕 unstudied <small class="muted">grows slower</small></span>';
      $info = item_origin_html($item, $IL)   // v0.9.0: Staple: Region
          . ($read ? '<p class="good">✔ You’ve already read this guide. No need to buy it again.</p>' : '')
          . ($unknown ? '<p class="help">📕 Unstudied: you can plant it, but it grows ' . unstudied_slow_pct($u) . '% slower and gives ' . (100 - unstudied_yield_pct($u)) . '% less until you study its region (this guide, or the region’s questline in Almanac → Journey) or master the crop.</p>' : '')
          . (!empty($owned[(int)$s['iid']]) ? '<p class="help">👜 You have ' . (int)$owned[(int)$s['iid']] . '.</p>' : '')
          . '<p class="help">' . (int)$s['current_stock'] . ' on the shelf</p>'
          . ($back && isset($slDrawer[(int)$s['id']]) ? '<p class="help sl-drawer">' . ((int)$s['current_stock'] > 0 ? '' : 'Sold out. More within the half hour. ') . 'Or from the bottom drawer: ' . money(shop_price($u, town_backroom_price(town_backroom_row((int)$s['id'])), $sid, (int)$s['iid'])) . ', ' . $back . ' left today.</p>'
              : ($back ? '<p class="help tstate-back">🚪 ' . $back . ' in the back room for you today, at ' . money(shop_price($u, town_backroom_price(town_backroom_row((int)$s['id'])), $sid, (int)$s['iid'])) . ' each (after the shelf).</p>' : ''));
      if ($slOn && is_admin() && (string)($s['ladder_gate'] ?? '') !== '') $tags[] = '<span class="tag sl-tag" title="Seed ladder gate">🪜 ' . e((string)$s['ladder_gate']) . '</span>';
      require_once __DIR__ . '/includes/pfdeck.php';   // 2.7.05: a fight belt above the gnome's level is dimmed with a note (buy_from_shop refuses it too)
      $beltNeed = pfd_belt_level_need((string)$s['slug']); $beltLow = $beltNeed > (int)$u['level'];
      if ($beltLow) $info .= '<p class="help">🔒 Needs gnome level ' . $beltNeed . ' (you are level ' . (int)$u['level'] . ').</p>';
      require_once __DIR__ . '/includes/wearables.php'; $wearBlock = wear_shop_block($u, (string)$s['slug']);   // 2.7.xx: a regional wearable needs the level of its region
      if ($wearBlock) $info .= '<p class="help">🔒 ' . e($wearBlock) . '</p>';
      $wearPiece = '';
      if (($wp = wear_parse((string)$s['slug'])) && is_file(__DIR__ . '/assets/img/wearpiece/' . preg_replace('/-(lined|fine)$/', '', (string)$s['slug']) . '.png')) {   // 2.7.xx: the puzzle piece the wearable gives (132x92, shown at 1x so it stays small and crisp), inside the About fold
          $wpc = wear_defs()[$wp[0]]['cuts'][$wp[1]];   // art review: the card art has no text; its piece name, type and number are real text under it
          $wearPiece = '<figure class="spiece"><img src="' . e(url('assets/img/wearpiece/' . preg_replace('/-(lined|fine)$/', '', (string)$s['slug']) . '.png')) . '" width="132" height="92" alt="" loading="lazy">'
              . '<figcaption><span class="spk">Puzzle piece it gives</span> <b class="spn">' . e($wpc[0]) . '</b> <span class="spv">' . e(ucfirst($wpc[1])) . ' ' . (int)$wpc[2] . '</span></figcaption></figure>';
      }
      $priceHtml = money($myPrice) . ($myPrice < (int)$s['current_price'] ? ' <s class="muted">' . number_format((int)$s['current_price']) . '</s>' : '');
      $mkFx = mark_flag_fx((int)$u['id'], 'shop_item', ['u' => $u, 'shop' => $shop, 'stock' => $s, 'item_id' => (int)$s['iid'], 'owned' => (int)($owned[(int)$s['iid']] ?? 0), 'region' => $mkRegion]);
      if ($mkFx['tag']) $tags = array_merge($tags, $mkFx['tag']);
      if ($mkFx['line']) $info .= implode('', $mkFx['line']);
      echo shop_tile(['id' => (int)$s['id'], 'item' => $item, 'piece' => $wearPiece, 'price' => $myPrice, 'max' => (int)$s['current_stock'] + $back, 'priceHtml' => $priceHtml, 'mini' => shop_mini(implode(' ', $tags)),
          'tags' => $tags, 'info' => $info, 'dim' => $read || $beltLow || (bool)$wearBlock, 'offNote' => $read ? '✔ Read' : ($beltLow ? 'Level ' . $beltNeed : ($wearBlock ? 'Locked' : '')), 'badge' => (string)((int)$s['current_stock'] + $back), 'mode' => 'buy', 'action' => url('shop.php?id=' . $sid), 'open' => (bool)$open, 'basket' => true,
          'coins' => $open ? $fresh : null, 'newLeaf' => $leafOn && known_stalls_leaf((int)$u['id'], (int)$s['iid'], true)]);
  endforeach; ?>
  </div></div>
  </div>
  <?= $slOn ? seed_ladder_locked_html($u, $shop, $slLocked, (bool)$open, $leafOn) : '' ?>
  <?php if ($stock && $friendOff): ?><p class="help">💛 Prices include your friends discount.</p><?php endif; ?>
  <?php if (!$stock): ?><p class="muted">The shelves are bare. New stock arrives <?= rw_one_clock() ? 'every morning' : 'every ' . (int)$shop['restock_minutes'] . ' minutes or so' ?>.</p><?php endif; ?>

<?php else:
    $sellable = q("SELECT i.id, i.name, i.slug, i.base_price, i.category, i.description, i.rarity, i.effects, ui.qty FROM user_items ui JOIN items i ON i.id = ui.item_id
                   WHERE ui.user_id = ? AND ui.qty > 0 AND i.category IN ('produce','flower','food','part','forage','arrangement','packet') ORDER BY i.category, i.name", [$u['id']])->fetchAll(); ?>
  <?php $sellBonus = shop_sell_bonus((int)$u['id'], $sid); ?>
  <?php $anyWant = false; foreach ($sellable as $i) if (market_price_parts($i)['wanted']) { $anyWant = true; break; } ?>
  <?= $anyWant ? '<p class="help shopwlegend"><b>W</b> = Wanted</p>' : '' ?>
  <details class="helpfold shophelp"><summary>ℹ️ What sells here</summary><p class="help">Shopkeepers buy crops, flowers, arrangements, food, creature parts and finds. Rarer things fetch much more. Prices drift: ↑ pays more than usual (wanted, out of season), ↓ pays less (in season, or lots sold lately).</p></details>
  <?php $cropN = 0; $cropV = 0; foreach ($sellable as $i) if ($i['category'] === 'produce') { $cropN += (int)$i['qty']; $cropV += sell_price_with_bonus($i, $u, $sellBonus, $sid) * (int)$i['qty']; } ?>
  <?php if ($open && $cropN > 0): ?>
    <form method="post" class="sellcrops" action="<?= e(url('shop.php?id=' . $sid . '&tab=sell')) ?>" data-confirm="Sell all crops: <?= $cropN ?> items for about <?= number_format($cropV) ?> <?= e(setting('currency_name')) ?>?"><?= csrf_field() ?><input type="hidden" name="do" value="sell_crops">
      <button class="btn small">🌾 Sell all crops</button> <span class="help">Sell all crops: <?= number_format($cropN) ?> items for about <?= number_format($cropV) ?> <?= e(setting('currency_name')) ?></span></form>
  <?php endif; ?>
  <?= ($trk = trade_rank_pct((int)$u['id'])) ? '<p class="help">🧺 Trader rank ' . trade_rank((int)$u['id']) . ': +' . $trk . '% on what you sell. Fill orders for goods from other areas to rank up.</p>' : '' ?>
  <?= $sellBonus ? '<p class="help">🧭 Your Journey project here: ' . $sellBonus . '% extra.</p>' : '' ?>
  <div class="shopwrap">
  <?= $open ? shop_basket_html('sell', url('shop.php?id=' . $sid . '&tab=sell')) : '' ?>
  <?= shop_chips($sellable, 'sell') ?>
  <div class="itmwrap"><div class="itms">
  <?php foreach ($sellable as $i):
      $p = sell_price_with_bonus($i, $u, $sellBonus, $sid);
      $trTags = [];   // 3.0.04: why this pays more
      if ($tr = trade_rank_pct((int)$u['id'])) $trTags[] = '<span class="tag up" title="Your trader rank: fill orders for goods from other areas to raise it">+' . $tr . '% trader</span>';
      if ($fb = trade_far_buyback_pct((int)$i['id'], $sid)) $trTags[] = '<span class="tag up" title="Only other areas sell this, so this shop pays more (never above its shelf price)">+' . $fb . '% far goods</span>';
      $mc = market_chip($i);   // v1.0.0: ↑/↓ and ⭐ wanted
      $info = item_origin_html($i, $IL) . '<p class="help">👜 You have ' . (int)$i['qty'] . '</p>';
      echo shop_tile(['id' => (int)$i['id'], 'item' => $i, 'price' => $p, 'max' => (int)$i['qty'], 'priceHtml' => money($p), 'mini' => shop_mini($mc), 'tags' => array_merge($mc !== '' ? [$mc] : [], $trTags),
          'info' => $info, 'badge' => (string)(int)$i['qty'], 'mode' => 'sell', 'qtyDefault' => (int)$i['qty'], 'action' => url('shop.php?id=' . $sid . '&tab=sell'), 'open' => (bool)$open, 'basket' => true]);
  endforeach; ?>
  </div></div>
  </div>
  <?php if (!$sellable): ?><p class="muted">Nothing in your satchel this shop would buy.</p><?php endif; ?>
<?php endif; ?>
<?php page_footer();
