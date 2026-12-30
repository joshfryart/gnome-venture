<?php
declare(strict_types=1);
/**
 * The Pantry tab of Crafting as master-detail (mockup D2). Jars are one row of chips, then search + kind chips, a compact recipe list and a
 * detail panel for the selected recipe (a sticky sheet on a phone). Same data, rules and POSTs as craft_view.php's cards (forms go to crafting.php).
 * ?r=recipe_id picks the recipe, ?k=kind filters, ?show=known|ready|missing|unknown, ?q= searches. Layout: .pantry2 in assets/style.css.
 * Called from craft_view() for the pantry tab. Expects $u (energy already refreshed by inventory.php).
 */
require_once __DIR__ . '/crafting.php';
require_once __DIR__ . '/almanac.php';
require_once __DIR__ . '/items.php';
require_once __DIR__ . '/gardens.php';
require_once __DIR__ . '/item_square.php';
require_once __DIR__ . '/pantry.php';

// kinds come from the jar timer the game already uses (pantry.php: jam 1 day, chutney 2, pickles 3, kimchi 5, sauerkraut 7, cordials 14)
const P2_KINDS = PANTRY_KINDS;   // v2.3.9: the rooms live in pantry.php

function pantry_view(array $u): void
{
$uid = (int)$u['id'];
$tab = 'pantry';
$stations = craft_stations($uid);
$jarLimit = pantry_jar_limit($uid);
if ($jarLimit < 1) $stations['pantry'] = 0;
$recipes = craft_recipes($uid, $tab);
$counts = [];
foreach (q('SELECT r.category, COUNT(*) AS total, COUNT(ur.id) AS have FROM recipes r LEFT JOIN user_recipes ur ON ur.recipe_id = r.id AND ur.user_id = ? GROUP BY r.category', [$uid])->fetchAll() as $c) $counts[$c['category']] = $c;
$now = (int)($u['energy'] ?? 0);
$coins = (int)($u['coins'] ?? 0);

// kinds come from the jar timer the game already uses (pantry.php: jam 1 day, chutney 2, pickles 3, kimchi 5, sauerkraut 7, cordials 14)
$kindOf = fn(array $r): string => pantry_kind($r);

$slugs = [];
foreach ($recipes as $r) foreach ($r['ings'] as $i) $slugs[$i['slug']] = true;
$icons = [];
if ($slugs) { $ph = implode(',', array_fill(0, count($slugs), '?')); foreach (q("SELECT * FROM items WHERE slug IN ($ph)", array_keys($slugs))->fetchAll() as $it) $icons[$it['slug']] = $it; }
$outItems = [];
foreach (q('SELECT i.* FROM items i JOIN recipes r ON r.output_item_id = i.id WHERE r.category = ?', [$tab])->fetchAll() as $it) $outItems[(int)$it['id']] = $it;
$pic = fn(int $itemId, string $size, string $fallback = '🫙') => isset($outItems[$itemId]) ? item_icon($outItems[$itemId], $size, '-') : $fallback;

usort($recipes, fn($a, $b) => [$b['known'], $b['known'] && $b['can']] <=> [$a['known'], $a['known'] && $a['can']] ?: strcmp($a['name'], $b['name']));
$ready = array_values(array_filter($recipes, fn($r) => $r['known'] && $r['can']));
$missing = array_values(array_filter($recipes, fn($r) => $r['known'] && !$r['can']));
$unknown = array_values(array_filter($recipes, fn($r) => !$r['known']));
$show = (string)($_GET['show'] ?? 'known');
if (!in_array($show, ['known', 'ready', 'missing', 'unknown'], true)) $show = 'known';
if ($show === 'known' && !isset($_GET['show']) && !$ready && !$missing) $show = 'unknown';   // nothing found yet: show what is waiting to be discovered
$kind = (string)($_GET['k'] ?? '');
if (!isset(P2_KINDS[$kind])) $kind = '';
$qs = trim((string)($_GET['q'] ?? ''));
require_once __DIR__ . '/craft_map.php';
$obj = craft_obj_pick($tab);   // v2.3.7: a tapped scene object (?o=) keeps only its preserves; with no List chip picked it shows known and undiscovered together
if ($obj && !isset($_GET['show'])) $show = 'any';
$base = ['known' => array_merge($ready, $missing), 'ready' => $ready, 'missing' => $missing, 'unknown' => $unknown, 'any' => array_merge($ready, $missing, $unknown)][$show];
if ($obj) $base = array_values(array_filter($base, fn($r) => craft_tag_match($obj['globs'], (string)($r['slug'] ?? ''))));
$list = array_values(array_filter($base, fn($r) => ($kind === '' || $kindOf($r) === $kind) && ($qs === '' || stripos($r['name'], $qs) !== false)));
$kindN = []; foreach ($base as $r) $kindN[$kindOf($r)] = ($kindN[$kindOf($r)] ?? 0) + 1;

if ($stations['pantry'] !== 0) { require_once __DIR__ . '/pal_jobs.php'; pj_settle_pantry($uid); }   // a pal tending the jars collects and refills when you look
$jarsList = $stations['pantry'] !== 0 ? pantry_jars_list($uid) : [];
$busyBy = pantry_busy_by_kind($uid);   // v2.3.9: every kind has its own room of $jarLimit jars
$freeIn = fn(string $k): int => max(0, $jarLimit - ($busyBy[$k] ?? 0));
$jr = count(array_filter($jarsList, fn($j) => $j['left'] <= 0));

$selId = (int)($_GET['r'] ?? 0);
$sel = null;
foreach ($list as $r) if ((int)$r['id'] === $selId) $sel = $r;
$sel ??= $list[0] ?? null;
$link = function (array $over = []) use ($show, $kind, $qs, $sel, $obj): string {
    $p = array_filter(['show' => in_array($show, ['known', 'any'], true) ? '' : $show, 'k' => $kind, 'q' => $qs, 'o' => $obj['id'] ?? '', 'r' => $sel ? (string)$sel['id'] : ''] , 'strlen');
    $p = array_filter(array_merge($p, $over), fn($v) => $v !== '' && $v !== null);
    return url('inventory.php?' . http_build_query(['tab' => 'craft', 'c' => 'pantry'] + $p));
};

/** the make block for one recipe: same rules and same POST as craft_view.php's $card */
$make = function (array $r, bool $compact = false) use ($u, $tab, $stations, $now, $coins, $freeIn): string {
    $jarsFree = $freeIn(pantry_kind($r));
    ob_start();
    if (!$r['known']) { require_once __DIR__ . '/shelves.php'; ?><p class="p2ingh">You need</p><?= sh_unk_ing_html($r['ings'], []) ?><p class="muted p2note">Collect everything above to discover it.</p><?php return (string)ob_get_clean(); }
    if (!$r['can']) {
        $short = array_filter($r['ings'], fn($i) => $i['have'] < $i['qty']); ?>
        <p class="ccneed p2note">Need <?= e(implode(', ', array_map(fn($i) => ($i['qty'] - $i['have']) . ' ' . $i['name'], $short))) ?></p>
        <?php return (string)ob_get_clean();
    }
    if ($stations[$tab] === 0) return '';
    $cost = craft_energy_cost($u, $tab, (int)$r['energy'], 'preserve');
    $fit = min(craft_fit($r['ings'], $cost, $now), $jarsFree); ?>
    <?php if ($fit >= 1): ?>
      <form method="post" action="<?= e(url('crafting.php?c=' . $tab)) ?>" class="ccbtns p2make"><?= csrf_field() ?><input type="hidden" name="recipe_id" value="<?= (int)$r['id'] ?>">
        <button class="btn" name="qty" value="1">Make ×1<?php if ($cost > 0): ?> <span class="cbcost">⚡<?= (int)$cost ?></span><?php endif; ?><?php if (gclock_on()): ?> <span class="cbcost">· ready in <?= (int)gclock_jar_days($r) ?> sleep<?= gclock_jar_days($r) === 1 ? '' : 's' ?></span><?php endif; ?></button>
        <?php if ($fit >= 5): ?><button class="btn alt" name="qty" value="5">×5</button><?php elseif ($fit >= 2): ?><button class="btn alt" name="qty" value="2">×2</button><?php endif; ?>
        <?php if ($fit >= 3): ?><button class="btn alt" name="qty" value="all">All <?= $fit ?></button><?php endif; ?>
      </form>
    <?php elseif ($jarsFree < 1): ?><p class="ccneed p2note">The <?= e(P2_KINDS[pantry_kind($r)][0]) ?> room is full. Collect one to start another (the other rooms are separate).</p>
    <?php elseif ($cost > 0 && $now < $cost): ?><p class="ccneed p2note">Too tired: this takes ⚡<?= $cost ?>, you have ⚡<?= $now ?>.</p>
    <?php endif;
    return (string)ob_get_clean();
};
$ingGrid = function (array $r) use ($icons): string {
    $sq = '';
    foreach ($r['ings'] as $i) {
        $it = $icons[$i['slug']] ?? ['name' => $i['name']];
        $fam = part_family_icon((string)$i['slug']);   // 2.7.58: an any-/rare- part family has no item of its own: its family icon, not the placeholder
        $fx = $fam !== null ? ['icon' => $fam, 'rarity' => str_starts_with((string)$i['slug'], 'rare-') ? 'R' : 'C'] : [];
        $have = (int)$i['have']; $need = (int)$i['qty'];
        if ($r['known']) {
            $ok = $have >= $need;
            $sq .= item_square($fx + ['item' => $it, 'name' => (string)$i['name'], 'tag' => 'div', 'class' => 'ccing', 'count' => $have,
                'chips' => [$ok ? ['ok', '✔ uses ' . number_format($need)] : ['short', '✖ short ' . number_format($need - $have)]],
                'vh' => '<span class="vh">' . ($ok ? 'enough' : 'not enough') . ': you have ' . $have . ', the recipe needs ' . $need . '</span>']);
        } elseif ($i['seen']) {
            $sq .= item_square($fx + ['item' => $it, 'name' => (string)$i['name'], 'tag' => 'div', 'class' => 'ccing', 'states' => ['done'], 'chips' => [['note', 'Found']]]);
        } else {
            $sq .= item_square(['item' => $it, 'name' => (string)$i['name'], 'tag' => 'div', 'class' => 'ccing', 'icon' => $fam ?? '❔', 'rarity' => $fx['rarity'] ?? 'C', 'states' => ['off'], 'chips' => [['note', 'Not found yet']]]);
        }
    }
    return item_grid($sq, 'itms--flush ccings p2ings');
};
$ingLine = function (array $r) use ($icons): string {   // phone sheet: one slim line per ingredient instead of the big squares
    if (!$r['known']) return '';
    $o = '';
    foreach ($r['ings'] as $i) {
        $it = $icons[$i['slug']] ?? null; $ok = (int)$i['have'] >= (int)$i['qty'];
        $o .= '<li class="' . ($ok ? 'ok' : 'short') . '"><span class="p2ic">' . ($it ? item_icon($it, 'sm', '-') : (part_family_icon((string)$i['slug']) ?? '❔')) . '</span><span class="p2in">' . e((string)$i['name']) . '</span><b>' . ($ok ? '✔ ' : '✖ ') . (int)$i['have'] . '/' . (int)$i['qty'] . '</b></li>';
    }
    return '<ul class="p2ingcmp" aria-label="Ingredients">' . $o . '</ul>';
};
$when = function (array $r) use ($freeIn): string {
    $s = pantry_seconds($r);
    $jarsFree = $freeIn(pantry_kind($r));
    return '⏱ <b>' . e(pantry_time_text($s)) . '</b> <span class="muted">· ' . ($jarsFree > 0 ? (rw_one_clock() ? 'a jar is free' : 'ready ' . e(date('D j M', time() + $s)) . ' in a free jar') : 'no free jar right now') . '</span>';
};

?>
<?php // v2.4.0: scene-object popovers (craft_pop_html in craft_map.php): the same make forms as the list, split into Can craft / Missing / Unknown
$popAll = []; $popSlug = [];
foreach ($recipes as $r) {
    $acts = $r['known'] ? $make($r) : '';
    $canNow = $r['known'] && str_contains($acts, 'p2make');
    $popSlug[(int)$r['id']] = (string)($r['slug'] ?? '');
    $popAll[] = ['id' => (int)$r['id'], 'name' => (string)$r['name'], 'status' => !$r['known'] ? 'unk' : ($canNow ? 'ok' : 'miss'),
        'item' => $outItems[(int)$r['output_item_id']] ?? null, 'food' => $r['known'] ? item_food_line((string)$r['effects'], $u, false, (int)$r['output_item_id']) : '', 'desc' => $r['known'] ? (string)($r['description'] ?? '') : '',
        'acts' => $acts, 'why' => $r['known'] && !$canNow ? ($r['can'] ? trim(html_entity_decode(strip_tags($acts))) : implode(', ', array_map(fn($i) => $i['name'] . ' ' . (int)$i['have'] . '/' . (int)$i['qty'], array_filter($r['ings'], fn($i) => $i['have'] < $i['qty'])))) : '',
        'ings' => $r['ings'], 'icons' => [], 'found' => count(array_filter($r['ings'], fn($i) => $i['seen'])) . ' of ' . count($r['ings']) . ' ingredients found'];
}
craft_area_header($tab, craft_can_by_obj($tab, $popAll, $popSlug));
echo craft_pop_html($tab, $popAll, $popSlug); ?>
<div class="pantry2">
<div class="p2head">
  <h2 class="p2title" id="shelves">🫙 Pantry <small><?= count($jarsList) ?> jars in use · <?= $jarLimit ?> in each room</small></h2>
  <details class="helpfold p2help"><summary>❓ How the Pantry works</summary><p class="help">One jar holds one batch, and every kind (jam, chutney, pickles, ferments, cordials) has its own room of jars, so a full jam room never stops a pickle. Timers follow your game clock when it is on (counted in sleeps), and nothing spoils. Jam takes 1 sleep, chutney 2, pickles 3, kimchi 5, sauerkraut 7, cordials 14. A recipe appears once you’ve collected every ingredient.</p></details>
</div>

<?php if ($jarLimit > 0): ?>
<section class="p2jars jarstrip" aria-label="Pantry jars">
  <?php // v2.4.4: jars stand on shelves, one shelf per kind that has jars (and the room you are looking at), square slots in a row
  $roomK = $kind !== '' ? $kind : ($sel ? pantry_kind($sel) : 'jam');
  $byKind = [];
  foreach ($jarsList as $j) $byKind[(string)$j['kind']][] = $j;
  $shelves = array_keys($byKind);
  if (!$shelves) $shelves[] = $roomK;   // no jars at all: show the room you are looking at, empty
  usort($shelves, fn($x, $y) => array_search($x, array_keys(P2_KINDS), true) <=> array_search($y, array_keys(P2_KINDS), true));
  foreach ($shelves as $sk): $row = $byKind[$sk] ?? []; $freeN = $freeIn($sk); ?>
  <div class="p2shelf" aria-label="<?= e(P2_KINDS[$sk][0] ?? $sk) ?> room">
    <span class="shlbl"><?= e(P2_KINDS[$sk][0] ?? $sk) ?><b><?= count($row) ?>/<?= $jarLimit ?></b></span>
    <?php foreach ($row as $j): $done = $j['left'] <= 0; ?>
      <div class="p2jar jar jarsq <?= $done ? 'done' : 'busy' ?>" title="<?= e($j['name']) ?> ×<?= (int)$j['qty'] ?>">
        <span class="p2ic"><?= $pic((int)$j['item_id'], 'sm') ?></span>
        <span class="shpn"><span class="vh"><?= e($j['name']) ?> ×<?= (int)$j['qty'] ?>: </span><?= e($j['name']) ?></span>
        <span class="potleft" data-jarleft="<?= (int)$j['left'] ?>"><?= $done ? 'Ready!' : e(pantry_time_text((int)$j['left'])) ?></span>
        <form method="post" action="<?= e(url('crafting.php?c=pantry')) ?>" class="potcollect"<?= $done ? '' : ' hidden' ?>><?= csrf_field() ?>
          <input type="hidden" name="do" value="jar_collect"><input type="hidden" name="jar_id" value="<?= (int)$j['id'] ?>"><button class="btn small">Collect</button></form>
      </div>
    <?php endforeach; ?>
    <?php for ($fi = 0; $fi < $freeN; $fi++): ?><div class="p2jar jar jarsq empty" title="Empty jar"><span class="p2ic" aria-hidden="true">🫙</span><span class="shpn">Empty</span><span class="potleft">free</span></div><?php endfor; ?>
  </div>
  <?php endforeach; ?>
  <form method="post" action="<?= e(url('crafting.php?c=pantry')) ?>" class="p2all" data-jarall<?= $jr >= 2 ? '' : ' hidden' ?>><?= csrf_field() ?><input type="hidden" name="do" value="jar_collect_all"><button class="btn small alt">Collect all</button></form>
</section>
<?php else: [$pc, $pm] = pantry_cost(); ?>
  <div class="box notice">You need a <b>🫙 Pantry</b> to make these: an add-on for your Kitchen (<?= money($pc) ?><?= $pm ? ' + ' . e(upgrade_mats_text($pm)) : '' ?>).</div>
<?php endif; ?>

<?php // v2.4.0: the recipe list is a closed fold (the scene popovers do the work); the jar strip above stays visible ?>
<details class="craftall" id="shelves-all"<?= ($obj || $qs !== '' || isset($_GET['show']) || $kind !== '' || $selId > 0) ? ' open' : '' ?>><summary><b>All preserves</b> <small class="muted"><?= count($ready) ?> ready · <?= count($missing) ?> missing · <?= count($unknown) ?> to discover</small></summary>
<form method="get" action="<?= e(url('inventory.php')) ?>" class="p2search" role="search"><input type="hidden" name="tab" value="craft"><input type="hidden" name="c" value="pantry">
  <?php if ($show !== 'known'): ?><input type="hidden" name="show" value="<?= e($show) ?>"><?php endif; ?>
  <?php if ($kind !== ''): ?><input type="hidden" name="k" value="<?= e($kind) ?>"><?php endif; ?>
  <?php if ($obj): ?><input type="hidden" name="o" value="<?= e($obj['id']) ?>"><?php endif; ?>
  <label class="vh" for="p2q">Search recipes</label>
  <input id="p2q" type="search" name="q" value="<?= e($qs) ?>" placeholder="🔍 Search <?= count($ready) + count($missing) ?> recipes…" autocomplete="off">
</form>
<nav class="chips p2show" aria-label="Which recipes">
  <?php foreach (['known' => ['All known', count($ready) + count($missing)], 'ready' => ['✅ Can make', count($ready)], 'missing' => ['📋 Missing', count($missing)], 'unknown' => ['❔ To discover', count($unknown)]] as $k => [$l, $n]): ?>
    <a class="<?= $show === $k ? 'on' : '' ?>" href="<?= e($link(['show' => $k === 'known' ? '' : $k, 'r' => ''])) ?>"><?= $l ?> <small><?= $n ?></small></a>
  <?php endforeach; ?>
</nav>
<nav class="chips p2kinds" aria-label="Kind">
  <a class="<?= $kind === '' ? 'on' : '' ?>" href="<?= e($link(['k' => '', 'r' => ''])) ?>">All</a>
  <?php foreach (P2_KINDS as $k => [$l, $ds]): ?><a class="<?= $kind === $k ? 'on' : '' ?>" href="<?= e($link(['k' => $k, 'r' => ''])) ?>"><?= $l ?> <small><?= (int)($kindN[$k] ?? 0) ?></small></a><?php endforeach; ?>
</nav>

<?php if ($obj) echo craft_obj_line($obj, $link(['o' => '', 'r' => '']) . '#shelves', count($list)); ?>
<?php if (!$list): ?>
  <p class="muted"><?= ['known' => 'No recipes yet.', 'any' => 'Nothing here.', 'ready' => 'Nothing you can make right now. Check 📋 Missing to see what to gather.', 'missing' => 'Nothing missing: everything you know, you can make.', 'unknown' => 'You’ve discovered every recipe here!'][$show] ?></p>
<?php else: ?>
<div class="p2md">
  <ul class="p2list" aria-label="Recipes">
    <?php foreach ($list as $r): $isSel = $sel && (int)$sel['id'] === (int)$r['id'];
      $shortN = array_sum(array_map(fn($i) => max(0, $i['qty'] - $i['have']), $r['ings'])); ?>
      <li><a class="p2row <?= !$r['known'] ? 'unk' : ($r['can'] ? 'ok' : 'miss') ?><?= $isSel ? ' sel' : '' ?>" href="<?= e($link(['r' => (string)$r['id']])) ?>#p2d"<?= $isSel ? ' aria-current="true"' : '' ?>>
        <span class="p2ic"><?= $r['known'] ? $pic((int)$r['output_item_id'], 'sm') : '❔' ?></span>
        <span class="p2rm"><b><?= e($r['name']) ?><?= !empty($r['new']) ? ' <span class="tag">new!</span>' : '' ?></b>
          <small><?= e(pantry_time_text(pantry_seconds($r))) ?> · <?= (int)$r['output_qty'] ?> jars<?php if ($r['known'] && !$r['can']): ?> · <span class="p2short">short <?= $shortN ?></span><?php endif; ?></small></span>
        <i class="p2dot" aria-hidden="true"></i><span class="vh"><?= !$r['known'] ? 'not discovered' : ($r['can'] ? 'you can make this' : 'missing ingredients') ?></span>
      </a></li>
    <?php endforeach; ?>
  </ul>

  <?php if ($sel): $sk = $kindOf($sel); ?>
  <section class="p2det box <?= !$sel['known'] ? 'unk' : ($sel['can'] ? 'ok' : 'miss') ?>" id="p2d" aria-label="Selected recipe">
    <details class="p2sheet" open>
      <summary class="p2dh">
        <span class="p2big"><?= $sel['known'] ? $pic((int)$sel['output_item_id'], 'lg') : '❔' ?></span>
        <span class="p2dt"><b class="p2name"><?= e($sel['name']) ?></b>
          <span class="p2tags"><span class="tag">🫙 preserve</span> <span class="tag"><?= e(P2_KINDS[$sk][0]) ?></span></span>
          <?php if ($sel['known']): ?><small class="p2sub">Makes <?= (int)$sel['output_qty'] ?> jars · <?= e(buff_text($sel['effects'], $u, true, (int)$sel['output_item_id'])) ?></small><?php endif; ?></span>
        <span class="p2grab" aria-hidden="true"></span><span class="p2chev" aria-hidden="true">▾</span>
      </summary>
      <?php if ($sel['known']): ?><p class="p2fit"><?= $when($sel) ?></p><?php endif; ?>
      <p class="ccingh p2ingh">Ingredients</p>
      <?= $ingGrid($sel) ?>
      <?= $ingLine($sel) ?>
    </details>
    <div class="p2acts"><?= $make($sel) ?></div>
  </section>
  <?php endif; ?>
</div>
<?php endif; ?>
</details>
</div>
<?php
}
