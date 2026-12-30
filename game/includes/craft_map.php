<?php
declare(strict_types=1);
/**
 * v2.3.3: the Crafting "area map". With no ?c= the Crafting tab shows one picture card per area (Stitched Toy scenes, assets/img/craftmap/);
 * inside an area a compact strip of the same pictures switches area, an "All areas" button goes back, and the area's scene has tappable
 * objects (plain links to that area's list, filtered by ?q= or the Pantry's ?k=). Everything is a real link, so it works without JS.
 * Scene art and hotspot boxes: includes/data/craft_scenes.php (percent of the picture; the matching .hs-<area>-<id> rules sit in style.css because the CSP blocks inline styles). Called from craft_view(), craft_shelves() and pantry_view().
 */
require_once __DIR__ . '/crafting.php';

function craft_scenes(): array
{
    static $s = null;
    return $s ??= require __DIR__ . '/data/craft_scenes.php';
}

/** v2.3.7: does a recipe slug match an object's tag list (fnmatch globs like "pickled-*")? */
function craft_tag_match(array $globs, string $slug): bool
{
    foreach ($globs as $g) if (fnmatch($g, $slug)) return true;
    return false;
}

/** v2.3.7: the scene object picked by ?o= in this area, or null: ['id', 'label', 'globs']. Only objects with a tag list count. */
function craft_obj_pick(string $tab): ?array
{
    $o = (string)($_GET['o'] ?? '');
    if ($o === '') return null;
    foreach (craft_scenes()[$tab]['hot'] ?? [] as [$id, $label, , , , , $to]) {
        if ($id === $o && is_array($to)) return ['id' => $id, 'label' => $label, 'globs' => $to];
    }
    return null;
}

/** v2.3.7: the "Showing: <object> · Show all" line above a filtered list. */
function craft_obj_line(array $obj, string $clearUrl, int $n): string
{
    return '<p class="cmap-on"><span>Showing <b>' . e($obj['label']) . '</b>: ' . $n . ' recipe' . ($n === 1 ? '' : 's') . '</span> <a class="btn small alt" href="' . e($clearUrl) . '">Show all</a></p>';
}

/**
 * v2.3.7: ready recipes per category for the landing badges, from ONE craft_recipes() pass over every category (was one pass per area, six
 * on the landing). The pass also saves newly discovered recipes, so it runs before the known counts. No cross-request cache on purpose:
 * the satchel changes from many places and a stale "3 ready" would mislead.
 */
function craft_map_ready(int $uid, ?array $u = null): array
{
    $n = [];
    $u ??= q_one('SELECT * FROM users WHERE id = ?', [$uid]) ?: [];
    // 2.7.04: "ready" means you can really make it now (the same test as the shelf's Ready tab): ingredients AND energy AND a free pot AND the cooking fee.
    // It used to count anything you held the ingredients for, so the workshop "!" sat there while you were too tired, the pots were full or a feast needed a bigger Kitchen.
    $energy = (int)($u['energy'] ?? 0);
    $coins = (int)($u['coins'] ?? 0);
    $feastsOk = null;
    $potsFree = null;
    foreach (craft_recipes($uid) as $r) {
        if (!$r['known'] || !$r['can']) continue;
        $cat = (string)$r['category'];
        $slug = (string)($r['slug'] ?? '');
        if (recipe_shut_text($uid, $slug) !== '') continue;
        if (str_starts_with($slug, 'feast-')) {
            $feastsOk ??= (bool)user_building_bonus($uid, 'kitchen')['feasts'];
            if (!$feastsOk) continue;
        }
        $tier = $cat === 'cooking' ? (string)($r['tier'] ?: 'meal') : '';
        $cost = craft_energy_cost($u, $cat, (int)$r['energy'], $tier, $slug);
        $fit = craft_fit($r['ings'], $cost, $energy);
        if ($tier === 'feast') { $fee = max(0, (int)setting('feast_petal_fee')); if ($fee > 0) $fit = min($fit, intdiv($coins, $fee)); }
        if ($cat === 'cooking' && cook_pots_on()) {
            $potsFree ??= max(0, cook_pot_limit($u) - cook_pots_busy($uid));
            $fit = min($fit, $potsFree);
        }
        if ($fit >= 1) $n[$cat] = ($n[$cat] ?? 0) + 1;
    }
    return $n;
}

