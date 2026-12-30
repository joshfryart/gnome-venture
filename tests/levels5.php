<?php
// The rework's levels (includes/levels.php): the curve to 100, the unlock table and its gates, callings and stat cap by table, energy, the level-up news,
// what a won fight pays (win_fight), the outgrown cut and the path bands.   gvtest <checkout> levels5.php
require __DIR__ . '/rw_app.php';
$uid = rw_app();
require_once APP_ROOT . '/includes/adventure.php';
$set = function (array $kv) use ($uid): array { foreach ($kv as $k => $v) q("UPDATE users SET $k = ? WHERE id = ?", [$v, $uid]); return rw_app_user($uid); };

echo "== the curve\n";
foreach ([1 => 0, 2 => 78, 10 => 2430, 20 => 13110, 40 => 83070, 60 => 257830, 80 => 585390, 100 => 1113750] as $lv => $xp) ok("level $lv = $xp XP", xp_for_level($lv) === $xp, (string)xp_for_level($lv));
$sum = 0; $same = true;
for ($l = 1; $l < 100; $l++) { $sum += xp_step($l); $same = $same && xp_for_level($l + 1) === $sum; }
ok('every level = the sum of the steps', $same);
ok('the top level is 100', gnome_max_level() === 100 && gnome_xp_cap() === 1113750);
$u = $set(['level' => 98, 'xp' => xp_for_level(98), 'stat_points' => 0, 'energy' => 3]);
$_SESSION = [];
ok('a huge award stops at 100', add_xp($uid, 99999999, 'test') === 100);
$u = rw_app_user($uid);
ok('XP stops at what 100 needs, 2 points for 2 levels', (int)$u['xp'] === 1113750 && (int)$u['stat_points'] === 2, $u['xp'] . ' / ' . $u['stat_points']);
ok('a level-up fills the energy', (int)$u['energy'] === max_energy($u), $u['energy'] . '/' . max_energy($u));
ok('the card knows both levels', ($_SESSION['lvlup']['from'] ?? 0) === 98 && $_SESSION['lvlup']['lvl'] === 100);
$news = levelup_news_html($_SESSION['lvlup'], $u);
ok('the card lists both levels, nothing after 100', str_contains($news, 'hedge') && str_contains($news, 'Lamplighter') && !str_contains($news, 'Next') && !str_contains($news, '101'), $news);
ok('title of level 100', $u['title'] === 'Lamplighter', (string)$u['title']);
ok('more XP changes nothing', add_xp($uid, 500, 'test') === null && (int)rw_app_user($uid)['xp'] === 1113750);
$_SESSION = [];
$set(['level' => 7, 'xp' => xp_for_level(7), 'title' => 'Snail Friend']);
add_xp($uid, xp_step(7), 'a'); add_xp($uid, xp_step(8), 'b');
ok('two level-ups before the next page are one card', $_SESSION['lvlup']['from'] === 7 && $_SESSION['lvlup']['lvl'] === 9);
add_xp($uid, xp_for_level(19) - xp_for_level(9), 'c');
ok('a title from elsewhere stays on', rw_app_user($uid)['title'] === 'Snail Friend');
$_SESSION = [];

echo "== energy\n";
foreach ([1 => 31, 20 => 50, 100 => 130] as $lv => $e) ok("level $lv: $e energy", max_energy(['level' => $lv]) === $e, (string)max_energy(['level' => $lv]));

