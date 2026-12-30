<?php
declare(strict_types=1);

/*
 * Garden "Mend the ground": rules behind garden_api.php. (stub: W1-7 makes it real)
 * Every action gives the same reply array, g5_reply() below: ok, msgs, tiles, objs, seeds, energy, petals, glevel, harvest, undo, plots, charm, replant.
 */

/** An empty reply with every key, so a page can read it whatever happened. */
function g5_reply(bool $ok, string $msg = ''): array
{
    return ['ok' => $ok, 'msgs' => $msg === '' ? [] : [['t' => $ok ? 'ok' : 'err', 'text' => $msg]], 'tiles' => [], 'objs' => [], 'seeds' => [], 'energy' => [0, 0], 'petals' => 0,
        'glevel' => [1, 0, 0], 'harvest' => null, 'undo' => false, 'plots' => ['open' => 1, 'next' => null], 'charm' => ['flowers' => 0, 'friend' => null], 'replant' => null];
}

function g5_state(int $uid): array
{
    return g5_reply(false, 'not built yet');
}

/** $tool = plant, water, harvest, compost, pick, dig; $sq = ["x-y", ...]; $itemId = the seed or compost. */
function g5_tend(int $uid, string $tool, array $sq, int $itemId = 0): array
{
    return g5_reply(false, 'not built yet');
}

/** The Morning round. $replant = '0', 'same' or 'turn'. */
function g5_round(int $uid, string $replant = '0'): array
{
    return g5_reply(false, 'not built yet');
}

/** $kind = bed, building, decor, path; $ref = building key or item id. */
function g5_place(int $uid, string $kind, string $ref, int $x, int $y, int $rot = 0, string $shape = ''): array
{
    return g5_reply(false, 'not built yet');
}

/** $id = an object id, or "x-y" for a bed. */
function g5_move(int $uid, string $id, int $x, int $y, int $rot = 0): array
{
    return g5_reply(false, 'not built yet');
}

function g5_away(int $uid, string $id): array
{
    return g5_reply(false, 'not built yet');
}

/** Clear two rubble beds. */
function g5_clear(int $uid, array $sq): array
{
    return g5_reply(false, 'not built yet');
}

function g5_undo(int $uid): array
{
    return g5_reply(false, 'not built yet');
}

/** What a bed (a plot_tiles row) gives and why: [[reason, n], ...]. Preview and harvest both use it. */
function g5_yield(array $tile): array
{
    return [];
}

/** Links a plant would have on this cell of a plot (a plots row): [['to' => "x-y", 'fx' => text], ...]. */
function g5_links(array $plot, int $x, int $y, int $plantId): array
{
    return [];
}
