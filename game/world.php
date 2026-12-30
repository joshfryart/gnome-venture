<?php
declare(strict_types=1);
require __DIR__ . '/includes/bootstrap.php';
require_once __DIR__ . '/includes/adventure.php';
require_once __DIR__ . '/includes/explore.php';   // v0.7.84: region_lands(), stop_near_land()
require_once __DIR__ . '/includes/roads.php';
require_once __DIR__ . '/includes/maps.php';
require_once __DIR__ . '/includes/place_ui.php';
require_once __DIR__ . '/includes/closed_roads.php';   // 2.9.8: region_closed(), closed_tag_html()
/** Rework: the World page is one screen: a painted map on the left (above when upright), one card on the right. $r: that region's own map; $goId: the way to a place; $card: the region the card is about. */
function world5_html(array $u, array $node, ?int $r, int $goId, int $card): string
{
    $go = $goId ? q_one('SELECT id, region_id FROM locations WHERE id = ?', [$goId]) : null;
    $mapOf = $go ? (int)$go['region_id'] : $r;
    if ($mapOf) {
        $map = region_map_block($u, $mapOf, $goId, $goId > 0, (int)($_GET['near'] ?? 0), (int)($_GET['at'] ?? 0));
        $left = '<div class="w5-region" id="regionmap">' . $map . '</div>';
        $side = ($go ? world5_unfound_html($u, $node, $goId) ?: world5_quick_html($u, $goId) . dest_panel($u, $goId) : world5_card_html($u, $node, $mapOf, true)) . '<a class="btn w5-back" href="' . e(url('world.php?c=' . $mapOf)) . '"><i>🌍</i> The whole world</a>';
    } else {
        $left = '<div class="w5-world" id="worldmap">' . str_replace(['world.php?tab=map&amp;r=', 'class="mapzoom"'], ['world.php?c=', 'class="w5-map"'], world_map_svg($u, $card))   /* the whole world fits: no zoom, and a region opens its card */ . '</div>' . world5_bar_html($u, $node);
        $side = world5_card_html($u, $node, $card, false);
    }
    return '<div class="tr5 w5"><div class="tr5-map">' . $left . '</div><section class="tr5-side">' . $side . '</section></div>';
}

/** A place off the road that nobody has shown the gnome yet: from which stop to wander. '' when it is found or on the road. */
function world5_unfound_html(array $u, array $node, int $id): string
{
    $l = q_one('SELECT * FROM locations WHERE id = ?', [$id]);
    if (!$l || on_road($id) || place_known((int)$u['id'], $l)) return '';
    $from = q("SELECT a.id, a.name FROM routes r JOIN locations a ON a.id = r.a_id WHERE r.kind = 'side' AND r.b_id = ? ORDER BY a.id = ? DESC, r.id", [$id, (int)$node['id']])->fetch();
    if (!$from) return '';
    $here = (int)$from['id'] === (int)$node['id'];
    return '<div class="tr5-card w5-dark"><p class="w5-lamp">🌿</p><h3>' . e(mend_place($l) ? (string)$l['name'] : 'A place not found yet') . '</h3><p>Hidden off the road by ' . e((string)$from['name']) . '. ' . ($here ? 'Wander a little and you will find it.' : 'Go there and wander.') . '</p></div>'
        . '<div class="tr5-main">' . ($here && can_wander_from((int)$node['id'])
            ? '<form method="post" action="' . e(url('adventure.php')) . '">' . csrf_field() . '<input type="hidden" name="do" value="explore"><button class="btn">🌿 Wander · ⚡1</button></form>'
            : '<a class="btn" href="' . e(url('world.php?go=' . (int)$from['id'])) . '">🧭 To ' . e((string)$from['name']) . '</a>') . '</div>';
}

/** The quick way to a place, when there is one: the inn's cart, the Standing Stones. */
function world5_quick_html(array $u, int $id): string
{
    foreach (place_travel_list($u) as $t) if ((int)$t['loc']['id'] === $id) {
        return '<div class="tr5-main"><form method="post" action="' . e(url('world.php')) . '">' . csrf_field() . '<input type="hidden" name="do" value="quick"><input type="hidden" name="loc" value="' . $id . '"><button class="btn">' . e(place_travel_label($t)) . '</button></form></div>';
    }
    return '';
}

