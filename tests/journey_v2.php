<?php
// Wren's Journey as the rework tells it (includes/journey_v2.php, journey_story.php, data/journey_chapters.txt), and the calling chapters
// and the village errands, on a fresh app save. Usage: php journey_v2.php
declare(strict_types=1);
require __DIR__ . '/rw_app.php';
$uid = rw_app();
rw_load_modules();
foreach (['garden_logic', 'journey', 'journey_v2', 'journey_view', 'calling_quests', 'village_quests', 'friends', 'stops'] as $f) require_once APP_ROOT . '/includes/' . $f . '.php';

$ids = array_column(journey_chapters(), 'id', 'slug');
$ch = function (string $slug) use ($ids): array { return journey_story_chapter((int)$ids[$slug]); };
$st = fn(string $slug): array => journey_v2_status(rw_app_user(), $ch($slug));
$ticks = fn(string $slug): string => implode('', array_map(fn($t) => $t[3] ? '1' : '0', $st($slug)['tasks']));
$go = function (string $name) use ($uid): void { q('UPDATE users SET location_id = (SELECT MIN(id) FROM locations WHERE name = ?) WHERE id = ?', [$name, $uid]); rw_app_user($uid); };
$visit = fn(string $code): bool => record_region_visit($uid, (int)q_val('SELECT id FROM regions WHERE code = ?', [$code]));
$act = function (string $slug, int $n) use ($ch, $st): array { return journey_v2_step_act(rw_app_user(), (int)$st($slug)['tasks'][$n][0]['id']); };
$meals = function (int $n) use ($uid): void {   // home-cooked dishes in the satchel
    give_item($uid, (int)q_val("SELECT i.id FROM items i JOIN recipes r ON r.output_item_id = i.id WHERE r.category = 'cooking' AND r.tier = 'meal' AND i.category = 'food' ORDER BY i.id LIMIT 1"), $n);
};

// ---- seeding
$file = APP_ROOT . '/includes/data/journey_chapters.txt';
$stamp = "SELECT value FROM settings WHERE name = 'journey_v2_seeded'";   // setting() remembers the start of the request
ok('journey_v2_seeded is stamped on a fresh save', q_val($stamp) === md5_file($file), (string)q_val($stamp));
ok('16 chapters are in play', count($ids) === 16, (string)count($ids));
ok('only the five regions have chapters', !array_filter(q('SELECT DISTINCT r.code FROM quest_chapters c JOIN regions r ON r.id = c.region_id WHERE c.active = 1')->fetchAll(PDO::FETCH_COLUMN), fn($c) => !in_array($c, R5, true)));
file_put_contents($file, "\nC|shut-1|EA|0|50|Shut|-|1|-|0|0|-|1|-|-|-|x|x|x|x|-\n", FILE_APPEND);
$out = (string)shell_exec(escapeshellarg(PHP_BINARY) . ' -r ' . escapeshellarg('$_SERVER["SCRIPT_NAME"]="/x.php"; session_save_path(sys_get_temp_dir()); session_start(); require $argv[1] . "/includes/bootstrap.php"; while (ob_get_level()) ob_end_clean(); require_once APP_ROOT . "/includes/journey.php"; echo "n", count(journey_chapters()), q_val("SELECT value FROM settings WHERE name = \'journey_v2_seeded\'") === md5_file($argv[1] . "/includes/data/journey_chapters.txt") ? "stamped" : "open";') . ' ' . escapeshellarg(APP_ROOT) . ' 2>&1');
ok('a chapter of a closed region is skipped and the stamp is still set', str_contains($out, 'n16stamped'), $out);