echo "== the table\n";
$miss = $bad = [];
for ($l = 2; $l <= 100; $l++) {
    if (empty(LEVEL_UNLOCKS[$l])) $miss[] = $l;
    foreach (LEVEL_UNLOCKS[$l] ?? [] as $r) if (count($r) !== 2 || !preg_match('/^[a-z0-9_]+(:[A-Za-z0-9]+)*$/', $r[0]) || strlen($r[1]) < 8 || mb_strlen($r[1]) > 70 || str_contains($r[1], '—') || level_row_icon($r[0]) === '✨') $bad[] = $l . ' ' . $r[0];
}
ok('a row with a key for every level 2-100', !$miss, implode(',', $miss));
ok('every row reads well and has a picture', !$bad, implode(', ', $bad));
ok('no level outside 2-100', !array_filter(array_keys(LEVEL_UNLOCKS), fn($l) => $l < 2 || $l > 100));
$u = fn(int $lv): array => ['level' => $lv];
ok('level_has', !level_has($u(16), 'pal_jobs') && level_has($u(17), 'pal_jobs') && level_has($u(1), 'no-such-key'));
ok('level_count', array_map(fn($l) => level_count($u($l), 'belt'), [7, 8, 25, 45]) === [0, 1, 2, 3] && array_map(fn($l) => level_count($u($l), 'keepsake'), [34, 35, 44, 54, 84]) === [0, 1, 2, 3, 4]);
ok('level_lock_line', level_lock_line('belt', 2) === 'Opens at level 25.' && level_lock_line('nope') === '');
ok('coming up at 7: what counts, no walking advice', array_column(level_coming($u(10), 2), 0) === [12, 13]);
$dir = APP_ROOT; $unknown = [];
foreach (array_merge(glob("$dir/includes/*.php"), glob("$dir/*.php")) as $f) {
    if (preg_match_all('/level_(?:has|count|of|lock_line)\((?:\$[\w\[\]\']+, )?\'([\w:]+)\'(?=[,)])/', (string)file_get_contents($f), $m)) foreach ($m[1] as $k) if (!level_of($k)) $unknown[] = basename($f) . ': ' . $k;
}
ok('every key asked for in the code is in the table', !$unknown, implode(', ', $unknown));

echo "== callings and the stat cap\n";
ok('the calling settings follow the table', [setting('calling_level'), setting('calling_tier2_level'), setting('calling_tier3_level')] === ['5', '37', '53']);
$c = fn(string $calling, int $lv, int $qt = 2): array => ['calling' => $calling, 'level' => $lv, 'calling_qt' => $qt];
ok('tiers at 5 / 37 / 53, with their chapters', array_map(fn($l) => calling_tier($c('thornblade', $l)), [4, 5, 36, 37, 52, 53]) === [0, 1, 1, 2, 2, 3] && calling_tier($c('thornblade', 60, 0)) === 1);
ok('late perks', array_map(fn($l) => calling_perk($c('wayfinder', $l), 'gather_free_pct'), [42, 43, 53]) === [0, 25, 25] && array_map(fn($l) => calling_perk($c('thornblade', $l), 'full_heal'), [62, 63]) === [0, 1]
    && array_map(fn($l) => calling_perk($c('brewroot', $l), 'two_buffs'), [82, 83]) === [0, 1]);
$bad = [];
foreach (CALLINGS as $k => $_) foreach (['calling2_perk2', 'calling3_perk2', 'calling3_perk3'] as $gate) {
    $lv = level_of($gate)[0]; $new = [];
    foreach (CALLING_TIERS[$k][3] as $perk => $_v) if (calling_perk($c($k, $lv), $perk) !== calling_perk($c($k, $lv - 1), $perk)) $new[] = $perk;
    if (!$new || level_row_text([$gate, 'x'], $c($k, $lv)) === 'x') $bad[] = "$k $gate";
}
foreach (CALLINGS as $k => $_) foreach ([37 => 1, 53 => 2] as $lv => $t) if (array_map(fn($p) => calling_perk($c($k, $lv), $p), array_keys(CALLING_TIERS[$k][3])) === array_map(fn($p) => calling_perk($c($k, $lv - 1), $p), array_keys(CALLING_TIERS[$k][3]))) $bad[] = "$k tier " . ($t + 1);
ok('every calling gets something at 37, 43, 53, 63 and 83, with words', !$bad, implode(', ', $bad));
$us = $set(['level' => 4, 'calling' => null, 'title' => null]);
ok('no calling at 4', choose_calling($us, 'thornblade')[0] === false);
$us = $set(['level' => 67, 'stat_grit' => 30, 'stat_points' => 9]);
ok('stat cap 30 at 67', stat_cap($us) === 30 && spend_stat_point($us, 'grit')[0] === false);
$us = $set(['level' => 68]);
ok('35 at 68, 40 at 88', stat_cap($us) === 35 && spend_stat_point($us, 'grit')[0] === true && stat_cap(['level' => 88]) === 40);