/** Under the world map: where you stand and what to do from here. */
function world5_bar_html(array $u, array $node): string
{
    require_once __DIR__ . '/includes/letters.php';
    $tile = fn(string $url, string $icon, string $label): string => '<a class="btn" href="' . e(url($url)) . '"><i>' . $icon . '</i>' . $label . '</a>';
    $o = '';
    if (can_wander_from((int)$node['id']) && ts($u['community_shift_until'] ?? null) <= time()) $o .= '<form method="post" action="' . e(url('adventure.php')) . '">' . csrf_field() . '<input type="hidden" name="do" value="explore"><button class="btn"><i>🌿</i>Wander</button></form>';
    $o .= $tile('world.php?tab=gather', '🧺', 'Gather') . $tile('world.php?tab=markets', '🏪', 'Shops');
    $letter = letters_box($u);
    if (str_contains($letter, 'letter-find')) $o .= '<form method="post" action="' . e(url('letters.php')) . '">' . csrf_field() . '<input type="hidden" name="do" value="look"><button class="btn gold"><i>📬</i>Lift the stone</button></form>';
    elseif ($letter !== '') $o .= $tile('letters.php', '📬', 'Letter');   // '' in the app: the Morning card tells of it
    $ds = dest_status($u);
    return '<div class="w5-bar"><p class="w5-you">🎩 <a href="' . e(url('here.php')) . '">' . e((string)$node['name']) . '</a>'
        . ($ds ? ' <a class="w5-dest" href="' . e(url('world.php?go=' . (int)$ds[0]['id'])) . '">🏁 ' . e(dest_name((int)$u['id'], $ds[0])) . '</a>' : '') . '</p>'
        . '<div class="tr5-acts">' . $o . '</div></div>';
}

/** The card of one region: its lamp in the ring of what is mended, its places with their steps, one main button. */
function world5_card_html(array $u, array $node, int $rid, bool $onMap): string
{
    $reg = q_one('SELECT * FROM regions WHERE id = ?', [$rid]);
    if (!$reg) return '';
    $code = (string)$reg['code'];
    $m = map2_region_state($u, $reg);
    $here = (int)($node['region_id'] ?? 0) === $rid;
    $ring = '<svg class="w5-ring" viewBox="-26 -26 52 52" role="img" aria-label="' . $m['pct'] . '% mended"><circle r="21" fill="#1d130a" stroke="#4a3018" stroke-width="6"/>'
        . ($m['pct'] > 0 ? '<circle r="21" fill="none" stroke="#a8dc5f" stroke-width="6" pathLength="100" stroke-dasharray="' . $m['pct'] . ' 100" transform="rotate(-90)"/>' : '') . map2_lamp_shape($m['lit']) . '</svg>';
    $h = '<header class="tr5-sign w5-sign">' . $ring . '<div><h1>' . e((string)$reg['gnomish_name']) . '</h1><p class="tr5-chips"><span>Folk about level ' . (R5_FLOOR[(string)$reg['code']] ?? 1) . '</span>'
        . ($m['open'] ? '<span>' . $m['pct'] . '% mended</span>' : '') . '</p></div></header>';
    $shut = region_closed($u, $rid);
    if (!$m['open'] || $shut) {
        $words = $shut ? $shut['short'] : mend_dark_line($code);
        return $h . '<div class="tr5-card w5-dark"><p class="w5-lamp">' . '<svg viewBox="-16 -16 32 32" aria-hidden="true">' . map2_lamp_shape(false) . '</svg></p><h3>The road there is dark.</h3><p>' . e($words) . '.</p></div>';
    }
    $h .= '<div class="tr5-card w5-places">' . world5_places_html($u, $node, $code) . '</div>';
    $see = 'world.php?r=' . $rid;
    if ($here) return $h . ($onMap ? '' : '<div class="tr5-main"><a class="btn" href="' . e(url($see)) . '">🗺️ Open the map</a></div>');
    if (!can_fast_travel($u, $rid)) return $h . '<div class="tr5-main">' . (($t = mend_town($code)) ? '<a class="btn" href="' . e(url('world.php?go=' . (int)$t['id'])) . '">Walk there</a>' : '<p class="trailnoway">Walk there once. After that you can hop back any time.</p>') . '</div>' . ($onMap ? '' : world5_see_html($see));
    $cost = seek_travel_cost($u, $rid);
    return $h . '<div class="tr5-main"><form method="post" action="' . e(url('world.php')) . '">' . csrf_field() . '<input type="hidden" name="do" value="travel"><input type="hidden" name="region_id" value="' . $rid . '"><button class="btn">🧭 Travel · '
        . ($cost > 0 ? money($cost) : 'free') . '</button></form></div>' . ($onMap ? '' : world5_see_html($see));
}

function world5_see_html(string $see): string
{
    return '<a class="btn w5-back" href="' . e(url($see)) . '"><i>🗺️</i> Open the map</a>';
}

/** The places to mend in a region, each with its steps as dots; a tap shows the way there. */
function world5_places_html(array $u, array $node, string $code): string
{
    $uid = (int)$u['id'];
    $places = mend_places_of($code);
    $done = mend_done_map($uid, array_keys($places));
    $h = '';
    foreach ($places as $id => $l) {
        $of = (int)mend_place($l)['steps']; $n = min($of, count($done[$id] ?? []));
        $h .= world5_place_html($node, $id, (string)$l['name'], $n, $of, place_known($uid, $l), $l['kind'] === 'haven' ? '🏕️' : '🏡');
    }
    if ($lm = mend_great_lm($code)) {
        $lit = mend_lamp_lit($uid, $code);
        $h .= world5_place_html($node, (int)$lm['location_id'], (string)$lm['name'], $lit ? 1 : 0, 1, mend_great_open($uid, $code) || $lit, '🏮');
    }
    return '<ul>' . $h . '</ul>';
}

