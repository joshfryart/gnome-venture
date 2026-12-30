<?php
// Rework: a careless player. On a fresh save over a real server it opens pages, presses forms it finds (odd numbers, empty boxes, the same form twice, a form from an old page),
// and pokes the garden, the mend sheet and the fight, in several states of the game. Same seed = same presses.
// Fails on: a PHP message, a 5xx, a line in the game's error log, a purse, energy, health or satchel below zero, a level over the top, two walks at once, a page to go on with that is gone.
// Run: php tests/monkey5.php      MONKEY_N=300 presses a state (default 90), MONKEY_SEED=7, MONKEY_ONLY=fight, MONKEY_LIST=1 prints each press.
declare(strict_types=1);
require __DIR__ . '/rw_app.php';
$uid = rw_app();
require_once APP_ROOT . '/includes/dock.php';
foreach (['adventure', 'morning', 'town', 'garden_logic', 'home_slim'] as $f) require_once APP_ROOT . "/includes/$f.php";
g5_boot(); rw_fn('mend_on');
mt_srand((int)(getenv('MONKEY_SEED') ?: 5));
$N = (int)(getenv('MONKEY_N') ?: 90); $only = (string)getenv('MONKEY_ONLY'); $list = (bool)getenv('MONKEY_LIST');

$root = dirname(APP_ROOT);
@mkdir($root . '/server'); copy(dirname(__DIR__) . '/android/server/router.php', $root . '/server/router.php');
$probe = stream_socket_server('tcp://127.0.0.1:0'); $port = (int)substr(strrchr(stream_socket_get_name($probe, false), ':'), 1); fclose($probe);
$srv = proc_open([PHP_BINARY, '-d', 'display_errors=1', '-d', 'error_reporting=-1', '-S', '127.0.0.1:' . $port, '-t', APP_ROOT, $root . '/server/router.php'],
    [1 => ['file', '/dev/null', 'w'], 2 => ['file', $root . '/srv.log', 'w']], $pipes, APP_ROOT, ['GV_TOKEN' => 'abc123'] + getenv());
register_shutdown_function(static fn() => proc_terminate($srv));
$jar = ['gvapp' => 'abc123'];
$logs = [$root . '/srv.log' => 0, APP_ROOT . '/data/error-log.txt' => 0];
$bad = []; $csrf = '';

/** One request, no redirect followed: [status, location, body]. New lines in the logs go to $bad. */
$req = function (string $path, ?array $post = null, array $head = []) use ($port, &$jar, &$logs, &$bad, &$csrf, $list, $uid): array {
    $h = ['Cookie: ' . implode('; ', array_map(fn($k, $v) => "$k=$v", array_keys($jar), $jar)), 'Accept: application/xhtml+xml', ...$head];   // not text/html: the guard against a double tap would hide the second press
    if ($post !== null) $h[] = 'Content-Type: application/x-www-form-urlencoded';
    $what = $path . ($post === null ? '' : ' <- ' . urldecode(http_build_query(array_diff_key($post, ['csrf' => 1, '_n' => 1]))));
    $body = @file_get_contents("http://127.0.0.1:$port$path", false, stream_context_create(['http' => ['method' => $post === null ? 'GET' : 'POST', 'content' => $post === null ? '' : http_build_query($post), 'header' => $h, 'follow_location' => 0, 'ignore_errors' => true, 'timeout' => 30]]));
    $st = 0; $loc = '';
    foreach ($http_response_header ?? [] as $l) {
        if (preg_match('~^HTTP/\S+ (\d+)~', $l, $m)) $st = (int)$m[1];
        if (stripos($l, 'Location:') === 0) $loc = trim(substr($l, 9));
        if (preg_match('~^Set-Cookie: ([^=]+)=([^;]*)~i', $l, $m)) $jar[$m[1]] = $m[2];
    }
    if (preg_match('~name="csrf" value="([^"]+)"~', (string)$body, $m)) $csrf = $m[1];
    if ($list) echo "     $st $what" . ($loc ? " > $loc" : '') . "\n";
    if ($st >= 500 || $st === 0) $bad[] = "$what: $st";
    clearstatcache();
    foreach ($logs as $f => $at) if (is_file($f) && filesize($f) > $at) {
        $new = substr((string)file_get_contents($f), $at); $logs[$f] = (int)filesize($f);
        if (preg_match('~PHP (Warning|Notice|Deprecated|Fatal|Parse|Recoverable|User)[^\n]*~', $new, $m)) $bad[] = "$what: " . substr($m[0], 0, 260);
        elseif (str_ends_with($f, 'error-log.txt')) $bad[] = "$what: LOG " . trim(substr($new, 0, 300));
    }
    $u = q_one('SELECT coins, energy, hp, level, xp, location_id FROM users WHERE id = ?', [$uid]);
    foreach (['coins', 'energy', 'hp', 'xp'] as $k) if ($u[$k] !== null && (int)$u[$k] < 0) { $bad[] = "$what: $k is " . $u[$k]; q("UPDATE users SET $k = 1 WHERE id = ?", [$uid]); }
    if ((int)$u['level'] > 100) $bad[] = "$what: level " . $u['level'];
    if ($n = q_val('SELECT item_id FROM user_items WHERE user_id = ? AND qty < 0 LIMIT 1', [$uid])) { $bad[] = "$what: less than none of item $n"; q('DELETE FROM user_items WHERE qty < 0'); }
    if ((int)q_val("SELECT COUNT(*) FROM expeditions WHERE user_id = ? AND status = 'active'", [$uid]) > 1) $bad[] = "$what: two walks at once";
    return [$st, $loc, (string)$body];
};
for ($i = 0; $i < 50 && !@fsockopen('127.0.0.1', $port); $i++) usleep(100000);
$req('/app-enter');