echo "== a won fight\n";
ok('a fair fight pays 6% of a level early (calmed 10%), small fry nothing extra', fight_xp_floor(4, 4, false) === (int)round(.0584 * xp_step(4)) && fight_xp_floor(4, 4, true) === (int)round(.0972 * xp_step(4)) && fight_xp_floor(95, 100, false) === share_xp(.02, 100) && fight_xp_floor(3, 9, true) === 0);
ok('creature XP = (8L + 5) x size', creature_xp('small', 1) === 9 && creature_xp('medium', 50) === 405 && creature_xp('large', 100) === 1127 && creature_xp('boss', 20) === 495);
$cr = q_one("SELECT * FROM creatures WHERE size = 'medium' AND active = 1 ORDER BY id LIMIT 1");
$cr = ['level' => 18] + $cr;
$hub = (int)q_val("SELECT id FROM locations WHERE slug = 'v-na-1-2'");
$fight = function (bool $calm) use ($uid, $cr, $hub, $set): array {
    $us = $set(['level' => 20, 'xp' => xp_for_level(20), 'calling' => null, 'coins' => 0]);
    $id = db_insert('expeditions', ['user_id' => $uid, 'from_id' => $hub, 'to_id' => $hub, 'route_id' => 0, 'steps_total' => 3, 'step' => 1, 'level' => 18, 'hp' => 20, 'max_hp' => 80, 'log' => '[]', 'started_at' => now(), 'arrive_at' => now(), 'encounter' => '{}']);
    $exp = q_one('SELECT * FROM expeditions WHERE id = ?', [$id]);
    win_fight($us, $exp, $cr, $calm, $calm);
    save_exp($exp);
    q("UPDATE expeditions SET status = 'done' WHERE id = ?", [$id]);
    return [$exp, rw_app_user($uid)];
};
$GLOBALS['won5'] = [];
if (!function_exists('rwh_fight_won__solo')) { function rwh_fight_won__solo(array $v, int $u, array $c, bool $calmed): array { $GLOBALS['won5'][] = [$u, $c['slug'], $calmed]; return $v + ['seen' => 1]; } }
[$exp, $after] = $fight(false);
$r = fight_result_take((int)$exp['id']);
ok('XP by the formula, not scaled by the gnome', (int)$after['xp'] - xp_for_level(20) === 149 && $r['xp'] === 149, (int)$after['xp'] - xp_for_level(20) . ' / ' . $r['xp']);
ok('Petals 10 + 3L, give or take a sixth', $r['petals'] >= 53 && $r['petals'] <= 75 && (int)$after['coins'] >= $r['petals'], (string)$r['petals']);
ok('a quarter of the health comes back', (int)$exp['hp'] === 40 && $r['heal'] === 20, (string)$exp['hp']);
ok('fight_won fires once, its answer is kept', count($GLOBALS['won5']) === 1 && $GLOBALS['won5'][0][2] === false && ($r['more']['seen'] ?? 0) === 1, json_encode($GLOBALS['won5']));
ok('the result is taken once', $r['end'] === 'off' && is_array($r['drops']) && fight_result_take((int)$exp['id']) === null);
[$exp, $after] = $fight(true);
$r = fight_result_take((int)$exp['id']);
ok('the first calm of a species: +25% XP and that twice, a gift, the hook says calmed', $r['xp'] === 372 && $r['first'] === true && $r['end'] === 'calmed' && count($GLOBALS['won5']) === 2 && $GLOBALS['won5'][1][2] === true, (string)$r['xp']);

echo "== outgrown cut and path bands\n";
$g = (int)setting('outlevel_grace');
ok('full pay up to the top of the region', outlevel_percent(['level' => 20], 1) === 100 && outlevel_percent(['level' => 40], 21) === 100 && outlevel_percent(['level' => 100], 81) === 100);
ok('less above it, by level', outlevel_percent(['level' => 21 + $g], 20) < 100 && outlevel_percent(['level' => 21 + $g], 21) === 100 && outlevel_percent(['level' => 90], 5) === (int)setting('outlevel_min_percent'));
$route = ['a_id' => $hub, 'b_id' => $hub, 'fixed' => 1, 'kind' => 'side', 'min_level' => 96, 'max_level' => 110];
ok('path levels stop at 102', route_danger(['level' => 5, 'id' => $uid], $route) === [96, 102, false]);
$near = ['fixed' => 0, 'kind' => 'road', 'min_level' => 1, 'max_level' => 4] + $route;
ok('a path near home keeps its band', route_danger(['level' => 60, 'id' => $uid, 'home_village_id' => $hub], $near) === [1, 4, false], json_encode(route_danger(['level' => 60, 'id' => $uid, 'home_village_id' => $hub], $near)));

echo "== the hat\n";
$us = $set(['level' => 18]);
ok('no trim before 19', level_trim($us) === '' && !str_contains(gnome_avatar_pals($us, 96), 'data-part="trim"'));
$us = $set(['level' => 100]);
ok('a crown at 100', level_trim($us) === 'crown' && str_contains(gnome_avatar_pals($us, 96), 'data-part="trim"'));
rw_app_end();
