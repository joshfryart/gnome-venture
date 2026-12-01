# Art wiring contract (2.9.90, branch wk-wire)

One naming contract for the art staging agents (artA..artE) and the code. Drop a file at the exact path below and it shows by itself;
a missing file keeps today's emoji / CSS / code shape. Paths are under `game/`. The code only ever looks a file up on the server
(`is_file` / a manifest built from `is_file`), so a missing file never makes a broken `<img>` or a 404.

## Rules for every file
- Transparent PNG, pixel art, palette and outline of `assets/img/ico/` (see `claude/art-style-guide.md`). No text baked in except where said.
- `1x` is the size in CSS px. `-2x` is optional, exactly double, same name plus `-2x` before `.png` (`hammer.png` + `hammer-2x.png`).
  The 2x file is only used when its 1x file exists (the 1x is the switch). Where a row says "1x only" there is no 2x.
- Lower case, `a-z 0-9 -` (and `_` only where the row says so). Nothing else is looked up; a wrong name simply does not show.
- Keep a 2 px clear border on the act sprites (they are rotated and scaled).

## 1. Act animations (`assets/actfx.js`): `assets/img/actfx/`
| File (1x) | 1x | 2x | Replaces |
|---|---|---|---|
| `actfx/hammer.png` | 32x32 | `hammer-2x.png` 64x64 | 🔨 `mend_board` swing, check win |
| `actfx/crate.png` | 32x32 | 64x64 | 📦 crate hand-in stamp |
| `actfx/scaffold.png` | 32x32 | 64x64 | milestone 34 "Scaffolds up" banner icon |
| `actfx/lanterns.png` | 32x32 | 64x64 | 🏮 `hang_lanterns` |
| `actfx/stamp-mended.png` | 32x32 | 64x64 | "Mended" word stamp (latch Repairs; text MENDED baked in) |
| `actfx/stamp-stocked.png` | 32x32 | 64x64 | "Stocked" (latch Larder; STOCKED baked in) |
| `actfx/stamp-merry.png` | 32x32 | 64x64 | "Merry" (latch Cheer; MERRY baked in) |
| `actfx/ribbon.png` | 32x32 | 64x64 | 🎀 / 🎗️ contest win / miss |
| `actfx/ring.png` | 32x32 | 64x64 | ⭕ power |
| `actfx/wheel.png` | 32x32 | 64x64 | 🪙 town act ok |
| `actfx/bell.png` | 32x32 | 64x64 | 💬 gossip, ✔ quiz right |
| `actfx/cart.png` | 32x32 | 64x64 | 🛒 milestone 15 "First cart" |

## 2. Area keepsakes (100 "Rebuilt" banner + the town banner plaque): `assets/img/actfx/keep-<area>.png`
32x32 (2x 64x64). `<area>` = the region code in lower case:
`keep-na` sap jar, `keep-ca` granary key, `keep-nwe` bridge plank, `keep-cb` lamp oil flask, `keep-se` windmill sail, `keep-sa` canoe paddle,
`keep-ee` hay fork, `keep-mena` water wheel cog, `keep-csa` tea brick, `keep-wca` story stump, `keep-esa` pump handle, `keep-ea` red lacquer chip,
`keep-sea` stilt peg, `keep-oc` lamp wick. (e.g. `assets/img/actfx/keep-mena.png`, `assets/img/actfx/keep-mena-2x.png`)

## 3. Town banner pieces (`includes/area_rebuild.php` `area_rb_banner_html`): `assets/img/actfx/`
| File | 1x | 2x | Use |
|---|---|---|---|
| `actfx/banner-scaffold.png` | 32x16, tiles left-right | `banner-scaffold-2x.png` 64x32 | the "Scaffolds up" strip (B 34+), repeat-x |
| `actfx/banner-bunting.png` | 32x16, tiles left-right | `banner-bunting-2x.png` 64x32 | the "Market day" strip (B 75+), repeat-x |
| `actfx/banner-cart.png` | 16x16 | `banner-cart-2x.png` 32x32 | the cart mark (B 15+), in place of 🛒 |

