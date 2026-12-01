# Gnome Venture: LIVE TO-DO (open items only; reviewed 2026-12-01; main = 2.9.90, live = unconfirmed (Josh tests on a test site)). History: `claude/todo_history.md`. Tests to-do: `claude/todo-tests.md`

Rules: add new items here only. Tick or delete when done, and MOVE finished blocks to `claude/todo_history.md` (newest on top). STANDING RULE (Josh, 2026-11-05): after every change or release, update this file. Items marked (2.7.x) were carried from older lists and not re-verified: check before building.
## Latest: 2.9.90 on main (shipped 2026-12-01, PR 121, merge d63c29997; manifest `tests/manifests/2.9.90.txt`; slim zip needs 2.9.87 or newer). 2.8.85 to 2.9.90 summarised in `claude/todo_history.md` (block "2.9.90"); details in CHANGELOG.
- 2.8.85-2.8.101: the Hollow built (Seals + Standing, 540 lasting marks, World v2, Journey v2, town states, seed ladder, stop pictures, Sights v2, Maplewold side quests, Map v2) and ON by default from 2.8.101; test-site sign-in by POST (`mainlogin.php`).
- 2.9.0-2.9.11: 75% landscape dock, status popover tabs, day = the gnome's own game days, every closed road / Seal door / tunnel / pass marked Closed with the red gate, shorter Warden.
- 2.9.81-2.9.84: wander scroll, stop card Repairs bar, result card waits for the replay, Trail strip pinned, Known at the Stalls leaf, all 540 perks do what their text says.
- 2.9.85-2.9.88: puzzle table look (`pfight_table`, off by default), slim Heading-to strip, Gather belt column, mid-route wander shows the scroll.
- 2.9.89: perks give at least 1, Wren's last page, Hearth layer, Wren letters, settings export / import, portrait status sheet, puzzle Sights, map labels / notes / region chips, fog + old-perk retirement + delve redo ON, delve moods and keepsakes, tap-skip every turn, Do here lists every act without a reload.
- 2.9.90: Rebuild the area (act times by kind, act animations, repair crates at 33/66/99, Rebuild % + 5 milestones, repair leads; 5 new settings, all on) and the art wiring + 257 PNGs.
- Test site: updates go on through Admin > Update with slim zips (`bash tests/build_update.sh <ver> <base> <outdir> slim`; a zip goes on its base version or newer). Version numbering is 2.9.x (2.9.11 jumped to 2.9.81); bump the version for every zip Josh installs (cached `?v=` scripts).
- CI on PR 121 merge (run 46682965562): Upgrade, MySQL and Lint jobs pass; every SQLite shard fails on the known suites (list in `claude/todo-tests.md` b).

## A. Owner picks / decisions waiting
- Rebuild the area, from `claude/rebuild-sim.txt` (owner reads it before it goes live): (1) Mistmoor `{a}` Sphagnum Moss and `{b}` Cottongrass grow only in zone 4: reachable at L24, area entry L15; Rainroot `{a}` Palm Trunk / `{b}` Fiddlehead Ferns only zone 3: L31, entry L25. Pick: move the gatherable, lower the gate, or accept. (2) Coralscatter goods 8580 Petals for the area (780 a stop), 22 rare finds, 33 meals: ok? (3) 2-energy acts 60 min (plan: 45 now, 60 after the sim; fallback 45). (4) Whole 14-area rebuild 123 game days with crates vs 87 without (+41%; tier 5 +95%): ok?
- Tier-0 stop adoption counts as a Hearth? (decide)
- Wren's arrival letter for gnomes already in an area when 2.9.89 shipped (now: none sent back).
- Portrait status sheet: add a Rest row when tired? (`?dock=off` unchanged either way.)
- Puzzle Sights: a miss pays half and the Sight rests; alternative = a no-cost retry; and should a stat add luck? (decide)
- Maplewold region chips: 91 of 165 rows carry one; ok or quieter?
- Retired 7-day perks: 10 Petals per day left (max 210): ok?
- Perk rounding (`claude/perk-rounding-decision.md`): confirm the "raised figures" reading (texts where the stated % was raised to the cap because the at-least-1 minimum was the whole effect).
- Do here: a met act vanishes or stays greyed "done today" (now greyed, last); paging at 7 tiles (More / Back) vs one scrolling strip.
- Fights (table look): slow phones (<20 fps) get still pictures instead of the rigged actors; zoom is off with the table on. Both ok?
- Delve: Fynbos Fire Trails and Red Rock Songlines have no mood (hazard only); cave-ins not built; Hollow Peak has no authored floors (generated only); 8 authored floors a delve vs plan 12; prowler catch rule (adjacent = fight a level above) and keepsake chance `dv_loot_pct` 30%; floor names, titles and rule lines are DRAFT.
- Map notes layer labels are Repairs / Larder / Cheer / Done / Off (confirm); icon-only toggles on a landscape phone?
- Stop art: shops-street hotspots not checked by eye; 6 stoptiers (mill-1, workshop-1..4, spring-3) kept as before (their redraws were broken).
- Confirm on the live world: 8 base creature rows got region windows (boot step `creature_windows_2708`); Hollow jar second-week sizing check.

