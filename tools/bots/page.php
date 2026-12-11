<?php
// Debug tool: one request against a world, as a bot.   php tools/bots/page.php WORLD_GAME_DIR BOT_N PAGE[?query] [post k=v ...] [--html] [--now=TS]
// Prints status, redirect, messages, errors, the state row and the page's POST forms.
require __DIR__ . '/lib/setup.php';
$a = array_slice($argv, 1); $flags = array_values(array_filter($a, fn($x) => str_starts_with($x, '--'))); $a = array_values(array_filter($a, fn($x) => !str_starts_with($x, '--')));
[$root, $n, $page] = [$a[0], (int)$a[1], $a[2]];
$post = null; foreach (array_slice($a, 3) as $kv) { [$k, $v] = explode('=', $kv, 2) + [1 => '']; $post[$k] = $v; }
$now = GVB_EPOCH + 6 * 3600; foreach ($flags as $f) if (str_starts_with($f, '--now=')) $now = (int)substr($f, 6);
$bots = is_file(dirname($root) . '/bots.json') ? json_decode((string)file_get_contents(dirname($root) . '/bots.json'), true) : [];
$b = $bots[$n] ?? ['sid' => 'bot' . $n, 'uid' => 0, 'csrf' => ''];
$gvb_gen = (function () use ($root, $page, $post, $b, $flags, $now) {
    if ($post !== null && !isset($post['csrf'])) { $r0 = yield gvb_req($root, 'index.php', null, ['sid' => $b['sid'], 'now' => $now, 'eval' => fn() => csrf_token()]); $post['csrf'] = $r0['csrf']; }
    $r = yield gvb_req($root, $page, $post, ['sid' => $b['sid'], 'uid' => $b['uid'], 'forms' => 1, 'html' => in_array('--html', $flags, true), 'now' => $now, 'seed' => crc32($page . json_encode($post))]);
    if (isset($r['html'])) { echo $r['html'], "\n"; unset($r['html']); }
    $forms = $r['forms']; unset($r['forms']);
    echo json_encode($r, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), "\n";
    foreach ($forms as $f) { unset($f['f']['csrf'], $f['f']['_n']); echo '  FORM ', $f['a'], ' ', json_encode($f['f'], JSON_UNESCAPED_UNICODE), ' btn=', json_encode(array_map(fn($x) => ($x[0] ? $x[0] . '=' . $x[1] . ':' : '') . $x[2] . ($x[3] ? ' [off]' : ''), $f['b']), JSON_UNESCAPED_UNICODE), $f['in'] ? ' in=' . json_encode($f['in']) : '', $f['sel'] ? ' sel=' . substr(json_encode($f['sel']), 0, 300) : '', "\n"; }
})();
require __DIR__ . '/lib/pump.php';
