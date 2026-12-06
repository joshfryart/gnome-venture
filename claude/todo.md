# Gnome Venture: LIVE TO-DO (open items only; reviewed for stale 2026-11-26; main = 2.9.100 (PR 125 merged); Josh's test server is on 2.9.100, told 2026-12-06). History: `claude/todo_history.md`

Rules: add new items here only. Tick or delete when done, and MOVE finished blocks to `claude/todo_history.md` (newest on top). STANDING RULE (Josh, 2026-11-05): after every change or release, update this file. Items marked (2.7.x) were carried from older lists and not re-verified: check before building.
## NEXT VERSION NUMBER (Josh, 2026-12-05): the next update after 2.9.100 is **3.0.00** (written that way).
## Latest: 2.9.100 (2026-12-05, PR 125 merged, branch `ccr-eae2bdcc-tjrqe8`; slim zip `releases/GnomeVenture-2.9.100-web-update.zip`, built against 2.9.89): puzzle table look, desktop "versus bar" layout (mockup A of `claude/mockups/desktop/`). Notes: `claude/plan-puzzle-table.md`.
## Before: 2.9.99 (2026-12-05, PR 124 merged, branch `ccr-b08cbe19-k0o8rc`; slim zip `releases/GnomeVenture-2.9.99-web-update.zip`, built against 2.9.89, carries 2.9.90 to 2.9.99). 2.9.97 two-flanks landscape phone table layout, 2.9.98 table replay animations, 2.9.99 the 28 suites red on main fixed + 6 game fixes: see `claude/todo_history.md`.

## A. Owner picks / decisions waiting
- Stop art: DECIDED (Josh, 2026-11-27): route cards stay without the gnome; the lair route card keeps its glowing eyes. Still open: 6 stoptiers (mill-1, workshop-1..4, spring-3) kept as before (their redraws were broken).
- DONE unreleased (after 2.8.76, in `gardens.php` `building_peek`, `tests/cook.sh` updated, cook 158 ok): a visitor smells the LAST-COOKED dish (Josh, 2026-11-27): kitchen peek reads "Something is bubbling away and it smells of <last-cooked dish>"; the pot's own dish is only the fallback when no dish was cooked yet. Note `users.last_cooked_id` is set when a dish is collected. Fair dock Enter: CUT by owner.
- Rigs: all 124 redrawn and swapped (2.8.73). DECIDED (Josh, 2026-11-27): leave the 69 weaker pals and the old `mini-<slug>.png` rigs as they are. Harness notes: cistern-newt unchanged; dung-beetle fails the rigkit pivot lint.

