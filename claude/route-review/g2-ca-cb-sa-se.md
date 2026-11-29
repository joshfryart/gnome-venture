# Route review g2: CA, CB, SA, SE (2.9.8, branch ccr-45ffe12f-9cokuo)

Review only, no game code changed. Fresh SQLite install, gnome level 57, every place known.

- Routes: 71 (CA 17, CB 18, SA 19, SE 17). Every section of every route walked (all sections, not a sample): 187 sections.
- Viewports: desktop 1280x800 and phone 915x412 for all; 844x390 for 18 routes (every 4th).
- Trail shots: 597 (each section, plus the Route fold open on section 1, plus 7 walks with a GPS goal behind a closed road).
- GPS shots: 911 (6 of them probes). Per route with the goal set to its far end, no Seals and no tools (so border roads and tunnels/passes are closed): Here page GPS strip, GPS popover, world.php?go= (viewport and full page with the stop list open). Per start place (21): Routes card and region map. Also 13 closed routes again with Seals/tools (open), and 8 long plans (4 to 8 legs) with the closed road in the middle or at the end.
- Automated checks on every shot: horizontal scroll, broken images, HTTP errors, JS errors, text under 11 px, buttons under 44 px (phone), elements off-screen, clipped text, buttons covered by the dock.
- Clean on all shots: no broken images, no 4xx/5xx, no JS errors, no walk refused, every section has its baked art (no fallback map), map box identical on every route (680x529 desktop, 435x338 at 915, 406x316 at 844), no page-level horizontal scroll on the Trail.
- Contact sheets: 62, in `sheets/`. I read 42 of them: all 24 trail sheets, all 18 GPS sheets, and one each of places, open/long-plan, trail-with-goal and 844. NOT read by eye: places-02/04/05/06, trail844-02/03/04, openx-02/03/04/06, gofull-01/02, tdest-02 (their shots passed the automated checks; the layouts are the same as the ones read).

Screenshots: `/tmp/claude-0/-home-user-gnome-venture/30c9491a-86e7-530f-9f28-96d77dd01450/scratchpad/routereview/g2/` (`trail/`, `gps/`, `sheets/`). File names: `r<route>-t<section>-<d|m|s>.png` (d desktop, m 915, s 844), `r<route>-tfold-*` (Route fold open), `r<route>-g1here|g2pop|g3gov|g4go-*`, `p<place>-routes|map-*`, `x<from>to<to>-*` (long plan), `r<id>open-*`.

## Findings

Almost every finding is a layout rule, so it hits every route the same way. "All" = all 71.

