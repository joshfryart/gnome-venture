# Route review g1: Maplewold (NA, 33 routes) + NWE (18 routes), 2.9.8

Checked: 51 routes, every section + the arrive prompt + the Route fold, and 4 GPS views each (Go tab panel, Go cards, Here Routes card, GPS popover).
Viewports 1280x800 and 915x412 for all, 844x390 for 11 routes. About 1,150 screenshots, all contact sheets looked at.
GPS pass: level 57, no Seals, no tools (10 of the 51 are closed: 237 309 310 491 493 495 257 261 357 358). Trail pass: all doors open.
Also 10 multi-leg GPS plans from the Maplewold Market through a closed road, and 3 walks with a GPS goal set.
Machine checks on every shot: no horizontal scroll, no broken image, no JS error, nothing off screen.
No route has a fault of its own. Every finding below is a shared layout rule, so it shows on all routes of that kind.

Screenshots: `/tmp/claude-0/-home-user-gnome-venture/30c9491a-86e7-530f-9f28-96d77dd01450/scratchpad/routereview/g1/shots/` (rID-trail-s1|s2|s3|s4|fold|end-d|p|s.png, rID-gps-go|cards|routes|pop|panel-*.png, mDEST-*.png, tRIDtoDEST-*.png, cRID-*.png)
Contact sheets: `/tmp/claude-0/-home-user-gnome-venture/30c9491a-86e7-530f-9f28-96d77dd01450/scratchpad/routereview/g1/sheets/`, zooms: `/tmp/claude-0/-home-user-gnome-venture/30c9491a-86e7-530f-9f28-96d77dd01450/scratchpad/routereview/g1/zoom/`

## Findings

