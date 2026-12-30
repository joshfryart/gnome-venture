<?php
declare(strict_types=1);
require __DIR__ . '/includes/bootstrap.php';
require_once __DIR__ . '/includes/garden_logic.php';
require_once __DIR__ . '/includes/town.php';
require_once __DIR__ . '/includes/adventure.php';
require_once __DIR__ . '/includes/npc_life.php';
require_once __DIR__ . '/includes/town_social.php';
require_once __DIR__ . '/includes/journey.php';
require_once __DIR__ . '/includes/scene.php';   // v2.0.46: place banners
require_once __DIR__ . '/includes/place_ui.php';   // v2.0.61: town folk / action helpers
$u = require_login();
$uid = (int)$u['id'];
$hub = !empty($_GET['hub']) || !empty($_POST['hub']);
$ajax = ($_SERVER['HTTP_X_REQUESTED_WITH'] ?? '') === 'fetch';   // the Here popovers (assets/hubscene.js) ask for a spot card and post its forms in place
require_once __DIR__ . '/includes/spot_card.php';

if (is_post()) {
    csrf_check();
    refresh_energy($u);
    $do = (string)($_POST['do'] ?? '');
    $pnode = player_node($u);
    if (!$hub && !in_array($do, ['local', 'deed'], true) && !in_array($pnode['kind'], ['market', 'hub'], true)) {   // v0.7.48: the square is in the town itself
        flash('You’re not in town right now. Walk to the town at the end of the road to use its square.', 'err');
        redirect('town.php');
    }
    [$ok, $msg] = match ($do) {
        'act' => town_act($u, (int)($_POST['action_id'] ?? 0), !empty($_POST['togo']), (int)($_POST['item_id'] ?? 0)),
        'answer' => town_quiz_answer($u, (string)($_POST['token'] ?? ''), (string)($_POST['choice'] ?? '')),
        'festival' => festival_treat($u, town_for($u, $hub)),
        'wave' => town_wave($u, (int)($_POST['to'] ?? 0), (int)($_POST['spot'] ?? 0)),
        'bench' => town_bench($u, (int)($_POST['to'] ?? 0), (int)($_POST['spot'] ?? 0)),
        'snack' => town_snack($u, (int)($_POST['to'] ?? 0), (int)($_POST['spot'] ?? 0), (int)($_POST['item_id'] ?? 0)),
        'rps' => town_rps_challenge($u, (int)($_POST['to'] ?? 0), (int)($_POST['spot'] ?? 0), (string)($_POST['move'] ?? '')),
        'rps_play' => town_rps_play($u, (int)($_POST['game'] ?? 0), (string)($_POST['move'] ?? '')),
        'order' => order_deliver($u, (int)($_POST['npc'] ?? 0), town_for($u, $hub)),   // v1.0.0 wave 2b: orders with a quality bar
        'favour' => favour_deliver($u, (int)($_POST['npc'] ?? 0), town_for($u, $hub)),
        'deed' => buy_land_deed($u, $pnode),
        'sightquest' => (function () use ($u) { require_once __DIR__ . '/includes/trail_sights.php'; return trail_sight_board_take($u, (string)($_POST['quest'] ?? '')); })(),   // 2.7.08 third pass B: a quest line taken from the Notice Board
        'local' => (function () use ($u) { require_once __DIR__ . '/includes/local.php'; return local_do($u, player_node($u), (string)($_POST['kind'] ?? ''), $_POST); })(),
        default => [false, 'Unknown action.'],
    };
    if ($ok && in_array($do, ['act', 'festival', 'wave', 'bench', 'snack', 'rps'], true)) { require_once __DIR__ . '/includes/trail_sights.php'; $msg .= trail_sight_green_visit(require_login(), (int)($_POST['spot'] ?? 0), $do === 'act' ? (int)($_POST['action_id'] ?? 0) : 0); }   // 2.7.08 third pass B: a quest beat @green (done something on a town's Green)
    if ($ajax && ($_POST['card'] ?? '') === 'do' && $do === 'local') {   // v2.5.67: a Do here / Stall popover of the Here picture comes back with the result in place
        require_once __DIR__ . '/includes/here_view.php';
        here_do_reply(require_login(), (string)($_POST['kind'] ?? ''), $msg, $ok);
    }
    if ($ajax && ($_POST['card'] ?? '') === 'stop') {   // v2.5.53: the Rest stop popover comes back with the result
        header('Content-Type: application/json; charset=utf-8');
        $tz = take_toasts(); require_once __DIR__ . '/includes/here_view.php'; $fxr = here_fx_reply($tz);   // 2.9.90: acts done from the Rest stop card play their effect too
        echo json_encode(['ok' => $ok, 'msg' => $msg, 'html' => stop_slim_card_html(require_login(), player_node(require_login()), $hub, $msg, $ok), 'toasts' => $tz] + $fxr + ['sart' => setting('stop_art_states_open') === '1' ? (function (): string { require_once __DIR__ . '/includes/stop_art.php'; return stop_art_card_here(require_login()); })() : ''], JSON_UNESCAPED_SLASHES);
        exit;
    }
    if ($ajax && $do === 'answer' && $ok && !empty($_SESSION['prizes'])) {   // 2.8.59: the answer shows in the Library popover itself (not only as a toast that fades); it still goes into Messages
        $pz = array_pop($_SESSION['prizes']);
        $msg = trim($pz['icon'] . ' ' . $pz['big'] . ' · ' . implode(' · ', array_filter($pz['lines'], fn($l) => !str_starts_with((string)$l, 'Q: '))));
        $_SESSION['msglog'] ??= [];
        array_unshift($_SESSION['msglog'], ['k' => 'prize'] + $pz + ['t' => time(), 'new' => 0]);
        $_SESSION['msglog'] = array_slice($_SESSION['msglog'], 0, 20);
    }
    if ($ajax && (int)($_POST['spot'] ?? 0) > 0) spot_card_reply(require_login(), $hub, (int)$_POST['spot'], $msg, $ok);   // in place: the card comes back with the result
    flash($msg, $ok ? 'ok' : 'err');
    $spot = (int)($_POST['spot'] ?? 0);
    if (($_POST['back'] ?? '') === 'here.php') redirect('here.php');   // v2.5.35: a rest-stop thing done from the Here picture comes back to it
    $stTab = ($do === 'local' && in_array($_POST['t'] ?? '', ['folk', 'stop'], true)) ? 't=' . $_POST['t'] : '';   // v1.3.0: rest-stop forms come back to their tab
    if ($do === 'local' && $pnode['kind'] === 'market') redirect('town.php?view=reststop' . ($stTab ? '&' . $stTab : ''));   // lasting marks: the town's own rest stop
    if ($stTab) redirect('town.php?' . $stTab);
    if (!$spot && ($_POST['view'] ?? '') === 'orders') redirect('town.php?' . ($hub ? 'hub=1&' : '') . 'view=orders');   // v2.0.67: the town's Orders tab
    if (!$spot && ($_POST['view'] ?? '') === 'quests') redirect('jobs.php?t=requests' . ($hub ? '&hub=1' : ''));   // v1.7.2 tasks: the order board moved to Tasks
    redirect('town.php?' . ($hub ? 'hub=1&' : '') . ($spot ? 'spot=' . $spot : ''));
}