function world5_place_html(array $node, int $id, string $name, int $n, int $of, bool $known, string $icon): string
{
    $here = (int)$node['id'] === $id;
    $body = '<i>' . ($here ? '🎩' : $icon) . '</i><b>' . e($name) . '</b><span class="w5-dots" role="img" aria-label="' . $n . ' of ' . $of . ' mended">' . str_repeat('<s class="on"></s>', $n) . str_repeat('<s></s>', $of - $n) . '</span>';
    return '<li class="' . ($known ? '' : 'far') . ($here ? ' here' : '') . '"><a href="' . e(url($here ? 'here.php' : 'world.php?go=' . $id)) . '">' . $body . '</a></li>';
}

$u = require_login();

if (is_post()) {
    csrf_check();
    refresh_energy($u);
    $do = (string)($_POST['do'] ?? '');
    if ($do === 'travel') {
        [$ok, $msg] = travel_to($u, (int)($_POST['region_id'] ?? 0));
        flash($msg, $ok ? 'ok' : 'err');
        if ($ok) redirect('here.php');   // landed: show the place you arrived in
    } elseif ($do === 'quick') {   // the inn's cart, or the stones
        [$ok, $msg] = place_travel_to($u, (int)($_POST['loc'] ?? 0));
        flash($msg, $ok ? 'ok' : 'err');
        if ($ok) redirect('here.php');
    } elseif ($do === 'deed') {
        [$ok, $msg] = buy_land_deed($u, player_node($u));
        flash($msg, $ok ? 'ok' : 'err');
        if ($ok) redirect('garden.php');
    } elseif ($do === 'ppal_collect') {   // v2.0.92: a Puzzle Pal waiting at the place you stand in
        require_once __DIR__ . '/includes/puzzle_pals.php';
        [$ok, $box] = ppal_spawn_collect($u, (int)(player_node($u)['id'] ?? 0));
        if ($ok) $_SESSION['event_box'] = $box; else flash((string)$box, 'err');
    } elseif ($do === 'set_region' && empty($u['region_id'])) {
        $rid = (int)($_POST['region_id'] ?? 0);
        if (q_val('SELECT 1 FROM regions WHERE id = ?', [$rid])) {
            db()->beginTransaction();
            q('UPDATE users SET region_id = ? WHERE id = ? AND region_id IS NULL', [$rid, $u['id']]);
            give_home_seeds((int)$u['id'], $rid);
            if (db()->inTransaction()) db()->commit();
            flash('Welcome home! You’ve received seeds from your home region.');
        }
    }
    redirect(active_expedition((int)$u['id']) ? 'adventure.php' : 'world.php');   // v2.3.94: a walk (or a villager met on the road) waits on the adventure page
}
require_once __DIR__ . '/includes/items.php';   // v1.5.2: ph_or_emoji

refresh_energy($u);
if (active_expedition((int)$u['id'])) road_bounce();
$node = player_node($u);
$u = q_one('SELECT * FROM users WHERE id = ?', [$u['id']]);
unlock_entries((int)$u['id'], 'village:' . $node['slug']);
unlock_entries((int)$u['id'], 'landmark:' . $node['slug']);
if (!empty($node['region_id'])) record_region_visit((int)$u['id'], (int)$node['region_id']);
$home = home_region($u);
$here = player_location($u);
$guidedRegions = guide_regions((int)$u['id']);