| # | Route | Viewport | Where | What is wrong | Severity | Screenshot | Suggested fix |
|---|---|---|---|---|---|---|---|
| 1 | All, worst on closed and long plans (253, 241, 245, 475, 479, 265, 321, 322, 329, 348, 365, 366) | desktop + phone | world.php?go= (GPS route panel under the map) | The route panel sits in the 190 px left column of the "Pick a place" box. Stop names run into the Lv badges ("Maizehollow Market" / "Barleyglen" under "Lv 54"), the closed leg row spills out of the panel, the closed note wraps one or two words a line (about 700 px tall for the 4-Seal text), "Set off" is a 3-line button. | broken | gps/x230to253-g4go-m.png, gps/r253-g4go-d.png, gps/r253-g3gov-d.png | `assets/dock.css:1009` `.gomap` grid: add `body.dock-on .gomap > .destpanel { grid-column: 1 / -1; }` (panel full width under the map), or widen column 1. |
| 2 | All with a closed road (12 routes + long plans) | phone 915 + 844 | GPS popover (📡 GPS) | With the closed note the popover is taller than the screen: the card scrolls, but its lower part is behind the dock (dock z-index 45 over the dialog area), and "Forget route", "Seek something", "Pick a place" are reached only by scrolling inside. Title row is cut at the top. | ugly | gps/r253-g2pop-m.png, gps/r241-g2pop-m.png, gps/probe-hubpop-gps-bottom-m.png | `.hubpop .pickbox` max-height on short landscape: `calc(100dvh - var(--dock-h) - 8px)`; fold the Warden text by default in the popover (`includes/here_view.php` gnav_tools_html). |
| 3 | All with a closed road | desktop + phone | Here page GPS strip ("Heading to X") | The red "Closed" pill stretches into a long empty red bar, and the reason goes to a second line on the phone. "Route" link drops to its own line on long plans. | ugly | gps/r253-g1here-m.png, gps/r253-g1here-d.png, gps/x242to475-g1here-m.png | `assets/style.css:2218` `.destresume span { flex: 1 1 auto }` also matches `.closedtag`/`.closedwhy`. Scope it: `.destresume > span:first-of-type`, and `.destresume .closedtag { flex: 0 0 auto }`. |
| 4 | All with a closed first road | desktop + phone | Here page GPS strip | "Set off" stays green and live although the road is closed (the route panel greys it and says "Closed ·"). Inconsistent. | ugly | gps/r475-g1here-m.png | `includes/destination.php` dest_resume_html: add ` isclosed` and "Closed ·" when `closed_at === 0`, as dest_panel does. |
| 5 | 59 of 71 on the phone; 24 on desktop (every road kind: 231, 241-244, 247-249, 253, 259, 264, 321, 322, 324, 329, 331, 336, 342, 343, 348, 365, 366, 372, 375) | phone + desktop | Trail strip (top line) | The strip is one line with overflow hidden. The road-kind chip (Toll road, Ferry · Petals, Tunnel · lantern, Pass · staff, Overgrown, Flooded, Hazard) is cut or gone; on the phone the HP number is cut too and the full-screen button sits on it. Worst: 247 and 259 (long town name + toll), 242 px over. | ugly | trail/r247-t0-m.png, trail/r247-t0-d.png, trail/r321-t0-m.png | `assets/dock.css:247`: let the title shrink (`.trailstrip > b { min-width: 0; overflow: hidden; text-overflow: ellipsis; flex: 0 1 auto }`) and keep `.tkind` `flex: 0 0 auto`; or allow 2 lines. |
| 6 | Mountain routes (250, 251, 252, 327, 348, 349, 365, 366, 367, 370, 371, 374, 377, 479) | desktop + phone | Trail, weather panel "Foothills, about 1,200 ft" | The panel is a tall dark box, mostly empty (about 95 px of nothing on the phone, 110 px on desktop). Other lands use a one-line pill. Pushes the Route fold down. | ugly | trail/r371-t0-m.png, trail/r250-t0-d.png | `.tfmountain` (`assets/style.css:8394`): find the min-height / empty child and collapse it when it has no rows. |
| 7 | Wonder routes, last section (324, 326, 336, 338, 348, 350, 352, 374, 375) | phone 915 + 844 | Trail, last section | The "Wonder gates" sticker card fills the right column; the walking hint, "Back to section" and the Route fold end up behind the dock. Reachable by scrolling only. | ugly | trail/r324-t2-m.png, trail/r326-t2-m.png | Fold the sticker card (`details`) on short landscape, or cap `.trailfam` height with its own scroll. |
| 8 | All | desktop | Trail, Route fold open | With the fold open the action buttons (Gather / Sights / Wander / ...) and "Region map" go behind the dock; with a GPS goal the toll choice does too. | ugly | trail/r340-tfold-d.png, trail/r244-tdest245-d.png, trail/r248-tdest249-d.png | Put `.trailfoot` above `details.routefold` in the grid (`assets/dock.css:236`), or add bottom padding = dock height. |
| 9 | 240, 244, 248, 252, 264, 474, 478 (goal behind a closed road) | desktop + phone | Trail, Route fold | The Route fold lists the goal ("Shoreford, goal") with no Closed mark. Every other list got one in 2.9.8. | ugly | trail/r240-tdest241-d.png, trail/r474-tdest475-m.png | `includes/maps.php` route_fold_html: add `closed_tag_html()` for a leg `dest_plan()` marks closed. |
| 10 | All | desktop | Trail action buttons | Button text is 9.9 px (Gather here, Sights, Wander off, Walk to the way on, Sneak, Hunt, Turn back). | ugly | trail/r250-t0-d.png | `assets/dock.css:252` font-size 10px -> 12px on wide screens. |
| 11 | All | desktop + phone | Trail legend and caption | "A find / The way on" and the section caption are 10 px; strip text is 10.8 px. | nit | trail/r230-t0-m.png | `assets/dock.css:238-239, 247`: 11px. |
| 12 | All | phone | Trail | Route fold summary is 18 px tall, Journal 17 px, weather pill 17 px (tap targets under 44 px). | ugly | trail/r230-t0-m.png | `assets/dock.css:250, 254`: `min-height: 32px` at least. |
| 13 | All | phone | GPS pages | 36 px buttons: "Set off" in the Here strip, popover Close, "Full map", list "Go", "Forget route" X, "Why?", map + / − / Fit. "Show the full list" 32 px. | nit | gps/r230-g1here-m.png, gps/r230-g3gov-m.png | `.btn.small` min-height 44px under `(pointer: coarse)`. |
| 14 | All | phone | world.php?go= | The route panel starts below the fold; in the first screen the "Forget route" X is under the dock, and at 844 the map "Fit" button is too. | nit | gps/r230-g3gov-m.png, gps/r230-g3gov-s.png | Fixed with #1 (panel full width, above or right of the map). |
| 15 | All (page-level) | desktop | world.php?tab=travel, Fast travel fold | 31 px horizontal scroll: a closed region row ("Closed · Needs ... Seals · Why?") is wider than its column, the "Why?" button ends at x=1301. | ugly | gps/probe-travel-d.png | `.rrow .rgo { flex-wrap: wrap; min-width: 0 }` and let `.closedwhy` wrap. |
| 16 | 365, 368, 371 (Brinewick) and p66 map | desktop | Region map list "Near ..." | A "Go" button is covered by the stop chip of the row. | nit | gps/r365-g3gov-d.png, gps/p66-map-d.png | `.mv2-row` : give the label `min-width: 0` so the chip cannot overlap the button. |
| 17 | Start places 13-68 (e.g. Shoreford, Meadowmere) | desktop + phone | Routes card little map | Place labels pile on each other ("Market of a Thousand Chilies" over "You are here" and "Shoreford"; "Meadow.../You are here"). The red gate itself is clear and covers no label. | ugly | gps/p27-routes-m.png, gps/p27-routes-d.png, gps/p35-routes-m.png | `includes/here_view.php` here_routes_map: shorten labels (ellipsis at ~14 chars) and nudge on collision. |
| 18 | Start places with a closed way out | phone | Routes card | Card is taller than the screen with the Warden note open by default; the closed "Set off" is reached by scrolling inside, lower rows behind the dock. | nit | gps/p27-routes-m.png, gps/probe-hubpop-routes-bottom-m.png | Same max-height fix as #2. |
| 19 | All | phone | Region map (world.php?tab=map) | Map text is tiny: "Lv 45-55" 7 px, "not yet visited" 10 px, region names 11 px. | nit | gps/p25-map-m.png | Larger font in the level ruler of the map SVG at small widths. |
| 20 | Side routes (all 2-stop folds) | desktop + phone | Trail, Route fold | Both stops show the "?" ghost picture, even the village just left ("you left here"). May be a test artefact (the gnome was placed, not walked there). Check on a real walk. | nit | trail/r365-tfold-m.png | `includes/stop_art.php` stop_art_route_img: treat the from stop as visited. |