/** One line of facts per area for the map cards: have/total known, a lock if the building is missing, ready counts. */
function craft_map_facts(array $u): array
{
    $uid = (int)$u['id'];
    $stations = craft_stations($uid);
    $readyN = craft_map_ready($uid, $u);
    $counts = [];
    foreach (q('SELECT r.category, COUNT(*) AS total, COUNT(ur.id) AS have FROM recipes r
                LEFT JOIN user_recipes ur ON ur.recipe_id = r.id AND ur.user_id = ? GROUP BY r.category', [$uid])->fetchAll() as $c) $counts[$c['category']] = $c;
    require_once __DIR__ . '/pantry.php';
    $jarLimit = pantry_jar_limit($uid);
    if ($jarLimit < 1) $stations['pantry'] = 0;
    $out = [];
    foreach (CRAFT_CATEGORIES as $k => [$label, $icon, $building]) {
        $have = (int)($counts[$k]['have'] ?? 0);
        $total = (int)($counts[$k]['total'] ?? 0);
        $badge = '';
        $locked = $stations[$k] === 0;
        if ($locked) {
            $badge = $k === 'pantry' ? 'Needs a Pantry' : 'Needs a ' . (BUILDINGS[$building][0] ?? 'building');
        } elseif ($k === 'pantry') {
            require_once __DIR__ . '/pal_jobs.php'; pj_settle_pantry($uid);
            $jars = pantry_jars_list($uid);
            $done = count(array_filter($jars, fn($j) => $j['left'] <= 0));
            $badge = $done ? $done . ' jar' . ($done > 1 ? 's' : '') . ' done' : (count($jars) ? count($jars) . ' in use' : '');
        } else {
            $ready = $readyN[$k] ?? 0;
            if ($ready) $badge = $ready . ' ready';
        }
        $out[$k] = ['label' => $label, 'icon' => $icon, 'have' => $have, 'total' => $total, 'locked' => $locked, 'badge' => $badge];
    }
    return $out;
}

/** The landing view: every area as a picture card. */
function craft_map_landing(array $u): void
{
    $facts = craft_map_facts($u);
    $scenes = craft_scenes();
    ?>
<section class="cmap cmap-land" aria-label="Crafting areas">
  <h2 class="cmap-h">Where to craft?</h2>
  <p class="help cmap-sub">Pick an area.</p>
  <ul class="cmap-grid">
  <?php foreach ($facts as $k => $f): ?>
    <li><a class="cmap-card<?= $f['locked'] ? ' cmap-off' : '' ?>" href="<?= e(url('inventory.php?tab=craft&c=' . $k)) ?>">
      <span class="cmap-pic"><img src="<?= e(url('assets/img/craftmap/' . $k . '-t2.png')) ?>" srcset="<?= e(url('assets/img/craftmap/' . $k . '-t2.png')) ?> 225w, <?= e(url('assets/img/craftmap/' . $k . '-t.png')) ?> 450w" sizes="(orientation: landscape) 115px, 170px" alt="" width="225" height="150" loading="lazy">
        <?php if ($f['badge'] !== ''): ?><span class="cmap-badge<?= $f['locked'] ? ' cmap-lockb' : '' ?>"><?= $f['locked'] ? 'Locked: ' : '' ?><?= e($f['badge']) ?></span><?php endif; ?></span>
      <span class="cmap-name"><?= e($f['label']) ?></span>
      <progress class="cmap-bar" max="<?= max(1, $f['total']) ?>" value="<?= $f['have'] ?>" aria-hidden="true"></progress>
      <span class="cmap-count"><?= $f['have'] ?> of <?= $f['total'] ?> known<?= $f['locked'] ? ', locked' : '' ?><span class="vh"><?= $f['badge'] !== '' ? ', ' . e($f['badge']) : '' ?></span></span>
    </a></li>
  <?php endforeach; ?>
  </ul>
</section>
<?php
}

/** Inside an area: "All areas", the picture strip and the scene with tappable objects. $tab = the open area. */
function craft_area_header(string $tab, array $canBy = []): void
{
    if (!empty($GLOBALS['craft_in_popover'])) return;   // the workshop popover is already one area
    $scenes = craft_scenes();
    $sc = $scenes[$tab] ?? null;
    $qs = fn(string $to) => 'inventory.php?tab=craft&c=' . $tab . '&' . $to . '#shelves';
    ?>
<nav class="cmap cmap-in" aria-label="Crafting areas">
  <a class="cmap-all" href="<?= e(url('inventory.php?tab=craft')) ?>"><span aria-hidden="true">🗺️</span> All areas</a>
  <ul class="cmap-strip">
  <?php foreach (CRAFT_CATEGORIES as $k => [$l]): ?>
    <li><a href="<?= e(url('inventory.php?tab=craft&c=' . $k)) ?>"<?= $k === $tab ? ' aria-current="page"' : '' ?>><img src="<?= e(url('assets/img/craftmap/' . $k . '-t3.png')) ?>" alt="" width="68" height="45" loading="lazy"><span><?= e($l) ?></span></a></li>
  <?php endforeach; ?>
  </ul>
</nav>
<?php if ($sc): ?>
<figure class="cmap-scene">
  <img src="<?= e(url('assets/img/craftmap/' . $tab . '.png')) ?>" alt="<?= e($sc['alt']) ?>" width="900" height="600">
  <?php if ($tab === 'cooking' && mark_hooks_on() && ($mkU = current_user())) {   // A6 look (lasting marks): steam over a busy pot
      require_once __DIR__ . '/stop_mark_looks.php';
      [$mkCss, $mkSvg] = mark_looks_host((int)$mkU['id'], 'kitchen', ['cook_busy' => fn() => cook_pots_on() && cook_pots_busy((int)$mkU['id']) > 0]);
      if ($mkSvg !== '') echo $mkCss . '<svg class="mkl-kit" viewBox="0 0 900 600" preserveAspectRatio="none" aria-hidden="true" focusable="false">' . $mkSvg . '</svg>';
  } ?>
  <?php $pick = (string)($_GET['o'] ?? '');
  foreach ($sc['hot'] as [$id, $label, $x, $y, $w, $h, $to]): $tag = is_array($to); ?>
    <a class="cmap-hs hs-<?= e($tab . '-' . $id) ?>" href="<?= e(url($qs($tag ? 'o=' . $id : $to))) ?>"<?= $tag ? ' data-pop="pop-' . e($tab . '-' . $id) . '"' : '' ?> aria-label="<?= e($label) . (!empty($canBy[$id]) ? ': ' . (int)$canBy[$id] . ' you can make now' : '') ?>"<?= $tag && $pick === $id ? ' aria-current="true"' : '' ?>><span><?= e($label) ?></span><?= !empty($canBy[$id]) ? '<b class="cmap-bang" aria-hidden="true" title="' . (int)$canBy[$id] . ' you can make now">!</b>' : '' ?></a>
  <?php endforeach; ?>
</figure>
<?php endif;
}


/**
 * v2.4.0: one popover (<dialog>) per tagged scene object: what you can make with it, in three tabs (Can craft / Missing / Unknown).
 * $all = the entries from sh_craft_entries() (status ok | miss | unk), $slugOf = recipe id => slug. Craft right in the popover (same forms as the shelf).
 * The dialogs are hidden until craftpop.js opens them; without JS the hotspot link (?o=) still filters the shelf list.
 */
function craft_pop_html(string $tab, array $all, array $slugOf): string
{
    if (!empty($GLOBALS['craft_in_popover'])) return '';
    $h = '';
    foreach (craft_scenes()[$tab]['hot'] ?? [] as [$id, $label, , , , , $to]) {
        if (!is_array($to)) continue;
        $tabs = ['can' => [], 'miss' => [], 'unk' => []];
        foreach ($all as $e) {
            if (!craft_tag_match($to, $slugOf[(int)$e['id']] ?? '')) continue;
            $tabs[$e['status'] === 'ok' ? 'can' : ($e['status'] === 'unk' ? 'unk' : 'miss')][] = $e;
        }
        if (!array_filter($tabs)) continue;
        $first = $tabs['can'] ? 'can' : ($tabs['miss'] ? 'miss' : 'unk');
        $dom = 'pop-' . $tab . '-' . $id;
        $h .= '<dialog class="picker craftpop" id="' . e($dom) . '" aria-labelledby="' . e($dom) . '-t"><div class="pickbox">'
            . '<div class="pickhead"><h3 id="' . e($dom) . '-t">' . e($label) . '</h3><button type="button" class="pickx" data-pop-close aria-label="Close">✕</button></div>'
            . ($tab !== 'pantry' ? '<p class="cppal"><a href="' . e(url('paljobs.php?station=' . $tab . ':' . $id . '#pjt-station')) . '">🧩 Let a pal work here</a></p>' : '')
            . '<div class="cptabs" role="tablist">';
        foreach (['can' => 'Can craft', 'miss' => 'Missing', 'unk' => 'Unknown'] as $k => $tl)
            $h .= '<button type="button" role="tab" class="cptab" data-ptab="' . $k . '" aria-selected="' . ($k === $first ? 'true' : 'false') . '">' . $tl . ' <small>' . count($tabs[$k]) . '</small></button>';
        $h .= '</div>';
        foreach ($tabs as $k => $rows) {
            $h .= '<div class="cppanel" role="tabpanel" data-ppanel="' . $k . '"' . ($k === $first ? '' : ' hidden') . '>';
            if (!$rows) $h .= '<p class="muted cpempty">' . ['can' => 'Nothing you can make right now.', 'miss' => 'Nothing missing.', 'unk' => 'Nothing left to discover here.'][$k] . '</p>';
            foreach ($rows as $e) {
                $ico = $k === 'unk' ? '❔' : ($e['item'] ? str_replace(' alt="-"', ' alt=""', item_icon($e['item'], 'lg', '-')) : '');
                $h .= '<div class="cprow"><span class="cpico" aria-hidden="true">' . $ico . '</span><div class="cpin"><b>' . e($e['name']) . '</b>';
                if ($k !== 'unk' && $e['food'] !== '') $h .= '<span class="cpfx">' . e($e['food']) . '</span>';
                if ($k !== 'unk' && $e['desc'] !== '') $h .= '<span class="cpdesc muted">' . e($e['desc']) . '</span>';
                if ($k === 'miss') $h .= '<span class="cpneed">' . e($e['why']) . '</span>';
                if ($k === 'unk') { if (!empty($e['ings'])) { require_once __DIR__ . '/shelves.php'; $h .= '<span class="cpneed">' . sh_unk_ing_html($e['ings'], $e['icons'] ?? []) . '</span>'; } $h .= '<span class="cpneed muted">' . e($e['found']) . '. Collect them all to discover it.</span>'; }
                $h .= '</div>' . ($k === 'can' ? '<div class="cpact">' . $e['acts'] . '</div>' : '') . '</div>';
            }
            $h .= '</div>';
        }
        $h .= '</div></dialog>';
    }
    return $h;
}


/** v2.4.0: scene object id => how many recipes you can make right now with it (status ok), for the green "!" on the object. */
function craft_can_by_obj(string $tab, array $all, array $slugOf): array
{
    $out = [];
    foreach (craft_scenes()[$tab]['hot'] ?? [] as [$id, , , , , , $to]) {
        if (!is_array($to)) continue;
        foreach ($all as $e) if ($e['status'] === 'ok' && craft_tag_match($to, $slugOf[(int)$e['id']] ?? '')) $out[$id] = ($out[$id] ?? 0) + 1;
    }
    return $out;
}
