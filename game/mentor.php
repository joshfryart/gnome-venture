<?php
declare(strict_types=1);
// v0.9.4: a calling mentor's lodge. Talk to them, take on a chapter, hand in what they ask for, finish it.
// 2.8.99c: every calling mentor lives in the Mentors' Hall in Mossbottom, reachable from anywhere (calling_quests.php ensure_calling_mentors).
require __DIR__ . '/includes/bootstrap.php';
require_once __DIR__ . '/includes/garden_logic.php';
require_once __DIR__ . '/includes/calling_view.php';
$u = require_login();
$uid = (int)$u['id'];

// Which mentor: ?m=slug, or the one for this gnome's calling
$slug = (string)($_POST['m'] ?? $_GET['m'] ?? '');
$calling = '';
foreach (CALLING_MENTORS as $key => $m) {
    if ($m[1] === $slug || ($slug === '' && $key === ($u['calling'] ?? ''))) { $calling = $key; $slug = $m[1]; break; }
}
$npc = $calling !== '' ? calling_mentor($calling) : null;
if (!$npc) {
    flash($slug === '' ? 'Choose a calling first (My Gnome → Calling) and your mentor will be waiting.' : 'Nobody by that name teaches here.', 'err');
    redirect($slug === '' ? 'gnome.php?tab=calling' : calling_hall_url());   // 2.8.99c: an unknown mentor: the hall, where all six are
}
$nid = (int)$npc['id'];

if (is_post()) {
    csrf_check();
    $ch = (int)($_POST['ch'] ?? 0);
    $do = (string)($_POST['do'] ?? '');
    $chRow = $ch ? calling_chapter($ch) : null;
    if ($do !== 'talk' && (!$chRow || $chRow['calling'] !== $calling || ($u['calling'] ?? '') !== $calling)) {
        [$ok, $msg] = [false, $npc['name'] . ' only teaches their own calling’s chapters, and only to gnomes of that calling.'];
    } elseif ($do === 'trip') {   // an old free-trip form (2.6.34-2.8.98): nothing moves any more, the mentor is in Mossbottom, reachable from anywhere
        [$ok, $msg] = calling_mentor_trip($u, $ch);
    } elseif ($do === 'trip_start') {   // an old "travel and take it on" form: no travel now, it just takes the chapter on
        [$ok, $msg] = calling_mentor_trip($u, $ch);
        if ($ok) {
            $u2 = q_one('SELECT * FROM users WHERE id = ?', [$uid]);
            [$ok2, $msg2] = $u2 && npc_here($u2, $nid) ? calling_start($u2, $ch) : [false, $npc['name'] . ' isn’t here right now.'];
            $msg .= ' ' . $msg2; $ok = $ok2;
        }
    } elseif (!npc_here($u, $nid)) {
        [$ok, $msg] = [false, $npc['name'] . ' isn’t here right now (' . calling_mentor_where($npc) . ').'];
    } else {
        [$ok, $msg] = match ($do) {
            'talk' => npc_talk($u, $nid),
            'start' => calling_start($u, $ch),
            'hand_in' => calling_hand_in($u, $ch),
            'finish' => calling_finish($u, $ch),
            default => [false, 'Unknown action.'],
        };
    }
    if ($msg !== '') flash($msg, $ok ? 'ok' : 'err');
    redirect('mentor.php?m=' . urlencode($slug) . ($ch ? '#chapter-' . $ch : ''));
}

$u = q_one('SELECT * FROM users WHERE id = ?', [$uid]);
$here = npc_here($u, $nid);
if ($here) { require_once __DIR__ . '/includes/folk_list.php'; npc_meet($uid, [$nid]); }
$f = friendship($uid, $nid);
$lvl = friend_level((int)$f['points']);
$today = hollow_date('Y-m-d');
$mine = ($u['calling'] ?? '') === $calling;
$chapters = calling_chapters_for($calling);
$name = CALLINGS[$calling][0] ?? $calling;
page_header($npc['name']);
?>
<p class="crumbs">📜 <a href="<?= e(url('gnome.php?tab=calling')) ?>">My calling</a> › <a href="<?= e(url(calling_hall_url())) ?>">🍄 <?= e(CALLING_MENTOR_HALL[2]) ?></a> › <b><?= e($npc['name']) ?></b></p>
<div class="box npchead">
  <div class="jintro"><a href="<?= e(url('villagers.php?id=' . $nid)) ?>"><?= npc_portrait($npc, 'small') ?></a>
    <div>
      <h1><?= npc_icon($npc['species']) ?> <?= e($npc['name']) ?></h1>
      <p class="muted"><?= e(strtolower(trim((string)$npc['personality'] . ' ' . (string)$npc['species']))) ?> · calling mentor of the <?= e($name) ?>s</p>
      <p><?= e((string)$npc['bio']) ?></p>
      <p class="help">📍 <?= e(calling_mentor_where($npc)) ?><?= $here ? ' · <b class="good">here now</b>' : '' ?> · 💛 <?= e($lvl['name'] ?? 'Stranger') ?></p>
      <p class="help">🍄 All six calling mentors live in <a href="<?= e(url(calling_hall_url())) ?>"><?= e(CALLING_MENTOR_HALL[2]) ?></a> in <?= e(HUB_REGION) ?>, reachable from anywhere.</p>
      <?php if ($here): ?>
        <?php if ($f['last_talk'] === $today): ?><p class="help">You have already chatted today.</p>
        <?php else: ?><form method="post" class="inline"><?= csrf_field() ?><input type="hidden" name="do" value="talk"><input type="hidden" name="m" value="<?= e($slug) ?>"><button class="btn small">💬 Talk</button></form><?php endif; ?>
      <?php else: ?><p class="help"><?= e($npc['name']) ?> is not in <?= e(CALLING_MENTOR_HALL[2]) ?> right now.</p><?php endif; ?>
    </div>
  </div>
</div>

<?php if (!$mine): ?>
  <div class="box notice"><p><?= e($npc['name']) ?> only teaches the <b><?= e($name) ?></b> calling.<?= !empty($u['calling']) ? ' Yours is ' . e(CALLINGS[$u['calling']][0] ?? '') . '.' : ' You have not picked a calling yet. You can do that on the Calling page of your gnome.' ?></p></div>
<?php elseif (setting('calling_quests') !== '1'): ?>
  <div class="box notice"><p>Calling chapters are switched off for now.</p></div>
<?php else: ?>
  <?php
  $nextTier = 2 + (int)($u['calling_qt'] ?? 0);
  $past = [];
  foreach ($chapters as $ch) {
      $st = calling_status($u, $ch);
      if ($st['state'] === 'done' || (int)$ch['tier'] < $nextTier) { $past[] = [$ch, $st]; continue; }
      calling_chapter_box($u, $ch, $st, $npc, $here);
  }
  if ($past): ?>
    <details class="fold box"><summary>✔ Finished chapters (<?= count($past) ?>)</summary>
      <?php foreach ($past as [$ch, $st]) calling_chapter_box($u, $ch, $st, $npc, $here); ?>
    </details>
  <?php endif; ?>
  <p class="help">Journeyman needs gnome level <?= calling_level_for_tier(2) ?> and this mentor's first chapter. Master needs level <?= calling_level_for_tier(3) ?> and the second. You keep each tier's perks once you have earned them.</p>
<?php endif; ?>
<?php page_footer();
