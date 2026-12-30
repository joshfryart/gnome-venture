<?php
declare(strict_types=1);
/**
 * v2.0.71: Rain Barrel, a Puzzles game. Turn the gutter tiles until the water from the barrel reaches every sprout with no leaks.
 * One daily barrel (same for everyone, best time counts, reward paid once a day) plus practice barrels. Dealt by the server (includes/puzzle_games.php),
 * run by assets/rainbarrel.js, handed in through puzzle_game_api.php. Styled by assets/puzzles.css.
 */
require __DIR__ . '/includes/bootstrap.php';
require_once __DIR__ . '/includes/puzzle_games.php';
$u = require_login();
if (!puzzle_game_open('barrel')) { flash('Rain Barrel is coming soon.', 'err'); redirect('puzzles.php'); }
$uid = (int)$u['id'];
$mend = !empty($_GET['mend']) && mend_on() ? q_one('SELECT id, name FROM locations WHERE id = ?', [(int)$_GET['mend']]) : null;   // a flooded village (mend.php): one small barrel, then back; opening this page again after a win settles it
$done = pz_done_today($uid, 'barrel');
$board = pz_daily_board('barrel', 10);
$solved = pz_solved($uid, 'barrel');
$best = pzgames_ensure() ? q_val("SELECT MIN(ms) FROM puzzle_runs WHERE user_id = ? AND game = 'barrel' AND day = ? AND mode = 'daily' AND status = 'done'", [$uid, game_day()]) : null;
$J = JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT;
$data = ['api' => url('puzzle_game_api.php'), 'csrf' => csrf_token(), 'hintMs' => PZ_HINT_MS, 'maxHints' => PZ_MAX_HINTS];
page_header('Rain Barrel');
?>
<div id="pz" class="rb">
  <h1><?= rw_on() ? "🪣" : "🚰" ?> Rain Barrel</h1>
  <div class="pzhost box">
    <?= puzzle_cast('jeff-water', 'Jeff with a watering can', 'pzface') ?>
    <div>
      <p class="pzline"><b>Jeff:</b> “Tip the barrel and turn the gutters until water reaches every sprout. Leaks are bad.<?= rw_solo() ? '' : ' Today’s barrel is the same for every gnome.' ?>”</p>
      <details class="fold"><summary>How to play</summary>
        <p class="help">Tap a gutter to turn it a quarter turn. Water runs from the barrel (brown) through joined gutters and turns blue. Every gutter must be joined up and no gutter may point at nothing. Sprouts are the green ends. The Old Wizard can fix one wrong tile for you: +<?= intdiv(PZ_HINT_MS, 1000) ?> seconds each, <?= PZ_MAX_HINTS ?> at most.</p>
        <p class="help">Daily barrel: best time counts, the daily reward comes once a day. Practice: any size, no reward.</p>
      </details>
    </div>
  </div>
  <div class="pzrow" id="rbtop">
    <button class="btn" id="rbdaily" type="button"<?= $mend ? ' hidden' : '' ?>><?= $done !== null ? 'Another go at today’s barrel' : 'Start today’s barrel' ?></button>
    <span class="pzprac"><select id="rbsize" aria-label="Practice size"><option value="5"<?= $mend ? ' selected' : '' ?>>Small 5×5</option><option value="6"<?= $mend ? '' : ' selected' ?>>Medium 6×6</option><option value="8">Big 8×8</option></select>
    <button class="btn ghost" id="rbprac" type="button"><?= $mend ? 'Open the gutters' : 'Practice' ?></button></span>
  </div>
  <p class="help" id="rbstat" aria-live="polite">
    <?php if ($done !== null): ?><span class="rbface rbsleep"><?= puzzle_cast('jeff-sleep', 'Jeff asleep') ?></span> Today: done ✓ best <b><?= e(puzzle_ms_text((int)$best)) ?></b>.<?php else: ?>Today’s barrel is waiting.<?php endif; ?>
    <?= $solved > 0 ? ' Solved <b>' . $solved . '</b> time' . ($solved === 1 ? '' : 's') . '.' : '' ?>
  </p>
  <div id="rbplay" hidden>
    <div class="rbbar"><span id="rbclock" aria-live="off">0:00</span><span id="rbhints"></span><button class="btn ghost" id="rbhint" type="button" title="The Old Wizard fixes one tile (+<?= intdiv(PZ_HINT_MS, 1000) ?>s)">Hint</button></div>
    <div id="rbgrid" role="group" aria-label="Gutters"></div>
    <div class="rbmsgrow"><span id="rboops" class="rbface" hidden><?= puzzle_cast('jeff-oops', 'Jeff, oops') ?></span><p id="rbmsg" class="pzmsg" aria-live="polite"></p></div>
  </div>
  <div id="rbwin" class="box" hidden>
    <span class="pzcast-wrap"><?= puzzle_cast('jeff-cheer', 'Jeff cheering', 'pzface') ?></span>
    <p id="rbwintx"></p>
    <?php if ($mend): ?><p><a class="btn" href="<?= e(url('here.php')) ?>">Back to <?= e((string)$mend['name']) ?></a></p><?php endif; ?>
  </div>
  <div class="box">
    <h2><?= rw_solo() ? 'Your times today' : 'Today’s fastest gnomes' ?></h2>
    <?php if ($board): ?>
    <ol class="pzboard">
      <?php foreach ($board as $r): ?><li class="<?= (int)$r['user_id'] === $uid ? 'me' : '' ?>"><span class="nm"><?= eu((string)$r['name']) ?></span> <b><?= e(puzzle_ms_text((int)$r['best'])) ?></b></li><?php endforeach; ?>
    </ol>
    <?php else: ?><div class="pzempty"><?= puzzle_cast('empty-box', '') ?><p class="muted"><?= rw_solo() ? 'No time yet today.' : 'No finished times yet. Be the first!' ?></p></div><?php endif; ?>
    <p class="help">Fun only: no trophies. The daily reward is Petals and a little energy, once a day.</p>
  </div>
  <p><a href="<?= e(url('puzzles.php')) ?>">← All puzzles</a></p>
</div>
<script type="application/json" id="rb-data"><?= json_encode($data, $J) ?></script>
<?php page_footer();
