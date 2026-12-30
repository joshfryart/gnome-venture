<?php
declare(strict_types=1);

/* Pictures of growing crops. (stub: W2-6 gives each crop its own) */

/** Path of the picture of a crop at growth stage 1-4, for url(); '' when none is drawn. $slug = the plant's slug. Today: the picture of its kind. */
function crop_art(string $slug, int $stage): string
{
    static $kinds = null;
    $kinds ??= q('SELECT slug, kind FROM plants')->fetchAll(PDO::FETCH_KEY_PAIR);
    require_once __DIR__ . '/items.php';
    return isset($kinds[$slug]) ? ph_path('stage-' . $kinds[$slug] . '-' . max(1, min(4, $stage))) : '';
}
