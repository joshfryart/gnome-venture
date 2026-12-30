<?php
// Lamps two to five, played by hand: every step of Mistmoor, Maizehollow, the Isles and the Reaches through mend_do(), as the mend sheet does it.
// Usage: php tests/lamps25.php
//   Goods, meals and Petals are given; nothing else is: fights are won with win_fight(), a barrel is turned, a stop's game is played until it is won,
//   work blocks take the energy of a gnome of that level and days pass by game_sleep(). The first lamp is lit by mend_debug_set() (tests/mend.php plays it).
declare(strict_types=1);
require __DIR__ . '/rw_app.php';
$uid = rw_app();
mend_load();
foreach (['road_kinds', 'closed_roads', 'world', 'adventure', 'world_v2', 'game_clock', 'pz_barrel'] as $f) if (is_file(APP_ROOT . "/includes/$f.php")) require_once APP_ROOT . "/includes/$f.php";

$val = fn(string $c) => q_val("SELECT $c FROM users WHERE id = ?", [$uid]);
$stand = fn(array $l) => q('UPDATE users SET location_id = ?, location = ? WHERE id = ?', [$l['id'], $l['region'], $uid]);
$say = fn(array $r): string => implode(' / ', $r['msgs']);
$do = fn(array $l, string $act, int $opt = 0): array => mend_do(rw_app_user($uid), (int)$l['id'], $act, $opt);
$level = fn(int $L) => q('UPDATE users SET level = ?, xp = ? WHERE id = ?', [$L, xp_for_level($L), $uid]);
$give = function (array $needs) use ($uid): void {
    foreach ($needs as [$slug, $n]) {
        $real = ['fine' => 'pine-resin', 'rare' => 'morel', 'built' => 'building-stone'][$slug] ?? (in_array($slug, ['meal', 'supper'], true)
            ? (string)q_val("SELECT i.slug FROM items i JOIN recipes r ON r.output_item_id = i.id WHERE i.edible = 1 AND r.category = 'cooking' AND r.tier = 'meal' LIMIT 1") : $slug);
        give_item($uid, item_id_by_slug($real), $n);
    }
};
$days = 0;
$sleep = function () use ($uid, &$days): void {
    $d = (int)rw_app_user($uid)['game_day'];
    game_sleep($uid);
    if ((int)rw_app_user($uid)['game_day'] === $d) { ok('sleep brings the next day', false); exit(1); }
    $days++;
};
/** The fight a step has started is won; the next page settles the step. */
$fight = function () use ($uid): ?array {
    $exp = active_expedition($uid);
    win_fight(rw_app_user($uid), $exp, encounter_creature(json_decode((string)$exp['encounter'], true)), false);
    $exp['encounter'] = null; save_exp($exp);
    return mend_try_settle($uid);
};
/** One step to its end, whatever its kind asks. Returns '' or what went wrong. */
$step = function (array $l, string $key) use ($uid, $do, $stand, $say, $give, $fight, $sleep, $val): string {
    for ($try = 0; $try < 40; $try++) {
        $s = mend_state($uid, (int)$l['id'])['steps'][$key] ?? null;
        if (!$s) return 'not open';
        if (in_array($key, ['clear', 'build'], true)) {
            if (mend_blocks_left($uid) < 1 || (int)$val('energy') < game_energy_cost(rw_app_user($uid), $s['energy'])) { $sleep(); continue; }
            $stand($l);
            $give($s['needs']);
            $r = $do($l, 'work');
        } elseif ($key === 'stock') {
            $stand($l); $give($s['needs']);
            $r = $do($l, 'bring', 3);
        } else {
            if ($s['kind']['kind'] === 'game' && $s['kind']['state'] === 0) {
                $stand($l);
                $r = $do($l, 'game');
                if (!$r['ok']) $sleep();   // once a day
                continue;
            }
            $stand(mend_home($l)['to']); $give($s['needs']);
            $r = $do($l, 'bring', 4);
        }
        if (!$r['ok']) return $say($r);
        if ($r['go'] === 'adventure.php') $r = $fight() ?? $r;
        elseif (str_starts_with($r['go'], 'rainbarrel')) {
            [, $tok] = pz_barrel_start(rw_app_user($uid), 'practice', 5);
            q("UPDATE puzzle_runs SET status = 'done' WHERE token = ?", [$tok]);
            $r = mend_try_settle($uid) ?? $r;
        }
        if ($r['step'] === $key) return $key === 'home' && !$r['door'] ? 'nobody spoke at the door' : '';
    }
    return "$key never ends: " . $say($r ?? ['msgs' => []]);
};