$norm = function (string $href, string $from): ?string {
    if ($href === '' || $href[0] === '#' || preg_match('~^[a-z]+:~i', $href)) return $href === '' ? $from : null;
    $href = (string)strtok($href, '#');
    if ($href[0] === '?') return strtok($from, '?') . $href;
    if ($href[0] !== '/') $href = '/' . $href;
    return str_ends_with((string)strtok($href, '?'), '.php') ? $href : null;
};
/** The forms of a page: [address, fields, buttons]. */
$forms = function (string $body, string $at) use ($norm): array {
    if (!str_contains($body, '<form')) return [];
    $d = new DOMDocument(); @$d->loadHTML('<?xml encoding="utf-8"?>' . $body); $out = [];
    foreach ($d->getElementsByTagName('form') as $f) {
        $to = $norm($f->getAttribute('action'), $at);
        if ($to === null || strtolower($f->getAttribute('method')) !== 'post') continue;
        $fs = $bs = [];
        foreach ((new DOMXPath($d))->query('.//input|.//select|.//button|.//textarea', $f) as $x) {
            $n = $x->getAttribute('name'); if ($n === '' && $x->nodeName !== 'button') continue;
            if ($x->nodeName === 'select') { $o = []; foreach ($x->getElementsByTagName('option') as $op) $o[] = $op->getAttribute('value'); if ($o) $fs[$n] = $o[mt_rand(0, count($o) - 1)]; continue; }
            $t = $x->nodeName === 'button' ? ($x->getAttribute('type') ?: 'submit') : strtolower($x->getAttribute('type') ?: 'text');
            if ($t === 'submit') { $bs[] = [$n, $x->getAttribute('value')]; continue; }
            if ($t === 'button' || $t === 'file') continue;
            if (($t === 'radio' || $t === 'checkbox') && isset($fs[$n]) && mt_rand(0, 1)) continue;
            $v = $x->getAttribute('value');
            if ($t === 'checkbox' && mt_rand(0, 2) === 0) continue;
            if ($t === 'number' || $t === 'range') $v = (string)[$v, '1', '0', '-3', '999999', '', 'abc', $x->getAttribute('max')][mt_rand(0, 7)];
            if ($t === 'text' || $x->nodeName === 'textarea') $v = ['', 'Bert', str_repeat('Mö ', 90), "<b>o'</b>"][mt_rand(0, 3)];
            $fs[$n] = $v;
        }
        $out[] = [$to, $fs, $bs];
    }
    return $out;
};
$pick = fn(array $a) => $a[array_rand($a)];
$PAGES = array_values(array_filter(['gnome.php', 'gnome.php?tab=gnome', 'gnome.php?tab=furnish', 'gnome.php?tea=1', 'gnome.php?tab=calling', 'garden.php', 'here.php', 'here.php?mend=1', 'mending.php', 'world.php', 'world.php?tab=gather', 'shops.php', 'town.php', 'town.php?hub=1',
    'workshop.php', 'inventory.php', 'inventory.php?tab=craft', 'jobs.php', 'jobs.php?t=journey', 'jobs.php?t=requests', 'villagers.php', 'book.php', 'puzzlebox.php', 'puzzlepals.php', 'paljobs.php', 'jigsaw.php', 'treehouse.php', 'letters.php', 'landmark.php', 'adventure.php',
    'account.php', 'tailor.php', 'show.php', 'memory.php', 'mushroom.php', 'pest.php', 'worms.php', 'spit.php', 'rainbarrel.php', 'gnomebeds.php', 'marketday.php', 'festival.php', 'catfish.php', 'residential.php', 'mentor.php', 'yard.php', 'arrange.php', 'daily.php', 'door.php', 'crafting.php', 'gather.php', 'back.php'],
    fn($p) => is_file(APP_ROOT . '/' . strtok($p, '?')) && !solo_hide($p)));

