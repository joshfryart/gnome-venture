# Perk art backlog (lasting marks, for the separate art workflow)

Source plans: `claude/perk-plans/s7-looks-flags-and-art.md` (A6 looks, all 78), `claude/perk-plans/s6a-flags-shops-stop-today.md` §5 (A5 icons),
s6b (other A5 pages: see its plan §5 when written). No code is needed to ship any row below: drop the PNG and it shows.

## Rules for every file
- Path `game/assets/img/perks/<key>.png` (1x) and `<key>-2x.png` (2x, exactly double). Variants: `<key>-<variant>.png` (+ `-2x`), named below.
- Pixel art, transparent background, palette and outline of the existing `assets/img/ico/` and `gyard/` sprites (see `claude/art-style-guide.md`).
- Size = the box in the s7 registry (`game/includes/data/mark_looks.php`), in host units = 1x pixels: yard and hovel room 480x270 canvases,
  avatar 64x80 canvas (full-canvas layer, front pose of `gnome25`), Today header CSS px, map units 42 per tile (1x = 42 px per tile).
- The look is drawn inside its box; the art workflow MAY move a box in `mark_looks.php` (data only) if the picture needs another spot.
- Once a file exists for an N key, the header chip stops saying "(picture coming)" by itself.
- Priority: P1 = always-on or frequent and on a default page; P2 = conditional; P3 = rare condition or optional upgrade.

## A. Required (27): nothing shows until drawn
| Perk key | Page / host | What to draw | Size 1x (2x) | Reuse candidates already in game/assets/img | Prio |
|---|---|---|---|---|---|
| black_and_white_visitor | Garden yard, rainy days | Giant panda curled up asleep | 64x48 | none (mini/mini-black-bear.png for palette) | P2 |
| dominoes_under_the_sea_grape | Garden yard, always | Low table with a domino line on it | 40x28 | ico/ico-dice.png (style) | P1 |
| egret_on_the_buffalo | Garden yard, after rain | White egret standing | 28x40 | mini/mini-grey-heron.png (pose base) | P2 |
| hammock_between_two_limes | Garden yard, always | Striped hammock slung between two small lime trees | 80x36 | ico/ico-tree.png | P1 |
| hummingbird_at_the_window | Garden yard, while a flower grows | Hovering hummingbird (2-frame optional: `-b` variant not needed) | 22x18 | ico/ico-bird.png | P2 |
| jade_wings_over_the_water | Garden yard, a day after watering | Jade-green dragonfly | 20x14 | ico/ico-fly.png | P2 |
| parrot_on_the_ladder | Garden yard (gate), while fruit is ripe | Green parrot perched | 22x24 | ico/ico-bird.png | P2 |
| reed_mats_on_the_paths | Garden yard, always | Woven reed mat strip along the path | 180x20 | gyard/ground.png (path colours) | P1 |
| stripes_in_the_shade | Garden yard, 1 day in 3 | Tiger tail tip slipping behind the right edge | 22x40 | mini/mini-jungle-tiger.png | P3 |
| tall_neighbours | Garden yard, dusk | Giraffe head and neck over the fence | 52x92 | none | P2 |
| mended_wind_vane | Hovel room (window) | Rooster weathercock seen outside the window (code spins it) | 22x26 | ico/ico-wind.png | P1 |
| stork_wheel_back_on_the_pole | Hovel room (window), spring and summer | Stork on a cartwheel nest, outside the window | 24x22 | none | P2 |
| whittled_snow_leopard | Hovel room (windowsill) | Small carved wooden snow leopard | 18x12 | mini/mini-cloud-leopard.png | P1 |
| reed_fish_trap | Hovel room (wall) | Conical reed fish-trap leaning on the wall | 26x36 | ico/ico-basket.png | P1 |
| restrung_echo_horn | Hovel room (corner) | Brass alphorn-like echo horn on a stand | 28x36 | none | P1 |
| flower_behind_the_ear | Profile avatar | Frangipani at one ear (layer on the 64x80 front gnome) | 64x80 | flowers/ | P1 |
| pink_on_the_horizon | Profile avatar | Pink flamingo feather in the hat band | 64x80 | ico/ico-feather.png | P1 |
| ochre_thumbprint | Profile avatar | Two short red-ochre stripes on the cheeks | 64x80 | none | P1 |
| knitted_while_you_waited | Profile + Today avatar, while it snows | Knitted mittens on both hands | 64x80 | gnome/gnome-scarf.png (knit texture) | P2 |
| condor_country | Today header, sunny days | Condor silhouette shadow (dark, op set by code) | 48x20 | none | P2 |
| hush_under_the_cedars | Today header, always (beside the name) | Cedar sprig | 16x16 | flowers/sprig-fern.png | P1 |
| post_by_canoe | Today header, mornings | Tiny canoe carrying a mailbag | 40x16 | ico/ico-boat.png, ico/ico-envelope.png | P2 |
| seal_off_the_slipway | Today header, mornings at a coast place | Seal head bobbing in water | 24x16 | ico/ico-sea-creature.png | P3 |
| the_stones_hum_back | Today header, dusk | Ring of standing stones on a horizon line | 120x16 | ico/ico-stone-wall.png | P2 |
| yawn_across_the_water | Today header, dusk | Hippo ears, eyes and nostrils above water | 40x14 | none | P2 |
| hornbill_overhead | Tile-walk map, rainforest walks | Hornbill in flight (big casque) | 36x20 | ico/ico-bird.png | P2 |
| star_tile_floor | Stop page of hot springs | Blue star-tile floor seen through water, full-scene overlay drawn to the spring stop scene; one file per scene key: `star_tile_floor-<scenekey>.png` | scene canvas | scenes/ spring stop scenes | P3 |