## 4. Delve floors and chips: `assets/img/delve/`
| File | 1x | 2x | Replaces |
|---|---|---|---|
| `delve/glowcap.png` | 42x42 map tile | `glowcap-2x.png` 84x84 | 🍄 on a green patch (G) |
| `delve/rail-h.png` | 42x42 | 84x84 | 🛤️ (=), rail running left-right |
| `delve/rail-v.png` | 42x42 | 84x84 | rail running up-down |
| `delve/rail-ne.png`, `rail-nw.png`, `rail-se.png`, `rail-sw.png` | 42x42 | 84x84 | corners, named by the two sides the rail leaves (ne = up and right). Optional: a missing corner uses rail-h |
| `delve/prowler-mangrove-root-maze.png` | 32x32 token | 64x64 | 🐾 token: crab |
| `delve/prowler-rose-red-canyon-city.png` | 32x32 | 64x64 | scarab |
| `delve/prowler-the-canopy-bridges.png` | 32x32 | 64x64 | silver spider |
| `delve/prowler-the-long-wall-walk.png` | 32x32 | 64x64 | jade dragonfly |
| `delve/prowler-track.png` | 42x42, faint | 84x84 | 🐾 faint marks on the beat (one file for all four) |
| `delve/mood-grotto.png` | 16x16 | `mood-grotto-2x.png` 32x32 | chip 🍄 Glowcaps |
| `delve/mood-mine.png` | 16x16 | 32x32 | chip 🛤️ Rails |
| `delve/mood-roamer.png` | 16x16 | 32x32 | chip 🐾 Prowler |
| `delve/mood-flooded.png` | 16x16 | 32x32 | chip 💧 Flooded |
| `delve/mood-plain.png` | 16x16 | 32x32 | chip ⛰️ Rough going |

## 5. Delve-only keepsake items (`dvl-*`): `assets/img/items/<slug>.png`, 64x64, 1x only
Same size as every other item picture (drawn at 64, shown at 24 / 40 / 64 CSS px by `item_pic` / `item_icon`). Slugs:
`dvl-gnawed-dam-stick`, `dvl-jaguar-root-knot`, `dvl-mangrove-pearl`, `dvl-shed-anaconda-scale`, `dvl-smugglers-brass-token`,
`dvl-gulls-hoard-button`, `dvl-rose-salt-crystal`, `dvl-carved-rose-tile`, `dvl-bridge-rope-knot`, `dvl-fire-opened-cone`,
`dvl-snow-leopard-whisker`, `dvl-wall-brick-stamp`, `dvl-firefly-jar`, `dvl-song-stone`, `dvl-miners-lamp-hook`
(e.g. `assets/img/items/dvl-firefly-jar.png`). An image set in Admin (items.image) still wins.

## 6. Stop-states: `assets/img/scenes/`
| File | 1x | 2x | Use |
|---|---|---|---|
| `scenes/here-stop-dress-desk-<landscape>_<look>.png` | about 20x14, scene units (480x270 canvas), 1x only | none | Wren's desk beside her handcart (Hearth + Seal). Same 9 `<landscape>_<look>` as the banner files: `coast_driftwood desert_adobe forest_pinewood grassland_maplewold island_palm mountain_granite rainforest_canopy tundra_frost wetland_reed` |
| `scenes/here-stop-dress-banner-<landscape>_<look>-2x.png` | the 2x of the existing 12x13 banner: 24x26 | (is the 2x) | stop page header flag (`.sart-hflag`) and card chip |

## 7. Perk looks and lasting-marks info icons
Looks (as `claude/perk-art-backlog.md` A/B): `assets/img/perks/<key>.png` (+ `<key>-2x.png`; if both exist the 2x is used, drawn at the box size),
box size from `includes/data/mark_looks.php`. Variants: `egg_on_the_windowsill-spring|summer|autumn|winter.png` (the season of the day; a season
not drawn falls back to `egg_on_the_windowsill.png`, then the reused ico-egg), `star_tile_floor-<scene key>.png` (one per hot-spring stop scene).
Hosts checked in a browser: yard, hovel room, avatar (profile), Today header (the slim home's room picture: cedar / drum in the time tag,
the others over the picture), tile-walk map, stop scene.

Info icons (s6a / s6b section 5), `assets/img/ico/ico-<name>.png` + `-2x`; replace the glyph where the flag shows:
| File | 1x | Replaces |
|---|---|---|
| `ico/ico-olive-badge.png` | 16x16 | 🫒 stallholders_wink |
| `ico/ico-spider-web.png` | 16x16 | 🕸️ a_story_from_the_spider |
| `ico/ico-never-done.png` | 10x10 | the green CSS dot, seen_through_clear_glass |
| `ico/ico-tea-price.png` | 16x16 | 🫖 no_bargain_without_tea |
| `ico/ico-reed-sprig.png` | 16x16 | 🌾 poled_every_channel |
| `ico/ico-guinea-fowl.png` | 12x12 | 🐦 guinea_fowl_alarm |
| `ico/ico-night-flower.png` | 12x12 | 🌙 night_scented_bed |
| `ico/ico-sundial.png` | 12x12 | 💧 sundial_on_the_quay |
| `ico/ico-songline-dot.png` | 8x8 | • songline_hummed_back |
Not wired (plain-text slots, no picture possible there): 🔧 tinkers_squint, 🥄 nose_for_masala.

## Checked by
`tests/art_wiring/` (suite `art_wiring`): drops placeholder PNGs for each group into a temp install, checks they show at 915x412 and
1280x800, then removes them and checks the emoji / shape fallback with no 404.
