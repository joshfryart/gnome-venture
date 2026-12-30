<?php
// 2.9.90 rebuild the area, repair leads (claude/plan-rebuild-final.md sections 9, 10): includes/repair_leads.php and its two data files.
// Every lead is a real npcs or stop_folk row of its area; no cast name is a lead; ottilie-kettlewick and a missing giver fall back to a mender;
// the five areas have a beat 1 line; {item} only in held; beats once; away mender = no line; switch off (or Lasting marks off) = exactly as before.
// Run by repair_leads.sh on a walk.sh install: php tests/repair_leads.php GAME
$_SERVER['SCRIPT_NAME'] = '/index.php';
require $argv[1] . '/includes/bootstrap.php';
require_once APP_ROOT . '/includes/stops.php';
require_once APP_ROOT . '/includes/stop_folk.php';
require_once APP_ROOT . '/includes/journey.php';
require_once APP_ROOT . '/includes/journey_v2.php';
$fails = 0;
function ok(string $what, bool $cond, string $extra = ''): void { global $fails; echo ($cond ? 'ok   ' : 'FAIL ') . $what . ($cond ? '' : "  ($extra)") . "\n"; if (!$cond) $fails++; }
function setg(string $k, string $v): void { set_setting($k, $v); setting('__reload__'); }
$_SESSION = [];
$uid = (int)q_val("SELECT id FROM users WHERE username = 'sprout'");
ok('player sprout exists', $uid > 0);
$GLOBALS['CURRENT_USER'] = q_one('SELECT * FROM users WHERE id = ?', [$uid]);
$U = fn() => q_one('SELECT * FROM users WHERE id = ?', [$uid]);
setg('npc_away_pct', '0');
setg('stop_marks_open', '1');
setg('repair_leads_on', '1');

echo "== the file loads through the core loader\n";
ok('rb_load(repair_leads)', rb_load('repair_leads') && function_exists('lead_part_html') && function_exists('lead_stop_line'));
$sch = settings_schema();
ok('repair_leads_on is a 0 / 1 switch, default 1', ($sch['repair_leads_on']['type'] ?? '') === 'select' && $sch['repair_leads_on']['default'] === '1');

$CAST = ['Bodkin', 'Thrum', 'Fenna', 'Tully', 'Garrow', 'Hobb', 'Fusby', 'Ottilie', 'Linnet', 'Sorrel', 'Morelby', 'Pell', 'Stranger'];
// the cast as they are named in the data files (a townsfolk row may share a first name, like Sorrel Petalwing; the cast never resolve)
$CAST_ROWS = ['ottilie-kettlewick', 'pell-quickthistle', 'puff-morelby', 'hobb-stiles', 'fenna-reedwhistle', 'fusby-crumb', 'garrow-stonecount', 'tully-sedgewick', 'sorrel-inkpot', 'bodkin', 'thrum', 'linnet', 'the-stranger', 'stranger'];
$LATE_OK = ['Pell', 'Morelby', 'Linnet', 'Stranger'];   // tiers 3-5 may quote only these
$AREAS = ['NA', 'NWE', 'CA', 'CB', 'SA'];   // the five regions of the rework; the lines of the closed ones went with them
$TIER = ['NA' => 1, 'NWE' => 2, 'CA' => 3, 'CB' => 4, 'SA' => 5];

