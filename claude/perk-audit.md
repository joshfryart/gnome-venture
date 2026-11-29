# Perk audit (2026-11-29, branch ccr-45ffe12f-9cokuo, 2.9.82)

Owner ask: "Check all other perks and code, make sure it's built properly." Trigger: Known at the Stalls showed only a text flag.
Audit only: no game code changed. Proof install: `/tmp/pa/game` (walk.sh install, port 9900, default settings: `gnav_tiles=1`,
`gclock_on=1`), probe scripts in the session scratchpad (`probe.php`, `p2.php`, `p3.php`). Existing suites:
`stop_marks_hooks1.php` all ok, `stop_marks_hooks2.php` all ok, `calling.php` all passed.

## Summary

Lasting marks (`includes/data/stop_perks.txt`, 540 rows; all 540 resolve to a place in the world, no loc+bar duplicates):

| Family group | Rows | BUILT | PARTIAL | WRONG | UNREACHABLE | TEXT ONLY |
|---|---|---|---|---|---|---|
| F01-F23 numbers (W world / P place) | 311 | 227 | 16 | 12 | 56 | 0 |
| A1-A4 daily charges and coins (D) | 91 | 64 | 8 | 11 | 2 | 6 |
| A5 info flags (F) | 60 | 0 | 0 | 0 | 0 | 60 |
| A6 looks flags (F) | 78 | 0 | 0 | 0 | 0 | 78 |
| **All lasting marks** | **540** | **291** | **24** | **23** | **58** | **144** |
| Old 7-day perks (`player_perks.php`) | 9 | 9 | | | | |
| Calling perks (`CALLING_TIERS`, 44 keys x tiers) | 44 | 44 | | | | |
| Journey project benefits (`journey_benefit`) | 4 types | 4 | | | | |

BUILT = a hook applies it at the right site with numbers and scope matching the text (the rounding note in P1 applies to the
number families). Town states (back room), the seed ladder and Seals have their own suites and harnesses (they need the HOLLOW_OFF
install of `ci_suites.sh`); I did not re-audit them beyond confirming the back room has consumers (`shop.php`, `world.php`).

Test coverage: only 38 of 540 keys appear in any test. `stop_marks_hooks2.php` lines 193-210 assert that a flag shows only the
header strip, so the suite enshrines the TEXT ONLY state of every A5/A6 perk. No test touches any perk listed below as UNREACHABLE.

## Top problems (worst first)

1. **All 138 flag perks (A5 info, A6 looks) are TEXT ONLY.** The only consumer is `layout.php:219` -> `mark_flags_html()`
   (`stop_mark_charges.php:189`), which prints a chip with the perk name in the page header. No page reads a single flag key
   (grep of all 540 keys in game code: zero hits). The proposal (`proposal-stop-perks.md` line 488) planned one `stop_mark_flag($uid, $key)`
   test per view; none was written. `mark_flag()` is called only by tests.
2. **F05 walk time (23 perks) does nothing in the default tile walk.** Proven: with `trail_on()=1`, Border Lamp turns
   `route_walk_minutes` 6 -> 5 but `start_expedition` stores `arrive_at = started_at` and charges game time by `trail_sections()`
   (3 sections, untouched). The mark only changes the minutes printed in the road list (`roads.php:210`, `destination.php:101`).
3. **22 F01/F02 "Stalls in X's ... zones" perks are UNREACHABLE.** Shops exist only at market towns (26) and the hub (5), and every
   market and the hub has `landscape = ''`, so `mark_ctx_shop()` never carries `land` and the `land=` scope never fits. Proven: each of
   the 22 gives 0% at every shop of its region (`p3.php`).
4. **11 "this stop's stall" perks are UNREACHABLE:** the stop is a village with no `shops` row (no village has one):
   F01 smoked_over_alder, scoured_salt_scales, smoke_rack_of_marsh_fish, smoked_catfish_basket, tilapia_on_a_reed,
   bailed_out_flower_boat, bailed_and_balanced; F02 preserved_lemon_jar, press_stones_rolled_home; A3 crates_on_the_quay;
   A4 grilled_fish_night.
