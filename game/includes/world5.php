<?php
declare(strict_types=1);

/*
 * The world cut to five regions (rework_on). The installer and World v2 lay all fourteen, so every route and place keeps the id its trail map and
 * pictures are filed under; then the nine closed regions are taken out and the five get their levels.
 *
 *   world5_prune()          the cut, once (world5_done): called by first_run.php and, as a safety net, by bootstrap.php
 *   world5_ruins_fix()      the five Great Repairs in ruins, the five mend havens not
 *   world5_place_band()     [lowest, highest] level around a place; world5_floors() the level each place starts at
 *   world5_types()          the pictures that show what the place opens
 *   rwh_boot__world5()      on every page: puts the ruin flags right, and sweeps again after a version change (its import steps bring old rows back)
 */

/** Remove the nine closed regions and set the levels and ruin flags, once. All or nothing; safe to call again. */
function world5_prune(): void
{
    require_once __DIR__ . '/upgrade100.php';
    if (setting('world5_done') === '1' || !upgrade_lock(5000)) return;
    setting('__reload__');
    if (setting('world5_done') === '1' || setting('world_v2_done') !== '1' || setting('creatures_v2_done') !== '1') return;   // World v2 first, or its places never come
    world5_transaction(true);
}

/** The cut, the levels and the flags in one transaction. $first: also close the matter (world5_done, the last write). */
function world5_transaction(bool $first): void
{
    $db = db();
    $db->beginTransaction();
    try {
        world5_sweep();
        world5_levels();
        world5_ruins_fix();
        world5_types();
        set_setting('world5_swept', APP_VERSION);
        if ($first) set_setting('world5_done', '1');
        $db->commit();
    } catch (Throwable $e) {
        $db->rollBack();
        setting('__reload__');
        throw $e;
    }
    setting('__reload__');
}

/** Boot hook, every page: two settings are read, nothing more, unless something has to be put right. */
function rwh_boot__world5(mixed $value): mixed
{
    if (setting('world5_done') !== '1') return $value;
    if (setting('world5_swept') !== APP_VERSION) {
        require_once __DIR__ . '/upgrade100.php';
        if (upgrade_lock(5000)) world5_transaction(false);
    } elseif (setting('world5_ruins') !== '1') world5_ruins_fix();
    if (setting('world5_quake') !== '1') world5_quake_words();
    return $value;
}

// ======================= The cut =======================

/** code => gnomish name of the closed regions, from data/regions.txt: some tables know a region by its name only, and the names must be known after the rows are gone. */
function world5_closed(): array
{
    require_once __DIR__ . '/catalog.php';
    $out = [];
    foreach (catalog_lines('regions.txt') as $r) if (count($r) > 1 && !isset(R5_FLOOR[$r[0]])) $out[$r[0]] = $r[1];
    return $out;
}

/** Numbers or words as an SQL list; an empty one matches nothing. */
function world5_in(array $vals): string
{
    return '(' . ($vals ? implode(',', array_map(fn($v) => is_int($v) ? (string)$v : db()->quote((string)$v), $vals)) : 'NULL') . ')';
}

/** First column of a query, as numbers. */
function world5_ids(string $sql): array
{
    return array_map('intval', q($sql)->fetchAll(PDO::FETCH_COLUMN));
}

