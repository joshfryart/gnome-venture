<?php
declare(strict_types=1);
require __DIR__ . '/includes/bootstrap.php';
$u = require_login();
$uid = (int)$u['id'];

if (tour5_on()) {   // the first 30 minutes: its full-picture scenes live here (includes/tour5.php)
    $step = (int)($u['tour_step'] ?? 0);
    if (isset($_GET['strip'])) {   // the plank asks for itself again after something changed on a page that did not reload
        $GLOBALS['t5_page'] = basename((string)$_GET['strip']);
        $step = $step > 0 ? tour_settle($uid, $step) : 0;
        header('Content-Type: text/html; charset=utf-8');
        exit($step > 0 ? tour5_strip($step) : '');
    }
    if (is_post()) {
        csrf_check();
        $do = (string)($_POST['do'] ?? '');
        if ($do === 'skip') { tour_skip($uid); redirect('here.php'); }
        $key = tour5_key($step);
        if ($do === 'next' && in_array($_POST['k'] ?? '', ['lost', 'tired'], true) && TOUR5[$key][0] !== 'scene') redirect(tour5_unsnag($uid, $key));
        if ($do === 'next' && $key !== '' && $key === (string)($_POST['k'] ?? '')) redirect(tour5_press($uid, $key, (string)($_POST['pick'] ?? '')));
        redirect('tour.php');
    }
    if ($step > 0) $step = tour_settle($uid, $step);
    $key = tour5_key($step);
    if ($key === '') redirect('here.php');
    if ($snag = tour5_snag($uid, $key)) $key = $snag;
    elseif (TOUR5[$key][0] !== 'scene' && tour5_link($key) !== 'tour.php') redirect(tour5_link($key));
    $s = tour5_scene($uid, $key);
    $img = fn(string $f, string $cls, string $alt = ''): string => '<img class="' . $cls . '" src="' . e(url($f)) . '" alt="' . e($alt) . '">';
    $GLOBALS['t5_scene'] = true;  unset($_SESSION['t5_show']);
    page_header('The first morning'); ?>
<div class="t5 <?= e($s['cls']) ?>" id="t5" data-k="<?= e($key) ?>">
  <?= $img($s['pic'], 't5-pic') ?><i class="t5-shade" aria-hidden="true"></i>
  <?php if (str_contains($s['cls'], 't5-bunting')): ?><div class="t5-flags" aria-hidden="true"><?= str_repeat('<i></i>', 18) ?></div><?php endif; ?>
  <?php if ($s['at']): ?><ol class="t5-steps" aria-label="Step <?= $s['at'] ?> of 3"><?php for ($i = 1; $i <= 3; $i++): ?><li<?= $i <= $s['at'] ? ' class="on"' : '' ?>></li><?php endfor; ?></ol><?php endif; ?>
  <?php if ($s['pair']): ?><div class="t5-pair"><?= $img($s['pair'][0], '', 'Before') ?><b aria-hidden="true">›</b><?= $img($s['pair'][1], '', 'After') ?></div><?php endif; ?>
  <div class="t5-low">
    <?php if ($s['who'] && $s['who'][0] !== ''): ?><figure class="t5-who"><?= $img($s['who'][0], '') ?><figcaption><?= e($s['who'][1]) ?></figcaption></figure><?php endif; ?>
    <div class="t5-say">
      <?php foreach ($s['say'] as $l): ?><p><?= e($l) ?></p><?php endforeach; ?>
      <?php foreach ($s['gift'] as [$g, $t]): $gp = 'assets/img/ph/' . $g . '.png'; ?><p class="t5-gift"><?= is_file(APP_ROOT . '/' . $gp) ? $img($gp, '') : '<span aria-hidden="true">' . e($g) . '</span>' ?> <?= e($t) ?></p><?php endforeach; ?>
    </div>
    <form method="post" class="t5-btns"><?= csrf_field() ?><input type="hidden" name="do" value="next"><input type="hidden" name="k" value="<?= e($key) ?>">
      <?php foreach ($s['btn'] as [$v, $l]): ?><button class="t5-btn" name="pick" value="<?= e($v) ?>"><?= e($l) ?></button><?php endforeach; ?>
    </form>
  </div>
</div>
<?php page_footer();
    exit;
}

if (is_post()) {
    csrf_check();
    if (($_POST['do'] ?? '') === 'skip') {
        tour_skip($uid);
        flash('🐦 Wren tips her cap. “Off you go then! Your Almanac has the basics if you need them.”');
        flash(tour_energy_note($uid));   // v1.6.2
    } elseif (in_array($_POST['do'] ?? '', ['start', 'later', 'nextstep'], true)) {
        tour_answer($uid, (string)$_POST['do']);   // v2.4.97
    }
}
redirect('garden.php');