5. **Rounding makes 1-3% perks act like 10-50% on small numbers** (`mark_more`/`mark_less`: "at least 1 unit when it fires").
   Proven: Up With the Lark (1% XP) turns `add_xp(2)` into +3; Propped Boughs (1% garden XP) turns a pantry/craft station's +3 into +4;
   Porter's Crate (1% off) turns a 5-coin price into 4; F05 1% = 1 of 6 minutes. Affects F01, F02, F03, F04, F07, F09 (small heals),
   F15 every time the base number is under ~100. Owner question Q2.
6. **6 perks with `hook=todo` are shown to players with full effect text but can never fire** (`mark_charges_ready` skips them):
   cedar_shaving_broom, fire_watch_basket, lamp_at_the_caravan_gate, supper_on_a_banana_leaf, trued_boomerang (A2), bakers_peel (A3).
7. **Region-wide charges coded as own-stop only (WRONG, narrower).** `mark_charge_fits` (`stop_mark_charges.php:53`) allows a
   MARK_TRIG_STOP trigger only at the perk's stop unless the scope names `region=`, but these rows say "anywhere in <region>" with
   `at=here`/`from=here`: says_it_back_twice, the_baboon_has_your_towel (lost contest), bowl_under_the_bridge (gift),
   ash_baked_eggs (dish eaten), crates_on_the_quay (buy), noodles_sold_from_the_wok (A4 sale; also no "dish" check). Proven: another
   village of the region does not fit, the own stop does. Same shape for walk charges (MARK_TRIG_WALK needs the walk to touch the stop):
   banana_leaf_thatch, caulked_delta_boat, saddle_on_the_rail, tent_ropes_against_the_wind promise "the first walk on a <land> road
   of <region>" but fire only on walks from/to their stop and ignore land. the_cold_plunge ("after a rest act at the Sauna, your next
   walk") is just "a walk from/to the Sauna".
8. **Text conditions missing from the scope (WRONG, wider or off):** drum_skins_pulled_tight "on festival days" (always, proven 3%);
   pandanus_rope_rails "fishing and gathering acts" (all acts); one_very_small_brush "craft and paint checks" and
   roof_cloth_stretched_tight "haggle checks" (all checks); dry_bedding_in_the_wet "any weather but clear sun" (also in sun, proven);
   mossy_pool_lip_scrubbed "autumn and winter" (all year, proven); steam_up_to_the_chin "cold or rainy" (`we=rain` only; snow gives 0,
   proven); capped_bore_no_leaks "hot, sunny or cloudy" (no cloud); rooftop_bed_under_the_stars "windy, hot or clear" (no sun);
   relined_rift_pool "after dawn" (`dp=dawn` only); storm_lantern_rehung "+1 torch step in the Sea-cave Smugglers' Run" (`region=NWE`:
   all six NWE delves).
9. **Data typos:** stew_for_whoever_comes `dp=by da,dusk` ("by day" never matches, proven); bridge_walkers_lamp `delve=canopy_bridges`
   but the landmark slug is `the_canopy_bridges` (UNREACHABLE); wall_walkers_lamp `to=here` but `dv2_fuel` passes only delve + region
   (proven: Long Wall Walk fuel 30 with or without it); marigold_for_the_teapot gives `(marigold)`, no such item (`cut-marigold` exists):
   the daily charge is spent and gives nothing.
10. **A1 walk charge wasted:** `adventure.php:243-244` takes 1 energy off with the A1 charge before `staff_free()`/fireflies zero the
    cost; the charge is still consumed at :293 and the line says "1 energy less" on a free walk.

## Per-perk verdicts (everything not BUILT)

Number families. Code path for every F row: `mark_fx(uid, family, ctx)` -> `mark_pct` -> `mark_sums` (`stop_marks.php:339`) at the site.