$regionList = all_regions();
// v0.7.47: "Where you are" and the world map are one page; Markets stays a tab
$tab = in_array($_GET['tab'] ?? '', ['markets', 'gather', 'travel', 'map', 'seasons'], true) ? (string)$_GET['tab'] : 'go';   // v2.0.61: Go / Map / Gather / Shops; old here, travel and seasons links still land
if ($tab === 'seasons') redirect('town.php?view=stop&tab=seasons#seasons');   // Seasons & weather live on the Stop tab now
$travelOpen = $tab === 'travel';   // old links to the Fast travel tab open the fold on Go
if ($tab === 'travel') $tab = 'go';
require_once __DIR__ . '/includes/seek.php';
$travelBase = (int)round((int)setting('travel_cost') * (100 - calling_perk($u, 'fast_travel_discount')) / 100);   // v1.2.2: the price after your calling's discount
if (isset($_GET['seek'])) {   // v0.7.97: choose what to seek (directions only)
    $sk = (string)$_GET['seek'];
    if ($sk === 'off' || $sk === '') unset($_SESSION['seek']);
    elseif (isset(seek_catalog((int)$u['id'])[$sk])) $_SESSION['seek'] = $sk;
}
[$GLOBALS['gv_seek_regions'], $GLOBALS['gv_seek_stops']] = seek_map_marks($u);
require_once __DIR__ . '/includes/destination.php';   // v0.7.98
if (($_GET['dest'] ?? '') === 'off') { dest_set((int)$u['id'], 0); $u['dest_id'] = null; }
$goId = (int)($_GET['go'] ?? 0);
$selRegion = (int)($_GET['r'] ?? 0) ?: null;
if ($selRegion === null && ($_GET['tab'] ?? '') === 'map' && !isset($_GET['w']) && gnav_on()) $selRegion = (int)($node['region_id'] ?? 0) ?: null;   // v2.5.99: the Map tab (and GPS "Pick a place on the map") opens on the region you are in first; ?w=1 is the world map
if ($selRegion !== null && !isset($_GET['tab'])) $tab = 'map';   // v1.6.6: maps have their own tab; old ?r= links land there
$gn = gnav_on();   // v2.5.30: graphical navigation: the World page is the world map first (the Go stack lives on the Here page)
if ($gn && !isset($_GET['tab']) && !$goId && !isset($_GET['seek'])) $tab = 'map';
$worldOpen = isset($_GET['w']);   // v1.6.6: ?w=1 opens the world map fold
$lvl = (int)$u['level'];
/** A level badge: green at or below your level, amber a little above, red well above. */
$badge = function (int $min, int $max = 0) use ($lvl): string {
    $max = max($min, $max);
    $cls = $min <= $lvl ? 'ok' : ($min <= $lvl + 4 ? 'warn' : 'bad');
    return '<span class="lvbadge ' . $cls . '" title="Danger level' . ($cls === 'ok' ? ': fine for you' : ($cls === 'warn' ? ': a bit above your level' : ': well above your level')) . '">Lv ' . $min . ($max > $min ? '–' . $max : '') . ' <small class="muted">' . ($cls === 'ok' ? 'fine for you' : ($cls === 'warn' ? 'a bit high' : 'too high')) . '</small></span>';
};

page_header('World');
if (rw_on() && $gn && $home && map_v2_world_on() && ($tab === 'map' || $tab === 'go')) {
    echo world5_html($u, $node, isset($_GET['r']) ? $selRegion : null, $goId, (int)($_GET['c'] ?? 0) ?: ((int)($node['region_id'] ?? 0) ?: (int)$home['id']));
    page_footer();
    exit;
}
?>
<?php if (!$gn): ?>
<?= place_switcher_html($node, 'world') ?>
<?php if (gnav_on()) { require_once __DIR__ . '/includes/here_view.php'; echo gnav_tools_html($u, 'world.php'); }   // graphical navigation: Fast travel + GPS up front ?>
<?php $mapCode = !empty($node['region_id']) ? (string)q_val('SELECT code FROM regions WHERE id = ?', [$node['region_id']]) : ''; ?>
<?php $hdrArt = ($mapCode !== '' && map_v2_region_on($mapCode) && is_file(__DIR__ . '/assets/img/scenes/map2-' . $mapCode . '.png')) ? 'map2-' . $mapCode . '.png' : (is_file(__DIR__ . '/assets/img/scenes/map-' . $mapCode . '.png') ? 'map-' . $mapCode . '.png' : (map_v2_world_on() ? 'map2-world.png' : 'map-world.png'));   // 2.8.95: the banner follows Map v2 ?>
<?= place_header_html($hdrArt, 'Map of ' . (string)$node['region'], 'World · ' . (string)$node['region'], '🌍 World', '', place_chips($u)) ?>
<?php $canWander = can_wander_from((int)$node['id']) && ts($u['community_shift_until'] ?? null) <= time();   // v2.0.x: Wander is a tab, not a Go-panel button ?>
<?php if ($canWander): ?><form method="post" action="<?= e(url('adventure.php')) ?>" id="wanderform" hidden><?= csrf_field() ?><input type="hidden" name="do" value="explore"></form><?php endif; ?>
<?= place_tabs_html([
    'go' => ['🧭 Go', url('world.php'), ''],
    'map' => ['🗺️ Map', url('world.php?tab=map#regionmap'), ''],
    'gather' => ['🧺 Gather', url('world.php?tab=gather'), ''],
    'markets' => ['🏪 Shops', url('world.php?tab=markets'), ''],
] + ($canWander ? ['wander' => ['🌿 Wander <span class="cost">⚡1</span>', ['form' => 'wanderform', 'title' => 'Wander off the path'], '']] : []) + [
    'here' => [in_array($node['kind'], ['market', 'hub'], true) ? '🏘️ Town square' : '🪧 Rest stop', url('town.php'), ''],
], $tab, 'World sections') ?>

