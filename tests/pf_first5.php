<?php
// The scripted first fight, what a won fight pays and the result card's facts.   php tests/pf_first5.php
declare(strict_types=1);
require __DIR__ . '/rw_app.php';
$uid = rw_app();
foreach (['adventure', 'pfight_game', 'pfdeck', 'pfintro', 'here_schema', 'explore', 'fight_scene'] as $f) require_once APP_ROOT . "/includes/$f.php";
$me = fn() => q_one('SELECT * FROM users WHERE id = ?', [$uid]);
$snail = q_one('SELECT * FROM creatures WHERE slug = ?', [PF_FIRST_CREATURE]);

/** A fight on a walk; answers [exp, enc]. */
$fight = function (array $c) use ($uid, $me): array {
    q("UPDATE expeditions SET status = 'done' WHERE user_id = ?", [$uid]);
    explore_start($me()); $exp = active_expedition($uid);
    $exp['hp'] = $exp['max_hp']; $enc = ['type' => 'creature', 'id' => (int)$c['id'], 'lv' => 0, 'sp' => 100, 'hpp' => 100, 'hp' => (int)$c['hp'], 'max' => (int)$c['hp'], 'bark' => 0, 'poison' => 0, 'used' => false, 'pfgo' => 1];
    pfight_state($me(), $exp, $enc, pf_ease($me(), $c)); $exp['encounter'] = json_encode($enc);
    return $exp;
};
$enc = fn(array $exp): array => (array)json_decode((string)$exp['encounter'], true);
$do = function (array &$exp, string $what, array $in = []) use ($enc, $me): void {
    $s = $enc($exp)['pf']; $_POST = ['nonce' => $s['nonce'], 'turn' => $s['turn']] + $in; pfight_do($me(), $exp, $what);
};
$view = function (array $exp) use ($enc, $me): array { $e = $enc($exp); return pfight_flat_data($me(), $e, pf_ease($me(), encounter_creature($e), $e['pf']), $e['pf']); };

// ---- the lesson
$exp = $fight($snail); $d = $view($exp);
ok('the first fight: an empty 3 x 3 table, no sky, one piece, one lit cell in the middle', $d['w'] === 3 && $d['pcs'] === [] && !$d['start'] && count($d['hand']) === 1 && $d['guide']['cell'] === [1, 1] && empty($d['track']['sky']), json_encode([$d['w'], $d['pcs'], $d['guide']]));
ok('the creature is no higher than the gnome', $d['foe']['level'] === 1, (string)$d['foe']['level']);
ok('it cannot be run from', $d['run'] === false); $do($exp, 'pf_run'); ok('not by a posted run either', !empty($enc($exp)['pf']) && !$enc($exp)['pf']['over']);
$links = []; $hits = [];
for ($t = 1; $t <= 3; $t++) {
    $d = $view($exp); $g = $d['guide']; $hp = $d['me']['hp'];
    if (!$g || !$g['cell']) { ok("turn $t is guided", false, json_encode($g)); break; }
    $a = pfight_flat_after($enc($exp)['pf'], [[0, ...$g['cell']]]); $links[] = count($a['chain']); $was = $d['foe']['temper'][0];
    $lit = array_values(array_filter($d['hand'][0]['lit'], fn($q) => $q['cell'] === $g['cell']))[0] ?? ['v' => 0]; $cp = pfb_cell_preview($enc($exp)['pf'], 0)[implode(',', $g['cell'])];
    ok("turn $t: few words", str_word_count($g['text']) <= 14 && str_word_count($g['put']) <= 8, $g['text'] . ' / ' . $g['put']);
    $do($exp, 'pfb_play', ['moves' => '0,' . implode(',', $g['cell'])]); $hits[] = $hp - $view($exp)['me']['hp'];
    $fell = $was - $view($exp)['foe']['temper'][0];
    if ($d['hand'][0]['type'] !== 'guard') ok("turn $t: the lit cell says how far its Temper drops", $fell > 0 && $cp['off'] === $fell && $lit['v'] === $fell, "$fell {$cp['off']} {$lit['v']}");
    ok("turn $t: what the page promised is what happened", $a['me'] === -end($hits), $a['me'] . ' ' . end($hits));
}
ok('turn 2 links two pieces', $links === [1, 2, 1], json_encode($links));
ok('its Nip takes 2, and Dodge on the ghost stops it', $hits === [2, 2, 0], json_encode($hits));
$d = $view($exp); $t4 = $exp;
ok('turn 4 is free: five pieces, no lit cell forced', count($d['hand']) === 5 && $d['guide']['cell'] === null && $d['guide']['text'] !== '');
foreach (['Charm' => ['2,0', 'charmed'], 'Swing' => ['1,2', 'seen_off']] as $n => [$at, $how]) {
    $e4 = $t4; $i = array_search($n, array_column($d['hand'], 'n'), true); $c = pfb_cell_preview($enc($e4)['pf'], $i)[$at] ?? null;
    ok("a chain of three with $n ends it: $how", $c && $c['n'] === 3 && $c['end'], json_encode($c));
    $w = $enc($e4)['pf']; pfb_play($w, [[$i, ...array_map('intval', explode(',', $at))]], $w['turn']); ok("... and it reads $how", $w['over'] === $how, (string)$w['over']);
}