| Family | Site (file:line) | Verdict rows (key: why) |
|---|---|---|
| F01 sell | world.php:590 `sell_to_shop` | UNREACH 12 region rows (P3), 7 village stalls (P4) |
| F02 buy | world.php:434/549 `mark_buy_price` | UNREACH 10 region rows (P3), 2 village stalls (P4) |
| F03 xp | gnome.php:329 `add_xp`, ctx here | PARTIAL 7 region rows (e.g. fiddle_in_the_corner): text "acts at stops", code: every XP gain while standing there |
| F05 walk | adventure.php:192 `route_walk_minutes` | UNREACH all 23 in tile walks (P2); outrigger_lashed_tight, tarred_flat_bottom "both ways" also only fit walks from the stop |
| F09 heal | health.php:130, adventure.php:1303, stops.php:1031 | PARTIAL windbreak_of_stacked_slate (no `land=mountain`; also rest acts), quiet_as_low_tide (also trail rests and any heal there) |
| F11 gather | gathering.php:135, trail_sights_v2.php:545 | PARTIAL shrimp_paste_jar: `to=here` only fits Trail Sights (gathering.php ctx has no `to`), no coast check |
| F14 friend | stop_folk.php:166/203, friends.php:153/228 | PARTIAL dice_on_a_saddle_blanket: "chats" but gifts count too |
| F15 stopcoin | stops.php:731 | WRONG drum_skins_pulled_tight, pandanus_rope_rails (P8) |
| F16 check | stops.php:913, trail_sights_v2.php:545 | WRONG one_very_small_brush, roof_cloth_stretched_tight (P8) |
| F20 hp | adventure.php:267 | PARTIAL re_roped_crag_path, scarab_charm_over_the_door, singed_boot_rack, web_brushed_rafters, wolf_watch_rail: "the road to <lair>", code: every road from the stop |
| F21 torch | delve_v2.php:40 `dv2_fuel` | UNREACH bridge_walkers_lamp, wall_walkers_lamp (P9); WRONG storm_lantern_rehung (P8) |
| F22 restenergy | stops.php:1030 | WRONG dry_bedding_in_the_wet, mossy_pool_lip_scrubbed, steam_up_to_the_chin, capped_bore_no_leaks, rooftop_bed_under_the_stars, relined_rift_pool (P8), stew_for_whoever_comes (P9) |
| F04 F06 F07 F08 F10 F12 F13 F17 F18 F19 F23 | gnome.php:382, crafting.php:465, gnome.php:650, gnome.php:462, garden_logic.php:1603/873/1643, garden_fx.php:293, world.php:290/301, explore.php:223 | BUILT (rounding P5; F04 also fires on pantry/craft-station XP with no crop ctx) |

Daily charges. Code path: `mark_charges_ready/take/fire` (`stop_mark_charges.php`), A4 `mark_coins_on` (`stop_mark_hooks.php:226`).

| Key | Class | Site | Verdict: why |
|---|---|---|---|
| cedar_shaving_broom, fire_watch_basket, lamp_at_the_caravan_gate, supper_on_a_banana_leaf, trued_boomerang, bakers_peel | A2/A3 | none (`hook=todo`) | TEXT ONLY |
| crates_on_the_quay, grilled_fish_night | A3/A4 | world.php:423/601 | UNREACH: no shop at the stop (and region-wide text, P7) |
| says_it_back_twice, the_baboon_has_your_towel | A2 | stops.php:1120 | WRONG: own stop only (P7) |
| bowl_under_the_bridge | A2 | stop_folk.php:204 | WRONG: own stop only |
| ash_baked_eggs | A3 | gnome.php:671 | WRONG: own stop only |
| noodles_sold_from_the_wok | A4 | world.php:601 | WRONG: own town's stalls, any item |
| banana_leaf_thatch, caulked_delta_boat, saddle_on_the_rail, tent_ropes_against_the_wind, the_cold_plunge | A1 | adventure.php:243 | WRONG (P7) |
| marigold_for_the_teapot | A3 | stop_pass.php:143 | WRONG: item slug missing (P9) |
| stile_over_the_hedge, flatbread_for_the_pocket, watchers_trail_mix | A1/A3 | adventure.php:243 | PARTIAL: "ends at"/"starts at" but any walk touching the stop fits |
| salt_crusted_catch | A3 | adventure.php:243 | PARTIAL: salt given at the walk's start, not with the first find; either end |
| driftwood_fence_mended, new_rope_on_the_well | A1 | stops.php:900 | PARTIAL: "mend" / "cook" are not act kinds (MARK_TRIG_WORDS), only tend / craft acts count |
| head_in_the_clouds | A2 | landmarks.php:241 | PARTIAL: wonder checks only, "or delve" not hooked |
| pebble_in_the_boot | A4 | adventure.php:473 `give_find` | PARTIAL: rolls 1 in 20 per find, not per walk (capped at 10 coins/day) |
| other 64 (35 first-visit gifts, rest-act gifts, tool wear, planting, watering, weeding, fast travel, tea, harvest, buy-food) | | | BUILT (all bracket slugs but marigold resolve) |