/** Everything that belongs to a closed region goes. No table has foreign keys, so what hangs on a row goes before the row. Finds nothing to do the second time. */
function world5_sweep(): void
{
    $closed = world5_closed();
    $codes = world5_in(array_keys($closed));
    $names = world5_in(array_values($closed));
    $regions = world5_in(world5_ids("SELECT id FROM regions WHERE code IN $codes"));
    $gone = world5_ids("SELECT id FROM locations WHERE region_id IN $regions");
    $places = world5_in($gone);
    $shops = world5_in(world5_ids("SELECT id FROM shops WHERE location_id IN $places OR shop_type = 'pets'"));   // the pet shops close with the rest: nobody can reach most of them
    $spots = world5_in(world5_ids("SELECT id FROM town_spots WHERE region IN $names"));

    world5_cut_roads($gone);
    q("DELETE FROM routes WHERE a_id IN $places OR b_id IN $places");

    // people of closed towns and the keepers of the pet shops: out of play (the travellers have no home and walk on)
    q("UPDATE npcs SET active = 0 WHERE home_location_id IN $places OR id IN (SELECT npc_id FROM npc_schedules WHERE shop_id IN $shops)");

    q("DELETE FROM town_actions WHERE spot_id IN $spots");
    q("DELETE FROM town_spots WHERE id IN $spots");
    q("DELETE FROM town_lore WHERE region IN $names");
    q("DELETE FROM shop_stock WHERE shop_id IN $shops");
    q("DELETE FROM npc_schedules WHERE location_id IN $places OR shop_id IN $shops OR spot_id IN $spots");
    q("DELETE FROM shops WHERE id IN $shops");
    q("DELETE FROM stop_folk WHERE location_id IN $places");
    q("DELETE FROM quest_tasks WHERE chapter_id IN (SELECT id FROM quest_chapters WHERE engine = 0 OR region_id IN $regions)");
    q("DELETE FROM quest_chapters WHERE engine = 0 OR region_id IN $regions");   // the old chapters of kept regions too: one of them locks the Sugar Shack
    q("DELETE FROM plant_regions WHERE region_id IN $regions");

    $keys = [];
    foreach (q("SELECT slug, kind FROM locations WHERE region_id IN $regions")->fetchAll() as $l) $keys[] = ($l['kind'] === 'village' ? 'village:' : 'landmark:') . $l['slug'];
    foreach (array_keys($closed) as $c) array_push($keys, 'region:' . strtolower($c), 'lore:' . strtolower($c));
    q('DELETE FROM encyclopedia_entries WHERE unlock_key IN ' . world5_in($keys));
    foreach (array_keys($closed) as $c) q('DELETE FROM almanac_milestones WHERE unlock_key LIKE ?', ['region:' . strtolower($c) . ':%']);
    q("DELETE FROM landmarks WHERE region_id IN $regions");
    q("DELETE FROM locations WHERE id IN $places");
    q("DELETE FROM zones WHERE region_id IN $regions");
    q("DELETE FROM regions WHERE code IN $codes");

    // the stamp passport: no page for a closed region, no prize for more stops than there are
    q("DELETE FROM stop_sets WHERE scope = 'region' AND target IN $codes");
    q("UPDATE stop_sets SET need = (SELECT COUNT(*) FROM locations l JOIN regions g ON g.id = l.region_id WHERE g.code = stop_sets.target AND l.kind = 'village') WHERE scope = 'region'");   // every village, not only the few on the road
    q("UPDATE stop_sets SET active = 0 WHERE scope = 'total' AND need > (SELECT COUNT(*) FROM locations WHERE kind = 'village')");
}

/** Roads into closed country stop at their last kept village and take its name, as the road to Clovercove did; under two stops there is no road. $gone = ids of closed places. */
function world5_cut_roads(array $gone): void
{
    $gone = array_flip($gone);
    foreach (q('SELECT * FROM roads')->fetchAll() as $rd) {
        $nodes = array_map('intval', json_decode((string)$rd['nodes'], true) ?: []);
        $kept = array_values(array_filter($nodes, fn($id) => !isset($gone[$id])));
        if (count($kept) === count($nodes)) continue;
        if (count($kept) < 2) { q('DELETE FROM roads WHERE id = ?', [$rd['id']]); continue; }
        if (isset($gone[$nodes[0]])) $kept = array_reverse($kept);   // the kept town first
        $end = (int)end($kept);
        $from = q_val('SELECT g.gnomish_name FROM locations l JOIN regions g ON g.id = l.region_id WHERE l.id = ?', [$kept[0]]);
        q('UPDATE roads SET nodes = ?, a_town = ?, b_town = ?, name = ? WHERE id = ?',
            [json_encode($kept), $kept[0], $end, $from . ' – ' . q_val('SELECT name FROM locations WHERE id = ?', [$end]), $rd['id']]);
    }
}

// ======================= Levels =======================

