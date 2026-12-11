<?php
// Dev helper: php tools/bots/mkworld.php DIR NBOTS   -> DIR/game (copy, installed), DIR/bots.json
require __DIR__ . '/lib/setup.php';
[$dir, $nb] = [$argv[1], (int)($argv[2] ?? 1)];
$repo = dirname(__DIR__, 2) . '/game';
$t0 = microtime(true);
$counts = gvb_make_copy($repo, $dir . '/game', dirname($dir) . '/_assets');
fwrite(STDERR, 'copy ' . round(microtime(true) - $t0, 1) . 's rewrites: ' . json_encode($counts) . "\n");
$gvb_gen = (function () use ($dir, $nb, $t0) {
    $r = yield from gvb_install($dir . '/game');
    fwrite(STDERR, 'install ' . round(microtime(true) - $t0, 1) . 's errors: ' . json_encode($r['errors']) . "\n");
    $bots = [];
    for ($i = 0; $i < $nb; $i++) { $bots[$i] = yield from gvb_join($dir . '/game', $i, 'bot' . $i, GVB_EPOCH + $i); }
    file_put_contents($dir . '/bots.json', json_encode($bots));
    fwrite(STDERR, 'joined ' . $nb . ' ' . round(microtime(true) - $t0, 1) . "s\n");
})();
require __DIR__ . '/lib/pump.php';