Counts: 1 broken, 11 ugly, 8 nit.

Not a finding: closed/gate marks themselves. The red gate pin on the region map and the Routes card, the "Closed" pill plus reason in the route panel, the popover and the Routes card rows are all present for every closed road (241, 245, 475, 253, 479, 265 by Seal; 321, 322, 329, 348, 365, 366 by tool), with the right reason, and gone once Seals/tools are held (r*open shots). 249 (Palmknoll to Thistlebottom, CB to SA) shows no Closed mark with no Seals: the game's rule lets it through, the mark agrees with the walk.

## Routes with nothing beyond the shared findings above

Each was walked section by section at 1280x800 and 915x412 and its GPS views shot. Art loads, map fits, no clipping other than the numbered shared rules.

CA
- 230 Larkbrook to Poppynook: fine (shared #8, #10-13 only)
- 231 Poppynook to Maizehollow Market: #5 (toll chip cut)
- 240 Maizehollow Market to Meadowmere: fine
- 241 Meadowmere to Shoreford: #1-5 (closed, ferry chip cut)
- 244 Maizehollow Market to Jadedell: #5
- 245 Jadedell to Barleyglen: #1-4 (closed)
- 317 Larkbrook to Frondthorpe: fine
- 318 Poppynook to Orchiddell: fine
- 319 Meadowmere to Saffroncrest: fine
- 320 Jadedell to Scorchburrow: fine
- 321 Larkbrook to Stonethorpe: #1-5 (tunnel, closed without lantern)
- 322 Poppynook to Flintcove: #1-5 (pass)
- 323 Meadowmere to Market of a Thousand Chilies: fine (long name fits the strip on desktop)
- 324 Jadedell to The Stepped Seed Temple: #5, #7
- 325 Larkbrook to Jaguar Root Caves: fine
- 326 Poppynook to Cenote of Echoes: #7
- 327 Meadowmere to Smokecap Caldera: #6

CB
- 242 Shoreford to Breezehollow: #5
- 243 Breezehollow to The Sunsprinkle Isles Market: #5
- 248 The Sunsprinkle Isles Market to Palmknoll: #5
- 249 Palmknoll to Thistlebottom: #5
- 329 Breezehollow to Foamknoll: #1-5 (pass)
- 330 Palmknoll to Saltgate: fine
- 331 Shoreford to Lianacombe: #5
- 332 Breezehollow to Canopybottom: fine
- 333 Palmknoll to Heronholt: fine
- 334 Shoreford to Mireburrow: fine
- 335 Breezehollow to Driftwood Tavern: fine
- 336 Palmknoll to Sunken Gnome Galleon: #5, #7
- 337 Shoreford to Turtle Nesting Beach: fine
- 338 Breezehollow to The Singing Waterfall: #7
- 339 Palmknoll to Mangrove Root Maze (4 sections): fine
- 340 Shoreford to Lair of the Hurricane Crab: fine
- 474 The Sunsprinkle Isles Market to Sandpipergate: fine
- 475 Sandpipergate to Fenmead: #1-4 (closed)

SA
- 246 Barleyglen to Windwell: fine
- 247 Windwell to The Rainroot Reaches Market: #5 (worst strip)
- 250 Thistlebottom to Flintburrow: #6
- 251 Flintburrow to The Rainroot Reaches Market: #6
- 252 The Rainroot Reaches Market to Highcove: #6
- 253 Highcove to Palmgate: #1-5 (closed, longest reason text)
- 342 Windwell to Figknoll: #5
- 343 Thistlebottom to Frondstead: #5
- 344 Flintburrow to Canopyglen: fine
- 345 Highcove to Scorchby: fine
- 346 Barleyglen to Duneford: fine
- 347 Windwell to Gaucho Gnome Ranch: fine
- 348 Thistlebottom to The Sky City Ruins: #1-7 (pass, mountain, wonder)
- 349 Flintburrow to Condor's Crag (4 sections): #6
- 350 Highcove to Pink River Dolphin Pools (4 sections): #7
- 351 Barleyglen to Anaconda Hollows (4 sections): fine
- 352 Windwell to The Mirror Salt Flat: #7
- 478 The Rainroot Reaches Market to Stoneden: fine
- 479 Stoneden to Pinecombe: #1-4, #6 (closed)

SE
- 258 Brinewick to Driftmead: fine
- 259 Driftmead to Olivewhistle Shore Market: #5
- 264 Olivewhistle Shore Market to Sprayglen: #5
- 265 Sprayglen to Gullwell: #1-4 (closed)
- 365 Brinewick to Cliffbrook: #1-6, #16 (tunnel)
- 366 Driftmead to Screebottom: #1-6 (pass)
- 367 Sprayglen to Screemere: #6
- 368 Brinewick to Atollmead: #16
- 369 Driftmead to Turtlenook: fine
- 370 Sprayglen to Cragholt: #6
- 371 Brinewick to Echonook: #6, #16
- 372 Driftmead to Olive Press Piazza: #5
- 373 Sprayglen to Lemon Grove Monastery: fine
- 374 Brinewick to Goat Path Vineyards: #6, #7
- 375 Driftmead to The Labyrinth Isle: #5, #7
- 376 Sprayglen to Pirate-gull Grottoes: fine
- 377 Brinewick to Forge of the Cinder Wyrm: #6

Limits: night/weather state was whatever the game clock gave; no fight, toll-answered or camp states were shot; walks went a to b only (not the reverse direction); causes named in "Suggested fix" are read from the CSS/PHP, not tested.
