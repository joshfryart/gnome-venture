# Route + GPS page review: EE, CSA, MENA, WCA (2.9.8, branch ccr-45ffe12f-9cokuo)

Checked: 71 routes (EE 16, CSA 19, MENA 19, WCA 17), every section of each (start of each stretch + the arrive card), at 1280x800 and 915x412; 844x390 for 24 routes (every 5th + all closed ones).
Per route also: Here page trip strip, GPS popover, Routes popover (row open), Go tab with the route planned (`world.php?go=`), region Map tab. Closed roads seen with no Seals/tools (Seal crossings 269, 289, 293; tunnel/pass 383, 384, 392, 393, 410, 411, 429, 430); the walks were then done with all Seals + tools.
1,866 screenshots. Every trail shot (both sizes) and every 915 GPS/Routes/Go shot was looked at on contact sheets; desktop GPS/Routes/Go and 844 were sampled by eye and covered by the automated checks (h-scroll, failed requests, broken images, JS errors, text < 11 px, tap targets < 44 px, clipped text, on every shot).

Screenshots: `/tmp/claude-0/-home-user-gnome-venture/30c9491a-86e7-530f-9f28-96d77dd01450/scratchpad/routereview/g3/shots/` (REGION-rROUTE-VIEW-VP.png; VP d = 1280, m = 915, s = 844; VIEW t0..tN = section, tx = arrive card, here, gps, routes, routesrow, go, gofull, map). Sheets: `/tmp/claude-0/-home-user-gnome-venture/30c9491a-86e7-530f-9f28-96d77dd01450/scratchpad/routereview/g3/sheets/`.

Clean everywhere: no horizontal page scroll, no failed image/asset load, no JS error, no placeholder art; every section of all 71 routes has its baked picture; the tile map fits the viewport on both sizes.

## Findings