Flags (all TEXT ONLY; page key -> keys). Every page key has a script in MARK_FLAG_PAGES, so the chip shows; nothing else happens.
- A5 shops: known_at_the_stalls (in progress elsewhere), knows_every_alley, no_bargain_without_tea, stallholders_wink, steel_pans_on_the_quay
- A5 stop_page: a_story_from_the_spider, measured_twice, news_from_three_roads, reads_the_leaves, rehung_echo_bell, seen_through_clear_glass, sees_itself_in_obsidian, the_hollow_tells_you_twice, the_parrot_repeats_it
- A5 today_page: an_opinion_on_every_fish, brass_on_the_bandstand, conch_telegraph, lantern_set_on_the_river, reads_the_tide_table, smells_rain_coming, smudge_pot, town_criers_second_wind, wave_watchers_almanac
- A5 route_menu: a_long_way_in_both_directions, canoes_counted_home, counts_the_shadows, five_roads_worth_of_gossip, harbour_masters_log, lizard_on_the_bollard, poled_every_channel, return_ticket, sized_up_the_condor, the_waterfall_carries_a_tune, three_roads_and_a_long_way
- A5 satchel/seed_packets: counted_goatbells, grafters_label, nose_for_masala, reads_the_weave, shell_weight_scales, steam_room_recipes, tinkers_squint, old_herbalists_almanac
- A5 world_map: answered_beacon, cartographers_corrections, counted_from_the_top, star_counters_chart, steppe_beacon_chain, thar_she_blows
- A5 other: songline_hummed_back (delve); a_vow_against_repeating_yourself, one_question_each (friends); guinea_fowl_alarm, night_scented_bed, sundial_on_the_quay (garden); first_flush, mill_clock_regular, rice_paper_labels, the_best_view_in_the_hollow (kitchen); drinks_through_its_feet, guest_book_in_the_bark (passport)
- A6 garden (27): black_and_white_visitor, carp_in_the_millpond, dominoes_under_the_sea_grape, egret_on_the_buffalo, frog_on_the_gatepost, hammock_between_two_limes, heron_on_one_leg, hummingbird_at_the_window, jade_wings_over_the_water, karoo_sky, kite_day, parrot_on_the_ladder, poppies_on_the_sill, raked_hatchling_run, reed_mats_on_the_paths, restrung_prayer_flags, ring_of_toadstools, screens_re_papered, sky_dazzled, steering_by_stars, stripes_in_the_shade, swallowtail_hour, tall_neighbours, the_bees_know_you, the_fox_comes_back, tin_windmill_on_the_fence, walked_one_to_the_sea
- A6 gnome_home (16): amber_bead_on_a_string, blue_door_fresh_paint, cross_stitch_awning, egg_on_the_windowsill, flower_behind_the_ear, knitted_while_you_waited, mended_wind_vane, ochre_thumbprint, pearl_divers_string, pink_on_the_horizon, re_papered_lanterns, reed_fish_trap, restrung_echo_horn, stork_wheel_back_on_the_pole, whittled_snow_leopard, woven_basket_lid
- A6 today_page (12): condor_country, hush_under_the_cedars, knows_the_chorus, monkey_has_the_soap, post_by_canoe, rhythm_in_the_feet, seal_off_the_slipway, sky_underfoot, the_amber_hour, the_stones_hum_back, tin_roof_drumming, yawn_across_the_water
- A6 walk_view_route_maps (10): counting_the_herds, frog_on_the_tiller, gull_proof_hat, hornbill_overhead, longtail_wake, oasis_rumour, otters_ride_along, paw_prints_in_the_mud, salt_on_the_rim, what_the_dunes_said
- A6 other: followed_home_by_fireflies, glow_in_the_gully, glow_moss_in_the_pocket (delve); garland_round_the_plaque, piazza_lamps, star_tile_floor, still_mere (stop_page); borrowed_shell, goldsand_in_the_turn_ups, wax_print_awnings (satchel); jade_in_the_ink, sandpipers_in_the_margins (passport); steam_on_cold_mornings (kitchen)