echo "== data/repair_lines.txt\n";
$raw = array_values(array_filter(array_map('trim', file(APP_ROOT . '/includes/data/repair_lines.txt')), fn($l) => $l !== '' && $l[0] !== '#'));
$rows = lead_stop_lines();
ok('every row parses (' . count($raw) . ' rows)', count($rows) === count($raw));
$seen = [];
foreach ($rows as [$st, $pers, $line]) {
    $tag = "$st/$pers: " . mb_substr($line, 0, 30);
    if (mb_strlen($line) > 140 || str_contains($line, '—') || str_contains($line, '–')) ok("$tag: 140 characters at most, no dash", false, (string)mb_strlen($line));
    if (str_contains($line, '{item}') && $st !== 'held') ok("$tag: {item} only in held", false);
    if (preg_match_all('/\{(\w+)\}/', $line, $m) && array_diff($m[1], ['folk', 'place', 'item'])) ok("$tag: only {folk} {place} {item}", false);
    if ($pers !== 'any' && !in_array($pers, STOP_PERSONALITIES, true)) ok("$tag: a real personality", false);
    foreach ($CAST as $c) if (preg_match('/\b' . $c . '\b/', $line)) ok("$tag: no cast name in a stop line", false, $c);
    if (isset($seen[$line])) ok("$tag: no duplicate line", false);
    $seen[$line] = 1;
}
foreach (LEAD_STATES as $st) ok("state $st has an 'any' line", (bool)array_filter($rows, fn($r) => $r[0] === $st && $r[1] === 'any'));
ok('{item} only in held, and every held line has it', !array_filter($rows, fn($r) => ($r[0] === 'held') !== str_contains($r[2], '{item}')));
foreach (['low' => "We sweep round the hole every day. At least it’s a tidy hole.", 'held' => "We can go on once there’s {item}. I’d fetch it, but I’d have to stop holding this up.",
          'paid' => "That’s everything we need. Stand back. No, further.", 'work' => "Scaffold’s up. First time {place} has had a ladder in years.", 'done' => "It’s mended. I keep looking up at it, just to be sure."] as $st => $l)
    ok("spec line for $st is there", (bool)array_filter($rows, fn($r) => $r[0] === $st && $r[1] === 'any' && $r[2] === $l));
ok('spec Grumpy held and Proud done lines', (bool)array_filter($rows, fn($r) => $r[0] === 'held' && $r[1] === 'Grumpy' && $r[2] === '{item}. That’s all I need. Not much to ask, is it?')
    && (bool)array_filter($rows, fn($r) => $r[0] === 'done' && $r[1] === 'Proud' && $r[2] === 'Best roof on the road. Tell them at the next stop.'));

echo "== data/area_leads.txt\n";
$araw = array_values(array_filter(array_map('trim', file(APP_ROOT . '/includes/data/area_leads.txt')), fn($l) => $l !== '' && $l[0] !== '#'));
$L = lead_beat_lines();
ok('every row parses, no duplicate area|part|beat (' . count($araw) . ' rows)', count($L) === count($araw), count($L) . ' keys');
ok('no duplicate line', count(array_unique($L)) === count($L));
$slugs = array_keys(journey_v2_data()['C']);
foreach (journey_seed() as $c) $slugs[] = $c[0];
foreach ($L as $k => $line) {
    [$code, $part, $beat] = explode('|', $k);
    $tag = "$k: " . mb_substr($line, 0, 30);
    if (mb_strlen($line) > 140 || str_contains($line, '—') || str_contains($line, '–')) ok("$tag: 140 characters at most, no dash", false, (string)mb_strlen($line));
    if ($code !== '*' && !in_array($code, $AREAS, true)) ok("$tag: a real area code", false);
    if (!in_array($part, ['*', 'town', 'haven'], true) && !in_array($part, $slugs, true)) ok("$tag: part is a real chapter slug", false);
    if (($beat === '2') !== str_contains($line, '{need}')) ok("$tag: {need} in beat 2 only, and always there", false);
    if (preg_match_all('/\{(\w+)\}/', $line, $m) && array_diff($m[1], ['need', 'folk', 'place'])) ok("$tag: only {need} {folk} {place}", false);
    if ($code !== '*' && $TIER[$code] >= 3) foreach (array_diff($CAST, $LATE_OK) as $c) if (preg_match('/\b' . $c . '\b/', $line)) ok("$tag: tiers 3-5 quote only Pell, Morelby, Linnet, the Stranger", false, $c);
    if ($code === '*') foreach ($CAST as $c) if (preg_match('/\b' . $c . '\b/', $line)) ok("$tag: no cast in the every-area lines", false, $c);
    if ($beat === '5' && preg_match('/\b(' . implode('|', array_map(fn($r) => preg_quote((string)$r, '/'), q('SELECT gnomish_name FROM regions')->fetchAll(PDO::FETCH_COLUMN))) . ')\b/', $line)) ok("$tag: beat 5 names no area", false);
}
foreach ($AREAS as $a) for ($b = 1; $b <= 5; $b++) ok("$a has a * beat $b line", isset($L["$a|*|$b"]));
$B1 = ['NA' => 'The roof went the night of the Quake.', 'NWE' => 'It’s only half a bridge, that’s the trouble,', 'CA' => 'One granary, no door.', 'CB' => 'The jetty was perfectly straight.', 'SA' => 'The jetty only goes halfway, and so do the canoes.'];
foreach ($B1 as $a => $l) ok("$a beat 1 is the spec line", str_starts_with($L["$a|*|1"] ?? '', $l));
foreach (journey_v2_data()['C'] as $p => $c) if ($p !== 'the-long-table') ok("$p has beat 1 and beat 4", isset($L["{$c['area']}|$p|1"], $L["{$c['area']}|$p|4"]));
foreach ($AREAS as $a) foreach (['town', 'haven'] as $p) ok("$a $p has beat 1 and beat 4", isset($L["$a|$p|1"], $L["$a|$p|4"]));

