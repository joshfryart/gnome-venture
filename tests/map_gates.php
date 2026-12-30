<?php
// Map gates (includes/map_gates.php) in the app: a road into a region whose lamp is still out is a red gate on the world map and on the region maps, and goes when
// the lamp before it is lit; a tunnel without a lantern has its own gate. A gate shows exactly where a walk would be refused.
// (2.9.7 to 3.0.10 this suite tested the Seals of the 14-region world: the app has seals_open 0.)    Run: php tests/map_gates.php
declare(strict_types=1);
require __DIR__ . '/rw_app.php';
$uid = rw_app();
foreach (['maps', 'map_gates', 'here_view', 'map_v2', 'road_kinds', 'adventure', 'mend'] as $f) require_once APP_ROOT . "/includes/$f.php";
rw_load_modules();
$u = fn(): array => q_one('SELECT * FROM users WHERE id = ?', [$uid]);
$ngates = fn(string $html): int => substr_count($html, 'class="mk mgate"');
$R = q('SELECT code, id FROM regions')->fetchAll(PDO::FETCH_KEY_PAIR);
/** The roads with a crossing that road_gate_open() closes, either way. */
$expect = function () use ($uid): array {
    $out = [];
    foreach (q('SELECT id, nodes FROM roads ORDER BY id')->fetchAll() as $rd) {
        $n = array_map('intval', json_decode((string)$rd['nodes'], true) ?: []);
        for ($i = 1; $i < count($n); $i++) {
            [$a, $b] = [(int)q_val('SELECT region_id FROM locations WHERE id = ?', [$n[$i - 1]]), (int)q_val('SELECT region_id FROM locations WHERE id = ?', [$n[$i]])];
            if ($a !== $b && (!road_gate_open($uid, $a, $b) || !road_gate_open($uid, $b, $a))) { $out[] = (int)$rd['id']; break; }
        }
    }
    return $out;
};
ok('the app has the Seals off and Map v2 on', setting('seals_open') === '0' && map_v2_world_on());

echo "== region by region\n";
$last = PHP_INT_MAX;
foreach (array_merge([''], R5) as $lit) {
    if ($lit !== '') mend_debug_set($uid, $lit, 26, true);
    map_gates_flush();
    $want = $expect(); $g = map_world_gates($u()); $got = array_keys($g); sort($want); sort($got);
    $say = $lit === '' ? 'no lamp lit' : "$lit lit";
    ok("$say: the world gates are exactly the closed crossings (" . count($want) . ')', $got === $want, json_encode([$got, $want]));
    $w = world_map_svg($u());
    ok("$say: the world map draws them", $ngates($w) === count($want), (string)$ngates($w));
    ok("$say: every gate says which lamp, no Seal", !$want || (preg_match_all('/aria-label="Closed: [^"]*lamp[^"]*"/', $w) === count($want) && !preg_match('/Seal/', $w)), implode(' | ', array_map(fn($c) => (string)($c['label'] ?? json_encode($c)), $g)));
    ok("$say: no more gates than before", count($want) <= $last && ($lit === '' ? count($want) > 0 : true)); $last = count($want);
}
ok('all five lamps lit: no gate left', $last === 0, (string)$last);

echo "== a tunnel without a lantern\n";
$tuns = array_keys(array_filter(rk_all(), fn($k) => $k['kind'] === 'tunnel'));
$know = function (int $locId) use ($uid): void {
    $l = q_one('SELECT * FROM locations WHERE id = ?', [$locId]);
    foreach (q('SELECT id FROM encyclopedia_entries WHERE unlock_key IN (?, ?)', ['village:' . $l['slug'], 'landmark:' . $l['slug']])->fetchAll(PDO::FETCH_COLUMN) as $e) q('INSERT OR IGNORE INTO user_encyclopedia (user_id, entry_id, unlocked_at) VALUES (?, ?, ?)', [$uid, (int)$e, now()]);
};
$n = 0;
foreach ($tuns as $rid) {
    $tr = q_one('SELECT * FROM routes WHERE id = ?', [$rid]);
    if (!$tr) continue;
    $know((int)$tr['a_id']); $know((int)$tr['b_id']); map_gates_flush();
    $tg = array_values(array_filter(map_tool_gates($u()), fn($t) => $t['route'] === (int)$rid))[0] ?? null;
    $shut = road_closed($u(), $tr, (int)$tr['a_id']);
    if (!$shut) continue;
    $n++;
    $gid = 'data-gid="t' . $rid . '"'; $code = (string)q_val('SELECT r.code FROM locations l JOIN regions r ON r.id = l.region_id WHERE l.id = ?', [(int)$tr['a_id']]);
    ok("tunnel $rid ($code): a gate with a lantern badge and the walk's words on the world map and the region map", $tg && $tg['c']['badge'] === 'lantern' && $tg['c']['why'] === (road_closed($u(), $tr, $tg['on'])['why'] ?? '-')
        && str_contains(world_map_svg($u()), $gid) && str_contains(region_map_block($u(), (int)$R[$code]), $gid), json_encode($tg['c'] ?? $shut));
}
ok('there are tunnels to test', $n > 0, count($tuns) . ' in the road kinds');
$lan = 0; $best = -1;
foreach (q('SELECT id, effects FROM items WHERE effects LIKE ?', ['%"tool":%'])->fetchAll() as $it) { $f = json_decode((string)$it['effects'], true) ?: []; $t = (int)($f['tier'] ?? $f['power'] ?? 1); if (($f['tool'] ?? '') === 'lantern' && $t > $best) [$lan, $best] = [(int)$it['id'], $t]; }
give_item($uid, $lan, 1); map_gates_flush();
ok('with the best lantern every tunnel gate is gone', $lan > 0 && !str_contains(world_map_svg($u()), 'mgate-lantern'));
rw_app_end();