Other perk families (BUILT, spot-checked):
- Old 7-day perks: 9 keys, each read once at its site (adventure.php:209 light_feet; the 8 others through `mark_vs_old`, larger of
  old and mark). Text hard-codes the default numbers (25%, 20%...) while the values are Admin settings `perk_*`: text drifts if Admin edits.
- Calling perks: all 44 `CALLING_TIERS` keys have a consumer; the `CALLINGS` tier text matches the numbers (atk_nimble is not in the text).
- Journey benefits: free_travel (world.php:283, seek.php:103, maps.php:863), native_plus (gardens.php:474), sell_bonus (world.php:572),
  weekly_crate (`journey_crate`). 14 chapters have no benefit.

## Fix plans (smallest change first; a test for each)

1. **Data fixes, no code** (`claude/tools_export_stop_perks.py` and the four proposal files it reads, then regenerate
   `stop_perks.txt`): stew_for_whoever_comes `dp=day,dusk`; bridge_walkers_lamp `delve=the_canopy_bridges`; wall_walkers_lamp
   `delve=the_long_wall_walk` instead of `to=here`; marigold_for_the_teapot `(cut-marigold)`; steam_up_to_the_chin `we=rain,snow,frost`;
   capped_bore_no_leaks add `cloud`; rooftop_bed_under_the_stars add `sun`; dry_bedding_in_the_wet `we=` every weather but `sun`;
   mossy_pool_lip_scrubbed `se=autumn,winter`; relined_rift_pool `dp=dawn,day`; windbreak_of_stacked_slate add `land=mountain`;
   storm_lantern_rehung `delve=sea_cave_smugglers_run`; the 6 region-wide charges (P7) add `region=<code>` (this already opens
   them region-wide in `mark_charge_fits`). Test: one `mark_scope_fits`/`mark_charge_fits` assertion per row in a new
   `tests/stop_marks_data.php`, plus a catalogue lint: every `delve=` names a landmark slug, every bracket slug is an item, every
   `dp/we/se` value is a known word, every F01/F02 place row can fit at least one shop.
2. **Act kinds and festivals** (`stops.php:887`): add `'fest' => $fest ? ['1'] : []` to `$mkAct` and `fest` to MARK_SCOPE_KEYS, then
   drum_skins_pulled_tight `fest=1`; pandanus_rope_rails `kind=collect` (or the fishing kind); one_very_small_brush `kind=craft`;
   roof_cloth_stretched_tight `kind=swap,buy`. Add `mend`/`cook` to MARK_TRIG_WORDS only if such kinds exist; else reword the text.
3. **Walk charges by road** (`mark_charge_fits`, MARK_TRIG_WALK branch): when the scope names `region=`, fit by region + `land=` of the
   walk ctx instead of touching the stop; give the four road perks `region=/land=` scopes. the_cold_plunge needs a new trigger
   ("first walk after a rest act here today", read stop_log) or a rewrite. Test in stop_marks_hooks2: a grassland walk in the Savanna
   not touching Meadowbottom fits banana_leaf_thatch.
4. **F01/F02 stalls** (owner Q4): either a) drop `land=` from the 22 region rows and say "the <region> market pays/charges 2%", or
   b) give `mark_ctx_shop` the land of the town's zone. The 11 village-stall perks need a retarget (to the region town's shops, or to a
   stop act such as the bake stall `stop_snack`), or new text. Test: p3-style loop, every F01/F02 row > 0% at one shop.
5. **F05 in tile walks** (owner Q3): apply `mark_less` to the game minutes charged per section in the travel charge
   (`gclock_charge(uid, 'travel', sections)` in adventure.php ~262, a file another agent is editing now: coordinate), or rewrite F05 as
   "1 less game minute per section". Test: Border Lamp held, the game clock advances less for the same walk.