echo "== leads are rows of their own area (journey v1 and v2)\n";
$SPEC = ['NA' => 'clover-puddlejump', 'CA' => 'hazel-dewberry', 'NWE' => 'willow-rootstock', 'CB' => 'nettle-thornwhistle', 'SE' => 'dew-dewberry', 'SA' => 'rowan-burrowman',
    'EE' => 'ginger-thornwhistle', 'MENA' => 'holly-barkley', 'CSA' => 'sage-dewberry', 'WCA' => 'lark-fernsway', 'ESA' => 'poppy-puddlejump', 'EA' => 'fennick-barkley', 'SEA' => 'moss-petalwing', 'OC' => 'quill-rootstock'];
$real = function (?array $l, int $rid): string {   // '' = a real row of the area, else why not
    if (!$l) return 'no lead';
    if ($l['kind'] === 'npc') return q_one('SELECT id FROM npcs WHERE id = ? AND slug = ? AND name = ?', [$l['id'], $l['slug'], $l['name']]) ? '' : 'npc row missing';
    $f = q_one('SELECT f.*, l.region_id FROM stop_folk f JOIN locations l ON l.id = f.location_id WHERE f.id = ?', [$l['id']]);
    if (!$f || $f['name'] !== $l['name'] || (int)$f['active'] !== 1) return 'stop_folk row missing';
    if ((int)$f['region_id'] !== $rid) return 'villager of another area';
    $first = (int)q_val('SELECT id FROM stop_folk WHERE location_id = ? AND active = 1 ORDER BY slot LIMIT 1', [$f['location_id']]);
    return $first === (int)$f['id'] ? '' : 'not the mender (first active villager by slot)';
};
$castIn = fn(?array $l) => $l ? array_values(array_filter($CAST_ROWS, fn($c) => str_starts_with(slugify($l['name']), $c))) : [];
foreach (['0', '1'] as $v2) {
    setg('journey_v2_open', $v2);
    $areaSlugs = [];
    foreach (q('SELECT id, code FROM regions ORDER BY id')->fetchAll() as $r) {
        $rid = (int)$r['id']; $code = (string)$r['code'];
        $a = lead_area($rid);
        $why = $real($a, $rid);
        ok("v$v2 $code area lead " . ($a['name'] ?? '-') . ' is a real row', $why === '', $why);
        if ($v2 === '1' && isset($SPEC[$code])) ok("v2 $code area lead is npcs $SPEC[$code]", ($a['kind'] ?? '') === 'npc' && ($a['slug'] ?? '') === $SPEC[$code], json_encode($a));
        if ($a && $a['kind'] === 'npc') $areaSlugs[] = $a['slug'];
        $parts = array_merge(array_map(fn($c) => (string)$c['slug'], lead_chapters($rid)), ['town']);
        foreach (q("SELECT slug FROM locations WHERE region_id = ? AND kind = 'haven' ORDER BY id", [$rid])->fetchAll(PDO::FETCH_COLUMN) as $h) $parts[] = (string)$h;
        $bad = [];
        foreach ($parts as $p) {
            $l = lead_part($rid, $p);
            if (($w = $real($l, $rid)) !== '') $bad[] = "$p: $w";
            if ($castIn($l)) $bad[] = "$p: cast name " . $l['name'];
        }
        ok("v$v2 $code: " . count($parts) . ' parts, every lead a real row of the area, no cast name', !$bad, implode('; ', $bad));
        if ($castIn($a)) ok("v$v2 $code area lead is not cast", false, $a['name']);
    }
    ok("v$v2: no two areas share an area lead (" . count($areaSlugs) . ')', count($areaSlugs) === count(array_unique($areaSlugs)));
}
setg('journey_v2_open', '1');
$NA = (int)q_val("SELECT id FROM regions WHERE code = 'NA'");