| # | Route | Viewport | Section / page | What is wrong | Sev | Screenshot | Suggested fix |
|---|---|---|---|---|---|---|---|
| 1 | 476, 477 (Fenmead, Fenwell) | all | Go tab + Map tab | Standing at Fenmead the side list is headed "Near Cloverbottom" and lists Cloverbottom's places; Fenmead/Fenwell are not in "Stops with places off the road" | broken | WCA-r476-go-d, WCA-r476-map-d | `includes/map_v2.php` ~l.572 `$stopOf` returns 0 for a stop with no off-road group, so the selection falls through; let a stop select itself with an empty group |
| 2 | every planned route; worst on closed: 289, 293, 429, 430, 269, 383, 384, 392, 393, 410, 411 | all | Go tab route panel (`.destpanel`) | Panel renders as a ~130-150 px column beside the map: title wraps, the Closed note runs 2-3 words a line and is very tall, the closed Set off button is 3 lines; at 915 Set off ends under the dock | broken | CSA-r289-gofull-d, WCA-r410-go-m, WCA-r274-go-m, EE-r269-go-s | `go_map_html()` in `includes/place_ui.php` puts the panel inside `.gomap`; give `.gomap .destpanel` a full-width row (grid-column 1 / -1) |
| 3 | long destination names: 432, 433, 434, 435, 437, 263, 385, 387, 388, 389, 267, 398, 400, 401, 402, 275, 411, 412, 414, 415, 477 | 915, 844 | arrive card (tx) | Name wraps to 2 lines, the card grows: "Turn back" is cut by the dock; on 415 it is fully hidden and "Not yet" touches the dock | broken (415), ugly (rest) | WCA-r415-tx-m, CSA-r433-tx-m, MENA-r398-tx-m, EE-r263-tx-m | on landscape phone cap the card to 100dvh minus `--dock-h` and put the three buttons in one row, or drop the "Head into X? No more energy." line |
| 4 | wonder routes, last section: 433, 434, 436, 437, 386, 387, 388, 398, 399, 400, 401, 412, 413, 414 | 915, 844 | last section | The "Wonder hush / Look closer" sticker card is tall; "Back to section N" and the Route fold end under the dock | ugly | CSA-r433-t2-m, MENA-r400-t3-m, WCA-r413-t3-m | fold the 16-slot sticker row on short screens |
| 5 | road-kind routes: 270, 271, 292, 293, 429, 430, 263, 378, 382, 383, 384, 388, 267, 272, 276, 392, 393, 397, 275, 406, 409, 410, 411 (HP numbers: all routes) | 915, 844; kind chip also at 1280 on 9 routes | trail strip | Strip is nowrap + overflow hidden: HP "191/191" and the kind chip (Toll road, Ferry, Flooded, Tunnel, Pass, Overgrown) are cut ("Flo", "Pa", "Tu") and sit under the full-screen button | ugly | CSA-r270-t0-m, CSA-r430-t0-m, CSA-r429-t0-m, MENA-r267-t0-d | `assets/dock.css:247` `.trailstrip`: allow 2 lines, or put `.tkind` before the energy chip and drop the HP numbers on phone |
| 6 | closed first road: 289, 293, 429, 430, 269, 383, 384, 392, 393, 410, 411 | 915, 844 | GPS popover | With the Closed note the popover is taller than the screen: Forget route, Seek something, Pick a place on the map are under the dock | ugly | WCA-r410-gps-m, CSA-r289-gps-m, EE-r269-gps-s | cap `.hubpop .pickbox` to 100dvh minus `--dock-h` with inner scroll, or fold the Warden text in the popover |
| 7 | closed first road: 289, 293, 429, 430, 269, 383, 384, 392, 393, 410, 411 | 1280 | Here page trip strip | The Closed pill is stretched into a ~240 px red bar | ugly | CSA-r289-here-d, EE-r383-here-d | `.closedtag` inside the strip: flex none, width auto |
| 8 | 411, 289 (long names) | 844 | Here page trip strip | "Heading to Drum Cir..." is cut and the Route link drops to a second line | nit | WCA-r411-here-s, CSA-r289-here-s | let the heading shrink with ellipsis before the link wraps |
| 9 | all; worst 269, 289, 477 | all | Routes popover little map | Labels run into each other and off the edge ("Birchbramble Step" over "r of the Grey Wolf K"), "You are here" over a name, the red gate sits on a label | ugly | EE-r269-routes-s, CSA-r289-routes-m, WCA-r477-routesrow-m | `here_routes_map()` in `includes/here_view.php`: clamp label x to the viewBox, shorten names over ~16 chars, put the gate on the far side of the label |
| 10 | seen on 289, 392, 396, 407 (all regions) | all | Go tab map + Map tab (Map v2) | Red gate icons cover place labels ("The Greatca[gate]y", "Rushdel[gate]tmead"), labels overlap each other; the Near panel covers about half the map at 915/844 | ugly | WCA-r407-go-m, MENA-r396-map-m, CSA-r289-gofull-d, MENA-r392-map-s | `includes/map_gates.php` / `map_v2.php`: gate at the road's midpoint, not on the stop; a label collision pass |
| 11 | MENA near the WCA border (273, 392, 396) | 915, 844 | Map tab | The Dunewhisper map shows WCA places (Cloverbottom, Thistleholt, The Greatcanopy, Gorilla Glade) beside Brineburrow with nothing saying they are another region | nit (check intent) | MENA-r392-map-s | dim or tag neighbour-region places |
| 12 | all 71 | 1280 | trail page | Desktop uses the compact phone grid: action buttons (Gather here, Sights, Wander off, Walk to the way on, Sneak, Hunt, Turn back) have 10 px text; caption 10 px, legend 9.9 px, low contrast | ugly | CSA-r433-t2-d | `assets/dock.css:238-239, 252`: keep the 10 px sizes inside the max-height 520px query; 12-13 px on desktop |
| 13 | all 71 | 1280 | trail page, sections 2+ | The Journal fold lands under the dock (only "Journal (1)" shows through the dock art); on section 1 and the arrive card it is under the map and "Region map" touches the dock | ugly | CSA-r433-t2-d, CSA-r270-t1-d vs CSA-r270-t0-d | `dock.css:235` (`.advgrid > .panel`, row 3): give the journal one fixed place above the dock |
| 14 | all 71 | 915, 844 | trail page | Caption 10 px, legend 9.9 px; the map fills down to the dock so both (and "Needs a tool" for the lock on 387 section 3) are off screen | nit | EE-r387-t2-m | `dock.css:238-239`: 11 px, or drop the legend on phone |
| 15 | all | 915, 844 | tap targets under 44 px | Routes rows (`details.hroute > summary`) 21 px; Route fold 18; Journal 17; "List of places" 19; trip strip Set off 36; map Go 36; Full map 36; forget x 36; popover close 36; map +/- 36; "Roads and places" 34; "Show the full list" 32; weather/moon pill 30 (17 at 844); rainforest layer rows 16; full-screen 34 | ugly | WCA-r411-routesrow-m, MENA-r396-map-m, WCA-r406-t0-m | min-height 44px on these summaries and on `.btn.small` in the phone query |
| 16 | all | all | Map v2 text | Place labels 7.3 px on the Go tab map (10 px on the Map tab); world map "Lv 1-15" ruler 5.9 px at 915, 5.3 at 844; Routes little-map labels 10 px | ugly | CSA-r278-gofull-m, MENA-r396-map-m | raise the SVG font-size or the Go map's default zoom; hide the ruler text on short screens |
| 17 | routes with no weather/family card on a stretch, e.g. 292, 378, 380, 386, 387, 428, 434, 435 | all | trail page | The action row sits above the "Tap a lit tile" tip on these and below it on the others | nit | CSA-r434-t0-d vs CSA-r433-t0-d | `dock.css:233-236`: fixed grid rows so `.trailfoot` is always last |
| 18 | mountain routes 383, 384, 389, 392, 393, 399, 429, 430, 431, 436, 437 | all | trail page | "Foothills, about 1,200 ft" card keeps a tall empty dark body when it has one line or none | nit | MENA-r392-t0-d, MENA-r392-t0-s | remove the card's min-height |
| 19 | all | all | first section | A flat colour band (green / grey / sand) down the map's left edge where the map ends | nit | WCA-r274-t0-d, MENA-r266-t0-m | draw border tiles past the edge or clamp the window |
| 20 | 389, 402, 415 | all | trail strip | 5 authored stretches but `routes.steps` = 4: the walk says "Section x of 4" and one stretch is never walked (389's lantern gate is in the 5th) | nit (data) | EE-r389-t3-d | set steps to 5 or cut the stretch in `includes/data/trail_maps/*_30x18.json` |
| 21 | 397, 398, 411 (destination in ruins) | all | Routes row vs trip strip | The row says "in ruins, make it safe first" with no Set off; the trip strip above still offers Set off | nit | WCA-r411-routesrow-s | grey the strip's Set off when the route is locked |
| 22 | all | all | Routes row | "Set off ( ⚡ 1)" has a stray space in the bracket; a closed row's summary wraps to 2 lines at 915 (411) | nit | WCA-r411-routesrow-m | label in `here_route_info()`; nowrap on `.closedtag` |

Not a finding: on toll roads (263, 271, 272, 275) my script skipped the toll question, so the toll card shows on later sections in the shots; in play it is answered on section 1, where its two buttons fit at 915.

The closed marks themselves (red gate, "Closed", reason) are clear and worded the same in the Routes row, GPS popover, Go panel and trip strip on all 11 closed routes; the problems are 2, 6, 7, 9, 10.

## Routes checked (the "all" rows above apply to every route; "fine" = nothing route-specific)

**EE**
- 262 Thistleburrow -> Haynook (3 sections): fine
- 263 Haynook -> Birchbramble Steppe Market (3 sections, toll): see #3 #5
- 268 Birchbramble Steppe Market -> Tussockgate (3 sections): fine
- 269 Tussockgate -> Newtdell (3 sections): see #2 #6 #7
- 378 Thistleburrow -> Hazelthorpe (2 sections, overgrown): see #5
- 379 Haynook -> Mossknoll (2 sections): fine
- 380 Tussockgate -> Fernford (2 sections): fine
- 381 Thistleburrow -> Miregate (2 sections): fine
- 382 Haynook -> Reedby (2 sections, ferry): see #5
- 383 Tussockgate -> Echohollow (2 sections, tunnel): see #5 #2 #6 #7
- 384 Thistleburrow -> Flintknoll (2 sections, pass): see #5 #2 #6 #7
- 385 Haynook -> Painted Egg House (2 sections): see #3
- 386 Tussockgate -> The Amber Woods (3 sections): see #4
- 387 Thistleburrow -> Salt Mine Galleries (3 sections): see #3 #4
- 388 Haynook -> Stork Chimney Village (3 sections, flooded): see #3 #4 #5
- 389 Tussockgate -> Lair of the Grey Wolf King (4 sections): see #3 #20

**CSA**
- 270 Newtdell -> Rushdell (3 sections, flooded): see #5
- 271 Rushdell -> Spicepeak Market (3 sections, toll): see #5
- 278 Heronby -> Cloverburrow (3 sections): fine
- 279 Cloverburrow -> Spicepeak Market (3 sections): fine
- 287 Windstead -> Spicepeak Market (3 sections): fine
- 288 Spicepeak Market -> Poppythorpe (3 sections): fine
- 289 Poppythorpe -> Poppywell (3 sections): see #2 #6 #7
- 292 Spicepeak Market -> Leafmead (3 sections, overgrown): see #5
- 293 Leafmead -> Marshcrest (3 sections, ferry): see #5 #2 #6 #7
- 428 Newtdell -> Hollowby (2 sections): fine
- 429 Rushdell -> Cliffmead (2 sections, tunnel): see #5 #2 #6 #7
- 430 Heronby -> Pinecrest (2 sections, pass): see #5 #2 #6 #7
- 431 Cloverburrow -> Screeden (2 sections): fine
- 432 Windstead -> Floating Flower Market (2 sections): see #3
- 433 Poppythorpe -> The Silk Road Caravanserai (3 sections): see #3 #4
- 434 Leafmead -> Tea Garden Slopes (3 sections): see #3 #4
- 435 Newtdell -> Temple of the Tiger Moth (5 sections): see #3
- 436 Rushdell -> Prayer-flag Pass (4 sections): see #4
- 437 Heronby -> Snowleopard Ledges (4 sections): see #3 #4

**MENA**
- 266 Gullwell -> Gullstead (3 sections): fine
- 267 Gullstead -> The Dunewhisper Market (3 sections, ferry): see #3 #5
- 272 The Dunewhisper Market -> Brineburrow (3 sections, toll): see #5
- 273 Brineburrow -> Cloverbottom (3 sections): fine
- 276 The Dunewhisper Market -> Meadowbrook (3 sections, overgrown): see #5
- 277 Meadowbrook -> Heronby (3 sections): fine
- 390 Gullwell -> Windford (2 sections): fine
- 391 Gullstead -> Prairieden (2 sections): fine
- 392 Brineburrow -> Craghollow (2 sections, tunnel): see #5 #2 #6 #7
- 393 Meadowbrook -> Cragmead (2 sections, pass): see #5 #2 #6 #7
- 394 Gullwell -> Ambercrest (2 sections): fine
- 395 Gullstead -> Amberholt (2 sections): fine
- 396 Brineburrow -> Sandbottom (2 sections): fine
- 397 Meadowbrook -> Spice Souk (2 sections, flooded): see #5 #21
- 398 Gullwell -> The Hanging Garden Ruins (3 sections): see #3 #4 #21
- 399 Gullstead -> Cedar Sanctuary (3 sections): see #4
- 400 Brineburrow -> The Oasis That Moves (4 sections): see #3 #4
- 401 Meadowbrook -> Rose-red Canyon City (4 sections): see #3 #4
- 402 Gullwell -> Tomb of the Sand Scarab (4 sections): see #3 #20

**WCA**
- 274 Cloverbottom -> Thistleholt (3 sections): fine
- 275 Thistleholt -> The Greatcanopy Market (3 sections, toll): see #3 #5
- 280 The Greatcanopy Market -> Hayglen (3 sections): fine
- 281 Hayglen -> Meadowden (3 sections): fine
- 405 Hayglen -> Heronwick (2 sections): fine
- 406 Cloverbottom -> Vineden (2 sections, overgrown): see #5
- 407 Thistleholt -> Lianawick (2 sections): fine
- 408 Hayglen -> Mistcrest (2 sections): fine
- 409 Cloverbottom -> Driftglen (2 sections, ferry): see #5
- 410 Thistleholt -> Pebblenook (2 sections, tunnel): see #5 #2 #6 #7
- 411 Hayglen -> Drum Circle Market (2 sections, pass): see #3 #5 #2 #6 #7 #21
- 412 Cloverbottom -> Mud Mosque Library (3 sections): see #3 #4
- 413 Thistleholt -> Gorilla Glade (4 sections): see #4
- 414 Hayglen -> The Canopy Bridges (4 sections): see #3 #4
- 415 Cloverbottom -> Hollow of the Silverback Spider (4 sections): see #3 #20
- 476 Fenmead -> Fenwell (3 sections): see #1
- 477 Fenwell -> The Greatcanopy Market (3 sections): see #3 #1