## B. Code / bugs open
- Puzzle table desktop, open after 2.9.100: the board is fitted twice after each rebuild (second fit 1 to 1.6 px different, 60 to 450 ms later; one bare oversized board frame seen once in a Trail-map trace); bar hint over the environment block for 7 s on turn 1; turn banner over the hint line for 2 s.
- Puzzle table, open after 2.9.98 (all need `pfboardv1.js`, Josh's call): creature piece's number up to 0.4 s before it lands (reveal + score on one timer; proposed split `pfv-place` event); replay can start before the table is built on a slow phone; animation lengths do not scale with 1x / 1.25x / 2x; struck shows the fire pulse; use-up per chain; quick-aim "undefined" text. Not traced: win / defeat mid-chain, a real lost turn, Undo / Flip / Pass, 2x, real phone / Safari. Turn banner crosses the board 1.4 s.
- Open after 2.9.99: `.toasts-tiny` 240 px width is out-ranked while a fight scene is up (stays 300 px). `delve_v2_play` failed once on CI (a click blocked by an `<h1>`; not reproduced in 4 runs side by side; cause unknown). `pfstage` failed 1 run in 5 under load (`[phone] wander (nomap): Let's fight brings the second set of pieces`, 4 s limit). `puzzles.sh` and `beds.sh` use fixed `/tmp` paths, so two runs at once collide. Stray `}` at `game/assets/dock.css:504`.
- CI retry list (TOLD Josh 2026-12-05): names added since `pfdeck_v1` sat behind a YAML comment and were never retried; 2.9.99 put them back (settings_transfer dock_sheet_portrait sights_puzzle leaf_scope map_labels map_notes delve_v2_play pf_tapskip dock_do_here) and added `pfstage`.
- Puzzle table hardening pass DONE unreleased (2026-12-03, branch `ccr-94b0a29b-q1zswb`): desktop three-up layout, one-height actors as they stand, no layout shift on pick / place, every window size has a layout, 44 px taps, regression test `tests/pftable_layout.sh`; notes, pictures in `claude/table-ui-final.md`.
- Puzzle table (2026-12-03, later): placed pieces now lie FLAT on the tilted board (a throw still flies upright and flattens on landing); `pftable.sh` and `pf_tapskip.sh` pass; `pftable_layout` 4x4/5x5 pass for 7 creatures (layout test skips the legend tap check when the fight is already over). Open: desktop 4x4 gnome/creature height gap up to 5 px (art padding); phones lack info-over-actors; `pftable_perf.js` times out waiting for a lit spot in this container (also on 82ea81c9, so not from the flat change).
- Puzzle table look, portrait phone layout BUILT (unreleased, setting `pfight_table`): hand up under the board, one-size actors, seat-driven board, action buttons as puzzle pieces (variant A); see `claude/plan-puzzle-table.md` "Portrait phone layout". Landscape phone layout BUILT too (rails: wide stage, one-size actors, Played list back in the rail, piece chain wrapped after End turn; 360 End turn and the card-beside-options fixed). Desktop layout BUILT too (board centred, hand in the stage's front strip, one-size actors that never shrink for the board, Played list back in v1's column, piece chain with words; plan "Desktop layout").
- DECIDED (Josh, 2026-11-26): keep `game/includes/data/trail_maps.json` (old 22x7 reference for tests; not live, all 246 routes overridden by `data/trail_maps/*_30x18.json`). Known: Admin "Trail maps check" reports it as live; silent 22x7 fallback if a region file fails validation.
- Puzzle combat 2.8.78 to 2.8.84, open: (1) Result card tool-durability bars show empty in tests (6/28 should show a fill): cause not found. (2) Quick turns is Off by default in code; Josh may have it on for his account; no reset was done (decide). (3) The Puzzle box page at sideways phone sizes was never checked (a test timed out there; `PFSKIPBOX=1` skips it). (4) `tests/pbox_v1.sh` full run is about 10 minutes with `PFVP` / `PFRULES=new` / `PFSKIPBOX=1`.
- Puzzle combat timings are set for 1x (Josh): `claude/puzzle-combat-timings.md`; speeds 1x, 1.25x, 2x, Skip (1.25x = 1x / 1.25, 2x = the old times); taps work during the Your turn banner. The "Your turn" banner is 2.35 s at 1x.
- Trail Hunt (Josh asked): 7.5% per tile on floor, 18.75% on rough, Sneak 1.2%, no pity counter (`quiet` is counted but unused); Josh said it is fine as is.
- `aseprite-source/v3/creature25/gen.lua` would overwrite swapped rigs: do not rerun blind.
- treks: passes locally (0 FAIL) but takes about 7.5 minutes (`trek_audit_ch3b.php` is most of it) against `ci_suites.sh`'s `timeout 600`: watch for load timeouts, lower `AUDIT_N` or split if it bites. puzzle_pals dock fix greys the Pals entry as "soon" when closed or for guests (owner may prefer omitting it).
- Flaky under load: sinks097, game_clock.sh, catfish, puzzle_pals, tour, roads, pfboard, pfdeck_v1. Do not add to `RETRY_SUITES` without telling Josh.
- Never run: full CI on a phone-class check. Idea: cPanel cron for reminders.
- (2.7.x) Puzzle combat: no human play session; creature card on a phone; Almanac pages for 231 creatures; player-text / tone review; phone performance of 117+ rigs unmeasured.
- (2.7.x) Sights balance untested; decor needs a real yard check; Almanac `npc:` keys probably moot (migration removes them). Treks open: scenes Gloomtooth intro / Sorrel's door / signpost riddle, Thorny / Bramble, respec, Lanternroot crop, hats / stamp / trophy, Snail Trail 3rd puzzle game (Ch IV-VI and trailmate 8 struck).
- Ideas: preset postcards, follow a friend's trail, seed lineage, satchel split stacks by quality, crop economy (`price_base_pct` 60 to 70), cPanel cron for reminder emails, /testvault/.

## C. Wearables / Closet open (2.7.x)
Open: the 42 outfitter-staff portraits (`ph/npc-<slug>.png`) are placeholders (folk portraits plus a tape-measure sash and pin cushion): draw real ones; 1-7 worn pieces and Lined untested; human playtest needed. By design: non-slim My Gnome keeps the Wearing panel. Closet picker is an in-page dialog, demo / sims feed `worn`, 42 legendary sim (`claude/balance-legend-sim.md`).

## D. Art open
Method: `aseprite-source/v3/HANDOFF.md`, `claude/art-audit.md`, Hearth Pop / Stitched Toy. Delete `obj/lm-*.png` before re-baking.
- Trail ground for the other 11 regions is stand-in (coast / tundra / forest ground reused); landmark sprites mostly drawn. Lair sleeper taupe fix lives in the 7 sprites only: generator `claude/tile-art-v3-proposal/landmarks_endpieces.py` `RAMP["dusk"]` is still purple, so a re-bake brings it back.
- Weak items: tomato kept on purpose (Josh may swap); ginseng seed looked fine on review; stone-wall-end left as is (a redraw was not clearly better). 2.8.75 redid moth 1, butterflies 1-3, tortoise shells, stuffed-peppers-goat. Moth 1 sprite ruff / antenna barbs may still be a touch busy.
- Optional: wander-step-back, street / door animation, season variants, Cat Fish lane F, cheer pose (needs arm-up gnome cut), glint-only popover scenes r_ee_stove_ledge / r_sa_frost_potatoes, more stat icons, per-villager doors, per-village pictures (2 exist), town repaints, `map/` 16px tiles.

## 6. WATCH / SMALL
- Admin upload `uploads/items/<slug>.png` shadows `assets/img/ph/` (reason an item can show old art).
- Trek map: open-zone walls flat grey; long walks enter from phone-window edge. Travel card 'via X' truncates at 390px.
- Balance: week 1 ~8.5k earned vs ~7k sinks; days 1-3 flush; cosmetics have no level check; harvests ~73% of XP.

## 7. PARKED (Josh: not now)
Combat intent/Guard, KO cost on road fights, Inbox, growing villages, caravans, more festivals, Duck Pond animal.

## 8. WORKING NOTES
- Playwright test method: throwaway SQLite install (copy `game/`, delete `data/`, run `tests/walk.sh`, `php -S` with `tests/router.php`); unique `PORT_BASE` per suite run; session cookie `garden_sess`; touch drag via CDP `Input.dispatchTouchEvent`.
- Waves: writer subagent per region drafts into scratchpad, lint (`tools/lint_road_events.py`, `tools/lint_stop_acts.py`), merge, fix pack-count tests (`tests/roadlife.php`, `tests/roadkinds.php`).
- CSP: no inline styles. `choice_row()` escapes text: pass plain text. Anchors with `color: inherit` in felt cards: use `--gx-felt-ink`.
- Windows release builds: `build_update.sh` breaks on spaces, relative output dir, CRLF; use a space-free out dir.
- Branch hygiene: see `claude/branches.md`; do not clean old branches without asking.
- Icons: emoji are swapped for drawn icons by `ico_swap` (e.g. 🪙 shows as the petal). JS must not overwrite icon markup; change only text nodes.
- Released: 2.7.00 (2026-11-15), 2.7.01 to 2.7.04 (2026-11-16); details in CHANGELOG. Wearables + Tailor stay behind `pfight_v1`.
