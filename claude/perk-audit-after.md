# Perk audit after the fixes (2026-11-29, branch ccr-45ffe12f-9cokuo, 2.9.84)

Re-audit of `claude/perk-audit.md` (2.9.82) after the eight fix slices (`claude/perk-plans/s1..s7`, commits 588ace714..62f9fc02b).
Evidence: the catalogue linter `tests/stop_perks_lint.php` (540 rows, 0 problems), the generic row test `tests/stop_marks_rows.php`
(311 of 311 number rows fire from a context built from their scope, each scope key can turn the row off, text number = size, KNOWN_OPEN empty),
the slice suites (stop_marks_s1, _stalls, _conditions, _s4, _walks, stop_mark_flags, _flags_b, stop_mark_looks), and reviewer probes on a
fresh walk.sh install (`/tmp/rv/game`, probes in `/tmp/rv/probe/`): at least two perks per slice, numbers before/after.

## Summary (540 rows)

| Family group | Rows | BUILT | PARTIAL | WRONG | UNREACHABLE | TEXT ONLY |
|---|---|---|---|---|---|---|
| F01-F23 numbers (W world / P place) | 311 | 311 (was 227) | 0 (16) | 0 (12) | 0 (56) | 0 |
| A1-A4 daily charges and coins (D) | 91 | 91 (was 64) | 0 (8) | 0 (11) | 0 (2) | 0 (6) |
| A5 info flags (F) | 60 | 60 (was 0) | 0 | 0 | 0 | 0 (60) |
| A6 looks flags (F) | 78 | 51 (was 0) | 0 | 0 | 0 | 27 waiting for art (78) |
| **All lasting marks** | **540** | **513** | **0** | **0** | **0** | **27 (art only)** |

How "BUILT" was checked per group:
- F rows: mechanically, every row by `stop_marks_rows` (fires at its site context, every scope key matters, size = text). Rounding is now exact
  on average (`mark_more_kept`: the part under one unit waits per gnome and family); shown numbers round down (a 1% discount on a price
  under 100 saves 0, the planner shows 30 min for a 1% walk mark on a 30 min walk). This is the text, over time.
- D rows: by the slice suites (s1 A1 after free walks, s2 stall charges, s3 walk ends / cold plunge / salt / pebble, s4 todo, region-wide,
  kept gifts, cooking, torch, look again, delve re-roll) plus probes. There is no generic per-row test for D rows like `stop_marks_rows`.
- A5: every one of the 60 keys has a renderer in `MARK_FLAG_FX` / `MARK_FLAG_FX_B` and a page slot (probe: 0 keys without one); each is
  asserted with / without the mark / marks off in `stop_mark_flags` and `stop_mark_flags_b`.
- A6: all 78 keys are in the registry `includes/data/mark_looks.php`. 30 are drawn by code (shapes, CSS class, HTML), 21 reuse a game
  picture, 27 `img` rows have no picture yet and show a greyed "(picture coming)" header chip (owner order: new art is a separate workflow).

## Reviewer probes (fresh install, marks on unless said)

| Slice | Perk | Result |
|---|---|---|
| s1 | porters_crate (1% off) | price 5 -> 5, 100 -> 99, 250 -> 248; marks off 5/100/250 unchanged |
| s1 | dice_on_a_saddle_blanket | chat at night 3%, chat by day 0, gift 0 |
| s1 | re_roped_crag_path | +1 max hp only on the road from Flintburrow to Condor's Crag (3 other roads 0) |
| s2 | smoked_over_alder | trout 3% at Mistmoor Market, tomato 0, Maplewold 0 |
| s2 | preserved_lemon_jar | Dunewhisper cumin seed 100 -> 97, date seed 100 |
| s3 | border_lamp | 10 walks of 100 game min charge 990 min (10 saved via the carry); planner 30 -> 30 (rounds down) |
| s4 | says_it_back_twice | ready at another SE village, not in NA |
| s4 | bakers_peel | herb flatbread: one extra once a game day, soup 0, second cook 0 |
| s4 | fire_watch_basket | free first step in Fynbos Fire Trails once a day, other delve 0 |
| s5 | stew_for_whoever_comes | day 1, dusk 1, dawn 0, night 0 |
| s5 | storm_lantern_rehung | Sea-cave Smugglers' Run 1, the other three NWE delves/lairs/wonders 0 |
| s6a | knows_every_alley, stallholders_wink | shop tile tags "👜 3" and the olive; marks off: nothing |
| s6b | return_ticket | route tag "↩️ back ⚡N" (or Closed); renderer reads the visible_routes row |
| s7 | hammock_between_two_limes | in the yard host list; `img` with no picture: chip only (art backlog A) |

## Reworded effect texts (85 rows; old -> new diffable with `git diff 384f0b8aa -- game/includes/data/stop_perks.txt`)

