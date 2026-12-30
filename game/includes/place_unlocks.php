<?php
declare(strict_types=1);

/* What each mended step opens. (stub: W2-2 reads data/place_unlocks.txt) */

/** First in the mend_step chain. $unlocks = [[kind, ref, line], ...]; $loc = the locations row; $key = clear, build, stock, home (or a region event). */
function rwh_mend_step__place_unlocks(array $unlocks, int $uid, array $loc, string $key): array
{
    return $unlocks;
}

/** Does the gnome have the lamp power of this region? */
function lamp_power(int $uid, string $code): bool
{
    return false;
}

/** Is a shelf, tool tier, service or road open for this gnome? */
function place_open(int $uid, string $kind, string $ref): bool
{
    return true;
}
