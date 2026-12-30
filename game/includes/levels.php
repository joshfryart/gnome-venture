<?php
declare(strict_types=1);

/*
 * Levels 1-100: the XP curve, XP as a share of a level, and what each level opens. (stub: W1-5 fills LEVEL_UNLOCKS and the two gate tests)
 * level_has() and level_count() are the only gate tests: ask for a key, never for a number.
 */

/** level => [[key, text], ...] */
const LEVEL_UNLOCKS = [];

/** XP needed to go from level $L to $L + 1. */
function xp_step(int $L): int
{
    $L = max(1, $L);
    return (int)setting('xp_curve_base') + (int)setting('xp_curve_line') * $L + (int)setting('xp_curve_square') * $L * $L;
}

/** A share of one level's XP at level $L: share_xp(0.08, 12). At least 1. */
function share_xp(float $share, int $L): int
{
    return $share <= 0 ? 0 : max(1, (int)round($share * xp_step($L)));
}

/** Rows of LEVEL_UNLOCKS for the levels above $a up to $b: [level => [[key, text], ...]]. */
function level_unlocks_between(int $a, int $b): array
{
    return array_filter(LEVEL_UNLOCKS, fn(int $lv): bool => $lv > $a && $lv <= $b, ARRAY_FILTER_USE_KEY);
}

/** Has this gnome reached the level that opens $key? */
function level_has(array $u, string $key): bool
{
    return true;
}

/** How many times the gnome's levels so far have opened $key (extra slots and the like). */
function level_count(array $u, string $key): int
{
    return 0;
}