/** What the level of a place hangs on: location id => [region code, zone number (0 in town), 'town' | 'lair' | 'delve' | '' ]. The hub's places have none. */
function world5_places(): array
{
    $out = [];
    foreach (q('SELECT l.id, l.kind, g.code, z.zone_num, (SELECT MIN(m.kind) FROM landmarks m WHERE m.location_id = l.id) AS lm_kind
                FROM locations l JOIN regions g ON g.id = l.region_id LEFT JOIN zones z ON z.id = l.zone_id')->fetchAll() as $l) {
        $kind = $l['zone_num'] === null ? 'town' : (string)($l['lm_kind'] ?? '');
        $out[(int)$l['id']] = [(string)$l['code'], (int)$l['zone_num'], in_array($kind, ['town', 'lair', 'delve'], true) ? $kind : ''];
    }
    return $out;
}

/** [lowest, highest] level on the way to a place (a row of world5_places()): its zone's band; a delve from its own level up; a lair two either side of the region's top. */
function world5_place_band(array $place): array
{
    [$code, $zone, $kind] = $place;
    $floor = rw_zone_band($code, 1)[0];
    return match ($kind) {
        'lair' => [$floor + 17, $floor + 21],
        'delve' => [$floor + 12, $floor + 14],
        'town' => rw_zone_band($code, 1),
        default => rw_zone_band($code, $zone),
    };
}

/** location id => the level a place starts at: the bottom of its zone, a town the region's floor, a lair the region's top. */
function world5_floors(): array
{
    return array_map(fn($p) => $p[2] === 'lair' ? rw_zone_band($p[0], 1)[0] + 19 : world5_place_band($p)[0], world5_places());
}

/** Levels and play order of the five regions, every path at the level of its harder end, and the five lair guardians at their region's top. */
function world5_levels(): void
{
    require_once __DIR__ . '/world_v2.php';
    foreach (R5_FLOOR as $code => $floor) q('UPDATE regions SET min_level = ?, sort_order = ? WHERE code = ?', [$floor, rw_tier($code), $code]);
    $places = world5_places();
    foreach (q('SELECT id, a_id, b_id FROM routes')->fetchAll() as $r) {
        $bands = array_map('world5_place_band', array_values(array_filter([$places[(int)$r['b_id']] ?? null, $places[(int)$r['a_id']] ?? null])));
        if (!$bands) continue;
        [$lo, $hi] = isset($bands[1]) && $bands[1][0] > $bands[0][0] ? $bands[1] : $bands[0];
        q('UPDATE routes SET level = ?, min_level = ?, max_level = ? WHERE id = ?', [$lo, $lo, $hi, $r['id']]);
    }
    foreach (R5_BOSS as $code => $slug) world_v2_lair_boss_level($slug, R5_FLOOR[$code] + 19);
}

// ======================= Pictures =======================

/** Villages drawn as something else than data/stop_perks.txt says, so that the picture shows what the Build opens (R5_SERVICE) and still fits the text of the repair. */
const WORLD5_TYPES = [
    'v-na-1-1' => 'herb',       // the seed shelf: a cottage with a hole in its roof, and seed beds
    'v-na-1-2' => 'inn',
    'v-na-2-1' => 'workshop',
    'v-ca-1-1' => 'market',     // a seed shelf beside the bread
    'v-sa-1-1' => 'camp',       // a seed shelf beside the grill
];

function world5_types(): void
{
    require_once __DIR__ . '/stop_marks.php';
    require_once __DIR__ . '/stop_art.php';
    stop_art_types_sync();   // first: it would put the file's types back on a later page
    foreach (WORLD5_TYPES as $slug => $type) q('UPDATE locations SET stop_type = ? WHERE slug = ?', [$type, $slug]);
}

// ======================= The Big Quake =======================

/** A save from before the calamity was called the Big Quake: its stored lore, chapters and Almanac pages get the new name. Once. */
function world5_quake_words(): void
{
    foreach (['town_lore' => ['text'], 'encyclopedia_entries' => ['body'], 'quest_chapters' => ['intro', 'outro']] as $t => $cols) foreach ($cols as $c)
        q("UPDATE $t SET $c = REPLACE(REPLACE(REPLACE($c, 'The ground shrugged on bath night.', 'The Big Quake came on bath night.'), 'Big Shrug', 'Big Quake'), 'the Shrug', 'the Quake') WHERE $c LIKE '%shrug%'");
    set_setting('world5_quake', '1');
}

// ======================= Ruins =======================

/** The five Great Repairs in ruins, the five mend havens not: whatever the flags were. */
function world5_ruins_fix(): void
{
    foreach (R5_GREAT as $code => $name) world5_ruin($code, $name, 1);
    foreach (R5_MEND as $code => [, $haven]) world5_ruin($code, $haven, 0);
    set_setting('ruins_assigned', '1');   // or ensure_ruins() rolls its own
    set_setting('repair_min_level', '1');
    set_setting('world5_ruins', '1');
    setting('__reload__');
}

function world5_ruin(string $code, string $name, int $ruined): void
{
    q('UPDATE landmarks SET ruined = ? WHERE name = ? AND region_id = (SELECT id FROM regions WHERE code = ?)', [$ruined, $name, $code]);
}