$old = [];
$monkey = function (string $name, array $first, ?callable $each = null) use ($req, $forms, $norm, $pick, $PAGES, $N, $only, $uid, &$bad, &$old, &$csrf): void {
    if ($only !== '' && !str_contains($name, $only)) return;
    $bad = []; $done = 0; $at = '/' . $first[0]; $kinds = [];
    for ($i = 0; $i < $N; $i++) {
        if ($each && $i % 15 === 0) $each();
        if ($i < count($first)) $at = '/' . $first[$i]; elseif (mt_rand(0, 3) === 0) $at = '/' . $pick(mt_rand(0, 1) ? $first : $PAGES);
        [$st, $loc, $body] = $req($at);
        for ($k = 0; $loc !== '' && $k < 4; $k++) { $at = $norm($loc, $at) ?? '/gnome.php'; [$st, $loc, $body] = $req($at); }
        if ($loc !== '') { $bad[] = "$at: goes round in circles"; continue; }
        $fs = array_values(array_filter($forms($body, $at), fn($f) => !preg_match('~logout|theme\.php|feedback~', $f[0])));
        $m = mt_rand(0, 9);
        if ($m === 0) { $req('/garden_api.php', ['csrf' => $csrf, 'do' => $pick(['round', 'undo', 'state', 'friend']), 'replant' => $pick(['0', 'same', 'turn']), 'give' => $pick(['', '1', '999'])]); continue; }
        if ($m === 1) {
            $objs = q('SELECT id FROM garden_objects LIMIT 60')->fetchAll(PDO::FETCH_COLUMN);
            $req('/garden_api.php', ['csrf' => $csrf] + $pick([
                ['do' => 'tend', 'tool' => $pick(['plant', 'water', 'harvest', 'compost', 'pick', 'dig']), 'sq' => $pick(['', mt_rand(0, 12) . '-' . mt_rand(0, 9), '99-9', '0-0,1-1,4-6,5-6']), 'item_id' => (string)(q_val('SELECT item_id FROM user_items WHERE user_id = ? AND qty > 0 ORDER BY RANDOM() LIMIT 1', [$uid]) ?: 0)],
                ['do' => 'clear', 'sq' => mt_rand(0, 9) . '-' . mt_rand(0, 9)], ['do' => 'crew', 'role' => $pick(['water', 'x']), 'pal' => 'nobody'],
                ['do' => $pick(['move', 'away']), 'obj' => $objs ? (string)$pick($objs) : '0', 'x' => (string)mt_rand(-1, 30), 'y' => (string)mt_rand(-1, 9), 'rot' => $pick(['0', '90', '7'])],
                ['do' => 'place', 'kind' => $pick(['building', 'decor', 'path', '']), 'ref' => $pick(['coop', 'well', 'heap', 'zzz', '1']), 'x' => (string)mt_rand(0, 9), 'y' => (string)mt_rand(0, 9)]]));
            continue;
        }
        if ($m === 2) { $req('/here.php', ['csrf' => $csrf, 'lid' => (string)(mt_rand(0, 1) ? q_val('SELECT location_id FROM users WHERE id = ?', [$uid]) : q_val('SELECT id FROM locations ORDER BY RANDOM() LIMIT 1')), 'mend_act' => $pick(['clear', 'build', 'stock', 'home', 'find', 'game', 'cheer', 'jar', 'give', 'zzz']), 'opt' => $pick(['0', '1', '2', '50', '-1'])]); continue; }
        if (str_contains($body, 'id="pfjson"')) {
            $D = json_decode(preg_match('~id="pfjson"[^>]*>(.*?)</script>~s', $body, $mm) ? $mm[1] : '', true) ?: [];
            $W = (int)($D['w'] ?? $D['size'][0] ?? 4);
            for ($j = 0; $j < 6; $j++) $req('/adventure.php', ['csrf' => $csrf, 'do' => $pick(['pfb_play', 'pfb_play', 'pfb_play', 'pfb_pass', 'pfb_flip', 'pfb_hint', 'pfb_cells', 'pf_redraw']), 'moves' => mt_rand(0, 4) . ',' . mt_rand(0, $W) . ',' . mt_rand(0, $W), 'hand' => (string)mt_rand(0, 5), 'i' => (string)mt_rand(-1, 5)], ['X-Requested-With: fetch']);
            if (mt_rand(0, 2)) continue;
        }
        if ($m === 3 && $old) $fs = [$pick($old)];   // Back, and press the button on the old page
        if (!$fs) continue;
        [$to, $v, $bs] = $pick($fs);
        if ($bs && ($b = $pick($bs))[0] !== '') $v[$b[0]] = $b[1];
        if (isset($v['csrf'])) $v['csrf'] = $csrf;
        $old[] = [$to, $v, []]; if (count($old) > 40) array_shift($old);
        [$st, $loc] = $req($to, $v); $done++; $kinds[strtok($to, '?') . ':' . ($v['do'] ?? '')] = 1;
        if (mt_rand(0, 2) === 0) [$st, $loc] = $req($to, $v);   // twice
        if ($loc !== '') $at = $norm($loc, $to) ?? '/gnome.php';
    }
    $bad = array_values(array_unique($bad));
    ok("$name: $done forms of " . count($kinds) . ' kinds pressed, nothing broke', !$bad, count($bad) . ":\n     " . implode("\n     ", array_slice($bad, 0, 30)));
    foreach (['here.php', 'garden.php', 'gnome.php', 'adventure.php'] as $p) { [$st, $loc] = $req('/' . $p); if ($st >= 400) ok("$name: $p still opens", false, (string)$st); }
};
$set = function (array $kv) use ($uid): array { foreach ($kv as $k => $v) q("UPDATE users SET $k = ? WHERE id = ?", [$v, $uid]); return rw_app_user($uid); };
$home = (int)rw_app_user($uid)['home_village_id'];
$off = fn() => q("UPDATE expeditions SET status = 'done' WHERE user_id = ? AND status = 'active'", [$uid]);
$goods = function (int $n) use ($uid): void { foreach (q('SELECT id FROM items ORDER BY id')->fetchAll(PDO::FETCH_COLUMN) as $id) q('INSERT INTO user_items (user_id, item_id, qty) VALUES (?, ?, ?) ON CONFLICT DO UPDATE SET qty = ?', [$uid, $id, $n, $n]); };