<?php else:
require_once __DIR__ . '/includes/here_view.php'; echo gnav_tools_html($u, 'world.php', false);   // the Fast travel + GPS popovers
$canWander = can_wander_from((int)$node['id']) && ts($u['community_shift_until'] ?? null) <= time();
if ($canWander) echo '<form method="post" action="' . e(url('adventure.php')) . '" id="wanderform" hidden>' . csrf_field() . '<input type="hidden" name="do" value="explore"></form>';
$ico = fn(string $f, string $alt) => '<img src="' . e(url('assets/img/ico/' . $f)) . '" width="28" height="28" alt="" decoding="async">';
$navb = function (string $label, string $icon, string $attrs, bool $on = false) use ($ico): string { return '<li><a class="hubnavbtn round' . ($on ? ' on' : '') . '" ' . $attrs . ' aria-label="' . e($label) . '">' . $ico($icon, $label) . '</a><span class="hubnavcap">' . e($label) . '</span></li>'; };
$wnav = '<ul class="hubnavbar worldnav" aria-label="World">'
    . $navb('Map', 'ico-globe.png', 'href="' . e(url('world.php')) . '"', $tab === 'map')
    . $navb('Fast travel', 'ico-boot.png', 'href="' . e(url('world.php?tab=travel#fasttravel')) . '" data-pop="hubpop-ft" aria-haspopup="dialog"')
    . $navb('Gather', 'ico-basket.png', 'href="' . e(url('world.php?tab=gather')) . '"', $tab === 'gather')
    . $navb('Shops', 'ico-shop.png', 'href="' . e(url('world.php?tab=markets')) . '"', $tab === 'markets')
    . ($canWander ? '<li><button type="submit" form="wanderform" class="hubnavbtn round" aria-label="Wander off the path" title="Wander off the path">' . $ico('ico-leaf.png', 'Wander') . '</button><span class="hubnavcap">Wander</span></li>' : '')
    . '</ul>';
$youpill = '<p class="youpill"><a href="' . e(url('here.php')) . '">🎩 You are here · ' . e((string)$node['name']) . '</a></p>';
?>
<?php endif; ?>

<?php if ($tab === 'go' && (setting('ppal_open') === '1' || is_admin())) { require_once __DIR__ . '/includes/puzzle_pals.php'; echo ppal_here_html($u, (int)$node['id']) . ppal_chip_html($u); } ?>

<?php if (!$home): ?>
  <form method="post" class="box form">
    <?= csrf_field() ?><input type="hidden" name="do" value="set_region">
    <h3>Where is home?</h3>
    <p>Choose your home region. You’ll know how to grow its staple crops and its flowers, and you’ll get some seeds to start.</p>
    <?= region_select('region_id') ?>
    <button class="btn">Set home</button>
  </form>
<?php endif; ?>

<?php if ($gn && $tab !== 'map') echo $wnav; ?>
<?php if ($tab === 'map'):   // v1.6.6: region map is its own tab; the world map folds below it
$mapRegion = $selRegion ?? ((int)($node['region_id'] ?? 0) ?: (int)($regionList[0]['id'] ?? 0)); ?>
<?php if ($gn): ?>
  <div class="worldprimary" id="worldmap">
    <div class="mapwrap<?= myc_on() && world_art_path() === '' ? ' mycwrap' : '' ?>"><?= world_map_svg($u, $mapRegion) ?></div>
    <p class="help maphelp">Tap a region to open its map. 🎩 you · 🍄 Mossbottom is reachable from anywhere.</p>
  </div>
  <?= $youpill . $wnav ?>
  <?php require_once __DIR__ . '/includes/letters.php'; echo letters_box($u) . landmark_panel($u, $node);   // v2.5.49: the Lost Letter and the place's own panel were only on the old Go stack ?>
<?php endif; ?>
<?php if (!$gn || $selRegion !== null): ?>
<?php require_once __DIR__ . '/includes/map_notes.php';
$mapNotes = map_notes_parts($u, $mapRegion);   // 2.9.89: the World-map flags of lasting marks (Map notes)
$mv2 = region_map_block($u, $mapRegion, $goId, false, (int)($_GET['near'] ?? 0), (int)($_GET['at'] ?? 0), $mapNotes['top']);   // 2.8.93 Map v2 ('' unless this region is on the lit floor map); 2.9.89: the bars strip and the "On the map" toggles above it
$mapNotesTop = $mv2 !== '' && $mapNotes['top'] !== '';
if ($mv2 !== ''): ?>
  <div class="regionmapbox" id="regionmap">
    <?= region_nav($u, $mapRegion) ?>
    <?= $mv2 ?>
    <p class="help maphelp">Tap a stop or a place for the list of places near it. Gold roots lead off the road to places you have found; dotted ones to places not found yet.</p>
  </div>
<?php elseif (myc_on() && region_art_path($mapRegion) === ''):   // the pixel-art region map is the default whenever its picture is there ?>
  <div class="regionmapbox" id="regionmap">
    <?= region_nav($u, $mapRegion) ?>
    <div class="mapwrap regionwrap mycwrap"><?= myc_region_block($u, $mapRegion, $goId, isset($_GET['full']))   /* v1.6.1: ?full=1 = the whole region */ ?></div>
    <p class="help maphelp">Tap any place to see how to get there.</p>
  </div>
