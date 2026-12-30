<?php
declare(strict_types=1);

/* The 109 crops of the five regions: home, when they open, sleeps, family. (stub: W1-3 reads data/crops5.txt) */

/** ['home' => ALL|code, 'opens' => start|repair|late, 'order' => int, 'sleeps' => int, 'family' => leaf|root|fruit|healer] of a crop, null if it is not one of them. $slug = the produce slug. */
function crop5(string $slug): ?array
{
    return null;
}

/** May this gnome buy and plant the crop now? */
function crop5_open(int $uid, string $slug): bool
{
    return true;
}

/** What opens a crop that is still closed ("Honeybrook, stocked"), '' when there is nothing to say. */
function crop5_unlock_line(string $slug): string
{
    return '';
}
