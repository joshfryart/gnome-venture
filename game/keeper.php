<?php
declare(strict_types=1);
/** The Admin page of the one-player app (admin_app()): things, level, places, mending, time. It changes only this gnome's own save. */
require __DIR__ . '/includes/bootstrap.php';
require_once __DIR__ . '/includes/items.php';
require_once __DIR__ . '/includes/inventory.php';
require_once __DIR__ . '/includes/mend.php';
$u = require_login();
if (!admin_app()) redirect('gnome.php');
require_once __DIR__ . '/includes/keeper.php';

$tab = (string)($_GET['t'] ?? '');
if (!isset(KEEPER_TABS[$tab])) $tab = 'jump';

if (is_post()) {
    csrf_check();
    @set_time_limit(300);
    [$ok, $msg] = keeper_do($u, (string)($_POST['do'] ?? ''), $_POST);
    flash($msg, $ok ? 'ok' : 'err');
    redirect('keeper.php?t=' . $tab . (is_string($_POST['q'] ?? null) && $_POST['q'] !== '' ? '&q=' . urlencode($_POST['q']) : ''));
}

page_header('Admin');
echo keeper_html($u, $tab, trim((string)(is_string($_GET['q'] ?? null) ? $_GET['q'] : '')));
page_footer();
