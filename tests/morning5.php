<?php
// The Morning card (includes/morning.php): what a sleep writes down, the one goal, the round, the week's ask and sighting, the weather pick, the festivals.   gvtest <checkout> morning5.php
require __DIR__ . '/rw_app.php';
$uid = rw_app();
require_once APP_ROOT . '/includes/adventure.php';
require_once APP_ROOT . '/includes/morning.php';
require_once APP_ROOT . '/includes/town.php';
$set = function (array $kv) use ($uid): array { foreach ($kv as $k => $v) q("UPDATE users SET $k = ? WHERE id = ?", [$v, $uid]); return rw_app_user($uid); };
$_SESSION = [];
$set(['onboarded' => 1]);

echo "== the first morning\n";
$goal = morning_goal(rw_app_user($uid));
ok('the first goal is Poppyburrow', str_starts_with($goal['title'], 'Poppyburrow: '), $goal['title']);
$card = morning_card($uid);
ok('one gold button on the card', substr_count($card, 'btn gold') === 1);
ok('no inline style, no em dash', !str_contains($card, 'style=') && !str_contains($card, '—'));

echo "== grew, mended, new, next\n";
$seed = (int)q_val("SELECT seed_item_id FROM plants WHERE slug = 'radish'");
give_item($uid, $seed, 3);
$beds = array_values(array_filter(g5_state($uid)['tiles'], fn($t) => $t['state'] === 'ready'));
g5_tend($uid, 'plant', array_map(fn($t) => $t['x'] . '-' . $t['y'], array_slice($beds, 0, 3)), $seed);
g5_tend($uid, 'water', []);
mend_debug_set($uid, 'NA', 2);
$set(['level' => 3, 'xp' => xp_for_level(3)]);
game_sleep($uid);
$day = (int)rw_app_user($uid)['game_day'];
$n = morning_note($uid, $day);
ok('the night knows the mended place', count($n['mended'] ?? []) === 1 && str_starts_with($n['mended'][0], 'Poppyburrow: '), json_encode($n['mended'] ?? null));
ok('and the new level', ($n['from'] ?? 0) === 1 && ($n['to'] ?? 0) === 3);
for ($i = 0; $i < 4 && !morning_garden($uid)['ripe']; $i++) game_sleep($uid);
ok('the radishes are ripe', (morning_garden($uid)['ripe']['radish'] ?? 0) === 3, json_encode(morning_garden($uid)));
$day = (int)rw_app_user($uid)['game_day'];
morning_note_add($uid, $day, ['mended' => $n['mended'], 'from' => 1, 'to' => 3]);
$card = morning_card($uid);
ok('the card shows grew, mended, new and next', str_contains($card, 'chip grew') && str_contains($card, 'chip mended') && str_contains($card, 'chip new') && str_contains($card, 'mc-goal'));
ok('the round is the one gold button', substr_count($card, 'btn gold') === 1 && preg_match('/btn gold">Morning round</', $card) === 1);
morning_round_post($uid, '0');
$card = morning_card($uid);
ok('after the round the card says what came in', str_contains($card, 'mc-did') && str_contains($card, 'Radish'));
ok('and only once', !str_contains(morning_card($uid), 'mc-did'));
game_sleep($uid);
ok('nothing mended, nothing said', morning_note($uid, $day + 1)['mended'] === []);

echo "== the goal at every step of the first region\n";
$bad = [];
for ($s = 0; $s <= 26; $s++) {
    mend_debug_set($uid, 'NA', $s);
    $g = morning_goal(rw_app_user($uid));
    if ($g['title'] === '' || !$g['btns'] || str_contains($g['line'], '..') || count($g['btns']) > 2) $bad[] = $s . ' ' . json_encode($g);
}
ok('always a title and one or two buttons', !$bad, implode(' | ', array_slice($bad, 0, 2)));
mend_debug_set($uid, 'NA', 26, true);
ok('with the lamp lit the next region asks', morning_region($uid) === 'NWE');

