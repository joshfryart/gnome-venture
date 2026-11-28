<?php
declare(strict_types=1);
/** 2.8.101 Maplewold side quests: the buttons of a village quest card (take it on, a step, finish). POST only; back to the page it came from. */
require __DIR__ . '/includes/bootstrap.php';
require_once __DIR__ . '/includes/village_quests.php';
$u = require_login();
$back = in_array((string)($_POST['back'] ?? ''), ['here.php', 'town.php'], true) ? (string)$_POST['back'] : 'here.php';
if (!is_post() || !village_quests_on()) redirect($back);
csrf_check();
$id = (string)($_POST['quest'] ?? '');
[$ok, $msg] = match ((string)($_POST['do'] ?? '')) {
    'start' => village_quest_start($u, $id),
    'step' => village_quest_do($u, $id, ($_POST['which'] ?? '') === 'alt' ? 'alt' : 'main'),
    'finish' => village_quest_finish($u, $id),
    default => [false, 'Unknown action.'],
};
flash($msg, $ok ? 'ok' : 'err');
redirect($back);
