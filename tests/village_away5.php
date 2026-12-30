<?php
// Village errands whose step is done in another village (meet the miller at Windburrow, hand the ash over, the sled to the next stop): the button must show where the gnome has to stand.
// Every errand is played from start to finish using only the buttons the pages show. Also: the name Wren offers can be used, and her "bad word" line is only for bad words.
//   gvtest <checkout> village_away5.php
declare(strict_types=1);
require __DIR__ . '/rw_app.php';
$uid = rw_app();
require_once APP_ROOT . '/includes/village_quests.php';
require_once APP_ROOT . '/includes/moderation.php';
village_quests_ensure_pages();
$U = fn() => q_one('SELECT * FROM users WHERE id = ?', [$uid]);
$go = function (int $loc) use ($uid) { q('UPDATE users SET location_id = ? WHERE id = ?', [$loc, $uid]); return q_one('SELECT * FROM locations WHERE id = ?', [$loc]); };
$shows = fn(string $html, string $id): bool => (bool)preg_match('/name="do" value="step"><input type="hidden" name="quest" value="' . preg_quote($id, '/') . '"/', $html);
$away = [];
foreach (village_quests() as $id => $q) {
    $home = (int)village_quest_loc($q)['id'];
    $places = array_merge([$home], array_map(fn($v) => (int)$v['id'], village_quest_stops($q)), [(int)q_val("SELECT id FROM locations WHERE slug = 'v-nwe-1-2'")]);
    db_insert('user_village_quests', ['user_id' => $uid, 'quest' => $id, 'step' => 0, 'prog' => 0, 'alt_prog' => 0, 'state' => '', 'data' => '', 'how' => '', 'step_at' => now(), 'started_at' => now()]);
    $stuck = '';
    for ($n = 0; $n < 20 && $stuck === ''; $n++) {
        $st = village_quest_state($U(), $q);
        if ($st['state'] === 'ready') break;
        $i = (int)$st['row']['step']; $s = $q['steps'][$i];
        foreach (village_quest_needs($s['spec']) as $need) if ($need[0] === 'item') { if ($iid = item_id_by_slug($need[1][0])) give_item($uid, $iid, $need[2]); }
            else give_item($uid, (int)q_val("SELECT id FROM items WHERE category = 'food' AND slug NOT LIKE 'bought-%' AND id IN (SELECT output_item_id FROM recipes WHERE category = 'cooking' AND tier IN ('meal', 'feast')) ORDER BY id LIMIT 1"), $need[2]);
        $go($home); $ev = village_quest_state($U(), $q)['eval'];
        if ($ev['auto']) { village_quest_advance($uid, $id, $i, 'main'); continue; }   // done elsewhere in the game (a harvest, a fight, an act)
        $did = false;
        foreach ($places as $p) {
            $loc = $go($p);
            if (!$shows(village_quest_card_html($U(), $loc), $id)) continue;
            if ($p !== $home) $away[$id . '#' . ($i + 1)] = (string)$loc['name'];
            [$did, $m] = village_quest_do($U(), $id);
            if ($did) break;
        }
        if (!$did) $stuck = 'step ' . ($i + 1) . ' (' . $s['kind'] . ' ' . $s['spec'] . ')';
    }
    $go($home);
    ok($q['title'] . ': every step has its button where it is done, and it finishes', $stuck === '' && village_quest_finish($U(), $id)[0], $stuck);
}
ok('three of them have a step in another village', array_keys($away) === ['ca-v41-stonethorpe#2', 'nwe-v23-hazelmere#3', 'nwe-v23-hazelmere#4', 'nwe-v41-froststead#4'], implode(', ', array_keys($away)));
// what the step says is where the button is
foreach (['nwe-v23-hazelmere#3' => 'Windburrow', 'ca-v41-stonethorpe#2' => 'Flintcove'] as $k => $name) { [$id, $n] = explode('#', $k); $q = village_quests()[$id];
    ok("$k names $name, and is done there", str_contains($q['steps'][$n - 1]['label'], $name) && ($away[$k] ?? '') === $name, json_encode($away)); }
ok('nothing is left on the cards of other villages', !array_filter(q("SELECT * FROM locations WHERE kind = 'village'")->fetchAll(), fn($l) => str_contains(village_quest_card_html($U(), $l), 'vquest--away')));

echo "== Wren's name page\n";
$src = (string)file_get_contents(APP_ROOT . '/includes/onboard.php');
preg_match('/preg_match\("(.+?)", \$name\)/', $src, $m);
$re = stripcslashes($m[1]);
$name = 'Framblefloot Hamperwinkle';
ok('the name she offers is allowed', preg_match($re, $name) === 1 && !blocked_word($name) && str_contains($src, 'maxlength="' . mb_strlen($name) . '"'), $re);
$bad = array_filter(['Muddy Knees', 'Bramble Puddlefoot', 'Moss', 'Cassandra', 'Dickens', 'Scunthorpe', 'Essex', 'Peacock', 'Hancock', 'Josh', 'Shitake'], 'blocked_word');
echo '     plain names that count as bad words: ' . (implode(', ', $bad) ?: 'none') . "\n";
ok('plain names are not bad words', !array_diff($bad, ['Shitake']), implode(', ', $bad));
ok('a bad word is one', blocked_word('Shit'));
rw_app_end();
