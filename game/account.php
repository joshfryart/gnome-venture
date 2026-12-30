<?php
declare(strict_types=1);
require __DIR__ . '/includes/bootstrap.php';
require_once __DIR__ . '/includes/account.php';
require_once __DIR__ . '/includes/adventure.php';   // easy_roads_on()
require_once __DIR__ . '/includes/dock.php';   // dock_port_on(), dock_port_column()
$u = require_login();
$solo = rw_solo();   // the app: one player without a password, so this page is Settings: look, start page, dock, easy roads

if (is_post()) {
    csrf_check();
    if (rate_limited('account:' . $u['id'], 10, 15)) {
        flash('Too many tries. Please wait a few minutes.', 'err');
        redirect('account.php');
    }
    $do = (string)($_POST['do'] ?? '');
    if ($solo && !in_array($do, ['easy_roads', 'start_page', 'dock_port'], true)) redirect('account.php');
    [$ok, $msg] = match ($do) {
        'email' => change_email($u, (string)($_POST['current'] ?? ''), (string)($_POST['email'] ?? '')),
        'password' => change_password($u, (string)($_POST['current'] ?? ''), (string)($_POST['password'] ?? ''), (string)($_POST['password2'] ?? '')),
        'privacy' => (function () use ($u) {
            q('UPDATE users SET town_hidden = ?, garden_public = ? WHERE id = ?', [empty($_POST['town_hidden']) ? 0 : 1, empty($_POST['garden_private']) ? 1 : 0, $u['id']]);
            return [true, 'Saved.'];
        })(),
        'nudges' => (function () use ($u) {
            q('UPDATE users SET email_nudges = ? WHERE id = ?', [empty($_POST['email_nudges']) ? 0 : 1, $u['id']]);
            return [true, 'Saved.'];
        })(),
        'easy_roads' => (function () use ($u) {   // v2.0.89: moved here from My Gnome
            q('UPDATE users SET easy_roads = ? WHERE id = ?', [empty($_POST['easy_roads']) ? 0 : 1, $u['id']]);
            return [true, empty($_POST['easy_roads']) ? 'Easy roads are off: roads next to home match your level and can be tough.' : 'Easy roads are on: roads next to home stay a few levels below you, with no legendary creatures.'];
        })(),
        'start_page' => (function () use ($u) {   // graphical navigation: where logging in lands
            if (!here_ensure_schema()) return [false, 'Could not save that right now.'];
            $v = (string)($_POST['start_page'] ?? '');
            q('UPDATE users SET start_page = ? WHERE id = ?', [$v === 'home' ? 'home' : 'here', $u['id']]);
            return [true, $v === 'home' ? 'Saved: you start on Home.' : 'Saved: you start on Here.'];
        })(),
        'dock_port' => (function () use ($u) {   // 3.0.03 (Josh): the portrait phone dock can be switched off
            if (!dock_port_column()) return [false, 'Could not save that right now.'];
            $on = (string)($_POST['dock_port'] ?? '') !== 'off';
            q('UPDATE users SET dock_port = ? WHERE id = ?', [$on ? 1 : 0, $u['id']]);
            return [true, $on ? 'Saved: the phone dock is on in portrait.' : 'Saved: the phone dock is off in portrait. Turn the phone sideways and the dock is still there.'];
        })(),
        'resend' => (function () use ($u) {
            if (!empty($u['email_verified_at'])) return [true, 'Your email is already confirmed.'];
            if (rate_limited('verify:' . $u['id'], 3, 60)) return [false, 'Too many emails. Try again in an hour.'];
            record_attempt('verify:' . $u['id']);
            send_verify_email($u);
            return [true, 'Sent. Check your inbox.'];
        })(),
        'delete' => delete_account($u, (string)($_POST['current'] ?? ''), (string)($_POST['confirm'] ?? '')),
        default => [false, 'Unknown action.'],
    };
    if (!$ok) record_attempt('account:' . $u['id']);
    if ($ok && $do === 'delete') {
        $_SESSION = [];
        session_destroy();
        session_start();
        flash($msg);
        redirect('index.php');
    }
    flash($msg, $ok ? 'ok' : 'err');
    redirect('account.php');
}
page_header($solo ? 'Settings' : 'Account');
if ($solo) {   // the app: one row a setting, one tap to change it
    $seg = function (string $do, string $name, array $opts, string $on): string {
        $h = '<form method="post" class="seg">' . csrf_field() . '<input type="hidden" name="do" value="' . e($do) . '">';
        foreach ($opts as $v => $l) $h .= '<button name="' . e($name) . '" value="' . e((string)$v) . '" aria-pressed="' . ((string)$v === $on ? 'true' : 'false') . '">' . e($l) . '</button>';
        return $h . '</form>';
    };
    $row = fn(string $id, string $ic, string $title, string $small, string $control): string => '<li id="' . $id . '"><i aria-hidden="true">' . $ic . '</i><div><b>' . e($title) . '</b><small>' . e($small) . '</small></div>' . $control . '</li>';
    $h = '<h1>Settings</h1><ul class="setlist">' . $row('look', '🎨', 'Look', 'Lantern light or daylight.', theme_choice());
    if (gnav_on()) $h .= $row('startpage', '🏁', 'Start on', 'What you see when the game opens.', $seg('start_page', 'start_page', ['here' => 'The place', 'home' => 'Home'], ($u['start_page'] ?? null) === 'home' ? 'home' : 'here'));
    if (dock_on($u)) $h .= $row('dockport', '📱', 'Menu when upright', 'Sideways it is always on the left.', $seg('dock_port', 'dock_port', ['on' => 'At the bottom', 'off' => 'At the top'], dock_port_on($u) ? 'on' : 'off'));
    $easy = easy_roads_on($u);
    $h .= $row('easyroads', '🛣️', 'Roads near home', $easy ? 'Creatures there stay a few levels below you.' : 'Creatures there match your level.', $seg('easy_roads', 'easy_roads', ['1' => 'Easy', '0' => 'Tough'], $easy ? '1' : '0'));
    echo $h . '</ul>';
    page_footer();
    exit;
}
?>
<h1>⚙️ Account</h1>
<p class="help">Logged in as <b><?= e($u['username']) ?></b> (your log-in name, which only you see). See our <a href="<?= e(url('page.php?p=privacy')) ?>">privacy policy</a>.</p>
<?php if (empty($u['email_verified_at'])): ?>
<form method="post" class="form"><?= csrf_field() ?><input type="hidden" name="do" value="resend">
  <p class="help">Your email is not confirmed yet. <button class="btn small">Resend</button></p></form>
