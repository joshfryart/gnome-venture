<?php
declare(strict_types=1);
/**
 * Graphical navigation (plan-graphical-nav.md), phase 2a/2b: the Here page, a picture of where the gnome stands.
 * Read-only: hotspots are links, cards hold the POST forms of existing actions. Setting gnav_on (off = this page sends you to the town page;
 * an admin can preview it). ?o=<id> opens that card without script; ?debug=1 (admin) draws every slot as a numbered dot.
 */
require __DIR__ . '/includes/bootstrap.php';
require_once __DIR__ . '/includes/garden_logic.php';
require_once __DIR__ . '/includes/here_view.php';
require_once __DIR__ . '/includes/place_ui.php';
require_once __DIR__ . '/includes/trail_tiles.php';
$u = require_login();
$uid = (int)$u['id'];
// 2.8.99b: ?hub=1 is Mossbottom's picture, seen from anywhere (Mossbottom is reachable from anywhere; its spots open the hub's own cards). Standing in the hub itself is the plain page.
$peek = !empty($_GET['hub']) && player_node($u)['kind'] !== 'hub';
if (!gnav_on() && !is_admin()) redirect($peek ? 'town.php?hub=1' : 'town.php');
refresh_energy($u);
if (!$peek && active_expedition($uid)) redirect('adventure.php');   // the walk is the Here page now (Here tab lit): no message
if (isset($_POST['mend_act'])) { csrf_check(); mend_post($u); }   // the mend sheet's buttons (assets/mend.js)
$node = $peek ? (here_hub_node() ?? player_node($u)) : player_node($u);
if (!empty($_GET['xdo']) && ($_SERVER['HTTP_X_REQUESTED_WITH'] ?? '') === 'fetch') {   // 2.9.89: the hidden Do here cards alone (assets/hubscene.js refreshes the dock's strip after an activity)
    header('Content-Type: text/html; charset=utf-8');
    echo here_extra_fragment($u, $node, $peek);
    exit;
}
$open = preg_match('/^[A-Za-z0-9_-]{1,40}$/', (string)($_GET['o'] ?? '')) ? (string)$_GET['o'] : '';
$debug = is_admin() && !empty($_GET['debug']);
$mendCard = !$peek && here_mend_card_on($node);
$moment = $mendCard ? mend_moment_html($u) : '';   // before the header: it takes the step's flash with it
page_header($node['name']);
if ($mendCard) {   // the rework: the picture on the left, a card with one main button on the right
    echo mend_here_page($u, $node, $debug, $open) . $moment;
    page_footer();
    exit;
}
$kindIcons = ['village' => '🏡', 'haven' => '🏕️', 'wonder' => '✨', 'lair' => '🐉', 'delve' => '🕳️', 'market' => '🏘️', 'hub' => '🏛️'];
?>
<?php if (!gnav_on()): ?><p class="box notice">👀 Preview for admins: picture navigation is switched off for players (Admin → Settings → gnav_on).</p><?php endif; ?>
<div class="herepage"><div class="crumbs">🌍 <a href="<?= e(url('world.php')) ?>">World</a> › <?= e((string)$node['region']) ?> › <b><?= e($node['name']) ?></b></div>
<h1><?= $kindIcons[loc_real_kind($node)] ?? '📍' ?> <?= e($node['name']) ?></h1>
<?php $tsRid = !$peek && $node['kind'] === 'market' && setting('town_states_open') === '1' ? (function () use ($node): int { require_once __DIR__ . '/includes/town_states.php'; return town_states_on() ? (int)$node['region_id'] : 0; })() : 0;   // 2.8.100 state banner ?>
<p class="hereinfo"><span class="muted">🕰️ It’s <?= e(hour_label(gclock_my_hour())) ?> in the Hollow, <?= e(gclock_my_weekday()) ?></span><?= $tsRid ? ' ' . town_tag_html($uid, $tsRid) : '' ?></p>
<?= $tsRid ? town_banner_html($uid, $tsRid, (string)$node['name']) : '' ?>
<?php if (!$peek && mark_hooks_on() && stop_is_place($node)) { require_once __DIR__ . '/includes/stop_mark_flags.php'; echo implode('', mark_flag_fx($uid, 'stop_page', ['u' => $u, 'loc' => $node])['line']); } /* lasting marks: The Parrot Repeats It */ ?>
<?php if ($peek): ?><p class="hereinfo"><span class="muted">🍄 Reachable from anywhere: you look in without walking.</span> <a class="btn alt small" href="<?= e(url('town.php?hub=1')) ?>">🏘️ Town square</a> <a class="btn alt small" href="<?= e(url('here.php')) ?>">↩️ Back to <?= e((string)player_node($u)['name']) ?></a></p>
<?php else: require_once __DIR__ . '/includes/explore.php'; ?>
<?= wander_step_once('road') /* v2.5.49: the gnome stepping back onto the road, once (art optional) */ ?>
<?= trail_resume_html($u) /* a walk put away by Wander off the Trail */ ?>
<?= explore_comeback_html($node) /* a place found while wandering: back to exploring or back to the road */ ?>
<?php endif; ?>
<?php $hv = $peek ? here_hub_view($u, $debug, $open) : here_view($u, $node, $debug, $open); $gate = !empty($GLOBALS['gnav_gate']); ?>
<?= $hv ?>
<?= !$peek && !str_contains($hv, 'destresume') ? (function () use ($u) { require_once __DIR__ . '/includes/destination.php'; return dest_resume_html($u); })() : '' /* 2.9.86: shown with the villagers when the picture is there, else here */ ?>
<?php if (!$peek && setting('maplewold_side_quests_open') === '1') { require_once __DIR__ . '/includes/village_quests.php'; echo village_quest_card_html($u, $node, 'here.php'); }   // 2.8.101 Maplewold side quests ?>
<?= $peek ? '' : gnav_tools_html($u, 'here.php', !$gate) ?>
<?= $peek ? rw_hook('here_extra', '', $u, $node) : '' ?>
<?php if (!$gate): ?><p class="heretools">
<?php $sq = in_array($node['kind'], ['market', 'hub'], true); if ($sq || !rw_on()): ?>  <a class="btn alt" href="<?= e(url($peek ? 'town.php?hub=1' : 'town.php')) ?>"><?= $sq ? '🏘️ Town square' : '🪧 This place (list)' ?></a>
<?php endif; ?>  <a class="btn alt" href="<?= e(url('world.php')) ?>">🌍 World map</a>
  <a class="btn alt" href="<?= e(url('villagers.php')) ?>">👥 Villagers</a>
</p><?php endif; ?>
</div>
<?php page_footer();