## B. Code / bugs open
- World map page about 1143 px wide on a phone held upright (Chromium mobile emulation; existed before 2.9.89): horizontal scroll.
- The "Rebuilt" act-fx milestone banner briefly covers the stop title at 915 px wide.
- Rest stop card / town acts: act effects wired in 2.9.90 (`hubscene.js` rest card handler, `includes/town.php` `rb_fx_note`); not seen by eye on either (see `claude/todo-tests.md` d).
- Delve overlay tiles and prowler tokens are drawn at about 1.8x (42 px tiles; `image-rendering: pixelated` rule added in `style.css`): check sharpness, maybe redraw at 2x.
- Known pre-existing failing suites: list and causes in `claude/todo-tests.md` (b). Not fixed. Also: CI's `RETRY_SUITES` line in `.github/workflows/ci.yml` has 10 names after the `#` (a YAML comment), so they get no retry.
- Puzzle combat 2.8.78 to 2.8.84, open: (1) pink dots on pieces on Josh's desktop: NOT reproduced; if they persist get a zoomed screenshot, OS and screen scaling, and try Piece effects Off. (2) Result card tool-durability bars empty in tests (6/28 should show a fill): cause not found. (3) Quick turns is Off by default in code; Josh may have it on; no reset done (decide). (4) Puzzle box page at sideways phone sizes never checked (`PFSKIPBOX=1` skips it). (5) `tests/pbox_v1.sh` full run about 10 minutes.
- Puzzle combat timings are set for 1x: `claude/puzzle-combat-timings.md` (1x, 1.25x, 2x, Skip; "Your turn" banner 2.35 s at 1x).
- `aseprite-source/v3/creature25/gen.lua` would overwrite swapped rigs: do not rerun blind. dung-beetle fails the rigkit pivot lint.
- treks: passes locally but takes about 7.5 minutes against `ci_suites.sh`'s `timeout 600`; lower `AUDIT_N` or split if it bites. puzzle_pals greys the dock Pals entry as "soon" when closed or for guests (owner may prefer omitting it).
- `game/includes/data/trail_maps.json` kept (DECIDED 2026-11-26; old 22x7 reference for tests): Admin "Trail maps check" reports it as live; silent 22x7 fallback if a region file fails validation.
- (2.7.x) Puzzle combat: no human play session; creature card on a phone; Almanac pages for 231 creatures; player-text / tone review; phone performance of 117+ rigs unmeasured.
- (2.7.x) Sights balance untested; decor needs a real yard check. Treks open: scenes Gloomtooth intro / Sorrel's door / signpost riddle, Thorny / Bramble, respec, Lanternroot crop, hats / stamp / trophy, Snail Trail 3rd puzzle game.
- Ideas: preset postcards, follow a friend's trail, seed lineage, satchel split stacks by quality, crop economy (`price_base_pct` 60 to 70), cPanel cron for reminder emails, /testvault/. SMTP untested live.