<?php endif; ?>
<div class="box narrow">
  <h2>Email</h2>
  <form method="post" class="form"><?= csrf_field() ?><input type="hidden" name="do" value="email">
    <label>New email <input type="email" name="email" value="<?= e((string)$u['email']) ?>" required autocomplete="email"></label>
    <label>Current password <input type="password" name="current" required autocomplete="current-password"></label>
    <button class="btn small">Change email</button></form>
</div>
<div class="box narrow">
  <h2>Password</h2>
  <form method="post" class="form"><?= csrf_field() ?><input type="hidden" name="do" value="password">
    <label>Current password <input type="password" name="current" required autocomplete="current-password"></label>
    <label>New password (10+ characters) <input type="password" name="password" required minlength="10" autocomplete="new-password"></label>
    <label>New password again <input type="password" name="password2" required minlength="10" autocomplete="new-password"></label>
    <button class="btn small">Change password</button></form>
</div>
<div class="box narrow">
  <h2>Look</h2>
  <?= theme_choice() /* v1.6.5 */ ?>
  <p class="help">Dark is the default. “Match my phone” follows your phone’s own setting.</p>
</div>
<?php if (gnav_on()): $sp = ($u['start_page'] ?? null) === 'home' ? 'home' : 'here'; ?>
<div class="box narrow" id="startpage">
  <h2>🏁 Start on</h2>
  <form method="post" class="form startrow"><?= csrf_field() ?><input type="hidden" name="do" value="start_page">
    <label>When I log in, open <select name="start_page"><option value="here"<?= $sp === 'here' ? ' selected' : '' ?>>Here (the picture of where I am)</option><option value="home"<?= $sp === 'home' ? ' selected' : '' ?>>Home (today’s news and my gnome)</option></select></label>
    <button class="btn small">Save</button></form>