echo "== the week\n";
$asks = $seen = $fests = 0; $wrong = [];
for ($i = 0; $i < 7; $i++) {
    game_sleep($uid);
    $u = rw_app_user($uid); $wd = morning_weekday();
    if ($a = morning_ask($u)) {
        $asks++;
        if ($wd !== 3) $wrong[] = "ask on $wd";
        give_item($uid, (int)$a['item']['id'], 2);
        $was = (int)q_val('SELECT COALESCE(MAX(points), 0) FROM npc_friends WHERE user_id = ? AND npc_id = ?', [$uid, $a['npc']['id']]);
        $r = morning_ask_post($u);
        ok('the crop goes with Wren, the hearts come', $r[0] && (int)q_val('SELECT points FROM npc_friends WHERE user_id = ? AND npc_id = ?', [$uid, $a['npc']['id']]) === $was + MORNING_ASK_HEARTS);
        ok('once a day', !morning_ask_post(rw_app_user($uid))[0]);
    }
    if ($s = morning_sighting($u)) {
        $seen++;
        if ($wd !== 5) $wrong[] = "sighting on $wd";
        $c = q_one('SELECT * FROM creatures WHERE slug = ?', [$s['slug']]);
        $x = (int)$u['xp']; rwh_fight_won__morning([], $uid, $c, true); $y = (int)rw_app_user($uid)['xp']; rwh_fight_won__morning([], $uid, $c, true);
        ok('the seen creature pays its XP again, once', $y > $x && (int)rw_app_user($uid)['xp'] === $y, "$x $y");
    }
    foreach (TOWN_FESTIVALS as $town => $f) if (town_festival($town)) { $fests++; if ($wd !== 7) $wrong[] = "festival on $wd"; }
}
ok('one ask, one sighting, one festival in seven sleeps', $asks === 1 && $seen === 1 && $fests === 1 && !$wrong, "$asks $seen $fests " . implode(', ', $wrong));
$open = array_merge(['Mossbottom'], array_values(TOWN_FESTIVAL_R5));
ok('only festivals of towns that are there', !array_filter(upcoming_festivals(6), fn($f) => !in_array($f[0], $open, true)));

echo "== names for several\n";
$many = ['Radish' => 'Radishes', 'Cherry' => 'Cherries', 'Tomato' => 'Tomatoes', 'Pea' => 'Peas', 'Kale' => 'Kale', 'Oats' => 'Oats', 'Wild Rice' => 'Wild Rice', 'Beetroot' => 'Beetroots', 'Cut Ixora' => 'Cut Ixora'];
ok('one Radish, three Radishes, three Kale', !array_filter($many, fn($m, $n) => g5_many($n, 3) !== $m || g5_many($n, 1) !== $n, ARRAY_FILTER_USE_BOTH));

echo "== nothing left to mend: a wish a day and a guardian\n";
foreach (R5 as $code) mend_debug_set($uid, $code, 26, true);
ok('every place is mended', morning_region($uid) === '', morning_region($uid));
foreach (['radish', 'pea'] as $crop) give_item($uid, (int)q_val('SELECT produce_item_id FROM plants WHERE slug = ?', [$crop]), 20);
q('UPDATE users SET game_day = game_day + 1 WHERE id = ?', [$uid]);
$got = [];
for ($i = 1; $i <= MORNING_WISH_EVERY; $i++) {
    $u = rw_app_user($uid);
    $a = morning_ask($u); $g = morning_goal_after($u);
    if (!$a || empty($g['wish']) || $a['have'] < 1) { $got[] = 'no wish on day ' . $u['game_day']; break; }
    $r = morning_ask_post($u);
    if (!$r[0] || morning_ask(rw_app_user($uid)) || morning_wishes($uid) !== $i || str_contains($r[1], 'came back') !== ($i === MORNING_WISH_EVERY)) $got[] = $i . ': ' . $r[1];
    q('UPDATE users SET game_day = game_day + 1 WHERE id = ?', [$uid]);
}
ok('a wish every day, a thank-you at the seventh', !$got, implode(' | ', $got));
ok('the thank-you is in the satchel', (int)q_val('SELECT COALESCE(SUM(qty), 0) FROM user_items WHERE user_id = ? AND item_id = ?', [$uid, item_id_by_slug(MORNING_WISH_GIFTS[0])]) === 1);
ok('every thank-you exists', !array_filter(MORNING_WISH_GIFTS, fn($s) => !item_id_by_slug($s) || !isset((DECOR + CURIO_DECOR)[$s])));
$lairs = [];
foreach (R5_BOSS as $boss) {
    $at = (int)q_val('SELECT id FROM locations WHERE slug = ?', [substr($boss, 5)]);
    q('UPDATE users SET location_id = ? WHERE id = ?', [$at, $uid]);
    for ($i = 0; $i < 5; $i++) { $r = morning_rematch(rw_app_user($uid)); if ($r && (int)$r['loc']['id'] === $at) $lairs[$boss] = $r['btn'][0]; q('UPDATE users SET game_day = game_day + 1 WHERE id = ?', [$uid]); }
}
ok('each guardian gets its day', count($lairs) === count(R5_BOSS), json_encode($lairs));
ok('flowers stand by the lamps', g5_ready((int)active_plot_id($uid), $uid) !== null && (int)q_val("SELECT COUNT(*) FROM garden_objects WHERE plot_id = ? AND item_id = ? AND x >= 0", [active_plot_id($uid), item_id_by_slug('rose-arch')]) >= 1);

echo "== the weather pick\n";
ok('not before the last lamp', !lamp_power($uid, 'SA') ? !morning_pick_post(rw_app_user($uid), 'rain')[0] : true);
rw_app_end();
