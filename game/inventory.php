<?php
declare(strict_types=1);
require __DIR__ . '/includes/bootstrap.php';
require_once __DIR__ . '/includes/garden_logic.php';
$u = require_login();

require_once __DIR__ . '/includes/items.php';
require_once __DIR__ . '/includes/crafting.php';
require_once __DIR__ . '/includes/tools.php';
if (($_GET['tab'] ?? '') === 'arrange') {   // T2.1: Arranging is a Satchel tab (it was arrange.php); its own buttons and live score
    require_once __DIR__ . '/includes/arrange_view.php';
    flowers_boot();
    if (arrange_tab() === 'preview') arrange_preview($u);
    if (is_post()) arrange_post($u);
}
if (is_post()) {
    csrf_check();
    if (($_POST['do'] ?? '') === 'read') {
        [$ok, $msg] = read_guide($u, (int)($_POST['item_id'] ?? 0));
        flash($msg, $ok ? 'ok' : 'err');
    } elseif (($_POST['do'] ?? '') === 'eat') {
        refresh_energy($u);
        [$ok, $msgs] = eat_item($u, (int)($_POST['item_id'] ?? 0));
        if ($msgs) flash(implode(' ', $msgs), $ok ? 'ok' : 'err');   // one message box for the whole meal
    } elseif (($_POST['do'] ?? '') === 'drink_heal') {   // Alchemy: a healing tier, from the Satchel
        require_once __DIR__ . '/includes/health.php';
        require_once __DIR__ . '/includes/adventure.php';   // hp_use reads active_expedition()
        [$ok, $msg] = hp_use($u, 'potion', (int)($_POST['item_id'] ?? 0));
        flash($msg, $ok ? 'ok' : 'err');
    } elseif (($_POST['do'] ?? '') === 'open_packet') {   // v0.9.9: open a seed packet
        require_once __DIR__ . '/includes/flowers.php';
        [$ok, $msg] = packet_open($u, (int)($_POST['item_id'] ?? 0));
        flash($msg, $ok ? 'ok' : 'err');
    } elseif (($_POST['do'] ?? '') === 'sight_item') {   // fifth pass: star chart, message bottle
        require_once __DIR__ . '/includes/trail_sights.php';
        [$ok, $msg] = sights5_use_item($u, (int)($_POST['item_id'] ?? 0));
        flash($msg, $ok ? 'ok' : 'err');
    } elseif (($_POST['do'] ?? '') === 'fit_aug') {   // 2.7.58: fit an augment (potions table) to a tool
        [$ok, $msg] = tool_fit_aug((int)$u['id'], (int)($_POST['item_id'] ?? 0), (int)($_POST['aug_id'] ?? 0));
        flash($msg, $ok ? 'ok' : 'err');
    } elseif (($_POST['do'] ?? '') === 'mend') {   // v0.7.86: mend a worn tool or a Broken copy
        [$ok, $msg] = mend_tool((int)$u['id'], (int)($_POST['item_id'] ?? 0));
        flash($msg, $ok ? 'ok' : 'err');
    }
    if (($_POST['tab'] ?? '') === 'belt') redirect('inventory.php?tab=belt' . (preg_match('/^[a-z]{3,8}$/', (string)($_POST['b'] ?? '')) ? '&b=' . $_POST['b'] : ''));   // v0.7.88: a mend from the Toolbelt tab stays there. v0.9.1a: and on its sub-tab
    // v0.7.59: stay where you were (same tab, same item open)
    $back = preg_match('/^[a-z]{2,10}$/', (string)($_POST['cat'] ?? '')) ? (string)$_POST['cat'] : 'all';
    $iid = (int)($_POST['item_id'] ?? 0);
    $srt = preg_match('/^[a-z]{2,6}$/', (string)($_POST['sort'] ?? '')) ? '&sort=' . $_POST['sort'] : '';
    $quick = !empty($_POST['quick']);   // the Satchel's quick bar: stay at the top, nothing opened
    $sheet = '';   // v2.4.67: the sheet the item sat in, so it opens again even when the last one was just used up
    if ($iid && !$quick && ($it = q_one('SELECT slug, category FROM items WHERE id = ?', [$iid]))) { require_once __DIR__ . '/includes/shelves.php'; $sheet = sh_bag_group($it); }
    redirect('inventory.php?cat=' . $back . $srt . ($iid && !$quick ? '&open=' . $iid . ($sheet !== '' ? '&sheet=' . $sheet : '') . '#i' . $iid : ''));
}

