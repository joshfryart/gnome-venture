# Review: plan-rebuild-area.md

Fable, 2026-12-01, against code at 2.9.89 (branch ccr-45ffe12f-9cokuo). Read-only. No code run, no server started, no suite run.
Checked by reading: stop_marks.php, town_states.php, stop_art.php, stops.php, game_clock.php, garden_logic.php (spend_energy), here.php, here_view.php, town.php, includes/town.php, stop_folk.php, rebuild.php, seals.php, settings_transfer.php, functions.php (schema), hubscene.js, dock.js, dock-sheet.js, site.js, pftable.js, data files, tests/ (grep).
Not checked: live setting rows, live saves, real frame rates, any Petal income per day (no sim exists), the 22.6 min mean and "42 acts" figures.

Verdict: NOT safe to build as written. Sections B and D can start after small fixes. C, E, F need the changes below first.

## 1. How each piece attaches

| Piece | Hook (real code) | Storage | Migration on old saves |
|---|---|---|---|
| Act fx payload | `stop_do()` returns `[ok, msg]` only (stops.php:876-1146). Bar lines come from `stop_living_after()` -> `mark_after()` after commit. Needs a request-level collector (`act_fx_note()` static) filled in `stop_do` and `mark_after`, read in `here_do_reply()` (here_view.php:465, new key `fx`) | none (JSON path). Full-page path: session, keyed by a nonce | none |
| Act fx draw | `hubscene.js` Do here submit handler (line 198-246), after `box.innerHTML = res.html`. Rest stop card handler (line 160) too. Town spot cards go through `spot_card_reply()`, not `here_do_reply` | none | none |
| Repair gate state | `mark_bar_add()` (stop_marks.php:168) is the one place a bar rises. `mark_bar_get()` clamps 0-99. `mark_after()` builds the "+N" lines | `stop_prog` row `k = 'gate:repairs'`, `n` = highest gate paid, `data` = `{bank, part:{slug:qty}}`. No new table (k is VARCHAR(60); `stop_prog` is already in fresh_start.php, so reset and delete work) | Lazy, on first read: no row = write `n` = highest gate <= bar now. No boot step (a boot step cannot call `mark_bar_get`, it uses the logged-in gnome's date and runs the old-meter decay) |
| Hand-in action | `local_do()` (local.php) new kind, posted by a `.doblock` so `town.php do=local` + `card=do` works. `here_do_reply()` must accept a non-act slug (today it answers "That is not here any more") | as above | none |
| Crate card | `stop_art_card_html()` (one more row), `mark_bars_html()` (Do tab), `here_extra_list()` new entry type so the dock Do here strip shows a 📦 tile; `here.php?xdo=1` then refreshes it for free | none | none |
| Act minutes | `stops.php:886` (closing check) and `:921` (`spend_energy(..., 'stop')`). `gclock_time_cost()` falls to 0 for an unknown key, so new keys must be in `GCLOCK_TIME_DEFAULTS` or a new `gclock_stop_minutes($a)`. Labels: local.php:64, 71, 196; `gclock_cost_guide()` | settings rows only | none. Live `time_stop` row, if the owner changed it, must stay the fallback |
| Town act minutes | `town_act()` (includes/town.php:315) takes energy with its own UPDATE, not `spend_energy`: no tired surcharge, no busy check, no clock today | settings | none |
| Area Rebuild % | `town_region_parts()` (town_states.php:62) add `b`. `town_state()` short-circuits at Thriving (line 106) and never recomputes, so milestones cannot hang off it | `town_state_best.r_best` exists (INT). Milestones: `stop_prog` on the town, `k = 'rb:<n>'`, same once-only insert as `stop_art_wren_once()` | Old saves above a milestone: see R-09 |
| Wren letters 34 / 75 | `STOP_ART_WREN_LETTERS` + `stop_art_wren_check()` (stop_art.php:586-642), called from `mark_after()` already | `stop_prog` `wren:<event>` | first look records only, as today |
| Warden line | `seal_warden_parts()` (seals.php:221). 2.9.8 fixed it at three short lines + a fold | none | none |
| Leads | `stop_folk_of()` (stop_folk.php:68) for stop leads. Area leads: `quest_chapters.npc_slug` -> `npcs` (journey_view.php:57) | `stop_prog` `lead:<part>:<beat>` (fits 60 chars) | none |

## 2. Issues

Severity: H = breaks saves, exploit, or wrong premise. M = wrong behaviour or confusing. L = polish.

### 2.1 Premise and facts in the plan

| id | Sev | What | Where | Fix in plan |
|---|---|---|---|---|
| R-01 | H | `stop_marks_open` and `town_states_open` are NOT default 0. Schema default is '1' since 2.8.101 (commit 646de2455). The file headers of stop_marks.php and town_states.php are stale. Decision 1 and "ship dark" are moot unless live has a stored '0' row | functions.php:620, 807; plan A, G, H1 | Rewrite A rows and decision 1. Doer 0 still reads live rows |
| R-02 | M | The three flags turned on in 2.9.89 (trail fog weather, `perk_old_retired`, delve redo) are default 1 too. Only `perk_old_retired` touches this plan: with it 0 and marks on, call sites take the larger of old perk and mark. Gates do not change that. With `stop_marks_open` 0 the old meters run (`stop_living_after` line 151) and every new switch must do nothing | stop_living.php:150 | State: all five new switches are inert when `stop_marks_on()` is false. Test each off |
| R-03 | M | Plan says keyframe `gvShake`. The file has `gvshake` (lower case). `gvStamp` and `gvRise` already exist; plan adds `fxStamp`, `fxRise` | assets/style.css | Reuse names that exist. Add only fxArc, fxBurst, fxSwing, fxDrop, fxSweep |
| R-04 | M | Three effects already exist and the plan adds a second copy: bar gain (`.sartc-gain` + fill transition via `gvSartTake`), clock ghost "+60 min" (`timeFx`), energy ghost (`energyFx`). Drawn act strips also exist (`stop_act_anim`, `img[data-anim]`, site.js:1849) and loop on the popover picture, where the plan centres its overlay | hubscene.js, dock.js:944-1020, site.js | B4 "Bar gains" = keep `sartc-gain`, add nothing. Overlay skips when the picture has `data-animating` |
| R-05 | M | "Havens: no change" is wrong. With marks on a haven with a stop type is a stop with its own three bars (`stop_is_place`, `MARK_PLACE_TYPES`), on top of its 4-stage repair | stop_marks.php:74 | State: no gates at havens. Market town: gates or not is a decision (see H list) |
| R-06 | M | Standing has no row for Repairs bars. "Wren's Repair" = journey chapter stages only. A gnome can hold the Seal with Rebuild 0%. The Warden line "46% rebuilt. Standing 61%" shows two numbers and only one opens the door | seals.php:34-40, 298 | Keep Rebuild % out of the Warden's three lines. Put it in the fold as "Rebuilt 46% (does not open doors)" |
| R-07 | L | NA has 12 villages on a World v2 install, 10 without (tests assert 10). Standing counts road villages only; B counts all | seals.php:44, tests/town_states.php:32 | Say N = `town_region_villages()`, whatever it is |

### 2.2 Edge cases

| id | Sev | What | Where | Fix in plan |
|---|---|---|---|---|
| R-08 | H | Old saves at 67-99 with gate 100 unpaid. Grandfather pays 34 and 67 but nobody unlatched is past 100, so a bar at 99 (one act from done) now needs a crate. Feels like a takeaway | C "Grandfather" | Bars at 90+ on first read after ship get gate 100 free. Notice once: "Wren left the last crate at <stop>" |
| R-09 | H | Milestone Petals for old saves is undefined. A gnome already Thriving, or holding the Seal, crosses 15 / 34 / 50 on the first read. Pay all = a lump of 150 x T Petals per area on login. Pay none = they never see them | E2 | First read records the milestones already passed with no reward and no letter (same rule as `wren:rank`). Only crossings after ship pay |
| R-10 | H | Gift counts toward the gate + the A2 mark `first_gift_to_the_stops_folk` gives the gift back = free gate progress every day. Gifts are also one item a day per villager, so it is slow and odd next to a crate | stop_folk.php:182-209 | Drop "a gift counts toward the gate". Hand-in is its own action |
| R-11 | H | The mender can be away (`gclock_npc_away`, 25% a day; `npc_cw_out`) or switched off in Admin. Hand-in only through the folk overlay = bar stuck for a game day with no reason shown. `stop_folk_of($loc)[0]` also shifts if slot 1 is inactive | stop_folk.php:68-73, 189 | Hand-in lives on the stop card, always there. The lead only speaks. Lead = slot order, first active |
| R-12 | H | Bank cap 20 contradicts "no act is wasted". One festival answer act can give 15 x 1.5 x 2 + 2 + 5 = 52 | mark_points, plan C | Either no cap, or cap and say "banked 20 of 20, hand in the crate" before the act |
| R-13 | H | Race: `mark_after()` runs after `stop_do` commits, outside the user lock. `stop_prog_set` overwrites. Two tabs: lost points today; with a bank and a hand-in it can strand banked points or pass a gate | stops.php:1121-1140, stop_marks.php:176-178 | Hand-in in one transaction with `UPDATE users SET id = id` lock and `UPDATE stop_prog SET n = ? WHERE ... AND n = ?`. Bank added with `n = n + ?` SQL. On every bar read: gate paid and bank > 0 = pay the bank in |
| R-14 | M | Partial crate not defined. No undo either, and `rebuild_supply()` takes the cheapest "fine" by itself | C | All or nothing per gate, no partial store. Card lists the exact items it will take. One confirm step. A "rare" need shows which rare |
| R-15 | M | Hand-in costs 20 min: after 21:40 `gclock_closed_reason` refuses it, and a gnome busy with a long job is refused by `spend_energy` | game_clock.php:693, garden_logic.php:337 | Hand-in 0 min (plan row 170). Removes both blocks |
| R-16 | M | Gate at 34 moves the picture change and the town count behind a crate (tiers 2-5). Bar held at 33: w = 0.485, under today's 0.5. "States never come later" is false against today's game | E1, stop_art.php:23 | Reword: sooner with no gate held, later while one is held |
| R-17 | M | `mark_decay` > 0 (default 0) lowers unlatched bars a day. B would go down, and a bar can fall back under a paid gate | stop_marks.php:164 | Gate paid stays paid. Show best B (`r_best`), never a lower one |
| R-18 | M | `town_state()` returns at once when best = Thriving and never updates `r_best`. B milestones 75 / 100 after the Seal would never fire from it | town_states.php:106 | Milestones computed in area_rebuild.php from `town_region_parts`, not from `town_state` |
| R-19 | M | Seed ladder gates read `town_state` (m3 = Maplewold Mending). B in place of R moves those gates | tests/seed_ladder.php:260 | Name it in decision 6. Sim the seed ladder too |
| R-20 | M | "Next area" (75% crate, beat 5) is not one area. NA leads to CA or NWE; tier 3 has four; OC has four ways in | seals.php:25-28 | Crate gives this area's `{b}`, or the gnome picks. Beat 5 names no next lead |
| R-21 | M | Time by energy must use the act's own energy, not the charged one. Marks A1-A3 can make the first act free (`mark_act_charges` rewrites `$energy` at stops.php:920) | stops.php:920-921 | `gclock_stop_minutes($a)` before the charge |
| R-22 | M | New per-kind time rows cannot be "blank = fall back". `time_*` are int settings with a schema default; `setting()` returns the default when there is no row. A live `time_stop` the owner changed would be ignored | game_clock.php:628, 809 | Type text, default ''. Or: minutes = `time_stop` x a factor per kind |
| R-23 | M | Day length: stops close at 22:00 (`default_close_minute` 1320). A 90 min act cannot start after 20:30, 60 min after 21:00. Max energy is 10 + 5 a level, so from about level 20 (105 energy; my estimate, not simulated) time is the limit, not energy: at most 16 two-energy acts a day. Plan says the opposite | game_clock.php:693, gnome.php:293 | Say time is the cap from mid game on. Greyed tile reason "too late today" |
| R-24 | M | Town acts have no daily limit (2.8.60) and no clock. Adding 10-40 min needs the busy check, the spot's hours, and a label on every button | includes/town.php:315-345 | Use `spend_energy($uid, $e, key)` so surcharge, busy and ledger come with it. Note the surcharge is new for town acts |
| R-25 | M | Session fx on the full-page path can be eaten by another request (xdo fetch, dockstate, second tab) or replayed on Back | plan B "Trigger" | Put it in the flash entry itself (same life as the message) |
| R-26 | M | Export / import: keys matching `key`, `token`, `pass`, `_at$`, `_done`, `last_` never travel. Plan names are safe. Internal markers must use `_done` so they stay home. Export skips values equal to the default, so a changed default changes both sites | settings_transfer.php:38 | Add a row to tests/settings_transfer.php for the five switches |
| R-27 | M | `inn_chore_minutes` 240 to 180 is a default change. A live row wins; no row = changes at once | game_clock.php:788 | State it. Label text "4 game hours" follows the setting |
| R-28 | L | First latch free: gnomes who already hold a Repairs latch never see the lesson | C | One notice for them on first held gate |
| R-29 | L | Old saves with a home village outside Maplewold meet tier 3-5 gates at home | C | Home village: gates use tier 1 quantities |
| R-30 | L | "+0.4%" ghost while the shown whole number does not change | E1 | Show one decimal everywhere, or ghost only when the whole number moves |
| R-31 | L | E3 "the area's chapters" would pull The Crossing and The Last Page into Maplewold (both area NA, zone 0) | journey_chapters.txt | Filter them out by slug |

### 2.3 Continuity

| id | Sev | What | Where | Fix in plan |
|---|---|---|---|---|
| R-32 | H | Test "every lead exists in `npcs`" cannot pass. The 14 flagship givers are market staff rows (deterministic names, catalog.php:445) and do exist. `ottilie-kettlewick` is not from those name lists: journey_view tolerates a null. Bodkin and Thrum, Fenna, Tully, Garrow, Hobb, Fusby, Linnet, Sorrel, Morelby, the Stranger are text in threads and errands, not rows | journey_view.php:57 | Leads are data rows in `area_leads.txt` with name and line. Link to `npcs` only when the slug resolves |
| R-33 | M | Cast helpers outside their bands. Master doc: only Pell, Morelby, Linnet, Stranger have threads in all bands; the others bands 1-2. Plan puts Bodkin and Thrum in Olivewhistle, Ottilie in Birchbramble and Spicepeak, Fenna in Sunsprinkle, Rainroot, Monsoon, Hobb in Thornacre | master section 5, stop_threads_v2.txt | Tiers 3-5 helpers from the four all-band cast, or accept and write the lines |
| R-34 | M | Plan labels Pell "(c2)" and Fenna "(n3)". C2 is Marlo Pepperpack, N3 is Dab Tarrow | journey_chapters.txt | Drop the labels |
| R-35 | M | "All leads at the town square for one game day" (B 75): cast are not NPC rows, staff have clockwork schedules, B is per gnome | npc_clockwork | Make it a letter and a banner line, no moving NPCs |
| R-36 | L | Coralscatter hardest fits what exists: chapter sort 14, flagship stages 18 stone + 2,500 Petals (Blossomreach 10 + 1,000, Monsoon 12 + 1,400). The Last Page opens from the Blossomreach side but is its own chapter | journey_chapters.txt | Decision 4 stands. No clash |
| R-37 | OK | All 14 flagship project names and giver slugs match the data. M1-M7 project names match. Zones for M1-M6 match the master doc | | none |

### 2.4 Items and economy

| id | Sev | What | Where | Fix in plan |
|---|---|---|---|---|
| R-38 | H | `build_parse_needs()` has no `rare`, no `built`, no `{a}` / `{b}`. `rebuild_supply()` has no rare-only case | rebuild.php:76, 244 | Own parser in repair_needs.php. Do not widen the shared one |
| R-39 | M | Rope cannot be made from local finds in CA, SA, MENA, EA (no coir, cottongrass or cattail there). Plan asks rope at gate 34 in MENA and EA. Rope is sold at tier 2 stalls (9 Petals) and made by `twist_rope` at workshop, jetty, ferry | zones.txt, gatherables.txt | Gate 34 = `{a}` only in all tiers. Rope moves to gate 67 |
| R-40 | M | Stone not makeable from local finds in CB, SEA. Plank not in WCA. "built by stop type" forces it. Acts `dress_stone`, `saw_planks` exist only at workshop, mill, tower | same | "built" = any of stone, plank, rope |
| R-41 | M | EA `{b}` = slate-shard grows on mountain only. EA zones: grassland, forest, coast, desert. Not gatherable there (old data fault, stop tier themes share it) | region_locals.txt | Change EA `{b}` to a forest or coast find, or accept import |
| R-42 | M | `{a}` needs a tool: birch-log = axe (Maplewold, Birchbramble). A new gnome may own none. Free first latch covers stop 1 only | gatherables.txt | Doer 0: is a Worn axe sold in Maplewold at level 1? If not, Maplewold stops 2-4 are free too |
| R-43 | M | Timber plank needs pine-resin (uncommon, Sturdy tool) or coir. Tier 2 "1 built" at a plank stop asks that at level 15 | crafts.txt:52 | Covered by R-40 |
| R-44 | L | More than four sinks: also home building upgrades, pantry, extra beds, old journey stages | functions.php:402, 705, 738 | Hand-in card shows only stop tier and journey needs, as planned |
| R-45 | OK | Recomputed goods value from data prices (stone 14, plank 12, rope 10, common about 9, uncommon 21, rare 69): T1 24, T2 55-58, T3 121, T4 218 + one meal, T5 about 400, OC about 605. Plan figures hold. Area totals 240 and 6,900 hold | | none. Rare supply (22 for OC) and meals (33) need the sim |

### 2.5 Display and ease of use

| id | Sev | What | Where | Fix in plan |
|---|---|---|---|---|
| R-46 | H | CSP is `style-src 'self'`: no style attributes, no injected style tags. Server-drawn crate rows and bars need classes (`sartw5` steps). fx positions by CSSOM / WAAPI only | functions.php:195 | State it in B and C |
| R-47 | M | After one act the screen already gets: result text, toasts, energy ghost, clock ghost, bar gain, dock strip coming apart and snapping back (dock.js:825), xdo refresh at 250 ms. Plus up to 2.0 s of new fx | dock.js, hubscene.js | One fx per act, 0.8 s cap. Bar and area events are text lines in the result, not more motion. Latch and milestone only get a second effect |
| R-48 | M | Dock plate at 915 x 412 holds energy, xp, time, day, health, Petals. No room for an area chip | dock.php:180-195 | Rebuild % goes in the status popover Now tab and on the stop card. Not on the plate |
| R-49 | M | Six places for one number (card, plate, banner, map header, Wren page, Warden) | E1 "Shown" | Three: stop card row, town banner, Wren's area page. Map notes strip gets one figure |
| R-50 | M | Hand-in hidden in a villager overlay. In landscape the villagers sit under the picture | F1 | Crate row on the stop card + a 📦 tile first in the Do here strip while a gate holds. Tap target 44 px (the strip's own rule) |
| R-51 | M | "Why is my bar stuck" has no text. `mark_after` would still say "Repairs +11" | stop_marks.php:279 | Line: "Repairs held at 33. Hand in the crate (3 Birch Log). 11 banked." Card next-line the same. `aria-valuetext` on the bar says held |
| R-52 | M | Slow phones: fps fallback exists (`fpsWatch` / `park` in pftable.js, session flag `pftslow`) | pftable.js:104-118 | actfx reads `pftslow` and a cheap own check: under 20 fps once = still icon for the tab |
| R-53 | L | Reduced motion branch must also cover the fill transition and the banner slide. Screen readers: fx overlay `aria-hidden`; held and latch lines go through the existing result text | | State it |
| R-54 | L | First-time help: Wren's tour is a fixed first-session ladder (tour.php). Do not add a step | tour.php | One notice at the first held gate + a "What is this?" fold on the card (same pattern as `stb-more`) |
| R-55 | L | Popover picture can be off screen after `scrollIntoView` of `.doresult`; overlay must anchor to the result line then | hubscene.js:211 | Anchor: `.doresult`, else the picture |

### 2.6 Test suites that will break (grep, not run)

| Suite | Why |
|---|---|
| tests/stop_art_states.php | line 258 crosses 34 by `mark_after`, line 261 latches from 99 by `mark_after`; card text "Raise Repairs to 34 ... (22 to go)" |
| tests/town_states.php | line 192 latches a village by `mark_after`; R 5 / 10 / 15 / 55 and state asserts if states read B |
| tests/town_state_banner.php | "Mend 4 more villages ... 15% mended" (`town_villages_to` works on whole villages) |
| tests/seed_ladder.php | line 260 "Mending (R 15)" gate |
| tests/stop_states_finish.php | Wren letter order with new 34 / 75 events |
| tests/stop_marks.php | line 120 decay to 35 crosses the 34 gate rule; Repairs adds in the latch section if a gate holds |
| tests/stop_mark_flags.php, tests/maplewold_side_quests.php | call `stop_do` and read the message lines |
| tests/game_clock.php | `gclock_cost_tag` signature; text "game hours of chores"; `inn_chore_minutes` default |
| tests/dock_do_here.js, tests/stop_card_bar.js | JSON reply shape, new card row, new strip tile |
| tests/seals_standing.php, closed_roads.php, map_gates.php | Warden text if a line is added |
| tests/settings_transfer.php | not read: check whether it counts or lists schema keys before adding settings |
| tests/stops100.php | loops of acts in one game day; safe only where it resets the minute (line 346) |

No suite hard-codes `time_stop` or "15 min" for a stop act. The breaks are from bar and state numbers, not from the clock.

## 3. Changes to plan

| Section | Change |
|---|---|
| A | Flags: marks, town states, stop art, seals, journey v2, world v2 all default 1. List what exists: `sartc-gain`, `timeFx`, `energyFx`, `stop_act_anim`, `fpsWatch`, `gvStamp`, `gvRise`, `gvshake` |
| B | One effect per act, cap 0.8 s; a second (cap 1.2 s) only for latch and milestone. Drop B4 rows "Bar gains" and "Area bar moves". No `fxStamp` / `fxRise`. Anchor `.doresult`. Skip when a drawn strip plays. Slow-device and reduced-motion = still icon. fx rides in the flash entry on the full-page path. CSSOM only |
| C | Gate state in `stop_prog` `gate:repairs`, lazy grandfather. Bars 90+ get gate 100 free. Gate 34 = `{a}` only. "built" = any of the three. No gate at havens. Hand-in: stop card + strip tile, 0 min, all or nothing, confirm, shows exact items. No gift link. No bank cap (or a shown cap). Held line text. Home village = tier 1 quantities. Own needs parser |
| D | Minutes from the act's own energy. Per-kind rows are factors on `time_stop` or text settings. Town acts go through `spend_energy`. Hand-in 0. Add "too late today" reason on tiles. Say time is the cap from mid game |
| E | B computed in area_rebuild.php, best value kept, never shown lower. Milestones in `stop_prog` `rb:<n>`; passed ones recorded silent on first read. Shown in three places. One decimal. 75% crate gives this area's `{b}`. No NPC move at 75. Rebuild % in the Warden fold only. Parts list skips The Crossing and The Last Page. `town_state_info` next-line rewritten for a smooth number |
| F | Lead only speaks; hand-in never needs the lead present. Leads from `area_leads.txt`, `npcs` link optional. Helpers in tiers 3-5 from Pell, Morelby, Linnet, the Stranger. Drop "(c2)", "(n3)". Beat 5 names no next lead |
| G | Order: 0, then 3 (times) alone, then 1 (fx), then 2, 4, 5, 6. Sim (6) before 2 goes live, not after |
| H | Decision 1 rewritten. New decisions below |

## 4. Build task split (exact files)

| # | Task | Files | Tests | Needs |
|---|---|---|---|---|
| 0 | Read live rows: the six flags, `time_stop`, `inn_chore_minutes`, `mark_decay`, `start_region`. Is a Worn axe sold in Maplewold | none | none | none |
| 1 | Act times | `includes/game_clock.php` (`gclock_stop_minutes`, settings, `gclock_cost_tag` minutes arg, `gclock_cost_guide`); `includes/stops.php` 886, 921; `includes/town.php` `town_act`; `includes/local.php` 64, 71, 196; `includes/here_view.php` (tile reason) | new `tests/act_times.php`; fix `tests/game_clock.php` | 0 |
| 2 | Act fx | new `assets/actfx.js`; `assets/style.css` block; `includes/stops.php` (collector at end of `stop_do`); `includes/stop_marks.php` `mark_after` (latch note only); `includes/here_view.php` `here_do_reply`; `includes/functions.php` (flash carries fx, `act_fx_on`); `includes/layout.php` (script tag + data block); `assets/hubscene.js` two handlers | new `tests/actfx.php`, `tests/actfx.js` (915 x 412, portrait, reduced motion); fix `tests/dock_do_here.js` | 1 merged (same lines in stops.php) |
| 3 | Repair gates | new `includes/repair_needs.php`, `includes/data/repair_needs.txt`; `includes/stop_marks.php` (`mark_bar_add`, `mark_after` lines, `mark_bars_html`); `includes/stop_art.php` (`stop_art_card_html` row, `stop_art_next_line`); `includes/local.php` (`local_do` kind); `includes/here_view.php` (`here_extra_list`, `here_do_reply` non-act slug); `includes/functions.php` (`repair_items_on`); `includes/data/region_locals.txt` (EA) | new `tests/repair_needs.php` (hold, lazy grandfather, 90+ free, double submit, two-request race, off switch, marks off); fix `stop_art_states`, `stop_marks`, `stop_card_bar.js` | 2 |
| 4 | Area Rebuild % | new `includes/area_rebuild.php`; `includes/town_states.php` (`town_region_parts` + `b`, `town_state_info`, `town_state_count_html`); `includes/stop_art.php` (letters 34, 75; card row); `includes/seals.php` (fold row); `includes/map_notes.php` (one figure); `includes/dock.php` (Now tab line, not the plate); `includes/functions.php` (`area_rebuild_on`) | new `tests/area_rebuild.php`; fix `town_states`, `town_state_banner`, `seed_ladder`, `stop_states_finish`, `seals_standing` | 3 |
| 5 | Leads | new `includes/data/repair_lines.txt`, `includes/data/area_leads.txt`; `includes/stop_folk.php` (`stop_chat_line` hook); `includes/area_rebuild.php` (parts list); `includes/journey_view.php` (link); `includes/functions.php` (`repair_leads_on`) | new `tests/repair_leads.php` (every area has a row, lines have no stray `{item}`, beats once) | 3, 4 |
| 6 | Sim | `claude/` script only | output in `claude/` | 1 and a draft of 3. Before 3 is turned on |

## 5. Open decisions

| # | Decision | Recommendation |
|---|---|---|
| 1 | Old bars at 90-99: free last gate, or crate | Free. One notice |
| 2 | Milestone rewards for areas already past them | None. Record silent |
| 3 | Market town Repairs bar: gates x2, or none | None in the first build. Town state already hangs on the villages |
| 4 | Bank: no cap, or cap 20 shown before the act | No cap |
| 5 | Gate 34 for tiers 2-5 puts the scaffold picture behind a crate | Keep the gate, `{a}` only, so it is a gather trip, not a craft |
| 6 | Should Rebuild % feed Standing (a new row) | No. Keep the Seal rule as is; show Rebuild % as its own goal |
| 7 | Town states read B (moves seed ladder gates) or stay on R | Stay on R in the first build. B is the bar on screen; states switch later, after the sim |
| 8 | 2-energy acts 60 min and time as the day's cap from mid game | Start at 45. Sim, then 60 |
| 9 | Cast helpers outside their bands | Use the four all-band cast in tiers 3-5 |
| 10 | EA `{b}` slate-shard not found in Blossomreach | Swap to a find of its zones |