$monkey('fresh gnome', ['here.php', 'garden.php', 'gnome.php', 'shops.php', 'world.php', 'adventure.php']);
$monkey('no Petals, no energy', ['here.php', 'world.php', 'garden.php', 'shops.php', 'gnome.php?thing=bed', 'workshop.php'], fn() => $set(['coins' => 0, 'energy' => 0, 'tour_step' => 99]));
$rich = function () use ($set): void { $set(['coins' => 90000, 'energy' => 40, 'level' => 40, 'hp' => null]); };
foreach (['NA', 'NWE'] as $c) mend_debug_set($uid, $c, 26, true);
$goods(999);
$monkey('full satchel', ['inventory.php', 'workshop.php', 'here.php', 'shops.php', 'puzzlebox.php', 'jobs.php'], $rich);
$monkey('on the road', ['world.php', 'adventure.php', 'here.php', 'gnome.php?thing=bed'], function () use ($rich, $req, $set, $home, $uid, &$csrf): void {
    $rich();
    if (active_expedition($uid)) return;
    $set(['location_id' => $home]);
    $to = (int)q_val("SELECT id FROM locations WHERE slug = ?", [['v-na-1-2', 'v-na-2-1', 'v-na-3-2'][mt_rand(0, 2)]]);
    $req('/adventure.php', ['csrf' => $csrf] + (mt_rand(0, 1) ? ['do' => 'start', 'dest' => $to, 'dest_auto' => 1] : ['do' => 'explore']));
});
$off(); $set(['location_id' => $home]);
foreach (R5 as $c) mend_debug_set($uid, $c, 26, true);
$monkey('level 100, all lamps lit', ['gnome.php', 'here.php', 'mending.php', 'jobs.php?t=journey', 'garden.php', 'world.php'], fn() => $set(['level' => 100, 'xp' => 99999999, 'coins' => 2000000, 'energy' => 90]));
rw_app_end();