Why, per group:
- F01 (19) / F02 (12) stall rows: the land scope could never fit a shop (markets have no land) and villages have no shop; the text now names
  the region's market, and the village's part stays as flavour: thirteen_ears_to_the_dozen, patched_awnings, smoked_over_alder,
  restitched_sailcloth_shade, scoured_salt_scales, salt_blocks_squared, oil_jar_shelf, sunflower_husk_sweep, smoke_rack_of_marsh_fish,
  whitewashed_arcade, laterite_kerb_stones, smoked_catfish_basket, red_ochre_stall_posts, tilapia_on_a_reed, restrung_awnings,
  bailed_out_flower_boat, napa_by_the_cartload, crated_starfruit, bailed_and_balanced; repainted_stall_numbers, leek_by_the_yard,
  reef_fish_on_the_coals, caravan_sacks, swept_colonnade, press_stones_rolled_home and preserved_lemon_jar (goods no market stocks ->
  named seeds), last_basket_of_the_day, picketed_caravan_line, sea_salt_pans, patched_tarpaulins, seed_tin_with_a_tight_lid.
- F16 roof_cloth_stretched_tight ("haggle" -> "haggling and trading checks": one haggle act is rare); F22 relined_rift_pool ("after dawn"
  -> "at dawn", the code's condition).
- A1-A4 (13): the_cold_plunge, watchers_trail_mix, new_rope_on_the_well, bowl_under_the_bridge, cedar_shaving_broom, supper_on_a_banana_leaf,
  trued_boomerang, bakers_peel, marigold_for_the_teapot, salt_crusted_catch, pebble_in_the_boot, grilled_fish_night, noodles_sold_from_the_wok:
  the six todo perks say what was built (no "fails", no "rye"), stall charges name the market, walk charges name the end they check.
- A5 (29): the text says exactly what the page shows (e.g. measured_twice "the number you need to roll", not "exact odds";
  rehung_echo_bell "your bonus", an_opinion_on_every_fish "the day after tomorrow", harbour_masters_log "walked it to the end"): measured_twice,
  an_opinion_on_every_fish, answered_beacon, grafters_label, town_criers_second_wind, conch_telegraph, the_waterfall_carries_a_tune,
  reads_the_weave, stallholders_wink, harbour_masters_log, counted_goatbells, sundial_on_the_quay, a_vow_against_repeating_yourself,
  old_herbalists_almanac, star_counters_chart, night_scented_bed, canoes_counted_home, guinea_fowl_alarm, rehung_echo_bell, nose_for_masala,
  first_flush, a_long_way_in_both_directions, the_best_view_in_the_hollow, smells_rain_coming, shell_weight_scales, thar_she_blows,
  mill_clock_regular, drinks_through_its_feet, songline_hummed_back.
- A6 (10): where the look is drawn, or a promise no host can keep dropped: dominoes_under_the_sea_grape ("your last winning line" dropped),
  woven_basket_lid ("filled with your last harvest" dropped), amber_bead_on_a_string (staff -> hovel door), stork_wheel_back_on_the_pole and
  mended_wind_vane (roof -> outside the hovel window), cross_stitch_awning (Perks page -> Perks card), gull_proof_hat (coast walks),
  swallowtail_hour, jade_wings_over_the_water, egret_on_the_buffalo.
Owner may want to look at the two A6 rows that lost a detail (dominoes, woven basket) and amber_bead (staff -> door).

## A6 drawn-only perks waiting for art: 27

Listed with sizes and hosts in `claude/perk-art-backlog.md` section A (27 rows, same keys as the registry's `img` rows without a picture).
Dropping `game/assets/img/perks/<key>.png` (+ `-2x`) makes each show; no code change. Section B lists optional upgrades for the 51 shown.

## Still not built, and why (honest)

- Nothing in the 540 rows is PARTIAL, WRONG or UNREACHABLE by the checks above. The 27 art rows are the only rows whose effect a player cannot see.
- Balance, not correctness: region-wide charges (s4) now fire anywhere in their region once a game day (more power than before; flag for
  the balance pass). The four "starts/ends at" walk charges now work at one end only (players who used the other end lose it).
- Rounding: a 1-3% mark on a single small award pays nothing at once and pays later through the carry; prices and shown minutes round
  down (a 1% discount under 100 coins saves 0). This is exact against the text over time but can feel like "nothing happens".
- Old 7-day perk texts still hard-code the default numbers while the values are Admin settings (unchanged from the first audit; out of scope).
- D rows have no generic per-row test (only per-slice suites); a future `stop_marks_rows`-style check for every D row would close that.

## Marks off and queries (review step 3)

- Marks off: every helper returns at once (`mark_hooks_on()` false); the CI shard run installs every older suite with `stop_marks_open=0`,
  so the whole DEFAULT_SUITES run is the marks-off golden run (results in the reviewer report).
- Queries per page, fresh install, same player, 2.9.83 base (384f0b8aa) vs 2.9.84, sprout at Maplewold Market with 16 flag/number marks held:
  marks off: shop.php 796 vs 810, market.php 78 vs 78, inventory.php 121 vs 121, world.php 4027 vs 4027 (the shop difference is game-clock
  and stock state noise: no lasting-mark query runs). Marks on: shop.php 926 vs 951 (+1 mark_last_buy read, +1 regions read, rest clock
  noise; no per-tile query), market.php 90 vs 93, inventory.php 145 vs 152, here.php +5 one-off table checks. No N+1 added.
  Pre-existing and unrelated: shop.php runs ~800 queries (stop_folk 133x by id, users game_day 90x), world.php ~4000.