if (($_GET['view'] ?? '') === 'quests') redirect('jobs.php?t=requests' . ($hub ? '&hub=1' : ''));   // v1.7.2 tasks: orders, Journey and repairs live on the Tasks page
refresh_energy($u);
if (active_expedition($uid)) road_bounce();   // v0.9.1a
$viewReq = (string)($_GET['view'] ?? '');
if ($viewReq === 'folk') $viewReq = 'villagers';
if ($viewReq === 'stop') $viewReq = 'passport';   // v2.0.61: the Stop tab (Passport, Orders link, Seasons, Land)   // v2.0.4 menu folds: old name of the Villagers tab
if ($viewReq === 'villagers' && !$hub && !in_array(player_node($u)['kind'], ['market', 'hub'], true)) redirect('villagers.php' . (isset($_GET['q']) && $_GET['q'] !== '' ? '?q=' . urlencode((string)$_GET['q']) : ''));   // v2.0.39: the Villagers page; v2.0.60: main stops (market/hub) show who is in town inline
$nodeNow = player_node($u);
if (rw_on() && gnav_on() && !$ajax && !$_GET && empty($_SESSION['town_quiz'])) redirect('here.php');   // the rework: the picture is the place
$inTown = $hub || in_array($nodeNow['kind'], ['market', 'hub'], true);
if (!$inTown && $viewReq === 'shops') redirect('world.php?tab=markets');   // v2.0.67: Shops and Orders are town views; away from a town the old pages show them
if (!$inTown && $viewReq === 'orders') redirect('jobs.php?t=requests');
if ($viewReq === 'passport' && $ajax && isset($_GET['frag'])) {   // v2.5.52/53: the Here picture's Rest stop popover (slim: stamps, Take hold here, Garden here)
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode(['ok' => true, 'msg' => '', 'html' => stop_slim_card_html($u, player_node($u), $hub)], JSON_UNESCAPED_SLASHES);
    exit;
}
if ($viewReq === 'passport') {   // v2.0.4 menu folds: Passport works from anywhere (Villagers away from a town is villagers.php, see above)
    require_once __DIR__ . '/includes/stop_pass.php';
    page_header('Stamp passport');
    ?>
    <h1>🏘️ Town</h1>
    <?= main_stop_tabs_html(main_stop_tabs($hub, $inTown, 'stop'), 'stop') ?>
    <div class="townview">
      <?php if (!$hub && $nodeNow['kind'] === 'market' && stop_is_place($nodeNow)): ?><p><a class="btn" href="<?= e(url('town.php?view=reststop')) ?>">🪧 The town's rest stop: things to do, bars and lasting marks</a></p><?php endif; ?>
      <?= stop_tab_html($u, $nodeNow, $hub) ?>
    </div>
    <?php
    page_footer();
    exit;
}
if ($viewReq === 'reststop' && !$hub && $nodeNow['kind'] === 'market' && (function () use ($nodeNow): bool { require_once __DIR__ . '/includes/local.php'; return stop_is_place($nodeNow); })()) {   // lasting marks (stop_marks_open): the market town is a rest stop too
    page_header($nodeNow['name']);
    ?>
    <h1>🏘️ Town</h1>
    <?= main_stop_tabs_html(main_stop_tabs($hub, $inTown, 'stop'), 'stop') ?>
    <?= local_panel($u, $nodeNow) ?>
    <?php
    page_footer();
    exit;
}
$town = town_for($u, $hub);
$q = $hub ? 'hub=1&' : '';
if (!empty($_GET['spot']) && !q_val('SELECT 1 FROM town_spots WHERE id = ? AND region = ? AND active = 1', [(int)$_GET['spot'], $town])) {   // 2.8.99c: the calling mentors moved to Mossbottom
    require_once __DIR__ . '/includes/calling_quests.php';
    $asked = q_one('SELECT id, slug, region, active FROM town_spots WHERE id = ?', [(int)$_GET['spot']]);
    if ($asked && !(int)$asked['active'] && in_array((string)$asked['slug'], array_column(CALLING_MENTORS, 6), true)) redirect(calling_hall_url());   // an old region-town lodge link: the Mentors' Hall
    if ($asked && (int)$asked['active'] && !$hub && (string)$asked['region'] === HUB_REGION) redirect('town.php?hub=1&spot=' . (int)$asked['id']);   // a Mossbottom spot (the hall) without hub=1
}
$spot = !empty($_GET['spot']) ? q_one('SELECT * FROM town_spots WHERE id = ? AND region = ? AND active = 1', [(int)$_GET['spot'], $town]) : null;
if ($spot) town_mark_present($uid, (int)$spot['id']);
if ($ajax && $spot && isset($_GET['frag'])) spot_card_reply($u, $hub, (int)$spot['id']);
$u = q_one('SELECT * FROM users WHERE id = ?', [$uid]);
$uses = town_uses_today($uid);
$quiz = $_SESSION['town_quiz'] ?? null;
// v1.4.6: the clock/energy/Petals line is gone from town pages (header and status strip already show them)
$clock = '🕰️ It’s ' . hour_label(gclock_my_hour()) . ' in the Hollow, ' . gclock_my_weekday();