mend_debug_set($uid, 'NA', 26, true);
foreach (array_slice(R5, 1) as $n => $code) {
    echo "== $code\n";
    $floor = R5_FLOOR[$code];
    $level($floor);
    q('UPDATE users SET coins = 500000 WHERE id = ?', [$uid]);
    $places = mend_places_of($code); $bad = []; $from = $days;
    ok('its gate is open, the next one is not', region_gate_open($uid, seal_region_id($code)) && ($n === 3 || !region_gate_open($uid, seal_region_id(R5[$n + 2]))));
    ok('nobody is mended yet', mend_region_steps($uid, $code) === 0 && !lamp_power($uid, $code));
    $great = q_one('SELECT * FROM locations WHERE id = ?', [mend_great_lm($code)['location_id']]);
    $early = null; $i = 0;
    // two passes, so that several places are in work at once: Clear and Build everywhere, then the shelves and the way home, from the other end
    foreach ([$places, array_reverse($places, true)] as $pass => $list) foreach ($list as $l) {
        foreach ($pass === 0 ? ['clear', 'build'] : (mend_place($l)['kind'] === 'haven' ? [] : ($i++ % 2 ? ['home', 'stock'] : ['stock', 'home'])) as $key) {
            if (($why = $step($l, $key)) !== '') $bad[] = "$l[name] $key: $why";
            $level(min($floor + 19, $floor + intdiv(mend_region_steps($uid, $code) * 3, 4)));
            if (mend_region_pct($uid, $code) < 70) $early = mend_great_open($uid, $code);
        }
    }
    ok('26 steps by hand', !$bad && mend_region_steps($uid, $code) === 26 && mend_region_pct($uid, $code) === 100, implode(' | ', $bad));
    ok('the Great Repair waited for 70%', $early === false && mend_great_open($uid, $code));
    $stand($great); $said = []; $stages = [];
    for ($k = 0; $k < 60 && !mend_lamp_lit($uid, $code); $k++) {
        $st = mend_state($uid, (int)$great['id'])['next'];
        $stages[$st['stage']] = true;
        if ($st['jar'][0] < $st['jar'][1]) $r = $do($great, 'jar', $st['jar'][1]);
        elseif ($st['block']) {
            if (mend_blocks_left($uid) < 1 || (int)$val('energy') < game_energy_cost(rw_app_user($uid), mend_energy($code))) { $sleep(); continue; }
            $r = $do($great, 'work');
        } else { $give($st['needs']); $r = $do($great, 'bring'); }
        if (!$r['ok']) { $said[] = "stage $st[stage]: " . $say($r); break; }
    }
    ok('four stages, and the lamp is lit', mend_lamp_lit($uid, $code) && array_keys($stages) === [1, 2, 3, 4], implode(' | ', $said));
    $kinds = array_column($r['unlocks'] ?? [], 0);
    ok('the result names the power' . ($n < 3 ? ', the new road' : '') . ' and the pal', in_array('power', $kinds, true) && in_array('pal', $kinds, true) && ($n === 3 || in_array('road', $kinds, true)), json_encode($kinds));
    ok('its power works', lamp_power($uid, $code));
    if ($n < 3) ok('the next gate is open', region_gate_open($uid, seal_region_id(R5[$n + 2])));
    echo '     ' . ($days - $from) . " sleeps with goods in hand\n";
}

echo "== the end\n";
ok('five lamps', count(array_filter(R5, fn($c) => mend_lamp_lit($uid, $c))) === 5);
require_once APP_ROOT . '/includes/folk5_view.php';
ok('every chair at the Long Table is taken, yours too', long_table_count($uid) === 36, (string)long_table_count($uid));
ok('no work is left anywhere', !array_filter(R5, fn($c) => array_filter(mend_places_of($c), fn($l) => mend_state($uid, (int)$l['id'])['open'] !== [])));
rw_app_end();
