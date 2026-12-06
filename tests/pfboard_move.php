<?php
// php tests/pfboard_move.php GAMEDIR : prints one legal move for the test gnome in its current board fight, as "handIndex,x,y" (or "c,x,y" when only the set-aside group fits, "PASS" when nothing fits, "FLIP i" in a v1 fight when only a flipped piece fits, or "NONE" when there is no board fight).
$_SERVER['SCRIPT_NAME'] = '/adventure.php';
require $argv[1] . '/includes/bootstrap.php';
require_once $argv[1] . '/includes/adventure.php';
require_once $argv[1] . '/includes/pfight_game.php';
$u = q_one("SELECT * FROM users WHERE username = 'sprout'");
$exp = active_expedition((int)$u['id']);
$enc = $exp && $exp['encounter'] ? json_decode((string)$exp['encounter'], true) : null;
$s = $enc['pf'] ?? null;
if (!$s || ($s['mode'] ?? '') !== 'board') { echo "NONE\n"; exit; }
$mode = $argv[2] ?? 'place';
if ($mode !== 'place' && !empty($s['over'])) { echo "NONE\n"; exit; }   // setting a piece aside takes a turn and can end the fight (the creature is charmed at the end of that round): nothing more to set aside or play then
// The game refuses a play with a Snack piece when the gnome is not hurt, or with more Snack pieces than it has snacks left to eat (pfight_game.php). $eat = how many Snack pieces one play may hold right now; $sn() counts the Snack pieces in a list of tiles.
$eat = (int)$s['me']['hp'] < (int)$s['me']['max'] ? max(0, min(snacks_left($u, $enc), (int)array_sum(array_column(fight_snacks($u), 'qty')))) : 0;
$sn = fn(array $tiles): int => count(array_filter($tiles, fn($t) => ($t['tag'] ?? '') === 'snack'));
if ($mode === 'join') {   // a legal "j,a,b,SIDE" (set two hand pieces aside), or NONE
    $hand = $s['me']['hand'];
    foreach ($hand as $ai => $ta) foreach ($hand as $bi => $tb) { if ($ai === $bi || $sn([$ta, $tb]) > $eat) continue; foreach (PFB_SIDE as $side => [$dx, $dy]) { $g = ['pcs' => [['tile' => $ta, 'x' => 0, 'y' => 0]]]; if (pfb_group_fit($g, $tb, $dx, $dy) === true) { echo "j,$ai,$bi,$side\n"; exit; } } }
    echo "NONE\n"; exit;
}
if ($mode === 'add') {   // a legal "h,b,anc,SIDE" onto the set-aside group, or NONE
    $g = $s['me']['held'] ?? null; if (!$g) { echo "NONE\n"; exit; }
    foreach ($s['me']['hand'] as $bi => $t) { if ($sn(array_merge(array_column($g['pcs'], 'tile'), [$t])) > $eat) continue; $o = pfb_group_options($g, $t); if ($o) { echo "h,$bi,{$o[0][0]},{$o[0][1]}\n"; exit; } }
    echo "NONE\n"; exit;
}
if ($mode === 'group') {   // "c,x,y" for the set-aside group, or NONE
    $g = $s['me']['held'] ?? null; $sp = $g && $sn(array_column($g['pcs'], 'tile')) <= $eat ? pfb_group_spots($s, $g) : []; echo $sp ? "c,{$sp[0][0]},{$sp[0][1]}\n" : "NONE\n"; exit;
}
$m = null;
if (!empty($s['v1']) && empty($s['wear'])) {   // 2.7.01: until a tool piece has been played, prefer one (keeps pfdeck_v1's wear check deterministic)
    foreach ($s['me']['hand'] as $i => $tile) {
        if (($tile['src'] ?? '') !== 'tool' || $sn([$tile]) > $eat) continue;
        foreach (pfb_cells($s, $tile, 'me') as [$x, $y]) { $w = $s; if (pfb_place($w, 'me', $i, $x, $y) !== null) { $m = [$i, $x, $y]; break 2; } }
    }
}
if (!$m) $m = pfb_search($s, 'me');
if ($m && $sn([$s['me']['hand'][$m[0]]]) > $eat) {   // the best move is a Snack the game would refuse: take any other piece that fits (none: keep it, so a stuck fight still shows)
    foreach ($s['me']['hand'] as $i => $tile) {
        if ($sn([$tile])) continue;
        foreach (pfb_cells($s, $tile, 'me') as [$x, $y]) { $w = $s; if (pfb_place($w, 'me', $i, $x, $y) !== null) { $m = [$i, $x, $y]; break 2; } }
    }
    if ($sn([$s['me']['hand'][$m[0]]]) && pfb_v1r($s, 'freepass')) { echo "PASS\n"; exit; }   // a new fight lets you pass with a piece that fits
}
if (!$m && !empty($s['v1'])) foreach (array_keys($s['me']['hand']) as $i) {   // v1: nothing fits as dealt; "FLIP i" when flipping hand piece i gives a move
    if (!pfb_can_flip($s, $i)) continue; $w = $s; pfb_flip($w, $i, $w['turn']); if (pfb_search($w, 'me')) { echo "FLIP $i\n"; exit; }
}
if (!$m && !empty($s['me']['held']) && $sn(array_column($s['me']['held']['pcs'], 'tile')) <= $eat && ($sp = pfb_group_spots($s, $s['me']['held']))) { echo "c,{$sp[0][0]},{$sp[0][1]}\n"; exit; }   // no hand piece fits but the set-aside group does: the game refuses a pass then, so play the group
echo $m ? $m[0] . ',' . $m[1] . ',' . $m[2] . "\n" : "PASS\n";