// ---- the data holds together
$bad = [];
$home = [];   // creature => region
foreach (catalog_lines('pf5_roster.txt') as $r) $home[$r[0]] = $r[1] ?? '';
foreach (array_keys($ids) as $slug) {
    $c = $ch($slug);
    $code = (string)q_val('SELECT code FROM regions WHERE id = ?', [$c['region_id']]);
    if ($c['reward_item_slug'] && !item_id_by_slug($c['reward_item_slug'])) $bad[] = "$slug: item";
    if (!q_val('SELECT 1 FROM npcs WHERE slug = ?', [$c['npc_slug']])) $bad[] = "$slug: giver";
    foreach (journey_tasks((int)$c['id']) as $t) {
        $sp = journey_v2_spec((string)$t['spec']);
        if (isset($sp['to']) && !journey_v2_place((int)$c['region_id'], (string)$sp['to'])) $bad[] = "$slug: no place $sp[to]";
        if (isset($sp['creature']) && ($home[$sp['creature']] ?? '') !== $code) $bad[] = "$slug: $sp[creature] does not live in $code";
        if ($t['kind'] === 'plant') foreach (explode('/', explode(':', (string)$t['spec'])[1]) as $p) if (!q_val('SELECT 1 FROM plants WHERE slug = ?', [$p])) $bad[] = "$slug: crop $p";
    }
    foreach ([(string)$c['intro'], (string)$c['outro']] as $text) foreach (journey_letter_pages($text) as $p) if (journey_letter_lines($p) > JOURNEY_PAGE_LINES) $bad[] = "$slug: a page is too long";
    $flat = fn(string $s): string => (string)preg_replace('/\[\/?i\]|\s+/', '', $s);
    if ($flat(implode('', journey_letter_pages((string)$c['outro']))) !== $flat((string)$c['outro'])) $bad[] = "$slug: a letter loses words";
}
ok('every item, giver, place, creature and crop of the chapters exists here; every letter page fits', !$bad, implode('; ', $bad));

// ---- mend steps
$na = (int)$ch('maplewold-1-first-lamp')['region_id'];
$ev = fn(string $spec): string => implode('/', journey_v2_mend_eval($uid, $na, journey_v2_spec($spec)));
ok('nothing mended yet', [$ev('built:2'), $ev('places:1'), $ev('pct:50'), $ev('great'), $ev('lamps:5')] === ['0/2', '0/1', '0/50', '0/1', '0/5'], $ev('built:2') . ' ' . $ev('places:1') . ' ' . $ev('pct:50') . ' ' . $ev('great') . ' ' . $ev('lamps:5'));

// ---- NA-1 from start to end
$one = 'maplewold-1-first-lamp';
ok('the first chapter is open from the start', (journey_current(rw_app_user())['slug'] ?? '') === $one && $ticks($one) === '1000', $ticks($one));
$html = function (array $get) use ($uid): string { $_GET = $get + ['ch' => 'Journey']; ob_start(); journey_view(rw_app_user($uid)); return (string)ob_get_clean(); };
ok('the page shows the open chapter first, one big button: how it began', str_contains($h = $html([]), 'First Lamp of the Maplewold') && str_contains($h, 'Read how it began') && substr_count($h, 'b5 go') === 1);
ok('the prologue opens in pages and is then read', substr_count($html(['l' => 'p']), '<section class="lp') >= 3 && str_contains($html([]), 'Read Wren’s letter'));
$html(['l' => 'in', 'j' => (int)$ids[$one]]);
ok('with the letters read the button is the next thing to do', str_contains($html([]), 'Find a place to mend'));
mend_debug_set($uid, 'NA', 1);
ok('a cleared place is no Build', $ev('built:2') === '0/2');
mend_debug_set($uid, 'NA', 6);   // the first village whole, the second up to Build
ok('6 steps: two Builds, one place whole, 23%', [$ev('built:2'), $ev('places:3'), $ev('pct:50')] === ['2/2', '1/3', '23/50'], $ev('built:2') . ' ' . $ev('places:3') . ' ' . $ev('pct:50'));
calling_event($uid, 'harvest', 'tomato', 6);
ok('a crop that is not on the list does not count', $ticks($one) === '1100', $ticks($one));
calling_event($uid, 'harvest', 'radish', 4); calling_event($uid, 'harvest', 'carrot', 2);
ok('six picked crops tick', $ticks($one) === '1110', $ticks($one));
$go('Poppyburrow');
ok('no hello from another village', !$act($one, 3)[0]);
$go('The Maplewold Market');
$market = q_one("SELECT * FROM locations WHERE name = 'The Maplewold Market'");
ok('at the market there is a hello button, on the Here page too', str_contains($html([]), 'Say hello to Clover') && str_contains(journey_here_html(rw_app_user(), $market), 'Say hello to Clover'));
ok('the chapter does not finish early', !journey_finish(rw_app_user(), (int)$ids[$one])[0]);
ok('hello', $act($one, 3)[0] && $ticks($one) === '1111', $ticks($one));
ok('then the button is Wren’s page', str_contains($html([]), 'Open Wren’s page'));
$before = rw_app_user();
unset($_SESSION['prizes']);
ok('NA-1 finishes', journey_finish($before, (int)$ids[$one])[0]);
$after = rw_app_user();
ok('it pays 150 Petals, 46 XP and 6 raspberry seeds, with no popup', (int)$after['coins'] - (int)$before['coins'] === 150 && ((int)$after['level'] > (int)$before['level'] || (int)$after['xp'] - (int)$before['xp'] === 46)
    && (int)q_val("SELECT qty FROM user_items s JOIN items i ON i.id = s.item_id WHERE s.user_id = ? AND i.slug = 'raspberry-seed'", [$uid]) >= 6 && !str_contains(json_encode($_SESSION), 'Chapter complete'), ((int)$after['coins'] - (int)$before['coins']) . ' ' . ((int)$after['xp'] - (int)$before['xp']));