$tabNow = (string)($_GET['tab'] ?? '');
$view = in_array($tabNow, ['craft', 'belt', 'arrange'], true) ? $tabNow : 'bag';   // v0.7.61: Satchel and Crafting share one page; v0.7.88: and the Toolbelt; T2.1: and Arranging
page_header(['craft' => 'Crafting', 'belt' => 'Toolbelt', 'arrange' => 'Arranging'][$view] ?? 'Satchel');
?>
<h1>👜 Your Satchel</h1>
<nav class="tabs bagtabs tabs4">   <?php // v1.6.3: four equal columns, one row (icon over a short word) ?>
  <a class="<?= $view === 'bag' ? 'on' : '' ?>" href="<?= e(url('inventory.php')) ?>"><span aria-hidden="true">👜</span> Satchel</a>
  <a class="<?= $view === 'craft' ? 'on' : '' ?>" href="<?= e(url(gnav_page_open('gnav_craft') ? 'workshop.php' : 'inventory.php?tab=craft')) ?>"><span aria-hidden="true">🔨</span> Crafting</a>
  <a class="<?= $view === 'belt' ? 'on' : '' ?>" href="<?= e(url('inventory.php?tab=belt')) ?>"><span aria-hidden="true">🧰</span> Belt</a>
  <a class="<?= $view === 'arrange' ? 'on' : '' ?>" href="<?= e(url('inventory.php?tab=arrange')) ?>"><span aria-hidden="true">💐</span> Arrange</a>