## B. Optional upgrades (23): already shown now with a reused picture or a code shape; a PNG replaces it
| Perk key | Page / host | Now | What to draw | Size 1x | Prio |
|---|---|---|---|---|---|
| the_bees_know_you | Garden yard | ico/ico-bee.png | Honeybrook bee | 16x16 | P3 |
| frog_on_the_gatepost | Garden yard (gate), rain | animals/frog.png | Frog sitting on a gatepost | 22x22 | P3 |
| heron_on_one_leg | Garden yard, rain | mini/mini-grey-heron.png | Heron on one leg | 34x46 | P3 |
| poppies_on_the_sill | Garden yard (gate) | flowers/poppy.png | Clay pot of red poppies | 22x22 | P3 |
| raked_hatchling_run | Garden yard (path head) | ico/ico-shrine.png | Small stone shrine | 28x28 | P3 |
| ring_of_toadstools | Garden yard, after rain | ico/ico-mushroom.png x5 | Fairy ring as one picture | 52x30 | P3 |
| swallowtail_hour | Garden yard, midday | animals/butterfly.png | Swallowtail butterfly | 20x16 | P3 |
| the_fox_comes_back | Garden yard, dusk | mini/mini-red-fox.png | Fox sitting | 40x28 | P3 |
| walked_one_to_the_sea | Garden yard | ico/ico-turtle.png | Baby sea turtle | 20x16 | P3 |
| carp_in_the_millpond | Garden yard (rain barrel) | code ellipse shadow | Carp shadow in water | 40x16 | P3 |
| egg_on_the_windowsill | Hovel room (sill) | ico/ico-egg.png + hue per season | Painted egg, 4 variants `-spring -summer -autumn -winter` | 12x14 | P2 |
| pearl_divers_string | Hovel room (window) | ico/ico-shell.png x3 + line | String of white shells | 44x12 | P3 |
| re_papered_lanterns | Hovel room (door), night | ico/ico-lantern.png + glow | Paper lantern | 16x20 | P3 |
| woven_basket_lid | Hovel room (shelf) | ico/ico-basket.png | Savanna woven basket with lid | 22x18 | P3 |
| blue_door_fresh_paint | Hovel room (door) | blue tint rect | The room's door repainted blue, exact door footprint | 60x120 | P2 |
| monkey_has_the_soap | Today header | ico/ico-monkey.png | Monkey running with a soap bar | 24x24 | P3 |
| rhythm_in_the_feet | Today header, festivals | ico/ico-drum.png | Small hand drum | 16x16 | P3 |
| frog_on_the_tiller | Tile-walk map, wetland | animals/frog.png | Frog on a tiller | 30x30 | P3 |
| gull_proof_hat | Tile-walk map, coast | ico/ico-bird.png x2 | Gull in flight | 20x20 | P3 |
| otters_ride_along | Tile-walk map, SA rainforest | ico/ico-otter.png | River otter popping up | 32x32 | P3 |
| paw_prints_in_the_mud | Tile-walk map, rainforest after rain | ico/ico-paw.png x4 | Jaguar paw print | 14x14 | P3 |
| borrowed_shell | Satchel band | mini/mini-hermit-crab-hoarder.png | Small hermit crab | 32x32 | P3 |
| steam_on_cold_mornings | Cooking scene (stove) | fx/fx-steam-a/-b.png | Steam wisp | 30x30 | P3 |

