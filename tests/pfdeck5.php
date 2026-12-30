<?php
// The five regions' combat data: roster, 6-piece decks, where every piece comes from, grants, trophies, packing, level gates.   php tests/pfdeck5.php
declare(strict_types=1);
require __DIR__ . '/rw_app.php';
$uid = rw_app();
require_once APP_ROOT . '/includes/pfdeck.php'; require_once APP_ROOT . '/includes/adventure.php';
$set = fn(string $col, $v) => q("UPDATE users SET $col = ? WHERE id = ?", [$v, $uid]);
$find = function (string $key) use ($uid): ?array { foreach (pfd_deck(q_one('SELECT * FROM users WHERE id = ?', [$uid]))['pieces'] as $p) if ($p['key'] === $key) return $p; return null; };

// ---- the roster
$act = q('SELECT * FROM creatures WHERE active = 1')->fetchAll(); $by = []; $err = [];
foreach ($act as $c) {
    $x = pfd_roster()[$c['slug']] ?? null; if (!$x) { $err[] = $c['slug'] . ' is not in the roster'; continue; }
    $by[$x['region']][] = $c; $f = R5_FLOOR[$x['region']];
    if ((int)$c['level'] !== $x['level'] || $x['level'] < $f || $x['level'] > $f + 19) $err[] = $c['slug'] . ' level ' . $c['level'];
    if (!is_file(APP_ROOT . '/assets/img/ph/creature-' . $c['slug'] . '.png')) $err[] = $c['slug'] . ' has no picture';
}
ok('88 creatures are active, each in the roster, with a picture, at a level of its region', count($act) === 88 && !$err, count($act) . ' ' . implode(', ', $err));
foreach (R5 as $code) ok("$code has 14 to 18 creatures", count($by[$code] ?? []) >= 14 && count($by[$code]) <= 18, (string)count($by[$code] ?? []));
$err = [];
foreach (R5 as $code) foreach (q('SELECT z.zone_num AS z, l.landscape AS land FROM locations l JOIN zones z ON z.id = l.zone_id JOIN regions g ON g.id = l.region_id WHERE g.code = ? GROUP BY z.zone_num, l.landscape', [$code])->fetchAll() as $r) {
    [$lo, $hi] = rw_zone_band($code, (int)$r['z']); $n = 0;
    foreach ($by[$code] as $c) if (in_array($r['land'], explode(',', $c['landscapes']), true) && $c['size'] !== 'boss' && (int)$c['level'] >= $lo - 3 && (int)$c['level'] <= $hi + 1) $n++;
    if ($n < 3) $err[] = "$code {$r['land']} $lo-$hi: $n";
}
ok('every landscape has 3 or more ordinary creatures at its own levels', !$err, implode('; ', $err));
$err = [];
foreach (R5 as $i => $code) { $b = q_one('SELECT * FROM creatures WHERE slug = ?', [R5_BOSS[$code]]); if ((int)$b['level'] !== 20 * ($i + 1) || (int)$b['active'] !== 0) $err[] = $b['slug'] . ' ' . $b['level']; }
ok('the guardians stand at 20, 40, 60, 80 and 100 and never walk the roads', !$err, implode(', ', $err));
$before = q('SELECT * FROM creatures ORDER BY id')->fetchAll(); rw_hook('roster', null);
ok('writing the roster twice changes nothing', $before === q('SELECT * FROM creatures ORDER BY id')->fetchAll());
$page = (string)q_val("SELECT body FROM encyclopedia_entries WHERE unlock_key = 'creature:thunder-yak'");
ok('the Almanac says where and at what level', str_contains($page, 'The Rainroot Reaches (mountain)') && str_contains($page, '[/b] 89'), $page);

// ---- their decks
$err = []; $names = [];
foreach (array_keys(pfd_roster()) as $slug) {
    $f = pfd_foe_row(q_one('SELECT * FROM creatures WHERE slug = ?', [$slug]), 'CB'); $boss = $f['size'] === 'boss'; $d = $f['deck'];
    $n = array_count_values(array_column($d, 'layer')) + ['base' => 0, 'uni' => 0, 'reg' => 0];
    if ([$n['base'], $n['uni'], $n['reg']] !== [3, $boss ? 4 : 2, 1]) $err[] = $slug . ' ' . json_encode($n);
    if (count(array_filter($d, fn($p) => $p['t'] === 'hurt')) < 2) $err[] = $slug . ' has under 2 Hurt';
    foreach ($d as $p) if ($p['tag'] !== '' && !in_array($p['tag'], PFD_FOE_TAGS[$p['t']], true)) $err[] = "$slug {$p['n']}: {$p['tag']} on {$p['t']}";
    foreach ($f['ab'] as $a) if (!isset(PFB_ABIL[$a]) || PFB_ABIL[$a][0] !== 'N') $err[] = "$slug trait $a";
    if ($f['region'] === 'NA' && $f['ab']) $err[] = "$slug has a trait in the Maplewold";
    if ($f['region'] !== pfd_roster()[$slug]['region']) $err[] = "$slug region";
    if ($boss !== (pfd_aoe($slug) !== null)) $err[] = "$slug area attack";
    if (!isset(PFB_AI[$f['ai']])) $err[] = "$slug style {$f['ai']}";
}
ok('every deck: 3 family + 2 own (boss 4) + 1 region, tags and traits the engine knows, bosses with their own area attack', !$err, implode('; ', array_slice($err, 0, 8)));
$own = []; foreach (pf_data_lines('pf_creature_pieces.txt') as $r) $own[] = $r[2];
ok('no two creatures share the name of an own piece', count($own) === count(array_unique($own)), implode(',', array_keys(array_filter(array_count_values($own), fn($n) => $n > 1))));