</nav>
<?php if ($view === 'arrange') {
    refresh_energy($u);
    arrange_view($u, arrange_tab());
    page_footer();
    exit;
}
if ($view === 'craft') {
    refresh_energy($u);   // v0.7.88: the ×N buttons count the energy the gnome has now
    require_once __DIR__ . '/includes/craft_view.php';
    craft_view($u, (string)($_GET['c'] ?? ''));
    page_footer();
    exit;
}
if ($view === 'belt') {   // v0.7.88: the toolbelt, by job. Its mend forms post back here (tab=belt).
    $uid = (int)$u['id'];
    // v0.9.1a: sub-tabs (?b=): garden tools, gathering, travel, mend, upgrades
    $beltTabs = ['garden' => '🌱 Garden tools', 'gather' => '🧺 Gathering', 'travel' => '🥾 Travel', 'mend' => '🔧 Mend', 'upgrade' => '⬆️ Upgrades'];
    $bNow = (string)($_GET['b'] ?? 'garden');
    if (!isset($beltTabs[$bNow])) $bNow = 'garden';
    $hidBelt = '<input type="hidden" name="tab" value="belt"><input type="hidden" name="b" value="' . e($bNow) . '">';
    $garden = array_diff_key(TOOL_TYPES, array_flip(GATHER_TOOLS));
    $travelKeys = ['staff', 'lantern'];
    $adventure = array_diff_key(array_intersect_key(TOOL_TYPES, array_flip(GATHER_TOOLS)), array_flip($travelKeys));   // gathering tools
    $travel = array_intersect_key(TOOL_TYPES, array_flip($travelKeys));
    $brokenOwned = q("SELECT i.* FROM user_items ui JOIN items i ON i.id = ui.item_id
                      WHERE ui.user_id = ? AND i.category = 'broken' AND ui.qty > 0 ORDER BY i.name", [$uid])->fetchAll();
    // the rework's garden needs no tools: there each one is a piece on the puzzle box belt, and the page says which
    if (rw_on()) require_once __DIR__ . '/includes/goods5.php';
    $pieceOnly = fn(string $type): string => rw_on() && !in_array($type, GATHER_TOOLS, true) ? (string)(goods5_tool_pieces()[$type] ?? '') : '';
    $jobRow = function (string $type, array $t, bool $upgrade = false) use ($uid, $pieceOnly): string {
        [$label, $icon, $what, $byHand] = $t;
        if (($piece = $pieceOnly($type)) !== '') [$what, $byHand] = ['Adds the ' . $piece . ' to your puzzle box belt.', false];
        $tier = tool_tier($uid, $type);
        $best = best_tool($uid, $type);
        $brokenCopy = $best ? null : tool_broken_owned($uid, $type);
        $next = null;
        foreach (TOOL_ITEMS as $ti) if ($ti[0] === $type && $ti[1] === $tier + 1) $next = $ti;
        $info = $best ? tool_wear_info($best, (int)q_val('SELECT wear FROM user_items WHERE user_id = ? AND item_id = ?', [$uid, (int)$best['id']]), $uid) : null;
        $pct = $info && $info['limit'] > 0 ? max(0, min(100, (int)round($info['left'] * 100 / $info['limit']))) : -1;
        $using = $best ? '<b>' . e($best['name']) . '</b> <span class="ptier t' . $tier . '">' . e(TOOL_TIERS[$tier] ?? '') . '</span>'
            : ($byHand ? '<span class="muted">By hand</span>' : '<span class="bad">None yet</span>');
        if ($upgrade) $sub = $next ? e($next[2]) . ' · ' . ($next[1] >= 4 ? 'rare stock, or craft at a Tool Shed' : money($next[3]) . ' at Twigg’s')
            : (in_array($type, ['broadfork', 'soiltest'], true) && !$tier ? 'Sold at Twigg’s' : 'Nothing better to make: you have the best.');
        else $sub = e($tier ? tool_tier_text($type, $tier) : ($byHand ? 'One square at a time.' : $what));
        ob_start(); ?>
        <div class="tc<?= $brokenCopy || ($pct >= 0 && $pct < 25) ? ' warn' : '' ?>"><span class="ic" aria-hidden="true"><?= $icon ?></span>
          <p><b><?= e($label) ?></b> <?= $using ?><small><?= $sub ?></small>
          <?php if (!$upgrade): if ($pct >= 0): ?><span class="wear<?= $pct < 25 ? ' lo' : '' ?>"><i style="width:<?= $pct ?>%"></i></span><small><?= e(tool_left_text($uid, $type)) ?></small>
          <?php elseif ($brokenCopy): ?><small class="bad">💥 Broken: mend it on the Mend tab</small>
          <?php elseif ($best): ?><small>Never wears out</small><?php endif; endif; ?></p></div>
        <?php return (string)ob_get_clean();
    };
    ?>
<details class="helpfold"><summary>ℹ️ How tools work</summary><p class="help"><?php if (rw_on()): ?>Your best tool of each kind is used by itself. A garden tool is a piece on your puzzle box belt: the garden needs none. Gathering tools, the walking staff and the lantern wear out with use. Mend a broken one here or in your Satchel.<?php else: ?>Your best tool of each kind is used automatically. No need to equip anything. Tools wear out with use: gathering tools, the walking staff and the lantern by uses, garden tools by days of use. A broken tool is mended here or in your Satchel (a Tool Shed mends one free each day). Sturdy, Fine and Masterwork tools also give a 20%, 30% or 50% chance that a garden action costs no energy.<?php endif; ?></p></details>
<div class="toolbelt">
  <div class="belt">
    <span class="buckle" aria-hidden="true"></span>
    <?php foreach (TOOL_TYPES as $type => [$label, $icon, $what, $byHand]):
        if (($piece = $pieceOnly($type)) !== '') [$what, $byHand] = ['Adds the ' . $piece . ' to your puzzle box belt.', false];
        $tier = tool_tier($uid, $type);
        $best = best_tool($uid, $type);
        $broken = $best ? null : tool_broken_owned($uid, $type); ?>
      <div class="pouch<?= $best ? '' : ' empty' ?>" title="<?= e($label . ': ' . ($tier ? tool_tier_text($type, $tier) : ($byHand ? 'By hand, one square at a time.' : $what))) ?>">
        <span class="picon"><?= $icon ?></span>
        <span class="pname"><?= $best ? e($best['name']) : ($broken ? '💥 ' . e($broken['name']) : ($byHand ? 'By hand' : '—')) ?></span>
        <?php if ($tier): ?><span class="ptier t<?= $tier ?>"><?= e(TOOL_TIERS[$tier] ?? '') ?></span><?php endif; ?>
        <?php if ($left = tool_left_text($uid, $type)): ?><span class="pwear"><?= e($left) ?></span><?php endif; ?>
      </div>
    <?php endforeach; ?>
  </div>
  <nav class="tabs belttabs">
    <?php foreach ($beltTabs as $k => $label): ?><a class="<?= $k === $bNow ? 'on' : '' ?>" href="<?= e(url('inventory.php?tab=belt&b=' . $k)) ?>"><?= $label ?></a><?php endforeach; ?>
  </nav>
  <?php if ($bNow === 'garden' || $bNow === 'gather' || $bNow === 'travel'):
      $list = ['garden' => $garden, 'gather' => $adventure, 'travel' => $travel][$bNow]; ?>
  <h2><?= $bNow === 'garden' ? (rw_on() ? '🌱 Garden tools' : '🌱 Garden jobs') : ($bNow === 'gather' ? '🧺 Gathering gear' : '🥾 Travel gear') ?></h2>
  <div class="toolcards"><?php foreach ($list as $type => $t) echo $jobRow($type, $t); ?></div>
  <?php elseif ($bNow === 'upgrade'): ?>
  <h2>⬆️ What to make next</h2>
  <div class="toolcards"><?php foreach (TOOL_TYPES as $type => $t) echo $jobRow($type, $t, true); ?></div>
  <?php else:   // mend
      $worn = [];
      foreach (TOOL_TYPES as $type => $t) {
          $best = best_tool($uid, $type);
          if ($best && (int)q_val('SELECT wear FROM user_items WHERE user_id = ? AND item_id = ?', [$uid, (int)$best['id']]) > 0) $worn[$type] = $t;
      } ?>
  <h2>🔧 Worn tools</h2>
  <?php if (!$worn): ?><p class="muted">None. Nothing you carry has been used yet.</p>
  <?php else: ?><div class="toolcards">
    <?php foreach ($worn as $type => [$label, $icon]): $best = best_tool($uid, $type); ?>
      <div class="tc"><span class="ic" aria-hidden="true"><?= $icon ?></span><p><b><?= e($label) ?></b> <b><?= e($best['name']) ?></b><small><?= tool_belt_wear_html($uid, $type, $hidBelt) ?></small></p></div>
    <?php endforeach; ?>
  </div><?php endif; ?>
  <h2>💥 Broken tools</h2>
  <?php if (!$brokenOwned): ?><p class="muted">None. Everything you carry is in working order.</p>
  <?php else: foreach ($brokenOwned as $b): ?>
    <div class="box"><b><?= e($b['name']) ?></b><?= tool_wear_html($uid, $b, 0, $hidBelt) ?></div>
  <?php endforeach; endif; ?>
  <?php endif; ?>
</div>
<?php page_footer();
    exit;
}
require_once __DIR__ . '/includes/satchel_view.php';   // Shelves (mockup design 3): quick bar, foldable type shelves of pills, the pick opens inline
if (mark_hooks_on()) { require_once __DIR__ . '/includes/stop_mark_looks.php'; echo mark_looks_satchel($u); }   // A6 looks (lasting marks): the satchel band
satchel_view($u);
page_footer();