| # | Route | Viewport | Where | What is wrong | Sev | Screenshot | Fix |
|---|---|---|---|---|---|---|---|
| 1 | all, worst 495/257/261/237 and any multi-leg plan | 1280, 915, 844 | Go tab GPS panel (#gopanel) | Panel is a fixed 190 px column. The closed note wraps 2-3 words a line; panel is 760-1100 px tall (6,200 px with "Show the full list" open). Set off sits 1-3 screens down, under the dock. | broken | zoom/z4-panels-multi.png, r495-gps-panel-p.png, r237-gps-go-p.png | dock.css:1009 `.gomap { grid-template-columns: 190px ... }`: widen col 1 to ~300px, or move `.dpclosed` and `.dpgobar` to span both columns |
| 2 | multi-leg plans (m64, m33, m66, m76, m65, m3) | all | Go tab GPS panel, "stops on the way" list | Stop names run under the level badge ("Windbottom" over "Lv 54", "Granitegate" over "Lv 12-15"). Closed leg line: the reason is squeezed to one word a line and cut off at the right edge. | broken | zoom/z4-panels-multi.png, m64-gps-panel-p.png | style.css:5115-5118 `.dptrack .rpname` needs `overflow-wrap:anywhere`; `.rplv` under the name in a narrow panel; `.rpleg.closed { flex-wrap: wrap }` |
| 3 | 236 to Honeythorpe (any walk whose plan has a closed road) | all | Trail page, Route fold | The fold lists the stops but has no Closed mark on the closed leg. Every other route list got one in 2.9.8. | ugly | zoom/z5-trail-gps-p.png, t236to129-trail-fold-d.png | includes/maps.php:1027 (routefold): add closed_tag_html() on the leg, from dest_plan()['closed_at'] |
| 4 | closed routes with a goal set (237 309 310 491 493 495 257 261 357 358) | all | "Heading to" strip on Here (.destresume) | The red Closed pill stretches into a long empty red bar. Order changes with text length: Set off drops to its own row, or "Route" is left alone on row 2. | ugly | zoom/z3-destresume.png, c495-here-p.png, c257-here-p.png | style.css:2218 `.destresume span { flex: 1 1 auto }` also hits `.closedtag`/`.closedwhy`: limit it to `.destresume > span:first-child`; keep button + Route in one nowrap group |
| 5 | all | 844x390 | Trail strip | HP number is cut by the fullscreen button ("191" shows as "19"). Fits at 915. | ugly | r228-trail-s1-s.png, r354-trail-s1-s.png | dock.css:245 `.trailstrip` padding-right 44px is too small at 844: drop "Trail to", or let the strip wrap |
| 6 | long names: 364, 359, 314, 315, 362, 363 | 844x390 | Arrive prompt | Name wraps to 2 lines, so "Turn back" sits half under the dock. | ugly | r364-trail-end-s.png, r359-trail-end-s.png | arrive dialog: max-height `calc(100dvh - var(--dock-h))` with scroll, or put Not yet / Turn back on one row |
| 7 | all | 1280 | Trail page | Caption, legend and the 7 action buttons render at 10 px on desktop. The phone-landscape rule applies to any landscape screen. | ugly | r228-trail-s1-d.png, t236to129-trail-full-d.png | dock.css:238, 239, 252: wrap in `(max-height: 520px)` or raise to 12px |
| 8 | all | 915, 844 | Trail info column | Caption and legend 10 px. "Route N stops", ledger and Journal rows are 17-18 px tall tap targets. | ugly | r229-trail-s1-p.png | dock.css:238-247: min-height 32px on the `summary` rows, 11px text |
| 9 | all | 915, 844 | Here Routes card, Heading strip, GPS panel, map list | Buttons under 44 px: Set off 36, route rows 21-23, "Show the full list" 32, forget x 36, close x 36, map list "Go" 36. | ugly | r237-gps-routes-p.png, r228-gps-go-p.png | `.btn.small` min-height 44px on touch; style.css:5843 `.dpx`; `.hroute > summary` padding |
| 10 | Maplewold: 228 229 304 307 310 313 316 487; NWE: 234 235 256 260 | 1280, 915 | Go tab region map | Red gate marks sit on the labels ("Granitegate", "Poppynook" read "Gran..ate", "Poppyn.."). Map labels render at 7.4 px on desktop. | ugly | zoom/z1-go-d.png, r228-gps-go-d.png | includes/map_gates.php: offset the gate icon off the label box; raise the label font in the Go tab map |
| 11 | hubs with 6+ exits: 233 305 308 311 314 482 (Honeybrook), 306 312 315 (Cloverholt), 355 359 363 (Larkden) | 1280, 915 | Here Routes card mini map | Place labels pile on each other ("Lighthouse of the Lost Lantern" over "Windbottom" and "Birchhollow"). | ugly | r314-gps-routes-d.png, r306-gps-routes-d.png | here_routes_map() in includes/here_view.php:166: shorten labels (ellipsis at 12 chars) or spread by bearing |
| 12 | closed routes | all | Routes card and GPS panel button | Button reads "Closed · Set off (1)": two messages in one grey button. In the 190 px panel the text overflows by 6-9 px. | nit | r309-gps-routes-p.png, r237-gps-panel-p.png | here_view.php:144, destination.php:214: label "Closed · why?" |
| 13 | all | all | Routes card button | "Set off ( 1)": stray spaces round the energy icon. | nit | r228-gps-routes-p.png | here_view.php:144: no space between "(" and the icon |
| 14 | 229 237 308 354 359 364 483 and most side paths | all | Trail Route fold | Villages and havens with no stop art show a dashed "?" box, though the place is known. Reads as missing art. | nit | r308-trail-fold-p.png, r364-trail-fold-p.png | includes/maps.php route list: fall back to the kind icon (dest_icon()) |
| 15 | snow and sand maps: 357 358 363 364 308 362 | all | Trail tile map | Flat grey (snow) or grey-green (sand) column on the map's right edge. Looks unfinished next to the grass maps' dark hedge. | nit | r363-trail-s1-d.png, r308-trail-s1-p.png | tile map edge fill per landscape (`.tm-snow`, `.tm-coast` background) |
| 16 | all | all | Trail, first seconds of a walk | "You step onto the mycelium" shows twice: a bubble over the gnome in the map centre and a toast on the dock. | nit | r228-trail-s1-p.png | site.js toast (line ~1412): skip the map bubble when the dock toast shows |
| 17 | 237 256 359 and others with wind | 844x390 | Trail weather pill | Two-column text cut mid phrase: "take you with it (" and "blowing tow...". | nit | r237-trail-s1-s.png | `.tfgrass` one line with ellipsis |

Clear and consistent everywhere: the red gate + "Closed" pill + reason on Go cards, Routes rows, popover and panel; greyed art on closed cards; all route art loaded; tile maps fit above the dock at 915 and 844 with no page scroll needed for the map; same layout on every route.

## Routes checked (no fault of their own; shared findings above apply)
- 228 The Maplewold Market > Poppyburrow (NA, 3 sections): fine; toll
- 229 Poppyburrow > Larkbrook (NA, 3 sections): fine
- 232 The Maplewold Market > Honeybrook (NA, 3 sections): fine
- 233 Honeybrook > Windbottom (NA, 3 sections): fine
- 236 The Maplewold Market > Cloverholt (NA, 3 sections): fine
- 237 Cloverholt > Honeythorpe (NA, 3 sections): fine; closed: Needs all 14 Seals (marks clear; #1 #4 #12)
- 304 Poppyburrow > Acornby (NA, 2 sections): fine; overgrown
- 305 Honeybrook > Birchhollow (NA, 2 sections): fine
- 306 Cloverholt > Mossgate (NA, 2 sections): fine
- 307 Poppyburrow > Shellhollow (NA, 2 sections): fine; flooded
- 308 Honeybrook > Pebblestead (NA, 2 sections): fine; ferry
- 309 Cloverholt > Iciclecrest (NA, 2 sections): fine; closed: Needs a Sturdy lantern (marks clear; #1 #4 #12); tunnel2
- 310 Poppyburrow > Snowcombe (NA, 2 sections): fine; closed: Needs a Sturdy walking staff (marks clear; #1 #4 #12); pass2
- 311 Honeybrook > The Sugar Shack (NA, 2 sections): fine
- 312 Cloverholt > Thousand Rings Stump (NA, 3 sections): fine
- 313 Poppyburrow > Beaverdam Tunnels (NA, 3 sections): fine
- 314 Honeybrook > Lighthouse of the Lost Lantern (NA, 3 sections): fine
- 315 Cloverholt > Den of the Great White Owl (NA, 3 sections): fine
- 316 Poppyburrow > Aurora Camp (NA, 2 sections): fine
- 482 Honeybrook > Cattailmere (NA, 2 sections): fine
- 483 Cattailmere > Heron Stilt Village (NA, 2 sections): fine
- 484 Cattailmere > The Dam Debt (NA, 3 sections): fine
- 485 Cattailmere > Beaverdam Tunnels (NA, 3 sections): fine
- 486 Cattailmere > Pebblestead (NA, 2 sections): fine
- 487 Poppyburrow > Granitegate (NA, 2 sections): fine
- 488 Granitegate > Cairn Keeper's Hut (NA, 2 sections): fine
- 489 Granitegate > Cairnback Pass (NA, 3 sections): fine
- 490 Granitegate > Hollow Peak (NA, 3 sections): fine
- 491 Granitegate > Stonethorpe (NA, 4 sections): fine; closed: Needs the Maplewold Seal (marks clear; #1 #4 #12)
- 492 Aurora Camp > Den of the Great White Owl (NA, 3 sections): fine
- 493 Den of the Great White Owl > Froststead (NA, 4 sections): fine; closed: Opens when the Great White Owl is beaten or charmed (marks clear; #1 #4 #12)
- 494 Lighthouse of the Lost Lantern > Ferry Landing (NA, 2 sections): fine
- 495 Ferry Landing > The Sunsprinkle Isles Market (NA, 3 sections): fine; closed: Needs the Maizehollow and Mistmoor Seals (marks clear; #1 #4 #12)
- 234 Windbottom > Windburrow (NWE, 3 sections): fine
- 235 Windburrow > Mistmoor Market (NWE, 3 sections): fine; toll
- 256 Mistmoor Market > Larkden (NWE, 3 sections): fine
- 257 Larkden > Brinewick (NWE, 3 sections): fine; closed: Needs the Maizehollow and Mistmoor Seals (marks clear; #1 #4 #12); ferry
- 260 Mistmoor Market > Hollowknoll (NWE, 3 sections): fine; overgrown
- 261 Hollowknoll > Thistleburrow (NWE, 3 sections): fine; closed: Needs the Maizehollow and Mistmoor Seals (marks clear; #1 #4 #12)
- 353 Windbottom > Fernden (NWE, 2 sections): fine
- 354 Windburrow > Hazelmere (NWE, 2 sections): fine
- 355 Larkden > Spraywell (NWE, 2 sections): fine; flooded
- 356 Hollowknoll > Brinehollow (NWE, 2 sections): fine
- 357 Windbottom > Froststead (NWE, 2 sections): fine; closed: Needs a Sturdy lantern (marks clear; #1 #4 #12); tunnel2
- 358 Windburrow > Sleetford (NWE, 2 sections): fine; closed: Needs a Sturdy walking staff (marks clear; #1 #4 #12); pass2
- 359 Larkden > Thatchtop Tearoom (NWE, 2 sections): fine
- 360 Hollowknoll > The Standing Stones (NWE, 2 sections): fine
- 361 Windbottom > Fairy-ring Clearing (NWE, 3 sections): fine
- 362 Windburrow > Sea-cave Smugglers' Run (NWE, 3 sections): fine
- 363 Larkden > Barrow of the Frost Toad (NWE, 3 sections): fine
- 364 Hollowknoll > Northern Lights Sauna (NWE, 2 sections): fine