// v0.7.48: away from a town, this tab shows the little place you're actually in
$node = player_node($u);
if (!$hub && !in_array($node['kind'], ['market', 'hub'], true)) {
    require_once __DIR__ . '/includes/local.php';
    require_once __DIR__ . '/includes/landmarks.php';
    require_once __DIR__ . '/includes/roads.php';
    $kindIcons = ['village' => '🏡', 'haven' => '🏕️', 'wonder' => '✨', 'lair' => '🐉', 'delve' => '🕳️'];
    $road = road_of((int)$node['id']);
    page_header($node['name']);
    ?>
    <div class="crumbs">🌍<?= (function () use ($u, $node) { require_once __DIR__ . '/includes/stops.php'; return stop_perk_chip($u, $node); })() ?> <a href="<?= e(url('world.php')) ?>">World</a> › <?= e((string)$node['region']) ?> › <b><?= e($node['name']) ?></b></div>
    <?= place_switcher_html($node, 'here') ?>
    <?php if (setting('ppal_open') === '1' || is_admin()) { require_once __DIR__ . '/includes/puzzle_pals.php'; echo ppal_here_html($u, (int)$node['id']); }   // a waiting Puzzle Pal shows on the Here page too, not only World ?>
    <?php if (stop_is_place($node)): $stType = stop_type_of($node); ?>
      <?php $saSt = setting('stop_art_states_open') === '1' ? (function () use ($uid, $node): string { require_once __DIR__ . '/includes/stop_art.php'; return stop_art_on() && in_array($node['kind'], ['village', 'haven'], true) ? stop_art_state_here($uid, $node) : ''; })() : '';   // 2.8.101 stop art states ?>
      <?php if ($saSt !== ''): $saArt = stop_art_file($stType, $saSt); ?>
      <?= str_replace(['<header class="ph', '</figure>'], ['<header class="ph ' . e(stop_art_cls($saArt, $saSt)), stop_art_hearth_header_html($uid, $node) . '</figure>'], place_header_html($saArt, $node['name'], 'Rest stop · ' . (string)$node['region'], $node['name'], '', [$road ? '🛣️ ' . e($road['name']) : '🌿 Hidden village, off the road', stop_art_here_tag_html($uid, $node)])) ?>
      <?= stop_art_banner_html($uid, $node) ?>
      <?php else: ?>
      <?= place_header_html(stop_art_file($stType), $node['name'], 'Rest stop · ' . (string)$node['region'], $node['name'], '', [$road ? '🛣️ ' . e($road['name']) : '🌿 Hidden village, off the road']) ?>
      <?php endif; ?>
    <?php else: ?>
      <h1><?= $kindIcons[$node['kind']] ?? '📍' ?> <?= e($node['name']) ?></h1>
      <?= scene_place_banner($node, $node['name']) ?>
    <?php endif; ?>
    <?php require_once __DIR__ . '/includes/destination.php'; echo dest_resume_html($u);   // v1.0.4: carry on along the route ?>
    <?php require_once __DIR__ . '/includes/explore.php'; echo explore_comeback_html($node); ?>
    <?php if (stop_is_place($node)): ?>
      <?php /* v2.0.65: the "Rest stop · a small village on the road …" line is gone: the place header says rest stop, and the road is a chip there */ ?>
      <?= local_panel($u, $node) ?>
      <?php if (setting('maplewold_side_quests_open') === '1') { require_once __DIR__ . '/includes/village_quests.php'; echo village_quest_card_html($u, $node, 'town.php'); }   // 2.8.101 Maplewold side quests ?>
      <?php $mine = q_one('SELECT id, garden_name FROM plots WHERE user_id = ? AND village_id = ?', [$uid, $node['id']]);
      if ($mine): ?><p>🏡 Your garden <a href="<?= e(url('garden.php')) ?>"><b><?= eu($mine['garden_name'] ?: 'Garden') ?></b></a> is here.</p><?php endif; ?>
    <?php else: ?>
      <?= landmark_panel($u, $node) ?>
    <?php endif; ?>
    <?php /* v1.6.2: removed the "full town square … end of the road" footer line (redundant; the rest-stop line above says it) */ ?>
    <?php
    page_footer();
    exit;
}