</div>
<?php endif; ?>
<?php if (dock_on($u)): $dp = dock_port_on($u); ?>
<div class="box narrow" id="dockport">
  <h2>📱 Phone dock in portrait</h2>
  <form method="post" class="form startrow"><?= csrf_field() ?><input type="hidden" name="do" value="dock_port">
    <label>Phone dock in portrait: <select name="dock_port"><option value="on"<?= $dp ? ' selected' : '' ?>>On</option><option value="off"<?= $dp ? '' : ' selected' ?>>Off</option></select></label>
    <button class="btn small">Save</button></form>
  <p class="help">On a phone held upright, the dock (menus, status plate and page buttons) sits along the bottom. Off brings back the header, status strip, bottom bar and menu. Held sideways, the dock is always there. Tablets and computers are not changed.</p>
</div>
<?php endif; ?>
<div class="box narrow" id="easyroads">
  <h2>🛣️ Easy roads</h2>
  <form method="post" class="form"><?= csrf_field() ?><input type="hidden" name="do" value="easy_roads">
    <label class="check"><input type="checkbox" name="easy_roads" value="1" <?= easy_roads_on($u) ? 'checked' : '' ?>> Keep the roads next to home easy</label>
    <p class="help"><?= easy_roads_on($u) ? 'On: on the roads next to your home, towns and gardens, creatures stay at most ' . (int)setting('easy_roads_gap') . ' levels below you (level ' . easy_road_cap($u) . ' or lower) and legendary creatures stay away.' : 'Off: on the roads next to your home, towns and gardens, creatures match your level (level ' . max(1, (int)$u['level']) . '), and the ones you meet can be tough.' ?> Roads further out and off the path are not changed.</p>
    <button class="btn small">Save</button></form>
</div>
<div class="box narrow">
  <h2>Being seen</h2>
  <form method="post" class="form"><?= csrf_field() ?><input type="hidden" name="do" value="privacy">
    <label class="check"><input type="checkbox" name="town_hidden" value="1" <?= (int)$u['town_hidden'] ? 'checked' : '' ?>> Hide me from the “Gnomes here” lists in town squares</label>
    <p class="help">Hidden gnomes can still do everything in town, but others won’t see them or be able to wave, share or challenge them.</p>
    <label class="check"><input type="checkbox" name="garden_private" value="1" <?= (int)$u['garden_public'] === 1 ? '' : 'checked' ?>> Keep my gardens private (no visitors, no Garden of the Month)</label>
    <p class="help">Visitors can only look, never touch. Your <a href="<?= e(url('profile.php')) ?>">profile</a> shows your name, level and ribbons either way.</p>
    <button class="btn small">Save</button></form>
</div>
<div class="box narrow">
  <h2>Reminders</h2>
  <form method="post" class="form"><?= csrf_field() ?><input type="hidden" name="do" value="nudges">
    <label class="check"><input type="checkbox" name="email_nudges" value="1" <?= (int)($u['email_nudges'] ?? 0) === 1 ? 'checked' : '' ?>> <span>Email me when my harvest is ready or I have been away a while</span></label>
    <p class="help"><?= empty($u['email_verified_at']) ? 'Needs a confirmed email. ' : '' ?>At most one email every few days. Every email has a one-click stop link.</p>
    <button class="btn small">Save</button></form>
</div>
<div class="box narrow danger">
  <h2>Delete my account</h2>
  <p class="help">This removes your name, email and anything that identifies you, and you won’t be able to log in again. Anything you’re holding for other players
    (trade offers, wages for jobs) goes back to them. Your items and gardens are not returned. This can’t be undone.</p>
  <form method="post" class="form" data-confirm="Really delete your account forever?"><?= csrf_field() ?><input type="hidden" name="do" value="delete">
    <label>Password <input type="password" name="current" required autocomplete="current-password"></label>
    <label>Type DELETE to confirm <input name="confirm" required autocomplete="off"></label>
    <button class="btn small alt">Delete my account</button></form>
</div>
<?php page_footer();