ok('its page opens on Wren’s letter, with the gifts and the way on', str_contains($h = $html(['j' => (int)$ids[$one]]), 'I have pasted in the first page') && str_contains($h, '6 Raspberry Seeds') && str_contains($h, 'Next: Halfway Home'));
ok('it pays once', !journey_finish(rw_app_user(), (int)$ids[$one])[0]);

// ---- NA-2, NA-3: a dish, the peaceful way, the lamp
$two = 'maplewold-2-halfway-home'; $three = 'maplewold-3-lost-lantern';
mend_debug_set($uid, 'NA', 13);
$meals(3);
ok('a dish is taken to Clover, two more settle the raccoon', $act($two, 1)[0] && $act($two, 2)[0] && $ticks($two) === '111', $ticks($two));
ok('NA-2 finishes', journey_finish(rw_app_user(), (int)$ids[$two])[0]);
mend_debug_set($uid, 'NA', 19);
ok('70%: the third chapter waits for the lamp', $ticks($three) === '10', $ticks($three));
mend_debug_set($uid, 'NA', 19, true);
ok('the lamp is lit', $ticks($three) === '11' && $ev('great') === '1/1' && $ev('lamps:5') === '1/5');
ok('NA-3 finishes and its region piece is there', journey_finish(rw_app_user(), (int)$ids[$three])[0] && isset(pfd_grants($uid)['r:NA']));
ok('between regions the page points to the road', journey_current(rw_app_user()) === null && str_contains($html([]), 'The road to Mistmoor is open'));

// ---- a chat says hello too
$visit('NWE');
mend_debug_set($uid, 'NWE', 1);
calling_event($uid, 'talk', 'clover-puddlejump');
ok('a chat with somebody else is no hello', $ticks('mistmoor-1-first-lamp') === '1000', $ticks('mistmoor-1-first-lamp'));
calling_event($uid, 'talk', 'willow-rootstock');
ok('a chat with Willow is', $ticks('mistmoor-1-first-lamp') === '1001', $ticks('mistmoor-1-first-lamp'));

// ---- to the last chapter
ok('the last chapter is shut while lamps are dark', journey_row($uid, $ch('the-long-table')) === null);
foreach (['NWE', 'CA', 'CB', 'SA'] as $i => $code) {
    $visit($code);
    mend_debug_set($uid, $code, 19, true);
    foreach (array_slice(array_keys($ids), 3 + 3 * $i, 3) as $slug) {
        $c = $ch($slug);
        foreach ($st($slug)['tasks'] as $n => [$t, , , $done]) {
            if ($done) continue;
            if ($t['kind'] === 'plant') calling_event($uid, 'harvest', explode('/', explode(':', (string)$t['spec'])[1])[0], 6);
            elseif ($t['kind'] === 'defeat') calling_event($uid, 'defeat', (string)journey_v2_spec((string)$t['spec'])['creature']);
            elseif ($t['kind'] === 'deliver') { $go((string)journey_v2_spec((string)$t['spec'])['to']); $meals(1); $act($slug, $n); }
        }
        [$okF] = journey_finish(rw_app_user(), (int)$ids[$slug]);
        ok("$slug finishes", $okF, $ticks($slug));
    }
}
$last = 'the-long-table';
ok('five lamps: the long table is laid', (journey_current(rw_app_user())['slug'] ?? '') === $last && $ticks($last) === '10', $ticks($last));
foreach (q("SELECT i.id, s.qty FROM user_items s JOIN items i ON i.id = s.item_id JOIN recipes r ON r.output_item_id = i.id WHERE s.user_id = ?", [$uid])->fetchAll() as $r) give_item($uid, (int)$r['id'], -(int)$r['qty']);
ok('without dishes the button is the kitchen', !journey_hand_in(rw_app_user(), (int)$ids[$last])[0]);
$meals(5);
ok('five dishes go on the table and the story ends', journey_hand_in(rw_app_user(), (int)$ids[$last])[0] && journey_finish(rw_app_user(), (int)$ids[$last])[0]);
ok('all 16 done, five region pieces, and the page says so', journey_current(rw_app_user()) === null && !array_filter(R5, fn($c) => !isset(pfd_grants($uid)['r:' . $c])) && str_contains($html([]), 'Read the last page'));
ok('every letter is on the shelf: 1 + 16 + 16', substr_count($html(['l' => 'all']), 'class="let') === 33);