<?php else: ?>
  <div class="regionmapbox" id="regionmap">
    <?= region_nav($u, $mapRegion) ?>
    <div class="mapwrap regionwrap"><div class="rzoom"><div class="rzctl" hidden><button type="button" class="btn small" data-z="in" aria-label="Zoom in">＋</button><button type="button" class="btn small" data-z="out" aria-label="Zoom out">−</button><button type="button" class="btn small" data-z="fit" aria-label="Whole region">⤢</button></div><?= region_map_svg($u, $mapRegion, $goId) ?></div></div>
    <?php /* v1.4.2: legend as chips; small sites are named when zoomed */ ?>
    <p class="help maphelp">Tap any place to see how to get there. Zoom ＋ to name the havens, wonders, delves and lairs.</p>
    <ul class="maplegend" aria-label="Map key"><li>🏘️ town</li><li>🏡 village</li><li>🏕️ haven</li><li>✨ wonder</li><li>🕳️ delve</li><li>🐉 lair</li><li>🏚️ ruins</li><li>🧩 a Puzzle Pal waits here</li><li>❔ not visited</li><li>➜ next region</li><li>🎩 you</li></ul>
  </div>
<?php endif; ?>
<?= region_panel($u, $mapRegion) ?>
<?= map_notes_box($mapNotes, $mapNotesTop)   /* lasting marks s6b: the World-map flags; 2.9.89: the per-stop lists in a Notes fold */ ?>
<?php endif; ?>
<?php if (!$gn): ?>
<div class="mapfolds">
<details class="fold mapfold" id="worldmap"<?= $worldOpen ? ' open' : '' ?>><summary>🌍 World map</summary>
<?php if (myc_on() && world_art_path() === ''):   // the pixel-art world map is the default whenever its picture is there ?>
  <div class="mapwrap mycwrap"><?= world_map_svg($u, $mapRegion) ?></div>
  <p class="help">Tap a region to open its chamber: its town, roads and villages as big tap targets. 🎩 you · <a href="<?= e(url('town.php?view=villagers')) ?>">👤 villagers</a> · <a href="<?= e(url('world.php?tab=travel')) ?>">🧭 Fast travel</a> costs <?= money($travelBase) ?> (home is free).</p>
<?php else: ?>
  <div class="mapwrap"><?= world_map_svg($u, $mapRegion) ?></div>
  <p class="help">Tap a region to open its map: its town, roads and villages as big tap targets. Zoom the world with ＋ − (or pinch) and drag to look around. 🎩 you · 🏡 home garden · 🌱 other gardens · <a href="<?= e(url('town.php?view=villagers')) ?>">👤 villagers you know</a> · 📗 guide read · 🔒 not visited yet · 🍄 Mossbottom is reachable from anywhere.
    <a href="<?= e(url('world.php?tab=travel')) ?>">🧭 Fast travel</a> costs <?= money($travelBase) ?> (home is free).</p>
<?php endif; ?>
</details>
</div>
<?php endif; ?>
<?php endif; ?>
<?php if ($tab === 'go'):
$nodeRegion = $node['region_id'] ? q_one('SELECT * FROM regions WHERE id = ?', [$node['region_id']]) : null;
$L = LANDSCAPES[$node['landscape'] ?? ''] ?? null;
$kindIcons = ['hub' => '🍄', 'market' => '🏘️', 'village' => '🏡', 'haven' => '🏕️', 'wonder' => '✨', 'lair' => '🐉', 'delve' => '🕳️'];
$nodeIcon = $kindIcons[loc_real_kind($node)] ?? ($L ? $L[0] : '📍');   // v1.2.2: delves are kind 'wonder' in locations
$road = road_of((int)$node['id']);
$onRoad = on_road((int)$node['id']);
?>
<?php // v2.0.61: GPS (route panel + seek chip) sits in a right column from 1200px wide, above the content on narrower screens
$destHtml = $goId ? dest_panel($u, $goId) : (($ds = dest_status($u)) ? dest_panel($u, (int)$ds[0]['id'], true) : '');   // v0.7.98: a stop was tapped
$goMap = go_map_html($u, $node, $goId, $destHtml);   // v2.0.84: the route panel sits under the map; with no map it stays in the side column
$gpsHtml = ($goMap === '' ? $destHtml : '') . seek_chip($u); ?>
<div class="pcols">
<?php if (trim($gpsHtml) !== ''): ?><aside class="paside" aria-label="Where you are headed"><?= $gpsHtml ?></aside><?php endif; ?>
<div class="pmain">
<?php require_once __DIR__ . '/includes/gathering.php';   // v0.7.80: the land you're standing in, for the card and Gather here
$gatherLand = (string)($node['landscape'] ?: 'grassland');
$GL = LANDSCAPES[$gatherLand] ?? ['🌱', ucfirst($gatherLand)]; ?>
<div class="box place here">
  <div class="youare">
    <span class="bigicon"><?= $nodeIcon ?></span>
    <div>
      <h2><?= e($node['name']) ?></h2>
      <p class="where">🎩 You are here · <?= e((string)$node['region']) ?><?= $nodeRegion ? ' ' . $badge(max(1, (int)$nodeRegion['min_level'])) : '' ?></p>
      <p class="where wherechips"><span class="pchip">📍 <?= $GL[0] ?> <?= e($GL[1]) ?><?php if ($onRoad && $node['kind'] === 'village' && ($NL = LANDSCAPES[stop_near_land($node)] ?? null)): ?> <small class="muted">(2 steps out: <?= $NL[0] ?> <?= e($NL[1]) ?>)</small><?php endif; ?></span>
        <?= $road && $node['kind'] !== 'market' ? '<span class="pchip">🛣️ ' . e($road['name']) . '</span>' : (!$onRoad && $node['kind'] !== 'hub' && $node['kind'] !== 'market' ? '<span class="pchip">🌿 off the road</span>' : '') ?></p>
    </div>
  </div>
  <?php if (($blurb = village_blurb($node)) !== ''): ?><p class="muted placedesc"><?= e($blurb) ?></p><?php endif; ?>