echo "== fallbacks\n";
ok('ottilie-kettlewick (M5 giver) is not an npcs row', lead_npc('ottilie-kettlewick') === null);
foreach ($CAST_ROWS as $c) ok("cast $c: not an npcs row, never a lead", lead_npc($c) === null && !q_val('SELECT 1 FROM npcs WHERE slug LIKE ?', [$c . '%']));
ok('every chapter of the story has a real giver, so its lead is that townsfolk', !array_filter(journey_v2_data()['C'], fn($c) => !lead_npc($c['giver'])));
ok('town: the area lead', lead_part($NA, 'town') == lead_area($NA));
ok('an unknown part: the area lead', lead_part($NA, 'no-such-part') == lead_area($NA));
$cl = (int)q_val("SELECT id FROM npcs WHERE slug = 'clover-puddlejump'");
q('UPDATE npcs SET active = 0 WHERE id = ?', [$cl]);
$fb = lead_area($NA);
$low = q_one("SELECT * FROM locations WHERE region_id = ? AND kind = 'village' ORDER BY id LIMIT 1", [$NA]);
ok('area giver gone: the area lead is the mender of the lowest-id village (' . ($fb['name'] ?? '-') . ')', $fb && $fb['kind'] === 'folk' && $fb['loc_id'] === (int)$low['id'] && $real($fb, $NA) === '');
ok('area giver gone: the first chapter (whole area, no zone) falls to the area lead, a mender', ($l = lead_part($NA, 'maplewold-1-first-lamp')) && $l['kind'] === 'folk' && $l['id'] === $fb['id']);
q('UPDATE npcs SET active = 1 WHERE id = ?', [$cl]);
ok('giver back: Clover again', (lead_area($NA)['id'] ?? 0) === $cl);

echo "== the mender's line (stop_chat_line hook)\n";
$vil = $low;
$lid = (int)$vil['id'];
$folk = stop_folk_of($vil);
$mender = $folk[0];
$other = $folk[1] ?? null;
$reset = function () use ($uid, $lid): void {
    q('DELETE FROM stop_marks WHERE user_id = ? AND location_id = ?', [$uid, $lid]);
    q("DELETE FROM stop_prog WHERE user_id = ? AND location_id = ? AND k LIKE 'meter:%'", [$uid, $lid]);
    mark_latched($uid, $lid, true);
};
$setBar = function (int $n) use ($uid, $lid, $reset): void { $reset(); stop_prog_set($uid, $lid, 'meter:repairs', $n, ['d' => gclock_my_date(), 'mk' => 1]); };
$today = lead_stop_today($uid, (int)$mender['id']);
$lineOf = fn(string $st, string $pers) => array_map(fn($r) => '“' . str_replace(['{folk}', '{place}'], [$mender['name'], $vil['name']], $r[2]) . '”',
    array_values(array_filter(lead_stop_lines(), fn($r) => $r[0] === $st && $r[1] === (((bool)array_filter(lead_stop_lines(), fn($x) => $x[0] === $st && $x[1] === $pers)) ? $pers : 'any'))));
