<?php
declare(strict_types=1);
/** The dock's status plate as JSON (v2.8.43; 2.9.6 adds the popover's Now and Pots tabs, and ?pop=1 Wren's row): assets/dock.js asks for it after an action that did not reload the page (a form sent in the background), so the clock, energy and coins on the plate are current. GET, logged in; no state changes. */
require __DIR__ . '/includes/bootstrap.php';
require_once __DIR__ . '/includes/garden_logic.php';
require_once __DIR__ . '/includes/dock.php';
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');
if (!current_user()) { http_response_code(401); echo '{}'; exit; }
$u = current_user();
$st = dock_status($u);
$out = ['plate' => $st['plate'], 'tod' => $st['tod'], 'garden' => dock_garden_ready($u), 'now' => dock_now($u), 'rail' => dock_rail($u)];   // 2.9.6: the popover's Now and Pots tabs, fresh after a background action
if (($_GET['pop'] ?? '') === '1') $out['wren'] = dock_wren($u);
if (($_GET['sart'] ?? '') === '1' && setting('stop_art_states_open') === '1') { require_once __DIR__ . '/includes/stop_art.php'; $out['sart'] = stop_art_card_here($u); }   // 2.9.81: the page shows the stop-state card: its bars follow a background action   // the popover just opened: the Now tab's last row (not cheap, so only then)
echo json_encode($out, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