</div>

<?= $goMap ?>
<?php if ($road && $node['kind'] !== 'market'): ?>
<details class="fold box roadfold"><summary>🛣️ The road: <?= e($road['name']) ?></summary><?= road_board($u, $road['stops'], (int)$node['id']) ?></details>
<?php endif; ?>

<?= go_panel_html($u, $node, $here, $badge, $kindIcons, $GL, $onRoad) ?>

<?php require_once __DIR__ . '/includes/letters.php'; echo letters_box($u);   // v0.8.1: Lost Letters ?>
<?= landmark_panel($u, $node) ?>

<details class="fold box travelfold" id="fasttravel"<?= $travelOpen ? ' open' : '' ?>><summary>🧭 Fast travel</summary>
  <p class="help">Hop to any region you’ve walked to: <?= money($travelBase) ?> (home is free).</p>
  <details class="fold"><summary>Key</summary><p class="help">🍄 Mossbottom is reachable from anywhere. 🏡 home · 📗 guide read · 🔒 walk there first. Lands: 🌾 grassland · 🌲 forest · 🌊 coast · ⛰️ mountain · 🏜️ desert · 🌴 rainforest · 🪷 wetland · ❄️ tundra · 🏝️ island.</p></details>
    <div class="regionlist">
    <?php foreach ($regionList as $r):
        $isHere = $r['gnomish_name'] === $here;
        $isHome = $home && (int)$home['id'] === (int)$r['id'];
        $hasGuide = in_array((int)$r['id'], $guidedRegions, true); ?>
      <div class="rrow<?= $isHere ? ' here' : '' ?>">
        <a href="<?= e(url('world.php?tab=map&r=' . (int)$r['id'] . '#regionmap')) ?>"><b><?= e($r['gnomish_name']) ?></b></a> <?= $badge(max(1, (int)$r['min_level'])) ?> <?= $isHome ? '🏡' : '' ?><?= $hasGuide ? '📗' : '' ?>
        <span class="rlands" role="group" aria-label="Lands here" title="Lands here"><?php foreach (region_lands((int)$r['id']) as $rl): $RL = LANDSCAPES[$rl] ?? null; if ($RL): ?><span role="img" aria-label="<?= e($RL[1]) ?>" title="<?= e($RL[1]) ?>"><?= ph_or_emoji('land-' . $rl, $RL[0], 20) /* v1.5.2 */ ?></span><?php endif; endforeach; ?></span>
        <span class="rgo"><?php if ($isHere): ?><b>🎩 Here</b><?php elseif ($shut = region_closed($u, (int)$r['id'])):   /* 2.9.8: a Seal-locked region: Closed and why (tap: the Warden's words) */ ?><?= closed_tag_html($shut) ?>
          <form method="post" class="inline"><?= csrf_field() ?><input type="hidden" name="do" value="travel"><input type="hidden" name="region_id" value="<?= (int)$r['id'] ?>"><button class="btn small alt isclosed">Why?</button></form>
        <?php elseif (!can_fast_travel($u, (int)$r['id'])): ?><span class="muted">🔒 walk there first</span><?php else: ?>
          <form method="post" class="inline"><?= csrf_field() ?><input type="hidden" name="do" value="travel"><input type="hidden" name="region_id" value="<?= (int)$r['id'] ?>">
            <button class="btn small">🧭 Travel<?php $tc = seek_travel_cost($u, (int)$r['id']); ?> · <?= $tc > 0 ? money($tc) : 'free' ?></button></form>
          <?= implode(' ', mark_flag_fx((int)$u['id'], 'fasttravel', ['u' => $u, 'rid' => (int)$r['id']])['tag']) /* lasting marks s6b: Lizard on the Bollard */ ?><?php endif; ?></span>
      </div>
    <?php endforeach; ?>
    </div>
</details>
</div>
</div>
<?php endif; ?>