$u = $U();
$plain = function () use ($u, $vil, $mender): string { setg('repair_leads_on', '0'); $s = stop_chat_line($u, $vil, $mender); setg('repair_leads_on', '1'); return $s; };
foreach ([[10, 'low'], [50, 'work']] as [$bar, $st]) {
    $setBar($bar);
    $l = lead_stop_line($uid, $vil, $mender);
    if ($today) ok("bar $bar: the mender says a $st line", in_array($l, $lineOf($st, (string)$mender['personality']), true), $l);
    else ok("bar $bar: a quiet day, no lead line ('' = no change)", $l === '', $l);
    ok("bar $bar: stop_chat_line says it, else the usual line", stop_chat_line($u, $vil, $mender) === ($l !== '' ? $l : $plain()));
}
$quiet = null;
foreach (q("SELECT * FROM locations WHERE kind = 'village' ORDER BY id LIMIT 80")->fetchAll() as $c) { $m = lead_mender($c); if ($m && !lead_stop_today($uid, $m['id'])) { $quiet = [$c, $m]; break; } }
if ($quiet) {
    stop_prog_set($uid, (int)$quiet[0]['id'], 'meter:repairs', 10, ['d' => gclock_my_date(), 'mk' => 1]);
    $qf = q_one('SELECT * FROM stop_folk WHERE id = ?', [$quiet[1]['id']]);
    ok('a quiet day for a mender at bar 10: no lead line, the usual chat', lead_stop_line($uid, $quiet[0], $qf) === '' && !str_contains(stop_chat_line($u, $quiet[0], $qf), 'tidy hole'));
}
$setBar(50);
db_insert('stop_marks', ['user_id' => $uid, 'location_id' => $lid, 'bar' => 'repairs', 'perk_key' => '', 'filled_on' => gclock_my_date(), 'latched_at' => now(), 'kept' => 0]);
mark_latched($uid, $lid, true);
ok('latched: done (or a quiet day)', ($l = lead_stop_line($uid, $vil, $mender)) === '' ? !$today : in_array($l, $lineOf('done', (string)$mender['personality']), true), $l);
q('UPDATE stop_folk SET personality = ? WHERE id = ?', ['Proud', $mender['id']]);
$pm = q_one('SELECT * FROM stop_folk WHERE id = ?', [$mender['id']]);
ok('a Proud mender: the Proud done line', !$today || lead_stop_line($uid, $vil, $pm) === '“Best roof on the road. Tell them at the next stop.”');
q('UPDATE stop_folk SET personality = ? WHERE id = ?', [$mender['personality'], $mender['id']]);
if ($other) ok('another villager of the stop: no lead line', lead_stop_line($uid, $vil, $other) === '');
$setBar(10);
setg('repair_leads_on', '0');
ok('repair_leads_on 0: no lead line', lead_stop_line($uid, $vil, $mender) === '');
$off = stop_chat_line($u, $vil, $mender);
setg('repair_leads_on', '1'); setg('stop_marks_open', '0');
ok('Lasting marks off: no lead line, the same line as with the switch off', lead_stop_line($uid, $vil, $mender) === '' && stop_chat_line($u, $vil, $mender) === $off);
setg('stop_marks_open', '1');
ok('switch off: the line comes from data/stop_chat.txt as before', !str_contains($off, 'tidy hole') && !in_array($off, array_merge(...array_map(fn($s) => $lineOf($s, 'any'), LEAD_STATES)), true));
$hl = q_one("SELECT * FROM locations WHERE kind = 'haven' LIMIT 1");
if ($hl) ok('not a village: no line', lead_stop_line($uid, $hl, $mender) === '');

echo "== crate states (repair_needs.php" . (is_file(APP_ROOT . '/includes/repair_needs.php') ? '' : ' absent: a stand-in state') . ")\n";
$setBar(33);
if (!is_file(APP_ROOT . '/includes/repair_needs.php')) {
    $GLOBALS['rl_state'] = [0, 34, 1, 7, [['name' => 'Birch Log', 'qty' => 3, 'have' => 1]]];
    function repair_gates_on(): bool { return true; }
    function repair_gate_state(int $uid, array $loc): array { return $GLOBALS['rl_state']; }
    $l = lead_stop_line($uid, $vil, $mender);
    ok('held: said every day, {item} = the crate', $l !== '' && str_contains($l, '3 Birch Log') && in_array(str_replace('3 Birch Log', '{item}', $l), array_map(fn($x) => ucfirst($x), array_map(fn($r) => '“' . $r[2] . '”', array_filter(lead_stop_lines(), fn($r) => $r[0] === 'held'))), true), $l);
    ok('lead_needs_text reads the usual shapes', lead_needs_text([['Birch Log', 3, 1], 'Rope', ['label' => 'Timber Plank', 'need' => 2], 'Flint' => 4]) === '3 Birch Log, Rope, 2 Timber Plank, 4 Flint');
    $GLOBALS['rl_state'] = [34, 67, 0, 0, []];
    $setBar(36);
    ok('paid: bar just over the paid gate, said every day', in_array(lead_stop_line($uid, $vil, $mender), $lineOf('paid', (string)$mender['personality']), true));
    $setBar(45);
    ok('a while after: work (or a quiet day)', ($l = lead_stop_line($uid, $vil, $mender)) === '' ? !$today : in_array($l, $lineOf('work', (string)$mender['personality']), true));
    $GLOBALS['rl_state'] = [0, 34, 1, 7, [['name' => 'Birch Log', 'qty' => 3, 'have' => 1]]];
} else {
    ok('repair_gate_state is there', function_exists('repair_gate_state'));
}

