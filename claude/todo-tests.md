# Gnome Venture: TEST TO-DO (main = 2.9.90, 2026-12-01). Live list: `claude/todo.md`. History: `claude/todo_history.md`

Rules: tick `[x]` when done and move finished blocks to `claude/todo_history.md`. Do NOT fix a known failing suite without asking Josh. Do not add to `RETRY_SUITES` without telling Josh.

## a. How to run
- One suite by hand: `T=$(mktemp -d); cp -r game $T/game; rm -rf $T/game/data $T/game/config.php; mkdir $T/game/data; bash tests/walk.sh $T/game 8781 tests/router.php` (prints `installed`; player `sprout`, admin `admin`). Then serve: `php -d session.save_path=/tmp -S 127.0.0.1:8782 -t $T/game tests/router.php`. Session cookie `garden_sess`; touch drag via CDP `Input.dispatchTouchEvent`.
- The CI way (each suite gets its own copy of game/ and its own port, self-installing suites skip walk.sh): `DEFAULT_SUITES='a b c' PORT_BASE=9100 SHARD=1 SHARDS=1 bash tests/ci_suites.sh` (or name the suites as arguments). A unique `PORT_BASE` per parallel call (10 ports a suite).
- Max 7 suites per call (one call runs them one after another; a browser suite takes 1-10 min; `pbox_v1` about 10, `treks` about 7.5 against `timeout 600`).
- Full run = 4 shards like CI: the `DEFAULT_SUITES` list from `.github/workflows/ci.yml` with `SHARDS=4 SHARD=1..4`, 4 calls, distinct `PORT_BASE`. 232 suites in the CI list, 293 `tests/*.sh`.
- A suite that fails under load: run it again ALONE before calling it broken.
- Hollow switches: `ci_suites.sh` installs walk.sh suites with `HOLLOW_OFF` (marks, seals, world v2, journey v2, town states, map v2, fog, perk retire, delve v2 = 0); each Hollow suite switches its own on. Self-installing suites play with the defaults.
- Disk: `game/` is 435 MB and is copied per suite; `releases/` is 1.6 GB, `aseprite-source/` 347 MB, `art-review/` 180 MB. For a parallel worktree use a sparse checkout without `releases/ aseprite-source/ art-review/`.
- Browser suites need Playwright + Chromium (`NODE_PATH` with `playwright`). Art suites need `python3-numpy python3-pil`.
- CI reading: `gh run list -b main -L 3`, `gh run view <id> --log-failed`. PR 121 merge = run 46682965562.