// ---- calling chapters: only the five regions
$text = implode(' ', array_map(fn($r) => implode(' ', $r), q("SELECT title, intro, outro FROM calling_chapters UNION ALL SELECT kind, spec, label FROM calling_tasks UNION ALL SELECT name, slug, bio FROM npcs WHERE slug IN ('" . implode("','", array_column(CALLING_MENTORS, 1)) . "')")->fetchAll(PDO::FETCH_NUM)));
ok('no closed region in the calling chapters or the mentors', !preg_match('/Birchbramble|Blossomreach|Monsoon|Spicepeak|Dunewhisper|Olivewhistle|Canopy|Thornacre|Coralscatter|no-till|mulch/i', $text, $m), $m[0] ?? '');
$bad = [];
foreach (q('SELECT * FROM calling_tasks')->fetchAll() as $t) {
    if ($t['kind'] === 'regions') { foreach (array_filter(explode(',', (string)$t['spec'])) as $c) if (!in_array($c, R5, true)) $bad[] = $t['label']; if ((int)$t['qty'] > 5) $bad[] = $t['label']; }
    if ($t['kind'] === 'friends' && str_contains((string)$t['spec'], '@') && !q_val('SELECT 1 FROM regions WHERE gnomish_name = ?', [explode('@', (string)$t['spec'])[1]])) $bad[] = $t['label'];
    if ($t['kind'] === 'roads' && (int)q_val('SELECT COUNT(*) FROM roads WHERE name LIKE ?', ['%' . $t['spec'] . '%']) < (int)$t['qty']) $bad[] = $t['label'];
    if (in_array($t['kind'], ['guides', 'grade', 'beds', 'serve'], true)) $bad[] = $t['label'];
    if ($t['kind'] === 'clears' && (int)q_val('SELECT COUNT(*) FROM landmarks WHERE kind = ?', [$t['spec']]) < (int)$t['qty']) $bad[] = $t['label'];
    if ($t['kind'] === 'townact') foreach (calling_spec((string)$t['spec']) as [$k, $op, $v]) if ($k === 'slug' && !q_val('SELECT 1 FROM town_actions a JOIN town_spots s ON s.id = a.spot_id WHERE a.active = 1 AND s.active = 1 AND a.slug LIKE ?', [$op === '$=' ? '%' . $v[0] : $v[0]])) $bad[] = $t['label'];
}
ok('every calling task can be done in this world', !$bad, implode('; ', $bad));
q('UPDATE plot_tiles SET tilled = 1, fertility = 61 WHERE user_id = ?', [$uid]);
$beds = (int)q_val('SELECT COUNT(*) FROM plot_tiles WHERE user_id = ?', [$uid]);
ok('hearts: beds with soil of 4 hearts', $beds >= 3 && calling_task_value(rw_app_user(), ['kind' => 'hearts', 'spec' => '4', 'qty' => 3]) === [3, 3] && calling_task_value(rw_app_user(), ['kind' => 'hearts', 'spec' => '5', 'qty' => 3]) === [0, 3], (string)$beds);

// ---- village errands
$vq = village_quests();
ok('every errand has its village', $vq && !array_filter($vq, fn($q) => !village_quest_loc($q)), implode(', ', array_keys(array_filter($vq, fn($q) => !village_quest_loc($q)))));
$q1 = $vq['na-v21-acornby'];
ok('a mended region offers its errands', village_quest_trigger_ok($uid, $q1));
$other = q_val("SELECT id FROM users WHERE id <> ? ORDER BY id LIMIT 1", [$uid]);
ok('a gnome who has mended nothing is told how', !$other || !village_quest_trigger_ok((int)$other, $q1));
$l1 = village_quest_loc($q1); $L = max(1, stop_level($l1));
ok('it pays by the place’s level', str_contains(village_quest_reward($q1, $l1), 'c=' . (int)round(mend_cost($L) / 4) . ',xp=' . share_xp(0.12, $L)), village_quest_reward($q1, $l1));
rw_app_end();
