<?php
// php tests/wander_scroll.php GAMEDIR : 2.9.81 the wander scroll (includes/wander_scroll.php, explore_places_left and the found list in includes/explore.php).
// Runs against an installed copy (tests/ci_suites.sh installs it with walk.sh: player "sprout"). Prints "ok"/"FAIL" lines; tests/wander_scroll.sh runs it.
// Everything it changes in the database (known places, a test side path, settings, an expedition) is put back at the end.
declare(strict_types=1);
$game = $argv[1] ?? (__DIR__ . '/../game');
$_SERVER['SCRIPT_NAME'] = '/adventure.php';
$_SERVER['REQUEST_URI'] = '/adventure.php';
$_SERVER['HTTP_HOST'] = '127.0.0.1';
require $game . '/includes/bootstrap.php';
require_once $game . '/includes/adventure.php';
require_once $game . '/includes/explore.php';
require_once $game . '/includes/wander_scroll.php';
if (session_status() !== PHP_SESSION_ACTIVE) $_SESSION = [];
$fails = 0;
function ck(string $what, bool $ok, $extra = null): void { global $fails; echo ($ok ? 'ok   ' : 'FAIL ') . $what . (!$ok && $extra !== null ? '  ' . json_encode($extra) : '') . "\n"; if (!$ok) $fails++; }
function places_of(array $u, int $stop): array { return explore_places_left($u, $stop); }
function forget_places(int $uid): void { q("DELETE FROM user_encyclopedia WHERE user_id = ? AND entry_id IN (SELECT id FROM encyclopedia_entries WHERE unlock_key LIKE 'village:%' OR unlock_key LIKE 'landmark:%')", [$uid]); }
function learn(int $uid, array $l): void { unlock_entries($uid, ($l['kind'] === 'village' ? 'village:' : 'landmark:') . $l['slug']); }
function side_list(int $stop): array {   // what explore_discover draws from, by plain SQL: side paths from the stop and its road neighbours, same region, each place once
    $from = q_one('SELECT * FROM locations WHERE id = ?', [$stop]);
    $near = [$stop];
    foreach (q("SELECT a_id, b_id FROM routes WHERE kind = 'road' AND (a_id = ? OR b_id = ?)", [$stop, $stop])->fetchAll() as $r) $near[] = (int)$r['a_id'] === $stop ? (int)$r['b_id'] : (int)$r['a_id'];
    return q('SELECT DISTINCT l.* FROM locations l JOIN routes r ON r.b_id = l.id AND r.kind = \'side\' WHERE l.region_id = ? AND r.a_id IN (' . implode(',', $near) . ') ORDER BY l.id', [$from['region_id']])->fetchAll();
}