page_header($spot ? $spot['name'] : $town . ' Town Square');

?>
<p class="crumbs"><a href="<?= e(url('world.php')) ?>">🌍 World</a> › <?php if ($spot): ?><a href="<?= e(url('town.php?' . rtrim($q, '&'))) ?>"><?= e($town) ?></a> › <b><?= e($spot['name']) ?></b><?php else: ?><b><?= e($town) ?></b><?php endif; ?></p>

<?php if ($quiz) echo town_quiz_box_html($quiz, $hub); ?>

<?php if ($spot): $closed = spot_closed($spot); ?>
  <nav class="tabs placetabs">
    <a href="<?= e(url('town.php?' . rtrim($q, '&'))) ?>">🏘️ Square</a>
    <?php foreach (town_spots($town) as $ts): ?>
      <a class="<?= (int)$ts['id'] === (int)$spot['id'] ? 'on' : '' ?><?= spot_closed($ts) ? ' shut' : '' ?>" href="<?= e(url('town.php?' . $q . 'spot=' . (int)$ts['id'])) ?>"><?= e((string)$ts['icon']) ?> <?= e($ts['name']) ?></a>
    <?php endforeach; ?>
  </nav>
  <h1><?= e((string)$spot['icon']) ?> <?= e($spot['name']) ?></h1>
  <div class="box spotbox<?= $closed ? ' closed' : '' ?>">
    <p><?= e((string)$spot['description']) ?></p>
    <?php if ($closed): ?><p class="notice">🔒 Closed right now. <?= e($closed) ?></p><?php endif; ?>
    <?php require_once __DIR__ . '/includes/journey.php';
    if ($jlock = journey_lock($uid, 'spot', (string)$spot['slug'])): echo journey_lock_note($jlock, (string)$spot['name']);   // v0.7.66
    else: ?>
    <?= action_buttons($spot, $u, $uses, $q) ?>
    <?= town_pickers($uid) ?>
    <?php endif; ?>
    <?php if ($spot['kind'] === 'green' && ($fest = town_festival($town))): ?>
      <form method="post" class="tact"><?= csrf_field() ?><input type="hidden" name="do" value="festival"><input type="hidden" name="spot" value="<?= (int)$spot['id'] ?>"><?php if ($hub): ?><input type="hidden" name="hub" value="1"><?php endif; ?>
        <button class="btn act gold"><?= $fest[1] ?> Visit the festival stall</button><small class="muted">a free treat</small></form>
    <?php endif; ?>
  </div>
  <?php $here = npcs_at_spot($spot); require_once __DIR__ . '/includes/folk_list.php'; npc_meet($uid, array_column($here, 'id')); /* v0.7.69, ids fixed 0.7.73 */ ?>
  <?php $sid = (int)$spot['id']; $games = town_rps_waiting($uid, $sid); foreach ($games as $g): ?>
    <div class="eventbox waiting" role="dialog" aria-label="Rock, paper, trowel"><div class="evicon">✊</div><div class="evbody">
      <div class="evkicker">A challenge!</div><div class="evtitle"><?= e($g['from_name']) ?> challenges you to rock-paper-trowel!</div>
      <div class="evbtns"><?php foreach (RPS_MOVES as $mv => $lab): ?><form method="post"><?= csrf_field() ?><input type="hidden" name="do" value="rps_play">
        <input type="hidden" name="game" value="<?= (int)$g['id'] ?>"><input type="hidden" name="spot" value="<?= $sid ?>"><?php if ($hub): ?><input type="hidden" name="hub" value="1"><?php endif; ?>
        <button class="btn"><?= e($lab) ?></button></form><?php endforeach; ?></div></div></div>
  <?php endforeach; ?>
  <?php $gnomes = gnomes_at_spot($sid, $uid);
      $snacks = q("SELECT i.id, i.name, ui.qty FROM user_items ui JOIN items i ON i.id = ui.item_id WHERE ui.user_id = ? AND ui.qty > 0 AND i.category = 'food' AND i.tradable = 1 ORDER BY i.name", [$uid])->fetchAll(); ?>
  <div class="box">
    <h3>Who’s here</h3>
    <?php if ($here): ?><p class="faces"><?= npc_faces($here, true) ?></p><?php require_once __DIR__ . '/includes/local.php'; ?><?= folk_overlay_html() ?><p class="help">Tap a townsfolk to say hello. A chat at someone’s favourite place counts double.</p>
    <?php else: ?><p class="muted">None of the townsfolk right now.</p><?php endif; ?>
    <?php if (!$gnomes && rw_on()): // one gnome only
    elseif (!$gnomes): ?><p class="muted">No other gnomes in the last <?= TOWN_PRESENCE_MINUTES ?> minutes. <?= (int)$u['town_hidden'] ? 'You’re hidden from these lists (Account page).' : 'Others will see you here for a little while.' ?></p>
    <?php else: ?><div class="gnomelist">
      <?php foreach ($gnomes as $g): $hid = '<input type="hidden" name="to" value="' . (int)$g['id'] . '"><input type="hidden" name="spot" value="' . $sid . '">' . ($hub ? '<input type="hidden" name="hub" value="1">' : ''); ?>
        <details class="gnomerow"><summary><?= gnome_avatar_pals($g, 36) ?><b><?= e(gnome_name($g)) ?></b> <small class="muted">level <?= (int)$g['level'] ?> · tap to say hi</small></summary>
          <span class="gacts"><?= profile_link($g, '👤 Profile') ?> <?= report_link((int)$g['id'], 'name') ?>
            <form method="post" class="inline"><?= csrf_field() ?><input type="hidden" name="do" value="wave"><?= $hid ?><button class="btn small">👋 Wave</button></form>
            <?php if ($spot['kind'] === 'green'): ?><form method="post" class="inline"><?= csrf_field() ?><input type="hidden" name="do" value="bench"><?= $hid ?><button class="btn small">🪑 Sit together</button></form><?php endif; ?>
            <?php if ($snacks): ?><form method="post" class="inline"><?= csrf_field() ?><input type="hidden" name="do" value="snack"><?= $hid ?>
              <select name="item_id" aria-label="Snack to share"><?php foreach ($snacks as $sn): ?><option value="<?= (int)$sn['id'] ?>"><?= e($sn['name']) ?> (<?= (int)$sn['qty'] ?>)</option><?php endforeach; ?></select>
              <button class="btn small">🍪 Share</button></form><?php endif; ?>
            <form method="post" class="inline"><?= csrf_field() ?><input type="hidden" name="do" value="rps"><?= $hid ?>
              <select name="move" aria-label="Your secret move"><?php foreach (RPS_MOVES as $mv => $lab): ?><option value="<?= e($mv) ?>"><?= e($lab) ?></option><?php endforeach; ?></select>
              <button class="btn small">Challenge</button></form>
          </span></details>
      <?php endforeach; ?></div>
      <p class="help">Waves, benches and snacks: once a day for each gnome. Rock-paper-trowel is just for fun (your wins: <?= (int)$u['rps_wins'] ?>).</p>
    <?php endif; ?>
  </div>
  <?php if ($spot['kind'] === 'board') { town_favours_box($uid, $town, $hub, $sid); require_once __DIR__ . '/includes/trail_sights.php'; echo trail_sight_board_html($u, $sid, $hub); } ?>
  <?php if ($spot['kind'] === 'teahouse' && ($rumours = teahouse_rumours($town))): ?>
    <div class="box rumours"><h3>👂 Overheard</h3><?php foreach ($rumours as $r): ?><p><?= e($r) ?></p><?php endforeach; ?>
      <p class="help">The gossip changes every hour.</p></div>
  <?php endif; ?>
  <p><a class="btn alt" href="<?= e(url('town.php?' . rtrim($q, '&'))) ?>">← Back to the square</a></p>
