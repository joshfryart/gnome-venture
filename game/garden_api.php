<?php
declare(strict_types=1);
// The garden scene (rework): POST only, field csrf, always JSON in the shape of g5_reply() in includes/garden5.php.
// do = state | tend (tool, sq[], item_id) | round (replant 0, same or turn) | clear (sq[]) | place (kind, ref, x, y, rot, shape) | move, away (obj, x, y, rot) | undo | crew (role, pal) | friend (give: Food Scraps, or Percy's seed item) | cellar (sq[], and cellar_id to bring a plant back)
require __DIR__ . '/includes/bootstrap.php';
require_once __DIR__ . '/includes/gardens.php';
g5_boot();
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');

$out = function (array $r, int $code = 200): never {
    $r['seeds'] = (object)$r['seeds'];   // {} and not [] when there are none
    $r['flags'] = (object)$r['flags'];
    http_response_code($code);
    echo json_encode($r, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE);
    exit;
};
$str = fn(string $k): string => is_string($_POST[$k] ?? null) ? trim($_POST[$k]) : '';
$int = fn(string $k): int => (int)$str($k);
$obj = $str('obj') ?: ($str('id') ?: $str('bed'));   // a thing's id, or a bed's "x-y"

if (!is_post()) $out(g5_reply(false, 'POST only.'), 405);
$u = current_user();
if (!$u) $out(g5_reply(false, 'Please log in first.'), 403);
if (!g5_on()) $out(g5_reply(false, 'This garden is closed for now.'), 403);
$uid = (int)$u['id'];
if (!hash_equals(csrf_token(), $str('csrf'))) $out(g5_refuse($uid, 'Your page is old. Open the garden again.'), 400);
refresh_energy($u);
$sq = is_array($_POST['sq'] ?? null) ? $_POST['sq'] : explode(',', $str('sq'));
$sq = array_slice(array_values(array_unique(array_filter($sq, fn($k) => is_string($k) && preg_match('/^\d{1,2}-\d$/', $k)))), 0, 48);

try {
    $r = match ($str('do')) {
        'state' => g5_state($uid),
        'tend' => g5_tend($uid, $str('tool'), $sq, $int('item_id')),
        'round' => g5_round($uid, $str('replant')),
        'clear' => g5_clear($uid, $sq),
        'place' => g5_place($uid, $str('kind'), $str('ref'), $int('x'), $int('y'), $int('rot'), $str('shape')),
        'move' => g5_move($uid, $obj, $int('x'), $int('y'), $int('rot')),
        'away' => g5_away($uid, $obj),
        'undo' => g5_undo($uid),
        'cellar' => g5_cellar($uid, $sq[0] ?? '', $int('cellar_id')),
        'crew' => g5_crew($uid, $str('role'), $str('pal')),
        'friend' => g5_meet($uid, max(0, $int('give'))),
        default => g5_refuse($uid, 'That is not something the garden knows.'),
    };
} catch (Throwable $e) {
    if (db()->inTransaction()) db()->rollBack();
    error_log('garden_api: ' . get_class($e) . ': ' . $e->getMessage() . ' in ' . $e->getFile() . ':' . $e->getLine());
    g5_forget();
    $r = g5_refuse($uid, 'Something went wrong there. Try again.');
}
$out($r);
