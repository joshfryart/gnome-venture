<?php
declare(strict_types=1);
/**
 * Rest-stop picture looks. A stop's picture is chosen by its TYPE, its LANDSCAPE and a regional building STYLE:
 *   scenes/here-stop-<type>-<landscape>_<style>.png (+ a layout key of the same name in here_layouts.json).
 * This file maps a region code (regions.code) to the style. A region with no entry (or a style with no picture) falls back to another look of the
 * same type + landscape, then stop-<type>-<landscape>, stop-<type>, stop-<landscape>, stop, generic (here_layout_find).
 * Looks drawn: grassland_maplewold for market, mill, shrine, jetty, herb, workshop, orchard, tower, camp (2.7.01, art-2701-batch3/stops/opus3) and inn, ferry,
 * spring (2.7.01 step 2, art-2701-batch4/stops/opus3): all 12 types; desert_adobe for all 12 types. Also all 12 types for forest_pinewood, mountain_granite, coast_driftwood,
 * island_palm, wetland_reed, tundra_frost and rainforest_canopy (aseprite-source/v3/art-<landscape>-stops). Every landscape now has exactly one look per type, so they are
 * picked by the landscape alone (here_layout_find falls back to any look of the type + landscape); the region map below only matters if a landscape gets a second look.
 * The four regions beyond the first have their own country, colours and houses on top (mistmoor: Europe's moor, heather and slate; maizehollow: Mexico's volcano,
 * maize and paper flags; sunsprinkle: the Caribbean's palms and turquoise; rainroot: the Andes' snow peaks and terraces). They are painted by
 * tools/stop_states/regions/build.py for the types a region needs, with -ruin and -work twins, and use the layout of the look they are painted from, so they
 * have no line in here_layouts.json. A type or landscape not painted for a region shows the shared look.
 * Adding a look = draw it (aseprite-source/v3/here-gate/pilot-market.lua takes pal=<landscape>_<style>), add the PNG + layout, and one line here.
 */
return [
    'NA' => 'maplewold', 'NWE' => 'mistmoor', 'CA' => 'maizehollow', 'CB' => 'sunsprinkle', 'SA' => 'rainroot', 'EE' => 'maplewold',
    'MENA' => 'adobe', 'ESA' => 'adobe', 'CSA' => 'adobe',
];