// ---- where pieces come from
$all = pfd_all_pieces(); $err = [];
foreach ($all as $k => $p) { $w = pfd_where($k); if (strlen($w) < 12 || !str_ends_with($w, '.') || str_contains($w, 'its village') || preg_match('/\bthe  /', $w)) $err[] = "$k: $w"; }
ok(count($all) . ' pieces, each says where it comes from', !$err, implode('; ', $err));
$src = array_count_values(array_column($all, 'src'));
ok('place 24, region 10, trophies 23, crop kinds 9, crafts 7, tools 18, callings 12', [$src['stat'], $src['region'], $src['trophy'], $src['crop'], $src['craft'], $src['tool'], $src['calling']] === [24, 10, 23, 9, 7, 18, 12], json_encode($src));
$err = [];
foreach (R5_MEND as $code => [$villages]) foreach ($villages as $i => $v) {
    $n = count(array_filter(pfd_place_pieces(), fn($p) => $p['place'] === $v && $p['code'] === $code));
    if ($n !== ($i < 5 && !($code === 'SA' && $i === 4) ? 1 : 0)) $err[] = "$v: $n";
}
ok('place pieces: villages 1 to 5 of every region one each, the Reaches\' 5th and every 6th none', !$err, implode(', ', $err));
$names = array_column($all, 'n'); $dup = array_keys(array_filter(array_count_values($names), fn($n) => $n > 1));
ok('no two pieces have the same name', !$dup, implode(', ', $dup));
$err = []; foreach ($all as $p) if ($p['src'] === 'legend' && !item_id_by_slug($p['ref'])) $err[] = $p['ref'];
ok('every legend crop is an item', !$err, implode(', ', $err));
$err = [];
foreach (LEVEL_UNLOCKS as $lv => $rows) foreach ($rows as [$k]) if (str_starts_with($k, 'knack:') && (int)(pfd_catalog()[substr($k, 6)]['ref'] ?? 0) !== $lv) $err[] = "$k $lv";
ok('knack levels in pf_pieces.txt = the level table' . (LEVEL_UNLOCKS ? '' : ' (table still empty: not checked)'), !$err, implode(', ', $err));

// ---- the box
rw_hook('boot', null);
ok('the starter box is packed before the first visit', (int)q_val('SELECT COUNT(*) FROM pf_deck_pieces WHERE user_id = ? AND starter = 1', [$uid]) === 10);
$d = pfd_deck($uid);
ok('a new gnome: 10 pieces and the 2 belt tools fill the 12, nothing to say', $d['counts']['kit'] === 10 && $d['counts']['belt'] === 2 && $d['counts']['max'] === 12 && !$d['err'] && !$d['notes'], json_encode([$d['counts'], $d['err'], $d['notes']]));
ok('a grant of a piece that is not given is refused', !pfd_grant($uid, 'swing', 'x') && !pfd_grant($uid, 'nonsense', 'x'));
$loc = q_one("SELECT * FROM locations WHERE slug = 'v-na-1-1'");
$row = rw_hook('mend_step', [], $uid, $loc, 'home');
$row = array_values(array_filter($row, fn($r) => $r[0] === 'piece'));
ok('Poppyburrow brought home gives its piece, once', $row === [['piece', 'stat-sidestep', 'New puzzle piece: Poppyburrow Step']] && !array_filter(rwh_mend_step__pfdeck([], $uid, $loc, 'home')), json_encode($row));
ok('other steps give none', !rwh_mend_step__pfdeck([], $uid, $loc, 'build'));
$p = $find('stat-sidestep');
ok('there is room: it goes in by itself, a belt tool makes way', $p && $p['on'] && pfd_deck($uid)['counts']['n'] === 12 && pfd_deck($uid)['counts']['belt'] === 1);
$more = array_slice(array_keys(array_filter(pfd_place_pieces(), fn($q) => $q['place'] !== 'v-na-1-1')), 0, 2);
pfd_grant($uid, $more[0], 'test'); pfd_grant($uid, $more[1], 'test');   // the 12th and one too many
ok('the piece after the 12th waits on the shelf, marked New', $find($more[0])['on'] && !($p = $find($more[1]))['on'] && $p['new']);
ok('taking a piece out and putting it in works, and the mark goes', pfd_swap($uid, 'snack', $more[1]) === null && ($p = $find($more[1]))['on'] && !$p['new']);
ok('a full deck takes no more', str_contains((string)pfd_toggle($uid, 'snack', true), 'Your deck holds 12'));
pfd_toggle($uid, 'soothe', false);
pfd_grant($uid, 'r:NA', 'test');
ok('with room a new piece goes in by itself', ($p = $find('r:NA'))['on'] && $p['rank'] === 1);

