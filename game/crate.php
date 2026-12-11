<?php
declare(strict_types=1);
/**
 * 2.9.90 rebuild the area: hand in a repair crate (includes/repair_needs.php, claude/plan-rebuild-final.md 5.5). POST only, CSRF, then a flash and
 * back to the page the card was on (#crate). The gnome must stand at that village with no trip under way. 0 energy, 0 minutes, any hour, no villager.
 * A double tap, a second tab or a back-button resend finds the gate paid ("Already handed in.") and takes nothing.
 * Stop jobs (includes/stop_jobs.php): where the stop has a repair job, this does the job's bring instead (stop_job_bring); the crate holds and bank do not apply there.
 */
require __DIR__ . '/includes/bootstrap.php';
require_once __DIR__ . '/includes/adventure.php';
$u = require_login();
if (!is_post()) redirect('here.php');
csrf_check();
$uid = (int)$u['id'];
$back = safe_back('here.php');
$go = fn() => redirect((preg_match('~^(here|town|world)\.php(\?[A-Za-z0-9=&_.-]*)?$~', $back) ? $back : 'here.php') . '#crate');
if (active_expedition($uid)) { flash('Finish your trip first.', 'err'); $go(); }
$here = player_node($u);
if (rb_fn('stop_jobs', 'stop_job_place') && stop_job_place($here)) {   // stop jobs: at a village or haven with a repair job the crate is the job's bring (no gate, no pick, no bank)
    if ((int)($_POST['loc'] ?? 0) !== (int)$here['id']) { flash('Stand at that stop to hand the materials over.', 'err'); $go(); }
    [$ok, $msg] = stop_job_bring($u, $here);
    flash($msg, $ok ? 'ok' : 'err');
    $go();
}
if (!rb_load('repair_needs') || !function_exists('repair_crate_hand_in') || !repair_gates_on()) { flash('There is no crate to hand in here.', 'err'); $go(); }
if ((int)($_POST['loc'] ?? 0) !== (int)$here['id'] || ($here['kind'] ?? '') !== 'village') { flash('Stand at that village to hand the crate in.', 'err'); $go(); }
[$ok, $msg] = repair_crate_hand_in($u, $here, (int)($_POST['gate'] ?? 0), substr((string)($_POST['pick'] ?? ''), 0, 64));
flash($msg, $ok ? 'ok' : 'err');
$go();