echo "== away mender: no line\n";
setg('npc_away_pct', '90');
$away = null;
foreach (q("SELECT * FROM locations WHERE kind = 'village' ORDER BY id LIMIT 60")->fetchAll() as $c) { $m = lead_mender($c); if ($m && lead_away($m)) { $away = [$c, $m]; break; } }
ok('found a mender away today', $away !== null);
if ($away) {
    $af = q_one('SELECT * FROM stop_folk WHERE id = ?', [$away[1]['id']]);
    ok('away mender: no lead line', lead_stop_line($uid, $away[0], $af) === '');
    $aw = (int)$away[0]['region_id'];
    $part = null;
    foreach (lead_chapters($aw) as $ch) { $pl = lead_part($aw, (string)$ch['slug']); if ($pl && $pl['kind'] === 'folk' && $pl['id'] === $away[1]['id']) $part = (string)$ch['slug']; }
    if ($part) { $h = lead_part_html($uid, $aw, $part); ok('away part lead: named, no line, no beat kept', str_contains($h, 'away today') && !str_contains($h, '“')); }
}
setg('npc_away_pct', '0');

echo "== beats (Maplewold, journey v2)\n";
$town = q_one("SELECT * FROM locations WHERE region_id = ? AND kind = 'market' ORDER BY id LIMIT 1", [$NA]);
q('DELETE FROM stop_prog WHERE user_id = ? AND location_id = ?', [$uid, (int)$town['id']]);
try { db_insert('region_visits', ['user_id' => $uid, 'region_id' => $NA, 'first_at' => now()]); } catch (Throwable $e) { /* there */ }
$ch1 = 'maplewold-1-first-lamp';
$nBeats = fn(string $p) => (int)q_val('SELECT COUNT(*) FROM stop_prog WHERE user_id = ? AND location_id = ? AND k LIKE ?', [$uid, (int)$town['id'], 'lead:' . $p . ':%']);
$h1 = lead_part_html($uid, $NA, $ch1);
ok('the lead: a linked townsfolk name and a line', str_contains($h1, 'villagers.php?id=' . $cl) && str_contains($h1, 'Clover Puddlejump') && str_contains($h1, '“'), $h1);   // which line comes first: tests/seams5.php, on an app save (the chapter counts mended places, and only the app mends)
lead_beat($uid, $NA, $ch1); lead_beat($uid, $NA, $ch1);
ok('a beat is kept once (1 row after 3 talks)', $nBeats($ch1) === 1);
// beat 2 names what the next stage needs: of the new chapters only the finale has a stage
$fin = array_values(array_filter(lead_chapters($NA), fn($c) => $c['slug'] === 'the-long-table'))[0];
db_insert('user_quests', ['user_id' => $uid, 'chapter_id' => $fin['id'], 'started_at' => now()]);
lead_beat($uid, $NA, 'the-long-table');
[$b, $t] = lead_beat($uid, $NA, 'the-long-table');
ok('next talk: beat 2, the next stage with what the gnome holds', $b === 2 && str_contains($t, '(you have 0)') && str_starts_with($t, 'Next it wants 5 '), "$b $t");
q('DELETE FROM user_quests WHERE user_id = ? AND chapter_id = ?', [$uid, $fin['id']]);
ok('beat key at most 60 characters (longest part)', strlen(lead_beat_key('sunsprinkle-2-half-the-boats', 5)) <= 44 && strlen(lead_beat_key(str_repeat('x', 80), 5)) <= 60);
$m2slug = 'maplewold-2-halfway-home';
q('UPDATE npcs SET active = 0 WHERE id = ?', [$cl]);   // every new chapter has a townsfolk giver: with Clover gone a villager leads
$m2 = lead_part($NA, $m2slug);
ok('giver gone: a villager leads the chapter', $m2 && $m2['kind'] === 'folk');
$ch2 = array_values(array_filter(lead_chapters($NA), fn($c) => $c['slug'] === $m2slug))[0];
db_insert('user_quests', ['user_id' => $uid, 'chapter_id' => $ch2['id'], 'started_at' => now(), 'done_at' => now()]);   // its own needs are not met yet, so journey_row would not start it
$fp0 = stop_friend_points($uid, $m2['id']);
[$b, $t] = lead_beat($uid, $NA, $m2slug);
ok('part done: beat 4, its own line', $b === 4 && $t === $L["NA|$m2slug|4"], "$b $t");
ok('beat 4 with a villager lead: +3 friendship', stop_friend_points($uid, $m2['id']) - $fp0 === 3);
lead_beat($uid, $NA, $m2slug); lead_part_html($uid, $NA, $m2slug);
ok('beat 4 again: no more friendship, one row', stop_friend_points($uid, $m2['id']) - $fp0 === 3 && $nBeats($m2slug) === 1);
$hf = lead_part_html($uid, $NA, $m2slug);
q('UPDATE npcs SET active = 1 WHERE id = ?', [$cl]);
$ht = lead_part_html($uid, $NA, 'town');
ok('town square: the area lead and the Maplewold town line', str_contains($ht, 'Clover Puddlejump') && str_contains($ht, e($L['NA|town|1'])), $ht);
$hv = q_val("SELECT slug FROM locations WHERE region_id = ? AND kind = 'haven' ORDER BY id LIMIT 1", [$NA]);
if ($hv) ok('a haven: the area lead and the haven line of its own region', str_contains($hh = lead_part_html($uid, $NA, (string)$hv), e($L['NA|haven|1'] ?? $L['*|haven|1'])), $hh);
setg('seals_open', '1');
try { db_insert('region_seals', ['user_id' => $uid, 'region_id' => $NA, 'earned_at' => now()]); } catch (Throwable $e) { /* there */ }
$first = (string)lead_chapters($NA)[0]['slug'];   // a walk.sh world still lists one chapter of the old Journey first; a new save starts with $ch1
[$b, $t] = lead_beat($uid, $NA, $first);
ok('Seal held: beat 5 on the area\'s first part', $b === 5 && $t === ($L["NA|$first|5"] ?? $L['NA|*|5']), "$b $t");
ok('Seal held: other parts keep their beat', lead_beat($uid, $NA, $m2slug)[0] === 4);
q('DELETE FROM region_seals WHERE user_id = ?', [$uid]);
setg('seals_open', '0');
ok('a villager lead: name and stop, no link', str_contains($hf, e($m2['name'])) && str_contains($hf, 'at ' . e($m2['place'])) && !str_contains($hf, '<a '));

