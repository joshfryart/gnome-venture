<?php
declare(strict_types=1);

/*
 * Mend a place: Clear, Build, Stock, Bring them home. (stub: W1-9 makes it real; names, parameters and answers stay as they are)
 *
 * One record = named keys; a list of rows = plain rows in the order given:
 *   needs   [[slug, qty, have, where], ...]
 *   unlocks [[kind, ref, line], ...]      kind: crop, shop, road, travel, piece, pal, folk, recipe, bed, page, perk, power, way
 * In the stub only the Maplewold is open, nothing is mended and no lamp is lit.
 */

/** A row of locations => ['code', 'kind' => village|haven|great, 'steps' => 4|2|4, 'order' => 1..6 (0 for a haven or Great Repair)], or null for a place that is not mended. */
function mend_place(array $loc): ?array
{
    $slug = (string)($loc['slug'] ?? ''); $name = (string)($loc['name'] ?? '');
    foreach (R5_MEND as $code => [$villages, $haven]) {
        $i = array_search($slug, $villages, true);
        if ($i !== false) return ['code' => $code, 'kind' => 'village', 'steps' => 4, 'order' => $i + 1];
        if ($name === $haven) return ['code' => $code, 'kind' => 'haven', 'steps' => 2, 'order' => 0];
        if ($name === R5_GREAT[$code]) return ['code' => $code, 'kind' => 'great', 'steps' => 4, 'order' => 0];
    }
    return null;
}

/**
 * ['done' => steps done, 'of' => steps, 'next' => null or ['key' => clear|build|stock|home, 'needs' => rows, 'petals' => int, 'energy' => int, 'block' => bool, 'opens' => [line, ...]],
 *  'open' => [keys that may be done now], 'finished' => bool]
 */
function mend_state(int $uid, int $locId): array
{
    $loc = q_one('SELECT * FROM locations WHERE id = ?', [$locId]);
    $p = $loc ? mend_place($loc) : null;
    if (!$p) return ['done' => 0, 'of' => 0, 'next' => null, 'open' => [], 'finished' => false];
    return ['done' => 0, 'of' => $p['steps'], 'next' => ['key' => 'clear', 'needs' => [], 'petals' => 0, 'energy' => (int)rw_by_region('mend_energy', $p['code']), 'block' => true, 'opens' => []],
        'open' => mend_region_open($uid, $p['code']) ? ['clear'] : [], 'finished' => false];
}

/** $act = bring (hand in goods), work (a work block; $opt = the approach), jar ($opt = Petals). ['ok', 'msgs' => [text], 'step' => key, 'xp' => int, 'unlocks' => rows, 'door' => line|null] */
function mend_do(array $u, int $locId, string $act, int $opt = 0): array
{
    return ['ok' => false, 'msgs' => ['Nobody has started here yet.'], 'step' => '', 'xp' => 0, 'unlocks' => [], 'door' => null];
}

/** Mended % of a region, 0-100: the one number shown everywhere. */
function mend_region_pct(int $uid, string $code): int
{
    return 0;
}

/** May the Great Repair of the region start (70%)? */
function mend_great_open(int $uid, string $code): bool
{
    return false;
}

/** Start the Great Repair, or give the one that is open: a landmark_repairs row, [] when it may not start. */
function mend_great_start(array $u, string $code): array
{
    return [];
}

/** Is the region's lamp lit? */
function mend_lamp_lit(int $uid, string $code): bool
{
    return false;
}

/** May the gnome go to the region? The first always, the next when the lamp before it is lit. */
function mend_region_open(int $uid, string $code): bool
{
    return $code === R5[0];
}

/** Work blocks left this game day. */
function mend_blocks_left(int $uid): int
{
    return max(0, (int)setting('mend_blocks_day'));
}

/** What mending does differently in this region; [] = plain rules. */
function mend_twist(string $code): array
{
    return [];
}

/** Command line only, for tests: $steps steps of the region done, the lamp lit or not. */
function mend_debug_set(int $uid, string $code, int $steps, bool $lamp = false): void
{
}