$u = q_one("SELECT * FROM users WHERE username = 'sprout'");
$uid = (int)$u['id'];
q("UPDATE users SET level = 30, energy = 200 WHERE id = ?", [$uid]);
$u = q_one('SELECT * FROM users WHERE id = ?', [$uid]);
$keepEnc = q('SELECT entry_id FROM user_encyclopedia WHERE user_id = ?', [$uid])->fetchAll(PDO::FETCH_COLUMN);
$keepV2 = setting('world_v2_open');
$stop = (int)q_val("SELECT l.id FROM locations l WHERE l.kind = 'village' AND EXISTS (SELECT 1 FROM routes r WHERE r.kind = 'road' AND (r.a_id = l.id OR r.b_id = l.id))
    AND EXISTS (SELECT 1 FROM routes s WHERE s.kind = 'side' AND s.a_id = l.id) ORDER BY l.name = 'Cloverholt' DESC, l.id LIMIT 1");
$stopName = (string)q_val('SELECT name FROM locations WHERE id = ?', [$stop]);
$plots = (int)q_val('SELECT COUNT(*) FROM plots WHERE user_id = ?', [$uid]);

echo "== explore_places_left: counts\n";
// Arrange: a gnome that knows none of the hidden places near the stop
set_setting('world_v2_open', '0'); setting('__reload__');
forget_places($uid);
$list = side_list($stop);
// Act
[$f0, $t0, $rows0] = places_of($u, $stop);
// Assert
ck("fresh gnome near $stopName: 0 found", $f0 === 0 && $rows0 === [], [$f0, $rows0]);
ck("total = the side places explore_discover draws from, each once (" . count($list) . ")", $t0 === count($list) && $t0 > 0, [$t0, count($list)]);
// Arrange: one place becomes known (as explore_discover's unlock does)
learn($uid, $list[0]);
// Act
[$f1, $t1, $rows1] = places_of($u, $stop);
// Assert
ck('after unlock_entries: 1 found, same total', $f1 === 1 && $t1 === $t0, [$f1, $t1]);
ck('the found row has id, name, kind and picture', isset($rows1[0]) && $rows1[0]['id'] === (int)$list[0]['id'] && $rows1[0]['name'] === $list[0]['name'] && array_key_exists('picture', $rows1[0]) && array_key_exists('kind', $rows1[0]), $rows1[0] ?? null);
// a place on two stops' lists counts in each: the stop itself and its road neighbour share the anchor's side paths
$nb = (int)q_val("SELECT CASE WHEN a_id = ? THEN b_id ELSE a_id END FROM routes WHERE kind = 'road' AND (a_id = ? OR b_id = ?) ORDER BY id LIMIT 1", [$stop, $stop, $stop]);
$shared = array_values(array_filter(side_list($nb), fn($l) => in_array((int)$l['id'], array_map(fn($x) => (int)$x['id'], $list), true)));
ck('a road neighbour shares at least one hidden place', $nb > 0 && count($shared) > 0, [$nb, count($shared)]);
if ($shared) {
    forget_places($uid);
    learn($uid, $shared[0]);
    [$fa] = places_of($u, $stop);
    [$fb] = places_of($u, $nb);
    ck('a place near two stops counts as found in both lists', $fa === 1 && $fb === 1, [$fa, $fb]);
}

echo "== the found list on the expedition\n";
// Arrange: a fresh wander from the stop
q("UPDATE users SET location_id = ? WHERE id = ?", [$stop, $uid]);
q("UPDATE expeditions SET status = 'done' WHERE user_id = ? AND status = 'active'", [$uid]);
forget_places($uid);
$u = q_one('SELECT * FROM users WHERE id = ?', [$uid]);
[$ok] = explore_start($u);
$exp = active_expedition($uid);
ck('explore_start made a wander', $ok && $exp && $exp['kind'] === 'explore');
ck('a new expedition has an empty found list (NULL column is fine)', explore_found_list($exp) === []);
// Act: find two places at steps 2 and 4 the way explore_deeper does, and save
$exp['depth'] = 2; $line1 = explore_discover($u, $exp);
$exp['depth'] = 4; $line2 = explore_discover($u, $exp);
save_exp($exp);
$again = active_expedition($uid);
$fl = explore_found_list($again);
// Assert
ck('explore_discover found two places', $line1 !== null && $line2 !== null);
ck('the list round-trips through the database with the steps', count($fl) === 2 && $fl[0]['d'] === 2 && $fl[1]['d'] === 4, $fl);
ck('$_SESSION[explore_found] is still the latest find', (int)($_SESSION['explore_found'] ?? 0) === ($fl[1]['id'] ?? 0), [$_SESSION['explore_found'] ?? null, $fl]);
explore_found_add($again, $fl[0]['id'], 5);
ck('a place is listed once', count(explore_found_list($again)) === 2);
ck('an older row with found = NULL reads as an empty list', explore_found_list(['found' => null]) === [] && explore_found_list([]) === []);

echo "== the scroll markup\n";
$_SESSION['csrf'] = $_SESSION['csrf'] ?? 'test';
$again['depth'] = 4; $again['level'] = explore_level($u, 4, $again);
$html = wander_scroll_html($u, $again, ['latest' => 'You spot a place.']);
[$fH, $tH] = places_of($u, $stop);
ck('the scroll has its data attributes', str_contains($html, 'id="wscroll"') && str_contains($html, 'data-exp="' . (int)$again['id'] . '"') && str_contains($html, 'data-depth="4"') && str_contains($html, 'data-left="' . ($tH - $fH) . '"') && str_contains($html, 'data-total="' . $tH . '"'));
ck('the tag says how many are left', (bool)preg_match('~<b class="nn">' . ($tH - $fH) . '</b></span></b> of ' . $tH . ' places? left to find~', $html), substr($html, strpos($html, 'ws-ln'), 200));
foreach (['return' => 'Head to the road', 'back' => 'Step back', 'roam' => 'Keep exploring', 'deeper' => 'Go deeper'] as $do => $label) {
    ck("works without JavaScript: a POST form for $label", (bool)preg_match('~<form method="post" action="[^"]*adventure\.php" class="ws-f ws-f-' . $do . '"><input type="hidden" name="csrf" value="[^"]+">(?:<input type="hidden" name="_n" value="[^"]*">)?<input type="hidden" name="do" value="' . $do . '"><button[^>]*>.*?' . preg_quote($label, '~') . '~s', $html));
}
ck('the place just found has its Visit form', (bool)preg_match('~name="do" value="visit"><input type="hidden" name="place" value="' . $fl[1]['id'] . '">~', $html));
ck('Gather and More open their boxes (links that work without JavaScript)', str_contains($html, 'data-pop="hubpop-wgather" href="') && str_contains($html, 'adventure.php?g=1') && str_contains($html, 'adventure.php?m=1'));
ck('no style attributes (the page has a strict CSP)', !preg_match('~\sstyle="~', $html));
ck('the two flags of this trip are on their steps', substr_count($html, 'class="ws-flag ') === 2 && str_contains($html, 'ws-flag wc-2 s1') && str_contains($html, 'ws-flag wc-4 s1'));
// never a name or kind of a place not found yet
$hidden = array_values(array_filter(side_list($stop), fn($l) => !place_known($uid, $l)));
$leak = array_values(array_filter($hidden, fn($l) => stripos($html, (string)$l['name']) !== false || stripos($html, (string)$l['slug']) !== false));
ck('no name or slug of a place not found yet (' . count($hidden) . ' hidden)', count($hidden) > 0 && $leak === [], array_map(fn($l) => $l['name'], $leak));
$kinds = array_unique(array_map(fn($l) => $l['kind'], $hidden));
$tagHtml = substr($html, strpos($html, 'class="ws-tag"'), strpos($html, 'class="ws-kp"') - strpos($html, 'class="ws-tag"'));
$knownKinds = array_map(fn($r) => $r['kind'], places_of($u, $stop)[2]);
ck('the tag shows a dotted ? (no name, no kind) for each hidden place', substr_count($tagHtml, 'class="ws-slot q" title="Not found yet">?</i>') === count($hidden));
ck('the tag names no kind of a hidden place', !array_filter($kinds, fn($k) => !in_array($k, $knownKinds, true) && stripos(strip_tags($tagHtml), $k) !== false));
// all found
foreach (side_list($stop) as $l) learn($uid, $l);
$all = wander_scroll_html($u, $again);
ck('all found: "All N places near <stop> found"', str_contains($all, 'All ' . count(side_list($stop)) . ' places near ' . e($stopName) . ' found') && str_contains($all, 'data-left="0"'));
ck('all found: no ? slots left', !str_contains($all, 'ws-slot q'));
// every region draws with its own dressing
$codes = q('SELECT id, code FROM regions ORDER BY id')->fetchAll();
$drawn = 0;
foreach ($codes as $rg) {
    if (!isset(WANDER_REGIONS[$rg['code']])) continue;
    $st = (int)q_val("SELECT l.id FROM locations l WHERE l.region_id = ? AND l.kind = 'village' AND EXISTS (SELECT 1 FROM routes r WHERE r.kind = 'road' AND (r.a_id = l.id OR r.b_id = l.id)) ORDER BY l.id LIMIT 1", [$rg['id']]);
    if (!$st) { ck('region ' . $rg['code'] . ' has a road village', false); continue; }
    $fake = ['id' => 999000 + (int)$rg['id'], 'from_id' => $st, 'to_id' => $st, 'kind' => 'explore', 'status' => 'active', 'depth' => 3, 'level' => 5, 'log' => '[]', 'found' => null, 'encounter' => null];
    $h = wander_scroll_html($u, $fake);
    $ok = str_contains($h, 'class="wscroll rg-' . strtolower($rg['code']) . ' wd-3') && str_contains($h, 'data-depth="3"') && str_contains($h, '<symbol id="wsroof"') && str_contains($h, 'trail/obj/' . WANDER_REGIONS[$rg['code']]['glyphs'][0]);
    $drawn += $ok ? 1 : 0;
    ck('region ' . $rg['code'] . ': class rg-' . strtolower($rg['code']) . ', its glyphs, cave roof and data attributes', $ok);
}
ck('all 14 regions render', $drawn === 14, $drawn);
$css = (string)file_get_contents($game . '/assets/wander-scroll.css');
ck('every region has its parchment and ground in wander-scroll.css', count(array_filter(array_keys(WANDER_REGIONS), fn($c) => str_contains($css, '.wscroll.rg-' . strtolower($c) . '{--paper:') && str_contains($css, 'url(img/trail/ground/' . WANDER_REGIONS[$c]['ground'] . '-r.png)'))) === 14);
ck('every ground picture exists', count(array_filter(WANDER_REGIONS, fn($r) => is_file($game . '/assets/img/trail/ground/' . $r['ground'] . '-r.png'))) === 14);
// back on the road: depth 0 with Wander off as the main action
$done = $again; $done['status'] = 'done';
$road = wander_scroll_html($u, $done);
ck('back on the road: depth 0, Wander off is a form', str_contains($road, 'data-depth="0"') && str_contains($road, 'name="do" value="explore"') && str_contains($road, 'Wander off'));
// an event card in front of you: the small scroll, no rail
$mini = wander_scroll_html($u, $again, ['mini' => true]);
ck('the small scroll beside an event card has no forms', str_contains($mini, 'wscroll') && str_contains($mini, ' mini') && !str_contains($mini, '<form'));
// underground: no sky or sun in the new strings
ck('no sky or sun in the scroll', !preg_match('~\b(sky|sun|sunny|horizon)\b~i', strip_tags($html . $road)));

echo "== the ring map is gone\n";
$adv = (string)file_get_contents($game . '/adventure.php');
ck('adventure.php no longer draws the ring map', !str_contains($adv, 'journey_map_svg') && !str_contains($adv, 'withrings'));
ck('no withrings or hoop rules left in the stylesheets', !preg_match('~withrings|hoopmap|hoopcap~', (string)file_get_contents($game . '/assets/style.css') . file_get_contents($game . '/assets/dock.css')));
ck('hoop.js is gone', !is_file($game . '/assets/hoop.js'));
ck('the scroll has no ring markup', !preg_match('~hoopmap|journeymap|class="[^"]*\brings\b~', $html));

echo "== world v2 on and off\n";
// Arrange: a side-path village near the stop with a side path of its own (as world v2 adds beyond Cattailmere and Granitegate)
forget_places($uid);
$v = null;
foreach (side_list($stop) as $l) if ($l['kind'] === 'village') { $v = $l; break; }
if (!$v) ck('a side-path village near the stop', false);
else {
    $pid = db_insert('locations', ['name' => 'Testdeep Hollow', 'slug' => 'testdeep-hollow', 'kind' => 'wonder', 'region_id' => $v['region_id'], 'region' => $v['region'], 'landscape' => $v['landscape'] ?? 'grassland']);
    $rid = db_insert('routes', ['a_id' => $v['id'], 'b_id' => $pid, 'kind' => 'side']);
    learn($uid, $v);
    set_setting('world_v2_open', '0'); setting('__reload__');
    [, $tOff] = places_of($u, $stop);
    set_setting('world_v2_open', '1'); setting('__reload__');
    [, $tOn] = places_of($u, $stop);
    // Assert
    ck('world v2 off: the place beyond a found village does not count', $tOff === count(side_list($stop)), [$tOff]);
    ck('world v2 on: it counts (the same list explore_discover draws from)', $tOn === $tOff + 1, [$tOff, $tOn]);
    q('DELETE FROM routes WHERE id = ?', [$rid]);
    q('DELETE FROM locations WHERE id = ?', [$pid]);
}

// put things back
set_setting('world_v2_open', $keepV2); setting('__reload__');
forget_places($uid);
foreach ($keepEnc as $eid) if (!q_val('SELECT 1 FROM user_encyclopedia WHERE user_id = ? AND entry_id = ?', [$uid, $eid])) db_insert('user_encyclopedia', ['user_id' => $uid, 'entry_id' => $eid, 'unlocked_at' => now()]);
q("UPDATE expeditions SET status = 'done' WHERE user_id = ? AND status = 'active'", [$uid]);
echo $fails ? "$fails FAILED\n" : "wander_scroll: all ok\n";
exit($fails ? 1 : 0);