echo "== journey view: the lead of a chapter with no townsfolk giver\n";
require_once APP_ROOT . '/includes/journey_view.php';
$box = function (string $slug, bool $noGiver = false) use ($U, $NA): string {   // $noGiver: as if the chapter named nobody (all 16 do name a townsfolk giver)
    $ch = array_values(array_filter(lead_chapters($NA), fn($c) => $c['slug'] === $slug))[0];
    if ($noGiver) $ch['npc_slug'] = null;
    ob_start(); journey_chapter_box($U(), $ch, journey_status($U(), $ch)); return (string)ob_get_clean();
};
$m3 = 'maplewold-3-lost-lantern';
ok('chapter box (Clover resolves): no extra lead line', !str_contains($box($ch1), 'jlead') && !str_contains($box($m3), 'jlead'));
q('UPDATE npcs SET active = 0 WHERE id = ?', [$cl]);
$l3 = lead_part($NA, $m3);
$ch3 = array_values(array_filter(lead_chapters($NA), fn($c) => $c['slug'] === $m3))[0];
if (!q_val('SELECT 1 FROM user_quests WHERE user_id = ? AND chapter_id = ?', [$uid, $ch3['id']])) db_insert('user_quests', ['user_id' => $uid, 'chapter_id' => $ch3['id'], 'started_at' => now()]);   // open the chapter: a locked one shows no lead
$bx = $box($m3, true);
ok('giver gone, chapter box: "Ask <villager>"', str_contains($bx, 'class="help jlead"') && str_contains($bx, e($l3['name'])), $bx);
setg('repair_leads_on', '0');
ok('switch off: no lead line, no lead html', !str_contains($box($m3, true), 'jlead') && lead_part_html($uid, $NA, $ch1) === '' && lead_link_html(['npc_slug' => '', 'slug' => $m3, 'region_id' => $NA]) === '');
setg('repair_leads_on', '1'); setg('stop_marks_open', '0');
ok('Lasting marks off: no lead line', !str_contains($box($m3, true), 'jlead') && lead_part_html($uid, $NA, $ch1) === '');
setg('stop_marks_open', '1');
q('UPDATE npcs SET active = 1 WHERE id = ?', [$cl]);

echo $fails === 0 ? "ok\n" : "$fails FAILED\n";
