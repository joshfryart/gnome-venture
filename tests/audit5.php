<?php
// The bugs the first audits found in fights, the clock, the first day and the one-player rules (rework/audit 07, 12, 13, 16, 19): each stays gone.   php tests/audit5.php
declare(strict_types=1);
require __DIR__ . '/rw_app.php';
$uid = rw_app();
foreach (['adventure', 'pfdeck', 'pfight_game', 'pfdeck_view', 'items', 'solo', 'friends', 'jobs', 'garden_logic', 'home_slim', 'gnome', 'trail_camps'] as $f) require_once APP_ROOT . "/includes/$f.php";
$set = function (array $v) use ($uid): array { foreach ($v as $k => $x) q("UPDATE users SET $k = ? WHERE id = ?", [$x, $uid]); return rw_app_user($uid); };
$me = rw_app_user($uid);

echo "== 07: creatures\n";
$roster = pfd_roster(); $off = $noart = $noclass = $noai = $rule = []; $bosses = 0;
$deck = pfd_start_fight($me, ['level' => 3] + array_fill_keys(['grit', 'nimble', 'hardiness', 'charm', 'lore', 'luck', 'sense'], 0), [], true);
foreach ($roster as $slug => $r) {
    $c = q_one('SELECT * FROM creatures WHERE slug = ?', [$slug]);
    if (!$c) { $off[] = "$slug: no row"; continue; }
    $row = pfd_foe_row($c, $r['region']);
    $s = pfb_new(['hp' => 40, 'max_hp' => 40, 'stats' => ['level' => 3], 'deck' => $deck, 'luck' => 0], $row, 7, ['blank' => true, 'v1' => true]);
    $real = []; foreach (['hand', 'draw', 'discard'] as $z) foreach ($s['foe'][$z] as $t) $real[$t['n']] = $t['v'];
    foreach (pfd_foe_pieces($row, $r['region']) as $p) if (isset($real[$p['n']]) && $real[$p['n']] !== pfv_foe_v($row, $p)) $off[] = "$slug {$p['n']}: card " . pfv_foe_v($row, $p) . ', fight ' . $real[$p['n']];
    if (creature_image($slug, true) === '') $noart[] = $slug;
    if (!isset(pfd_classes()['classes'][$r['class']]) && !isset(pfd_families()[$r['class']])) $noclass[] = $slug . ' ' . $r['class'];
    if ($r['ai'] === '') $noai[] = $slug;
    if ($c['size'] === 'boss') { $bosses++; if (!pfd_aoe($slug) || pfd_aoe($slug)[3] === 'Stomp' || (in_array($slug, R5_BOSS, true) && $r['phase2'] === '')) $rule[] = $slug; }
}
ok('1: the card shows the numbers of the fight, ' . count($roster) . ' creatures', !$off, count($off) . ' ' . implode('; ', array_slice($off, 0, 5)));
ok("3, 4: every boss ($bosses) has an area attack of its own (never Stomp), the five guardians a second phase", $bosses >= 5 && !$rule, implode(' ', $rule));
ok('3, 9: every creature has a family that exists, and a way to play', !$noclass && !$noai, implode(' ', $noclass) . ' ' . implode(' ', $noai));
ok('8: every creature has its picture', !$noart, count($noart) . ' ' . implode(' ', array_slice($noart, 0, 8)));
$boss = q_one("SELECT * FROM creatures WHERE size = 'boss' AND slug IN (" . implode(',', array_map(fn($x) => db()->quote($x), array_keys($roster))) . ') LIMIT 1');
ok('5: the card of a boss does not say it cannot be charmed', !str_contains(pfv_foe_card($boss, 'NA'), 'cannot be charmed'));
ok('5: nor does the Puzzle box', !str_contains((string)pfd_validate(['kit' => 99, 'hurt' => 0, 'rare' => 0, 'mw' => 0]), 'cannot be charmed'));
ok('7: the levels of the creatures are those of the roster from the first page on', !array_filter($roster, fn($r) => (int)q_val('SELECT level FROM creatures WHERE slug = ?', [$r['slug']]) !== $r['level']));

