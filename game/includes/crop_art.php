<?php
declare(strict_types=1);

/* Pictures of growing crops: assets/img/ph/grow-<slug>-<1..4>.png, painted by tools/rework/crop_stage.py. */

/**
 * Path of the picture of a crop at growth stage 1-4 (4 = ripe, with its fruit on), for url(); '' when none is drawn. $slug = the plant's slug.
 * A crop without pictures of its own (one added in the admin) gets the picture of its kind.
 */
function crop_art(string $slug, int $stage): string
{
    static $kinds = null;
    require_once __DIR__ . '/items.php';
    $n = max(1, min(4, $stage));
    $own = ph_path('grow-' . $slug . '-' . $n);
    if ($own !== '') return $own;
    $kinds ??= q('SELECT slug, kind FROM plants')->fetchAll(PDO::FETCH_KEY_PAIR);
    return isset($kinds[$slug]) ? ph_path('stage-' . $kinds[$slug] . '-' . $n) : '';
}

/** The small picture of a region's garden trait (seed cards), for url(); '' for a crop that is at home everywhere. $home = NA, NWE, CA, CB, SA or ALL. */
function crop_trait_art(string $home): string
{
    require_once __DIR__ . '/items.php';
    return ph_path('trait-' . strtolower($home));
}