// ---- the reward, on the winning turn
$xp0 = (int)$me()['xp']; $i = array_search('Charm', array_column($d['hand'], 'n'), true);
$do($exp, 'pfb_play', ['moves' => "$i,2,0"]); $e = $enc($exp); $r = $e['res'] ?? [];
ok('the win pays at once and the card has it', ($e['won'] ?? '') === 'charmed' && $r['xp'] > 0 && (int)$me()['xp'] - $xp0 >= $r['xp'] && $r['petals'] > 0, json_encode($r));
ok('a calmed creature shows its trophy tick and the new piece', ($r['trophy']['have'] ?? 0) === 1 && ($r['trophy']['new'] ?? false) && ($r['piece'][0]['name'] ?? '') === 'Small Nip' && isset($r['piece'][0]['e']['L']), json_encode([$r['trophy'] ?? null, $r['piece'] ?? null]));
$dr = $r['drops'] ?? [];
ok('the gift has its picture', $dr && !array_filter($dr, fn($x) => $x['pic'] === ''), json_encode($dr));
$xp1 = (int)$me()['xp']; $do($exp, 'pfb_play', ['moves' => '0,0,2']); $do($exp, 'pf_finish'); $x2 = (int)$me()['xp'];
ok('the button only closes it: paid once, back to the walk', $xp1 === $x2 && !$exp['encounter'] && !empty($exp['_won']) && $exp['status'] === 'active');
ok('no old fight scene waits after it', !fight_finale_pending($exp));

// ---- however you play it, it is not lost
$worst = 99; $ends = [];
for ($k = 0; $k < 60; $k++) {
    q('DELETE FROM pf_learn WHERE user_id = ?', [$uid]); $exp = $fight($snail); mt_srand($k);
    for ($n = 0; $n < 40 && !$enc($exp)['pf']['over']; $n++) {
        $s = $enc($exp)['pf']; $all = []; foreach ($s['me']['hand'] as $i => $t) foreach (pfb_cells($s, $t, 'me') as $c) $all[] = "$i,$c[0],$c[1]";
        if (!$all || $k % 3 === 0 || mt_rand(0, 3) === 0) $do($exp, 'pfb_pass'); else $do($exp, 'pfb_play', ['moves' => $all[mt_rand(0, count($all) - 1)]]);
        $worst = min($worst, (int)$exp['hp']);
    }
    $o = (string)$enc($exp)['pf']['over']; $ends[$o] = ($ends[$o] ?? 0) + 1;
}
ok('60 careless first fights (20 of them only pass): never lost, health never under 10', !array_diff(array_keys($ends), ['charmed', 'seen_off']) && $worst >= 10, json_encode($ends) . ' ' . $worst);

// ---- the next fights
$big = q_one("SELECT * FROM creatures WHERE active = 1 AND size = 'medium' AND level BETWEEN 4 AND 12 ORDER BY id LIMIT 1");
$d = $view($fight($big));
ok('fight 2: a stronger kind comes out at the gnome\'s level, with one tip and no lit cell', $d['foe']['level'] === (int)$me()['level'] && $d['guide'] && $d['guide']['cell'] === null && $d['start'], json_encode([$d['foe']['level'], $me()['level'], $d['guide'], $d['start']]));
require_once APP_ROOT . '/includes/pfdeck_view.php'; $exp = $fight($big); $s = $enc($exp)['pf']; $h = pfv_prefight_html($me(), $exp, pf_ease($me(), $big));
$txt = trim((string)preg_replace('/\s+/', ' ', strip_tags(str_replace('<', ' <', $h))));
ok('the pre-fight page shows the Temper and the level of the fight', preg_match('/Temper (\d+)/', $txt, $m) && (int)$m[1] === (int)ceil($s['fh']['max']) && str_contains(strtolower($txt), 'lv ' . $me()['level']), ($m[1] ?? '-') . ' ' . $s['fh']['max']);
ok('... and brings in the table', str_contains(pfight_flat_preload(), 'pfflat.js'));
q('UPDATE pf_learn SET fights = 10 WHERE user_id = ?', [$uid]);
ok('fight 11: at its own level', (fn($d) => $d['foe']['level'] === (int)$big['level'])($view($fight($big))));

// ---- a thing a place waits for
$need = null; for ($k = 1; $k < 9 && !$need; $k++) { mend_debug_set($uid, 'NA', $k); foreach (mend_places_of('NA') as $id => $loc) { $st = mend_state($uid, (int)$id); foreach ($st['open'] as $o) foreach ($st['steps'][$o]['needs'] as $n) if (q_val('SELECT 1 FROM items WHERE slug = ?', [$n[0]])) $need ??= $n; } }
if ($need) { $nm = (string)q_val('SELECT name FROM items WHERE slug = ?', [$need[0]]); $rows = pfight_need_rows($uid, 'NA', [$nm]); ok('a drop some place waits for says so', $rows && $rows[0]['name'] === $nm && $rows[0]['qty'] > 0 && $rows[0]['where'] !== '', json_encode($rows)); }
else ok('an open need exists to test with', false);
rw_app_end();
