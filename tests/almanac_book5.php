<?php
// The Mending Book (rework section 10) on a fresh app save, then on a far one: goals, medals, region pages, old links, and every page inside its leaf.
// Run: php tests/almanac_book5.php      The page sizes need a browser (tests/almanac_book5.js); without one that part says so and fails.
declare(strict_types=1);
require __DIR__ . '/rw_app.php';
$uid = rw_app();
require_once APP_ROOT . '/includes/almanac.php';
require_once APP_ROOT . '/includes/almanac_book.php';
require_once APP_ROOT . '/includes/almanac_howto5.php';
require_once APP_ROOT . '/includes/glossary.php';
rw_fn('mend_on');
$has = fn(string $key): bool => (bool)q_val('SELECT 1 FROM user_encyclopedia ue JOIN encyclopedia_entries e ON e.id = ue.entry_id WHERE ue.user_id = ? AND e.unlock_key = ?', [$uid, $key]);
$got = fn(string $key): bool => (bool)q_val('SELECT 1 FROM user_milestones um JOIN almanac_milestones m ON m.id = um.milestone_id WHERE um.user_id = ? AND m.unlock_key = ?', [$uid, $key]);

echo "== goals\n";
$goals = almanac5_goals();
ok('15 goals', count($goals) === 15, (string)count($goals));
ok('only the five regions have goals', !array_diff(array_filter(array_column($goals, 'code')), R5));
ok('each region has a mending goal and a crop goal', count(array_filter($goals, fn($g) => $g['kind'] === 'mend')) === 5 && count(array_filter($goals, fn($g) => $g['kind'] === 'crops')) === 5);
check_milestones($uid);
$rows = q('SELECT unlock_key FROM almanac_milestones')->fetchAll(PDO::FETCH_COLUMN);
$steps = array_merge(...array_map(fn($g) => array_column($g['steps'], 0), array_values($goals)));
sort($rows); sort($steps);
ok('the milestones table holds those steps and nothing else', $rows === $steps, implode(',', array_diff($rows, $steps)));
ok('mending never pays Petals', !array_filter($goals, fn($g) => $g['kind'] === 'mend' && array_sum(array_column($g['steps'], 1)) > 0));
ok('a new gnome has earned none', (int)q_val('SELECT COUNT(*) FROM user_milestones WHERE user_id = ?', [$uid]) === 0);

echo "== help pages do not count\n";
$c = almanac_counts($uid);
ok('counts have no General, Callings or Treks', !array_intersect(['General', 'Callings', 'Treks'], array_keys($c)), implode(',', array_keys($c)));
$before = (int)rw_app_user($uid)['coins'];
foreach (q("SELECT unlock_key FROM encyclopedia_entries WHERE chapter = 'General'")->fetchAll(PDO::FETCH_COLUMN) as $k) unlock_entries($uid, (string)$k);
check_milestones($uid);
ok('no Petals for help pages', (int)rw_app_user($uid)['coins'] === $before);
ok('12 how-to pages', count(MBK_HOWTO) === 12);
$long = array_filter(array_map(fn($p) => count(preg_split('/\s+/', trim($p[3]))), MBK_HOWTO), fn($n) => $n > 90);
ok('none over 90 words', !$long, json_encode($long));
$text = json_encode([MBK_HOWTO, GLOSSARY], JSON_UNESCAPED_UNICODE);
ok('no word of other players, hired help, treks or soil grades', !preg_match('/other (players|gardeners)|\btrek|hired|no-till|\bNPK\b|soil grade|fourteen|—/iu', $text, $m), $m[0] ?? '');

echo "== region pages\n";
ok('the home region page is open', $has('region:na'));
ok('the next one is not', !$has('region:nwe'));
q("UPDATE users SET location_id = (SELECT id FROM locations WHERE slug = 'v-nwe-1-1') WHERE id = ?", [$uid]);
rw_app_user($uid); check_milestones($uid);
ok('it opens on arrival', $has('region:nwe'));

echo "== medals (B1) and mending goals\n";
foreach (q('SELECT p.id, p.slug FROM plant_regions pr JOIN plants p ON p.id = pr.plant_id WHERE pr.region_id = ?', [almanac5_region_id('NA')])->fetchAll() as $p) {
    q('INSERT OR REPLACE INTO user_plant_knowledge (user_id, plant_id, knowledge) VALUES (?,?,20)', [$uid, $p['id']]);
}
$before = (int)rw_app_user($uid)['coins'];
check_milestones($uid);
ok('bronze, silver and gold land for a full crop set', $got('crops:NA:bronze') && $got('crops:NA:silver') && $got('crops:NA:gold'));
ok('they pay 100 + 250 + 500, region 1', (int)rw_app_user($uid)['coins'] - $before === 850, (string)((int)rw_app_user($uid)['coins'] - $before));
$again = check_milestones($uid);
ok('once', !$again && (int)rw_app_user($uid)['coins'] - $before === 850, implode('; ', $again) . ' ' . ((int)rw_app_user($uid)['coins'] - $before));
mend_debug_set($uid, 'NA', 99, true);
$before = (int)rw_app_user($uid)['coins'];
check_milestones($uid);
ok('a mended region with its lamp: both steps and the first lamp', $got('mend:NA:50') && $got('mend:NA:100') && $got('lamps:1'));
ok('and no Petals for it', (int)rw_app_user($uid)['coins'] === $before);

echo "== opening the book pays goals that are due\n";
$src = (string)file_get_contents(APP_ROOT . '/includes/almanac_book.php');
ok('mbk_page() looks at the goals first', (bool)preg_match('/function mbk_page\(.*?check_milestones\(/s', $src));
ok('no job asks for a soil grade', !(int)q_val("SELECT COUNT(*) FROM job_templates WHERE kind = 'grade'"));

echo "== every page in its leaf\n";
mend_debug_set($uid, 'NWE', 11, false);
q('UPDATE users SET tour_step = 99, game_day = 40, level = 24 WHERE id = ?', [$uid]);
$root = dirname(APP_ROOT);
@mkdir($root . '/server'); copy(dirname(__DIR__) . '/android/server/router.php', $root . '/server/router.php');
$probe = stream_socket_server('tcp://127.0.0.1:0'); $port = (int)substr(strrchr(stream_socket_get_name($probe, false), ':'), 1); fclose($probe);
$srv = proc_open([PHP_BINARY, '-S', '127.0.0.1:' . $port, '-t', APP_ROOT, $root . '/server/router.php'], [1 => ['file', '/dev/null', 'w'], 2 => ['file', $root . '/srv.log', 'w']], $pipes, APP_ROOT, ['GV_TOKEN' => 'abc123'] + getenv());
register_shutdown_function(static fn() => proc_terminate($srv));
for ($i = 0; $i < 50 && !@fsockopen('127.0.0.1', $port); $i++) usleep(100000);
exec('node ' . escapeshellarg(__DIR__ . '/almanac_book5.js') . ' http://127.0.0.1:' . $port . ' 2>&1', $out, $rc);
echo implode("\n", $out), "\n";
ok('the browser part passed', $rc === 0);
ok('no PHP message on any page', !preg_match('/PHP (Warning|Notice|Deprecated|Fatal)[^\n]*/', (string)file_get_contents($root . '/srv.log'), $m), $m[0] ?? '');
rw_app_end();