## b. Known pre-existing failing suites (do NOT fix here; seen in CI on PR 120 and PR 121, and run locally 2026-12-01)
Local run 2026-12-01 (3 calls, PORT_BASE 9100 / 9400 / 9700): beds, jigsaw, pbox_v1, pf_golive, pfboard_v1_page, pfv1_charm, puzzles, puzzles_daily, region_trails_gates, security190, toast_cover, pfstage, fight_scene_trail, trail_fam_mountain fail with the same lines as CI (deterministic, not load); stops100, stop_card_bar, pfmap, wander_scroll pass.
- [ ] `beds`: 8 FAIL "kitchens in several gardens": `garden.php?t=bld` no longer prints "All your kitchens together: ..." (grep finds nothing, every stacking check reads 0). Older notes: 5 kitchen-pot failures on main since 2.5.x.
- [ ] `jigsaw`: "hub: no Jigsaw card while off (got 1, want 0)": the Puzzles hub shows a Jigsaw card with jigsaw off.
- [ ] `pbox_v1`: "pfboardv1.js is what tools/build_pfboardv1.py builds from pfboard.js (got 1, want 0)": generated file and builder differ (hand edits). DO NOT run `tools/build_pfboardv1.py` blind.
- [ ] `pf_golive`: the scripted road walk ends "stuck at /world.php": no puzzle fight starts, no intro card, fight null (walk steps 0).
- [ ] `pfboard_v1_page`: stage C pre-fight "got '1 0 1 not dealt' want '1 1 1 not dealt'" (creature card / Let's fight) and T21 class rules "got 2132 want 2131".
- [ ] `pfv1_charm`: "control is back after End turn" 16.3 s vs 9.3 s limit (1x) and 8.6 vs 5.2 (2x), then replay order checks (charm turn 2, charm win, defeat) fail; fails on retry too.
- [ ] `puzzles`: "hub: links GIFsaw + 3 coming soon (got '23', want '13')": hub link count changed.
- [ ] `puzzles_daily`: "daily start ok (got false)": daily start refused, then every check cascades (count() of null, modulo by zero in `tests/pz_barrel_solve.php`).
- [ ] `region_trails_gates`: "every region file outside the Maplewold has gates (1 to 3 each)": `na` has 4 (`{"na":4,...}`).
- [ ] `security190`: 8 FAIL lines, same on every commit: trek map (plain, fight, event, crew, milestone, walk) and trek tabs party / pack fail the CSP check (style="", on*=, inline script).
- [ ] `toast_cover`: 3 FAIL at 1280x720: end-scene dodge classes never set (got [false,null,...]).
- [ ] `pfstage`: "browser check": `tests/pfstage.js:118` waits 8 s for `dialog.wanderpop` (the old "Off the Trail" popover; since 2.9.81 / 2.9.88 a wander shows the scroll).
- [ ] `fight_scene_trail`: "nothing floats over the map", "a new journal line is not announced (0)" x2, "running from a wander fight leaves its end scene on the map"; fails on retry too.
- [ ] `wander_scroll`: [844x390] ".ws-head / .ws-slip" overlap; fails on retry too in CI (PR 120 and 121) but PASSED alone locally 2026-12-01: load or Chromium version dependent.
- [ ] `trail_fam_mountain` (not in CI): 1 FAIL "a wrong rhythm counts nothing (4 of 4) 0" (local 2026-12-01); clock-dependent failures noted since 2.7.x (with `trail_fam_forest`).
- [ ] `stops100`: PASSES (CI on PR 121 and local 2026-12-01); was on the old known-failing list (2.6.7x): drop it from the list once it stays green.
- [ ] `stop_card_bar`: PASSES (CI on PR 121 and local 2026-12-01; in RETRY_SUITES): drop it from the list once it stays green.
- [ ] `pfmap`: flaky, not broken: "no chain happened in 30 fights" (PHP latest shard 1 on PR 121); ok on 8.1 and ok alone locally 2026-12-01.
- [x] PHP latest only (8.5): `town_states`, `town_state_banner`, `stop_art_states`, `stop_states_finish`, `seed_ladder`, `seed_ladder_finish`, `maplewold_side_quests`, `area_rebuild`, `art_wiring` fail "printed PHP warnings": `curl_close()` / `imagedestroy()` deprecated since 8.5, called in the test files (e.g. `tests/stop_states_finish.php` 62, 67; `tests/art_wiring.php` 61). Test-side only. FIXED 2026-12-02: every `curl_close($h)` in tests/*.php is now `unset($h)` (same on PHP 8.0+, and the cookie jar is still written when the handle goes), `imagedestroy()` in `art_wiring.php` likewise; no other 8.5 deprecation in the PR 121 logs (game/ had none: `art_upload.php` already uses `unset`).
- [x] `leaf_scope` [915x412] marketday leaf covers `.itm__name` (both PHP, CI only): stale test, FIXED 2026-12-02. The runner's wide fallback font (system-ui = DejaVu Sans) wraps "White Clover Sprig" to 3 centred lines on the 88 px square; the name's BOX then reaches the leaf, its words do not (leaf x 2-18, text x 23-65). The check now tests the name's line boxes (Range rects), not its box; reproduced with `LEAF_FONT='"DejaVu Sans"'` (old check FAILs, new passes; a left-aligned name still FAILs it). Passes alone locally.
- [x] `actfx` [390x844] "InvalidStateError: Transition was aborted ... Viewport size changed" (PHP latest, once): Chromium's cross-document view transition (style.css `@view-transition`) cut short by the emulated phone viewport, not actfx code; FIXED 2026-12-02: filtered like `pftable.js` / `pf_tapskip.js` / `pftable_perf.js` / `pfv1_belt.js` already do. Passes alone locally.
- [ ] Also on PR 121: `trail_mini` passed on retry (PHP latest). PR 120 also: `here`, `pfboard`.
- [x] CI config: `RETRY_SUITES` in `.github/workflows/ci.yml` ends its quote after `pfdeck_v1'`; `settings_transfer dock_sheet_portrait sights_puzzle leaf_scope map_labels map_notes pftable delve_v2_play pf_tapskip dock_do_here` sit after the `#` (a YAML comment) and get no retry. FIXED 2026-12-02: the comment is its own line above, `RETRY_SUITES` now holds 33 suites (all in `DEFAULT_SUITES`, still 232; no suite ever in a past `DEFAULT_SUITES` is missing now).

## c. Flaky under load (run alone before believing a failure)
- [ ] `pf_endwait`, `pf_tapskip`, `pftable`, `gourmand` (once 25 coins off in a wide parallel sweep), `delve_v2_play`, `pfmap`, `trail_mini`.
- [ ] `sinks097` (coins off by 29 once with parallel runs), `game_clock` (`pal_hours_per_sleep`), `catfish`, `puzzle_pals`, `tour`, `roads` (maybe `roadlife`, `roads097`, `roadtext`: road-meeting prompt), `pfboard`, `pfdeck_v1` (line "tool pieces were played in the fight (wear counted)" 1 in 5).
- [ ] `treks` near the 600 s timeout (about 7.5 min).

## d. MANUAL / real-device checks nobody has done
Devices: iPhone 13 (390x844 upright, 844x390 sideways), Galaxy A55 (412x915 upright, 915x412 sideways), a desktop at 1280x800. Dock = sideways phone. Tick per device.
- [ ] Act animations (2.9.90): at a village, do a stop act from Do here and from a picture hotspot; see one effect by the result line (<= 0.8 s), result text first. Tap during it: overlay goes. Phone setting Reduce motion on: one still icon, no bar slide, no banner slide. Slow phone: after a slow first effect, still icons for the rest of the tab. Fill a bar: Mended / Stocked / Merry stamp. Town square act: effect shows. Rest stop card act: effect shows.
- [ ] Crate hand-in end to end (2.9.90), each of 915x412, 1280x800, 390x844: raise a tier 2+ village's Repairs to 33; result says "Repairs held at 33 ... banked"; 📦 tile first in Do here; open the crate row, fold lists exact items; "Give these" with items = bar to 34 + bank paid in, picture changes, crate effect; short satchel = "Crate is short"; second tab submit = "Already handed in"; hand-in after 21:40 and while busy works; button 44 px; no sideways scroll; text >= 12 px. First 4 crates left by Wren.
- [ ] Do here strip (2.9.89): stop with more than 7 acts: More / Back pages, tiles >= 44 px, above the dock; do 4 acts in a row: no page reload, done acts grey and go last, "no energy" label; town.php and Mossbottom Mentors' Hall in the strip; "Too late today (needs 45 min before 22:00)." after 21:15.
- [ ] Puzzle table look (`pfight_table` = admin) on iPhone 13 and Galaxy A55 sideways: throw / land speed feels right, nothing left floating after a skip, actors swap to still pictures on a slow phone, pinch / wheel do not zoom.
- [ ] Tap-skip on touch (2.9.89): every replayed turn (your chain, creature turn, environment) skips on a tap on board / bars / message / stage; a scroll is not a skip; End turn / Undo / hand still work; result card button works at once.
- [ ] Portrait status sheet (2.9.89) at 390x844 and 412x915: tap clock, energy, petals pills: bottom sheet, 16 px gutters, <= 80% height, scrolls inside, 44 px tabs, Escape / outside / ✕ close, focus back to the pill; `?dock=off` unchanged.
- [ ] Map notes layers (2.9.89) on Map tab with Map v2: Repairs / Larder / Cheer / Done / Off toggles, chips clear of names, gates, zoom; stop card with 44 px close; choice remembered; at 915x412 and 390x844.
- [ ] Wander scroll (2.9.81 / 2.9.88): Go deeper unroll 0.9 s, Step back, find animation (flag, seal, gold card, Visit 44 px), mid-route wander; reduced motion; on a 667 px wide phone nothing over the map.
- [ ] Dock at 75% (2.9.3 / 2.9.82): labels >= 11 px, Trail strip tiles >= 44 px, map not under the strip, on a real sideways phone.
- [ ] Puzzle Sights (2.9.89): pick Sight shows the 3x3 board; tap the fitting piece = lucky, full pay; wrong = half + "was the piece that fit", Sight rests; reload = same board; next game day = new board; keyboard and screen reader words.
- [ ] Delve moods on a real delve (2.9.89 / 2.9.90 art): glowcaps (Firefly Caves) light 8 tiles, no torch next to one; rails (Salt Mine Galleries) ride with no torch, drawn rail tiles look sharp; prowler (Mangrove Root Maze) walks its beat, catch = fight a level up, sneak past = find; mood chip icon on the party strip.
- [ ] Delve keepsake drops: first clear always drops; later 30% at guardian chest / signature chest / prowler sneak; item picture (`dvl-*`) in satchel and chest.
- [ ] Rebuild % on an OLD save (grandfather rules): a gnome with latched bars and bars at 90-99 before 2.9.90: 90+ = last gate free + one "Wren left the last crate at <stop>" notice; veteran lesson notice once; latched stays latched; milestones already passed are silent (no Petals, no letter); only later crossings pay. Gnomes with 4+ latches get no free crates.
- [ ] Rebuild % on a NEW save: Maplewold milestones 15 / 34 / 50 / 75 / 100 each pay once with Wren's letter and banner; banner pieces (cart, scaffold, bunting) and keepsake show; "Rebuilder of <area>" title; Warden fold row "Rebuilt N% (does not open doors)"; Rebuild row on the stop card, town banner, Wren's area page, map notes strip, status Now tab.
- [ ] Repair leads: mender lines by bar state (low / held / paid / work / done), away mender = no line but hand-in works; area lead beats once each.
- [ ] Time table feel (2.9.90): play a game day at level ~5 and ~20: how many acts fit before 22:00 (buy 0, quick 10, round 20, sit 30, work 15/30/45/60; town 10/20/40; journey stage 30; inn chores 3 h). Note acts per day; is time the cap from mid game?
- [ ] Settings export / import between two real sites (2.9.89): export on site A (only changed), import on site B: preview statuses, apply, undo; excluded keys (site name, SSO, mail, testing overrides) never travel; the 5 Rebuild switches travel.
- [ ] Admin > Update on a real host from 2.9.87 to 2.9.90 (slim zip): upload, files replaced, boot steps run on first page (`perk_old_retire_2989`, the lair route stretches fix of 2.9.89), no error log lines. On MySQL: `tests/upgrade_check.sh` is SQLite only and CI's MySQL job only installs + migrates twice: an old-release upgrade on MySQL was never run.
- [ ] Art display on every host (2.9.90 PNGs, 1x and 2x, light and dark): garden yard, hovel room, profile avatar, Today header (slim home), tile-walk map, stop scene (spring overlay `star_tile_floor-*`), stop page header flag, Wren's desk (Hearth + Seal), act fx overlay, town banner (cart / scaffold / bunting, keepsake), delve floor tiles / tokens / chips, satchel items `dvl-*`, info icons on shop tiles. Pixel-sharp (pixelated) at 1.8x / 2-3x.
- [ ] Old-save migration checks: old 7-day perks settled once (10 Petals a day left, notice once); fog weather on an existing walk; a v1 delve running at the flip finishes under old rules; stop states for a pre-2.8.101 gnome; seed ladder keeps every seed for old gnomes; `user_items_ever` fill on first shelf with the leaf perk.
- [ ] Carried from before (never seen in a real browser): harvest dialog timing, batch picker, quick turns, run-away buttons, Walk to the way on, Sell all crops, Hovel link, dock Take / Deliver / Rest / Fight, W-badge shop, event banners in the bell, Cat Fish rod upgrades, crew 06:00 pass; SMTP live; cPanel cron for reminders.

## e. Automated test gaps (no test exists)
- [ ] MySQL upgrade from an old release (only SQLite `upgrade_check.sh`; MySQL job = `db_errors.php`, `mwalk43.sh`, migrate twice).
- [ ] Real devices: all browser suites run headless Chromium with emulated viewports / touch; no Safari / WebKit, no real GPU, no real slow phone. `tests/pftable_perf.js` (frame rates) is not in CI.
- [ ] Admin > Update applying a real slim zip over an older install (only `updrollback`, the updater rollback, is in CI).
- [ ] Settings export from one install imported into a different install (`settings_transfer` uses one install).
- [ ] Rebuild the area under two real browser tabs (the race checks in `repair_needs.php` are in-process).
- [ ] Act fx on town acts and the Rest stop card in a browser (`actfx.js` suite covers stop acts at 915x412, 1280x800, 390x844).
- [ ] Rebuild sim (`claude/rebuild-sim.php`) is not a test: nothing fails if the numbers move.
- [ ] D rows (daily charges): covered since 2.9.89 by `stop_marks_charges_rows`; look perks (A6) only checked with placeholder PNGs (`art_wiring`), not the drawn art.
- [ ] 61 `tests/*.sh` suites are not in the CI list, among them: `trail_fam_*` (14), `treks`, `trek_audit`, `game_clock`, `health`, `guest`, `npc_clockwork`, `npc25_wire`, `route_ids`, `upgrade193`, `pfv1_enemy`, `pfv1_newfight`, `pfparts48`, `trail_sights_lint`, `welcome_villages`, `walk` (runs as its own CI step), `upgrade_check` (own job).
- [x] PHP 8.5: test files use `curl_close()` / `imagedestroy()` (deprecated): fixed 2026-12-02 (see b).