<?php else: ?>
  <?php // v2.0.67: main-stop page (mockup3): header, gold summary box, five-tab strip, then Square / Villagers / Shops / Orders
  $view = match ($viewReq) { 'villagers' => 'villagers', 'shops' => 'shops', 'orders' => 'orders', default => 'square' };
  $glance = in_array($view, ['square', 'villagers'], true); ?>
  <?= place_switcher_html($node, $hub ? 'hub' : 'here') ?>
  <?php $tsRid = !$hub && setting('town_states_open') === '1' ? (function () use ($uid, $node): int { require_once __DIR__ . '/includes/town_states.php'; return town_states_on() && $node['kind'] === 'market' ? (int)$node['region_id'] : 0; })() : 0;   // 2.8.100 town states (not the hub) ?>
  <?= place_header_html($tsRid ? town_state_art('stop-market.png', town_state($uid, $tsRid)) : 'stop-market.png', $town . ' town square', 'Main stop · Town square', $town, '', $tsRid ? array_merge(place_chips($u), [town_tag_html($uid, $tsRid)]) : place_chips($u)) ?>
  <?= $tsRid ? town_banner_html($uid, $tsRid, $town) . (rw_on() ? '' : town_chip_html($uid, $tsRid) . town_wren_html($uid, $tsRid)) : '' ?>
  <?php if (!$hub && ($node['kind'] ?? '') === 'market' && setting('seed_ladder_open') === '1') { require_once __DIR__ . '/includes/seed_ladder.php'; echo seed_ladder_town_line_html($u, (int)$node['region_id']); }   // 2.8.100 the seed ladder: how full the seed shop is for this gnome ?>
  <?php if ($glance && rw_on()) { require_once __DIR__ . '/includes/journey_view.php'; echo journey_here_html($u, $node, 'town.php' . ($hub ? '?hub=1' : '')); } ?>
  <?php if (!$hub) { require_once __DIR__ . '/includes/destination.php'; echo dest_resume_html($u); }   // v1.0.4: carry on along the route ?>
  <?php if ($hub && here_hub_map_on()): ?><p class="hubmaplink"><a class="btn" href="<?= e(url('here.php?hub=1')) ?>">🗺️ Mossbottom picture map</a></p><?php endif;   // 2.8.99b: the hub's Here picture ?>
  <?php if ($glance && ($fest = town_festival($town))): ?>
    <div class="festival"><span><?= $fest[1] ?></span><div><b>Today: the <?= e($fest[0]) ?>!</b> <?= e($fest[3]) ?><br><small>Everything in the square pays twice today, and there’s a festival stall on the Green.</small></div></div>
  <?php endif; ?>
  <?php if ($glance && market_day_in($town)): ?>
    <div class="festival marketbanner"><span>🧺</span><div><b>Market day in <?= e($town) ?>!</b> Stalls are up on the square, wanted goods pay extra and the best-basket judging is on.<br><a class="btn small" href="<?= e(url('marketday.php' . ($hub ? '?hub=1' : ''))) ?>">To the market →</a></div></div>
  <?php endif; ?>
  <?php $bdays = $glance ? array_filter(town_folk($town), fn($n) => npc_birthday_today($n)) : []; if ($bdays): ?>
    <p class="bday tnote">🎂 Today is <?= implode(' and ', array_map(fn($n) => '<a class="inl" href="' . e(url('villagers.php?id=' . (int)$n['id'])) . '">' . e($n['name']) . '</a>’s', $bdays)) ?> birthday! A gift today means three times as much.</p>
  <?php endif; ?>
  <?php // Today at a glance (v0.7.38; v2.0.67 gold felt box)
  $todoAll = 0; $openNow = 0; $gnomesAll = 0;
  foreach (town_spots($town) as $ts) {
      if (!spot_closed($ts)) $openNow++;
      $gnomesAll += gnome_count_at_spot((int)$ts['id'], $uid);
      foreach (town_actions((int)$ts['id']) as $ta) if ($ta['kind'] !== 'link' && !spot_closed($ts) && !journey_lock($uid, 'spot', (string)$ts['slug'])) $todoAll++;   // 2.8.60: no daily limits: every open thing to do counts
  }
  $travHere = array_filter(q('SELECT * FROM npcs WHERE traveller IS NOT NULL AND active = 1')->fetchAll(), fn($t) => traveller_stop($t)['town'] === $town);
  $favDue = 0;
  $ordersOn = setting('orders_on') === '1';
  if ($ordersOn) $favDue = orders_open_count($uid, $town);   // v1.0.0 wave 2b
  else foreach (town_folk($town) as $fn) { $fo = favour_offer($uid, $fn, $town); if ($fo && !$fo['done']) $favDue++; }
  if ($glance): ?>
  <section class="tday" aria-label="Today at a glance">
    <ul class="tday__stats">
      <li class="tday__stat"><span class="tday__ic" aria-hidden="true">📋</span><b class="tday__n"><?= $todoAll ?></b><span class="tday__l">thing<?= $todoAll === 1 ? '' : 's' ?> to do</span></li>
      <li class="tday__stat"><span class="tday__ic" aria-hidden="true">🚪</span><b class="tday__n"><?= $openNow ?></b><span class="tday__l">place<?= $openNow === 1 ? '' : 's' ?> open</span></li>
      <li class="tday__stat"><span class="tday__ic" aria-hidden="true">📌</span><b class="tday__n"><?= $favDue ?></b><span class="tday__l"><?= $ordersOn ? 'order' : 'favour' ?><?= $favDue === 1 ? '' : 's' ?> on the board</span></li>
    </ul>
    <?php $chips = [];
    if ($gnomesAll) $chips[] = '🧑‍🌾 ' . $gnomesAll . ' gnome' . ($gnomesAll === 1 ? '' : 's') . ' about';
    if (market_day_in($town)) $chips[] = '🧺 <b><a class="inl" href="' . e(url('marketday.php' . ($hub ? '?hub=1' : ''))) . '">Market day</a></b>: stalls are up!';
    elseif (($md = market_days_until()) > 0 && $md <= 2) $chips[] = '🧺 Market day in ' . $md . ' day' . ($md === 1 ? '' : 's');
    if ($chips): ?><ul class="tday__more"><?php foreach ($chips as $ch): ?><li class="tday__chip"><?= $ch ?></li><?php endforeach; ?></ul><?php endif; ?>
    <?php foreach ($travHere as $th): $isG = $th['traveller'] === 'gourmand'; ?><a class="tday__row" href="<?= e(url($isG ? 'gourmand.php' : 'villagers.php?id=' . (int)$th['id'])) ?>"><span aria-hidden="true">🧭</span><span class="tday__rowt"><b><?= e($th['name']) ?></b> is <?= $isG ? 'at ' . e((string)(npc_now($th)['spot']['name'] ?? 'his camp')) : 'visiting' ?></span><span class="tday__go" aria-hidden="true">›</span></a><?php endforeach; ?>
  </section>
  <?php endif; ?>
  <?php $present = [];
  foreach (town_spots($town) as $ps) foreach (npcs_at_spot($ps) as $n) $present[(int)$n['id']] = ['n' => $n, 'spot' => $ps];
  require_once __DIR__ . '/includes/friends.php';
  // v0.7.73: the folk who live in this town — at home now, or out
  $homeIn = []; $homeOut = [];
  foreach (q('SELECT * FROM npcs WHERE active = 1 AND traveller IS NULL ORDER BY name')->fetchAll() as $rn) {
      $hm = npc_home($rn);
      if (!$hm || $hm['region'] !== $town) continue;
      $nw = npc_now($rn);
      if (!empty($nw['home'])) $homeIn[] = [$rn, $hm];
      elseif (!isset($present[(int)$rn['id']])) $homeOut[] = [$rn, $hm, $nw];
  } ?>
  <?= main_stop_tabs_html(main_stop_tabs($hub, true, $view, count($present) + count($homeIn)), $view) ?>
  <?php if ($view === 'square' && !$hub && (setting('ppal_open') === '1' || is_admin())) { require_once __DIR__ . '/includes/puzzle_pals.php'; echo ppal_here_html($u, (int)$node['id']); }   // a waiting Puzzle Pal shows on the Here page too, not only World ?>
  <?php require_once __DIR__ . '/includes/local.php'; ?><?= folk_overlay_html() ?>
  <?php if ($view === 'villagers'): ?>
    <h3 class="gx-h">🚶 Out and about</h3>
    <?php if (!$present): ?><p class="gx-note">Nobody’s out and about in the town’s places right now. Shopkeepers are at their counters.</p><?php else: ?>
    <ul class="vlcards folkabout">
      <?php foreach ($present as ['n' => $n, 'spot' => $ps]): $fl = friend_level((int)friendship($uid, (int)$n['id'])['points']); ?>
        <?= villager_row_html(npc_portrait($n, 'small'), e($n['name']),
            [e(trim(strtolower((string)$n['personality'] . ' ' . (string)$n['species']))) . (!empty($n['traveller']) ? ' · traveller' : ''),
             '📍 <a href="' . e(url('town.php?' . $q . 'spot=' . (int)$ps['id'])) . '">' . e($ps['icon'] . ' ' . $ps['name']) . '</a> · 💛 ' . e($fl['name'])],
            '<a class="fbtn" href="' . e(url('villagers.php?id=' . (int)$n['id'])) . '" data-folk-npc="' . (int)$n['id'] . '">Chat</a>', '', '', false, npc_birthday_today($n) ? '<span class="vlcard__badge">🎂 birthday</span>' : '', url('villagers.php?id=' . (int)$n['id']), ' data-folk-npc="' . (int)$n['id'] . '"') ?>
      <?php endforeach; ?>
    </ul>
    <?php endif; ?>
    <h3 class="gx-h">🏡 At home</h3>
    <?php if (!$homeIn): ?><p class="gx-note">Nobody lives here<?= $town === HUB_REGION ? '' : ' that you know of' ?>. Travellers sleep under the stars.</p><?php else: ?>
    <ul class="vlcards homelist">
      <?php foreach ($homeIn as [$n, $hm]): $fl = friend_level((int)friendship($uid, (int)$n['id'])['points']); ?>
        <?= villager_row_html(npc_portrait($n, 'small'), e($n['name']),
            [e(trim(strtolower((string)$n['personality'] . ' ' . (string)$n['species']))), '🏡 ' . e($hm['name']) . ' · 💛 ' . e($fl['name'])],
            '<a class="fbtn" href="' . e(url('villagers.php?home=1&id=' . (int)$n['id'])) . '">🚪 Knock</a>', '', '', false, npc_birthday_today($n) ? '<span class="vlcard__badge">🎂 birthday</span>' : '', url('villagers.php?id=' . (int)$n['id']), ' data-folk-npc="' . (int)$n['id'] . '"') ?>
      <?php endforeach; ?>
    </ul>
    <?php endif; ?>
    <p class="gx-note">Knock to visit someone at home. Tap a name or Chat to talk and give a gift without leaving the page.</p>
        <p class="gx-note">📒 Only people in town right now are shown.</p>
    <div class="gx-actions"><a class="gbtn alt" href="<?= e(url('villagers.php')) ?>">Everyone you know →</a></div>
  <?php elseif ($view === 'shops'): ?>
    <?= town_shops_html($u, $town) ?>
  <?php elseif ($view === 'orders'): ?>
    <?= town_orders_html($uid, $town, $hub) ?>
  <?php else: ?>
    <h3 class="gx-h">🏘️ Places in <?= e($town) ?> <span class="gx-h__sub">tap one to go in</span></h3>
    <div class="gcards gcards--2 placecards">
      <?php foreach (town_spots($town) as $s) echo town_place_card($s, $uid, $uses, $q); ?>
    </div>
  <?php endif; ?>
  <?php if ($glance): ?>
  <?php $trav = q('SELECT * FROM npcs WHERE traveller IS NOT NULL AND active = 1 ORDER BY name')->fetchAll(); if ($trav): ?>
    <details class="fold box travellers"><summary>🧭 Where the travellers are</summary>
      <?php foreach ($trav as $t): $st = traveller_stop($t); ?>
        <p><?= npc_icon($t['species']) ?> <a href="<?= e(url('villagers.php?id=' . (int)$t['id'])) ?>"><?= e($t['name']) ?></a>:
          <?= $st['town'] === $town ? ($t['traveller'] === 'gourmand' ? '<b>here, at ' . e((string)(npc_now($t)['spot']['name'] ?? 'his camp')) . '!</b>' : '<b>here, on the Green!</b>') : 'in ' . e($st['town']) . ', then ' . e($st['next']) ?></p>
      <?php endforeach; ?></details>
  <?php endif; ?>
  <?php $up = upcoming_festivals(3); if ($up): ?>
    <details class="fold box festivals"><summary>🎪 Festivals coming up</summary>
      <?php foreach ($up as [$ft, $ff, $days]): ?><p><?= $ff[1] ?> <b><?= e($ff[0]) ?></b> in <?= e($ft) ?> · <?= $days === 0 ? '<b>today!</b>' : ($days === 1 ? 'tomorrow' : 'in ' . $days . ' days') ?></p><?php endforeach; ?>
      <p class="help"><?= rw_on() ? 'One square has a festival every market day.' : 'Each town has one festival day a month.' ?></p></details>
  <?php endif; ?>
  <?php endif; ?>
  <?php if ($view === 'square'): ?><p class="gx-note">Town things have no daily limits; your game day turns over when you sleep. ⭐ Gold-edged places are found only in <?= e($town) ?>.</p><?php endif; ?>
<?php endif; ?>
<?php page_footer();