Code-only looks with no art at all (30, nothing to draw): karoo_sky, kite_day, restrung_prayer_flags, screens_re_papered, sky_dazzled,
steering_by_stars, tin_windmill_on_the_fence, amber_bead_on_a_string, cross_stitch_awning, the_amber_hour, tin_roof_drumming, sky_underfoot,
knows_the_chorus, counting_the_herds, longtail_wake, oasis_rumour, salt_on_the_rim, what_the_dunes_said, glow_moss_in_the_pocket,
glow_in_the_gully, followed_home_by_fireflies, still_mere, piazza_lamps, garland_round_the_plaque, wax_print_awnings, goldsand_in_the_turn_ups,
jade_in_the_ink, sandpipers_in_the_margins (+ carp_in_the_millpond and blue_door_fresh_paint, which also take an optional PNG above).

## C. Other slices (reference only; their planners own the specs)
- s6a §5 (A5 info icons, 16x16 + 32x32, replace emoji glyphs; path per s6a, suggest `ico/ico-<name>.png`): olive badge (stallholders_wink),
  spider web (a_story_from_the_spider), never-done sparkle dot (seen_through_clear_glass, optional), tea-cup price tag (no_bargain_without_tea).
- s6b (A5 route menu, satchel, world map, delve, friends, garden, kitchen, passport): see `claude/perk-plans/s6b-*.md` §5 when written.
- s1-s5: number and charge perks, no art expected.

## Stop-states art
From `claude/proposal-stop-states.md` (2.2, 5.2, 5.3). 2.9.89 uses the drawn 2.8.101 prop sheet (`scenes/here-stop-dress-<prop>-<landscape>_<look>.png`: banner, handcart, stocked, bunting, lantern, lamppost) for the Hearth layer; shapes in markup stand in only where a file is missing. Still to draw:
| File | Page / host | What to draw | Size 1x | Today | Prio |
|---|---|---|---|---|---|
| `scenes/here-stop-dress-desk-<landscape>_<look>.png` (9 looks) | Here picture of the gnome's Hearth stop, once the area's Seal is held | Wren's folding desk with papers and a drawing board, to stand beside her handcart (the proposal says "Wren's handcart and desk") | about 20x14 | not shown (the handcart alone) | P3 |
| `scenes/here-stop-dress-banner-<look>-2x.png` (optional) | Stop page header flag (`town.php`, `.sart-hflag`) | A 2x banner so the header flag is not scaled from 12x13 | 24x26 | the 12x13 banner, scaled | P3 |
## D. Delve redo, 2.9.89 (moods + delve-only loot): shown now as emoji, no code needed beyond wiring a PNG path
Not perk art, logged here so the art workflow has one list. Today: emoji placeholders (`DV_MOOD_INFO`, `DV_LOOT` in `includes/delve_floors.php` / `includes/delve_loot.php`; floor marks drawn by `tm_render_svg` `marks`).
| Thing | Where it shows | What to draw | Size 1x (2x) | Now | Prio |
|---|---|---|---|---|---|
| Glowcap tile (G) | Delve floors of the grotto delves (Jaguar Root Caves, Pirate-gull Grottoes, Firefly Caves) | Cluster of glowing cave mushrooms on cave floor, soft green glow | 42x42 map tile | 🍄 on a green patch | P1 |
| Rail tile (=) | Delve floors of the mine delves (Salt Mine Galleries, Snowleopard Ledges, World v2 Hollow Peak) | Straight mine-cart rail section (needs a horizontal and a vertical variant, ideally corners) | 42x42 map tile | 🛤️ on a brown patch | P1 |
| Prowler token + beat | Delve floors of the prowler delves (Mangrove Root Maze: crab, Rose-red Canyon City: scarab, The Canopy Bridges: silver spider, The Long Wall Walk: jade dragonfly) | One small creature token per delve (matches its lair boss) and a faint paw/track mark for the beat | 32x32 token, 42x42 track | 🐾 token, 🐾 faint marks | P2 |
| Mood chip icons | Delve party strip chip (Glowcaps, Rails, Prowler, Flooded, Rough going) | 5 small icons | 16x16 (32x32) | 🍄 🛤️ 🐾 💧 ⛰️ | P3 |
| Delve-only keepsakes (15 items, slugs `dvl-*`) | Satchel, chest animation, shops | Gnawed Dam Stick, Jaguar Root Knot, Mangrove Pearl, Shed Anaconda Scale, Smuggler's Brass Token, Gull's Hoard Button, Rose Salt Crystal, Carved Rose Tile, Bridge-rope Knot, Fire-opened Cone, Snow Leopard Whisker, Wall Brick Stamp, Firefly Jar, Song Stone, Miner's Lamp Hook | item icon size (as other `items` art) | emoji from `DV_LOOT` | P2 |