<?php if ($tab === 'gather'):   // v0.7.97: gather where you stand, and seek things elsewhere (directions only)
    require_once __DIR__ . '/includes/gathering.php';
    $gLand = (string)($node['landscape'] ?: 'grassland');
    $cat = seek_catalog((int)$u['id']);
    $sg = seek_current((int)$u['id']);
    $shifting = ts($u['community_shift_until'] ?? null) > time(); ?>
  <?php if ($sgHere = rw_on() && $sg && !$shifting && (in_array('any', $sg['lands'], true) || in_array($gLand, $sg['lands'], true))): require_once __DIR__ . '/includes/mend_view.php'; ?><?= mend_seek_row($u, $node, $sg) ?><?php else: ?><?= seek_chip($u) ?><?php endif; ?>
  <?php if ($shifting): ?><p class="box notice">🧑‍🌾 You’re on a tending shift at the community garden. Finish it before you gather.</p>
  <?php else: ?>
    <?php if (!$sgHere && $sg && (in_array('any', $sg['lands'], true) || in_array($gLand, $sg['lands'], true))): ?><p class="flash ok">🎯 <?= e(seek_name($sg)) ?> can be gathered right here.</p><?php endif; ?>
    <?= gather_scene_html($u, $gLand, url('gather.php'), '<input type="hidden" name="back" value="world.php?tab=gather">', $sg ? (string)$sg['tool'] : '') /* v2.0.67: satchel scene */ ?>
    <?= gather_satchel_picker_html($u, url('gather.php'), '<input type="hidden" name="back" value="world.php?tab=gather">') ?>
  <?php endif; ?>
  <div class="box seekbox">
    <h3>🎯 Seek elsewhere</h3>
    <form method="get" action="<?= e(url('world.php')) ?>" class="seekform"><input type="hidden" name="tab" value="gather">
      <select name="seek" aria-label="What to seek">
        <option value="">Choose what you’re looking for…</option>
        <?php $byTool = []; foreach ($cat as $g) $byTool[$g['tool']][] = $g;
        foreach ($byTool as $tool => $list): ?>
          <optgroup label="<?= e((TOOL_TYPES[$tool][1] ?? '') . ' ' . ucfirst(GATHER_TOOL_NOUN[$tool] ?? $tool)) ?>">
            <?php foreach ($list as $g): ?><option value="<?= e($g['slug']) ?>"<?= $sg && $sg['slug'] === $g['slug'] ? ' selected' : '' ?>><?= e($g['known'] ? $g['name'] : '??? · ' . implode(', ', array_map(fn($l) => $l === 'any' ? 'anywhere' : (LANDSCAPES[$l][1] ?? $l), $g['lands']))) ?><?= $g['rarity'] !== 'common' ? ' (' . e($g['rarity']) . ')' : '' ?></option><?php endforeach; ?>
          </optgroup>
        <?php endforeach; ?>
      </select>
      <button class="btn small">🎯 Seek</button>
    </form>
    <?php if ($sg): [$tok, $toolText] = seek_tool_check((int)$u['id'], $sg); ?>
      <p class="help"><?= e(seek_name($sg)) ?> is found in <?= e(implode(', ', array_map(fn($l) => $l === 'any' ? 'any land' : (LANDSCAPES[$l][1] ?? $l), $sg['lands']))) ?>. <span class="<?= $tok ? 'good' : 'bad' ?>"><?= e($toolText) ?></span></p>
      <div class="seekplaces">
      <?php foreach (seek_places($u, $sg, 3) as $i => $p): $PL = LANDSCAPES[$p['land']] ?? ['🌱', $p['land']]; ?>
        <div class="seekplace<?= $i ? '' : ' best' ?>">
          <b><?= $i ? '' : '⭐ ' ?><?= e($p['loc']['name']) ?></b> <span class="muted">· <?= e($p['region']) ?></span><br>
          <?= $PL[0] ?> <?= e($PL[1]) ?>, <?= e(seek_depth_text($p['depth'])) ?><br>
          <small><?= e(seek_how_text($u, $p)) ?></small>
          <?php if ($p['how'] >= 1): ?><br><a class="small" href="<?= e(url('world.php?go=' . (int)$p['loc']['id'] . '#gopanel')) ?>">🧭 How do I get there?</a> · <a class="small" href="<?= e(url('world.php?tab=map&r=' . (int)$p['loc']['region_id'] . '#regionmap')) ?>">🗺️ Show on the map</a><?php endif; ?>
        </div>
      <?php endforeach; ?>
      </div>
      <p class="help">🎯 These places glow on the 🗺️ World map, and while you’re exploring the chip at the top tells you which step to reach. You do the walking.</p>
    <?php else: ?>
      <p class="help">Pick anything you can gather, even things you haven’t found yet, and you’ll be told the nearest places to look: which road stop, and how many steps off the road.</p>
    <?php endif; ?>
  </div>
<?php endif; ?>

<?php if ($tab === 'markets'): ?>
<h2>Shops in <?= e($here) ?></h2>
<?= shop_street_html($u, $here) ?>   <?php /* v2.7.01: Shop Street: the picture and one list (here + Mossbottom); the old collapsed hub list is gone */ ?>

<?php endif; ?>
<?php page_footer();