## C. Wearables / Closet open (2.7.x)
Open: nothing browser-tested (Closet, avatar art); the 42 outfitter-staff portraits (`ph/npc-<slug>.png`) are placeholders: draw real ones; 1-7 worn pieces and Lined untested; human playtest needed. By design: non-slim My Gnome keeps the Wearing panel.

## D. Art open
Method: `aseprite-source/v3/HANDOFF.md`, `claude/art-audit.md`, Hearth Pop / Stitched Toy. Contract: `claude/art-wiring-contract.md` (drop a PNG, it shows; missing = emoji). Delete `obj/lm-*.png` before re-baking.
- DONE in 2.9.90 (commit a24eda08c, 257 PNGs): perks A + B (102), act sprites, keepsakes and banner pieces (58), delve tiles / tokens / chips (33), delve keepsake items (15), 6 info icons (olive badge, spider web, tea price, 1x + 2x), Wren's desks and 2x flags.
- Weakest redraws: condor_country, tall_neighbours, stripes_in_the_shade, `ico-spider-web` at 16 px, walked_one_to_the_sea, the_fox_comes_back, cart mark at 16 px, scaffold banner tile busy at 1x, keep-esa / keep-ea / keep-csa, stamp text unreadable under 32 px, whisker tuft (snow leopard keepsake), curved rail ties, desk sketch 5 px.
- Not drawn: info icons of contract section 7 still missing: `ico-never-done` (10x10), `ico-reed-sprig`, `ico-guinea-fowl`, `ico-night-flower`, `ico-sundial`, `ico-songline-dot`; perk list C s6b pages (when written); season egg art checked in game.
- Not checked in game: tile-walk perk looks, spring-scene overlays (`star_tile_floor-<scene>`), mood chips / rails on a live delve, rain-only yard perks.
- Trail ground for the other 11 regions is stand-in (coast / tundra / forest reused). Lair sleeper taupe fix lives in the 7 sprites only: generator `claude/tile-art-v3-proposal/landmarks_endpieces.py` `RAMP["dusk"]` is still purple.
- Weak items kept: tomato (Josh may swap), stone-wall-end; moth 1 sprite ruff may still be busy.
- Optional: wander-step-back, street / door animation, season variants, Cat Fish lane F, cheer pose, glint-only popover scenes r_ee_stove_ledge / r_sa_frost_potatoes, more stat icons, per-villager doors, per-village pictures, town repaints, `map/` 16px tiles.

## 6. WATCH / SMALL
- Admin upload `uploads/items/<slug>.png` shadows `assets/img/ph/` (reason an item can show old art).
- Trek map: open-zone walls flat grey; long walks enter from phone-window edge. Travel card 'via X' truncates at 390px.
- Balance: week 1 ~8.5k earned vs ~7k sinks; days 1-3 flush; cosmetics have no level check; harvests ~73% of XP. Region-wide charges (2.9.84) fire anywhere in their region once a game day: flag for the balance pass.

## 7. PARKED (Josh: not now)
Combat intent/Guard, KO cost on road fights, Inbox, growing villages, caravans, more festivals, Duck Pond animal.

## 8. WORKING NOTES
- Tests: how to run, known failures, flaky list, manual checks: `claude/todo-tests.md`.
- Waves: writer subagent per region drafts into scratchpad, lint (`tools/lint_road_events.py`, `tools/lint_stop_acts.py`), merge, fix pack-count tests (`tests/roadlife.php`, `tests/roadkinds.php`).
- CSP: no inline styles. `choice_row()` escapes text: pass plain text. Anchors with `color: inherit` in felt cards: use `--gx-felt-ink`.
- Rebuild the area: optional files loaded by `rb_load()`; a missing file or a switch at 0 = feature off (`claude/plan-rebuild-final.md` section 4).
- Windows release builds: `build_update.sh` breaks on spaces, relative output dir, CRLF; use a space-free out dir.
- Branch hygiene: see `claude/branches.md`; do not clean old branches without asking.
- Icons: emoji are swapped for drawn icons by `ico_swap`. JS must not overwrite icon markup; change only text nodes.