echo "== 19: the clock\n";
$npc = (int)q_val('SELECT id FROM npcs WHERE active = 1 AND traveller IS NULL ORDER BY id LIMIT 1');
friendship($uid, $npc); $t = gclock_my_date();
ok('2: a chat counts once a day', friend_claim($uid, $npc, 'last_talk', $t) && !friend_claim($uid, $npc, 'last_talk', $t) && friendship($uid, $npc)['last_talk'] === $t);
game_sleep($uid); rw_app_user($uid);
ok('2: ...and again the next', gclock_my_date() > $t && friend_claim($uid, $npc, 'last_talk', gclock_my_date()));
ok('3: a wait at a camp gives no energy', tc_wait_energy(120) === 0);
$set(['game_minute' => 1700]); $k = gclock_user_tick($uid); game_sleep($uid); rw_app_user($uid);
ok('4: a night up never turns the clock back', gclock_user_tick($uid) >= $k);
$set(['game_minute' => 1560, 'energy' => 0]);
ok('5, 7: 02:00 ends the night, with half the energy', gclock_night_end(rw_app_user($uid)) && (int)rw_app_user($uid)['energy'] >= intdiv(max_energy(rw_app_user($uid)), 2));
$bad = [];
foreach (['wonder', 'haven', 'lair'] as $kind) {
    $id = (int)q_val('SELECT location_id FROM landmarks WHERE kind = ? AND location_id IS NOT NULL LIMIT 1', [$kind]); if (!$id) continue;
    $keys = array_column(gclock_rest_options($set(['location_id' => $id])), 'key');
    if (array_intersect($keys, ['inn', 'bench', 'chores'])) $bad[] = $kind . ': ' . implode(' ', $keys);
}
ok('9: no inn, bench or chores where there is no village', !$bad, implode('; ', $bad));
$set(['away_from' => '2020-01-01 00:00:00']);
solo_gate();
ok('10: after a month away nothing stands in front of the game', rw_app_user($uid)['away_from'] === null && solo_target('back.php') !== null);

echo "== 13: the first day\n";
require_once APP_ROOT . '/includes/almanac_goals.php';
ok('H1: a new gnome has no milestone from help pages', (int)q_val('SELECT COUNT(*) FROM user_milestones WHERE user_id = ?', [$uid]) === 0);
ok('H2: First Week is closed in the app', solo_target('firstweek.php') !== null && solo_hide('first_week'));
ok('M9: no profile, votes, news, community, rules or log out', !array_filter(['gotm.php', 'profile.php', 'community.php', 'page.php', 'logout.php', 'market.php', 'race.php'], fn($p) => solo_target($p) === null));

echo "== 16: rules that go wrong with one player\n";
ok('Garden of the Month is closed: no prize for a lone gnome', solo_target('gotm.php') !== null && solo_hide('gotm'));
ok('no hold on a fresh gnome', (int)setting('fresh_hold_days') === 0 && fresh_hold(rw_app_user($uid)) === '');
$a = [job_period_key('daily'), pfight_offer_day()]; game_sleep($uid); rw_app_user($uid); $b = [job_period_key('daily'), pfight_offer_day()];
ok('jobs and piece offers follow the sleeps, not the phone', $a[0] !== $b[0] && $a[1] !== $b[1], json_encode([$a, $b]));
ok('the community garden and its gift are closed', solo_target('community.php') !== null && solo_hide('community_garden'));

echo "== edges: the top level, a full stack, an empty purse\n";
$cap = xp_for_level(gnome_max_level()); $set(['level' => 100, 'xp' => $cap - 1]);
$lv = add_xp($uid, 999999, 'test'); $u = rw_app_user($uid);
ok('level 100 takes more XP and stays at 100', $lv === null && (int)$u['level'] === 100 && (int)$u['xp'] === $cap && gnome_at_top($u));
$set(['level' => 99, 'xp' => $cap - 1]); $lv = add_xp($uid, 999999, 'test'); $u = rw_app_user($uid);
ok('level 99 goes to 100, no further', $lv === 100 && (int)$u['level'] === 100 && (int)$u['xp'] === $cap);
$it = (int)item_id_by_slug('carrot') ?: (int)q_val('SELECT MIN(id) FROM items'); $max = (int)q_val('SELECT max_stack FROM items WHERE id = ?', [$it]) ?: 999;
give_item($uid, $it, $max); give_item($uid, $it, 5);
ok("a full stack stays at $max", (int)q_val('SELECT SUM(qty) FROM user_items WHERE user_id = ? AND item_id = ?', [$uid, $it]) === $max);
$set(['energy' => 0, 'coins' => 0]);
ok('no energy: refused, not below zero', !spend_energy($uid, 1, 'dig') && (int)rw_app_user($uid)['energy'] === 0);
ok('no Petals: refused, not below zero', !gclock_rest($uid, 'inn')[0] && (int)rw_app_user($uid)['coins'] === 0);
rw_app_end();