6. **Rounding** (owner Q2): make `mark_more`/`mark_less` round the fraction by chance (e.g. 2% of 10 = +1 one time in five) so the
   average equals the text. Test: mean over 10 000 calls within 0.1 of `n*pct/100`. Update the hooks1 assertion `mark_more(10, 1) === 1`.
7. **A1 walk order** (adventure.php:243): call `mark_charge_energy` after the staff/firefly/Wayfinder checks so a free walk keeps the charge.
8. **todo perks**: build the five A2 triggers (craft failure, torch step, dish cooked at a stop fire, empty walk find) and the A3
   bakers_peel trigger, or mark them "(soon)" in `mark_stop_perks_html` and in the latch line of `mark_after` until built.
9. **Flags** (owner Q1): per view, `if (mark_flag($uid, '<key>'))` around the extra info or picture; the five shop flags first
   (Known at the Stalls is being built now). Until each is built, show "(soon)" in the chip and Perks popover. Test per flag: page HTML
   with and without the latched key. Drop the family form of `mark_flag` (`'info'`, `'A5'`) or keep it test-only: used as a gate, one
   flag would unlock all 60.

## Code problems around perks

- Wrong gnome's clock: `mark_scope_fits` falls back to `gclock_my_weather()`/`hollow_daypart()` (the session gnome). Garden hooks run for
  `mark_plot_owner()` (F04 gxp, F12 water, F17 pest), so a visitor's or another request's clock decides `we=`/`dp=` perks; and
  `mark_ctx_crop` has no region, so F12 sawdust_mulch reads the world weather, not the garden's. Pass `we`/`dp` for the owner.
- N+1 on shelves: `shop_price` (world.php:453) and `mark_buy_price` (:549) per row build `mark_ctx_shop` -> `mark_ctx_item` (items,
  plants, recipes, one plants query per ingredient, gatherables), cached only per item per request. Cheap guard: return early in
  `mark_buy_price`/`mark_vs_old` when `mark_held` has no perk of the family. `mark_charges_ready` runs one `stop_mark_use` query per
  held matching charge; `mark_card_html` reads every bar of every stop.
- Scope wider than text in hook contexts: F03 region perks use `mark_ctx_here` (all XP there); F09 region perks also fire on eating
  and potions there (health.php:130); F16 fireside_regular also on Trail Sight checks; `sights_v2_mark_ctx` carries no `region`, so
  region F11/F16 perks never fit on Sights.
- F07: `mark_vs_old('meal')` returns 0 for the mark whenever Seasoned is larger, even for bought food that Seasoned does not cover.
- Dead API: `mark_flag()`, `mark_flags_on()` beyond the chip, `mark_place()` have no game caller.
- `tests/stop_marks.php` fails 5 checks on a default-settings walk.sh install (it expects the HOLLOW_OFF install with
  `stop_marks_open=0`); hooks1/hooks2 pass. Not a game bug, but the suite cannot be run alone on a plain install.
- Caps hold: world caps, place stack (MARK_PLACE_STACK) and the A4 ceiling (10 coins/day) are enforced in one place each; no stacking
  past them found. Guards when marks are off hold at every site read (all helpers return 0/[] before any query).

## Owner questions

- Q1 Flags: build 138 bespoke info/looks features, ship a generic "sticker" for A6 looks, or rewrite/replace the flags (for example
  with small number perks)? Until then, should the text say "(soon)"?
- Q2 Rounding: keep "at least 1 unit" (1% XP = +1 per award, often 20-50%) or round by chance so the text is true?
- Q3 What does "walking takes 2% less time" mean in tile walks: fewer game minutes per section, or drop F05?
- Q4 Stalls: villages have no shop and market towns have no zone. Retarget the 33 stall perks to the region town (and reword), or
  add stalls to those villages?
- Q5 Region-wide charges (P7): fix the data to region-wide as the text says (more power, the impact column assumed one stop?) or
  reword the text to the one stop?
- Q6 The six `hook=todo` perks: build now or rewrite into triggers that exist?
