<?php
// Every row of LEVEL_UNLOCKS keeps its promise: the thing it names is shut one level before and open at its level. A row that nothing reads fails here: wire it, or take it off the table.
//   gvtest <checkout> lint5_levels.php        (tests/levels5.php looks at the curve and the words, this one at the wires)
declare(strict_types=1);
require __DIR__ . '/rw_app.php';
$uid = rw_app();
foreach (['adventure', 'breeding110', 'folk5_view', 'game_clock', 'pal_crew', 'pal_jobs', 'pfdeck', 'pfight', 'pfight_game', 'place_unlocks', 'puzzle_pals', 'road_kinds'] as $f) require_once APP_ROOT . "/includes/$f.php";
rw_load_modules();
$_SESSION = [];
$at = function (int $lv, array $kv = []) use ($uid): array {   // the gnome at a level
    q('UPDATE users SET level = ?, xp = ?, calling = NULL WHERE id = ?', [$lv, xp_for_level($lv), $uid]);
    return $kv + rw_app_user($uid);
};
if (!q_val('SELECT 1 FROM pf_learn WHERE user_id = ?', [$uid])) db_insert('pf_learn', ['user_id' => $uid, 'fights' => 99, 'stage' => 0]);   // the first fights have gentler rules of their own
$meal = q_one("SELECT * FROM items WHERE slug = 'garden-vegetable-soup'");
$home = q_one("SELECT * FROM locations WHERE slug = 'v-na-1-1'");
$next = (int)q_val("SELECT id FROM locations WHERE slug = 'v-na-1-2'");
$nap = function (array $u, int $taken): int { q('UPDATE users SET nap_day = ?, nap_count = ? WHERE id = ?', [(int)$u['game_day'], $taken, $u['id']]); return gclock_nap_pct(rw_app_user((int)$u['id'])); };

// key => what it changes, read through the game's own function
$wire = [
    'folk_need' => fn(array $u) => str_contains(folk_need_html($u, 'NA'), 'At level 3'),
    'thornburst' => fn(array $u) => empty(pf_stage_cfg(pf_stage($u))['nothorn']),
    'calling1' => fn(array $u) => choose_calling($u, 'thornblade')[0],
    'calling2' => fn(array $u) => calling_tier(['calling' => 'thornblade', 'calling_qt' => 2] + $u),
    'calling3' => fn(array $u) => calling_tier(['calling' => 'thornblade', 'calling_qt' => 2] + $u),
    'belt' => fn(array $u) => pfd_belt_slots($u),
    'larder' => fn(array $u) => pfd_slots((int)$u['level'])['larder'],
    'keepsake' => fn(array $u) => pfd_slots((int)$u['level'])['keeps'],
    'deck' => fn(array $u) => pfd_deck_max((int)$u['level']),
    'rank_token' => fn(array $u) => pfd_tokens_left($u),
    'polish_offer' => fn(array $u) => pfd_offer_cap($u),
    'pals2' => fn(array $u) => ppal_party_max($u),
    'crew' => fn(array $u) => pcrew_max($u),
    'pal_jobs' => fn(array $u) => pj_open($u),
    'pal_jobs_more' => fn(array $u) => pj_max_away(),
    'hybrids' => fn(array $u) => (int)$u['level'] >= breeding110_min_level(),
    'hybrid_chance' => fn(array $u) => breeding110_chance_rw((int)$u['id']),
    'energy_food' => fn(array $u) => gclock_food_energy(['max_energy' => 100] + $u, $meal, 10) / max_energy($u),
    'nap_better' => fn(array $u) => $nap($u, 0),
    'nap_full' => fn(array $u) => $nap($u, 1),
    'sleep_anywhere' => fn(array $u) => gclock_rough_pct($u),
    'stat_cap' => fn(array $u) => stat_cap($u),
    'walk_fast' => fn(array $u) => walk_mark_pct($u, (int)$home['id'], $next, 0),
    'travel_free' => fn(array $u) => travel_is_free($u, (int)$home['region_id']),
    'rare_drops' => fn(array $u) => creature_drop_chance($u, ['chance' => 1]),
    'gold_drops' => function (array $u): bool { for ($i = 0; $i < 400; $i++) if (gold_drop($u)) return true; return false; },
];
$perks = function (array $u): array {   // every calling's perks at this level
    $o = [];
    foreach (CALLINGS as $c => $_) foreach (CALLING_TIERS[$c][3] as $perk => $_v) $o[] = calling_perk(['calling' => $c, 'calling_qt' => 2] + $u, $perk);
    return $o;
};
foreach (['calling2_perk2', 'calling3_perk2', 'calling3_perk3'] as $k) $wire[$k] = $perks;
$advice = '/^(zone|delve|lair|region):(' . implode('|', R5) . ')(:[2-4])?$/';   // they say what suits the gnome; the lamps open the doors

echo "== every row is wired\n";
$loose = $dead = [];
$n = 0;
foreach (LEVEL_UNLOCKS as $lv => $rows) foreach ($rows as [$key, $text]) {
    [$kind, $ref] = explode(':', $key, 2) + [1 => ''];
    if (preg_match($advice, $key)) continue;
    $n++;
    $read = match ($kind) {
        'stat_point' => fn(array $u) => (int)$u['level'] < 2 ? 0 : (int)setting('stat_points_per_level'),
        'knack' => fn(array $u) => pfd_owned($u, $ref) !== null,
        'knack2' => fn(array $u) => array_map(fn(array $p) => pfd_second($p, (int)$u['level']), array_values($ref === 'all' ? pfd_catalog() : [pfd_catalog()[$ref]])),
        'title' => fn(array $u) => level_trim($u),
        'finale' => null,
        default => $wire[$key] ?? null,
    };
    if ($key === 'finale') { if (R5_FLOOR['SA'] + 19 !== $lv) $dead[] = "$lv $key"; continue; }   // a promise, kept by the last lamp (tests/journey_v2.sh)
    if (!$read) { $loose[] = "$lv $key"; continue; }
    if ($read($at($lv - 1)) == $read($at($lv))) $dead[] = "$lv $key";
}
ok("each of the $n rows has something that reads it", !$loose, implode(', ', $loose));
ok('each changes something at its own level, not a level before', !$dead, implode(', ', $dead));

echo "== and nothing else is gated by a level the table does not tell\n";
$bad = [];
foreach (pfd_catalog() as $k => $p) if ($p['src'] === 'knack' && (int)$p['ref'] > 1 && (level_of('knack:' . $k)[0] ?? 0) !== (int)$p['ref']) $bad[] = $k . ' ' . $p['ref'];
ok('every knack piece stands in the table, at the level its file says', !$bad, implode(', ', $bad));
$bad = [];
foreach (LEVEL_TITLES as $lv => [$title]) if (!str_contains(implode(' ', array_column(LEVEL_UNLOCKS[$lv], 1)), $title)) $bad[] = $title;
ok('every title is told', !$bad, implode(', ', $bad));
$bad = [];
foreach (R5 as $code) {   // advice says the true levels
    foreach ([2, 3, 4] as $z) if (!in_array("zone:$code:$z", array_column(LEVEL_UNLOCKS[R5_FLOOR[$code] + 5 * ($z - 1)], 0), true)) $bad[] = "zone:$code:$z";
    if (level_of('lair:' . $code) !== [(int)q_val('SELECT level FROM creatures WHERE slug = ?', [R5_BOSS[$code]])]) $bad[] = 'lair:' . $code;
}
ok('zones and lairs are named at the level of the place', !$bad, implode(', ', $bad));
rw_app_end();