// ---- trophies
$fox = fn(string $s) => q_one('SELECT * FROM creatures WHERE slug = ?', [$s]);
ok('the note before the fight', (pfd_trophy_note($uid, $fox('garden-snail'))['line'] ?? '') === 'Swarm 0 of 1');
$r = rw_hook('fight_won', [], $uid, $fox('garden-snail'), true);
ok('the first calmed Swarm creature gives its trophy', ($r['pieces'][0][1] ?? '') === 'y:critter:1' && ($r['trophy']['line'] ?? '') === 'Swarm 1 of 3', json_encode($r));
ok('the same creature again counts no more', pfd_trophy_note($uid, $fox('garden-snail')) === null && !rwh_fight_won__pfdeck([], $uid, $fox('garden-snail'), true)['pieces']);
ok('seen off is not calmed', !rwh_fight_won__pfdeck([], $uid, $fox('ant-scouts'), false)['pieces'] && pfd_calmed($uid, 'critter') === 1);
foreach (['ant-scouts', 'aphid-swarm'] as $s) $r = rwh_fight_won__pfdeck([], $uid, $fox($s), true);
ok('three different ones give the second', ($r['pieces'][0][1] ?? '') === 'y:critter:3');
$r = rwh_fight_won__pfdeck([], $uid, $fox(R5_BOSS['NA']), false);
ok('a guardian gives its own move, seen off or calmed', ($r['pieces'][0][1] ?? '') === 'y:boss:NA' && $find('y:boss:NA')['rank'] === 3);

// ---- caps and repair (pure)
$g = array_fill_keys(array_keys(pfd_place_pieces()), true);
$src = ['level' => 100, 'starter' => array_merge(PFD_CORE, PFD_STARTER_FIXED), 'grants' => $g, 'mended' => array_fill_keys(R5, 100), 'state' => array_fill_keys(['dodge', 'jab', 'pierce', 'swing#2'], false) + array_fill_keys(array_slice(array_keys($g), 0, 4), true)];
$b = pfd_build($src);
ok('four Masterwork pieces: one plays as Masterwork, three as Rare, none leaves', $b['counts']['mw'] === 1 && $b['counts']['rare'] === 3 && $b['counts']['n'] === count($b['deck']) && !$b['err'], json_encode([$b['counts'], $b['err']]));
[, $back] = pfd_repair(['level' => 1, 'starter' => array_merge(PFD_CORE, PFD_STARTER_FIXED), 'state' => array_fill_keys(['swing', 'swing#2', 'jab', 'pierce'], false)]);
ok('a deck without Hurt gets some back', isset($back['swing']) && count($back) === 2, json_encode($back));
ok('harvest marks 25, 75, 200', array_map('pfd_harvest_rank', [1, 24, 25, 75, 199, 200]) === [1, 1, 2, 3, 3, 4]);

// ---- level gates (once the level table is filled)
if (LEVEL_UNLOCKS) {
    $at = fn(int $l) => [pfd_deck_max($l), pfd_belt_slots(['level' => $l]), pfd_slots($l)['larder'], pfd_slots($l)['keeps']];
    ok('deck, belt, Larder and Keepsakes at levels 1, 8, 15, 29, 49, 100', [$at(1), $at(8), $at(15), $at(29), $at(49), $at(100)] === [[12, 2, 3, 1], [12, 3, 3, 1], [12, 3, 4, 1], [14, 4, 5, 1], [16, 5, 5, 3], [16, 5, 6, 5]], json_encode([$at(1), $at(8), $at(15), $at(29), $at(49), $at(100)]));
    $rk = function (int $l, string $k): int { foreach (pfd_build(['level' => $l])['pieces'] as $p) if ($p['key'] === $k) return $p['rank']; return 0; };
    ok('Hum comes at 4; Brace is rank II at 18, Swing at 98', [$rk(3, 'hum'), $rk(4, 'hum'), $rk(17, 'brace'), $rk(18, 'brace'), $rk(97, 'swing'), $rk(98, 'swing')] === [0, 1, 1, 2, 1, 2]);
}

// ---- a fight can be dealt, and the hand says where its pieces come from
$tiles = pfd_start_fight(rw_app_user($uid), ['level' => 1] + array_fill_keys(['grit', 'nimble', 'hardiness', 'charm', 'lore', 'luck', 'sense'], 0), [], true);
$s = pfb_new(['hp' => 40, 'max_hp' => 40, 'stats' => ['level' => 1], 'deck' => $tiles, 'luck' => 0], pfd_foe_row($fox('garden-snail'), 'NA'), 7, ['blank' => true, 'v1' => true]);
$v = rwh_pf_view__pfdeck(pfb_view($s), $s);
$h = $v['hand'][0]['src'];
ok('a fight is dealt; each hand piece knows its source', count($tiles) >= 8 && count($v['hand']) === 5 && $h['where'] !== '' && is_file(APP_ROOT . '/assets/img/' . $h['icon']), json_encode($h));
rw_app_end();
